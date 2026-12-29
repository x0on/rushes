<?php
// prepare.php — getting a folder ready to be found: its proxies, then its descriptions.
//
// Two machines, one order. The archive machine makes the proxies; the helper
// describes the footage, reading those proxies. This file decides what comes
// next, once a minute (the runner calls import.php, which calls prepare_advance):
//   · a prepared folder without its proxies  → proxy-next.txt, which the runner
//     starts when nothing else is being made;
//   · a prepared folder with its proxies     → one "analyze" line in the queue,
//     which the helper takes after any copies.
// It decides and writes; it never runs anything. Nothing is done twice: a
// folder whose proxies and descriptions are finished is left alone.
require_once __DIR__ . '/config.php';

function prep_file(): string { return web_dir() . '/prepare.tsv'; }

// One line of ffmpeg's own report -> what the original is.
function media_probe(string $s): array {
    preg_match('/Video: (\w+).*?, (\d{2,5})x(\d{2,5})/', $s, $v);
    preg_match('/([\d.]+) fps/', $s, $f);
    preg_match('/Duration: (\d+):(\d+):([\d.]+)/', $s, $d);
    // What the camera wrote, as FFmpeg shows it: "name   : value", one per
    // line (the lines arrive joined with spaces, so a value ends at a run of them).
    $tag = function (string $names) use ($s) {
        return preg_match('/(?:' . $names . ')\s*:\s*(.+?)(?:\s{2,}|$)/', $s, $m) ? trim($m[1]) : null;
    };
    $when  = $tag('creation_time|modification_date');
    $model = $tag('com\.apple\.quicktime\.model|product_name|\bmodel');
    $make  = $tag('com\.apple\.quicktime\.make|company_name|\bmake');
    $enc   = $tag('\bencoder');
    $camera = $model ? ($make && stripos($model, $make) !== 0 ? "$make $model" : $model)
            : ($enc && preg_match('/^(DJI|GoPro)/i', $enc) ? $enc : null);   // drones and action cameras name themselves here
    $recorded = $when && preg_match('/^(\d{4}-\d\d-\d\d)[T ](\d\d:\d\d:\d\d)/', $when, $w)
            && $w[1] > '1980' ? "$w[1] $w[2]" : null;                     // a camera that never had its clock set says 1970 or 1904
    $tc = preg_match('/timecode\s*:\s*(\d\d:\d\d:\d\d[:;.]\d\d)/', $s, $t) ? $t[1] : null;
    return ['codec' => $v[1] ?? null, 'width' => isset($v[2]) ? (int)$v[2] : null,
            'height' => isset($v[3]) ? (int)$v[3] : null, 'fps' => isset($f[1]) ? (float)$f[1] : null,
            'duration' => $d ? $d[1] * 3600 + $d[2] * 60 + (float)$d[3] : null,
            'recorded' => $recorded, 'timecode' => $tc, 'reel' => $tag('reel_name'), 'camera' => $camera];
}

