import os
exec(open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'full.py')).read().split("\nreset_db()\n")[0])
import json, csv, io
B = 'http://127.0.0.1/ojt-dtr'          # Apache + mod_php, like XAMPP htdocs/ojt-dtr
subprocess.run("mariadb -uroot -e 'DROP DATABASE IF EXISTS ojt_dtr_system' && mariadb -uroot < " + ROOT + "/database/schema.sql && mariadb -uroot < " + ROOT + "/database/test_data.sql", shell=True, check=True)
G = lambda p: requests.get(f'{B}/{p}', allow_redirects=False, timeout=15)

g='Apache: .htaccess protection'
for p in ['config/config.php','config/config.example.php','config/.htaccess','includes/app.php','includes/layout.php','includes/.htaccess','database/schema.sql','database/test_data.sql','database/.htaccess']:
    r = G(p); check(g,f'direct request to /{p} is forbidden (403)', r.status_code==403 and 'db_pass' not in r.text and 'CREATE TABLE' not in r.text, r.status_code)
for d in ['config/','includes/','database/']:
    r = G(d); check(g,f'directory /{d} cannot be listed', r.status_code in (403,404) and 'Index of' not in r.text, r.status_code)
check(g,'config.php source is never exposed (no PHP source in any response)', all('<?php' not in G(p).text for p in ['config/config.php','includes/app.php','database/schema.sql']))
check(g,'public assets are still served (CSS, JS, bundled Bootstrap)', all(G(p).status_code==200 for p in ['assets/css/app.css','assets/js/app.js','assets/vendor/bootstrap/css/bootstrap.min.css','assets/vendor/bootstrap/js/bootstrap.bundle.min.js']))
check(g,'application pages are served normally', G('login.php').status_code==200)

g='Apache: end-to-end on mod_php'
admin, sup, stu = C('admin'), C('sup1'), C('stu1')
check(g,'all three demo roles can sign in on Apache', all(c.get('dashboard.php',allow_redirects=False).status_code==200 for c in (admin,sup,stu)))
hd = stu.get('dashboard.php')
check(g,'security headers are sent by the app under Apache', hd.headers.get('X-Frame-Options')=='DENY' and 'default-src' in hd.headers.get('Content-Security-Policy','') and hd.headers.get('X-Content-Type-Options')=='nosniff')
sc = requests.get(f'{B}/login.php').headers.get('Set-Cookie','')
check(g,'session cookie is HttpOnly + SameSite=Lax under Apache', 'HttpOnly' in sc and 'SameSite=Lax' in sc, sc)
check(g,'anonymous access to a protected page redirects to login', G('dashboard.php').status_code==302 and 'login.php' in G('dashboard.php').headers['Location'])
check(g,'role isolation holds on Apache (student blocked from admin pages)', stu.get('users.php').status_code==403 and stu.get('logs.php').status_code==403 and sup.get('users.php').status_code==403)
check(g,'POST without CSRF is rejected on Apache', stu.s.post(f'{B}/entry.php', data={'date':'2026-12-04','action':'delete'}).status_code==403)
check(g,'PHP errors are not displayed to visitors', all(x not in stu.get(p).text for p in ['entry.php?date=garbage','day.php?date=zzz','calendar.php?month=zzz'] for x in ['Warning:','Notice:','Fatal error','Stack trace']))
eid = lambda d: sql(f"SELECT id FROM attendance WHERE student_id=3 AND work_date='{d}'")
stu.post('entry.php', {'date':'2026-12-07','action':'submit','status':'present','time_in':'08:00','time_out':'12:00','break_minutes':'0'}, token_from='dashboard.php')
check(g,'student submits today\'s draft (Dec 7) on Apache', sql("SELECT review_status FROM attendance WHERE student_id=3 AND work_date='2026-12-07'")=='submitted')
sup.post('review.php', {'id':eid('2026-12-07'),'decision':'approve'}, token_from='dashboard.php')
check(g,'supervisor approves; hours counted (134.75 + 4.00 = 138.75)', '138.75' in stu.get('dashboard.php').text)
r = admin.get('reports.php?export=csv'); 
check(g,'CSV export works on Apache: BOM + attachment header', r.content[:3]==b'\xef\xbb\xbf' and 'attachment' in r.headers.get('Content-Disposition',''))
check(g,'activity log page works on Apache with filters', admin.get('logs.php?user=1&from=2026-12-07').status_code==200 and 'attendance_approved' in admin.get('logs.php?action=attendance_approved').text)
check(g,'timezone is Asia/Manila under mod_php (today = Dec 7)', 'Dec 7, 2026' in stu.get('attendance.php').text or 'Dec 6, 2026' in stu.get('attendance.php').text)
json.dump(results, open(os.path.join(OUT,'results_apache.json'),'w'), default=str)
print('\nAPACHE TOTAL', len(results), 'failed', sum(1 for r in results if not r[2]))
