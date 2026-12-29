<?php
// state.php — everything the admin page needs, in one answer.
//
// The old page made you go and look: seven panels, each holding one feature,
// none of them saying whether you needed it. This works out what is TRUE about
// the archive and returns the conditions that want attention. The page then
// has nothing to decide — it renders what this says.
//
// A condition appears only when it applies. No conditions is itself an answer.

require_once __DIR__ . '/transfers.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/drive.php';
db_init();
$transfer = transfer_summary(transfer_current());
// An unfinished transfer tells its own story (its card says blocked, stopped,
// interrupted); a finished one must not hide what happens after it.
$transferOpen = $transfer && $transfer['phase'] !== 'done';
header('Content-Type: application/json');

$WEB = web_dir();
$now = time();
$c = [];        // conditions
$mtime = fn(string $f) => file_exists("$WEB/$f") ? filemtime("$WEB/$f") : 0;
$ago = function (int $t) use ($now): string {
    if (!$t) return 'never';
    $s = $now - $t;
    if ($s < 90)     return 'just now';
    if ($s < 5400)   return round($s / 60) . ' minutes ago';
    if ($s < 172800) return round($s / 3600) . ' hours ago';
    return round($s / 86400) . ' days ago';
};

// ── the archive, in a line ────────────────────────────────────────────────
$files = (int)meta_get('files_imported', '0');
$imported = (int)meta_get('imported_at', '0');
// The totals change only when the catalogue (or the cache rules) do: worked out
// once then, not on every look. Adding up a million rows each time made every
// page that asks this wait, and a busy archive (a disk rebuilding) made it time out.
$sweep = array_map('cache_sql', cache_groups('sweep'));
$roots = catalogue_roots();
$for = $imported . ':' . $files . ':' . md5(implode('|', $sweep) . '#' . implode('|', $roots));
$tot = json_decode((string)meta_get('totals', ''), true);
if (!is_array($tot) || ($tot['for'] ?? '') !== $for) {
    $j = $sweep ? db()->querySingle("SELECT COUNT(*) n, COALESCE(SUM(bytes),0) b FROM files WHERE " . implode(' OR ', $sweep), true) : null;
    $tot = ['for' => $for, 'bytes' => $files ? (int)db()->querySingle('SELECT COALESCE(SUM(bytes),0) FROM files') : 0,
            'junk' => ['n' => (int)($j['n'] ?? 0), 'b' => (int)($j['b'] ?? 0)], 'roots' => []];
    // how much of Search is on each drive (Overview → Drives): the archive, and each drive kept where it is
    foreach ($roots as $r) {
        $pre = rtrim($r, '/') . '/'; $L = strlen($pre);
        $x = $files ? db()->querySingle("SELECT COUNT(*) n, COALESCE(SUM(bytes),0) b FROM files WHERE substr(path, 1, $L) = '" . SQLite3::escapeString($pre) . "'", true) : null;
        $tot['roots'][rtrim($r, '/')] = [(int)($x['n'] ?? 0), (int)($x['b'] ?? 0)];
    }
    meta_set('totals', json_encode($tot, JSON_INVALID_UTF8_SUBSTITUTE));
}
$bytes = $tot['bytes'];

$disk = ['used' => 0, 'free' => 0, 'pct' => 0];
if (is_readable("$WEB/disk.txt")) {
    $f = preg_split('/\s+/', trim(file_get_contents("$WEB/disk.txt")));
    if (count($f) >= 5) $disk = ['used' => (int)$f[2] * 1024, 'free' => (int)$f[3] * 1024,
                                 'pct' => (int)$f[4]];
}

// ── is anything running? ──────────────────────────────────────────────────
$status = is_readable("$WEB/job-status.txt") ? trim(file_get_contents("$WEB/job-status.txt")) : '';
$running = ($status && $status !== 'idle') ? trim(str_replace('running:', '', $status)) : null;
$alive = (int)@file_get_contents("$WEB/runner-alive.txt");
$runner_ok = $alive && ($now - $alive) < limit('runner_silent_seconds', 180);

// progress, if the running job reports any
$progress = null;
if ($running && is_readable("$WEB/job.log")) {
    $tail = @file_get_contents("$WEB/job.log", false, null, max(0, filesize("$WEB/job.log") - 8000));
    // only what this job said: after its header (a ===… line), never an older job's 100%
    if (($h = strrpos($tail, str_repeat('=', 62))) !== false) $tail = substr($tail, $h);
    // (while the archive is read again after a job, the job's own count is over: only the listing is said)
    if (!is_file("$WEB/job-reading.txt") && preg_match_all('/progress: (\d+) of (\d+) \((\d+)%\)/', $tail, $m))
        $progress = ['done' => (int)end($m[1]), 'total' => (int)end($m[2]), 'pct' => (int)end($m[3])];
    elseif (preg_match_all('/listing: (.+?) · ([\d,]+) files so far/', $tail, $m))
        $progress = ['pct' => null, 'said' => end($m[1]) . ' · ' . end($m[2]) . ' files so far'];
    // waiting its turn while the helper uses the disk (runner.py make_way): said, never a number that stands still
    $w = strrpos($tail, 'waiting while copying uses the disk'); $d = strrpos($tail, 'the copy is done: carrying on');
    $last = max((int)strrpos($tail, 'progress: '), (int)strrpos($tail, 'listing: '));
    if ($w !== false && ($d === false || $d < $w) && $w > $last)
        $progress = ['pct' => null, 'said' => 'paused while the helper uses the disk, it carries on by itself' . (!empty($progress['said']) ? ' · ' . $progress['said'] : (isset($progress['done']) ? ' · ' . $progress['done'] . ' of ' . $progress['total'] : ''))];
}
// What is running, in words (the top bar, Activity): never a job's internal name
$JOB_WORDS = [
    'reindex' => 'Listing the files', 'manifest' => 'Listing the files', 'import' => 'Updating search',
    'find' => 'Finding duplicates', 'scan' => 'Finding duplicates', 'plan' => 'Planning which copies go',
    'apply' => 'Removing duplicate copies', 'undo' => 'Putting copies back', 'verify' => 'Checking removed copies',
    'empty' => 'Deleting Recently Removed', 'holding' => 'Measuring Recently Removed', 'df' => 'Measuring free space',
    'cacheclean' => 'Moving cache files aside', 'cache-undo' => 'Putting cache files back', 'bring-out' => 'Taking a folder that was brought in off its drive', 'bring-back' => 'Putting files back on their drive',
    'proxy-plan' => 'Counting videos without previews', 'proxy-build' => 'Making previews', 'proxy-remake' => 'Making previews again',
    'proxy-stop' => 'Stopping previews', 'proxy-test' => 'Testing preview quality', 'gpu-test' => 'Testing the video chip',
    'organize-undo' => 'Undoing the old layout', 'rescue-scan' => 'Looking for broken files', 'rescue-apply' => 'Rescuing broken files', 'reset-breaker' => 'Trying the archive again',
];
$jobWords = fn(string $j) => $JOB_WORDS[$j] ?? ucfirst(str_replace('-', ' ', $j));
$running_said = $running === null ? null : $jobWords($running);
// the job itself is over and the archive is being read again (runner.py refresh()): said as that, not as "Moving…"
$rereading = $running !== null && is_file("$WEB/job-reading.txt");
if ($rereading) $running_said = 'Reading the archive again, after ' . lcfirst($running_said);

