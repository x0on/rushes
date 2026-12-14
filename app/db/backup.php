<?php
// Rushes — Media Management Software, by Alejandro Renteria.
// Source available: https://github.com/x0on/rushes
//
// backup.php — Manage → Copying, "Back up": the archive copied onto another drive, once or
// every night (HOW-IT-WORKS.md → Backup). The copy itself is the helper's (ingest.py --backup):
// it only adds and checks, never replaces a different file and never deletes, and lands outside
// the archive and outside search. This file keeps the choice, says how the last run went, and
// hands the helper the run when one is due (backup_line(), read by db/helper.php?queue).
//
//   GET                                           {backup, drives, last, runs, due, archive}
//   POST action=save drive=<path> folder=<name> nightly=0|1    (signed in)
//   POST action=save from=<drive> drive=… folder=… nightly=…   a copy from one drive onto another (copies[])
//   POST action=now [id=]                                      a run now, besides the nightly one
//   POST action=off [id=]                                      no more runs (nothing on any drive changes)
//   POST action=folder path=<a folder on a drive or share>      a folder of photos, read where it is (0.17.0)
//   POST action=look drive=<that folder>                       look at it again now, as every night
//   POST action=connect drive=<a drive or folder in Rushes>    ask macOS to connect its share again, now (0.17.2)
//   POST action=source drive=<path> [how=in_place|copy]        that drive becomes a source (as Setup 03 would): kept where it is, or copied from
//   POST action=make_archive drive=<path> old=read|backup|forget  Overview → that drive becomes the archive
//   POST action=unsource drive=<path>                          Overview → Remove from Rushes (nothing on it changes)
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/activity.php';

const BACKUP_NIGHT = [22, 7];       // ponytail: 10 pm to 7 am, as describing; a setting if anyone needs other hours

function backup_set(): array { return settings()['backup'] ?? []; }

// The copies from one drive onto another (Copy onto another drive): each its own id, from, drive, folder, when
function drive_copies(): array { return array_values(array_filter(settings()['copies'] ?? [], fn($c) => ($c['drive'] ?? '') !== '' && ($c['from'] ?? '') !== '')); }

// Every job: the archive's backup (id "archive", from the archive) and each drive copy
function backup_jobs(): array {
    $b = backup_set();
    return array_merge(($b['drive'] ?? '') !== '' ? [['id' => 'archive', 'from' => helper_archive()] + $b] : [], drive_copies());
}

// Where on the other drive: <drive>/<folder>, as the helper sees it
function backup_into(array $b): string { return rtrim($b['drive'] ?? '', '/') . '/' . ($b['folder'] ?? 'Rushes backup'); }

// The helper's runs, newest first: [when, kind, stamp, into, files, bytes, note]; one job's when $into is given
function backup_runs(int $n = 8, ?string $into = null): array {
    $out = [];
    foreach (array_reverse(@file(web_dir() . '/ingest-history.tsv') ?: []) as $l) {
        $f = explode("\t", rtrim($l, "\n"));
        if (count($f) < 5 || !str_starts_with($f[1], 'backup') && $f[1] !== 'backed-up') continue;
        [$stamp, $at] = array_pad(explode(' ', $f[2], 2), 2, '');
        if ($into !== null && $at !== $into) continue;
        $out[] = ['when' => $f[0], 'kind' => $f[1], 'stamp' => $stamp, 'into' => $at, 'files' => (int)$f[3],
                  'bytes' => (int)$f[4], 'note' => $f[6] ?? ''];
        if (count($out) >= $n) break;
    }
    return $out;
}

// The run of one job due now, if any: one asked for, or tonight's. -> its stamp, or ''
// A drive copy's stamps end in ~<id>, so two jobs on the same night are never taken for one (the helper's done list).
function backup_due(?int $now = null, ?array $job = null): string {
    $b = $job ?? (backup_set() ? ['id' => 'archive'] + backup_set() : []); $now ??= time();
    if (($b['drive'] ?? '') === '') return '';
    $done = [];
    foreach (backup_runs(400, backup_into($b)) as $r) if ($r['kind'] === 'backed-up') $done[$r['stamp']] = true;
    if (($b['asked'] ?? '') !== '' && !isset($done[$b['asked']])) return $b['asked'];
    if (empty($b['nightly'])) return '';
    $h = (int)date('G', $now);
    if ($h >= BACKUP_NIGHT[1] && $h < BACKUP_NIGHT[0]) return '';
    $night = 'night-' . date('Y-m-d', $h < BACKUP_NIGHT[1] ? strtotime('-1 day', $now) : $now)   // the evening it started
           . (($b['id'] ?? 'archive') === 'archive' ? '' : '~' . $b['id']);
    return isset($done[$night]) ? '' : $night;
}

