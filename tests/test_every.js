// every() in head.php: a hidden tab asks nothing; slow or failed answers double
// the wait up to a minute; the first good one goes back to normal.
// Run: node tests/test_every.js
const fs = require('fs');
// the script that holds every() (head.php has more than one)
const src = [...fs.readFileSync(__dirname + '/../app/head.php', 'utf8').matchAll(/<script>([\s\S]*?)<\/script>/g)]
  .map(m => m[1]).find(x => x.includes('window.every'));

let hidden=false, now=0, timers=[], calls=0, fail=true, listeners=[];
global.window=global; global.document={get hidden(){return hidden}, addEventListener:(e,f)=>listeners.push(f), getElementById:()=>null, documentElement:{dataset:{}}};
global.localStorage={getItem:()=>null};
global.fetch=()=>fail?Promise.reject(new Error('x')):Promise.resolve({status:200});
global.setTimeout=(f,ms)=>timers.push([ms,f]);
eval(src);
const ok = (c, m) => { if (!c) { console.log('FAIL ' + m); process.exit(1); } console.log('PASS ' + m); };
const waits=[];
(async()=>{
  every(()=>{calls++; return fetch('/x');}, 5000);
  for (let i=0;i<6;i++){ await new Promise(r=>setImmediate(r)); const [ms,f]=timers.shift(); waits.push(ms); f(); }
  ok(JSON.stringify(waits)==='[10000,20000,40000,60000,60000,60000]', 'backoff '+waits);
  fail=false; await new Promise(r=>setImmediate(r)); ok(timers[0][0]===5000,'back to normal');
  hidden=true; const c=calls; timers.shift()[1](); listeners[0](); await new Promise(r=>setImmediate(r));
  ok(calls===c && timers.length===0, 'hidden asks nothing');
  hidden=false; listeners[0](); await new Promise(r=>setImmediate(r)); ok(calls===c+1,'shown again: asks at once');
  // 0.18.10: one press does it: sure() never asks and never touches the button; what cannot be undone asks in a
  // box of its own (askFirst()), and the button pressed stays as it is
  const btn = { textContent: 'Move', nextElementSibling: null };
  ok(sure(btn, 'what happens', 'k') === true && btn.textContent === 'Move' && btn.nextElementSibling === null, 'one press does it: the button is not changed');
  let handlers = {}, shown = 0; const parts = { h3: {}, p: {}, yes: { classList: { toggle() {} } }, no: { focus() {} } };
  const dlg = { addEventListener: (e, f) => { handlers[e] = f; }, querySelector: q => q === 'h3' ? parts.h3 : q === 'p' ? parts.p : q === '[value=yes]' ? parts.yes : parts.no,
    showModal() { shown++; }, close(v) { this.returnValue = v; handlers.close(); } };
  document.createElement = () => dlg; document.body = { appendChild() {} };
  let got = askFirst({ title: 'Delete it?', body: 'For good.', go: 'Delete 3 files' });
  ok(shown === 1 && parts.h3.textContent === 'Delete it?' && parts.yes.textContent === 'Delete 3 files' && btn.textContent === 'Move', 'what cannot be undone asks in its own box, the action named on its button');
  handlers.click({ target: dlg }); ok(await got === false, 'a click outside the box is Cancel');
  document.getElementById = () => dlg; got = askFirst({ title: 'Delete it?', go: 'Delete' }); handlers.click({ target: { value: 'yes' } }); ok(await got === true, 'the named button says yes');
  console.log('every(): all checks pass');
})();
