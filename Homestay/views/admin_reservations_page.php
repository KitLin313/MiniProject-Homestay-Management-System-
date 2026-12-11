<?php
    $currentPage = "admin_reservations";

    // Ensure database connection is active
    if (!isset($conn) || !$conn) {
        require_once(__DIR__ . "/../config/db/database.php");
    }

    require_once(__DIR__ . "/../app/helper/AuthGuard.php");
    require_admin('admin_reservations', false, $conn ?? null);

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
        min-width: 0;
    }

    .dcr-pill-row {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 6px;
        margin-bottom: 10px;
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
    }

    .dcr-headline {
        font-size: 1.08rem;
        font-weight: 800;
        color: #0f172a;
        margin-bottom: 6px;
        overflow-wrap: break-word;
    }

    .dcr-submeta {
        font-size: 0.82rem;
        color: #475569;
        margin-bottom: 10px;
        overflow-wrap: anywhere;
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
        gap: 5px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        color: #1e293b;
        border-radius: 6px;
        padding: 4px 9px;
        font-size: 0.76rem;
        font-weight: 600;
        max-width: 100%;
    }

    .dcr-inline-hint {
        display: inline-block;
        margin-top: 6px;
        font-size: 0.72rem;
        font-weight: 600;
        color: #b45309;
        background: #fffbeb;
        border: 1px solid #fde68a;
        padding: 2px 7px;
        border-radius: 4px;
    }

    .res-ref-code {
        color: #4f46e5;
        display: block;
        font-weight: 700;
    }

    .res-booked-date {
        display: block;
        font-size: 0.74rem;
        color: #64748b;
        margin-top: 1px;
    }

    .res-guest-name {
        color: #0f172a;
        display: block;
        font-weight: 700;
    }

    .res-guest-email {
        display: block;
        font-size: 0.76rem;
        color: #64748b;
        overflow-wrap: anywhere;
        word-break: break-word;
    }

    .res-rooms-list {
        display: flex;
        flex-wrap: wrap;
        gap: 5px;
        align-items: center;
    }

    .res-stay-range {
        color: #0f172a;
        display: block;
        font-weight: 700;
    }

    .res-stay-nights {
        display: inline-block;
        font-size: 0.75rem;
        color: #64748b;
    }

    .res-amount-value {
        color: #16a34a;
        display: block;
        font-weight: 700;
    }

    .res-payment-method {
        display: block;
        font-size: 0.74rem;
        color: #64748b;
    }

    .res-cell-actions {
        text-align: right;
    }

    .res-cancel-btn {
        padding: 5px 12px;
        font-size: 0.78rem;
    }

    .res-cancelled-note {
        font-size: 0.76rem;
        color: #94a3b8;
        font-weight: 600;
    }

    .res-empty-card {
        text-align: center;
        padding: 36px 20px;
        color: #64748b;
    }

    .res-empty-reset-btn {
        margin-top: 12px;
        padding: 6px 14px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        transition: all 0.2s ease;
    }

    .res-empty-reset-btn:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }

    @media (min-width: 769px) {
        #reservations-ledger-table {
            white-space: normal;
        }

        #reservations-ledger-table th {
            padding: 12px 7px;
            font-size: 0.69rem;
            line-height: 1.25;
            white-space: nowrap;
        }

        #reservations-ledger-table td {
            padding: 12px 7px;
            font-size: 0.81rem;
        }

        #reservations-ledger-table th:first-child,
        #reservations-ledger-table td:first-child {
            padding-left: 12px;
        }

        #reservations-ledger-table th:last-child,
        #reservations-ledger-table td:last-child {
            padding-right: 12px;
        }

        #reservations-ledger-table .res-status-badge {
            padding: 4px 10px;
            font-size: 0.72rem;
        }

        #reservations-ledger-table .room-chip-sm {
            white-space: nowrap;
            font-size: 0.74rem;
            padding: 3px 8px;
        }

        #reservations-ledger-table td.res-cell-ref,
        #reservations-ledger-table td.res-cell-dates,
        #reservations-ledger-table td.res-cell-amount,
        #reservations-ledger-table td.res-cell-actions {
            white-space: nowrap;
        }

        #reservations-ledger-table .res-guest-email {
            font-size: 0.72rem;
            overflow-wrap: normal;
            word-break: normal;
            white-space: nowrap;
        }

        #reservations-ledger-table td.res-cell-rooms {
            white-space: normal;
            min-width: 175px;
        }

        #reservations-ledger-table .room-chip-sm {
            white-space: nowrap;
        }
    }

    @media (max-width: 768px) {
        .dcr-section-card {
            padding: 16px 12px;
            margin-bottom: 18px;
        }

        .dcr-section-card .inventory-count-pill {
            width: auto;
            height: auto;
            align-self: flex-start;
            border-radius: 9999px;
            padding: 5px 12px;
            font-size: 0.76rem;
        }

        .dcr-request-card {
            padding: 16px 14px;
            gap: 14px;
        }

        .res-filters-group {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 8px;
            width: 100%;
            align-items: center;
        }

        .res-filters-group .filter-select-custom {
            grid-column: 1 / -1;
            width: 100%;
            font-size: 0.84rem;
            padding: 9px 32px 9px 12px;
        }

        .res-filters-group .res-count-pill {
            width: 100%;
            height: 40px;
            background: #f8fafc;
            border: 1px dashed #cbd5e1;
            color: #475569;
            font-size: 0.78rem;
            border-radius: 10px;
            padding: 0 12px;
            justify-content: flex-start;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .res-filters-group .btn-reset-filters {
            width: auto;
            height: 40px;
            padding: 0 14px;
            white-space: nowrap;
        }

        #reservations-ledger-table tbody {
            gap: 14px;
        }

        #reservations-ledger-table tbody tr.res-ledger-row {
            grid-template-columns: minmax(0, 1fr) auto;
            gap: 10px 12px;
            padding: 14px;
            border-radius: 14px;
            align-items: start;
        }

        #reservations-ledger-table tbody tr.res-ledger-row.is-cancelled {
            background: #fafafa;
        }

        #reservations-ledger-table tbody tr.res-ledger-row td {
            min-width: 0;
        }

        #reservations-ledger-table tbody td.res-cell-ref {
            order: 1;
            grid-column: 1 / 2;
            align-self: center;
        }

        #reservations-ledger-table tbody td.res-cell-ref .res-ref-code {
            font-size: 0.94rem;
            font-weight: 800;
            letter-spacing: -0.01em;
        }

        #reservations-ledger-table tbody td.res-cell-ref .res-booked-date {
            font-size: 0.73rem;
            margin-top: 2px;
        }

        #reservations-ledger-table tbody td.res-cell-status {
            order: 2;
            grid-column: 2 / 3;
            justify-self: end;
            align-self: center;
            text-align: right !important;
        }

        #reservations-ledger-table tbody td.res-cell-status .res-status-badge {
            padding: 4px 10px;
            font-size: 0.72rem;
        }

        #reservations-ledger-table tbody td.res-cell-resident {
            order: 3;
            grid-column: 1 / -1;
            padding-top: 10px;
            border-top: 1px solid #f1f5f9;
        }

        #reservations-ledger-table tbody td.res-cell-rooms {
            order: 4;
            grid-column: 1 / -1;
            white-space: normal;
        }

        #reservations-ledger-table tbody td.res-cell-dates {
            order: 5;
            grid-column: 1 / -1;
            background: #f8fafc;
            border: 1px solid #eef2f6;
            border-radius: 10px;
            padding: 10px 12px;
        }

        #reservations-ledger-table tbody td.res-cell-amount {
            order: 6;
            grid-column: 1 / 2;
            background: #f8fafc;
            border: 1px solid #eef2f6;
            border-radius: 10px;
            padding: 9px 11px;
            height: 100%;
        }

        #reservations-ledger-table tbody td.res-cell-payment {
            order: 7;
            grid-column: 2 / 3;
            background: #f8fafc;
            border: 1px solid #eef2f6;
            border-radius: 10px;
            padding: 9px 11px;
            height: 100%;
            min-width: 96px;
        }

        #reservations-ledger-table tbody td.res-cell-actions {
            order: 8;
            grid-column: 1 / -1;
            padding-top: 10px;
            border-top: 1px solid #f1f5f9;
            text-align: center !important;
        }

        #reservations-ledger-table tbody td.res-cell-resident::before,
        #reservations-ledger-table tbody td.res-cell-rooms::before,
        #reservations-ledger-table tbody td.res-cell-dates::before,
        #reservations-ledger-table tbody td.res-cell-amount::before,
        #reservations-ledger-table tbody td.res-cell-payment::before {
            content: attr(data-label);
            display: block;
            font-size: 0.67rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.45px;
            color: #64748b;
            margin-bottom: 5px;
        }

        #reservations-ledger-table tbody td.res-cell-resident::before {
            margin-bottom: 3px;
        }

        .res-guest-name {
            font-size: 0.92rem;
        }

        .res-guest-email {
            font-size: 0.78rem;
            margin-top: 1px;
        }

        .res-rooms-list {
            gap: 6px;
        }

        .room-chip-sm {
            padding: 5px 10px;
            font-size: 0.78rem;
            line-height: 1.3;
            white-space: normal;
        }

        .res-stay-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 6px;
        }

        .res-stay-range {
            font-size: 0.86rem;
        }

        .res-stay-nights {
            font-size: 0.72rem;
            font-weight: 700;
            color: #4f46e5;
            background: #eef2ff;
            border: 1px solid #c7d2fe;
            padding: 2px 8px;
            border-radius: 9999px;
            white-space: nowrap;
        }

        .res-amount-value {
            font-size: 0.94rem;
            font-weight: 800;
        }

        .res-payment-method {
            font-size: 0.74rem;
            margin-top: 2px;
        }

        .res-cancel-btn {
            width: 100%;
            justify-content: center;
            min-height: 38px;
            padding: 8px 14px;
            font-size: 0.82rem;
        }

        .res-cancelled-note {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            width: 100%;
            min-height: 34px;
            background: #f1f5f9;
            border-radius: 8px;
            color: #64748b;
            font-size: 0.78rem;
        }

        #reservations-ledger-table tbody tr.res-empty-row {
            grid-template-columns: 1fr;
            padding: 0;
            border-style: dashed;
            border-color: #cbd5e1;
        }

        #reservations-ledger-table tbody tr.res-empty-row td {
            grid-column: 1 / -1;
            text-align: center !important;
        }

        .res-empty-card {
            padding: 28px 16px;
        }
    }

    @media (max-width: 576px) {
        .dcr-section-card {
            padding: 14px 12px;
        }

        .dcr-dates-compare {
            flex-direction: column;
            align-items: stretch;
            gap: 8px;
        }

        .dcr-dates-compare > i {
            transform: rotate(90deg);
            align-self: center;
        }

        .dcr-date-block {
            width: 100%;
        }

        .dcr-actions {
            width: 100%;
            display: flex;
            gap: 8px;
        }

        .dcr-actions .btn-dcr-approve {
            flex: 1;
            justify-content: center;
        }
    }

    @media (max-width: 360px) {
        .res-filters-group {
            grid-template-columns: minmax(0, 1fr) auto;
        }

        .res-filters-group .res-count-pill {
            font-size: 0.74rem;
            padding: 0 10px;
        }
    }
