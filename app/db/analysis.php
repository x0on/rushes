<?php
// analysis.php — what the vision model saw and what was said, made searchable.
//
// The helper writes one description per media file into _rushes/analysis
// (named by the file's content fingerprint). Those files are the record; this
// copies them into the search database, one row per shot and one per line of
// speech, and is safe to run as often as you like: only files written since
// the last run are read again.
require_once __DIR__ . '/schema.php';
require_once __DIR__ . '/fast.php';

function analysis_init(): void {
    db()->exec("CREATE TABLE IF NOT EXISTS moments (
        fp TEXT NOT NULL, path TEXT NOT NULL, kind TEXT NOT NULL,   -- kind: shot or speech
        shot INTEGER, start_s REAL, end_s REAL,
        what TEXT,            -- the description, or the words spoken
        on_screen TEXT, themes TEXT, tags TEXT,
        shot_size TEXT, people TEXT, ages TEXT, light TEXT, part_of_day TEXT, mood TEXT,
        language TEXT, model TEXT,
        hay TEXT              -- everything searchable, lower case
    )");
    db()->exec('CREATE INDEX IF NOT EXISTS i_moments_fp ON moments (fp)');
    // comp: the shot's composition (describe version 4), as JSON: subject, tags, marks
    $cols = []; $r = db()->query('PRAGMA table_info(moments)'); while ($c = $r->fetchArray(SQLITE3_ASSOC)) $cols[] = $c['name'];
    if (!in_array('comp', $cols, true)) db()->exec('ALTER TABLE moments ADD COLUMN comp TEXT');
    // image sequences described as one clip (describe 0.13.44): their frames, described one by one before, are not listed
    db()->exec('CREATE TABLE IF NOT EXISTS sequences (fp TEXT PRIMARY KEY, dir TEXT, prefix TEXT, ext TEXT, digits INTEGER)');
    // wmatch(hay, pattern): a whole word, as word_pattern() writes it (SQLite has no regular expressions)
    static $fn = false;
    if (!$fn) { db()->createFunction('wmatch', fn($hay, $re) => preg_match($re, (string)$hay) ? 1 : 0, 2, SQLITE3_DETERMINISTIC); $fn = true; }
    db()->exec('CREATE INDEX IF NOT EXISTS i_moments_path ON moments (path)');   // a file's still, beside its row in Search
}

// One searched word, as the words it stands for: itself whole (not "old" inside "holding"), its
// plural or singular, and every word of its group in rules.json analysis.related ("elder" finds
// "old", "senior", "abuelo" …). -> every form of it.
function word_forms(string $word): array {
    $word = mb_strtolower(trim($word));
    $one = function (string $w): array {             // kids -> kid, babies -> baby, buses -> bus
        $f = [$w];
        if (preg_match('/ies$/u', $w)) $f[] = mb_substr($w, 0, -3) . 'y';
        elseif (preg_match('/(s|x|z|ch|sh)es$/u', $w)) $f[] = mb_substr($w, 0, -2);
        elseif (preg_match('/[^s]s$/u', $w)) $f[] = mb_substr($w, 0, -1);
        return $f;
    };
    $all = function (string $w): array {             // kid -> kids, baby -> babies, bus -> buses
        $f = [$w, $w . 's'];
        if (preg_match('/[^aeiou]y$/u', $w)) $f[] = mb_substr($w, 0, -1) . 'ies';
        if (preg_match('/(s|x|z|ch|sh)$/u', $w)) $f[] = $w . 'es';
        return $f;
    };
    $base = $one($word);
    $words = $base;
    foreach ((array)(rules()['analysis']['related'] ?? []) as $group) {
        $g = array_map(fn($x) => mb_strtolower((string)$x), (array)$group);
        if (array_intersect($base, $g)) $words = array_merge($words, $g);
    }
    $forms = [];
    foreach (array_unique($words) as $w) foreach ($all($w) as $f) $forms[$f] = true;
    return array_map('strval', array_keys($forms));
}
function word_pattern(string $word): string {        // for wmatch()
    return '/(*UCP)\b(?:' . implode('|', array_map(fn($f) => preg_quote($f, '/'), word_forms($word))) . ')\b/u';
}
// The moments one searched word is in. -> [condition on the moments table called $t, its value]: looked up in the
// index of words (fast.php) when that is whole, else every description read.
function word_hit(string $word, string $t = 'moments'): array {
    if (!fast_whole('moments')) return ["wmatch($t.hay, ?)", word_pattern($word)];
    return ["$t.rowid IN (SELECT rowid FROM moments_fast WHERE moments_fast MATCH ?)",
            implode(' OR ', array_map(fn($f) => '"' . str_replace('"', '""', $f) . '"', word_forms($word)))];
}

