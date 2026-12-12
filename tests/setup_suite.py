import os
exec(open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'full.py')).read().split("\nreset_db()\n")[0])
import json
from concurrent.futures import ThreadPoolExecutor
import threading
def reset_empty():
    subprocess.run("mariadb -uroot -e 'DROP DATABASE IF EXISTS ojt_dtr_system' && mariadb -uroot < " + ROOT + "/database/schema.sql", shell=True, check=True)
def mdb(q, db=''):
    return subprocess.run(['mariadb','-uroot','-N','-B']+([db] if db else [])+['-e',q],capture_output=True,text=True)
reset_empty()
def n_users(): return sql("SELECT COUNT(*) FROM users")
def post_setup(c, **f):
    d = dict(username='firstadmin', full_name='Pat Principal', password='Strong123', confirm='Strong123'); d.update(f)
    if 'csrf' not in d: d['csrf'] = c.csrf('setup.php')
    return c.s.post(f'{B}/setup.php', data=d, allow_redirects=False)

g='First-run setup'
check(g,'clean install (schema.sql only) has zero accounts', n_users()=='0')
c = C()
r = c.get('login.php', allow_redirects=False); check(g,'login page redirects to setup when no accounts exist', r.status_code==302 and r.headers['Location'].endswith('setup.php'))
check(g,'site root leads to the setup form', 'First-time setup' in C().get('index.php').text)
check(g,'protected pages lead to the setup form for anonymous visitors', 'First-time setup' in C().get('dashboard.php').text)
pg = c.get('setup.php'); h = pg.text
check(g,'setup form renders with CSRF token, labels and password hint', pg.status_code==200 and 'name="csrf"' in h and all(f'for="{i}"' in h for i in ['full_name','username','password','confirm']) and 'letters and numbers' in h)
check(g,'setup page shows no application navigation', 'sidebar' not in h and 'Sign out' not in h)
r = c.s.post(f'{B}/setup.php', data=dict(username='firstadmin', full_name='Pat', password='Strong123', confirm='Strong123'), allow_redirects=False)
check(g,'POST without CSRF token is rejected (403) and creates nothing', r.status_code==403 and 'form expired' in r.text and n_users()=='0')
r = c.s.post(f'{B}/setup.php', data=dict(csrf='wrong', username='firstadmin', full_name='Pat', password='Strong123', confirm='Strong123'), allow_redirects=False)
check(g,'POST with wrong CSRF token is rejected (403)', r.status_code==403 and 'form expired' in r.text and n_users()=='0')
for label, kw, text in [('username too short',dict(username='ab'),'Username must be'),('username with spaces/symbols',dict(username='bad name!'),'Username must be'),('username too long',dict(username='a'*51),'Username must be'),('empty full name',dict(full_name='  '),'full name'),('full name too long',dict(full_name='x'*121),'full name'),('password too short',dict(password='Ab1',confirm='Ab1'),'at least 8'),('password without a number',dict(password='OnlyLetters',confirm='OnlyLetters'),'letter and one number'),('password without a letter',dict(password='12345678',confirm='12345678'),'letter and one number'),('password over 72 characters',dict(password='A1'+'x'*80,confirm='A1'+'x'*80),'72 characters'),('confirmation mismatch',dict(confirm='Different123'),'do not match')]:
    r = post_setup(c, **kw)
    check(g,f'rejected: {label}', r.status_code==200 and text in r.text and n_users()=='0', (r.status_code, text))
r = post_setup(c, username='x y', password='Strong123', confirm='Strong123')
check(g,'after a validation error the typed values are kept but never the password', 'value="Pat Principal"' in r.text and 'Strong123' not in r.text)
r = post_setup(c, full_name='<script>alert(1)</script>', username='bad!')
check(g,'XSS in re-displayed form values is escaped', '<script>alert(1)</script>' not in r.text and '&lt;script&gt;' in r.text)
check(g,'SQL injection attempt in username is rejected by validation', post_setup(c, username="admin' OR '1'='1").status_code==200 and n_users()=='0')
r = post_setup(c)
check(g,'valid setup redirects to the login page', r.status_code==302 and r.headers['Location'].endswith('login.php'))
check(g,'exactly one account was created', n_users()=='1')
row = sql("SELECT CONCAT(username,'|',full_name,'|',role,'|',is_active,'|',must_change_password) FROM users")
check(g,'account is an active Head Supervisor/Admin chosen by the user (no forced change)', row=='firstadmin|Pat Principal|admin|1|0', row)
check(g,'password is stored as a bcrypt hash, never plaintext', sql("SELECT password_hash FROM users").startswith('$2y$') and 'Strong123' not in sql("SELECT password_hash FROM users"))
check(g,'no student profile row is created for the admin', sql("SELECT COUNT(*) FROM student_profiles")=='0')
lg = sql("SELECT CONCAT(action,'|',user_id,'|',details) FROM activity_logs")
check(g,'initial creation is logged (and the log holds no password)', lg.startswith('setup_admin_created|1|') and 'Strong123' not in lg and '$2y$' not in lg, lg)
lp = c.get('login.php')
check(g,'login page now shows the success message and no longer redirects to setup', lp.status_code==200 and 'administrator account was created' in lp.text)
a = C('firstadmin','Strong123'); d = a.get('dashboard.php', allow_redirects=False)
check(g,'the new admin can sign in and reach the admin dashboard', d.status_code==200 and 'System overview' in d.text)
check(g,'setup did not log anyone in automatically', C().get('dashboard.php',allow_redirects=False).status_code==302)
check(g,'new admin can create further accounts the normal way', a.post('users.php', dict(action='create',role='supervisor',username='sup1',full_name='Sam S',password='Passw0rd123'), token_from='dashboard.php').status_code==302 and n_users()=='2')
check(g,'wrong password for the new admin is rejected', 'Incorrect' in C().login('firstadmin','nope').text)

