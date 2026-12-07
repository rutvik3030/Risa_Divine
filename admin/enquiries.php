<?php
// admin/enquiries.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// 1. Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Handle Status Update
    if (isset($_POST['update_status'])) {
        $id = (int)$_POST['id'];
        $status = $_POST['status'];
        
        if (in_array($status, ['new', 'contacted', 'converted', 'closed'])) {
            $stmt = $conn->prepare("UPDATE enquiries SET status = ? WHERE id = ?");
            $stmt->bind_param('si', $status, $id);
            $stmt->execute();
            $message = "Enquiry status updated successfully.";
            $messageType = "success";
        }
    }

    // Handle Delete
    if (isset($_POST['delete_enquiry'])) {
        $id = (int)$_POST['id'];
        $stmt = $conn->prepare("DELETE FROM enquiries WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $message = "Enquiry deleted successfully.";
        $messageType = "success";
    }

    // Handle Manual Add Lead
    if (isset($_POST['create_manual_lead'])) {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $company = trim($_POST['company'] ?? '');
        
        $source = trim($_POST['source'] ?? 'Manual');
        $service = trim($_POST['service'] ?? 'Not Selected');
        
        $message_text = trim($_POST['message'] ?? '');

        if ($name !== '' && $phone !== '') {
            $stmt = $conn->prepare("
                INSERT INTO enquiries (name, email, phone, city, company, service, message) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $final_service = $service . " (" . $source . ")";
            
            $stmt->bind_param('sssssss', $name, $email, $phone, $city, $company, $final_service, $message_text);
            
            if ($stmt->execute()) {
                $message = "Manual lead added successfully!";
                $messageType = "success";
            } else {
                $message = "Error adding lead.";
                $messageType = "error";
            }
        } else {
            $message = "Name and Phone are required.";
            $messageType = "error";
        }
    }
}

// 2. Fetch Top Service
$topServiceQuery = $conn->query("
    SELECT service, COUNT(*) as count 
    FROM enquiries 
    WHERE service IS NOT NULL AND service != '' 
    GROUP BY service 
    ORDER BY count DESC 
    LIMIT 1
")->fetch_assoc();

$top_service_name = $topServiceQuery ? $topServiceQuery['service'] : 'N/A';
$top_service_count = $topServiceQuery ? $topServiceQuery['count'] : 0;

// 3. Build the Search & Filter Query
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');

$sql = "SELECT * FROM enquiries WHERE 1=1";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (name LIKE ? OR email LIKE ? OR company LIKE ? OR city LIKE ? OR phone LIKE ?)";
    $searchWildcard = "%" . $search . "%";
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $types .= 'sssss';
}

if ($status_filter !== '') {
    $sql .= " AND status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if ($start_date !== '' && $end_date !== '') {
    $sql .= " AND DATE(created_at) >= ? AND DATE(created_at) <= ?";
    $params[] = $start_date;
    $params[] = $end_date;
    $types .= 'ss';
} elseif ($start_date !== '') {
    $sql .= " AND DATE(created_at) >= ?";
    $params[] = $start_date;
    $types .= 's';
} elseif ($end_date !== '') {
    $sql .= " AND DATE(created_at) <= ?";
    $params[] = $end_date;
    $types .= 's';
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$enquiries = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 4. Handle CSV Download
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=enquiries_report_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Date', 'Name', 'Email', 'Phone', 'City', 'Company', 'Source/Service', 'Payment Pref', 'Status', 'Message']);
    
    foreach ($enquiries as $enq) {
        fputcsv($output, [
            $enq['id'],
            date('d M Y, h:i A', strtotime($enq['created_at'])),
            $enq['name'],
            $enq['email'],
            $enq['phone'],
            $enq['city'],
            $enq['company'],
            $enq['service'],
            $enq['payment_preference'],
            ucfirst($enq['status']),
            $enq['message']
        ]);
    }
    fclose($output);
    exit;
}

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Enquiries & Leads</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Manage, track, and convert your agency's incoming leads.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" onclick="openAddLeadModal()" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> Add Manual Lead
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?> animate-fade-up" style="animation-delay: 0.15s; background: rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.15); border: 1px solid rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.3); color: <?= $messageType === 'success' ? '#34d399' : '#f87171' ?>; border-radius: 8px;">
        <i class="fa-solid <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<!-- Top Insight Banner -->
