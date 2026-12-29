<?php
// Search looks words up in an index and gives exactly what reading everything gives (app/db/fast.php, 0.18.27).
// A note in the code said "an index when searches pass 300 ms"; they passed two seconds and nothing said so.
// So here: the same answers with the index and without, through every way a row comes, moves and goes; and with the
// index, fewer than half the time. Run: php tests/test_fast.php
ob_start(); $_SERVER['REMOTE_ADDR'] = '127.0.0.1'; $done = false;
register_shutdown_function(function () { global $done; if (!$done) { echo "FAIL the test ended early\n"; exit(1); } });
$root = (getenv('RUSHES_TEST_TMP') ?: sys_get_temp_dir()) . '/rushes-fast-' . bin2hex(random_bytes(5));
foreach (['', '/app', '/app/db', '/archive'] as $d) mkdir($root . $d);
foreach (glob(__DIR__ . '/../app/db/*.php') as $f) copy($f, "$root/app/db/" . basename($f));
copy(__DIR__ . '/../app/rules.json', "$root/app/rules.json");
file_put_contents("$root/app/settings.json", json_encode(['archive' => ['web' => "$root/app", 'local' => "$root/archive", 'as_seen_from_helper' => "$root/archive"],
    'helper' => ['mode' => 'built_in'], 'organise' => ['departments' => [], 'shelves' => 'Library']]));
require "$root/app/db/sync.php"; require "$root/app/db/labels.php"; require "$root/app/db/analysis.php";
db_init(); analysis_init(); $db = db(); $A = "$root/archive/Library";
function check($ok, $what) { if (!$ok) { echo "FAIL $what\n"; exit(1); } echo "PASS $what\n"; }
$ask = function (string $q) use ($root) {
    parse_str($q, $_GET); ob_start(); include "$root/app/db/search.php"; $raw = ob_get_clean(); $d = json_decode($raw, true); $_GET = [];
    if (!is_array($d) || isset($d['error']) || isset($d['moments']['error'])) { echo "FAIL $q: ", substr($raw, 0, 300), "\n"; exit(1); }
    unset($d['ms']); return $d;
};
$add = function (string $p, string $hay = '') use ($db) {
    $c = pathinfo($p); $k = ['mov' => 'video', 'jpg' => 'image'][$c['extension']] ?? 'other';
    $s = $db->prepare('INSERT INTO files (path,name,ext,kind,bytes) VALUES (?,?,?,?,9)'); foreach ([$p, $c['basename'], $c['extension'], $k] as $i => $v) $s->bindValue($i + 1, $v); $s->execute();
    if ($hay !== '') { $s = $db->prepare("INSERT INTO moments (fp,path,kind,shot,start_s,end_s,what,tags,themes,mood,hay) VALUES (?,?,'shot',0,0,4,?,'','','calm',?)");
        foreach ([substr(md5($p), 0, 24), $p, $hay, mb_strtolower($hay)] as $i => $v) $s->bindValue($i + 1, $v); $s->execute(); }
};
$db->exec('BEGIN'); mt_srand(3); $W = ['boat', 'lamp', 'horse', 'piano', 'garden', 'ladder', 'coffee', 'tower', 'bicycle', 'rain'];
for ($i = 0; $i < 24000; $i++) { $a = $W[mt_rand(0, 9)]; $b = $W[mt_rand(0, 9)];
    $add("$A/" . ($i % 40) . "/{$a}_$b $i." . ['mov', 'jpg', 'xml'][$i % 3], $i % 3 ? '' : str_repeat("a $a beside a $b by the wall, take $i. ", 4)); }
