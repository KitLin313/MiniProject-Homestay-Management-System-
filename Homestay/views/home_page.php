<?php
    $currentPage = "home";

    // Ensure database connection
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
    }

    $isLoggedInHome = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $homeUserRole = $isLoggedInHome ? strtolower(trim((string)($_SESSION["role"] ?? "customer"))) : "guest";
    $canBookHome = ($homeUserRole === "guest" || $homeUserRole === "customer");

    if ($homeUserRole === "admin") {
        require_once(__DIR__ . "/../app/repository/AdminLeaveRepository.php");
        require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
        require_once(__DIR__ . "/../app/repository/PaymentRepository.php");
        require_once(__DIR__ . "/../app/repository/RoomRepository.php");

        $pendingMcRequests = [];
        $pendingDateChanges = [];
        $allPayments = [];
        $roomStats = ['total' => 0, 'available' => 0, 'occupied' => 0, 'maintenance' => 0, 'occupancy_rate' => 0];

        try {
            $leaveRepo = new AdminLeaveRepository($conn);
            $allLeaveRequests = $leaveRepo->getLeaveRequests();
            $pendingMcRequests = array_values(array_filter($allLeaveRequests, static fn($r) => ($r['review_status'] ?? '') === 'PENDING'));
        } catch (Throwable $e) {
            error_log('Admin home MC summary load failed: ' . $e->getMessage());
        }

        try {
            $resRepo = new ReservationRepository($conn);
            $pendingDateChanges = $resRepo->getPendingDateChangeRequests();
        } catch (Throwable $e) {
            error_log('Admin home date-change summary load failed: ' . $e->getMessage());
        }

        try {
            $payRepo = new PaymentRepository($conn);
            $allPayments = $payRepo->getAllPayments();
        } catch (Throwable $e) {
            error_log('Admin home payments summary load failed: ' . $e->getMessage());
        }

        try {
            $roomRepo = new RoomRepository($conn ?? null);
            $roomStats = $roomRepo->getRoomStats();
        } catch (Throwable $e) {
            error_log('Admin home room stats load failed: ' . $e->getMessage());
        }

        $pendingMcCount = count($pendingMcRequests);
        $pendingDcrCount = count($pendingDateChanges);

        $pendingVoidPayments = array_values(array_filter(
            $allPayments,
            static fn($p) => strtoupper(trim((string)($p['payment_status'] ?? ''))) === 'IN PROGRESS'
                && strtoupper(trim((string)($p['reservation_status'] ?? ''))) === 'CANCEL'
        ));
        $pendingVoidCount = count($pendingVoidPayments);
        $pendingVoidTotal = array_sum(array_map(static fn($p) => (float)($p['grand_total'] ?? 0), $pendingVoidPayments));

        $paidPayments = array_values(array_filter(
            $allPayments,
            static fn($p) => strtoupper(trim((string)($p['payment_status'] ?? ''))) === 'PAID'
        ));
        $voidedPayments = array_values(array_filter(
            $allPayments,
            static fn($p) => strtoupper(trim((string)($p['payment_status'] ?? ''))) === 'VOID'
        ));
        $paidCount = count($paidPayments);
        $paidTotal = array_sum(array_map(static fn($p) => (float)($p['grand_total'] ?? 0), $paidPayments));
        $voidedCount = count($voidedPayments);
        $voidedTotal = array_sum(array_map(static fn($p) => (float)($p['grand_total'] ?? 0), $voidedPayments));
        $totalPendingProcesses = $pendingMcCount + $pendingDcrCount + $pendingVoidCount;

        // Payment method breakdown for paid sales
        $methodSummary = ['Card' => ['count' => 0, 'total' => 0.0], 'DuitNow QR' => ['count' => 0, 'total' => 0.0]];
        foreach ($paidPayments as $payItem) {
            $methodKey = trim((string)($payItem['payment_method'] ?? 'Card'));
            if (!isset($methodSummary[$methodKey])) {
                $methodSummary[$methodKey] = ['count' => 0, 'total' => 0.0];
            }
            $methodSummary[$methodKey]['count']++;
            $methodSummary[$methodKey]['total'] += (float)($payItem['grand_total'] ?? 0);
        }

        // Latest sales records sorted newest first
        $recentPayments = array_values(array_filter(
            $allPayments,
            static fn($p) => in_array(strtoupper(trim((string)($p['payment_status'] ?? ''))), ['PAID', 'VOID'], true)
        ));
        usort($recentPayments, static function ($a, $b) {
            return strcmp((string)($b['payment_datetime'] ?? ''), (string)($a['payment_datetime'] ?? ''));
        });
        $recentPayments = array_slice($recentPayments, 0, 4);

        include(__DIR__ . "/layouts/head.php");
        include(__DIR__ . "/layouts/header.php");
?>
<main class="admin-rooms-page admin-home-page">
    <header class="admin-home-heading">
        <div>
            <p class="admin-home-eyebrow">ADMIN CONSOLE</p>
            <h1><i class="fa-solid fa-gauge-high"></i> Operations Summary &amp; Sales Report</h1>
            <p>Review pending approvals, void payment requests, and live sales performance, or click any card to proceed.</p>
        </div>
        <div class="admin-home-quick-links">
            <a href="/Mini_Project/Homestay/public/admin_rooms.php" class="admin-home-chip-link">
                <i class="fa-solid fa-bed"></i> Room Inventory
            </a>
            <a href="/Mini_Project/Homestay/public/admin_timetable.php" class="admin-home-chip-link">
                <i class="fa-regular fa-calendar-days"></i> Staff Timetable
            </a>
        </div>
    </header>

    <!-- Pending Processes & Sales KPI Ribbon -->
    <section class="admin-stats-ribbon" aria-label="Pending processes and sales summary">
        <div class="admin-stats-grid admin-home-kpi-grid">
            <a href="/Mini_Project/Homestay/public/admin_mc.php?status=pending" class="stat-widget admin-home-kpi-card">
                <div class="stat-icon icon-danger">
                    <i class="fa-solid fa-notes-medical"></i>
                </div>
                <div class="admin-home-kpi-body">
                    <span class="stat-label">Pending MC Approvals</span>
                    <div class="stat-value text-danger"><?= $pendingMcCount ?> Pending</div>
                    <span class="admin-home-kpi-cta">Review &amp; assign staff <i class="fa-solid fa-arrow-right"></i></span>
                </div>
            </a>

            <a href="/Mini_Project/Homestay/public/admin_reservations.php?status=PENDING" class="stat-widget admin-home-kpi-card">
                <div class="stat-icon icon-warning">
                    <i class="fas fa-clock"></i>
                </div>
                <div class="admin-home-kpi-body">
                    <span class="stat-label">Pending Date Changes</span>
                    <div class="stat-value" style="color: #b45309;"><?= $pendingDcrCount ?> Pending</div>
                    <span class="admin-home-kpi-cta">Review stay changes <i class="fa-solid fa-arrow-right"></i></span>
                </div>
            </a>

            <a href="/Mini_Project/Homestay/public/admin_payments.php?status=REFUND_REVIEW" class="stat-widget admin-home-kpi-card">
                <div class="stat-icon icon-info">
                    <i class="fa-solid fa-money-bill-transfer"></i>
                </div>
                <div class="admin-home-kpi-body">
                    <span class="stat-label">Pending Void Payments</span>
                    <div class="stat-value" style="color: #0f766e;">
                        <?= $pendingVoidCount ?> Pending
                        <small>RM <?= number_format($pendingVoidTotal, 2) ?></small>
                    </div>
                    <span class="admin-home-kpi-cta">Review refund requests <i class="fa-solid fa-arrow-right"></i></span>
                </div>
            </a>

            <a href="/Mini_Project/Homestay/public/admin_payments.php?status=PAID" class="stat-widget admin-home-kpi-card">
                <div class="stat-icon icon-success">
                    <i class="fa-solid fa-chart-line"></i>
                </div>
                <div class="admin-home-kpi-body">
                    <span class="stat-label">Paid Sales Report</span>
                    <div class="stat-value text-success">RM <?= number_format($paidTotal, 2) ?></div>
                    <span class="admin-home-kpi-cta"><?= $paidCount ?> paid records <i class="fa-solid fa-arrow-right"></i></span>
                </div>
            </a>
        </div>
    </section>

    <div class="admin-home-grid">
        <!-- Left Column: Pending Processes Action Queues -->
        <section class="admin-inventory-card admin-home-panel">
            <div class="admin-card-header admin-home-card-header">
                <div>
                    <h2 class="admin-card-title">
                        <i class="fa-solid fa-list-check text-primary"></i>
                        Pending Processes Queue
                    </h2>
                    <span class="admin-card-subtitle">Click any section or item below to jump straight to its approval page.</span>
                </div>
                <span class="admin-home-count-pill <?= $totalPendingProcesses > 0 ? 'is-alert' : 'is-clear' ?>">
                    <?= $totalPendingProcesses ?> Total Pending
                </span>
            </div>

            <div class="admin-home-queues">
                <!-- Queue 1: MC Approvals & Replacement -->
                <div class="admin-home-queue-block">
                    <div class="admin-home-queue-head">
                        <div class="admin-home-queue-title">
                            <span class="admin-home-queue-dot is-danger"></span>
                            <h3>MC Approvals &amp; Replacement</h3>
                            <span class="admin-home-mini-badge"><?= $pendingMcCount ?> Pending</span>
                        </div>
                        <a href="/Mini_Project/Homestay/public/admin_mc.php?status=pending" class="admin-home-jump-btn">
                            Proceed <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                    <?php if ($pendingMcCount === 0): ?>
                        <div class="admin-home-empty-row">
                            <i class="fa-solid fa-circle-check"></i> All staff medical certificate requests have been reviewed.
                        </div>
                    <?php else: ?>
                        <div class="admin-home-item-list">
                            <?php foreach (array_slice($pendingMcRequests, 0, 3) as $mcItem):
                                $mcRefCode = 'MC-' . $mcItem['leave_id'];
                            ?>
                                <a href="/Mini_Project/Homestay/public/admin_mc.php?search=<?= rawurlencode($mcRefCode) ?>" class="admin-home-item-row">
                                    <div class="admin-home-item-main">
                                        <strong><?= htmlspecialchars($mcRefCode) ?> &middot; <?= htmlspecialchars((string)$mcItem['staff_name']) ?></strong>
                                        <span>
                                            <?= htmlspecialchars((string)($mcItem['position'] ?: 'Staff')) ?>
                                            &bull; <?= date('d M', strtotime((string)$mcItem['start_date'])) ?> &ndash; <?= date('d M Y', strtotime((string)$mcItem['end_date'])) ?>
                                        </span>
                                    </div>
                                    <span class="admin-home-row-action">Review <i class="fa-solid fa-chevron-right"></i></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($pendingMcCount > 3): ?>
                            <a href="/Mini_Project/Homestay/public/admin_mc.php?status=pending" class="admin-home-more-link">
                                + <?= $pendingMcCount - 3 ?> more pending MC approval<?= ($pendingMcCount - 3) === 1 ? '' : 's' ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Queue 2: Reservation Date Changes -->
                <div class="admin-home-queue-block">
                    <div class="admin-home-queue-head">
                        <div class="admin-home-queue-title">
                            <span class="admin-home-queue-dot is-warning"></span>
                            <h3>Reservation Date Changes</h3>
                            <span class="admin-home-mini-badge"><?= $pendingDcrCount ?> Pending</span>
                        </div>
                        <a href="/Mini_Project/Homestay/public/admin_reservations.php?status=PENDING" class="admin-home-jump-btn">
                            Proceed <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                    <?php if ($pendingDcrCount === 0): ?>
                        <div class="admin-home-empty-row">
                            <i class="fa-solid fa-circle-check"></i> No pending reservation date-change requests requiring approval.
                        </div>
                    <?php else: ?>
                        <div class="admin-home-item-list">
                            <?php foreach (array_slice($pendingDateChanges, 0, 3) as $dcrItem): ?>
                                <a href="/Mini_Project/Homestay/public/admin_reservations.php?search=<?= rawurlencode((string)$dcrItem['booking_reference']) ?>&amp;request_id=<?= rawurlencode((string)$dcrItem['request_id']) ?>" class="admin-home-item-row">
                                    <div class="admin-home-item-main">
                                        <strong><?= htmlspecialchars((string)$dcrItem['booking_reference']) ?> &middot; <?= htmlspecialchars((string)$dcrItem['customer_name']) ?></strong>
                                        <span>
                                            Requested: <?= date('d M', strtotime((string)$dcrItem['requested_check_in'])) ?> &ndash; <?= date('d M Y', strtotime((string)$dcrItem['requested_check_out'])) ?>
                                            (<?= (int)$dcrItem['requested_duration'] ?> Nights)
                                        </span>
                                    </div>
                                    <span class="admin-home-row-action">Review <i class="fa-solid fa-chevron-right"></i></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($pendingDcrCount > 3): ?>
                            <a href="/Mini_Project/Homestay/public/admin_reservations.php?status=PENDING" class="admin-home-more-link">
                                + <?= $pendingDcrCount - 3 ?> more pending date change<?= ($pendingDcrCount - 3) === 1 ? '' : 's' ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- Queue 3: Void / Refund Payment Reviews -->
                <div class="admin-home-queue-block">
                    <div class="admin-home-queue-head">
                        <div class="admin-home-queue-title">
                            <span class="admin-home-queue-dot is-info"></span>
                            <h3>Void / Refund Payment Reviews</h3>
                            <span class="admin-home-mini-badge"><?= $pendingVoidCount ?> Pending</span>
                        </div>
                        <a href="/Mini_Project/Homestay/public/admin_payments.php?status=REFUND_REVIEW" class="admin-home-jump-btn">
                            Proceed <i class="fa-solid fa-arrow-right"></i>
                        </a>
                    </div>

                    <?php if ($pendingVoidCount === 0): ?>
                        <div class="admin-home-empty-row">
                            <i class="fa-solid fa-circle-check"></i> No cancelled bookings awaiting void/refund approval.
                        </div>
                    <?php else: ?>
                        <div class="admin-home-item-list">
                            <?php foreach (array_slice($pendingVoidPayments, 0, 3) as $voidItem): ?>
                                <a href="/Mini_Project/Homestay/public/admin_payments.php?search=<?= rawurlencode((string)$voidItem['payment_id']) ?>" class="admin-home-item-row">
                                    <div class="admin-home-item-main">
                                        <strong><?= htmlspecialchars((string)$voidItem['payment_id']) ?> (GHS-2026-<?= htmlspecialchars((string)$voidItem['reservation_id']) ?>) &middot; <?= htmlspecialchars((string)$voidItem['customer_name']) ?></strong>
                                        <span>
                                            <?= htmlspecialchars((string)$voidItem['payment_method']) ?> &bull; RM <?= number_format((float)$voidItem['grand_total'], 2) ?>
                                        </span>
                                    </div>
                                    <span class="admin-home-row-action">Approve / Reject <i class="fa-solid fa-chevron-right"></i></span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <?php if ($pendingVoidCount > 3): ?>
                            <a href="/Mini_Project/Homestay/public/admin_payments.php?status=REFUND_REVIEW" class="admin-home-more-link">
                                + <?= $pendingVoidCount - 3 ?> more pending refund review<?= ($pendingVoidCount - 3) === 1 ? '' : 's' ?>
                            </a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- Right Column: Sales Report & Operations Snapshot -->
        <section class="admin-inventory-card admin-home-panel">
            <div class="admin-card-header admin-home-card-header">
                <div>
                    <h2 class="admin-card-title">
                        <i class="fa-solid fa-file-invoice-dollar text-primary"></i>
                        Sales Report Snapshot
                    </h2>
                    <span class="admin-card-subtitle">Live revenue cleared, approved voids, and payment breakdown.</span>
                </div>
                <a href="/Mini_Project/Homestay/public/admin_payments.php" class="admin-home-jump-btn">
                    Full Report <i class="fa-solid fa-arrow-right"></i>
                </a>
            </div>

            <div class="admin-home-sales-summary">
                <div class="admin-home-sales-metric">
                    <span>Paid Sales (<?= $paidCount ?>)</span>
                    <strong class="text-success">RM <?= number_format($paidTotal, 2) ?></strong>
                </div>
                <div class="admin-home-sales-metric">
                    <span>Voided Refunds (<?= $voidedCount ?>)</span>
                    <strong style="color: #dc2626;">RM <?= number_format($voidedTotal, 2) ?></strong>
                </div>
                <div class="admin-home-sales-metric">
                    <span>Awaiting Void Review (<?= $pendingVoidCount ?>)</span>
                    <strong style="color: #b45309;">RM <?= number_format($pendingVoidTotal, 2) ?></strong>
                </div>
            </div>

            <div class="admin-home-methods-box">
                <div class="admin-home-section-label">Paid Sales by Method</div>
                <?php foreach ($methodSummary as $methodName => $methodData):
                    $pct = $paidTotal > 0 ? round(($methodData['total'] / $paidTotal) * 100) : 0;
                ?>
                    <div class="admin-home-method-row">
                        <div class="admin-home-method-head">
                            <span><strong><?= htmlspecialchars($methodName) ?></strong> (<?= (int)$methodData['count'] ?>)</span>
                            <span>RM <?= number_format((float)$methodData['total'], 2) ?> (<?= $pct ?>%)</span>
                        </div>
                        <div class="admin-home-progress-track">
                            <div class="admin-home-progress-fill" style="width: <?= $pct ?>%;"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="admin-home-recent-sales">
                <div class="admin-home-section-label">Recent Sales &amp; Void Activity</div>
                <?php if (empty($recentPayments)): ?>
                    <div class="admin-home-empty-row">No cleared or voided sales transactions recorded yet.</div>
                <?php else: ?>
                    <div class="admin-home-item-list">
                        <?php foreach ($recentPayments as $sale):
                            $saleStatus = strtoupper(trim((string)($sale['payment_status'] ?? 'PAID')));
                            $isVoidSale = $saleStatus === 'VOID';
                        ?>
                            <a href="/Mini_Project/Homestay/public/admin_payments.php?search=<?= rawurlencode((string)$sale['payment_id']) ?>" class="admin-home-item-row">
                                <div class="admin-home-item-main">
                                    <strong><?= htmlspecialchars((string)$sale['payment_id']) ?> &middot; <?= htmlspecialchars((string)$sale['customer_name']) ?></strong>
                                    <span>
                                        <?= date('d M Y, h:i A', strtotime((string)$sale['payment_datetime'])) ?>
                                        &bull; <?= htmlspecialchars((string)$sale['payment_method']) ?>
                                    </span>
                                </div>
                                <div class="admin-home-sale-right">
                                    <strong class="<?= $isVoidSale ? 'is-void' : 'is-paid' ?>">RM <?= number_format((float)$sale['grand_total'], 2) ?></strong>
                                    <span class="admin-home-sale-pill <?= $isVoidSale ? 'is-void' : 'is-paid' ?>"><?= htmlspecialchars($saleStatus) ?></span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <a href="/Mini_Project/Homestay/public/admin_rooms.php" class="admin-home-occupancy-footer">
                <div>
                    <span class="admin-home-section-label" style="margin-bottom: 2px;">Room Occupancy Snapshot</span>
                    <div class="admin-home-occ-stats">
                        <span><strong><?= (int)$roomStats['available'] ?></strong> Available</span>
                        <span>&bull;</span>
                        <span><strong><?= (int)$roomStats['occupied'] ?></strong> Occupied</span>
                        <span>&bull;</span>
                        <span><strong><?= (int)$roomStats['maintenance'] ?></strong> Maintenance</span>
                        <span>&bull;</span>
                        <span><strong><?= (int)$roomStats['occupancy_rate'] ?>%</strong> Occ.</span>
                    </div>
                </div>
                <span class="admin-home-row-action">Manage Rooms <i class="fa-solid fa-arrow-right"></i></span>
            </a>
        </section>
    </div>
</main>
<?php
        include(__DIR__ . "/layouts/footer.php");
        return;
    }

    require_once(__DIR__ . "/../app/repository/RoomRepository.php");
    $roomRepo = new RoomRepository($conn ?? null);

    // Default dates for availability preview: tomorrow to +4 days (3 nights)
    $defaultCheckIn = date('Y-m-d', strtotime('+1 day'));
    $defaultCheckOut = date('Y-m-d', strtotime('+4 days'));

    // Fetch rooms and room types
    $allRooms = $roomRepo->getAllRooms('all', null, $defaultCheckIn, $defaultCheckOut);
    $featuredRooms = array_slice($allRooms, 0, 3);
    $distinctTypes = $roomRepo->getRoomTypes();

    // Friendly display titles mapping matching web_prototype
    $titleMap = [
        'Single Deluxe' => 'Deluxe Studio Suite',
        'Double Standard' => 'Twin Passenger Deluxe',
        'Family Suite' => 'Family Vacation Retreat'
    ];

    // Fallback images matching web_prototype
    $fallbackMap = [
        'Single Deluxe' => 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80',
        'Double Standard' => 'https://images.unsplash.com/photo-1595526114035-0d45ed16cfbf?auto=format&fit=crop&w=600&q=80',
        'Family Suite' => 'https://images.unsplash.com/photo-1598928506311-c55ded91a20c?auto=format&fit=crop&w=600&q=80',
    ];

    function getHomeFacilityIcon($name) {
        $lower = strtolower($name);
        if (strpos($lower, 'air') !== false || strpos($lower, 'ac') !== false || strpos($lower, 'hvac') !== false) return '❄️';
        if (strpos($lower, 'wi-fi') !== false || strpos($lower, 'wifi') !== false || strpos($lower, 'internet') !== false) return '📶';
        if (strpos($lower, 'bath') !== false || strpos($lower, 'shower') !== false || strpos($lower, 'toilet') !== false) return '🛁';
        if (strpos($lower, 'study') !== false || strpos($lower, 'desk') !== false || strpos($lower, 'chair') !== false) return '💻';
        if (strpos($lower, 'tv') !== false || strpos($lower, 'screen') !== false) return '📺';
        if (strpos($lower, 'fridge') !== false || strpos($lower, 'kitchen') !== false || strpos($lower, 'cooler') !== false) return '🍳';
        if (strpos($lower, 'bed') !== false) return '🛏️';
        if (strpos($lower, 'parking') !== false) return '🅿️';
        return '✨';
    }

    include(__DIR__ . "/layouts/head.php");
    include(__DIR__ . "/layouts/header.php");
