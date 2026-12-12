<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('supervisor', 'admin');
$isAdmin = $user['role'] === 'admin';
$page = page_num(); $size = page_size();
$search = trim((string)($_GET['search'] ?? ''));
$supFilter = (string)($_GET['supervisor'] ?? '');

$where = ['u.role = "student"']; $params = [];
if (!$isAdmin) { $where[] = 'p.supervisor_id = ?'; $params[] = $user['id']; }
elseif ($supFilter === 'none') { $where[] = 'p.supervisor_id IS NULL'; }
elseif (ctype_digit($supFilter) && $supFilter !== '') { $where[] = 'p.supervisor_id = ?'; $params[] = (int)$supFilter; }
if ($search !== '') { $where[] = '(u.full_name LIKE ? OR p.student_no LIKE ? OR u.username LIKE ?)'; $like = '%' . addcslashes($search, '%_\\') . '%'; array_push($params, $like, $like, $like); }
$w = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM users u JOIN student_profiles p ON p.user_id = u.id WHERE $w", $params)->fetchColumn();
$rows = q("SELECT u.id, u.full_name, u.is_active, p.student_no, p.course, p.host_company, p.required_hours, s.full_name AS supervisor_name,
                  COALESCE((SELECT SUM(a.net_minutes) FROM attendance a WHERE a.student_id = u.id AND a.status='present' AND a.review_status='approved'),0) AS approved_min,
                  (SELECT COUNT(*) FROM attendance a WHERE a.student_id = u.id AND a.review_status='submitted') AS pending
           FROM users u JOIN student_profiles p ON p.user_id = u.id LEFT JOIN users s ON s.id = p.supervisor_id
           WHERE $w ORDER BY u.full_name LIMIT $size OFFSET " . (($page - 1) * $size), $params)->fetchAll();
$supervisors = $isAdmin ? q('SELECT id, full_name FROM users WHERE role = "supervisor" ORDER BY full_name')->fetchAll() : [];

render_header($isAdmin ? 'Students' : 'My students', $user, $isAdmin ? 'All students in the system.' : 'Students assigned to you.');
?>
<div class="panel">
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-md-5"><label class="form-label" for="search">Search</label><input class="form-control" id="search" name="search" value="<?= e($search) ?>" placeholder="Name, student number or username"></div>
    <?php if ($isAdmin): ?><div class="col-md-4"><label class="form-label" for="supervisor">Supervisor</label>
      <select class="form-select" id="supervisor" name="supervisor"><option value="">All</option><option value="none" <?= $supFilter === 'none' ? 'selected' : '' ?>>Not assigned</option>
        <?php foreach ($supervisors as $s): ?><option value="<?= (int)$s['id'] ?>" <?= $supFilter === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Search</button> <a class="btn btn-link" href="students.php">Clear</a></div>
  </form>
  <?php if (!$rows): ?><p class="text-secondary mb-0">No students match. <?= $isAdmin ? '' : 'Students appear here once the Head Supervisor/Admin assigns them to you.' ?></p><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Student</th><th>Course</th><?php if ($isAdmin): ?><th>Supervisor</th><?php endif; ?><th>Approved / required</th><th>Pending</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r):
        $req = $r['required_hours'] !== null ? (float)$r['required_hours'] : null;
        $pct = $req ? min(100, round($r['approved_min'] / 60 / $req * 100)) : null; ?>
      <tr><td><a class="fw-semibold text-decoration-none" href="student.php?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a>
            <div class="small text-secondary"><?= e($r['student_no']) ?><?= $r['is_active'] ? '' : ' · inactive' ?></div></td>
        <td><?= e($r['course']) ?><div class="small text-secondary"><?= e($r['host_company']) ?></div></td>
        <?php if ($isAdmin): ?><td><?= $r['supervisor_name'] ? e($r['supervisor_name']) : '<span class="text-danger">Not assigned</span>' ?></td><?php endif; ?>
        <td><?= e(hrs((int)$r['approved_min'])) ?> / <?= $req !== null ? e(number_format($req, 2)) : 'not set' ?> h<?= $pct !== null ? ' <span class="text-secondary">(' . $pct . '%)</span>' : '' ?></td>
        <td><?= (int)$r['pending'] > 0 ? '<span class="badge text-bg-warning">' . (int)$r['pending'] . '</span>' : '0' ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="student.php?id=<?= (int)$r['id'] ?>">Open</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pagination($total, $page, ['search' => $search, 'supervisor' => $supFilter]); endif; ?>
</div>
<?php render_footer();
