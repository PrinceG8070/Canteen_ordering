<?php
/**
 * Student Order Tracking Wrapper
 * College Canteen Ordering & Management System
 */

$pageTitle = "Track Order";
require_once __DIR__ . '/../includes/header.php';
requireRole('student');

// Include shared tracker view component
require_once __DIR__ . '/../includes/order_tracker_view.php';

require_once __DIR__ . '/../includes/footer.php';
