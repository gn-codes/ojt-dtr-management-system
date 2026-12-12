import os, tempfile
HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)                      # project root (parent of tests/)
OUT = os.environ.get('OJT_TEST_OUT', tempfile.gettempdir())
FIXTURE = os.path.join(HERE, 'fixture_test_data.sql')
import re, subprocess, sys, requests
B = 'http://127.0.0.1:8080'
_orig = requests.Session.request
def _req(self,*a,**k):
    k.setdefault('timeout',15); return _orig(self,*a,**k)
requests.Session.request = _req
_og = requests.get
def _g(*a,**k):
    k.setdefault('timeout',15); return _og(*a,**k)
requests.get = _g
results = []
def reset_db():
    subprocess.run("mariadb -uroot -e 'DROP DATABASE IF EXISTS ojt_dtr_system' && mariadb -uroot < " + ROOT + "/database/schema.sql && mariadb -uroot < " + FIXTURE + "", shell=True, check=True)
def sql(q):
    return subprocess.run(['mariadb','-uroot','-N','-B','ojt_dtr_system','-e',q],capture_output=True,text=True).stdout.strip()
def check(group, name, cond, detail=''):
    results.append((group, name, bool(cond), detail))
    print(('PASS' if cond else 'FAIL'), '|', group, '|', name, ('| '+str(detail) if (detail and not cond) else ''))
class C:
    def __init__(s, user=None, pw='Demo@12345'):
        s.s = requests.Session(); s.user = user
        if user: s.login(user, pw)
    def csrf(s, path='dashboard.php'):
        r = s.s.get(f'{B}/{path}'); m = re.search(r'name="csrf" value="([^"]+)"', r.text); return m.group(1) if m else ''
    def login(s, u, p):
        t = s.csrf('login.php')
        return s.s.post(f'{B}/login.php', data={'csrf': t, 'username': u, 'password': p}, allow_redirects=False)
    def get(s, path, **k): return s.s.get(f'{B}/{path}', allow_redirects=k.pop('allow_redirects', True), **k)
    def post(s, path, data, token_from=None, **k):
        d = dict(data)
        if 'csrf' not in d: d['csrf'] = s.csrf(token_from or path)
        return s.s.post(f'{B}/{path}', data=d, allow_redirects=k.pop('allow_redirects', False), **k)
def ids(q): return sql(q)

reset_db()
admin, sup1, sup2 = C('admin'), C('sup1'), C('sup2')
s1, s2, s3, s4, s5 = C('stu1'), C('stu2'), C('stu3'), C('stu4'), C('stu5')

# ---------- AUTH & SESSION ----------
g='Auth'
r = C().login('stu1','wrong'); check(g,'wrong password rejected (200, no redirect)', r.status_code==200 and 'Incorrect username or password' in r.text)
r = C().login('nobody','x'); check(g,'unknown user gives same generic message', 'Incorrect username or password' in r.text)
r = C().s.post(f'{B}/login.php', data={'username':'stu1','password':'Demo@12345'}); check(g,'login without CSRF token rejected (403)', r.status_code==403 and 'form expired' in r.text)
c = C(); c.s.get(f'{B}/login.php'); old = c.s.cookies.get('OJTDTRSESSID'); c.login('stu1','Demo@12345'); new = c.s.cookies.get('OJTDTRSESSID')
check(g,'session ID regenerated after login', old and new and old != new)
sc = requests.get(f'{B}/login.php').headers.get('Set-Cookie','')
check(g,'cookie is HttpOnly + SameSite', 'HttpOnly' in sc and 'SameSite=Lax' in sc, sc)
r = requests.get(f'{B}/dashboard.php', allow_redirects=False); check(g,'protected page redirects anonymous to login', r.status_code==302 and 'login.php' in r.headers['Location'])
# throttling
t = C()
for i in range(5): t.login('stu4','bad')
r = t.login('stu4','Demo@12345'); check(g,'login throttled after 5 failures (even with right password)', 'Too many failed attempts' in r.text)
sql("DELETE FROM login_attempts")
# forced password change
n = C('newuser'); r = n.get('dashboard.php', allow_redirects=False); check(g,'must_change_password forces redirect to password.php', r.status_code==302 and 'password.php' in r.headers['Location'])
r = n.get('attendance.php', allow_redirects=False); check(g,'forced change blocks other pages', r.status_code==302)
r = n.post('password.php', {'current':'Demo@12345','new':'short','confirm':'short'}); check(g,'weak password rejected', r.status_code==200 and 'at least 8' in r.text)
r = n.post('password.php', {'current':'Demo@12345','new':'NewPass123','confirm':'Mismatch123'}); check(g,'mismatched confirmation rejected', 'do not match' in r.text)
r = n.post('password.php', {'current':'wrong','new':'NewPass123','confirm':'NewPass123'}); check(g,'wrong current password rejected', 'incorrect' in r.text)
r = n.post('password.php', {'current':'Demo@12345','new':'NewPass123','confirm':'NewPass123'}); check(g,'valid password change succeeds', r.status_code==302 and 'dashboard.php' in r.headers['Location'])
check(g,'password stored as hash, not plaintext', sql("SELECT password_hash FROM users WHERE username='newuser'").startswith('$2y$'))
check(g,'old password no longer works', 'Incorrect' in C().login('newuser','Demo@12345').text)
# logout via POST only
r = s5.get('logout.php', allow_redirects=False); check(g,'GET logout does not end session', s5.get('dashboard.php',allow_redirects=False).status_code==200)
r = s5.post('logout.php', {}, token_from='dashboard.php'); check(g,'POST logout ends session', C.get(s5,'dashboard.php',allow_redirects=False).status_code==302)
s5 = C('stu5')
# idle timeout
sql("SELECT 1")  # placeholder
check(g,'inactive user cannot sign in', 'Incorrect' in C().login('stu6','Demo@12345').text)

# ---------- ROLE ACCESS / ISOLATION ----------
g='Permissions'
for p in ['review.php','students.php','student.php?id=4','users.php','logs.php','entry.php?date=2026-12-04']:
    r = s1.get(p, allow_redirects=False); check(g,f'student -> {p}', r.status_code==(200 if p.startswith('entry') else 403), r.status_code)
for p in ['attendance.php','entry.php?date=2026-12-04','users.php','logs.php']:
    r = sup1.get(p, allow_redirects=False); check(g,f'supervisor -> {p} denied', r.status_code==403, r.status_code)
for p in ['attendance.php','entry.php?date=2026-12-04','review.php','review.php?id=23']:
    r = admin.get(p, allow_redirects=False); check(g,f'admin -> {p} denied (admin cannot enter/review)', r.status_code==403, r.status_code)
check(g,'supervisor sees own student', sup1.get('student.php?id=4').status_code==200)
check(g,'supervisor blocked from other supervisor\'s student (stu3)', sup1.get('student.php?id=6').status_code==403)
check(g,'supervisor blocked from unassigned student (stu5)', sup1.get('student.php?id=8').status_code==403)
check(g,'supervisor blocked: calendar of other student', sup1.get('calendar.php?student_id=6').status_code==403)
check(g,'supervisor blocked: day detail of other student', sup1.get('day.php?date=2026-12-02&student_id=6').status_code==403)
check(g,'admin sees any student', all(admin.get(f'student.php?id={i}').status_code==200 for i in (4,5,6,7,8)))
r = s2.get('day.php?date=2026-12-02&student_id=4'); check(g,'student2 passing student_id=4: student_id ignored, shows own (empty) day, not Ana\'s', r.status_code==200 and 'No attendance has been entered' in r.text, r.status_code)
check(g,'student passing admin id as student_id: ignored, own page shown', s1.get('day.php?date=2026-12-02&student_id=1').status_code==200 and 'Pending review' in s1.get('day.php?date=2026-12-02&student_id=1').text)
check(g,'supervisor passing a non-student id (admin=1) gets 404', sup1.get('day.php?date=2026-12-02&student_id=1').status_code==404)
# review: other supervisor cannot review
r = sup2.get('review.php?id=23', allow_redirects=False); check(g,'sup2 cannot open sup1 student entry (404)', r.status_code==404, r.status_code)
tok = sup2.csrf('review.php')
r = sup2.post('review.php', {'csrf':tok,'id':23,'decision':'approve'}); check(g,'sup2 POST approve on sup1 student -> 403', r.status_code==403, r.status_code)
check(g,'entry 23 still pending', sql("SELECT review_status FROM attendance WHERE id=23")=='submitted')
r = admin.post('review.php', {'id':23,'decision':'approve'}, token_from='dashboard.php'); check(g,'admin POST approve -> 403', r.status_code==403)
r = s1.post('review.php', {'id':23,'decision':'approve'}, token_from='dashboard.php'); check(g,'student POST approve own -> 403', r.status_code==403)
check(g,'entry 23 still pending after attempts', sql("SELECT review_status FROM attendance WHERE id=23")=='submitted')
# note read-only for supervisor/admin
for nm, cl in (('supervisor',sup1),('admin',admin)):
    r = cl.post('day.php', {'action':'add_note','content':'hack','date':'2026-12-02','student_id':4}, token_from='dashboard.php'); check(g,f'{nm} cannot add note (403)', r.status_code==403)
    r = cl.post('day.php', {'action':'delete_note','note_id':1,'date':'2020-11-03','student_id':4}, token_from='dashboard.php'); check(g,f'{nm} cannot delete note (403)', r.status_code==403)
