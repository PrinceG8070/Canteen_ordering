<?php
/**
 * Welcome Landing Page
 * College Canteen Ordering & Management System
 */

require_once __DIR__ . '/includes/auth_helper.php';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>College Canteen - Order Online</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Core Custom Styles -->
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="assets/css/dark-mode.css">
    <style>
        .hero-section {
            padding: 8rem 0 6rem 0;
            background: linear-gradient(135deg, rgba(79, 70, 229, 0.05) 0%, rgba(244, 63, 94, 0.02) 100%);
        }
        .feature-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            margin-bottom: 1.25rem;
            background-color: var(--primary-light);
            color: var(--primary);
        }
    </style>
</head>
<body>

    <!-- Header / Navigation -->
    <nav class="navbar navbar-expand-lg navbar-glass sticky-top py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2 fw-bold text-primary" href="#">
                <i class="bi bi-cup-hot" style="font-size: 1.5rem;"></i>
                <span>College Canteen</span>
            </a>
            <div class="d-flex align-items-center gap-2">
                <button id="theme-toggle" class="theme-toggle-btn me-2" aria-label="Toggle Theme">
                    <i class="bi bi-moon-stars"></i>
                </button>
                <?php if (isLoggedIn()): ?>
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                        <a href="admin/dashboard.php" class="btn btn-primary">Admin Panel</a>
                    <?php elseif ($_SESSION['user_role'] === 'teacher'): ?>
                        <a href="teacher/dashboard.php" class="btn btn-primary">Teacher Portal</a>
                    <?php else: ?>
                        <a href="student/dashboard.php" class="btn btn-primary">Student Dashboard</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="login.php" class="btn btn-primary">Login</a>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <section class="hero-section text-center position-relative overflow-hidden">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-8">
                    <span class="badge bg-indigo-subtle text-primary border border-indigo-subtle px-3 py-2 rounded-pill mb-3 fw-bold">Skip the Queue, Order Online!</span>
                    <h1 class="display-4 fw-bold mb-3 text-primary">Smart Canteen Ordering System</h1>
                    <p class="lead text-secondary mb-4">Minimize your waiting time by pre-ordering healthy, delicious meals, choosing dynamic pickup slots, and obtaining secure digital codes for quick collection.</p>
                    
                    <div class="d-flex justify-content-center gap-3">
                        <a href="login.php" class="btn btn-primary btn-lg px-4 py-2.5 shadow-sm">
                            <i class="bi bi-bag-plus-fill me-2"></i>Order Food Now
                        </a>
                        <a href="display.php" class="btn btn-outline-secondary btn-lg px-4 py-2.5">
                            <i class="bi bi-tv me-2"></i>Live Queue Display
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Features Section -->
    <section class="py-5 bg-secondary-subtle">
        <div class="container py-4">
            <div class="row text-center mb-5">
                <div class="col-12">
                    <h2 class="text-primary">How the System Works</h2>
                    <p class="text-secondary">Simple, fast, and secure digital coordination</p>
                </div>
            </div>
            
            <div class="row g-4">
                <!-- Step 1 -->
                <div class="col-md-4">
                    <div class="card-glass p-4 h-100">
                        <div class="feature-icon bg-primary-light text-primary">
                            <i class="bi bi-phone"></i>
                        </div>
                        <h4 class="fw-bold mb-2">1. Browse & Order</h4>
                        <p class="text-secondary mb-0">Browse our real-time updated menu, filter by dietary tags, customize quantity, and pay via cash, card, or wallet.</p>
                    </div>
                </div>
                <!-- Step 2 -->
                <div class="col-md-4">
                    <div class="card-glass p-4 h-100">
                        <div class="feature-icon bg-success-light text-success" style="background-color: var(--success-light); color: var(--success);">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <h4 class="fw-bold mb-2">2. Select Pickup Slot</h4>
                        <p class="text-secondary mb-0">Select a convenient 15-minute slot. Default is set to current time + 30 minutes. Order limits ensure slot capacity is respected.</p>
                    </div>
                </div>
                <!-- Step 3 -->
                <div class="col-md-4">
                    <div class="card-glass p-4 h-100">
                        <div class="feature-icon bg-warning-light text-warning" style="background-color: var(--warning-light); color: var(--warning);">
                            <i class="bi bi-qr-code"></i>
                        </div>
                        <h4 class="fw-bold mb-2">3. Present Token & Collect</h4>
                        <p class="text-secondary mb-0">Receive a digital token along with a unique verification QR code. Bring it to the counter to collect your prepared meal.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Info Sections for Roles -->
    <section class="py-5">
        <div class="container py-3">
            <div class="row align-items-center g-5">
                <div class="col-lg-6">
                    <h3 class="fw-bold mb-3 text-primary">Designed for College Efficiency</h3>
                    <p class="text-secondary">Our system supports two client portals tailored to college schedules:</p>
                    <ul class="list-unstyled">
                        <li class="mb-3 d-flex align-items-start gap-2">
                            <i class="bi bi-check-circle-fill text-success" style="font-size: 1.25rem;"></i>
                            <div>
                                <strong>Teacher Priority:</strong> Auto-elevated priority placement in the kitchen queue ensures teachers can grab food and return to class on time.
                            </div>
                        </li>
                        <li class="mb-3 d-flex align-items-start gap-2">
                            <i class="bi bi-check-circle-fill text-success" style="font-size: 1.25rem;"></i>
                            <div>
                                <strong>Student Pre-Scheduling:</strong> Prevents peak rush periods by offering predefined intervals, keeping the kitchen load fully optimized.
                            </div>
                        </li>
                        <li class="mb-3 d-flex align-items-start gap-2">
                            <i class="bi bi-check-circle-fill text-success" style="font-size: 1.25rem;"></i>
                            <div>
                                <strong>Live Order Status Tracking:</strong> Automatic AJAX status updates let students know exactly when their meal shifts from placed to preparing and ready.
                            </div>
                        </li>
                    </ul>
                </div>
                <div class="col-lg-6">
                    <div class="card-glass p-4 text-center">
                        <div class="p-3">
                            <i class="bi bi-tv text-primary" style="font-size: 5rem;"></i>
                            <h4 class="mt-3 fw-bold">Live Counter Monitor</h4>
                            <p class="text-secondary small">Canteens can load our standalone TV display mode at the counter to show orders currently being served and orders coming up next.</p>
                            <a href="display.php" class="btn btn-outline-primary btn-sm">Open TV Screen Monitor</a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer class="footer py-4 border-top mt-auto bg-body-tertiary">
        <div class="container text-center">
            <p class="text-secondary mb-0">&copy; <?php echo date('Y'); ?> College Canteen Ordering System. All rights reserved.</p>
            <p class="text-muted small mt-1">Built with Core PHP, Bootstrap 5, AJAX, and MySQL.</p>
        </div>
    </footer>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Core Helper JS -->
    <script src="assets/js/app.js"></script>
</body>
</html>
