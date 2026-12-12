<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('student');
$week = (string)($_GET['week'] ?? '');
$week = valid_date($week) ? week_start($week) : week_start(today());
$student = get_student((int)$user['id']);
render_header('My attendance', $user, 'Weekly view, Monday to Sunday. Only approved Present hours are counted.');
?>
<div class="panel">
  <?php render_week_summary($student, $week, 'attendance.php', [], true); ?>
</div>
<?php render_footer();
