<?php
// label.php — a person says what files, or a whole folder, are (Search → right-click → This is…). 0.18.0.
// Their word comes before every rule of labels.php and is never changed by Rushes; "let Rushes decide" takes it
// back. Only someone signed in to Manage: it changes what everyone finds under Deliverables or Camera footage.
//   POST paths=<JSON list of files, or one folder> label=<deliverable|camera|made_here|stock|''> [dir=1]
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/labels.php';
require_once __DIR__ . '/activity.php';
header('Content-Type: application/json');
header('Cache-Control: no-store');
$out = function (int $code, array $a) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(405, ['error' => 'POST only.']);
if (!signed_in()) $out(403, ['error' => 'Sign in to Manage first: this changes what everyone finds.']);
$label = (string)($_POST['label'] ?? '');
if ($label !== '' && !isset(LABEL_SAID[$label])) $out(400, ['error' => 'Not something a file can be said to be.']);
$paths = json_decode((string)($_POST['paths'] ?? ''), true);
if (!is_array($paths) || !$paths || count($paths) > 2000) $out(400, ['error' => 'Which files? (2,000 at most at a time.)']);
$dir = !empty($_POST['dir']);
if ($dir && count($paths) !== 1) $out(400, ['error' => 'One folder at a time.']);
$said = labels_say($paths, $label, $dir);
if ($said === '') $out(400, ['error' => 'Those are not files in Rushes.']);
activity_add('changed', $said);
$out(200, ['ok' => true, 'said' => $said]);
