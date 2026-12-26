<?php
/**
 * Admin Wallet & Transaction Logs
 * College Canteen Ordering & Management System
 * Enhanced UI/UX with Bulk Target Groups (All Students/Teachers), Financial KPIs, Live Preview, Confirmation Modal, CSV/PDF Exports & Server-Side Filtering
 */

$pageTitle = "Wallets & Transaction Logs";
require_once __DIR__ . '/../includes/auth_helper.php';
// 0. Handle Sample Template Download
if (isset($_GET['download_template']) && $_GET['download_template'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="wallet_batch_template_' . date('Ymd') . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['student_id', 'amount', 'action', 'reason']);
    fputcsv($output, ['AIML24015', '150.00', 'add', 'Scholarship meal credit']);
    fputcsv($output, ['IT24002', '200.00', 'add', 'Campus festival top-up']);
    fputcsv($output, ['FAC101', '300.00', 'add', 'Faculty allowance']);
    fputcsv($output, ['AIML24015', '50.00', 'deduct', 'Event meal deduction']);
    fclose($output);
    exit;
}

// 0.1 Handle AJAX Batch File Parsing
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'parse_batch_file') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'CSRF Token validation failed.']);
        exit;
    }

    if (empty($_FILES['batch_file']['tmp_name']) || $_FILES['batch_file']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'message' => 'Please upload a valid CSV, PDF, DOC, or TXT file.']);
        exit;
    }

    $defaultAction = trim($_POST['default_action'] ?? 'add');
    if (!in_array($defaultAction, ['add', 'deduct'])) $defaultAction = 'add';
    $defaultReason = trim($_POST['default_reason'] ?? 'Bulk batch wallet update');
    if (empty($defaultReason)) $defaultReason = 'Bulk batch wallet update';

    $fileTmp = $_FILES['batch_file']['tmp_name'];
    $fileName = $_FILES['batch_file']['name'];
    $fileExt = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    $parsedRecords = [];

    // Parser for CSV and TXT
    if (in_array($fileExt, ['csv', 'txt'])) {
        if (($handle = fopen($fileTmp, "r")) !== FALSE) {
            $rowNum = 0;
            while (($data = fgetcsv($handle, 1000, ",")) !== FALSE) {
                $rowNum++;
                if (empty($data) || (count($data) === 1 && trim($data[0]) === '')) continue;
                
                // Skip Header
                if ($rowNum === 1 && (stripos($data[0], 'id') !== false || stripos($data[0], 'student') !== false || stripos($data[0], 'college') !== false || stripos($data[0], 'email') !== false)) {
                    continue;
                }
                
                if (count($data) === 1) {
                    $cols = preg_split('/[\t|;,]+/', trim($data[0]));
                } else {
                    $cols = $data;
                }
                
                $id = trim($cols[0] ?? '');
                $amt = abs((float)preg_replace('/[^0-9\.]/', '', $cols[1] ?? '0'));
                $act = strtolower(trim($cols[2] ?? $defaultAction));
                
                if (!in_array($act, ['add', 'deduct'])) {
                    if (!empty($cols[2]) && !is_numeric($cols[2])) {
                        $reason = trim($cols[2]);
                        $act = $defaultAction;
                    } else {
                        $act = $defaultAction;
                        $reason = trim($cols[3] ?? $defaultReason);
                    }
                } else {
                    $reason = trim($cols[3] ?? $defaultReason);
                }

                if ($id !== '') {
                    $parsedRecords[] = [
                        'identifier' => $id,
                        'amount' => $amt,
                        'action' => $act,
                        'reason' => !empty($reason) ? $reason : $defaultReason
                    ];
                }
            }
            fclose($handle);
        }
    } 
    // Parser for DOCX
    elseif ($fileExt === 'docx') {
        $zip = new ZipArchive();
        if ($zip->open($fileTmp) === TRUE) {
            $xmlContent = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xmlContent) {
                $xmlContent = str_replace('</w:p>', "\n", $xmlContent);
                $xmlContent = str_replace('</w:tr>', "\n", $xmlContent);
                $plainText = strip_tags($xmlContent);
                $lines = explode("\n", $plainText);
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    if (preg_match('/^([A-Za-z0-9_\-\.@]+)\s*[,;\t| ]\s*([0-9]+(?:\.[0-9]{1,2})?)(?:\s*[,;\t| ]\s*(.*))?$/', $line, $m)) {
                        $id = trim($m[1]);
                        if (stripos($id, 'student') !== false || stripos($id, 'id') !== false) continue;
                        $amt = (float)$m[2];
                        $note = trim($m[3] ?? $defaultReason);
                        $parsedRecords[] = [
                            'identifier' => $id,
                            'amount' => $amt,
                            'action' => $defaultAction,
                            'reason' => !empty($note) ? $note : $defaultReason
                        ];
                    }
                }
            }
        }
    } 
    // Parser for PDF / DOC / Other structured text
    else {
        $content = file_get_contents($fileTmp);
        if ($content) {
            preg_match_all('/([A-Za-z0-9_\-\.@]{3,30})\s*[,;\t|: ]\s*(?:₹|INR)?\s*([0-9]+(?:\.[0-9]{1,2})?)(?:\s*[,;\t| ]\s*([^\r\n]{2,60}))?/i', $content, $matches, PREG_SET_ORDER);
            foreach ($matches as $m) {
                $id = trim($m[1]);
                if (in_array(strtolower($id), ['student', 'student_id', 'college_id', 'amount', 'reason', 'balance'])) continue;
                $amt = (float)$m[2];
                $note = trim($m[3] ?? $defaultReason);
                $parsedRecords[] = [
                    'identifier' => $id,
                    'amount' => $amt,
                    'action' => $defaultAction,
                    'reason' => !empty($note) ? $note : $defaultReason
                ];
            }
        }
    }

    if (empty($parsedRecords)) {
        echo json_encode(['success' => false, 'message' => 'No valid student records or amounts could be found in the uploaded file. Please verify file format or download the sample template.']);
        exit;
    }

    // Index all active students and faculty from DB
    $stmtLookup = $pdo->query("
        SELECT u.user_id, u.name AS full_name, u.email, u.role, 
               COALESCE(s.college_id, t.college_id) AS college_id,
               COALESCE(s.wallet_balance, t.wallet_balance, 0.00) AS wallet_balance
        FROM users u
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        WHERE u.role IN ('STUDENT', 'TEACHER') AND u.status = 'active'
    ");
    $allIndexedUsers = $stmtLookup->fetchAll(PDO::FETCH_ASSOC);

    $indexByCollegeId = [];
    $indexByEmail = [];
    foreach ($allIndexedUsers as $usr) {
        if (!empty($usr['college_id'])) {
            $indexByCollegeId[strtoupper(trim($usr['college_id']))] = $usr;
        }
        if (!empty($usr['email'])) {
            $indexByEmail[strtolower(trim($usr['email']))] = $usr;
        }
    }

    $validatedRows = [];
    $totalValid = 0;
    $totalInvalid = 0;
    $totalDisbursed = 0.00;

    foreach ($parsedRecords as $rec) {
        $idKeyUpper = strtoupper($rec['identifier']);
        $idKeyLower = strtolower($rec['identifier']);
        
        $userMatch = $indexByCollegeId[$idKeyUpper] ?? ($indexByEmail[$idKeyLower] ?? null);
        
        $amt = (float)$rec['amount'];
        $act = in_array($rec['action'], ['add', 'deduct']) ? $rec['action'] : $defaultAction;
        $reason = !empty($rec['reason']) ? $rec['reason'] : $defaultReason;
        
        if (!$userMatch) {
            $totalInvalid++;
            $validatedRows[] = [
                'identifier' => $rec['identifier'],
                'found' => false,
                'user_id' => null,
                'full_name' => 'Account Not Found',
                'college_id' => $rec['identifier'],
                'role' => 'N/A',
                'current_balance' => 0.00,
                'amount' => $amt,
                'action' => $act,
                'projected_balance' => 0.00,
                'status' => 'user_not_found',
                'status_label' => 'User Not Found',
                'reason' => $reason
            ];
        } elseif ($amt <= 0) {
            $totalInvalid++;
            $validatedRows[] = [
                'identifier' => $rec['identifier'],
                'found' => true,
                'user_id' => $userMatch['user_id'],
                'full_name' => $userMatch['full_name'],
                'college_id' => $userMatch['college_id'],
                'role' => ucfirst(strtolower($userMatch['role'])),
                'current_balance' => (float)$userMatch['wallet_balance'],
                'amount' => $amt,
                'action' => $act,
                'projected_balance' => (float)$userMatch['wallet_balance'],
                'status' => 'invalid_amount',
                'status_label' => 'Invalid Amount',
                'reason' => $reason
            ];
        } else {
            $curBal = (float)$userMatch['wallet_balance'];
            $projBal = ($act === 'deduct') ? ($curBal - $amt) : ($curBal + $amt);
            
            if ($projBal < 0) {
                $totalInvalid++;
                $validatedRows[] = [
                    'identifier' => $rec['identifier'],
                    'found' => true,
                    'user_id' => $userMatch['user_id'],
                    'full_name' => $userMatch['full_name'],
                    'college_id' => $userMatch['college_id'],
                    'role' => ucfirst(strtolower($userMatch['role'])),
                    'current_balance' => $curBal,
                    'amount' => $amt,
                    'action' => $act,
                    'projected_balance' => $projBal,
                    'status' => 'insufficient_balance',
                    'status_label' => 'Insufficient Balance',
                    'reason' => $reason
                ];
            } else {
                $totalValid++;
                $totalDisbursed += $amt;
                $validatedRows[] = [
                    'identifier' => $rec['identifier'],
                    'found' => true,
                    'user_id' => $userMatch['user_id'],
                    'full_name' => $userMatch['full_name'],
                    'college_id' => $userMatch['college_id'],
                    'role' => ucfirst(strtolower($userMatch['role'])),
                    'current_balance' => $curBal,
                    'amount' => $amt,
                    'action' => $act,
                    'projected_balance' => $projBal,
                    'status' => 'valid',
                    'status_label' => 'Ready to Apply',
                    'reason' => $reason
                ];
            }
        }
    }

    echo json_encode([
        'success' => true,
        'filename' => $fileName,
        'summary' => [
            'total_records' => count($validatedRows),
            'valid_count' => $totalValid,
            'invalid_count' => $totalInvalid,
            'total_disbursed' => $totalDisbursed,
        ],
        'rows' => $validatedRows
    ]);
    exit;
}

