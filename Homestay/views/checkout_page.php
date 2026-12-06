<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");
require_once(__DIR__ . "/../app/helper/MailerHelper.php");

$repo = new ReservationRepository($conn);
$userId = SchemaHelper::normalizeUserId($_SESSION['user_id'] ?? 'U004', 'U004');
$custId = $repo->getCustIdByUserId($userId);
$customer = $repo->getCustomerDetails($custId);

// Handle direct POST booking submission
$bookingResult = null;
$emailStatus = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_booking') {
    $postRooms = $_POST['room_ids'] ?? [$_POST['room_id'] ?? 'R102'];
    if (is_string($postRooms)) {
        $postRooms = explode(',', $postRooms);
    }
    $postCheckIn = $_POST['check_in_date'] ?? date('Y-m-d');
    $postDuration = max(1, (int)($_POST['duration_nights'] ?? 3));
    $postMethod = SchemaHelper::normalizePaymentMethod($_POST['payment_method'] ?? 'Card');
    $postSubtotal = (float)($_POST['subtotal'] ?? 0);
    $postTaxes = (float)($_POST['taxes'] ?? 0);
    $postGrandTotal = (float)($_POST['grand_total'] ?? 0);

    $bookingResult = $repo->createReservation(
        $custId,
        $postRooms,
        $postCheckIn,
        $postDuration,
        $postMethod,
        $postSubtotal,
        $postTaxes,
        $postGrandTotal
    );

    if (!empty($bookingResult['success'])) {
        $emailStatus = MailerHelper::sendReservationConfirmation(
            $customer['name'] ?? ($_SESSION['name'] ?? 'Guest'),
            $customer['email'] ?? ($_SESSION['email'] ?? ''),
            $bookingResult
        );
    }
}

// Determine selected rooms for checkout display
$selectedRoomIds = [];
if (!empty($_GET['rooms'])) {
    $selectedRoomIds = explode(',', $_GET['rooms']);
} elseif (!empty($_GET['room_id'])) {
    $selectedRoomIds = [$_GET['room_id']];
} elseif (!empty($_POST['room_ids'])) {
    $selectedRoomIds = is_array($_POST['room_ids']) ? $_POST['room_ids'] : explode(',', $_POST['room_ids']);
}

$selectedRoomIds = array_values(array_filter(array_map('trim', array_map('strval', $selectedRoomIds)), function ($v) {
    return $v !== '';
}));

// If no room specified, pick an available room or fallback to R102
if (empty($selectedRoomIds)) {
    $avail = $repo->getAvailableRooms();
    if (!empty($avail)) {
        $selectedRoomIds = [trim((string)$avail[0]['room_id'])];
    } else {
        $selectedRoomIds = ['R102'];
    }
}

// Fetch room details
$selectedRooms = [];
$subtotal = 0.0;
$durationNights = max(1, (int)($_GET['nights'] ?? ($_GET['duration'] ?? 3)));
$checkInDate = $_GET['check_in'] ?? ($_GET['checkin'] ?? date('Y-m-d', strtotime('+1 day')));
$checkInTimestamp = strtotime($checkInDate);
if (!$checkInTimestamp) {
    $checkInDate = date('Y-m-d', strtotime('+1 day'));
    $checkInTimestamp = strtotime($checkInDate);
}

if (!empty($_GET['checkout']) || !empty($_GET['check_out'])) {
    $rawOut = $_GET['checkout'] ?? $_GET['check_out'];
    $outTimestamp = strtotime($rawOut);
    if ($outTimestamp && $outTimestamp > $checkInTimestamp) {
        $checkOutDate = date('Y-m-d', $outTimestamp);
        $durationNights = max(1, (int)round(($outTimestamp - $checkInTimestamp) / (60 * 60 * 24)));
    } else {
        $checkOutDate = date('Y-m-d', strtotime("+{$durationNights} days", $checkInTimestamp));
    }
} else {
    $checkOutDate = date('Y-m-d', strtotime("+{$durationNights} days", $checkInTimestamp));
}

foreach ($selectedRoomIds as $rid) {
    $r = $repo->getRoomById($rid);
    if ($r) {
        $selectedRooms[] = $r;
        $subtotal += ((float)$r['price_per_night'] * $durationNights);
    }
}

// If selectedRooms is empty, fallback room
if (empty($selectedRooms)) {
    $selectedRooms[] = [
        'room_id' => 'R102',
        'room_name' => 'Unit A-102 (Quiet Wing)',
        'room_type' => 'Single Deluxe',
        'price_per_night' => 85.00,
        'capacity' => 1,
        'picture_support' => 'assets/images/rooms/room_102.jpg'
    ];
    $subtotal = 85.00 * $durationNights;
}

$serviceTax = round($subtotal * 0.06, 2);
$grandTotal = round($subtotal + $serviceTax, 2);

