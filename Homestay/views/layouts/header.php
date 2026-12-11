<?php
    $isLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $role = $isLoggedIn ? strtolower(trim((string)($_SESSION["role"] ?? "customer"))) : "guest";
    $currentPage = $currentPage ?? ($_GET['page'] ?? 'home');

    // Setup role-specific info and fallbacks
    if ($role === "admin") {
        $userName = $_SESSION["name"] ?? "Admin Supervisor";
        $userRoleSubtitle = $_SESSION["email"] ?? "admin@goldenhomestay.com";
        $avatarClass = "avatar_admin";
        $defaultInitials = "AD";
    } elseif ($role === "staff") {
        $userName = $_SESSION["name"] ?? "Kamal Aris";
        $userRoleSubtitle = "Senior Technician (Staff)";
        $avatarClass = "avatar_staff";
        $defaultInitials = "KM";
    } elseif ($isLoggedIn) {
        $userName = $_SESSION["name"] ?? "Alice Johnson";
        $userRoleSubtitle = "Active Profile";
        $avatarClass = "avatar_customer";
        $defaultInitials = "AJ";
    } else {
        $userName = "Guest";
        $userRoleSubtitle = "Browse Only";
        $avatarClass = "avatar_guest";
        $defaultInitials = "GU";
    }

    // Extract initials from name if available
    $nameParts = array_filter(explode(" ", trim($userName)));
    if (count($nameParts) >= 2) {
        $userInitials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));
    } elseif (count($nameParts) === 1) {
        $userInitials = strtoupper(substr($nameParts[0], 0, 2));
    } else {
        $userInitials = $defaultInitials;
    }
