<?php
// profile.php
require_once '../config/database.php';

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

$user_id = $_SESSION['user_id'];

// Function to log activities
function logActivity($pdo, $user_id, $action, $description) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO activity_log (user_id, action, description, ip_address, user_agent) 
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $user_id,
            $action,
            $description,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null
        ]);
    } catch (Exception $e) {
        // Silently fail
    }
}

// Handle profile update
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_profile'])) {
        $full_name = $_POST['full_name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $company_name = $_POST['company_name'];
        
        // Update user information
        $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, company_name = ?, updated_at = NOW() WHERE id = ?");
        if ($stmt->execute([$full_name, $email, $phone, $company_name, $user_id])) {
            logActivity($pdo, $user_id, 'update_profile', "Updated profile information");
            $success_message = "Profile updated successfully!";
            
            // Update session
            $_SESSION['full_name'] = $full_name;
            $_SESSION['email'] = $email;
        } else {
            $error_message = "Failed to update profile.";
        }
    }
    
    if (isset($_POST['change_password'])) {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        $stmt = $pdo->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch();
        
        if (password_verify($current_password, $user['password'])) {
            if ($new_password === $confirm_password) {
                $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
                if ($stmt->execute([$hashed_password, $user_id])) {
                    logActivity($pdo, $user_id, 'change_password', "Changed password");
                    $success_message = "Password changed successfully!";
                } else {
                    $error_message = "Failed to change password.";
                }
            } else {
                $error_message = "New passwords do not match.";
            }
        } else {
            $error_message = "Current password is incorrect.";
        }
    }
    
    if (isset($_POST['upload_photo'])) {
        if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] == 0) {
            $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
            $file_type = $_FILES['profile_photo']['type'];
            $file_size = $_FILES['profile_photo']['size'];
            
            // Check file type
            if (!in_array($file_type, $allowed_types)) {
                $error_message = "Only JPG, PNG, and GIF files are allowed.";
            } 
            // Check file size (max 2MB)
            elseif ($file_size > 2 * 1024 * 1024) {
                $error_message = "File size must be less than 2MB.";
            } 
            else {
                // Create upload directory if it doesn't exist
                $upload_dir = 'uploads/profiles/';
                if (!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                // Generate unique filename
                $file_extension = pathinfo($_FILES['profile_photo']['name'], PATHINFO_EXTENSION);
                $file_name = 'profile_' . $user_id . '_' . time() . '.' . $file_extension;
                $file_path = $upload_dir . $file_name;
                
                // Upload file
                if (move_uploaded_file($_FILES['profile_photo']['tmp_name'], $file_path)) {
                    // Update user profile picture in database
                    $stmt = $pdo->prepare("UPDATE users SET profile_picture = ?, updated_at = NOW() WHERE id = ?");
                    if ($stmt->execute([$file_path, $user_id])) {
                        logActivity($pdo, $user_id, 'upload_photo', "Uploaded profile photo");
                        $success_message = "Profile photo uploaded successfully!";
                        
                        // Update session
                        $_SESSION['profile_picture'] = $file_path;
                    } else {
                        $error_message = "Failed to update profile photo in database.";
                    }
                } else {
                    $error_message = "Failed to upload file.";
                }
            }
        } else {
            $error_message = "Please select a file to upload.";
        }
    }
}

