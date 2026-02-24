<?php
// recruitment_applicant_dashboard.php
require_once '../../config/database.php';

// Start session if not started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Initialize database connection
$database = new Database();
$pdo = $database->connect();

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../login.php');
    exit();
}

// Helper function for time ago
function timeAgo($datetime) {
    $time = strtotime($datetime);
    $now = time();
    $diff = $now - $time;
    
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff/60) . ' minutes ago';
    if ($diff < 86400) return floor($diff/3600) . ' hours ago';
    if ($diff < 2592000) return floor($diff/86400) . ' days ago';
    return date('M d, Y', $time);
}

// Helper function to get photo path
function getApplicantPhotoPath($photo_path) {
    if (empty($photo_path)) {
        return null;
    }
    
    // Check if file exists
    if (file_exists($photo_path)) {
        return $photo_path;
    }
    
    // Try with different base paths
    $base_paths = [
        '../../',
        '../',
        ''
    ];
    
    foreach ($base_paths as $base) {
        $test_path = $base . $photo_path;
        if (file_exists($test_path)) {
            return $test_path;
        }
    }
    
    return null;
}

// Get applicant statistics from job_applications table
$stmt = $pdo->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'new' THEN 1 ELSE 0 END) as new,
        SUM(CASE WHEN status = 'in_review' THEN 1 ELSE 0 END) as in_review,
        SUM(CASE WHEN status = 'shortlisted' THEN 1 ELSE 0 END) as shortlisted,
        SUM(CASE WHEN status = 'interviewed' THEN 1 ELSE 0 END) as interviewed,
        SUM(CASE WHEN status = 'offered' THEN 1 ELSE 0 END) as offered,
        SUM(CASE WHEN status = 'hired' THEN 1 ELSE 0 END) as hired,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM job_applications
");
$applicant_stats = $stmt->fetch();

