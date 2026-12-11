<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");
require_once(__DIR__ . "/../app/helper/MailerHelper.php");

$isCheckoutAuthed = !empty($_SESSION['log_in']) && $_SESSION['log_in'] === true && !empty($_SESSION['user_id']);
$checkoutRole = strtolower(trim((string)($_SESSION['role'] ?? '')));
if (!$isCheckoutAuthed || $checkoutRole !== 'customer') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        http_response_code(403);
        exit('Forbidden: Only customer accounts can make reservations.');
    }
    header("Location: /Mini_Project/Homestay/public/index.php?page=rooms&booking_restricted=1");
    exit;
}

$mustChangeTempPw = !empty($_SESSION['temp_password_login']);
if ($mustChangeTempPw && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    http_response_code(403);
    exit('Please change your temporary password in My Profile before making a reservation.');
}

$repo = new ReservationRepository($conn);
$userId = SchemaHelper::normalizeUserId($_SESSION['user_id'], '');
$custId = $repo->getCustIdByUserId($userId);
$customer = $repo->getCustomerDetails($custId);

// Handle direct POST booking submission
$bookingResult = null;
$emailStatus = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'confirm_booking') {
    $postRooms = SchemaHelper::normalizeRoomIds($_POST['room_ids'] ?? ($_POST['room_id'] ?? []));
    $postCheckIn = $_POST['check_in_date'] ?? '';
    $postDuration = $_POST['duration_nights'] ?? 3;
    $postMethod = 'Card';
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
$rawSelectedRooms = null;
if (!empty($_GET['rooms'])) {
    $rawSelectedRooms = $_GET['rooms'];
} elseif (!empty($_GET['room_id'])) {
    $rawSelectedRooms = [$_GET['room_id']];
} elseif (!empty($_POST['room_ids'])) {
    $rawSelectedRooms = $_POST['room_ids'];
}
$selectedRoomIds = SchemaHelper::normalizeRoomIds($rawSelectedRooms);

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
$durationNights = max(1, min(99, (int)($_GET['nights'] ?? ($_GET['duration'] ?? 3))));
$rawGetCheckIn = trim((string)($_GET['check_in'] ?? ($_GET['checkin'] ?? '')));
$getCheckInDt = $rawGetCheckIn !== '' ? DateTime::createFromFormat('!Y-m-d', $rawGetCheckIn) : false;
if (!$getCheckInDt || $getCheckInDt->format('Y-m-d') !== $rawGetCheckIn || $rawGetCheckIn < date('Y-m-d')) {
    $checkInDate = date('Y-m-d', strtotime('+1 day'));
    $checkInTimestamp = strtotime($checkInDate);
} else {
    $checkInDate = $rawGetCheckIn;
    $checkInTimestamp = $getCheckInDt->getTimestamp();
}

if (!empty($_GET['checkout']) || !empty($_GET['check_out'])) {
    $rawOut = trim((string)($_GET['checkout'] ?? $_GET['check_out']));
    $getOutDt = $rawOut !== '' ? DateTime::createFromFormat('!Y-m-d', $rawOut) : false;
    $outTimestamp = ($getOutDt && $getOutDt->format('Y-m-d') === $rawOut) ? $getOutDt->getTimestamp() : false;
    if ($outTimestamp && $outTimestamp > $checkInTimestamp) {
        $diffDays = (int)round(($outTimestamp - $checkInTimestamp) / (60 * 60 * 24));
        if ($diffDays >= 1 && $diffDays <= 99) {
            $checkOutDate = $rawOut;
            $durationNights = $diffDays;
        } else {
            $checkOutDate = date('Y-m-d', strtotime("+{$durationNights} days", $checkInTimestamp));
        }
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

$guestName = $customer['name'] ?? ($_SESSION['name'] ?? 'Guest');
$guestEmail = $customer['email'] ?? ($_SESSION['email'] ?? '');
$guestPhone = trim((string)($customer['phone_num'] ?? '')) !== '' ? $customer['phone_num'] : 'Not set';
$guestAddress = $customer['address'] ?? 'Golden Homestay Guest, Malaysia';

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
                <i class="fas fa-credit-card" style="color: #4f46e5;"></i>
                Complete payment to confirm your reservation.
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
                        <span class="guest-info-label">Contact Phone:</span>
                        <span class="guest-info-val" id="disp-guest-phone"><?= htmlspecialchars($guestPhone) ?></span>
                    </div>
                    <div>
                        <span class="guest-info-label">Email Confirmation:</span>
                        <span class="guest-info-val" id="disp-guest-email"><?= htmlspecialchars($guestEmail) ?></span>
                    </div>
                </div>

                <!-- Section 2: Card Payment Details -->
                <h2 class="card-title-section">
                    <i class="fas fa-credit-card" style="color: #4f46e5;"></i>
                    2. Card Payment Details
                </h2>

                <!-- Payment Form -->
                <form id="checkoutPaymentForm" method="POST" action="/Mini_Project/Homestay/public/checkout.php" novalidate>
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
                            <input type="text" class="form-control-custom" id="input_cardholder" placeholder="Name as shown on card" maxlength="80" autocomplete="off" required>
                        </div>

                        <div class="form-group-custom">
                            <label class="form-label-custom">Card Number</label>
                            <input type="text" class="form-control-custom" id="input_cardnumber" placeholder="1234 5678 9012 3456" maxlength="23" inputmode="numeric" autocomplete="off" required>
                        </div>

                        <div class="form-row-2">
                            <div class="form-group-custom">
                                <label class="form-label-custom">Expiration Date (MM/YY)</label>
                                <input type="text" class="form-control-custom" id="input_cardexpiry" placeholder="MM/YY" maxlength="5" inputmode="numeric" autocomplete="off" required>
                            </div>
                            <div class="form-group-custom">
                                <label class="form-label-custom">Security Code (CVV)</label>
                                <input type="password" class="form-control-custom" id="input_cardcvv" placeholder="3 digits" maxlength="3" inputmode="numeric" autocomplete="off" required>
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

                <!-- Payment Session Timer -->
                <div class="info-banner-blue">
                    <div style="font-weight: 700; margin-bottom: 4px; display: flex; justify-content: space-between; align-items: center;">
                        <span><i class="fas fa-clock"></i> Payment Session</span>
                        <span id="paymentSessionCountdown" class="payment-session-countdown" role="timer" aria-live="off">
                            05:00
                        </span>
                    </div>
                    Complete your reservation before the payment session expires.
                </div>

                <div style="text-align: center; font-size: 0.78rem; color: #94a3b8;">
                    <i class="fas fa-lock" style="color: #16a34a;"></i> Card details are not stored.
                </div>

            </div>
        </div>

    </div>
</main>

<div class="payment-review-overlay" id="paymentReviewOverlay" hidden>
    <section class="payment-review-dialog" role="dialog" aria-modal="true" aria-labelledby="paymentReviewTitle">
        <header>
            <div class="payment-review-heading-icon"><i class="fas fa-receipt"></i></div>
            <div><h2 id="paymentReviewTitle">Review your payment</h2><p>Check the booking and payment details before confirming.</p></div>
        </header>
        <div class="payment-review-summary" id="paymentReviewSummary"></div>
        <div class="payment-review-total"><span>Total to pay</span><strong id="paymentReviewAmount"></strong></div>
        <p class="payment-review-note"><i class="fas fa-lock"></i> Card details are not stored.</p>
        <footer>
            <button type="button" class="payment-review-back" onclick="closePaymentReview()">Back to checkout</button>
            <button type="button" class="payment-review-confirm" id="confirmFinalPayment"><i class="fas fa-lock"></i> Confirm payment</button>
        </footer>
    </section>
</div>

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
<div class="modal-overlay" id="successBookingModal" style="display: none;">
    <div class="modal-dialog-custom confirm-modal-dialog">
        <div class="confirm-modal-body">
            <div class="confirm-hero-icon">
                <i class="fas fa-check"></i>
            </div>
            <h2 class="confirm-hero-title">Reservation Confirmed!</h2>
            <p class="confirm-hero-subtitle">
                Your payment has been confirmed for this reservation.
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

                <div class="confirm-stay-grid" style="margin-top: 14px;">
                    <div>
                        <div class="confirm-detail-label">Transaction ID</div>
                        <div class="confirm-detail-value"><?= htmlspecialchars((string)($bookingResult['payment_id'] ?? '')) ?></div>
                    </div>
                    <div>
                        <div class="confirm-detail-label">Payment Details</div>
                        <div class="confirm-detail-value"><?= htmlspecialchars((string)($confirmedSummary['payment_method'] ?? 'Card')) ?></div>
                        <div class="confirm-detail-meta"><?= !empty($confirmedSummary['payment_datetime']) ? date('d M Y, h:i A', strtotime($confirmedSummary['payment_datetime'])) : '' ?></div>
                    </div>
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
                <a href="/Mini_Project/Homestay/public/receipt.php?payment_id=<?= urlencode((string)($bookingResult['payment_id'] ?? '')) ?>" target="_blank" rel="noopener" class="btn-secondary-custom confirm-receipt-action">
                    <i class="fas fa-eye"></i> View Receipt
                </a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
const checkoutForm = document.getElementById('checkoutPaymentForm');
const payButton = document.getElementById('btnConfirmPay');
let paymentReviewAccepted = false;
let paymentSubmissionStarted = false;
let checkoutExpired = false;

const checkoutCompleted = <?= !empty($bookingResult['success']) ? 'true' : 'false' ?>;
const countdownElement = document.getElementById('paymentSessionCountdown');
const checkoutSessionKey = checkoutForm ? 'gh_checkout_expiry_current' : null;
const checkoutDurationMs = 5 * 60 * 1000;
let checkoutDeadline = null;
let checkoutTimer = null;

function showPaymentAlert(options) {
    if (window.Swal) return Swal.fire(options);
    window.alert(`${options.title || 'Payment'}\n${options.text || ''}`);
    return Promise.resolve({ isConfirmed: true });
}

function escapePaymentHtml(value) {
    return String(value).replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    }[character]));
}

