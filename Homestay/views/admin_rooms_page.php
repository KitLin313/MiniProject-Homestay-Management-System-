<?php
    $currentPage = "admin_rooms";

    // Ensure database connection is active
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
    }

    require_once(__DIR__ . "/../app/helper/AuthGuard.php");
    require_admin('admin_rooms', false, $conn ?? null);

    require_once(__DIR__ . "/../app/repository/RoomRepository.php");
    $roomRepo = new RoomRepository($conn ?? null);

    // Initial data fetch
    $stats = $roomRepo->getRoomStats();
    $allRooms = $roomRepo->getAllRooms();
    $distinctTypes = $roomRepo->getRoomTypes();
    $allFacilities = $roomRepo->getAllFacilities();

    // Map facility categories
    $categories = ['all' => 'All (' . count($allFacilities) . ')'];
    foreach ($allFacilities as $f) {
        $cat = $f['category'] ?? 'General';
        if (!isset($categories[$cat])) {
            $categories[$cat] = $cat;
        }
    }

    // Helper: Concise facility labels for table display
    function getShortFacilityLabel($name) {
        $map = [
            'Inverter Air Conditioner' => 'Inverter AC',
            'High-Speed Wi-Fi 6' => 'Wi-Fi 6 (500M)',
            'Study Table & Ergonomic Chair' => 'Desk & Chair',
            'En-suite Private Bathroom' => 'Attached Bath',
            'Smart LED TV 43"' => '43" Smart TV',
            'Mini Fridge' => 'Mini Fridge'
        ];
        return $map[$name] ?? $name;
    }

    // Helper: Distinct category styling (icon, color, soft background, border)
    function getFacilityTagStyle($cat, $name) {
        $catLower = strtolower($cat);
        $nameLower = strtolower($name);

        if (strpos($catLower, 'hvac') !== false || strpos($nameLower, 'conditioner') !== false) {
            return ['icon' => 'fa-wind', 'icon_color' => '#0284c7', 'bg' => '#f0f9ff', 'border' => '#bae6fd', 'text' => '#0369a1'];
        }
        if (strpos($catLower, 'connectivity') !== false || strpos($nameLower, 'wi-fi') !== false) {
            return ['icon' => 'fa-wifi', 'icon_color' => '#2563eb', 'bg' => '#eff6ff', 'border' => '#bfdbfe', 'text' => '#1d4ed8'];
        }
        if (strpos($catLower, 'furniture') !== false || strpos($nameLower, 'chair') !== false || strpos($nameLower, 'bed') !== false) {
            return ['icon' => 'fa-chair', 'icon_color' => '#d97706', 'bg' => '#fffbeb', 'border' => '#fde68a', 'text' => '#b45309'];
        }
        if (strpos($catLower, 'sanitary') !== false || strpos($nameLower, 'bath') !== false) {
            return ['icon' => 'fa-shower', 'icon_color' => '#059669', 'bg' => '#ecfdf5', 'border' => '#a7f3d0', 'text' => '#047857'];
        }
        if (strpos($catLower, 'entertainment') !== false || strpos($nameLower, 'tv') !== false) {
            return ['icon' => 'fa-tv', 'icon_color' => '#7c3aed', 'bg' => '#f5f3ff', 'border' => '#ddd6fe', 'text' => '#6d28d9'];
        }
        if (strpos($catLower, 'appliance') !== false || strpos($nameLower, 'fridge') !== false) {
            return ['icon' => 'fa-snowflake', 'icon_color' => '#0891b2', 'bg' => '#ecfeff', 'border' => '#a5f3fc', 'text' => '#0e7490'];
        }
        return ['icon' => 'fa-check', 'icon_color' => '#475569', 'bg' => '#f8fafc', 'border' => '#e2e8f0', 'text' => '#334155'];
    }

    // Helper: Map facility to FontAwesome icon
    function getAdminFacilityIcon($cat, $name) {
        $style = getFacilityTagStyle($cat, $name);
        return $style['icon'];
    }

    include(__DIR__ . "/layouts/head.php");
    include(__DIR__ . "/layouts/header.php");
?>

