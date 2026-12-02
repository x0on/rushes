<?php
// people.php — who is in the footage (Manage → People). Signed in, to read as to change.
//
// The helper finds every face in the stills of described files and puts faces that look alike in a group
// (analyze.py --faces-pass → _rushes/analysis/_faces/groups). A group is most likely one person, and is nobody
// until a person here says who: nothing here is in Search until it has a name. This page's rules:
//
//   - a group shows here only when it is in more than one video (someone in one video is a passer-by);
//   - Name it: it becomes a person, found in Search's With / Without filters;
//   - Discard it: it leaves this page for good and is never in Search (kept as discarded, so the same face
//     does not come back as a new group);
//   - Not this person: one face taken out of its group (a group that mixed two people);
//   - Same person: a group given the name someone already has is joined to theirs (one person the grouping split);
//   - Forget: a name or a discard taken back; the group is as it was found.
//
//   GET                              the groups to name (?tab=named|discarded for those), a page at a time
//   POST action=name gid= name=      POST action=discard gid=      POST action=forget gid=
//   POST action=notthis gid= fp= shot= x=       POST action=putback gid= fp= shot= x=  (its undo)
//
// Search asks people_where() (search.php: who=, whonot=) and people_names() (its filter's list).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/analysis.php';

function people_init(): void {
    static $done = false; if ($done) return; $done = true;
    $db = db();
    $db->exec('CREATE TABLE IF NOT EXISTS face_seen (gid INTEGER, fp TEXT, shot INTEGER, x REAL, y REAL, w REAL, h REAL, score REAL)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_seen_gid ON face_seen (gid)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_seen_fp ON face_seen (fp)');
    $db->exec("CREATE TABLE IF NOT EXISTS people (gid INTEGER PRIMARY KEY, name TEXT NOT NULL DEFAULT '', state TEXT NOT NULL)");   // state: named | discarded
    $db->exec('CREATE TABLE IF NOT EXISTS face_same (gid INTEGER PRIMARY KEY, into_gid INTEGER NOT NULL)');
    $db->exec('CREATE TABLE IF NOT EXISTS face_out (fp TEXT, shot INTEGER, x REAL, PRIMARY KEY (fp, shot, x))');
    $db->exec('CREATE TABLE IF NOT EXISTS face_meta (k TEXT PRIMARY KEY, v TEXT)');
    // what Search asks: which files a named person is in (made again whenever a name or a group changes)
    $db->exec('CREATE TABLE IF NOT EXISTS person_files (name TEXT, path TEXT, PRIMARY KEY (name, path)) WITHOUT ROWID');
}

// The groups as the helper last wrote them: this machine's copy first, else the archive's ('' when there is none yet)
function people_groups_file(): string {
    foreach ([analysis_local_dir(), analysis_dir()] as $d) if (is_readable("$d/_faces/groups")) return "$d/_faces/groups";
    return '';
}

// Reads the groups in when the helper has written them again. Names, discards and the rest are not in that file:
// they are kept here, by the group's number, which never changes.
function people_import(): void {
    people_init();
    $f = people_groups_file(); if ($f === '') return;
    $db = db(); $stamp = filemtime($f) . ':' . filesize($f);
    if ($db->querySingle("SELECT v FROM face_meta WHERE k = 'groups'") === $stamp) return;
    $g = json_decode((string)file_get_contents($f), true);
    if (!is_array($g) || !isset($g['groups']) || !is_array($g['groups'])) return;       // half-written or not ours: tried again next time
    $db->exec('BEGIN');
    $db->exec('DELETE FROM face_seen');
    $ins = $db->prepare('INSERT INTO face_seen (gid, fp, shot, x, y, w, h, score) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($g['groups'] as $gid => $faces) foreach ($faces as $x) {
        if (!is_array($x) || count($x) < 7 || !preg_match('/^[0-9a-f]{24}$/', (string)$x[0])) continue;
        $ins->bindValue(1, (int)$gid, SQLITE3_INTEGER); $ins->bindValue(2, (string)$x[0]); $ins->bindValue(3, (int)$x[1], SQLITE3_INTEGER);
        for ($i = 2; $i <= 6; $i++) $ins->bindValue($i + 2, (float)$x[$i], SQLITE3_FLOAT);
        $ins->execute(); $ins->reset();
    }
    // how far the looking is (0.16.1): files looked at, of how many described
    foreach (['groups' => $stamp, 'looked' => (int)($g['looked'] ?? 0), 'of' => (int)($g['of'] ?? 0)] as $k => $v) {
        $st = $db->prepare('INSERT OR REPLACE INTO face_meta (k, v) VALUES (?, ?)'); $st->bindValue(1, $k); $st->bindValue(2, (string)$v); $st->execute();
    }
    $db->exec('COMMIT');
    people_files();
}

