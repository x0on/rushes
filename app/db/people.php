<?php
// people.php — who is in the footage (Manage → People). Signed in, to read as to change.
//
// The helper finds every face in the stills of described files and puts faces that look alike in a group
// (analyze.py --faces-pass → _rushes/analysis/_faces/groups). A group is most likely one person, and is nobody
// until a person here says who: nothing here is in Search until it has a name. This page's rules:
//
//   - a group shows here only when it is in more than one video (someone in one video is a passer-by);
//   - Name it: it becomes a person, found in Search's With / Without filters;
//   - Discard it: it leaves this page for good and is never in Search (kept as discarded, so the same face
//     does not come back as a new group);
//   - Not this person: one face taken out of its group (a group that mixed two people);
//   - Same person: a group given the name someone already has is joined to theirs (one person the grouping split);
//   - Forget: a name or a discard taken back; the group is as it was found.
//   - Separate (0.17.1): the groups joined into a person are taken apart again;
//   - "Is this …?" (0.17.1): a group the helper finds close to a named person is offered that name, one click;
//   - no children (0.17.1): a group whose faces are mostly from shots the describing AI saw only minors in
//     (infant, child, teen; no adult or senior) is left out: not listed, not nameable, never in Search. The face
//     tools know no ages; a child always filmed beside adults is not told apart, and Discard is for those.
//
//   GET                              the groups to name (?tab=named|discarded for those), a page at a time
//   POST action=name gid= name=      POST action=discard gid=      POST action=forget gid=
//   POST action=notthis gid= fp= shot= x=       POST action=putback gid= fp= shot= x=  (its undo)
//   POST action=separate gid=        GET ?count=1  only the counts (the page asks every minute while faces are looked for)
// Every POST answers with the counts and, when it is still listed, the group as it now is: the page changes that
// one card and never asks for the whole list again (0.17.1: with 5,000 groups that took four seconds).
//
// Search asks people_where() (search.php: who=, whonot=) and people_names() (its filter's list).
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/analysis.php';

function people_init(): void {
    static $done = false; if ($done) return; $done = true;
    $db = db();
    // eg: the group a face counts in (its own, or the one it was joined to); out: taken out by Not this person;
    // minor: its shot was described with minors only. Kept on each face (0.17.1) so a list is one indexed pass,
    // not a look-up per face. The table is the helper's file read in, so one from before is simply read again.
    if ($db->querySingle("SELECT COUNT(*) FROM pragma_table_info('face_seen') WHERE name = 'eg'") == 0) {
        $db->exec('DROP TABLE IF EXISTS face_seen');
        $db->exec('CREATE TABLE IF NOT EXISTS face_meta (k TEXT PRIMARY KEY, v TEXT)');
        $db->exec("DELETE FROM face_meta WHERE k = 'groups'");
    }
    $db->exec('CREATE TABLE IF NOT EXISTS face_seen (gid INTEGER, fp TEXT, shot INTEGER, x REAL, y REAL, w REAL, h REAL, score REAL,
               eg INTEGER, out INTEGER NOT NULL DEFAULT 0, minor INTEGER NOT NULL DEFAULT 0)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_seen_gid ON face_seen (gid)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_seen_eg ON face_seen (eg)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_seen_fp ON face_seen (fp)');
    $db->exec("CREATE TABLE IF NOT EXISTS people (gid INTEGER PRIMARY KEY, name TEXT NOT NULL DEFAULT '', state TEXT NOT NULL)");   // state: named | discarded
    $db->exec('CREATE TABLE IF NOT EXISTS face_same (gid INTEGER PRIMARY KEY, into_gid INTEGER NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS i_face_same_into ON face_same (into_gid)');
    $db->exec('CREATE TABLE IF NOT EXISTS face_out (fp TEXT, shot INTEGER, x REAL, PRIMARY KEY (fp, shot, x))');
    $db->exec('CREATE TABLE IF NOT EXISTS face_near (gid INTEGER, other INTEGER, sim REAL, PRIMARY KEY (gid, other)) WITHOUT ROWID');   // groups the helper finds close to each other
    $db->exec('CREATE TABLE IF NOT EXISTS face_meta (k TEXT PRIMARY KEY, v TEXT)');
    // what Search asks: which files a named person is in (made again whenever a name or a group changes)
    $db->exec('CREATE TABLE IF NOT EXISTS person_files (name TEXT, path TEXT, PRIMARY KEY (name, path)) WITHOUT ROWID');
}