function analysis_dir(): string { return archive_dir() . '/_rushes/analysis'; }
// This Mac's own copy of the descriptions (the helper built in writes there first, and copies them to the
// archive when it is there: ingest.py store_sync). Read first; the archive's for anything it does not have.
function analysis_local_dir(): string { return dirname(rtrim(web_dir(), '/')) . '/analysis'; }
function analysis_files(): array {
    $local = is_dir(analysis_local_dir()) ? (glob(analysis_local_dir() . '/*/*.json') ?: []) : [];
    $have = array_flip(array_map('basename', $local));
    foreach (glob(analysis_dir() . '/*/*.json') ?: [] as $f) if (!isset($have[basename($f)])) $local[] = $f;
    return $local;
}
// One shot's still: from this Mac's copy, else the archive's ('' when neither has it)
function analysis_still(string $fp, int $shot): string {
    $rel = '/' . substr($fp, 0, 2) . "/$fp/" . sprintf('%04d', $shot) . '.jpg';
    foreach ([analysis_local_dir(), analysis_dir()] as $d) if (is_readable($d . $rel)) return $d . $rel;
    return '';
}

// The helper names files as it sees them; search shows them as this machine does.
function as_here(string $p): string {
    $h = rtrim(helper_archive(), '/');
    return ($h !== '' && str_starts_with($p, "$h/")) ? archive_dir() . substr($p, strlen($h)) : $p;
}

