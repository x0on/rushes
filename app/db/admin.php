<?php
// admin.php — the workspace for keeping the archive healthy.
//
// Everything here follows one rule: a tool appears when something is true, not
// because it exists. The rail says what the app can do; the tiles and cards say
// what it should do right now. A tile with a number on it IS the button.
//
// state.php works all of that out. This file renders it and sends instructions
// back. It decides nothing about media.
$NAV = 'admin';
require_once __DIR__ . '/auth.php';
require_sign_in();   // the whole page is behind the lock, not each button

// ⓘ: the explanation the page does not need to show all the time (tokens.css → .infotip)
$tip = fn($t) => '<span class="infotip" tabindex="0" data-tip="' . htmlspecialchars($t, ENT_QUOTES) . '">i</span>';
?><!doctype html>
<html lang="en">
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Manage &middot; Rushes</title>
<?php require __DIR__ . '/../head.php'; ?>
<style>
  .gaps { margin: 0 0 14px; border: 1px solid var(--warn); border-left-width: 4px; border-radius: var(--radius); background: var(--warn-bg); padding: 12px 14px }
  .gaps h3 { margin: 0 0 2px; font-size: 14px; color: var(--warn) } .gaps > p { margin: 0 0 8px; font-size: 12.5px; color: var(--muted) }
  .gaps .gap { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 7px 0; border-top: 1px solid var(--line-soft); font-size: 13px }
  .gaps .gap span { flex: 1; min-width: 220px }
  /* Describe's top: what runs, how far, what needs you (0.18.29) */
  .nw { border: 1px solid var(--line); border-radius: var(--radius); overflow: hidden } .nw-in { padding: 16px 18px }
  .nw-top { display: flex; gap: 10px; align-items: flex-start } .nw-top > div { flex: 1; min-width: 0 }
  .nw h3 { margin: 0; font-size: 19px; font-weight: 650 } .nw-top p { margin: 3px 0 0; font-size: 13.5px; color: var(--muted) }
  .nw-bar { display: grid; grid-template-columns: 118px 1fr 150px; gap: 14px; align-items: center; margin-top: 12px; font-size: 13.5px }
  .nw-bar i { height: 8px; border-radius: 4px; background: var(--line); overflow: hidden } .nw-bar i b { display: block; height: 100%; background: var(--accent) }
  .nw-bar em { font-style: normal; text-align: right } .nw-bar.off { color: var(--muted) }
  #nwMore { margin-top: 14px; font-size: 13px; color: var(--muted) } #nwMore > summary { cursor: pointer; width: max-content } #nwMore > div { margin-top: 8px; overflow-wrap: anywhere }
  .nw-need { border-top: 1px solid var(--warn); background: var(--warn-bg); padding: 4px 18px; font-size: 13.5px }
  .nw-need > div { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 8px 0 } .nw-need > div + div { border-top: 1px solid var(--line) }
  .nw-need span { flex: 1; min-width: 220px } .nw-need .top::before { content: '⚠'; color: var(--warn) }
  #adDlg { border: 1px solid var(--line); border-radius: 12px; padding: 18px 20px; width: min(600px, 92vw); max-height: 84vh; background: var(--bg); color: var(--fg) }
  #adDlg::backdrop { background: rgba(0, 0, 0, .5) } #adDlg:not([open]) { display: none }
  .ad-head { display: flex; align-items: center; margin-bottom: 12px } .ad-head h3 { flex: 1; margin: 0; font-size: 17px }
  #adFind { width: 100%; box-sizing: border-box; padding: 9px 11px; font: 13.5px var(--font); border: 1px solid var(--line); border-radius: var(--radius-sm); background: var(--surface); color: var(--fg) }
  #adSaid:empty { display: none } #adList { height: 48vh; overflow: auto; margin-top: 6px } #adList h4 { margin: 16px 0 4px; font-size: 12.5px; font-weight: 500; color: var(--muted) }
  .ad-row { display: grid; grid-template-columns: 1fr 110px 92px; gap: 12px; align-items: center; min-height: 44px; border-top: 1px solid var(--line); font-size: 13.5px }
  .ad-row > :nth-child(n+2) { text-align: right; white-space: nowrap } .ad-row .lnk { text-align: left; color: var(--fg); text-decoration: none } .ad-row .dim { color: var(--muted) } .ad-row .ok { color: var(--ok) } .ad-row .busy { color: var(--accent-text) }
  table.prep td.num { text-align: right; white-space: nowrap; color: var(--muted) } table.prep th.num { text-align: right }
  /* what needs a person stands out (0.18.26): amber, never green or plain */
  .goal-need { display: inline-block; padding: 1px 7px; border-radius: 999px; background: var(--warn-bg); color: var(--warn); border: 1px solid var(--warn); font-size: 11.5px; font-weight: 600; white-space: nowrap }
  tr.goal-stuck > td { background: var(--warn-bg) } tr.goal-stuck > td:first-child { box-shadow: inset 3px 0 0 var(--warn) }
  .br-list { border: 1px solid var(--line); border-radius: var(--radius-sm) }
  .br-list:empty { display: none }
  .br-list .br-row:last-child { border-bottom: 0 }
  .br-list .br-row { flex-wrap: wrap }
  .br-list .br-row .nm { white-space: normal; min-width: 160px }
  .br-list .br-row .nm small { display: block }
  .br-list .br-row select { width: auto; max-width: 230px; padding: 5px 8px; font: inherit; font-size: 12.5px }
  .br-list .br-row select.bad { border-color: var(--warn) }
  .br-list .br-row input[type=checkbox] { width: auto }
  .br-had { margin-top: 8px; font-size: 13px } .br-had summary { cursor: pointer; color: var(--muted); padding: 6px 2px } .br-had summary b { color: var(--ok) }
  .br-row { display: flex; gap: 8px; align-items: center; padding: 8px 14px; border-bottom: 1px solid var(--line); font-size: 13px }
  .br-row .nm { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
  .br-row small { color: var(--muted); white-space: nowrap }
  .br-row input { width: 58px; font: inherit; font-size: 12.5px; padding: 3px 6px }
  .br-row input.bad { border-color: var(--warn, #d9a441) }
  .br-row .to { flex: 1; min-width: 0; display: flex; align-items: center; gap: 6px; color: var(--muted); white-space: nowrap; overflow: hidden }
  .br-row .who { flex: 0 0 26%; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 600 }
  .br-now { display: flex; justify-content: space-between; align-items: baseline; gap: 12px }
  .br-now .lab { font-size: 12px; color: var(--muted) }
  .br-now .big { font-size: 18px; font-weight: 600 }
  .br-now .left { font-size: 22px; font-weight: 600; text-align: right }
  .br-track { height: 10px; border-radius: 99px; background: var(--line); margin: 14px 0 8px; overflow: hidden }
  .br-track i { display: block; height: 100%; background: var(--accent); border-radius: 99px; transition: width .6s }
  .br-facts { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; font-size: 12px; color: var(--muted) }
  .br-row button.x { all: unset; cursor: pointer; padding: 0 6px; color: var(--muted) }
  .br-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; padding: 14px }
  .br-tile { display: block; width: 100%; box-sizing: border-box; position: relative; text-align: left; font: inherit; color: inherit; background: none; border: 1px solid var(--line); border-radius: 10px; padding: 12px; cursor: pointer; min-height: 74px }
  .br-tile:hover, .br-tile:focus-visible { border-color: var(--accent) }
  .br-tile.on { border-color: var(--accent); background: color-mix(in srgb, var(--accent) 14%, transparent) }
  .br-tile.on::after { content: "✓"; position: absolute; top: 8px; right: 10px; color: var(--accent); font-weight: 700 }
  .br-tile[disabled] { opacity: .5; cursor: default }
  .br-tile b { display: block; font-weight: 600; overflow-wrap: anywhere; padding-right: 16px }
  .br-tile small { display: block; color: var(--muted); margin-top: 4px }
  .br-open { all: unset; cursor: pointer; font-size: 11.5px; color: var(--muted); margin-top: 6px; display: inline-block }
  .br-open:hover, .br-open:focus-visible { text-decoration: underline; color: inherit }
  .br-hint { padding: 28px 16px; text-align: center; color: var(--muted); font-size: 13px }
  .br-plus { display: block; margin: 0 auto 10px; width: 44px; height: 44px; border-radius: 10px; border: 1px solid var(--line); background: none; color: inherit; font-size: 24px; cursor: pointer }
  .br-plus:hover, .br-plus:focus-visible { border-color: var(--accent) }
  .br-dept { display: block; width: 100%; box-sizing: border-box; text-align: left; font: inherit; color: inherit; background: none; border: 0; border-bottom: 1px solid var(--line); padding: 9px 14px; cursor: pointer }
  .br-dept:hover, .br-dept:focus-visible { background: color-mix(in srgb, var(--accent) 10%, transparent) }
  .br-dept small { color: var(--muted); margin-left: 6px }
  .br-chosen { padding: 22px 16px; text-align: center }
  .br-chosen b { display: block; font-size: 16px; margin-bottom: 8px }
  .transfer-summary { margin: 16px 0; padding: 20px; border: 1px solid var(--line);
    border-radius: var(--radius); background: var(--surface) }
  .transfer-summary .job-top { display:flex; align-items:baseline; justify-content:space-between; gap:16px; flex-wrap:wrap }
  .transfer-summary h2 { margin:0; font-size:15px }
  .transfer-summary .job-percent { font-size:28px; font-weight:650; font-variant-numeric:tabular-nums }
  .transfer-summary progress { display:block; width:100%; height:8px; margin:14px 0;
    border:0; border-radius:4px; overflow:hidden; appearance:none; background:var(--line); color:var(--accent) }
  .transfer-summary progress::-webkit-progress-bar { background:var(--line); border-radius:4px }
  .transfer-summary progress::-webkit-progress-value { background:var(--accent); border-radius:4px }
  .transfer-summary progress::-moz-progress-bar { background:var(--accent); border-radius:4px }
  .transfer-summary .job-percent small { font-size:14px; font-weight:500; color:var(--muted) }
  .transfer-summary p { margin:5px 0; line-height:1.5 }
  .big-head { padding: 16px 18px }
  .bh { display: flex; gap: 12px; align-items: flex-start; flex-wrap: wrap }
  .bh .t { flex: 1 1 280px; min-width: 0 }
  .bh-n { font-size: 20px; font-weight: 650; letter-spacing: -.01em; margin-bottom: 2px }
  .big-head .btns { margin-top: 12px }
  .chips { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 12px }
  .chips button { font: 12.5px var(--font); border: 1px solid var(--line); background: var(--surface); color: var(--muted);
    border-radius: 14px; padding: 3px 11px; cursor: pointer }
  .chips button[aria-pressed="true"] { background: var(--fg); color: var(--bg); border-color: var(--fg) }
  .grp { padding: 10px 14px; border-top: 1px solid var(--line) } .grp:first-child { border-top: 0 }
  .grp-h { display: flex; gap: 10px; align-items: baseline } .grp-h b { flex: 1; min-width: 0; overflow-wrap: anywhere }
  .cp { display: flex; gap: 10px; align-items: center; padding: 3px 0 3px 2px; font-size: 12.5px }
  .cp .p { flex: 1; min-width: 0; overflow-wrap: anywhere; color: var(--muted) }
  .cp.keep .p { color: var(--fg) }
  .tag { font-size: 11px; font-weight: 650; border-radius: 9px; padding: 1px 8px; background: var(--ok-bg); color: var(--ok); white-space: nowrap }
  .tag.go { background: var(--raised); color: var(--muted) }
  .cp .lnk { font-size: 12px; white-space: nowrap }
  .ov-now { margin: 4px 0 12px; font-size: 13.5px; color: var(--muted) } .ov-now b { color: var(--fg); font-weight: 600 }
  .drv-c .meter i { background: var(--muted) } .drv-c .meter i.hot { background: var(--warn) } .drv-c .meter i.full { background: var(--bad) }
  .mk { margin-top: 8px; padding: 8px 10px; border: 1px solid var(--line); border-radius: 8px; font-size: 12.5px; cursor: default; flex-basis: 100% }
  .mk label { display: flex; gap: 6px; align-items: baseline; margin: 4px 0 } .mk small { color: var(--muted) } .mk .btns { margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center }
  .drv-c .inS { font-size: 12px; margin-top: 4px } .drv-c .acts { margin-top: 8px } .drv-c .acts .lnk { font-size: 12px }
  .also { padding: 4px 14px 12px } .also .row { gap: 10px; flex-wrap: wrap; padding: 7px 0; border-top: 1px solid var(--line) }
  .also .row svg { width: 20px; height: 20px; color: var(--muted); flex: none } .also .row .nm { flex: 1; min-width: 160px }
  .also .row .nm small { color: var(--muted); margin-left: 8px }
  #worth .row { gap: 10px; flex-wrap: wrap } #worth .row .nm { flex: 1; min-width: 200px } #worth .row .nm small { display: block; color: var(--muted) }
  .drvs { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; padding: 12px 14px 14px }
  .drv-c { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; background: var(--bg); min-width: 0 }
  .drv-c .top { display: flex; gap: 10px; align-items: center } .drv-c .top svg { flex: none; width: 28px; height: 28px; color: var(--muted) }
  .drv-c.arch .top svg { color: var(--accent, var(--fg)) }
  .drv-c b { font-size: 13.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
  .drv-c .kind { font-size: 11.5px; color: var(--muted) }
  .drv-c .meter { margin: 8px 0 4px } .drv-c .sp { font-size: 12px; color: var(--muted) }
  .drv-c .roles { display: flex; gap: 4px; flex-wrap: wrap; margin-top: 6px }
  .drv-c .roles span { font-size: 11px; border-radius: 9px; padding: 1px 8px; background: var(--raised); color: var(--fg) }
  .drv-c .roles .conn { font: inherit; font-size: 11px; border-radius: 9px; padding: 1px 8px; background: transparent; color: var(--warn, #d9a441); border: 1px solid currentColor; cursor: pointer }
  .drv-c .lnow { font-size: 12px; margin-top: 6px }
  /* the three levels (db/drive.php): on each card, and big on the drive's own page */
  /* the rest of a drive, on hover: under the card, over what is below it, so nothing moves */
  .drv-c { position: relative } #drivesNow { overflow: visible }
  .drv-c .xtra { display: none; position: absolute; left: -1px; right: -1px; top: calc(100% - 9px); z-index: 6; padding: 8px 12px 10px;
                 background: var(--bg); border: 1px solid var(--muted); border-top: 0; border-radius: 0 0 10px 10px;
                 font-size: 12px; color: var(--muted); box-shadow: 0 10px 22px rgba(0,0,0,.14) }
  .drv-c .xtra > div + div { margin-top: 5px } .drv-c .xtra .go { color: var(--faint); font-size: 11.5px }
  @media (hover: hover) { .drv-c.open:hover .xtra { display: block } .drv-c.open:hover { border-radius: 10px 10px 0 0 } }
  details.also > summary, .hctl details > summary { cursor: pointer; padding: 6px 0; font-size: 12.5px; color: var(--muted) }
  details.also > summary small { margin-left: 6px; color: var(--faint) }
  .hctl details > summary b { color: var(--fg); font-weight: 600 } .hctl details > summary .amber { color: var(--warn) }
  .hctl details[open] > summary { margin-bottom: 2px }
  .drv-c.open { cursor: pointer } .drv-c.open:hover { border-color: var(--muted) }
  .lvs { margin-top: 8px; display: grid; gap: 3px }
  .lv { display: grid; grid-template-columns: 112px 1fr 48px; white-space: nowrap; gap: 8px; align-items: center; font-size: 11.5px; color: var(--muted) }
  .lv i { height: 4px; border-radius: 2px; background: var(--raised); overflow: hidden } .lv i b { display: block; height: 100%; background: var(--ok) }
  .lv em { font-style: normal; text-align: right; color: var(--fg) } .lv.off em { color: var(--muted) }
  .drv-c .more { font-size: 11.5px; color: var(--muted); margin-top: 6px }
  .hl > div { display: grid; grid-template-columns: 90px 1fr auto; gap: 12px; align-items: center; padding: 9px 14px; border-top: 1px solid var(--line-soft); font-size: 13px }
  .hico { width: 17px; height: 17px; align-self: center; color: var(--ok) } .hico svg { width: 17px; height: 17px; display: block }
  .hl .fine b { font-size: 15px; color: var(--ok) } .hl .fine span { grid-column: 2 / 4 }
  .hl > div:first-child { border-top: 0 } .hl b { font-size: 17px; font-weight: 650; font-variant-numeric: tabular-nums } .hl span { color: var(--muted) }
  .hl .bad b { color: var(--bad) } .hl .warn b { color: var(--warn) } .hl .ok b { color: var(--ok) } .hl .run b { font-size: 13.5px; grid-column: 1 / 3 } .hl .run span { display: none }
  @media (max-width: 700px) { .hl > div { grid-template-columns: 70px 1fr } .hl .btn { grid-column: 2 } }
  .dlv { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; padding: 12px 14px 14px }
  .dlv > div { border: 1px solid var(--line); border-radius: 10px; padding: 10px 12px; background: var(--bg) }
  .dlv .lab { font-size: 11px; text-transform: uppercase; letter-spacing: .07em; color: var(--faint); font-weight: 650 }
  .dlv .lab .infotip { text-transform: none; letter-spacing: 0; font-weight: 400 }
  .dlv .big { font-size: 20px; font-weight: 650; margin: 2px 0 6px } .dlv .lv { grid-template-columns: 1fr } .dlv .lv i { height: 6px }
  .dlv p { font-size: 12.5px; color: var(--muted); margin: 8px 0 0; line-height: 1.5 }
  .dlv .btn { margin-top: 8px; white-space: normal; max-width: 100% }
  #dvFolders td.n, #dvFolders th.n { text-align: right; white-space: nowrap }
  #dvFolders .pc { display: inline-block; width: 46px; height: 4px; border-radius: 2px; background: var(--raised); vertical-align: middle; margin-left: 6px; overflow: hidden }
  #dvFolders .pc b { display: block; height: 100%; background: var(--ok) }
  #dvFolders tr.wait td:first-child small { color: var(--warn) }
  .crumbs { font-size: 13px; padding: 10px 14px 0 } .crumbs a { color: var(--muted) }
  .cp-what { margin: 10px 0 0; font-size: 13px; color: var(--muted) } .cp-what p { margin: 4px 0 0; max-width: 90ch } .cp-what summary { cursor: pointer; font-size: 12.5px }
  .cp-what b { color: var(--fg) }
  .cp-route { display: flex; gap: 10px; align-items: center; flex-wrap: wrap }
  .cp-route label, .cp-opts > label { display: flex; gap: 8px; align-items: center; font-size: 13px; color: var(--muted) }
  .cp-route select, .cp-opts input[type=text], .cp-opts input:not([type]) { padding: 7px 10px; font: 13.5px var(--font); border: 1px solid var(--line);
    border-radius: var(--radius-sm); background: var(--bg); color: var(--fg); min-width: 200px }
  .cp-route .arrow { color: var(--muted); font-size: 16px }
  .cp-opts { display: flex; gap: 18px; align-items: center; flex-wrap: wrap; margin-top: 12px }
  .cp-when { display: flex; gap: 14px; flex-wrap: wrap; font-size: 13px }
  .bk .runs .row small { color: var(--muted); margin-left: 6px }
  .cp .p .same { opacity: .55 } .cp .p b { font-weight: 600; color: var(--fg) }     /* where two copies' paths differ */
  .dbox { margin-top: 12px } .dbox .in { padding: 12px 14px } .dbox .in > p { margin: 0 0 10px }
  .dbox .ex { font-size: 12.5px; color: var(--muted); margin: 0 0 10px; padding-left: 12px; border-left: 2px solid var(--line) }
  .dbox .ex div { overflow-wrap: anywhere; padding: 1px 0 } .dbox .ex b { color: var(--fg); font-weight: 600 }
  .dbox .row { gap: 10px; flex-wrap: wrap } .dbox .row .nm { flex: 1; min-width: 160px }
  .dbox .row .nm small { color: var(--muted); margin-left: 6px }
  .rr { margin-top: 18px }
  .rr .row { gap: 12px; flex-wrap: wrap } .rr .nm small { display: block; color: var(--muted); white-space: normal }
  details.fold > summary { cursor: pointer; color: var(--muted); font-size: 13px }
  .actk { display: inline-flex; gap: 4px; flex-wrap: wrap; margin-left: 10px; vertical-align: middle }
  .actk button { font: 12px var(--font); border: 1px solid var(--line); background: var(--bg); color: var(--muted); border-radius: 12px; padding: 1px 9px; cursor: pointer }
  .actk button[aria-pressed="true"] { background: var(--fg); color: var(--bg); border-color: var(--fg) }
  .hctl { display: block; margin: 12px 0; padding: 10px 14px;
          border: 1px solid var(--line); border-radius: var(--radius); font-size: 13px; background: var(--surface) }
  .hctl .t { flex: 1; min-width: 220px; color: var(--muted) }
  .hctl .t b { color: var(--fg); font-weight: 600 }
  .hctl .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--faint); flex: none }
  .hctl .dot.ok { background: var(--ok) } .hctl .dot.off { background: var(--bad) }
  .hctl .btn { padding: 6px 12px; font-size: 12.5px }
  /* People: a group is a row of faces cut from the stills, and what to do with it */
  .pp { border-top: 1px solid var(--line); padding: 12px 0 } .pp:first-child { border-top: 0 }
  .pp .faces { display: flex; gap: 6px; flex-wrap: wrap }
  .pp .face { width: 92px; height: 92px; border-radius: 8px; overflow: hidden; position: relative; background: var(--line); border: 2px solid transparent; padding: 0; cursor: pointer }
  .pp .face img { position: absolute; max-width: none }
  #ppDlg { border: 1px solid var(--line); border-radius: 12px; padding: 16px; width: min(820px, 92vw); background: var(--bg); color: var(--fg) }
  #ppDlg::backdrop { background: rgba(0, 0, 0, .55) }
  #ppBig { position: relative; line-height: 0 } #ppBig img, #ppBig video { width: 100%; border-radius: 8px; background: #000 }
  #ppBig i { position: absolute; border: 2px solid #fff; outline: 1px solid #000; border-radius: 4px; pointer-events: none }
  .pp .do { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; margin-top: 8px }
  .pp .do input { width: 220px }
  /* 0.18.19: the unnamed list is compact (eight small faces a row; the rest on asking), and a person has a page */
  .pp.small .face { width: 60px; height: 60px } .pp.small:not(.all) .face:nth-child(n+9) { display: none }
  .pp .fw { position: relative; display: inline-block; line-height: 0 }
  .pp .fx { position: absolute; top: 3px; right: 3px; width: 20px; height: 20px; border-radius: 50%; border: 0; padding: 0; background: rgba(0,0,0,.65); color: #fff; font: 600 13px/20px var(--font); cursor: pointer; opacity: 0 }
  .pp .fw:hover .fx, .pp .fx:focus-visible { opacity: 1 } .pp .fx:hover { background: var(--bad, #c0392b) }
  .pp.sec .do { margin: 0 0 8px }
  #ppOne h3 { margin: 22px 0 0; font-size: 14px }
  .pp.also { border-top: 0; padding-top: 0; margin-left: 18px; padding-left: 12px; border-left: 2px solid var(--accent) }
  .seg { display: inline-flex; gap: 0; flex: none }
  .seg .btn { border-radius: 0; padding: 6px 12px; font-size: 12.5px } .seg .btn + .btn { margin-left: -1px }
  .seg .btn:first-child { border-radius: 8px 0 0 8px } .seg .btn:last-child { border-radius: 0 8px 8px 0 }
  .seg .btn.on { background: var(--accent); color: #fff; border-color: var(--accent) }
  .hctl .note { margin: 6px 0 0; font-size: 12.5px; color: var(--muted) }
  /* switches, as in Rushes Helper's own window: on means it runs */
  .hctl .hgrp { margin: 4px 0 2px; font-size: 11px; letter-spacing: .08em; text-transform: uppercase; color: var(--muted) }
  .hctl .hgrp + .row { border-top: 0 }
  .hctl .row { display: flex; align-items: center; gap: 12px; padding: 9px 0; border-top: 1px solid var(--line) }
  .hctl .row .t { flex: 1; min-width: 0; color: var(--fg) }
  .hctl .row .t small { display: block; margin-top: 2px; color: var(--muted); line-height: 1.45 }
  .dv-more { position: relative } .dv-more > summary { list-style: none; padding: 2px 12px; font-size: 18px; line-height: 1.2 } .dv-more > summary::-webkit-details-marker { display: none }
  .dv-menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 5; min-width: 230px; display: flex; flex-direction: column; gap: 2px; padding: 6px;
             background: var(--panel, var(--bg)); border: 1px solid var(--line); border-radius: 10px }
  .dv-menu .btn { text-align: left; border-color: transparent; white-space: nowrap }
  .dv-set .row { display: flex; align-items: center; gap: 14px; padding: 11px 14px; border-top: 1px solid var(--line); font-size: 13.5px }
  .dv-set .row:first-child { border-top: 0 }
  .dv-set .t { flex: 1; min-width: 0 } .dv-set .t small { display: block; margin-top: 2px; color: var(--muted); font-size: 12px; line-height: 1.45 }
  .dv-set .sw { appearance: none; -webkit-appearance: none; width: 38px; height: 22px; border-radius: 11px; border: 0; padding: 0; background: var(--line); position: relative; cursor: pointer; flex: none }
  .dv-set .sw:after { content: ""; position: absolute; top: 2px; left: 2px; width: 18px; height: 18px; border-radius: 50%; background: #fff; transition: left .15s }
  .dv-set .sw.on { background: var(--accent) } .dv-set .sw.on:after { left: 18px }
  .dv-set .sw:disabled { opacity: .45; cursor: default }
  .dv-badge { font-size: 12px; padding: 3px 10px; border-radius: 99px; border: 1px solid var(--line); color: var(--muted); background: none; white-space: nowrap }
  .dv-badge.ok { color: var(--ok); border-color: color-mix(in srgb, var(--ok) 45%, transparent) }
  button.dv-badge { cursor: pointer; color: var(--warn); border-color: color-mix(in srgb, var(--warn) 55%, transparent); font: inherit; font-size: 12px }
  .chev { display: inline-block; transition: transform .15s; color: var(--muted) } details[open] > summary .chev { transform: rotate(90deg) }
  .dv-next { display: flex; align-items: center; gap: 12px; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line); font-size: 13px; color: var(--muted) }
  .dv-next span { flex: 1 }
  .hctl .sw { appearance: none; -webkit-appearance: none; width: 38px; height: 22px; border-radius: 11px; border: 0; padding: 0;
              background: var(--line); position: relative; cursor: pointer; flex: none }
  .hctl .sw:after { content: ""; position: absolute; top: 2px; left: 2px; width: 18px; height: 18px; border-radius: 50%;
                    background: #fff; transition: left .15s }
  .hctl .sw.on { background: var(--accent) } .hctl .sw.on:after { left: 18px }
  .hctl .sw:disabled { opacity: .45; cursor: default }
  .hctl .sw:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px }
  .transfer-summary .now { border: 0; padding: 0; margin: 16px 0 10px; background: none }
  .transfer-summary .hctl { border: 0; border-top: 1px solid var(--line); border-radius: 0; background: none;
                            margin: 16px 0 0; padding: 14px 0 0 }
  .hctl .alarm { margin-top: 8px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 10px 12px;
                 border: 1px solid var(--bad); background: var(--bad-bg); border-radius: 8px; color: var(--fg) }
  .hctl .alarm p { margin: 0; flex: 1; min-width: 240px; line-height: 1.5 }
  .mgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 12px }
  .mo { border: 1px solid var(--line); border-radius: 8px; overflow: hidden; background: var(--bg); font-size: 12.5px }
  .mo img, .mo .said { display: block; width: 100%; aspect-ratio: 16 / 9; object-fit: cover; background: var(--line) }
  .mo .said { display: flex; align-items: center; justify-content: center; font-size: 24px; color: var(--muted) }
  .mo .b { padding: 8px 10px 10px; line-height: 1.45 }
  .mo .tc { font-size: 11px; color: var(--accent-text) }
  .mo .ons { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 6px }
  .mo .ons span { font-size: 10.5px; padding: 1px 7px; border-radius: 99px; border: 1px solid var(--line); color: var(--muted) }
  .mo .ons span.txt { background: var(--warn-bg); border-color: var(--warn) }
  .mo small { display: block; margin-top: 6px; color: var(--faint); font-size: 11px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap }
  #ptBox > summary::-webkit-details-marker { display: none }
  table.prep { width: 100%; border-collapse: collapse; font-size: 13px }
  table.prep th { text-align: left; font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--faint);
                  font-weight: 650; padding: 6px 8px; border-bottom: 1px solid var(--line) }
  table.prep tr.sum { cursor: pointer } table.prep tr.sum:hover td { background: var(--raised) } table.prep tr.sum.on td { border-bottom-color: transparent }
  table.prep tr.sum .lv { display: block; margin-top: 5px; max-width: 220px } table.prep tr.sum .lv i { display: block; height: 4px; border-radius: 2px; background: var(--line); overflow: hidden }
  table.prep tr.sum .lv b { display: block; height: 100%; background: var(--accent) }
  .rowtog { background: none; border: 0; padding: 0; width: 18px; color: var(--muted); cursor: pointer; font-size: 11px; text-align: left }
  .detbox { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 6px 22px; padding: 4px 0 12px; font-size: 13px }
  .detbox h4 { margin: 0 0 4px; font-size: 11px; font-weight: 650; letter-spacing: .08em; text-transform: uppercase; color: var(--faint) }
  @media (max-width: 900px) { .detbox { grid-template-columns: 1fr } }
  table.prep.folddone tr.isdone { display: none } table.prep tr.donefold td { padding: 6px 8px; background: var(--bg) }
  details.rmenu { display: inline-block; position: relative; margin-left: 4px; vertical-align: middle }
  details.rmenu > summary { list-style: none; cursor: pointer; padding: 1px 9px 3px; border: 1px solid var(--line); border-radius: 7px; font-size: 15px; line-height: 1.2; color: var(--muted) }
  details.rmenu > summary::-webkit-details-marker { display: none } details.rmenu[open] > summary, details.rmenu > summary:hover { background: var(--raised); color: var(--fg) }
  details.rmenu > div { position: absolute; right: 0; top: calc(100% + 4px); z-index: 20; min-width: 190px; padding: 5px; background: var(--surface); border: 1px solid var(--line); border-radius: 10px; box-shadow: 0 10px 26px rgba(0,0,0,.18) }
  details.rmenu > div button { display: block; width: 100%; text-align: left; padding: 7px 10px; border: 0; border-radius: 7px; background: none; color: var(--fg); font: 13px var(--font); cursor: pointer; white-space: nowrap }
  details.rmenu > div button:hover { background: var(--raised) }
  table.prep td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: top }
  table.prep .ok { color: var(--ok) } table.prep .busy { color: var(--accent-text); font-weight: 600 }
  table.prep .bad { color: var(--warn) } table.prep .dim { color: var(--faint) }
  #anTools .sw { appearance: none; -webkit-appearance: none; width: 38px; height: 22px; border-radius: 11px; border: 0; padding: 0;
                 background: var(--line); position: relative; cursor: pointer; flex: none }
  #anTools .sw:after { content: ""; position: absolute; top: 2px; left: 2px; width: 18px; height: 18px; border-radius: 50%;
                       background: #fff; transition: left .15s }
  #anTools .sw.on { background: var(--accent) } #anTools .sw.on:after { left: 18px }
  #anTools .sw.big { width: 52px; height: 30px; border-radius: 15px } #anTools .sw.big:after { width: 26px; height: 26px }
  #anTools .sw.big.on:after { left: 24px }
  #anTools .sw:disabled { opacity: .45; cursor: default } #anTools .sw:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px }
  #anTools .aimain { display: flex; align-items: center; gap: 14px }
  #anTools .aimain .t { flex: 1; min-width: 0 } #anTools .aimain .t b { font-size: 16px }
  #anTools .aimain .t small, #anTools .airow small { display: block; margin-top: 2px; color: var(--muted) }
  #anTools .airow { display: flex; align-items: center; gap: 12px; margin-top: 12px; padding-top: 12px; border-top: 1px solid var(--line) }
  #anTools .ok { color: var(--ok) } #anTools > div { margin-top: 4px } #anTools .spin { margin-right: 6px }
  .warnline { margin: 12px 0 0; padding: 10px 12px; border: 1px solid var(--warn); background: var(--warn-bg); border-radius: 8px; font-size: 13px }
  .spin { display:inline-block; width:10px; height:10px; border:2px solid var(--line); border-top-color:var(--accent);
          border-radius:50%; animation:spin .9s linear infinite; vertical-align:-1px }
  @keyframes spin { to { transform: rotate(360deg) } }
  /* opened at a drive's page: only the loading lines until its drive is known */
  .pad > #pgLoad { display: none } .pad.reading > #pgLoad { display: block } .pad.opening > * { display: none !important } .pad.opening > #pgLoad, .pad.opening > #err:not([hidden]) { display: block !important }
</style>

<div class="app" style="grid-template-rows:1fr">
<div class="with-rail with-side">

<?php $RAIL = 'overview'; require __DIR__ . '/rail.php'; ?>

  <main class="work">
    <div class="pad">
      <!-- a drive's own bar: on its page and on every section opened from it (Duplicates, Cache, Copy) -->
      <div id="dvBar" hidden></div>
      <div class="head">
        <h1 id="title">Overview</h1>
        <span class="sub" id="built"></span>
      </div>

      <div id="err" class="banner bad" hidden></div>
      <!-- a drive's page opened by its address: its drive comes with the state, and until then it is not Overview -->
      <div id="pgLoad" class="load"></div>
      <?php if (pass_is_default()): ?>
      <div class="banner warn" id="pwBanner">
        <div class="txt"><b>The admin password is still the default</b>
          <?php if (!on_mac()): ?>
          Anyone on this network can open this page and move your files. Change it &mdash; it takes ten seconds.
          <?php elseif (getenv('RUSHES_OTHERS') === '1'): ?>
          Other devices are let in, but none can open Rushes until you change it. Only this Mac can now.
          <?php else: ?>
          Only this Mac can open Rushes now. Change it before you let other devices in.
          <?php endif; ?></div>
        <button class="btn" type="button" id="pwGo">Change the password</button>
      </div>
      <?php endif; ?>

      <!-- what is happening, first: the helper's work (a tidy-up, a copy) as a box with its bar, or one line -->
      <div class="now" id="now" hidden></div>
      <p class="ov-now" id="ovNow"></p>
      <!-- Not finished (0.18.26): what was started and left part-way, said by Rushes and not left to be remembered -->
      <div id="ovGaps" class="gaps" hidden></div>
      <div class="tiles" id="tiles"></div>
      <!-- the drives Rushes uses, and the rest this Mac sees (state.php drives_in, drives_other) -->
      <div class="panel" id="drivesNow" style="margin-top:14px" hidden></div>
      <!-- only when there is something: a suggestion each, with the page that handles it -->
      <div class="panel" id="worth" style="margin-top:14px" hidden></div>

      <!-- the helper itself: is it there, which version, and its buttons -->
      <div class="hctl" id="hctl" hidden></div>

      <section id="transferSummary" class="transfer-summary" aria-label="Transfer job" hidden></section>
      <div id="cards"></div>
      <!-- rule 5 of DEVELOPING.md: what repeats by itself is never invisible -->
      <details id="repeats" style="margin:14px 0"><summary>What runs by itself</summary>
        <table class="prep" style="margin-top:8px"><thead><tr><th>What</th><th>How often</th><th>Last</th><th></th></tr></thead><tbody id="repeatRows"></tbody></table>
      </details>

      <!-- ══ transfers ══ -->
      <section id="pane-transfers" hidden>
        <!-- Bring in (0.18.5): a drive kept where it is, its folders copied into the archive, each where a person puts it
             (db/tidy.php ?bring=). In place of From → To, which has nothing to offer for such a drive. -->
        <div id="brIn" hidden>
          <!-- what is being copied now, how far and about how long: over everything, so it is seen without scrolling (0.18.9) -->
          <div class="panel" id="brBar" style="margin-top:8px;padding:16px 18px" hidden></div>
          <!-- Bring in, one page (0.18.25): From any drive, its folders ticked, each row saying where it will go.
               Before: three boxes and one department for all, and no way here from a drive Setup did not list. -->
          <p class="note" id="brWhat" style="margin:8px 0 0">Copy folders from a drive or a server into the archive. Nothing is removed from where it came from. A camera card comes in through <a href="/ingest.php">Ingest</a>.</p>
          <div class="panel" style="margin-top:10px">
            <div style="padding:14px">
              <div class="cp-route"><label>From <select id="brFrom" aria-label="From"><option>Looking for drives…</option></select></label><span class="arrow">&rarr;</span><span id="brTo" class="note"></span></div>
              <div id="brAdd" class="banner warn" style="margin:12px 0 0" hidden><div class="txt"></div></div>
              <div id="brMain" hidden>
                <div id="brStat" class="banner" style="margin:12px 0 10px"><div class="txt"></div></div>
                <div id="brCrumb" class="note" style="margin:0 0 6px"></div>
                <div id="brList" class="br-list"></div>
                <details id="brHadBox" class="br-had" hidden><summary id="brHadSum"></summary><div id="brHad"></div></details>
                <div class="btns" style="margin-top:12px"><button class="btn" id="brGo" type="button" disabled>Copy</button><span class="note" id="brSaid"></span></div>
              </div>
            </div>
          </div>
          <div class="panel" style="margin-top:14px" id="brWasBox" hidden>
            <header><b id="brWasSum">Waiting</b><span class="n">change a year, or take a folder off with ×</span></header>
            <div id="brWas"></div>
          </div>
          <details class="panel" style="margin-top:14px" id="brDoneBox" hidden>
            <summary style="padding:10px 14px;cursor:pointer"><b id="brDoneSum">Copied</b> <span class="note" id="brDoneHint"></span></summary>
            <div id="brDone"></div>
            <div class="btns" style="padding:10px 14px" id="brBackRow" hidden><button class="btn quiet" id="brBack" type="button" data-job="bring-back" data-doing="putting back…" title="Put back on the drive what Remove from the drive took off it">Put back</button><span class="note" id="brBackSaid"></span></div>
          </details>
          <div id="rrBring"></div>
        </div>
        <div id="cpAll">
        <!-- From → To, chosen here (HOW-IT-WORKS.md → Copying): a whole drive into the archive, once;
             or the archive onto another drive, once or every night (db/backup.php) -->
        <div class="panel" id="cpPick" style="margin-top:8px">
          <header><b>Copy or back up</b><?= $tip('Copying is the careful way to move a lot at once. Each file is checked after it lands; a stop (a drive unplugged, Pause) carries on where it was; nothing already there is copied twice, nothing different is ever replaced, and nothing is ever deleted. Cards and new shoots come in through Ingest instead.') ?></header>
          <div style="padding:14px">
            <div class="cp-route">
              <label>From <select id="cpFrom"></select></label>
              <span class="arrow">&rarr;</span>
              <label>To <select id="cpTo"></select></label>
            </div>
            <div id="cpOpts" class="cp-opts" hidden>
              <label>Folder on that drive <input id="cpFolder" value="Rushes backup" maxlength="80"></label>
              <span class="cp-when">
                <label><input type="radio" name="cpWhen" value="1" checked> Every night</label>
                <label><input type="radio" name="cpWhen" value="0"> <span id="cpOnce">Only when I press Back up now</span></label>
              </span>
            </div>
            <p class="note" id="cpExplain" style="margin:10px 0 0"></p>
            <!-- the three kinds of copy, one click away: From and To come first, and the kind chosen is explained under them (cpExplain) -->
            <details class="cp-what"><summary>The three things this page does</summary>
              <p><b>Copy once</b> &mdash; a whole drive or server into the archive, folder by folder. From: that drive &rarr; To: the archive.
                (Cards and new shoots come in through Ingest.)</p>
              <p><b>Back up</b> &mdash; a second copy of the archive on another drive, every night or when you ask. From: the archive &rarr; To: that drive.
                It only adds: nothing on that drive is ever replaced or deleted.</p>
              <p><b>Copy a drive onto another</b> &mdash; a copy of one drive kept on another, once or every night. From: that drive &rarr; To: the other drive.
                Not added to Search: it is not the archive.</p>
            </details>
            <div class="btns" style="margin-top:12px"><button class="btn" id="cpGo" type="button" hidden></button><span class="note" id="cpSaid"></span></div>
          </div>
        </div>
        <div id="cpBackup"></div>
        <div id="cpBring">
        <div class="head" style="margin:26px 0 12px">
          <h1 style="font-size:14px">Copy from <span id="from">&mdash;</span>
            into <span id="to">&mdash;</span></h1>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px" id="panes">
          <div class="panel">
            <header><b>Not copied yet</b><span class="n" id="leftSum"></span></header>
            <div class="scroll load" id="todo"></div>
          </div>
          <div class="panel">
            <header><b>Already copied</b><span class="n" id="rightSum"></span></header>
            <div class="scroll load" id="landed"></div>
          </div>
        </div>
        <p class="note" id="queuenote" style="margin:12px 0 0"></p>
        <div class="btns" style="margin-top:12px">
          <button class="btn" id="goCopy" disabled>Copy</button>
          <button class="btn quiet" id="allTodo">Tick all</button>
          <span class="note" id="selnote">Nothing ticked.</span>
        </div>
        </div>
        <p class="note" id="watchhint" style="margin:16px 0 0"></p>
        </div>
      </section>

      <!-- ══ duplicates ══ -->
      <!-- Find, look, Remove, Recover (HOW-IT-WORKS.md → Duplicates): Rushes chooses which copy
           stays and says why; a person can choose another, per group. Remove puts the other copies
           in Recently Removed; nothing is deleted until someone presses Delete All. -->
      <section id="pane-duplicates" hidden>
        <div class="panel big-head" style="margin-top:8px">
          <div class="bh">
            <div class="t"><div class="bh-n" id="dHead">Duplicates</div><div class="note" id="dSub"></div></div>
            <!-- Drives kept where they are (Setup 01): each looked at on its own, with its own Recently Removed -->
            <select id="dupDrive" aria-label="Where" hidden></select>
          </div>
          <div class="btns" id="dBtns"></div>
          <p class="note" id="dSaid" style="margin:8px 0 0"></p>
        </div>
        <!-- three kinds, three decisions (db/dupgroups.php): same folder, same job, different jobs -->
        <div id="dBoxes"></div>
        <div class="panel" id="dList" style="margin-top:12px" hidden>
          <header><b id="dListHead"></b><span class="n"><a href="#" id="dListClose">Close</a></span></header>
          <div id="dGroups"></div>
          <div class="btns" style="padding:10px 14px" id="dMoreBox" hidden><button class="btn quiet" id="dMore">Show more</button></div>
        </div>
        <div id="rrDup"></div>
      </section>

      <!-- ══ one drive (Overview → a card): its three levels, its folders, what can be done on it ══ -->
      <section id="pane-drive" hidden>
        <!-- 0.18.14: what the drive is and how full, one next step when there is one, then what waits to be deleted,
             its everyday settings (a switch, a short button, a sentence beside each), and the rare things under ⋯.
             Before: four long buttons in a row, with Recently Removed at the very bottom. -->
        <div class="panel" style="margin-top:8px;padding:16px 18px" id="dvCard">
          <div class="br-now" style="align-items:flex-start"><div><div class="big" id="dvHead"></div><div class="lab" id="dvSub"></div></div>
            <span style="display:flex;gap:8px;align-items:center"><span id="dvBadge"></span>
            <details class="dv-more" id="dvMore"><summary class="btn quiet" aria-label="More that can be done with this drive" title="More">⋯</summary><div class="dv-menu" id="dvActs"></div></details></span></div>
          <a href="#" class="note" id="dvBack" hidden>&larr; All drives</a>
          <div id="dvFull"></div>
          <div id="dvNext"></div>
          <div id="dvMk"></div>
          <p class="note" id="dvSaid" style="margin:8px 0 0"></p>
        </div>
        <div id="rrDrive"></div>
        <div class="panel" style="margin-top:12px" id="dvSetBox"><header><b>This drive in Rushes</b></header><div class="dv-set" id="dvSet"></div></div>
        <!-- what wants looking after on this drive, each a count, each opened where it is fixed -->
        <div class="panel" style="margin-top:12px" id="dvHealthBox"><header><span class="hico"><?= icon('health') ?></span><b>Health</b><span class="n">what needs you on this drive</span></header><div class="hl load" id="dvHealth"></div></div>
        <!-- folded until asked for (0.18.13): a long table that pushed what matters off the page -->
        <details class="panel" style="margin-top:12px" id="dvFoldersBox">
          <summary style="padding:10px 14px;cursor:pointer;display:flex;gap:10px;align-items:baseline;list-style:none"><span class="chev" aria-hidden="true">›</span><b>Folders</b><span class="note" id="dvFoldN">what is on it, folder by folder</span><span class="n" id="dvAt" style="margin-left:auto"></span></summary>
          <div class="dlv" id="dvLevels"></div>
          <div class="crumbs" id="dvCrumbs"></div>
          <div id="dvFolders" style="padding:8px 14px 14px"></div>
        </details>
      </section>

      <!-- ══ cache ══ -->
      <!-- Files editing software rebuilds by itself. Counted from the search database, so it
           takes a second. Remove puts them in Recently Removed, like duplicate copies. -->
      <section id="pane-cache" hidden>
        <div class="panel big-head" style="margin-top:8px">
          <div class="bh"><div class="t"><div class="bh-n" id="cHead">Counting&hellip;</div>
            <div class="note" id="cSub">Editing software makes these again from the originals when it needs them.</div></div></div>
          <div class="btns">
            <button class="btn" id="cMove" disabled>Remove</button>
            <button class="btn quiet" id="cBack">Recover</button>
          </div>
          <p class="note" id="cSaid" style="margin:8px 0 0"></p>
        </div>
        <!-- where Remove puts them, and where the space comes back (Delete All): right under the buttons (0.18.1) -->
        <div id="rrCache"></div>
        <div class="panel" style="margin-top:12px">
          <div id="cRows"><div class="empty">Counting&hellip;</div></div>
        </div>
        <details class="fold" style="margin-top:12px">
          <summary>Never touched <span class="note" id="cKeepN"></span>
            <span class="infotip" tabindex="0" data-tip="Someone's work, not cache: auto-saves you open when a project will not, project backups, Capture One's adjustments, Resolve's stills. Remove never moves them.">i</span></summary>
          <div class="panel" style="margin-top:8px"><div id="cKeep"></div></div>
        </details>
        <details class="fold" style="margin-top:8px">
          <summary>A few examples of what would move</summary>
          <div id="cEx" class="code block" style="white-space:pre;overflow-x:auto;margin-top:8px"></div>
        </details>
      </section>

      <!-- ══ activity ══ -->
      <section id="pane-activity" hidden>
        <div class="panel" style="margin-top:8px">
          <header><b>What has happened, and who did it</b>
            <span class="actk" id="actKinds"><button data-k="all" aria-pressed="true">Everything</button><button data-k="in">In</button><button data-k="out">Out</button><button data-k="changed">Changes</button><button data-k="check">Checks</button><button data-k="problem">Problems</button></span></header>
          <div id="events" class="load"></div>
        </div>
        <details style="margin-top:16px">
          <summary class="note" style="cursor:pointer">Show the technical log — Rushes' jobs and the helper's work (its lines say helper), in the order they happened:
            newest at the bottom, the last few screens only. The Rushes app shows the same log</summary>
          <pre id="log" class="code block" style="max-height:420px;overflow:auto;
               white-space:pre-wrap;margin-top:10px">&nbsp;</pre>
        </details>
      </section>

      <!-- ══ describe ══ -->
      <section id="pane-describe" hidden>
        <!-- 1 the AI: is it here, and when it runs -->
        <div class="panel" style="margin-top:8px">
          <header><b>AI</b> <span class="note">· describes every shot, on the helper; nothing is sent anywhere</span></header>
          <div style="padding:14px">
            <div id="anTools" class="load"></div>
            <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:10px">
              <button class="btn quiet" id="anPause" type="button" hidden></button>
              <span class="note" id="anPauseSaid"></span>
            </div>
          </div>
        </div>

        <!-- 2 the folders: one job per folder, proxies on Rushes, then descriptions on the helper -->
        <div class="panel" style="margin-top:14px">
          <header><b>Folders to describe</b><?= $tip('Two steps for each folder, in order. 1 · Previews, made by Rushes: a small copy of each video (H.264) that plays in any browser, kept in their own folder, PROXIES, with the same paths as the originals; made at low priority, and a file that arrived in the last two hours waits, so nothing still being copied is touched. 2 · Descriptions, on the helper: every shot, a sentence, the text on screen, shot size, people, light, themes and tags, and everything said, in its language; the cuts and sound from the preview, the pictures from the original at full quality. Kept in _rushes/analysis; nothing in the archive changes. Folders run one at a time, top to bottom; nothing is done twice, so adding a folder again only does what is new.') ?>
            <button class="btn quiet" id="prepChoose" type="button" style="margin-left:auto">+ Add folder</button></header>
          <div style="padding:14px">
            <!-- 0.18.29: is it working, when is it done, does it need you; the rest is under Details -->
            <div class="nw" id="nw">
              <div class="nw-in">
                <div class="nw-top"><div><h3 id="nwName">Reading the list…</h3><p id="nwSay"></p></div>
                  <button class="btn" id="nwStart" type="button" hidden>Start now</button>
                  <button class="btn quiet" data-px="proxy-stop" id="pxStop" type="button" hidden>Stop</button></div>
                <div id="nwBars"></div>
                <details id="nwMore"><summary>Details</summary><div id="pxState"></div><div id="nwLog"></div></details>
              </div>
              <div class="nw-need" id="nwNeed" hidden></div>
            </div>
            <p class="note" id="prepSaid" role="status" style="margin:10px 0 0"></p>
            <dialog id="adDlg" aria-labelledby="adTitle">
              <div class="ad-head"><h3 id="adTitle">Add folder</h3><button class="btn quiet sm" id="adClose" type="button" aria-label="Close">✕</button></div>
              <input id="adFind" type="search" autofocus autocomplete="off" placeholder="Find a folder" aria-label="Find a folder">
              <p class="note" id="adSaid" role="status"></p>
              <div id="adList"></div>
            </dialog>
            <div id="prepTable" style="margin-top:12px"></div>
          </div>
        </div>

        <!-- 3 proxy quality: folded, the default suits almost everyone -->
        <details class="panel" id="ptBox" style="margin-top:14px">
          <summary style="padding:12px 14px;cursor:pointer;list-style:none;display:flex;gap:8px;align-items:center">
            <b>Preview quality</b> <span class="note" id="ptNow"></span> <span class="note" style="margin-left:auto">Change</span></summary>
          <div style="padding:0 14px 14px">
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 12px">
              <select id="ptSet" style="padding:7px 10px;font:13.5px var(--font);border:1px solid var(--line);border-radius:var(--radius-sm);background:var(--bg);color:var(--fg)">
                <optgroup label="<?= on_mac() ? 'On the Mac\'s media engine' : 'On the video chip' ?> — fast, the processor stays free">
                  <option value="720 4">720p · 4 Mbit/s — about 30 MB a minute (the default)</option>
                  <option value="720 6">720p · 6 Mbit/s — about 45 MB a minute</option>
                  <option value="1080 4">1080p · 4 Mbit/s — about 30 MB a minute</option>
                  <option value="1080 6">1080p · 6 Mbit/s — about 45 MB a minute</option>
                </optgroup>
                <optgroup label="In software — often a better picture than an older chip; slower, uses the processor">
                  <option value="720 sw">720p · software — about 25 MB a minute (varies with the shot)</option>
                  <option value="1080 sw">1080p · software — about 50 MB a minute (varies with the shot)</option>
                </optgroup>
              </select>
              <button class="btn quiet" id="ptSave" type="button">Use this setting</button>
              <a href="#" class="note" id="ptGo"<?= on_mac() ? ' hidden' : '' ?>>Test on a clip…</a><?= on_mac() ? '' : $tip('Pick one clip from the archive in Finder. Twenty seconds of it are made at each setting, and a still from each appears beside one from the original, at the same moment: choose by eye. Previews made from then on use it; the ones already made stay as they are. Nothing is uploaded (Safari\'s button says Upload, but only the clip\'s name and size are read) and nothing in the archive changes. The test clips are kept in _rushes/proxy-test, to play full screen.') ?>
            </div>
            <input id="ptPick" type="file" accept="video/*,.mxf,.MXF,.mts,.MTS" hidden>
            <p class="note" id="ptSaid" style="margin:8px 0 0"></p>
            <div id="pxTest"></div>
          </div>
        </details>

        <!-- 4 what has been described -->
        <div class="panel" style="margin-top:14px">
          <header><b>Described so far</b></header>
          <div style="padding:14px"><div class="tiles load" id="anTiles"></div></div>
        </div>

        <div class="panel" style="margin-top:14px">
          <header><b>Latest described</b> <span class="note">· to check the quality, shot by shot</span></header>
          <div id="anLatest" class="mgrid load" style="padding:14px"></div>
        </div>
      </section>

      <!-- ══ people (people.php: who is in the footage) ══ -->
      <!-- ══ places (0.18.6, places.php): where footage was shot, from what a drone or a phone wrote in its file ══ -->
      <section id="pane-places" hidden>
        <div class="panel" style="margin-top:8px">
          <header><b>Places</b> <span class="note">· footage that says where it was shot (original drone flights, phone clips), gathered by spot. A place is in Search once you name it</span></header>
          <div style="padding:14px">
            <p class="note" id="plStat" style="margin:0"></p>
            <p class="note" id="plSaid" role="status" style="margin:8px 0 0;min-height:1.3em"></p>
            <datalist id="plNames"></datalist>
          </div>
          <div id="plNamed"></div>
        </div>
        <div class="panel" style="margin-top:14px">
          <header><b>Spots with no name yet</b><span class="n" id="plSum"></span></header>
          <div id="plSpots" class="load"></div>
        </div>
      </section>

      <section id="pane-people" hidden>
        <div class="panel" style="margin-top:8px">
          <header><b>People</b> <span class="note">· faces that look alike, grouped on the helper; nothing is sent anywhere. Nobody is in Search until you name them</span></header>
          <div style="padding:14px">
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">
              <span class="seg" id="ppTabs">
                <button class="btn quiet on" type="button" data-t="new">Unnamed</button><button class="btn quiet" type="button" data-t="named">Named</button><button class="btn quiet" type="button" data-t="discarded">Discarded</button>
              </span>
              <span class="note" id="ppStat"></span>
              <button class="lnk" type="button" id="ppNew" hidden></button>
            </div>
            <p class="note" id="ppSaid" role="status" style="margin:10px 0 0;min-height:1.3em"></p>
            <datalist id="ppNames"></datalist>
            <div id="ppList" class="load"></div>
            <button class="btn quiet" id="ppMore" type="button" hidden style="margin-top:12px">Show more</button>
            <div id="ppOne" hidden></div>
            <dialog id="ppDlg" aria-labelledby="ppDlgName">
              <div id="ppBig"></div>
              <p style="margin:10px 0 2px"><b id="ppDlgName"></b></p>
              <p class="note" id="ppDlgDir" style="margin:0 0 12px"></p>
              <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn" type="button" id="ppPlay">Play from here</button>
                <a class="btn quiet" id="ppFind" href="#">Find it in Search</a>
                <button class="btn quiet" type="button" data-act="notthis" id="ppNot">Not this person</button>
                <button class="btn quiet" type="button" id="ppClose" style="margin-left:auto">Close</button>
              </div>
            </dialog>
            <details class="note" style="margin-top:14px"><summary>How this works</summary>
              <p>After a video is described, the helper looks for faces in its stills and puts faces that look alike in a group. A group is listed here once it is in more than one video.</p>
              <p><b>Name</b> a group and Search can look for footage with or without that person. Give the name someone already has and the two groups become one person. <b>Discard</b> a group you do not need: it never comes back and is never in Search. Click a face to see the whole still, the video it is from, and to play it there; <b>Not this person</b> takes a face that does not belong out of its group (and <b>Undo</b> puts it back). <b>Forget</b> takes a name or a discard back. <b>Separate</b>, on a named person, takes apart the groups that were joined to them.</p>
              <p>When the helper finds a group close to someone already named, the group offers that name (<b>Is this …? Yes</b>): one click joins it. Nothing is ever joined by itself.</p>
              <p><b>Children are left out:</b> a group whose faces are mostly from shots the describing AI saw only infants, children or teens in is not listed, cannot be named and is never in Search. The face tools know no ages, so a child always filmed beside adults can still show: Discard is for those.</p>
              <p>A face turned away, very small, or between two stills is not seen. “Who is not in it” in Search means Rushes did not find them: look before you publish.</p>
            </details>
          </div>
        </div>
      </section>

      <!-- ══ editors' projects (HOW-IT-WORKS.md → Projects in and out) ══ -->
      <section id="pane-projects" hidden>
<?php
require_once __DIR__ . '/schema.php'; db_init();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);
$ago = function (int $t): string { if (!$t) return '—'; $d = time() - $t;
    return $d < 3600 ? max(1, intdiv($d, 60)) . ' min ago' : ($d < 86400 ? intdiv($d, 3600) . ' h ago' : date('Y-m-d', $t)); };
$restDays  = (int)(settings()['projects']['rest_days'] ?? 10);
$asideDays = (int)(settings()['projects']['aside_days'] ?? 0);   // projects are kept on the NAS now, nothing to move aside by default
// What the runner moved lately, newest first (projects.php writes it)
$moves = array_reverse(array_slice(@file(web_dir() . '/projects-moves.tsv', FILE_IGNORE_NEW_LINES) ?: [], -8));
$prj = []; $r = db()->query('SELECT p.*, (SELECT COUNT(*) FROM delivered d WHERE d.project = p.path) AS taken FROM projects p ORDER BY saved DESC LIMIT 500');
while ($r && ($x = $r->fetchArray(SQLITE3_ASSOC))) $prj[] = $x;
// What each Watcher last said, and the end of its log: the same lines the editor sees on that computer.
$said = [];
foreach (watchers() as $k => $w) {
    $key = substr($k, 0, 16); $t = @file_get_contents(web_dir() . "/watchers/$key.txt") ?: '';
    [$head, $log] = array_pad(explode("\n--\n", $t, 2), 2, '');
    $f = []; foreach (explode("\n", $head) as $l) { [$a, $b] = array_pad(explode("\t", $l, 2), 2, ''); $f[$a] = $b; }
    $said[$key] = ['host' => $w['host'] ?? $key, 'at' => (int)($f['at'] ?? 0), 'state' => $f['state'] ?? '', 'now' => $f['now'] ?? '', 'log' => trim($log)];
}
?>
        <div class="panel" style="margin-top:8px">
          <header><b>Editors' projects</b> <span class="note">as each editor's Rushes Watcher reports them, newest save first</span></header>
<?php if (!$prj): ?>
          <div class="empty">No project reported yet. Pair an editor's computer in Setup &rarr; Editors' work, and its projects appear here after their next save.</div>
<?php else: ?>
          <div style="overflow-x:auto"><table class="prep"><thead><tr><th>Project</th><th>Computer</th><th>Last saved</th>
            <th title="files the project uses from outside the archive">From outside</th><th>Missing</th><th>In the archive</th><th>State</th></tr></thead><tbody>
<?php foreach ($prj as $p):
    $idle = (int)$p['saved'] ? time() - (int)$p['saved'] : 0;
    $state = $p['state'] === 'aside' ? 'moved aside' : ($idle > $restDays * 86400 ? 'resting' : 'active');
    // why it will, or will not, be moved aside: said before it happens
    $when = $state !== 'resting' || !$asideDays ? ''
          : ((string)$p['archived'] === '' ? 'stays: no copy of the project in the archive yet'
          : ((string)$p['missing'] !== '' ? 'stays: files it uses are missing'
          : 'its folder moves aside after ' . date('j M', max((int)$p['saved'], (int)$p['aside_at']) + $asideDays * 86400))); ?>
            <tr><td><b><?= $h($p['name']) ?></b><div class="note"><?= $h($p['path']) ?></div></td>
              <td><?= $h($p['host']) ?></td><td><?= $ago((int)$p['saved']) ?></td>
              <td><?= (int)$p['outside'] ?></td>
              <td<?= $p['missing'] !== '' ? ' class="bad" title="' . $h($p['missing']) . '"' : '' ?>><?= $p['missing'] !== '' ? count(explode(';', $p['missing'])) : '0' ?></td>
              <td><?= (int)$p['taken'] ?> file<?= (int)$p['taken'] === 1 ? '' : 's' ?><?= $p['archived'] ? '<div class="note">project kept: ' . $h($p['archived']) . '</div>' : '' ?></td>
              <td title="resting: no save for <?= $restDays ?> days; nothing moves"><?= $state ?>
                <?= $state === 'moved aside' ? '<div class="note">' . date('j M Y', (int)$p['aside_at']) . ', to _Moved aside</div>'
                    . '<button type="button" class="ghost" data-back="' . $h(dirname($p['path'])) . '">Bring it back</button>'
                    : ($when !== '' ? '<div class="note">' . $h($when) . '</div>' : '') ?></td></tr>
<?php endforeach; ?>
          </tbody></table></div>
<?php endif; ?>
<?php if ($moves): ?>
          <div class="note" style="padding:10px 14px">Moved lately:
            <?php foreach ($moves as $m): [$t, $w, $d, $why] = array_pad(explode("\t", $m), 4, ''); ?>
              <div><?= date('j M H:i', (int)$t) ?> · <?= $h($d) ?> · <?= $w === 'aside' ? 'moved aside' : 'brought back' ?><?= $why === 'ok' ? ' ✓' : ' — ' . $h($why) ?></div>
            <?php endforeach; ?></div>
<?php endif; ?>
        </div>
        <script>
        // Bring it back: asked twice, on the button; the runner does it within a minute.
        document.querySelectorAll('[data-back]').forEach(function (b) {
          b.onclick = async function () {
            b.disabled = true;
            try {
              var r = await (await fetch('/db/projects.php', {method: 'POST', body: new URLSearchParams({action: 'back', folder: b.dataset.back})})).json();
              b.outerHTML = '<div class="note">' + (r.error ? 'Did not happen: ' + r.error : r.said).replace(/</g, '&lt;') + '</div>';
            } catch (e) { b.disabled = false; b.textContent = 'Could not ask — try again'; }
          };
        });
        </script>
    <!-- ══ Premiere projects after a tidy-up ══ -->
    <div class="panel" id="relink" style="margin-top:14px"><header><b>Edit projects after a tidy-up</b><?= $tip('A tidy-up moves footage, so a project that used it opens with "media offline". Choose the project here and Rushes points every clip at where the tidy-up put it, from the record of every move. You get a copy, "name (relinked)"; the file you chose is not changed. It is read on this computer: only the file paths written in it are sent to Rushes, never the project. — Premiere: the project itself (.prproj). Final Cut Pro: export the library or event as XML (.fcpxml), relink it here, and import the copy. DaVinci Resolve: export the timeline as FCPXML or as XML, relink it here, and import the copy.') ?></header><div style="padding:14px">
      <p class="note" style="margin:0 0 10px;color:var(--fg)">Points a project&rsquo;s clips at where a tidy-up put them. You get a copy; the file you chose is not changed.</p>
      <div class="btns">
        <button class="btn" type="button" id="rlGo" title="A Premiere project, or an XML from Final Cut or Resolve">Choose file&hellip;</button>
        <input type="file" id="rlPick" accept=".prproj,.fcpxml,.xml" hidden>
      </div>
      <p class="note" id="rlSaid" style="margin:10px 0 0"></p>
      <div id="rlOut"></div>
    </div></div>
    <script>
    (function () {
      var $ = function (id) { return document.getElementById(id); };
      var esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); };
      var ENT = {amp: '&', lt: '<', gt: '>', quot: '"', apos: "'"};
      var dec = function (s) { return s.replace(/&(#x[0-9a-f]+|#\d+|\w+);/gi, function (m, e) {
        return e[0] === '#' ? String.fromCodePoint(e[1].toLowerCase() === 'x' ? parseInt(e.slice(2), 16) : +e.slice(1)) : (ENT[e] || m); }); };
      var enc = function (s) { return s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); };
      var TEXT = />([^<>]{3,2000})</g;                 // every piece of text in the project
      var isPath = function (s) { return /[\\/]/.test(s) && /\.\w{2,5}$/.test(s); };
      // file:///Volumes/A/b.mov -> /Volumes/A/b.mov; file:///Z:/A -> Z:\A; file://server/share/A -> \\server\share\A
      var toPath = function (u) {
        var m = u.match(/^file:\/\/([^\/]*)(\/.*)$/i); if (!m) return '';
        var p; try { p = decodeURIComponent(m[2]); } catch (e) { return ''; }
        if (m[1] && m[1].toLowerCase() !== 'localhost') return '\\\\' + m[1] + p.replace(/\//g, '\\');
        return /^\/[A-Za-z]:/.test(p) ? p.slice(1).replace(/\//g, '\\') : p;
      };
      // and back, written the way the file wrote it (with or without "localhost")
      var toUrl = function (p, was) {
        var pre = /^file:\/\/localhost\//i.test(was) ? 'file://localhost' : 'file://';
        var segs = function (s) { return s.split(/[\\\/]+/).filter(Boolean).map(encodeURIComponent).join('/'); };
        if (/^\\\\/.test(p)) { var parts = p.split('\\').filter(Boolean); return 'file://' + parts.shift() + '/' + segs(parts.join('/')); }
        if (/^[A-Za-z]:/.test(p)) return pre + '/' + p.slice(0, 2) + '/' + segs(p.slice(2));
        return pre + '/' + segs(p);
      };
      $('rlGo').onclick = function () { $('rlPick').value = ''; $('rlPick').click(); };
      $('rlPick').onchange = async function () {
        var f = (this.files || [])[0], said = $('rlSaid'), out = $('rlOut');
        if (!f) return;
        out.innerHTML = ''; said.textContent = 'Reading ' + f.name + ' on this computer…';
        try {
          if (!window.DecompressionStream) throw new Error('this browser is too old to open a Premiere project (Safari 16.4 or newer, or Chrome, is needed)');
          var buf = await f.arrayBuffer(), b = new Uint8Array(buf, 0, 2);
          var xml = b[0] === 0x1f && b[1] === 0x8b      // a .prproj is gzipped XML
            ? await new Response(new Blob([buf]).stream().pipeThrough(new DecompressionStream('gzip'))).text()
            : new TextDecoder().decode(buf);
          var head = xml.slice(0, 4000);
          var kind = /<PremiereData/.test(head) ? 'premiere' : /<fcpxml/.test(head) ? 'fcpxml' : /<xmeml/.test(head) ? 'xmeml' : '';
          if (!kind) throw new Error(f.name + ' is not a Premiere project, an FCPXML, or an XML from Premiere or Resolve');
          // FCPXML and XML name each file as an address (file:///Volumes/…): a path in, a path out.
          var URLS = kind === 'fcpxml' ? /(\ssrc=")(file:[^"]+)(")/g : /(<pathurl>)(file:[^<]+)(<\/pathurl>)/g;
          var found = new Set();
          if (kind === 'premiere') xml.replace(TEXT, function (m, t) { var d = dec(t); if (isPath(d)) found.add(d); return m; });
          else xml.replace(URLS, function (m, a, u) { var p = toPath(dec(u)); if (p) found.add(p); return m; });
          said.textContent = 'Looking up where the ' + found.size.toLocaleString() + ' files this project names are now…';
          var r = await (await fetch('/db/relink.php', {method: 'POST', body: new URLSearchParams({paths: JSON.stringify(Array.from(found))})})).json();
          if (r.error) throw new Error(r.error);
          if (!r.moved) {
            said.textContent = '';
            out.innerHTML = '<div class="banner ok"><div class="txt"><b>Nothing in ' + esc(f.name) + ' was moved by a tidy-up.</b> ' +
              (r.tidyups ? 'Its ' + found.size.toLocaleString() + ' files are where the project expects them, as far as Rushes moved them.'
                         : 'No tidy-up has run yet, so every file is where it was.') + ' No copy is needed.</div></div>';
            return;
          }
          var n = 0, fixed = kind === 'premiere'
            ? xml.replace(TEXT, function (m, t) { var to = r.map[dec(t)]; if (!to) return m; n++; return '>' + enc(to) + '<'; })
            : xml.replace(URLS, function (m, a, u, c) { var to = r.map[toPath(dec(u))]; if (!to) return m; n++; return a + enc(toUrl(to, dec(u))).replace(/"/g, '&quot;') + c; });
          var ext = (f.name.match(/\.(prproj|fcpxml|xml)$/i) || ['', 'xml'])[1];
          var blob = kind === 'premiere'
            ? await new Response(new Blob([fixed]).stream().pipeThrough(new CompressionStream('gzip'))).blob()
            : new Blob([fixed], {type: 'application/xml'});
          var name = f.name.replace(/\.(prproj|fcpxml|xml)$/i, '') + ' (relinked).' + ext, url = URL.createObjectURL(blob);
          said.textContent = '';
          out.innerHTML = '<div class="banner ok"><div class="txt"><b>' + r.moved.toLocaleString() + ' file' + (r.moved === 1 ? '' : 's') +
            ' pointed at where the tidy-up put ' + (r.moved === 1 ? 'it' : 'them') + '</b> (' + n.toLocaleString() + ' places in the project); ' +
            r.kept.toLocaleString() + ' left as they were. Open the copy in Premiere; the one you chose is unchanged.' +
            (r.missing.length ? '<br><b>' + r.missing.length + ' of them are not where the last tidy-up put them</b> — moved since, outside Rushes: ' +
              r.missing.slice(0, 5).map(esc).join(', ') + (r.missing.length > 5 ? ' …' : '') : '') +
            '<div class="btns" style="margin-top:10px"><a class="btn" id="rlGet" href="' + url + '" download="' + esc(name) + '">Save ' + esc(name) + '</a></div></div></div>';
        } catch (e) { said.textContent = 'Could not relink it: ' + e.message; }
      };
    })();
    </script>
        <div class="panel" style="margin-top:14px">
          <header><b>Editors' computers</b> <span class="note">what each Watcher is doing, and its log</span></header>
<?php if (!$said): ?>
          <div class="empty">None paired yet.</div>
<?php else: foreach ($said as $key => $s): ?>
          <details style="padding:10px 14px;border-bottom:1px solid var(--line)">
            <summary style="cursor:pointer"><b><?= $h($s['host']) ?></b> &middot; <?= $s['at'] ? $h($s['state'] ?: 'running') . ', heard ' . $ago($s['at']) : 'not heard from yet' ?>
              <?= $s['now'] !== '' ? '<span class="note"> &middot; ' . $h($s['now']) . '</span>' : '' ?></summary>
            <pre class="code block" style="max-height:300px;overflow:auto;white-space:pre-wrap;margin-top:8px"><?= $s['log'] !== '' ? $h($s['log']) : 'Nothing in its log yet.' ?></pre>
          </details>
<?php endforeach; endif; ?>
        </div>
      </section>

    </div>
  </main>

<?php require __DIR__ . '/side.php'; ?>
</div>
</div>

<script>
// A page that dies quietly looks exactly like a NAS that has stopped answering.
// Say which it is.
window.addEventListener('error', function (e) {
  var b = document.getElementById('err');
  if (!b) return;
  b.hidden = false;
  b.innerHTML = '<div class="txt"><b>This page has a bug</b>' +
    (e.message || 'script error') + (e.lineno ? ' (line ' + e.lineno + ')' : '') +
    ' — the archive itself is probably fine.</div>';
});

const $   = function (i) { return document.getElementById(i); };
const esc = function (s) { return (s || '').replace(/[&<>"]/g, function (c) {
  return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
const tb  = function (b) {
  return b >= 1e12 ? (b / 1e12).toFixed(2) + ' TB'
       : b >= 1e9    ? (b / 1e9).toFixed(1) + ' GB'
       : Math.round(b / 1e6) + ' MB';
};

let busy = null, ticked = new Set(), seeded = false, sig = '', secs = [], BIG = 1099511627776;
let pane = 'overview', latestTransfer = null, quiet = 0;
let dctx = null;                      // the drive the section open was opened for (its bar on top), or none
let drv = null;                       // the drive whose page is open (a card from state.php drives_in), and the folder in it
let lastRunning = '';                 // the job the runner says it is doing (state.php)
let lastQueued = [];                  // and those waiting their turn
let drvImported;                      // when the list of files was last taken in, as a drive's page last saw it
// Activity's filter: everything, or one kind (activity.php names them)
let actKind = 'all';
document.querySelectorAll('#actKinds button').forEach(function (b) {
  b.onclick = function () {
    actKind = b.dataset.k;
    document.querySelectorAll('#actKinds button').forEach(function (x) { x.setAttribute('aria-pressed', x === b); });
    load();
  };
});

// ── moving between sections ────────────────────────────────────────────────
// Where the minute's work runs: inside Rushes Helper on a Mac (HOW-IT-WORKS.md → Rushes on this Mac), or the server's runner
const ON_MAC = <?= on_mac() ? 'true' : 'false' ?>, WHERE = ON_MAC ? 'on this Mac' : 'on the server';
// Setup: drives are left on their own (not copied in whole). Then Bring in is a page of its own (0.18.25)
const IN_PLACE = <?= json_encode((settings()['organise']['shape'] ?? '') === 'in_place') ?>;
const CHIP = ON_MAC ? "the Mac's media engine" : 'the video chip';      // what makes the proxies
const TITLES = { overview: 'Overview', transfers: 'Copying', cache: 'Cache',
                 duplicates: 'Duplicates', describe: 'Describe', drive: 'Drive',
                 activity: 'Activity', projects: "Editors' projects", people: 'People', places: 'Places' };

// Not finished (0.18.26), on top of Overview: what Rushes knows was started and is not done, each with the one
// button that carries it on. A server brought in and never filed, folders the Describe list could not finish, a
// backup that is late. Nothing here when everything started was finished.
function drawGaps(d) {
  const arch = (d.drives_in || []).filter(function (x) { return x.kind === 'archive'; })[0], w = arch && arch.levels && arch.levels.wait;
  const L = [];
  ((w && w.from) || []).filter(function (f) { return f.n; }).sort(function (a, b) { return b.n - a.n; }).forEach(function (f) {
    L.push(['<b>' + esc(f.name) + '</b> was brought into the archive and is not filed yet: ' + f.n.toLocaleString() + ' file' + (f.n === 1 ? '' : 's') + ' still wait for a department', '/structure.php#filein', 'File in']); });
  if (w && w.n && !(w.from || []).length) L.push([w.n.toLocaleString() + ' files in the archive are not filed in a department yet', '/structure.php#filein', 'File in']);
  const G = d.goal || {};
  if (G.stuck) L.push(['<b>' + G.stuck + ' folder' + (G.stuck === 1 ? '' : 's') + '</b> on the Describe list ' + (G.stuck === 1 ? 'was' : 'were') + ' left unfinished: Rushes tried for a week and could not make what is missing', '#describe', 'Open Describe']);
  if (d.backup && d.backup.late) L.push(['<b>The backup is late</b>: the last good one is more than two days old', '#copy=' + encodeURIComponent(arch ? arch.root || arch.path : ''), 'Back up']);
  $('ovGaps').hidden = !L.length || pane !== 'overview';
  $('ovGaps').innerHTML = L.length ? '<h3>Not finished</h3><p>Started and left part-way. Each line has the button that carries it on.</p>' +
    L.map(function (x) { return '<div class="gap"><span>' + x[0] + '</span><a class="btn sm" href="' + x[1] + '">' + x[2] + '</a></div>'; }).join('') : '';
}
function show(which) {
  pane = which;
  $('title').textContent = TITLES[which] || 'Overview';
  document.querySelector('.head').hidden = which === 'drive' || (which === 'transfers' && !!dctx);      // a drive's Overview: its name is on its bar already (0.18.15)
  document.querySelectorAll('.rail .nav').forEach(function (b) {
    if (b.dataset.go === which && !(dctx && ['transfers', 'duplicates', 'cache'].includes(which))) b.setAttribute('aria-current', 'page');   // a drive's own page: its line under the drive is the one lit
    else b.removeAttribute('aria-current');
  });
  if (which === 'drive' && !drv) which = pane = 'overview';     // a reload on #drive: which drive is not kept
  ['transfers', 'duplicates', 'cache', 'describe', 'projects', 'people', 'places', 'activity', 'drive'].forEach(function (p) {
    $('pane-' + p).hidden = (p !== which);
  });
  // Overview shows the tiles and the cards; a section shows its own thing.
  // Activity in full: the short feed beside it would only repeat it
  document.querySelector('.with-side').classList.toggle('no-side', which === 'activity');
  if ($('pwBanner')) $('pwBanner').hidden = which !== 'overview';      // said where it is acted on: Overview (Setup has the form itself)
  $('tiles').hidden = (which !== 'overview');
  $('pgLoad').parentNode.classList.toggle('reading', which === 'overview' && !window.lastState);
  $('drivesNow').hidden = which !== 'overview' || !$('drivesNow').innerHTML;
  $('worth').hidden = which !== 'overview' || !$('worth').innerHTML;
  $('ovNow').hidden = which !== 'overview';
  if (window.lastState) drawGaps(window.lastState); else $('ovGaps').hidden = true;
  $('cards').hidden = (which !== 'overview');
  $('repeats').hidden = (which !== 'overview');
  $('transferSummary').hidden = !latestTransfer || !['overview','transfers'].includes(which);
  if (which === 'cache') { loadCache(); loadRemoved(); }
  if (which === 'duplicates') { loadDup(); loadRemoved(); }
  if (which === 'transfers') loadCopy();
  if (which === 'people') loadPeople(0);
  if (which === 'places') loadPlaces();
  if (which === 'drive') { loadDrive(); loadRemoved(); }
  // the drive's bar on top of what was opened for it; its address says so, so a reload or a link comes back to it
  if (!['drive', 'duplicates', 'cache', 'transfers'].includes(which)) dctx = null;
  if (which === 'drive' && drv) dctx = drv;
  $('dvBar').hidden = !dctx; if (!dctx) window.railGo(null);
  if (dctx) window.driveBar($('dvBar'), dctx.root || dctx.path, { drive: 'overview', duplicates: 'dup', cache: 'cache', transfers: 'copy' }[which]);
  const r = dctx ? encodeURIComponent(dctx.root || dctx.path) : '';
  try { history.replaceState(null, '', '#' + (dctx ? { drive: 'drive=', duplicates: 'dup=', cache: 'cache=', transfers: 'copy=' }[which] + r : which)); } catch (e) {}
  if (window.lastState) drawHelper(window.lastState);     // the switches show (or go) at once, not at the next refresh
  // Copy, on a drive kept where it is: its folders brought into the archive (0.18.5), not From → To
  // Bring in (0.18.25): the page of the menu's line and of a drive's own line, where drives are left on their own
  // (Setup): From is any drive. The archive's line is Back up (From → To, as before); where drives are copied in
  // whole (Setup's other answer) the page stays Copying, and Bring in is a kept drive's own.
  const br = which === 'transfers' && !(dctx && dctx.kind === 'archive') && (IN_PLACE || !!(dctx && dctx.source));
  if (which === 'transfers') $('title').textContent = br ? 'Bring in' : dctx && dctx.kind === 'archive' ? 'Back up' : 'Copying';
  $('brIn').hidden = !br; $('cpAll').hidden = !!br;
  if (br) { if (dctx) brFromSel = dctx.path; brFromSig = ''; loadRemoved(); brFromDraw(); }
}
document.addEventListener('click', function (e) {
  const a = e.target.closest && e.target.closest('[data-go-overview]'); if (!a) return;
  e.preventDefault(); hOpen = true; show('overview'); if (window.lastState) drawHelper(window.lastState); $('hctl').scrollIntoView({ block: 'start' });   // a link to the switches opens them
});
document.querySelectorAll('.rail .nav[data-go]').forEach(function (b) {
  b.onclick = function (e) { e.preventDefault(); dctx = null; show(b.dataset.go); };
});
// #drive=<root>, #dup=<root>, #cache=<root>, #copy=<root>: a drive's page, or a section opened for it. The drives
// come with the state, so an address read before it is kept and followed once they are here.
let wantRoute = null;
function route(h) {
  // Cache is the archive's, however it was opened (0.18.23: from Overview it had no drive, so it looked like another page)
  if (h === '#cache') h = '#cache=archive';
  const m = /^#(drive|dup|cache|copy)=(.+)$/.exec(h || '');
  if (!m) { const p = (h || '#overview').slice(1); show(TITLES[p] ? p : 'overview'); return; }
  document.querySelector('.work > .pad').classList.toggle('opening', !window.lastState);
  if (!window.lastState) { wantRoute = h; const on = document.querySelector('.rail .nav[aria-current]'); if (on) on.removeAttribute('aria-current'); return; }
  wantRoute = null;
  const x = window.driveOf(window.lastState, decodeURIComponent(m[2]));
  if (!x) { show('overview'); return; }
  dctx = x; const arch = x.kind === 'archive';
  if (m[1] === 'drive') { openDrive(x); return; }
  if (m[1] === 'dup') { show('duplicates'); $('dupDrive').value = arch ? '' : (x.source || ''); dupList = null; loadDup(); loadRemoved(); return; }
  if (m[1] === 'cache') { show('cache'); return; }
  cpWas = { from: arch ? '@archive' : x.path, to: null }; show('transfers'); loadCopy();
}
window.addEventListener('hashchange', function () { route(location.hash); });
// ── Places (places.php): where footage was shot, by the location a drone or a phone wrote in its file ───────
// A spot is the files shot within 300 m of each other. Rushes gathers them and shows what a person knows a spot
// by (a still, the folders its files are in, the map); the person names it. Two spots of one name are one place.
async function loadPlaces() {
  let d;
  try { d = await (await fetch('places.php?t=' + Date.now())).json(); } catch (e) { return; }
  if (d.error) { $('plSaid').textContent = d.error; return; }
  const num = function (x) { return (+x || 0).toLocaleString(); };
  $('plStat').textContent = !d.read && !d.todo ? 'No footage from a drone or a phone is in Search yet.'
    : num(d.with) + ' file' + (d.with === 1 ? ' says' : 's say') + ' where ' + (d.with === 1 ? 'it was' : 'they were') + ' shot, of ' + num(d.read) + ' read so far' +
      (d.todo ? ' · ' + num(d.todo) + ' still to read (a few hundred a minute, while the Rushes app is open)' : ' · all read') + '.';
  $('plNames').innerHTML = d.named.map(function (x) { return '<option value="' + esc(x.name) + '">'; }).join('');
  $('plNamed').innerHTML = d.named.map(function (x) {
    return '<div class="br-row"><span class="nm"><b>' + esc(x.name) + '</b> <small>' + num(x.n) + ' file' + (x.n === 1 ? '' : 's') + (x.spots > 1 ? ' · ' + x.spots + ' spots' : '') + '</small></span>' +
      '<a class="btn quiet" href="find.php?q=' + encodeURIComponent(x.name) + '">Find in Search</a>' +
      '<button class="btn quiet" type="button" data-forget="' + esc(x.name) + '" title="The spot has no name again, and is not in Search by it. The footage is untouched">Remove name</button></div>'; }).join('');
  $('plSum').textContent = d.spots.length ? d.spots.length + (d.spots.length === 300 ? '+' : '') + ' spot' + (d.spots.length === 1 ? '' : 's') : '';
  $('plSpots').innerHTML = d.spots.length ? d.spots.map(function (x, i) {
    return '<div class="br-row" style="align-items:flex-start">' +
      (x.still ? '<img loading="lazy" alt="" style="width:112px;height:63px;object-fit:cover;border-radius:6px;flex:none" src="thumb.php?fp=' + x.still.split(':')[0] + '&shot=' + x.still.split(':')[1] + '">'
               : '<span style="width:112px;height:63px;flex:none;border:1px dashed var(--line);border-radius:6px;display:grid;place-items:center;font-size:11px;color:var(--muted)">not described yet</span>') +
      '<span class="nm" style="white-space:normal"><b>' + num(x.n) + ' file' + (x.n === 1 ? '' : 's') + '</b> <small>in ' + x.folders.map(esc).join(' · ') + '</small><br>' +
      '<small><a href="https://www.openstreetmap.org/?mlat=' + x.lat + '&mlon=' + x.lon + '#map=17/' + x.lat + '/' + x.lon + '" target="_blank" rel="noopener">See it on a map</a> · ' + x.lat + ', ' + x.lon +
      ' · <a href="find.php?q=' + encodeURIComponent(x.file.slice(x.file.lastIndexOf('/') + 1)) + '" title="' + esc(x.file) + '">one of them, in Search</a></small></span>' +
      '<input list="plNames" maxlength="80" placeholder="Name this place" data-i="' + i + '" aria-label="Name this place" style="width:220px">' +
      '<button class="btn" type="button" data-name="' + i + '">Name it</button></div>'; }).join('')
    : '<div class="empty">' + (d.with ? 'Every spot has a name.' : 'Nothing to name yet.') + '</div>';
  const post = async function (body, b) {
    b.disabled = true;
    try {
      const r = await (await fetch('places.php', { method: 'POST', body: new URLSearchParams(body) })).json();
      if (r.error) throw new Error(r.error);
      await loadPlaces(); $('plSaid').textContent = r.said;
    } catch (e) { b.disabled = false; $('plSaid').textContent = 'Did not happen: ' + e.message; }
  };
  $('plSpots').querySelectorAll('[data-name]').forEach(function (b) {
    const inp = $('plSpots').querySelector('input[data-i="' + b.dataset.name + '"]'), x = d.spots[+b.dataset.name];
    const go = function () { const v = inp.value.trim(); if (!v) { inp.focus(); $('plSaid').textContent = 'Type its name first.'; return; } post({ name: v, lat: x.lat, lon: x.lon }, b); };
    b.onclick = go; inp.onkeydown = function (e) { if (e.key === 'Enter') go(); };
  });
  $('plNamed').querySelectorAll('[data-forget]').forEach(function (b) {
    b.onclick = function () { if (sure(b, 'Its footage leaves the Place filter and becomes a spot to name again. Nothing else changes.', 'place-off:' + b.dataset.forget)) post({ forget: b.dataset.forget }, b); };
  });
}
// ── People (people.php) ─────────────────────────────────────────────────────
// A group of faces that look alike, and the person's say over it. Every action answers in words (#ppSaid), and
// changes only its own card (0.17.1): the list is never asked for again under someone who is working down it.
let ppTab = 'new', PP_UNDO = null, PP_FAR = false, PP_FACE = null, PP_NEW = 0, PP_TOTAL = 0;
// A face, cut from its still: the still is placed inside a square so the face (and half as much around it) fills it
window.ppFit = function (im) {
  const b = im.parentNode, S = b.clientWidth, d = b.dataset, W = im.naturalWidth, H = im.naturalHeight;
  const side = Math.max(d.w * W, d.h * H) * 1.5, k = S / side;
  im.style.width = (W * k) + 'px';
  im.style.left = (-((+d.x + d.w / 2) * W - side / 2) * k) + 'px';
  im.style.top = (-((+d.y + d.h / 2) * H - side / 2) * k) + 'px';
};
function ppTabOf(g) { return g.state === 'named' ? 'named' : g.state === 'discarded' ? 'discarded' : 'new'; }
function ppFace(f) {
  return '<button type="button" class="face" title="See the whole still, and the video it is from" data-fp="' + f.fp + '" data-shot="' + f.shot + '" data-x="' + f.x + '" data-y="' + f.y + '" data-w="' + f.w + '" data-h="' + f.h + '" data-path="' + esc(f.path || '') + '" data-start="' + (f.start || 0) + '">' +
    '<img loading="lazy" alt="" onload="ppFit(this)" src="thumb.php?fp=' + f.fp + '&shot=' + f.shot + '"></button>';
}
function ppCard(g, also) {
  const t = ppTabOf(g), more = g.faces_shown.length - 8;
  // unnamed: a compact row (0.18.19), three times as many a screen; a named one opens as a page of its own
  return '<div class="pp' + (also ? ' also' : '') + (t === 'new' ? ' small' : '') + '" data-gid="' + g.gid + '"><div class="faces">' + g.faces_shown.map(ppFace).join('') + '</div>' +
    '<div class="do">' + (t === 'named' ? '<button class="btn" type="button" data-act="open" title="Everything under this name on one page: take out what is not them, add what may be">Open</button> ' : '') +
      '<span class="note">in ' + g.videos + ' video' + (g.videos === 1 ? '' : 's') + ' · ' + g.faces + ' face' + (g.faces === 1 ? '' : 's') +
      (g.child && t === 'named' ? ' · mostly seen as a child: left out of Search' : '') +
      (+g.unclear && t === 'new' ? ' · <span title="The face finder was unsure of these: side-on, blurred or drawn faces gathered together, seldom one person. They are listed last">unclear faces</span>' : '') + '</span>' +
    (t === 'new' && more > 0 ? ' <button class="lnk" type="button" data-act="allfaces">' + more + ' more</button>' : '') +
    // the helper finds it close to someone with a name: one click joins it
    (t === 'new' ? g.maybe.map(function (m) { return ' <button class="btn" type="button" data-act="same" data-name="' + esc(m.name) + '">Is this ' + esc(m.name) + '? Yes</button>'; }).join('') : '') +
    (t === 'discarded' ? '' : ' <input type="text" list="ppNames" maxlength="80" placeholder="' + (t === 'new' && g.maybe.length ? 'or someone else' : 'Who is this?') + '" aria-label="Name" value="' + esc(g.name) + '"> <button class="btn' + (t === 'new' && g.maybe.length ? ' quiet' : '') + '" type="button" data-act="name">' + (t === 'named' ? 'Rename' : 'Name') + '</button>') +
    (t === 'new' ? ' <button class="btn quiet" type="button" data-act="discard">Discard</button>' : ' <button class="btn quiet" type="button" data-act="forget">' + (t === 'named' ? 'Forget the name' : 'Bring back') + '</button>') +
    (t === 'named' && g.parts ? ' <button class="btn quiet" type="button" data-act="separate" title="The groups that were joined to this person are taken apart again, to name one by one">Separate the ' + g.parts + ' joined</button>' : '') +
    '</div></div>';
}
// The counts, wherever they come from (the list, an action's answer, the minute's look)
function ppCounts(c, mine) {
  // "Unnamed", not "To name" (0.18.19): most are passers-by, and a group with no name does nothing; it read as 6,000 things to do
  const tabs = { new: 'Unnamed ' + c.new.toLocaleString(), named: 'Named ' + c.named.toLocaleString(), discarded: 'Discarded ' + c.discarded.toLocaleString() };
  document.querySelectorAll('#ppTabs button').forEach(function (b) { b.classList.toggle('on', b.dataset.t === ppTab); b.textContent = tabs[b.dataset.t]; });
  $('nPeople').textContent = '';
  PP_FAR = c.of > 0 && c.files < c.of;           // still looking: the page asks for the counts by itself (below)
  PP_TOTAL = { new: c.new, named: c.named, discarded: c.discarded }[ppTab];
  $('ppStat').textContent = !c.looked ? 'The helper has not looked for faces yet. It does after describing, about once an hour, when nothing is being copied.'
    : (c.of ? 'Looked at ' + c.files.toLocaleString() + ' of ' + c.of.toLocaleString() + ' described files' + (PP_FAR ? ' so far' : '') + ' · ' : '') + c.found.toLocaleString() + ' faces found' +
      (c.kids ? ' · ' + c.kids.toLocaleString() + ' group' + (c.kids === 1 ? '' : 's') + ' left out: children' : '');
  // groups the helper found since this list was drawn: said, never drawn under someone at work
  if (mine) PP_NEW = c.new;
  const more = c.new - PP_NEW;
  $('ppNew').hidden = !(more > 0 && ppTab === 'new'); $('ppNew').textContent = more + ' new group' + (more === 1 ? '' : 's') + ' · show ' + (more === 1 ? 'it' : 'them');
}
function ppNames(names) { $('ppNames').innerHTML = names.map(function (x) { return '<option value="' + esc(x) + '">'; }).join(''); }
async function loadPeople(offset) {
  let d;
  try { d = await (await fetch('people.php?tab=' + ppTab + '&offset=' + offset)).json(); } catch (e) { $('ppStat').textContent = 'Could not read the people: ' + e.message; return; }
  if (d.error) { $('ppStat').textContent = d.error; return; }
  ppCounts(d.counts, true); ppNames(d.names);
  const have = {}; if (offset) document.querySelectorAll('#ppList .pp').forEach(function (c) { have[c.dataset.gid] = 1; });
  const html = d.groups.filter(function (g) { return !have[g.gid]; }).map(function (g) { return ppCard(g); }).join('');
  if (offset) $('ppList').insertAdjacentHTML('beforeend', html);
  else $('ppList').innerHTML = html || '<p class="note" style="margin:12px 0 0">' + ({ new: d.looked ? 'Nobody to name: no unnamed group is in more than one video.' : '', named: 'Nobody has a name yet.', discarded: 'Nothing discarded.' }[ppTab]) + '</p>';
  $('ppMore').hidden = offset + d.groups.length >= d.total;
}
// how many of the list's own cards are on the page (not the look-alikes an answer put under a card): where the next part starts
function ppShown() { return document.querySelectorAll('#ppList .pp:not(.also)').length; }
$('ppMore').onclick = function () { loadPeople(ppShown()); };
$('ppNew').onclick = function () { loadPeople(0); };
document.querySelectorAll('#ppTabs button').forEach(function (b) { b.onclick = function () { ppTab = b.dataset.t; $('ppSaid').textContent = ''; ppShut(); loadPeople(0); }; });
$('ppList').addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.matches('input')) { e.preventDefault(); e.target.closest('.pp').querySelector('[data-act="name"]').click(); } });
// One action. Its button says it is being done at once; then only its own card changes: it leaves, or is drawn
// again as the group now is. Not this person can be undone until the next action.
const PP_DOING = { name: 'Naming…', same: 'Joining…', discard: 'Discarding…', forget: 'Taking it back…', separate: 'Separating…' };
async function ppDo(ask, b, card) {
  const was = b ? b.textContent : '';
  if (card) card.querySelectorAll('button, input').forEach(function (x) { x.disabled = true; });
  if (b && PP_DOING[b.dataset.act || ask.action]) b.textContent = PP_DOING[b.dataset.act || ask.action];
  let r; try { r = await (await fetch('people.php', { method: 'POST', body: new URLSearchParams(ask) })).json(); } catch (err) { r = { error: err.message }; }
  if (r.error) {
    if (card) card.querySelectorAll('button, input').forEach(function (x) { x.disabled = false; });
    if (b) b.textContent = was;
    $('ppSaid').textContent = 'Not done: ' + r.error; return;
  }
  PP_UNDO = r.undo || null;
  $('ppSaid').innerHTML = esc(r.said) + (PP_UNDO ? ' <button class="btn quiet" type="button" id="ppUndo">Undo</button>' : '');
  if (PP_UNDO) $('ppUndo').onclick = function () { ppDo(PP_UNDO, this, null); };
  ppCounts(r.counts, true); ppNames(r.names);
  const g = r.group, fits = function (x) { return x && ppTabOf(x) === ppTab && (ppTab !== 'new' || (x.videos > 1 && !x.child)); };
  const next = card && card.nextElementSibling;
  // the look-alikes of the person just named, right under where the card was
  if (card && ppTab === 'new' && r.also) r.also.forEach(function (x) { if (!$('ppList').querySelector('.pp[data-gid="' + x.gid + '"]')) card.insertAdjacentHTML('afterend', ppCard(x, true)); });
  const own = g && $('ppList').querySelector('.pp[data-gid="' + g.gid + '"]');
  if (own && fits(g)) own.outerHTML = ppCard(g, own.classList.contains('also'));       // drawn again as it now is (renamed, a face out or back, separated)
  else if (own) own.remove();
  if (card && card.isConnected && !(own === card)) card.remove();                      // it left this list (named, joined, discarded, brought back)
  if (!own && fits(g) && !card) $('ppList').insertAdjacentHTML('afterbegin', ppCard(g));   // an undo brought it back
  const to = (card && card.isConnected ? card.nextElementSibling : null) || (card && card.nextElementSibling) || (next && next.isConnected ? next : null) || $('ppList').querySelector('.pp');
  const inp = ['name', 'same', 'discard'].indexOf(ask.action) >= 0 && to && to.querySelector('input');
  if (inp) inp.focus({ preventScroll: true });
  if (ppShown() < 12 && ppShown() < PP_TOTAL) loadPeople(ppShown() || 0);              // the list is kept full from further down
  else if (!$('ppList').querySelector('.pp')) loadPeople(0);
}
$('ppList').addEventListener('click', function (e) {
  const card = e.target.closest('.pp'); if (!card) return;
  const face = e.target.closest('.face'), b = e.target.closest('[data-act]');
  if (face) { ppBigOpen(face, card.dataset.gid); return; }
  if (!b || b.disabled) return;
  if (b.dataset.act === 'allfaces') { card.classList.add('all'); b.remove(); return; }
  if (b.dataset.act === 'open') { ppOpen(card.dataset.gid, 0); return; }
  const ask = { action: b.dataset.act, gid: card.dataset.gid };
  if (ask.action === 'same') { ask.action = 'name'; ask.name = b.dataset.name; ppDo(ask, b, card); return; }
  if (ask.action === 'name') { ask.name = card.querySelector('input').value.trim(); if (!ask.name) { $('ppSaid').textContent = 'Type a name first.'; card.querySelector('input').focus(); return; } }
  if (ask.action === 'separate' && !sure(b, 'The groups joined to this person are taken apart again and go back to To name. The name stays with the first group.', 'sep:' + ask.gid)) return;
  ppDo(ask, b, card);
});
$('ppClose').onclick = function () { $('ppDlg').close(); };
$('ppDlg').addEventListener('close', function () { $('ppBig').innerHTML = ''; });      // a playing video stops
$('ppNot').onclick = function () {
  $('ppDlg').close();
  if (PP_ONE) ppOneDo(PP_FACE, null, PP_FACE.el); else ppDo(PP_FACE, null, $('ppList').querySelector('.pp[data-gid="' + PP_FACE.gid + '"]'));
};
// ── A person's page (0.18.19) ────────────────────────────────────────────────
// Everything under one name on one page, by the group it came in with, so what is not them is taken out where it
// is seen: a whole group (Remove group), or one face (its ×). Under it, the groups that may be them too: Add.
// Before, the only way was the long list of unnamed groups, one "Is this …?" at a time.
let PP_ONE = null;
function ppShut() { PP_ONE = null; $('ppOne').hidden = true; $('ppOne').innerHTML = ''; $('ppList').hidden = false; }
function ppOneHead(g) {
  $('ppOneN').textContent = 'in ' + g.videos.toLocaleString() + ' file' + (g.videos === 1 ? '' : 's') + ' · ' + g.faces.toLocaleString() + ' face' + (g.faces === 1 ? '' : 's');
}
function ppSec(s, name) {
  return '<div class="pp sec" data-gid="' + s.gid + '"><div class="do"><span class="note">' +
      (s.first ? 'The group that was named' : s.auto ? 'Joined by Rushes, for its likeness' : 'Joined by hand') + ' · ' + s.faces.toLocaleString() + ' face' + (s.faces === 1 ? '' : 's') + ' in ' + s.videos.toLocaleString() + ' file' + (s.videos === 1 ? '' : 's') +
      (s.faces_shown.length < s.videos ? ' · the ' + s.faces_shown.length + ' clearest shown' : '') + '</span>' +
      (s.first ? '' : ' <button class="btn quiet" type="button" data-act="unjoin" title="This whole group is not ' + esc(name) + ': it goes back to the unnamed, and is not joined to them again">Remove group</button>') + '</div>' +
    '<div class="faces">' + s.faces_shown.map(function (f) { return '<span class="fw">' + ppFace(f) + '<button type="button" class="fx" data-act="notface" title="This face is not ' + esc(name) + '" aria-label="This face is not ' + esc(name) + '">×</button></span>'; }).join('') + '</div></div>';
}
async function ppOpen(gid, offset) {
  let d; try { d = await (await fetch('people.php?person=' + gid + '&offset=' + offset)).json(); } catch (e) { d = { error: e.message }; }
  if (d.error) { $('ppSaid').textContent = 'Could not open: ' + d.error; return; }
  const g = d.person, secs = d.sections.map(function (s) { return ppSec(s, g.name); }).join('');
  if (offset) { $('ppOneSecs').insertAdjacentHTML('beforeend', secs); }
  else {
    PP_ONE = { gid: g.gid, name: g.name };
    $('ppList').hidden = true; $('ppMore').hidden = true; $('ppOne').hidden = false;
    $('ppOne').innerHTML = '<div class="do" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:14px 0 4px"><button class="btn quiet" type="button" id="ppBack">‹ Named</button> <b style="font-size:16px">' + esc(g.name) + '</b> <span class="note" id="ppOneN"></span></div>' +
      '<p class="note" style="margin:0 0 6px">Take out what is not ' + esc(g.name) + ': a whole group with Remove group, one face with the × on it. Rushes learns from both.</p>' +
      '<div id="ppOneSecs">' + secs + '</div><button class="btn quiet" id="ppOneMore" type="button" style="margin-top:12px">Show more groups</button>' +
      (d.maybe.length ? '<h3>Maybe also ' + esc(g.name) + '</h3><p class="note" style="margin:4px 0 0">Alike, but not enough for Rushes to join by itself. Add the ones that are.</p>' +
        d.maybe.map(function (m) { return '<div class="pp small" data-gid="' + m.gid + '"><div class="faces">' + m.faces_shown.map(ppFace).join('') + '</div><div class="do"><button class="btn" type="button" data-act="add">Add</button> <span class="note">in ' + m.videos + ' file' + (m.videos === 1 ? '' : 's') + ' · ' + m.faces + ' face' + (m.faces === 1 ? '' : 's') + '</span></div></div>'; }).join('') : '');
    $('ppBack').onclick = function () { ppShut(); loadPeople(0); };
    $('ppOneMore').onclick = function () { ppOpen(PP_ONE.gid, $('ppOneSecs').children.length); };
    ppOneHead(g); window.scrollTo(0, 0);
  }
  $('ppOneMore').hidden = $('ppOneSecs').children.length >= d.total;
}
// One action on a person's page: its button is grey while it is done, then what it was on leaves the page
async function ppOneDo(ask, b, el) {
  if (b) { b.disabled = true; b.dataset.was = b.textContent; if (b.dataset.act !== 'notface') b.textContent = 'Doing…'; }
  let r; try { r = await (await fetch('people.php', { method: 'POST', body: new URLSearchParams(ask) })).json(); } catch (err) { r = { error: err.message }; }
  if (r.error) { if (b) { b.disabled = false; b.textContent = b.dataset.was; } $('ppSaid').textContent = 'Not done: ' + r.error; return; }
  const undo = r.undo || null, again = !el;                    // an undo has nothing to take off the page: the page is asked for again
  $('ppSaid').innerHTML = esc(ask.action === 'name' && el ? 'Added to ' + PP_ONE.name + '.' : r.said) + (undo ? ' <button class="btn quiet" type="button" id="ppUndo">Undo</button>' : '');
  if (undo) $('ppUndo').onclick = function () { this.disabled = true; ppOneDo(undo, null, null); };
  ppCounts(r.counts, true); ppNames(r.names);
  const g = r.person || r.group; if (g && PP_ONE && +g.gid === +PP_ONE.gid) ppOneHead(g);
  if (el) { const sec = el.closest('.pp.sec'); el.remove(); if (sec && !sec.querySelector('.face')) sec.remove(); }
  if (again && PP_ONE) ppOpen(PP_ONE.gid, 0);
}
$('ppOne').addEventListener('click', function (e) {
  const b = e.target.closest('[data-act]'), face = e.target.closest('.face'), row = e.target.closest('.pp');
  if (b && !b.disabled) {
    if (b.dataset.act === 'notface') { const d = b.parentNode.querySelector('.face').dataset; ppOneDo({ action: 'notthis', gid: PP_ONE.gid, fp: d.fp, shot: d.shot, x: d.x }, b, b.parentNode); }
    else if (b.dataset.act === 'unjoin') ppOneDo({ action: 'unjoin', gid: row.dataset.gid }, b, row);
    else if (b.dataset.act === 'add') ppOneDo({ action: 'name', gid: row.dataset.gid, name: PP_ONE.name }, b, row);
    return;
  }
  if (face && row) ppBigOpen(face, row.classList.contains('sec') ? PP_ONE.gid : row.dataset.gid, row.classList.contains('sec') ? face.parentNode : null);
});
// the whole still, the face marked, and the video it is from
function ppBigOpen(face, gid, el) {
    const d = face.dataset, name = d.path.split('/').pop();
    PP_FACE = { action: 'notthis', gid: gid, fp: d.fp, shot: d.shot, x: d.x };
    if (el) Object.defineProperty(PP_FACE, 'el', { value: el, enumerable: false });       // where it is on a person's page; not sent
    $('ppBig').innerHTML = '<img alt="" src="thumb.php?fp=' + d.fp + '&shot=' + d.shot + '"><i style="left:' + d.x * 100 + '%;top:' + d.y * 100 + '%;width:' + d.w * 100 + '%;height:' + d.h * 100 + '%"></i>';
    $('ppDlgName').textContent = name || 'A described video that is not in Search now';
    $('ppDlgDir').textContent = d.path.split('/').slice(-4, -1).join(' / ');
    $('ppPlay').hidden = $('ppFind').hidden = !d.path; $('ppNot').hidden = ppTab === 'discarded' || (PP_ONE && !el);
    $('ppFind').href = '/db/find.php?q=' + encodeURIComponent(name);
    $('ppPlay').onclick = function () { $('ppBig').innerHTML = '<video controls autoplay muted playsinline src="play.php?p=' + encodeURIComponent(d.path) + '#t=' + (+d.start) + '"></video>'; };
    $('ppDlg').showModal();
}
// While the helper is still looking, the counts are asked for every minute: what it found since is said
// ("12 new groups · show them"), and the list itself is left alone
setInterval(async function () {
  if (!PP_FAR || $('pane-people').hidden || document.hidden) return;
  try { const d = await (await fetch('people.php?count=1')).json(); if (d.counts) ppCounts(d.counts, false); } catch (e) {}
}, 60000);
loadPeople(0);                                  // the menu's count of groups waiting for a name

$('sideMore').onclick = function (e) { e.preventDefault(); show('activity'); };
// The password banner's button: Setup, at the form
if ($('pwGo')) $('pwGo').onclick = function () { location.href = '/setup.php#password'; };
// ── duplicates: Find, look, Remove, Recover ─────────────────────────────────
// One press finds them (which files are the same, then which copy stays: the runner's
// "find"). Rushes chooses the copy that stays and says why; "Keep this one" chooses
// another, in the plan itself. Remove puts the other copies in Recently Removed.
let dupKind = '', dupFolder = '', dupOffset = 0, dupData = null, dupList = null, dupWasRunning = false;
const rel = function (p, root) { return root && p.indexOf(root) === 0 ? p.slice(root.length) : p; };
const base = function (p) { return String(p || '').split('/').pop(); };
// Two copies' paths, with what they share dimmed and where they differ bright:
// "PSA Promo/AUDIO/MATERIAL/Footsteps.wav" beside "PSA Promo/AUDIO/Footsteps.wav" shows MATERIAL/
function diffPath(p, other) {
  let i = 0, j = 0;
  while (i < p.length && i < other.length && p[i] === other[i]) i++;
  while (j < p.length - i && j < other.length - i && p[p.length - 1 - j] === other[other.length - 1 - j]) j++;
  const mid = p.slice(i, p.length - j);
  return '<span class="same">' + esc(p.slice(0, i)) + '</span>' + (mid ? '<b>' + esc(mid) + '</b>' : '') + '<span class="same">' + esc(p.slice(p.length - j)) + '</span>';
}
async function job(action, extra) {
  const ask = Object.assign({ action: action }, extra || {});
  if ($('dupDrive').value && ['find', 'plan', 'apply', 'undo', 'empty'].includes(action) && !('drive' in ask)) ask.drive = $('dupDrive').value;
  const j = await (await fetch('../run.php', { method: 'POST', body: new URLSearchParams(ask) })).json();
  if (j.error) throw new Error(j.error);
  busy = action; jobsOn([lastRunning, busy].concat(lastQueued)); setTimeout(load, 1200);   // its buttons go grey at once (head.php)
  return j;
}
const DUPJOBS = ['find', 'scan', 'plan', 'apply', 'undo'];
const dupAsk = function (q) {
  return fetch('dupgroups.php?t=' + Date.now() + '&drive=' + encodeURIComponent($('dupDrive').value || '') + '&' + new URLSearchParams(q))
    .then(function (x) { return x.json(); });
};
async function loadDup() {
  let r;
  try { r = await dupAsk({ kind: 'folder', limit: 3 }); }      // the summary, and three examples of the safe kind
  catch (e) { $('dHead').textContent = 'Could not ask the archive'; return; }
  if (r.error) { $('dHead').textContent = r.error; return; }
  dupData = r;
  // the drives kept where they are: the archive or one of them, each with its own plan
  const sel = $('dupDrive'), was = sel.value;
  sel.hidden = !(r.drives || []).length;
  sel.innerHTML = '<option value="">The archive</option>' + (r.drives || []).map(function (d) {
    return '<option value="' + esc(d.source) + '"' + (d.connected ? '' : ' disabled') + '>' + esc(d.name) + (d.connected ? '' : ' (not plugged in)') + '</option>'; }).join('');
  sel.value = was;
  drawDup();
  if (dupList) loadList();
}
// The files of one kind (and one job), folded until asked for
async function loadList(more) {
  if (!more) dupOffset = 0;
  const r = await dupAsk({ kind: dupKind, folder: dupFolder, offset: dupOffset, limit: 40 });
  if (r.error) return;
  dupList = more && dupList ? Object.assign(r, { groups: dupList.groups.concat(r.groups) }) : r;
  drawList();
}
const KINDS = {
  folder: ['Extra copies in the same folder', 'The same file twice, side by side: a Finder copy ("IMG_3241 2.HEIC"), or a clip saved again under another name. Safe to remove.'],
  job:    ['Copies in other folders of the same job', 'A project may use one of them, so they are looked at job by job. Open a job to see which copy stays.'],
  across: ['The same file in different jobs', 'Left alone: each job\'s project may point at its own copy, and removing one would make its media go offline. Shown so you know the space is there.']
};
function drawDup() {
  const r = dupData; if (!r) return;
  const running = DUPJOBS.includes(lastRunning) || DUPJOBS.includes(busy);
  const t = r.total || { files: 0, bytes: 0, groups: 0 }, bx = r.boxes || {};
  const btn = function (id, label, go) { return '<button class="btn' + (go ? '' : ' quiet') + '" id="' + id + '" data-job="' + (id === 'dFind' ? 'find' : 'undo') + '" data-doing="' + (id === 'dFind' ? 'finding…' : 'recovering…') + '">' + label + '</button>'; };
  const copies = function (n) { return n.toLocaleString() + (n === 1 ? ' copy' : ' copies'); };
  let head, sub, btns = '';
  const left = (bx.across || {}).files || 0;
  if (running) {
    head = lastRunning === 'apply' ? 'Removing the copies…' : lastRunning === 'undo' ? 'Recovering the copies…' : 'Finding duplicates…';
    sub = (lastRunning === 'find' || lastRunning === 'scan') ? 'Files of the same size are read to see which are the same: the first time can take hours on a big archive, minutes after. Nothing moves. The column on the right shows how far.' : 'The column on the right shows how far.';
  } else if (!r.built) {
    head = 'Find files that are the same file'; sub = 'Same content, whatever the name. Rushes looks, shows what it found, and nothing moves until you press Remove.';
    btns = btn('dFind', 'Find duplicates', true);
  } else if (r.done) {
    head = copies(t.files) + (t.files === 1 ? ' is' : ' are') + ' in Recently Removed';
    sub = 'From the look on ' + r.built + '. Recover puts them back where they were; Delete All, below, gives the space back.';
    btns = btn('dRecover', 'Recover') + btn('dFind', 'Find again');
  } else if (!t.files) {
    head = 'No duplicates to remove ✓';
    sub = 'Looked on ' + r.built + '.' + (left ? ' ' + copies(left) + ' of files in different jobs are left alone, below.' : '');
    btns = btn('dFind', 'Find again');
  } else {
    head = '<span class="num">' + tb(t.bytes) + '</span> in ' + copies(t.files).replace(/^(\S+) /, '$1 extra ');
    sub = 'Found ' + r.built + '. Three kinds below, from the safest. Remove puts copies in Recently Removed: nothing is deleted.' +
          ' Files editing software rebuilds by itself, and the system\'s own hidden files, are not counted here: Cache looks after those.';
    btns = btn('dFind', 'Find again');
  }
  $('dHead').innerHTML = head; $('dSub').textContent = sub; $('dBtns').innerHTML = btns;
  if ($('dFind')) $('dFind').onclick = function () {
    if (!sure(this, 'Find duplicates: reads files of the same size to see which are the same. Moves nothing.', 'dup:find')) return;
    const b = this; b.disabled = true;
    job('find').then(function () { $('dSaid').textContent = '✓ Finding starts within a minute.'; dupWasRunning = true; })
      .catch(function (e) { b.disabled = false; $('dSaid').textContent = 'Did not happen: ' + e.message; });
  };
  if ($('dRecover')) $('dRecover').onclick = function () {
    if (!sure(this, 'Every duplicate copy in Recently Removed goes back where it was.', 'dup:recover')) return;
    const b = this; b.disabled = true;
    job('undo').then(function () { $('dSaid').textContent = '✓ They go back within a minute.'; dupWasRunning = true; })
      .catch(function (e) { b.disabled = false; $('dSaid').textContent = 'Did not happen: ' + e.message; });
  };
  // the three kinds: what, how much, and what to do
  const show = !running && r.built && !r.done;
  $('dBoxes').innerHTML = !show ? '' : ['folder', 'job', 'across'].filter(function (k) { return (bx[k] || {}).files; }).map(function (k) {
    const b = bx[k];
    let inner = '<p class="note">' + esc(KINDS[k][1]) + '</p>';
    if (k === 'folder') {
      inner += '<div class="ex">' + (r.groups || []).map(function (g) {
        return '<div>' + diffPath(rel(g.moves[0], r.root), rel(g.keep, r.root)) + ' <span class="same">beside</span> ' + esc(base(g.keep)) + '</div>'; }).join('') +
        (b.groups > 3 ? '<div class="same">and ' + (b.groups - 3).toLocaleString() + ' more</div>' : '') + '</div>' +
        '<div class="btns"><button class="btn" data-job="apply" data-doing="removing…" data-rm="folder" data-what="' + esc(copies(b.files)) + '">Remove ' + copies(b.files) + '</button>' +
        '<button class="btn quiet" data-show="folder">Show the files</button></div>';
    } else if (k === 'job') {
      inner += b.jobs.map(function (j) {
        return '<div class="row"><span class="nm">' + esc(j.name || '(the top)') + '<small>' + tb(j.bytes) + ' · ' + copies(j.files) + '</small></span>' +
          '<button class="btn quiet" data-show="job" data-f="' + esc(j.name) + '">Show</button>' +
          '<button class="btn quiet" data-job="apply" data-doing="removing…" data-rm="job" data-f="' + esc(j.name) + '" data-what="' + esc(copies(j.files) + ' in ' + (j.name || 'the top folder')) + '">Remove</button></div>';
      }).join('');
    } else {
      inner += '<div class="btns"><button class="btn quiet" data-show="across">Show the files</button></div>';
    }
    return '<div class="panel dbox"><header><b>' + esc(KINDS[k][0]) + '</b><span class="n">' + tb(b.bytes) + ' · ' + copies(b.files) +
      (k === 'across' ? ' · left alone' : '') + '</span></header><div class="in">' + inner + '</div></div>';
  }).join('');
  $('dBoxes').querySelectorAll('[data-show]').forEach(function (b) {
    b.onclick = function () { dupKind = b.dataset.show; dupFolder = b.dataset.f || ''; loadList().then(function () { $('dList').scrollIntoView({ block: 'start', behavior: 'smooth' }); }); };
  });
  $('dBoxes').querySelectorAll('[data-rm]').forEach(function (b) {
    b.onclick = async function () {
      if (!sure(b, b.dataset.what + ' go to Recently Removed, on the same drive. Nothing is deleted; Recover puts them back.', 'dup:rm:' + b.dataset.rm + ':' + (b.dataset.f || ''))) return;
      b.disabled = true;
      try {
        const x = await (await fetch('dupgroups.php', { method: 'POST', body: new URLSearchParams({ action: 'pick', kind: b.dataset.rm,
          folder: b.dataset.f || '', drive: $('dupDrive').value || '' }) })).json();
        if (x.error) throw new Error(x.error);
        await job('apply', { pick: '1' });
        $('dSaid').textContent = '✓ Removing ' + b.dataset.what + ' starts within a minute; Activity says when it is done.'; dupWasRunning = true;
      } catch (e) { b.disabled = false; $('dSaid').textContent = 'Did not happen: ' + e.message; }
    };
  });
  if (!show) { dupList = null; }
  if (!dupList || r.done) $('dList').hidden = true;
}
function drawList() {
  const r = dupList; if (!r) return;
  const gs = r.groups || [];
  $('dList').hidden = !gs.length;
  $('dListHead').textContent = KINDS[dupKind][0] + (dupFolder ? ' · ' + dupFolder : '') + ' · ' + r.shown.toLocaleString() + ' files';
  $('dGroups').innerHTML = gs.map(function (g) {
    const k = rel(g.keep, r.root);
    return '<div class="grp"><div class="grp-h"><b>' + esc(base(g.keep)) + '</b><span class="note">' + tb(g.size) + ' · ' +
      (g.moves.length + 1) + ' copies</span></div>' +
      '<div class="cp keep"><span class="tag">' + (g.kind === 'across' ? 'Stays' : 'Keeps') + '</span><span class="p">' + diffPath(k, rel(g.moves[0], r.root)) + '</span>' +
        '<span class="infotip" tabindex="0" data-tip="' + esc(g.why) + '">i</span></div>' +
      g.moves.map(function (m) {
        return '<div class="cp"><span class="tag go">' + (g.kind === 'across' ? 'Stays' : 'Goes') + '</span><span class="p">' + diffPath(rel(m, r.root), k) + '</span>' +
          (g.kind === 'across' ? '' : '<button class="lnk" data-keep="' + esc(g.keep) + '" data-pick="' + esc(m) + '">Keep this one</button>') + '</div>';
      }).join('') + '</div>';
  }).join('');
  $('dMoreBox').hidden = gs.length >= r.shown;
  $('dGroups').querySelectorAll('[data-pick]').forEach(function (b) {
    b.onclick = async function () {
      b.disabled = true; b.textContent = 'choosing…';
      try {
        const x = await (await fetch('dupgroups.php', { method: 'POST', body: new URLSearchParams({ action: 'keep', keep: b.dataset.keep,
          pick: b.dataset.pick, drive: $('dupDrive').value || '' }) })).json();
        if (x.error) throw new Error(x.error);
        $('dSaid').textContent = 'Keeps ' + base(b.dataset.pick) + ' there instead ✓ The other copies go when you press Remove.';
        loadDup();
      } catch (e) { b.disabled = false; b.textContent = 'Keep this one'; $('dSaid').textContent = 'Did not happen: ' + e.message; }
    };
  });
}
$('dMore').onclick = function () { dupOffset = (dupList && dupList.groups.length) || 0; loadList(true); };
$('dListClose').onclick = function (e) { e.preventDefault(); dupList = null; $('dList').hidden = true; };
$('dupDrive').onchange = function () { dupList = null; loadDup(); loadRemoved(); };

// ── Recently Removed: on each drive, how much and since when; Delete All ─────
// Nothing in it is deleted by itself. A week is suggested; Delete All is always there,
// with the question saying when the week is not over yet.
let rrSaid = '';                      // what the last Delete All did, said in the box it was pressed in
async function loadRemoved() {
  let r;
  try { r = await (await fetch('removed.php?t=' + Date.now())).json(); } catch (e) { return; }
  if (r.error) return;
  const said = rrSaid ? '<div class="note" style="padding:10px 14px;border-bottom:1px solid var(--line)"><span class="ok">✓</span> ' + esc(rrSaid) + '</div>' : '';
  const rrHtml = function (places) { return '<div class="panel rr"><header><b>Recently Removed</b>' +
    '<span class="infotip" tabindex="0" data-tip="What Remove took out of the way, on the same drive, in a folder called _Recently Removed. Nothing in it is deleted until you press Delete All. Rushes suggests keeping it ' + r.wait_days + ' days, in case something was needed.">i</span></header>' +
    said + places.map(function (p) {
      const days = p.at ? Math.floor((Date.now() / 1000 - p.at) / 86400) : 0;
      const left = Math.max(0, r.wait_days - days);
      const when = !p.files ? 'Empty' : (p.at ? 'removed ' + (days < 1 ? 'today' : days === 1 ? 'yesterday' : days + ' days ago') : '') +
        (p.ready ? ' · ready to delete' : ' · suggested to keep ' + left + ' more ' + (left === 1 ? 'day' : 'days'));
      return '<div class="row"><span class="nm">' + esc(p.name) + '<small>' + (p.files ? tb(p.bytes) + ' · ' + p.files.toLocaleString() + ' files · ' : '') + esc(when) + '</small></span>' +
        (p.files && r.mac ? '<button class="btn quiet" data-job="empty" data-doing="deleting…" data-empty="' + esc(p.drive) + '" data-ready="' + (p.ready ? 1 : 0) + '" data-left="' + left + '" data-name="' + esc(p.name) +
          '" data-size="' + esc(tb(p.bytes)) + '">Delete All</button>' : '') + '</div>';
    }).join('') + '</div>'; };
  const html = rrHtml(r.places);
  ['rrDup', 'rrCache'].forEach(function (id) { $(id).innerHTML = html; });
  // a drive's page: its own Recently Removed only (the archive's is the one with drive '')
  const mine = drv && r.places.filter(function (p) { return p.drive === (drv.kind === 'archive' ? '' : drv.source); });
  const mineNow = (mine || []).filter(function (p) { return p.files || rrSaid; });      // nothing in it: not shown (0.18.14)
  $('rrDrive').innerHTML = mineNow.length ? '<div style="margin-top:12px">' + rrHtml(mineNow) + '</div>' : '';
  // and on a drive's Copy page, under Copied: where what was taken off the drive waits, and Delete All frees the room (0.18.13)
  const bd = !$('brIn').hidden && brDrv();
  const here = bd && bd.source ? r.places.filter(function (p) { return p.drive === bd.source && (p.files || rrSaid); }) : [];
  $('rrBring').innerHTML = here.length ? '<div style="margin-top:14px">' + rrHtml(here) + '</div>' : '';
  document.querySelectorAll('[data-empty]').forEach(function (b) {
    b.onclick = async function () {
      if (!(await window.askFirst({ title: 'Delete everything in Recently Removed on ' + b.dataset.name + '?',
        body: b.dataset.size + ', for good: it frees the room and cannot be recovered. They do not go to the Mac\'s Trash.' +
          (b.dataset.ready === '1' ? '' : ' Rushes suggests waiting ' + b.dataset.left + ' more ' + (b.dataset.left === '1' ? 'day' : 'days') + '.'),
        go: 'Delete ' + b.dataset.size }))) return;
      b.disabled = true; rrSaid = '';
      job('empty', { drive: b.dataset.empty }).catch(function (e) { b.disabled = false; oops(e.message); });
    };
  });
}

// ── asking for work ────────────────────────────────────────────────────────
const ASK = {
  scan:     <?= on_mac() ? json_encode('Read the files that have the same size as another, every byte, to find the ones that are the same (on this Mac). Hours for a big archive the first time, minutes after: what was read is remembered. Pausing copying stops it, and it carries on next time. Moves nothing.')
                 : json_encode('Read every file in the archive to find the ones that are the same (Czkawka, in its container). Hours for a big archive; other jobs wait meanwhile. Moves nothing.') ?>,
  plan:     'Look through the archive for files that are the same file. Moves nothing.',
  apply:    'Every extra copy goes to Recently Removed. Nothing is deleted; Recover puts them back.',
  undo:     'Recover: every duplicate copy in Recently Removed goes back where it was.',
  'organize-undo':  'Put back the files the old date-based layout moved.',
  import:   'Rebuild search from the file list. Seconds to minutes.',
  'gpu-test': 'Measure what the video chip can do: test encodes and one real clip, a few minutes. Writes a report; makes no video files. Downloads a public ffmpeg container image.',
  'proxy-plan':  'Count the videos that have no preview yet, and how much there is to read. Makes nothing.',
  'proxy-build': 'Make the missing previews, in the background, by Rushes. It takes hours to days; stopping and starting again loses nothing.',
  'proxy-stop':  'Stop making previews. The one being made is thrown away; everything finished is kept.',
  manifest: 'Write down every file and its size, then rebuild search. A few minutes.',
  verify:   'Check every file in Recently Removed still has a twin in the archive. Moves nothing.',
  df:       'Measure free space.'
};

async function act(name, btn) {
  if (name === 'import') {
    // Same rebuild the scheduled runner does, from the file list in the web
    // folder; the old search keeps working until the new one is complete.
    // Say how it went, on the button itself. It may take minutes: waited for.
    if (!sure(btn, ASK.import, 'act:import')) return;
    const was = btn.textContent; btn.disabled = true; btn.textContent = 'Rebuilding search…';
    try {
      const r = await (await fetch('import.php?part=web&force=1', { method: 'POST', signal: AbortSignal.timeout(900000) })).json();
      btn.textContent = r.state === 'retrying' ? 'Kept the old search — ' + (r.error || 'try again')
                      : r.state === 'updating' ? 'Already rebuilding — give it a minute' : 'Search is up to date ✓';
    } catch (e) { btn.textContent = 'Could not reach the archive'; }
    setTimeout(function () { btn.textContent = was; btn.disabled = false; load(); }, 3000);
    return;
  }
  if (name === 'cachejunk') { route('#cache'); return; }
  if (name === 'scripts') {
    btn.disabled = true; btn.textContent = 'Starting…';
    try {
      const r = await (await fetch('helper.php', { method: 'POST', body: new URLSearchParams({ action: 'scripts' }) })).json();
      btn.textContent = r.error ? 'Did not happen: ' + r.error : 'Queued ✓ installed within a minute';
    } catch (e) { btn.textContent = 'Could not reach the archive'; }
    setTimeout(load, 3000); return;
  }
  if (name.charAt(0) === '#'){ show(name.slice(1)); return; }      // a card's button that opens a section
  if (name === 'proxy-stop' && !(await window.askFirst({ title: 'Stop making previews?', body: 'The one being made is thrown away; everything finished is kept.', go: 'Stop previews' }))) return;
  const was = btn.textContent;
  btn.disabled = true; btn.textContent = 'starting…';
  try {
    const ask = { action: name };
    if (['plan', 'apply', 'undo', 'verify'].includes(name) && $('dupDrive').value) ask.drive = $('dupDrive').value;
    const j = await (await fetch('../run.php', { method: 'POST',
      body: new URLSearchParams(ask) })).json();
    if (j.error) { oops(j.error); btn.disabled = false; btn.textContent = was; return; }
    busy = name;
  } catch (e) {
    oops('could not reach the archive: ' + e.message);
    btn.disabled = false; btn.textContent = was;
  }
  setTimeout(load, 1200);
}

// ── cache: Remove and Recover, as for duplicates ─────────────────────────────
async function loadCache() {
  try {
    const d = await (await fetch('junk.php?json=1&t=' + Date.now())).json();
    const n = d.total.files, b = d.total.bytes;        // each file once, even when two groups name it
    $('cHead').innerHTML = n ? '<span class="num">' + tb(b) + '</span> of cache, in ' + n.toLocaleString() + (n === 1 ? ' file' : ' files') : 'No cache to remove ✓';
    $('cRows').innerHTML = d.sweep.map(function (x) {
      return '<div class="row' + (x.files ? '' : ' dim') + '"><span class="nm">' + esc(x.label) + '</span>' +
        '<span class="n">' + x.files.toLocaleString() + '</span><span class="sz">' + tb(x.bytes) + '</span></div>';
    }).join('');
    $('cKeep').innerHTML = d.keep.map(function (x) {
      return '<div class="row"><span class="nm">' + esc(x.label) +
        (x.why ? '<small>' + esc(x.why) + '</small>' : '') + '</span>' +
        '<span class="n">' + x.files.toLocaleString() + '</span><span class="sz">' + tb(x.bytes) + '</span></div>';
    }).join('');
    $('cKeepN').textContent = '(' + d.keep.length + ' kinds, ' + d.keep.reduce(function (a, x) { return a + x.files; }, 0).toLocaleString() + ' files)';
    $('cEx').textContent = d.examples.join('\n') || 'Nothing to move.';
    cacheN = n; cacheBtns(null);
  } catch (e) {
    $('cRows').innerHTML = '<div class="empty">Could not count the cache: ' + esc(e.message) + '</div>';
  }
}
// Remove and Recover cannot be pressed while either runs or waits its turn: the button says how far it is (0.18.1:
// Remove was clickable again 4 seconds after a press, and nothing on the page said the job was running).
let cacheN = 0, cacheAsked = '', cacheLast = null;
const CACHEJOBS = ['cacheclean', 'cache-undo'];
function cacheBtns(d) {
  if (d) cacheLast = d; else d = cacheLast || {};
  const run = CACHEJOBS.includes(d.running) ? d.running : '', wait = (d.queued || []).find(function (x) { return CACHEJOBS.includes(x); }) || '';
  if (run || wait) cacheAsked = '';                                   // the runner has it: the page follows the runner from here
  const on = run || wait || cacheAsked, p = d.progress || {};
  const far = d.rereading ? 'reading the archive again…' : p.total ? (p.done || 0).toLocaleString() + ' of ' + p.total.toLocaleString() : 'starting…';
  const words = function (job, idle, doing) { return on !== job ? idle : run === job ? doing + ' · ' + far : 'starts within a minute…'; };
  $('cMove').textContent = words('cacheclean', 'Remove', 'Removing'); $('cBack').textContent = words('cache-undo', 'Recover', 'Recovering');
  $('cMove').disabled = !!on || !cacheN; $('cBack').disabled = !!on;
}
// a cache job that has just ended: what it did, in the runner's own words (Activity's line), and where the files are
function cacheDone(d) {
  const e = (d.recent || []).find(function (x) { return /^(Removed|Recovered|Nothing removed)/.test(x.text || ''); });
  $('cSaid').textContent = e ? e.text + (/^Removed [1-9]/.test(e.text) ? '. They are in Recently Removed, just below: Delete All frees the space.' : '') : '';
}
// Remove: work out which files are cache now, then move them, into Recently Removed
$('cMove').onclick = async function () {
  const btn = this;
  if (!sure(btn, 'They go to Recently Removed, on the same drive: nothing is deleted, and Recover puts them back. ' +
      'Editing software makes them again from the originals when it needs them.', 'cache-out')) return;
  btn.disabled = true; btn.textContent = 'listing them…'; $('cBack').disabled = true;
  try {
    const r = await fetch('junk.php?write=1&t=' + Date.now()), t = await r.text();
    // the list is made, or nothing is asked for: a job with no list moves nothing
    if (!r.ok || !/wrote [\d,]+ paths/.test(t)) throw new Error(r.status === 403 ? 'sign in to Manage again' : 'the list of cache files could not be made (' + (t.trim().split('\n').pop() || r.status) + ')');
    await job('cacheclean');
    cacheAsked = 'cacheclean'; setTimeout(function () { if (cacheAsked) { cacheAsked = ''; cacheBtns(null); } }, 120000);
    $('cSaid').textContent = '✓ Removing starts within a minute. The button shows how far it is.';
  } catch (e) { $('cSaid').textContent = 'Did not happen: ' + e.message; }
  cacheBtns(null);
};
// Recover: every cache file in Recently Removed goes back where it was
$('cBack').onclick = async function () {
  const b = this;
  if (!sure(b, 'Every cache file in Recently Removed goes back where it was.', 'cache-back')) return;
  b.disabled = true; b.textContent = 'starting…'; $('cMove').disabled = true;
  try {
    await job('cache-undo');
    cacheAsked = 'cache-undo'; setTimeout(function () { if (cacheAsked) { cacheAsked = ''; cacheBtns(null); } }, 120000);
    $('cSaid').textContent = '✓ They go back within a minute. The button shows how far it is.';
  } catch (e) { $('cSaid').textContent = 'Did not happen: ' + e.message; }
  cacheBtns(null);
};

function oops(msg) {
  $('err').hidden = false;
  $('err').innerHTML = '<div class="txt">' + esc(msg) + '</div>';
}

// ── the transfer ───────────────────────────────────────────────────────────
// One box for the transfer: where it stands, what the helper is doing for it
// this second, and the helper's own row. The live box on top is only for work
// that is not part of the transfer — a card at Ingest, a tidy-up.

// The live status, when it is work on this transfer's folders; otherwise null.
function liveFor(j, c) {
  if (!j || j.phase === 'done' || !c || !j.source || !c.source) return null;
  if (!['copying', 'looking', 'tracing'].includes(c.phase)) return null;
  const h = helperNow(c), a = j.source, b = c.source;
  return h && h.busy && (a === b || a.startsWith(b + '/') || b.startsWith(a + '/')) ? h : null;
}
function clock(t) { return t ? new Date(t*1000).toLocaleTimeString([], {hour: 'numeric', minute: '2-digit'}) : ''; }

function drawTransfer(j, c, paused) {
  latestTransfer = j;
  const el = $('transferSummary'), hc = $('hctl');
  el.hidden = !j || !['overview', 'transfers'].includes(pane);
  if (!j) { el.before(hc); return; }                 // no transfer: the helper row stands on its own
  const labels = {queued:'Waiting for the helper', checking:'Checking selected files', copying:'Transferring',
    done:'Transfer complete', interrupted:'Transfer interrupted', blocked:'Waiting for the source drive', stopped:'Waiting for space',
    paused:'Transfer paused'};
  const pct = j.pct === null ? 'Preparing…' : j.pct + '%';
  let title = labels[j.phase] || 'Transfer';
  let say = j.phase === 'paused'
    ? 'Paused from Manage. Press Resume below and it carries on from where it stopped.'
    : j.phase === 'interrupted'
    ? 'Progress is saved. Check that the source and archive are connected and the helper is running. It will retry automatically.'
    : j.phase === 'blocked' ? 'Reconnect the source drive. The helper will continue automatically.'
    : j.phase === 'stopped' ? 'Make room on the archive. The helper will check again automatically.'
    : j.phase === 'queued' ? 'Your selection is saved. Start the helper to begin or continue.'
    : j.phase === 'done' ? 'All selected files are accounted for. Any pending search updates will catch up automatically.'
    : 'New files become searchable as the transfer progresses.';
  // The last report can be older than what the helper is doing now. The live
  // status wins; a real stop before it is told as history, with its time.
  const live = liveFor(j, c);
  if (live) {
    title = c.phase === 'tracing' ? 'Transfer getting ready' : c.phase === 'looking' ? 'Transfer checking a folder' : 'Transferring';
    say = c.phase === 'tracing'
      ? 'Before copying the rest, the helper matches footage copied earlier to its originals, so nothing is copied twice. ' +
        'It only reads. Copying carries on by itself when it is done.'
      : 'New files become searchable as the transfer progresses.';
    if (j.reported === 'interrupted' && j.updated) say = 'It stopped at ' + clock(j.updated) + ' and is back at it. ' + say;
    if (paused) {
      title = 'Transfer pausing';
      say = 'Paused from Manage. The step running now stops at its next safe point' +
        (c.phase === 'tracing' ? ' (it only reads, so nothing is half-done)' : ' — between files, never in the middle of one') +
        ', and nothing new starts until Resume.';
    }
  }
  hc.remove();                                        // kept across the redraw, put back at the bottom
  el.innerHTML = '<div class="job-top"><div><h2>' + esc(title) + '</h2>' +
    '<p class="note">Selected transfer · ' + j.folders + ' folders</p></div>' +
    '<strong class="job-percent">' + pct + (j.pct === null ? '' : ' <small>complete</small>') + '</strong></div>' +
    '<progress max="100"' + (j.pct === null ? '' : ' value="' + j.pct + '"') + ' aria-label="Overall transfer completion"></progress>' +
    '<p>' + tb(j.done_bytes) + ' of ' + tb(j.total_bytes) + ' accounted for · ' +
    tb(Math.max(0,j.total_bytes-j.done_bytes)) + ' remaining' + (j.estimated ? ' (estimated)' : '') + '</p>' +
    '<p class="note">' + tb(j.copied_bytes) + ' copied · ' + tb(j.already_bytes) + ' already present · ' +
    j.folders_done + ' of ' + j.folders + ' folders finished</p>' +
    (j.source ? '<p class="note">Current folder: ' + esc(j.source.split('/').pop()) + '</p>' : '') +
    (live ? '<div class="now">' + nowHTML(live, c) + '</div>' : '') +
    '<p>' + esc(say) + '</p>' +
    (j.updated && !live ? '<p class="note">Last report: ' + esc(new Date(j.updated*1000).toLocaleString()) + '</p>' : '');
  el.appendChild(hc);
}

let lastLanded = [];
function drawMove(d) {
  const landed = d.landed || [];
  lastLanded = landed;
  $('nTransfers').textContent = secs.length ? secs.length : '';

  const s = JSON.stringify([secs, landed]);
  if (s === sig) return;                 // no redraw, so your ticks survive
  sig = s;

  const picked = cpFromName();
  $('from').textContent = (d.route && d.route.from) || picked || 'the source';
  $('to').textContent   = (d.route && d.route.to)   || 'the archive';

  $('todo').innerHTML = secs.length ? secs.map(function (x) {
    return '<div class="row pick' + (ticked.has(x.path) ? ' on' : '') +
      '" data-p="' + esc(x.path) + '">' +
      '<span class="tick">✓</span>' +
      '<span class="nm">' + esc(x.name) + '<small>' + esc(x.where) + '</small></span>' +
      (x.state === 'splitting' ? '<span class="pill wait">splitting…</span>'
        : x.state === 'queued' ? '<span class="pill">queued</span>' : '') +
      (x.bytes >= BIG && x.state !== 'splitting'
        ? '<button class="ghost" data-s="' + esc(x.path) + '">split</button>' : '') +
      '<span class="n">' + x.files.toLocaleString() + '</span>' +
      '<span class="sz">' + tb(x.bytes) + '</span></div>';
  }).join('') : '<div class="empty">' + (picked ? (cpLooking === picked ? 'Looking inside ' + picked + '… (about a minute)' : 'Press Continue, above, to see its folders.') : 'Nothing left to copy.') + '</div>';

  $('landed').innerHTML = landed.length ? landed.map(function (x) {
    return '<div class="row"><span class="nm">' + esc(x.name) + '</span>' +
      '<span class="n">' + x.files.toLocaleString() + '</span>' +
      '<span class="sz">' + tb(x.bytes) + '</span>' +
      '<span class="when">' + esc(String(x.when).slice(5, 16)) + '</span></div>';
  }).join('') : '<div class="empty">Nothing has landed yet.</div>';

  $('leftSum').textContent  = secs.length
    ? secs.length + ' folders · ' + tb(secs.reduce(function (n, x) { return n + x.bytes; }, 0)) : '';
  $('rightSum').textContent = landed.length
    ? landed.length + ' folders · ' + tb(landed.reduce(function (n, x) { return n + x.bytes; }, 0)) : '';

  $('todo').querySelectorAll('.row').forEach(function (r) {
    r.onclick = function (e) {
      if (e.target.dataset.s) return;
      const p = r.dataset.p;
      ticked.has(p) ? ticked.delete(p) : ticked.add(p);
      r.classList.toggle('on');
      count();
    };
  });
  $('todo').querySelectorAll('[data-s]').forEach(function (b) {
    b.onclick = async function (e) {
      e.stopPropagation();
      if (!sure(b, 'Break it into its subfolders, to do in pieces. Measuring takes a few minutes; nothing is copied.',
                'split:' + b.dataset.s)) return;
      ticked.delete(b.dataset.s);      // a tick on a folder being split means nothing
      b.textContent = 'splitting…';
      await sendQueue([...ticked], b.dataset.s, b, 'split');
    };
  });
  count();
}

function count() {
  const b   = secs.filter(function (x) { return ticked.has(x.path); })
                  .reduce(function (n, x) { return n + x.bytes; }, 0);
  const off = secs.filter(function (x) { return x.state === 'queued' && !ticked.has(x.path); }).length;
  $('goCopy').disabled = !ticked.size && !off;
  $('goCopy').textContent = ticked.size ? 'Copy ' + ticked.size + (ticked.size === 1 ? ' folder' : ' folders') + ' · ' + tb(b)
                          : (off ? 'Clear the list' : 'Copy');
  // the space it needs, against the archive's free space: said before, not found out part-way
  const free = (window.lastState && lastState.disk && lastState.disk.free) || (cpData && cpData.archive_free);   // state's: right on big network volumes too
  $('selnote').innerHTML = !ticked.size ? 'Tick the folders to copy.'
    : free && b > free ? '<span class="bad">' + tb(b) + ' ticked, and ' + esc(cpData ? cpData.archive_name : 'the archive') + ' has ' + tb(free) + ' free: it would stop part-way.</span> ' +
      'What the archive already has is not copied again, so it may need less.'
    : 'What the archive already has is skipped.' + (free && cpData ? ' ' + esc(cpData.archive_name) + ' has ' + tb(free) + ' free.' : '');
}

$('allTodo').onclick = function () {
  secs.forEach(function (x) { ticked.add(x.path); });
  sig = ''; load();
};

$('goCopy').onclick = async function () {
  const paths   = [...ticked];
  const dropped = secs.filter(function (x) { return x.state === 'queued' && !ticked.has(x.path); }).length;
  if (!paths.length && !dropped) return;
  if (!sure($('goCopy'), paths.length + ' folder(s), one after another, in this order; anything already in the archive is skipped.' +
      (dropped ? ' ' + dropped + ' that were queued are unticked, so they come off the list (anything already copied stays).' : ''),
      'handover')) return;
  await sendQueue(paths, '', $('goCopy'), 'Copy');
};

// What is ticked IS the want: press Copy and the list becomes exactly that,
// which is what makes taking something off the list possible at all.
async function sendQueue(paths, list, btn, was) {
  btn.disabled = true; btn.textContent = 'sending…';
  const body = new URLSearchParams();
  paths.forEach(function (p) { body.append('copy[]', p); });
  if (list) body.append('list', list);
  try {
    const j = await (await fetch('/queue.php', { method: 'POST', body })).json();
    if (j.error) { oops(j.error); btn.textContent = was; btn.disabled = false; return; }
    btn.textContent = 'sent ✓';
  } catch (e) {
    oops('could not reach the archive: ' + e.message);
    btn.textContent = was; btn.disabled = false; return;
  }
  sig = '';
  setTimeout(function () { btn.textContent = was; btn.disabled = false; load(); }, 1400);
}

// ── Copying: From → To (db/backup.php) ─────────────────────────────────────
// A source into the archive (the folders below, ticked and copied once), or the archive onto
// another drive: the backup, once or every night. Chosen here, never typed: the drives are the
// ones the helper reports.
let cpData = null, cpAt = 0, cpWas = { from: null, to: null }, cpLooking = '', cpOptsFor = '';
const ARCH = '@archive';
// ── Bring in: a drive's folders into the archive (db/tidy.php ?bring=) ───────────────────────────────────────
// One page (0.18.25; three boxes before): From, any drive Rushes sees; then one level of that drive as the catalogue
// has it, a row a folder: a tick, its name and size, and where it will go (the department and the year Rushes
// proposes, both changeable). Amber only where a ticked row still needs something. What was asked for before is
// folded into one line. Ticks are kept while folders are opened, so several levels can go in one Copy.
let brDir = '', brData = null, brFromSel = null, brFromSig = ''; const brPut = new Map();   // src -> { src, name, year, b, dept }
const brNum = function (x) { return (+x || 0).toLocaleString(); };
const brYear = function (y) { return /^(199\d|20[0-3]\d)$/.test(y); };
const brSeen = {};                                    // a folder opened before is shown at once (0.18.8), then read again behind
let brWant = '';
// the drive chosen under From: one Rushes lists (drives_in), or one it only sees (drives_other)
function brDrv() {
  const s = window.lastState || {};
  return (s.drives_in || []).concat(s.drives_other || []).find(function (x) { return x.path === brFromSel && x.kind !== 'archive'; }) || null;
}
// From: every drive, whatever Setup says of it. One in Search shows its folders; one Rushes only sees is added
// first (kept where it is), because the folders shown here are read from Search, not from the drive.
function brFromDraw() {
  const s = window.lastState; if (!s || $('brIn').hidden) return;
  const ins = (s.drives_in || []).filter(function (x) { return x.kind !== 'archive'; }), other = s.drives_other || [];
  const ready = function (x) { return !!(x.root && x.source); };
  if (brFromSel === null) { try { brFromSel = localStorage.getItem('rushes-bring-from'); } catch (e) {} }
  const all = ins.concat(other.filter(function (x) { return x.kind !== 'card'; }));
  if (!all.some(function (x) { return x.path === brFromSel; })) brFromSel = (all.find(ready) || all[0] || {}).path || '';
  const sig = JSON.stringify([brFromSel, all.map(function (x) { return [x.path, ready(x)]; }), other.length]);
  if (sig !== brFromSig && document.activeElement !== $('brFrom')) {
    brFromSig = sig;
    $('brFrom').innerHTML = all.map(function (x) {
      return '<option value="' + esc(x.path) + '"' + (x.path === brFromSel ? ' selected' : '') + '>' + esc(x.name + ' · ' + (DRV_KIND[x.kind] || 'drive') + (ready(x) ? '' : ' · not in Search yet')) + '</option>'; }).join('') +
      other.filter(function (x) { return x.kind === 'card'; }).map(function (x) { return '<option disabled>' + esc(x.name) + ' · a card: use Ingest</option>'; }).join('') ||
      '<option value="">No other drive is connected</option>';
  }
  $('brTo').textContent = (s.archive_name || 'The archive') + ' · the archive';
  const x = brDrv(), ok = x && ready(x);
  $('brMain').hidden = !ok; $('brAdd').hidden = !!ok;
  if (!ok) {
    $('brAdd').querySelector('.txt').innerHTML = !x ? '<b>No other drive is connected.</b> Connect a drive or a server and it appears under From within a minute.'
      : x.roles && x.roles.indexOf('In Search') >= 0 ? '<b>' + esc(x.name) + ' is being listed.</b> ' + (x.now ? esc(x.now) + '. ' : '') + 'Its folders appear here as soon as Rushes has read them.'
      : '<b>' + esc(x.name) + ' is not in Search yet.</b> The folders shown here are read from Search, so the drive is added first: it stays where it is, and nothing on it is copied, moved or changed. ' +
        '<span class="btns" style="display:inline-flex;margin-left:8px"><button class="btn" type="button" id="brAddGo">Add to Search</button></span> <span id="brAddSaid"></span>';
    if ($('brAddGo')) $('brAddGo').onclick = async function () {
      const b = this; b.disabled = true; b.textContent = 'adding…';
      try {
        const r = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'source', drive: x.path, how: 'in_place' }) })).json();
        if (r.error) throw new Error(r.error);
        b.textContent = '✓ Added'; $('brAddSaid').textContent = 'Rushes reads it within a minute; its folders then appear here.';
      } catch (e) { b.disabled = false; b.textContent = 'Add to Search'; $('brAddSaid').textContent = 'Did not happen: ' + e.message; }
    };
    return;
  }
  const root = x.root.replace(/\/$/, '');
  if (!brData || brData.root !== root) {                       // another drive: its own ticks, its own folders
    if (brData) brPut.clear();
    loadBring(brDir && brDir.indexOf(root + '/') === 0 ? brDir : root);
  }
}
$('brFrom').onchange = function () {
  brFromSel = this.value; brFromSig = ''; try { localStorage.setItem('rushes-bring-from', brFromSel); } catch (e) {}
  brPut.clear(); brData = null; brDir = ''; $('brSaid').textContent = ''; brFromDraw();
};
async function loadBring(dir, quiet) {
  let d; const had = !quiet && brSeen[dir];
  if (!quiet) brWant = dir;
  if (had) { brDir = dir; brData = had; drawBring(); }
  else if (!quiet) { $('brCrumb').textContent = 'Opening ' + dir.slice(dir.lastIndexOf('/') + 1) + '…'; }
  try { d = await (await fetch('tidy.php?bring=' + encodeURIComponent(dir) + '&t=' + Date.now())).json(); } catch (e) { return; }
  if (d.error) { $('brSaid').textContent = d.error; return; }
  if (quiet && brData && d.dir === brData.dir) { brData.was = d.was; brData.free = d.free; brFoot(); drawBringWas(); return; }   // only what changes by itself: a choice being made is not interrupted
  brSeen[d.dir] = d;
  if (!quiet && brWant !== dir) return;                // another folder was opened meanwhile: kept for later, not shown
  const same = had && JSON.stringify(had.folders) === JSON.stringify(d.folders);
  brDir = d.dir; brData = d;
  if (same) drawBringWas(); else drawBring();          // shown already and nothing changed: not drawn twice
}
function brYears(sel) {
  let o = '<option value="">year?</option>';
  for (let y = new Date().getFullYear() + 1; y >= 1995; y--) o += '<option' + (String(y) === sel ? ' selected' : '') + '>' + y + '</option>';
  return o;
}
function drawBring() {
  const d = brData, top = d.dir === d.root;
  $('brCrumb').innerHTML = (top ? '' : '<button class="btn quiet" type="button" id="brUp" title="Up one folder" style="padding:2px 8px;margin-right:6px">&larr;</button>') +
    esc(d.drive + (top ? '' : d.dir.slice(d.root.length).split('/').join(' › '))) + ' · ' + d.folders.length + ' folder' + (d.folders.length === 1 ? '' : 's') +
    (d.loose ? ' · ' + brNum(d.loose) + ' loose file' + (d.loose === 1 ? '' : 's') + (top ? '' : ' (go back and tick this folder itself to bring them)') : '');
  if (!top) $('brUp').onclick = function () { loadBring(d.up); };
  const fresh = d.folders.filter(function (f) { return !f.asked; }), had = d.folders.filter(function (f) { return f.asked; });
  $('brList').innerHTML = !d.shelf ? '<div class="br-hint">Choose where departments live first: Manage → Setup → Archive structure.</div>'
    : fresh.map(function (f) {
      const x = brPut.get(f.path), dept = x ? x.dept : (f.dept || ''), year = x ? x.year : (f.year || '');
      return '<div class="br-row" data-src="' + esc(f.path) + '"><input type="checkbox" data-tick aria-label="Copy ' + esc(f.name) + '"' + (x ? ' checked' : '') + '>' +
        '<span class="nm" title="' + esc(f.path) + '"><b>' + esc(f.name) + '</b>' +
          (x && !dept ? ' <span style="color:var(--warn)">· department?</span>' : '') + (x && !brYear(year) ? ' <span style="color:var(--warn)">· year?</span>' : '') +
          '<small>' + brNum(f.n) + ' file' + (f.n === 1 ? '' : 's') + ' · ' + tb(f.b) + '</small></span>' +
        '<button type="button" class="lnk" data-open title="Look inside, to bring only some of its folders">Open</button>' +
        '<select data-dept aria-label="Department for ' + esc(f.name) + '"' + (x && !dept ? ' class="bad"' : '') + '><option value="">choose…</option>' +
          d.depts.map(function (n) { return '<option' + (n === dept ? ' selected' : '') + '>' + esc(n) + '</option>'; }).join('') + '</select>' +
        '<select data-y aria-label="Year for ' + esc(f.name) + '"' + (x && !brYear(year) ? ' class="bad"' : '') + '>' + brYears(year) + '</select></div>'; }).join('') ||
      (had.length ? '' : '<div class="br-hint">No folders here' + (d.loose ? ': only files. Go back, and tick this folder itself.' : '.') + '</div>');
  $('brList').querySelectorAll('.br-row[data-src]').forEach(function (el) {
    const f = d.folders.find(function (y) { return y.path === el.dataset.src; });
    const put = function () { return { src: f.path, name: f.name, b: f.b, dept: el.querySelector('[data-dept]').value, year: el.querySelector('[data-y]').value }; };
    el.querySelector('[data-tick]').onchange = function () { if (this.checked) brPut.set(f.path, put()); else brPut.delete(f.path); drawBring(); };
    // a department or a year chosen on a row is that row wanted: it is ticked
    el.querySelector('[data-dept]').onchange = el.querySelector('[data-y]').onchange = function () { brPut.set(f.path, put()); drawBring(); };
    el.querySelector('[data-open]').onclick = function () { loadBring(f.path); };
  });
  // what was asked for before, folded: so nothing is brought in twice by mistake
  const state = {}; (d.was || []).forEach(function (w) { if (!(w.src in state)) state[w.src] = w.state; });
  $('brHadBox').hidden = !had.length;
  $('brHadSum').innerHTML = '<b>✓</b> ' + had.length + ' folder' + (had.length === 1 ? '' : 's') + ' here ' + (had.length === 1 ? 'is' : 'are') + ' already in the archive or on the list';
  $('brHad').innerHTML = had.map(function (f) { return '<div class="br-row"><span class="nm"><b>' + esc(f.name) + '</b></span><small>' + (state[f.path] === 'copied' ? 'copied ✓' : 'on the list') + ' · ' + tb(f.b) + '</small></div>'; }).join('');
  brFoot(); drawBringWas();
}
// the status line and the button: how many, how much, against the room the archive has; never pressed with a
// department or a year missing
function brFoot() {
  const all = Array.from(brPut.values()), b = all.reduce(function (a, x) { return a + x.b; }, 0);
  const need = all.filter(function (x) { return !x.dept || !brYear(x.year); }).length;
  const free = brData && brData.free ? 'the archive has ' + tb(brData.free) + ' free' : '';
  const over = brData && brData.free && b > brData.free;
  $('brStat').className = 'banner' + (need || over ? ' warn' : all.length ? ' ok' : '');
  $('brStat').querySelector('.txt').innerHTML = !all.length ? 'Tick the folders to bring in.' + (free ? ' · ' + free : '')
    : '<strong>' + all.length + ' folder' + (all.length === 1 ? '' : 's') + ' ticked</strong> · ' + tb(b) + (free ? ' · ' + free : '') +
      (need ? ' · <strong>' + need + ' still need' + (need === 1 ? 's' : '') + ' a department or a year</strong>' : '') +
      (over ? ' · more than is free; it may need less, since what is already there is not copied again' : '');
  $('brGo').disabled = brAsking || !all.length || !!need;
  if (!brAsking) $('brGo').textContent = all.length ? 'Copy ' + all.length + ' folder' + (all.length === 1 ? '' : 's') : 'Copy';
  if (!brAsking && !/✓|Did not/.test($('brSaid').textContent)) $('brSaid').textContent = all.length && !need ? 'Each goes to its department / its year / its name. Nothing is copied until you press Copy.' : '';
}
let brAsking = false;
$('brGo').onclick = async function () {
  const b = this, all = Array.from(brPut.values()).map(function (x) { return Object.assign({}, x, { to: x.dept }); });
  if (!sure(b, 'Each folder is copied into its place, checked file by file. Nothing on the drive changes.', 'bring-go')) return;
  brAsking = true; b.disabled = true; b.textContent = 'starting…';
  try {
    const r = await (await fetch('tidy.php', { method: 'POST', body: new URLSearchParams({ bring: '1',
      picks: JSON.stringify(all.map(function (x) { return { src: x.src, dept: x.to, year: x.year, name: x.name }; })) }) })).json();
    if (r.error) throw new Error(r.error);
    brPut.clear(); brAsking = false;
    $('brSaid').textContent = '✓ ' + r.queued + ' folder' + (r.queued === 1 ? '' : 's') + ', one at a time. The list below and Overview say how far each is.';
    await loadBring(brDir); $('brSaid').textContent = '✓ ' + r.queued + ' folder' + (r.queued === 1 ? '' : 's') + ', one at a time. The list below and Overview say how far each is.';
  } catch (e) { brAsking = false; brFoot(); $('brSaid').textContent = 'Did not happen: ' + e.message; }
};
// what was asked from this drive, and what became of each: waiting, copying, copied (then it may leave the drive)
// The card over the page (0.18.9; a thin bar on the list before): what is being copied, how much of everything asked
// is in the archive, and about how long is left. The helper says how far it is in the folder it is on (state.php
// copy: done_bytes, which moves as each file lands) but no speed for this kind of copy, so the speed is measured
// here: what was copied between the oldest look of the last quarter of an hour and now. The looks are kept in the
// browser, so a reload does not start the count again.
function brLive() {
  const c = (window.lastState || {}).copy || {};
  return c.source && !c.stale && ['copying', 'checking', 'looking'].includes(c.phase) ? c : null;
}
function brSpan(s) { return s < 90 ? 'about a minute' : s < 5400 ? 'about ' + Math.round(s / 60) + ' minutes' : 'about ' + (Math.round(s / 360) / 10) + ' hours'; }
function brRate(key, done) {
  let l = []; const now = Date.now() / 1000;
  try { l = JSON.parse(localStorage.getItem('rushes-bring-rate') || '{}')[key] || []; } catch (e) {}
  l = l.filter(function (x) { return now - x[0] < 900 && x[1] <= done; });
  if (!l.length || l[l.length - 1][1] !== done) l.push([now, done]);
  try { const o = {}; o[key] = l.slice(-60); localStorage.setItem('rushes-bring-rate', JSON.stringify(o)); } catch (e) {}
  const a = l[0]; return done > a[1] && now - a[0] >= 20 ? (done - a[1]) / (now - a[0]) : 0;
}
function drawBringBar() {
  const was = (brData && brData.was || []).filter(function (x) { return x.state !== 'refused'; }), c = brLive(), h = (window.lastState || {}).helper || {};
  const open = was.filter(function (x) { return x.state !== 'copied'; });
  // all of it copied: said, and left there until it is closed (0.18.13: the card just went)
  const doneKey = 'rushes-bring-done:' + (brData ? brData.root : '') + ':' + was.length;
  let closed = false; try { closed = localStorage.getItem(doneKey) === '1'; } catch (e) {}
  $('brBar').hidden = !open.length && (!was.length || closed);
  if (!open.length) {
    if (was.length && !closed) {
      $('brBar').innerHTML = '<div class="br-now"><div><div class="lab">Done</div><div class="big"><span class="ok">✓</span> All ' + was.length + ' folder' + (was.length === 1 ? ' is' : 's are') + ' in the archive</div></div>' +
        '<div><button class="btn quiet" type="button" id="brBarX">Close</button></div></div>' +
        '<div class="br-facts" style="margin-top:8px"><span>' + (was.some(function (x) { return x.there; }) ? 'Open Copied, below, to remove them from ' + esc(brData.drive) + '.' : 'They are off ' + esc(brData.drive) + ' too.') + '</span></div>';
      $('brBarX').onclick = function () { try { localStorage.setItem(doneKey, '1'); } catch (e) {} $('brBar').hidden = true; };
    }
    return;
  }
  const tot = was.reduce(function (a, x) { return a + (x.b || 0); }, 0);
  const cur = c && was.find(function (x) { return x.src === c.source.replace(/\/$/, '') && x.state !== 'copied'; });
  const done = was.reduce(function (a, x) { return a + (x.state === 'copied' ? (x.b || 0) : 0); }, 0) + (cur ? Math.min(c.done_bytes || 0, cur.b || 0) : 0);
  const pct = tot ? Math.min(100, Math.floor(100 * done / tot)) : 0, left = Math.max(0, tot - done);
  const rate = cur && !h.paused ? brRate(brData.root, done) : 0, nth = was.length - open.length + 1;
  const title = h.paused ? ['Paused', 'Copy footage is off'] : cur ? ['Copying now', cur.src.slice(cur.src.lastIndexOf('/') + 1)]
    : h.fresh === false ? ['Not copying', 'The helper is not running'] : ['Next', 'Waiting for the helper to start the next folder…'];
  const right = h.paused ? 'Switch it on in Overview' : rate > 0 ? brSpan(left / rate) + ' left' : cur ? 'working out the time…' : '';
  $('brBar').innerHTML = '<div class="br-now"><div><div class="lab">' + esc(title[0]) + '</div><div class="big">' + esc(title[1]) + '</div></div>' +
    '<div><div class="left">' + esc(right) + '</div><div class="lab" style="text-align:right">' + (right ? 'for all ' + was.length + ' folders' : '') + '</div></div></div>' +
    '<div class="br-track"><i style="width:' + pct + '%"></i></div>' +
    '<div class="br-facts"><span><b style="color:var(--fg)">' + pct + '%</b> · ' + tb(done) + ' of ' + tb(tot) + '</span><span>' +
      (cur ? 'folder ' + nth + ' of ' + was.length + (c.of ? ' · file ' + brNum(Math.min(c.copied + 1, c.of)) + ' of ' + brNum(c.of) : '') + (rate > 0 ? ' · ' + tb(rate) + ' a second' : '')
           : (was.length - open.length) + ' of ' + was.length + ' folders copied') + '</span></div>';
}
function x_leaving(src) { (brData.was || []).forEach(function (x) { if (x.src === src) x.leaving = true; }); }
// Under the boxes: what waits (its year in its place in the path, to change; × takes it off), and what is copied
// (folded: open it to take a folder off the drive).
function drawBringWas() {
  const d = brData, was = d.was || [], c = brLive();
  drawBringBar();
  if ($('brWas').contains(document.activeElement) && document.activeElement.tagName === 'INPUT') return;   // a year being typed is not drawn over
  const wait = was.filter(function (x) { return x.state !== 'copied'; }), done = was.filter(function (x) { return x.state === 'copied'; });
  $('brWasBox').hidden = !wait.length; $('brDoneBox').hidden = !done.length;
  $('brWasSum').textContent = 'Waiting · ' + wait.length;
  $('brDoneSum').textContent = 'Copied · ' + done.length;
  $('brDoneHint').textContent = done.some(function (x) { return x.there; }) ? 'open to remove them from ' + d.drive : 'all removed from ' + d.drive;
  const jobOn = ['bring-out', 'bring-back'].includes(lastRunning) || ['bring-out', 'bring-back'].includes(busy);
  const nm = function (x) { return x.src.slice(x.src.lastIndexOf('/') + 1); }, old = new Date().getFullYear() - 3;
  $('brWas').innerHTML = wait.map(function (x) {
    const now = c && c.source.replace(/\/$/, '') === x.src && x.state === 'waiting', parts = x.rel.split('/'), year = parts[parts.length - 2];
    const head = esc(parts.slice(1, -2).join(' / ')), tail = esc(parts[parts.length - 1]);
    const say = x.state === 'interrupted' ? 'Stopped part-way' + (x.note ? ': ' + esc(x.note) : '') + '. It carries on by itself.'
      : x.state === 'refused' ? 'Not copied: ' + esc(x.note || 'the helper refused it') : now ? '<b>Copying now</b>' : '';
    return '<div class="br-row"><span class="who" title="' + esc(x.src) + '">' + esc(nm(x)) + '</span><span class="to">' + head + ' / ' +
      (x.state === 'waiting' && !now
        ? '<input data-wy="' + esc(x.src) + '" data-was="' + esc(year) + '" inputmode="numeric" maxlength="4" value="' + esc(year) + '" title="The year it is filed under: change it and press Enter" aria-label="Year for ' + esc(nm(x)) + '"' + (+year <= old ? ' class="bad"' : '') + '>'
        : esc(year)) + ' / ' + tail + (x.state === 'waiting' && !now && +year <= old ? ' <small data-old style="color:var(--warn, #d9a441)">check the year</small>' : '') + '</span>' +
      (say ? '<small>' + say + '</small>' : '') +
      (x.state === 'waiting' && !now ? '<button class="x" type="button" data-drop="' + esc(x.src) + '" title="Don\'t copy this one" aria-label="Don\'t copy ' + esc(nm(x)) + '">×</button>' : '') + '</div>'; }).join('');
  const outable = done.filter(function (x) { return x.there && !x.leaving; });
  $('brDone').innerHTML = (outable.length > 1 ? '<div class="br-row"><span class="to">Each one is checked against its copy in the archive before it goes. Put back undoes it.</span>' +
      '<button class="btn" type="button" id="brOutAll">Remove all ' + outable.length + ' from ' + esc(d.drive) + '</button></div>' : '') + done.map(function (x) {
    return '<div class="br-row"><span class="who">' + esc(nm(x)) + '</span><span class="to">' + esc(x.rel.split('/').slice(1).join(' / ')) + '</span>' +
      '<small>' + brNum(x.files) + ' file' + (x.files === 1 ? '' : 's') + (x.note ? ' · <span style="color:var(--warn, #d9a441)">' + esc(x.note) + ' (they stay on the drive)</span>' : '') + '</small>' +
      (x.there && x.leaving ? '<small><span class="spin" style="margin-right:6px"></span>removing from ' + esc(d.drive) + '…</small>'
        : x.there ? '<button class="btn quiet" type="button" data-out="' + esc(x.src) + '">Remove from ' + esc(d.drive) + '</button>' : '<small>removed from ' + esc(d.drive) + ' ✓</small>') + '</div>'; }).join('');
  $('brBackRow').hidden = !done.some(function (x) { return !x.there; });
  $('brBack').disabled = jobOn;
  // a year changed (Enter, or leaving the box): saved, and the row kept as it is: the box is the path, so nothing else has to be drawn again
  $('brWas').querySelectorAll('[data-wy]').forEach(function (i) {
    i.onchange = async function () {
      const y = i.value.trim(), x = was.find(function (w) { return w.src === i.dataset.wy; });
      if (!brYear(y) || y === i.dataset.was) { i.value = i.dataset.was; return; }
      try {
        const r = await (await fetch('tidy.php', { method: 'POST', body: new URLSearchParams({ bring_fix: i.dataset.wy, year: y }) })).json();
        if (r.error) throw new Error(r.error);
        i.dataset.was = y; if (x) x.rel = r.rel; const bad = +y <= old; i.classList.toggle('bad', bad);
        const o = i.parentNode.querySelector('[data-old]'); if (o && !bad) o.remove();
        $('brSaid').textContent = 'Year changed ✓ ' + nm(x) + ' goes to ' + r.rel;
      } catch (e) { i.value = i.dataset.was; $('brSaid').textContent = 'Did not happen: ' + e.message; }
    };
  });
  $('brWas').querySelectorAll('[data-drop]').forEach(function (b) {
    b.onclick = async function () {
      if (!sure(b, 'It is not copied. Nothing on the drive changes; you can choose it again.', 'bring-drop:' + b.dataset.drop)) return;
      try {
        const r = await (await fetch('tidy.php', { method: 'POST', body: new URLSearchParams({ bring_drop: b.dataset.drop }) })).json();
        if (r.error) throw new Error(r.error);
        $('brSaid').textContent = 'Taken off the list ✓';
      } catch (e) { $('brSaid').textContent = 'Did not happen: ' + e.message; }
      if (document.activeElement) document.activeElement.blur(); for (const k in brSeen) delete brSeen[k]; await loadBring(brDir);
    };
  });
  if ($('brOutAll')) $('brOutAll').onclick = async function () {
    const b = this; b.disabled = true; let n = 0;
    try {
      for (const x of outable) {                         // one after another, each said: nothing happens unseen
        b.textContent = 'adding ' + (++n) + ' of ' + outable.length + '…';
        const r = await (await fetch('tidy.php', { method: 'POST', body: new URLSearchParams({ bring_out: x.src }) })).json();
        if (r.error) throw new Error(nm(x) + ': ' + r.error);
        x_leaving(x.src);
      }
      try { await job('bring-out'); } catch (e) {}
    } catch (e) { $('brBackSaid').textContent = 'Stopped at ' + e.message; $('brBackRow').hidden = false; }
    drawBringWas();
  };
  $('brDone').querySelectorAll('[data-out]').forEach(function (b) {
    b.onclick = async function () {
      if (!sure(b, 'Its files go into Recently Removed on ' + d.drive + ' (each one is checked against its copy in the archive first). Put back undoes it; Delete All there frees the room.', 'bring-out:' + b.dataset.out)) return;
      b.disabled = true; b.textContent = 'removing…';
      try {
        const r = await (await fetch('tidy.php', { method: 'POST', body: new URLSearchParams({ bring_out: b.dataset.out }) })).json();
        if (r.error) throw new Error(r.error);
        x_leaving(b.dataset.out);
        try { await job('bring-out'); } catch (e) {}       // one is asked or running already: it takes this folder too
        drawBringWas();
      } catch (e) { b.disabled = false; b.textContent = 'Remove from ' + d.drive; $('brBackSaid').textContent = 'Did not happen: ' + e.message; $('brBackRow').hidden = false; }
    };
  });
}
$('brBack').onclick = async function () {
  const b = this;
  if (!sure(b, 'Every file taken off the drive after it was brought in, and still in its Recently Removed, goes back where it was.', 'bring-back')) return;
  b.disabled = true;
  try { await job('bring-back'); $('brBackSaid').textContent = '✓ They go back within a minute.'; }
  catch (e) { b.disabled = false; $('brBackSaid').textContent = 'Did not happen: ' + e.message; }
};
async function loadCopy() {
  try { cpData = await (await fetch('backup.php?t=' + Date.now())).json(); } catch (e) { return; }
  if (cpData.error) return;
  cpAt = Date.now(); drawCopy();
}
// by the calendar, not by hours: last night at 11:40 is "Yesterday" the next morning
function dayWord(at) {
  const d = new Date(at * 1000); d.setHours(0, 0, 0, 0);
  const n = Math.round((new Date().setHours(0, 0, 0, 0) - d) / 86400000);
  return n < 1 ? 'Today' : n === 1 ? 'Yesterday' : n + ' days ago';
}
function whenWords(at) {
  if (!at) return 'never yet';
  const d = new Date(at * 1000);
  const t = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
  const w = dayWord(at);
  return (w === 'Today' ? 'today ' : w === 'Yesterday' ? 'yesterday ' : d.toLocaleDateString([], { day: 'numeric', month: 'short' }) + ', ') + t;
}
// the drive chosen under From for Copy once, by its name alone ('' when it is the archive)
function cpFromName() {
  const o = $('cpFrom') && $('cpFrom').selectedOptions[0];
  return o && o.value !== '@archive' && $('cpTo').value === '@archive' ? o.textContent.split(' · ')[0].replace(/ \(not plugged in\)$/, '') : '';
}
function drawCopy() {
  const r = cpData; if (!r) return;
  const b = r.backup, drives = r.drives || [];
  // the choices: the archive, the sources from Setup, and the drives the helper sees
  const opt = function (v, label, on) { return '<option value="' + esc(v) + '"' + (on ? ' selected' : '') + '>' + esc(label) + '</option>'; };
  const from = cpWas.from !== null ? cpWas.from : ARCH;
  const to = cpWas.to !== null ? cpWas.to : (b ? b.drive : ARCH);
  // From: every drive and share the helper sees, and the ones copied from before (even unplugged); a card greyed: Ingest
  const plugged = {}; drives.forEach(function (x) { plugged[x.path] = x; });
  const known = {}; r.sources.forEach(function (x) { known[x.path] = x; });
  const arch = 'The archive (' + r.archive_name + ')' + (r.archive_free ? ' · ' + tb(r.archive_free) + ' free' : '');
  $('cpFrom').innerHTML = opt(ARCH, arch, from === ARCH) + (r.in_place ? '' :
    drives.map(function (x) { return opt(x.path, (known[x.path] ? known[x.path].label : x.name) + ' · ' + tb(x.total - x.free) + ' on it', from === x.path); }).join('') +
    r.sources.filter(function (x) { return !plugged[x.path]; }).map(function (x) { return opt(x.path, x.label + ' (not plugged in)', from === x.path); }).join('') +
    (r.cards || []).map(function (x) { return '<option disabled>' + esc(x.name) + ' (a card: use Ingest)</option>'; }).join(''));
  $('cpTo').innerHTML = opt(ARCH, arch, to === ARCH) +
    drives.map(function (x) { return opt(x.path, x.name + ' · ' + tb(x.free) + ' free', to === x.path); }).join('') +
    (b && !drives.some(function (x) { return x.path === b.drive; }) ? opt(b.drive, b.drive.split('/').pop() + ' (not plugged in)', to === b.drive) : '');
  const f = $('cpFrom').value, t = $('cpTo').value;
  const backup = f === ARCH && t !== ARCH, bring = f !== ARCH && t === ARCH, copy = f !== ARCH && t !== ARCH && f !== t;
  const fromName = (($('cpFrom').selectedOptions[0] || {}).textContent || '').split(' · ')[0];
  // the job these choices are: the archive's backup, or a copy of one drive onto another (one per pair)
  const job = backup ? (b && b.drive === t ? b : null) : copy ? (r.copies || []).find(function (c) { return c.from === f && c.drive === t; }) : null;
  $('cpOpts').hidden = !backup && !copy;
  $('cpOnce').textContent = copy ? 'Once, now' : 'Only when I press Back up now';
  const key = f + '|' + t;
  if ((backup || copy) && cpOptsFor !== key && document.activeElement !== $('cpFolder')) {
    // a new pair chosen: its saved choices, or the defaults (a copy: once, into "<drive> copy")
    cpOptsFor = key;
    $('cpFolder').value = job ? job.folder : copy ? fromName + ' copy' : 'Rushes backup';
    document.querySelector('[name=cpWhen][value="' + (job ? +job.nightly : copy ? 0 : 1) + '"]').checked = true;
  }
  const when = document.querySelector('[name=cpWhen]:checked').value;
  const same = job && job.folder === $('cpFolder').value.trim() && String(+job.nightly) === when;
  const name = ($('cpTo').selectedOptions[0] || {}).textContent || '';
  $('cpExplain').innerHTML = copy
    ? 'A copy of <b>' + esc(fromName) + '</b> on <b>' + esc(name.split(' · ')[0]) + '</b>, in the folder named here, keeping its layout. ' +
      'It only adds and checks: a file already there is never replaced, and nothing on either drive is deleted. ' +
      (when === '1' ? 'Every night from 10 pm only what is new is copied. ' : '') + 'This copy is not added to Search: it is not the archive.'
    : f !== ARCH && f === t ? 'From and To are the same drive.'
    : backup
    ? 'A second copy of the archive on <b>' + esc(name.split(' · ')[0]) + '</b>, in the folder named here, keeping its layout. Each night only what is new is copied; ' +
      'a file that is already there is checked, never replaced, and nothing on that drive is ever deleted (Recently Removed is left out). It runs after the night\'s copies, from 10 pm.'
    : bring ? 'Everything on <b>' + esc(cpFromName()) + '</b> into the archive, folder by folder, once. ' +
      'Press Continue to see its folders, then tick the ones to copy. Nothing is copied until you press Copy.'
    : r.in_place ? 'Your drives stay where they are, so nothing needs copying in: choose a drive under To, and the archive is backed up onto it.' +
      (drives.length ? '' : ' No other drive is plugged in right now: connect one and it appears under To within a minute.')
    : !drives.length ? 'No other drive is plugged in, so From and To only offer the archive. Connect a USB drive or a network share (a NAS) and it appears in both within a minute.'
    : 'Choose a drive under From to copy it in, or one under To to back the archive up onto it.';
  // room: what is on From against what is free on To, said before it starts (a warning: what is there already is skipped)
  const dest = drives.find(function (x) { return x.path === t; }), src = drives.find(function (x) { return x.path === f; });
  const need = copy && src ? src.total - src.free : backup && window.lastState && lastState.archive ? lastState.archive.bytes : 0;
  if ((backup || copy) && dest && need > dest.free)
    $('cpExplain').innerHTML += '<br><span class="bad">' + (copy ? esc(fromName) + ' has ' : 'The archive is ') + tb(need) + (copy ? ' on it' : '') +
      ', and ' + esc(dest.name) + ' has ' + tb(dest.free) + ' free: it would stop part-way.</span> What is already there is not copied again.';
  const go = $('cpGo');
  go.hidden = !((backup || copy) && !same) && !bring;
  go.textContent = bring ? 'Continue' : copy ? (job ? 'Save the change' : when === '1' ? 'Set the copy' : 'Copy now') : b ? 'Save the change' : 'Set up the backup';
  // the backup, and each drive copy, once set: how it went, and what can be done
  $('cpBackup').innerHTML = (b ? jobPanel(Object.assign({ id: 'archive', said: r.said, runs: r.runs, due: r.due }, b), r) : '') +
    (r.copies || []).map(function (c) { return jobPanel(c, r); }).join('');
  $('cpBackup').querySelectorAll('[data-now]').forEach(function (x) {
    x.onclick = function () { cpAsk('now', { id: x.dataset.now }, x, 'Copies what is new onto ' + x.dataset.to + ' now, after any copies already running. Deletes nothing.', x.textContent); };
  });
  $('cpBackup').querySelectorAll('[data-off]').forEach(function (x) {
    x.onclick = function () { cpAsk('off', { id: x.dataset.off }, x, 'No more runs. Nothing on ' + x.dataset.to + ' is deleted: the copy there stays as it is.', x.textContent); };
  });
  // bringing in: the folders of the source, ticked and copied (below), shown once there is something
  if (bring && !secs.length) {
    $('from').textContent = cpFromName() || 'the source';
    $('todo').innerHTML = '<div class="empty">' + (cpLooking === cpFromName() ? 'Looking inside ' + esc(cpLooking) + '… (about a minute)' : 'Press Continue, above, to see its folders.') + '</div>';
  }
  $('cpBring').hidden = !bring && !secs.length && !(lastLanded || []).length;
}
// One job's box: the archive's backup, or a drive copied onto another
function jobPanel(j, r) {
  const arch = j.id === 'archive', bs = j.said, runs = j.runs || [], to = j.drive.split('/').pop();
  const word = arch ? 'backup' : 'copy';
  const kinds = { 'backed-up': arch ? 'backed up' : 'copied', 'backup-interrupted': 'stopped part-way', 'backup-waiting': 'waited: a drive not plugged in', 'backup-refused': 'refused' };
  return '<div class="panel bk" style="margin-top:12px"><header><b>' + (arch ? 'Backup of the archive' : esc(j.from_name)) + ' onto ' + esc(to) + ' / ' + esc(j.folder) + '</b>' +
    '<span class="n">' + (j.nightly ? 'every night' : arch ? 'only when you start it' : 'once') + '</span></header><div style="padding:14px">' +
    '<p style="margin:0 0 6px" class="' + (bs && bs.late ? 'bad' : '') + '">Last good ' + word + ': <b>' + esc(whenWords(bs && bs.at)) + '</b>' +
      (bs && bs.at ? ' · ' + bs.files.toLocaleString() + ' copied (' + tb(bs.bytes) + ')' + (bs.note ? ', ' + esc(bs.note) : '') : '') +
      (bs && bs.late ? ' — late: check the drives are plugged in and the helper running' : bs && bs.at ? ' ✓'
        : j.nightly ? ' — the first runs tonight, from 10 pm' : j.due ? '' : ' — press ' + (arch ? 'Back up now' : 'Copy again now')) + '</p>' +
    (j.due ? '<p class="note" style="margin:0 0 6px"><span class="spin" style="margin-right:6px"></span>' + (j.due.indexOf('now-') === 0 ? 'Next: ' : 'Tonight\'s: ') +
      'the helper runs it once the copies before it are done' + (r.helper_fresh ? '' : ' — the helper is not running right now') + '.</p>' : '') +
    (runs.length ? '<details class="fold runs" style="margin:6px 0 10px"><summary>The last runs</summary>' + runs.map(function (x) {
      return '<div class="row"><span class="nm">' + esc(x.when) + ' · ' + esc(kinds[x.kind] || x.kind) +
        '<small>' + (x.files ? x.files.toLocaleString() + ' copied, ' + tb(x.bytes) : '') + (x.note ? (x.files ? ' · ' : '') + esc(x.note) : '') + '</small></span></div>'; }).join('') + '</details>' : '') +
    '<div class="btns"><button class="btn" type="button" data-now="' + esc(j.id) + '" data-to="' + esc(to) + '"' + (j.due ? ' disabled' : '') + '>' + (arch ? 'Back up now' : 'Copy again now') + '</button>' +
    '<button class="btn quiet" type="button" data-off="' + esc(j.id) + '" data-to="' + esc(to) + '">' + (arch ? 'Turn off' : 'Remove') + '</button></div></div></div>';
}
async function cpAsk(action, extra, btn, what, was) {
  was = String(was).replace(/^Sure\? /, '');
  if (!sure(btn, what, 'cp:' + action + ':' + (extra.id || ''))) return;
  btn.disabled = true; btn.textContent = 'starting…';
  try {
    const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams(Object.assign({ action: action }, extra)) })).json();
    if (x.error) throw new Error(x.error);
    $('cpSaid').textContent = x.said + ' ✓';
    btn.disabled = false; btn.textContent = was;
    if (action === 'off') { cpWas = { from: null, to: null }; cpOptsFor = ''; }
    loadCopy();
  } catch (e) { btn.disabled = false; btn.textContent = was; $('cpSaid').textContent = 'Did not happen: ' + e.message; }
}
['cpFrom', 'cpTo'].forEach(function (id) {
  $(id).onchange = function () {
    if ($('cpFrom').value === '@add') { location.href = '/setup.php#sources'; return; }
    cpWas = { from: $('cpFrom').value, to: $('cpTo').value }; $('cpSaid').textContent = ''; drawCopy();
  };
});
$('cpFolder').oninput = function () { drawCopy(); };
document.querySelectorAll('[name=cpWhen]').forEach(function (x) { x.onchange = drawCopy; });
$('cpGo').onclick = function () {
  const f = $('cpFrom').value, t = $('cpTo').value;
  if (f !== ARCH && t === ARCH) {
    const go = this;
    // a drive picked here becomes a source by itself (db/backup.php: only one the helper reported), then is listed
    (cpData.sources.some(function (x) { return x.path === f; }) ? Promise.resolve({}) :
      fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'source', drive: f }) }).then(function (x) { return x.json(); }))
    .then(function (x) {
      if (x.error) { $('cpSaid').textContent = 'Did not happen: ' + x.error; return; }
      // what is already on the list stays on it: listing adds, it never takes anything off
      const keep = new Set([...ticked, ...secs.filter(function (x) { return x.state === 'queued'; }).map(function (x) { return x.path; })]);
      cpLooking = cpFromName();
      sendQueue([...keep], f, go, 'Continue');
      $('cpSaid').textContent = (x.said ? x.said + ' ✓ ' : '') + 'Looking inside ' + cpLooking + '; its folders appear below within a minute.';
      loadCopy();
    });
    return;
  }
  const nightly = document.querySelector('[name=cpWhen]:checked').value, folder = $('cpFolder').value.trim();
  const onto = (($('cpTo').selectedOptions[0] || {}).textContent || '').split(' · ')[0];
  if (f !== ARCH) {          // a drive onto another
    const what = (($('cpFrom').selectedOptions[0] || {}).textContent || '').split(' · ')[0];
    cpAsk('save', { from: f, drive: t, folder: folder, nightly: nightly }, this,
      what + ' is copied onto ' + onto + ' / ' + (folder || what + ' copy') + (nightly === '1' ? ', every night from 10 pm.' : ', starting within a minute.') +
      ' Only adds: nothing on either drive is replaced or deleted.', this.textContent);
    return;
  }
  cpAsk('save', { drive: t, folder: folder, nightly: nightly }, this,
    'The archive is copied onto ' + onto + ' / ' + (folder || 'Rushes backup') +
    (nightly === '1' ? ', every night from 10 pm.' : ', when you press Back up now.') + ' Deletes nothing there.', this.textContent);
};

// ── tiles: two that are always true, then only what is ─────────────────────
// Overview → Drives: an icon for what each is (the archive, a NAS share, a drive, a card), how full,
// and what Rushes does with it, so plugging one in shows at once
const DRV_ICON = <?= json_encode(['archive' => icon('archive', 1.6), 'nas' => icon('server', 1.6), 'drive' => icon('drive', 1.6), 'card' => icon('card', 1.6), 'photos' => icon('project', 1.6)]) ?>;
const DRV_KIND = { archive: 'the archive', nas: 'network share', drive: 'drive plugged in', card: 'card', photos: 'folder of photos' };
// Under a drive's name, the same two things on every card (0.18.20): what it is, and what Rushes does with it
function drvHow(x) {
  return DRV_KIND[x.kind] + ' · ' + (x.kind === 'archive' ? 'everything is kept here' : x.kind === 'photos' ? 'read where it is, every night'
    : x.roles.indexOf('In Search') >= 0 ? 'read where it is' : x.roles.indexOf('To copy from') >= 0 ? 'copied into the archive' : 'not used yet');
}
function drvMeter(x) {
  if (!x.total) return '<div class="sp">' + (x.kind === 'photos' ? 'a folder: it has no size of its own' : x.kind === 'nas' ? 'size not reported by the share' : 'size not reported') + '</div>';
  const used = Math.round((x.total - x.free) / x.total * 100);
  return '<div class="meter"><i class="' + (used >= 90 ? 'full' : used >= 80 ? 'hot' : '') + '" style="width:' + used + '%"></i></div>' +
    '<div class="sp">' + tb(x.free) + ' free of ' + tb(x.total) + (used >= 80 ? ' · ' + used + '% full' : '') + '</div>';
}
// ── one drive: the three levels (db/drive.php) ─────────────────────────────
// Searchable: in Search by name. Playable: its videos play in Search (a preview was made, or it plays
// as it is). Described: the AI wrote down what is in them. A percentage is rounded down: 100% means all.
const pct = function (a, b) { return b ? (a >= b ? 100 : Math.floor(a / b * 100)) : 0; };
function lvRow(lab, val, p) {
  return '<div class="lv"><span>' + lab + '</span><i><b style="width:' + p + '%"></b></i><em>' + val + '</em></div>';
}
function lvHas(lab, part, all) { return all ? lvRow(lab, pct(part, all) + '%', pct(part, all)) : lvRow(lab, 'none', 0).replace('class="lv"', 'class="lv off"'); }
function drvLevels(x, brief) {
  const L = x.levels; if (!L) return '';
  return '<div class="lvs">' +
    (brief ? '' : lvRow('Searchable', x.now ? 'listing…' : L.n ? '✓' : '—', x.now ? 50 : L.n ? 100 : 0)) +
    // a folder of photos: what matters is how many of its photos are described (its videos, if any, after)
    // The same four lines on every card, in the same order (0.18.20): the archive showed two, for videos only, and a
    // folder of photos three others, so no two cards could be read side by side. A kind the drive has none of says "none".
    // Faces: of the files described, how many have had their faces read (a photo's on the photo itself, 0.18.17; a
    // video's as it is described); said once the helper tells how many photos wait.
    lvHas('Videos playable', L.p, L.v) + lvHas('Videos described', L.d, L.v) + lvHas('Photos described', L.id, L.i) +
    (x.faces_left == null ? '' : lvHas('Faces read', Math.max(0, (L.d || 0) + (L.id || 0) - x.faces_left), (L.d || 0) + (L.id || 0))) + '</div>';
}
// ── the drive's switch: keep it playable and described by itself (analyze.php, action auto) ──
// On, every folder of the drive that has videos goes on the list by itself, folders made later too. Off until
// someone turns it on: a whole drive is days of the Mac's work. Asked twice, on the button, like everything that
// starts long work; what happened is said beside it.
let autoSaid = {};
function autoSwitch(x, d) {
  if (!x.levels || !x.levels.v || !(x.kind === 'archive' || (x.roles.indexOf('In Search') >= 0 && d && d.can_preview_drives))) return '';
  const said = autoSaid[x.path] ? '<div class="note" style="margin-top:4px">' + esc(autoSaid[x.path]) + '</div>' : '';
  return '<div class="more auto">' + (x.auto
    ? '<span class="ok" style="color:var(--ok)">✓ Kept playable and described</span> · <button class="lnk" type="button" data-auto="' + esc(x.path) + '" data-on="0">Turn off</button>'
    : '<button class="btn quiet" type="button" data-auto="' + esc(x.path) + '" data-on="1" title="Rushes keeps everything on it playable and described by itself, as files arrive">Keep described</button>') + said + '</div>';
}
async function autoSet(x, on, b) {
  if (!x) return;
  const left = Math.max(0, x.levels.v - Math.min(x.levels.p, x.levels.d));
  if (!sure(b, on ? 'Every folder of ' + x.name + ' with videos goes on the list by itself: previews, then descriptions, one folder at a time. About ' + left.toLocaleString() + ' videos still to do; it can take days.'
                  : 'No more folders are added by themselves. What is on the list stays and carries on.', 'auto:' + x.path + ':' + on)) return;
  b.disabled = true; b.textContent = on ? 'Turning on: looking at the folders…' : 'Turning off…';
  try {
    const r = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'auto', root: x.kind === 'archive' ? '' : x.root, on: on ? '1' : '0' }) })).json();
    if (r.error) throw new Error(r.error);
    x.auto = r.on;
    ((window.lastState || {}).drives_in || []).forEach(function (y) { if (y.path === x.path) y.auto = r.on; });   // the card too, before the next look
    autoSaid[x.path] = on ? 'On ✓ ' + (r.added.length ? r.added.length + (r.added.length === 1 ? ' folder' : ' folders') + ' added to the list: ' + r.added.slice(0, 4).map(function (f) { return f.split('/').pop(); }).join(', ') + (r.added.length > 4 ? '…' : '')
                                                 : 'every folder with videos is on the list already') + '.'
                            : 'Off ✓ Nothing more is added by itself.';
  } catch (e) { autoSaid[x.path] = 'Did not happen: ' + e.message; }
  if (drv && drv.path === x.path) { drv.auto = x.auto; loadDrive(); }
  if (window.lastState) drawDrives(window.lastState);
}
function openDrive(x) {
  if (!x) return;
  drv = Object.assign({}, x, { in: '' }); dctx = drv; drvOffered = null; drvPrep = null; show('drive'); window.scrollTo(0, 0);
}
// The drive's health: what is running on it (with Stop), broken files, files not in a job folder yet, editing cache,
// Recently Removed, duplicates; each a line with its count and the place it is looked after.
function drawHealth() {
  if (!drv || !window.lastState) return;
  const s = window.lastState, h = s.health || {}, arch = drv.kind === 'archive', r = encodeURIComponent(drv.root || drv.path);
  const n = function (v) { return (+v || 0).toLocaleString(); };
  const row = function (cls, big, what, href, act) {
    return '<div class="' + cls + '"><b>' + big + '</b><span>' + what + '</span>' + (href ? '<a class="btn quiet" href="' + href + '">' + act + '</a>' : '') + '</div>';
  };
  const w = drv.levels && drv.levels.wait;
  let html = '';
  if (arch) (s.happening || []).forEach(function (x) {        // everything happening, as the top bar says it
    html += '<div class="run"><b><span class="spin"></span>' + esc(x.what + (x.detail ? ' · ' + x.detail : '')) + '</b><span></span>' +
      (x.stop && s.can_stop && !s.stopping ? '<button class="btn quiet" type="button" id="dvStop">Stop</button>' : x.stop && s.stopping ? '<span class="note">Stopping after the file it is on…</span>' : x.page ? '<a class="btn quiet" href="' + esc(x.page) + '">Open</a>' : '') + '</div>'; });
  // a row only for what has something to do: a number, a sentence, one button. What is fine is one line at the end.
  const fine = [];
  if (arch) {
    if (!h.looked) html += row('warn', '?', 'broken files: not looked for yet', '/rescue.php', 'Look');
    else if (h.broken) html += row('bad', n(h.broken), 'broken files (' + n(h.sure) + ' ready to rescue) · looked ' + esc(whenWords(h.looked)), '/rescue.php', 'Rescue');
    else fine.push('no broken files (looked ' + esc(whenWords(h.looked)) + ')');
    if (w && w.n) html += row('warn', n(w.n), 'files not in a job folder yet · ' + tb(w.b), '/structure.php#filein', 'File in'); else fine.push('every file is in a job folder');
    if (h.junk && h.junk.n) html += row('warn', n(h.junk.n), 'editing cache files · ' + tb(h.junk.b) + ', rebuilt by the editing software by itself', '/db/admin.php#cache=' + r, 'Cache'); else fine.push('no editing cache');
    if (h.hold) html += row('warn', tb(h.hold), 'in Recently Removed · space comes back with Delete All', '/db/admin.php#cache=' + r, 'Recently Removed'); else fine.push('Recently Removed is empty');
  }
  // previews: what could not be made (a broken file), and what is not made yet in a folder whose run is over
  // (prepRowShort, the same count as Describe's rows): each a count, with the one thing to press
  if (drvPrep) {
    const fails = drvPrep.reduce(function (t, x) { return t + ((x.plan && x.plan.fails) || (x.failures || []).length); }, 0);
    const shortIn = drvPrep.filter(function (x) { return x.proxies.step === 'done' && prepRowShort(x); });
    const short = shortIn.reduce(function (t, x) { return t + prepRowShort(x); }, 0);
    if (fails) html += '<div class="warn"><b>' + n(fails) + '</b><span>videos whose preview could not be made: broken or unfinished files</span><button class="btn quiet" type="button" id="dvWhy">See why</button></div>';
    if (short) html += '<div class="warn"><b>' + n(short) + '</b><span>videos with no preview yet, in ' + shortIn.length + (shortIn.length === 1 ? ' folder' : ' folders') + ' whose run is over</span><button class="btn quiet" type="button" id="dvRetry">Try again</button></div>';
    if (!fails && !short && drvPrep.length) fine.push('no previews failed or left behind');
  }
  // Duplicates and Tidy up are tools, not health: they are the drive's tabs on top
  // 0.18.15: all well is a badge on the card, not a box saying so; the box is there when something needs a person
  const needs = (html.match(/class="(warn|bad)"/g) || []).length;
  $('dvHealthBox').hidden = !html;
  $('dvBadge').innerHTML = needs ? '<button type="button" class="dv-badge" id="dvBadgeGo">' + needs + (needs === 1 ? ' thing needs you' : ' things need you') + '</button>'
    : '<span class="dv-badge ok" title="' + esc(fine.length ? fine.join(' · ') : 'Nothing needs you on this drive') + '">✓ Healthy</span>';
  if ($('dvBadgeGo')) $('dvBadgeGo').onclick = function () { $('dvHealthBox').scrollIntoView({ behavior: 'smooth', block: 'center' }); };
  html += '<div class="fine"><b>✓</b><span>' + (html ? 'Fine: ' : 'Nothing needs you here. ') + (fine.length ? fine.join(' · ') : (html ? 'nothing else was found' : 'Duplicates are looked for when you ask: the Duplicates tab on top.')) + '</span></div>';
  $('dvHealth').innerHTML = html;
  if ($('dvWhy')) $('dvWhy').onclick = function () { show('describe'); };
  if ($('dvRetry')) $('dvRetry').onclick = async function () {
    const b = this; b.disabled = true; let done = 0;
    for (const x of drvPrep.filter(function (y) { return y.proxies.step === 'done' && prepRowShort(y); })) {
      b.textContent = 'Starting… ' + x.folder.split('/').pop();
      try { const r = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'retry', path: x.folder }) })).json(); if (!r.error) done++; } catch (e) {}
    }
    b.textContent = 'Trying again ✓ ' + done + (done === 1 ? ' folder' : ' folders') + ': only what is missing';
  };
  if ($('dvStop')) $('dvStop').onclick = function () { const b = this; b.disabled = true; b.textContent = 'Starting…';
    fetch('/db/stop.php', { method: 'POST', body: new URLSearchParams({}) }).then(function (x) { return x.json(); })
      .then(function (x) { b.textContent = x.error ? 'Did not stop: ' + x.error : 'Stopping after the file it is on…'; }); };
}
// videos of a list row that neither play nor are listed as could-not, nor are still arriving: a "done" that is not
function prepRowShort(r) { const p = r.plan || {}; return p.videos ? Math.max(0, p.videos - p.have - (p.fails || (r.failures || []).length) - (+r.proxies.later || 0)) : 0; }
let drvOffered = null, drvPrep = null;     // the folders' place on the list (analyze.php?folders), and the list's rows for this drive
async function loadDrive(fresh) {
  if (!drv) return;
  if (!drvOffered) try { drvOffered = (await (await fetch('analyze.php?folders=1')).json()).folders || []; } catch (e) { drvOffered = []; }
  // the list's own counts for this drive (what could not be made, what is not made yet): fetched beside, shown in Health when they arrive
  fetch('analyze.php?t=' + Date.now()).then(function (x) { return x.json(); }).then(function (a) {
    const mine = drv.kind === 'archive' ? function (f) { return f[0] !== '/'; } : function (f) { return f.indexOf(drv.root + '/') === 0; };
    drvPrep = (a.table || []).filter(function (r) { return mine(r.folder); }); drawHealth();
  }).catch(function () {});
  const arch = drv.kind === 'archive', n = function (v) { return (+v || 0).toLocaleString(); };
  // a drive kept where it is: its previews are made too, kept on the archive (Make previews and descriptions)
  const kept = !arch && drv.roles && drv.roles.indexOf('In Search') >= 0;
  const prepOk = arch || (kept && !!(window.lastState && window.lastState.can_preview_drives));
  const prepAt = function (inside) { return arch ? inside : drv.root + (inside ? '/' + inside : ''); };
  $('dvHead').textContent = drv.name; $('title').textContent = drv.name;
  $('dvHead').hidden = $('dvBack').hidden = true;      // said once, by the drive's bar on top (its name, All drives)
  $('dvSub').textContent = DRV_KIND[drv.kind];
  $('dvBack').onclick = function (e) { e.preventDefault(); drv = null; dctx = null; show('overview'); };
  $('dvFolders').innerHTML = '<div class="note">Counting…</div>';
  let r;
  try { r = await (await fetch('drive.php?path=' + encodeURIComponent(drv.root) + '&in=' + encodeURIComponent(drv.in) + (fresh ? '&fresh=1' : '') + '&t=' + Date.now())).json(); }
  catch (e) { $('dvFolders').innerHTML = '<div class="note bad">Could not count: ' + esc(e.message) + '</div>'; return; }
  if (r.error) { $('dvFolders').innerHTML = '<div class="note bad">' + esc(r.error) + '</div>'; return; }
  const T = r.total, top = drv.in === '';

  // the three levels, for the whole drive (or the folder open), each with what moves it on
  const lv = function (lab, big, p, say, tip, btn) {
    return '<div><div class="lab">' + lab + ' <span class="infotip" tabindex="0" data-tip="' + esc(tip) + '">i</span></div><div class="big">' + big + '</div><div class="lv"><i><b style="width:' + p + '%"></b></i></div>' +
      '<p>' + say + '</p>' + (btn || '') + '</div>';
  };
  // what can be done to a folder here: put it on the list, do it first, leave it out of the drive's switch
  const onList = {}; (drvOffered || []).forEach(function (x) { onList[x.folder] = x.on; });
  const folderActs = function (rel, todo) {
    if (!todo) return '';
    const out = (drv.auto_out || []).indexOf(rel) >= 0, on = onList[rel] || '';
    const leave = drv.auto && !out && on !== 'part' ? ' · <button class="lnk" data-dv="out" data-on="1" data-f="' + esc(rel) + '" title="The drive\'s switch passes this folder by">Leave out</button>' : '';
    if (out) return '<span class="dim">left out</span> · <button class="lnk" data-dv="out" data-on="0" data-f="' + esc(rel) + '">Put back</button>';
    if (on === 'yes') return '<span class="dim">on the list</span> · <button class="lnk" data-dv="first" data-f="' + esc(rel) + '">Do this first</button>' + leave;
    if (on === 'part') return '<span class="dim">partly on the list</span>';
    return '<button class="lnk" data-dv="prep" data-f="' + esc(rel) + '" title="Makes previews of its videos and describes them, once">Describe it</button>' + leave;
  };
  const where = top ? drv.name : drv.in;
  const keptHere = !kept ? '' : prepOk ? ' Its previews are kept on the archive, so they play even when this drive is unplugged; nothing is written on the drive.'
    : ' Previews of a drive kept where it is are made by the Rushes app on a Mac.';
  $('dvLevels').innerHTML =
    lv('Searchable by name', drv.now && !T.n ? 'Listing…' : n(T.n) + ' files', drv.now ? 50 : T.n ? 100 : 0,
      drv.now ? esc(drv.now) : tb(T.b),
      'Found in Search by their names and folders. Files show up as they are listed.' + (arch ? '' : ' Listed again every night, while it is plugged in.')) +
    lv('Playable', T.v ? pct(T.p, T.v) + '%' : 'No videos', pct(T.p, T.v),
      T.v ? n(T.p) + ' of ' + n(T.v) + ' videos' : 'Nothing here to make previews of.',
      'A video is playable when it plays in Search: a light preview of it was made, or it plays as it is.' + keptHere,
      prepOk && (!top || !arch) && (T.v > T.p || T.v > T.d) ? '<button class="btn quiet" data-dv="prep" data-f="' + esc(prepAt(drv.in)) + '" title="Makes previews of its videos and describes them, once">Describe it</button>'
        : arch && T.v > T.p ? '<p>Pick folders below: each goes on the list, previews first, then descriptions.</p>' : '') +
    lv('Described', T.v ? pct(T.d, T.v) + '%' : 'No videos', pct(T.d, T.v),
      T.v ? n(T.d) + ' of ' + n(T.v) + ' videos' : 'Nothing here to describe.',
      'Described by the AI: every shot in words, and everything said, so Search finds what is in them. It needs the previews first.');

  // the archive: what the copies brought in, not on the shelf yet
  const w = T.wait;
  $('dvAt').textContent = 'counted ' + whenWords(r.at);
  // counted before the list of files last changed: counted again by itself (0.18.15: no "count again" to press)
  if (!fresh && r.at && ((window.lastState || {}).archive || {}).imported > r.at) { loadDrive(true); return; }
  $('dvCrumbs').innerHTML = top ? '' : '<a href="#" data-in="">' + esc(drv.name) + '</a>' + drv.in.split('/').map(function (part, i, all) {
    return ' / ' + (i === all.length - 1 ? '<b>' + esc(part) + '</b>' : '<a href="#" data-in="' + esc(all.slice(0, i + 1).join('/')) + '">' + esc(part) + '</a>');
  }).join('');
  const rows = r.folders.filter(function (f) { return f.name !== ''; }), loose = r.folders.find(function (f) { return f.name === ''; });
  $('dvFolders').innerHTML = (w && w.n ? '<div class="banner warn" style="margin:0 0 10px"><div class="txt"><b>' + n(w.n) + ' files not in a job folder yet · ' + tb(w.b) +
      '</b><br>Copied in, not on the archive\'s shelf yet. Tidy up shows where each folder goes, and moves nothing until you say so.</div>' +
      '<a class="btn" href="/structure.php">Tidy up</a></div>' : '') +
    (!rows.length ? '<div class="note">' + (loose ? n(loose.n) + ' files, no folders.' : 'Nothing in Search here.') + '</div>' :
    '<table class="prep"><thead><tr><th>Folder</th><th class="n">Files</th><th class="n">Size</th><th class="n">Playable</th><th class="n">Described</th><th></th></tr></thead><tbody>' +
    rows.map(function (f) {
      const path = (drv.in ? drv.in + '/' : '') + f.name;
      const bar = function (a) { return f.v ? pct(a, f.v) + '%<span class="pc"><b style="width:' + pct(a, f.v) + '%"></b></span>' : '<span class="dim">—</span>'; };
      return '<tr' + (f.is === 'waiting' ? ' class="wait"' : '') + '><td><a href="#" data-in="' + esc(path) + '">' + esc(f.name) + '</a>' +
          (f.is === 'waiting' ? ' <small>not in a job folder yet</small>' : '') + '</td>' +
        '<td class="n">' + n(f.n) + '</td><td class="n">' + tb(f.b) + '</td><td class="n">' + bar(f.p) + '</td><td class="n">' + bar(f.d) + '</td>' +
        '<td class="n">' + (window.FINDER ? '<button class="lnk" type="button" data-finder="' + esc(drv.root + '/' + path) + '" title="Open this folder in a Finder window on this Mac">Show in Finder</button> ' : '') +
          folderActs(prepAt(path), prepOk && f.v && (f.p < f.v || f.d < f.v)) + '</td></tr>';
    }).join('') + '</tbody></table>' +
    (loose ? '<p class="note" style="margin:8px 0 0">And ' + n(loose.n) + ' files loose in ' + esc(where) + '.</p>' : ''));

  drawHealth();
  const isSrc = drv.roles && (drv.roles.indexOf('In Search') >= 0 || drv.roles.indexOf('To copy from') >= 0);
  // the card: what it holds, how full, and the one thing worth doing now, when there is one
  $('dvSub').textContent = DRV_KIND[drv.kind] + ' · ' + n(T.n) + ' file' + (T.n === 1 ? '' : 's') + (T.v ? ' · ' + n(T.v) + ' video' + (T.v === 1 ? '' : 's') : '');
  const used = drv.total ? Math.min(100, Math.round(100 * (drv.total - drv.free) / drv.total)) : 0, full = used >= 90;
  $('dvFull').innerHTML = !drv.total ? '' : '<div class="br-track"><i style="width:' + used + '%' + (full ? ';background:var(--bad)' : '') + '"></i></div>' +
    '<div class="br-facts"><span><b style="color:var(--fg)">' + used + '% full</b> · ' + tb(drv.free) + ' free of ' + tb(drv.total) + '</span>' +
    '<span>' + (T.v ? pct(T.p, T.v) + '% playable · ' + pct(T.d, T.v) + '% described' : '') + '</span></div>';
  $('dvNext').innerHTML = '';
  // its everyday settings: a state or a switch, a short button, and a sentence beside each saying what it is
  const set = function (t, sub, ctl) { return '<div class="row"><span class="t">' + t + '<small>' + sub + '</small></span>' + ctl + '</div>'; };
  const canAuto = drv.levels && drv.levels.v && (arch || (kept && window.lastState && window.lastState.can_preview_drives));
  $('dvSet').innerHTML =
    (arch ? set('In Search', 'Everything in the archive is found by name.', '<span class="ok">✓</span>')
      : isSrc ? set('In Search', 'Its files are found by name, also when it is unplugged. Off: Rushes stops listing this drive; nothing on it is touched.',
          '<button type="button" class="sw on" role="switch" aria-checked="true" aria-label="In Search" data-dv="unsource"></button>') : '') +
    (canAuto ? set('Playable and described', 'Makes previews and descriptions, so Search finds what is in the picture.' +
        (autoSaid[drv.path] ? ' <span id="dvAutoSaid">' + esc(autoSaid[drv.path]) + '</span>' : ' <span id="dvAutoSaid"></span>'),
      '<button type="button" class="sw' + (drv.auto ? ' on' : '') + '" role="switch" aria-checked="' + !!drv.auto + '" aria-label="Playable and described" data-auto="' + esc(drv.path) + '" data-on="' + (drv.auto ? 0 : 1) + '"></button>') : '') +
    (prepOk ? set('Order of work', 'Which folders get previews and descriptions first.', '<button class="btn quiet" type="button" data-dv="describe">Set order</button>') : '') +
    (drv.photos ? set('New photos', 'Rushes looks every night by itself.', '<button class="btn quiet" type="button" data-job="reindex" data-doing="looking…" data-dv="look">Look now</button>') : '');
  // its list holds more than the drive does: files left it without Rushes, or before 0.18.13 read it again. Said, with the one press that mends it
  const stale = !arch && isSrc && top && drv.total && T.b > (drv.total - drv.free) * 1.05 + 2e9;
  $('dvSetBox').hidden = !$('dvSet').innerHTML;
  $('dvNext').innerHTML = stale
    ? '<div class="dv-next"><span>Rushes lists ' + tb(T.b) + ' on this drive, and it holds ' + tb(drv.total - drv.free) + ': its list is out of date.</span><button class="btn" type="button" data-job="reindex" data-doing="reading…" data-dv="look">Read again</button></div>'
    : !arch && kept && full && top
    ? '<div class="dv-next"><span>This drive is nearly full. Copy its folders into the archive, then remove them here.</span><button class="btn" type="button" data-dv="copy">Bring in</button></div>' : '';
  // the rare and the heavy, under ⋯
  $('dvActs').innerHTML =
    (isSrc && !arch ? '<button class="btn quiet" type="button" data-job="reindex" data-doing="reading…" data-dv="look">Read again</button>' : '') +
    (!arch && drv.kind !== 'card' && (window.lastState || {}).can_make_archive !== false && mkOpen !== drv.path ? '<button class="btn quiet" type="button" data-mk="' + esc(drv.path) + '">Make the archive…</button>' : '');
  $('dvMore').hidden = !$('dvActs').innerHTML;
  $('dvMk').innerHTML = (mkSaid ? '<div class="note" style="margin-top:10px">' + esc(mkSaid) + '</div>' : '') + mkPanel(drv, (((window.lastState || {}).drives_in || []).find(function (y) { return y.kind === 'archive'; }) || {}).name || (window.lastState || {}).archive_name || 'the archive now');
  mkBind($('dvCard'), loadDrive);
  $('dvActs').querySelectorAll('button').forEach(function (b) { b.addEventListener('click', function () { $('dvMore').open = false; }); });
  $('dvSet').querySelectorAll('[data-auto]').forEach(function (b) { b.onclick = function () { autoSet(drv, b.dataset.on === '1', $('dvAutoSaid')); }; });
  $('dvFoldN').textContent = rows.length + ' folder' + (rows.length === 1 ? '' : 's') + (loose ? ' · ' + n(loose.n) + ' loose file' + (loose.n === 1 ? '' : 's') : '');
  $('dvFolders').querySelectorAll('[data-finder]').forEach(function (b) { b.onclick = function () { window.showInFinder(b.dataset.finder, b); }; });
  document.querySelectorAll('#pane-drive [data-in]').forEach(function (a) {
    a.onclick = function (e) { e.preventDefault(); drv.in = a.dataset.in; loadDrive(); };
  });
  document.querySelectorAll('#pane-drive [data-dv]').forEach(function (b) {
    b.onclick = async function (e) {
      const k = b.dataset.dv; if (e) e.preventDefault();
      if (k === 'count') { loadDrive(true); return; }
      if (k === 'look') {                       // a folder of photos: the nightly look, now
        b.disabled = true;
        try {
          const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'look', drive: drv.path }) })).json();
          if (x.error) throw new Error(x.error);
          $('dvSaid').textContent = x.said; jobsOn([lastRunning, 'reindex'].concat(lastQueued)); setTimeout(load, 1200);   // held grey until it is over (head.php)
        } catch (e) { $('dvSaid').textContent = 'Did not happen: ' + e.message; b.disabled = false; }
        return;
      }
      if (k === 'first' || k === 'out') {
        // said where it was pressed, and the row redrawn from what Rushes now has
        if (k === 'out' && b.dataset.on === '1' && !sure(b, 'The drive\'s switch passes ' + b.dataset.f.split('/').pop() + ' by, and it comes off the list. Nothing made of it is deleted.', 'out:' + b.dataset.f)) return;
        b.disabled = true;
        try {
          const body = k === 'first' ? { action: 'first', path: b.dataset.f } : { action: 'leaveout', path: b.dataset.f, root: arch ? '' : drv.root, on: b.dataset.on };
          const x = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams(body) })).json();
          if (x.error) throw new Error(x.error);
          if (k === 'out') drv.auto_out = x.out;
          $('dvSaid').textContent = k === 'first' ? 'Starting ✓ ' + b.dataset.f + ' is first: its previews start within a minute, then its descriptions.'
            : b.dataset.on === '1' ? 'Left out ✓ ' + b.dataset.f + ': the switch passes it by. Put back undoes it.' : 'Put back ✓ ' + b.dataset.f + ' is taken with the rest again.';
          drvOffered = null; loadDrive();
        } catch (e) { b.disabled = false; $('dvSaid').textContent = 'Did not happen: ' + e.message; }
        return;
      }
      if (k === 'dup') { show('duplicates'); $('dupDrive').value = arch ? '' : drv.source; dupList = null; loadDup(); loadRemoved(); return; }
      if (k === 'cache') { route('#cache'); return; }
      if (k === 'describe') { show('describe'); return; }
      if (k === 'copy') { cpWas = { from: arch ? '@archive' : drv.path, to: null }; show('transfers'); loadCopy(); return; }
      if (k === 'unsource') {
        if (!sure(b, 'Rushes stops listing ' + drv.name + ': its files leave Search. Nothing on the drive is touched.', 'unsrc:' + drv.path)) return;
        b.disabled = true; b.classList.remove('on'); b.setAttribute('aria-checked', 'false'); $('dvSaid').textContent = 'Taking ' + drv.name + ' out of Search…';
        try {
          const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'unsource', drive: drv.path }) })).json();
          if (x.error) throw new Error(x.error);
          $('dvSaid').textContent = 'Off ✓ ' + drv.name + ' leaves Search within a minute. Nothing on it was touched. Setup → Drives adds it again.';
        } catch (e) { b.disabled = false; b.classList.add('on'); b.setAttribute('aria-checked', 'true'); $('dvSaid').textContent = 'Did not happen: ' + e.message; }
        return;
      }
      if (k === 'prep') {
        // the same list as Describe: previews first, then descriptions, folders one at a time, top to bottom
        const f = b.dataset.f;
        if (!f) { show('describe'); return; }
        b.disabled = true; const was = b.textContent; b.textContent = 'adding…';
        try {
          const x = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'prepare', path: f }) })).json();
          if (x.error) throw new Error(x.error);
          b.textContent = 'On the list ✓';
          $('dvSaid').innerHTML = 'Added ✓ <b>' + esc(f) + '</b> is on the list: previews first, then descriptions. Folders run one at a time, top to bottom; ' +
            '<a href="#" data-go-describe="1">Describe</a> shows the list and changes the order.';
          const g = $('dvSaid').querySelector('[data-go-describe]'); if (g) g.onclick = function (e) { e.preventDefault(); show('describe'); };
        } catch (e) {
          // said where it was clicked (the page's own line may be scrolled out of sight), and at the top
          b.disabled = false; b.textContent = was; $('dvSaid').textContent = 'Did not happen: ' + e.message;
          const n = b.nextElementSibling && b.nextElementSibling.classList.contains('prepErr') ? b.nextElementSibling : document.createElement('div');
          n.className = 'prepErr bad'; n.style.fontSize = '12px'; n.textContent = 'Not added: ' + e.message; b.after(n);
        }
      }
    };
  });
}
// Make this the archive (HOW-IT-WORKS.md → Changing the archive): one question, on the drive itself: what the
// archive now becomes. Kept open across redraws (mkOpen); asked twice before it happens.
let mkOpen = '', mkOld = '', mkSaid = '', alsoOpen = false;
function mkPanel(x, oldName) {
  if (mkOpen !== x.path) return '';
  const o = function (v, t, sub) {
    return '<label><input type="radio" name="mkOld" value="' + v + '"' + (mkOld === v ? ' checked' : '') + '><span>' + t + '<br><small>' + sub + '</small></span></label>'; };
  return '<div class="mk"><b>' + esc(x.name) + ' becomes the archive.</b> What does ' + esc(oldName) + ' become?' +
    o('read', 'A drive Rushes still reads', 'Its files stay in Search, where they are. Nothing on it changes.') +
    o('backup', 'Where the archive is backed up', 'Copying → Back up copies the archive onto it, when you start it. What is on it now stays.') +
    o('forget', 'Nothing: forget it', 'Its files leave Search. Nothing on it is touched; add it again any time.') +
    '<div class="btns"><button class="btn" data-mkgo="' + esc(x.path) + '" data-name="' + esc(x.name) + '"' + (mkOld ? '' : ' disabled') + '>Make ' + esc(x.name) + ' the archive</button>' +
    '<button class="lnk" data-mkno="1">Cancel</button></div>' +
    '<div class="note" style="margin-top:6px">Nothing is moved, copied or deleted. Every part of Rushes switches to it at once, and it is listed straight away.</div></div>';
}
function mkBind(root, redraw) {
  root.querySelectorAll('[data-mk]').forEach(function (b) {
    b.onclick = function () { mkOpen = b.dataset.mk; mkOld = ''; redraw(); };
  });
  root.querySelectorAll('[data-mkno]').forEach(function (b) {
    b.onclick = function () { mkOpen = ''; mkOld = ''; redraw(); };
  });
  root.querySelectorAll('[name=mkOld]').forEach(function (r) {
    r.onchange = function () { mkOld = r.value; const g = root.querySelector('[data-mkgo]'); if (g) g.disabled = false; };
  });
  root.querySelectorAll('[data-mkgo]').forEach(function (b) {
    b.onclick = async function () {
      if (!mkOld) return;
      if (!(await window.askFirst({ title: 'Make ' + b.dataset.name + ' the archive?', body: 'Every part of Rushes switches to it now. Nothing on any drive is moved or deleted.', go: 'Switch the archive', danger: false }))) return;
      b.disabled = true; b.textContent = 'Switching…';
      try {
        const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'make_archive', drive: b.dataset.mkgo, old: mkOld }) })).json();
        if (x.error) throw new Error(x.error);
        mkOpen = ''; mkOld = '';
        mkSaid = 'Running ✓ · ' + x.said + '.';
        setTimeout(function () { mkSaid = ''; }, 120000);          // Activity keeps it after that
        redraw(); setTimeout(load, 1500);
      } catch (e) { b.disabled = false; b.textContent = 'Make ' + b.dataset.name + ' the archive'; oops('Did not happen: ' + e.message); }
    };
  });
}
const connSaid = {};                                          // what pressing "Not connected" answered, by drive
let addPhOpen = false, addPhTyped = '', addPhMsg = '';      // the form is redrawn with the drives every few seconds: what was typed is kept
function drawDrives(d) {
  const ins = d.drives_in || [], other = d.drives_other || [];
  const inPlace = !!d.in_place;
  const archNow = (ins.find(function (x) { return x.kind === 'archive'; }) || {}).name || d.archive_name || 'the archive now';
  const canMk = d.can_make_archive !== false;
  if (drv) { const nx = ins.find(function (x) { return x.path === drv.path; }); if (nx) drv = Object.assign(nx, { in: drv.in }); }
  $('drivesNow').innerHTML = !ins.length && !other.length ? '' :
    (mkSaid ? '<div class="banner ok" style="margin:10px 14px 0"><div class="txt">' + esc(mkSaid) + '</div></div>' : '') +
    '<header><b>Drives in Rushes</b><span class="n">' + ins.length + (ins.length === 1 ? ' drive' : ' drives') +
      (d.helper_seen ? ' · looked ' + new Date(d.helper_seen * 1000).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : '') + '</span></header>' +
    '<div class="drvs">' + ins.map(function (x) {
      const own = x.roles.indexOf('In Search') >= 0 || x.roles.indexOf('To copy from') >= 0;
      return '<div class="drv-c' + (x.kind === 'archive' ? ' arch' : '') + (x.levels ? ' open" data-open="' + esc(x.path) + '" title="Open ' + esc(x.name) : '') + '"><div class="top">' + DRV_ICON[x.kind] +
        '<div style="min-width:0"><b>' + esc(x.name) + '</b><div class="kind">' + drvHow(x) + '</div></div></div>' +
        drvMeter(x) +
        (x.now ? '<div class="lnow"><span class="spin" style="margin-right:6px"></span>' + esc(x.now) + '</div>' : '') +
        drvLevels(x, true) +
        (x.levels && x.levels.wait && x.levels.wait.n ? '<div class="more"><a class="bad" style="color:var(--warn)" href="/structure.php#filein" title="In the archive, but not in a department, year and job folder. File in puts them there">' + x.levels.wait.n.toLocaleString() + ' files not in a job folder yet' +
          (x.kind === 'archive' && d.copy && !d.copy.stale && d.copy.phase === 'tidying' ? ' · being filed now' : '') + '</a></div>' : '') +
        // on hover, the rest: all of it is on the drive's page too (a phone has no hover)
        '<div class="xtra">' +
          (x.files != null && (x.kind === 'archive' || x.roles.indexOf('In Search') >= 0)
            ? '<div>' + (x.files ? x.files.toLocaleString() + ' files in Search · ' + tb(x.bytes) : x.now ? 'Being listed' : 'Not in Search yet') + '</div>' : '') +
          '<div class="roles">' + x.roles.map(function (r) {
            // Not connected: Rushes asks macOS to connect it again by itself; a click asks now
            return r === 'Not connected' ? '<button type="button" class="conn" data-conn="' + esc(x.path) + '" title="Rushes tries to connect it again by itself every minute. Click to try now.">Connect now</button>' : '<span>' + esc(r) + '</span>'; }).join('') + '</div>' +
          (connSaid[x.path] ? '<div class="sp" role="status">' + esc(connSaid[x.path]) + '</div>' : '') +
          (x.levels && x.levels.i ? '<div>' + x.levels.i.toLocaleString() + ' photos · ' + x.levels.id.toLocaleString() + ' described</div>' : '') +
          (x.levels && x.levels.v ? '<div>' + x.levels.v.toLocaleString() + ' videos' + (x.auto ? ' · kept playable and described' : '') + '</div>' : '') +
          '<div class="go">Click to open · right click for what can be done</div></div>' +
        (x.roles.indexOf('To copy from') >= 0 ? '<div class="acts"><button class="lnk" data-how="in_place" data-src="' + esc(x.path) + '" title="Kept where it is: nothing is copied or moved">Add to Search</button></div>' : '') +
        mkPanel(x, archNow) +
        '</div>';
    }).join('') + '</div>' +
    (other.length ? '<details class="also" id="alsoD"' + (alsoOpen || other.some(function (x) { return x.path === mkOpen; }) ? ' open' : '') + '><summary>Also on this ' + (ON_MAC ? 'Mac' : 'machine') + ': ' +
        other.length + (other.length === 1 ? ' drive' : ' drives') + ' Rushes sees and does nothing with <small>' + esc(other.map(function (x) { return x.name; }).join(', ')) + '</small></summary>' +
      other.map(function (x) {
        return '<div class="row">' + DRV_ICON[x.kind] + '<span class="nm">' + esc(x.name) +
          '<small>' + DRV_KIND[x.kind] + (x.total ? ' · ' + tb(x.total - x.free) + ' on it' : '') + '</small></span>' +
          // asked for each drive, not once for all: kept where it is, copied in, or the archive itself
          (x.kind === 'card' ? '<span class="note">use Ingest</span>'
            : '<button class="btn quiet" data-addsrc="' + esc(x.path) + '" data-name="' + esc(x.name) + '" data-size="' + (x.total ? esc(tb(x.total - x.free)) : '') + '" title="Kept where it is: nothing is copied or moved">Add to Rushes</button>' +
              '<button class="btn quiet" data-copyfrom="' + esc(x.path) + '" title="Copy folders from it into the archive. Nothing is removed from the drive">Bring in…</button>' +
              (canMk && mkOpen !== x.path ? '<button class="btn quiet" data-mk="' + esc(x.path) + '">Make the archive…</button>' : '')) +
          mkPanel(x, archNow) + '</div>';
      }).join('') + '</details>' : '') +
    // A folder of photos (0.17.0): one folder of a drive or share, read where it is
    '<details class="also" id="addPh"' + (addPhOpen ? ' open' : '') + '><summary>Add a folder of photos <small>a shared folder people save pictures into: read where it is, looked at again every night, its photos described</small></summary>' +
      '<div class="row"><input type="text" id="addPhPath" placeholder="/Volumes/…/the folder" style="flex:1;min-width:260px" aria-label="The folder\'s path"> <button class="btn quiet" id="addPhGo" type="button">Add to Rushes</button></div>' +
      '<div class="note" id="addPhSaid" role="status">In Finder: right-click the folder holding ⌥, then <b>Copy as Pathname</b>, and paste it here. Nothing in the folder is ever moved or changed.</div></details>';
  $('drivesNow').hidden = pane !== 'overview';
  if ($('alsoD')) $('alsoD').ontoggle = function () { alsoOpen = this.open; };
  document.querySelectorAll('#drivesNow [data-conn]').forEach(function (b) { b.onclick = async function (e) {
    e.stopPropagation(); b.disabled = true; b.textContent = 'Connecting…';
    try {
      const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'connect', drive: b.dataset.conn }) })).json();
      connSaid[b.dataset.conn] = x.error ? 'Did not start: ' + x.error : x.said;
    } catch (err) { connSaid[b.dataset.conn] = 'Did not start: ' + err.message; }
    setTimeout(function () { delete connSaid[b.dataset.conn]; }, 90000);
    if (window.lastState) drawDrives(window.lastState);
  }; });
  if ($('addPh')) {
    $('addPh').ontoggle = function () { addPhOpen = this.open; };
    $('addPhPath').value = addPhTyped; $('addPhPath').oninput = function () { addPhTyped = this.value; };
    if (addPhMsg) $('addPhSaid').textContent = addPhMsg;
    $('addPhGo').onclick = async function () {
      const b = this; b.disabled = true;
      try {
        const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'folder', path: $('addPhPath').value }) })).json();
        if (x.error) throw new Error(x.error);
        addPhTyped = ''; $('addPhPath').value = ''; addPhMsg = 'Added ✓ ' + x.said + '.';
      } catch (e) { addPhMsg = 'Not added: ' + e.message; }
      $('addPhSaid').textContent = addPhMsg; b.disabled = false;
    };
  }
  $('drivesNow').querySelectorAll('[data-addsrc]').forEach(function (b) {
    b.onclick = async function () {
      if (!sure(b, 'Kept where it is: nothing on it is copied, moved or changed. Its files become searchable, and its folders can be previewed and described. Listing ' + (b.dataset.size ? b.dataset.size + ' ' : '') + 'takes a while on a big share.', 'add:' + b.dataset.addsrc)) return;
      b.disabled = true; b.textContent = 'adding…';
      try {
        const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'source', drive: b.dataset.addsrc, how: 'in_place' }) })).json();
        if (x.error) throw new Error(x.error);
        b.textContent = 'Added ✓ listing within a minute';
      } catch (e) { b.disabled = false; b.textContent = 'Add to Rushes'; oops('Did not happen: ' + e.message); }
    };
  });
  $('drivesNow').querySelectorAll('[data-how]').forEach(function (b) {
    b.onclick = async function () {
      if (!sure(b, 'Its files become searchable by name, where they are. Nothing on it is moved or changed.', 'how:' + b.dataset.src)) return;
      b.disabled = true; b.textContent = 'starting…';
      try {
        const x = await (await fetch('backup.php', { method: 'POST', body: new URLSearchParams({ action: 'source', drive: b.dataset.src, how: b.dataset.how }) })).json();
        if (x.error) throw new Error(x.error);
        b.textContent = 'Done ✓ listing within a minute';
      } catch (e) { b.disabled = false; b.textContent = 'Add to Rushes'; oops('Did not happen: ' + e.message); }
    };
  });
  mkBind($('drivesNow'), function () { drawDrives(d); });
  $('drivesNow').querySelectorAll('[data-open]').forEach(function (c) {
    const x = (d.drives_in || []).find(function (y) { return y.path === c.dataset.open; });
    c.oncontextmenu = function (e) { if (x) window.driveMenu(e, x, d); };     // everything that can be done to it, at the pointer
    c.onclick = function (e) {
      if (e.target.closest('button, .mk')) return;            // its own buttons (Remove from Rushes) and questions are not "open"
      openDrive((d.drives_in || []).find(function (x) { return x.path === c.dataset.open; }));
    };
  });
  $('drivesNow').querySelectorAll('[data-copyfrom]').forEach(function (b) {
    // Bring in…, on a drive Rushes only sees: the Bring in page with it under From (0.18.25: where drives are left on
    // their own, From → To had no such drive to offer, and the page opened on the archive)
    b.onclick = function () { cpWas = { from: b.dataset.copyfrom, to: '@archive' }; dctx = null;
      if (IN_PLACE) { brFromSel = b.dataset.copyfrom; try { localStorage.setItem('rushes-bring-from', brFromSel); } catch (e) {} }
      show('transfers'); loadCopy(); };
  });
}
function drawTiles(d) {
  drawDrives(d);
  const t = [];
  // what is happening, in one line
  // one answer for both parts of Rushes: its own jobs (d.running) and the helper's work (helperNow), as the top bar
  // the one list (state.php happening), every lane; the helper's copy has its own box below, so it is left out here
  const L = (d.happening || []).filter(function (x) { return !(x.lane === 'helper' && pane === 'overview' && !liveFor(d.transfer, d.copy)); });
  // one thing running is in the top bar already, word for word: here only when there are several, or nothing (0.18.20)
  $('ovNow').innerHTML = L.length === 1 && (d.happening || []).length === 1 ? '' : L.length ? L.map(function (x) { return '<div><span class="spin" style="margin-right:6px"></span><b>' + esc(x.what) + '</b>' + (x.detail ? ' · ' + esc(x.detail) : '') +
        (x.page ? ' · <a href="' + esc(x.page) + '">open</a>' : '') + '</div>'; }).join('')
    : (d.happening || []).length ? ''
    : 'Nothing running' + (d.backup && d.backup.at ? ' · last backup ' + esc(whenWords(d.backup.at)) + (d.backup.late ? ' (late)' : ' ✓') : '') + '.';
  const ins = d.drives_in || [];

  // How many copies: the archive is one; the place each file came from, still
  // holding it, is a second. Shown once the helper has looked (weekly).
  const cp = d.copies;
  if (cp) {
    const all = cp.twice[1] + cp.lost[1] + cp.never[1], one = cp.lost[1] + cp.never[1];
    t.push('<div class="tile' + (cp.lost[0] ? ' warn' : '') + '" title="' + esc('Only in the archive, by department: ' +
        Object.entries(cp.depts || {}).map(function (e) { return e[0] + ' ' + tb(e[1]); }).join(', ')) + '">' +
      '<div class="lab">Kept twice</div>' +
      '<div class="big">' + (all ? Math.round(cp.twice[1] / all * 100) : 0) + '%</div>' +
      '<div class="sub">' + tb(one) + ' only in the archive · looked ' +
        new Date(cp.at * 1000).toLocaleDateString([], {day: 'numeric', month: 'short'}) + '</div></div>');
  }

  // The backup (Manage → Copying), once one is set: when the last good one was, red when late
  const bk = d.backup;
  if (bk) {
    t.push('<button class="tile' + (bk.late ? ' bad' : '') + '" data-go-copy="1"><div class="lab">Backed up</div>' +
      '<div class="big">' + (bk.at ? dayWord(bk.at) : 'Not yet') + '</div>' +
      '<div class="sub">onto ' + esc(bk.drive) + (bk.late ? ' · late' : bk.at ? ' ✓' : '') + '</div></button>');
  }

  // Worth a look: only when there is something, one line each, with the page that handles it
  const ws = (d.conditions || []).map(function (c, i) { return [c, i]; }).filter(function (x) { return x[0].tile; });
  const arch = ins.find(function (x) { return x.kind === 'archive'; });
  const full = arch && arch.total ? Math.round((arch.total - arch.free) / arch.total * 100) : 0;
  $('worth').innerHTML = !ws.length && full < 85 ? '' : '<header><b>Worth a look</b></header><div style="padding:4px 14px 10px">' +
    (full >= 85 ? '<div class="row"><span class="nm"><span class="' + (full >= 90 ? 'bad' : '') + '">' + esc(arch.name) + ' is ' + full + '% full</span>' +
      '<small>' + tb(arch.free) + ' free. Duplicates and Cache show what could go.</small></span></div>' : '') +
    ws.map(function (x) {
      const c = x[0];
      return '<div class="row"><span class="nm"><span class="' + (c.level === 'bad' ? 'bad' : '') + '">' + esc(c.tile.lab + ': ' + c.tile.big) + '</span>' +
        '<small>' + esc(c.tile.sub) + '</small></span>' + (c.act ? '<button class="btn quiet" data-c="' + x[1] + '">' + esc(c.act[1]) + '</button>' : '') + '</div>';
    }).join('') + '</div>';
  $('worth').hidden = pane !== 'overview' || !$('worth').innerHTML;
  $('worth').querySelectorAll('[data-c]').forEach(function (b) {
    b.onclick = function () { const c = d.conditions[+b.dataset.c]; if (c && c.act) act(c.act[0], b); };
  });

  $('tiles').innerHTML = t.join('');
  $('tiles').querySelectorAll('[data-go-copy]').forEach(function (b) { b.onclick = function () { show('transfers'); }; });
  $('tiles').querySelectorAll('[data-c]').forEach(function (b) {
    b.onclick = function () {
      const c = d.conditions[+b.dataset.c];
      if (c && c.act) act(c.act[0], b);
    };
  });
}

// ── live: what the helper is doing, with its numbers ─────────────────────────
function nowHTML(h, c) {
  const secs = c.secs == null ? '' : c.secs < 10 ? 'live' : 'updated ' + c.secs + ' s ago';
  return '<div class="now-h"><span class="dot busy"></span><b>' + esc(h.title) + '</b><span>' + esc(secs) + '</span></div>' +
    (h.pct != null ? '<div class="bar"><i style="width:' + h.pct + '%"></i><em>' + h.pct + '%</em></div>' : '') +
    '<div class="facts">' + (h.facts || []).map(function (f) {
      return '<div><b>' + esc(f[0]) + '</b><span>' + esc(f[1]) + '</span></div>'; }).join('') + '</div>' +
    (h.file ? '<div class="file">now: ' + esc(h.file) + '</div>' : '');
}
function drawNow(d) {
  // Work on the transfer is shown inside the transfer box instead.
  const h = pane === 'overview' && !liveFor(d.transfer, d.copy) ? helperNow(d.copy) : null;
  $('now').hidden = !h || h.bad;
  if (!h || h.bad) return;
  $('now').innerHTML = nowHTML(h, d.copy);
}

// ── the helper and its buttons ─────────────────────────────────────────────
// Each button acts on one press (0.18.10), then says what
// happened. The answer is read back from the helper, never assumed.
let said = { text: '', until: 0 }, hOpen = false;
function drawHelper(d) {
  const h = d.helper || {}, el = $('hctl');
  el.hidden = pane !== 'overview';   // every on/off switch in one place: Overview, the dashboard
  if (el.hidden) return;
  const how = h.how === 'service' ? 'runs in the background' : h.how === 'window' ? 'runs in a Terminal window' : '';
  const seen = h.seen ? (h.fresh ? 'seen ' + h.seen_ago : 'not heard from since ' + h.seen_ago) : 'not started yet';
  const updating = h.fresh && h.ver && h.current && h.ver !== h.current ? ' · updating itself to the new version' : '';
  const cur = d.transfer && d.transfer.phase !== 'done' ? d.transfer.source : '';
  // Something is wrong only when a folder stopped and the helper has not been
  // back on it for three minutes (a retry is normally seconds away).
  // (Just resumed: the helper's own status still says paused for a few seconds — not stuck.)
  const stuck = cur && h.fresh && !h.paused && !(d.copy && d.copy.phase === 'paused') && d.transfer.phase === 'interrupted' && !liveFor(d.transfer, d.copy)
    && Date.now() / 1000 - d.transfer.updated > 180;
  const off = d.runner && d.runner.stopped;   // the runner on the server: STOP in the web folder
  // Switches, as in Rushes Helper's own window: on means it runs; each acts at once and says what happened.
  const sw = function (on, ids, title, sub, dis) {
    return '<div class="row"><div class="t">' + esc(title) + '<small>' + esc(sub) + '</small></div>' +
      '<button class="sw' + (on ? ' on' : '') + '" role="switch" aria-checked="' + on + '" aria-label="' + esc(title) +
      '" title="' + (on ? 'Turn off' : 'Turn on') + '" data-h="' + (on ? ids[1] : ids[0]) + '"' + (dis ? ' disabled' : '') + '></button></div>';
  };
  const doing = h.describe && h.describe.phase === 'analysing' && !h.describe_paused
    ? ' · describing ' + (h.describe.label || '') + (h.describe.of ? ' (' + h.describe.n + ' of ' + h.describe.of + ')' : '') : '';
  const late = h.drives_late ? (h.drive_stuck ? h.drive_stuck.split('/').pop() + ' is not answering (' + h.drive_stuck + ')' : 'a connected drive is not answering') +
    ', so cards plugged in now may not show in Ingest — eject it in Finder, or connect it again' : '';
  const ask = h.fresh ? '' : ' Switches work once it is heard from again.';
  // which fingerprint proves its copies: XXH3-128 as intended, or BLAKE2 from an app built without XXH3 (said, never silent)
  const proven = h.proof === 'xxh128' ? ' · copies proven with XXH3-128 (ASC MHL)' : '';
  const weak = h.proof === 'blake2b' ? 'This app was built without XXH3, so its copies are proven with BLAKE2: verified as they are made, but no ASC MHL record is written and Check copies does nothing. Update Rushes.' : '';
  const now = Date.now();
  el.innerHTML = (h.label
      ? '<div class="hgrp">Rushes Helper on ' + esc(h.label) + '</div>' +
        '<div class="row"><span class="dot ' + (h.fresh ? (h.paused ? '' : 'ok') : 'off') + '"></span><div class="t">' +
          esc([how, seen].filter(Boolean).join(' · ') + updating + doing + proven) + (late ? '<small>' + esc(late) + '</small>' : '') +
          (weak ? '<small class="amber"><b>' + esc(weak) + '</b></small>' : '') + '</div>' +
          '<button class="btn quiet" data-h="nudge">Try again now</button></div>'
      : '') +
    // every switch, folded into one line that says which are off; it opens, and stays as it was left
    (function () {
      const all = (h.label ? [[!h.paused, 'Copy footage'], [!h.describe_paused, 'Describe footage'], [!h.check_paused, 'Check copies'], [!h.no_reconnect, 'Reconnect network drives']] : [])
        .concat([[!off, ON_MAC ? 'Rushes\' minute\'s work' : 'Rushes on the server']]);
      const offs = all.filter(function (x) { return !x[0]; }).map(function (x) { return x[1]; });
      return '<details id="hSw"' + (hOpen ? ' open' : '') + '><summary><b>Switches</b> · ' + (offs.length ? '<span class="amber">Off: ' + esc(offs.join(', ')) + '</span>' : 'all ' + all.length + ' on') + '</summary>';
    })() +
    (h.label ?
        sw(!h.paused, ['resume', 'pause'], 'Copy footage', 'Off pauses copying at its next safe point; nothing is lost.' + ask, !h.fresh) +
        sw(!h.describe_paused, ['describe-resume', 'describe-pause'], 'Describe footage', 'Off pauses describing; files already described are kept. Copying is not affected.' + ask, !h.fresh) +
        sw(!h.check_paused, ['check-resume', 'check-pause'], 'Check copies', (weak ? 'Not running: no ASC MHL record to check against (see above). ' : '') + 'When there is nothing to copy, copies are read again against their fingerprints. Off pauses it; where it got to is kept.' + ask, !h.fresh) +
        sw(!h.no_reconnect, ['reconnect-on', 'reconnect-off'], 'Reconnect network drives by itself', 'When a drive drops, the helper connects it again once the server answers. Off: you connect drives in Finder.', false)
      : '') +
    '<div class="hgrp" style="margin-top:10px">' + (ON_MAC ? 'On this Mac' : 'On the server') + '</div>' +
    sw(!off, ['start-runner', 'stop-runner'], ON_MAC ? 'Rushes\' minute\'s work' : 'Rushes on the server', off
      ? 'Off: nothing runs ' + WHERE + ' (no jobs, no checks, nothing touching the archive) until you turn it on. These pages keep working.'
      : 'Its jobs and checks, once a minute. Off stops all of it, for a disk rebuild or repairs, until you turn it on. These pages keep working.', false) +
    '</details>' +
    (stuck ? '<div class="alarm"><p><b>' + esc(cur.split('/').pop()) + ' stopped at ' + esc(clock(d.transfer.updated)) +
      ' and has not started again.</b> The helper keeps retrying by itself. If it keeps stopping — a file it cannot read, ' +
      'a source that drops — skip this folder for now: nothing already copied is lost, and ticking it again in Transfers brings it back.</p>' +
      '<button class="btn quiet" data-h="skip">' + esc('Skip ' + cur.split('/').pop()) + '</button></div>' : '') +
    (now < said.until ? '<p class="note">' + esc(said.text) + '</p>' : '') +
    (!h.fresh && h.how !== 'service' && h.mode === 'external'
      ? '<p class="note">Start it from Setup → 04 Helper, or install it there once so it starts by itself.</p>' : '');
  if ($('hSw')) $('hSw').ontoggle = function () { hOpen = this.open; };
  el.querySelectorAll('[data-h]').forEach(function (b) {
    b.onclick = async function () {
      const what = b.dataset.h;
      b.disabled = true; if (!b.classList.contains('sw')) b.textContent = 'Starting…';
      const body = new URLSearchParams({ action: what }); if (what === 'skip') body.set('path', cur);
      try {
        const r = await (await fetch('helper.php', { method: 'POST', body: body })).json();
        said = { until: Date.now() + 8000, text: r.error ? 'Did not happen: ' + r.error
          : { pause: 'Paused ✓ What is running stops at its next safe point; nothing new starts until Resume.',
              resume: 'Resumed ✓ It carries on within a few seconds.',
              nudge: '✓ It stops waiting and looks again now.',
              skip: 'Skipped ✓ That folder is out of this transfer. Tick it again in Transfers to bring it back.',
              'describe-pause': 'Describing paused ✓ It stops at its next safe point; files already described are kept. Copying carries on.',
              'describe-resume': 'Describing resumed ✓ It carries on with the next file. Copying is not affected.',
              'reconnect-off': 'Off ✓ The helper no longer connects dropped shares by itself (no more "problem connecting" windows). Connect them in Finder; copying carries on once they are back.',
              'reconnect-on': 'On ✓ The helper connects dropped shares again by itself, only when the server answers.',
              'check-pause': 'Checking paused ✓ It stops after the file it is reading; where it got to is kept. Copying is not affected.',
              'check-resume': 'Checking resumed ✓ It carries on from the same file whenever there is nothing to copy.',
              'stop-runner': 'Stopped ✓ Nothing runs ' + WHERE + ' until Start. What it is in the middle of finishes; these pages keep working.',
              'start-runner': 'Started ✓ The minute\'s work ' + WHERE + ' checks in within a minute.' }[what] };
      } catch (e) { said = { until: Date.now() + 8000, text: 'Could not reach the archive: ' + e.message }; }
      load();
    };
  });
}

// ── what the page shows ────────────────────────────────────────────────────
async function load() {
  let d;
  try { d = await (await fetch('state.php?t=' + Date.now())).json(); }
  catch (e) { oops('The archive is not answering.'); return; }
  if (d.error) { oops(d.error); return; }
  $('err').hidden = true;
  // A Duplicates or Cache job that has just finished: what it found or moved, at once
  const was = lastRunning; lastRunning = d.running || '';
  cacheBtns(d);
  if (!$('brIn').hidden && brData) drawBringBar();
  if (!$('brIn').hidden && brData && (!window.brAt || Date.now() - window.brAt > 12000 || was !== lastRunning)) { window.brAt = Date.now(); loadBring(brDir, true); }
  // Delete All has just ended: what it deleted and what the drive has free now, in the box itself, not only in Activity (0.18.13)
  if (was === 'empty' && !lastRunning) { const e = (d.recent || []).find(function (x) { return /^Deleted for good/.test(x.text || ''); }); rrSaid = e ? e.text : ''; loadRemoved(); if (pane === 'drive') loadDrive(true); }
  if (['bring-out', 'bring-back'].includes(was) && !lastRunning) loadRemoved();
  if (was && !lastRunning && (pane === 'duplicates' || pane === 'cache')) {
    if (pane === 'duplicates') loadDup(); else { loadCache(); if (CACHEJOBS.includes(was)) cacheDone(d); }
    loadRemoved();
  } else if (pane === 'duplicates' && was !== lastRunning) drawDup();

  secs = (d.sections || []).filter(x => x.state !== 'done');
  ticked = new Set([...ticked].filter(p => secs.some(x => x.path === p)));
  drawTransfer(d.transfer, d.copy, (d.helper || {}).paused);
  if (!seeded) {                        // the tick starts as whatever is queued
    secs.forEach(function (x) { if (x.state === 'queued') ticked.add(x.path); });
    seeded = true;
  }

  $('built').textContent = d.search && d.search.state !== 'current' ? 'Search updating automatically' : 'Search updated ' + (d.archive.imported_ago || 'never');
  window.railFoot(d);

  const bad = (d.conditions || []).filter(function (c) { return c.level === 'bad'; }).length;
  $('nOverview').hidden = !bad; $('nOverview').textContent = bad || '';

  drawTiles(d);
  drawNow(d);
  window.lastState = d; drawHelper(d); $('pgLoad').parentNode.classList.remove('reading');
  brFromDraw();                                       // Bring in's From: a drive plugged in, added or read meanwhile
  drawGaps(d);
  if (wantRoute) route(wantRoute);
  if (pane === 'drive') drawHealth();
  drawDescribeTools(d.helper);
  drawProxies(d.proxies);
  drawProxyTest(d);

  $('repeatRows').innerHTML = (d.repeats || []).map(function (r) {
    const ago = r[2] ? Math.round((Date.now() / 1000 - r[2]) / 60) : null;
    return '<tr><td>' + esc(r[0]) + '</td><td class="muted">' + esc(r[1]) + '</td><td>' +
      (ago === null ? 'not yet' : ago < 1 ? 'just now' : ago < 120 ? ago + ' min ago' : Math.round(ago / 60) + ' h ago') + '</td><td>' +
      (r[3] === 'ok' ? '<span class="ok">✓</span>' : r[3].startsWith('asked') ? '<span class="busy">' + esc(r[3]) + '</span>' : '<span class="bad">' + esc(r[3]) + '</span>') +
      (r[4] ? ' <button class="btn quiet" data-rep="' + esc(r[4][0]) + '">' + esc(r[4][1]) + '</button>' : '') + '</td></tr>';
  }).join('');
  $('repeatRows').querySelectorAll('[data-rep]').forEach(function (b) {
    b.onclick = async function () {
      b.disabled = true; b.textContent = 'Starting…';
      try {
        const r = await (await fetch('helper.php', { method: 'POST', body: new URLSearchParams({ action: b.dataset.rep }) })).json();
        b.textContent = r.error ? 'Did not happen: ' + r.error
          : r.stopped === true ? 'Stopped ✓ Nothing runs ' + WHERE + ' until Start'
          : r.stopped === false ? 'Started ✓ The runner checks in within a minute'
          : '✓ The runner looks within a minute';
        if (r.stopped !== undefined) setTimeout(load, 2500);
      } catch (e) { b.textContent = 'The archive did not answer'; }
    };
  });

  // Cards carry the detail the tiles cannot. Only what is true, in order.
  $('cards').innerHTML = (d.conditions || []).map(function (c, i) {
    if (!c.title) return '';   // a tile on its own (the cache): nothing to say twice
    return '<div class="banner ' + esc(c.level === 'good' ? 'ok' : c.level) + '">' +
      '<div class="txt"><b>' + esc(c.title) + '</b>' + esc(c.body) +
      (c.help ? '<div class="code block">' + esc(c.help) + '</div>' : '') + '</div>' +
      (c.act ? '<button class="btn" data-a="' + i + '">' + esc(c.act[1]) + '</button>' : '') +
      '</div>';
  }).join('');
  $('cards').querySelectorAll('[data-a]').forEach(function (b) {
    b.onclick = function () { act(d.conditions[+b.dataset.a].act[0], b); };
  });

  // Activity: what happened and who did it (activity.php). Same markup in the
  // pane and in the side column, so the two can never tell different stories.
  const ICO = {in: ['↓', 'ok'], out: ['↑', ''], changed: ['•', ''], check: ['✓', 'ok'], problem: ['!', 'bad'], people: ['☺', '']};
  const ev = function (r) {
    const i = ICO[r.kind] || ICO.changed;
    return '<div class="ev" data-k="' + esc(r.kind) + '"><span class="ico ' + i[1] + '">' + i[0] + '</span><div class="t">' +
      (r.who ? '<b>' + esc(r.who) + '</b> · ' : '') + esc(r.text) + '</div>' +
      '<span class="when">' + esc(String(r.at).slice(5, 16)) + '</span></div>';
  };
  const recent = d.recent || [];
  const evs = recent.filter(function (r) { return actKind === 'all' || r.kind === actKind || (actKind === 'changed' && r.kind === 'people'); }).map(ev);
  // what is happening now, in words and how far, first: in Activity and in the column beside every page
  const nowRow = window.happeningRows(d);      // the one list (state.php happening): every lane, as the top bar
  $('events').innerHTML = (actKind === 'all' ? nowRow : '') + (evs.length ? evs.join('') : '<div class="empty">Nothing ' + (actKind === 'all' ? 'yet.' : 'of this kind yet.') + '</div>');
  $('sideLog').innerHTML = nowRow + (recent.length ? recent.slice(0, 12).map(ev).join('') : '<div class="empty">Nothing yet.</div>');
  $('sideNow').textContent = d.runner && d.runner.ok
    ? 'Picking up jobs · checked ' + (d.runner.ago || 'just now')
    : d.runner && d.runner.stopped ? 'Stopped: nothing runs until Start' : 'Not picking up jobs';
  const lg = $('log'), stuck = lg.scrollTop + lg.clientHeight >= lg.scrollHeight - 30;
  lg.textContent = d.log || 'nothing logged yet';
  if (stuck) lg.scrollTop = lg.scrollHeight;
  // Opened: start at the newest, which is at the bottom.
  lg.parentElement.ontoggle = function () { if (this.open) lg.scrollTop = lg.scrollHeight; };

  $('queuenote').textContent = (function () {
    const w = secs.filter(function (x) { return x.state === 'queued' || x.state === 'splitting'; }).length;
    return w ? w + ' on the list. One at a time, in this order — anything you add waits.' : '';
  })();

  const h = d.helper || {};
  // Only when something is wrong: the helper runs by itself now, so a start
  // command here was a leftover. If it has gone quiet, say so and where to fix it.
  quiet = h.label && !h.fresh ? quiet + 1 : 0;        // twice in a row: never a blip while loading
  $('watchhint').innerHTML = quiet >= 2
    ? '<div class="warnline">The helper on <b>' + esc(h.label) + '</b> is not running, so nothing copies. ' +
      '<a href="/setup.php">Setup → 04 Helper</a> shows how to install or start it.</div>'
    : '';

  drawMove(d);
  if (pane === 'transfers' && Date.now() - cpAt > 20000) loadCopy();      // the backup's state, now and then
  else if (cpData) $('cpBring').hidden = !($('cpFrom').value !== ARCH && $('cpTo').value === ARCH) && !secs.length && !lastLanded.length;

  const tq = d.queued || [];
  if (busy && !d.running && !tq.length) busy = null;
  lastQueued = tq; jobsOn([d.running, busy].concat(tq));
  // a drive's page open: what it says is kept to what Rushes now knows (its room, its counts), and counted again
  // when the list of files has changed (0.18.15: it showed yesterday's numbers until the page was opened again)
  if (pane === 'drive' && drv) {
    const y = (d.drives_in || []).find(function (z) { return z.path === drv.path; });
    if (y) ['free', 'total', 'levels', 'auto', 'roles', 'now'].forEach(function (k) { if (y[k] !== undefined) drv[k] = y[k]; });
    const imp = (d.archive || {}).imported;
    if (drvImported !== undefined && imp !== drvImported) loadDrive(true);
    drvImported = imp;
  }     // every button that starts one of these stays grey (head.php)
}

$('anPause').onclick = async function () {
  const b = this, act = descPaused ? 'describe-resume' : 'describe-pause'; b.disabled = true; b.textContent = 'Starting…';
  try {
    const r = await (await fetch('helper.php', { method: 'POST', body: new URLSearchParams({ action: act }) })).json();
    $('anPauseSaid').textContent = r.error ? 'Did not happen: ' + r.error : act === 'describe-pause'
      ? 'Paused ✓ It stops after the file it is on; files already described are kept. Copying carries on.'
      : 'Resumed ✓ It carries on with the next file within a few seconds.';
  } catch (e) { $('anPauseSaid').textContent = 'Could not reach the archive: ' + e.message; }
  $('anPauseSaid').dataset.keep = '1'; setTimeout(function () { delete $('anPauseSaid').dataset.keep; }, 8000);
  b.disabled = false; load();
};

// ── proxy settings: test on one clip, see the stills side by side, choose ──
let ptOpen = false, ptLast = '';        // the log stays as you left it; nothing redrawn that did not change
function drawProxyTest(d) {
  const ps = d.proxy_setting || [720, 4], pt = d.proxy_test;
  const running = d.running === 'proxy-test', asked = (d.queued || []).includes('proxy-test');
  $('ptNow').textContent = ps[0] + 'p · ' + (ps[1] === 'sw' ? 'in software' : ps[1] + ' Mbit/s on ' + CHIP) + (ps.join(' ') === '720 4' ? ' (the default)' : '');
  if (document.activeElement !== $('ptSet')) $('ptSet').value = ps[0] + ' ' + ps[1];   // not while you are choosing
  $('ptGo').dataset.busy = running || asked ? '1' : '';
  $('ptGo').textContent = running ? 'Testing…' : asked ? 'Starting…' : 'Test on a clip…';
  if (!pt && !running && !asked) { $('pxTest').innerHTML = ''; return; }
  const mb = {};                               // "720p at 4Mbit/s: 30 MB a minute" -> {"720-4M": 30}
  ((pt && pt.text) || '').replace(/(\d+)p at (\d+)Mbit\/s: (\d+) MB a minute/g, function (_, h, b, m) { mb[h + '-' + b + 'M'] = m; });
  ((pt && pt.text) || '').replace(/(\d+)p in software: (\d+) MB a minute/g, function (_, h, m) { mb[h + '-sw'] = m; });
  const order = ['original', '720-4M', '720-6M', '1080-4M', '1080-6M', '720-sw', '1080-sw'];
  const have = (pt && pt.stills) || [];
  const tiles = order.filter(function (k) { return have.includes(k + '.jpg'); }).map(function (k) {
    const m = /^(\d+)-(\d)M$/.exec(k) || /^(\d+)-(sw)$/.exec(k), inUse = m && +m[1] === ps[0] && m[2] === String(ps[1]);
    const label = k === 'original' ? 'The original' : m[2] === 'sw' ? m[1] + 'p · software' : m[1] + 'p · ' + m[2] + ' Mbit/s <span class="note">· chip</span>';
    const size = k === 'original' ? 'the camera file' : mb[k] ? mb[k] + ' MB a minute' : '';
    return '<div style="border:1px solid var(--line);border-radius:8px;overflow:hidden' + (inUse ? ';outline:2px solid var(--accent)' : '') + '">' +
      '<a href="../proxy-test/' + k + '.jpg?t=' + pt.at + '" target="_blank" title="Open it full size">' +
      '<img src="../proxy-test/' + k + '.jpg?t=' + pt.at + '" style="display:block;width:100%;aspect-ratio:16/9;object-fit:cover" alt=""></a>' +
      '<div style="padding:8px 10px"><b>' + label + '</b><div class="note">' + esc(size) + '</div>' +
      (m ? (inUse ? '<div class="note" style="margin-top:6px">✓ in use</div>'
                  : '<button class="btn quiet" style="margin-top:6px" data-use="' + m[1] + ' ' + m[2] + '" type="button">Use this</button>') : '') +
      '</div></div>';
  });
  const html = '<div style="margin-top:12px">' +
    (running ? '<p><span class="spin"></span><b>Making the test clips now</b> — a few minutes; the stills appear here when they are done.</p>'
      : asked ? '<p><span class="spin"></span><b>Starting</b> — Rushes starts it within a minute.</p>'
      : '<p><b>Last test</b> · ' + esc(new Date(pt.at * 1000).toLocaleString()) + ' · click a still to see it full size</p>') +
    (tiles.length && !running ? '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px">' + tiles.join('') + '</div>' : '') +
    (pt ? '<details id="ptLog" style="margin-top:8px"' + (ptOpen ? ' open' : '') + '><summary class="note">What Rushes said</summary><pre style="white-space:pre-wrap;margin:8px 0 0;font:12px/1.5 ui-monospace,Menlo,monospace">' +
      esc(pt.text) + '</pre></details>' : '') + '</div>';
  if (html === ptLast) return;              // the same as shown: the page is left alone (no flicker, no closing)
  ptLast = html; $('pxTest').innerHTML = html;
  if ($('ptLog')) $('ptLog').ontoggle = function () { ptOpen = this.open; ptLast = ''; };
  $('pxTest').querySelectorAll('[data-use]').forEach(function (b) {
    b.onclick = function () { b.disabled = true; b.textContent = 'Saving…'; useSetting(b.dataset.use); };
  });
}
async function useSetting(v) {
  v = v.split(' ');
  try {
    const j = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'proxy-setting', height: v[0], mbits: v[1] }) })).json();
    $('ptSaid').textContent = j.error ? 'Did not happen: ' + j.error
      : 'Saved ✓ Previews made from now on are ' + v[0] + 'p at ' + v[1] + ' Mbit/s. The ones already made stay as they are.';
  } catch (e) { $('ptSaid').textContent = 'Could not reach the archive: ' + e.message; }
  load();
}
$('ptSave').onclick = function () { this.disabled = true; this.textContent = 'Saving…'; const b = this;
  useSetting($('ptSet').value).then(function () { b.disabled = false; b.textContent = 'Use this setting'; }); };
$('ptGo').onclick = function (e) { e.preventDefault(); if (this.dataset.busy) return; $('ptPick').value = ''; $('ptPick').click(); };
$('ptPick').onchange = async function () {
  const f = (this.files || [])[0], said = $('ptSaid');
  if (!f) return;
  said.textContent = 'Finding “' + f.name + '” in the archive… (only its name and size are read)';
  try {
    const r = await (await fetch('analyze.php?' + new URLSearchParams({ file: f.name, size: f.size }))).json();
    const rel = (r.files || [])[0];
    if (!rel) { said.textContent = '“' + f.name + '” is not in the archive (or search has not seen it yet). Pick a clip from the VIDEO share.'; return; }
    if (/[^\p{L}\p{N} _.\/&(),+-]/u.test(rel)) { said.textContent = 'Its name or folder has a character Rushes\' jobs cannot take (' + rel + '). Pick another clip.'; return; }
    const j = await (await fetch('../run.php', { method: 'POST', body: new URLSearchParams({ action: 'proxy-test', query: rel }) })).json();
    said.textContent = j.error ? 'Did not happen: ' + j.error : '✓ Testing with ' + rel + ' — the stills appear below in a few minutes.';
  } catch (e) { said.textContent = 'Could not reach the archive: ' + e.message; }
  load();
};

// ── describing footage ─────────────────────────────────────────────────────
// Asks, and says what happened; the helper does the work and the live box shows it.
function tcode(v) { v = Math.floor(v || 0); return Math.floor(v / 60) + ':' + String(v % 60).padStart(2, '0'); }
function drawProxies(p) {
  const el = $('pxState');
  $('pxStop').hidden = !(p && ((p.state === 'building' && p.running) || p.state === 'planning'));   // Stop, only while something runs
  if (!p) { el.textContent = ''; return; }        // the folder list says it
  const n = function (x) { return (+x || 0).toLocaleString(); };
  const size = function (gb) { gb = +gb || 0; return gb >= 1000 ? (gb / 1024).toFixed(1) + ' TB' : gb + ' GB'; };
  const when = p.ago == null ? '' : ' <span class="note">(' + (p.ago < 90 ? 'just now' : Math.round(p.ago / 60) + ' min ago') + ')</span>';
  // Asked, not started: the runner looks at its list once a minute.
  if (p.asked) { el.innerHTML = ''; return; }     // the list above says it, once
  el.innerHTML = p.state === 'planning'
      ? '<span class="spin"></span> <b>Planning' + (p.only ? ' ' + esc(p.only) : ' the whole archive') + '</b> · ' + esc(p.step || '') +
        (p.videos ? ' · ' + n(p.seen) + ' of ' + n(p.videos) + ' videos' : '')
    : p.state === 'no-folder'
      ? '<span class="warnline" style="display:block">Rushes found no folder “' + esc(p.only) + '”.</span>'
    : p.state === 'no-ffmpeg'
      ? '<span class="warnline" style="display:block">This machine has no ffmpeg, the tool that makes video, so it cannot make previews yet.</span>'
    : p.state === 'planned'
      ? (p.only ? '<b>' + esc(p.only) + '</b>: ' : 'Whole archive: ') +
        '<b>' + n(p.videos) + ' videos</b> · ' + n(p.have) + ' already have a preview · <b>' + n(p.missing) + ' to make</b>' +
        (+p.missing ? ', about ' + size(p.source_gb) + ' to read' : '') + ' · ' +
        (p.hw === '1' ? 'on ' + CHIP + ', fast' : 'in software, which is slower') + when +
        (p.hw !== '1' && p.hw_why ? '<br><span class="note">Why not ' + CHIP + ': ' + esc(p.hw_why) + '.' +
          (p.cpu ? ' Processor: ' + esc(p.cpu) + '.' : '') + '</span>' : '')
    : p.state === 'building' && p.running
      ? '<b>Making previews</b>' + (p.only ? ' for ' + esc(p.only) : '') + ' · ' + n(p.done) + ' of ' + n(p.total) + ' · ' + n(p.ok) + ' made' +
        (p.hw === '1' ? ' (' + n(p.chip) + ' on ' + CHIP + (+p.mixed ? ', ' + n(p.mixed) + ' read by the processor' : '') + (+p.soft ? ', ' + n(p.soft) + ' in software' : '') + ')' : ' in software') +
        (+p.asis ? ' · ' + n(p.asis) + ' played as they are' : '') + ' · ' + n(p.failed) + ' failed · ' +
        n(p.later) + ' left for later (still arriving)<br>now: ' + esc(p.file || '')
    : p.state === 'building'
      ? '<span class="warnline" style="display:block">The preview build stopped without finishing (the machine restarted?) at ' +
        n(p.done) + ' of ' + n(p.total) + '. Start now (in the list above) carries on; finished ones are kept.</span>'
    : p.state === 'stopped'
      ? 'Stopped from Manage at ' + n(p.done) + ' of ' + n(p.total) + ' · ' + n(p.ok) + ' made. Start now (in the list above) carries on from there.'
    : p.state === 'done'
      ? '✓ Finished · ' + n(p.ok - (+p.asis || 0)) + ' made' + (+p.asis ? ' · ' + n(p.asis) + ' light enough to play as they are (no copy needed)' : '') + (+p.failed ? ' · ' + n(p.failed) + ' could not be made (each is listed under its folder, with the reason)' : '') + (+p.later ? ' · ' + n(p.later) + ' were still being copied: tried again by themselves in two hours' : '')
    : esc(p.state || '');
  const w = el.querySelector('.warnline'); pxWarn = w ? w.textContent : '';      // under Details nobody would see it: it goes in the amber strip
}
let pxWarn = '';
// Stop proxies: a runner job, asked twice on the button.
document.querySelectorAll('[data-px]').forEach(function (b) {
  b.onclick = async function () {
    const what = b.dataset.px;
    if (what === 'proxy-stop' && !(await window.askFirst({ title: 'Stop making previews?', body: 'The one being made is thrown away; everything finished is kept.', go: 'Stop previews' }))) return;
    const was = what === 'proxy-stop' ? 'Stop previews' : b.textContent; b.disabled = true; b.textContent = 'Starting…';
    try {
      const j = await (await fetch('../run.php', { method: 'POST',
        body: new URLSearchParams({ action: what, query: '' }) })).json();
      b.textContent = j.error ? 'Did not happen: ' + j.error : 'Started ✓';
      if (!j.error) $('pxState').innerHTML = '<span class="spin"></span> Starting — Rushes starts it within a minute.';
    } catch (e) { b.textContent = 'Could not reach the archive'; }
    setTimeout(function () { b.textContent = was; b.disabled = false; load(); }, 3000);
  };
});
let descPaused = false;                // for the list, which says "paused" instead of "queued"
function drawDescribeTools(h) {
  descPaused = !!(h && h.describe_paused);
  // Always there: it is a switch Rushes keeps, so it works even while the helper is
  // away (it sees it when it is back).
  $('anPause').hidden = true;                     // the main switch, in the card, starts and pauses it
  const an = (h && h.analysis) || {}, d = (h && h.describe) || {};
  // a test's row: its button, and under it what it is doing or found (said only under the test it is about)
  const testRow = function (act, name, label, about) {
    const mine = (d.test || 'the fingerprint test') === name;
    return '<div class="airow" style="align-items:flex-start">' + ask(act, mine && d.phase === 'measuring' ? 'Measuring…' : label, true) +
      '<div class="t">' + (mine && d.phase === 'measured' ? '<span class="ok">' + esc(d.note) + '</span>'
        : mine && d.phase === 'measure-failed' ? '<span class="bad">' + esc(d.note) + '</span>'
        : '<small>' + about + '</small>') + '</div></div>';
  };
  const steps = function () {        // Install the AI, step by step: each a ✓, the one under way turning
    return (d.done ? d.done.split(' | ').map(function (x) { return '<div class="ok">✓ ' + esc(x) + '</div>'; }).join('') : '') +
      (d.note ? '<div><span class="spin"></span>' + esc(d.note) + '</div>' : '');
  };
  const ask = function (act, label, quiet) {
    return '<button class="btn' + (quiet ? ' quiet' : '') + '" type="button" data-an="' + act + '">' + label + '</button>';
  };
  $('anTools').innerHTML = !h || !h.label ? 'No helper is set up yet (Setup → 04 Helper).'
    : d.phase === 'installing' ? '<b>Installing the AI on ' + esc(h.label) + '</b>' + steps()
    : !an.model ? 'The helper on <b>' + esc(h.label) + '</b> has not said yet whether it can describe footage.'
    // Ready: one main switch (describing on, or paused) with what it is doing now; the schedule a small switch below
    // Ready: whether it is on (its switch is on Overview, with every other one) and what it is doing now; the schedule here
    : an.ready ? '<div class="aimain">' +
        '<span class="dot' + (descPaused ? ' off' : ' ok') + '" style="width:10px;height:10px;border-radius:50%;flex:none;background:var(--' + (descPaused ? 'warn' : 'ok') + ')"></span>' +
        '<div class="t"><b>' + (descPaused ? 'Paused' : 'Describing') + '</b><small>' + esc(
          descPaused ? 'Nothing more is described until it is switched on again, on Overview. What is done is kept; copying carries on.'
          : d.phase === 'analysing' ? 'Now: ' + (d.label || d.source || '') + (d.of ? ' · ' + d.n + ' of ' + d.of : '') + ' — switching off stops after the file it is on'
          : d.phase === 'measuring' ? (d.test ? d.test.charAt(0).toUpperCase() + d.test.slice(1) : 'The fingerprint test') + ' is running: ' + (d.note || '') + ' — describing carries on after it'
          : d.note ? d.note.charAt(0).toUpperCase() + d.note.slice(1)
          : 'On: folders on the list below are described as soon as their previews are made') + '</small></div>' +
        '<a class="btn quiet" href="#overview" data-go-overview title="Describing is turned on and off on Overview">Go to Overview</a>' +
        '<span class="ok" style="white-space:nowrap">✓ AI ready<span class="infotip" tabindex="0" data-tip="' + esc('On ' + h.label + '. Vision model ' + an.model + ', speech ' +
          (an.speech ? an.speech.split('/').pop() : 'off') + '. Both run on that Mac itself; nothing is sent anywhere.') + '">i</span></span></div>' +
      '<div class="airow"><button class="sw' + (h.describe_night ? ' on' : '') + '" role="switch" aria-checked="' + !!h.describe_night +
          '" aria-label="Only at night" data-an="' + (h.describe_night ? 'describe-anytime' : 'describe-night') + '"></button>' +
        '<div class="t">Only at night<small>' + (h.describe_night ? '10 pm to 7 am: the Mac is free during the day'
          : 'Off: any time there is something to describe') + '</small></div></div>' +
      '<details id="anAdv"' + (advOpen || d.phase === 'measuring' || d.phase === 'measured' || d.phase === 'measure-failed' ? ' open' : '') + '><summary class="note" style="cursor:pointer;padding:8px 0 2px">Advanced: two tests of this Mac</summary>' +
      testRow('fp-measure', 'the fingerprint test', 'Test fingerprints',
        'How fast this Mac turns stills into fingerprints, and how many piles the long takes make, on up to 500 stills already described. Describing steps aside for it, then carries on; nothing is changed. The result stays in Activity.') +
      testRow('ways-measure', 'the describing test', 'Compare descriptions',
        'About 10 clips already described (short ones and long takes), described three ways and timed: as now (pictures from the original, plus the composition), with pictures from the preview, and from the preview with a shorter answer. About 10 to 60 minutes; describing steps aside, then carries on. Pause stops the test (press it again after). The descriptions go side by side in _rushes/tests on the archive, to judge by eye; nothing described is changed.') +
      '</details>'
    : an.nochip ? 'Describing needs a Mac with an Apple chip; <b>' + esc(h.label) + '</b> has an Intel one.'
    : (d.phase === 'install-failed' ? '<span class="warnline" style="display:block">The AI was not installed: ' + esc(d.note) + '</span>' : '') +
      '<div style="margin-top:6px">The AI that describes footage is not on <b>' + esc(h.label) + '</b> yet.' +
      '<span class="infotip" tabindex="0" data-tip="A vision model that says what each shot shows (and a speech model for what is said, kept off for now). About 8 GB, downloaded once, and run on that Mac itself: nothing is sent anywhere.">i</span></div>' +
      '<div style="margin-top:10px">' + ask('ai-install', d.phase === 'install-failed' ? 'Try again' : 'Install the AI (about 8 GB)') + '</div>';
  if ($('anAdv')) $('anAdv').ontoggle = function () { advOpen = this.open; };
  $('anTools').querySelectorAll('[data-an]').forEach(function (b) {
    b.onclick = async function () {
      const act = b.dataset.an; b.disabled = true;
      if (b.classList.contains('sw')) b.classList.toggle('on'); else b.textContent = 'Starting…';     // a switch moves at once
      try {
        const r = await (await fetch('helper.php', { method: 'POST', body: new URLSearchParams({ action: act }) })).json();
        $('anPauseSaid').textContent = r.error ? 'Did not happen: ' + r.error
          : act === 'ai-install' ? '✓ The helper starts within a minute; each step shows here.'
          : act === 'fp-measure' || act === 'ways-measure' ? '✓ The helper starts the test within a minute (after the file it is on); its progress shows here.'
          : act === 'describe-night' ? 'Only at night ✓ Describing waits for 10 pm, and stops at 7 am.'
          : act === 'describe-anytime' ? 'Any time ✓ Describing carries on whenever there is something to describe.'
          : act === 'describe-pause' ? 'Paused ✓ It stops after the file it is on; what is done is kept. Copying carries on.'
          : 'On ✓ It carries on with the next file within a few seconds.';
      } catch (e) { $('anPauseSaid').textContent = 'Could not reach the archive: ' + e.message; }
      $('anPauseSaid').dataset.keep = '1'; setTimeout(function () { delete $('anPauseSaid').dataset.keep; }, 8000);
      load();                                        // the card again, as the helper now has it
    };
  });
}
async function loadAnalysis() {
  try {
    const a = await (await fetch('analyze.php?t=' + Date.now())).json();
    const st = a.stats || {};
    $('anTiles').innerHTML = [[st.files, 'files described'], [st.shots, 'shots'], st.speech_on ? [st.speech, 'lines of speech'] : ['off', 'speech (what is said) is not written down'],
                              [st.failed, 'shots it could not read']].map(function (t) {
      return '<div class="tile"><div class="big">' + (typeof t[0] === 'string' ? t[0] : (t[0] || 0).toLocaleString()) + '</div><div class="sub">' + t[1] + '</div></div>'; }).join('');
    $('anLatest').innerHTML = (a.latest || []).length ? a.latest.map(function (m) {
      const speech = m.kind === 'speech';
      const ons = (m.on_screen ? m.on_screen.split(' · ').map(function (t) { return '<span class="txt">' + esc(t) + '</span>'; }) : [])
        .concat(m.themes ? m.themes.split(' · ').map(function (t) { return '<span>' + esc(t) + '</span>'; }) : []);
      return '<div class="mo">' + (speech ? '<div class="said">“ ”</div>'
          : '<img loading="lazy" alt="" src="thumb.php?fp=' + encodeURIComponent(m.fp) + '&shot=' + m.shot + '">') +
        '<div class="b"><div class="tc">' + tcode(m.start_s) + ' → ' + tcode(m.end_s) +
        (speech ? ' · said' + (m.language ? ' (' + esc(m.language) + ')' : '') : ' · ' + esc(m.shot_size || '') + (m.people ? ' · people: ' + esc(m.people) : '') +
        (m.light ? ' · ' + esc(m.light) : '')) + '</div>' +
        (speech ? '“' + esc(m.what) + '”' : esc(m.what)) +
        (ons.length ? '<div class="ons">' + ons.join('') + '</div>' : '') +
        (m.tags ? '<small>' + esc(m.tags) + '</small>' : '') +
        '<small title="' + esc(m.path) + '">' + esc(m.path.split('/').pop()) + '</small></div></div>';
    }).join('') : '<div class="note">Nothing described yet.</div>';
    drawPrepare(a.table, a);
  } catch (e) { $('prepTable').textContent = 'Could not read the list: ' + e.message; }
}
// ── Add folder (0.18.29): one window, in place of quick buttons, a chooser and a box to type in. The folders come
// from the search catalogue (instant: the share is never read), each with its videos and where it stands.
// ponytail: as deep as the list offers (three folders into the archive, two into a drive); deeper is typed in Find
let prepTree = [], adAt = '', adDone = {}, listKey = null, lastPrep = [[], {}], needsOpen = false;
const upOf = function (p) { const i = p.lastIndexOf('/'); return i <= 0 ? '' : p.slice(0, i); };
const lastOf = function (p) { return p.split('/').pop(); };
// The archive's folders on the list or not, from its top: a folder partly on it (VIDEOS, when some departments are)
// is looked into; a year inside a folder that is not on it is never named by itself.
function prepSplit(tree) {
  const off = [], on = [], arch = tree.filter(function (x) { return x.folder[0] !== '/'; });
  (function walk(p) { arch.filter(function (x) { return upOf(x.folder) === p; }).forEach(function (x) { if (x.on === 'part') walk(x.folder); else (x.on ? on : off).push(x); }); })('');
  return { off: off, on: on };
}
async function prepFolders() {
  try { prepTree = (await (await fetch('analyze.php?folders=1')).json()).folders || []; } catch (e) { return; }     // the ones shown before stay
  drawNeeds(); if ($('adDlg').open) drawAdd();
}
function drawAdd() {
  const n = function (x) { return (+x || 0).toLocaleString(); }, has = {}; prepTree.forEach(function (x) { has[x.folder] = x; });
  const inside = {}; prepTree.forEach(function (x) { inside[upOf(x.folder)] = 1; });
  const state = function (f) {                   // as the list below has it
    const r = lastPrep[0].filter(function (r) { return f === r.folder || f.indexOf(r.folder + '/') === 0; })[0];
    return !r ? '<span class="dim">On the list</span>' : r.proxies.step === 'making' || r.describe.step === 'describing' ? '<span class="busy">Now</span>'
      : prepDone(r) ? '<span class="ok">✓ Done</span>' : '<span class="dim">Waiting</span>';
  };
  const row = function (x, whole) {
    const nm = whole ? x.folder : lastOf(x.folder);
    return '<div class="ad-row">' + (inside[x.folder] ? '<button class="lnk" type="button" data-go="' + esc(x.folder) + '" title="Open ' + esc(x.folder) + '">▸ ' + esc(nm) + '</button>' : '<span title="' + esc(x.folder) + '">' + esc(nm) + '</span>') +
      '<span class="dim">' + (x.videos == null ? '' : n(x.videos) + ' video' + (+x.videos === 1 ? '' : 's')) + '</span><span>' +
      (adDone[x.folder] ? '<span class="ok">✓ Added</span>' : x.on === 'yes' ? state(x.folder) : '<button class="btn sm" type="button" data-add="' + esc(x.folder) + '">Add</button>') + '</span></div>';
  };
  const part = function (title, l, whole) { return l.length ? '<h4>' + title + '</h4>' + l.map(function (x) { return row(x, whole); }).join('') : ''; };
  const q = $('adFind').value.trim().replace(/\/+$/, ''), ql = q.toLowerCase(); let html;
  if (q) {
    const hit = prepTree.filter(function (x) { return (q.indexOf('/') < 0 ? lastOf(x.folder) : x.folder).toLowerCase().indexOf(ql) >= 0; });
    html = part(hit.length > 80 ? 'The first 80 of ' + n(hit.length) + ': type more of the name' : 'Found', hit.slice(0, 80), true) ||
      (q.indexOf('/') >= 0 ? part('Not in Search yet, or deeper than this list goes', [{ folder: q, on: '' }], true) : '<p class="note">No folder with videos has “' + esc(q) + '” in its name.</p>');
  } else if (adAt) {
    const crumbs = []; for (let p = adAt; p && has[p]; p = upOf(p)) crumbs.unshift(p);
    html = '<h4><button class="lnk" type="button" data-go="">All folders</button>' + crumbs.map(function (p, i) { return ' / ' + (i === crumbs.length - 1 ? esc(lastOf(p)) : '<button class="lnk" type="button" data-go="' + esc(p) + '">' + esc(lastOf(p)) + '</button>'); }).join('') + '</h4>' +
      (prepTree.filter(function (x) { return upOf(x.folder) === adAt; }).map(function (x) { return row(x); }).join('') || '<p class="note">No folders with videos inside this one.</p>');
  } else {
    // added a moment ago: it stays where it was pressed, saying so, until the window is opened again
    const s = prepSplit(prepTree.map(function (x) { return adDone[x.folder] ? Object.assign({}, x, { on: '' }) : x; }));
    html = part('Not on the list', s.off) + part('Already on the list', s.on) +
      part('On other drives', prepTree.filter(function (x) { return x.folder[0] === '/' && !has[upOf(x.folder)]; }), true) || '<p class="note">No folders with videos in Search yet.</p>';
  }
  $('adList').innerHTML = html;
  $('adList').querySelectorAll('[data-go]').forEach(function (b) { b.onclick = function () { adAt = b.dataset.go; $('adFind').value = ''; drawAdd(); $('adList').scrollTop = 0; }; });
  $('adList').querySelectorAll('[data-add]').forEach(function (b) { b.onclick = function () { addFolder(b.dataset.add, b); }; });
}
async function addFolder(f, b) {
  b.disabled = true; b.textContent = 'Adding…'; let bad = '';
  try {
    const r = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: 'prepare', path: f }) })).json();
    bad = r.error || '';
  } catch (e) { bad = 'Could not reach the archive: ' + e.message; }
  if (bad) { b.disabled = false; b.textContent = 'Add'; $('adSaid').textContent = $('prepSaid').textContent = 'Not added: ' + bad; return; }
  adDone[f] = 1; $('adSaid').textContent = ''; $('prepSaid').textContent = '✓ Added ' + f + ': it is at the end of the list';
  if ($('adDlg').open) drawAdd(); loadAnalysis(); prepFolders();
}
function openAdd() { adAt = ''; adDone = {}; $('adFind').value = ''; $('adSaid').textContent = ''; $('adDlg').showModal(); drawAdd(); prepFolders(); }
$('prepChoose').onclick = openAdd;
$('adClose').onclick = function () { $('adDlg').close(); };
$('adDlg').onclick = function (e) { if (e.target === this) this.close(); };
$('adFind').oninput = drawAdd;
const gb = function (b) { b = +b || 0; return b >= 1e12 ? (b / 1e12).toFixed(1) + ' TB' : Math.round(b / 1e9) + ' GB'; };

// ── what is going on, and what needs you (0.18.29) ──────────────────────────────────────────────────────
// a folder with nothing left to do: every video plays or is said not to, and what is in it is described
const prepDone = function (r) { return ['done', 'skipped', 'away'].includes(r.proxies.step) && r.describe.step === 'done' && !(r.proxies.step === 'done' && prepRowShort(r)); };
// when it is done, as a day; and how long, roughly: a long job is not known to the minute
function byDay(secs) {
  const now = new Date(), end = new Date(now.getTime() + secs * 1000);
  const days = Math.round((new Date(end).setHours(0, 0, 0, 0) - new Date(now).setHours(0, 0, 0, 0)) / 864e5);
  return secs < 3600 ? 'in about ' + Math.max(1, Math.round(secs / 60)) + ' min' : days === 0 ? 'today, around ' + end.toLocaleTimeString([], { hour: 'numeric' })
    : days === 1 ? 'tomorrow' : 'around ' + end.toLocaleDateString([], days < 7 ? { weekday: 'long' } : { month: 'long', day: 'numeric' });
}
function roughly(secs) {
  const u = secs < 3570 ? [60, 'min'] : secs < 84600 ? [3600, 'hour'] : [86400, 'day'], k = Math.max(1, Math.round(secs / u[0]));
  return '~ ' + k + ' ' + u[1] + (k > 1 && u[1] !== 'min' ? 's' : '');
}
// Previews there are, of all the folder's videos. While they are being made the count made before the run is added:
// "141 of 3,714" read as 4% on a folder that had 8,000 of its 11,909 already.
function prepHave(r) {
  const p = r.plan || {}, P = r.proxies, v = +p.videos || 0;
  return P.step === 'making' ? Math.min(v, Math.max(+p.have || 0, v - P.total - (+p.fails || 0) + P.done)) : +p.have || 0;
}
function drawTop(rows, a) {
  const n = function (x) { return (+x || 0).toLocaleString(); }, why = a.why || {};
  const px = rows.filter(function (r) { return r.proxies.step === 'making'; })[0], ds = rows.filter(function (r) { return r.describe.step === 'describing'; })[0];
  const left = rows.filter(function (r) { return !prepDone(r); });
  const next = left.filter(function (r) { return !r.goal && !['away', 'unplugged', 'gone', 'no-room', 'no-ffmpeg'].includes(r.proxies.step) && r.describe.step !== 'blocked'; })[0];
  const r = px || ds || next; let name, say, start = false;
  if (px) {
    name = lastOf(px.folder);
    say = (px.left_how === 'measured' ? 'Previews ready ' + byDay(px.left) + ', then the AI describes them' : 'Making previews, then the AI describes them')
      + (ds && ds !== px ? '. Meanwhile it describes ' + lastOf(ds.folder) : '');
  } else if (ds) { name = lastOf(ds.folder); say = 'The AI is describing it'; }
  else if (next) {
    name = lastOf(next.folder); const w = ['queued', 'next'].includes(next.describe.step);
    say = w ? (descPaused ? 'Describing is paused: it is turned on again on Overview' : 'The AI describes it next')
      : ['asked', 'starting'].includes(why.state) ? 'Starts within a minute' : next.proxies.step === 'stopped' ? 'Stopped. What is made is kept' : 'Not started yet';
    start = !w && !['asked', 'starting'].includes(why.state) && ['waiting', 'stopped'].includes(next.proxies.step);
  } else if (!rows.length) { name = 'Nothing on the list yet'; say = 'Add a folder: Rushes makes a preview of each video, then the AI describes it'; }
  else if (left.length) { name = 'Nothing is running'; say = n(left.length) + (left.length === 1 ? ' folder is' : ' folders are') + ' not finished: the list says what each one waits for'; }
  else { name = '✓ Everything on the list is described'; say = 'New videos in these folders are picked up by themselves'; }
  $('nwName').textContent = name; $('nwSay').textContent = say; $('nwStart').hidden = !start; $('nwStart').dataset.f = start ? next.folder : '';
  const bar = function (t, x, of, words, off) { return '<div class="nw-bar' + (off ? ' off' : '') + '"><span>' + t + '</span><i><b style="width:' + (of ? Math.max(0, Math.min(100, 100 * x / of)) : 0) + '%"></b></i><em>' + words + '</em></div>'; };
  if (!r) { $('nwBars').innerHTML = ''; }
  else {
    const p = r.plan || {}, D = r.describe, have = prepHave(r);
    $('nwBars').innerHTML = (r.proxies.step === 'skipped' || !+p.videos ? bar('1. Previews', 0, 0, 'not needed', true) : bar('1. Previews', have, p.videos, n(have) + ' of ' + n(p.videos))) +
      (D.step === 'describing' ? bar('2. Descriptions', D.n, D.of, D.of ? n(D.n) + ' of ' + n(D.of) : 'starting') : bar('2. Descriptions', 0, 0, ['queued', 'next'].includes(D.step) ? (descPaused ? 'paused' : 'next') : 'after previews', true));
  }
}
// What a person has to look at or decide, over the whole list: one line for each kind, in words, with its button.
// What Rushes does by itself (videos not made yet, asked again later) is on the folder's own line, not here.
function prepNeeds(rows, a, off) {
  const n = function (x) { return (+x || 0).toLocaleString(); }, L = [];
  const add = function (of, words, btn, act, title) { if (of.length) L.push({ of: of.map(function (r) { return r.folder; }), words: words, btn: btn, act: act, title: title || '' }); };
  const fold = function (l) { return l.length === 1 ? lastOf(l[0].folder) : n(l.length) + ' folders'; };
  const by = function (f) { return rows.filter(f); }, sum = function (l, f) { return l.reduce(function (t, r) { return t + f(r); }, 0); };
  if (pxWarn) L.push({ of: [], words: pxWarn });
  if ((a.why || {}).state === 'stuck') L.push({ of: [], words: a.why.text });
  const nf = function (r) { return +(r.plan && r.plan.fails) || (r.failures || []).length; };
  const stuck = by(function (r) { return r.goal && r.goal.state === 'stuck'; });
  add(stuck, fold(stuck) + (stuck.length === 1 ? ' was' : ' were') + ' left unfinished after a week of tries', 'Try again', 'retry');
  const room = by(function (r) { return r.proxies.step === 'no-room'; }); add(room, 'Not enough room on the archive for the previews of ' + fold(room), 'See why', 'open');
  const mpeg = by(function (r) { return r.proxies.step === 'no-ffmpeg'; }); if (!pxWarn) add(mpeg, 'This machine cannot make previews: ffmpeg is missing', 'See why', 'open');
  const stop = by(function (r) { return r.proxies.step === 'stopped'; }); add(stop, 'Previews were stopped part-way in ' + fold(stop), 'Try again', 'retry');
  const gone = by(function (r) { return r.proxies.step === 'gone' || r.describe.step === 'gone'; }); add(gone, fold(gone) + (gone.length === 1 ? ' is' : ' are') + ' not where ' + (gone.length === 1 ? 'it was' : 'they were'), 'See which', 'open');
  const block = by(function (r) { return r.describe.step === 'blocked'; }); add(block, 'Describing cannot go on in ' + fold(block), 'See why', 'open');
  const mac = by(function (r) { return a.helper_fresh === false && ['queued', 'next', 'describing'].includes(r.describe.step); }); if (mac.length) L.push({ of: [], words: 'The helper Mac is off or asleep, so describing waits' });
  const bad = by(nf); add(bad, n(sum(bad, nf)) + ' preview' + (sum(bad, nf) === 1 ? '' : 's') + ' could not be made, in ' + fold(bad), 'See which', 'fails', 'Mostly files that do not open: broken, or never finished copying');
  const mute = by(function (r) { return r.describe.note && /could not|speech failed/.test(r.describe.note); }); add(mute, 'Some files could not be described, in ' + fold(mute), 'See which', 'open');
  const read = by(function (r) { return r.read && ['stuck', 'failed'].includes(r.read.state); }); add(read, fold(read) + ' could not be read on the disk', 'See why', 'open');
  const lost = by(function (r) { return r.read && r.read.at && +r.read.missing; }); add(lost, 'Files missing since the check before: ' + n(sum(lost, function (r) { return +r.read.missing; })) + ', in ' + fold(lost), 'See which', 'open');
  const oldN = function (r) { return r.describe.step === 'done' ? +((/(\d+) described with an older version/.exec(r.describe.note || '') || [])[1] || 0) : 0; };
  const old = by(oldN); add(old, n(sum(old, oldN)) + ' file' + (sum(old, oldN) === 1 ? ' has' : 's have') + ' an older description, in ' + fold(old), 'Describe again', 'again', 'Only those, each folder in its place on the list; the rest are kept. It can take hours');
  if (off.length) L.push({ of: off.map(function (x) { return x.folder; }), btn: off.length === 1 ? 'Add' : 'Choose', act: off.length === 1 ? 'add' : 'choose', later: true,
    words: off.length > 3 ? n(off.length) + ' folders are not on the list' : off.map(function (x) { return lastOf(x.folder); }).join(' and ') + (off.length === 1 ? ' is' : ' are') + ' not on the list' });
  return L;
}
function drawNeeds() {
  const L = prepNeeds(lastPrep[0], lastPrep[1], prepSplit(prepTree).off.filter(function (x) { return !x.later; })), el = $('nwNeed');
  el.hidden = !L.length;
  el.innerHTML = !L.length ? '' : '<div class="top"><span><b>' + (L.length === 1 ? '1 thing needs you' : L.length + ' things need you') + '</b></span><button class="btn quiet sm" type="button" id="nwShow" aria-expanded="' + needsOpen + '">' + (needsOpen ? 'Hide' : 'Show') + '</button></div>' +
    (needsOpen ? L.map(function (x, i) { return '<div><span title="' + esc(x.title || x.of.join('\n')) + '">' + esc(x.words) + '</span>' +
      (x.later ? '<button class="btn quiet sm" type="button" data-later="' + i + '" title="Said again in a month">Not now</button>' : '') +
      (x.btn ? '<button class="btn quiet sm" type="button" data-need="' + i + '">' + x.btn + '</button>' : '') + '</div>'; }).join('') : '');
  if (!L.length) return;
  $('nwShow').onclick = function () { needsOpen = !needsOpen; drawNeeds(); };
  el.querySelectorAll('[data-need]').forEach(function (b) { b.onclick = function () { needAct(L[b.dataset.need], b); }; });
  el.querySelectorAll('[data-later]').forEach(function (b) { b.onclick = function () { needPost(L[b.dataset.later].of, 'notnow', b, 'Not now ✓ Said again in a month'); }; });
}
async function needPost(folders, action, b, said) {
  b.disabled = true; b.textContent = 'Working…'; let bad = '';
  for (const f of folders) try {
    const r = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: action, path: f }) })).json(); bad = r.error || bad;
  } catch (e) { bad = 'Could not reach the archive: ' + e.message; }
  $('prepSaid').textContent = bad ? 'Did not happen: ' + bad : said;
  await loadAnalysis(); prepFolders();
}
function needAct(x, b) {
  if (x.act === 'choose') return openAdd();
  if (x.act === 'add') return addFolder(x.of[0], b);
  if (x.act === 'retry') return needPost(x.of, 'retry', b, 'Trying again ✓ Only what is missing');
  if (x.act === 'again') return needPost(x.of, 'again', b, 'Describing again ✓ Only the files with an older description');
  x.of.forEach(function (f) { openRow[f] = true; if (x.act === 'fails') openFails[f] = true; });
  if (lastPrep[0].some(function (r) { return x.of.includes(r.folder) && prepDone(r); })) doneOpen = true;
  drawPrepare(lastPrep[0], lastPrep[1]);
  const at = Array.from($('prepTable').querySelectorAll('tr.sum')).filter(function (t) { return x.of.includes(t.dataset.f); })[0]; if (at) at.scrollIntoView({ block: 'center' });
}
$('nwStart').onclick = function () { listAct('start', this.dataset.f, this).then(function () { $('nwStart').disabled = false; }); };
prepFolders();

// The list's buttons: each asks once more on the button itself, then acts.
let openFails = {}, openChg = {}, advOpen = false, doneOpen = false, menuOpen = '', openRow = {};
async function listAct(action, folder, b, sure) {
  const key = action + '|' + folder;
  b.disabled = true;
  try {
    const r = await (await fetch('analyze.php', { method: 'POST', body: new URLSearchParams({ action: action, path: folder }) })).json();
    $('prepSaid').textContent = r.error ? 'Did not happen: ' + r.error
      : action === 'nopreview' ? '✓ ' + folder + ' is described without previews, from its originals' + (r.error ? '' : ' — any previews being made for it stop within a minute (the finished ones are used), and describing takes it in its turn.')
      : action === 'withpreview' ? '✓ ' + folder + ' gets its previews first again, then describing.'
      : action === 'again' ? '✓ ' + folder + ' is described again in its place on the list: only the files described with an older version: each gets its composition (from the stills already saved, quick), and files described before moments inside long takes are described again whole; the rest are kept.'
      : action === 'first' ? 'Starting ✓ ' + folder + ' is first. ' + (r.stopped ? 'The previews of ' + r.stopped + ' stop now (the ones finished are kept) and carry on by themselves once these are made. ' : '') +
          (r.nopreview ? 'It needs no previews: describing' : 'Its previews start within a minute; then describing') + ' steps aside for it between two files, and goes back to where it was after.'
      : {forget: 'Taken off the list ✓ ' + folder + ' — nothing was deleted: its previews and descriptions stay.',
         up: 'Moved up ✓ ' + folder, down: 'Moved down ✓ ' + folder,
         retry: 'Trying again ✓ ' + folder + ' — in its place in the list, only what is missing: previews not made, files not described.',
         start: '✓ Rushes starts the previews for ' + folder + ' at its next turn, within a minute.',
         remake: '✓ Within a minute Rushes throws away the previews of ' + folder + ' and makes them again with the setting in use. The footage is not touched.'}[action];
  } catch (e) { $('prepSaid').textContent = 'Could not reach the archive: ' + e.message; }
  return loadAnalysis();           // a folder gone from the list is offered again: drawPrepare sees the list changed
}
const hm = function (secs) {
  secs = Math.max(60, +secs || 0); const h = Math.floor(secs / 3600), m = Math.round(secs % 3600 / 60);
  return h ? h + ' h' + (m ? ' ' + m + ' min' : '') : m + ' min';
};
function drawPrepare(rows, a) {
  const n = function (x) { return (+x || 0).toLocaleString(); };
  a = a || {}; rows = rows || []; lastPrep = [rows, a];
  drawTop(rows, a); drawNeeds();
  // the list changed (here, by itself, on another Mac): what is "not on the list" is asked again (0.18.29: folders
  // that had joined by themselves stood there as missing until the page was opened again)
  const key = rows.map(function (r) { return r.folder; }).sort().join('\n'); if (listKey !== null && key !== listKey) prepFolders(); listKey = key;
  if (!rows.length) { $('prepTable').innerHTML = '<div class="note">No folder is on the list yet.</div>'; return; }
  // videos that neither play nor are listed as could-not, nor are still arriving: a "done" that is not
  const short = prepRowShort;
  const px = function (r) {
    const p = r.proxies, f = (r.plan && r.plan.fails) || (r.failures || []).length;
    const fails = (f ? ' · <a href="#" class="bad" data-fails="' + esc(r.folder) + '">' + n(f) + ' could not be made — see why</a>' : '') +
      // honest: videos with no preview that no run failed on (a run the share dropped under called them done)
      (p.step === 'done' && short(r) ? '<div class="note"><span class="bad">' + n(short(r)) + ' not made yet</span>: ' +
        (r.goal && r.goal.state === 'stuck' ? 'Rushes has stopped trying; Try again makes only those' : 'Rushes makes them by itself; Try again starts now') + '</div>' : '');
    return p.step === 'skipped' ? '<span class="dim">no previews: described from the originals</span>'
      : p.step === 'making' ? '<span class="busy">making · ' + n(p.done) + ' of ' + n(p.total) + '</span>' + fails
      : p.step === 'done' ? (r.plan && r.plan.videos ? '<span class="' + (r.plan.have >= r.plan.videos ? 'ok' : 'busy') + '">' + (r.plan.have >= r.plan.videos ? '✓ ' : '') + n(r.plan.have) + ' of ' + n(r.plan.videos) + ' play</span>' +
            '<div class="note">' + n(r.plan.previews || 0) + ' previews · ' + n(r.plan.asis || 0) + ' as they are</div>' : '<span class="ok">✓ ' + n(p.ok) + ' made</span>') + fails + (+p.later ? ' · ' + n(p.later) + ' still arriving, later' : '')
      : p.step === 'again' ? 'making the ones that were still arriving' + fails
      : p.step === 'stopped' ? '<span class="bad">stopped' + (p.why ? ': ' + esc(p.why) : '') + '</span> · ' + n(p.ok) + ' made · Try again carries on' + fails
      : p.step === 'no-room' ? '<span class="bad">not enough room on the archive: about ' + gb(p.need) + ' needed, ' + gb(p.free) + ' free</span> · free some space, then Try again'
      : p.step === 'no-ffmpeg' ? '<span class="bad">this machine cannot make video yet (no ffmpeg)</span>'
      : p.step === 'unplugged' ? '<span class="dim">its drive is not plugged in: it starts when it is</span>'
      : p.step === 'away' ? '<span class="dim">' + esc(p.name) + ' is not connected</span>'
      : p.step === 'gone' ? '<span class="bad">not here any more</span>'
      : '<span class="dim">waiting its turn</span>';
  };
  const ds = function (d, r) {
    const off = a.helper_fresh === false && ['queued', 'next', 'describing'].includes(d.step)
      ? ' · <span class="bad">the helper Mac is off or asleep, so this waits</span>' : '';
    return (d.step === 'blocked' ? '<span class="bad">describing waits</span><div class="note">' + esc(d.why) + '</div>'
      : d.step === 'describing' ? '<span class="busy">describing' + (d.of ? ' · ' + n(d.n) + ' of ' + n(d.of) : '') + '</span>' +
        '<div class="note">' + (/^(installing|loading the (fingerprint|vision)|listing|checking)/.test(d.doing || '') ? esc(d.doing) + ' ' :
          d.doing === 'speech' ? 'listening to ' : d.doing === 'loading the model' ? 'loading the model' :
          d.doing === 'looking' ? 'looking every 5 seconds at ' : 'looking at ') +
        (d.doing === 'loading the model' || /^(installing|loading the (fingerprint|vision)|listing|checking)/.test(d.doing || '') ? '' : esc(d.file || 'a file')) + (r.proxies.step === 'skipped' ? ' — from the originals (no previews for this folder)</div>' : ' — from these previews (cuts, sound) and the originals (pictures), so the previews stay until it is done</div>')
      : d.step === 'done' ? '<span class="' + (!r.plan || !r.plan.media || d.files >= r.plan.media ? 'ok">✓ ' : 'busy">') + n(d.files) + (r.plan && r.plan.media && d.files <= r.plan.media ? ' of ' + n(r.plan.media) : '') + ' files described</span>' +
          (r.plan && r.plan.media && d.files < r.plan.media ? '<div class="note">' + n(r.plan.media - d.files) + ' not described yet: Try again describes only those</div>' : '') + (d.note && /could not|speech failed/.test(d.note) ? ' · <span class="bad">' + esc(d.note.replace(/asked=\d+;? ?/, '').replace(/;? ?\d+ described with an older version/, '')) + '</span>' : '') +
          ''
      : descPaused && ['queued', 'next'].includes(d.step) ? '<b>paused</b> — Resume describing above to carry on'
      : d.step === 'away' ? 'waits until ' + esc(d.name) + ' is connected again (Connect again, on the Rushes app\'s Overview); nothing about it is lost'
      : d.step === 'gone' ? 'it is not here any more, and the moves Rushes wrote down do not say where it went (it may have been moved in Finder). ' + (d.at && d.at.length ? 'Folders of this name, not taken by themselves: ' + esc(d.at.join(' · ')) + '. ' : '') + 'Take it off the list and add it where it is now.'
      : d.step === 'queued' ? 'queued on the helper — it starts next, beside any copying'
      : d.step === 'next' ? 'starting'
      : '<span class="dim">waiting for previews</span>') + off;
  };
  const doneRow = prepDone;
  // the whole list: how much proxy time is left, at the speed measured on this machine
  const open = rows.filter(function (r) { return !doneRow(r); });
  // honest: the folder being made from its own pace; the others a guess from earlier folders, said as one
  const meas = open.filter(function (r) { return r.left_how === 'measured'; }), guess = open.filter(function (r) { return r.left_how === 'guess'; });
  const sum = function (l) { return l.reduce(function (t, r) { return t + (r.left || 0); }, 0); };
  const head = '<p style="margin:0">' + n(open.length) + ' of ' + n(rows.length) + ' folder' + (rows.length === 1 ? '' : 's') + ' still to finish' +
    (meas.length ? ' · previews being made now: about <b>' + hm(sum(meas)) + '</b> left, from their own pace' : open.some(function (r) { return r.left_how === 'working'; }) ? ' · previews being made now: working out the time left (after 3 files)' : '') +
    (guess.length ? ' · the folders waiting: perhaps ' + hm(sum(guess)) + ' more, a guess from earlier folders (4K takes longer)' : '') + '</p>';
  let place = 0;          // place in line among the folders not finished yet: 1 is the one running now
  // the proxy maker's own words, one click away — nothing it does is hidden
  const pl = a.proxy_log || {};
  const said = (pl.lines || []).length || (pl.errors || []).length
    ? '<p style="margin:10px 0 0">What Rushes said last' + (pl.at ? ' (' + esc(clock(pl.at)) + ')' : '') + '</p><pre style="white-space:pre-wrap;margin:4px 0 0;font:12px/1.5 ui-monospace,Menlo,monospace">' +
      esc((pl.lines || []).join('\n')) + ((pl.errors || []).length ? '\n\nffmpeg errors:\n' + esc(pl.errors.join('\n')) : '') + '</pre>'
    : '<p style="margin:10px 0 0">No previews have been made here yet.</p>';
  $('nwLog').innerHTML = head + said;
  let nFold = 0;
  const foldRows = [], body = rows.map(function (r, i) {
      // What is true of the row (0.18.26). "now" only while something is being made or described: before, the first
      // folder in line said "now" whether or not anything ran, for two months beside 4,570 videos nobody was making.
      // A folder under its goal says what Rushes does about it: asks again by itself, waits till when, or has left it.
      const g = r.goal, goalDay = g && g.next ? new Date(g.next * 1000).toLocaleDateString([], { weekday: 'short', month: 'short', day: 'numeric' }) + ', ' + clock(g.next) : '';
      const where = doneRow(r) ? '<span class="ok">✓ done</span>'
        : (++place, r.proxies.step === 'making' || r.describe.step === 'describing' ? '<span class="busy">now</span>'
          : g && g.state === 'stuck' ? '<span class="goal-need">needs you</span>'
          : g && g.state === 'later' ? '<span class="dim" title="Rushes tries again by itself ' + esc(goalDay) + '">waits</span>'
          : place);
      const p = r.plan || {};
      // one button on a row at most, when it needs one; everything else it can do is in its menu (⋯)
      const main = r.describe.step !== 'describing' && (['done', 'stopped', 'no-room'].includes(r.proxies.step) && (r.failures || []).length + (r.proxies.step !== 'done' ? 1 : 0) + short(r))
          || (r.describe.step === 'done' && r.plan && r.plan.media && r.describe.files < r.plan.media)
          ? '<button class="btn quiet" data-l="retry" title="Only what is missing: previews not made, files not described">Try again</button>' : '';
      // Start on this one now: what runs for other folders steps aside, keeping what is done, and carries on after
      const first = !doneRow(r) && r.describe.step !== 'describing' && ['waiting', 'stopped', 'done', 'again', 'skipped'].includes(r.proxies.step)
          ? '<button data-l="first" title="Previews being made for another folder stop (everything finished is kept), and describing steps aside between two files once this one is ready; both carry on by themselves after">Start now</button>' : '';
      const more = first + (i > 0 ? '<button data-l="up">Move up</button>' : '') +
        (i < rows.length - 1 ? '<button data-l="down">Move down</button>' : '') +
        (r.proxies.step === 'done' && r.describe.step !== 'describing' ? '<button data-l="remake" title="Throw its previews away and make them again with the setting in use">Remake previews</button>' : '') +
        (r.proxies.step === 'skipped' && r.describe.step !== 'done' ? '<button data-l="withpreview" title="Make its previews first again, then describe">Make previews too</button>'
          : ['waiting', 'stopped', 'making'].includes(r.proxies.step) && r.describe.step !== 'done' ? '<button data-l="nopreview" title="Describe it from the originals: no previews are made (the ones already made are used). Slower to describe, and it will not play in Search">Describe without previews</button>' : '') +
        (r.describe.step === 'done' && r.describe.files ? '<button data-l="again" title="Adds what the files described with an older version lack: the composition (read from the stills already saved) and, for the oldest, moments inside long takes. Only those; the rest are kept">Describe again</button>' : '') +
        (r.describe.step === 'done' && r.describe.files ? '<button data-x="export" title="One JSON: every clip with its duration, and each shot\'s start and end with what was described">Export descriptions</button>' : '') +
        '<button data-l="forget" title="Off this list; nothing is deleted">Remove</button>';
      const tools = main + '<details class="rmenu"' + (menuOpen === r.folder ? ' open' : '') + '><summary title="More for this folder" aria-label="More for ' + esc(r.folder) + '">⋯</summary><div>' + more + '</div></details>';
      const fails = openFails[r.folder] && (r.failures || []).length
        ? '<tr><td></td><td colspan="5"><div style="border:1px solid var(--line);border-radius:8px;padding:8px 10px;margin:2px 0 8px">' +
          '<b>Could not be made</b> — in ffmpeg\'s own words:' +
          '<ul style="margin:6px 0 8px;padding-left:18px">' + r.failures.map(function (f) {
            // a failure from before this folder was (re)started is being made again right now
            const old = f.at && f.at < r.asked && r.proxies.step === 'making';
            const abs = ((window.lastState || {}).archive_root || '') + '/' + r.folder + '/' + f.file;
            return '<li><b>' + esc(f.file) + '</b> — ' + esc(f.why || 'no reason given') +
              ' <span class="note">(' + (old ? 'from an earlier run — being made again now' : esc(clock(f.at))) + ')</span>' +
              ' <button class="lnk" type="button" data-reveal="' + esc(abs) + '">Show in Finder</button>' +
              ' · <button class="lnk" type="button" data-rmfile="' + esc(abs) + '" title="Moves it into Recently Removed: Undo brings it back, nothing is deleted until Delete All">Remove</button></li>'; }).join('') + '</ul>' +
          '<span class="note">The reason is ffmpeg\'s own words. The original is never touched. Each file leaves this list as soon as its preview is made; Try again makes just these once more.</span></div></td></tr>'
        : '';
      // what is in it, as the folder was read on the disk (folders.php): its reading said, and what changed since the one before
      const rd = r.read || {};
      const readSaid = rd.state === 'reading' ? '<div class="note"><span class="spin"></span>checking the folder on the disk… ' + n(rd.seen) + ' files so far</div>'
        : rd.state === 'stuck' ? '<div class="note bad">the check has not moved for 10 minutes: the drive or share may not be answering. It starts again by itself.</div>'
        : rd.state === 'failed' ? '<div class="note bad">could not read the folder: ' + esc(rd.why || 'no reason given') + '</div>'
        : rd.at ? '<div class="note">checked on the disk ' + esc(whenWords(rd.at)) + '</div>'
        : '<div class="note">from Search; not checked on the disk yet</div>';
      const chg = rd.at && (rd.missing || rd.added) ? '<div><a href="#" class="bad" data-chg="' + esc(r.folder) + '">' +
          [rd.missing ? n(rd.missing) + ' file' + (rd.missing === 1 ? '' : 's') + ' missing' : '', rd.added ? n(rd.added) + ' new' : ''].filter(Boolean).join(' · ') +
          ' since the reading of ' + esc(clock(rd.prev_at)) + ' — see which</a></div>' : '';
      const chgList = openChg[r.folder] ? '<tr><td></td><td colspan="5"><div style="border:1px solid var(--line);border-radius:8px;padding:8px 10px;margin:2px 0 8px">' +
          (openChg[r.folder] === 'loading' ? '<span class="spin"></span> reading the list…' : '<b>Since the reading before</b>' +
            '<ul style="margin:6px 0 4px;padding-left:18px">' + openChg[r.folder].map(function (c) {
              return '<li>' + (c.change === 'missing' ? '<span class="bad">missing</span> ' : '<span class="ok">new</span> ') + esc(c.rel) + ' <span class="note">' + gb(c.bytes) + '</span></li>'; }).join('') + '</ul>' +
            '<span class="note">Missing: there at the reading before, not there now (moved or deleted outside Rushes, or Removed). Rushes changed nothing.</span>') + '</div></td></tr>' : '';
      const bits = r.folder.split('/'), nm = bits.pop(), at = bits.filter(function (b, k) { return b && !(k === 1 && b === 'Volumes'); }).join(' › ');
      const fold = doneRow(r) && !main; if (fold) nFold++;       // folded away only when nothing about it is left to do
      // ── one line a folder: what it is, how big, how it stands. What needs a person is said on top, in words
      //    (drawNeeds); the sentences are a click away.
      const P = r.proxies, D = r.describe, bad = function (t) { return '<span class="bad">' + t + '</span>'; }, dim = function (t, h) { return '<span class="dim"' + (h ? ' title="' + esc(h) + '"' : '') + '>' + t + '</span>'; };
      const stand = P.step === 'making' ? '<span class="busy">making previews</span>' : D.step === 'describing' ? '<span class="busy">describing</span>'
        : P.step === 'stopped' ? bad('stopped') : P.step === 'no-room' ? bad('not enough room') : P.step === 'no-ffmpeg' ? bad('no ffmpeg') : P.step === 'gone' || D.step === 'gone' ? bad('not here any more')
        : P.step === 'unplugged' ? dim('drive not plugged in') : P.step === 'away' && D.step !== 'done' ? dim('not connected') : D.step === 'blocked' ? bad('describing waits')
        : g && g.state === 'later' ? dim('tries again ' + esc(goalDay)) : g && g.state === 'due' ? 'starts within a minute'
        : P.step === 'done' && short(r) ? n(short(r)) + ' preview' + (short(r) === 1 ? '' : 's') + ' to make' : D.step === 'done' ? (p.media && D.files < p.media ? n(p.media - D.files) + ' to describe' : n(D.files) + ' described')
        : ['queued', 'next'].includes(D.step) ? (descPaused ? 'describing is paused' : 'descriptions next')
        : r.left_how === 'guess' && r.left ? '<span title="For the previews, a guess from earlier folders (4K takes longer); the descriptions come after">' + roughly(r.left) + '</span>' : dim('waiting');
      const isOpen = !!openRow[r.folder] || !!openFails[r.folder] || !!openChg[r.folder];
      const line = '<tr class="sum' + (fold ? ' isdone' : '') + (isOpen ? ' on' : '') + (g && g.state === 'stuck' ? ' goal-stuck' : '') + '" data-f="' + esc(r.folder) + '" title="' + (isOpen ? 'Click to close' : 'Click for the details') + '">' +
        '<td>' + where + '</td>' +
        '<td><button class="rowtog" type="button" aria-expanded="' + isOpen + '" aria-label="Details of ' + esc(nm) + '">' + (isOpen ? '▾' : '▸') + '</button><b title="' + esc(r.folder) + '">' + esc(nm) + '</b>' + (r.folder[0] === '/' && at ? '<div class="note" style="margin-left:18px">' + esc(at) + '</div>' : '') + '</td>' +
        '<td class="num">' + (p.photos ? n(p.photos) + ' photos' + (p.videos ? ', ' + n(p.videos) + ' videos' : '') : p.videos || !p.media ? n(p.videos) + ' videos' : n(p.media) + ' sound files') + '</td>' +
        '<td class="num">' + (p.videos ? gb(p.bytes) : '') + '</td><td>' + stand + '</td>' +
        '<td style="text-align:right;white-space:nowrap" class="ltools">' + tools + '</td></tr>';
      // the details, as they were written on the row before: nothing is left out of them
      const det = isOpen ? '<tr class="det' + (fold ? ' isdone' : '') + '"><td></td><td colspan="5"><div class="detbox">' +
        '<div><h4>What is in it</h4>' + readSaid + chg + '</div>' +
        '<div><h4>1 · Previews</h4>' + px(r) + '</div>' +
        '<div><h4>2 · Descriptions</h4>' + ds(r.describe, r) + '</div></div></td></tr>' : '';
      const all = line + det + (fold ? (chgList + fails).replace(/<tr>/g, '<tr class="isdone">') : chgList + fails);
      if (fold) { foldRows.push(all); return ''; }
      return all;
    }).join('');
  // finished folders fold into one line; a folder that still needs something is never folded away
  const doneLine = nFold ? '<tr class="donefold"><td colspan="6"><button class="lnk" type="button" id="doneTog" aria-expanded="' + doneOpen + '">' + (doneOpen ? '▾ ' : '▸ ') + '✓ ' + n(nFold) + (nFold === 1 ? ' folder' : ' folders') + ' done</button></td></tr>' : '';
  $('prepTable').innerHTML = '<table class="prep' + (doneOpen ? '' : ' folddone') + '"><tr><th>#</th><th>Folder</th><th class="num">Videos</th><th class="num">Size</th><th>Time or state</th><th></th></tr>' + body + doneLine + foldRows.join('') + '</table>';
  $('prepTable').querySelectorAll('.ltools > button').forEach(function (b) { b.style.cssText = 'padding:3px 9px;font-size:12px;margin-left:4px'; });
  if ($('doneTog')) $('doneTog').onclick = function () { doneOpen = !doneOpen; drawPrepare(rows, a); };
  $('prepTable').querySelectorAll('tr.sum').forEach(function (tr) {
    tr.onclick = function (ev) {
      if (ev.target.closest('.ltools button, .ltools details, a')) return;
      const f = tr.dataset.f, was = !!openRow[f] || !!openFails[f] || !!openChg[f];
      openRow[f] = !was; if (was) { delete openFails[f]; delete openChg[f]; }
      drawPrepare(rows, a);
    };
  });
  // a row's menu: one open at a time, kept open across the list's refresh, closed by a click elsewhere
  $('prepTable').querySelectorAll('details.rmenu').forEach(function (m) {
    m.ontoggle = function () { const f = m.closest('tr').dataset.f; if (m.open) { menuOpen = f; $('prepTable').querySelectorAll('details.rmenu[open]').forEach(function (o) { if (o !== m) o.open = false; }); } else if (menuOpen === f) menuOpen = ''; };
  });
  $('prepTable').querySelectorAll('[data-l]').forEach(function (b) {
    b.onclick = function () { listAct(b.dataset.l, b.closest('tr').dataset.f, b, ['forget', 'retry', 'start', 'remake', 'first', 'nopreview', 'again'].includes(b.dataset.l)); };
  });
  $('prepTable').querySelectorAll('[data-x="export"]').forEach(function (b) {
    const f = b.closest('tr').dataset.f;
    b.onclick = function () { window.exportDescriptions(f.charAt(0) === '/' ? f : ((window.lastState || {}).archive_root || '') + '/' + f,
      function (html, bad) { $('prepSaid').innerHTML = html; $('prepSaid').className = 'note' + (bad ? ' bad' : ''); }); };
  });
  // the file itself, where it is: Finder on this Mac (Tidy up's own Show in Finder), to look at it or play it
  $('prepTable').querySelectorAll('[data-reveal]').forEach(function (b) {
    b.onclick = function () { window.showInFinder(b.dataset.reveal, b); };
  });
  // a file that will not play, once looked at: out of the way, as Tidy up's Remove does it (Recently Removed,
  // its folders kept, Undo brings it back; space comes back only with Delete All)
  $('prepTable').querySelectorAll('[data-rmfile]').forEach(function (b) {
    b.onclick = function () {
      const li = b.closest('li'); b.disabled = true; b.textContent = 'Moving…';
      fetch('/db/browse.php', { method: 'POST', body: new URLSearchParams({ op: 'remove', items: JSON.stringify([b.dataset.rmfile]) }) }).then(function (r) { return r.json(); })
        .then(function (x) {
          if (x.error || !(x.removed || []).length) throw new Error(x.error || (x.notes || []).join(' ') || 'it did not move');
          li.innerHTML = '<s>' + esc(b.dataset.rmfile.split('/').pop()) + '</s> — moved to Recently Removed ✓ (nothing is deleted until Delete All) <button class="lnk" type="button">Undo</button>';
          li.querySelector('button').onclick = function () { const u = this; u.disabled = true;
            fetch('/db/browse.php', { method: 'POST', body: new URLSearchParams({ op: 'undo' }) }).then(function (r) { return r.json(); })
              .then(function (y) { u.outerHTML = y.error ? '<span class="bad">Not undone: ' + esc(y.error) + '</span>' : '· back where it was ✓'; }); };
        }).catch(function (e) { b.disabled = false; b.textContent = 'Not moved: ' + e.message; });
    };
  });
  $('prepTable').querySelectorAll('[data-fails]').forEach(function (x) {
    x.onclick = function (e) { e.preventDefault(); openFails[x.dataset.fails] = !openFails[x.dataset.fails]; drawPrepare(rows, a); };
  });
  $('prepTable').querySelectorAll('[data-chg]').forEach(function (x) {
    x.onclick = async function (e) {
      e.preventDefault(); const f = x.dataset.chg;
      if (openChg[f]) { delete openChg[f]; drawPrepare(rows, a); return; }
      openChg[f] = 'loading'; drawPrepare(rows, a);
      try { const j = await (await fetch('analyze.php?changes=' + encodeURIComponent(f))).json(); openChg[f] = j.changes || []; }
      catch (err) { openChg[f] = []; }
      drawPrepare(rows, a);
    };
  });
}
every(loadAnalysis, 10000);

// Jobs and tools moved to Setup (0.12.23): an old link or bookmark lands there
if (location.hash === '#tools') location.replace('/setup.php#tools');
else route(location.hash);
jobsWatch();
every(load, 4000);
</script>