function expireCheckoutSession() {
    if (checkoutExpired) return;
    checkoutExpired = true;
    if (checkoutTimer) window.clearInterval(checkoutTimer);
    if (checkoutForm) checkoutForm.querySelectorAll('input, button').forEach(control => control.disabled = true);
    closePaymentReview();
    showPaymentAlert({
        icon: 'warning',
        title: 'Payment session expired',
        text: 'Your five-minute payment session has expired. You will be returned to Suites & Rates.',
        confirmButtonText: 'Return to Suites & Rates',
        confirmButtonColor: '#4f46e5',
        allowOutsideClick: false,
        allowEscapeKey: false
    }).then(() => {
        if (checkoutSessionKey) sessionStorage.removeItem(checkoutSessionKey);
        window.location.href = '/Mini_Project/Homestay/public/index.php?page=rooms';
    });
}

function updatePaymentCountdown() {
    if (!countdownElement || !checkoutDeadline || checkoutExpired || checkoutCompleted) return;
    const remainingMs = checkoutDeadline - Date.now();
    if (remainingMs <= 0) {
        countdownElement.textContent = '00:00';
        expireCheckoutSession();
        return;
    }
    const remainingSeconds = Math.ceil(remainingMs / 1000);
    const minutes = String(Math.floor(remainingSeconds / 60)).padStart(2, '0');
    const seconds = String(remainingSeconds % 60).padStart(2, '0');
    countdownElement.textContent = `${minutes}:${seconds}`;
    countdownElement.classList.toggle('is-urgent', remainingSeconds <= 60);
}

