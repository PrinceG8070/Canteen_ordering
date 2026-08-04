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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (full_name, college_id, email, password_hash, role, department, phone, status, wallet_balance) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$fullName, $collegeId, $email, $hash, $role, $department, $phone, $status, $wallet_balance]);
                    $success = "User registered successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Added user account: " . $collegeId);
                } catch (PDOException $e) {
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
            
            try {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, role = ?, department = ?, status = ?, wallet_balance = ? WHERE id = ?");
                $stmt->execute([$fullName, $phone, $role, $department, $status, $wallet_balance, $id]);
                $success = "User details updated successfully.";
                logAudit($pdo, $_SESSION['user_id'], "Updated user details for ID: " . $id);
            } catch (PDOException $e) {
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
                    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $stmt->execute([$hash, $id]);
                    $success = "User password reset successfully.";
                    logAudit($pdo, $_SESSION['user_id'], "Reset password for user ID: " . $id);
                } catch (PDOException $e) {
                    $error = "Failed to reset password.";
                }
            }
        }
    }
}

// Handle User Deactivation / Activation direct link toggle
if (isset($_GET['toggle_status']) && isset($_GET['user_id'])) {
    $uid = (int)$_GET['user_id'];
    try {
        $stmt = $pdo->prepare("SELECT status, college_id FROM users WHERE id = ?");
        $stmt->execute([$uid]);
        $userObj = $stmt->fetch();
        
        if ($userObj) {
            $newStatus = ($userObj['status'] === 'active') ? 'inactive' : 'active';
            $stmtUpdate = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
            $stmtUpdate->execute([$newStatus, $uid]);
            $success = "Account " . $userObj['college_id'] . " status updated to " . $newStatus . ".";
            logAudit($pdo, $_SESSION['user_id'], "Toggled user ID {$uid} status to {$newStatus}.");
            header("Location: users.php?success=1");
            exit();
        }
    } catch (PDOException $e) {
        $error = "Database error occurred.";
    }
}