<main class="admin-rooms-page">

    <!-- Admin KPI Overview Ribbon -->
    <div class="admin-stats-ribbon">
        <div class="admin-stats-grid">
            <!-- Widget 1: Total Accommodations -->
            <div class="stat-widget">
                <div class="stat-icon icon-primary">
                    <i class="fas fa-door-open"></i>
                </div>
                <div>
                    <span class="stat-label">Total Accommodations</span>
                    <div class="stat-value" id="stat-total-val">
                        <?= $stats['total'] ?> Rooms
                        <span class="badge" style="background:#e0f2fe; color:#0369a1; font-size:0.75rem; padding:3px 8px; border-radius:12px;" id="stat-occ-badge">
                            <?= $stats['occupancy_rate'] ?>% Occ.
                        </span>
                    </div>
                </div>
            </div>

            <!-- Widget 2: Available Units -->
            <div class="stat-widget">
                <div class="stat-icon icon-success">
                    <i class="fas fa-check-circle"></i>
                </div>
                <div>
                    <span class="stat-label">Available Units</span>
                    <div class="stat-value text-success" id="stat-available-val">
                        <?= $stats['available'] ?> Units
                    </div>
                </div>
            </div>

            <!-- Widget 3: Occupied / Booked -->
            <div class="stat-widget">
                <div class="stat-icon icon-info">
                    <i class="fas fa-user-check"></i>
                </div>
                <div>
                    <span class="stat-label">Active Stays</span>
                    <div class="stat-value text-primary" id="stat-occupied-val">
                        <?= $stats['occupied'] ?> Occupied
                    </div>
                </div>
            </div>

            <!-- Widget 4: Under Maintenance -->
            <div class="stat-widget">
                <div class="stat-icon icon-warning">
                    <?= SchemaHelper::renderMaintenanceIcon(26) ?>
                </div>
                <div>
                    <span class="stat-label">Under Maintenance</span>
                    <div class="stat-value text-danger" id="stat-maintenance-val">
                        <?= $stats['maintenance'] ?> Stopped
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Master Inventory Card -->
    <div class="admin-inventory-card">
        
        <!-- Card Header with Title and Add Button -->
        <div class="admin-card-header">
            <div>
                <h2 class="admin-card-title">
                    <i class="fas fa-bed text-primary" style="margin-right: 4px;"></i>
                    Homestay Accommodation Directory & Inventory
                </h2>
                <span class="admin-card-subtitle">
                    Create new accommodation units, attach predefined catalog facilities by category, update rates, and manage booking availability.
                </span>
            </div>
            <div class="admin-card-header-action">
                <button type="button" class="btn btn-primary btn-add-room" onclick="openAddRoomModal()">
                    <i class="fas fa-plus"></i> Add Accommodation Unit
                </button>
            </div>
        </div>

        <!-- Filter Controls Toolbar -->
        <div class="inventory-filters-toolbar">
            <div class="search-box-wrapper">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="inventory-search-input" placeholder="Search by unit number, suite name, or amenities..." oninput="handleSearchInput(this)">
                <button type="button" class="search-clear-btn" id="search-clear-btn" onclick="clearSearchInput()" title="Clear search">&times;</button>
            </div>

            <div class="filters-group">
                <select id="filter-status-select" class="filter-select-custom" onchange="filterInventoryTable()">
                    <option value="all">All Statuses</option>
                    <option value="available">Available Only</option>
                    <option value="occupied">Occupied Only</option>
                    <option value="maintenance">Under Maintenance</option>
                </select>

                <select id="filter-type-select" class="filter-select-custom" onchange="filterInventoryTable()">
                    <option value="all">All Room Types</option>
                    <?php foreach ($distinctTypes as $t): ?>
                        <option value="<?= htmlspecialchars($t) ?>"><?= htmlspecialchars($t) ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="button" onclick="resetFilters()" class="btn-reset-filters" title="Reset all filters">
                    <i class="fas fa-rotate-left"></i> Reset
                </button>

                <span class="inventory-count-pill" id="inventory-count-display">
                    <?= count($allRooms) ?> Units
                </span>
            </div>
        </div>

        <!-- Inventory Data Table -->
        <div class="room-table-container">
            <table class="table room-inventory-table" id="inventory-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="min-width: 220px;">Unit # / Name</th>
                        <th class="col-center" style="min-width: 160px;">Suite Type</th>
                        <th class="col-center" style="min-width: 100px;">Capacity</th>
                        <th class="col-center" style="min-width: 140px;">Nightly Rate</th>
                        <th class="col-center" style="min-width: 140px;">Status</th>
                        <th style="min-width: 280px;">Attached Facilities (Predefined Catalog)</th>
                        <th style="min-width: 180px; text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="inventory-table-body">
                    <?php if (empty($allRooms)): ?>
                        <tr id="empty-inventory-row">
                            <td colspan="7" style="text-align:center; padding: 40px; color:#64748b;">
                                <i class="fas fa-inbox fa-3x" style="display:block; margin-bottom:12px; opacity:0.4;"></i>
                                No accommodation units found in inventory.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allRooms as $room): 
                            $rId = $room->getRoomId();
                            $rName = $room->getRoomName();
                            $rType = $room->getRoomType();
                            $rPrice = $room->getPricePerNight();
                            $rCap = $room->getCapacity();
                            $rStatus = strtolower($room->getStatus());
                            $rDesc = $room->getDescription();
                            $rPic = $room->getPictureSupport();
                            $rSuiteCode = $room->getSuiteCode();
                            $rFacilities = $room->getFacilities();

                            // Resolve Room Picture to valid path on disk
                            $resolvedThumb = SchemaHelper::resolveRoomImageUrl($rPic, $rId);

                            // Collect facility IDs for quick edit preloading
                            $facIdsList = array_map(function($f) { return $f->getFacilityId(); }, $rFacilities);
                            $facIdsJson = htmlspecialchars(json_encode($facIdsList));
                            $roomDataJson = htmlspecialchars(json_encode([
                                'room_id' => $rId,
                                'room_name' => $rName,
                                'room_type' => $rType,
                                'price_per_night' => $rPrice,
                                'capacity' => $rCap,
                                'description' => $rDesc,
                                'status' => $rStatus,
                                'picture_support' => $rPic,
                                'facility_ids' => $facIdsList
                            ]));
                        ?>
                        <tr id="room-row-<?= $rId ?>" data-status="<?= $rStatus ?>" data-type="<?= htmlspecialchars(strtolower($rType)) ?>">
                            <!-- Unit & Name -->
                            <td class="room-cell-unit" data-label="Unit">
                                <div class="room-unit-cell">
                                    <img src="<?= htmlspecialchars($resolvedThumb) ?>" 
                                         alt="<?= htmlspecialchars($rName) ?>" 
                                         class="room-thumb-img" 
                                         onerror="this.src='/Mini_Project/Homestay/public/assest/images/rooms/room_<?= htmlspecialchars(preg_replace('/^R/i', '', $rId)) ?>.jpg';">
                                    <div>
                                        <span class="room-unit-code"><?= htmlspecialchars($rSuiteCode) ?></span>
                                        <span class="room-unit-name"><?= htmlspecialchars($rName) ?></span>
                                    </div>
                                </div>
                            </td>

                            <!-- Suite Type (Centered) -->
                            <td class="col-center room-cell-type" data-label="Suite Type">
                                <span class="suite-type-badge"><?= htmlspecialchars($rType) ?></span>
                            </td>

                            <!-- Capacity (Centered) -->
                            <td class="col-center room-cell-capacity" data-label="Capacity">
                                <span style="color: #475569; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                    <i class="fas fa-user-group text-muted"></i> <?= $rCap ?> Pax
                                </span>
                            </td>

                            <!-- Nightly Rate (Centered) -->
                            <td class="col-center room-cell-rate" data-label="Nightly Rate">
                                <span style="font-weight: 700; color: #0f172a;">RM <?= number_format($rPrice, 2) ?></span>
                                <span class="room-rate-unit" style="font-size: 0.72rem; color: #64748b; display: block;">/ night</span>
                            </td>

                            <!-- Status Badge (Centered) -->
                            <td class="col-center room-cell-status" id="status-cell-<?= $rId ?>" data-label="Status">
                                <?php if ($rStatus === 'available'): ?>
                                    <span class="badge badge-available">
                                        <i class="fas fa-check-circle"></i> Available
                                    </span>
                                <?php elseif ($rStatus === 'occupied'): ?>
                                    <span class="badge badge-occupied">
                                        <i class="fas fa-clock"></i> Occupied
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge-maintenance">
                                        <?= SchemaHelper::renderMaintenanceIcon(16) ?> Under Maintenance
                                    </span>
                                <?php endif; ?>
                            </td>

                            <!-- Attached Facilities (Color-Coded Micro-Chips) -->
                            <td class="room-cell-facilities" data-label="Attached Facilities">
                                <div class="facility-badges-wrapper">
                                    <?php if (empty($rFacilities)): ?>
                                        <span class="facility-pill-empty">
                                            <i class="fas fa-circle-minus"></i> No facilities assigned
                                        </span>
                                    <?php else: ?>
                                        <?php foreach ($rFacilities as $fac): 
                                            $fName = $fac->getFacilityName();
                                            $fCat = $fac->getCategory();
                                            $shortLabel = getShortFacilityLabel($fName);
                                            $tagStyle = getFacilityTagStyle($fCat, $fName);
                                        ?>
                                            <span class="facility-pill-chip" 
                                                  style="background: <?= $tagStyle['bg'] ?>; border-color: <?= $tagStyle['border'] ?>; color: <?= $tagStyle['text'] ?>;" 
                                                  title="<?= htmlspecialchars($fName . ' (' . $fCat . ')' . ($fac->getDescription() ? ' — ' . $fac->getDescription() : '')) ?>">
                                                <i class="fas <?= $tagStyle['icon'] ?>" style="color: <?= $tagStyle['icon_color'] ?>;"></i>
                                                <span><?= htmlspecialchars($shortLabel) ?></span>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- Actions -->
                            <td class="room-cell-actions" data-label="Actions" style="text-align: right;">
                                <div class="action-btn-group">
                                    <!-- Toggle Maintenance Button -->
                                    <?php if ($rStatus === 'maintenance'): ?>
                                        <button type="button" 
                                                id="btn-toggle-<?= htmlspecialchars($rId) ?>" 
                                                class="btn btn-outline-success btn-toggle-status" 
                                                onclick="toggleRoomStatus('<?= htmlspecialchars($rId, ENT_QUOTES) ?>')" 
                                                title="Resume booking for this unit">
                                            <i class="fas fa-play"></i> Resume
                                        </button>
                                    <?php else: ?>
                                        <button type="button" 
                                                id="btn-toggle-<?= htmlspecialchars($rId) ?>" 
                                                class="btn btn-outline-danger btn-toggle-status" 
                                                onclick="toggleRoomStatus('<?= htmlspecialchars($rId, ENT_QUOTES) ?>')" 
                                                title="Mark unit as under maintenance">
                                            <i class="fas fa-ban"></i> Stop (Maint.)
                                        </button>
                                    <?php endif; ?>

                                    <!-- Edit Button -->
                                    <button type="button" 
                                            class="btn btn-sm btn-outline-secondary" 
                                            onclick='openEditRoomModal(<?= $roomDataJson ?>)' 
                                            title="Edit unit details">
                                        <i class="fas fa-pen"></i>
                                    </button>

                                    <!-- Delete Button -->
                                    <button type="button" 
                                            class="btn btn-sm btn-outline-danger" 
                                            onclick="confirmDeleteRoom('<?= htmlspecialchars($rId, ENT_QUOTES) ?>', '<?= htmlspecialchars(addslashes($rName)) ?>')" 
                                            title="Delete room from inventory">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<!-- =========================================================================
     MODAL 1: ADD ACCOMMODATION UNIT (Category Filterable Catalog)
     ========================================================================= -->