?>
<header class="header <?= $role === 'admin' ? 'header_admin' : '' ?>">
    <div class="header_container">
        <!-- Brand Logo -->
        <div class="brand_container">
            <a href="/Mini_Project/Homestay/public/index.php" class="home_btn">
                <span class="brand_icon"><img src="/Mini_Project/Homestay/public/assest/images/icon/brand_logo.png?v=1" alt="Golden Homestay" class="brand_logo_img"></span>
                <h3 class="brand_title">Golden Homestay</h3>
            </a>

            <?php if ($role === "admin"): ?>
                <span class="admin_console_tag">Admin Console</span>
            <?php endif; ?>
        </div>

        <?php if ($role === "customer"): ?>
            <!-- Customer Navigation Menu (Desktop: Center Bar | Mobile: Dropdown underneath) -->
            <div class="nav_menu" id="Nav_bar">
                <nav class="nav_bar">
                    <a href="/Mini_Project/Homestay/public/index.php?page=home" class="nav_link <?= ($currentPage === 'home') ? 'active' : '' ?>">Home</a>
                    <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="nav_link <?= ($currentPage === 'rooms') ? 'active' : '' ?>">Suites &amp; Rates</a>
                    <a href="/Mini_Project/Homestay/public/resident.php" class="nav_link <?= ($currentPage === 'resident') ? 'active' : '' ?>">Guest Portal</a>
                    <a href="/Mini_Project/Homestay/public/profile.php" class="nav_link <?= ($currentPage === 'profile') ? 'active' : '' ?>">My Profile</a>
                </nav>

                <!-- Mobile only: Profile & Logout inside the dropdown -->
                <div class="mobile_user_actions">
                    <a href="/Mini_Project/Homestay/public/profile.php" class="user_profile user_profile_link <?= ($currentPage === 'profile') ? 'is_active' : '' ?>">
                        <div class="profile_avatar <?= $avatarClass ?>"><?= $userInitials ?></div>
                        <div class="profile_details">
                            <span class="profile_name"><?= htmlspecialchars($userName) ?></span>
                            <small class="profile_role"><?= htmlspecialchars($userRoleSubtitle) ?></small>
                        </div>
                    </a>
                    <a href="/Mini_Project/Homestay/public/index.php?action=logout" class="logout_btn" title="Logout" style="text-decoration: none;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-box-arrow-right" viewBox="0 0 16 16">
                            <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z" />
                            <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z" />
                        </svg>
                        <span>Logout</span>
                    </a>
                </div>
            </div>

        <?php elseif ($role === "staff"): ?>
            <!-- Staff Navigation Menu (Desktop: Center Bar | Mobile: Dropdown underneath) -->
            <div class="nav_menu" id="Nav_bar">
                <nav class="nav_bar">
                    <a href="/Mini_Project/Homestay/public/index.php?page=home" class="nav_link <?= ($currentPage === 'home') ? 'active' : '' ?>">Home</a>
                    <a href="/Mini_Project/Homestay/public/staff.php" class="nav_link <?= ($currentPage === 'staff_board') ? 'active' : '' ?>">Staff Board</a>
                </nav>

                <!-- Mobile only: Profile & Logout inside the dropdown -->
                <div class="mobile_user_actions">
                    <div class="user_profile">
                        <div class="profile_avatar <?= $avatarClass ?>"><?= $userInitials ?></div>
                        <div class="profile_details">
                            <span class="profile_name"><?= htmlspecialchars($userName) ?></span>
                            <small class="profile_role"><?= htmlspecialchars($userRoleSubtitle) ?></small>
                        </div>
                    </div>
                    <a href="/Mini_Project/Homestay/public/index.php?action=logout" class="logout_btn" title="Logout" style="text-decoration: none;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-box-arrow-right" viewBox="0 0 16 16">
                            <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z" />
                            <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z" />
                        </svg>
                        <span>Logout</span>
                    </a>
                </div>
            </div>

        <?php elseif ($role === "admin"): ?>
            <?php
                $adminMorePages = ['admin_timetable', 'admin_mc', 'admin_payments', 'rooms'];
                $isAdminMoreActive = in_array($currentPage, $adminMorePages, true);
            ?>
            <!-- Admin Navigation Menu (Desktop: 3 Primary Links + Top-Down More Menu | Tablet & Mobile: Full Dropdown) -->
            <div class="nav_menu admin_nav_menu" id="Nav_bar">
                <nav class="nav_bar" aria-label="Admin navigation">
                    <a href="/Mini_Project/Homestay/public/index.php?page=home" class="nav_link <?= ($currentPage === 'home') ? 'active' : '' ?>">Home</a>
                    <a href="/Mini_Project/Homestay/public/admin_rooms.php" class="nav_link <?= ($currentPage === 'admin_rooms') ? 'active' : '' ?>">Room Inventory</a>
                    <a href="/Mini_Project/Homestay/public/admin_reservations.php" class="nav_link <?= ($currentPage === 'admin_reservations') ? 'active' : '' ?>">Reservations</a>

                    <div class="admin_more_dropdown" id="Admin_more_dropdown">
                        <button
                            type="button"
                            class="nav_link admin_more_btn <?= $isAdminMoreActive ? 'active' : '' ?>"
                            id="Admin_more_btn"
                            aria-haspopup="true"
                            aria-expanded="false"
                            aria-controls="Admin_more_menu"
                        >
                            <span>More</span>
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="currentColor" class="admin_more_chevron" viewBox="0 0 16 16" aria-hidden="true">
                                <path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708" />
                            </svg>
                        </button>
                        <div class="admin_more_menu" id="Admin_more_menu" role="menu">
                            <a href="/Mini_Project/Homestay/public/admin_timetable.php" class="nav_link <?= ($currentPage === 'admin_timetable') ? 'active' : '' ?>" role="menuitem">
                                <i class="fa-regular fa-calendar-days" aria-hidden="true"></i>
                                <span>Staff Timetable Scheduler</span>
                            </a>
                            <a href="/Mini_Project/Homestay/public/admin_mc.php" class="nav_link <?= ($currentPage === 'admin_mc') ? 'active' : '' ?>" role="menuitem">
                                <i class="fa-solid fa-notes-medical" aria-hidden="true"></i>
                                <span>MC Approvals &amp; Replacement</span>
                            </a>
                            <a href="/Mini_Project/Homestay/public/admin_payments.php" class="nav_link <?= ($currentPage === 'admin_payments') ? 'active' : '' ?>" role="menuitem">
                                <i class="fa-solid fa-money-bill-transfer" aria-hidden="true"></i>
                                <span>Payments &amp; Sales</span>
                            </a>
                            <a href="/Mini_Project/Homestay/public/rooms.php" class="nav_link <?= ($currentPage === 'rooms') ? 'active' : '' ?>" role="menuitem">
                                <i class="fa-solid fa-bed" aria-hidden="true"></i>
                                <span>Customer View</span>
                            </a>
                        </div>
                    </div>
                </nav>

                <!-- Mobile only: Profile & Logout inside the dropdown -->
                <div class="mobile_user_actions">
                    <div class="user_profile">
                        <div class="profile_avatar <?= $avatarClass ?>"><?= $userInitials ?></div>
                        <div class="profile_details">
                            <span class="profile_name"><?= htmlspecialchars($userName) ?></span>
                            <small class="profile_role"><?= htmlspecialchars($userRoleSubtitle) ?></small>
                        </div>
                    </div>
                    <a href="/Mini_Project/Homestay/public/index.php?action=logout" class="logout_btn" title="Logout" style="text-decoration: none;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-box-arrow-right" viewBox="0 0 16 16">
                            <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z" />
                            <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z" />
                        </svg>
                        <span>Logout</span>
                    </a>
                </div>
            </div>

        <?php else: ?>
            <!-- Guest Navigation Menu (View only: Home & Suites) -->
            <div class="nav_menu" id="Nav_bar">
                <nav class="nav_bar">
                    <a href="/Mini_Project/Homestay/public/index.php?page=home" class="nav_link <?= ($currentPage === 'home') ? 'active' : '' ?>">Home</a>
                    <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="nav_link <?= ($currentPage === 'rooms') ? 'active' : '' ?>">Suites &amp; Rates</a>
                </nav>

                <!-- Mobile only: Sign In inside the dropdown -->
                <div class="mobile_user_actions">
                    <a href="/Mini_Project/Homestay/public/login.php" class="btn_header_signin" style="width: 100%; justify-content: center;">
                        <i class="fas fa-arrow-right-to-bracket"></i>
                        <span>Sign In</span>
                    </a>
                </div>
            </div>
        <?php endif; ?>

        <!-- Header Actions (Right) -->
        <div class="header_actions">
            <?php if ($isLoggedIn): ?>
                <?php if ($role === "customer"): ?>
                    <!-- Family Cart Button -->
                    <button class="cart" title="View Cart">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-cart3" viewBox="0 0 16 16">
                            <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M3.102 4l1.313 7h8.17l1.313-7zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2m7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
                        </svg>
                        <span class="cart_label">Family Cart</span>
                        <span class="cart_badge" id="Cart_badge">0</span>
                    </button>
                <?php endif; ?>

                <!-- Desktop User Profile & Logout -->
                <div class="desktop_user_actions">
                    <?php if ($role === "customer"): ?>
                        <a href="/Mini_Project/Homestay/public/profile.php" class="user_profile user_profile_link <?= ($currentPage === 'profile') ? 'is_active' : '' ?>" title="Open My Profile &amp; Security">
                            <div class="profile_avatar <?= $avatarClass ?>"><?= $userInitials ?></div>
                            <div class="profile_details">
                                <span class="profile_name"><?= htmlspecialchars($userName) ?></span>
                                <small class="profile_role"><?= htmlspecialchars($userRoleSubtitle) ?></small>
                            </div>
                        </a>
                    <?php else: ?>
                        <div class="user_profile">
                            <div class="profile_avatar <?= $avatarClass ?>"><?= $userInitials ?></div>
                            <div class="profile_details">
                                <span class="profile_name"><?= htmlspecialchars($userName) ?></span>
                                <small class="profile_role"><?= htmlspecialchars($userRoleSubtitle) ?></small>
                            </div>
                        </div>
                    <?php endif; ?>

                    <a href="/Mini_Project/Homestay/public/index.php?action=logout" class="logout_btn" title="Logout" style="text-decoration: none; display: inline-flex; align-items: center; justify-content: center;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="bi bi-box-arrow-right" viewBox="0 0 16 16">
                            <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z" />
                            <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z" />
                        </svg>
                    </a>
                </div>
            <?php else: ?>
                <!-- Guest View: Prominent Sign In CTA -->
                <a href="/Mini_Project/Homestay/public/login.php" class="btn_header_signin">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    <span>Sign In</span>
                </a>
            <?php endif; ?>

            <!-- Mobile 3-Dot Toggle Button -->
            <button class="three_dot_btn_header" id="Three_dot_btn_header" aria-label="Toggle menu" aria-expanded="false" aria-controls="Nav_bar" title="More options">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" class="bi bi-three-dots-vertical" viewBox="0 0 16 16">
                    <path d="M9.5 13a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0m0-5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0m0-5a1.5 1.5 0 1 1-3 0 1.5 1.5 0 0 1 3 0" />
                </svg>
            </button>
        </div>
    </div>
</header>
