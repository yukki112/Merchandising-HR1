<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SFOS Fashion | Modern & Classical Collections</title>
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
            transform: translateY(-8px);
        }
        
        .shimmer {
            position: absolute;
            width: 100%;
            height: 100%;
            background: linear-gradient(45deg, transparent 30%, rgba(255, 255, 255, 0.03) 50%, transparent 70%);
            transform: translateX(-100%);
            transition: transform 0.6s;
        }
        
        .hover-shimmer:hover .shimmer {
            transform: translateX(100%);
        }
        
        .tab-content {
            display: none;
            animation: fadeIn 0.5s ease;
            padding-top: 80px;
        }
        
        .tab-content.active {
            display: block;
        }
        
        .tab-btn {
            transition: all 0.3s ease;
        }
        
        .tab-btn.active {
            color: white;
            font-weight: 600;
        }
        
        .tab-btn.active span {
            width: 100%;
        }
        
        select option {
            background: black;
            color: white;
        }
        
        main {
            margin-top: 20px;
        }
        
        @media (max-width: 768px) {
            .tab-content {
                padding-top: 70px;
            }
            main {
                margin-top: 70px;
            }
        }

        /* Black theme collection cards - PURE BLACK UI */
        .collection-card {
            background: #0a0a0a;
            border: 1px solid rgba(255, 255, 255, 0.05);
            transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 10px 30px -15px rgba(0, 0, 0, 0.5);
        }
        
        .collection-card:hover {
            border-color: rgba(255, 255, 255, 0.12);
            background: #0c0c0c;
            box-shadow: 0 20px 40px -15px rgba(0, 0, 0, 0.8);
        }
        
        /* NO COLOR GRADIENTS - pure black UI */
        .card-overlay {
            background: rgba(0, 0, 0, 0.2);
            pointer-events: none;
        }
        
        .modern-card:hover .card-overlay,
        .classical-card:hover .card-overlay {
            background: rgba(255, 255, 255, 0.02);
        }
        
        .check-icon {
            filter: drop-shadow(0 2px 4px rgba(0,0,0,0.5));
        }
        
        .collection-svg-illustration {
            filter: drop-shadow(0 10px 15px rgba(0,0,0,0.5));
        }
        
        /* Collection badges - PURE BLACK theme, no color gradients */
        .collection-badge {
            position: absolute;
            top: 1rem;
            right: 1rem;
            padding: 0.4rem 1rem;
            border-radius: 9999px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            z-index: 20;
            background: rgba(10, 10, 10, 0.9);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: rgba(255, 255, 255, 0.9);
        }
        
        /* NO COLORED BORDERS - all white/grey */
        .badge-modern, .badge-classical {
            border-color: rgba(255, 255, 255, 0.15);
            box-shadow: none;
        }
        
        /* Feature list styling - pure black theme */
        .feature-list {
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(255, 255, 255, 0.03);
            border-radius: 1rem;
        }
        
        /* Explore buttons - PURE BLACK theme, no color */
        .explore-btn {
            background: rgba(0, 0, 0, 0.7);
            border: 1px solid rgba(255, 255, 255, 0.15);
            color: white;
            backdrop-filter: blur(4px);
            transition: all 0.3s ease;
        }
        
        .explore-btn:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.3);
            box-shadow: 0 0 25px rgba(255, 255, 255, 0.05);
        }
        
        /* Card content - black theme */
        .card-content {
            background: transparent;
            position: relative;
            z-index: 10;
        }
        
        /* Section background - pure black */
        .collections-section {
            background: #000000;
            position: relative;
        }
        
        /* Text colors - pure black theme, white/grey only */
        .collection-title {
            color: white;
            font-weight: 700;
        }
        
        .collection-subtitle {
            color: rgba(255, 255, 255, 0.7);
        }
        
        .feature-text {
            color: rgba(255, 255, 255, 0.8);
        }
        
        .feature-text-light {
            color: rgba(255, 255, 255, 0.6);
        }
        
        /* Border accents - pure white/grey, no color */
        .border-accent {
            border-left-color: rgba(255, 255, 255, 0.3);
        }
        
        /* SVG styles - pure white, no color */
        .collection-svg-illustration svg {
            opacity: 0.7;
        }
        
        .collection-svg-illustration svg rect,
        .collection-svg-illustration svg circle,
        .collection-svg-illustration svg ellipse,
        .collection-svg-illustration svg path,
        .collection-svg-illustration svg line,
        .collection-svg-illustration svg polygon {
            stroke: rgba(255, 255, 255, 0.6);
        }
        
        .collection-svg-illustration svg rect[fill*="url"],
        .collection-svg-illustration svg circle[fill*="url"],
        .collection-svg-illustration svg ellipse[fill*="url"] {
            fill: rgba(255, 255, 255, 0.05);
        }
        
        .collection-svg-illustration svg polygon[fill*="rgba"] {
            fill: rgba(255, 255, 255, 0.05);
        }
        
        /* Checkmark colors - white/grey only */
        .check-icon {
            color: rgba(255, 255, 255, 0.5);
        }
        
        /* Collection indicator dots - white/grey only */
        .collection-dot {
            width: 8px;
            height: 8px;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            display: inline-block;
        }
        
        .collection-dot.modern {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .collection-dot.classical {
            background: rgba(255, 255, 255, 0.3);
        }
    </style>
</head>
<body class="bg-black text-white overflow-x-hidden">
    
    <header id="header" class="fixed top-0 w-full z-50 glass-effect border-b border-white/10 transition-all duration-300">
        <nav class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-4 flex justify-between items-center">
            <!-- Logo and Brand Name -->
            <div class="flex items-center gap-2 sm:gap-3">
                <img src="assets/logonobg.png" alt="SFOS Logo" class="h-8 sm:h-10 md:h-12 w-auto">
                <span class="text-lg sm:text-xl md:text-2xl font-bold tracking-wider text-white">SFOS</span>
            </div>
            
            <!-- Desktop Navigation -->
            <div class="flex items-center gap-6 md:gap-8">
                <ul class="hidden md:flex space-x-8">
                    <li>
                        <button onclick="switchTab('home')" class="tab-btn text-white/80 hover:text-white transition-colors relative group">
                            Home
                            <span class="absolute -bottom-1 left-0 w-0 h-0.5 bg-white transition-all group-hover:w-full"></span>
                        </button>
                    </li>
                    <li>
                        <button onclick="switchTab('collections')" class="tab-btn text-white/80 hover:text-white transition-colors relative group">
                            Collections
                            <span class="absolute -bottom-1 left-0 w-0 h-0.5 bg-white transition-all group-hover:w-full"></span>
                        </button>
                    </li>
                    <li>
                        <button onclick="switchTab('shop')" class="tab-btn text-white/80 hover:text-white transition-colors relative group">
                            Shop
                            <span class="absolute -bottom-1 left-0 w-0 h-0.5 bg-white transition-all group-hover:w-full"></span>
                        </button>
                    </li>
                    <li>
                        <button onclick="switchTab('contact')" class="tab-btn text-white/80 hover:text-white transition-colors relative group">
                            Contact
                            <span class="absolute -bottom-1 left-0 w-0 h-0.5 bg-white transition-all group-hover:w-full"></span>
                        </button>
                    </li>
                </ul>
                
                <!-- Login Button -->
                <button onclick="window.location.href='auth/login.php'" class="flex items-center gap-1.5 sm:gap-2 px-4 sm:px-6 py-2.5 sm:py-3 border border-white/20 bg-black/50 backdrop-blur-sm rounded-full font-semibold hover:bg-white hover:text-black hover:border-white transition-all hover:scale-105 text-sm sm:text-base">
    <svg width="16" height="16" class="sm:w-5 sm:h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"></path>
        <polyline points="10 17 15 12 10 7"></polyline>
        <line x1="15" y1="12" x2="3" y2="12"></line>
    </svg>
    <span class="hidden xs:inline sm:inline">Login</span>
</button>
                
                <!-- Mobile Menu Button -->
                <button id="mobileMenuBtn" class="md:hidden text-white">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"></path>
                    </svg>
                </button>
            </div>
        </nav>
        
        <!-- Mobile Menu -->
        <div id="mobileMenu" class="hidden md:hidden border-t border-white/10 bg-black/95 backdrop-blur-sm">
            <ul class="px-4 py-4 space-y-4">
                <li><button onclick="switchTab('home')" class="block text-white/80 hover:text-white w-full text-left py-2">Home</button></li>
                <li><button onclick="switchTab('collections')" class="block text-white/80 hover:text-white w-full text-left py-2">Collections</button></li>
                <li><button onclick="switchTab('shop')" class="block text-white/80 hover:text-white w-full text-left py-2">Shop</button></li>
                <li><button onclick="switchTab('contact')" class="block text-white/80 hover:text-white w-full text-left py-2">Contact</button></li>
            </ul>
        </div>
    </header>

    <!-- Main Content -->
    <main>
        <!-- Home Tab -->
        <section id="home-tab" class="tab-content active min-h-screen">
            <!-- Hero Section -->
            <section class="min-h-screen flex items-center justify-center relative overflow-hidden pt-8 pb-12 sm:pb-16 px-4 sm:px-6 lg:px-8 bg-black">
                <div class="absolute inset-0 bg-gradient-to-b from-black to-[#000000]"></div>
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_50%_50%,rgba(255,255,255,0.02)_0%,transparent_70%)]"></div>
                
                <div class="max-w-7xl mx-auto grid md:grid-cols-2 gap-8 sm:gap-12 items-center relative z-10 w-full">
                    <div class="text-center md:text-left">
                        <h1 class="text-3xl sm:text-4xl md:text-5xl lg:text-6xl xl:text-7xl font-extrabold leading-tight mb-4 sm:mb-6 tracking-tight animate-fadeInUp">
                            <span class="gradient-text">Redefine Your Style</span>
                        </h1>
                        <p class="text-base sm:text-lg md:text-xl lg:text-2xl text-white/60 mb-6 sm:mb-8 leading-relaxed animate-fadeInUp delay-200">
                            Discover premium fashion that speaks to your individuality. From timeless classics to cutting-edge trends, elevate your wardrobe with curated collections designed for the modern trendsetter.
                        </p>
                        <div class="flex flex-col sm:flex-row gap-3 sm:gap-4 justify-center md:justify-start animate-fadeInUp delay-400">
                            <button onclick="switchTab('shop')" class="px-6 sm:px-8 py-3 sm:py-4 bg-white text-black rounded-full font-semibold hover:bg-transparent hover:text-white border-2 border-white transition-all hover:-translate-y-1 hover:shadow-[0_10px_30px_rgba(255,255,255,0.1)] text-sm sm:text-base">
                                Shop Now
                            </button>
                            <button onclick="switchTab('collections')" class="px-6 sm:px-8 py-3 sm:py-4 bg-transparent text-white border-2 border-white/30 rounded-full font-semibold hover:bg-white hover:text-black hover:border-white transition-all hover:-translate-y-1 text-sm sm:text-base">
                                View Collections
                            </button>
                        </div>
                    </div>
                    
                    <div class="flex justify-center animate-fadeIn delay-300 order-first md:order-last">
                        <img src="assets/logonobg.png" alt="SFOS Logo" class="w-48 sm:w-64 md:w-80 lg:w-96 h-auto animate-float opacity-90">
                    </div>
                </div>
            </section>
            
            <!-- Quick Stats -->
            <section class="py-12 sm:py-16 px-4 sm:px-6 lg:px-8 bg-black">
                <div class="max-w-7xl mx-auto">
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-6 sm:gap-8">
                        <div class="text-center">
                            <div class="text-3xl sm:text-4xl lg:text-5xl font-bold mb-2 text-white">1000+</div>
                            <div class="text-sm sm:text-base text-white/50">Premium Pieces</div>
                        </div>
                        <div class="text-center">
                            <div class="text-3xl sm:text-4xl lg:text-5xl font-bold mb-2 text-white">50K+</div>
                            <div class="text-sm sm:text-base text-white/50">Happy Customers</div>
                        </div>
                        <div class="text-center">
                            <div class="text-3xl sm:text-4xl lg:text-5xl font-bold mb-2 text-white">5★</div>
                            <div class="text-sm sm:text-base text-white/50">Customer Rating</div>
                        </div>
                        <div class="text-center">
                            <div class="text-3xl sm:text-4xl lg:text-5xl font-bold mb-2 text-white">24/7</div>
                            <div class="text-sm sm:text-base text-white/50">Support</div>
                        </div>
                    </div>
                </div>
            </section>
        </section>

        <!-- COLLECTIONS TAB - PURE BLACK UI, NO COLOR GRADIENTS -->
        <section id="collections-tab" class="tab-content">
            <section class="py-16 sm:py-20 lg:py-24 px-4 sm:px-6 lg:px-8 collections-section relative min-h-screen bg-black">
                <div class="max-w-7xl mx-auto relative z-10">
                    <!-- Section Header - Black theme -->
                    <div class="text-center mb-12 sm:mb-16">
                        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold mb-3 sm:mb-4 tracking-tight text-white">Signature Collections</h2>
                        <p class="text-lg sm:text-xl text-white/50">Two distinct expressions of style. Choose your narrative.</p>
                    </div>

                    <!-- COLLECTION CARDS - PURE BLACK UI, NO COLOR GRADIENTS -->
                    <div class="grid md:grid-cols-2 gap-8 lg:gap-12">
                        
                        <!-- ========== MODERN COLLECTION ========== -->
                        <!-- PURE BLACK UI - NO BLUE/PURPLE GRADIENTS -->
                        <div class="modern-card collection-card relative rounded-3xl overflow-hidden hover-lift transition-all duration-500">
                            <!-- Pure black overlay - no color gradient -->
                            <div class="absolute inset-0 card-overlay transition-all duration-700"></div>
                            
                            <!-- Collection Badge - Pure black UI -->
                            <div class="collection-badge badge-modern">
                                Modern Collection
                            </div>
                            
                            <div class="relative p-6 sm:p-8 lg:p-10 flex flex-col h-full card-content">
                                <!-- Unique SVG Illustration - Pure white, no color -->
                                <div class="flex justify-center mb-6 collection-svg-illustration">
                                    <svg width="220" height="160" viewBox="0 0 220 160" fill="none" xmlns="http://www.w3.org/2000/svg" class="w-full max-w-[200px] sm:max-w-[220px] h-auto">
                                        <!-- Geometric abstract design - Pure white, no color -->
                                        <rect x="30" y="30" width="45" height="80" rx="4" stroke="rgba(255,255,255,0.6)" stroke-width="1.2" stroke-dasharray="4 3" fill="rgba(255,255,255,0.03)" />
                                        <rect x="95" y="15" width="50" height="100" rx="8" stroke="rgba(255,255,255,0.6)" stroke-width="1.5" fill="rgba(255,255,255,0.03)" />
                                        <circle cx="170" cy="70" r="28" stroke="rgba(255,255,255,0.6)" stroke-width="1.2" fill="rgba(255,255,255,0.03)" />
                                        <path d="M35 125 L75 135 L115 115 L155 135 L190 110" stroke="rgba(255,255,255,0.5)" stroke-width="1.2" stroke-dasharray="5 3" />
                                        <line x1="20" y1="10" x2="200" y2="10" stroke="rgba(255,255,255,0.4)" stroke-width="0.8" stroke-dasharray="3 5" />
                                        <polygon points="195,35 205,50 185,50" stroke="rgba(255,255,255,0.6)" stroke-width="1" fill="rgba(255,255,255,0.03)" />
                                        <polygon points="15,50 25,65 5,65" stroke="rgba(255,255,255,0.6)" stroke-width="1" fill="rgba(255,255,255,0.03)" />
                                    </svg>
                                </div>
                                
                                <!-- Collection Title and Description - Pure black UI -->
                                <h3 class="text-2xl sm:text-3xl font-bold mb-3 collection-title flex items-center gap-2">
                                    Modern Collection
                                    <span class="text-xs bg-white/5 border border-white/10 px-3 py-1 rounded-full font-light text-white/70">contemporary</span>
                                </h3>
                                
                                <p class="text-white/80 text-base sm:text-lg mb-4 font-medium border-l-4 border-accent pl-3">
                                    Contemporary designs with clean lines
                                </p>
                                
                                <!-- Features List with Checkmarks - Pure black UI, white checkmarks -->
                                <ul class="space-y-3 mb-6 sm:mb-8 text-sm sm:text-base feature-list p-4">
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Minimalist aesthetics</span> <span class="text-white/60">– clean, uncluttered, pure form</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Innovative fabrics</span> <span class="text-white/60">– sustainable, tech-infused textiles</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Geometric patterns</span> <span class="text-white/60">– bold, structured, architectural</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Urban streetwear influence</span> <span class="text-white/60">– edge, comfort, attitude</span></span>
                                    </li>
                                </ul>
                                
                                <!-- Explore Button - Pure black UI, no color -->
                                <div class="mt-auto">
                                    <button onclick="switchTab('shop')" class="w-full sm:w-auto px-8 py-4 explore-btn rounded-full font-semibold transition-all duration-300 flex items-center justify-center gap-2 group/btn">
                                        <span>Explore Modern Styles</span>
                                        <svg class="w-4 h-4 transition-transform group-hover/btn:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- ========== CLASSICAL COLLECTION ========== -->
                        <!-- PURE BLACK UI - NO AMBER/GOLD GRADIENTS -->
                        <div class="classical-card collection-card relative rounded-3xl overflow-hidden hover-lift transition-all duration-500">
                            <!-- Pure black overlay - no color gradient -->
                            <div class="absolute inset-0 card-overlay transition-all duration-700"></div>
                            
                            <!-- Collection Badge - Pure black UI -->
                            <div class="collection-badge badge-classical">
                                Classical Collection
                            </div>
                            
                            <div class="relative p-6 sm:p-8 lg:p-10 flex flex-col h-full card-content">
                                <!-- Unique SVG Illustration - Pure white, no color -->
                                <div class="flex justify-center mb-6 collection-svg-illustration">
                                    <svg width="220" height="160" viewBox="0 0 220 160" fill="none" xmlns="http://www.w3.org/2000/svg" class="w-full max-w-[200px] sm:max-w-[220px] h-auto">
                                        <!-- Classical motifs - Pure white, no color -->
                                        <rect x="35" y="45" width="55" height="70" rx="3" stroke="rgba(255,255,255,0.6)" stroke-width="1" fill="rgba(255,255,255,0.03)" />
                                        <path d="M110 30 L125 10 L140 30 L125 50 Z" stroke="rgba(255,255,255,0.6)" stroke-width="1" fill="rgba(255,255,255,0.03)" />
                                        <ellipse cx="170" cy="80" rx="22" ry="30" stroke="rgba(255,255,255,0.6)" stroke-width="1" fill="rgba(255,255,255,0.03)" />
                                        <line x1="40" y1="120" x2="95" y2="120" stroke="rgba(255,255,255,0.5)" stroke-width="1.2" stroke-dasharray="4 2" />
                                        <line x1="40" y1="130" x2="85" y2="130" stroke="rgba(255,255,255,0.5)" stroke-width="1.2" stroke-dasharray="4 2" />
                                        <path d="M125 115 L155 130 L185 110" stroke="rgba(255,255,255,0.5)" stroke-width="1.2" />
                                        <path d="M60 20 L80 8 L100 20" stroke="rgba(255,255,255,0.5)" stroke-width="0.8" fill="rgba(255,255,255,0.02)" />
                                        <rect x="15" y="80" width="12" height="40" rx="2" stroke="rgba(255,255,255,0.4)" stroke-width="0.6" fill="rgba(255,255,255,0.01)" />
                                    </svg>
                                </div>
                                
                                <!-- Collection Title and Description - Pure black UI -->
                                <h3 class="text-2xl sm:text-3xl font-bold mb-3 collection-title flex items-center gap-2">
                                    Classical Collection
                                    <span class="text-xs bg-white/5 border border-white/10 px-3 py-1 rounded-full font-light text-white/70">heritage</span>
                                </h3>
                                
                                <p class="text-white/80 text-base sm:text-lg mb-4 font-medium border-l-4 border-accent pl-3">
                                    Timeless elegance and sophistication
                                </p>
                                
                                <!-- Features List with Checkmarks - Pure black UI, white checkmarks -->
                                <ul class="space-y-3 mb-6 sm:mb-8 text-sm sm:text-base feature-list p-4">
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Traditional tailoring</span> <span class="text-white/60">– masterful cuts, impeccable fit</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Luxurious natural fabrics</span> <span class="text-white/60">– wool, silk, cashmere</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Refined color palettes</span> <span class="text-white/60">– earth tones, navy, cream</span></span>
                                    </li>
                                    <li class="flex items-start gap-3">
                                        <svg class="w-5 h-5 text-white/50 flex-shrink-0 mt-0.5 check-icon" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/>
                                        </svg>
                                        <span><span class="font-bold text-white/90">Heritage-inspired designs</span> <span class="text-white/60">– archives reimagined</span></span>
                                    </li>
                                </ul>
                                
                                <!-- Explore Button - Pure black UI, no color -->
                                <div class="mt-auto">
                                    <button onclick="switchTab('shop')" class="w-full sm:w-auto px-8 py-4 explore-btn rounded-full font-semibold transition-all duration-300 flex items-center justify-center gap-2 group/btn">
                                        <span>Explore Classical Styles</span>
                                        <svg class="w-4 h-4 transition-transform group-hover/btn:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Collection note - Pure black UI, no color dots -->
                    <div class="mt-16 text-center text-white/40 text-sm border-t border-white/5 pt-8">
                        <p class="flex items-center justify-center gap-4">
                            <span class="flex items-center gap-2"><span class="collection-dot"></span> Modern Collection – Contemporary</span>
                            <span class="flex items-center gap-2"><span class="collection-dot"></span> Classical Collection – Heritage</span>
                        </p>
                        <p class="mt-2 text-white/30">Hover to experience subtle elevation</p>
                    </div>
                </div>
            </section>
        </section>

        <!-- Shop Tab - PHP Currency, Black theme -->
        <section id="shop-tab" class="tab-content">
            <section class="py-16 sm:py-20 lg:py-24 px-4 sm:px-6 lg:px-8 min-h-screen bg-black">
                <div class="max-w-7xl mx-auto">
                    <div class="text-center mb-12 sm:mb-16">
                        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold mb-3 sm:mb-4 tracking-tight text-white">Shop Collections</h2>
                        <p class="text-lg sm:text-xl text-white/50">Premium fashion</p>
                    </div>
                    
                    <!-- Filter Tabs - Black theme -->
                    <div class="flex flex-wrap justify-center gap-2 sm:gap-4 mb-8 sm:mb-12">
                        <button onclick="filterProducts('all')" class="filter-btn px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base rounded-full font-medium transition-all border border-white/10 bg-white text-black hover:bg-white/90">
                            All Items
                        </button>
                        <button onclick="filterProducts('women')" class="filter-btn px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base rounded-full font-medium transition-all border border-white/10 bg-black/50 text-white/70 hover:bg-white hover:text-black">
                            Women
                        </button>
                        <button onclick="filterProducts('men')" class="filter-btn px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base rounded-full font-medium transition-all border border-white/10 bg-black/50 text-white/70 hover:bg-white hover:text-black">
                            Men
                        </button>
                        <button onclick="filterProducts('accessories')" class="filter-btn px-4 sm:px-6 py-2 sm:py-3 text-sm sm:text-base rounded-full font-medium transition-all border border-white/10 bg-black/50 text-white/70 hover:bg-white hover:text-black">
                            Accessories
                        </button>
                    </div>
                    
                    <!-- Products Grid - Black theme -->
                    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6 sm:gap-8">
                        <!-- Product 1 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="women">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <span class="absolute top-3 sm:top-4 right-3 sm:right-4 px-3 sm:px-4 py-1.5 sm:py-2 bg-white/10 backdrop-blur-sm text-white text-xs font-bold rounded-full uppercase border border-white/20">New</span>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <path d="M30 30 L30 80 L50 90 L70 80 L70 30 L50 20 Z" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="30" y1="40" x2="70" y2="40" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <line x1="30" y1="50" x2="70" y2="50" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Women's Collection</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Elegant Evening Dress</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Timeless sophistication meets modern design.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">₱16,999.00</div>
                                <button onclick="showProductDetails('Elegant Evening Dress')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                        
                        <!-- Product 2 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="men">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <rect x="25" y="25" width="50" height="60" rx="3" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="35" y1="35" x2="65" y2="35" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <line x1="35" y1="45" x2="55" y2="45" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <circle cx="50" cy="60" r="8" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Men's Collection</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Tailored Suit Jacket</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Premium wool blend with impeccable fit.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">₱32,999.00</div>
                                <button onclick="showProductDetails('Tailored Suit Jacket')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                        
                        <!-- Product 3 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="women">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <span class="absolute top-3 sm:top-4 right-3 sm:right-4 px-3 sm:px-4 py-1.5 sm:py-2 bg-white/10 backdrop-blur-sm text-white text-xs font-bold rounded-full uppercase border border-white/20">Sale</span>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <circle cx="50" cy="50" r="30" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <path d="M50 20 L60 45 L50 50 L40 45 Z" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="40" y1="55" x2="60" y2="55" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Women's Collection</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Designer Silk Blouse</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Luxurious silk fabric with elegant draping.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">
                                    <span class="line-through text-white/30 text-lg mr-2">₱10,999.00</span>
                                    ₱8,499.00
                                </div>
                                <button onclick="showProductDetails('Designer Silk Blouse')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                        
                        <!-- Product 4 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="accessories">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <rect x="35" y="40" width="30" height="20" rx="2" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="35" y1="45" x2="65" y2="45" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <circle cx="50" cy="30" r="5" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Accessories</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Leather Handbag</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Handcrafted Italian leather.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">₱22,999.00</div>
                                <button onclick="showProductDetails('Leather Handbag')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                        
                        <!-- Product 5 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="men">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <span class="absolute top-3 sm:top-4 right-3 sm:right-4 px-3 sm:px-4 py-1.5 sm:py-2 bg-white/10 backdrop-blur-sm text-white text-xs font-bold rounded-full uppercase border border-white/20">Limited</span>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <rect x="30" y="35" width="40" height="40" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="40" y1="45" x2="60" y2="45" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <line x1="40" y1="55" x2="60" y2="55" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <line x1="40" y1="65" x2="55" y2="65" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Men's Collection</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Premium Dress Shirt</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Egyptian cotton with modern cut.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">₱6,999.00</div>
                                <button onclick="showProductDetails('Premium Dress Shirt')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                        
                        <!-- Product 6 -->
                        <div class="product-card bg-white/[0.02] rounded-3xl overflow-hidden border border-white/[0.05] hover-lift hover:border-white/20 hover:bg-white/[0.04] transition-all cursor-pointer" data-category="accessories">
                            <div class="h-64 sm:h-72 lg:h-80 bg-gradient-to-br from-[#0a0a0a] to-[#121212] flex items-center justify-center relative overflow-hidden hover-shimmer">
                                <div class="shimmer"></div>
                                <svg class="w-28 h-28 sm:w-32 sm:h-32 lg:w-36 lg:h-36 opacity-30 hover:opacity-50 transition-opacity" viewBox="0 0 100 100">
                                    <circle cx="50" cy="50" r="25" stroke="rgba(255,255,255,0.5)" stroke-width="0.5" fill="none"/>
                                    <line x1="50" y1="30" x2="50" y2="50" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                    <line x1="50" y1="50" x2="65" y2="50" stroke="rgba(255,255,255,0.5)" stroke-width="0.5"/>
                                </svg>
                            </div>
                            <div class="p-4 sm:p-6">
                                <div class="text-xs sm:text-sm text-white/40 uppercase tracking-wider mb-2">Accessories</div>
                                <h3 class="text-xl sm:text-2xl font-bold mb-2 sm:mb-3 text-white">Classic Timepiece</h3>
                                <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6">Swiss-made precision.</p>
                                <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 text-white">₱75,999.00</div>
                                <button onclick="showProductDetails('Classic Timepiece')" class="w-full py-2.5 sm:py-3 text-sm sm:text-base bg-white/5 text-white rounded-full font-semibold hover:bg-white hover:text-black border border-white/10 hover:border-white transition-all hover:-translate-y-1">View Details</button>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </section>

        <!-- Contact Tab - Black theme -->
        <section id="contact-tab" class="tab-content">
            <section class="py-16 sm:py-20 lg:py-24 px-4 sm:px-6 lg:px-8 min-h-screen bg-black">
                <div class="max-w-7xl mx-auto">
                    <div class="text-center mb-12 sm:mb-16">
                        <h2 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold mb-3 sm:mb-4 tracking-tight text-white">Get In Touch</h2>
                        <p class="text-lg sm:text-xl text-white/50">We're here to help with styling advice, orders, or any questions</p>
                    </div>
                    
                    <div class="grid lg:grid-cols-2 gap-12 sm:gap-16">
                        <!-- Contact Form - Black theme -->
                        <div class="bg-white/[0.02] rounded-3xl p-6 sm:p-8 border border-white/[0.05]">
                            <h3 class="text-xl sm:text-2xl font-bold mb-6 text-white">Send us a message</h3>
                            <form onsubmit="handleContactSubmit(event)" class="space-y-4 sm:space-y-6">
                                <div class="grid sm:grid-cols-2 gap-4 sm:gap-6">
                                    <div>
                                        <label class="block text-sm font-medium mb-2 text-white/70">First Name *</label>
                                        <input type="text" required class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all">
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium mb-2 text-white/70">Last Name *</label>
                                        <input type="text" required class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all">
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-white/70">Email *</label>
                                    <input type="email" required class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-white/70">Phone Number</label>
                                    <input type="tel" placeholder="+63" class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all">
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-white/70">Inquiry Type *</label>
                                    <select required class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all">
                                        <option value="" class="bg-black text-white">Select inquiry type</option>
                                        <option value="order" class="bg-black text-white">Order Status</option>
                                        <option value="styling" class="bg-black text-white">Styling Consultation</option>
                                        <option value="product" class="bg-black text-white">Product Inquiry</option>
                                        <option value="return" class="bg-black text-white">Returns & Exchanges</option>
                                        <option value="other" class="bg-black text-white">Other</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium mb-2 text-white/70">Message *</label>
                                    <textarea required rows="4" class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-xl text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all resize-none"></textarea>
                                </div>
                                <button type="submit" class="w-full px-6 py-4 bg-white text-black rounded-full font-semibold hover:bg-white/90 hover:scale-[1.02] transition-all">Send Message</button>
                            </form>
                        </div>
                        
                        <!-- Contact Info - Black theme -->
                        <div class="space-y-8 sm:space-y-12">
                            <div class="bg-white/[0.02] rounded-3xl p-6 sm:p-8 border border-white/[0.05]">
                                <h3 class="text-xl sm:text-2xl font-bold mb-6 text-white">Contact Information</h3>
                                <div class="space-y-4 sm:space-y-6">
                                    <div class="flex items-start gap-4">
                                        <div class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center flex-shrink-0 border border-white/10">
                                            <svg class="w-5 h-5 text-white/70" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <h4 class="font-medium mb-1 text-white/80">Flagship Store</h4>
                                            <p class="text-sm text-white/50">456 Fashion Avenue<br>Bonifacio Global City, Taguig<br>Philippines 1634</p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-4">
                                        <div class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center flex-shrink-0 border border-white/10">
                                            <svg class="w-5 h-5 text-white/70" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <h4 class="font-medium mb-1 text-white/80">Phone</h4>
                                            <p class="text-sm text-white/50">+63 (2) 8555-0123 <br>+63 (2) 8555-0124 </p>
                                        </div>
                                    </div>
                                    <div class="flex items-start gap-4">
                                        <div class="w-10 h-10 bg-white/5 rounded-full flex items-center justify-center flex-shrink-0 border border-white/10">
                                            <svg class="w-5 h-5 text-white/70" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M3 8l7.89 4.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                            </svg>
                                        </div>
                                        <div>
                                            <h4 class="font-medium mb-1 text-white/80">Email</h4>
                                            <p class="text-sm text-white/50">hello@sfosfashion.com.ph<br>support@sfosfashion.com.ph</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Newsletter - Black theme -->
                            <div class="bg-gradient-to-br from-white/[0.03] to-white/[0.01] rounded-3xl p-6 sm:p-8 border border-white/[0.05]">
                                <h3 class="text-xl sm:text-2xl font-bold mb-4 text-white">Join Our Newsletter</h3>
                                <p class="text-white/50 mb-6">Get exclusive access to new collections, styling tips, and special offers.</p>
                                <form onsubmit="handleNewsletter(event)" class="space-y-4">
                                    <input type="email" required placeholder="Enter your email" class="w-full px-4 py-3 bg-black/50 border border-white/10 rounded-full text-white placeholder-white/30 focus:outline-none focus:border-white/30 focus:bg-white/5 transition-all text-sm">
                                    <button type="submit" class="w-full px-6 py-3 bg-white text-black rounded-full font-semibold hover:bg-white/90 hover:scale-[1.02] transition-all text-sm">Subscribe Now</button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </section>
    </main>
    
    <!-- Footer - Black theme -->
    <footer class="py-12 sm:py-16 px-4 sm:px-6 lg:px-8 border-t border-white/5 bg-black">
        <div class="max-w-7xl mx-auto">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 sm:gap-12 mb-8 sm:mb-12">
                <div class="lg:col-span-1">
                    <div class="text-xl sm:text-2xl font-bold mb-3 sm:mb-4 tracking-wider flex items-center gap-2 text-white">
                        <img src="assets/logonobg.png" alt="SFOS Logo" class="h-8 sm:h-10 md:h-12 w-auto">
                        SFOS
                    </div>
                    <p class="text-sm sm:text-base text-white/50 mb-4 sm:mb-6 leading-relaxed">Premium fashion for the modern individual. Curated collections that blend timeless elegance with contemporary style.</p>
                </div>
                <div>
                    <h4 class="font-bold text-base sm:text-lg mb-4 sm:mb-6 text-white/80">Shop</h4>
                    <ul class="space-y-2 sm:space-y-3">
                        <li><button onclick="switchTab('shop')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Women's Collection</button></li>
                        <li><button onclick="switchTab('shop')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Men's Collection</button></li>
                        <li><button onclick="switchTab('shop')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Accessories</button></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-bold text-base sm:text-lg mb-4 sm:mb-6 text-white/80">Collections</h4>
                    <ul class="space-y-2 sm:space-y-3">
                        <li><button onclick="switchTab('collections')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Modern Collection</button></li>
                        <li><button onclick="switchTab('collections')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Classical Collection</button></li>
                    </ul>
                </div>
                <div>
                    <h4 class="font-bold text-base sm:text-lg mb-4 sm:mb-6 text-white/80">Company</h4>
                    <ul class="space-y-2 sm:space-y-3">
                        <li><button onclick="switchTab('contact')" class="text-sm sm:text-base text-white/50 hover:text-white transition-colors text-left">Contact Us</button></li>
                    </ul>
                </div>
            </div>
            <div class="pt-6 sm:pt-8 border-t border-white/5 flex flex-col md:flex-row justify-between items-center gap-3 sm:gap-4">
                <p class="text-white/40 text-xs sm:text-sm text-center md:text-left">&copy; 2026 SFOS Fashion Philippines. All rights reserved.</p>
            </div>
        </div>
    </footer>
    
    <!-- Scroll to Top Button - Black theme -->
    <button id="scrollTopBtn" onclick="scrollToTop()" class="fixed bottom-4 sm:bottom-8 right-4 sm:right-8 w-10 h-10 sm:w-12 sm:h-12 bg-white/10 backdrop-blur-sm text-white rounded-full flex items-center justify-center opacity-0 invisible transition-all hover:bg-white hover:text-black border border-white/20 hover:border-white z-40">
        <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path>
        </svg>
    </button>
    
    <script>
        // Tab switching functionality
        function switchTab(tabName) {
            document.querySelectorAll('.tab-content').forEach(tab => {
                tab.classList.remove('active');
            });
            
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            
            document.getElementById(`${tabName}-tab`).classList.add('active');
            
            if (event && event.target) {
                event.target.classList.add('active');
            }
            
            document.getElementById('mobileMenu').classList.add('hidden');
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        document.addEventListener('DOMContentLoaded', function() {
            const homeButtons = document.querySelectorAll('.tab-btn');
            homeButtons.forEach(btn => {
                if (btn.textContent.trim().toLowerCase() === 'home') {
                    btn.classList.add('active');
                }
            });
            
            // Fix for select dropdown background in dark mode
            const selectElements = document.querySelectorAll('select');
            selectElements.forEach(select => {
                Array.from(select.options).forEach(option => {
                    option.style.backgroundColor = '#000';
                    option.style.color = '#fff';
                });
            });
        });

        // Mobile menu toggle
        const mobileMenuBtn = document.getElementById('mobileMenuBtn');
        const mobileMenu = document.getElementById('mobileMenu');
        
        if (mobileMenuBtn) {
            mobileMenuBtn.addEventListener('click', () => {
                mobileMenu.classList.toggle('hidden');
            });
        }
        
        // Header scroll effect
        const header = document.getElementById('header');
        window.addEventListener('scroll', () => {
            if (window.scrollY > 100) {
                header.classList.add('py-4');
                header.classList.remove('py-6');
            } else {
                header.classList.add('py-6');
                header.classList.remove('py-4');
            }
        });
        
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
        
        // Filter products
        function filterProducts(category) {
            const cards = document.querySelectorAll('.product-card');
            const buttons = document.querySelectorAll('.filter-btn');
            
            buttons.forEach(btn => {
                btn.classList.remove('bg-white', 'text-black');
                btn.classList.add('bg-black/50', 'text-white/70');
            });
            
            if (event && event.target) {
                event.target.classList.add('bg-white', 'text-black');
                event.target.classList.remove('bg-black/50', 'text-white/70');
            }
            
            cards.forEach(card => {
                if (category === 'all') {
                    card.style.display = 'block';
                } else {
                    const cardCategory = card.dataset.category;
                    card.style.display = cardCategory === category ? 'block' : 'none';
                }
            });
        }
        
        // Show product details
        function showProductDetails(productName) {
            alert(`${productName}\n\nFor sizing, availability, and ordering information, please contact our customer service team or visit us in-store.\n\nEmail: hello@sfosfashion.com.ph\nPhone: +63 (2) 8555-0123`);
        }
        
        // Handle login
        function handleLogin() {
            alert('Login feature coming soon!\n\nFor early access, please contact:\nhello@sfosfashion.com.ph');
        }
        
        // Handle contact form submission
        function handleContactSubmit(event) {
            event.preventDefault();
            alert('Thank you for reaching out! Our team will respond to your message within 24 hours.');
            event.target.reset();
        }
        
        // Handle newsletter signup
        function handleNewsletter(event) {
            event.preventDefault();
            const email = event.target.querySelector('input[type="email"]').value;
            alert(`Thank you for subscribing! You'll receive exclusive updates at ${email}.`);
            event.target.reset();
        }
    </script>
</body>
</html>