// The groups as the helper last wrote them: this machine's copy first, else the archive's ('' when there is none yet)
function people_groups_file(): string {
    foreach ([analysis_local_dir(), analysis_dir()] as $d) if (is_readable("$d/_faces/groups")) return "$d/_faces/groups";
    return '';
}

// Reads the groups in when the helper has written them again. Names, discards and the rest are not in that file:
// they are kept here, by the group's number, which never changes.
function people_import(): void {
    people_init();
    $f = people_groups_file(); if ($f === '') return;
    $db = db(); $stamp = filemtime($f) . ':' . filesize($f);
    if ($db->querySingle("SELECT v FROM face_meta WHERE k = 'groups'") === $stamp) return;
    $g = json_decode((string)file_get_contents($f), true);
    if (!is_array($g) || !isset($g['groups']) || !is_array($g['groups'])) return;       // half-written or not ours: tried again next time
    $db->exec('BEGIN');
    $db->exec('DELETE FROM face_seen');
    $ins = $db->prepare('INSERT INTO face_seen (gid, eg, fp, shot, x, y, w, h, score) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($g['groups'] as $gid => $faces) foreach ($faces as $x) {
        if (!is_array($x) || count($x) < 7 || !preg_match('/^[0-9a-f]{24}$/', (string)$x[0])) continue;
        $ins->bindValue(1, (int)$gid, SQLITE3_INTEGER); $ins->bindValue(2, (int)$gid, SQLITE3_INTEGER); $ins->bindValue(3, (string)$x[0]); $ins->bindValue(4, (int)$x[1], SQLITE3_INTEGER);
        for ($i = 2; $i <= 6; $i++) $ins->bindValue($i + 3, (float)$x[$i], SQLITE3_FLOAT);
        $ins->execute(); $ins->reset();
    }
    // what people said, put back on the faces: joined groups, faces taken out; and which faces are of minors
    $db->exec('UPDATE face_seen SET eg = (SELECT into_gid FROM face_same j WHERE j.gid = face_seen.gid) WHERE gid IN (SELECT gid FROM face_same)');
    $db->exec('UPDATE face_seen SET out = 1 WHERE EXISTS (SELECT 1 FROM face_out o WHERE o.fp = face_seen.fp AND o.shot = face_seen.shot AND ABS(o.x - face_seen.x) < 0.00005)');
    $db->exec("UPDATE face_seen SET minor = 1 WHERE EXISTS (SELECT 1 FROM moments m WHERE m.fp = face_seen.fp AND m.kind = 'shot' AND m.shot = face_seen.shot
               AND m.ages LIKE '%\"%' AND m.ages NOT LIKE '%adult%' AND m.ages NOT LIKE '%senior%')");
    // groups the helper finds close to each other (0.17.1), kept both ways round
    $db->exec('DELETE FROM face_near');
    $nr = $db->prepare('INSERT OR IGNORE INTO face_near (gid, other, sim) VALUES (?, ?, ?)');
    foreach ((array)($g['near'] ?? []) as $gid => $others) foreach ((array)$others as $o) {
        if (!is_array($o) || count($o) < 2 || (int)$o[0] === (int)$gid) continue;
        foreach ([[(int)$gid, (int)$o[0]], [(int)$o[0], (int)$gid]] as [$a, $b]) {
            $nr->bindValue(1, $a, SQLITE3_INTEGER); $nr->bindValue(2, $b, SQLITE3_INTEGER); $nr->bindValue(3, (float)$o[1], SQLITE3_FLOAT); $nr->execute(); $nr->reset();
        }
    }
    // how far the looking is (0.16.1): files looked at, of how many described
    foreach (['groups' => $stamp, 'looked' => (int)($g['looked'] ?? 0), 'of' => (int)($g['of'] ?? 0)] as $k => $v) {
        $st = $db->prepare('INSERT OR REPLACE INTO face_meta (k, v) VALUES (?, ?)'); $st->bindValue(1, $k); $st->bindValue(2, (string)$v); $st->execute();
    }
    $db->exec('COMMIT');
    people_files();
}

// A group, or the one it was joined to (Same person); a face still counted in it
const PEOPLE_EG = 's.eg';
const PEOPLE_IN = 's.out = 0';
// Every group as it counts: its faces, the videos it is in, and how many of its faces are of minors.
// A group is left out as a child when most of its faces are (PEOPLE_CHILD, on t).
const PEOPLE_T = '(SELECT s.eg g, COUNT(*) faces, COUNT(DISTINCT s.fp) videos, SUM(s.minor) minors FROM face_seen s WHERE s.out = 0 GROUP BY s.eg) t';
const PEOPLE_CHILD = 't.minors * 2 > t.faces';

