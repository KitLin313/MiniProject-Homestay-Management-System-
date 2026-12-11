<?php
    $currentPage = "rooms";

    // Ensure database connection is active
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
    }

    // Require RoomRepository and Models
    require_once(__DIR__ . "/../app/repository/RoomRepository.php");
    $roomRepo = new RoomRepository($conn ?? null);

    // Initial filter parameters from GET (allows direct URL filtering)
    $filterType = $_GET['type'] ?? 'all';
    $filterStatus = $_GET['status'] ?? 'all';
    $filterCheckIn = $_GET['check_in'] ?? ($_GET['checkin'] ?? date('Y-m-d', strtotime('+1 day')));
    $filterCheckOut = $_GET['check_out'] ?? ($_GET['checkout'] ?? date('Y-m-d', strtotime('+4 days')));

    // Fetch all rooms for the selected date range so client-side type/status filters can toggle across all units
    $allRooms = $roomRepo->getAllRooms('all', 'all', $filterCheckIn, $filterCheckOut);
    $distinctTypes = $roomRepo->getRoomTypes();

    include(__DIR__ . "/layouts/head.php");
    include(__DIR__ . "/layouts/header.php");

    $isLoggedInRooms = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $roomsUserRole = $isLoggedInRooms ? strtolower(trim((string)($_SESSION["role"] ?? "customer"))) : "guest";
    $canBookRooms = ($roomsUserRole === "guest" || $roomsUserRole === "customer");
    $bookingRestrictedAlert = !empty($_GET['booking_restricted']);

    // Helper: Map facility name to appropriate emoji icon
    function getFacilityIcon($name) {
        $lower = strtolower($name);
        if (strpos($lower, 'air') !== false || strpos($lower, 'ac') !== false || strpos($lower, 'hvac') !== false) return '❄️';
        if (strpos($lower, 'wi-fi') !== false || strpos($lower, 'wifi') !== false || strpos($lower, 'internet') !== false) return '📶';
        if (strpos($lower, 'bath') !== false || strpos($lower, 'shower') !== false || strpos($lower, 'toilet') !== false) return '🛁';
        if (strpos($lower, 'study') !== false || strpos($lower, 'desk') !== false || strpos($lower, 'chair') !== false) return '💻';
        if (strpos($lower, 'tv') !== false || strpos($lower, 'screen') !== false) return '📺';
        if (strpos($lower, 'fridge') !== false || strpos($lower, 'kitchen') !== false || strpos($lower, 'cooler') !== false) return '🍳';
        if (strpos($lower, 'bed') !== false) return '🛏️';
        if (strpos($lower, 'parking') !== false) return '🅿️';
        if (strpos($lower, 'security') !== false || strpos($lower, 'lock') !== false) return '🔒';
        return '✨';
    }

    // High-res Unsplash fallback mapping
    $fallbackMap = [
        'Single Deluxe' => 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80',
        'Double Standard' => 'https://images.unsplash.com/photo-1595526114035-0d45ed16cfbf?auto=format&fit=crop&w=600&q=80',
        'Family Suite' => 'https://images.unsplash.com/photo-1598928506311-c55ded91a20c?auto=format&fit=crop&w=600&q=80',
    ];

    // Friendly display titles mapping matching web_prototype/rooms.html
    $titleMap = [
        'Single Deluxe' => 'Deluxe Studio Suite',
        'Double Standard' => 'Twin Passenger Deluxe',
        'Family Suite' => 'Family Vacation Retreat'
    ];
?>

<!-- Page Header / Filter Bar -->
<section class="rooms_header_section">
    <div class="rooms_header_container">
        <!-- Breadcrumbs -->
        <div class="breadcrumb_nav">
            <a href="/Mini_Project/Homestay/public/index.php?page=home">Home</a>
            <span class="breadcrumb_separator">&gt;</span>
            <span>Suites &amp; Rates</span>
        </div>

        <!-- Headline & Filters -->
        <div class="rooms_headline_row">
            <div>
                <h2 class="rooms_headline_title">Available Homestay Suites</h2>
                <p class="rooms_headline_subtitle">
                    Showing availability for stay: <strong><?= date('d M Y', strtotime($filterCheckIn)) ?></strong> &rarr; <strong><?= date('d M Y', strtotime($filterCheckOut)) ?></strong>. Rooms booked on other dates remain free to reserve!
                </p>
            </div>

            <div class="rooms_filter_group" style="display: flex; flex-wrap: wrap; align-items: center; gap: 10px;">
                <!-- Stay Date Range Picker -->
                <div style="display: inline-flex; align-items: center; gap: 8px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 6px 12px; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                    <span style="font-size: 0.8rem; font-weight: 700; color: #4338ca; display: inline-flex; align-items: center; gap: 4px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z"/></svg>
                        Dates:
                    </span>
                    <input 
                        type="date" 
                        id="filter_checkin" 
                        value="<?= htmlspecialchars($filterCheckIn) ?>" 
                        min="<?= date('Y-m-d') ?>" 
                        style="border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 6px; font-size: 0.82rem; font-family: inherit; color: #1e293b;"
                        onchange="onDateRangeFilterChanged()"
                        title="Check-In Date"
                    >
                    <span style="color: #94a3b8; font-weight: 700;">&rarr;</span>
                    <input 
                        type="date" 
                        id="filter_checkout" 
                        value="<?= htmlspecialchars($filterCheckOut) ?>" 
                        min="<?= date('Y-m-d', strtotime('+1 day')) ?>" 
                        style="border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 6px; font-size: 0.82rem; font-family: inherit; color: #1e293b;"
                        onchange="onDateRangeFilterChanged()"
                        title="Check-Out Date"
                    >
                </div>

                <select class="filter_select" id="filter_type" onchange="filterRooms()">
                    <option value="all" <?= ($filterType === 'all') ? 'selected' : '' ?>>All Suite Types</option>
                    <?php foreach ($distinctTypes as $type): ?>
                        <option value="<?= htmlspecialchars($type) ?>" <?= ($filterType === $type) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($titleMap[$type] ?? $type) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select class="filter_select" id="filter_status" onchange="filterRooms()">
                    <option value="all" <?= ($filterStatus === 'all') ? 'selected' : '' ?>>Status: All</option>
                    <option value="available" <?= ($filterStatus === 'available') ? 'selected' : '' ?>>Available Only</option>
                    <option value="booked" <?= ($filterStatus === 'booked' || $filterStatus === 'occupied' || $filterStatus === 'reserved') ? 'selected' : '' ?>>Booked for Dates</option>
                    <option value="maintenance" <?= ($filterStatus === 'maintenance') ? 'selected' : '' ?>>Maintenance</option>
                </select>
            </div>
        </div>
    </div>
