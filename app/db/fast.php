<?php
// fast.php — two indexes that let Search look a word up instead of reading everything (0.18.27).
//
// Before, each search read every description (250,000) and every file's path (930,000) from the first to the last.
// An index is the one at the back of a book: the word, and where it is. SQLite makes and keeps both (FTS5):
//   moments_fast   the words of each description           (whole words, as word_pattern() finds them)
//   files_fast     each path, by its runs of three letters ("swim" is in it where "swi" and "wim" both are)
// They hold no text of their own, only where it is, and triggers keep them right with every row added, changed or
// taken away. They are filled a part at a time by the runner's minute (import.php), and until one is whole Search
// reads everything, as before: nothing is ever missing from a search because an index is being made.
// How far each is filled is in meta: fast_moments, fast_files (the last row in it; FAST_WHOLE when it is whole).
const FAST_WHOLE = PHP_INT_MAX;
const FAST_STEP  = 20000;                 // rows filled at a time: a moment each, so nothing waits long to write
const FAST = [
    'moments' => ['id' => 'rowid', 'text' => 'hay',  'how' => "tokenize=\"unicode61 remove_diacritics 0 tokenchars '_'\""],
    'files'   => ['id' => 'id',    'text' => 'path', 'how' => "detail='none', tokenize='trigram'"],
];

function fast_whole(string $t): bool { return meta_get("fast_$t") === (string)FAST_WHOLE; }

function fast_triggers(string $t): void {
    ['id' => $id, 'text' => $x] = FAST[$t];
    $in  = fn(string $r) => "$r.$id <= (SELECT CAST(v AS INTEGER) FROM meta WHERE k = 'fast_$t')";
    $off = "INSERT INTO {$t}_fast ({$t}_fast, rowid, $x) VALUES ('delete', old.$id, old.$x);";
    $on  = "INSERT INTO {$t}_fast (rowid, $x) VALUES (new.$id, new.$x);";
    db()->exec("CREATE TRIGGER IF NOT EXISTS {$t}_fast_add AFTER INSERT ON $t WHEN {$in('new')} BEGIN $on END");
    db()->exec("CREATE TRIGGER IF NOT EXISTS {$t}_fast_off AFTER DELETE ON $t WHEN {$in('old')} BEGIN $off END");
    db()->exec("CREATE TRIGGER IF NOT EXISTS {$t}_fast_new AFTER UPDATE OF $x ON $t WHEN {$in('old')} BEGIN $off $on END");
}

// Fills what is not in them yet, for at most $budget seconds. -> each index: rows left, 'whole', or 'no' where
// this PHP's SQLite cannot make it (Search then reads everything, as it always did).
function fast_build(float $budget = 20): array {
    require_once __DIR__ . '/analysis.php'; analysis_init();
    $db = db(); $until = microtime(true) + $budget; $said = [];
    foreach (FAST as $t => $f) {
        // An older Rushes swaps the files table without them: triggers gone means rows were missed. Made again.
        $n = (int)$db->querySingle("SELECT COUNT(*) FROM sqlite_master WHERE type = 'trigger' AND name IN ('{$t}_fast_add','{$t}_fast_off','{$t}_fast_new')");
        if ($n < 3) {
            $can = false;
            try { $can = @$db->exec("CREATE VIRTUAL TABLE temp.fast_try USING fts5(x, content='', {$f['how']})"); } catch (Throwable $e) {}
            if (!$can) { $said[$t] = 'no'; continue; }
            $db->exec('DROP TABLE temp.fast_try');
            $db->exec('BEGIN IMMEDIATE');
            foreach (['add', 'off', 'new'] as $w) $db->exec("DROP TRIGGER IF EXISTS {$t}_fast_$w");
            $db->exec("DROP TABLE IF EXISTS {$t}_fast");
            $db->exec("CREATE VIRTUAL TABLE {$t}_fast USING fts5({$f['text']}, content='', {$f['how']})");
            meta_set("fast_$t", '0'); fast_triggers($t);
            $db->exec('COMMIT');
        }
        while (!fast_whole($t) && microtime(true) < $until) {
            $db->exec('BEGIN IMMEDIATE');
            $at = (int)meta_get("fast_$t", '0'); $id = $f['id'];
            $to = $db->querySingle("SELECT MAX(i) FROM (SELECT $id AS i FROM $t WHERE $id > $at ORDER BY $id LIMIT " . FAST_STEP . ')');
            if ($to !== null) $db->exec("INSERT INTO {$t}_fast (rowid, {$f['text']}) SELECT $id, {$f['text']} FROM $t WHERE $id > $at AND $id <= $to");
            meta_set("fast_$t", (string)($to ?? FAST_WHOLE));
            $db->exec('COMMIT');
        }
        $said[$t] = fast_whole($t) ? 'whole' : (int)$db->querySingle("SELECT COUNT(*) FROM $t WHERE {$f['id']} > " . (int)meta_get("fast_$t", '0'));
    }
    return $said;
}