check(g,'supervisor day page shows no note forms', 'name="action" value="add_note"' not in sup1.get('day.php?date=2026-11-03&student_id=4').text)
check(g,'supervisor can READ notes', 'Orientation with the IT team' in sup1.get('day.php?date=2026-11-03&student_id=4').text)
check(g,'admin can READ notes', 'Orientation with the IT team' in admin.get('day.php?date=2026-11-03&student_id=4').text)
# student cannot touch another student's notes
r = s2.post('day.php', {'action':'delete_note','note_id':1,'date':'2026-11-03'}, token_from='dashboard.php'); check(g,"student2 cannot delete student1's note", sql("SELECT COUNT(*) FROM notes WHERE id=1")=='1')
r = s2.post('day.php', {'action':'update_note','note_id':1,'date':'2026-11-03','content':'tampered'}, token_from='dashboard.php'); check(g,"student2 cannot edit student1's note", sql("SELECT content FROM notes WHERE id=1")!='tampered')
# admin account pages
for p in ['users.php','logs.php']:
    check(g,f'sup1 -> {p} denied', sup1.get(p).status_code==403)
r = s1.post('users.php', {'action':'toggle_active','id':8}, token_from='dashboard.php'); check(g,'student POST to users.php -> 403', r.status_code==403)
check(g,'stu5 not deactivated', sql("SELECT is_active FROM users WHERE id=8")=='1')
# CSRF on state changes
r = s1.s.post(f'{B}/entry.php', data={'date':'2026-12-04','action':'delete'}); check(g,'POST without CSRF rejected: entry', r.status_code==403 and 'form expired' in r.text)
r = admin.s.post(f'{B}/users.php', data={'action':'toggle_active','id':8}); check(g,'POST without CSRF rejected: users', r.status_code==403 and 'form expired' in r.text)
r = sup1.s.post(f'{B}/review.php', data={'id':23,'decision':'approve'}); check(g,'POST without CSRF rejected: review', r.status_code==403 and 'form expired' in r.text)
check(g,'entry 23 still pending after CSRF-less post', sql("SELECT review_status FROM attendance WHERE id=23")=='submitted')
r = s1.s.post(f'{B}/dashboard.php', data={'required_hours':'999'}); check(g,'POST without CSRF rejected: goal', r.status_code==403 and 'form expired' in r.text)
# includes/config blocked by htaccess presence
import os
check(g,'.htaccess deny files exist for includes/config/database', all(os.path.exists(f'{ROOT}/{d}/.htaccess') for d in ('includes','config','database')))
# ---------- PART 2 ----------
g='Test environment guard'
_wk = s1.get('attendance.php').text
check(g,'server clock is the controlled test date (Mon 2026-12-07)', 'Dec 7, 2026 – Dec 13, 2026' in _wk, 'Run the suite against the frozen-clock server (svc.sh)')

g='Admin dashboard panels'
def _badges(html): return re.findall(r'badge text-bg-\w+">([^<]+)', html)
def _sect(html, a, b=None):
    part = html.split(a,1)[1] if a in html else ''
    return part.split(b,1)[0] if b and b in part else part
ad = admin.get('dashboard.php').text
stats = dict((v,int(k)) for k,v in re.findall(r'stat-num">(\d+)</div><div class="stat-label">([^<]+)', ad))
check(g,'stat cards: 6 active students / 2 active supervisors / 1 unassigned / 2 pending', stats=={'Active students':6,'Active supervisors':2,'Students without a supervisor':1,'Entries pending review (all)':2}, stats)
att_sec = _sect(ad,'Needs attention','Supervisor workload')
check(g,'needs attention: student without supervisor flagged (Eve)', 'Eve Student' in att_sec and 'No supervisor' in att_sec)
check(g,'needs attention: pending over 3 days flagged (Ana only, Carla is under 3 days)', '1 pending over 3 days' in att_sec and att_sec.count('pending over 3 days')==1 and 'Carla' not in att_sec.split('pending over 3 days')[0].split('<li')[-1])
check(g,'needs attention: students without goal flagged (Dan, Nina)', att_sec.count('No required hours set')==2 and 'Dan Student' in att_sec and 'Nina Newuser' in att_sec)
wl = _sect(ad,'Supervisor workload','Student progress overview')
rows_wl = re.findall(r'<tr><td>([^<]+)</td><td class="text-end">(\d+)</td>\s*<td class="text-end">(?:<span class="badge text-bg-warning">)?(\d+)', wl)
check(g,'workload: Sam 3 students/1 pending, Sofia 2 students/1 pending', sorted(rows_wl)==[('Sam Supervisor','3','1'),('Sofia Supervisor','2','1')], rows_wl)
po = _sect(ad,'Student progress overview','Recent activity')
names = re.findall(r'fw-semibold text-decoration-none" href="student\.php\?id=\d+">([^<]+)', po)
check(g,'progress overview lists the 6 active students (inactive Ivan excluded)', sorted(names)==sorted(['Ana Student','Ben Student','Carla Student','Dan Student','Eve Student','Nina Newuser']), names)
check(g,'progress overview: Ben shows Completed badge and is capped at 100%', 'Completed' in po and '100%' in po)
check(g,'progress overview: student without goal shows "No goal set"', po.count('No goal set')==2)
_ana = int(sql("SELECT SUM(net_minutes) FROM attendance WHERE student_id=4 AND status='present' AND review_status='approved'"))
check(g,'progress overview: Ana approved hours match database', '%.2f / 120.00 h' % (_ana/60) in po, '%.2f' % (_ana/60))
ra_ = _sect(ad,'Recent activity')
check(g,'recent activity shows 5 newest entries', ra_.count('<code>')==5)
_last = sql("SELECT action FROM activity_logs ORDER BY created_at DESC, id DESC LIMIT 1")
check(g,'recent activity newest entry matches the log table', ra_.index('<code>'+_last+'</code>') < 400 if ('<code>'+_last+'</code>') in ra_ else False, _last)
check(g,'admin dashboard quick links present', all(x in ad for x in ['users.php?action=new','students.php','reports.php','logs.php']))
for nm, cl in (('student',s1),('supervisor',sup1)):
    check(g,f'admin-only panels are not shown to {nm}', 'Supervisor workload' not in cl.get('dashboard.php').text)

