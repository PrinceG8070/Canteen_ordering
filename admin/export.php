<?php
/**
 * Admin Reports Exporter (PDF / Excel-CSV)
 * College Canteen Ordering & Management System
 */

require_once __DIR__ . '/../includes/auth_helper.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Restrict access to admin
if (!isLoggedIn() || !hasRole('admin')) {
    die("Unauthorized access.");
}

$exportType = $_GET['export_type'] ?? '';
$reportType = $_GET['report_type'] ?? 'revenue';
$dateRange = $_GET['date_range'] ?? 'weekly';

if ($exportType !== 'pdf' && $exportType !== 'csv') {
    die("Invalid export format.");
}

// 1. Fetch Report Datasets
$reportData = [];
try {
    if ($reportType === 'revenue') {
        $intervalStr = "DATE_SUB(CURDATE(), INTERVAL 6 DAY)";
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
    
    elseif ($reportType === 'transactions') {
        $searchQuery = trim($_GET['search'] ?? '');
        $typeFilter = trim($_GET['type'] ?? 'all');
        $dateRange = trim($_GET['date_range'] ?? 'all');
        $dateFrom = trim($_GET['date_from'] ?? '');
        $dateTo = trim($_GET['date_to'] ?? '');

        $whereClauses = ["(
            a.action LIKE :w1 
            OR a.action LIKE :w2 
            OR a.action LIKE :w3 
            OR a.action LIKE :w4 
            OR a.action LIKE :w5 
            OR a.action LIKE :w6 
            OR a.action LIKE :w7
        )"];

        $params = [
            ':w1' => '%wallet%',
            ':w2' => '%credit%',
            ':w3' => '%recharge%',
            ':w4' => '%refund%',
            ':w5' => '%adjusted%',
            ':w6' => '%Placed order%',
            ':w7' => '%Cancelled order%'
        ];

        if (!empty($searchQuery)) {
            $whereClauses[] = "(
                a.action LIKE :search1 
                OR u.name LIKE :search2 
                OR COALESCE(t.college_id, s.college_id, 'ADM001') LIKE :search3 
                OR a.ip_address LIKE :search4
            )";
            $params[':search1'] = '%' . $searchQuery . '%';
            $params[':search2'] = '%' . $searchQuery . '%';
            $params[':search3'] = '%' . $searchQuery . '%';
            $params[':search4'] = '%' . $searchQuery . '%';
        }

        if ($typeFilter !== 'all') {
            switch ($typeFilter) {
                case 'recharge':
                    $whereClauses[] = "(a.action LIKE '%recharge%' OR a.action LIKE '%credited%' OR (a.action LIKE '%adjusted%' AND a.action NOT LIKE '%-%'))";
                    break;
                case 'order':
                    $whereClauses[] = "(a.action LIKE '%Placed order%')";
                    break;
                case 'refund':
                    $whereClauses[] = "(a.action LIKE '%Refund%' OR a.action LIKE '%refund%')";
                    break;
                case 'adjustment':
                    $whereClauses[] = "(a.action LIKE '%adjusted%')";
                    break;
                case 'cancellation':
                    $whereClauses[] = "(a.action LIKE '%Cancelled%' OR a.action LIKE '%cancelled%')";
                    break;
            }
        }

        if ($dateRange === 'today') {
            $whereClauses[] = "DATE(a.created_at) = CURDATE()";
        } elseif ($dateRange === 'yesterday') {
            $whereClauses[] = "DATE(a.created_at) = DATE_SUB(CURDATE(), INTERVAL 1 DAY)";
        } elseif ($dateRange === '7days') {
            $whereClauses[] = "a.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
        } elseif ($dateRange === '30days') {
            $whereClauses[] = "a.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
        } elseif ($dateRange === 'custom') {
            if (!empty($dateFrom)) {
                $whereClauses[] = "DATE(a.created_at) >= :date_from";
                $params[':date_from'] = $dateFrom;
            }
            if (!empty($dateTo)) {
                $whereClauses[] = "DATE(a.created_at) <= :date_to";
                $params[':date_to'] = $dateTo;
            }
        }

        $whereSql = implode(' AND ', $whereClauses);

        $stmt = $pdo->prepare("
            SELECT a.id, a.created_at, a.action, a.ip_address,
                   u.name AS user_name, u.role AS user_role,
                   COALESCE(t.college_id, s.college_id, 'ADM001') AS college_id
            FROM audit_logs a
            LEFT JOIN users u ON a.user_id = u.user_id
            LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
            LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
            WHERE $whereSql
            ORDER BY a.created_at DESC
            LIMIT 1000
        ");
        $stmt->execute($params);
        $reportData = $stmt->fetchAll();
    }
} catch (PDOException $e) {
    die("Database error while compiling report data: " . $e->getMessage());
}

// 2. Process CSV (Excel) Export
if ($exportType === 'csv') {
    $filename = "canteen_report_" . $reportType . "_" . date('Ymd_His') . ".csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    if ($reportType === 'revenue') {
        fputcsv($output, ['Date', 'Total Orders Placed', 'Cancelled Orders', 'Revenue Made (INR)']);
        foreach ($reportData as $row) {
            fputcsv($output, [$row['date'], $row['total_orders'], $row['cancelled_orders'], number_format($row['revenue'], 2, '.', '')]);
        }
    } elseif ($reportType === 'food_sales') {
        fputcsv($output, ['Food Item', 'Category', 'Servings Sold', 'Total Sales (INR)']);
        foreach ($reportData as $row) {
            fputcsv($output, [$row['name'], $row['category_name'], $row['qty_sold'], number_format($row['total_sales'], 2, '.', '')]);
        }
    } elseif ($reportType === 'waste') {
        fputcsv($output, ['Food Item', 'Daily Preparation Limit', 'Servings Sold', 'Potential Waste', 'Waste Financial Value (INR)']);
        foreach ($reportData as $row) {
            fputcsv($output, [$row['name'], $row['daily_limit'], $row['sold_qty'], $row['potential_waste'], number_format($row['waste_value'], 2, '.', '')]);
        }
    } elseif ($reportType === 'customers') {
        fputcsv($output, ['User Role', 'Total Orders', 'Total Spend (INR)', 'Average Ticket Size (INR)']);
        foreach ($reportData as $row) {
            fputcsv($output, [$row['role'], $row['total_orders'], number_format($row['total_spend'], 2, '.', ''), number_format($row['avg_ticket'], 2, '.', '')]);
        }
    } elseif ($reportType === 'transactions') {
        fputcsv($output, ['Transaction ID', 'Date & Time', 'User / Account', 'College ID', 'Role', 'Action & Details', 'IP Address']);
        foreach ($reportData as $row) {
            fputcsv($output, [
                $row['id'],
                date('Y-m-d H:i:s', strtotime($row['created_at'])),
                $row['user_name'] ?: 'System',
                $row['college_id'] ?: 'N/A',
                ucfirst($row['user_role'] ?? 'N/A'),
                $row['action'],
                $row['ip_address'] ?? '127.0.0.1'
            ]);
        }
    }
    
    fclose($output);
    exit();
}

