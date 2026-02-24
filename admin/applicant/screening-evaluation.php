<?php
// recruitment_screening_evaluation.php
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

// Create screening_evaluations table if it doesn't exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS screening_evaluations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            applicant_id INT NOT NULL,
            screening_score INT,
            qualification_match INT,
            screening_notes TEXT,
            evaluated_by INT,
            evaluation_date DATETIME,
            screening_result ENUM('pass', 'fail', 'pending') DEFAULT 'pending',
            status_updated_to VARCHAR(50),
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (applicant_id) REFERENCES job_applications(id) ON DELETE CASCADE,
            FOREIGN KEY (evaluated_by) REFERENCES users(id) ON DELETE SET NULL,
            INDEX idx_applicant (applicant_id),
            INDEX idx_result (screening_result)
        )
    ");
} catch (Exception $e) {
    // Table might already exist
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_evaluation'])) {
    $applicant_id = $_POST['applicant_id'];
    $screening_score = $_POST['screening_score'];
    $qualification_match = $_POST['qualification_match'];
    $screening_notes = $_POST['screening_notes'];
    $screening_result = $_POST['screening_result'];
    $update_status = isset($_POST['update_status']) ? 1 : 0;
    
    // Check if evaluation already exists
    $stmt = $pdo->prepare("SELECT id FROM screening_evaluations WHERE applicant_id = ?");
    $stmt->execute([$applicant_id]);
    $existing = $stmt->fetch();
    
    if ($existing) {
        // Update existing evaluation
        $stmt = $pdo->prepare("
            UPDATE screening_evaluations 
            SET screening_score = ?, qualification_match = ?, screening_notes = ?, 
                evaluated_by = ?, evaluation_date = NOW(), screening_result = ?
            WHERE applicant_id = ?
        ");
        $stmt->execute([$screening_score, $qualification_match, $screening_notes, $_SESSION['user_id'], $screening_result, $applicant_id]);
    } else {
        // Insert new evaluation
        $stmt = $pdo->prepare("
            INSERT INTO screening_evaluations 
            (applicant_id, screening_score, qualification_match, screening_notes, evaluated_by, evaluation_date, screening_result)
            VALUES (?, ?, ?, ?, ?, NOW(), ?)
        ");
        $stmt->execute([$applicant_id, $screening_score, $qualification_match, $screening_notes, $_SESSION['user_id'], $screening_result]);
    }
    
    // Update applicant status if checkbox is checked
    if ($update_status) {
        $new_status = ($screening_result === 'pass') ? 'shortlisted' : 'rejected';
        $stmt = $pdo->prepare("UPDATE job_applications SET status = ? WHERE id = ?");
        $stmt->execute([$new_status, $applicant_id]);
        
        // Add note about status change
        $status_note = "[" . date('Y-m-d H:i') . "] Status updated to " . $new_status . " based on screening evaluation.";
        $stmt = $pdo->prepare("UPDATE job_applications SET notes = CONCAT(IFNULL(notes, ''), '\n', ?) WHERE id = ?");
        $stmt->execute([$status_note, $applicant_id]);
        
        logActivity($pdo, $_SESSION['user_id'], 'update_applicant_status', "Updated applicant #$applicant_id status to $new_status via screening");
    }
    
    logActivity($pdo, $_SESSION['user_id'], 'screening_evaluation', "Saved screening evaluation for applicant #$applicant_id");
    $success_message = "Screening evaluation saved successfully!";
}

// Get filter parameters
$status_filter = $_GET['status'] ?? 'pending';
$search_filter = $_GET['search'] ?? '';
$department_filter = $_GET['department'] ?? '';

// Get all applicants with their screening status
$query = "
    SELECT 
        a.*,
        jp.title as job_title,
        jp.job_code,
        jp.department,
        jp.experience_required,
        jp.education_required,
        jp.license_required,
        se.id as evaluation_id,
        se.screening_score,
        se.qualification_match,
        se.screening_notes,
        se.screening_result,
        se.evaluation_date,
        u.full_name as evaluator_name,
        CASE 
            WHEN se.id IS NOT NULL THEN 
                CASE 
                    WHEN se.screening_result = 'pass' THEN 'Passed'
                    WHEN se.screening_result = 'fail' THEN 'Failed'
                    ELSE 'Evaluated'
                END
            ELSE 'Pending'
        END as screening_status
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    LEFT JOIN screening_evaluations se ON a.id = se.applicant_id
    LEFT JOIN users u ON se.evaluated_by = u.id
    WHERE 1=1
";

$params = [];

// Status filter
if ($status_filter === 'pending') {
    $query .= " AND se.id IS NULL";
} elseif ($status_filter === 'evaluated') {
    $query .= " AND se.id IS NOT NULL";
} elseif ($status_filter === 'passed') {
    $query .= " AND se.screening_result = 'pass'";
} elseif ($status_filter === 'failed') {
    $query .= " AND se.screening_result = 'fail'";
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

$query .= " ORDER BY a.applied_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$applicants = $stmt->fetchAll();

// Get applicant for evaluation modal
$selected_applicant = null;
$existing_evaluation = null;

if (isset($_GET['evaluate'])) {
    $applicant_id = (int)$_GET['evaluate'];
    
    // Get applicant details
    $stmt = $pdo->prepare("
        SELECT a.*, jp.title as job_title, jp.job_code, jp.department,
               jp.experience_required, jp.education_required, jp.license_required,
               jp.salary_min, jp.salary_max
        FROM job_applications a
        LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
        WHERE a.id = ?
    ");
    $stmt->execute([$applicant_id]);
    $selected_applicant = $stmt->fetch();
    
    if ($selected_applicant) {
        // Get existing evaluation if any
        $stmt = $pdo->prepare("
            SELECT se.*, u.full_name as evaluator_name
            FROM screening_evaluations se
            LEFT JOIN users u ON se.evaluated_by = u.id
            WHERE se.applicant_id = ?
        ");
        $stmt->execute([$applicant_id]);
        $existing_evaluation = $stmt->fetch();
    }
}

// Get statistics
$stats = [];

// Total pending screening
$stmt = $pdo->query("
    SELECT COUNT(*) FROM job_applications a
    LEFT JOIN screening_evaluations se ON a.id = se.applicant_id
    WHERE se.id IS NULL
");
$stats['pending'] = $stmt->fetchColumn();

// Total evaluated
$stmt = $pdo->query("
    SELECT COUNT(*) FROM screening_evaluations
");
$stats['evaluated'] = $stmt->fetchColumn();

// Passed
$stmt = $pdo->query("
    SELECT COUNT(*) FROM screening_evaluations WHERE screening_result = 'pass'
");
$stats['passed'] = $stmt->fetchColumn();

// Failed
$stmt = $pdo->query("
    SELECT COUNT(*) FROM screening_evaluations WHERE screening_result = 'fail'
");
$stats['failed'] = $stmt->fetchColumn();

// By department
$stmt = $pdo->query("
    SELECT jp.department, COUNT(*) as total,
           SUM(CASE WHEN se.id IS NOT NULL THEN 1 ELSE 0 END) as evaluated,
           SUM(CASE WHEN se.id IS NULL THEN 1 ELSE 0 END) as pending
    FROM job_applications a
    LEFT JOIN job_postings jp ON a.job_posting_id = jp.id
    LEFT JOIN screening_evaluations se ON a.id = se.applicant_id
    WHERE jp.department IS NOT NULL
    GROUP BY jp.department
    ORDER BY total DESC
");
$dept_stats = $stmt->fetchAll();

// Get departments for filter
$stmt = $pdo->query("SELECT DISTINCT department FROM job_postings WHERE department IS NOT NULL ORDER BY department");
$departments = $stmt->fetchAll();

// Status colors
$status_colors = [
    'pending' => '#f39c12',
    'evaluated' => '#3498db',
    'passed' => '#27ae60',
    'failed' => '#e74c3c'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Screening & Evaluation | Recruitment Operations</title>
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
        
        /* Department Stats */
        .dept-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }
        
        .dept-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 1.5rem;
            padding: 15px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .dept-icon {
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
        
        .dept-info {
            flex: 1;
        }
        
        .dept-name {
            font-size: 14px;
            font-weight: 600;
            color: white;
            margin-bottom: 5px;
            text-transform: capitalize;
        }
        
        .dept-progress {
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
            margin-bottom: 5px;
        }
        
        .dept-progress-bar {
            height: 100%;
            background: linear-gradient(90deg, #0e4c92, #4086e4);
            border-radius: 3px;
        }
        
        .dept-stats-text {
            display: flex;
            justify-content: space-between;
            font-size: 11px;
            color: rgba(255, 255, 255, 0.5);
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
            margin-top: 20px;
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
        .status-evaluated { background: #3498db20; color: #3498db; }
        .status-passed { background: #27ae6020; color: #27ae60; }
        .status-failed { background: #e74c3c20; color: #e74c3c; }
        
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
            max-height: 85vh;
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
        
        .modal-details {
            flex: 1;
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
        
        /* Job Requirements */
        .requirements-box {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
        }
        
        .requirements-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-top: 10px;
        }
        
        .requirement-item {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 12px;
            padding: 12px;
        }
        
        .requirement-label {
            font-size: 11px;
            color: rgba(255, 255, 255, 0.5);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 5px;
        }
        
        .requirement-value {
            font-size: 14px;
            font-weight: 600;
            color: white;
        }
        
        /* Evaluation Form */
        .evaluation-form {
            margin-top: 20px;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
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
        
        .form-group label i {
            color: #4086e4;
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
        
        .form-group input[type="range"] {
            padding: 0;
            height: 6px;
            -webkit-appearance: none;
            background: rgba(255, 255, 255, 0.1);
        }
        
        .form-group input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 20px;
            height: 20px;
            background: #4086e4;
            border-radius: 50%;
            cursor: pointer;
            box-shadow: 0 2px 5px rgba(64, 134, 228, 0.3);
        }
        
        .form-group textarea {
            min-height: 100px;
            resize: vertical;
        }
        
        .score-input-group {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .score-value {
            min-width: 50px;
            text-align: center;
            font-weight: 600;
            color: #4086e4;
        }
        
        /* Match Indicator */
        .match-indicator {
            display: flex;
            align-items: center;
            gap: 15px;
            margin: 20px 0;
            padding: 15px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
        }
        
        .match-bar {
            flex: 1;
            height: 8px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 4px;
            overflow: hidden;
        }
        
        .match-progress {
            height: 100%;
            background: linear-gradient(90deg, #0e4c92, #4086e4);
            border-radius: 4px;
        }
        
        .checkbox-group {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin: 20px 0;
            padding: 15px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 12px;
        }
        
        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin-top: 2px;
            cursor: pointer;
            accent-color: #4086e4;
        }
        
        .checkbox-group label {
            font-size: 14px;
            color: white;
        }
        
        .checkbox-group small {
            color: rgba(255, 255, 255, 0.5);
            font-size: 12px;
            display: block;
            margin-top: 3px;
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
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .requirements-grid {
                grid-template-columns: 1fr;
            }
            
            .modal-footer {
                flex-direction: column;
            }
            
            .modal-footer form,
            .modal-footer a,
            .modal-footer button {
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
                        <h1 class="text-2xl font-bold tracking-tight">Screening & Evaluation</h1>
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
                                <span class="gradient-text">Screening & Evaluation</span>
                            </h2>
                            <p class="text-white/70">Evaluate applicants based on job requirements and qualifications</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-clipboard-check text-xl"></i>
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
                            <i class="fas fa-clock"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Pending Screening</span>
                            <span class="stat-value"><?php echo $stats['pending']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-200">
                        <div class="stat-icon-3d">
                            <i class="fas fa-check-circle"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Evaluated</span>
                            <span class="stat-value"><?php echo $stats['evaluated']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-300">
                        <div class="stat-icon-3d">
                            <i class="fas fa-check"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Passed</span>
                            <span class="stat-value"><?php echo $stats['passed']; ?></span>
                        </div>
                    </div>
                    <div class="stat-card animate-fadeInUp delay-400">
                        <div class="stat-icon-3d">
                            <i class="fas fa-times"></i>
                        </div>
                        <div class="stat-content">
                            <span class="stat-label">Failed</span>
                            <span class="stat-value"><?php echo $stats['failed']; ?></span>
                        </div>
                    </div>
                </div>

                <!-- Department Statistics -->
                <?php if (!empty($dept_stats)): ?>
                <div class="dept-stats animate-fadeInUp">
                    <?php foreach ($dept_stats as $dept): ?>
                    <div class="dept-card">
                        <div class="dept-icon">
                            <?php
                            $icon = 'fa-building';
                            if ($dept['department'] == 'store') $icon = 'fa-store';
                            elseif ($dept['department'] == 'merchandising') $icon = 'fa-tags';
                            elseif ($dept['department'] == 'procurement') $icon = 'fa-truck';
                            elseif ($dept['department'] == 'admin') $icon = 'fa-user-tie';
                            elseif ($dept['department'] == 'management') $icon = 'fa-chart-line';
                            ?>
                            <i class="fas <?php echo $icon; ?>"></i>
                        </div>
                        <div class="dept-info">
                            <div class="dept-name"><?php echo ucfirst($dept['department']); ?></div>
                            <div class="dept-progress">
                                <div class="dept-progress-bar" style="width: <?php echo ($dept['evaluated'] / max($dept['total'], 1)) * 100; ?>%"></div>
                            </div>
                            <div class="dept-stats-text">
                                <span><i class="fas fa-check-circle" style="color: #27ae60;"></i> <?php echo $dept['evaluated']; ?></span>
                                <span><i class="fas fa-clock" style="color: #f39c12;"></i> <?php echo $dept['pending']; ?></span>
                                <span>Total: <?php echo $dept['total']; ?></span>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Filter Section -->
                <div class="filter-section animate-fadeInUp">
                    <div class="filter-title">
                        <i class="fas fa-filter"></i> Filter Applicants
                    </div>
                    <form method="GET">
                        <input type="hidden" name="page" value="applicant">
                        <input type="hidden" name="subpage" value="screening-evaluation">
                        
                        <div class="filter-grid">
                            <div class="filter-item">
                                <label>Screening Status</label>
                                <select name="status">
                                    <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Applicants</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending Screening</option>
                                    <option value="evaluated" <?php echo $status_filter == 'evaluated' ? 'selected' : ''; ?>>Evaluated</option>
                                    <option value="passed" <?php echo $status_filter == 'passed' ? 'selected' : ''; ?>>Passed</option>
                                    <option value="failed" <?php echo $status_filter == 'failed' ? 'selected' : ''; ?>>Failed</option>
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
                        </div>
                        
                        <div class="filter-actions">
                            <a href="?page=applicant&subpage=screening-evaluation" class="btn-secondary">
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
                                <th>Screening Score</th>
                                <th>Match %</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($applicants)): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 60px 20px; color: rgba(255, 255, 255, 0.5);">
                                    <i class="fas fa-users" style="font-size: 48px; margin-bottom: 15px; opacity: 0.3;"></i>
                                    <p>No applicants found</p>
                                </td>
                            </tr>
                            <?php else: ?>
                                <?php foreach ($applicants as $applicant): 
                                    $photoPath = getFilePath($applicant['photo_path'] ?? '');
                                    $firstName = $applicant['first_name'] ?? '';
                                    $lastName = $applicant['last_name'] ?? '';
                                    $fullName = trim($firstName . ' ' . $lastName) ?: 'Unnamed Applicant';
                                    $initials = strtoupper(substr($firstName, 0, 1) . substr($lastName, 0, 1)) ?: '?';
                                ?>
                                <tr>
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
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);">#<?php echo $applicant['application_number']; ?></div>
                                                <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($applicant['email']); ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($applicant['job_title'])): ?>
                                            <strong><?php echo htmlspecialchars($applicant['job_title']); ?></strong>
                                            <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo htmlspecialchars($applicant['job_code']); ?></div>
                                            <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5); text-transform: capitalize;"><?php echo $applicant['department']; ?></div>
                                        <?php else: ?>
                                            <span style="color: rgba(255, 255, 255, 0.5);">General Application</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span><?php echo date('M d, Y', strtotime($applicant['applied_at'])); ?></span>
                                        <div style="font-size: 11px; color: rgba(255, 255, 255, 0.5);"><?php echo timeAgo($applicant['applied_at']); ?></div>
                                    </td>
                                    <td>
                                        <?php if ($applicant['screening_score'] !== null): ?>
                                            <?php
                                            $score_class = 'score-high';
                                            if ($applicant['screening_score'] < 40) $score_class = 'score-low';
                                            elseif ($applicant['screening_score'] < 70) $score_class = 'score-medium';
                                            ?>
                                            <span class="score-badge <?php echo $score_class; ?>">
                                                <?php echo $applicant['screening_score']; ?>/100
                                            </span>
                                        <?php else: ?>
                                            <span style="color: rgba(255, 255, 255, 0.3);">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($applicant['qualification_match'] !== null): ?>
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                <span style="font-weight: 600;"><?php echo $applicant['qualification_match']; ?>%</span>
                                                <div style="width: 50px; height: 6px; background: rgba(255, 255, 255, 0.1); border-radius: 3px;">
                                                    <div style="width: <?php echo $applicant['qualification_match']; ?>%; height: 100%; background: linear-gradient(90deg, #0e4c92, #4086e4); border-radius: 3px;"></div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: rgba(255, 255, 255, 0.3);">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        if ($applicant['screening_status'] == 'Passed'): ?>
                                            <span class="status-badge status-passed">
                                                <i class="fas fa-check-circle"></i> Passed
                                            </span>
                                        <?php elseif ($applicant['screening_status'] == 'Failed'): ?>
                                            <span class="status-badge status-failed">
                                                <i class="fas fa-times-circle"></i> Failed
                                            </span>
                                        <?php elseif ($applicant['screening_status'] == 'Evaluated'): ?>
                                            <span class="status-badge status-evaluated">
                                                <i class="fas fa-check"></i> Evaluated
                                            </span>
                                        <?php else: ?>
                                            <span class="status-badge status-pending">
                                                <i class="fas fa-clock"></i> Pending
                                            </span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <a href="?page=applicant&subpage=screening-evaluation&evaluate=<?php echo $applicant['id']; ?><?php echo !empty($status_filter) ? '&status=' . $status_filter : ''; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?>" class="btn-primary btn-sm" style="text-decoration: none;">
                                            <i class="fas fa-clipboard-check"></i> 
                                            <?php echo $applicant['evaluation_id'] ? 'Re-evaluate' : 'Evaluate'; ?>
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
                            <span class="hidden md:inline"><?php echo $stats['pending']; ?> Pending • <?php echo $stats['evaluated']; ?> Evaluated</span>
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

    <!-- Evaluation Modal -->
    <?php if ($selected_applicant): ?>
    <div id="evaluationModal" class="modal active">
        <div class="modal-content">
            <div class="modal-header">
                <h3><i class="fas fa-clipboard-check"></i> Screening Evaluation</h3>
                <a href="?page=applicant&subpage=screening-evaluation&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?>" class="modal-close">&times;</a>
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
                    <p><i class="fas fa-phone"></i> <?php echo htmlspecialchars($selected_applicant['phone'] ?? 'N/A'); ?></p>
                    <p><i class="fas fa-hashtag"></i> Application #: <?php echo $selected_applicant['application_number']; ?></p>
                </div>
            </div>
            
            <!-- Job Requirements -->
            <?php if (!empty($selected_applicant['job_title'])): ?>
            <div class="requirements-box">
                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 10px;">
                    <i class="fas fa-clipboard-list" style="color: #4086e4;"></i>
                    <h4 style="margin: 0; font-size: 16px; color: white;">Job Requirements</h4>
                </div>
                <div class="requirements-grid">
                    <?php if (!empty($selected_applicant['experience_required'])): ?>
                    <div class="requirement-item">
                        <div class="requirement-label">Experience</div>
                        <div class="requirement-value"><?php echo htmlspecialchars($selected_applicant['experience_required']); ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($selected_applicant['education_required'])): ?>
                    <div class="requirement-item">
                        <div class="requirement-label">Education</div>
                        <div class="requirement-value"><?php echo htmlspecialchars($selected_applicant['education_required']); ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($selected_applicant['license_required'])): ?>
                    <div class="requirement-item">
                        <div class="requirement-label">License/Certification</div>
                        <div class="requirement-value"><?php echo htmlspecialchars($selected_applicant['license_required']); ?></div>
                    </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($selected_applicant['skills'])): ?>
                    <div class="requirement-item">
                        <div class="requirement-label">Applicant Skills</div>
                        <div class="requirement-value"><?php echo nl2br(htmlspecialchars($selected_applicant['skills'])); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Evaluation Form -->
            <form method="POST" class="evaluation-form">
                <input type="hidden" name="applicant_id" value="<?php echo $selected_applicant['id']; ?>">
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-star"></i> Screening Score (0-100)</label>
                        <div class="score-input-group">
                            <input type="range" id="screening_score" name="screening_score" min="0" max="100" value="<?php echo $existing_evaluation['screening_score'] ?? 70; ?>" oninput="updateScore(this.value)">
                            <span class="score-value" id="score_display"><?php echo $existing_evaluation['screening_score'] ?? 70; ?></span>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-chart-line"></i> Qualification Match %</label>
                        <div class="score-input-group">
                            <input type="range" id="qualification_match" name="qualification_match" min="0" max="100" value="<?php echo $existing_evaluation['qualification_match'] ?? 70; ?>" oninput="updateMatch(this.value)">
                            <span class="score-value" id="match_display"><?php echo $existing_evaluation['qualification_match'] ?? 70; ?></span>
                        </div>
                    </div>
                </div>
                
                <!-- Visual Match Indicator -->
                <div class="match-indicator">
                    <i class="fas fa-user-check" style="color: #4086e4;"></i>
                    <span>Qualification Match:</span>
                    <div class="match-bar">
                        <div class="match-progress" id="match_bar" style="width: <?php echo $existing_evaluation['qualification_match'] ?? 70; ?>%"></div>
                    </div>
                    <span class="score-value" id="match_percent"><?php echo $existing_evaluation['qualification_match'] ?? 70; ?>%</span>
                </div>
                
                <div class="form-group">
                    <label><i class="fas fa-notes-medical"></i> Screening Notes</label>
                    <textarea name="screening_notes" placeholder="Enter your evaluation notes, observations, and comments..."><?php echo htmlspecialchars($existing_evaluation['screening_notes'] ?? ''); ?></textarea>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label><i class="fas fa-tasks"></i> Screening Result</label>
                        <select name="screening_result" required>
                            <option value="pass" <?php echo ($existing_evaluation['screening_result'] ?? '') == 'pass' ? 'selected' : ''; ?>>Pass - Qualified for Interview</option>
                            <option value="fail" <?php echo ($existing_evaluation['screening_result'] ?? '') == 'fail' ? 'selected' : ''; ?>>Fail - Not Qualified</option>
                            <option value="pending" <?php echo ($existing_evaluation['screening_result'] ?? 'pending') == 'pending' ? 'selected' : ''; ?>>Pending - Need More Review</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label><i class="fas fa-calendar-check"></i> Evaluation Date</label>
                        <input type="text" value="<?php echo date('F d, Y H:i'); ?>" readonly disabled style="background: rgba(255, 255, 255, 0.03); color: rgba(255, 255, 255, 0.5);">
                    </div>
                </div>
                
                <div class="checkbox-group">
                    <input type="checkbox" name="update_status" id="update_status" checked>
                    <label for="update_status">
                        <i class="fas fa-sync-alt" style="color: #4086e4;"></i> Automatically update applicant status based on result
                        <small>(Pass → Shortlisted, Fail → Rejected)</small>
                    </label>
                </div>
                
                <?php if ($existing_evaluation): ?>
                <div style="background: rgba(255, 255, 255, 0.03); border: 1px solid rgba(255, 255, 255, 0.05); border-radius: 10px; padding: 10px; margin: 15px 0; font-size: 13px; color: rgba(255, 255, 255, 0.5);">
                    <i class="fas fa-history"></i> Previously evaluated by <?php echo htmlspecialchars($existing_evaluation['evaluator_name'] ?? 'Unknown'); ?> on <?php echo date('F d, Y H:i', strtotime($existing_evaluation['evaluation_date'])); ?>
                </div>
                <?php endif; ?>
                
                <div class="modal-footer">
                    <a href="?page=applicant&subpage=screening-evaluation&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?>" class="btn-secondary">
                        <i class="fas fa-times"></i> Cancel
                    </a>
                    <button type="submit" name="save_evaluation" class="btn-primary">
                        <i class="fas fa-save"></i> Save Evaluation
                    </button>
                    
                </div>
            </form>
        </div>
    </div>

    <script>
    function updateScore(val) {
        document.getElementById('score_display').textContent = val;
    }

    function updateMatch(val) {
        document.getElementById('match_display').textContent = val;
        document.getElementById('match_bar').style.width = val + '%';
        document.getElementById('match_percent').textContent = val + '%';
    }

    // Close modal when clicking outside
    window.onclick = function(event) {
        const modal = document.getElementById('evaluationModal');
        if (event.target == modal) {
            window.location.href = '?page=applicant&subpage=screening-evaluation&status=<?php echo $status_filter; ?><?php echo !empty($search_filter) ? '&search=' . urlencode($search_filter) : ''; ?><?php echo !empty($department_filter) ? '&department=' . $department_filter : ''; ?>';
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