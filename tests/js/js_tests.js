// Runs the real app.js + Bootstrap bundle in jsdom against real pages of the running app.
const { JSDOM, CookieJar, VirtualConsole } = require('jsdom');
const { execSync } = require('child_process');
const fs = require('fs');
const BASE = 'http://127.0.0.1:8080';
const results = [];
const rec = (group, name, status, detail = '') => { results.push([group, name, status, String(detail)]); console.log(`${status} | ${group} | ${name}${status === 'PASS' ? '' : ' | ' + detail}`); };
const check = (g, n, cond, d = '') => rec(g, n, cond ? 'PASS' : 'FAIL', d);
const sql = q => execSync(`mariadb -uroot -N -B ojt_dtr_system -e "${q}"`).toString().trim();
const sleep = ms => new Promise(r => setTimeout(r, ms));

async function login(user, pw = 'Demo@12345') {
  let r = await fetch(BASE + '/login.php');
  const csrf = (await r.text()).match(/name="csrf" value="([^"]+)"/)[1];
  const sc = r.headers.getSetCookie().map(c => c.split(';')[0]).join('; ');
  r = await fetch(BASE + '/login.php', { method: 'POST', redirect: 'manual', headers: { 'Content-Type': 'application/x-www-form-urlencoded', Cookie: sc }, body: new URLSearchParams({ csrf, username: user, password: pw }) });
  return r.headers.getSetCookie().map(c => c.split(';')[0]).join('; ');
}
async function open(path, cookie) {
  const jar = new CookieJar();
  for (const kv of cookie.split('; ')) jar.setCookieSync(kv + '; Path=/', BASE + '/');
  const vc = new VirtualConsole(); // swallow "not implemented: navigation" noise
  const dom = await JSDOM.fromURL(BASE + '/' + path, {
    cookieJar: jar, runScripts: 'dangerously', resources: 'usable', pretendToBeVisual: true, virtualConsole: vc,
    beforeParse(w) { w.__confirms = []; w.__answer = true; w.confirm = m => { w.__confirms.push(m); return w.__answer; }; },
  });
  for (let i = 0; i < 40 && dom.window.document.readyState !== 'complete'; i++) await sleep(50);
  await sleep(150);
  return dom;
}
function trySubmit(dom, form, submitter, answer) {
  const w = dom.window; w.__confirms.length = 0; w.__answer = answer; let prevented = null;
  const h = e => { prevented = e.defaultPrevented; }; w.addEventListener('submit', h);
  form.requestSubmit(submitter); w.removeEventListener('submit', h);
  return { prevented, confirms: w.__confirms.slice() };
}