<div class="room_modal_overlay admin-room-modal" id="addRoomModalOverlay" onclick="closeAdminModalOnBackdrop(event, 'addRoomModalOverlay')">
    <div class="room_modal_card modal_lg" style="max-height: 90vh; display: flex; flex-direction: column;">
        
        <div class="modal_header" style="background-color: #2563eb; flex-shrink: 0;">
            <h4 style="margin: 0; font-size: 1.15rem; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-plus-circle"></i> Add Accommodation Unit & Facilities
            </h4>
            <button type="button" class="modal_close_btn" onclick="closeAdminModal('addRoomModalOverlay')">&times;</button>
        </div>

        <form id="addRoomForm" onsubmit="submitAddRoom(event)" style="display: flex; flex-direction: column; overflow: hidden; flex: 1;">
            <div class="modal_body">
                
                <!-- Room Identification -->
                <div class="admin-modal-grid">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Unit Number / ID <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="text" id="add_room_name" class="form-control" placeholder="e.g. Unit D-401 (Executive Suite)" required style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Accommodation Type <span style="color: #ef4444;">*</span>
                        </label>
                        <select id="add_room_type" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="Single Deluxe">Single Deluxe</option>
                            <option value="Double Standard">Double Standard</option>
                            <option value="Family Suite">Family Suite</option>
                            <option value="Deluxe Studio Suite">Deluxe Studio Suite</option>
                            <option value="Twin Passenger Deluxe">Twin Passenger Deluxe</option>
                            <option value="Executive Penthouse Suite">Executive Penthouse Suite</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Guest Capacity <span style="color: #ef4444;">*</span>
                        </label>
                        <select id="add_capacity" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="1">1 Guest</option>
                            <option value="2" selected>2 Guests</option>
                            <option value="3">3 Guests</option>
                            <option value="4">4 Guests</option>
                            <option value="6">6 Guests</option>
                        </select>
                    </div>
                </div>

                <!-- Rates & Status -->
                <div class="admin-modal-grid">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Nightly Rate (RM) <span style="color: #ef4444;">*</span>
                        </label>
                        <div style="display: flex;">
                            <span style="background: #f1f5f9; border: 1px solid #cbd5e1; border-right: none; padding: 8px 12px; border-radius: 8px 0 0 8px; font-weight: 600; color: #475569; font-size: 0.875rem;">RM</span>
                            <input type="number" step="0.01" min="1" id="add_price_per_night" class="form-control" placeholder="180.00" value="180.00" required style="border-radius: 0 8px 8px 0; border: 1px solid #cbd5e1; padding: 8px 12px; width: 100%; font-size: 0.875rem;">
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Initial Availability Status
                        </label>
                        <select id="add_status" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="available" selected>Available for Booking</option>
                            <option value="occupied">Occupied</option>
                            <option value="maintenance">Under Maintenance</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Room Photo Upload / Path
                        </label>
                        <input type="file" id="add_picture_file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control" onchange="validateRoomPhotoInput('add')" style="width: 100%; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.8rem;">
                        <div id="add_picture_error" class="room-file-error" role="alert" style="display: none;"></div>
                    </div>
                </div>

                <!-- Description -->
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                        Room Description & Overview
                    </label>
                    <textarea id="add_description" rows="2" class="form-control" placeholder="Enter suite highlights, views, bedding setup, and special amenities..." style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem; resize: vertical;"></textarea>
                </div>

                <!-- Category Filterable Facilities Catalog Section -->
                <div style="border-top: 1px solid #e2e8f0; padding-top: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                        <div>
                            <h5 style="margin: 0; font-size: 0.95rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                                <i class="fas fa-list-check text-primary"></i> Select Basic Facilities from Catalog
                            </h5>
                            <small style="color: #64748b; font-size: 0.775rem;">Filter by facility category (FACILITIES schema) and click items to attach to this unit.</small>
                        </div>
                        <span id="add-selected-count-badge" style="background:#eff6ff; color:#2563eb; font-weight: 600; font-size: 0.8rem; padding: 4px 10px; border-radius: 12px; border: 1px solid #bfdbfe;">
                            0 Facilities Attached
                        </span>
                    </div>

                    <!-- Category Filter Buttons -->
                    <div class="facility-filter-tabs" id="add-facility-filter-tabs">
                        <?php foreach ($categories as $catKey => $catLabel): ?>
                            <button type="button" 
                                    class="facility-cat-btn <?= ($catKey === 'all') ? 'active' : '' ?>" 
                                    data-category="<?= htmlspecialchars($catKey) ?>" 
                                    onclick="filterModalFacilityCategory('<?= htmlspecialchars($catKey) ?>', 'add', this)">
                                <?= htmlspecialchars($catLabel) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Dynamic Facility Cards Grid -->
                    <div class="admin-facilities-grid" id="add-facilities-grid">
                        <?php foreach ($allFacilities as $fac): 
                            $fid = $fac['facility_id'];
                            $fName = $fac['facility_name'];
                            $fCat = $fac['category'];
                            $fIcon = getAdminFacilityIcon($fCat, $fName);
                        ?>
                            <div class="facility-card-item" id="add-fac-card-<?= htmlspecialchars($fid) ?>" data-category="<?= htmlspecialchars($fCat) ?>" onclick="toggleFacilitySelection('<?= htmlspecialchars($fid, ENT_QUOTES) ?>', 'add')">
                                <input type="checkbox" id="add-fac-check-<?= $fid ?>" value="<?= $fid ?>" style="pointer-events: none;">
                                <i class="fas <?= $fIcon ?> fac-icon" style="color: #64748b; font-size: 1rem;"></i>
                                <div style="min-width: 0; flex: 1;">
                                    <div class="fac-name"><?= htmlspecialchars($fName) ?></div>
                                    <small class="fac-cat"><?= htmlspecialchars($fCat) ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Selected Facilities Preview Badges -->
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                        <span style="font-size: 0.75rem; font-weight: 600; color: #64748b; display: block; margin-bottom: 6px;">Active Selected Facilities:</span>
                        <div class="selected-facilities-preview" id="add-selected-preview">
                            <span style="color: #94a3b8; font-size: 0.8rem; font-style: italic;">No basic facilities selected yet. Click from catalog above.</span>
                        </div>
                    </div>
                </div>

            </div>

            <div class="modal_footer">
                <button type="button" class="btn" onclick="closeAdminModal('addRoomModalOverlay')" style="padding: 8px 18px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-weight: 600; cursor: pointer;">
                    Cancel
                </button>
                <button type="submit" id="addRoomSubmitBtn" class="btn btn-primary" style="padding: 8px 22px; border-radius: 8px; background: #2563eb; color: #fff; border: none; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fas fa-save"></i> Save Unit to Homestay Inventory
                </button>
            </div>
        </form>

    </div>
