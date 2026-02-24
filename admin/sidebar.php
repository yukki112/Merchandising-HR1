<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: /merchandising/auth/login.php');
    exit();
}

// Database connection
$servername = "localhost:3307";
$username = "root";
$password = "";
$dbname = "merchandising_management";

try {
    $conn = new mysqli($servername, $username, $password, $dbname);
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }

    // Get current user data
    $user_id = $_SESSION['user_id'];
    $stmt = $conn->prepare("SELECT id, username, email, full_name, role, phone, profile_picture, company_name FROM users WHERE id = ?");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $current_user = $result->fetch_assoc();
    
    if (!$current_user) {
        // User not found, redirect to login
        session_destroy();
        header('Location: /merchandising/auth/login.php');
        exit();
    }
    
    $stmt->close();
} catch (Exception $e) {
    error_log("Database error in sidebar: " . $e->getMessage());
    // Set default values if database error
    $current_user = [
        'full_name' => 'User',
        'role' => 'User',
        'profile_picture' => null
    ];
}

// Close connection
if (isset($conn)) {
    $conn->close();
}

// Get user initials for avatar fallback
$user_name = $current_user['full_name'] ?? 'User';
$name_parts = explode(' ', $user_name);
$initials = '';
if (count($name_parts) >= 2) {
    $initials = strtoupper(substr($name_parts[0], 0, 1) . substr($name_parts[1], 0, 1));
} else {
    $initials = strtoupper(substr($user_name, 0, 2));
}

// Format role for display
$user_role = $current_user['role'] ?? 'User';
$display_role = ucwords(str_replace('_', ' ', $user_role));

// Profile picture - get just the filename from the stored path
$profile_pic = $current_user['profile_picture'] ?? null;

