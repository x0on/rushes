<?php
// rail.php — the one Admin sidebar, drawn the same on every admin page, so
// Structure and Setup read as parts of Admin rather than places you leave to.
//
// A page sets $RAIL to the item it is before including this. The sections of
// the admin page itself are links to it (#transfers, #activity …); when you are
// already on it, its own script switches section without reloading.
$RAIL = $RAIL ?? '';
$railItem = function (string $id, string $label, string $ico, string $href, bool $section, string $extra = '') use ($RAIL) {
    return '<a class="nav" href="' . $href . '" title="' . htmlspecialchars($label) . '"' . ($section ? ' data-go="' . $id . '"' : '')
         . ($RAIL === $id ? ' aria-current="page"' : '') . '><span class="ico">' . icon($ico) . '</span> '
         . '<span class="lb">' . $label . '</span>' . $extra . '</a>';
};
?>
  <nav class="rail rail-manage" aria-label="Manage sections">
    <!-- folds to its icons (⌘\), and opens again; what needs you still shows as a dot -->
    <div class="rail-fold"><button type="button" data-fold="rail" data-on="»" data-off="«" data-ton="Show the side panel (⌘\)" data-toff="Fold the side panel to icons (⌘\)"
      onclick="window.foldPanel('rail')"></button></div>
    <?= $railItem('overview',   'Overview',   'overview',  '/db/admin.php#overview',   true, ' <span class="badge bad" id="nOverview" hidden></span>') ?>

    <!-- The drives: each opens its own page, where everything done to it is; right click for the same as a menu -->
    <h2>Drives</h2>
    <div id="railDrives" class="load"></div>

    <!-- What works between drives, or on no drive at all. What works on one drive (Tidy up, File in, Rescue,
         Duplicates, Cache) is on that drive: its page, the side menu, its right-click menu. -->
    <div class="rail-sep"></div>
    <h2>Across all drives</h2>
    <?= $railItem('transfers',  (settings()['organise']['shape'] ?? '') === 'in_place' ? 'Bring in' : 'Copying', 'transfers', '/db/admin.php#transfers',  true, ' <span class="count" id="nTransfers"></span>') ?>
    <?= $railItem('describe',   'Describe',   'describe',  '/db/admin.php#describe',   true, '<span id="railGoal"></span>') ?>
    <?= $railItem('people',     'People',     'people',    '/db/admin.php#people',     true, ' <span class="count" id="nPeople"></span>') ?>
    <?= $railItem('places',     'Places',     'drive',     '/db/admin.php#places',     true) ?>
    <?= $railItem('projects',   "Editors' projects", 'project', '/db/admin.php#projects', true) ?>
    <?= $railItem('setup',      'Setup',      'tools',     '/setup.php',               false) ?>
    <!-- Activity is the strip on the right edge; a narrow window has no room for the strip, so it is here -->
    <span class="rail-narrow"><?= $railItem('activity', 'Activity', 'activity', '/db/admin.php#activity', true) ?></span>

    <div class="rail-foot">
      <div class="note" title="One number for the pages, the helper's code and both apps" style="margin-bottom:4px">Rushes <?= htmlspecialchars(rushes_version()) ?></div>
      <span id="fFiles">&mdash;</span>
      <div class="meter"><i id="fMeter"></i></div>
      <span id="fFree">&mdash;</span>
      <form method="post" style="margin-top:10px">
        <button class="nav" name="_signout" value="1" type="submit"
                style="padding-left:9px"><span class="ico">&#8635;</span> Sign out</button>
      </form>
    </div>
  </nav>
