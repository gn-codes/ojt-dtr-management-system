<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('supervisor', 'admin');
$sid = (int)($_GET['id'] ?? 0);
$stu = authorize_student($user, $sid);
$week = (string)($_GET['week'] ?? '');
$week = valid_date($week) ? week_start($week) : week_start(today());
$p = ojt_progress($sid, $stu['required_hours']);
$pending = (int)q("SELECT COUNT(*) FROM attendance WHERE student_id = ? AND review_status = 'submitted'", [$sid])->fetchColumn();

render_header($stu['full_name'], $user, 'Student profile and OJT summary (read-only).');
?>
<p><a href="students.php">&larr; Back to students</a></p>
<?php render_completion_banner($p, false); ?>
<div class="row g-3">
  <div class="col-lg-5"><div class="panel h-100">
    <h2 class="panel-title">Profile and OJT information</h2>
    <dl class="row mb-0">
      <dt class="col-sm-5">Student number</dt><dd class="col-sm-7"><?= e($stu['student_no']) ?></dd>
      <dt class="col-sm-5">Username</dt><dd class="col-sm-7"><?= e($stu['username']) ?></dd>
      <dt class="col-sm-5">Course</dt><dd class="col-sm-7"><?= e($stu['course']) ?></dd>
      <dt class="col-sm-5">Host company</dt><dd class="col-sm-7"><?= e($stu['host_company'] ?: '—') ?></dd>
      <dt class="col-sm-5">Supervisor</dt><dd class="col-sm-7"><?= $stu['supervisor_name'] ? e($stu['supervisor_name']) : 'Not assigned' ?></dd>
      <dt class="col-sm-5">Account</dt><dd class="col-sm-7"><?= $stu['is_active'] ? 'Active' : 'Inactive' ?></dd>
    </dl>
    <div class="mt-3 d-flex gap-2 flex-wrap">
      <a class="btn btn-primary btn-sm" href="calendar.php?student_id=<?= $sid ?>">Calendar and notes</a>
      <?php if ($user['role'] === 'supervisor' && $pending): ?><a class="btn btn-outline-primary btn-sm" href="review.php?student_id=<?= $sid ?>"><?= $pending ?> pending to review</a><?php endif; ?>
      <?php if ($user['role'] === 'admin'): ?><a class="btn btn-outline-secondary btn-sm" href="users.php?action=edit&amp;id=<?= $sid ?>">Edit account</a><?php endif; ?>
    </div>
  </div></div>
  <div class="col-lg-7"><div class="panel h-100"><h2 class="panel-title">OJT progress</h2>
    <?php render_progress($p, $stu['required_hours']); ?>
    <?php if ($p['complete'] && $p['completed_on']): ?><p class="mt-2 mb-0"><strong>Completion date:</strong> <?= e(fmt_date($p['completed_on'])) ?></p><?php endif; ?>
  </div></div>
</div>
<div class="panel"><h2 class="panel-title">Weekly summary</h2>
  <?php render_week_summary($stu, $week, 'student.php', ['id' => $sid], false); ?>
</div>
<?php render_footer();