// The file list was read again (sync.php): the table is swapped for a new one, whose rows keep their ids. Only what
// left and what is new is told to the index. Called before files_old is dropped, inside the same transaction.
function fast_files_swapped(): void {
    if (meta_get('fast_files') === '') return;
    $in = "(SELECT CAST(v AS INTEGER) FROM meta WHERE k = 'fast_files')";
    db()->exec("INSERT INTO files_fast (files_fast, rowid, path) SELECT 'delete', o.id, o.path FROM files_old o LEFT JOIN files n ON n.path = o.path WHERE n.id IS NULL AND o.id <= $in");
    db()->exec("INSERT INTO files_fast (rowid, path) SELECT n.id, n.path FROM files n LEFT JOIN files_old o ON o.path = n.path WHERE o.id IS NULL AND n.id <= $in");
}

// The typed words in a file's path, or in the camera or reel the file itself names: every one of them. -> [conditions
// on files, one a word; their values]. Search starts from the word fewest files have: the index gives the files whose
// path has all its runs of three letters, LIKE has the last word on those, and the other words are asked of them
// alone. A word of one or two letters has no such run, and one a fifth of the archive has ("parks", in a department's
// name) is no shorter a way than reading every path: then every path is read, as before.
function name_hits(array $words): array {
    $where = []; $args = []; $best = -1; $few = 0; $match = '';
    if (fast_whole('files')) {
        $few = max(20000, (int)((int)meta_get('files_imported', '0') / 5));
        foreach ($words as $i => $w) {
            $runs = [];
            for ($k = 0; $k <= mb_strlen($w) - 3; $k++) $runs['"' . str_replace('"', '""', mb_substr($w, $k, 3)) . '"'] = 1;
            if (!$runs) continue;
            $st = db()->prepare("SELECT COUNT(*) FROM (SELECT 1 FROM files_fast WHERE files_fast MATCH ? LIMIT $few)");
            $st->bindValue(1, $m = implode(' AND ', array_keys($runs)));
            if (($n = (int)$st->execute()->fetchArray(SQLITE3_NUM)[0]) < $few) { $few = $n; $best = $i; $match = $m; }
        }
    }
    foreach ($words as $i => $w) {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $w) . '%';
        $reel = "SELECT file_id FROM media WHERE camera LIKE ? ESCAPE '\\' OR reel LIKE ? ESCAPE '\\'";
        if ($i === $best) {
            $where[] = "files.id IN (SELECT f.id FROM files_fast CROSS JOIN files f ON f.id = files_fast.rowid WHERE files_fast MATCH ? AND f.path LIKE ? ESCAPE '\\' UNION $reel)";
            $args[] = $match;
        } else $where[] = "(files.path LIKE ? ESCAPE '\\' OR " . ($best < 0 ? '' : '+') . "files.id IN ($reel))";
        array_push($args, $like, $like, $like);
    }
    return [$where, $args];
}
