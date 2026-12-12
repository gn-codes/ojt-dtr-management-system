<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('supervisor');   // only assigned supervisors review; admin cannot
$uid = (int)$user['id'];

/** Loads an entry only if it belongs to a student assigned to this supervisor. */
function load_reviewable(int $id, int $uid, bool $lock = false): ?array {
    return q('SELECT a.*, u.full_name AS student_name, p.student_no, p.required_hours
              FROM attendance a JOIN student_profiles p ON p.user_id = a.student_id JOIN users u ON u.id = a.student_id
              WHERE a.id = ? AND p.supervisor_id = ?' . ($lock ? ' FOR UPDATE' : ''), [$id, $uid])->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0);
    $decision = $_POST['decision'] ?? '';
    $remarks = trim((string)($_POST['remarks'] ?? ''));
    if (!in_array($decision, ['approve', 'return'], true)) forbidden();

    $pdo = db(); $pdo->beginTransaction();
    $a = load_reviewable($id, $uid, true);          // ownership/assignment check + row lock
    if (!$a) { $pdo->rollBack(); forbidden(); }
    if ($a['review_status'] !== 'submitted') {      // state re-check
        $pdo->rollBack();
        flash('warning', 'That entry is no longer waiting for review (status: ' . $a['review_status'] . ').');
        redirect('review.php');
    }
    if ($decision === 'return' && $remarks === '') {
        $pdo->rollBack();
        flash('danger', 'Remarks are required when returning an entry. Tell the student what to correct.');
        redirect('review.php?id=' . $id);
    }
    if (mb_strlen($remarks) > 500) {
        $pdo->rollBack();
        flash('danger', 'Remarks can be at most 500 characters.');
        redirect('review.php?id=' . $id);
    }
    $newStatus = $decision === 'approve' ? 'approved' : 'returned';
    q('UPDATE attendance SET review_status = ?, reviewed_by = ?, reviewed_at = ?, review_remarks = ?, updated_at = ? WHERE id = ? AND review_status = "submitted"',
      [$newStatus, $uid, now(), $remarks !== '' ? $remarks : null, now(), $id]);
    $kind = $a['status'] === 'absent' ? 'absence' : 'attendance';
    $msg = 'Your ' . $kind . ' for ' . fmt_date($a['work_date']) . ' was ' . $newStatus . ' by ' . $user['full_name'] . '.';
    notify((int)$a['student_id'], $newStatus, $msg, 'day.php?date=' . $a['work_date']);
    $pdo->commit();
    log_activity($uid, 'attendance_' . $newStatus, 'Entry #' . $id . ' (' . $a['work_date'] . ') for student #' . $a['student_id']);
    flash('success', 'Entry ' . $newStatus . '. ' . ($newStatus === 'approved' ? 'It now counts toward the student\'s OJT hours.' : 'The student has been notified.'));
    redirect('review.php');
}

$id = (int)($_GET['id'] ?? 0);
if ($id) {
    $a = load_reviewable($id, $uid);
    if (!$a) not_found();
    render_header('Review entry', $user, $a['student_name'] . ' (' . $a['student_no'] . ') · ' . fmt_date($a['work_date'], 'l, F j, Y'));
    $p = ojt_progress((int)$a['student_id'], $a['required_hours']);
    ?>
    <p><a href="review.php">&larr; Back to review queue</a></p>
    <div class="row g-3">
      <div class="col-lg-7"><div class="panel h-100">
        <div class="d-flex justify-content-between mb-3"><h2 class="panel-title mb-0">Submitted entry</h2><?= status_badge($a['review_status']) ?></div>
        <dl class="row mb-0">
          <dt class="col-sm-4">Attendance</dt><dd class="col-sm-8"><?= $a['status'] === 'present' ? 'Present' : 'Not present / Absent' ?></dd>
          <?php if ($a['status'] === 'present'): ?>
            <dt class="col-sm-4">Time in</dt><dd class="col-sm-8"><?= e(fmt_time($a['time_in'])) ?></dd>
            <dt class="col-sm-4">Time out</dt><dd class="col-sm-8"><?= e(fmt_time($a['time_out'])) ?></dd>
            <dt class="col-sm-4">Break</dt><dd class="col-sm-8"><?= (int)$a['break_minutes'] ?> minutes</dd>
            <dt class="col-sm-4">Net hours</dt><dd class="col-sm-8 fw-semibold"><?= e(hrs((int)$a['net_minutes'])) ?> h</dd>
          <?php else: ?>
            <dt class="col-sm-4">Reason</dt><dd class="col-sm-8"><?= e($a['absence_reason']) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4">Submitted</dt><dd class="col-sm-8"><?= e(fmt_datetime($a['submitted_at'])) ?></dd>
        </dl>
        <p class="mt-3 mb-0"><a href="day.php?date=<?= e($a['work_date']) ?>&amp;student_id=<?= (int)$a['student_id'] ?>">View this day's notes and details</a></p>
      </div></div>
      <div class="col-lg-5"><div class="panel h-100">
        <h2 class="panel-title">Student progress</h2>
        <?php render_progress($p, $a['required_hours']); ?>
      </div></div>
    </div>
    <?php if ($a['review_status'] === 'submitted'): ?>
    <div class="panel">
      <h2 class="panel-title">Your decision</h2>
      <form method="post">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
        <div class="mb-3"><label class="form-label" for="remarks">Remarks</label>
          <textarea class="form-control" id="remarks" name="remarks" rows="3" maxlength="500" aria-describedby="rm-help"></textarea>
          <div id="rm-help" class="form-text">Optional when approving. Required when returning, so the student knows what to correct.</div></div>
        <div class="d-flex flex-wrap gap-2">
          <button class="btn btn-success" type="submit" name="decision" value="approve" data-confirm="Approve this entry? Approved hours are counted toward the student's OJT total.">Approve</button>
          <button class="btn btn-outline-danger" type="submit" name="decision" value="return" data-confirm="Return this entry to the student for correction?">Return to student</button>
        </div>
      </form>
    </div>
    <?php else: ?><div class="alert alert-info">This entry is <?= e($a['review_status']) ?> and cannot be reviewed.</div><?php endif;
    render_footer(); exit;
}

/* Queue */
$page = page_num(); $size = page_size();
$studentFilter = (int)($_GET['student_id'] ?? 0);
$where = 'p.supervisor_id = ? AND a.review_status = "submitted"'; $params = [$uid];
if ($studentFilter) { $where .= ' AND a.student_id = ?'; $params[] = $studentFilter; }
$total = (int)q("SELECT COUNT(*) FROM attendance a JOIN student_profiles p ON p.user_id = a.student_id WHERE $where", $params)->fetchColumn();
$rows = q("SELECT a.id, a.work_date, a.status, a.net_minutes, a.submitted_at, u.full_name, p.student_no
           FROM attendance a JOIN student_profiles p ON p.user_id = a.student_id JOIN users u ON u.id = a.student_id
           WHERE $where ORDER BY a.submitted_at ASC, a.id ASC LIMIT $size OFFSET " . (($page - 1) * $size), $params)->fetchAll();
$myStudents = q('SELECT u.id, u.full_name FROM users u JOIN student_profiles p ON p.user_id = u.id WHERE p.supervisor_id = ? ORDER BY u.full_name', [$uid])->fetchAll();

render_header('Review queue', $user, 'Attendance and absences submitted by your assigned students, oldest first.');
?>
<div class="panel">
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-sm-6 col-md-4"><label class="form-label" for="student_id">Student</label>
      <select class="form-select" id="student_id" name="student_id"><option value="">All assigned students</option>
        <?php foreach ($myStudents as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $studentFilter === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
  </form>
  <?php if (!$rows): ?>
    <p class="text-secondary mb-0">Nothing is waiting for review. New submissions will appear here and in your notifications.</p>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Student</th><th>Date</th><th>Type</th><th>Net hours</th><th>Submitted</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e($r['full_name']) ?><div class="small text-secondary"><?= e($r['student_no']) ?></div></td>
        <td><?= e(fmt_date($r['work_date'], 'D, M j, Y')) ?></td>
        <td><?= $r['status'] === 'present' ? 'Present' : 'Absence' ?></td>
        <td><?= $r['status'] === 'present' ? e(hrs((int)$r['net_minutes'])) : '—' ?></td>
        <td><?= e(fmt_datetime($r['submitted_at'])) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-primary" href="review.php?id=<?= (int)$r['id'] ?>">Review</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pagination($total, $page, ['student_id' => $studentFilter ?: null]); endif; ?>
</div>
<?php render_footer();
