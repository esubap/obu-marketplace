<?php
/**
 * OBU Student Marketplace - Student Management (Admin)
 */
require_once __DIR__ . '/../config/app.php';
require_admin();

$pageTitle = t('manage_students');
$extraCss = ['dashboard.css'];

$search = clean_input($_GET['q'] ?? '');
$statusFilter = clean_input($_GET['status'] ?? '');
$autoResetId = (int)($_GET['reset_id'] ?? 0);
$currentUser = current_user();
$assignedCredentials = $_SESSION['admin_assigned_credentials'] ?? null;
unset($_SESSION['admin_assigned_credentials']);

// Handle Admin Setting / Resetting Student Password ("Give Pass")
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'admin_reset_password') {
    require_csrf();
    $targetStudentId = (int)($_POST['student_id'] ?? 0);
    $newPassword = trim($_POST['new_password'] ?? '');
    $activateAccount = !empty($_POST['activate_account']);

    if ($targetStudentId > 0 && strlen($newPassword) >= 6) {
        try {
            $stmtS = db()->prepare("SELECT id, full_name, student_id, email, role, status FROM users WHERE id = ? AND role != 'admin' LIMIT 1");
            $stmtS->execute([$targetStudentId]);
            $stInfo = $stmtS->fetch();

            if (!$stInfo) {
                set_flash('danger', 'Target student account was not found.');
            } else {
                $hash = password_hash($newPassword, PASSWORD_BCRYPT);
                if ($activateAccount) {
                    $stmt = db()->prepare("UPDATE users SET password = ?, status = 'active' WHERE id = ? AND role != 'admin'");
                } else {
                    $stmt = db()->prepare("UPDATE users SET password = ? WHERE id = ? AND role != 'admin'");
                }
                $stmt->execute([$hash, $targetStudentId]);

                // Clear any login rate-limit lockouts so the student can log in immediately
                try {
                    $stmtClear = db()->prepare("DELETE FROM login_attempts WHERE email = ? OR email = ?");
                    $stmtClear->execute([$stInfo['email'], $stInfo['student_id']]);
                } catch (Throwable $e) {}

                $_SESSION['admin_assigned_credentials'] = [
                    'full_name'  => $stInfo['full_name'],
                    'student_id' => $stInfo['student_id'],
                    'email'      => $stInfo['email'],
                    'password'   => $newPassword
                ];

                log_activity('ADMIN_RESET_PASSWORD', "Admin assigned new password for student {$stInfo['full_name']} ({$stInfo['student_id']})", (int)$currentUser['id']);
                set_flash('success', "New password successfully assigned for {$stInfo['full_name']} ({$stInfo['student_id']}).");
            }
        } catch (Throwable $e) {
            set_flash('danger', 'Failed to reset password: ' . $e->getMessage());
        }
        header('Location: ' . base_url('admin/students.php'));
        exit;
    } else {
        set_flash('danger', 'Password must be at least 6 characters long.');
        header('Location: ' . base_url('admin/students.php'));
        exit;
    }
}

// Handle Account Status Toggles (Activate / Suspend)
if (isset($_GET['action']) && isset($_GET['id'])) {
    $targetId = (int)$_GET['id'];
    $act = clean_input($_GET['action']);
    $csrf = $_GET['csrf_token'] ?? '';

    if (verify_csrf_token($csrf) && $targetId > 0 && $targetId !== (int)$currentUser['id']) {
        if ($act === 'suspend') {
            $stmt = db()->prepare("UPDATE users SET status = 'suspended' WHERE id = ?");
            $stmt->execute([$targetId]);
            log_activity('ADMIN_SUSPEND_USER', "Administrator suspended user ID #$targetId", (int)$currentUser['id']);
            set_flash('warning', "User #$targetId has been suspended.");
        } elseif ($act === 'activate') {
            $stmt = db()->prepare("UPDATE users SET status = 'active' WHERE id = ?");
            $stmt->execute([$targetId]);
            log_activity('ADMIN_ACTIVATE_USER', "Administrator activated user ID #$targetId", (int)$currentUser['id']);
            set_flash('success', "User #$targetId has been activated.");
        }
        header('Location: ' . base_url('admin/students.php'));
        exit;
    }
}

$students = [];

