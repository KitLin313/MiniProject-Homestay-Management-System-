<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/ReservationRepository.php");

$repo = new ReservationRepository($conn);
$userId = $_SESSION['user_id'] ?? 4;
$custId = $repo->getCustIdByUserId($userId);
$customer = $repo->getCustomerDetails($custId);

$actionMessage = null;
$actionMessageType = 'success';

// Handle Date Change Request
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_date_change') {
    $resId = (int)($_POST['reservation_id'] ?? 0);
    $newCheckIn = $_POST['new_checkin_date'] ?? '';
    $newDuration = (int)($_POST['new_duration'] ?? 3);
    $reason = trim($_POST['date_change_reason'] ?? '');

    if ($resId > 0 && !empty($newCheckIn)) {
        $updateOk = $repo->updateReservationDates($resId, $newCheckIn, $newDuration);
        if ($updateOk) {
            $actionMessage = "Reservation dates updated successfully to " . htmlspecialchars($newCheckIn) . " ({$newDuration} nights). Management has been notified.";
            $actionMessageType = 'success';
        } else {
            $actionMessage = "Failed to update reservation dates. Please try again.";
            $actionMessageType = 'danger';
        }
    }
}

// Handle Maintenance Ticket Report
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['action']) && $_POST['action'] === 'report_defect') {
    $roomId = (int)($_POST['room_id'] ?? 101);
    $title = trim($_POST['ticket_title'] ?? '');
    $category = trim($_POST['ticket_category'] ?? 'General');
    $description = trim($_POST['ticket_desc'] ?? '');

    if (!empty($title) && !empty($description)) {
        $reportDate = date('Y-m-d');
        $stmtMaint = $conn->prepare("INSERT INTO maintenance (cust_id, room_id, reported_date, title, description, type, status) VALUES (?, ?, ?, ?, ?, ?, 'reported')");
        if ($stmtMaint) {
            $stmtMaint->bind_param("iissss", $custId, $roomId, $reportDate, $title, $description, $category);
            if ($stmtMaint->execute()) {
                $actionMessage = "Maintenance ticket for '{$title}' submitted successfully. Our on-duty technician will attend to it shortly.";
                $actionMessageType = 'success';
            } else {
                $actionMessage = "Could not record ticket: " . $stmtMaint->error;
                $actionMessageType = 'danger';
            }
            $stmtMaint->close();
        }
    }
}

// Fetch all reservations for this customer
$reservations = $repo->getReservationsByCustomer($custId);
$activeReservation = !empty($reservations) ? $reservations[0] : null;

// Fetch payment transactions
$paymentHistory = $repo->getPaymentHistoryByCustomer($custId);

