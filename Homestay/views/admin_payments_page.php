<?php
require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/repository/PaymentRepository.php');
$paymentRepo = new PaymentRepository($conn ?? null);
$payments = $paymentRepo->getAllPayments();
$paidPayments = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'PAID');
$pendingRefunds = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'IN PROGRESS' && strtoupper((string)$p['reservation_status']) === 'CANCEL');
$refundedPayments = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'VOID');
$paidTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $paidPayments));
$pendingTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $pendingRefunds));
$refundedTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $refundedPayments));
$escapePayment = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
include(__DIR__ . '/layouts/head.php');
include(__DIR__ . '/layouts/header.php');
?>
<main class="admin-rooms-page admin-payments-page">
    <header class="admin-page-heading">
        <div>
            <p class="admin-eyebrow">ADMIN CONSOLE</p>
            <h1><i class="fa-solid fa-money-bill-transfer"></i> Payments &amp; Sales</h1>
            <p>Review refund requests and monitor homestay sales.</p>
        </div>
    </header>
    <?php if (!empty($paymentsNotice)): ?><div class="payments-notice" role="status"><?= $escapePayment($paymentsNotice) ?></div><?php endif; ?>
    <section class="admin-stats-ribbon">
        <div class="admin-stats-grid payments-stats-grid">
            <article class="stat-widget"><span class="stat-icon icon-success"><i class="fa-solid fa-chart-line"></i></span>
                <div>
                    <div class="stat-label">Paid Sales</div>
                    <div class="stat-value">RM <?= number_format($paidTotal, 2) ?></div>
                </div>
            </article>
            <article class="stat-widget"><span class="stat-icon icon-warning"><i class="fa-solid fa-clock"></i></span>
                <div>
                    <div class="stat-label">Refunds Awaiting Review</div>
                    <div class="stat-value"><?= count($pendingRefunds) ?> <small>RM <?= number_format($pendingTotal, 2) ?></small></div>
                </div>
            </article>
            <article class="stat-widget"><span class="stat-icon icon-info"><i class="fa-solid fa-receipt"></i></span>
                <div>
                    <div class="stat-label">Refunds Approved</div>
                    <div class="stat-value"><?= count($refundedPayments) ?> <small>RM <?= number_format($refundedTotal, 2) ?></small></div>
                </div>
            </article>
            <article class="stat-widget"><span class="stat-icon icon-primary"><i class="fa-solid fa-list"></i></span>
                <div>
                    <div class="stat-label">Payment Records</div>
                    <div class="stat-value"><?= count($payments) ?></div>
                </div>
            </article>
        </div>
    </section>
    <section class="admin-inventory-card">
        <div class="admin-card-header payments-card-header">
            <div>
                <h2 class="admin-card-title"><i class="fa-solid fa-file-invoice-dollar"></i> Payment Ledger &amp; Sales Report</h2>
                <span class="admin-card-subtitle">Cancelled bookings with paid transactions require a refund decision. Approving records the refund as VOID; rejecting keeps the payment PAID.</span>
            </div>
        </div>
        <form class="mc-filter-toolbar payments-toolbar" id="paymentFilterForm" role="search">
            <label class="mc-visually-hidden" for="paymentSearch">Search payment records</label>
            <div class="mc-search-field"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="paymentSearch" placeholder="Search payment, booking, or customer…"></div>
            <label class="mc-visually-hidden" for="paymentStatus">Filter payment status</label>
            <select id="paymentStatus">
                <option value="all">All Statuses</option>
                <option value="REFUND_REVIEW">Refund Review</option>
                <option value="IN PROGRESS">In Progress</option>
                <option value="PAID">Paid</option>
                <option value="VOID">Void</option>
            </select>
            <button type="submit" class="mc-filter-button"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            <button type="button" id="paymentReset" class="mc-reset-button">Reset</button>
        </form>
        <p class="mc-filter-results" id="paymentCount" aria-live="polite">Showing <?= count($payments) ?> of <?= count($payments) ?> records</p>
        <div class="payments-table-wrap">
            <table class="payments-table">
                <thead>
                    <tr>
                        <th>Payment / Booking</th>
                        <th>Customer</th>
                        <th>Payment Date</th>
                        <th>Method</th>
                        <th>Amount</th>
                        <th>Status / Action</th>
                    </tr>
                </thead>
                <tbody id="paymentRows">
                    <?php foreach ($payments as $payment): $status = strtoupper((string)$payment['payment_status']);
                        $canReview = $status === 'IN PROGRESS' && strtoupper((string)$payment['reservation_status']) === 'CANCEL'; ?>
                        <tr data-status="<?= $escapePayment($status) ?>" data-refund-review="<?= $canReview ? '1' : '0' ?>" data-search="<?= $escapePayment(strtolower($payment['payment_id'] . ' ' . $payment['reservation_id'] . ' ' . $payment['customer_name'] . ' ' . $payment['customer_email'])) ?>">
                            <td data-label="Payment / Booking"><strong class="payment-id"><?= $escapePayment($payment['payment_id']) ?></strong><small>Booking <?= $escapePayment('GHS-2026-' . $payment['reservation_id']) ?></small></td>
                            <td data-label="Customer"><?= $escapePayment($payment['customer_name']) ?><small><?= $escapePayment($payment['customer_email']) ?></small></td>
                            <td data-label="Payment Date"><?= $escapePayment($payment['payment_datetime']) ?></td>
                            <td data-label="Method"><?= $escapePayment($payment['payment_method']) ?></td>
                            <td data-label="Amount" class="payments-amount">RM <?= number_format((float)$payment['grand_total'], 2) ?></td>
                            <td data-label="Status / Action"><span class="payments-status status-<?= $escapePayment(strtolower(str_replace(' ', '-', $status))) ?>"><?= $escapePayment($status) ?></span>
                                <?php if ($canReview): ?><div class="payments-actions">
                                        <form method="post"><input type="hidden" name="payment_id" value="<?= $escapePayment($payment['payment_id']) ?>"><button name="decision" value="approve" class="payments-approve">Approve refund</button></form>
                                        <form method="post"><input type="hidden" name="payment_id" value="<?= $escapePayment($payment['payment_id']) ?>"><button name="decision" value="reject" class="payments-reject">Reject</button></form>
                                    </div><?php elseif ($status === 'VOID'): ?><small>Refund approved</small><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <div class="payments-empty" id="paymentEmpty" hidden>No payment records match this filter.</div>
        </div>
    </section>