// 0.2 Handle AJAX Batch Adjustment Execution
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'execute_batch_adjustment') {
    header('Content-Type: application/json');
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        echo json_encode(['success' => false, 'message' => 'CSRF Token validation failed.']);
        exit;
    }

    $rawItemsJson = $_POST['items'] ?? '[]';
    $items = json_decode($rawItemsJson, true);

    if (empty($items) || !is_array($items)) {
        echo json_encode(['success' => false, 'message' => 'No valid records provided to execute.']);
        exit;
    }

    try {
        $pdo->beginTransaction();

        $processedCount = 0;
        $totalAmount = 0.00;

        $stmtGetRole = $pdo->prepare("SELECT role, name FROM users WHERE user_id = ?");
        $stmtUpdStudent = $pdo->prepare("UPDATE students SET wallet_balance = wallet_balance + ? WHERE user_id = ?");
        $stmtUpdTeacher = $pdo->prepare("UPDATE teachers SET wallet_balance = wallet_balance + ? WHERE user_id = ?");
        $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'broadcast')");

        foreach ($items as $item) {
            $userId = (int)($item['user_id'] ?? 0);
            $amt = abs((float)($item['amount'] ?? 0));
            $act = ($item['action'] ?? 'add') === 'deduct' ? 'deduct' : 'add';
            $reason = trim($item['reason'] ?? 'Bulk batch adjustment');

            if ($userId <= 0 || $amt <= 0) continue;

            $delta = ($act === 'deduct') ? -$amt : $amt;

            $stmtGetRole->execute([$userId]);
            $uRow = $stmtGetRole->fetch();
            if (!$uRow) continue;

            $role = strtoupper($uRow['role']);
            if ($role === 'STUDENT') {
                $stmtLock = $pdo->prepare("SELECT wallet_balance, college_id FROM students WHERE user_id = ? FOR UPDATE");
                $stmtLock->execute([$userId]);
                $wRow = $stmtLock->fetch();
                if (!$wRow) continue;
                if ($delta < 0 && ((float)$wRow['wallet_balance'] + $delta) < 0) {
                    throw new Exception("Balance for student {$wRow['college_id']} cannot drop below ₹0.00.");
                }
                $stmtUpdStudent->execute([$delta, $userId]);
            } elseif ($role === 'TEACHER') {
                $stmtLock = $pdo->prepare("SELECT wallet_balance, college_id FROM teachers WHERE user_id = ? FOR UPDATE");
                $stmtLock->execute([$userId]);
                $wRow = $stmtLock->fetch();
                if (!$wRow) continue;
                if ($delta < 0 && ((float)$wRow['wallet_balance'] + $delta) < 0) {
                    throw new Exception("Balance for teacher {$wRow['college_id']} cannot drop below ₹0.00.");
                }
                $stmtUpdTeacher->execute([$delta, $userId]);
            } else {
                continue;
            }

            $newBal = (float)$wRow['wallet_balance'] + $delta;
            $notifTitle = ($delta > 0) ? "Credits Added to Wallet" : "Credits Debited from Wallet";
            $notifMsg = "Your wallet was updated via bulk batch import (" . ($delta > 0 ? "+₹" : "-₹") . number_format($amt, 2) . "). Reason: {$reason}. New Balance: ₹" . number_format($newBal, 2) . ".";
            $stmtNotify->execute([$userId, $notifTitle, $notifMsg]);

            $processedCount++;
            $totalAmount += $amt;
        }

        $batchFileName = sanitize($_POST['filename'] ?? 'uploaded file');
        $auditMsg = "Admin executed bulk batch adjustment for {$processedCount} accounts (Total: ₹" . number_format($totalAmount, 2) . ") via file [{$batchFileName}]";
        logAudit($pdo, $_SESSION['user_id'], $auditMsg);

        $pdo->commit();

        echo json_encode([
            'success' => true,
            'processed_count' => $processedCount,
            'total_amount' => $totalAmount,
            'message' => "Successfully adjusted {$processedCount} accounts with total amount ₹" . number_format($totalAmount, 2) . "."
        ]);
        exit;
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit;
    }
}

require_once __DIR__ . '/../includes/header.php';

$error = '';
$success = '';

// ==========================================
// 1. Process Manual Wallet Adjustment Action
// ==========================================
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Validate CSRF
    if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
        die("CSRF Token validation failed.");
    }

    if (isset($_POST['action']) && $_POST['action'] === 'adjust_wallet') {
        $rawTargetId = trim($_POST['user_id'] ?? '');
        $rawAmount = abs((float)($_POST['amount'] ?? 0.00));
        $adjType = trim($_POST['adj_type'] ?? 'add'); // 'add' or 'deduct'
        $amount = ($adjType === 'deduct') ? -$rawAmount : $rawAmount;
        $reason = trim($_POST['reason'] ?? 'Manual admin adjustment');

        if (empty($rawTargetId)) {
            $error = "Please select a valid user account or bulk target group.";
        } elseif ($rawAmount <= 0.00) {
            $error = "Adjustment amount must be greater than ₹0.00.";
        } elseif (empty($reason)) {
            $error = "A valid reason or reference note is required for financial adjustments.";
        } else {
            try {
                $pdo->beginTransaction();

                if ($rawTargetId === 'all_students' || $rawTargetId === 'all_teachers') {
                    // Bulk Adjustment for All Students or All Teachers
                    $isStudent = ($rawTargetId === 'all_students');
                    $walletTable = $isStudent ? 'students' : 'teachers';
                    $roleLabel = $isStudent ? 'Students' : 'Faculty/Teachers';

                    // Fetch all users in group with row lock
                    $stmtGroup = $pdo->prepare("
                        SELECT w.user_id, w.college_id, w.wallet_balance, u.name AS full_name 
                        FROM $walletTable w 
                        JOIN users u ON w.user_id = u.user_id 
                        FOR UPDATE
                    ");
                    $stmtGroup->execute();
                    $groupUsers = $stmtGroup->fetchAll();

                    if (empty($groupUsers)) {
                        throw new Exception("No active accounts found for {$roleLabel}.");
                    }

                    // Check if deducting, verify no negative balances
                    if ($amount < 0) {
                        foreach ($groupUsers as $gu) {
                            if (((float)$gu['wallet_balance'] + $amount) < 0) {
                                throw new Exception("Cannot perform bulk deduction: {$gu['full_name']} ({$gu['college_id']}) has only ₹" . number_format($gu['wallet_balance'], 2) . ". Balance cannot drop below ₹0.00.");
                            }
                        }
                    }

                    $stmtUpd = $pdo->prepare("UPDATE $walletTable SET wallet_balance = wallet_balance + ? WHERE user_id = ?");
                    $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'broadcast')");

                    $notifTitle = ($amount > 0) ? "Credits Added to Wallet" : "Credits Debited from Wallet";
                    $totalDisbursed = 0.00;

                    foreach ($groupUsers as $gu) {
                        $stmtUpd->execute([$amount, $gu['user_id']]);
                        $newBal = (float)$gu['wallet_balance'] + $amount;
                        $notifMsg = "Your wallet was updated by administrator (" . ($amount > 0 ? "+₹" : "-₹") . number_format($rawAmount, 2) . "). Reason: {$reason}. New Balance: ₹" . number_format($newBal, 2) . ".";
                        $stmtNotify->execute([$gu['user_id'], $notifTitle, $notifMsg]);
                        $totalDisbursed += $rawAmount;
                    }

                    // Log audit entry
                    $actionMsg = "Admin bulk adjusted wallet by " . ($amount >= 0 ? "+" : "-") . "₹" . number_format($rawAmount, 2) . " for All " . count($groupUsers) . " {$roleLabel} (Total: ₹" . number_format($totalDisbursed, 2) . ") (Reason: " . $reason . ")";
                    logAudit($pdo, $_SESSION['user_id'], $actionMsg);

                    $pdo->commit();
                    $success = "Successfully " . ($amount >= 0 ? "added ₹" : "deducted ₹") . number_format($rawAmount, 2) . " " . ($amount >= 0 ? "to" : "from") . " all " . count($groupUsers) . " {$roleLabel}. Total group amount: ₹" . number_format($totalDisbursed, 2) . ".";
                } else {
                    // Single User
                    $targetUserId = (int)$rawTargetId;
                    if ($targetUserId <= 0) {
                        throw new Exception("Please select a valid user account.");
                    }

                    // Get target user role first
                    $stmtRole = $pdo->prepare("SELECT role, name, email FROM users WHERE user_id = ?");
                    $stmtRole->execute([$targetUserId]);
                    $targetUserData = $stmtRole->fetch();
                    
                    if (!$targetUserData || strcasecmp($targetUserData['role'], 'admin') === 0) {
                        throw new Exception("Target user not found or is an administrator.");
                    }
                    
                    $targetRole = strtolower($targetUserData['role']);
                    $walletTable = ($targetRole === 'teacher') ? 'teachers' : 'students';
                    
                    // Fetch target user wallet details with row lock
                    $stmtUser = $pdo->prepare("
                        SELECT u.name AS full_name, w.college_id, w.wallet_balance 
                        FROM $walletTable w 
                        JOIN users u ON w.user_id = u.user_id 
                        WHERE w.user_id = ? 
                        FOR UPDATE
                    ");
                    $stmtUser->execute([$targetUserId]);
                    $targetUser = $stmtUser->fetch();
                    
                    if (!$targetUser) {
                        throw new Exception("Target user record not found in role profile table.");
                    }

                    $previousBalance = (float)$targetUser['wallet_balance'];
                    $newBalance = $previousBalance + $amount;
                    
                    if ($newBalance < 0) {
                        throw new Exception("Insufficient wallet balance. User balance cannot go below ₹0.00. Current Balance: ₹" . number_format($previousBalance, 2));
                    }

                    // Update user wallet balance in role sub-table
                    $stmtUpdate = $pdo->prepare("UPDATE $walletTable SET wallet_balance = ? WHERE user_id = ?");
                    $stmtUpdate->execute([$newBalance, $targetUserId]);

                    // Log audit trail
                    $actionMsg = "Admin adjusted wallet by " . ($amount >= 0 ? "+" : "-") . "₹" . number_format(abs($amount), 2) . " for user: " . $targetUser['college_id'] . " (Reason: " . $reason . ")";
                    logAudit($pdo, $_SESSION['user_id'], $actionMsg);

                    // Add system notification for target user
                    $notifTitle = ($amount > 0) ? "Credits Added to Wallet" : "Credits Debited from Wallet";
                    $notifMsg = "Your wallet balance was updated by administrator (" . ($amount > 0 ? "+₹" : "-₹") . number_format(abs($amount), 2) . "). Reason: {$reason}. Previous Balance: ₹" . number_format($previousBalance, 2) . ", New Balance: ₹" . number_format($newBalance, 2) . ".";
                    $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, type) VALUES (?, ?, ?, 'broadcast')");
                    $stmtNotify->execute([$targetUserId, $notifTitle, $notifMsg]);

                    $pdo->commit();
                    $success = "Wallet successfully updated for " . sanitize($targetUser['full_name']) . " (" . sanitize($targetUser['college_id']) . "). New Balance: ₹" . number_format($newBalance, 2);
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = $e->getMessage();
            }
        }
    }
}