// Fetch maintenance tickets
$tickets = [];
$stmtTickets = $conn->prepare("SELECT m.maintenance_id, m.room_id, m.reported_date, m.completed_date, m.title, m.description, m.type, m.status, r.room_name 
                               FROM maintenance m 
                               LEFT JOIN rooms r ON m.room_id = r.room_id 
                               WHERE m.cust_id = ? 
                               ORDER BY m.maintenance_id DESC");
if ($stmtTickets) {
    $stmtTickets->bind_param("i", $custId);
    $stmtTickets->execute();
    $resT = $stmtTickets->get_result();
    while ($row = $resT->fetch_assoc()) {
        $tickets[] = $row;
    }
    $stmtTickets->close();
}

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>

<div class="resident-header">
    <div class="resident-header-inner">
        <div>
            <div style="font-size: 0.82rem; color: #64748b; margin-bottom: 4px;">
                <a href="/Mini_Project/Homestay/public/index.php" style="color: #64748b; text-decoration: none;">Home</a> 
                &rsaquo; 
                <span style="color: #0f172a; font-weight: 600;">Resident Portal</span>
            </div>
            <h1 class="resident-title">Resident Services Dashboard</h1>
            <p class="resident-subtitle">
                Manage your active accommodation tenancy, request date changes, and submit facility defect tickets.
            </p>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" class="btn-secondary-custom" onclick="openModal('defectModal')">
                <i class="fas fa-wrench" style="color: #f59e0b;"></i> Report Defect
            </button>
            <button type="button" class="btn-primary-checkout" style="width: auto; padding: 8px 18px; font-size: 0.9rem;" onclick="openModal('dateChangeModal')">
                <i class="fas fa-calendar-days"></i> Request Date Change
            </button>
        </div>
    </div>
</div>

<main class="resident-page-container">
    <?php if ($actionMessage): ?>
        <div style="padding: 14px 18px; border-radius: 10px; margin-bottom: 24px; font-size: 0.9rem; font-weight: 600; display: flex; align-items: center; gap: 10px; <?= $actionMessageType === 'success' ? 'background: #dcfce7; color: #166534; border: 1px solid #bbf7d0;' : 'background: #fee2e2; color: #991b1b; border: 1px solid #fecaca;' ?>">
            <i class="fas <?= $actionMessageType === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>"></i>
            <?= htmlspecialchars($actionMessage) ?>
        </div>
    <?php endif; ?>

    <div class="resident-grid">

        <!-- Column Left: Active Tenancy Card & Payment Ledger -->
        <div class="resident-main-col">

            <!-- Active Tenancy Card -->
            <div class="custom-card">
                <?php if ($activeReservation): ?>
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 12px; margin-bottom: 16px;">
                        <div>
                            <span style="background-color: #e0e7ff; color: #4338ca; font-size: 0.75rem; font-weight: 700; padding: 4px 12px; border-radius: 9999px; display: inline-block; margin-bottom: 8px;">
                                Booking Reference: <?= htmlspecialchars($activeReservation['booking_reference']) ?>
                            </span>
                            <h2 style="font-size: 1.3rem; font-weight: 800; color: #0f172a; margin-bottom: 4px;">
                                <?= count($activeReservation['rooms']) > 1 ? 'Family Group Stay (' . count($activeReservation['rooms']) . ' Suites Reserved)' : htmlspecialchars($activeReservation['rooms'][0]['room_name'] ?? 'Active Homestay Reservation') ?>
                            </h2>
                            <div style="font-size: 0.85rem; color: #64748b;">
                                Check-In: <strong style="color: #0f172a;"><?= date('d M Y', strtotime($activeReservation['check_in_date'])) ?></strong> 
                                &bull; Duration: <strong style="color: #0f172a;"><?= $activeReservation['duration'] ?> Nights</strong> 
                                &bull; Check-Out: <strong style="color: #0f172a;"><?= date('d M Y', strtotime($activeReservation['check_out_date'])) ?></strong>
                            </div>
                        </div>
                        <span class="status-badge-confirmed">
                            <i class="fas fa-circle-check"></i> Confirmed (Paid)
                        </span>
                    </div>

                    <!-- Room Allocations Grid -->
                    <div class="resident-allocations-grid">
                        <?php foreach ($activeReservation['rooms'] as $index => $room): ?>
                            <div class="allocation-box">
                                <div class="allocation-header">
                                    <span class="allocation-room-title"><?= htmlspecialchars($room['room_name']) ?></span>
                                    <span class="allocation-room-badge"><?= htmlspecialchars($room['room_type']) ?></span>
                                </div>
                                <div style="font-size: 0.78rem; color: #64748b; margin-bottom: 8px;">
                                    Capacity: Up to <?= $room['capacity'] ?> Guests &bull; En-suite Bath
                                </div>
                                <div style="font-size: 0.85rem; color: #1e293b; background: #ffffff; padding: 6px 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
                                    <i class="fas fa-key" style="color: #eab308;"></i> Smart Lock PIN: <strong><?= (49100 + $index * 13) ?>#</strong>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Financial Breakdown Ledger -->
                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px; padding: 14px 0; border-top: 1px solid #e2e8f0; border-bottom: 1px solid #e2e8f0; margin-bottom: 16px; font-size: 0.85rem;">
                        <div>
                            <span style="color: #64748b; display: block; font-size: 0.75rem;">Accommodation Subtotal</span>
                            <strong style="color: #0f172a;">RM <?= number_format($activeReservation['subtotal'], 2) ?></strong>
                        </div>
                        <div>
                            <span style="color: #64748b; display: block; font-size: 0.75rem;">Service Tax (6% SST)</span>
                            <strong style="color: #0f172a;">RM <?= number_format($activeReservation['taxes'], 2) ?></strong>
                        </div>
                        <div>
                            <span style="color: #64748b; display: block; font-size: 0.75rem;">Grand Total Cleared</span>
                            <strong style="color: #16a34a; font-size: 0.95rem;">RM <?= number_format($activeReservation['grand_total'], 2) ?></strong>
                        </div>
                        <div>
                            <span style="color: #64748b; display: block; font-size: 0.75rem;">Payment Method</span>
                            <strong style="color: #4f46e5;"><i class="fas fa-credit-card"></i> <?= htmlspecialchars($activeReservation['payment_method']) ?></strong>
                        </div>
                    </div>

                    <!-- Actions Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                        <span style="font-size: 0.82rem; color: #64748b;">
                            <i class="fas fa-people-roof" style="color: #4f46e5;"></i> Accommodates registered guests under booking guarantee.
                        </span>
                        <div style="display: flex; gap: 8px;">
                            <button type="button" class="btn-secondary-custom" style="padding: 6px 12px; font-size: 0.82rem;" onclick="openModal('dateChangeModal')">
                                <i class="fas fa-calendar-pen"></i> Change Dates
                            </button>
                            <button type="button" class="btn-outline-danger-custom" style="padding: 6px 12px; font-size: 0.82rem;" onclick="if(confirm('Cancel reservation <?= $activeReservation['booking_reference'] ?>? Contact support for clearance.')) { alert('Cancellation request submitted to management for review.'); }">
                                <i class="fas fa-ban"></i> Cancel Booking
                            </button>
                        </div>
                    </div>

                <?php else: ?>
                    <div style="text-align: center; padding: 40px 20px;">
                        <i class="fas fa-bed" style="font-size: 2.5rem; color: #94a3b8; margin-bottom: 12px;"></i>
                        <h3 style="font-weight: 700; color: #0f172a; margin-bottom: 6px;">No Active Reservations</h3>
                        <p style="font-size: 0.88rem; color: #64748b; margin-bottom: 18px;">
                            You currently do not have any room reserved. Browse our available suites and book today!
                        </p>
                        <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn-primary-checkout" style="display: inline-flex; width: auto; padding: 10px 24px;">
                            Browse Available Suites
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Payment Receipt Ledger -->
            <div class="custom-card">
                <h2 class="card-title-section">
                    <i class="fas fa-receipt" style="color: #4f46e5;"></i>
                    Payment Receipt Ledger
                </h2>

                <div class="table-custom-responsive">
                    <table class="table-custom">
                        <thead>
                            <tr>
                                <th>Invoice / TXN #</th>
                                <th>Payment Method</th>
                                <th>Date Paid</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th style="text-align: right;">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($paymentHistory)): ?>
                                <?php foreach ($paymentHistory as $pay): ?>
                                    <tr>
                                        <td><strong>TXN-<?= str_pad($pay['payment_id'], 5, '0', STR_PAD_LEFT) ?></strong></td>
                                        <td><i class="fas fa-credit-card" style="color: #4f46e5;"></i> <?= htmlspecialchars($pay['payment_method']) ?></td>
                                        <td><?= date('d M Y, h:i A', strtotime($pay['payment_datetime'])) ?></td>
                                        <td style="font-weight: 700; color: #16a34a;">RM <?= number_format($pay['grand_total'], 2) ?></td>
                                        <td>
                                            <span style="background-color: #dcfce7; color: #166534; font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 4px;">
                                                <?= strtoupper($pay['status']) ?>
                                            </span>
                                        </td>
                                        <td style="text-align: right;">
                                            <button type="button" class="btn-secondary-custom" style="padding: 4px 8px; font-size: 0.75rem;" onclick="alert('Downloading official receipt PDF for TXN-<?= str_pad($pay['payment_id'], 5, '0', STR_PAD_LEFT) ?>...')">
                                                <i class="fas fa-download"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #94a3b8; padding: 20px;">
                                        No payment records on file yet.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Column Right: Maintenance Helpdesk & Defect Tracking -->
        <div class="resident-side-col">
            <div class="custom-card">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
                    <div>
                        <h2 class="card-title-section" style="margin-bottom: 2px;">
                            <i class="fas fa-screwdriver-wrench" style="color: #f59e0b;"></i>
                            Maintenance Helpdesk
                        </h2>
                        <small style="color: #64748b; font-size: 0.78rem;">Report room defects & track technician visits</small>
                    </div>
                    <button type="button" class="btn-primary-checkout" style="width: auto; padding: 6px 14px; font-size: 0.8rem;" onclick="openModal('defectModal')">
                        <i class="fas fa-plus"></i> New Ticket
                    </button>
                </div>

                <!-- Ticket Feed -->
                <div id="ticketsList">
                    <?php if (!empty($tickets)): ?>
                        <?php foreach ($tickets as $ticket): ?>
                            <?php
                                $badgeClass = 'priority-medium';
                                if (stripos($ticket['title'], 'water') !== false || stripos($ticket['title'], 'leak') !== false || stripos($ticket['title'], 'urgent') !== false) {
                                    $badgeClass = 'priority-urgent';
                                } elseif ($ticket['status'] === 'completed') {
                                    $badgeClass = 'priority-low';
                                }
                            ?>
                            <div class="ticket-item">
                                <div class="ticket-header">
                                    <span class="<?= $badgeClass ?>"><?= htmlspecialchars(strtoupper($ticket['type'])) ?></span>
                                    <span style="font-size: 0.75rem; font-weight: 700; color: <?= $ticket['status'] === 'completed' ? '#16a34a' : ($ticket['status'] === 'in_progress' ? '#d97706' : '#64748b') ?>;">
                                        <?= ucfirst(str_replace('_', ' ', $ticket['status'])) ?>
                                    </span>
                                </div>
                                <div class="ticket-title"><?= htmlspecialchars($ticket['title']) ?></div>
                                <div class="ticket-desc"><?= htmlspecialchars($ticket['description']) ?></div>
                                <div class="ticket-footer">
                                    <span><i class="fas fa-clock"></i> Reported: <?= date('d M Y', strtotime($ticket['reported_date'])) ?></span>
                                    <span><strong>Room:</strong> <?= htmlspecialchars($ticket['room_name'] ?? 'Room ' . $ticket['room_id']) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <!-- Sample Starter Defect Tickets matching prototype -->
                        <div class="ticket-item">
                            <div class="ticket-header">
                                <span class="priority-urgent">URGENT</span>
                                <span style="font-size: 0.75rem; font-weight: 700; color: #d97706;">In Progress</span>
                            </div>
                            <div class="ticket-title">Air Conditioner Water Leakage</div>
                            <div class="ticket-desc">AC indoor unit in Room A-101 is dripping water onto the desk. Technician assigned.</div>
                            <div class="ticket-footer">
                                <span><i class="fas fa-clock"></i> Reported 2h ago</span>
                                <span><strong>Assigned:</strong> Kamal (Staff)</span>
                            </div>
                        </div>

                        <div class="ticket-item">
                            <div class="ticket-header">
                                <span class="priority-low">ELECTRICAL</span>
                                <span style="font-size: 0.75rem; font-weight: 700; color: #16a34a;">Resolved</span>
                            </div>
                            <div class="ticket-title">Bathroom Light Bulb Replacement</div>
                            <div class="ticket-desc">Ceiling LED light flickering. Replaced with new 12W daylight bulb.</div>
                            <div class="ticket-footer">
                                <span><i class="fas fa-check-double" style="color: #16a34a;"></i> Completed Yesterday</span>
                                <span style="color: #16a34a; font-weight: 600;">Inspected</span>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

            </div>
        </div>

    </div>
