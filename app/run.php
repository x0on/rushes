<?php
// run.php — Manage asks the runner for a job here. It writes a job file and
// nothing else: no exec(), no file moves, no deletes. runner.sh (root, via
// cron) is what actually does anything, and it checks every field again.
// (analyze.php and helper.php also write job files, for proxies and updates.)
//
// ponytail: shared password in a file, LAN-only. Fine while this lives on the
// office network; put it behind real auth before it is ever reachable outside.

header('Content-Type: application/json');


// find: Find duplicates (which files are the same, then the plan) in one press; empty: Delete All in Recently Removed
$allowed = ['plan', 'apply', 'undo', 'find', 'empty', 'reindex', 'cacheclean', 'df',
            // the old date-based layout: only its undo is left (see organize.sh)
            'organize-undo', 'scan', 'manifest', 'holding',
            'cache-undo', 'bring-out', 'bring-back', 'proxy-plan', 'proxy-build', 'proxy-stop', 'verify', 'gpu-test', 'proxy-test', 'proxy-remake', 'reset-breaker'];

// First: settings, and the check that this came from Rushes itself (config.php).
require_once __DIR__ . '/db/auth.php';

$action    = $_POST['action']    ?? '';
$pass      = $_POST['pass']      ?? '';
$keep_side = $_POST['keep_side'] ?? 'project';
// Recently Removed: where Remove puts copies (on a NAS still its old name, _duplicates: runner.sh)
$HOLD      = on_mac() ? '_Recently Removed' : '_duplicates';
$dest      = $_POST['dest']      ?? archive_dir() . "/$HOLD";
$stills    = ($_POST['stills'] ?? '0') === '1' ? '1' : '0';
$pick      = ($_POST['pick'] ?? '') === '1' ? '1' : '';      // Remove takes only what Duplicates wrote down (dedupe-pick.txt)
$exclude   = preg_replace('/[^A-Za-z0-9 ,_.\/-]/', '', $_POST['exclude'] ?? '');
// letters of any language (Fútbol, Año), digits, and a few marks; the runner checks again
// a drive kept where it is (Setup 01 and 03), for the duplicates jobs: by its place in Setup
$drive     = (string)($_POST['drive'] ?? '');
if ($drive !== '' && !drive_by_source($drive)) $drive = '';
$query     = implode('', array_slice(preg_split('//u', preg_replace('/[^\p{L}\p{N} _.\/&(),+-]/u', '', (string)($_POST['query'] ?? '')), -1, PREG_SPLIT_NO_EMPTY), 0, 200));

// A signed-in admin session is enough; a password in the request also works,
// so a script can still drive this without a browser.
$QUEUE = web_dir() . '/queue';
if (!may_act($pass)) {
    http_response_code(403);
    echo json_encode(['error' => 'not signed in, and no password given']);
    exit;
}

if (!in_array($action, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['error' => 'unknown action']);
    exit;
}

// Delete All is done by the Rushes app's own runner; a NAS's runner.sh does not have it yet
if ($action === 'empty' && !on_mac()) {
    http_response_code(400);
    echo json_encode(['error' => 'Delete All is not on a NAS yet: empty the _duplicates folder in File Station.']);
    exit;
}

if (!in_array($keep_side, ['project', 'card', 'short', 'oldest'], true)) {
    $keep_side = 'project';
}

// destination must stay inside the video share
// (and is one line: a line break in it would write lines of its own into the job, a second ACTION among them)
if (strpos($dest, archive_dir() . '/') !== 0 || strpos($dest, '..') !== false || preg_match('/[\x00-\x1f]/', $dest)) {
    $dest = archive_dir() . "/$HOLD";
}
$dest = rtrim($dest, '/');

if (!is_dir($QUEUE)) { @mkdir($QUEUE, 0777, true); }

// Cache files are moved or put back by one job at a time: a second ask while one runs or waits (a second press, a
// second person) would find the list already used and say "Removed 0" (0.18.1).
if (in_array($action, ['cacheclean', 'cache-undo'], true)) {
    $st = trim((string)@file_get_contents(web_dir() . '/job-status.txt'));
    $busy = in_array($st, ['running: cacheclean', 'running: cache-undo'], true);
    foreach (glob("$QUEUE/*.job") ?: [] as $j) if (preg_match('/^ACTION=cache(clean|-undo)$/m', (string)@file_get_contents($j))) $busy = true;
    if ($busy) { http_response_code(409); echo json_encode(['error' => 'Cache files are already being moved: wait for that to finish.']); exit; }
}

// Which copy of a duplicate is never kept: written for dedupe.sh from
// rules.json and Manage → Duplicates now, so the plan follows what the settings say today.
if (in_array($action, ['plan', 'apply', 'find'], true) && dedupe_rules_write() === null) {
    http_response_code(500);
    echo json_encode(['error' => 'could not write dedupe-rules.tsv — is the web folder writable?']);
    exit;
}

// Who asked: the name this browser was given, so Activity says who removed, recovered or deleted
require_once __DIR__ . '/db/activity.php';
$who = preg_replace('/[\r\n=]+/', ' ', activity_who());
// A NAS's runner.sh knows scan and plan, not find: the two, one after the other
$jobs = $action === 'find' && !on_mac() ? ['scan', 'plan'] : [$action];
foreach ($jobs as $i => $one) {
    $file = $QUEUE . '/' . date('Ymd-His') . "-$i" . substr(md5(uniqid('', true)), 0, 6) . '.job';
    $body = "ACTION=$one\nKEEP_SIDE=$keep_side\nDEST=$dest\nSTILLS=$stills\nEXCLUDE=$exclude\nQUERY=$query\nWHO=$who\n"
          . ($drive !== '' && preg_match('/^[^\r\n=]+$/', $drive) ? "DRIVE=$drive\n" : '')
          . ($pick !== '' && $one === 'apply' ? "PICK=1\n" : '');
    if (@file_put_contents($file, $body) === false) {
        http_response_code(500);
        echo json_encode(['error' => 'could not write job file — is the queue folder in the web folder writable?']);
        exit;
    }
}

// Said in Activity: who asked for what (the jobs that change something, not the looks)
// (Remove, Recover and Delete All are said by the runner when done, with how many: runner.py)
$said = ['organize-undo' => 'Undid the old date-based layout', 'verify' => 'Asked for every copy to be checked',
         'proxy-build' => 'Started making previews', 'proxy-stop' => 'Stopped making previews'][$action] ?? '';
if ($said !== '') activity_add('changed', $said . ($drive !== '' ? ' · on ' . basename($drive) : ''));
echo json_encode(['queued' => $action, 'runs_within' => '60 seconds']);