if (checkoutForm && countdownElement) {
    if (checkoutCompleted) {
        if (checkoutSessionKey) sessionStorage.removeItem(checkoutSessionKey);
        const countdownBanner = countdownElement.closest('.info-banner-blue');
        if (countdownBanner) countdownBanner.style.display = 'none';
    } else {
        const savedDeadline = Number(sessionStorage.getItem(checkoutSessionKey));
        checkoutDeadline = Number.isFinite(savedDeadline) && savedDeadline > 0
            ? savedDeadline
            : Date.now() + checkoutDurationMs;
        sessionStorage.setItem(checkoutSessionKey, String(checkoutDeadline));
        updatePaymentCountdown();
        checkoutTimer = window.setInterval(updatePaymentCountdown, 250);
    }
}

if (checkoutForm && !checkoutCompleted && checkoutSessionKey) {
    window.addEventListener('pagehide', () => {
        sessionStorage.removeItem(checkoutSessionKey);
    });

    window.addEventListener('pageshow', event => {
        if (!event.persisted || checkoutExpired) return;
        checkoutDeadline = Date.now() + checkoutDurationMs;
        sessionStorage.setItem(checkoutSessionKey, String(checkoutDeadline));
        updatePaymentCountdown();
    });
}

function validateCardDetails() {
    const cardholder = document.getElementById('input_cardholder');
    const cardNumber = document.getElementById('input_cardnumber');
    const expiry = document.getElementById('input_cardexpiry');
    const cvv = document.getElementById('input_cardcvv');
    const cleanName = cardholder.value.trim().replace(/\s+/g, ' ');
    const namePattern = /^[\p{L}\p{M}][\p{L}\p{M}'’.-]*(?:\s+[\p{L}\p{M}][\p{L}\p{M}'’.-]*)+$/u;
    if (!namePattern.test(cleanName)) {
        return { field: cardholder, message: 'Enter the cardholder’s first and last name as shown on the card.' };
    }

    const digits = cardNumber.value.replace(/\D/g, '');
    if (digits.length < 13 || digits.length > 19) {
        return { field: cardNumber, message: 'Enter a card number containing 13–19 digits.' };
    }
    const isVisa = digits.startsWith('4');
    const firstFour = Number(digits.slice(0, 4));
    const firstTwo = Number(digits.slice(0, 2));
    const isMastercard = (firstTwo >= 51 && firstTwo <= 55) || (firstFour >= 2221 && firstFour <= 2720);
    const isMyDebit = digits.startsWith('6');
    if (!isVisa && !isMastercard && !isMyDebit) {
        return { field: cardNumber, message: 'Use a Visa, Mastercard, or MyDebit card number.' };
    }

    const expiryMatch = expiry.value.trim().match(/^(0[1-9]|1[0-2])\/(\d{2})$/);
    if (!expiryMatch) return { field: expiry, message: 'Enter the expiration date in MM/YY format.' };
    const expiryMonth = Number(expiryMatch[1]);
    const expiryYear = 2000 + Number(expiryMatch[2]);
    const today = new Date();
    if (expiryYear < today.getFullYear() || (expiryYear === today.getFullYear() && expiryMonth < today.getMonth() + 1)) {
        return { field: expiry, message: 'This card has expired. Enter a future expiration date.' };
    }

    if (!/^\d{3}$/.test(cvv.value.trim())) {
        return { field: cvv, message: 'Enter the 3-digit security code.' };
    }
    return null;
}

