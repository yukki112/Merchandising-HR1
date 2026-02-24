<?php
// recruitment_job_posting.php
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

// API Configuration for Merchandising
define('API_URL', 'https://hsi.qcprotektado.com/merchandising_api.php');

// Handle actions
$action = isset($_GET['action']) ? $_GET['action'] : '';
$message = '';
$error = '';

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
        // Silently fail - don't interrupt main flow
    }
}

// Function to create notifications
function createNotification($pdo, $user_id, $title, $message, $type = 'info', $module = 'system', $link = null) {
    try {
        $stmt = $pdo->prepare("
            INSERT INTO notifications (user_id, title, message, type, module, link) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $title, $message, $type, $module, $link]);
    } catch (Exception $e) {
        // Silently fail
    }
}

// Function to notify all admins
function notifyAllAdmins($pdo, $title, $message, $type = 'info', $module = 'system', $link = null) {
    try {
        $stmt = $pdo->query("SELECT id FROM users WHERE role IN ('admin', 'merchandiser')");
        $admins = $stmt->fetchAll();
        
        foreach ($admins as $admin) {
            createNotification($pdo, $admin['id'], $title, $message, $type, $module, $link);
        }
    } catch (Exception $e) {
        // Silently fail
    }
}

// Generate unique link function
function generateApplicationLink($job_code, $expiration_days = 30) {
    $link_code = bin2hex(random_bytes(16));
    $expiration = date('Y-m-d H:i:s', strtotime("+{$expiration_days} days"));
    $base_url = 'http://localhost/merchandising';
    $application_link = $base_url . '/apply.php?code=' . $link_code;
    
    return [
        'link_code' => $link_code,
        'link_expiration' => $expiration,
        'application_link' => $application_link
    ];
}

// Handle manual job creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_job'])) {
    try {
        $pdo->beginTransaction();
        
        // Generate link
        $link_data = generateApplicationLink($_POST['job_code'], $_POST['link_expiration_days']);
        
        // Check if source column exists
        $checkColumn = $pdo->query("SHOW COLUMNS FROM job_postings LIKE 'source'");
        $hasSourceColumn = $checkColumn->rowCount() > 0;
        
        // Build query based on available columns
        if ($hasSourceColumn) {
            $sql = "
                INSERT INTO job_postings (
                    job_code, title, department, employment_type, experience_required, 
                    education_required, license_required, description, requirements, 
                    responsibilities, salary_min, salary_max, location, slots_available,
                    status, published_date, closing_date, created_by, application_link,
                    link_expiration, link_code, source
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'manual'
                )
            ";
        } else {
            $sql = "
                INSERT INTO job_postings (
                    job_code, title, department, employment_type, experience_required, 
                    education_required, license_required, description, requirements, 
                    responsibilities, salary_min, salary_max, location, slots_available,
                    status, published_date, closing_date, created_by, application_link,
                    link_expiration, link_code
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ";
        }
        
        $stmt = $pdo->prepare($sql);
        
        $params = [
            $_POST['job_code'],
            $_POST['title'],
            $_POST['department'],
            $_POST['employment_type'],
            $_POST['experience_required'] ?? null,
            $_POST['education_required'] ?? null,
            $_POST['license_required'] ?? null,
            $_POST['description'] ?? null,
            $_POST['requirements'] ?? null,
            $_POST['responsibilities'] ?? null,
            !empty($_POST['salary_min']) ? $_POST['salary_min'] : null,
            !empty($_POST['salary_max']) ? $_POST['salary_max'] : null,
            $_POST['location'] ?? null,
            $_POST['slots_available'],
            $_POST['status'] ?? 'draft',
            !empty($_POST['published_date']) ? $_POST['published_date'] : date('Y-m-d'),
            $_POST['closing_date'],
            $_SESSION['user_id'],
            $link_data['application_link'],
            $link_data['link_expiration'],
            $link_data['link_code']
        ];
        
        $stmt->execute($params);
        
        $pdo->commit();
        
        logActivity($pdo, $_SESSION['user_id'], 'create_job_posting', 
            "Created job posting: {$_POST['job_code']} - {$_POST['title']}");
        
        // Create notification for new job posting
        createNotification(
            $pdo,
            $_SESSION['user_id'],
            'New Job Posting Created',
            "Job posting {$_POST['job_code']} - {$_POST['title']} has been created",
            'success',
            'recruitment',
            '?page=recruitment&subpage=job-posting'
        );
        
        $message = "Job posting created successfully! Link has been generated.";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Handle single import from API
if (isset($_GET['action']) && $_GET['action'] === 'import_single' && isset($_GET['position_id'])) {
    try {
        $pdo->beginTransaction();
        
        $position_id = $_GET['position_id'];
        
        // Check if already imported
        $check = $pdo->prepare("SELECT id FROM job_postings WHERE job_code = ?");
        $check->execute([$position_id]);
        
        if ($check->fetch()) {
            throw new Exception("This position has already been imported");
        }
        
        // Fetch from API
        $api_url = API_URL . '?action=get_position_details&id=' . urlencode($position_id);
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $api_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            throw new Exception("Failed to fetch from API");
        }
        
        $data = json_decode($response, true);
        
        if (!$data['success']) {
            throw new Exception($data['message'] ?? 'Unknown error');
        }
        
        $position = $data['position'];
        
        // Generate link
        $link_data = generateApplicationLink($position['position_id'], 30);
        
        // Prepare requirements
        $requirements = '';
        if (isset($position['requirements'])) {
            if (is_array($position['requirements'])) {
                $requirements = $position['requirements']['skills'] ?? '';
                if (!empty($position['requirements']['education'])) {
                    $requirements .= "\n\nEducation: " . $position['requirements']['education'];
                }
                if (!empty($position['requirements']['certifications'])) {
                    $requirements .= "\n\nCertifications: " . $position['requirements']['certifications'];
                }
            } else {
                $requirements = $position['requirements'];
            }
        }
        
        // Map category to department
        $category = $position['category'] ?? '';
        $department = 'merchandising';
        if (stripos($category, 'store') !== false) $department = 'store';
        if (stripos($category, 'procurement') !== false) $department = 'procurement';
        if (stripos($category, 'admin') !== false) $department = 'admin';
        if (stripos($category, 'management') !== false) $department = 'management';
        
        // Check if api_position_id column exists
        $checkColumn = $pdo->query("SHOW COLUMNS FROM job_postings LIKE 'api_position_id'");
        $hasApiColumn = $checkColumn->rowCount() > 0;
        
        if ($hasApiColumn) {
            $sql = "
                INSERT INTO job_postings (
                    job_code, title, department, employment_type, description,
                    requirements, education_required, experience_required,
                    license_required, slots_available, status, closing_date,
                    published_date, created_by, application_link, link_expiration,
                    link_code, api_position_id, api_synced, last_api_sync, source
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), 'api'
                )
            ";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $position['position_id'],
                $position['title'],
                $department,
                strtolower(str_replace('-', '_', $position['employment_type'] ?? 'full_time')),
                $position['job_description'] ?? '',
                $requirements,
                $position['requirements']['education'] ?? '',
                $position['requirements']['experience'] ?? '',
                $position['requirements']['certifications'] ?? '',
                $position['vacancies'] ?? 1,
                'published',
                $position['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
                date('Y-m-d'),
                $_SESSION['user_id'],
                $link_data['application_link'],
                $link_data['link_expiration'],
                $link_data['link_code'],
                $position['position_id']
            ]);
        } else {
            $sql = "
                INSERT INTO job_postings (
                    job_code, title, department, employment_type, description,
                    requirements, education_required, experience_required,
                    license_required, slots_available, status, closing_date,
                    published_date, created_by, application_link, link_expiration,
                    link_code
                ) VALUES (
                    ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                )
            ";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $position['position_id'],
                $position['title'],
                $department,
                strtolower(str_replace('-', '_', $position['employment_type'] ?? 'full_time')),
                $position['job_description'] ?? '',
                $requirements,
                $position['requirements']['education'] ?? '',
                $position['requirements']['experience'] ?? '',
                $position['requirements']['certifications'] ?? '',
                $position['vacancies'] ?? 1,
                'published',
                $position['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
                date('Y-m-d'),
                $_SESSION['user_id'],
                $link_data['application_link'],
                $link_data['link_expiration'],
                $link_data['link_code']
            ]);
        }
        
        $pdo->commit();
        
        logActivity($pdo, $_SESSION['user_id'], 'import_job_from_api', 
            "Imported job posting: {$position['position_id']} - {$position['title']} from API");
        
        // Create notification for all admins about new import
        notifyAllAdmins(
            $pdo,
            'New Job Imported from API',
            "Job posting {$position['position_id']} - {$position['title']} has been imported",
            'info',
            'recruitment',
            '?page=recruitment&subpage=job-posting'
        );
        
        $message = "Job posting imported successfully! Link has been generated.";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Handle bulk import from API