$mac = [];
foreach (@file("$WEB/ingest-status.tsv") ?: [] as $l) {
    $f = explode("\t", rtrim($l, "\n"));
    if (count($f) >= 2) $mac[$f[0]] = $f[1];
}
// 'ts' is seconds, and means the same everywhere. 'at' is the helper's own
// wall-clock time, which this machine reads in ITS time zone — twelve hours
// out on a NAS left on factory settings. Only helpers from before 'ts' lack it.
$mac_at   = isset($mac['ts']) ? (int)$mac['ts'] : (isset($mac['at']) ? strtotime($mac['at']) : 0);
$mac_stale = $mac_at && ($now - $mac_at) > limit('copy_stalled_seconds', 900);

// ── the conditions ────────────────────────────────────────────────────────
// Each is: is it true, what does it mean in plain words, what is the one
// button. Ordered by how much it matters, not by which panel it came from.

// The source going away is the failure that cost a whole weekend in September:
// the Mac kept saying "not mounted, skipping" into a terminal nobody was
// watching, and this page sat there looking content.
if (!$transferOpen && ($mac['phase'] ?? '') === 'blocked') {
    // a tile: the headline number, and the tile itself is the button
    $c[] = ['level' => 'bad',
        'tile' => ['lab' => 'Copying stopped', 'big' => 'Source gone',
                   'sub' => 'waiting for it to come back'],
        'title' => 'The helper machine cannot see the footage any more',
        'body' => 'Copying stopped ' . $ago($mac_at) . '. ' . ($mac['note'] ?? '')
                . ' Re-mount it and copying carries on by itself. '
                . 'Nothing is lost — a part-copied folder picks up where it stopped.',
        'act' => null];
} elseif (!$transferOpen && ($mac['phase'] ?? '') === 'copying' && $mac_stale) {
    $done_n = (int)($mac['copied'] ?? 0); $of = (int)($mac['of'] ?? 0);
    $c[] = ['level' => 'bad',
        'tile' => ['lab' => 'Needs you', 'big' => 'A copy stopped',
                   'sub' => basename($mac['source'] ?? 'a folder')],
        'title' => 'A copy stopped part-way',
        'body' => basename($mac['source'] ?? 'A folder') . ' reached '
                . number_format($done_n) . ($of ? ' of ' . number_format($of) : '')
                . ' files, then went quiet ' . $ago($mac_at) . '. Those files are on the archive, '
                . 'but the folder was never marked done. Queue it again — everything already '
                . 'here is skipped, so only the remainder copies.',
        'act' => null, 'help' => 'Is the watcher still running on the Mac?'];
}

// The NAS's own disks (raid.txt, written by the runner from /proc/mdstat each
// minute): a RAID rebuilding, or one missing a disk, is said at the top.
if (($rc = raid_said((string)@file_get_contents("$WEB/raid.txt"))) && $now - (int)@filemtime("$WEB/raid.txt") < 600) $c[] = $rc;
// On a Mac the archive is a drive that can be unplugged: said first, plainly. Rushes itself
// (these pages, the catalogue) lives on the Mac, so Search keeps working from the last list.
if (on_mac() && !is_dir(archive_dir()))
    $c[] = ['level' => 'bad', 'title' => basename(archive_dir()) . ' is not plugged in',
        'body' => 'It is the archive. Search still works from its last list, and its files say they need it plugged in. '
            . 'Copying, tidying, duplicates and checks wait, and nothing is lost: plug it in and everything carries on by itself.',
        'act' => null, 'help' => null];
$stopped = file_exists("$WEB/STOP");
if ($stopped) {
    $c[] = ['level' => 'warn', 'title' => on_mac() ? 'Rushes\' minute\'s work is stopped' : 'The runner is stopped',
        'body' => 'Nothing runs ' . (on_mac() ? 'on this Mac' : 'on the server') . ' by itself, and nothing asked for here runs, until you press Start '
                  . '(What runs by itself, below). Rushes\' pages and search still answer.',
        'act' => null, 'help' => null];
} elseif (!$runner_ok && on_mac()) {
    // On a Mac the minute's work is inside the Rushes app (runner.py), started with it
    $c[] = ['level' => 'bad', 'title' => 'The Rushes app is not doing its minute\'s work',
        'body' => 'Search updates, file lists and the jobs asked for here happen inside the Rushes app on this Mac. It has been silent for '
                  . ($alive ? round(($now - $alive) / 60) . ' minutes' : 'as long as this page can tell')
                  . '. Open the Rushes app and check that Run in the background is on; its log (Show the log) says what stopped it.',
        'act' => null, 'help' => null];
} elseif (!$runner_ok) {
    $c[] = ['level' => 'bad', 'title' => 'The NAS is not picking up jobs',
        'body' => 'Nothing queued here will run. The scheduled task that does the work has been silent for '
                  . ($alive ? round(($now - $alive) / 60) . ' minutes' : 'as long as this page can tell') . '.',
        'act' => null, 'help' => 'Check it with: crontab -l | grep runner'];
}

// Two lines, both in free space rather than percent, because free space is what
// actually runs out. 5 TB is where ingest.py stops copying (FLOOR_GB); 8 TB is
// far enough above it to give about a day's warning at the speed this link runs.
$FLOOR = limit('disk_stop_free');
$WARN  = limit('disk_warn_free');
$arch_away = on_mac() && !is_dir(archive_dir());          // its free space is from before it went: not said
if (!$arch_away && $disk['free'] && $disk['free'] < $FLOOR) {
    $c[] = ['level' => 'bad', 'title' => 'The archive is full enough to stop copying',
        'body' => sprintf('%s free, %d%% used. Bringing footage over has stopped by itself '
                        . 'and will start again once there is room. Nothing was lost.',
                  tb($disk['free']), $disk['pct']), 'act' => null];
} elseif (!$arch_away && $disk['free'] && $disk['free'] < $WARN) {
    $c[] = ['level' => 'warn', 'title' => 'Running low on space',
        'body' => sprintf('%s free, %d%% used. Copying stops on its own at %s free, '
                        . 'which at this link speed is about a day away.',
                  tb($disk['free']), $disk['pct'], tb($FLOOR)), 'act' => null];
}

