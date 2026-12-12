import os
exec(open(os.path.join(os.path.dirname(os.path.abspath(__file__)),'full.py')).read().split("\nreset_db()\n")[0])
import json, csv, io
def reset_demo():
    subprocess.run("mariadb -uroot -e 'DROP DATABASE IF EXISTS ojt_dtr_system' && mariadb -uroot < " + ROOT + "/database/schema.sql && mariadb -uroot < " + ROOT + "/database/test_data.sql", shell=True, check=True)
reset_demo()
def val(q): return sql(q)
def rec(date, col='review_status'): return sql(f"SELECT {col} FROM attendance WHERE student_id=3 AND work_date='{date}'")
def eid(date): return sql(f"SELECT id FROM attendance WHERE student_id=3 AND work_date='{date}'")
def appr_min(): return int(sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=3 AND status='present' AND review_status='approved'"))
def hh(m): return '%.2f' % (m/60)
admin, sup, stu = C('admin'), C('sup1'), C('stu1')

g='Demo data: accounts and integrity'
check(g,'exactly 3 accounts: admin, sup1, stu1', val("SELECT GROUP_CONCAT(username ORDER BY id) FROM users")=='admin,sup1,stu1')
check(g,'roles are admin / supervisor / student', val("SELECT GROUP_CONCAT(role ORDER BY id) FROM users")=='admin,supervisor,student')
check(g,'all demo accounts active and no forced password change', val("SELECT COUNT(*) FROM users WHERE is_active=1 AND must_change_password=0")=='3')
check(g,'all three demo logins work with the documented password', all(C(u).get('dashboard.php',allow_redirects=False).status_code==200 for u in ('admin','sup1','stu1')))
check(g,'passwords are stored hashed', val("SELECT COUNT(*) FROM users WHERE password_hash LIKE '$2y$%'")=='3')
check(g,'stu1 is assigned to sup1 with a 200 hour goal', val("SELECT CONCAT(supervisor_id,'|',required_hours) FROM student_profiles WHERE user_id=3")=='2|200.00')
check(g,'22 attendance rows: 18 approved, 2 submitted, 1 returned, 1 draft', val("SELECT GROUP_CONCAT(CONCAT(review_status,'=',c) ORDER BY CAST(review_status AS CHAR)) FROM (SELECT review_status,COUNT(*) c FROM attendance GROUP BY review_status) t")=='approved=18,draft=1,returned=1,submitted=2')
check(g,'approved Present hours = 134.75', hh(appr_min())=='134.75', hh(appr_min()))
check(g,'every Present row: net = (out-in)-break and > 0', val("SELECT COUNT(*) FROM attendance WHERE status='present' AND (net_minutes<=0 OR net_minutes<>TIME_TO_SEC(TIMEDIFF(time_out,time_in))/60-break_minutes)")=='0')
check(g,'every Absent row: no times, 0 minutes, reason present', val("SELECT COUNT(*) FROM attendance WHERE status='absent' AND (time_in IS NOT NULL OR time_out IS NOT NULL OR net_minutes<>0 OR absence_reason IS NULL OR absence_reason='')")=='0')
check(g,'review fields consistent with status (reviewer only on approved/returned)', val("SELECT COUNT(*) FROM attendance WHERE (review_status IN ('approved','returned') AND (reviewed_by IS NULL OR reviewed_at IS NULL)) OR (review_status IN ('draft','submitted') AND reviewed_by IS NOT NULL)")=='0')
check(g,'draft has no submit time; others do', val("SELECT COUNT(*) FROM attendance WHERE (review_status='draft' AND submitted_at IS NOT NULL) OR (review_status<>'draft' AND submitted_at IS NULL)")=='0')
check(g,'returned entry has remarks; other entries have none', val("SELECT COUNT(*) FROM attendance WHERE (review_status='returned' AND (review_remarks IS NULL OR review_remarks='')) OR (review_status<>'returned' AND review_remarks IS NOT NULL)")=='0')
check(g,'no future-dated attendance (latest date is today, Dec 7)', val("SELECT MAX(work_date) FROM attendance")=='2026-12-07')
check(g,'holiday absence Nov 30 approved with reason', rec('2026-11-30')=='approved' and 'holiday' in rec('2026-11-30','absence_reason').lower())
check(g,'pending absence Nov 27 (Medical check-up)', rec('2026-11-27')=='submitted' and rec('2026-11-27','status')=='absent')
check(g,'weekend entry (Sat Nov 28) approved', rec('2026-11-28')=='approved')
check(g,'returned entry Dec 4 and draft entry Dec 7 present', rec('2026-12-04')=='returned' and rec('2026-12-07')=='draft')
check(g,'8 notes; two notes on Nov 9 and on Dec 2', val("SELECT COUNT(*) FROM notes")=='8' and val("SELECT COUNT(*) FROM notes WHERE note_date='2026-11-09'")=='2' and val("SELECT COUNT(*) FROM notes WHERE note_date='2026-12-02'")=='2')
check(g,'5 notifications; supervisor has 2 unread of the expected types', val("SELECT COUNT(*) FROM notifications")=='5' and val("SELECT GROUP_CONCAT(type ORDER BY type) FROM notifications WHERE user_id=2 AND is_read=0")=='absence_submitted,submitted')
check(g,'only spec notification types exist in demo data', set(val("SELECT DISTINCT type FROM notifications").split())<= {'submitted','absence_submitted','approved','returned'})
check(g,'notification links point to real records', all(val(f"SELECT status FROM attendance WHERE id={i}")!='' for i in re.findall(r'review\.php\?id=(\d+)', val("SELECT GROUP_CONCAT(link) FROM notifications"))) and all(rec(d)!='' for d in re.findall(r'date=(\d{4}-\d\d-\d\d)', val("SELECT GROUP_CONCAT(link) FROM notifications"))))
check(g,'8 seeded activity log rows (before today) and no passwords/hashes in any log row', val("SELECT COUNT(*) FROM activity_logs WHERE created_at<'2026-12-07'")=='8' and val("SELECT COUNT(*) FROM activity_logs WHERE details LIKE '%Demo@12345%' OR details LIKE '%$2y$%'")=='0')
check(g,'setup page is locked when demo accounts exist', C().get('setup.php',allow_redirects=False).status_code==302)

g='Demo data: pages for each role'
sdash = stu.get('dashboard.php').text
check(g,'student dashboard: required 200.00, approved 134.75, remaining 65.25, 67.4%', all(x in sdash for x in ['200.00','134.75','65.25','67.4%']))
check(g,'student dashboard: no Congratulations yet; returned entry listed with remarks', 'Congratulations' not in sdash and 'Time out looks wrong' in sdash)
check(g,'student dashboard: 2 waiting for review, 1 draft', re.findall(r'stat-num">(\d+)</div><div class="stat-label">(Entries waiting for review|Drafts not yet submitted)', sdash)==[('2','Entries waiting for review'),('1','Drafts not yet submitted')])
wk = stu.get('attendance.php?week=2026-11-30').text
exp_wk = int(sql("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id=3 AND work_date BETWEEN '2026-11-30' AND '2026-12-06' AND status='present' AND review_status='approved'"))
check(g,'weekly view Nov 30 - Dec 6: weekly approved total matches database', re.findall(r'Weekly approved total</th><th class="text-end">([\d.]+) h', wk)==[hh(exp_wk)], (re.findall(r'Weekly approved total</th><th class="text-end">([\d.]+) h', wk), hh(exp_wk)))
check(g,'weekly view: overall total = 134.75, separate from weekly', re.findall(r'Overall approved total</th><th class="text-end">([\d.]+) h', wk)==['134.75'])
check(g,'weekly view: pending / returned statuses visible', 'Pending review' in wk and 'Returned' in wk)
tw = stu.get('attendance.php').text
check(g,'this week (Dec 7-13) opens by default with an Edit button for the draft', 'Dec 7, 2026 – Dec 13, 2026' in tw and 'entry.php?date=2026-12-07' in tw)
cal = stu.get('calendar.php?month=2026-11').text
check(g,'November calendar shows approved days, the holiday absence, and notes', 'Approved' in cal and 'Absent' in cal and '2 notes' in cal)
check(g,'December calendar shows pending, returned, draft', all(x in stu.get('calendar.php?month=2026-12').text for x in ['Pending','Returned','Draft']))
dd = stu.get('day.php?date=2026-12-02').text
check(g,'day page Dec 2: two notes shown, attendance approved', dd.count('class="note-item"')==2 and 'Approved' in dd)
qd = sup.get('review.php').text
check(g,'supervisor review queue shows the 2 pending entries (absence + present)', len(re.findall(r'>Review</a>', qd))==2 and 'Absence' in qd and 'Present' in qd)
sd = sup.get('dashboard.php').text
check(g,'supervisor dashboard: 2 pending, 1 student; attention shows pending over 3 days + returned', 'pending over 3 days' in sd and 'returned, not yet resubmitted' in sd and re.findall(r'stat-num">(\d+)', sd)[:2]==['2','1'])
check(g,'supervisor can read student calendar, day, notes (read-only)', sup.get('calendar.php?student_id=3').status_code==200 and 'Prepared test cases' in sup.get('day.php?date=2026-12-01&student_id=3').text and 'value="add_note"' not in sup.get('day.php?date=2026-12-01&student_id=3').text)
ad = admin.get('dashboard.php').text
check(g,'admin dashboard: 1 student, 1 supervisor, 0 unassigned, 2 pending', dict((v,int(k)) for k,v in re.findall(r'stat-num">(\d+)</div><div class="stat-label">([^<]+)', ad))=={'Active students':1,'Active supervisors':1,'Students without a supervisor':0,'Entries pending review (all)':2})
check(g,'admin dashboard: needs-attention, workload and progress panels reflect demo data', '2 pending over 3 days' in ad and ('Sam Supervisor</td><td class="text-end">1</td>' in ad) and '67.4%' in ad)
check(g,'admin activity log shows the seeded entries (8 before today) and counts match the database', re.search(r'<strong>8</strong> log entr', admin.get('logs.php?to=2026-12-06').text) is not None and re.search(r'<strong>%s</strong> log entr' % val("SELECT COUNT(*) FROM activity_logs"), admin.get('logs.php').text) is not None)
check(g,'admin: all-student and student detail pages open', admin.get('students.php').status_code==200 and 'Ana Student' in admin.get('student.php?id=3').text)
rep = admin.get('reports.php').text
n_ap = int(sql("SELECT COUNT(*) FROM attendance WHERE review_status='approved'"))
check(g,'report: only approved rows (19 incl. holiday absence); hours 134.75', f'<strong>{n_ap}</strong> approved record' in rep and '134.75 h' in rep and n_ap==18)
check(g,'report: pending/returned/draft dates are absent from the work-date column', not set(re.findall(r'<tr><td>([A-Z][a-z]{2} \d+, \d{4})</td>', rep)) & {'Dec 3, 2026','Dec 4, 2026','Dec 7, 2026','Nov 27, 2026'})

g='Demo data: expected workflows'
before = appr_min()
codes = sup.post('review.php', {'id':eid('2026-11-27'),'decision':'approve'}, token_from='dashboard.php')
check(g,'sup1 approves the Nov 27 absence', rec('2026-11-27')=='approved')
check(g,'approved absence adds no hours', appr_min()==before)
check(g,'student is notified about the approved absence', 'absence' in sql("SELECT message FROM notifications WHERE user_id=3 AND type='approved' ORDER BY id DESC LIMIT 1"))
check(g,'admin dashboard pending count drops to 1', 'stat-num">1</div><div class="stat-label">Entries pending review' in admin.get('dashboard.php').text)
r = sup.post('review.php', {'id':eid('2026-12-03'),'decision':'return','remarks':''}, token_from='dashboard.php'); check(g,'return without remarks is rejected', rec('2026-12-03')=='submitted')
r = sup.post('review.php', {'id':eid('2026-12-03'),'decision':'return','remarks':'Please add your break time.'}, token_from='dashboard.php'); check(g,'return with remarks works; student sees remarks', rec('2026-12-03')=='returned' and 'Please add your break time' in stu.get('day.php?date=2026-12-03').text)
r = stu.post('entry.php', {'date':'2026-12-03','action':'submit','status':'present','time_in':'08:00','time_out':'17:00','break_minutes':'60'}, token_from='dashboard.php')
check(g,'student corrects the returned Dec 3 entry and resubmits (remarks cleared)', rec('2026-12-03')=='submitted' and rec('2026-12-03','review_remarks')=='NULL' and rec('2026-12-03','net_minutes')=='480')
check(g,'supervisor receives a new notification for the resubmission', sql("SELECT COUNT(*) FROM notifications WHERE user_id=2 AND message LIKE '%Dec 3, 2026%'")=='2')
sup.post('review.php', {'id':eid('2026-12-03'),'decision':'approve'}, token_from='dashboard.php')
check(g,'approved Dec 3 adds exactly 8.00 hours (134.75 -> 142.75)', hh(appr_min())=='142.75', hh(appr_min()))
r = stu.post('entry.php', {'date':'2026-12-04','action':'submit','status':'present','time_in':'08:00','time_out':'17:00','break_minutes':'60'}, token_from='dashboard.php')
sup.post('review.php', {'id':eid('2026-12-04'),'decision':'approve'}, token_from='dashboard.php')
check(g,'returned Dec 4 corrected, resubmitted and approved (-> 150.75)', rec('2026-12-04')=='approved' and hh(appr_min())=='150.75', hh(appr_min()))
stu.post('entry.php', {'date':'2026-12-07','action':'submit','status':'present','time_in':'08:00','time_out':'12:30','break_minutes':'0'}, token_from='dashboard.php')
check(g,'today draft (Dec 7) submitted for review; supervisor notified', rec('2026-12-07')=='submitted' and sql("SELECT COUNT(*) FROM notifications WHERE user_id=2 AND message LIKE '%Dec 7, 2026%'")=='1')
check(g,'pending Dec 7 not counted yet', hh(appr_min())=='150.75')
sup.post('review.php', {'id':eid('2026-12-07'),'decision':'approve'}, token_from='dashboard.php')
check(g,'approved Dec 7 (4.5 h) counts: total 155.25', hh(appr_min())=='155.25', hh(appr_min()))
tw = stu.get('attendance.php').text
check(g,'this week weekly total = 4.50 h, overall = 155.25 h', re.findall(r'Weekly approved total</th><th class="text-end">([\d.]+) h', tw)==['4.50'] and re.findall(r'Overall approved total</th><th class="text-end">([\d.]+) h', tw)==['155.25'])
check(g,'supervisor dashboard "Approved this week" shows 4.50 h', '4.50 h' in sup.get('dashboard.php').text)
check(g,'student cannot edit or delete approved Dec 3 (locked)', stu.get('entry.php?date=2026-12-03',allow_redirects=False).status_code==302 and stu.post('entry.php', {'date':'2026-12-03','action':'delete'}, token_from='dashboard.php').status_code==302 and rec('2026-12-03')=='approved')
check(g,'admin cannot review (403) and no pending remain', admin.post('review.php', {'id':1,'decision':'approve'}, token_from='dashboard.php').status_code==403 and 'Nothing is waiting' in sup.get('review.php').text)
# goal / completion
stu.post('dashboard.php', {'required_hours':'100'}, token_from='dashboard.php')
rows = [(int(a),b) for a,b in (l.split('\t') for l in sql("SELECT net_minutes, reviewed_at FROM attendance WHERE student_id=3 AND status='present' AND review_status='approved' ORDER BY reviewed_at, id").splitlines())]
run=0; done_on=None
for m,ra in rows:
    run+=m
    if run>=6000: done_on=ra[:10]; break
from datetime import datetime
sd2 = stu.get('dashboard.php').text
check(g,'goal lowered to 100 h: Congratulations shown', 'Congratulations' in sd2)
check(g,'completion date = date of the approval that reached the goal', datetime.strptime(done_on,'%Y-%m-%d').strftime('%b %-d, %Y') in sd2, done_on)
check(g,'supervisor and admin see the completed state', 'completed the required OJT hours' in sup.get('student.php?id=3').text and 'Completed' in admin.get('dashboard.php').text)
stu.post('dashboard.php', {'required_hours':'500'}, token_from='dashboard.php')
check(g,'goal raised to 500 h: completion state disappears; remaining = 344.75', 'Congratulations' not in stu.get('dashboard.php').text and '344.75' in stu.get('dashboard.php').text)
# notes
stu.post('day.php', {'action':'add_note','date':'2026-11-12','content':'Second note for the same day.'}, token_from='dashboard.php')
check(g,'student adds a second note on Nov 12 (multiple notes per date)', sql("SELECT COUNT(*) FROM notes WHERE note_date='2026-11-12'")=='2')
check(g,'supervisor and admin read both notes; cannot add', all(x.get('day.php?date=2026-11-12&student_id=3').text.count('class="note-item"')==2 for x in (sup,admin)) and sup.post('day.php', {'action':'add_note','date':'2026-11-12','student_id':3,'content':'x'}, token_from='dashboard.php').status_code==403)
# export + log
rows = list(csv.reader(io.StringIO(admin.get('reports.php?export=csv').content.decode('utf-8-sig'))))
check(g,'CSV export has only approved rows and includes the newly approved days', len(rows)-1==int(sql("SELECT COUNT(*) FROM attendance WHERE review_status='approved'")) and any(r_[0]=='2026-12-07' for r_ in rows) and not any(r_[0]=='2026-12-08' for r_ in rows))
check(g,'workflow actions are in the activity log (approve/return/submit/export)', all(int(sql(f"SELECT COUNT(*) FROM activity_logs WHERE action='{a}'"))>=1 for a in ['attendance_approved','attendance_returned','attendance_submitted','report_exported']))
# admin creates a second student
r = admin.post('users.php', dict(action='create', role='student', username='stu2', full_name='Ben Student', password='Passw0rd123', student_no='2026-0002', course='BS CS', host_company='Sample Tech Co.', supervisor_id='2'), token_from='dashboard.php')
n = C('stu2','Passw0rd123'); check(g,'admin-created student must change password at first login', n.get('dashboard.php',allow_redirects=False).headers.get('Location','').endswith('password.php'))
n.post('password.php', {'current':'Passw0rd123','new':'Changed123','confirm':'Changed123'}, token_from='password.php')
check(g,'new student reaches dashboard after changing password; supervisor sees them', n.get('dashboard.php',allow_redirects=False).status_code==200 and 'Ben Student' in sup.get('students.php').text)
json.dump(results, open(os.path.join(OUT,'results_demo.json'),'w'), default=str)
print('\nDEMO TOTAL', len(results), 'failed', sum(1 for r in results if not r[2]))