</style>

<main class="admin-rooms-page">

    <!-- Admin Reservations KPI Ribbon -->
    <div class="admin-stats-ribbon">
        <div class="admin-stats-grid">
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
                    <div class="dcr-request-card" <?= $idx === 0 ? 'id="date-change-req-row"' : '' ?> data-request-id="<?= htmlspecialchars($req['request_id']) ?>" data-booking-ref="<?= htmlspecialchars($req['booking_reference']) ?>" data-customer-name="<?= htmlspecialchars($req['customer_name']) ?>">
                        <div class="dcr-request-info">
                            <div class="dcr-pill-row">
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
        <div class="inventory-filters-toolbar res-filters-toolbar">
            <div class="search-box-wrapper">
                <i class="fas fa-search search-icon"></i>
                <input type="text" id="res-search-input" placeholder="Search Ref #, guest, or room..." oninput="handleResSearchInput(this)">
                <button type="button" class="search-clear-btn" id="res-search-clear-btn" onclick="clearResSearchInput()" title="Clear search">&times;</button>
            </div>

            <div class="filters-group res-filters-group">
                <select id="res-status-filter" class="filter-select-custom" onchange="filterReservationsTable()">
                    <option value="all">All Reservation Statuses</option>
                    <option value="CONFIRM">Confirmed</option>
                    <option value="PENDING">Pending Approval</option>
                    <option value="CANCEL">Cancelled</option>
                </select>

                <span class="inventory-count-pill res-count-pill" id="res-count-display">
                    <?= $totalReservations ?> <?= $totalReservations === 1 ? 'Reservation' : 'Reservations' ?>
                </span>

                <button type="button" onclick="resetReservationFilters()" class="btn-reset-filters" title="Reset filters">
                    <i class="fas fa-rotate-left"></i> Reset
                </button>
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
                        <tr class="res-empty-row">
                            <td colspan="8" class="res-empty-card">
                                <i class="fas fa-inbox fa-2x" style="display:block; margin-bottom:10px; opacity:0.45;"></i>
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
                        <tr class="res-ledger-row <?= $resStatus === 'CANCEL' ? 'is-cancelled' : '' ?>" data-res-status="<?= htmlspecialchars($resStatus) ?>">
                            <td class="res-cell-ref">
                                <strong class="res-ref-code"><?= htmlspecialchars($res['booking_reference']) ?></strong>
                                <span class="res-booked-date">Booked <?= date('d M Y', strtotime($res['reserve_date'])) ?></span>
                            </td>
                            <td class="res-cell-resident" data-label="Resident">
                                <strong class="res-guest-name"><?= htmlspecialchars($res['customer_name']) ?></strong>
                                <span class="res-guest-email"><?= htmlspecialchars($res['customer_email']) ?></span>
                            </td>
                            <td class="res-cell-rooms" data-label="Assigned Suite(s)">
                                <div class="res-rooms-list">
                                    <?php if (!empty($res['rooms'])): ?>
                                        <?php foreach ($res['rooms'] as $rm): ?>
                                            <span class="room-chip-sm">
                                                <i class="fas fa-bed" style="color: #4f46e5;"></i>
                                                <span><?= htmlspecialchars($rm['room_name']) ?></span>
                                            </span>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <span style="color: #94a3b8;">No rooms linked</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="res-cell-dates" data-label="Stay Period">
                                <?php if (!empty($res['check_in_date']) && !empty($res['check_out_date'])): ?>
                                    <div class="res-stay-summary">
                                        <strong class="res-stay-range">
                                            <?= date('d M Y', strtotime($res['check_in_date'])) ?> &ndash; <?= date('d M Y', strtotime($res['check_out_date'])) ?>
                                        </strong>
                                        <span class="res-stay-nights"><?= (int)$res['duration'] ?> <?= (int)$res['duration'] === 1 ? 'Night' : 'Nights' ?></span>
                                    </div>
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
                            <td class="res-cell-amount" data-label="Total Amount">
                                <strong class="res-amount-value">RM <?= number_format((float)$res['grand_total'], 2) ?></strong>
                                <span class="res-payment-method"><?= htmlspecialchars($res['payment_method']) ?></span>
                            </td>
                            <td class="col-center res-cell-payment" data-label="Payment">
                                <span class="pay-status-badge <?= $payBadgeClass ?>"><?= htmlspecialchars($payStatus) ?></span>
                            </td>
                            <td class="col-center res-cell-status" data-label="Booking Status">
                                <?= $resBadgeHtml ?>
                            </td>
                            <td class="res-cell-actions">
                                <?php if ($resStatus !== 'CANCEL'): ?>
                                    <button type="button"
                                            class="btn-dcr-reject res-cancel-btn"
                                            onclick="handleCancelReservation('<?= htmlspecialchars($res['reservation_id'], ENT_QUOTES) ?>', '<?= htmlspecialchars($res['booking_reference'], ENT_QUOTES) ?>', this)"
                                            title="Cancel reservation and release rooms">
                                        <i class="fas fa-ban"></i> Cancel
                                    </button>
                                <?php else: ?>
                                    <span class="res-cancelled-note"><i class="fas fa-ban"></i> Cancelled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <tr id="res-no-match-row" class="res-empty-row" style="display: none;">
                            <td colspan="8" class="res-empty-card">
                                <i class="fas fa-magnifying-glass fa-2x" style="display:block; margin-bottom:10px; opacity:0.4;"></i>
                                No reservations match your search or status filter.
                                <div>
                                    <button type="button" class="res-empty-reset-btn" onclick="resetReservationFilters()">
                                        <i class="fas fa-rotate-left"></i> Reset Filters
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
    const RESERVATIONS_API_URL = '/Mini_Project/Homestay/public/api/reservations.php';

    function showAdminAlert(options) {
        if (window.Swal) {
            return Swal.fire(options);
        }
        if (options && options.showCancelButton) {
            return Promise.resolve({
                isConfirmed: window.confirm(`${options.title || 'Confirm'}\n${options.text || ''}`)
            });
        }
        window.alert(`${(options && options.title) || 'Notice'}\n${(options && options.text) || ''}`);
        return Promise.resolve({ isConfirmed: true });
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
        const isApprove = decision === 'approve';
        const actionName = isApprove ? 'approve_date_change' : 'reject_date_change';
        const card = btnEl ? btnEl.closest('.dcr-request-card') : null;
        const bookingRef = card ? (card.dataset.bookingRef || '') : '';
        const customerName = card ? (card.dataset.customerName || '') : '';
        const refLabel = bookingRef ? ` (${bookingRef}${customerName ? ` • ${customerName}` : ''})` : '';

        const confirmResult = await showAdminAlert({
            icon: isApprove ? 'question' : 'warning',
            title: isApprove ? 'Approve Date Change Request?' : 'Reject Date Change Request?',
            text: isApprove
                ? `Approve request ${requestId}${refLabel}? The reservation stay dates will be updated immediately.`
                : `Reject request ${requestId}${refLabel}? The customer's original confirmed stay dates will remain unchanged.`,
            showCancelButton: true,
            confirmButtonText: isApprove ? 'Yes, Approve' : 'Yes, Reject',
            cancelButtonText: 'Cancel',
            confirmButtonColor: isApprove ? '#16a34a' : '#dc2626',
            cancelButtonColor: '#64748b',
            reverseButtons: true
        });

        if (!confirmResult || !confirmResult.isConfirmed) {
            return;
        }

        const buttons = card ? card.querySelectorAll('button') : [];
        const originalHtml = btnEl ? btnEl.innerHTML : '';

        buttons.forEach(b => { b.disabled = true; });
        if (btnEl) {
            btnEl.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${isApprove ? 'Approving...' : 'Rejecting...'}`;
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
                if (result.data) {
                    renderDashboardData(result.data);
                }
                await showAdminAlert({
                    icon: isApprove ? 'success' : 'error',
                    title: isApprove ? 'Date Change Approved' : 'Date Change Rejected',
                    text: result.message || (isApprove ? 'Date change request has been approved.' : 'Date change request has been rejected.'),
                    confirmButtonText: 'OK',
                    confirmButtonColor: isApprove ? '#16a34a' : '#dc2626'
                });
            } else {
                buttons.forEach(b => { b.disabled = false; });
                if (btnEl) btnEl.innerHTML = originalHtml;
                await showAdminAlert({
                    icon: 'error',
                    title: isApprove ? 'Approval Failed' : 'Rejection Failed',
                    text: result.message || 'Unable to process date change request.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#dc2626'
                });
            }
        } catch (err) {
            buttons.forEach(b => { b.disabled = false; });
            if (btnEl) btnEl.innerHTML = originalHtml;
            await showAdminAlert({
                icon: 'error',
                title: 'Network Error',
                text: 'Network error while communicating with reservations API.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#dc2626'
            });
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
                    <div class="dcr-request-card" ${idx === 0 ? 'id="date-change-req-row"' : ''} data-request-id="${escapeHtml(req.request_id)}" data-booking-ref="${escapeHtml(req.booking_reference)}" data-customer-name="${escapeHtml(req.customer_name)}">
                        <div class="dcr-request-info">
                            <div class="dcr-pill-row">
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
                tbody.innerHTML = `<tr class="res-empty-row"><td colspan="8" class="res-empty-card"><i class="fas fa-inbox fa-2x" style="display:block; margin-bottom:10px; opacity:0.45;"></i>No reservations found in the ledger.</td></tr>`;
            } else {
                const rowsHtml = reservations.map(res => {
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
                        ? res.rooms.map(rm => `<span class="room-chip-sm"><i class="fas fa-bed" style="color: #4f46e5;"></i> <span>${escapeHtml(rm.room_name)}</span></span>`).join('')
                        : '<span style="color: #94a3b8;">No rooms linked</span>';

                    const nightsCount = Number(res.duration);
                    const nightsLabel = nightsCount === 1 ? 'Night' : 'Nights';
                    const stayHtml = (res.check_in_date && res.check_out_date)
                        ? `<div class="res-stay-summary"><strong class="res-stay-range">${formatDisplayDate(res.check_in_date)} &ndash; ${formatDisplayDate(res.check_out_date)}</strong><span class="res-stay-nights">${nightsCount} ${nightsLabel}</span></div>`
                        : '<span style="color: #94a3b8;">&mdash;</span>';

                    const dcrHintHtml = (dcr && String(dcr.status).toUpperCase() === 'PENDING')
                        ? `<div><span class="dcr-inline-hint">Req: ${formatDisplayDate(dcr.requested_check_in)} (${Number(dcr.requested_duration)}n)</span></div>`
                        : '';

                    const actionHtml = resStatus !== 'CANCEL'
                        ? `<button type="button" class="btn-dcr-reject res-cancel-btn" onclick="handleCancelReservation('${escapeHtml(res.reservation_id)}', '${escapeHtml(res.booking_reference)}', this)" title="Cancel reservation and release rooms"><i class="fas fa-ban"></i> Cancel</button>`
                        : `<span class="res-cancelled-note"><i class="fas fa-ban"></i> Cancelled</span>`;

                    return `
                    <tr class="res-ledger-row ${resStatus === 'CANCEL' ? 'is-cancelled' : ''}" data-res-status="${escapeHtml(resStatus)}">
                        <td class="res-cell-ref">
                            <strong class="res-ref-code">${escapeHtml(res.booking_reference)}</strong>
                            <span class="res-booked-date">Booked ${formatDisplayDate(res.reserve_date)}</span>
                        </td>
                        <td class="res-cell-resident" data-label="Resident">
                            <strong class="res-guest-name">${escapeHtml(res.customer_name)}</strong>
                            <span class="res-guest-email">${escapeHtml(res.customer_email)}</span>
                        </td>
                        <td class="res-cell-rooms" data-label="Assigned Suite(s)"><div class="res-rooms-list">${roomsHtml}</div></td>
                        <td class="res-cell-dates" data-label="Stay Period">${stayHtml}${dcrHintHtml}</td>
                        <td class="res-cell-amount" data-label="Total Amount">
                            <strong class="res-amount-value">RM ${Number(res.grand_total || 0).toFixed(2)}</strong>
                            <span class="res-payment-method">${escapeHtml(res.payment_method || 'Card')}</span>
                        </td>
                        <td class="col-center res-cell-payment" data-label="Payment"><span class="pay-status-badge ${payBadgeClass}">${escapeHtml(payStatus)}</span></td>
                        <td class="col-center res-cell-status" data-label="Booking Status">${resBadge}</td>
                        <td class="res-cell-actions">${actionHtml}</td>
                    </tr>`;
                }).join('');

                const noMatchHtml = `
                    <tr id="res-no-match-row" class="res-empty-row" style="display: none;">
                        <td colspan="8" class="res-empty-card">
                            <i class="fas fa-magnifying-glass fa-2x" style="display:block; margin-bottom:10px; opacity:0.4;"></i>
                            No reservations match your search or status filter.
                            <div>
                                <button type="button" class="res-empty-reset-btn" onclick="resetReservationFilters()">
                                    <i class="fas fa-rotate-left"></i> Reset Filters
                                </button>
                            </div>
                        </td>
                    </tr>`;

                tbody.innerHTML = rowsHtml + noMatchHtml;
            }
        }

        filterReservationsTable();
    }

    async function handleCancelReservation(reservationId, bookingRef, btnEl) {
        const confirmResult = await showAdminAlert({
            icon: 'warning',
            title: 'Cancel Reservation?',
            text: `Cancel reservation ${bookingRef}? Any paid transaction will be sent for admin refund review and the room(s) will be released.`,
            showCancelButton: true,
            confirmButtonText: 'Yes, Cancel Booking',
            cancelButtonText: 'Keep Booking',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b',
            reverseButtons: true
        });

        if (!confirmResult || !confirmResult.isConfirmed) {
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
                if (result.data) {
                    renderDashboardData(result.data);
                }
                await showAdminAlert({
                    icon: 'success',
                    title: 'Reservation Cancelled',
                    text: result.message || `Reservation ${bookingRef} has been cancelled.`,
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#4f46e5'
                });
            } else {
                if (btnEl) {
                    btnEl.disabled = false;
                    btnEl.innerHTML = originalHtml;
                }
                await showAdminAlert({
                    icon: 'error',
                    title: 'Cancellation Failed',
                    text: result.message || 'Unable to cancel reservation.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#dc2626'
                });
            }
        } catch (err) {
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.innerHTML = originalHtml;
            }
            await showAdminAlert({
                icon: 'error',
                title: 'Network Error',
                text: 'Network error while cancelling reservation.',
                confirmButtonText: 'OK',
                confirmButtonColor: '#dc2626'
            });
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
        const noMatchRow = document.getElementById('res-no-match-row');

        const searchVal = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const statusVal = statusSelect ? statusSelect.value : 'all';

        let visibleCount = 0;
        const totalCount = rows.length;

        rows.forEach(row => {
            const rowText = (row.textContent || '').toLowerCase();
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

        if (noMatchRow) {
            noMatchRow.style.display = (totalCount > 0 && visibleCount === 0) ? '' : 'none';
        }

        if (countPill) {
            const unit = totalCount === 1 ? 'Reservation' : 'Reservations';
            countPill.textContent = visibleCount === totalCount
                ? `${totalCount} ${unit}`
                : `Showing ${visibleCount} of ${totalCount} ${unit}`;
        }
    }

    function resetReservationFilters() {
        const searchInput = document.getElementById('res-search-input');
        const clearBtn = document.getElementById('res-search-clear-btn');
        const statusSelect = document.getElementById('res-status-filter');
        if (searchInput) searchInput.value = '';
        if (clearBtn) clearBtn.style.display = 'none';
        if (statusSelect) statusSelect.value = 'all';
        if (window.location.search) {
            window.history.replaceState({}, '', window.location.pathname);
        }
        filterReservationsTable();
    }

    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        const initialSearch = (urlParams.get('search') || '').trim();
        const initialStatus = (urlParams.get('status') || '').trim().toUpperCase();
        const initialRequestId = (urlParams.get('request_id') || '').trim();

        const searchInput = document.getElementById('res-search-input');
        const clearBtn = document.getElementById('res-search-clear-btn');
        const statusSelect = document.getElementById('res-status-filter');

        if (initialSearch && searchInput) {
            searchInput.value = initialSearch;
            if (clearBtn) clearBtn.style.display = 'block';
        }
        if (statusSelect && ['ALL', 'CONFIRM', 'PENDING', 'CANCEL'].includes(initialStatus)) {
            statusSelect.value = initialStatus === 'ALL' ? 'all' : initialStatus;
        }
        if (initialSearch || initialStatus) {
            filterReservationsTable();
        }

        if (initialRequestId) {
            const targetCard = document.querySelector(`.dcr-request-card[data-request-id="${CSS.escape(initialRequestId)}"]`);
            if (targetCard) {
                targetCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    });
</script>

<?php
    include(__DIR__ . "/layouts/footer.php");
?>
