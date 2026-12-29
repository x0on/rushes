<?php
// Self-contained fixtures; never reads or writes installation settings or media.
ob_start();
// The doors that give a helper work let in only the machine Rushes runs on until a helper is paired (helper_gate):
// the tests are that machine. Without this the first such door ended the script, and it ended as a pass with
// nothing checked. A page that ends the script must never end the test as a pass (as in test_pages.php).
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$done = false;
register_shutdown_function(function () { global $done; if (!$done) { echo "FAIL the test ended early: something stopped it\n"; exit(1); } });
$root = (getenv('RUSHES_TEST_TMP') ?: sys_get_temp_dir()) . '/rushes-test-' . bin2hex(random_bytes(5));
mkdir($root); mkdir("$root/app"); mkdir("$root/app/db"); mkdir("$root/archive");
foreach (glob(__DIR__ . '/../app/db/*.php') as $f) copy($f, "$root/app/db/" . basename($f));
copy(__DIR__ . '/../app/rules.json', "$root/app/rules.json");
file_put_contents("$root/app/settings.json", json_encode(['archive'=>[
    'web'=>"$root/app", 'local'=>"$root/archive", 'as_seen_from_helper'=>"$root/archive"],
    'helper'=>['mode'=>'built_in'], 'organise'=>['departments'=>[], 'shelves'=>'Library']]));
require "$root/app/db/transfers.php";
require "$root/app/db/sync.php";
db_init();
function check($ok, $what) { if (!$ok) throw new RuntimeException($what); echo "PASS $what\n"; }
function landed($path, $size) {
    global $root;
    $_POST = ['files'=>"$path\t$size"];
    ob_start(); include web_dir() . "/db/landed.php"; $r = json_decode(ob_get_clean(), true);
    return $r;
}
file_put_contents("$root/archive/a.mov", 'abc');
$r = landed("$root/archive/a.mov", 3);
check($r['accepted'] === ["$root/archive/a.mov"], 'incremental upload is acknowledged');
$id = db()->querySingle('SELECT id FROM files');
landed("$root/archive/a.mov", 3);
check((int)db()->querySingle('SELECT COUNT(*) FROM files') === 1 && (int)meta_get('files_imported') === 1, 'retry does not duplicate rows or counts');
check((int)db()->querySingle('SELECT id FROM files') === (int)$id, 'incremental updates preserve file identity');
$r = landed("$root/archive/a.mov", 4);
check($r['refused'] === 1 && !$r['accepted'], 'size mismatch stays unacknowledged');
// A storage snapshot predates an incremental arrival.
file_put_contents("$root/app/manifest.tsv", "3\t$root/archive/a.mov\n");
touch("$root/app/manifest.tsv", time()-10);
file_put_contents("$root/app/manifest-started.txt", (string)(time()-20));
file_put_contents("$root/archive/new.mov", 'new!'); landed("$root/archive/new.mov", 4);
$r = sync_search();
check($r['state'] === 'updated', 'automatic reconciliation succeeds');
check((int)db()->querySingle('SELECT COUNT(*) FROM files') === 2, 'snapshot reconciliation preserves incremental arrivals');
check((int)db()->querySingle("SELECT id FROM files WHERE name='a.mov'") === (int)$id, 'reconciliation preserves file identity');
check(sync_search()['state'] === 'current', 'unchanged inventory is a no-op');
file_put_contents("$root/app/manifest.tsv", ''); clearstatcache();
$r = sync_search(true);
check($r['state'] === 'retrying' && (int)db()->querySingle('SELECT COUNT(*) FROM files') === 2, 'empty inventory keeps the working search catalog');
file_put_contents("$root/app/ingest-queue.tsv", "copy\t/source/legacy\n");
file_put_contents("$root/app/ingest-sections.tsv", "section\t/source/legacy\t2\t100\n");
$adopted = transfer_current();
check($adopted['items'][0]['source'] === '/source/legacy', 'existing queue is adopted without requiring a running helper');
check(transfer_summary($adopted)['done_bytes'] === 0, 'legacy history does not fabricate completed bytes');
transfer_select(['/source/A','/source/B'], ['/source/A'=>[1,30], '/source/B'=>[1,70]]);
$j = transfer_latest(); $job = $j['id'];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['job'=>$job,'source'=>'/source/A','phase'=>'done','total_bytes'=>'30','total_files'=>'1',
    'done_bytes'=>'30','done_files'=>'1','copied_bytes'=>'30','already_bytes'=>'0','failed'=>'0','measured'=>'1'];
ob_start(); include "$root/app/db/transfer.php"; ob_end_clean();
$s = transfer_summary(transfer_latest());
check($s['pct'] === 30 && $s['folders_done'] === 1, 'overall progress is weighted by bytes across the selection');
transfer_select(['/source/B'], []);
check(transfer_latest()['id'] === $job && transfer_summary(transfer_latest())['pct'] === 30, 'editing the remaining queue retains finished work');
db()->exec("UPDATE transfer_items SET phase='copying',updated=" . (time()-100) . " WHERE source='/source/B'");
$s = transfer_summary(transfer_latest());
check($s['phase'] === 'interrupted' && $s['pct'] === 30, 'stale helper retains progress and becomes interrupted');
db()->exec("UPDATE transfer_items SET phase='done',done_bytes=70,copied_bytes=70,measured=1 WHERE source='/source/B'");
check(transfer_summary(transfer_latest())['pct'] === 100, 'only fully completed selection reaches 100 percent');
transfer_select(['/source/C'], ['/source/C'=>[0,0]]);
check(transfer_latest()['id'] !== $job && transfer_summary(transfer_latest())['pct'] === null, 'new unknown-size job does not inherit a completed percentage');
db()->exec("INSERT INTO transfer_items (job_id,source,total_bytes,done_bytes,phase) VALUES ('old','/source/D',100,100,'done')");
db()->exec("INSERT INTO transfer_jobs VALUES ('old'," . (time()+10) . ")");
file_put_contents("$root/app/ingest-history.tsv", "2026-09-20 10:00\tcopied\t/source/D\t3\t40\t9\t\n2026-09-21 10:00\tcopied\t/source/D\t1\t20\t9\t\n");
$s = transfer_summary(transfer_latest());
check($s['copied_bytes'] === 60 && $s['already_bytes'] === 40, 'folders finished before this transfer show what was copied and what was already there');
require_once "$root/app/db/analysis.php";
$fp = str_repeat('ab', 12);
@mkdir("$root/archive/_rushes/analysis/ab", 0777, true);
file_put_contents("$root/archive/_rushes/analysis/ab/$fp.json", json_encode(['fingerprint' => $fp,
    'file' => "$root/archive/park/loop.mp4", 'seen_at' => ["$root/archive/park/loop.mp4"], 'model' => 'qwen',
    'part_of_day' => 'afternoon', 'whisper' => 'w',
    'shots' => [['shot' => 0, 'start' => 0, 'end' => 7.6, 'description' => 'An aerial view of a water park',
                 'text_on_screen' => ['RIVERTON', 'CENTRAL PARK'], 'themes' => ['Parks & Recreation'], 'tags' => ['aerial'],
                 'shot_size' => 'wide', 'people' => 'few', 'light' => 'daylight', 'mood' => 'calm',
                 'composition' => ['tags' => ['rule_of_thirds', 'level_horizon'], 'judged' => ['silhouette'],
                                   'marks' => ['what' => 'a slide', 'facing' => 'none'], 'lit' => []]],
                ['shot' => 1, 'parse_error' => true, 'description' => '']],
    'speech' => ['language' => 'es', 'segments' => [['start' => 3.2, 'end' => 5, 'text' => 'Bienvenidos al parque central']]]]));
touch("$root/archive/_rushes/analysis/ab/$fp.json", time() - 100);
@mkdir("$root/archive/_rushes/analysis/cd", 0777, true);
file_put_contents("$root/archive/_rushes/analysis/cd/" . str_repeat('cd', 12) . ".json",
    json_encode(['fingerprint' => str_repeat('cd', 12), 'file' => "$root/archive/x.mov", 'shots' => []]));
touch(web_dir() . '/describe-status.tsv');                  // the helper says it is describing
check(analysis_import()['described_files'] === 2, 'descriptions in _rushes/analysis are imported into search');
$m = analysis_search('central park');
check($m['count'] === 2 && $m['rows'][0]['kind'] === 'shot' && $m['rows'][0]['what'] === 'An aerial view of a water park'
      && $m['rows'][1]['kind'] === 'speech', 'words on screen find the shot, and the Spanish line saying them ("parque central") too');
check(analysis_search('rule of thirds')['count'] === 1 && analysis_search('silhouette')['count'] === 0
      && json_decode(db()->querySingle("SELECT comp FROM moments WHERE kind = 'shot'"), true)['subject'] === 'a slide',
      'a shot\'s composition is searchable in words ("rule of thirds"); what the model judged is not (it was unreliable)');
check(analysis_search('parque bienvenidos')['rows'][0]['kind'] === 'speech', 'spoken words find the moment they were said');
check(analysis_search('parks recreation')['count'] === 1 && analysis_search('nothing here')['count'] === 0, 'themes are searchable; nothing invented');
// A video is one container: words in different moments of it still find it, once, with its best moment
$v = analysis_videos('aerial bienvenidos');
check($v['count'] === 1 && $v['moments'] === 2 && $v['rows'][0]['found'] === [0.0, 3.2] && analysis_videos('aerial nothing')['count'] === 0,
      'a video is found when its words are in different moments of it, once, with every matching moment');
check(analysis_videos('drone')['count'] === 1 && analysis_videos('parks')['count'] === 1 && analysis_videos('aer')['count'] === 0,
      'whole words only, plurals by themselves, and related words: "drone" finds an aerial shot, "aer" finds nothing');
check(count(analysis_shots($fp)) === 2 && analysis_shots($fp)[0]['kind'] === 'shot', 'every shot and line of a video, in order, without the failed one');
// The Filters panel's content filters: a video counts when one of its shots is all of them
db()->exec("INSERT OR IGNORE INTO files (path, name, ext, kind, bytes) VALUES ('" . SQLite3::escapeString("$root/archive/park/loop.mp4") . "', 'loop.mp4', 'mp4', 'video', 10)");
$found = function (array $get) use ($root) {
    $_GET = $get; ob_start(); include "$root/app/db/search.php"; $d = json_decode(ob_get_clean(), true); $_GET = [];
    return $d['moments']['count'] ?? -1;
};
check($found(['shot' => 'wide']) === 1 && $found(['shot' => 'close']) === 0 && $found(['q' => 'aerial', 'shot' => 'wide', 'people' => 'few']) === 1
      && $found(['shot' => 'wide', 'light' => 'night']) === 0 && $found(['mood' => 'calm']) === 1,
      'filters by what is in the footage: shot size, people, light and mood, with or without words');
check(analysis_import()['described_files'] === 1, 'importing again reads only the newest, not everything');
// This Mac's copy of the descriptions is read first; the archive's for what it does not have
$loc = analysis_local_dir() . '/ab'; @mkdir("$loc/$fp", 0777, true);
file_put_contents("$loc/$fp.json", json_encode(['fingerprint' => $fp, 'file' => "$root/archive/park/loop.mp4", 'seen_at' => ["$root/archive/park/loop.mp4"],
    'model' => 'qwen', 'shots' => [['shot' => 0, 'start' => 0, 'end' => 7.6, 'description' => 'A kite over the meadow']]]));
