<?php
// recruitment_shortlisted_candidates.php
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

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['schedule_selected'])) {
        $selected_candidates = $_POST['selected_candidates'] ?? [];
        $interview_date = $_POST['interview_date'] ?? '';
        $interview_time = $_POST['interview_time'] ?? '';
        $interview_type = $_POST['interview_type'] ?? 'initial';
        
        if (!empty($selected_candidates) && !empty($interview_date)) {
            $success_count = 0;
            foreach ($selected_candidates as $applicant_id) {
                // Create interview schedule
                $stmt = $pdo->prepare("
                    INSERT INTO interviews 
                    (applicant_id, interview_date, interview_time, interview_type, status, created_by, created_at) 
                    VALUES (?, ?, ?, ?, 'scheduled', ?, NOW())
                ");
                if ($stmt->execute([$applicant_id, $interview_date, $interview_time, $interview_type, $_SESSION['user_id']])) {
                    $success_count++;
                    
                    // Update applicant status to interviewed
                    $stmt2 = $pdo->prepare("UPDATE job_applications SET status = 'interviewed' WHERE id = ?");
                    $stmt2->execute([$applicant_id]);
                    
                    // Log activity
                    logActivity($pdo, $_SESSION['user_id'], 'schedule_interview', "Scheduled interview for applicant #$applicant_id");
                }
            }
            
            if ($success_count > 0) {
                $success_message = "Successfully scheduled interviews for $success_count candidate(s)!";
            }
        }
    } elseif (isset($_POST['move_to_interview'])) {
        $applicant_id = $_POST['applicant_id'];
        
        // Update applicant status to interviewed
        $stmt = $pdo->prepare("UPDATE job_applications SET status = 'interviewed' WHERE id = ?");
        if ($stmt->execute([$applicant_id])) {
            logActivity($pdo, $_SESSION['user_id'], 'move_to_interview', "Moved applicant #$applicant_id to interview stage");
            $success_message = "Candidate moved to interview stage successfully!";
        }
    } elseif (isset($_POST['reject_candidate'])) {
        $applicant_id = $_POST['applicant_id'];
        $rejection_reason = $_POST['rejection_reason'] ?? '';
        
        // Update applicant status to rejected
        $stmt = $pdo->prepare("UPDATE job_applications SET status = 'rejected', notes = CONCAT(IFNULL(notes, ''), '\n', ?) WHERE id = ?");
        $notes = "[" . date('Y-m-d H:i') . "] Rejected from shortlist: " . $rejection_reason;
        if ($stmt->execute([$notes, $applicant_id])) {
            logActivity($pdo, $_SESSION['user_id'], 'reject_candidate', "Rejected applicant #$applicant_id from shortlist");
            $success_message = "Candidate rejected successfully!";
        }
    }
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'all';
$search_filter = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$sort_by = $_GET['sort_by'] ?? 'shortlisted_date';
$sort_order = $_GET['sort_order'] ?? 'DESC';

// Get shortlisted candidates
$query = "
    SELECT 
        a.*,
        jp.title as job_title,
        jp.job_code,
        jp.department,
        jp.salary_min,
        jp.salary_max,
        se.screening_score,
        se.qualification_match,
        se.screening_notes,
        se.evaluation_date,
        se.screening_result,
        u.full_name as evaluator_name,
        CASE 
            WHEN a.status = 'shortlisted' THEN 'For Interview'
            WHEN a.status = 'interviewed' THEN 'Interview Scheduled'
            WHEN a.status = 'offered' THEN 'Job Offered'
            WHEN a.status = 'hired' THEN 'Hired'
            ELSE 'Pending'
        END as shortlist_status,
        DATEDIFF(CURDATE(), DATE(a.updated_at)) as days_in_shortlist
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    LEFT JOIN screening_evaluations se ON a.id = se.applicant_id
    LEFT JOIN users u ON se.evaluated_by = u.id
    WHERE a.status IN ('shortlisted', 'interviewed', 'offered', 'hired')
";

$params = [];

// Status filter
if ($status_filter === 'for_interview') {
    $query .= " AND a.status = 'shortlisted'";
} elseif ($status_filter === 'interview_scheduled') {
    $query .= " AND a.status = 'interviewed'";
} elseif ($status_filter === 'offered') {
    $query .= " AND a.status = 'offered'";
} elseif ($status_filter === 'hired') {
    $query .= " AND a.status = 'hired'";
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

// Date filters (based on when they were shortlisted - using updated_at)
if (!empty($date_from)) {
    $query .= " AND DATE(a.updated_at) >= ?";
    $params[] = $date_from;
}

if (!empty($date_to)) {
    $query .= " AND DATE(a.updated_at) <= ?";
    $params[] = $date_to;
}

// Sorting
$query .= " ORDER BY ";
switch ($sort_by) {
    case 'name':
        $query .= "a.first_name $sort_order, a.last_name $sort_order";
        break;
    case 'score':
        $query .= "se.screening_score $sort_order";
        break;
    case 'position':
        $query .= "jp.title $sort_order";
        break;
    case 'shortlisted_date':
    default:
        $query .= "a.updated_at $sort_order";
        break;
}

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$candidates = $stmt->fetchAll();

// Get interview counts for each candidate
foreach ($candidates as &$candidate) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM interviews WHERE applicant_id = ? AND status = 'scheduled'");
    $stmt->execute([$candidate['id']]);
    $candidate['interview_count'] = $stmt->fetchColumn();
}

// Get statistics
$stats = [];

// Total shortlisted
$stmt = $pdo->query("SELECT COUNT(*) FROM job_applications WHERE status = 'shortlisted'");
$stats['shortlisted'] = $stmt->fetchColumn();

// Total interviewed
$stmt = $pdo->query("SELECT COUNT(*) FROM job_applications WHERE status = 'interviewed'");
$stats['interviewed'] = $stmt->fetchColumn();

// Total offered
$stmt = $pdo->query("SELECT COUNT(*) FROM job_applications WHERE status = 'offered'");
$stats['offered'] = $stmt->fetchColumn();

// Total hired
$stmt = $pdo->query("SELECT COUNT(*) FROM job_applications WHERE status = 'hired'");
$stats['hired'] = $stmt->fetchColumn();

// Average screening score of shortlisted
$stmt = $pdo->query("
    SELECT AVG(se.screening_score) 
    FROM screening_evaluations se
    JOIN job_applications a ON se.applicant_id = a.id
    WHERE a.status IN ('shortlisted', 'interviewed', 'offered', 'hired')
");
$stats['avg_score'] = round($stmt->fetchColumn() ?: 0);

// By department
$stmt = $pdo->query("
    SELECT jp.department, COUNT(*) as total
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    WHERE a.status IN ('shortlisted', 'interviewed', 'offered', 'hired')
    GROUP BY jp.department
    ORDER BY total DESC
");
$dept_stats = $stmt->fetchAll();

// Get departments for filter
$stmt = $pdo->query("SELECT DISTINCT department FROM job_postings WHERE department IS NOT NULL ORDER BY department");
$departments = $stmt->fetchAll();

// Get upcoming interviews for quick view
$stmt = $pdo->query("
    SELECT i.*, a.first_name, a.last_name, a.application_number, a.photo_path, jp.title as job_title
    FROM interviews i
    JOIN job_applications a ON i.applicant_id = a.id
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    WHERE i.status = 'scheduled' AND i.interview_date >= CURDATE()
    ORDER BY i.interview_date ASC, i.interview_time ASC
    LIMIT 5
");
$upcoming_interviews = $stmt->fetchAll();

// Status colors
$status_colors = [
    'shortlisted' => '#f39c12',
    'interviewed' => '#3498db',
    'offered' => '#9b59b6',
    'hired' => '#27ae60'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Shortlisted Candidates | Recruitment Operations</title>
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
        
        .stat-small {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 5px;
        }
        
        /* Upcoming Interviews */
        .upcoming-section {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 20px;
            margin-bottom: 25px;
        }
        
        .upcoming-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }
        
        .upcoming-header h3 {
            font-size: 16px;
            font-weight: 600;
            color: white;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .upcoming-header h3 i {
            color: #4086e4;
        }
        
        .interview-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 15px;
        }
        
        .interview-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1rem;
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 12px;
            transition: all 0.3s ease;
        }
        
        .interview-card:hover {
            transform: translateY(-3px);
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 20px rgba(14, 76, 146, 0.2);
        }
        
        .interview-date {
            background: linear-gradient(135deg, #0e4c92, #4086e4);
            color: white;
            border-radius: 12px;
            padding: 10px;
            min-width: 60px;
            text-align: center;
        }
        
        .interview-date .day {
            font-size: 20px;
            font-weight: 700;
            line-height: 1;
        }
        
        .interview-date .month {
            font-size: 11px;
            opacity: 0.9;
        }
        
        .interview-info {
            flex: 1;
        }
        
        .interview-info h4 {
            font-size: 14px;
            font-weight: 600;
            color: white;
            margin: 0 0 3px 0;
        }
        
        .interview-info p {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.6);
            margin: 2px 0;
        }
        
        .interview-info i {
            color: #4086e4;
            width: 14px;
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
        
        /* Interview Card Avatar */
        .interview-photo-container {
            width: 45px;
            height: 45px;
            border-radius: 12px;
            overflow: hidden;
            border: 2px solid rgba(255, 255, 255, 0.2);
            flex-shrink: 0;
            background: linear-gradient(135deg, #0e4c92, #4086e4);
        }
        
        .interview-photo {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        
        .interview-photo-fallback {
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
            border: 2px solid rgba(255, 255, 255, 0.2);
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
            margin-top: 15px;
        }
        
        /* Bulk Actions */
        .bulk-actions {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }
        
        .bulk-actions select,
        .bulk-actions input[type="date"],
        .bulk-actions input[type="time"] {
            padding: 10px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            font-size: 14px;
            color: white;
            min-width: 150px;
        }
        
        .bulk-actions select option {
            background: #1a1a1a;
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
            cursor: pointer;
            transition: background 0.3s;
        }
        
        .unique-table th:hover {
            background: rgba(255, 255, 255, 0.08);
        }
        
        .unique-table th i {
            margin-left: 5px;
            font-size: 12px;
            color: #4086e4;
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
        
        /* Checkbox */
        .checkbox-column {
            width: 40px;
            text-align: center;
        }
        
        .checkbox-column input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #4086e4;
        }
        
        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            display: inline-block;
        }
        
        .status-shortlisted { background: #f39c1220; color: #f39c12; }
        .status-interviewed { background: #3498db20; color: #3498db; }
        .status-offered { background: #9b59b620; color: #9b59b6; }
        .status-hired { background: #27ae6020; color: #27ae60; }
        
        /* Score Badge */
        .score-badge {
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
            display: inline-block;
        }
        
        .score-high { background: #27ae6020; color: #27ae60; }
        .score-medium { background: #f39c1220; color: #f39c12; }
        .score-low { background: #e74c3c20; color: #e74c3c; }
        
        /* Days indicator */
        .days-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 11px;
            background: rgba(255, 255, 255, 0.05);
            color: rgba(255, 255, 255, 0.6);
            margin-top: 5px;
        }
        
        .days-badge i {
            color: #f39c12;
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
            border: none;
        }
        
        .btn-success:hover {
            background: rgba(39, 174, 96, 0.3);
            transform: translateY(-2px);
        }
        
        .btn-info {
            background: rgba(52, 152, 219, 0.2);
            border: 1px solid rgba(52, 152, 219, 0.3);
            color: #3498db;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
        }
        
        .btn-info:hover {
            background: rgba(52, 152, 219, 0.3);
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: rgba(231, 76, 60, 0.2);
            border: 1px solid rgba(231, 76, 60, 0.3);
            color: #e74c3c;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 500;
            transition: all 0.3s ease;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: none;
        }
        
        .btn-danger:hover {
            background: rgba(231, 76, 60, 0.3);
            transform: translateY(-2px);
        }
        
        .btn-group {
            display: flex;
            gap: 5px;
            flex-wrap: wrap;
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
        
        /* Action Menu */
        .action-menu {
            position: relative;
            display: inline-block;
        }
        
        .action-menu-content {
            display: none;
            position: absolute;
            right: 0;
            background: #1a1a1a;
            border: 1px solid rgba(255, 255, 255, 0.1);
            min-width: 200px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            border-radius: 12px;
            padding: 8px 0;
            z-index: 100;
        }
        
        .action-menu:hover .action-menu-content {
            display: block;
        }
        
        .action-menu-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 15px;
            color: rgba(255, 255, 255, 0.9);
            text-decoration: none;
            font-size: 13px;
            transition: all 0.3s;
        }
        
        .action-menu-item:hover {
            background: rgba(255, 255, 255, 0.05);
            color: #4086e4;
        }
        
        .action-menu-item i {
            width: 18px;
            color: #4086e4;
        }
        
        .action-menu-item i.fa-times-circle {
            color: #e74c3c;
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
            .filter-grid {
                grid-template-columns: 1fr;
            }
            
            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .btn-group {
                flex-direction: column;
            }
            
            .interview-cards {
                grid-template-columns: 1fr;
            }
            
            .form-row {
                grid-template-columns: 1fr;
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
                        <h1 class="text-2xl font-bold tracking-tight">Shortlisted Candidates</h1>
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
                                <span class="gradient-text">Shortlisted Candidates</span>
                            </h2>
                            <p class="text-white/70">Manage candidates who passed screening and are ready for next steps</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-check-circle text-xl"></i>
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
                            <span class="stat-label">Total Shortlisted</span>
                            <span class="stat-value"><?php echo array_sum([$stats['shortlisted'], $stats['interviewed'], $stats['offered'], $stats['hired']]); ?></span>
                            <div class="stat-small">
                                <span style="color: #f39c12;"><i class="fas fa-clock"></i> <?php echo $stats['shortlisted']; ?> pending</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-200">
                        <div class="stat-icon-3d">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Avg. Screening Score</span>
                            <span class="stat-value"><?php echo $stats['avg_score']; ?>%</span>
                            <div class="stat-small">
                                <span style="color: #27ae60;"><i class="fas fa-arrow-up"></i> Top performers</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-300">
                        <div class="stat-icon-3d">
                            <i class="fas fa-calendar-check"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Interview Rate</span>
                            <span class="stat-value"><?php 
                                $total = array_sum([$stats['shortlisted'], $stats['interviewed'], $stats['offered'], $stats['hired']]);
                                $rate = $total > 0 ? round(($stats['interviewed'] / $total) * 100) : 0;
                                echo $rate; ?>%
                            </span>
                            <div class="stat-small">
                                <span><i class="fas fa-user-check"></i> <?php echo $stats['interviewed']; ?> scheduled</span>
                            </div>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-400">
                        <div class="stat-icon-3d">
                            <i class="fas fa-trophy"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Conversion Rate</span>
                            <span class="stat-value"><?php 
                                $conversion = $total > 0 ? round(($stats['hired'] / $total) * 100) : 0;
                                echo $conversion; ?>%
                            </span>
                            <div class="stat-small">
                                <span style="color: #27ae60;"><i class="fas fa-check"></i> <?php echo $stats['hired']; ?> hired</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upcoming Interviews Section -->
                <?php if (!empty($upcoming_interviews)): ?>
                <div class="upcoming-section animate-fadeInUp">
                    <div class="upcoming-header">
                        <h3><i class="fas fa-calendar-alt"></i> Upcoming Interviews</h3>
                        <a href="?page=recruitment&subpage=interview-scheduling" class="btn-secondary btn-sm">
                            <i class="fas fa-plus"></i> Schedule New
                        </a>
                    </div>
                    <div class="interview-cards">
                        <?php foreach ($upcoming_interviews as $interview): 
                            $photoPath = getFilePath($interview['photo_path'] ?? '');
                            $firstName = $interview['first_name'] ?? '';
                            $lastName = $interview['last_name'] ?? '';
                            $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                            $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                        ?>
                        <div class="interview-card">
                            <?php if ($photoPath): ?>
                                <div class="interview-photo-container">
                                    <img src="<?php echo htmlspecialchars($photoPath); ?>" 
                                         alt="<?php echo htmlspecialchars($fullName); ?>"
                                         class="interview-photo"
                                         onerror="this.onerror=null; this.parentNode.innerHTML='<div class=\'interview-photo-fallback\'>'+this.getAttribute('data-initials')+'</div>';"
                                         data-initials="<?php echo $initials; ?>"
                                         loading="lazy">
                                </div>
                            <?php else: ?>
                                <div class="interview-photo-fallback">
                                    <?php echo $initials; ?>
                                </div>
                            <?php endif; ?>
                            
                            <div class="interview-info">
                                <h4><?php echo htmlspecialchars($fullName); ?></h4>
                                <p><i class="fas fa-briefcase"></i> <?php echo htmlspecialchars($interview['job_title'] ?? 'General Application'); ?></p>
                                <p><i class="fas fa-clock"></i> <?php echo date('h:i A', strtotime($interview['interview_time'])); ?> on <?php echo date('M d, Y', strtotime($interview['interview_date'])); ?></p>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Filter Section -->
                <div class="filter-section animate-fadeInUp">
                    <div class="filter-title">
                        <i class="fas fa-filter"></i> Filter Shortlisted Candidates
                    </div>
                    <form method="GET">
                        <input type="hidden" name="page" value="applicant">
                        <input type="hidden" name="subpage" value="shortlisted-candidates">
                        
                        <div class="filter-grid">
                            <div class="filter-item">
                                <label>Status</label>
                                <select name="status">
                                    <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Shortlisted</option>
                                    <option value="for_interview" <?php echo $status_filter == 'for_interview' ? 'selected' : ''; ?>>For Interview</option>
                                    <option value="interview_scheduled" <?php echo $status_filter == 'interview_scheduled' ? 'selected' : ''; ?>>Interview Scheduled</option>
                                    <option value="offered" <?php echo $status_filter == 'offered' ? 'selected' : ''; ?>>Job Offered</option>
                                    <option value="hired" <?php echo $status_filter == 'hired' ? 'selected' : ''; ?>>Hired</option>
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
                            
                            <div class="filter-item">
                                <label>Sort By</label>
                                <select name="sort_by">
                                    <option value="shortlisted_date" <?php echo $sort_by == 'shortlisted_date' ? 'selected' : ''; ?>>Shortlisted Date</option>
                                    <option value="name" <?php echo $sort_by == 'name' ? 'selected' : ''; ?>>Name</option>
                                    <option value="score" <?php echo $sort_by == 'score' ? 'selected' : ''; ?>>Screening Score</option>
                                    <option value="position" <?php echo $sort_by == 'position' ? 'selected' : ''; ?>>Position</option>
                                </select>
                            </div>
                            
                            <div class="filter-item">
                                <label>Order</label>
                                <select name="sort_order">
                                    <option value="DESC" <?php echo $sort_order == 'DESC' ? 'selected' : ''; ?>>Descending</option>
                                    <option value="ASC" <?php echo $sort_order == 'ASC' ? 'selected' : ''; ?>>Ascending</option>
                                </select>
                            </div>
                        </div>
                        
                        <div class="filter-actions">
                            <a href="?page=applicant&subpage=shortlisted-candidates" class="btn-secondary">
                                <i class="fas fa-times"></i> Clear Filters
                            </a>
                            <button type="submit" class="btn-primary">
                                <i class="fas fa-search"></i> Apply Filters
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Bulk Actions Form -->
                <form method="POST" id="bulkForm">
                    <div class="bulk-actions animate-fadeInUp">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <input type="checkbox" id="selectAll" onclick="toggleSelectAll()">
                            <label for="selectAll" class="text-white/80">Select All</label>
                        </div>
                        
                        <select name="interview_type">
                            <option value="initial">Initial Interview</option>
                            <option value="technical">Technical Interview</option>
                            <option value="hr">HR Interview</option>
                            <option value="final">Final Interview</option>
                        </select>
                        
                        <input type="date" name="interview_date" required placeholder="Interview Date" min="<?php echo date('Y-m-d'); ?>">
                        <input type="time" name="interview_time" placeholder="Interview Time">
                        
                        <button type="submit" name="schedule_selected" class="btn-primary" onclick="return confirmBulkSchedule()">
                            <i class="fas fa-calendar-plus"></i> Schedule Selected
                        </button>
                        
                        <span style="margin-left: auto; color: rgba(255, 255, 255, 0.5); font-size: 13px;">
                            Total: <strong><?php echo count($candidates); ?></strong> candidates
                        </span>
                    </div>

                    <!-- Candidates Table -->
                    <div class="table-container animate-fadeInUp">
                        <table class="unique-table">
                            <thead>
                                <tr>
                                    <th class="checkbox-column">
                                        <input type="checkbox" id="selectAllHeader" onclick="toggleSelectAll()">
                                    </th>
                                    <th onclick="sortTable('name')">Candidate <i class="fas fa-sort"></i></th>
                                    <th onclick="sortTable('position')">Position <i class="fas fa-sort"></i></th>
                                    <th onclick="sortTable('score')">Screening Score <i class="fas fa-sort"></i></th>
                                    <th>Qualification Match</th>
                                    <th onclick="sortTable('shortlisted_date')">Shortlisted Date <i class="fas fa-sort"></i></th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($candidates)): ?>
                                <tr>
                                    <td colspan="8" style="text-align: center; padding: 60px 20px; color: rgba(255, 255, 255, 0.5);">
                                        <i class="fas fa-users" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                                        <p>No shortlisted candidates found</p>
                                        <p style="font-size: 13px; margin-top: 5px;">Candidates who pass screening will appear here</p>
                                        <a href="?page=applicant&subpage=screening-evaluation" class="btn-primary btn-sm" style="margin-top: 10px;">
                                            <i class="fas fa-clipboard-check"></i> Go to Screening
                                        </a>
                                    </td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($candidates as $candidate): 
                                        $photoPath = getFilePath($candidate['photo_path'] ?? '');
                                        $firstName = $candidate['first_name'] ?? '';
                                        $lastName = $candidate['last_name'] ?? '';
                                        $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                        $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                    ?>
                                    <tr>
                                        <td class="checkbox-column">
                                            <?php if ($candidate['status'] == 'shortlisted'): ?>
                                            <input type="checkbox" name="selected_candidates[]" value="<?php echo $candidate['id']; ?>" class="candidate-checkbox">
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div style="display: flex; align-items: center; gap: 12px;">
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
                                                    <strong><?php echo htmlspecialchars($fullName); ?></strong>
                                                    <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);">#<?php echo $candidate['application_number']; ?></div>
                                                    <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($candidate['email']); ?></div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <?php if (!empty($candidate['job_title'])): ?>
                                                <strong><?php echo htmlspecialchars($candidate['job_title']); ?></strong>
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($candidate['job_code']); ?></div>
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5); text-transform: capitalize;"><?php echo $candidate['department']; ?></div>
                                            <?php else: ?>
                                                <span style="color: rgba(255, 255, 255, 0.5);">General Application</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($candidate['screening_score'] !== null): ?>
                                                <?php
                                                $score_class = 'score-high';
                                                if ($candidate['screening_score'] < 40) $score_class = 'score-low';
                                                elseif ($candidate['screening_score'] < 70) $score_class = 'score-medium';
                                                ?>
                                                <span class="score-badge <?php echo $score_class; ?>">
                                                    <?php echo $candidate['screening_score']; ?>/100
                                                </span>
                                            <?php else: ?>
                                                <span style="color: rgba(255, 255, 255, 0.3);">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($candidate['qualification_match'] !== null): ?>
                                                <div style="display: flex; align-items: center; gap: 8px;">
                                                    <span style="font-weight: 600;"><?php echo $candidate['qualification_match']; ?>%</span>
                                                    <div style="width: 60px; height: 6px; background: rgba(255, 255, 255, 0.1); border-radius: 3px;">
                                                        <div style="width: <?php echo $candidate['qualification_match']; ?>%; height: 100%; background: linear-gradient(90deg, #0e4c92, #4086e4); border-radius: 3px;"></div>
                                                    </div>
                                                </div>
                                            <?php else: ?>
                                                <span style="color: rgba(255, 255, 255, 0.3);">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span><?php echo date('M d, Y', strtotime($candidate['updated_at'])); ?></span>
                                            <div class="days-badge">
                                                <i class="fas fa-clock"></i> <?php echo $candidate['days_in_shortlist']; ?> days
                                            </div>
                                        </td>
                                        <td>
                                            <?php
                                            $status_class = 'status-shortlisted';
                                            $status_text = $candidate['shortlist_status'];
                                            
                                            if ($candidate['status'] == 'interviewed') {
                                                $status_class = 'status-interviewed';
                                            } elseif ($candidate['status'] == 'offered') {
                                                $status_class = 'status-offered';
                                            } elseif ($candidate['status'] == 'hired') {
                                                $status_class = 'status-hired';
                                            }
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>">
                                                <?php echo $status_text; ?>
                                            </span>
                                            
                                            <?php if ($candidate['interview_count'] > 0): ?>
                                            <div style="font-size: 11px; color: #4086e4; margin-top: 5px;">
                                                <i class="fas fa-calendar-check"></i> <?php echo $candidate['interview_count']; ?> interview(s)
                                            </div>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="btn-group">
                                                <?php if ($candidate['status'] == 'shortlisted'): ?>
                                                <button type="button" class="btn-success btn-sm" onclick="openScheduleModal(<?php echo $candidate['id']; ?>, '<?php echo htmlspecialchars($fullName, ENT_QUOTES); ?>')">
                                                    <i class="fas fa-calendar-plus"></i> Schedule
                                                </button>
                                                <?php endif; ?>
                                                
                                                <?php if ($candidate['status'] == 'interviewed'): ?>
                                                <form method="POST" style="display: inline;">
                                                    <input type="hidden" name="applicant_id" value="<?php echo $candidate['id']; ?>">
                                                    <button type="submit" name="move_to_interview" class="btn-info btn-sm" onclick="return confirm('Mark as ready for job offer?')">
                                                        <i class="fas fa-arrow-right"></i> Offer
                                                    </button>
                                                </form>
                                                <?php endif; ?>
                                                
                                                <a href="?page=applicant&subpage=applicant-profiles&id=<?php echo $candidate['id']; ?>" class="btn-secondary btn-sm">
                                                    <i class="fas fa-eye"></i> View
                                                </a>
                                                
                                                <div class="action-menu">
                                                    <button class="btn-secondary btn-sm">
                                                        <i class="fas fa-ellipsis-v"></i>
                                                    </button>
                                                    <div class="action-menu-content">
                                                        <a href="?page=recruitment&subpage=interview-scheduling&applicant_id=<?php echo $candidate['id']; ?>" class="action-menu-item">
                                                            <i class="fas fa-calendar-alt"></i> Schedule Interview
                                                        </a>
                                                        <a href="?page=applicant&subpage=screening-evaluation&evaluate=<?php echo $candidate['id']; ?>" class="action-menu-item">
                                                            <i class="fas fa-clipboard-check"></i> View Evaluation
                                                        </a>
                                                        <a href="#" class="action-menu-item" onclick="openRejectModal(<?php echo $candidate['id']; ?>, '<?php echo htmlspecialchars($fullName, ENT_QUOTES); ?>')">
                                                            <i class="fas fa-times-circle"></i> Reject
                                                        </a>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
                
                <!-- Footer -->
                <footer class="mt-6 p-4 border-t border-white/10 text-sm text-white/60 glass-effect rounded-2xl">
                    <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-4">
                        <div class="flex items-center gap-3">
                            <span class="font-bold tracking-wider">RECRUIT SUITE</span>
                            <span class="hidden sm:inline">•</span>
                            <span class="hidden sm:inline">v3.2.0 • Last sync: <?php echo date('M d, Y H:i'); ?></span>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="hidden md:inline"><?php echo $stats['shortlisted']; ?> For Interview • <?php echo $stats['interviewed']; ?> Scheduled</span>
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

    <!-- Schedule Modal (for single candidate) -->
    <div id="scheduleModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-calendar-plus"></i> Schedule Interview</h3>
                <span class="modal-close" onclick="closeScheduleModal()">&times;</span>
            </div>
            <form method="POST" id="scheduleForm">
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
                        <input type="time" name="interview_time">
                    </div>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeScheduleModal()">Cancel</button>
                    <button type="submit" name="schedule_selected" class="btn-primary">Schedule Interview</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Reject Modal -->
    <div id="rejectModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-times-circle" style="color: #e74c3c;"></i> Reject Candidate</h3>
                <span class="modal-close" onclick="closeRejectModal()">&times;</span>
            </div>
            <form method="POST" id="rejectForm">
                <input type="hidden" name="applicant_id" id="reject_applicant_id">
                
                <div class="form-group">
                    <label>Candidate</label>
                    <input type="text" id="reject_candidate_name" readonly disabled>
                </div>
                
                <div class="form-group">
                    <label>Reason for Rejection</label>
                    <textarea name="rejection_reason" rows="4" required placeholder="Please provide reason for rejection..."></textarea>
                </div>
                
                <div class="modal-footer">
                    <button type="button" class="btn-secondary" onclick="closeRejectModal()">Cancel</button>
                    <button type="submit" name="reject_candidate" class="btn-danger">Reject Candidate</button>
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
        
        // Table sorting
        function sortTable(column) {
            const url = new URL(window.location.href);
            const params = url.searchParams;
            
            let order = params.get('sort_order') === 'ASC' ? 'DESC' : 'ASC';
            params.set('sort_by', column);
            params.set('sort_order', order);
            
            window.location.href = url.toString();
        }

        // Select All functionality
        function toggleSelectAll() {
            const selectAllCheckbox = document.getElementById('selectAll');
            const checkboxes = document.querySelectorAll('.candidate-checkbox');
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAllCheckbox.checked;
            });
        }

        // Update header checkbox based on individual checkboxes
        document.addEventListener('DOMContentLoaded', function() {
            const checkboxes = document.querySelectorAll('.candidate-checkbox');
            const selectAll = document.getElementById('selectAll');
            
            checkboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    const checkedCount = document.querySelectorAll('.candidate-checkbox:checked').length;
                    selectAll.checked = checkedCount === checkboxes.length;
                    selectAll.indeterminate = checkedCount > 0 && checkedCount < checkboxes.length;
                });
            });
        });

        // Confirm bulk schedule
        function confirmBulkSchedule() {
            const checkboxes = document.querySelectorAll('.candidate-checkbox:checked');
            const interviewDate = document.querySelector('input[name="interview_date"]').value;
            
            if (checkboxes.length === 0) {
                alert('Please select at least one candidate');
                return false;
            }
            
            if (!interviewDate) {
                alert('Please select an interview date');
                return false;
            }
            
            return confirm(`Schedule interviews for ${checkboxes.length} candidate(s)?`);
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

        // Reject Modal Functions
        function openRejectModal(id, name) {
            document.getElementById('reject_applicant_id').value = id;
            document.getElementById('reject_candidate_name').value = name;
            document.getElementById('rejectModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeRejectModal() {
            document.getElementById('rejectModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const scheduleModal = document.getElementById('scheduleModal');
            const rejectModal = document.getElementById('rejectModal');
            
            if (event.target == scheduleModal) {
                closeScheduleModal();
            }
            if (event.target == rejectModal) {
                closeRejectModal();
            }
        }
        
        // Close modals on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeScheduleModal();
                closeRejectModal();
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