?>

<main>
    <!-- =========================================================================
         1. Hero Section & Availability Search Box
         ========================================================================= -->
    <section class="home_hero">
        <div class="home_hero_container">
            <!-- Left: Hero Headline & Description -->
            <div>
                <span class="hero_badge">
                    <span>🌴</span> Vacation, Tourist &amp; Long-Stay Homestay Living
                </span>
                <h1 class="hero_title">
                    Comfortable, Connected, &amp; Scenic <span class="hero_title_highlight">Homestay Retreat</span>
                </h1>
                <p class="hero_lead">
                    Welcome to Golden Homestay — providing exceptional stays for vacation passengers, holiday travelers, families, and short-or-extended stay guests. Fully furnished air-conditioned suites, keyless digital check-in, high-speed Wi-Fi, and personalized hospitality.
                </p>
                <div class="hero_cta_row">
                    <a href="/Mini_Project/Homestay/public/index.php?page=rooms&status=available" class="btn_hero_primary">
                        <i class="fas fa-magnifying-glass"></i> Explore Available Suites
                    </a>
                    <a href="#featured" class="btn_hero_secondary">
                        <i class="fas fa-bed"></i> View Rates &amp; Facilities
                    </a>
                </div>
            </div>

            <!-- Right: Search Availability Card -->
            <div class="hero_search_card">
                <h3 class="hero_search_title">
                    <i class="fas fa-calendar-check" style="color: #4f46e5;"></i>
                    <span>Book Your Stay</span>
                </h3>

                <form action="/Mini_Project/Homestay/public/index.php" method="GET">
                    <input type="hidden" name="page" value="rooms">
                    <input type="hidden" name="status" value="available">

                    <!-- Suite Category -->
                    <div class="search_input_group">
                        <label for="hero_room_type" class="search_label">Suite Category</label>
                        <select name="type" id="hero_room_type" class="search_select">
                            <option value="all">All Suite Types</option>
                            <?php foreach ($distinctTypes as $type): ?>
                                <option value="<?= htmlspecialchars($type) ?>">
                                    <?= htmlspecialchars($titleMap[$type] ?? $type) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Date Range Inputs -->
                    <div class="search_dates_grid">
                        <div>
                            <label for="hero_checkin" class="search_label">Check-In</label>
                            <input 
                                type="date" 
                                name="check_in" 
                                id="hero_checkin" 
                                class="search_date_input"
                                value="<?= htmlspecialchars($defaultCheckIn) ?>" 
                                min="<?= date('Y-m-d') ?>"
                                onchange="onHeroDateChange()"
                                required
                            >
                        </div>
                        <div>
                            <label for="hero_checkout" class="search_label">Check-Out</label>
                            <input 
                                type="date" 
                                name="check_out" 
                                id="hero_checkout" 
                                class="search_date_input"
                                value="<?= htmlspecialchars($defaultCheckOut) ?>" 
                                min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                                onchange="onHeroDateChange()"
                                required
                            >
                        </div>
                    </div>

                    <!-- Stay Duration Indicator -->
                    <div class="search_duration_badge">
                        <span><i class="fas fa-moon" style="color: #4f46e5; margin-right: 4px;"></i> Estimated Stay:</span>
                        <strong id="hero_duration_badge" style="color: #0f172a;">3 Nights</strong>
                    </div>

                    <button type="submit" class="btn_search_submit">
                        <i class="fas fa-magnifying-glass"></i> Search Available Suites
                    </button>
                </form>
            </div>
        </div>
    </section>

    <!-- =========================================================================
         2. Key Selling Points Ribbon
         ========================================================================= -->
    <section class="home_highlights_ribbon">
        <div class="highlights_container">
            <div class="highlight_item">
                <div class="highlight_icon"><i class="fas fa-wind"></i></div>
                <div>
                    <h4 class="highlight_title">Inverter AC &amp; Fan</h4>
                    <p class="highlight_desc">Individual climate control in every suite</p>
                </div>
            </div>
            <div class="highlight_item">
                <div class="highlight_icon"><i class="fas fa-wifi"></i></div>
                <div>
                    <h4 class="highlight_title">High-Speed Wi-Fi 6</h4>
                    <p class="highlight_desc">500 Mbps ultra-fast fiber connectivity</p>
                </div>
            </div>
            <div class="highlight_item">
                <div class="highlight_icon"><i class="fas fa-key"></i></div>
                <div>
                    <h4 class="highlight_title">Keyless Digital PIN</h4>
                    <p class="highlight_desc">Contactless self check-in anytime 24/7</p>
                </div>
            </div>
            <div class="highlight_item">
                <div class="highlight_icon"><i class="fas fa-shield-halved"></i></div>
                <div>
                    <h4 class="highlight_title">Zero Security Deposit</h4>
                    <p class="highlight_desc">Transparent nightly rate with 6% SST</p>
                </div>
            </div>
        </div>
    </section>

    <!-- =========================================================================
         3. Featured Homestay Suites Showcase (Live from MySQL via RoomRepository)
         ========================================================================= -->
    <section class="home_section" id="featured">
        <div class="home_container">
            <div class="section_header_row">
                <div>
                    <span class="section_tagline">Homestay Suites &amp; Accommodations</span>
                    <h2 class="section_title">Featured Homestay Units</h2>
                </div>
                <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="section_view_all">
                    View All Accommodations <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <div class="featured_grid">
                <?php foreach ($featuredRooms as $room): ?>
                    <?php
                        $rId = $room->getRoomId();
                        $statusCode = $room->getStatus();
                        if ($room->isOccupied()) {
                            $statusBadge = 'Booked';
                            $statusClass = 'booked';
                        } elseif ($room->isMaintenance()) {
                            $statusBadge = 'Maintenance';
                            $statusClass = 'maintenance';
                        } else {
                            $statusBadge = 'Available';
                            $statusClass = 'available';
                        }
                        $isAvailable = ($statusClass === 'available');

                        $suiteCode = $room->getSuiteCode();
                        $displayTitle = $titleMap[$room->getRoomType()] ?? $room->getRoomName();

                        $localImg = SchemaHelper::resolveRoomImageUrl($room->getPictureSupport(), $rId);
                        $fallbackImg = $fallbackMap[$room->getRoomType()] ?? "https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80";
                        $facilities = $room->getFacilities();

                        $facilitiesArray = [];
                        foreach ($facilities as $facItem) {
                            $fName = $facItem->getFacilityName();
                            $facilitiesArray[] = [
                                'id' => $facItem->getFacilityId(),
                                'name' => $fName,
                                'category' => $facItem->getCategory(),
                                'description' => $facItem->getDescription(),
                                'icon' => getHomeFacilityIcon($fName)
                            ];
                        }

                        $modalData = [
                            'id' => $rId,
                            'code' => $suiteCode,
                            'name' => $displayTitle,
                            'raw_name' => $room->getRoomName(),
                            'type' => $room->getRoomType(),
                            'price' => (float)$room->getPricePerNight(),
                            'status' => $statusClass,
                            'status_badge' => $statusBadge,
                            'desc' => $room->getDescription(),
                            'capacity' => $room->getCapacity(),
                            'image' => $localImg,
                            'fallback' => $fallbackImg,
                            'amenities' => $facilitiesArray,
                            'check_in' => $defaultCheckIn,
                            'check_out' => $defaultCheckOut
                        ];
                    ?>
                    <article class="room_card" style="box-shadow: 0 4px 12px rgba(15,23,42,0.05);">
                        <div class="card_img_wrapper">
                            <img 
                                src="<?= htmlspecialchars($localImg) ?>" 
                                alt="<?= htmlspecialchars($displayTitle) ?>"
                                onerror="this.onerror=null; this.src='<?= htmlspecialchars($fallbackImg) ?>';"
                                loading="lazy"
                            >
                            <span class="badge_status <?= $statusClass ?>">
                                <?php if ($statusClass === 'maintenance'): ?>
                                    <?= SchemaHelper::renderMaintenanceIcon(16) ?>
                                <?php endif; ?>
                                <?= htmlspecialchars($statusBadge) ?>
                            </span>
                            <span class="badge_suite_tag">
                                <?= htmlspecialchars($suiteCode) ?>
                            </span>
                        </div>

                        <div class="card_content">
                            <div class="card_header_row">
                                <h3 class="room_card_title"><?= htmlspecialchars($displayTitle) ?></h3>
                                <div class="room_price_wrapper">
                                    <span class="room_price_val">RM <?= number_format($room->getPricePerNight(), 0) ?></span>
                                    <span class="room_price_unit">/night</span>
                                </div>
                            </div>

                            <p class="room_card_desc"><?= htmlspecialchars($room->getDescription()) ?></p>

                            <div class="amenities_row">
                                <span class="amenity_tag tag_highlight">
                                    <span><?= ($room->getCapacity() > 1) ? '👥' : '👤' ?></span>
                                    <span><?= htmlspecialchars($room->getCapacity()) ?> <?= ($room->getCapacity() > 1) ? 'Guests' : 'Guest' ?></span>
                                </span>
                                <?php 
                                    $previewFacs = array_slice($facilities, 0, 2);
                                    foreach ($previewFacs as $fac): 
                                ?>
                                    <span class="amenity_tag">
                                        <span><?= getHomeFacilityIcon($fac->getFacilityName()) ?></span>
                                        <span><?= htmlspecialchars($fac->getFacilityName()) ?></span>
                                    </span>
                                <?php endforeach; ?>
                            </div>

                            <div class="card_actions">
                                <div class="action_btn_row">
                                    <button 
                                        type="button" 
                                        class="btn_details" 
                                        onclick="showHomeRoomDetails(<?= htmlspecialchars(json_encode($modalData), ENT_QUOTES) ?>)"
                                        title="View full suite details"
                                    >
                                        <i class="fas fa-circle-info"></i> Details
                                    </button>

                                    <?php if ($isAvailable && $canBookHome): ?>
                                        <button 
                                            type="button" 
                                            class="btn_reserve" 
                                            style="justify-content: center; cursor: pointer;"
                                            onclick="handleHomeBookNow('<?= htmlspecialchars($rId, ENT_QUOTES) ?>', '<?= $defaultCheckIn ?>', '<?= $defaultCheckOut ?>', 3)"
                                        >
                                            <i class="fas fa-bolt"></i> Book Now
                                        </button>
                                    <?php elseif ($isAvailable): ?>
                                        <button type="button" class="btn_booked_disabled" disabled title="Only customer accounts can make reservations">
                                            Customer Only
                                        </button>
                                    <?php elseif ($statusClass === 'maintenance'): ?>
                                        <button type="button" class="btn_maintenance_disabled" disabled title="Currently under scheduled maintenance">
                                            <span class="maint_icon_chip"><?= SchemaHelper::renderMaintenanceIcon(19) ?></span>
                                            <span>Maintenance</span>
                                        </button>
                                    <?php else: ?>
                                        <button type="button" class="btn_booked_disabled" disabled>
                                            <i class="fas fa-lock"></i> Booked
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>

    <!-- =========================================================================
         4. How It Works (3-Step Booking Process)
         ========================================================================= -->
    <section class="home_section home_section_alt">
        <div class="home_container">
            <div style="text-align: center; max-width: 680px; margin: 0 auto;">
                <span class="section_tagline">Simple, Transparent &amp; Secure</span>
                <h2 class="section_title">Seamless 3-Step Homestay Booking</h2>
                <p style="color: #64748b; font-size: 0.95rem; margin-top: 8px;">
                    Instant online reservation confirmation with safe, verified payment clearance and immediate room placement.
                </p>
            </div>

            <div class="steps_grid">
                <div class="step_card">
                    <div class="step_badge_num step_badge_1"><i class="fas fa-magnifying-glass"></i></div>
                    <h3 class="step_title">1. Select Suite &amp; Dates</h3>
                    <p class="step_desc">
                        Choose your preferred homestay suite, pick check-in and check-out dates, and inspect verified facilities.
                    </p>
                </div>

                <div class="step_card">
                    <div class="step_badge_num step_badge_2"><i class="fas fa-credit-card"></i></div>
                    <h3 class="step_title">2. Instant Secure Payment</h3>
                    <p class="step_desc">
                        Pay securely using Credit/Debit Card or DuitNow QR. Calculated dynamically with transparent 6% SST and zero hidden deposit.
                    </p>
                </div>

                <div class="step_card">
                    <div class="step_badge_num step_badge_3"><i class="fas fa-key"></i></div>
                    <h3 class="step_title">3. Keyless Self Check-In</h3>
                    <p class="step_desc">
                        Receive instant digital PIN voucher to unlock your suite door directly. Access all services in the Guest Portal.
                    </p>
                </div>
            </div>
        </div>
    </section>

    <!-- =========================================================================
         5. Guest Portal CTA Banner
         ========================================================================= -->
    <section class="home_section">
        <div class="home_container">
            <div class="portal_banner">
                <?php if ($homeUserRole === 'admin'): ?>
                    <div>
                        <h3 class="portal_banner_title">Admin Operations Console</h3>
                        <p class="portal_banner_lead">
                            Manage room inventory, review customer reservations and date-change requests, approve staff MC leave, and monitor payments from the Admin Console.
                        </p>
                    </div>
                    <a href="/Mini_Project/Homestay/public/admin_reservations.php" class="btn_portal_cta">
                        <i class="fas fa-shield-halved"></i> Open Admin Console
                    </a>
                <?php elseif ($homeUserRole === 'staff'): ?>
                    <div>
                        <h3 class="portal_banner_title">Staff Maintenance &amp; Shift Board</h3>
                        <p class="portal_banner_lead">
                            View assigned maintenance work orders, check your upcoming shift schedule, and submit medical leave requests from the Staff Board.
                        </p>
                    </div>
                    <a href="/Mini_Project/Homestay/public/staff.php" class="btn_portal_cta">
                        <i class="fas fa-tools"></i> Open Staff Board
                    </a>
                <?php else: ?>
                    <div>
                        <h3 class="portal_banner_title">Already Have a Reservation?</h3>
                        <p class="portal_banner_lead">
                            Access your self-check-in door PIN codes, high-speed Wi-Fi network credentials, review active stays, or submit room maintenance requests instantly in the Resident Guest Portal.
                        </p>
                    </div>
                    <a href="/Mini_Project/Homestay/public/resident.php" class="btn_portal_cta">
                        <i class="fas fa-user-gear"></i> Access Guest Portal
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- =========================================================================
         6. Traveler Reviews & Social Proof
         ========================================================================= -->
    <section class="home_section home_section_alt">
        <div class="home_container">
            <div style="text-align: center; max-width: 600px; margin: 0 auto 36px;">
                <span class="section_tagline">Guest Experiences</span>
                <h2 class="section_title">Loved by Travelers &amp; Families</h2>
                <div style="margin-top: 8px; color: #f59e0b; font-size: 1.1rem;">
                    ★★★★★ <span style="color: #334155; font-size: 0.9rem; font-weight: 700; margin-left: 6px;">4.9 / 5.0 Rating (350+ Reviews)</span>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 24px;">
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
                    <div style="color: #f59e0b; margin-bottom: 8px;">★★★★★</div>
                    <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin-bottom: 16px;">
                        "The self check-in with the digital PIN door lock was effortless! Room A-102 was sparkling clean, AC was freezing cold, and the Wi-Fi speed was top notch."
                    </p>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 50%; background: #e0e7ff; color: #4338ca; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem;">SW</div>
                        <div>
                            <strong style="font-size: 0.85rem; color: #0f172a; display: block;">Sarah Wong</strong>
                            <small style="color: #94a3b8; font-size: 0.75rem;">Holiday Traveler &bull; Deluxe Studio</small>
                        </div>
                    </div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
                    <div style="color: #f59e0b; margin-bottom: 8px;">★★★★★</div>
                    <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin-bottom: 16px;">
                        "Booked the Family Suite for a weekend vacation. Having 2 bedrooms and a full kitchenette made our family stay super convenient. Will definitely book again!"
                    </p>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 50%; background: #ecfdf5; color: #059669; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem;">MR</div>
                        <div>
                            <strong style="font-size: 0.85rem; color: #0f172a; display: block;">Muhammad Razak</strong>
                            <small style="color: #94a3b8; font-size: 0.75rem;">Family Group &bull; Family Suite</small>
                        </div>
                    </div>
                </div>

                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 24px;">
                    <div style="color: #f59e0b; margin-bottom: 8px;">★★★★★</div>
                    <p style="font-size: 0.9rem; color: #475569; line-height: 1.6; margin-bottom: 16px;">
                        "Transparent pricing with zero hidden deposits. The checkout was seamless with instant confirmation. Great value for short business visits."
                    </p>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 50%; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.85rem;">KL</div>
                        <div>
                            <strong style="font-size: 0.85rem; color: #0f172a; display: block;">Kevin Lee</strong>
                            <small style="color: #94a3b8; font-size: 0.75rem;">Business Passenger &bull; Twin Deluxe</small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</main>

