<?php
/**
 * Admin User Management Portal
 * College Canteen Ordering & Management System
 */

$pageTitle = "User Management";
require_once __DIR__ . '/../includes/auth_helper.php';
requireRole('admin');
require_once __DIR__ . '/../includes/header.php';

$error = '';
$success = '';

// 1. Process Post Actions (Add / Edit / Reset Password)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action'])) {
        $action = $_POST['action'];

        // Add User
        if ($action === 'add') {
            $fullName = trim($_POST['full_name'] ?? '');
            $collegeId = trim($_POST['college_id'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $role = trim($_POST['role'] ?? 'student');
            $department = trim($_POST['department'] ?? '');
            $status = trim($_POST['status'] ?? 'active');
            $wallet_balance = (float)($_POST['wallet_balance'] ?? 0.00);
            $password = $_POST['password'] ?? '';

            if (empty($fullName) || empty($collegeId) || empty($email) || empty($password)) {
                $error = "Please fill in all required fields.";
            } else {
                try {
                    $pdo->beginTransaction();
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    
                    // Insert into users registry
                    $stmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role, phone, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$fullName, $email, $hash, strtoupper($role), $phone, $status]);
                    $newId = $pdo->lastInsertId();
                    
                    // Insert into role sub-table
                    if ($role === 'admin') {
                        $stmtSub = $pdo->prepare("INSERT INTO admins (user_id, department) VALUES (?, ?)");
                        $stmtSub->execute([$newId, $department]);
                    } elseif ($role === 'teacher') {
                        $stmtSub = $pdo->prepare("INSERT INTO teachers (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
                        $stmtSub->execute([$newId, $collegeId, $department, $wallet_balance]);
                    } else { // student
                        $stmtSub = $pdo->prepare("INSERT INTO students (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
                        $stmtSub->execute([$newId, $collegeId, $department, $wallet_balance]);
                    }
                    
                    $pdo->commit();
                    $success = "User registered successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Added user account: " . $collegeId);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = "College ID or email already taken.";
                }
            }
        }

        // Edit User details (including wallet top up)
        elseif ($action === 'edit') {
            $id = (int)$_POST['id'];
            $fullName = trim($_POST['full_name'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $role = trim($_POST['role'] ?? 'student');
            $department = trim($_POST['department'] ?? '');
            $status = trim($_POST['status'] ?? 'active');
            $wallet_balance = (float)($_POST['wallet_balance'] ?? 0.00);
            
            $collegeId = trim($_POST['college_id'] ?? '');
            
            try {
                $pdo->beginTransaction();
                
                // Get old role, email, college_id from users and sub-tables
                $stmtOld = $pdo->prepare("
                    SELECT u.role, u.email, u.password_hash, 
                           COALESCE(t.college_id, s.college_id) AS college_id
                    FROM users u
                    LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
                    LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
                    WHERE u.user_id = ?
                ");
                $stmtOld->execute([$id]);
                $oldUser = $stmtOld->fetch();
                
                if ($oldUser) {
                    $oldRole = $oldUser['role'];
                    
                    if (empty($collegeId)) {
                        $collegeId = $oldUser['college_id'];
                    }
                    if (empty($collegeId)) {
                        $collegeId = ($role === 'teacher') ? 'FAC' . $id : 'STU' . $id;
                    }
                    
                    // Update legacy users table
                    $stmt = $pdo->prepare("UPDATE users SET name = ?, phone = ?, role = ?, status = ? WHERE user_id = ?");
                    $stmt->execute([$fullName, $phone, strtoupper($role), $status, $id]);
                    
                    // If role changed, delete from old sub-table and insert into new sub-table
                    if (strcasecmp($oldRole, $role) !== 0) {
                        $oldTable = (strcasecmp($oldRole, 'admin') === 0) ? 'admins' : ((strcasecmp($oldRole, 'teacher') === 0) ? 'teachers' : 'students');
                        $pdo->prepare("DELETE FROM $oldTable WHERE user_id = ?")->execute([$id]);
                        
                        if ($role === 'admin') {
                            $stmtSub = $pdo->prepare("INSERT INTO admins (user_id, department) VALUES (?, ?)");
                            $stmtSub->execute([$id, $department]);
                        } elseif ($role === 'teacher') {
                            $stmtSub = $pdo->prepare("INSERT INTO teachers (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
                            $stmtSub->execute([$id, $collegeId, $department, $wallet_balance]);
                        } else {
                            $stmtSub = $pdo->prepare("INSERT INTO students (user_id, college_id, department, wallet_balance) VALUES (?, ?, ?, ?)");
                            $stmtSub->execute([$id, $collegeId, $department, $wallet_balance]);
                        }
                    } else {
                        // Update existing sub-table
                        if ($role === 'admin') {
                            $stmtSub = $pdo->prepare("UPDATE admins SET department = ? WHERE user_id = ?");
                            $stmtSub->execute([$department, $id]);
                        } elseif ($role === 'teacher') {
                            $stmtSub = $pdo->prepare("UPDATE teachers SET college_id = ?, department = ?, wallet_balance = ? WHERE user_id = ?");
                            $stmtSub->execute([$collegeId, $department, $wallet_balance, $id]);
                        } else {
                            $stmtSub = $pdo->prepare("UPDATE students SET college_id = ?, department = ?, wallet_balance = ? WHERE user_id = ?");
                            $stmtSub->execute([$collegeId, $department, $wallet_balance, $id]);
                        }
                    }
                }
                
                $pdo->commit();
                $success = "User details updated successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Updated user details for ID: " . $id);
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = "Failed to update user details.";
            }
        }

        // Reset Password
        elseif ($action === 'reset_password') {
            $id = (int)$_POST['id'];
            $newPassword = $_POST['password'] ?? '';

            if (strlen($newPassword) < 6) {
                $error = "Password must be at least 6 characters.";
            } else {
                try {
                    $pdo->beginTransaction();
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    
                    // Update users table
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
                    $stmt->execute([$hash, $id]);
                    
                    $pdo->commit();
                    $success = "User password reset successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Reset password for user ID: " . $id);
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = "Failed to reset password.";
                }
            }
        }
    }
}

// Handle User Deactivation / Activation direct link toggle
if (isset($_GET['toggle_status']) && isset($_GET['user_id'])) {
    if (!isset($_GET['csrf_token']) || !validateCSRFToken($_GET['csrf_token'])) {
        $error = "CSRF Token validation failed.";
    } else {
        $uid = (int)$_GET['user_id'];
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                SELECT u.status, u.role, COALESCE(t.college_id, s.college_id, 'ADM001') AS college_id 
                FROM users u 
                LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
                LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
                WHERE u.user_id = ?
            ");
            $stmt->execute([$uid]);
            $userObj = $stmt->fetch();
            
            if ($userObj) {
                $newStatus = ($userObj['status'] === 'active') ? 'inactive' : 'active';
                
                // Update users table
                $stmtUpdate = $pdo->prepare("UPDATE users SET status = ? WHERE user_id = ?");
                $stmtUpdate->execute([$newStatus, $uid]);
                
                $pdo->commit();
                $success = "Account " . $userObj['college_id'] . " status updated to " . $newStatus . ".";
                logAudit($pdo, $_SESSION['user_id'], "Toggled user ID {$uid} status to {$newStatus}.");
                header("Location: users.php?success=1");
                exit();
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = "Database error occurred.";
        }
    }
}

// Handle User Delete Action
if (isset($_GET['delete_user'])) {
    if (!isset($_GET['csrf_token']) || !validateCSRFToken($_GET['csrf_token'])) {
        $error = "CSRF Token validation failed.";
    } else {
        $uid = (int)$_GET['delete_user'];
        // Prevent self delete
        if ($uid === (int)$_SESSION['user_id']) {
            $error = "You cannot delete your own admin account.";
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE user_id = ?");
                $stmt->execute([$uid]);
                $success = "User account deleted successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Deleted user account ID: " . $uid);
                header("Location: users.php?success=2");
                exit();
            } catch (PDOException $e) {
                $error = "Failed to delete user. This account may be linked to active orders, reviews, or log records.";
            }
        }
    }
}