// Routine indexing belongs to the runner, not to the person using Search.
$sync = meta_get('search_sync_state', 'current');
$manifest = $mtime('manifest.tsv');
$pendingSearch = $manifest > (int)meta_get('source_written', '0');
$searchAt = max($imported, (int)meta_get('search_updated_at', '0'));
if ($sync === 'retrying' && (int)meta_get('search_sync_failures', '0') >= 3) {
    $c[] = ['level' => 'warn', 'title' => 'Search needs a check',
        'body' => 'Several automatic updates could not finish. Existing results are still available. Check the job log in Activity; automatic retries will continue.',
        'act' => null];
} elseif ($sync === 'retrying') {
    $c[] = ['level' => 'info', 'title' => 'Search will update again automatically',
        'body' => 'The last update could not finish. Your existing search results are still available; Rushes will retry.',
        'act' => null];
} elseif ($pendingSearch) {
    $c[] = ['level' => 'info', 'title' => $sync === 'updating' ? 'Updating search' : 'Search update queued',
        'body' => 'Rushes is catching up with the latest file information. You can keep using the archive.',
        'act' => null];
} elseif (!$files) {
    $c[] = ['level' => 'info', 'title' => 'Ready to index your archive',
        'body' => 'Build the first file list to get started. After that, Rushes keeps search updated automatically.',
        'act' => ['manifest', 'Build the first file list']];
}

// regenerable junk sitting in the archive (counted with the totals, above)
$junk = $tot['junk'];
if ($junk && $junk['n'] > limit('cache_min_files', 100)) {
    $c[] = ['level' => 'info',
        'tile' => ['lab' => 'Rebuildable cache', 'big' => tb($junk['b']),
                   'sub' => number_format($junk['n']) . ' files'],
        // ponytail: tile only, no card: the tile already says it and links to Cache
        'act' => ['cachejunk', 'Look at them']];
}

// Recently Removed (the archive's): what Remove put out of the way, waiting for Delete All
$hold = (int)@file_get_contents("$WEB/holding-kb.txt") * 1024;
if ($hold > limit('holding_min_bytes', 1073741824)) {
    $verdict = null;
    // read once per new check (the file is large), then remembered
    $vm = (int)@filemtime("$WEB/verify-result.tsv");
    $vc = json_decode((string)meta_get('verify_verdict', ''), true);
    if (is_array($vc) && ($vc['at'] ?? -1) === $vm) $verdict = $vc['verdict'];
    elseif ($vm && ($fh = @fopen("$WEB/verify-result.tsv", 'r'))) {
        while (($l = fgets($fh)) !== false) if (str_starts_with($l, 'VERDICT')) $verdict = trim(explode("\t", $l)[1] ?? '');
        fclose($fh);
        meta_set('verify_verdict', json_encode(['at' => $vm, 'verdict' => $verdict]));
    }
    $c[] = ['level' => $verdict === 'SAFE' ? 'good' : 'info',
        'title' => tb($hold) . ' is in Recently Removed',
        'body' => $verdict === 'SAFE'
            ? 'Checked: every duplicate in there has a surviving twin on the archive. Delete All, in Duplicates or Cache, gives the space back.'
            : 'What Remove took out of the way, nothing deleted yet. Delete All, in Duplicates or Cache, gives the space back; Rushes suggests waiting a week.',
        'act' => $verdict === 'SAFE' ? ['#duplicates', 'Open Duplicates'] : ['verify', 'Check it is safe']];
}

// bringing footage in
$secs = []; $done = 0; $left_b = 0;
if (is_readable("$WEB/ingest-sections.tsv")) {
    $hist = [];
    if (is_readable("$WEB/ingest-history.tsv"))
        foreach (file("$WEB/ingest-history.tsv") as $l) {
            $f = explode("\t", rtrim($l, "\n"));
            if (count($f) >= 5) $hist[$f[2]] = $f[1];
        }
    foreach (file("$WEB/ingest-sections.tsv") as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[0] ?? '') !== 'section' || !str_starts_with($f[1] ?? '', '/')) continue;
        $secs[] = $f[1];
        if (($hist[$f[1]] ?? '') === 'copied' || ($f[4] ?? '') === 'done') $done++;
        else $left_b += (int)($f[3] ?? 0);
    }
    if (!$transferOpen && $secs && $done < count($secs))
        $c[] = ['level' => 'info',
            'tile' => ['lab' => 'Still to bring over', 'big' => (string)(count($secs) - $done),
                       'sub' => 'folders · ' . tb($left_b)],
            'act' => ['#transfers', 'Pick folders'],
            'title' => 'Moving the old server over: ' . $done . ' of ' . count($secs) . ' folders done',
            'body' => tb($left_b) . ' of the source still to look at. Pick the folders below; '
                      . 'they copy on the helper machine, one after another, and report back here.'];
}

$queued = []; $splitting = [];
foreach (@file("$WEB/ingest-queue.tsv") ?: [] as $l) {
    $f = explode("\t", rtrim($l, "\n"));
    if (($f[0] ?? '') === 'copy')      $queued[$f[1]] = true;
    elseif (($f[0] ?? '') === 'list')  $splitting[$f[1]] = true;
}

$sections = [];
$hist2 = [];          // what has been copied, by where it came from (or went, for a card)
if (is_readable("$WEB/ingest-sections.tsv")) {
    if (is_readable("$WEB/ingest-history.tsv"))
        foreach (file("$WEB/ingest-history.tsv") as $l) {
            $f = explode("\t", rtrim($l, "\n"));
            if (count($f) >= 5 && $f[1] === 'copied') $hist2[$f[2]] = $f[0];
        }
    foreach (file("$WEB/ingest-sections.tsv") as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (($f[0] ?? '') !== 'section' || !str_starts_with($f[1] ?? '', '/')) continue;
        $p = $f[1];
        // 'splitting' beats 'queued': if a folder is about to be broken up,
        // that is the thing you are waiting on, not the copy.
        $state = isset($hist2[$p]) || ($f[4] ?? '') === 'done' ? 'done'
               : (isset($splitting[$p]) ? 'splitting'
               : (isset($queued[$p]) ? 'queued' : 'todo'));
        $sections[] = ['path' => $p, 'name' => basename($p),
                       'where' => basename(dirname($p)),
                       'files' => (int)($f[2] ?? 0), 'bytes' => (int)($f[3] ?? 0),
                       'state' => $state, 'when' => $hist2[$p] ?? ''];
    }
}

$latestJob = transfer_latest();
$checkpoints = [];
foreach ($latestJob['items'] ?? [] as $item) $checkpoints[$item['source']] = $item;
foreach ($sections as &$section) {
    $item = $checkpoints[$section['path']] ?? null;
    if ($item && $item['phase'] !== 'removed') $section['state'] = $item['phase'] === 'done' ? 'done' : 'queued';
}
unset($section);

$paths = array_column($sections, 'path');
$sections = array_values(array_filter($sections, function ($s) use ($paths) {
    foreach ($paths as $p) if ($p !== $s['path'] && str_starts_with($p, $s['path'] . '/')) return false;
    return true;
}));

if (!$hist2 && is_readable("$WEB/ingest-history.tsv"))
    foreach (file("$WEB/ingest-history.tsv") as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (count($f) >= 5 && $f[1] === 'copied') $hist2[$f[2]] = $f[0];
    }