// proxy-made.tsv (appended by proxy.sh, never emptied) -> the media ledger.
// Reads only what is new since last time.
function media_import(): array {
    require_once __DIR__ . '/schema.php';
    db_init(); $db = db();
    $src = web_dir() . '/proxy-made.tsv';
    if (!is_readable($src)) return ['state' => 'waiting'];
    $at = (int)meta_get('proxy_made_at', '0');
    if ($at > filesize($src)) $at = 0;                // the file was started again
    $h = fopen($src, 'r'); fseek($h, $at);
    $id  = $db->prepare('SELECT id FROM files WHERE path = ?');
    $put = $db->prepare('INSERT OR REPLACE INTO media (file_id,width,height,fps,codec,duration,proxy_at,recorded,timecode,reel,camera,asis)
                         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
    $n = 0; $lost = 0;
    $db->exec('BEGIN');
    while (($l = fgets($h)) !== false) {
        if (!str_ends_with($l, "\n")) break;          // still being written: next time
        $at += strlen($l);
        [$path, $ts, $probe, $asis] = array_pad(explode("\t", rtrim($l, "\n"), 4), 4, '');
        $id->bindValue(1, $path); $r = $id->execute()->fetchArray(SQLITE3_NUM); $id->reset();
        if (!$r) { $lost++; continue; }                // ponytail: not in search yet; its proxy still exists, only the details are missing
        $p = media_probe($probe);
        foreach ([$r[0], $p['width'], $p['height'], $p['fps'], $p['codec'], $p['duration'], (int)$ts,
                  $p['recorded'], $p['timecode'], $p['reel'], $p['camera'], $asis === '1' ? '1' : null] as $i => $v)
            $put->bindValue($i + 1, $v);
        $put->execute(); $put->reset(); $n++;
    }
    fclose($h);
    meta_set('proxy_made_at', (string)$at);
    $db->exec('COMMIT');
    return ['added' => $n, 'not_in_search' => $lost];
}

// What a folder holds, from the search catalogue: instant, no job to wait for.
// When its turn comes, proxy.sh reads the folder itself again, so footage that
// arrived since still gets its proxy. Kept 10 minutes, so the list stays quick.
// Whether a proxy exists is looked up on the VIDEO share, so only the runner
// ($look, once a minute, when VIDEO answers) and a person's own click do that.
// A page asking every few seconds gets the last answer, however old, or a
// first guess from search alone (have = 0) until the runner has looked.
function prepare_plan(string $rel, bool $fresh = false, bool $look = true): array {
    $f = web_dir() . '/prepare-plan.json';
    $cache = json_decode((string)@file_get_contents($f), true) ?: [];
    // what could not be made is read as it is now, every time (a file Removed leaves the list at once); the
    // counts may be up to 10 minutes old
    if (isset($cache[$rel]['media']) && (!$look || (!$fresh && time() - $cache[$rel]['at'] < 600)))   // (one counted before 0.13.22 is counted again)
        { $all = proxy_failures($rel); return ['failures' => array_slice($all, 0, 100), 'fails' => count($all)] + $cache[$rel]; }
    // ponytail: the archive's previews answer through the share, which drops now and then; counted while it is away,
    // every preview would read as missing and "0 previews" would stay up, so the last count stands until it is back
    if (isset($cache[$rel]['media']) && !is_dir(rtrim(archive_dir(), '/') . '/PROXIES'))
        { $all = proxy_failures($rel); return ['failures' => array_slice($all, 0, 100), 'fails' => count($all)] + $cache[$rel]; }
    require_once __DIR__ . '/folders.php';
    $dir = prep_abs($rel);
    // a range, not LIKE, so the path index answers it
    $st = db()->prepare('SELECT path, bytes, m.asis FROM files LEFT JOIN media m ON m.file_id = files.id WHERE path >= ? AND path < ?');
    $st->bindValue(1, "$dir/"); $st->bindValue(2, "$dir" . '0');     // '0' sorts right after '/'
    $r = $st->execute();
    // The files: as the folder itself was last read on the disk (folders.php), the source of truth; from
    // Search's list only until it has been read once (said so: 'from' => 'search')
    $read = folder_read($dir); $rows = [];
    if ($read && (int)$read['at'] > 0) {
        $asis = [];
        while ($r && ($x = $r->fetchArray(SQLITE3_NUM))) if ($x[2] === '1') $asis[$x[0]] = 1;
        $q = db()->prepare('SELECT rel, bytes FROM folder_files WHERE folder = ?'); $q->bindValue(1, $dir); $ff = $q->execute();
        while ($x = $ff->fetchArray(SQLITE3_NUM)) $rows[] = ["$dir/$x[0]", (int)$x[1], isset($asis["$dir/$x[0]"]) ? '1' : null];
    } else while ($r && ($x = $r->fetchArray(SQLITE3_NUM))) $rows[] = $x;
    // counted from what is there, not from the last run: every video that plays (its preview, or as it is), and
    // every file the AI describes (videos and sound; still images are left out since 0.13.45), so a folder's row says
    // "40 of 40", never "25 made"
    $p = ['videos' => 0, 'have' => 0, 'previews' => 0, 'asis' => 0, 'media' => 0, 'bytes' => 0, 'to_read' => 0, 'at' => time(), 'failures' => [],
          'from' => $read && (int)$read['at'] > 0 ? 'disk' : 'search'];
    $photos = in_photo_root($dir);
    foreach ($rows as $x) {
        if (preg_match('/\/\._[^\/]*$/', $x[0])) continue;                                 // macOS leftovers
        if (not_footage($x[0])) continue;                                                  // caches and code: not counted (config.php)
        if (preg_match('/\.(wav|mp3|m4a|aiff?|aac|flac)$/i', $x[0])) { $p['media']++; continue; }
        // a folder of photos (0.17.0): its still images are described too (analyze.py's own list of them)
        if ($photos && preg_match('/\.(jpe?g|png|tiff?|heic|webp|dng)$/i', $x[0])) { $p['media']++; $p['photos'] = ($p['photos'] ?? 0) + 1; continue; }
        if (!preg_match('/\.(mxf|mov|mp4|avi|mts|m4v|braw|r3d)$/i', $x[0])) continue;   // the same list as proxy.sh
        $p['videos']++; $p['media']++; $p['bytes'] += (int)$x[1];
        if ($x[2] === '1') { $p['have']++; $p['asis']++; }                                    // light enough to play as it is
        elseif ($look && is_file((string)preview_of($x[0]))) { $p['have']++; $p['previews']++; }
        elseif ((int)$x[1] < EMPTY_VIDEO) { $p['videos']--; $p['media']--; $p['bytes'] -= (int)$x[1]; }                  // empty: the runner passes it by too
        else $p['to_read'] += (int)$x[1];
    }
    $all = proxy_failures($rel); $p['failures'] = array_slice($all, 0, 100); $p['fails'] = count($all);
    if (!$look) return $p;
    // ponytail: the share can answer for the folder while its files do not (just after the Mac wakes, or a drop it has
    // not noticed): every preview reads as missing at once. Previews never all vanish between two counts, so a folder
    // that had them and now has none keeps its last count for an hour from the first such count (saved, so the share
    // is asked again in 10 minutes, not every minute); still none after that hour, the zero is said
    $old = $cache[$rel] ?? null;
    // 0.18.26: the same for most of them gone at once (7,085 read as 136 while the share was busy feeding a long run
    // of previews): fewer than half of the last count is not believed for an hour either. The goal reads this count.
    if ($old && (int)($old['previews'] ?? 0) > 0 && $p['previews'] < (int)$old['previews'] / 2 && $p['videos'] > 0
        && time() - (int)($old['zero_since'] ?? time()) < 3600) {
        $p = ['failures' => $p['failures'], 'fails' => $p['fails'], 'at' => time(), 'zero_since' => (int)($old['zero_since'] ?? time())] + $old;
    }
    $cache[$rel] = $p;
    @file_put_contents("$f.new", json_encode($cache)) && @rename("$f.new", $f);
    return $p;
}

// How fast proxies are really made here: bytes per second over the last 200
// made (proxy.sh writes one line per proxy). 0 until the first ones exist.
function proxy_rate(): float {
    $b = 0; $s = 0;
    foreach (array_slice(@file(web_dir() . '/proxy-speed.tsv') ?: [], -200) as $l) {
        [$bytes, $secs] = array_pad(explode("\t", rtrim($l)), 2, 0);
        if ((int)$secs > 0) { $b += (int)$bytes; $s += (int)$secs; }
    }
    return $s > 0 ? $b / $s : 0.0;
}

// Files in a folder whose proxy could not be made, and why (ffmpeg's words),
// leaving out any made since.
function proxy_failures(string $rel): array {
    $dir = prep_abs($rel); $out = [];
    foreach (@file(web_dir() . '/proxy-failed.tsv') ?: [] as $l) {
        [$src, $at, $why] = array_pad(explode("\t", rtrim($l, "\n"), 3), 3, '');
        if (!str_starts_with($src, "$dir/") || not_footage($src)) continue;
        $out[$src] = ['file' => substr($src, strlen("$dir/")), 'at' => (int)$at, 'why' => $why, 'src' => $src];
    }
    // a file made since, or not there any more (moved to Recently Removed, or elsewhere) leaves the list
    return array_values(array_filter($out, fn($f) => is_file($f['src']) && (int)@filesize($f['src']) >= EMPTY_VIDEO && !is_file((string)preview_of($f['src']))));
}

// rel folder => when it was (last) asked for
function prepare_list(): array {
    $out = [];
    foreach (@file(prep_file()) ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[0] ?? '') !== '') $out[$f[0]] = (int)($f[1] ?? 0);
    }
    return $out;
}

