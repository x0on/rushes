<?php
// search.php — the query endpoint. Returns JSON, not a 102 MB download.
//
//   search.php?q=DJI_0002&kind=video&limit=200&offset=0
//   search.php?in=library/music          a section by what files are (labels.php), with or without words
//
// Every word must match somewhere in the path, which is how the old page
// behaved and what people expect. Counts per kind come back with the results
// so the filter chips can show true numbers without a second query.

header('Content-Type: application/json');

// Never die silently. A PHP fatal prints nothing by default, so the page got
// a blank body and had nothing to show. This turns any fatal — including an
// uncaught exception — into JSON the page can print.
register_shutdown_function(function () {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
        echo json_encode(['error' => $e['message'] .
            ' (' . basename($e['file']) . ' line ' . $e['line'] . ')']);
    }
});

require_once __DIR__ . '/schema.php';
db_init();   // new tables (the media ledger) exist before the first search
require_once __DIR__ . '/analysis.php';
analysis_init();   // the moments table, so a file can show the first still the model looked at
require_once __DIR__ . '/labels.php';
// Labels (and the versions of each piece) are kept by sync.php; after an update that changed
// the rules they are made again here once, so the first search already groups versions
if (meta_get('label_rules', '') !== LABEL_RULES) labels_refresh();

// shots=<fingerprint>: every shot of one video, for the panel and the big view
if (preg_match('/^[0-9a-f]{24}$/', (string)($_GET['shots'] ?? ''))) {
    echo json_encode(['shots' => analysis_shots($_GET['shots'])], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE); exit;
}
// facets=1: what the Filters panel can offer from this archive: its years, and the moods the AI used most
if (!empty($_GET['facets'])) {
    $years = []; $r = db()->query("SELECT year, COUNT(*) n FROM files WHERE year IS NOT NULL AND year != '' GROUP BY year ORDER BY year DESC");
    while ($x = $r->fetchArray(SQLITE3_ASSOC)) $years[] = $x;
    $moods = []; $r = db()->query("SELECT mood FROM moments WHERE kind = 'shot' AND mood != ''");
    while ($x = $r->fetchArray(SQLITE3_NUM))
        foreach (preg_split('/\s*,\s*/', strtolower($x[0])) as $w) if ($w !== '') $moods[$w] = ($moods[$w] ?? 0) + 1;
    arsort($moods);
    // the people named in Manage → People, for the With and Without filters (none until someone is named)
    require_once __DIR__ . '/people.php';
    // the places named in Manage → Places (where a drone or a phone says it was), for the Place filter
    require_once __DIR__ . '/places.php';
    echo json_encode(['years' => $years, 'moods' => array_slice(array_keys($moods), 0, 12), 'who' => people_names(), 'places' => places_names()]); exit;
}
$q      = trim($_GET['q'] ?? '');
// A name typed among the words is that person (0.16.1): "ana ruiz park" is the park footage Ana Ruiz is in.
// The whole name as it was given in Manage → People, in any case; the rest of the words are searched as ever.
require_once __DIR__ . '/people.php';
$asked = $q; $whoq = [];
if ($q !== '') foreach (people_names() as $pn) {
    $cut = preg_replace('/(?<![\p{L}\d])' . preg_quote($pn['name'], '/') . '(?![\p{L}\d])/iu', ' ', $q, 1, $hit);
    if ($hit) { $whoq[] = $pn['name']; $q = trim(preg_replace('/\s+/', ' ', (string)$cut)); }
} else people_init();                           // the rows below say who is in each file
// A place's name among the words is that place (0.18.6), the same way: "central park sunset".
require_once __DIR__ . '/places.php';
$placeq = [];
if ($q !== '') foreach (places_names() as $pn) {
    $cut = preg_replace('/(?<![\p{L}\d])' . preg_quote($pn['name'], '/') . '(?![\p{L}\d])/iu', ' ', $q, 1, $hit);
    if ($hit) { $placeq[] = $pn['name']; $q = trim(preg_replace('/\s+/', ' ', (string)$cut)); }
} else places_init();
$kind   = $_GET['kind'] ?? '';
$dept   = $_GET['dept'] ?? '';
$limit  = min(max((int)($_GET['limit'] ?? 200), 1), 1000);
$offset = max((int)($_GET['offset'] ?? 0), 0);

