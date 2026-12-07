<?php
// admin/invoices.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// 1. Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Handle Invoice Creation
    if (isset($_POST['create_invoice'])) {
        $client_id = (int)$_POST['client_id'];
        $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
        $invoice_date = $_POST['invoice_date'];
        $due_date = $_POST['due_date'];
        $subtotal = (float)$_POST['subtotal'];
        $tax_rate = (float)$_POST['tax_rate'];
        $notes = trim($_POST['notes'] ?? '');

        // Calculate Totals
        $tax_amount = $subtotal * ($tax_rate / 100);
        $total_amount = $subtotal + $tax_amount;

        // Generate Auto Invoice Number (e.g., INV-2023-0001)
        $year = date('Y');
        $stmt = $conn->prepare("SELECT COUNT(*) FROM invoices WHERE YEAR(created_at) = ?");
        $stmt->bind_param('s', $year);
        $stmt->execute();
        $count = $stmt->get_result()->fetch_row()[0] + 1;
        $invoice_number = "INV-" . $year . "-" . str_pad((string)$count, 4, '0', STR_PAD_LEFT);

        if ($subtotal > 0 && $client_id > 0) {
            $stmt = $conn->prepare("
                INSERT INTO invoices (invoice_number, client_id, project_id, invoice_date, due_date, subtotal, tax_amount, total_amount, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('siissddds', $invoice_number, $client_id, $project_id, $invoice_date, $due_date, $subtotal, $tax_amount, $total_amount, $notes);
            
            if ($stmt->execute()) {
                $message = "Invoice $invoice_number generated successfully!";
                $messageType = "success";
            } else {
                $message = "Error creating invoice: " . $conn->error;
                $messageType = "error";
            }
        } else {
            $message = "Please select a client and enter a valid amount.";
            $messageType = "error";
        }
    }

    // Handle Delete
    if (isset($_POST['delete_invoice'])) {
        $id = (int)$_POST['id'];
        $stmt = $conn->prepare("DELETE FROM invoices WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $message = "Invoice deleted successfully.";
        $messageType = "success";
    }
}

// 2. Fetch Clients & Projects for Dropdowns
$clients = $conn->query("SELECT id, name FROM clients ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$projects = $conn->query("SELECT id, title, client_id FROM projects ORDER BY title ASC")->fetch_all(MYSQLI_ASSOC);

// 3. Build Search Query
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');

$sql = "
    SELECT i.*, c.name AS client_name, p.title AS project_title 
    FROM invoices i 
    LEFT JOIN clients c ON i.client_id = c.id 
    LEFT JOIN projects p ON i.project_id = p.id 
    WHERE 1=1
";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (i.invoice_number LIKE ? OR c.name LIKE ? OR p.title LIKE ?)";
    $searchWildcard = "%" . $search . "%";
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $types .= 'sss';
}

if ($status_filter !== '') {
    $sql .= " AND i.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

$sql .= " ORDER BY i.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$invoices = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 4. Fetch Summary Stats
$total_revenue = 0;
$pending_amount = 0;
foreach ($invoices as $inv) {
    $total_revenue += (float)$inv['total_amount'];
    if ($inv['status'] !== 'paid') {
        $pending_amount += (float)$inv['total_amount'];
    }
}

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Invoices</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Generate and manage client billing.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" onclick="openInvoiceModal()" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> Create Invoice
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?> animate-fade-up" style="animation-delay: 0.15s; background: rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.15); border: 1px solid rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.3); color: <?= $messageType === 'success' ? '#34d399' : '#f87171' ?>; border-radius: 8px;">
        <i class="fa-solid <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<!-- Quick Stats -->
<div class="row g-4 mb-4 animate-fade-up" style="animation-delay: 0.2s;">
    <div class="col-md-6 col-lg-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-file-invoice"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">Total Invoiced</div>
                <div style="color: white; font-size: 20px; font-weight: 800;">₹<?= number_format($total_revenue, 2) ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(245, 158, 11, 0.15); color: var(--accent-orange); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">Pending Amount</div>
                <div style="color: white; font-size: 20px; font-weight: 800;">₹<?= number_format($pending_amount, 2) ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.3s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-5">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Invoice #, client, or project...">
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Status</label>
            <select name="status" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                <option value="" style="background: #18181b; color: white;">All Statuses</option>
                <option value="unpaid" <?= $status_filter === 'unpaid' ? 'selected' : '' ?> style="background: #18181b; color: white;">Unpaid</option>
                <option value="partial" <?= $status_filter === 'partial' ? 'selected' : '' ?> style="background: #18181b; color: white;">Partial</option>
                <option value="paid" <?= $status_filter === 'paid' ? 'selected' : '' ?> style="background: #18181b; color: white;">Paid</option>
                <option value="overdue" <?= $status_filter === 'overdue' ? 'selected' : '' ?> style="background: #18181b; color: white;">Overdue</option>
            </select>
        </div>

        <div class="col-6 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search || $status_filter): ?>
                <a href="invoices.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;" title="Clear Filters"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Data Table -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.4s;">
    <?php if (count($invoices) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-file-invoice-dollar fa-3x mb-3" style="color: #334155;"></i>
            <p>No invoices found. Create your first invoice!</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Invoice #</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Client / Project</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Amount</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Dates</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Status</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoices as $inv): 
                        // Status Badge Colors
                        $status = strtolower($inv['status']);
                        $badgeBg = 'rgba(148, 163, 184, 0.15)'; $badgeColor = '#cbd5e1'; $badgeBorder = 'rgba(148, 163, 184, 0.3)';
                        if ($status === 'unpaid') { $badgeBg = 'rgba(239, 68, 68, 0.15)'; $badgeColor = '#f87171'; $badgeBorder = 'rgba(239, 68, 68, 0.3)'; }
                        if ($status === 'partial') { $badgeBg = 'rgba(245, 158, 11, 0.15)'; $badgeColor = '#fbbf24'; $badgeBorder = 'rgba(245, 158, 11, 0.3)'; }
                        if ($status === 'paid') { $badgeBg = 'rgba(16, 185, 129, 0.15)'; $badgeColor = '#34d399'; $badgeBorder = 'rgba(16, 185, 129, 0.3)'; }
                        if ($status === 'overdue') { $badgeBg = 'rgba(220, 38, 38, 0.15)'; $badgeColor = '#ef4444'; $badgeBorder = 'rgba(220, 38, 38, 0.3)'; }

                        $invData = [
                            'invoice_number' => $inv['invoice_number'],
                            'client_name' => $inv['client_name'] ?? 'Unknown Client',
                            'project_title' => $inv['project_title'] ?? 'No Project',
                            'invoice_date' => date('d M Y', strtotime($inv['invoice_date'])),
                            'due_date' => date('d M Y', strtotime($inv['due_date'])),
                            'subtotal' => (float)$inv['subtotal'],
                            'tax_amount' => (float)$inv['tax_amount'],
                            'total_amount' => (float)$inv['total_amount'],
                            'status' => ucfirst($status),
                            'notes' => $inv['notes'] ?? ''
                        ];
                        $invJson = htmlspecialchars(json_encode($invData), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td style="padding: 16px;">
                            <div style="font-weight: 700; font-size: 14px; color: white;"><?= htmlspecialchars($inv['invoice_number']) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 14px; color: white; font-weight: 500;"><?= htmlspecialchars($inv['client_name'] ?? 'Unknown') ?></div>
                            <div style="font-size: 12px; color: var(--text-secondary);"><?= htmlspecialchars($inv['project_title'] ?? 'No Project') ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 14px; color: white; font-weight: 700;">₹<?= number_format((float)$inv['total_amount'], 2) ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);">Tax: ₹<?= number_format((float)$inv['tax_amount'], 2) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 13px; color: white;"><i class="fa-regular fa-calendar me-1"></i> <?= date('d M Y', strtotime($inv['invoice_date'])) ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary); margin-top: 2px;">Due: <?= date('d M Y', strtotime($inv['due_date'])) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <span class="badge rounded-pill" style="background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; border: 1px solid <?= $badgeBorder ?>; font-size: 11px; font-weight: 600;">
                                <?= ucfirst($status) ?>
                            </span>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <div class="d-flex justify-content-end gap-2">
                                <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openDrawer(<?= $invJson ?>)">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                                <form method="post" onsubmit="return confirm('Delete this invoice?');" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= $inv['id'] ?>">
                                    <button type="submit" name="delete_invoice" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Slide-out Drawer (View Invoice) -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer(event)">
    <div class="drawer-content" id="drawerContent" onclick="event.stopPropagation()">
        
        <div class="d-flex justify-content-between align-items-center mb-4 pb-3" style="border-bottom: 1px solid var(--border-color);">
            <div>
                <h4 class="mb-1" style="color: white; font-weight: 700;" id="d_inv_num">INV-0000</h4>
                <div style="color: var(--text-secondary); font-size: 13px;" id="d_client">Client Name</div>
            </div>
            <button class="btn-close btn-close-white" onclick="closeDrawer(event)"></button>
        </div>

        <!-- Project & Dates -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Invoice Details</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div class="d-flex justify-content-between"><span>Project:</span> <span id="d_project" style="color: white; font-weight: 500;"></span></div>
                <div class="d-flex justify-content-between"><span>Invoice Date:</span> <span id="d_inv_date" style="color: white;"></span></div>
                <div class="d-flex justify-content-between"><span>Due Date:</span> <span id="d_due_date" style="color: white;"></span></div>
                <div class="d-flex justify-content-between"><span>Status:</span> <span id="d_status" style="font-weight: 700;"></span></div>
            </div>
        </div>

        <!-- Financial Breakdown -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Breakdown</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px;">
                <div class="d-flex justify-content-between"><span style="color: var(--text-secondary);">Subtotal:</span> <span id="d_subtotal" style="color: white;"></span></div>
                <div class="d-flex justify-content-between"><span style="color: var(--text-secondary);">Tax (GST):</span> <span id="d_tax" style="color: white;"></span></div>
                <div class="d-flex justify-content-between border-top pt-2 mt-1" style="border-color: var(--border-color) !important;">
                    <span style="color: white; font-weight: 700;">Total:</span> 
                    <span id="d_total" style="color: #34d399; font-weight: 800; font-size: 18px;"></span>
                </div>
            </div>
        </div>

        <!-- Notes -->
        <div class="p-3 mb-4 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-left: 3px solid var(--accent-purple);">
            <h6 style="color: var(--accent-purple); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px;">Notes</h6>
            <div style="font-size: 14px; color: #cbd5e1; line-height: 1.6;" id="d_notes"></div>
        </div>

        <!-- Actions -->
        <div class="mt-auto pt-3 border-top" style="border-color: var(--border-color) !important;">
            <div class="row g-2">
                <div class="col-6">
                    <button class="btn btn-outline-light w-100" onclick="window.print()">
                        <i class="fa-solid fa-print me-1"></i> Print
                    </button>
                </div>
                <div class="col-6">
                    <button class="btn btn-primary w-100" style="background: var(--accent-blue); border: none;" onclick="alert('Email feature coming soon!')">
                        <i class="fa-solid fa-envelope me-1"></i> Email
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal (Create Invoice) -->
<div class="drawer-overlay" id="invoiceModal" style="justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-panel p-4 w-100" style="max-width: 600px; background: #18181b; border-color: rgba(255,255,255,0.1); position: relative; max-height: 90vh; overflow-y: auto;">
        <button class="btn-close btn-close-white position-absolute" style="top: 20px; right: 20px;" onclick="closeInvoiceModal()"></button>
        
        <h3 class="mb-1" style="color: white; font-weight: 700;">Create Invoice</h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 24px;">Generate a new billing invoice for a client.</p>

        <form method="post">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Client *</label>
                    <select name="client_id" class="form-select" required style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" disabled selected style="background: #18181b;">Select Client...</option>
                        <?php foreach ($clients as $c): ?>
                            <option value="<?= $c['id'] ?>" style="background: #18181b;"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Project (Optional)</label>
                    <select name="project_id" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" style="background: #18181b;">-- No Project --</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= $p['id'] ?>" style="background: #18181b;"><?= htmlspecialchars($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Invoice Date *</label>
                    <input type="date" name="invoice_date" class="form-control" required value="<?= date('Y-m-d') ?>" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Due Date *</label>
                    <input type="date" name="due_date" class="form-control" required value="<?= date('Y-m-d', strtotime('+15 days')) ?>" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Subtotal (₹) *</label>
                    <input type="number" name="subtotal" step="0.01" min="1" class="form-control" required placeholder="10000.00" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Tax Rate (%)</label>
                    <select name="tax_rate" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="0" style="background: #18181b;">0% (Exempt)</option>
                        <option value="5" style="background: #18181b;">5%</option>
                        <option value="12" style="background: #18181b;">12%</option>
                        <option value="18" selected style="background: #18181b;">18% (Standard GST)</option>
                        <option value="28" style="background: #18181b;">28%</option>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Notes / Terms</label>
                    <textarea name="notes" rows="3" class="form-control" placeholder="Payment terms, bank details, etc." style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;"></textarea>
                </div>
            </div>
            
            <button type="submit" name="create_invoice" class="btn btn-primary w-100 mt-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-file-invoice-dollar me-1"></i> Generate Invoice
            </button>
        </form>
    </div>
</div>

<!-- Drawer CSS -->
<style>
    .drawer-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1050; justify-content: flex-end; backdrop-filter: blur(4px); }
    .drawer-content { background: #18181b; width: 100%; max-width: 480px; height: 100%; padding: 30px; overflow-y: auto; border-left: 1px solid var(--border-color); box-shadow: -10px 0 30px rgba(0,0,0,0.5); display: flex; flex-direction: column; animation: slideIn 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    @keyframes slideIn { from { transform: translateX(100%); } to { transform: translateX(0); } }
</style>

<script>
    // Drawer Logic
    function openDrawer(data) {
        document.getElementById('d_inv_num').innerText = data.invoice_number;
        document.getElementById('d_client').innerText = data.client_name;
        document.getElementById('d_project').innerText = data.project_title;
        document.getElementById('d_inv_date').innerText = data.invoice_date;
        document.getElementById('d_due_date').innerText = data.due_date;
        
        document.getElementById('d_subtotal').innerText = '₹' + data.subtotal.toLocaleString('en-IN', {minimumFractionDigits: 2});
        document.getElementById('d_tax').innerText = '₹' + data.tax_amount.toLocaleString('en-IN', {minimumFractionDigits: 2});
        document.getElementById('d_total').innerText = '₹' + data.total_amount.toLocaleString('en-IN', {minimumFractionDigits: 2});
        
        document.getElementById('d_notes').innerText = data.notes || 'No notes provided.';

        const statusEl = document.getElementById('d_status');
        statusEl.innerText = data.status;
        
        // Status Color Coding
        if (data.status === 'Paid') statusEl.style.color = '#34d399';
        else if (data.status === 'Unpaid') statusEl.style.color = '#f87171';
        else if (data.status === 'Partial') statusEl.style.color = '#fbbf24';
        else statusEl.style.color = '#ef4444';

        document.getElementById('drawerOverlay').style.display = 'flex';
    }

    function closeDrawer(event) {
        if (event.target.id === 'drawerOverlay' || event.target.classList.contains('btn-close')) {
            document.getElementById('drawerOverlay').style.display = 'none';
        }
    }

    // Modal Logic
    function openInvoiceModal() {
        document.getElementById('invoiceModal').style.display = 'flex';
    }

    function closeInvoiceModal() {
        document.getElementById('invoiceModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var drawer = document.getElementById('drawerOverlay');
        var modal = document.getElementById('invoiceModal');
        if (event.target == drawer) { drawer.style.display = 'none'; }
        if (event.target == modal) { modal.style.display = 'none'; }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>