if (isset($_POST['bulk_import'])) {
    try {
        $pdo->beginTransaction();
        
        $selected_positions = $_POST['selected_positions'] ?? [];
        
        if (empty($selected_positions)) {
            throw new Exception("No positions selected for import");
        }
        
        $imported = 0;
        $skipped = 0;
        $imported_titles = [];
        
        foreach ($selected_positions as $position_id) {
            // Check if already imported
            $check = $pdo->prepare("SELECT id FROM job_postings WHERE job_code = ?");
            $check->execute([$position_id]);
            
            if ($check->fetch()) {
                $skipped++;
                continue;
            }
            
            // Fetch from API
            $api_url = API_URL . '?action=get_position_details&id=' . urlencode($position_id);
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $api_url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 10);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            $response = curl_exec($ch);
            $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($http_code !== 200) {
                continue;
            }
            
            $data = json_decode($response, true);
            
            if (!$data['success']) {
                continue;
            }
            
            $position = $data['position'];
            
            // Generate link
            $link_data = generateApplicationLink($position['position_id'], 30);
            
            // Prepare requirements
            $requirements = '';
            if (isset($position['requirements'])) {
                if (is_array($position['requirements'])) {
                    $requirements = $position['requirements']['skills'] ?? '';
                    if (!empty($position['requirements']['education'])) {
                        $requirements .= "\n\nEducation: " . $position['requirements']['education'];
                    }
                    if (!empty($position['requirements']['certifications'])) {
                        $requirements .= "\n\nCertifications: " . $position['requirements']['certifications'];
                    }
                } else {
                    $requirements = $position['requirements'];
                }
            }
            
            // Map category to department
            $category = $position['category'] ?? '';
            $department = 'merchandising';
            if (stripos($category, 'store') !== false) $department = 'store';
            if (stripos($category, 'procurement') !== false) $department = 'procurement';
            if (stripos($category, 'admin') !== false) $department = 'admin';
            if (stripos($category, 'management') !== false) $department = 'management';
            
            // Check if api_position_id column exists
            $checkColumn = $pdo->query("SHOW COLUMNS FROM job_postings LIKE 'api_position_id'");
            $hasApiColumn = $checkColumn->rowCount() > 0;
            
            if ($hasApiColumn) {
                $sql = "
                    INSERT INTO job_postings (
                        job_code, title, department, employment_type, description,
                        requirements, education_required, experience_required,
                        license_required, slots_available, status, closing_date,
                        published_date, created_by, application_link, link_expiration,
                        link_code, api_position_id, api_synced, last_api_sync, source
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW(), 'api'
                    )
                ";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $position['position_id'],
                    $position['title'],
                    $department,
                    strtolower(str_replace('-', '_', $position['employment_type'] ?? 'full_time')),
                    $position['job_description'] ?? '',
                    $requirements,
                    $position['requirements']['education'] ?? '',
                    $position['requirements']['experience'] ?? '',
                    $position['requirements']['certifications'] ?? '',
                    $position['vacancies'] ?? 1,
                    'published',
                    $position['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
                    date('Y-m-d'),
                    $_SESSION['user_id'],
                    $link_data['application_link'],
                    $link_data['link_expiration'],
                    $link_data['link_code'],
                    $position['position_id']
                ]);
            } else {
                $sql = "
                    INSERT INTO job_postings (
                        job_code, title, department, employment_type, description,
                        requirements, education_required, experience_required,
                        license_required, slots_available, status, closing_date,
                        published_date, created_by, application_link, link_expiration,
                        link_code
                    ) VALUES (
                        ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
                    )
                ";
                
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    $position['position_id'],
                    $position['title'],
                    $department,
                    strtolower(str_replace('-', '_', $position['employment_type'] ?? 'full_time')),
                    $position['job_description'] ?? '',
                    $requirements,
                    $position['requirements']['education'] ?? '',
                    $position['requirements']['experience'] ?? '',
                    $position['requirements']['certifications'] ?? '',
                    $position['vacancies'] ?? 1,
                    'published',
                    $position['deadline'] ?? date('Y-m-d', strtotime('+30 days')),
                    date('Y-m-d'),
                    $_SESSION['user_id'],
                    $link_data['application_link'],
                    $link_data['link_expiration'],
                    $link_data['link_code']
                ]);
            }
            
            $imported++;
            $imported_titles[] = $position['title'];
        }
        
        $pdo->commit();
        
        logActivity($pdo, $_SESSION['user_id'], 'bulk_import_jobs', 
            "Imported {$imported} jobs from API, {$skipped} skipped");
        
        // Create notification for bulk import
        if ($imported > 0) {
            $title = $imported . " New Job" . ($imported > 1 ? "s" : "") . " Imported";
            $message_text = "Imported " . $imported . " job" . ($imported > 1 ? "s" : "") . " from API";
            if (!empty($imported_titles)) {
                $message_text .= ": " . implode(', ', array_slice($imported_titles, 0, 3));
                if (count($imported_titles) > 3) {
                    $message_text .= " and " . (count($imported_titles) - 3) . " more";
                }
            }
            
            notifyAllAdmins(
                $pdo,
                $title,
                $message_text,
                'success',
                'recruitment',
                '?page=recruitment&subpage=job-posting'
            );
        }
        
        $message = "Successfully imported {$imported} job postings. {$skipped} were already imported. Links have been generated for all.";
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

