<?php
// admin/clients.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// 1. Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Handle Manual Add Client
    if (isset($_POST['create_client'])) {
        $company = trim($_POST['company'] ?? '');
        $contact_name = trim($_POST['contact_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $gst = trim($_POST['gst'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $notes = trim($_POST['notes'] ?? '');

        if ($company !== '' && $contact_name !== '') {
            $stmt = $conn->prepare("
                INSERT INTO clients (company_name, contact_name, email, phone, gst_number, address, city, notes) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('ssssssss', $company, $contact_name, $email, $phone, $gst, $address, $city, $notes);
            
            if ($stmt->execute()) {
                $message = "Client added successfully!";
                $messageType = "success";
            } else {
                $message = "Error adding client: " . $conn->error;
                $messageType = "error";
            }
        } else {
            $message = "Company Name and Contact Name are required.";
            $messageType = "error";
        }
    }
}

// 2. Build the Search Query
$search = trim($_GET['search'] ?? '');

$sql = "SELECT * FROM clients WHERE 1=1";
$params = [];
$types = '';

if ($search !== '') {
    // Use COALESCE to safely search even if a column is null
    $sql .= " AND (COALESCE(company_name,'') LIKE ? OR COALESCE(contact_name,'') LIKE ? OR COALESCE(email,'') LIKE ? OR COALESCE(phone,'') LIKE ?)";
    $searchWildcard = "%" . $search . "%";
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $types .= 'ssss';
}

$sql .= " ORDER BY created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$clients = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 3. Fetch Summary Stats
$total_clients = count($clients);

// Safely check if projects table exists before querying it
$active_clients = 0;
$tableCheck = $conn->query("SHOW TABLES LIKE 'projects'");
if ($tableCheck && $tableCheck->num_rows > 0) {
    $active_clients = $conn->query("SELECT COUNT(DISTINCT client_id) FROM projects WHERE status IN ('pending', 'in_progress')")->fetch_row()[0] ?? 0;
}

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Clients Directory</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Manage your agency's clients, contacts, and billing details.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" onclick="openAddClientModal()" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> Add Client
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
                <i class="fa-solid fa-building"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">Total Clients</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $total_clients ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(16, 185, 129, 0.15); color: var(--accent-green); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-briefcase"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 13px; font-weight: 600;">Active Clients</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $active_clients ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.3s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-8">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search Clients</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search by company, name, email, or phone...">
            </div>
        </div>
        
        <div class="col-12 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search): ?>
                <a href="clients.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;" title="Clear Filters"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Data Table -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.4s;">
    <?php if (count($clients) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-users-slash fa-3x mb-3" style="color: #334155;"></i>
            <p>No clients found. Add your first client to get started!</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Company</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Contact Person</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Contact Info</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">GST Number</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($clients as $client): 
                        // SAFELY handle missing columns with fallbacks
                        $companyName = $client['company_name'] ?? $client['name'] ?? 'Unknown Company';
                        $contactName = $client['contact_name'] ?? $client['name'] ?? 'Unknown Contact';
                        $email = $client['email'] ?? '';
                        $phone = $client['phone'] ?? '';
                        $gst = $client['gst_number'] ?? '';
                        $city = $client['city'] ?? '';
                        $address = $client['address'] ?? '';
                        $notes = $client['notes'] ?? '';

                        // Safe JSON encoding
                        $clientData = [
                            'company_name' => $companyName,
                            'contact_name' => $contactName,
                            'email' => $email,
                            'phone' => $phone,
                            'gst_number' => $gst,
                            'city' => $city,
                            'address' => $address,
                            'notes' => $notes
                        ];
                        $clientJson = htmlspecialchars(json_encode($clientData), ENT_QUOTES, 'UTF-8');
                        
                        // Safe crc32 by forcing string conversion
                        $safeName = (string) $companyName; 
                        $colors = ['#3b82f6', '#8b5cf6', '#10b981', '#f59e0b', '#ef4444', '#06b6d4'];
                        $colorIndex = crc32($safeName) % count($colors);
                        $avatarColor = $colors[$colorIndex];
                    ?>
                    <tr>
                        <td style="padding: 16px;">
                            <div class="d-flex align-items-center gap-3">
                                <div class="rounded d-flex align-items-center justify-content-center" style="width: 40px; height: 40px; background: <?= $avatarColor ?>20; color: <?= $avatarColor ?>; font-weight: 700; font-size: 16px; border: 1px solid <?= $avatarColor ?>40;">
                                    <?= strtoupper(substr($safeName, 0, 1)) ?>
                                </div>
                                <div style="font-weight: 600; font-size: 14px; color: white;"><?= htmlspecialchars($safeName) ?></div>
                            </div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 14px; color: white; font-weight: 500;"><?= htmlspecialchars($contactName) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 13px; color: var(--text-secondary);"><i class="fa-solid fa-envelope me-1"></i> <?= htmlspecialchars($email ?: 'N/A') ?></div>
                            <div style="font-size: 13px; color: var(--text-secondary); margin-top: 4px;"><i class="fa-solid fa-phone me-1"></i> <?= htmlspecialchars($phone ?: 'N/A') ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <span style="background: rgba(255,255,255,0.05); color: var(--text-secondary); padding: 4px 8px; border-radius: 6px; font-size: 12px; border: 1px solid var(--border-color);">
                                <?= htmlspecialchars($gst ?: 'Not Provided') ?>
                            </span>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openDrawer(<?= $clientJson ?>)">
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

<!-- Slide-out Drawer (View Client Details) -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer(event)">
    <div class="drawer-content" id="drawerContent" onclick="event.stopPropagation()">
        
        <div class="d-flex justify-content-between align-items-center mb-4 pb-3" style="border-bottom: 1px solid var(--border-color);">
            <div>
                <h4 class="mb-1" style="color: white; font-weight: 700;" id="d_company">Company Name</h4>
                <div style="color: var(--text-secondary); font-size: 13px;" id="d_contact">Contact Person</div>
            </div>
            <button class="btn-close btn-close-white" onclick="closeDrawer(event)"></button>
        </div>

        <!-- Contact Info -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Contact Information</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div><i class="fa-solid fa-envelope me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_email"></span></div>
                <div><i class="fa-solid fa-phone me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_phone"></span></div>
                <div><i class="fa-solid fa-location-dot me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_address"></span></div>
                <div><i class="fa-solid fa-city me-2" style="color: var(--text-secondary); width: 16px;"></i> <span id="d_city"></span></div>
            </div>
        </div>

        <!-- Billing Info -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Billing Details</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div><i class="fa-solid fa-file-invoice me-2" style="color: var(--text-secondary); width: 16px;"></i> GST: <span id="d_gst"></span></div>
            </div>
        </div>

        <!-- Notes -->
        <div class="p-3 mb-4 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-left: 3px solid var(--accent-purple);">
            <h6 style="color: var(--accent-purple); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px;">Internal Notes</h6>
            <div style="font-size: 14px; color: #cbd5e1; line-height: 1.6;" id="d_notes"></div>
        </div>

        <!-- Actions -->
        <div class="mt-auto pt-3 border-top" style="border-color: var(--border-color) !important;">
            <div class="row g-2">
                <div class="col-6">
                    <button class="btn btn-outline-light w-100" onclick="alert('Project module coming soon!')">
                        <i class="fa-solid fa-briefcase me-1"></i> Projects
                    </button>
                </div>
                <div class="col-6">
                    <button class="btn btn-outline-light w-100" onclick="alert('Invoice module coming soon!')">
                        <i class="fa-solid fa-file-invoice-dollar me-1"></i> Invoices
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal (Add Client) -->
<div class="drawer-overlay" id="addClientModal" style="justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-panel p-4 w-100" style="max-width: 600px; background: #18181b; border-color: rgba(255,255,255,0.1); position: relative; max-height: 90vh; overflow-y: auto;">
        <button class="btn-close btn-close-white position-absolute" style="top: 20px; right: 20px;" onclick="closeAddClientModal()"></button>
        
        <h3 class="mb-1" style="color: white; font-weight: 700;">Add New Client</h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 24px;">Create a new client profile for your agency.</p>

        <form method="post">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Company Name *</label>
                    <input type="text" name="company" class="form-control" required placeholder="e.g. Acme Corp" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
                
                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Contact Person *</label>
                    <input type="text" name="contact_name" class="form-control" required placeholder="e.g. John Doe" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Email Address</label>
                    <input type="email" name="email" class="form-control" placeholder="john@acme.com" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Phone Number</label>
                    <input type="text" name="phone" class="form-control" placeholder="+91 98765 43210" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">GST Number</label>
                    <input type="text" name="gst" class="form-control" placeholder="22AAAAA0000A1Z5" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">City</label>
                    <input type="text" name="city" class="form-control" placeholder="e.g. Mumbai" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Address</label>
                    <input type="text" name="address" class="form-control" placeholder="Street address" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Internal Notes</label>
                    <textarea name="notes" rows="3" class="form-control" placeholder="Any specific instructions or background info..." style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;"></textarea>
                </div>
            </div>
            
            <button type="submit" name="create_client" class="btn btn-primary w-100 mt-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-plus-circle me-1"></i> Save Client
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
        document.getElementById('d_company').innerText = data.company_name;
        document.getElementById('d_contact').innerText = data.contact_name;
        document.getElementById('d_email').innerText = data.email || 'N/A';
        document.getElementById('d_phone').innerText = data.phone || 'N/A';
        document.getElementById('d_address').innerText = data.address || 'N/A';
        document.getElementById('d_city').innerText = data.city || 'N/A';
        document.getElementById('d_gst').innerText = data.gst_number || 'N/A';
        document.getElementById('d_notes').innerText = data.notes || 'No notes provided.';

        document.getElementById('drawerOverlay').style.display = 'flex';
    }

    function closeDrawer(event) {
        if (event.target.id === 'drawerOverlay' || event.target.classList.contains('btn-close')) {
            document.getElementById('drawerOverlay').style.display = 'none';
        }
    }

    // Modal Logic (Add Client)
    function openAddClientModal() {
        document.getElementById('addClientModal').style.display = 'flex';
    }

    function closeAddClientModal() {
        document.getElementById('addClientModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var drawer = document.getElementById('drawerOverlay');
        var modal = document.getElementById('addClientModal');
        if (event.target == drawer) { drawer.style.display = 'none'; }
        if (event.target == modal) { modal.style.display = 'none'; }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>