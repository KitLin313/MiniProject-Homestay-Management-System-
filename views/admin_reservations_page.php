<?php
    $currentPage = "admin_reservations";

    // Ensure database connection is active
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
    }

    require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
    $resRepo = new ReservationRepository($conn ?? null);

    $pendingRequests = $resRepo->getPendingDateChangeRequests();
    $allReservations = $resRepo->getAllReservationsWithRooms();

    $totalReservations = count($allReservations);
    $confirmedCount = 0;
    $pendingCount = 0;
    $cancelledCount = 0;
    foreach ($allReservations as $resItem) {
        $st = strtoupper(trim((string)($resItem['reservation_status'] ?? 'CONFIRM')));
        if ($st === 'CONFIRM') {
            $confirmedCount++;
        } elseif ($st === 'PENDING') {
            $pendingCount++;
        } elseif ($st === 'CANCEL') {
            $cancelledCount++;
        }
    }

    include(__DIR__ . "/layouts/head.php");
    include(__DIR__ . "/layouts/header.php");
?>

<style>
    .dcr-section-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 24px;
        margin-bottom: 24px;
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
    }

    .dcr-request-list {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .dcr-request-card {
        background: linear-gradient(135deg, #fffbeb 0%, #fef9c3 100%);
        border: 2px solid #f59e0b;
        border-radius: 14px;
        padding: 20px 22px;
        box-shadow: 0 2px 8px rgba(245, 158, 11, 0.12);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
        transition: opacity 0.25s ease, transform 0.25s ease;
    }

    .dcr-request-info {
        flex: 1 1 540px;
        min-width: 260px;
    }

    .dcr-alert-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f59e0b;
        color: #0f172a;
        font-size: 0.74rem;
        font-weight: 800;
        padding: 4px 12px;
        border-radius: 9999px;
        margin-bottom: 10px;
        letter-spacing: 0.2px;
    }

    .dcr-ref-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: #e0e7ff;
        color: #3730a3;
        font-size: 0.74rem;
        font-weight: 700;
        padding: 4px 10px;
        border-radius: 9999px;
        margin-left: 6px;
    }

    .dcr-headline {
        font-size: 1.08rem;
        font-weight: 800;
        color: #0f172a;
        margin-bottom: 6px;
    }

    .dcr-submeta {
        font-size: 0.82rem;
        color: #475569;
        margin-bottom: 10px;
    }

    .dcr-reason-box {
        background: rgba(255, 255, 255, 0.78);
        border: 1px solid #fde68a;
        border-radius: 8px;
        padding: 8px 12px;
        font-size: 0.84rem;
        color: #334155;
        margin-bottom: 12px;
    }

    .dcr-dates-compare {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        font-size: 0.86rem;
        color: #0f172a;
    }

    .dcr-date-block {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 12px;
    }

    .dcr-date-block.is-requested {
        border-color: #93c5fd;
        background: #eff6ff;
    }

    .dcr-date-label {
        display: block;
        font-size: 0.72rem;
        color: #64748b;
        font-weight: 600;
        text-transform: uppercase;
        margin-bottom: 2px;
    }

    .dcr-actions {
        display: flex;
        gap: 10px;
        align-items: center;
        flex-wrap: wrap;
    }

    .btn-dcr-approve {
        background: #16a34a;
        color: #ffffff;
        border: none;
        border-radius: 8px;
        padding: 9px 16px;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        box-shadow: 0 2px 4px rgba(22, 163, 74, 0.22);
        transition: all 0.2s ease;
    }

    .btn-dcr-approve:hover:not(:disabled) {
        background: #15803d;
        transform: translateY(-1px);
    }

    .btn-dcr-reject {
        background: #ffffff;
        color: #dc2626;
        border: 1.5px solid #fca5a5;
        border-radius: 8px;
        padding: 8px 16px;
        font-size: 0.85rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s ease;
    }

    .btn-dcr-reject:hover:not(:disabled) {
        background: #fee2e2;
        border-color: #ef4444;
    }

    .btn-dcr-approve:disabled,
    .btn-dcr-reject:disabled {
        opacity: 0.6;
        cursor: not-allowed;
    }

    .dcr-empty-state {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 10px;
        padding: 26px 20px;
        text-align: center;
        color: #64748b;
        font-size: 0.9rem;
    }

    .res-status-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 12px;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        white-space: nowrap;
    }

    .res-status-confirm {
        background-color: #dcfce7;
        color: #166534;
        border: 1px solid #86efac;
    }

    .res-status-pending {
        background-color: #fef3c7;
        color: #92400e;
        border: 1px solid #fcd34d;
    }

    .res-status-cancel {
        background-color: #fee2e2;
        color: #991b1b;
        border: 1px solid #fca5a5;
    }

    .pay-status-badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        padding: 4px 10px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 700;
        white-space: nowrap;
    }

    .pay-status-paid {
        background-color: #ecfdf5;
        color: #047857;
        border: 1px solid #a7f3d0;
    }

    .pay-status-progress {
        background-color: #fef3c7;
        color: #b45309;
        border: 1px solid #fde68a;
    }

    .pay-status-void {
        background-color: #fef2f2;
        color: #b91c1c;
        border: 1px solid #fecaca;
    }

    .room-chip-sm {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #1e293b;
        border-radius: 6px;
        padding: 3px 8px;
        font-size: 0.76rem;
        font-weight: 600;
        margin: 2px 4px 2px 0;
    }

    .dcr-inline-hint {
        display: inline-block;
        margin-top: 4px;
        font-size: 0.72rem;
        font-weight: 600;
        color: #b45309;
        background: #fffbeb;
        border: 1px solid #fde68a;
        padding: 2px 7px;
        border-radius: 4px;
    }