// Cards asked for, and whether each has landed. A card is known by where it is
// going, because the same card path comes back every week with a new shoot.
// A landed card also says how many files could not be copied (the helper's
// history note): only with none is it safe to format (ingest.php).
$cardFailed = [];
foreach (@file("$WEB/ingest-history.tsv") ?: [] as $l) {
    $f = explode("\t", rtrim($l, "\n"));
    if (count($f) >= 5 && $f[1] === 'copied')
        $cardFailed[$f[2]] = preg_match('/^(\d+) could not be copied/', $f[6] ?? '', $m) ? (int)$m[1] : 0;
}
$ingests = [];
foreach (@file("$WEB/ingest-queue.tsv") ?: [] as $l) {
    $f = explode("\t", rtrim($l, "\n"));
    if (($f[0] ?? '') !== 'ingest' || count($f) < 3) continue;
    $ingests[] = ['src' => $f[1], 'into' => $f[2], 'name' => basename($f[2]),
                  'state' => isset($hist2[$f[2]]) ? 'done' : 'queued', 'failed' => $cardFailed[$f[2]] ?? 0];
}

// what has landed, one row per folder, newest first — the right-hand column
$landed = [];
if (is_readable("$WEB/ingest-history.tsv")) {
    foreach (array_reverse(file("$WEB/ingest-history.tsv")) as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (count($f) < 6 || $f[1] !== 'copied' || ((int)$f[3] === 0 && (int)$f[4] === 0)) continue;
        if (isset($landed[$f[2]])) continue;                 // a folder lands once
        $landed[$f[2]] = ['name' => basename($f[2]), 'path' => $f[2],
                          'files' => (int)$f[3], 'bytes' => (int)$f[4], 'when' => $f[0]];
    }
}
foreach ($checkpoints as $path => $item) {
    if ($item['phase'] !== 'done') continue;
    $landed[$path] = ['name' => basename($path), 'path' => $path,
        'files' => (int)$item['total_files'], 'bytes' => (int)$item['total_bytes'],
        'when' => date('Y-m-d H:i', (int)$item['updated'])];
}
$landed = array_values($landed);

// where it is coming from and going to. Derived, not configured — the day this
// becomes an app for other people, these two lines are what turn into settings.
$from = $secs ? explode('/', ltrim(dirname($secs[0]), '/'))[1] ?? '' : '';
$to   = settings()['archive']['label'] ?? basename(archive_dir());

// The helper stopped while there is work for it. A background helper comes
// back by itself; one in a Terminal window needs starting again.
// Alive if either of its two reports is recent: the drive report, or its live
// status (a drive that stops answering can hold up the first while copying goes on).
$hvNow = helper_volumes();
if ($transferOpen && !$hvNow['fresh'] && !($mac && !$mac_stale)) {
    $c[] = ['level' => 'bad', 'title' => 'The helper is not running',
        'body' => ($hvNow['how'] === 'service'
            ? 'It runs in the background on ' . helper_name() . ' and restarts by itself within a minute. If it does not come back: is that computer on, awake and logged in?'
            : 'The transfer waits until it is started again: Setup → 04 Helper.')
            . ($hvNow['at'] ? ' Last heard from ' . $ago($hvNow['at']) . '.' : ''),
        'act' => null];
}
// The breaker (runner.sh): VIDEO stopped answering three times in a row, so
// nothing reaches it by itself any more until someone says try again.
if (is_readable("$WEB/video-tripped.txt")) {
    [$tAt, $tWhy] = array_pad(explode("\t", trim((string)file_get_contents("$WEB/video-tripped.txt")), 2), 2, '');
    $c[] = ['level' => 'bad', 'title' => 'Rushes stopped reaching the VIDEO share by itself',
        'body' => $tWhy . ' — ' . $ago((int)$tAt) . '. Nothing is lost and nothing was half-done. Check the archive first '
            . '(Storage & Snapshots should say healthy), then press Try again.', 'act' => ['reset-breaker', 'Try again']];
}
// Private files the web server still hands out (the runner asks it once a day).
$exposed = array_filter(array_map('trim', @file("$WEB/exposed.txt") ?: []));
if ($exposed)
    $c[] = ['level' => 'bad', 'title' => 'Anyone on your network can download ' . implode(', ', $exposed),
        'body' => 'This machine\'s web server ignores the .htaccess file that forbids it. '
            . (array_intersect($exposed, ['rushes.sqlite', 'db-copy.sqlite']) ? 'The database is the whole catalog: every path, description and pull. ' : '')
            . 'Turn on .htaccess in the web server\'s settings, or move the database out of the Web folder: INSTALL.md → Keeping the database private.'];
if (is_readable("$WEB/db-damaged.txt"))
    $c[] = ['level' => 'bad', 'title' => 'The database did not pass its daily check',
        'body' => 'Checked ' . $ago((int)filemtime("$WEB/db-damaged.txt")) . '. It was not copied, so the good copies stay as they are: '
            . 'one per weekday in _rushes/db-copies on VIDEO. Search can be rebuilt from the archive; pulls live only in the database. '
            . 'Ask for help (Rushes Helper → Ask for help) before replacing anything.'];
// A second helper asked for work and was refused (pairing, HOW-IT-WORKS.md → Pairing): named, so nobody wonders.
foreach (helper_refused() as $r)
    $c[] = ['level' => 'warn', 'title' => 'A helper that is not the paired one asked for work',
        'body' => ($r['host'] !== '' ? $r['host'] . ' (' . $r['ip'] . ')' : $r['ip']) . ' — ' . $ago($r['at'])
            . '. It was given nothing. If that Mac should be the helper now: Setup → Pair a helper.'];
// Updated scripts wait for a yes: they run with full rights on this machine.
// Once you said yes, it says what happens next instead of asking again.
if ($sw = scripts_waiting()) {
    $names = implode(', ', array_column($sw, 'name'));
    // each with the start of its fingerprint, so what is installed can be checked
    // against the file you put there (sha256sum, or shasum -a 256 on a Mac)
    $prints = implode(', ', array_map(fn($x) => $x['name'] . ' (' . substr($x['hash'], 0, 12) . '…)', $sw));
    $asked = glob("$WEB/queue/*-scripts.job") ?: [];
    if ($asked) {
        $c[] = ['level' => 'warn', 'title' => 'Installing ' . $names . ' — you said yes ' . $ago(max(array_map('filemtime', $asked))),
            'body' => !$runner_ok ? 'But the runner has not checked in' . ($alive ? ' since ' . $ago($alive) : '') . ', so nothing is being installed. Is its cron entry there?'
                    : ($running ? "The runner is busy with “{$running}” and installs them as soon as that finishes. Nothing to press."
                                : 'The runner installs them at its next turn, within a minute. Nothing to press.'),
            'act' => null];
    } else {
        // the last time it was asked and said no, and why
        $tail = @file_get_contents("$WEB/job.log", false, null, max(0, (int)@filesize("$WEB/job.log") - 4000)) ?: '';
        $why = preg_match_all('/^  refused .*$/m', $tail, $m) ? ' Last try: ' . trim(end($m[0])) . '.' : '';
        $c[] = ['level' => 'warn', 'title' => count($sw) . ' update' . (count($sw) > 1 ? 's are' : ' is') . ' waiting to be installed',
            'body' => $prints . '. Scripts run with full rights on this machine and pages on its web server, so nothing is installed until you say so.' . $why,
            'act' => ['scripts', 'Install ' . (count($sw) > 1 ? 'them' : 'it')]];
    }
}
// The QNAP's scratch space (/tmp) is small and shared with the system.
if (preg_match('/(\d+)%/', (string)@file_get_contents("$WEB/tmp-disk.txt"), $tm) && (int)$tm[1] >= 80)
    $c[] = ['level' => 'warn', 'title' => 'The system scratch space is ' . $tm[1] . '% full',
        'body' => 'That is /tmp on the computer Rushes runs on, not the archive. Rushes does not keep anything there, but the system does; if it fills, odd errors follow.',
        'act' => null];