// ==========================================
// 2. Compute Real-Time Financial Summary KPIs
// ==========================================
try {
    // 1. Total Wallet Balance (Students + Teachers)
    $stmtBal = $pdo->query("
        SELECT (SELECT COALESCE(SUM(wallet_balance),0) FROM students) + 
               (SELECT COALESCE(SUM(wallet_balance),0) FROM teachers) AS total_balance
    ");
    $kpiTotalBalance = (float)$stmtBal->fetchColumn();

    // 2. Today's Credits & Debits Calculation
    $todayDate = date('Y-m-d');
    $stmtTodayLogs = $pdo->prepare("
        SELECT action FROM audit_logs 
        WHERE DATE(created_at) = ? 
          AND (action LIKE '%wallet%' OR action LIKE '%credit%' OR action LIKE '%recharge%' OR action LIKE '%adjusted%' OR action LIKE '%refund%')
    ");
    $stmtTodayLogs->execute([$todayDate]);
    $todayAuditActions = $stmtTodayLogs->fetchAll(PDO::FETCH_COLUMN);

    $kpiTodayCredits = 0.00;
    $kpiTodayDebits = 0.00;

    foreach ($todayAuditActions as $act) {
        if (preg_match('/adjusted wallet by (\+|-)?₹?\s*([0-9,\.]+)/i', $act, $m)) {
            $sign = $m[1] ?? '+';
            $amt = (float)str_replace(',', '', $m[2]);
            if ($sign === '-' || strpos($act, 'by -') !== false || strpos($act, 'debited') !== false) {
                $kpiTodayDebits += abs($amt);
            } else {
                $kpiTodayCredits += abs($amt);
            }
        } elseif (preg_match('/recharged wallet with credits: ₹?\s*([0-9,\.]+)/i', $act, $m)) {
            $kpiTodayCredits += (float)str_replace(',', '', $m[1]);
        }
    }

    // Add today's completed wallet orders to today's debits
    $stmtTodayOrders = $pdo->prepare("
        SELECT COALESCE(SUM(total_price),0) FROM orders 
        WHERE payment_method = 'wallet' 
          AND payment_status = 'completed' 
          AND DATE(created_at) = ?
    ");
    $stmtTodayOrders->execute([$todayDate]);
    $kpiTodayDebits += (float)$stmtTodayOrders->fetchColumn();

    // 3. Total Transactions Count
    $stmtTotalCount = $pdo->query("
        SELECT COUNT(*) FROM audit_logs 
        WHERE action LIKE '%wallet%' 
           OR action LIKE '%credit%' 
           OR action LIKE '%recharge%' 
           OR action LIKE '%refund%' 
           OR action LIKE '%adjusted%'
           OR action LIKE '%Placed order%'
           OR action LIKE '%Cancelled order%'
    ");
    $kpiTotalTransactions = (int)$stmtTotalCount->fetchColumn();

} catch (PDOException $e) {
    $kpiTotalBalance = 0.00;
    $kpiTodayCredits = 0.00;
    $kpiTodayDebits = 0.00;
    $kpiTotalTransactions = 0;
}

// ==========================================
// 3. Fetch User Accounts & Group Counts
// ==========================================
try {
    // Group Stats
    $studentStats = $pdo->query("SELECT COUNT(*) AS total_count, COALESCE(SUM(wallet_balance),0) AS total_bal FROM students")->fetch();
    $studentCount = (int)($studentStats['total_count'] ?? 0);
    $studentTotalBal = (float)($studentStats['total_bal'] ?? 0.00);

    $teacherStats = $pdo->query("SELECT COUNT(*) AS total_count, COALESCE(SUM(wallet_balance),0) AS total_bal FROM teachers")->fetch();
    $teacherCount = (int)($teacherStats['total_count'] ?? 0);
    $teacherTotalBal = (float)($teacherStats['total_bal'] ?? 0.00);

    // Individual users
    $sqlUsers = "
        SELECT u.user_id AS id, LOWER(u.role) AS role,
               u.name AS full_name,
               COALESCE(t.college_id, s.college_id) AS college_id,
               COALESCE(t.wallet_balance, s.wallet_balance, 0.00) AS wallet_balance
        FROM users u
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        WHERE u.role IN ('student', 'teacher', 'STUDENT', 'TEACHER')
        ORDER BY u.role ASC, full_name ASC
    ";
    $stmtUsers = $pdo->query($sqlUsers);
    $allUsers = $stmtUsers->fetchAll();
} catch (PDOException $e) {
    die("Error fetching users: " . $e->getMessage());
}

// ==========================================
// 4. Server-Side Filtered & Paginated Logs
// ==========================================
$searchQuery = trim($_GET['search'] ?? '');
$typeFilter = trim($_GET['type'] ?? 'all');
$dateRange = trim($_GET['date_range'] ?? 'all');
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 15;
$offset = ($page - 1) * $perPage;

// Build Base WHERE Clause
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

// Search filter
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

// Type filter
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

// Date filter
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

// Count Total Matching Records
try {
    $countSql = "
        SELECT COUNT(*) 
        FROM audit_logs a
        LEFT JOIN users u ON a.user_id = u.user_id
        LEFT JOIN admins adm ON u.user_id = adm.user_id AND u.role = 'ADMIN'
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        WHERE $whereSql
    ";
    $stmtCount = $pdo->prepare($countSql);
    $stmtCount->execute($params);
    $totalFilteredRecords = (int)$stmtCount->fetchColumn();
    $totalPages = max(1, ceil($totalFilteredRecords / $perPage));
    if ($page > $totalPages) {
        $page = $totalPages;
        $offset = ($page - 1) * $perPage;
    }
} catch (PDOException $e) {
    $totalFilteredRecords = 0;
    $totalPages = 1;
}

// Fetch Paginated Logs
try {
    $dataSql = "
        SELECT a.*, 
               u.name AS user_name,
               u.role AS user_role,
               COALESCE(t.college_id, s.college_id, 'ADM001') AS college_id
        FROM audit_logs a
        LEFT JOIN users u ON a.user_id = u.user_id
        LEFT JOIN admins adm ON u.user_id = adm.user_id AND u.role = 'ADMIN'
        LEFT JOIN teachers t ON u.user_id = t.user_id AND u.role = 'TEACHER'
        LEFT JOIN students s ON u.user_id = s.user_id AND u.role = 'STUDENT'
        WHERE $whereSql
        ORDER BY a.created_at DESC
        LIMIT $perPage OFFSET $offset
    ";
    $stmtData = $pdo->prepare($dataSql);
    $stmtData->execute($params);
    $transactionLogs = $stmtData->fetchAll();
} catch (PDOException $e) {
    die("Error fetching transactions: " . $e->getMessage());
}

if (!function_exists('parseTransactionData')) {
    /**
     * Helper: Classify transaction type, extracted amount, sign, and badge metadata
     */
    function parseTransactionData($log) {
        $action = $log['action'];
        $type = 'ADJUSTMENT';
        $badgeClass = 'tx-badge-adjustment';
        $amountStr = '—';
        $amountClass = 'text-secondary';
        $operator = $log['college_id'] ?: ($log['user_name'] ?: 'System');
        $isDebit = false;
        $isCredit = false;

        if (stripos($action, 'recharged') !== false || stripos($action, 'credits added') !== false) {
            $type = 'RECHARGE';
            $badgeClass = 'tx-badge-recharge';
            $isCredit = true;
        } elseif (stripos($action, 'Placed order') !== false) {
            $type = 'ORDER';
            $badgeClass = 'tx-badge-order';
            $isDebit = true;
        } elseif (stripos($action, 'refund') !== false) {
            $type = 'REFUND';
            $badgeClass = 'tx-badge-refund';
            $isCredit = true;
        } elseif (stripos($action, 'cancelled') !== false) {
            $type = 'CANCELLATION';
            $badgeClass = 'tx-badge-cancel';
        } elseif (stripos($action, 'adjusted') !== false) {
            $type = 'ADJUSTMENT';
            $badgeClass = 'tx-badge-adjustment';
            if (strpos($action, '-₹') !== false || strpos($action, 'by -') !== false) {
                $isDebit = true;
            } else {
                $isCredit = true;
            }
        }

        // Parse amount if present
        if (preg_match('/(\+|-)?₹\s*([0-9,\.]+)/i', $action, $m)) {
            $sign = $m[1] ?: ($isDebit ? '-' : ($isCredit ? '+' : ''));
            $val = number_format((float)str_replace(',', '', $m[2]), 2);
            if ($sign === '-') {
                $amountStr = "−₹" . $val;
                $amountClass = "text-debit";
            } else {
                $amountStr = "+₹" . $val;
                $amountClass = "text-credit";
            }
        }

        // Extract target user if noted
        $targetUser = '';
        if (preg_match('/user:\s*([A-Z0-9_-]+)/i', $action, $m)) {
            $targetUser = $m[1];
        } elseif (!empty($log['college_id'])) {
            $targetUser = $log['college_id'];
        }

        return [
            'type' => $type,
            'badgeClass' => $badgeClass,
            'amountStr' => $amountStr,
            'amountClass' => $amountClass,
            'operator' => $operator,
            'targetUser' => $targetUser ?: 'General'
        ];
    }
}

// Build export query string with active filters
$exportQueryStr = http_build_query([
    'report_type' => 'transactions',
    'search' => $searchQuery,
    'type' => $typeFilter,
    'date_range' => $dateRange,
    'date_from' => $dateFrom,
    'date_to' => $dateTo
]);
?>

<?php require_once __DIR__ . '/../includes/navbar.php'; ?>

<div class="container yg-container my-4">
    <!-- Header Section with Export Tools -->
    <div class="admin-header-row mb-4">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge" style="background: linear-gradient(135deg, #FF6B35, #E65A28); color: #fff; font-size: 11px; font-weight: 700; letter-spacing: 0.5px; padding: 4px 8px; border-radius: 6px;">FINANCIAL CONTROL</span>
                <h2 class="text-primary mb-0" style="font-family: var(--font-heading); font-size: clamp(1.4rem, 3vw, 1.9rem);">Wallet & Transaction Logs</h2>
            </div>
            <p class="text-secondary small mb-0" style="font-family: var(--font-body);">Real-time audit trail of campus balances, bulk disbursements, and order payments.</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <!-- Export CSV Button -->
            <a href="export.php?export_type=csv&<?php echo $exportQueryStr; ?>" class="btn btn-sm btn-outline-success d-inline-flex align-items-center gap-1.5" style="border-radius: 8px; font-size: 13px; height: 38px; padding: 0 14px; font-weight: 600;">
                <i class="bi bi-file-earmark-spreadsheet-fill text-success"></i> Export CSV
            </a>
            <!-- Export PDF Button -->
            <a href="export.php?export_type=pdf&<?php echo $exportQueryStr; ?>" target="_blank" class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1.5" style="border-radius: 8px; font-size: 13px; height: 38px; padding: 0 14px; font-weight: 600;">
                <i class="bi bi-file-earmark-pdf-fill text-danger"></i> Export PDF
            </a>
            <!-- Manage Users Shortcut -->
            <a href="users.php" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1.5" style="border-radius: 8px; font-size: 13px; height: 38px; padding: 0 14px;">
                <i class="bi bi-people-fill"></i> Users
            </a>
            <!-- Financial Reports Shortcut -->
            <a href="reports.php" class="btn btn-sm yg-btn-primary d-inline-flex align-items-center gap-1.5" style="border-radius: 8px; font-size: 13px; height: 38px; padding: 0 14px;">
                <i class="bi bi-bar-chart-fill"></i> Reports
            </a>
        </div>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2" role="alert" style="border-radius: 10px;">
            <i class="bi bi-exclamation-triangle-fill fs-5"></i>
            <div><strong>Operation Failed:</strong> <?php echo sanitize($error); ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($success): ?>
        <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2" role="alert" style="border-radius: 10px;">
            <i class="bi bi-check-circle-fill fs-5"></i>
            <div><strong>Success:</strong> <?php echo sanitize($success); ?></div>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- PHASE 3: Wallet Summary KPI Cards -->
    <div class="row g-3 mb-4">
        <!-- 1. Total Wallet Balance -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-glass p-3 h-100" style="border-radius: var(--border-radius-lg); border-left: 4px solid #10B981;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-secondary small fw-bold text-uppercase" style="letter-spacing: 0.5px; font-size: 11px;">Total Wallet Balance</div>
                        <div class="h3 fw-bold text-primary mt-1 mb-0" style="font-family: var(--font-heading);">
                            ₹<?php echo number_format($kpiTotalBalance, 2); ?>
                        </div>
                    </div>
                    <div class="p-2 rounded-circle" style="background: rgba(16, 185, 129, 0.15); color: #10B981;">
                        <i class="bi bi-wallet2 fs-4"></i>
                    </div>
                </div>
                <div class="text-muted small mt-2 d-flex align-items-center gap-1" style="font-size: 11.5px;">
                    <i class="bi bi-people"></i> Across active students & faculty
                </div>
            </div>
        </div>

        <!-- 2. Today's Credits -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-glass p-3 h-100" style="border-radius: var(--border-radius-lg); border-left: 4px solid #F59E0B;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-secondary small fw-bold text-uppercase" style="letter-spacing: 0.5px; font-size: 11px;">Today's Credits</div>
                        <div class="h3 fw-bold text-success mt-1 mb-0" style="font-family: var(--font-heading);">
                            +₹<?php echo number_format($kpiTodayCredits, 2); ?>
                        </div>
                    </div>
                    <div class="p-2 rounded-circle" style="background: rgba(245, 158, 11, 0.15); color: #F59E0B;">
                        <i class="bi bi-arrow-up-right-circle-fill fs-4"></i>
                    </div>
                </div>
                <div class="text-muted small mt-2 d-flex align-items-center gap-1" style="font-size: 11.5px;">
                    <i class="bi bi-calendar-event"></i> Top-ups & admin additions today
                </div>
            </div>
        </div>

        <!-- 3. Today's Debits -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-glass p-3 h-100" style="border-radius: var(--border-radius-lg); border-left: 4px solid #EF4444;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-secondary small fw-bold text-uppercase" style="letter-spacing: 0.5px; font-size: 11px;">Today's Debits</div>
                        <div class="h3 fw-bold text-danger mt-1 mb-0" style="font-family: var(--font-heading);">
                            −₹<?php echo number_format($kpiTodayDebits, 2); ?>
                        </div>
                    </div>
                    <div class="p-2 rounded-circle" style="background: rgba(239, 68, 68, 0.15); color: #EF4444;">
                        <i class="bi bi-arrow-down-left-circle-fill fs-4"></i>
                    </div>
                </div>
                <div class="text-muted small mt-2 d-flex align-items-center gap-1" style="font-size: 11.5px;">
                    <i class="bi bi-bag-check"></i> Wallet orders & deductions today
                </div>
            </div>
        </div>

        <!-- 4. Total Transactions -->
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card-glass p-3 h-100" style="border-radius: var(--border-radius-lg); border-left: 4px solid #3B82F6;">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-secondary small fw-bold text-uppercase" style="letter-spacing: 0.5px; font-size: 11px;">Total Transactions</div>
                        <div class="h3 fw-bold text-primary mt-1 mb-0" style="font-family: var(--font-heading);">
                            <?php echo number_format($kpiTotalTransactions); ?>
                        </div>
                    </div>
                    <div class="p-2 rounded-circle" style="background: rgba(59, 130, 246, 0.15); color: #3B82F6;">
                        <i class="bi bi-receipt-cutoff fs-4"></i>
                    </div>
                </div>
                <div class="text-muted small mt-2 d-flex align-items-center gap-1" style="font-size: 11.5px;">
                    <i class="bi bi-shield-check"></i> Verified immutable audit entries
                </div>
            </div>
        </div>
    </div>

    <!-- MAIN TWO-COLUMN LAYOUT -->
    <div class="row g-4">
        <!-- LEFT: Manual & Bulk Wallet Adjustment Panel -->
        <div class="col-12 col-lg-4">
            <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg); position: sticky; top: 90px;">
                <div class="d-flex align-items-center gap-2 mb-3 pb-2 border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                    <i class="bi bi-wallet2 text-warning fs-5"></i>
                    <h5 class="fw-bold text-primary mb-0" style="font-family: var(--font-heading); font-size: 1.15rem;">Wallet Adjustment & Top-Up</h5>
                </div>

                <!-- Mode Switcher: Manual Add/Deduct vs Bulk File Upload -->
                <div class="d-flex p-1 mb-3" style="background: rgba(255,255,255,0.06); border-radius: 10px; border: 1px solid rgba(255,255,255,0.12);">
                    <button type="button" class="btn btn-sm flex-fill active" id="tabBtnManual" onclick="switchAdjTab('manual')" style="border-radius: 8px; font-weight: 700; font-size: 12.5px; padding: 7px 10px; transition: all 0.2s;">
                        <i class="bi bi-pencil-square me-1 text-warning"></i> Manual Add / Deduct
                    </button>
                    <button type="button" class="btn btn-sm flex-fill text-secondary" id="tabBtnFile" onclick="switchAdjTab('file')" style="border-radius: 8px; font-weight: 700; font-size: 12.5px; padding: 7px 10px; transition: all 0.2s;">
                        <i class="bi bi-file-earmark-arrow-up-fill me-1 text-info"></i> Upload File (CSV/PDF/DOC)
                    </button>
                </div>
                
                <!-- 1. MANUAL FORM VIEW -->
                <div id="tabManualView">
                    <form id="walletAdjustmentForm" action="transactions.php" method="POST" style="font-family: var(--font-body);">
                        <input type="hidden" name="csrf_token" value="<?php echo getCSRFToken(); ?>">
                        <input type="hidden" name="action" value="adjust_wallet">

                        <!-- Target Selection: Bulk Groups & Individual Accounts -->
                        <div class="mb-3">
                            <label for="user_id" class="form-label text-secondary small fw-bold">Target Account or Group <span class="text-danger">*</span></label>
                            <select class="yg-input form-glass-input w-100" id="user_id" name="user_id" required onchange="onUserSelected()" style="border-radius: 8px; padding: 10px 14px; font-size: 13.5px;">
                                <option value="" data-type="none" data-balance="0" data-name="" data-cid="" data-role="">-- Choose Account or Group --</option>
                                
                                <!-- Bulk Groups -->
                                <optgroup label="🌟 Bulk Target Groups">
                                    <option value="all_students" 
                                            data-type="bulk" 
                                            data-group="students" 
                                            data-count="<?php echo $studentCount; ?>" 
                                            data-balance="<?php echo $studentTotalBal; ?>" 
                                            data-name="All Active Students" 
                                            data-cid="GROUP_STUDENTS" 
                                            data-role="Student Group">
                                        🎓 All Active Students (<?php echo $studentCount; ?> Students Enrolled)
                                    </option>
                                    <option value="all_teachers" 
                                            data-type="bulk" 
                                            data-group="teachers" 
                                            data-count="<?php echo $teacherCount; ?>" 
                                            data-balance="<?php echo $teacherTotalBal; ?>" 
                                            data-name="All Active Faculty/Teachers" 
                                            data-cid="GROUP_FACULTY" 
                                            data-role="Faculty Group">
                                        👨‍🏫 All Active Faculty/Teachers (<?php echo $teacherCount; ?> Teachers Enrolled)
                                    </option>
                                </optgroup>

                                <!-- Individual Users -->
                                <optgroup label="👤 Individual User Accounts">
                                    <?php foreach ($allUsers as $u): ?>
                                        <option value="<?php echo $u['id']; ?>" 
                                                data-type="single"
                                                data-balance="<?php echo (float)$u['wallet_balance']; ?>"
                                                data-name="<?php echo sanitize($u['full_name']); ?>"
                                                data-cid="<?php echo sanitize($u['college_id']); ?>"
                                                data-role="<?php echo ucfirst($u['role']); ?>">
                                            [<?php echo ucfirst($u['role']); ?>] <?php echo sanitize($u['full_name']); ?> (<?php echo sanitize($u['college_id']); ?>) — ₹<?php echo number_format($u['wallet_balance'], 2); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>

                        <!-- Adjustment Type Toggle -->
                        <div class="mb-3">
                            <label class="form-label text-secondary small fw-bold mb-2">Adjustment Action <span class="text-danger">*</span></label>
                            <div class="tx-type-toggle-group d-flex gap-2">
                                <label class="tx-toggle-btn tx-toggle-add flex-fill text-center active" id="lblAdd">
                                    <input type="radio" name="adj_type" value="add" checked onchange="updateLivePreview()" style="display:none;">
                                    <i class="bi bi-plus-circle me-1"></i> Add Money
                                </label>
                                <label class="tx-toggle-btn tx-toggle-deduct flex-fill text-center" id="lblDeduct">
                                    <input type="radio" name="adj_type" value="deduct" onchange="updateLivePreview()" style="display:none;">
                                    <i class="bi bi-dash-circle me-1"></i> Deduct Money
                                </label>
                            </div>
                        </div>

                        <!-- Amount Input -->
                        <div class="mb-3">
                            <label for="amount" class="form-label text-secondary small fw-bold">
                                <span id="lblAmountTitle">Amount (₹)</span> <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text bg-transparent text-secondary border-end-0" style="border-color: var(--border-glass); border-radius: 8px 0 0 8px; font-weight: 600;">₹</span>
                                <input type="number" step="0.01" min="0.01" class="yg-input form-glass-input" id="amount" name="amount" required placeholder="100.00" oninput="updateLivePreview()" style="border-radius: 0 8px 8px 0; font-size: 15px; font-weight: 600;">
                            </div>
                            <span class="small text-muted mt-1 d-block" id="amountHint" style="font-size: 11px;">Enter amount per person.</span>
                        </div>

                        <!-- Reason / Reference Note -->
                        <div class="mb-3">
                            <label for="reason" class="form-label text-secondary small fw-bold">Reason / Audit Note <span class="text-danger">*</span></label>
                            <input type="text" class="yg-input form-glass-input" id="reason" name="reason" required placeholder="e.g. Festival bonus, Cash counter top-up" style="border-radius: 8px; font-size: 13.5px;">
                        </div>

                        <!-- Live Calculation Preview Box -->
                        <div class="p-3 mb-3" style="background: rgba(255,255,255,0.03); border: 1px dashed rgba(255,255,255,0.15); border-radius: 10px;">
                            <div class="d-flex justify-content-between text-secondary small mb-1">
                                <span id="prevBalLabel">Current Balance:</span>
                                <strong class="text-primary font-monospace" id="previewCurrentBal">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between text-secondary small mb-1">
                                <span id="prevAdjLabel">Adjustment:</span>
                                <strong class="font-monospace" id="previewAdjVal">+₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between text-secondary small mb-2" id="previewTotalDisbRow" style="display: none;">
                                <span>Total Disbursement:</span>
                                <strong class="font-monospace text-warning" id="previewTotalDisb">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="border-color: rgba(255,255,255,0.1) !important;">
                                <span class="fw-bold text-primary small" id="prevNewBalLabel">Projected Balance:</span>
                                <span class="fw-bold font-monospace fs-6" id="previewNewBal" style="color: #10B981;">₹0.00</span>
                            </div>
                            <div id="previewWarning" class="alert alert-danger p-2 mt-2 mb-0 small text-center" style="display: none; font-size: 12px;">
                                <i class="bi bi-exclamation-triangle-fill me-1"></i> Balance cannot go below ₹0.00
                            </div>
                        </div>

                        <button type="button" id="btnOpenConfirm" class="yg-btn yg-btn-primary w-100 py-2.5 d-flex align-items-center justify-content-center gap-2" onclick="handlePreSubmit()" style="min-height: 44px; font-weight: 600;">
                            <i class="bi bi-shield-lock-fill"></i> Apply Adjustment
                        </button>
                    </form>
                </div>

                <!-- 2. FILE UPLOAD VIEW -->
                <div id="tabFileView" style="display: none; font-family: var(--font-body);">
                    <form id="batchUploadForm" onsubmit="event.preventDefault(); uploadAndParseFile();">
                        <div class="mb-3">
                            <label class="form-label text-secondary small fw-bold">Select File with Students & Amounts <span class="text-danger">*</span></label>
                            
                            <!-- Drag & Drop Zone -->
                            <div class="upload-dropzone mb-2" id="uploadDropzone" onclick="document.getElementById('batchFileInput').click()">
                                <input type="file" id="batchFileInput" accept=".csv,.pdf,.doc,.docx,.txt" style="display: none;" onchange="handleFileSelected(this.files)">
                                <div id="dropzonePrompt">
                                    <i class="bi bi-cloud-arrow-up-fill fs-2 text-warning mb-2 d-block"></i>
                                    <div class="fw-bold text-primary small">Drop file here or click to browse</div>
                                    <div class="text-secondary small mt-1" style="font-size: 11px;">Supports CSV, PDF, DOCX, DOC, TXT (Max: 5MB)</div>
                                </div>
                                <div id="dropzoneSelected" style="display: none;">
                                    <div class="batch-file-badge mb-2">
                                        <i class="bi bi-file-earmark-check-fill fs-5"></i>
                                        <span id="selectedFileName" class="text-truncate" style="max-width: 180px;">filename.csv</span>
                                        <button type="button" class="btn-close btn-close-white ms-1" style="font-size: 10px;" onclick="event.stopPropagation(); clearSelectedFile();"></button>
                                    </div>
                                    <div class="text-success small fw-semibold" id="selectedFileSize" style="font-size: 11px;">0 KB</div>
                                </div>
                            </div>
                        </div>

                        <!-- Default Action -->
                        <div class="mb-3">
                            <label class="form-label text-secondary small fw-bold mb-2">Default Action (if not in file)</label>
                            <div class="tx-type-toggle-group d-flex gap-2">
                                <label class="tx-toggle-btn tx-toggle-add flex-fill text-center active" id="lblFileAdd">
                                    <input type="radio" name="file_default_action" value="add" checked style="display:none;">
                                    <i class="bi bi-plus-circle me-1"></i> Add Money
                                </label>
                                <label class="tx-toggle-btn tx-toggle-deduct flex-fill text-center" id="lblFileDeduct">
                                    <input type="radio" name="file_default_action" value="deduct" style="display:none;">
                                    <i class="bi bi-dash-circle me-1"></i> Deduct Money
                                </label>
                            </div>
                        </div>

                        <!-- Default Reason -->
                        <div class="mb-3">
                            <label for="fileDefaultReason" class="form-label text-secondary small fw-bold">Default Note / Reason</label>
                            <input type="text" class="yg-input form-glass-input" id="fileDefaultReason" placeholder="e.g. Scholarship disburse, Fest credits" style="border-radius: 8px; font-size: 13.5px;" value="Bulk batch wallet update">
                        </div>

                        <!-- 1-Click Sample CSV Template Download -->
                        <a href="transactions.php?download_template=csv" class="btn btn-sm btn-outline-secondary w-100 d-inline-flex align-items-center justify-content-center gap-1.5 mb-3" style="border-radius: 8px; font-size: 12px; height: 36px;">
                            <i class="bi bi-download text-warning"></i> Download Sample CSV Template
                        </a>

                        <!-- Parse Button -->
                        <button type="button" id="btnParseFile" class="yg-btn yg-btn-primary w-100 py-2.5 d-flex align-items-center justify-content-center gap-2" onclick="uploadAndParseFile()" style="min-height: 44px; font-weight: 600;">
                            <i class="bi bi-search"></i> Parse & Review Batch File
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- RIGHT: Transaction Logs & Filter Toolbar -->
        <div class="col-12 col-lg-8">
            <div class="card-glass p-3 p-md-4" style="border-radius: var(--border-radius-lg); min-height: 520px;">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom flex-wrap gap-2" style="border-color: rgba(255,255,255,0.08) !important;">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-clock-history text-primary fs-5"></i>
                        <h5 class="fw-bold text-primary mb-0" style="font-family: var(--font-heading); font-size: 1.15rem;">Transaction Audit Trail</h5>
                    </div>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 6px; font-size: 11.5px;">
                        <?php echo number_format($totalFilteredRecords); ?> entries found
                    </span>
                </div>

                <!-- PHASE 6: Search and Filters Toolbar -->
                <form action="transactions.php" method="GET" class="mb-3" id="filterForm">
                    <div class="row g-2 align-items-center">
                        <!-- Search Bar -->
                        <div class="col-12 col-md-4">
                            <div class="position-relative d-flex align-items-center">
                                <i class="bi bi-search position-absolute text-secondary" style="left: 14px; pointer-events: none; font-size: 14px; z-index: 2;"></i>
                                <input type="text" name="search" class="yg-input form-glass-input w-100" placeholder="Search user, CID, or action..." value="<?php echo sanitize($searchQuery); ?>" style="padding-left: 38px; height: 40px; border-radius: 8px; font-size: 13.5px;">
                            </div>
                        </div>

                        <!-- Transaction Type Filter -->
                        <div class="col-6 col-md-3">
                            <select name="type" class="yg-input form-glass-input form-select" onchange="document.getElementById('filterForm').submit()" style="border-radius: 8px; font-size: 13px; height: 40px; padding: 0 12px;">
                                <option value="all" <?php echo $typeFilter === 'all' ? 'selected' : ''; ?>>All Types</option>
                                <option value="recharge" <?php echo $typeFilter === 'recharge' ? 'selected' : ''; ?>>Recharge / Top-up</option>
                                <option value="order" <?php echo $typeFilter === 'order' ? 'selected' : ''; ?>>Order Payments</option>
                                <option value="refund" <?php echo $typeFilter === 'refund' ? 'selected' : ''; ?>>Refunds</option>
                                <option value="adjustment" <?php echo $typeFilter === 'adjustment' ? 'selected' : ''; ?>>Adjustments</option>
                                <option value="cancellation" <?php echo $typeFilter === 'cancellation' ? 'selected' : ''; ?>>Cancellations</option>
                            </select>
                        </div>

                        <!-- Date Range Preset Filter -->
                        <div class="col-6 col-md-3">
                            <select name="date_range" id="dateRangeSelect" class="yg-input form-glass-input form-select" onchange="onDateRangeChanged()" style="border-radius: 8px; font-size: 13px; height: 40px; padding: 0 12px;">
                                <option value="all" <?php echo $dateRange === 'all' ? 'selected' : ''; ?>>All Time</option>
                                <option value="today" <?php echo $dateRange === 'today' ? 'selected' : ''; ?>>Today</option>
                                <option value="yesterday" <?php echo $dateRange === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                                <option value="7days" <?php echo $dateRange === '7days' ? 'selected' : ''; ?>>Last 7 Days</option>
                                <option value="30days" <?php echo $dateRange === '30days' ? 'selected' : ''; ?>>Last 30 Days</option>
                                <option value="custom" <?php echo $dateRange === 'custom' ? 'selected' : ''; ?>>Custom Range...</option>
                            </select>
                        </div>

                        <!-- Filter / Reset Buttons -->
                        <div class="col-12 col-md-2 d-flex gap-2 align-items-center">
                            <button type="submit" class="yg-btn yg-btn-primary d-flex align-items-center justify-content-center" title="Apply Filter" style="border-radius: 8px; height: 40px; width: 40px; flex: 0 0 40px; padding: 0;">
                                <i class="bi bi-funnel-fill"></i>
                            </button>
                            <?php if (!empty($searchQuery) || $typeFilter !== 'all' || $dateRange !== 'all'): ?>
                                <a href="transactions.php" class="btn btn-outline-secondary d-flex align-items-center justify-content-center" title="Reset Filters" style="border-radius: 8px; height: 40px; width: 40px; flex: 0 0 40px; padding: 0;">
                                    <i class="bi bi-x-lg"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Custom Date Inputs (Displayed when custom selected) -->
                    <div class="row g-2 mt-2 align-items-end" id="customDateRow" style="<?php echo $dateRange === 'custom' ? '' : 'display: none;'; ?>">
                        <div class="col-6 col-md-4">
                            <label class="small text-secondary fw-bold mb-1" style="font-size: 11px;">From Date</label>
                            <input type="date" name="date_from" class="yg-input form-glass-input" value="<?php echo sanitize($dateFrom); ?>" style="border-radius: 8px; font-size: 13px; height: 40px;">
                        </div>
                        <div class="col-6 col-md-4">
                            <label class="small text-secondary fw-bold mb-1" style="font-size: 11px;">To Date</label>
                            <input type="date" name="date_to" class="yg-input form-glass-input" value="<?php echo sanitize($dateTo); ?>" style="border-radius: 8px; font-size: 13px; height: 40px;">
                        </div>
                        <div class="col-12 col-md-4 d-flex align-items-end">
                            <button type="submit" class="yg-btn yg-btn-primary w-100" style="border-radius: 8px; height: 40px;">Apply Date Range</button>
                        </div>
                    </div>
                </form>

                <!-- PHASE 4 & 5: Enhanced Transaction Table (Desktop Screens >= 992px) -->
                <div class="desktop-table-view table-responsive">
                    <table class="table align-middle" style="font-family: var(--font-body); font-size: 13px;">
                        <thead>
                            <tr style="font-family: var(--font-heading); font-weight: 700; color: var(--text-primary); border-bottom: 2px solid rgba(255,255,255,0.08);">
                                <th style="min-width: 130px;">Date & Time</th>
                                <th style="min-width: 140px;">Account / User</th>
                                <th style="min-width: 100px;">Type</th>
                                <th style="min-width: 110px;" class="text-end">Amount</th>
                                <th>Action & Audit Detail</th>
                                <th style="min-width: 80px;" class="text-center">Details</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($transactionLogs) === 0): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-5">
                                        <div class="d-flex flex-column align-items-center justify-content-center">
                                            <i class="bi bi-inbox text-secondary fs-1 mb-2"></i>
                                            <span class="fw-bold text-primary">No transactions found.</span>
                                            <span class="small text-muted">Try clearing your search query or relaxing your filter parameters.</span>
                                            <?php if (!empty($searchQuery) || $typeFilter !== 'all' || $dateRange !== 'all'): ?>
                                                <a href="transactions.php" class="btn btn-sm btn-outline-primary mt-3" style="border-radius: 8px;">
                                                    <i class="bi bi-arrow-counterclockwise"></i> Reset All Filters
                                                </a>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($transactionLogs as $log): 
                                    $parsed = parseTransactionData($log);
                                ?>
                                    <tr class="tx-table-row" style="border-color: var(--border-glass) !important;">
                                        <!-- Date & Time -->
                                        <td class="text-secondary" style="white-space: nowrap;">
                                            <div class="fw-semibold text-primary"><?php echo date('M d, Y', strtotime($log['created_at'])); ?></div>
                                            <div class="small text-muted font-monospace" style="font-size: 11px;"><?php echo date('h:i:s A', strtotime($log['created_at'])); ?></div>
                                        </td>

                                        <!-- Target Account / User -->
                                        <td>
                                            <div class="fw-bold text-primary"><?php echo sanitize($log['user_name'] ?: 'System'); ?></div>
                                            <div class="d-flex align-items-center gap-1 mt-0.5">
                                                <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 4px; font-size: 10.5px;"><?php echo sanitize($log['college_id']); ?></span>
                                                <?php if (!empty($log['user_role'])): ?>
                                                    <span class="badge" style="background: <?php echo strtolower($log['user_role']) === 'teacher' ? 'rgba(37,99,235,0.15); color: #3B82F6;' : 'rgba(245,158,11,0.15); color: #F59E0B;'; ?> border-radius: 4px; font-size: 10px;">
                                                        <?php echo ucfirst($log['user_role']); ?>
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </td>

                                        <!-- Type Badge -->
                                        <td>
                                            <span class="tx-badge <?php echo $parsed['badgeClass']; ?>">
                                                <?php echo $parsed['type']; ?>
                                            </span>
                                        </td>

                                        <!-- Prominent Amount -->
                                        <td class="text-end font-monospace fw-bold <?php echo $parsed['amountClass']; ?>" style="font-size: 14px;">
                                            <?php echo $parsed['amountStr']; ?>
                                        </td>

                                        <!-- Description & Note -->
                                        <td>
                                            <div class="text-primary fw-medium" style="max-width: 320px; word-break: break-word;">
                                                <?php echo sanitize($log['action']); ?>
                                            </div>
                                            <div class="small text-muted font-monospace" style="font-size: 10.5px;">
                                                IP: <?php echo sanitize($log['ip_address'] ?? '127.0.0.1'); ?>
                                            </div>
                                        </td>

                                        <!-- Actions (View Details) -->
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-1 px-2" 
                                                    style="border-radius: 6px; font-size: 11.5px;"
                                                    onclick="showTxDetails(<?php echo htmlspecialchars(json_encode([
                                                        'id' => $log['id'],
                                                        'date' => date('M d, Y h:i:s A', strtotime($log['created_at'])),
                                                        'user' => $log['user_name'] ?: 'System',
                                                        'cid' => $log['college_id'],
                                                        'role' => ucfirst($log['user_role'] ?? 'User'),
                                                        'type' => $parsed['type'],
                                                        'badgeClass' => $parsed['badgeClass'],
                                                        'amount' => $parsed['amountStr'],
                                                        'amountClass' => $parsed['amountClass'],
                                                        'action' => $log['action'],
                                                        'ip' => $log['ip_address'] ?? '127.0.0.1',
                                                        'operator' => $parsed['operator']
                                                    ]), ENT_QUOTES, 'UTF-8'); ?>)">
                                                <i class="bi bi-eye"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- PHASE 12: Mobile Cards View (Screens < 992px) -->
                <div class="mobile-cards-view" id="txCardsContainer">
                    <?php if (count($transactionLogs) === 0): ?>
                        <div class="text-center text-secondary py-5">
                            <i class="bi bi-inbox text-secondary fs-1 mb-2"></i>
                            <div class="fw-bold text-primary">No transactions found.</div>
                        </div>
                    <?php else: ?>
                        <?php foreach ($transactionLogs as $log): 
                            $parsed = parseTransactionData($log);
                        ?>
                            <div class="mobile-queue-card tx-mobile-card p-3 mb-2.5" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.07); border-radius: 12px;">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div class="d-flex align-items-center gap-1.5 flex-wrap">
                                        <span class="tx-badge <?php echo $parsed['badgeClass']; ?>"><?php echo $parsed['type']; ?></span>
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis" style="border-radius: 4px; font-size: 11px;"><?php echo sanitize($log['college_id']); ?></span>
                                    </div>
                                    <span class="font-monospace fw-bold fs-6 <?php echo $parsed['amountClass']; ?>">
                                        <?php echo $parsed['amountStr']; ?>
                                    </span>
                                </div>
                                
                                <div class="fw-bold text-primary mb-1"><?php echo sanitize($log['user_name'] ?: 'System'); ?></div>
                                <div class="text-secondary small mb-2" style="font-size: 12.5px;"><?php echo sanitize($log['action']); ?></div>

                                <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="border-color: rgba(255,255,255,0.06) !important;">
                                    <span class="text-muted small font-monospace" style="font-size: 11px;">
                                        <i class="bi bi-clock me-1"></i><?php echo date('M d, h:i A', strtotime($log['created_at'])); ?>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0.5 px-2" style="border-radius: 6px; font-size: 11px;"
                                            onclick="showTxDetails(<?php echo htmlspecialchars(json_encode([
                                                'id' => $log['id'],
                                                'date' => date('M d, Y h:i:s A', strtotime($log['created_at'])),
                                                'user' => $log['user_name'] ?: 'System',
                                                'cid' => $log['college_id'],
                                                'role' => ucfirst($log['user_role'] ?? 'User'),
                                                'type' => $parsed['type'],
                                                'badgeClass' => $parsed['badgeClass'],
                                                'amount' => $parsed['amountStr'],
                                                'amountClass' => $parsed['amountClass'],
                                                'action' => $log['action'],
                                                'ip' => $log['ip_address'] ?? '127.0.0.1',
                                                'operator' => $parsed['operator']
                                            ]), ENT_QUOTES, 'UTF-8'); ?>)">
                                        <i class="bi bi-eye me-1"></i>Details
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- PHASE 11: Pagination Controls -->
                <?php if ($totalPages > 1): ?>
                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top flex-wrap gap-2" style="border-color: rgba(255,255,255,0.08) !important;">
                        <span class="text-secondary small">
                            Showing <strong><?php echo ($offset + 1); ?></strong> to <strong><?php echo min($offset + $perPage, $totalFilteredRecords); ?></strong> of <strong><?php echo number_format($totalFilteredRecords); ?></strong>
                        </span>
                        
                        <nav aria-label="Transaction pagination">
                            <ul class="pagination-custom">
                                <?php
                                $queryParams = $_GET;
                                unset($queryParams['page']);
                                $buildUrl = function($p) use ($queryParams) {
                                    $queryParams['page'] = $p;
                                    return 'transactions.php?' . http_build_query($queryParams);
                                };
                                ?>
                                <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?php echo $buildUrl($page - 1); ?>" tabindex="-1">
                                        <i class="bi bi-chevron-left"></i>
                                    </a>
                                </li>
                                
                                <?php 
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);
                                for ($i = $startPage; $i <= $endPage; $i++): 
                                ?>
                                    <li class="page-item <?php echo $i === $page ? 'active' : ''; ?>">
                                        <a class="page-link" href="<?php echo $buildUrl($i); ?>"><?php echo $i; ?></a>
                                    </li>
                                <?php endfor; ?>

                                <li class="page-item <?php echo $page >= $totalPages ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="<?php echo $buildUrl($page + 1); ?>">
                                        <i class="bi bi-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- PHASE 9: Confirmation Modal for Adjustment -->