// 3. Process PDF (DomPDF) Export
if ($exportType === 'pdf') {
    $reportTitle = "Canteen Analysis Report: " . strtoupper($reportType) . " (" . strtoupper($dateRange) . ")";
    
    $html = '
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Report - ' . $reportType . '</title>
        <style>
            body { font-family: "Helvetica Neue", Helvetica, Arial, sans-serif; font-size: 12px; color: #333; line-height: 1.4; }
            .report-header { text-align: center; border-bottom: 2px solid #FF6B35; padding-bottom: 15px; margin-bottom: 20px; }
            .report-title { font-size: 18px; font-weight: bold; color: #FF6B35; }
            .report-meta { font-size: 11px; color: #6b7280; margin-top: 5px; }
            .report-table { width: 100%; border-collapse: collapse; margin-top: 15px; }
            .report-table th { background-color: #f3f4f6; color: #374151; font-weight: bold; padding: 7px; border: 1px solid #e5e7eb; text-align: left; font-size: 11px; }
            .report-table td { padding: 7px; border: 1px solid #e5e7eb; font-size: 11px; }
            .report-table tr:nth-child(even) { background-color: #f9fafb; }
            .text-right { text-align: right; }
            .footer { text-align: center; font-size: 10px; color: #9ca3af; margin-top: 40px; border-top: 1px solid #e5e7eb; padding-top: 15px; }
        </style>
    </head>
    <body>
        <div class="report-header">
            <span class="report-title">' . $reportTitle . '</span>
            <div class="report-meta">Generated on: ' . date('M d, Y h:i A') . ' | Exported by Canteen Administrator</div>
        </div>

        <table class="report-table">
            <thead>';
            
            if ($reportType === 'revenue') {
                $html .= '
                <tr>
                    <th>Report Date</th>
                    <th>Orders Placed</th>
                    <th>Cancelled Orders</th>
                    <th class="text-right">Revenue Made</th>
                </tr>';
            } elseif ($reportType === 'food_sales') {
                $html .= '
                <tr>
                    <th>Food Item Name</th>
                    <th>Category</th>
                    <th>Servings Sold</th>
                    <th class="text-right">Total Sales</th>
                </tr>';
            } elseif ($reportType === 'waste') {
                $html .= '
                <tr>
                    <th>Food Item Name</th>
                    <th>Prep limit</th>
                    <th>Sold Quantity</th>
                    <th>Unsold Quantity (Waste)</th>
                    <th class="text-right">Waste Financial Loss</th>
                </tr>';
            } elseif ($reportType === 'customers') {
                $html .= '
                <tr>
                    <th>User Role</th>
                    <th>Total Orders</th>
                    <th>Total Customer Spending</th>
                    <th class="text-right">Average Order size</th>
                </tr>';
            } elseif ($reportType === 'transactions') {
                $html .= '
                <tr>
                    <th style="width: 15%;">Date & Time</th>
                    <th style="width: 18%;">User Account</th>
                    <th style="width: 12%;">College ID</th>
                    <th style="width: 43%;">Action & Audit Details</th>
                    <th style="width: 12%;">IP Address</th>
                </tr>';
            }

            $html .= '
            </thead>
            <tbody>';

            foreach ($reportData as $row) {
                if ($reportType === 'revenue') {
                    $html .= '
                    <tr>
                        <td>' . date('M d, Y', strtotime($row['date'])) . '</td>
                        <td>' . $row['total_orders'] . '</td>
                        <td>' . $row['cancelled_orders'] . '</td>
                        <td class="text-right">₹' . number_format($row['revenue'], 2) . '</td>
                    </tr>';
                } elseif ($reportType === 'food_sales') {
                    $html .= '
                    <tr>
                        <td>' . htmlspecialchars($row['name']) . '</td>
                        <td>' . htmlspecialchars($row['category_name'] ? $row['category_name'] : 'N/A') . '</td>
                        <td>' . $row['qty_sold'] . '</td>
                        <td class="text-right">₹' . number_format($row['total_sales'], 2) . '</td>
                    </tr>';
                } elseif ($reportType === 'waste') {
                    $html .= '
                    <tr>
                        <td>' . htmlspecialchars($row['name']) . '</td>
                        <td>' . $row['daily_limit'] . '</td>
                        <td>' . $row['sold_qty'] . '</td>
                        <td>' . $row['potential_waste'] . '</td>
                        <td class="text-right" style="color: #dc2626;">₹' . number_format($row['waste_value'], 2) . '</td>
                    </tr>';
                } elseif ($reportType === 'customers') {
                    $html .= '
                    <tr>
                        <td style="text-transform: capitalize;">' . $row['role'] . '</td>
                        <td>' . $row['total_orders'] . '</td>
                        <td>₹' . number_format($row['total_spend'], 2) . '</td>
                        <td class="text-right">₹' . number_format($row['avg_ticket'], 2) . '</td>
                    </tr>';
                } elseif ($reportType === 'transactions') {
                    $html .= '
                    <tr>
                        <td>' . date('M d, Y h:i A', strtotime($row['created_at'])) . '</td>
                        <td><strong>' . htmlspecialchars($row['user_name'] ?: 'System') . '</strong> (' . htmlspecialchars(ucfirst($row['user_role'] ?? 'User')) . ')</td>
                        <td><code>' . htmlspecialchars($row['college_id'] ?: 'N/A') . '</code></td>
                        <td>' . htmlspecialchars($row['action']) . '</td>
                        <td><small>' . htmlspecialchars($row['ip_address'] ?? '127.0.0.1') . '</small></td>
                    </tr>';
                }
            }

            $html .= '
            </tbody>
        </table>

        <div class="footer">
            College Canteen Ordering & Management System - Confidential Report
        </div>
    </body>
    </html>';

    $options = new Options();
    $options->set('isHtml5ParserEnabled', true);
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    $dompdf->stream("canteen_report_" . $reportType . ".pdf", ["Attachment" => true]);
    exit();
}
