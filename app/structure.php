<?php
// structure.php — Reorganize: moving what is already here into the archive's structure.
//
// The structure itself (the word, the shelf, the department list, how a shoot is
// named) is chosen in Setup → Archive structure. This page only moves older folders
// into it, and only after showing you everything first. Relinking an edit project
// afterwards is in Manage → Editors' projects.
$NAV = 'admin';
require_once __DIR__ . '/db/config.php';
require_once __DIR__ . '/db/auth.php';
require_sign_in();

$ONE = shelf_word(); $one = strtolower($ONE);
$e = fn($x) => htmlspecialchars((string)$x);
// the shelf as people read it: never the placeholder for "not chosen yet"
// Show in Finder: offered only on the Mac Rushes runs on, opened from it (db/tidy.php finder_ok())
$FINDER = on_mac() && PHP_OS_FAMILY === 'Darwin' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
$shelf = !shelf_chosen() ? '(the folder chosen in Setup)' : (shelf_is_top() ? (settings()['archive']['label'] ?? 'the archive') : shelf_name());
?><!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Reorganize &middot; <?= $e(settings()['name'] ?? 'Rushes') ?></title>
<?php require __DIR__ . '/head.php'; ?>
<style>
  .dep { display: grid; grid-template-columns: 1fr 1fr auto; gap: 10px; align-items: center;
         padding: 7px 0; border-top: 1px solid var(--line-soft) }
  .dep:first-of-type { border-top: 0 }
  .kinds { display: flex; gap: 8px; flex-wrap: wrap }
  .opt { border: 1px solid var(--line); border-radius: var(--radius); padding: 12px 14px;
         background: var(--bg); cursor: pointer; display: block; position: relative }
  .opt.sm { padding: 8px 14px }
  .opt:has(input:checked) { border-color: var(--accent); background: var(--sel-bg); color: var(--sel-fg) }
  .opt b { display: block; font-size: 13.5px }
  .opt small { color: var(--muted); font-size: 12.5px; line-height: 1.5; display: block; margin-top: 4px }
  .opt:has(input:checked) small { color: var(--sel-fg); opacity: .8 }
  .opt input { position: absolute; opacity: 0; pointer-events: none }
  .pick { display: grid; grid-template-columns: 1fr 1fr; gap: 10px }
  .two-in { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 12px; max-width: 420px }
  @media (max-width: 640px) { .pick { grid-template-columns: 1fr } }
  .dep.new select { color: var(--muted) }
  .dep label.x { font-size: 12.5px; color: var(--muted); white-space: nowrap; cursor: pointer }
  .dep-h { display: grid; grid-template-columns: 1fr 1fr auto; gap: 10px; font-size: 11px;
           text-transform: uppercase; letter-spacing: .07em; color: var(--faint); font-weight: 650;
           margin: 0 0 6px }
  .dep-h span:last-child { width: 62px }
  textarea { width: 100%; min-height: 180px; padding: 10px 12px; font: 13.5px/1.5 var(--font);
             color: var(--fg); background: var(--bg); border: 1px solid var(--line);
             border-radius: var(--radius-sm); resize: vertical }
  .loose { display: flex; flex-wrap: wrap; gap: 8px; margin: 0 }
  .loose span { font-size: 12.5px; padding: 4px 10px; border-radius: 999px;
                border: 1px dashed var(--line); color: var(--muted) }
  .path { font-family: var(--mono); font-size: 13px; background: var(--bg); padding: 10px 12px;
          border-radius: var(--radius-sm); border: 1px solid var(--line) }
  .path b { color: var(--accent-text); font-weight: 600 }
  @media (max-width: 640px) { .dep, .dep-h { grid-template-columns: 1fr } .dep-h { display: none } }
  .tg { display: grid; grid-template-columns: minmax(0,1fr) minmax(240px,340px); gap: 14px; padding: 10px 0;
        border-top: 1px solid var(--line-soft); align-items: start }
  .dep-h.tg { border-top: 0; padding: 0 }
  .tg b { font-size: 13.5px; font-weight: 600; word-break: break-word }
  .tg small { display: block; color: var(--muted); font-size: 12.5px; margin-top: 3px; word-break: break-word }
  .tg.gh { background: var(--bg); border-radius: 8px; padding: 10px 10px; margin-top: 6px; border-top: 0 }
  .gk { padding-left: 26px; border-left: 2px solid var(--line-soft); margin-left: 9px }
  .tw { background: none; border: 0; color: var(--muted); cursor: pointer; font-size: 13px; width: 20px; padding: 0; margin-right: 4px }
  .tag { font-size: 11px; padding: 1px 7px; border-radius: 999px; border: 1px solid var(--line); color: var(--warn); margin-right: 6px; white-space: nowrap }
  .tg small.flag { color: var(--warn, var(--accent-text)) }
  .tg select { width: 100% }
  .tg .to { color: var(--accent-text) }
  .tg .to.stay { color: var(--faint) }
  .run { display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 8px 0;
         border-top: 1px solid var(--line-soft); font-size: 13px }
  .run small { display: block; color: var(--faint); font-size: 11.5px; font-family: var(--mono) }
  @media (max-width: 640px) { .tg { grid-template-columns: 1fr } .dep-h.tg { display: none } }
  .intro .parts { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-top: 12px }
  .intro .parts > div { border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; background: var(--bg) }
  .intro .parts p { margin: 6px 0 0 }
  /* the drag view: what waits on the left, the departments on the right */
  .views { display: flex; gap: 2px; margin: 0 0 16px; border-bottom: 1px solid var(--line) }
  .views button { border: 0; border-bottom: 2px solid transparent; margin-bottom: -1px; background: none; color: var(--muted); padding: 9px 14px 8px;
                  font: inherit; font-size: 13.5px; font-weight: 550; cursor: pointer; display: inline-flex; gap: 6px; align-items: center }
  .views button:hover { color: var(--fg) }
  .views button.on { color: var(--fg); border-bottom-color: var(--accent) }
  .views .infotip { position: relative; font-weight: 400 }
  /* File in (0.18.30): one question at a time; big groups answered once; what is ready, always in view */
  .fq { border: 1px solid var(--line); border-radius: var(--radius); padding: 16px 18px; background: var(--bg) }
  .fq h3 { margin: 0; font-size: 18px; font-weight: 650; overflow-wrap: anywhere } .fq .hd { display: flex; gap: 12px; align-items: flex-start } .fq .hd > div { flex: 1; min-width: 0 }
  .fq small { display: block; color: var(--muted); font-size: 12.5px; margin-top: 3px } .fq small.dup { color: var(--warn) }
  .fq .names { margin: 12px 0; padding: 10px 14px; list-style: none; background: var(--raised); border-radius: 6px; font-size: 13px; line-height: 1.7; overflow-wrap: anywhere } .fq .names .note { margin: 0 }
  .fq .qs { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin: 8px 0 0 } .fq select { width: auto; max-width: 270px; padding: 6px 8px; font-size: 13px }
  .fq .ft { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; border-top: 1px solid var(--line-soft); margin-top: 14px; padding-top: 12px }
  #fqTop { display: flex; gap: 12px; align-items: baseline; flex-wrap: wrap; margin: 0 0 10px; font-size: 13.5px; min-height: 22px } #fqTop > :first-child { flex: 1 }
  .fg { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; padding: 10px 0; border-top: 1px solid var(--line-soft); font-size: 13.5px } .fg > span { flex: 1; min-width: 220px } .fg small { display: block; color: var(--muted); font-size: 12.5px }
  #fgHead { margin: 22px 0 4px; font-size: 14.5px; font-weight: 650 }
  #dvReady { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; border: 1px solid var(--line); border-radius: var(--radius); padding: 12px 18px; margin: 18px 0 0; background: var(--surface); position: sticky; bottom: 10px; z-index: 2 } #dvReady > div { flex: 1; min-width: 220px; font-size: 14px }
  #dvHand { margin: 14px 0 0; border-top: 1px solid var(--line-soft); padding-top: 10px }
  #dvHand > summary { cursor: pointer; font-size: 13.5px; font-weight: 600; margin-bottom: 10px }
  #dvHand > summary small { font-weight: 400; color: var(--muted); margin-left: 8px }
  .dv { display: grid; grid-template-columns: minmax(0,1fr) minmax(0,1.35fr); gap: 14px; align-items: start }
  @media (max-width: 900px) { .dv { grid-template-columns: 1fr } }
  .pane { border: 1px solid var(--line); border-radius: 10px; background: var(--bg); min-height: 200px; max-height: 72vh; overflow: auto }
  .pane > header { position: sticky; top: 0; background: var(--bg); padding: 10px 12px 8px; border-bottom: 1px solid var(--line-soft); z-index: 1 }
  .pane > header b { font-size: 13px } .pane > header small { display: block; color: var(--muted); font-size: 12px; margin-top: 2px }
  .pane.over { border-color: var(--accent) }
  .nd { display: flex; align-items: center; gap: 6px; padding: 5px 10px; border-top: 1px solid var(--line-soft); font-size: 13px; cursor: grab; flex-wrap: wrap }
  .nd:hover { background: var(--raised) } .nd.loose { cursor: default; color: var(--faint) }
  .nd .nm { flex: 1; min-width: 120px; word-break: break-word } .nd small { color: var(--muted); font-size: 11.5px; white-space: nowrap }
  .nd .tw { flex: none } .nd select { font-size: 12px; max-width: 220px }
  .sg { font-size: 11px; border: 1px dashed var(--accent); color: var(--accent-text); border-radius: 999px; padding: 1px 8px; background: none; cursor: pointer; white-space: nowrap }
  .mv { font-size: 11.5px; background: none; border: 0; color: var(--muted); cursor: pointer; text-decoration: underline; padding: 0 }
  .db { border-top: 1px solid var(--line-soft); padding: 8px 12px 10px }
  .db.over { background: var(--sel-bg) } .db > b { font-size: 13px; display: block }
  .db .dz { font-size: 12px; color: var(--faint); margin-top: 2px }
  .pl { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 6px; padding: 6px 8px; border-radius: 7px; background: var(--raised); font-size: 12.5px; cursor: grab }
  .pl .nm { flex: 1; min-width: 140px; word-break: break-word } .pl small { color: var(--muted); font-size: 11.5px; display: block }
  .pl label { font-size: 11.5px; color: var(--muted); white-space: nowrap; cursor: pointer }
  .pl .x { background: none; border: 0; color: var(--muted); cursor: pointer; font-size: 14px; padding: 0 2px }
  .crumb { display: block; font-size: 12px; overflow-wrap: anywhere; word-break: normal; line-height: 1.5 } .crumb b { color: var(--fg) } .crumb .sep { color: var(--faint); margin: 0 4px }
  .drv { font-size: 11px; border: 1px solid var(--line); border-radius: 5px; padding: 0 6px; color: var(--muted); white-space: nowrap }
  .lnk2 { background: none; border: 0; color: var(--accent-text); cursor: pointer; font-size: 12px; text-decoration: underline; padding: 0 }
  .nd.flash { outline: 2px solid var(--accent); outline-offset: -2px }
  /* both sides as folder trees: each level indented under its parent, with a guide line down the side */
  .kids { margin-left: 17px; border-left: 1px solid var(--line); }
  .fi { width: 15px; height: 15px; flex: none; color: var(--muted) } .fi.d { color: var(--accent-text) } .fi.q { opacity: .55 }
  .nd { border-top: 0 }
  .dh { display: flex; align-items: center; gap: 8px; padding: 9px 12px; border-top: 1px solid var(--line-soft); font-size: 14px; font-weight: 650; cursor: default }
  .dh small { margin-left: auto; font-weight: 400; color: var(--muted); font-size: 12px; white-space: nowrap }
  .db { border-top: 0; padding: 0 } .db.over > .dh { background: var(--sel-bg) } .db.empty .dh { font-weight: 500; color: var(--muted); font-size: 13px; padding-top: 6px; padding-bottom: 6px }
  .db > .kids { margin: 0 12px 8px 22px }
  .tr { display: flex; gap: 8px; align-items: flex-start; padding: 6px 8px 6px 10px; font-size: 13px; position: relative }
  .tr::before { content: ''; position: absolute; left: 0; top: 15px; width: 8px; border-top: 1px solid var(--line) }
  .tr .nm { flex: 1 1 0; min-width: 0 } .tr > .tw { margin-top: 1px }
  .acts { display: flex; gap: 8px; align-items: center; flex: none; flex-wrap: nowrap }
  .nd .nm { flex: 1 1 140px; min-width: 0 } .nd .acts { margin-left: auto } .tr .nm > b { font-weight: 600 } .tr small { display: block; color: var(--muted); font-size: 11.5px; margin-top: 2px }
  .tr.pl { cursor: grab; background: none; margin: 0; border-radius: 0 }
  .tr.sug .nm > b { font-weight: 500; color: var(--muted) } .tr.sug .nm > b::after { content: ' ?' }
  .tr input.nmin { display: inline-block; font: inherit; font-size: 12px; height: auto; min-height: 0; padding: 2px 6px; margin: 0 0 0 4px; width: 200px; max-width: 100%; color: var(--fg); background: var(--bg); border: 1px solid var(--line); border-radius: 5px }
  .tag2 { font-size: 10.5px; border: 1px solid var(--line); border-radius: 999px; padding: 0 6px; color: var(--muted); margin-left: 6px; font-weight: 400 }
  .sublab { font-size: 10.5px; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); padding: 8px 10px 2px }
  .fbar { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-bottom: 10px }
  .fwins { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 12px }
  .fwin { min-width: 0 }
  .fwin { border: 1px solid var(--line); border-radius: 10px; background: var(--bg); overflow: hidden }
  .fwin > header { display: flex; gap: 8px; align-items: center; padding: 6px 10px; border-bottom: 1px solid var(--line-soft); font-size: 12.5px }
  .fwin > header select { font: inherit; font-size: 12.5px; padding: 3px 6px; height: auto; min-height: 0; border: 1px solid var(--line); border-radius: 5px; background: var(--bg); color: var(--fg) }
  .fwin > header .ro { color: var(--muted) } .fwin > header .x { margin-left: auto }
  .fcols { display: flex; overflow-x: auto; height: 46vh; min-height: 200px }
  /* sizes, as in Finder: the line after a column (drag it; double-click fits the longest name), a window's bottom
     edge, and the line between two windows; remembered in this browser */
  .fgrip { flex: none; width: 7px; margin: 0 -4px 0 -3px; cursor: col-resize; position: relative; z-index: 2 }
  .fgrip:hover, .fgrip.on { background: var(--accent); opacity: .5 }
  .fhgrip { height: 6px; cursor: row-resize; border-top: 1px solid var(--line-soft) } .fhgrip:hover, .fhgrip.on { background: var(--accent); opacity: .5 }
  .fvgrip { cursor: col-resize; border-radius: 4px } .fvgrip:hover, .fvgrip.on { background: var(--accent); opacity: .4 }
  .fwins.sized { gap: 0 } .fwins.sized .fvgrip { width: 12px }
  @media (max-width: 900px) { .fwins.sized { grid-template-columns: 1fr !important } .fwins.sized .fvgrip { display: none } }
  .fcol { flex: none; width: 220px; border-right: 1px solid var(--line-soft); overflow-y: auto; padding: 3px 0 }
  .fcol.over { background: var(--ok-bg) }
  .fr { display: flex; align-items: center; gap: 7px; padding: 3px 10px; margin: 0 4px; border-radius: 5px; font-size: 13px; cursor: default; user-select: none; white-space: nowrap }
  .fr .n { flex: 1; overflow: hidden; text-overflow: ellipsis } .fr small { color: var(--muted); font-size: 11px } .fr .gt { color: var(--faint) }
  .fr .ic { width: 16px; text-align: center; color: var(--muted) } .fr.d .ic { color: var(--accent-text) }
  .fr.open { background: var(--line-soft) } .fr.sel { background: var(--accent); color: var(--accent-fg) } .fr.sel small, .fr.sel .ic, .fr.sel .gt { color: var(--accent-fg) }
  .fr.over { outline: 2px solid var(--accent); outline-offset: -2px }
  .fr.empty { color: var(--faint) } .fr .pl { font-size: 10px; color: var(--accent-text) } .fr.sel .pl { color: var(--accent-fg) }
  .fr small.zero { color: var(--bad); font-weight: 600 } .fr.sel small.zero { color: var(--accent-fg) }
  .finfo { width: 280px; padding: 12px 14px; font-size: 12.5px }
  .fi-n { font-weight: 650; font-size: 13.5px; word-break: break-word; margin-bottom: 8px }
  .fi-k { color: var(--muted); font-size: 11px; text-transform: uppercase; letter-spacing: .05em; margin-top: 8px }
  .fi-e summary { cursor: pointer; color: var(--accent-text); font-size: 12px; margin-top: 4px } .fi-e div { font-size: 11.5px; color: var(--muted); word-break: break-all; padding: 1px 0 }
  .fi-v { word-break: break-word } .fi-v.warn { color: var(--warn) } .fi-v.bad { color: var(--bad); font-weight: 600 } .fi-v small { color: var(--muted) }
  .fpath { padding: 4px 10px; font-size: 11.5px; color: var(--muted); border-top: 1px solid var(--line-soft); white-space: nowrap; overflow: hidden; text-overflow: ellipsis }
  .fplay { position: fixed; inset: 0; z-index: 60; background: rgba(0,0,0,.7); display: flex; align-items: center; justify-content: center }
  .fplay video { max-width: 86vw; max-height: 80vh; background: #000; border-radius: 6px }
  .fplay p { position: absolute; bottom: 20px; color: #fff; font-size: 13px }
  .review { margin-top: 14px; padding: 14px 16px; border: 1px solid var(--line); border-radius: 10px; background: var(--bg) }
  .review .rh { font-size: 11px; text-transform: uppercase; letter-spacing: .07em; color: var(--accent-text); font-weight: 650; margin-bottom: 4px }
  .review > b { font-size: 15px }
  .egs { margin-top: 8px } .egs summary { cursor: pointer; font-size: 12.5px; color: var(--muted) }
  .eg { font-family: var(--mono); font-size: 11.5px; color: var(--muted); margin: 6px 0 0; line-height: 1.6; word-break: break-word }
  h3.part { font-size: 12px; text-transform: uppercase; letter-spacing: .08em; color: var(--muted); margin: 26px 0 10px }
</style>

<div class="app">
<div class="with-rail with-side">
<?php $RAIL = 'structure'; require __DIR__ . '/db/rail.php'; ?>

  <main class="work">
  <div class="pad form">
    <div id="dvBar"></div>
    <!-- the page's name is said once, by the bar on top (drive › page); here, one sentence saying what it is for -->
    <div class="head"><span class="sub" id="pgWhat"></span></div>

    <?php if (!shelf_chosen()): ?>
      <div class="banner warn"><div class="txt"><b>The archive's structure is not set yet.</b>
        Say which folder your <?= $e(strtolower(shelf_word(true))) ?> live in, in <a href="/setup.php#plan">Setup → Archive structure</a>; the tidy-up moves folders into it.</div></div>
    <?php endif; ?>
    <!-- ══ the tidy-up ══ -->
    <div class="grp" id="tidy">
      <?php $tipR = fn($t) => '<span class="infotip" tabindex="0" data-tip="' . htmlspecialchars($t, ENT_QUOTES) . '">i</span>'; ?>
      <!-- three ways to work on the same structure: tabs, each showing its own part of the page -->
      <div class="views" role="tablist" hidden>
        <button type="button" role="tab" data-view="drag">File in <?= $tipR('Folders that are not organized yet, filed into a ' . strtolower($one) . ': Rushes suggests where each goes, you check, and Move files them all, under their year. For a copy, where each file goes is read from where it came from. Nothing moves until you press Move; every move is recorded so Premiere projects can be relinked, and a tidy-up can be put back.') ?></button>
        <button type="button" role="tab" data-view="tidy">Tidy up <?= $tipR('The archive as Finder shows it: drag to move, right-click to rename, make a folder or move to Recently Removed. Each change happens at once, is recorded, and Undo puts it back. Nothing is copied: a move inside the archive is a rename on the drive.') ?></button>
        <button type="button" role="tab" data-view="list">As a list <?= $tipR('The same as File in, worked out for every folder at once, as a list to tick.') ?></button>
      </div>
      <div id="tWait" class="banner warn" hidden><div class="txt"></div></div>

      <!-- ══ Drag and drop: folders from the left onto a <?= $e($one) ?> on the right. Nothing moves until Move. ══ -->
      <div id="dragView" hidden>
        <!-- one question at a time (0.18.30), then the big groups, then what is ready to move -->
        <div id="fqTop"></div>
        <div id="fqCard" class="load"></div>
        <div id="fgHead" hidden>Big groups, answered once</div>
        <div id="fgRows"></div>
        <details id="dvHand"><summary>Place yourself <small id="dvHandN"></small></summary>
        <p class="note" style="margin:0 0 10px">Every folder that is not filed yet, and what you answered so far. Drag a folder from the left to where it belongs.</p>
        <div class="dv">
          <div class="pane" id="dvL"><header><b>Where it is now</b><small>Folders in the archive that are not organized yet. Open one to see what is inside; drag any folder to the right. Once placed, it leaves this side.</small><small id="dvLeft" style="color:var(--fg);margin-top:4px"></small></header>
            <div id="dvTree"><p class="note" style="margin:10px 12px">Looking &hellip;</p></div></div>
          <div class="pane" id="dvR"><header><b>Where it will go &middot; <?= $e($shelf) ?></b><small><b>Nothing has moved yet.</b> What is under a <?= $e($one) ?> moves there when you press Review and move. Take out what does not belong.</small></header>
            <div id="dvDepts"></div></div>
        </div>
        <p class="note" style="margin:10px 0 0">The same, worked out for every folder at once: <a href="#list">As a list</a>.</p>
        </details>
        <div id="dvReady"><div><b id="dvReadyN"></b><br><span class="note" id="dvSum">Nothing has moved yet</span></div>
          <button class="btn" type="button" id="dvAsk" disabled>Review and move</button></div>
        <!-- the review: a calm summary, not a warning; the examples folded, labelled for what they are -->
        <div id="dvSure" class="review" hidden>
          <div class="rh">Ready to move</div>
          <b id="dvSureWhat"></b>
          <p id="dvSureMore" class="note" style="margin:4px 0 0"></p>
          <details class="egs"><summary>Examples: where one file from each of a few folders will go</summary><div class="eg" id="dvEg"></div></details>
          <p class="note" style="margin:8px 0 0">The helper on <span class="tHelper"></span> moves them one file at a time, never over another file. Every move is written down and can be put back.</p>
          <div class="btns" style="margin-top:10px">
            <button class="btn" type="button" id="dvYes">Yes, move them</button>
            <button class="btn quiet" type="button" id="dvNo">Not yet</button>
          </div></div>
      </div>

      <!-- ══ Tidy up: inside the structure. Changes are planned here; nothing moves until Apply. ══ -->
      <!-- ══ Tidy up: the archive as Finder shows it (db/browse.php). Each change happens at once, as in Finder. ══ -->
      <div id="tuView" hidden>
        <div class="fbar">
          <button class="btn quiet" type="button" id="fUndo" disabled>Undo</button>
          <button class="btn quiet" type="button" id="fAdd">Add a window</button>
          <span class="note" id="fSaid">Drag onto a folder to move, as in Finder. Right-click for more; ⌘⌫ moves to Recently Removed (pick it in a window’s list to drag things back); Space plays a clip with a preview.</span>
        </div>
        <div id="fAsk" class="banner warn" hidden><div class="txt"></div></div>
        <div class="fwins load" id="fWins"></div>
      </div>

      <div id="listView" hidden>
      <p class="note" style="margin:0 0 10px"><a href="#filein">‹ File in</a></p>
      <div id="tList"><p class="note" style="margin:0">Looking at what is not in a job folder yet &hellip;</p></div>
      <div id="tGo" class="btns" style="margin-top:14px" hidden>
        <button class="btn" type="button" id="tAsk"></button>
        <span class="note" id="tSum"></span>
      </div>
      <div id="tSure" class="banner warn" hidden><div class="txt">
        <b id="tSureWhat"></b>
        The helper on <span class="tHelper"></span> moves them one file at a time, never over another
        file and never while its folder is still being copied. It shows its progress in the top bar.
        <div class="btns" style="margin-top:10px">
          <button class="btn" type="button" id="tYes">Yes, move them</button>
          <button class="btn quiet" type="button" id="tNo">Not yet</button>
        </div></div></div>
      </div>
      <div id="tRuns"></div>
    </div>

    <script>
  // the drive this page was opened for (?drive=, from its page or its menu), else the archive
  var DRV = <?= json_encode(rtrim((string)($_GET['drive'] ?? archive_dir()), '/')) ?>;
</script>
<script>
    (function () {
      var SHELF = <?= json_encode($shelf, JSON_UNESCAPED_UNICODE) ?>, data = null, tops = [];
      var $ = function (id) { return document.getElementById(id); };
      var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
      var size = function (b) { return b >= 1e12 ? (b / 1e12).toFixed(1) + ' TB' : b >= 1e9 ? Math.round(b / 1e9) + ' GB' : Math.max(1, Math.round(b / 1e6)) + ' MB'; };
      var num = function (n) { return n.toLocaleString(); };
      var ONE = <?= json_encode($one) ?>;
      // a long file name, shortened in the middle so the row stays one line (the whole name shows on hover)
      var mid = function (t) { return t.length > 56 ? t.slice(0, 22) + '…' + t.slice(-30) : t; };
      var shown = function (r) {       // share / Departments / Parks & Recreation / 2024
        var from = r.root.slice(0, r.root.lastIndexOf('/') + 1);
        return r.key.slice(from.length).split('/').join(' / ');
      };
      var dest = function (r, dept) {
        var d = data.depts.filter(function (x) { return x.name === dept; })[0];
        if (!d) return '';
        // as tidy.php dest_for(): a drive copied onto the shelf files its folders, not its own name; the year
        // (from the folder's name or its clips' dates) goes between the department and the folder
        var tail = r.base !== '' ? r.key.slice(r.base.length)
                 : r.flat ? '/' + r.key.split('/').pop()
                 : '/' + (r.key.slice(r.root.length + 1) || r.root.split('/').pop());
        return (SHELF + '/' + d.folder + (r.year ? '/' + r.year : '') + tail).split('/').join(' / ');
      };

      function sum() {
        var n = 0, b = 0, rows = 0;
        data.groups.forEach(function (r, i) {
          var v = $('tp' + i).value;
          $('td' + i).innerHTML = v ? '&rarr; ' + esc(dest(r, v)) : (r.here ? 'stays where it is' : 'stays in ARCHIVE');
          $('td' + i).className = 'to' + (v ? '' : ' stay');
          if (v) { n += r.n; b += r.bytes; rows++; }
        });
        tops.forEach(function (g, gi) {
          if (g.rows.length === 1 || !$('tg' + gi)) return;
          var vs = g.rows.map(function (i) { return $('tp' + i).value; }), same = vs.every(function (v) { return v === vs[0]; });
          $('tg' + gi).value = same ? vs[0] : '*';
          $('tgd' + gi).innerHTML = !same ? 'different for each folder: open it to see'
            : vs[0] ? '&rarr; ' + esc(SHELF + ' / ' + (data.depts.filter(function (x) { return x.name === vs[0]; })[0] || {}).folder) + ' / …' : 'they stay where they are';
          $('tgd' + gi).className = 'to' + (same && !vs[0] ? ' stay' : '');
        });
        $('tGo').hidden = !data.groups.length;
        $('tAsk').disabled = !n;
        $('tAsk').textContent = n ? 'Move ' + num(n) + ' files (' + size(b) + ')' : 'Nothing picked to move';
        $('tSum').textContent = n ? 'from ' + rows + ' folder' + (rows > 1 ? 's' : '') + '. Asks first.' : '';
        $('tSure').hidden = true;
        return {n: n, b: b, rows: rows};
      }

      function draw(d) {
        data = d;
        document.querySelectorAll('.tHelper').forEach(function (x) { x.textContent = d.helper; });
        $('tWait').hidden = !d.waiting.length;
        $('tWait').querySelector('.txt').innerHTML = d.waiting.length
          ? '<b>A tidy-up is waiting for the helper.</b> It runs next, before any copy, as soon as the helper on '
            + esc(d.helper) + ' is running. Moving more now adds another one behind it.' : '';
        if (!d.groups.length) {
          $('tList').innerHTML = '<p class="note" style="margin:0">' + (d.records
            ? 'Nothing to tidy &mdash; everything the copies brought in is on the shelf already, and nothing else is outside it.'
            : 'Nothing to tidy: nothing is outside the shelf, and no copy has written a record yet.') + '</p>';
        } else {
          var opts = d.depts.map(function (x) {
            return '<option value="' + esc(x.name) + '">' + esc(x.name) + '</option>'; }).join('');
          var none = d.groups.filter(function (r) { return !r.dept; }).length;
          var row = function (i) {
            var r = d.groups[i];
            return '<div class="tg' + (r.busy ? ' busy' : '') + '"><div><b>' + esc(shown(r)) + '</b>'
              + '<small>' + (r.dept ? '' : '<span class="tag">no ' + ONE + '</span>') + (r.here ? 'already in the archive · ' : 'copied in · ') + num(r.n) + ' file' + (r.n > 1 ? 's' : '') + ' · ' + size(r.bytes)
              + (r.eg ? ' · <span title="' + esc(r.eg) + '">e.g. …' + esc(mid(r.eg)) + '</span>' : '') + '</small>'
              + (r.here ? '<small>' + (r.year ? '<b>' + esc(r.year) + '</b> · ' : 'no year · ') + esc(r.year_why || '') + '</small>' : '')
              + (r.busy ? '<small class="flag">Still being copied &mdash; those files wait for the next tidy-up.</small>' : '')
              + '</div><div><select id="tp' + i + '" aria-label="Goes to"><option value="">— leave it '
              + (r.here ? 'where it is' : 'in ARCHIVE') + ' —</option>' + opts + '</select>'
              + '<small id="td' + i + '" class="to"></small></div></div>';
          };
          tops = []; var byTop = {};
          d.groups.forEach(function (r, i) {
            var k = shown(r).split(' / ').slice(0, 2).join(' / ');
            if (!(k in byTop)) { byTop[k] = tops.length; tops.push({name: k, rows: []}); }
            tops[byTop[k]].rows.push(i);
          });
          $('tList').innerHTML = (none ? '<p class="note" style="margin:0 0 10px"><span class="tag">no ' + ONE + '</span> ' + num(none) + ' of these folders have no ' + ONE
              + ' in their path: pick one for each, or leave it where it is.</p>' : '')
            + '<div class="dep-h tg"><span>Came from</span><span>Goes to</span></div>'
            // One line per top folder (T7 / KITE FEST), folded, with one "Goes to" for all of
            // it; opened only when its folders need to go different ways.
            + tops.map(function (g, gi) {
              if (g.rows.length === 1) return row(g.rows[0]);
              var n = 0, b = 0, nd = 0;
              g.rows.forEach(function (i) { n += d.groups[i].n; b += d.groups[i].bytes; nd += d.groups[i].dept ? 0 : 1; });
              return '<div class="tg gh"><div><button type="button" class="tw" aria-expanded="false" data-g="' + gi + '">▸</button>'
                + '<b>' + esc(g.name) + '</b><small>' + (nd ? '<span class="tag">' + (nd === g.rows.length ? 'no ' + ONE : nd + ' with no ' + ONE) + '</span>' : '')
                + g.rows.length + ' folders · ' + num(n) + ' files · ' + size(b) + '</small></div>'
                + '<div><select id="tg' + gi + '" aria-label="Goes to, all of it"><option value="">— leave them where they are —</option>' + opts
                + '<option value="*" disabled>— different for each (open it) —</option></select><small id="tgd' + gi + '" class="to"></small></div></div>'
                + '<div class="gk" id="gk' + gi + '" hidden>' + g.rows.map(row).join('') + '</div>';
            }).join('');
          d.groups.forEach(function (r, i) { $('tp' + i).value = r.dept || ''; $('tp' + i).onchange = sum; });
          tops.forEach(function (g, gi) {
            if (g.rows.length === 1) return;
            $('tg' + gi).onchange = function () {          // the whole top folder at once
              var v = this.value; g.rows.forEach(function (i) { $('tp' + i).value = v; }); sum();
            };
          });
          $('tList').querySelectorAll('.tw').forEach(function (t) {
            t.onclick = function () {
              var open = t.getAttribute('aria-expanded') !== 'true';
              t.setAttribute('aria-expanded', open); t.textContent = open ? '▾' : '▸'; $('gk' + t.dataset.g).hidden = !open;
            };
          });
        }
        $('tRuns').innerHTML = d.runs.length ? '<p style="margin:18px 0 6px;color:var(--fg);font-size:13px"><b>Done so far</b></p>'
          + d.runs.map(function (r) {
            return '<div class="run"><span>' + esc(r.ago) + ' &mdash; ' + num(r.moved) + ' moved (' + size(r.bytes) + ')'
              + (r.left ? ', ' + num(r.left) + ' left where they were' : '') + '<small>' + esc(r.record) + '</small></span>'
              + (r.undone ? '<span class="note">put back</span>'
                          : '<button class="btn quiet sm" type="button" data-undo="' + esc(r.record) + '" data-what="' + num(r.moved) + ' files (' + size(r.bytes) + ')">Put back</button>') + '</div>';
          }).join('') : '';
        if (d.groups.length) sum(); else $('tGo').hidden = true;
      }

      function load() {
        fetch('/db/tidy.php?t=' + Date.now()).then(function (r) { return r.json(); }).then(function (d) {
          if (d.error) throw new Error(d.error);
          draw(d);
        }).catch(function (e) {
          $('tList').innerHTML = '<div class="banner bad"><div class="txt"><b>Could not read the records.</b> ' + esc(e.message) + '</div></div>';
        });
      }

      function post(body, done) {
        fetch('/db/tidy.php', {method: 'POST', body: body}).then(function (r) { return r.json(); }).then(function (d) {
          if (d.error) throw new Error(d.error);
          done(d); (window.tidyRefresh || load)();
        }).catch(function (e) {
          $('tWait').hidden = false; $('tWait').className = 'banner bad';
          $('tWait').querySelector('.txt').innerHTML = '<b>Nothing was queued.</b> ' + esc(e.message);
        });
      }

      $('tAsk').onclick = function () {
        var s = sum();
        $('tSureWhat').textContent = 'Move ' + num(s.n) + ' files (' + size(s.b) + ') from ' + s.rows + ' folder' + (s.rows > 1 ? 's' : '') + ' onto ' + SHELF + '?';
        $('tSure').hidden = false; $('tYes').focus();
      };
      $('tNo').onclick = function () { $('tSure').hidden = true; };
      $('tYes').onclick = function () {
        var f = new FormData(), picks = {}; f.append('go', '1');
        data.groups.forEach(function (r, i) { if ($('tp' + i).value) picks[r.key] = $('tp' + i).value; });
        f.append('picks', JSON.stringify(picks));
        $('tYes').disabled = true; $('tYes').textContent = 'Queuing…';
        post(f, function (d) {
          $('tYes').disabled = false; $('tYes').textContent = 'Yes, move them';
          $('tWait').className = 'banner ok'; $('tWait').hidden = false;
          $('tWait').querySelector('.txt').innerHTML = '<b>Queued ✓</b> ' + num(d.files) + ' files. The helper on ' + esc(data.helper) + ' does it next &mdash; watch the top bar.';
        });
      };
      $('tRuns').onclick = function (ev) {
        var b = ev.target.closest('[data-undo]'); if (!b) return;
        // one press started 318,793 files on their way back, months later (before 0.18.30)
        window.askFirst({ title: 'Put ' + b.dataset.what + ' back?', body: 'Every file of that move goes back to the folder it was in before. Use it only to undo the whole move.', go: 'Put back' }).then(function (yes) {
          if (!yes) return;
          var f = new FormData(); f.append('undo', b.dataset.undo);
          b.disabled = true; b.textContent = 'Queuing…';
          post(f, function () { b.textContent = 'Queued ✓'; });
        });
      };
      window.tidyList = load;          // the list works out every row's year: read only when it is shown
    })();
    </script>
    <script>
    (function () {
      // ══ Tidy up (db/browse.php): Finder's column view, in windows side by side. A drag onto a folder moves
      // at once, as in Finder; right-click for Rename, New folder, Show in Finder; Undo puts the last change back.
      // Each window remembers where it was (this browser only).
      var $ = function (id) { return document.getElementById(id); };
      var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
      var size = function (b) { return b == null ? '' : b === 0 ? 'Zero bytes' : b >= 1e12 ? (b / 1e12).toFixed(1) + ' TB' : b >= 1e9 ? (b / 1e9).toFixed(1) + ' GB' : b >= 1e6 ? Math.round(b / 1e6) + ' MB' : Math.max(1, Math.round(b / 1e3)) + ' KB'; };
      var KEY = 'rushes-finder', roots = [], finder = false, previews = false, wins = [], cache = {}, menu = null, busy = window.rushesBusy = false;
      var VIDEO = /\.(mxf|mov|mp4|avi|mts|m4v|braw|r3d)$/i;
      var get = function (q) { return fetch('/db/browse.php?' + q + '&t=' + Date.now()).then(function (r) { return r.json(); })
        .then(function (d) { if (d.error) throw new Error(d.error); return d; }); };
      var post = function (o) { var f = new URLSearchParams(o); return fetch('/db/browse.php', { method: 'POST', body: f }).then(function (r) { return r.json(); })
        .then(function (d) { if (d.error) throw new Error(d.error); return d; }); };
      var save = function () { try { localStorage.setItem(KEY, JSON.stringify(wins.map(function (w) { return w.open; }))); } catch (e) {} };
      // the sizes: each window's column widths (by depth), the windows' height, and how the width is shared between them
      var SZ = { cw: [], h: 0, fr: [] };
      try { SZ = Object.assign(SZ, JSON.parse(localStorage.getItem(KEY + '-size') || '{}')); } catch (e) {}
      var saveSize = function () { try { localStorage.setItem(KEY + '-size', JSON.stringify(SZ)); } catch (e) {} };
      // a drag: f(dx, dy) as the pointer moves, done() once it is let go
      var dragging = function (e, el, f, done) {
        e.preventDefault(); var x0 = e.clientX, y0 = e.clientY; el.classList.add('on'); document.body.style.userSelect = 'none';
        var mv = function (ev) { f(ev.clientX - x0, ev.clientY - y0); };
        var up = function () { removeEventListener('pointermove', mv); removeEventListener('pointerup', up); el.classList.remove('on'); document.body.style.userSelect = ''; done(); };
        addEventListener('pointermove', mv); addEventListener('pointerup', up);
      };
      // the windows side by side, the line between each two dragged to share the width differently
      function layout() {
        var box = $('fWins'), ws = [].slice.call(box.querySelectorAll(':scope > .fwin'));
        box.querySelectorAll(':scope > .fvgrip').forEach(function (g) { g.remove(); });
        if (ws.length < 2) { box.classList.remove('sized'); box.style.gridTemplateColumns = ''; return; }
        if (SZ.fr.length !== ws.length) SZ.fr = ws.map(function () { return 1; });
        box.classList.add('sized');
        box.style.gridTemplateColumns = SZ.fr.map(function (f) { return 'minmax(0,' + f + 'fr)'; }).join(' 12px ');
        ws.slice(0, -1).forEach(function (w, i) {
          var g = document.createElement('div'); g.className = 'fvgrip'; g.title = 'Drag to share the width differently; double-click: half and half';
          w.after(g);
          g.onpointerdown = function (e) {
            var a = ws[i].offsetWidth, b = ws[i + 1].offsetWidth, fa = SZ.fr[i], fb = SZ.fr[i + 1];
            dragging(e, g, function (dx) {
              var na = Math.max(260, Math.min(a + b - 260, a + dx));
              SZ.fr[i] = (fa + fb) * na / (a + b); SZ.fr[i + 1] = (fa + fb) - SZ.fr[i];
              box.style.gridTemplateColumns = SZ.fr.map(function (f) { return 'minmax(0,' + f + 'fr)'; }).join(' 12px ');
            }, saveSize);
          };
          g.ondblclick = function () { var t = SZ.fr[i] + SZ.fr[i + 1]; SZ.fr[i] = SZ.fr[i + 1] = t / 2; saveSize(); layout(); };
        });
      }
      var said = function (html, bad) { $('fSaid').innerHTML = html; $('fSaid').className = 'note' + (bad ? ' bad' : ''); };
      var rootOf = function (p) { return roots.filter(function (r) { return p === r.path || p.indexOf(r.path + '/') === 0; }).sort(function (a, b) { return b.path.length - a.path.length; })[0]; };

      // a folder's contents, kept until something changes
      function list(dir) {
        if (cache[dir]) return Promise.resolve(cache[dir]);
        return get('dir=' + encodeURIComponent(dir)).then(function (d) { cache[dir] = d; return d; });
      }
      // ── one window: the folders open in it, left to right, and what is selected in the last one ──
      function Win(open) { this.open = open; this.sel = {}; this.anchor = null; }
      Win.prototype.draw = function () {
        var w = this, i = wins.indexOf(w), el = w.el, root = rootOf(w.open[0]) || roots[0];
        if (!el) {
          el = w.el = document.createElement('div'); el.className = 'fwin';
          $('fWins').appendChild(el);
        }
        el.innerHTML = '<header><select>' + roots.map(function (r) {
            return '<option value="' + esc(r.path) + '"' + (r === root ? ' selected' : '') + (r.here ? '' : ' disabled') + '>' + esc(r.name) + (r.hold ? '' : r.archive ? ' · the archive' : r.here ? ' · looked at only' : ' · not plugged in') + '</option>'; }).join('') +
          '</select>' + (root && root.hold ? '<span class="ro">Drag back out to recover.</span>' : root && !root.archive ? '<span class="ro">Nothing on this drive changes here.</span>' : '') +
          (wins.length > 1 ? '<button class="lnk x" type="button">Close</button>' : '') + '</header>' +
          '<div class="fcols"' + (SZ.h ? ' style="height:' + SZ.h + 'px"' : '') + '></div><div class="fhgrip" title="Drag to make the windows taller or shorter"></div><div class="fpath"></div>';
        el.querySelector('select').onchange = function () { w.open = [this.value]; w.sel = {}; save(); w.draw(); };
        var x = el.querySelector('.x'); if (x) x.onclick = function () { SZ.cw.splice(wins.indexOf(w), 1); SZ.fr = []; saveSize(); wins.splice(wins.indexOf(w), 1); el.remove(); save(); wins.forEach(function (v) { v.draw(); }); };
        var cols = el.querySelector('.fcols');
        // the bottom edge: every window the same height, side by side
        el.querySelector('.fhgrip').onpointerdown = function (e) {
          var h0 = cols.offsetHeight, g = this;
          dragging(e, g, function (dx, dy) { SZ.h = Math.max(200, Math.min(innerHeight * 0.9, h0 + dy)); $('fWins').querySelectorAll('.fcols').forEach(function (c) { c.style.height = SZ.h + 'px'; }); }, saveSize);
        };
        var cw = SZ.cw[i] = SZ.cw[i] || [];
        el.querySelector('.fpath').textContent = w.open[w.open.length - 1].replace(root ? root.path : '', root ? root.name : '').split('/').join(' › ');
        w.open.forEach(function (dir, k) {
          var c = document.createElement('div'); c.className = 'fcol'; c.dataset.dir = dir; cols.appendChild(c);
          if (cw[k]) c.style.width = cw[k] + 'px';
          // the line after it: dragged, the column is wider or narrower; double-clicked, as wide as its longest name
          var g = document.createElement('div'); g.className = 'fgrip'; g.title = 'Drag to make this column wider or narrower; double-click to fit the names'; cols.appendChild(g);
          g.onpointerdown = function (e) { var w0 = c.offsetWidth; dragging(e, g, function (dx) { cw[k] = Math.max(120, Math.min(900, w0 + dx)); c.style.width = cw[k] + 'px'; }, saveSize); };
          g.ondblclick = function () {
            var m = 0; c.querySelectorAll('.fr').forEach(function (r) { var n = r.querySelector('.n'); if (n) m = Math.max(m, n.scrollWidth + r.offsetWidth - n.offsetWidth); });
            cw[k] = Math.max(120, Math.min(900, m + 12)); c.style.width = cw[k] + 'px'; saveSize();
          };
          c.innerHTML = '<div class="load"></div>';
          list(dir).then(function (d) { w.col(c, d, k); }).catch(function (e) {
            c.innerHTML = '<div class="fr empty"><span class="n" style="white-space:normal">' + esc(e.message) + '</span></div>'; });
          dropOn(c, function () { return dir; });
        });
        // one thing picked: its properties in a last column, dates first (as Finder's preview column)
        var one = w.picked(); if (one.length === 1) info(cols, one[0]);
        setTimeout(function () { cols.scrollLeft = cols.scrollWidth; }, 0);
        layout();
      };
      Win.prototype.col = function (c, d, k) {
        var w = this, next = w.open[k + 1];
        c.innerHTML = !d.items.length ? '<div class="fr empty"><span class="n">Empty</span></div>' : d.items.map(function (it, n) {
          var p = d.dir + '/' + it.name;
          return '<div class="fr' + (it.dir ? ' d' : '') + (w.selCol === k && w.sel[p] ? ' sel' : p === next ? ' open' : '') + '" draggable="' + d.archive + '" data-p="' + esc(p) + '" data-i="' + n + '">' +
            '<span class="ic">' + (it.dir ? '▸' : VIDEO.test(it.name) ? '▶' : '·') + '</span><span class="n" title="' + esc(it.name) + '">' + esc(it.name) + '</span>' +
            (it.plays ? '<span class="pl" title="has a preview: Space plays it">●</span>' : '') +
            (it.dir ? '<span class="gt">›</span>' : '<small' + (it.size === 0 ? ' class="zero"' : '') + '>' + size(it.size) + '</small>') + '</div>';
        }).join('') + (d.more ? '<div class="fr empty"><span class="n">and ' + d.more.toLocaleString() + ' more</span></div>' : '');
        c.querySelectorAll('.fr[data-p]').forEach(function (r) {
          var p = r.dataset.p, it = d.items[+r.dataset.i];
          r.onclick = function (e) { w.pick(k, d, it, p, e); };
          r.ondblclick = function () { if (!it.dir) play(p, it); };
          r.oncontextmenu = function (e) { e.preventDefault(); quiet(); openMenu(e, w, p, it, d); };
          // a row dragged or right-clicked without being picked becomes what is picked, without drawing again
          // (a drag whose row is drawn again is lost, and a menu closes as the columns scroll)
          var quiet = function () { if (w.sel[p] && w.selCol === k) return; w.sel = {}; w.sel[p] = 1; w.selCol = k; w.anchor = p; current = w;
            c.querySelectorAll('.fr.sel').forEach(function (x) { x.classList.remove('sel'); }); r.classList.add('sel'); };
          r.ondragstart = function (e) {
            quiet();
            e.dataTransfer.setData('application/x-rushes-items', JSON.stringify(Object.keys(w.sel)));
            e.dataTransfer.effectAllowed = 'move';
          };
          if (it.dir) dropOn(r, function () { return p; });
        });
      };
      // click: a folder opens in the next column; ⌘ adds to what is selected, ⇧ selects a run, as in Finder
      Win.prototype.pick = function (k, d, it, p, e) {
        var w = this;
        if ((e.metaKey || e.ctrlKey) && w.selCol === k) { if (w.sel[p]) delete w.sel[p]; else w.sel[p] = 1; w.open = w.open.slice(0, k + 1); }
        else if (e.shiftKey && w.selCol === k && w.anchor) {
          var names = d.items.map(function (x) { return d.dir + '/' + x.name; }), a = names.indexOf(w.anchor), b = names.indexOf(p);
          w.sel = {}; names.slice(Math.min(a, b), Math.max(a, b) + 1).forEach(function (x) { w.sel[x] = 1; }); w.open = w.open.slice(0, k + 1);
        } else { w.sel = {}; w.sel[p] = 1; w.open = w.open.slice(0, k + 1).concat(it.dir ? [p] : []); }
        if (!e.shiftKey) w.anchor = p;
        w.selCol = k; current = w; save(); w.draw();
      };
      var current = null;
      var when = function (t) { return t ? new Date(t * 1000).toLocaleString([], { year: 'numeric', month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '—'; };
      var day = function (d) { var x = new Date(d + 'T12:00:00'); return isNaN(x) ? d : x.toLocaleDateString([], { year: 'numeric', month: 'short', day: 'numeric' }); };
      var clock = function (s) { s = Math.round(+s || 0); return Math.floor(s / 3600) ? Math.floor(s / 3600) + ':' + ('0' + Math.floor(s % 3600 / 60)).slice(-2) + ':' + ('0' + s % 60).slice(-2) : Math.floor(s / 60) + ':' + ('0' + s % 60).slice(-2); };
      function info(cols, p) {
        var c = document.createElement('div'); c.className = 'fcol finfo'; cols.appendChild(c);
        c.innerHTML = '<div class="fi-n">' + esc(name(p)) + '</div><p class="note"><span class="spin"></span> Counting on the drive…</p>';
        get('info=' + encodeURIComponent(p)).then(function (d) {
          var kv = function (k, v, cls) { return v == null || v === '' ? '' : '<div class="fi-k">' + k + '</div><div class="fi-v' + (cls ? ' ' + cls : '') + '">' + v + '</div>'; };
          var m = d.media || {};
          c.innerHTML = '<div class="fi-n">' + esc(name(p)) + '</div>' + (d.dir
            ? (!d.files && !d.dirs && d.full ? kv('Files', 'Empty folder: nothing inside')
                : kv('Files', (d.full ? '' : 'at least ') + d.files.toLocaleString() + ' file' + (d.files === 1 ? '' : 's') + (d.files ? ' · ' + (d.full ? '' : 'at least ') + size(d.bytes) : '') +
                     (d.dirs ? ' <small>in ' + d.dirs.toLocaleString() + ' folder' + (d.dirs === 1 ? '' : 's') + '</small>' : ''))) +
              (d.full && d.files > d.known ? kv('Search', (d.files - d.known).toLocaleString() + ' of these are not in Search yet <small>(moved here in Finder, or new): Setup → Jobs and tools → Rebuild file list</small>', 'warn') : '') +
              (d.zero ? kv('Empty files', (d.zero_clips ? '<span class="bad">' + d.zero_clips.toLocaleString() + ' clip' + (d.zero_clips === 1 ? '' : 's') + ' with zero bytes</span> <small>(broken: a copy that never got its data)</small>' : '') +
                  (d.zero - d.zero_clips ? (d.zero_clips ? '<br>' : '') + (d.zero - d.zero_clips).toLocaleString() + ' other file' + (d.zero - d.zero_clips === 1 ? '' : 's') + ' with zero bytes <small>(often a card’s or a program’s markers: harmless)</small>' : '') +
                  '<details class="fi-e"><summary>Show where</summary>' + d.empty.map(function (e) { return '<div>' + esc(e) + '</div>'; }).join('') +
                  (d.zero > d.empty.length ? '<div class="note">and ' + (d.zero - d.empty.length).toLocaleString() + ' more</div>' : '') + '</details>') : '') +
              kv('Shot', d.shot ? (d.shot[0] === d.shot[1] ? day(d.shot[0]) : day(d.shot[0]) + ' – ' + day(d.shot[1])) + ' <small>(' + d.shot[2] + ' clips carry a camera date)</small>' : d.videos ? 'no camera date read yet' : 'no clips') +
              kv('Its year', d.year ? '<b>' + esc(d.year) + '</b> <small>' + esc(d.year_why) + '</small>' : '<small>' + esc(d.year_why) + '</small>')
            : kv('Size', size(d.size), d.size === 0 ? 'bad' : '') +
              kv('Shot on', d.shot ? esc(d.shot) + ' <small>(the camera’s date, inside the file)</small>' : '<small>no camera date in it' + (d.year ? '; its oldest date says ' + esc(d.year) : '') + '</small>') +
              kv('Length', m.duration ? clock(m.duration) : '') + kv('Picture', m.width ? m.width + ' × ' + m.height + (m.fps ? ' · ' + (+m.fps).toFixed(2).replace(/\.?0+$/, '') + ' fps' : '') : '') +
              kv('Codec', m.codec ? esc(String(m.codec).toUpperCase()) : '') + kv('Camera', m.camera ? esc(m.camera) : '') +
              kv('Timecode', m.timecode ? esc(m.timecode) + (m.reel ? ' · reel ' + esc(m.reel) : '') : '')) +
            kv('Modified', when(d.modified)) + kv('Created', d.created ? when(d.created) + ' <small>(often the day it was copied here)</small>' : '') +
            (!d.dir && d.plays ? '<p style="margin-top:10px"><button class="btn quiet" type="button">▶ Play preview</button></p>' : '');
          var b = c.querySelector('button'); if (b) b.onclick = function () { play(p, { plays: true }); };
        }).catch(function (e) { c.innerHTML = '<p class="note bad">' + esc(e.message) + '</p>'; });
      }
      // what is selected in a window: the rows marked in the column they were picked in
      Win.prototype.picked = function () { return Object.keys(this.sel); };

      // ── drop: onto a folder row, or onto a column (its own folder) ──
      function dropOn(el, where) {
        el.addEventListener('dragover', function (e) {
          if (e.dataTransfer.types.indexOf('application/x-rushes-items') < 0) return;
          e.preventDefault(); e.stopPropagation(); el.classList.add('over');
        });
        el.addEventListener('dragleave', function () { el.classList.remove('over'); });
        el.addEventListener('drop', function (e) {
          e.preventDefault(); e.stopPropagation(); el.classList.remove('over');
          var items = JSON.parse(e.dataTransfer.getData('application/x-rushes-items') || '[]');
          if (items.length) move(items, where());
        });
      }
      window.addEventListener('dragover', function (e) { if (e.dataTransfer && e.dataTransfer.types.indexOf('application/x-rushes-items') >= 0) e.preventDefault(); });
      window.addEventListener('drop', function (e) { if (e.dataTransfer && e.dataTransfer.types.indexOf('application/x-rushes-items') >= 0) e.preventDefault(); });

      function name(p) { return p.split('/').pop(); }
      function refresh() { cache = {}; wins.forEach(function (w) { w.draw(); }); $('fUndo').disabled = false; }
      // ── the changes, each at once ──
      function move(items, to, merge) {
        if (busy) return;
        var tr = rootOf(to); if (tr && tr.hold) { removeNow(items); return; }       // dropped on Recently Removed: as onto the Trash
        items = items.filter(function (p) { return p !== to && to.indexOf(p + '/') !== 0; });
        if (!items.length) return;
        busy = window.rushesBusy = true; $('fAsk').hidden = true;
        said('<span class="spin"></span> Moving ' + (items.length === 1 ? esc(name(items[0])) : items.length + ' items') + ' into ' + esc(name(to)) + '…');
        post({ op: 'move', items: JSON.stringify(items), to: to, merge: merge ? '1' : '' }).then(function (d) {
          busy = window.rushesBusy = false;
          // what moved leaves the windows' open paths
          wins.forEach(function (w) { items.forEach(function (p) {
            var i = w.open.findIndex(function (x) { return x === p || x.indexOf(p + '/') === 0; }); if (i > 0) w.open = w.open.slice(0, i); delete w.sel[p]; }); });
          var parts = [];
          if (d.moved.length && (rootOf(items[0]) || {}).hold) parts.push('Recovered ✓ ' + esc(d.moved.join(', ')) + ' is back in <b>' + esc(name(to)) + '</b>');
          else if (d.moved.length) parts.push('Moved ✓ ' + esc(d.moved.length === 1 ? d.moved[0] : d.moved.length + ' items') + ' into <b>' + esc(name(to)) + '</b>' +
            (d.files ? ' · ' + d.files.toLocaleString() + ' file' + (d.files === 1 ? '' : 's') + ' followed in Search' : ''));
          d.merged.forEach(function (m) { parts.push('Merged ✓ ' + esc(m.name) + ': ' + m.n.toLocaleString() + ' files joined it' +
            (m.kept_n ? ' · <span class="bad">' + m.kept_n + ' stayed where they were (a file of the same name is already there): ' + esc(m.kept.slice(0, 5).join(', ')) + (m.kept_n > 5 ? '…' : '') + '</span>' : '')); });
          d.notes.forEach(function (n) { parts.push('<span class="bad">' + esc(n) + '</span>'); });
          said(parts.join('<br>') || 'Nothing to move: already there.');
          if (d.taken.length) {
            var dirs = d.taken.filter(function (t) { return t.dir; }), files = d.taken.filter(function (t) { return !t.dir; });
            $('fAsk').className = 'banner warn';
            $('fAsk').querySelector('.txt').innerHTML = (dirs.length ? '<b>' + esc(dirs.map(function (t) { return t.name; }).join(', ')) + ' ' + (dirs.length === 1 ? 'is' : 'are') + ' already in ' + esc(name(to)) +
                '.</b> Merge, so each becomes one folder? Every file joins it; a file whose name is already there stays where it is. <button class="btn" type="button" id="fMerge">Merge</button> <button class="btn quiet" type="button" id="fNoMerge">Stop</button>' : '') +
              (files.length ? '<p style="margin:6px 0 0">Not moved: ' + esc(files.map(function (t) { return t.name; }).join(', ')) + ' (a file of that name is already in ' + esc(name(to)) + '; rename one first).</p>' : '');
            $('fAsk').hidden = false;
            var m = $('fMerge'); if (m) m.onclick = function () { move(dirs.map(function (t) { return items.filter(function (p) { return name(p) === t.name; })[0]; }), to, true); };
            var n = $('fNoMerge'); if (n) n.onclick = function () { $('fAsk').hidden = true; };
          }
          refresh();
        }).catch(function (e) { busy = window.rushesBusy = false; said('Did not move: ' + esc(e.message), true); refresh(); });
      }
      // Removing, as Finder's Trash: at once, into Recently Removed. Undo brings it back, and so does dragging it
      // out of Recently Removed (a place in each window's list) onto a folder
      function removeNow(items) {
        if (busy || !items.length) return;
        busy = window.rushesBusy = true; $('fAsk').hidden = true; said('<span class="spin"></span> Moving to Recently Removed…');
        post({ op: 'remove', items: JSON.stringify(items) }).then(function (d) {
          busy = window.rushesBusy = false;
          wins.forEach(function (w) { items.forEach(function (p) {
            var i = w.open.findIndex(function (x) { return x === p || x.indexOf(p + '/') === 0; }); if (i > 0) w.open = w.open.slice(0, i); delete w.sel[p]; }); });
          said((d.removed.length ? 'Moved to Recently Removed ✓ ' + esc(d.removed.join(', ')) + ' · ' + d.files.toLocaleString() + ' file' + (d.files === 1 ? '' : 's') + (d.bytes ? ' · ' + size(d.bytes) : '') +
              '. Undo, or drag it back out of Recently Removed; Delete All there gives the space back.' : '') +
            d.notes.map(function (n) { return '<br><span class="bad">' + esc(n) + '</span>'; }).join(''));
          refresh();
        }).catch(function (e) { busy = window.rushesBusy = false; said('Not removed: ' + esc(e.message), true); });
      }
      $('fUndo').onclick = function () {
        if (busy) return;                                  // never beside a move still going on
        busy = window.rushesBusy = true; said('<span class="spin"></span> Undoing the last change…');
        post({ op: 'undo' }).then(function (d) { busy = window.rushesBusy = false; said('Undone ✓ ' + esc(d.said) + '.'); refresh(); $('fUndo').disabled = !d.left; })
          .catch(function (e) { busy = window.rushesBusy = false; said(esc(e.message), true); });
      };
      $('fAdd').onclick = function () { var w = new Win([wins.length ? wins[wins.length - 1].open[0] : roots[0].path]); wins.push(w); save(); wins.forEach(function (v) { v.draw(); }); };

      // ── right-click ──
      function openMenu(e, w, p, it, d) {
        closeMenu();
        var dir = it.dir ? p : d.dir, items = [];
        var inHold = (rootOf(p) || {}).hold;
        if (d.archive && !inHold) {
          items.push(['Rename…', function () {
            var n = prompt('A new name for ' + name(p), name(p)); if (!n || n === name(p)) return;
            said('<span class="spin"></span> Renaming…');
            post({ op: 'rename', item: p, name: n }).then(function (x) {
              wins.forEach(function (v) { v.open = v.open.map(function (o) { return o === p || o.indexOf(p + '/') === 0 ? d.dir + '/' + n + o.slice(p.length) : o; }); v.sel = {}; });
              save(); said('Renamed ✓ ' + esc(name(p)) + ' is now <b>' + esc(n) + '</b>' + (x.files ? ' · ' + x.files.toLocaleString() + ' files followed in Search' : '') + '.' +
                (x.notes || []).map(function (t) { return '<br><span class="bad">' + esc(t) + '</span>'; }).join('')); refresh();
            }).catch(function (x) { said('Not renamed: ' + esc(x.message), true); });
          }]);
          items.push(['New folder in ' + name(dir) + '…', function () {
            var n = prompt('Name of the new folder in ' + name(dir), 'untitled folder'); if (!n) return;
            post({ op: 'mkdir', dir: dir, name: n }).then(function () { said('Made ✓ the folder <b>' + esc(n) + '</b> in ' + esc(name(dir)) + '.'); refresh(); })
              .catch(function (x) { said('Not made: ' + esc(x.message), true); });
          }]);
        }
        if (d.archive && !inHold) items.push(['Remove', function () { removeNow(w.picked().length ? w.picked() : [p]); }]);
        if (it.dir && !inHold && (d.archive || previews)) items.push(['Make previews and descriptions', function () {
          var ps = w.picked().indexOf(p) > -1 ? w.picked() : [p];      // several picked: each one (a file among them is said not added)
          var A = roots[0].path, done = [], bad = [];
          said('<span class="spin"></span> Putting ' + ps.length + ' folder' + (ps.length === 1 ? '' : 's') + ' on the Describe list…');
          (async function () {
            for (var i = 0; i < ps.length; i++) {
              var rel = ps[i].indexOf(A + '/') === 0 ? ps[i].slice(A.length + 1) : ps[i];
              try { var x = await (await fetch('/db/analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'prepare', path: rel }) })).json();
                    if (x.error) bad.push(name(ps[i]) + ': ' + x.error); else done.push(name(ps[i])); }
              catch (e) { bad.push(name(ps[i]) + ': ' + e.message); }
            }
            said((done.length ? 'On the Describe list ✓ ' + esc(done.join(', ')) + ' — previews first, then descriptions, by itself. Manage → Describe shows each one.' : '') +
              bad.map(function (t) { return '<br><span class="bad">Not added: ' + esc(t) + '</span>'; }).join(''), !done.length);
          })();
        }]);
        if (it.dir && !inHold) items.push(['Export descriptions', function () { window.exportDescriptions(p, said); }]);
        if (!it.dir && it.plays) items.push(['Play its preview', function () { play(p, it); }]);
        if (finder) items.push(['Show in Finder', function () {
          post({ op: 'reveal', item: p }).then(function () { said('Opened ✓ ' + esc(name(p)) + ' in a Finder window.'); }).catch(function (x) { said(esc(x.message), true); }); }]);
        if (!items.length) return;
        menu = document.createElement('div'); menu.className = 'fmenu';
        items.forEach(function (m) { var b = document.createElement('button'); b.type = 'button'; b.textContent = m[0]; b.onclick = function () { closeMenu(); m[1](); }; menu.appendChild(b); });
        document.body.appendChild(menu);
        menu.style.left = Math.min(e.clientX, innerWidth - 190) + 'px'; menu.style.top = Math.min(e.clientY, innerHeight - menu.offsetHeight - 8) + 'px';
      }
      function closeMenu() { if (menu) { menu.remove(); menu = null; } }
      document.addEventListener('click', closeMenu); document.addEventListener('scroll', closeMenu, true);

      // ── Space: a clip's preview, as Quick Look ──
      function play(p, it) {
        if (!it.plays) { said(esc(name(p)) + ' has no preview yet: Make previews and descriptions (on its drive\'s page) makes them.' + (finder ? ' Show in Finder plays the original.' : '')); return; }
        var o = document.createElement('div'); o.className = 'fplay';
        o.innerHTML = '<video controls autoplay src="/db/play.php?p=' + encodeURIComponent(p) + '"></video><p>' + esc(name(p)) + ' · its preview · Space or Esc closes</p>';
        o.onclick = function (e) { if (e.target === o) o.remove(); };
        document.body.appendChild(o);
      }
      document.addEventListener('keydown', function (e) {
        var o = document.querySelector('.fplay');
        if (o && (e.key === 'Escape' || e.key === ' ')) { e.preventDefault(); o.remove(); return; }
        if (!$('tuView').hidden && current && (e.key === 'Backspace' && e.metaKey || e.key === 'Delete') && !/INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '')) {
          var root = rootOf(current.open[0]);
          if (root && root.archive && !root.hold && current.picked().length) { e.preventDefault(); removeNow(current.picked()); }
          return;
        }
        if ($('tuView').hidden || e.key !== ' ' || /INPUT|TEXTAREA|SELECT/.test((e.target || {}).tagName || '') || !current) return;
        var ps = current.picked(); if (ps.length !== 1) return;
        var p = ps[0], d = cache[p.slice(0, p.lastIndexOf('/'))]; if (!d) return;
        var it = d.items.filter(function (x) { return x.name === name(p); })[0];
        if (it && !it.dir) { e.preventDefault(); play(p, it); }
      });

      window.tuLoad = function () {
        get('roots=1').then(function (d) {
          roots = d.roots; finder = d.finder; previews = !!d.previews; cache = {};
          var was = []; try { was = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) {}
          var ok = function (o) { return Array.isArray(o) && o.length && rootOf(o[0]); };
          was = was.filter(ok);
          if (!was.length) was = [[roots[0].path], [roots[0].path]];
          // opened for a drive (its page, its bar, its menu): the first window is that drive
          if (DRV !== roots[0].path && rootOf(DRV)) was[0] = [DRV];
          $('fWins').innerHTML = ''; wins = was.map(function (o) { return new Win(o); });
          wins.forEach(function (w) { w.draw(); });
        }).catch(function (e) { $('fWins').innerHTML = '<div class="banner bad"><div class="txt">' + esc(e.message) + '</div></div>'; });
      };
    })();
    </script>
    <script>
    (function () {
      // ══ Drag and drop (db/tidy.php ?tree, ?matches, drag=1) ══
      // plan: {folder: {dept, keep, n, b, by}} kept in this browser until moved (a reload does not lose it).
      var $ = function (id) { return document.getElementById(id); };
      var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
      var size = function (b) { return b >= 1e12 ? (b / 1e12).toFixed(1) + ' TB' : b >= 1e9 ? Math.round(b / 1e9) + ' GB' : Math.max(1, Math.round(b / 1e6)) + ' MB'; };
      var num = function (n) { return Number(n).toLocaleString(); };
      var ONE = <?= json_encode($one) ?>, KEY = 'rushes-drag-plan', SHARED = <?= json_encode(SHARED) ?>, SHELF = <?= json_encode($shelf, JSON_UNESCAPED_UNICODE) ?>;
      var plan = {}, no = {}, look = {}, kids = {}, open = {}, depts = [], sugg = [], big = {}, tops = [], dragging = null;
      try { var kept = JSON.parse(localStorage.getItem(KEY) || '{}'); plan = kept.plan || {}; no = kept.no || {}; look = kept.look || {}; } catch (e) {}
      // only what a person said yes to is in the plan (0.18.24): what an older version placed by itself is asked about again
      Object.keys(plan).forEach(function (r) { if (plan[r].by === 'rushes') delete plan[r]; });
      var save = function () { try { localStorage.setItem(KEY, JSON.stringify({plan: plan, no: no, look: look})); } catch (e) {} };
      var ARCH = <?= json_encode(rtrim(archive_dir(), '/')) ?>;
      var last = function (rel) { return rel.split('/').pop(); };
      var parent = function (rel) { return rel.indexOf('/') < 0 ? '' : rel.slice(0, rel.lastIndexOf('/')); };
      // a folder's whole path as Finder would show it: the drive it came on as a tag, then each folder, the last in bold
      var crumbs = function (rel) {
        var p = rel.split('/'), top = p.shift();
        return '<span class="crumb"><span class="drv">' + esc(top) + '</span>' + p.map(function (x, i) {
          return '<span class="sep">›</span>' + (i === p.length - 1 ? '<b>' + esc(x) + '</b>' : esc(x)); }).join('')
          + (p.length ? '' : '') + '</span>';
      };
      var ICON = function (cls) { return '<svg class="fi ' + (cls || '') + '" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true"><path d="M1.5 3.5A1.5 1.5 0 0 1 3 2h3.2l1.6 1.6H13A1.5 1.5 0 0 1 14.5 5.1v7.4A1.5 1.5 0 0 1 13 14H3a1.5 1.5 0 0 1-1.5-1.5z"/></svg>'; };
      var dopen = {}, peek = '';
      var FINDER = <?= $FINDER ? 'true' : 'false' ?>;
      // opens the folder in Finder, on this Mac; says so on the button for a moment
      window.finder = function (b, rel, where) {
        var was = b.textContent; b.textContent = 'Opening…';
        var f = new FormData(); f.append('finder', rel); f.append('where', where);
        fetch('/db/tidy.php', {method: 'POST', body: f}).then(function (r) { return r.json(); }).then(function (d) {
          b.textContent = d.error ? 'Did not open: ' + d.error : 'Opened in Finder ✓';
        }).catch(function () { b.textContent = 'Did not open'; }).then(function () { setTimeout(function () { b.textContent = was; }, 3000); });
      };
      var finder = window.finder;                  // departments folded or open on the right (open while they hold something)
      var SMALL = 20;                  // fewer files than this: listed under "small ones", not in the way
      // placed: the folder itself or one above it is on the right (then it is not on the left any more)
      var placed = function (rel) { for (var r = rel; r; r = parent(r)) if (plan[r]) return true; return false; };
      // files already given a place, under a folder: taken off its count on the left, so the left side shrinks
      // as you go (a folder placed inside one already placed is counted once)
      var top = function () { return Object.keys(plan).filter(function (r) { return !placed(parent(r)); }); };
      var under = function (rel) { var n = 0, b = 0; top().forEach(function (r) { if (r.indexOf(rel + '/') === 0) { n += plan[r].n; b += plan[r].b; } }); return [n, b]; };
      var post = function (body) {
        return fetch('/db/tidy.php', {method: 'POST', body: body}).then(function (r) { return r.json(); })
          .then(function (d) { if (d.error) throw new Error(d.error); return d; });
      };
      var ask = function (what) { var f = new FormData(); Object.keys(what).forEach(function (k) { f.append(k, what[k]); }); return post(f); };

      function place(rel, dept, info, by) {
        // a folder whose own name says a department gives up its name (PARKS → Parks & Recreation); any other keeps it
        var named = info && info.dept && info.named !== false;     // only the department's own words: its name goes
        var was = plan[rel] && plan[rel].dept;
        plan[rel] = {dept: dept, keep: !named, named: !!named, n: (info && info.n) || 0, b: (info && info.b) || 0, subs: info && info.subs, by: by || 'you'};
        delete no[rel]; save(); soft(rel, was && was !== dept ? [was, dept] : [dept]);
      }
      function unplace(rel) { no[rel] = 1; delete plan[rel]; save(); draw(); }   // taken out: Rushes does not put it back

      function node(f) {
        if (f.name === '') return '<div class="nd loose">' + num(f.n) + ' loose file' + (f.n > 1 ? 's' : '') + ' &middot; they stay where they are</div>';
        var onWay = peek && (peek === f.rel || peek.indexOf(f.rel + '/') === 0);   // Show it: on the way to a placed folder
        if (placed(f.rel) && !onWay) return '';
        var u = under(f.rel), left = f.n - u[0];
        if (left <= 0 && !onWay) return '';             // everything in it has a place already
        var o = open[f.rel], k = kids[f.rel];
        if (peek === f.rel && plan[f.rel]) return '<div class="nd flash" data-rel="' + esc(f.rel) + '">' + ICON() + '<span class="nm">' + esc(f.name) + '</span><small>' + num(f.n) + ' files &middot; placed: moves to ' + esc(plan[f.rel].dept) + '</small></div>';
        return '<div class="nd" draggable="true" data-rel="' + esc(f.rel) + '">'
          + '<button type="button" class="tw" data-open="' + esc(f.rel) + '" aria-label="Open">' + (o ? '▾' : '▸') + '</button>' + ICON()
          + '<span class="nm">' + esc(f.name) + '</span><small>' + (u[0] ? num(left) + ' of ' + num(f.n) + ' files left &middot; ' + size(Math.max(0, f.b - u[1])) : num(f.n) + ' files &middot; ' + size(f.b)) + '</small>'
          + '<span class="acts">' + (f.dept && !no[f.rel] ? '<button type="button" class="sg" data-put="' + esc(f.rel) + '" data-dept="' + esc(f.dept) + '" title="Place it there">&rarr; ' + esc(f.dept) + (f.sure ? '' : '?') + '</button>' : '')
          + '<button type="button" class="mv" data-to="' + esc(f.rel) + '">Move to&hellip;</button></span></div>'
          + (o ? '<div class="kids">' + (k ? k.map(node).join('') : '<div class="nd loose">opening &hellip;</div>') + '</div>' : '');
      }
      function info(rel) {             // what is known of a folder: from the tree or from the suggestions
        var k = kids[parent(rel)]; var f = k && k.filter(function (x) { return x.rel === rel; })[0];
        if (f) return f;
        var m = sugg.filter(function (x) { return x.rel === rel; })[0];
        return m ? {n: m.n, b: m.b, dept: m.dept, named: m.named, subs: m.subs} : null;
      }

      // Show it: open the left side down to that folder, and point at it
      function reveal(rel) {
        peek = rel; clearTimeout(reveal.t); reveal.t = setTimeout(function () { peek = ''; draw(); }, 8000);
        var p = rel.split('/'), chain = [];
        for (var i = 1; i < p.length; i++) chain.push(p.slice(0, i).join('/'));
        var step = function () {
          var r = chain.shift();
          if (r === undefined) {
            draw(); var el = document.querySelector('#dvTree [data-rel="' + CSS.escape(rel) + '"]');
            if (el) { el.scrollIntoView({block: 'center', behavior: 'smooth'}); el.classList.add('flash'); setTimeout(function () { el.classList.remove('flash'); }, 2500); }
            return;
          }
          var known = Object.keys(kids).some(function (k) { return (kids[k] || []).some(function (f) { return f.rel === r; }); });
          if (!known) return step();          // a named shelf's own folder: its drives are listed at the top already
          open[r] = true;
          if (kids[r]) return step();
          ask({tree: r}).then(function (d) { kids[r] = d.folders; step(); });
        };
        step();
      }

      // Every box that scrolls, from both sides up to the page (Manage's own column scrolls, not the window):
      // where each was, put back after a redraw, so nothing jumps
      function scrolled() {
        var out = [];
        [$('dvL'), $('dvR')].forEach(function (e) { for (; e; e = e.parentElement) if (e.scrollTop) out.push([e, e.scrollTop]); });
        out.push([document.scrollingElement, document.scrollingElement.scrollTop]);
        return function () { out.forEach(function (x) { x[0].scrollTop = x[1]; }); };
      }
      function draw() {
        var back = scrolled();
        try { paint(); } finally { back(); }
      }
      // where it will be, as the plan works it out (db/tidy.php drag_plan): one shoot goes under its year; a folder of
      // folders keeps its name, each folder in it under its own year; a department's old folder gives up its name
      function whereTo(d, p, nm) {
        var yr = p.year ? esc(p.year) : 'its year';
        return esc(d) + ' › ' + (d === SHARED ? esc(nm) : !p.keep ? yr + ' › what is inside it' : p.subs === undefined ? esc(nm) + ', by year' : p.subs ? esc(nm) + ' › ' + yr + ' › what is inside it' : yr + ' › ' + esc(nm));
      }
      // one department's block on the right
      function deptHtml(d) {
          // what is under a department is what moves there: Rushes places what matches, you take out what does not belong
          var here = Object.keys(plan).filter(function (r) { return plan[r].dept === d; })
            .sort(function (a, b) { return plan[b].b - plan[a].b; });
          var hn = 0; here.forEach(function (r) { if (!placed(parent(r))) hn += plan[r].n; });
          var has = here.length, o = dopen[d] !== undefined ? dopen[d] : has;
          return '<div class="db' + (has ? '' : ' empty') + '" data-dept="' + esc(d) + '"><div class="dh">'
            + (has ? '<button type="button" class="tw" data-dopen="' + esc(d) + '">' + (o ? '▾' : '▸') + '</button>' : '<span style="width:20px"></span>') + ICON('d') + esc(d)
            + '<small>' + (has ? here.length + ' folder' + (here.length > 1 ? 's' : '') + ' &middot; ' + num(hn) + ' files' : 'drop folders here') + '</small></div>'
            + (o && has ? '<div class="kids">' + here.map(function (r) {
                var p = plan[r], nm = p.name || last(r), what = whereTo(d, p, nm)
                      + (p.drop && p.drop.length ? ' &middot; one of ' + (p.drop.length + 1) + ' kept' : '');
                return '<div class="tr pl" draggable="true" data-rel="' + esc(r) + '">' + ICON() + '<span class="nm"><b>' + esc(last(r)) + '</b>'
                  + '<small>' + crumbs(r) + '</small>'
                  + '<small>' + (p.n ? num(p.n) + ' files &middot; ' + size(p.b) + ' &middot; ' : '') + '&rarr; ' + what + '</small>'
                  // kept as a folder, under a name you can change: two folders given the same name become one (DRONE)
                  + (p.named ? '' : '<small><label style="cursor:pointer"><input type="checkbox" data-keep="' + esc(r) + '"' + (p.keep ? ' checked' : '') + '> keep it as a folder</label>'
                    + (p.keep ? ' named <input type="text" class="nmin" data-name="' + esc(r) + '" value="' + esc(nm) + '" aria-label="The folder\'s name">' : '') + '</small>')
                  + '</span><span class="acts"><button type="button" class="lnk2" data-show="' + esc(r) + '">' + (FINDER ? 'Show in Finder' : 'Show it') + '</button>'
                  + '<button type="button" class="btn quiet sm" data-off="' + esc(r) + '" title="It goes back to the left and does not move">Take out</button></span></div>';
              }).join('') + '</div>' : '')
            + '</div>';
      }
      // the counts at the top of the left side and on Move
      function counts() {
        var n = 0, b = 0, c = Object.keys(plan).length;
        top().forEach(function (r) { n += plan[r].n; b += plan[r].b; });
        var all = (kids[''] || []).reduce(function (s, f) { return s + (f.name ? f.n : 0); }, 0);
        $('dvLeft').textContent = all ? (all - n > 0 ? num(all - n) + ' of ' + num(all) + ' files still to place' : 'Everything has a place ✓') + (n ? ' · ' + num(n) + ' placed' : '') : '';
        $('dvAsk').disabled = !c; $('dvAsk').textContent = 'Review and move';
        $('dvReadyN').textContent = c ? 'Ready to move: ' + num(c) + ' folder' + (c > 1 ? 's' : '') + (n ? ', ' + num(n) + ' file' + (n > 1 ? 's' : '') + ', ' + size(b) : '') : 'Nothing is ready to move yet';
        $('dvSum').textContent = 'Nothing has moved yet';
        $('dvHandN').textContent = $('dvLeft').textContent;
        $('dvSure').hidden = true;
      }
      // ── one question at a time (0.18.30) ── sugg is what is asked (db/tidy.php file_asks): a folder, as high up as its
      // name means something. Looked inside, its own folders take its place. An answer goes in the plan; nothing moves.
      var busyNow = false, asked = false, past = [], saidLast = '', lookBusy = '';
      var gone = {};               // removed here a moment ago: the list is not read again for it
      var waits = function (m) { return !gone[m.rel] && !plan[m.rel] && !no[m.rel] && !look[m.rel] && !placed(m.rel); };
      var years = function (sel) {
        var o = '<option value="">its year, from its clips</option>';
        for (var y = new Date().getFullYear() + 1; y >= 1995; y--) o += '<option' + (String(y) === sel ? ' selected' : '') + '>' + y + '</option>';
        return o;
      };
      var queue = function () { return sugg.filter(function (m) { return !m.sure && waits(m); }); };
      function fqCard(m, left) {
        var up = parent(m.rel), same = m.same || [], first = m.dept || m.there > 0;
        var film = m.v ? num(m.v) + ' video' + (m.v > 1 ? 's' : '') + (m.n > m.v ? ' and ' + num(m.n - m.v) + ' other files' : '') : num(m.n) + ' file' + (m.n > 1 ? 's' : '');
        var sg = m.sg.slice(); tops.concat(depts).forEach(function (d) { if (sg.length < 3 && sg.indexOf(d) < 0) sg.push(d); });      // then the ones with the most in them
        return '<div class="fq" data-fq="' + esc(m.rel) + '"><div class="hd"><div><h3>' + esc(last(m.rel)) + '</h3>'
          + '<small>' + film + ', ' + size(m.b) + ', ' + (up ? 'in ' + crumbs(up).replace('class="crumb"', 'class="crumb" style="display:inline"') : 'at the top of the archive') + '</small>'
          + same.map(function (r) { return '<small class="dup">The same folder is also in ' + esc(parent(r) || r) + '</small>'; }).join('')
          + (m.c ? '<small>' + num(m.c) + ' of its videos are in a ' + ONE + ' already: those stay where they are</small>' : '') + '</div>'
          + (window.FINDER ? '<button type="button" class="btn quiet sm" data-fqshow>Show in Finder</button>' : '') + '</div>'
          // names, not pictures (0.18.31): in an old folder of finished videos the name says more, and at once
          + (m.eg.length ? '<ul class="names">' + m.eg.map(function (p) { return '<li title="' + esc(p) + '">' + esc(last(p)) + '</li>'; }).join('') + ((m.v || m.n) > m.eg.length ? '<li class="note">and ' + num((m.v || m.n) - m.eg.length) + ' more</li>' : '') + '</ul>' : '')
          + '<div>Where does it go?' + (m.dept ? '' : m.there ? ' <span class="note">' + num(m.there) + ' of its videos are in ' + esc(m.sg[0]) + ' already</span>' : '') + '</div>'
          + '<div class="qs">' + sg.map(function (d, i) { return '<button type="button" class="btn' + (first && !i ? '' : ' quiet') + '" data-fqto="' + esc(d) + '">' + esc(d) + '</button>'; }).join('')
          + '<select data-fqother aria-label="Another ' + esc(ONE) + '"><option value="">Other…</option>' + depts.concat([SHARED]).filter(function (d) { return sg.indexOf(d) < 0; }).map(function (d) { return '<option>' + esc(d) + '</option>'; }).join('') + '</select></div>'
          + '<small data-fqwhere style="margin-top:10px">' + fqWhere(m, first ? sg[0] : '', m.year) + '</small>'
          + '<div class="ft">' + (m.in ? '<button type="button" class="btn quiet sm" data-fqin title="It holds more than one thing: answer for each folder in it">' + (lookBusy === m.rel ? 'Looking…' : 'Look inside') + '</button>' : '')
          + '<button type="button" class="btn quiet sm" data-fqno title="It stays where it is">Skip</button>'
          + '<button type="button" class="btn quiet sm" data-fqrm title="Into Recently Removed: Back brings it back; the space comes back with Delete All">Remove</button>'
          + (m.named ? '' : '<span style="flex:1"></span><label class="note">Year <select data-fqyear>' + years(m.year || '') + '</select></label>')
          + '</div></div>';
      }
      function fqWhere(m, d, y) { return 'It will be in ' + esc(SHELF) + ' › ' + whereTo(d || '(' + ONE + ')', {keep: !m.named, subs: m.subs, year: y}, last(m.rel)); }
      var fl = function (n) { return num(n) + ' file' + (n === 1 ? '' : 's'); };
      var GROUPS = { graphics: ['Motion graphics, fonts and branding', 'no ' + ONE + '’s footage: kept together in ' + SHELF + ' › ' + SHARED, true], photos: ['Photos', '', false], cache: ['CACHE', '', false] };
      function fqPaint() {
        var q = queue(), m = q[0], skipped = Object.keys(no).filter(function (r) { return !plan[r]; }).length, done = Object.keys(plan).length;
        if (!asked && !busyNow) return;
        $('fqTop').innerHTML = '<span>' + (saidLast ? '<span class="ok">✓</span> ' + saidLast : '') + '</span>'
          + (past.length ? '<button type="button" class="lnk2" data-fqback>‹ Back</button>' : '') + (skipped ? '<button type="button" class="lnk2" data-fqagain>Ask the ' + num(skipped) + ' skipped again</button>' : '')
          + (q.length ? '<span class="note">' + num(q.length) + ' folder' + (q.length > 1 ? 's' : '') + ' left to answer</span>' : '');
        var html = m ? fqCard(m, q.length)
          : busyNow ? '<div class="fq"><h3>A move is under way</h3><small>What it moves is still listed here, so nothing is asked until it is done.</small></div>'
          : '<div class="fq"><h3>✓ Nothing left to answer</h3><small>' + (done ? 'Press Review and move when you are ready.' : 'Every folder with videos has its answer.') + '</small></div>';
        // the same question is not drawn again: its pictures would load again, and a year being chosen would be lost
        if ($('fqCard').dataset.k !== (m ? m.rel + lookBusy : html)) { $('fqCard').dataset.k = m ? m.rel + lookBusy : html; $('fqCard').innerHTML = html; }
        var s = sugg.filter(function (x) { return x.sure && waits(x); }), sum = function (l, k) { return l.reduce(function (t, x) { return t + x[k]; }, 0); }, L = [];
        if (s.length) L.push(['Folders named after a ' + ONE, num(s.length) + ' folder' + (s.length > 1 ? 's' : '') + ', ' + fl(sum(s, 'n')), '<button type="button" class="btn quiet sm" data-fgsure>Place them</button>']);
        Object.keys(GROUPS).forEach(function (g) {
          var l = (big[g] || []).filter(waits); if (!l.length) return; var v = sum(l, 'v');
          L.push([GROUPS[g][0], fl(sum(l, 'n')) + ', ' + size(sum(l, 'b')) + (v ? ', ' + num(v) + (v > 1 ? ' of them videos' : ' of them a video') : '') + (GROUPS[g][1] ? '; ' + GROUPS[g][1] : ''),
            (GROUPS[g][2] ? '<button type="button" class="btn quiet sm" data-fgkeep="' + g + '">Keep together</button>' : '') + '<button type="button" class="btn quiet sm" data-fgin="' + g + '">' + (lookBusy === g ? 'Looking…' : 'Look inside') + '</button><button type="button" class="btn quiet sm" data-fgno="' + g + '">Leave there</button>' + (g === 'cache' ? '<button type="button" class="btn quiet sm" data-fgrm="' + g + '">Remove</button>' : '')]);
        });
        if (big.copies && big.copies.n) L.push(['Probably in your ' + ONE + 's already', fl(big.copies.n) + ', ' + size(big.copies.b) + ': every video in these folders has the name and size of one that is filed', '<a class="btn quiet sm" href="/db/admin.php#dup=' + encodeURIComponent(ARCH) + '">Review copies</a>']);
        $('fgHead').hidden = !L.length || busyNow;
        $('fgRows').innerHTML = busyNow ? '' : L.map(function (x) { return '<div class="fg"><span>' + x[0] + '<small>' + x[1] + '</small></span>' + x[2] + '</div>'; }).join('');
      }
      // an answer: remembered so Back takes back exactly it
      function answer(rels, said, change) {
        past.push({was: JSON.stringify([plan, no, look, saidLast])}); if (past.length > 50) past.shift();
        rels.forEach(change); saidLast = said; save(); draw();
      }
      // Back: the last answer; if it was a Remove, the folder comes out of Recently Removed first
      function back1(b) {
        var p = past[past.length - 1], over = function () { past.pop(); var w = JSON.parse(p.was); plan = w[0]; no = w[1]; look = w[2]; saidLast = w[3]; save(); draw(); };
        if (!p.rels) return over();
        b.disabled = true; b.textContent = 'Putting back…';
        p.rels.slice().reverse().reduce(function (q, r) { return q.then(function () { return hold({op: 'undo', expect: ARCH + '/' + r}).then(function () { delete gone[r]; p.rels.pop(); }); }); }, Promise.resolve())
          .then(over).catch(function (e) { saidLast = 'Not put back: ' + esc(e.message); fqPaint(); });
      }
      var hold = function (o) { return fetch('/db/browse.php', {method: 'POST', body: new URLSearchParams(o)}).then(function (r) { return r.json(); }).then(function (d) { if (d.error) throw new Error(d.error); return d; }); };
      // Remove: into Recently Removed, as in Tidy up. Asked first only when a video would have no other copy in the archive.
      function takeOut(l, b) {
        var word = b.textContent, stop = function (why) { b.disabled = false; b.textContent = word; if (why) { saidLast = 'Not removed: ' + esc(why); fqPaint(); } };
        b.disabled = true; b.textContent = 'Checking…';
        Promise.all(l.map(function (m) { return ask({alone: m.rel}); })).then(function (a) {
          var n = 0, v = 0, eg = [], els = {}; a.forEach(function (d) { n += d.n; v += d.v; eg = eg.concat(d.eg); Object.keys(d.else).forEach(function (k) { els[k] = (els[k] || 0) + d.else[k]; }); });
          var there = Object.keys(els).map(function (k) { return num(els[k]) + ' on ' + k; }).join(', ');
          return !n ? true : window.askFirst({ title: (n < v ? num(n) + ' of its ' + num(v) + ' videos ' + (n === 1 ? 'has' : 'have') + ' no' : v > 1 ? 'Its ' + num(v) + ' videos have no' : 'Its video has no') + ' other copy in the archive', go: 'Remove',
            body: eg.slice(0, 4).join(', ') + (n > 4 ? ' and ' + num(n - 4) + ' more' : '') + '. ' + (there ? 'Search knows a copy of ' + there + '. ' : 'Search knows no other copy anywhere. ') + 'The folder goes to Recently Removed; it is gone for good only with Delete All.' });
        }).then(function (yes) {
          if (!yes) return stop();
          b.textContent = 'Removing…'; var was = JSON.stringify([plan, no, look, saidLast]), did = [], files = 0;
          return l.reduce(function (q, m) { return q.then(function () { return hold({op: 'remove', items: JSON.stringify([ARCH + '/' + m.rel])}).then(function (d) {
            if (!d.removed.length) throw new Error(d.notes.join(' ') || 'the drive did not let it go');
            did.push(m.rel); files += d.files; gone[m.rel] = 1; Object.keys(plan).forEach(function (r) { if (r === m.rel || r.indexOf(m.rel + '/') === 0) delete plan[r]; }); }); }); }, Promise.resolve())
            .then(function () { saidLast = '<b>' + esc(l.map(function (m) { return last(m.rel); }).join(', ')) + '</b> is in Recently Removed (' + fl(files) + ')'; }, function (e) { saidLast = 'Not removed: ' + esc(e.message); })
            .then(function () { if (did.length) past.push({was: was, rels: did}); save(); draw(); });
        }).catch(function (e) { stop(e.message); });
      }
      function put(m, d, y) { plan[m.rel] = {dept: d, keep: d === SHARED || !m.named, named: d !== SHARED && !!m.named, n: m.n, b: m.b, subs: m.subs, by: 'you', year: y || '', drop: m.same || []}; delete no[m.rel]; }
      // a folder (or a group's folders) opened: its own folders are asked about, in its place
      function inside(rels, key) {
        lookBusy = key; fqPaint();
        return Promise.all(rels.map(function (r) { return ask({matches: 1, in: r}).then(function (d) { return d.matches; }); })).then(function (l) {
          lookBusy = ''; sugg = [].concat.apply([], l).filter(function (m) { return !sugg.some(function (x) { return x.rel === m.rel; }); }).concat(sugg);
        });
      }
      $('dragView').addEventListener('click', function (ev) {
        var t = ev.target, x, card = t.closest('[data-fq]'), m = card && sugg.filter(function (q) { return q.rel === card.dataset.fq; })[0];
        if (t.closest('[data-fqback]')) return back1(t.closest('[data-fqback]'));
        if (t.closest('[data-fqagain]')) return answer(Object.keys(no), 'Asked again', function (r) { delete no[r]; });
        if (t.closest('[data-fgsure]')) { var s = sugg.filter(function (q) { return q.sure && waits(q); }); return answer(s, num(s.length) + ' folders placed', function (q) { put(q, q.dept); }); }
        if ((x = t.closest('[data-fgkeep]'))) return answer(big[x.dataset.fgkeep].filter(waits), 'Kept together in ' + SHARED, function (q) { put(q, SHARED); });
        if ((x = t.closest('[data-fgno]'))) return answer(big[x.dataset.fgno].filter(waits), esc(GROUPS[x.dataset.fgno][0]) + ' stay where they are', function (q) { no[q.rel] = 1; });
        if ((x = t.closest('[data-fgin]'))) { var g = big[x.dataset.fgin].filter(waits); return inside(g.map(function (q) { return q.rel; }), x.dataset.fgin).then(function () { answer(g, 'Looking inside', function (q) { look[q.rel] = 1; }); }).catch(function (e) { lookBusy = ''; saidLast = 'Could not look inside: ' + esc(e.message); fqPaint(); }); }
        if ((x = t.closest('[data-fgrm]'))) return takeOut(big[x.dataset.fgrm].filter(waits), x);
        if (!m) return;
        if ((x = t.closest('[data-fqrm]'))) return takeOut([m], x);
        if ((x = t.closest('[data-fqto]'))) return fqGo(m, x.dataset.fqto, card);
        if (t.closest('[data-fqshow]')) return window.showInFinder(ARCH + '/' + m.rel, t.closest('[data-fqshow]'));
        if (t.closest('[data-fqno]')) return answer([m], esc(last(m.rel)) + ' stays where it is', function () { no[m.rel] = 1; });
        if (t.closest('[data-fqin]')) return inside([m.rel], m.rel).then(function () { answer([m], 'Looking inside ' + esc(last(m.rel)), function () { look[m.rel] = 1; }); }).catch(function (e) { lookBusy = ''; saidLast = 'Could not look inside: ' + esc(e.message); fqPaint(); });
      });
      function fqGo(m, d, card) { var y = card.querySelector('[data-fqyear]'); answer([m], '<b>' + esc(last(m.rel)) + '</b> goes to ' + esc(d), function () { put(m, d, y ? y.value : ''); }); }
      $('dragView').addEventListener('change', function (ev) {
        var card = ev.target.closest('[data-fq]'), m = card && sugg.filter(function (q) { return q.rel === card.dataset.fq; })[0]; if (!m) return;
        if (ev.target.matches('[data-fqother]') && ev.target.value) return fqGo(m, ev.target.value, card);
        if (ev.target.matches('[data-fqyear]')) card.querySelector('[data-fqwhere]').innerHTML = fqWhere(m, m.dept || m.there ? m.sg[0] : '', ev.target.value);
      });
      function paint() {
        $('dvTree').innerHTML = kids[''] ? (kids[''].map(node).join('')
          || '<p class="note" style="margin:10px 12px">Nothing waits to be filed.</p>') : '<p class="note" style="margin:10px 12px">Looking &hellip;</p>';
        $('dvDepts').innerHTML = depts.concat(Object.keys(plan).some(function (r) { return plan[r].dept === SHARED; }) ? [SHARED] : []).map(deptHtml).join('');
        counts(); fqPaint();
      }
      // A folder placed with Move to… (or dropped): only what changed is touched, so nothing jumps or flashes. The
      // folder's row leaves the left side, the folders above it count again, and only its department is drawn again.
      function soft(rel, depts2) {
        var back = scrolled();
        var row = document.querySelector('#dvTree [data-rel="' + CSS.escape(rel) + '"]');
        if (row) { var nx = row.nextElementSibling; if (nx && nx.classList.contains('kids')) nx.remove(); row.remove(); }
        for (var a = parent(rel); a; a = parent(a)) {
          var el = document.querySelector('#dvTree [data-rel="' + CSS.escape(a) + '"]'), f = info(a);
          if (!el || !f) continue;
          var u = under(a), left = f.n - u[0];
          if (left <= 0) { var k = el.nextElementSibling; if (k && k.classList.contains('kids')) k.remove(); el.remove(); continue; }
          var sm = el.querySelector(':scope > small');
          if (sm) sm.innerHTML = num(left) + ' of ' + num(f.n) + ' files left &middot; ' + size(Math.max(0, f.b - u[1]));
        }
        depts2.forEach(function (d) {
          var old = document.querySelector('#dvDepts .db[data-dept="' + CSS.escape(d) + '"]');
          if (!old) return;
          var t = document.createElement('div'); t.innerHTML = deptHtml(d); old.replaceWith(t.firstElementChild);
        });
        counts(); fqPaint(); back();
      }

      function openFolder(rel) {
        open[rel] = !open[rel]; draw();
        if (!open[rel] || kids[rel]) return;
        ask({tree: rel}).then(function (d) { kids[rel] = d.folders; draw(); })
          .catch(function (e) { open[rel] = false; draw(); window.oops ? oops(e.message) : alert(e.message); });
      }

      // clicks: open a folder, take a suggestion, Move to…, keep its name, take off
      $('dragView').addEventListener('click', function (ev) {
        var t = ev.target, x;
        if ((x = t.closest('[data-open]'))) return openFolder(x.dataset.open);
        if ((x = t.closest('[data-put]'))) return place(x.dataset.put, x.dataset.dept, info(x.dataset.put));
        if ((x = t.closest('[data-dopen]'))) { var dd = x.dataset.dopen; dopen[dd] = !(dopen[dd] !== undefined ? dopen[dd] : true); return draw(); }
        if ((x = t.closest('[data-show]'))) return FINDER ? finder(x, x.dataset.show, 'archive') : reveal(x.dataset.show);
        if ((x = t.closest('[data-off]'))) return unplace(x.dataset.off);
        if ((x = t.closest('[data-to]'))) {
          var sel = document.createElement('select');
          sel.innerHTML = '<option value="">Move to…</option>' + depts.map(function (d) { return '<option>' + esc(d) + '</option>'; }).join('');
          sel.onchange = function () { if (sel.value) place(x.dataset.to, sel.value, info(x.dataset.to)); };
          x.replaceWith(sel); sel.focus();
        }
      });
      $('dragView').addEventListener('input', function (ev) {       // the name box: kept as you type, said in its row
        var nr = ev.target.dataset && ev.target.dataset.name; if (!nr || !plan[nr]) return;
        var v = ev.target.value.replace(/[\/\\:*?"<>|]+/g, ' ').trim(); plan[nr].name = v && v !== last(nr) ? v : ''; save();
        var p = plan[nr], to = ev.target.closest('.tr').querySelectorAll('.nm > small')[1];
        if (to) to.innerHTML = (p.n ? num(p.n) + ' files &middot; ' + size(p.b) + ' &middot; ' : '') + '&rarr; ' + esc(p.dept) + ' / ' + esc(p.name || last(nr)) + ' / year / each folder in it';
      });
      $('dragView').addEventListener('change', function (ev) {
        var r = ev.target.dataset && ev.target.dataset.keep;
        if (r && plan[r]) { plan[r].keep = ev.target.checked; save(); soft('', [plan[r].dept]); return; }
        var nr = ev.target.dataset && ev.target.dataset.name;
        if (nr && plan[nr]) { var v = ev.target.value.replace(/[\/\\:*?"<>|]+/g, ' ').trim(); plan[nr].name = v && v !== last(nr) ? v : ''; save(); soft('', [plan[nr].dept]); }
      });
      // dragging: from the left onto a department, between departments, or back to the left
      $('dragView').addEventListener('dragstart', function (ev) {
        if (ev.target.closest && ev.target.closest('input')) { ev.preventDefault(); return; }   // typing a name is not dragging
        var x = ev.target.closest('[data-rel]'); if (!x) return;
        dragging = x.dataset.rel; ev.dataTransfer.setData('application/x-rushes-folder', dragging); ev.dataTransfer.effectAllowed = 'move';
      });
      var target = function (ev) { return ev.target.closest('.db') || ev.target.closest('#dvL'); };
      // a drop anywhere else on the page does nothing: the browser must never take a dragged folder as a link to open
      window.addEventListener('dragover', function (ev) { if (dragging) ev.preventDefault(); });
      window.addEventListener('drop', function (ev) { if (dragging || !ev.target.closest('#dragView .db, #dvL')) { ev.preventDefault(); } });
      $('dragView').addEventListener('dragover', function (ev) {
        var t = target(ev); if (!t || !dragging) { if (dragging) ev.dataTransfer.dropEffect = 'none'; return; }
        ev.preventDefault(); document.querySelectorAll('.over').forEach(function (o) { if (o !== t) o.classList.remove('over'); }); t.classList.add('over');
      });
      $('dragView').addEventListener('dragleave', function (ev) { var t = target(ev); if (t && !t.contains(ev.relatedTarget)) t.classList.remove('over'); });
      $('dragView').addEventListener('drop', function (ev) {
        var t = target(ev); if (!t || !dragging) return;
        ev.preventDefault(); t.classList.remove('over');
        var rel = dragging; dragging = null;
        if (t.id === 'dvL') { if (plan[rel]) unplace(rel); return; }
        if (plan[rel]) { plan[rel].dept = t.dataset.dept; plan[rel].by = 'you'; save(); draw(); }
        else place(rel, t.dataset.dept, info(rel));
      });
      $('dragView').addEventListener('dragend', function () { dragging = null; document.querySelectorAll('.over').forEach(function (o) { o.classList.remove('over'); }); });

      var drops = function () { var o = {}; Object.keys(plan).forEach(function (r) { o[r] = {dept: plan[r].dept, keep: plan[r].keep, name: plan[r].name || '', year: plan[r].year || ''}; });
        Object.keys(no).forEach(function (r) { if (!plan[r] && placed(r)) o[r] = {skip: 1}; });          // skipped, inside a folder that moves: it stays
        return JSON.stringify(o); };
      // the other copies of a folder kept once (Yes, keep one): they go to Recently Removed when the move is said yes to
      var others = function () { var o = []; Object.keys(plan).forEach(function (r) { (plan[r].drop || []).forEach(function (x) { o.push(ARCH + '/' + x); }); }); return o; };
      // Move…: the plan is worked out once, on the archive, and said as it goes ("Reading clip dates: 120 of 316
      // folders"); Yes queues exactly that plan (db/tidy.php drag=1, ?dragsaid)
      var token = '';
      $('dvAsk').onclick = function () {
        var b = this, t0 = Date.now(); token = Math.random().toString(36).slice(2, 12) + Date.now().toString(36);
        b.disabled = true; b.textContent = 'Working out where each file goes…';
        $('dvSum').textContent = 'Starting…';
        var poll = setInterval(function () {
          ask({dragsaid: token}).then(function (p) {
            if (p.done) return;
            var secs = Math.round((Date.now() - t0) / 1000);
            $('dvSum').textContent = p.said + (p.of ? ': ' + num(p.i) + ' of ' + num(p.of) + ' folders' : p.i ? ': ' + num(p.i) + ' files so far' : '') + ' · ' + secs + ' s';
          }).catch(function () {});
        }, 1000);
        ask({drag: 1, token: token, drops: drops()}).then(function (d) {
          clearInterval(poll);
          $('dvSureWhat').textContent = num(d.files) + ' files (' + size(d.bytes) + ') from ' + Object.keys(d.per).length + ' folders, into ' + <?= json_encode($shelf, JSON_UNESCAPED_UNICODE) ?>;
          var yrs = {}; Object.keys(d.per).forEach(function (r) { d.per[r].years.forEach(function (y) { yrs[y] = 1; }); });
          $('dvSureMore').textContent = (Object.keys(yrs).length ? 'Filed under the years ' + Object.keys(yrs).sort().join(', ') + ' where you chose one, or a folder’s name or its clips agree on one; the others go in without a year.' : 'No folder has a year its clips agree on: each goes in without one.')
            + (d.stay ? ' ' + num(d.stay) + ' video' + (d.stay > 1 ? 's' : '') + ' in these folders stay where they are: a ' + ONE + ' has the same already.' : '')
            + (others().length ? ' ' + num(others().length) + (others().length > 1 ? ' other copies of folders kept once go' : ' other copy of a folder kept once goes') + ' to Recently Removed first.' : '');
          $('dvEg').innerHTML = d.eg.map(function (e) { return esc(e[0]) + '<br>&nbsp;&nbsp;&rarr; ' + esc(e[1]); }).join('<br>');
          draw(); $('dvSure').hidden = false; $('dvYes').focus();
          $('dvSum').textContent = 'Nothing has moved yet'; $('dvSure').scrollIntoView({block: 'center'});
        }).catch(function (e) {
          clearInterval(poll); draw(); $('dvSum').textContent = '';
          $('tWait').hidden = false; $('tWait').className = 'banner bad'; $('tWait').querySelector('.txt').innerHTML = '<b>Nothing was worked out.</b> ' + esc(e.message);
        });
      };
      $('dvNo').onclick = function () { $('dvSure').hidden = true; };
      $('dvYes').onclick = function () {
        var b = this; b.disabled = true; b.textContent = 'Queuing…';
        // first the other copies, into Recently Removed (db/browse.php: recorded, Undo in Tidy up puts them back);
        // if one cannot go, nothing is queued
        var gone = others();
        (gone.length ? fetch('/db/browse.php', {method: 'POST', body: new URLSearchParams({op: 'remove', items: JSON.stringify(gone)})}).then(function (r) { return r.json(); })
            .then(function (x) { if (x.error) throw new Error('The other copies were not removed: ' + x.error); Object.keys(plan).forEach(function (r) { delete plan[r].drop; }); save(); })
          : Promise.resolve()).then(function () { return ask({drag: 1, go: 1, token: token}); }).then(function (d) {
          b.disabled = false; b.textContent = 'Yes, move them';
          plan = {}; look = {}; past = []; saidLast = ''; save(); kids = {}; open = {}; $('dvSure').hidden = true; $('dvSum').textContent = '';
          $('tWait').className = 'banner ok'; $('tWait').hidden = false;
          $('tWait').querySelector('.txt').innerHTML = '<b>Queued ✓</b> ' + num(d.files) + ' files (' + size(d.bytes) + '). The helper moves them one at a time, never over another file &mdash; '
            + 'the top bar shows how far it is, and Done so far below shows the result. It can be paused and carries on where it stopped.';
          load();
        }).catch(function (e) { b.disabled = false; b.textContent = 'Yes, move them'; $('dvSureMore').textContent = 'Nothing was queued: ' + e.message; });
      };

      function runs() {
        return ask({runs: 1}).then(function (d) {
          document.querySelectorAll('.tHelper').forEach(function (x) { x.textContent = d.helper; });
          if (d.waiting.length && $('tWait').className.indexOf('ok') < 0) {
            $('tWait').hidden = false; $('tWait').className = 'banner warn';
            $('tWait').querySelector('.txt').innerHTML = '<b>A move is waiting for the helper.</b> It runs next, before any copy. Moving more now adds another one behind it.';
          }
          $('tRuns').innerHTML = d.runs.length ? '<p style="margin:18px 0 6px;color:var(--fg);font-size:13px"><b>Done so far</b></p>'
            + d.runs.map(function (r) {
              return '<div class="run"><span>' + esc(r.ago) + ' &mdash; ' + num(r.moved) + ' moved (' + size(r.bytes) + ')'
                + (r.left ? ', ' + num(r.left) + ' left where they were' : '') + '<small>' + esc(r.record) + '</small></span>'
                + (r.undone ? '<span class="note">put back</span>' : '<button class="btn quiet sm" type="button" data-undo="' + esc(r.record) + '" data-what="' + num(r.moved) + ' files (' + size(r.bytes) + ')">Put back</button>') + '</div>';
            }).join('') : '';
          return d.waiting.length > 0;
        }).catch(function () { return false; });
      }
      function load() {
        runs().then(function (busy) { return ask({matches: 1}).then(function (d) { return [busy, d]; }); }).then(function (x) {
          var d = x[1]; busyNow = x[0]; depts = d.depts; tops = d.tops || []; sugg = busyNow ? [] : d.matches; big = busyNow ? {} : Object.assign({copies: d.copies}, d.groups);
          Object.keys(plan).forEach(function (r) { if (plan[r].dept !== SHARED && depts.indexOf(plan[r].dept) < 0) delete plan[r]; });   // a department taken out of Setup
          // what was opened before is opened again; a folder that is gone since is forgotten
          gone = {}; var L = busyNow ? [] : Object.keys(look);
          return Promise.all(L.map(function (r) { return inside([r], '').then(function () { if (!sugg.some(function (m) { return parent(m.rel) === r; })) delete look[r]; }).catch(function () {}); }));
        }).then(function () { asked = true; $('fqCard').dataset.k = ''; save(); draw(); })
          .catch(function (e) { $('fqCard').innerHTML = '<div class="banner bad"><div class="txt"><b>Could not read what waits.</b> ' + esc(e.message) + '</div></div>'; });
        ask({tree: ''}).then(function (d) { kids[''] = d.folders; draw(); })
          .catch(function (e) { $('dvTree').innerHTML = '<div class="banner bad" style="margin:10px"><div class="txt"><b>Could not read the archive&rsquo;s folders.</b> ' + esc(e.message) + '</div></div>'; });
      }

      // the two views: Drag and drop first; the list (every row worked out at once) when asked for
      var listRead = false, tuRead = false, dragRead = false;
      function show(v) {
        window.driveBar($('dvBar'), DRV, v === 'tidy' ? 'tidy' : 'filein');
        $('pgWhat').innerHTML = { drag: 'Folders in the archive that are not in a department’s folder yet. Rushes asks where each one goes. Nothing moves until you press Review and move.',
          tidy: 'The archive as Finder shows it: drag to move, right-click to rename or remove. Each change happens at once, and Undo puts it back.',
          list: 'The same as File in, worked out for every folder at once, as a list to tick.' }[v];
        try { localStorage.setItem('rushes-reorg-view', v); } catch (e) {}
        if (history.replaceState) history.replaceState(null, '', { tidy: '#tidy', drag: '#filein', list: '#list' }[v]);
        // the side bar has Reorganize and Tidy up, both this page: the one showing is the one marked
        document.querySelectorAll('.rail a.nav[href^="/structure.php"]').forEach(function (a) {
          if ((a.getAttribute('href') === '/structure.php#tidy') === (v === 'tidy')) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current'); });
        document.querySelectorAll('.views button').forEach(function (b) { b.classList.toggle('on', b.dataset.view === v); });
        $('dragView').hidden = v !== 'drag'; $('listView').hidden = v !== 'list'; $('tuView').hidden = v !== 'tidy';
        window.tidyRefresh = v === 'drag' ? load : v === 'tidy' ? window.tuLoad : window.tidyList;
        if (v === 'drag' && !dragRead) { dragRead = true; load(); }          // File in works out what to ask: only when it is opened (0.18.31)
        if (v === 'list' && !listRead) { listRead = true; window.tidyList(); }
        if (v === 'tidy' && !tuRead) { tuRead = true; window.tuLoad(); }
      }
      document.querySelectorAll('.views button').forEach(function (b) { b.onclick = function () { show(b.dataset.view); }; });
      // the tab: from the address (the side bar's Tidy up opens #tidy), else the last one used here
      var v = 'drag';              // the side menu says which (File in, Tidy up); with no address, File in
      var h = { '#tidy': 'tidy', '#filein': 'drag', '#list': 'list' }[location.hash]; if (h) v = h;
      window.addEventListener('hashchange', function () { var x = { '#tidy': 'tidy', '#filein': 'drag', '#list': 'list' }[location.hash]; if (x) show(x); });
      show(v);
    })();
    </script>
  </div>
  </main>
<?php $SIDE_SELF = true; require __DIR__ . '/db/side.php'; ?>
</div>
</div>