</div>

<!-- =========================================================================
     MODAL 2: EDIT ACCOMMODATION UNIT (Pre-filled with attached facilities)
     ========================================================================= -->
<div class="room_modal_overlay admin-room-modal" id="editRoomModalOverlay" onclick="closeAdminModalOnBackdrop(event, 'editRoomModalOverlay')">
    <div class="room_modal_card modal_lg" style="max-height: 90vh; display: flex; flex-direction: column;">
        
        <div class="modal_header" style="background-color: #0f172a; flex-shrink: 0;">
            <h4 style="margin: 0; font-size: 1.15rem; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-pen-to-square"></i> Edit Accommodation Unit Details
            </h4>
            <button type="button" class="modal_close_btn" onclick="closeAdminModal('editRoomModalOverlay')">&times;</button>
        </div>

        <form id="editRoomForm" onsubmit="submitEditRoom(event)" style="display: flex; flex-direction: column; overflow: hidden; flex: 1;">
            <input type="hidden" id="edit_room_id" value="">

            <div class="modal_body">
                
                <!-- Identification -->
                <div class="admin-modal-grid">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Unit Number / ID <span style="color: #ef4444;">*</span>
                        </label>
                        <input type="text" id="edit_room_name" class="form-control" required style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Accommodation Type <span style="color: #ef4444;">*</span>
                        </label>
                        <select id="edit_room_type" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="Single Deluxe">Single Deluxe</option>
                            <option value="Double Standard">Double Standard</option>
                            <option value="Family Suite">Family Suite</option>
                            <option value="Deluxe Studio Suite">Deluxe Studio Suite</option>
                            <option value="Twin Passenger Deluxe">Twin Passenger Deluxe</option>
                            <option value="Executive Penthouse Suite">Executive Penthouse Suite</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Guest Capacity <span style="color: #ef4444;">*</span>
                        </label>
                        <select id="edit_capacity" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="1">1 Guest</option>
                            <option value="2">2 Guests</option>
                            <option value="3">3 Guests</option>
                            <option value="4">4 Guests</option>
                            <option value="6">6 Guests</option>
                        </select>
                    </div>
                </div>

                <!-- Rates & Status -->
                <div class="admin-modal-grid">
                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Nightly Rate (RM) <span style="color: #ef4444;">*</span>
                        </label>
                        <div style="display: flex;">
                            <span style="background: #f1f5f9; border: 1px solid #cbd5e1; border-right: none; padding: 8px 12px; border-radius: 8px 0 0 8px; font-weight: 600; color: #475569; font-size: 0.875rem;">RM</span>
                            <input type="number" step="0.01" min="1" id="edit_price_per_night" class="form-control" required style="border-radius: 0 8px 8px 0; border: 1px solid #cbd5e1; padding: 8px 12px; width: 100%; font-size: 0.875rem;">
                        </div>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Availability Status <span style="color: #ef4444;">*</span>
                        </label>
                        <select id="edit_status" class="form-select" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            <option value="available">Available for Booking</option>
                            <option value="occupied">Occupied</option>
                            <option value="maintenance">Under Maintenance</option>
                        </select>
                    </div>

                    <div>
                        <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                            Update Photo (Optional)
                        </label>
                        <input type="file" id="edit_picture_file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" class="form-control" onchange="validateRoomPhotoInput('edit')" style="width: 100%; padding: 6px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.8rem;">
                        <div id="edit_picture_error" class="room-file-error" role="alert" style="display: none;"></div>
                    </div>
                </div>

                <!-- Description -->
                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.8rem; font-weight: 600; color: #334155; margin-bottom: 6px;">
                        Room Description
                    </label>
                    <textarea id="edit_description" rows="2" class="form-control" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem; resize: vertical;"></textarea>
                </div>

                <!-- Facilities Checklist -->
                <div style="border-top: 1px solid #e2e8f0; padding-top: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                        <div>
                            <h5 style="margin: 0; font-size: 0.95rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 6px;">
                                <i class="fas fa-list-check text-primary"></i> Attached Facilities
                            </h5>
                            <small style="color: #64748b; font-size: 0.775rem;">Check or uncheck facilities to update this room's amenities.</small>
                        </div>
                        <span id="edit-selected-count-badge" style="background:#eff6ff; color:#2563eb; font-weight: 600; font-size: 0.8rem; padding: 4px 10px; border-radius: 12px; border: 1px solid #bfdbfe;">
                            0 Facilities Attached
                        </span>
                    </div>

                    <!-- Category Filter Buttons -->
                    <div class="facility-filter-tabs" id="edit-facility-filter-tabs">
                        <?php foreach ($categories as $catKey => $catLabel): ?>
                            <button type="button" 
                                    class="facility-cat-btn <?= ($catKey === 'all') ? 'active' : '' ?>" 
                                    data-category="<?= htmlspecialchars($catKey) ?>" 
                                    onclick="filterModalFacilityCategory('<?= htmlspecialchars($catKey) ?>', 'edit', this)">
                                <?= htmlspecialchars($catLabel) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <!-- Facility Cards Grid -->
                    <div class="admin-facilities-grid" id="edit-facilities-grid">
                        <?php foreach ($allFacilities as $fac): 
                            $fid = $fac['facility_id'];
                            $fName = $fac['facility_name'];
                            $fCat = $fac['category'];
                            $fIcon = getAdminFacilityIcon($fCat, $fName);
                        ?>
                            <div class="facility-card-item" id="edit-fac-card-<?= htmlspecialchars($fid) ?>" data-category="<?= htmlspecialchars($fCat) ?>" onclick="toggleFacilitySelection('<?= htmlspecialchars($fid, ENT_QUOTES) ?>', 'edit')">
                                <input type="checkbox" id="edit-fac-check-<?= $fid ?>" value="<?= $fid ?>" style="pointer-events: none;">
                                <i class="fas <?= $fIcon ?> fac-icon" style="color: #64748b; font-size: 1rem;"></i>
                                <div style="min-width: 0; flex: 1;">
                                    <div class="fac-name"><?= htmlspecialchars($fName) ?></div>
                                    <small class="fac-cat"><?= htmlspecialchars($fCat) ?></small>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Selected Facilities Preview Badges -->
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px;">
                        <span style="font-size: 0.75rem; font-weight: 600; color: #64748b; display: block; margin-bottom: 6px;">Active Selected Facilities:</span>
                        <div class="selected-facilities-preview" id="edit-selected-preview">
                            <span style="color: #94a3b8; font-size: 0.8rem; font-style: italic;">No basic facilities selected yet. Click from catalog above.</span>
                        </div>
                    </div>
                </div>

            </div>

            <div class="modal_footer">
                <button type="button" class="btn" onclick="closeAdminModal('editRoomModalOverlay')" style="padding: 8px 18px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-weight: 600; cursor: pointer;">
                    Cancel
                </button>
                <button type="submit" id="editRoomSubmitBtn" class="btn btn-primary" style="padding: 8px 22px; border-radius: 8px; background: #0f172a; color: #fff; border: none; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                    <i class="fas fa-check"></i> Update Accommodation Unit
                </button>
            </div>
        </form>

    </div>
