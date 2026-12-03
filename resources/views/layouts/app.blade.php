<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if(auth()->check())
    <meta name="app-sync-version" content="{{ \App\Services\DataSyncService::getVersionToken(auth()->user()) }}">
    @endif
    <title>@yield('title', 'Sistem Pengelolaan Kas') - S1 Informatika UPS Tegal</title>
    <!-- Production Compiled Tailwind CSS (High-Performance Static Asset, Zero-JS) -->
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preload" as="style" href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
    <noscript>
        <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    </noscript>
    <style>
        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        /* Custom scrollbar halus untuk area scroll */
        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 9999px;
        }
        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #94a3b8;
        }
        /* Accessible interactive cursor affordances (R-39) */
        button:not(:disabled), [role="button"], select, a[href], label[for] {
            cursor: pointer;
        }
        button:disabled, [disabled] {
            cursor: not-allowed;
        }

        /* Focus visible accessibility standard (R-26, WCAG 2.4.7) */
        :focus-visible {
            outline: 2px solid #0f172a !important;
            outline-offset: 2px !important;
        }

        /* Draggable modal header affordances */
        [data-modal-drag-handle] {
            cursor: grab;
            user-select: none;
            -webkit-user-select: none;
            touch-action: none;
        }
        [data-modal-drag-handle].is-modal-dragging,
        .is-modal-dragging [data-modal-drag-handle] {
            cursor: grabbing !important;
        }
        .is-modal-dragging {
            transition: none !important;
        }

        /* Respect prefers-reduced-motion (R-18, R-37, WCAG 2.3.3) */
        @media (prefers-reduced-motion: reduce) {
            *, ::before, ::after {
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
                transition-duration: 0.01ms !important;
                scroll-behavior: auto !important;
            }
        }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen md:h-screen md:overflow-hidden flex antialiased">
    @include('partials.page-loader', ['triggerOnly' => true])
    @include('partials.toast-feedback')

    <!-- Mobile Backdrop Overlay -->
    <div id="sidebar-backdrop" class="fixed inset-0 bg-slate-900/50 z-30 hidden md:hidden" onclick="toggleSidebar()"></div>

    <!-- Sidebar (Tetap Diam di Tempat / Fixed Sticky, Tidak Ikut Bergerak Saat Layar Digeser) -->
    <aside id="main-sidebar" 
           class="fixed md:sticky top-0 bottom-0 self-start inset-y-0 left-0 z-40 w-72 md:w-72 h-[100dvh] max-h-[100dvh] bg-white border-r border-slate-200 flex flex-col shrink-0 overflow-hidden transform -translate-x-full md:translate-x-0 transition-all duration-200 ease-in-out">
        
        <!-- Sidebar Brand Header (Diperbesar Khusus Mobile & Desktop agar Elegan & Jelas) -->
        <div class="h-16 md:h-[72px] flex items-center justify-between px-4 md:px-5 border-b border-slate-800 bg-slate-900 text-white shrink-0">
            <div class="flex items-center space-x-3 md:space-x-3.5 min-w-0 flex-1">
                <div class="w-11 h-11 md:w-11 md:h-11 flex items-center justify-center shrink-0">
                    <picture>
                        <source srcset="{{ asset('images/logo_ups.webp') }}" type="image/webp">
                        <img src="{{ asset('images/logo_ups.png') }}" alt="UPS Tegal" width="44" height="44" loading="eager" decoding="async" class="w-full h-full object-contain">
                    </picture>
                </div>
                <div class="min-w-0 flex-1">
                    <div class="text-[15px] md:text-[15px] font-extrabold text-white tracking-tight leading-tight">S1 Informatika</div>
                    <div id="sidebar-kelas-label" class="text-[11px] md:text-xs font-medium text-slate-300 truncate mt-0.5">Kelas {{ \App\Services\AcademicService::getKelasLabel() }} &bull; UPS Tegal</div>
                </div>
            </div>
            <button onclick="toggleSidebar()" class="md:hidden text-slate-300 hover:text-white p-2 hover:bg-slate-800 rounded-lg transition shrink-0 ml-1" title="Tutup Menu" aria-label="Tutup Menu Navigasi">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
        </div>

        <!-- Navigation Menu & Actions (Clean Flat Navigation, Tanpa Kotak Pill) -->
        <div class="py-3 px-2 md:px-3 flex-1 overflow-y-auto custom-scrollbar">
            <nav id="sidebar-nav" class="space-y-0.5">
                <a href="{{ route('dashboard') }}" 
                   class="flex items-center px-3 py-2 rounded-md border-l-2 text-[13px] transition-colors duration-150 {{ request()->routeIs('dashboard') ? 'border-slate-900 bg-slate-100/90 text-slate-950 font-bold' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' }}">
                    <svg class="w-4 h-4 mr-3 shrink-0 {{ request()->routeIs('dashboard') ? 'text-slate-900' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <a href="{{ route('kas.index') }}" 
                   class="flex items-center px-3 py-2 rounded-md border-l-2 text-[13px] transition-colors duration-150 {{ request()->routeIs('kas.*') ? 'border-slate-900 bg-slate-100/90 text-slate-950 font-bold' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' }}">
                    <svg class="w-4 h-4 mr-3 shrink-0 {{ request()->routeIs('kas.*') ? 'text-slate-900' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>Buku Kas Kelas</span>
                </a>

                <a href="{{ route('arsip.index') }}" 
                   class="flex items-center px-3 py-2 rounded-md border-l-2 text-[13px] transition-colors duration-150 {{ request()->routeIs('arsip.*') ? 'border-slate-900 bg-slate-100/90 text-slate-950 font-bold' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' }}">
                    <svg class="w-4 h-4 mr-3 shrink-0 {{ request()->routeIs('arsip.*') ? 'text-slate-900' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/>
                    </svg>
                    <span>Arsip & Rekapitulasi</span>
                </a>

                @if(auth()->check() && in_array(auth()->user()->role, ['admin', 'ketua']))
                <a href="{{ route('admin.users.index') }}" 
                   class="flex items-center px-3 py-2 rounded-md border-l-2 text-[13px] transition-colors duration-150 {{ request()->routeIs('admin.users.*') ? 'border-slate-900 bg-slate-100/90 text-slate-950 font-bold' : 'border-transparent text-slate-600 hover:bg-slate-50 hover:text-slate-900 font-medium' }}">
                    <svg class="w-4 h-4 mr-3 shrink-0 {{ request()->routeIs('admin.users.*') ? 'text-slate-900' : 'text-slate-500' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span>Kelola Akun & Semester</span>
                </a>
                @endif

                <!-- Pengaturan Sandi Mandiri -->
                @if(auth()->check())
                <div class="pt-2 mt-2 border-t border-slate-100">
                    <button type="button" 
                            onclick="openChangePasswordModal()" 
                            class="w-full flex items-center px-3 py-2 rounded-md border-l-2 border-transparent text-[13px] font-medium text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition-colors duration-150 text-left focus:outline-none"
                            title="Ubah kata sandi akun Anda">
                        <svg class="w-4 h-4 mr-3 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                        </svg>
                        <span>Pengaturan Sandi</span>
                    </button>
                </div>
                @endif
            </nav>
        </div>

        <!-- 3. FOOTER PINNED (Flat & Seamless, Tanpa Kotak) -->
        @if(auth()->check())
        <div id="sidebar-user-card" class="px-4 py-3 border-t border-slate-200 bg-white shrink-0 space-y-2">
            <div class="flex items-baseline justify-between gap-2">
                <div class="min-w-0">
                    <div class="text-xs font-bold text-slate-900 truncate">{{ auth()->user()->name }}</div>
                    <div class="text-[11px] text-slate-500 font-mono">{{ auth()->user()->npm }}</div>
                </div>
                <span class="text-[10px] font-bold uppercase tracking-wider shrink-0
                    @if(auth()->user()->role === 'admin') text-purple-700
                    @elseif(auth()->user()->role === 'bendahara') text-emerald-700
                    @elseif(auth()->user()->role === 'ketua') text-sky-700
                    @else text-slate-600 @endif">
                    {{ auth()->user()->role }}
                </span>
            </div>

            <a href="{{ route('logout') }}" 
               onclick="if (confirm('Apakah Anda yakin ingin keluar dari sistem?')) { if (typeof window.showPageLoader === 'function') window.showPageLoader('Sedang keluar dari sistem...'); return true; } return false;"
               class="w-full min-h-[38px] flex items-center px-2 py-1.5 -mx-2 rounded-md text-xs font-semibold text-rose-600 hover:text-rose-800 hover:bg-rose-50/70 transition-colors" 
               title="Keluar dari akun">
                <svg class="w-4 h-4 mr-2 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                </svg>
                <span>Keluar</span>
            </a>
        </div>
        @endif
    </aside>

    <!-- Main Workspace -->
    <div id="workspace-scroll-container" class="flex-1 flex flex-col min-w-0 min-h-screen md:min-h-0 md:h-screen md:overflow-y-auto custom-scrollbar">
        <!-- Top App Bar (Clean Inline Metadata, Tanpa 3 Kotak Badge Bertumpuk) -->
        <header class="h-14 bg-white border-b border-slate-200 flex items-center px-3 sm:px-5 justify-between sticky top-0 z-20 shrink-0">
            <div class="flex items-center space-x-2.5">
                <button onclick="toggleSidebar()" 
                        id="sidebar-toggle-btn"
                        class="p-2 rounded-md text-slate-600 hover:bg-slate-100 hover:text-slate-900 focus:outline-none focus:ring-2 focus:ring-slate-900 transition shrink-0 cursor-pointer"
                        title="Buka/Tutup Menu Navigasi"
                        aria-label="Buka/Tutup Menu Navigasi">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <div class="flex items-center space-x-2">
                    <span id="topbar-mobile-kelas" class="text-xs font-bold text-slate-900 sm:hidden">
                        Kelas {{ \App\Services\AcademicService::getKelasLabel() }}
                    </span>
                    <span class="text-xs font-bold text-slate-800 hidden sm:inline">
                        S1 Informatika &bull; UPS Tegal
                    </span>
                </div>
            </div>

            <div class="flex items-center gap-2 sm:gap-3 text-xs">
                <!-- Live Clock (Desktop Only - Teks Polos Tanpa Kotak) -->
                <span id="live-sync-clock" class="hidden lg:inline text-slate-500 font-mono tabular-nums">{{ \Carbon\Carbon::now()->translatedFormat('l, d F Y') }} &bull; {{ date('H:i') }} WIB</span>
                <span class="hidden lg:inline text-slate-300" aria-hidden="true">|</span>

                <span id="topbar-semester-label" class="text-[11px] sm:text-xs font-semibold text-slate-700 whitespace-nowrap">
                    <span class="hidden sm:inline">{{ \App\Services\AcademicService::getActiveSemester() }} (Kelas {{ \App\Services\AcademicService::getKelasLabel() }})</span>
                    <span class="sm:hidden">{{ \App\Services\AcademicService::getActiveSemester() }}</span>
                </span>

                @if(auth()->check())
                <span class="text-slate-300" aria-hidden="true">&bull;</span>
                <span id="topbar-role-badge" class="text-[10.5px] sm:text-[11px] font-bold uppercase tracking-wider whitespace-nowrap
                    @if(auth()->user()->role === 'admin') text-purple-700
                    @elseif(auth()->user()->role === 'bendahara') text-emerald-700
                    @elseif(auth()->user()->role === 'ketua') text-sky-700
                    @else text-slate-600 @endif">
                    {{ strtoupper(auth()->user()->role) }}
                </span>
                @endif
            </div>
        </header>

        <!-- Flash Messages -->
        @if(session('success'))
            <div class="mx-3 sm:mx-6 mt-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between shadow-2xs">
                <span class="leading-relaxed">{{ session('success') }}</span>
                <button onclick="this.parentElement.remove()" class="text-emerald-500 hover:text-emerald-800 text-base leading-none ml-2">&times;</button>
            </div>
        @endif

        @if(isset($errors) && $errors->any())
            <div class="mx-3 sm:mx-6 mt-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold shadow-2xs">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- Page Content (Tidak Bergerak / Geser Sembarangan di Layar Mobile) -->
        <main class="p-3 sm:p-5 md:p-6 lg:p-8 flex-1 min-w-0">
            @yield('content')
        </main>
    </div>

    <!-- Modal Ganti Kata Sandi Mandiri (User) -->
    @if(auth()->check())
    <div id="modal-change-password" class="fixed inset-0 z-50 hidden overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-xl shadow-2xl border border-slate-200 w-full max-w-md max-h-[90dvh] flex flex-col overflow-hidden">
            <!-- Modal Header -->
            <div data-modal-drag-handle title="Tahan dan geser untuk memindahkan posisi" class="px-5 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div>
                    <h3 class="text-sm font-bold text-slate-900">Pengaturan Sandi Akun</h3>
                    <p class="text-[11px] text-slate-600">Ubah kata sandi login untuk akun Anda sendiri</p>
                </div>
                <button type="button" onclick="closeChangePasswordModal()" class="text-slate-500 hover:text-slate-700 p-1.5 rounded-lg hover:bg-slate-200 transition" title="Tutup Modal" aria-label="Tutup Modal">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <!-- Modal Form -->
            <form id="form-change-password" method="POST" action="{{ route('password.update') }}" autocomplete="off" class="p-5 space-y-4 overflow-y-auto flex-1 custom-scrollbar" onsubmit="return validateAndConfirmPasswordChange(event, this)">
                @csrf

                <!-- User Info Card -->
                <div id="modal-change-password-user-card" class="bg-slate-50 p-3 rounded-lg border border-slate-200 flex items-center justify-between">
                    <div>
                        <div class="text-xs font-semibold text-slate-800">{{ auth()->user()->name }}</div>
                        <div class="text-[11px] text-slate-500 font-mono">NPM: {{ auth()->user()->npm }}</div>
                    </div>
                    <span class="text-[11px] px-2 py-0.5 rounded font-semibold bg-slate-200 text-slate-700">
                        {{ strtoupper(auth()->user()->role) }}
                    </span>
                </div>

                @if(session('error_modal') === 'change_password' && $errors->any())
                <div class="p-3 bg-rose-50 border border-rose-200 rounded-lg text-rose-800 text-xs">
                    <ul class="list-disc pl-4 space-y-0.5">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
                @endif

                <!-- Password Lama -->
                <div>
                    <label for="pwd_current" class="block text-xs font-semibold text-slate-700 mb-1">
                        Kata Sandi Saat Ini (Lama) <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="password" 
                               name="current_password" 
                               id="pwd_current" 
                               required 
                               autocomplete="new-password"
                               value=""
                               placeholder="Masukkan sandi aktif Anda"
                               class="w-full text-xs rounded-lg border {{ $errors->has('current_password') ? 'border-rose-400 ring-2 ring-rose-100 bg-rose-50/20' : 'border-slate-300' }} px-3 py-2 pr-10 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                        <button type="button" 
                                onclick="togglePasswordVisibility('pwd_current', 'eye_current')" 
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-500 hover:text-slate-700 focus:outline-none cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan kata sandi saat ini">
                            <svg id="eye_current" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </button>
                    </div>
                    @error('current_password')
                        <p class="text-rose-600 text-[11px] mt-1 font-semibold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                </div>

                <!-- Password Baru -->
                <div>
                    <label for="pwd_new" class="block text-xs font-semibold text-slate-700 mb-1">
                        Kata Sandi Baru <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="password" 
                               name="new_password" 
                               id="pwd_new" 
                               required 
                               minlength="6"
                               autocomplete="new-password"
                               value=""
                               placeholder="Minimal 6 karakter"
                               class="w-full text-xs rounded-lg border {{ $errors->has('new_password') ? 'border-rose-400 ring-2 ring-rose-100 bg-rose-50/20' : 'border-slate-300' }} px-3 py-2 pr-10 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                        <button type="button" 
                                onclick="togglePasswordVisibility('pwd_new', 'eye_new')" 
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-500 hover:text-slate-700 focus:outline-none cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan kata sandi baru">
                            <svg id="eye_new" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </button>
                    </div>
                    @error('new_password')
                        <p class="text-rose-600 text-[11px] mt-1 font-semibold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                            <span>{{ $message }}</span>
                        </p>
                    @enderror
                    <p class="text-[10px] text-slate-500 mt-1">Gunakan minimal 6 karakter kombinasi yang mudah Anda ingat.</p>
                </div>

                <!-- Konfirmasi Password Baru -->
                <div>
                    <label for="pwd_confirm" class="block text-xs font-semibold text-slate-700 mb-1">
                        Ulangi Kata Sandi Baru <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <input type="password" 
                               name="new_password_confirmation" 
                               id="pwd_confirm" 
                               required 
                               minlength="6"
                               autocomplete="new-password"
                               value=""
                               placeholder="Ketik ulang sandi baru"
                               class="w-full text-xs rounded-lg border {{ $errors->has('new_password_confirmation') ? 'border-rose-400 ring-2 ring-rose-100 bg-rose-50/20' : 'border-slate-300' }} px-3 py-2 pr-10 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 transition">
                        <button type="button" 
                                onclick="togglePasswordVisibility('pwd_confirm', 'eye_confirm')" 
                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-500 hover:text-slate-700 focus:outline-none cursor-pointer"
                                aria-label="Tampilkan atau sembunyikan konfirmasi kata sandi baru">
                            <svg id="eye_confirm" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Info Hak Akses Admin -->
                <div class="bg-blue-50 border border-blue-100 rounded-lg p-2.5 flex items-start space-x-2 text-[11px] text-blue-800">
                    <svg class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                    </svg>
                    <span>Jika Anda lupa kata sandi yang telah diubah, Super Admin dan Ketua Kelas tetap memiliki wewenang untuk mereset kata sandi akun Anda.</span>
                </div>

                <!-- Action Buttons -->
                <div class="pt-2 flex items-center justify-end space-x-2">
                    <button type="button" 
                            onclick="closeChangePasswordModal()" 
                            class="px-3.5 py-2 rounded-lg text-xs font-medium text-slate-600 hover:bg-slate-100 border border-slate-200 transition">
                        Batal
                    </button>
                    <button type="submit" 
                            class="px-4 py-2 rounded-lg text-xs font-semibold text-white bg-slate-900 hover:bg-slate-800 shadow-sm transition">
                        Simpan Sandi Baru
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- AI Chatbot Widget -->
    @include('partials.chatbot')

    <!-- Scripts -->
    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('main-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            
            if (window.innerWidth < 768) {
                const isOpen = !sidebar.classList.contains('-translate-x-full');
                if (isOpen) {
                    sidebar.classList.add('-translate-x-full');
                    backdrop.classList.add('hidden');
                } else {
                    sidebar.classList.remove('-translate-x-full');
                    backdrop.classList.remove('hidden');
                }
            } else {
                sidebar.classList.toggle('md:hidden');
            }
        }
        function toggleMobileSidebar() {
            toggleSidebar();
        }

        // Live Real-Time Indonesian Clock
        function updateLiveClock() {
            const el = document.getElementById('live-sync-clock');
            if (!el) return;
            const now = new Date();
            const days = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            const months = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
            const day = days[now.getDay()];
            const date = now.getDate();
            const month = months[now.getMonth()];
            const year = now.getFullYear();
            const hours = String(now.getHours()).padStart(2, '0');
            const minutes = String(now.getMinutes()).padStart(2, '0');
            const seconds = String(now.getSeconds()).padStart(2, '0');
            el.innerHTML = `${day}, ${date} ${month} ${year} &bull; ${hours}:${minutes}:${seconds} WIB`;
        }
        if (window.innerWidth >= 1024) {
            updateLiveClock();
            setInterval(updateLiveClock, 1000);
        }

        // Real-Time Quiet In-Place DOM Synchronization & Zero-Reload CRUD Engine
        (function() {
            window.__quietCrudEnabled = true;

            var syncInFlight = false;
            var syncPending = false;
            var deferredSyncNeeded = false;
            var versionPollInFlight = false;
            var tabSyncId = 'tab_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
            var versionMetaInit = document.querySelector('meta[name="app-sync-version"]');
            window.__lastSyncedVersion = versionMetaInit ? (versionMetaInit.getAttribute('content') || '') : '';

            function updateStoredSyncVersion(version) {
                if (!version) return;
                window.__lastSyncedVersion = String(version);
                var meta = document.querySelector('meta[name="app-sync-version"]');
                if (meta) {
                    meta.setAttribute('content', String(version));
                }
            }

            function broadcastQuietDataSync(version) {
                try {
                    var payload = {
                        type: 'DATA_SYNC',
                        sourceTabId: tabSyncId,
                        version: version || window.__lastSyncedVersion || '',
                        timestamp: Date.now()
                    };
                    if (typeof window.BroadcastChannel !== 'undefined') {
                        var bc = new BroadcastChannel('ups_class_data_sync_channel');
                        bc.postMessage(payload);
                    }
                    localStorage.setItem('ups_class_data_sync_timestamp', Date.now().toString());
                } catch (e) {}
            }

            window.broadcastClassDataSync = broadcastQuietDataSync;

            function isUserActivelyEditingMain() {
                var activeEl = document.activeElement;
                var isTypingInMain = activeEl && activeEl.closest && activeEl.closest('main')
                    && (activeEl.tagName === 'INPUT' || activeEl.tagName === 'TEXTAREA' || activeEl.tagName === 'SELECT');
                var hasOpenMainModal = !!document.querySelector('main [id^="modal-"]:not(.hidden)');
                return Boolean(isTypingInMain || hasOpenMainModal);
            }

            function captureHorizontalScrolls(container) {
                var positions = [];
                if (!container) return positions;
                container.querySelectorAll('.overflow-x-auto').forEach(function(el) {
                    positions.push(el.scrollLeft || 0);
                });
                return positions;
            }

            function restoreHorizontalScrolls(container, positions) {
                if (!container || !positions || !positions.length) return;
                container.querySelectorAll('.overflow-x-auto').forEach(function(el, idx) {
                    if (typeof positions[idx] === 'number') {
                        el.scrollLeft = positions[idx];
                    }
                });
            }

            window.syncPageQuietly = function(options) {
                var opts = options || {};
                if (window.__sessionRedirecting) return Promise.resolve(false);

                // Jika dipicu dari tab/perangkat lain saat user sedang mengetik atau membuka modal di main,
                // tandai tertunda agar langsung tersinkron begitu selesai mengetik / menutup modal.
                if (opts.fromExternalTab && isUserActivelyEditingMain()) {
                    deferredSyncNeeded = true;
                    return Promise.resolve(false);
                }

                if (syncInFlight) {
                    syncPending = true;
                    return Promise.resolve(false);
                }

                syncInFlight = true;
                deferredSyncNeeded = false;
                var savedScrollY = window.scrollY || window.pageYOffset || 0;
                var workspaceEl = document.getElementById('workspace-scroll-container');
                var savedWorkspaceScrollTop = workspaceEl ? (workspaceEl.scrollTop || 0) : 0;
                var mainEl = document.querySelector('main');
                var savedTableScrolls = captureHorizontalScrolls(mainEl);

                return fetch(window.location.href, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Accept': 'text/html',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Quiet-Sync': '1'
                    }
                })
                .then(function(res) {
                    if (res.status === 401) {
                        window.handleSessionExpired && window.handleSessionExpired(null);
                        return null;
                    }
                    if (res.status === 403) {
                        window.location.href = '{{ route("dashboard") }}';
                        return null;
                    }
                    if (!res.ok) return null;
                    if (res.redirected && res.url && res.url.indexOf('/login') !== -1) {
                        window.handleSessionExpired && window.handleSessionExpired(res.url);
                        return null;
                    }
                    return res.text();
                })
                .then(function(html) {
                    if (!html) return false;
                    var doc = new DOMParser().parseFromString(html, 'text/html');
                    var freshMain = doc.querySelector('main');
                    var currentMain = document.querySelector('main');
                    if (freshMain && currentMain) {
                        currentMain.innerHTML = freshMain.innerHTML;
                    }

                    // Sinkronkan seluruh wilayah luar <main> secara kompak (sidebar, topbar, role badge, kartu akun)
                    [
                        'sidebar-kelas-label',
                        'sidebar-nav',
                        'sidebar-user-card',
                        'topbar-mobile-kelas',
                        'topbar-semester-label',
                        'topbar-role-badge',
                        'modal-change-password-user-card'
                    ].forEach(function(id) {
                        var freshEl = doc.getElementById(id);
                        var curEl = document.getElementById(id);
                        if (freshEl && curEl) {
                            curEl.className = freshEl.className;
                            curEl.innerHTML = freshEl.innerHTML;
                        }
                    });

                    // Perbarui sidik jari versi sinkronisasi terbaru dari server
                    var freshSyncMeta = doc.querySelector('meta[name="app-sync-version"]');
                    if (freshSyncMeta && freshSyncMeta.getAttribute('content')) {
                        updateStoredSyncVersion(freshSyncMeta.getAttribute('content'));
                    }

                    // Perbarui token CSRF jika ada yang baru dari server
                    var freshMeta = doc.querySelector('meta[name="csrf-token"]');
                    if (freshMeta && freshMeta.getAttribute('content') && typeof applyFreshCsrfToken === 'function') {
                        applyFreshCsrfToken(freshMeta.getAttribute('content'));
                    }

                    if (typeof window.rebindDraggableModals === 'function') {
                        window.rebindDraggableModals();
                    }

                    // Pertahankan posisi gulir workspace desktop, window mobile, dan tabel horizontal
                    var curWorkspace = document.getElementById('workspace-scroll-container');
                    if (curWorkspace) {
                        curWorkspace.scrollTop = savedWorkspaceScrollTop;
                    }
                    window.scrollTo(0, savedScrollY);
                    restoreHorizontalScrolls(document.querySelector('main'), savedTableScrolls);

                    try {
                        window.dispatchEvent(new CustomEvent('kas:page-synced', { detail: { timestamp: Date.now(), version: window.__lastSyncedVersion } }));
                    } catch (e) {}

                    return true;
                })
                .catch(function() {
                    return false;
                })
                .finally(function() {
                    syncInFlight = false;
                    if (syncPending) {
                        syncPending = false;
                        window.syncPageQuietly({ fromExternalTab: false });
                    }
                });
            };

            // Jalankan sinkronisasi tertunda segera setelah pengguna selesai mengetik atau menutup modal
            function flushDeferredSyncIfReady() {
                if (deferredSyncNeeded && !syncInFlight && !isUserActivelyEditingMain()) {
                    deferredSyncNeeded = false;
                    window.syncPageQuietly({ fromExternalTab: true });
                }
            }

            document.addEventListener('focusout', function() {
                setTimeout(flushDeferredSyncIfReady, 150);
            });
            document.addEventListener('click', function() {
                setTimeout(flushDeferredSyncIfReady, 180);
            });
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') {
                    setTimeout(flushDeferredSyncIfReady, 120);
                }
            });

            @if(auth()->check())
            // Sinkronisasi Real-Time Lintas Perangkat, Browser & Peran via GET /sync/version (ringan, tiap 3 detik saat tab aktif)
            var SYNC_VERSION_URL = '{{ route("sync.version") }}';
            var SYNC_POLL_MS = 3000;

            function checkSyncVersionNow() {
                if (window.__sessionRedirecting || versionPollInFlight || syncInFlight) return;
                if (document.visibilityState !== 'visible' || navigator.onLine === false) return;

                versionPollInFlight = true;
                fetch(SYNC_VERSION_URL, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(function(res) {
                    if (res.status === 401) {
                        return res.json().catch(function() { return {}; }).then(function(errData) {
                            window.handleSessionExpired && window.handleSessionExpired(errData && errData.redirect ? errData.redirect : null);
                            return null;
                        });
                    }
                    return res.ok ? res.json() : null;
                })
                .then(function(data) {
                    if (!data || !data.version) return;
                    if (!window.__lastSyncedVersion) {
                        updateStoredSyncVersion(data.version);
                        return;
                    }
                    if (data.version !== window.__lastSyncedVersion) {
                        window.syncPageQuietly({ fromExternalTab: true });
                    }
                })
                .catch(function() {})
                .finally(function() {
                    versionPollInFlight = false;
                });
            }

            window.checkSyncVersionNow = checkSyncVersionNow;

            setInterval(function() {
                if (document.visibilityState === 'visible' && navigator.onLine !== false) {
                    if (deferredSyncNeeded) {
                        flushDeferredSyncIfReady();
                    } else {
                        checkSyncVersionNow();
                    }
                }
            }, SYNC_POLL_MS);

            document.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'visible') {
                    checkSyncVersionNow();
                }
            });
            window.addEventListener('focus', function() {
                checkSyncVersionNow();
            });
            window.addEventListener('online', function() {
                if (document.visibilityState === 'visible') {
                    checkSyncVersionNow();
                }
            });
            window.addEventListener('pageshow', function(event) {
                if (event.persisted || (window.performance && window.performance.navigation && window.performance.navigation.type === 2)) {
                    checkSyncVersionNow();
                }
            });
            @endif

            function isQuietCrudForm(form) {
                if (!form || !form.tagName || form.tagName.toUpperCase() !== 'FORM') return false;
                if (form.dataset.noQuietCrud === 'true') return false;
                var method = (form.getAttribute('method') || 'GET').toUpperCase();
                if (method !== 'POST') return false;
                var action = (form.getAttribute('action') || '').trim();
                if (!action) return false;
                if (/\/(login|logout)(?:[?#]|$)/i.test(action)) return false;
                return true;
            }

            function extractFirstError(data) {
                if (data && data.errors && typeof data.errors === 'object') {
                    var keys = Object.keys(data.errors);
                    for (var i = 0; i < keys.length; i++) {
                        var list = data.errors[keys[i]];
                        if (Array.isArray(list) && list.length && list[0]) return String(list[0]);
                        if (typeof list === 'string' && list) return list;
                    }
                }
                if (data && data.message) return String(data.message);
                return 'Terjadi kesalahan validasi saat menyimpan data.';
            }

            window.submitFormQuietly = function(form, triggerEl) {
                if (!form || form.dataset.quietSubmitting === '1') return Promise.resolve(false);
                form.dataset.quietSubmitting = '1';

                var submitBtns = Array.prototype.slice.call(form.querySelectorAll('button[type="submit"], input[type="submit"]'));
                submitBtns.forEach(function(btn) {
                    btn.dataset.prevDisabled = btn.disabled ? '1' : '0';
                    btn.disabled = true;
                    btn.classList.add('opacity-60', 'cursor-wait');
                });

                function getCsrfToken() {
                    var meta = document.querySelector('meta[name="csrf-token"]');
                    return meta ? meta.getAttribute('content') : '';
                }

                function sendRequest(csrfToken) {
                    var formData = new FormData(form);
                    if (csrfToken) {
                        formData.set('_token', csrfToken);
                    }
                    return fetch(form.action, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-Quiet-Crud': '1',
                            'X-CSRF-TOKEN': csrfToken || ''
                        },
                        body: formData
                    });
                }

                return sendRequest(getCsrfToken())
                    .then(function(res) {
                        if (res.status === 419 && typeof refreshCsrfToken === 'function') {
                            return refreshCsrfToken(false).then(function(freshToken) {
                                if (!freshToken) return res;
                                return sendRequest(freshToken);
                            });
                        }
                        return res;
                    })
                    .then(function(res) {
                        if (res.status === 401) {
                            return res.json().catch(function() { return {}; }).then(function(errData) {
                                window.handleSessionExpired && window.handleSessionExpired(errData && errData.redirect ? errData.redirect : null);
                                return { handled: true };
                            });
                        }
                        return res.json()
                            .catch(function() {
                                return { success: res.ok, message: res.ok ? 'Perubahan berhasil disimpan.' : 'Gagal memproses permintaan.' };
                            })
                            .then(function(data) {
                                return { ok: res.ok, status: res.status, data: data };
                            });
                    })
                    .then(function(outcome) {
                        if (!outcome || outcome.handled) return false;
                        var data = outcome.data || {};
                        if (outcome.ok && data.success !== false) {
                            var parentModal = form.closest('[id^="modal-"]');
                            if (parentModal) {
                                parentModal.classList.add('hidden');
                            }
                            if (typeof window.showToast === 'function') {
                                window.showToast('success', data.message || 'Perubahan berhasil disimpan.', { title: 'Berhasil Disimpan' });
                            }
                            broadcastQuietDataSync(data.sync_version || null);
                            return window.syncPageQuietly({ fromExternalTab: false });
                        }

                        var errMsg = extractFirstError(data);
                        if (triggerEl && triggerEl.tagName === 'SELECT' && triggerEl.dataset.currentRole) {
                            triggerEl.value = triggerEl.dataset.currentRole;
                        }
                        if (typeof window.showToast === 'function') {
                            window.showToast('error', errMsg, { title: 'Validasi Gagal' });
                        } else {
                            alert(errMsg);
                        }
                        return false;
                    })
                    .catch(function() {
                        if (triggerEl && triggerEl.tagName === 'SELECT' && triggerEl.dataset.currentRole) {
                            triggerEl.value = triggerEl.dataset.currentRole;
                        }
                        if (typeof window.showToast === 'function') {
                            window.showToast('error', 'Koneksi terganggu saat menyimpan data. Silakan coba lagi.', { title: 'Gagal Terhubung' });
                        }
                        return false;
                    })
                    .finally(function() {
                        form.dataset.quietSubmitting = '0';
                        submitBtns.forEach(function(btn) {
                            btn.disabled = btn.dataset.prevDisabled === '1';
                            btn.classList.remove('opacity-60', 'cursor-wait');
                        });
                        if (typeof window.hidePageLoader === 'function') {
                            window.hidePageLoader();
                        }
                    });
            };

            document.addEventListener('submit', function(e) {
                if (e.defaultPrevented) return;
                var form = e.target;
                if (!isQuietCrudForm(form)) return;
                e.preventDefault();
                window.submitFormQuietly(form, e.submitter || null);
            });

            if (typeof window.BroadcastChannel !== 'undefined') {
                var bcListener = new BroadcastChannel('ups_class_data_sync_channel');
                bcListener.onmessage = function(ev) {
                    if (ev.data && ev.data.type === 'DATA_SYNC' && ev.data.sourceTabId !== tabSyncId) {
                        if (ev.data.version && ev.data.version === window.__lastSyncedVersion) {
                            return;
                        }
                        window.syncPageQuietly({ fromExternalTab: true });
                    }
                };
            }

            window.addEventListener('storage', function(e) {
                if (e.key === 'ups_class_data_sync_timestamp') {
                    window.syncPageQuietly({ fromExternalTab: true });
                }
            });

            @if(session('success'))
            broadcastQuietDataSync();
            @endif
        })();

        // Modal Pengaturan Sandi Mandiri (User)
        function openChangePasswordModal(preserveErrors) {
            const modal = document.getElementById('modal-change-password');
            if (modal) {
                if (!preserveErrors) {
                    const form = document.getElementById('form-change-password');
                    if (form) form.reset();
                    ['pwd_current', 'pwd_new', 'pwd_confirm'].forEach(function(id) {
                        const el = document.getElementById(id);
                        if (el) {
                            el.value = '';
                            el.type = 'password';
                        }
                    });
                }
                modal.classList.remove('hidden');
                document.body.style.overflow = 'hidden';
            }
        }

        function validateAndConfirmPasswordChange(e, form) {
            const cur = form.current_password.value;
            const newPwd = form.new_password.value;
            const conf = form.new_password_confirmation.value;
            if (!cur) {
                alert('Mohon masukkan kata sandi saat ini.');
                return false;
            }
            if (newPwd.length < 6) {
                alert('Kata sandi baru minimal 6 karakter.');
                return false;
            }
            if (newPwd !== conf) {
                alert('Konfirmasi kata sandi tidak cocok dengan kata sandi baru.');
                return false;
            }
            return confirm('Apakah Anda yakin ingin memperbarui kata sandi akun Anda?');
        }

        function closeChangePasswordModal() {
            const modal = document.getElementById('modal-change-password');
            if (modal) {
                modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        }

        function togglePasswordVisibility(fieldId, iconId) {
            const field = document.getElementById(fieldId);
            const icon = document.getElementById(iconId);
            if (!field) return;

            if (field.type === 'password') {
                field.type = 'text';
                if (icon) {
                    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />';
                }
            } else {
                field.type = 'password';
                if (icon) {
                    icon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />';
                }
            }
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeChangePasswordModal();
            }
        });

        @if((isset($errors) && $errors->has('current_password')) || session('error_modal') === 'change_password')
        document.addEventListener('DOMContentLoaded', function() {
            openChangePasswordModal(true);
        });
        @endif

        // Global Draggable Modal Engine (Mouse & Touch Pointer Events untuk seluruh Pop-up)
        (function initDraggableModals() {
            function makeModalDraggable(overlay) {
                if (!overlay || overlay.dataset.dragBound === '1') return;
                const dialog = overlay.firstElementChild;
                if (!dialog) return;

                const handle = dialog.querySelector('[data-modal-drag-handle]') || dialog.firstElementChild;
                if (!handle) return;

                overlay.dataset.dragBound = '1';
                handle.setAttribute('data-modal-drag-handle', '');
                if (!handle.getAttribute('title')) {
                    handle.setAttribute('title', 'Tahan dan geser untuk memindahkan posisi');
                }

                let dragging = false;
                let startPointerX = 0;
                let startPointerY = 0;
                let baseX = 0;
                let baseY = 0;
                let minX = -Infinity;
                let maxX = Infinity;
                let minY = -Infinity;
                let maxY = Infinity;

                dialog._dragX = 0;
                dialog._dragY = 0;

                function resetPosition() {
                    dialog._dragX = 0;
                    dialog._dragY = 0;
                    dialog.style.transform = '';
                    dialog.classList.remove('is-modal-dragging');
                    handle.classList.remove('is-modal-dragging');
                }

                handle.addEventListener('pointerdown', function(e) {
                    if (e.pointerType === 'mouse' && e.button !== 0) return;
                    if (e.target.closest('button, a, input, select, textarea, label')) return;

                    dragging = true;
                    startPointerX = e.clientX;
                    startPointerY = e.clientY;
                    baseX = dialog._dragX || 0;
                    baseY = dialog._dragY || 0;

                    const rect = dialog.getBoundingClientRect();
                    const visibleMarginX = Math.min(80, rect.width * 0.4);
                    const topMargin = 8;
                    const bottomKeep = 48;

                    minX = baseX - (rect.right - visibleMarginX);
                    maxX = baseX + (window.innerWidth - rect.left - visibleMarginX);
                    minY = baseY - (rect.top - topMargin);
                    maxY = baseY + (window.innerHeight - rect.top - bottomKeep);

                    dialog.classList.add('is-modal-dragging');
                    handle.classList.add('is-modal-dragging');

                    try { handle.setPointerCapture(e.pointerId); } catch(err) {}
                    e.preventDefault();
                });

                handle.addEventListener('pointermove', function(e) {
                    if (!dragging) return;
                    const nextX = Math.max(minX, Math.min(maxX, baseX + (e.clientX - startPointerX)));
                    const nextY = Math.max(minY, Math.min(maxY, baseY + (e.clientY - startPointerY)));
                    dialog._dragX = nextX;
                    dialog._dragY = nextY;
                    dialog.style.transform = 'translate3d(' + nextX + 'px, ' + nextY + 'px, 0)';
                });

                function endDrag(e) {
                    if (!dragging) return;
                    dragging = false;
                    dialog.classList.remove('is-modal-dragging');
                    handle.classList.remove('is-modal-dragging');
                    try { handle.releasePointerCapture(e.pointerId); } catch(err) {}
                }

                handle.addEventListener('pointerup', endDrag);
                handle.addEventListener('pointercancel', endDrag);

                // Reset posisi ke tengah setiap kali modal ditutup / dibuka kembali
                let wasHidden = overlay.classList.contains('hidden') || overlay.style.display === 'none';
                const observer = new MutationObserver(function() {
                    const isHidden = overlay.classList.contains('hidden') || overlay.style.display === 'none';
                    if (isHidden !== wasHidden) {
                        wasHidden = isHidden;
                        resetPosition();
                    }
                });
                observer.observe(overlay, { attributes: true, attributeFilter: ['class', 'style'] });
            }

            function bindAllModals() {
                document.querySelectorAll('[id^="modal-"], #chatbot-image-modal').forEach(makeModalDraggable);
            }

            window.rebindDraggableModals = bindAllModals;

            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', bindAllModals);
            } else {
                bindAllModals();
            }
        })();

        // Anti-419 & Sliding 10-Minute Active Presence Heartbeat
        function applyFreshCsrfToken(token) {
            if (!token) return;
            var meta = document.querySelector('meta[name="csrf-token"]');
            if (meta) meta.setAttribute('content', token);

            document.querySelectorAll('input[name="_token"]').forEach(function(input) {
                input.value = token;
            });

            if (typeof window.CSRF_TOKEN !== 'undefined') {
                window.CSRF_TOKEN = token;
            }
        }

        window.handleSessionExpired = function(redirectUrl) {
            if (window.__sessionRedirecting) return;
            window.__sessionRedirecting = true;
            var target = redirectUrl || '{{ route("login") }}';
            if (typeof window.showToast === 'function') {
                window.showToast('warning', 'Sesi Anda berakhir otomatis setelah 10 menit tidak aktif. Mengarahkan ke halaman login...');
            }
            setTimeout(function() {
                window.location.href = target;
            }, 600);
        };

        function refreshCsrfToken(forceReloadIfFailed) {
            return fetch('{{ route("csrf.token") }}', {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(function(res) {
                if (res.status === 401) {
                    return res.json().catch(function() { return {}; }).then(function(errData) {
                        window.handleSessionExpired(errData && errData.redirect ? errData.redirect : null);
                        return null;
                    });
                }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function(data) {
                if (data && data.token) {
                    applyFreshCsrfToken(data.token);
                    return data.token;
                }
                return null;
            })
            .catch(function() {
                if (forceReloadIfFailed) {
                    window.location.reload();
                }
                return null;
            });
        }

        @if(auth()->check())
        (function() {
            var HEARTBEAT_URL = '{{ route("session.heartbeat") }}';
            var HEARTBEAT_INTERVAL_MS = 120000; // Perpanjang cookie 10 menit setiap 2 menit selama tab aktif & online
            var ACTIVITY_THROTTLE_MS = 60000;
            var IDLE_LIMIT_MS = 600000; // 10 menit
            var lastSyncAt = Date.now();
            var heartbeatInFlight = false;

            function getCsrf() {
                var meta = document.querySelector('meta[name="csrf-token"]');
                return meta ? meta.getAttribute('content') : '';
            }

            function sendSessionHeartbeat(forceCheck) {
                if (window.__sessionRedirecting || heartbeatInFlight) return;
                if (!forceCheck && (document.visibilityState !== 'visible' || navigator.onLine === false)) {
                    return;
                }
                if (navigator.onLine === false) return;

                heartbeatInFlight = true;
                fetch(HEARTBEAT_URL, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': getCsrf()
                    },
                    body: '{}'
                })
                .then(function(res) {
                    if (res.status === 401) {
                        return res.json().catch(function() { return {}; }).then(function(errData) {
                            window.handleSessionExpired(errData && errData.redirect ? errData.redirect : null);
                            return null;
                        });
                    }
                    if (res.status === 419) {
                        return refreshCsrfToken(false).then(function(freshToken) {
                            if (!freshToken) return null;
                            return fetch(HEARTBEAT_URL, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: {
                                    'Accept': 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-Requested-With': 'XMLHttpRequest',
                                    'X-CSRF-TOKEN': freshToken
                                },
                                body: '{}'
                            }).then(function(retryRes) {
                                if (retryRes.status === 401) {
                                    window.handleSessionExpired(null);
                                    return null;
                                }
                                return retryRes.ok ? retryRes.json() : null;
                            });
                        });
                    }
                    return res.ok ? res.json() : null;
                })
                .then(function(data) {
                    if (data && data.active) {
                        lastSyncAt = Date.now();
                        if (data.token) {
                            applyFreshCsrfToken(data.token);
                        }
                    }
                })
                .catch(function() {
                    // Saat offline sementara, jangan paksa logout; cek ulang saat kembali online.
                })
                .finally(function() {
                    heartbeatInFlight = false;
                });
            }

            function onUserInteraction() {
                if (document.visibilityState !== 'visible' || navigator.onLine === false) return;
                if ((Date.now() - lastSyncAt) >= ACTIVITY_THROTTLE_MS) {
                    sendSessionHeartbeat(false);
                }
            }

            ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function(evt) {
                window.addEventListener(evt, onUserInteraction, { passive: true });
            });

            // 1. Mobile BFCache & Navigasi Riwayat: verifikasi sesi saat halaman muncul kembali
            window.addEventListener('pageshow', function(event) {
                if (event.persisted || (window.performance && window.performance.navigation && window.performance.navigation.type === 2)) {
                    sendSessionHeartbeat(true);
                }
            });

            // 2. Kembali ke tab / layar HP menyala: cek langsung apakah sesi > 10 menit atau masih aktif
            document.addEventListener('visibilitychange', function() {
                if (document.visibilityState === 'visible') {
                    sendSessionHeartbeat(true);
                }
            });

            // 3. Jendela kembali fokus atau koneksi internet kembali online
            window.addEventListener('focus', function() {
                if ((Date.now() - lastSyncAt) >= ACTIVITY_THROTTLE_MS || (Date.now() - lastSyncAt) >= IDLE_LIMIT_MS) {
                    sendSessionHeartbeat(true);
                }
            });

            window.addEventListener('online', function() {
                if (document.visibilityState === 'visible') {
                    sendSessionHeartbeat(true);
                }
            });

            // 4. Interval kehadiran online: hanya aktif saat pengguna benar-benar berada di tab web & online
            setInterval(function() {
                if (document.visibilityState === 'visible' && navigator.onLine !== false) {
                    sendSessionHeartbeat(false);
                }
            }, HEARTBEAT_INTERVAL_MS);
        })();
        @endif

        // 5. Pre-submit guard: pastikan token terbaru sebelum form dikirim
        document.addEventListener('submit', function(e) {
            var form = e.target;
            if (form && form.method && form.method.toUpperCase() === 'POST') {
                var metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                if (metaToken) {
                    var tokenInput = form.querySelector('input[name="_token"]');
                    if (tokenInput && (!tokenInput.value || tokenInput.value !== metaToken)) {
                        tokenInput.value = metaToken;
                    }
                }
            }
        }, true);
    </script>
    @stack('scripts')
</body>
</html>