// How many copies each file has (the helper looks once a week; copies.php).
// Worth a card only when files that had a second copy have lost it.
$copies = json_decode((string)@file_get_contents("$WEB/copies-summary.json"), true) ?: null;
if ($copies && $copies['lost'][0] > 0) {
    $places = implode(', ', array_keys(array_filter($copies['places'] ?? [], fn($p) => $p['there'] < $p['looked'])));
    $c[] = ['level' => 'warn', 'title' => number_format($copies['lost'][0]) . ' files now exist only in the archive',
        'body' => 'Each one was also where it came from (' . ($places ?: 'its source') . '), and on the last look, '
            . date('j M', $copies['at']) . ', it was not there any more or had changed. If those originals were removed on purpose, '
            . 'the archive copy is now the only one: make sure a backup of the archive exists.', 'act' => null];
}

// nothing wrong is worth saying out loud
if (!$c) $c[] = ['level' => 'good', 'title' => 'Everything is in order',
    'body' => 'Search is current, nothing is waiting, no job needs you.', 'act' => null];

// ── what has been done lately, and by whom (activity.php: the same story the Rushes app tells) ──
// Names are people's: only for someone signed in (the helper reads this page too, and needs none of it)
require_once __DIR__ . '/activity.php';
$recent = signed_in() ? activity_list(150) : [];

// the log, so the admin page can show what actually happened
$log = '';
if (is_readable("$WEB/job.log")) {
    $sz = filesize("$WEB/job.log");
    // Older runners wrote the search check's "nothing changed" answer every
    // minute; left in, it fills the view. Removed here, not from the file.
    $log = str_replace('{"state":"current"}', '', (string)@file_get_contents("$WEB/job.log", false, null, max(0, $sz - 200000)));
    $log = substr($log, -14000);
}

function tb(int $b): string {
    return $b >= 1e12 ? number_format($b / 1e12, 2) . ' TB'
         : ($b >= 1e9   ? number_format($b / 1e9, 1) . ' GB'
         : number_format($b / 1e6) . ' MB');
}

