<?php
// admin/projects.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// --- 1. Handle Form Submissions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Create New Project (With Auto-Client Creation)
    if (isset($_POST['create_project'])) {
        $title = trim($_POST['title'] ?? '');
        $client_name = trim($_POST['client_name'] ?? '');
        $desc = trim($_POST['description'] ?? '');
        $assigned_to = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
        $amount = (float)($_POST['total_amount'] ?? 0);

        if ($title !== '' && $client_name !== '' && $amount > 0) {
            // Check if client already exists
            $stmt = $conn->prepare("SELECT id FROM clients WHERE name = ? LIMIT 1");
            $stmt->bind_param('s', $client_name);
            $stmt->execute();
            $clientRes = $stmt->get_result()->fetch_assoc();
            
            if ($clientRes) {
                $client_id = $clientRes['id']; // Use existing client
            } else {
                // Create new client automatically
                $stmt = $conn->prepare("INSERT INTO clients (name) VALUES (?)");
                $stmt->bind_param('s', $client_name);
                $stmt->execute();
                $client_id = $conn->insert_id;
            }

            // Insert Project
            $stmt = $conn->prepare("
                INSERT INTO projects (title, description, client_id, assigned_to, total_amount) 
                VALUES (?, ?, ?, ?, ?)
            ");
            // Note: If $assigned_to is null, MySQLi bind_param handles nulls properly with 'i'
            $stmt->bind_param('ssiid', $title, $desc, $client_id, $assigned_to, $amount);
            
            if ($stmt->execute()) {
                $message = "Project created successfully for $client_name!";
                $messageType = "success";
            } else {
                $message = "Error creating project.";
                $messageType = "error";
            }
        } else {
            $message = "Project title, client name, and a valid amount are required.";
            $messageType = "error";
        }
    }

    // Delete Project
    if (isset($_POST['delete_project'])) {
        $id = (int)$_POST['id'];
        $stmt = $conn->prepare("DELETE FROM projects WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $message = "Project and all associated payments deleted.";
        $messageType = "success";
    }
}

// --- 2. Fetch Staff for Dropdown ---
$staff = $conn->query("SELECT id, name FROM users ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);

// --- 3. Build Search & Date Filter for Projects ---
$search = trim($_GET['search'] ?? '');
$start_date = trim($_GET['start_date'] ?? '');
$end_date = trim($_GET['end_date'] ?? '');

$projectsQuery = "
    SELECT p.*, 
           c.name AS client_name, 
           u.name AS staff_name,
           COALESCE(SUM(pay.amount), 0) AS amount_paid
    FROM projects p
    LEFT JOIN clients c ON p.client_id = c.id
    LEFT JOIN users u ON p.assigned_to = u.id
    LEFT JOIN payments pay ON pay.project_id = p.id
    WHERE 1=1
";

$params = [];
$types = '';

if ($search !== '') {
    $projectsQuery .= " AND (p.title LIKE ? OR c.name LIKE ? OR u.name LIKE ? OR p.description LIKE ?)";
    $searchWildcard = "%" . $search . "%";
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $params[] = $searchWildcard;
    $types .= 'ssss';
}

if ($start_date !== '' && $end_date !== '') {
    $projectsQuery .= " AND DATE(p.created_at) >= ? AND DATE(p.created_at) <= ?";
    $params[] = $start_date;
    $params[] = $end_date;
    $types .= 'ss';
} elseif ($start_date !== '') {
    $projectsQuery .= " AND DATE(p.created_at) >= ?";
    $params[] = $start_date;
    $types .= 's';
} elseif ($end_date !== '') {
    $projectsQuery .= " AND DATE(p.created_at) <= ?";
    $params[] = $end_date;
    $types .= 's';
}

$projectsQuery .= " GROUP BY p.id ORDER BY p.created_at DESC";

$stmt = $conn->prepare($projectsQuery);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$projects = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// --- 4. Handle CSV Download ---
if (isset($_GET['download']) && $_GET['download'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=projects_report_' . date('Y-m-d') . '.csv');
    
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Project ID', 'Title', 'Client', 'Assigned Staff', 'Total Budget (INR)', 'Amount Paid', 'Balance Due', 'Created Date']);
    
    foreach ($projects as $proj) {
        $budget = (float)$proj['total_amount'];
        $paid = (float)$proj['amount_paid'];
        $balance = $budget - $paid;
        
        fputcsv($output, [
            $proj['id'],
            $proj['title'],
            $proj['client_name'] ?? 'None',
            $proj['staff_name'] ?? 'Unassigned',
            $budget,
            $paid,
            $balance,
            date('d M Y, h:i A', strtotime($proj['created_at']))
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
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Projects</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Manage all client projects, assign staff, and track financial balances.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" onclick="openProjectModal()" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> Create New Project
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?> animate-fade-up" style="animation-delay: 0.15s; background: rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.15); border: 1px solid rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.3); color: <?= $messageType === 'success' ? '#34d399' : '#f87171' ?>; border-radius: 8px;">
        <i class="fa-solid <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.2s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search title, client, staff...">
            </div>
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">From Date</label>
            <input type="date" name="start_date" value="<?= htmlspecialchars($start_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>
        
        <div class="col-6 col-md-2">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">To Date</label>
            <input type="date" name="end_date" value="<?= htmlspecialchars($end_date) ?>" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
        </div>

        <div class="col-12 col-md-4 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search || $start_date || $end_date): ?>
                <a href="projects.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;" title="Clear Filters"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>

    <div class="d-flex justify-content-end mt-3 border-top pt-3" style="border-color: var(--border-color) !important;">
        <a href="?download=csv&search=<?= urlencode($search) ?>&start_date=<?= urlencode($start_date) ?>&end_date=<?= urlencode($end_date) ?>" class="btn btn-sm btn-outline-success">
            <i class="fa-solid fa-file-csv"></i> Export to CSV
        </a>
    </div>
</div>

<!-- Data Table -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.3s;">
    <?php if (count($projects) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-folder-open fa-3x mb-3" style="color: #334155;"></i>
            <p>No projects found. Click "Create New Project" to get started.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Project Info</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Client & Staff</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Financials</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $proj): 
                        $budget = (float)$proj['total_amount'];
                        $paid = (float)$proj['amount_paid'];
                        $balance = $budget - $paid;
                        
                        // Safe JSON
                        $projData = [
                            'id' => $proj['id'],
                            'title' => $proj['title'] ?? '',
                            'description' => $proj['description'] ?? '',
                            'client_name' => $proj['client_name'] ?? 'No Client',
                            'staff_name' => $proj['staff_name'] ?? 'Unassigned',
                            'budget' => $budget,
                            'paid' => $paid,
                            'balance' => $balance,
                            'created_at' => $proj['created_at']
                        ];
                        $projJson = htmlspecialchars(json_encode($projData), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td style="padding: 16px; max-width: 300px;">
                            <div style="font-weight: 600; font-size: 14px; color: white; margin-bottom: 4px;"><?= htmlspecialchars($proj['title']) ?></div>
                            <div style="font-size: 12px; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= htmlspecialchars($proj['description'] ?? 'No description') ?></div>
                            <div style="font-size: 11px; color: #64748b; margin-top: 6px;"><i class="fa-regular fa-clock me-1"></i> <?= date('d M Y', strtotime($proj['created_at'])) ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 13px; color: white; margin-bottom: 4px;"><i class="fa-solid fa-user me-1" style="color: var(--accent-blue); width: 14px;"></i> <?= htmlspecialchars($proj['client_name'] ?? 'No Client') ?></div>
                            <div style="font-size: 13px; color: var(--text-secondary);"><i class="fa-solid fa-user-tie me-1" style="color: var(--accent-purple); width: 14px;"></i> <?= htmlspecialchars($proj['staff_name'] ?? 'Unassigned') ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="background: rgba(255,255,255,0.03); border: 1px solid var(--border-color); border-radius: 8px; padding: 10px; font-size: 12px; min-width: 160px;">
                                <div class="d-flex justify-content-between mb-1"><span style="color: var(--text-secondary);">Budget:</span> <span style="color: white; font-weight: 500;">₹<?= number_format($budget, 2) ?></span></div>
                                <div class="d-flex justify-content-between mb-1"><span style="color: var(--text-secondary);">Paid:</span> <span style="color: #34d399; font-weight: 600;">₹<?= number_format($paid, 2) ?></span></div>
                                <div class="d-flex justify-content-between border-top pt-1" style="border-color: var(--border-color) !important;">
                                    <span style="color: var(--text-secondary);">Due:</span> 
                                    <span style="color: <?= $balance > 0 ? '#f87171' : '#34d399' ?>; font-weight: 700;">₹<?= number_format($balance, 2) ?></span>
                                </div>
                            </div>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <div class="d-flex flex-column gap-2 align-items-end">
                                <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openDrawer(<?= $projJson ?>)">
                                    <i class="fa-solid fa-eye me-1"></i> View
                                </button>
                                <form method="post" onsubmit="return confirm('Delete this project? This will also delete all its payment history.');" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= $proj['id'] ?>">
                                    <button type="submit" name="delete_project" class="btn btn-sm btn-outline-danger rounded-pill px-3">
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

<!-- Slide-out Drawer (View Project Details) -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer(event)">
    <div class="drawer-content" id="drawerContent" onclick="event.stopPropagation()">
        
        <div class="d-flex justify-content-between align-items-center mb-4 pb-3" style="border-bottom: 1px solid var(--border-color);">
            <div>
                <h4 class="mb-1" style="color: white; font-weight: 700;" id="d_title">Project Title</h4>
                <div style="color: var(--text-secondary); font-size: 13px;" id="d_date">Created Date</div>
            </div>
            <button class="btn-close btn-close-white" onclick="closeDrawer(event)"></button>
        </div>

        <!-- Description -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-left: 3px solid var(--accent-blue);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px;">Project Description</h6>
            <div style="font-size: 14px; color: #cbd5e1; line-height: 1.6;" id="d_desc"></div>
        </div>

        <!-- People -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">People</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div><i class="fa-solid fa-user me-2" style="color: var(--text-secondary); width: 16px;"></i> Client: <span id="d_client" style="color: white; font-weight: 500;"></span></div>
                <div><i class="fa-solid fa-user-tie me-2" style="color: var(--text-secondary); width: 16px;"></i> Assigned: <span id="d_staff" style="color: white; font-weight: 500;"></span></div>
            </div>
        </div>

        <!-- Financials -->
        <div class="p-3 mb-4 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Financial Summary</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px;">
                <div class="d-flex justify-content-between"><span style="color: var(--text-secondary);">Total Budget:</span> <span style="color: white; font-weight: 600;" id="d_budget"></span></div>
                <div class="d-flex justify-content-between"><span style="color: var(--text-secondary);">Amount Paid:</span> <span style="color: #34d399; font-weight: 600;" id="d_paid"></span></div>
                <div class="d-flex justify-content-between border-top pt-2 mt-1" style="border-color: var(--border-color) !important;">
                    <span style="color: var(--text-secondary);">Balance Due:</span> 
                    <span style="font-weight: 700;" id="d_balance"></span>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="mt-auto pt-3 border-top" style="border-color: var(--border-color) !important;">
            <a href="payment_record.php" class="btn btn-primary w-100 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-plus-circle me-1"></i> Add Payment for this Project
            </a>
        </div>
    </div>
</div>

<!-- Modal (Create Project) -->
<div class="drawer-overlay" id="projectModal" style="justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-panel p-4 w-100" style="max-width: 600px; background: #18181b; border-color: rgba(255,255,255,0.1); position: relative; max-height: 90vh; overflow-y: auto;">
        <button class="btn-close btn-close-white position-absolute" style="top: 20px; right: 20px;" onclick="closeProjectModal()"></button>
        
        <h3 class="mb-1" style="color: white; font-weight: 700;">Create New Project</h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 24px;">The date and time will be recorded automatically.</p>

        <form method="post">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Project Title *</label>
                    <input type="text" name="title" class="form-control" required placeholder="e.g. Website Redesign" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
                
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Client Name * <span style="color: #64748b; font-weight: normal;">(Type new or existing)</span></label>
                    <input type="text" name="client_name" class="form-control" required placeholder="e.g. Rahul Sharma" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
                
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Assign To Staff</label>
                    <select name="assigned_to" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" style="background: #18181b;">-- Select Staff (Optional) --</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= $s['id'] ?>" style="background: #18181b;"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Total Budget (₹) *</label>
                    <input type="number" name="total_amount" step="0.01" min="1" class="form-control" required placeholder="5000.00" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>

                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Description</label>
                    <textarea name="description" rows="3" class="form-control" placeholder="Brief details about the project..." style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;"></textarea>
                </div>
            </div>
            
            <button type="submit" name="create_project" class="btn btn-primary w-100 mt-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-check-circle me-1"></i> Create Project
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
        document.getElementById('d_title').innerText = data.title;
        document.getElementById('d_date').innerText = new Date(data.created_at).toLocaleString();
        document.getElementById('d_desc').innerText = data.description || 'No description provided.';
        document.getElementById('d_client').innerText = data.client_name;
        document.getElementById('d_staff').innerText = data.staff_name;
        
        // Format Currency
        const formatCurrency = (num) => '₹' + parseFloat(num).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        
        document.getElementById('d_budget').innerText = formatCurrency(data.budget);
        document.getElementById('d_paid').innerText = formatCurrency(data.paid);
        
        const balEl = document.getElementById('d_balance');
        balEl.innerText = formatCurrency(data.balance);
        balEl.style.color = data.balance > 0 ? '#f87171' : '#34d399';

        document.getElementById('drawerOverlay').style.display = 'flex';
    }

    function closeDrawer(event) {
        if (event.target.id === 'drawerOverlay' || event.target.classList.contains('btn-close')) {
            document.getElementById('drawerOverlay').style.display = 'none';
        }
    }

    // Modal Logic
    function openProjectModal() {
        document.getElementById('projectModal').style.display = 'flex';
    }

    function closeProjectModal() {
        document.getElementById('projectModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var drawer = document.getElementById('drawerOverlay');
        var modal = document.getElementById('projectModal');
        if (event.target == drawer) { drawer.style.display = 'none'; }
        if (event.target == modal) { modal.style.display = 'none'; }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>