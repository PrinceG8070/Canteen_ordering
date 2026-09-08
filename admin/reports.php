<?php
/**
 * Admin Reports & Analytics Dashboard
 * College Canteen Ordering & Management System
 */

$pageTitle = "Reports & Analytics";
$loadCharts = true;
require_once __DIR__ . '/../includes/header.php';
requireRole('admin');

// Default report inputs
$reportType = $_GET['report_type'] ?? 'revenue';
$dateRange = $_GET['date_range'] ?? 'weekly'; // daily, weekly, monthly

$reportTitle = "Report: " . ucfirst($reportType) . " (" . ucfirst($dateRange) . ")";

// 1. Fetch Report Datasets dynamically based on filters
$reportData = [];
try {
    if ($reportType === 'revenue') {
        // Revenue report
        $intervalStr = "DATE_SUB(CURDATE(), INTERVAL 6 DAY)"; // Default weekly
        if ($dateRange === 'daily') {
            $intervalStr = "CURDATE()";
        } elseif ($dateRange === 'monthly') {
            $intervalStr = "DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
        }
        
        $stmt = $pdo->prepare("
            SELECT DATE(created_at) AS date, COUNT(id) AS total_orders, SUM(total_price) AS revenue,
                   SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) AS cancelled_orders
            FROM orders
            WHERE created_at >= $intervalStr
            GROUP BY DATE(created_at)
            ORDER BY date DESC
        ");
        $stmt->execute();
        $reportData = $stmt->fetchAll();
    }
    
    elseif ($reportType === 'food_sales') {
        // Food sales quantities
        $stmt = $pdo->prepare("
            SELECT m.name, c.name AS category_name, SUM(oi.quantity) AS qty_sold, SUM(oi.price * oi.quantity) AS total_sales
            FROM order_items oi
            JOIN menu_items m ON oi.menu_item_id = m.id
            LEFT JOIN categories c ON m.category_id = c.id
            JOIN orders o ON oi.order_id = o.id
            WHERE o.status != 'cancelled'
            GROUP BY oi.menu_item_id
            ORDER BY qty_sold DESC
        ");
        $stmt->execute();
        $reportData = $stmt->fetchAll();
    }
    
    elseif ($reportType === 'waste') {
        // Waste report (Daily Prep Limit vs Sold Qty vs Remaining Qty as Waste)
        $stmt = $pdo->prepare("
            SELECT name, daily_limit, remaining_quantity, 
                   (daily_limit - remaining_quantity) AS sold_qty, 
                   remaining_quantity AS potential_waste,
                   (remaining_quantity * price) AS waste_value
            FROM menu_items
            ORDER BY potential_waste DESC
        ");
        $stmt->execute();
        $reportData = $stmt->fetchAll();
    }
    
    elseif ($reportType === 'customers') {
        // Comparing Student vs Teacher ordering stats
        $stmt = $pdo->prepare("
            SELECT u.role, COUNT(o.id) AS total_orders, SUM(o.total_price) AS total_spend,
                   AVG(o.total_price) AS avg_ticket
            FROM orders o
            JOIN users u ON o.user_id = u.user_id
            GROUP BY u.role
        ");
        $stmt->execute();
        $reportData = $stmt->fetchAll();
    }

    // 2. Fetch data for analytical charts (Busy Hours, Cancel Rates)
    // Busy hours: group orders by Hour of the day
    $busyHoursQuery = $pdo->query("
        SELECT HOUR(created_at) AS hour, COUNT(id) AS count 
        FROM orders 
        GROUP BY HOUR(created_at) 
        ORDER BY hour ASC
    ")->fetchAll();
    
    $busyChartHours = [];
    $busyChartCounts = [];
    foreach ($busyHoursQuery as $row) {
        $hourFormatted = date('h A', strtotime($row['hour'] . ":00"));
        $busyChartHours[] = $hourFormatted;
        $busyChartCounts[] = $row['count'];
    }

    // Cancellation rate metrics
    $cancelQuery = $pdo->query("
        SELECT status, COUNT(id) AS count 
        FROM orders 
        GROUP BY status
    ")->fetchAll();
    
    $statusLabels = [];
    $statusCounts = [];
    foreach ($cancelQuery as $row) {
        $statusLabels[] = ucfirst($row['status']);
        $statusCounts[] = $row['count'];
    }

} catch (PDOException $e) {
    error_log("Reports error: " . $e->getMessage());
}
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
        <div>
            <h2 class="text-primary mb-0" style="font-family: var(--font-heading);">Business Intelligence Reports</h2>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Generate details of canteen sales, category metrics, cancel rates, and food wastage estimates</p>
        </div>
        <div class="d-flex gap-2">
            <!-- Export buttons passing filter parameters -->
            <a href="export.php?export_type=pdf&report_type=<?php echo $reportType; ?>&date_range=<?php echo $dateRange; ?>" target="_blank" class="yg-btn yg-btn-outline border-danger px-3 py-2" style="font-size: 14px; color: #EF4444 !important;"><i class="bi bi-file-earmark-pdf-fill me-1"></i>Export PDF</a>
            <a href="export.php?export_type=csv&report_type=<?php echo $reportType; ?>&date_range=<?php echo $dateRange; ?>" class="yg-btn yg-btn-outline border-success px-3 py-2" style="font-size: 14px; color: #10B981 !important;"><i class="bi bi-file-earmark-spreadsheet-fill me-1"></i>Export Excel</a>
        </div>
    </div>

    <!-- Filters Panel -->
    <div class="card-glass p-4 mb-4" style="border-radius: var(--border-radius-lg);">
        <form action="reports.php" method="GET" class="row g-3" style="font-family: var(--font-body);">
            <div class="col-md-4">
                <label for="report-select" class="form-label text-secondary small fw-bold">Report Type</label>
                <select class="yg-input form-glass-input" id="report-select" name="report_type" style="border-radius: 8px; padding: 10px 14px;">
                    <option value="revenue" <?php echo $reportType === 'revenue' ? 'selected' : ''; ?>>Revenue Report</option>
                    <option value="food_sales" <?php echo $reportType === 'food_sales' ? 'selected' : ''; ?>>Food Sales & Demand</option>
                    <option value="waste" <?php echo $reportType === 'waste' ? 'selected' : ''; ?>>Food Wastage Estimation</option>
                    <option value="customers" <?php echo $reportType === 'customers' ? 'selected' : ''; ?>>Student vs Teacher Demographics</option>
                </select>
            </div>
            
            <div class="col-md-4">
                <label for="range-select" class="form-label text-secondary small fw-bold">Timeframe (For Revenue)</label>
                <select class="yg-input form-glass-input" id="range-select" name="date_range" style="border-radius: 8px; padding: 10px 14px;">
                    <option value="daily" <?php echo $dateRange === 'daily' ? 'selected' : ''; ?>>Today (Daily)</option>
                    <option value="weekly" <?php echo $dateRange === 'weekly' ? 'selected' : ''; ?>>Last 7 Days (Weekly)</option>
                    <option value="monthly" <?php echo $dateRange === 'monthly' ? 'selected' : ''; ?>>Last 30 Days (Monthly)</option>
                </select>
            </div>
            
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" class="yg-btn yg-btn-primary w-100 py-3 mt-1">Generate Report</button>
            </div>
        </form>
    </div>

    <!-- Data Display & Charts Grid -->
    <div class="row g-4 mb-5">
        <!-- Main Data Table -->
        <div class="col-lg-8">
            <div class="card-glass p-4 h-100" style="border-radius: var(--border-radius-lg);">
                <h5 class="fw-bold text-primary mb-3" style="font-family: var(--font-heading);"><i class="bi bi-table me-2"></i><?php echo $reportTitle; ?></h5>
                
                <div class="table-responsive">
                    <?php if ($reportType === 'revenue'): ?>
                        <table class="table align-middle" style="font-family: var(--font-body);">
                            <thead>
                                <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                    <th>Date</th>
                                    <th>Orders Placed</th>
                                    <th>Cancelled</th>
                                    <th class="text-end">Revenue Made</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reportData as $row): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td><strong><?php echo date('M d, Y', strtotime($row['date'])); ?></strong></td>
                                        <td><?php echo $row['total_orders']; ?> orders</td>
                                        <td><span class="text-danger fw-bold"><?php echo $row['cancelled_orders']; ?></span></td>
                                        <td class="text-end text-success fw-bold">₹<?php echo number_format($row['revenue'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($reportType === 'food_sales'): ?>
                        <table class="table align-middle" style="font-family: var(--font-body);">
                            <thead>
                                <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                    <th>Food Item</th>
                                    <th>Category</th>
                                    <th>Quantity Sold</th>
                                    <th class="text-end">Total Revenue</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reportData as $row): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td><strong><?php echo sanitize($row['name']); ?></strong></td>
                                        <td><span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px;"><?php echo sanitize($row['category_name'] ? $row['category_name'] : 'N/A'); ?></span></td>
                                        <td><?php echo $row['qty_sold']; ?> servings</td>
                                        <td class="text-end text-primary fw-bold">₹<?php echo number_format($row['total_sales'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($reportType === 'waste'): ?>
                        <table class="table align-middle" style="font-family: var(--font-body);">
                            <thead>
                                <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                    <th>Food Item</th>
                                    <th>Prep Limit</th>
                                    <th>Sold Quantity</th>
                                    <th>Potential Waste</th>
                                    <th class="text-end">Waste Value (Loss)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reportData as $row): ?>
                                    <tr class="<?php echo $row['potential_waste'] > 10 ? 'table-warning-subtle' : ''; ?>" style="border-color: var(--border-glass) !important;">
                                        <td><strong><?php echo sanitize($row['name']); ?></strong></td>
                                        <td><?php echo $row['daily_limit']; ?></td>
                                        <td><?php echo $row['sold_qty']; ?></td>
                                        <td><span class="text-danger fw-bold"><?php echo $row['potential_waste']; ?></span></td>
                                        <td class="text-end text-danger fw-bold">₹<?php echo number_format($row['waste_value'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif ($reportType === 'customers'): ?>
                        <table class="table align-middle" style="font-family: var(--font-body);">
                            <thead>
                                <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary);">
                                    <th>User Role</th>
                                    <th>Total Orders</th>
                                    <th>Total Spending</th>
                                    <th class="text-end">Average Ticket size</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reportData as $row): ?>
                                    <tr style="border-color: var(--border-glass) !important;">
                                        <td><strong class="text-capitalize"><?php echo $row['role']; ?></strong></td>
                                        <td><?php echo $row['total_orders']; ?></td>
                                        <td class="fw-bold">₹<?php echo number_format($row['total_spend'], 2); ?></td>
                                        <td class="text-end text-primary fw-bold">₹<?php echo number_format($row['avg_ticket'], 2); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Sidebar Analytics Charts (Busy Hours / Queue Stats) -->
        <div class="col-lg-4 d-flex flex-column gap-4">
            <!-- Busy Hours bar chart -->
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg);">
                <h6 class="fw-bold text-primary mb-3" style="font-family: var(--font-heading);"><i class="bi bi-clock-fill me-2"></i>Peak Ordering Hours</h6>
                <div style="height: 180px; position: relative;">
                    <canvas id="busyHoursChart"></canvas>
                </div>
            </div>
            
            <!-- Order status pie chart -->
            <div class="card-glass p-4" style="border-radius: var(--border-radius-lg);">
                <h6 class="fw-bold text-primary mb-3" style="font-family: var(--font-heading);"><i class="bi bi-clipboard-check me-2"></i>Order Completion vs Cancel Rates</h6>
                <div style="height: 180px; position: relative;">
                    <canvas id="cancelRatesChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Busy hours chart
    const ctxHours = document.getElementById('busyHoursChart').getContext('2d');
    new Chart(ctxHours, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($busyChartHours); ?>,
            datasets: [{
                label: 'Orders Count',
                data: <?php echo json_encode($busyChartCounts); ?>,
                backgroundColor: '#6366f1',
                borderRadius: 5
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: 'rgba(148, 163, 184, 0.1)' } },
                x: { grid: { display: false } }
            }
        }
    });

    // 2. Cancellation Rates chart
    const ctxCancel = document.getElementById('cancelRatesChart').getContext('2d');
    new Chart(ctxCancel, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($statusLabels); ?>,
            datasets: [{
                data: <?php echo json_encode($statusCounts); ?>,
                backgroundColor: ['#4f46e5', '#10b981', '#f59e0b', '#0ea5e9', '#64748b', '#ef4444'],
                borderWidth: 0
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 10, padding: 8 } }
            }
        }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
