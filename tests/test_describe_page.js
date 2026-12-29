// The Describe page (0.18.29): its own code, run on a pretend list. What it is for: a row that knew no folder
// (data-f="" and the name after it: 0.18.26 to 0.18.28, no button of a row did anything, and every test that only
// looked for words in the page passed), and a second function of the same name, which quietly takes the first one's place.
// Run: node tests/test_describe_page.js
const fs = require('fs'), path = require('path'), assert = require('assert');
const app = path.join(__dirname, '..', 'app');

for (const f of [...fs.readdirSync(app).map(x => path.join(app, x)), ...fs.readdirSync(path.join(app, 'db')).map(x => path.join(app, 'db', x))].filter(x => x.endsWith('.php'))) {
  const seen = {};
  for (const m of fs.readFileSync(f, 'utf8').matchAll(/^(?:async )?function (\w+)\(/gm)) { assert(!seen[m[1]], path.basename(f) + ': two functions are called ' + m[1]); seen[m[1]] = 1; }
}
console.log('PASS no page has two functions of the same name');

const src = fs.readFileSync(path.join(app, 'db', 'admin.php'), 'utf8');
const a = src.indexOf('let prepTree = []'), b = src.indexOf('\nevery(loadAnalysis', a); assert(a > 0 && b > a);
const short = src.match(/^function prepRowShort.*$/m)[0];
const el = {}, $ = id => el[id] = el[id] || { innerHTML: '', textContent: '', value: '', dataset: {}, querySelectorAll: () => [], querySelector: () => null };
let asked = [], folders = [];
const page = new Function('$', 'esc', 'fetch', 'clock', 'whenWords', 'window', 'loadAnalysis', short +
  '\nlet descPaused = false, pxWarn = "";\n' + src.slice(a, b) + '\nreturn { drawPrepare, prepFolders, prepNeeds, prepSplit, byDay, roughly, drawAdd };')(
  $, s => String(s == null ? '' : s).replace(/[&<>"]/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]),
  async u => { asked.push(u); return { json: async () => ({ folders }) }; }, () => '3:12 PM', () => 'today', {}, () => {});
const W = { step: 'waiting' };
const row = (folder, videos, have, proxies, describe, x) => Object.assign({ folder, asked: 1, left: null, left_how: '', read: null, failures: [], goal: null,
  plan: { videos, have, media: videos, bytes: 1e12, fails: ((x || {}).failures || []).length }, proxies, describe }, x || {});
const bad = n => Array.from({ length: n }, (_, i) => ({ file: i + '.mxf', why: 'x', at: 1 }));
const table = () => [row('VIDEOS/Building', 700, 700, { step: 'done', ok: 1 }, { step: 'done', files: 700, note: 'asked=1; 650 described with an older version' }),
  row('VIDEOS/Parks & "Rec"', 11909, 8259, { step: 'making', done: 149, total: 3714, ok: 148 }, W, { left: 207015, left_how: 'measured', failures: bad(23) }),
  row('VIDEOS/Police', 5207, 189, W, W, { left: 89676, left_how: 'guess', failures: bad(1) })];
(async () => {
  page.drawPrepare(table(), { why: { state: 'making' } });
  const f = [...$('prepTable').innerHTML.matchAll(/<tr class="sum[^"]*" data-f="([^"]*)" title="/g)].map(m => m[1]);
  assert.deepStrictEqual(f, ['VIDEOS/Parks &amp; &quot;Rec&quot;', 'VIDEOS/Police', 'VIDEOS/Building'], 'rows: ' + f);
  console.log('PASS every row knows its folder: its buttons act on it; what is done comes last');

  assert($('nwBars').innerHTML.includes('<em>8,321 of 11,909</em>'), $('nwBars').innerHTML);
  assert.strictEqual($('nwName').textContent, 'Parks & "Rec"'); assert(/^Previews ready around \w+, then/.test($('nwSay').textContent), $('nwSay').textContent); assert($('nwStart').hidden);
  console.log('PASS the bar counts the previews there already, and the end is a day, not "57 h 30 min"');

  const L = page.prepNeeds(table(), {}, [{ folder: 'Old server A', videos: 9 }, { folder: 'Old server B', videos: 3 }]).map(x => x.words + ' [' + x.btn + ']');
  assert.deepStrictEqual(L, ['24 previews could not be made, in 2 folders [See which]', '650 files have an older description, in Building [Describe again]', 'Old server A and Old server B are not on the list [Choose]']);
  const x = page.prepNeeds([row('V/A', 9, 4, { step: 'done' }, { step: 'done', files: 9, note: '' }, { goal: { state: 'stuck', missing: 5, tries: 3 } }), row('V/B', 9, 4, { step: 'no-room', need: 1, free: 0 }, W),
    row('V/C', 9, 4, { step: 'stopped' }, W), row('V/D', 9, 9, { step: 'gone' }, { step: 'gone' }), row('V/E', 9, 9, { step: 'done' }, { step: 'blocked', why: 'x' }), row('V/F', 9, 9, { step: 'done' }, { step: 'done', files: 9, note: '2 could not be described' }),
    row('V/G', 9, 9, W, W, { read: { state: 'failed' } }), row('V/H', 9, 9, W, W, { read: { state: 'done', at: 5, missing: 3 } }), row('V/I', 9, 9, { step: 'done' }, { step: 'queued' })], { helper_fresh: false, why: { state: 'stuck', text: 'late' } }, []);
  assert.strictEqual(x.length, 10, x.map(y => y.words).join('\n')); assert(x.every(y => !/undefined|NaN/.test(y.words)));
  assert.strictEqual(page.prepNeeds([row('V/A', 9, 4, { step: 'done' }, { step: 'done', files: 9, note: '' }, { goal: { state: 'later', missing: 5, tries: 1, next: 9e9 } })], {}, []).length, 0);
  console.log('PASS each thing that needs a person is one line in words; what Rushes tries again by itself is not one of them');

  // the folder that had joined the list by itself stood under "not on the list" until the page was opened again
  asked = []; page.drawPrepare(table(), {}); assert.strictEqual(asked.length, 0, 'the same list: nothing asked');
  page.drawPrepare(table().concat(row('VIDEOS/Harbor', 5, 0, W, W)), {}); assert.deepStrictEqual(asked, ['analyze.php?folders=1']);
  console.log('PASS when the list changes, what is not on it is asked again');

  page.drawPrepare([], {}); assert.strictEqual($('nwName').textContent, 'Nothing on the list yet');
  page.drawPrepare([table()[0]], {}); assert(/Everything on the list is described/.test($('nwName').textContent));
  page.drawPrepare([row('V/A', 9, 4, { step: 'stopped' }, W)], { why: { state: 'idle' } }); assert(!$('nwStart').hidden && $('nwStart').dataset.f === 'V/A' && !/now/i.test($('nwSay').textContent));
  page.drawPrepare([row('V/A', 9, 9, { step: 'done' }, { step: 'describing', n: 3, of: 9 })], {}); assert($('nwBars').innerHTML.includes('3 of 9'));
  console.log('PASS nothing yet, all done, stopped and describing each say so');
  assert.deepStrictEqual([60, 463, 3400, 5000, 89676, 330302].map(page.roughly), ['~ 1 min', '~ 8 min', '~ 57 min', '~ 1 hour', '~ 1 day', '~ 4 days']);
  console.log('PASS times are said roughly');
})().catch(e => { console.log('FAIL ' + e.message); process.exit(1); });
