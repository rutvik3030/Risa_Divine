<?php
// admin/tasks.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

$message = '';
$messageType = '';

// 1. Handle Form Submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    // Handle Task Creation
    if (isset($_POST['create_task'])) {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $project_id = !empty($_POST['project_id']) ? (int)$_POST['project_id'] : null;
        $assigned_to = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
        $priority = $_POST['priority'] ?? 'medium';
        $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : null;
        $created_by = (int)$_SESSION['user']['id'];

        if ($title !== '') {
            $stmt = $conn->prepare("
                INSERT INTO tasks (title, description, project_id, assigned_to, priority, due_date, created_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param('ssiissi', $title, $description, $project_id, $assigned_to, $priority, $due_date, $created_by);
            
            if ($stmt->execute()) {
                $message = "Task created successfully!";
                $messageType = "success";
            } else {
                $message = "Error creating task: " . $conn->error;
                $messageType = "error";
            }
        } else {
            $message = "Task title is required.";
            $messageType = "error";
        }
    }

    // Handle Status Update
    if (isset($_POST['update_task_status'])) {
        $id = (int)$_POST['id'];
        $status = $_POST['status'];
        if (in_array($status, ['pending', 'in_progress', 'completed'])) {
            $stmt = $conn->prepare("UPDATE tasks SET status = ? WHERE id = ?");
            $stmt->bind_param('si', $status, $id);
            $stmt->execute();
            $message = "Task status updated.";
            $messageType = "success";
        }
    }

    // Handle Delete
    if (isset($_POST['delete_task'])) {
        $id = (int)$_POST['id'];
        $stmt = $conn->prepare("DELETE FROM tasks WHERE id = ?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $message = "Task deleted.";
        $messageType = "success";
    }
}

// 2. Fetch Dropdown Data
$staff = $conn->query("SELECT id, name FROM users ORDER BY name ASC")->fetch_all(MYSQLI_ASSOC);
$projects = $conn->query("SELECT id, title FROM projects ORDER BY title ASC")->fetch_all(MYSQLI_ASSOC);

// 3. Build Search & Filters
$search = trim($_GET['search'] ?? '');
$status_filter = trim($_GET['status'] ?? '');
$assigned_filter = trim($_GET['assigned_to'] ?? '');

$sql = "
    SELECT t.*, p.title AS project_title, u.name AS staff_name 
    FROM tasks t 
    LEFT JOIN projects p ON t.project_id = p.id 
    LEFT JOIN users u ON t.assigned_to = u.id 
    WHERE 1=1
";
$params = [];
$types = '';

if ($search !== '') {
    $sql .= " AND (t.title LIKE ? OR t.description LIKE ? OR p.title LIKE ? OR u.name LIKE ?)";
    $wild = "%" . $search . "%";
    $params[] = $wild; $params[] = $wild; $params[] = $wild; $params[] = $wild;
    $types .= 'ssss';
}

if ($status_filter !== '') {
    $sql .= " AND t.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}

if ($assigned_filter !== '') {
    $sql .= " AND t.assigned_to = ?";
    $params[] = (int)$assigned_filter;
    $types .= 'i';
}

$sql .= " ORDER BY 
    CASE t.priority WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END, 
    t.due_date ASC, t.created_at DESC";

$stmt = $conn->prepare($sql);
if ($types !== '') {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$tasks = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Tasks</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Track assignments and project deliverables.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" onclick="openTaskModal()" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> Create Task
        </button>
    </div>
</div>

<?php if ($message): ?>
    <div class="alert alert-<?= $messageType === 'success' ? 'success' : 'danger' ?> animate-fade-up" style="animation-delay: 0.15s; background: rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.15); border: 1px solid rgba(<?= $messageType === 'success' ? '16, 185, 129' : '239, 68, 68' ?>, 0.3); color: <?= $messageType === 'success' ? '#34d399' : '#f87171' ?>; border-radius: 8px;">
        <i class="fa-solid <?= $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i> <?= htmlspecialchars($message) ?>
    </div>
<?php endif; ?>

<!-- Quick Stats -->
<?php
$total_tasks = count($tasks);
$pending_count = 0; $in_progress_count = 0; $completed_count = 0;
foreach ($tasks as $t) {
    if ($t['status'] === 'pending') $pending_count++;
    elseif ($t['status'] === 'in_progress') $in_progress_count++;
    elseif ($t['status'] === 'completed') $completed_count++;
}
?>
<div class="row g-4 mb-4 animate-fade-up" style="animation-delay: 0.2s;">
    <div class="col-6 col-md-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(255,255,255,0.05); color: white; width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-list-check"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Total</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $total_tasks ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(245, 158, 11, 0.15); color: var(--accent-orange); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-clock"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Pending</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $pending_count ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-spinner"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">In Progress</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $in_progress_count ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="glass-panel p-3 d-flex align-items-center gap-3">
            <div style="background: rgba(16, 185, 129, 0.15); color: var(--accent-green); width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                <i class="fa-solid fa-check-double"></i>
            </div>
            <div>
                <div style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Completed</div>
                <div style="color: white; font-size: 20px; font-weight: 800;"><?= $completed_count ?></div>
            </div>
        </div>
    </div>
</div>

<!-- Search & Filter Bar -->
<div class="glass-panel p-4 mb-4 animate-fade-up" style="animation-delay: 0.3s;">
    <form method="get" class="row g-3 align-items-end">
        <div class="col-12 col-md-4">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Search</label>
            <div class="search-bar w-100" style="width: 100% !important;">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search tasks...">
            </div>
        </div>
        
        <div class="col-6 col-md-3">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Status</label>
            <select name="status" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                <option value="" style="background: #18181b;">All Statuses</option>
                <option value="pending" <?= $status_filter === 'pending' ? 'selected' : '' ?> style="background: #18181b;">Pending</option>
                <option value="in_progress" <?= $status_filter === 'in_progress' ? 'selected' : '' ?> style="background: #18181b;">In Progress</option>
                <option value="completed" <?= $status_filter === 'completed' ? 'selected' : '' ?> style="background: #18181b;">Completed</option>
            </select>
        </div>
        
        <div class="col-6 col-md-3">
            <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase;">Assigned To</label>
            <select name="assigned_to" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                <option value="" style="background: #18181b;">All Staff</option>
                <?php foreach ($staff as $s): ?>
                    <option value="<?= $s['id'] ?>" <?= $assigned_filter == $s['id'] ? 'selected' : '' ?> style="background: #18181b;"><?= htmlspecialchars($s['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary w-100" style="background: var(--accent-blue); border: none; height: 42px;">
                <i class="fa-solid fa-filter"></i> Filter
            </button>
            <?php if ($search || $status_filter || $assigned_filter): ?>
                <a href="tasks.php" class="btn btn-outline-light" style="height: 42px; padding: 0 15px;"><i class="fa-solid fa-xmark"></i></a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- Tasks List -->
<div class="glass-panel p-0 overflow-hidden animate-fade-up" style="animation-delay: 0.4s;">
    <?php if (count($tasks) === 0): ?>
        <div class="text-center py-5" style="color: var(--text-secondary);">
            <i class="fa-solid fa-clipboard-list fa-3x mb-3" style="color: #334155;"></i>
            <p>No tasks found. Create your first task!</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="color: white; --bs-table-bg: transparent; --bs-table-hover-bg: rgba(255,255,255,0.02);">
                <thead style="border-bottom: 1px solid var(--border-color);">
                    <tr>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Task</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Project</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Assigned</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Priority</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Status</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px;">Due</th>
                        <th style="color: var(--text-secondary); font-size: 12px; font-weight: 600; text-transform: uppercase; padding: 16px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tasks as $task): 
                        // Priority Colors
                        $priority = strtolower($task['priority']);
                        $priBg = 'rgba(148, 163, 184, 0.15)'; $priColor = '#cbd5e1';
                        if ($priority === 'low') { $priBg = 'rgba(16, 185, 129, 0.15)'; $priColor = '#34d399'; }
                        if ($priority === 'medium') { $priBg = 'rgba(59, 130, 246, 0.15)'; $priColor = '#60a5fa'; }
                        if ($priority === 'high') { $priBg = 'rgba(245, 158, 11, 0.15)'; $priColor = '#fbbf24'; }
                        if ($priority === 'urgent') { $priBg = 'rgba(239, 68, 68, 0.15)'; $priColor = '#f87171'; }

                        // Status Colors
                        $status = strtolower($task['status']);
                        $stBg = 'rgba(148, 163, 184, 0.15)'; $stColor = '#cbd5e1';
                        if ($status === 'in_progress') { $stBg = 'rgba(59, 130, 246, 0.15)'; $stColor = '#60a5fa'; }
                        if ($status === 'completed') { $stBg = 'rgba(16, 185, 129, 0.15)'; $stColor = '#34d399'; }

                        // Due Date Check
                        $isOverdue = false;
                        if ($task['due_date'] && $task['status'] !== 'completed' && strtotime($task['due_date']) < strtotime('today')) {
                            $isOverdue = true;
                        }

                        $taskData = [
                            'id' => $task['id'],
                            'title' => $task['title'] ?? '',
                            'description' => $task['description'] ?? '',
                            'project_title' => $task['project_title'] ?? 'No Project',
                            'staff_name' => $task['staff_name'] ?? 'Unassigned',
                            'priority' => ucfirst($priority),
                            'status' => ucfirst(str_replace('_', ' ', $status)),
                            'status_raw' => $status,
                            'due_date' => $task['due_date'] ? date('d M Y', strtotime($task['due_date'])) : 'No Due Date',
                            'is_overdue' => $isOverdue
                        ];
                        $taskJson = htmlspecialchars(json_encode($taskData), ENT_QUOTES, 'UTF-8');
                    ?>
                    <tr>
                        <td style="padding: 16px; max-width: 300px;">
                            <div style="font-weight: 600; font-size: 14px; color: white; text-decoration: <?= $status === 'completed' ? 'line-through' : 'none' ?>; opacity: <?= $status === 'completed' ? '0.6' : '1' ?>;">
                                <?= htmlspecialchars($task['title']) ?>
                            </div>
                            <div style="font-size: 12px; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= htmlspecialchars($task['description'] ?? '') ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div style="font-size: 13px; color: var(--text-secondary);"><i class="fa-solid fa-briefcase me-1"></i> <?= htmlspecialchars($task['project_title'] ?? 'N/A') ?></div>
                        </td>
                        <td style="padding: 16px;">
                            <div class="d-flex align-items-center gap-2">
                                <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 28px; height: 28px; background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); font-weight: 700; font-size: 11px;">
                                    <?= strtoupper(substr($task['staff_name'] ?? 'U', 0, 1)) ?>
                                </div>
                                <span style="font-size: 13px; color: white;"><?= htmlspecialchars($task['staff_name'] ?? 'Unassigned') ?></span>
                            </div>
                        </td>
                        <td style="padding: 16px;">
                            <span class="badge rounded-pill" style="background: <?= $priBg ?>; color: <?= $priColor ?>; font-size: 11px; font-weight: 600;"><?= ucfirst($priority) ?></span>
                        </td>
                        <td style="padding: 16px;">
                            <span class="badge rounded-pill" style="background: <?= $stBg ?>; color: <?= $stColor ?>; font-size: 11px; font-weight: 600;"><?= ucfirst(str_replace('_', ' ', $status)) ?></span>
                        </td>
                        <td style="padding: 16px;">
                            <?php if ($task['due_date']): ?>
                                <div style="font-size: 13px; color: <?= $isOverdue ? '#f87171' : 'white' ?>; font-weight: 500;">
                                    <i class="fa-regular fa-calendar me-1"></i> <?= date('d M Y', strtotime($task['due_date'])) ?>
                                </div>
                                <?php if ($isOverdue): ?>
                                    <div style="font-size: 10px; color: #f87171; font-weight: 700; text-transform: uppercase;">Overdue</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="font-size: 12px; color: var(--text-secondary);">No Due Date</span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 16px; text-align: right;">
                            <div class="d-flex justify-content-end gap-2">
                                <button class="btn btn-sm btn-outline-light rounded-pill px-3" onclick="openDrawer(<?= $taskJson ?>)">
                                    <i class="fa-solid fa-eye"></i>
                                </button>
                                <form method="post" onsubmit="return confirm('Delete this task?');" style="margin:0;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="id" value="<?= $task['id'] ?>">
                                    <button type="submit" name="delete_task" class="btn btn-sm btn-outline-danger rounded-pill px-3">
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

<!-- Slide-out Drawer (Task Details) -->
<div class="drawer-overlay" id="drawerOverlay" onclick="closeDrawer(event)">
    <div class="drawer-content" id="drawerContent" onclick="event.stopPropagation()">
        
        <div class="d-flex justify-content-between align-items-center mb-4 pb-3" style="border-bottom: 1px solid var(--border-color);">
            <div>
                <h4 class="mb-1" style="color: white; font-weight: 700;" id="d_title">Task Title</h4>
                <div style="color: var(--text-secondary); font-size: 13px;" id="d_project">Project</div>
            </div>
            <button class="btn-close btn-close-white" onclick="closeDrawer(event)"></button>
        </div>

        <!-- Description -->
        <div class="p-3 mb-3 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-left: 3px solid var(--accent-blue);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 10px;">Description</h6>
            <div style="font-size: 14px; color: #cbd5e1; line-height: 1.6;" id="d_desc"></div>
        </div>

        <!-- Meta -->
        <div class="p-3 mb-4 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
            <h6 style="color: var(--accent-blue); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 15px;">Details</h6>
            <div class="d-flex flex-column gap-2" style="font-size: 14px; color: #cbd5e1;">
                <div class="d-flex justify-content-between"><span>Assigned To:</span> <span id="d_staff" style="color: white; font-weight: 500;"></span></div>
                <div class="d-flex justify-content-between"><span>Priority:</span> <span id="d_priority" style="font-weight: 600;"></span></div>
                <div class="d-flex justify-content-between"><span>Status:</span> <span id="d_status" style="font-weight: 600;"></span></div>
                <div class="d-flex justify-content-between"><span>Due Date:</span> <span id="d_due" style="color: white;"></span></div>
            </div>
        </div>

        <!-- Update Status -->
        <div class="mt-auto pt-3 border-top" style="border-color: var(--border-color) !important;">
            <form method="post" class="d-flex gap-2">
                <?= csrf_field() ?>
                <input type="hidden" name="id" id="d_id">
                <select name="status" id="d_status_select" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                    <option value="pending" style="background: #18181b;">Pending</option>
                    <option value="in_progress" style="background: #18181b;">In Progress</option>
                    <option value="completed" style="background: #18181b;">Completed</option>
                </select>
                <button type="submit" name="update_task_status" class="btn btn-primary" style="background: var(--accent-blue); border: none; white-space: nowrap;">Update</button>
            </form>
        </div>
    </div>
</div>

<!-- Modal (Create Task) -->
<div class="drawer-overlay" id="taskModal" style="justify-content: center; align-items: center; padding: 20px;">
    <div class="glass-panel p-4 w-100" style="max-width: 600px; background: #18181b; border-color: rgba(255,255,255,0.1); position: relative; max-height: 90vh; overflow-y: auto;">
        <button class="btn-close btn-close-white position-absolute" style="top: 20px; right: 20px;" onclick="closeTaskModal()"></button>
        
        <h3 class="mb-1" style="color: white; font-weight: 700;">Create New Task</h3>
        <p style="color: var(--text-secondary); font-size: 13px; margin-bottom: 24px;">Assign work to your team and track progress.</p>

        <form method="post">
            <?= csrf_field() ?>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Task Title *</label>
                    <input type="text" name="title" class="form-control" required placeholder="e.g. Design homepage mockup" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
                
                <div class="col-12">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Description</label>
                    <textarea name="description" rows="2" class="form-control" placeholder="Detailed instructions..." style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;"></textarea>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Project</label>
                    <select name="project_id" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" style="background: #18181b;">-- No Project --</option>
                        <?php foreach ($projects as $p): ?>
                            <option value="<?= $p['id'] ?>" style="background: #18181b;"><?= htmlspecialchars($p['title']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Assign To</label>
                    <select name="assigned_to" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="" style="background: #18181b;">-- Unassigned --</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?= $s['id'] ?>" style="background: #18181b;"><?= htmlspecialchars($s['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Priority</label>
                    <select name="priority" class="form-select" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                        <option value="low" style="background: #18181b;">Low</option>
                        <option value="medium" selected style="background: #18181b;">Medium</option>
                        <option value="high" style="background: #18181b;">High</option>
                        <option value="urgent" style="background: #18181b;">Urgent</option>
                    </select>
                </div>

                <div class="col-md-6">
                    <label class="form-label" style="color: var(--text-secondary); font-size: 12px; font-weight: 600;">Due Date</label>
                    <input type="date" name="due_date" class="form-control" style="background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white;">
                </div>
            </div>
            
            <button type="submit" name="create_task" class="btn btn-primary w-100 mt-4 py-2" style="background: var(--accent-blue); border: none; font-weight: 600;">
                <i class="fa-solid fa-plus-circle me-1"></i> Create Task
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
    function openDrawer(data) {
        document.getElementById('d_title').innerText = data.title;
        document.getElementById('d_project').innerText = data.project_title;
        document.getElementById('d_desc').innerText = data.description || 'No description provided.';
        document.getElementById('d_staff').innerText = data.staff_name;
        document.getElementById('d_priority').innerText = data.priority;
        document.getElementById('d_status').innerText = data.status;
        document.getElementById('d_due').innerText = data.due_date;
        document.getElementById('d_due').style.color = data.is_overdue ? '#f87171' : 'white';
        
        document.getElementById('d_id').value = data.id;
        
        const sel = document.getElementById('d_status_select');
        sel.value = data.status_raw;

        document.getElementById('drawerOverlay').style.display = 'flex';
    }

    function closeDrawer(event) {
        if (event.target.id === 'drawerOverlay' || event.target.classList.contains('btn-close')) {
            document.getElementById('drawerOverlay').style.display = 'none';
        }
    }

    function openTaskModal() {
        document.getElementById('taskModal').style.display = 'flex';
    }

    function closeTaskModal() {
        document.getElementById('taskModal').style.display = 'none';
    }

    window.onclick = function(event) {
        var drawer = document.getElementById('drawerOverlay');
        var modal = document.getElementById('taskModal');
        if (event.target == drawer) { drawer.style.display = 'none'; }
        if (event.target == modal) { modal.style.display = 'none'; }
    }
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>