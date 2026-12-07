<?php
// admin/payment_record.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// --- 1. Handle New Payment Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_payment'])) {
    csrf_check();

    $project_id = (int)$_POST['project_id'];
    $amount = (float)$_POST['amount'];
    $method = $_POST['method'];
    $reference = trim($_POST['reference'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $recorded_by = (int)$_SESSION['user']['id'];

    if ($project_id > 0 && $amount > 0) {
        $stmt = $conn->prepare("
            INSERT INTO payments (project_id, amount, method, reference, notes, recorded_by) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param('idsssi', $project_id, $amount, $method, $reference, $notes, $recorded_by);
        
        if ($stmt->execute()) {
            $message = "Payment of ₹" . number_format($amount, 2) . " recorded successfully!";
            $messageType = "success";
        } else {
            $message = "Error recording payment.";
            $messageType = "error";
        }
    } else {
        $message = "Please select a project and enter a valid amount.";
        $messageType = "error";
    }
}

// --- 2. Handle Payment Deletion ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_payment'])) {
    csrf_check();
    $id = (int)$_POST['id'];
    $stmt = $conn->prepare("DELETE FROM payments WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $message = "Payment record deleted.";
    $messageType = "success";
}

// --- 3. Fetch Projects AND Client Names for the Dropdown ---
$projectsQuery = "
    SELECT p.id, p.title, c.name AS client_name 
    FROM projects p 
    LEFT JOIN clients c ON p.client_id = c.id 
    WHERE p.status != 'cancelled' 
    ORDER BY p.title ASC
";
$projects = $conn->query($projectsQuery)->fetch_all(MYSQLI_ASSOC);

$selected_project = isset($_GET['project_id']) ? (int)$_GET['project_id'] : '';

// --- 4. Build the Search & Date Filter Query ---
$search = trim($_GET['search'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');

$sql = "
    SELECT p.*, pr.title AS project_title, c.name AS client_name, u.name AS staff_name
    FROM payments p
    JOIN projects pr ON p.project_id = pr.id
    LEFT JOIN clients c ON pr.client_id = c.id
    LEFT JOIN users u ON p.recorded_by = u.id
    WHERE 1=1
";

$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (pr.title LIKE ? OR c.name LIKE ? OR p.reference LIKE ? OR p.notes LIKE ?)";
    $searchWildcard = "%" . $search . "%";
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $types .= 'ssss';
}

if ($start_date !== '' && $end_date !== '') {
    $sql .= " AND DATE(p.paid_at) >= ? AND DATE(p.paid_at) <= ?";
    $params[] = $start_date;
    $params[] = $end_date;
    $types .= 'ss';
} elseif ($start_date !== '') {
    $sql .= " AND DATE(p.paid_at) >= ?";
    $params[] = $start_date;
    $types .= 's';
} elseif ($end_date !== '') {
    $sql .= " AND DATE(p.paid_at) <= ?";
    $params[] = $end_date;
    $types .= 's';
}

$sql .= " ORDER BY p.paid_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$payments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// --- 5. Handle CSV Download ---
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=payment_history_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Date & Time', 'Project', 'Client', 'Method', 'Reference', 'Notes', 'Amount (INR)', 'Recorded By']);
    
    foreach ($payments as $pay) {
        fputcsv($output, [
            date('d M Y, h:i A', strtotime($pay['paid_at'])),
            $pay['project_title'],
            $pay['client_name'] ?? 'N/A',
            strtoupper($pay['method']),
            $pay['reference'] ?? '',
            $pay['notes'] ?? '',
            $pay['amount'],
            $pay['staff_name'] ?? 'System'
        ]);
    }
    
    fclose($output);
    exit;
}

// --- 6. Fetch Summary Stats ---
$totalCollected = 0;
$monthCollected = 0;
$currentMonth = date('Y-m');
foreach ($payments as $pay) {
    $totalCollected += (float)$pay['amount'];
    if (date('Y-m', strtotime($pay['paid_at'])) === $currentMonth) {
        $monthCollected += (float)$pay['amount'];
    }
}

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Payment Ledger</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Record and track all incoming payments from your clients.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="?download=csv&search=<?= urlencode($search) ?>&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>" class="btn btn-outline-success rounded-pill px-4" style="font-weight: 600;">
            <i class="fa-solid fa-file-csv me-1"></i> Export CSV
        </a>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?> animate-fade-up" style="animation-delay: 0.15s; background: rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.15); border: 1px solid rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.3); color: <?= $messageType === 'success' ? '#34d399' : '#f87171' ?>; border-radius: 8px;">
        <i class="fa-solid <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<!-- Quick Stats -->