</div>

<!-- =========================================================================
     MODAL 3: DELETE CONFIRMATION DIALOG
     ========================================================================= -->
<div class="room_modal_overlay admin-room-modal" id="deleteRoomModalOverlay" onclick="closeAdminModalOnBackdrop(event, 'deleteRoomModalOverlay')">
    <div class="room_modal_card" style="max-width: 480px;">
        <div class="modal_header" style="background-color: #dc2626;">
            <h4 style="margin: 0; font-size: 1.1rem; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-triangle-exclamation"></i> Confirm Room Decommission
            </h4>
            <button type="button" class="modal_close_btn" onclick="closeAdminModal('deleteRoomModalOverlay')">&times;</button>
        </div>
        <div class="modal_body">
            <p style="color: #1e293b; font-size: 0.95rem; line-height: 1.5; margin-bottom: 12px;">
                Are you sure you want to remove <strong id="delete-room-name-display">this room</strong> (ID: <span id="delete-room-id-display"></span>) from active homestay inventory?
            </p>
            <div id="delete-warning-box" style="display: none; background: #fef2f2; border: 1px solid #fca5a5; border-radius: 8px; padding: 12px; margin-bottom: 12px; font-size: 0.85rem; color: #991b1b;">
                <i class="fas fa-exclamation-circle me-1"></i> <span id="delete-warning-text"></span>
            </div>
            <p style="color: #64748b; font-size: 0.8rem; margin: 0;">
                <i class="fas fa-info-circle me-1"></i> Removing a unit will detach all assigned facilities. Deletion is only allowed when there are no active or future reservations (all check-in and check-out dates must be in the past). If reservations exist, change the room status to Under Maintenance first.
            </p>
        </div>
        <div class="modal_footer">
            <button type="button" class="btn" onclick="closeAdminModal('deleteRoomModalOverlay')" style="padding: 8px 16px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-weight: 600; cursor: pointer;">
                Cancel
            </button>
            <button type="button" id="confirmDeleteBtn" onclick="executeDeleteRoom()" class="btn" style="padding: 8px 20px; border-radius: 8px; background: #dc2626; color: #fff; border: none; font-weight: 600; cursor: pointer;">
                <i class="fas fa-trash me-1"></i> Permanently Delete
            </button>
        </div>
    </div>
</div>

<!-- Toast Notifications Container -->
<div class="admin-toast-container" id="adminToastContainer"></div>

<!-- =========================================================================
     CLIENT-SIDE INTERACTIVE ENGINE (Async CRUD, Filters, Modals)
     ========================================================================= -->
