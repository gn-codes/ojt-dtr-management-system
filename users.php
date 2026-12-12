<?php
require __DIR__ . '/includes/app.php';
require __DIR__ . '/includes/layout.php';
$admin = require_role('admin');
$aid = (int)$admin['id'];
$roleLabels = ['student' => 'Student', 'supervisor' => 'Supervisor', 'admin' => 'Head Supervisor / Admin'];

function active_supervisors(): array { return q('SELECT id, full_name FROM users WHERE role = "supervisor" AND is_active = 1 ORDER BY full_name')->fetchAll(); }

/** Validates profile fields shared by create/update. */
function validate_profile(array $in, string $role, ?int $editId): array {
    $err = []; $d = [];
    $d['full_name'] = trim((string)($in['full_name'] ?? ''));
    if ($d['full_name'] === '' || mb_strlen($d['full_name']) > 120) $err[] = 'Enter the full name (up to 120 characters).';
    if ($role === 'student') {
        $d['student_no'] = trim((string)($in['student_no'] ?? ''));
        $d['course'] = trim((string)($in['course'] ?? ''));
        $d['host_company'] = trim((string)($in['host_company'] ?? ''));
        if ($d['student_no'] === '' || mb_strlen($d['student_no']) > 30) $err[] = 'Enter the student number (up to 30 characters).';
        if ($d['course'] === '' || mb_strlen($d['course']) > 120) $err[] = 'Enter the course or program (up to 120 characters).';
        if (mb_strlen($d['host_company']) > 120) $err[] = 'Host company must be 120 characters or fewer.';
        if (!$err || $d['student_no'] !== '') {
            $dup = q('SELECT user_id FROM student_profiles WHERE student_no = ?' . ($editId ? ' AND user_id <> ?' : ''), $editId ? [$d['student_no'], $editId] : [$d['student_no']])->fetch();
            if ($dup) $err[] = 'That student number is already used by another student.';
        }
        $sup = (string)($in['supervisor_id'] ?? '');
        $d['supervisor_id'] = null;
        if ($sup !== '') {
            $ok = ctype_digit($sup) ? q('SELECT id FROM users WHERE id = ? AND role = "supervisor" AND is_active = 1', [(int)$sup])->fetch() : false;
            if (!$ok) $err[] = 'Choose a valid active supervisor, or leave the assignment empty.'; else $d['supervisor_id'] = (int)$sup;
        }
    }
    return [$err, $d];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($action === 'create') {
        $role = (string)($_POST['role'] ?? '');
        $username = trim((string)($_POST['username'] ?? ''));
        $pw = (string)($_POST['password'] ?? '');
        $err = [];
        if (!isset($roleLabels[$role])) $err[] = 'Choose a role.';
        if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) $err[] = 'Username must be 3 to 50 characters: letters, numbers, dot, dash or underscore.';
        elseif (q('SELECT id FROM users WHERE username = ?', [$username])->fetch()) $err[] = 'That username is already taken.';
        $err = array_merge($err, password_problems($pw));
        [$perr, $d] = validate_profile($_POST, $role, null);
        $err = array_merge($err, $perr);
        if ($err) { $_SESSION['form_errors'] = $err; $_SESSION['form_old'] = array_diff_key($_POST, ['password' => 1, 'csrf' => 1]); redirect('users.php?action=new'); }
        $pdo = db(); $pdo->beginTransaction();
        q('INSERT INTO users (username, full_name, role, password_hash, must_change_password, is_active, created_at, updated_at) VALUES (?,?,?,?,1,1,?,?)',
          [$username, $d['full_name'], $role, password_hash($pw, PASSWORD_DEFAULT), now(), now()]);
        $newId = (int)$pdo->lastInsertId();
        if ($role === 'student') q('INSERT INTO student_profiles (user_id, student_no, course, host_company, supervisor_id) VALUES (?,?,?,?,?)', [$newId, $d['student_no'], $d['course'], $d['host_company'], $d['supervisor_id']]);
        $pdo->commit();
        log_activity($aid, 'account_created', "Created $role account '$username' (#$newId)" . (!empty($d['supervisor_id']) ? ", supervisor #{$d['supervisor_id']}" : ''));
        flash('success', 'Account created. The user must change the initial password at first sign-in.');
        redirect('users.php');
    }

    $target = q('SELECT * FROM users WHERE id = ?', [$id])->fetch();
    if (!$target) not_found();

    if ($action === 'update') {
        [$err, $d] = validate_profile($_POST, $target['role'], $id);
        if ($err) { $_SESSION['form_errors'] = $err; redirect('users.php?action=edit&id=' . $id); }
        $pdo = db(); $pdo->beginTransaction();
        q('UPDATE users SET full_name = ?, updated_at = ? WHERE id = ?', [$d['full_name'], now(), $id]);
        $detail = "Updated account '{$target['username']}' (#$id)";
        if ($target['role'] === 'student') {
            $old = q('SELECT supervisor_id FROM student_profiles WHERE user_id = ?', [$id])->fetchColumn();
            q('UPDATE student_profiles SET student_no = ?, course = ?, host_company = ?, supervisor_id = ? WHERE user_id = ?', [$d['student_no'], $d['course'], $d['host_company'], $d['supervisor_id'], $id]);
            if ((int)$old !== (int)$d['supervisor_id']) $detail .= '; supervisor #' . ($old ?: 'none') . ' -> #' . ($d['supervisor_id'] ?: 'none');
        }
        $pdo->commit();
        log_activity($aid, 'account_updated', $detail);
        flash('success', 'Account updated.');
        redirect('users.php');
    }

    if ($action === 'toggle_active') {
        $activate = (int)$target['is_active'] === 0;
        if (!$activate) {
            if ($id === $aid) { flash('danger', 'You cannot deactivate your own account.'); redirect('users.php?action=edit&id=' . $id); }
            if ($target['role'] === 'supervisor') {
                $n = (int)q('SELECT COUNT(*) FROM student_profiles p JOIN users u ON u.id = p.user_id WHERE p.supervisor_id = ? AND u.is_active = 1', [$id])->fetchColumn();
                if ($n > 0) { flash('danger', "This supervisor still has $n active assigned student(s). Reassign them first."); redirect('users.php?action=edit&id=' . $id); }
            }
        }
        q('UPDATE users SET is_active = ?, updated_at = ? WHERE id = ?', [$activate ? 1 : 0, now(), $id]);
        log_activity($aid, $activate ? 'account_activated' : 'account_deactivated', "Account '{$target['username']}' (#$id)");
        flash('success', 'Account ' . ($activate ? 'activated.' : 'deactivated. Records are kept.'));
        redirect('users.php');
    }

    if ($action === 'reset_password') {
        $pw = (string)($_POST['password'] ?? '');
        $err = password_problems($pw);
        if ($err) { $_SESSION['form_errors'] = $err; redirect('users.php?action=edit&id=' . $id); }
        q('UPDATE users SET password_hash = ?, must_change_password = 1, updated_at = ? WHERE id = ?', [password_hash($pw, PASSWORD_DEFAULT), now(), $id]);
        log_activity($aid, 'password_reset', "Reset password for '{$target['username']}' (#$id)");
        flash('success', 'Password reset. The user must choose a new password at next sign-in.');
        redirect('users.php');
    }
    forbidden();
}

