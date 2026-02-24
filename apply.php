<?php
// apply.php - Public application form with multi-step wizard
require_once 'config/database.php';

// Create database connection
$database = new Database();
$pdo = $database->connect();

$code = isset($_GET['code']) ? $_GET['code'] : '';
$message = '';
$error = '';

// Get job posting from link code
$job = null;
if ($code) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM job_postings 
            WHERE link_code = ? AND status = 'published' 
            AND link_expiration > NOW()
        ");
        $stmt->execute([$code]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_application'])) {
    try {
        $job_id = $_POST['job_id'];
        
        // Validate required fields
        $required = ['first_name', 'last_name', 'email', 'phone', 'birth_date', 'gender', 'address', 'city', 'province'];
        foreach ($required as $field) {
            if (empty($_POST[$field])) {
                throw new Exception("All required fields must be filled out");
            }
        }
        
        // Validate resume upload
        if (!isset($_FILES['resume']) || $_FILES['resume']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception("Resume/CV is required");
        }
        
        // Generate application number
        $application_number = 'APP-' . date('Y') . date('m') . '-' . strtoupper(substr(uniqid(), -6));
        
        // Handle file uploads
        $upload_dir = 'uploads/applications/';
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        // Create applicant folder
        $applicant_folder = $upload_dir . $application_number . '/';
        if (!file_exists($applicant_folder)) {
            mkdir($applicant_folder, 0777, true);
        }
        
        $resume_path = '';
        if (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($_FILES['resume']['name'], PATHINFO_EXTENSION);
            $filename = 'resume.' . $ext;
            $destination = $applicant_folder . $filename;
            
            if (move_uploaded_file($_FILES['resume']['tmp_name'], $destination)) {
                $resume_path = 'uploads/applications/' . $application_number . '/' . $filename;
            }
        }
        
        $cover_letter_path = '';
        if (isset($_FILES['cover_letter']) && $_FILES['cover_letter']['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($_FILES['cover_letter']['name'], PATHINFO_EXTENSION);
            $filename = 'cover_letter.' . $ext;
            $destination = $applicant_folder . $filename;
            
            if (move_uploaded_file($_FILES['cover_letter']['tmp_name'], $destination)) {
                $cover_letter_path = 'uploads/applications/' . $application_number . '/' . $filename;
            }
        }
        
        $photo_path = '';
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $ext = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $filename = 'photo.' . $ext;
            $destination = $applicant_folder . $filename;
            
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $destination)) {
                $photo_path = 'uploads/applications/' . $application_number . '/' . $filename;
            }
        }
        
        // Prepare work experience as JSON
        $work_experience = [];
        if (isset($_POST['company']) && is_array($_POST['company'])) {
            for ($i = 0; $i < count($_POST['company']); $i++) {
                if (!empty($_POST['company'][$i])) {
                    $work_experience[] = [
                        'company' => $_POST['company'][$i],
                        'position' => $_POST['position'][$i] ?? '',
                        'from_year' => $_POST['from_year'][$i] ?? '',
                        'to_year' => $_POST['to_year'][$i] ?? '',
                        'responsibilities' => $_POST['responsibilities'][$i] ?? ''
                    ];
                }
            }
        }
        
        // Prepare references as JSON
        $references = [];
        if (isset($_POST['ref_name']) && is_array($_POST['ref_name'])) {
            for ($i = 0; $i < count($_POST['ref_name']); $i++) {
                if (!empty($_POST['ref_name'][$i])) {
                    $references[] = [
                        'name' => $_POST['ref_name'][$i],
                        'position' => $_POST['ref_position'][$i] ?? '',
                        'company' => $_POST['ref_company'][$i] ?? '',
                        'contact' => $_POST['ref_contact'][$i] ?? '',
                        'relationship' => $_POST['ref_relationship'][$i] ?? ''
                    ];
                }
            }
        }
        
        // Insert into database
        $sql = "INSERT INTO job_applications (
            application_number, 
            job_posting_id, 
            first_name, 
            last_name, 
            email, 
            phone, 
            birth_date, 
            gender, 
            address, 
            city, 
            province, 
            postal_code,
            elementary_school, 
            elementary_year,
            high_school, 
            high_school_year,
            senior_high, 
            senior_high_strand, 
            senior_high_year,
            college, 
            college_course, 
            college_year,
            vocational, 
            vocational_course, 
            vocational_year,
            work_experience, 
            skills, 
            certifications, 
            references_info,
            resume_path, 
            cover_letter_path, 
            photo_path,
            ip_address, 
            user_agent,
            applied_at
        ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )";
        
        $stmt = $pdo->prepare($sql);
        
        $params = [
            $application_number,
            $job_id,
            $_POST['first_name'],
            $_POST['last_name'],
            $_POST['email'],
            $_POST['phone'],
            $_POST['birth_date'],
            $_POST['gender'],
            $_POST['address'],
            $_POST['city'],
            $_POST['province'],
            $_POST['postal_code'] ?? null,
            $_POST['elementary_school'] ?? null,
            $_POST['elementary_year'] ?? null,
            $_POST['high_school'] ?? null,
            $_POST['high_school_year'] ?? null,
            $_POST['senior_high'] ?? null,
            $_POST['senior_high_strand'] ?? null,
            $_POST['senior_high_year'] ?? null,
            $_POST['college'] ?? null,
            $_POST['college_course'] ?? null,
            $_POST['college_year'] ?? null,
            $_POST['vocational'] ?? null,
            $_POST['vocational_course'] ?? null,
            $_POST['vocational_year'] ?? null,
            !empty($work_experience) ? json_encode($work_experience) : null,
            $_POST['skills'] ?? null,
            $_POST['certifications'] ?? null,
            !empty($references) ? json_encode($references) : null,
            $resume_path,
            $cover_letter_path,
            $photo_path,
            $_SERVER['REMOTE_ADDR'] ?? null,
            $_SERVER['HTTP_USER_AGENT'] ?? null,
            date('Y-m-d H:i:s')
        ];
        
        $stmt->execute($params);
        
        // Redirect to success page
        header("Location: apply.php?code=$code&success=1&app=" . urlencode($application_number));
        exit;
        
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