<!-- ========================================== -->
<div class="modal fade" id="confirmAdjustmentModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content card-glass" style="border-radius: var(--border-radius-lg); border: 1px solid rgba(255,255,255,0.15);">
            <div class="modal-header border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-circle" style="background: rgba(245, 158, 11, 0.15); color: #F59E0B;">
                        <i class="bi bi-shield-exclamation fs-5"></i>
                    </div>
                    <h5 class="modal-title fw-bold text-primary" id="confirmModalLabel" style="font-family: var(--font-heading);">Confirm Wallet Adjustment</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" style="font-family: var(--font-body);">
                <p class="text-secondary small mb-3">Please review the financial adjustment details carefully before confirming. This operation directly alters account ledgers.</p>
                
                <div class="p-3 mb-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08); border-radius: 10px;">
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Target:</span>
                        <strong class="text-primary text-end" id="modalUserName">—</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Target Identifier:</span>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis font-monospace" id="modalUserCid">—</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span class="text-secondary small">Adjustment Action:</span>
                        <span class="fw-bold" id="modalAdjType">—</span>
                    </div>
                    <div class="d-flex justify-content-between mb-2" id="modalPrevBalRow">
                        <span class="text-secondary small" id="modalPrevBalTitle">Previous Balance:</span>
                        <span class="font-monospace text-secondary" id="modalPrevBal">₹0.00</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top" style="border-color: rgba(255,255,255,0.1) !important;">
                        <span class="fw-bold text-primary" id="modalNewBalTitle">New Balance:</span>
                        <strong class="font-monospace fs-5" id="modalNewBal" style="color: #10B981;">₹0.00</strong>
                    </div>
                </div>

                <div class="mb-2">
                    <span class="text-secondary small d-block mb-1">Reason / Note:</span>
                    <div class="p-2 text-primary small font-monospace" style="background: rgba(0,0,0,0.2); border-radius: 6px; border: 1px solid rgba(255,255,255,0.05);" id="modalReason">
                        —
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top" style="border-color: rgba(255,255,255,0.08) !important;">
                <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px;">Cancel</button>
                <button type="button" id="btnConfirmSubmit" class="yg-btn yg-btn-primary px-4" onclick="submitAdjustmentForm()" style="border-radius: 8px; font-weight: 600;">
                    <i class="bi bi-check2-circle me-1"></i> Confirm & Execute
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- PHASE 7: Transaction Details Modal / Drawer-->
<!-- ========================================== -->
<div class="modal fade" id="txDetailModal" tabindex="-1" aria-labelledby="txDetailLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content card-glass" style="border-radius: var(--border-radius-lg); border: 1px solid rgba(255,255,255,0.15);">
            <div class="modal-header border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-circle" style="background: rgba(59, 130, 246, 0.15); color: #3B82F6;">
                        <i class="bi bi-receipt fs-5"></i>
                    </div>
                    <h5 class="modal-title fw-bold text-primary" id="txDetailLabel" style="font-family: var(--font-heading);">Transaction Details</h5>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" style="font-family: var(--font-body);">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <span class="text-secondary small d-block" style="font-size: 11px;">TRANSACTION ID</span>
                        <span class="font-monospace fw-bold text-primary" id="tdId">#0</span>
                    </div>
                    <span class="tx-badge" id="tdBadge">TYPE</span>
                </div>

                <div class="p-3 mb-3 text-center" style="background: rgba(255,255,255,0.03); border-radius: 10px; border: 1px solid rgba(255,255,255,0.08);">
                    <div class="text-secondary small text-uppercase fw-bold mb-1" style="font-size: 11px;">Transaction Amount</div>
                    <div class="h2 fw-bold font-monospace mb-0" id="tdAmount">₹0.00</div>
                </div>

                <div class="list-group list-group-flush small" style="background: transparent;">
                    <div class="list-group-item bg-transparent d-flex justify-content-between text-secondary px-0 py-2 border-bottom" style="border-color: rgba(255,255,255,0.06) !important;">
                        <span>Timestamp:</span>
                        <strong class="text-primary font-monospace" id="tdDate">—</strong>
                    </div>
                    <div class="list-group-item bg-transparent d-flex justify-content-between text-secondary px-0 py-2 border-bottom" style="border-color: rgba(255,255,255,0.06) !important;">
                        <span>Target User:</span>
                        <strong class="text-primary" id="tdUser">—</strong>
                    </div>
                    <div class="list-group-item bg-transparent d-flex justify-content-between text-secondary px-0 py-2 border-bottom" style="border-color: rgba(255,255,255,0.06) !important;">
                        <span>College ID:</span>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis font-monospace" id="tdCid">—</span>
                    </div>
                    <div class="list-group-item bg-transparent d-flex justify-content-between text-secondary px-0 py-2 border-bottom" style="border-color: rgba(255,255,255,0.06) !important;">
                        <span>Operator / Origin:</span>
                        <strong class="text-primary" id="tdOperator">—</strong>
                    </div>
                    <div class="list-group-item bg-transparent d-flex justify-content-between text-secondary px-0 py-2 border-bottom" style="border-color: rgba(255,255,255,0.06) !important;">
                        <span>IP Address:</span>
                        <strong class="text-muted font-monospace" id="tdIp">—</strong>
                    </div>
                </div>

                <div class="mt-3">
                    <span class="text-secondary small d-block mb-1 fw-bold">Full Audit Note:</span>
                    <div class="p-2.5 text-primary small font-monospace" style="background: rgba(0,0,0,0.25); border-radius: 8px; border: 1px solid rgba(255,255,255,0.05); word-break: break-word;" id="tdAction">
                        —
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top" style="border-color: rgba(255,255,255,0.08) !important;">
                <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px;">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- ========================================== -->