<div class="glass-panel p-3 mb-4 animate-fade-up d-flex align-items-center gap-3" style="animation-delay: 0.2s; background: linear-gradient(135deg, rgba(139, 92, 246, 0.1), rgba(59, 130, 246, 0.1)); border-color: rgba(139, 92, 246, 0.2);">
    <div style="background: rgba(139, 92, 246, 0.2); color: var(--accent-purple); width: 40px; height: 40px; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 18px;">
        <i class="fa-solid fa-chart-line"></i>
    </div>
    <div>
        <h6 style="color: white; margin: 0; font-weight: 700;">Top Performing Service</h6>
        <p style="color: var(--text-secondary); font-size: 13px; margin: 0;">You get the most leads from <strong style="color: var(--accent-purple);"><?= htmlspecialchars($top_service_name) ?></strong> (<?= $top_service_count ?> total enquiries).</p>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.3s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, phone, email, company...">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Status</label>
            <select name="status" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                <option value="" style="background: #18181b; color: white;">All Statuses</option>
                <option value="new" <?= $status_filter === 'new' ? 'selected' : '' ?> style="background: #18181b; color: white;">New</option>
                <option value="contacted" <?= $status_filter === 'contacted' ? 'selected' : '' ?> style="background: #18181b; color: white;">Contacted</option>
                <option value="converted" <?= $status_filter === 'converted' ? 'selected' : '' ?> style="background: #18181b; color: white;">Converted</option>
                <option value="closed" <?= $status_filter === 'closed' ? 'selected' : '' ?> style="background: #18181b; color: white;">Closed</option>
            </select>
        </div>

        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">From Date</label>
            <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">To Date</label>
            <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>

        <div class="col-6 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search || $status_filter || $start_date || $end_date): ?>
                <a href="enquiries.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;" title="Clear Filters"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>

    <div class="d-flex justify-content-end mt-3 border-top pt-3" style="border-color: var(--border-color) !important;">
        <a href="?download=csv&search=<?= urlencode($search) ?>&status=<?= urlencode($status_filter) ?>&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>" class="btn btn-sm btn-outline-success">
            <i class="fa-solid fa-file-csv"></i> Export to CSV
        </a>
    </div>
</div>