(async () => {
  // start from a known state: schema + fixture data (self-contained, independent of the other suites)
  const path = require('path');
  const ROOT = path.resolve(__dirname, '..', '..'), FIXTURE = path.resolve(__dirname, '..', 'fixture_test_data.sql');
  execSync(`mariadb -uroot -e "DROP DATABASE IF EXISTS ojt_dtr_system" && mariadb -uroot < "${ROOT}/database/schema.sql" && mariadb -uroot < "${FIXTURE}"`, { shell: '/bin/bash' });
  // fixtures for the pages under test (stu4 = id 7)
  sql("DELETE FROM attendance WHERE student_id=7");
  sql("INSERT INTO attendance (student_id,work_date,status,time_in,time_out,break_minutes,net_minutes,review_status,created_at,updated_at) VALUES (7,'2026-12-02','present','08:00','17:00',60,480,'draft',NOW(),NOW())");
  sql("INSERT INTO attendance (student_id,work_date,status,absence_reason,review_status,created_at,updated_at) VALUES (7,'2026-12-03','absent','Holiday','draft',NOW(),NOW())");
  const stu4 = await login('stu4'), stu1 = await login('stu1'), sup2 = await login('sup2'), admin = await login('admin');

  // ---- Present / Absent toggle
  let g = 'JavaScript: Present/Absent toggle (entry form)';
  let d = await open('entry.php?date=2026-12-06', stu4), doc = d.window.document;
  const P = doc.getElementById('present-fields'), A = doc.getElementById('absent-fields');
  const rPresent = doc.getElementById('st-present'), rAbsent = doc.getElementById('st-absent');
  check(g, 'new entry: time fields visible, absence section hidden', !P.hidden && A.hidden);
  check(g, 'new entry: absence inputs are disabled so a stray reason is never submitted', [...A.querySelectorAll('input,textarea')].every(i => i.disabled));
  rAbsent.click();
  check(g, 'choosing Absent hides time/break fields and shows the reason section', P.hidden && !A.hidden);
  check(g, 'choosing Absent disables Time In/Out/Break so they cannot be submitted', [...P.querySelectorAll('input')].every(i => i.disabled) && [...A.querySelectorAll('input')].every(i => !i.disabled));
  check(g, 'absence notice is displayed with the reason field', /reviewed and approved by your assigned supervisor/.test(A.textContent) && /do not count toward your approved OJT hours/.test(A.textContent) && !A.hidden);
  rPresent.click();
  check(g, 'switching back to Present restores the time fields and disables the reason', !P.hidden && A.hidden && [...P.querySelectorAll('input')].every(i => !i.disabled) && [...A.querySelectorAll('input')].every(i => i.disabled));
  d.window.close();
  d = await open('entry.php?date=2026-12-03', stu4); doc = d.window.document;
  check(g, 'existing Absent entry opens with the absence section visible and times hidden', doc.getElementById('st-absent').checked && !doc.getElementById('absent-fields').hidden && doc.getElementById('present-fields').hidden);
  check(g, 'existing Absent entry: reason is pre-filled', doc.getElementById('absence_reason').value === 'Holiday');
  d.window.close();

  // ---- Confirmation dialogs
  g = 'JavaScript: confirmation dialogs';
  d = await open('entry.php?date=2026-12-02', stu4); doc = d.window.document;
  let form = doc.querySelector('#main form[method="post"]');
  const submitBtn = [...form.querySelectorAll('button')].find(b => b.value === 'submit'), saveBtn = [...form.querySelectorAll('button')].find(b => b.value === 'save'), delBtn = [...form.querySelectorAll('button')].find(b => b.value === 'delete');
  let t = trySubmit(d, form, submitBtn, false);
  check(g, 'Submit for review asks for confirmation and Cancel stops the submit', t.prevented === true && /Submit this entry for review/.test(t.confirms[0] || ''), JSON.stringify(t));
  t = trySubmit(d, form, submitBtn, true);
  check(g, 'Submit for review: OK lets the submit continue', t.prevented === false && t.confirms.length === 1, JSON.stringify(t));
  t = trySubmit(d, form, saveBtn, false);
  check(g, 'Save draft does not ask for confirmation (not consequential)', t.confirms.length === 0 && t.prevented === false, JSON.stringify(t));
  t = trySubmit(d, form, delBtn, false);
  check(g, 'Delete entry asks for confirmation; Cancel stops the delete', t.prevented === true && /Delete this entry/.test(t.confirms[0] || ''), JSON.stringify(t));
  check(g, 'each button uses its own message (Submit and Delete differ)', submitBtn.getAttribute('data-confirm') !== delBtn.getAttribute('data-confirm'));
  d.window.close();

  const entryId = sql("SELECT id FROM attendance WHERE student_id=6 AND work_date='2026-12-05'");
  d = await open('review.php?id=' + entryId, sup2); doc = d.window.document; form = doc.querySelector('#main form[method="post"]');
  const ap = [...form.querySelectorAll('button')].find(b => b.value === 'approve'), rt = [...form.querySelectorAll('button')].find(b => b.value === 'return');
  t = trySubmit(d, form, ap, false); check(g, 'Approve asks for confirmation; Cancel stops it', t.prevented === true && /Approve this entry/.test(t.confirms[0] || ''), JSON.stringify(t));
  t = trySubmit(d, form, rt, false); check(g, 'Return to student asks for confirmation; Cancel stops it', t.prevented === true && /Return this entry/.test(t.confirms[0] || ''), JSON.stringify(t));
  t = trySubmit(d, form, ap, true); check(g, 'Approve: OK continues the submit', t.prevented === false, JSON.stringify(t));
  d.window.close();

  d = await open('day.php?date=2026-11-03', stu1); doc = d.window.document;
  const delForm = [...doc.querySelectorAll('form')].find(f => f.querySelector('input[value="delete_note"]'));
  t = trySubmit(d, delForm, delForm.querySelector('button'), false);
  check(g, 'Delete note asks for confirmation; Cancel stops it', t.prevented === true && /Delete this note/.test(t.confirms[0] || ''), JSON.stringify(t));
  const addForm = [...doc.querySelectorAll('form')].find(f => f.querySelector('input[value="add_note"]'));
  addForm.querySelector('textarea').value = 'A note';
  t = trySubmit(d, addForm, addForm.querySelector('button'), false);
  check(g, 'Add note does not ask for confirmation', t.confirms.length === 0 && t.prevented === false, JSON.stringify(t));
  d.window.close();

  d = await open('users.php?action=edit&id=8', admin); doc = d.window.document;
  const deact = [...doc.querySelectorAll('form')].find(f => f.querySelector('input[value="toggle_active"]'));
  t = trySubmit(d, deact, deact.querySelector('button'), false); check(g, 'Deactivate account asks for confirmation; Cancel stops it', t.prevented === true && /Deactivate this account/.test(t.confirms[0] || ''), JSON.stringify(t));
  const rst = [...doc.querySelectorAll('form')].find(f => f.querySelector('input[value="reset_password"]'));
  rst.querySelector('input[type=password]').value = 'Passw0rd123';
  t = trySubmit(d, rst, rst.querySelector('button'), false); check(g, 'Reset password asks for confirmation; Cancel stops it', t.prevented === true && /Reset this user/.test(t.confirms[0] || ''), JSON.stringify(t));
  d.window.close();

  // ---- Account form role toggle
  g = 'JavaScript: account form';
  d = await open('users.php?action=new', admin); doc = d.window.document;
  const sel = doc.getElementById('role'), box = doc.getElementById('student-fields');
  check(g, 'student fields visible by default (Student role)', !box.hidden);
  sel.value = 'supervisor'; sel.dispatchEvent(new d.window.Event('change', { bubbles: true }));
  check(g, 'choosing Supervisor hides the student/OJT fields', box.hidden);
  sel.value = 'student'; sel.dispatchEvent(new d.window.Event('change', { bubbles: true }));
  check(g, 'choosing Student shows them again', !box.hidden);
  d.window.close();

  // ---- Mobile navigation (Bootstrap offcanvas)
  g = 'JavaScript: mobile navigation';
  for (const [who, ck, items] of [['student', stu1, ['My attendance', 'Calendar']], ['supervisor', sup2, ['Review queue', 'My students']], ['admin', admin, ['Accounts', 'Activity log']]]) {
    d = await open('dashboard.php', ck); doc = d.window.document;
    const side = doc.getElementById('sidebar'), toggle = doc.querySelector('[data-bs-toggle="offcanvas"]'), close = doc.querySelector('[data-bs-dismiss="offcanvas"]');
    check(g, `${who}: Menu button targets the sidebar and the sidebar holds the role's links`, toggle && toggle.getAttribute('data-bs-target') === '#sidebar' && items.every(i => side.textContent.includes(i)) && !!close);
    toggle.click(); await sleep(700);
    const opened = side.classList.contains('show') || side.classList.contains('showing');
    if (who === 'student') {
      check(g, 'Bootstrap offcanvas opens when the Menu button is clicked (class show)', opened, side.className);
      close.click(); await sleep(700);
      check(g, 'Close button hides the menu again', !side.classList.contains('show'), side.className);
    } else check(g, `${who}: Menu button opens the offcanvas`, opened, side.className);
    d.window.close();
  }
  rec('JavaScript: mobile navigation', 'Real viewport behaviour: sidebar collapsing below 992px and the touch layout', 'SKIP', 'jsdom does not apply CSS media queries or layout; needs a real browser/phone (manual check)');

  fs.writeFileSync(require('path').join(process.env.OJT_TEST_OUT || require('os').tmpdir(), 'results_js.json'), JSON.stringify(results));
  console.log(`\nJS TOTAL ${results.length} failed ${results.filter(r => r[2] === 'FAIL').length} skipped ${results.filter(r => r[2] === 'SKIP').length}`);
  process.exit(0);
})().catch(e => { console.error('HARNESS ERROR', e); process.exit(1); });