// Extract just the filename if it contains path
if (!empty($profile_pic)) {
    // If it's stored as uploads/profiles/filename.jpg, extract just filename.jpg
    if (strpos($profile_pic, 'uploads/profiles/') !== false) {
        $profile_pic = basename($profile_pic);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard · Smart Fleet Operations Suite</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .sidebar {
            background: rgba(0, 0, 0, 0.95);
            border-right: 1px solid rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-link {
            position: relative;
            overflow: hidden;
            transition: background-color 0.3s ease;
        }
        
        .sidebar-link::after {
            content: '';
            position: absolute;
            left: 0;
            bottom: 0;
            width: 0;
            height: 2px;
            background: white;
            transition: width 0.3s ease;
        }
        
        .sidebar-link:hover::after {
            width: 100%;
        }
        
        .sidebar-link.active {
            background: rgba(255, 255, 255, 0.1);
        }
        
        .sidebar-link.active::after {
            width: 100%;
        }
        
        .dropdown-content {
            max-height: 0;
            overflow: hidden;
            transition: max-height 0.3s ease-out;
            background: rgba(0, 0, 0, 0.5);
        }
        
        .dropdown-content.show {
            max-height: 500px;
            transition: max-height 0.5s ease-in;
        }
        
        .dropdown-toggle i {
            transition: transform 0.3s ease;
        }
        
        .dropdown-toggle.open i {
            transform: rotate(90deg);
        }
        
        .submenu-link {
            padding-left: 3rem;
            font-size: 0.9rem;
            opacity: 0.8;
            transition: all 0.3s ease;
        }
        
        .submenu-link:hover {
            opacity: 1;
            background: rgba(255, 255, 255, 0.05);
        }
        
        .submenu-link.active {
            background: rgba(255, 255, 255, 0.1);
            opacity: 1;
            border-left: 3px solid white;
        }
        
        .mobile-menu-btn {
            display: none;
        }
        
        @media (max-width: 1024px) {
            .sidebar {
                position: fixed;
                left: -100%;
                top: 0;
                height: 100vh;
                z-index: 50;
                transition: left 0.3s ease;
                width: 280px;
            }
            
            .sidebar.active {
                left: 0;
            }
            
            .mobile-menu-btn {
                display: block;
            }
            
            .overlay {
                display: none;
                position: fixed;
                top: 0;
                left: 0;
                right: 0;
                bottom: 0;
                background: rgba(0, 0, 0, 0.7);
                z-index: 40;
            }
            
            .overlay.active {
                display: block;
            }
        }
        
        .notification-dot {
            width: 8px;
            height: 8px;
            background: #ef4444;
            border-radius: 50%;
        }
        
        .module-divider {
            padding: 0.5rem 1rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255, 255, 255, 0.4);
            font-weight: 600;
        }
        
        .profile-image {
            width: 48px;
            height: 48px;
            object-fit: cover;
            border-radius: 50%;
            border: 2px solid rgba(255, 255, 255, 0.2);
        }
        
        .profile-image:hover {
            border-color: rgba(255, 255, 255, 0.5);
        }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    <!-- Main Container -->
    <div class="flex h-screen overflow-hidden">
        <!-- Sidebar Overlay -->
        <div class="overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
        
        <!-- Sidebar – updated navigation panel -->
        <div class="sidebar w-64 flex-shrink-0 overflow-y-auto z-50" id="sidebar">
            <!-- Logo area -->
            <div class="p-6 border-b border-white/10">
                <div class="flex items-center gap-3">
                    <img src="/merchandising/assets/logonobg1.png" alt="Unison Corporation Logo" class="h-10 w-auto">
                    <div>
                        <div class="font-bold text-lg tracking-wider">SFOS</div>
                        <div class="text-xs text-white/60">Dashboard</div>
                    </div>
                </div>
            </div>
            
            <!-- User Profile - Dynamic from database with actual photo -->
            <div class="p-6 border-b border-white/10">
                <div class="flex items-center gap-3">
                    <div class="relative">
                        <?php if (!empty($profile_pic)): ?>
                            <!-- Show actual uploaded photo - use relative path that works from anywhere -->
                            <img src="../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>" 
                                 alt="<?php echo htmlspecialchars($user_name); ?>" 
                                 class="profile-image"
                                 onerror="this.onerror=null; this.src='../../uploads/profiles/<?php echo htmlspecialchars($profile_pic); ?>';">
                        <?php else: ?>
                            <!-- Fallback to initials if no photo -->
                            <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-purple-600 rounded-full flex items-center justify-center border border-white/20">
                                <span class="font-bold text-lg"><?php echo htmlspecialchars($initials); ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="absolute -bottom-1 -right-1 w-4 h-4 bg-green-500 rounded-full border-2 border-black"></div>
                    </div>
                    <div class="flex-1 min-w-0">
                        <div class="font-semibold truncate"><?php echo htmlspecialchars($user_name); ?></div>
                        <div class="text-sm text-white/60 truncate"><?php echo htmlspecialchars($display_role); ?></div>
                        <?php if (!empty($current_user['company_name'])): ?>
                            <div class="text-xs text-white/40 truncate"><?php echo htmlspecialchars($current_user['company_name']); ?></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Navigation structure with absolute paths from root -->
            <nav class="p-4 space-y-1">
                <!-- MAIN MODULE -->
                <div class="module-divider">MAIN MODULE</div>
                
                <!-- 1. HR Dashboard -->
                <a href="/merchandising/admin/dashboard.php" class="sidebar-link flex items-center gap-3 p-3 rounded-xl" data-page="hr-dashboard">
                    <i class="fas fa-tachometer-alt w-5 text-center"></i>
                    <span>HR Dashboard</span>
                </a>
                
                <!-- TALENT ACQUISITION -->
                <div class="module-divider mt-4">TALENT ACQUISITION</div>
                
                <!-- 2. Applicant Management -->
                <div class="dropdown">
                    <div class="dropdown-toggle sidebar-link flex items-center gap-3 p-3 rounded-xl cursor-pointer" data-dropdown="applicant">
                        <i class="fas fa-users w-5 text-center"></i>
                        <span class="flex-1">Applicant Management</span>
                        <i class="fas fa-chevron-right text-xs opacity-50"></i>
                    </div>
                    <div class="dropdown-content pl-4" id="dropdown-applicant">
                        <a href="/merchandising/admin/applicant/applicant-dashboard.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-chart-pie w-4 text-center"></i>
                            <span>Applicant Dashboard</span>
                        </a>
                        <a href="/merchandising/admin/applicant/applicant-profiles.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-id-card w-4 text-center"></i>
                            <span>Applicant Profiles</span>
                        </a>
                        <a href="/merchandising/admin/applicant/document-verification.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-file-check w-4 text-center"></i>
                            <span>Document Verification</span>
                        </a>
                        <a href="/merchandising/admin/applicant/screening-evaluation.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-filter w-4 text-center"></i>
                            <span>Screening & Evaluation</span>
                        </a>
                        <a href="/merchandising/admin/applicant/shortlisted-candidates.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-star w-4 text-center"></i>
                            <span>Shortlisted Candidates</span>
                        </a>
                        <a href="/merchandising/admin/applicant/application-status.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-tasks w-4 text-center"></i>
                            <span>Status Tracking</span>
                        </a>
                    </div>
                </div>
                
                <!-- 3. Recruitment Management -->
                <div class="dropdown">
                    <div class="dropdown-toggle sidebar-link flex items-center gap-3 p-3 rounded-xl cursor-pointer" data-dropdown="recruitment">
                        <i class="fas fa-bullhorn w-5 text-center"></i>
                        <span class="flex-1">Recruitment Management</span>
                        <i class="fas fa-chevron-right text-xs opacity-50"></i>
                    </div>
                    <div class="dropdown-content pl-4" id="dropdown-recruitment">
                        <a href="/merchandising/admin/recruitment/job-posting.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-briefcase w-4 text-center"></i>
                            <span>Job Posting Management</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/interview-scheduling.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-calendar-alt w-4 text-center"></i>
                            <span>Interview Scheduling</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/panel-evaluation.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-users-cog w-4 text-center"></i>
                            <span>Panel Evaluation</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/feedback-ranking.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-comment-dots w-4 text-center"></i>
                            <span>Feedback & Ranking</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/final-selection.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-check-double w-4 text-center"></i>
                            <span>Final Selection</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/hiring-pipeline.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-stream w-4 text-center"></i>
                            <span>Hiring Pipeline</span>
                        </a>
                        <a href="/merchandising/admin/recruitment/analytics.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-chart-bar w-4 text-center"></i>
                            <span>Analytics & Reports</span>
                        </a>
                    </div>
                </div>
                
                <!-- 4. New Hire Onboarding -->
                <div class="dropdown">
                    <div class="dropdown-toggle sidebar-link flex items-center gap-3 p-3 rounded-xl cursor-pointer" data-dropdown="onboarding">
                        <i class="fas fa-user-plus w-5 text-center"></i>
                        <span class="flex-1">New Hire Onboarding</span>
                        <i class="fas fa-chevron-right text-xs opacity-50"></i>
                    </div>
                    <div class="dropdown-content pl-4" id="dropdown-onboarding">
                        <a href="/merchandising/admin/onboarding/dashboardss.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-chart-pie w-4 text-center"></i>
                            <span>New Hire Dashboard</span>
                        </a>
                        <a href="/merchandising/admin/onboarding/document-submission.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-file-upload w-4 text-center"></i>
                            <span>Document Submission</span>
                        </a>
                        <a href="/merchandising/admin/onboarding/orientation.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-calendar-check w-4 text-center"></i>
                            <span>Orientation Schedule</span>
                        </a>
                        <a href="/merchandising/admin/onboarding/training.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-chalkboard-teacher w-4 text-center"></i>
                            <span>Training Management</span>
                        </a>
                        <a href="/merchandising/admin/onboarding/equipment.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-laptop w-4 text-center"></i>
                            <span>Equipment / Access Assignment</span>
                        </a>
                    </div>
                </div>
                
                <!-- 5. Performance Management -->
                <div class="dropdown">
                    <div class="dropdown-toggle sidebar-link flex items-center gap-3 p-3 rounded-xl cursor-pointer" data-dropdown="performance">
                        <i class="fas fa-chart-line w-5 text-center"></i>
                        <span class="flex-1">Performance Management</span>
                        <i class="fas fa-chevron-right text-xs opacity-50"></i>
                    </div>
                    <div class="dropdown-content pl-4" id="dropdown-performance">
                        <a href="/merchandising/admin/performance/probation.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-hourglass-half w-4 text-center"></i>
                            <span>Probation Tracking</span>
                        </a>
                        <a href="/merchandising/admin/performance/reviews.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-star w-4 text-center"></i>
                            <span>Performance Reviews</span>
                        </a>
                        <a href="/merchandising/admin/performance/attendance.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-clock w-4 text-center"></i>
                            <span>Attendance & Time Tracking</span>
                        </a>
                        <a href="/merchandising/admin/performance/feedback.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-comment w-4 text-center"></i>
                            <span>Feedback & Notes</span>
                        </a>
                        <a href="/merchandising/admin/performance/promotion.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-arrow-up w-4 text-center"></i>
                            <span>Promotion / Confirmation</span>
                        </a>
                    </div>
                </div>
                
                <!-- 6. Social Recognition -->
                <div class="dropdown">
                    <div class="dropdown-toggle sidebar-link flex items-center gap-3 p-3 rounded-xl cursor-pointer" data-dropdown="recognition">
                        <i class="fas fa-thumbs-up w-5 text-center"></i>
                        <span class="flex-1">Social Recognition</span>
                        <i class="fas fa-chevron-right text-xs opacity-50"></i>
                    </div>
                    <div class="dropdown-content pl-4" id="dropdown-recognition">
                        <a href="/merchandising/admin/recognition/employee-month.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-crown w-4 text-center"></i>
                            <span>Employee of the Month</span>
                        </a>
                        <a href="/merchandising/admin/recognition/feed.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-rss w-4 text-center"></i>
                            <span>Recognition Feed</span>
                        </a>
                        <a href="/merchandising/admin/recognition/rewards.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-gift w-4 text-center"></i>
                            <span>Rewards & Incentives</span>
                        </a>
                        <a href="/merchandising/admin/recognition/milestones.php" class="submenu-link flex items-center gap-3 p-2 rounded-lg">
                            <i class="fas fa-calendar-alt w-4 text-center"></i>
                            <span>Milestones & Anniversaries</span>
                        </a>
                    </div>
                </div>
                
                <!-- ADMIN MODULE -->
                <div class="module-divider mt-4">ADMIN MODULE</div>
                
                <!-- 7. User Management -->
                <a href="/merchandising/admin/user-management.php" class="sidebar-link flex items-center gap-3 p-3 rounded-xl">
                    <i class="fas fa-user-cog w-5 text-center"></i>
                    <span>User Management</span>
                </a>
                
                <!-- 8. My Profile -->
                <a href="/merchandising/admin/profile.php" class="sidebar-link flex items-center gap-3 p-3 rounded-xl">
                    <i class="fas fa-user w-5 text-center"></i>
                    <span>My Profile</span>
                </a>
                
                <!-- 9. Settings -->
                <a href="/merchandising/admin/settings.php" class="sidebar-link flex items-center gap-3 p-3 rounded-xl">
                    <i class="fas fa-cog w-5 text-center"></i>
                    <span>System Settings</span>
                </a>
            </nav>
            
            <!-- Logout -->
            <div class="p-4 mt-auto">
                <a href="/merchandising/auth/logout.php" class="flex items-center gap-3 p-3 text-white/70 hover:text-white hover:bg-white/5 rounded-xl transition-all">
                    <i class="fas fa-sign-out-alt w-5 text-center"></i>
                    <span>Logout</span>
                </a>
            </div>
        </div>
        
        <!-- Main Content Area -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Mobile Header -->
            <div class="lg:hidden p-4 border-b border-white/10">
                <div class="flex items-center justify-between">
                    <button onclick="toggleSidebar()" class="mobile-menu-btn p-2 rounded-lg bg-white/10">
                        <i class="fas fa-bars"></i>
                    </button>
                    <div class="font-bold">SFOS HR Dashboard</div>
                    <div class="w-10"></div>
                </div>
            </div>
            
            <!-- Page content placeholder -->
            <div class="flex-1 overflow-auto">
                <?php
                // Page content will be included here
                ?>
            </div>
        </div>
    </div>
    
    <script>
        // Simple sidebar toggle for mobile
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('active');
            overlay.classList.toggle('active');
        }
        
        // Close sidebar when clicking on mobile overlay
        document.getElementById('sidebarOverlay').addEventListener('click', toggleSidebar);
        
        // Function to get current page's full path
        function getCurrentFullPath() {
            return window.location.pathname;
        }
        
        // Function to set active page based on exact full path match
        function setActivePage() {
            const currentFullPath = getCurrentFullPath();
            console.log('Current full path:', currentFullPath);
            
            // Remove active class from all links
            document.querySelectorAll('.sidebar-link, .submenu-link').forEach(link => {
                link.classList.remove('active');
            });
            
            // Close all dropdowns
            document.querySelectorAll('.dropdown-content').forEach(dropdown => {
                dropdown.classList.remove('show');
            });
            document.querySelectorAll('.dropdown-toggle').forEach(toggle => {
                toggle.classList.remove('open');
            });
            
            // Find exact match by comparing href with current path
            document.querySelectorAll('.sidebar-link, .submenu-link').forEach(link => {
                const href = link.getAttribute('href');
                if (href && href === currentFullPath) {
                    link.classList.add('active');
                    
                    // If it's a submenu link, open parent dropdown
                    if (link.classList.contains('submenu-link')) {
                        const dropdown = link.closest('.dropdown-content');
                        if (dropdown) {
                            dropdown.classList.add('show');
                            const toggle = dropdown.previousElementSibling;
                            if (toggle && toggle.classList.contains('dropdown-toggle')) {
                                toggle.classList.add('open');
                            }
                        }
                    }
                    
                    console.log('Found exact match:', href);
                }
            });
        }
        
        // Dropdown toggle functionality
        document.querySelectorAll('.dropdown-toggle').forEach(toggle => {
            toggle.addEventListener('click', function(e) {
                e.preventDefault();
                e.stopPropagation();
                const dropdownId = 'dropdown-' + this.getAttribute('data-dropdown');
                const dropdown = document.getElementById(dropdownId);
                
                // Toggle current dropdown
                dropdown.classList.toggle('show');
                this.classList.toggle('open');
            });
        });
        
        // Handle link clicks
        document.querySelectorAll('.sidebar-link, .submenu-link').forEach(link => {
            link.addEventListener('click', function(e) {
                // Remove active class from all links
                document.querySelectorAll('.sidebar-link, .submenu-link').forEach(l => {
                    l.classList.remove('active');
                });
                
                // Add active class to clicked link
                this.classList.add('active');
                
                // If it's a submenu link, ensure parent dropdown is open
                if (this.classList.contains('submenu-link')) {
                    const dropdown = this.closest('.dropdown-content');
                    if (dropdown) {
                        dropdown.classList.add('show');
                        const toggle = dropdown.previousElementSibling;
                        if (toggle && toggle.classList.contains('dropdown-toggle')) {
                            toggle.classList.add('open');
                        }
                    }
                }
                
                // Close sidebar on mobile
                if (window.innerWidth < 1024) {
                    toggleSidebar();
                }
            });
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            setActivePage();
        });
        
        // Also run when page is fully loaded
        window.addEventListener('load', function() {
            setActivePage();
        });
    </script>
</body>
</html>