</section>

<!-- Rooms Grid Main Section (Live from MySQL via RoomRepository) -->
<main class="rooms_main_section">
    <?php if (!$canBookRooms || $bookingRestrictedAlert): ?>
        <div style="background: #fffbeb; border: 1px solid #fde68a; color: #92400e; border-radius: 10px; padding: 12px 16px; margin-bottom: 20px; font-size: 0.88rem; font-weight: 600; display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-circle-info" style="color: #d97706;"></i>
            <span>
                <?php if (!$canBookRooms): ?>
                    View-Only Mode: Only customer accounts can make reservations. You are currently signed in as <?= htmlspecialchars(ucfirst($roomsUserRole)) ?>.
                <?php else: ?>
                    Only customer accounts can make reservations. Please sign in with a customer account to book a suite.
                <?php endif; ?>
            </span>
        </div>
    <?php endif; ?>
    <?php if (empty($allRooms)): ?>
        <div class="rooms_empty_state">
            <span class="rooms_empty_icon"><img src="/Mini_Project/Homestay/public/assest/images/icon/brand_logo.png?v=1" alt="Golden Homestay" style="width: 44px; height: 44px; object-fit: contain; display: block; margin: 0 auto;"></span>
            <h3 class="rooms_empty_title">No rooms found in database</h3>
            <p class="rooms_empty_text">Please verify that the <code>room</code> and <code>facilities</code> tables are populated in MySQL.</p>
        </div>
    <?php else: ?>
        <div class="rooms_grid" id="Rooms_grid">
            <?php foreach ($allRooms as $room): ?>
                <?php
                    $roomId = $room->getRoomId();
                    $rawStatus = $room->getStatus();

                    // Map status to display badge & normalized filter code
                    if ($room->isOccupied()) {
                        $statusBadge = 'Booked';
                        $statusCode = 'booked';
                    } elseif ($room->isMaintenance()) {
                        $statusBadge = 'Maintenance';
                        $statusCode = 'maintenance';
                    } else {
                        $statusBadge = 'Available';
                        $statusCode = 'available';
                    }
                    $isAvailable = ($statusCode === 'available');

                    // Clean Suite Code (e.g. Suite A-101)
                    $suiteCode = $room->getSuiteCode();

                    // Display Title (friendly display name or room name)
                    $displayTitle = $titleMap[$room->getRoomType()] ?? $room->getRoomName();

                    // Image paths
                    $localImg = SchemaHelper::resolveRoomImageUrl($room->getPictureSupport(), $roomId);
                    $dbImg = $room->getPictureSupport();
                    $fallbackImg = $fallbackMap[$room->getRoomType()] ?? "https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80";

                    // Build facilities array for modal and preview
                    $facilitiesArray = [];
                    foreach ($room->getFacilities() as $facility) {
                        $fName = $facility->getFacilityName();
                        $facilitiesArray[] = [
                            "id" => $facility->getFacilityId(),
                            "name" => $fName,
                            "category" => $facility->getCategory(),
                            "description" => $facility->getDescription(),
                            "icon" => getFacilityIcon($fName)
                        ];
                    }

                    // Pack data for interactive modals
                    $modalData = [
                        "id" => $roomId,
                        "code" => $suiteCode,
                        "name" => $displayTitle,
                        "raw_name" => $room->getRoomName(),
                        "type" => $room->getRoomType(),
                        "price" => (float)$room->getPricePerNight(),
                        "status" => $statusCode,
                        "status_badge" => $statusBadge,
                        "desc" => $room->getDescription(),
                        "capacity" => $room->getCapacity(),
                        "image" => $localImg,
                        "fallback" => $fallbackImg,
                        "amenities" => $facilitiesArray
                    ];
                ?>
                <article 
                    class="room_card" 
                    data-type="<?= htmlspecialchars($room->getRoomType()) ?>" 
                    data-status="<?= htmlspecialchars($statusCode) ?>"
                >
                    <!-- Card Image & Status Badges -->
                    <div class="card_img_wrapper">
                        <img 
                            src="<?= htmlspecialchars($localImg) ?>" 
                            alt="<?= htmlspecialchars($displayTitle) ?>"
                            onerror="this.onerror=null; this.src='<?= htmlspecialchars($fallbackImg) ?>';"
                            loading="lazy"
                        >

                        <!-- Top-Left Status Badge (Live from MySQL) -->
                        <span class="badge_status <?= $statusCode ?>">
                            <?php if ($statusCode === 'maintenance'): ?>
                                <?= SchemaHelper::renderMaintenanceIcon(16) ?>
                            <?php endif; ?>
                            <?= htmlspecialchars($statusBadge) ?>
                        </span>

                        <!-- Bottom-Right Suite Code Tag -->
                        <span class="badge_suite_tag">
                            <?= htmlspecialchars($suiteCode) ?>
                        </span>
                    </div>

                    <!-- Card Body -->
                    <div class="card_content">
                        <div class="card_header_row">
                            <h3 class="room_card_title"><?= htmlspecialchars($displayTitle) ?></h3>
                            <div class="room_price_wrapper">
                                <span class="room_price_val">RM <?= number_format($room->getPricePerNight(), 0) ?></span>
                                <span class="room_price_unit">/night</span>
                            </div>
                        </div>

                        <p class="room_card_desc"><?= htmlspecialchars($room->getDescription()) ?></p>

                        <!-- Live Amenities Row from MySQL Facilities -->
                        <div class="amenities_row">
                            <!-- Capacity Tag -->
                            <span class="amenity_tag tag_highlight">
                                <span><?= ($room->getCapacity() > 1) ? '👥' : '👤' ?></span>
                                <span><?= htmlspecialchars($room->getCapacity()) ?> <?= ($room->getCapacity() > 1) ? 'Guests' : 'Guest' ?></span>
                            </span>

                            <?php 
                                // Show preview facilities
                                $previewFacilities = array_slice($facilitiesArray, 0, 2);
                                foreach ($previewFacilities as $fac): 
                            ?>
                                <span class="amenity_tag">
                                    <span><?= $fac['icon'] ?></span>
                                    <span><?= htmlspecialchars($fac['name']) ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>

                        <!-- Card Action Buttons -->
                        <div class="card_actions">
                            <div class="action_btn_row">
                                <button 
                                    type="button" 
                                    class="btn_details" 
                                    onclick="showRoomDetails(<?= htmlspecialchars(json_encode($modalData)) ?>)"
                                    title="View full suite details"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                                        <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                                        <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                                    </svg>
                                    Details
                                </button>

                                <?php if ($isAvailable && $canBookRooms): ?>
                                    <button 
                                        type="button" 
                                        class="btn_reserve" 
                                        onclick="handleReserveClick('<?= htmlspecialchars($roomId) ?>', '<?= htmlspecialchars($suiteCode) ?>', '<?= htmlspecialchars($displayTitle) ?>', <?= floatval($room->getPricePerNight()) ?>)"
                                        title="Reserve this suite now"
                                    >
                                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                                            <path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/>
                                        </svg>
                                        Reserve
                                    </button>
                                <?php elseif ($isAvailable): ?>
                                    <button type="button" class="btn_booked_disabled" disabled title="Only customer accounts can make reservations">
                                        Customer Only
                                    </button>
                                <?php elseif ($statusCode === 'maintenance'): ?>
                                    <button type="button" class="btn_maintenance_disabled" disabled title="Currently under maintenance">
                                        <span class="maint_icon_chip"><?= SchemaHelper::renderMaintenanceIcon(19) ?></span>
                                        <span>Maintenance</span>
                                    </button>
                                <?php else: ?>
                                    <button type="button" class="btn_booked_disabled" disabled title="Currently booked / occupied">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                                            <path d="M8 15A7 7 0 1 1 8 1a7 7 0 0 1 0 14m0 1A8 8 0 1 0 8 0a8 8 0 0 0 0 16"/>
                                            <path d="M11.354 4.646a.5.5 0 0 0-.708 0l-6 6a.5.5 0 0 0 .708.708l6-6a.5.5 0 0 0 0-.708"/>
                                        </svg>
                                        Booked
                                    </button>
                                <?php endif; ?>
                            </div>

                            <?php if ($isAvailable && $canBookRooms): ?>
                                <button 
                                    type="button" 
                                    class="btn_add_cart" 
                                    onclick="handleAddToCartClick('<?= htmlspecialchars($roomId) ?>', '<?= htmlspecialchars($suiteCode) ?>', '<?= htmlspecialchars($displayTitle) ?>', <?= floatval($room->getPricePerNight()) ?>, '<?= htmlspecialchars($room->getCapacity()) ?> Guests', '<?= htmlspecialchars($localImg) ?>', '<?= htmlspecialchars($fallbackImg) ?>')"
                                    title="Add suite to family booking cart"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                                        <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M3.102 4l1.313 7h8.17l1.313-7zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2m7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
                                    </svg>
                                    Add to Family Cart
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- Filter Empty State (Hidden by default, shown if filter yields 0 matches) -->
        <div id="filter_empty_state" class="rooms_empty_state" style="display: none; margin-top: 20px;">
            <span class="rooms_empty_icon">🔍</span>
            <h3 class="rooms_empty_title">No suites match the selected filters</h3>
            <p class="rooms_empty_text">Try selecting a different suite type or status to view more available homestay options.</p>
            <button type="button" class="btn_details" style="display: inline-block; padding: 8px 18px;" onclick="resetFilters()">Reset All Filters</button>
        </div>
    <?php endif; ?>