// 2. Fetch Users from Sub-tables
$search = trim($_GET['search'] ?? '');
try {
    $sql = "
        SELECT u.user_id AS id, LOWER(u.role) AS role,
               u.name AS full_name,
               COALESCE(t.college_id, s.college_id, '') AS college_id,
               u.email AS email,
               u.phone AS phone,
               COALESCE(a.department, t.department, s.department) AS department,
               u.status AS status,
               COALESCE(t.wallet_balance, s.wallet_balance, 0.00) AS wallet_balance,
               u.created_at AS created_at
        FROM users u
        LEFT JOIN admins a ON u.user_id = a.user_id AND u.role = 'ADMIN'
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
    ";
    if (!empty($search)) {
        $stmt = $pdo->prepare($sql . " WHERE (u.name LIKE ? OR COALESCE(t.college_id, s.college_id, '') LIKE ? OR u.email LIKE ? OR u.role LIKE ?) ORDER BY u.role ASC, full_name ASC");
        $wild = '%' . $search . '%';
        $stmt->execute([$wild, $wild, $wild, $wild]);
        $users = $stmt->fetchAll();
    } else {
        $users = $pdo->query($sql . " ORDER BY u.role ASC, full_name ASC")->fetchAll();
    }
} catch (PDOException $e) {
    die("DB error: " . $e->getMessage());
}