<!-- BULK BATCH REVIEW & EXECUTION MODAL -->
<!-- ========================================== -->
<div class="modal fade" id="bulkBatchModal" tabindex="-1" aria-labelledby="bulkBatchLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl modal-dialog-scrollable">
        <div class="modal-content card-glass" style="border-radius: var(--border-radius-lg); border: 1px solid rgba(255,255,255,0.15); max-height: 90vh;">
            <div class="modal-header border-bottom" style="border-color: rgba(255,255,255,0.08) !important;">
                <div class="d-flex align-items-center gap-2">
                    <div class="p-2 rounded-circle" style="background: rgba(245, 158, 11, 0.15); color: #F59E0B;">
                        <i class="bi bi-file-earmark-spreadsheet-fill fs-5"></i>
                    </div>
                    <div>
                        <h5 class="modal-title fw-bold text-primary mb-0" id="bulkBatchLabel" style="font-family: var(--font-heading);">Bulk Batch Wallet Review</h5>
                        <small class="text-secondary" id="batchModalSubtitle">File: <span class="text-primary fw-semibold" id="batchModalFileName">—</span></small>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 p-md-4" style="font-family: var(--font-body);">
                <!-- Batch Metrics Header Cards -->
                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3">
                        <div class="p-2.5 rounded-3" style="background: rgba(255,255,255,0.03); border: 1px solid rgba(255,255,255,0.08);">
                            <div class="text-secondary small" style="font-size: 11px;">TOTAL ROWS</div>
                            <div class="h5 fw-bold text-primary mb-0 font-monospace" id="batchKpiTotal">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2.5 rounded-3" style="background: rgba(16, 185, 129, 0.08); border: 1px solid rgba(16, 185, 129, 0.2);">
                            <div class="text-success small fw-bold" style="font-size: 11px;">VALID RECIPIENTS</div>
                            <div class="h5 fw-bold text-success mb-0 font-monospace" id="batchKpiValid">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2.5 rounded-3" style="background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.2);">
                            <div class="text-danger small fw-bold" style="font-size: 11px;">INVALID / SKIPPED</div>
                            <div class="h5 fw-bold text-danger mb-0 font-monospace" id="batchKpiInvalid">0</div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2.5 rounded-3" style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.2);">
                            <div class="text-warning small fw-bold" style="font-size: 11px;">TOTAL DISBURSEMENT</div>
                            <div class="h5 fw-bold text-warning mb-0 font-monospace" id="batchKpiDisb">₹0.00</div>
                        </div>
                    </div>
                </div>

                <!-- Search inside modal table -->
                <div class="mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="position-relative" style="min-width: 260px;">
                        <i class="bi bi-search position-absolute top-50 translate-middle-y ms-2.5 text-secondary"></i>
                        <input type="text" id="batchTableSearch" class="yg-input form-glass-input ps-5 py-1.5" placeholder="Search preview rows..." oninput="filterBatchTable()" style="font-size: 12.5px; border-radius: 8px;">
                    </div>
                    <div class="text-secondary small" id="batchShowingCount">Showing 0 rows</div>
                </div>

                <!-- Interactive Preview Table -->
                <div class="table-responsive rounded-3 border" style="border-color: rgba(255,255,255,0.08) !important; max-height: 380px;">
                    <table class="table admin-table mb-0 align-middle" id="batchPreviewTable" style="font-size: 12.5px;">
                        <thead>
                            <tr>
                                <th style="width: 40px;">#</th>
                                <th>Student / Faculty Recipient</th>
                                <th>Role</th>
                                <th class="text-end">Current Bal</th>
                                <th class="text-end">Adjustment</th>
                                <th class="text-end">Projected Bal</th>
                                <th>Status</th>
                                <th>Reason Note</th>
                            </tr>
                        </thead>
                        <tbody id="batchTableBody">
                            <!-- Populated via JS -->
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer border-top d-flex justify-content-between flex-wrap gap-2" style="border-color: rgba(255,255,255,0.08) !important;">
                <button type="button" class="btn btn-outline-secondary px-3" data-bs-dismiss="modal" style="border-radius: 8px;">Close / Cancel</button>
                <button type="button" id="btnExecuteBatch" class="yg-btn yg-btn-primary px-4" onclick="executeBatchAdjustment()" style="border-radius: 8px; font-weight: 600;">
                    <i class="bi bi-check2-circle me-1"></i> Confirm & Disburse (<span id="batchConfirmCount">0</span> Accounts)
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Tab switcher: Manual vs File Upload
function switchAdjTab(tab) {
    const btnManual = document.getElementById('tabBtnManual');
    const btnFile = document.getElementById('tabBtnFile');
    const viewManual = document.getElementById('tabManualView');
    const viewFile = document.getElementById('tabFileView');

    if (tab === 'file') {
        btnFile.classList.add('active');
        btnFile.classList.remove('text-secondary');
        btnManual.classList.remove('active');
        btnManual.classList.add('text-secondary');
        viewFile.style.display = 'block';
        viewManual.style.display = 'none';
    } else {
        btnManual.classList.add('active');
        btnManual.classList.remove('text-secondary');
        btnFile.classList.remove('active');
        btnFile.classList.add('text-secondary');
        viewManual.style.display = 'block';
        viewFile.style.display = 'none';
    }
}