// Which files each named person is in: every file whose described video has a face of a group with that name.
// Never a group left out as a child, even one named before that rule.
function people_files(): void {
    people_init(); $db = db();
    $db->exec('BEGIN'); $db->exec('DELETE FROM person_files');
    $db->exec("INSERT OR IGNORE INTO person_files (name, path)
               SELECT DISTINCT p.name, m.path FROM face_seen s JOIN people p ON p.gid = s.eg AND p.state = 'named'
               JOIN moments m ON m.fp = s.fp WHERE s.out = 0
               AND s.eg NOT IN (SELECT t.g FROM " . PEOPLE_T . " WHERE " . PEOPLE_CHILD . ")");
    $db->exec('COMMIT');
}

// The names Search can offer, each with how many files it is in
function people_names(): array {
    people_import();
    $out = []; $r = db()->query('SELECT name, COUNT(*) n FROM person_files GROUP BY name ORDER BY name COLLATE NOCASE');
    while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) $out[] = $x;
    return $out;
}

// Search's With and Without: files with every one of $with in them, and none of $without. Adds to $where and $args.
// Without means "Rushes did not find them in it": a face turned away or between two stills is not seen.
function people_where(array $with, array $without, array &$where, array &$args): void {
    if (!$with && !$without) return;
    people_import();
    foreach ($with as $n)    { $where[] = 'files.path IN (SELECT path FROM person_files WHERE name = ?)'; $args[] = $n; }
    foreach ($without as $n) { $where[] = 'files.path NOT IN (SELECT path FROM person_files WHERE name = ?)'; $args[] = $n; }
}