// Get user information
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Get user activity log
$stmt = $pdo->prepare("
    SELECT * FROM activity_log 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$stmt->execute([$user_id]);
$activities = $stmt->fetchAll();

// Get user statistics
$stats = [];

// Total applications reviewed (if user is an evaluator)
if ($user['role'] == 'admin' || $user['role'] == 'merchandiser') {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM screening_evaluations WHERE evaluated_by = ?");
    $stmt->execute([$user_id]);
    $stats['evaluations'] = $stmt->fetchColumn();
    
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM interviews WHERE interviewer_id = ?");
    $stmt->execute([$user_id]);
    $stats['interviews'] = $stmt->fetchColumn();
}

// Get role display name
$role_names = [
    'admin' => 'Administrator',
    'merchandiser' => 'Merchandiser',
    'store_manager' => 'Store Manager',
    'procurement_officer' => 'Procurement Officer'
];
$role_display = $role_names[$user['role']] ?? ucfirst($user['role']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | Recruitment Operations</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        
        @keyframes modalPop {
            from { transform: scale(0.9); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.7; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        .animate-fadeIn { animation: fadeIn 0.3s ease; }
        .animate-modalPop { animation: modalPop 0.3s ease; }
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
        
        /* Profile Photo Styles */
        .profile-photo-container {
            position: relative;
            width: 150px;
            height: 150px;
            margin: 0 auto;
        }
        
        .profile-photo {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 30px rgba(14, 76, 146, 0.3);
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 48px;
            font-weight: 600;
        }
        
        .profile-photo-overlay {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 40px;
            height: 40px;
            background: #4086e4;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            cursor: pointer;
            transition: all 0.3s ease;
            border: 2px solid rgba(255, 255, 255, 0.3);
        }
        
        .profile-photo-overlay:hover {
            transform: scale(1.1);
            background: #0e4c92;
            box-shadow: 0 5px 15px rgba(14, 76, 146, 0.4);
        }
        
        /* Info Cards */
        .info-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 25px;
            height: 100%;
        }
        
        .info-title {
            font-size: 18px;
            font-weight: 600;
            color: white;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .info-title i {
            color: #4086e4;
        }
        
        .info-item {
            margin-bottom: 15px;
        }
        
        .info-label {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .info-label i {
            color: #4086e4;
            width: 16px;
        }
        
        .info-value {
            font-size: 16px;
            font-weight: 500;
            color: white;
            padding-left: 21px;
        }
        
        /* Form Styles */
        .form-group {
            margin-bottom: 20px;
        }
        
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.8);
            margin-bottom: 8px;
        }
        
        .form-group label i {
            color: #4086e4;
            margin-right: 5px;
        }
        
        .form-group input,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            font-size: 14px;
            color: white;
            transition: all 0.3s;
        }
        
        .form-group input:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #4086e4;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .form-group input[readonly] {
            background: rgba(255, 255, 255, 0.02);
            color: rgba(255, 255, 255, 0.5);
            cursor: not-allowed;
        }
        
        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            color: white;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.3);
        }
        
        .btn-secondary {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: white;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }
        
        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.1);
            transform: translateY(-2px);
            border-color: rgba(255, 255, 255, 0.2);
        }
        
        .btn-danger {
            background: rgba(231, 76, 60, 0.2);
            border: 1px solid rgba(231, 76, 60, 0.3);
            color: #e74c3c;
            padding: 12px 24px;
            border-radius: 12px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        
        .btn-danger:hover {
            background: rgba(231, 76, 60, 0.3);
            transform: translateY(-2px);
        }
        
        /* Activity Timeline */
        .activity-timeline {
            position: relative;
            padding-left: 30px;
        }
        
        .activity-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .activity-item {
            position: relative;
            padding-bottom: 20px;
        }
        
        .activity-item::before {
            content: '';
            position: absolute;
            left: -30px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #4086e4;
            border: 2px solid rgba(255, 255, 255, 0.2);
            z-index: 1;
        }
        
        .activity-time {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.4);
            margin-bottom: 5px;
        }
        
        .activity-text {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.8);
        }
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.2rem;
            padding: 20px;
            text-align: center;
        }
        
        .stat-value {
            font-size: 32px;
            font-weight: 700;
            color: white;
            line-height: 1.2;
        }
        
        .stat-label {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 5px;
        }
        
        /* Alert Messages */
        .alert-success {
            background: rgba(46, 204, 113, 0.1);
            border: 1px solid rgba(46, 204, 113, 0.3);
            color: #2ecc71;
            padding: 15px;
            border-radius: 1rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-error {
            background: rgba(231, 76, 60, 0.1);
            border: 1px solid rgba(231, 76, 60, 0.3);
            color: #e74c3c;
            padding: 15px;
            border-radius: 1rem;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(8px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            background: rgba(0, 0, 0, 0.95);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 1.5rem;
            padding: 30px;
            max-width: 450px;
            width: 90%;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5);
            animation: modalPop 0.3s ease;
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .modal-header h3 {
            font-size: 20px;
            font-weight: 600;
            color: white;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .modal-header h3 i {
            color: #4086e4;
        }
        
        .modal-close {
            font-size: 24px;
            cursor: pointer;
            color: rgba(255, 255, 255, 0.5);
            transition: color 0.3s;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        /* File Input */
        .file-input {
            position: relative;
            margin-bottom: 20px;
        }
        
        .file-input input[type="file"] {
            position: absolute;
            opacity: 0;
            width: 100%;
            height: 100%;
            cursor: pointer;
        }
        
        .file-label {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 40px 20px;
            background: rgba(255, 255, 255, 0.03);
            border: 2px dashed rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            text-align: center;
            justify-content: center;
            flex-direction: column;
            transition: all 0.3s;
        }
        
        .file-label i {
            font-size: 40px;
            color: #4086e4;
        }
        
        .file-label span {
            color: rgba(255, 255, 255, 0.6);
            font-size: 14px;
        }
        
        .file-input:hover .file-label {
            border-color: #4086e4;
            background: rgba(64, 134, 228, 0.05);
        }
        
        /* Notification Dot */
        .notification-dot {
            width: 8px; height: 8px; background: #ef4444; border-radius: 50%;
            animation: pulse 2s infinite;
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
        
        /* Responsive */
        @media (max-width: 768px) {
            .profile-photo-container {
                width: 120px;
                height: 120px;
            }
            
            .profile-photo {
                width: 120px;
                height: 120px;
                font-size: 36px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    <div class="flex h-screen overflow-hidden">
        
        <!-- Include Sidebar -->
        <?php include 'sidebar.php'; ?>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Header -->
            <header class="glass-effect border-b border-white/10 p-4 sticky top-0 z-40">
                <div class="flex justify-between items-center">
                    <button class="mobile-menu-btn p-2 rounded-lg hover:bg-white/10 transition-all md:hidden" onclick="toggleSidebar()">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold tracking-tight">My Profile</h1>
                        <span class="text-sm bg-white/10 text-white px-3 py-1 rounded-full border border-white/20">Account Settings</span>
                    </div>
                    
                    <div class="flex items-center gap-4">
                        <!-- Notifications -->
                        <div class="relative">
                            <button class="relative p-2 rounded-lg hover:bg-white/10 transition-all" onclick="toggleNotifications()">
                                <i class="fas fa-bell text-xl"></i>
                                <?php
                                $notif_check = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
                                $notif_check->execute([$user_id]);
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
                                    $notif_stmt->execute([$user_id]);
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
                                <span class="gradient-text">Account Settings</span>
                            </h2>
                            <p class="text-white/70">Manage your profile information and account security</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Last Login</div>
                                <div class="text-sm font-semibold" id="lastLogin"><?php echo isset($_SESSION['last_login']) ? date('M d, Y H:i', strtotime($_SESSION['last_login'])) : 'First time'; ?></div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-user-cog text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Alert Messages -->
                <?php if ($success_message): ?>
                <div class="alert-success animate-fadeIn">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
                <?php endif; ?>

                <?php if ($error_message): ?>
                <div class="alert-error animate-fadeIn">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <!-- Profile Overview -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Profile Photo Card -->
                    <div class="info-card animate-fadeInUp delay-200">
                        <div class="profile-photo-container">
                            <?php 
                            $profile_pic = !empty($user['profile_picture']) && file_exists($user['profile_picture']) ? $user['profile_picture'] : null;
                            $initials = strtoupper(substr($user['full_name'] ?? $user['username'], 0, 2)) ?: 'U';
                            ?>
                            <?php if ($profile_pic): ?>
                                <img src="<?php echo htmlspecialchars($profile_pic); ?>" alt="Profile" class="profile-photo" id="profilePhoto">
                            <?php else: ?>
                                <div class="profile-photo" id="profilePhoto">
                                    <?php echo $initials; ?>
                                </div>
                            <?php endif; ?>
                            <div class="profile-photo-overlay" onclick="openPhotoModal()">
                                <i class="fas fa-camera"></i>
                            </div>
                        </div>
                        
                        <div class="text-center mt-4">
                            <h3 class="text-xl font-bold"><?php echo htmlspecialchars($user['full_name'] ?: $user['username']); ?></h3>
                            <p class="text-sm text-white/60"><?php echo $role_display; ?></p>
                            <p class="text-xs text-white/40 mt-2">Member since <?php echo date('F Y', strtotime($user['created_at'])); ?></p>
                        </div>
                        
                        <?php if (!empty($stats)): ?>
                        <div class="stats-grid mt-4">
                            <?php if (isset($stats['evaluations'])): ?>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $stats['evaluations']; ?></div>
                                <div class="stat-label">Evaluations</div>
                            </div>
                            <?php endif; ?>
                            <?php if (isset($stats['interviews'])): ?>
                            <div class="stat-card">
                                <div class="stat-value"><?php echo $stats['interviews']; ?></div>
                                <div class="stat-label">Interviews</div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Personal Information -->
                    <div class="info-card lg:col-span-2 animate-fadeInUp delay-300">
                        <div class="info-title">
                            <i class="fas fa-user"></i> Personal Information
                        </div>
                        
                        <form method="POST" class="space-y-4">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div class="form-group">
                                    <label><i class="fas fa-user"></i> Full Name</label>
                                    <input type="text" name="full_name" value="<?php echo htmlspecialchars($user['full_name'] ?? ''); ?>" placeholder="Your full name">
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-envelope"></i> Email Address</label>
                                    <input type="email" name="email" value="<?php echo htmlspecialchars($user['email']); ?>" placeholder="your@email.com">
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-phone"></i> Phone Number</label>
                                    <input type="text" name="phone" value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>" placeholder="+63 XXX XXX XXXX">
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-building"></i> Company</label>
                                    <input type="text" name="company_name" value="<?php echo htmlspecialchars($user['company_name'] ?? ''); ?>" placeholder="Company name">
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-user-tag"></i> Username</label>
                                    <input type="text" value="<?php echo htmlspecialchars($user['username']); ?>" readonly disabled>
                                </div>
                                
                                <div class="form-group">
                                    <label><i class="fas fa-badge-check"></i> Role</label>
                                    <input type="text" value="<?php echo $role_display; ?>" readonly disabled>
                                </div>
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="submit" name="update_profile" class="btn-primary">
                                    <i class="fas fa-save"></i> Update Profile
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Security & Activity -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Change Password -->
                    <div class="info-card animate-fadeInUp delay-400">
                        <div class="info-title">
                            <i class="fas fa-lock"></i> Change Password
                        </div>
                        
                        <form method="POST" class="space-y-4">
                            <div class="form-group">
                                <label><i class="fas fa-key"></i> Current Password</label>
                                <input type="password" name="current_password" required placeholder="Enter current password">
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-lock"></i> New Password</label>
                                <input type="password" name="new_password" required placeholder="Enter new password" minlength="6">
                            </div>
                            
                            <div class="form-group">
                                <label><i class="fas fa-check-circle"></i> Confirm New Password</label>
                                <input type="password" name="confirm_password" required placeholder="Confirm new password" minlength="6">
                            </div>
                            
                            <div class="flex justify-end">
                                <button type="submit" name="change_password" class="btn-secondary">
                                    <i class="fas fa-sync-alt"></i> Change Password
                                </button>
                            </div>
                        </form>
                        
                        <div class="mt-4 p-4 bg-white/5 rounded-xl">
                            <p class="text-xs text-white/40 flex items-center gap-2">
                                <i class="fas fa-info-circle text-blue-400"></i>
                                Password must be at least 6 characters long and include a mix of letters and numbers for better security.
                            </p>
                        </div>
                    </div>

                    <!-- Recent Activity -->
                    <div class="info-card animate-fadeInUp delay-500">
                        <div class="info-title">
                            <i class="fas fa-history"></i> Recent Activity
                        </div>
                        
                        <?php if (empty($activities)): ?>
                        <div class="text-center py-8 text-white/40">
                            <i class="fas fa-history text-4xl mb-3 opacity-30"></i>
                            <p>No recent activity</p>
                        </div>
                        <?php else: ?>
                        <div class="activity-timeline">
                            <?php foreach ($activities as $activity): ?>
                            <div class="activity-item">
                                <div class="activity-time">
                                    <?php echo date('M d, Y h:i A', strtotime($activity['created_at'])); ?>
                                </div>
                                <div class="activity-text">
                                    <?php echo htmlspecialchars($activity['description'] ?: $activity['action']); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        
                        <div class="mt-4 text-right">
                            <a href="?page=activity-logs" class="text-sm text-blue-400 hover:text-blue-300 transition-colors">
                                View All Activity <i class="fas fa-arrow-right ml-1"></i>
                            </a>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Danger Zone -->
                <div class="info-card mt-6 border-red-500/20 animate-fadeInUp">
                    <div class="info-title text-red-400">
                        <i class="fas fa-exclamation-triangle"></i> Danger Zone
                    </div>
                    
                    <div class="flex flex-col md:flex-row items-center justify-between gap-4">
                        <div>
                            <h4 class="font-semibold text-white">Deactivate Account</h4>
                            <p class="text-sm text-white/40">Once you deactivate your account, you will lose access to all data and cannot undo this action.</p>
                        </div>
                        <button class="btn-danger whitespace-nowrap" onclick="alert('Please contact administrator to deactivate account.')">
                            <i class="fas fa-trash-alt"></i> Deactivate Account
                        </button>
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
                            <span class="hidden md:inline"><?php echo htmlspecialchars($user['email']); ?></span>
                            <span class="hidden md:inline">|</span>
                            <span class="text-green-400 flex items-center gap-1">
                                <i class="fas fa-circle text-xs"></i> Account Active
                            </span>
                        </div>
                    </div>
                </footer>
            </main>
        </div>
    </div>

    <!-- Upload Photo Modal -->
    <div id="photoModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-camera"></i> Upload Profile Photo</h3>
                <span class="modal-close" onclick="closePhotoModal()">&times;</span>
            </div>
            
            <form method="POST" enctype="multipart/form-data">
                <div class="file-input">
                    <input type="file" name="profile_photo" id="profile_photo" accept="image/jpeg,image/png,image/jpg,image/gif" required onchange="previewImage(this)">
                    <div class="file-label">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <span>Click to browse or drag and drop</span>
                        <span class="text-xs text-white/40">JPG, PNG, GIF up to 2MB</span>
                    </div>
                </div>
                
                <!-- Image Preview -->
                <div id="imagePreview" class="hidden mb-4 text-center">
                    <p class="text-sm text-white/60 mb-2">Preview:</p>
                    <img id="preview" src="#" alt="Preview" style="max-width: 150px; max-height: 150px; border-radius: 50%; margin: 0 auto; border: 3px solid rgba(255,255,255,0.2);">
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closePhotoModal()">Cancel</button>
                    <button type="submit" name="upload_photo" class="btn-primary">
                        <i class="fas fa-upload"></i> Upload Photo
                    </button>
                </div>
            </form>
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
        
        // Photo Modal Functions
        function openPhotoModal() {
            document.getElementById('photoModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closePhotoModal() {
            document.getElementById('photoModal').classList.remove('active');
            document.body.style.overflow = '';
            // Reset file input and preview
            document.getElementById('profile_photo').value = '';
            document.getElementById('imagePreview').classList.add('hidden');
        }

        // Preview image before upload
        function previewImage(input) {
            const preview = document.getElementById('preview');
            const previewContainer = document.getElementById('imagePreview');
            
            if (input.files && input.files[0]) {
                const reader = new FileReader();
                
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    previewContainer.classList.remove('hidden');
                }
                
                reader.readAsDataURL(input.files[0]);
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('photoModal');
            if (event.target == modal) {
                closePhotoModal();
            }
        }
        
        // Close modal on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closePhotoModal();
            }
        });
        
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
        
        // Confirm password match
        document.querySelector('form button[name="change_password"]')?.addEventListener('click', function(e) {
            const newPass = document.querySelector('input[name="new_password"]').value;
            const confirmPass = document.querySelector('input[name="confirm_password"]').value;
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                alert('New passwords do not match!');
            }
        });
        
        // dummy function for sidebar toggle
        function toggleSidebar() {
            // Implement your sidebar toggle logic here
            console.log('Sidebar toggle clicked');
        }
    </script>
</body>
</html>