function prepare_save(array $list): bool {
    $body = '';
    foreach ($list as $rel => $t) $body .= "$rel\t$t\n";
    $f = prep_file();
    return @file_put_contents("$f.new", $body) !== false && @rename("$f.new", $f);
}

// The Describe list follows moves (Tidy up, File in: every move goes through follow_moves). A folder on the list
// whose files moved is put where they went: the same place inside it (old/x/y.mov → new/x/y.mov gives new), its
// place and history kept (when it was asked, its proxies' runs, its line for the helper). Only when the folder is
// not there any more: a subfolder moved out of it leaves it where it is. [[old, new], …] absolute, in the archive.
function prepare_follow(array $pairs): array {
    $A = rtrim(archive_dir(), '/'); $list = prepare_list(); $moved = [];
    foreach (array_keys($list) as $rel) {
        if ($rel === '' || str_starts_with($rel, '/') || is_dir("$A/$rel")) continue;
        $votes = [];
        foreach ($pairs as [$a, $b]) {
            if (!str_starts_with($a, "$A/$rel/")) continue;
            $tail = substr($a, strlen("$A/$rel"));                       // /x/y.mov
            if (str_ends_with($b, $tail) && str_starts_with($b, "$A/")) { $n = substr($b, strlen($A) + 1, -strlen($tail)); $votes[$n] = ($votes[$n] ?? 0) + 1; }
        }
        if (!$votes) continue;
        arsort($votes); $to = array_key_first($votes);
        if ($to !== '' && !isset($list[$to])) $moved[$rel] = $to;
    }
    if ($moved) prepare_rename($moved);
    return $moved;
}

// Each folder [old rel => new rel] renamed on the list, in place, with what belongs to it.
function prepare_rename(array $moved, string $how = 'it was moved'): void {
    $W = web_dir(); $h = rtrim(helper_archive(), '/');
    $list = []; foreach (prepare_list() as $rel => $t) $list[$moved[$rel] ?? $rel] = $t;
    prepare_save($list);
    // its proxies' runs (so "✓ 73 made" stays), the helper's queue line, what is next for proxies
    $runs = ''; foreach (@file("$W/proxy-folders.tsv") ?: [] as $l) { $f = explode("\t", rtrim($l, "\n")); if (isset($moved[$f[0]])) { $f[0] = $moved[$f[0]]; $runs .= implode("\t", $f) . "\n"; } }
    if ($runs !== '') @file_put_contents("$W/proxy-folders.tsv", $runs, FILE_APPEND);
    $q = @file("$W/ingest-queue.tsv") ?: [];
    if ($q && $h !== '') {
        $q2 = array_map(function ($l) use ($moved, $h) { foreach ($moved as $a => $b) if (str_starts_with($l, "analyze\t$h/$a\t")) return "analyze\t$h/$b\t" . substr($l, strlen("analyze\t$h/$a\t")); return $l; }, $q);
        if ($q2 !== $q) { @file_put_contents("$W/ingest-queue.tsv.new", implode('', $q2)); @rename("$W/ingest-queue.tsv.new", "$W/ingest-queue.tsv"); }
    }
    $nx = trim((string)@file_get_contents("$W/proxy-next.txt"));
    if (isset($moved[$nx])) @file_put_contents("$W/proxy-next.txt", $moved[$nx] . "\n");
    require_once __DIR__ . '/activity.php';
    foreach ($moved as $a => $b) activity_add('changed', "Describe list: $a is now $b ($how)");
}

// Folders on the list that were moved before the list followed moves: found again from the moves themselves,
// never from a name (a folder of the same name elsewhere, a cache that copies a drive's folder names, is not it).
// Every move is written down in _rushes/origin ("moved  old  new", by Tidy up and by File in); the folder's old
// files are followed there, through every later move, and the folder is where they are now. Not found that way:
// its row says it is gone, with the folders of that name as a hint only. -> [old rel => [hints]]
function prepare_find_moved(): array {
    $A = rtrim(archive_dir(), '/'); $h = rtrim(helper_archive(), '/');
    if (!is_dir($A)) return [];                                   // the archive not connected: nothing is gone
    $gone = array_values(array_filter(array_keys(prepare_list()), fn($r) => $r !== '' && !str_starts_with($r, '/') && !is_dir("$A/$r")));
    if (!$gone) return [];
    // asked every few seconds while Describe is open: the records are read again only when they or the list change
    $recs = glob("$A/_rushes/origin/*.tsv") ?: []; sort($recs);
    $sig = md5(implode('|', $gone) . '#' . implode('|', array_map(fn($f) => basename($f) . ':' . @filesize($f), $recs)));
    $memo = json_decode((string)@file_get_contents(web_dir() . '/prepare-gone.json'), true);
    if (($memo['sig'] ?? '') === $sig) return $memo['lost'] ?? [];
    $local = fn(string $p) => $h !== '' && $h !== $A && str_starts_with($p, "$h/") ? $A . substr($p, strlen($h)) : $p;
    $moved = []; $lost = [];
    // the records, oldest first; only the lines under a folder looked for (or under where it went) count
    foreach ($gone as $rel) {
        $at = $rel;
        for ($hop = 0; $hop < 6 && !is_dir("$A/$at"); $hop++) {
            $pre = "$A/$at/"; $votes = [];
            foreach ($recs as $f) {
                $fh = @fopen($f, 'r'); if (!$fh) continue;
                while (($l = fgets($fh)) !== false) {
                    if (strncmp($l, "moved\t", 6) !== 0) continue;
                    $x = explode("\t", rtrim($l, "\n"));
                    if (count($x) < 3) continue;
                    $o = $local($x[1]); if (!str_starts_with($o, $pre)) continue;
                    $n = $local($x[2]); $tail = substr($o, strlen($pre) - 1);        // /x/y.mov
                    if (str_ends_with($n, $tail) && str_starts_with($n, "$A/")) { $k = substr($n, strlen($A) + 1, -strlen($tail)); $votes[$k] = ($votes[$k] ?? 0) + 1; }
                }
                fclose($fh);
            }
            if (!$votes) break;
            arsort($votes); $at = array_key_first($votes);
        }
        if ($at !== $rel && is_dir("$A/$at")) $moved[$rel] = $at;
        else $lost[$rel] = prepare_name_hints($rel);
    }
    if ($moved) prepare_rename($moved, 'its files were followed through the moves written down');
    else @file_put_contents(web_dir() . '/prepare-gone.json', json_encode(['sig' => $sig, 'lost' => $lost], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE));
    return $lost;
}