file_put_contents("$loc/$fp/0000.jpg", 'still here');
meta_set('analysis_at', '0'); touch(web_dir() . '/describe-status.tsv');
analysis_import();
check(analysis_search('kite meadow')['count'] === 1 && analysis_search('water park')['count'] === 0
      && analysis_search('silhouette')['count'] === 0 && file_get_contents(analysis_still($fp, 0)) === 'still here'
      && count(analysis_files()) === 2,
      "this Mac's copy of a description is read before the archive's, and its stills too; the archive's others still come in");
array_map('unlink', ["$loc/$fp/0000.jpg", "$loc/$fp.json"]); @rmdir("$loc/$fp"); @rmdir($loc); @rmdir(analysis_local_dir());
meta_set('analysis_at', '0'); touch(web_dir() . '/describe-status.tsv'); analysis_import();
// An image sequence described as one clip: its frames, described one by one before, leave Search; other files stay
@mkdir("$root/archive/_rushes/analysis/ee", 0777, true);
$rec = fn($fp, $file, $what, $extra = []) => file_put_contents("$root/archive/_rushes/analysis/ee/$fp.json", json_encode($extra + ['fingerprint' => $fp,
    'file' => $file, 'seen_at' => [$file], 'model' => 'qwen', 'shots' => [['shot' => 0, 'start' => 0, 'end' => 0, 'description' => $what]]]));
$R = "$root/archive/Render";
$rec(str_repeat('e1', 12), "$R/Titles_0001.png", 'a title frame');
$rec(str_repeat('e2', 12), "$R/Titles_0002.png", 'a title frame');
$rec(str_repeat('e3', 12), "$R/Titles_poster.png", 'a title poster');
$rec(str_repeat('e4', 12), "$R/Titles_0001.png", 'an animated title', ['kind' => 'sequence', 'frames' => 2,
    'frame_pattern' => ['dir' => $R, 'prefix' => 'Titles_', 'ext' => '.png', 'digits' => 4, 'first' => 1, 'last' => 2]]);
meta_set('analysis_at', '0'); touch(web_dir() . '/describe-status.tsv'); analysis_import();
$t = analysis_search('title');
check($t['count'] === 2 && !in_array('a title frame', array_column($t['rows'], 'what'), true)
      && in_array('an animated title', array_column($t['rows'], 'what'), true) && in_array('a title poster', array_column($t['rows'], 'what'), true),
      'an image sequence is found once: its frames described one by one leave Search, a file beside them stays');
foreach (['e1', 'e2', 'e3', 'e4'] as $x) @unlink("$root/archive/_rushes/analysis/ee/" . str_repeat($x, 12) . '.json');
require_once "$root/app/db/prepare.php";
file_put_contents(web_dir() . '/describe-status.tsv', "ts\t" . time() . "\nphase\tblocked\nsource\t/Volumes/Drive/A\nnote\tVIDEO is not connected\n");
check((describing_blocked()['note'] ?? '') === 'VIDEO is not connected' && !describing_now(), 'describing that cannot go on says why, and is not said to be running');
@unlink(web_dir() . '/describe-status.tsv');
touch(web_dir() . '/describe-status.tsv', time() - 3600);    // describing ended an hour ago
check((analysis_import()['state'] ?? '') === 'quiet', 'idle: the descriptions folder on VIDEO is not looked through');
require_once "$root/app/db/prepare.php";
file_put_contents("$root/archive/b4k.mov", 'four'); landed("$root/archive/b4k.mov", 4);
file_put_contents("$root/app/proxy-made.tsv",
    "$root/archive/b4k.mov\t1700000000\t  Duration: 00:02:05.50, start: 0.000000, bitrate: 400000 kb/s     Stream #0:0: Video: h264 (High), yuv420p(tv), 3840x2160 [SAR 1:1 DAR 16:9], 100000 kb/s, 29.97 fps, 29.97 tbr \n" .
    "$root/archive/b4k.mov\t17000");                                   // a line still being written
check(media_import()['added'] === 1, 'proxies made are read into the media ledger');
$ledger = fn() => db()->querySingle("SELECT width||'x'||height||' '||fps||' '||codec||' '||duration FROM files JOIN media ON file_id=id WHERE name='b4k.mov'");
check($ledger() === '3840x2160 29.97 h264 125.5', 'the ledger knows the original is 4K, whatever size its proxy is');
check(media_import()['added'] === 0, 'a half-written line is left for next time, nothing read twice');
// What cameras write, as FFmpeg prints it (lines joined with spaces by proxy.sh).
$j = fn($t) => str_replace("\n", ' ', $t);
$fx6 = media_probe($j("  Metadata:\n    major_brand     : XAVC\n    creation_time   : 2024-05-03T14:22:10.000000Z\n    com.apple.quicktime.make: Sony\n    com.apple.quicktime.model: ILME-FX6\n  Duration: 00:01:02.03, start: 0.000000, bitrate: 50000 kb/s\n  Stream #0:0: Video: h264 (High 4:2:2 Intra) (avc1 / 0x31637661), yuv422p10le, 3840x2160 [SAR 1:1 DAR 16:9], 23.98 fps\n    Metadata:\n      timecode        : 14:22:09:12"));
check($fx6['camera'] === 'Sony ILME-FX6' && $fx6['recorded'] === '2024-05-03 14:22:10' && $fx6['timecode'] === '14:22:09:12' && $fx6['width'] === 3840,
      'a camera file gives its make and model, its clock and its timecode');
$mxf = media_probe($j("  Metadata:\n    company_name    : Sony\n    product_name    : PXW-Z750\n    modification_date: 1970-01-01T00:00:00.000000Z\n    reel_name       : A001\n    timecode        : 01:00:00;00\n  Duration: 00:00:10.00\n  Stream #0:0: Video: mpeg2video, yuv422p, 1920x1080, 29.97 fps"));
check($mxf['camera'] === 'Sony PXW-Z750' && $mxf['reel'] === 'A001' && $mxf['recorded'] === null && $mxf['timecode'] === '01:00:00;00',
      'an MXF gives its reel; a clock never set (1970) is left out, not shown as a date');
$dji = media_probe($j("  Metadata:\n    creation_time   : 2025-06-01T19:40:00.000000Z\n    encoder         : DJI Mini 4 Pro\n  Duration: 00:00:30.00\n  Stream #0:0: Video: hevc (Main 10), yuv420p10le, 3840x2160, 29.97 fps"));
check($dji['camera'] === 'DJI Mini 4 Pro' && media_probe($j("    encoder : Lavf58.76.100"))['camera'] === null, 'a drone names itself; a program that re-saved a file is not a camera');
// Copies: the helper says whether each file's original is still where it came from.
$copies = function (array $post) use ($root) { $_POST = $post; ob_start(); include "$root/app/db/copies.php"; return json_decode(ob_get_clean(), true); };
$r = $copies(['copies' => "$root/archive/b4k.mov\toldserver\t1\n$root/archive/a.mov\toldserver\t0\n$root/archive/nowhere.mov\toldserver\t1", 'done' => '1']);
$sum = json_decode(file_get_contents("$root/app/copies-summary.json"), true);
check($r['counted'] === 2 && $r['not_in_search'] === 1 && $sum['twice'][0] === 1 && $sum['lost'][0] === 1 && $sum['places']['oldserver'] === ['there' => 1, 'looked' => 2],
      'copies: a file whose original is still there is kept twice; one whose original went is only in the archive');
// A drive (or file) name that is not valid UTF-8, from an old Windows server say, must not empty the
// whole status answer: json_encode() returns false on it, and Overview said only "not answering".
file_put_contents(web_dir() . '/helper-volumes.tsv', "at\t" . time() . "\nvol\t/Volumes/Old\xff Drive\tOld\xff Drive\t1000\t500\t0\t0\t0\t0\n");
$st = (function () use ($root) { ob_start(); include "$root/app/db/state.php"; return ob_get_clean(); })();
@unlink(web_dir() . '/helper-volumes.tsv');
check(is_array(json_decode($st, true)), 'the status answer survives a name that is not valid UTF-8');
check(str_contains($st, 'now exist only in the archive'), 'Overview warns when files lose their second copy');
// Relinking a Premiere project: every tidy-up (and undo) played forward, matched by the part inside the archive.
@mkdir("$root/archive/_rushes/origin", 0777, true);
$H = "$root/archive";      // the helper sees the archive at the same place in this fixture
file_put_contents("$root/archive/_rushes/origin/20260101-000000 archive tidy.tsv",
    "moved\t$H/ARCHIVE/pa/Parks/Kite/A001.MXF\t$H/Library/PARKS/Kite/A001.MXF\t5\t\n" .
    "moved\t$H/ARCHIVE/pa/Parks/Kite/A002.MXF\t$H/Library/PARKS/Kite/A002.MXF\t5\t\n");
file_put_contents("$root/archive/_rushes/origin/20260102-000000 archive untidy.tsv",
    "moved\t$H/Library/PARKS/Kite/A002.MXF\t$H/ARCHIVE/pa/Parks/Kite/A002.MXF\t5\tundo\n");
@mkdir("$root/archive/Library/PARKS/Kite", 0777, true); file_put_contents("$root/archive/Library/PARKS/Kite/A001.MXF", 'x');
$_POST = ['paths' => json_encode(['/Volumes/VIDEO/ARCHIVE/pa/Parks/Kite/A001.MXF', 'Z:\ARCHIVE\pa\Parks\Kite\A001.MXF',
                                  '/Volumes/VIDEO/ARCHIVE/pa/Parks/Kite/A002.MXF', '/Users/me/Music/song.wav', 'A001.MXF']), 'pass' => 'rushes'];   // signed in
ob_start(); include "$root/app/db/relink.php"; $rl = json_decode(ob_get_clean(), true);
check(($rl['map']['/Volumes/VIDEO/ARCHIVE/pa/Parks/Kite/A001.MXF'] ?? '') === '/Volumes/VIDEO/Library/PARKS/Kite/A001.MXF'
      && ($rl['map']['Z:\ARCHIVE\pa\Parks\Kite\A001.MXF'] ?? '') === 'Z:\Library\PARKS\Kite\A001.MXF',
      'relink: a moved clip is pointed at its new place, however the editor reaches the archive (Mac or Windows)');
check(count($rl['map']) === 2 && $rl['missing'] === [],
      'relink: a clip put back by an undo, a file outside the archive and a bare file name are left as they are');
mkdir("$root/archive/shelf"); rename("$root/archive/b4k.mov", "$root/archive/shelf/b4k.mov");
db()->exec("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what) VALUES ('ff', '$root/archive/b4k.mov', 'shot', 0, 0, 1, 'a kite')");
$_POST = ['moves' => "$root/archive/b4k.mov\t$root/archive/shelf/b4k.mov"];
ob_start(); include "$root/app/db/moved.php"; ob_end_clean();
check(db()->querySingle("SELECT path FROM files WHERE name='b4k.mov'") === "$root/archive/shelf/b4k.mov" && $ledger() === '3840x2160 29.97 h264 125.5',
      'after a tidy-up moves the original, the ledger still follows it');
check(db()->querySingle("SELECT path FROM moments WHERE fp='ff'") === "$root/archive/shelf/b4k.mov",
      'and so does what describing found in it (search moments, Premiere markers)');