$guestName = $customer['name'] ?? ($_SESSION['name'] ?? 'Alex Tan Wei Sheng');
$guestEmail = $customer['email'] ?? ($_SESSION['email'] ?? 'alex.tan@gmail.com');
$guestPhone = $customer['phone_num'] ?? '+60 12-987 6543';
$guestAddress = $customer['address'] ?? '12 Jalan Universiti 3, Taman Mewah, 43000 Kajang, Selangor';

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>

<div class="checkout-header">
    <div class="checkout-header-inner">
        <div>
            <div style="font-size: 0.82rem; color: #64748b; margin-bottom: 4px;">
                <a href="/Mini_Project/Homestay/public/index.php" style="color: #64748b; text-decoration: none;">Home</a> 
                &rsaquo; 
                <a href="/Mini_Project/Homestay/public/index.php?page=rooms" style="color: #64748b; text-decoration: none;">Suites & Rates</a> 
                &rsaquo; 
                <span style="color: #0f172a; font-weight: 600;">Direct Checkout</span>
            </div>
            <h1 class="checkout-title">Reservation Checkout & Payment</h1>
            <p class="checkout-subtitle">
                <i class="fas fa-shield-halved" style="color: #16a34a;"></i> 
                256-Bit Encrypted Payment Gateway &bull; Complete payment to finalize and confirm your room placement.
            </p>
        </div>
        <div>
            <?php if (!empty($bookingResult) && $bookingResult['success']): ?>
                <span class="status-badge-confirmed">
                    <i class="fas fa-circle-check"></i> Status: Payment Confirmed
                </span>
            <?php else: ?>
                <span class="status-badge-pending">
                    <i class="fas fa-clock" style="color: #d97706;"></i> Status: Pending Payment Clearance
                </span>
            <?php endif; ?>
        </div>
    </div>
</div>