// Check for success
if (isset($_GET['success']) && $_GET['success'] == 1 && isset($_GET['app'])) {
    $message = "Application submitted successfully! Your application number is: " . htmlspecialchars($_GET['app']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply for Position | Recruitment Operations</title>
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
        
        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
        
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

        .category-badge {
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 12px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .progress-bar-custom {
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }
        .progress-fill { height: 100%; border-radius: 3px; transition: width 0.5s ease; }
        
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: rgba(255, 255, 255, 0.05); }
        ::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(255, 255, 255, 0.3); }

        /* Form Styles */
        .form-input {
            width: 100%;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            transition: all 0.3s;
        }

        .form-input:focus {
            outline: none;
            border-color: rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.1);
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.1);
        }

        .form-input::placeholder {
            color: rgba(255, 255, 255, 0.3);
        }

        .form-select {
            width: 100%;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            cursor: pointer;
        }

        .form-select option {
            background: #1a1a1a;
            color: white;
        }

        .form-textarea {
            width: 100%;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            color: white;
            min-height: 100px;
            resize: vertical;
        }

        .form-textarea:focus {
            outline: none;
            border-color: rgba(255, 255, 255, 0.3);
            background: rgba(255, 255, 255, 0.1);
        }

        .btn-primary {
            padding: 14px 28px;
            background: white;
            color: black;
            border-radius: 9999px;
            font-weight: 600;
            transition: all 0.3s;
            border: 2px solid white;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary:hover {
            background: transparent;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(255,255,255,0.2);
        }

        .btn-secondary {
            padding: 14px 28px;
            background: transparent;
            color: white;
            border-radius: 9999px;
            font-weight: 600;
            transition: all 0.3s;
            border: 2px solid white;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-secondary:hover {
            background: white;
            color: black;
            transform: translateY(-2px);
        }

        .btn-success {
            padding: 14px 28px;
            background: #10b981;
            color: white;
            border-radius: 9999px;
            font-weight: 600;
            transition: all 0.3s;
            border: 2px solid #10b981;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-success:hover {
            background: transparent;
            color: #10b981;
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(16, 185, 129, 0.3);
        }

        .btn-success:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .btn-secondary:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        /* Alert styles */
        .alert {
            padding: 20px 24px;
            border-radius: 16px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            gap: 16px;
            animation: slideDown 0.3s;
        }

        .alert-success {
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #10b981;
        }

        .alert-danger {
            background: rgba(239, 68, 68, 0.1);
            border: 1px solid rgba(239, 68, 68, 0.3);
            color: #ef4444;
        }

        /* Progress Steps */
        .progress-container {
            margin-bottom: 40px;
            position: relative;
        }

        .progress-steps {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
            position: relative;
            z-index: 2;
        }

        .progress-step {
            flex: 1;
            text-align: center;
            position: relative;
        }

        .step-circle {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.05);
            border: 2px solid rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.5);
            transition: all 0.3s;
            position: relative;
            z-index: 3;
            font-size: 18px;
        }

        .progress-step.active .step-circle {
            border-color: white;
            background: white;
            color: black;
            box-shadow: 0 5px 20px rgba(255, 255, 255, 0.3);
            transform: scale(1.05);
        }

        .progress-step.completed .step-circle {
            border-color: #10b981;
            background: #10b981;
            color: white;
        }

        .step-label {
            font-size: 12px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.5);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .progress-step.active .step-label {
            color: white;
            font-weight: 600;
        }

        .progress-step.completed .step-label {
            color: #10b981;
        }

        .progress-line {
            position: absolute;
            top: 25px;
            left: 0;
            right: 0;
            height: 2px;
            background: rgba(255, 255, 255, 0.1);
            z-index: 1;
        }

        .progress-line-fill {
            height: 100%;
            background: linear-gradient(90deg, white, #10b981);
            transition: width 0.3s;
        }

        /* Form Steps */
        .form-step {
            display: none;
            animation: fadeInUp 0.5s;
        }

        .form-step.active {
            display: block;
        }

        .step-title {
            font-size: 24px;
            font-weight: 600;
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: white;
        }

        .step-title i {
            width: 50px;
            height: 50px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
        }

        /* Form Sections */
        .form-section {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 20px;
            padding: 24px;
            margin-bottom: 24px;
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.08);
        }

        .section-header h3 {
            font-size: 18px;
            font-weight: 600;
            color: white;
        }

        .section-header i {
            color: rgba(255, 255, 255, 0.7);
            font-size: 20px;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-size: 13px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.7);
            margin-bottom: 8px;
        }

        .form-group label .required {
            color: #ef4444;
            margin-left: 3px;
        }

        /* Education Cards */
        .education-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s;
        }

        .education-card:hover {
            border-color: rgba(255, 255, 255, 0.2);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.3);
        }

        .education-card h4 {
            color: white;
            margin-bottom: 15px;
            font-size: 16px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .education-card h4 i {
            color: rgba(255, 255, 255, 0.7);
            font-size: 18px;
        }

        /* Experience Entry */
        .experience-entry {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 20px;
            position: relative;
        }

        .remove-entry {
            position: absolute;
            top: 12px;
            right: 12px;
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
            width: 32px;
            height: 32px;
            border-radius: 8px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .remove-entry:hover {
            background: #ef4444;
            color: white;
        }

        .add-more-btn {
            background: transparent;
            border: 2px dashed rgba(255, 255, 255, 0.2);
            color: white;
            padding: 16px;
            border-radius: 12px;
            width: 100%;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            font-size: 14px;
        }

        .add-more-btn:hover {
            border-color: white;
            background: rgba(255, 255, 255, 0.05);
        }

        /* File Upload */
        .file-upload-area {
            border: 2px dashed rgba(255, 255, 255, 0.2);
            border-radius: 16px;
            padding: 32px;
            text-align: center;
            background: rgba(255, 255, 255, 0.02);
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 15px;
        }

        .file-upload-area:hover {
            border-color: white;
            background: rgba(255, 255, 255, 0.05);
        }

        .file-upload-area i {
            font-size: 48px;
            color: rgba(255, 255, 255, 0.5);
            margin-bottom: 12px;
        }

        .file-upload-area p {
            color: white;
            font-size: 16px;
            font-weight: 500;
            margin-bottom: 5px;
        }

        .file-upload-area small {
            color: rgba(255, 255, 255, 0.4);
            font-size: 12px;
        }

        .file-info {
            display: none;
            background: rgba(16, 185, 129, 0.1);
            border: 1px solid rgba(16, 185, 129, 0.3);
            border-radius: 12px;
            padding: 12px 16px;
            margin-top: 10px;
            align-items: center;
            gap: 10px;
        }

        .file-info.active {
            display: flex;
        }

        .file-info i {
            color: #10b981;
            font-size: 18px;
        }

        .file-info span {
            color: white;
            font-size: 14px;
        }

        /* Navigation Buttons */
        .form-navigation {
            display: flex;
            gap: 16px;
            margin-top: 40px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            body {
                padding: 20px 15px;
            }
            
            .application-form {
                padding: 25px;
            }
            
            .progress-step .step-label {
                display: none;
            }
            
            .step-circle {
                width: 40px;
                height: 40px;
                font-size: 14px;
            }
            
            .progress-line {
                top: 20px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
            }
            
            .form-navigation {
                flex-direction: column;
            }
            
            .btn-primary, .btn-secondary, .btn-success {
                width: 100%;
                justify-content: center;
            }
            
            .job-meta-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body class="bg-black text-white min-h-screen p-4 md:p-8">
    <div class="container max-w-5xl mx-auto">
        <!-- Company Header -->
        <div class="dashboard-card p-6 mb-6 relative overflow-hidden hover-shimmer animate-fadeInUp">
            <div class="shimmer"></div>
            <div class="flex items-center gap-4 relative z-10">
                <div class="w-16 h-16 bg-white/10 rounded-2xl flex items-center justify-center border border-white/20">
                    <i class="fas fa-building text-3xl text-white"></i>
                </div>
                <div>
                    <h1 class="text-2xl font-bold gradient-text">HR 1 Freight Management</h1>
                    <p class="text-white/60 flex items-center gap-4 mt-1">
                        <span><i class="fas fa-users mr-2"></i>Human Resources</span>
                        <span><i class="fas fa-clock mr-2"></i><?php echo date('F j, Y'); ?></span>
                    </p>
                </div>
            </div>
        </div>
        
        <?php if ($message): ?>
        <div class="alert alert-success animate-fadeInUp">
            <i class="fas fa-check-circle text-4xl"></i>
            <div>
                <h3 class="text-xl font-bold mb-2">Application Received!</h3>
                <p class="text-white/80 mb-1"><?php echo $message; ?></p>
                <p class="text-white/60 text-sm">We'll review your application and contact you soon.</p>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
        <div class="alert alert-danger animate-fadeInUp">
            <i class="fas fa-exclamation-circle text-4xl"></i>
            <div>
                <h3 class="text-xl font-bold mb-2">Submission Error</h3>
                <p class="text-white/80"><?php echo htmlspecialchars($error); ?></p>
            </div>
        </div>
        <?php endif; ?>
        
        <?php if (!$job && !$message): ?>
        <div class="dashboard-card p-8 text-center animate-fadeInUp">
            <div class="w-20 h-20 bg-red-500/20 rounded-2xl flex items-center justify-center mx-auto mb-4 border border-red-500/30">
                <i class="fas fa-exclamation-triangle text-3xl text-red-400"></i>
            </div>
            <h2 class="text-2xl font-bold mb-2">Invalid or Expired Link</h2>
            <p class="text-white/60 mb-6">This application link is invalid or has expired. Please contact the HR department for assistance.</p>
            <a href="mailto:hr@freight.com" class="btn-primary inline-flex">
                <i class="fas fa-envelope"></i> Contact HR
            </a>
        </div>
        <?php elseif ($job && !$message): ?>
        
        <!-- Job Overview -->
        <div class="dashboard-card p-6 mb-6 animate-fadeInUp">
            <div class="flex items-center gap-2 text-sm text-white/60 mb-4">
                <span class="category-badge bg-white/10">
                    <i class="fas fa-briefcase"></i> Step 0: Job Overview
                </span>
            </div>
            
            <h1 class="text-3xl font-bold mb-2"><?php echo htmlspecialchars($job['title']); ?></h1>
            <div class="flex items-center gap-2 text-white/60 mb-6">
                <i class="fas fa-hashtag"></i>
                <span><?php echo htmlspecialchars($job['job_code']); ?></span>
            </div>
            
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                <div class="bg-white/5 rounded-xl p-4 flex items-center gap-3">
                    <div class="w-10 h-10 bg-blue-500/20 rounded-lg flex items-center justify-center">
                        <i class="fas fa-building text-blue-400"></i>
                    </div>
                    <div>
                        <div class="text-xs text-white/40">Department</div>
                        <div class="font-medium"><?php echo ucfirst($job['department']); ?></div>
                    </div>
                </div>
                <div class="bg-white/5 rounded-xl p-4 flex items-center gap-3">
                    <div class="w-10 h-10 bg-green-500/20 rounded-lg flex items-center justify-center">
                        <i class="fas fa-clock text-green-400"></i>
                    </div>
                    <div>
                        <div class="text-xs text-white/40">Employment Type</div>
                        <div class="font-medium"><?php echo ucfirst(str_replace('_', ' ', $job['employment_type'])); ?></div>
                    </div>
                </div>
                <div class="bg-white/5 rounded-xl p-4 flex items-center gap-3">
                    <div class="w-10 h-10 bg-yellow-500/20 rounded-lg flex items-center justify-center">
                        <i class="fas fa-map-marker-alt text-yellow-400"></i>
                    </div>
                    <div>
                        <div class="text-xs text-white/40">Location</div>
                        <div class="font-medium"><?php echo $job['location'] ?: 'Not specified'; ?></div>
                    </div>
                </div>
                <div class="bg-white/5 rounded-xl p-4 flex items-center gap-3">
                    <div class="w-10 h-10 bg-red-500/20 rounded-lg flex items-center justify-center">
                        <i class="fas fa-calendar-times text-red-400"></i>
                    </div>
                    <div>
                        <div class="text-xs text-white/40">Closing Date</div>
                        <div class="font-medium"><?php echo date('M d, Y', strtotime($job['closing_date'])); ?></div>
                    </div>
                </div>
            </div>
            
            <?php if ($job['description']): ?>
            <div class="bg-white/5 rounded-xl p-5 mb-4">
                <h3 class="font-semibold mb-2 flex items-center gap-2">
                    <i class="fas fa-info-circle text-blue-400"></i> Job Description
                </h3>
                <p class="text-white/70 whitespace-pre-line"><?php echo nl2br(htmlspecialchars($job['description'])); ?></p>
            </div>
            <?php endif; ?>
            
            <?php if ($job['requirements']): ?>
            <div class="bg-white/5 rounded-xl p-5">
                <h3 class="font-semibold mb-2 flex items-center gap-2">
                    <i class="fas fa-clipboard-list text-green-400"></i> Requirements
                </h3>
                <p class="text-white/70 whitespace-pre-line"><?php echo nl2br(htmlspecialchars($job['requirements'])); ?></p>
            </div>
            <?php endif; ?>
        </div>
        
        <!-- Multi-Step Application Form -->
        <form method="POST" enctype="multipart/form-data" class="dashboard-card p-6 md:p-8 animate-fadeInUp" id="applicationForm">
            <input type="hidden" name="job_id" value="<?php echo $job['id']; ?>">
            
            <!-- Progress Bar -->
            <div class="progress-container">
                <div class="progress-steps">
                    <div class="progress-step active" data-step="1">
                        <div class="step-circle">1</div>
                        <div class="step-label">Personal</div>
                    </div>
                    <div class="progress-step" data-step="2">
                        <div class="step-circle">2</div>
                        <div class="step-label">Education</div>
                    </div>
                    <div class="progress-step" data-step="3">
                        <div class="step-circle">3</div>
                        <div class="step-label">Experience</div>
                    </div>
                    <div class="progress-step" data-step="4">
                        <div class="step-circle">4</div>
                        <div class="step-label">Skills</div>
                    </div>
                    <div class="progress-step" data-step="5">
                        <div class="step-circle">5</div>
                        <div class="step-label">References</div>
                    </div>
                    <div class="progress-step" data-step="6">
                        <div class="step-circle">6</div>
                        <div class="step-label">Documents</div>
                    </div>
                </div>
                <div class="progress-line">
                    <div class="progress-line-fill" style="width: 0%;"></div>
                </div>
            </div>
            
            <!-- STEP 1: Personal Information -->
            <div class="form-step active" data-step="1">
                <div class="step-title">
                    <i class="fas fa-user"></i>
                    Personal Information
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-id-card"></i>
                        <h3>Basic Details</h3>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>First Name <span class="required">*</span></label>
                            <input type="text" name="first_name" required placeholder="Enter first name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Last Name <span class="required">*</span></label>
                            <input type="text" name="last_name" required placeholder="Enter last name" class="form-input">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Email Address <span class="required">*</span></label>
                            <input type="email" name="email" required placeholder="you@example.com" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Phone Number <span class="required">*</span></label>
                            <input type="tel" name="phone" required placeholder="e.g., 0998 431 9585" class="form-input">
                        </div>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>Date of Birth <span class="required">*</span></label>
                            <input type="date" name="birth_date" required class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Gender <span class="required">*</span></label>
                            <select name="gender" required class="form-select">
                                <option value="">Select Gender</option>
                                <option value="male">Male</option>
                                <option value="female">Female</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-map-marker-alt"></i>
                        <h3>Address Details</h3>
                    </div>
                    
                    <div class="form-group">
                        <label>Street Address <span class="required">*</span></label>
                        <textarea name="address" rows="2" required placeholder="House number, street, barangay" class="form-textarea"></textarea>
                    </div>
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label>City <span class="required">*</span></label>
                            <input type="text" name="city" required placeholder="e.g., Manila" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Province <span class="required">*</span></label>
                            <input type="text" name="province" required placeholder="e.g., Metro Manila" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Postal Code</label>
                            <input type="text" name="postal_code" placeholder="e.g., 1000" class="form-input">
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- STEP 2: Education Background -->
            <div class="form-step" data-step="2">
                <div class="step-title">
                    <i class="fas fa-graduation-cap"></i>
                    Education Background
                </div>
                
                <!-- Elementary -->
                <div class="education-card">
                    <h4><i class="fas fa-school"></i> Elementary Education</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>School Name</label>
                            <input type="text" name="elementary_school" placeholder="Elementary school name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Year Graduated</label>
                            <input type="text" name="elementary_year" placeholder="e.g., 2010" class="form-input">
                        </div>
                    </div>
                </div>
                
                <!-- High School -->
                <div class="education-card">
                    <h4><i class="fas fa-school"></i> High School</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>School Name</label>
                            <input type="text" name="high_school" placeholder="High school name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Year Graduated</label>
                            <input type="text" name="high_school_year" placeholder="e.g., 2014" class="form-input">
                        </div>
                    </div>
                </div>
                
                <!-- Senior High School -->
                <div class="education-card">
                    <h4><i class="fas fa-school"></i> Senior High School</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>School Name</label>
                            <input type="text" name="senior_high" placeholder="Senior high school name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Strand</label>
                            <input type="text" name="senior_high_strand" placeholder="e.g., STEM, ABM" class="form-input">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Year Graduated</label>
                            <input type="text" name="senior_high_year" placeholder="e.g., 2016" class="form-input">
                        </div>
                    </div>
                </div>
                
                <!-- College -->
                <div class="education-card">
                    <h4><i class="fas fa-university"></i> College / University</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>School Name</label>
                            <input type="text" name="college" placeholder="College/University name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Course / Degree</label>
                            <input type="text" name="college_course" placeholder="e.g., BS Information Technology" class="form-input">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Year Graduated</label>
                            <input type="text" name="college_year" placeholder="e.g., 2020" class="form-input">
                        </div>
                    </div>
                </div>
                
                <!-- Vocational -->
                <div class="education-card">
                    <h4><i class="fas fa-tools"></i> Vocational / Technical</h4>
                    <div class="form-row">
                        <div class="form-group">
                            <label>School/Training Center</label>
                            <input type="text" name="vocational" placeholder="Training center name" class="form-input">
                        </div>
                        <div class="form-group">
                            <label>Course / Program</label>
                            <input type="text" name="vocational_course" placeholder="e.g., Heavy Equipment Operation" class="form-input">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label>Year Completed</label>
                            <input type="text" name="vocational_year" placeholder="e.g., 2018" class="form-input">
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- STEP 3: Work Experience -->
            <div class="form-step" data-step="3">
                <div class="step-title">
                    <i class="fas fa-briefcase"></i>
                    Work Experience
                </div>
                
                <div id="experience-container">
                    <!-- Experience entries will be added here -->
                    <div class="experience-entry">
                        <button type="button" class="remove-entry" onclick="removeExperience(this)">
                            <i class="fas fa-times"></i>
                        </button>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Company Name</label>
                                <input type="text" name="company[]" placeholder="Company name" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>Position / Role</label>
                                <input type="text" name="position[]" placeholder="Your position" class="form-input">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>From Year</label>
                                <input type="text" name="from_year[]" placeholder="e.g., 2020" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>To Year</label>
                                <input type="text" name="to_year[]" placeholder="e.g., 2023 (or Present)" class="form-input">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Key Responsibilities</label>
                            <textarea name="responsibilities[]" rows="2" placeholder="Describe your responsibilities..." class="form-textarea"></textarea>
                        </div>
                    </div>
                </div>
                
                <button type="button" class="add-more-btn" onclick="addExperience()">
                    <i class="fas fa-plus-circle"></i> Add Another Work Experience
                </button>
            </div>
            
            <!-- STEP 4: Skills & Certifications -->
            <div class="form-step" data-step="4">
                <div class="step-title">
                    <i class="fas fa-cogs"></i>
                    Skills & Certifications
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-star"></i>
                        <h3>Skills</h3>
                    </div>
                    
                    <div class="form-group">
                        <label>Technical & Professional Skills</label>
                        <textarea name="skills" rows="4" placeholder="List your skills (e.g., Forklift Operation, Warehouse Management, Microsoft Office, etc.)" class="form-textarea"></textarea>
                        <small class="text-white/40 mt-2 block">Separate skills with commas</small>
                    </div>
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-certificate"></i>
                        <h3>Certifications & Licenses</h3>
                    </div>
                    
                    <div class="form-group">
                        <label>Professional Certifications</label>
                        <textarea name="certifications" rows="4" placeholder="e.g., Professional Driver's License, TESDA NC II, First Aid Certificate, etc." class="form-textarea"></textarea>
                        <small class="text-white/40 mt-2 block">Include license numbers if applicable</small>
                    </div>
                </div>
            </div>
            
            <!-- STEP 5: References -->
            <div class="form-step" data-step="5">
                <div class="step-title">
                    <i class="fas fa-address-book"></i>
                    Professional References
                </div>
                
                <div id="references-container">
                    <!-- Reference entries will be added here -->
                    <div class="experience-entry">
                        <button type="button" class="remove-entry" onclick="removeReference(this)">
                            <i class="fas fa-times"></i>
                        </button>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Full Name</label>
                                <input type="text" name="ref_name[]" placeholder="Reference's full name" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>Position</label>
                                <input type="text" name="ref_position[]" placeholder="e.g., Manager" class="form-input">
                            </div>
                        </div>
                        <div class="form-row">
                            <div class="form-group">
                                <label>Company</label>
                                <input type="text" name="ref_company[]" placeholder="Company name" class="form-input">
                            </div>
                            <div class="form-group">
                                <label>Contact Number</label>
                                <input type="text" name="ref_contact[]" placeholder="Contact number" class="form-input">
                            </div>
                        </div>
                        <div class="form-group">
                            <label>Relationship</label>
                            <input type="text" name="ref_relationship[]" placeholder="e.g., Former Supervisor, Colleague" class="form-input">
                        </div>
                    </div>
                </div>
                
                <button type="button" class="add-more-btn" onclick="addReference()">
                    <i class="fas fa-plus-circle"></i> Add Another Reference
                </button>
            </div>
            
            <!-- STEP 6: Documents -->
            <div class="form-step" data-step="6">
                <div class="step-title">
                    <i class="fas fa-file-alt"></i>
                    Document Upload
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-id-badge"></i>
                        <h3>Profile Photo (1x1)</h3>
                    </div>
                    
                    <div class="file-upload-area" onclick="document.getElementById('photo').click()">
                        <i class="fas fa-camera"></i>
                        <p>Click to upload your photo</p>
                        <small>JPG, PNG (Max 2MB)</small>
                        <input type="file" id="photo" name="photo" accept="image/*" style="display: none;" onchange="updateFileInfo(this, 'photo-info')">
                    </div>
                    <div id="photo-info" class="file-info">
                        <i class="fas fa-check-circle"></i>
                        <span id="photo-name"></span>
                    </div>
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-file-pdf"></i>
                        <h3>Resume / CV <span class="required">*</span></h3>
                    </div>
                    
                    <div class="file-upload-area" onclick="document.getElementById('resume').click()">
                        <i class="fas fa-upload"></i>
                        <p>Click to upload your resume</p>
                        <small>PDF, DOC, DOCX (Max 5MB)</small>
                        <input type="file" id="resume" name="resume" accept=".pdf,.doc,.docx" required style="display: none;" onchange="updateFileInfo(this, 'resume-info')">
                    </div>
                    <div id="resume-info" class="file-info">
                        <i class="fas fa-check-circle"></i>
                        <span id="resume-name"></span>
                    </div>
                </div>
                
                <div class="form-section">
                    <div class="section-header">
                        <i class="fas fa-envelope"></i>
                        <h3>Cover Letter (Optional)</h3>
                    </div>
                    
                    <div class="file-upload-area" onclick="document.getElementById('cover_letter').click()">
                        <i class="fas fa-file-alt"></i>
                        <p>Click to upload cover letter</p>
                        <small>PDF, DOC, DOCX (Max 5MB)</small>
                        <input type="file" id="cover_letter" name="cover_letter" accept=".pdf,.doc,.docx" style="display: none;" onchange="updateFileInfo(this, 'cover-info')">
                    </div>
                    <div id="cover-info" class="file-info">
                        <i class="fas fa-check-circle"></i>
                        <span id="cover-name"></span>
                    </div>
                </div>
            </div>
            
            <!-- Navigation Buttons -->
            <div class="form-navigation">
                <button type="button" class="btn-secondary" onclick="prevStep()" id="prevBtn" disabled>
                    <i class="fas fa-arrow-left"></i> Previous
                </button>
                <button type="button" class="btn-primary" onclick="nextStep()" id="nextBtn">
                    Next <i class="fas fa-arrow-right"></i>
                </button>
                <button type="submit" name="submit_application" class="btn-success" id="submitBtn" style="display: none;">
                    <i class="fas fa-paper-plane"></i> Submit Application
                </button>
            </div>
        </form>
        <?php endif; ?>
    </div>

    <script>
        let currentStep = 1;
        const totalSteps = 6;
        
        // Initialize form
        document.addEventListener('DOMContentLoaded', function() {
            updateProgress();
            updateButtons();
        });
        
        function nextStep() {
            if (currentStep < totalSteps) {
                // Validate current step
                if (!validateStep(currentStep)) {
                    return;
                }
                
                // Hide current step
                document.querySelector(`.form-step[data-step="${currentStep}"]`).classList.remove('active');
                
                // Show next step
                currentStep++;
                document.querySelector(`.form-step[data-step="${currentStep}"]`).classList.add('active');
                
                // Update progress bar
                updateProgress();
                updateButtons();
                
                // Scroll to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
        
        function prevStep() {
            if (currentStep > 1) {
                // Hide current step
                document.querySelector(`.form-step[data-step="${currentStep}"]`).classList.remove('active');
                
                // Show previous step
                currentStep--;
                document.querySelector(`.form-step[data-step="${currentStep}"]`).classList.add('active');
                
                // Update progress bar
                updateProgress();
                updateButtons();
                
                // Scroll to top
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        }
        
        function updateProgress() {
            // Update step circles
            document.querySelectorAll('.progress-step').forEach((step, index) => {
                const stepNum = index + 1;
                step.classList.remove('active', 'completed');
                
                if (stepNum === currentStep) {
                    step.classList.add('active');
                } else if (stepNum < currentStep) {
                    step.classList.add('completed');
                }
            });
            
            // Update progress line
            const progressFill = document.querySelector('.progress-line-fill');
            const progressPercent = ((currentStep - 1) / (totalSteps - 1)) * 100;
            progressFill.style.width = progressPercent + '%';
        }
        
        function updateButtons() {
            const prevBtn = document.getElementById('prevBtn');
            const nextBtn = document.getElementById('nextBtn');
            const submitBtn = document.getElementById('submitBtn');
            
            prevBtn.disabled = currentStep === 1;
            
            if (currentStep === totalSteps) {
                nextBtn.style.display = 'none';
                submitBtn.style.display = 'flex';
            } else {
                nextBtn.style.display = 'flex';
                submitBtn.style.display = 'none';
            }
        }
        
        function validateStep(step) {
            // Basic validation for required fields
            if (step === 1) {
                const required = ['first_name', 'last_name', 'email', 'phone', 'birth_date', 'gender', 'address', 'city', 'province'];
                for (let field of required) {
                    const input = document.querySelector(`[name="${field}"]`);
                    if (input && !input.value) {
                        alert('Please fill in all required fields in Personal Information');
                        input.focus();
                        return false;
                    }
                }
                
                // Email validation
                const email = document.querySelector('[name="email"]').value;
                if (email && !email.includes('@')) {
                    alert('Please enter a valid email address');
                    return false;
                }
            }
            return true;
        }
        
        // Experience management
        function addExperience() {
            const container = document.getElementById('experience-container');
            const newEntry = document.createElement('div');
            newEntry.className = 'experience-entry';
            newEntry.innerHTML = `
                <button type="button" class="remove-entry" onclick="removeExperience(this)">
                    <i class="fas fa-times"></i>
                </button>
                <div class="form-row">
                    <div class="form-group">
                        <label>Company Name</label>
                        <input type="text" name="company[]" placeholder="Company name" class="form-input">
                    </div>
                    <div class="form-group">
                        <label>Position / Role</label>
                        <input type="text" name="position[]" placeholder="Your position" class="form-input">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>From Year</label>
                        <input type="text" name="from_year[]" placeholder="e.g., 2020" class="form-input">
                    </div>
                    <div class="form-group">
                        <label>To Year</label>
                        <input type="text" name="to_year[]" placeholder="e.g., 2023 (or Present)" class="form-input">
                    </div>
                </div>
                <div class="form-group">
                    <label>Key Responsibilities</label>
                    <textarea name="responsibilities[]" rows="2" placeholder="Describe your responsibilities..." class="form-textarea"></textarea>
                </div>
            `;
            container.appendChild(newEntry);
        }
        
        function removeExperience(btn) {
            const container = document.getElementById('experience-container');
            if (container.children.length > 1) {
                btn.closest('.experience-entry').remove();
            } else {
                alert('You need at least one work experience entry.');
            }
        }
        
        // Reference management
        function addReference() {
            const container = document.getElementById('references-container');
            const newEntry = document.createElement('div');
            newEntry.className = 'experience-entry';
            newEntry.innerHTML = `
                <button type="button" class="remove-entry" onclick="removeReference(this)">
                    <i class="fas fa-times"></i>
                </button>
                <div class="form-row">
                    <div class="form-group">
                        <label>Full Name</label>
                        <input type="text" name="ref_name[]" placeholder="Reference's full name" class="form-input">
                    </div>
                    <div class="form-group">
                        <label>Position</label>
                        <input type="text" name="ref_position[]" placeholder="e.g., Manager" class="form-input">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Company</label>
                        <input type="text" name="ref_company[]" placeholder="Company name" class="form-input">
                    </div>
                    <div class="form-group">
                        <label>Contact Number</label>
                        <input type="text" name="ref_contact[]" placeholder="Contact number" class="form-input">
                    </div>
                </div>
                <div class="form-group">
                    <label>Relationship</label>
                    <input type="text" name="ref_relationship[]" placeholder="e.g., Former Supervisor, Colleague" class="form-input">
                </div>
            `;
            container.appendChild(newEntry);
        }
        
        function removeReference(btn) {
            const container = document.getElementById('references-container');
            if (container.children.length > 1) {
                btn.closest('.experience-entry').remove();
            } else {
                alert('You need at least one reference.');
            }
        }
        
        // File upload handling
        function updateFileInfo(input, infoId) {
            const info = document.getElementById(infoId);
            const nameSpan = document.getElementById(infoId === 'photo-info' ? 'photo-name' : 
                                                       (infoId === 'resume-info' ? 'resume-name' : 'cover-name'));
            
            if (input.files && input.files[0]) {
                nameSpan.textContent = input.files[0].name;
                info.classList.add('active');
            } else {
                info.classList.remove('active');
            }
        }
        
        // Form submission confirmation
        document.getElementById('applicationForm').addEventListener('submit', function(e) {
            // Validate resume is uploaded
            const resumeInput = document.getElementById('resume');
            if (!resumeInput.files || !resumeInput.files[0]) {
                e.preventDefault();
                alert('Please upload your resume/CV');
                return;
            }
            
            if (!confirm('Are you sure you want to submit your application? You cannot make changes after submission.')) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>