<!-- Data Table -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.4s;">
    <?php if (count($enquiries) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-inbox fa-3x mb-3" style="color: #334155;"></i>
            <p>No enquiries found matching your criteria.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Date</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Client Details</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Source / Service</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Status</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($enquiries as $enq): 
                        $status = strtolower($enq['status']);
                        
                        // Status badge colors
                        $badgeBg = 'rgba(148, 163, 184, 0.15)'; $badgeColor = '#cbd5e1'; $badgeBorder = 'rgba(148, 163, 184, 0.3)';
                        if ($status === 'new') { $badgeBg = 'rgba(139, 92, 246, 0.15)'; $badgeColor = '#c4b5fd'; $badgeBorder = 'rgba(139, 92, 246, 0.3)'; }
                        if ($status === 'contacted') { $badgeBg = 'rgba(59, 130, 246, 0.15)'; $badgeColor = '#93c5fd'; $badgeBorder = 'rgba(59, 130, 246, 0.3)'; }
                        if ($status === 'converted') { $badgeBg = 'rgba(16, 185, 129, 0.15)'; $badgeColor = '#6ee7b7'; $badgeBorder = 'rgba(16, 185, 129, 0.3)'; }

                        // WhatsApp check
                        $isWhatsApp = (stripos($enq['service'] ?? '', 'whatsapp') !== false);
                        $serviceColor = $isWhatsApp ? '#25D366' : '#93c5fd';
                        $serviceIcon = $isWhatsApp ? 'fa-brands fa-whatsapp' : 'fa-solid fa-gear';
                        
                        $enqJson = htmlspecialchars(json_encode($enq), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td style="padding: 16px; white-space: nowrap;">
                            <div style="font-size: 13px; color: white; font-weight: 500;"><?= date('d M Y', strtotime($enq['created_at'])) ?></div>
                            <div style="font-size: 11px; color: var(--text-secondary);"><?= date('h:i A', strtotime($enq['created_at'])) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 36px; height: 36px; background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); font-weight: 700;">
                                    <?= strtoupper(substr($enq['name'], 0, 1)) ?>
                                </div>
                                <div>
                                    <div style="font-weight: 600; font-size: 14px; color: white;"><?= htmlspecialchars($enq['name']) ?></div>
                                    <div style="font-size: 12px; color: var(--text-secondary);"><?= htmlspecialchars($enq['company'] ?? 'Individual') ?></div>
                                </div>
                            </div>
                        </td>
                        <td style="padding: 16px;">
                            <span style="background: rgba(255,255,255,0.05); color: <?= $serviceColor ?>; padding: 4px 8px; border-radius: 6px; font-size: 12px; font-weight: 500; border: 1px solid rgba(255,255,255,0.1);">
                                <i class="<?= $serviceIcon ?> me-1"></i> <?= htmlspecialchars($enq['service'] ?? 'N/A') ?>
                            </span>
                        </td>
                        <td style="padding: 16px;">
                            <span class="badge rounded-pill" style="background: <?= $badgeBg ?>; color: <?= $badgeColor ?>; border: 1px solid <?= $badgeBorder ?>; font-size: 11px; font-weight: 600;">
                                <?= ucfirst($status) ?>
                            </span>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openDrawer(<?= $enqJson ?>)">
                                <i class="fa-solid fa-eye me-1"></i> View
                            </button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Slide-out Drawer (View Details) -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer(event)">
    <div class="drawer-content" id="drawerContent" onclick="event.stopPropagation()">
        
        <div class="d-flex justify-content-between align-items-center mb-4 pb-3" style="border-bottom: 1px solid var(--border-color);">
            <div>
                <h4 class="mb-1" style="color: white; font-weight: 700;" id="d_name">Client Name</h4>
                <div style="color: var(--text-secondary); font-size: 13px;" id="d_date">Date</div>
            </div>
            <button class="btn-close btn-close-white" onclick="closeDrawer(event)"></button>
        </div>

        <!-- Contact Info -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Contact Information</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div><i class="fa-solid fa-envelope me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_email"></span></div>
                <div><i class="fa-solid fa-phone me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_phone"></span></div>
                <div><i class="fa-solid fa-location-dot me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_city"></span></div>
                <div><i class="fa-solid fa-building me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_company"></span></div>
            </div>
        </div>

        <!-- Source & Payment -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Source & Payment</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div><i class="fa-solid fa-bullseye me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_service"></span></div>
                <div><i class="fa-solid fa-credit-card me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_payment"></span></div>
            </div>
        </div>

        <!-- Message -->
        <div class="p-3 mb-4 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-left: 3px solid var(--accent-blue);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px;">Message / Goal</h6>
            <div style="font-size: 14px; color: #cbd5e1; line-height: 1.6;" id="d_message"></div>
        </div>

        <!-- Actions -->
        <div class="mt-auto pt-3 border-top" style="border-color: var(--border-color) !important;">
            <form method="post" class="d-flex gap-2 mb-3">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="d_id">
                <select name="status" id="d_status_select" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                    <option value="new" style="background: #18181b;">New</option>
                    <option value="contacted" style="background: #18181b;">Contacted</option>
                    <option value="converted" style="background: #18181b;">Converted</option>
                    <option value="closed" style="background: #18181b;">Closed</option>
                </select>
                <button type="submit" name="update_status" class="btn btn-primary" style="background: var(--accent-blue); border: none; white-space: nowrap;">Update Status</button>
            </form>

            <form method="post" onsubmit="return confirm('Delete this enquiry permanently?');">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="d_delete_id">
                <button type="submit" name="delete_enquiry" class="btn btn-outline-danger w-100">
                    <i class="fa-solid fa-trash-can me-1"></i> Delete Enquiry
                </button>
            </form>
        </div>
    </div>
</div>

<!-- Modal (Add Manual Lead) -->
<div class="drawer-overlay" id="addLeadModal" style="justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-panel p-4 w-100" style="max-width: 600px; background: #18181b; border-color: rgba(255,255,255,0.1); position: relative; max-height: 90vh; overflow-y: auto;">
        <button class="btn-close btn-close-white position-absolute" style="top: 20px; right: 20px;" onclick="closeAddLeadModal()"></button>
        
        <h3 class="mb-1" style="color: white; font-weight: 700;">Add Manual Lead</h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 24px;">Manually add a lead from WhatsApp, Phone Call, or a Walk-in.</p>

        <form method="post">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Full Name *</label>
                    <input type="text" name="name" class="form-control" required placeholder="e.g. Rahul Sharma" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
                
                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Phone Number *</label>
                    <input type="text" name="phone" class="form-control" required placeholder="+91 98765 43210" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Email (Optional)</label>
                    <input type="email" name="email" class="form-control" placeholder="rahul@company.com" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">City (Optional)</label>
                    <input type="text" name="city" class="form-control" placeholder="e.g. Mumbai" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Company (Optional)</label>
                    <input type="text" name="company" class="form-control" placeholder="Company name" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Lead Source *</label>
                    <select name="source" class="form-select" required style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="WhatsApp" style="background: #18181b;">WhatsApp (Manual)</option>
                        <option value="Phone Call" style="background: #18181b;">Phone Call</option>
                        <option value="Walk-in" style="background: #18181b;">Walk-in</option>
                        <option value="Instagram" style="background: #18181b;">Instagram DM</option>
                        <option value="Other" style="background: #18181b;">Other</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Service Required *</label>
                    <select name="service" class="form-select" required style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" disabled selected style="background: #18181b;">Select a service...</option>
                        <option value="Website Design & Development" style="background: #18181b;">Website Design & Development</option>
                        <option value="Social Media Management" style="background: #18181b;">Social Media Management</option>
                        <option value="SEO & Online Visibility" style="background: #18181b;">SEO & Online Visibility</option>
                        <option value="Digital Advertising" style="background: #18181b;">Digital Advertising</option>
                        <option value="WhatsApp Marketing" style="background: #18181b;">WhatsApp Marketing</option>
                        <option value="Brand Identity" style="background: #18181b;">Brand Identity</option>
                        <option value="Not Sure Yet" style="background: #18181b;">Not Sure Yet</option>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Notes / Message</label>
                    <textarea name="message" rows="3" class="form-control" placeholder="What did they ask for?" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;"></textarea>
                </div>
            </div>
            
            <button type="submit" name="create_manual_lead" class="btn btn-primary w-100 mt-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-plus-circle me-1"></i> Save Lead
            </button>
        </form>
    </div>
</div>

<!-- Custom CSS for Drawer to match glassmorphism -->
<style>
    .drawer-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 1050; justify-content: flex-end; backdrop-filter: blur(4px); }
    .drawer-content { background: #18181b; width: 100%; max-width: 480px; height: 100%; padding: 30px; overflow-y: auto; border-left: 1px solid var(--border-color); box-shadow: -10px 0 30px rgba(0,0,0,0.5); display: flex; flex-direction: column; animation: slideIn 0.3s cubic-bezier(0.16, 1, 0.3, 1) forwards; }
    @keyframes slideIn { from { transform: translateX(100%); } to { transform: translateX(0); } }
</style>

<script>
    // Drawer Logic
    function openDrawer(data) {
        document.getElementById('d_name').innerText = data.name;
        document.getElementById('d_date').innerText = new Date(data.created_at).toLocaleString();
        document.getElementById('d_email').innerText = data.email || 'N/A';
        document.getElementById('d_phone').innerText = data.phone || 'N/A';
        document.getElementById('d_city').innerText = data.city || 'N/A';
        document.getElementById('d_company').innerText = data.company || 'N/A';
        document.getElementById('d_service').innerText = data.service || 'N/A';
        document.getElementById('d_payment').innerText = data.payment_preference || 'N/A';
        document.getElementById('d_message').innerText = data.message || 'No message provided.';

        document.getElementById('d_id').value = data.id;
        document.getElementById('d_delete_id').value = data.id;
        
        // Handle status select value safely
        const statusSelect = document.getElementById('d_status_select');
        const statusVal = data.status.toLowerCase();
        if(['new', 'contacted', 'converted', 'closed'].includes(statusVal)){
            statusSelect.value = statusVal;
        } else {
            statusSelect.value = 'new';
        }

        document.getElementById('drawerOverlay').style.display = 'flex';
    }

    function closeDrawer(event) {
        if (event.target.id === 'drawerOverlay' || event.target.classList.contains('btn-close')) {
            document.getElementById('drawerOverlay').style.display = 'none';
        }
    }

    // Modal Logic (Add Lead)
    function openAddLeadModal() {
        document.getElementById('addLeadModal').style.display = 'flex';
    }

    function closeAddLeadModal() {
        document.getElementById('addLeadModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var drawer = document.getElementById('drawerOverlay');
        var modal = document.getElementById('addLeadModal');
        if (event.target == drawer) { drawer.style.display = 'none'; }
        if (event.target == modal) { modal.style.display = 'none'; }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>