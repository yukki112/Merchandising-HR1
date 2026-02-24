<?php
// recruitment_document_verification.php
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

// Helper function to get file path
function getFilePath($path) {
    if (empty($path)) {
        return null;
    }
    
    // Check if file exists
    if (file_exists($path)) {
        return $path;
    }
    
    // Try with different base paths
    $base_paths = [
        '../../',
        '../',
        ''
    ];
    
    foreach ($base_paths as $base) {
        $test_path = $base . $path;
        if (file_exists($test_path)) {
            return $test_path;
        }
    }
    
    return null;
}

// Add documents_verified column if it doesn't exist
try {
    $stmt = $pdo->query("SHOW COLUMNS FROM job_applications LIKE 'documents_verified'");
    if ($stmt->rowCount() == 0) {
        $pdo->exec("ALTER TABLE job_applications ADD COLUMN documents_verified TINYINT(1) DEFAULT 0 AFTER cover_letter_path");
    }
} catch (Exception $e) {
    // Column might already exist
}

// Handle document verification
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['verify_all'])) {
        $applicant_id = $_POST['applicant_id'];
        $verified = $_POST['verified'] ?? 1;
        
        // Update documents_verified in job_applications table
        $stmt = $pdo->prepare("UPDATE job_applications SET documents_verified = ? WHERE id = ?");
        if ($stmt->execute([$verified, $applicant_id])) {
            logActivity($pdo, $_SESSION['user_id'], 'verify_all_documents', "Verified all documents for applicant #$applicant_id");
            $success_message = "All documents verified successfully!";
        }
    } elseif (isset($_POST['verify_single'])) {
        $applicant_id = $_POST['applicant_id'];
        $doc_type = $_POST['doc_type'];
        $verified = $_POST['verified'] ?? 1;
        
        // For now, we'll just update the main documents_verified flag
        // You might want to add separate columns for each document type if needed
        $stmt = $pdo->prepare("UPDATE job_applications SET documents_verified = ? WHERE id = ?");
        if ($stmt->execute([$verified, $applicant_id])) {
            logActivity($pdo, $_SESSION['user_id'], 'verify_document', "Verified $doc_type for applicant #$applicant_id");
            $success_message = "Document verification updated!";
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'pending';
$search_filter = $_GET['search'] ?? '';

// Get all applicants with their document status
$query = "
    SELECT 
        a.id,
        a.first_name,
        a.last_name,
        a.application_number,
        a.email,
        a.phone,
        a.resume_path,
        a.cover_letter_path,
        a.photo_path,
        a.documents_verified,
        a.applied_at,
        a.notes,
        jp.title as job_title,
        jp.job_code,
        jp.department
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    WHERE 1=1
";

$params = [];

// Status filter
if ($status_filter === 'pending') {
    $query .= " AND (a.documents_verified = 0 OR a.documents_verified IS NULL)";
} elseif ($status_filter === 'verified') {
    $query .= " AND a.documents_verified = 1";
}

// Search filter
if (!empty($search_filter)) {
    $query .= " AND (a.first_name LIKE ? OR a.last_name LIKE ? OR a.application_number LIKE ? OR a.email LIKE ?)";
    $search_term = "%$search_filter%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

$query .= " ORDER BY a.applied_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$applicants = $stmt->fetchAll();

// Get selected applicant for modal
$selected_applicant = null;
if (isset($_GET['view_applicant'])) {
    $applicant_id = (int)$_GET['view_applicant'];
    
    $stmt = $pdo->prepare("
        SELECT a.*, jp.title as job_title, jp.job_code, jp.department
        FROM job_applications a
        LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
        WHERE a.id = ?
    ");
    $stmt->execute([$applicant_id]);
    $selected_applicant = $stmt->fetch();
}

// Get statistics
$stats = [];

// Total applicants with pending documents
$stmt = $pdo->query("
    SELECT COUNT(*) as count
    FROM job_applications
    WHERE documents_verified = 0 OR documents_verified IS NULL
");
$stats['pending_applicants'] = $stmt->fetchColumn();

// Total applicants with all documents verified
$stmt = $pdo->query("
    SELECT COUNT(*) as count
    FROM job_applications
    WHERE documents_verified = 1
");
$stats['verified_applicants'] = $stmt->fetchColumn();

// Total documents pending (count each document type separately)
$stmt = $pdo->query("
    SELECT 
        SUM(CASE WHEN (resume_path IS NOT NULL AND resume_path != '' AND (documents_verified = 0 OR documents_verified IS NULL)) THEN 1 ELSE 0 END) +
        SUM(CASE WHEN (cover_letter_path IS NOT NULL AND cover_letter_path != '' AND (documents_verified = 0 OR documents_verified IS NULL)) THEN 1 ELSE 0 END) as total
    FROM job_applications
");
$stats['pending_documents'] = $stmt->fetchColumn();

// Total documents verified
$stmt = $pdo->query("
    SELECT 
        SUM(CASE WHEN (resume_path IS NOT NULL AND resume_path != '' AND documents_verified = 1) THEN 1 ELSE 0 END) +
        SUM(CASE WHEN (cover_letter_path IS NOT NULL AND cover_letter_path != '' AND documents_verified = 1) THEN 1 ELSE 0 END) as total
    FROM job_applications
");
$stats['verified_documents'] = $stmt->fetchColumn();

// Status colors for badges
$status_colors = [
    'pending' => '#f39c12',
    'verified' => '#27ae60'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document Verification | Recruitment Operations</title>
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
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        .animate-fadeIn { animation: fadeIn 0.3s ease; }
        .animate-modalPop { animation: modalPop 0.3s ease; }
        .delay-200 { animation-delay: 0.2s; }
        .delay-300 { animation-delay: 0.3s; }
        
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
        
        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
        }
        
        .stat-card:hover {
            border-color: rgba(255, 255, 255, 0.2);
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }
        
        .stat-icon-3d {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            color: white;
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.3);
        }
        
        .stat-content {
            flex: 1;
        }
        
        .stat-label {
            display: block;
            font-size: 13px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .stat-value {
            display: block;
            font-size: 24px;
            font-weight: 700;
            color: white;
            line-height: 1.2;
        }
        
        /* Table Styles */
        .table-container {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
            overflow-x: auto;
        }
        
        .unique-table {
            width: 100%;
            border-collapse: collapse;
        }
        
        .unique-table th {
            text-align: left;
            padding: 15px;
            background: rgba(255, 255, 255, 0.05);
            color: rgba(255, 255, 255, 0.7);
            font-weight: 600;
            font-size: 13px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .unique-table td {
            padding: 15px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
            color: rgba(255, 255, 255, 0.9);
            font-size: 14px;
            vertical-align: middle;
        }
        
        .unique-table tr:hover td {
            background: rgba(255, 255, 255, 0.03);
        }
        
        /* Avatar/Photo Styles */
        .applicant-photo-container {
            width: 50px;
            height: 50px;
            border-radius: 12px;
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
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 18px;
            flex-shrink: 0;
            border: 2px solid rgba(255, 255, 255, 0.2);
        }
        
        /* Modal Avatar */
        .modal-applicant-photo-container {
            width: 70px;
            height: 70px;
            border-radius: 15px;
            overflow: hidden;
            border: 3px solid rgba(255, 255, 255, 0.2);
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            box-shadow: 0 5px 15px rgba(14, 76, 146, 0.3);
        }
        
        .modal-applicant-photo {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        .modal-photo-fallback {
            width: 70px;
            height: 70px;
            border-radius: 15px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 24px;
            border: 3px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 5px 15px rgba(14, 76, 146, 0.3);
        }
        
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-pending { background: #f39c1220; color: #f39c12; }
        .status-verified { background: #27ae6020; color: #27ae60; }
        
        /* Progress Bar */
        .document-progress {
            width: 100px;
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0e4c92, #4086e4);
            border-radius: 3px;
        }
        
        /* Buttons */
        .btn-primary {
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            color: white;
            padding: 10px 20px;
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
            padding: 10px 20px;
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
        
        .btn-sm {
            padding: 8px 16px;
            font-size: 13px;
        }
        
        .btn-success {
            background: rgba(39, 174, 96, 0.2);
            border: 1px solid rgba(39, 174, 96, 0.3);
            color: #2ecc71;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
        }
        
        .btn-success:hover {
            background: rgba(39, 174, 96, 0.3);
            transform: translateY(-2px);
            border-color: #2ecc71;
        }
        
        /* Filter Section */
        .filter-section {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .filter-title {
            font-size: 16px;
            font-weight: 600;
            color: white;
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .filter-title i {
            color: #4086e4;
        }
        
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 15px;
        }
        
        .filter-item {
            display: flex;
            flex-direction: column;
            gap: 5px;
        }
        
        .filter-item label {
            font-size: 12px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.6);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .filter-item input,
        .filter-item select {
            padding: 10px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            font-size: 14px;
            color: white;
            transition: all 0.3s;
        }
        
        .filter-item input:focus,
        .filter-item select:focus {
            outline: none;
            border-color: #4086e4;
        }
        
        .filter-item input::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }
        
        .filter-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 15px;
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
            max-width: 700px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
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
        }
        
        .modal-header h3 i {
            color: #4086e4;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: rgba(255, 255, 255, 0.5);
            transition: color 0.3s;
            text-decoration: none;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        /* Applicant Info in Modal */
        .modal-applicant-info {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 20px;
        }
        
        .modal-details h4 {
            font-size: 18px;
            font-weight: 600;
            color: white;
            margin: 0 0 5px 0;
        }
        
        .modal-details p {
            margin: 3px 0;
            font-size: 14px;
            color: rgba(255, 255, 255, 0.6);
        }
        
        .modal-details i {
            color: #4086e4;
            width: 20px;
        }
        
        /* Document Cards in Modal */
        .documents-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 15px;
            margin-top: 20px;
        }
        
        .document-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 15px;
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
        }
        
        .document-card:hover {
            transform: translateY(-3px);
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.2);
        }
        
        .doc-icon-large {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        
        .doc-icon-large.resume { background: #e74c3c20; color: #e74c3c; }
        .doc-icon-large.cover_letter { background: #4086e420; color: #4086e4; }
        
        .doc-info {
            flex: 1;
        }
        
        .doc-info h5 {
            font-size: 15px;
            font-weight: 600;
            color: white;
            margin: 0 0 5px 0;
        }
        
        .doc-info p {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin: 0;
        }
        
        .doc-actions {
            display: flex;
            gap: 8px;
        }
        
        /* Modal Footer */
        .modal-footer {
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            justify-content: flex-end;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        /* Notification Dot */
        .notification-dot {
            width: 8px; height: 8px; background: #ef4444; border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.7; }
            100% { transform: scale(1); opacity: 1; }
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
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .modal-applicant-info {
                flex-direction: column;
                text-align: center;
            }
            
            .documents-grid {
                grid-template-columns: 1fr;
            }
            
            .modal-footer {
                flex-direction: column;
            }
            
            .modal-footer form {
                width: 100%;
            }
            
            .modal-footer button,
            .modal-footer a {
                width: 100%;
                justify-content: center;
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
                        <h1 class="text-2xl font-bold tracking-tight">Document Verification</h1>
                        <span class="text-sm bg-white/10 text-white px-3 py-1 rounded-full border border-white/20">Recruitment</span>
                    </div>
                    
                    <div class="flex items-center gap-4">
                        <!-- Notifications -->
                        <div class="relative">
                            <button class="relative p-2 rounded-lg hover:bg-white/10 transition-all" onclick="toggleNotifications()">
                                <i class="fas fa-bell text-xl"></i>
                                <?php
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
                        
                        <!-- Status Filter Buttons -->
                        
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
                                <span class="gradient-text">Document Verification</span>
                            </h2>
                            <p class="text-white/70">Verify applicant documents (Resume and Cover Letter)</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-file-signature text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Alert Messages -->
                <?php if (isset($success_message)): ?>
                <div class="alert-success animate-fadeIn">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="stats-grid">
                    <div class="stat-card animate-fadeInUp delay-200">
                        <div class="stat-icon-3d">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Pending Applicants</span>
                            <span class="stat-value"><?php echo $stats['pending_applicants']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-200">
                        <div class="stat-icon-3d">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Verified Applicants</span>
                            <span class="stat-value"><?php echo $stats['verified_applicants']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-300">
                        <div class="stat-icon-3d">
                            <i class="fas fa-file"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Pending Documents</span>
                            <span class="stat-value"><?php echo $stats['pending_documents']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-400">
                        <div class="stat-icon-3d">
                            <i class="fas fa-check-double"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Verified Documents</span>
                            <span class="stat-value"><?php echo $stats['verified_documents']; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Filter Section -->
                <div class="filter-section animate-fadeInUp">
                    <div class="filter-title">
                        <i class="fas fa-filter"></i> Filter Applicants
                    </div>
                    <form method="GET">
                        <input type="hidden" name="page" value="applicant">
                        <input type="hidden" name="subpage" value="document-verification">
                        
                        <div class="filter-grid">
                            <div class="filter-item">
                                <label>Status</label>
                                <select name="status">
                                    <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Applicants</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending Documents</option>
                                    <option value="verified" <?php echo $status_filter == 'verified' ? 'selected' : ''; ?>>Documents Verified</option>
                                </select>
                            </div>
                            
                            <div class="filter-item">
                                <label>Search</label>
                                <input type="text" name="search" placeholder="Name, Email, or Application #" value="<?php echo htmlspecialchars($search_filter); ?>">
                            </div>
                        </div>
                        
                        <div class="filter-actions">
                            <a href="?page=applicant&subpage=document-verification" class="btn-secondary">
                                <i class="fas fa-times"></i> Clear Filters
                            </a>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-search"></i> Apply Filters
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Applicants Table -->
                <div class="table-container animate-fadeInUp">
                    <table class="unique-table">
                        <thead>
                            <tr>
                                <th>Applicant</th>
                                <th>Position</th>
                                <th>Applied</th>
                                <th>Documents</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($applicants)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 60px 20px; color: rgba(255, 255, 255, 0.5);">
                                    <i class="fas fa-users" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                                    <p>No applicants found</p>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($applicants as $applicant): 
                                    $has_resume = !empty($applicant['resume_path']) && file_exists(getFilePath($applicant['resume_path']));
                                    $has_cover = !empty($applicant['cover_letter_path']) && file_exists(getFilePath($applicant['cover_letter_path']));
                                    $total_docs = ($has_resume ? 1 : 0) + ($has_cover ? 1 : 0);
                                    $verified_docs = $applicant['documents_verified'] ? $total_docs : 0;
                                    $pending_docs = $total_docs - $verified_docs;
                                    $progress_percent = $total_docs > 0 ? ($verified_docs / $total_docs) * 100 : 0;
                                    
                                    $photoPath = getFilePath($applicant['photo_path'] ?? '');
                                    $firstName = $applicant['first_name'] ?? '';
                                    $lastName = $applicant['last_name'] ?? '';
                                    $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                    $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                ?>
                                <tr>
                                    <td>
                                        <div style="display: flex; align-items: center; gap: 15px;">
                                            <?php if ($photoPath): ?>
                                                <div class="applicant-photo-container">
                                                    <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                                                         alt="<?php echo htmlspecialchars($fullName); ?>"
                                                         class="applicant-photo"
                                                         onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'applicant-photo-fallback\'>'+this.getAttribute('data-initials')+'</div>';"
                                                         data-initials="<?php echo $initials; ?>"
                                                         loading="lazy">
                                                </div>
                                            <?php else: ?>
                                                <div class="applicant-photo-fallback">
                                                    <?php echo $initials; ?>
                                                </div>
                                            <?php endif; ?>
                                            <div>
                                                <strong style="font-size: 16px;"><?php echo htmlspecialchars($fullName); ?></strong>
                                                <div style="font-size: 12px; color: rgba(255, 255, 255, 0.5); margin-top: 3px;">
                                                    <i class="fas fa-envelope" style="color: #4086e4;"></i> <?php echo htmlspecialchars($applicant['email']); ?>
                                                </div>
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.3); margin-top: 2px;">
                                                    #<?php echo $applicant['application_number']; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($applicant['job_title'])): ?>
                                            <strong><?php echo htmlspecialchars($applicant['job_title']); ?></strong>
                                            <?php if (!empty($applicant['job_code'])): ?>
                                            <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($applicant['job_code']); ?></div>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span style="color: rgba(255, 255, 255, 0.5);">General Application</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span><?php echo date('M d, Y', strtotime($applicant['applied_at'])); ?></span>
                                        <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo timeAgo($applicant['applied_at']); ?></div>
                                    </td>
                                    <td>
                                        <?php if ($total_docs > 0): ?>
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <span style="font-weight: 600;"><?php echo $verified_docs; ?>/<?php echo $total_docs; ?></span>
                                            <div class="document-progress">
                                                <div class="progress-bar" style="width: <?php echo $progress_percent; ?>%"></div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <div style="font-size: 11px; margin-top: 5px;">
                                            <?php if ($has_resume): ?>
                                            <span class="text-white/60"><i class="fas fa-file-pdf text-red-400"></i> Resume</span>
                                            <?php endif; ?>
                                            <?php if ($has_cover): ?>
                                            <span class="text-white/60 ml-2"><i class="fas fa-file-alt text-blue-400"></i> Cover</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($applicant['documents_verified']): ?>
                                        <span class="status-badge status-verified">
                                            <i class="fas fa-check-circle"></i> Verified
                                        </span>
                                        <?php else: ?>
                                        <span class="status-badge status-pending">
                                            <i class="fas fa-clock"></i> Pending
                                        </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="?page=applicant&subpage=document-verification&view_applicant=<?php echo $applicant['id']; ?><?php echo !empty($status_filter) ? '&status=' . urlencode($status_filter) : ''; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?>" class="btn-primary btn-sm" style="text-decoration: none;">
                                            <i class="fas fa-eye"></i> View Documents
                                        </a>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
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
                            <span class="hidden md:inline"><?php echo $stats['pending_documents']; ?> Pending Documents</span>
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

    <!-- Document View Modal -->
    <?php if ($selected_applicant): ?>
    <div id="documentModal" class="modal active">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-file-signature"></i> Document Verification</h3>
                <a href="?page=applicant&subpage=document-verification&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?>" class="modal-close">&times;</a>
            </div>
            
            <!-- Applicant Info -->
            <div class="modal-applicant-info">
                <?php 
                $photoPath = getFilePath($selected_applicant['photo_path'] ?? '');
                $firstName = $selected_applicant['first_name'] ?? '';
                $lastName = $selected_applicant['last_name'] ?? '';
                $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                
                if ($photoPath): ?>
                    <div class="modal-applicant-photo-container">
                        <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                             alt="<?php echo htmlspecialchars($fullName); ?>"
                             class="modal-applicant-photo"
                             onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'modal-photo-fallback\'>'+this.getAttribute('data-initials')+'</div>';"
                             data-initials="<?php echo $initials; ?>"
                             loading="lazy">
                    </div>
                <?php else: ?>
                    <div class="modal-photo-fallback">
                        <?php echo $initials; ?>
                    </div>
                <?php endif; ?>
                
                <div class="modal-details">
                    <h4><?php echo htmlspecialchars($fullName); ?></h4>
                    <p><i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($selected_applicant['job_title'] ?? $selected_applicant['position_applied'] ?? 'General Application'); ?></p>
                    <p><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($selected_applicant['email']); ?></p>
                    <p><i class="fas fa-hashtag"></i> Application #: <?php echo $selected_applicant['application_number']; ?></p>
                </div>
            </div>
            
            <!-- Documents Grid -->
            <div class="documents-grid">
                <!-- Resume -->
                <?php 
                $resume_path = getFilePath($selected_applicant['resume_path'] ?? '');
                if ($resume_path): 
                ?>
                <div class="document-card">
                    <div class="doc-icon-large resume">
                        <i class="fas fa-file-pdf"></i>
                    </div>
                    <div class="doc-info">
                        <h5>Resume/CV</h5>
                        <p><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($selected_applicant['applied_at'])); ?></p>
                        <?php if ($selected_applicant['documents_verified']): ?>
                        <p style="color: #2ecc71;"><i class="fas fa-check-circle"></i> Verified</p>
                        <?php else: ?>
                        <p style="color: #f39c12;"><i class="fas fa-clock"></i> Pending</p>
                        <?php endif; ?>
                    </div>
                    <div class="doc-actions">
                        <a href="<?php echo htmlspecialchars($resume_path); ?>" target="_blank" class="btn-secondary btn-sm" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="<?php echo htmlspecialchars($resume_path); ?>" download class="btn-secondary btn-sm" title="Download">
                            <i class="fas fa-download"></i>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Cover Letter -->
                <?php 
                $cover_path = getFilePath($selected_applicant['cover_letter_path'] ?? '');
                if ($cover_path): 
                ?>
                <div class="document-card">
                    <div class="doc-icon-large cover_letter">
                        <i class="fas fa-file-alt"></i>
                    </div>
                    <div class="doc-info">
                        <h5>Cover Letter</h5>
                        <p><i class="fas fa-calendar"></i> <?php echo date('M d, Y', strtotime($selected_applicant['applied_at'])); ?></p>
                        <?php if ($selected_applicant['documents_verified']): ?>
                        <p style="color: #2ecc71;"><i class="fas fa-check-circle"></i> Verified</p>
                        <?php else: ?>
                        <p style="color: #f39c12;"><i class="fas fa-clock"></i> Pending</p>
                        <?php endif; ?>
                    </div>
                    <div class="doc-actions">
                        <a href="<?php echo htmlspecialchars($cover_path); ?>" target="_blank" class="btn-secondary btn-sm" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                        <a href="<?php echo htmlspecialchars($cover_path); ?>" download class="btn-secondary btn-sm" title="Download">
                            <i class="fas fa-download"></i>
                        </a>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Modal Footer -->
            <div class="modal-footer">
                <?php
                $has_documents = ($resume_path || $cover_path);
                $all_verified = $selected_applicant['documents_verified'];
                
                if ($has_documents && !$all_verified):
                ?>
                <form method="POST">
                    <input type="hidden" name="applicant_id" value="<?php echo $selected_applicant['id']; ?>">
                    <input type="hidden" name="verified" value="1">
                    <button type="submit" name="verify_all" class="btn-primary">
                        <i class="fas fa-check-double"></i> Verify All Documents
                    </button>
                </form>
                <?php endif; ?>
                
                
                
                <a href="?page=applicant&subpage=document-verification&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?>" class="btn-secondary">
                    <i class="fas fa-times"></i> Close
                </a>
            </div>
        </div>
    </div>

    <script>
    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('documentModal');
        if (event.target == modal) {
            window.location.href = '?page=applicant&subpage=document-verification&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?>';
        }
    }
    </script>
    <?php endif; ?>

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
        
        // dummy function for sidebar toggle
        function toggleSidebar() {
            // Implement your sidebar toggle logic here
            console.log('Sidebar toggle clicked');
        }
    </script>
</body>
</html>