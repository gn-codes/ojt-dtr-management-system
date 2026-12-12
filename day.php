<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_login();
$isStudent = $user['role'] === 'student';
$sid = $isStudent ? (int)$user['id'] : (int)($_GET['student_id'] ?? $_POST['student_id'] ?? 0);
$date = (string)($_GET['date'] ?? $_POST['date'] ?? '');
if (!valid_date($date)) not_found();
$student = authorize_student($user, $sid);   // student: own only; supervisor: assigned only; admin: any student
$self = 'day.php' . qs(['date' => $date, 'student_id' => $isStudent ? null : $sid]);

/* Notes: only the owning student may change them; everyone else is read-only. */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$isStudent) forbidden();
    $action = $_POST['action'] ?? '';
    $content = trim((string)($_POST['content'] ?? ''));
    if (in_array($action, ['add_note', 'update_note'], true)) {
        if ($content === '') { flash('danger', 'Write something in the note before saving.'); }
        elseif (mb_strlen($content) > 2000) { flash('danger', 'A note can be at most 2000 characters.'); }
        elseif ($action === 'add_note') {
            q('INSERT INTO notes (student_id, note_date, content, created_at, updated_at) VALUES (?,?,?,?,?)', [$sid, $date, $content, now(), now()]);
            flash('success', 'Note added.');
        } else {
            $n = q('UPDATE notes SET content = ?, updated_at = ? WHERE id = ? AND student_id = ? AND note_date = ?', [$content, now(), (int)($_POST['note_id'] ?? 0), $sid, $date]);
            flash($n->rowCount() ? 'success' : 'warning', $n->rowCount() ? 'Note updated.' : 'Note not changed.');
        }
    } elseif ($action === 'delete_note') {
        $n = q('DELETE FROM notes WHERE id = ? AND student_id = ? AND note_date = ?', [(int)($_POST['note_id'] ?? 0), $sid, $date]);
        flash($n->rowCount() ? 'success' : 'warning', $n->rowCount() ? 'Note deleted.' : 'Note not found.');
    } else { forbidden(); }
    redirect($self);
}

$att = q('SELECT a.*, r.full_name AS reviewer FROM attendance a LEFT JOIN users r ON r.id = a.reviewed_by WHERE a.student_id = ? AND a.work_date = ?', [$sid, $date])->fetch();
$notes = q('SELECT * FROM notes WHERE student_id = ? AND note_date = ? ORDER BY created_at ASC, id ASC', [$sid, $date])->fetchAll();
$editId = $isStudent ? (int)($_GET['edit'] ?? 0) : 0;

$backUrl = $isStudent ? 'calendar.php' . qs(['month' => substr($date, 0, 7)]) : 'calendar.php' . qs(['student_id' => $sid, 'month' => substr($date, 0, 7)]);
render_header(fmt_date($date, 'l, F j, Y'), $user, $isStudent ? 'Your attendance and notes for this day.' : 'Daily detail for ' . $student['full_name'] . ' (' . $student['student_no'] . '), read-only.');
?>
<p><a href="<?= e($backUrl) ?>">&larr; Back to calendar</a></p>