// A group, or the one it was joined to (Same person)
const PEOPLE_EG = 'COALESCE((SELECT into_gid FROM face_same j WHERE j.gid = s.gid), s.gid)';
const PEOPLE_IN = 'NOT EXISTS (SELECT 1 FROM face_out o WHERE o.fp = s.fp AND o.shot = s.shot AND o.x = s.x)';

// Which files each named person is in: every file whose described video has a face of a group with that name.
// Two groups given the same name are the same person.
function people_files(): void {
    people_init(); $db = db();
    $db->exec('BEGIN'); $db->exec('DELETE FROM person_files');
    $db->exec("INSERT OR IGNORE INTO person_files (name, path)
               SELECT DISTINCT p.name, m.path FROM face_seen s JOIN people p ON p.gid = " . PEOPLE_EG . " AND p.state = 'named'
               JOIN moments m ON m.fp = s.fp WHERE " . PEOPLE_IN);
    $db->exec('COMMIT');
}

// The names Search can offer, each with how many files it is in
function people_names(): array {
    people_import();
    $out = []; $r = db()->query('SELECT name, COUNT(*) n FROM person_files GROUP BY name ORDER BY name COLLATE NOCASE');
    while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) $out[] = $x;
    return $out;
}

// Search's With and Without: files with every one of $with in them, and none of $without. Adds to $where and $args.
// Without means "Rushes did not find them in it": a face turned away or between two stills is not seen.
function people_where(array $with, array $without, array &$where, array &$args): void {
    if (!$with && !$without) return;
    people_import();
    foreach ($with as $n)    { $where[] = 'files.path IN (SELECT path FROM person_files WHERE name = ?)'; $args[] = $n; }
    foreach ($without as $n) { $where[] = 'files.path NOT IN (SELECT path FROM person_files WHERE name = ?)'; $args[] = $n; }
}

