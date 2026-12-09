<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Module 2 & 4: Dynamic Unit-to-Total Bill Auto-Loading and Calculation Engine
 * Supports Real-time Tariff Invoicing, Previous Combining, 3M/6M/9M/1Y Trend Analytics,
 * and Administrative Individual User Inspection with Previous Month vs Average Comparisons.
 */

require_once __DIR__ . '/../includes/db.php';
initSession();

header('Content-Type: application/json; charset=utf-8');

if (!isLoggedIn()) {
    jsonResponse(['status' => 'error', 'message' => 'Unauthenticated access. Please sign in.'], 401);
}

$currentUser = getCurrentUser();
$pdo = getDBConnection();

$isAdmin = ($currentUser['role'] === 'admin');
$homeId  = (int)($currentUser['home_id'] ?? 0);

// If an administrator requests a specific home, honor it
$requestedHomeId = (int)($_GET['home_id'] ?? $_POST['home_id'] ?? $_REQUEST['home_id'] ?? 0);
if ($isAdmin && $requestedHomeId > 0) {
    $homeId = $requestedHomeId;
}

// Fallback if homeId is not set
if (!$homeId) {
    $hStmt = $pdo->prepare("SELECT id FROM homes WHERE user_id = ? LIMIT 1");
    $hStmt->execute([$currentUser['id']]);
    $homeId = (int)$hStmt->fetchColumn();
}

if (!$homeId && $isAdmin) {
    // Default to the first registered resident home
    $firstResidentHome = $pdo->query("SELECT id FROM homes WHERE id > 1 ORDER BY id ASC LIMIT 1")->fetchColumn();
    $homeId = $firstResidentHome ? (int)$firstResidentHome : 2;
}

if (!$homeId) {
    jsonResponse(['status' => 'error', 'message' => 'No smart residence registered or selected.'], 404);
}

// Tariff Schedule (Loaded dynamically from Database with defaults)
$tariffs = getTariffRates();

/**
 * Helper to fetch historical monthly bills trend
 */