</main>

<!-- Date Change Request Modal -->
<div class="modal-overlay" id="dateChangeModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-header-custom">
            <h3 class="modal-title-custom"><i class="fas fa-calendar-pen"></i> Request Date Change</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('dateChangeModal')">&times;</button>
        </div>
        <div class="modal-body-custom">
            <?php if ($activeReservation): ?>
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px; font-size: 0.85rem; margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Current Check-In:</span>
                        <strong style="color: #0f172a;"><?= date('d M Y', strtotime($activeReservation['check_in_date'])) ?></strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; margin-bottom: 4px;">
                        <span style="color: #64748b;">Current Duration:</span>
                        <strong style="color: #0f172a;"><?= $activeReservation['duration'] ?> Nights (Ends <?= date('d M Y', strtotime($activeReservation['check_out_date'])) ?>)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: #64748b;">Booking Reference:</span>
                        <strong style="color: #4f46e5;"><?= htmlspecialchars($activeReservation['booking_reference']) ?></strong>
                    </div>
                </div>

                <form method="POST" action="/Mini_Project/Homestay/public/resident.php">
                    <input type="hidden" name="action" value="request_date_change">
                    <input type="hidden" name="reservation_id" value="<?= $activeReservation['reservation_id'] ?>">

                    <div class="form-group-custom">
                        <label class="form-label-custom">New Proposed Check-In Date</label>
                        <input type="date" name="new_checkin_date" class="form-control-custom" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" required>
                        <small style="color: #64748b; font-size: 0.75rem;">Subject to room availability on the requested dates.</small>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label-custom">Stay Duration (Nights)</label>
                        <select name="new_duration" class="form-select-custom">
                            <option value="2">2 Nights (Weekend Getaway)</option>
                            <option value="3" selected>3 Nights (Short Holiday)</option>
                            <option value="5">5 Nights (Extended Holiday)</option>
                            <option value="7">7 Nights (Weekly Stay)</option>
                            <option value="14">14 Nights (Fortnightly Stay)</option>
                        </select>
                    </div>

                    <div class="form-group-custom">
                        <label class="form-label-custom">Reason for Rescheduling</label>
                        <textarea name="date_change_reason" class="form-control-custom" rows="3" placeholder="e.g. Flight delay, university orientation shifted..." required>Family travel schedule changed by a few days.</textarea>
                    </div>

                    <div style="background-color: #fef3c7; border: 1px solid #fde68a; border-radius: 8px; padding: 10px 12px; font-size: 0.8rem; color: #92400e; margin-bottom: 16px;">
                        <i class="fas fa-info-circle"></i> <strong>Workflow Notice:</strong> Your date change request is recorded and updated directly in the homestay reservations ledger.
                    </div>

                    <div style="display: flex; gap: 10px;">
                        <button type="button" class="btn-secondary-custom" style="flex: 1; justify-content: center;" onclick="closeModal('dateChangeModal')">Cancel</button>
                        <button type="submit" class="btn-primary-checkout" style="flex: 1; padding: 10px 16px;">
                            <i class="fas fa-paper-plane"></i> Submit Request
                        </button>
                    </div>
                </form>
            <?php else: ?>
                <p style="text-align: center; color: #64748b;">No active reservation to reschedule.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Defect Reporting Modal -->