$statusAlert = '';
if (isset($_GET['success'])) {
    if ($_GET['success'] == 1) {
        $statusAlert = 'User status updated successfully.';
    } elseif ($_GET['success'] == 2) {
        $statusAlert = 'User deleted successfully.';
    }
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-4 my-md-5">

    <div class="admin-header-row">
        <div>
            <h2 class="text-primary mb-1 fw-bold" style="font-family: var(--font-heading);">User Management</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Manage registered students, faculty members, and administrators</p>
        </div>
        <button class="yg-btn yg-btn-primary d-flex align-items-center justify-content-center" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddModal()">
            <i class="bi bi-person-plus me-1"></i>Add New User
        </button>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> <?php echo sanitize($error); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($success || $statusAlert): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> <?php echo sanitize($success ? $success : $statusAlert); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- User Search & Filter Bar with Quick Role Switcher -->
    <div class="admin-search-bar mb-4">
        <div class="admin-search-input-wrap">
            <i class="bi bi-search"></i>
            <input type="text" id="userSearchInput" placeholder="Search by name, college ID, email, department..." onkeyup="filterUsersList()">
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <div class="btn-group" role="group" id="roleTabGroup" style="background: var(--bg-secondary); border-radius: 12px; padding: 4px; border: 1px solid var(--border-glass);">
                <button type="button" class="btn btn-sm btn-outline-secondary active fw-bold px-3" onclick="switchUserTab('all', this)" style="border-radius: 8px; border: none;">All (<?php echo count($users); ?>)</button>
                <button type="button" class="btn btn-sm btn-outline-secondary fw-bold px-3" onclick="switchUserTab('teacher', this)" style="border-radius: 8px; border: none; color: #3B82F6;"><i class="bi bi-person-badge-fill me-1"></i>Teachers (<?php echo count(array_filter($users, fn($u) => $u['role'] === 'teacher')); ?>)</button>
                <button type="button" class="btn btn-sm btn-outline-secondary fw-bold px-3" onclick="switchUserTab('student', this)" style="border-radius: 8px; border: none; color: #F59E0B;"><i class="bi bi-mortarboard-fill me-1"></i>Students (<?php echo count(array_filter($users, fn($u) => $u['role'] === 'student')); ?>)</button>
            </div>
        </div>
    </div>

    <?php
    $teachers = array_values(array_filter($users, fn($u) => $u['role'] === 'teacher'));
    $students = array_values(array_filter($users, fn($u) => $u['role'] === 'student'));
    $admins = array_values(array_filter($users, fn($u) => $u['role'] === 'admin'));
    ?>

    <!-- ══════════════════════════════════════════════════════════════════
         SECTION 1: 👨‍🏫 TEACHERS / FACULTY MEMBERS
         ══════════════════════════════════════════════════════════════════ -->
    <div class="user-role-section mb-5" id="section-teacher">
        <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg); border-top: 4px solid #2563EB;">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(37,99,235,0.15); display: flex; align-items: center; justify-content: center; color: #3B82F6;">
                        <i class="bi bi-person-badge-fill fs-5"></i>
                    </div>
                    <div>
                        <h4 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.25rem;">Faculty & Teachers</h4>
                        <p class="text-secondary small mb-0">Manage teaching staff accounts, priority slots, and faculty wallet balances</p>
                    </div>
                </div>
                <span class="badge" style="background: rgba(37,99,235,0.15); color: #3B82F6; border: 1px solid rgba(59,130,246,0.3); font-size: 12px; font-weight: 700; border-radius: 20px; padding: 6px 14px;">
                    <?php echo count($teachers); ?> Teachers
                </span>
            </div>

            <?php if (count($teachers) === 0): ?>
                <div class="text-center text-secondary py-4" id="empty-teachers-msg">
                    <i class="bi bi-person-x fs-1 text-muted"></i>
                    <p class="mt-2 fw-bold mb-0">No teachers found.</p>
                </div>
            <?php else: ?>
                <!-- Desktop View (Non-slidable, Single Page Fitted) -->
                <div class="desktop-table-view overflow-hidden">
                    <table class="queue-table align-middle w-100" style="font-family: var(--font-body); table-layout: auto;">
                        <thead>
                            <tr>
                                <th style="min-width: 130px;">Faculty ID / Name</th>
                                <th>Email Address</th>
                                <th>Department</th>
                                <th>Phone</th>
                                <th>Wallet Balance</th>
                                <th>Status</th>
                                <th class="text-end" style="min-width: 210px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($teachers as $user): ?>
                                <tr class="user-item-row order-row-teacher"
                                    data-name="<?php echo strtolower(sanitize($user['college_id'] . ' ' . $user['full_name'] . ' ' . $user['email'] . ' ' . $user['department'] . ' ' . $user['phone'])); ?>"
                                    data-role="teacher">
                                    <td>
                                        <span class="token-badge-teacher me-1">#<?php echo sanitize($user['college_id'] ?: 'FAC' . $user['id']); ?></span><br>
                                        <strong class="customer-name"><?php echo sanitize($user['full_name']); ?></strong>
                                    </td>
                                    <td><i class="bi bi-envelope me-1 text-secondary"></i><?php echo sanitize($user['email']); ?></td>
                                    <td><i class="bi bi-building me-1 text-secondary"></i><?php echo sanitize($user['department'] ?: 'N/A'); ?></td>
                                    <td><i class="bi bi-telephone me-1 text-secondary"></i><?php echo sanitize($user['phone'] ?: 'N/A'); ?></td>
                                    <td class="fw-bold" style="color: #15803D; font-size: 1.05rem; white-space: nowrap;">₹<?php echo number_format($user['wallet_balance'], 2); ?></td>
                                    <td>
                                        <?php if ($user['status'] === 'active'): ?>
                                            <span class="status-badge status-ready" style="font-size: 11px; padding: 4px 10px;">Active</span>
                                        <?php else: ?>
                                            <span class="status-badge status-cancelled" style="font-size: 11px; padding: 4px 10px;">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end align-items-center gap-1 text-nowrap">
                                            <button class="btn btn-action-accept btn-sm py-1 px-2" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#userModal" 
                                                    onclick='openEditModal(<?php echo json_encode($user); ?>)'>
                                                <i class="bi bi-pencil-square me-1"></i>Edit
                                            </button>
                                            <button class="btn btn-action-prepare btn-sm py-1 px-2" 
                                                    title="Reset Password"
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#passwordResetModal" 
                                                    onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['college_id'] ?: $user['full_name']); ?>')">
                                                <i class="bi bi-key-fill me-1"></i>Reset
                                            </button>
                                            <a href="users.php?toggle_status=1&user_id=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-complete btn-sm py-1 px-2">
                                                <?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                            </a>
                                            <a href="users.php?delete_user=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-cancel btn-sm py-1 px-2" title="Delete User" onclick="return confirm('Are you sure you want to delete this teacher account?');">
                                                <i class="bi bi-trash3-fill"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile View -->
                <div class="mobile-cards-view">
                    <?php foreach ($teachers as $user): ?>
                        <div class="mobile-queue-card mobile-card-teacher user-item-card"
                             data-name="<?php echo strtolower(sanitize($user['college_id'] . ' ' . $user['full_name'] . ' ' . $user['email'] . ' ' . $user['department'] . ' ' . $user['phone'])); ?>"
                             data-role="teacher">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h6 class="mb-0 fw-bold fs-6 customer-name"><?php echo sanitize($user['full_name']); ?></h6>
                                    <span class="token-badge-teacher">#<?php echo sanitize($user['college_id'] ?: 'FAC' . $user['id']); ?></span>
                                </div>
                                <span class="badge" style="background: linear-gradient(135deg, #2563EB, #3B82F6) !important; color: #FFFFFF !important; border-radius: 6px; font-weight: 700; font-size: 11px;">
                                    <i class="bi bi-person-badge-fill me-1"></i>Teacher
                                </span>
                            </div>

                            <div class="small text-muted mb-2">
                                <div><i class="bi bi-envelope me-1"></i><?php echo sanitize($user['email']); ?></div>
                                <?php if ($user['department']): ?>
                                    <div><i class="bi bi-building me-1"></i><?php echo sanitize($user['department']); ?></div>
                                <?php endif; ?>
                                <?php if ($user['phone']): ?>
                                    <div><i class="bi bi-telephone me-1"></i><?php echo sanitize($user['phone']); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom my-2" style="border-color: rgba(0,0,0,0.08) !important;">
                                <div>
                                    <span class="small text-secondary fw-semibold">Wallet:</span>
                                    <span class="fw-bold fs-6 ms-1" style="color: #15803D;">₹<?php echo number_format($user['wallet_balance'], 2); ?></span>
                                </div>
                                <div>
                                    <?php if ($user['status'] === 'active'): ?>
                                        <span class="status-badge status-ready" style="font-size: 11px; padding: 4px 8px;">Active</span>
                                    <?php else: ?>
                                        <span class="status-badge status-cancelled" style="font-size: 11px; padding: 4px 8px;">Inactive</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="mobile-queue-actions d-flex gap-2 flex-wrap">
                                <button class="btn btn-action-accept flex-grow-1" data-bs-toggle="modal" data-bs-target="#userModal" onclick='openEditModal(<?php echo json_encode($user); ?>)'><i class="bi bi-pencil-square me-1"></i>Edit</button>
                                <button class="btn btn-action-prepare flex-grow-1" data-bs-toggle="modal" data-bs-target="#passwordResetModal" onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['college_id'] ?: $user['full_name']); ?>')"><i class="bi bi-key-fill me-1"></i>Password</button>
                                <a href="users.php?toggle_status=1&user_id=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-complete"><?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></a>
                                <a href="users.php?delete_user=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-cancel px-3" onclick="return confirm('Delete this teacher?');"><i class="bi bi-trash3-fill"></i></a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         SECTION 2: 🎓 STUDENTS
         ══════════════════════════════════════════════════════════════════ -->
    <div class="user-role-section mb-5" id="section-student">
        <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg); border-top: 4px solid #F97316;">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(245,158,11,0.15); display: flex; align-items: center; justify-content: center; color: #F59E0B;">
                        <i class="bi bi-mortarboard-fill fs-5"></i>
                    </div>
                    <div>
                        <h4 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.25rem;">Students</h4>
                        <p class="text-secondary small mb-0">Manage student accounts, meal wallet balances, and contact details</p>
                    </div>
                </div>
                <span class="badge" style="background: rgba(245,158,11,0.15); color: #F59E0B; border: 1px solid rgba(249,115,22,0.3); font-size: 12px; font-weight: 700; border-radius: 20px; padding: 6px 14px;">
                    <?php echo count($students); ?> Students
                </span>
            </div>

            <?php if (count($students) === 0): ?>
                <div class="text-center text-secondary py-4" id="empty-students-msg">
                    <i class="bi bi-person-x fs-1 text-muted"></i>
                    <p class="mt-2 fw-bold mb-0">No students found.</p>
                </div>
            <?php else: ?>
                <!-- Desktop View (Non-slidable, Single Page Fitted) -->
                <div class="desktop-table-view overflow-hidden">
                    <table class="queue-table align-middle w-100" style="font-family: var(--font-body); table-layout: auto;">
                        <thead>
                            <tr>
                                <th style="min-width: 130px;">Roll No / Name</th>
                                <th>Email Address</th>
                                <th>Department</th>
                                <th>Phone</th>
                                <th>Wallet Balance</th>
                                <th>Status</th>
                                <th class="text-end" style="min-width: 210px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $user): ?>
                                <tr class="user-item-row order-row-student"
                                    data-name="<?php echo strtolower(sanitize($user['college_id'] . ' ' . $user['full_name'] . ' ' . $user['email'] . ' ' . $user['department'] . ' ' . $user['phone'])); ?>"
                                    data-role="student">
                                    <td>
                                        <span class="token-badge-student me-1">#<?php echo sanitize($user['college_id'] ?: 'STU' . $user['id']); ?></span><br>
                                        <strong class="customer-name"><?php echo sanitize($user['full_name']); ?></strong>
                                    </td>
                                    <td><i class="bi bi-envelope me-1 text-secondary"></i><?php echo sanitize($user['email']); ?></td>
                                    <td><i class="bi bi-building me-1 text-secondary"></i><?php echo sanitize($user['department'] ?: 'N/A'); ?></td>
                                    <td><i class="bi bi-telephone me-1 text-secondary"></i><?php echo sanitize($user['phone'] ?: 'N/A'); ?></td>
                                    <td class="fw-bold" style="color: #15803D; font-size: 1.05rem; white-space: nowrap;">₹<?php echo number_format($user['wallet_balance'], 2); ?></td>
                                    <td>
                                        <?php if ($user['status'] === 'active'): ?>
                                            <span class="status-badge status-ready" style="font-size: 11px; padding: 4px 10px;">Active</span>
                                        <?php else: ?>
                                            <span class="status-badge status-cancelled" style="font-size: 11px; padding: 4px 10px;">Inactive</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-flex justify-content-end align-items-center gap-1 text-nowrap">
                                            <button class="btn btn-action-accept btn-sm py-1 px-2" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#userModal" 
                                                    onclick='openEditModal(<?php echo json_encode($user); ?>)'>
                                                <i class="bi bi-pencil-square me-1"></i>Edit
                                            </button>
                                            <button class="btn btn-action-prepare btn-sm py-1 px-2" 
                                                    title="Reset Password"
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#passwordResetModal" 
                                                    onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['college_id'] ?: $user['full_name']); ?>')">
                                                <i class="bi bi-key-fill me-1"></i>Reset
                                            </button>
                                            <a href="users.php?toggle_status=1&user_id=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-complete btn-sm py-1 px-2">
                                                <?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                            </a>
                                            <a href="users.php?delete_user=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-cancel btn-sm py-1 px-2" title="Delete User" onclick="return confirm('Are you sure you want to delete this student account?');">
                                                <i class="bi bi-trash3-fill"></i>
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Mobile View -->
                <div class="mobile-cards-view">
                    <?php foreach ($students as $user): ?>
                        <div class="mobile-queue-card mobile-card-student user-item-card"
                             data-name="<?php echo strtolower(sanitize($user['college_id'] . ' ' . $user['full_name'] . ' ' . $user['email'] . ' ' . $user['department'] . ' ' . $user['phone'])); ?>"
                             data-role="student">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <div>
                                    <h6 class="mb-0 fw-bold fs-6 customer-name"><?php echo sanitize($user['full_name']); ?></h6>
                                    <span class="token-badge-student">#<?php echo sanitize($user['college_id'] ?: 'STU' . $user['id']); ?></span>
                                </div>
                                <span class="badge" style="background: linear-gradient(135deg, #F59E0B, #F97316) !important; color: #FFFFFF !important; border-radius: 6px; font-weight: 700; font-size: 11px;">
                                    <i class="bi bi-mortarboard-fill me-1"></i>Student
                                </span>
                            </div>

                            <div class="small text-muted mb-2">
                                <div><i class="bi bi-envelope me-1"></i><?php echo sanitize($user['email']); ?></div>
                                <?php if ($user['department']): ?>
                                    <div><i class="bi bi-building me-1"></i><?php echo sanitize($user['department']); ?></div>
                                <?php endif; ?>
                                <?php if ($user['phone']): ?>
                                    <div><i class="bi bi-telephone me-1"></i><?php echo sanitize($user['phone']); ?></div>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex justify-content-between align-items-center py-2 border-top border-bottom my-2" style="border-color: rgba(0,0,0,0.08) !important;">
                                <div>
                                    <span class="small text-secondary fw-semibold">Wallet:</span>
                                    <span class="fw-bold fs-6 ms-1" style="color: #15803D;">₹<?php echo number_format($user['wallet_balance'], 2); ?></span>
                                </div>
                                <div>
                                    <?php if ($user['status'] === 'active'): ?>
                                        <span class="status-badge status-ready" style="font-size: 11px; padding: 4px 8px;">Active</span>
                                    <?php else: ?>
                                        <span class="status-badge status-cancelled" style="font-size: 11px; padding: 4px 8px;">Inactive</span>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="mobile-queue-actions d-flex gap-2 flex-wrap">
                                <button class="btn btn-action-accept flex-grow-1" data-bs-toggle="modal" data-bs-target="#userModal" onclick='openEditModal(<?php echo json_encode($user); ?>)'><i class="bi bi-pencil-square me-1"></i>Edit</button>
                                <button class="btn btn-action-prepare flex-grow-1" data-bs-toggle="modal" data-bs-target="#passwordResetModal" onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['college_id'] ?: $user['full_name']); ?>')"><i class="bi bi-key-fill me-1"></i>Password</button>
                                <a href="users.php?toggle_status=1&user_id=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-complete"><?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?></a>
                                <a href="users.php?delete_user=<?php echo $user['id']; ?>&csrf_token=<?php echo getCSRFToken(); ?>" class="btn btn-action-cancel px-3" onclick="return confirm('Delete this student?');"><i class="bi bi-trash3-fill"></i></a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ══════════════════════════════════════════════════════════════════
         SECTION 3: 🛡️ ADMINISTRATORS (If Any)
         ══════════════════════════════════════════════════════════════════ -->
    <?php if (count($admins) > 0): ?>
    <div class="user-role-section mb-5" id="section-admin">
        <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg); border-top: 4px solid #64748B;">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div class="d-flex align-items-center gap-2">
                    <div style="width: 38px; height: 38px; border-radius: 10px; background: rgba(100,116,139,0.15); display: flex; align-items: center; justify-content: center; color: #94A3B8;">
                        <i class="bi bi-shield-lock-fill fs-5"></i>
                    </div>
                    <div>
                        <h4 class="mb-0 fw-bold text-primary" style="font-family: var(--font-heading); font-size: 1.25rem;">Administrators</h4>
                        <p class="text-secondary small mb-0">System administrative staff accounts</p>
                    </div>
                </div>
                <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 20px; font-weight: 700; padding: 6px 14px;">
                    <?php echo count($admins); ?> Admins
                </span>
            </div>

            <!-- Desktop View -->
            <div class="desktop-table-view overflow-hidden">
                <table class="table align-middle w-100" style="font-family: var(--font-body); table-layout: auto;">
                    <thead>
                        <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                            <th>Admin / Name</th>
                            <th>Email Address</th>
                            <th>Department</th>
                            <th>Phone</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($admins as $user): ?>
                            <tr class="user-item-row"
                                data-name="<?php echo strtolower(sanitize($user['college_id'] . ' ' . $user['full_name'] . ' ' . $user['email'] . ' ' . $user['department'] . ' ' . $user['phone'])); ?>"
                                data-role="admin"
                                style="border-color: var(--border-glass) !important;">
                                <td>
                                    <strong class="text-secondary"><?php echo sanitize($user['full_name']); ?></strong>
                                </td>
                                <td><?php echo sanitize($user['email']); ?></td>
                                <td><?php echo sanitize($user['department'] ? $user['department'] : 'IT / Administration'); ?></td>
                                <td><?php echo sanitize($user['phone'] ? $user['phone'] : 'N/A'); ?></td>
                                <td><span class="yg-badge yg-badge-veg px-3 py-1 fw-bold" style="border-radius: 20px;">Active</span></td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-1 align-items-center flex-wrap">
                                        <button class="btn btn-outline-primary btn-sm px-2 py-1" data-bs-toggle="modal" data-bs-target="#userModal" onclick='openEditModal(<?php echo json_encode($user); ?>)'><i class="bi bi-pencil me-1"></i>Edit</button>
                                        <button class="btn btn-outline-warning btn-sm px-2 py-1 text-dark" data-bs-toggle="modal" data-bs-target="#passwordResetModal" onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['full_name']); ?>')"><i class="bi bi-key me-1"></i>Reset</button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>

