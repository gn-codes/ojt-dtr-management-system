<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$uid = (int)$user['id']; $role = $user['role'];

/* Official report = approved records only. Drafts, pending and returned entries are never included. */
$from = (string)($_GET['from'] ?? ''); $to = (string)($_GET['to'] ?? '');
$studentF = (int)($_GET['student_id'] ?? 0); $supF = (int)($_GET['supervisor'] ?? 0);
$type = (string)($_GET['type'] ?? '');
$where = ['a.review_status = "approved"']; $params = [];
$filterErr = [];
if ($from !== '') { if (valid_date($from)) { $where[] = 'a.work_date >= ?'; $params[] = $from; } else { $filterErr[] = 'The "from" date is not valid.'; $from = ''; } }
if ($to !== '') { if (valid_date($to)) { $where[] = 'a.work_date <= ?'; $params[] = $to; } else { $filterErr[] = 'The "to" date is not valid.'; $to = ''; } }
if ($from !== '' && $to !== '' && $from > $to) { $filterErr[] = 'The "from" date must not be after the "to" date.'; $where[] = '1=0'; }
if (in_array($type, ['present', 'absent'], true)) { $where[] = 'a.status = ?'; $params[] = $type; } else { $type = ''; }

// Role scope enforced on the server.
if ($role === 'student') { $where[] = 'a.student_id = ?'; $params[] = $uid; $studentF = 0; $supF = 0; }
elseif ($role === 'supervisor') { $where[] = 'p.supervisor_id = ?'; $params[] = $uid; $supF = 0; }
elseif ($supF) { $where[] = 'p.supervisor_id = ?'; $params[] = $supF; }
if ($studentF && $role !== 'student') { $where[] = 'a.student_id = ?'; $params[] = $studentF; }
$w = implode(' AND ', $where);
$from_sql = 'FROM attendance a JOIN users u ON u.id = a.student_id JOIN student_profiles p ON p.user_id = a.student_id LEFT JOIN users r ON r.id = a.reviewed_by';
$order = 'ORDER BY a.work_date DESC, u.full_name ASC, a.id DESC';

function csv_safe($v): string {
    $s = (string)$v;
    return ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) ? "'" . $s : $s;
}