<div class="panel">
  <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <h2 class="panel-title mb-0">Attendance</h2>
    <?php if ($att) echo status_badge($att['review_status']); ?>
  </div>
  <?php if (!$att): ?>
    <p class="text-secondary">No attendance has been entered for this day.</p>
  <?php else: ?>
    <dl class="row mb-0">
      <dt class="col-sm-3">Attendance</dt><dd class="col-sm-9"><?= $att['status'] === 'present' ? 'Present' : 'Not present / Absent' ?></dd>
      <?php if ($att['status'] === 'present'): ?>
        <dt class="col-sm-3">Time in / out</dt><dd class="col-sm-9"><?= e(fmt_time($att['time_in'])) ?> to <?= e(fmt_time($att['time_out'])) ?></dd>
        <dt class="col-sm-3">Break</dt><dd class="col-sm-9"><?= (int)$att['break_minutes'] ?> minutes</dd>
        <dt class="col-sm-3">Net hours</dt><dd class="col-sm-9"><?= e(hrs((int)$att['net_minutes'])) ?> h
          <?= $att['review_status'] === 'approved' ? '<span class="text-success">(counted toward OJT hours)</span>' : '<span class="text-secondary">(not counted until approved)</span>' ?></dd>
      <?php else: ?>
        <dt class="col-sm-3">Reason</dt><dd class="col-sm-9"><?= e($att['absence_reason']) ?></dd>
      <?php endif; ?>
      <?php if ($att['submitted_at']): ?><dt class="col-sm-3">Submitted</dt><dd class="col-sm-9"><?= e(fmt_datetime($att['submitted_at'])) ?></dd><?php endif; ?>
      <?php if ($att['reviewed_at']): ?><dt class="col-sm-3">Reviewed</dt><dd class="col-sm-9"><?= e(fmt_datetime($att['reviewed_at'])) ?> by <?= e($att['reviewer'] ?? 'Supervisor') ?></dd><?php endif; ?>
      <?php if ($att['review_remarks']): ?><dt class="col-sm-3">Supervisor remarks</dt><dd class="col-sm-9"><?= e($att['review_remarks']) ?></dd><?php endif; ?>
    </dl>
  <?php endif; ?>
  <div class="mt-3 d-flex gap-2 flex-wrap">
    <?php if ($isStudent && $date <= today() && (!$att || in_array($att['review_status'], ['draft', 'returned'], true))): ?>
      <a class="btn btn-primary" href="entry.php?date=<?= e($date) ?>"><?= $att ? 'Edit attendance' : 'Add attendance' ?></a>
    <?php endif; ?>
    <?php if ($user['role'] === 'supervisor' && $att && $att['review_status'] === 'submitted'): ?>
      <a class="btn btn-primary" href="review.php?id=<?= (int)$att['id'] ?>">Review this entry</a>
    <?php endif; ?>
  </div>
</div>

<div class="panel">
  <h2 class="panel-title">Notes and activities <span class="text-secondary fw-normal">(<?= count($notes) ?>)</span></h2>
  <?php if (!$notes): ?><p class="text-secondary"><?= $isStudent ? 'No notes yet for this day. Add what you worked on below.' : 'The student has not added notes for this day.' ?></p><?php endif; ?>
  <?php foreach ($notes as $n): ?>
    <?php if ($isStudent && $editId === (int)$n['id']): ?>
      <form method="post" class="mb-3">
        <?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="action" value="update_note"><input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>">
        <label class="form-label" for="edit-<?= (int)$n['id'] ?>">Edit note</label>
        <textarea class="form-control mb-2" id="edit-<?= (int)$n['id'] ?>" name="content" rows="4" maxlength="2000" required><?= e($n['content']) ?></textarea>
        <button class="btn btn-primary btn-sm" type="submit">Save changes</button> <a class="btn btn-link btn-sm" href="<?= e($self) ?>">Cancel</a>
      </form>
    <?php else: ?>
      <div class="note-item"><?= e($n['content']) ?></div>
      <div class="d-flex justify-content-between align-items-center small text-secondary mb-3 mt-n2">
        <span>Added <?= e(fmt_datetime($n['created_at'])) ?><?= $n['updated_at'] !== $n['created_at'] ? ' · edited ' . e(fmt_datetime($n['updated_at'])) : '' ?></span>
        <?php if ($isStudent): ?>
        <span class="d-flex gap-2">
          <a class="btn btn-outline-secondary btn-sm" href="<?= e($self . '&edit=' . (int)$n['id']) ?>">Edit</a>
          <form method="post" data-confirm="Delete this note? This cannot be undone."><?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="action" value="delete_note"><input type="hidden" name="note_id" value="<?= (int)$n['id'] ?>"><button class="btn btn-outline-danger btn-sm" type="submit">Delete</button></form>
        </span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  <?php endforeach; ?>
  <?php if ($isStudent): ?>
    <form method="post" class="mt-3">
      <?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>"><input type="hidden" name="action" value="add_note">
      <label class="form-label" for="new-note">Add a note</label>
      <textarea class="form-control mb-2" id="new-note" name="content" rows="3" maxlength="2000" required placeholder="What did you work on today?"></textarea>
      <button class="btn btn-primary" type="submit">Add note</button>
    </form>
  <?php endif; ?>
</div>
<?php render_footer();