<!-- Modal: Add / Edit User -->
<div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content yg-modal-content border-0 card-glass" style="border-radius: var(--border-radius-lg);">
            <form action="users.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" id="modal-action" name="action" value="add">
                <input type="hidden" id="modal-id" name="id" value="">

                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-primary" id="userModalLabel">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <div class="mb-3" id="field-fullname">
                        <label for="modal-fullname" class="form-label text-secondary small fw-bold">Full Name</label>
                        <input type="text" class="form-control form-glass-input" id="modal-fullname" name="full_name" required placeholder="Enter full name" style="border-radius: 10px; height: 46px;">
                    </div>
                    <div class="mb-3" id="field-collegeid">
                        <label for="modal-collegeid" class="form-label text-secondary small fw-bold">College ID (Roll No / Faculty ID / Admin ID)</label>
                        <input type="text" class="form-control form-glass-input" id="modal-collegeid" name="college_id" required placeholder="e.g. AIML24015, FAC102" style="border-radius: 10px; height: 46px;">
                    </div>
                    <div class="mb-3" id="field-email">
                        <label for="modal-email" class="form-label text-secondary small fw-bold">College Email Address</label>
                        <input type="email" class="form-control form-glass-input" id="modal-email" name="email" required placeholder="e.g. student123@college.edu" style="border-radius: 10px; height: 46px;">
                    </div>
                    <div class="mb-3" id="field-password">
                        <label for="modal-password" class="form-label text-secondary small fw-bold">Temporary Password</label>
                        <input type="password" class="form-control form-glass-input" id="modal-password" name="password" placeholder="At least 6 characters" style="border-radius: 10px; height: 46px;">
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label for="modal-phone" class="form-label text-secondary small fw-bold">Phone Number</label>
                            <input type="tel" class="form-control form-glass-input" id="modal-phone" name="phone" required placeholder="9876543210" style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-6 mb-3">
                            <label for="modal-role" class="form-label text-secondary small fw-bold">Access Role</label>
                            <select class="form-select form-glass-input" id="modal-role" name="role" required style="border-radius: 10px; height: 46px;">
                                <option value="student">Student</option>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label for="modal-department" class="form-label text-secondary small fw-bold">Department</label>
                            <input type="text" class="form-control form-glass-input" id="modal-department" name="department" placeholder="e.g. CS, IT" style="border-radius: 10px; height: 46px;">
                        </div>
                        <div class="col-6 mb-3">
                            <label for="modal-wallet" class="form-label text-secondary small fw-bold">Wallet Balance (₹)</label>
                            <input type="number" step="0.01" class="form-control form-glass-input" id="modal-wallet" name="wallet_balance" value="0.00" required style="border-radius: 10px; height: 46px;">
                        </div>
                    </div>
                    <div class="mb-2" id="field-status">
                        <label for="modal-status" class="form-label text-secondary small fw-bold">Account Status</label>
                        <select class="form-select form-glass-input" id="modal-status" name="status" required style="border-radius: 10px; height: 46px;">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-primary px-4" id="modal-submit-btn" style="border-radius: 10px;">Save User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Reset Password -->
