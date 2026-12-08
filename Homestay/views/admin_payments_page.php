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
                <p>Cancelled bookings with paid transactions require a refund decision. Approving records the refund as VOID; rejecting keeps the payment PAID.</p>
            </div>
        </div>
        <div class="payments-toolbar"><input id="paymentSearch" type="search" placeholder="Search payment, booking, or customer…" aria-label="Search payment records"><select id="paymentStatus" aria-label="Filter payment status">
                <option value="all">All statuses</option>
                <option>IN PROGRESS</option>
                <option>PAID</option>
                <option>VOID</option>
            </select><button type="button" id="paymentReset" class="btn-admin-secondary"><i class="fa-solid fa-rotate-left"></i> Reset</button><span id="paymentCount"><?= count($payments) ?> records</span></div>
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
                        <tr data-status="<?= $escapePayment($status) ?>" data-search="<?= $escapePayment(strtolower($payment['payment_id'] . ' ' . $payment['reservation_id'] . ' ' . $payment['customer_name'] . ' ' . $payment['customer_email'])) ?>">
                            <td><strong><?= $escapePayment($payment['payment_id']) ?></strong><small>Booking <?= $escapePayment($payment['reservation_id']) ?></small></td>
                            <td><?= $escapePayment($payment['customer_name']) ?><small><?= $escapePayment($payment['customer_email']) ?></small></td>
                            <td><?= $escapePayment($payment['payment_datetime']) ?></td>
                            <td><?= $escapePayment($payment['payment_method']) ?></td>
                            <td class="payments-amount">RM <?= number_format((float)$payment['grand_total'], 2) ?></td>
                            <td><span class="payments-status status-<?= $escapePayment(strtolower(str_replace(' ', '-', $status))) ?>"><?= $escapePayment($status) ?></span>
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
    .payments-page-heading {
        margin-bottom: 20px
    }

    .admin-page-heading h1 {
        margin: 4px 0;
        font-size: 1.8rem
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

    .payments-card-header p {
        margin: 5px 0 0;
        color: #64748b;
        font-size: .82rem;
        line-height: 1.5
    }

    .payments-toolbar {
        display: flex;
        gap: 10px;
        align-items: center;
        margin: 14px 0;
        padding: 12px;
        border: 1px solid #dbe4f0;
        border-radius: 10px;
        background: #fff
    }

    .payments-toolbar input {
        flex: 1;
        min-width: 150px
    }

    .payments-toolbar input,
    .payments-toolbar select,
    .payments-toolbar button {
        min-height: 40px;
        padding: 8px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #fff;
        color: #334155;
        font: inherit
    }

    .payments-toolbar span {
        white-space: nowrap;
        color: #64748b;
        font-size: .8rem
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
        .payments-toolbar {
            align-items: stretch;
            flex-direction: column
        }

        .payments-toolbar input {
            min-width: 0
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
                const show = (status.value === 'all' || row.dataset.status === status.value) && row.dataset.search.includes(q);
                row.hidden = !show;
                if (show) n++;
            });
            count.textContent = `${n} record${n===1?'':'s'}`;
            empty.hidden = n !== 0;
        }
        search.addEventListener('input', apply);
        status.addEventListener('change', apply);
        document.getElementById('paymentReset').addEventListener('click', () => {
            search.value = '';
            status.value = 'all';
            apply();
        });
    })();
</script>
<?php include(__DIR__ . '/layouts/footer.php'); ?>