// File dropzone management
let currentSelectedFile = null;
let currentBatchData = null;

const dropzone = document.getElementById('uploadDropzone');
if (dropzone) {
    ['dragenter', 'dragover'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.add('drag-over');
        }, false);
    });

    ['dragleave', 'drop'].forEach(eventName => {
        dropzone.addEventListener(eventName, (e) => {
            e.preventDefault();
            e.stopPropagation();
            dropzone.classList.remove('drag-over');
        }, false);
    });

    dropzone.addEventListener('drop', (e) => {
        const dt = e.dataTransfer;
        const files = dt.files;
        if (files && files.length > 0) {
            handleFileSelected(files);
        }
    }, false);
}

function handleFileSelected(files) {
    if (!files || files.length === 0) return;
    const file = files[0];
    currentSelectedFile = file;

    document.getElementById('dropzonePrompt').style.display = 'none';
    document.getElementById('dropzoneSelected').style.display = 'block';
    document.getElementById('selectedFileName').textContent = file.name;
    document.getElementById('selectedFileSize').textContent = (file.size / 1024).toFixed(1) + ' KB (' + file.name.split('.').pop().toUpperCase() + ')';
}

function clearSelectedFile() {
    currentSelectedFile = null;
    document.getElementById('batchFileInput').value = '';
    document.getElementById('dropzonePrompt').style.display = 'block';
    document.getElementById('dropzoneSelected').style.display = 'none';
}