if (($_GET['export'] ?? '') === 'csv' && !$filterErr) {
    $rows = q("SELECT a.work_date, u.full_name, p.student_no, a.status, a.time_in, a.time_out, a.break_minutes, a.net_minutes, a.absence_reason, r.full_name AS reviewer, a.reviewed_at, a.review_remarks
               $from_sql WHERE $w $order", $params);
    log_activity($uid, 'report_exported', 'CSV export; from=' . ($from ?: '-') . ' to=' . ($to ?: '-') . ' student=' . ($studentF ?: 'all') . ' supervisor=' . ($supF ?: 'all') . ' type=' . ($type ?: 'all'));
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="attendance_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Date', 'Student', 'Student No', 'Attendance', 'Time In', 'Time Out', 'Break (min)', 'Net Hours', 'Absence Reason', 'Reviewed By', 'Reviewed At', 'Remarks']);
    foreach ($rows as $r) {
        fputcsv($out, array_map('csv_safe', [
            $r['work_date'], $r['full_name'], $r['student_no'], $r['status'] === 'present' ? 'Present' : 'Absent',
            $r['time_in'] ? substr($r['time_in'], 0, 5) : '', $r['time_out'] ? substr($r['time_out'], 0, 5) : '',
            $r['status'] === 'present' ? $r['break_minutes'] : '', $r['status'] === 'present' ? hrs((int)$r['net_minutes']) : '',
            $r['absence_reason'] ?? '', $r['reviewer'] ?? '', $r['reviewed_at'] ?? '', $r['review_remarks'] ?? '',
        ]));
    }
    fclose($out); exit;
}

$page = page_num(); $size = page_size();
$total = (int)q("SELECT COUNT(*) $from_sql WHERE $w", $params)->fetchColumn();
$sumMin = (int)q("SELECT COALESCE(SUM(CASE WHEN a.status='present' THEN a.net_minutes ELSE 0 END),0) $from_sql WHERE $w", $params)->fetchColumn();
$rows = q("SELECT a.*, u.full_name, p.student_no, r.full_name AS reviewer $from_sql WHERE $w $order LIMIT $size OFFSET " . (($page - 1) * $size), $params)->fetchAll();

$studentList = []; $supList = [];
if ($role === 'admin') {
    $studentList = q('SELECT id, full_name FROM users WHERE role = "student" ORDER BY full_name')->fetchAll();
    $supList = q('SELECT id, full_name FROM users WHERE role = "supervisor" ORDER BY full_name')->fetchAll();
} elseif ($role === 'supervisor') {
    $studentList = q('SELECT u.id, u.full_name FROM users u JOIN student_profiles p ON p.user_id = u.id WHERE p.supervisor_id = ? ORDER BY u.full_name', [$uid])->fetchAll();
}
$filters = ['from' => $from, 'to' => $to, 'student_id' => $studentF ?: null, 'supervisor' => $supF ?: null, 'type' => $type];

render_header($role === 'student' ? 'My attendance report' : 'Attendance reports', $user, 'Official report: approved records only. Drafts, pending and returned entries are excluded.');
?>
<div class="panel">
  <?php if ($filterErr): ?><div class="alert alert-danger" role="alert"><?php foreach ($filterErr as $fe) echo '<div>' . e($fe) . '</div>'; ?></div><?php endif; ?>
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <?php if ($studentList): ?><div class="col-md-3"><label class="form-label" for="student_id">Student</label><select class="form-select" id="student_id" name="student_id"><option value="">All students</option>
      <?php foreach ($studentList as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $studentF === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <?php if ($supList): ?><div class="col-md-3"><label class="form-label" for="supervisor">Supervisor</label><select class="form-select" id="supervisor" name="supervisor"><option value="">All supervisors</option>
      <?php foreach ($supList as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $supF === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-md-2"><label class="form-label" for="type">Attendance</label><select class="form-select" id="type" name="type"><option value="">All</option><option value="present" <?= $type === 'present' ? 'selected' : '' ?>>Present</option><option value="absent" <?= $type === 'absent' ? 'selected' : '' ?>>Absent</option></select></div>
    <div class="col-auto d-flex gap-2"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-link" href="reports.php">Clear</a></div>
  </form>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div><strong><?= $total ?></strong> approved record<?= $total === 1 ? '' : 's' ?> · <strong><?= e(hrs($sumMin)) ?> h</strong> approved hours in this filter</div>
    <?php if (!$filterErr && $total): ?><a class="btn btn-outline-primary btn-sm" href="reports.php<?= e(qs($filters, ['export' => 'csv'])) ?>">Download CSV</a><?php endif; ?>
  </div>
  <?php if (!$rows): ?><p class="text-secondary mb-0">No approved records match these filters.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Date</th><?php if ($role !== 'student'): ?><th>Student</th><?php endif; ?><th>Attendance</th><th>Time in</th><th>Time out</th><th>Break</th><th>Net hours</th><th>Approved by</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td><?= e(fmt_date($r['work_date'])) ?></td>
        <?php if ($role !== 'student'): ?><td><?= e($r['full_name']) ?><div class="small text-secondary"><?= e($r['student_no']) ?></div></td><?php endif; ?>
        <?php if ($r['status'] === 'present'): ?><td>Present</td><td><?= e(fmt_time($r['time_in'])) ?></td><td><?= e(fmt_time($r['time_out'])) ?></td><td><?= (int)$r['break_minutes'] ?> min</td><td><?= e(hrs((int)$r['net_minutes'])) ?></td>
        <?php else: ?><td>Absent</td><td colspan="4" class="text-secondary">Reason: <?= e($r['absence_reason']) ?></td><?php endif; ?>
        <td><?= e($r['reviewer'] ?? '—') ?><div class="small text-secondary"><?= e(fmt_datetime($r['reviewed_at'])) ?></div></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pagination($total, $page, $filters); endif; ?>
</div>
<?php render_footer();