// Folders of the same name, from Search: shown on a gone folder's row as a hint, never taken by themselves
function prepare_name_hints(string $rel): array {
    require_once __DIR__ . '/schema.php'; db_init();
    $A = rtrim(archive_dir(), '/'); $name = basename($rel);
    $st = db()->prepare("SELECT path FROM files WHERE path LIKE ? ESCAPE '\\' LIMIT 5000");
    $st->bindValue(1, '%/' . addcslashes($name, '%_\\') . '/%');
    $r = $st->execute(); $at = [];
    while ($row = $r->fetchArray(SQLITE3_NUM)) {
        $p = $row[0]; if (!str_starts_with($p, "$A/")) continue;
        $i = strpos($p, "/$name/"); $f = substr($p, strlen($A) + 1, $i + strlen($name) - strlen($A));
        if (is_dir("$A/$f")) $at[$f] = 1;
    }
    return array_keys($at);
}

// The helper's line for a folder 0.13.18 took by its name stayed in its queue when the list was put back: the
// helper went on describing that folder (a cache, no videos). Lines for those folders are taken out. Once.
function prepare_drop_guessed_lines(): void {
    $W = web_dir(); $h = rtrim(helper_archive(), '/');
    if (file_exists("$W/prepare-undo-lines.done") || $h === '') return;
    $wrong = [];
    foreach (@file("$W/activity.tsv") ?: [] as $l)
        if (preg_match('/Describe list: .+? had been taken for (.+?) by its name alone/', $l, $m)) $wrong[] = "analyze\t$h/$m[1]\t";
    if ($wrong) {
        $q = @file("$W/ingest-queue.tsv") ?: [];
        $q2 = array_values(array_filter($q, function ($l) use ($wrong) { foreach ($wrong as $w) if (str_starts_with($l, $w)) return false; return true; }));
        if ($q2 !== $q) { @file_put_contents("$W/ingest-queue.tsv.new", implode('', $q2)); @rename("$W/ingest-queue.tsv.new", "$W/ingest-queue.tsv"); }
    }
    @touch("$W/prepare-undo-lines.done");
}

// 0.13.18 found two folders again by their name alone, and one of those was a cache's copy of a drive's folder
// names. Each folder put on the list that way, now with no videos in it, goes back to the name it had, to be
// found again from the moves (prepare_find_moved). Once; Activity says so.
function prepare_undo_name_guesses(): void {
    $W = web_dir(); $A = rtrim(archive_dir(), '/');
    if (file_exists("$W/prepare-undo-names.done")) return;
    $list = prepare_list(); $back = [];
    foreach (@file("$W/activity.tsv") ?: [] as $l)
        if (preg_match('/Describe list: (.+?) moved to (.+?), and the list follows it/', $l, $m) && isset($list[$m[2]]) && !isset($list[$m[1]])) {
            $videos = 0;
            if (is_dir("$A/$m[2]")) foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$A/$m[2]", FilesystemIterator::SKIP_DOTS)) as $f)
                if (preg_match('/\.(mxf|mov|mp4|avi|mts|m4v|braw|r3d)$/i', $f->getFilename())) { $videos++; break; }
            if (!$videos) $back[$m[2]] = $m[1];
        }
    if ($back) {
        $new = []; foreach ($list as $rel => $t) $new[$back[$rel] ?? $rel] = $t;
        prepare_save($new);
        require_once __DIR__ . '/activity.php';
        foreach ($back as $wrong => $was) activity_add('changed', "Describe list: $was had been taken for $wrong by its name alone (a mistake); it is looked for again from the moves written down");
    }
    @touch("$W/prepare-undo-names.done");
}

// The proxy build going on now, if any (proxy.sh writes it as it goes).
// A proxy build is running only if the process in proxy.pid really is proxy.sh:
// the number can outlive its job and belong to another program later.
function proxy_alive(): bool {
    // On a Mac the runner makes them (runner.py) and leaves a heartbeat while it does: there is no /proc
    if (on_mac()) return time() - (int)@file_get_contents(web_dir() . '/proxy-alive.txt') < 60;
    $pid = (int)@file_get_contents(web_dir() . '/proxy.pid');
    return $pid > 0 && str_contains((string)@file_get_contents("/proc/$pid/cmdline"), 'proxy.sh');
}

// Why the list is where it is, in words, for the page.
function prepare_why(): array {
    $now = proxy_now(); $nf = web_dir() . '/proxy-next.txt';
    if (!empty($now['running']))
        return ['state' => 'making', 'text' => 'Previews are being made now' . (($now['only'] ?? '') !== '' ? ' for ' . $now['only'] : '') . '.'];
    // asked with Start now (or Manage's tools), not started yet
    foreach (glob(web_dir() . '/queue/*.job') ?: [] as $j)
        if (preg_match('/^ACTION=proxy-build$/m', (string)@file_get_contents($j))) {
            preg_match('/^QUERY=(.*)$/m', (string)@file_get_contents($j), $m);
            $age = time() - (int)filemtime($j);
            return $age < 180
                ? ['state' => 'asked', 'text' => 'Started ' . $age . ' s ago: Rushes begins ' . ($m[1] ?? 'the previews') . ' at its next turn, within a minute.']
                : ['state' => 'stuck', 'text' => 'Started ' . (int)round($age / 60) . ' minutes ago and Rushes has not taken the job. Is its runner going? Overview says when it was last seen.'];
        }
    if (is_file($nf)) {
        $age = time() - (int)filemtime($nf); $f = trim((string)@file_get_contents($nf));
        return $age < 180
            ? ['state' => 'starting', 'text' => "$f starts at Rushes' next turn, within a minute."]
            : ['state' => 'stuck', 'text' => "$f was due to start " . max(3, (int)round($age / 60)) . " minutes ago and has not. Press Start now; if it still does not start, the raw log in Overview says why."];
    }
    return ['state' => 'idle', 'text' => ''];
}

