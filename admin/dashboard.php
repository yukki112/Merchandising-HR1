<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Recruitment Operations</title>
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
        
        .animate-float { animation: float 6s ease-in-out infinite; }
        .animate-fadeInUp { animation: fadeInUp 0.8s ease; }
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

        .status-open { color: #10b981; }
        .status-review { color: #f59e0b; }
        .status-interview { color: #3b82f6; }
        .status-onboarding { color: #8b5cf6; }
        
        .progress-bar {
            height: 6px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 3px;
            overflow: hidden;
        }
        .progress-fill { height: 100%; border-radius: 3px; transition: width 0.5s ease; }
        
        .notification-dot {
            width: 8px; height: 8px; background: #ef4444; border-radius: 50%;
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.2); opacity: 0.7; }
            100% { transform: scale(1); opacity: 1; }
        }
        
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: rgba(255, 255, 255, 0.05); }
        ::-webkit-scrollbar-thumb { background: rgba(255, 255, 255, 0.2); border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: rgba(255, 255, 255, 0.3); }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    <div class="flex h-screen overflow-hidden">
      
        <!-- Include Sidebar -->
        <?php include 'sidebar.php'; ?>
        
        <!-- Main Content -->
        <div class="flex-1 flex flex-col overflow-hidden">
            <!-- Top Header -->
            <header class="glass-effect border-b border-white/10 p-4 sticky top-0 z-40">
                <div class="flex justify-between items-center">
                    <button class="mobile-menu-btn p-2 rounded-lg hover:bg-white/10 transition-all md:hidden" onclick="toggleSidebar()">
                        <i class="fas fa-bars text-xl"></i>
                    </button>
                    
                    <div class="flex items-center gap-3">
                        <h1 class="text-2xl font-bold tracking-tight">Recruitment Dashboard</h1>
                        <span class="text-sm bg-white/10 text-white px-3 py-1 rounded-full border border-white/20">HR Admin</span>
                    </div>
                    
                    <div class="flex items-center gap-4">
                        <!-- Notifications -->
                        <div class="relative">
                            <button class="relative p-2 rounded-lg hover:bg-white/10 transition-all" onclick="toggleNotifications()">
                                <i class="fas fa-bell text-xl"></i>
                                <span class="absolute -top-1 -right-1 notification-dot"></span>
                            </button>
                            <!-- Notifications Dropdown (HR context) -->
                            <div class="absolute right-0 mt-2 w-80 bg-black/95 backdrop-blur-lg border border-white/10 rounded-xl shadow-2xl hidden" id="notificationsDropdown">
                                <div class="p-4 border-b border-white/10">
                                    <div class="font-bold text-lg">Notifications</div>
                                    <div class="text-sm text-white/60">4 new alerts</div>
                                </div>
                                <div class="max-h-80 overflow-y-auto">
                                    <div class="p-4 border-b border-white/10 hover:bg-white/5 cursor-pointer transition-colors">
                                        <div class="flex gap-3">
                                            <div class="w-10 h-10 bg-blue-500/20 rounded-full flex items-center justify-center">
                                                <i class="fas fa-user-plus text-blue-400"></i>
                                            </div>
                                            <div>
                                                <div class="font-medium">New applicant</div>
                                                <div class="text-sm text-white/60">Sarah Chen applied for Senior Developer</div>
                                                <div class="text-xs text-white/40 mt-1">12 min ago</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-4 border-b border-white/10 hover:bg-white/5 cursor-pointer transition-colors">
                                        <div class="flex gap-3">
                                            <div class="w-10 h-10 bg-green-500/20 rounded-full flex items-center justify-center">
                                                <i class="fas fa-check-circle text-green-400"></i>
                                            </div>
                                            <div>
                                                <div class="font-medium">Interview completed</div>
                                                <div class="text-sm text-white/60">Michael Ross - Product Manager</div>
                                                <div class="text-xs text-white/40 mt-1">1 hour ago</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-4 border-b border-white/10 hover:bg-white/5 cursor-pointer transition-colors">
                                        <div class="flex gap-3">
                                            <div class="w-10 h-10 bg-purple-500/20 rounded-full flex items-center justify-center">
                                                <i class="fas fa-file-alt text-purple-400"></i>
                                            </div>
                                            <div>
                                                <div class="font-medium">Performance review due</div>
                                                <div class="text-sm text-white/60">5 reviews pending submission</div>
                                                <div class="text-xs text-white/40 mt-1">yesterday</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-4 hover:bg-white/5 cursor-pointer transition-colors">
                                        <div class="flex gap-3">
                                            <div class="w-10 h-10 bg-amber-500/20 rounded-full flex items-center justify-center">
                                                <i class="fas fa-trophy text-amber-400"></i>
                                            </div>
                                            <div>
                                                <div class="font-medium">Recognition</div>
                                                <div class="text-sm text-white/60">Lisa Wong nominated Emily for "Peer Star"</div>
                                                <div class="text-xs text-white/40 mt-1">2 days ago</div>
                                            </div>
                                        </div>
                                    </div>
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
                            <a href="#" class="px-4 py-2 bg-white text-black rounded-full font-semibold hover:bg-transparent hover:text-white border-2 border-white transition-all hover:-translate-y-1 hover:shadow-[0_10px_30px_rgba(255,255,255,0.2)]">
                                <i class="fas fa-plus mr-2"></i> Post Job
                            </a>
                            <a href="#" class="px-4 py-2 bg-transparent text-white border-2 border-white rounded-full font-semibold hover:bg-white hover:text-black transition-all hover:-translate-y-1">
                                <i class="fas fa-users mr-2"></i> Review
                            </a>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- Main Content Area -->
            <main class="flex-1 overflow-y-auto p-4 md:p-6 bg-gradient-to-b from-black to-[#0a0a0a]">
                <!-- Welcome Banner -->
                <div class="dashboard-card p-6 mb-6 relative overflow-hidden hover-shimmer animate-fadeInUp">
                    <div class="shimmer"></div>
                    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 relative z-10">
                        <div>
                            <h2 class="text-2xl font-bold mb-2 tracking-tight">
                                <span class="gradient-text">Welcome back, Sarah!</span>
                            </h2>
                            <p class="text-white/70">Here’s your hiring snapshot. You have 4 interviews today.</p>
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
                
                <!-- Key Metrics: Open job positions, Active applicants, Upcoming interviews, New hires onboarding -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-6">
                    <!-- Open job positions -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-200">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Open Job Positions</div>
                                <div class="text-3xl font-bold mt-1">24</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-briefcase text-xl"></i>
                            </div>
                        </div>
                        <div class="text-sm">
                            <span class="text-green-400"><i class="fas fa-arrow-up mr-1"></i> 5 new</span>
                            <span class="text-white/60 ml-2">this week</span>
                        </div>
                        <div class="mt-2 text-xs text-white/40">Engineering (12), Sales (6), Marketing (4), Ops (2)</div>
                    </div>
                    
                    <!-- Active applicants -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-300">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Active Applicants</div>
                                <div class="text-3xl font-bold mt-1">187</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-users text-xl"></i>
                            </div>
                        </div>
                        <div class="text-sm">
                            <span class="text-green-400"><i class="fas fa-arrow-up mr-1"></i> +12%</span>
                            <span class="text-white/60 ml-2">vs last week</span>
                        </div>
                        <div class="mt-2 text-xs text-white/40">New: 34 | Screening: 78 | Interview: 75</div>
                    </div>
                    
                    <!-- Upcoming interviews -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-400">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">Upcoming Interviews</div>
                                <div class="text-3xl font-bold mt-1">32</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-calendar-check text-xl"></i>
                            </div>
                        </div>
                        <div class="text-sm">
                            <span class="text-yellow-400"><i class="fas fa-exclamation-circle mr-1"></i> 8 today</span>
                            <span class="text-white/60 ml-2">14 this week</span>
                        </div>
                    </div>
                    
                    <!-- New hires in onboarding -->
                    <div class="dashboard-card p-6 hover-lift animate-fadeInUp delay-500">
                        <div class="flex justify-between items-start mb-4">
                            <div>
                                <div class="text-white/60 text-sm">New Hires (Onboarding)</div>
                                <div class="text-3xl font-bold mt-1">16</div>
                            </div>
                            <div class="w-12 h-12 bg-white/10 rounded-full flex items-center justify-center border border-white/20">
                                <i class="fas fa-user-graduate text-xl"></i>
                            </div>
                        </div>
                        <div class="text-sm">
                            <span class="text-purple-400"><i class="fas fa-arrow-right mr-1"></i> 4 start today</span>
                        </div>
                        <div class="mt-2 text-xs text-white/40">In progress: 11 | Completed: 5</div>
                    </div>
                </div>
                
                <!-- Charts & Performance/Recognition section: Performance review status + Recognition summary -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
                    <!-- Performance review status (chart style) -->
                    <div class="dashboard-card p-6 hover-lift">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold">Performance Review Status</h3>
                            <select class="bg-black border border-white/20 rounded-xl px-3 py-2 text-sm focus:outline-none focus:border-white">
                                <option>Current Quarter</option>
                                <option>Last Quarter</option>
                                <option>Annual</option>
                            </select>
                        </div>
                        <div class="flex flex-col md:flex-row items-center gap-6">
                            <!-- Doughnut style chart (placeholder) -->
                            <div class="relative w-40 h-40">
                                <div class="absolute inset-0 rounded-full border-8 border-transparent" style="border-top-color: #10b981; border-right-color: #f59e0b; border-bottom-color: #3b82f6; border-left-color: #8b5cf6;"></div>
                                <div class="absolute inset-0 flex flex-col items-center justify-center">
                                    <div class="text-2xl font-bold">94</div>
                                    <div class="text-sm text-white/60">Reviews</div>
                                </div>
                            </div>
                            <div class="space-y-3 flex-1">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 bg-green-500 rounded-full"></div>
                                        <span class="text-sm">Completed (42)</span>
                                    </div>
                                    <span class="text-sm text-white/70">45%</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 bg-yellow-500 rounded-full"></div>
                                        <span class="text-sm">In Progress (31)</span>
                                    </div>
                                    <span class="text-sm text-white/70">33%</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 bg-blue-500 rounded-full"></div>
                                        <span class="text-sm">Pending (15)</span>
                                    </div>
                                    <span class="text-sm text-white/70">16%</span>
                                </div>
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="w-3 h-3 bg-purple-500 rounded-full"></div>
                                        <span class="text-sm">Not Started (6)</span>
                                    </div>
                                    <span class="text-sm text-white/70">6%</span>
                                </div>
                                <div class="pt-2 text-xs text-white/40">* 94 out of 130 employees reviewed</div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Recognition activity summary (no emoji, all icons) -->
                    <div class="dashboard-card p-6 hover-lift">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold"><i class="fas fa-award text-amber-400 mr-2"></i> Recognition Activity</h3>
                            <div class="flex items-center gap-2">
                                <button class="text-sm text-white/60 hover:text-white transition-colors">
                                    <i class="fas fa-sync-alt mr-1"></i> This month
                                </button>
                            </div>
                        </div>
                        <div class="space-y-5">
                            <div class="flex items-start gap-4 p-3 bg-white/5 rounded-xl border border-white/10">
                                <div class="w-10 h-10 bg-amber-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-medal text-amber-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Peer to peer - 24</span>
                                        <span class="text-xs text-white/40">+8 vs last week</span>
                                    </div>
                                    <div class="text-sm text-white/70">Most recognized: Emma Watson (7)</div>
                                </div>
                            </div>
                            <div class="flex items-start gap-4 p-3 bg-white/5 rounded-xl border border-white/10">
                                <div class="w-10 h-10 bg-blue-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-star text-blue-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Manager awards - 16</span>
                                        <span class="text-xs text-white/40">this quarter</span>
                                    </div>
                                    <div class="text-sm text-white/70">Top: James Rodriguez (3 awards)</div>
                                </div>
                            </div>
                            <div class="flex items-start gap-4 p-3 bg-white/5 rounded-xl border border-white/10">
                                <div class="w-10 h-10 bg-purple-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-heart text-purple-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Kudos sent - 47</span>
                                        <span class="text-xs text-white/40">+15% MoM</span>
                                    </div>
                                    <div class="text-sm text-white/70">Marketing team leads</div>
                                </div>
                            </div>
                            <div class="flex items-start gap-4 p-3 bg-white/5 rounded-xl border border-white/10">
                                <div class="w-10 h-10 bg-green-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-calendar-alt text-green-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Work anniversaries - 5</span>
                                        <span class="text-xs text-white/40">this month</span>
                                    </div>
                                    <div class="text-sm text-white/70">Celebrate: 3yr, 5yr, 10yr</div>
                                </div>
                            </div>
                            <div class="text-center pt-2">
                                <a href="#" class="text-sm text-white hover:text-white/80 font-medium flex items-center justify-center gap-1">
                                    View full recognition feed <i class="fas fa-arrow-right text-xs"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activity: open positions and applicants preview -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                    <!-- Active job requisitions table -->
                    <div class="dashboard-card p-6 lg:col-span-2 hover-lift">
                        <div class="flex justify-between items-center mb-6">
                            <h3 class="text-lg font-semibold"><i class="fas fa-fire text-orange-400 mr-2"></i> Active Job Requisitions</h3>
                            <a href="#" class="text-white hover:text-white/80 text-sm font-medium flex items-center gap-1">
                                View All <i class="fas fa-arrow-right text-xs"></i>
                            </a>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full">
                                <thead>
                                    <tr class="border-b border-white/10">
                                        <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Position</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Department</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Applicants</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Status</th>
                                        <th class="text-left py-3 px-4 text-sm font-medium text-white/60">Priority</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                                        <td class="py-3 px-4 font-medium">Senior Frontend Dev</td>
                                        <td class="py-3 px-4">Engineering</td>
                                        <td class="py-3 px-4">18</td>
                                        <td class="py-3 px-4">
                                            <span class="status-open font-medium flex items-center gap-1">
                                                <i class="fas fa-circle text-xs"></i> Open
                                            </span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="bg-red-500/20 text-red-400 px-2 py-1 rounded-full text-xs">High</span>
                                        </td>
                                    </tr>
                                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                                        <td class="py-3 px-4 font-medium">Product Manager</td>
                                        <td class="py-3 px-4">Product</td>
                                        <td class="py-3 px-4">9</td>
                                        <td class="py-3 px-4">
                                            <span class="status-interview font-medium flex items-center gap-1">
                                                <i class="fas fa-circle text-xs"></i> Interviewing
                                            </span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="bg-yellow-500/20 text-yellow-400 px-2 py-1 rounded-full text-xs">Medium</span>
                                        </td>
                                    </tr>
                                    <tr class="border-b border-white/5 hover:bg-white/5 transition-colors">
                                        <td class="py-3 px-4 font-medium">Sales Director</td>
                                        <td class="py-3 px-4">Sales</td>
                                        <td class="py-3 px-4">6</td>
                                        <td class="py-3 px-4">
                                            <span class="status-open font-medium flex items-center gap-1">
                                                <i class="fas fa-circle text-xs"></i> Open
                                            </span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="bg-red-500/20 text-red-400 px-2 py-1 rounded-full text-xs">High</span>
                                        </td>
                                    </tr>
                                    <tr class="hover:bg-white/5 transition-colors">
                                        <td class="py-3 px-4 font-medium">HR Business Partner</td>
                                        <td class="py-3 px-4">People</td>
                                        <td class="py-3 px-4">14</td>
                                        <td class="py-3 px-4">
                                            <span class="text-white/60 font-medium flex items-center gap-1">
                                                <i class="fas fa-circle text-xs"></i> On hold
                                            </span>
                                        </td>
                                        <td class="py-3 px-4">
                                            <span class="bg-gray-500/20 text-white/60 px-2 py-1 rounded-full text-xs">Low</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                    
                    <!-- Quick Actions (HR) - icon only -->
                    <div class="dashboard-card p-6 hover-lift">
                        <h3 class="text-lg font-semibold mb-6"><i class="fas fa-bolt text-yellow-400 mr-2"></i> Hiring Actions</h3>
                        <div class="space-y-4">
                            <a href="#" class="flex items-center gap-3 p-4 bg-white/5 rounded-xl border border-white/10 hover:border-white/30 hover:bg-white/10 transition-all group">
                                <div class="w-10 h-10 bg-white/10 rounded-lg flex items-center justify-center group-hover:scale-110 transition-transform">
                                    <i class="fas fa-pen-to-square"></i>
                                </div>
                                <div>
                                    <div class="font-medium">Screen applicants</div>
                                    <div class="text-sm text-white/60">34 new since yesterday</div>
                                </div>
                                <i class="fas fa-arrow-right ml-auto text-white/40 group-hover:text-white transition-colors"></i>
                            </a>
                            <a href="#" class="flex items-center gap-3 p-4 bg-white/5 rounded-xl border border-white/10 hover:border-white/30 hover:bg-white/10 transition-all group">
                                <div class="w-10 h-10 bg-white/10 rounded-lg flex items-center justify-center group-hover:scale-110 transition-transform">
                                    <i class="fas fa-calendar-plus"></i>
                                </div>
                                <div>
                                    <div class="font-medium">Schedule interviews</div>
                                    <div class="text-sm text-white/60">8 pending time slots</div>
                                </div>
                                <i class="fas fa-arrow-right ml-auto text-white/40 group-hover:text-white transition-colors"></i>
                            </a>
                            <a href="#" class="flex items-center gap-3 p-4 bg-white/5 rounded-xl border border-white/10 hover:border-white/30 hover:bg-white/10 transition-all group">
                                <div class="w-10 h-10 bg-white/10 rounded-lg flex items-center justify-center group-hover:scale-110 transition-transform">
                                    <i class="fas fa-file-signature"></i>
                                </div>
                                <div>
                                    <div class="font-medium">Onboarding tasks</div>
                                    <div class="text-sm text-white/60">4 new hires pending docs</div>
                                </div>
                                <i class="fas fa-arrow-right ml-auto text-white/40 group-hover:text-white transition-colors"></i>
                            </a>
                            <a href="#" class="flex items-center gap-3 p-4 bg-white/5 rounded-xl border border-white/10 hover:border-white/30 hover:bg-white/10 transition-all group">
                                <div class="w-10 h-10 bg-white/10 rounded-lg flex items-center justify-center group-hover:scale-110 transition-transform">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                                <div>
                                    <div class="font-medium">Performance reviews</div>
                                    <div class="text-sm text-white/60">21 pending self-assessments</div>
                                </div>
                                <i class="fas fa-arrow-right ml-auto text-white/40 group-hover:text-white transition-colors"></i>
                            </a>
                        </div>
                    </div>
                </div>
                
                <!-- Upcoming interviews & new hires onboarding progress (icons only) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
                    <!-- Today's Interviews list -->
                    <div class="dashboard-card p-6 hover-lift">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold"><i class="fas fa-calendar-day text-blue-400 mr-2"></i> Today's Interviews</h3>
                            <a href="#" class="text-sm text-white/70 hover:text-white">View schedule</a>
                        </div>
                        <div class="space-y-3">
                            <div class="flex items-center justify-between p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-blue-500/20 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user-tie text-blue-400"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Jessica Park</div>
                                        <div class="text-xs text-white/60">UX Designer</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm">10:30 AM</div>
                                    <div class="text-xs text-white/40">with Mike R.</div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-purple-500/20 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user-cog text-purple-400"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">David Kim</div>
                                        <div class="text-xs text-white/60">DevOps</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm">1:15 PM</div>
                                    <div class="text-xs text-white/40">with Sarah</div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-green-500/20 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user-tie text-green-400"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Carlos Mendez</div>
                                        <div class="text-xs text-white/60">Account Executive</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm">3:00 PM</div>
                                    <div class="text-xs text-white/40">with Lisa</div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-amber-500/20 rounded-full flex items-center justify-center">
                                        <i class="fas fa-user-chart text-amber-400"></i>
                                    </div>
                                    <div>
                                        <div class="font-medium">Aisha Khan</div>
                                        <div class="text-xs text-white/60">Data Analyst</div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm">4:30 PM</div>
                                    <div class="text-xs text-white/40">with James</div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Onboarding progress list (icons only) -->
                    <div class="dashboard-card p-6 hover-lift">
                        <div class="flex justify-between items-center mb-4">
                            <h3 class="text-lg font-semibold"><i class="fas fa-user-plus text-indigo-400 mr-2"></i> Onboarding Progress</h3>
                            <span class="text-white/60 text-sm">16 active</span>
                        </div>
                        <div class="space-y-4">
                            <div class="flex items-center gap-3 p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="w-10 h-10 bg-indigo-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user-check text-indigo-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Alex Morgan</span>
                                        <span class="text-xs text-green-400">85%</span>
                                    </div>
                                    <div class="text-xs text-white/60">Frontend Dev - Day 3</div>
                                    <div class="progress-bar mt-2 w-full">
                                        <div class="progress-fill bg-green-500" style="width: 85%"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="w-10 h-10 bg-indigo-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user-check text-indigo-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Taylor Swift</span>
                                        <span class="text-xs text-yellow-400">60%</span>
                                    </div>
                                    <div class="text-xs text-white/60">Marketing - Day 1</div>
                                    <div class="progress-bar mt-2 w-full">
                                        <div class="progress-fill bg-yellow-500" style="width: 60%"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="w-10 h-10 bg-indigo-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user-graduate text-indigo-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Jordan Lee</span>
                                        <span class="text-xs text-green-400">100%</span>
                                    </div>
                                    <div class="text-xs text-white/60">Sales - Completed</div>
                                    <div class="progress-bar mt-2 w-full">
                                        <div class="progress-fill bg-green-500" style="width: 100%"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 p-3 bg-white/5 rounded-lg border border-white/10">
                                <div class="w-10 h-10 bg-indigo-500/20 rounded-full flex items-center justify-center">
                                    <i class="fas fa-user-clock text-indigo-400"></i>
                                </div>
                                <div class="flex-1">
                                    <div class="flex justify-between">
                                        <span class="font-medium">Casey Park</span>
                                        <span class="text-xs text-blue-400">30%</span>
                                    </div>
                                    <div class="text-xs text-white/60">Data - pending IT</div>
                                    <div class="progress-bar mt-2 w-full">
                                        <div class="progress-fill bg-blue-500" style="width: 30%"></div>
                                    </div>
                                </div>
                            </div>
                            <div class="text-center pt-2">
                                <a href="#" class="text-sm text-white hover:text-white/80 font-medium flex items-center justify-center gap-1">
                                    Manage onboarding <i class="fas fa-arrow-right text-xs"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Footer inside main (as reference) -->
                <footer class="mt-6 p-4 border-t border-white/10 text-sm text-white/60 glass-effect rounded-2xl">
                    <div class="max-w-7xl mx-auto flex flex-col md:flex-row justify-between items-center gap-4">
                        <div class="flex items-center gap-3">
                            <span class="font-bold tracking-wider">RECRUIT SUITE</span>
                            <span class="hidden sm:inline">•</span>
                            <span class="hidden sm:inline">v3.2.0 • Last sync: Today, 10:30 AM</span>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="hidden md:inline">24 Open Jobs • 187 Applicants • 16 Onboarding</span>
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
        function scrollToTop() { window.scrollTo({ top: 0, behavior: 'smooth' }); }
        
        // Add hover effects (simulate real-time)
        document.addEventListener('DOMContentLoaded', function() {
            // Simulate progress bar updates
            setInterval(() => {
                const progressBars = document.querySelectorAll('.progress-fill');
                progressBars.forEach(bar => {
                    if (bar.style.width !== '100%' && bar.style.width !== '0%' && bar.style.width !== '0px') {
                        let current = parseInt(bar.style.width) || 30;
                        if (current < 95) {
                            let newWidth = Math.min(100, current + Math.floor(Math.random() * 5));
                            bar.style.width = `${newWidth}%`;
                            let percentSpan = bar.closest('.flex-1')?.querySelector('.text-xs.text-green-400, .text-xs.text-yellow-400, .text-xs.text-blue-400');
                            if (percentSpan) percentSpan.innerText = `${newWidth}%`;
                        }
                    }
                });
            }, 10000);
        });
        
        // dummy function for sidebar toggle (if needed)
        function toggleSidebar() { alert('Sidebar toggle - integrate with your sidebar'); }
    </script>
</body>
</html>