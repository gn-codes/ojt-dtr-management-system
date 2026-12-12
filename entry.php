<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$user = require_role('student');
$sid = (int)$user['id'];

$date = (string)($_GET['date'] ?? $_POST['date'] ?? '');
if (!valid_date($date)) { flash('danger', 'Choose a valid date.'); redirect('attendance.php'); }
if ($date > today()) { flash('danger', 'You cannot enter attendance for a future date.'); redirect('attendance.php' . qs(['week' => week_start(today())])); }
$weekUrl = 'attendance.php' . qs(['week' => week_start($date)]);

function load_record(int $sid, string $date, bool $lock = false): ?array {
    return q('SELECT * FROM attendance WHERE student_id = ? AND work_date = ?' . ($lock ? ' FOR UPDATE' : ''), [$sid, $date])->fetch() ?: null;
}

$rec = load_record($sid, $date);
if ($rec && in_array($rec['review_status'], ['submitted', 'approved'], true)) {
    flash('info', 'This entry is ' . ($rec['review_status'] === 'approved' ? 'approved' : 'waiting for review') . ' and can no longer be edited.');
    redirect('day.php' . qs(['date' => $date]));
}

/** Validates the posted attendance fields. Returns [errors, clean data]. */
function validate_entry(array $in): array {
    $err = []; $d = ['status' => null, 'time_in' => null, 'time_out' => null, 'break' => 0, 'net' => 0, 'reason' => null];
    $status = $in['status'] ?? '';
    if (!in_array($status, ['present', 'absent'], true)) { return [['Select whether you were present or not present.'], $d]; }
    $d['status'] = $status;
    $tin = trim((string)($in['time_in'] ?? '')); $tout = trim((string)($in['time_out'] ?? ''));
    $brk = trim((string)($in['break_minutes'] ?? ''));
    $reason = trim((string)($in['absence_reason'] ?? ''));
    if ($status === 'absent') {
        if ($tin !== '' || $tout !== '' || ($brk !== '' && $brk !== '0')) $err[] = 'A day marked not present cannot have Time In, Time Out or break entries.';
        if ($reason === '') $err[] = 'Enter the reason for the absence (for example, holiday).';
        elseif (mb_strlen($reason) > 255) $err[] = 'The reason must be 255 characters or fewer.';
        $d['reason'] = $reason;
        return [$err, $d];
    }
    $timeRx = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if ($tin === '' || !preg_match($timeRx, $tin)) $err[] = 'Enter a valid Time In (HH:MM).';
    if ($tout === '' || !preg_match($timeRx, $tout)) $err[] = 'Enter a valid Time Out (HH:MM).';
    if ($brk === '') $brk = '0';
    if (!preg_match('/^\d{1,3}$/', $brk) || (int)$brk > 480) { $err[] = 'Break must be a whole number of minutes from 0 to 480.'; $brk = '0'; }
    $d['break'] = (int)$brk;
    if (!$err) {
        if ($tout <= $tin) $err[] = 'Time Out must be later than Time In on the same day.';
        else {
            $net = compute_net_minutes($tin, $tout, $d['break']);
            if ($net <= 0) $err[] = 'The break is as long as or longer than the time worked. Check the break duration.';
            else { $d['time_in'] = $tin; $d['time_out'] = $tout; $d['net'] = $net; }
        }
    }
    return [$err, $d];
}

$errors = [];
$form = $rec ?: ['status' => '', 'time_in' => '', 'time_out' => '', 'break_minutes' => 0, 'absence_reason' => '', 'review_status' => null, 'review_remarks' => null];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if (!in_array($action, ['save', 'submit', 'delete'], true)) forbidden();

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $rec = load_record($sid, $date, true);   // re-check state inside the transaction
        if ($rec && in_array($rec['review_status'], ['submitted', 'approved'], true)) {
            $pdo->rollBack();
            flash('warning', 'This entry changed while you were editing and is now locked.');
            redirect('day.php' . qs(['date' => $date]));
        }
        if ($action === 'delete') {
            if (!$rec) { $pdo->rollBack(); flash('warning', 'There is no entry to delete.'); redirect($weekUrl); }
            q('DELETE FROM attendance WHERE id = ?', [$rec['id']]);
            $pdo->commit();
            log_activity($sid, 'attendance_deleted', 'Deleted ' . $rec['review_status'] . ' entry for ' . $date);
            flash('success', 'The entry for ' . fmt_date($date) . ' was deleted.');
            redirect($weekUrl);
        }

        [$errors, $d] = validate_entry($_POST);
        $supervisor = null;
        if ($action === 'submit' && !$errors) {
            $supervisor = q('SELECT u.id, u.is_active FROM student_profiles p JOIN users u ON u.id = p.supervisor_id WHERE p.user_id = ?', [$sid])->fetch();
            if (!$supervisor || !$supervisor['is_active']) $errors[] = 'You do not have an active assigned supervisor yet, so this entry cannot be submitted. Save it as a draft and ask the Head Supervisor/Admin to assign one.';
        }
        if ($errors) {
            $pdo->rollBack();
            $form = array_merge($form, ['status' => $_POST['status'] ?? '', 'time_in' => $_POST['time_in'] ?? '', 'time_out' => $_POST['time_out'] ?? '',
                'break_minutes' => $_POST['break_minutes'] ?? 0, 'absence_reason' => $_POST['absence_reason'] ?? '']);
        } else {
            $newStatus = $action === 'submit' ? 'submitted' : (($rec['review_status'] ?? '') === 'returned' ? 'returned' : 'draft');
            $submittedAt = $action === 'submit' ? now() : ($rec['submitted_at'] ?? null);
            $vals = [$d['status'], $d['time_in'], $d['time_out'], $d['break'], $d['net'], $d['reason'], $newStatus, $submittedAt];
            if ($rec) {
                $clear = $action === 'submit' ? ', reviewed_by = NULL, reviewed_at = NULL, review_remarks = NULL' : '';
                q('UPDATE attendance SET status=?, time_in=?, time_out=?, break_minutes=?, net_minutes=?, absence_reason=?, review_status=?, submitted_at=?, updated_at=?' . $clear . ' WHERE id=?',
                  array_merge($vals, [now(), $rec['id']]));
                $attId = (int)$rec['id'];
            } else {
                q('INSERT INTO attendance (student_id, work_date, status, time_in, time_out, break_minutes, net_minutes, absence_reason, review_status, submitted_at, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                  array_merge([$sid, $date], $vals, [now(), now()]));
                $attId = (int)$pdo->lastInsertId();
            }
            if ($action === 'submit') {
                $what = $d['status'] === 'absent' ? 'an absence' : 'attendance';
                $msg = $user['full_name'] . ' submitted ' . $what . ' for ' . fmt_date($date) . '.';
                notify((int)$supervisor['id'], $d['status'] === 'absent' ? 'absence_submitted' : 'submitted', $msg, 'review.php?id=' . $attId);
            }
            $pdo->commit();
            log_activity($sid, $action === 'submit' ? 'attendance_submitted' : 'attendance_saved', ucfirst($d['status']) . ' entry for ' . $date);
            flash('success', $action === 'submit' ? 'Submitted for review. Your supervisor has been notified.' : 'Draft saved. Submit it when you are ready for review.');
            redirect($weekUrl);
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $errors[] = 'The entry could not be saved. Please try again.';
    }
}