if (db()) {
    try {
        $where = ["role = 'student'"];
        $params = [];

        if (!empty($search)) {
            $where[] = "(full_name LIKE ? OR email LIKE ? OR student_id LIKE ? OR department LIKE ? OR phone LIKE ?)";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
            $params[] = "%{$search}%";
        }

        if (!empty($statusFilter)) {
            $where[] = "status = ?";
            $params[] = $statusFilter;
        }

        $whereClause = implode(" AND ", $where);
        $stmt = db()->prepare("
            SELECT u.*, 
                   (SELECT COUNT(*) FROM products WHERE user_id = u.id) AS product_count,
                   (SELECT COUNT(*) FROM purchase_requests WHERE buyer_id = u.id) AS buy_request_count
            FROM users u
            WHERE {$whereClause}
            ORDER BY u.id DESC
        ");
        $stmt->execute($params);
        $students = $stmt->fetchAll();
    } catch (Exception $e) {}
}

require_once __DIR__ . '/../includes/header.php';
?>

<div class="container dashboard-container">
    <div class="card border-0 rounded-4 shadow-sm p-4 bg-surface mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 pb-3 mb-4 border-bottom">
            <div>
                <h3 class="fw-bold mb-1"><i class="bi bi-people-fill text-primary me-2"></i> <?= t('manage_students') ?></h3>
                <p class="text-secondary mb-0">Monitor verified student registrations, academic standing, and account status</p>
            </div>
            <a href="<?= base_url('admin/dashboard.php') ?>" class="btn btn-outline-secondary btn-sm">
                &larr; Admin Overview
            </a>
        </div>

        <?php if ($assignedCredentials): ?>
            <div class="alert alert-success border-success shadow-sm rounded-4 p-3 mb-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                    <div>
                        <h6 class="fw-bold mb-1"><i class="bi bi-key-fill me-1"></i> Credentials Ready for <?= e($assignedCredentials['full_name']) ?></h6>
                        <div class="small">
                            <strong>Login with Student ID:</strong> <code><?= e($assignedCredentials['student_id']) ?></code>
                            &nbsp;|&nbsp;
                            <strong>Or Email:</strong> <code><?= e($assignedCredentials['email']) ?></code>
                            &nbsp;|&nbsp;
                            <strong>New Password:</strong> <code class="fs-6 fw-bold" id="assignedPassCode"><?= e($assignedCredentials['password']) ?></code>
                        </div>
                    </div>
                    <button type="button" class="btn btn-sm btn-success fw-bold" onclick="navigator.clipboard && navigator.clipboard.writeText(document.getElementById('assignedPassCode').innerText); this.innerHTML='<i class=\'bi bi-check2\'></i> Copied';">
                        <i class="bi bi-clipboard me-1"></i> Copy Password
                    </button>
                </div>
            </div>
        <?php endif; ?>

        <!-- Filter & Search Bar -->
        <form action="<?= base_url('admin/students.php') ?>" method="GET" class="row g-2 mb-4">
            <div class="col-md-5">
                <input type="text" name="q" class="form-control" placeholder="Search by name, student ID, email, phone, department..." value="<?= e($search) ?>">
            </div>
            <div class="col-md-3">
                <select name="status" class="form-select" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active Students</option>
                    <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended Accounts</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-obu flex-grow-1"><i class="bi bi-search me-1"></i> Search</button>
                <a href="<?= base_url('admin/students.php') ?>" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>

        <?php if (empty($students)): ?>
            <div class="text-center py-5">
                <i class="bi bi-people fs-1 text-muted mb-2 d-block"></i>
                <h5 class="fw-bold">No students found</h5>
                <p class="text-muted">No student records match your query.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-custom align-middle">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Department & Year</th>
                            <th>Email & Phone</th>
                            <th>Listings</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $st): ?>
                            <tr>
                                <td>
                                    <span class="badge bg-primary text-white font-monospace"><?= e($st['student_id']) ?></span>
                                </td>
                                <td>
                                    <strong><?= e($st['full_name']) ?></strong>
                                </td>
                                <td class="small">
                                    <?= e($st['department']) ?>
                                    <span class="text-muted d-block"><?= e($st['year_of_study']) ?></span>
                                </td>
                                <td class="small">
                                    <div><?= e($st['email']) ?></div>
                                    <div class="text-muted"><?= e($st['phone']) ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border"><?= $st['product_count'] ?> items</span>
                                </td>
                                <td>
                                    <?php if ($st['status'] === 'active'): ?>
                                        <span class="badge bg-success rounded-pill px-2.5 py-1">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger rounded-pill px-2.5 py-1">Suspended</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small text-muted"><?= date('M j, Y', strtotime($st['created_at'])) ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-1">
                                        <!-- Give Password Button -->
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="openResetPasswordModal(<?= $st['id'] ?>, '<?= addslashes(e($st['full_name'])) ?>', '<?= addslashes(e($st['student_id'])) ?>')" title="Assign / Reset student password">
                                            <i class="bi bi-key-fill me-1"></i> Give Pass
                                        </button>

                                        <!-- Suspend / Reactivate -->
                                        <?php if ($st['status'] === 'active'): ?>
                                            <a href="<?= base_url('admin/students.php?action=suspend&id=' . $st['id'] . '&csrf_token=' . csrf_token()) ?>" class="btn btn-sm btn-outline-danger" title="Suspend Student" onclick="return confirm('Suspend account for <?= addslashes($st['full_name']) ?>?');">
                                                <i class="bi bi-slash-circle me-1"></i> Suspend
                                            </a>
                                        <?php else: ?>
                                            <a href="<?= base_url('admin/students.php?action=activate&id=' . $st['id'] . '&csrf_token=' . csrf_token()) ?>" class="btn btn-sm btn-outline-success" title="Reactivate Student">
                                                <i class="bi bi-check-circle me-1"></i> Activate
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Admin Reset Student Password -->
<div class="modal fade" id="adminResetPasswordModal" tabindex="-1" aria-labelledby="adminResetPassLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="<?= base_url('admin/students.php') ?>" class="modal-content border-0 shadow-lg rounded-4 bg-surface">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="admin_reset_password">
            <input type="hidden" name="student_id" id="modalStudentDbId">

            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="adminResetPassLabel">
                    <i class="bi bi-key-fill text-primary me-2"></i> Set / Give Student Password
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="alert alert-info small mb-3">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Assign a new password when a student forgets their credentials. They can log in immediately using either their <strong>Student ID</strong> or <strong>Email</strong>.
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold text-muted">Target Student</label>
                    <input type="text" id="modalStudentName" class="form-control bg-surface-alt fw-bold" readonly>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-bold">New Password to Assign *</label>
                    <div class="input-group">
                        <input type="text" name="new_password" id="modalNewPassword" class="form-control font-monospace fw-bold text-primary" required minlength="6" value="OBU2026!">
                        <button class="btn btn-outline-secondary" type="button" onclick="generateRandomPass()">
                            <i class="bi bi-dice-5 me-1"></i> Random
                        </button>
                    </div>
                    <div class="form-text small">Standard template is <code>OBU2026!</code>, or enter any password (min 6 chars) or click <strong>Random</strong>.</div>
                </div>

                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="activate_account" value="1" id="modalActivateCheck" checked>
                    <label class="form-check-label small" for="modalActivateCheck">
                        Ensure account is active &amp; clear any login lockouts
                    </label>
                </div>
            </div>
            <div class="modal-footer border-top bg-surface-alt rounded-bottom-4">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold px-4">
                    <i class="bi bi-check2-circle me-1"></i> Save &amp; Give Password
                </button>
            </div>
        </form>
    </div>
</div>

<script>
window.openResetPasswordModal = function (id, name, studentId) {
    document.getElementById('modalStudentDbId').value = id;
    document.getElementById('modalStudentName').value = name + ' (' + studentId + ')';
    document.getElementById('modalNewPassword').value = 'OBU2026!';
    const modalEl = document.getElementById('adminResetPasswordModal');
    if (window.bootstrap && bootstrap.Modal) {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
};

window.generateRandomPass = function () {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$%';
    let res = 'OBU';
    for (let i = 0; i < 5; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    res += '!';
    document.getElementById('modalNewPassword').value = res;
};

<?php if ($autoResetId > 0): ?>
(function() {
    <?php
        $autoTarget = null;
        foreach ($students as $stItem) {
            if ((int)$stItem['id'] === $autoResetId) {
                $autoTarget = $stItem;
                break;
            }
        }
    ?>
    <?php if ($autoTarget): ?>
    setTimeout(function() {
        window.openResetPasswordModal(<?= (int)$autoTarget['id'] ?>, <?= json_encode($autoTarget['full_name']) ?>, <?= json_encode($autoTarget['student_id']) ?>);
    }, 80);
    <?php endif; ?>
})();
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
