<?php
// recruitment_applicant_profiles.php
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

// Get applicant ID from URL
$applicant_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Handle document verification (if using applicant_documents table)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_document'])) {
    $doc_id = $_POST['document_id'];
    $verified = $_POST['verified'] ?? 0;
    
    // Check if applicant_documents table exists
    try {
        $stmt = $pdo->prepare("UPDATE applicant_documents SET verified = ?, verified_by = ?, verified_at = NOW() WHERE id = ?");
        if ($stmt->execute([$verified, $_SESSION['user_id'], $doc_id])) {
            logActivity($pdo, $_SESSION['user_id'], 'verify_document', "Verified document #$doc_id for applicant #$applicant_id");
            $success_message = "Document verification updated!";
        }
    } catch (Exception $e) {
        // Table might not exist, ignore
    }
}

// Get all applicants for list view
$stmt = $pdo->query("
    SELECT ja.*, 
           jp.title as job_title,
           jp.job_code
    FROM job_applications ja
    LEFT JOIN job_postings jp ON ja.job_posting_id = jp.id
    ORDER BY ja.applied_at DESC
");
$applicants = $stmt->fetchAll();

// Get single applicant details for detailed view
if ($applicant_id > 0) {
    // Get applicant main info
    $stmt = $pdo->prepare("
        SELECT ja.*, 
               jp.title as job_title,
               jp.job_code,
               jp.department,
               jp.employment_type
        FROM job_applications ja
        LEFT JOIN job_postings jp ON ja.job_posting_id = jp.id
        WHERE ja.id = ?
    ");
    $stmt->execute([$applicant_id]);
    $applicant = $stmt->fetch();
    
    if (!$applicant) {
        $error_message = "Applicant not found!";
    } else {
        // Try to get documents from applicant_documents table if it exists
        try {
            $stmt = $pdo->prepare("
                SELECT * FROM applicant_documents 
                WHERE applicant_id = ? 
                ORDER BY uploaded_at DESC
            ");
            $stmt->execute([$applicant_id]);
            $documents = $stmt->fetchAll();
        } catch (Exception $e) {
            // Table might not exist, set empty array
            $documents = [];
        }
        
        // Parse work experience JSON
        $work_experience = [];
        if (!empty($applicant['work_experience'])) {
            $work_experience = json_decode($applicant['work_experience'], true) ?: [];
        }
        
        // Parse references JSON
        $references = [];
        if (!empty($applicant['references_info'])) {
            $references = json_decode($applicant['references_info'], true) ?: [];
        }
        
        // Get interview history
        try {
            $stmt = $pdo->prepare("
                SELECT i.*, u.full_name as interviewer_name
                FROM interviews i
                LEFT JOIN users u ON i.interviewer_id = u.id
                WHERE i.applicant_id = ?
                ORDER BY i.interview_date DESC
            ");
            $stmt->execute([$applicant_id]);
            $interviews = $stmt->fetchAll();
        } catch (Exception $e) {
            $interviews = [];
        }
        
        // Get screening evaluation
        try {
            $stmt = $pdo->prepare("
                SELECT se.*, u.full_name as evaluator_name
                FROM screening_evaluations se
                LEFT JOIN users u ON se.evaluated_by = u.id
                WHERE se.applicant_id = ?
                ORDER BY se.created_at DESC
                LIMIT 1
            ");
            $stmt->execute([$applicant_id]);
            $screening = $stmt->fetch();
        } catch (Exception $e) {
            $screening = null;
        }
    }
}

// Status colors for badges
$status_colors = [
    'new' => '#3498db',
    'in_review' => '#f39c12',
    'shortlisted' => '#27ae60',
    'interviewed' => '#9b59b6',
    'offered' => '#e67e22',
    'hired' => '#2ecc71',
    'rejected' => '#e74c3c'
];

$status_labels = [
    'new' => 'New',
    'in_review' => 'In Review',
    'shortlisted' => 'Shortlisted',
    'interviewed' => 'Interviewed',
    'offered' => 'Offered',
    'hired' => 'Hired',
    'rejected' => 'Rejected'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Applicant Profiles | Recruitment Operations</title>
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
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        .animate-fadeIn { animation: fadeIn 0.3s ease; }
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
            width: 45px;
            height: 45px;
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
            width: 45px;
            height: 45px;
            border-radius: 12px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 16px;
            flex-shrink: 0;
            border: 2px solid rgba(255, 255, 255, 0.2);
        }
        
        /* Profile Photo Large */
        .profile-photo-large-container {
            width: 120px;
            height: 120px;
            border-radius: 20px;
            overflow: hidden;
            margin: 0 auto 15px;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 30px rgba(14, 76, 146, 0.3);
            background: linear-gradient(135deg, #0e4c92, #4086e4);
        }
        
        .profile-photo-large {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        .profile-photo-fallback {
            width: 120px;
            height: 120px;
            border-radius: 20px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            color: white;
            font-size: 48px;
            font-weight: 600;
            border: 4px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 15px 30px rgba(14, 76, 146, 0.3);
        }
        
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-new { background: #3498db20; color: #3498db; }
        .status-in_review { background: #f39c1220; color: #f39c12; }
        .status-shortlisted { background: #27ae6020; color: #27ae60; }
        .status-interviewed { background: #9b59b620; color: #9b59b6; }
        .status-offered { background: #e67e2220; color: #e67e22; }
        .status-hired { background: #2ecc7120; color: #2ecc71; }
        .status-rejected { background: #e74c3c20; color: #e74c3c; }
        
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
            padding: 6px 12px;
            font-size: 12px;
        }
        
        /* Back Button */
        .back-button {
            margin-bottom: 25px;
        }
        
        .back-button a {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            padding: 12px 24px;
            background: linear-gradient(135deg, #0e4c92, #1e5ca8);
            color: white;
            text-decoration: none;
            border-radius: 15px;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.3s ease;
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.2);
            border: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .back-button a:hover {
            transform: translateX(-5px);
            box-shadow: 0 15px 30px rgba(14, 76, 146, 0.3);
            background: linear-gradient(135deg, #0a3a70, #0e4c92);
        }
        
        .back-button i {
            font-size: 16px;
            transition: transform 0.3s ease;
        }
        
        .back-button a:hover i {
            transform: translateX(-3px);
        }
        
        /* Detail View Layout */
        .detail-container {
            display: grid;
            grid-template-columns: 1.2fr 2fr;
            gap: 25px;
        }
        
        .detail-sidebar {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 25px;
            align-self: start;
        }
        
        .detail-main {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 25px;
        }
        
        /* Profile Header */
        .profile-header {
            text-align: center;
            margin-bottom: 25px;
        }
        
        .profile-name {
            font-size: 22px;
            font-weight: 700;
            color: white;
            margin: 0 0 5px;
        }
        
        .profile-position {
            color: #4086e4;
            font-weight: 500;
            margin-bottom: 5px;
        }
        
        .profile-id {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
        }
        
        /* Info Sections */
        .info-section {
            margin-bottom: 25px;
        }
        
        .section-title {
            font-size: 16px;
            font-weight: 600;
            color: white;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .section-title i {
            color: #4086e4;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 15px;
        }
        
        .info-item {
            margin-bottom: 12px;
        }
        
        .info-label {
            display: block;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.5);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }
        
        .info-label i {
            margin-right: 4px;
            color: #4086e4;
        }
        
        .info-value {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: white;
            word-break: break-word;
        }
        
        /* Document List */
        .document-list {
            list-style: none;
            padding: 0;
        }
        
        .document-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            margin-bottom: 8px;
            border: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .document-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .document-icon {
            width: 40px;
            height: 40px;
            background: rgba(64, 134, 228, 0.1);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4086e4;
            font-size: 18px;
        }
        
        .document-name {
            font-weight: 500;
            color: white;
        }
        
        .document-type {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.5);
            display: block;
        }
        
        .document-actions {
            display: flex;
            gap: 8px;
        }
        
        /* Tabs */
        .tabs {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            padding-bottom: 10px;
            flex-wrap: wrap;
        }
        
        .tab {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            color: rgba(255, 255, 255, 0.6);
        }
        
        .tab:hover {
            background: rgba(64, 134, 228, 0.1);
            color: #4086e4;
        }
        
        .tab.active {
            background: #4086e4;
            color: white;
        }
        
        .tab-content {
            display: none;
        }
        
        .tab-content.active {
            display: block;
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
            max-width: 500px;
            width: 90%;
            max-height: 80vh;
            overflow-y: auto;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.5);
        }
        
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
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
            font-size: 20px;
            cursor: pointer;
            color: rgba(255, 255, 255, 0.5);
            transition: color 0.3s;
        }
        
        .modal-close:hover {
            color: #e74c3c;
        }
        
        .modal-body {
            margin-bottom: 20px;
        }
        
        .form-group {
            margin-bottom: 15px;
        }
        
        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            color: white;
            margin-bottom: 5px;
        }
        
        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 10px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            font-size: 14px;
            color: white;
            transition: border-color 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #4086e4;
        }
        
        .form-group input::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }
        
        .form-group small {
            color: rgba(255, 255, 255, 0.4);
            font-size: 11px;
            display: block;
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
            .detail-container {
                grid-template-columns: 1fr;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .tabs {
                gap: 5px;
            }
            
            .tab {
                padding: 6px 12px;
                font-size: 12px;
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
                        <h1 class="text-2xl font-bold tracking-tight">Applicant Profiles</h1>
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
                        
                        <!-- Quick Actions -->
                        <div class="hidden md:flex items-center gap-2">
                            <?php if ($applicant_id > 0 && isset($applicant) && $applicant): ?>
                            <a href="?page=recruitment&subpage=interview-schedule&applicant_id=<?php echo $applicant_id; ?>" class="quick-action-btn">
                                <i class="fas fa-calendar-alt"></i> Schedule Interview
                            </a>
                            <?php else: ?>
                           
                            <?php endif; ?>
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
                                <span class="gradient-text">Applicant Profile Management</span>
                            </h2>
                            <p class="text-white/70">View and manage applicant details, documents, and application status</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-id-card text-xl"></i>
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

                <?php if (isset($error_message)): ?>
                <div class="alert-error animate-fadeIn">
                    <i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?>
                </div>
                <?php endif; ?>

                <?php if ($applicant_id > 0 && isset($applicant) && $applicant): ?>
                    <!-- Back Button with Design -->
                    <div class="back-button">
                        <a href="?page=applicant&subpage=applicant-profiles">
                            <i class="fas fa-arrow-left"></i>
                            <span>Back to Applicants List</span>
                            <i class="fas fa-users" style="margin-left: auto; opacity: 0.7;"></i>
                        </a>
                    </div>

                    <!-- Detail View -->
                    <div class="detail-container">
                        <!-- Sidebar -->
                        <div class="detail-sidebar">
                            <div class="profile-header">
                                <?php 
                                $photoPath = getFilePath($applicant['photo_path'] ?? '');
                                $firstName = $applicant['first_name'] ?? '';
                                $lastName = $applicant['last_name'] ?? '';
                                $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                
                                if ($photoPath): ?>
                                    <div class="profile-photo-large-container">
                                        <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                                             alt="<?php echo htmlspecialchars($fullName); ?>"
                                             class="profile-photo-large"
                                             onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'profile-photo-fallback\'>'+this.getAttribute('data-initials')+'</div>';"
                                             data-initials="<?php echo $initials; ?>"
                                             loading="lazy">
                                    </div>
                                <?php else: ?>
                                    <div class="profile-photo-fallback">
                                        <?php echo $initials; ?>
                                    </div>
                                <?php endif; ?>
                                
                                <h2 class="profile-name"><?php echo htmlspecialchars($fullName); ?></h2>
                                <div class="profile-position">
                                    <?php if (!empty($applicant['job_title'])): ?>
                                        <?php echo htmlspecialchars($applicant['job_title']); ?>
                                    <?php else: ?>
                                        <?php echo htmlspecialchars($applicant['position_applied'] ?? 'General Application'); ?>
                                    <?php endif; ?>
                                </div>
                                <div class="profile-id">Application #: <?php echo $applicant['application_number']; ?></div>
                                
                                <!-- Status Badge -->
                                <div style="margin-top: 15px;">
                                    <?php
                                    $status = $applicant['status'] ?? 'new';
                                    $status_class = 'status-' . str_replace('_', '-', $status);
                                    $status_label = $status_labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
                                    ?>
                                    <span class="status-badge <?php echo $status_class; ?>" style="padding: 8px 16px; font-size: 14px;">
                                        <?php echo $status_label; ?>
                                    </span>
                                </div>
                            </div>

                            <!-- Quick Info -->
                            <div class="info-section">
                                <div class="section-title">
                                    <i class="fas fa-address-card"></i> Contact Information
                                </div>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-envelope"></i> Email</span>
                                    <span class="info-value">
                                        <a href="mailto:<?php echo htmlspecialchars($applicant['email']); ?>" style="color: #4086e4; text-decoration: none;">
                                            <?php echo htmlspecialchars($applicant['email']); ?>
                                        </a>
                                    </span>
                                </div>
                                <?php if (!empty($applicant['phone'])): ?>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-phone"></i> Phone</span>
                                    <span class="info-value"><?php echo htmlspecialchars($applicant['phone']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($applicant['address'])): ?>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-map-marker-alt"></i> Address</span>
                                    <span class="info-value"><?php echo htmlspecialchars($applicant['address']); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <div class="info-section">
                                <div class="section-title">
                                    <i class="fas fa-user"></i> Personal Information
                                </div>
                                <?php if (!empty($applicant['birth_date'])): ?>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-calendar"></i> Birth Date</span>
                                    <span class="info-value"><?php echo date('F d, Y', strtotime($applicant['birth_date'])); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($applicant['gender'])): ?>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-venus-mars"></i> Gender</span>
                                    <span class="info-value"><?php echo ucfirst($applicant['gender']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($applicant['applied_at'])): ?>
                                <div class="info-item">
                                    <span class="info-label"><i class="fas fa-clock"></i> Applied</span>
                                    <span class="info-value"><?php echo date('M d, Y', strtotime($applicant['applied_at'])); ?></span>
                                    <span class="text-xs text-white/40"><?php echo timeAgo($applicant['applied_at']); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Application Info -->
                            <div class="info-section">
                                <div class="section-title">
                                    <i class="fas fa-briefcase"></i> Application Info
                                </div>
                                <?php if (!empty($applicant['job_code'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Job Code</span>
                                    <span class="info-value"><?php echo htmlspecialchars($applicant['job_code']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($applicant['department'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Department</span>
                                    <span class="info-value"><?php echo ucfirst($applicant['department']); ?></span>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($applicant['employment_type'])): ?>
                                <div class="info-item">
                                    <span class="info-label">Employment Type</span>
                                    <span class="info-value"><?php echo ucfirst(str_replace('_', ' ', $applicant['employment_type'])); ?></span>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Main Content -->
                        <div class="detail-main">
                            <!-- Tabs -->
                            <div class="tabs">
                                <div class="tab active" onclick="showTab('profile')">Profile</div>
                                <div class="tab" onclick="showTab('documents')">Documents</div>
                                <?php if (!empty($interviews)): ?>
                                <div class="tab" onclick="showTab('interviews')">Interviews</div>
                                <?php endif; ?>
                                <?php if ($screening): ?>
                                <div class="tab" onclick="showTab('screening')">Screening</div>
                                <?php endif; ?>
                            </div>

                            <!-- Profile Tab -->
                            <div id="tab-profile" class="tab-content active">
                                <!-- Education Section -->
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-graduation-cap"></i> Educational Background
                                    </div>
                                    <div class="info-grid">
                                        <?php if (!empty($applicant['elementary_school'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Elementary</span>
                                            <span class="info-value"><?php echo htmlspecialchars($applicant['elementary_school']); ?></span>
                                            <?php if (!empty($applicant['elementary_year'])): ?>
                                            <span class="text-xs text-white/40">(<?php echo $applicant['elementary_year']; ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>

                                        <?php if (!empty($applicant['high_school'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">High School</span>
                                            <span class="info-value"><?php echo htmlspecialchars($applicant['high_school']); ?></span>
                                            <?php if (!empty($applicant['high_school_year'])): ?>
                                            <span class="text-xs text-white/40">(<?php echo $applicant['high_school_year']; ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>

                                        <?php if (!empty($applicant['senior_high'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Senior High</span>
                                            <span class="info-value"><?php echo htmlspecialchars($applicant['senior_high']); ?></span>
                                            <?php if (!empty($applicant['senior_high_strand'])): ?>
                                            <span class="text-xs text-white/40">- <?php echo $applicant['senior_high_strand']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($applicant['senior_high_year'])): ?>
                                            <span class="text-xs text-white/40">(<?php echo $applicant['senior_high_year']; ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>

                                        <?php if (!empty($applicant['college'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">College</span>
                                            <span class="info-value"><?php echo htmlspecialchars($applicant['college']); ?></span>
                                            <?php if (!empty($applicant['college_course'])): ?>
                                            <span class="text-xs text-white/40">- <?php echo $applicant['college_course']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($applicant['college_year'])): ?>
                                            <span class="text-xs text-white/40">(<?php echo $applicant['college_year']; ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>

                                        <?php if (!empty($applicant['vocational'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Vocational</span>
                                            <span class="info-value"><?php echo htmlspecialchars($applicant['vocational']); ?></span>
                                            <?php if (!empty($applicant['vocational_course'])): ?>
                                            <span class="text-xs text-white/40">- <?php echo $applicant['vocational_course']; ?></span>
                                            <?php endif; ?>
                                            <?php if (!empty($applicant['vocational_year'])): ?>
                                            <span class="text-xs text-white/40">(<?php echo $applicant['vocational_year']; ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <!-- Work Experience Section -->
                                <?php if (!empty($work_experience)): ?>
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-briefcase"></i> Work Experience
                                    </div>
                                    <?php foreach ($work_experience as $exp): ?>
                                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 15px; margin-bottom: 15px; border: 1px solid rgba(255, 255, 255, 0.05);">
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 8px;">
                                            <strong style="color: white;"><?php echo htmlspecialchars($exp['position'] ?? ''); ?></strong>
                                            <span style="font-size: 12px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($exp['from_year'] ?? ''); ?> - <?php echo htmlspecialchars($exp['to_year'] ?? ''); ?></span>
                                        </div>
                                        <div style="font-size: 13px; color: #4086e4; margin-bottom: 8px;">
                                            <?php echo htmlspecialchars($exp['company'] ?? ''); ?>
                                        </div>
                                        <?php if (!empty($exp['responsibilities'])): ?>
                                        <div style="font-size: 13px; color: rgba(255, 255, 255, 0.8);">
                                            <?php echo nl2br(htmlspecialchars($exp['responsibilities'])); ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>

                                <!-- Skills & Certifications -->
                                <?php if (!empty($applicant['skills']) || !empty($applicant['certifications'])): ?>
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-code"></i> Skills & Certifications
                                    </div>
                                    <div class="info-grid">
                                        <?php if (!empty($applicant['skills'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Skills</span>
                                            <span class="info-value"><?php echo nl2br(htmlspecialchars($applicant['skills'])); ?></span>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($applicant['certifications'])): ?>
                                        <div class="info-item">
                                            <span class="info-label">Certifications</span>
                                            <span class="info-value"><?php echo nl2br(htmlspecialchars($applicant['certifications'])); ?></span>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- References -->
                                <?php if (!empty($references)): ?>
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-address-book"></i> References
                                    </div>
                                    <?php foreach ($references as $ref): ?>
                                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 15px; margin-bottom: 10px; border: 1px solid rgba(255, 255, 255, 0.05);">
                                        <div style="display: flex; justify-content: space-between;">
                                            <strong style="color: white;"><?php echo htmlspecialchars($ref['name'] ?? ''); ?></strong>
                                            <span style="font-size: 12px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($ref['relationship'] ?? ''); ?></span>
                                        </div>
                                        <div style="font-size: 13px; color: #4086e4; margin: 5px 0;">
                                            <?php echo htmlspecialchars($ref['position'] ?? ''); ?> at <?php echo htmlspecialchars($ref['company'] ?? ''); ?>
                                        </div>
                                        <div style="font-size: 12px; color: rgba(255, 255, 255, 0.8);">
                                            <i class="fas fa-phone" style="color: #4086e4;"></i> <?php echo htmlspecialchars($ref['contact'] ?? ''); ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                
                                <!-- Notes -->
                                <?php if (!empty($applicant['notes'])): ?>
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-sticky-note"></i> Notes
                                    </div>
                                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 15px; border: 1px solid rgba(255, 255, 255, 0.05);">
                                        <p class="text-white/80"><?php echo nl2br(htmlspecialchars($applicant['notes'])); ?></p>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>

                            <!-- Documents Tab -->
                            <div id="tab-documents" class="tab-content">
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-file"></i> Submitted Documents
                                    </div>

                                    <!-- Resume -->
                                    <?php 
                                    $resume_path = getFilePath($applicant['resume_path'] ?? '');
                                    if ($resume_path): 
                                    ?>
                                    <div class="document-item">
                                        <div class="document-info">
                                            <div class="document-icon">
                                                <i class="fas fa-file-pdf" style="color: #e74c3c;"></i>
                                            </div>
                                            <div>
                                                <span class="document-name">Resume/CV</span>
                                                <span class="document-type"><?php echo basename($resume_path); ?></span>
                                            </div>
                                        </div>
                                        <div class="document-actions">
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
                                    $cover_letter_path = getFilePath($applicant['cover_letter_path'] ?? '');
                                    if ($cover_letter_path): 
                                    ?>
                                    <div class="document-item">
                                        <div class="document-info">
                                            <div class="document-icon">
                                                <i class="fas fa-file-alt" style="color: #4086e4;"></i>
                                            </div>
                                            <div>
                                                <span class="document-name">Cover Letter</span>
                                                <span class="document-type"><?php echo basename($cover_letter_path); ?></span>
                                            </div>
                                        </div>
                                        <div class="document-actions">
                                            <a href="<?php echo htmlspecialchars($cover_letter_path); ?>" target="_blank" class="btn-secondary btn-sm" title="View">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="<?php echo htmlspecialchars($cover_letter_path); ?>" download class="btn-secondary btn-sm" title="Download">
                                                <i class="fas fa-download"></i>
                                            </a>
                                        </div>
                                    </div>
                                    <?php endif; ?>

                                    <!-- Additional Documents from applicant_documents table -->
                                    <?php if (!empty($documents)): ?>
                                        <div class="section-title" style="margin-top: 20px;">
                                            <i class="fas fa-folder"></i> Additional Documents
                                        </div>
                                        <?php foreach ($documents as $doc): ?>
                                        <?php $doc_path = getFilePath($doc['file_path'] ?? ''); ?>
                                        <?php if ($doc_path): ?>
                                        <div class="document-item">
                                            <div class="document-info">
                                                <div class="document-icon">
                                                    <?php
                                                    $icon = 'fa-file';
                                                    if ($doc['document_type'] == 'resume') $icon = 'fa-file-pdf';
                                                    elseif ($doc['document_type'] == 'license') $icon = 'fa-id-card';
                                                    elseif ($doc['document_type'] == 'id') $icon = 'fa-id-badge';
                                                    elseif ($doc['document_type'] == 'certificate') $icon = 'fa-certificate';
                                                    elseif ($doc['document_type'] == 'nbi') $icon = 'fa-shield-alt';
                                                    elseif ($doc['document_type'] == 'medical') $icon = 'fa-hospital';
                                                    ?>
                                                    <i class="fas <?php echo $icon; ?>"></i>
                                                </div>
                                                <div>
                                                    <span class="document-name"><?php echo htmlspecialchars($doc['document_name'] ?: ucfirst($doc['document_type'])); ?></span>
                                                    <span class="document-type"><?php echo ucfirst($doc['document_type']); ?> • <?php echo date('M d, Y', strtotime($doc['uploaded_at'])); ?></span>
                                                    <?php if (!empty($doc['verified']) && $doc['verified']): ?>
                                                    <span style="font-size: 11px; color: #2ecc71; margin-left: 10px;">
                                                        <i class="fas fa-check-circle"></i> Verified
                                                    </span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="document-actions">
                                                <?php if (empty($doc['verified'])): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="document_id" value="<?php echo $doc['id']; ?>">
                                                    <input type="hidden" name="verified" value="1">
                                                    <button type="submit" name="verify_document" class="btn-secondary btn-sm" title="Verify Document">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                                <a href="<?php echo htmlspecialchars($doc_path); ?>" target="_blank" class="btn-secondary btn-sm" title="View">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="<?php echo htmlspecialchars($doc_path); ?>" download class="btn-secondary btn-sm" title="Download">
                                                    <i class="fas fa-download"></i>
                                                </a>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>

                                    <?php if (empty($resume_path) && empty($cover_letter_path) && empty($documents)): ?>
                                    <div style="text-align: center; padding: 40px; color: rgba(255, 255, 255, 0.5);">
                                        <i class="fas fa-file" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                                        <p>No documents uploaded yet</p>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <!-- Interviews Tab -->
                            <?php if (!empty($interviews)): ?>
                            <div id="tab-interviews" class="tab-content">
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-calendar-check"></i> Interview History
                                    </div>
                                    
                                    <?php foreach ($interviews as $interview): ?>
                                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 15px; margin-bottom: 15px; border: 1px solid rgba(255, 255, 255, 0.05);">
                                        <div style="display: flex; justify-content: space-between; margin-bottom: 10px;">
                                            <span class="status-badge" style="background: <?php echo ($status_colors[$interview['status']] ?? '#95a5a6'); ?>20; color: <?php echo ($status_colors[$interview['status']] ?? '#95a5a6'); ?>;">
                                                <?php echo ucfirst($interview['status']); ?>
                                            </span>
                                            <span class="text-sm text-white/40"><?php echo date('M d, Y', strtotime($interview['interview_date'])); ?></span>
                                        </div>
                                        
                                        <div class="grid grid-cols-2 gap-3 mb-3">
                                            <div>
                                                <span class="info-label">Interview Type</span>
                                                <span class="info-value"><?php echo ucfirst($interview['interview_type']); ?></span>
                                            </div>
                                            <?php if (!empty($interview['interview_time'])): ?>
                                            <div>
                                                <span class="info-label">Time</span>
                                                <span class="info-value"><?php echo date('h:i A', strtotime($interview['interview_time'])); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($interview['interviewer_name'])): ?>
                                            <div>
                                                <span class="info-label">Interviewer</span>
                                                <span class="info-value"><?php echo htmlspecialchars($interview['interviewer_name']); ?></span>
                                            </div>
                                            <?php endif; ?>
                                            <?php if (!empty($interview['rating'])): ?>
                                            <div>
                                                <span class="info-label">Rating</span>
                                                <span class="info-value"><?php echo $interview['rating']; ?>/10</span>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <?php if (!empty($interview['feedback'])): ?>
                                        <div class="mt-2">
                                            <span class="info-label">Feedback</span>
                                            <p class="text-white/80 text-sm mt-1"><?php echo nl2br(htmlspecialchars($interview['feedback'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($interview['notes'])): ?>
                                        <div class="mt-2">
                                            <span class="info-label">Notes</span>
                                            <p class="text-white/60 text-sm mt-1"><?php echo nl2br(htmlspecialchars($interview['notes'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Screening Tab -->
                            <?php if ($screening): ?>
                            <div id="tab-screening" class="tab-content">
                                <div class="info-section">
                                    <div class="section-title">
                                        <i class="fas fa-clipboard-check"></i> Screening Evaluation
                                    </div>
                                    
                                    <div style="background: rgba(255, 255, 255, 0.05); border-radius: 12px; padding: 20px; border: 1px solid rgba(255, 255, 255, 0.05);">
                                        <div class="grid grid-cols-2 gap-4 mb-4">
                                            <div>
                                                <span class="info-label">Screening Score</span>
                                                <span class="info-value text-2xl"><?php echo $screening['screening_score'] ?? 'N/A'; ?></span>
                                            </div>
                                            <div>
                                                <span class="info-label">Qualification Match</span>
                                                <span class="info-value text-2xl"><?php echo $screening['qualification_match'] ?? 'N/A'; ?>%</span>
                                            </div>
                                        </div>
                                        
                                        <?php if (!empty($screening['screening_result'])): ?>
                                        <div class="mb-4">
                                            <span class="info-label">Result</span>
                                            <div>
                                                <span class="status-badge" style="background: <?php echo ($status_colors[$screening['screening_result']] ?? '#95a5a6'); ?>20; color: <?php echo ($status_colors[$screening['screening_result']] ?? '#95a5a6'); ?>; padding: 8px 16px;">
                                                    <?php echo ucfirst($screening['screening_result']); ?>
                                                </span>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($screening['screening_notes'])): ?>
                                        <div class="mb-4">
                                            <span class="info-label">Notes</span>
                                            <p class="text-white/80 mt-1"><?php echo nl2br(htmlspecialchars($screening['screening_notes'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($screening['ai_analysis'])): ?>
                                        <div class="mb-4">
                                            <span class="info-label">AI Analysis</span>
                                            <p class="text-white/80 mt-1"><?php echo nl2br(htmlspecialchars($screening['ai_analysis'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <?php if (!empty($screening['ai_recommendation'])): ?>
                                        <div class="mb-4">
                                            <span class="info-label">AI Recommendation</span>
                                            <div class="flex items-center gap-2">
                                                <span class="status-badge" style="background: <?php 
                                                    $rec_color = '#95a5a6';
                                                    if ($screening['ai_recommendation'] == 'strong_hire') $rec_color = '#2ecc71';
                                                    elseif ($screening['ai_recommendation'] == 'consider') $rec_color = '#3498db';
                                                    elseif ($screening['ai_recommendation'] == 'maybe') $rec_color = '#f39c12';
                                                    elseif ($screening['ai_recommendation'] == 'reject') $rec_color = '#e74c3c';
                                                    echo $rec_color;
                                                ?>20; color: <?php echo $rec_color; ?>;">
                                                    <?php echo ucfirst(str_replace('_', ' ', $screening['ai_recommendation'])); ?>
                                                </span>
                                                <?php if (!empty($screening['ai_confidence'])): ?>
                                                <span class="text-sm text-white/40">(Confidence: <?php echo $screening['ai_confidence']; ?>%)</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        
                                        <div class="text-sm text-white/40 mt-4 pt-4 border-t border-white/10">
                                            Evaluated by: <span class="text-white"><?php echo htmlspecialchars($screening['evaluator_name'] ?? 'System'); ?></span>
                                            <br>
                                            Date: <?php echo date('M d, Y H:i', strtotime($screening['evaluation_date'] ?? $screening['created_at'])); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php else: ?>
                    <!-- List View -->
                    <div class="stats-grid">
                        <div class="stat-card">
                            <div class="stat-icon-3d">
                                <i class="fas fa-users"></i>
                            </div>
                            <div class="stat-content">
                                <span class="stat-label">Total Applicants</span>
                                <span class="stat-value"><?php echo count($applicants); ?></span>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon-3d">
                                <i class="fas fa-hourglass-half"></i>
                            </div>
                            <div class="stat-content">
                                <span class="stat-label">In Review</span>
                                <span class="stat-value">
                                    <?php echo count(array_filter($applicants, function($a) { return $a['status'] == 'in_review'; })); ?>
                                </span>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon-3d">
                                <i class="fas fa-check-circle"></i>
                            </div>
                            <div class="stat-content">
                                <span class="stat-label">Shortlisted</span>
                                <span class="stat-value">
                                    <?php echo count(array_filter($applicants, function($a) { return $a['status'] == 'shortlisted'; })); ?>
                                </span>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon-3d">
                                <i class="fas fa-calendar-check"></i>
                            </div>
                            <div class="stat-content">
                                <span class="stat-label">This Month</span>
                                <span class="stat-value">
                                    <?php echo count(array_filter($applicants, function($a) { 
                                        return date('Y-m', strtotime($a['applied_at'])) == date('Y-m'); 
                                    })); ?>
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="table-container">
                        <table class="unique-table">
                            <thead>
                                <tr>
                                    <th>Applicant</th>
                                    <th>Position</th>
                                    <th>Applied</th>
                                    <th>Status</th>
                                    <th>Contact</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($applicants)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; padding: 40px; color: rgba(255, 255, 255, 0.5);">
                                        <i class="fas fa-users" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                                        <p>No applicants found</p>
                                        <a href="?page=recruitment&subpage=job-posting" class="btn-primary btn-sm" style="margin-top: 10px; display: inline-flex;">
                                            <i class="fas fa-plus"></i> Create Job Posting
                                        </a>
                                    </td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($applicants as $applicant): ?>
                                    <tr>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 12px;">
                                                <?php 
                                                $photoPath = getFilePath($applicant['photo_path'] ?? '');
                                                $firstName = $applicant['first_name'] ?? '';
                                                $lastName = $applicant['last_name'] ?? '';
                                                $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                                $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                                
                                                if ($photoPath): ?>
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
                                                    <strong><?php echo htmlspecialchars($fullName); ?></strong>
                                                    <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);">#<?php echo $applicant['application_number']; ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if (!empty($applicant['job_title'])): ?>
                                                <strong><?php echo htmlspecialchars($applicant['job_title']); ?></strong>
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($applicant['job_code']); ?></div>
                                            <?php else: ?>
                                                <span style="color: rgba(255, 255, 255, 0.5);">General Application</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span><?php echo date('M d, Y', strtotime($applicant['applied_at'])); ?></span>
                                            <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo timeAgo($applicant['applied_at']); ?></div>
                                        </td>
                                        <td>
                                            <?php
                                            $status = $applicant['status'] ?? 'new';
                                            $status_class = 'status-' . str_replace('_', '-', $status);
                                            $status_label = $status_labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $status_label; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if (!empty($applicant['email'])): ?>
                                            <div><i class="fas fa-envelope" style="color: #4086e4; width: 16px;"></i> <?php echo htmlspecialchars($applicant['email']); ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($applicant['phone'])): ?>
                                            <div style="font-size: 12px; margin-top: 3px;"><i class="fas fa-phone" style="color: #4086e4; width: 16px;"></i> <?php echo htmlspecialchars($applicant['phone']); ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <a href="?page=applicant&subpage=applicant-profiles&id=<?php echo $applicant['id']; ?>" class="btn-secondary btn-sm" style="padding: 6px 12px;">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                
                <!-- Footer -->
                <footer class="mt-6 p-4 border-t border-white/10 text-sm text-white/60 glass-effect rounded-2xl">
                    <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-4">
                        <div class="flex items-center gap-3">
                            <span class="font-bold tracking-wider">RECRUIT SUITE</span>
                            <span class="hidden sm:inline">•</span>
                            <span class="hidden sm:inline">v3.2.0 • Last sync: <?php echo date('M d, Y H:i'); ?></span>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="hidden md:inline"><?php echo count($applicants); ?> Total Applicants</span>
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
        
        // Tab switching
        function showTab(tabName) {
            // Hide all tabs
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Remove active class from all tab buttons
            document.querySelectorAll('.tab').forEach(tab => {
                tab.classList.remove('active');
            });
            
            // Show selected tab
            document.getElementById('tab-' + tabName).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }
        
        // dummy function for sidebar toggle
        function toggleSidebar() {
            // Implement your sidebar toggle logic here
            console.log('Sidebar toggle clicked');
        }
    </script>
</body>
</html>