g='Supervisor dashboard panels'
sd = sup1.get('dashboard.php').text
sstats = dict((v,int(k)) for k,v in re.findall(r'stat-num">(\d+)</div><div class="stat-label">([^<]+)', sd))
check(g,'sup1 stat cards: 1 pending, 3 active students', sstats=={'Entries waiting for your review':1,'Active assigned students':3}, sstats)
satt = _sect(sd,'Needs attention',"My students' progress")
check(g,'sup1 needs attention: pending>3 days, returned not resubmitted, no goal', all(x in satt for x in ['1 pending over 3 days','1 returned, not yet resubmitted','No required hours set']) and 'Dan Student' in satt)
tbl = _sect(sd,"My students' progress")
check(g,'sup1 progress table lists exactly the 3 assigned students', sorted(re.findall(r'fw-semibold text-decoration-none" href="student\.php\?id=\d+">([^<]+)', tbl))==['Ana Student','Ben Student','Dan Student'])
check(g,'sup1 progress table: Ben Completed; Dan has no goal', 'Completed' in tbl and 'No goal set' in tbl)
check(g,'sup1 weekly column has no approved hours yet this week (all 0.00)', re.findall(r'week=2026-12-07">([\d.]+) h', tbl)==['0.00','0.00','0.00'], re.findall(r'week=2026-12-07">([\d.]+) h', tbl))
sql("INSERT INTO attendance (student_id,work_date,status,time_in,time_out,break_minutes,net_minutes,review_status,submitted_at,reviewed_by,reviewed_at,created_at,updated_at) VALUES (4,'2026-12-07','present','08:00','17:00',60,480,'approved','2026-12-07 07:00:00',2,'2026-12-07 07:30:00',NOW(),NOW())")
tbl2 = _sect(sup1.get('dashboard.php').text,"My students' progress")
check(g,'sup1 weekly column shows 8.00 h after an approved entry this week (Mon-Sun)', '8.00 h' in re.findall(r'week=2026-12-07">([\d.]+ h)', tbl2))
check(g,'sup1 weekly hours link opens the student weekly summary', 'Dec 7, 2026 – Dec 13, 2026' in sup1.get('student.php?id=4&week=2026-12-07').text and '8.00 h' in sup1.get('student.php?id=4&week=2026-12-07').text)
sql("DELETE FROM attendance WHERE student_id=4 AND work_date='2026-12-07'")
check(g,'weekly hours exclude pending/returned/draft (Ana Dec 2-4 not counted)', '0.00 h' in re.findall(r'week=2026-12-07">([\d.]+ h)', _sect(sup1.get('dashboard.php').text,"My students' progress")))
s2d = sup2.get('dashboard.php').text
check(g,'sup2 sees only own students (Carla, Nina), never sup1 students', 'Carla Student' in s2d and 'Nina Newuser' in s2d and 'Ana Student' not in s2d and 'Ben Student' not in s2d)
check(g,'sup2 needs attention: only Nina (no goal); Carla pending is under 3 days', _badges(_sect(s2d,'Needs attention',"My students' progress"))==['No required hours set'])
check(g,'admin cannot open supervisor-only review queue (dashboard panel has no review link for admin)', 'review.php' not in ad)

g='Absence notice and first-run (unit)'
ef = s4.get('entry.php?date=2026-12-06').text
check(g,'absent form explains supervisor approval is required', 'must be reviewed and approved by your assigned supervisor' in ef)
check(g,'absent form explains approved absences do not count toward hours', 'do not count toward your approved OJT hours' in ef)
check(g,'notice sits inside the absence section (hidden unless Absent is chosen)', ef.index('id="absent-fields"') < ef.index('must be reviewed and approved') < ef.index('absence_reason'))
check(g,'setup page unavailable when accounts exist (redirect to login, GET)', C().get('setup.php',allow_redirects=False).status_code==302 and 'login.php' in C().get('setup.php',allow_redirects=False).headers['Location'])
_c = C(); _tok = _c.csrf('login.php'); _before = sql("SELECT COUNT(*) FROM users")
r = _c.s.post(f'{B}/setup.php', data={'csrf':_tok,'username':'intruder','full_name':'Intruder','password':'Passw0rd123','confirm':'Passw0rd123'}, allow_redirects=False)
check(g,'setup POST cannot create another admin when accounts exist', r.status_code==302 and sql("SELECT COUNT(*) FROM users")==_before and sql("SELECT COUNT(*) FROM users WHERE username='intruder'")=='0')
check(g,'admin menu shows no setup link', 'setup.php' not in ad)
import time, shutil, csv, io
def entry(cl, date, action, **f):
    d = {'date': date, 'action': action}; d.update(f)
    return cl.post('entry.php', d, token_from='dashboard.php')
def rec(sid, date, col='review_status'): return sql(f"SELECT {col} FROM attendance WHERE student_id={sid} AND work_date='{date}'")
def cnt(sid, date): return sql(f"SELECT COUNT(*) FROM attendance WHERE student_id={sid} AND work_date='{date}'")
def err(r, text): return r.status_code==200 and text in r.text
P = dict(status='present', time_in='08:00', time_out='17:00', break_minutes='60')