</style>

<main class="admin-rooms-page" style="flex: 1; padding: 28px 16px; max-width: 1320px; margin: 0 auto; width: 100%;">

    <!-- Admin Reservations KPI Ribbon -->
    <div class="admin-stats-ribbon">
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px;">
            <div class="stat-widget">
                <div class="stat-icon icon-primary">
                    <i class="fas fa-calendar-check"></i>
                </div>
                <div>
                    <span class="stat-label">Total Reservations</span>
                    <div class="stat-value" id="kpi-total-reservations"><?= $totalReservations ?> Bookings</div>
                </div>
            </div>

            <div class="stat-widget">
                <div class="stat-icon icon-success">
                    <i class="fas fa-circle-check"></i>
                </div>
                <div>
                    <span class="stat-label">Confirmed</span>
                    <div class="stat-value text-success" id="kpi-confirmed-reservations"><?= $confirmedCount ?> Confirmed</div>
                </div>
            </div>

            <div class="stat-widget">
                <div class="stat-icon icon-warning">
                    <i class="fas fa-clock"></i>
                </div>
                <div>
                    <span class="stat-label">Pending Date Changes</span>
                    <div class="stat-value" style="color: #b45309;" id="kpi-pending-requests"><?= count($pendingRequests) ?> Pending</div>
                </div>
            </div>

            <div class="stat-widget">
                <div class="stat-icon icon-danger">
                    <i class="fas fa-ban"></i>
                </div>
                <div>
                    <span class="stat-label">Cancelled</span>
                    <div class="stat-value text-danger" id="kpi-cancelled-reservations"><?= $cancelledCount ?> Cancelled</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Pending Date Change Requests Section -->
    <section class="dcr-section-card">
        <div class="admin-card-header" style="margin-bottom: 16px;">
            <div>
                <h2 class="admin-card-title">
                    <i class="fas fa-bell" style="color: #d97706;"></i>
                    Pending Date Change Requests
                </h2>
                <span class="admin-card-subtitle">
                    Review resident date-change submissions. Existing reservation dates remain active until you approve.
                </span>
            </div>
            <span class="inventory-count-pill" id="pending-requests-badge" style="<?= count($pendingRequests) > 0 ? 'background:#fef3c7; color:#92400e; border:1px solid #fcd34d;' : '' ?>">
                <?= count($pendingRequests) ?> Pending Review
            </span>
        </div>

        <div id="pending-requests-container">
            <?php if (empty($pendingRequests)): ?>
                <div class="dcr-empty-state">
                    <i class="fas fa-circle-check" style="font-size: 1.8rem; color: #16a34a; display: block; margin-bottom: 8px;"></i>
                    <strong>All Caught Up!</strong> There are currently no pending reservation date-change requests requiring approval.
                </div>
            <?php else: ?>
                <div class="dcr-request-list">
                    <?php foreach ($pendingRequests as $idx => $req):
                        $roomNames = array_map(function($rm) {
                            return $rm['room_name'];
                        }, $req['rooms']);
                        $roomsLabel = !empty($roomNames) ? implode(', ', $roomNames) : 'Assigned Suite';
                    ?>
                    <div class="dcr-request-card" <?= $idx === 0 ? 'id="date-change-req-row"' : '' ?> data-request-id="<?= htmlspecialchars($req['request_id']) ?>">
                        <div class="dcr-request-info">
                            <div>
                                <span class="dcr-alert-pill">
                                    <i class="fas fa-bell"></i> Action Required: Reservation Date Change Request
                                </span>
                                <span class="dcr-ref-pill"><?= htmlspecialchars($req['request_id']) ?> &bull; <?= htmlspecialchars($req['booking_reference']) ?></span>
                            </div>

                            <div class="dcr-headline">
                                <?= htmlspecialchars($req['customer_name']) ?> &mdash; <?= htmlspecialchars($roomsLabel) ?>
                            </div>

                            <div class="dcr-submeta">
                                <i class="fas fa-envelope"></i> <?= htmlspecialchars($req['customer_email']) ?>
                                <?php if (!empty($req['customer_phone'])): ?>
                                    &bull; <i class="fas fa-phone"></i> <?= htmlspecialchars($req['customer_phone']) ?>
                                <?php endif; ?>
                                &bull; Submitted: <?= date('d M Y, h:i A', strtotime($req['created_at'])) ?>
                            </div>

                            <div class="dcr-reason-box">
                                <strong>Reason submitted by resident:</strong> &ldquo;<?= htmlspecialchars($req['reason']) ?>&rdquo;
                            </div>

                            <div class="dcr-dates-compare">
                                <div class="dcr-date-block">
                                    <span class="dcr-date-label">Current Stay Dates</span>
                                    <strong><?= date('d M Y', strtotime($req['current_check_in'])) ?> &ndash; <?= date('d M Y', strtotime($req['current_check_out'])) ?></strong>
                                    <span style="color: #64748b;">(<?= (int)$req['current_duration'] ?> Nights)</span>
                                </div>
                                <i class="fas fa-arrow-right" style="color: #2563eb; font-size: 1.05rem;"></i>
                                <div class="dcr-date-block is-requested">
                                    <span class="dcr-date-label" style="color: #1d4ed8;">Requested New Stay</span>
                                    <strong style="color: #1d4ed8;"><?= date('d M Y', strtotime($req['requested_check_in'])) ?> &ndash; <?= date('d M Y', strtotime($req['requested_check_out'])) ?></strong>
                                    <span style="color: #2563eb; font-weight: 600;">(<?= (int)$req['requested_duration'] ?> Nights)</span>
                                </div>
                            </div>
                        </div>

                        <div class="dcr-actions">
                            <button type="button" class="btn-dcr-approve" onclick="handleDateChangeDecision('<?= htmlspecialchars($req['request_id'], ENT_QUOTES) ?>', 'approve', this)">
                                <i class="fas fa-check"></i> Approve Date Change
                            </button>
                            <button type="button" class="btn-dcr-reject" onclick="handleDateChangeDecision('<?= htmlspecialchars($req['request_id'], ENT_QUOTES) ?>', 'reject', this)">
                                <i class="fas fa-xmark"></i> Reject
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Master Reservation Ledger -->
    <section class="admin-inventory-card">
        <div class="admin-card-header">
            <div>
                <h2 class="admin-card-title">
                    <i class="fas fa-book-open text-primary" style="margin-right: 4px;"></i>
                    Master Reservation Ledger
                </h2>
                <span class="admin-card-subtitle">
                    Inspect all customer reservations, assigned suites, stay periods, payment clearances, and approval statuses.
                </span>
            </div>
        </div>

        <!-- Search & Filter Toolbar -->
        <div class="inventory-filters-toolbar">
            <div class="search-box-wrapper">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="res-search-input" placeholder="Search by Ref #, resident name, email, or room..." oninput="handleResSearchInput(this)">
                <button type="button" class="search-clear-btn" id="res-search-clear-btn" onclick="clearResSearchInput()" title="Clear search">&times;</button>
            </div>

            <div class="filters-group">
                <select id="res-status-filter" class="filter-select-custom" onchange="filterReservationsTable()">
                    <option value="all">All Reservation Statuses</option>
                    <option value="CONFIRM">Confirmed</option>
                    <option value="PENDING">Pending Approval</option>
                    <option value="CANCEL">Cancelled</option>
                </select>

                <button type="button" onclick="resetReservationFilters()" class="btn-reset-filters" title="Reset filters">
                    <i class="fas fa-rotate-left"></i> Reset
                </button>

                <span class="inventory-count-pill" id="res-count-display">
                    <?= $totalReservations ?> Reservations
                </span>
            </div>
        </div>

        <!-- Ledger Table -->
        <div class="room-table-container">
            <table class="table room-inventory-table" id="reservations-ledger-table" style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th>Ref #</th>
                        <th>Resident</th>
                        <th>Room(s)</th>
                        <th>Stay Dates</th>
                        <th>Amount</th>
                        <th class="col-center">Payment Status</th>
                        <th class="col-center">Reservation Status</th>
                        <th style="text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody id="reservations-table-body">
                    <?php if (empty($allReservations)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center; padding: 36px; color: #64748b;">
                                No reservations found in the ledger.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($allReservations as $res):
                            $resStatus = strtoupper(trim((string)($res['reservation_status'] ?? 'CONFIRM')));
                            $payStatus = strtoupper(trim((string)($res['payment_status'] ?? 'IN PROGRESS')));
                            $dcr = $res['date_change_request'] ?? null;

                            if ($resStatus === 'PENDING') {
                                $resBadgeHtml = '<span class="res-status-badge res-status-pending"><i class="fas fa-clock"></i> PENDING</span>';
                            } elseif ($resStatus === 'CANCEL') {
                                $resBadgeHtml = '<span class="res-status-badge res-status-cancel"><i class="fas fa-ban"></i> CANCEL</span>';
                            } else {
                                $resBadgeHtml = '<span class="res-status-badge res-status-confirm"><i class="fas fa-circle-check"></i> CONFIRM</span>';
                            }

                            if ($payStatus === 'PAID') {
                                $payBadgeClass = 'pay-status-paid';
                            } elseif ($payStatus === 'VOID') {
                                $payBadgeClass = 'pay-status-void';
                            } else {
                                $payBadgeClass = 'pay-status-progress';
                            }
                        ?>
                        <tr data-res-status="<?= htmlspecialchars($resStatus) ?>">
                            <td>
                                <strong style="color: #4f46e5; display: block;"><?= htmlspecialchars($res['booking_reference']) ?></strong>
                                <span style="font-size: 0.74rem; color: #64748b;">Booked <?= date('d M Y', strtotime($res['reserve_date'])) ?></span>
                            </td>
                            <td>
                                <strong style="color: #0f172a; display: block;"><?= htmlspecialchars($res['customer_name']) ?></strong>
                                <span style="font-size: 0.76rem; color: #64748b;"><?= htmlspecialchars($res['customer_email']) ?></span>
                            </td>
                            <td style="white-space: normal; min-width: 200px;">
                                <?php if (!empty($res['rooms'])): ?>
                                    <?php foreach ($res['rooms'] as $rm): ?>
                                        <span class="room-chip-sm">
                                            <i class="fas fa-bed" style="color: #4f46e5;"></i>
                                            <?= htmlspecialchars($rm['room_name']) ?>
                                        </span>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">No rooms linked</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($res['check_in_date']) && !empty($res['check_out_date'])): ?>
                                    <strong style="color: #0f172a; display: block;">
                                        <?= date('d M Y', strtotime($res['check_in_date'])) ?> &ndash; <?= date('d M Y', strtotime($res['check_out_date'])) ?>
                                    </strong>
                                    <span style="font-size: 0.75rem; color: #64748b;"><?= (int)$res['duration'] ?> Nights</span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                                <?php if ($dcr && strtoupper($dcr['status']) === 'PENDING'): ?>
                                    <div>
                                        <span class="dcr-inline-hint">
                                            Req: <?= date('d M Y', strtotime($dcr['requested_check_in'])) ?> (<?= (int)$dcr['requested_duration'] ?>n)
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong style="color: #16a34a; display: block;">RM <?= number_format((float)$res['grand_total'], 2) ?></strong>
                                <span style="font-size: 0.74rem; color: #64748b;"><?= htmlspecialchars($res['payment_method']) ?></span>
                            </td>
                            <td class="col-center">
                                <span class="pay-status-badge <?= $payBadgeClass ?>"><?= htmlspecialchars($payStatus) ?></span>
                            </td>
                            <td class="col-center">
                                <?= $resBadgeHtml ?>
                            </td>
                            <td style="text-align: right;">
                                <?php if ($resStatus !== 'CANCEL'): ?>
                                    <button type="button"
                                            class="btn-dcr-reject"
                                            style="padding: 5px 12px; font-size: 0.78rem;"
                                            onclick="handleCancelReservation('<?= htmlspecialchars($res['reservation_id'], ENT_QUOTES) ?>', '<?= htmlspecialchars($res['booking_reference'], ENT_QUOTES) ?>', this)"
                                            title="Cancel reservation and release rooms">
                                        <i class="fas fa-ban"></i> Cancel
                                    </button>
                                <?php else: ?>
                                    <span style="font-size: 0.76rem; color: #94a3b8; font-weight: 600;">Cancelled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- Toast Notifications Container -->
<div class="admin-toast-container" id="adminToastContainer"></div>

<script>
    const RESERVATIONS_API_URL = '/Mini_Project/Homestay/public/api/reservations.php';

    function showAdminToast(message, type = 'success') {
        const container = document.getElementById('adminToastContainer');
        if (!container) return;

        const toast = document.createElement('div');
        toast.className = `admin-toast toast-${type}`;

        let icon = 'fa-check-circle';
        if (type === 'warning') icon = 'fa-triangle-exclamation';
        if (type === 'danger') icon = 'fa-circle-xmark';

        const iconEl = document.createElement('i');
        iconEl.className = `fas ${icon}`;
        const spanEl = document.createElement('span');
        spanEl.textContent = message;

        toast.appendChild(iconEl);
        toast.appendChild(spanEl);
        container.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transform = 'translateX(100%)';
            toast.style.transition = 'all 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 3800);
    }

    function escapeHtml(val) {
        if (val === null || val === undefined) return '';
        return String(val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function formatDisplayDate(dateStr) {
        if (!dateStr) return '—';
        const parts = String(dateStr).split(' ')[0].split('-');
        if (parts.length !== 3) return escapeHtml(dateStr);
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const mIdx = parseInt(parts[1], 10) - 1;
        return `${parts[2]} ${months[mIdx] || parts[1]} ${parts[0]}`;
    }

    function formatDisplayDateTime(dateTimeStr) {
        if (!dateTimeStr) return '';
        const d = new Date(String(dateTimeStr).replace(' ', 'T'));
        if (isNaN(d.getTime())) return escapeHtml(dateTimeStr);
        return d.toLocaleString('en-GB', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
            hour12: true
        });
    }

    async function handleDateChangeDecision(requestId, decision, btnEl) {
        const actionName = decision === 'approve' ? 'approve_date_change' : 'reject_date_change';
        const card = btnEl ? btnEl.closest('.dcr-request-card') : null;
        const buttons = card ? card.querySelectorAll('button') : [];
        const originalHtml = btnEl ? btnEl.innerHTML : '';

        buttons.forEach(b => { b.disabled = true; });
        if (btnEl) {
            btnEl.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${decision === 'approve' ? 'Approving...' : 'Rejecting...'}`;
        }

        try {
            const resp = await fetch(RESERVATIONS_API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: actionName,
                    request_id: requestId
                })
            });

            const result = await resp.json();
            if (resp.ok && result.success) {
                showAdminToast(result.message, decision === 'approve' ? 'success' : 'warning');
                if (result.data) {
                    renderDashboardData(result.data);
                }
            } else {
                showAdminToast(result.message || 'Unable to process date change request.', 'danger');
                buttons.forEach(b => { b.disabled = false; });
                if (btnEl) btnEl.innerHTML = originalHtml;
            }
        } catch (err) {
            showAdminToast('Network error while communicating with reservations API.', 'danger');
            buttons.forEach(b => { b.disabled = false; });
            if (btnEl) btnEl.innerHTML = originalHtml;
        }
    }

    function renderDashboardData(data) {
        const stats = data.stats || {};
        const pendingRequests = Array.isArray(data.pending_requests) ? data.pending_requests : [];
        const reservations = Array.isArray(data.reservations) ? data.reservations : [];

        // Update KPI Ribbon
        const totalEl = document.getElementById('kpi-total-reservations');
        const confirmEl = document.getElementById('kpi-confirmed-reservations');
        const pendingEl = document.getElementById('kpi-pending-requests');
        const cancelEl = document.getElementById('kpi-cancelled-reservations');
        const badgeEl = document.getElementById('pending-requests-badge');

        if (totalEl) totalEl.textContent = `${stats.total ?? reservations.length} Bookings`;
        if (confirmEl) confirmEl.textContent = `${stats.confirmed ?? 0} Confirmed`;
        if (pendingEl) pendingEl.textContent = `${pendingRequests.length} Pending`;
        if (cancelEl) cancelEl.textContent = `${stats.cancelled ?? 0} Cancelled`;

        if (badgeEl) {
            badgeEl.textContent = `${pendingRequests.length} Pending Review`;
            if (pendingRequests.length > 0) {
                badgeEl.style.background = '#fef3c7';
                badgeEl.style.color = '#92400e';
                badgeEl.style.border = '1px solid #fcd34d';
            } else {
                badgeEl.style.background = '#f1f5f9';
                badgeEl.style.color = '#64748b';
                badgeEl.style.border = 'none';
            }
        }

        // Update Pending Date Change Requests Container
        const pendingContainer = document.getElementById('pending-requests-container');
        if (pendingContainer) {
            if (pendingRequests.length === 0) {
                pendingContainer.innerHTML = `
                    <div class="dcr-empty-state">
                        <i class="fas fa-circle-check" style="font-size: 1.8rem; color: #16a34a; display: block; margin-bottom: 8px;"></i>
                        <strong>All Caught Up!</strong> There are currently no pending reservation date-change requests requiring approval.
                    </div>`;
            } else {
                const cardsHtml = pendingRequests.map((req, idx) => {
                    const roomsLabel = (req.rooms || []).map(rm => rm.room_name).join(', ') || 'Assigned Suite';
                    const phonePart = req.customer_phone ? ` &bull; <i class="fas fa-phone"></i> ${escapeHtml(req.customer_phone)}` : '';
                    return `
                    <div class="dcr-request-card" ${idx === 0 ? 'id="date-change-req-row"' : ''} data-request-id="${escapeHtml(req.request_id)}">
                        <div class="dcr-request-info">
                            <div>
                                <span class="dcr-alert-pill"><i class="fas fa-bell"></i> Action Required: Reservation Date Change Request</span>
                                <span class="dcr-ref-pill">${escapeHtml(req.request_id)} &bull; ${escapeHtml(req.booking_reference)}</span>
                            </div>
                            <div class="dcr-headline">${escapeHtml(req.customer_name)} &mdash; ${escapeHtml(roomsLabel)}</div>
                            <div class="dcr-submeta">
                                <i class="fas fa-envelope"></i> ${escapeHtml(req.customer_email)}${phonePart} &bull; Submitted: ${formatDisplayDateTime(req.created_at)}
                            </div>
                            <div class="dcr-reason-box">
                                <strong>Reason submitted by resident:</strong> &ldquo;${escapeHtml(req.reason)}&rdquo;
                            </div>
                            <div class="dcr-dates-compare">
                                <div class="dcr-date-block">
                                    <span class="dcr-date-label">Current Stay Dates</span>
                                    <strong>${formatDisplayDate(req.current_check_in)} &ndash; ${formatDisplayDate(req.current_check_out)}</strong>
                                    <span style="color: #64748b;">(${Number(req.current_duration)} Nights)</span>
                                </div>
                                <i class="fas fa-arrow-right" style="color: #2563eb; font-size: 1.05rem;"></i>
                                <div class="dcr-date-block is-requested">
                                    <span class="dcr-date-label" style="color: #1d4ed8;">Requested New Stay</span>
                                    <strong style="color: #1d4ed8;">${formatDisplayDate(req.requested_check_in)} &ndash; ${formatDisplayDate(req.requested_check_out)}</strong>
                                    <span style="color: #2563eb; font-weight: 600;">(${Number(req.requested_duration)} Nights)</span>
                                </div>
                            </div>
                        </div>
                        <div class="dcr-actions">
                            <button type="button" class="btn-dcr-approve" onclick="handleDateChangeDecision('${escapeHtml(req.request_id)}', 'approve', this)">
                                <i class="fas fa-check"></i> Approve Date Change
                            </button>
                            <button type="button" class="btn-dcr-reject" onclick="handleDateChangeDecision('${escapeHtml(req.request_id)}', 'reject', this)">
                                <i class="fas fa-xmark"></i> Reject
                            </button>
                        </div>
                    </div>`;
                }).join('');
                pendingContainer.innerHTML = `<div class="dcr-request-list">${cardsHtml}</div>`;
            }
        }

        // Update Master Reservation Ledger Table
        const tbody = document.getElementById('reservations-table-body');
        if (tbody) {
            if (reservations.length === 0) {
                tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 36px; color: #64748b;">No reservations found in the ledger.</td></tr>`;
            } else {
                tbody.innerHTML = reservations.map(res => {
                    const resStatus = String(res.reservation_status || 'CONFIRM').toUpperCase();
                    const payStatus = String(res.payment_status || 'IN PROGRESS').toUpperCase();
                    const dcr = res.date_change_request;

                    let resBadge = '<span class="res-status-badge res-status-confirm"><i class="fas fa-circle-check"></i> CONFIRM</span>';
                    if (resStatus === 'PENDING') {
                        resBadge = '<span class="res-status-badge res-status-pending"><i class="fas fa-clock"></i> PENDING</span>';
                    } else if (resStatus === 'CANCEL') {
                        resBadge = '<span class="res-status-badge res-status-cancel"><i class="fas fa-ban"></i> CANCEL</span>';
                    }

                    let payBadgeClass = 'pay-status-progress';
                    if (payStatus === 'PAID') payBadgeClass = 'pay-status-paid';
                    else if (payStatus === 'VOID') payBadgeClass = 'pay-status-void';

                    const roomsHtml = (res.rooms || []).length > 0
                        ? res.rooms.map(rm => `<span class="room-chip-sm"><i class="fas fa-bed" style="color: #4f46e5;"></i> ${escapeHtml(rm.room_name)}</span>`).join('')
                        : '<span style="color: #94a3b8;">No rooms linked</span>';

                    const stayHtml = (res.check_in_date && res.check_out_date)
                        ? `<strong style="color: #0f172a; display: block;">${formatDisplayDate(res.check_in_date)} &ndash; ${formatDisplayDate(res.check_out_date)}</strong><span style="font-size: 0.75rem; color: #64748b;">${Number(res.duration)} Nights</span>`
                        : '<span style="color: #94a3b8;">&mdash;</span>';

                    const dcrHintHtml = (dcr && String(dcr.status).toUpperCase() === 'PENDING')
                        ? `<div><span class="dcr-inline-hint">Req: ${formatDisplayDate(dcr.requested_check_in)} (${Number(dcr.requested_duration)}n)</span></div>`
                        : '';

                    const actionHtml = resStatus !== 'CANCEL'
                        ? `<button type="button" class="btn-dcr-reject" style="padding: 5px 12px; font-size: 0.78rem;" onclick="handleCancelReservation('${escapeHtml(res.reservation_id)}', '${escapeHtml(res.booking_reference)}', this)" title="Cancel reservation and release rooms"><i class="fas fa-ban"></i> Cancel</button>`
                        : `<span style="font-size: 0.76rem; color: #94a3b8; font-weight: 600;">Cancelled</span>`;

                    return `
                    <tr data-res-status="${escapeHtml(resStatus)}">
                        <td>
                            <strong style="color: #4f46e5; display: block;">${escapeHtml(res.booking_reference)}</strong>
                            <span style="font-size: 0.74rem; color: #64748b;">Booked ${formatDisplayDate(res.reserve_date)}</span>
                        </td>
                        <td>
                            <strong style="color: #0f172a; display: block;">${escapeHtml(res.customer_name)}</strong>
                            <span style="font-size: 0.76rem; color: #64748b;">${escapeHtml(res.customer_email)}</span>
                        </td>
                        <td style="white-space: normal; min-width: 200px;">${roomsHtml}</td>
                        <td>${stayHtml}${dcrHintHtml}</td>
                        <td>
                            <strong style="color: #16a34a; display: block;">RM ${Number(res.grand_total || 0).toFixed(2)}</strong>
                            <span style="font-size: 0.74rem; color: #64748b;">${escapeHtml(res.payment_method || 'Card')}</span>
                        </td>
                        <td class="col-center"><span class="pay-status-badge ${payBadgeClass}">${escapeHtml(payStatus)}</span></td>
                        <td class="col-center">${resBadge}</td>
                        <td style="text-align: right;">${actionHtml}</td>
                    </tr>`;
                }).join('');
            }
        }

        filterReservationsTable();
    }

    async function handleCancelReservation(reservationId, bookingRef, btnEl) {
        if (!confirm(`Cancel reservation ${bookingRef}? This will void the payment and release the room(s) for booking.`)) {
            return;
        }

        const originalHtml = btnEl ? btnEl.innerHTML : '';
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Cancelling...`;
        }

        try {
            const resp = await fetch(RESERVATIONS_API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    action: 'cancel_reservation',
                    reservation_id: reservationId
                })
            });

            const result = await resp.json();
            if (resp.ok && result.success) {
                showAdminToast(result.message, 'warning');
                if (result.data) {
                    renderDashboardData(result.data);
                }
            } else {
                showAdminToast(result.message || 'Unable to cancel reservation.', 'danger');
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.innerHTML = originalHtml;
                }
            }
        } catch (err) {
            showAdminToast('Network error while cancelling reservation.', 'danger');
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.innerHTML = originalHtml;
            }
        }
    }

    function handleResSearchInput(input) {
        const clearBtn = document.getElementById('res-search-clear-btn');
        if (clearBtn) {
            clearBtn.style.display = input.value.trim().length > 0 ? 'block' : 'none';
        }
        filterReservationsTable();
    }

    function clearResSearchInput() {
        const searchInput = document.getElementById('res-search-input');
        const clearBtn = document.getElementById('res-search-clear-btn');
        if (searchInput) searchInput.value = '';
        if (clearBtn) clearBtn.style.display = 'none';
        filterReservationsTable();
    }

    function filterReservationsTable() {
        const searchInput = document.getElementById('res-search-input');
        const statusSelect = document.getElementById('res-status-filter');
        const countPill = document.getElementById('res-count-display');
        const rows = document.querySelectorAll('#reservations-table-body tr[data-res-status]');

        const searchVal = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const statusVal = statusSelect ? statusSelect.value : 'all';

        let visibleCount = 0;
        const totalCount = rows.length;

        rows.forEach(row => {
            const rowText = row.innerText.toLowerCase();
            const rowStatus = row.getAttribute('data-res-status');
            const matchesSearch = !searchVal || rowText.includes(searchVal);
            const matchesStatus = statusVal === 'all' || rowStatus === statusVal;

            if (matchesSearch && matchesStatus) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (countPill) {
            countPill.textContent = visibleCount === totalCount
                ? `${totalCount} Reservations`
                : `Showing ${visibleCount} of ${totalCount} Reservations`;
        }
    }

    function resetReservationFilters() {
        const searchInput = document.getElementById('res-search-input');
        const clearBtn = document.getElementById('res-search-clear-btn');
        const statusSelect = document.getElementById('res-status-filter');
        if (searchInput) searchInput.value = '';
        if (clearBtn) clearBtn.style.display = 'none';
        if (statusSelect) statusSelect.value = 'all';
        filterReservationsTable();
    }
</script>

<?php
    include(__DIR__ . "/layouts/footer.php");
?>
