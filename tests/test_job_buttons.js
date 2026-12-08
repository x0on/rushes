// A button that starts a job stays grey while the job is going or waiting, however often its box is drawn again
// (head.php lockJobs/jobsOn, 0.18.13). Delete All came back live at the next redraw, was pressed twice, and the
// job ran twice. Two checks: the rule works; and no page starts a job from a button that does not carry the mark.
// Run: node tests/test_job_buttons.js
const fs = require('fs');
const app = __dirname + '/../app/';
const src = [...fs.readFileSync(app + 'head.php', 'utf8').matchAll(/<script>([\s\S]*?)<\/script>/g)].map(m => m[1]).find(x => x.includes('window.lockJobs'));
const ok = (c, m) => { if (!c) { console.log('FAIL ' + m); process.exit(1); } console.log('PASS ' + m); };

// 1. the rule, on a pretend page
let page = [];
const button = (job, text, doing) => ({ dataset: Object.assign({ job }, doing ? { doing } : {}), textContent: text, disabled: false });
global.window = global;
global.document = { querySelectorAll: () => page, getElementById: () => null, addEventListener() {}, documentElement: { dataset: {} }, hidden: false };
global.localStorage = { getItem: () => null }; global.fetch = () => Promise.resolve({ status: 200 });
eval(src);
page = [button('empty', 'Delete All', 'deleting…'), button('find', 'Find duplicates')];
jobsOn(['empty']);
ok(page[0].disabled && page[0].textContent === 'deleting…' && !page[1].disabled && page[1].textContent === 'Find duplicates', 'the job starts: its button is grey and says what is happening; the others are not touched');
page = [button('empty', 'Delete All', 'deleting…'), page[1]];          // the box is drawn again: a new button, live
lockJobs();
ok(page[0].disabled && page[0].textContent === 'deleting…', 'its box is drawn again while the job runs: the new button is grey too');
jobsOn(['find', 'empty']);                                            // waiting its turn counts
ok(page[1].disabled && page[1].textContent === 'working…', 'a job waiting its turn holds its button as well');
jobsOn([]);
ok(!page[0].disabled && page[0].textContent === 'Delete All' && !page[1].disabled && page[1].textContent === 'Find duplicates', 'the job ends: the buttons are back as they were');

// 2. nobody forgets it: every job a page starts (job('x'…)) has a button marked data-job="x" on that page.
// A job listed here is held another way, and says how.
const OTHER = {
  'bring-out': 'pressing another folder adds it to the list; its row says "removing from…" (0.18.11)',
  'cacheclean': 'cacheBtns() holds Remove and Recover and shows how far (0.18.1)',
  'cache-undo': 'cacheBtns() holds Remove and Recover and shows how far (0.18.1)',
};
let seen = 0;
for (const f of ['db/admin.php']) {
  const t = fs.readFileSync(app + f, 'utf8');
  if (!/jobsWatch\(\)/.test(t)) ok(false, f + ' does not watch its redraws (jobsWatch())');
  for (const m of t.matchAll(/[^a-zA-Z_.]job\('([a-z-]+)'/g)) {
    seen++;
    const marked = t.includes('data-job="' + m[1] + '"') || (m[1] === 'find' || m[1] === 'undo') && /data-job="' \+ \(id === 'dFind' \? 'find' : 'undo'\)/.test(t);
    if (!marked && !OTHER[m[1]]) ok(false, f + " starts the job '" + m[1] + "' from a button that is not marked data-job=\"" + m[1] + '": it would come back live at the next redraw');
  }
}
ok(seen >= 8, 'every button that starts a job is marked, or held another way that is written down (' + seen + ' looked at)');
console.log('job buttons: all checks pass');
