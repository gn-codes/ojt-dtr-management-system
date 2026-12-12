<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$uid = (int)$user['id'];

if ($user['role'] === 'student') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $raw = trim((string)($_POST['required_hours'] ?? ''));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $raw) || (float)$raw <= 0 || (float)$raw > 5000) {
            flash('danger', 'Enter required OJT hours as a number greater than 0 and up to 5000 (for example 486).');
        } else {
            q('UPDATE student_profiles SET required_hours = ? WHERE user_id = ?', [$raw, $uid]);
            log_activity($uid, 'goal_set', 'Required hours set to ' . $raw);
            flash('success', 'Your required OJT hours were saved.');
        }
        redirect('dashboard.php');
    }
    $stu = get_student($uid);
    $p = ojt_progress($uid, $stu['required_hours']);
    $ws = week_start(today());
    $weekApproved = (int)q("SELECT COALESCE(SUM(net_minutes),0) FROM attendance WHERE student_id = ? AND work_date BETWEEN ? AND ? AND status = 'present' AND review_status = 'approved'", [$uid, $ws, add_days($ws, 6)])->fetchColumn();
    $counts = q("SELECT review_status, COUNT(*) c FROM attendance WHERE student_id = ? GROUP BY review_status", [$uid])->fetchAll(PDO::FETCH_KEY_PAIR);
    $returned = q("SELECT work_date, review_remarks FROM attendance WHERE student_id = ? AND review_status = 'returned' ORDER BY work_date DESC LIMIT 5", [$uid])->fetchAll();

    render_header('Dashboard', $user, 'Welcome, ' . $user['full_name'] . '.');
    render_completion_banner($p, true);
    if (!$stu['supervisor_id']): ?>
      <div class="alert alert-warning">You do not have an assigned supervisor yet. You can save drafts, but you cannot submit until the Head Supervisor/Admin assigns one.</div>
    <?php endif; ?>
    <div class="row g-3">
      <div class="col-lg-8"><div class="panel h-100">
        <h2 class="panel-title">OJT progress</h2>
        <?php render_progress($p, $stu['required_hours']); ?>
        <?php if ($p['complete'] && $p['completed_on']): ?><p class="mt-2 mb-0"><strong>Completion date:</strong> <?= e(fmt_date($p['completed_on'])) ?></p><?php endif; ?>
      </div></div>
      <div class="col-lg-4"><div class="panel h-100">
        <h2 class="panel-title">Required OJT hours</h2>
        <form method="post">
          <?= csrf_field() ?>
          <label class="form-label" for="required_hours">Your goal (hours)</label>
          <input class="form-control mb-2" id="required_hours" name="required_hours" inputmode="decimal" required value="<?= e($stu['required_hours'] !== null ? rtrim(rtrim($stu['required_hours'], '0'), '.') : '') ?>" placeholder="e.g. 486">
          <div class="form-text mb-3">You can change this any time. Progress is recalculated from approved hours.</div>
          <button class="btn btn-primary" type="submit">Save goal</button>
        </form>
      </div></div>
    </div>
    <div class="row g-3">
      <div class="col-md-4"><div class="panel"><div class="stat-num"><?= e(hrs($weekApproved)) ?></div><div class="stat-label">Approved hours this week (Mon–Sun)</div></div></div>
      <div class="col-md-4"><div class="panel"><div class="stat-num"><?= (int)($counts['submitted'] ?? 0) ?></div><div class="stat-label">Entries waiting for review</div></div></div>
      <div class="col-md-4"><div class="panel"><div class="stat-num"><?= (int)($counts['draft'] ?? 0) ?></div><div class="stat-label">Drafts not yet submitted</div></div></div>
    </div>
    <?php if ($returned): ?>
    <div class="panel">
      <h2 class="panel-title">Returned entries that need your attention</h2>
      <ul class="list-unstyled mb-0">
        <?php foreach ($returned as $r): ?><li class="mb-2"><a class="fw-semibold" href="entry.php?date=<?= e($r['work_date']) ?>"><?= e(fmt_date($r['work_date'], 'D, M j, Y')) ?></a> <span class="text-secondary">— <?= e($r['review_remarks']) ?></span></li><?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn btn-primary" href="attendance.php">Open weekly attendance</a>
      <a class="btn btn-outline-primary" href="calendar.php">Open calendar and notes</a>
    </div>
    <?php render_footer(); exit;
}

