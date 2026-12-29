// The side menu is the one way around (0.18.23). A drive opens in it, showing what can be done to it; every line
// Rushes counts says whether it needs a person: a number in amber, or a green tick. Before, the same list was a
// second bar of tabs on top of some pages only, and nothing said where the work was until a page was opened.
// Run: node tests/test_one_menu.js
const fs = require('fs');
const app = __dirname + '/../app/';
const php = s => s.replace(/<\?=[\s\S]*?\?>/g, 'false');
const scripts = f => [...fs.readFileSync(app + f, 'utf8').matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => php(m[1]));
const ok = (c, m) => { if (!c) { console.log('FAIL ' + m); process.exit(1); } console.log('PASS ' + m); };

const els = {}, el = id => els[id] || (els[id] = { id, innerHTML: '', style: {}, dataset: {}, classList: { contains: () => false }, querySelectorAll: () => [] });
const heard = {};
global.window = global;
global.document = { getElementById: el, querySelector: () => el('fold'), querySelectorAll: () => [], documentElement: { classList: { contains: () => false }, dataset: {} },
  addEventListener: (n, f) => { (heard[n] = heard[n] || []).push(f); }, dispatchEvent: e => { (heard[e.type] || []).forEach(f => f(e)); }, hidden: false };
global.Event = function (type) { this.type = type; };
const kept = {}; global.localStorage = { getItem: k => kept[k] || null, setItem: (k, v) => { kept[k] = v; } };
global.location = { search: '', hash: '' }; global.fetch = () => Promise.resolve({ status: 200, json: () => ({}) });
eval(scripts('head.php').find(x => x.includes('window.driveTabs')));
scripts('db/rail.php').forEach(s => eval(s));

const A = '/Volumes/ARCH', T = '/Volumes/T7';
const state = (wait, broken, backup) => ({ archive_root: A, disk: { free: 1, pct: 1 }, health: { broken, junk: { n: 0 } }, backup,
  drives_in: [{ name: 'Archive', kind: 'archive', root: A, path: A, levels: { wait: { n: wait } } }, { name: 'T7', kind: 'drive', root: T, path: T }] });
const draw = s => { window.topState = s; document.dispatchEvent({ type: 'rushes-state', detail: s }); return el('railDrives').innerHTML; };
const line = (h, words) => (h.match(new RegExp('<a class="nav[^>]*>(?:(?!</a>).)*' + words + '(?:(?!</a>).)*</a>')) || [''])[0];

let h = draw(state(58531, 333, null));
ok(/rmk-need[^>]*>58,531</.test(line(h, 'File in')) && /rmk-need[^>]*>333</.test(line(h, 'Rescue')), 'what waits is a number in amber on its own line: files to file in, broken files');
ok(/rmk-need/.test(line(h, 'Archive')), 'and the drive itself carries the mark, so it shows with the drive shut too');
ok(/rmk-ok/.test(line(h, 'Cache')) && !/rmk/.test(line(h, 'Duplicates')), 'a line with nothing waiting has a green tick; a line Rushes does not count has no mark (no tick it cannot stand behind)');
ok(!/rmk/.test(line(h, 'Back up')), 'Back up has no mark until a backup is set');
ok(line(h, 'T7') && !line(h, 'Copy<'), 'one drive is open at a time: the archive when nothing was opened yet');

h = draw(state(0, 0, { late: false }));
ok(/rmk-ok/.test(line(h, 'File in')) && /rmk-ok/.test(line(h, 'Rescue')) && /rmk-ok/.test(line(h, 'Back up')) && /rmk-ok/.test(line(h, 'Archive')) && !/rmk-need/.test(h), 'all fine: green ticks, nothing in amber');
h = draw(state(0, 0, { late: true }));
ok(/rmk-need[^>]*title="backup is late">!</.test(line(h, 'Back up')) && /rmk-need/.test(line(h, 'Archive')), 'a late backup is said on its line and on the drive');

window.driveBar(el('bar'), T, 'copy');
h = el('railDrives').innerHTML;
ok(/aria-current="page"/.test(line(h, 'Copy')) && !line(h, 'File in'), 'a page of another drive: that drive opens in the menu, its line is the current one, the archive shuts');
ok(!/<nav/.test(el('bar').innerHTML) && /T7/.test(el('bar').innerHTML) && /Copy/.test(el('bar').innerHTML), 'on top of the page: where you are (drive › page), not a second set of tabs');
window.railGo(null);
ok(line(el('railDrives').innerHTML, 'Copy<'), 'and it stays open when you go to a page that is no drive\'s');

// Describe's mark (0.18.26): the distance to the goal. A tick at it, a percentage on the way (Rushes is working:
// nothing to do), amber only for folders Rushes has left, which need a person
const goal = g => { const s = state(0, 0, null); s.goal = g; draw(s); return el('railGoal').innerHTML; };
ok(/rmk-ok/.test(goal({ videos: 10, have: 10, stuck: 0, folders: 2 })), 'Describe: every video on the list plays: a green tick');
ok(/rmk-way[^>]*>50%</.test(goal({ videos: 10, have: 5, stuck: 0, folders: 2 })) && !/rmk-need/.test(el('railGoal').innerHTML), 'Describe: on its way: a percentage, not amber (Rushes is making the rest by itself)');
ok(/rmk-need[^>]*>2</.test(goal({ videos: 10, have: 5, stuck: 2, folders: 2 })), 'Describe: folders Rushes has left need a person: amber, with how many');

// Show in Finder is one thing, in head.php, used by every page that offers it
const all = ['db/find.php', 'db/admin.php'].map(f => fs.readFileSync(app + f, 'utf8'));
ok(all.every(s => !/op: 'reveal'/.test(s) && /showInFinder\(/.test(s)), 'Search and Manage show a file or folder in Finder through the one in head.php');
ok(/data-dirshow/.test(all[0]) && /data-do="finder"/.test(all[0]) && /data-finder=/.test(all[1]), 'it is on Search\'s folder bar, on a file\'s details, and on a drive\'s folders');
let b = { innerHTML: 'Show in Finder', disabled: false, title: '' };
global.fetch = () => new Promise(() => {});
window.showInFinder('/x', b);
ok(b.disabled, 'its button is grey while it is being done');