// Get recent applicants from job_applications
$stmt = $pdo->prepare("
    SELECT ja.*, 
           jp.title as job_title,
           jp.job_code,
           jp.department
    FROM job_applications ja
    LEFT JOIN job_postings jp ON ja.job_posting_id = jp.id
    ORDER BY ja.applied_at DESC 
    LIMIT 8
");
$stmt->execute();
$recent_applicants = $stmt->fetchAll();

// Get applicants by position
$stmt = $pdo->query("
    SELECT 
        COALESCE(jp.title, 'General Application') as position_title,
        COUNT(ja.id) as count,
        jp.department
    FROM job_applications ja
    LEFT JOIN job_postings jp ON ja.job_posting_id = jp.id
    GROUP BY jp.title, jp.department
    ORDER BY count DESC 
    LIMIT 6
");
$positions = $stmt->fetchAll();

// Get application trends (last 7 days)
$stmt = $pdo->query("
    SELECT 
        DATE(applied_at) as date,
        COUNT(*) as count
    FROM job_applications
    WHERE applied_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
    GROUP BY DATE(applied_at)
    ORDER BY date ASC
");
$trends = $stmt->fetchAll();

// Get recent activity log entries
$stmt = $pdo->prepare("
    SELECT al.*, u.full_name, u.username
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.action LIKE '%applicant%' OR al.action LIKE '%application%'
    ORDER BY al.created_at DESC
    LIMIT 8
");
$stmt->execute();
$activities = $stmt->fetchAll();

// Get status distribution
$status_colors = [
    'new' => '#3498db',
    'in_review' => '#f39c12',
    'shortlisted' => '#27ae60',
    'interviewed' => '#9b59b6',
    'offered' => '#e67e22',
    'hired' => '#2ecc71',
    'rejected' => '#e74c3c'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Applicant Dashboard | Recruitment Operations</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-10px) rotate(1deg); }
        }
        
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        @keyframes slideDown {
            from { transform: translateY(-100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        .animate-fadeIn { animation: fadeIn 0.3s ease; }
        .delay-200 { animation-delay: 0.2s; }
        .delay-300 { animation-delay: 0.3s; }
        .delay-400 { animation-delay: 0.4s; }
        
        .glass-effect {
            backdrop-filter: blur(10px);
            background: rgba(0, 0, 0, 0.95);
        }
        
        .gradient-text {
            background: linear-gradient(90deg, #fff, rgba(255, 255, 255, 0.7));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .hover-lift {
            transition: transform 0.4s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .hover-lift:hover { transform: translateY(-5px); }
        
        .dashboard-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            transition: all 0.3s ease;
        }
        .dashboard-card:hover {
            border-color: rgba(255, 255, 255, 0.2);
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }
        
        .notification-dot {
            width: 8px; height: 8px; background: #ef4444; border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.7; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        /* Applicant Photo Styles - Updated for actual images */
        .applicant-photo-container {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            overflow: hidden;
            border: 2px solid rgba(255, 255, 255, 0.2);
            flex-shrink: 0;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
        }
        
        .applicant-photo {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        .applicant-photo-fallback {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
            text-transform: uppercase;
            border: 2px solid rgba(255, 255, 255, 0.2);
            flex-shrink: 0;
        }
        
        /* Status Badges */
        .status-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-block;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .status-new { background: #3498db20; color: #3498db; }
        .status-in_review { background: #f39c1220; color: #f39c12; }
        .status-shortlisted { background: #27ae6020; color: #27ae60; }
        .status-interviewed { background: #9b59b620; color: #9b59b6; }
        .status-offered { background: #e67e2220; color: #e67e22; }
        .status-hired { background: #2ecc7120; color: #2ecc71; }
        .status-rejected { background: #e74c3c20; color: #e74c3c; }
        
        /* Table Action Buttons */
        .table-action {
            width: 32px;
            height: 32px;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            border-radius: 8px;
            color: white;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            text-decoration: none;
        }
        
        .table-action:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: scale(1.1);
        }
        
        /* Progress Bar */
        .progress-bar {
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }
        
        .progress-fill {
            height: 100%;
            background: linear-gradient(90deg, #0e4c92, #4086e4);
            border-radius: 3px;
            transition: width 0.3s ease;
        }
        
        /* Custom Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        /* Quick Action Button */
        .quick-action-btn {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            padding: 10px 20px;
            color: white;
            font-weight: 500;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .quick-action-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.2);
        }
        
        .quick-action-btn.primary {
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            border: none;
        }
        
        .quick-action-btn.primary:hover {
            background: linear-gradient(135deg, #0a3a70, #3070c0);
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.3);
        }
        
        /* Image error handling */
        .photo-error {
            display: none;
        }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    <div class="flex h-screen overflow-hidden">
        
        <!-- Include Sidebar -->
        <?php include '../sidebar.php'; ?>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Header -->
            <header class="glass-effect border-b border-white/10 p-4 sticky top-0 z-40">
                <div class="flex justify-between items-center">
                    <button class="mobile-menu-btn p-2 rounded-lg hover:bg-white/10 transition-all md:hidden" onclick="toggleSidebar()">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold tracking-tight">Applicant Dashboard</h1>
                        <span class="text-sm bg-white/10 text-white px-3 py-1 rounded-full border border-white/20">Recruitment</span>
                    </div>
                    
                    <div class="flex items-center gap-4">
                        <!-- Notifications -->
                        <div class="relative">
                            <button class="relative p-2 rounded-lg hover:bg-white/10 transition-all" onclick="toggleNotifications()">
                                <i class="fas fa-bell text-xl"></i>
                                <?php
                                // Check for unread notifications
                                $notif_check = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
                                $notif_check->execute([$_SESSION['user_id']]);
                                $unread_count = $notif_check->fetchColumn();
                                if ($unread_count > 0):
                                ?>
                                <span class="absolute -top-1 -right-1 notification-dot"></span>
                                <?php endif; ?>
                            </button>
                            <!-- Notifications Dropdown -->
                            <div class="absolute right-0 mt-2 w-80 bg-black/95 backdrop-blur-lg border border-white/10 rounded-xl shadow-2xl hidden" id="notificationsDropdown">
                                <div class="p-4 border-b border-white/10">
                                    <div class="font-bold text-lg">Notifications</div>
                                    <div class="text-sm text-white/60">Recent updates</div>
                                </div>
                                <div class="max-h-80 overflow-y-auto">
                                    <?php
                                    $notif_stmt = $pdo->prepare("
                                        SELECT * FROM notifications 
                                        WHERE user_id = ? 
                                        ORDER BY created_at DESC 
                                        LIMIT 5
                                    ");
                                    $notif_stmt->execute([$_SESSION['user_id']]);
                                    $recent_notifs = $notif_stmt->fetchAll();
                                    
                                    if (empty($recent_notifs)) {
                                        echo '<div class="p-4 text-center text-white/40">No notifications</div>';
                                    } else {
                                        foreach ($recent_notifs as $notif) {
                                            $icon_class = [
                                                'success' => 'text-green-400',
                                                'warning' => 'text-yellow-400',
                                                'danger' => 'text-red-400',
                                                'info' => 'text-blue-400'
                                            ][$notif['type']] ?? 'text-blue-400';
                                            
                                            $icon = [
                                                'success' => 'fa-check-circle',
                                                'warning' => 'fa-exclamation-triangle',
                                                'danger' => 'fa-times-circle',
                                                'info' => 'fa-info-circle'
                                            ][$notif['type']] ?? 'fa-bell';
                                            ?>
                                            <div class="p-4 border-b border-white/10 hover:bg-white/5 cursor-pointer transition-colors <?php echo !$notif['is_read'] ? 'bg-white/5' : ''; ?>">
                                                <div class="flex gap-3">
                                                    <div class="w-10 h-10 bg-white/10 rounded-full flex items-center justify-center">
                                                        <i class="fas <?php echo $icon; ?> <?php echo $icon_class; ?>"></i>
                                                    </div>
                                                    <div>
                                                        <div class="font-medium"><?php echo htmlspecialchars($notif['title']); ?></div>
                                                        <div class="text-sm text-white/60"><?php echo htmlspecialchars($notif['message']); ?></div>
                                                        <div class="text-xs text-white/40 mt-1">
                                                            <?php echo date('M d, H:i', strtotime($notif['created_at'])); ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php
                                        }
                                    }
                                    ?>
                                </div>
                                <div class="p-4 border-t border-white/10">
                                    <a href="#" class="text-white hover:text-white/80 text-sm font-medium flex items-center gap-2">
                                        View All Notifications <i class="fas fa-arrow-right text-xs"></i>
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                       
                    </div>
                </div>
            </header>
            
            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto p-4 md:p-6 bg-gradient-to-b from-black to-[#0a0a0a]">
                <!-- Welcome Banner -->
                <div class="dashboard-card p-6 mb-6 relative overflow-hidden animate-fadeInUp">
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
                        <div>
                            <h2 class="text-2xl font-bold mb-2 tracking-tight">
                                <span class="gradient-text">Applicant Tracking Dashboard</span>
                            </h2>
                            <p class="text-white/70">Monitor and manage all job applications in one place</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-users text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Stats Cards -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp delay-200">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Total Applicants</div>
                                <div class="text-3xl font-bold mt-1"><?php echo number_format($applicant_stats['total'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-blue-600/20 to-blue-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-users text-xl text-blue-400"></i>
                            </div>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 100%"></div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp delay-200">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">New</div>
                                <div class="text-3xl font-bold mt-1"><?php echo number_format($applicant_stats['new'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-green-600/20 to-green-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-clock text-xl text-green-400"></i>
                            </div>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo ($applicant_stats['new'] ?? 0) > 0 ? (($applicant_stats['new'] ?? 0) / ($applicant_stats['total'] ?? 1)) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp delay-300">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">In Review</div>
                                <div class="text-3xl font-bold mt-1"><?php echo number_format($applicant_stats['in_review'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-yellow-600/20 to-yellow-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-search text-xl text-yellow-400"></i>
                            </div>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo ($applicant_stats['in_review'] ?? 0) > 0 ? (($applicant_stats['in_review'] ?? 0) / ($applicant_stats['total'] ?? 1)) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp delay-400">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Shortlisted</div>
                                <div class="text-3xl font-bold mt-1"><?php echo number_format($applicant_stats['shortlisted'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-purple-600/20 to-purple-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-check-circle text-xl text-purple-400"></i>
                            </div>
                        </div>
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: <?php echo ($applicant_stats['shortlisted'] ?? 0) > 0 ? (($applicant_stats['shortlisted'] ?? 0) / ($applicant_stats['total'] ?? 1)) * 100 : 0; ?>%"></div>
                        </div>
                    </div>
                </div>
                
                <!-- Second Row Stats -->
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Interviewed</div>
                                <div class="text-2xl font-bold mt-1"><?php echo number_format($applicant_stats['interviewed'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-indigo-600/20 to-indigo-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-calendar-check text-xl text-indigo-400"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Offered</div>
                                <div class="text-2xl font-bold mt-1"><?php echo number_format($applicant_stats['offered'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-orange-600/20 to-orange-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-file-signature text-xl text-orange-400"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Hired</div>
                                <div class="text-2xl font-bold mt-1"><?php echo number_format($applicant_stats['hired'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-emerald-600/20 to-emerald-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-user-check text-xl text-emerald-400"></i>
                            </div>
                        </div>
                    </div>
                    
                    <div class="dashboard-card p-5 hover-lift animate-fadeInUp">
                        <div class="flex justify-between items-start mb-3">
                            <div>
                                <div class="text-white/60 text-xs uppercase tracking-wider">Rejected</div>
                                <div class="text-2xl font-bold mt-1"><?php echo number_format($applicant_stats['rejected'] ?? 0); ?></div>
                            </div>
                            <div class="w-10 h-10 bg-gradient-to-br from-red-600/20 to-red-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-user-times text-xl text-red-400"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Main Dashboard Grid -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Recent Applicants -->
                    <div class="dashboard-card p-6 lg:col-span-2 animate-fadeInUp">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold flex items-center gap-2">
                                <i class="fas fa-history text-blue-400"></i>
                                Recent Applicants
                            </h3>
                            <a href="?page=applicant&subpage=applicant-profiles" class="text-sm text-white/60 hover:text-white flex items-center gap-1 transition-colors">
                                View All <i class="fas fa-arrow-right text-xs"></i>
                            </a>
                        </div>
                        
                        <?php if (empty($recent_applicants)): ?>
                        <div class="text-center py-12">
                            <div class="w-20 h-20 bg-white/5 rounded-full flex items-center justify-center mx-auto mb-4">
                                <i class="fas fa-users text-3xl text-white/20"></i>
                            </div>
                            <h4 class="text-lg font-semibold mb-2">No Applicants Yet</h4>
                            <p class="text-white/60 text-sm mb-4">When candidates apply, they will appear here</p>
                            <a href="?page=recruitment&subpage=job-posting" class="quick-action-btn primary inline-flex">
                                <i class="fas fa-plus"></i> Create Job Posting
                            </a>
                        </div>
                        <?php else: ?>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b border-white/10">
                                        <th class="text-left py-3 text-sm font-medium text-white/60">Applicant</th>
                                        <th class="text-left py-3 text-sm font-medium text-white/60">Position</th>
                                        <th class="text-left py-3 text-sm font-medium text-white/60">Applied</th>
                                        <th class="text-left py-3 text-sm font-medium text-white/60">Status</th>
                                        <th class="text-left py-3 text-sm font-medium text-white/60"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_applicants as $applicant): 
                                        $fullName = trim(($applicant['first_name'] ?? '') . ' ' . ($applicant['last_name'] ?? ''));
                                        $fullName = $fullName ?: 'Unnamed Applicant';
                                        $initials = strtoupper(substr($applicant['first_name'] ?? '', 0, 1) . substr($applicant['last_name'] ?? '', 0, 1)) ?: '?';
                                        $status = $applicant['status'] ?? 'new';
                                        $status_class = 'status-' . str_replace('_', '-', $status);
                                        
                                        // Get photo path
                                        $photo_path = getApplicantPhotoPath($applicant['photo_path'] ?? '');
                                        $has_photo = !empty($photo_path);
                                    ?>
                                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                                        <td class="py-3">
                                            <div class="flex items-center gap-3">
                                                <div class="applicant-photo-container">
                                                    <?php if ($has_photo): ?>
                                                    <img src="<?php echo htmlspecialchars($photo_path); ?>" 
                                                         alt="<?php echo htmlspecialchars($fullName); ?>"
                                                         class="applicant-photo"
                                                         onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'applicant-photo-fallback\'>'+this.getAttribute('data-initials')+'</div>';"
                                                         data-initials="<?php echo $initials; ?>"
                                                         loading="lazy">
                                                    <?php else: ?>
                                                    <div class="applicant-photo-fallback">
                                                        <?php echo $initials; ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </div>
                                                <div>
                                                    <div class="font-medium"><?php echo htmlspecialchars($fullName); ?></div>
                                                    <?php if (!empty($applicant['email'])): ?>
                                                    <div class="text-xs text-white/40"><?php echo htmlspecialchars($applicant['email']); ?></div>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="py-3">
                                            <?php if (!empty($applicant['job_title'])): ?>
                                            <div class="font-medium"><?php echo htmlspecialchars($applicant['job_title']); ?></div>
                                            <?php if (!empty($applicant['job_code'])): ?>
                                            <div class="text-xs text-white/40"><?php echo htmlspecialchars($applicant['job_code']); ?></div>
                                            <?php endif; ?>
                                            <?php else: ?>
                                            <span class="text-white/40">General Application</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="py-3">
                                            <div class="text-sm"><?php echo date('M d, Y', strtotime($applicant['applied_at'])); ?></div>
                                            <div class="text-xs text-white/40"><?php echo timeAgo($applicant['applied_at']); ?></div>
                                        </td>
                                        <td class="py-3">
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php 
                                                echo ucfirst(str_replace('_', ' ', $status));
                                                ?>
                                            </span>
                                        </td>
                                        <td class="py-3">
                                            <a href="?page=applicant&subpage=applicant-profiles&id=<?php echo $applicant['id']; ?>" class="table-action" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Applicants by Position & Status Distribution -->
                    <div class="space-y-6">
                        <!-- By Position -->
                        <div class="dashboard-card p-6 animate-fadeInUp">
                            <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                                <i class="fas fa-chart-pie text-blue-400"></i>
                                Applicants by Position
                            </h3>
                            
                            <?php if (empty($positions) || ($applicant_stats['total'] ?? 0) == 0): ?>
                            <div class="text-center py-8">
                                <i class="fas fa-chart-bar text-4xl text-white/20 mb-3"></i>
                                <p class="text-white/60 text-sm">No position data available</p>
                            </div>
                            <?php else: ?>
                                <?php foreach ($positions as $pos): 
                                    $position_title = $pos['position_title'] ?? 'Unspecified Position';
                                    $count = $pos['count'] ?? 0;
                                    $percentage = ($applicant_stats['total'] ?? 0) > 0 ? ($count / $applicant_stats['total']) * 100 : 0;
                                ?>
                                <div class="mb-4">
                                    <div class="flex justify-between items-center mb-1">
                                        <span class="text-sm font-medium truncate max-w-[150px]" title="<?php echo htmlspecialchars($position_title); ?>">
                                            <?php echo htmlspecialchars($position_title); ?>
                                        </span>
                                        <span class="text-sm font-bold text-blue-400"><?php echo $count; ?></span>
                                    </div>
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: <?php echo $percentage; ?>%"></div>
                                    </div>
                                    <div class="text-xs text-white/40 mt-1 text-right">
                                        <?php echo number_format($percentage, 1); ?>%
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Status Distribution -->
                        <div class="dashboard-card p-6 animate-fadeInUp">
                            <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                                <i class="fas fa-chart-line text-blue-400"></i>
                                Status Distribution
                            </h3>
                            
                            <div class="space-y-3">
                                <?php 
                                $statuses = [
                                    'new' => 'New',
                                    'in_review' => 'In Review',
                                    'shortlisted' => 'Shortlisted',
                                    'interviewed' => 'Interviewed',
                                    'offered' => 'Offered',
                                    'hired' => 'Hired',
                                    'rejected' => 'Rejected'
                                ];
                                
                                foreach ($statuses as $key => $label):
                                    $count = $applicant_stats[$key] ?? 0;
                                    $percentage = ($applicant_stats['total'] ?? 0) > 0 ? ($count / $applicant_stats['total']) * 100 : 0;
                                ?>
                                <div class="flex items-center gap-3">
                                    <span class="w-3 h-3 rounded-full" style="background: <?php echo $status_colors[$key]; ?>"></span>
                                    <span class="flex-1 text-sm"><?php echo $label; ?></span>
                                    <span class="text-sm font-medium"><?php echo $count; ?></span>
                                    <span class="text-xs text-white/40 w-12 text-right"><?php echo number_format($percentage, 1); ?>%</span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <hr class="my-4 border-white/10">
                            
                            <div class="flex justify-between text-sm">
                                <span class="text-white/60">Total Applicants</span>
                                <span class="font-bold"><?php echo number_format($applicant_stats['total'] ?? 0); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Second Row -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- Application Trends Chart -->
                    <div class="dashboard-card p-6 animate-fadeInUp">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold flex items-center gap-2">
                                <i class="fas fa-chart-bar text-blue-400"></i>
                                Application Trends (Last 7 Days)
                            </h3>
                            <select id="trendPeriod" class="bg-white/5 border border-white/10 rounded-lg px-3 py-1 text-sm focus:outline-none focus:border-white/30">
                                <option value="7">7 Days</option>
                                <option value="30">30 Days</option>
                            </select>
                        </div>
                        
                        <?php if (empty($trends)): ?>
                        <div class="text-center py-12">
                            <i class="fas fa-chart-line text-4xl text-white/20 mb-3"></i>
                            <p class="text-white/60">No application data available</p>
                        </div>
                        <?php else: ?>
                        <div style="height: 200px;">
                            <canvas id="trendChart"></canvas>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Recent Activity -->
                    <div class="dashboard-card p-6 animate-fadeInUp">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold flex items-center gap-2">
                                <i class="fas fa-history text-blue-400"></i>
                                Recent Activity
                            </h3>
                            <a href="?page=activity-logs" class="text-sm text-white/60 hover:text-white transition-colors">
                                View All
                            </a>
                        </div>
                        
                        <?php if (empty($activities)): ?>
                        <div class="text-center py-12">
                            <i class="fas fa-history text-4xl text-white/20 mb-3"></i>
                            <p class="text-white/60">No recent activity</p>
                        </div>
                        <?php else: ?>
                        <div class="space-y-4">
                            <?php foreach ($activities as $activity): ?>
                            <div class="flex items-start gap-3 pb-3 border-b border-white/5 last:border-0">
                                <div class="w-8 h-8 bg-white/5 rounded-full flex items-center justify-center flex-shrink-0">
                                    <i class="fas fa-user-circle text-white/40"></i>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-sm font-medium"><?php echo htmlspecialchars($activity['full_name'] ?? $activity['username'] ?? 'System'); ?></div>
                                    <div class="text-xs text-white/60 truncate"><?php echo htmlspecialchars($activity['description'] ?? $activity['action']); ?></div>
                                    <div class="text-xs text-white/40 mt-1">
                                        <?php echo timeAgo($activity['created_at']); ?>
                                    </div>
                                </div>
                                <div class="text-xs text-white/40">
                                    <i class="fas fa-circle" style="font-size: 6px;"></i>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Quick Actions -->
                <div class="dashboard-card p-6 animate-fadeInUp">
                    <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-bolt text-blue-400"></i>
                        Quick Actions
                    </h3>
                    
                    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3">
                        <a href="?page=applicant&subpage=applicant-profiles&action=new" class="quick-action-btn flex flex-col items-center text-center py-4">
                            <i class="fas fa-user-plus text-xl mb-2"></i>
                            <span class="text-xs">Add Applicant</span>
                        </a>
                        
                        <a href="?page=applicant&subpage=document-verification" class="quick-action-btn flex flex-col items-center text-center py-4">
                            <i class="fas fa-file-signature text-xl mb-2"></i>
                            <span class="text-xs">Verify Docs</span>
                        </a>
                        
                        <a href="?page=applicant&subpage=applicant-communication" class="quick-action-btn flex flex-col items-center text-center py-4">
                            <i class="fas fa-envelope text-xl mb-2"></i>
                            <span class="text-xs">Bulk Email</span>
                        </a>
                        
                        <a href="?page=recruitment&subpage=interview-schedule" class="quick-action-btn flex flex-col items-center text-center py-4">
                            <i class="fas fa-calendar-alt text-xl mb-2"></i>
                            <span class="text-xs">Schedule</span>
                        </a>
                        
                        <a href="?page=applicant&subpage=application-status" class="quick-action-btn flex flex-col items-center text-center py-4">
                            <i class="fas fa-chart-pie text-xl mb-2"></i>
                            <span class="text-xs">Reports</span>
                        </a>
                        
                        <a href="?page=recruitment&subpage=job-posting" class="quick-action-btn primary flex flex-col items-center text-center py-4">
                            <i class="fas fa-plus-circle text-xl mb-2"></i>
                            <span class="text-xs">New Job</span>
                        </a>
                    </div>
                </div>
                
                <!-- Footer -->
                <footer class="mt-6 p-4 border-t border-white/10 text-sm text-white/60 glass-effect rounded-2xl">
                    <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-4">
                        <div class="flex items-center gap-3">
                            <span class="font-bold tracking-wider">RECRUIT SUITE</span>
                            <span class="hidden sm:inline">•</span>
                            <span class="hidden sm:inline">v3.2.0 • Last sync: <?php echo date('M d, Y H:i'); ?></span>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="hidden md:inline"><?php echo number_format($applicant_stats['total'] ?? 0); ?> Total Applicants • 
                                <?php echo number_format($applicant_stats['new'] ?? 0); ?> New</span>
                            <span class="hidden md:inline">|</span>
                            <span class="text-green-400 flex items-center gap-1">
                                <i class="fas fa-circle text-xs"></i> ATS Active
                            </span>
                        </div>
                    </div>
                </footer>
            </main>
        </div>
    </div>
    
    <!-- Scroll to Top Button -->
    <button id="scrollTopBtn" onclick="scrollToTop()" class="fixed bottom-4 sm:bottom-8 right-4 sm:right-8 w-10 h-10 sm:w-12 sm:h-12 bg-white text-black rounded-full flex items-center justify-center opacity-0 invisible transition-all hover:-translate-y-1 hover:shadow-[0_10px_30px_rgba(255,255,255,0.3)] z-40">
        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
        </svg>
    </button>
    
    <script>
        // Notifications dropdown toggle
        function toggleNotifications() {
            const dropdown = document.getElementById('notificationsDropdown');
            dropdown.classList.toggle('hidden');
        }
        
        // Close notifications when clicking outside
        document.addEventListener('click', function(event) {
            const dropdown = document.getElementById('notificationsDropdown');
            const notificationsBtn = event.target.closest('button[onclick*="toggleNotifications"]');
            if (dropdown && !dropdown.contains(event.target) && !notificationsBtn) {
                dropdown.classList.add('hidden');
            }
        });
        
        // Update current date and time
        function updateDateTime() {
            const now = new Date();
            const options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric', hour: '2-digit', minute: '2-digit', second: '2-digit' };
            document.getElementById('currentDateTime').textContent = now.toLocaleDateString('en-US', options);
        }
        updateDateTime();
        setInterval(updateDateTime, 1000);
        
        // Scroll to top button
        const scrollTopBtn = document.getElementById('scrollTopBtn');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 500) {
                scrollTopBtn.classList.remove('opacity-0', 'invisible');
                scrollTopBtn.classList.add('opacity-100', 'visible');
            } else {
                scrollTopBtn.classList.add('opacity-0', 'invisible');
                scrollTopBtn.classList.remove('opacity-100', 'visible');
            }
        });
        
        function scrollToTop() {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        
        // Initialize trend chart if data exists
        <?php if (!empty($trends)): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const ctx = document.getElementById('trendChart').getContext('2d');
            
            // Format dates for labels
            const labels = <?php echo json_encode(array_map(function($item) {
                return date('M d', strtotime($item['date']));
            }, $trends)); ?>;
            
            const data = <?php echo json_encode(array_column($trends, 'count')); ?>;
            
            new Chart(ctx, {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Applications',
                        data: data,
                        borderColor: '#0e4c92',
                        backgroundColor: 'rgba(14, 76, 146, 0.1)',
                        borderWidth: 2,
                        pointBackgroundColor: '#0e4c92',
                        pointBorderColor: '#fff',
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        tension: 0.4,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            display: false
                        },
                        tooltip: {
                            backgroundColor: 'rgba(0, 0, 0, 0.8)',
                            titleColor: '#fff',
                            bodyColor: 'rgba(255, 255, 255, 0.8)',
                            borderColor: 'rgba(255, 255, 255, 0.1)',
                            borderWidth: 1
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: {
                                color: 'rgba(255, 255, 255, 0.05)'
                            },
                            ticks: {
                                color: 'rgba(255, 255, 255, 0.5)',
                                stepSize: 1
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            },
                            ticks: {
                                color: 'rgba(255, 255, 255, 0.5)',
                                maxRotation: 45,
                                minRotation: 45
                            }
                        }
                    }
                }
            });
        });
        <?php endif; ?>
        
        // Handle period change for trends
        document.getElementById('trendPeriod')?.addEventListener('change', function() {
            // Here you would typically fetch new data via AJAX
            // For now, just reload the page with a parameter
            window.location.href = '?page=applicant&subpage=dashboard&days=' + this.value;
        });
        
        // dummy function for sidebar toggle
        function toggleSidebar() {
            // Implement your sidebar toggle logic here
            console.log('Sidebar toggle clicked');
        }
    </script>
</body>
</html>