$where = []; $args = [];
// Each word must appear somewhere in the path, or in the camera or reel the
// file itself names (a search for "FX6" or "A001"). ESCAPE goes on every LIKE, so
// a search for "50%" or "a_b" looks for those characters rather than acting
// as a wildcard.
// The camera and reel are looked up once in the media ledger (a small table), not joined to every file:
// with "OR media.camera LIKE" in the same condition, each of the catalogue's rows waited for its media row.
[$where, $args] = name_hits(preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY));     // fast.php: looked up, not read through
$words = count($where); $wargs = count($args);     // the conditions after these are filters: moments obey them too
// +kind: not by the kind index (a quarter of the catalogue fetched out of order is slower than reading it through)
if ($kind !== '' && $kind !== 'all') { $where[] = '+kind = ?'; $args[] = $kind; }
// where=ARCHIVE: only under a folder of that name (the Filters panel's Where)
if (($place = (string)($_GET['where'] ?? '')) !== '') {
    $where[] = "files.path LIKE ? ESCAPE '\\'"; $args[] = '%/' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $place) . '/%';
}
if ($dept !== '')                   { $where[] = 'dept = ?'; $args[] = $dept; }
// The Filters panel. Within a section any of the choices; between sections, all of them.
$pick = fn(string $k, array $known) => array_values(array_intersect(explode(',', (string)($_GET[$k] ?? '')), array_keys($known)));
$any  = function (array $chosen, array $known) { return $chosen ? '(' . implode(' OR ', array_map(fn($c) => $known[$c], $chosen)) . ')' : ''; };
// what the file is, from the media ledger: its shape, resolution and length
$big = 'MAX(media.width, media.height)'; $small = 'MIN(media.width, media.height)';
foreach ([
    'orient' => ['h' => 'media.width > media.height * 1.1', 'v' => 'media.height > media.width * 1.1',
                 's' => 'media.width BETWEEN media.height * 0.9 AND media.height * 1.1'],
    'res'    => ['4k' => "($big >= 3800 OR $small >= 2100)", 'hd' => "($big < 3800 AND $small < 2100 AND $small >= 1060)", 'sd' => "$small < 1060"],
    'len'    => ['s' => 'media.duration < 10', 'm' => 'media.duration >= 10 AND media.duration < 60',
                 'l' => 'media.duration >= 60 AND media.duration < 300', 'xl' => 'media.duration >= 300'],
] as $k => $known) if ($c = $any($pick($k, $known), $known)) $where[] = $c;
if ($years = array_filter(explode(',', (string)($_GET['year'] ?? '')), fn($y) => preg_match('/^\d{4}$/', $y))) {
    $where[] = 'files.year IN (' . implode(',', array_fill(0, count($years), '?')) . ')'; array_push($args, ...$years);
}
if (($ai = (string)($_GET['ai'] ?? '')) === 'only' || $ai === 'none')
    $where[] = ($ai === 'none' ? 'NOT ' : '') . "EXISTS (SELECT 1 FROM labels l WHERE l.path = files.path AND l.label = 'ai')";   // by the file's path (indexed), as the cache check
