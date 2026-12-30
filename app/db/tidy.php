<?php
// tidy.php — the tidy-up. What the copies brought into ARCHIVE, and where each
// part of it goes on the shelf.
//
// And what is already in the archive, outside the shelf and outside Rushes'
// own folders (an old server's layout, a drive's own folders): grouped the same
// way from the catalogue, and moved as they are ("here" rows).
//
//   GET                           the proposal, as JSON
//   POST go=1 picks={<folder>: <department>}   approve: writes the plan, queues it
//   POST undo=<record file>       queue putting one tidy-up back
//   ?tree=<folder>  ?matches=1  ?runs=1               the drag view: one level of what waits, what looks like a
//                                                     department, the tidy-ups done (Reorganize → Drag and drop)
//   POST drag=1 token=<t> drops={<folder>: {dept, keep}}  works the plan out once, saying how far (?dragsaid=<t>)
//   POST drag=1 token=<t> go=1                         queues exactly that plan
//
// Where a file goes is read from the ORIGIN record, never from where it sits
// now: footage copied before the records existed was sorted by date and lost
// its folder, but its record still says where it came from. Everything below
// the department keeps the layout it had on the source —
//   share/Departments/Parks & Recreation/2024/Kite Fest/A001.MXF
//   → Library/PARKS/2024/Kite Fest/A001.MXF
// Only the part above the department changes. Nothing is renamed or guessed.
//
// This page only decides. The helper moves, one file at a time, never over
// another file and never while its folder is still being copied, and writes
// every move into a record of its own.
require_once __DIR__ . '/auth.php';
header('Content-Type: application/json');
if (!may_act((string)($_POST['pass'] ?? ''))) { http_response_code(403); echo '{"error":"sign in first"}'; exit; }
@ini_set('memory_limit', '512M');           // ponytail: every record in memory; split by source if it outgrows this

function out(array $a) { echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); exit; }
function bail(int $code, string $why) { http_response_code($code); out(['error' => $why]); }

function origin_dir(): string { return archive_dir() . '/_rushes/origin'; }
// The helper's name for the shelf, which is what the plan is written in.
function shelf_as_helper(): string { return helper_archive() . substr(shelf_dir(), strlen(archive_dir())); }

// Which department a folder name is, or null. An exact name or linked folder
// first, then the same fuzzy match that linked the folders in Structure.
function dept_named(string $c): ?string {
    static $memo = [];
    if (array_key_exists($c, $memo)) return $memo[$c];
    $best = null; $score = 0.75;             // below this it is a guess, and guesses are not made here
    foreach (departments() as $d) {
        $f = ($d['folder'] ?? '') ?: $d['name'];
        if (strcasecmp($c, $d['name']) === 0 || strcasecmp($c, $f) === 0) return $memo[$c] = $d['name'];
        $s = max(dept_match($d['name'], $c), dept_match($f, $c));
        if ($s >= $score && $s > 0) { $best = $d['name']; $score = $s + 1e-9; }
    }
    return $memo[$c] = $best;
}