<script>
    // Master facility catalog definitions from backend
    const AllFacilitiesCatalog = <?= json_encode($allFacilities) ?>;

    // State management for modal selections
    const AdminState = {
        addSelectedFacilities: [],
        editSelectedFacilities: [],
        pendingDeleteId: null,
        pendingDeleteName: null
    };

    // -------------------------------------------------------------------------
    // Toast Notification System
    // -------------------------------------------------------------------------
    function showAdminToast(message, type = 'success') {
        const container = document.getElementById('adminToastContainer');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `admin-toast toast-${type}`;
        
        let icon = 'fa-check-circle';
        if (type === 'warning') icon = 'fa-triangle-exclamation';
        if (type === 'danger') icon = 'fa-circle-xmark';

        toast.innerHTML = `<i class="fas ${icon}"></i> <span>${message}</span>`;
        container.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            toast.style.transition = 'all 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 3500);
    }

    // -------------------------------------------------------------------------
    // Modal Helpers
    // -------------------------------------------------------------------------
    function openAdminModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('is_active');
    }

    function closeAdminModal(id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('is_active');
    }

    function closeAdminModalOnBackdrop(event, id) {
        if (event.target.id === id) {
            closeAdminModal(id);
        }
    }

    // -------------------------------------------------------------------------
    // Table Live Search & Filter
    // -------------------------------------------------------------------------
    function handleSearchInput(input) {
        const clearBtn = document.getElementById('search-clear-btn');
        if (clearBtn) {
            clearBtn.style.display = input.value.trim().length > 0 ? 'block' : 'none';
        }
        filterInventoryTable();
    }

    function clearSearchInput() {
        const searchInput = document.getElementById('inventory-search-input');
        const clearBtn = document.getElementById('search-clear-btn');
        if (searchInput) searchInput.value = '';
        if (clearBtn) clearBtn.style.display = 'none';
        filterInventoryTable();
    }

    function filterInventoryTable() {
        const searchVal = document.getElementById('inventory-search-input').value.toLowerCase().trim();
        const statusVal = document.getElementById('filter-status-select').value;
        const typeVal = document.getElementById('filter-type-select').value.toLowerCase();

        const rows = document.querySelectorAll('#inventory-table-body tr:not(#empty-inventory-row)');
        let visibleCount = 0;
        const totalCount = rows.length;

        rows.forEach(row => {
            const rowText = row.innerText.toLowerCase();
            const rowStatus = row.getAttribute('data-status');
            const rowType = row.getAttribute('data-type');

            const matchesSearch = !searchVal || rowText.includes(searchVal);
            const matchesStatus = (statusVal === 'all') || (rowStatus === statusVal);
            const matchesType = (typeVal === 'all') || (rowType === typeVal);

            if (matchesSearch && matchesStatus && matchesType) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        // Update inventory count badge
        const countBadge = document.getElementById('inventory-count-display');
        if (countBadge) {
            if (visibleCount === totalCount) {
                countBadge.textContent = `${totalCount} Units`;
            } else {
                countBadge.textContent = `Showing ${visibleCount} of ${totalCount} Units`;
            }
        }
    }

    function resetFilters() {
        const searchInput = document.getElementById('inventory-search-input');
        const clearBtn = document.getElementById('search-clear-btn');
        if (searchInput) searchInput.value = '';
        if (clearBtn) clearBtn.style.display = 'none';

        document.getElementById('filter-status-select').value = 'all';
        document.getElementById('filter-type-select').value = 'all';
        filterInventoryTable();
    }

    // -------------------------------------------------------------------------
    // Facility Category Filtering (Inside Modals)
    // -------------------------------------------------------------------------
    function filterModalFacilityCategory(category, modalType, btn) {
        // Toggle active button
        const container = document.getElementById(`${modalType}-facility-filter-tabs`);
        if (container) {
            container.querySelectorAll('.facility-cat-btn').forEach(b => b.classList.remove('active'));
        }
        if (btn) btn.classList.add('active');

        // Filter cards in grid
        const grid = document.getElementById(`${modalType}-facilities-grid`);
        if (!grid) return;

        const cards = grid.querySelectorAll('.facility-card-item');
        cards.forEach(card => {
            const cardCat = card.getAttribute('data-category');
            if (category === 'all' || cardCat === category) {
                card.style.display = 'flex';
            } else {
                card.style.display = 'none';
            }
        });
    }

    // -------------------------------------------------------------------------
    // Facility Selection & Preview Badges
    // -------------------------------------------------------------------------
    function toggleFacilitySelection(facId, modalType) {
        facId = String(facId);
        const list = (modalType === 'add') ? AdminState.addSelectedFacilities : AdminState.editSelectedFacilities;
        const idx = list.indexOf(facId);

        if (idx > -1) {
            list.splice(idx, 1);
        } else {
            list.push(facId);
        }

        renderFacilityStates(modalType);
    }

    function renderFacilityStates(modalType) {
        const list = (modalType === 'add') ? AdminState.addSelectedFacilities : AdminState.editSelectedFacilities;
        const grid = document.getElementById(`${modalType}-facilities-grid`);
        const preview = document.getElementById(`${modalType}-selected-preview`);
        const countBadge = document.getElementById(`${modalType}-selected-count-badge`);

        // Update card visual states
        if (grid) {
            grid.querySelectorAll('.facility-card-item').forEach(card => {
                const check = card.querySelector('input[type="checkbox"]');
                const id = String(check ? check.value : '');
                const isSelected = list.includes(id);

                if (isSelected) {
                    card.classList.add('selected');
                    if (check) check.checked = true;
                } else {
                    card.classList.remove('selected');
                    if (check) check.checked = false;
                }
            });
        }

        // Update count badge
        if (countBadge) {
            countBadge.textContent = `${list.length} Facilities Attached`;
        }

        // Update preview badges
        if (preview) {
            preview.innerHTML = '';
            if (list.length === 0) {
                preview.innerHTML = `<span style="color: #94a3b8; font-size: 0.8rem; font-style: italic;">No basic facilities selected yet. Click from catalog above.</span>`;
            } else {
                list.forEach(id => {
                    const item = AllFacilitiesCatalog.find(f => String(f.facility_id) === String(id));
                    if (item) {
                        const tag = document.createElement('span');
                        tag.className = 'facility-pill-tag';
                        tag.style.cursor = 'pointer';
                        tag.title = 'Click to remove';
                        tag.innerHTML = `<i class="fas fa-check text-primary"></i> ${item.facility_name} <span style="margin-left:4px; opacity:0.6;">&times;</span>`;
                        tag.onclick = () => toggleFacilitySelection(id, modalType);
                        preview.appendChild(tag);
                    }
                });
            }
        }
    }

    // -------------------------------------------------------------------------
    // ROOM PHOTO UPLOAD VALIDATION
    // -------------------------------------------------------------------------
    const ALLOWED_ROOM_IMAGE_EXTS = ['jpg', 'jpeg', 'png', 'webp'];
    const ALLOWED_ROOM_IMAGE_MIMES = ['image/jpeg', 'image/png', 'image/webp'];
    const MAX_ROOM_IMAGE_BYTES = 5 * 1024 * 1024;

    function clearRoomPhotoValidation(modalType) {
        const input = document.getElementById(`${modalType}_picture_file`);
        const errBox = document.getElementById(`${modalType}_picture_error`);
        if (input) {
            input.setCustomValidity('');
            input.style.borderColor = '#cbd5e1';
            input.style.backgroundColor = '';
        }
        if (errBox) {
            errBox.style.display = 'none';
            errBox.innerHTML = '';
        }
    }

    function resetRoomPhotoInput(modalType) {
        const input = document.getElementById(`${modalType}_picture_file`);
        if (input) input.value = '';
        clearRoomPhotoValidation(modalType);
    }

    function validateRoomPhotoInput(modalType, showToastOnError = true) {
        const input = document.getElementById(`${modalType}_picture_file`);
        const errBox = document.getElementById(`${modalType}_picture_error`);
        if (!input || !input.files || input.files.length === 0) {
            clearRoomPhotoValidation(modalType);
            return true;
        }

        const file = input.files[0];
        const fileName = file.name || '';
        const ext = fileName.includes('.') ? fileName.split('.').pop().toLowerCase() : '';
        const mime = (file.type || '').toLowerCase();

        let errorMessage = '';
        if (!ALLOWED_ROOM_IMAGE_EXTS.includes(ext) || (mime && !ALLOWED_ROOM_IMAGE_MIMES.includes(mime))) {
            errorMessage = 'Invalid file format. Only JPG, JPEG, PNG, or WEBP image files are allowed.';
        } else if (file.size <= 0 || file.size > MAX_ROOM_IMAGE_BYTES) {
            errorMessage = 'Image file must be non-empty and 5 MB or smaller.';
        }

        if (errorMessage) {
            input.setCustomValidity(errorMessage);
            input.style.borderColor = '#dc2626';
            input.style.backgroundColor = '#fef2f2';
            if (errBox) {
                errBox.innerHTML = `<span><i class="fas fa-circle-exclamation"></i> ${errorMessage}</span>`
                    + `<button type="button" class="room-file-clear-btn" onclick="resetRoomPhotoInput('${modalType}')">Clear file</button>`;
                errBox.style.display = 'flex';
            }
            if (showToastOnError) {
                showAdminToast(errorMessage, 'danger');
            }
            return false;
        }

        clearRoomPhotoValidation(modalType);
        return true;
    }

    // -------------------------------------------------------------------------
    // ADD ROOM WORKFLOW
    // -------------------------------------------------------------------------
    function openAddRoomModal() {
        // Reset form
        document.getElementById('addRoomForm').reset();
        resetRoomPhotoInput('add');
        AdminState.addSelectedFacilities = ['F001', 'F002', 'F004']; // Default smart selections: AC, Wi-Fi, Bathroom
        renderFacilityStates('add');
        filterModalFacilityCategory('all', 'add', document.querySelector('#add-facility-filter-tabs .facility-cat-btn'));
        openAdminModal('addRoomModalOverlay');
    }

    async function submitAddRoom(e) {
        e.preventDefault();
        if (!validateRoomPhotoInput('add')) {
            document.getElementById('add_picture_file')?.focus();
            return;
        }

        const submitBtn = document.getElementById('addRoomSubmitBtn');
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Saving...`;

        const roomName = document.getElementById('add_room_name').value.trim();
        const roomType = document.getElementById('add_room_type').value;
        const capacity = document.getElementById('add_capacity').value;
        const price = document.getElementById('add_price_per_night').value;
        const status = document.getElementById('add_status').value;
        const description = document.getElementById('add_description').value.trim();
        const fileInput = document.getElementById('add_picture_file');

        const formData = new FormData();
        formData.append('action', 'create');
        formData.append('room_name', roomName);
        formData.append('room_type', roomType);
        formData.append('capacity', capacity);
        formData.append('price_per_night', price);
        formData.append('status', status);
        formData.append('description', description);
        formData.append('facility_ids', AdminState.addSelectedFacilities.join(','));

        if (fileInput.files.length > 0) {
            formData.append('picture', fileInput.files[0]);
        }

        try {
            const resp = await fetch('/Mini_Project/Homestay/public/api/rooms.php', {
                method: 'POST',
                body: formData
            });

            const data = await resp.json();
            if (resp.ok && data.status === 'success') {
                showAdminToast(data.message, 'success');
                closeAdminModal('addRoomModalOverlay');
                setTimeout(() => window.location.reload(), 800);
            } else {
                showAdminToast(data.message || 'Failed to create room unit', 'danger');
            }
        } catch (err) {
            showAdminToast('Network error while saving accommodation unit', 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<i class="fas fa-save"></i> Save Unit to Homestay Inventory`;
        }
    }

    // -------------------------------------------------------------------------
    // EDIT ROOM WORKFLOW
    // -------------------------------------------------------------------------
    function openEditRoomModal(roomData) {
        resetRoomPhotoInput('edit');
        document.getElementById('edit_room_id').value = roomData.room_id;
        document.getElementById('edit_room_name').value = roomData.room_name;
        document.getElementById('edit_room_type').value = roomData.room_type;
        document.getElementById('edit_capacity').value = roomData.capacity;
        document.getElementById('edit_price_per_night').value = parseFloat(roomData.price_per_night).toFixed(2);
        document.getElementById('edit_status').value = roomData.status;
        document.getElementById('edit_description').value = roomData.description || '';

        // Preload selected facilities
        AdminState.editSelectedFacilities = Array.isArray(roomData.facility_ids) 
            ? roomData.facility_ids.map(String) 
            : [];

        renderFacilityStates('edit');
        filterModalFacilityCategory('all', 'edit', document.querySelector('#edit-facility-filter-tabs .facility-cat-btn'));
        openAdminModal('editRoomModalOverlay');
    }

    async function submitEditRoom(e) {
        e.preventDefault();
        if (!validateRoomPhotoInput('edit')) {
            document.getElementById('edit_picture_file')?.focus();
            return;
        }

        const submitBtn = document.getElementById('editRoomSubmitBtn');
        submitBtn.disabled = true;
        submitBtn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Updating...`;

        const roomId = document.getElementById('edit_room_id').value;
        const roomName = document.getElementById('edit_room_name').value.trim();
        const roomType = document.getElementById('edit_room_type').value;
        const capacity = document.getElementById('edit_capacity').value;
        const price = document.getElementById('edit_price_per_night').value;
        const status = document.getElementById('edit_status').value;
        const description = document.getElementById('edit_description').value.trim();
        const fileInput = document.getElementById('edit_picture_file');

        const formData = new FormData();
        formData.append('action', 'update');
        formData.append('room_id', roomId);
        formData.append('room_name', roomName);
        formData.append('room_type', roomType);
        formData.append('capacity', capacity);
        formData.append('price_per_night', price);
        formData.append('status', status);
        formData.append('description', description);
        formData.append('facility_ids', AdminState.editSelectedFacilities.join(','));

        if (fileInput.files.length > 0) {
            formData.append('picture', fileInput.files[0]);
        }

        try {
            const resp = await fetch('/Mini_Project/Homestay/public/api/rooms.php', {
                method: 'POST',
                body: formData
            });

            const data = await resp.json();
            if (resp.ok && data.status === 'success') {
                showAdminToast(data.message, 'success');
                closeAdminModal('editRoomModalOverlay');
                setTimeout(() => window.location.reload(), 800);
            } else {
                showAdminToast(data.message || 'Failed to update accommodation unit', 'danger');
            }
        } catch (err) {
            showAdminToast('Network error while updating accommodation unit', 'danger');
        } finally {
            submitBtn.disabled = false;
            submitBtn.innerHTML = `<i class="fas fa-check"></i> Update Accommodation Unit`;
        }
    }

    // -------------------------------------------------------------------------
    // QUICK TOGGLE MAINTENANCE / RESUME WORKFLOW
    // -------------------------------------------------------------------------
    async function toggleRoomStatus(roomId) {
        const btn = document.getElementById(`btn-toggle-${roomId}`);
        const originalHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i>`;
        }

        try {
            const resp = await fetch('/Mini_Project/Homestay/public/api/rooms.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'toggle_status', room_id: roomId })
            });

            const result = await resp.json();
            if (resp.ok && result.status === 'success') {
                showAdminToast(result.message, 'success');
                
                // Update row status badge and button dynamically
                const updatedStatus = result.data.status;
                const statusCell = document.getElementById(`status-cell-${roomId}`);
                const row = document.getElementById(`room-row-${roomId}`);
                
                if (row) row.setAttribute('data-status', updatedStatus);

                if (statusCell) {
                    if (updatedStatus === 'maintenance') {
                        statusCell.innerHTML = `<span class="badge badge-maintenance">${<?= json_encode(SchemaHelper::renderMaintenanceIcon(16)) ?>} Under Maintenance</span>`;
                        if (btn) {
                            btn.className = 'btn btn-outline-success btn-toggle-status';
                            btn.innerHTML = `<i class="fas fa-play"></i> Resume`;
                            btn.title = 'Resume booking for this unit';
                        }
                    } else {
                        statusCell.innerHTML = `<span class="badge badge-available"><i class="fas fa-check-circle"></i> Available</span>`;
                        if (btn) {
                            btn.className = 'btn btn-outline-danger btn-toggle-status';
                            btn.innerHTML = `<i class="fas fa-ban"></i> Stop (Maint.)`;
                            btn.title = 'Mark unit as under maintenance';
                        }
                    }
                }
                
                // Refresh KPI statistics
                refreshStatsRibbon();
            } else {
                showAdminToast(result.message || 'Failed to update status', 'danger');
                if (btn) btn.innerHTML = originalHtml;
            }
        } catch (err) {
            showAdminToast('Network error while toggling room status', 'danger');
            if (btn) btn.innerHTML = originalHtml;
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    async function refreshStatsRibbon() {
        try {
            const resp = await fetch('/Mini_Project/Homestay/public/api/rooms.php?action=stats');
            const data = await resp.json();
            if (data.status === 'success') {
                const s = data.data;
                const totalEl = document.getElementById('stat-total-val');
                const occEl = document.getElementById('stat-occ-badge');
                const availEl = document.getElementById('stat-available-val');
                const occValEl = document.getElementById('stat-occupied-val');
                const maintEl = document.getElementById('stat-maintenance-val');

                if (totalEl) totalEl.childNodes[0].textContent = `${s.total} Rooms `;
                if (occEl) occEl.textContent = `${s.occupancy_rate}% Occ.`;
                if (availEl) availEl.textContent = `${s.available} Units`;
                if (occValEl) occValEl.textContent = `${s.occupied} Occupied`;
                if (maintEl) maintEl.textContent = `${s.maintenance} Stopped`;
            }
        } catch (e) {}
    }

    // -------------------------------------------------------------------------
    // DELETE ROOM WORKFLOW
    // -------------------------------------------------------------------------
    function resetDeleteRoomModalButton() {
        const btn = document.getElementById('confirmDeleteBtn');
        if (!btn) return;
        btn.disabled = false;
        btn.innerHTML = `<i class="fas fa-trash me-1"></i> Permanently Delete`;
    }

    function confirmDeleteRoom(roomId, roomName) {
        AdminState.pendingDeleteId = roomId;
        AdminState.pendingDeleteName = roomName;

        document.getElementById('delete-room-id-display').textContent = roomId;
        document.getElementById('delete-room-name-display').textContent = roomName;
        document.getElementById('delete-warning-text').textContent = '';
        document.getElementById('delete-warning-box').style.display = 'none';
        resetDeleteRoomModalButton();

        openAdminModal('deleteRoomModalOverlay');
    }

    async function executeDeleteRoom() {
        const roomId = AdminState.pendingDeleteId;
        if (!roomId) return;

        const btn = document.getElementById('confirmDeleteBtn');
        btn.disabled = true;
        btn.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Deleting...`;

        try {
            const resp = await fetch('/Mini_Project/Homestay/public/api/rooms.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'delete', room_id: roomId })
            });

            const data = await resp.json();
            if (resp.ok && data.status === 'success') {
                AdminState.pendingDeleteId = null;
                AdminState.pendingDeleteName = null;
                showAdminToast(data.message, 'warning');
                closeAdminModal('deleteRoomModalOverlay');

                // Remove row from table
                const row = document.getElementById(`room-row-${roomId}`);
                if (row) {
                    row.style.transition = 'all 0.3s ease';
                    row.style.opacity = '0';
                    row.style.transform = 'scale(0.95)';
                    setTimeout(() => {
                        row.remove();
                        const tbody = document.getElementById('inventory-table-body');
                        if (tbody && tbody.querySelectorAll('tr').length === 0) {
                            tbody.innerHTML = `
                                <tr id="empty-inventory-row">
                                    <td colspan="7" style="text-align:center; padding: 40px; color:#64748b;">
                                        <i class="fas fa-inbox fa-3x" style="display:block; margin-bottom:12px; opacity:0.4;"></i>
                                        No accommodation units found in inventory.
                                    </td>
                                </tr>
                            `;
                        }
                        filterInventoryTable();
                        refreshStatsRibbon();
                    }, 300);
                } else {
                    refreshStatsRibbon();
                }
            } else if (resp.status === 409) {
                // Conflict warning: active or future reservation exists (no force delete)
                const warnBox = document.getElementById('delete-warning-box');
                const warnText = document.getElementById('delete-warning-text');
                warnText.textContent = data.message || 'Cannot delete room while active or future reservations exist. Please change the room status to Under Maintenance first.';
                warnBox.style.display = 'block';
                showAdminToast(warnText.textContent, 'warning');
            } else {
                showAdminToast(data.message || 'Failed to delete room', 'danger');
            }
        } catch (err) {
            showAdminToast('Network error while deleting room unit', 'danger');
        } finally {
            resetDeleteRoomModalButton();
        }
    }
</script>

<?php
    include(__DIR__ . "/layouts/footer.php");
?>