g='First-run setup: locked after use'
check(g,'setup page GET is inaccessible once an account exists (redirect to login)', C().get('setup.php',allow_redirects=False).status_code==302 and C().get('setup.php',allow_redirects=False).headers['Location'].endswith('login.php'))
check(g,'setup page cannot be viewed by following the redirect either', 'First-time setup' not in C().get('setup.php').text and 'Sign in' in C().get('setup.php').text)
before = n_users(); x = C(); r = post_setup(x, username='secondadmin', full_name='Evil Admin', password='Strong123', confirm='Strong123', csrf=x.csrf('login.php'))
check(g,'valid-looking setup POST with a real CSRF token cannot create another admin', r.status_code==302 and n_users()==before and sql("SELECT COUNT(*) FROM users WHERE username='secondadmin'")=='0')
check(g,'signed-in admin cannot use setup to add an admin either', post_setup(a, username='thirdadmin', csrf=a.csrf('dashboard.php')).status_code==302 and sql("SELECT COUNT(*) FROM users WHERE username='thirdadmin'")=='0')
check(g,'only one setup log entry exists', sql("SELECT COUNT(*) FROM activity_logs WHERE action='setup_admin_created'")=='1')
check(g,'no setup link anywhere in the signed-in interface', 'setup.php' not in a.get('dashboard.php').text and 'setup.php' not in a.get('users.php').text)
check(g,'HEAD/other methods on setup do not create accounts', requests.put(f'{B}/setup.php').status_code in (200,302,405) and n_users()==before)

g='First-run setup: simultaneous requests'
reset_empty()
cl = [C() for _ in range(10)]; toks = [c.csrf('setup.php') for c in cl]; bar = threading.Barrier(10)
def go(i):
    bar.wait(); return cl[i].s.post(f'{B}/setup.php', data=dict(csrf=toks[i], username=f'racer{i}', full_name=f'Racer {i}', password='Strong123', confirm='Strong123'), allow_redirects=False).status_code
with ThreadPoolExecutor(max_workers=10) as ex: codes = list(ex.map(go, range(10)))
check(g,'10 simultaneous setup submissions: no server errors', all(c==302 for c in codes), codes)
check(g,'10 simultaneous setup submissions create exactly ONE admin', n_users()=='1' and sql("SELECT role FROM users")=='admin', n_users())
check(g,'exactly one setup log entry after the race', sql("SELECT COUNT(*) FROM activity_logs WHERE action='setup_admin_created'")=='1')

g='First-run setup: edge cases'
check(g,'setup becomes available again only if every account is removed from the database', (sql("DELETE FROM users") or True) and 'First-time setup' in C().get('login.php').text)
reset_empty()
mdb("DROP DATABASE ojt_dtr_system"); mdb("CREATE DATABASE ojt_dtr_system")
r1, r2 = C().get('login.php'), C().get('setup.php')
check(g,'database exists but tables not imported: friendly message on login (no stack trace)', 'Database not ready' in r1.text and 'schema.sql' in r1.text and 'Fatal' not in r1.text and 'Stack trace' not in r1.text)
check(g,'database exists but tables not imported: friendly message on setup', 'Database not ready' in r2.text and 'Stack trace' not in r2.text)
mdb("DROP DATABASE ojt_dtr_system")
r3 = C().get('login.php')
check(g,'database missing entirely: clear error, HTTP 500, no credentials or stack trace leaked', r3.status_code==500 and 'Database connection failed' in r3.text and 'root' not in r3.text and 'Stack trace' not in r3.text)
reset_empty()
json.dump(results, open(os.path.join(OUT,'results_setup.json'),'w'), default=str)
print('\nSETUP TOTAL', len(results), 'failed', sum(1 for r in results if not r[2]))