// For the helper's queue: one "backup <from> <into> <stamp>" line per job due, or ''
function backup_line(): string {
    $out = '';
    foreach (backup_jobs() as $j) {
        $s = backup_due(null, $j);
        if ($s !== '' && ($j['from'] ?? '') !== '') $out .= "backup\t{$j['from']}\t" . backup_into($j) . "\t$s\n";
    }
    return $out;
}

// When the last good run was, plainly: the archive's backup (the Overview tile), or one drive copy
function backup_said(?array $job = null): ?array {
    $b = $job ?? (backup_set() ? ['id' => 'archive'] + backup_set() : []);
    if (($b['drive'] ?? '') === '') return null;
    $last = null;
    foreach (backup_runs(400, backup_into($b)) as $r) if ($r['kind'] === 'backed-up') { $last = $r; break; }
    $at = $last ? (int)strtotime($last['when']) : 0;
    $days = $at ? (int)floor((time() - $at) / 86400) : null;
    // late: a nightly one with no good run for two days (or none since it was set, a day and a half ago)
    $late = !empty($b['nightly']) && ($days !== null ? $days >= 2 : time() - (int)($b['since'] ?? 0) > 36 * 3600);
    return ['at' => $at, 'days' => $days, 'late' => $late, 'nightly' => !empty($b['nightly']),
            'drive' => basename($b['drive']), 'note' => $last['note'] ?? '', 'files' => $last['files'] ?? 0, 'bytes' => $last['bytes'] ?? 0];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) return;   // included: the functions only