// Source folders a copy is still working through: queued, not yet copied.
function still_copying(): array {
    $done = [];
    foreach (@file(web_dir() . '/ingest-history.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[1] ?? '') === 'copied') $done[$f[2] ?? ''] = true;
    }
    $busy = [];
    foreach (@file(web_dir() . '/ingest-queue.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if ($f[0] === 'copy' && ($f[1] ?? '') !== '' && !isset($done[$f[1]])) $busy[] = $f[1];
    }
    return $busy;
}

function proposal(): array {
    $area = helper_archive() . '/ARCHIVE/';
    // Every record played forward, oldest first: where each file is now, and
    // where it came from. The same replay the helper does before it moves.
    $at = []; $roots = [];
    if (is_dir(origin_dir()) && !is_readable(origin_dir()))
        bail(500, 'This machine cannot read ' . origin_dir() . ' — give the web server read access to _rushes.');
    $recs = glob(origin_dir() . '/*.tsv') ?: []; sort($recs);
    foreach ($recs as $rec) {
        $h = @fopen($rec, 'r'); if (!$h) continue;
        $root = count($roots);
        while (($l = fgets($h)) !== false) {
            $p = explode("\t", rtrim($l, "\n"));
            if ($p[0] === '# source root') { $roots[$root] = $p[1] ?? ''; continue; }
            if (count($p) < 4 || $p[1] === '' || $p[2] === '') continue;
            if ($p[0] === 'moved') {
                if (isset($at[$p[1]])) { $at[$p[2]] = $at[$p[1]]; unset($at[$p[1]]); }
            } elseif (in_array($p[0], ['copied', 'traced', 'already'], true) && str_starts_with($p[2], $area)) {
                // a file's first real origin wins; "already" only when there is no other
                if (!isset($at[$p[2]]) || ($p[0] !== 'already' && $at[$p[2]][3] === 'already'))
                    $at[$p[2]] = [$p[1], $root, (int)$p[3], $p[0]];
            }
        }
        fclose($h);
    }

    $shelf = shelf_as_helper();
    $busy  = still_copying();
    $g = [];
    foreach ($at as $now => [$src, $ri, $bytes]) {
        if (!str_starts_with($now, $area)) continue;          // on the shelf already
        $root = $roots[$ri] ?? '';
        if ($root === '' || !str_starts_with($src, $root . '/')) $root = dirname($src);
        $parts = explode('/', substr($src, strlen($root) + 1));
        array_pop($parts);                                   // the file itself
        $dept = null; $at_i = -1;
        foreach ($parts as $i => $c) if (($dept = dept_named($c)) !== null) { $at_i = $i; break; }
        if ($dept !== null) {
            // one row per department folder and the folder under it: Parks & Recreation / 2024
            $base = $root . '/' . implode('/', array_slice($parts, 0, $at_i + 1));
            $key  = $base . (isset($parts[$at_i + 1]) ? '/' . $parts[$at_i + 1] : '');
        } else {
            $base = '';
            $key  = $root . '/' . implode('/', array_slice($parts, 0, 2));
            $key  = rtrim($key, '/');
        }
        if (!isset($g[$key])) {
            $g[$key] = ['key' => $key, 'root' => $root, 'base' => $base, 'dept' => $dept,
                        'via' => $dept !== null ? $parts[$at_i] : '', 'n' => 0, 'bytes' => 0,
                        'busy' => false, 'eg' => ''];
            foreach ($busy as $b) if ($b === $key || str_starts_with($key, $b . '/') || str_starts_with($b, $key . '/')) $g[$key]['busy'] = true;
        }
        $g[$key]['n']++; $g[$key]['bytes'] += $bytes;
        if ($g[$key]['eg'] === '') $g[$key]['eg'] = substr($src, strlen($key));
    }
    ksort($g, SORT_NATURAL | SORT_FLAG_CASE);
    $h = here_groups();
    return ['groups' => array_merge(array_values($g), $h), 'shelf' => $shelf, 'records' => count($recs), 'here' => count($h)];
}

// Folders already in the archive that are not filed yet: from the catalogue. Two places:
//   at the top of the archive, outside the shelf (an old server's layout, a drive's own folders);
//   inside a named shelf, its own top folders that are not a department ("VIDEOS/VIDEO from QNAP":
//   whole drives copied onto the shelf, to be filed from there). Never Rushes' own folders, and never
//   a folder Setup says to leave as it is (kept_folders(): a photo library, say).
// Grouped as the records are: a department in the path, that folder and the one under it; none, the
// first two levels at the top (three inside the shelf: the drive, then its folders). here_files()
// calls $each(path, bytes, key, base, dept, via, kind, root) for every such file, so the plan can
// name exactly the files a picked row counted, and no others.
function here_files(callable $each): void {
    require_once __DIR__ . '/schema.php';
    $a = rtrim(archive_dir(), '/'); $L = strlen($a) + 1;
    $kept = array_map('strtolower', kept_folders());
    $names = array_map(fn($d) => strtolower($d['name']), departments());
    $is_dept = fn(string $f) => in_array($f, ['Projects', SHARED], true) || dept_of_folder($f) !== null || in_array(strtolower($f), $names, true);
    $own = fn(string $f) => $f === '' || strpbrk($f[0], '_@.#') !== false || in_array($f, ['ARCHIVE', 'PROXIES'], true);
    $off_shelf = function (string $top) use ($kept, $is_dept, $own) {
        if ($own($top) || in_array(strtolower($top), $kept, true)) return false;   // Rushes' own, hidden, the bin, kept as it is
        if (!shelf_is_top()) return $top !== shelf_name();
        return !$is_dept($top);
    };
    $sh = shelf_is_top() ? '' : shelf_name();
    $tops = []; $inside = [];
    $q = db()->query("SELECT path, bytes, kind FROM files WHERE substr(path, 1, " . $L . ") = '" . SQLite3::escapeString("$a/") . "'");
    while ($r = $q->fetchArray(SQLITE3_ASSOC)) {
        $parts = explode('/', substr($r['path'], $L));
        $root = $a; $levels = 2;
        if ($sh !== '' && $parts[0] === $sh) {
            array_shift($parts); $root = "$a/$sh"; $levels = 3;
            if (count($parts) < 2) continue;                  // a file loose on the shelf: left where it is
            $inside[$parts[0]] ??= !$own($parts[0]) && !$is_dept($parts[0]) && !in_array(strtolower($parts[0]), $kept, true);
            if (!$inside[$parts[0]]) continue;                // a department's folder: filed already
        } else {
            if (count($parts) < 2) continue;                  // a file loose at the top: left where it is
            $tops[$parts[0]] ??= $off_shelf($parts[0]);
            if (!$tops[$parts[0]]) continue;
        }
        array_pop($parts);
        $dept = null; $at_i = -1;
        foreach ($parts as $i => $c) if (($dept = dept_named($c)) !== null) { $at_i = $i; break; }
        if ($dept !== null) {
            $base = "$root/" . implode('/', array_slice($parts, 0, $at_i + 1));
            $key  = $base . (isset($parts[$at_i + 1]) ? '/' . $parts[$at_i + 1] : '');
        } else {
            $base = ''; $key = "$root/" . implode('/', array_slice($parts, 0, $levels));
        }
        $each($r['path'], (int)$r['bytes'], $key, $base, $dept, $dept !== null ? $parts[$at_i] : '', (string)$r['kind'], $root);
    }
}

require_once __DIR__ . '/years.php';     // year_in(), clip_year(), folder_year(): the year a folder goes under

function here_groups(): array {
    $g = []; $clips = [];
    here_files(function ($path, $bytes, $key, $base, $dept, $via, $kind, $root) use (&$g, &$clips) {
        if (!isset($g[$key])) $g[$key] = ['key' => $key, 'root' => $root, 'base' => $base, 'dept' => $dept,
            'via' => $via, 'n' => 0, 'bytes' => 0, 'busy' => false, 'eg' => '', 'here' => true,
            // its folder goes under the department without the drive's name: a drive copied onto a named shelf,
            // or onto the archive's top when the archive itself is the shelf ("VIDEO from QNAP/Kite Fest")
            'flat' => $root === rtrim(archive_dir(), '/') . (shelf_is_top() ? '' : '/' . shelf_name())];
        $g[$key]['n']++; $g[$key]['bytes'] += $bytes;
        if ($g[$key]['eg'] === '') $g[$key]['eg'] = substr($path, strlen($key));
        if ($kind === 'video') $clips[$key][] = $path;
    });
    foreach ($g as $k => $row) [$g[$k]['year'], $g[$k]['year_why']] = folder_year($k, $row['root'], $clips[$k] ?? []);
    ksort($g, SORT_NATURAL | SORT_FLAG_CASE);
    return array_values($g);
}

// Where a row goes for a given department — worked out here, never sent by the page.
function dest_for(array $row, string $dept, string $shelf): ?string {
    $folder = dept_folder($dept);
    if ($folder === null) return null;
    $inShelf = !empty($row['flat']);
    $tail = $row['base'] !== ''
        ? substr($row['key'], strlen($row['base']))                        // below the old department folder
        : ($inShelf ? '/' . basename($row['key'])                          // a drive copied onto the shelf: its folder, not the drive's name
                    : '/' . (substr($row['key'], strlen($row['root']) + 1) ?: basename($row['root'])));   // the whole path, kept
    return $shelf . '/' . $folder . (!empty($row['year']) ? '/' . $row['year'] : '') . $tail;
}

// The tidy-ups done so far, newest first, and whether each has been put back.
function runs(): array {
    $out = []; $undone = [];
    foreach (glob(origin_dir() . '/* untidy.tsv') ?: [] as $f)
        if (preg_match('/^# source folder\tundo of (.+)$/m', (string)@file_get_contents($f, false, null, 0, 4000), $m)) $undone[$m[1]] = true;
    foreach (glob(origin_dir() . '/* tidy.tsv') ?: [] as $f) {
        $n = ['moved' => 0, 'skipped' => 0, 'failed' => 0]; $b = 0;
        foreach (new SplFileObject($f) as $l) {
            $p = explode("\t", (string)$l);
            if (($p[4] ?? '') === "the folder's note\n") continue;      // a note is not footage
            if (isset($n[$p[0]])) { $n[$p[0]]++; if ($p[0] === 'moved') $b += (int)($p[3] ?? 0); }
        }
        if (!$n['moved'] && !$n['skipped'] && !$n['failed']) continue;    // found nothing to move: not worth a line
        $name = basename($f);
        $out[] = ['record' => $name, 'when' => filemtime($f), 'ago' => ago_words(filemtime($f)),
                  'moved' => $n['moved'], 'left' => $n['skipped'] + $n['failed'], 'bytes' => $b,
                  'undone' => isset($undone[$name])];
    }
    usort($out, fn($a, $b) => $b['when'] <=> $a['when']);
    return $out;
}

// Tidy-ups the helper has finished with (done, or refused), as queue lines.
function tidies_finished(): array {
    $out = [];
    foreach (@file(web_dir() . '/ingest-history.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (in_array($f[1] ?? '', ['tidied', 'untidied', 'refused'], true) && preg_match('/^(un)?tidy /', $f[2] ?? ''))
            $out[preg_replace('/ /', "\t", $f[2], 1)] = true;
    }
    return $out;
}

// Add a line to what the helper should do, after any card waiting at Ingest
// and before the long copies — a tidy-up is renames, it takes minutes.
function queue_add(string $line): void {
    $OUT = web_dir() . '/ingest-queue.tsv';
    $lock = fopen(web_dir() . '/ingest-queue.lock', 'c'); if ($lock) flock($lock, LOCK_EX);   // one writer at a time
    $first = []; $rest = []; $gone = tidies_finished();
    foreach (@file($OUT) ?: [] as $l) {
        $l = rtrim($l, "\n");
        if ($l === '' || $l === $line || isset($gone[$l])) continue;
        if (str_starts_with($l, "ingest\t") || str_starts_with($l, "upload\t") || str_starts_with($l, "tidy\t") || str_starts_with($l, "untidy\t")) $first[] = $l;
        else $rest[] = $l;
    }
    $all = array_merge($first, [$line], $rest);
    if (@file_put_contents("$OUT.new", implode("\n", $all) . "\n") === false || !@rename("$OUT.new", $OUT))
        bail(500, 'Could not write the queue — is the web folder writable?');
}

// ── Bring in (0.18.5): folders of a drive kept where it is, copied into the archive, each where a person puts it ──
// A drive that fills up (a USB drive of many jobs for many departments) is brought in folder by folder. Rushes
// proposes a department and a year for each; a person places it; only then is anything asked of the helper.
// The copy is the helper's own careful one: an "ingest" line, that folder into that place (ingest.py --source
// --into: every file written, read back and compared; one already there and the same is passed by, a different
// one of that name is left untouched and said). bring.tsv: what was asked, by whom, for the drive's page.
//   ?bring=<folder on the drive>          one level of it, with a proposal for each folder, and what was asked before
//   POST bring=1 picks=[{src, dept, year, name}]   ask for them
//   POST bring_out=<src>                  that folder may leave the drive (it was brought in whole): the list for the runner
function bring_file(): string { return web_dir() . '/bring.tsv'; }
// -> [[at, who, src, rel]]: rel is the place inside the archive
function bring_asked(): array {
    $out = [];
    foreach (@file(bring_file(), FILE_IGNORE_NEW_LINES) ?: [] as $l) { $f = explode("\t", $l); if (count($f) >= 4) $out[] = $f; }
    return $out;
}
// What the helper said of a place it was asked to copy into: the last word. -> [kind, files, note] or null
function bring_state(string $into): ?array {
    $last = null;
    foreach (@file(web_dir() . '/ingest-history.tsv', FILE_IGNORE_NEW_LINES) ?: [] as $l) {
        $f = explode("\t", $l);
        if (($f[2] ?? '') === $into && in_array($f[1] ?? '', ['copied', 'interrupted', 'refused'], true)) $last = [$f[1], (int)($f[3] ?? 0), (string)($f[6] ?? '')];
    }
    return $last;
}
// The folders asked to leave their drive and not gone yet (the list waiting, and the one the runner is on)
function bring_leaving(): array {
    $out = [];
    foreach (['bring-out.tsv', 'bring-out.doing'] as $f) foreach (@file(web_dir() . "/$f", FILE_IGNORE_NEW_LINES) ?: [] as $l) $out[] = explode("\t", $l)[0];
    return $out;
}
function bring_into(string $rel): string { return helper_archive() . '/' . $rel; }
// The department a folder of a drive most likely belongs to: its own name, or the nearest folder above it.
function bring_dept(string $below): ?array {
    foreach (array_reverse(array_values(array_filter(explode('/', $below), 'strlen'))) as $i => $c)
        if ($g = dept_guess($c)) return [$g[0], $g[1], $i === 0 && $g[2]];
    return null;
}
if (isset($_GET['bring'])) {
    require_once __DIR__ . '/schema.php';
    $dir = rtrim((string)$_GET['bring'], '/');
    $d = kept_drive_of("$dir/");
    if (!$d || str_contains("$dir/", '/../')) bail(400, 'That is not a folder of a drive in Rushes.');
    $db = db(); $n = mb_strlen($dir, 'UTF-8') + 2;
    // "everything under this folder" as a range of paths, not LIKE: the range reads only that folder's lines by the
    // index on path; LIKE read the whole catalogue each time, and once more per folder for its year (0.18.8: seconds a click)
    $lo = "$dir/"; $hi = "{$dir}0";                                     // "0" is the character after "/"
    $st = $db->prepare("SELECT substr(path, :n, instr(substr(path, :n), '/') - 1) AS top, COUNT(*) AS n, SUM(bytes) AS b,
                               SUM(kind = 'video') AS v, MAX(CASE WHEN year GLOB '[12][0-9][0-9][0-9]' THEN year END) AS y
                        FROM files WHERE path >= :lo AND path < :hi AND instr(substr(path, :n), '/') > 0
                        GROUP BY top ORDER BY top COLLATE NOCASE");     // (not "name": that is a column of files)
    $st->bindValue(':n', $n, SQLITE3_INTEGER); $st->bindValue(':lo', $lo); $st->bindValue(':hi', $hi);
    // The year Rushes proposes when the folder's name has none: the latest its files were worked on (0.18.8). Not the
    // oldest: a camera whose clock was never set, a logo or a stock clip dates a job years back (a 2026 job was
    // proposed as 2016). Nothing dates a file after the job, so the newest believable date is the job's. Project
    // files first (they are saved last), then the rest: a sample, read from the drive itself.
    $clips = $db->prepare("SELECT path FROM files WHERE path >= :lo AND path < :hi ORDER BY kind = 'project' DESC LIMIT 60");
    $late = function (string $folder) use ($clips): ?string {
        $clips->bindValue(':lo', "$folder/"); $clips->bindValue(':hi', "{$folder}0");
        $t = 0; $q = $clips->execute();
        while ($c = $q->fetchArray(SQLITE3_NUM)) { $m = @filemtime($c[0]); if ($m && $m >= 1104537600 && $m <= time() + 86400) $t = max($t, $m); }
        $clips->reset();
        return $t ? date('Y', $t) : null;
    };
    $size = $db->prepare("SELECT SUM(bytes) FROM files WHERE path >= :lo AND path < :hi");
    $folders = []; $res = $st->execute();
    $root = $d['root']; $asked = [];
    foreach (bring_asked() as $a) $asked[$a[2]] = $a;
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) {
        if ($r['top'] === '' || strpbrk($r['top'][0], '._@$') !== false) continue;      // Rushes' own (Recently Removed) and hidden
        $path = "$dir/{$r['top']}";
        $g = bring_dept(substr($path, strlen($root)));
        $folders[] = ['name' => $r['top'], 'path' => $path, 'n' => (int)$r['n'], 'b' => (int)$r['b'], 'v' => (int)$r['v'],
                      // the year: written in the folder's name, or else the latest its files were worked on, or the catalogue's;
                      // a person may change it
                      'year' => year_in($r['top']) ?? $late($path) ?? ($r['y'] !== null ? (string)$r['y'] : ''),
                      'dept' => $g ? $g[0] : '', 'sure' => $g ? $g[1] : false, 'isdept' => $g ? $g[2] : false,
                      'asked' => isset($asked[$path])];
    }
    $st = $db->prepare("SELECT COUNT(*) FROM files WHERE path >= :lo AND path < :hi AND instr(substr(path, :n), '/') = 0");
    $st->bindValue(':n', $n, SQLITE3_INTEGER); $st->bindValue(':lo', $lo); $st->bindValue(':hi', $hi);
    $loose = (int)$st->execute()->fetchArray(SQLITE3_NUM)[0];
    // what was asked before from this drive, newest first, with what the helper said of each
    $was = []; $leaving = bring_leaving();
    foreach (array_reverse(bring_asked()) as $a) {
        if (!str_starts_with($a[2], "$root/")) continue;
        $stt = bring_state(bring_into($a[3]));
        $size->bindValue(':lo', "{$a[2]}/"); $size->bindValue(':hi', "{$a[2]}0"); $b = (int)($size->execute()->fetchArray(SQLITE3_NUM)[0] ?? 0); $size->reset();
        $was[] = ['at' => (int)$a[0], 'who' => $a[1], 'src' => $a[2], 'rel' => $a[3], 'state' => $stt[0] ?? 'waiting', 'files' => $stt[1] ?? 0, 'note' => $stt[2] ?? '',
                  'there' => is_dir($a[2]), 'b' => $b, 'leaving' => in_array($a[2], $leaving, true)];
    }
    out(['dir' => $dir, 'root' => $root, 'drive' => (string)$d['name'], 'connected' => !empty($d['connected']), 'up' => $dir === $root ? null : dirname($dir),
         'folders' => $folders, 'loose' => $loose, 'depts' => array_column(departments(), 'name'), 'shelf' => shelf_chosen(),
         'free' => (int)(@disk_free_space(archive_dir()) ?: 0), 'was' => array_slice($was, 0, 200)]);
}
// A folder still waiting its turn: its year changed (bring_fix=<src> year=), or not copied after all (bring_drop=<src>).
// Only while nothing of it has been copied: not the one the helper is on now, not one that stopped part-way or is done.
if (isset($_POST['bring_fix']) || isset($_POST['bring_drop'])) {
    require_once __DIR__ . '/activity.php';
    $drop = isset($_POST['bring_drop']); $src = rtrim((string)($drop ? $_POST['bring_drop'] : $_POST['bring_fix']), '/');
    $base = basename($src); $mine = null;
    foreach (bring_asked() as $a) if ($a[2] === $src) $mine = $a;
    if (!$mine) bail(404, "$base is not on the list.");
    if (bring_state(bring_into($mine[3]))) bail(400, "$base is copied already, or stopped part-way: it cannot be changed here.");
    $now = [];
    foreach (@file(web_dir() . '/ingest-status.tsv', FILE_IGNORE_NEW_LINES) ?: [] as $l) { $f = explode("\t", $l); if (count($f) >= 2) $now[$f[0]] = $f[1]; }
    if (rtrim((string)($now['source'] ?? ''), '/') === $src) bail(400, "$base is being copied now.");
    $rel = $mine[3];
    if (!$drop) {
        $year = (string)($_POST['year'] ?? '');
        if (!preg_match('/^(199[0-9]|20[0-3][0-9])$/', $year) || (int)$year > (int)date('Y') + 1) bail(400, 'That is not a year.');
        $parts = explode('/', $rel); if (count($parts) < 3) bail(400, 'That place has no year.');
        $parts[count($parts) - 2] = $year; $rel = implode('/', $parts);
        if ($rel === $mine[3]) out(['ok' => true, 'rel' => $rel]);
        if (bring_state(bring_into($rel))) bail(400, 'Rushes has copied into ' . basename(dirname($rel)) . '/' . basename($rel) . ' before.');
        foreach (bring_asked() as $a) if ($a[3] === $rel) bail(400, 'Another folder is going to that place.');
    }
    // the queue and the record, each rewritten whole under the queue's lock
    $lock = fopen(web_dir() . '/ingest-queue.lock', 'c'); if ($lock) flock($lock, LOCK_EX);
    $old = "ingest\t$src\t" . bring_into($mine[3]); $Q = web_dir() . '/ingest-queue.tsv'; $q = [];
    foreach (@file($Q, FILE_IGNORE_NEW_LINES) ?: [] as $l) { if ($l === $old) { if (!$drop) $q[] = "ingest\t$src\t" . bring_into($rel); } elseif ($l !== '') $q[] = $l; }
    $b = [];
    foreach (bring_asked() as $a) { if ($a[2] === $src) { if (!$drop) { $a[3] = $rel; $b[] = implode("\t", $a); } } else $b[] = implode("\t", $a); }
    if (@file_put_contents("$Q.new", $q ? implode("\n", $q) . "\n" : '') === false || !@rename("$Q.new", $Q)
        || @file_put_contents(bring_file() . '.new', $b ? implode("\n", $b) . "\n" : '') === false || !@rename(bring_file() . '.new', bring_file()))
        bail(500, 'Could not write it — is the web folder writable?');
    activity_add('changed', $drop ? "Took $base off the list to copy into the archive" : "Changed where $base is copied to: $rel");
    out(['ok' => true, 'rel' => $drop ? null : $rel]);
}
if (isset($_POST['bring'])) {
    require_once __DIR__ . '/activity.php';
    if (!shelf_chosen()) bail(400, 'Choose the folder ' . strtolower(shelf_word(true)) . ' live in first: Manage → Setup → Archive structure.');
    if (helper_archive() === '') bail(400, 'Setup does not know where the helper finds the archive yet.');
    $picks = json_decode((string)($_POST['picks'] ?? ''), true);
    if (!is_array($picks) || !$picks) bail(400, 'Nothing was placed.');
    $lines = []; $seen = []; $drive = '';
    $asked = []; foreach (bring_asked() as $a) $asked[$a[2]] = bring_state(bring_into($a[3]))[0] ?? 'waiting';
    foreach ($picks as $p) {
        $src = rtrim((string)($p['src'] ?? ''), '/'); $base = basename($src);
        $d = kept_drive_of("$src/");
        // only a folder of a drive in Rushes, below its top, that the catalogue knows; never Rushes' own folders on it
        if (!$d || $src === $d['root'] || str_contains("$src/", '/../') || str_contains(substr($src, strlen($d['root'])), '/_Recently Removed'))
            bail(400, "$base is not a folder of a drive in Rushes.");
        if (empty($d['connected'])) bail(400, "{$d['name']} is not plugged in.");
        if (in_array($asked[$src] ?? '', ['waiting', 'interrupted'], true)) bail(400, "$base is on the list already, waiting its turn.");
        $folder = dept_folder((string)($p['dept'] ?? ''));
        if ($folder === null) bail(400, "Pick a " . strtolower(shelf_word()) . " for $base.");
        $year = (string)($p['year'] ?? '');
        if (!preg_match('/^(199[0-9]|20[0-3][0-9])$/', $year) || (int)$year > (int)date('Y') + 1) bail(400, "The year for $base is not a year.");
        // the folder's name there: what a folder name can hold on a Mac, on Windows and on the NAS (as Ingest's)
        $name = trim(preg_replace('/\s+/', ' ', preg_replace('/[\x00-\x1f\/\\\\:*?"<>|]/', ' ', (string)($p['name'] ?? ''))));
        $name = ltrim(mb_substr($name, 0, 80), '. ');
        if ($name === '') bail(400, "$base needs a name in the archive.");
        $rel = ltrim(substr(shelf_dir(), strlen(archive_dir())) . "/$folder/$year/$name", '/');
        $into = bring_into($rel);
        // The helper takes a place once (its record is by where a copy went). A place it has filled before is not asked again:
        // another name, so nothing waits for ever. (A folder already in the archive that Rushes did not copy there is added to.)
        if (bring_state($into) || isset($seen[$into])) bail(400, "Rushes has copied into $folder/$year/$name before. Give $base another name there (\"$name 2\").");
        $seen[$into] = true; $drive = (string)$d['name'];
        $lines[] = [$src, $rel, "ingest\t$src\t$into"];
    }
    $who = activity_who();
    foreach ($lines as $l) {
        @file_put_contents(bring_file(), time() . "\t" . preg_replace('/[\t\r\n]+/', ' ', $who) . "\t{$l[0]}\t{$l[1]}\n", FILE_APPEND | LOCK_EX);
        queue_add($l[2]);
    }
    activity_add('changed', 'Set ' . count($lines) . ' folder' . (count($lines) === 1 ? '' : 's') . " of $drive to be copied into the archive, each to its place");
    out(['queued' => count($lines)]);
}
if (isset($_POST['bring_out'])) {
    $src = rtrim((string)$_POST['bring_out'], '/'); $hit = null;
    foreach (bring_asked() as $a) if ($a[2] === $src) $hit = $a;                           // the last time it was asked
    $st = $hit ? bring_state(bring_into($hit[3])) : null;
    if (!$hit || ($st[0] ?? '') !== 'copied') bail(400, 'That folder has not been copied into the archive whole yet.');
    // the runner checks every file again against its copy before it moves one (runner.py bring_out)
    // added to the list, never in place of it: several folders can be asked one after another (0.18.11)
    $line = "$src\t" . rtrim(archive_dir(), '/') . "/{$hit[3]}\n";
    if (!in_array($src, bring_leaving(), true) && @file_put_contents(web_dir() . '/bring-out.tsv', $line, FILE_APPEND | LOCK_EX) === false) bail(500, 'Could not write the list — is the web folder writable?');
    out(['ok' => true]);
}

// ── the drag view (Reorganize → Drag and drop): any folder, at any depth, onto a department ─────
// The left side is the archive's folders that wait to be filed (here_files()'s, nothing else: a folder
// already on the shelf is never offered and never moved); the right side the departments. Rushes
// places nothing by itself but a folder with exactly a department's name; a name that only looks
// like one is a suggestion that waits for a yes.

// Is the folder's name only the department's own words (PARKS, POLICE DEPARTMNET, Public Affairs), or more
// (Central Park, Bulding Web)? Then it is the department's old folder, and its name goes; otherwise it keeps it.
function name_is_dept(string $c, string $d): bool {
    $have = dept_words($c); $want = dept_words($d);
    if (!$have || !$want) return false;
    foreach ($have as $h) {
        $hit = false;
        foreach ($want as $w) if ($w === $h || (strlen($w) > 4 && levenshtein($w, $h) <= (strlen($w) >= 7 ? 2 : 1))) { $hit = true; break; }   // PLANIN & ZONNING too
        if (!$hit) return false;
    }
    return true;
}
// [department, sure, named] for a folder's name, or null. Sure: the department's own name or folder. Named: the
// name is nothing but the department's (name_is_dept()), so it goes when the folder is filed.
// A suggestion: the most similar department, at least half its words, and only one such.
function dept_guess(string $c): ?array {
    static $memo = [];
    if (array_key_exists($c, $memo)) return $memo[$c];
    $best = []; $top = 0.5;
    foreach (departments() as $d) {
        $f = ($d['folder'] ?? '') ?: $d['name'];
        if (strcasecmp($c, $d['name']) === 0 || strcasecmp($c, $f) === 0) return $memo[$c] = [$d['name'], true, true];
        $sc = max(dept_match($d['name'], $c), dept_match($f, $c));
        if ($sc > $top + 1e-9) { $top = $sc; $best = [$d['name']]; } elseif ($sc > 0 && abs($sc - $top) < 1e-9) $best[] = $d['name'];
    }
    if (count($best) !== 1) return $memo[$c] = null;                    // two equally alike: not a guess worth making
    $d = array_values(array_filter(departments(), fn($x) => $x['name'] === $best[0]))[0];
    return $memo[$c] = [$best[0], false, name_is_dept($c, $d['name']) || name_is_dept($c, ($d['folder'] ?? '') ?: $d['name'])];
}

// ── what File in asks (0.18.30) ──────────────────────────────────────────────────────────────────────────
// As few questions as say everything: a folder is asked about whole, as high up as its name means something, and a
// person who sees it is mixed looks inside (in = that folder: its own folders, one question each). Asked about by
// itself, wherever it is: a folder whose name looks like a department's. Not questions: folders that are no
// department's (GROUPS: graphics, photos, caches), answered once each; folders whose every video is on the shelf
// already (the same name and size: "copies"); folders with no video in them.
const NAMES_NOTHING = 'video videos vid archive videoarchive content contents footage card cards all old new server misc other others final from departments department drone copy copies upload uploads folder untitled raw clips clip media files file backup project projects edit edits export exports output';
const NAMES_MONTH = 'january february march april may june july august september october november december jan feb mar apr jun jul aug sep sept oct nov dec';
const GROUPS = ['graphics' => '/\b(motion graphics?|graphics|fonts?|branding|logos?|templates?|luts?|music|sfx|sound effects)\b/',
                'photos' => '/\b(stills?|photos?|pictures)\b/', 'cache' => '/\bcache\b/'];
function name_words(string $n): string { return trim(preg_replace('/[^a-z]+/', ' ', strtolower($n))); }
// a name that says only where or when (001 VIDEO, 02-FEB, 2019, _VIDEO content): what is inside it has the names
function name_says_nothing(string $n): bool {
    static $no = null; $no ??= array_flip(explode(' ', NAMES_NOTHING . ' ' . NAMES_MONTH));
    foreach (explode(' ', name_words($n)) as $w) if (strlen($w) > 1 && !isset($no[$w])) return false;
    return true;
}
function name_is_date(string $n): bool {
    static $mon = null; $mon ??= array_flip(explode(' ', NAMES_MONTH));
    return preg_match('/^(19|20)\d\d$/', $n) || (name_says_nothing($n) && array_intersect_key(array_flip(explode(' ', name_words($n))), $mon));
}
// Files on the shelf by name and size, for the ones that wait: "name\tbytes" => the department it is in.
function on_shelf(array $want, ?array &$tops = null): array {
    $sh = rtrim(shelf_dir(), '/') . '/'; $L = strlen($sh); $has = [];
    $per = [];                                                                   // $tops: the departments, the one with the most videos first
    $q = db()->prepare("SELECT path, name, bytes FROM files WHERE path >= :a AND path < :b AND kind = 'video'");
    $q->bindValue(':a', $sh); $q->bindValue(':b', substr($sh, 0, -1) . '0'); $r = $q->execute();
    while ($x = $r->fetchArray(SQLITE3_NUM)) {
        $f = strstr(substr($x[0], $L), '/', true) ?: ''; $per[$f] = ($per[$f] ?? 0) + 1;
        $k = "$x[1]\t$x[2]"; if (!isset($want[$k]) || isset($has[$k])) continue;
        if (($d = dept_of_folder($f)) !== null) $has[$k] = $d;
    }
    arsort($per); $tops = array_values(array_filter(array_map('dept_of_folder', array_map('strval', array_keys($per)))));
    return $has;
}
// Before a folder is removed (0.18.31): its videos with no other copy in the archive, by name and size, and where
// else Search knows one (a server, a drive). -> ['v' => its videos, 'n' => with none, 'else' => [place => how many], 'eg' => names]
function only_here(string $rel): array {
    $A = rtrim(archive_dir(), '/'); $in = "$A/$rel/"; $L = strlen($A) + 1; $mine = []; $v = 0;
    if ($rel === '' || str_contains("/$rel/", '/../')) return ['v' => 0, 'n' => 0, 'else' => (object)[], 'eg' => []];
    $q = db()->prepare("SELECT name, bytes FROM files WHERE path >= :a AND path < :b AND kind = 'video'");
    $q->bindValue(':a', $in); $q->bindValue(':b', substr($in, 0, -1) . '0'); $r = $q->execute();
    while ($x = $r->fetchArray(SQLITE3_NUM)) { $v++; $mine["$x[0]\t$x[1]"] = ['n' => ($mine["$x[0]\t$x[1]"]['n'] ?? 0) + 1, 'at' => '']; }
    $r = $mine ? db()->query("SELECT name, bytes, path FROM files WHERE kind = 'video'") : null;
    while ($r && ($x = $r->fetchArray(SQLITE3_NUM))) {
        $k = "$x[0]\t$x[1]"; if (!isset($mine[$k]) || str_starts_with($x[2], $in)) continue;
        if (str_starts_with($x[2], "$A/")) { if (!in_array(substr($x[2], $L, 1), ['_', '.', '@', '#'], true)) unset($mine[$k]); }      // not what is in Recently Removed
        elseif ($mine[$k]['at'] === '') $mine[$k]['at'] = explode('/', $x[2])[2] ?? '';
    }
    $else = []; foreach ($mine as $m) if ($m['at'] !== '') $else[$m['at']] = ($else[$m['at']] ?? 0) + $m['n'];
    return ['v' => $v, 'n' => array_sum(array_column($mine, 'n')), 'else' => (object)$else, 'eg' => array_map(fn($k) => strstr($k, "\t", true), array_slice(array_keys($mine), 0, 4))];
}
function file_asks(string $in = ''): array {
    $A = rtrim(archive_dir(), '/'); $L = strlen($A) + 1;
    $F = []; $want = [];
    here_files(function ($path, $bytes, $key, $base, $dept, $via, $kind) use ($L, $in, &$F, &$want) {
        $rel = substr($path, $L); if ($in !== '' && !str_starts_with($rel, "$in/")) return;
        $F[] = [$rel, $bytes, $kind]; if ($kind === 'video') $want[basename($rel) . "\t$bytes"] = true;
    });
    $has = on_shelf($want, $tops);
    $st = []; $kids = []; $groups = []; $vids = []; $pics = []; $up = $in === '' ? 0 : substr_count($in, '/') + 1;
    foreach ($F as [$rel, $bytes, $kind]) {
        $q = explode('/', $rel); $name = array_pop($q); $v = $kind === 'video' ? 1 : 0;
        if ($in === '') for ($i = 1; $i < min(3, count($q)); $i++) {              // near the top only: photos inside an event stay with it
            foreach (GROUPS as $g => $re) if (preg_match($re, name_words($q[$i]))) {
                $r = implode('/', array_slice($q, 0, $i + 1)); $x = &$groups[$g][$r]; $x ??= ['rel' => $r, 'n' => 0, 'b' => 0, 'v' => 0];
                $x['n']++; $x['b'] += $bytes; $x['v'] += $v; unset($x); continue 3;
            }
        }
        $d = $v ? ($has["$name\t$bytes"] ?? null) : null;
        if ($v) $vids[] = $rel; elseif ($in !== '' && $kind === 'image') $pics[] = $rel;
        for ($i = max(1, $up); $i <= count($q); $i++) {
            $r = implode('/', array_slice($q, 0, $i)); $x = &$st[$r]; $x ??= ['n' => 0, 'b' => 0, 'v' => 0, 'c' => 0, 'to' => [], 'sig' => 0];
            $x['n']++; $x['b'] += $bytes; $x['v'] += $v;
            if ($d !== null) { $x['c']++; $x['to'][$d] = ($x['to'][$d] ?? 0) + 1; }
            // what is in it, whatever the order: each file's place below the folder and its size
            $x['sig'] = ($x['sig'] + crc32(substr($rel, strlen($r) + 1) . "\t$bytes")) % 0xFFFFFFFFFFFF; unset($x);
            if ($i > max(1, $up)) $kids[implode('/', array_slice($q, 0, $i - 1))][$r] = true;
        }
    }
    $U = []; $copies = ['n' => 0, 'b' => 0, 'folders' => 0]; $rest = 0;
    $sub = function (string $r) use (&$kids) { $k = array_keys($kids[$r] ?? []); natcasesort($k); return $k; };
    $film = fn(string $r) => array_values(array_filter($sub($r), fn($k) => $st[$k]['v'] > 0));
    $dated = function (string $r) use ($film) { $k = $film($r); return $k && 2 * count(array_filter($k, fn($x) => name_is_date(basename($x)))) >= count($k); };
    $all = fn(string $r) => $st[$r]['v'] > 0 && $st[$r]['c'] === $st[$r]['v'];
    $add = function (string $r) use (&$U, $dated) { $U[$r] = dept_guess(basename($r)) ?? ['', false, preg_match('/^(19|20)\d\d$/', basename($r)) || ($dated($r) && name_says_nothing(basename($r)))]; };
    $less = [];                                                    // asked about by themselves inside it: [files, bytes, videos, copies] less
    $inner = function (string $r, string $of) use (&$inner, &$st, &$less, $sub, $all, $add) {
        foreach ($sub($r) as $k) if (dept_guess(basename($k)) && $st[$k]['v'] && !$all($k)) {
            $add($k); foreach (['n', 'b', 'v', 'c'] as $i) $less[$of][$i] = ($less[$of][$i] ?? 0) + $st[$k][$i];
        } else $inner($k, $of);
    };
    $walk = function (string $r, bool $top) use (&$walk, &$st, &$less, &$copies, &$rest, $sub, $film, $dated, $all, $add, $inner) {
        $g = $top ? null : dept_guess(basename($r));
        if (!$st[$r]['v'] && !($g[1] ?? false)) { $rest += $st[$r]['n']; return; }     // nothing to see in it (permit records): not footage
        if ($all($r) && !($g[1] ?? false)) { $copies['n'] += $st[$r]['n']; $copies['b'] += $st[$r]['b']; $copies['folders']++; return; }
        if (!$g && ($top || (name_says_nothing(basename($r)) && $film($r) && !$dated($r)))) { foreach ($sub($r) as $k) $walk($k, false); return; }
        if (!$g) $inner($r, $r);
        if (($less[$r]['v'] ?? 0) < $st[$r]['v'] || $g) $add($r);
    };
    if ($in !== '') { foreach ($sub($in) as $k) $add($k); }
    else foreach (array_keys($st) as $r) if (!str_contains($r, '/') || (!shelf_is_top() && dirname($r) === shelf_name())) {
        if ($r !== shelf_name() || shelf_is_top()) $walk($r, dept_guess(basename($r)) === null);
    }
    // The same folder kept in several places (0.18.24): the same name, and every file in it with the same place and
    // size. Asked about once: the first carries the others ('same'), which are not asked about by themselves.
    // ponytail: names and sizes, not the files' contents; Duplicates' fingerprints if two different files ever agree on both
    $rels = array_keys($U); $first = []; $same = [];
    usort($rels, fn($a, $b) => substr_count($a, '/') <=> substr_count($b, '/'));      // the one kept: the least deep (a "copy" folder is the extra)
    foreach ($rels as $r) {
        $k = strtolower(basename($r)) . "\t{$st[$r]['n']}\t{$st[$r]['b']}\t{$st[$r]['sig']}";
        if ($st[$r]['v'] > 0 && isset($first[$k])) { $same[$first[$k]][] = $r; unset($U[$r]); } else $first[$k] ??= $r;
    }
    $out = [];
    foreach ($U as $r => [$d, $sure, $named]) {
        $x = $st[$r]; arsort($x['to']); foreach ($less[$r] ?? [] as $i => $l) $x[$i] -= $l;
        // the likeliest departments: the one its name says, then where its videos are already
        $sg = array_slice(array_values(array_unique(array_merge($d === '' ? [] : [$d], array_keys($x['to'])))), 0, 3);
        $of = array_values(array_filter($vids, fn($p) => str_starts_with($p, "$r/"))) ?: array_values(array_filter($pics, fn($p) => str_starts_with($p, "$r/")));
        $eg = []; for ($i = 0; $i < min(6, count($of)); $i++) $eg[] = $of[intdiv($i * count($of), min(6, count($of)))];     // six names, from all over it
        $out[] = ['rel' => $r, 'dept' => $d, 'sure' => $sure, 'named' => $named, 'n' => $x['n'], 'b' => $x['b'], 'v' => $x['v'], 'c' => $x['c'],
                  'year' => year_in($r) ?? '', 'in' => !empty($kids[$r]), 'subs' => !empty($kids[$r]) && !name_is_date(basename($r)), 'same' => $same[$r] ?? [], 'sg' => $sg, 'there' => $x['to'][$sg[0] ?? ''] ?? 0, 'eg' => $eg];
    }
    // what Rushes can guess first, then the biggest
    usort($out, fn($a, $b) => [$b['dept'] !== '', $b['b']] <=> [$a['dept'] !== '', $a['b']]);
    foreach ($groups as $g => $l) { usort($l, fn($a, $b) => $b['n'] <=> $a['n']); $groups[$g] = array_values($l); }
    return ['matches' => $out, 'groups' => (object)$groups, 'copies' => $copies, 'rest' => $rest, 'tops' => array_slice($tops, 0, 3)];
}

// One level of the left side: the folders in <rel> that wait to be filed. At the top, only those
// (a named shelf's own drives too); inside, every folder.
function drag_tree(string $rel): array {
    require_once __DIR__ . '/drive.php';
    $A = rtrim(archive_dir(), '/'); $out = [];
    $kids = function (string $in) use ($A) { return drive_levels($A, $in, true)['folders']; };
    if ($rel === '') {
        foreach ($kids('') as $f) if (($f['is'] ?? '') === 'waiting') $out[] = $f + ['rel' => $f['name']];
        if (!shelf_is_top() && shelf_chosen()) {
            $names = array_map('strtolower', array_merge(array_column(departments(), 'name'), kept_folders()));
            foreach ($kids(shelf_name()) as $f)
                if ($f['name'] !== '' && strpbrk($f['name'][0], '_@.#') === false && !in_array($f['name'], ['Projects', SHARED], true)
                    && dept_of_folder($f['name']) === null && !in_array(strtolower($f['name']), $names, true))
                    $out[] = $f + ['rel' => shelf_name() . '/' . $f['name']];
        }
    } else {
        foreach ($kids($rel) as $f) $out[] = $f + ['rel' => $f['name'] === '' ? '' : "$rel/{$f['name']}"];
    }
    foreach ($out as &$f) { $g = $f['name'] === '' ? null : dept_guess($f['name']); if ($g) [$f['dept'], $f['sure'], $f['named']] = $g; }
    return $out;
}

// Where every file under the dropped folders goes. drops: {rel: {dept, keep}}; the deepest drop over a file
// wins (a folder dragged out of one already placed). keep: the folder goes in under its own name, by its
// year; otherwise its name is dropped (PARKS → Parks & Recreation) and what is in it goes in, each folder
// in it by its own year. -> [lines, files, bytes, per drop {n, b, years}, examples]
function drag_plan(array $drops, ?callable $say = null): array {
    // keep: the folder goes in under a name of its own (its own, or one given: two drone folders named DRONE
    // become one). With folders in it, it is a collection, and each folder in it is filed by its own year
    // (Dept / DRONE / 2016 / City Hall); with only files, it is one shoot, under its year (Dept / 2021 / Gala).
    // Not kept: its name goes (PARKS → Parks & Recreation), each folder in it by its year (Dept / 2019 / Kite).
    $say ??= fn() => null;
    $A = rtrim(archive_dir(), '/'); $H = rtrim(helper_archive(), '/\\'); $L = strlen($A) + 1; $shelf = shelf_as_helper();
    $ok = [];
    foreach ($drops as $rel => $d) {
        $rel = trim(str_replace('\\', '/', (string)$rel), '/');
        if ($rel === '' || str_contains("/$rel/", '/../') || !is_array($d)) continue;
        if (!empty($d['skip'])) { $ok[$rel] = null; continue; }        // skipped inside a folder that moves: it stays (0.18.30)
        if (dept_folder((string)($d['dept'] ?? '')) === null && ($d['dept'] ?? '') !== SHARED) continue;
        $name = trim(preg_replace('/[\x00-\x1f\/\\\\:*?"<>|]+/', ' ', (string)($d['name'] ?? '')));
        $name = ltrim(mb_substr($name, 0, 80), '. ') ?: basename($rel);
        // a year a person chose for it (Check guesses): everything in it goes under that one, whatever its clips say
        $yr = (string)($d['year'] ?? '');
        if (!preg_match('/^(199[0-9]|20[0-3][0-9])$/', $yr) || (int)$yr > (int)date('Y') + 1) $yr = '';
        $ok[$rel] = ['dept' => (string)$d['dept'], 'keep' => !empty($d['keep']), 'name' => $name, 'year' => $yr];
    }
    uksort($ok, fn($a, $b) => strlen($b) <=> strlen($a));          // deepest first
    $files = []; $sub = []; $seen = 0; $stay = 0;
    $say('Listing the files that wait', 0, 0);
    here_files(function ($path, $bytes, $key, $base, $dept, $via, $kind) use ($L, $ok, &$files, &$sub, &$seen, $say) {
        if (++$seen % 20000 === 0) $say('Listing the files that wait', $seen, 0);
        if (str_contains($path, "\t") || str_contains($path, "\n")) return;
        $rel = substr($path, $L);
        foreach ($ok as $r => $d) {
            if (!str_starts_with($rel, "$r/")) continue;
            if ($d === null) return;
            $in = substr($rel, strlen($r) + 1);                       // below the dropped folder
            if (str_contains($in, '/') && !name_is_date(basename($r))) $sub[$r] = true;      // a month (02-FEB) is one thing, whatever is in it: Dept / 2019 / 02-FEB
            $files[] = [$path, $bytes, $r, $in, $kind];
            return;
        }
    });
    // a video the shelf has already (the same name and size) stays where it is: filed again it would be there twice
    $want = []; foreach ($files as [$path, $bytes, , , $kind]) if ($kind === 'video') $want[basename($path) . "\t$bytes"] = true;
    $has = on_shelf($want);
    if ($has) { $all = count($files); $files = array_values(array_filter($files, fn($f) => $f[4] !== 'video' || !isset($has[basename($f[0]) . "\t$f[1]"]))); $stay = $all - count($files); }
    // what gets a year: each folder in it; files loose in it, by the folder's own year (a year in its path, as
    // 2026/Building, or its loose clips' dates); in a collection, loose files get none (Dept / DRONE / x.mov)
    $unit = function ($r, $in) use ($ok, $sub) {
        if (str_contains($in, '/') && !($ok[$r]['keep'] && empty($sub[$r]))) return "$r/" . strstr($in, '/', true);
        return $ok[$r]['keep'] && !empty($sub[$r]) ? '' : $r;
    };
    $clips = [];
    foreach ($files as [$path, , $r, $in, $kind]) if ($kind === 'video' && ($u = $unit($r, $in)) !== '') $clips[$u][] = $path;
    $year = []; $per = []; $lines = []; $eg = []; $n = 0; $b = 0; $units = count($clips);
    foreach ($files as [$path, $bytes, $r, $in]) {
        $d = $ok[$r]; $u = $unit($r, $in);
        if ($d['year'] === '' && $u !== '' && !array_key_exists($u, $year)) {
            $say('Reading clip dates to find each folder\'s year', count($year), $units);
            $year[$u] = folder_year("$A/$u", $A, $clips[$u] ?? [])[0];
        }
        $y = $d['year'] !== '' ? $d['year'] : ($u !== '' ? $year[$u] : null); $yy = $y ? "/$y" : '';
        if ($d['dept'] === SHARED && dept_folder(SHARED) === null) { $y = null; $yy = ''; $dd = "$shelf/" . SHARED; }      // no department's: kept whole, no year
        else $dd = $shelf . '/' . dept_folder($d['dept']);
        $to = !$d['keep'] ? "$dd$yy/$in"
            : (empty($sub[$r]) ? "$dd$yy/{$d['name']}/$in" : "$dd/{$d['name']}$yy/$in");
        $lines[] = "file\t$H/" . substr($path, $L) . "\t$to";
        $per[$r] ??= ['n' => 0, 'b' => 0, 'years' => [], 'as' => !$d['keep'] ? 'merged' : (empty($sub[$r]) ? 'shoot' : 'collection')];
        $per[$r]['n']++; $per[$r]['b'] += $bytes; if ($y) $per[$r]['years'][$y] = true;
        $n++; $b += $bytes;
        if (count($eg) < 8 && (!$eg || end($eg)[2] !== $r)) $eg[] = [substr($path, $L), substr($to, strlen($shelf) + 1), $r];   // one per drop: from, and to below the shelf
    }
    foreach ($per as &$p) $p['years'] = array_keys($p['years']);
    return [$lines, $n, $b, $per, $eg, $stay];
}

// ── Tidy up: inside the structure (Reorganize → Tidy up) ─────────────────────────────────────────
// The shelf as a tree (its departments' folders, then whatever is in them), and a plan of folder moves inside it:
// each change is one folder and the folder it becomes ({src, dst}, both below the shelf): moved into another
// folder (dst = there/its name), merged into one (dst = that folder), or renamed (dst = beside it/new name).
// Planned on the page, worked out here once with the review, moved by the helper one file at a time ("refile").
function shelf_rel_ok(string $rel): bool {
    $p = explode('/', $rel);
    return $rel !== '' && !in_array('..', $p, true) && !in_array('', $p, true) && strpbrk($p[0][0] ?? '_', '_@.#') === false
        && !in_array($p[0], ['ARCHIVE', 'PROXIES', 'Projects'], true);
}
// One level of the structure: at the top, the departments' folders (A to Z, by department); inside, every folder.
function shelf_tree(string $rel): array {
    require_once __DIR__ . '/drive.php';
    $A = rtrim(archive_dir(), '/'); $sp = ltrim(substr(shelf_dir(), strlen($A)), '/');
    $in = trim($sp . '/' . $rel, '/');
    $have = array_column(drive_levels($A, $in, true)['folders'], null, 'name');
    $out = [];
    if ($rel === '') {
        foreach (departments() as $d) {
            $f = dept_folder($d['name']); $x = $have[$f] ?? null;
            $out[] = ['name' => $f, 'rel' => $f, 'dept' => $d['name'], 'n' => (int)($x['n'] ?? 0), 'b' => (int)($x['b'] ?? 0)];
        }
        return $out;
    }
    foreach ($have as $f) if ($f['name'] !== '') $out[] = ['name' => $f['name'], 'rel' => "$rel/{$f['name']}", 'n' => $f['n'], 'b' => $f['b']];
    if (isset($have[''])) $out[] = ['name' => '', 'rel' => '', 'n' => $have['']['n'], 'b' => $have['']['b']];
    return $out;
}
// -> [lines, files, bytes, per change {n, b}, examples], as drag_plan()
function refile_plan(array $ops, ?callable $say = null): array {
    require_once __DIR__ . '/schema.php';
    $say ??= fn() => null;
    $A = rtrim(archive_dir(), '/'); $H = rtrim(helper_archive(), '/\\'); $S = rtrim(shelf_dir(), '/');
    $sh = shelf_as_helper(); $L = strlen($S) + 1; $db = db();
    $folders = array_map(fn($d) => dept_folder($d['name']), departments());
    $ok = [];
    foreach ($ops as $o) {
        $src = trim(str_replace('\\', '/', (string)($o['src'] ?? '')), '/');
        $dst = trim(preg_replace('#/+#', '/', preg_replace('/[\x00-\x1f\\\\:*?"<>|]+/', ' ', str_replace('\\', '/', (string)($o['dst'] ?? '')))), '/ ');
        $dst = implode('/', array_map('trim', explode('/', $dst)));
        if (!shelf_rel_ok($src) || !shelf_rel_ok($dst) || $src === $dst || str_starts_with("$dst/", "$src/")) continue;   // never into itself
        if (!str_contains($src, '/')) continue;                                       // a department's own folder stays: Setup
        if (!in_array(explode('/', $dst)[0], $folders, true)) continue;               // only into a department's folder
        $ok[$src] = $dst;
    }
    uksort($ok, fn($a, $b) => strlen($b) <=> strlen($a));                            // deepest first
    $lines = []; $per = []; $eg = []; $n = 0; $b = 0; $seen = [];
    $q = $db->prepare('SELECT path, bytes FROM files WHERE path >= ? AND path < ?');
    $i = 0;
    foreach ($ok as $src => $dst) {
        $say('Listing the files in each folder', ++$i, count($ok));
        $pre = "$S/$src/"; $q->bindValue(1, $pre); $q->bindValue(2, substr($pre, 0, -1) . '0');
        $r = $q->execute();
        while ($x = $r->fetchArray(SQLITE3_ASSOC)) {
            $path = $x['path'];
            if (isset($seen[$path]) || str_contains($path, "\t") || str_contains($path, "\n")) continue;   // a deeper change took it
            $seen[$path] = true;
            $to = "$sh/$dst/" . substr($path, strlen($pre));
            $lines[] = "refile\t$H/" . substr($path, strlen($A) + 1) . "\t$to";
            $per[$src] ??= ['n' => 0, 'b' => 0]; $per[$src]['n']++; $per[$src]['b'] += (int)$x['bytes'];
            $n++; $b += (int)$x['bytes'];
            if (count($eg) < 8 && (!$eg || end($eg)[2] !== $src)) $eg[] = [substr($path, $L), "$dst/" . substr($path, strlen($pre)), $src];
        }
        $q->reset();
    }
    return [$lines, $n, $b, $per, $eg];
}
// Show in Finder: a folder of the archive opened in a Finder window on the Mac Rushes runs on — only for someone
// using Rushes on that same Mac (the page is opened from it), only a folder inside the archive, only opened
// (nothing in it is touched). where: 'archive' (below the archive: File in) or 'shelf' (below the shelf: Tidy up).
function finder_ok(): bool {
    return on_mac() && PHP_OS_FAMILY === 'Darwin' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}
if (($_POST['finder'] ?? '') !== '') {
    if (!finder_ok()) bail(400, 'Show in Finder works on the Mac Rushes runs on, opened from it.');
    $rel = trim(str_replace('\\', '/', (string)$_POST['finder']), '/');
    $base = rtrim(($_POST['where'] ?? '') === 'shelf' ? shelf_dir() : archive_dir(), '/');
    $real = realpath("$base/$rel"); $arch = realpath(archive_dir());
    if ($rel === '' || str_contains("/$rel/", '/../') || !$real || !$arch || !str_starts_with($real . '/', $arch . '/') || !is_dir($real))
        bail(400, 'That folder is not in the archive any more.');
    exec('open ' . escapeshellarg($real) . ' 2>&1', $o, $code);
    if ($code) bail(500, 'Finder did not open it: ' . implode(' ', $o));
    out(['ok' => true, 'said' => 'Opened in Finder: ' . basename($real)]);
}

if (isset($_REQUEST['shelftree'])) {
    $rel = trim((string)$_REQUEST['shelftree'], '/');
    if ($rel !== '' && !shelf_rel_ok($rel)) bail(400, 'That is not a folder in the structure.');
    out(['folders' => shelf_tree($rel)]);
}

if (isset($_REQUEST['runs'])) {                             // the drag view's light read: no proposal worked out
    $waiting = []; $gone = tidies_finished();
    foreach (@file(web_dir() . '/ingest-queue.tsv') ?: [] as $l)
        if (preg_match('/^(un)?tidy\t(.+)$/', rtrim($l, "\n"), $m) && !isset($gone[$m[0]])) $waiting[] = $m[0];
    out(['runs' => runs(), 'waiting' => $waiting, 'helper' => helper_name()]);
}
if (isset($_REQUEST['tree'])) out(['folders' => drag_tree(trim((string)$_REQUEST['tree'], '/'))]);
if (isset($_REQUEST['alone'])) out(only_here(trim(str_replace('\\', '/', (string)$_REQUEST['alone']), '/')));
if (isset($_REQUEST['matches'])) out(file_asks(trim(str_replace('\\', '/', (string)($_REQUEST['in'] ?? '')), '/')) + ['depts' => array_column(departments(), 'name'),
                                  'shelf' => !shelf_chosen() ? '' : (shelf_is_top() ? (settings()['archive']['label'] ?? 'the archive') : shelf_name())]);
// The review and the move are one plan: the review writes it (tidy-draft-<token>.tsv) while saying how far it
// is (drag-<token>.json, read by ?dragsaid=<token> while it works), and Yes queues exactly that file.
function drag_token(): string {
    $t = (string)($_REQUEST['token'] ?? $_REQUEST['dragsaid'] ?? '');
    if (!preg_match('/^[a-z0-9]{8,32}$/', $t)) bail(400, 'That review is not one this page made: press Move… again.');
    return $t;
}
if (isset($_REQUEST['dragsaid'])) {
    $t = drag_token();
    out(json_decode((string)@file_get_contents(web_dir() . "/drag-$t.json"), true) ?: ['said' => 'Starting', 'i' => 0, 'of' => 0]);
}
if (($_POST['drag'] ?? '') === '1') {
    if (helper_archive() === '') bail(400, 'Setup does not know where the helper finds the archive yet.');
    if (!shelf_chosen()) bail(400, 'Choose the folder ' . strtolower(shelf_word(true)) . ' live in first: Setup → Archive structure.');
    $t = drag_token(); $draft = web_dir() . "/tidy-draft-$t.tsv"; $said = web_dir() . "/drag-$t.json";
    if (($_POST['go'] ?? '') === '1') {
        // Yes: exactly the plan that was reviewed, not worked out again
        if (!is_file($draft)) bail(400, 'That review is gone (more than a day old, or moved already): press Move… again.');
        $id = date('Ymd-His');
        if (!@rename($draft, web_dir() . "/tidy-$id.tsv")) bail(500, 'Could not write the plan — is the web folder writable?');
        @unlink($said);
        queue_add("tidy\t$id");
        $m = json_decode((string)@file_get_contents("$draft.json"), true) ?: []; @unlink("$draft.json");
        out(['queued' => $id, 'files' => (int)($m['files'] ?? 0), 'bytes' => (int)($m['bytes'] ?? 0)]);
    }
    $re = ($_POST['refile'] ?? '') === '1';
    $drops = json_decode((string)($_POST[$re ? 'ops' : 'drops'] ?? ''), true);
    if (!is_array($drops) || !$drops) bail(400, $re ? 'No change is planned yet.' : 'Nothing is placed yet.');
    foreach (glob(web_dir() . '/tidy-draft-*') ?: [] as $old) if (filemtime($old) < time() - 86400) @unlink($old);   // reviews left a day ago
    $last = 0.0;
    $say = function (string $what, int $i, int $of) use ($said, &$last) {
        if (microtime(true) - $last < 0.5 && $i) return; $last = microtime(true);
        @file_put_contents("$said.new", json_encode(['said' => $what, 'i' => $i, 'of' => $of])); @rename("$said.new", $said);
    };
    [$lines, $n, $b, $per, $eg, $stay] = ($re ? refile_plan($drops, $say) : drag_plan($drops, $say)) + [5 => 0];
    $say('Writing the plan', 1, 1);
    if (!$lines) { @unlink($said); bail(400, $re ? 'Nothing to move: those folders are empty.' : 'Nothing to move: those folders are empty, or every video in them is in a department already.'); }
    if (@file_put_contents("$draft.new", implode("\n", $lines) . "\n") === false || !@rename("$draft.new", $draft))
        bail(500, 'Could not write the plan — is the web folder writable?');
    @file_put_contents("$draft.json", json_encode(['files' => $n, 'bytes' => $b]));
    @file_put_contents("$said.new", json_encode(['said' => 'Ready', 'i' => 1, 'of' => 1, 'done' => true])); @rename("$said.new", $said);
    out(['files' => $n, 'bytes' => $b, 'per' => $per, 'eg' => $eg, 'token' => $t, 'stay' => $stay]);
}

if (($_POST['go'] ?? '') === '1') {
    if (helper_archive() === '') bail(400, 'Setup does not know where the helper finds the archive yet.');
    if (!shelf_chosen()) bail(400, 'Choose the folder ' . strtolower(shelf_word(true)) . ' live in first: Setup → Archive structure.');
    $p = proposal(); $lines = []; $files = 0; $here = [];
    // As JSON, not pick[...] fields: a folder called "Gala [2024]" would break those.
    $pick = json_decode((string)($_POST['picks'] ?? ''), true);
    if (!is_array($pick)) bail(400, 'Nothing is picked to move.');
    foreach ($p['groups'] as $row) {
        $d = (string)($pick[$row['key']] ?? '');
        if ($d === '') continue;                              // left where it is
        $to = dest_for($row, $d, $p['shelf']);
        if ($to === null) bail(400, "“{$d}” is not in the plan any more — reload the page.");
        if (!empty($row['here'])) $here[$row['key']] = $to;      // its files, one line each, below
        else $lines[] = "map\t{$row['key']}\t$to";
        $files += $row['n'];
    }
    // Folders already in the archive: exactly the files the picked rows counted,
    // each named as the helper sees it, with where it goes.
    if ($here) {
        $A = rtrim(archive_dir(), '/'); $H = rtrim(helper_archive(), '/\\');
        here_files(function ($path, $bytes, $key) use (&$lines, $here, $A, $H) {
            if (!isset($here[$key]) || str_contains($path, "\t") || str_contains($path, "\n")) return;
            $lines[] = "file\t" . $H . substr($path, strlen($A)) . "\t" . $here[$key] . substr($path, strlen($key));
        });
    }
    if (!$lines) bail(400, 'Nothing is picked to move.');
    $id = date('Ymd-His');
    $plan = web_dir() . "/tidy-$id.tsv";
    if (@file_put_contents("$plan.new", implode("\n", $lines) . "\n") === false || !@rename("$plan.new", $plan))
        bail(500, 'Could not write the plan — is the web folder writable?');
    queue_add("tidy\t$id");
    out(['queued' => $id, 'rows' => count($lines), 'files' => $files]);
}

if (isset($_POST['undo'])) {
    $name = basename((string)$_POST['undo']);
    if (!str_ends_with($name, ' tidy.tsv') || !is_file(origin_dir() . "/$name")) bail(400, 'There is no such tidy-up.');
    queue_add("untidy\t$name");
    out(['queued' => 'undo', 'record' => $name]);
}

$p = proposal();
$waiting = []; $gone = tidies_finished();
foreach (@file(web_dir() . '/ingest-queue.tsv') ?: [] as $l)
    if (preg_match('/^(un)?tidy\t(.+)$/', rtrim($l, "\n"), $m) && !isset($gone[$m[0]])) $waiting[] = $m[0];
out($p + [
    'depts'   => array_map(fn($d) => ['name' => $d['name'], 'folder' => dept_folder($d['name'])], departments()),
    'runs'    => runs(),
    'waiting' => $waiting,
    'helper'  => helper_name(),
]);
