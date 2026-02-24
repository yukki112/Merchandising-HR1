<?php
// login.php
session_start();
require_once '../config/database.php';

$error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $database = new Database();
    $db = $database->connect();
    
    $login = $_POST['login']; // This can be either email or username
    $password = $_POST['password'];
    $remember = isset($_POST['remember']) ? true : false;
    
    // Query to check both email and username
    $query = "SELECT * FROM users WHERE email = :login OR username = :login";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':login', $login);
    $stmt->execute();
    
    if ($stmt->rowCount() > 0) {
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            
            if ($remember) {
                // Set cookie for 30 days
                setcookie('user_login', $login, time() + (86400 * 30), "/");
            }
            
            // Redirect to admin dashboard
            header("Location: ../admin/dashboard.php");
            exit();
        } else {
            $error = "Invalid password!";
        }
    } else {
        $error = "User not found!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SFOS | Login - Smart Fleet Operations Suite</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @keyframes float {
            0%, 100% { transform: translateY(0px) rotate(0deg); }
            50% { transform: translateY(-20px) rotate(2deg); }
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
        
        .animate-float {
            animation: float 6s ease-in-out infinite;
        }
        
        .animate-fadeInUp {
            animation: fadeInUp 0.8s ease;
        }
        
        .animate-fadeIn {
            animation: fadeIn 1s ease;
        }
        
        .delay-200 {
            animation-delay: 0.2s;
        }
        
        .delay-400 {
            animation-delay: 0.4s;
        }
        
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
        
        .hover-lift:hover {
            transform: translateY(-10px);
        }
        
        .shimmer {
            position: absolute;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.1) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }
        
        .hover-shimmer:hover .shimmer {
            transform: translateX(100%);
        }
        
        /* Custom select styling for dark background */
        select option {
            background: black;
            color: white;
        }
        
        /* Login specific styles */
        .login-container {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .login-background {
            position: absolute;
            inset: 0;
            background: radial-gradient(circle at 50% 50%, rgba(255, 255, 255, 0.05) 0%, transparent 70%);
            z-index: -1;
        }
        
        .login-card {
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid rgba(255, 255, 255, 0.08);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
        }
        
        .input-field {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.3s ease;
        }
        
        .input-field:focus {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.8);
            box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.1);
            outline: none;
        }
        
        .checkbox:checked {
            background-color: white;
        }
        
        .checkbox:checked:after {
            content: '✓';
            color: black;
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-weight: bold;
        }

        .error-message {
            background: rgba(255, 0, 0, 0.1);
            border: 1px solid rgba(255, 0, 0, 0.3);
            color: #ff6b6b;
        }

        /* Toggle switch for login type */
        .login-type-toggle {
            display: flex;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50px;
            padding: 4px;
            margin-bottom: 20px;
        }
        
        .login-type-option {
            flex: 1;
            text-align: center;
            padding: 8px 16px;
            border-radius: 50px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        
        .login-type-option.active {
            background: white;
            color: black;
            font-weight: 500;
        }
        
        .login-type-option:not(.active):hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .input-hint {
            font-size: 0.7rem;
            color: rgba(255, 255, 255, 0.4);
            margin-top: 4px;
            text-align: right;
        }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    
    <!-- Header -->
    <header id="header" class="fixed top-0 w-full z-50 glass-effect border-b border-white/10 transition-all duration-300">
        <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex justify-between items-center">
            <!-- Logo and Brand Name -->
            <div class="flex items-center gap-2 sm:gap-3">
                <img src="../assets/logonobg.png" alt="Unison Corporation Logo" class="h-8 sm:h-10 md:h-12 w-auto">
                <span class="text-lg sm:text-xl md:text-2xl font-bold tracking-wider">SFOS</span>
            </div>
            
            <!-- Back to Home Button -->
            <button onclick="window.location.href='../index.php'" class="flex items-center gap-1.5 sm:gap-2 px-4 sm:px-6 py-2.5 sm:py-3 border-2 border-white/30 rounded-full font-semibold hover:bg-white/10 hover:border-white transition-all hover:scale-105 text-sm sm:text-base">
                <svg width="16" height="16" class="sm:w-5 sm:h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 12H5M12 19l-7-7 7-7"/>
                </svg>
                <span class="hidden xs:inline sm:inline">Back to Home</span>
            </button>
        </nav>
    </header>

    <!-- Main Login Content -->
    <main class="login-container">
        <!-- Background Elements -->
        <div class="login-background"></div>
        <div class="absolute inset-0 bg-gradient-to-b from-black to-[#0a0a0a] z-[-2]"></div>
        
        <!-- Floating Logo in Background -->
        <div class="absolute top-1/4 left-1/4 opacity-5 animate-float">
            <img src="../assets/logonobg.png" alt="Unison Corporation Logo" class="w-64 h-64">
        </div>
        
        <div class="absolute bottom-1/4 right-1/4 opacity-5 animate-float" style="animation-delay: 2s;">
            <img src="../assets/logonobg.png" alt="Unison Corporation Logo" class="w-48 h-48">
        </div>
        
        <!-- Login Card -->
        <div class="w-full max-w-md mx-4 animate-fadeInUp">
            <div class="login-card rounded-3xl p-8 sm:p-10">
                <!-- Brand Header -->
                <div class="text-center mb-8">
                    <div class="flex justify-center mb-4">
                        <img src="../assets/logonobg.png" alt="Unison Corporation Logo" class="h-16 w-auto animate-fadeIn">
                    </div>
                </div>
                
                <!-- Login Type Toggle (Visual only) -->
                <div class="login-type-toggle animate-fadeIn">
                    <div class="login-type-option active" onclick="setLoginType('email')">Email</div>
                    <div class="login-type-option" onclick="setLoginType('username')">Username</div>
                </div>
                
                <!-- Error Message -->
                <?php if ($error): ?>
                <div class="mb-6 p-4 error-message rounded-xl animate-fadeIn">
                    <p class="text-sm text-center"><?php echo $error; ?></p>
                </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="space-y-6">
                    <!-- Email/Username Field -->
                    <div>
                        <label class="block text-sm font-medium mb-2" id="loginLabel">Email Address</label>
                        <input 
                            type="text" 
                            name="login"
                            id="login"
                            value="<?php echo isset($_COOKIE['user_login']) ? $_COOKIE['user_login'] : ''; ?>"
                            required 
                            placeholder="Enter your email or username"
                            class="w-full px-4 py-3 input-field rounded-xl text-white placeholder-white/50 focus:outline-none transition-all text-sm sm:text-base"
                            autocomplete="off"
                        >
                        <div class="input-hint" id="loginHint">Use your registered email or username</div>
                    </div>
                    
                    <!-- Password Field -->
                    <div>
                        <div class="flex justify-between items-center mb-2">
                            <label class="block text-sm font-medium">Password</label>
                            <button type="button" onclick="togglePassword()" class="text-xs text-white/60 hover:text-white transition-colors">
                                Show Password
                            </button>
                        </div>
                        <input 
                            type="password" 
                            name="password"
                            id="password"
                            required 
                            placeholder="Enter your password"
                            class="w-full px-4 py-3 input-field rounded-xl text-white placeholder-white/50 focus:outline-none transition-all text-sm sm:text-base"
                        >
                    </div>
                    
                    <!-- Remember Me & Forgot Password -->
                    <div class="flex items-center justify-between">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <div class="relative">
                                <input type="checkbox" name="remember" id="remember" class="checkbox absolute opacity-0 w-4 h-4 cursor-pointer">
                                <div class="w-4 h-4 border border-white/30 rounded-sm bg-transparent flex items-center justify-center"></div>
                            </div>
                            <span class="text-sm text-white/70">Remember me</span>
                        </label>
                        <button type="button" onclick="handleForgotPassword()" class="text-sm text-white/60 hover:text-white transition-colors">
                            Forgot password?
                        </button>
                    </div>
                    
                    <!-- Submit Button -->
                    <button 
                        type="submit" 
                        class="w-full px-6 py-3.5 bg-white text-black rounded-full font-semibold hover:scale-[1.02] hover:shadow-[0_10px_30px_rgba(255,255,255,0.3)] transition-all relative overflow-hidden group"
                    >
                        <span class="relative z-10">Sign In</span>
                        <div class="absolute inset-0 bg-gradient-to-r from-transparent via-black/10 to-transparent transform -translate-x-full group-hover:translate-x-full transition-transform duration-1000"></div>
                    </button>
                </form>
                
                <!-- Register Link (hidden by default, shown only if no users exist) -->
                <?php
                // Check if any users exist
                $database = new Database();
                $db = $database->connect();
                $check = $db->query("SELECT COUNT(*) as count FROM users")->fetch(PDO::FETCH_ASSOC);
                if ($check['count'] == 0):
                ?>
                <p class="mt-6 text-center text-sm">
                    <span class="text-white/40">No users found?</span>
                    <a href="register.php" class="text-white hover:underline ml-1">Create Admin Account</a>
                </p>
                <?php endif; ?>
                
                <!-- Terms & Privacy -->
                <p class="mt-8 text-center text-xs text-white/40">
                    By signing in, you agree to our 
                    <a href="#" class="hover:text-white transition-colors">Terms of Service</a> and 
                    <a href="#" class="hover:text-white transition-colors">Privacy Policy</a>.
                </p>
            </div>
        </div>
    </main>

    <!-- Login Modal (for success/error messages) -->
    <div id="loginModal" class="fixed inset-0 flex items-center justify-center z-50 hidden">
        <div class="absolute inset-0 bg-black/80 backdrop-blur-sm"></div>
        <div class="relative bg-white/10 border border-white/20 rounded-2xl p-8 max-w-md w-full mx-4 backdrop-blur-md animate-fadeInUp">
            <div id="modalContent" class="text-center">
                <!-- Content will be inserted here -->
            </div>
            <button onclick="closeModal()" class="absolute top-4 right-4 text-white/60 hover:text-white">
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
    </div>

    <script>
        // Toggle password visibility
        function togglePassword() {
            const passwordField = document.getElementById('password');
            const toggleButton = event.target;
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                toggleButton.textContent = 'Hide Password';
            } else {
                passwordField.type = 'password';
                toggleButton.textContent = 'Show Password';
            }
        }
        
        // Set login type (visual only)
        function setLoginType(type) {
            const options = document.querySelectorAll('.login-type-option');
            const loginLabel = document.getElementById('loginLabel');
            const loginHint = document.getElementById('loginHint');
            const loginInput = document.getElementById('login');
            
            options.forEach(opt => opt.classList.remove('active'));
            event.target.classList.add('active');
            
            if (type === 'email') {
                loginLabel.textContent = 'Email Address';
                loginHint.textContent = 'Use your registered email address';
                loginInput.placeholder = 'Enter your email';
                loginInput.type = 'email';
            } else {
                loginLabel.textContent = 'Username';
                loginHint.textContent = 'Use your username';
                loginInput.placeholder = 'Enter your username';
                loginInput.type = 'text';
            }
        }
        
        // Handle forgot password
        function handleForgotPassword() {
            const login = document.getElementById('login').value || '';
            showModal('info', 
                `Password Reset<br><br>
                Enter your email to receive reset instructions:<br>
                <input type="email" id="resetEmail" value="${login.includes('@') ? login : ''}" placeholder="your@email.com" class="w-full mt-3 px-4 py-2 bg-white/10 border border-white/20 rounded-lg text-white">
                <button onclick="sendResetEmail()" class="mt-4 px-6 py-2 bg-white text-black rounded-full font-semibold hover:scale-[1.02] transition-all w-full">
                    Send Reset Link
                </button>`
            );
        }
        
        // Send reset email
        function sendResetEmail() {
            const resetEmail = document.getElementById('resetEmail').value;
            if (!resetEmail) {
                alert('Please enter your email address.');
                return;
            }
            
            showModal('success', `Password reset link sent to ${resetEmail}.<br><br>Please check your inbox.`);
            
            // Close modal after 3 seconds
            setTimeout(() => {
                closeModal();
            }, 3000);
        }
        
        // Show modal with message
        function showModal(type, content) {
            const modal = document.getElementById('loginModal');
            const modalContent = document.getElementById('modalContent');
            
            // Set icon based on type
            let icon = '';
            if (type === 'success') {
                icon = '<div class="w-16 h-16 bg-green-500/20 rounded-full flex items-center justify-center mx-auto mb-4"><svg class="w-8 h-8 text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg></div>';
            } else if (type === 'error') {
                icon = '<div class="w-16 h-16 bg-red-500/20 rounded-full flex items-center justify-center mx-auto mb-4"><svg class="w-8 h-8 text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg></div>';
            } else {
                icon = '<div class="w-16 h-16 bg-blue-500/20 rounded-full flex items-center justify-center mx-auto mb-4"><svg class="w-8 h-8 text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg></div>';
            }
            
            modalContent.innerHTML = icon + '<div class="text-white">' + content + '</div>';
            modal.classList.remove('hidden');
        }
        
        // Close modal
        function closeModal() {
            document.getElementById('loginModal').classList.add('hidden');
        }
        
        // Close modal when clicking outside
        document.getElementById('loginModal').addEventListener('click', function(event) {
            if (event.target === this) {
                closeModal();
            }
        });
        
        // Auto-focus login field on page load
        document.addEventListener('DOMContentLoaded', function() {
            document.getElementById('login').focus();
            
            // Add floating animation to form elements
            const formElements = document.querySelectorAll('form > div');
            formElements.forEach((el, index) => {
                el.style.animationDelay = `${index * 0.1}s`;
                el.classList.add('animate-fadeInUp');
            });
        });
    </script>
</body>
</html>