// The groups of a list (or one group, $only), each as the page shows it: its counts, its name, the clearest face
// of each video (14 at most) with the file it is from and where its shot starts, the named people the helper
// finds it close to ("Is this …?"), and how many groups were joined into it (Separate).
function people_rows(string $where, string $order = 't.g', int $limit = 1, int $offset = 0): array {
    $db = db(); $groups = [];
    $r = $db->query("SELECT t.g gid, t.faces, t.videos, COALESCE(p.name, '') name, COALESCE(p.state, '') state, " . PEOPLE_CHILD . " child,
                     (SELECT COUNT(*) FROM face_same j WHERE j.into_gid = t.g) parts
                     FROM " . PEOPLE_T . " LEFT JOIN people p ON p.gid = t.g WHERE $where ORDER BY $order LIMIT $limit OFFSET $offset");
    $pick = $db->prepare("SELECT s.fp, s.shot, s.x, s.y, s.w, s.h, MAX(s.score) sc, (SELECT m.path FROM moments m WHERE m.fp = s.fp LIMIT 1) path,
                          (SELECT m.start_s FROM moments m WHERE m.fp = s.fp AND m.kind = 'shot' AND m.shot = s.shot LIMIT 1) start
                          FROM face_seen s WHERE s.eg = ? AND s.out = 0 GROUP BY s.fp ORDER BY sc DESC LIMIT 14");
    // close to a named person: through any of the groups joined into either
    $near = $db->prepare("SELECT p.gid, p.name, MAX(n.sim) sim FROM face_near n
                          JOIN people p ON p.state = 'named' AND p.gid = COALESCE((SELECT into_gid FROM face_same j WHERE j.gid = n.other), n.other)
                          WHERE n.gid IN (SELECT gid FROM face_same WHERE into_gid = ?1 UNION ALL SELECT ?1) AND p.gid != ?1
                          GROUP BY p.gid ORDER BY sim DESC LIMIT 2");
    while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) {
        $x['child'] = (bool)$x['child'];
        $pick->bindValue(1, (int)$x['gid'], SQLITE3_INTEGER); $f = $pick->execute(); $x['faces_shown'] = [];
        while ($y = $f->fetchArray(SQLITE3_ASSOC)) { unset($y['sc']); $x['faces_shown'][] = $y; }
        $pick->reset(); $x['maybe'] = [];
        if ($x['name'] === '') {
            $near->bindValue(1, (int)$x['gid'], SQLITE3_INTEGER); $f = $near->execute();
            while ($y = $f->fetchArray(SQLITE3_ASSOC)) $x['maybe'][] = ['gid' => (int)$y['gid'], 'name' => (string)$y['name']];
            $near->reset();
        }
        $groups[] = $x;
    }
    return $groups;
}

// The counts every answer carries: groups to name, named, discarded, left out as children, and how far the looking is
function people_counts(): array {
    $db = db();
    $new = "FROM " . PEOPLE_T . " LEFT JOIN people p ON p.gid = t.g WHERE p.gid IS NULL AND t.videos > 1";
    return ['new' => (int)$db->querySingle("SELECT COUNT(*) $new AND NOT (" . PEOPLE_CHILD . ")"),
            'kids' => (int)$db->querySingle("SELECT COUNT(*) $new AND " . PEOPLE_CHILD),
            'named' => (int)$db->querySingle("SELECT COUNT(*) FROM people WHERE state = 'named'"),
            'discarded' => (int)$db->querySingle("SELECT COUNT(*) FROM people WHERE state = 'discarded'"),
            'found' => (int)$db->querySingle('SELECT COUNT(*) FROM face_seen'), 'looked' => people_groups_file() !== '',
            'files' => (int)$db->querySingle("SELECT v FROM face_meta WHERE k = 'looked'"), 'of' => (int)$db->querySingle("SELECT v FROM face_meta WHERE k = 'of'")];
}

// The door itself: what it answers, as an array (the tests call this; the page below says it as JSON)
function people_door(): array {
    require_once __DIR__ . '/auth.php';

    if (!signed_in()) { http_response_code(403); return ['error' => 'Sign in to Manage first.']; }
    people_import(); $db = db();
    $root = function (int $gid) use ($db): int { $v = $db->querySingle('SELECT into_gid FROM face_same WHERE gid = ' . $gid); return $v === null ? $gid : (int)$v; };

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $act = (string)($_POST['action'] ?? ''); $gid = $root((int)($_POST['gid'] ?? -1));
        if ($db->querySingle('SELECT COUNT(*) FROM face_seen s WHERE s.eg = ' . $gid) == 0) { http_response_code(404); return ['error' => 'That group is not there any more.']; }
        // what every action answers with: the counts, the names, and the group as it now is
        $done = function (string $said, array $more = [], ?int $show = null) use ($gid) {
            people_files();
            return ['ok' => true, 'said' => $said, 'counts' => people_counts(), 'names' => array_column(people_names(), 'name'),
                    'group' => people_rows('t.g = ' . ($show ?? $gid))[0] ?? null] + $more;
        };
        // the groups still to name that the helper finds close to this person: shown right under it, one click each
        $also = fn(int $g) => ['also' => people_rows('p.gid IS NULL AND t.videos > 1 AND NOT (' . PEOPLE_CHILD . ") AND t.g IN (
            SELECT COALESCE((SELECT into_gid FROM face_same j WHERE j.gid = n.other), n.other) FROM face_near n
            WHERE n.gid IN (SELECT gid FROM face_same WHERE into_gid = $g UNION ALL SELECT $g))", 't.videos DESC, t.g', 6)];
        if ($act === 'name') {
            $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
            if ($name === '' || mb_strlen($name) > 80 || str_contains($name, ',')) { http_response_code(400); return ['error' => 'A name of 1 to 80 letters, without a comma.']; }
            if ($db->querySingle("SELECT COUNT(*) FROM " . PEOPLE_T . " WHERE t.g = $gid AND " . PEOPLE_CHILD)) { http_response_code(400); return ['error' => 'That group is left out as a child: it is not named.']; }
            // Same person: a name someone already has joins this group to theirs (one person the grouping split)
            $st = $db->prepare("SELECT gid, name FROM people WHERE state = 'named' AND name = ? COLLATE NOCASE AND gid != ?"); $st->bindValue(1, $name); $st->bindValue(2, $gid, SQLITE3_INTEGER);
            $has = $st->execute()->fetchArray(SQLITE3_ASSOC);
            if ($has) {
                $into = (int)$has['gid'];
                $db->exec('BEGIN');
                $db->exec("UPDATE face_same SET into_gid = $into WHERE into_gid = $gid");
                $db->exec("INSERT OR REPLACE INTO face_same (gid, into_gid) VALUES ($gid, $into)");
                $db->exec("UPDATE face_seen SET eg = $into WHERE eg = $gid");
                $db->exec("DELETE FROM people WHERE gid = $gid");
                $db->exec('COMMIT');
                return $done("Joined to {$has['name']}: the two groups are one person now.", ['joined' => $into] + $also($into), $into);
            }
            $st = $db->prepare("INSERT OR REPLACE INTO people (gid, name, state) VALUES (?, ?, 'named')"); $st->bindValue(1, $gid, SQLITE3_INTEGER); $st->bindValue(2, $name); $st->execute();
            return $done("Named $name. Search can now look for footage with or without them.", $also($gid));
        }
        if ($act === 'discard') {
            $db->exec("INSERT OR REPLACE INTO people (gid, name, state) VALUES ($gid, '', 'discarded')");
            return $done('Discarded. It will not come back here, and is never in Search.');
        }
        if ($act === 'forget') {
            $db->exec("DELETE FROM people WHERE gid = $gid");
            return $done('Forgotten: the group is as it was found, with no name.');
        }
        if ($act === 'separate') {                    // the groups joined into this one, each on its own again
            $n = (int)$db->querySingle("SELECT COUNT(*) FROM face_same WHERE into_gid = $gid");
            if (!$n) { http_response_code(400); return ['error' => 'Nothing was joined into this one.']; }
            $db->exec('BEGIN');
            $db->exec("UPDATE face_seen SET eg = gid WHERE eg = $gid AND gid != $gid");
            $db->exec("DELETE FROM face_same WHERE into_gid = $gid");
            $db->exec('COMMIT');
            return $done("Separated: the $n " . ($n === 1 ? 'group' : 'groups') . ' joined to it ' . ($n === 1 ? 'is' : 'are') . ' to name again. The name stays with the first group.');
        }
        if ($act === 'notthis') {
            $st = $db->prepare('UPDATE face_seen SET out = 1 WHERE eg = ? AND out = 0 AND fp = ? AND shot = ? AND ABS(x - ?) < 0.00005');
            $st->bindValue(1, $gid, SQLITE3_INTEGER); $st->bindValue(2, (string)($_POST['fp'] ?? '')); $st->bindValue(3, (int)($_POST['shot'] ?? -1), SQLITE3_INTEGER); $st->bindValue(4, (float)($_POST['x'] ?? -1), SQLITE3_FLOAT);
            $st->execute();
            if (!$db->changes()) { http_response_code(404); return ['error' => 'That face is not in this group.']; }
            $db->exec('INSERT OR IGNORE INTO face_out (fp, shot, x) SELECT fp, shot, x FROM face_seen WHERE out = 1');      // kept for when the helper writes the groups again
            return $done('Taken out of this group. That one face is not counted as this person.',
                         ['undo' => ['action' => 'putback', 'gid' => $gid, 'fp' => (string)$_POST['fp'], 'shot' => (int)$_POST['shot'], 'x' => (float)$_POST['x']]]);
        }
        if ($act === 'putback') {                     // the undo of Not this person
            $st = $db->prepare('DELETE FROM face_out WHERE fp = ? AND shot = ? AND ABS(x - ?) < 0.00005');
            $st->bindValue(1, (string)($_POST['fp'] ?? '')); $st->bindValue(2, (int)($_POST['shot'] ?? -1), SQLITE3_INTEGER); $st->bindValue(3, (float)($_POST['x'] ?? -1), SQLITE3_FLOAT);
            $st->execute();
            if (!$db->changes()) { http_response_code(404); return ['error' => 'That face was not taken out.']; }
            $db->exec('UPDATE face_seen SET out = 0 WHERE out = 1 AND NOT EXISTS (SELECT 1 FROM face_out o WHERE o.fp = face_seen.fp AND o.shot = face_seen.shot AND ABS(o.x - face_seen.x) < 0.00005)');
            return $done('Put back in its group.');
        }
        http_response_code(400); return ['error' => 'Unknown action.'];
    }

    if (isset($_GET['count'])) return ['counts' => people_counts()];
    // The list: groups in more than one video, the ones in most videos first; never one left out as a child
    $tab = (string)($_GET['tab'] ?? ''); $tab = in_array($tab, ['named', 'discarded'], true) ? $tab : 'new';
    $limit = 40; $offset = max(0, (int)($_GET['offset'] ?? 0));
    $where = $tab === 'new' ? 'p.gid IS NULL AND t.videos > 1 AND NOT (' . PEOPLE_CHILD . ')' : "p.state = '$tab'";
    $c = people_counts();
    return ['tab' => $tab, 'total' => $tab === 'new' ? $c['new'] : $c[$tab], 'offset' => $offset, 'limit' => $limit,
            'groups' => people_rows($where, $tab === 'named' ? 'p.name COLLATE NOCASE' : 't.videos DESC, t.faces DESC, t.g', $limit, $offset),
            'counts' => $c, 'named' => $c['named'], 'discarded' => $c['discarded'], 'found' => $c['found'], 'looked' => $c['looked'],
            'files' => $c['files'], 'of' => $c['of'], 'names' => array_column(people_names(), 'name')];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') !== 'people.php') return;      // used as a library by search.php
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(people_door(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