function proxy_now(): array {
    $p = [];
    foreach (@file(web_dir() . '/proxy-status.txt') ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $p[$f[0]] = $f[1] ?? ''; }
    $p['running'] = proxy_alive();
    return $p;
}

// Each folder's last finished (or stopped) proxy run.
function proxy_runs(): array {
    $out = [];
    foreach (@file(web_dir() . '/proxy-folders.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (count($f) >= 7) $out[$f[0]] = ['state' => $f[1], 'ok' => (int)$f[2], 'failed' => (int)$f[3],
                                            'later' => (int)$f[4], 'total' => (int)$f[5], 'at' => (int)$f[6]];
    }
    return $out;
}

// Describing, per helper path: the last finished run, and the one going on now.
function described_runs(): array {
    $out = [];
    foreach (@file(web_dir() . '/ingest-history.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[1] ?? '') === 'analysed')
            $out[$f[2]] = ['files' => (int)$f[3], 'when' => $f[0], 'note' => $f[6] ?? '',
                           'asked' => preg_match('/asked=(\d+)/', $f[6] ?? '', $m) ? (int)$m[1] : 0];
    }
    return $out;
}

function describing_now(): array {
    $s = [];
    foreach (['describe-status.tsv', 'ingest-status.tsv'] as $file) {      // its own lane; an older helper says it in the copy status
        $s = [];
        foreach (@file(web_dir() . "/$file") ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $s[$f[0]] = $f[1] ?? ''; }
        // Listening to a long file says nothing for minutes (a newer helper repeats itself
        // every minute); the lane says idle or paused the moment it stops, so "analysing"
        // within half an hour is still at it.
        if (isset($s['ts']) && time() - (int)$s['ts'] < 1800 && ($s['phase'] ?? '') === 'analysing') return $s;
    }
    return [];
}

// Describing that cannot go on, and why, in the helper's words (the archive away, or a run stopped with an
// error): said on the folder's row and in the top bar, instead of the last thing it was doing.
function describe_status(): array {
    $s = [];
    foreach (@file(web_dir() . '/describe-status.tsv') ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $s[$f[0]] = $f[1] ?? ''; }
    return isset($s['ts']) && time() - (int)$s['ts'] < 1800 ? $s : [];
}
// How many folders wait to be described: asked for, and not described for that request yet. A folder asked for
// several times (a folder of photos is, every night) waits only for its newest request: counted by each line of
// the list, as before 0.18.22, the top bar said "Describing · 7 folders with previews ready" for days after the
// last of them was done. And when the helper has looked since the newest request and found nothing to describe,
// nothing waits, whatever the list says.
function describe_waiting(): int {
    $runs = described_runs(); $asked = [];
    foreach (@file(web_dir() . '/ingest-queue.tsv') ?: [] as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[0] ?? '') === 'analyze' && ($f[1] ?? '') !== '') $asked[$f[1]] = max($asked[$f[1]] ?? 0, (int)($f[2] ?? 0));
    }
    $q = 0;
    foreach ($asked as $folder => $at) if (($runs[$folder]['asked'] ?? -1) < $at) $q++;
    $m = describe_status();
    if ($q && ($m['phase'] ?? '') === 'idle' && time() - (int)($m['ts'] ?? 0) < 600 && (int)$m['ts'] > max($asked) + 120) return 0;
    return $q;
}
function describing_blocked(): array {
    $s = [];
    foreach (@file(web_dir() . '/describe-status.tsv') ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $s[$f[0]] = $f[1] ?? ''; }
    return (($s['phase'] ?? '') === 'blocked' && isset($s['ts']) && time() - (int)$s['ts'] < 1800) ? $s : [];
}