<div class="modal fade" id="passwordResetModal" tabindex="-1" aria-labelledby="pwdResetLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content yg-modal-content border-0 card-glass" style="border-radius: var(--border-radius-lg);">
            <form action="users.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" id="reset-id" name="id" value="">

                <div class="modal-header border-0 pb-0">
                    <h5 class="modal-title fw-bold text-primary" id="pwdResetLabel">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body py-3">
                    <p class="small text-secondary mb-3">Set a new password for: <strong id="reset-username" class="text-primary"></strong></p>
                    <div class="mb-3">
                        <label for="reset-pwd" class="form-label text-secondary small fw-bold">New Password</label>
                        <input type="password" class="form-control form-glass-input" id="reset-pwd" name="password" required placeholder="Minimum 6 characters" minlength="6" style="border-radius: 10px; height: 46px;">
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 10px;">Close</button>
                    <button type="submit" class="btn btn-warning px-4 text-dark fw-bold" style="border-radius: 10px;">Confirm Reset</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
let currentActiveRoleTab = 'all';

function switchUserTab(role, btn) {
    currentActiveRoleTab = role;
    
    // Update button active state
    if (btn) {
        document.querySelectorAll('#roleTabGroup button').forEach(b => {
            b.classList.remove('active');
            b.style.background = 'transparent';
            b.style.color = 'var(--text-secondary)';
        });
        btn.classList.add('active');
        if (role === 'teacher') {
            btn.style.background = 'linear-gradient(135deg, #2563EB, #3B82F6)';
            btn.style.color = '#FFFFFF';
        } else if (role === 'student') {
            btn.style.background = 'linear-gradient(135deg, #F59E0B, #F97316)';
            btn.style.color = '#FFFFFF';
        } else {
            btn.style.background = 'var(--border-glass)';
            btn.style.color = 'var(--text-primary)';
        }
    }
    
    // Show/hide sections
    const teacherSec = document.getElementById('section-teacher');
    const studentSec = document.getElementById('section-student');
    const adminSec = document.getElementById('section-admin');
    
    if (teacherSec) teacherSec.style.display = (role === 'all' || role === 'teacher') ? 'block' : 'none';
    if (studentSec) studentSec.style.display = (role === 'all' || role === 'student') ? 'block' : 'none';
    if (adminSec) adminSec.style.display = (role === 'all' || role === 'admin') ? 'block' : 'none';
    
    filterUsersList();
}

