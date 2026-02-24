<?php
// recruitment_application_status.php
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

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search_filter = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$view_mode = $_GET['view'] ?? 'pipeline'; // pipeline, kanban, or timeline

// Get all applicants with their current status
$query = "
    SELECT 
        a.*,
        jp.title as job_title,
        jp.job_code,
        jp.department,
        se.screening_score,
        se.qualification_match,
        se.screening_result,
        (SELECT COUNT(*) FROM interviews WHERE applicant_id = a.id) as interview_count,
        (SELECT MAX(interview_date) FROM interviews WHERE applicant_id = a.id) as last_interview_date,
        DATEDIFF(CURDATE(), DATE(a.applied_at)) as days_since_applied,
        CASE 
            WHEN a.status = 'new' THEN 1
            WHEN a.status = 'in_review' THEN 2
            WHEN a.status = 'shortlisted' THEN 3
            WHEN a.status = 'interviewed' THEN 4
            WHEN a.status = 'offered' THEN 5
            WHEN a.status = 'hired' THEN 6
            WHEN a.status = 'rejected' THEN 7
            ELSE 8
        END as status_order
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    LEFT JOIN screening_evaluations se ON a.id = se.applicant_id
    WHERE 1=1
";

$params = [];

// Status filter
if ($status_filter !== 'all') {
    $query .= " AND a.status = ?";
    $params[] = $status_filter;
}