// Where each prepared folder stands, step by step. The one source of truth for
// both the page and prepare_advance, so they can never disagree.
function prepare_table(bool $look = false): array {
    require_once __DIR__ . '/folders.php';
    $h = rtrim(helper_archive(), '/');
    $runs = proxy_runs(); $now = proxy_now(); $desc = described_runs(); $dnow = describing_now(); $dno = describing_blocked(); $rate = proxy_rate();
    $queue = array_map('rtrim', @file(web_dir() . '/ingest-queue.tsv') ?: []);
    $rows = []; $goals = prepare_goal();
    // the archive itself not connected (a share that dropped): its folders are away, not gone
    $A = rtrim(archive_dir(), '/'); $away = !is_dir($A); $aname = settings()['archive']['label'] ?? basename($A);
    foreach (prepare_list() as $rel => $asked) {
        $run = $runs[$rel] ?? null;
        $mine = $run && $run['at'] >= $asked;                      // a run since it was asked for
        if (($now['state'] ?? '') === 'no-room' && ($now['only'] ?? '') === $rel && (int)($now['at'] ?? 0) >= $asked)
            $px = ['step' => 'no-room', 'need' => (int)$now['need'], 'free' => (int)$now['free']];
        elseif (!empty($now['running']) && ($now['only'] ?? '') === $rel && ($now['state'] ?? '') === 'building')
            $px = ['step' => 'making', 'done' => (int)$now['done'], 'total' => (int)$now['total'], 'ok' => (int)$now['ok']];
        elseif (str_starts_with($rel, '/') && !(kept_drive_of($rel)['connected'] ?? false))
            $px = ['step' => 'unplugged'];                         // a kept drive: its previews are made while it is plugged in
        elseif (($now['state'] ?? '') === 'no-ffmpeg')
            $px = ['step' => 'no-ffmpeg'];
        elseif ($mine && $run['state'] === 'stopped')
            $px = ['step' => 'stopped', 'why' => ($now['only'] ?? '') === $rel ? ($now['why'] ?? '') : ''] + $run;
        elseif ($mine && $run['state'] === 'done')
            // files that were still arriving, or that failed: asked for again by the goal (prepare_goal), which knows
            // when to stop. Before 0.18.26 this said 'again' every two hours for ever, on files that never came right.
            $px = ['step' => 'done'] + $run;
        else
            $px = ['step' => 'waiting'];

        if (isset(prepare_nopreview()[$rel]) && $px['step'] !== 'making')
            $px = ['step' => 'skipped'];                           // Describe without previews: the originals are read
        if (!str_starts_with($rel, '/') && $away)
            $px = ['step' => 'away', 'name' => $aname];
        elseif (!str_starts_with($rel, '/') && !is_dir("$A/$rel"))   // moved away, and not found again
            $px = ['step' => 'gone'];
        $path = str_starts_with($rel, '/') ? $rel : "$h/$rel";     // a kept drive's folder is where it is
        $d = $desc[$path] ?? null;
        if ($dnow && ($dnow['source'] ?? '') === $path)
            $ds = ['step' => 'describing', 'n' => (int)($dnow['n'] ?? 0), 'of' => (int)($dnow['of'] ?? 0),
                   'file' => basename((string)($dnow['file'] ?? '')), 'doing' => (string)($dnow['step'] ?? '')];
        elseif ($dno && ($dno['source'] ?? '') === $path)
            $ds = ['step' => 'blocked', 'why' => (string)($dno['note'] ?? '')];
        elseif ($d && $d['asked'] === $asked)            // described for this very request
            $ds = ['step' => 'done'] + $d;
        elseif ($px['step'] === 'gone')
            $ds = ['step' => 'gone'];
        elseif ($px['step'] === 'away')
            $ds = ['step' => 'away', 'name' => $aname];
        elseif (in_array("analyze\t$path\t$asked", $queue, true))
            $ds = ['step' => 'queued'];
        else
            $ds = ['step' => in_array($px['step'], ['done', 'again', 'skipped'], true) ? 'next' : 'waiting'];
        // Time left for its proxies. While they are being made: from this folder's own pace, once 3 files
        // and a minute are behind it (4K is limited by encoding, not by reading, and goes several times
        // slower than earlier folders' average); before that, "working it out". A folder not started:
        // a guess from earlier folders, said as one. Never a number the app cannot stand behind.
        $plan = prepare_plan($rel, false, $look); $left = null; $how = '';
        if ($px['step'] === 'making') {
            $secs = (int)($now['at'] ?? 0) - (int)($now['run_t0'] ?? 0);
            if ((int)($now['run_files'] ?? 0) >= 3 && $secs >= 60 && (int)($now['run_bytes'] ?? 0) > 0 && $px['total'] > 0) {
                $left = (int)round($plan['bytes'] * (1 - $px['done'] / $px['total']) / ((int)$now['run_bytes'] / $secs));
                $how = 'measured';
            } else $how = 'working';
        } elseif ($rate > 0 && !in_array($px['step'], ['done', 'skipped'], true)) {
            $left = (int)round($plan['to_read'] / $rate); $how = 'guess';
        }
        $rd = folder_read(prep_abs($rel));
        $rows[] = ['folder' => $rel, 'asked' => $asked, 'plan' => $plan, 'left' => $left, 'left_how' => $how,
                   'read' => $rd ? ['state' => $rd['state'], 'at' => (int)$rd['at'], 'seen' => (int)$rd['seen'], 'missing' => (int)$rd['missing'],
                                    'added' => (int)$rd['added'], 'prev_at' => (int)$rd['prev_at'], 'why' => (string)$rd['why']] : null,
                   'failures' => $plan['failures'] ?? [], 'proxies' => $px, 'describe' => $ds, 'goal' => prepare_goal_of($rel, $px, $ds, $plan, $goals)];
    }
    return $rows;
}

