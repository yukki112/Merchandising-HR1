<?php
// register.php
require_once 'config/database.php';

$message = '';
$messageType = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize inputs
    $username = sanitize($_POST['username']);
    $email = sanitize($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $full_name = sanitize($_POST['full_name']);
    $company_name = sanitize($_POST['company_name']);
    $phone = sanitize($_POST['phone']);
    $role = sanitize($_POST['role']);

    // Validate
    if ($password !== $confirm_password) {
        $message = "Passwords do not match!";
        $messageType = "error";
    } else {
        // Hash password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Insert into database
        $database = new Database();
        $db = $database->connect();

        $query = "INSERT INTO users (username, email, password, full_name, company_name, role, phone) 
                  VALUES (:username, :email, :password, :full_name, :company_name, :role, :phone)";
        
        $stmt = $db->prepare($query);
        
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindParam(':full_name', $full_name);
        $stmt->bindParam(':company_name', $company_name);
        $stmt->bindParam(':role', $role);
        $stmt->bindParam(':phone', $phone);

        try {
            if ($stmt->execute()) {
                $message = "Registration successful! You can now login.";
                $messageType = "success";
            } else {
                $message = "Registration failed. Please try again.";
                $messageType = "error";
            }
        } catch(PDOException $e) {
            if ($e->errorInfo[1] == 1062) {
                $message = "Username or email already exists!";
            } else {
                $message = "Database error: " . $e->getMessage();
            }
            $messageType = "error";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SFOS | Register</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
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
        
        .animate-fadeInUp {
            animation: fadeInUp 0.8s ease;
        }
        
        .glass-effect {
            backdrop-filter: blur(10px);
            background: rgba(0, 0, 0, 0.95);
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
        
        select option {
            background: black;
            color: white;
        }
    </style>
</head>
<body class="bg-black text-white">
    <!-- Simple Header -->
    <header class="fixed top-0 w-full z-50 glass-effect border-b border-white/10">
        <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex justify-between items-center">
            <div class="flex items-center gap-3">
                <img src="../assets/logonobg.png" alt="Logo" class="h-10 w-auto">
                <span class="text-xl font-bold">SFOS</span>
            </div>
            <a href="login.php" class="px-4 py-2 border border-white/30 rounded-lg hover:bg-white/10 transition-all text-sm">
                Back to Login
            </a>
        </nav>
    </header>

    <!-- Registration Form -->
    <main class="min-h-screen flex items-center justify-center px-4 py-24">
        <div class="w-full max-w-md animate-fadeInUp">
            <div class="bg-white/5 border border-white/10 rounded-2xl p-8 backdrop-blur-sm">
                <h1 class="text-2xl font-bold text-center mb-2">Create Account</h1>
                <p class="text-white/60 text-center text-sm mb-8">Register a new admin account</p>

                <?php if ($message): ?>
                <div class="mb-6 p-4 rounded-lg <?php echo $messageType === 'success' ? 'bg-green-500/20 border border-green-500/50' : 'bg-red-500/20 border border-red-500/50'; ?>">
                    <p class="text-sm text-center <?php echo $messageType === 'success' ? 'text-green-300' : 'text-red-300'; ?>">
                        <?php echo $message; ?>
                    </p>
                </div>
                <?php endif; ?>

                <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" class="space-y-5">
                    <!-- Username -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Username</label>
                        <input type="text" name="username" required 
                               class="w-full px-4 py-3 input-field rounded-lg text-white placeholder-white/50"
                               placeholder="Choose a username">
                    </div>

                    <!-- Email -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Email</label>
                        <input type="email" name="email" required 
                               class="w-full px-4 py-3 input-field rounded-lg text-white placeholder-white/50"
                               placeholder="your@email.com">
                    </div>

                    <!-- Full Name -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Full Name</label>
                        <input type="text" name="full_name" required 
                               class="w-full px-4 py-3 input-field rounded-lg text-white placeholder-white/50"
                               placeholder="Enter your full name">
                    </div>

                    <!-- Company Name -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Company Name</label>
                        <input type="text" name="company_name" 
                               class="w-full px-4 py-3 input-field rounded-lg text-white placeholder-white/50"
                               placeholder="Your company (optional)">
                    </div>

                    <!-- Phone -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Phone Number</label>
                        <input type="tel" name="phone" 
                               class="w-full px-4 py-3 input-field rounded-lg text-white placeholder-white/50"
                               placeholder="0998 431 9585">
                    </div>

                    <!-- Role -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Role</label>
                        <select name="role" required 
                                class="w-full px-4 py-3 input-field rounded-lg text-white">
                            <option value="admin">Admin</option>
                            <option value="merchandiser">Merchandiser</option>
                            <option value="store_manager">Store Manager</option>
                            <option value="procurement_officer">Procurement Officer</option>
                        </select>
                    </div>

                    <!-- Password -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Password</label>
                        <input type="password" name="password" required 
                               class="w-full px-4 py-3 input-field rounded-lg text-white"
                               placeholder="Choose a password">
                    </div>

                    <!-- Confirm Password -->
                    <div>
                        <label class="block text-sm font-medium mb-2">Confirm Password</label>
                        <input type="password" name="confirm_password" required 
                               class="w-full px-4 py-3 input-field rounded-lg text-white"
                               placeholder="Re-enter password">
                    </div>

                    <!-- Submit Button -->
                    <button type="submit" 
                            class="w-full mt-6 px-6 py-3.5 bg-white text-black rounded-full font-semibold hover:scale-[1.02] hover:shadow-[0_10px_30px_rgba(255,255,255,0.2)] transition-all relative overflow-hidden group">
                        <span class="relative z-10">Register Account</span>
                        <div class="absolute inset-0 bg-gradient-to-r from-transparent via-black/10 to-transparent transform -translate-x-full group-hover:translate-x-full transition-transform duration-1000"></div>
                    </button>
                </form>

                <!-- Note -->
                <p class="mt-6 text-center text-xs text-white/40">
                    This registration page is for initial setup only.<br>
                    <span class="text-white/60">You can delete this file after creating your account.</span>
                </p>
            </div>
        </div>
    </main>
</body>
</html>