function analysis_import(): array {
    analysis_init(); $db = db();
    $since = (int)meta_get('analysis_at', '0'); $newest = $since; $n = 0;
    // Idle is free: the descriptions folder is only looked through while the
    // helper is describing (it says so every minute) and ten minutes after,
    // plus once a day in case one came in another way.
    $said = (int)@filemtime(web_dir() . '/describe-status.tsv');
    if (time() - $said > 600 && time() - (int)meta_get('analysis_looked', '0') < 86400) return ['added' => 0, 'state' => 'quiet'];
    meta_set('analysis_looked', (string)time());
    $ins = $db->prepare('INSERT INTO moments (fp,path,kind,shot,start_s,end_s,what,on_screen,themes,tags,
        shot_size,people,ages,light,part_of_day,mood,language,model,hay,comp) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $del = $db->prepare('DELETE FROM moments WHERE fp = ?');
    $db->exec('BEGIN');
    foreach (analysis_files() as $f) {
        $t = (int)filemtime($f);
        if ($t < $since) continue;          // the newest second again too: a file written in it is never missed
        $r = json_decode((string)@file_get_contents($f), true);
        if (!is_array($r) || empty($r['fingerprint'])) continue;
        $newest = max($newest, $t); $n++;
        $fp = $r['fingerprint'];
        // where the file was seen last: after a tidy-up, its new place
        $seen = (array)($r['seen_at'] ?? []);
        $path = as_here((string)($seen ? end($seen) : ($r['file'] ?? '')));
        $del->bindValue(1, $fp); $del->execute(); $del->reset();
        $row = function (array $v) use ($ins) {
            foreach (array_values($v) as $i => $x) $ins->bindValue($i + 1, $x);
            $ins->execute(); $ins->reset();
        };
        if (($r['kind'] ?? '') === 'sequence' && is_array($r['frame_pattern'] ?? null)) {
            $q = $db->prepare('INSERT OR REPLACE INTO sequences (fp, dir, prefix, ext, digits) VALUES (?, ?, ?, ?, ?)');
            $fpat = $r['frame_pattern'];
            foreach ([$fp, as_here((string)$fpat['dir']), (string)$fpat['prefix'], (string)$fpat['ext'], (int)$fpat['digits']] as $i => $x) $q->bindValue($i + 1, $x);
            $q->execute();
        }
        foreach ($r['shots'] ?? [] as $s) {
            if (!empty($s['parse_error'])) {                  // counted, never searchable; the raw answer stays in the file
                $row([$fp, $path, 'failed', (int)$s['shot'], (float)($s['start'] ?? 0), (float)($s['end'] ?? 0),
                      '', '', '', '', '', '', '', '', '', '', '', $r['model'] ?? '', '', null]);
                continue;
            }
            $j = fn($k) => implode(' · ', (array)($s[$k] ?? []));
            // the composition: its tags, searchable as words ("rule of thirds"); what the model "judged" (0.13.35-36 only) is left out
            $c = is_array($s['composition'] ?? null) ? $s['composition'] : null;
            $cw = $c ? str_replace('_', ' ', implode(' ', (array)($c['tags'] ?? []))) : '';
            $comp = $c ? json_encode(['subject' => $c['marks']['what'] ?? '', 'tags' => array_values((array)($c['tags'] ?? [])),
                                      'marks' => $c['marks'] ?? (object)[]], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;
            $row([$fp, $path, 'shot', (int)$s['shot'], (float)$s['start'], (float)$s['end'],
                  (string)($s['description'] ?? ''), $j('text_on_screen'), $j('themes'), $j('tags'),
                  $s['shot_size'] ?? '', $s['people'] ?? '', $j('ages'), $s['light'] ?? '',
                  $r['part_of_day'] ?? '', $s['mood'] ?? '', '', $r['model'] ?? '',
                  mb_strtolower(implode(' ', [$s['description'] ?? '', $j('text_on_screen'), $j('themes'),
                      $j('tags'), $s['shot_size'] ?? '', $s['mood'] ?? '', $cw, basename($path)])), $comp]);
        }
        foreach (($r['speech']['segments'] ?? []) as $g)
            $row([$fp, $path, 'speech', null, (float)$g['start'], (float)$g['end'], (string)$g['text'],
                  '', '', '', '', '', '', '', $r['part_of_day'] ?? '', '', $r['speech']['language'] ?? '',
                  $r['whisper'] ?? '', mb_strtolower($g['text'] . ' ' . basename($path)), null]);
    }
    $db->exec('COMMIT');
    analysis_hide_frames();
    meta_set('analysis_at', (string)$newest);
    return ['described_files' => $n];
}

// A sequence's frames described one by one (before it was known to be one clip) are taken out of Search:
// the sequence stands for them. Only Search's rows; every description file stays as it is.
function analysis_hide_frames(): int {
    $db = db(); $n = 0;
    $seqs = $db->query('SELECT fp, dir, prefix, ext, digits FROM sequences');
    while ($q = $seqs->fetchArray(SQLITE3_ASSOC)) {
        $start = rtrim($q['dir'], '/') . '/' . $q['prefix'];
        $re = '/^' . preg_quote($start, '/') . '\d{' . (int)$q['digits'] . '}' . preg_quote($q['ext'], '/') . '$/iu';
        $st = $db->prepare("SELECT DISTINCT fp, path FROM moments WHERE path >= ? AND path < ? AND fp != ?");
        $st->bindValue(1, $start); $st->bindValue(2, $start . "\u{10FFFF}"); $st->bindValue(3, $q['fp']);
        $r = $st->execute(); $gone = [];
        while ($x = $r->fetchArray(SQLITE3_NUM)) if (preg_match($re, $x[1])) $gone[$x[0]] = true;
        $r->finalize();
        foreach (array_keys($gone) as $f) { $d = $db->prepare('DELETE FROM moments WHERE fp = ?'); $d->bindValue(1, $f); $d->execute(); $n++; }
    }
    return $n;
}

// Moments matching every word: shots before speech, then by file and time.
function analysis_search(string $q, int $limit = 60): array {
    analysis_init();
    $w = []; $a = [];
    foreach (preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) as $word) {
        [$w[], $a[]] = word_hit($word);
    }
    if (!$w) return ['count' => 0, 'rows' => []];
    $where = implode(' AND ', $w);
    $c = db()->prepare("SELECT COUNT(*) FROM moments WHERE $where");
    foreach ($a as $i => $v) $c->bindValue($i + 1, $v);
    $count = (int)$c->execute()->fetchArray(SQLITE3_NUM)[0];
    $st = db()->prepare("SELECT fp,path,kind,shot,start_s,end_s,what,on_screen,themes,tags,shot_size,people,
        light,part_of_day,mood,language FROM moments WHERE $where ORDER BY kind, path, start_s LIMIT ?");
    foreach ($a as $i => $v) $st->bindValue($i + 1, $v);
    $st->bindValue(count($a) + 1, $limit, SQLITE3_INTEGER);
    $res = $st->execute(); $rows = [];
    while ($r = $res->fetchArray(SQLITE3_ASSOC)) $rows[] = $r;
    return ['count' => $count, 'rows' => $rows];
}

// A video is one container: it is found when every word appears somewhere in it,
// in any of its shots or in what is said, not only all in one shot. Each video
// comes back once, with the shot that matches best (most words; the earliest of
// those) and when every matching moment is.
// $cond: what a shot must be (search.php's content filters: shot size, people, light, mood).
// With it, a video counts when one of its shots is all of that; words may still be anywhere in it.
function analysis_videos(string $q, int $limit = 120, string $cond = '', array $cargs = []): array {
    analysis_init();
    $hits = []; $likes = [];
    foreach (preg_split('/\s+/', mb_strtolower($q), -1, PREG_SPLIT_NO_EMPTY) as $word)
        [$hits[], $likes[]] = word_hit($word);
    if (!$likes && $cond === '') return ['count' => 0, 'moments' => 0, 'rows' => []];
    $shot = $cond === '' ? '' : "kind = 'shot' AND $cond";
    $any = $hits ? implode(' + ', array_map(fn($h) => "($h)", $hits)) : '0';
    $bind = function (SQLite3Stmt $s, array $vals) { foreach ($vals as $i => $v) $s->bindValue($i + 1, $v); };
    // The videos (every word somewhere in the video, and a shot the filters ask for), then their moments that
    // match, in one question: the videos are a list inside it, never thousands of names handed back in
    // (a search that found more videos than SQLite takes names for, 999 on an older one, failed), and never cut short.
    $fast = fast_whole('moments');
    $which = $likes
        ? ($shot ? "SELECT fp FROM moments WHERE $shot INTERSECT " : '') . implode(' INTERSECT ', array_map(fn($h) => $fast
            // from the index to the moments, never the other way round (CROSS JOIN: SQLite keeps the order written)
            ? "SELECT m.fp FROM moments_fast CROSS JOIN moments m ON m.rowid = moments_fast.rowid WHERE moments_fast MATCH ? AND m.kind != 'failed'"
            : "SELECT fp FROM moments WHERE kind != 'failed' AND $h", $hits))
        : "SELECT DISTINCT fp FROM moments WHERE $shot";
    $st = db()->prepare("SELECT fp,path,kind,shot,start_s,end_s,what,on_screen,themes,tags,shot_size,people,
        light,part_of_day,mood,language, ($any) AS hits FROM moments
        WHERE kind != 'failed' AND +fp IN ($which) AND " . ($shot ?: ($fast ? $hits[0] : '(' . implode(' OR ', $hits) . ')')) . " ORDER BY +fp, hits DESC, kind, start_s");      // the +: from the moments the words are in, not from every moment by its file
    // in the order the question marks come: the hits, the videos (a shot's filters, then the words), the moments
    $bind($st, array_merge($likes, $likes ? ($shot ? array_merge($cargs, $likes) : $likes) : $cargs, $shot ? $cargs : ($fast ? ['(' . implode(') OR (', $likes) . ')'] : $likes))); $r = $st->execute();
    $videos = []; $n = 0;
    while ($m = $r->fetchArray(SQLITE3_ASSOC)) {
        $n++;
        if (!isset($videos[$m['fp']])) { $m['found'] = []; $videos[$m['fp']] = $m; }
        $videos[$m['fp']]['found'][] = (float)$m['start_s'];
    }
    $rows = array_values($videos);
    usort($rows, fn($a, $b) => [$b['hits'], count($b['found']), $a['path']] <=> [$a['hits'], count($a['found']), $b['path']]);
    foreach ($rows as &$v) { sort($v['found']); } unset($v);
    return ['count' => count($rows), 'moments' => $n, 'rows' => array_slice($rows, 0, $limit)];
}

// Every shot of one video, and what is said in it, in order: the video as a whole.
function analysis_shots(string $fp): array {
    analysis_init();
    $st = db()->prepare("SELECT fp,path,kind,shot,start_s,end_s,what,on_screen,themes,tags,shot_size,people,light,part_of_day,mood,language,comp
        FROM moments WHERE fp = ? AND kind != 'failed' ORDER BY start_s, kind");
    $st->bindValue(1, $fp); $r = $st->execute(); $rows = [];
    while ($x = $r->fetchArray(SQLITE3_ASSOC)) $rows[] = $x;
    return $rows;
}

