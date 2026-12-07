<?php
// places.php — where footage was shot (0.18.6), from the location a drone or a phone writes inside its file.
//
// A camera writes none, an export keeps none, so this is the original drone flights and the phone clips: the
// aerials are where a park is seen. The runner reads the location (runner.py places_pass: gps.tsv, a line a
// file: path, latitude, longitude; both empty when the file has none, so it is not read twice); this file
// takes those in, gathers the spots, and keeps the names a person gives them. As with faces: Rushes gathers
// and proposes, a person names. A name belongs to a spot on the ground (a point, PLACE_NEAR around it), not
// to a list of files, so footage that arrives later from the same spot has it at once.
//
//   ?todo=1                      the runner asks which files to read next (only from this Mac, or signed in)
//   GET                          the spots with no name, the names, and how far the reading is
//   POST name=<text> lat lon     that spot is called so (two spots of one name are one place)
//   POST forget=<name>           the name is taken off; the footage and its locations stay
require_once __DIR__ . '/schema.php';

const PLACE_NEAR = 300;          // metres around a spot that are the same place. ponytail: a square that wide and one size
                                 // for all; a size per place if a big park and a small plaza ever need to differ.
function places_init(): void {
    static $done = false; if ($done) return; $done = true;
    $db = db();
    $db->exec('CREATE TABLE IF NOT EXISTS gps (path TEXT PRIMARY KEY, lat REAL, lon REAL) WITHOUT ROWID');       // lat NULL: read, and it has none
    $db->exec('CREATE TABLE IF NOT EXISTS place_names (id INTEGER PRIMARY KEY, name TEXT NOT NULL, lat REAL NOT NULL, lon REAL NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS place_files (name TEXT, path TEXT, PRIMARY KEY (name, path)) WITHOUT ROWID');
    $db->exec('CREATE INDEX IF NOT EXISTS i_place_files_path ON place_files (path)');
}
// What the runner has read since last time (gps.tsv is only added to), into the catalogue.
function places_import(): int {
    places_init(); $db = db();
    $src = web_dir() . '/gps.tsv';
    if (!is_readable($src)) return 0;
    $at = (int)meta_get('gps_at', '0');
    if ($at > filesize($src)) $at = 0;                                 // the file was started again
    if ($at === filesize($src)) return 0;
    $h = fopen($src, 'r'); fseek($h, $at); $n = 0;
    $put = $db->prepare('INSERT OR REPLACE INTO gps (path, lat, lon) VALUES (?, ?, ?)');
    $db->exec('BEGIN');
    while (($l = fgets($h)) !== false) {
        if (!str_ends_with($l, "\n")) break;                           // still being written: next time
        $at += strlen($l);
        $f = explode("\t", rtrim($l, "\n"));
        if (count($f) < 3 || $f[0] === '') continue;
        $ok = is_numeric($f[1]) && is_numeric($f[2]) && abs((float)$f[1]) <= 90 && abs((float)$f[2]) <= 180 && ((float)$f[1] != 0 || (float)$f[2] != 0);
        $put->bindValue(1, $f[0]); $put->bindValue(2, $ok ? (float)$f[1] : null, $ok ? SQLITE3_FLOAT : SQLITE3_NULL);
        $put->bindValue(3, $ok ? (float)$f[2] : null, $ok ? SQLITE3_FLOAT : SQLITE3_NULL);
        $put->execute(); $put->reset(); $n++;
    }
    fclose($h);
    $db->exec('COMMIT');
    meta_set('gps_at', (string)$at);
    if ($n) places_files();
    return $n;
}
// How far PLACE_NEAR is in degrees, north-south and east-west, at a latitude.
function place_box(float $lat): array {
    return [PLACE_NEAR / 111320, PLACE_NEAR / (111320 * max(0.1, cos(deg2rad($lat))))];
}
// Which files each named place holds: every file shot within PLACE_NEAR of a spot with that name.
function places_files(): void {
    places_init(); $db = db();
    $db->exec('BEGIN'); $db->exec('DELETE FROM place_files');
    $ins = $db->prepare('INSERT OR IGNORE INTO place_files (name, path) SELECT ?, path FROM gps WHERE lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?');
    $r = $db->query('SELECT name, lat, lon FROM place_names');
    while ($p = $r->fetchArray(SQLITE3_ASSOC)) {
        [$dy, $dx] = place_box((float)$p['lat']);
        $ins->bindValue(1, $p['name']);
        foreach ([$p['lat'] - $dy, $p['lat'] + $dy, $p['lon'] - $dx, $p['lon'] + $dx] as $i => $v) $ins->bindValue($i + 2, $v, SQLITE3_FLOAT);
        $ins->execute(); $ins->reset();
    }
    $db->exec('COMMIT');
}
// The places that have a name and footage, by name: for Search's Place filter and for a name typed among the words.
function places_names(): array {
    places_init(); $out = [];
    $r = db()->query('SELECT name, COUNT(*) n FROM place_files GROUP BY name ORDER BY name COLLATE NOCASE');
    while ($x = $r->fetchArray(SQLITE3_ASSOC)) $out[] = $x;
    return $out;
}
// place=<names>: footage shot at each of these places.
function places_where(array $with, array &$where, array &$args): void {
    foreach ($with as $n) { $where[] = 'EXISTS (SELECT 1 FROM place_files pf WHERE pf.path = files.path AND pf.name = ?)'; $args[] = $n; }
}
// The spots with no name yet: files shot close together (the first of a spot is its middle; ponytail: a spot is
// gathered round the first file found there, in the order of the paths, which is steady from one look to the next).
function places_spots(): array {
    places_init(); $db = db(); $spots = [];
    $r = $db->query('SELECT g.path, g.lat, g.lon FROM gps g WHERE g.lat IS NOT NULL AND NOT EXISTS (SELECT 1 FROM place_files pf WHERE pf.path = g.path) ORDER BY g.path');
    while ($x = $r->fetchArray(SQLITE3_ASSOC)) {
        $hit = null;
        foreach ($spots as $i => $s) { [$dy, $dx] = $s['box']; if (abs($x['lat'] - $s['lat']) <= $dy && abs($x['lon'] - $s['lon']) <= $dx) { $hit = $i; break; } }
        if ($hit === null) { $spots[] = ['lat' => (float)$x['lat'], 'lon' => (float)$x['lon'], 'box' => place_box((float)$x['lat']), 'n' => 0, 'dirs' => [], 'paths' => []]; $hit = count($spots) - 1; }
        $spots[$hit]['n']++;
        $d = basename(dirname($x['path'])); $spots[$hit]['dirs'][$d] = ($spots[$hit]['dirs'][$d] ?? 0) + 1;
        if (count($spots[$hit]['paths']) < 40) $spots[$hit]['paths'][] = $x['path'];
    }
    usort($spots, fn($a, $b) => $b['n'] <=> $a['n']);
    // for each: the folders most of it is in (what a person knows it by), and a picture when one of its files was described
    require_once __DIR__ . '/analysis.php'; analysis_init();        // (the descriptions' table, on a catalogue that has none yet)
    $st = $db->prepare("SELECT fp, shot FROM moments WHERE path = ? AND kind = 'shot' ORDER BY shot LIMIT 1");
    $out = [];
    foreach (array_slice($spots, 0, 300) as $s) {
        arsort($s['dirs']); $still = null; $one = $s['paths'][0];
        foreach ($s['paths'] as $p) { $st->bindValue(1, $p); $m = $st->execute()->fetchArray(SQLITE3_ASSOC); $st->reset(); if ($m) { $still = $m['fp'] . ':' . $m['shot']; $one = $p; break; } }
        $out[] = ['lat' => round($s['lat'], 6), 'lon' => round($s['lon'], 6), 'n' => $s['n'], 'folders' => array_slice(array_keys($s['dirs']), 0, 4), 'still' => $still, 'file' => $one];
    }
    return $out;
}
// Which files the runner should read next: videos a drone or a phone made (by their name, or the camera written
// in them), not read yet. An Osmo Pocket is a DJI with no GPS: passed by.
// ponytail: by name and camera, not every file: a camera's clip carries no location (1 in 70 at most, measured).
function places_todo(int $n = 400, string $after = ''): array {
    places_init(); $out = [];
    $st = db()->prepare("SELECT f.path FROM files f LEFT JOIN media m ON m.file_id = f.id
        WHERE f.kind = 'video' AND NOT EXISTS (SELECT 1 FROM gps g WHERE g.path = f.path)
          AND (f.name LIKE 'DJI\\_%' ESCAPE '\\' OR f.name LIKE 'IMG\\_%' ESCAPE '\\' OR f.name LIKE 'VID\\_%' ESCAPE '\\' OR f.name LIKE 'PXL\\_%' ESCAPE '\\'
               OR m.camera LIKE '%iphone%' OR m.camera LIKE 'Apple%' OR m.camera LIKE '%DJI%' OR m.camera LIKE 'FC%' OR m.camera LIKE '%samsung%' OR m.camera LIKE '%Google%' OR m.camera LIKE '%GoPro%')
          AND COALESCE(m.camera, '') NOT LIKE '%Osmo%' AND COALESCE(m.camera, '') NOT LIKE '%Pocket%'
          AND f.path > ?
        ORDER BY f.path LIMIT " . (int)$n);
    $st->bindValue(1, $after); $r = $st->execute();
    while ($x = $r->fetchArray(SQLITE3_NUM)) $out[] = $x[0];
    return $out;
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'places.php') return;      // used as a library by search.php and import.php
require_once __DIR__ . '/auth.php';
header('Cache-Control: no-store');
if (!empty($_GET['todo'])) {
    header('Content-Type: text/plain; charset=utf-8');
    if (!at_this_mac() && !signed_in()) { http_response_code(403); exit; }
    places_import();
    echo implode("\n", places_todo(400, (string)($_GET['after'] ?? '')));      // after=<path>: from where the runner's last look stopped
    exit;
}
header('Content-Type: application/json');
$say = fn(array $a) => print(json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
if (!signed_in()) { http_response_code(403); $say(['error' => 'Sign in to Manage first.']); exit; }
places_import(); $db = db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/activity.php';
    if (isset($_POST['forget'])) {
        $name = trim((string)$_POST['forget']);
        $st = $db->prepare('DELETE FROM place_names WHERE name = ? COLLATE NOCASE'); $st->bindValue(1, $name); $st->execute();
        if (!$db->changes()) { http_response_code(404); $say(['error' => 'No place has that name.']); exit; }
        places_files(); activity_add('changed', "Took the name $name off a place (its footage and where it was shot stay)");
        $say(['ok' => true, 'said' => "The name $name is taken off."]); exit;
    }
    $name = trim(preg_replace('/\s+/', ' ', preg_replace('/[\x00-\x1f,]/', ' ', (string)($_POST['name'] ?? ''))));      // (no comma: names are listed with them)
    $lat = (float)($_POST['lat'] ?? 0); $lon = (float)($_POST['lon'] ?? 0);
    if ($name === '' || mb_strlen($name) > 80) { http_response_code(400); $say(['error' => 'A place needs a name (80 letters at most).']); exit; }
    [$dy, $dx] = place_box($lat);
    $st = $db->prepare('SELECT COUNT(*) FROM gps WHERE lat BETWEEN ? AND ? AND lon BETWEEN ? AND ?');
    foreach ([$lat - $dy, $lat + $dy, $lon - $dx, $lon + $dx] as $i => $v) $st->bindValue($i + 1, $v, SQLITE3_FLOAT);
    if (!(int)$st->execute()->fetchArray(SQLITE3_NUM)[0]) { http_response_code(404); $say(['error' => 'No footage was shot there.']); exit; }
    // a name already given keeps the letters it was given with ("central park" joins "Central Park")
    $st = $db->prepare('SELECT name FROM place_names WHERE name = ? COLLATE NOCASE LIMIT 1'); $st->bindValue(1, $name);
    $name = $st->execute()->fetchArray(SQLITE3_NUM)[0] ?? $name;
    $st = $db->prepare('INSERT INTO place_names (name, lat, lon) VALUES (?, ?, ?)');
    $st->bindValue(1, $name); $st->bindValue(2, $lat, SQLITE3_FLOAT); $st->bindValue(3, $lon, SQLITE3_FLOAT); $st->execute();
    places_files();
    $st = $db->prepare('SELECT COUNT(*) FROM place_files WHERE name = ?'); $st->bindValue(1, $name);
    $n = (int)$st->execute()->fetchArray(SQLITE3_NUM)[0];
    activity_add('changed', "Named a place: $name (" . number_format($n) . ' file' . ($n === 1 ? '' : 's') . ' shot there)');
    $say(['ok' => true, 'said' => "$name ✓ " . number_format($n) . ' file' . ($n === 1 ? '' : 's') . ' shot there are found by that name in Search.']); exit;
}
$named = []; $r = $db->query('SELECT pn.name, COUNT(DISTINCT pn.id) spots, (SELECT COUNT(*) FROM place_files pf WHERE pf.name = pn.name) n, MIN(pn.lat) lat, MIN(pn.lon) lon
                              FROM place_names pn GROUP BY pn.name ORDER BY pn.name COLLATE NOCASE');
while ($x = $r->fetchArray(SQLITE3_ASSOC)) $named[] = $x;
$say(['spots' => places_spots(), 'named' => $named,
      'read' => (int)$db->querySingle('SELECT COUNT(*) FROM gps'), 'with' => (int)$db->querySingle('SELECT COUNT(*) FROM gps WHERE lat IS NOT NULL'),
      'todo' => count(places_todo(100000))]);