// Department filter
if (!empty($department_filter)) {
    $query .= " AND jp.department = ?";
    $params[] = $department_filter;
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

// Date filters
if (!empty($date_from)) {
    $query .= " AND DATE(a.applied_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(a.applied_at) <= ?";
    $params[] = $date_to;
}

$query .= " ORDER BY status_order, a.applied_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$applicants = $stmt->fetchAll();

// Get statistics for each status
$stats = [
    'new' => 0,
    'in_review' => 0,
    'shortlisted' => 0,
    'interviewed' => 0,
    'offered' => 0,
    'hired' => 0,
    'rejected' => 0,
    'total' => count($applicants)
];

foreach ($applicants as $app) {
    if (isset($stats[$app['status']])) {
        $stats[$app['status']]++;
    }
}

// Get conversion metrics
$conversion = [
    'application_to_review' => $stats['total'] > 0 ? round((($stats['in_review'] + $stats['shortlisted'] + $stats['interviewed'] + $stats['offered'] + $stats['hired']) / $stats['total']) * 100) : 0,
    'review_to_shortlist' => ($stats['in_review'] + $stats['shortlisted'] + $stats['interviewed'] + $stats['offered'] + $stats['hired']) > 0 ? round(($stats['shortlisted'] / ($stats['in_review'] + $stats['shortlisted'] + $stats['interviewed'] + $stats['offered'] + $stats['hired'])) * 100) : 0,
    'shortlist_to_interview' => ($stats['shortlisted'] + $stats['interviewed'] + $stats['offered'] + $stats['hired']) > 0 ? round(($stats['interviewed'] / ($stats['shortlisted'] + $stats['interviewed'] + $stats['offered'] + $stats['hired'])) * 100) : 0,
    'interview_to_offer' => ($stats['interviewed'] + $stats['offered'] + $stats['hired']) > 0 ? round(($stats['offered'] / ($stats['interviewed'] + $stats['offered'] + $stats['hired'])) * 100) : 0,
    'offer_to_hire' => ($stats['offered'] + $stats['hired']) > 0 ? round(($stats['hired'] / ($stats['offered'] + $stats['hired'])) * 100) : 0,
    'overall_hire_rate' => $stats['total'] > 0 ? round(($stats['hired'] / $stats['total']) * 100) : 0
];

// Get departments for filter
$stmt = $pdo->query("SELECT DISTINCT department FROM job_postings WHERE department IS NOT NULL ORDER BY department");
$departments = $stmt->fetchAll();

// Get recent activity
$stmt = $pdo->query("
    SELECT al.*, u.full_name as user_name
    FROM activity_log al
    LEFT JOIN users u ON al.user_id = u.id
    WHERE al.action LIKE '%applicant%' OR al.action LIKE '%status%'
    ORDER BY al.created_at DESC
    LIMIT 10
");
$activities = $stmt->fetchAll();

// Status configuration
$status_config = [
    'new' => [
        'label' => 'New Applications',
        'icon' => 'fa-star',
        'color' => '#3498db',
        'bg' => '#3498db20',
        'text' => '#3498db',
        'progress' => 10
    ],
    'in_review' => [
        'label' => 'Under Review',
        'icon' => 'fa-search',
        'color' => '#f39c12',
        'bg' => '#f39c1220',
        'text' => '#f39c12',
        'progress' => 30
    ],
    'shortlisted' => [
        'label' => 'Shortlisted',
        'icon' => 'fa-check-circle',
        'color' => '#27ae60',
        'bg' => '#27ae6020',
        'text' => '#27ae60',
        'progress' => 50
    ],
    'interviewed' => [
        'label' => 'Interviewed',
        'icon' => 'fa-calendar-check',
        'color' => '#9b59b6',
        'bg' => '#9b59b620',
        'text' => '#9b59b6',
        'progress' => 70
    ],
    'offered' => [
        'label' => 'Job Offered',
        'icon' => 'fa-file-signature',
        'color' => '#e67e22',
        'bg' => '#e67e2220',
        'text' => '#e67e22',
        'progress' => 85
    ],
    'hired' => [
        'label' => 'Hired',
        'icon' => 'fa-user-check',
        'color' => '#2ecc71',
        'bg' => '#2ecc7120',
        'text' => '#2ecc71',
        'progress' => 100
    ],
    'rejected' => [
        'label' => 'Rejected',
        'icon' => 'fa-user-times',
        'color' => '#e74c3c',
        'bg' => '#e74c3c20',
        'text' => '#e74c3c',
        'progress' => 0
    ]
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Application Status Tracking | Recruitment Operations</title>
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
        
        /* View Toggle */
        .view-toggle {
            display: flex;
            gap: 10px;
            background: rgba(255, 255, 255, 0.05);
            padding: 5px;
            border-radius: 15px;
        }
        
        .view-option {
            padding: 8px 16px;
            border-radius: 12px;
            font-size: 13px;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            color: rgba(255, 255, 255, 0.6);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .view-option:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }
        
        .view-option.active {
            background: #4086e4;
            color: white;
        }
        
        /* Stats Cards */
        .stats-container {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-card-modern {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            transition: all 0.3s ease;
            border-left: 5px solid;
        }
        
        .stat-card-modern:hover {
            transform: translateY(-5px);
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }
        
        .stat-card-modern.primary { border-left-color: #3498db; }
        .stat-card-modern.warning { border-left-color: #f39c12; }
        .stat-card-modern.success { border-left-color: #27ae60; }
        .stat-card-modern.purple { border-left-color: #9b59b6; }
        .stat-card-modern.orange { border-left-color: #e67e22; }
        .stat-card-modern.green { border-left-color: #2ecc71; }
        .stat-card-modern.danger { border-left-color: #e74c3c; }
        
        .stat-icon-modern {
            width: 50px;
            height: 50px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        
        .stat-icon-modern.primary { background: #3498db20; color: #3498db; }
        .stat-icon-modern.warning { background: #f39c1220; color: #f39c12; }
        .stat-icon-modern.success { background: #27ae6020; color: #27ae60; }
        .stat-icon-modern.purple { background: #9b59b620; color: #9b59b6; }
        .stat-icon-modern.orange { background: #e67e2220; color: #e67e22; }
        .stat-icon-modern.green { background: #2ecc7120; color: #2ecc71; }
        .stat-icon-modern.danger { background: #e74c3c20; color: #e74c3c; }
        
        .stat-content-modern {
            flex: 1;
        }
        
        .stat-label-modern {
            font-size: 13px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 5px;
            font-weight: 500;
        }
        
        .stat-value-modern {
            font-size: 28px;
            font-weight: 700;
            color: white;
            line-height: 1.2;
        }
        
        /* Funnel Section */
        .funnel-section {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 25px;
            margin-bottom: 25px;
        }
        
        .funnel-title {
            font-size: 16px;
            font-weight: 600;
            color: white;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .funnel-title i {
            color: #4086e4;
        }
        
        .funnel-grid {
            display: grid;
            grid-template-columns: repeat(6, 1fr);
            gap: 15px;
            align-items: end;
        }
        
        .funnel-item {
            text-align: center;
        }
        
        .funnel-bar {
            height: 150px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 15px 15px 0 0;
            position: relative;
            margin-bottom: 10px;
            overflow: hidden;
        }
        
        .funnel-fill {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            background: linear-gradient(180deg, #0e4c92, #4086e4);
            border-radius: 15px 15px 0 0;
            transition: height 0.5s ease;
        }
        
        .funnel-label {
            font-size: 13px;
            font-weight: 600;
            color: white;
            margin-bottom: 5px;
        }
        
        .funnel-value {
            font-size: 18px;
            font-weight: 700;
            color: #4086e4;
        }
        
        .funnel-percent {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
        }
        
        /* Conversion Metrics */
        .conversion-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 20px;
        }
        
        .conversion-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .conversion-icon {
            width: 45px;
            height: 45px;
            background: rgba(64, 134, 228, 0.1);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4086e4;
            font-size: 20px;
        }
        
        .conversion-info {
            flex: 1;
        }
        
        .conversion-label {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-bottom: 5px;
        }
        
        .conversion-value {
            font-size: 20px;
            font-weight: 700;
            color: white;
        }
        
        .conversion-trend {
            font-size: 11px;
            margin-top: 3px;
        }
        
        .trend-up { color: #27ae60; }
        .trend-down { color: #e74c3c; }
        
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
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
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
        }
        
        /* Avatar/Photo Styles */
        .applicant-photo-container {
            width: 35px;
            height: 35px;
            border-radius: 10px;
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
            width: 35px;
            height: 35px;
            border-radius: 10px;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 14px;
            border: 2px solid rgba(255, 255, 255, 0.2);
        }
        
        /* Pipeline View */
        .pipeline-container {
            display: flex;
            gap: 20px;
            overflow-x: auto;
            padding: 10px 0 20px;
            min-height: 600px;
        }
        
        .pipeline-column {
            min-width: 300px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 15px;
        }
        
        .pipeline-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid;
        }
        
        .pipeline-header.new { border-bottom-color: #3498db; }
        .pipeline-header.in_review { border-bottom-color: #f39c12; }
        .pipeline-header.shortlisted { border-bottom-color: #27ae60; }
        .pipeline-header.interviewed { border-bottom-color: #9b59b6; }
        .pipeline-header.offered { border-bottom-color: #e67e22; }
        .pipeline-header.hired { border-bottom-color: #2ecc71; }
        .pipeline-header.rejected { border-bottom-color: #e74c3c; }
        
        .pipeline-title {
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            font-size: 14px;
            color: white;
        }
        
        .pipeline-title i {
            width: 20px;
        }
        
        .pipeline-count {
            background: rgba(255, 255, 255, 0.1);
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.8);
        }
        
        .pipeline-cards {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        
        .pipeline-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
            padding: 15px;
            transition: all 0.3s ease;
            cursor: pointer;
        }
        
        .pipeline-card:hover {
            transform: translateY(-3px);
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 25px rgba(14, 76, 146, 0.2);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 10px;
        }
        
        .card-name {
            flex: 1;
            font-weight: 600;
            color: white;
            font-size: 14px;
        }
        
        .card-position {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 10px;
        }
        
        .card-meta {
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
        }
        
        .card-score {
            display: inline-flex;
            align-items: center;
            gap: 3px;
            padding: 3px 8px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .score-high { background: #27ae6020; color: #27ae60; }
        .score-medium { background: #f39c1220; color: #f39c12; }
        .score-low { background: #e74c3c20; color: #e74c3c; }
        
        /* Kanban View */
        .kanban-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-top: 20px;
        }
        
        .kanban-column {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
        }
        
        .kanban-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        
        .kanban-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 600;
            font-size: 16px;
            color: white;
        }
        
        .kanban-cards {
            display: flex;
            flex-direction: column;
            gap: 15px;
        }
        
        .kanban-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
            padding: 20px;
            transition: all 0.3s ease;
        }
        
        .kanban-card:hover {
            transform: translateX(5px);
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 25px rgba(14, 76, 146, 0.2);
        }
        
        /* Timeline View */
        .timeline-container {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 30px;
        }
        
        .timeline {
            position: relative;
            padding-left: 50px;
        }
        
        .timeline::before {
            content: '';
            position: absolute;
            left: 20px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .timeline-item {
            position: relative;
            padding-bottom: 30px;
        }
        
        .timeline-item::before {
            content: '';
            position: absolute;
            left: -30px;
            top: 0;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: #4086e4;
            border: 3px solid rgba(255, 255, 255, 0.2);
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
            z-index: 1;
        }
        
        .timeline-date {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-bottom: 5px;
        }
        
        .timeline-content {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
            padding: 20px;
        }
        
        .timeline-content h4 {
            margin: 0 0 10px 0;
            font-size: 16px;
            font-weight: 600;
            color: white;
        }
        
        .timeline-content p {
            margin: 5px 0;
            font-size: 13px;
            color: rgba(255, 255, 255, 0.6);
        }
        
        /* Status Badge */
        .status-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        /* Progress Bar */
        .progress-container {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            height: 6px;
            overflow: hidden;
            margin: 10px 0;
        }
        
        .progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0e4c92, #4086e4);
            border-radius: 10px;
            transition: width 0.3s ease;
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
            padding: 6px 12px;
            font-size: 12px;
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
            padding: 12px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            font-size: 14px;
            color: white;
            transition: all 0.3s;
        }
        
        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #4086e4;
        }
        
        .form-group input[disabled] {
            background: rgba(255, 255, 255, 0.02);
            color: rgba(255, 255, 255, 0.5);
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .modal-footer {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 20px;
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
            .stats-container {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .funnel-grid {
                grid-template-columns: repeat(3, 1fr);
            }
            
            .conversion-grid {
                grid-template-columns: 1fr;
            }
            
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .kanban-container {
                grid-template-columns: 1fr;
            }
            
            .pipeline-container {
                flex-direction: column;
            }
            
            .pipeline-column {
                min-width: 100%;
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
                        <h1 class="text-2xl font-bold tracking-tight">Application Status Tracking</h1>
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
                        
                        <!-- View Toggle -->
                        <div class="hidden md:flex view-toggle">
                            <a href="?page=applicant&subpage=application-status&view=pipeline<?php echo !empty($status_filter) ? '&status=' . $status_filter : ''; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?><?php echo !empty($date_from) ? '&date_from=' . $date_from : ''; ?><?php echo !empty($date_to) ? '&date_to=' . $date_to : ''; ?>" class="view-option <?php echo $view_mode == 'pipeline' ? 'active' : ''; ?>">
                                <i class="fas fa-chart-bar"></i> Pipeline
                            </a>
                            <a href="?page=applicant&subpage=application-status&view=kanban<?php echo !empty($status_filter) ? '&status=' . $status_filter : ''; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?><?php echo !empty($date_from) ? '&date_from=' . $date_from : ''; ?><?php echo !empty($date_to) ? '&date_to=' . $date_to : ''; ?>" class="view-option <?php echo $view_mode == 'kanban' ? 'active' : ''; ?>">
                                <i class="fas fa-columns"></i> Kanban
                            </a>
                            <a href="?page=applicant&subpage=application-status&view=timeline<?php echo !empty($status_filter) ? '&status=' . $status_filter : ''; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?><?php echo !empty($date_from) ? '&date_from=' . $date_from : ''; ?><?php echo !empty($date_to) ? '&date_to=' . $date_to : ''; ?>" class="view-option <?php echo $view_mode == 'timeline' ? 'active' : ''; ?>">
                                <i class="fas fa-clock"></i> Timeline
                            </a>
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
                                <span class="gradient-text">Application Status Tracking</span>
                            </h2>
                            <p class="text-white/70">Monitor the progress of all applications through the recruitment pipeline</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-chart-line text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Statistics Cards -->
                <div class="stats-container animate-fadeInUp">
                    <div class="stat-card-modern primary">
                        <div class="stat-icon-modern primary">
                            <i class="fas fa-star"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">New Applications</span>
                            <span class="stat-value-modern"><?php echo $stats['new']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern warning">
                        <div class="stat-icon-modern warning">
                            <i class="fas fa-search"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">In Review</span>
                            <span class="stat-value-modern"><?php echo $stats['in_review']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern success">
                        <div class="stat-icon-modern success">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Shortlisted</span>
                            <span class="stat-value-modern"><?php echo $stats['shortlisted']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern purple">
                        <div class="stat-icon-modern purple">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Interviewed</span>
                            <span class="stat-value-modern"><?php echo $stats['interviewed']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern orange">
                        <div class="stat-icon-modern orange">
                            <i class="fas fa-file-signature"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Offered</span>
                            <span class="stat-value-modern"><?php echo $stats['offered']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern green">
                        <div class="stat-icon-modern green">
                            <i class="fas fa-user-check"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Hired</span>
                            <span class="stat-value-modern"><?php echo $stats['hired']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern danger">
                        <div class="stat-icon-modern danger">
                            <i class="fas fa-user-times"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Rejected</span>
                            <span class="stat-value-modern"><?php echo $stats['rejected']; ?></span>
                        </div>
                    </div>
                    
                    <div class="stat-card-modern" style="border-left-color: #4086e4;">
                        <div class="stat-icon-modern" style="background: rgba(64, 134, 228, 0.1); color: #4086e4;">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="stat-content-modern">
                            <span class="stat-label-modern">Total Applications</span>
                            <span class="stat-value-modern"><?php echo $stats['total']; ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Recruitment Funnel -->
                <div class="funnel-section animate-fadeInUp delay-200">
                    <div class="funnel-title">
                        <i class="fas fa-filter"></i> Recruitment Funnel
                    </div>
                    
                    <div class="funnel-grid">
                        <?php 
                        $stages = ['new', 'in_review', 'shortlisted', 'interviewed', 'offered', 'hired'];
                        foreach ($stages as $stage): 
                        ?>
                        <div class="funnel-item">
                            <div class="funnel-bar">
                                <div class="funnel-fill" style="height: <?php echo $stats['total'] > 0 ? ($stats[$stage] / $stats['total']) * 100 : 0; ?>%"></div>
                            </div>
                            <div class="funnel-label"><?php echo ucfirst(str_replace('_', ' ', $stage)); ?></div>
                            <div class="funnel-value"><?php echo $stats[$stage]; ?></div>
                            <div class="funnel-percent"><?php echo $stats['total'] > 0 ? round(($stats[$stage] / $stats['total']) * 100) : 0; ?>%</div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Conversion Metrics -->
                    <div class="conversion-grid">
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-arrow-right"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Application → Review</div>
                                <div class="conversion-value"><?php echo $conversion['application_to_review']; ?>%</div>
                                <div class="conversion-trend trend-up">
                                    <i class="fas fa-arrow-up"></i> Moving forward
                                </div>
                            </div>
                        </div>
                        
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-arrow-right"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Review → Shortlist</div>
                                <div class="conversion-value"><?php echo $conversion['review_to_shortlist']; ?>%</div>
                                <div class="conversion-trend <?php echo $conversion['review_to_shortlist'] > 50 ? 'trend-up' : 'trend-down'; ?>">
                                    <i class="fas <?php echo $conversion['review_to_shortlist'] > 50 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i> 
                                    <?php echo $conversion['review_to_shortlist'] > 50 ? 'Good selection' : 'Needs review'; ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-arrow-right"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Shortlist → Interview</div>
                                <div class="conversion-value"><?php echo $conversion['shortlist_to_interview']; ?>%</div>
                                <div class="conversion-trend <?php echo $conversion['shortlist_to_interview'] > 70 ? 'trend-up' : 'trend-down'; ?>">
                                    <i class="fas <?php echo $conversion['shortlist_to_interview'] > 70 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                    Interview scheduling
                                </div>
                            </div>
                        </div>
                        
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-arrow-right"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Interview → Offer</div>
                                <div class="conversion-value"><?php echo $conversion['interview_to_offer']; ?>%</div>
                                <div class="conversion-trend <?php echo $conversion['interview_to_offer'] > 50 ? 'trend-up' : 'trend-down'; ?>">
                                    <i class="fas <?php echo $conversion['interview_to_offer'] > 50 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                    Offer rate
                                </div>
                            </div>
                        </div>
                        
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-arrow-right"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Offer → Hire</div>
                                <div class="conversion-value"><?php echo $conversion['offer_to_hire']; ?>%</div>
                                <div class="conversion-trend <?php echo $conversion['offer_to_hire'] > 80 ? 'trend-up' : 'trend-down'; ?>">
                                    <i class="fas <?php echo $conversion['offer_to_hire'] > 80 ? 'fa-arrow-up' : 'fa-arrow-down'; ?>"></i>
                                    Acceptance rate
                                </div>
                            </div>
                        </div>
                        
                        <div class="conversion-card">
                            <div class="conversion-icon">
                                <i class="fas fa-trophy"></i>
                            </div>
                            <div class="conversion-info">
                                <div class="conversion-label">Overall Hire Rate</div>
                                <div class="conversion-value"><?php echo $conversion['overall_hire_rate']; ?>%</div>
                                <div class="conversion-trend trend-up">
                                    <i class="fas fa-check"></i> Final conversion
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Filter Section -->
                <div class="filter-section animate-fadeInUp delay-300">
                    <div class="filter-title">
                        <i class="fas fa-filter"></i> Filter Applications
                    </div>
                    <form method="GET">
                        <input type="hidden" name="page" value="applicant">
                        <input type="hidden" name="subpage" value="application-status">
                        <input type="hidden" name="view" value="<?php echo $view_mode; ?>">
                        
                        <div class="filter-grid">
                            <div class="filter-item">
                                <label>Status</label>
                                <select name="status">
                                    <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Statuses</option>
                                    <option value="new" <?php echo $status_filter == 'new' ? 'selected' : ''; ?>>New</option>
                                    <option value="in_review" <?php echo $status_filter == 'in_review' ? 'selected' : ''; ?>>In Review</option>
                                    <option value="shortlisted" <?php echo $status_filter == 'shortlisted' ? 'selected' : ''; ?>>Shortlisted</option>
                                    <option value="interviewed" <?php echo $status_filter == 'interviewed' ? 'selected' : ''; ?>>Interviewed</option>
                                    <option value="offered" <?php echo $status_filter == 'offered' ? 'selected' : ''; ?>>Offered</option>
                                    <option value="hired" <?php echo $status_filter == 'hired' ? 'selected' : ''; ?>>Hired</option>
                                    <option value="rejected" <?php echo $status_filter == 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                                </select>
                            </div>
                            
                            <div class="filter-item">
                                <label>Department</label>
                                <select name="department">
                                    <option value="">All Departments</option>
                                    <?php foreach ($departments as $dept): ?>
                                    <option value="<?php echo $dept['department']; ?>" <?php echo $department_filter == $dept['department'] ? 'selected' : ''; ?>>
                                        <?php echo ucfirst($dept['department']); ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="filter-item">
                                <label>Search</label>
                                <input type="text" name="search" placeholder="Name, Email, or Application #" value="<?php echo htmlspecialchars($search_filter); ?>">
                            </div>
                            
                            <div class="filter-item">
                                <label>Date From</label>
                                <input type="date" name="date_from" value="<?php echo $date_from; ?>">
                            </div>
                            
                            <div class="filter-item">
                                <label>Date To</label>
                                <input type="date" name="date_to" value="<?php echo $date_to; ?>">
                            </div>
                        </div>
                        
                        <div class="filter-actions">
                            <a href="?page=applicant&subpage=application-status&view=<?php echo $view_mode; ?>" class="btn-secondary">
                                <i class="fas fa-times"></i> Clear Filters
                            </a>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-search"></i> Apply Filters
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- View Content -->
                <?php if ($view_mode == 'pipeline'): ?>
                    <!-- Pipeline View -->
                    <div class="pipeline-container animate-fadeInUp">
                        <?php foreach ($status_config as $status_key => $config): 
                            $status_applicants = array_filter($applicants, function($app) use ($status_key) {
                                return $app['status'] == $status_key;
                            });
                        ?>
                        <div class="pipeline-column">
                            <div class="pipeline-header <?php echo $status_key; ?>">
                                <div class="pipeline-title">
                                    <i class="fas <?php echo $config['icon']; ?>" style="color: <?php echo $config['color']; ?>"></i>
                                    <span><?php echo $config['label']; ?></span>
                                </div>
                                <div class="pipeline-count"><?php echo count($status_applicants); ?></div>
                            </div>
                            
                            <div class="pipeline-cards">
                                <?php foreach ($status_applicants as $app): 
                                    $photoPath = getFilePath($app['photo_path'] ?? '');
                                    $firstName = $app['first_name'] ?? '';
                                    $lastName = $app['last_name'] ?? '';
                                    $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                    $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                ?>
                                <div class="pipeline-card" onclick="window.location.href='?page=applicant&subpage=applicant-profiles&id=<?php echo $app['id']; ?>'">
                                    <div class="card-header">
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
                                        <div class="card-name"><?php echo htmlspecialchars($fullName); ?></div>
                                    </div>
                                    
                                    <div class="card-position">
                                        <?php echo htmlspecialchars($app['job_title'] ?? $app['position_applied'] ?? 'General Application'); ?>
                                    </div>
                                    
                                    <?php if ($app['screening_score']): ?>
                                    <div style="margin: 8px 0;">
                                        <span class="card-score <?php 
                                            if ($app['screening_score'] >= 70) echo 'score-high';
                                            elseif ($app['screening_score'] >= 40) echo 'score-medium';
                                            else echo 'score-low';
                                        ?>">
                                            <i class="fas fa-star"></i> Score: <?php echo $app['screening_score']; ?>
                                        </span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div class="card-meta">
                                        <span><i class="fas fa-clock"></i> <?php echo $app['days_since_applied']; ?>d</span>
                                        <?php if (!empty($app['resume_path']) || !empty($app['cover_letter_path'])): ?>
                                        <span><i class="fas fa-file"></i> Docs</span>
                                        <?php endif; ?>
                                        <?php if ($app['interview_count'] > 0): ?>
                                        <span><i class="fas fa-calendar"></i> <?php echo $app['interview_count']; ?> int</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <?php if ($status_key == 'in_review' && !$app['screening_score']): ?>
                                    <div style="margin-top: 10px;" onclick="event.stopPropagation()">
                                        <a href="?page=applicant&subpage=screening-evaluation&evaluate=<?php echo $app['id']; ?>" class="btn-primary btn-sm" style="width: 100%; text-align: center; display: block;">
                                            <i class="fas fa-clipboard-check"></i> Evaluate
                                        </a>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <?php if ($status_key == 'shortlisted' && $app['interview_count'] == 0): ?>
                                    <div style="margin-top: 10px;" onclick="event.stopPropagation()">
                                        <button class="btn-primary btn-sm" style="width: 100%;" onclick="openScheduleModal(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($fullName, ENT_QUOTES); ?>')">
                                            <i class="fas fa-calendar-plus"></i> Schedule
                                        </button>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($status_applicants)): ?>
                                <div style="text-align: center; padding: 30px; color: rgba(255, 255, 255, 0.5); background: rgba(255, 255, 255, 0.02); border-radius: 1rem;">
                                    <i class="fas <?php echo $config['icon']; ?>" style="font-size: 24px; opacity: 0.3;"></i>
                                    <p style="margin-top: 10px; font-size: 13px;">No applicants</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                <?php elseif ($view_mode == 'kanban'): ?>
                    <!-- Kanban View -->
                    <div class="kanban-container animate-fadeInUp">
                        <?php foreach ($status_config as $status_key => $config): 
                            $status_applicants = array_filter($applicants, function($app) use ($status_key) {
                                return $app['status'] == $status_key;
                            });
                            
                            // Sort by score if available
                            usort($status_applicants, function($a, $b) {
                                return ($b['screening_score'] ?? 0) <=> ($a['screening_score'] ?? 0);
                            });
                        ?>
                        <div class="kanban-column">
                            <div class="kanban-header">
                                <div class="kanban-title">
                                    <i class="fas <?php echo $config['icon']; ?>" style="color: <?php echo $config['color']; ?>"></i>
                                    <span><?php echo $config['label']; ?></span>
                                </div>
                                <span class="pipeline-count"><?php echo count($status_applicants); ?></span>
                            </div>
                            
                            <div class="kanban-cards">
                                <?php foreach ($status_applicants as $app): 
                                    $photoPath = getFilePath($app['photo_path'] ?? '');
                                    $firstName = $app['first_name'] ?? '';
                                    $lastName = $app['last_name'] ?? '';
                                    $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                    $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                ?>
                                <div class="kanban-card">
                                    <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 15px;">
                                        <?php if ($photoPath): ?>
                                            <div class="applicant-photo-container" style="width: 40px; height: 40px;">
                                                <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                                                     alt="<?php echo htmlspecialchars($fullName); ?>"
                                                     class="applicant-photo"
                                                     onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'applicant-photo-fallback\' style=\'width:40px;height:40px;font-size:16px;\'>'+this.getAttribute('data-initials')+'</div>';"
                                                     data-initials="<?php echo $initials; ?>"
                                                     loading="lazy">
                                            </div>
                                        <?php else: ?>
                                            <div class="applicant-photo-fallback" style="width: 40px; height: 40px; font-size: 16px;">
                                                <?php echo $initials; ?>
                                            </div>
                                        <?php endif; ?>
                                        <div style="flex: 1;">
                                            <h4 style="margin: 0; font-size: 15px; font-weight: 600; color: white;"><?php echo htmlspecialchars($fullName); ?></h4>
                                            <span class="status-badge" style="background: <?php echo $config['bg']; ?>; color: <?php echo $config['color']; ?>; margin-top: 3px; display: inline-block;">
                                                <i class="fas <?php echo $config['icon']; ?>"></i> <?php echo $config['label']; ?>
                                            </span>
                                        </div>
                                    </div>
                                    
                                    <p style="margin: 5px 0; font-size: 13px; color: rgba(255, 255, 255, 0.6);">
                                        <i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($app['job_title'] ?? $app['position_applied'] ?? 'General Application'); ?>
                                    </p>
                                    
                                    <p style="margin: 5px 0; font-size: 12px; color: rgba(255, 255, 255, 0.4);">
                                        <i class="fas fa-hashtag"></i> #<?php echo $app['application_number']; ?> • 
                                        <i class="fas fa-clock"></i> <?php echo $app['days_since_applied']; ?> days ago
                                    </p>
                                    
                                    <?php if ($app['screening_score']): ?>
                                    <div class="progress-container">
                                        <div class="progress-bar" style="width: <?php echo $app['screening_score']; ?>%"></div>
                                    </div>
                                    <div style="display: flex; justify-content: space-between; font-size: 11px; color: rgba(255, 255, 255, 0.5);">
                                        <span>Screening Score</span>
                                        <span><?php echo $app['screening_score']; ?>%</span>
                                    </div>
                                    <?php endif; ?>
                                    
                                    <div style="display: flex; gap: 8px; margin-top: 15px;">
                                        <a href="?page=applicant&subpage=applicant-profiles&id=<?php echo $app['id']; ?>" class="btn-secondary btn-sm" style="flex: 1; text-align: center;">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <?php if ($status_key == 'shortlisted' && $app['interview_count'] == 0): ?>
                                        <button class="btn-primary btn-sm" style="flex: 1;" onclick="openScheduleModal(<?php echo $app['id']; ?>, '<?php echo htmlspecialchars($fullName, ENT_QUOTES); ?>')">
                                            <i class="fas fa-calendar-plus"></i> Schedule
                                        </button>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                                
                                <?php if (empty($status_applicants)): ?>
                                <div style="text-align: center; padding: 40px; color: rgba(255, 255, 255, 0.5); background: rgba(255, 255, 255, 0.02); border-radius: 1rem;">
                                    <i class="fas <?php echo $config['icon']; ?>" style="font-size: 32px; opacity: 0.3;"></i>
                                    <p style="margin-top: 10px;">No applicants in this stage</p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                <?php else: ?>
                    <!-- Timeline View -->
                    <div class="timeline-container animate-fadeInUp">
                        <div class="timeline">
                            <?php 
                            $grouped_by_date = [];
                            foreach ($applicants as $app) {
                                $date = date('Y-m-d', strtotime($app['applied_at']));
                                if (!isset($grouped_by_date[$date])) {
                                    $grouped_by_date[$date] = [];
                                }
                                $grouped_by_date[$date][] = $app;
                            }
                            krsort($grouped_by_date);
                            
                            foreach ($grouped_by_date as $date => $day_apps): 
                            ?>
                            <div class="timeline-item">
                                <div class="timeline-date">
                                    <strong><?php echo date('F d, Y', strtotime($date)); ?></strong>
                                    <span style="margin-left: 10px; color: #4086e4;"><?php echo count($day_apps); ?> applications</span>
                                </div>
                                <div class="timeline-content">
                                    <?php foreach ($day_apps as $app): 
                                        $photoPath = getFilePath($app['photo_path'] ?? '');
                                        $firstName = $app['first_name'] ?? '';
                                        $lastName = $app['last_name'] ?? '';
                                        $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                        $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                    ?>
                                    <div style="display: flex; align-items: center; gap: 15px; padding: 10px; border-bottom: 1px solid rgba(255, 255, 255, 0.05); cursor: pointer;" onclick="window.location.href='?page=applicant&subpage=applicant-profiles&id=<?php echo $app['id']; ?>'">
                                        <?php if ($photoPath): ?>
                                            <div class="applicant-photo-container" style="width: 40px; height: 40px;">
                                                <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                                                     alt="<?php echo htmlspecialchars($fullName); ?>"
                                                     class="applicant-photo"
                                                     onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'applicant-photo-fallback\' style=\'width:40px;height:40px;font-size:16px;\'>'+this.getAttribute('data-initials')+'</div>';"
                                                     data-initials="<?php echo $initials; ?>"
                                                     loading="lazy">
                                            </div>
                                        <?php else: ?>
                                            <div class="applicant-photo-fallback" style="width: 40px; height: 40px; font-size: 16px;">
                                                <?php echo $initials; ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div style="flex: 1;">
                                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                                <div>
                                                    <strong style="color: white;"><?php echo htmlspecialchars($fullName); ?></strong>
                                                    <span style="margin-left: 10px; font-size: 12px; color: rgba(255, 255, 255, 0.4);">#<?php echo $app['application_number']; ?></span>
                                                </div>
                                                <span class="status-badge" style="background: <?php echo $status_config[$app['status']]['bg']; ?>; color: <?php echo $status_config[$app['status']]['color']; ?>;">
                                                    <i class="fas <?php echo $status_config[$app['status']]['icon']; ?>"></i> 
                                                    <?php echo $status_config[$app['status']]['label']; ?>
                                                </span>
                                            </div>
                                            <div style="margin-top: 5px; font-size: 13px; color: rgba(255, 255, 255, 0.6);">
                                                <i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($app['job_title'] ?? $app['position_applied'] ?? 'General Application'); ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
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
                            <span class="hidden md:inline"><?php echo $stats['new']; ?> New • <?php echo $stats['in_review']; ?> In Review • <?php echo $stats['shortlisted']; ?> Shortlisted</span>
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

    <!-- Schedule Modal -->
    <div id="scheduleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-plus"></i> Schedule Interview</h3>
                <span class="modal-close" onclick="closeScheduleModal()">&times;</span>
            </div>
            <form method="POST" action="?page=applicant&subpage=shortlisted-candidates" id="scheduleForm">
                <input type="hidden" name="applicant_id" id="schedule_applicant_id">
                
                <div class="form-group">
                    <label>Candidate</label>
                    <input type="text" id="schedule_candidate_name" readonly disabled>
                </div>
                
                <div class="form-group">
                    <label>Interview Type</label>
                    <select name="interview_type" required>
                        <option value="initial">Initial Interview</option>
                        <option value="technical">Technical Interview</option>
                        <option value="hr">HR Interview</option>
                        <option value="final">Final Interview</option>
                    </select>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="interview_date" required min="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label>Time</label>
                        <input type="time" name="interview_time" required>
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeScheduleModal()">Cancel</button>
                    <button type="submit" name="schedule_selected" class="btn-primary">Schedule Interview</button>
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
        
        // Schedule Modal Functions
        function openScheduleModal(id, name) {
            document.getElementById('schedule_applicant_id').value = id;
            document.getElementById('schedule_candidate_name').value = name;
            document.getElementById('scheduleModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeScheduleModal() {
            document.getElementById('scheduleModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('scheduleModal');
            if (event.target == modal) {
                closeScheduleModal();
            }
        }
        
        // Close modal on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeScheduleModal();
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