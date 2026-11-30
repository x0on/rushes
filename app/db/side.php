<?php
// side.php — Activity beside the work: what has been happening, newest first, the same on every
// Manage page that does work. A strip on the right edge, with a dot while something runs; a click
// opens it over the page (it takes no room from the work), a click outside or Esc closes it.
// Not on Activity (the full list) nor on Setup.
//
// The Manage page draws it on its own refresh ($SIDE_SELF unset); any other page that
// includes it sets $SIDE_SELF = true and it keeps itself fresh from state.php.
$SIDE_SELF = $SIDE_SELF ?? false;
?>
<style>
  .with-side { grid-template-columns: var(--rail-w) minmax(0,1fr) 38px; position: relative }
  .side { background: var(--surface); border-left: 1px solid var(--line);
          display: flex; flex-direction: column; min-height: 0; cursor: pointer }
  .side-h { display: flex; align-items: center; gap: 8px; padding: 12px 8px;
            font-size: 11px; font-weight: 650; cursor: pointer;
            letter-spacing: .09em; text-transform: uppercase; color: var(--faint);
            writing-mode: vertical-rl; flex-direction: row-reverse; justify-content: flex-end }
  .side-h .ghost { margin-left: auto; text-transform: none; letter-spacing: 0 }
  .side-body { flex: 1; overflow-y: auto; min-height: 0 }
  .side-f { border-top: 1px solid var(--line); padding: 10px 14px; font-size: 11.5px;
            color: var(--muted); flex: none }
  .side .ev { padding: 9px 14px }
  .side .side-body, .side .side-f, .side .ghost { display: none }
  .side-fold { margin: 0 0 8px }
  /* something is running: said on the strip, so a closed Activity never hides that work is happening */
  .side-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); display: none; flex: none }
  .side.busy .side-dot { display: block; animation: side-dot 1.4s ease-in-out infinite }
  @keyframes side-dot { 50% { opacity: .3 } }
  @media (prefers-reduced-motion: reduce) { .side.busy .side-dot { animation: none } }
  /* open: over the page, not beside it */
  .side-open .side { position: absolute; top: 0; right: 0; bottom: 0; width: 320px; max-width: 90vw; z-index: 30;
                     cursor: default; box-shadow: -14px 0 34px rgba(0,0,0,.2) }
  .side-open .side .side-body { display: block } .side-open .side .side-f { display: block } .side-open .side .ghost { display: inline }
  .side-open .side-h { writing-mode: horizontal-tb; flex-direction: row; justify-content: flex-start; padding: 12px 14px; border-bottom: 1px solid var(--line) }
  .side-open .side-fold { margin: 0 0 0 4px }
  .with-side.no-side { grid-template-columns: var(--rail-w) minmax(0,1fr) } .no-side > .side { display: none }
  /* a narrow window: no strip; Activity is in the menu (rail.php) */
  @media (max-width: 900px)  { .with-side { grid-template-columns: 1fr } .side { display: none } }
</style>
  <!-- One click away, and the dot says when something is moving. -->
  <aside class="side" aria-label="Recent activity">
    <div class="side-h"><i class="side-dot" title="Something is running"></i>Activity
      <a class="ghost" id="sideMore" href="/db/admin.php#activity">all</a>
      <button type="button" class="side-fold" data-fold="side" data-on="»" data-off="«" data-ton="Close Activity (Esc)" data-toff="Show Activity"></button></div>
    <div class="side-body" id="sideLog"><div class="empty">Nothing yet.</div></div>
    <div class="side-f" id="sideNow">&mdash;</div>
  </aside>
<script>(function () {
  var root = document.documentElement, side = document.querySelector('.side'), b = side.querySelector('[data-fold="side"]');
  var open = function () { return root.classList.contains('side-open'); };
  b.textContent = b.dataset.off; b.title = b.dataset.toff;
  // closed, the whole strip opens it; open, its heading (the button, "all") closes it, and so do a click outside and Esc
  side.onclick = function (ev) { if (!open() || ev.target.closest('.side-h')) window.foldPanel('side'); };
  document.addEventListener('click', function (ev) { if (open() && !ev.target.closest('.side')) window.foldPanel('side'); });
  document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && open()) window.foldPanel('side'); });
})();</script>
<script>
// Everything happening now, at the top of Activity: the same list as the top bar (state.php happening)
window.happeningRows = function (d) {
  var e = function (v) { return String(v == null ? '' : v).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
  var sd = document.querySelector('.side'); if (sd) sd.classList.toggle('busy', !!(d.happening || []).length);   // the strip's dot
  return (d.happening || []).map(function (x) {
    return '<div class="ev"><span class="ico"><span class="spin"></span></span><div class="t">' + e(x.what) + '<small>happening now' + (x.detail ? ' · ' + e(x.detail) : '') + '</small>' +
      (x.pct != null ? '<div class="meter" style="margin:5px 0 0"><i style="width:' + Math.max(2, x.pct) + '%"></i></div>' : '') + '</div></div>'; }).join('');
};
</script>
<?php if ($SIDE_SELF): ?>
<script>
(function () {
  // The same rows as Manage's (admin.php), from the same answer (state.php), every 15 seconds.
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
  var ICO = {in: ['↓', 'ok'], out: ['↑', ''], changed: ['•', ''], check: ['✓', 'ok'], problem: ['!', 'bad'], people: ['☺', '']};
  var ev = function (r) {
    var i = ICO[r.kind] || ICO.changed;
    return '<div class="ev" data-k="' + esc(r.kind) + '"><span class="ico ' + i[1] + '">' + i[0] + '</span><div class="t">' +
      (r.who ? '<b>' + esc(r.who) + '</b> · ' : '') + esc(r.text) + '</div><span class="when">' + esc(String(r.at).slice(5, 16)) + '</span></div>';
  };
  async function draw() {
    if (document.hidden) return;
    try {
      var d = await (await fetch('/db/state.php?t=' + Date.now())).json(), recent = d.recent || [];
      document.getElementById('sideLog').innerHTML = window.happeningRows(d) +
        (recent.length ? recent.slice(0, 12).map(ev).join('') : '<div class="empty">Nothing yet.</div>');
      document.getElementById('sideNow').textContent = d.runner && d.runner.ok ? 'Picking up jobs · checked ' + (d.runner.ago || 'just now')
        : d.runner && d.runner.stopped ? 'Stopped: nothing runs until Start' : 'Not picking up jobs';
    } catch (e) { document.getElementById('sideNow').textContent = 'Could not reach Rushes: ' + e.message; }
  }
  draw(); setInterval(draw, 15000);
})();
</script>
<?php endif; ?>