</main>

<!-- =========================================================================
     Interactive Modal 1: Suite Details Lightbox
     ========================================================================= -->
<div class="room_modal_overlay" id="Room_details_modal" onclick="closeModalOnBackdrop(event, 'Room_details_modal')">
    <div class="room_modal_card modal_lg">
        <div class="modal_header">
            <h4 id="modal_suite_title"><img src="/Mini_Project/Homestay/public/assest/images/icon/brand_logo.png?v=1" alt="" style="width: 22px; height: 22px; object-fit: contain; vertical-align: middle; margin-right: 4px;"> Suite Details</h4>
            <button type="button" class="modal_close_btn" onclick="closeModal('Room_details_modal')" aria-label="Close modal">&times;</button>
        </div>
        <div class="modal_body">
            <div class="modal_details_grid">
                <!-- Left Column: Image, Desc & Facilities -->
                <div>
                    <img id="modal_img" src="" alt="Suite preview" class="modal_room_img" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=800&q=80';">
                    <p id="modal_desc" style="font-size: 0.88rem; color: #475569; line-height: 1.6; margin-bottom: 16px;"></p>

                    <h5 class="modal_section_title">Attached Predefined Facilities</h5>
                    <div id="modal_facilities_list" style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 12px;"></div>
                </div>

                <!-- Right Column: Specifications & Booking CTAs -->
                <div>
                    <div class="modal_spec_box">
                        <h5 class="modal_section_title" style="margin-top: 0; margin-bottom: 12px;">Suite Specifications</h5>
                        <ul class="spec_list">
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Capacity:</strong> <span id="modal_spec_capacity">1-2 Guests</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Type:</strong> <span id="modal_spec_type">Single Deluxe</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Original Unit:</strong> <span id="modal_spec_unit">Unit A-101</span></span>
                            </li>
                            <li>
                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="#10b981" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/></svg>
                                <span><strong>Check-In Style:</strong> Self Keyless Digital PIN</span>
                            </li>
                        </ul>
                    </div>

                    <div style="background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 10px; padding: 14px; text-align: center; margin-bottom: 16px;">
                        <span style="font-size: 0.78rem; color: #475569; text-transform: uppercase; font-weight: 700; letter-spacing: 0.5px; display: block; margin-bottom: 2px;">Starting Nightly Rate</span>
                        <span id="modal_spec_price" style="font-size: 1.4rem; font-weight: 800; color: #4f46e5;">RM 0.00</span>
                        <span style="font-size: 0.8rem; color: #64748b;"> / night</span>
                    </div>

                    <div id="modal_action_buttons" style="display: flex; flex-direction: column; gap: 8px;">
                        <!-- Injected dynamically based on availability -->
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     Interactive Modal 2: Stay Configuration & Reservation Modal
     Matches web_prototype/rooms.html Flexible Duration & 6% SST calculation
     ========================================================================= -->