if (checkoutForm) {
    checkoutForm.addEventListener('input', event => event.target.removeAttribute('aria-invalid'));
    checkoutForm.addEventListener('submit', async event => {
        if (paymentReviewAccepted) return;
        event.preventDefault();
        if (paymentSubmissionStarted || checkoutExpired) return;
        if (checkoutDeadline && checkoutDeadline <= Date.now()) {
            expireCheckoutSession();
            return;
        }

        const invalid = validateCardDetails();
        if (invalid) {
            invalid.field.setAttribute('aria-invalid', 'true');
            await showPaymentAlert({
                icon: 'error',
                title: 'Check your card details',
                text: invalid.message,
                confirmButtonText: 'Edit details',
                confirmButtonColor: '#4f46e5'
            });
            invalid.field.focus();
            return;
        }

        const amount = Number(checkoutForm.elements.grand_total.value || 0).toFixed(2);
        const methodLabel = 'Credit Card';
        const guestName = document.getElementById('input_cardholder').value.trim();
        const checkIn = checkoutForm.elements.check_in_date.value;
        const nights = Number(checkoutForm.elements.duration_nights.value || 1);
        const checkOutDate = new Date(`${checkIn}T00:00:00`);
        checkOutDate.setDate(checkOutDate.getDate() + nights);
        const checkOut = `${checkOutDate.getFullYear()}-${String(checkOutDate.getMonth() + 1).padStart(2, '0')}-${String(checkOutDate.getDate()).padStart(2, '0')}`;
        const summaryHtml = `<div style="text-align:left;line-height:1.7">
            <div><strong>Cardholder:</strong> ${escapePaymentHtml(guestName)}</div>
            <div><strong>Payment method:</strong> ${escapePaymentHtml(methodLabel)}</div>
            <div><strong>Stay:</strong> ${escapePaymentHtml(checkIn)} to ${escapePaymentHtml(checkOut)} (${nights} night${nights === 1 ? '' : 's'})</div>
        </div>`;

        document.getElementById('paymentReviewSummary').innerHTML = summaryHtml;
        document.getElementById('paymentReviewAmount').textContent = `RM ${amount}`;
        document.getElementById('paymentReviewOverlay').hidden = false;
        document.body.classList.add('payment-review-open');
    });
}