<!-- Suite Details Lightbox Modal (Home Page) -->
<div class="room_modal_overlay" id="Home_room_details_modal" onclick="if (event.target.id === 'Home_room_details_modal') closeHomeRoomDetails()">
    <div class="room_modal_card modal_lg">
        <div class="modal_header">
            <h4 id="home_modal_suite_title"><span style="margin-right: 4px;">🏨</span> Suite Details</h4>
            <button type="button" class="modal_close_btn" onclick="closeHomeRoomDetails()" aria-label="Close modal">&times;</button>
        </div>
        <div class="modal_body">
            <div class="modal_details_grid">
                <div>
                    <img id="home_modal_img" src="" alt="Suite preview" class="modal_room_img" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=800&q=80';">
                    <p id="home_modal_desc" style="font-size: 0.88rem; color: #475569; line-height: 1.6; margin-bottom: 16px;"></p>

                    <h5 class="modal_section_title">Attached Predefined Facilities</h5>
                    <div id="home_modal_facilities_list" style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px;"></div>
                </div>

                <div>
                    <div class="modal_spec_box">
                        <h5 class="modal_section_title" style="margin-top: 0; margin-bottom: 12px;">Suite Specifications</h5>
                        <ul class="spec_list">
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Capacity:</strong> <span id="home_modal_spec_capacity">1 Guest</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Type:</strong> <span id="home_modal_spec_type">Single Deluxe</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Original Unit:</strong> <span id="home_modal_spec_unit">Unit A-101</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Check-In Style:</strong> Self Keyless Digital PIN</span>
                            </li>
                        </ul>
                    </div>

                    <div style="background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 10px; padding: 14px; text-align: center; margin-bottom: 16px;">
                        <span style="font-size: 0.78rem; color: #475569; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 2px;">Starting Nightly Rate</span>
                        <span id="home_modal_spec_price" style="font-size: 1.4rem; font-weight: 800; color: #4f46e5;">RM 0.00</span>
                        <span style="font-size: 0.8rem; color: #64748b;"> / night</span>
                    </div>

                    <div id="home_modal_action_buttons" style="display: flex; flex-direction: column; gap: 8px;"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function showHomeRoomDetails(suite) {
        document.getElementById('home_modal_suite_title').textContent = `${suite.name} (${suite.code})`;
        const imgEl = document.getElementById('home_modal_img');
        imgEl.src = suite.image;
        imgEl.alt = suite.name;
        imgEl.onerror = function () {
            this.onerror = null;
            this.src = suite.fallback || 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=800&q=80';
        };
        document.getElementById('home_modal_desc').textContent = suite.desc || 'Premium homestay suite equipped with high standard amenities.';
        document.getElementById('home_modal_spec_capacity').textContent = `${suite.capacity} Guest${suite.capacity > 1 ? 's' : ''}`;
        document.getElementById('home_modal_spec_type').textContent = suite.type;
        document.getElementById('home_modal_spec_unit').textContent = suite.raw_name;
        document.getElementById('home_modal_spec_price').textContent = `RM ${suite.price.toFixed(2)}`;

        const facContainer = document.getElementById('home_modal_facilities_list');
        if (suite.amenities && suite.amenities.length > 0) {
            facContainer.innerHTML = suite.amenities.map(a =>
                `<span class="amenity_tag" style="padding: 6px 12px; font-size: 0.78rem;">${a.icon} ${a.name}</span>`
            ).join('');
        } else {
            facContainer.innerHTML = `<span style="color: #94a3b8; font-size: 0.82rem;">Standard homestay facilities included.</span>`;
        }

        const actionBox = document.getElementById('home_modal_action_buttons');
        let primaryBtn = '';
        if (suite.status === 'available' && !isHomeBookingBlocked()) {
            primaryBtn = `
                <button type="button" class="btn_reserve" style="width: 100%; padding: 11px;" onclick="closeHomeRoomDetails(); handleHomeBookNow('${suite.id}', '${suite.check_in}', '${suite.check_out}', 3)">
                    <i class="fas fa-bolt"></i> Book Now
                </button>
            `;
        } else if (suite.status === 'available') {
            primaryBtn = `
                <button type="button" class="btn_booked_disabled" style="width: 100%; padding: 11px;" disabled>
                    Customer Account Required to Book
                </button>
            `;
        } else if (suite.status === 'maintenance') {
            primaryBtn = `
                <button type="button" class="btn_maintenance_disabled" style="width: 100%; padding: 11px;" disabled>
                    <span class="maint_icon_chip">${<?= json_encode(SchemaHelper::renderMaintenanceIcon(19)) ?>}</span>
                    <span>Under Scheduled Maintenance</span>
                </button>
            `;
        } else {
            primaryBtn = `
                <button type="button" class="btn_booked_disabled" style="width: 100%; padding: 11px;" disabled>
                    <i class="fas fa-lock"></i> Booked for Selected Dates
                </button>
            `;
        }

        actionBox.innerHTML = `
            ${primaryBtn}
            <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn_details" style="width: 100%; text-decoration: none; justify-content: center;">
                <i class="fas fa-th-large"></i> View All Suites &amp; Rates
            </a>
        `;

        document.getElementById('Home_room_details_modal').classList.add('is_active');
    }

    function closeHomeRoomDetails() {
        const modal = document.getElementById('Home_room_details_modal');
        if (modal) modal.classList.remove('is_active');
    }

    const CAN_BOOK_HOME = <?= json_encode($canBookHome) ?>;

    function isHomeBookingBlocked() {
        return !CAN_BOOK_HOME || (window.IS_LOGGED_IN && String(window.USER_ROLE || '').toLowerCase() !== 'customer');
    }

    function handleHomeBookNow(roomId, checkIn, checkOut, nights) {
        if (isHomeBookingBlocked()) {
            window.alert('Only customer accounts can make reservations.');
            return;
        }
        if (!window.IS_LOGGED_IN) {
            openLoginModal({
                nextAction: 'checkout',
                roomId: roomId,
                checkIn: checkIn,
                checkOut: checkOut,
                nights: nights
            });
            return;
        }
        window.location.href = `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(roomId)}&check_in=${encodeURIComponent(checkIn)}&check_out=${encodeURIComponent(checkOut)}&nights=${encodeURIComponent(nights)}`;
    }

    function onHeroDateChange() {
        const cin = document.getElementById('hero_checkin');
        const cout = document.getElementById('hero_checkout');
        const badge = document.getElementById('hero_duration_badge');

        if (!cin || !cout) return;

        const d1 = new Date(cin.value);
        const d2 = new Date(cout.value);

        if (d2 <= d1) {
            const nextDay = new Date(d1);
            nextDay.setDate(d1.getDate() + 1);
            cout.value = nextDay.toISOString().split('T')[0];
        }

        const diffTime = Math.max(1, Math.round((new Date(cout.value) - new Date(cin.value)) / (1000 * 3600 * 24)));
        if (badge) {
            badge.textContent = `${diffTime} Night${diffTime > 1 ? 's' : ''}`;
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        onHeroDateChange();
    });
</script>

<?php
    include(__DIR__ . "/layouts/footer.php");
?>