$isAbsent = ($form['status'] ?? '') === 'absent';
render_header(($rec ? 'Edit' : 'Add') . ' attendance', $user, fmt_date($date, 'l, F j, Y'));
?>
<div class="panel" style="max-width:640px">
  <?php if ($rec && $rec['review_status'] === 'returned'): ?>
    <div class="alert alert-danger"><strong>Returned by your supervisor.</strong><br><?= e($rec['review_remarks']) ?><div class="small mt-1">Correct the entry, then submit it again.</div></div>
  <?php endif; ?>
  <?php if ($errors): ?><div class="alert alert-danger" role="alert"><strong>Please fix the following:</strong><ul class="mb-0"><?php foreach ($errors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
  <form method="post" novalidate>
    <?= csrf_field() ?><input type="hidden" name="date" value="<?= e($date) ?>">
    <fieldset class="mb-3">
      <legend class="form-label fs-6">Attendance</legend>
      <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="status" id="st-present" value="present" <?= ($form['status'] ?? '') === 'present' ? 'checked' : '' ?>><label class="form-check-label" for="st-present">Present</label></div>
      <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="status" id="st-absent" value="absent" <?= $isAbsent ? 'checked' : '' ?>><label class="form-check-label" for="st-absent">Not present / Absent</label></div>
    </fieldset>
    <div id="present-fields">
      <div class="row g-3 mb-3">
        <div class="col-sm-4"><label class="form-label" for="time_in">Time in</label><input class="form-control" type="time" id="time_in" name="time_in" value="<?= e(substr((string)($form['time_in'] ?? ''), 0, 5)) ?>"></div>
        <div class="col-sm-4"><label class="form-label" for="time_out">Time out</label><input class="form-control" type="time" id="time_out" name="time_out" value="<?= e(substr((string)($form['time_out'] ?? ''), 0, 5)) ?>"></div>
        <div class="col-sm-4"><label class="form-label" for="break_minutes">Break (minutes)</label><input class="form-control" type="number" min="0" max="480" step="1" id="break_minutes" name="break_minutes" value="<?= e((string)($form['break_minutes'] ?? 0)) ?>"></div>
      </div>
      <p class="form-text">Enter the times yourself. Net hours = time worked minus the break.</p>
    </div>
    <div id="absent-fields" hidden>
      <div class="alert alert-info" role="note">
        <strong>Before you submit an absence:</strong>
        <ul class="mb-0">
          <li>Absence submissions must be reviewed and approved by your assigned supervisor.</li>
          <li>Approved absences do not count toward your approved OJT hours.</li>
        </ul>
      </div>
      <div class="mb-3"><label class="form-label required" for="absence_reason">Reason for absence</label>
        <input class="form-control" id="absence_reason" name="absence_reason" maxlength="255" value="<?= e((string)($form['absence_reason'] ?? '')) ?>" placeholder="For example: public holiday">
      </div>
    </div>
    <div class="d-flex flex-wrap gap-2 mt-4">
      <button class="btn btn-outline-primary" type="submit" name="action" value="save">Save draft</button>
      <button class="btn btn-primary" type="submit" name="action" value="submit" data-confirm="Submit this entry for review? You cannot edit it while it is waiting for your supervisor.">Submit for review</button>
      <a class="btn btn-link" href="<?= e($weekUrl) ?>">Cancel</a>
      <?php if ($rec): ?><button class="btn btn-outline-danger ms-auto" type="submit" name="action" value="delete" data-confirm="Delete this entry? This cannot be undone.">Delete entry</button><?php endif; ?>
    </div>
  </form>
</div>
<?php render_footer();
