<?php
declare(strict_types=1);

function icon(string $name): string {
    $p = [
        'dashboard' => '<rect x="3" y="3" width="7" height="9"/><rect x="14" y="3" width="7" height="5"/><rect x="14" y="12" width="7" height="9"/><rect x="3" y="16" width="7" height="5"/>',
        'clock'     => '<circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>',
        'calendar'  => '<rect x="3" y="4" width="18" height="17" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="16" y1="2" x2="16" y2="6"/>',
        'check'     => '<polyline points="20 6 9 17 4 12"/>',
        'inbox'     => '<polyline points="22 12 16 12 14 15 10 15 8 12 2 12"/><path d="M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z"/>',
        'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
        'settings'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>',
        'report'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/>',
        'bell'      => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/>',
        'menu'      => '<line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>',
        'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'log'       => '<path d="M4 4h16v16H4z"/><line x1="8" y1="9" x2="16" y2="9"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>',
        'award'     => '<circle cx="12" cy="8" r="6"/><path d="M15.5 13.5 17 22l-5-3-5 3 1.5-8.5"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($p[$name] ?? '') . '</svg>';
}

function nav_items(string $role): array {
    return match ($role) {
        'student' => [
            ['dashboard.php', 'Dashboard', 'dashboard'],
            ['attendance.php', 'My attendance', 'clock'],
            ['calendar.php', 'Calendar & notes', 'calendar'],
            ['reports.php', 'My report', 'report'],
            ['notifications.php', 'Notifications', 'bell'],
        ],
        'supervisor' => [
            ['dashboard.php', 'Dashboard', 'dashboard'],
            ['review.php', 'Review queue', 'inbox'],
            ['students.php', 'My students', 'users'],
            ['reports.php', 'Reports', 'report'],
            ['notifications.php', 'Notifications', 'bell'],
        ],
        default => [
            ['dashboard.php', 'Dashboard', 'dashboard'],
            ['students.php', 'Students', 'users'],
            ['users.php', 'Accounts', 'settings'],
            ['reports.php', 'Reports', 'report'],
            ['logs.php', 'Activity log', 'log'],
            ['notifications.php', 'Notifications', 'bell'],
        ],
    };
}

function render_header(string $title, array $user, ?string $subtitle = null): void {
    $current = basename($_SERVER['SCRIPT_NAME']);
    $groups = ['attendance.php' => 'attendance.php', 'entry.php' => 'attendance.php',
               'day.php' => $user['role'] === 'student' ? 'calendar.php' : 'students.php',
               'student.php' => 'students.php', 'calendar.php' => $user['role'] === 'student' ? 'calendar.php' : 'students.php'];
    $active = $groups[$current] ?? $current;
    $unread = unread_count((int)$user['id']);
    $roleLabel = ['student' => 'Student', 'supervisor' => 'Supervisor', 'admin' => 'Head Supervisor / Admin'][$user['role']];
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> | OJT DTR</title>
<link rel="stylesheet" href="assets/vendor/bootstrap/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
<a class="visually-hidden-focusable skip-link" href="#main">Skip to main content</a>
<div class="app-shell">
  <aside class="sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="sidebar" aria-label="Main navigation">
    <div class="offcanvas-header d-lg-none">
      <span class="brand">OJT DTR</span>
      <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close menu"></button>
    </div>
    <div class="offcanvas-body flex-column p-0">
      <div class="brand d-none d-lg-block">OJT DTR<small>Daily time record</small></div>
      <nav class="nav flex-column sidebar-nav">
        <?php foreach (nav_items($user['role']) as [$href, $label, $ic]): ?>
          <a class="nav-link<?= $active === $href ? ' active' : '' ?>" href="<?= e($href) ?>"<?= $active === $href ? ' aria-current="page"' : '' ?>>
            <?= icon($ic) ?><span><?= e($label) ?></span>
            <?php if ($href === 'notifications.php' && $unread > 0): ?><span class="badge rounded-pill text-bg-light ms-auto"><?= $unread ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="sidebar-user mt-auto">
        <div class="fw-semibold text-truncate"><?= e($user['full_name']) ?></div>
        <div class="small opacity-75 mb-2"><?= e($roleLabel) ?></div>
        <a class="small d-block mb-2 text-white-50" href="password.php">Change password</a>
        <form method="post" action="logout.php"><?= csrf_field() ?>
          <button class="btn btn-sm btn-outline-light w-100" type="submit"><?= icon('logout') ?> Sign out</button>
        </form>
      </div>
    </div>
  </aside>

  <div class="content-wrap">
    <header class="topbar d-lg-none">
      <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open menu"><?= icon('menu') ?> Menu</button>
      <span class="fw-semibold">OJT DTR</span>
      <a class="btn btn-outline-secondary btn-sm position-relative" href="notifications.php" aria-label="Notifications (<?= $unread ?> unread)"><?= icon('bell') ?>
        <?php if ($unread > 0): ?><span class="badge rounded-pill text-bg-danger notif-dot"><?= $unread ?></span><?php endif; ?></a>
    </header>
    <main id="main" class="main-pad">
      <div class="page-head">
        <div>
          <h1 class="h3 mb-1"><?= e($title) ?></h1>
          <?php if ($subtitle): ?><p class="text-secondary mb-0"><?= e($subtitle) ?></p><?php endif; ?>
        </div>
        <a class="btn btn-outline-secondary position-relative d-none d-lg-inline-flex" href="notifications.php" aria-label="Notifications (<?= $unread ?> unread)"><?= icon('bell') ?>
          <?php if ($unread > 0): ?><span class="badge rounded-pill text-bg-danger notif-dot"><?= $unread ?></span><?php endif; ?></a>
      </div>
      <?php foreach (flashes() as [$type, $msg]): ?>
        <div class="alert alert-<?= e($type) ?> alert-dismissible fade show" role="<?= $type === 'danger' ? 'alert' : 'status' ?>">
          <?= e($msg) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
<?php
}

function render_footer(): void { ?>
    </main>
  </div>
</div>
<script src="assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php }

function pagination(int $total, int $page, array $params = []): void {
    $size = page_size();
    $pages = (int)max(1, ceil($total / $size));
    if ($pages <= 1) return;
    echo '<nav aria-label="Pagination"><ul class="pagination pagination-sm justify-content-center mb-0 mt-3">';
    $link = fn(int $p, string $label, bool $disabled = false, bool $active = false) =>
        '<li class="page-item' . ($disabled ? ' disabled' : '') . ($active ? ' active' : '') . '"><a class="page-link" href="'
        . e(qs($params, ['page' => $p])) . '"' . ($active ? ' aria-current="page"' : '') . '>' . $label . '</a></li>';
    echo $link(max(1, $page - 1), 'Previous', $page <= 1);
    $start = max(1, $page - 2); $end = min($pages, $page + 2);
    for ($i = $start; $i <= $end; $i++) echo $link($i, (string)$i, false, $i === $page);
    echo $link(min($pages, $page + 1), 'Next', $page >= $pages);
    echo '</ul></nav><p class="text-center text-secondary small mt-2 mb-0">Page ' . $page . ' of ' . $pages . ' (' . $total . ' records)</p>';
}

/** Progress block shared by student dashboard and student detail pages. */
function render_progress(array $p, ?string $requiredHours): void {
    if ($p['required_min'] === null): ?>
      <p class="text-secondary mb-0">No required OJT hours have been set yet.</p>
    <?php return; endif; ?>
    <div class="row g-3 text-center mb-3">
      <div class="col-4"><div class="stat-num"><?= e(hrs($p['required_min'])) ?></div><div class="stat-label">Required hours</div></div>
      <div class="col-4"><div class="stat-num text-success"><?= e(hrs($p['approved_min'])) ?></div><div class="stat-label">Approved hours</div></div>
      <div class="col-4"><div class="stat-num"><?= e(hrs($p['remaining_min'])) ?></div><div class="stat-label">Remaining hours</div></div>
    </div>
    <div class="progress" role="progressbar" aria-label="OJT progress" aria-valuenow="<?= e((string)$p['percent']) ?>" aria-valuemin="0" aria-valuemax="100" style="height:1.1rem">
      <div class="progress-bar<?= $p['complete'] ? ' bg-success' : '' ?>" style="width:<?= e((string)$p['percent']) ?>%"><?= e((string)$p['percent']) ?>%</div>
    </div>
    <p class="small text-secondary mt-2 mb-0">Only approved Present attendance counts toward these hours.</p>
<?php }

function render_completion_banner(array $p, bool $ownView): void {
    if (!$p['complete']) return; ?>
    <div class="completion-banner" role="status">
      <?= icon('award') ?>
      <div>
        <strong><?= $ownView ? 'Congratulations! You have completed your required OJT hours.' : 'This student has completed the required OJT hours.' ?></strong>
        <div class="small">Approved <?= e(hrs($p['approved_min'])) ?> of <?= e(hrs($p['required_min'])) ?> hours<?= $p['completed_on'] ? ' · Completed on ' . e(fmt_date($p['completed_on'])) : '' ?></div>
      </div>
    </div>
<?php }

/**
 * Monday–Sunday summary table.
 * $base: page URL (e.g. 'attendance.php' or 'student.php'); $keep: fixed query params (e.g. ['id'=>5]).
 * $detailParam: name of the query key identifying the student on day.php links (null for own view).
 */
function render_week_summary(array $student, string $weekStart, string $base, array $keep, bool $canEnter): void {
    $sid = (int)$student['id'];
    $weekEnd = add_days($weekStart, 6);
    $rows = [];
    foreach (q('SELECT * FROM attendance WHERE student_id = ? AND work_date BETWEEN ? AND ?', [$sid, $weekStart, $weekEnd])->fetchAll() as $r) $rows[$r['work_date']] = $r;
    $weekApproved = 0;
    $prev = $base . qs($keep, ['week' => add_days($weekStart, -7)]);
    $next = $base . qs($keep, ['week' => add_days($weekStart, 7)]);
    $thisWeek = $base . qs($keep, ['week' => week_start(today())]);
    ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <div class="btn-group" role="group" aria-label="Week navigation">
        <a class="btn btn-outline-secondary btn-sm" href="<?= e($prev) ?>">Previous week</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e($thisWeek) ?>">This week</a>
        <a class="btn btn-outline-secondary btn-sm" href="<?= e($next) ?>">Next week</a>
      </div>
      <strong><?= e(fmt_date($weekStart)) ?> – <?= e(fmt_date($weekEnd)) ?></strong>
    </div>
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead><tr><th>Day</th><th>Attendance</th><th>Time in</th><th>Time out</th><th>Break</th><th>Net hours</th><th>Status</th><th class="text-end">Approved hours</th><th></th></tr></thead>
        <tbody>
        <?php for ($i = 0; $i < 7; $i++):
            $d = add_days($weekStart, $i); $r = $rows[$d] ?? null;
            $appr = ($r && $r['status'] === 'present' && $r['review_status'] === 'approved') ? (int)$r['net_minutes'] : 0;
            $weekApproved += $appr;
            $dayLink = 'day.php' . qs(['date' => $d, 'student_id' => $canEnter ? null : $sid]);
        ?>
          <tr>
            <td><a href="<?= e($dayLink) ?>" class="fw-semibold text-decoration-none"><?= e(fmt_date($d, 'D, M j')) ?></a></td>
            <?php if ($r): ?>
              <td><?= $r['status'] === 'present' ? 'Present' : 'Absent' ?></td>
              <td><?= $r['status'] === 'present' ? e(fmt_time($r['time_in'])) : '—' ?></td>
              <td><?= $r['status'] === 'present' ? e(fmt_time($r['time_out'])) : '—' ?></td>
              <td><?= $r['status'] === 'present' ? (int)$r['break_minutes'] . ' min' : '—' ?></td>
              <td><?= $r['status'] === 'present' ? e(hrs((int)$r['net_minutes'])) : '—' ?></td>
              <td><?= status_badge($r['review_status']) ?></td>
            <?php else: ?>
              <td class="text-secondary">No entry</td><td>—</td><td>—</td><td>—</td><td>—</td><td></td>
            <?php endif; ?>
            <td class="text-end fw-semibold"><?= e(hrs($appr)) ?></td>
            <td class="text-end">
              <?php if ($canEnter && $d <= today()): ?>
                <?php $editable = !$r || in_array($r['review_status'], ['draft', 'returned'], true); ?>
                <?php if ($editable): ?><a class="btn btn-sm btn-primary" href="entry.php?date=<?= e($d) ?>"><?= $r ? 'Edit' : 'Add' ?></a>
                <?php else: ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($dayLink) ?>">View</a><?php endif; ?>
              <?php else: ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($dayLink) ?>">Details</a><?php endif; ?>
            </td>
          </tr>
        <?php endfor; ?>
        </tbody>
        <tfoot>
          <tr class="table-light"><th colspan="7" class="text-end">Weekly approved total</th><th class="text-end"><?= e(hrs($weekApproved)) ?> h</th><th></th></tr>
          <tr class="table-light"><th colspan="7" class="text-end">Overall approved total</th><th class="text-end"><?= e(hrs(approved_minutes_total($sid))) ?> h</th><th></th></tr>
        </tfoot>
      </table>
    </div>
<?php }