// Handle User Delete Action
if (isset($_GET['delete_user'])) {
    $uid = (int)$_GET['delete_user'];
    // Prevent self delete
    if ($uid === (int)$_SESSION['user_id']) {
        $error = "You cannot delete your own admin account.";
    } else {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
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

// 2. Fetch Users
$search = trim($_GET['search'] ?? '');
try {
    if (!empty($search)) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE (full_name LIKE ? OR college_id LIKE ? OR email LIKE ? OR role LIKE ?) ORDER BY role ASC, full_name ASC");
        $wild = '%' . $search . '%';
        $stmt->execute([$wild, $wild, $wild, $wild]);
        $users = $stmt->fetchAll();
    } else {
        $users = $pdo->query("SELECT * FROM users ORDER BY role ASC, full_name ASC")->fetchAll();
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

<div class="container px-4">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0">User Management</h2>
            <p class="text-secondary small mb-0">Manage registered students, teachers, and administrators</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddModal()"><i class="bi bi-person-plus me-1"></i>Add New User</button>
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

    <!-- User Search Bar -->
    <div class="card-glass p-3 mb-4">
        <form action="users.php" method="GET" class="row g-2 align-items-center">
            <div class="col-md-9 col-sm-8">
                <div class="input-group">
                    <span class="input-group-text bg-transparent border-end-0 text-secondary"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control form-glass-input border-start-0" name="search" value="<?php echo sanitize($search); ?>" placeholder="Search by name, college ID, email, or role...">
                </div>
            </div>
            <div class="col-md-3 col-sm-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary w-100">Search</button>
                <a href="users.php" class="btn btn-secondary"><i class="bi bi-x-lg"></i></a>
            </div>
        </form>
    </div>

    <!-- Users table -->
    <div class="card-glass p-4 mb-5">
        <div class="table-responsive">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th>College ID / Name</th>
                        <th>Email Address</th>
                        <th>Department</th>
                        <th>Phone</th>
                        <th>Role</th>
                        <th>Wallet Balance</th>
                        <th>Status</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td>
                                <strong class="text-primary"><?php echo sanitize($user['college_id']); ?></strong><br>
                                <span class="small text-secondary"><?php echo sanitize($user['full_name']); ?></span>
                            </td>
                            <td><?php echo sanitize($user['email']); ?></td>
                            <td><?php echo sanitize($user['department'] ? $user['department'] : 'N/A'); ?></td>
                            <td><?php echo sanitize($user['phone'] ? $user['phone'] : 'N/A'); ?></td>
                            <td>
                                <span class="badge <?php 
                                    echo $user['role'] === 'admin' ? 'bg-primary' : 
                                        ($user['role'] === 'teacher' ? 'bg-danger' : 'bg-secondary'); 
                                    ?>">
                                    <?php echo ucfirst($user['role']); ?>
                                </span>
                            </td>
                            <td>₹<?php echo number_format($user['wallet_balance'], 2); ?></td>
                            <td>
                                <span class="badge <?php echo $user['status'] === 'active' ? 'bg-success' : 'bg-danger'; ?>">
                                    <?php echo ucfirst($user['status']); ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <button class="btn btn-sm btn-outline-primary me-1" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#userModal" 
                                        onclick='openEditModal(<?php echo json_encode($user); ?>)'>
                                    Edit
                                </button>
                                <button class="btn btn-sm btn-outline-warning text-dark me-1" 
                                        data-bs-toggle="modal" 
                                        data-bs-target="#passwordResetModal" 
                                        onclick="openResetModal(<?php echo $user['id']; ?>, '<?php echo sanitize($user['college_id']); ?>')">
                                    Reset Pass
                                </button>
                                <a href="users.php?toggle_status=1&user_id=<?php echo $user['id']; ?>" class="btn btn-sm <?php echo $user['status'] === 'active' ? 'btn-outline-secondary' : 'btn-outline-success'; ?> me-1">
                                    <?php echo $user['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                </a>
                                <a href="users.php?delete_user=<?php echo $user['id']; ?>" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this user?');">
                                    Delete
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal: Add / Edit User -->
<div class="modal fade" id="userModal" tabindex="-1" aria-labelledby="userModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="users.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" id="modal-action" name="action" value="add">
                <input type="hidden" id="modal-id" name="id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="userModalLabel">Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4">
                    <div class="mb-3" id="field-fullname">
                        <label for="modal-fullname" class="form-label">Full Name</label>
                        <input type="text" class="form-control form-glass-input" id="modal-fullname" name="full_name" required placeholder="Enter full name">
                    </div>
                    <div class="mb-3" id="field-collegeid">
                        <label for="modal-collegeid" class="form-label">College ID (Roll No / Faculty ID / Admin ID)</label>
                        <input type="text" class="form-control form-glass-input" id="modal-collegeid" name="college_id" required placeholder="e.g. AIML24015, FAC102">
                    </div>
                    <div class="mb-3" id="field-email">
                        <label for="modal-email" class="form-label">College Email Address</label>
                        <input type="email" class="form-control form-glass-input" id="modal-email" name="email" required placeholder="e.g. student123@college.edu">
                    </div>
                    <div class="mb-3" id="field-password">
                        <label for="modal-password" class="form-label">Temporary Password</label>
                        <input type="password" class="form-control form-glass-input" id="modal-password" name="password" placeholder="At least 6 characters">
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-phone" class="form-label">Phone Number</label>
                            <input type="tel" class="form-control form-glass-input" id="modal-phone" name="phone" required placeholder="e.g. 9876543210">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-role" class="form-label">Access Role</label>
                            <select class="form-select form-glass-input" id="modal-role" name="role" required>
                                <option value="student">Student</option>
                                <option value="teacher">Teacher</option>
                                <option value="admin">Administrator</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal-department" class="form-label">Department</label>
                            <input type="text" class="form-control form-glass-input" id="modal-department" name="department" placeholder="e.g. Computer Science, IT">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal-wallet" class="form-label">Wallet Balance (₹)</label>
                            <input type="number" step="0.01" class="form-control form-glass-input" id="modal-wallet" name="wallet_balance" value="0.00" required>
                        </div>
                    </div>
                    <div class="mb-3" id="field-status">
                        <label for="modal-status" class="form-label">Status</label>
                        <select class="form-select form-glass-input" id="modal-status" name="status" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" id="modal-submit-btn">Save Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal: Reset Password -->
<div class="modal fade" id="passwordResetModal" tabindex="-1" aria-labelledby="pwdResetLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form action="users.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                <input type="hidden" name="action" value="reset_password">
                <input type="hidden" id="reset-id" name="id" value="">

                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="pwdResetLabel">Reset Password</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4">
                    <p class="small text-secondary">Set a new temporary password for user: <strong id="reset-username" class="text-primary"></strong></p>
                    <div class="mb-3">
                        <label for="reset-pwd" class="form-label">New Password</label>
                        <input type="password" class="form-control form-glass-input" id="reset-pwd" name="password" required placeholder="Minimum 6 characters" minlength="6">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-warning text-dark">Confirm Reset</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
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