// Upload & Parse File via AJAX
function uploadAndParseFile() {
    if (!currentSelectedFile) {
        alert('Please select or drop a CSV, PDF, DOC, or TXT file first.');
        return;
    }

    const btn = document.getElementById('btnParseFile');
    const originalText = btn.innerHTML;
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Parsing File...';

    const defaultAction = document.querySelector('input[name="file_default_action"]:checked')?.value || 'add';
    const defaultReason = document.getElementById('fileDefaultReason')?.value || 'Bulk batch wallet update';
    const csrfToken = '<?php echo getCSRFToken(); ?>';

    const formData = new FormData();
    formData.append('action', 'parse_batch_file');
    formData.append('csrf_token', csrfToken);
    formData.append('batch_file', currentSelectedFile);
    formData.append('default_action', defaultAction);
    formData.append('default_reason', defaultReason);

    fetch('transactions.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = originalText;

        if (!res.success) {
            alert('File parsing error: ' + (res.message || 'Unable to parse file.'));
            return;
        }

        currentBatchData = res;
        populateBatchModal(res);
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = originalText;
        alert('Failed to upload and parse file. Please verify file format and try again.');
        console.error(err);
    });
}

function populateBatchModal(data) {
    document.getElementById('batchModalFileName').textContent = data.filename || currentSelectedFile.name;
    document.getElementById('batchKpiTotal').textContent = data.summary.total_records;
    document.getElementById('batchKpiValid').textContent = data.summary.valid_count;
    document.getElementById('batchKpiInvalid').textContent = data.summary.invalid_count;
    document.getElementById('batchKpiDisb').textContent = '₹' + data.summary.total_disbursed.toFixed(2);
    document.getElementById('batchConfirmCount').textContent = data.summary.valid_count;

    const btnExec = document.getElementById('btnExecuteBatch');
    btnExec.disabled = (data.summary.valid_count === 0);

    renderBatchRows(data.rows);

    const modal = new bootstrap.Modal(document.getElementById('bulkBatchModal'));
    modal.show();
}

function renderBatchRows(rows) {
    const tbody = document.getElementById('batchTableBody');
    tbody.innerHTML = '';

    document.getElementById('batchShowingCount').textContent = 'Showing ' + rows.length + ' records';

    if (rows.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-secondary">No records match the active search.</td></tr>';
        return;
    }

    rows.forEach((r, idx) => {
        const tr = document.createElement('tr');
        if (!r.found || r.status !== 'valid') {
            tr.style.background = 'rgba(239, 68, 68, 0.05)';
        }

        let statusBadge = '';
        if (r.status === 'valid') {
            statusBadge = '<span class="badge batch-status-valid"><i class="bi bi-check-circle-fill me-1"></i>Valid & Ready</span>';
        } else if (r.status === 'user_not_found') {
            statusBadge = '<span class="badge batch-status-invalid"><i class="bi bi-x-circle-fill me-1"></i>User Not Found</span>';
        } else if (r.status === 'insufficient_balance') {
            statusBadge = '<span class="badge batch-status-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i>Insufficient Balance</span>';
        } else {
            statusBadge = '<span class="badge batch-status-invalid"><i class="bi bi-exclamation-circle-fill me-1"></i>Invalid Amount</span>';
        }

        const isDeduct = (r.action === 'deduct');
        const adjHtml = isDeduct 
            ? '<span class="text-danger fw-bold font-monospace">−₹' + r.amount.toFixed(2) + '</span>'
            : '<span class="text-success fw-bold font-monospace">+₹' + r.amount.toFixed(2) + '</span>';

        tr.innerHTML = `
            <td class="text-secondary font-monospace">${idx + 1}</td>
            <td>
                <div class="fw-bold text-primary">${escapeHtml(r.full_name)}</div>
                <span class="badge bg-secondary-subtle text-secondary-emphasis font-monospace" style="font-size: 11px;">${escapeHtml(r.college_id)}</span>
            </td>
            <td><span class="badge bg-dark text-light border" style="font-size: 11px;">${escapeHtml(r.role)}</span></td>
            <td class="text-end font-monospace text-secondary">₹${r.current_balance.toFixed(2)}</td>
            <td class="text-end">${adjHtml}</td>
            <td class="text-end font-monospace fw-bold" style="color: ${isDeduct ? '#F59E0B' : '#10B981'};">₹${r.projected_balance.toFixed(2)}</td>
            <td>${statusBadge}</td>
            <td><span class="text-secondary small text-truncate d-inline-block" style="max-width: 140px;" title="${escapeHtml(r.reason)}">${escapeHtml(r.reason)}</span></td>
        `;
        tbody.appendChild(tr);
    });
}

