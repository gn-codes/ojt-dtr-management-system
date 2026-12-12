<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('admin');
$page = page_num(); $size = page_size();

$action = trim((string)($_GET['action'] ?? ''));
$userF = (string)($_GET['user'] ?? '');
$from = (string)($_GET['from'] ?? ''); $to = (string)($_GET['to'] ?? '');
$where = ['1=1']; $params = []; $errs = [];

if ($action !== '' && preg_match('/^[a-z_]{1,40}$/', $action)) { $where[] = 'l.action = ?'; $params[] = $action; } else { $action = ''; }
if ($userF === 'none') { $where[] = 'l.user_id IS NULL'; }
elseif ($userF !== '' && ctype_digit($userF)) { $where[] = 'l.user_id = ?'; $params[] = (int)$userF; }
else { $userF = ''; }
if ($from !== '') { if (valid_date($from)) { $where[] = 'l.created_at >= ?'; $params[] = $from . ' 00:00:00'; } else { $errs[] = 'The "from" date is not valid.'; $from = ''; } }
if ($to !== '') { if (valid_date($to)) { $where[] = 'l.created_at <= ?'; $params[] = $to . ' 23:59:59'; } else { $errs[] = 'The "to" date is not valid.'; $to = ''; } }
if ($from !== '' && $to !== '' && $from > $to) { $errs[] = 'The "from" date must not be after the "to" date.'; $where[] = '1=0'; }
$w = implode(' AND ', $where);

$total = (int)q("SELECT COUNT(*) FROM activity_logs l WHERE $w", $params)->fetchColumn();
$rows = q("SELECT l.*, u.username FROM activity_logs l LEFT JOIN users u ON u.id = l.user_id WHERE $w ORDER BY l.created_at DESC, l.id DESC LIMIT $size OFFSET " . (($page - 1) * $size), $params)->fetchAll();
$actions = q('SELECT DISTINCT action FROM activity_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);
$logUsers = q('SELECT DISTINCT u.id, u.username FROM activity_logs l JOIN users u ON u.id = l.user_id ORDER BY u.username')->fetchAll();
$filters = ['action' => $action, 'user' => $userF, 'from' => $from, 'to' => $to];

render_header('Activity log', $user, 'Sign-ins, attendance reviews, exports and account changes. Passwords are never logged.');
?>
<div class="panel">
  <?php if ($errs): ?><div class="alert alert-danger" role="alert"><?php foreach ($errs as $er) echo '<div>' . e($er) . '</div>'; ?></div><?php endif; ?>
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-6 col-md-2"><label class="form-label" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($from) ?>"></div>
    <div class="col-6 col-md-2"><label class="form-label" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($to) ?>"></div>
    <div class="col-md-3"><label class="form-label" for="user">User</label><select class="form-select" id="user" name="user"><option value="">All users</option>
      <option value="none" <?= $userF === 'none' ? 'selected' : '' ?>>No user (e.g. failed sign-ins)</option>
      <?php foreach ($logUsers as $lu): ?><option value="<?= (int)$lu['id'] ?>" <?= $userF === (string)$lu['id'] ? 'selected' : '' ?>><?= e($lu['username']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="action">Action</label><select class="form-select" id="action" name="action"><option value="">All actions</option>
      <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?></select></div>
    <div class="col-auto d-flex gap-2"><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-link" href="logs.php">Clear</a></div>
  </form>
  <p class="mb-3"><strong><?= $total ?></strong> log entr<?= $total === 1 ? 'y' : 'ies' ?></p>
  <?php if (!$rows): ?><p class="text-secondary mb-0">No log entries match these filters.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?><tr><td class="text-nowrap"><?= e(fmt_datetime($r['created_at'])) ?></td><td><?= e($r['username'] ?? '—') ?></td><td><code><?= e($r['action']) ?></code></td><td><?= e($r['details']) ?></td><td><?= e($r['ip_address']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
  <?php pagination($total, $page, $filters); endif; ?>
</div>
<?php render_footer();