function fetchHistoricalTrends(PDO $pdo, int $homeId, int $months = 6): array {
    $validMonths = in_array($months, [3, 6, 9, 12]) ? $months : 6;

    $tStmt = $pdo->prepare("
        SELECT billing_month, total_energy_kwh, total_water_liters, total_bill_lkr, bill_status
        FROM monthly_bills
        WHERE home_id = ?
        ORDER BY billing_month DESC
        LIMIT ?
    ");
    $tStmt->bindValue(1, $homeId, PDO::PARAM_INT);
    $tStmt->bindValue(2, $validMonths, PDO::PARAM_INT);
    $tStmt->execute();
    $rows = array_reverse($tStmt->fetchAll(PDO::FETCH_ASSOC));

    $labels = [];
    $rawMonths = [];
    $bills = [];
    $energy = [];
    $water = [];
    $statuses = [];

    foreach ($rows as $r) {
        $monthTime = strtotime($r['billing_month'] . '-01');
        $labels[] = date('M Y', $monthTime);
        $rawMonths[] = $r['billing_month'];
        $bills[] = (float)$r['total_bill_lkr'];
        $energy[] = (float)$r['total_energy_kwh'];
        $water[] = (float)$r['total_water_liters'];
        $statuses[] = $r['bill_status'];
    }

    $count = count($bills);
    $avgBill = $count > 0 ? round(array_sum($bills) / $count, 2) : 0.0;
    $peakBill = $count > 0 ? max($bills) : 0.0;
    $totalPeriod = round(array_sum($bills), 2);

    $diffPct = 0.0;
    $prevMonthBill = 0.0;
    $currMonthBill = $count > 0 ? $bills[$count - 1] : 0.0;

    if ($count >= 2) {
        $prevMonthBill = $bills[$count - 2];
        if ($prevMonthBill > 0) {
            $diffPct = round((($currMonthBill - $prevMonthBill) / $prevMonthBill) * 100, 1);
        }
    }

    return [
        'range_months' => $validMonths,
        'labels' => $labels,
        'raw_months' => $rawMonths,
        'bills_lkr' => $bills,
        'energy_kwh' => $energy,
        'water_liters' => $water,
        'statuses' => $statuses,
        'stats' => [
            'count' => $count,
            'average_bill_lkr' => $avgBill,
            'peak_bill_lkr' => $peakBill,
            'total_period_lkr' => $totalPeriod,
            'diff_pct_from_prev' => $diffPct,
            'current_bill_lkr' => $currMonthBill,
            'previous_bill_lkr' => $prevMonthBill
        ]
    ];
}

// ==============================================================================
// GET REQUEST DISPATCHER
// ==============================================================================
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'readings';

    // 1. Admin Individual User Inspection Endpoint
    if ($action === 'admin_inspect') {
        if (!$isAdmin) {
            jsonResponse(['status' => 'error', 'message' => 'Admin authorization required.'], 403);
        }

        $range = (int)($_GET['range'] ?? 6);
        $trends = fetchHistoricalTrends($pdo, $homeId, $range);

        // Fetch Home & Owner Profile Details
        $hStmt = $pdo->prepare("
            SELECT h.id, h.home_name, h.location, h.created_at,
                   u.id AS user_id, u.name AS owner_name, u.email AS owner_email
            FROM homes h
            JOIN users u ON h.user_id = u.id
            WHERE h.id = ?
        ");
        $hStmt->execute([$homeId]);
        $homeInfo = $hStmt->fetch() ?: [
            'id' => $homeId,
            'home_name' => 'Residence #' . $homeId,
            'location' => 'Colombo, Sri Lanka',
            'owner_name' => 'Resident',
            'owner_email' => 'resident@smarthome.io'
        ];

        // Detailed Comparison Math: Current Month vs Previous Month vs Period Average
        $currentBill = (float)$trends['stats']['current_bill_lkr'];
        $prevBill    = (float)$trends['stats']['previous_bill_lkr'];
        $avgBill     = (float)$trends['stats']['average_bill_lkr'];
        $diffLkr     = round($currentBill - $prevBill, 2);
        $diffPct     = (float)$trends['stats']['diff_pct_from_prev'];
        $diffAvgLkr  = round($currentBill - $avgBill, 2);
        $diffAvgPct  = $avgBill > 0 ? round((($currentBill - $avgBill) / $avgBill) * 100, 1) : 0.0;

        // Fetch recent meter readings for this user (last 10)
        $mStmt = $pdo->prepare("
            SELECT id, utility_type, previous_reading, current_reading, units_consumed, calculated_cost, reading_date, timestamp
            FROM meter_readings
            WHERE home_id = ?
            ORDER BY reading_date DESC, id DESC
            LIMIT 10
        ");
        $mStmt->execute([$homeId]);
        $recentReadings = $mStmt->fetchAll();

        // Fetch past monthly bills for this user (last 12)
        $bStmt = $pdo->prepare("
            SELECT id, billing_month, total_energy_kwh, total_water_liters, total_bill_lkr, bill_status, created_at
            FROM monthly_bills
            WHERE home_id = ?
            ORDER BY billing_month DESC
            LIMIT 12
        ");
        $bStmt->execute([$homeId]);
        $monthlyBills = $bStmt->fetchAll();

        jsonResponse([
            'status' => 'success',
            'home_id' => $homeId,
            'home' => $homeInfo,
            'trends' => $trends,
            'comparison' => [
                'current_bill_lkr'  => $currentBill,
                'previous_bill_lkr' => $prevBill,
                'average_bill_lkr'  => $avgBill,
                'diff_from_prev_lkr'=> $diffLkr,
                'diff_from_prev_pct'=> $diffPct,
                'diff_from_avg_lkr' => $diffAvgLkr,
                'diff_from_avg_pct' => $diffAvgPct,
                'chart_labels'      => ['Previous Month', 'Current Month', 'Average (' . $trends['range_months'] . 'M)'],
                'chart_values'      => [$prevBill, $currentBill, $avgBill]
            ],
            'recent_readings' => $recentReadings,
            'monthly_bills' => $monthlyBills
        ]);
    }

    // 2. Historical Trends Endpoint for 3M, 6M, 9M, 1 Year
    if ($action === 'trends') {
        $range = (int)($_GET['range'] ?? 6);
        $trends = fetchHistoricalTrends($pdo, $homeId, $range);
        jsonResponse([
            'status' => 'success',
            'home_id' => $homeId,
            'trends' => $trends
        ]);
    }

    // 3. Official Invoice Printable Statement Data
    if ($action === 'invoice_data') {
        $targetMonth = trim($_GET['month'] ?? date('Y-m-d'));
        if (strlen($targetMonth) > 7) {
            $targetMonth = substr($targetMonth, 0, 7);
        }

        $hStmt = $pdo->prepare("
            SELECT h.id AS home_id, h.home_name, h.location, h.budget_limit,
                   u.id AS user_id, u.name AS resident_name, u.email, COALESCE(u.phone, '+94 77 123 4567') AS phone
            FROM homes h
            JOIN users u ON h.user_id = u.id
            WHERE h.id = ?
        ");
        $hStmt->execute([$homeId]);
        $resident = $hStmt->fetch() ?: [
            'home_id' => $homeId,
            'home_name' => 'Smart Sanctuary #' . $homeId,
            'location' => 'Colombo, Sri Lanka',
            'budget_limit' => 15000.0,
            'resident_name' => 'Smart Home Resident',
            'email' => 'resident@smarthome.io',
            'phone' => '+94 77 123 4567'
        ];

        // Fetch bill record
        $bStmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
        $bStmt->execute([$homeId, $targetMonth]);
        $bill = $bStmt->fetch() ?: [
            'id' => 0,
            'billing_month' => $targetMonth,
            'total_energy_kwh' => 0.0,
            'total_water_liters' => 0.0,
            'total_bill_lkr' => 0.0,
            'bill_status' => 'UNPAID',
            'paid_at' => null,
            'transaction_ref' => null
        ];

        // Fetch meter readings for breakdown
        $mStmt = $pdo->prepare("
            SELECT utility_type, SUM(units_consumed) AS units, SUM(calculated_cost) AS cost
            FROM meter_readings
            WHERE home_id = ? AND DATE_FORMAT(reading_date, '%Y-%m') = ?
            GROUP BY utility_type
        ");
        $mStmt->execute([$homeId, $targetMonth]);
        $breakdowns = $mStmt->fetchAll();

        $items = [];
        $totalFromItems = 0.0;
        foreach ($breakdowns as $b) {
            $type = $b['utility_type'];
            $u = (float)$b['units'];
            $c = (float)$b['cost'];
            $unitName = $type === 'ELECTRICITY' ? 'kWh' : ($type === 'WATER' ? '100L' : 'Units');
            $items[] = [
                'utility' => $type,
                'rate_lkr' => $tariffs[$type] ?? 40.0,
                'units' => $u,
                'unit_label' => $unitName,
                'cost_lkr' => $c
            ];
            $totalFromItems += $c;
        }

        // If no individual meter items exist for month, construct from monthly_bills
        if (empty($items)) {
            $eKwh = (float)$bill['total_energy_kwh'];
            $wL   = (float)$bill['total_water_liters'];
            $eCost = round($eKwh * ($tariffs['ELECTRICITY'] ?? 40.0), 2);
            $wCost = round(($wL / 100.0) * ($tariffs['WATER'] ?? 12.0), 2);
            $items[] = [
                'utility' => 'ELECTRICITY',
                'rate_lkr' => $tariffs['ELECTRICITY'] ?? 40.0,
                'units' => $eKwh,
                'unit_label' => 'kWh',
                'cost_lkr' => $eCost
            ];
            $items[] = [
                'utility' => 'WATER',
                'rate_lkr' => $tariffs['WATER'] ?? 12.0,
                'units' => round($wL / 100.0, 1),
                'unit_label' => '100L',
                'cost_lkr' => $wCost
            ];
        }

        $serviceCharge = 250.00; // Fixed smart infrastructure fee
        $grandTotal = (float)$bill['total_bill_lkr'] > 0 ? (float)$bill['total_bill_lkr'] : array_sum(array_column($items, 'cost_lkr')) + $serviceCharge;

        jsonResponse([
            'status' => 'success',
            'invoice' => [
                'invoice_no' => 'INV-SHG-' . str_replace('-', '', $targetMonth) . '-' . str_pad($homeId, 4, '0', STR_PAD_LEFT),
                'billing_month' => $targetMonth,
                'month_formatted' => date('F Y', strtotime($targetMonth . '-01')),
                'issue_date' => date('Y-m-d'),
                'due_date' => date('Y-m-25', strtotime($targetMonth . '-01')),
                'resident' => $resident,
                'bill_status' => $bill['bill_status'],
                'paid_at' => $bill['paid_at'] ?? null,
                'transaction_ref' => $bill['transaction_ref'] ?? null,
                'items' => $items,
                'service_charge_lkr' => $serviceCharge,
                'subtotal_lkr' => round($grandTotal - $serviceCharge, 2),
                'grand_total_lkr' => round($grandTotal, 2),
                'tariffs' => $tariffs
            ]
        ]);
    }

    // 4. CSV Export Endpoint (For Admin & Compliance)
    if ($action === 'export_csv') {
        if (!$isAdmin) {
            jsonResponse(['status' => 'error', 'message' => 'Admin authorization required for data export.'], 403);
        }

        $type = $_GET['type'] ?? 'bills';
        header('Content-Type: text/csv; charset=utf-8');

        if ($type === 'alerts') {
            header('Content-Disposition: attachment; filename="smarthome_safety_alerts_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Alert ID', 'Home ID', 'Sanctuary Name', 'Severity', 'Alert Type', 'Message', 'Status', 'Timestamp']);
            
            $stmt = $pdo->query("
                SELECT a.id, a.home_id, h.home_name, a.severity, a.alert_type, a.message, a.status, a.timestamp
                FROM alerts a
                JOIN homes h ON a.home_id = h.id
                ORDER BY a.id DESC
            ");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, $row);
            }
            fclose($out);
            exit;
        } else {
            // Default: Invoices
            header('Content-Disposition: attachment; filename="smarthome_invoices_report_' . date('Ymd_His') . '.csv"');
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Bill ID', 'Home ID', 'Sanctuary Name', 'Resident Name', 'Email', 'Billing Month', 'Electricity (kWh)', 'Water (Liters)', 'Total (LKR)', 'Status', 'Paid At', 'Transaction Ref']);
            
            $stmt = $pdo->query("
                SELECT b.id, b.home_id, h.home_name, u.name, u.email, b.billing_month, b.total_energy_kwh, b.total_water_liters, b.total_bill_lkr, b.bill_status, b.paid_at, b.transaction_ref
                FROM monthly_bills b
                JOIN homes h ON b.home_id = h.id
                JOIN users u ON h.user_id = u.id
                ORDER BY b.billing_month DESC, b.home_id ASC
            ");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                fputcsv($out, $row);
            }
            fclose($out);
            exit;
        }
    }

    // 5. Default: Fetch Previous Readings, Active Monthly Bill & 6M Trend Initial Data
    $readings = [];
    foreach (['ELECTRICITY', 'WATER', 'GAS'] as $type) {
        $pStmt = $pdo->prepare("
            SELECT current_reading 
            FROM meter_readings 
            WHERE home_id = ? AND utility_type = ? 
            ORDER BY reading_date DESC, id DESC LIMIT 1
        ");
        $pStmt->execute([$homeId, $type]);
        $val = $pStmt->fetchColumn();
        $readings[$type] = $val !== false ? (float)$val : 0.0;
    }

    $currentMonth = date('Y-m');
    $billStmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
    $billStmt->execute([$homeId, $currentMonth]);
    $monthBill = $billStmt->fetch() ?: [
        'total_energy_kwh' => 0.0,
        'total_water_liters' => 0.0,
        'total_bill_lkr' => 0.0,
        'bill_status' => 'UNPAID',
        'paid_at' => null,
        'transaction_ref' => null
    ];

    // Fetch resident profile and budget limit
    $hStmt = $pdo->prepare("SELECT h.budget_limit, u.phone FROM homes h JOIN users u ON h.user_id = u.id WHERE h.id = ?");
    $hStmt->execute([$homeId]);
    $homeMeta = $hStmt->fetch() ?: ['budget_limit' => 15000.0, 'phone' => '+94 77 123 4567'];

    $initialTrends = fetchHistoricalTrends($pdo, $homeId, 6);

    jsonResponse([
        'status' => 'success',
        'home_id' => $homeId,
        'billing_month' => $currentMonth,
        'previous_readings' => $readings,
        'tariffs' => $tariffs,
        'budget_limit' => (float)($homeMeta['budget_limit'] ?? 15000.0),
        'phone' => $homeMeta['phone'] ?? '+94 77 123 4567',
        'current_monthly_bill' => [
            'total_kwh' => (float)$monthBill['total_energy_kwh'],
            'total_water_liters' => (float)$monthBill['total_water_liters'],
            'total_bill_lkr' => (float)$monthBill['total_bill_lkr'],
            'bill_status' => $monthBill['bill_status'],
            'paid_at' => $monthBill['paid_at'] ?? null,
            'transaction_ref' => $monthBill['transaction_ref'] ?? null
        ],
        'initial_trends' => $initialTrends
    ]);
}

// ==============================================================================
// POST REQUEST DISPATCHER (Payment, Budget, Profile, Tariffs & Meter Readings)
// ==============================================================================
$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true) ?? $_POST;
$postAction = $data['action'] ?? $_GET['action'] ?? 'calculate';

// 1. Online Bill Payment Simulation
if ($postAction === 'pay_bill') {
    $currentMonth = date('Y-m');
    $payMethod = sanitize($data['payment_method'] ?? 'VISA');
    $cardLast4 = sanitize($data['card_last4'] ?? '4242');

    $bStmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
    $bStmt->execute([$homeId, $currentMonth]);
    $bill = $bStmt->fetch();

    if (!$bill || (float)$bill['total_bill_lkr'] <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'No outstanding utility bill found for this month.'], 400);
    }

    $ref = 'TXN-SHG-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));

    $upd = $pdo->prepare("
        UPDATE monthly_bills 
        SET bill_status = 'PAID', paid_at = NOW(), transaction_ref = ? 
        WHERE id = ?
    ");
    $upd->execute([$ref, $bill['id']]);

    $alertMsg = "Utility Bill for {$currentMonth} (LKR " . number_format($bill['total_bill_lkr'], 2) . ") settled via Online Gateway ({$payMethod} ending in {$cardLast4}). Ref: {$ref}";
    $aStmt = $pdo->prepare("
        INSERT INTO alerts (home_id, alert_type, message, severity, status, timestamp)
        VALUES (?, 'BILL_SETTLED', ?, 'LOW', 'RESOLVED', NOW())
    ");
    $aStmt->execute([$homeId, $alertMsg]);

    jsonResponse([
        'status' => 'success',
        'message' => 'Payment processed successfully! Your utility bill is now marked as PAID.',
        'receipt' => [
            'transaction_ref' => $ref,
            'billing_month' => $currentMonth,
            'amount_paid_lkr' => (float)$bill['total_bill_lkr'],
            'payment_method' => $payMethod . ' •••• ' . $cardLast4,
            'paid_at' => date('Y-m-d H:i:s'),
            'bill_status' => 'PAID'
        ]
    ]);
}

// 2. Budget Threshold Configuration
if ($postAction === 'update_budget') {
    $budgetLimit = (float)($data['budget_limit'] ?? 15000.0);
    if ($budgetLimit <= 0) $budgetLimit = 15000.0;

    $upd = $pdo->prepare("UPDATE homes SET budget_limit = ? WHERE id = ?");
    $upd->execute([$budgetLimit, $homeId]);

    jsonResponse([
        'status' => 'success',
        'message' => 'Monthly budget target updated successfully!',
        'budget_limit' => $budgetLimit
    ]);
}

// 3. User Profile & Password Updates
if ($postAction === 'update_profile') {
    $name     = trim($data['name'] ?? '');
    $phone    = trim($data['phone'] ?? '');
    $currPass = $data['current_password'] ?? '';
    $newPass  = $data['new_password'] ?? '';

    if (empty($name) || strlen($name) < 2) {
        jsonResponse(['status' => 'error', 'message' => 'Please provide a valid name.'], 400);
    }

    $uStmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
    $uStmt->execute([$currentUser['id']]);
    $dbPass = $uStmt->fetchColumn();

    if (!empty($newPass)) {
        if (empty($currPass) || !password_verify($currPass, $dbPass)) {
            jsonResponse(['status' => 'error', 'message' => 'Current password verification failed. Please try again.'], 400);
        }
        if (strlen($newPass) < 6) {
            jsonResponse(['status' => 'error', 'message' => 'New password must be at least 6 characters.'], 400);
        }
        $newHash = password_hash($newPass, PASSWORD_BCRYPT);
        $upd = $pdo->prepare("UPDATE users SET name = ?, phone = ?, password = ? WHERE id = ?");
        $upd->execute([$name, $phone, $newHash, $currentUser['id']]);
    } else {
        $upd = $pdo->prepare("UPDATE users SET name = ?, phone = ? WHERE id = ?");
        $upd->execute([$name, $phone, $currentUser['id']]);
    }

    $_SESSION['name'] = $name;

    jsonResponse([
        'status' => 'success',
        'message' => 'Profile details updated successfully!',
        'user' => [
            'name' => $name,
            'phone' => $phone
        ]
    ]);
}

// 4. Admin Dynamic Tariff Schedule Updates
if ($postAction === 'update_tariffs') {
    if (!$isAdmin) {
        jsonResponse(['status' => 'error', 'message' => 'Admin authorization required.'], 403);
    }

    $elec  = (float)($data['tariff_electricity'] ?? 40.0);
    $water = (float)($data['tariff_water'] ?? 12.0);
    $gas   = (float)($data['tariff_gas'] ?? 45.0);

    setSystemSetting('tariff_electricity', number_format($elec, 2, '.', ''));
    setSystemSetting('tariff_water', number_format($water, 2, '.', ''));
    setSystemSetting('tariff_gas', number_format($gas, 2, '.', ''));

    jsonResponse([
        'status' => 'success',
        'message' => 'Tariff schedule updated fleet-wide!',
        'tariffs' => [
            'ELECTRICITY' => $elec,
            'WATER' => $water,
            'GAS' => $gas
        ]
    ]);
}

// 5. Default POST Action: Meter Reading & Unit-to-Bill Accumulation
$utilityType    = strtoupper(trim($data['utility_type'] ?? 'ELECTRICITY'));
$readingDate    = trim($data['reading_date'] ?? date('Y-m-d'));
$trendRange     = (int)($data['trend_range'] ?? 6);

if (!in_array($utilityType, ['ELECTRICITY', 'WATER', 'GAS'])) {
    jsonResponse(['status' => 'error', 'message' => 'Invalid utility type. Must be ELECTRICITY, WATER, or GAS.'], 400);
}

$rate = $tariffs[$utilityType];

try {
    // 1. Fetch Previous Reading for this Utility
    $prevStmt = $pdo->prepare("
        SELECT current_reading 
        FROM meter_readings 
        WHERE home_id = ? AND utility_type = ? 
        ORDER BY reading_date DESC, id DESC LIMIT 1
    ");
    $prevStmt->execute([$homeId, $utilityType]);
    $lastRecord = $prevStmt->fetch();

    $previousReading = $lastRecord ? (float)$lastRecord['current_reading'] : 0.0;

    // Support both direct units input or dial reading input
    $currentReading = isset($data['current_reading']) && $data['current_reading'] !== '' ? (float)$data['current_reading'] : null;
    $unitsConsumed  = isset($data['units_consumed']) && $data['units_consumed'] !== '' ? (float)$data['units_consumed'] : null;

    if ($unitsConsumed !== null && $unitsConsumed > 0 && $currentReading === null) {
        $currentReading = $previousReading + $unitsConsumed;
    } elseif ($currentReading !== null && $unitsConsumed === null) {
        $unitsConsumed = $currentReading - $previousReading;
        if ($unitsConsumed < 0) {
            $unitsConsumed = $currentReading; // Meter reset compensation
        }
    } elseif ($unitsConsumed !== null && $currentReading !== null) {
        // Both provided: ensure consistency
        if ($unitsConsumed <= 0 && $currentReading > $previousReading) {
            $unitsConsumed = $currentReading - $previousReading;
        }
    } else {
        jsonResponse(['status' => 'error', 'message' => 'Please provide either units consumed or the current meter dial reading.'], 400);
    }

    if ($unitsConsumed <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Consumed units must be greater than zero.'], 400);
    }

    $calculatedCost = round($unitsConsumed * $rate, 2);

    $pdo->beginTransaction();

    // 2. Insert new record into meter_readings table
    $insStmt = $pdo->prepare("
        INSERT INTO meter_readings (home_id, utility_type, previous_reading, current_reading, units_consumed, calculated_cost, reading_date, timestamp)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $insStmt->execute([$homeId, $utilityType, $previousReading, $currentReading, $unitsConsumed, $calculatedCost, $readingDate]);
    $readingId = (int)$pdo->lastInsertId();

    // 3. Dynamically Accumulate Units & Cost into Active Month's monthly_bills Record
    $billingMonth = date('Y-m', strtotime($readingDate));

    $aggStmt = $pdo->prepare("
        SELECT 
            COALESCE(SUM(CASE WHEN utility_type = 'ELECTRICITY' THEN units_consumed ELSE 0 END), 0) AS total_kwh,
            COALESCE(SUM(CASE WHEN utility_type = 'WATER' THEN units_consumed * 100 ELSE 0 END), 0) AS total_water_liters,
            COALESCE(SUM(calculated_cost), 0) AS total_cost_lkr
        FROM meter_readings
        WHERE home_id = ? AND DATE_FORMAT(reading_date, '%Y-%m') = ?
    ");
    $aggStmt->execute([$homeId, $billingMonth]);
    $monthAgg = $aggStmt->fetch();

    $newTotalKwh   = (float)$monthAgg['total_kwh'];
    $newTotalWater = (float)$monthAgg['total_water_liters'];
    $newTotalBill  = (float)$monthAgg['total_cost_lkr'];

    // Check existing bill
    $billCheck = $pdo->prepare("SELECT id, bill_status, total_bill_lkr FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
    $billCheck->execute([$homeId, $billingMonth]);
    $existingBill = $billCheck->fetch();

    $priorMonthBillLkr = $existingBill ? (float)$existingBill['total_bill_lkr'] : 0.0;
    $currentBillStatus = $existingBill['bill_status'] ?? 'UNPAID';

    // 4. AI Usage Spike Detection (> 30% Anomaly Engine)
    $histStmt = $pdo->prepare("
        SELECT AVG(units_consumed) as avg_units 
        FROM meter_readings 
        WHERE home_id = ? AND utility_type = ? AND id != ?
        ORDER BY id DESC LIMIT 5
    ");
    $histStmt->execute([$homeId, $utilityType, $readingId]);
    $avgHistoric = (float)$histStmt->fetchColumn();

    $anomalyDetected = false;
    $spikePercentage = 0;
    $aiRecommendation = "Consumption within calibrated monthly baseline limits.";
    $anomalyScore = 0.05;

    if ($avgHistoric > 0 && $unitsConsumed > ($avgHistoric * 1.30)) {
        $anomalyDetected = true;
        $spikePercentage = round((($unitsConsumed - $avgHistoric) / $avgHistoric) * 100, 1);
        $anomalyScore = min(0.95, round(0.50 + ($spikePercentage / 200), 2));
        $currentBillStatus = 'EXCEEDED';

        if ($utilityType === 'ELECTRICITY') {
            $aiRecommendation = "AI detected a {$spikePercentage}% surge in electrical power draw. Inspect HVAC compressor, water heater coils, and heavy
             refrigeration units for uncalibrated load draws.";
        } elseif ($utilityType === 'WATER') {
            $aiRecommendation = "AI detected a {$spikePercentage}% water volume anomaly. High probability of underground pipe seepage, irrigation valve failure,
             or leaking flush seals.";
        } else {
            $aiRecommendation = "AI detected a {$spikePercentage}% gas consumption spike. Inspect kitchen range manifold gaskets and water heater pilot flames for 
            continuous micro-burns.";
        }

        // Insert Alert
        $alertStmt = $pdo->prepare("
            INSERT INTO alerts (home_id, alert_type, message, severity, status, timestamp)
            VALUES (?, 'USAGE_SPIKE_ANOMALY', ?, 'HIGH', 'UNREAD', NOW())
        ");
        $alertMsg = "ANOMALOUS {$utilityType} SPIKE (+{$spikePercentage}%): Logged {$unitsConsumed} units vs baseline {$avgHistoric} units.";
        $alertStmt->execute([$homeId, $alertMsg]);

        // Insert AI Result
        $aiStmt = $pdo->prepare("
            INSERT INTO ai_results (home_id, detected_pattern, anomaly_score, recommendation, timestamp)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $aiStmt->execute([$homeId, "{$utilityType} Usage Spike (+{$spikePercentage}%)", $anomalyScore, $aiRecommendation]);
    }

    // Save or Update Monthly Bill
    if ($existingBill) {
        $updBill = $pdo->prepare("
            UPDATE monthly_bills 
            SET total_energy_kwh = ?, total_water_liters = ?, total_bill_lkr = ?, bill_status = ? 
            WHERE id = ?
        ");
        $updBill->execute([$newTotalKwh, $newTotalWater, $newTotalBill, $currentBillStatus, $existingBill['id']]);
    } else {
        $insBill = $pdo->prepare("
            INSERT INTO monthly_bills (home_id, billing_month, total_energy_kwh, total_water_liters, total_bill_lkr, bill_status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, NOW())
        ");
        $insBill->execute([$homeId, $billingMonth, $newTotalKwh, $newTotalWater, $newTotalBill, $currentBillStatus]);
    }

    $pdo->commit();

    // Fetch refreshed trends to immediately return to caller
    $updatedTrends = fetchHistoricalTrends($pdo, $homeId, $trendRange);

    jsonResponse([
        'status' => 'success',
        'message' => "Successfully calculated and added {$unitsConsumed} {$utilityType} units to monthly bill!",
        'new_entry' => [
            'reading_id' => $readingId,
            'utility_type' => $utilityType,
            'previous_reading' => $previousReading,
            'current_reading' => $currentReading,
            'units_consumed' => $unitsConsumed,
            'added_cost_lkr' => $calculatedCost,
            'tariff_rate' => $rate,
            'reading_date' => $readingDate
        ],
        'cumulative_bill' => [
            'billing_month' => $billingMonth,
            'prior_bill_lkr' => $priorMonthBillLkr,
            'cumulative_total_kwh' => $newTotalKwh,
            'cumulative_total_water_liters' => $newTotalWater,
            'cumulative_total_bill_lkr' => $newTotalBill,
            'bill_status' => $currentBillStatus
        ],
        'ai_analysis' => [
            'anomaly_detected' => $anomalyDetected,
            'spike_percentage' => $spikePercentage,
            'anomaly_score' => $anomalyScore,
            'recommendation' => $aiRecommendation
        ],
        'updated_trends' => $updatedTrends
    ]);

} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Calculate Bill Error: " . $e->getMessage());
    jsonResponse(['status' => 'error', 'message' => 'Failed to process meter reading: ' . $e->getMessage()], 500);
}