// Fetch from API for import list
$api_positions = [];
try {
    $api_url = API_URL . '?action=get_vacant_positions';
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $api_url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($http_code === 200) {
        $data = json_decode($response, true);
        if ($data['success']) {
            $api_positions = $data['positions'];
        }
    }
} catch (Exception $e) {
    // Silently fail
}

// Get existing job codes to filter out already imported
$existing_job_codes = [];
if (!empty($api_positions)) {
    $codes = array_column($api_positions, 'position_id');
    $placeholders = implode(',', array_fill(0, count($codes), '?'));
    $stmt = $pdo->prepare("SELECT job_code FROM job_postings WHERE job_code IN ($placeholders)");
    $stmt->execute($codes);
    $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);
    $existing_job_codes = $existing;
}

// Get all job postings
$stmt = $pdo->query("
    SELECT jp.*, u.full_name as created_by_name,
           (SELECT COUNT(*) FROM job_applications WHERE job_posting_id = jp.id) as applications_count
    FROM job_postings jp
    LEFT JOIN users u ON jp.created_by = u.id
    ORDER BY jp.created_at DESC
");
$job_postings = $stmt->fetchAll();

// Get department colors
$dept_colors = [
    'merchandising' => '#0e4c92',
    'store' => '#1a5da0',
    'procurement' => '#2a6eb0',
    'admin' => '#3a7fc0',
    'management' => '#4a90d0'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Job Posting Management | Recruitment Operations</title>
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
        
        @keyframes fadeOut {
            from { opacity: 1; }
            to { opacity: 0; }
        }
        
        @keyframes slideDown {
            from { transform: translateY(-100%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        
        @keyframes modalPop {
            from { transform: scale(0.9); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        .animate-fadeIn { animation: fadeIn 0.3s ease; }
        .delay-200 { animation-delay: 0.2s; }
        .delay-300 { animation-delay: 0.3s; }
        .delay-400 { animation-delay: 0.4s; }
        .delay-500 { animation-delay: 0.5s; }
        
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
        
        .shimmer {
            position: absolute; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.1), transparent);
            animation: shimmer 2s infinite;
        }
        @keyframes shimmer { 0% { transform: translateX(-100%); } 100% { transform: translateX(100%); } }
        .hover-shimmer:hover .shimmer { animation-play-state: running; }
        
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
        
        /* Modal styles */
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            backdrop-filter: blur(8px);
            z-index: 1000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .modal.active {
            display: flex;
        }
        
        .modal-content {
            position: relative;
            animation: modalPop 0.3s ease;
        }
        
        .modal-close {
            position: absolute;
            top: 20px;
            right: 20px;
            width: 36px;
            height: 36px;
            background: rgba(255, 255, 255, 0.1);
            border: none;
            border-radius: 10px;
            color: white;
            cursor: pointer;
            transition: all 0.3s;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .modal-close:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: rotate(90deg);
        }
        
        /* Table action buttons */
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
        
        /* API Card hover effect */
        .api-card {
            transition: all 0.3s ease;
        }
        
        .api-card:hover:not([style*="opacity: 0.5"]) {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.3);
        }
        
        /* Custom scrollbar */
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
                        <h1 class="text-2xl font-bold tracking-tight">Job Posting Management</h1>
                        <span class="text-sm bg-white/10 text-white px-3 py-1 rounded-full border border-white/20">Recruitment</span>
                    </div>
                    
                    <div class="flex items-center gap-4">
                        <!-- Notifications -->
                        <div class="relative">
                            <button class="relative p-2 rounded-lg hover:bg-white/10 transition-all" onclick="toggleNotifications()">
                                <i class="fas fa-bell text-xl"></i>
                                <span class="absolute -top-1 -right-1 notification-dot"></span>
                            </button>
                            <!-- Notifications Dropdown -->
                            <div class="absolute right-0 mt-2 w-80 bg-black/95 backdrop-blur-lg border border-white/10 rounded-xl shadow-2xl hidden" id="notificationsDropdown">
                                <div class="p-4 border-b border-white/10">
                                    <div class="font-bold text-lg">Notifications</div>
                                    <div class="text-sm text-white/60">Recent updates</div>
                                </div>
                                <div class="max-h-80 overflow-y-auto">
                                    <?php
                                    // Fetch recent notifications for this user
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
                            
                            <button onclick="showCreateModal()" class="px-4 py-2 bg-white text-black rounded-full font-semibold hover:bg-transparent hover:text-white border-2 border-white transition-all hover:-translate-y-1 hover:shadow-[0_10px_30px_rgba(255,255,255,0.2)]">
                                <i class="fas fa-plus mr-2"></i> New Job
                            </button>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto p-4 md:p-6 bg-gradient-to-b from-black to-[#0a0a0a]">
                <!-- Messages -->
                <?php if ($message): ?>
                <div class="fixed top-20 right-4 z-50 animate-fadeIn">
                    <div class="bg-green-500/20 border border-green-500/30 text-green-400 px-6 py-4 rounded-2xl backdrop-blur-lg flex items-center gap-3">
                        <i class="fas fa-check-circle text-xl"></i>
                        <span><?php echo $message; ?></span>
                    </div>
                </div>
                <?php endif; ?>

                <?php if ($error): ?>
                <div class="fixed top-20 right-4 z-50 animate-fadeIn">
                    <div class="bg-red-500/20 border border-red-500/30 text-red-400 px-6 py-4 rounded-2xl backdrop-blur-lg flex items-center gap-3">
                        <i class="fas fa-exclamation-circle text-xl"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Welcome Banner -->
                <div class="dashboard-card p-6 mb-6 relative overflow-hidden hover-shimmer animate-fadeInUp">
                    <div class="shimmer"></div>
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
                        <div>
                            <h2 class="text-2xl font-bold mb-2 tracking-tight">
                                <span class="gradient-text">Job Posting Management</span>
                            </h2>
                            <p class="text-white/70">Create and manage job vacancies - Links are automatically generated for all jobs</p>
                        </div>
                        <div class="flex items-center gap-4">
                            <div class="text-right">
                                <div class="text-sm text-white/60">Current Date & Time</div>
                                <div class="text-xl font-semibold" id="currentDateTime">Loading...</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-briefcase text-xl"></i>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Stats Cards -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
                    <!-- Active Jobs -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-200">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Active Jobs</div>
                                <div class="text-3xl font-bold mt-1"><?php echo count(array_filter($job_postings, fn($j) => $j['status'] == 'published')); ?></div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-br from-blue-600/20 to-blue-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-briefcase text-2xl text-blue-400"></i>
                            </div>
                        </div>
                        <div class="text-sm text-white/60">Total job openings</div>
                    </div>
                    
                    <!-- Total Applications -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-300">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Total Applications</div>
                                <div class="text-3xl font-bold mt-1"><?php echo array_sum(array_column($job_postings, 'applications_count')); ?></div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-br from-green-600/20 to-green-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-users text-2xl text-green-400"></i>
                            </div>
                        </div>
                        <div class="text-sm text-white/60">Across all positions</div>
                    </div>
                    
                    <!-- Expiring Soon -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-400">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Expiring Soon</div>
                                <div class="text-3xl font-bold mt-1"><?php 
                                    echo count(array_filter($job_postings, fn($j) => 
                                        $j['status'] == 'published' && 
                                        strtotime($j['closing_date']) <= strtotime('+7 days')
                                    ));
                                ?></div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-br from-yellow-600/20 to-yellow-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-clock text-2xl text-yellow-400"></i>
                            </div>
                        </div>
                        <div class="text-sm text-white/60">Closing within 7 days</div>
                    </div>
                    
                    <!-- API Available -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-500">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">API Available</div>
                                <div class="text-3xl font-bold mt-1"><?php echo count($api_positions); ?></div>
                            </div>
                            <div class="w-12 h-12 bg-gradient-to-br from-purple-600/20 to-purple-400/20 rounded-xl flex items-center justify-center border border-white/10">
                                <i class="fas fa-cloud-download-alt text-2xl text-purple-400"></i>
                            </div>
                        </div>
                        <div class="text-sm text-white/60">Positions ready to import</div>
                    </div>
                </div>
                
                <!-- Job Postings List -->
                <div class="dashboard-card p-6 animate-fadeInUp">
                    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 mb-6">
                        <h3 class="text-lg font-semibold flex items-center gap-2">
                            <i class="fas fa-list text-blue-400"></i>
                            All Job Postings
                        </h3>
                        
                        <div class="flex flex-wrap gap-3">
                            <div class="relative">
                                <i class="fas fa-search absolute left-3 top-1/2 transform -translate-y-1/2 text-white/40"></i>
                                <input type="text" id="searchJobs" placeholder="Search jobs..." 
                                       class="bg-white/5 border border-white/10 rounded-xl px-10 py-2 text-sm focus:outline-none focus:border-white/30 transition-all w-full md:w-64">
                            </div>
                            <select id="filterStatus" onchange="filterJobs()" 
                                    class="bg-white/5 border border-white/10 rounded-xl px-4 py-2 text-sm focus:outline-none focus:border-white/30 transition-all">
                                <option value="">All Status</option>
                                <option value="published">Published</option>
                                <option value="draft">Draft</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                    </div>
                    
                    <?php if (empty($job_postings)): ?>
                    <div class="text-center py-16">
                        <div class="w-24 h-24 bg-white/5 rounded-full flex items-center justify-center mx-auto mb-4">
                            <i class="fas fa-briefcase text-4xl text-white/20"></i>
                        </div>
                        <h3 class="text-xl font-semibold mb-2">No Job Postings Yet</h3>
                        <p class="text-white/60">Click the "Create New Job" button to get started.</p>
                    </div>
                    <?php else: ?>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead>
                                <tr class="border-b border-white/10">
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Job Details</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Department</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Slots</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Applications</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Status</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Closing Date</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Application Link</th>
                                    <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($job_postings as $job): ?>
                                <tr class="job-row border-b border-white/5 hover:bg-white/5 transition-colors" data-status="<?php echo $job['status']; ?>">
                                    <td class="py-3 px-4">
                                        <div>
                                            <div class="font-medium"><?php echo htmlspecialchars($job['job_code']); ?></div>
                                            <div class="text-sm text-white/60"><?php echo htmlspecialchars($job['title']); ?></div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <span class="px-3 py-1 rounded-full text-xs font-medium" style="background: <?php echo ($dept_colors[$job['department']] ?? '#0e4c92'); ?>20; color: <?php echo ($dept_colors[$job['department']] ?? '#0e4c92'); ?>;">
                                            <?php echo ucfirst($job['department']); ?>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 font-medium"><?php echo $job['slots_available']; ?></td>
                                    <td class="py-3 px-4">
                                        <span class="px-3 py-1 rounded-full text-xs font-medium bg-green-500/20 text-green-400">
                                            <?php echo $job['applications_count'] ?? 0; ?> applications
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <?php
                                        $status_colors = [
                                            'draft' => '#7f8c8d',
                                            'published' => '#27ae60',
                                            'closed' => '#e74c3c',
                                            'cancelled' => '#95a5a6'
                                        ];
                                        $color = $status_colors[$job['status']] ?? '#7f8c8d';
                                        ?>
                                        <span class="px-3 py-1 rounded-full text-xs font-medium" style="background: <?php echo $color; ?>20; color: <?php echo $color; ?>;">
                                            <?php echo ucfirst($job['status']); ?>
                                        </span>
                                    </td>
                                    <td class="py-3 px-4">
                                        <?php 
                                        $days_left = ceil((strtotime($job['closing_date']) - time()) / (60 * 60 * 24));
                                        $expiring_class = $days_left <= 7 ? 'text-red-400' : 'text-white';
                                        ?>
                                        <div class="<?php echo $expiring_class; ?>">
                                            <?php echo date('M d, Y', strtotime($job['closing_date'])); ?>
                                            <?php if ($days_left > 0 && $job['status'] == 'published'): ?>
                                            <br><small class="text-white/40"><?php echo $days_left; ?> days left</small>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <?php if ($job['application_link']): ?>
                                        <div class="flex items-center gap-2">
                                            <div class="bg-white/5 rounded-lg px-3 py-1 text-xs truncate max-w-[150px]">
                                                Link available
                                            </div>
                                            <button class="table-action" onclick="copyLink('<?php echo $job['application_link']; ?>')" title="Copy Link">
                                                <i class="fas fa-copy"></i>
                                            </button>
                                            <a href="<?php echo htmlspecialchars($job['application_link']); ?>" target="_blank" class="table-action" title="Open Link">
                                                <i class="fas fa-external-link-alt"></i>
                                            </a>
                                        </div>
                                        <small class="text-white/40 text-xs">
                                            Expires: <?php echo date('M d, Y', strtotime($job['link_expiration'])); ?>
                                        </small>
                                        <?php else: ?>
                                        <span class="text-white/40">No link</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="flex gap-2">
                                            <button class="table-action" onclick="viewJobDetails(<?php echo htmlspecialchars(json_encode($job)); ?>)" title="View Details">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <?php if ($job['application_link']): ?>
                                            <button class="table-action" onclick="shareJob('<?php echo $job['application_link']; ?>', '<?php echo addslashes($job['title']); ?>')" title="Share">
                                                <i class="fas fa-share-alt"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php endif; ?>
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
                            <span class="hidden md:inline"><?php echo count(array_filter($job_postings, fn($j) => $j['status'] == 'published')); ?> Open Jobs • <?php echo array_sum(array_column($job_postings, 'applications_count')); ?> Applicants</span>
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

    <!-- Create Job Modal -->
    <div class="modal" id="createJobModal">
        <div class="modal-content dashboard-card max-w-4xl max-h-[90vh] overflow-y-auto">
            <button class="modal-close" onclick="hideCreateModal()">
                <i class="fas fa-times"></i>
            </button>
            
            <div class="text-center mb-8">
                <div class="w-20 h-20 bg-gradient-to-br from-green-600 to-green-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-plus-circle text-3xl text-white"></i>
                </div>
                <h2 class="text-2xl font-bold mb-2">Create New Job Posting</h2>
                <p class="text-white/60">Fill in the details below. Application link will be generated automatically.</p>
            </div>
            
            <!-- Import from API Dropdown -->
            <?php if (!empty($api_positions)): ?>
            <div class="bg-white/5 border-2 border-dashed border-blue-500/30 rounded-2xl p-6 mb-6">
                <label class="block text-sm font-medium mb-3">
                    <i class="fas fa-cloud-download-alt text-blue-400 mr-2"></i>
                    Quick Fill from API
                </label>
                <select id="apiPositionSelect" onchange="fillFromApi()" class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all cursor-pointer">
                    <option value="">-- Select a position to auto-fill the form --</option>
                    <?php 
                    $counter = 0;
                    foreach ($api_positions as $position): 
                        $is_imported = in_array($position['position_id'], $existing_job_codes);
                        if (!$is_imported):
                            $counter++;
                    ?>
                    <option value="<?php echo $counter - 1; ?>" data-position='<?php echo htmlspecialchars(json_encode($position)); ?>'>
                        <?php echo htmlspecialchars($position['position_id'] . ' - ' . $position['title'] . ' (' . ($position['category'] ?? 'N/A') . ')'); ?>
                    </option>
                    <?php 
                        endif;
                    endforeach; 
                    ?>
                </select>
                <p class="text-xs text-white/40 mt-2">
                    <i class="fas fa-info-circle"></i> Select a position to automatically fill all fields below
                </p>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="?page=recruitment&subpage=job-posting" id="createJobForm">
                <!-- Basic Information -->
                <div class="bg-white/5 rounded-2xl p-6 mb-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-info-circle text-blue-400"></i>
                        Basic Information
                    </h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Job Code *</label>
                            <input type="text" name="job_code" id="job_code" required 
                                   value="<?php echo 'MERCH-' . date('Y') . '-' . str_pad(rand(1, 999), 3, '0', STR_PAD_LEFT); ?>"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Job Title *</label>
                            <input type="text" name="title" id="title" required placeholder="e.g., Store Manager"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Department *</label>
                            <select name="department" id="department" required class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                                <option value="">Select Department</option>
                                <option value="merchandising">Merchandising</option>
                                <option value="store">Store</option>
                                <option value="procurement">Procurement</option>
                                <option value="admin">Admin</option>
                                <option value="management">Management</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Employment Type *</label>
                            <select name="employment_type" id="employment_type" required class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                                <option value="full_time">Full Time</option>
                                <option value="part_time">Part Time</option>
                                <option value="contract">Contract</option>
                                <option value="probationary">Probationary</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- Requirements -->
                <div class="bg-white/5 rounded-2xl p-6 mb-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-clipboard-list text-blue-400"></i>
                        Requirements & Details
                    </h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Experience Required</label>
                            <input type="text" name="experience_required" id="experience_required" placeholder="e.g., 2+ years"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Education Required</label>
                            <input type="text" name="education_required" id="education_required" placeholder="e.g., Bachelor's Degree"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-white/80 mb-2">License/Certifications Required</label>
                        <input type="text" name="license_required" id="license_required" placeholder="e.g., Merchandising Certification"
                               class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Salary Min (PHP)</label>
                            <input type="number" name="salary_min" id="salary_min" step="0.01" placeholder="0.00"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Salary Max (PHP)</label>
                            <input type="number" name="salary_max" id="salary_max" step="0.01" placeholder="0.00"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-white/80 mb-2">Location</label>
                        <input type="text" name="location" id="location" placeholder="e.g., SM Mall of Asia"
                               class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                    </div>
                </div>
                
                <!-- Descriptions -->
                <div class="bg-white/5 rounded-2xl p-6 mb-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-align-left text-blue-400"></i>
                        Descriptions
                    </h3>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-white/80 mb-2">Job Description</label>
                        <textarea name="description" id="description" rows="3" placeholder="Describe the job responsibilities and overview..."
                                  class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all"></textarea>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-white/80 mb-2">Requirements</label>
                        <textarea name="requirements" id="requirements" rows="3" placeholder="List all requirements..."
                                  class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all"></textarea>
                    </div>
                    
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-white/80 mb-2">Responsibilities</label>
                        <textarea name="responsibilities" id="responsibilities" rows="3" placeholder="List key responsibilities..."
                                  class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all"></textarea>
                    </div>
                </div>
                
                <!-- Dates & Settings -->
                <div class="bg-white/5 rounded-2xl p-6 mb-6">
                    <h3 class="text-lg font-semibold mb-4 flex items-center gap-2">
                        <i class="fas fa-calendar-alt text-blue-400"></i>
                        Dates & Settings
                    </h3>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Slots Available *</label>
                            <input type="number" name="slots_available" id="slots_available" required min="1" value="1"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Published Date</label>
                            <input type="date" name="published_date" id="published_date" value="<?php echo date('Y-m-d'); ?>"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                    </div>
                    
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Closing Date *</label>
                            <input type="date" name="closing_date" id="closing_date" required value="<?php echo date('Y-m-d', strtotime('+30 days')); ?>"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-white/80 mb-2">Link Expiration (Days) *</label>
                            <input type="number" name="link_expiration_days" id="link_expiration_days" required min="1" max="365" value="30"
                                   class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                        </div>
                    </div>
                    
                    <div>
                        <label class="block text-sm font-medium text-white/80 mb-2">Status</label>
                        <select name="status" class="w-full bg-black/50 border border-white/10 rounded-xl px-4 py-3 focus:outline-none focus:border-blue-500/50 transition-all">
                            <option value="draft">Draft</option>
                            <option value="published" selected>Published</option>
                        </select>
                    </div>
                </div>
                
                <div class="flex gap-3">
                    <button type="button" onclick="hideCreateModal()" class="flex-1 px-6 py-3 border border-white/20 rounded-xl font-semibold hover:bg-white/5 transition-all">
                        Cancel
                    </button>
                    <button type="submit" name="create_job" class="flex-1 px-6 py-3 bg-gradient-to-r from-green-600 to-green-500 text-white rounded-xl font-semibold hover:scale-105 transition-all duration-300 flex items-center justify-center gap-2">
                        <i class="fas fa-save"></i>
                        Create Job Posting
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Import API Modal -->
    <div class="modal" id="importApiModal">
        <div class="modal-content dashboard-card max-w-4xl max-h-[90vh] overflow-y-auto">
            <button class="modal-close" onclick="hideImportModal()">
                <i class="fas fa-times"></i>
            </button>
            
            <div class="text-center mb-8">
                <div class="w-20 h-20 bg-gradient-to-br from-purple-600 to-purple-500 rounded-2xl flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-cloud-download-alt text-3xl text-white"></i>
                </div>
                <h2 class="text-2xl font-bold mb-2">Bulk Import from API</h2>
                <p class="text-white/60">Select positions to import. Links will be generated automatically for each.</p>
            </div>
            
            <form method="POST" id="bulkImportForm">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 max-h-[400px] overflow-y-auto p-2">
                    <?php foreach ($api_positions as $position): 
                        $is_imported = in_array($position['position_id'], $existing_job_codes);
                    ?>
                    <div class="api-card bg-white/5 border-2 <?php echo $is_imported ? 'border-red-500/30 opacity-50' : 'border-white/10 hover:border-blue-500/50'; ?> rounded-xl p-4 cursor-pointer transition-all" 
                         onclick="<?php echo !$is_imported ? "toggleCheckbox('{$position['position_id']}')" : ''; ?>"
                         id="card-<?php echo $position['position_id']; ?>">
                        
                        <div class="flex justify-between items-start mb-3">
                            <div class="flex items-center gap-2">
                                <?php if (!$is_imported): ?>
                                <input type="checkbox" name="selected_positions[]" value="<?php echo $position['position_id']; ?>" 
                                       id="cb-<?php echo $position['position_id']; ?>"
                                       class="api-checkbox w-4 h-4 accent-blue-500" onclick="event.stopPropagation()">
                                <?php endif; ?>
                                <span class="px-3 py-1 rounded-full text-xs font-medium bg-blue-500/20 text-blue-400">
                                    <?php echo htmlspecialchars($position['category'] ?? 'N/A'); ?>
                                </span>
                            </div>
                            <?php if ($is_imported): ?>
                            <span class="px-3 py-1 rounded-full text-xs font-medium bg-green-500/20 text-green-400">
                                <i class="fas fa-check"></i> Imported
                            </span>
                            <?php endif; ?>
                        </div>
                        
                        <h3 class="font-semibold mb-1"><?php echo htmlspecialchars($position['title']); ?></h3>
                        <p class="text-sm text-white/60 mb-2">
                            <i class="fas fa-hashtag"></i> <?php echo htmlspecialchars($position['position_id']); ?>
                        </p>
                        
                        <div class="flex gap-3 text-sm mb-2">
                            <span class="text-white/80">
                                <i class="fas fa-users mr-1"></i> <?php echo $position['vacancies']; ?> slots
                            </span>
                            <span class="text-white/80">
                                <i class="fas fa-clock mr-1"></i> <?php echo ucfirst(str_replace('_', ' ', $position['employment_type'] ?? 'Full Time')); ?>
                            </span>
                        </div>
                        
                        <div class="text-xs text-white/40">
                            <i class="fas fa-calendar-times"></i> Deadline: <?php echo date('M d, Y', strtotime($position['deadline'] ?? '+30 days')); ?>
                        </div>
                        
                        <?php if (!$is_imported): ?>
                        <div class="mt-3 text-xs text-green-400">
                            <i class="fas fa-link"></i> Link will be generated automatically
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                
                <div class="flex flex-wrap justify-end gap-3">
                    <span id="selectedCount" class="px-4 py-2 bg-white/5 rounded-xl text-sm">
                        0 selected
                    </span>
                    <button type="button" onclick="selectAllApi()" class="px-4 py-2 border border-white/20 rounded-xl text-sm hover:bg-white/5 transition-all">
                        <i class="fas fa-check-double"></i> Select All
                    </button>
                    <button type="button" onclick="deselectAllApi()" class="px-4 py-2 border border-white/20 rounded-xl text-sm hover:bg-white/5 transition-all">
                        <i class="fas fa-times"></i> Deselect All
                    </button>
                    <button type="submit" name="bulk_import" class="px-6 py-2 bg-gradient-to-r from-purple-600 to-purple-500 text-white rounded-xl font-semibold hover:scale-105 transition-all duration-300 flex items-center gap-2" onclick="return confirm('Import selected positions? Links will be generated automatically.')">
                        <i class="fas fa-cloud-download-alt"></i>
                        Import Selected
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Job Details Modal -->
    <div class="modal" id="viewJobModal">
        <div class="modal-content dashboard-card max-w-2xl max-h-[90vh] overflow-y-auto">
            <button class="modal-close" onclick="hideViewModal()">
                <i class="fas fa-times"></i>
            </button>
            
            <div id="viewJobContent">
                <!-- Filled by JavaScript -->
            </div>
        </div>
    </div>

    <!-- Share Job Modal -->
    <div class="modal" id="shareJobModal">
        <div class="modal-content dashboard-card max-w-md">
            <button class="modal-close" onclick="hideShareModal()">
                <i class="fas fa-times"></i>
            </button>
            
            <div id="shareJobContent">
                <!-- Filled by JavaScript -->
            </div>
        </div>
    </div>

    <!-- Scroll to Top Button -->
    <button id="scrollTopBtn" onclick="scrollToTop()" class="fixed bottom-4 sm:bottom-8 right-4 sm:right-8 w-10 h-10 sm:w-12 sm:h-12 bg-white text-black rounded-full flex items-center justify-center opacity-0 invisible transition-all hover:-translate-y-1 hover:shadow-[0_10px_30px_rgba(255,255,255,0.3)] z-40">
        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
        </svg>
    </button>
    
    <script>
        // Store API positions data for auto-fill
        const apiPositions = <?php echo json_encode(array_values($api_positions)); ?>;
        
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
        function scrollToTop() { window.scrollTo({ top: 0, behavior: 'smooth' }); }
        
        // Create Modal Functions
        function showCreateModal() {
            document.getElementById('createJobModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function hideCreateModal() {
            document.getElementById('createJobModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Import Modal Functions
        function showImportModal() {
            document.getElementById('importApiModal').classList.add('active');
            document.body.style.overflow = 'hidden';
            updateSelectedCount();
        }

        function hideImportModal() {
            document.getElementById('importApiModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // View Modal Functions
        function viewJobDetails(job) {
            const deptColors = {
                'merchandising': '#0e4c92',
                'store': '#1a5da0',
                'procurement': '#2a6eb0',
                'admin': '#3a7fc0',
                'management': '#4a90d0'
            };
            
            const statusColors = {
                'draft': '#7f8c8d',
                'published': '#27ae60',
                'closed': '#e74c3c',
                'cancelled': '#95a5a6'
            };
            
            const html = `
                <div class="text-center mb-6">
                    <div class="w-16 h-16 bg-gradient-to-br from-blue-600 to-blue-500 rounded-xl flex items-center justify-center mx-auto mb-3">
                        <i class="fas fa-briefcase text-2xl text-white"></i>
                    </div>
                    <h2 class="text-xl font-bold mb-1">${job.job_code}</h2>
                    <p class="text-white/60">${job.title}</p>
                </div>
                
                <div class="flex flex-wrap gap-2 mb-6 justify-center">
                    <span class="px-3 py-1 rounded-full text-xs font-medium" style="background: ${deptColors[job.department] || '#0e4c92'}20; color: ${deptColors[job.department] || '#0e4c92'};">
                        <i class="fas fa-building mr-1"></i>
                        ${job.department.charAt(0).toUpperCase() + job.department.slice(1)}
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-medium" style="background: ${statusColors[job.status]}20; color: ${statusColors[job.status]};">
                        <i class="fas ${job.status == 'published' ? 'fa-check-circle' : (job.status == 'draft' ? 'fa-pen' : 'fa-times-circle')} mr-1"></i>
                        ${job.status.charAt(0).toUpperCase() + job.status.slice(1)}
                    </span>
                    <span class="px-3 py-1 rounded-full text-xs font-medium bg-purple-500/20 text-purple-400">
                        <i class="fas fa-clock mr-1"></i> ${job.employment_type.replace('_', ' ')}
                    </span>
                </div>
                
                <div class="grid grid-cols-2 gap-4 bg-white/5 rounded-xl p-4 mb-6">
                    <div>
                        <p class="text-xs text-white/40 mb-1">Slots Available</p>
                        <p class="text-2xl font-bold">${job.slots_available}</p>
                    </div>
                    <div>
                        <p class="text-xs text-white/40 mb-1">Applications</p>
                        <p class="text-2xl font-bold">${job.applications_count || 0}</p>
                    </div>
                    <div>
                        <p class="text-xs text-white/40 mb-1">Published</p>
                        <p class="text-sm">${job.published_date ? new Date(job.published_date).toLocaleDateString() : 'Not published'}</p>
                    </div>
                    <div>
                        <p class="text-xs text-white/40 mb-1">Closing Date</p>
                        <p class="text-sm">${new Date(job.closing_date).toLocaleDateString()}</p>
                    </div>
                </div>
                
                ${job.location ? `
                <div class="mb-4">
                    <p class="text-sm font-medium text-white/80 mb-2">Location</p>
                    <p class="text-white/60">${job.location}</p>
                </div>
                ` : ''}
                
                ${job.description ? `
                <div class="mb-4">
                    <p class="text-sm font-medium text-white/80 mb-2">Description</p>
                    <p class="text-white/60 whitespace-pre-line">${job.description}</p>
                </div>
                ` : ''}
                
                ${job.requirements ? `
                <div class="mb-4">
                    <p class="text-sm font-medium text-white/80 mb-2">Requirements</p>
                    <p class="text-white/60 whitespace-pre-line">${job.requirements}</p>
                </div>
                ` : ''}
                
                ${job.salary_min || job.salary_max ? `
                <div class="mb-4">
                    <p class="text-sm font-medium text-white/80 mb-2">Salary Range</p>
                    <p class="text-green-400 font-medium">
                        ${job.salary_min ? '₱' + Number(job.salary_min).toLocaleString() : ''} 
                        ${job.salary_min && job.salary_max ? ' - ' : ''} 
                        ${job.salary_max ? '₱' + Number(job.salary_max).toLocaleString() : ''}
                    </p>
                </div>
                ` : ''}
                
                ${job.application_link ? `
                <div class="bg-white/5 rounded-xl p-4 mt-4">
                    <p class="text-sm font-medium text-white/80 mb-3">Application Link</p>
                    <div class="flex gap-2">
                        <input type="text" value="${job.application_link}" id="viewModalLink" 
                               class="flex-1 bg-black/50 border border-white/10 rounded-lg px-3 py-2 text-sm" readonly>
                        <button class="table-action" onclick="copyLink('${job.application_link}')">
                            <i class="fas fa-copy"></i>
                        </button>
                        <a href="${job.application_link}" target="_blank" class="table-action">
                            <i class="fas fa-external-link-alt"></i>
                        </a>
                    </div>
                    <p class="text-xs text-white/40 mt-2">
                        <i class="fas fa-clock"></i> Expires: ${new Date(job.link_expiration).toLocaleDateString()}
                    </p>
                </div>
                ` : ''}
                
                <div class="flex gap-2 mt-6">
                    ${job.application_link ? `
                    <button onclick="shareJob('${job.application_link}', '${job.title.replace(/'/g, "\\'")}')" class="flex-1 px-4 py-2 border border-white/20 rounded-lg hover:bg-white/5 transition-all">
                        <i class="fas fa-share-alt mr-2"></i> Share Job
                    </button>
                    ` : ''}
                </div>
            `;
            
            document.getElementById('viewJobContent').innerHTML = html;
            document.getElementById('viewJobModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function hideViewModal() {
            document.getElementById('viewJobModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Share Modal Functions
        function shareJob(link, title) {
            const html = `
                <div class="text-center mb-6">
                    <div class="w-16 h-16 bg-gradient-to-br from-yellow-600 to-yellow-500 rounded-xl flex items-center justify-center mx-auto mb-3">
                        <i class="fas fa-share-alt text-2xl text-white"></i>
                    </div>
                    <h3 class="text-lg font-semibold">${title}</h3>
                </div>
                
                <div class="bg-white/5 rounded-xl p-4 mb-6">
                    <p class="text-sm text-white/60 mb-3">Application Link:</p>
                    <div class="flex gap-2 mb-3">
                        <input type="text" value="${link}" id="shareModalLink" 
                               class="flex-1 bg-black/50 border border-white/10 rounded-lg px-3 py-2 text-sm" readonly>
                        <button class="table-action" onclick="copyLink('${link}')">
                            <i class="fas fa-copy"></i>
                        </button>
                    </div>
                    <p class="text-xs text-white/40"><i class="fas fa-clock"></i> This link will expire as configured</p>
                </div>
                
                <div class="grid grid-cols-3 gap-3 mb-6">
                    <button onclick="shareVia('facebook', '${link}')" class="flex items-center justify-center gap-2 px-4 py-3 bg-[#1877f2] rounded-lg hover:opacity-90 transition-all">
                        <i class="fab fa-facebook-f"></i>
                    </button>
                    <button onclick="shareVia('twitter', '${link}')" class="flex items-center justify-center gap-2 px-4 py-3 bg-[#1da1f2] rounded-lg hover:opacity-90 transition-all">
                        <i class="fab fa-twitter"></i>
                    </button>
                    <button onclick="shareVia('linkedin', '${link}')" class="flex items-center justify-center gap-2 px-4 py-3 bg-[#0a66c2] rounded-lg hover:opacity-90 transition-all">
                        <i class="fab fa-linkedin-in"></i>
                    </button>
                </div>
                
                <div>
                    <label class="block text-sm font-medium text-white/80 mb-2">Email this link:</label>
                    <div class="flex gap-2">
                        <input type="email" id="shareEmail" placeholder="Enter email address" 
                               class="flex-1 bg-black/50 border border-white/10 rounded-lg px-4 py-3 focus:outline-none focus:border-white/30">
                        <button onclick="shareViaEmail()" class="px-6 py-3 bg-gradient-to-r from-blue-600 to-blue-500 text-white rounded-lg font-semibold hover:scale-105 transition-all">
                            <i class="fas fa-paper-plane"></i>
                        </button>
                    </div>
                </div>
            `;
            
            document.getElementById('shareJobContent').innerHTML = html;
            document.getElementById('shareJobModal').classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function hideShareModal() {
            document.getElementById('shareJobModal').classList.remove('active');
            document.body.style.overflow = '';
        }

        // FILL FROM API
        function fillFromApi() {
            const select = document.getElementById('apiPositionSelect');
            const selectedIndex = select.value;
            
            if (selectedIndex === "") return;
            
            const position = apiPositions[selectedIndex];
            if (!position) return;
            
            console.log('Filling form with:', position);
            
            // Fill basic info
            document.getElementById('job_code').value = position.position_id;
            document.getElementById('title').value = position.title;
            
            // Set slots
            document.getElementById('slots_available').value = position.vacancies || 1;
            
            // Set closing date
            if (position.deadline) {
                document.getElementById('closing_date').value = position.deadline;
            }
            
            // Show loading notification
            showNotification('Fetching full position details...', 'info');
            
            // Fetch full details
            fetch(`https://hsi.qcprotektado.com/merchandising_api.php?action=get_position_details&id=${encodeURIComponent(position.position_id)}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        const details = data.position;
                        
                        document.getElementById('description').value = details.job_description || '';
                        
                        let requirements = '';
                        if (details.requirements) {
                            if (typeof details.requirements === 'object') {
                                if (details.requirements.skills) requirements += details.requirements.skills;
                                if (details.requirements.education) requirements += '\n\nEducation: ' + details.requirements.education;
                                if (details.requirements.certifications) requirements += '\n\nCertifications: ' + details.requirements.certifications;
                                
                                document.getElementById('experience_required').value = details.requirements.experience || '';
                                document.getElementById('education_required').value = details.requirements.education || '';
                                document.getElementById('license_required').value = details.requirements.certifications || '';
                            } else {
                                requirements = details.requirements;
                            }
                        }
                        document.getElementById('requirements').value = requirements;
                        
                        if (details.salary_range) {
                            const salaryMatch = details.salary_range.match(/(\d+)/g);
                            if (salaryMatch && salaryMatch.length >= 2) {
                                document.getElementById('salary_min').value = salaryMatch[0];
                                document.getElementById('salary_max').value = salaryMatch[1];
                            }
                        }
                        
                        if (details.store_location) {
                            document.getElementById('location').value = details.store_location;
                        }
                        
                        showNotification('Form auto-filled successfully!', 'success');
                    }
                })
                .catch(error => {
                    console.error('Error fetching details:', error);
                    showNotification('Auto-filled basic info. Full details could not be loaded.', 'warning');
                });
        }

        // Import modal functions
        function toggleCheckbox(positionId) {
            const checkbox = document.getElementById('cb-' + positionId);
            if (checkbox) {
                checkbox.checked = !checkbox.checked;
                
                const card = document.getElementById('card-' + positionId);
                if (card) {
                    if (checkbox.checked) {
                        card.style.borderColor = '#27ae60';
                        card.style.backgroundColor = 'rgba(39, 174, 96, 0.1)';
                    } else {
                        card.style.borderColor = 'rgba(255, 255, 255, 0.1)';
                        card.style.backgroundColor = 'rgba(255, 255, 255, 0.05)';
                    }
                }
            }
            updateSelectedCount();
        }

        function selectAllApi() {
            const checkboxes = document.querySelectorAll('.api-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = true;
                const card = document.getElementById('card-' + cb.value);
                if (card) {
                    card.style.borderColor = '#27ae60';
                    card.style.backgroundColor = 'rgba(39, 174, 96, 0.1)';
                }
            });
            updateSelectedCount();
        }

        function deselectAllApi() {
            const checkboxes = document.querySelectorAll('.api-checkbox');
            checkboxes.forEach(cb => {
                cb.checked = false;
                const card = document.getElementById('card-' + cb.value);
                if (card) {
                    card.style.borderColor = 'rgba(255, 255, 255, 0.1)';
                    card.style.backgroundColor = 'rgba(255, 255, 255, 0.05)';
                }
            });
            updateSelectedCount();
        }

        function updateSelectedCount() {
            const count = document.querySelectorAll('.api-checkbox:checked').length;
            document.getElementById('selectedCount').textContent = count + ' selected';
        }

        // Utility Functions
        function copyLink(link) {
            navigator.clipboard.writeText(link).then(() => {
                showNotification('Link copied to clipboard!', 'success');
            }).catch(() => {
                // Fallback
                const textarea = document.createElement('textarea');
                textarea.value = link;
                document.body.appendChild(textarea);
                textarea.select();
                document.execCommand('copy');
                document.body.removeChild(textarea);
                showNotification('Link copied to clipboard!', 'success');
            });
        }

        function showNotification(message, type = 'success') {
            const notification = document.createElement('div');
            notification.className = `fixed top-20 right-4 z-50 animate-fadeIn`;
            
            const bgColor = type === 'success' ? 'bg-green-500/20 border-green-500/30 text-green-400' : 
                            type === 'error' ? 'bg-red-500/20 border-red-500/30 text-red-400' : 
                            'bg-blue-500/20 border-blue-500/30 text-blue-400';
            
            notification.innerHTML = `
                <div class="${bgColor} border rounded-2xl backdrop-blur-lg px-6 py-4 flex items-center gap-3">
                    <i class="fas fa-${type == 'success' ? 'check-circle' : (type == 'error' ? 'exclamation-circle' : 'info-circle')} text-xl"></i>
                    <span>${message}</span>
                </div>
            `;
            
            document.body.appendChild(notification);
            
            setTimeout(() => {
                notification.style.animation = 'fadeOut 0.3s ease';
                setTimeout(() => notification.remove(), 300);
            }, 3000);
        }

        function shareVia(platform, link) {
            let url = '';
            switch(platform) {
                case 'facebook':
                    url = `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(link)}`;
                    break;
                case 'twitter':
                    url = `https://twitter.com/intent/tweet?url=${encodeURIComponent(link)}`;
                    break;
                case 'linkedin':
                    url = `https://www.linkedin.com/sharing/share-offsite/?url=${encodeURIComponent(link)}`;
                    break;
            }
            window.open(url, '_blank', 'width=600,height=400');
        }

        function shareViaEmail() {
            const email = document.getElementById('shareEmail').value;
            if (email) {
                window.location.href = `mailto:${email}?subject=Job%20Opportunity&body=Check%20out%20this%20job%20opportunity:%20${encodeURIComponent(document.getElementById('shareModalLink').value)}`;
            }
        }

        // Filter and Search
        function filterJobs() {
            const status = document.getElementById('filterStatus').value;
            const search = document.getElementById('searchJobs').value.toLowerCase();
            const rows = document.querySelectorAll('.job-row');
            
            rows.forEach(row => {
                const rowStatus = row.dataset.status;
                const text = row.textContent.toLowerCase();
                const matchesStatus = !status || rowStatus === status;
                const matchesSearch = !search || text.includes(search);
                
                row.style.display = matchesStatus && matchesSearch ? '' : 'none';
            });
        }

        document.getElementById('searchJobs').addEventListener('keyup', filterJobs);

        // Close modals on escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                hideCreateModal();
                hideImportModal();
                hideViewModal();
                hideShareModal();
            }
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            const createModal = document.getElementById('createJobModal');
            const importModal = document.getElementById('importApiModal');
            const viewModal = document.getElementById('viewJobModal');
            const shareModal = document.getElementById('shareJobModal');
            
            if (event.target == createModal) hideCreateModal();
            if (event.target == importModal) hideImportModal();
            if (event.target == viewModal) hideViewModal();
            if (event.target == shareModal) hideShareModal();
        }
        
        // dummy function for sidebar toggle
        function toggleSidebar() {
            // Implement your sidebar toggle logic here
            // For now, just log to console
            console.log('Sidebar toggle clicked');
        }
    </script>
</body>
</html>