$add("$A/Pool/Swim meet_final.mov", 'Children swim in a pool, a café behind'); $add("$A/Pool/swimmer.jpg"); $add("$A/Pool/50% off.jpg"); $add("$A/Pool/a_b.jpg");
$add("$A/Pool/Niño añejo.mov", 'un niño corre; swim_team on a shirt'); $add("$A/Pool/loop.mov", 'two swims, one police officer'); $add("$A/Police/ride.mov", 'a car at night');
$db->exec('COMMIT');
$db->exec("INSERT INTO media (file_id, camera, reel) SELECT id, 'FX6', 'SWIMREEL' FROM files WHERE name = 'ride.mov'"); labels_refresh();
$Q = ['q=swim', 'q=swims&kind=video', 'q=SWIM+police', 'q=ni%C3%B1o', 'q=caf%C3%A9', 'q=50%25', 'q=a_b', 'q=fx', 'q=FX6', 'q=swimreel', 'q=zzz', 'q=%22', 'q=%27', 'q=-', 'q=swim_team', 'q=meet_final',
      'q=boat+piano&limit=50', 'q=officer&mood=calm', 'q=swim&mood=lively', 'q=library+swim', 'q=take+23997', 'q=o', 'q=c%2B%2B', 'q=swim&sort=name', 'mood=calm&limit=5'];