db()->exec("DELETE FROM moments WHERE fp='ff'");
// A folder's plan comes from the catalogue at once: videos, what already has a proxy, what is left to read.
@mkdir("$root/archive/PARKS/day1", 0777, true); @mkdir("$root/archive/PROXIES/PARKS/day1", 0777, true);
// (and what is not footage is not counted: a Premiere render, a code project's .d.mts, an empty file — config.php)
@mkdir("$root/archive/PARKS/day1/Adobe Premiere Pro Video Previews/P.PRV", 0777, true); @mkdir("$root/archive/PARKS/app/node_modules/pkg", 0777, true);
foreach (['a.MOV' => 5000, 'b.mxf' => 6000, 'notes.txt' => 5, 'empty.mp4' => 24, 'Adobe Premiere Pro Video Previews/P.PRV/Rendered.mov' => 7000] as $n => $size) {
    file_put_contents("$root/archive/PARKS/day1/$n", str_repeat('x', $size)); landed("$root/archive/PARKS/day1/$n", $size);
}
file_put_contents("$root/archive/PARKS/app/node_modules/pkg/index.d.mts", str_repeat('x', 8000)); landed("$root/archive/PARKS/app/node_modules/pkg/index.d.mts", 8000);
file_put_contents("$root/archive/PARKS0.mov", 'not in the folder'); landed("$root/archive/PARKS0.mov", 17);
file_put_contents("$root/archive/PROXIES/PARKS/day1/a.mp4", 'proxy');
$guess = prepare_plan('PARKS', false, false);
check($guess['videos'] === 2 && $guess['have'] === 0 && !is_file(web_dir() . '/prepare-plan.json'),
      'a page asking gets a first guess from search alone: no proxy looked up on VIDEO, nothing kept');
$plan = prepare_plan('PARKS', true);
check($plan['videos'] === 2 && $plan['have'] === 1 && $plan['bytes'] === 11000 && $plan['to_read'] === 6000,
      'a folder is planned at once from the catalogue: its videos, the ones with a proxy, what is left to read');
rename("$root/archive/PROXIES", "$root/archive/PROXIES.away");           // the share stops answering
check(prepare_plan('PARKS', true)['have'] === 1, 'while the previews cannot be reached, the last count stands (no "0 previews")');
rename("$root/archive/PROXIES.away", "$root/archive/PROXIES");
rename("$root/archive/PROXIES/PARKS", "$root/archive/PROXIES/PARKS.x");  // the folder answers, its files do not
$c = json_decode(file_get_contents(web_dir() . '/prepare-plan.json'), true); $c['PARKS']['at'] -= 3500;   // a good count 58 min ago
file_put_contents(web_dir() . '/prepare-plan.json', json_encode($c));
check(prepare_plan('PARKS', true)['have'] === 1, 'a folder that had previews and suddenly has none keeps its last count');
$c = json_decode(file_get_contents(web_dir() . '/prepare-plan.json'), true);
check(!empty($c['PARKS']['zero_since']) && time() - $c['PARKS']['at'] < 5, 'the kept count is saved: the share is asked again in 10 minutes, not every minute');
$c['PARKS']['at'] -= 700; file_put_contents(web_dir() . '/prepare-plan.json', json_encode($c));
check(prepare_plan('PARKS', true)['have'] === 1, 'the hour runs from the first zero, not from the last good count');
$c = json_decode(file_get_contents(web_dir() . '/prepare-plan.json'), true); $c['PARKS']['zero_since'] -= 3700; $c['PARKS']['at'] -= 700;
file_put_contents(web_dir() . '/prepare-plan.json', json_encode($c));
check(prepare_plan('PARKS', true)['have'] === 0, 'but not for more than an hour: previews really removed are said');
rename("$root/archive/PROXIES/PARKS.x", "$root/archive/PROXIES/PARKS");
// 0.18.26: most of them gone at once is not believed either (7,085 read as 136 while the share was busy)
$good = prepare_plan('PARKS', true); $c = json_decode(file_get_contents(web_dir() . '/prepare-plan.json'), true);
$c['PARKS']['previews'] = 40; $c['PARKS']['have'] = 40; $c['PARKS']['at'] -= 700; unset($c['PARKS']['zero_since']);
file_put_contents(web_dir() . '/prepare-plan.json', json_encode($c));
check(prepare_plan('PARKS', true)['have'] === 40, 'a count where most previews vanish at once is not believed for an hour: the last one stands');
$c = json_decode(file_get_contents(web_dir() . '/prepare-plan.json'), true); $c['PARKS']['zero_since'] -= 3700; $c['PARKS']['at'] -= 700;
file_put_contents(web_dir() . '/prepare-plan.json', json_encode($c));
check(prepare_plan('PARKS', true)['have'] === $good['have'], 'and after the hour what is really there is said');
file_put_contents("$root/app/proxy-speed.tsv", "100000000\t10\tvideo chip\n300000000\t10\tvideo chip\n5\t0\tsoftware\n");
check(abs(proxy_rate() - 20000000) < 1, 'the speed is measured from the proxies really made (bytes per second)');
file_put_contents("$root/app/proxy-failed.tsv", "$root/archive/PARKS/day1/b.mxf\t1\tmoov atom not found\n$root/archive/PARKS/day1/a.MOV\t1\told failure\n$root/archive/OTHER/c.mov\t1\tx\n"
    . "$root/archive/PARKS/app/node_modules/pkg/index.d.mts\t1\tInvalid data found\n$root/archive/PARKS/day1/Adobe Premiere Pro Video Previews/P.PRV/Rendered.mov\t1\tInvalid argument\n$root/archive/PARKS/day1/empty.mp4\t1\tInvalid data found\n");
$f = proxy_failures('PARKS');
check(count(prepare_plan('PARKS', false, false)['failures']) === 1 && count(prepare_plan('PARKS', true)['failures']) === 1,
      'what could not be made is read as it is now, every time a page asks (a file Removed leaves the list at once)');
check(count($f) === 1 && $f[0]['file'] === 'day1/b.mxf' && $f[0]['why'] === 'moov atom not found',
      "a folder's failures say which file and why, and leave out ones made since, other folders, and what is not footage (code, caches, empty files)");