// What runs by itself (rule 5 of DEVELOPING.md): each repeating thing, how often, when it
// last did its work, and whether it stopped. Read from files on Web only.
$hv = helper_volumes();
$repeats = [
    [on_mac() ? 'The minute\'s work, inside the Rushes app' : 'The runner on the computer Rushes runs on', 'every minute; does nothing when there is nothing to do'
        . (($ld = explode("\t", trim((string)@file_get_contents("$WEB/load.txt")))) && count($ld) === 3
           ? " · last turn {$ld[2]} s, machine load {$ld[1]} (1, 5, 15 min)" : ''), $alive,
        $stopped ? 'stopped — nothing runs until Start' : ($runner_ok ? 'ok' : 'bad'),
        $stopped ? ['start-runner', 'Start'] : ['stop-runner', 'Stop']],
    [on_mac() ? 'Reaching the archive (' . (settings()['archive']['label'] ?? 'the drive') . ')' : 'Reaching the VIDEO share', 'every minute, never while paused; walked away from after 20 s, stops after three',
        $mtime('disk.txt'), is_readable("$WEB/video-tripped.txt") ? 'stopped — Try again above' : 'ok'],
    // On a Mac, Rushes' pages and code come inside the Rushes app: updated with the app, never from the archive
    ...(on_mac() ? [] : [['Looking for new versions of Rushes itself (in _rushes on VIDEO)', 'only when you press Check now, and once after an install',
        $mtime('waiting.tsv'), is_file("$WEB/survey-now") ? 'starting within a minute' : 'ok', ['check-updates', 'Check now']]]),
    ['Copy of the database', 'once a day, checked first; a week of copies in _rushes/db-copies',
        $mtime('db-copied'), is_readable("$WEB/db-damaged.txt") ? 'stopped — the check failed' : 'ok'],
    // The backup (Manage → Copying), when one is set: every night, or only when asked
    ...(($bk = backup_said()) ? [['The backup onto ' . $bk['drive'], $bk['nightly'] ? 'every night, 10 pm to 7 am, once the copies are done; never deletes' : 'only when you press Back up now',
        $bk['at'], $bk['late'] ? 'late — the last good one was ' . ($bk['days'] === null ? 'never' : $bk['days'] . ' days ago') : 'ok']] : []),
    ['The helper' . (($hv['host'] ?? '') !== '' ? ' on ' . $hv['host'] : ''), 'says what is plugged in every 20 s (less when Rushes does not answer); stops by itself if a share stops answering',
        (int)($hv['at'] ?? 0), ($mac['phase'] ?? '') === 'blocked' && ($mac['source'] ?? '') === '' ? 'stopped — Try again now' : 'ok'],
];
// Overview → Drives. Two kinds: the drives Rushes uses (the archive, drives in Search, the backup's, copies'),
// each with what it does, how much of Search is on it and how full it is; and the rest this Mac sees,
// each with Add to Rushes. Kind and size from the Mac itself (runner.py mounts_said: the list of mounts
// and df), not the helper's figures: Python's own wrap round on a big network share. A size that cannot
// be right (more free than there is) is never shown.
$mj = json_decode((string)@file_get_contents("$WEB/mounts.json"), true);
$mnt = is_array($mj['mounts'] ?? null) ? $mj['mounts'] : [];
$ha = helper_archive(); $dbk = settings()['backup'] ?? []; $cps = settings()['copies'] ?? [];
$inSearch = array_flip(array_map(fn($d) => rtrim((string)$d['path'], '/'), drives_seen()));
$sources = []; foreach (settings()['sources'] ?? [] as $r) $sources[rtrim((string)($r['path'] ?? ''), '/')] = source_in_place($r);
$listing = $progress['said'] ?? '';
$seenSrc = array_column(array_map(fn($d) => [rtrim((string)$d['path'], '/'), (string)$d['source']], drives_seen()), 1, 0);
$drives_in = []; $drives_other = [];
foreach ($hv['vols'] as $dv) {
    $dp = rtrim($dv['path'], '/'); $m = $mnt[$dp] ?? null;
    $dArch = $dv['archive'] || $ha === $dp || str_starts_with($ha . '/', $dp . '/');
    [$tt, $ff] = $m && ($m['total'] ?? 0) > 0 ? [(int)$m['total'], (int)$m['free']] : [(int)$dv['total'], (int)$dv['free']];
    if ($tt <= 0 || $ff < 0 || $ff > $tt) { $tt = 0; $ff = 0; }          // not reported, or not possible: not shown
    $kind = $dArch ? 'archive' : ($dv['card'] ? 'card' : (($m['net'] ?? false) || $dv['net'] ? 'nas' : 'drive'));
    $droles = [];
    if ($dArch) $droles[] = 'The archive';
    if (isset($inSearch[$dp])) $droles[] = 'In Search';
    elseif (isset($sources[$dp]) && !$dArch) $droles[] = $sources[$dp] ? 'In Search' : 'To copy from';   // kept where it is: listed within a minute
    if (($dbk['drive'] ?? '') === $dv['path']) $droles[] = 'Backup goes here';
    foreach ($cps as $job) {
        if (($job['drive'] ?? '') === $dv['path']) $droles[] = 'Copy of ' . ($job['from_name'] ?? 'a drive') . ' goes here';
        if (($job['from'] ?? '') === $dv['path']) $droles[] = 'Copied onto ' . basename((string)($job['drive'] ?? ''));
    }
    $dnow = $listing !== '' && str_starts_with($listing, $dv['name'] . ' · ') ? 'Listing now · ' . substr($listing, strlen($dv['name'] . ' · ')) : '';
    $root = $dArch ? rtrim(archive_dir(), '/') : $dp;
    $one = ['name' => $dv['name'], 'path' => $dv['path'], 'kind' => $kind, 'total' => $tt, 'free' => $ff,
            'roles' => array_values(array_unique($droles)), 'now' => $dnow,
            'files' => $tot['roots'][$root][0] ?? null, 'bytes' => $tot['roots'][$root][1] ?? null];
    // the card's three levels, and the drive's page (db/drive.php): only for what Search covers
    if (isset($tot['roots'][$root])) { $one['root'] = $root; $one['levels'] = drive_levels($root)['total']; $one['source'] = $seenSrc[$root] ?? '';
                                       require_once __DIR__ . '/people.php'; $one['faces_left'] = people_photos_left($root); }      // 0.18.20: on every card, as on a folder of photos'
    // its switch: kept playable and described by itself (prepare.php, prepare_auto), and the folders left out of that
    if (isset($one['levels'])) {
        require_once __DIR__ . '/prepare.php';
        static $autoAll = null; $autoAll ??= prepare_auto(); $au = $autoAll[$dArch ? '' : $root] ?? [];
        $one['auto'] = !empty($au['on']); $one['auto_out'] = array_values((array)($au['out'] ?? []));
    }
    if ($droles && !$dv['card']) $drives_in[] = $one; else $drives_other[] = $one;
}
// A folder of photos (0.17.0) is one folder of a volume, not a volume: its own card, from what the runner saw
foreach (drives_seen() as $pd) {
    if (empty($pd['photos'])) continue;
    $root = rtrim((string)$pd['path'], '/');
    $one = ['name' => (string)$pd['name'], 'path' => $root, 'kind' => 'photos', 'total' => 0, 'free' => 0, 'photos' => true,
            'roles' => array_merge(['Folder of photos', 'In Search'], empty($pd['connected']) ? ['Not connected'] : []),
            'now' => $listing !== '' && str_starts_with($listing, $pd['name'] . ' · ') ? 'Listing now · ' . substr($listing, strlen($pd['name'] . ' · ')) : '',
            'files' => $tot['roots'][$root][0] ?? null, 'bytes' => $tot['roots'][$root][1] ?? null];
    if (isset($tot['roots'][$root])) { $one['root'] = $root; $one['levels'] = drive_levels($root)['total']; $one['source'] = (string)$pd['source']; }
    require_once __DIR__ . '/people.php'; $one['faces_left'] = people_photos_left($root);       // 0.18.18: how far its photos' faces are read
    $drives_in[] = $one;
}
usort($drives_in, fn($a, $b) => [$a['kind'] !== 'archive', $a['name']] <=> [$b['kind'] !== 'archive', $b['name']]);
usort($drives_other, fn($a, $b) => [$a['kind'] === 'card', $a['name']] <=> [$b['kind'] === 'card', $b['name']]);