function filterUsersList() {
    const searchVal = document.getElementById('userSearchInput').value.toLowerCase().trim();

    // Desktop rows
    const rows = document.querySelectorAll('.user-item-row');
    rows.forEach(r => {
        const text = r.getAttribute('data-name') || '';
        const role = r.getAttribute('data-role') || '';
        const matchSearch = (searchVal === '' || text.includes(searchVal));
        const matchRole = (currentActiveRoleTab === 'all' || role === currentActiveRoleTab);
        r.style.display = (matchSearch && matchRole) ? '' : 'none';
    });

    // Mobile cards
    const cards = document.querySelectorAll('.user-item-card');
    cards.forEach(c => {
        const text = c.getAttribute('data-name') || '';
        const role = c.getAttribute('data-role') || '';
        const matchSearch = (searchVal === '' || text.includes(searchVal));
        const matchRole = (currentActiveRoleTab === 'all' || role === currentActiveRoleTab);
        c.style.display = (matchSearch && matchRole) ? '' : 'none';
    });
}

function openAddModal() {
    document.getElementById('userModalLabel').innerText = "Add New User";
    document.getElementById('modal-action').value = "add";
    document.getElementById('modal-id').value = "";
    document.getElementById('modal-submit-btn').innerText = "Create Account";
    
    // Show password, username, email fields
    document.getElementById('field-collegeid').style.display = 'block';
    document.getElementById('field-email').style.display = 'block';
    document.getElementById('field-password').style.display = 'block';
    document.getElementById('modal-password').required = true;

    // Reset values
    document.getElementById('modal-fullname').value = "";
    document.getElementById('modal-collegeid').value = "";
    document.getElementById('modal-email').value = "";
    document.getElementById('modal-password').value = "";
    document.getElementById('modal-phone').value = "";
    document.getElementById('modal-role').value = "student";
    document.getElementById('modal-department').value = "";
    document.getElementById('modal-wallet').value = "0.00";
    document.getElementById('modal-status').value = "active";
}

function openEditModal(user) {
    document.getElementById('userModalLabel').innerText = "Edit User Details";
    document.getElementById('modal-action').value = "edit";
    document.getElementById('modal-id').value = user.id;
    document.getElementById('modal-submit-btn').innerText = "Save Changes";

    // Hide password, username, email fields for editing safety
    document.getElementById('field-collegeid').style.display = 'none';
    document.getElementById('field-email').style.display = 'none';
    document.getElementById('field-password').style.display = 'none';
    document.getElementById('modal-password').required = false;

    // Fill values
    document.getElementById('modal-fullname').value = user.full_name;
    document.getElementById('modal-phone').value = user.phone;
    document.getElementById('modal-role').value = user.role;
    document.getElementById('modal-department').value = user.department ? user.department : "";
    document.getElementById('modal-wallet').value = user.wallet_balance;
    document.getElementById('modal-status').value = user.status;
}

function openResetModal(id, collegeId) {
    document.getElementById('reset-id').value = id;
    document.getElementById('reset-username').innerText = collegeId;
    document.getElementById('reset-pwd').value = "";
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>