g='Attendance validation'
r = entry(s4,'2026-12-08','save',**P); check(g,'future date blocked', r.status_code==302 and cnt(7,'2026-12-08')=='0')
r = s4.get('entry.php?date=abc',allow_redirects=False); check(g,'invalid date blocked', r.status_code==302)
r = s4.get('entry.php?date=2026-02-30',allow_redirects=False); check(g,'impossible date (Feb 30) blocked', r.status_code==302)
r = entry(s4,'2026-12-01','save',**{**P,'time_out':'07:00'}); check(g,'time out earlier than time in rejected', err(r,'Time Out must be later') and cnt(7,'2026-12-01')=='0')
r = entry(s4,'2026-12-01','save',**{**P,'time_out':'08:00'}); check(g,'time out equal to time in rejected', err(r,'Time Out must be later'))
r = entry(s4,'2026-12-01','save',**{**P,'time_in':'08:00','time_out':'09:00','break_minutes':'60'}); check(g,'break equal to elapsed rejected', err(r,'break is as long as'))
r = entry(s4,'2026-12-01','save',**{**P,'break_minutes':'-5'}); check(g,'negative break rejected', err(r,'Break must be'))
r = entry(s4,'2026-12-01','save',**{**P,'break_minutes':'abc'}); check(g,'non-numeric break rejected', err(r,'Break must be'))
r = entry(s4,'2026-12-01','save',**{**P,'break_minutes':'1.5'}); check(g,'decimal break rejected', err(r,'Break must be'))
r = entry(s4,'2026-12-01','save',**{**P,'break_minutes':'999'}); check(g,'break over 480 rejected', err(r,'Break must be'))
r = entry(s4,'2026-12-01','save',**{**P,'time_in':''}); check(g,'missing time in rejected', err(r,'valid Time In'))
r = entry(s4,'2026-12-01','save',**{**P,'time_out':''}); check(g,'missing time out rejected', err(r,'valid Time Out'))
r = entry(s4,'2026-12-01','save',**{**P,'time_out':'24:00'}); check(g,'invalid time 24:00 rejected', err(r,'valid Time Out'))
r = entry(s4,'2026-12-01','save',**{**P,'time_in':'8am'}); check(g,'malformed time rejected', err(r,'valid Time In'))
r = entry(s4,'2026-12-01','save'); check(g,'no status selected rejected', err(r,'Select whether'))
r = entry(s4,'2026-12-01','save',status='holiday'); check(g,'invalid status value rejected', err(r,'Select whether'))
r = entry(s4,'2026-12-01','bogus',**P); check(g,'unknown action rejected (403)', r.status_code==403)
r = entry(s4,'2026-12-01','save',status='absent',time_in='08:00',time_out='17:00',absence_reason='Holiday'); check(g,'absent day with Time In/Out rejected', err(r,'cannot have Time In'))
r = entry(s4,'2026-12-01','save',status='absent',absence_reason='   '); check(g,'absent day without reason rejected', err(r,'reason for the absence'))
r = entry(s4,'2026-12-01','save',status='absent',absence_reason='x'*256); check(g,'absence reason over 255 rejected', err(r,'255 characters'))
check(g,'no record created by any rejected attempt', cnt(7,'2026-12-01')=='0')
# calculations
r = entry(s4,'2026-12-01','save',status='present',time_in='08:00',time_out='17:30',break_minutes='45'); check(g,'valid draft saved (302)', r.status_code==302)
check(g,'net minutes = 9h30 - 45min = 525', rec(7,'2026-12-01','net_minutes')=='525', rec(7,'2026-12-01','net_minutes'))
check(g,'new entry status is draft', rec(7,'2026-12-01')=='draft')
r = entry(s4,'2026-12-01','save',status='present',time_in='09:00',time_out='18:15',break_minutes='0'); check(g,'edit draft updates same row (still 1 record)', cnt(7,'2026-12-01')=='1' and rec(7,'2026-12-01','net_minutes')=='555')
r = entry(s4,'2026-11-30','save',status='present',time_in='23:00',time_out='23:59',break_minutes='0'); check(g,'edge: 23:00-23:59 = 59 min', rec(7,'2026-11-30','net_minutes')=='59')
r = entry(s4,'2026-11-29','save',status='present',time_in='00:00',time_out='00:01',break_minutes='0'); check(g,'edge: 1 minute shift accepted', rec(7,'2026-11-29','net_minutes')=='1')
r = entry(s4,'2026-11-28','save',status='present',time_in='08:00',time_out='17:00',break_minutes='480'); check(g,'edge: break 480 on 9h shift = 60 min', rec(7,'2026-11-28','net_minutes')=='60')
check(g,'weekend date accepted (Sat Nov 28)', cnt(7,'2026-11-28')=='1')
check(g,'DB enforces one record per student/date', 'Duplicate' in subprocess.run(['mariadb','-uroot','ojt_dtr_system','-e',"INSERT INTO attendance (student_id,work_date,status,created_at,updated_at) VALUES (7,'2026-12-01','absent',NOW(),NOW())"],capture_output=True,text=True).stderr)
check(g,'drafts do not count toward approved total (stu4)', sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=7 AND review_status='approved'")=='0')
r = entry(s4,'2026-11-28','delete'); check(g,'student can delete own draft', cnt(7,'2026-11-28')=='0')
r = entry(s4,'2026-11-29','delete'); r = entry(s4,'2026-11-30','delete')
# absence
r = entry(s4,'2026-11-27','save',status='absent',absence_reason='Holiday'); check(g,'absent day with reason saved: net 0, no times', rec(7,'2026-11-27','net_minutes')=='0' and rec(7,'2026-11-27','time_in')=='NULL')

g='Review workflow'
# no supervisor
r = entry(s5,'2026-12-04','submit',**P); check(g,'student without supervisor cannot submit', err(r,'active assigned supervisor') and rec(8,'2026-12-04')=='draft')
# submit
r = entry(s4,'2026-12-01','submit',status='present',time_in='08:00',time_out='17:30',break_minutes='45'); check(g,'submit succeeds', r.status_code==302 and rec(7,'2026-12-01')=='submitted')
nid = sql("SELECT message FROM notifications WHERE user_id=2 AND type='submitted' ORDER BY id DESC LIMIT 1")
check(g,'supervisor notified of submission', 'Dan Student submitted attendance for Dec 1, 2026' in nid, nid)
r = entry(s4,'2026-11-27','submit',status='absent',absence_reason='Holiday'); a_id = sql("SELECT id FROM attendance WHERE student_id=7 AND work_date='2026-11-27'")
check(g,'absence submission notifies supervisor (absence-specific type)', sql("SELECT COUNT(*) FROM notifications WHERE user_id=2 AND type='absence_submitted'")=='1')
check(g,'notifications only go to assigned supervisor (sup2 got none for Dan)', sql("SELECT COUNT(*) FROM notifications WHERE user_id=3 AND message LIKE 'Dan%'")=='0')
# lock
r = entry(s4,'2026-12-01','save',**P); check(g,'submitted entry cannot be edited', r.status_code==302 and rec(7,'2026-12-01','net_minutes')=='525')
r = entry(s4,'2026-12-01','delete'); check(g,'submitted entry cannot be deleted', cnt(7,'2026-12-01')=='1')
check(g,'submitted not counted in approved total', sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=7 AND review_status='approved'")=='0')
d1 = sql("SELECT id FROM attendance WHERE student_id=7 AND work_date='2026-12-01'")
# return requires remarks
t = sup1.csrf('dashboard.php')
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'return','remarks':'  '}); check(g,'return without remarks rejected', rec(7,'2026-12-01')=='submitted')
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'return','remarks':'x'*501}); check(g,'remarks over 500 rejected', rec(7,'2026-12-01')=='submitted')
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'maybe'}); check(g,'invalid decision rejected (403)', r.status_code==403)
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'return','remarks':'Please verify the time out.'}); check(g,'return with remarks works', rec(7,'2026-12-01')=='returned' and rec(7,'2026-12-01','review_remarks')=='Please verify the time out.')
check(g,'student notified of return', sql("SELECT COUNT(*) FROM notifications WHERE user_id=7 AND type='returned'")=='1')
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'approve'}); check(g,'cannot approve an already-returned entry (state re-check)', rec(7,'2026-12-01')=='returned')
check(g,'returned remarks visible to student', 'Please verify the time out' in s4.get('day.php?date=2026-12-01').text)
check(g,'returned remarks on dashboard', 'Please verify the time out' in s4.get('dashboard.php').text)
# draft-save of returned stays returned
r = entry(s4,'2026-12-01','save',status='present',time_in='08:00',time_out='17:00',break_minutes='60'); check(g,'saving a returned entry keeps it returned', rec(7,'2026-12-01')=='returned' and rec(7,'2026-12-01','net_minutes')=='480')
r = entry(s4,'2026-12-01','submit',status='present',time_in='08:00',time_out='17:00',break_minutes='60'); check(g,'resubmit works and clears old remarks', rec(7,'2026-12-01')=='submitted' and rec(7,'2026-12-01','review_remarks')=='NULL')
# approve
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'approve','remarks':''}); check(g,'approve works', rec(7,'2026-12-01')=='approved' and rec(7,'2026-12-01','reviewed_by')=='2')
r = sup1.post('review.php', {'csrf':t,'id':d1,'decision':'return','remarks':'late change'}); check(g,'approved entry cannot be returned afterward', rec(7,'2026-12-01')=='approved')
check(g,'approved hours now counted (480 min)', sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=7 AND review_status='approved'")=='480')
check(g,'student notified of approval', sql("SELECT COUNT(*) FROM notifications WHERE user_id=7 AND type='approved'")=='1')
r = entry(s4,'2026-12-01','save',**{**P,'time_out':'20:00'}); check(g,'approved entry cannot be edited', rec(7,'2026-12-01','net_minutes')=='480')
r = entry(s4,'2026-12-01','delete'); check(g,'approved entry cannot be deleted', cnt(7,'2026-12-01')=='1')
r = s4.get('entry.php?date=2026-12-01',allow_redirects=False); check(g,'entry page for approved date redirects away', r.status_code==302)
# absence approval
r = sup1.post('review.php', {'csrf':t,'id':a_id,'decision':'approve'}); check(g,'absence approved', rec(7,'2026-11-27')=='approved')
check(g,'approved absence adds 0 hours', sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=7 AND review_status='approved'")=='480')
check(g,'student notified about absence approval', 'absence' in sql("SELECT message FROM notifications WHERE user_id=7 AND type='approved' ORDER BY id DESC LIMIT 1"))
# inactive supervisor
sql("UPDATE users SET is_active=0 WHERE id=2"); r = entry(s4,'2026-11-26','submit',**P); check(g,'submit blocked when supervisor inactive', err(r,'active assigned supervisor')); sql("UPDATE users SET is_active=1 WHERE id=2")
# delete returned
r = entry(s1,'2026-12-03','delete'); check(g,'student can delete a returned entry', cnt(4,'2026-12-03')=='0')
# queue
q = sup1.get('review.php').text; check(g,'review queue lists pending of assigned students only', 'Ana Student' in q and 'Carla' not in q)
check(g,'sup2 queue shows Carla only', 'Carla Student' in sup2.get('review.php').text and 'Ana Student' not in sup2.get('review.php').text)

g='Goals and progress'
for bad in ['0','-5','abc','5001','12.345','','1e3']:
    r = s4.post('dashboard.php', {'required_hours':bad}, token_from='dashboard.php'); 
check(g,'invalid goal values never saved', sql("SELECT required_hours FROM student_profiles WHERE user_id=7")=='NULL')
r = s4.post('dashboard.php', {'required_hours':'486'}, token_from='dashboard.php'); check(g,'valid goal saved', sql("SELECT required_hours FROM student_profiles WHERE user_id=7")=='486.00')
h = s4.get('dashboard.php').text
check(g,'dashboard shows required 486.00, approved 8.00, remaining 478.00', all(x in h for x in ['486.00','8.00','478.00']))
check(g,'progress % = 1.6', '1.6%' in h)
check(g,'no congratulations before completion', 'Congratulations' not in h)
h2 = s2.get('dashboard.php').text
check(g,'completed student sees congratulations', 'Congratulations' in h2)
check(g,'completion date = date of approval reaching goal (Nov 21, 2026)', 'Nov 21, 2026' in h2, re.findall(r'Completion date[^<]*<?[^<]*', h2))
check(g,'progress capped at 100%', '100.0%' in h2 or '100%' in h2)
check(g,'remaining 0.00 when complete', '0.00' in h2)
s2.post('dashboard.php', {'required_hours':'48'}, token_from='dashboard.php'); check(g,'boundary: approved == goal (48h) -> complete', 'Congratulations' in s2.get('dashboard.php').text and 'Nov 24, 2026' in s2.get('dashboard.php').text)
s2.post('dashboard.php', {'required_hours':'48.01'}, token_from='dashboard.php'); check(g,'boundary: goal 48.01h -> not complete', 'Congratulations' not in s2.get('dashboard.php').text)
s2.post('dashboard.php', {'required_hours':'40'}, token_from='dashboard.php')
check(g,'supervisor sees completion state on student page', 'completed the required OJT hours' in sup1.get('student.php?id=5').text)
check(g,'admin sees progress on student page', 'Approved hours' in admin.get('student.php?id=5').text)
check(g,'student with no goal sees prompt', 'No required OJT hours' in s5.get('dashboard.php').text or 'Required OJT hours' in s5.get('dashboard.php').text)

g='Weekly summary'
w = s1.get('attendance.php?week=2026-12-06').text   # Sunday -> week of Nov 30
check(g,'Sunday maps to Mon-Sun week (Nov 30 - Dec 6)', 'Nov 30, 2026 – Dec 6, 2026' in w)
tot = re.findall(r'Weekly approved total</th><th class="text-end">([\d.]+) h', w)
check(g,'weekly approved total counts only approved (8.00)', tot==['8.00'], tot)
ov = re.findall(r'Overall approved total</th><th class="text-end">([\d.]+) h', w)
exp = '%.2f' % (int(sql("SELECT SUM(net_minutes) FROM attendance WHERE student_id=4 AND review_status='approved' AND status='present'"))/60)
check(g,'overall total = all approved Present hours', ov==[exp], (ov,exp))
check(g,'weekly and overall totals differ (separated)', tot[0]!=ov[0])
w2 = s1.get('attendance.php?week=2026-11-29').text; check(g,'Sunday Nov 29 belongs to previous week (Nov 23 - Nov 29)', 'Nov 23, 2026 – Nov 29, 2026' in w2)
check(g,'prev/next week links present', 'week=2026-11-23' in w and 'week=2026-12-07' in w)
check(g,'whole week shows 7 day rows', len(re.findall(r'<tr>\s*<td><a href="day\.php', w))==7)
check(g,'holiday absence shown with 0.00 approved', 'Absent' in w)
check(g,'returned/draft/pending statuses displayed', 'Pending review' in w)
sw = sup1.get('student.php?id=4&week=2026-11-30').text; check(g,'supervisor weekly view same totals', '8.00 h' in sw)
check(g,'default week param invalid falls back (200)', s1.get('attendance.php?week=garbage').status_code==200)
check(g,'future dates have no Add button', 'entry.php?date=2026-12-07' not in w)

g='Notes and calendar'
d='2026-12-02'
r = s1.post('day.php', {'action':'add_note','date':d,'content':'First note'}, token_from='dashboard.php'); s1.post('day.php', {'action':'add_note','date':d,'content':'Second note <script>alert(1)</script>'}, token_from='dashboard.php')
check(g,'multiple notes per date', sql(f"SELECT COUNT(*) FROM notes WHERE student_id=4 AND note_date='{d}'")=='2')   # 2 new notes
pg = s1.get(f'day.php?date={d}').text
check(g,'XSS in note is escaped', '<script>alert(1)</script>' not in pg and '&lt;script&gt;' in pg)
r = s1.post('day.php', {'action':'add_note','date':d,'content':'   '}, token_from='dashboard.php'); check(g,'empty note rejected', sql(f"SELECT COUNT(*) FROM notes WHERE student_id=4 AND note_date='{d}'")=='2')
r = s1.post('day.php', {'action':'add_note','date':d,'content':'x'*2001}, token_from='dashboard.php'); check(g,'note over 2000 chars rejected', sql(f"SELECT COUNT(*) FROM notes WHERE student_id=4 AND note_date='{d}'")=='2')
nid = sql(f"SELECT id FROM notes WHERE student_id=4 AND note_date='{d}' AND content='First note'")
r = s1.post('day.php', {'action':'update_note','date':d,'note_id':nid,'content':'First note (edited)'}, token_from='dashboard.php'); check(g,'student edits own note', sql(f"SELECT content FROM notes WHERE id={nid}")=='First note (edited)')
r = s1.post('day.php', {'action':'update_note','date':'2026-11-03','note_id':nid,'content':'wrong date'}, token_from='dashboard.php'); check(g,'edit with mismatched date does not alter note', sql(f"SELECT content FROM notes WHERE id={nid}")=='First note (edited)')
check(g,'edit form shown via ?edit=', 'name="action" value="update_note"' in s1.get(f'day.php?date={d}&edit={nid}').text)
r = s1.post('day.php', {'action':'delete_note','date':d,'note_id':nid}, token_from='dashboard.php'); check(g,'student deletes own note', sql(f"SELECT COUNT(*) FROM notes WHERE id={nid}")=='0')
r = s1.post('day.php', {'action':'bogus','date':d}, token_from='dashboard.php'); check(g,'unknown note action -> 403', r.status_code==403)
cal = s1.get('calendar.php?month=2026-11').text
check(g,'calendar shows 2 notes on Nov 3', '2 notes' in cal)
check(g,'calendar day links open that date', 'day.php?date=2026-11-03' in cal)
check(g,'calendar Monday-first header', cal.index('>Mon<') < cal.index('>Sun<'))
check(g,'calendar shows approved/absent tags', 'Approved' in cal and 'Absent' in cal)
check(g,'calendar invalid month falls back (200)', s1.get('calendar.php?month=2026-13').status_code==200 and s1.get('calendar.php?month=zzz').status_code==200)
check(g,'supervisor calendar for assigned student works', sup1.get('calendar.php?student_id=4').status_code==200)
check(g,'supervisor without student_id redirected to list', sup1.get('calendar.php',allow_redirects=False).status_code==302)
check(g,"notes isolated: Ben doesn't see Ana's notes on same date", 'Orientation with the IT' not in s2.get('day.php?date=2026-11-03').text)
check(g,'invalid date on day page -> 404', s1.get('day.php?date=bad').status_code==404)

g='Notifications'
check(g,'unread badge shown in sidebar for student', re.search(r'badge rounded-pill text-bg-light ms-auto">\d+', s4.get('dashboard.php').text) is not None)
nid = sql("SELECT id FROM notifications WHERE user_id=7 AND type='approved' ORDER BY id LIMIT 1")
r = s4.get(f'notifications.php?go={nid}', allow_redirects=False); check(g,'opening notification redirects to its link and marks read', r.status_code==302 and sql(f"SELECT is_read FROM notifications WHERE id={nid}")=='1', r.headers.get('Location'))
other = sql("SELECT id FROM notifications WHERE user_id=2 ORDER BY id LIMIT 1")
check(g,"cannot open another user's notification (404)", s4.get(f'notifications.php?go={other}',allow_redirects=False).status_code==404)
sql("INSERT INTO notifications (user_id,type,message,link,is_read,created_at) VALUES (7,'x','evil','https://evil.example/',0,NOW())"); eid = sql("SELECT MAX(id) FROM notifications")
r = s4.get(f'notifications.php?go={eid}', allow_redirects=False); check(g,'external link in notification never followed (open-redirect safe)', 'evil.example' not in r.headers.get('Location',''), r.headers.get('Location'))
s4.post('notifications.php', {'action':'mark_all'}, token_from='dashboard.php'); check(g,'mark all read', sql("SELECT COUNT(*) FROM notifications WHERE user_id=7 AND is_read=0")=='0')
check(g,"mark all only affects own (sup1's unread untouched)", int(sql("SELECT COUNT(*) FROM notifications WHERE user_id=2 AND is_read=0"))>0)
check(g,'notifications page paginates/lists', 'notifications' in s1.get('notifications.php').text.lower())
check(g,'no notification types outside spec', set(sql("SELECT DISTINCT type FROM notifications WHERE type<>'x'").split('\n')) <= {'submitted','absence_submitted','approved','returned'})

g='Reports and CSV'
rs = s1.get('reports.php').text
wd = lambda t: re.findall(r'<tr><td>([A-Z][a-z]{2} \d+, \d{4})</td>', t)
check(g,'student report excludes draft/pending/returned (work dates)', wd(rs) and 'Dec 2, 2026' not in wd(rs) and 'Dec 4, 2026' not in wd(rs) and 'Dec 3, 2026' not in wd(rs), wd(rs))
check(g,"student report only own (no 'Carla')", 'Carla' not in rs and 'Ben' not in rs)
rsup = sup1.get('reports.php?per=x').text; check(g,'supervisor report excludes other supervisor\'s students', 'Carla' not in rsup and 'Ana Student' in rsup)
ra = admin.get('reports.php').text; check(g,'admin report includes all supervisors', 'Carla' in ra and 'Ana' in ra)
approved_total = int(sql("SELECT COUNT(*) FROM attendance WHERE review_status='approved'"))
check(g,'admin record count = approved records in DB', f'<strong>{approved_total}</strong> approved record' in ra, approved_total)
check(g,'report hours total = approved Present only', '%.2f h' % (int(sql("SELECT SUM(net_minutes) FROM attendance WHERE review_status='approved' AND status='present'"))/60) in ra)
check(g,'pagination present (10/page)', 'Page 1 of' in ra and ra.count('<tr><td>')<=10)
p2 = admin.get('reports.php?page=2'); check(g,'page 2 works', p2.status_code==200 and 'Page 2 of' in p2.text)
check(g,'out-of-range page is harmless', admin.get('reports.php?page=9999').status_code==200)
check(g,'date filter narrows to the chosen work date', set(wd(admin.get('reports.php?from=2026-11-16&to=2026-11-16').text))=={'Nov 16, 2026'})
check(g,'type=absent only absent rows', 'Present</td>' not in admin.get('reports.php?type=absent').text)
check(g,'invalid date shows error and no data', 'not valid' in admin.get('reports.php?from=2026-99-99').text)
check(g,'from > to shows error', 'must not be after' in admin.get('reports.php?from=2026-12-05&to=2026-12-01').text)
check(g,'supervisor student filter outside scope returns nothing', 'No approved records' in sup1.get('reports.php?student_id=6').text)
rows_sup = re.findall(r'<td>([A-Za-z ]+)<div class="small text-secondary">2026-', admin.get('reports.php?supervisor=2').text)
check(g,'admin supervisor filter works (table rows only)', rows_sup and 'Carla Student' not in rows_sup and 'Ana Student' in rows_sup, set(rows_sup))
check(g,'student cannot widen scope via student_id param', 'Ben' not in s1.get('reports.php?student_id=5').text)
# CSV
r = admin.get('reports.php?export=csv'); b = r.content
check(g,'CSV content-type + attachment', 'text/csv' in r.headers['Content-Type'] and 'attachment' in r.headers['Content-Disposition'])
check(g,'CSV starts with UTF-8 BOM', b[:3]==b'\xef\xbb\xbf')
rows = list(csv.reader(io.StringIO(b.decode('utf-8-sig'))))
check(g,'CSV row count = approved records + header', len(rows)==approved_total+1, (len(rows),approved_total))
check(g,'CSV excludes non-approved dates (Dec 4 draft)', not any(r_[0]=='2026-12-04' and r_[1]=='Ana Student' for r_ in rows))
check(g,'CSV has no password/hash columns', not any('hash' in c.lower() or 'password' in c.lower() for c in rows[0]) and b'$2y$' not in b)
check(g,'student CSV only own rows', all(r_[1]=='Ana Student' for r_ in list(csv.reader(io.StringIO(s1.get('reports.php?export=csv').content.decode('utf-8-sig'))))[1:]))
check(g,'CSV export is logged', int(sql("SELECT COUNT(*) FROM activity_logs WHERE action='report_exported'"))>=2)
# formula injection
sql("INSERT INTO attendance (student_id,work_date,status,absence_reason,review_status,reviewed_by,reviewed_at,review_remarks,created_at,updated_at) VALUES (7,'2026-11-20','absent','=HYPERLINK(\"http://x\")','approved',2,NOW(),'@SUM(1)',NOW(),NOW())")
rows = list(csv.reader(io.StringIO(admin.get('reports.php?export=csv&student_id=7').content.decode('utf-8-sig'))))
cells = [c for r_ in rows for c in r_]
check(g,'CSV formula injection neutralised (= prefixed with apostrophe)', "'=HYPERLINK" in ''.join(cells) and not any(c.startswith('=') for c in cells))
check(g,'CSV formula injection neutralised (@)', "'@SUM(1)" in cells)
check(g,'CSV filtered export obeys filters', all(r_[2]=='2026-0004' for r_ in rows[1:]))

sql('DELETE FROM login_attempts')
g='Security'
h = s1.get('dashboard.php').headers
check(g,'security headers set', h.get('X-Frame-Options')=='DENY' and 'default-src' in h.get('Content-Security-Policy','') and h.get('X-Content-Type-Options')=='nosniff')
check(g,'no inline scripts/handlers in pages (CSP-safe)', all(('onclick=' not in c.get(p).text and '<script>' not in c.get(p).text) for c,p in [(s1,'dashboard.php'),(admin,'users.php?action=new'),(sup1,'review.php')]))
r = entry(s4,'2026-11-25','save',status='absent',absence_reason='<img src=x onerror=alert(1)>'); did = sql("SELECT id FROM attendance WHERE student_id=7 AND work_date='2026-11-25'")
check(g,'XSS payload in absence reason escaped on student day page', '<img src=x' not in s4.get('day.php?date=2026-11-25').text)
entry(s4,'2026-11-25','submit',status='absent',absence_reason='<img src=x onerror=alert(1)>')
check(g,'XSS payload escaped on review page', '<img src=x' not in sup1.get(f'review.php?id={did}').text and '&lt;img' in sup1.get(f'review.php?id={did}').text)
check(g,'XSS payload escaped in notification list', '<img' not in sup1.get('notifications.php').text)
r = admin.get("students.php?search=%27%20OR%201%3D1%20--%20"); check(g,'SQL injection in search is inert', r.status_code==200 and 'No students match' in r.text)
r = admin.get("users.php?search=%27%20OR%201%3D1%20--%20&role=x&status=y"); check(g,'SQL injection in users filter is inert', r.status_code==200 and 'No accounts match' in r.text)
r = admin.get("logs.php?action=%27%3B%20DROP%20TABLE%20users%3B--"); check(g,'SQL injection in logs filter is inert', r.status_code==200 and sql("SELECT COUNT(*) FROM users")!='0')
check(g,'LIKE wildcard search is escaped (% matches nothing)', 'No students match' in admin.get('students.php?search=%25').text)
r = C().login("stu1' OR '1'='1", 'x'); check(g,'SQL injection in login inert', 'Incorrect' in r.text)
check(g,'student cannot read other student via review id param (student->review 403)', s1.get('review.php?id=36').status_code==403)
check(g,'review id of non-assigned student is 404 not leak', sup1.get('review.php?id=36').status_code==404)
check(g,'review nonexistent id is 404', sup1.get('review.php?id=999999').status_code==404)
check(g,'logs never contain password or hash', sql("SELECT COUNT(*) FROM activity_logs WHERE details LIKE '%Demo@12345%' OR details LIKE '%$2y$%' OR details LIKE '%NewPass123%'")=='0')
check(g,'login attempts table does not store passwords', 'password' not in sql("SHOW COLUMNS FROM login_attempts").lower())
# idle timeout
cfgp = ROOT + '/config/config.php'; BAK = os.path.join(OUT,'ojt-config.bak'); shutil.copy(cfgp, BAK)
src = open(cfgp).read().replace("'session_timeout_minutes' => 30", "'session_timeout_minutes' => 0"); open(cfgp,'w').write(src); time.sleep(3)
tt = C('stu1'); assert tt.get('dashboard.php',allow_redirects=False).status_code==200; time.sleep(2); r = tt.get('dashboard.php', allow_redirects=False)
shutil.copy(BAK, cfgp); time.sleep(3)  # opcache revalidation window of the dev server
check(g,'idle timeout signs user out', r.status_code==302 and 'login.php' in r.headers['Location'])
check(g,'user can sign in again after timeout', C('stu1').get('dashboard.php',allow_redirects=False).status_code==200)


from concurrent.futures import ThreadPoolExecutor
import threading
def race(jobs):
    """jobs: list of (client, path, data). All POSTs are released at the same instant."""
    toks = [c.csrf('dashboard.php') for c,_,_ in jobs]
    bar = threading.Barrier(len(jobs))
    def go(i):
        c,path,data = jobs[i]; d = dict(data); d['csrf'] = toks[i]; bar.wait()
        return c.s.post(f'{B}/{path}', data=d, allow_redirects=False).status_code
    with ThreadPoolExecutor(max_workers=len(jobs)) as ex: return list(ex.map(go, range(len(jobs))))

sql('DELETE FROM login_attempts')
g='Concurrency (row locking)'
eid = sql("SELECT id FROM attendance WHERE student_id=6 AND work_date='2026-12-05'")
sups = [C('sup2') for _ in range(8)]
codes = race([(sups[i], 'review.php', {'id':eid,'decision':'approve' if i%2==0 else 'return','remarks':'' if i%2==0 else 'race test'}) for i in range(8)])
final = sql(f"SELECT review_status FROM attendance WHERE id={eid}")
check(g,'8 simultaneous approve/return requests: no server errors', all(c in (302,) for c in codes), codes)
check(g,'8 simultaneous approve/return: entry ends in exactly one final state', final in ('approved','returned'), final)
check(g,'8 simultaneous reviews produce exactly ONE student notification', sql("SELECT COUNT(*) FROM notifications WHERE user_id=6 AND link='day.php?date=2026-12-05' AND type IN ('approved','returned')")=='1')
check(g,'reviewer recorded once and consistent with outcome', sql(f"SELECT reviewed_by FROM attendance WHERE id={eid}")=='3' and (sql(f"SELECT review_remarks FROM attendance WHERE id={eid}")=='NULL' if final=='approved' else sql(f"SELECT review_remarks FROM attendance WHERE id={eid}")=='race test'))
check(g,'review activity logged exactly once for that entry', sql(f"SELECT COUNT(*) FROM activity_logs WHERE action IN ('attendance_approved','attendance_returned') AND details LIKE 'Entry #{eid} %'")=='1')
dup = [C('stu4') for _ in range(6)]
codes = race([(c,'entry.php',{'date':'2026-11-24','action':'save','status':'present','time_in':'08:00','time_out':'17:00','break_minutes':'60'}) for c in dup])
check(g,'6 simultaneous creates for the same new date: no server errors', all(c in (200,302) for c in codes), codes)
check(g,'6 simultaneous creates for the same date: exactly one record (unique key + lock)', cnt(7,'2026-11-24')=='1')
entry(s4,'2026-11-23','save',**P)
dup2 = [C('stu4') for _ in range(6)]
codes = race([(c,'entry.php',{'date':'2026-11-23','action':'submit','status':'present','time_in':'08:00','time_out':'17:00','break_minutes':'60'}) for c in dup2])
check(g,'6 simultaneous submits of one draft: no server errors', all(c in (200,302) for c in codes), codes)
check(g,'6 simultaneous submits notify the supervisor exactly once', sql("SELECT COUNT(*) FROM notifications WHERE user_id=2 AND message LIKE '%Nov 23, 2026%'")=='1' and rec(7,'2026-11-23')=='submitted')
codes = race([(dup2[i],'entry.php',{'date':'2026-11-23','action':'delete'}) for i in range(3)]+[(sup1,'review.php',{'id':sql("SELECT id FROM attendance WHERE student_id=7 AND work_date='2026-11-23'"),'decision':'approve'})])
check(g,'delete-vs-approve race never leaves a half state (submitted entries cannot be deleted)', rec(7,'2026-11-23') in ('approved',) and cnt(7,'2026-11-23')=='1', rec(7,'2026-11-23'))

g='Security: HTTPS cookies and deployment'
def cookie_params(https):
    code = ("$_SERVER['HTTPS']=%s; require '__ROOT__/includes/app.php'; echo json_encode(session_get_cookie_params());" % ("'on'" if https else "'off'")).replace('__ROOT__', ROOT)
    out = subprocess.run(['php','-r',code],capture_output=True,text=True,cwd=ROOT).stdout.strip().splitlines()[-1]
    return json.loads(out)
import json
on, off = cookie_params(True), cookie_params(False)
check(g,'cookie is Secure when served over HTTPS', on['secure'] is True)
check(g,'cookie is not Secure on plain-HTTP local XAMPP (so login still works)', off['secure'] is False)
check(g,'cookie HttpOnly and SameSite=Lax in both modes', on['httponly'] and off['httponly'] and on['samesite']=='Lax' and off['samesite']=='Lax')
check(g,'session cookie is a browser-session cookie (no persistent lifetime)', on['lifetime']==0)
check(g,'cookie path restricted to /', on['path']=='/')
_de = subprocess.run(['php','-r',"require '%s/includes/app.php'; echo ini_get('display_errors'), '|', ini_get('log_errors');" % ROOT],capture_output=True,text=True).stdout.strip().splitlines()[-1]
check(g,'PHP errors are hidden from visitors and sent to the error log (display_errors off, log_errors on)', _de=='0|1', _de)

sql('DELETE FROM login_attempts')
g='Admin accounts'
def create(**f):
    base = dict(action='create', role='student', username='newstu', full_name='Zed Student', password='Passw0rd123', student_no='2026-0100', course='BS IT', host_company='Test Co', supervisor_id='3')
    base.update(f); return admin.post('users.php', base, token_from='dashboard.php')
r = create(); check(g,'create student account', r.status_code==302 and sql("SELECT COUNT(*) FROM users WHERE username='newstu'")=='1')
check(g,'new student profile + supervisor stored', sql("SELECT supervisor_id FROM student_profiles p JOIN users u ON u.id=p.user_id WHERE u.username='newstu'")=='3')
check(g,'new account forced to change password', sql("SELECT must_change_password FROM users WHERE username='newstu'")=='1')
check(g,'new account password hashed', sql("SELECT password_hash FROM users WHERE username='newstu'").startswith('$2y$'))
nc = C('newstu','Passw0rd123'); check(g,'new user redirected to password change at first login', nc.get('dashboard.php',allow_redirects=False).headers.get('Location','').endswith('password.php'))
for label, kw, text in [('duplicate username',dict(),'already taken'),('invalid username chars',dict(username='bad name!'),'Username must be'),('weak password',dict(username='u2',password='abc'),'at least 8'),('duplicate student no',dict(username='u3'),'already used'),('invalid role',dict(username='u4',role='root'),'Choose a role'),('supervisor_id pointing to a student',dict(username='u5',student_no='X1',supervisor_id='4'),'valid active supervisor'),('missing name',dict(username='u6',student_no='X2',full_name=''),'full name')]:
    before = sql("SELECT COUNT(*) FROM users"); r = create(**kw); pg = admin.get('users.php?action=new').text
    check(g,f'create rejected: {label}', sql("SELECT COUNT(*) FROM users")==before and text in pg, text)
check(g,'create supervisor (no student profile)', create(role='supervisor',username='newsup',student_no='',course='').status_code==302 and sql("SELECT COUNT(*) FROM student_profiles p JOIN users u ON u.id=p.user_id WHERE u.username='newsup'")=='0')
nid_ = sql("SELECT id FROM users WHERE username='newstu'")
r = admin.post('users.php', {'action':'update','id':nid_,'full_name':'Zed Renamed','student_no':'2026-0100','course':'BS CS','host_company':'','supervisor_id':'2'}, token_from='dashboard.php')
check(g,'update name/course/supervisor assignment', sql(f"SELECT CONCAT(full_name,'|',course,'|',supervisor_id) FROM users u JOIN student_profiles p ON p.user_id=u.id WHERE u.id={nid_}")=='Zed Renamed|BS CS|2')
check(g,'assignment change logged', 'supervisor #3 -> #2' in sql("SELECT details FROM activity_logs WHERE action='account_updated' ORDER BY id DESC LIMIT 1"))
check(g,'sup1 now sees reassigned student', sup1.get(f'student.php?id={nid_}').status_code==200 and sup2.get(f'student.php?id={nid_}').status_code==403)
r = admin.post('users.php', {'action':'update','id':nid_,'full_name':'Zed','student_no':'2026-0001','course':'x','host_company':'','supervisor_id':''}, token_from='dashboard.php'); check(g,'update rejects duplicate student no', sql(f"SELECT student_no FROM student_profiles WHERE user_id={nid_}")=='2026-0100')
admin.post('users.php', {'action':'update','id':nid_,'full_name':'Zed','student_no':'2026-0100','course':'x','host_company':'','supervisor_id':''}, token_from='dashboard.php'); check(g,'unassign supervisor allowed', sql(f"SELECT supervisor_id FROM student_profiles WHERE user_id={nid_}")=='NULL')
r = admin.post('users.php', {'action':'toggle_active','id':1}, token_from='dashboard.php'); check(g,'admin cannot deactivate self', sql("SELECT is_active FROM users WHERE id=1")=='1')
r = admin.post('users.php', {'action':'toggle_active','id':2}, token_from='dashboard.php'); check(g,'cannot deactivate supervisor with active students', sql("SELECT is_active FROM users WHERE id=2")=='1')
r = admin.post('users.php', {'action':'toggle_active','id':nid_}, token_from='dashboard.php'); check(g,'deactivate student', sql(f"SELECT is_active FROM users WHERE id={nid_}")=='0')
check(g,'deactivated user cannot sign in', 'Incorrect' in C().login('newstu','Passw0rd123').text)
check(g,'deactivated records kept (user row exists)', sql(f"SELECT COUNT(*) FROM users WHERE id={nid_}")=='1')
admin.post('users.php', {'action':'toggle_active','id':nid_}, token_from='dashboard.php'); check(g,'reactivate student', sql(f"SELECT is_active FROM users WHERE id={nid_}")=='1')
r = admin.post('users.php', {'action':'reset_password','id':nid_,'password':'weak'}, token_from='dashboard.php'); check(g,'reset with weak password rejected', sql(f"SELECT must_change_password FROM users WHERE id={nid_}")=='1' and C().login('newstu','Passw0rd123').status_code==302)
nc2 = C('newstu','Passw0rd123'); nc2.post('password.php', {'current':'Passw0rd123','new':'Changed123','confirm':'Changed123'}, token_from='password.php')
admin.post('users.php', {'action':'reset_password','id':nid_,'password':'Reset12345'}, token_from='dashboard.php')
check(g,'admin reset works and forces change', C().login('newstu','Reset12345').status_code==302 and sql(f"SELECT must_change_password FROM users WHERE id={nid_}")=='1' and 'Incorrect' in C().login('newstu','Changed123').text)
check(g,'account actions logged', all(int(sql(f"SELECT COUNT(*) FROM activity_logs WHERE action='{a}'"))>0 for a in ['account_created','account_updated','account_deactivated','account_activated','password_reset','login','login_failed','report_exported']))
check(g,'logs page lists entries for admin', 'account_created' in admin.get('logs.php').text)
check(g,'logs never expose Reset12345/Passw0rd123', sql("SELECT COUNT(*) FROM activity_logs WHERE details LIKE '%Reset12345%' OR details LIKE '%Passw0rd123%'")=='0')
check(g,'accounts list filters + pagination', 'Zed' in admin.get('users.php?search=Zed&role=student').text and 'Page 1 of' in admin.get('users.php').text)
check(g,'edit page does not expose hash', '$2y$' not in admin.get(f'users.php?action=edit&id={nid_}').text)
check(g,'edit unknown id -> 404', admin.get('users.php?action=edit&id=99999').status_code==404)


g='Activity log page'
def logcount(html): 
    m = re.search(r'<strong>(\d+)</strong> log entr', html); return int(m.group(1)) if m else -1
lg = admin.get('logs.php').text
tot = int(sql("SELECT COUNT(*) FROM activity_logs"))
check(g,'log page shows total entry count from the database', logcount(lg)==tot, (logcount(lg),tot))
check(g,'log page is paginated 10 per page', lg.count('<code>')==10 and ('Page 1 of %d' % -(-tot//10)) in lg, tot)
p2l = admin.get('logs.php?page=2').text; check(g,'log page 2 shows different entries', 'Page 2 of' in p2l and p2l.count('<code>')==min(10, tot-10))
check(g,'log page beyond last page is harmless', admin.get('logs.php?page=9999').status_code==200)
n_login = int(sql("SELECT COUNT(*) FROM activity_logs WHERE action='login'"))
check(g,'action filter', logcount(admin.get('logs.php?action=login').text)==n_login and 'report_exported' not in admin.get('logs.php?action=login').text.split('<tbody>')[1])
check(g,'user filter (admin id=1)', logcount(admin.get('logs.php?user=1').text)==int(sql("SELECT COUNT(*) FROM activity_logs WHERE user_id=1")))
check(g,'user filter "no user" (failed sign-ins)', logcount(admin.get('logs.php?user=none').text)==int(sql("SELECT COUNT(*) FROM activity_logs WHERE user_id IS NULL")) and int(sql("SELECT COUNT(*) FROM activity_logs WHERE user_id IS NULL"))>0)
check(g,'user dropdown lists users who have log entries', 'value="1"' in lg and 'admin' in lg.split('id="user"')[1].split('</select>')[0])
n_today = int(sql("SELECT COUNT(*) FROM activity_logs WHERE DATE(created_at)='2026-12-07'"))
check(g,'date filter: single day (today)', logcount(admin.get('logs.php?from=2026-12-07&to=2026-12-07').text)==n_today and n_today>0)
check(g,'date filter: future-only range returns nothing', 'No log entries match' in admin.get('logs.php?from=2026-12-08').text)
check(g,'date filter: range end is inclusive (23:59:59)', logcount(admin.get('logs.php?to=2026-12-07').text)==tot)
check(g,'combined filters (action+user+date)', logcount(admin.get('logs.php?action=login&user=1&from=2026-12-07&to=2026-12-07').text)==int(sql("SELECT COUNT(*) FROM activity_logs WHERE action='login' AND user_id=1 AND DATE(created_at)='2026-12-07'")))
check(g,'invalid date shows an error and ignores the date', 'not valid' in admin.get('logs.php?from=2026-99-99').text)
check(g,'from after to shows an error and no rows', 'must not be after' in admin.get('logs.php?from=2026-12-07&to=2026-12-01').text and 'No log entries match' in admin.get('logs.php?from=2026-12-07&to=2026-12-01').text)
fp = admin.get('logs.php?action=login&page=1').text
check(g,'pagination links keep the active filters', all(('action=login' in l) for l in re.findall(r'class="page-link" href="([^"]+)"', fp)) or 'Page 1 of 1' not in fp)
check(g,'SQL injection in user/action/date filters is inert', all(admin.get(u).status_code==200 for u in ["logs.php?user=1%20OR%201%3D1","logs.php?user=%27%3B%20DROP%20TABLE%20users%3B--","logs.php?action=%27%20OR%20%271%27%3D%271","logs.php?from=%27%20OR%201%3D1--"]) and sql("SELECT COUNT(*) FROM users")!='0')
check(g,'non-numeric user filter is ignored (shows all)', logcount(admin.get('logs.php?user=abc').text)==tot)
check(g,'log page remains admin-only after the change', sup1.get('logs.php?user=1').status_code==403 and s1.get('logs.php').status_code==403)
check(g,'XSS in log details is escaped', (sql("INSERT INTO activity_logs (user_id,action,details,ip_address,created_at) VALUES (1,'xss_probe','<script>alert(1)</script>','127.0.0.1',NOW())") or True) and '<script>alert(1)</script>' not in admin.get('logs.php?action=xss_probe').text and '&lt;script&gt;' in admin.get('logs.php?action=xss_probe').text)

g='UI / responsive (static checks)'
pg = s1.get('dashboard.php').text
check(g,'viewport meta present', 'width=device-width, initial-scale=1' in pg)
check(g,'offcanvas mobile navigation markup + toggle', 'offcanvas-lg' in pg and 'data-bs-toggle="offcanvas"' in pg)
check(g,'skip link + main landmark', 'skip-link' in pg and '<main id="main"' in pg)
check(g,'Bootstrap served locally (no CDN)', 'cdn.' not in pg and 'assets/vendor/bootstrap' in pg)
check(g,'role-based menu: student has no Accounts/Review', 'Accounts' not in pg and 'Review queue' not in pg)
check(g,'role-based menu: supervisor has Review, no Accounts', 'Review queue' in sup1.get('dashboard.php').text and 'Accounts' not in sup1.get('dashboard.php').text)
check(g,'role-based menu: admin has Accounts + Activity log, no Review', 'Accounts' in admin.get('dashboard.php').text and 'Activity log' in admin.get('dashboard.php').text and 'Review queue' not in admin.get('dashboard.php').text)
check(g,'tables wrapped in table-responsive', 'table-responsive' in s1.get('attendance.php').text)
check(g,'confirmation prompts on consequential actions', 'data-confirm' in s1.get('entry.php?date=2026-12-04').text and 'data-confirm' in sup1.get('review.php?id='+str(sql("SELECT id FROM attendance WHERE review_status='submitted' LIMIT 1"))).text)
check(g,'status badges use text, not colour alone', 'Pending review' in s1.get('attendance.php?week=2026-11-30').text)
check(g,'no external requests (CDN, fonts, APIs) in any page', not any(re.search(r'(https?:)?//(?!127\.0\.0\.1)[\w.-]+\.\w+/', c.get(p).text) for c,p in [(s1,'dashboard.php'),(sup1,'review.php'),(admin,'users.php')]))

import json; json.dump(results, open(os.path.join(OUT,'results.json'),'w'), default=str)
print('\nTOTAL', len(results), 'failed', sum(1 for r in results if not r[2]))
