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

    // Fetch live data via RoomRepository with dynamic date-range availability
    $allRooms = $roomRepo->getAllRooms($filterStatus, $filterType, $filterCheckIn, $filterCheckOut);
    $distinctTypes = $roomRepo->getRoomTypes();

    include(__DIR__ . "/layouts/head.php");
    include(__DIR__ . "/layouts/header.php");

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
                    <option value="booked" <?= ($filterStatus === 'booked' || $filterStatus === 'occupied') ? 'selected' : '' ?>>Booked for Dates</option>
                    <option value="maintenance" <?= ($filterStatus === 'maintenance') ? 'selected' : '' ?>>Maintenance</option>
                </select>
            </div>
        </div>
    </div>
</section>

<!-- Rooms Grid Main Section (Live from MySQL via RoomRepository) -->
<main class="rooms_main_section">
    <?php if (empty($allRooms)): ?>
        <div class="rooms_empty_state">
            <span class="rooms_empty_icon">🏨</span>
            <h3 class="rooms_empty_title">No rooms found in database</h3>
            <p class="rooms_empty_text">Please verify that the <code>rooms</code> and <code>facilities</code> tables are populated in MySQL.</p>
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
                    $localImg = "/Mini_Project/Homestay/public/assest/images/rooms/room_" . $roomId . ".jpg";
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

                                <?php if ($isAvailable): ?>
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
                                <?php elseif ($statusCode === 'maintenance'): ?>
                                    <button type="button" class="btn_maintenance_disabled" disabled title="Currently under maintenance">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16">
                                            <path d="M1 0 0 1l2.2 3.081a1 1 0 0 0 .815.419h.07a1 1 0 0 1 .708.293l3.182 3.182a1 1 0 0 1 .293.707v.07a1 1 0 0 0 .419.815l3.081 2.2 1-1-2.2-3.081a1 1 0 0 0-.815-.419h-.07a1 1 0 0 1-.708-.293L4.783 3.793a1 1 0 0 1-.293-.707v-.07a1 1 0 0 0-.419-.815z"/>
                                        </svg>
                                        Maintenance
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

                            <?php if ($isAvailable): ?>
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
            <h4 id="modal_suite_title"><span style="margin-right: 4px;">🏨</span> Suite Details</h4>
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
                    <label for="booking_checkin">Check-In Date</label>
                    <input type="date" id="booking_checkin" onchange="handleDateChange()">
                </div>
                <div class="date_input_group">
                    <label for="booking_checkout">Check-Out Date</label>
                    <input type="date" id="booking_checkout" onchange="handleDateChange()">
                </div>
            </div>

            <!-- Quick Duration Select -->
            <div style="margin-bottom: 14px;">
                <label for="stay_nights" style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Quick Stay Duration</label>
                <select id="stay_nights" class="filter_select" style="width: 100%;" onchange="handleQuickDurationChange()">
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
     Interactive Modal 3: Multi-Room Family Booking Cart Drawer (Slide-in)
     Matches web_prototype/rooms.html offcanvas Family Cart behavior
     ========================================================================= -->
<div class="cart_drawer_backdrop" id="Cart_drawer_backdrop" onclick="closeCartDrawer()"></div>
<aside class="cart_drawer_panel" id="Cart_drawer_panel" aria-label="Family Booking Cart">
    <div class="cart_drawer_header">
        <h4 class="cart_drawer_title">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="#4f46e5" viewBox="0 0 16 16">
                <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M3.102 4l1.313 7h8.17l1.313-7zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2m7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
            </svg>
            Family Booking Cart
            <span class="cart_drawer_pill" id="Cart_drawer_badge">0</span>
        </h4>
        <button type="button" class="cart_drawer_close" onclick="closeCartDrawer()" title="Close cart">&times;</button>
    </div>

    <!-- Scrollable Items Area -->
    <div class="cart_drawer_body" id="Cart_drawer_items">
        <!-- Rendered dynamically by JavaScript -->
    </div>

    <!-- Cart Summary & Checkout Footer -->
    <div class="cart_drawer_footer" id="Cart_drawer_footer">
        <div class="cart_summary_line">
            <span>Combined Accommodation Subtotal:</span>
            <strong id="cart_subtotal_display">RM 0.00</strong>
        </div>
        <div class="cart_summary_line">
            <span>Service Tax (6% SST):</span>
            <strong id="cart_tax_display">RM 0.00</strong>
        </div>
        <div class="cart_grand_total_box">
            <div>
                <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700; display: block;">Overall Grand Total</span>
                <span class="cart_grand_total_amount" id="cart_total_display">RM 0.00</span>
            </div>
            <span style="background: #eef2ff; color: #4f46e5; font-size: 0.74rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">Best Rate</span>
        </div>

        <button type="button" class="btn_cart_checkout" onclick="proceedCartCheckout()">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v1h14V4a1 1 0 0 0-1-1zm13 4H1v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1z"/>
            </svg>
            Book All Rooms (Checkout)
        </button>
        <button type="button" class="btn_cart_clear" onclick="clearCart()">Clear Family Cart</button>
    </div>