if ($user['role'] === 'supervisor') {
    $pending = (int)q("SELECT COUNT(*) FROM attendance a JOIN student_profiles p ON p.user_id = a.student_id WHERE p.supervisor_id = ? AND a.review_status = 'submitted'", [$uid])->fetchColumn();
    $nStudents = (int)q('SELECT COUNT(*) FROM student_profiles p JOIN users u ON u.id = p.user_id WHERE p.supervisor_id = ? AND u.is_active = 1', [$uid])->fetchColumn();
    $oldest = q("SELECT a.id, a.work_date, a.status, u.full_name FROM attendance a JOIN student_profiles p ON p.user_id = a.student_id JOIN users u ON u.id = a.student_id
                 WHERE p.supervisor_id = ? AND a.review_status = 'submitted' ORDER BY a.submitted_at ASC LIMIT 5", [$uid])->fetchAll();
    $ws = week_start(today()); $we = add_days($ws, 6);
    $mine = q("SELECT u.id, u.full_name, p.student_no, p.required_hours,
                      COALESCE((SELECT SUM(a.net_minutes) FROM attendance a WHERE a.student_id=u.id AND a.status='present' AND a.review_status='approved'),0) AS approved_min,
                      COALESCE((SELECT SUM(a.net_minutes) FROM attendance a WHERE a.student_id=u.id AND a.status='present' AND a.review_status='approved' AND a.work_date BETWEEN ? AND ?),0) AS week_min
               FROM users u JOIN student_profiles p ON p.user_id=u.id WHERE p.supervisor_id = ? AND u.is_active = 1 ORDER BY u.full_name", [$ws, $we, $uid])->fetchAll();
    // Needs attention: pending over 3 days, returned entries not yet resubmitted, students with no goal.
    $staleBefore = date('Y-m-d H:i:s', time() - 3 * 86400);
    $stale = q("SELECT u.id, u.full_name, COUNT(*) AS n, MIN(a.submitted_at) AS oldest FROM attendance a JOIN users u ON u.id=a.student_id JOIN student_profiles p ON p.user_id=a.student_id
                WHERE p.supervisor_id = ? AND a.review_status='submitted' AND a.submitted_at < ? GROUP BY u.id, u.full_name ORDER BY oldest ASC", [$uid, $staleBefore])->fetchAll();
    $returned = q("SELECT u.id, u.full_name, COUNT(*) AS n FROM attendance a JOIN users u ON u.id=a.student_id JOIN student_profiles p ON p.user_id=a.student_id
                   WHERE p.supervisor_id = ? AND a.review_status='returned' GROUP BY u.id, u.full_name ORDER BY u.full_name", [$uid])->fetchAll();
    $noGoal = q("SELECT u.id, u.full_name FROM users u JOIN student_profiles p ON p.user_id=u.id WHERE p.supervisor_id = ? AND u.is_active=1 AND p.required_hours IS NULL ORDER BY u.full_name", [$uid])->fetchAll();
    render_header('Dashboard', $user, 'Welcome, ' . $user['full_name'] . '.');
    ?>
    <div class="row g-3">
      <div class="col-md-6"><div class="panel"><div class="stat-num"><?= $pending ?></div><div class="stat-label">Entries waiting for your review</div><a class="btn btn-primary btn-sm mt-3" href="review.php">Open review queue</a></div></div>
      <div class="col-md-6"><div class="panel"><div class="stat-num"><?= $nStudents ?></div><div class="stat-label">Active assigned students</div><a class="btn btn-outline-primary btn-sm mt-3" href="students.php">View my students</a></div></div>
    </div>
    <div class="row g-3">
      <div class="col-lg-6"><div class="panel h-100"><h2 class="panel-title">Oldest pending submissions</h2>
        <?php if (!$oldest): ?><p class="text-secondary mb-0">You are all caught up.</p><?php else: ?>
        <ul class="list-unstyled mb-0"><?php foreach ($oldest as $o): ?><li class="mb-2"><a class="fw-semibold" href="review.php?id=<?= (int)$o['id'] ?>"><?= e($o['full_name']) ?></a> <span class="text-secondary">· <?= e(fmt_date($o['work_date'])) ?> · <?= $o['status'] === 'absent' ? 'Absence' : 'Present' ?></span></li><?php endforeach; ?></ul><?php endif; ?>
      </div></div>
      <div class="col-lg-6"><div class="panel h-100"><h2 class="panel-title">Needs attention</h2>
        <?php if (!$stale && !$returned && !$noGoal): ?><p class="text-secondary mb-0">Nothing needs attention right now.</p><?php else: ?>
        <ul class="list-unstyled mb-0">
          <?php foreach ($stale as $r): ?><li class="mb-2"><a class="fw-semibold" href="review.php?student_id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-warning"><?= (int)$r['n'] ?> pending over 3 days</span> <span class="small text-secondary">since <?= e(fmt_date(substr((string)$r['oldest'], 0, 10))) ?></span></li><?php endforeach; ?>
          <?php foreach ($returned as $r): ?><li class="mb-2"><a class="fw-semibold" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-danger"><?= (int)$r['n'] ?> returned, not yet resubmitted</span></li><?php endforeach; ?>
          <?php foreach ($noGoal as $r): ?><li class="mb-2"><a class="fw-semibold" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-secondary">No required hours set</span></li><?php endforeach; ?>
        </ul><?php endif; ?>
      </div></div>
    </div>
    <div class="panel">
      <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="panel-title mb-0">My students' progress</h2><span class="small text-secondary">This week: <?= e(fmt_date($ws)) ?> – <?= e(fmt_date($we)) ?></span></div>
      <?php if (!$mine): ?><p class="text-secondary mb-0">No students are assigned to you yet. The Head Supervisor/Admin assigns students.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr><th>Student</th><th style="min-width:200px">Progress</th><th class="text-end">Approved / required</th><th class="text-end">Approved this week</th></tr></thead><tbody>
        <?php foreach ($mine as $r):
            $req = $r['required_hours'] !== null ? (float)$r['required_hours'] : null; $appr = $r['approved_min'] / 60;
            $pct = $req ? min(100, round($appr / $req * 100, 1)) : null; $done = $req && $appr >= $req; ?>
          <tr><td><a class="fw-semibold text-decoration-none" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a><div class="small text-secondary"><?= e($r['student_no']) ?></div></td>
            <td><?php if ($pct === null): ?><span class="text-secondary">No goal set</span>
              <?php else: ?><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" role="progressbar" aria-label="Progress for <?= e($r['full_name']) ?>" aria-valuenow="<?= e((string)$pct) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar<?= $done ? ' bg-success' : '' ?>" style="width:<?= e((string)$pct) ?>%"></div></div>
                <span class="small text-nowrap"><?= e((string)$pct) ?>%</span><?php if ($done): ?><span class="badge text-bg-success">Completed</span><?php endif; ?></div><?php endif; ?></td>
            <td class="text-end text-nowrap"><?= e(number_format($appr, 2)) ?> / <?= $req !== null ? e(number_format($req, 2)) : '—' ?> h</td>
            <td class="text-end text-nowrap"><a href="student.php?id=<?= (int)$r['id'] ?>&amp;week=<?= e($ws) ?>"><?= e(hrs((int)$r['week_min'])) ?> h</a></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
    <?php render_footer(); exit;
}

// Admin
$c = fn(string $sql) => (int)q($sql)->fetchColumn();
$stats = [
    ['Active students', $c("SELECT COUNT(*) FROM users WHERE role='student' AND is_active=1"), 'students.php'],
    ['Active supervisors', $c("SELECT COUNT(*) FROM users WHERE role='supervisor' AND is_active=1"), 'users.php?role=supervisor'],
    ['Students without a supervisor', $c("SELECT COUNT(*) FROM student_profiles p JOIN users u ON u.id=p.user_id WHERE u.is_active=1 AND p.supervisor_id IS NULL"), 'students.php?supervisor=none'],
    ['Entries pending review (all)', $c("SELECT COUNT(*) FROM attendance WHERE review_status='submitted'"), null],
];

// Needs attention: no supervisor, no goal, or pending for more than 3 days.
$staleBefore = date('Y-m-d H:i:s', time() - 3 * 86400);
$noSup = q("SELECT u.id, u.full_name FROM users u JOIN student_profiles p ON p.user_id=u.id WHERE u.is_active=1 AND p.supervisor_id IS NULL ORDER BY u.full_name")->fetchAll();
$noGoal = q("SELECT u.id, u.full_name FROM users u JOIN student_profiles p ON p.user_id=u.id WHERE u.is_active=1 AND p.required_hours IS NULL ORDER BY u.full_name")->fetchAll();
$stale = q("SELECT u.id, u.full_name, COUNT(*) AS n, MIN(a.submitted_at) AS oldest, s.full_name AS sup
            FROM attendance a JOIN users u ON u.id=a.student_id JOIN student_profiles p ON p.user_id=a.student_id LEFT JOIN users s ON s.id=p.supervisor_id
            WHERE a.review_status='submitted' AND a.submitted_at < ? GROUP BY u.id, u.full_name, s.full_name ORDER BY oldest ASC", [$staleBefore])->fetchAll();

// Supervisor workload.
$workload = q("SELECT s.id, s.full_name,
                      (SELECT COUNT(*) FROM student_profiles p JOIN users u ON u.id=p.user_id WHERE p.supervisor_id=s.id AND u.is_active=1) AS students,
                      (SELECT COUNT(*) FROM attendance a JOIN student_profiles p ON p.user_id=a.student_id WHERE p.supervisor_id=s.id AND a.review_status='submitted') AS pending
               FROM users s WHERE s.role='supervisor' AND s.is_active=1 ORDER BY pending DESC, s.full_name")->fetchAll();

// Student progress overview (first 10; the Students page has the full list).
$progress = q("SELECT u.id, u.full_name, p.student_no, p.required_hours, s.full_name AS sup,
                      COALESCE((SELECT SUM(a.net_minutes) FROM attendance a WHERE a.student_id=u.id AND a.status='present' AND a.review_status='approved'),0) AS approved_min
               FROM users u JOIN student_profiles p ON p.user_id=u.id LEFT JOIN users s ON s.id=p.supervisor_id
               WHERE u.is_active=1 ORDER BY u.full_name LIMIT 10")->fetchAll();

// Recent activity.
$recent = q("SELECT l.action, l.details, l.created_at, u.username FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.created_at DESC, l.id DESC LIMIT 5")->fetchAll();

render_header('Dashboard', $user, 'System overview for the Head Supervisor/Admin.');
?>
<div class="row g-3">
  <?php foreach ($stats as [$label, $val, $href]): ?>
    <div class="col-sm-6 col-xl-3"><div class="panel h-100"><div class="stat-num"><?= $val ?></div><div class="stat-label"><?= e($label) ?></div>
      <?php if ($href): ?><a class="small d-inline-block mt-2" href="<?= e($href) ?>">View</a><?php endif; ?></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
  <div class="col-lg-6"><div class="panel h-100">
    <h2 class="panel-title">Needs attention</h2>
    <?php if (!$noSup && !$noGoal && !$stale): ?>
      <p class="text-secondary mb-0">Nothing needs attention right now.</p>
    <?php else: ?>
      <ul class="list-unstyled mb-0">
        <?php foreach ($noSup as $r): ?><li class="mb-2"><a class="fw-semibold" href="users.php?action=edit&amp;id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-danger">No supervisor</span></li><?php endforeach; ?>
        <?php foreach ($stale as $r): ?><li class="mb-2"><a class="fw-semibold" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-warning"><?= (int)$r['n'] ?> pending over 3 days</span>
          <span class="small text-secondary">since <?= e(fmt_date(substr((string)$r['oldest'], 0, 10))) ?><?= $r['sup'] ? ' · ' . e($r['sup']) : '' ?></span></li><?php endforeach; ?>
        <?php foreach ($noGoal as $r): ?><li class="mb-2"><a class="fw-semibold" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a> <span class="badge text-bg-secondary">No required hours set</span></li><?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div></div>
  <div class="col-lg-6"><div class="panel h-100">
    <h2 class="panel-title">Supervisor workload</h2>
    <?php if (!$workload): ?><p class="text-secondary mb-0">No active supervisors yet. <a href="users.php?action=new">Create one</a>.</p>
    <?php else: ?>
    <div class="table-responsive"><table class="table align-middle mb-0">
      <thead><tr><th>Supervisor</th><th class="text-end">Students</th><th class="text-end">Pending review</th></tr></thead><tbody>
      <?php foreach ($workload as $w): ?><tr><td><?= e($w['full_name']) ?></td><td class="text-end"><?= (int)$w['students'] ?></td>
        <td class="text-end"><?= (int)$w['pending'] > 0 ? '<span class="badge text-bg-warning">' . (int)$w['pending'] . '</span>' : '0' ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div></div>
</div>

<div class="panel">
  <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="panel-title mb-0">Student progress overview</h2><a class="small" href="students.php">View all students</a></div>
  <?php if (!$progress): ?><p class="text-secondary mb-0">No students yet. <a href="users.php?action=new">Create a student account</a>.</p>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Student</th><th>Supervisor</th><th style="min-width:200px">Progress</th><th class="text-end">Approved / required</th></tr></thead><tbody>
    <?php foreach ($progress as $r):
        $req = $r['required_hours'] !== null ? (float)$r['required_hours'] : null;
        $appr = $r['approved_min'] / 60;
        $pct = $req ? min(100, round($appr / $req * 100, 1)) : null; $done = $req && $appr >= $req; ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a><div class="small text-secondary"><?= e($r['student_no']) ?></div></td>
        <td><?= $r['sup'] ? e($r['sup']) : '<span class="text-danger">Not assigned</span>' ?></td>
        <td><?php if ($pct === null): ?><span class="text-secondary">No goal set</span>
            <?php else: ?><div class="d-flex align-items-center gap-2"><div class="progress flex-grow-1" role="progressbar" aria-label="Progress for <?= e($r['full_name']) ?>" aria-valuenow="<?= e((string)$pct) ?>" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar<?= $done ? ' bg-success' : '' ?>" style="width:<?= e((string)$pct) ?>%"></div></div>
              <span class="small text-nowrap"><?= e((string)$pct) ?>%</span><?php if ($done): ?><span class="badge text-bg-success">Completed</span><?php endif; ?></div><?php endif; ?></td>
        <td class="text-end text-nowrap"><?= e(number_format($appr, 2)) ?> / <?= $req !== null ? e(number_format($req, 2)) : '—' ?> h</td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php endif; ?>
</div>

<div class="panel">
  <div class="d-flex justify-content-between align-items-center mb-3"><h2 class="panel-title mb-0">Recent activity</h2><a class="small" href="logs.php">Open activity log</a></div>
  <?php if (!$recent): ?><p class="text-secondary mb-0">No activity recorded yet.</p>
  <?php else: ?>
  <ul class="list-unstyled mb-0">
    <?php foreach ($recent as $r): ?><li class="mb-2"><code><?= e($r['action']) ?></code> <?= e($r['details']) ?>
      <div class="small text-secondary"><?= e($r['username'] ?? 'unknown user') ?> · <?= e(fmt_datetime($r['created_at'])) ?></div></li><?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>

<div class="d-flex gap-2 flex-wrap">
  <a class="btn btn-primary" href="users.php?action=new">Create an account</a>
  <a class="btn btn-outline-primary" href="students.php">Browse students</a>
  <a class="btn btn-outline-primary" href="reports.php">Open reports</a>
</div>
<?php render_footer();