<div class="row g-4 mb-4 animate-fade-up" style="animation-delay: 0.2s;">
    <div class="col-md-6 col-lg-4">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(16, 185, 129, 0.15); color: var(--accent-green); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-wallet"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">Total Collected</div>
                <div style="color: white; font-size: 20px; font-weight: 800;">₹<?= number_format($totalCollected, 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-4">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-calendar-check"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">This Month</div>
                <div style="color: white; font-size: 20px; font-weight: 800;">₹<?= number_format($monthCollected, 2) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Record Payment Form -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.25s;">
    <h5 class="mb-3" style="color: white; font-weight: 700;"><i class="fa-solid fa-plus-circle me-2" style="color: var(--accent-blue);"></i> Record New Payment</h5>
    
    <form method="post">
        <?= csrf_field() ?>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Select Project *</label>
                <select name="project_id" class="form-select" required style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                    <option value="" style="background: #18181b;">-- Choose Project --</option>
                    <?php foreach ($projects as $proj): ?>
                        <option value="<?= $proj['id'] ?>" <?= $selected_project == $proj['id'] ? 'selected' : '' ?> style="background: #18181b;">
                            <?= htmlspecialchars($proj['title']) ?> (Client: <?= htmlspecialchars($proj['client_name'] ?? 'No Client') ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="col-md-6">
                <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Amount Received (₹) *</label>
                <input type="number" name="amount" step="0.01" min="1" required placeholder="0.00" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
            </div>
            
            <div class="col-md-6">
                <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Payment Method</label>
                <select name="method" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                    <option value="upi" style="background: #18181b;">UPI</option>
                    <option value="bank" style="background: #18181b;">Bank Transfer</option>
                    <option value="cash" style="background: #18181b;">Cash</option>
                    <option value="card" style="background: #18181b;">Credit/Debit Card</option>
                    <option value="other" style="background: #18181b;">Other</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Transaction Reference</label>
                <input type="text" name="reference" placeholder="e.g. TXN123456789" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
            </div>

            <div class="col-md-6">
                <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Notes (Optional)</label>
                <input type="text" name="notes" placeholder="e.g. Advance payment" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
            </div>
        </div>
        
        <div class="mt-4">
            <button type="submit" name="add_payment" class="btn btn-primary px-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-check-circle me-1"></i> Save Payment
            </button>
        </div>
    </form>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.3s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Project, client, reference...">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">From</label>
            <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">To</label>
            <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>

        <div class="col-12 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search || $start_date || $end_date): ?>
                <a href="payment_record.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;" title="Clear Filters"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Data Table -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.4s;">
    <?php if (count($payments) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-receipt fa-3x mb-3" style="color: #334155;"></i>
            <p>No payment records found.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Date</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Project & Client</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Method / Ref</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Amount</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($payments as $pay): ?>
                    <tr>
                        <td style="padding: 16px; white-space: nowrap;">
                            <div style="font-size: 13px; color: white; font-weight: 500;"><?= date('d M Y', strtotime($pay['paid_at'])) ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);"><?= date('h:i A', strtotime($pay['paid_at'])) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-weight: 600; font-size: 14px; color: white;"><?= htmlspecialchars($pay['project_title']) ?></div>
                            <div style="font-size: 12px; color: var(--accent-blue);"><i class="fa-solid fa-user me-1"></i> <?= htmlspecialchars($pay['client_name'] ?? 'No Client') ?></div>
                            <?php if ($pay['notes']): ?>
                                <div style="font-size: 11px; color: var(--text-secondary); margin-top: 4px;"><i class="fa-solid fa-sticky-note me-1"></i> <?= htmlspecialchars($pay['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 16px;">
                            <span class="badge" style="background: rgba(255,255,255,0.05); color: var(--text-secondary); border: 1px solid var(--border-color); font-size: 11px; text-transform: uppercase;">
                                <?= htmlspecialchars($pay['method']) ?>
                            </span>
                            <?php if ($pay['reference']): ?>
                                <div style="font-size: 11px; color: var(--text-secondary); margin-top: 4px;">Ref: <?= htmlspecialchars($pay['reference']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 16px; color: #34d399; font-weight: 800;">₹<?= number_format((float)$pay['amount'], 2) ?></div>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <form method="post" onsubmit="return confirm('Delete this payment? Project balance will update.');" style="margin:0;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="id" value="<?= $pay['id'] ?>">
                                <button type="submit" name="delete_payment" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                    <i class="fa-solid fa-trash-can"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>