// JSON_INVALID_UTF8_SUBSTITUTE: one file or drive name that is not valid UTF-8 (a name from an old
// Windows server, say) must not empty the whole answer: json_encode() returns false then, and the page
// said only "not answering"
// ── what is happening now: ONE list, from every lane ─────────────────────────
// Rushes works in four places at once: its own jobs (job-status), the proxies (proxy-status), the helper's
// copying and checking (ingest-status) and its describing (describe-status), and each can be asked and waiting
// its turn. Every surface (the top bar, Overview, the Activity column, a drive's Health, the menu bar) reads
// this one list, so none can say "nothing running" while another lane works. Each: what, detail, pct, page.
$happening = (function () use ($WEB, $running, $running_said, $progress, $mac, $mac_stale, $jobWords) {
    require_once __DIR__ . '/prepare.php';
    $h = [];
    $one = fn($lane, $what, $detail = '', $pct = null, $page = null, $stop = false) => compact('lane', 'what', 'detail', 'pct', 'page', 'stop');
    // 1. Rushes' own job, and what is asked behind it
    if ($running !== null)
        $h[] = $one('job', $running_said, $progress ? ($progress['said'] ?? ($progress['done'] . ' of ' . $progress['total'])) : '', $progress['pct'] ?? null,
                    str_starts_with($running, 'rescue-') ? '/rescue.php' : null, isset(STOPPABLE[$running]));
    foreach (glob("$WEB/queue/*.job") ?: [] as $j)
        if (preg_match('/^ACTION=(.+)$/m', (string)@file_get_contents($j), $m) && !in_array(trim($m[1]), ['proxy-plan', 'proxy-build'], true))
            $h[] = $one('job', $jobWords(trim($m[1])), $running !== null ? 'starts after ' . strtolower($running_said) : 'starts within a minute');
    // 2. proxies (previews), made on this machine
    $px = proxy_now(); $only = (string)($px['only'] ?? ''); $nm = $only === '' ? 'the archive' : basename($only);
    if (!empty($px['running'])) {
        $st = $px['state'] ?? '';
        $h[] = $st === 'building'
            ? $one('proxies', 'Making previews', $nm . ' · ' . (int)($px['done'] ?? 0) . ' of ' . (int)($px['total'] ?? 0)
                     . ((int)($px['failed'] ?? 0) ? ' · ' . (int)$px['failed'] . ' could not' : '') . (!empty($px['file']) ? ' · now: ' . basename((string)$px['file']) : ''), ($px['total'] ?? 0) ? (int)(100 * (int)$px['done'] / max(1, (int)$px['total'])) : null, '/db/admin.php#describe')
            : $one('proxies', 'Making previews', $nm . ' · ' . ($px['step'] ?? 'getting ready'), null, '/db/admin.php#describe');
    } elseif (($next = trim((string)@file_get_contents("$WEB/proxy-next.txt"))) !== '')
        $h[] = $one('proxies', 'Making previews', basename($next) . ' · starts within a minute', null, '/db/admin.php#describe');
    // 3. describing, on the helper
    $d = describing_now();
    if ($d) $h[] = $one('describe', 'Describing', trim(($d['label'] ?? basename((string)($d['source'] ?? ''))) . (!empty($d['of']) ? ' · ' . (int)($d['n'] ?? 0) . ' of ' . (int)$d['of'] : '')
                     . (!empty($d['file']) ? ' · now: ' . basename((string)$d['file']) : (($d['step'] ?? '') !== '' ? ' · ' . $d['step'] : ''))), !empty($d['of']) ? (int)(100 * (int)($d['n'] ?? 0) / max(1, (int)$d['of'])) : null, '/db/admin.php#describe');
    elseif ((($m = describe_status())['phase'] ?? '') === 'composing')
        $h[] = $one('describe', 'Composition', (string)($m['note'] ?? ''), !empty($m['of']) ? (int)(100 * (int)($m['n'] ?? 0) / max(1, (int)$m['of'])) : null, '/db/admin.php#describe');
    elseif (($m['phase'] ?? '') === 'faces')
        $h[] = $one('describe', 'Finding faces', (string)($m['note'] ?? ''), !empty($m['of']) ? (int)(100 * (int)($m['n'] ?? 0) / max(1, (int)$m['of'])) : null, '/db/admin.php#people');
    elseif (($m['phase'] ?? '') === 'measuring')
        $h[] = $one('describe', ucfirst(preg_replace('/^the /', '', (string)($m['test'] ?? 'the fingerprint test'))), (string)($m['note'] ?? ''), null, '/db/admin.php#describe');
    elseif ($b = describing_blocked())
        $h[] = $one('describe', 'Describing waits', trim(($b['label'] ?? '') . ' · ' . ($b['note'] ?? ''), ' ·'), null, '/db/admin.php#describe');
    else {
        require_once __DIR__ . '/prepare.php';
        $q = describe_waiting();                   // folders asked for and not described for that request yet
        // never "Describing" while it is switched off, or waiting for the night: what it will do, and when
        $c = helper_control(); $hr = (int)date('G'); $day = !empty($c['describe_night']) && $hr >= 7 && $hr < 22;
        $fs = $q . ' folder' . ($q === 1 ? '' : 's') . ' waiting';
        if ($q && !empty($c['describe_paused'])) $h[] = $one('describe', 'Describing is off', $fs . ' · switch Describe footage on, in Overview', null, '/db/admin.php#overview');
        elseif ($q && $day) $h[] = $one('describe', 'Describing waits for the night', $fs . ' · starts at 10 pm', null, '/db/admin.php#describe');
        // not "Describing": nothing is being described at this moment (0.18.26; it said so for days while the helper was idle)
        elseif ($q) $h[] = $one('describe', 'Waiting to describe', $q . ' folder' . ($q === 1 ? '' : 's') . ' with previews ready · next in line for the helper', null, '/db/admin.php#describe');
    }
    // 4. the helper's copying and checking
    $ph = $mac && !$mac_stale ? ($mac['phase'] ?? '') : '';
    $W = ['copying' => 'Copying', 'looking' => 'Looking for new footage', 'tracing' => 'Matching earlier copies', 'tidying' => 'Filing copies in',
          'delivering' => "Taking in an editor's delivery", 'proving' => 'Checking copies (reading only)'];
    if (isset($W[$ph]))
        $h[] = $one('helper', $W[$ph], trim(basename(rtrim((string)($mac['source'] ?? ''), '/')) . (!empty($mac['of']) ? ' · ' . number_format((int)($mac['copied'] ?? 0)) . ' of ' . number_format((int)$mac['of']) : '')),
                    !empty($mac['of']) ? (int)(100 * (int)($mac['copied'] ?? 0) / max(1, (int)$mac['of'])) : null, '/db/admin.php#overview');
    return $h;
})();

