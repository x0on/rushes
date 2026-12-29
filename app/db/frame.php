<?php
// frame.php?p=<file in the archive> — one small picture of a video (or a photo), made the first time it is asked for.
// For File in (0.18.30): a folder that waits to be filed has no previews and no descriptions, and a name alone does
// not say what is in it. Two seconds in, 320 wide, kept in Rushes' own folder; the file itself is only read.
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/schema.php';
$no = function (int $c) { http_response_code($c); exit; };
if (!may_act()) $no(403);
if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
$rel = (string)($_GET['p'] ?? ''); $path = rtrim(archive_dir(), '/') . '/' . $rel;
if ($rel === '' || str_contains("/$rel/", '/../')) $no(400);
$q = db()->prepare("SELECT bytes FROM files WHERE path = ? AND kind IN ('video', 'image')"); $q->bindValue(1, $path);
if (!($x = $q->execute()->fetchArray(SQLITE3_NUM))) $no(404);                       // only what the catalogue knows
$dir = web_dir() . '/frames'; $jpg = "$dir/" . md5("$rel\t$x[0]") . '.jpg';
if (!is_file($jpg)) {
    $ff = '';                                                                       // where the runner looks for it (runner.py ffmpeg())
    foreach ([getenv('HOME') . '/archive-pilot/ai/bin', '/opt/homebrew/bin', '/usr/local/bin', '/usr/bin'] as $d) if (is_executable("$d/ffmpeg")) { $ff = "$d/ffmpeg"; break; }
    if ($ff === '' || !is_file($path)) $no(404);
    if (!is_dir($dir)) @mkdir($dir, 0777, true);
    $tmp = "$jpg." . getmypid() . '.jpg';
    foreach (['2', '0'] as $at) {                                                   // a clip shorter than that: its first picture
        $p = proc_open([$ff, '-v', 'error', '-nostdin', '-y', '-ss', $at, '-i', $path, '-frames:v', '1', '-vf', 'scale=320:-2', '-q:v', '5', $tmp],
                       [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $_);
        // a share that has stopped answering holds nothing up: 12 seconds, then no picture
        for ($t = microtime(true); $p && proc_get_status($p)['running']; usleep(50000)) if (microtime(true) - $t > 12) { proc_terminate($p, 9); $no(504); }
        if (is_file($tmp) && filesize($tmp) > 0) { rename($tmp, $jpg); break; }
    }
    if (!is_file($jpg)) { @unlink($tmp); $no(404); }
}
header('Content-Type: image/jpeg'); header('Cache-Control: private, max-age=86400'); readfile($jpg);