</main>
<style>
    .admin-page-heading {
        margin-bottom: 34px
    }

    .admin-page-heading h1 {
        margin: 4px 0;
        font-size: 1.8rem;
        font-family: inherit;
        font-weight: 700;
        color: #0f172a
    }

    .admin-page-heading p {
        margin: 0;
        color: #64748b
    }

    .admin-eyebrow {
        color: #4f46e5 !important;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .12em
    }

    .payments-stats-grid {
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr))
    }

    .payments-stats-grid .stat-value {
        font-size: 1.2rem
    }

    .payments-stats-grid .stat-value small {
        font-size: .75rem;
        color: #64748b
    }

    .payments-card-header {
        align-items: flex-start
    }

    .payments-card-header .admin-card-subtitle {
        display: block;
        margin-top: 5px;
        font-weight: 400;
        line-height: 1.5
    }

    .payments-toolbar {
        margin: 18px 0 5px;
    }

    .payments-toolbar .mc-search-field input {
        font-family: inherit;
    }

    .payments-toolbar .mc-reset-button {
        text-align: center;
    }

    .payments-toolbar.mc-filter-toolbar {
        display: grid;
        grid-template-columns: minmax(180px, 1fr) 185px auto auto;
        gap: 10px;
        align-items: center;
    }

    .payments-toolbar .mc-search-field {
        position: relative;
    }

    .payments-toolbar .mc-search-field>i {
        position: absolute;
        top: 50%;
        left: 12px;
        transform: translateY(-50%);
        color: #64748b;
        font-size: .85rem;
    }

    .payments-toolbar .mc-search-field input,
    .payments-toolbar select {
        width: 100%;
        min-height: 40px;
        padding: 8px 11px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #fff;
        color: #1e293b;
        font: inherit;
        font-size: .84rem;
    }

    .payments-toolbar .mc-search-field input {
        padding-left: 34px;
    }

    .payments-toolbar .mc-search-field input:focus,
    .payments-toolbar select:focus {
        outline: 0;
        border-color: #6366f1;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, .13);
    }

    .payments-toolbar .mc-filter-button,
    .payments-toolbar .mc-reset-button {
        min-height: 40px;
        padding: 8px 13px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #fff;
        color: #334155;
        font: inherit;
        font-size: .82rem;
        font-weight: 700;
        cursor: pointer;
        white-space: nowrap;
    }

    .payments-toolbar .mc-filter-button {
        border-color: #4f46e5;
        background: #4f46e5;
        color: #fff;
    }

    .mc-visually-hidden {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .mc-filter-results {
        margin: 0 0 10px;
        color: #64748b;
        font-size: .78rem;
    }

    .payments-table-wrap {
        overflow: auto
    }

    .payments-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 850px
    }

    .payments-table th,
    .payments-table td {
        text-align: left;
        padding: 13px 14px;
        border-bottom: 1px solid #edf0f5;
        font-size: .82rem
    }

    .payments-table th {
        background: #f8fafc;
        color: #64748b;
        font-size: .7rem;
        text-transform: uppercase
    }

    .payments-table .payment-id {
        color: #4f46e5;
    }

    .payments-table td small {
        display: block;
        margin-top: 4px;
        color: #64748b
    }

    .payments-amount {
        font-weight: 800;
        white-space: nowrap
    }

    .payments-status {
        display: inline-flex;
        padding: 5px 9px;
        border-radius: 99px;
        font-size: .68rem;
        font-weight: 800
    }

    .status-paid {
        background: #dcfce7;
        color: #047857
    }

    .status-void {
        background: #f1f5f9;
        color: #64748b
    }

    .status-in-progress {
        background: #fef3c7;
        color: #b45309
    }

    .payments-actions {
        display: flex;
        gap: 6px;
        margin-top: 8px
    }

    .payments-actions form {
        margin: 0
    }

    .payments-actions button {
        padding: 6px 8px;
        border: 0;
        border-radius: 6px;
        font-size: .7rem;
        font-weight: 700;
        cursor: pointer
    }

    .payments-approve {
        background: #059669;
        color: #fff
    }

    .payments-reject {
        background: #fff;
        border: 1px solid #fb7185 !important;
        color: #e11d48
    }

    .payments-empty {
        padding: 30px;
        text-align: center;
        color: #64748b
    }

    .payments-notice {
        margin: 0 0 16px;
        padding: 12px 16px;
        border-radius: 8px;
        background: #eff6ff;
        color: #1d4ed8
    }

    .payments-table tr[hidden] {
        display: none
    }

    @media(max-width:700px) {
        .payments-toolbar.mc-filter-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .payments-toolbar .mc-search-field {
            grid-column: 1 / -1;
        }

        .payments-toolbar select {
            grid-column: 1 / -1;
        }

        .payments-toolbar .mc-filter-button,
        .payments-toolbar .mc-reset-button {
            width: 100%;
        }
    }

    @media(max-width:620px) {
        .admin-payments-page {
            width: calc(100% - 24px);
            padding: 22px 0 40px;
        }

        .admin-payments-page .admin-page-heading {
            margin-bottom: 18px;
        }

        .admin-payments-page .admin-page-heading h1 {
            font-size: 1.45rem;
            line-height: 1.2;
        }

        .payments-stats-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }

        .payments-stats-grid .stat-widget {
            min-width: 0;
            padding: 11px;
            gap: 8px;
        }

        .payments-stats-grid .stat-label {
            font-size: .64rem;
            line-height: 1.2;
        }

        .payments-stats-grid .stat-value {
            font-size: 1rem;
            overflow-wrap: anywhere;
        }

        .admin-payments-page .admin-inventory-card {
            padding: 14px 12px;
        }

        .payments-card-header {
            margin-bottom: 14px;
            padding-bottom: 14px;
        }

        .payments-card-header .admin-card-title {
            font-size: 1.05rem;
            line-height: 1.3;
        }

        .payments-card-header .admin-card-subtitle {
            font-size: .78rem;
        }

        .payments-toolbar {
            gap: 8px;
        }

        .payments-table-wrap {
            overflow: visible;
        }

        .payments-table {
            display: block;
            min-width: 0;
        }

        .payments-table thead {
            display: none;
        }

        .payments-table tbody {
            display: grid;
            gap: 10px;
        }

        .payments-table tbody tr {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            overflow: hidden;
            border: 1px solid #dce4ef;
            border-radius: 9px;
            background: #fff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, .04);
        }

        .payments-table tbody td {
            min-width: 0;
            padding: 9px 11px;
            border-bottom: 1px solid #edf0f5;
            overflow-wrap: anywhere;
            font-size: .78rem;
        }

        .payments-table tbody td::before {
            display: block;
            margin-bottom: 4px;
            color: #64748b;
            content: attr(data-label);
            font-size: .64rem;
            font-weight: 700;
            letter-spacing: .03em;
            text-transform: uppercase;
        }

        .payments-table tbody td:first-child,
        .payments-table tbody td:nth-child(2),
        .payments-table tbody td:last-child {
            grid-column: 1 / -1;
        }

        .payments-table tbody td:first-child {
            background: #f8fafc;
        }

        .payments-table td small {
            overflow-wrap: anywhere;
        }

        .payments-table .payments-amount {
            white-space: normal;
        }

        .payments-actions {
            flex-wrap: wrap;
        }

        .payments-actions button {
            min-height: 34px;
        }

        .payments-empty {
            padding: 22px 12px;
        }
    }