$both = function (string $when) use ($Q, $ask) {               // each asked with the index, and again reading everything
    foreach ($Q as $q) foreach (['', '&only=files&offset=1', '&only=videos'] as $more) {
        $with = $ask("$q&byname=1$more"); $m = meta_get('fast_moments'); $f = meta_get('fast_files');
        meta_set('fast_moments', 'x'); meta_set('fast_files', 'x'); $without = $ask("$q&byname=1$more"); meta_set('fast_moments', $m); meta_set('fast_files', $f);
        if ($with != $without) { echo "FAIL $when: $q$more is not the same: ", json_encode([$with['total'], $without['total'], $with['moments']['count'], $without['moments']['count']]), "\n"; exit(1); }
    }
    echo "PASS $when: ", count($Q), " searches give the same with the index and without\n";
};
$r = fast_build(0);
if (in_array('no', $r, true)) { $done = true; echo "PASS this PHP's SQLite cannot make the index: Search reads everything, as it did\n"; exit(0); }
check(is_int($r['files']) && !fast_whole('files') && $ask('q=swim&byname=1')['moments']['count'] === 2, 'while the index is being made, nothing is missing from a search');
$add("$A/Pool/swim early.mov", 'they swim while it fills'); $db->exec("DELETE FROM files WHERE name = 'a_b.jpg'");
$db->exec('BEGIN'); $db->exec('COMMIT');
do $r = fast_build(20); while ($r['files'] !== 'whole' || $r['moments'] !== 'whole');
$both('filled, with rows added and taken away meanwhile');
// every way a row comes, moves and goes
$add("$A/Pool/swim late.mov", 'one more swim'); $db->exec("UPDATE files SET path = '" . SQLite3::escapeString("$A/Lake/renamed.jpg") . "' WHERE name = 'swimmer.jpg'");
$db->exec("INSERT OR REPLACE INTO files (path,name,ext,kind,bytes) VALUES ('" . SQLite3::escapeString("$A/Pool/50% off.jpg") . "', '50% off.jpg', 'jpg', 'image', 11)");
$db->exec("DELETE FROM files WHERE name = 'swim early.mov'"); $db->exec("DELETE FROM moments WHERE path LIKE '%swim early%'"); $db->exec("UPDATE moments SET hay = 'a horse' WHERE path LIKE '%/loop.mov'");
labels_refresh(); $both('added, renamed, replaced, removed, described again');
check($ask('q=swimmer&byname=1')['total'] === 0 && $ask('q=renamed&byname=1')['total'] === 1, 'a file that was moved is found where it is, and no longer where it was');
// the file list read again: the table is swapped for a new one (the newest file gone, so its number is given to another)
$rows = []; $q = $db->query('SELECT path FROM files'); while ($x = $q->fetchArray(SQLITE3_NUM)) if (!str_contains($x[0], 'swim late') && !str_contains($x[0], ' 100.')) $rows[] = "9\t$x[0]";
$rows[] = "9\t$A/New/unicorn swim.jpg"; file_put_contents("$root/app/manifest.tsv", implode("\n", $rows) . "\n"); file_put_contents("$root/app/manifest-started.txt", (string)(time() + 5));
$r = sync_search(true); check($r['state'] === 'updated' && fast_whole('files'), 'the file list read again keeps the index: only what left and what is new is told to it');
labels_refresh(); $both('after the file list was read again');
check($ask('q=unicorn&byname=1')['total'] === 1 && $ask('q=swim+late&byname=1&only=files')['total'] === 0, 'a new file is found at once, a file that is gone is not');
$add("$A/Pool/after the swap.jpg"); check($ask('q=after+swap&byname=1')['total'] === 1, 'and files that land after it are found too');
// an older Rushes swaps the table and knows nothing of the index: seen, and made again
foreach (['add', 'off', 'new'] as $w) $db->exec("DROP TRIGGER files_fast_$w"); $add("$A/Pool/missed ostrich.jpg");
do $r = fast_build(20); while ($r['files'] !== 'whole'); check($ask('q=ostrich&byname=1')['total'] === 1, 'an index an older version left behind is noticed and made again');
$db->exec("INSERT INTO files_fast(files_fast) VALUES ('integrity-check')"); $db->exec("INSERT INTO moments_fast(moments_fast) VALUES ('integrity-check')");
check($db->lastErrorCode() === 0 && $db->querySingle('PRAGMA quick_check') === 'ok', 'both indexes are sound');
// one name in a broken encoding never empties the answer
$add("$A/Pool/swim \xE9t\xE9.jpg"); check($ask('q=swim&byname=1')['total'] > 0, 'a file name in a broken encoding does not empty the whole answer');
// and it is quicker: a search that reads everything again would fail here
$time = function () use ($ask) { $b = 9e9; for ($i = 0; $i < 3; $i++) { $t = microtime(true); $ask('q=unicorn+swim&byname=1'); $b = min($b, microtime(true) - $t); } return $b * 1000; };
$with = $time(); $f = meta_get('fast_files'); meta_set('fast_moments', 'x'); meta_set('fast_files', 'x'); $without = $time();
check($with < $without / 2, sprintf('Search looks words up, it does not read everything: %.0f ms, %.0f ms without the index', $with, $without));
meta_set('fast_moments', (string)FAST_WHOLE); meta_set('fast_files', $f);
// what a tile says (who is in it, its still, its versions) is worked out for the files shown, not for all found, and
// who is in a file is looked up by the file (0.18.28: 2 ms for every file found, 7 seconds for a common word; the
// pretend archive had nobody in it, so this test did not see it)
$slow = function () use ($ask) { $b = 9e9; for ($i = 0; $i < 3; $i++) { $t = microtime(true); $ask('q=piano&byname=1&only=files'); $b = min($b, microtime(true) - $t); } return $b * 1000; };
$none = $slow();
$db->exec("INSERT OR IGNORE INTO person_files (name, path) SELECT 'Ana', path FROM files WHERE id % 2 = 0"); $db->exec("INSERT OR IGNORE INTO person_files (name, path) VALUES ('Ben', '" . SQLite3::escapeString("$A/Pool/swim \xE9t\xE9.jpg") . "')");
$many = $slow(); check($many < $none * 3 + 30, sprintf('a search is as quick in an archive full of named people: %.0f ms, %.0f ms with nobody named', $many, $none));
$people = array_filter(array_column($ask('q=piano&byname=1&only=files')['rows'], 'who')); check(count($people) > 0, 'and it still says who is in each file shown');
// every file once, whatever the order: the parts loaded while scrolling never repeat or miss one, though thousands are the same size
foreach (['big', 'name', 'long', 'new', ''] as $by) { $got = []; $n = $ask("q=piano&byname=1&only=files&sort=$by&limit=1")['total'];
    for ($o = 0; $o < $n; $o += 1000) $got = array_merge($got, array_column($ask("q=piano&byname=1&only=files&sort=$by&limit=1000&offset=$o")['rows'], 'path'));
    if (count($got) !== $n || count(array_unique($got)) !== $n) check(false, "sorted by '$by', part after part gives every file once"); }
check(true, 'in every order, part after part gives every file once');
$done = true; ob_end_flush();
exec('rm -rf ' . escapeshellarg($root));