<div class="room_modal_overlay" id="Room_reserve_modal" onclick="closeModalOnBackdrop(event, 'Room_reserve_modal')">
    <div class="room_modal_card">
        <div class="modal_header">
            <h4><span style="margin-right: 6px;">⚡</span>Configure Stay &amp; Reserve</h4>
            <button type="button" class="modal_close_btn" onclick="closeModal('Room_reserve_modal')" aria-label="Close modal">&times;</button>
        </div>
        <div class="modal_body">
            <!-- Selected Unit Summary Box -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; font-size: 0.84rem; margin-bottom: 4px;">
                    <span style="color: #64748b;">Selected Unit:</span>
                    <strong id="reserve_suite_code" style="color: #0f172a;">Suite A-101</strong>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 0.84rem; margin-bottom: 4px;">
                    <span style="color: #64748b;">Suite Type:</span>
                    <strong id="reserve_suite_name" style="color: #4f46e5;">Deluxe Studio Suite</strong>
                </div>
                <div style="display: flex; justify-content: space-between; font-size: 0.84rem;">
                    <span style="color: #64748b;">Nightly Rate:</span>
                    <strong id="reserve_suite_rate" style="color: #0f172a;">RM 0.00 / night</strong>
                </div>
            </div>

            <!-- Check-In & Check-Out Date Range Inputs -->
            <div class="stay_date_inputs">
                <div class="date_input_group">
                    <label for="booking_checkin">Check-In Date <span class="required_asterisk" style="color: #dc2626; font-weight: 700;" title="Required">*</span></label>
                    <input type="date" id="booking_checkin" oninput="handleDateChange()" onchange="handleDateChange()" required>
                </div>
                <div class="date_input_group">
                    <label for="booking_checkout">Check-Out Date <span class="required_asterisk" style="color: #dc2626; font-weight: 700;" title="Required">*</span></label>
                    <input type="date" id="booking_checkout" oninput="handleDateChange()" onchange="handleDateChange()" required>
                </div>
            </div>

            <!-- Quick Duration Select -->
            <div style="margin-bottom: 14px;">
                <label for="stay_nights" style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Quick Stay Duration</label>
                <select id="stay_nights" class="filter_select" style="width: 100%;" onchange="handleQuickDurationChange()">
                    <option value="" id="stay_nights_custom_opt" disabled hidden>-- Select Dates First --</option>
                    <option value="1">1 Night</option>
                    <option value="2">2 Nights</option>
                    <option value="3" selected>3 Nights</option>
                    <option value="5">5 Nights</option>
                    <option value="7">7 Nights (1 Week)</option>
                    <option value="14">14 Nights (2 Weeks)</option>
                </select>
            </div>

            <!-- Live Availability Warning / Success Indicator -->
            <div id="modal_date_avail_status" style="display: none; padding: 10px 14px; border-radius: 8px; font-size: 0.84rem; margin-bottom: 14px; font-weight: 600;"></div>

            <!-- Dynamic Price Breakdown Box (Subtotal + 6% SST = Grand Total) -->
            <div class="calc_box">
                <div class="calc_row">
                    <span>Calculated Stay Duration:</span>
                    <strong id="calc_duration_label">3 Nights</strong>
                </div>
                <div class="calc_row">
                    <span>Accommodation Subtotal:</span>
                    <strong id="calc_subtotal">RM 0.00</strong>
                </div>
                <div class="calc_row">
                    <span>Service Tax (6% SST):</span>
                    <strong id="calc_tax">RM 0.00</strong>
                </div>
                <div class="calc_total_row">
                    <span>Grand Total Due:</span>
                    <span class="calc_total_amount" id="calc_grand_total">RM 0.00</span>
                </div>
                <div class="zero_deposit_note">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="#10b981" viewBox="0 0 16 16"><path d="M8 0c-.69 0-1.843.265-2.928.56-1.11.3-2.229.655-2.887.87a1.54 1.54 0 0 0-1.044 1.262c-.596 4.477.787 7.795 2.464 9.99a11.8 11.8 0 0 0 4.048 3.161.7.7 0 0 0 .694 0 11.8 11.8 0 0 0 4.048-3.161c1.677-2.195 3.06-5.513 2.464-9.99a1.54 1.54 0 0 0-1.044-1.263 63 63 0 0 0-2.887-.87C9.843.266 8.69 0 8 0m0 5a1.5 1.5 0 0 1 .5 2.915l.385 1.99a.5.5 0 0 1-.491.6h-.788a.5.5 0 0 1-.49-.6l.384-1.99A1.5 1.5 0 0 1 8 5"/></svg>
                    <span>No security deposit collected. Payment confirms booking directly.</span>
                </div>
            </div>

            <!-- Action Buttons -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <button type="button" class="btn_reserve" id="btn_modal_proceed_checkout" style="width: 100%; padding: 11px;" onclick="proceedToSingleCheckout()">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                        <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v1h14V4a1 1 0 0 0-1-1zm13 4H1v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1z"/>
                        <path d="M2 10a1 1 0 0 1 1-1h1a1 1 0 0 1 1 1v1a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1z"/>
                    </svg>
                    Continue to Single Checkout
                </button>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="btn_details" style="flex: 1;" onclick="closeModal('Room_reserve_modal')">Cancel</button>
                    <button type="button" class="btn_add_cart" id="btn_modal_add_cart" style="flex: 1;" onclick="addCurrentReserveToCart()">Add to Family Cart</button>
                </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- =========================================================================
     Client-Side Controllers (Filtering, Modals & Stay Calculation)
     Shared Family Cart Drawer & BookingCart Engine are loaded via footer.php
     ========================================================================= -->