<div class="modal-overlay" id="defectModal" style="display: none;">
    <div class="modal-dialog-custom">
        <div class="modal-header-custom" style="background-color: #0f172a;">
            <h3 class="modal-title-custom"><i class="fas fa-wrench" style="color: #f59e0b;"></i> Report Defect / Maintenance</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('defectModal')">&times;</button>
        </div>
        <div class="modal-body-custom">
            <form method="POST" action="/Mini_Project/Homestay/public/resident.php">
                <input type="hidden" name="action" value="report_defect">

                <div class="form-group-custom">
                    <label class="form-label-custom">Affected Room</label>
                    <select name="room_id" class="form-select-custom" required>
                        <?php if ($activeReservation && !empty($activeReservation['rooms'])): ?>
                            <?php foreach ($activeReservation['rooms'] as $rm): ?>
                                <option value="<?= $rm['room_id'] ?>"><?= htmlspecialchars($rm['room_name']) ?> (ID: <?= $rm['room_id'] ?>)</option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="101">Unit A-101 (Garden View)</option>
                            <option value="102">Unit A-102 (Quiet Wing)</option>
                            <option value="201">Unit B-201 (Twin Sharing)</option>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="form-row-2">
                    <div class="form-group-custom">
                        <label class="form-label-custom">Category</label>
                        <select name="ticket_category" class="form-select-custom" required>
                            <option value="HVAC">Air Conditioning</option>
                            <option value="Plumbing">Plumbing & Water</option>
                            <option value="Electrical">Electrical & Lights</option>
                            <option value="Furniture">Furniture & Lock</option>
                            <option value="General">General Facility</option>
                        </select>
                    </div>
                    <div class="form-group-custom">
                        <label class="form-label-custom">Priority</label>
                        <select name="ticket_priority" class="form-select-custom">
                            <option value="Low">Low</option>
                            <option value="Medium" selected>Medium</option>
                            <option value="High">High</option>
                            <option value="Urgent">Urgent (Safety)</option>
                        </select>
                    </div>
                </div>

                <div class="form-group-custom">
                    <label class="form-label-custom">Issue Title</label>
                    <input type="text" name="ticket_title" class="form-control-custom" placeholder="e.g. Shower drain clogged, AC leaking..." required>
                </div>

                <div class="form-group-custom">
                    <label class="form-label-custom">Description of Problem</label>
                    <textarea name="ticket_desc" class="form-control-custom" rows="3" placeholder="Describe the issue in detail for our maintenance staff..." required></textarea>
                </div>

                <div style="display: flex; gap: 10px; margin-top: 20px;">
                    <button type="button" class="btn-secondary-custom" style="flex: 1; justify-content: center;" onclick="closeModal('defectModal')">Cancel</button>
                    <button type="submit" class="btn-primary-checkout" style="flex: 1; padding: 10px 16px;">
                        <i class="fas fa-paper-plane"></i> Submit Ticket
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = 'flex';
}

function closeModal(id) {
    const modal = document.getElementById(id);
    if (modal) modal.style.display = 'none';
}

window.addEventListener('click', function(e) {
    if (e.target.classList.contains('modal-overlay')) {
        e.target.style.display = 'none';
    }
});
</script>

<?php
include(__DIR__ . "/layouts/footer.php");
?>
