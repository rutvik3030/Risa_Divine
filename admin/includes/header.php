<?php
// admin/includes/header.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get the current page filename (e.g., 'enquiries.php')
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RISA Admin | Premium CRM</title>
    
    <!-- Google Fonts (Inter) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Bootstrap 5.3 -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    
    <!-- FontAwesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <style>
        :root {
            --bg-base: #09090b;
            --bg-surface: rgba(24, 24, 27, 0.6);
            --border-color: rgba(255, 255, 255, 0.08);
            --text-primary: #f8fafc;
            --text-secondary: #94a3b8;
            --accent-blue: #3b82f6;
            --accent-purple: #8b5cf6;
            --accent-green: #10b981;
            --accent-orange: #f59e0b;
            --glass-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
            --glass-blur: blur(12px);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-base);
            background-image: 
                radial-gradient(at 0% 0%, rgba(59, 130, 246, 0.15) 0px, transparent 50%),
                radial-gradient(at 100% 0%, rgba(139, 92, 246, 0.15) 0px, transparent 50%);
            color: var(--text-primary);
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: var(--bg-base); }
        ::-webkit-scrollbar-thumb { background: #3f3f46; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #52525b; }

        /* Glassmorphism Utilities */
        .glass-panel {
            background: var(--bg-surface);
            backdrop-filter: var(--glass-blur);
            -webkit-backdrop-filter: var(--glass-blur);
            border: 1px solid var(--border-color);
            border-radius: 16px;
            box-shadow: var(--glass-shadow);
            transition: transform 0.3s ease, box-shadow 0.3s ease, border-color 0.3s ease;
        }

        .glass-panel:hover {
            border-color: rgba(255, 255, 255, 0.15);
        }

        /* Sidebar Styling */
        .sidebar {
            width: 260px;
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            padding: 24px;
            border-right: 1px solid var(--border-color);
            background: rgba(9, 9, 11, 0.8);
            backdrop-filter: blur(20px);
            z-index: 1000;
        }

        .sidebar-logo {
            font-size: 22px;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 40px;
            display: flex;
            align-items: center;
            gap: 10px;
            color: white;
            text-decoration: none;
        }
        
        .sidebar-logo i { color: var(--accent-blue); }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 16px;
            color: var(--text-secondary);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 500;
            font-size: 14px;
            transition: 0.2s;
            margin-bottom: 4px;
        }

        .nav-item:hover, .nav-item.active {
            background: rgba(255, 255, 255, 0.05);
            color: white;
        }

        /* This is the active highlight color */
        .nav-item.active { 
            background: rgba(59, 130, 246, 0.15); 
            color: #60a5fa; 
        }
        
        .nav-item i { width: 20px; text-align: center; }

        /* Main Content Wrapper */
        .main-content {
            margin-left: 260px;
            padding: 32px 40px;
            min-height: 100vh;
        }

        /* Top Header */
        .top-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 32px;
        }

        .search-bar {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 10px 16px;
            color: white;
            width: 300px;
            display: flex;
            align-items: center;
            gap: 10px;
            transition: 0.2s;
        }

        .search-bar:focus-within {
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
        }

        .search-bar input {
            background: transparent;
            border: none;
            color: white;
            outline: none;
            width: 100%;
            font-size: 14px;
        }

        /* Animations */
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .animate-fade-up {
            animation: fadeUp 0.6s cubic-bezier(0.16, 1, 0.3, 1) forwards;
            opacity: 0;
        }

        /* Mobile Responsive */
        @media (max-width: 991px) {
            .sidebar { transform: translateX(-100%); transition: 0.3s; }
            .sidebar.show { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 20px; }
        }
    </style>
</head>
<body>

    <!-- Sidebar -->
    <aside class="sidebar">
        <a href="index.php" class="sidebar-logo">
            <i class="fa-solid fa-layer-group"></i> RISA Admin
        </a>

        <nav>
            <!-- Dashboard Link -->
            <a href="index.php" class="nav-item <?= $currentPage === 'index.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-chart-pie"></i> Dashboard
            </a>

            <!-- Enquiries Link -->
            <a href="enquiries.php" class="nav-item <?= $currentPage === 'enquiries.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-envelope"></i> Enquiries
            </a>

            <!-- Clients Link -->
            <!-- <a href="clients.php" class="nav-item <?= $currentPage === 'clients.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-users"></i> Clients
            </a> -->

            <!-- Projects Link -->
            <a href="projects.php" class="nav-item <?= $currentPage === 'projects.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-briefcase"></i> Projects
            </a>

            <!-- Invoices Link -->
            <a href="invoices.php" class="nav-item <?= $currentPage === 'invoices.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-file-invoice-dollar"></i> Invoices
            </a>

            <!-- Payments Link -->
            <a href="payment_record.php" class="nav-item <?= $currentPage === 'payment_record.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-credit-card"></i> Payments
            </a>

            <!-- Tasks Link -->
            <a href="tasks.php" class="nav-item <?= $currentPage === 'tasks.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-list-check"></i> Tasks
            </a>

            <!-- Reports Link -->
            <a href="reports.php" class="nav-item <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                <i class="fa-solid fa-chart-line"></i> Reports
            </a>
            
            <hr style="border-color: var(--border-color); margin: 20px 0;">
            
            <a href="logout.php" class="nav-item text-danger">
                <i class="fa-solid fa-arrow-right-from-bracket"></i> Logout
            </a>
        </nav>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <!-- Top Header -->
        <header class="top-header animate-fade-up">
            <div class="search-bar">
                <i class="fa-solid fa-magnifying-glass" style="color: var(--text-secondary);"></i>
                <input type="text" placeholder="Search clients, projects... (Cmd+K)">
            </div>
            
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-light btn-sm rounded-circle" style="width: 36px; height: 36px; padding: 0;">
                    <i class="fa-regular fa-bell"></i>
                </button>
                <div class="d-flex align-items-center gap-2">
                    <img src="https://ui-avatars.com/api/?name=Admin&background=3b82f6&color=fff" class="rounded-circle" width="36" height="36" alt="Admin">
                    <div class="d-none d-md-block">
                        <div style="font-size: 14px; font-weight: 600;">Admin User</div>
                        <div style="font-size: 12px; color: var(--text-secondary);">Super Admin</div>
                    </div>
                </div>
            </div>
        </header>