<script>
    const CAN_BOOK_ROOMS = <?= json_encode($canBookRooms) ?>;

    function isBookingBlockedForRole() {
        return !CAN_BOOK_ROOMS || (window.IS_LOGGED_IN && String(window.USER_ROLE || '').toLowerCase() !== 'customer');
    }

    // State management for active reservation modal
    let activeReserveState = {
        roomId: null,
        suiteCode: '',
        name: '',
        rate: 0,
        nights: 3,
        checkIn: '',
        checkOut: ''
    };

    // Initialize Default Dates (Today + 3 Days)
    document.addEventListener('DOMContentLoaded', () => {
        const today = new Date();
        const checkinDate = new Date(today);
        checkinDate.setDate(today.getDate() + 1); // Tomorrow

        const checkoutDate = new Date(checkinDate);
        checkoutDate.setDate(checkinDate.getDate() + 3); // 3 nights default

        const topCin = document.getElementById('filter_checkin');
        const topCout = document.getElementById('filter_checkout');
        const checkinInput = document.getElementById('booking_checkin');
        const checkoutInput = document.getElementById('booking_checkout');
        if (checkinInput && checkoutInput) {
            checkinInput.value = (topCin && topCin.value) ? topCin.value : checkinDate.toISOString().split('T')[0];
            checkoutInput.value = (topCout && topCout.value) ? topCout.value : checkoutDate.toISOString().split('T')[0];
            activeReserveState.checkIn = checkinInput.value;
            activeReserveState.checkOut = checkoutInput.value;
        }

        filterRooms();
    });

    // -------------------------------------------------------------------------
    // 1. Dynamic Date Range & Room Filtering
    // -------------------------------------------------------------------------
    function onDateRangeFilterChanged() {
        const checkinInput = document.getElementById('filter_checkin');
        const checkoutInput = document.getElementById('filter_checkout');
        if (!checkinInput || !checkoutInput) return;

        const d1 = new Date(checkinInput.value);
        const d2 = new Date(checkoutInput.value);
        if (d2 <= d1) {
            const nextDay = new Date(d1);
            nextDay.setDate(d1.getDate() + 1);
            checkoutInput.value = nextDay.toISOString().split('T')[0];
        }

        const type = document.getElementById('filter_type').value;
        const status = document.getElementById('filter_status').value;

        // Reload page with new dates to get live availability from MySQL
        const params = new URLSearchParams(window.location.search);
        params.set('check_in', checkinInput.value);
        params.set('check_out', checkoutInput.value);
        params.set('type', type);
        params.set('status', status);
        window.location.search = params.toString();
    }

    function filterRooms() {
        const typeFilter = document.getElementById('filter_type').value;
        const statusFilter = document.getElementById('filter_status').value;
        const cards = document.querySelectorAll('.room_card');
        const emptyState = document.getElementById('filter_empty_state');
        let visibleCount = 0;

        cards.forEach(card => {
            const cardType = card.getAttribute('data-type');
            const cardStatus = card.getAttribute('data-status');

            const matchType = (typeFilter === 'all' || cardType === typeFilter);
            const matchStatus = (statusFilter === 'all' || cardStatus === statusFilter || (statusFilter === 'booked' && cardStatus === 'occupied'));

            if (matchType && matchStatus) {
                card.style.display = 'flex';
                visibleCount++;
            } else {
                card.style.display = 'none';
            }
        });

        if (emptyState) {
            emptyState.style.display = (visibleCount === 0) ? 'block' : 'none';
        }
    }

    function resetFilters() {
        document.getElementById('filter_type').value = 'all';
        document.getElementById('filter_status').value = 'all';
        const url = new URL(window.location.href);
        url.searchParams.delete('type');
        url.searchParams.delete('status');
        window.history.replaceState({}, '', url.toString());
        filterRooms();
    }

    // -------------------------------------------------------------------------
    // 2. Room Details Lightbox Modal
    // -------------------------------------------------------------------------
    function showRoomDetails(suite) {
        document.getElementById('modal_suite_title').textContent = `${suite.name} (${suite.code})`;
        document.getElementById('modal_img').src = suite.image;
        document.getElementById('modal_img').alt = suite.name;
        document.getElementById('modal_desc').textContent = suite.desc || 'Premium homestay suite equipped with high standard amenities.';
        
        document.getElementById('modal_spec_capacity').textContent = `${suite.capacity} Guest${suite.capacity > 1 ? 's' : ''}`;
        document.getElementById('modal_spec_type').textContent = suite.type;
        document.getElementById('modal_spec_unit').textContent = suite.raw_name;
        document.getElementById('modal_spec_price').textContent = `RM ${suite.price.toFixed(2)}`;

        // Render facilities badges
        const facContainer = document.getElementById('modal_facilities_list');
        if (suite.amenities && suite.amenities.length > 0) {
            facContainer.innerHTML = suite.amenities.map(a => 
                `<span class="amenity_tag" style="padding: 6px 12px; font-size: 0.78rem;">${a.icon} ${a.name}</span>`
            ).join('');
        } else {
            facContainer.innerHTML = `<span style="color: #94a3b8; font-size: 0.82rem;">Standard homestay facilities included.</span>`;
        }

        // Render action buttons inside modal
        const actionBox = document.getElementById('modal_action_buttons');
        if (suite.status === 'available' && !isBookingBlockedForRole()) {
            actionBox.innerHTML = `
                <button type="button" class="btn_reserve" style="width: 100%; padding: 11px;" onclick="closeModal('Room_details_modal'); handleReserveClick('${suite.id}', '${suite.code}', '${suite.name.replace(/'/g, "\\'")}', ${suite.price})">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16"><path d="M11.251.068a.5.5 0 0 1 .227.58L9.677 6.5H13a.5.5 0 0 1 .364.843l-8 8.5a.5.5 0 0 1-.842-.49L6.323 9.5H3a.5.5 0 0 1-.364-.843l8-8.5a.5.5 0 0 1 .615-.09z"/></svg>
                    Reserve This Suite
                </button>
                <button type="button" class="btn_add_cart" style="width: 100%;" onclick="closeModal('Room_details_modal'); handleAddToCartClick('${suite.id}', '${suite.code}', '${suite.name.replace(/'/g, "\\'")}', ${suite.price}, '${suite.capacity} Guests', '${suite.image}', '${suite.fallback}')">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16"><path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M3.102 4l1.313 7h8.17l1.313-7zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2m7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/></svg>
                    Add to Family Cart
                </button>
            `;
        } else if (suite.status === 'available') {
            actionBox.innerHTML = `
                <button type="button" class="btn_booked_disabled" style="width: 100%; padding: 11px;" disabled>
                    Customer Account Required to Book
                </button>
            `;
        } else if (suite.status === 'maintenance') {
            actionBox.innerHTML = `
                <button type="button" class="btn_maintenance_disabled" style="width: 100%; padding: 11px;" disabled>
                    <span class="maint_icon_chip">${<?= json_encode(SchemaHelper::renderMaintenanceIcon(19)) ?>}</span>
                    <span>Under Scheduled Maintenance</span>
                </button>
            `;
        } else {
            actionBox.innerHTML = `
                <button type="button" class="btn_booked_disabled" style="width: 100%; padding: 11px;" disabled>
                    Booked for Selected Dates
                </button>
            `;
        }

        document.getElementById('Room_details_modal').classList.add('is_active');
    }

    // -------------------------------------------------------------------------
    // 3. Stay Configuration & Reservation Entry Points
    // -------------------------------------------------------------------------
    function handleReserveClick(roomId, code, name, price) {
        if (isBookingBlockedForRole()) {
            window.alert('Only customer accounts can make reservations.');
            return;
        }
        if (!window.IS_LOGGED_IN) {
            openLoginModal({
                nextAction: 'reserve_modal',
                roomId: roomId,
                code: code,
                name: name,
                price: price
            });
            return;
        }
        openReserveModal(roomId, code, name, price);
    }

    function handleAddToCartClick(roomId, code, name, rate, capacity, img, fallback) {
        if (isBookingBlockedForRole()) {
            window.alert('Only customer accounts can make reservations.');
            return;
        }
        if (!window.IS_LOGGED_IN) {
            openLoginModal({
                nextAction: 'cart',
                roomId: roomId,
                code: code,
                name: name,
                price: parseFloat(rate),
                capacity: capacity,
                img: img,
                fallback: fallback
            });
            return;
        }
        addRoomToFamilyCart(roomId, code, name, rate, capacity, img, fallback);
    }

    let availRequestSeq = 0;

    function parseYmdLocal(str) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(str || '').trim());
        if (!m) return null;
        const y = Number(m[1]), mo = Number(m[2]), d = Number(m[3]);
        const dt = new Date(y, mo - 1, d);
        if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) return null;
        return dt;
    }

    function formatYmdLocal(dt) {
        const y = dt.getFullYear();
        const m = String(dt.getMonth() + 1).padStart(2, '0');
        const d = String(dt.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function setReserveInvalidState(message, cinInvalid = false, coutInvalid = false) {
        availRequestSeq++;
        const checkinInput = document.getElementById('booking_checkin');
        const checkoutInput = document.getElementById('booking_checkout');
        const statusBox = document.getElementById('modal_date_avail_status');
        const btnCheckout = document.getElementById('btn_modal_proceed_checkout');
        const btnAddCart = document.getElementById('btn_modal_add_cart');
        const durationSelect = document.getElementById('stay_nights');
        const customOpt = document.getElementById('stay_nights_custom_opt');

        if (checkinInput) checkinInput.classList.toggle('input_error', cinInvalid);
        if (checkoutInput) checkoutInput.classList.toggle('input_error', coutInvalid);

        activeReserveState.nights = 0;
        activeReserveState.checkIn = checkinInput ? checkinInput.value.trim() : '';
        activeReserveState.checkOut = checkoutInput ? checkoutInput.value.trim() : '';

        if (durationSelect) {
            if (customOpt) customOpt.textContent = '-- Select Dates First --';
            durationSelect.value = '';
        }

        recalculateStaySummary();

        if (statusBox) {
            statusBox.style.display = 'block';
            statusBox.style.background = '#fef2f2';
            statusBox.style.color = '#991b1b';
            statusBox.style.border = '1px solid #f87171';
            statusBox.innerHTML = `<span style="color: #dc2626; font-weight: 800;">*</span> <strong>Required:</strong> ${message}`;
        }
        if (btnCheckout) btnCheckout.disabled = true;
        if (btnAddCart) btnAddCart.disabled = true;
    }

    function openReserveModal(roomId, code, name, price) {
        activeReserveState.roomId = roomId;
        activeReserveState.suiteCode = code;
        activeReserveState.name = name;
        activeReserveState.rate = parseFloat(price);

        // Preload dates from top filter bar if present, otherwise fallback to tomorrow + 3 nights
        const topCin = document.getElementById('filter_checkin');
        const topCout = document.getElementById('filter_checkout');
        const modalCin = document.getElementById('booking_checkin');
        const modalCout = document.getElementById('booking_checkout');

        const todayDate = new Date();
        todayDate.setHours(0, 0, 0, 0);
        const defCin = new Date(todayDate);
        defCin.setDate(defCin.getDate() + 1);
        const defCout = new Date(defCin);
        defCout.setDate(defCout.getDate() + 3);

        if (modalCin) {
            const topCinValid = topCin && parseYmdLocal(topCin.value);
            modalCin.value = (topCinValid && topCinValid >= todayDate) ? topCin.value : formatYmdLocal(defCin);
            activeReserveState.checkIn = modalCin.value;
        }
        if (modalCout) {
            const cinDt = parseYmdLocal(modalCin ? modalCin.value : '') || defCin;
            const topCoutValid = topCout && parseYmdLocal(topCout.value);
            if (topCoutValid && topCoutValid > cinDt) {
                modalCout.value = topCout.value;
            } else {
                const nextCout = new Date(cinDt);
                nextCout.setDate(nextCout.getDate() + 3);
                modalCout.value = formatYmdLocal(nextCout);
            }
            activeReserveState.checkOut = modalCout.value;
        }

        document.getElementById('reserve_suite_code').textContent = code;
        document.getElementById('reserve_suite_name').textContent = name;
        document.getElementById('reserve_suite_rate').textContent = `RM ${activeReserveState.rate.toFixed(2)} / night`;

        handleDateChange();
        document.getElementById('Room_reserve_modal').classList.add('is_active');
    }

    function handleDateChange() {
        const checkinInput = document.getElementById('booking_checkin');
        const checkoutInput = document.getElementById('booking_checkout');
        if (!checkinInput || !checkoutInput) return;

        const todayDate = new Date();
        todayDate.setHours(0, 0, 0, 0);
        const todayStr = formatYmdLocal(todayDate);
        checkinInput.min = todayStr;

        const cinVal = checkinInput.value.trim();
        const coutVal = checkoutInput.value.trim();
        const d1 = parseYmdLocal(cinVal);
        const d2 = parseYmdLocal(coutVal);

        if (d1) {
            const minCout = new Date(d1);
            minCout.setDate(minCout.getDate() + 1);
            checkoutInput.min = formatYmdLocal(minCout);
        } else {
            const minTomorrow = new Date(todayDate);
            minTomorrow.setDate(minTomorrow.getDate() + 1);
            checkoutInput.min = formatYmdLocal(minTomorrow);
        }

        if (!d1 && !d2) {
            setReserveInvalidState('Please insert both Check-In Date and Check-Out Date (*).', true, true);
            return;
        }
        if (!d1) {
            setReserveInvalidState('Please insert Check-In Date (*) before reserving.', true, false);
            return;
        }
        if (d1 < todayDate) {
            setReserveInvalidState('Check-In Date (*) cannot be earlier than today.', true, false);
            return;
        }
        if (!d2) {
            setReserveInvalidState('Please insert Check-Out Date (*) before reserving.', false, true);
            return;
        }

        const nights = Math.round((d2.getTime() - d1.getTime()) / (1000 * 3600 * 24));
        if (nights < 1) {
            setReserveInvalidState('Check-Out Date (*) must be after Check-In Date (at least 1 night).', false, true);
            return;
        }

        checkinInput.classList.remove('input_error');
        checkoutInput.classList.remove('input_error');
        activeReserveState.nights = nights;
        activeReserveState.checkIn = cinVal;
        activeReserveState.checkOut = coutVal;

        // Sync dropdown cleanly without blank selection for custom durations
        const durationSelect = document.getElementById('stay_nights');
        const customOpt = document.getElementById('stay_nights_custom_opt');
        if (durationSelect) {
            const hasOption = Array.from(durationSelect.options).some(opt => opt.value === String(nights));
            if (hasOption) {
                durationSelect.value = String(nights);
            } else {
                if (customOpt) customOpt.textContent = `Custom (${nights} Nights)`;
                durationSelect.value = '';
            }
        }

        recalculateStaySummary();
        checkModalRoomAvailability();
    }

    function checkModalRoomAvailability() {
        const state = activeReserveState;
        const btnCheckout = document.getElementById('btn_modal_proceed_checkout');
        const btnAddCart = document.getElementById('btn_modal_add_cart');
        if (!state.roomId || !state.checkIn || !state.checkOut || state.nights < 1) {
            if (btnCheckout) btnCheckout.disabled = true;
            if (btnAddCart) btnAddCart.disabled = true;
            return;
        }

        const statusBox = document.getElementById('modal_date_avail_status');
        const reqSeq = ++availRequestSeq;
        if (btnCheckout) btnCheckout.disabled = true;
        if (btnAddCart) btnAddCart.disabled = true;

        fetch(`/Mini_Project/Homestay/public/api/rooms.php?action=check_availability&room_id=${encodeURIComponent(state.roomId)}&check_in=${encodeURIComponent(state.checkIn)}&check_out=${encodeURIComponent(state.checkOut)}`)
            .then(res => res.json())
            .then(data => {
                if (reqSeq !== availRequestSeq) return;
                if (!statusBox) return;
                statusBox.style.display = 'block';

                if (data.available) {
                    statusBox.style.background = '#ecfdf5';
                    statusBox.style.color = '#065f46';
                    statusBox.style.border = '1px solid #a7f3d0';
                    statusBox.innerHTML = `<span>✓</span> <strong>Available:</strong> Unit is completely free from ${state.checkIn} to ${state.checkOut}!`;
                    if (btnCheckout) btnCheckout.disabled = false;
                    if (btnAddCart) btnAddCart.disabled = false;
                } else {
                    statusBox.style.background = '#fef2f2';
                    statusBox.style.color = '#991b1b';
                    statusBox.style.border = '1px solid #f87171';
                    statusBox.innerHTML = `<span>⚠️</span> <strong>Unavailable:</strong> ${data.message || 'Already reserved for these dates.'}`;
                    if (btnCheckout) btnCheckout.disabled = true;
                    if (btnAddCart) btnAddCart.disabled = true;
                }
            })
            .catch(() => {
                if (reqSeq !== availRequestSeq) return;
                if (statusBox) statusBox.style.display = 'none';
            });
    }

    function handleQuickDurationChange() {
        const durationSelect = document.getElementById('stay_nights');
        const nights = parseInt(durationSelect ? durationSelect.value : '', 10);
        const checkinInput = document.getElementById('booking_checkin');
        const checkoutInput = document.getElementById('booking_checkout');
        if (!checkinInput || !checkoutInput || !nights || nights < 1) {
            handleDateChange();
            return;
        }

        const d1 = parseYmdLocal(checkinInput.value);
        if (!d1) {
            setReserveInvalidState('Please insert Check-In Date (*) before selecting stay duration.', true, !parseYmdLocal(checkoutInput.value));
            return;
        }

        const d2 = new Date(d1);
        d2.setDate(d1.getDate() + nights);
        checkoutInput.value = formatYmdLocal(d2);
        handleDateChange();
    }

    function recalculateStaySummary() {
        const nights = Number(activeReserveState.nights) || 0;
        const durationEl = document.getElementById('calc_duration_label');

        if (nights < 1) {
            if (durationEl) {
                durationEl.textContent = 'Invalid / Missing Dates';
                durationEl.style.color = '#dc2626';
            }
            document.getElementById('calc_subtotal').textContent = 'RM 0.00';
            document.getElementById('calc_tax').textContent = 'RM 0.00';
            document.getElementById('calc_grand_total').textContent = 'RM 0.00';
            return;
        }

        const subtotal = activeReserveState.rate * nights;
        const sstTax = Math.round(subtotal * 0.06 * 100) / 100;
        const grandTotal = subtotal + sstTax;

        if (durationEl) {
            durationEl.textContent = `${nights} Night${nights > 1 ? 's' : ''}`;
            durationEl.style.color = '';
        }
        document.getElementById('calc_subtotal').textContent = `RM ${subtotal.toFixed(2)}`;
        document.getElementById('calc_tax').textContent = `RM ${sstTax.toFixed(2)}`;
        document.getElementById('calc_grand_total').textContent = `RM ${grandTotal.toFixed(2)}`;
    }

    // Proceed directly to Checkout with parameters
    function proceedToSingleCheckout() {
        if (isBookingBlockedForRole()) {
            closeModal('Room_reserve_modal');
            window.alert('Only customer accounts can make reservations.');
            return;
        }
        const state = activeReserveState;
        if (!state.checkIn || !state.checkOut || !parseYmdLocal(state.checkIn) || !parseYmdLocal(state.checkOut) || state.nights < 1) {
            handleDateChange();
            return;
        }
        if (!window.IS_LOGGED_IN) {
            closeModal('Room_reserve_modal');
            openLoginModal({
                nextAction: 'checkout',
                roomId: state.roomId,
                checkIn: state.checkIn,
                checkOut: state.checkOut,
                nights: state.nights
            });
            return;
        }
        if (typeof window.ensureCustomerBookingReady === 'function' && !window.ensureCustomerBookingReady()) {
            closeModal('Room_reserve_modal');
            return;
        }
        showToast('Proceeding directly to payment checkout...', 'info');
        setTimeout(() => {
            window.location.href = `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(state.roomId)}&code=${encodeURIComponent(state.suiteCode)}&name=${encodeURIComponent(state.name)}&price=${state.rate}&check_in=${state.checkIn}&check_out=${state.checkOut}&nights=${state.nights}`;
        }, 400);
    }

    function addCurrentReserveToCart() {
        if (isBookingBlockedForRole()) {
            closeModal('Room_reserve_modal');
            window.alert('Only customer accounts can make reservations.');
            return;
        }
        const state = activeReserveState;
        if (!state.checkIn || !state.checkOut || !parseYmdLocal(state.checkIn) || !parseYmdLocal(state.checkOut) || state.nights < 1) {
            handleDateChange();
            return;
        }
        if (!window.IS_LOGGED_IN) {
            closeModal('Room_reserve_modal');
            openLoginModal({
                nextAction: 'cart',
                roomId: state.roomId,
                code: state.suiteCode,
                name: state.name,
                price: state.rate,
                capacity: '1-2 Guests',
                img: `/Mini_Project/Homestay/public/assest/images/rooms/room_${String(state.roomId).replace(/^R/i, '')}.jpg`,
                fallback: 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80'
            });
            return;
        }
        BookingCart.add({
            id: state.suiteCode,
            roomId: state.roomId,
            name: state.name,
            rate: state.rate,
            capacity: '1-2 Guests',
            checkIn: state.checkIn,
            checkOut: state.checkOut,
            nights: state.nights,
            image: `/Mini_Project/Homestay/public/assest/images/rooms/room_${String(state.roomId).replace(/^R/i, '')}.jpg`
        });
        closeModal('Room_reserve_modal');
    }

    // -------------------------------------------------------------------------
    // 4. Modal Helper Functions (Shared BookingCart & showToast loaded in footer)
    // -------------------------------------------------------------------------
    function closeModal(modalId) {
        const modal = document.getElementById(modalId);
        if (modal) modal.classList.remove('is_active');
    }

    function closeModalOnBackdrop(event, modalId) {
        if (event.target.id === modalId) {
            closeModal(modalId);
        }
    }
</script>

<?php
    include(__DIR__ . "/layouts/footer.php");
?>