</style>
<script>
    (() => {
        const rows = [...document.querySelectorAll('#paymentRows tr')],
            search = document.getElementById('paymentSearch'),
            status = document.getElementById('paymentStatus'),
            empty = document.getElementById('paymentEmpty'),
            count = document.getElementById('paymentCount');

        function apply() {
            const q = search.value.trim().toLowerCase();
            let n = 0;
            rows.forEach(row => {
                const statusMatch = status.value === 'all'
                    || (status.value === 'REFUND_REVIEW' ? row.dataset.refundReview === '1' : row.dataset.status === status.value);
                const show = statusMatch && row.dataset.search.includes(q);
                row.hidden = !show;
                if (show) n++;
            });
            count.textContent = `Showing ${n} of ${rows.length} record${rows.length === 1 ? '' : 's'}`;
            empty.hidden = n !== 0;
        }

        const urlParams = new URLSearchParams(window.location.search);
        const initialSearch = (urlParams.get('search') || '').trim();
        const initialStatus = (urlParams.get('status') || '').trim().toUpperCase();
        if (initialSearch) {
            search.value = initialSearch;
        }
        if (['ALL', 'REFUND_REVIEW', 'IN PROGRESS', 'PAID', 'VOID'].includes(initialStatus)) {
            status.value = initialStatus === 'ALL' ? 'all' : initialStatus;
        }
        if (initialSearch || initialStatus) {
            apply();
        }

        document.getElementById('paymentFilterForm').addEventListener('submit', event => {
            event.preventDefault();
            apply();
        });
        status.addEventListener('change', apply);
        document.getElementById('paymentReset').addEventListener('click', () => {
            search.value = '';
            status.value = 'all';
            if (window.location.search) {
                window.history.replaceState({}, '', window.location.pathname);
            }
            apply();
        });
    })();
</script>
<?php include(__DIR__ . '/layouts/footer.php'); ?>