function filterBatchTable() {
    if (!currentBatchData || !currentBatchData.rows) return;
    const q = document.getElementById('batchTableSearch').value.toLowerCase().trim();
    if (!q) {
        renderBatchRows(currentBatchData.rows);
        return;
    }
    const filtered = currentBatchData.rows.filter(r => 
        (r.full_name && r.full_name.toLowerCase().includes(q)) ||
        (r.college_id && r.college_id.toLowerCase().includes(q)) ||
        (r.identifier && r.identifier.toLowerCase().includes(q)) ||
        (r.reason && r.reason.toLowerCase().includes(q)) ||
        (r.status && r.status.toLowerCase().includes(q))
    );
    renderBatchRows(filtered);
}

function executeBatchAdjustment() {
    if (!currentBatchData || !currentBatchData.rows) return;

    const validRows = currentBatchData.rows.filter(r => r.status === 'valid' && r.user_id);
    if (validRows.length === 0) {
        alert('No valid records to execute.');
        return;
    }

    if (!confirm('Are you sure you want to execute batch wallet updates for ' + validRows.length + ' accounts? Total amount: ₹' + currentBatchData.summary.total_disbursed.toFixed(2) + '.')) {
        return;
    }

    const btn = document.getElementById('btnExecuteBatch');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Disbursing Credits...';

    const csrfToken = '<?php echo getCSRFToken(); ?>';
    const formData = new FormData();
    formData.append('action', 'execute_batch_adjustment');
    formData.append('csrf_token', csrfToken);
    formData.append('filename', currentBatchData.filename || 'uploaded file');
    formData.append('items', JSON.stringify(validRows));

    fetch('transactions.php', {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        if (!res.success) {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Confirm & Disburse (' + validRows.length + ' Accounts)';
            alert('Execution failed: ' + (res.message || 'Database error occurred.'));
            return;
        }

        alert('Success! ' + res.message);
        window.location.href = 'transactions.php';
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Confirm & Disburse (' + validRows.length + ' Accounts)';
        alert('Request failed. Please try again.');
        console.error(err);
    });
}

function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// Toggle Add / Deduct visual state
document.querySelectorAll('.tx-toggle-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        const parent = this.closest('.tx-type-toggle-group');
        if (parent) {
            parent.querySelectorAll('.tx-toggle-btn').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = true;
                if (typeof updateLivePreview === 'function') {
                    updateLivePreview();
                }
            }
        }
    });
});

function onUserSelected() {
    updateLivePreview();
}

function onDateRangeChanged() {
    const sel = document.getElementById('dateRangeSelect').value;
    const customRow = document.getElementById('customDateRow');
    if (sel === 'custom') {
        customRow.style.display = 'flex';
    } else {
        customRow.style.display = 'none';
        document.getElementById('filterForm').submit();
    }
}

function updateLivePreview() {
    const userSelect = document.getElementById('user_id');
    const selectedOption = userSelect.options[userSelect.selectedIndex];
    const targetType = selectedOption ? (selectedOption.getAttribute('data-type') || 'single') : 'single';
    const currentBal = selectedOption ? parseFloat(selectedOption.getAttribute('data-balance') || '0') : 0;
    const groupCount = selectedOption ? parseInt(selectedOption.getAttribute('data-count') || '1') : 1;
    
    const amountVal = parseFloat(document.getElementById('amount').value || '0');
    const isDeduct = document.querySelector('input[name="adj_type"]:checked')?.value === 'deduct';
    
    const adjSign = isDeduct ? -1 : 1;
    const adjAmount = Math.abs(amountVal) * adjSign;

    const currentBalElem = document.getElementById('previewCurrentBal');
    const adjElem = document.getElementById('previewAdjVal');
    const newBalElem = document.getElementById('previewNewBal');
    const warningElem = document.getElementById('previewWarning');
    const totalDisbRow = document.getElementById('previewTotalDisbRow');
    const totalDisbElem = document.getElementById('previewTotalDisb');
    const prevBalLabel = document.getElementById('prevBalLabel');
    const prevNewBalLabel = document.getElementById('prevNewBalLabel');

    if (targetType === 'bulk') {
        // Bulk mode
        prevBalLabel.textContent = 'Group Balance:';
        prevNewBalLabel.textContent = 'Projected Total:';
        totalDisbRow.style.display = 'flex';
        
        const totalImpact = Math.abs(amountVal) * groupCount;
        totalDisbElem.textContent = (isDeduct ? '−₹' : '+₹') + totalImpact.toFixed(2) + ' (' + groupCount + ' Users)';
        
        currentBalElem.textContent = '₹' + currentBal.toFixed(2);
        
        if (isDeduct) {
            adjElem.textContent = '−₹' + Math.abs(amountVal).toFixed(2) + ' / person';
            adjElem.className = 'font-monospace text-danger';
        } else {
            adjElem.textContent = '+₹' + Math.abs(amountVal).toFixed(2) + ' / person';
            adjElem.className = 'font-monospace text-success';
        }

        const newGroupBal = currentBal + (adjSign * totalImpact);
        newBalElem.textContent = '₹' + newGroupBal.toFixed(2);
        
        if (newGroupBal < 0) {
            newBalElem.style.color = '#EF4444';
            warningElem.style.display = 'block';
            warningElem.textContent = 'Warning: Total deduction exceeds total group balance.';
        } else {
            newBalElem.style.color = '#10B981';
            warningElem.style.display = 'none';
        }
    } else {
        // Single user mode
        prevBalLabel.textContent = 'Current Balance:';
        prevNewBalLabel.textContent = 'Projected Balance:';
        totalDisbRow.style.display = 'none';

        const newBal = currentBal + adjAmount;
        currentBalElem.textContent = '₹' + currentBal.toFixed(2);
        
        if (isDeduct) {
            adjElem.textContent = '−₹' + Math.abs(amountVal).toFixed(2);
            adjElem.className = 'font-monospace text-danger';
        } else {
            adjElem.textContent = '+₹' + Math.abs(amountVal).toFixed(2);
            adjElem.className = 'font-monospace text-success';
        }

        if (newBal < 0) {
            newBalElem.textContent = '₹' + newBal.toFixed(2);
            newBalElem.style.color = '#EF4444';
            warningElem.style.display = 'block';
            warningElem.textContent = 'Balance cannot go below ₹0.00';
        } else {
            newBalElem.textContent = '₹' + newBal.toFixed(2);
            newBalElem.style.color = '#10B981';
            warningElem.style.display = 'none';
        }
    }
}

function handlePreSubmit() {
    const userSelect = document.getElementById('user_id');
    if (!userSelect.value) {
        alert('Please select a target user account or bulk group.');
        userSelect.focus();
        return;
    }

    const amountInput = document.getElementById('amount');
    const amount = parseFloat(amountInput.value || '0');
    if (isNaN(amount) || amount <= 0) {
        alert('Please enter a valid adjustment amount greater than ₹0.00.');
        amountInput.focus();
        return;
    }

    const reasonInput = document.getElementById('reason');
    if (!reasonInput.value.trim()) {
        alert('Please provide a reason or audit reference note.');
        reasonInput.focus();
        return;
    }

    const selectedOption = userSelect.options[userSelect.selectedIndex];
    const targetType = selectedOption.getAttribute('data-type') || 'single';
    const currentBal = parseFloat(selectedOption.getAttribute('data-balance') || '0');
    const userName = selectedOption.getAttribute('data-name');
    const userCid = selectedOption.getAttribute('data-cid');
    const userRole = selectedOption.getAttribute('data-role');
    const groupCount = parseInt(selectedOption.getAttribute('data-count') || '1');
    const isDeduct = document.querySelector('input[name="adj_type"]:checked').value === 'deduct';

    if (targetType === 'bulk') {
        const totalDisb = amount * groupCount;
        document.getElementById('modalUserName').textContent = userName + ' (' + groupCount + ' Enrolled)';
        document.getElementById('modalUserCid').textContent = userCid;
        document.getElementById('modalAdjType').innerHTML = isDeduct 
            ? '<span class="text-danger fw-bold"><i class="bi bi-dash-circle me-1"></i>Deduct ₹' + amount.toFixed(2) + ' each (Total: ₹' + totalDisb.toFixed(2) + ')</span>' 
            : '<span class="text-success fw-bold"><i class="bi bi-plus-circle me-1"></i>Add ₹' + amount.toFixed(2) + ' each (Total: ₹' + totalDisb.toFixed(2) + ')</span>';
        
        document.getElementById('modalPrevBalTitle').textContent = 'Group Total:';
        document.getElementById('modalNewBalTitle').textContent = 'Projected Total:';
        document.getElementById('modalPrevBal').textContent = '₹' + currentBal.toFixed(2);
        
        const newGroupBal = currentBal + (isDeduct ? -totalDisb : totalDisb);
        document.getElementById('modalNewBal').textContent = '₹' + newGroupBal.toFixed(2);
        document.getElementById('modalReason').textContent = reasonInput.value.trim();
    } else {
        const newBal = currentBal + (isDeduct ? -amount : amount);
        if (newBal < 0) {
            alert('Cannot deduct ₹' + amount.toFixed(2) + ' as the user balance is only ₹' + currentBal.toFixed(2) + '. Final balance cannot be negative.');
            return;
        }

        document.getElementById('modalUserName').textContent = userName + ' (' + userRole + ')';
        document.getElementById('modalUserCid').textContent = userCid;
        document.getElementById('modalAdjType').innerHTML = isDeduct 
            ? '<span class="text-danger fw-bold"><i class="bi bi-dash-circle me-1"></i>Deduct ₹' + amount.toFixed(2) + '</span>' 
            : '<span class="text-success fw-bold"><i class="bi bi-plus-circle me-1"></i>Add ₹' + amount.toFixed(2) + '</span>';
        
        document.getElementById('modalPrevBalTitle').textContent = 'Previous Balance:';
        document.getElementById('modalNewBalTitle').textContent = 'New Balance:';
        document.getElementById('modalPrevBal').textContent = '₹' + currentBal.toFixed(2);
        document.getElementById('modalNewBal').textContent = '₹' + newBal.toFixed(2);
        document.getElementById('modalReason').textContent = reasonInput.value.trim();
    }

    const modal = new bootstrap.Modal(document.getElementById('confirmAdjustmentModal'));
    modal.show();
}

function submitAdjustmentForm() {
    const btn = document.getElementById('btnConfirmSubmit');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Processing...';
    document.getElementById('walletAdjustmentForm').submit();
}

function showTxDetails(data) {
    document.getElementById('tdId').textContent = '#' + data.id;
    document.getElementById('tdDate').textContent = data.date;
    document.getElementById('tdUser').textContent = data.user + (data.role ? ' (' + data.role + ')' : '');
    document.getElementById('tdCid').textContent = data.cid || '—';
    document.getElementById('tdOperator').textContent = data.operator;
    document.getElementById('tdIp').textContent = data.ip;
    document.getElementById('tdAction').textContent = data.action;

    const badgeElem = document.getElementById('tdBadge');
    badgeElem.className = 'tx-badge ' + data.badgeClass;
    badgeElem.textContent = data.type;

    const amtElem = document.getElementById('tdAmount');
    amtElem.className = 'h2 fw-bold font-monospace mb-0 ' + data.amountClass;
    amtElem.textContent = data.amount;

    const modal = new bootstrap.Modal(document.getElementById('txDetailModal'));
    modal.show();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>