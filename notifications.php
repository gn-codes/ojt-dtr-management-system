<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$uid = (int)$user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'mark_all') {
        q('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0', [$uid]);
        flash('success', 'All notifications marked as read.');
    }
    redirect('notifications.php');
}
// Open one notification: mark it read, then go to its (internal) link.
if (isset($_GET['go'])) {
    $n = q('SELECT * FROM notifications WHERE id = ? AND user_id = ?', [(int)$_GET['go'], $uid])->fetch();
    if (!$n) not_found();
    q('UPDATE notifications SET is_read = 1 WHERE id = ?', [$n['id']]);
    $link = $n['link'];
    redirect(preg_match('/^[a-z_]+\.php(\?[A-Za-z0-9=&_%-]*)?$/', $link) ? $link : 'notifications.php');
}

$page = page_num(); $size = page_size();
$total = (int)q('SELECT COUNT(*) FROM notifications WHERE user_id = ?', [$uid])->fetchColumn();
$rows = q("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT $size OFFSET " . (($page - 1) * $size), [$uid])->fetchAll();
$unread = unread_count($uid);
render_header('Notifications', $user, 'Updates about submissions, reviews, returns and approvals.');
?>
<div class="panel">
  <?php if ($unread): ?>
  <form method="post" class="mb-3"><?= csrf_field() ?><input type="hidden" name="action" value="mark_all"><button class="btn btn-outline-primary btn-sm" type="submit">Mark all as read (<?= $unread ?>)</button></form>
  <?php endif; ?>
  <?php if (!$rows): ?><p class="text-secondary mb-0">You have no notifications yet.</p><?php else: ?>
  <ul class="list-group list-group-flush">
    <?php foreach ($rows as $n): ?>
      <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-3">
        <div>
          <?php if (!$n['is_read']): ?><span class="badge text-bg-primary me-1">New</span><?php endif; ?>
          <a href="notifications.php?go=<?= (int)$n['id'] ?>" class="<?= $n['is_read'] ? 'text-body' : 'fw-semibold' ?>"><?= e($n['message']) ?></a>
        </div>
        <span class="small text-secondary text-nowrap"><?= e(fmt_datetime($n['created_at'])) ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php pagination($total, $page); endif; ?>
</div>
<?php render_footer();