<main class="checkout-page-container">
    <?php if (!empty($bookingResult) && !$bookingResult['success']): ?>
        <div style="background-color: #fef2f2; border: 1.5px solid #f87171; border-radius: 8px; padding: 14px 18px; margin-bottom: 24px; color: #991b1b; display: flex; align-items: center; gap: 14px; box-shadow: 0 2px 4px rgba(239,68,68,0.1);">
            <i class="fas fa-triangle-exclamation" style="font-size: 1.5rem; color: #dc2626;"></i>
            <div>
                <strong style="font-size: 0.95rem; display: block;">Booking Collision / Availability Error</strong>
                <p style="margin: 4px 0 0 0; font-size: 0.88rem; color: #7f1d1d;"><?= htmlspecialchars($bookingResult['message']) ?></p>
            </div>
        </div>
    <?php endif; ?>

    <div class="checkout-grid">

        <!-- Left Column: Passenger Info & Payment Options -->
        <div class="checkout-main-col">
            <div class="custom-card">
                
                <!-- Section 1: Passenger / Guest Details -->
                <h2 class="card-title-section">
                    <i class="fas fa-id-card" style="color: #4f46e5;"></i>
                    1. Passenger / Guest Details
                </h2>
                
                <div class="guest-details-box">
                    <div>
                        <span class="guest-info-label">Passenger Full Name:</span>
                        <span class="guest-info-val" id="disp-guest-name"><?= htmlspecialchars($guestName) ?></span>
                    </div>
                    <div>
                        <span class="guest-info-label">IC / Passport Number:</span>
                        <span class="guest-info-val"><?= htmlspecialchars(!empty($customer['ic_passport']) ? $customer['ic_passport'] : 'Not provided') ?></span>
                    </div>
                    <div>
                        <span class="guest-info-label">Contact Phone:</span>
                        <span class="guest-info-val" id="disp-guest-phone"><?= htmlspecialchars($guestPhone) ?></span>
                    </div>
                    <div>
                        <span class="guest-info-label">Email Confirmation:</span>
                        <span class="guest-info-val" id="disp-guest-email"><?= htmlspecialchars($guestEmail) ?></span>
                    </div>
                </div>

                <!-- Section 2: Payment Method Selection -->
                <h2 class="card-title-section">
                    <i class="fas fa-credit-card" style="color: #4f46e5;"></i>
                    2. Select Payment Method
                </h2>

                <div class="payment-methods-selector">
                    <div class="payment-method-card active" id="btn-method-card" onclick="selectPaymentMethod('card')">
                        <div class="payment-method-icon">
                            <i class="fas fa-credit-card"></i>
                        </div>
                        <div>
                            <div class="payment-method-name">Credit / Debit Card</div>
                            <div class="payment-method-desc">Visa, Mastercard, MyDebit</div>
                        </div>
                    </div>

                    <div class="payment-method-card" id="btn-method-qr" onclick="selectPaymentMethod('qr')">
                        <div class="payment-method-icon" style="color: #dc2626;">
                            <i class="fas fa-qrcode"></i>
                        </div>
                        <div>
                            <div class="payment-method-name">DuitNow QR / Instant</div>
                            <div class="payment-method-desc">All Malaysian Banks & e-Wallets</div>
                        </div>
                    </div>
                </div>

                <!-- Payment Form -->
                <form id="checkoutPaymentForm" method="POST" action="/Mini_Project/Homestay/public/checkout.php">
                    <input type="hidden" name="action" value="confirm_booking">
                    <input type="hidden" name="from_cart" value="<?= (!empty($_GET['multi']) && $_GET['multi'] === 'true') || !empty($_POST['from_cart']) ? '1' : '0' ?>">
                    <input type="hidden" name="cust_id" value="<?= htmlspecialchars($custId) ?>">
                    <input type="hidden" name="room_ids" value="<?= htmlspecialchars(implode(',', $selectedRoomIds)) ?>">
                    <input type="hidden" name="check_in_date" value="<?= htmlspecialchars($checkInDate) ?>">
                    <input type="hidden" name="duration_nights" value="<?= htmlspecialchars($durationNights) ?>">
                    <input type="hidden" name="payment_method" id="input_payment_method" value="Card">
                    <input type="hidden" name="subtotal" value="<?= htmlspecialchars($subtotal) ?>">
                    <input type="hidden" name="taxes" value="<?= htmlspecialchars($serviceTax) ?>">
                    <input type="hidden" name="grand_total" value="<?= htmlspecialchars($grandTotal) ?>">

                    <!-- Panel A: Credit / Debit Card -->
                    <div id="panel-card-payment">
                        <div class="accepted-cards-strip" aria-label="Accepted payment cards">
                            <span class="accepted-cards-label">Supported Card Type:</span>
                            <div class="accepted-cards-logos">
                                <span class="accepted-card-logo" title="Visa">
                                    <svg viewBox="0 0 42 24" width="42" height="24" aria-hidden="true">
                                        <rect width="42" height="24" rx="3" fill="#ffffff" stroke="#e2e8f0"/>
                                        <text x="21" y="15.5" text-anchor="middle" fill="#1A1F71" font-family="Arial, sans-serif" font-size="10" font-weight="900" font-style="italic" letter-spacing="0.4">VISA</text>
                                    </svg>
                                </span>
                                <span class="accepted-card-logo" title="MasterCard">
                                    <svg viewBox="0 0 38 24" width="38" height="24" aria-hidden="true">
                                        <rect width="38" height="24" rx="3" fill="#ffffff" stroke="#e2e8f0"/>
                                        <circle cx="14.5" cy="12" r="7" fill="#EB001B"/>
                                        <circle cx="23.5" cy="12" r="7" fill="#F79E1B" fill-opacity="0.9"/>
                                    </svg>
                                </span>
                                <span class="accepted-card-logo" title="MyDebit">
                                    <svg viewBox="0 0 56 24" width="56" height="24" aria-hidden="true">
                                        <rect width="56" height="24" rx="3" fill="#ffffff" stroke="#e2e8f0"/>
                                        <rect x="3" y="4" width="4" height="16" rx="1" fill="#00529B"/>
                                        <rect x="7" y="4" width="2.5" height="16" fill="#ED1C24"/>
                                        <text x="32" y="15" text-anchor="middle" fill="#003876" font-family="Arial, sans-serif" font-size="8.5" font-weight="800" letter-spacing="0.2">MyDebit</text>
                                    </svg>
                                </span>
                            </div>
                        </div>

                        <div class="form-group-custom">
                            <label class="form-label-custom">Cardholder Full Name</label>
                            <input type="text" class="form-control-custom" id="input_cardholder" value="<?= htmlspecialchars($guestName) ?>" required>
                        </div>

                        <div class="form-group-custom">
                            <label class="form-label-custom">Card Number</label>
                            <input type="text" class="form-control-custom" id="input_cardnumber" placeholder="4532 8901 2345 8821" maxlength="19" value="4532 8901 2345 8821" required>
                        </div>

                        <div class="form-row-2">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Expiration Date (MM/YY)</label>
                                <input type="text" class="form-control-custom" id="input_cardexpiry" placeholder="12/28" maxlength="5" value="12/28" required>
                            </div>
                            <div class="form-group-custom">
                                <label class="form-label-custom">Security Code (CVV)</label>
                                <input type="password" class="form-control-custom" id="input_cardcvv" placeholder="CVC" maxlength="4" value="882" required>
                            </div>
                        </div>
                    </div>

                    <!-- Panel B: DuitNow QR -->
                    <div id="panel-qr-payment" style="display: none;">
                        <div class="qr-payment-panel">
                            <div class="qr-header-row">
                                <span style="font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                                    <i class="fas fa-qrcode" style="color: #dc2626;"></i> Scan to Pay with DuitNow
                                </span>
                                <div class="qr-timer-pill">
                                    <i class="fas fa-clock"></i> <span id="checkout-qr-timer">14:59</span>
                                </div>
                            </div>
                            <div class="qr-content-row">
                                <div class="qr-card-container">
                                    <svg viewBox="0 0 100 100" width="130" height="130" style="margin: 0 auto; display: block;">
                                        <!-- Simulated DuitNow QR Code Graphic -->
                                        <rect width="100" height="100" fill="#ffffff" rx="6"/>
                                        <rect x="10" y="10" width="24" height="24" fill="#ed1c24"/>
                                        <rect x="14" y="14" width="16" height="16" fill="#ffffff"/>
                                        <rect x="18" y="18" width="8" height="8" fill="#ed1c24"/>
                                        <rect x="66" y="10" width="24" height="24" fill="#ed1c24"/>
                                        <rect x="70" y="14" width="16" height="16" fill="#ffffff"/>
                                        <rect x="74" y="18" width="8" height="8" fill="#ed1c24"/>
                                        <rect x="10" y="66" width="24" height="24" fill="#ed1c24"/>
                                        <rect x="14" y="70" width="16" height="16" fill="#ffffff"/>
                                        <rect x="18" y="74" width="8" height="8" fill="#ed1c24"/>
                                        <circle cx="50" cy="50" r="12" fill="#ed1c24"/>
                                        <circle cx="50" cy="50" r="7" fill="#ffffff"/>
                                        <rect x="42" y="16" width="6" height="6" fill="#1e293b"/>
                                        <rect x="52" y="16" width="6" height="6" fill="#1e293b"/>
                                        <rect x="42" y="78" width="6" height="6" fill="#1e293b"/>
                                        <rect x="52" y="78" width="6" height="6" fill="#1e293b"/>
                                        <rect x="70" y="44" width="8" height="8" fill="#1e293b"/>
                                        <rect x="78" y="54" width="8" height="8" fill="#1e293b"/>
                                        <rect x="20" y="44" width="8" height="8" fill="#1e293b"/>
                                    </svg>
                                    <small style="color: #64748b; font-size: 0.72rem; display: block; margin-top: 6px;">Ref: GHS-2026-PAY</small>
                                </div>
                                <div class="qr-details-col">
                                    <div class="qr-detail-item"><strong>Recipient:</strong> Golden Homestay Management Sdn Bhd</div>
                                    <div class="qr-detail-item"><strong>Bank:</strong> Maybank Islamic Berhad</div>
                                    <div class="qr-detail-item"><strong>Account:</strong> 5140 1209 8831</div>
                                    <div class="qr-detail-item">
                                        <strong>Amount Due:</strong> 
                                        <span style="color: #4f46e5; font-size: 1.1rem; font-weight: 800;">RM <?= number_format($grandTotal, 2) ?></span>
                                    </div>
                                    <p style="font-size: 0.75rem; color: #64748b; margin-top: 6px;">
                                        Open any Malaysian Mobile Banking app (Maybank, CIMB, Touch 'n Go eWallet, GrabPay, etc.) and scan to transfer.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Check-Out Key Return Reminder -->
                    <div id="checkout-key-return-reminder" style="background-color: #fffbeb; border: 1px solid #fde68a; border-radius: 10px; padding: 12px 14px; margin-bottom: 16px; font-size: 0.84rem; color: #92400e; display: flex; align-items: flex-start; gap: 10px; line-height: 1.45;">
                        <i class="fas fa-key" style="color: #d97706; margin-top: 2px;"></i>
                        <div>
                            <strong>Key Return Reminder:</strong> Please remember to return your room key by <strong>1:00 PM</strong> on your check-out date (<strong id="checkout-key-return-date"><?= date('d M Y', strtotime($checkOutDate)) ?></strong>).
                        </div>
                    </div>

                    <!-- Confirm & Pay Button -->
                    <button type="submit" id="btnConfirmPay" class="btn-primary-checkout">
                        <i class="fas fa-lock"></i>
                        <span>Pay RM <?= number_format($grandTotal, 2) ?> & Confirm <?= count($selectedRooms) > 1 ? count($selectedRooms) . ' Suites' : 'Reservation' ?></span>
                    </button>
                </form>

            </div>
        </div>

        <!-- Right Column: Order Summary Card -->
        <div class="checkout-summary-col">
            <div class="custom-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <h2 class="card-title-section" style="margin-bottom: 0;">
                        <i class="fas fa-receipt" style="color: #4f46e5;"></i>
                        3. Booking Summary
                    </h2>
                    <span style="background-color: #e0e7ff; color: #4338ca; font-size: 0.75rem; font-weight: 700; padding: 4px 10px; border-radius: 9999px;">
                        <?= count($selectedRooms) ?> Suite<?= count($selectedRooms) > 1 ? 's' : '' ?>
                    </span>
                </div>

                <div style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; font-size: 0.82rem; margin-bottom: 16px;">
                    <span style="color: #64748b;">Booking Reference:</span>
                    <strong style="color: #4f46e5; margin-left: 4px;">GHS-2026-HOLD</strong>
                </div>

                <!-- Stay Schedule & Duration Modifier -->
                <div class="checkout-dates-modifier" style="background:#f1f5f9; border:1px solid #cbd5e1; border-radius:8px; padding:12px; margin-bottom:16px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                        <span style="font-weight:700; font-size:0.8rem; color:#1e293b;"><i class="fas fa-calendar-alt" style="color:#4f46e5;"></i> Change Stay Dates & Nights:</span>
                        <a href="/Mini_Project/Homestay/public/rooms.php" style="font-size:0.75rem; color:#4f46e5; text-decoration:none; font-weight:600;"><i class="fas fa-cart-plus me-1"></i>Edit Cart</a>
                    </div>
                    <div style="display:grid; grid-template-columns: 1fr auto; gap:10px; align-items:center;">
                        <div>
                            <label style="font-size:0.72rem; color:#64748b; display:block; margin-bottom:2px;">Check-in Date:</label>
                            <input type="date" id="checkout-change-checkin" value="<?= htmlspecialchars($checkInDate) ?>" min="<?= date('Y-m-d') ?>" style="width:100%; padding:5px 8px; border:1px solid #cbd5e1; border-radius:6px; font-size:0.8rem;" onchange="updateCheckoutDatesAndDuration()">
                        </div>
                        <div>
                            <label style="font-size:0.72rem; color:#64748b; display:block; margin-bottom:2px;">Stay Duration:</label>
                            <div style="display:flex; align-items:center; gap:4px; background:#fff; border:1px solid #cbd5e1; border-radius:6px; padding:2px 4px;">
                                <button type="button" onclick="adjustCheckoutNights(-1)" style="border:none; background:#f1f5f9; width:22px; height:22px; border-radius:4px; cursor:pointer; font-weight:700;">&minus;</button>
                                <span id="checkout-nights-display" style="font-size:0.8rem; font-weight:700; min-width:44px; text-align:center;"><?= $durationNights ?>N</span>
                                <button type="button" onclick="adjustCheckoutNights(1)" style="border:none; background:#f1f5f9; width:22px; height:22px; border-radius:4px; cursor:pointer; font-weight:700;">&plus;</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- List of Selected Rooms -->
                <div class="summary-rooms-list" id="summary-rooms-list">
                    <?php foreach ($selectedRooms as $room): ?>
                        <?php 
                            $imgSrc = SchemaHelper::resolveRoomImageUrl($room['picture_support'] ?? null, $room['room_id'] ?? 'R101');
                            $nightsTotal = (float)$room['price_per_night'] * $durationNights;
                        ?>
                        <div class="summary-room-card" data-room-id="<?= $room['room_id'] ?>" data-rate="<?= (float)$room['price_per_night'] ?>">
                            <img src="<?= htmlspecialchars($imgSrc) ?>" alt="<?= htmlspecialchars($room['room_name']) ?>" class="summary-room-thumb" onerror="this.src='/Mini_Project/Homestay/public/assest/images/rooms/room_101.jpg'">
                            <div class="summary-room-info">
                                <div class="summary-room-title"><?= htmlspecialchars($room['room_name']) ?></div>
                                <div class="summary-room-dates" id="room-dates-<?= $room['room_id'] ?>">
                                    <i class="fas fa-calendar-day"></i> <?= date('d M Y', strtotime($checkInDate)) ?> &rarr; <?= date('d M Y', strtotime($checkOutDate)) ?> (<?= $durationNights ?> Nights)
                                </div>
                                <div style="display: flex; justify-content: space-between; align-items: baseline;">
                                    <span style="font-size: 0.75rem; color: #64748b;" id="room-rate-calc-<?= $room['room_id'] ?>">RM <?= number_format($room['price_per_night'], 2) ?> &times; <?= $durationNights ?>N</span>
                                    <span class="summary-room-price" id="room-subtotal-<?= $room['room_id'] ?>">RM <?= number_format($nightsTotal, 2) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Price Ledger -->
                <div class="price-ledger-box">
                    <div class="price-ledger-row">
                        <span>Accommodation Subtotal:</span>
                        <span style="font-weight: 700; color: #1e293b;" id="checkout-subtotal-disp">RM <?= number_format($subtotal, 2) ?></span>
                    </div>
                    <div class="price-ledger-row">
                        <span>Service Tax (6% SST):</span>
                        <span style="font-weight: 700; color: #1e293b;" id="checkout-tax-disp">RM <?= number_format($serviceTax, 2) ?></span>
                    </div>
                    <div class="price-ledger-row">
                        <span>Security Deposit:</span>
                        <span style="color: #16a34a; font-weight: 600;">RM 0.00 (Waived)</span>
                    </div>
                    <div class="price-ledger-row total-row">
                        <span>Grand Total Due:</span>
                        <span class="price-ledger-total-amount" id="checkout-grandtotal-disp">RM <?= number_format($grandTotal, 2) ?></span>
                    </div>
                </div>

                <!-- Guarantee & Timer Box -->
                <div class="info-banner-blue">
                    <div style="font-weight: 700; margin-bottom: 4px; display: flex; justify-content: space-between; align-items: center;">
                        <span><i class="fas fa-circle-info"></i> Instant Confirmation Policy</span>
                        <span class="timer-countdown-badge">
                            <i class="fas fa-hourglass-half"></i> <span id="holdingTimer">14:59</span>
                        </span>
                    </div>
                    Your room allocation is temporarily held for 15 minutes. Upon successful payment verification, your booking status changes to <strong>Confirmed</strong> immediately.
                </div>

                <div style="text-align: center; font-size: 0.78rem; color: #94a3b8;">
                    <i class="fas fa-shield-halved" style="color: #10b981;"></i> PCI-DSS Level 1 Compliant Transaction &bull; SSL Secured
                </div>

            </div>
        </div>

    </div>
</main>

<!-- Payment Success Confirmation Modal -->
<?php if (!empty($bookingResult) && $bookingResult['success']): ?>
<?php
    $confirmedSummary  = $bookingResult['summary'] ?? [];
    $confirmedRooms    = !empty($confirmedSummary['rooms']) ? $confirmedSummary['rooms'] : $selectedRooms;
    $confirmedCheckIn  = $confirmedSummary['check_in_date'] ?? $checkInDate;
    $confirmedCheckOut = $confirmedSummary['check_out_date'] ?? $checkOutDate;
    $confirmedDuration = (int)($confirmedSummary['duration'] ?? $durationNights);
    $confirmedNightTxt = $confirmedDuration === 1 ? '1 Night' : "{$confirmedDuration} Nights";
    $confirmedRoomList = implode(', ', array_map(function ($r) {
        return $r['room_name'] ?? ($r['room_id'] ?? 'Suite');
    }, $confirmedRooms));
?>
<div class="modal-overlay" id="successBookingModal">
    <div class="modal-dialog-custom confirm-modal-dialog">
        <div class="confirm-modal-body">
            <div class="confirm-hero-icon">
                <i class="fas fa-check"></i>
            </div>
            <h2 class="confirm-hero-title">Reservation Confirmed!</h2>
            <p class="confirm-hero-subtitle">
                Payment received &mdash; your homestay accommodation is secured.
            </p>

            <?php if (!empty($emailStatus['success'])): ?>
                <div class="confirm-email-pill confirm-email-pill--sent">
                    <i class="fas fa-envelope-circle-check"></i>
                    <span>Receipt emailed to <strong><?= htmlspecialchars($guestEmail) ?></strong></span>
                </div>
            <?php elseif ($emailStatus !== null && !empty($emailStatus['skipped'])): ?>
                <div class="confirm-email-pill confirm-email-pill--muted">
                    <i class="fas fa-envelope"></i>
                    <span><?= htmlspecialchars($emailStatus['message']) ?></span>
                </div>
            <?php elseif ($emailStatus !== null): ?>
                <div class="confirm-email-pill confirm-email-pill--warn">
                    <i class="fas fa-triangle-exclamation"></i>
                    <span>Reservation saved, but confirmation email could not be sent.</span>
                </div>
            <?php endif; ?>

            <div class="confirm-receipt-card">
                <div class="confirm-ref-bar">
                    <div>
                        <span class="confirm-ref-label">Booking Reference</span>
                        <span class="confirm-ref-code"><?= htmlspecialchars($bookingResult['booking_reference']) ?></span>
                    </div>
                    <span class="confirm-paid-badge">
                        <i class="fas fa-circle-check"></i> PAID &bull; RM <?= number_format((float)$confirmedSummary['grand_total'], 2) ?>
                    </span>
                </div>

                <div class="confirm-stay-grid">
                    <div>
                        <div class="confirm-detail-label">Stay Schedule</div>
                        <div class="confirm-detail-value">
                            <?= date('d M', strtotime($confirmedCheckIn)) ?> &rarr; <?= date('d M Y', strtotime($confirmedCheckOut)) ?>
                        </div>
                        <div class="confirm-detail-meta"><?= $confirmedNightTxt ?></div>
                    </div>
                    <div>
                        <div class="confirm-detail-label">Reserved Suite<?= count($confirmedRooms) > 1 ? 's' : '' ?></div>
                        <div class="confirm-detail-value"><?= count($confirmedRooms) ?> Suite<?= count($confirmedRooms) > 1 ? 's' : '' ?></div>
                        <div class="confirm-detail-meta"><?= htmlspecialchars($confirmedRoomList) ?></div>
                    </div>
                </div>

                <div class="confirm-ledger">
                    <div class="confirm-ledger-row">
                        <span>Accommodation Subtotal</span>
                        <span>RM <?= number_format((float)$confirmedSummary['subtotal'], 2) ?></span>
                    </div>
                    <div class="confirm-ledger-row">
                        <span>Service Tax (6% SST)</span>
                        <span>RM <?= number_format((float)$confirmedSummary['taxes'], 2) ?></span>
                    </div>
                    <div class="confirm-ledger-total">
                        <span>Total Paid</span>
                        <span style="color: #16a34a;">RM <?= number_format((float)$confirmedSummary['grand_total'], 2) ?></span>
                    </div>
                </div>
            </div>

            <div class="confirm-access-card">
                <div class="confirm-access-title">
                    <i class="fas fa-key"></i>
                    <span>Digital Smart Lock Access</span>
                </div>
                <div class="confirm-pin-list">
                    <?php foreach ($confirmedRooms as $index => $room): ?>
                        <div class="confirm-pin-row">
                            <span><?= htmlspecialchars($room['room_name'] ?? $room['room_id']) ?></span>
                            <code class="confirm-pin-chip">PIN <?= (49100 + $index * 13) ?>#</code>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="confirm-checkout-note">
                    <i class="fas fa-clock"></i>
                    <span>Return key by <strong>1:00 PM</strong> on check-out (<strong><?= date('d M Y', strtotime($confirmedCheckOut)) ?></strong>).</span>
                </div>
            </div>

            <div class="confirm-actions">
                <a href="/Mini_Project/Homestay/public/index.php" class="btn-secondary-custom">
                    Return to Home
                </a>
                <a href="/Mini_Project/Homestay/public/resident.php" class="btn-primary-checkout">
                    <i class="fas fa-calendar-check"></i> Resident Portal
                </a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Dynamic JS Confirmation Modal (for AJAX payments) -->
<div class="modal-overlay" id="dynamicSuccessModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-body-custom" style="text-align: center;">
            <div class="modal-success-icon">
                <i class="fas fa-check"></i>
            </div>
            <h2 style="font-size: 1.45rem; font-weight: 800; color: #0f172a; margin-bottom: 6px;">Reservation Confirmed!</h2>
            <p style="font-size: 0.88rem; color: #64748b; margin-bottom: 20px;">
                Payment successfully received. Your homestay accommodation is officially secured.
            </p>

            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 16px; text-align: left; font-size: 0.85rem; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                    <span style="color: #64748b;">Booking Reference:</span>
                    <strong style="color: #4f46e5;" id="dynModalRef">GHS-2026-0004</strong>
                </div>
                <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                    <span style="color: #64748b;">Grand Total Cleared:</span>
                    <strong style="color: #16a34a; font-size: 1rem;" id="dynModalTotal">RM <?= number_format($grandTotal, 2) ?> (PAID)</strong>
                </div>
                <div class="smart-lock-pin-box">
                    <div style="font-weight: 700; color: #0f172a; margin-bottom: 4px;">
                        <i class="fas fa-key" style="color: #eab308;"></i> Digital Smart Lock Door Keys:
                    </div>
                    <div><strong>Suite Access:</strong> PIN <code>52190#</code></div>
                </div>
            </div>

            <div style="display: flex; flex-direction: column; gap: 10px;">
                <a href="/Mini_Project/Homestay/public/resident.php" class="btn-primary-checkout" style="padding: 12px 20px;">
                    <i class="fas fa-calendar-check"></i> Go to Guest Services (Resident Portal)
                </a>
                <a href="/Mini_Project/Homestay/public/index.php" class="btn-secondary-custom" style="justify-content: center; padding: 10px 20px;">
                    Return to Home
                </a>
            </div>
        </div>
    </div>
</div>

<script>
// Switch Payment Method Tabs
function selectPaymentMethod(method) {
    const cardPanel = document.getElementById('panel-card-payment');
    const qrPanel = document.getElementById('panel-qr-payment');
    const btnCard = document.getElementById('btn-method-card');
    const btnQr = document.getElementById('btn-method-qr');
    const inputMethod = document.getElementById('input_payment_method');

    if (method === 'card') {
        cardPanel.style.display = 'block';
        qrPanel.style.display = 'none';
        btnCard.classList.add('active');
        btnQr.classList.remove('active');
        inputMethod.value = 'Card';
    } else {
        cardPanel.style.display = 'none';
        qrPanel.style.display = 'block';
        btnCard.classList.remove('active');
        btnQr.classList.add('active');
        inputMethod.value = 'DuitNow QR';
    }
}

// Format card number with spaces every 4 digits
const cardNumInput = document.getElementById('input_cardnumber');

if (cardNumInput) {
    cardNumInput.addEventListener('input', function(e) {
        let val = e.target.value.replace(/\D/g, '').substring(0, 16);
        let formatted = val.match(/.{1,4}/g)?.join(' ') || val;
        e.target.value = formatted;
    });
}

// Holding window 15-minute countdown timer
let remainingSeconds = 15 * 60;
function updateTimers() {
    let minutes = Math.floor(remainingSeconds / 60);
    let seconds = remainingSeconds % 60;
    let formatted = (minutes < 10 ? '0' : '') + minutes + ':' + (seconds < 10 ? '0' : '') + seconds;
    
    let timer1 = document.getElementById('holdingTimer');
    let timer2 = document.getElementById('checkout-qr-timer');
    if (timer1) timer1.textContent = formatted;
    if (timer2) timer2.textContent = formatted;

    if (remainingSeconds > 0) {
        remainingSeconds--;
    }
}
setInterval(updateTimers, 1000);

// Stay Schedule & Duration Live Adjuster
let currentDurationNights = <?= (int)$durationNights ?>;

function adjustCheckoutNights(delta) {
    const newNights = Math.max(1, currentDurationNights + delta);
    if (newNights !== currentDurationNights) {
        currentDurationNights = newNights;
        const disp = document.getElementById('checkout-nights-display');
        if (disp) disp.textContent = `${newNights}N`;
        updateCheckoutDatesAndDuration();
    }
}

function formatDisplayDate(dateObj) {
    return dateObj.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

function updateCheckoutDatesAndDuration() {
    const checkInInput = document.getElementById('checkout-change-checkin');
    if (!checkInInput) return;
    const checkInVal = checkInInput.value;
    if (!checkInVal) return;

    const parts = checkInVal.split('-');
    const checkInDate = new Date(parts[0], parts[1] - 1, parts[2]);
    const checkOutDate = new Date(parts[0], parts[1] - 1, parts[2]);
    checkOutDate.setDate(checkOutDate.getDate() + currentDurationNights);

    const checkInStr = formatDisplayDate(checkInDate);
    const checkOutStr = formatDisplayDate(checkOutDate);

    // Update each room card
    let newSubtotal = 0;
    const roomCards = document.querySelectorAll('.summary-room-card');
    roomCards.forEach(card => {
        const rid = card.getAttribute('data-room-id');
        const rate = parseFloat(card.getAttribute('data-rate')) || 0;
        const roomTotal = rate * currentDurationNights;
        newSubtotal += roomTotal;

        const dateEl = document.getElementById(`room-dates-${rid}`);
        const calcEl = document.getElementById(`room-rate-calc-${rid}`);
        const priceEl = document.getElementById(`room-subtotal-${rid}`);

        if (dateEl) {
            dateEl.innerHTML = `<i class="fas fa-calendar-day"></i> ${checkInStr} &rarr; ${checkOutStr} (${currentDurationNights} Nights)`;
        }
        if (calcEl) {
            calcEl.textContent = `RM ${rate.toFixed(2)} × ${currentDurationNights}N`;
        }
        if (priceEl) {
            priceEl.textContent = `RM ${roomTotal.toFixed(2)}`;
        }
    });

    const newTax = Math.round(newSubtotal * 0.06 * 100) / 100;
    const newGrandTotal = Math.round((newSubtotal + newTax) * 100) / 100;

    // Update ledger display
    const subtotalDisp = document.getElementById('checkout-subtotal-disp');
    const taxDisp = document.getElementById('checkout-tax-disp');
    const grandtotalDisp = document.getElementById('checkout-grandtotal-disp');

    if (subtotalDisp) subtotalDisp.textContent = `RM ${newSubtotal.toFixed(2)}`;
    if (taxDisp) taxDisp.textContent = `RM ${newTax.toFixed(2)}`;
    if (grandtotalDisp) grandtotalDisp.textContent = `RM ${newGrandTotal.toFixed(2)}`;

    const keyReturnDateEl = document.getElementById('checkout-key-return-date');
    if (keyReturnDateEl) keyReturnDateEl.textContent = checkOutStr;

    // Update hidden form inputs for submission
    const form = document.getElementById('checkoutPaymentForm');
    if (form) {
        if (form.elements['duration_nights']) form.elements['duration_nights'].value = currentDurationNights;
        if (form.elements['check_in_date']) form.elements['check_in_date'].value = checkInVal;
        if (form.elements['subtotal']) form.elements['subtotal'].value = newSubtotal.toFixed(2);
        if (form.elements['taxes']) form.elements['taxes'].value = newTax.toFixed(2);
        if (form.elements['grand_total']) form.elements['grand_total'].value = newGrandTotal.toFixed(2);
    }
}

<?php if (!empty($bookingResult) && $bookingResult['success'] && !empty($_POST['from_cart']) && $_POST['from_cart'] === '1'): ?>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof BookingCart !== 'undefined') {
        BookingCart.clear(true);
    }
});
<?php endif; ?>
</script>

<?php
include(__DIR__ . "/layouts/footer.php");
?>