// what is in the footage, from the descriptions: a shot that is all of these
$cond = []; $cargs = [];
foreach ([
    'shot'   => ['close' => "shot_size IN ('close-up','extreme-close-up')", 'medium' => "shot_size = 'medium'",
                 'full' => "shot_size = 'full'", 'wide' => "shot_size IN ('wide','extreme-wide')"],
    'people' => ['none' => "people = 'none'", 'one' => "people = 'one'", 'two' => "people = 'two'", 'few' => "people IN ('few','crowd','many')"],
    'light'  => ['day' => "light = 'daylight'", 'artificial' => "light = 'artificial'", 'golden' => "light = 'sunrise-sunset'",
                 'night' => "light IN ('dusk','night')"],
] as $k => $known) if ($c = $any($pick($k, $known), $known)) $cond[] = $c;
if ($moods = array_filter(explode(',', strtolower((string)($_GET['mood'] ?? ''))), fn($m) => preg_match('/^[a-z -]{2,30}$/', $m))) {
    $cond[] = '(' . implode(' OR ', array_fill(0, count($moods), "mood LIKE ?")) . ')';
    foreach ($moods as $m) $cargs[] = "%$m%";
}
$cond = implode(' AND ', $cond);
$condAt = -1; $condArg = 0;                                  // where that filter sits, so the videos' own check can leave it out
if ($cond !== '') { $condAt = count($where); $condArg = count($args); $where[] = "files.path IN (SELECT path FROM moments WHERE kind = 'shot' AND $cond)"; array_push($args, ...$cargs); }
// What each file is (labels.php): Deliverables, the stock library and its parts, AI-generated,
// Photos, Design … from names, folders and sizes, wherever the files are; nothing is moved.
// p=<path>: that one file (the panel, for a video found by what it shows)
if (($one = (string)($_GET['p'] ?? '')) !== '') { $where[] = 'files.path = ?'; $args[] = $one; }
// v=<key>: every version of one piece (labels.php version_of), for the panel beside the results
if (($v = (string)($_GET['v'] ?? '')) !== '') { $where[] = 'EXISTS (SELECT 1 FROM labels l WHERE l.path = files.path AND l.vkey = ?)'; $args[] = $v; }
// who=<names>, whonot=<names>: footage with each of these named people in it, and with none of those (Manage → People).
// Without means Rushes did not find them in it: a face turned away, or between two stills, is not seen.
$names = function (string $k): array { return array_values(array_filter(array_map('trim', explode(',', (string)($_GET[$k] ?? ''))), 'strlen')); };
people_where(array_values(array_unique(array_merge($names('who'), $whoq))), $names('whonot'), $where, $args);
// place=<names>: footage shot at each of these places (Manage → Places)
places_where(array_values(array_unique(array_merge($names('place'), $placeq))), $where, $args);
// dir=<folder>: what is directly in that folder, as Finder shows it (Open folder in Search): its files here,
// its folders listed beside them (below). By the range of paths under it, which the index on path answers.
$dir = rtrim((string)($_GET['dir'] ?? ''), '/');
if ($dir !== '') {
    $where[] = "files.path >= ? AND files.path < ? AND instr(substr(files.path, ?), '/') = 0";
    array_push($args, $dir . '/', $dir . '0', strlen($dir) + 2);          // '0' is the character after '/'
}
// pull=<slug>: the clips of a pull, in the pull's order (0.18.16: choosing a pull shows what is in it, as a search shows what it found)
$pullId = 0; $pullRoot = '';
if (($_GET['pull'] ?? '') !== '') {
    $st = db()->prepare('SELECT id FROM pulls WHERE slug = ?'); $st->bindValue(1, (string)$_GET['pull']);
    $pullId = (int)($st->execute()->fetchArray(SQLITE3_NUM)[0] ?? 0);
    if (!$pullId) { echo json_encode(['error' => 'That pull is not here any more.']); exit; }
    $pullRoot = archive_dir() . '/';
    $where[] = "files.path IN (SELECT CASE WHEN substr(rel, 1, 1) = '/' THEN rel ELSE ? || rel END FROM pull_items WHERE pull_id = ?)";      // a drive's file is kept whole (pulls.php)
    array_push($args, $pullRoot, $pullId);
}
$in = (string)($_GET['in'] ?? ''); $inAt = -1;
if ($in !== '') {
    if (!isset(LABEL_SHOWN[$in])) { echo json_encode(['error' => 'unknown section: ' . $in]); exit; }
    labels_refresh();                                       // files new since the last look get theirs first
    $want = LABEL_SHOWN[$in];
    $inAt = count($where);                                   // where the section's filter sits (the videos' check asks it per file)
    $where[] = 'files.path IN (SELECT path FROM labels WHERE label IN (' . implode(',', array_fill(0, count($want), '?')) . '))';   // a list made once: a section is often opened with no words, and asking per file was slower then
    array_push($args, ...$want);
}

$nothing = $where === [];
// A cache (an app's previews and renders, rebuilt by itself: labels.php) is not footage: never part of Search
if (!$nothing) $where[] = "NOT EXISTS (SELECT 1 FROM labels c WHERE c.path = files.path AND c.label = 'cache')";   // asked per file by its path (indexed): NOT IN made the whole list of cache files again each time it ran
// With a word the index of paths knows (fast.php), the few files it gives are where the search starts, and the
// filters are asked of those: the + keeps SQLite from starting at a filter's list instead (a mood is on 80,000 videos)
if (strpos(implode(' ', array_slice($where, 0, $words)), 'files_fast') !== false)
    foreach ($where as $i => $w) if ($i >= $words) $where[$i] = preg_replace('/^(NOT )?files\.path IN \(/', '$1+files.path IN (', $w);
$sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
// Sort by: as found (the folder order for files, best match first for videos), newest, oldest, largest, longest, name
$sort  = (string)($_GET['sort'] ?? '');
$order = ['new' => 'files.year IS NULL, files.year DESC, media.recorded DESC, files.path', 'old' => 'files.year IS NULL, files.year, media.recorded, files.path',
          'big' => 'files.bytes DESC, files.path', 'long' => 'media.duration IS NULL, media.duration DESC, files.path', 'name' => 'files.name COLLATE NOCASE, files.path'][$sort]
         ?? ($pullId ? '(SELECT pos FROM pull_items pi WHERE pi.pull_id = ' . $pullId . ' AND pi.rel IN (files.path, substr(files.path, ' . (strlen($pullRoot) + 1) . '))), files.path' : 'files.path');

$bind = function (SQLite3Stmt $s, array $a) {
    foreach ($a as $i => $v) $s->bindValue($i + 1, $v);
};

$db = db();
$t0 = microtime(true);

if ($nothing) {
    echo json_encode(['q' => '', 'total' => 0, 'bytes' => 0,
        'counts' => ['all' => 0], 'rows' => [], 'dir' => '', 'dirs' => null, 'offset' => 0, 'limit' => $limit,
        'ms' => 0, 'indexed' => (int)meta_get('files_imported', '0'),
        'imported' => (int)meta_get('imported_at', '0')]);
    exit;
}

// only=videos: the next page of videos found by what they show (the files are on the page already);
// only=files: the next page of files (the videos are). Each asks for its own part alone.
$only = (string)($_GET['only'] ?? '');
$rows = []; $counts = ['all' => 0]; $bytes = 0;
if ($only !== 'videos') {
    // byname=1: the files found by their names alone. A video found by what it shows (every word somewhere in it,
    // as analysis_videos() finds it) is on the videos' pages already; here it is left out, so every result is on
    // one page only and the pages can be counted. Asked per file by its path (moments are indexed by it).
    $fsql = $sql; $fargs = $args;
    $typed = preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY);
    if (($_GET['byname'] ?? '') === '1' && $typed) {
        analysis_init();
        // the + keeps SQLite on the file's own moments (by its path): without it, it walked every moment the word is
        // in, again for each file (84 seconds for one search of a pretend archive as large as a real one)
        $said = array_map(fn($w) => word_hit($w, 'm'), $typed);
        $fsql .= ($fsql ? ' AND ' : ' WHERE ') . 'NOT (' . implode(' AND ', array_map(fn($h) =>
            "EXISTS (SELECT 1 FROM moments m WHERE m.path = files.path AND m.kind != 'failed' AND +$h[0])", $said)) . ')';
        array_push($fargs, ...array_column($said, 1));
    }
    // the rows: first which ones, in order, then what is said of each, for those alone (0.18.28). Asked in one go,
    // SQLite worked out who is in it, its still and its versions for every file found, to show 120 of them
    $st = $db->prepare("SELECT files.path, name, ext, kind, bytes, year, event, dept,
                               width, height, fps, codec, duration, proxy_at, recorded, timecode, reel, camera, asis,
                               (SELECT group_concat(place || '|' || present || '|' || checked, ';') FROM copies WHERE file_id = files.id) AS copies,
                               (SELECT fp || ':' || shot FROM moments WHERE moments.path = files.path AND kind = 'shot' ORDER BY shot LIMIT 1) AS still,
                               (SELECT group_concat(name) FROM person_files pf WHERE pf.path = files.path) AS who,
                               (SELECT group_concat(name) FROM place_files lf WHERE lf.path = files.path) AS place,
                               lb.vkey, lb.vrank, (SELECT COUNT(*) FROM labels x WHERE x.vkey = lb.vkey) AS versions, lb.label AS what, lb.why AS what_why
                        FROM (SELECT files.id AS i FROM files LEFT JOIN media ON media.file_id = files.id$fsql ORDER BY $order LIMIT ? OFFSET ?) page
                        CROSS JOIN files ON files.id = page.i LEFT JOIN media ON media.file_id = files.id LEFT JOIN labels lb ON lb.path = files.path ORDER BY $order");
    $bind($st, $fargs);
    $st->bindValue(count($fargs) + 1, $limit, SQLITE3_INTEGER);
    $st->bindValue(count($fargs) + 2, $offset, SQLITE3_INTEGER);
    $res = $st->execute();
    if ($res === false) { echo json_encode(['error' => 'rows query: ' . $db->lastErrorMsg()]); exit; }
    // On a Mac, the archive itself is a drive that can be unplugged
    $arch_away = on_mac() && !is_dir(archive_dir());
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        // a file on a drive kept where it is: which drive, and whether it is plugged in now
        if ($d = drive_of($r['path'])) { $r['drive'] = (string)$d['name']; $r['away'] = empty($d['connected']); }
        elseif ($arch_away && str_starts_with($r['path'], archive_dir() . '/')) { $r['drive'] = basename(archive_dir()); $r['away'] = true; }
        $rows[] = $r;
    }

    // true totals, and per-kind counts for the chips — one scan, not five
    $cs = $db->prepare("SELECT kind, COUNT(*) c, SUM(bytes) b FROM files LEFT JOIN media ON media.file_id = files.id$fsql GROUP BY +kind");   // +kind: read the files in their own order; by the kind index, each row was fetched out of order (four times slower)
    $bind($cs, $fargs);
    $cr = $cs->execute();
    if ($cr === false) { echo json_encode(['error' => 'counts query: ' . $db->lastErrorMsg()]); exit; }
    while ($r = $cr->fetchArray(SQLITE3_ASSOC)) {
        $counts[$r['kind']] = (int)$r['c'];
        $counts['all'] += (int)$r['c'];
        $bytes += (int)$r['b'];
    }

}