echo json_encode([
    'happening' => $happening,
    'drives_in' => $drives_in, 'drives_other' => $drives_other, 'helper_seen' => (int)($hv['at'] ?? 0),
    'in_place' => (settings()['organise']['shape'] ?? '') === 'in_place',
    // the goal of the Describe list (prepare.php, 0.18.26): how far the videos on it are from all playing, and how
    // many folders Rushes has left because nothing more could be made (those need a person). The side menu's mark.
    'goal' => (function () {
        require_once __DIR__ . '/prepare.php';
        $g = ['videos' => 0, 'have' => 0, 'stuck' => 0, 'folders' => 0];
        foreach (prepare_table(false) as $r) {
            if (in_array($r['proxies']['step'], ['skipped', 'gone'], true)) continue;      // described from the originals; moved away
            $g['folders']++; $g['videos'] += (int)$r['plan']['videos']; $g['have'] += min((int)$r['plan']['have'], (int)$r['plan']['videos']);
            if (($r['goal']['state'] ?? '') === 'stuck') $g['stuck']++;
        }
        return $g;
    })(),
    'can_make_archive' => helper_mode() !== 'external', 'can_preview_drives' => can_preview_drives(), 'archive_name' => settings()['archive']['label'] ?? basename(archive_dir()), 'archive_root' => rtrim(archive_dir(), '/'),
    'repeats'  => $repeats,
    'backup'   => backup_said(),
    'transfer' => $transfer,
    'search' => ['state' => $pendingSearch ? ($sync === 'retrying' ? 'retrying' : 'updating') : 'current', 'updated' => $searchAt],
    'archive'  => ['files' => $files, 'bytes' => $bytes,
                   'imported' => $imported, 'imported_ago' => $ago($searchAt)],
    'disk'     => $disk,
    'runner'   => ['ok' => $runner_ok, 'seen' => $alive, 'ago' => $ago($alive), 'stopped' => $stopped],
    // the archive's health, for its page and its bar: each a count, opened where it is fixed
    'health'   => (function () use ($WEB, $tot, $hold) {
        $rows = @file("$WEB/rescue-found.tsv") ?: [];
        return ['broken' => count($rows), 'sure' => count(array_filter($rows, fn($l) => str_ends_with(rtrim($l, "\n"), "\t1"))),
                'looked' => (int)explode("\t", (string)@file_get_contents("$WEB/rescue-looked.txt"))[0],
                'junk' => $tot['junk'], 'hold' => $hold];
    })(),
    'running'  => $running, 'running_said' => $running_said, 'rereading' => $rereading, 'progress' => $progress,
    // Stop in the top bar: offered for jobs that stop between files; 'stopping' once it was pressed
    'can_stop' => $running !== null && isset(STOPPABLE[$running]),
    'stopping' => $running !== null && trim((string)@file_get_contents("$WEB/job-stop.txt")) === $running,
    'running_page' => $running && str_starts_with($running, 'rescue-') ? '/rescue.php' : null,
    // asked from Manage, waiting for the runner's next turn
    'queued'   => array_values(array_filter(array_map(fn($j) => preg_match('/^ACTION=(.+)$/m', (string)@file_get_contents($j), $m) ? trim($m[1]) : '',
                    glob("$WEB/queue/*.job") ?: []))),
    'proxy_test' => is_readable("$WEB/proxy-test.txt") ? ['text' => (string)file_get_contents("$WEB/proxy-test.txt"), 'at' => filemtime("$WEB/proxy-test.txt"),
                     'stills' => array_map('basename', glob("$WEB/proxy-test/*.jpg") ?: [])] : null,
    // the proxy setting in use: height and Mbit/s (chosen after the test; 720p at 4 until then)
    'proxy_setting' => preg_match('/^(720|1080) (4|6|sw)$/', trim((string)@file_get_contents("$WEB/proxy-setting.txt")), $ps) ? [(int)$ps[1], $ps[2]] : [720, '4'],
    'gpu_test' => is_readable("$WEB/gpu-test.txt") ? ['text' => (string)file_get_contents("$WEB/gpu-test.txt"), 'at' => filemtime("$WEB/gpu-test.txt")] : null,
    'conditions' => $c,
    'copies'   => $copies,
    'recent'   => $recent,
    'sections' => $sections,
    'landed'   => $landed,
    'route'    => ['from' => $from, 'to' => $to],
    'log'      => $log,
    'ingests'  => $ingests,
    'volumes'  => (function () {
        // The picker lists without each drive's folder list: Ingest offers
        // drives and cards, and Setup reads the full list itself.
        $h = helper_volumes();
        $h['vols'] = array_map(function ($v) { unset($v['top']); return $v; }, $h['vols']);
        return $h;
    })(),
    'copy'     => $mac ? [
        'phase'  => $mac['phase'] ?? '', 'source' => $mac['source'] ?? '',
        'label'  => $mac['label'] ?? '',
        'copied' => (int)($mac['copied'] ?? 0), 'of' => (int)($mac['of'] ?? 0),
        'failed' => (int)($mac['failed'] ?? 0), 'bytes' => (int)($mac['new_bytes'] ?? 0),
        'note'   => $mac['note'] ?? '', 'ago' => $ago($mac_at), 'stale' => $mac_stale,
        // live detail: how far, how fast, what file — whichever the phase has
        'done_bytes' => (int)($mac['done_bytes'] ?? 0), 'rate' => (int)($mac['rate'] ?? 0),
        'eta'    => ($mac['eta'] ?? '') === '' ? null : (int)$mac['eta'], 'file' => $mac['file'] ?? '',
        'checked' => (int)($mac['checked'] ?? 0), 'new' => (int)($mac['new'] ?? 0),
        'already' => (int)($mac['already'] ?? 0), 'step' => $mac['step'] ?? '',
        'traced' => (int)($mac['traced'] ?? 0), 'untraced' => (int)($mac['untraced'] ?? 0),
        'originals' => (int)($mac['originals'] ?? 0), 'secs' => $mac_at ? $now - $mac_at : null,
        // matching earlier copies: how many folders of originals, and copies to check
        'folders' => (int)($mac['folders'] ?? 0), 'folders_read' => (int)($mac['folders_read'] ?? 0),
        'copies' => (int)($mac['copies'] ?? 0),
        // describing footage: which file of how many, which shot of how many
        'n' => (int)($mac['n'] ?? 0), 'shot' => (int)($mac['shot'] ?? 0), 'shots' => (int)($mac['shots'] ?? 0),
        'per_shot' => $mac['per_shot'] ?? '',
    ] : null,
    // Proxies being made on this machine (proxy.sh writes this as it goes).
    'proxies'  => (function () use ($WEB) {
        $p = [];
        foreach (@file("$WEB/proxy-status.txt") ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $p[$f[0]] = $f[1] ?? ''; }
        // asked from Manage, waiting for the runner's next turn (within a minute)
        foreach (glob("$WEB/queue/*.job") ?: [] as $j)
            if (preg_match('/^ACTION=(proxy-plan|proxy-build)$/m', (string)@file_get_contents($j), $m)) {
                preg_match('/^QUERY=(.*)$/m', (string)@file_get_contents($j), $q);
                $p['asked'] = ['what' => $m[1], 'only' => $q[1] ?? '', 'ago' => time() - filemtime($j)];
            }
        if (!$p) return null;
        require_once __DIR__ . '/prepare.php';
        $p['running'] = proxy_alive();
        $p['ago'] = isset($p['at']) ? time() - (int)$p['at'] : null;
        return $p;
    })(),
    'helper'   => (function () use ($ago, $WEB, $mac, $mac_stale, $mac_at) {
        $hv = helper_volumes(); $ctl = helper_control();
        return [
            'mode'    => helper_mode(),
            'label'   => helper_name(),
            'command' => helper_command(),
            // Alive if it reported its drives lately OR its live status is fresh:
            // a slow network share can hold up the drive report for a while.
            'seen'    => max($hv['at'], $mac_at), 'seen_ago' => $ago(max($hv['at'], $mac_at)), 'fresh' => $hv['fresh'] || ($mac && !$mac_stale),
            // its drive report is late while it works: a drive not answering (said on the page, not hidden)
            'drives_late' => ($hv['at'] && !$hv['fresh'] && $mac && !$mac_stale) || $hv['stuck'] !== '',
            'drive_stuck' => $hv['stuck'],
            'how'     => $hv['how'], 'ver' => $hv['ver'], 'proof' => $hv['proof'],
            // the version on the archive; a helper with another one updates itself
            'current' => (waiting_read() ?? ['helper' => ''])['helper'],
            'paused'  => (bool)$ctl['paused'],
            'no_reconnect' => !empty($ctl['no_reconnect']),
            'describe_paused' => !empty($ctl['describe_paused']),
            'describe_night' => !empty($ctl['describe_night']),
            'check_paused' => !empty($ctl['check_paused']),
            // the describing lane, live: what it is on
            'describe' => (function () use ($WEB) {
                $s = [];
                foreach (@file("$WEB/describe-status.tsv") ?: [] as $l) { $f = explode("\t", rtrim($l, "\n"), 2); $s[$f[0]] = $f[1] ?? ''; }
                // long listening says nothing for minutes; the lane says so the moment it stops (see describing_now)
                return $s && time() - (int)($s['ts'] ?? 0) < (in_array($s['phase'] ?? '', ['analysing', 'installing'], true) ? 1800 : 300) ? $s : null;
            })(),
            'analysis' => $hv['analysis'],          // can it describe footage, and with what
            'builtin' => trim((string)@file_get_contents("$WEB/helper-builtin.txt")),
        ];
    })(),
    'scripts'  => scripts_waiting(),
    'now'      => $now,
    'version'  => rushes_version(),          // a page from an older Rushes sees it changed, and reloads (head.php)
], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