header('Content-Type: application/json');
header('Cache-Control: no-store');
function bk_said(int $code, array $a) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }
if (!signed_in()) bk_said(403, ['error' => 'sign in first']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'source') {
    // Copy once, From a drive picked on Copying: added to the sources here, so nobody has to go to Setup.
    // Only a drive the helper reported (never a path typed in a browser), never a card (Ingest) or the archive.
    $drive = (string)($_POST['drive'] ?? '');
    $v = array_column(helper_volumes()['vols'], null, 'path')[$drive] ?? null;
    if (!$v) bk_said(400, ['error' => 'That drive is not one the helper can see right now.']);
    if ($v['card']) bk_said(400, ['error' => 'That is a card: cards come in through Ingest.']);
    if ($v['archive'] || str_starts_with(helper_archive() . '/', rtrim($drive, '/') . '/')) bk_said(400, ['error' => 'That is the archive itself.']);
    // how: asked on Overview when it is added: kept where it is (searchable) or a place to copy from;
    // asked again, the drive's answer changes (nothing on it is touched either way)
    $how = in_array($_POST['how'] ?? '', ['in_place', 'copy'], true) ? $_POST['how']
         : ((settings()['organise']['shape'] ?? '') === 'in_place' ? 'in_place' : 'copy');
    $s = settings(); $at = array_search($drive, array_column($s['sources'] ?? [], 'path'), true);
    if ($at !== false && (($s['sources'][$at]['how'] ?? '') === $how)) bk_said(200, ['ok' => true, 'said' => '']);
    if ($at === false) $s['sources'][] = ['label' => $v['name'], 'path' => $drive, 'seen_by' => 'helper', 'how' => $how];
    else $s['sources'][$at]['how'] = $how;
    if (!save_settings($s)) bk_said(500, ['error' => 'Could not save — is the web folder writable?']);
    settings(true);
    if ($how === 'in_place') @file_put_contents(web_dir() . '/queue/' . date('Ymd-His') . '-source.job', "ACTION=reindex\nDRIVES=1\n");
    $said = $how === 'in_place'
        ? 'Added ' . $v['name'] . ' to Rushes, kept where it is: its files are listed now, then found in Search by name'
        : 'Added ' . $v['name'] . ' as a drive to copy into the archive';
    activity_add('changed', $said);
    bk_said(200, ['ok' => true, 'said' => $said]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'folder') {
    // Overview → Add a folder of photos (0.17.0). One folder of a drive or share, read where it is: listed, looked
    // at again every night (people save into it without Rushes), its photos described and their faces found.
    // Nothing is ever written in it. A path typed by someone signed in to Manage, so it is held to a mounted drive
    // or share (/Volumes/…), a folder that is there, and never the archive, a part of it, or a place holding it.
    $p = rtrim(trim((string)($_POST['path'] ?? '')), '/'); $A = rtrim(archive_dir(), '/');
    if (!preg_match('~^/Volumes/[^/]+~', $p) || in_array('..', explode('/', $p), true)) bk_said(400, ['error' => 'Give the folder\'s whole path on a drive or share, like /Volumes/Media/Photo gallery. In Finder: right-click the folder holding ⌥, then Copy as Pathname.']);
    if (!is_dir($p)) bk_said(400, ['error' => 'There is no folder at that path right now (is the share connected?).']);
    if ($p === $A || str_starts_with("$p/", "$A/") || str_starts_with("$A/", "$p/")) bk_said(400, ['error' => 'That is the archive, or holds it, or is inside it: the archive\'s photos are in Search already.']);
    $s = settings();
    foreach ($s['sources'] ?? [] as $r) {
        $q = rtrim((string)($r['path'] ?? ''), '/');
        if ($q !== '' && ($p === $q || str_starts_with("$p/", "$q/") || str_starts_with("$q/", "$p/"))) bk_said(400, ['error' => 'That folder, or a place holding it, is in Rushes already (' . ($r['label'] ?? basename($q)) . ').']);
    }
    $s['sources'][] = ['label' => basename($p), 'path' => $p, 'seen_by' => 'helper', 'how' => 'in_place', 'photos' => true];
    if (!save_settings($s)) bk_said(500, ['error' => 'Could not save — is the web folder writable?']);
    settings(true);
    $said = 'Added the folder ' . basename($p) . ' to Rushes, read where it is: listed within a minute, looked at again every night, its photos described and their faces found';
    activity_add('changed', $said);
    bk_said(200, ['ok' => true, 'said' => $said]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'connect') {
    // "Not connected" on a drive's card (0.17.2): Rushes asks macOS to connect its share again by itself every
    // minute; pressing asks now (runner.py reconnect_drives reads connect-now.txt at its next minute).
    $p = rtrim((string)($_POST['drive'] ?? ''), '/'); $src = null;
    foreach (drives_seen() as $d) if (rtrim((string)$d['path'], '/') === $p || rtrim((string)$d['source'], '/') === $p) $src = $d;
    if (!$src) bk_said(400, ['error' => 'That is not a drive or folder in Rushes.']);
    if (!empty($src['connected'])) bk_said(200, ['ok' => true, 'said' => $src['name'] . ' is connected.']);
    $url = (string)((json_decode((string)@file_get_contents(web_dir() . '/shares.json'), true) ?: [])[(string)$src['source']] ?? '');
    if ($url === '') bk_said(200, ['ok' => true, 'said' => 'Rushes does not know which share ' . $src['name'] . ' is on (it learns it while it is connected). Connect it in Finder: Rushes sees it within a minute.']);
    @file_put_contents(web_dir() . '/connect-now.txt', (string)time());
    bk_said(200, ['ok' => true, 'said' => 'Connecting through macOS: ' . preg_replace('~//[^@/]*@~', '//', $url) . ' now: within a minute. Activity says when it is back.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'look') {
    // A folder of photos → Look now: what the runner does every night, asked for now
    $p = rtrim((string)($_POST['drive'] ?? ''), '/'); $src = null;
    // any drive Rushes reads (0.18.15; a folder of photos only, before): its list of files made again, now
    foreach (drives_seen() as $d) if (rtrim((string)$d['path'], '/') === $p) $src = $d;
    if (!$src) bk_said(400, ['error' => 'That is not a drive Rushes reads.']);
    if (empty($src['connected'])) bk_said(400, ['error' => 'It is not connected right now.']);
    @file_put_contents(web_dir() . '/queue/' . date('Ymd-His') . '-look.job', "ACTION=reindex\nONLY={$src['source']}\n");
    bk_said(200, ['ok' => true, 'said' => 'Reading ' . $src['name'] . ' again: within a minute. Activity says what it found' . (!empty($src['photos']) ? ', and new photos are described next' : '') . '.']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'make_archive') {
    // Overview → a drive → Make this the archive (HOW-IT-WORKS.md → Changing the archive). One action for
    // every place that knows the archive: settings.json (the pages, the minute's work, the Mac app's window),
    // and the helper, which restarts with it (ingest.py follow_archive). The old archive becomes what the
    // person chose: a drive still read in Search (old=read), where the archive is backed up (old=backup), or
    // nothing to Rushes (old=forget). Nothing on either drive is moved, changed or deleted.
    if (!on_mac() || helper_mode() === 'external') bk_said(400, ['error' => 'Rushes runs on a server here: its archive is set in Setup → This archive.']);
    $drive = rtrim((string)($_POST['drive'] ?? ''), '/'); $old = (string)($_POST['old'] ?? '');
    $seen = array_column(helper_volumes()['vols'], null, 'path'); $v = $seen[$drive] ?? $seen[$drive . '/'] ?? null;
    if (!$v) bk_said(400, ['error' => 'That drive is not one the helper can see right now: plug it in first.']);
    if ($v['card']) bk_said(400, ['error' => 'That is a card: cards come in through Ingest.']);
    if ($v['archive']) bk_said(400, ['error' => 'That is already the archive.']);
    if (!in_array($old, ['read', 'backup', 'forget'], true)) bk_said(400, ['error' => 'Choose what the old archive becomes.']);
    // as runner.py archive_ok(): a folder at least two deep, never a system folder or Rushes' own web folder
    $wd = rtrim(web_dir(), '/');
    if (!preg_match('#^/[^/]+/[^/]#', $drive) || str_contains("$drive/", '/.') || preg_match('#^/(System|Library|usr|bin|sbin|etc|private|Applications|dev|Users/Shared)(/|$)#', $drive)
        || $drive === $wd || str_starts_with($drive . '/', $wd . '/'))
        bk_said(400, ['error' => 'That cannot be the archive.']);
    if (!is_dir($drive) || !is_writable($drive))
        bk_said(400, ['error' => "Rushes cannot write on {$v['name']}: the archive keeps its records there (in _rushes), so it has to be writable."]);
    $s = settings(); $was = rtrim(archive_dir(), '/'); $wasName = $s['archive']['label'] ?? basename($was);
    // the old archive's own drive, for a backup onto it: it has to be plugged in to be one
    $wasVol = null; foreach ($seen as $p => $x) { $p = rtrim($p, '/'); if ($p !== '' && ($was === $p || str_starts_with($was . '/', $p . '/'))) $wasVol = $x; }
    if ($old === 'backup' && !$wasVol) bk_said(400, ['error' => "$wasName is not plugged in: plug it in to make it the backup, or choose another answer."]);
    // the new archive is no longer a drive of its own (nor anything on it), nor a place to copy from
    $s['sources'] = array_values(array_filter($s['sources'] ?? [], function ($r) use ($drive) {
        $p = rtrim((string)($r['path'] ?? ''), '/'); return $p !== $drive && !str_starts_with($p . '/', $drive . '/') && !str_starts_with($drive . '/', $p . '/'); }));
    $s['archive']['local'] = $drive; $s['archive']['label'] = $v['name'];
    if (helper_mode() !== 'external') $s['archive']['as_seen_from_helper'] = $drive;
    $also = [];
    if (($s['backup']['drive'] ?? '') !== '' && rtrim($s['backup']['drive'], '/') === $drive) {
        unset($s['backup']); $also[] = 'the backup that went onto it is off (an archive is not backed up onto itself)';
    }
    $kept = array_values(array_filter($s['copies'] ?? [], fn($c) => rtrim((string)($c['drive'] ?? ''), '/') !== $drive));
    if (count($kept) < count($s['copies'] ?? [])) { $s['copies'] = $kept; $also[] = 'the copies that went onto it are off'; }
    if ($old === 'read' && $was !== '') {
        $s['sources'][] = ['label' => $wasName, 'path' => $was, 'seen_by' => 'helper', 'how' => 'in_place'];
        $also[] = "$wasName stays in Search, read where it is";
    } elseif ($old === 'backup') {
        $prev = rtrim((string)($s['backup']['drive'] ?? ''), '/');
        if ($prev !== '' && $prev !== rtrim($wasVol['path'], '/')) $also[] = 'it replaces the backup onto ' . basename($prev);
        $s['backup'] = ['drive' => $wasVol['path'], 'folder' => 'Rushes backup', 'nightly' => false, 'since' => time()];
        $also[] = "the archive is backed up onto {$wasVol['name']} / Rushes backup when you start it (Copying → Back up); its footage there is left as it is";
    } else {
        $also[] = "$wasName is no longer in Rushes; its files leave Search and nothing on it was touched";
    }
    if (!save_settings($s)) bk_said(500, ['error' => 'Could not save — is the web folder writable?']);
    settings(true);
    // kept until the new archive's first list is in (runner.py build_manifest): one failed try does not lose it
    @file_put_contents(web_dir() . '/archive-moved.txt', "$drive\n");
    @file_put_contents(web_dir() . '/queue/' . date('Ymd-His') . '-archive.job', "ACTION=reindex\nNEW_ARCHIVE=1\n" . ($old === 'read' ? "DRIVES=1\n" : ''));
    $said = "{$v['name']} is the archive now (it was $wasName): " . implode('; ', $also) . '. Listing it now';
    activity_add('changed', $said);
    bk_said(200, ['ok' => true, 'said' => $said, 'name' => $v['name']]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'unsource') {
    // Overview → Drives: Remove from Rushes. Only takes it off the list (its files leave Search at the next
    // listing, asked for now); nothing on the drive is touched. Never the archive.
    $drive = rtrim((string)($_POST['drive'] ?? ''), '/');
    $s = settings(); $kept = []; $gone = null;
    foreach ($s['sources'] ?? [] as $r) { if (rtrim((string)($r['path'] ?? ''), '/') === $drive) $gone = $r; else $kept[] = $r; }
    if (!$gone) bk_said(400, ['error' => 'That drive is not in Rushes.']);
    $s['sources'] = $kept;
    if (!save_settings($s)) bk_said(500, ['error' => 'Could not save — is the web folder writable?']);
    settings(true);
    @file_put_contents(web_dir() . '/queue/' . date('Ymd-His') . '-unsource.job', "ACTION=reindex\n");
    $name = $gone['label'] ?? basename($drive);
    activity_add('changed', "Took $name out of Rushes: its files leave Search; nothing on it was changed");
    bk_said(200, ['ok' => true, 'said' => "$name taken out of Rushes"]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // One job at a time: the archive's backup (id "archive", or no id), or a copy from one drive onto another
    $s = settings(); $do = (string)($_POST['action'] ?? ''); $seen = array_column(helper_volumes()['vols'], null, 'path');
    $id = (string)($_POST['id'] ?? ''); $from = (string)($_POST['from'] ?? '');
    $onArchive = fn($p) => str_starts_with(helper_archive() . '/', rtrim($p, '/') . '/') || str_starts_with(rtrim($p, '/') . '/', helper_archive() . '/');
    if ($do === 'save') {
        $drive = (string)($_POST['drive'] ?? '');
        // Only drives the helper reported, never a path typed in a browser; never onto the archive's own drive
        if (!isset($seen[$drive])) bk_said(400, ['error' => 'Choose a drive the helper can see right now.']);
        if ($seen[$drive]['archive'] || $onArchive($drive))
            bk_said(400, ['error' => 'The archive is on that drive: copies go on another one.']);
        if ($from !== '') {
            if (!isset($seen[$from]) || $seen[$from]['card']) bk_said(400, ['error' => 'Copy from a drive the helper can see right now (a card comes in through Ingest).']);
            if ($from === $drive) bk_said(400, ['error' => 'From and To are the same drive.']);
            if ($seen[$from]['archive'] || $onArchive($from)) $from = '';       // the archive: that is the backup
        }
        $folder = trim(preg_replace('/[\x00-\x1f\/\\\\:*?"<>|]+/', ' ', (string)($_POST['folder'] ?? '')));
        $folder = ltrim(mb_substr($folder, 0, 80), '. ');
        if ($folder === '') $folder = $from === '' ? 'Rushes backup' : $seen[$from]['name'] . ' copy';
        $nightly = ($_POST['nightly'] ?? '') === '1';
        if ($from === '') {
            $b = $s['backup'] ?? [];
            $s['backup'] = ['drive' => $drive, 'folder' => $folder, 'nightly' => $nightly, 'since' => (int)($b['since'] ?? time())]
                         + array_intersect_key($b, ['asked' => 1]);
            $said = 'Backup set: the archive onto ' . $seen[$drive]['name'] . ' / ' . $folder . ($nightly ? ', every night' : ', when started by hand');
        } else {
            // a drive onto another: one job per pair; "once" runs now, "every night" from tonight
            $id = substr(md5("$from|$drive"), 0, 6); $kept = [];
            foreach ($s['copies'] ?? [] as $c) if (($c['id'] ?? '') !== $id) $kept[] = $c;
            $kept[] = ['id' => $id, 'from' => $from, 'from_name' => $seen[$from]['name'], 'drive' => $drive, 'folder' => $folder,
                       'nightly' => $nightly, 'since' => time()] + ($nightly ? [] : ['asked' => 'now-' . date('Ymd-His') . "~$id"]);
            $s['copies'] = $kept;
            $said = 'Copy set: ' . $seen[$from]['name'] . ' onto ' . $seen[$drive]['name'] . ' / ' . $folder . ($nightly ? ', every night' : ', now');
        }
    } elseif ($do === 'now' || $do === 'off') {
        if ($id === '' || $id === 'archive') {
            if (($s['backup']['drive'] ?? '') === '') bk_said(400, ['error' => 'Choose where the backup goes first.']);
            $name = basename($s['backup']['drive']);
            if ($do === 'now') { $s['backup']['asked'] = 'now-' . date('Ymd-His'); $said = "Started a backup now, onto $name"; }
            else { $s['backup'] = []; $said = 'Backup turned off (nothing on the backup drive changes)'; }
        } else {
            $i = array_search($id, array_column($s['copies'] ?? [], 'id'), true);
            if ($i === false) bk_said(400, ['error' => 'That copy is not on the list any more.']);
            $c = $s['copies'][$i];
            if ($do === 'now') { $s['copies'][$i]['asked'] = 'now-' . date('Ymd-His') . "~$id"; $said = "Set to copy {$c['from_name']} onto " . basename($c['drive']) . ' now'; }
            else { array_splice($s['copies'], $i, 1); $said = "Copy of {$c['from_name']} onto " . basename($c['drive']) . ' taken off the list (nothing on either drive changes)'; }
        }
    } else bk_said(400, ['error' => 'unknown action']);
    if (!save_settings($s)) bk_said(500, ['error' => 'Could not save — is the web folder writable?']);
    settings(true);
    activity_add('changed', $said);
    bk_said(200, ['ok' => true, 'said' => $said]);
}

$hv = helper_volumes();
bk_said(200, [
    'backup' => backup_set() ?: null, 'into' => backup_set() ? backup_into(backup_set()) : '',
    'said' => backup_said(), 'runs' => backup_set() ? backup_runs(8, backup_into(backup_set())) : [], 'due' => backup_due(),
    // copies from one drive onto another, each with how it went
    'copies' => array_map(fn($c) => $c + ['into' => backup_into($c), 'said' => backup_said($c), 'runs' => backup_runs(8, backup_into($c)),
                                           'due' => backup_due(null, $c)], drive_copies()),
    'archive' => helper_archive(), 'helper_fresh' => $hv['fresh'],
    // every drive and share the helper sees, but the archive's own: To for the backup, From for Copy once (cards greyed there)
    'drives' => array_values(array_map(fn($v) => ['path' => $v['path'], 'name' => $v['name'], 'free' => $v['free'], 'total' => $v['total']],
                  array_filter($hv['vols'], fn($v) => !$v['card'] && !$v['archive'] && !str_starts_with(helper_archive() . '/', rtrim($v['path'], '/') . '/')))),
    'cards' => array_values(array_map(fn($v) => ['path' => $v['path'], 'name' => $v['name']], array_filter($hv['vols'], fn($v) => $v['card']))),
    'night' => BACKUP_NIGHT,
    // what can be brought in (Setup → Where footage comes from); with drives kept where they are, nothing is
    'sources' => array_map(fn($r) => ['label' => $r['label'] ?? basename($r['path']), 'path' => $r['path']], settings()['sources'] ?? []),
    'in_place' => (settings()['organise']['shape'] ?? '') === 'in_place',
    'archive_name' => settings()['archive']['label'] ?? basename(archive_dir()),
    'archive_free' => (int)(@disk_free_space(archive_dir()) ?: 0),
]);