// What the footage shows and what was said, when it has been described. Every video found is counted and
// can be reached: a page of VPAGE at a time (voffset), best match first or in the order asked for. Nothing
// found is left out: a count that stopped at the first page read as "only 119 videos show police".
// ponytail: every video found is listed and checked again for each page (about a second for 16,000 videos);
// kept between pages if a search ever finds so many that it shows.
defined('VPAGE') || define('VPAGE', 120);
$voffset = max((int)($_GET['voffset'] ?? 0), 0);
$moments = ['count' => 0, 'moments' => 0, 'rows' => [], 'offset' => $voffset, 'page' => VPAGE];
if ($only !== 'files' && ($q !== '' || $cond !== '') && in_array($kind, ['', 'all', 'video', 'image'], true)) {   // photos are found by what they show too (0.18.2: the Images tab looked at names only)
    try {
        $found = analysis_videos($q, PHP_INT_MAX, $cond, $cargs)['rows'];
        // the file each video is (its length, shape, size and dates: the tile says them, and they sort), and the
        // filters that are on (where, what it is, never a cache file): asked for 500 videos at a time, once
        // (not "what is in the footage" again: the videos were found by it already, and its list was made anew for every 500)
        $fw = $where; $fa = $args;
        if ($inAt >= 0) $fw[$inAt] = 'EXISTS (SELECT 1 FROM labels l WHERE l.path = files.path AND l.label IN (' . implode(',', array_fill(0, count(LABEL_SHOWN[$in]), '?')) . '))';
        if ($condAt >= 0) { array_splice($fw, $condAt, 1); array_splice($fa, $condArg, count($cargs)); }
        $fw = array_slice($fw, $words); $fa = array_slice($fa, $wargs); $file = [];
        foreach (array_chunk(array_values(array_unique(array_column($found, 'path'))), 500) as $some) {
            $st = $db->prepare('SELECT files.path, files.kind AS fkind, files.year, files.bytes, media.duration, media.width, media.height, media.recorded, media.proxy_at, media.asis
                FROM files LEFT JOIN media ON media.file_id = files.id WHERE files.path IN (' . implode(',', array_fill(0, count($some), '?')) . ')'
                . ($fw ? ' AND ' . implode(' AND ', $fw) : ''));
            $bind($st, array_merge($some, $fa));
            $r = $st->execute();
            while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) $file[$x['path']] = $x;
        }
        $vrows = [];
        foreach ($found as $m) if (isset($file[$m['path']])) $vrows[] = $m + ['name' => basename($m['path'])] + $file[$m['path']];
        $moments['count'] = count($vrows);
        // how many of each kind were found: the tabs count videos as videos and photos as photos
        $moments['kinds'] = array_count_values(array_column($vrows, 'fkind')) ?: new stdClass;
        $moments['moments'] = array_sum(array_map(fn($m) => count($m['found']), $vrows));
        $by = ['new' => fn($m) => [-(int)($m['year'] ?? 0), $m['recorded'] ?? ''], 'old' => fn($m) => [(int)($m['year'] ?? 9999), $m['recorded'] ?? ''],
               'big' => fn($m) => -(int)($m['bytes'] ?? 0), 'long' => fn($m) => -(float)($m['duration'] ?? 0), 'name' => fn($m) => strtolower($m['name'])][$sort] ?? null;
        if ($by) usort($vrows, fn($a, $b) => $by($a) <=> $by($b));
        // Best match first, and photos among the videos, not after them: a video has many moments and a photo one,
        // so by moments alone 435 photos began on page 6 of 18. Each kind keeps its own order; the kinds are dealt
        // out evenly through the pages (viewer.js does the same).
        // ponytail: dealt by share, not scored against each other; a common score if the mix ever reads wrong.
        elseif (count($moments['kinds'] instanceof stdClass ? [] : $moments['kinds']) > 1) {
            $at = []; $of = $moments['kinds'];
            foreach ($vrows as &$m) { $m['_o'] = (($at[$m['fkind']] = ($at[$m['fkind']] ?? 0) + 1) - 0.5) / $of[$m['fkind']]; } unset($m);
            usort($vrows, fn($a, $b) => $a['_o'] <=> $b['_o']);
            foreach ($vrows as &$m) unset($m['_o']); unset($m);
        }
        // Words to narrow it with: the tags and themes these videos have most, not the words already typed.
        // Only offered; a click adds the word to the search, and taking it out of the box widens it again.
        if ($voffset === 0) {
            $typed = array_flip(preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY)); $n = [];
            foreach ($vrows as $m)
                // single words only ("parks & recreation" offers parks, and recreation): a chip adds one word to the search,
                // and a sign like & is not a word anything contains
                foreach (array_unique(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($m['tags'] . ' ' . $m['themes']), -1, PREG_SPLIT_NO_EMPTY)) as $w)
                    if (!isset($typed[$w]) && mb_strlen($w) > 2 && !in_array($w, ['and', 'the', 'for', 'with'], true)) $n[$w] = ($n[$w] ?? 0) + 1;
            arsort($n);
            // a word every video has narrows nothing; one only a single video has is not a direction
            $n = array_filter($n, fn($c) => $c > 1 && $c < count($vrows));
            $moments['suggest'] = array_map(fn($w, $c) => [(string)$w, $c], array_keys(array_slice($n, 0, 12, true)), array_slice($n, 0, 12));
        }
        $page = array_slice($vrows, $voffset, VPAGE);
        // which piece each video is a version of, so a shot found in v2 and v3 shows once (this page's only)
        $vs = $db->prepare('SELECT vkey, vrank, (SELECT COUNT(*) FROM labels x WHERE x.vkey = labels.vkey) n FROM labels WHERE path = ?');
        foreach ($page as &$m) {
            $vs->bindValue(1, $m['path']); $r = $vs->execute()->fetchArray(SQLITE3_ASSOC) ?: []; $vs->reset();
            $m['vkey'] = $r['vkey'] ?? null; $m['vrank'] = (int)($r['vrank'] ?? 0); $m['versions'] = (int)($r['n'] ?? 0);
        }
        unset($m);
        $moments['rows'] = $page;
    } catch (Throwable $e) { $moments['error'] = $e->getMessage(); }
}

