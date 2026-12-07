<?php
// admin/index.php
declare(strict_types=1);

require __DIR__ . '/auth.php'; 
require __DIR__ . '/db.php';

// 1. Fetch Statistics
$total_enquiries = $conn->query("SELECT COUNT(*) FROM enquiries")->fetch_row()[0] ?? 0;
$new_enquiries = $conn->query("SELECT COUNT(*) FROM enquiries WHERE status = 'new'")->fetch_row()[0] ?? 0;
$active_projects = $conn->query("SELECT COUNT(*) FROM projects WHERE status IN ('pending', 'in_progress')")->fetch_row()[0] ?? 0;

$revenue_query = $conn->query("SELECT SUM(amount) FROM payments");
$revenue_total = $revenue_query->fetch_row()[0] ?? 0;
$revenue = number_format((float)$revenue_total, 2);

// 2. Fetch Recent Enquiries (Last 5)
$recent_enquiries = $conn->query("
    SELECT name, email, message, status, created_at 
    FROM enquiries 
    ORDER BY created_at DESC 
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

include __DIR__ . '/includes/header.php';
?>

<!-- Page Header -->
<div class="d-flex justify-content-between align-items-center mb-4 animate-fade-up" style="animation-delay: 0.1s;">
    <div>
        <h1 style="font-weight: 800; letter-spacing: -1px; margin-bottom: 4px;">Dashboard Overview</h1>
        <p style="color: var(--text-secondary); margin: 0; font-size: 14px;">Here is what's happening with your agency today.</p>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary rounded-pill px-4" style="background: var(--accent-blue); border: none; font-weight: 600;">
            <i class="fa-solid fa-plus me-1"></i> New Enquiry
        </button>
    </div>
</div>

<!-- Stat Cards Grid -->
<div class="row g-4 mb-4">
    <!-- Total Enquiries -->
    <div class="col-12 col-sm-6 col-xl-3 animate-fade-up" style="animation-delay: 0.2s;">
        <div class="glass-panel p-4 h-100 position-relative overflow-hidden">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <span style="color: var(--text-secondary); font-size: 13px; font-weight: 600; text-transform: uppercase;">Total Enquiries</span>
                <div style="background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-envelope-open-text"></i>
                </div>
            </div>
            <h2 style="font-size: 32px; font-weight: 800; margin: 0; color: white;"><?= $total_enquiries ?></h2>
            <div style="font-size: 12px; color: var(--accent-green); margin-top: 8px;"><i class="fa-solid fa-arrow-trend-up"></i> +12% from last month</div>
        </div>
    </div>

    <!-- New Leads -->
    <div class="col-12 col-sm-6 col-xl-3 animate-fade-up" style="animation-delay: 0.3s;">
        <div class="glass-panel p-4 h-100 position-relative overflow-hidden">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <span style="color: var(--text-secondary); font-size: 13px; font-weight: 600; text-transform: uppercase;">New Leads</span>
                <div style="background: rgba(139, 92, 246, 0.15); color: var(--accent-purple); width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-bell"></i>
                </div>
            </div>
            <h2 style="font-size: 32px; font-weight: 800; margin: 0; color: white;"><?= $new_enquiries ?></h2>
            <div style="font-size: 12px; color: var(--text-secondary); margin-top: 8px;">Needs attention</div>
        </div>
    </div>

    <!-- Active Projects -->
    <div class="col-12 col-sm-6 col-xl-3 animate-fade-up" style="animation-delay: 0.4s;">
        <div class="glass-panel p-4 h-100 position-relative overflow-hidden">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <span style="color: var(--text-secondary); font-size: 13px; font-weight: 600; text-transform: uppercase;">Active Projects</span>
                <div style="background: rgba(245, 158, 11, 0.15); color: var(--accent-orange); width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-briefcase"></i>
                </div>
            </div>
            <h2 style="font-size: 32px; font-weight: 800; margin: 0; color: white;"><?= $active_projects ?></h2>
            <div style="font-size: 12px; color: var(--text-secondary); margin-top: 8px;">In progress</div>
        </div>
    </div>

    <!-- Total Revenue -->
    <div class="col-12 col-sm-6 col-xl-3 animate-fade-up" style="animation-delay: 0.5s;">
        <div class="glass-panel p-4 h-100 position-relative overflow-hidden">
            <div class="d-flex justify-content-between align-items-start mb-3">
                <span style="color: var(--text-secondary); font-size: 13px; font-weight: 600; text-transform: uppercase;">Total Received</span>
                <div style="background: rgba(16, 185, 129, 0.15); color: var(--accent-green); width: 36px; height: 36px; border-radius: 8px; display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-wallet"></i>
                </div>
            </div>
            <h2 style="font-size: 32px; font-weight: 800; margin: 0; color: white;">₹<?= $revenue ?></h2>
            <div style="font-size: 12px; color: var(--accent-green); margin-top: 8px;"><i class="fa-solid fa-arrow-trend-up"></i> +8.4% from last month</div>
        </div>
    </div>
</div>

<!-- Chart & Activity Row -->
<div class="row g-4">
    <!-- Revenue Chart (Small Version) -->
    <div class="col-12 col-lg-6 animate-fade-up" style="animation-delay: 0.6s;">
        <div class="glass-panel p-4 h-100 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 style="font-weight: 700; margin: 0; font-size: 16px;">Revenue Overview</h5>
                <select class="form-select form-select-sm" style="width: auto; background: rgba(255,255,255,0.05); border-color: var(--border-color); color: white; font-size: 12px; padding: 4px 8px;">
                    <option>Last 6 Months</option>
                </select>
            </div>
            <!-- Reduced height wrapper for a smaller chart -->
            <div style="position: relative; height: 200px; width: 100%; margin-top: auto;">
                <canvas id="revenueChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Recent Enquiries Table (Small Version) -->
    <div class="col-12 col-lg-6 animate-fade-up" style="animation-delay: 0.7s;">
        <div class="glass-panel p-4 h-100 d-flex flex-column">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 style="font-weight: 700; margin: 0; font-size: 16px;">Recent Leads</h5>
                <a href="enquiries.php" style="color: var(--accent-blue); text-decoration: none; font-size: 13px; font-weight: 600;">View All</a>
            </div>
            
            <div class="d-flex flex-column gap-2 flex-grow-1">
                <?php if (count($recent_enquiries) > 0): ?>
                    <?php foreach ($recent_enquiries as $lead): ?>
                        <div class="d-flex align-items-center gap-3 p-2 rounded" style="background: rgba(255,255,255,0.02); border: 1px solid var(--border-color);">
                            <div class="rounded-circle d-flex align-items-center justify-content-center" style="width: 32px; height: 32px; background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); font-weight: 700; font-size: 12px;">
                                <?= strtoupper(substr($lead['name'], 0, 1)) ?>
                            </div>
                            <div class="flex-grow-1 overflow-hidden">
                                <div style="font-weight: 600; font-size: 13px; color: white; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= htmlspecialchars($lead['name']) ?></div>
                                <div style="font-size: 11px; color: var(--text-secondary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"><?= htmlspecialchars($lead['message']) ?></div>
                            </div>
                            <?php 
                                $status = strtolower($lead['status']);
                                $badgeColor = ($status === 'new') ? 'var(--accent-purple)' : 'var(--text-secondary)';
                            ?>
                            <span class="badge rounded-pill" style="background: rgba(255,255,255,0.05); color: <?= $badgeColor ?>; border: 1px solid <?= $badgeColor ?>; font-size: 10px;">
                                <?= ucfirst($status) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="text-center py-4 my-auto" style="color: var(--text-secondary);">
                        <i class="fa-solid fa-inbox fa-2x mb-3"></i>
                        <p style="font-size: 13px;">No recent enquiries</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js Script -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const ctx = document.getElementById('revenueChart').getContext('2d');
        
        // Create gradient
        const gradient = ctx.createLinearGradient(0, 0, 0, 200);
        gradient.addColorStop(0, 'rgba(59, 130, 246, 0.5)');
        gradient.addColorStop(1, 'rgba(59, 130, 246, 0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'],
                datasets: [{
                    label: 'Revenue',
                    data: [12000, 19000, 15000, 25000, 22000, 30000],
                    borderColor: '#3b82f6',
                    backgroundColor: gradient,
                    borderWidth: 2,
                    pointBackgroundColor: '#3b82f6',
                    pointBorderColor: '#09090b',
                    pointBorderWidth: 1.5,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    fill: true,
                    tension: 0.4 // Smooth curves
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false, // Allows it to fit the 200px height
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(24, 24, 27, 0.9)',
                        titleColor: '#fff',
                        bodyColor: '#94a3b8',
                        borderColor: 'rgba(255,255,255,0.1)',
                        borderWidth: 1,
                        padding: 8,
                        displayColors: false,
                        titleFont: { size: 11 },
                        bodyFont: { size: 12 },
                        callbacks: {
                            label: function(context) {
                                return '₹' + context.parsed.y.toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#94a3b8', font: { family: 'Inter', size: 10 } }
                    },
                    y: {
                        grid: { color: 'rgba(255,255,255,0.05)', drawBorder: false },
                        ticks: { 
                            color: '#94a3b8', 
                            font: { family: 'Inter', size: 10 },
                            maxTicksLimit: 4, // Keeps the Y-axis clean for small charts
                            callback: function(value) { 
                                if (value === 0) return '₹0';
                                return '₹' + (value / 1000) + 'k'; 
                            }
                        }
                    }
                }
            }
        });
    });
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>