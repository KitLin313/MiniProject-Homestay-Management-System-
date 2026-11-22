<?php
    $currentPage = "home";

    // Ensure database connection
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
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
                    <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn_hero_primary">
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

                        $localImg = "/Mini_Project/Homestay/public/assest/images/rooms/room_" . $rId . ".jpg";
                        $fallbackImg = $fallbackMap[$room->getRoomType()] ?? "https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80";
                        $facilities = $room->getFacilities();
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
                                    <a 
                                        href="/Mini_Project/Homestay/public/index.php?page=rooms&type=<?= urlencode($room->getRoomType()) ?>" 
                                        class="btn_details" 
                                        style="text-decoration: none; justify-content: center;"
                                    >
                                        <i class="fas fa-circle-info"></i> Details
                                    </a>

                                    <?php if ($isAvailable): ?>
                                        <button 
                                            type="button" 
                                            class="btn_reserve" 
                                            style="justify-content: center; cursor: pointer;"
                                            onclick="handleHomeBookNow('<?= $rId ?>', '<?= $defaultCheckIn ?>', '<?= $defaultCheckOut ?>', 3)"
                                        >
                                            <i class="fas fa-bolt"></i> Book Now
                                        </button>
                                    <?php elseif ($statusClass === 'maintenance'): ?>
                                        <button type="button" class="btn_maintenance_disabled" disabled>
                                            <i class="fas fa-screwdriver-wrench"></i> Maintenance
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
                <div>
                    <h3 class="portal_banner_title">Already Have a Reservation?</h3>
                    <p class="portal_banner_lead">
                        Access your self-check-in door PIN codes, high-speed Wi-Fi network credentials, review active stays, or submit room maintenance requests instantly in the Resident Guest Portal.
                    </p>
                </div>
                <a href="/Mini_Project/Homestay/public/resident.php" class="btn_portal_cta">
                    <i class="fas fa-user-gear"></i> Access Guest Portal
                </a>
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

<script>
    function handleHomeBookNow(roomId, checkIn, checkOut, nights) {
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