check(prepare_plan('PARKS', true)['fails'] === 1, 'the page counts what could not be made the way the runner does (one number, not two)');
// A pull for Premiere carries what describing found: a marker per shot and line spoken, at the right frame.
require_once "$root/app/db/analysis.php"; analysis_init();
db()->exec("INSERT INTO pulls (slug, name, created) VALUES ('p1', 'Kite day', 0)");
db()->exec("INSERT INTO pull_items (pull_id, rel, name, bytes, pos, added) VALUES (1, 'shelf/b4k.mov', 'b4k.mov', 3, 1, 0)");
db()->exec("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what, on_screen, themes) VALUES
    ('f', '$root/archive/shelf/b4k.mov', 'shot', 0, 2.0, 5.0, 'Children fly kites & laugh', 'KITE FEST 2024', 'Events · Parks & Recreation'),
    ('f', '$root/archive/shelf/b4k.mov', 'speech', null, 10.0, 12.0, 'Welcome everyone', '', '')");
$_GET = ['p' => 'p1', 'fmt' => 'premiere', 'base' => '/Volumes/VIDEO'];
ob_start(); include "$root/app/db/pull-export.php"; $xml = ob_get_clean();
$doc = simplexml_load_string(preg_replace('/<!DOCTYPE[^>]*>/', '', $xml));
$mk = $doc ? $doc->xpath('//clip/marker') : [];
check($doc && count($mk) === 2 && (string)$mk[0]->in === '60' && (string)$mk[1]->in === '300'
      && str_contains((string)$mk[0]->comment, 'On screen: KITE FEST 2024') && (string)$doc->xpath('//clip/rate/timebase')[0] === '30'
      && (string)$doc->xpath('//clip/logginginfo/description')[0] === 'Children fly kites & laugh',
      'a pull for Premiere carries a marker at each shot and line spoken, at its frame, and the description');
$_GET = ['p' => 'p1', 'fmt' => 'fcpxml', 'base' => '/Volumes/VIDEO'];
ob_start(); include web_dir() . "/db/pull-export.php"; $xml = ob_get_clean();
$doc = simplexml_load_string(preg_replace('/<!DOCTYPE[^>]*>/', '', $xml));
$mk = $doc ? $doc->xpath('//asset-clip/marker') : [];
check($doc && (string)$doc['version'] === '1.8' && count($mk) === 2 && (string)$mk[0]['start'] === '60060/30000s' && (string)$mk[1]['start'] === '300300/30000s'
      && (string)$doc->xpath('//asset')[0]['src'] === 'file:///Volumes/VIDEO/shelf/b4k.mov'
      && str_contains((string)$mk[0]['note'], 'KITE FEST 2024') && (string)$doc->xpath('//asset-clip/note')[0] === 'Children fly kites & laugh'
      && str_contains((string)$doc->xpath('//asset-clip/keyword')[0]['value'], 'Parks & Recreation'),
      'a pull for Final Cut and Resolve (FCPXML): the clip by its path, markers at their frames, description and themes');
$_GET = ['p' => 'p1', 'fmt' => 'fcpxml', 'base' => 'Z:\\'];
ob_start(); include web_dir() . "/db/pull-export.php"; $xml = ob_get_clean();
check(str_contains($xml, 'src="file:///Z:/shelf/b4k.mov"'), 'FCPXML for a PC points at the drive letter');
// HOW-IT-WORKS.md → Rushes' own backups: once a day a checked copy of the database, made safely while it is in use.
@unlink(web_dir() . '/db-copy.sqlite');
check(db_daily_copy()['state'] === 'copied' && (new SQLite3(web_dir() . '/db-copy.sqlite'))->querySingle("SELECT COUNT(*) FROM files") >= 1,
      'the database is checked and copied, whole');
check(db_daily_copy()['state'] === 'current', 'once a day, not every minute');
// The password is kept in a .php file that prints nothing if downloaded; an old .adminpass is moved into it once.
require_once web_dir() . "/db/auth.php";
@unlink(web_dir() . '/adminpass.php'); file_put_contents(web_dir() . '/.adminpass', 'oldword');   // an install from before
check(stored_pass() === 'oldword' && !file_exists(web_dir() . '/.adminpass') && is_file(web_dir() . '/adminpass.php'),
      'an old password file is moved into one that cannot be downloaded');
check(set_pass('new-word') && pass_ok('new-word') && !pass_ok('oldword') && !str_contains(file_get_contents(web_dir() . '/adminpass.php'), 'new-word'),
      'a changed password is kept only as a hash');
// What is waiting comes from the runner's list, never from reading VIDEO in a page request.
file_put_contents(web_dir() . "/waiting.tsv", "script\tproxy.sh\t" . str_repeat('a', 64) . "\t1\npage\tdb/x.php\t" . str_repeat('b', 64) . "\t2\nhelper\tabc123def456\nhelperfile\tingest.py\t" . str_repeat('c', 64) . "\n");
$sw = scripts_waiting();
check(count($sw) === 2 && $sw[1]['kind'] === 'page' && waiting_read()['helper'] === 'abc123def456',
      'updates waiting (scripts and pages) and the helper version are read from the runner\'s list');
check(waiting_read()['files'] === ['ingest.py' => str_repeat('c', 64)], "the helper's fingerprints, for its updates, come from the list too");
// The helper sends its history and section list; Rushes keeps only well-formed lines.
$_POST = ['file' => 'history', 'body' => "2026-10-01 10:00\tcopied\t/x\t1\t2\t3\t\nnot a history line\n"];
ob_start(); include web_dir() . "/db/status.php"; $r = json_decode(ob_get_clean(), true);
check($r['lines'] === 1 && str_starts_with(file_get_contents(web_dir() . "/ingest-history.tsv"), '2026-10-01 10:00'), 'the helper\'s history arrives over the network, junk left out');
// Which copy of a duplicate is kept: rules.json for every archive, Setup → 05
// for this one, the shelf for the project side. Nothing in dedupe.sh names a folder.
$s = settings(); $s['duplicates'] = ['never_keep' => ['Desk/Old'], 'card_dumps' => ['CARD DUMPS']]; save_settings($s); settings(true);
$lines = dedupe_rules_write(); $f = web_dir() . '/dedupe-rules.tsv';
check($lines !== null && in_array("1000\tcontains\t/@Recycle/", $lines, true) && in_array("500\tcontains\t/Desk Old/", $lines, true)
      && in_array("450\tcard\t/CARD DUMPS/", $lines, true) && in_array("450\tproject\t/Library/", $lines, true)
      && in_array("200\tmatches\t\\.(MXF|MOV|MP4)\\.(MXF|MOV|MP4)$", $lines, true) && file_get_contents($f) === implode("\n", $lines) . "\n",
      'duplicates: the rules come from rules.json, Setup and the shelf, as plain lines for dedupe.sh');
touch($f, 1000000000); clearstatcache(); dedupe_rules_write(); clearstatcache();
check(filemtime($f) === 1000000000, 'duplicates: rules that did not change are not rewritten, so the plan you saw is the one moved');
$s['organise']['shelves'] = ''; save_settings($s); settings(true);
check(shelf_name() === '' && !in_array("450\tproject\t/Library/", dedupe_rules_write(), true) && !is_dir(shelf_dir()),
      'no shelf chosen: no folder is guessed');
$s['organise']['shelves'] = 'Library'; save_settings($s); settings(true);
// The stock library is a section of Search: Projects/Stock Library on the shelf, browsed without words.
$arch = archive_dir();
@mkdir("$arch/Library/Projects/Stock Library/Music", 0777, true); @mkdir("$arch/Shoots/Library talk", 0777, true);
file_put_contents("$arch/Library/Projects/Stock Library/Music/song.wav", 'la'); landed("$arch/Library/Projects/Stock Library/Music/song.wav", 2);
file_put_contents("$arch/Shoots/Library talk/talk.mov", 'tk'); landed("$arch/Shoots/Library talk/talk.mov", 2);
$find = function (array $get) { $_GET = $get; ob_start(); include web_dir() . "/db/search.php"; return json_decode(ob_get_clean(), true); };
$r = $find(['in' => 'library']); $r2 = $find(['in' => 'library/sfx']); $r3 = $find(['q' => 'song', 'in' => 'library/music']);
check($r['total'] === 1 && $r['rows'][0]['name'] === 'song.wav' && $r2['total'] === 0 && $r3['total'] === 1,
      'Search: the stock library is its own section, and a shoot with "Library" in its name is not in it');
// Open folder: what is directly in a folder, and the folders in it, as Finder shows them. A folder whose name
// begins the same ("Library talk 2") is another folder; a file deeper down is counted under its folder, not listed.
@mkdir("$arch/Shoots/Library talk/B cam", 0777, true); @mkdir("$arch/Shoots/Library talk 2", 0777, true);
foreach (["Shoots/Library talk/b roll.mov", "Shoots/Library talk/B cam/b1.mov", "Shoots/Library talk/B cam/b2.mov", "Shoots/Library talk 2/other.mov"] as $f) {
    file_put_contents("$arch/$f", 'x'); landed("$arch/$f", 1); }
$d = $find(['dir' => "$arch/Shoots/Library talk/"]);
check($d['total'] === 2 && array_column($d['rows'], 'name') == ['b roll.mov', 'talk.mov'] && $d['dirs'] === [['name' => 'B cam', 'n' => 2]] && $d['dir'] === "$arch/Shoots/Library talk",
      'Open folder: the files directly in it, and its folders with how many files each holds');
$d = $find(['dir' => "$arch/Shoots/Library talk", 'kind' => 'audio']);
check($d['total'] === 0 && $d['dirs'] === [['name' => 'B cam', 'n' => 2]], 'Open folder: a tab narrows its files; its folders stay');
$d = $find(['dir' => "$arch/Shoots"]);
check($d['total'] === 0 && array_column($d['dirs'], 'name') == ['Library talk', 'Library talk 2'] && array_column($d['dirs'], 'n') == [4, 1], 'Open folder: one level up, the folders beside it');
// What each file is (labels.php), on names from a real drive with every kind of media
require_once web_dir() . '/db/labels.php';
$out = ['autumn message youtube.mp4' . "\t" . 900 => 'Autumn Promo/OUTPUT/Autumn Message youtube.mp4'];
foreach ([
    ['Autumn Promo/OUTPUT/Autumn Message youtube.mp4', 'deliverable'],
    ['Autumn Promo/pumpkins-carved-and-uncarved-at-autumn-pumpkin-pat-2026-10-02-21-34-17-utc.mov', 'stock'],
    ['MOSS MEDICAL/happy-upbeat-flow-2025-08-14-06-22-21-utc/File A 2-11_BearStockMusic - Happy Upbeat (Full Version).mp3', 'music'],
    ['BIKE LANES/02-VIDEO/Sound FX/camera-flash-2025-08-27-06-26-33-utc/Camera Flash.wav', 'sfx'],
    ['MOSS MEDICAL/classic-lower-thirds-for-after-effects-2025-07-16-06-35-04-utc/After Effects/Classic Lower Thirds.aep', 'template'],
    ['Autumn Promo/openart-download/openart-video_1791222979906_ac8e11e5_1791222980489_bf769783.mp4', 'ai'],
    ['Autumn Promo/youtube ENG.mp4', 'unsure'],                                    // 0.18.0: nothing says what it is; its cuts will (labels_look)
    ['Fair/Final/Fair Promo.mp4', 'deliverable'], ['Fair/Entregables/Feria.mp4', 'deliverable'], ['Fair/EXPORTS/Fair.mov', 'deliverable'],
    ['Fair/Renders/part 3.mov', 'unsure'],                                         // a render is a part made for the edit
    ['Fair/Fair Promo FINAL.mp4', 'deliverable'], ['Fair/Semifinal game.mp4', 'unsure'],
    ['Parks/2026/Golf Gala/20261022GolfGala 51.MP4', 'camera'],                    // named by Rushes Ingest: it came off a card
    ['Parks/2026/Seeds/20261013city seeds 10.MP4', 'camera'], ['Fair/RPReplay_Final1606166790.MP4', 'unsure'],     // a phone's screen recording, not a final
    ['Fair/WhatsApp Video 2026-04-29 at 08.00.04.mp4', 'camera'], ['Fair/A CAM/136A8539.MOV', 'camera'], ['Fair/Cam 2/clip.mov', 'camera'], ['Fair/Campaign/clip.mov', 'unsure'], ['Fair/IMG_1311.MOV', 'camera'],
    ['Fair/Plexus overlay v2.mov', 'made_here'], ['Fair/logo 1.mp4', 'made_here'], ['Fair/Lower Thirds pack.mov', 'made_here'],
    ['Autumn Promo/A091C007_261001QK_CANON.mp4', 'camera'],
    ['Autumn Promo/DJI_0009.MOV', 'camera'],
    ['THIS IS WAY/Autumn Message youtube.mp4', 'deliverable_reused'],
    ['City__OpenGov Contracts Discussion_2026-07-24_shared_screen_with_speaker_view_rMCW1X+C.mp4', 'recording'],
    ['Autumn Promo/Autumn Message  youtube.00_00_04_14.Still002.jpg', 'frame_grab'],
    ['MILA/_9AR9023.NEF', 'photo'],
    ['BIKE LANES/Shoots/20260205BikeLanes-Fondos.psd', 'design_editable'],
    ['2015 City Logo - white.png', 'design'],
    ['LOGOS/Simple and Elegant Logo Reveal/frames/frame_0001.png', 'image'],      // a logo-reveal pack's frame is not a logo
    ['VOICE OVER/Ale1_mixdown.wav', 'voiceover'],
    ['CITY LOGO/._intro.mov', ''],
    ['canon-lut-201911/full-to-full-range/BT709.cube', ''],
] as [$p, $want]) {
    $got = label_of($p, $want === 'deliverable_reused' || $want === 'deliverable' ? 900 : 5, $out)[0];
    check($got === $want, "labels: $p is " . ($want ?: 'ignored') . ($got === $want ? '' : " (got $got)"));
}
// 0.18.0: what a video looks like, what its file says, and a person's word
$lv = function (string $rel, array $shots = [], string $camera = '') use ($arch) {      // a video in the catalogue, described as these shot lengths
    $p = "$arch/zz-look/$rel"; @mkdir(dirname($p), 0777, true); file_put_contents($p, 'v'); landed($p, 1);
    $t = 0; $fpx = substr(sha1($rel), 0, 24);
    foreach ($shots as $i => $len) {
        $ins = db()->prepare("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what, hay) VALUES (?, ?, 'shot', ?, ?, ?, 'x', 'x')");
        foreach ([$fpx, $p, $i, $t, $t + $len] as $k => $v) $ins->bindValue($k + 1, $v); $ins->execute(); $t += $len;
    }
    if ($camera !== '') { $id = (int)db()->querySingle("SELECT id FROM files WHERE path = '" . SQLite3::escapeString($p) . "'");
        db()->exec("INSERT OR REPLACE INTO media (file_id, camera) VALUES ($id, '" . SQLite3::escapeString($camera) . "')"); }
    return $p;
};
$L = fn(string $p) => db()->querySingle("SELECT label FROM labels WHERE path = '" . SQLite3::escapeString($p) . "'");
$W = fn(string $p) => (string)db()->querySingle("SELECT why FROM labels WHERE path = '" . SQLite3::escapeString($p) . "'");
$edit = $lv('Fair/Fair recap.mp4', [3, 4, 2, 6, 5, 3, 4]); $take = $lv('Fair/long interview.mp4', [40, 55]);
$slices = $lv('Fair/one take in parts.mp4', [5.2, 5.2, 5.2, 5.2, 5.2, 5.2]);               // an older describing cut one take into equal parts
$cam = $lv('Fair/20261022Fair 7.MP4', [3, 4, 2, 6, 5, 3, 4]);                               // came off a card: its "cuts" are a hand-held move
$wa = $lv('Fair/WhatsApp Video 2026-04-29 at 08.00.04.mp4', [3, 4, 2, 6, 5, 3, 4]); $wa1 = $lv('Fair/WhatsApp Video 2026-04-30 at 09.00.00.mp4', [20]);
$made = $lv('Fair/b cam angle.mp4', [30], 'Sony ILCE-7SM3'); $enc = $lv('Fair/export test.mp4', [30], 'Lavf58.76.100'); $none = $lv('Fair/who knows.mp4');
meta_set('analysis_at', (string)time()); labels_refresh();
check($L($edit) === 'deliverable_look' && str_starts_with($W($edit), '7 cuts, one every 4 s') && $L($take) === 'unsure' && $L($slices) === 'unsure',
      'a video with many cuts is a Deliverable, and says so; a long take, or one cut into equal parts by an older describing, is not');
check($L($cam) === 'camera' && $L($wa) === 'deliverable_look' && $L($wa1) === 'camera',
      'proof of a camera comes before cuts; a phone or chat video is camera footage unless its cuts say it was edited');
check($L($made) === 'camera' && str_contains($W($made), 'Sony ILCE-7SM3') && $L($enc) === 'unsure' && $L($none) === 'unsure',
      'with no cuts, the camera written in the file says camera footage; an encoder\'s name does not; nothing known is Not sure');
$f = $find(['in' => 'deliverables']); $u = $find(['in' => 'unsure']);
check(in_array($edit, array_column($f['rows'], 'path'), true) && in_array($none, array_column($u['rows'], 'path'), true) && !in_array($edit, array_column($u['rows'], 'path'), true)
      && array_column($f['rows'], 'what_why', 'path')[$edit] === $W($edit),
      'Search: Deliverables holds the ones known by their cuts, Not sure is its own group, and each file says why');
check(str_contains(labels_say([$none], 'camera', false), 'now Camera footage') && $L($none) === 'camera' && $W($none) === 'said by a person',
      'This is…: a person says what a file is');
db()->exec("DELETE FROM labels"); meta_set('label_rules', ''); labels_refresh(); labels_said_apply();
check($L($none) === 'camera' && $L($edit) === 'deliverable_look', 'a person\'s word stands when every label is made again');
labels_say(["$arch/zz-look/Fair"], 'made_here', true);
check($L($edit) === 'made_here' && $L($cam) === 'made_here' && $L($none) === 'camera' && str_contains($W($edit), 'whole folder (Fair)'),
      'This is…, for a whole folder: everything in it, but a file someone spoke for by itself keeps that');
labels_say(["$arch/zz-look/Fair"], '', true); labels_say([$none], '', false);
check($L($edit) === 'deliverable_look' && $L($cam) === 'camera' && $L($none) === 'unsure', 'Let Rushes decide takes the word back: the rules say again');

// Versions of one piece (labels.php version_of): every naming seen on a real archive's finished videos
$vk = fn($n) => version_of("/a/2022/Fair/OUTPUT/$n", 'deliverable')[0];
foreach ([['Fair Promo.mp4', 'Fair Promo v2.mp4', 'Fair Promo V3.mp4', 'Fair Promo- V4.mp4', 'Fair Promo_1.mp4', 'Fair Promo FINAL.mp4',
           'Fair Promo2.mp4', 'Fair Promo ENG.mp4', 'Fair Promo SPA_2.mp4', 'old/Fair Promo version 5.mp4'],
          ['Testimonial 5.mp4', 'Testimonial 5b.mp4'], ['ParkENGLISH.mp4', 'ParkSPANISH.mp4'], ['Gum_FINALEnglish.mp4', 'Gum_FINALSpanish.mp4'],
          ['Park Spot V16.mov', 'Park Spot 1080p.mp4', 'Park Spot Bradcast Delivery.mxf', 'Park Spot Broadcast Delivery.mov.mxf'],
          ['Message APR youtube.mp4', 'Message APR  Instagram SPA.mp4', 'Message APR REELS_1.mp4', 'Message APR Vertical.mp4']] as $g)
    check(count(array_unique(array_map($vk, $g))) === 1 && $vk($g[0]) !== '', 'versions: ' . implode(', ', $g) . ' are one piece');
foreach ([['Our Town 10.mp4', 'Our Town 13.mp4'], ['Testimonial 5.mp4', 'Testimonial 6.mp4'], ['Arbor Day 2020.mp4', 'Arbor Day 2021.mp4'], ['Promo.mp4', 'Promo.psd']] as $g)
    check(count(array_unique(array_map($vk, $g))) === 2, 'versions: ' . implode(' and ', $g) . ' stay apart');
check(version_of('/a/Card/C0001.MP4', 'camera')[0] === '' && version_of('/a/Fair Promo FINAL.mp4', 'deliverable')[1] > version_of('/a/Fair Promo v3.mp4', 'deliverable')[1],
      'versions: camera takes are never joined; FINAL counts as the newest');
// A light video used as it is (runner.py): no proxy, the original plays, and its folder counts it as done
require_once web_dir() . '/db/prepare.php';
$talk = "$arch/Shoots/Library talk/talk.mov";
file_put_contents(web_dir() . '/proxy-made.tsv', "$talk\t" . time() . "\tDuration: 00:00:05.00 Video: h264 (High), yuv420p, 1280x720, 25 fps\t1\n");
meta_set('proxy_made_at', '0'); media_import();
check(db()->querySingle("SELECT asis FROM media m JOIN files f ON f.id = m.file_id WHERE f.path = '" . SQLite3::escapeString($talk) . "'") === '1'
      && prepare_plan('Shoots/Library talk', true)['have'] === 1, 'a light video is used as it is: no proxy, and its folder counts it as done');
$_GET = ['p' => $talk]; ob_start(); include web_dir() . '/db/play.php'; $played = ob_get_clean();
check($played === 'tk', 'Search plays a light video from the original itself');
$_GET = [];
// A drive's three levels (db/drive.php): per folder, videos only; previews or played as they are; described
require_once web_dir() . '/db/drive.php'; analysis_init();
$lv = "$arch/Levels test";
foreach (['A/one.mov' => 'video', 'A/two.mov' => 'video', 'A/still.jpg' => 'image', 'B/three.mp4' => 'video', 'loose.mov' => 'video'] as $rel => $k)
    db()->exec("INSERT INTO files (path, name, kind, bytes) VALUES ('" . SQLite3::escapeString("$lv/$rel") . "', '" . basename($rel) . "', '$k', 10)");
$id = fn($rel) => (int)db()->querySingle("SELECT id FROM files WHERE path = '" . SQLite3::escapeString("$lv/$rel") . "'");
db()->exec("INSERT OR REPLACE INTO media (file_id, proxy_at) VALUES (" . $id('A/one.mov') . ", 1)");
db()->exec("INSERT OR REPLACE INTO media (file_id, asis) VALUES (" . $id('B/three.mp4') . ", '1')");
db()->exec("INSERT INTO moments (fp, path, kind) VALUES ('lv', '" . SQLite3::escapeString("$lv/A/one.mov") . "', 'shot')");
$L = drive_levels($arch, 'Levels test', true); $by = array_column($L['folders'], null, 'name');
check($L['total']['n'] === 5 && $L['total']['v'] === 4 && $L['total']['p'] === 2 && $L['total']['d'] === 1
      && $by['A']['v'] === 2 && $by['A']['p'] === 1 && $by['A']['d'] === 1 && $by['B']['p'] === 1 && $by['']['n'] === 1,
      "a drive's levels: files, videos, playable (a preview, or as it is) and described, per folder and loose");
check(drive_levels($arch, 'Levels test')['at'] === $L['at'] && drive_levels("$arch/Levels", '', true)['total']['n'] === 0,
      "a drive's levels are kept for a while, and a folder's name is never a prefix of another's");
check(archive_folder_is('ARCHIVE') === 'waiting' && archive_folder_is('_rushes') === 'own' && archive_folder_is('PROXIES') === 'own',
      'the archive: what copies brought in waits to be filed; Rushes\' own folders are not footage');
// the archive itself as the shelf (Setup: "VIDEOS itself"): a whole drive copied to the top waits to be filed
$sf = web_dir() . '/db/../settings.json'; $was = file_get_contents($sf); $sx = json_decode($was, true);
$sx['organise']['shelves'] = '/'; $sx['organise']['departments'] = [['name' => 'Parks', 'folder' => '']];
file_put_contents($sf, json_encode($sx)); settings(true);
check(archive_folder_is('VIDEO from an old server') === 'waiting' && archive_folder_is('Parks') === 'filed' && archive_folder_is('_rushes') === 'own',
      'the archive itself as the shelf: a whole drive copied to the top waits; a department\'s folder is filed');
file_put_contents($sf, $was); settings(true);
// Search shows everything it found, a page at a time; cache files are never part of it; the words offered to
// narrow it are single words (PROMISES.md)
@mkdir("$arch/Find/Adobe Premiere Pro Video Previews/P.PRV", 0777, true);
$mom = db()->prepare("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what, themes, hay) VALUES (?, ?, 'shot', 0, 0, 1, ?, ?, ?)");
$put = function (string $rel, int $i) use ($arch, $mom) {
    file_put_contents("$arch/$rel", str_repeat('z', 10)); landed("$arch/$rel", 10);
    $what = 'a zeppelin over the ' . ($i % 2 ? 'harbor' : 'meadow'); $th = $i % 3 ? 'Parks & Recreation' : 'Transportation';
    foreach ([sprintf('zp%03d', $i), "$arch/$rel", $what, $th, mb_strtolower("$what $th")] as $k => $v) $mom->bindValue($k + 1, $v);
    $mom->execute(); $mom->reset();
};
for ($i = 0; $i < 130; $i++) $put(sprintf('Find/clip%03d.mov', $i), $i);
$put('Find/Adobe Premiere Pro Video Previews/P.PRV/Rendered.mov', 999);
// two files with the word in their names: one is also found by what it shows (it has a moment), one is not
file_put_contents("$arch/Find/zeppelin take.mov", str_repeat('z', 10)); landed("$arch/Find/zeppelin take.mov", 10);
foreach (['zptake', "$arch/Find/zeppelin take.mov", 'a zeppelin lands', 'Transportation', 'a zeppelin lands transportation'] as $k => $v) $mom->bindValue($k + 1, $v);
$mom->execute(); $mom->reset();
file_put_contents("$arch/Find/zeppelin notes.mov", str_repeat('z', 10)); landed("$arch/Find/zeppelin notes.mov", 10);
labels_refresh();
$all = $find(['q' => 'zeppelin']); $named = $find(['q' => 'zeppelin', 'byname' => '1']);
check($all['total'] === 2 && $named['total'] === 1 && basename($named['rows'][0]['path']) === 'zeppelin notes.mov' && $all['moments']['count'] === 131,
      'Search: a result is on one page only: found by what it shows, it is not listed again among those found by name');
$p1 = $find(['q' => 'zeppelin']); $p2 = $find(['q' => 'zeppelin', 'only' => 'videos', 'voffset' => 120]);
$seen = array_merge(array_column($p1['moments']['rows'], 'path'), array_column($p2['moments']['rows'], 'path'));
check($p1['moments']['count'] === 131 && count($p1['moments']['rows']) === 120 && count($p2['moments']['rows']) === 11 && count(array_unique($seen)) === 131,
      'Search: every video found can be reached, a page at a time (the count is the true count, never a cap)');
check(!array_filter($seen, fn($x) => str_contains($x, 'Video Previews')) && $find(['q' => 'Rendered'])['total'] === 0 && $find(['q' => 'clip'])['total'] === 130,
      'Search: a cache file is never part of it, by its name or by what is in it');
$sg = $p1['moments']['suggest'] ?? $p1['suggest'] ?? [];
check($sg && !array_filter($sg, fn($w) => !preg_match('/^[\p{L}\p{N}]+$/u', is_array($w) ? ($w['word'] ?? $w[0]) : $w)),
      'Search: the words offered to narrow it are single words');
// A drive kept playable and described by itself (PROMISES.md): off until turned on; on, every folder with videos
// goes on the list once, whole, never one that is on it already (or inside one, or around one), never one left out
$rel = fn(string $l, string $f) => $f === $l || str_starts_with($f, "$l/") || str_starts_with($l, "$f/");
@unlink("$root/app/folders-offered.json"); prepare_save(['PARKS/day1' => 1]);
// 0.18.26: the archive's switch is on until someone turns it off (the goal is the whole shelf: a department nobody
// put on the list is part of it); a drive's is off until it is turned on
@unlink("$root/app/prepare-auto.json");
check(!empty(prepare_auto()['']['on']) && count(prepare_auto()) === 1, 'the archive is kept described by itself unless someone turns that off; a drive only when it is turned on');
prepare_auto(['' => ['on' => 0, 'out' => []]]);
check(prepare_advance()['auto_added'] === [] && array_keys(prepare_list()) === ['PARKS/day1'], 'the switch turned off: nothing is added by itself');
@mkdir("$arch/Library/Parks", 0777, true); file_put_contents("$arch/Library/Parks/a.mov", str_repeat('z', 5000)); landed("$arch/Library/Parks/a.mov", 5000);
@unlink("$root/app/folders-offered.json");
prepare_auto(['' => ['on' => time(), 'out' => ['Find']]]);
$added = prepare_advance()['auto_added']; $have = array_merge(array_map('strval', array_keys(prepare_list())), ['Find']);
$offered = array_column(folders_offered(), 'folder');
check($added && !array_filter($added, fn($f) => $rel('PARKS/day1', $f) || $rel('Find', $f)) && count($added) === count(array_unique($added))
      && !array_filter($added, fn($f) => count(array_filter($added, fn($g) => $g !== $f && $rel($g, $f)))),
      'the switch on: folders go on the list whole, never one already on it, inside or around one, nor one left out');
check(!array_filter($offered, fn($f) => is_dir(prep_abs($f)) && $f !== shelf_name() && archive_folder_is(explode('/', $f)[0]) !== 'waiting' && !array_filter($have, fn($l) => $rel($l, $f))), 'the switch on: every folder with videos that is there and filed is on the list, or left out');
check(!array_filter($added, fn($f) => archive_folder_is(explode('/', $f)[0]) === 'waiting')
      && array_filter($offered, fn($f) => archive_folder_is(explode('/', $f)[0]) === 'waiting' && is_dir(prep_abs($f))),
      'the switch on: footage waiting to be filed is passed by');
check(prepare_advance()['auto_added'] === [], 'the switch on: a folder is added once');
check(shelf_name() === 'Library' && in_array('Library/Parks', $added, true) && !in_array('Library', $added, true), 'the switch on: the shelf is never one folder on the list; its departments are');
prepare_auto(['' => ['on' => 0, 'out' => []]]); @unlink("$root/app/folders-offered.json");
$n = count(prepare_list());
check(prepare_advance()['auto_added'] === [] && count(prepare_list()) === $n, 'the switch off again: nothing more is added, and what is on the list stays');

// ── The goal (0.18.26, prepare.php): a folder is not done because its run ended. Two departments closed with
// thousands of videos unmade and the page said "now" beside them for two months; footage filed into a department
// later was never seen again. A finished folder with a gap is asked for again by itself, with patience.
$PX = ['step' => 'done']; $DS = ['step' => 'done']; $T = 2000000000; $F = 'PARKS/day1';
$plan = fn(int $v, int $h, int $m) => ['videos' => $v, 'have' => $h, 'media' => $m, 'from' => 'disk'];
$was = fn(int $tries, int $missing, int $media = 10) => [$F => ['at' => $T, 'tries' => $tries, 'missing' => $missing, 'media' => $media]];
check(prepare_goal_of($F, $PX, $DS, $plan(10, 10, 10), [], $T) === null, 'the goal: every video plays and nothing is new: nothing to do');
$g = prepare_goal_of($F, $PX, $DS, $plan(10, 6, 10), [], $T);
check($g && $g['state'] === 'due' && $g['missing'] === 4, 'the goal: a folder marked done with videos that have no preview is asked for again by itself');
check(prepare_goal_of($F, ['step' => 'making'], $DS, $plan(10, 6, 10), [], $T) === null && prepare_goal_of($F, $PX, ['step' => 'describing'], $plan(10, 6, 10), [], $T) === null
      && prepare_goal_of($F, ['step' => 'stopped'], $DS, $plan(10, 6, 10), [], $T) === null && prepare_goal_of($F, ['step' => 'away'], $DS, $plan(10, 6, 10), [], $T) === null,
      'the goal: a folder on its way, stopped by someone, or away is left alone');
check(prepare_goal_of($F, $PX, $DS, ['from' => 'search'] + $plan(10, 6, 10), [], $T) === null, 'the goal: nothing is concluded from a folder not read on the disk yet');
$g1 = prepare_goal_of($F, $PX, $DS, $plan(10, 8, 10), $was(0, 4), $T + 599); $g2 = prepare_goal_of($F, $PX, $DS, $plan(10, 8, 10), $was(0, 4), $T + 600);
check($g1['state'] === 'later' && $g2['state'] === 'due' && $g2['tries'] === 0, 'the goal: the last run made some: it carries on ten minutes later, not in a loop');
$waits = [3600, 86400, 604800];
foreach ($waits as $i => $w) {
    $a = prepare_goal_of($F, $PX, $DS, $plan(10, 6, 10), $was($i, 4), $T + $w - 1); $b = prepare_goal_of($F, $PX, $DS, $plan(10, 6, 10), $was($i, 4), $T + $w);
    check($a['state'] === 'later' && $a['next'] === $T + $w && $b['state'] === 'due' && $b['tries'] === $i + 1, 'the goal: a run that made nothing new is followed ' . ['an hour', 'a day', 'a week'][$i] . ' later');
}
$g = prepare_goal_of($F, $PX, $DS, $plan(10, 6, 10), $was(3, 4), $T + 90 * 86400);
check($g['state'] === 'stuck' && $g['missing'] === 4, 'the goal: after that the folder is left, and said to need a person: never tried for ever');
$g = prepare_goal_of($F, $PX, $DS, $plan(12, 8, 12), $was(3, 4), $T + 700);
check($g['state'] === 'due' && $g['new'] === 2 && $g['tries'] === 0, 'the goal: footage filed into a folder later starts it afresh, even one that was left');
// asked again: the list's own date moves, as Try again does, and what was asked is kept; at its goal, forgotten
prepare_save([$F => 5, 'Find' => 6]); prepare_goal(['Find' => ['at' => 1, 'tries' => 2, 'missing' => 1, 'media' => 1]]);
$did = prepare_goal_fill([
    ['folder' => $F, 'plan' => $plan(10, 6, 10), 'proxies' => $PX, 'describe' => $DS, 'goal' => ['state' => 'due', 'missing' => 4, 'new' => 0, 'tries' => 1, 'next' => 0]],
    ['folder' => 'Find', 'plan' => $plan(3, 3, 3), 'proxies' => $PX, 'describe' => $DS, 'goal' => null]]);
$l = prepare_list(); $gs = prepare_goal();
check($did === [$F] && $l[$F] >= time() - 5 && $l['Find'] === 6 && $gs[$F]['tries'] === 1 && $gs[$F]['missing'] === 4 && !isset($gs['Find']),
      'the goal: a folder that is due goes back on the list as if Try again were pressed; one at its goal is forgotten');
check(prepare_goal_fill([['folder' => $F, 'plan' => $plan(10, 6, 10), 'proxies' => $PX, 'describe' => $DS, 'goal' => ['state' => 'later', 'missing' => 4, 'new' => 0, 'tries' => 2, 'next' => time() + 99]],
                         ['folder' => $F, 'plan' => $plan(10, 6, 10), 'proxies' => $PX, 'describe' => $DS, 'goal' => ['state' => 'stuck', 'missing' => 4, 'new' => 0, 'tries' => 3, 'next' => 0]]]) === [],
      'the goal: a folder waiting for its next try, or left, is not asked for');
prepare_goal([]);

// ── People: groups of faces from the helper, and a person's say over them (people.php) ──
require_once web_dir() . "/db/people.php"; require_once web_dir() . "/db/auth.php";
$fp2 = str_repeat('cd', 12);
@mkdir(analysis_local_dir() . '/_faces', 0777, true);
file_put_contents(analysis_local_dir() . '/_faces/groups', json_encode(['v' => 1, 'made' => time(), 'looked' => 2, 'of' => 5, 'groups' => [
    '0' => [[$fp, 0, 0.1, 0.1, 0.2, 0.2, 0.95], [$fp, 0, 0.6, 0.1, 0.2, 0.2, 0.9], [$fp2, 0, 0.3, 0.3, 0.1, 0.1, 0.9]],
    '1' => [[$fp, 0, 0.4, 0.4, 0.1, 0.1, 0.9]],                                            // in one video only: a passer-by
    '2' => [[$fp, 0, 0.8, 0.5, 0.1, 0.1, 0.9], [$fp2, 0, 0.7, 0.3, 0.1, 0.1, 0.9]]]]));
$door = function (array $post = [], array $get = []) { $_SERVER['REQUEST_METHOD'] = $post ? 'POST' : 'GET'; $_POST = $post; $_GET = $get;
    $r = people_door(); $_POST = $_GET = []; $_SERVER['REQUEST_METHOD'] = 'GET'; return $r; };
check(isset($door()['error']), 'People is for someone signed in to Manage: nobody else reads the faces');
if (session_status() !== PHP_SESSION_ACTIVE) { ini_set('session.save_path', "$root/app"); session_start(); } $_SESSION['rushes_in'] = true; $_SESSION['rushes_gen'] = pass_gen();
$d = $door();
check($d['total'] === 2 && array_column($d['groups'], 'gid') === [0, 2] && $d['groups'][0]['videos'] === 2 && $d['groups'][0]['faces'] === 3 && count($d['groups'][0]['faces_shown']) === 2 && $d['found'] === 6,
      'People lists a group of faces only when it is in more than one video, the one in most first, one face a video');
$files = function (array $get) { $_GET = $get; ob_start(); include web_dir() . "/db/search.php"; $r = json_decode(ob_get_clean(), true); $_GET = []; return $r['total'] ?? -1; };
$all = $files(['whonot' => 'Nobody at all']);
check($files(['who' => 'Ana']) === 0 && $files(['whonot' => 'Ana']) === $all, 'a face nobody named is not in Search');
check(isset($door(['action' => 'name', 'gid' => 0, 'name' => ' '])['error']) && isset($door(['action' => 'name', 'gid' => 0, 'name' => 'A, B'])['error']) && isset($door(['action' => 'name', 'gid' => 77, 'name' => 'Ana'])['error']),
      'a name is asked for, has no comma (Search separates names with one), and is given to a group that is there');
check(!empty($door(['action' => 'name', 'gid' => 0, 'name' => 'Ana  Ruiz'])['ok']) && $door()['total'] === 1 && $door([], ['tab' => 'named'])['groups'][0]['name'] === 'Ana Ruiz',
      'a named group leaves the list to name and is under Named');
check($files(['who' => 'Ana Ruiz']) === 1 && $files(['whonot' => 'Ana Ruiz']) === $all - 1 && $files(['who' => 'Ana Ruiz,Nobody']) === 0,
      'Search finds footage with a named person, without them, and with every one of several');
check(people_names() === [['name' => 'Ana Ruiz', 'n' => 1]], "Search's filter offers the people who have a name, with how many files each is in");
check(!empty($door(['action' => 'name', 'gid' => 2, 'name' => 'ana ruiz'])['ok']) && $door()['total'] === 0 && $door([], ['tab' => 'named'])['total'] === 1 && $door([], ['tab' => 'named'])['groups'][0]['faces'] === 5,
      'Same person: a group given the name someone already has is joined to theirs');
check(!empty($door(['action' => 'notthis', 'gid' => 0, 'fp' => $fp, 'shot' => 0, 'x' => 0.6])['ok']) && $door([], ['tab' => 'named'])['groups'][0]['faces'] === 4
      && isset($door(['action' => 'notthis', 'gid' => 0, 'fp' => $fp, 'shot' => 0, 'x' => 0.6])['error']),
      'Not this person: one face taken out of its group, once');
// 0.16.1
$u = $door(['action' => 'notthis', 'gid' => 0, 'fp' => $fp, 'shot' => 0, 'x' => 0.1])['undo'] ?? [];
check($door([], ['tab' => 'named'])['groups'][0]['faces'] === 3 && !empty($door($u)['ok']) && $door([], ['tab' => 'named'])['groups'][0]['faces'] === 4 && isset($door($u)['error']),
      'Not this person answers with its undo, which puts the face back, once');
$d = $door([], ['tab' => 'named']); $shown = array_column($d['groups'][0]['faces_shown'], null, 'fp');
check($d['files'] === 2 && $d['of'] === 5 && str_ends_with((string)$shown[$fp]['path'], '/park/loop.mp4') && array_key_exists('start', $shown[$fp]),
      'People says how far the looking is, and each face comes with its file and where its shot starts');
$ask = function (array $get) { $_GET = $get; ob_start(); include web_dir() . "/db/search.php"; $r = json_decode(ob_get_clean(), true); $_GET = []; return $r; };
$a = $ask(['q' => 'ANA RUIZ']); $b = $ask(['q' => 'ana ruiz zzzqqq']); $c = $ask(['q' => 'banana ruizes']);
check($a['total'] === 1 && $a['whoq'] === ['Ana Ruiz'] && $a['q'] === 'ANA RUIZ' && $a['rows'][0]['who'] === 'Ana Ruiz' && $b['total'] === 0 && $b['whoq'] === ['Ana Ruiz'] && $c['whoq'] === [],
      'a name typed among the words is that person (whole, in any case), the other words still narrow, and each file says who is in it');
touch(analysis_local_dir() . '/_faces/groups', time() + 5); clearstatcache();
check($door([], ['tab' => 'named'])['groups'][0]['faces'] === 4 && $files(['who' => 'Ana Ruiz']) === 1, 'the helper writing the groups again keeps the names, the joins and the faces taken out');
check(!empty($door(['action' => 'forget', 'gid' => 0])['ok']) && $files(['who' => 'Ana Ruiz']) === 0 && $door()['total'] === 1, 'Forget takes the name back: the group is to name again and out of Search');
check(!empty($door(['action' => 'discard', 'gid' => 0])['ok']) && $door()['total'] === 0 && $door([], ['tab' => 'discarded'])['total'] === 1 && $files(['who' => 'Ana Ruiz']) === 0,
      'a discarded group leaves the list and is never in Search');

// ── People, 0.17.1: an answer carries the card and the counts; Separate; "Is this …?"; no children ──
db()->exec("DELETE FROM people"); db()->exec("DELETE FROM face_same"); db()->exec("DELETE FROM face_out");
$fp3 = str_repeat('ef', 12);
foreach ([[$fp2, '["adult"]'], [$fp3, '["child","teen"]']] as [$f, $ages]) {
    $ins = db()->prepare("INSERT INTO moments (fp, path, kind, shot, start_s, end_s, what, hay, ages) VALUES (?, ?, 'shot', 0, 0, 5, 'x', 'x', ?)");
    $ins->bindValue(1, $f); $ins->bindValue(2, archive_dir() . "/zz-people/$f.mp4"); $ins->bindValue(3, $ages); $ins->execute();
}
file_put_contents(analysis_local_dir() . '/_faces/groups', json_encode(['v' => 1, 'made' => time(), 'looked' => 3, 'of' => 3, 'near' => ['2' => [[0, 0.88]], '9' => [[0, 0.7]]], 'groups' => [
    '0' => [[$fp, 0, 0.1, 0.1, 0.2, 0.2, 0.95], [$fp2, 0, 0.3, 0.3, 0.1, 0.1, 0.9]],
    '2' => [[$fp, 0, 0.8, 0.5, 0.1, 0.1, 0.9], [$fp2, 0, 0.7, 0.3, 0.1, 0.1, 0.9]],
    '4' => [[$fp, 0, 0.5, 0.5, 0.1, 0.1, 0.9], [$fp2, 0, 0.5, 0.6, 0.1, 0.1, 0.9]],
    '7' => [[$fp3, 0, 0.1, 0.1, 0.1, 0.1, 0.9], [$fp3, 0, 0.3, 0.1, 0.1, 0.1, 0.9], [$fp3, 0, 0.5, 0.1, 0.1, 0.1, 0.9], [$fp2, 0, 0.9, 0.1, 0.05, 0.1, 0.9]]]]));   // mostly from a shot of minors only
touch(analysis_local_dir() . '/_faces/groups', time() + 60); clearstatcache();
$d = $door(); $c = $door([], ['count' => 1])['counts'];
check(array_column($d['groups'], 'gid') === [0, 2, 4] && $d['counts']['kids'] === 1 && $c['new'] === 3 && $c['kids'] === 1 && !isset($door([], ['count' => 1])['groups'])
      && isset($door(['action' => 'name', 'gid' => 7, 'name' => 'A Child'])['error']),
      'no children: a group mostly from shots of minors only is not listed, is counted as left out, and cannot be named');
$r = $door(['action' => 'name', 'gid' => 0, 'name' => 'Ana Ruiz']);
check($r['group']['gid'] === 0 && $r['group']['state'] === 'named' && $r['counts']['new'] === 2 && $r['counts']['named'] === 1 && $r['names'] === ['Ana Ruiz']
      && array_column($r['also'], 'gid') === [2] && $r['also'][0]['maybe'] === [['gid' => 0, 'name' => 'Ana Ruiz']],
      'a name\'s answer carries the card, the counts, and the group the helper finds close to that person, which offers the name');
$m = array_column($door()['groups'], 'maybe', 'gid');
check($m[2] === [['gid' => 0, 'name' => 'Ana Ruiz']] && $m[4] === [], '"Is this …?" is offered only where the helper found the group close to someone named');
$r = $door(['action' => 'name', 'gid' => 2, 'name' => 'Ana Ruiz']); $r4 = $door(['action' => 'name', 'gid' => 4, 'name' => 'ana ruiz']);
check($r['joined'] === 0 && $r['group']['gid'] === 0 && $r['group']['parts'] === 1 && $r4['group']['parts'] === 2 && $r4['group']['faces'] === 6 && $r4['counts']['new'] === 0 && $files(['who' => 'Ana Ruiz']) >= 1,
      'the one click joins it: the answer is the person it became part of, with how many groups were joined');
$r = $door(['action' => 'separate', 'gid' => 0]);
check(!empty($r['ok']) && $r['group']['parts'] === 0 && $r['group']['faces'] === 2 && $r['group']['name'] === 'Ana Ruiz' && $r['counts']['new'] === 2 && $r['counts']['named'] === 1
      && array_column($door()['groups'], 'gid') === [2, 4] && isset($door(['action' => 'separate', 'gid' => 0])['error']),
      'Separate takes the joined groups apart: they are to name again, and the name stays with the first group');
$r = $door(['action' => 'discard', 'gid' => 4]);
check($r['group']['state'] === 'discarded' && $r['counts']['discarded'] === 1 && $r['counts']['new'] === 1, 'a discard\'s answer says where the group went');
$u = $door(['action' => 'notthis', 'gid' => 0, 'fp' => $fp, 'shot' => 0, 'x' => 0.1]);
touch(analysis_local_dir() . '/_faces/groups', time() + 120); clearstatcache();
check($u['group']['faces'] === 1 && $door([], ['tab' => 'named'])['groups'][0]['faces'] === 1 && !empty($door($u['undo'])['ok']) && $door([], ['tab' => 'named'])['groups'][0]['faces'] === 2,
      'a face taken out stays out when the helper writes the groups again, and Undo still puts it back');

// ── People, 0.18.17: a named person collects their own; a file said not to be them; what the helper is told ──
foreach (['people', 'face_same', 'face_out', 'face_unjoin', 'face_auto', 'person_not'] as $t) db()->exec("DELETE FROM $t");
$groups = json_decode(file_get_contents(analysis_local_dir() . '/_faces/groups'), true);
$door(['action' => 'name', 'gid' => 0, 'name' => 'Ana Ruiz']);
$groups['like'] = ['2' => [0, 0.62], '4' => [0, 0.45], '7' => [0, 0.9]]; unset($groups['near']);
file_put_contents(analysis_local_dir() . '/_faces/groups', json_encode($groups)); touch(analysis_local_dir() . '/_faces/groups', time() + 180); clearstatcache();
$d = $door([], ['tab' => 'named']); $new = $door(); $told = json_decode((string)file_get_contents(analysis_local_dir() . '/_faces/named'), true);
check($d['groups'][0]['parts'] === 1 && $d['groups'][0]['faces'] === 4 && array_column($new['groups'], 'gid') === [4] && $new['groups'][0]['maybe'] === [['gid' => 0, 'name' => 'Ana Ruiz']] && $new['counts']['kids'] === 1,
      'a named person collects their own: a group alike enough to their faces joins them, a less alike one is offered ("Is this …?"), a child\'s never');
check(str_contains((string)file_get_contents(activity_file()), 'Ana Ruiz: 1 group of faces joined by their likeness') && $told === ['people' => ['0' => [2]], 'not' => []],
      'the join is said in Activity, and the helper is told who each person\'s groups are');
$door(['action' => 'separate', 'gid' => 0]); touch(analysis_local_dir() . '/_faces/groups', time() + 240); clearstatcache();
check($door([], ['tab' => 'named'])['groups'][0]['parts'] === 0 && array_column($door()['groups'], 'gid') === [2, 4], 'a group separated from someone is not joined to them again by likeness');
$was = $files(['who' => 'Ana Ruiz']); $pth = (string)array_column($door([], ['tab' => 'named'])['groups'][0]['faces_shown'], 'path', 'fp')[$fp];
$r = $door(['action' => 'notfile', 'name' => 'ana ruiz', 'path' => $pth]); $told = json_decode((string)file_get_contents(analysis_local_dir() . '/_faces/named'), true);
touch(analysis_local_dir() . '/_faces/groups', time() + 300); clearstatcache();
check(!empty($r['ok']) && str_starts_with($r['said'], 'Not Ana Ruiz') && $files(['who' => 'Ana Ruiz']) === $was - 1 && $told['not'] === ['0' => [$fp]]
      && isset($door(['action' => 'notfile', 'name' => 'Nobody', 'path' => $pth])['error']),
      'Not <name> on a picture: the file is not listed for that person again, also after the helper writes the groups, and the helper is told');
check(!empty($door(['action' => 'isfile', 'name' => 'Ana Ruiz', 'path' => $pth])['ok']) && $files(['who' => 'Ana Ruiz']) === $was, 'Put back lists it for them again');
// 0.18.22: how many folders wait to be described: a folder waits for its newest request only, and nothing waits once
// the helper has looked since and found nothing (the top bar said "Describing · 7 folders" for days with none)
require_once web_dir() . '/db/prepare.php';
$wq = web_dir() . '/ingest-queue.tsv'; $wh = web_dir() . '/ingest-history.tsv'; $ws = web_dir() . '/describe-status.tsv';
$keepQ = @file_get_contents($wq); $keepH = @file_get_contents($wh); $keepS = @file_get_contents($ws);
file_put_contents($wq, "analyze\t/a/Photos\t100\nanalyze\t/a/Photos\t200\nanalyze\t/a/Photos\t300\nanalyze\t/a/Parks\t150\ncopy\t/x\t1\n"); @unlink($ws);
file_put_contents($wh, "2026-01-01 10:00\tanalysed\t/a/Photos\t9\t0\t0\tasked=300\n2026-01-01 11:00\tanalysed\t/a/Parks\t9\t0\t0\tasked=150\n");
$none = describe_waiting();
file_put_contents($wh, "2026-01-01 10:00\tanalysed\t/a/Photos\t9\t0\t0\tasked=200\n");
$two = describe_waiting();
file_put_contents($ws, "ts\t" . time() . "\nphase\tidle\nnote\tnothing to describe\n"); $idle = describe_waiting();
file_put_contents($ws, "ts\t" . time() . "\nphase\tdescribing\n"); $busy = describe_waiting();
check($none === 0 && $two === 2 && $idle === 0 && $busy === 2,
      "folders waiting to be described: one asked for three times and described for the last waits no more; an older run or none does; a helper that has looked and found nothing ends it ($none, $two, $idle, $busy)");
foreach ([[$wq, $keepQ], [$wh, $keepH], [$ws, $keepS]] as [$f, $was]) { if ($was === false) @unlink($f); else file_put_contents($f, $was); }

// 0.18.19: a person's page: their groups (the one named, then the joined), the groups that may be them, and one group out
$door(['action' => 'name', 'gid' => 2, 'name' => 'Ana Ruiz']);
$pg = $door([], ['person' => 2]);
check(($pg['person']['name'] ?? '') === 'Ana Ruiz' && $pg['total'] === 2 && array_column($pg['sections'], 'gid') === [0, 2] && $pg['sections'][0]['first'] && !$pg['sections'][1]['auto']
      && count($pg['sections'][1]['faces_shown']) >= 1 && array_column($pg['maybe'], 'gid') === [4] && isset($door([], ['person' => 4])['error']),
      'a person\'s page: the group that was named, each group joined to it, and the groups that may be them too; nobody unnamed has one');
$u = $door(['action' => 'unjoin', 'gid' => 2]); $pg = $door([], ['person' => 0]);
check(!empty($u['ok']) && str_starts_with($u['said'], 'Taken out of Ana Ruiz') && $u['undo'] === ['action' => 'name', 'gid' => 2, 'name' => 'Ana Ruiz'] && $pg['total'] === 1
      && !in_array(2, array_column($pg['maybe'], 'gid'), true) && isset($door(['action' => 'unjoin', 'gid' => 2])['error']),
      'Remove group on a person\'s page: the group is on its own again, is not offered for them again, and can be undone');

// 0.18.22: a group the face finder was unsure of is listed last among the unnamed, and marked
db()->exec('UPDATE face_seen SET score = 0.95'); $ord = array_column($door()['groups'], 'gid');
db()->exec('UPDATE face_seen SET score = 0.86 WHERE eg = ' . $ord[0]); $after = $door()['groups'];
check(count($ord) >= 2 && array_column($after, 'gid') === array_merge(array_slice($ord, 1), [$ord[0]]) && end($after)['unclear'] === true && $after[0]['unclear'] === false,
      'a group of faces the finder was unsure of goes to the end of the unnamed list, marked; the rest keep their order');
db()->exec('UPDATE face_seen SET score = 0.95');

// 0.18.18: a drive's card says how far its photos' faces are read, from what the helper says is left
$none = people_photos_left('/Volumes/A/Gallery');
$groups['photos_left'] = ['/Volumes/A/Gallery' => 5, '/Volumes/A/VIDEOS' => 2, '/Volumes/T7/DRONE' => 1];
file_put_contents(analysis_local_dir() . '/_faces/groups', json_encode($groups)); touch(analysis_local_dir() . '/_faces/groups', time() + 360); clearstatcache();
check($none === null && people_photos_left('/Volumes/A/Gallery') === 5 && people_photos_left('/Volumes/T7') === 1 && people_photos_left('/Volumes/B') === 0,
      'how many photos of a drive still wait for their faces: nothing said by an older helper, else counted under the drive\'s folder');

// ── a folder of photos (0.17.0): read where it is, on the Describe list by itself, its still images counted ──
require_once web_dir() . '/db/prepare.php';
$gal = sys_get_temp_dir() . '/rushes-gallery-' . bin2hex(random_bytes(4)); mkdir("$gal/Events", 0777, true);
$st = settings(); $st['sources'][] = ['label' => 'Gallery', 'path' => $gal, 'how' => 'in_place', 'photos' => true];
save_settings($st); settings(true);
$gd = ['source' => $gal, 'name' => 'Gallery', 'id' => 'VID', 'path' => $gal, 'connected' => true, 'seen' => time(), 'rel' => 'Gallery', 'photos' => true];
file_put_contents(web_dir() . '/drives.json', json_encode([$gd]));
check(photo_roots() === [$gal] && in_photo_root("$gal/Events/a.jpg") && !in_photo_root("{$gal}2/a.jpg") && !in_photo_root(archive_dir() . '/a.jpg'),
      'a folder of photos is known where it is, and nothing beside it is taken for it');
check(drive_key($gd) === 'VID-' . substr(sha1('Gallery'), 0, 8) && drive_key(['rel' => 'x'] + $gd) !== drive_key($gd) && drive_key(['photos' => false] + $gd) === 'VID',
      'two folders of photos on one volume keep two lists; a whole drive keeps the key it had');
check(drive_key(['id' => 'dev-111'] + $gd) === drive_key(['id' => 'dev-999'] + $gd) && !str_contains(drive_key(['id' => 'dev-111'] + $gd), 'dev-') && drive_key(['id' => 'dev-1', 'source' => '/a']) === sha1('/a'),
      'a share has no ID of its own: its key is its place in Setup, the same at every mount (0.17.2)');
check(prepare_photos() === [], 'not listed yet: nothing is asked of Describe');
@mkdir(web_dir() . '/drives'); $gl = web_dir() . '/drives/' . drive_key($gd) . '.tsv'; file_put_contents($gl, "1\t$gal/Events/a.jpg\n"); touch($gl, time() - 50); clearstatcache();
check(prepare_photos() === [$gal] && isset(prepare_list()[$gal]) && isset(prepare_nopreview()[$gal]) && prepare_photos() === [],
      'once listed it is on the Describe list by itself, read from its originals, and asked for once');
$pl = prepare_list(); $pl[$gal] = time() - 40; prepare_save($pl); touch($gl, time() - 10); clearstatcache();
check(prepare_photos() === [$gal] && prepare_list()[$gal] >= time() - 2 && prepare_photos() === [],
      'the nightly look found its list changed: it is asked for again, so the new photos are described');
foreach (["$gal/Events/a.jpg" => 'image', "$gal/Events/b.PNG" => 'image', "$gal/Events/c.mp4" => 'video', archive_dir() . '/zz-photos/d.jpg' => 'image'] as $fpth => $k) {
    $ins = db()->prepare('INSERT OR REPLACE INTO files (path, name, ext, kind, bytes, seen_at) VALUES (?, ?, ?, ?, 2000000, ?)');
    foreach ([$fpth, basename($fpth), strtolower(pathinfo($fpth, PATHINFO_EXTENSION)), $k, time()] as $i => $v) $ins->bindValue($i + 1, $v);
    $ins->execute();
}
$pp = prepare_plan($gal, true, false); $pa = prepare_plan('zz-photos', true, false);
check($pp['media'] === 3 && $pp['videos'] === 1 && $pa['media'] === 0, 'its still images are counted among what is described; the archive\'s are not');
$stp = json_decode((string)shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('$_SERVER["REMOTE_ADDR"] = "127.0.0.1"; $_SERVER["REQUEST_METHOD"] = "GET"; include ' . var_export(web_dir() . '/db/state.php', true) . ';') . ' 2>&1'), true);   // state.php is a page: once per process
$card = array_values(array_filter($stp['drives_in'] ?? [], fn($x) => ($x['kind'] ?? '') === 'photos'))[0] ?? [];
check(($card['name'] ?? '') === 'Gallery' && ($card['path'] ?? '') === $gal && !empty($card['photos']) && in_array('In Search', $card['roles'] ?? [], true) && ($card['root'] ?? '') === $gal && ($card['files'] ?? 0) >= 3,
      'a folder of photos has its own card on Overview, with what Search holds of it');