// ── the goal (0.18.26) ───────────────────────────────────────────────────────────────────────────────────
// A folder on the list has a goal: every video in it plays, and what is in it is described. Until 0.18.26 the list
// was a to-do list: a folder was done when its one run ended, whatever the run left behind. Two departments closed
// that way with thousands of videos unmade (a share that dropped, before 0.13.58 waited for it), and footage filed
// into a department later was never seen again; the page said "now" beside them for two months.
// Now, once a minute (prepare_advance), a finished folder is looked at again: videos with no preview, or more
// files than when it was last asked for, and it is asked for again by itself: the list does the rest, as Try again
// does. With patience: a run that made nothing new is followed by the next one an hour later, then a day, then a
// week; after that the folder is left, and said to need a person (the page marks it; Try again starts it afresh).
//   prepare-goal.json: folder => ['at' => last asked by the goal, 'tries' => runs in a row that made nothing,
//                                  'missing' => videos with no preview then, 'media' => files to describe then]
const GOAL_WAITS = [3600, 86400, 604800];
const GOAL_SOON = 600;                                  // after a run that did make some: ten minutes, not at once
function prepare_goal(?array $save = null): array {
    $f = web_dir() . '/prepare-goal.json';
    if ($save !== null) { @file_put_contents("$f.new", json_encode($save, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false && @rename("$f.new", $f); return $save; }
    return json_decode((string)@file_get_contents($f), true) ?: [];
}
// What the goal says of one row: null when the folder is at its goal, or still on its way through the list.
//   ['state' => 'due' (asked again now) | 'later' (asked again at 'next') | 'stuck' (left: needs a person),
//    'missing' => videos with no preview, 'new' => files more than when last asked, 'tries', 'next']
function prepare_goal_of(string $rel, array $px, array $ds, array $plan, ?array $all = null, ?int $now = null): ?array {
    if ($px['step'] !== 'done' || $ds['step'] !== 'done') return null;          // on its way, stopped by someone, away, unplugged
    if (($plan['from'] ?? '') !== 'disk' || in_photo_root(prep_abs($rel))) return null;   // not read on the disk yet; photos have their own nightly look
    $g = ($all ?? prepare_goal())[$rel] ?? null; $now ??= time();
    $missing = max(0, (int)$plan['videos'] - (int)$plan['have']);
    $new = $g ? max(0, (int)$plan['media'] - (int)$g['media']) : 0;
    if (!$missing && !$new) return null;
    if (!$g) return ['state' => 'due', 'missing' => $missing, 'new' => 0, 'tries' => 0, 'next' => $now];
    $better = $new > 0 || $missing < (int)$g['missing'];                        // the last run made some, or there is more to do
    $tries = $better ? 0 : (int)$g['tries'] + 1;
    if ($tries > count(GOAL_WAITS)) return ['state' => 'stuck', 'missing' => $missing, 'new' => $new, 'tries' => $tries - 1, 'next' => 0];
    $next = (int)$g['at'] + ($better ? GOAL_SOON : GOAL_WAITS[$tries - 1]);
    return ['state' => $next <= $now ? 'due' : 'later', 'missing' => $missing, 'new' => $new, 'tries' => $tries, 'next' => $next];
}
// Asks again for every folder whose goal is due. -> the folders asked for.
function prepare_goal_fill(array $table): array {
    $all = prepare_goal(); $list = prepare_list(); $did = [];
    foreach ($table as $r) {
        $g = $r['goal'] ?? null; $rel = $r['folder'];
        if (!$g) { if (isset($all[$rel]) && $r['proxies']['step'] === 'done' && $r['describe']['step'] === 'done') unset($all[$rel]); continue; }   // at its goal: forgotten
        if ($g['state'] !== 'due' || !isset($list[$rel])) continue;
        $all[$rel] = ['at' => time(), 'tries' => $g['tries'], 'missing' => $g['missing'], 'media' => (int)$r['plan']['media']];
        $list[$rel] = time(); $did[] = $rel;
    }
    if ($did && !prepare_save($list)) return [];
    if (json_encode($all) !== json_encode(prepare_goal())) prepare_goal($all);
    return $did;
}

// Folders to describe without previews (Describe without previews on their row): their originals are read.
function prepare_nopreview(?string $set = null, bool $on = true): array {
    static $r = null;
    $f = web_dir() . '/prepare-nopreview.json';
    if ($r === null || $set !== null) $r = json_decode((string)@file_get_contents($f), true) ?: [];
    if ($set !== null) { if ($on) $r[$set] = time(); else unset($r[$set]); @file_put_contents($f, json_encode($r, JSON_UNESCAPED_SLASHES)); }
    return $r;
}

// Folders someone said Not now to (0.18.29): folder => said again from then on, a month later.
function prepare_notnow(?string $set = null): array {
    $f = web_dir() . '/prepare-notnow.json';
    $r = array_filter(json_decode((string)@file_get_contents($f), true) ?: [], fn($t) => $t > time());
    if ($set !== null) { $r[$set] = time() + 30 * 86400; if (@file_put_contents($f, json_encode($r, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) === false) return []; }
    return $r;
}

// Folders whose proxies were stopped for one started first (analyze.php action=first): they carry on
// by themselves, in their place, instead of waiting for Try again.
function prepare_resume(?string $add = null, bool $on = true): array {
    $f = web_dir() . '/prepare-resume.json';
    $r = json_decode((string)@file_get_contents($f), true) ?: [];
    if ($add !== null) { if ($on) $r[$add] = time(); else unset($r[$add]); @file_put_contents($f, json_encode($r, JSON_UNESCAPED_SLASHES)); }
    return $r;
}

// The folders that can be described, from the search catalogue (instant: nothing is walked over the share),
// each with how many videos it holds and whether it is on the list already. The Folders to describe box offers
// them as you type (0.13.54: the Mac's "Choose folder" window walked every file of the folder over the network
// before the page heard anything, so a big folder never arrived).
//   GET ?folders  ->  {folders: [{folder, videos, on: "yes"|"part"|""}]}
// The archive's folders three deep (VIDEOS/Department/2024), a drive kept where it is two deep below its top;
// Rushes' own folders (PROXIES, _rushes, anything starting with _ or .) left out.
function folders_offered(): array {
    $root = rtrim(archive_dir(), '/');
    $cache = web_dir() . '/folders-offered.json';
    $c = @json_decode((string)@file_get_contents($cache), true);
    if (is_array($c) && time() - (int)($c['at'] ?? 0) < 600) return $c['folders'];
    require_once __DIR__ . '/schema.php';
    $n = [];
    // read once; a drive's folders only where they can be added (previews of a drive are made by the Rushes app on a Mac)
    $drives = can_preview_drives() ? array_values(array_filter(array_map(fn($d) => rtrim((string)$d['path'], '/'), drives_seen()))) : [];
    $r = db()->query("SELECT path FROM files WHERE kind = 'video'");
    while ($x = $r->fetchArray(SQLITE3_NUM)) {
        $p = (string)$x[0]; $dr = '';
        if (str_starts_with($p, "$root/")) { $base = ''; $parts = explode('/', substr($p, strlen($root) + 1)); $deep = 3; }
        else {
            foreach ($drives as $d) if (str_starts_with($p, "$d/")) { $dr = $d; break; }
            if ($dr === '') continue;
            $base = $dr; $parts = explode('/', substr($p, strlen($dr) + 1)); $deep = 2;
        }
        array_pop($parts);                                         // the file's own name
        if (!$parts || $parts[0] === '' || $parts[0] === 'PROXIES' || $parts[0][0] === '_' || $parts[0][0] === '.') continue;
        $f = $base;
        foreach (array_slice($parts, 0, $deep) as $part) {
            // a name the list would refuse (analyze.php, action prepare) is not offered, nor anything inside it
            if ($part === '' || $part[0] === '.' || $part === '..' || preg_match('/[\x00-\x1f\\\\`$]/', $part)) break;
            $f = $f === '' ? $part : "$f/$part";
            $n[$f] = ($n[$f] ?? 0) + 1;
        }
    }
    ksort($n, SORT_NATURAL | SORT_FLAG_CASE);
    $out = [];
    foreach ($n as $f => $k) $out[] = ['folder' => (string)$f, 'videos' => $k];
    @file_put_contents($cache, json_encode(['at' => time(), 'folders' => $out], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $out;
}

// ── a drive kept playable and described by itself (0.13.59) ──────────────────────────────────────────────
// One switch per drive (Overview: the drive's card, and its page). On: every folder of it that has videos goes
// on the list by itself, a folder made later too; the list does the rest as it always has (previews, then
// descriptions, one folder at a time). Off until someone turns it on: a whole drive is days of the Mac's work.
// Videos and their sound: describing has left still images out since 0.13.45.
//   root ('' = the archive, else the top of a drive kept where it is) => ['on' => when or 0, 'out' => [folders left out]]
function prepare_auto(?array $save = null): array {
    $f = web_dir() . '/prepare-auto.json';
    if ($save !== null)
        return @file_put_contents("$f.new", json_encode($save, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) !== false && @rename("$f.new", $f) ? $save : [];
    // The archive's switch is on until someone turns it off (0.18.26): the goal is the whole shelf, and a department
    // nobody put on the list (the biggest one, left for last and forgotten) is part of it. A drive's stays off until
    // it is turned on: a drive plugged in is days of work nobody asked for.
    return (json_decode((string)@file_get_contents($f), true) ?: []) + ['' => ['on' => 1, 'out' => []]];
}

// Once a minute (prepare_advance): the folders of every drive whose switch is on that are not on the list, to its
// end, in name order. A folder with part of it on the list (or left out) is taken by its other folders, one by one;
// so is the shelf (VIDEOS/Parks, VIDEOS/Police…: a department is what one wants first, or left out).
// ponytail: as deep as folders_offered() goes (three folders into the archive, two into a drive), and videos loose
// in a folder taken by parts are not reached; a new folder is seen when Search's file list next has it.
function prepare_auto_fill(): array {
    require_once __DIR__ . '/drive.php';                       // archive_folder_is(): on the shelf, or waiting to be filed
    $auto = array_filter(prepare_auto(), fn($a) => !empty($a['on']));
    if (!$auto) return [];
    $list = prepare_list(); $added = [];
    foreach ($auto as $root => $a) {
        $root = (string)$root;
        if ($root !== '' && !can_preview_drives()) continue;
        foreach (array_column(folders_offered(), 'folder') as $f) {
            if ($root === '' ? str_starts_with($f, '/') : !str_starts_with($f, "$root/")) continue;
            if ($root === '' && in_array(SHARED, array_slice(explode('/', $f), 0, 2), true)) continue;      // graphics and fonts: nobody searches them as footage
            if ($root === '' && $f === shelf_name()) continue;   // the shelf itself is never one folder on the list: its departments are, each in its turn
            // footage waiting to be filed (a server copied in, what Tidy up has yet to put on the shelf) is passed by:
            // much of it is a second copy of what the shelf has. Filed, it is taken; by hand it can be added any time.
            if ($root === '' && archive_folder_is(explode('/', $f)[0]) === 'waiting') continue;
            foreach (array_merge(array_map('strval', array_keys($list)), (array)($a['out'] ?? [])) as $l)
                if ($f === $l || str_starts_with($f, "$l/") || str_starts_with($l, "$f/")) continue 2;
            if (!is_dir(prep_abs($f))) continue;               // not there now (the share away, the drive unplugged): next minute
            $list[$f] = time(); $added[] = $f;
        }
    }
    if ($added) prepare_save($list);
    return $added;
}

// A folder of photos (0.17.0) is on the Describe list by itself, read from its originals (photos need no
// preview), and asked for again whenever the runner's nightly look found its list changed: describing walks past
// what is described and takes what is new. -> the folders put on the list or asked for again.
function prepare_photos(): array {
    $list = prepare_list(); $did = [];
    foreach (drives_seen() as $d) {
        if (empty($d['photos']) || empty($d['connected'])) continue;
        $root = rtrim((string)$d['path'], '/');
        $listed = (int)@filemtime(web_dir() . '/drives/' . drive_key($d) . '.tsv');
        if (!$listed) continue;                                   // not listed yet: nothing to describe from
        if (isset($list[$root]) && (int)$list[$root] >= $listed) continue;
        if (!isset(prepare_nopreview()[$root])) prepare_nopreview($root, true);
        $list[$root] = time(); $did[] = $root;
    }
    if ($did) prepare_save($list);
    return $did;
}

// Once a minute: start what is next. Writes proxy-next.txt and queue lines only.
function prepare_advance(): array {
    $h = rtrim(helper_archive(), '/');
    $auto = array_merge(prepare_photos(), prepare_auto_fill());
    $next = ''; $queued = [];
    $building = !empty(proxy_now()['running']);
    $Q = web_dir() . '/ingest-queue.tsv';
    $lines = array_values(array_filter(array_map('rtrim', @file($Q) ?: []), fn($l) => $l !== ''));
    $resume = prepare_resume();
    $table = prepare_table(true);
    $goal = prepare_goal_fill($table);                         // a finished folder with videos still unmade, or new files
    if ($goal) $table = prepare_table(true);
    foreach ($table as $r) {
        $p = $r['proxies']['step'];
        if ((in_array($p, ['waiting', 'again'], true) || ($p === 'stopped' && isset($resume[$r['folder']]))) && !$building && $next === '') {
            $next = $r['folder'];
        }
        if (isset($resume[$r['folder']]) && in_array($p, ['done', 'again', 'gone'], true)) prepare_resume($r['folder'], false);   // finished: nothing left to carry on
        if (in_array($p, ['done', 'again', 'skipped'], true) && $r['describe']['step'] === 'next' && $h !== '') {
            $line = "analyze\t" . (str_starts_with($r['folder'], '/') ? $r['folder'] : "$h/{$r['folder']}") . "\t{$r['asked']}";
            if (!in_array($line, $lines, true)) { $lines[] = $line; $queued[] = $r['folder']; }
        }
    }
    if ($queued) @file_put_contents("$Q.new", implode("\n", $lines) . "\n") !== false && @rename("$Q.new", $Q);
    $nf = web_dir() . '/proxy-next.txt';
    $next !== '' ? @file_put_contents($nf, "$next\n") : @unlink($nf);
    return ['proxies_next' => $next, 'describe_queued' => $queued, 'auto_added' => $auto, 'goal_asked' => $goal];
}