</aside>

<!-- Floating Toast Notification -->
<div class="cart_toast" id="Cart_toast">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="#10b981" viewBox="0 0 16 16">
        <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
    </svg>
    <span id="Cart_toast_msg">Added to Family Cart!</span>
</div>

<!-- =========================================================================
     Client-Side Controllers (Filtering, Modals, Stay Calculation & Family Cart)
     ========================================================================= -->
<script>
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

        // Initialize BookingCart and Header Cart Trigger
        BookingCart.init();
        attachHeaderCartTrigger();
    });

    // Attach click handler to header's Family Cart button
    function attachHeaderCartTrigger() {
        const cartButtons = document.querySelectorAll('.cart');
        cartButtons.forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                openCartDrawer();
            });
        });
    }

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
        if (suite.status === 'available') {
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
        } else if (suite.status === 'maintenance') {
            actionBox.innerHTML = `
                <button type="button" class="btn_maintenance_disabled" style="width: 100%; padding: 11px;" disabled>
                    Under Scheduled Maintenance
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

    function openReserveModal(roomId, code, name, price) {
        activeReserveState.roomId = roomId;
        activeReserveState.suiteCode = code;
        activeReserveState.name = name;
        activeReserveState.rate = parseFloat(price);

        // Preload dates from top filter bar if present
        const topCin = document.getElementById('filter_checkin');
        const topCout = document.getElementById('filter_checkout');
        const modalCin = document.getElementById('booking_checkin');
        const modalCout = document.getElementById('booking_checkout');

        if (topCin && modalCin && topCin.value) {
            modalCin.value = topCin.value;
            activeReserveState.checkIn = topCin.value;
        }
        if (topCout && modalCout && topCout.value) {
            modalCout.value = topCout.value;
            activeReserveState.checkOut = topCout.value;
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

        const d1 = new Date(checkinInput.value);
        const d2 = new Date(checkoutInput.value);

        if (d2 <= d1) {
            const nextDay = new Date(d1);
            nextDay.setDate(d1.getDate() + 1);
            checkoutInput.value = nextDay.toISOString().split('T')[0];
        }

        const diffTime = new Date(checkoutInput.value).getTime() - new Date(checkinInput.value).getTime();
        activeReserveState.nights = Math.max(1, Math.round(diffTime / (1000 * 3600 * 24)));
        activeReserveState.checkIn = checkinInput.value;
        activeReserveState.checkOut = checkoutInput.value;

        // Sync dropdown if matching
        const durationSelect = document.getElementById('stay_nights');
        if (durationSelect) {
            durationSelect.value = String(activeReserveState.nights);
        }

        recalculateStaySummary();
        checkModalRoomAvailability();
    }

    function checkModalRoomAvailability() {
        const state = activeReserveState;
        if (!state.roomId || !state.checkIn || !state.checkOut) return;

        const statusBox = document.getElementById('modal_date_avail_status');
        const btnCheckout = document.getElementById('btn_modal_proceed_checkout');
        const btnAddCart = document.getElementById('btn_modal_add_cart');

        fetch(`/Mini_Project/Homestay/public/api/rooms.php?action=check_availability&room_id=${encodeURIComponent(state.roomId)}&check_in=${encodeURIComponent(state.checkIn)}&check_out=${encodeURIComponent(state.checkOut)}`)
            .then(res => res.json())
            .then(data => {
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
                if (statusBox) statusBox.style.display = 'none';
            });
    }

    function handleQuickDurationChange() {
        const nights = parseInt(document.getElementById('stay_nights').value) || 1;
        activeReserveState.nights = nights;

        const checkinInput = document.getElementById('booking_checkin');
        const checkoutInput = document.getElementById('booking_checkout');
        if (checkinInput && checkoutInput) {
            const d1 = new Date(checkinInput.value || new Date());
            const d2 = new Date(d1);
            d2.setDate(d1.getDate() + nights);
            checkoutInput.value = d2.toISOString().split('T')[0];
            activeReserveState.checkIn = checkinInput.value;
            activeReserveState.checkOut = checkoutInput.value;
        }

        recalculateStaySummary();
        checkModalRoomAvailability();
    }

    function recalculateStaySummary() {
        const nights = activeReserveState.nights || 1;
        const subtotal = activeReserveState.rate * nights;
        const sstTax = Math.round(subtotal * 0.06 * 100) / 100;
        const grandTotal = subtotal + sstTax;

        document.getElementById('calc_duration_label').textContent = `${nights} Night${nights > 1 ? 's' : ''}`;
        document.getElementById('calc_subtotal').textContent = `RM ${subtotal.toFixed(2)}`;
        document.getElementById('calc_tax').textContent = `RM ${sstTax.toFixed(2)}`;
        document.getElementById('calc_grand_total').textContent = `RM ${grandTotal.toFixed(2)}`;
    }

    // Proceed directly to Checkout with parameters
    function proceedToSingleCheckout() {
        const state = activeReserveState;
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
        showToast('Proceeding directly to payment checkout...', 'info');
        setTimeout(() => {
            window.location.href = `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(state.roomId)}&code=${encodeURIComponent(state.suiteCode)}&name=${encodeURIComponent(state.name)}&price=${state.rate}&check_in=${state.checkIn}&check_out=${state.checkOut}&nights=${state.nights}`;
        }, 400);
    }

    function addCurrentReserveToCart() {
        const state = activeReserveState;
        if (!window.IS_LOGGED_IN) {
            closeModal('Room_reserve_modal');
            openLoginModal({
                nextAction: 'cart',
                roomId: state.roomId,
                code: state.suiteCode,
                name: state.name,
                price: state.rate,
                capacity: '1-2 Guests',
                img: `/Mini_Project/Homestay/public/assest/images/rooms/room_${state.roomId}.jpg`,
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
            image: `/Mini_Project/Homestay/public/assest/images/rooms/room_${state.roomId}.jpg`
        });
        closeModal('Room_reserve_modal');
    }

    // -------------------------------------------------------------------------
    // 4. Multi-Room Booking Cart Engine (Family & Group Stays with Order Editing)
    // -------------------------------------------------------------------------
    function getCartDateOffset(offsetDays = 1) {
        const d = new Date();
        d.setDate(d.getDate() + offsetDays);
        return d.toISOString().split('T')[0];
    }

    function formatCartDateDisplay(dateStr) {
        if (!dateStr) return '';
        const parts = dateStr.split('-');
        if (parts.length < 3) return dateStr;
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function calcCartCheckOutDate(checkInStr, nights) {
        const parts = (checkInStr || getCartDateOffset(1)).split('-');
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        d.setDate(d.getDate() + parseInt(nights || 3));
        return d.toISOString().split('T')[0];
    }

    const BookingCart = {
        items: JSON.parse(localStorage.getItem('gh_booking_cart') || '[]'),
        globalCheckIn: localStorage.getItem('gh_cart_checkin') || getCartDateOffset(1),

        init() {
            // Normalize items structure
            this.items.forEach(item => {
                if (!item.nights || item.nights < 1) item.nights = 3;
                if (!item.checkIn) item.checkIn = this.globalCheckIn;
                item.checkOut = calcCartCheckOutDate(item.checkIn, item.nights);
            });
            this.updateBadge();
            this.renderDrawer();
        },

        add(room) {
            const existing = this.items.find(item => item.id === room.id);
            if (existing) {
                showToast(`${room.id} is already in your family booking cart!`);
                openCartDrawer();
                return;
            }
            if (!room.checkIn) room.checkIn = this.globalCheckIn;
            if (!room.nights) room.nights = 3;
            room.checkOut = calcCartCheckOutDate(room.checkIn, room.nights);

            this.items.push(room);
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Added ${room.name} (${room.id}) to Family Cart!`);
            openCartDrawer();
        },

        updateNights(roomId, delta) {
            const item = this.items.find(i => i.id === roomId);
            if (item) {
                const currentNights = parseInt(item.nights) || 3;
                const newNights = Math.max(1, currentNights + delta);
                item.nights = newNights;
                item.checkOut = calcCartCheckOutDate(item.checkIn, newNights);
                this.save();
                this.renderDrawer();
                showToast(`Updated ${item.id} stay to ${newNights} night${newNights > 1 ? 's' : ''}`);
            }
        },

        updateGlobalCheckIn(newDate) {
            if (!newDate) return;
            this.globalCheckIn = newDate;
            localStorage.setItem('gh_cart_checkin', newDate);
            this.items.forEach(item => {
                item.checkIn = newDate;
                item.checkOut = calcCartCheckOutDate(newDate, item.nights || 3);
            });
            this.save();
            this.renderDrawer();
            showToast(`Check-in date set to ${formatCartDateDisplay(newDate)} for all rooms`);
        },

        moveItem(roomId, direction) {
            const index = this.items.findIndex(i => i.id === roomId);
            if (index < 0) return;
            const targetIndex = index + direction;
            if (targetIndex < 0 || targetIndex >= this.items.length) return;

            // Swap order of suites in cart
            const temp = this.items[index];
            this.items[index] = this.items[targetIndex];
            this.items[targetIndex] = temp;

            this.save();
            this.renderDrawer();
            showToast(`Reordered ${temp.id} to position #${targetIndex + 1}`);
        },

        remove(roomId) {
            this.items = this.items.filter(item => item.id !== roomId);
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Removed ${roomId} from cart.`);
        },

        clear() {
            this.items = [];
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast('Family booking cart cleared.');
        },

        getSubtotal() {
            return this.items.reduce((sum, item) => sum + (item.rate * (item.nights || 3)), 0);
        },

        getTax() {
            return Math.round(this.getSubtotal() * 0.06 * 100) / 100;
        },

        getGrandTotal() {
            return Math.round((this.getSubtotal() + this.getTax()) * 100) / 100;
        },

        save() {
            localStorage.setItem('gh_booking_cart', JSON.stringify(this.items));
            localStorage.setItem('gh_cart_checkin', this.globalCheckIn);
        },

        updateBadge() {
            const count = this.items.length;
            // Update Header Cart Badge
            const headerBadge = document.getElementById('Cart_badge');
            if (headerBadge) {
                headerBadge.textContent = count;
                headerBadge.style.display = count > 0 ? 'inline-block' : 'none';
            }
            // Update Drawer Badge
            const drawerBadge = document.getElementById('Cart_drawer_badge');
            if (drawerBadge) {
                drawerBadge.textContent = count;
            }
        },

        renderDrawer() {
            const container = document.getElementById('Cart_drawer_items');
            const footer = document.getElementById('Cart_drawer_footer');
            if (!container) return;

            if (this.items.length === 0) {
                container.innerHTML = `
                    <div class="cart_empty_state">
                        <div class="cart_empty_icon">🛒</div>
                        <h5 class="cart_empty_title">Your booking cart is empty</h5>
                        <p class="cart_empty_desc">Browse our suites and click "Add to Family Cart" to book multiple suites for your group.</p>
                    </div>
                `;
                if (footer) footer.style.display = 'none';
                return;
            }

            if (footer) footer.style.display = 'flex';

            let html = `
                <div class="cart_dates_bar">
                    <div class="cart_date_field">
                        <i class="fas fa-calendar-day" style="color: #4f46e5;"></i>
                        <span>Check-in:</span>
                        <input type="date" value="${this.globalCheckIn}" min="${getCartDateOffset(0)}" onchange="BookingCart.updateGlobalCheckIn(this.value)">
                    </div>
                    <span class="cart_date_hint"><i class="fas fa-pen me-1"></i>Change dates or nights</span>
                </div>
            `;

            this.items.forEach((item, index) => {
                const nights = item.nights || 3;
                const subtotal = item.rate * nights;
                const checkInDisp = formatCartDateDisplay(item.checkIn);
                const checkOutDisp = formatCartDateDisplay(item.checkOut);

                html += `
                    <div class="cart_item_card">
                        <img src="${item.image}" alt="${item.name}" class="cart_item_thumb" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=200&q=80';">
                        <div class="cart_item_info">
                            <div style="display: flex; justify-content: space-between; align-items: baseline;">
                                <span class="cart_item_badge">${item.id}</span>
                                <span class="cart_item_price">RM ${subtotal.toFixed(2)}</span>
                            </div>
                            <h6 class="cart_item_title">${item.name}</h6>
                            <div class="cart_item_meta" style="color: #475569;">
                                <i class="fas fa-calendar-alt" style="font-size: 0.7rem; color: #4f46e5;"></i> ${checkInDisp} &rarr; ${checkOutDisp}
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 0.72rem; color: #64748b;">RM ${item.rate.toFixed(2)}/night</span>
                                <div class="cart_nights_stepper">
                                    <span class="stepper_label">Stay:</span>
                                    <button type="button" class="btn_stepper" onclick="BookingCart.updateNights('${item.id}', -1)" title="Decrease 1 night" ${nights <= 1 ? 'disabled' : ''}>&minus;</button>
                                    <span class="stepper_val">${nights} Night${nights > 1 ? 's' : ''}</span>
                                    <button type="button" class="btn_stepper" onclick="BookingCart.updateNights('${item.id}', 1)" title="Increase 1 night">&plus;</button>
                                </div>
                            </div>
                        </div>
                        <div class="cart_item_actions">
                            <button type="button" class="cart_item_remove" onclick="BookingCart.remove('${item.id}')" title="Remove Room">&times;</button>
                            <button type="button" class="btn_cart_reorder" onclick="BookingCart.moveItem('${item.id}', -1)" title="Move up in order" ${index === 0 ? 'disabled' : ''}>
                                <i class="fas fa-chevron-up"></i>
                            </button>
                            <button type="button" class="btn_cart_reorder" onclick="BookingCart.moveItem('${item.id}', 1)" title="Move down in order" ${index === this.items.length - 1 ? 'disabled' : ''}>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                        </div>
                    </div>
                `;
            });

            container.innerHTML = html;

            const subtotalEl = document.getElementById('cart_subtotal_display');
            const taxEl = document.getElementById('cart_tax_display');
            const totalEl = document.getElementById('cart_total_display');

            if (subtotalEl) subtotalEl.textContent = `RM ${this.getSubtotal().toFixed(2)}`;
            if (taxEl) taxEl.textContent = `RM ${this.getTax().toFixed(2)}`;
            if (totalEl) totalEl.textContent = `RM ${this.getGrandTotal().toFixed(2)}`;
        }
    };

    function addRoomToFamilyCart(roomId, code, name, rate, capacity, img, fallback) {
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

        const topCin = document.getElementById('filter_checkin')?.value || BookingCart.globalCheckIn || getCartDateOffset(1);
        const topCout = document.getElementById('filter_checkout')?.value;
        let nights = 3;
        if (topCin && topCout) {
            const diff = (new Date(topCout).getTime() - new Date(topCin).getTime()) / (1000 * 3600 * 24);
            if (diff > 0) nights = Math.round(diff);
        }

        BookingCart.add({
            id: code,
            roomId: roomId,
            name: name,
            rate: parseFloat(rate),
            capacity: capacity,
            checkIn: topCin,
            checkOut: topCout || calcCartCheckOutDate(topCin, nights),
            nights: nights,
            image: img || fallback
        });
    }

    function openCartDrawer() {
        const backdrop = document.getElementById('Cart_drawer_backdrop');
        const panel = document.getElementById('Cart_drawer_panel');
        if (backdrop && panel) {
            backdrop.classList.add('is_open');
            panel.classList.add('is_open');
        }
    }

    function closeCartDrawer() {
        const backdrop = document.getElementById('Cart_drawer_backdrop');
        const panel = document.getElementById('Cart_drawer_panel');
        if (backdrop && panel) {
            backdrop.classList.remove('is_open');
            panel.classList.remove('is_open');
        }
    }

    function clearCart() {
        BookingCart.clear();
    }

    function proceedCartCheckout() {
        if (BookingCart.items.length === 0) {
            showToast('Your booking cart is empty.');
            return;
        }
        if (!window.IS_LOGGED_IN) {
            closeCartDrawer();
            openLoginModal({
                nextAction: 'cart_checkout'
            });
            return;
        }
        showToast(`Proceeding to multi-room family checkout for ${BookingCart.items.length} suites...`, 'info');

        const roomIds = BookingCart.items.map(i => i.roomId || i.id.replace(/\D/g, '') || 102);
        const nights = BookingCart.items[0]?.nights || 3;
        const checkIn = BookingCart.globalCheckIn || getCartDateOffset(1);

        setTimeout(() => {
            window.location.href = `/Mini_Project/Homestay/public/checkout.php?multi=true&rooms=${roomIds.join(',')}&nights=${nights}&check_in=${checkIn}`;
        }, 400);
    }

    // -------------------------------------------------------------------------
    // 5. Toast & Modal Helper Functions
    // -------------------------------------------------------------------------
    function showToast(message) {
        const toast = document.getElementById('Cart_toast');
        const toastMsg = document.getElementById('Cart_toast_msg');
        if (toast && toastMsg) {
            toastMsg.textContent = message;
            toast.classList.add('is_visible');
            setTimeout(() => {
                toast.classList.remove('is_visible');
            }, 3200);
        }
    }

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