// its nightly look alone: a photo gone from the folder leaves Search, a file copied into the archive since the last
// whole walk stays, and "Search updated" keeps the date of that walk
$W = web_dir(); $A0 = rtrim(archive_dir(), '/'); $n0 = fn(string $p) => (int)db()->querySingle("SELECT COUNT(*) FROM files WHERE path = '" . SQLite3::escapeString($p) . "'");
file_put_contents("$W/manifest.tsv", "5\t$A0/zz-sync/old.mov\n7\t$gal/Events/a.jpg\n8\t$gal/Events/gone.jpg\n"); file_put_contents("$W/manifest-started.txt", (string)(time() - 500)); @unlink("$W/manifest-only.txt");
touch("$W/manifest.tsv", time() + 20); clearstatcache(); sync_search();
$ins = db()->prepare('INSERT OR REPLACE INTO files (path, name, ext, kind, bytes, seen_at) VALUES (?, ?, ?, ?, 9, ?)');
foreach (["$A0/zz-sync/copied-in.mov", 'copied-in.mov', 'mov', 'video', time()] as $i => $v) $ins->bindValue($i + 1, $v); $ins->execute();
check($n0("$gal/Events/gone.jpg") === 1, 'a folder of photos is in Search\'s catalogue with the archive');
$was = meta_get('imported_at', '0'); sleep(1);
file_put_contents("$W/manifest.tsv", "5\t$A0/zz-sync/old.mov\n7\t$gal/Events/a.jpg\n9\t$gal/Events/new.jpg\n"); file_put_contents("$W/manifest-only.txt", "$gal\n");
touch("$W/manifest.tsv", time() + 40); clearstatcache(); $sr = sync_search();
check(($sr['state'] ?? '') !== 'failed' && $n0("$gal/Events/new.jpg") === 1 && $n0("$gal/Events/gone.jpg") === 0 && $n0("$gal/Events/a.jpg") === 1
      && $n0("$A0/zz-sync/copied-in.mov") === 1 && $n0("$A0/zz-sync/old.mov") === 1 && meta_get('imported_at', '0') === $was,
      'one folder looked at again: its new photos are in Search, its deleted ones leave, the rest of the catalogue stands');
@unlink("$W/manifest-only.txt");
$done = true;
echo "Server tests complete. Fixture: $root\n";