// the folders directly in it, each with how many files are anywhere under it (never a cache folder's files)
// ponytail: reads every path under the folder to count; about a second at the top of a 400,000-file archive.
// Keep a table of folders if opening the top of a drive ever feels slow.
$dirs = null;
if ($dir !== '' && $only === '') {
    $dirs = [];
    $st = $db->prepare("SELECT substr(path, ?1, instr(substr(path, ?1), '/') - 1) AS d, COUNT(*) AS n FROM files
                        WHERE path >= ?2 AND path < ?3 AND instr(substr(path, ?1), '/') > 0
                          AND NOT EXISTS (SELECT 1 FROM labels c WHERE c.path = files.path AND c.label = 'cache')
                        GROUP BY d ORDER BY d COLLATE NOCASE");
    $st->bindValue(1, strlen($dir) + 2, SQLITE3_INTEGER); $st->bindValue(2, $dir . '/'); $st->bindValue(3, $dir . '0');
    $r = $st->execute();
    while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) $dirs[] = ['name' => (string)$x['d'], 'n' => (int)$x['n']];
}

echo json_encode([
    'moments'  => $moments,
    'q'        => $asked, 'whoq' => $whoq, 'placeq' => $placeq,
    'total'    => $counts['all'],
    'bytes'    => $bytes,
    'counts'   => $counts,
    'rows'     => $rows,
    'dir'      => $dir, 'dirs' => $dirs,
    'offset'   => $offset,
    'limit'    => $limit,
    'ms'       => round((microtime(true) - $t0) * 1000, 1),
    'indexed'  => (int)meta_get('files_imported', '0'),
    'imported' => (int)meta_get('imported_at', '0'),
], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);      // one name in a broken encoding never empties the whole answer