$mode = $_GET['action'] ?? 'list';
$formErrors = $_SESSION['form_errors'] ?? []; unset($_SESSION['form_errors']);
$old = $_SESSION['form_old'] ?? []; unset($_SESSION['form_old']);

if ($mode === 'new' || $mode === 'edit') {
    $edit = null; $prof = [];
    if ($mode === 'edit') {
        $edit = q('SELECT * FROM users WHERE id = ?', [(int)($_GET['id'] ?? 0)])->fetch() ?: not_found();
        if ($edit['role'] === 'student') $prof = q('SELECT * FROM student_profiles WHERE user_id = ?', [$edit['id']])->fetch() ?: [];
    }
    $v = fn(string $k, $default = '') => $old[$k] ?? ($edit[$k] ?? ($prof[$k] ?? $default));
    $role = $edit['role'] ?? ($old['role'] ?? 'student');
    $sups = active_supervisors();
    if ($edit && $prof && $prof['supervisor_id'] && !in_array((int)$prof['supervisor_id'], array_map('intval', array_column($sups, 'id')), true)) {
        $cur = q('SELECT id, full_name FROM users WHERE id = ?', [$prof['supervisor_id']])->fetch(); if ($cur) $sups[] = $cur;
    }
    render_header($edit ? 'Edit account' : 'Create account', $admin, $edit ? 'Username and role cannot be changed.' : 'The user signs in with the initial password you set, then must change it.');
    ?>
    <p><a href="users.php">&larr; Back to accounts</a></p>
    <?php if ($formErrors): ?><div class="alert alert-danger" role="alert"><strong>Please fix the following:</strong><ul class="mb-0"><?php foreach ($formErrors as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
    <div class="panel" style="max-width:720px">
      <form method="post" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="<?= $edit ? 'update' : 'create' ?>"><?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label required" for="role">Role</label>
            <?php if ($edit): ?><input class="form-control" id="role" value="<?= e($roleLabels[$edit['role']]) ?>" disabled>
            <?php else: ?><select class="form-select" id="role" name="role" data-role-toggle="student-fields">
              <?php foreach ($roleLabels as $k => $l): ?><option value="<?= $k ?>" <?= $role === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?php endif; ?></div>
          <div class="col-md-6"><label class="form-label required" for="username">Username</label>
            <input class="form-control" id="username" name="username" maxlength="50" value="<?= e($v('username')) ?>" <?= $edit ? 'disabled' : 'required' ?>></div>
          <div class="col-12"><label class="form-label required" for="full_name">Full name</label><input class="form-control" id="full_name" name="full_name" maxlength="120" value="<?= e($v('full_name')) ?>" required></div>
          <?php if (!$edit): ?><div class="col-12"><label class="form-label required" for="password">Initial password</label><input class="form-control" type="password" id="password" name="password" autocomplete="new-password" required>
            <div class="form-text">At least 8 characters with letters and numbers. Share it with the user privately.</div></div><?php endif; ?>
        </div>
        <?php if (!$edit || $edit['role'] === 'student'): ?>
        <div id="student-fields" class="row g-3 mt-1" <?= $role !== 'student' ? 'hidden' : '' ?>>
          <div class="col-12"><h2 class="h6 mb-0 mt-2">Student and OJT information</h2></div>
          <div class="col-md-6"><label class="form-label required" for="student_no">Student number</label><input class="form-control" id="student_no" name="student_no" maxlength="30" value="<?= e($v('student_no')) ?>"></div>
          <div class="col-md-6"><label class="form-label required" for="course">Course / program</label><input class="form-control" id="course" name="course" maxlength="120" value="<?= e($v('course')) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="host_company">Host company</label><input class="form-control" id="host_company" name="host_company" maxlength="120" value="<?= e($v('host_company')) ?>"></div>
          <div class="col-md-6"><label class="form-label" for="supervisor_id">Assigned supervisor</label>
            <select class="form-select" id="supervisor_id" name="supervisor_id"><option value="">Not assigned</option>
              <?php foreach ($sups as $s): ?><option value="<?= (int)$s['id'] ?>" <?= (string)$v('supervisor_id') === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></div>
        </div>
        <?php endif; ?>
        <div class="mt-4 d-flex gap-2"><button class="btn btn-primary" type="submit"><?= $edit ? 'Save changes' : 'Create account' ?></button><a class="btn btn-link" href="users.php">Cancel</a></div>
      </form>
    </div>
    <?php if ($edit): ?>
    <div class="panel" style="max-width:720px">
      <h2 class="panel-title">Reset password</h2>
      <form method="post" class="row g-2 align-items-end" data-confirm="Reset this user's password? They will have to choose a new one at next sign-in.">
        <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <div class="col-md-8"><label class="form-label" for="rp">Temporary password</label><input class="form-control" type="password" id="rp" name="password" autocomplete="new-password" required></div>
        <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Reset password</button></div>
      </form>
    </div>
    <div class="panel" style="max-width:720px">
      <h2 class="panel-title">Account status</h2>
      <p class="mb-3">This account is currently <strong><?= $edit['is_active'] ? 'active' : 'inactive' ?></strong>. Deactivating blocks sign-in but keeps all records.</p>
      <form method="post" data-confirm="<?= $edit['is_active'] ? 'Deactivate this account? The user will no longer be able to sign in.' : 'Activate this account?' ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
        <button class="btn <?= $edit['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit"><?= $edit['is_active'] ? 'Deactivate account' : 'Activate account' ?></button>
      </form>
    </div>
    <?php endif;
    render_footer(); exit;
}

/* List */
$page = page_num(); $size = page_size();
$search = trim((string)($_GET['search'] ?? '')); $roleF = (string)($_GET['role'] ?? ''); $stF = (string)($_GET['status'] ?? '');
$where = ['1=1']; $params = [];
if (isset($roleLabels[$roleF])) { $where[] = 'u.role = ?'; $params[] = $roleF; }
if ($stF === 'active' || $stF === 'inactive') { $where[] = 'u.is_active = ?'; $params[] = $stF === 'active' ? 1 : 0; }
if ($search !== '') { $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)'; $like = '%' . addcslashes($search, '%_\\') . '%'; array_push($params, $like, $like); }
$w = implode(' AND ', $where);
$total = (int)q("SELECT COUNT(*) FROM users u WHERE $w", $params)->fetchColumn();
$rows = q("SELECT u.*, p.student_no, s.full_name AS sup FROM users u LEFT JOIN student_profiles p ON p.user_id = u.id LEFT JOIN users s ON s.id = p.supervisor_id
           WHERE $w ORDER BY u.role, u.full_name LIMIT $size OFFSET " . (($page - 1) * $size), $params)->fetchAll();
render_header('Accounts', $admin, 'Create accounts, assign students to supervisors, reset passwords and deactivate users.');
?>
<div class="panel">
  <form method="get" class="row g-2 align-items-end mb-3">
    <div class="col-md-4"><label class="form-label" for="search">Search</label><input class="form-control" id="search" name="search" value="<?= e($search) ?>" placeholder="Name or username"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="role">Role</label><select class="form-select" id="role" name="role"><option value="">All roles</option>
      <?php foreach ($roleLabels as $k => $l): ?><option value="<?= $k ?>" <?= $roleF === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-2"><label class="form-label" for="status">Status</label><select class="form-select" id="status" name="status"><option value="">All</option><option value="active" <?= $stF === 'active' ? 'selected' : '' ?>>Active</option><option value="inactive" <?= $stF === 'inactive' ? 'selected' : '' ?>>Inactive</option></select></div>
    <div class="col-auto"><button class="btn btn-outline-primary" type="submit">Filter</button></div>
    <div class="col-auto ms-md-auto"><a class="btn btn-primary" href="users.php?action=new">Create account</a></div>
  </form>
  <?php if (!$rows): ?><p class="text-secondary mb-0">No accounts match your filters.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-hover align-middle mb-0">
    <thead><tr><th>Name</th><th>Username</th><th>Role</th><th>Details</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead><tbody>
    <?php foreach ($rows as $r): ?>
      <tr><td class="fw-semibold"><?= e($r['full_name']) ?></td><td><?= e($r['username']) ?></td><td><?= e($roleLabels[$r['role']]) ?></td>
        <td class="small"><?= $r['role'] === 'student' ? e($r['student_no']) . '<br>' . ($r['sup'] ? 'Supervisor: ' . e($r['sup']) : '<span class="text-danger">No supervisor</span>') : '—' ?></td>
        <td><?= $r['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Inactive</span>' ?></td>
        <td class="small"><?= e(fmt_datetime($r['last_login_at'])) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="users.php?action=edit&amp;id=<?= (int)$r['id'] ?>">Edit</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php pagination($total, $page, ['search' => $search, 'role' => $roleF, 'status' => $stF]); endif; ?>
</div>
<?php render_footer();
