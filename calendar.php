<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$isStudent = $user['role'] === 'student';
if ($isStudent) { $sid = (int)$user['id']; }
else {
    $sid = (int)($_GET['student_id'] ?? 0);
    if (!$sid) { flash('info', 'Choose a student to view their calendar.'); redirect('students.php'); }
}
$student = authorize_student($user, $sid);

$month = (string)($_GET['month'] ?? '');
if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || !valid_date($month . '-01')) $month = date('Y-m');
$first = $month . '-01';
$last = (new DateTime($first))->modify('last day of this month')->format('Y-m-d');
$gridStart = week_start($first);
$gridEnd = add_days(week_start($last), 6);

$att = []; foreach (q('SELECT work_date, status, review_status, net_minutes FROM attendance WHERE student_id = ? AND work_date BETWEEN ? AND ?', [$sid, $gridStart, $gridEnd])->fetchAll() as $r) $att[$r['work_date']] = $r;
$noteCt = []; foreach (q('SELECT note_date, COUNT(*) c FROM notes WHERE student_id = ? AND note_date BETWEEN ? AND ? GROUP BY note_date', [$sid, $gridStart, $gridEnd])->fetchAll() as $r) $noteCt[$r['note_date']] = (int)$r['c'];

$keep = $isStudent ? [] : ['student_id' => $sid];
$prev = (new DateTime($first))->modify('-1 month')->format('Y-m');
$next = (new DateTime($first))->modify('+1 month')->format('Y-m');
$labels = ['draft' => 'Draft', 'submitted' => 'Pending', 'approved' => 'Approved', 'returned' => 'Returned'];

render_header($isStudent ? 'Calendar and notes' : 'Calendar: ' . $student['full_name'], $user,
    $isStudent ? 'Select a date to see its attendance and write notes.' : 'Select a date to see attendance and notes (read-only).');
?>
<div class="panel">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div class="btn-group" role="group" aria-label="Month navigation">
      <a class="btn btn-outline-secondary btn-sm" href="calendar.php<?= e(qs($keep, ['month' => $prev])) ?>">Previous month</a>
      <a class="btn btn-outline-secondary btn-sm" href="calendar.php<?= e(qs($keep, ['month' => date('Y-m')])) ?>">This month</a>
      <a class="btn btn-outline-secondary btn-sm" href="calendar.php<?= e(qs($keep, ['month' => $next])) ?>">Next month</a>
    </div>
    <strong class="fs-5"><?= e(fmt_date($first, 'F Y')) ?></strong>
  </div>
  <table class="cal w-100">
    <thead><tr><?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $dn): ?><th scope="col"><?= $dn ?></th><?php endforeach; ?></tr></thead>
    <tbody>
    <?php for ($d = $gridStart; $d <= $gridEnd; $d = add_days($d, 1)):
        if ($d === $gridStart || (int)(new DateTime($d))->format('N') === 1) echo '<tr>';
        $a = $att[$d] ?? null; $nc = $noteCt[$d] ?? 0;
        $cls = 'cal-cell' . ($d === today() ? ' today' : '') . (substr($d, 0, 7) !== $month ? ' other' : '');
        $aria = fmt_date($d, 'l, F j') . ($a ? ', ' . ($a['status'] === 'absent' ? 'absent' : 'present') . ', ' . $labels[$a['review_status']] : ', no entry') . ($nc ? ", $nc notes" : '');
    ?>
      <td><a class="<?= $cls ?>" href="<?= e('day.php' . qs(['date' => $d, 'student_id' => $isStudent ? null : $sid])) ?>" aria-label="<?= e($aria) ?>">
        <span class="cal-day"><?= (int)substr($d, 8, 2) ?></span>
        <?php if ($a): ?>
          <span class="cal-tag <?= e($a['review_status']) ?>"><?= $a['status'] === 'absent' ? 'Absent' : e(hrs((int)$a['net_minutes'])) . ' h' ?></span>
          <span class="cal-tag <?= e($a['review_status']) ?>"><?= e($labels[$a['review_status']]) ?></span>
        <?php endif; ?>
        <?php if ($nc): ?><span class="cal-tag note"><?= $nc ?> note<?= $nc > 1 ? 's' : '' ?></span><?php endif; ?>
      </a></td>
    <?php if ((int)(new DateTime($d))->format('N') === 7) echo '</tr>'; endfor; ?>
    </tbody>
  </table>
  <p class="small text-secondary mt-3 mb-0">Green = approved, yellow = pending review, red = returned, grey = draft. Hours shown are not counted until approved.</p>
</div>
<?php render_footer();