// The door itself: what it answers, as an array (the tests call this; the page below says it as JSON)
function people_door(): array {
    require_once __DIR__ . '/auth.php';

    if (!signed_in()) { http_response_code(403); return ['error' => 'Sign in to Manage first.']; }
    people_import(); $db = db();
    $root = function (int $gid) use ($db): int { $v = $db->querySingle('SELECT into_gid FROM face_same WHERE gid = ' . $gid); return $v === null ? $gid : (int)$v; };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = (string)($_POST['action'] ?? ''); $gid = $root((int)($_POST['gid'] ?? -1));
        if ($db->querySingle('SELECT COUNT(*) FROM face_seen s WHERE ' . PEOPLE_EG . ' = ' . $gid) == 0) { http_response_code(404); return ['error' => 'That group is not there any more.']; }
        if ($act === 'name') {
            $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
            if ($name === '' || mb_strlen($name) > 80 || str_contains($name, ',')) { http_response_code(400); return ['error' => 'A name of 1 to 80 letters, without a comma.']; }
            // Same person: a name someone already has joins this group to theirs (one person the grouping split)
            $st = $db->prepare("SELECT gid, name FROM people WHERE state = 'named' AND name = ? COLLATE NOCASE AND gid != ?"); $st->bindValue(1, $name); $st->bindValue(2, $gid, SQLITE3_INTEGER);
            $has = $st->execute()->fetchArray(SQLITE3_ASSOC);
            if ($has) {
                $into = (int)$has['gid'];
                $db->exec('BEGIN');
                $db->exec("UPDATE face_same SET into_gid = $into WHERE into_gid = $gid");
                $db->exec("INSERT OR REPLACE INTO face_same (gid, into_gid) VALUES ($gid, $into)");
                $db->exec("DELETE FROM people WHERE gid = $gid");
                $db->exec('COMMIT');
                people_files(); return ['ok' => true, 'said' => "Joined to {$has['name']}: the two groups are one person now."];
            }
            $st = $db->prepare("INSERT OR REPLACE INTO people (gid, name, state) VALUES (?, ?, 'named')"); $st->bindValue(1, $gid, SQLITE3_INTEGER); $st->bindValue(2, $name); $st->execute();
            people_files(); return ['ok' => true, 'said' => "Named $name. Search can now look for footage with or without them."];
        }
        if ($act === 'discard') {
            $db->exec("INSERT OR REPLACE INTO people (gid, name, state) VALUES ($gid, '', 'discarded')");
            people_files(); return ['ok' => true, 'said' => 'Discarded. It will not come back here, and is never in Search.'];
        }
        if ($act === 'forget') {
            $db->exec("DELETE FROM people WHERE gid = $gid");
            people_files(); return ['ok' => true, 'said' => 'Forgotten: the group is as it was found, with no name.'];
        }
        if ($act === 'notthis') {
            $st = $db->prepare('INSERT OR IGNORE INTO face_out (fp, shot, x) SELECT s.fp, s.shot, s.x FROM face_seen s WHERE ' . PEOPLE_EG . ' = ? AND s.fp = ? AND s.shot = ? AND ABS(s.x - ?) < 0.00005');
            $st->bindValue(1, $gid, SQLITE3_INTEGER); $st->bindValue(2, (string)($_POST['fp'] ?? '')); $st->bindValue(3, (int)($_POST['shot'] ?? -1), SQLITE3_INTEGER); $st->bindValue(4, (float)($_POST['x'] ?? -1), SQLITE3_FLOAT);
            $st->execute();
            if (!$db->changes()) { http_response_code(404); return ['error' => 'That face is not in this group.']; }
            people_files(); return ['ok' => true, 'said' => 'Taken out of this group. That one face is not counted as this person.',
                                    'undo' => ['action' => 'putback', 'gid' => $gid, 'fp' => (string)$_POST['fp'], 'shot' => (int)$_POST['shot'], 'x' => (float)$_POST['x']]];
        }
        if ($act === 'putback') {                     // the undo of Not this person
            $st = $db->prepare('DELETE FROM face_out WHERE fp = ? AND shot = ? AND ABS(x - ?) < 0.00005');
            $st->bindValue(1, (string)($_POST['fp'] ?? '')); $st->bindValue(2, (int)($_POST['shot'] ?? -1), SQLITE3_INTEGER); $st->bindValue(3, (float)($_POST['x'] ?? -1), SQLITE3_FLOAT);
            $st->execute();
            if (!$db->changes()) { http_response_code(404); return ['error' => 'That face was not taken out.']; }
            people_files(); return ['ok' => true, 'said' => 'Put back in its group.'];
        }
        http_response_code(400); return ['error' => 'Unknown action.'];
    }

    // The list: groups in more than one video, the ones in most videos first
    $tab = (string)($_GET['tab'] ?? ''); $tab = in_array($tab, ['named', 'discarded'], true) ? $tab : 'new';
    $limit = 40; $offset = max(0, (int)($_GET['offset'] ?? 0));
    $is = $tab === 'new' ? 'p.gid IS NULL' : "p.state = '$tab'";
    $sql = "FROM (SELECT " . PEOPLE_EG . " g, COUNT(*) faces, COUNT(DISTINCT s.fp) videos FROM face_seen s WHERE " . PEOPLE_IN . " GROUP BY g) t
            LEFT JOIN people p ON p.gid = t.g WHERE $is" . ($tab === 'new' ? ' AND t.videos > 1' : '');
    $total = (int)$db->querySingle("SELECT COUNT(*) $sql");
    $groups = [];
    $r = $db->query("SELECT t.g gid, t.faces, t.videos, COALESCE(p.name, '') name $sql ORDER BY " . ($tab === 'named' ? 'p.name COLLATE NOCASE' : 't.videos DESC, t.faces DESC, t.g') . " LIMIT $limit OFFSET $offset");
    // a group's faces to show: the clearest of each video, 14 at most
    // with the file it is from and where its shot starts, so the page can show the whole still and play it there
    $pick = $db->prepare("SELECT s.fp, s.shot, s.x, s.y, s.w, s.h, MAX(s.score) sc, (SELECT m.path FROM moments m WHERE m.fp = s.fp LIMIT 1) path,
                          (SELECT m.start_s FROM moments m WHERE m.fp = s.fp AND m.kind = 'shot' AND m.shot = s.shot LIMIT 1) start FROM face_seen s WHERE " . PEOPLE_EG . " = ? AND " . PEOPLE_IN . " GROUP BY s.fp ORDER BY sc DESC LIMIT 14");
    while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) {
        $pick->bindValue(1, (int)$x['gid'], SQLITE3_INTEGER); $f = $pick->execute(); $x['faces_shown'] = [];
        while ($y = $f->fetchArray(SQLITE3_ASSOC)) { unset($y['sc']); $x['faces_shown'][] = $y; }
        $pick->reset(); $groups[] = $x;
    }
    $count = function (string $w) use ($db): int { return (int)$db->querySingle("SELECT COUNT(*) FROM people WHERE state = '$w'"); };
    return ['tab' => $tab, 'total' => $total, 'offset' => $offset, 'limit' => $limit, 'groups' => $groups,
          'named' => $count('named'), 'discarded' => $count('discarded'),
          'found' => (int)$db->querySingle('SELECT COUNT(*) FROM face_seen'), 'looked' => people_groups_file() !== '',
          'files' => (int)$db->querySingle("SELECT v FROM face_meta WHERE k = 'looked'"), 'of' => (int)$db->querySingle("SELECT v FROM face_meta WHERE k = 'of'"),
          'names' => array_column(people_names(), 'name')];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'people.php') return;      // used as a library by search.php
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(people_door(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