<script>
// The foot of the rail: the archive and how full it is. Not a total of files: each drive's are on its card
// in Overview (a total added up drives holding the same footage twice).
window.railFoot = function (s) {
  var tb = function (b) { return b >= 1e12 ? (b / 1e12).toFixed(2) + ' TB' : b >= 1e9 ? (b / 1e9).toFixed(1) + ' GB' : Math.round(b / 1e6) + ' MB'; };
  var a = (s.drives_in || []).filter(function (x) { return x.kind === 'archive'; })[0];
  document.getElementById('fFiles').textContent = 'The archive' + (a ? ': ' + a.name : '');
  document.getElementById('fFree').textContent = tb(s.disk.free) + ' free · ' + (s.disk.pct || 0) + '% used';
  var m = document.getElementById('fMeter');
  m.style.width = (s.disk.pct || 0) + '%';
  m.className = s.disk.pct >= 90 ? 'full' : s.disk.pct >= 80 ? 'hot' : '';
};
</script>
<script>
(function () {
  var b = document.querySelector('[data-fold="rail"]'), on = document.documentElement.classList.contains('rail-min');
  b.textContent = b.dataset[on ? 'on' : 'off']; b.title = b.dataset[on ? 'ton' : 'toff'];
  // the drives, from what the top bar reads every few seconds (head.php: rushes-state)
  // Reorganize and Rescue work on one drive (the one in ?drive=, else the archive): that drive is where you are
  var here = <?= json_encode(in_array($RAIL, ['structure', 'rescue'], true)) ?> ? (new URLSearchParams(location.search).get('drive') || 'archive') : '';
  var draw = function (s) {
    window.railFoot(s);
    var el = document.getElementById('railDrives'), e = function (v) { return String(v).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
    var ds = window.drivesOf(s), at = window.railAt, open = '';
    // One drive is open in the menu: the one whose page this is, else the one opened last. Under it, what can be
    // done to it (head.php driveTabs), and on every line whether it needs a person: a number in amber for what
    // waits (files not in a job folder, broken files), a green tick where Rushes counts and found nothing. A drive
    // carries the mark of its lines. So the menu says where the work is before anything is opened (0.18.23).
    // nothing opened yet: the archive, where most of what waits is
    try { open = at ? at.root : here || localStorage.getItem('rushes-rail-open') || 'archive'; if (at) localStorage.setItem('rushes-rail-open', at.root); } catch (x) { open = at ? at.root : here || 'archive'; }
    var mark = function (n, what, sign) {
      return n ? '<span class="rmk rmk-need" title="' + (sign ? '' : n.toLocaleString() + ' ') + e(what || 'need you') + '">' + (sign || n.toLocaleString()) + '</span>'
               : '<span class="rmk rmk-ok" title="Nothing here needs you">✓</span>';
    };
    el.innerHTML = ds.map(function (x, i) {
      var t = window.driveTabs(x, s), r = x.root || x.path, mine = r === open || (open === 'archive' && x.kind === 'archive');
      var need = t.reduce(function (a, b) { return a + (b[3] || 0); }, 0), counted = t.some(function (b) { return b.length > 4; });
      return '<a class="nav drv-nav" data-di="' + i + '" href="' + t[0][2] + '" title="' + e(x.name + ' · ' + window.driveKind(x)) + '"' + (mine && at && at.tab === 'overview' ? ' aria-current="page"' : '') + '>' +
        '<span class="ico">' + window.driveIcon(x) + '</span> <span class="lb">' + e(x.name) + '</span>' +
        (need ? '<span class="rmk rmk-need" title="Something on this drive needs you">!</span>' : counted ? mark(0) : '') + '</a>' +
        (mine ? t.slice(1).map(function (b) {
          return '<a class="nav sub" href="' + b[2] + '"' + (at && at.tab === b[0] ? ' aria-current="page"' : '') + '><span class="lb">' + b[1] + '</span>' + (b.length > 4 ? mark(b[3], b[4], b[5]) : '') + '</a>'; }).join('') : '');
    }).join('') || '<p class="note lb" style="margin:0 9px">None yet</p>';
    // Describe: how far the list is from its goal, every video playing. A tick at the goal, a percentage on the
    // way (Rushes is working on it: nothing to do), amber only for folders it has left, which need a person
    var G = s.goal, rg = document.getElementById('railGoal');
    if (rg && G && G.folders) rg.innerHTML = G.stuck ? mark(G.stuck, 'folder' + (G.stuck > 1 ? 's' : '') + ' Rushes could not finish: they need you')
      : G.have >= G.videos ? mark(0)
      : '<span class="rmk rmk-way" title="' + G.have.toLocaleString() + ' of ' + G.videos.toLocaleString() + ' videos on the list play. Rushes is making the rest by itself">' + Math.floor(100 * G.have / G.videos) + '%</span>';
    try { localStorage.setItem('rushes-rail', el.innerHTML.replace(/ aria-current="page"/g, '')); } catch (x) {}
    el.querySelectorAll('[data-di]').forEach(function (a) { a.oncontextmenu = function (ev) { window.driveMenu(ev, ds[+a.dataset.di], s); }; });
  };
  // the menu as it was last time, at once; the drives as they are now a moment later (0.18.31)
  try { if (!window.topState) document.getElementById('railDrives').innerHTML = localStorage.getItem('rushes-rail') || ''; } catch (x) {}
  if (window.topState) draw(window.topState);
  document.addEventListener('rushes-state', function (ev) { draw(ev.detail); });
  document.addEventListener('rushes-rail', function () { if (window.topState) draw(window.topState); });
})();
</script>