function closePaymentReview() {
    document.getElementById('paymentReviewOverlay').hidden = true;
    document.body.classList.remove('payment-review-open');
}

document.getElementById('confirmFinalPayment').addEventListener('click', () => {
    if (!checkoutForm || paymentSubmissionStarted || checkoutExpired) return;
    closePaymentReview();
    paymentReviewAccepted = true;
    paymentSubmissionStarted = true;
    if (payButton) {
        payButton.disabled = true;
        payButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Processing payment…</span>';
    }
    checkoutForm.submit();
});

document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !document.getElementById('paymentReviewOverlay').hidden) closePaymentReview();
});

<?php if (!empty($bookingResult)): ?>
document.addEventListener('DOMContentLoaded', () => {
    const paymentResult = <?= json_encode([
        'success' => !empty($bookingResult['success']),
        'message' => !empty($bookingResult['success'])
            ? 'Payment approved. Booking ' . ($bookingResult['booking_reference'] ?? '') . ' is confirmed.'
            : ($bookingResult['message'] ?? 'The payment could not be completed. Please try again.')
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    showPaymentAlert({
        icon: paymentResult.success ? 'success' : 'error',
        title: paymentResult.success ? 'Payment successful' : 'Payment unsuccessful',
        text: paymentResult.message,
        confirmButtonText: 'Continue',
        confirmButtonColor: paymentResult.success ? '#16a34a' : '#4f46e5',
        allowOutsideClick: false
    }).then(() => {
        const receipt = document.getElementById('successBookingModal');
        if (receipt) receipt.style.display = 'flex';
    });
});
<?php endif; ?>

// Format card number with spaces every 4 digits
const cardNumInput = document.getElementById('input_cardnumber');

if (cardNumInput) {
    cardNumInput.addEventListener('input', function(e) {
        let val = e.target.value.replace(/\D/g, '').substring(0, 19);
        let formatted = val.match(/.{1,4}/g)?.join(' ') || val;
        e.target.value = formatted;
    });
}

const cvvInput = document.getElementById('input_cardcvv');
if (cvvInput) {
    cvvInput.addEventListener('input', function(e) {
        e.target.value = e.target.value.replace(/\D/g, '').slice(0, 3);
    });
}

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
<?php if (!empty($mustChangeTempPw)): ?>
document.addEventListener('DOMContentLoaded', () => {
    const redirectToProfile = () => {
        window.location.href = '/Mini_Project/Homestay/public/profile.php';
    };
    if (window.Swal) {
        Swal.fire({
            icon: 'warning',
            title: 'Password Change Required',
            text: 'You signed in with a temporary password. Please set a new password in My Profile before making a reservation.',
            confirmButtonText: 'Go to My Profile',
            allowOutsideClick: false,
            allowEscapeKey: false
        }).then(redirectToProfile);
    } else {
        alert('You signed in with a temporary password. Please set a new password in My Profile before making a reservation.');
        redirectToProfile();
    }
});
<?php endif; ?>
</script>

<?php
include(__DIR__ . "/layouts/footer.php");
?>
