<?php
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once(__DIR__ . '/../config/db/database.php');
require_once(__DIR__ . '/../app/helper/AuthGuard.php');
require_admin('admin_payments', false, $conn ?? null);
require_once(__DIR__ . '/../app/repository/PaymentRepository.php');

$paymentRepo = new PaymentRepository($conn ?? null);
$payments = $paymentRepo->getAllPayments();
$currentYearMonth = date('Y-m');
$currentMonthSummary = $paymentRepo->getMonthRevenueSummary($currentYearMonth);
$currentMonthPaidTotal = (float)($currentMonthSummary['paid_total'] ?? 0);
$currentMonthPaidCount = (int)($currentMonthSummary['paid_count'] ?? 0);

$pendingRefunds = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'IN PROGRESS' && strtoupper((string)$p['reservation_status']) === 'CANCEL');
$refundedPayments = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'VOID');
$paidPayments = array_filter($payments, static fn($p) => strtoupper((string)$p['payment_status']) === 'PAID');
$paidTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $paidPayments));
$pendingTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $pendingRefunds));
$refundedTotal = array_sum(array_map(static fn($p) => (float)$p['grand_total'], $refundedPayments));

$selectedYear = (int)date('Y');
$selectedMonth = (int)date('n');
$rawMonthParam = trim((string)($_GET['month'] ?? ''));
if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $rawMonthParam, $monthMatch)) {
    $selectedYear = (int)$monthMatch[1];
    $selectedMonth = (int)$monthMatch[2];
} else {
    $rawYearParam = trim((string)($_GET['year'] ?? ''));
    if (ctype_digit($rawYearParam) && (int)$rawYearParam >= 1970 && (int)$rawYearParam <= 2100) {
        $selectedYear = (int)$rawYearParam;
    }
    if (ctype_digit($rawMonthParam) && (int)$rawMonthParam >= 1 && (int)$rawMonthParam <= 12) {
        $selectedMonth = (int)$rawMonthParam;
    }
}

$rawViewParam = strtolower(trim((string)($_GET['view'] ?? 'yoy')));
$initialMode = $rawViewParam === 'monthly' ? 'monthly' : 'yoy';

$salesMatrix = $paymentRepo->getMonthlySalesMatrix($selectedYear);
$availableYears = $salesMatrix['years'];
$availableMonths = $salesMatrix['available_months'];

$monthNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];
$monthShort = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
];

$getMonthMetrics = static function (array $matrix, int $year, int $month): array {
    $yKey = (string)$year;
    $mKey = (string)$month;
    return $matrix['by_year'][$yKey][$mKey] ?? [
        'paid_revenue' => 0.0,
        'paid_count' => 0,
        'void_total' => 0.0,
        'void_count' => 0,
        'pending_total' => 0.0,
        'pending_count' => 0,
        'total_records' => 0,
    ];
};

$formatDiff = static function (float $current, float $baseline): array {
    $diff = round($current - $baseline, 2);
    $sign = $diff > 0 ? '+' : ($diff < 0 ? '-' : '');
    $formattedDiff = $sign . 'RM ' . number_format(abs($diff), 2);
    $state = $diff > 0 ? 'positive' : ($diff < 0 ? 'negative' : 'neutral');

    if ($baseline > 0) {
        $pctVal = ($diff / $baseline) * 100;
        $pctSign = $pctVal > 0 ? '+' : ($pctVal < 0 ? '-' : '');
        $pctText = $pctSign . number_format(abs($pctVal), 1) . '%';
    } elseif ($current > 0) {
        $pctText = 'New vs RM 0';
    } else {
        $pctText = '0.0%';
    }

    return [
        'diff' => $diff,
        'formatted' => $formattedDiff,
        'pct' => $pctText,
        'state' => $state,
    ];
};

$prevMonthYear = $selectedMonth === 1 ? $selectedYear - 1 : $selectedYear;
$prevMonthNum = $selectedMonth === 1 ? 12 : $selectedMonth - 1;
$yoyYear = $selectedYear - 1;

$selectedStats = $getMonthMetrics($salesMatrix, $selectedYear, $selectedMonth);
$prevMonthStats = $getMonthMetrics($salesMatrix, $prevMonthYear, $prevMonthNum);
$yoyStats = $getMonthMetrics($salesMatrix, $yoyYear, $selectedMonth);

$selectedYearTotal = 0.0;
$selectedYearPaidCount = 0;
$prevYearTotal = 0.0;
$prevYearPaidCount = 0;
for ($m = 1; $m <= 12; $m++) {
    $curM = $getMonthMetrics($salesMatrix, $selectedYear, $m);
    $prvM = $getMonthMetrics($salesMatrix, $yoyYear, $m);
    $selectedYearTotal += (float)$curM['paid_revenue'];
    $selectedYearPaidCount += (int)$curM['paid_count'];
    $prevYearTotal += (float)$prvM['paid_revenue'];
    $prevYearPaidCount += (int)$prvM['paid_count'];
}

$momComparison = $formatDiff((float)$selectedStats['paid_revenue'], (float)$prevMonthStats['paid_revenue']);
$yoyComparison = $formatDiff((float)$selectedStats['paid_revenue'], (float)$yoyStats['paid_revenue']);
$yearYoyComparison = $formatDiff($selectedYearTotal, $prevYearTotal);

$selectedShortLabel = $monthShort[$selectedMonth] . ' ' . $selectedYear;
$prevMonthShortLabel = $monthShort[$prevMonthNum] . ' ' . $prevMonthYear;
$yoyShortLabel = $monthShort[$selectedMonth] . ' ' . $yoyYear;

$paymentsAlertPayload = null;
if (!empty($paymentsNotice)) {
    if (is_array($paymentsNotice)) {
        $paymentsAlertPayload = [
            'type' => (string)($paymentsNotice['type'] ?? 'info'),
            'title' => (string)($paymentsNotice['title'] ?? 'Refund Review'),
            'message' => (string)($paymentsNotice['message'] ?? ''),
        ];
    } else {
        $paymentsAlertPayload = [
            'type' => 'success',
            'title' => 'Refund Review',
            'message' => (string)$paymentsNotice,
        ];
    }
}

$escapePayment = static fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
include(__DIR__ . '/layouts/head.php');
include(__DIR__ . '/layouts/header.php');
?>
<main class="admin-rooms-page admin-payments-page">
    <header class="admin-page-heading">
        <div>
            <p class="admin-eyebrow">ADMIN CONSOLE</p>
            <h1><i class="fa-solid fa-money-bill-transfer"></i> Payments &amp; Sales</h1>
            <p>Review refund requests, filter transactions by payment record date, and compare monthly revenue YoY or month-over-month.</p>
        </div>
    </header>
    <section class="admin-stats-ribbon">
        <div class="admin-stats-grid payments-stats-grid">
            <article class="stat-widget"><span class="stat-icon icon-success"><i class="fa-solid fa-chart-line"></i></span>
                <div>
                    <div class="stat-label">Current Month Sales</div>
                    <div class="stat-value">RM <?= number_format($currentMonthPaidTotal, 2) ?> <small><?= $currentMonthPaidCount ?> paid</small></div>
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

    <section class="admin-inventory-card payments-report-card" aria-label="Monthly Revenue Report and Comparison">
        <div class="admin-card-header payments-card-header report-header">
            <div>
                <h2 class="admin-card-title"><i class="fa-solid fa-chart-column"></i> <span id="reportMainTitle"><?= $initialMode === 'monthly' ? 'Monthly Revenue Comparison' : 'Monthly Revenue Report &amp; YoY Comparison' ?></span></h2>
                <span class="admin-card-subtitle">Cleared (PAID) revenue filtered by payment record date (<code>payment_datetime</code>). Switch between YoY and Monthly comparison below.</span>
            </div>
            <div class="report-controls">
                <div class="report-select-group">
                    <span class="report-control-label">Comparison View</span>
                    <div class="report-mode-switch" role="group" aria-label="Comparison view mode">
                        <button type="button" id="modeBtnYoy" class="report-mode-btn <?= $initialMode === 'yoy' ? 'is-active' : '' ?>" data-mode="yoy" aria-pressed="<?= $initialMode === 'yoy' ? 'true' : 'false' ?>">YoY</button>
                        <button type="button" id="modeBtnMonthly" class="report-mode-btn <?= $initialMode === 'monthly' ? 'is-active' : '' ?>" data-mode="monthly" aria-pressed="<?= $initialMode === 'monthly' ? 'true' : 'false' ?>">Monthly</button>
                    </div>
                </div>
                <div class="report-select-group">
                    <label for="reportYear">Year</label>
                    <select id="reportYear">
                        <?php foreach ($availableYears as $yr): ?>
                            <option value="<?= (int)$yr ?>" <?= (int)$yr === $selectedYear ? 'selected' : '' ?>><?= (int)$yr ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="report-select-group">
                    <label for="reportMonth">Month</label>
                    <select id="reportMonth">
                        <?php foreach ($monthNames as $mNum => $mName): ?>
                            <option value="<?= (int)$mNum ?>" <?= (int)$mNum === $selectedMonth ? 'selected' : '' ?>><?= $escapePayment($mName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" id="reportCurrentMonthBtn" class="report-btn-secondary">Current Month</button>
                <button type="button" id="applyMonthToLedgerBtn" class="report-btn-primary">
                    <i class="fa-solid fa-filter"></i> Filter Ledger: <span id="applyMonthBtnLabel"><?= $escapePayment($selectedShortLabel) ?></span>
                </button>
            </div>
        </div>

        <div class="report-kpi-grid">
            <article class="report-kpi-box report-kpi-primary">
                <div class="report-kpi-top">
                    <span class="report-kpi-label" id="kpiCard1Title"><?= $escapePayment($selectedShortLabel) ?> Revenue</span>
                    <span class="report-kpi-tag is-neutral" id="kpiCard1Badge"><?= (int)$selectedStats['paid_count'] ?> paid</span>
                </div>
                <div class="report-kpi-value" id="kpiCard1Value">RM <?= number_format((float)$selectedStats['paid_revenue'], 2) ?></div>
                <div class="report-kpi-meta" id="kpiCard1Meta">Voided: RM <?= number_format((float)$selectedStats['void_total'], 2) ?> (<?= (int)$selectedStats['void_count'] ?>)</div>
            </article>

            <article class="report-kpi-box">
                <div class="report-kpi-top">
                    <span class="report-kpi-label" id="kpiCard2Title"><?= $initialMode === 'monthly' ? $escapePayment($prevMonthShortLabel . ' (Prev Month)') : $escapePayment($yoyShortLabel . ' (Last Year)') ?></span>
                    <span class="report-kpi-tag is-neutral" id="kpiCard2Badge"><?= $initialMode === 'monthly' ? (int)$prevMonthStats['paid_count'] : (int)$yoyStats['paid_count'] ?> paid</span>
                </div>
                <div class="report-kpi-value" id="kpiCard2Value">RM <?= number_format((float)($initialMode === 'monthly' ? $prevMonthStats['paid_revenue'] : $yoyStats['paid_revenue']), 2) ?></div>
                <div class="report-kpi-meta" id="kpiCard2Meta"><?= $initialMode === 'monthly' ? 'Previous calendar month' : 'Same month previous year' ?></div>
            </article>

            <article class="report-kpi-box">
                <div class="report-kpi-top">
                    <span class="report-kpi-label" id="kpiCard3Title"><?= $initialMode === 'monthly' ? 'MoM Diff (vs ' . $escapePayment($prevMonthShortLabel) . ')' : 'YoY Diff (vs ' . $escapePayment($yoyShortLabel) . ')' ?></span>
                    <span class="report-diff-pill is-<?= $escapePayment($initialMode === 'monthly' ? $momComparison['state'] : $yoyComparison['state']) ?>" id="kpiCard3Badge"><?= $escapePayment($initialMode === 'monthly' ? $momComparison['pct'] : $yoyComparison['pct']) ?></span>
                </div>
                <div class="report-kpi-value is-<?= $escapePayment($initialMode === 'monthly' ? $momComparison['state'] : $yoyComparison['state']) ?>" id="kpiCard3Value"><?= $escapePayment($initialMode === 'monthly' ? $momComparison['formatted'] : $yoyComparison['formatted']) ?></div>
                <div class="report-kpi-meta" id="kpiCard3Meta"><?= $initialMode === 'monthly' ? $escapePayment($selectedShortLabel . ' vs ' . $prevMonthShortLabel) : $escapePayment($selectedShortLabel . ' vs ' . $yoyShortLabel) ?></div>
            </article>

            <article class="report-kpi-box">
                <div class="report-kpi-top">
                    <span class="report-kpi-label" id="kpiCard4Title"><?= $initialMode === 'monthly' ? (int)$selectedYear . ' Annual Revenue' : (int)$selectedYear . ' vs ' . (int)$yoyYear . ' YoY Total' ?></span>
                    <span class="report-diff-pill is-<?= $escapePayment($initialMode === 'monthly' ? 'neutral' : $yearYoyComparison['state']) ?>" id="kpiCard4Badge"><?= $initialMode === 'monthly' ? (int)$selectedYearPaidCount . ' paid' : $escapePayment($yearYoyComparison['pct']) ?></span>
                </div>
                <div class="report-kpi-value <?= $initialMode === 'monthly' ? '' : 'is-' . $escapePayment($yearYoyComparison['state']) ?>" id="kpiCard4Value"><?= $initialMode === 'monthly' ? 'RM ' . number_format($selectedYearTotal, 2) : $escapePayment($yearYoyComparison['formatted']) ?></div>
                <div class="report-kpi-meta" id="kpiCard4Meta"><?= $initialMode === 'monthly' ? 'All 12 months of ' . (int)$selectedYear : (int)$selectedYear . ': RM ' . number_format($selectedYearTotal, 2) . ' &middot; ' . (int)$yoyYear . ': RM ' . number_format($prevYearTotal, 2) ?></div>
            </article>
        </div>

        <div class="report-chart-panel report-single-chart-panel">
            <div class="report-chart-head report-single-chart-head">
                <div>
                    <h3 id="chartTitle"><?= $initialMode === 'monthly' ? 'Monthly Revenue Bar Chart (' . (int)$selectedYear . ')' : 'Monthly Revenue YoY Bar Chart (' . (int)$selectedYear . ' vs ' . (int)$yoyYear . ')' ?></h3>
                    <p id="chartSubtitle"><?= $initialMode === 'monthly' ? 'Compare every month in ' . (int)$selectedYear . ' with ' . $escapePayment($selectedShortLabel) . ' and ' . $escapePayment($prevMonthShortLabel) . ' highlighted. Click any bar to switch month.' : 'Compare all 12 months year-over-year (' . (int)$selectedYear . ' vs ' . (int)$yoyYear . '). Click any month bar to focus that month.' ?></p>
                </div>
                <div class="report-chart-diff-badge-wrap">
                    <span class="report-chart-diff-caption" id="chartFooterLabel"><?= $initialMode === 'monthly' ? 'MoM Diff (' . $escapePayment($selectedShortLabel) . ' vs ' . $escapePayment($prevMonthShortLabel) . ')' : 'YoY Diff (' . $escapePayment($selectedShortLabel) . ' vs ' . $escapePayment($yoyShortLabel) . ')' ?>:</span>
                    <strong id="chartFooterBadge" class="report-diff-pill is-<?= $escapePayment($initialMode === 'monthly' ? $momComparison['state'] : $yoyComparison['state']) ?>"><?= $escapePayment($initialMode === 'monthly' ? $momComparison['formatted'] . ' (' . $momComparison['pct'] . ')' : $yoyComparison['formatted'] . ' (' . $yoyComparison['pct'] . ')') ?></strong>
                </div>
            </div>
            <div class="report-chart-canvas-wrap">
                <canvas id="revenueBarChart" aria-label="Revenue comparison bar chart"></canvas>
                <div id="revenueBarFallback" class="report-chart-fallback" hidden></div>
            </div>
        </div>

        <details class="report-breakdown-details">
            <summary>
                <span><i class="fa-solid fa-table"></i> <span id="breakdownSummaryTitle"><?= $initialMode === 'monthly' ? '12-Month MoM Breakdown Table (' . (int)$selectedYear . ')' : '12-Month YoY Breakdown Table (' . (int)$selectedYear . ' vs ' . (int)$yoyYear . ')' ?></span></span>
                <span class="report-summary-hint">Click to expand monthly table</span>
            </summary>
            <div class="payments-table-wrap report-breakdown-wrap">
                <table class="payments-table report-breakdown-table">
                    <thead>
                        <tr>
                            <th>Month</th>
                            <th id="breakdownColCurrent"><?= $initialMode === 'monthly' ? 'Monthly Revenue' : (int)$selectedYear . ' Revenue' ?></th>
                            <th id="breakdownColBaseline"><?= $initialMode === 'monthly' ? 'Previous Month' : (int)$yoyYear . ' Revenue' ?></th>
                            <th id="breakdownColDiff"><?= $initialMode === 'monthly' ? 'MoM Diff' : 'YoY Diff' ?></th>
                            <th>Paid Records</th>
                            <th>Ledger</th>
                        </tr>
                    </thead>
                    <tbody id="monthlyBreakdownRows">
                        <?php for ($m = 1; $m <= 12; $m++):
                            $mStats = $getMonthMetrics($salesMatrix, $selectedYear, $m);
                            $mYoyStats = $getMonthMetrics($salesMatrix, $yoyYear, $m);
                            $mPrevY = $m === 1 ? $selectedYear - 1 : $selectedYear;
                            $mPrevN = $m === 1 ? 12 : $m - 1;
                            $mPrevStats = $getMonthMetrics($salesMatrix, $mPrevY, $mPrevN);
                            $mBaseline = $initialMode === 'monthly' ? (float)$mPrevStats['paid_revenue'] : (float)$mYoyStats['paid_revenue'];
                            $mDiff = $formatDiff((float)$mStats['paid_revenue'], $mBaseline);
                            $mYm = sprintf('%04d-%02d', $selectedYear, $m);
                        ?>
                            <tr class="<?= $m === $selectedMonth ? 'is-selected-month' : '' ?>" data-report-month="<?= $m ?>">
                                <td data-label="Month"><strong><?= $escapePayment($monthNames[$m]) ?> <?= (int)$selectedYear ?></strong></td>
                                <td data-label="Current Revenue" class="payments-amount">RM <?= number_format((float)$mStats['paid_revenue'], 2) ?></td>
                                <td data-label="Baseline Revenue">RM <?= number_format($mBaseline, 2) ?></td>
                                <td data-label="Diff"><span class="report-diff-pill is-<?= $escapePayment($mDiff['state']) ?>"><?= $escapePayment($mDiff['formatted']) ?> (<?= $escapePayment($mDiff['pct']) ?>)</span></td>
                                <td data-label="Paid Records"><?= (int)$mStats['paid_count'] ?></td>
                                <td data-label="Ledger"><button type="button" class="report-row-filter-btn" data-filter-ym="<?= $escapePayment($mYm) ?>">Filter</button></td>
                            </tr>
                        <?php endfor; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </section>

    <section class="admin-inventory-card" id="paymentLedgerSection">
        <div class="admin-card-header payments-card-header">
            <div>
                <h2 class="admin-card-title"><i class="fa-solid fa-file-invoice-dollar"></i> Payment Ledger &amp; Sales Report</h2>
                <span class="admin-card-subtitle">Filter payment records by payment date (<code>payment_datetime</code>), status, or customer. Approving a refund records it as VOID; rejecting keeps it PAID.</span>
            </div>
        </div>
        <form class="mc-filter-toolbar payments-toolbar" id="paymentFilterForm" role="search">
            <label class="mc-visually-hidden" for="paymentSearch">Search payment records</label>
            <div class="mc-search-field"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="paymentSearch" placeholder="Search payment, booking, customer, or method…"></div>
            <label class="mc-visually-hidden" for="paymentStatus">Filter payment status</label>
            <select id="paymentStatus">
                <option value="all">All Statuses</option>
                <option value="REFUND_REVIEW">Refund Review</option>
                <option value="PAID">Paid</option>
                <option value="VOID">Void</option>
            </select>
            <label class="mc-visually-hidden" for="paymentMonthFilter">Filter by payment month</label>
            <select id="paymentMonthFilter">
                <option value="all">All Payment Months</option>
                <?php foreach ($availableMonths as $ymOpt):
                    $ymTs = strtotime($ymOpt . '-01');
                    $ymText = $ymTs ? date('M Y', $ymTs) : $ymOpt;
                ?>
                    <option value="<?= $escapePayment($ymOpt) ?>"><?= $escapePayment($ymText) ?> (<?= $escapePayment($ymOpt) ?>)</option>
                <?php endforeach; ?>
                <option value="custom" hidden>Custom Date Range</option>
            </select>
            <div class="payments-date-field">
                <label for="paymentDateFrom">From</label>
                <input type="date" id="paymentDateFrom" aria-label="Payment record date from">
            </div>
            <div class="payments-date-field">
                <label for="paymentDateTo">To</label>
                <input type="date" id="paymentDateTo" aria-label="Payment record date to">
            </div>
            <button type="submit" class="mc-filter-button"><i class="fa-solid fa-magnifying-glass"></i> Filter</button>
            <button type="button" id="paymentReset" class="mc-reset-button">Reset</button>
        </form>
        <div class="ledger-meta-row">
            <p class="mc-filter-results" id="paymentCount" aria-live="polite">Showing <?= count($payments) ?> of <?= count($payments) ?> records</p>
            <p class="ledger-filtered-summary" id="paymentFilteredSummary" aria-live="polite">
                Filtered Paid Revenue: <strong>RM <?= number_format($paidTotal, 2) ?></strong> &middot; Voided: RM <?= number_format($refundedTotal, 2) ?>
            </p>
        </div>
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
                    <?php foreach ($payments as $payment):
                        $status = strtoupper((string)$payment['payment_status']);
                        $canReview = $status === 'IN PROGRESS' && strtoupper((string)$payment['reservation_status']) === 'CANCEL';
                        $rawDatetime = (string)($payment['payment_datetime'] ?? '');
                        $payTs = strtotime($rawDatetime);
                        $payDate = $payTs ? date('Y-m-d', $payTs) : substr($rawDatetime, 0, 10);
                        $payMonth = $payTs ? date('Y-m', $payTs) : substr($rawDatetime, 0, 7);
                        $payAmount = number_format((float)$payment['grand_total'], 2, '.', '');
                    ?>
                        <tr
                            data-status="<?= $escapePayment($status) ?>"
                            data-refund-review="<?= $canReview ? '1' : '0' ?>"
                            data-date="<?= $escapePayment($payDate) ?>"
                            data-month="<?= $escapePayment($payMonth) ?>"
                            data-amount="<?= $escapePayment($payAmount) ?>"
                            data-search="<?= $escapePayment(strtolower($payment['payment_id'] . ' ' . $payment['reservation_id'] . ' ghs-2026-' . $payment['reservation_id'] . ' ' . $payment['customer_name'] . ' ' . $payment['customer_email'] . ' ' . $payment['payment_method'])) ?>"
                        >
                            <td data-label="Payment / Booking"><strong class="payment-id"><?= $escapePayment($payment['payment_id']) ?></strong><small>Booking <?= $escapePayment('GHS-2026-' . $payment['reservation_id']) ?></small></td>
                            <td data-label="Customer"><?= $escapePayment($payment['customer_name']) ?><small><?= $escapePayment($payment['customer_email']) ?></small></td>
                            <td data-label="Payment Date"><?= $escapePayment($payment['payment_datetime']) ?></td>
                            <td data-label="Method"><?= $escapePayment($payment['payment_method']) ?></td>
                            <td data-label="Amount" class="payments-amount">RM <?= number_format((float)$payment['grand_total'], 2) ?></td>
                            <td data-label="Status / Action"><span class="payments-status status-<?= $escapePayment(strtolower(str_replace(' ', '-', $status))) ?>"><?= $escapePayment($status) ?></span>
                                <?php if ($canReview): ?><div class="payments-actions" data-payment-id="<?= $escapePayment($payment['payment_id']) ?>" data-booking-ref="<?= $escapePayment('GHS-2026-' . $payment['reservation_id']) ?>" data-customer-name="<?= $escapePayment($payment['customer_name']) ?>" data-amount="RM <?= $escapePayment(number_format((float)$payment['grand_total'], 2)) ?>">
                                        <form method="post" class="js-refund-decision-form" data-decision="approve"><input type="hidden" name="payment_id" value="<?= $escapePayment($payment['payment_id']) ?>"><input type="hidden" name="decision" value="approve"><button type="submit" class="payments-approve">Approve refund</button></form>
                                        <form method="post" class="js-refund-decision-form" data-decision="reject"><input type="hidden" name="payment_id" value="<?= $escapePayment($payment['payment_id']) ?>"><input type="hidden" name="decision" value="reject"><button type="submit" class="payments-reject">Reject</button></form>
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
        margin-bottom: 28px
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

    .payments-report-card {
        margin-bottom: 24px;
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

    .report-header {
        gap: 16px;
    }

    .report-controls {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 10px;
    }

    .report-select-group {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .report-select-group label,
    .report-control-label {
        font-size: .68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #64748b;
    }

    .report-mode-switch {
        display: inline-flex;
        padding: 3px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #f1f5f9;
        gap: 3px;
        min-height: 38px;
        align-items: center;
    }

    .report-mode-btn {
        border: 0;
        border-radius: 6px;
        background: transparent;
        color: #475569;
        padding: 6px 13px;
        font: inherit;
        font-size: .8rem;
        font-weight: 700;
        cursor: pointer;
        transition: all .15s ease;
    }

    .report-mode-btn:hover {
        color: #0f172a;
    }

    .report-mode-btn.is-active {
        background: #4f46e5;
        color: #ffffff;
        box-shadow: 0 1px 3px rgba(79, 70, 229, .28);
    }

    .report-select-group select {
        min-height: 38px;
        padding: 7px 12px;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #fff;
        color: #1e293b;
        font: inherit;
        font-size: .84rem;
        font-weight: 600;
    }

    .report-select-group select:focus {
        outline: 0;
        border-color: #6366f1;
        box-shadow: 0 0 0 3px rgba(99, 102, 241, .13);
    }

    .report-btn-secondary,
    .report-btn-primary {
        min-height: 38px;
        padding: 8px 13px;
        border-radius: 8px;
        font: inherit;
        font-size: .8rem;
        font-weight: 700;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        white-space: nowrap;
        transition: all .15s ease;
    }

    .report-btn-secondary {
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #334155;
    }

    .report-btn-secondary:hover {
        background: #f8fafc;
        border-color: #94a3b8;
    }

    .report-btn-primary {
        border: 1px solid #4f46e5;
        background: #4f46e5;
        color: #fff;
    }

    .report-btn-primary:hover {
        background: #4338ca;
    }

    .report-kpi-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 18px;
    }

    .report-kpi-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 13px 14px;
        min-width: 0;
    }

    .report-kpi-box.report-kpi-primary {
        background: linear-gradient(135deg, #eef2ff 0%, #f8fafc 100%);
        border-color: #c7d2fe;
    }

    .report-kpi-top {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        margin-bottom: 6px;
        flex-wrap: wrap;
    }

    .report-kpi-label {
        font-size: .74rem;
        font-weight: 700;
        color: #475569;
    }

    .report-kpi-value {
        font-size: 1.26rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.2;
        margin-bottom: 4px;
    }

    .report-kpi-value.is-positive {
        color: #047857;
    }

    .report-kpi-value.is-negative {
        color: #be123c;
    }

    .report-kpi-meta {
        font-size: .74rem;
        color: #64748b;
        line-height: 1.4;
    }

    .report-kpi-tag,
    .report-diff-pill {
        display: inline-flex;
        align-items: center;
        padding: 3px 8px;
        border-radius: 9999px;
        font-size: .68rem;
        font-weight: 700;
        white-space: nowrap;
    }

    .report-kpi-tag.is-neutral,
    .report-diff-pill.is-neutral {
        background: #e2e8f0;
        color: #475569;
    }

    .report-diff-pill.is-positive {
        background: #dcfce7;
        color: #047857;
    }

    .report-diff-pill.is-negative {
        background: #ffe4e6;
        color: #be123c;
    }

    .report-single-chart-panel {
        margin-bottom: 16px;
    }

    .report-chart-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 16px;
        min-width: 0;
        display: flex;
        flex-direction: column;
    }

    .report-chart-head {
        margin-bottom: 12px;
    }

    .report-single-chart-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 10px;
    }

    .report-chart-diff-badge-wrap {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .report-chart-diff-caption {
        font-size: .76rem;
        font-weight: 600;
        color: #475569;
    }

    .report-chart-head h3 {
        margin: 0 0 3px;
        font-size: .96rem;
        font-weight: 700;
        color: #0f172a;
    }

    .report-chart-head p {
        margin: 0;
        font-size: .76rem;
        color: #64748b;
    }

    .report-chart-canvas-wrap {
        position: relative;
        height: 310px;
        width: 100%;
        overflow: hidden;
    }

    .report-chart-canvas-wrap canvas[hidden],
    .report-chart-fallback[hidden] {
        display: none !important;
    }

    .report-chart-fallback {
        height: 100%;
        display: flex;
        align-items: flex-end;
        gap: 8px;
        padding: 16px 8px 4px;
        border-bottom: 1px solid #cbd5e1;
        overflow-x: auto;
    }

    .fallback-bar-group {
        flex: 1 1 0;
        min-width: 34px;
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: flex-end;
        align-items: center;
        gap: 5px;
    }

    .fallback-bars {
        width: 100%;
        flex: 1;
        display: flex;
        align-items: flex-end;
        justify-content: center;
        gap: 3px;
    }

    .fallback-bar {
        width: 14px;
        min-height: 2px;
        border-radius: 4px 4px 0 0;
        cursor: pointer;
    }

    .fallback-bar.is-current {
        background: #4f46e5;
    }

    .fallback-bar.is-prev {
        background: #94a3b8;
    }

    .fallback-bar.is-mom {
        background: #0ea5e9;
    }

    .fallback-bar.is-muted {
        background: #a5b4fc;
    }

    .fallback-label {
        font-size: .68rem;
        font-weight: 700;
        color: #475569;
        text-align: center;
    }

    .report-breakdown-details {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #f8fafc;
    }

    .report-breakdown-details summary {
        list-style: none;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        cursor: pointer;
        font-size: .84rem;
        font-weight: 700;
        color: #1e293b;
    }

    .report-breakdown-details summary::-webkit-details-marker {
        display: none;
    }

    .report-summary-hint {
        font-size: .74rem;
        font-weight: 600;
        color: #4f46e5;
    }

    .report-breakdown-wrap {
        background: #ffffff;
        border-top: 1px solid #e2e8f0;
        border-radius: 0 0 10px 10px;
    }

    .report-breakdown-table {
        min-width: 700px;
    }

    .report-breakdown-table tr.is-selected-month {
        background: #eef2ff;
    }

    .report-row-filter-btn {
        padding: 5px 10px;
        border: 1px solid #c7d2fe;
        border-radius: 6px;
        background: #eef2ff;
        color: #4338ca;
        font: inherit;
        font-size: .74rem;
        font-weight: 700;
        cursor: pointer;
    }

    .report-row-filter-btn:hover {
        background: #4f46e5;
        border-color: #4f46e5;
        color: #ffffff;
    }

    .payments-toolbar {
        margin: 18px 0 10px;
    }

    .payments-toolbar .mc-search-field input {
        font-family: inherit;
    }

    .payments-toolbar .mc-reset-button {
        text-align: center;
    }

    .payments-toolbar.mc-filter-toolbar {
        display: grid;
        grid-template-columns: minmax(180px, 1.3fr) 155px 175px 155px 155px auto auto;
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
    .payments-toolbar select,
    .payments-date-field input {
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

    .payments-date-field {
        position: relative;
    }

    .payments-date-field label {
        position: absolute;
        top: -8px;
        left: 10px;
        padding: 0 4px;
        background: #ffffff;
        color: #64748b;
        font-size: .64rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        pointer-events: none;
    }

    .payments-toolbar .mc-search-field input:focus,
    .payments-toolbar select:focus,
    .payments-date-field input:focus {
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

    .ledger-meta-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin: 0 0 10px;
    }

    .mc-filter-results,
    .ledger-filtered-summary {
        margin: 0;
        color: #64748b;
        font-size: .78rem;
    }

    .ledger-filtered-summary strong {
        color: #047857;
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

    @media(max-width:1120px) {
        .payments-toolbar.mc-filter-toolbar {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .payments-toolbar .mc-search-field {
            grid-column: 1 / -1;
        }
    }

    @media(max-width:980px) {
        .report-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media(max-width:700px) {
        .payments-toolbar.mc-filter-toolbar {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .payments-toolbar .mc-search-field,
        .payments-toolbar #paymentStatus,
        .payments-toolbar #paymentMonthFilter {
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

        .report-controls {
            width: 100%;
        }

        .report-select-group {
            flex: 1 1 120px;
        }

        .report-mode-switch {
            width: 100%;
        }

        .report-mode-btn {
            flex: 1;
        }

        .report-btn-secondary,
        .report-btn-primary {
            width: 100%;
            justify-content: center;
        }

        .report-kpi-grid {
            grid-template-columns: minmax(0, 1fr);
            gap: 10px;
        }

        .report-chart-canvas-wrap {
            height: 250px;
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
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
    (() => {
        const salesMatrix = <?= json_encode($salesMatrix, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        const MONTH_NAMES = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
        const MONTH_SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        let currentMode = <?= json_encode($initialMode) ?>;

        const modeBtnYoy = document.getElementById('modeBtnYoy');
        const modeBtnMonthly = document.getElementById('modeBtnMonthly');
        const reportMainTitle = document.getElementById('reportMainTitle');
        const reportYearEl = document.getElementById('reportYear');
        const reportMonthEl = document.getElementById('reportMonth');
        const reportCurrentMonthBtn = document.getElementById('reportCurrentMonthBtn');
        const applyMonthToLedgerBtn = document.getElementById('applyMonthToLedgerBtn');
        const applyMonthBtnLabel = document.getElementById('applyMonthBtnLabel');

        const kpiCard1Title = document.getElementById('kpiCard1Title');
        const kpiCard1Badge = document.getElementById('kpiCard1Badge');
        const kpiCard1Value = document.getElementById('kpiCard1Value');
        const kpiCard1Meta = document.getElementById('kpiCard1Meta');

        const kpiCard2Title = document.getElementById('kpiCard2Title');
        const kpiCard2Badge = document.getElementById('kpiCard2Badge');
        const kpiCard2Value = document.getElementById('kpiCard2Value');
        const kpiCard2Meta = document.getElementById('kpiCard2Meta');

        const kpiCard3Title = document.getElementById('kpiCard3Title');
        const kpiCard3Badge = document.getElementById('kpiCard3Badge');
        const kpiCard3Value = document.getElementById('kpiCard3Value');
        const kpiCard3Meta = document.getElementById('kpiCard3Meta');

        const kpiCard4Title = document.getElementById('kpiCard4Title');
        const kpiCard4Badge = document.getElementById('kpiCard4Badge');
        const kpiCard4Value = document.getElementById('kpiCard4Value');
        const kpiCard4Meta = document.getElementById('kpiCard4Meta');

        const chartTitle = document.getElementById('chartTitle');
        const chartSubtitle = document.getElementById('chartSubtitle');
        const chartFooterLabel = document.getElementById('chartFooterLabel');
        const chartFooterBadge = document.getElementById('chartFooterBadge');

        const breakdownSummaryTitle = document.getElementById('breakdownSummaryTitle');
        const breakdownColCurrent = document.getElementById('breakdownColCurrent');
        const breakdownColBaseline = document.getElementById('breakdownColBaseline');
        const breakdownColDiff = document.getElementById('breakdownColDiff');
        const monthlyBreakdownRows = document.getElementById('monthlyBreakdownRows');

        const chartCanvas = document.getElementById('revenueBarChart');
        const chartFallback = document.getElementById('revenueBarFallback');

        let barChartInstance = null;

        function formatRm(amount) {
            return 'RM ' + Number(amount || 0).toLocaleString('en-MY', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }

        function computeDiff(current, baseline) {
            const diff = Math.round((Number(current || 0) - Number(baseline || 0)) * 100) / 100;
            const sign = diff > 0 ? '+' : (diff < 0 ? '-' : '');
            const formatted = `${sign}RM ${Math.abs(diff).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            const state = diff > 0 ? 'positive' : (diff < 0 ? 'negative' : 'neutral');
            let pct = '0.0%';
            if (baseline > 0) {
                const pctVal = (diff / baseline) * 100;
                const pctSign = pctVal > 0 ? '+' : (pctVal < 0 ? '-' : '');
                pct = `${pctSign}${Math.abs(pctVal).toFixed(1)}%`;
            } else if (current > 0) {
                pct = 'New vs RM 0';
            }
            return { diff, formatted, pct, state };
        }

        function getMonthMetrics(year, month) {
            const yObj = (salesMatrix.by_year && salesMatrix.by_year[String(year)]) || {};
            const mObj = yObj[String(month)] || {};
            return {
                paid_revenue: Number(mObj.paid_revenue || 0),
                paid_count: Number(mObj.paid_count || 0),
                void_total: Number(mObj.void_total || 0),
                void_count: Number(mObj.void_count || 0),
                pending_total: Number(mObj.pending_total || 0),
                pending_count: Number(mObj.pending_count || 0),
                total_records: Number(mObj.total_records || 0)
            };
        }

        function getMonthRange(year, month) {
            const ym = `${String(year).padStart(4, '0')}-${String(month).padStart(2, '0')}`;
            const lastDay = new Date(year, month, 0).getDate();
            return {
                ym,
                from: `${ym}-01`,
                to: `${ym}-${String(lastDay).padStart(2, '0')}`
            };
        }

        function setStateClass(el, state) {
            el.classList.remove('is-positive', 'is-negative', 'is-neutral');
            if (state) {
                el.classList.add(`is-${state}`);
            }
        }

        function renderFallbackBar(groups) {
            chartFallback.innerHTML = '';
            const maxVal = Math.max(1, ...groups.flatMap(g => g.bars.map(b => b.value)));
            groups.forEach((group, idx) => {
                const wrap = document.createElement('div');
                wrap.className = 'fallback-bar-group';
                const barsDiv = document.createElement('div');
                barsDiv.className = 'fallback-bars';
                group.bars.forEach(bar => {
                    const barEl = document.createElement('div');
                    barEl.className = `fallback-bar ${bar.className}`;
                    barEl.style.height = `${Math.max(2, Math.round((bar.value / maxVal) * 100))}%`;
                    barEl.title = `${group.label} · ${bar.series}: ${formatRm(bar.value)}`;
                    barEl.addEventListener('click', () => {
                        reportMonthEl.value = String(idx + 1);
                        updateReport();
                    });
                    barsDiv.appendChild(barEl);
                });
                const lbl = document.createElement('div');
                lbl.className = 'fallback-label';
                lbl.textContent = group.label;
                wrap.appendChild(barsDiv);
                wrap.appendChild(lbl);
                chartFallback.appendChild(wrap);
            });
        }

        function renderChart(year, month, mode) {
            const prevYear = year - 1;
            const prevMonthYear = month === 1 ? year - 1 : year;
            const prevMonthNum = month === 1 ? 12 : month - 1;

            const currentYearSeries = [];
            const prevYearSeries = [];
            for (let m = 1; m <= 12; m++) {
                currentYearSeries.push(getMonthMetrics(year, m).paid_revenue);
                prevYearSeries.push(getMonthMetrics(prevYear, m).paid_revenue);
            }

            if (typeof window.Chart !== 'function') {
                chartCanvas.hidden = true;
                chartFallback.hidden = false;
                if (mode === 'yoy') {
                    renderFallbackBar(MONTH_SHORT.map((lbl, idx) => ({
                        label: lbl,
                        bars: [
                            { series: String(year), value: currentYearSeries[idx], className: 'is-current' },
                            { series: String(prevYear), value: prevYearSeries[idx], className: 'is-prev' }
                        ]
                    })));
                } else {
                    renderFallbackBar(MONTH_SHORT.map((lbl, idx) => {
                        const mNum = idx + 1;
                        let cls = 'is-muted';
                        if (mNum === month) cls = 'is-current';
                        else if (prevMonthYear === year && mNum === prevMonthNum) cls = 'is-mom';
                        return {
                            label: lbl,
                            bars: [{ series: String(year), value: currentYearSeries[idx], className: cls }]
                        };
                    }));
                }
                return;
            }

            chartCanvas.hidden = false;
            chartFallback.hidden = true;

            if (barChartInstance) {
                barChartInstance.destroy();
            }

            let datasets;
            if (mode === 'yoy') {
                datasets = [
                    {
                        label: `${year}`,
                        data: currentYearSeries,
                        backgroundColor: MONTH_SHORT.map((_, idx) => (idx + 1 === month ? '#4338ca' : 'rgba(99, 102, 241, 0.8)')),
                        borderColor: MONTH_SHORT.map((_, idx) => (idx + 1 === month ? '#312e81' : '#4f46e5')),
                        borderWidth: 1.5,
                        borderRadius: 6
                    },
                    {
                        label: `${prevYear}`,
                        data: prevYearSeries,
                        backgroundColor: 'rgba(148, 163, 184, 0.55)',
                        borderColor: '#94a3b8',
                        borderWidth: 1,
                        borderRadius: 6
                    }
                ];
            } else {
                datasets = [
                    {
                        label: `${year} Monthly Revenue`,
                        data: currentYearSeries,
                        backgroundColor: MONTH_SHORT.map((_, idx) => {
                            const mNum = idx + 1;
                            if (mNum === month) return '#4f46e5';
                            if (prevMonthYear === year && mNum === prevMonthNum) return '#0ea5e9';
                            return 'rgba(165, 180, 252, 0.72)';
                        }),
                        borderColor: MONTH_SHORT.map((_, idx) => {
                            const mNum = idx + 1;
                            if (mNum === month) return '#312e81';
                            if (prevMonthYear === year && mNum === prevMonthNum) return '#0284c7';
                            return '#818cf8';
                        }),
                        borderWidth: 1.5,
                        borderRadius: 6,
                        maxBarThickness: 48
                    }
                ];
            }

            barChartInstance = new window.Chart(chartCanvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: MONTH_SHORT,
                    datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: {
                        mode: 'index',
                        intersect: false
                    },
                    onClick: (_, elements) => {
                        if (elements && elements.length > 0) {
                            const clickedMonth = elements[0].index + 1;
                            reportMonthEl.value = String(clickedMonth);
                            updateReport();
                        }
                    },
                    plugins: {
                        legend: {
                            display: mode === 'yoy',
                            position: 'top',
                            labels: {
                                boxWidth: 12,
                                font: { size: 12, weight: '600' }
                            }
                        },
                        tooltip: {
                            callbacks: {
                                title: items => {
                                    const mIdx = items[0].dataIndex;
                                    return mode === 'yoy'
                                        ? `${MONTH_NAMES[mIdx]} (${year} vs ${prevYear})`
                                        : `${MONTH_NAMES[mIdx]} ${year}`;
                                },
                                label: ctx => `${ctx.dataset.label}: ${formatRm(ctx.parsed.y)}`,
                                afterBody: items => {
                                    const mIdx = items[0].dataIndex;
                                    const mNum = mIdx + 1;
                                    const cur = currentYearSeries[mIdx];
                                    if (mode === 'yoy') {
                                        const prev = prevYearSeries[mIdx];
                                        const yoy = computeDiff(cur, prev);
                                        return [`YoY Diff: ${yoy.formatted} (${yoy.pct})`];
                                    }
                                    const pmYear = mNum === 1 ? year - 1 : year;
                                    const pmNum = mNum === 1 ? 12 : mNum - 1;
                                    const pmVal = getMonthMetrics(pmYear, pmNum).paid_revenue;
                                    const mom = computeDiff(cur, pmVal);
                                    return [
                                        `Prev Month (${MONTH_SHORT[pmNum - 1]} ${pmYear}): ${formatRm(pmVal)}`,
                                        `MoM Diff: ${mom.formatted} (${mom.pct})`
                                    ];
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: value => 'RM ' + Number(value).toLocaleString('en-MY')
                            },
                            grid: {
                                color: '#f1f5f9'
                            }
                        },
                        x: {
                            grid: {
                                display: false
                            }
                        }
                    }
                }
            });
        }

        function renderBreakdownTable(year, selectedMonth, mode) {
            const prevYear = year - 1;
            breakdownSummaryTitle.textContent = mode === 'yoy'
                ? `12-Month YoY Breakdown Table (${year} vs ${prevYear})`
                : `12-Month MoM Breakdown Table (${year})`;
            breakdownColCurrent.textContent = mode === 'yoy' ? `${year} Revenue` : 'Monthly Revenue';
            breakdownColBaseline.textContent = mode === 'yoy' ? `${prevYear} Revenue` : 'Previous Month';
            breakdownColDiff.textContent = mode === 'yoy' ? 'YoY Diff' : 'MoM Diff';

            const rowsHtml = [];
            for (let m = 1; m <= 12; m++) {
                const stats = getMonthMetrics(year, m);
                const yoyStats = getMonthMetrics(prevYear, m);
                const pmYear = m === 1 ? year - 1 : year;
                const pmNum = m === 1 ? 12 : m - 1;
                const pmStats = getMonthMetrics(pmYear, pmNum);

                const baseline = mode === 'yoy' ? yoyStats.paid_revenue : pmStats.paid_revenue;
                const diffObj = computeDiff(stats.paid_revenue, baseline);
                const ym = `${String(year).padStart(4, '0')}-${String(m).padStart(2, '0')}`;

                rowsHtml.push(`
                    <tr class="${m === selectedMonth ? 'is-selected-month' : ''}" data-report-month="${m}">
                        <td data-label="Month"><strong>${MONTH_NAMES[m - 1]} ${year}</strong></td>
                        <td data-label="Current Revenue" class="payments-amount">${formatRm(stats.paid_revenue)}</td>
                        <td data-label="Baseline Revenue">${formatRm(baseline)}</td>
                        <td data-label="Diff"><span class="report-diff-pill is-${diffObj.state}">${diffObj.formatted} (${diffObj.pct})</span></td>
                        <td data-label="Paid Records">${stats.paid_count}</td>
                        <td data-label="Ledger"><button type="button" class="report-row-filter-btn" data-filter-ym="${ym}">Filter</button></td>
                    </tr>
                `);
            }
            monthlyBreakdownRows.innerHTML = rowsHtml.join('');
        }

        function updateModeButtons() {
            const isYoy = currentMode === 'yoy';
            modeBtnYoy.classList.toggle('is-active', isYoy);
            modeBtnYoy.setAttribute('aria-pressed', isYoy ? 'true' : 'false');
            modeBtnMonthly.classList.toggle('is-active', !isYoy);
            modeBtnMonthly.setAttribute('aria-pressed', !isYoy ? 'true' : 'false');
        }

        function updateReport() {
            const year = Number(reportYearEl.value || salesMatrix.current_year);
            const month = Number(reportMonthEl.value || salesMatrix.current_month);
            const prevYear = year - 1;
            const prevMonthYear = month === 1 ? year - 1 : year;
            const prevMonthNum = month === 1 ? 12 : month - 1;

            const selectedStats = getMonthMetrics(year, month);
            const prevMonthStats = getMonthMetrics(prevMonthYear, prevMonthNum);
            const yoyStats = getMonthMetrics(prevYear, month);

            let yearTotal = 0;
            let yearPaidCount = 0;
            let prevYearTotal = 0;
            for (let m = 1; m <= 12; m++) {
                const cm = getMonthMetrics(year, m);
                yearTotal += cm.paid_revenue;
                yearPaidCount += cm.paid_count;
                prevYearTotal += getMonthMetrics(prevYear, m).paid_revenue;
            }

            const mom = computeDiff(selectedStats.paid_revenue, prevMonthStats.paid_revenue);
            const yoy = computeDiff(selectedStats.paid_revenue, yoyStats.paid_revenue);
            const yrYoy = computeDiff(yearTotal, prevYearTotal);

            const selectedLabel = `${MONTH_SHORT[month - 1]} ${year}`;
            const prevMonthLabel = `${MONTH_SHORT[prevMonthNum - 1]} ${prevMonthYear}`;
            const yoyLabel = `${MONTH_SHORT[month - 1]} ${prevYear}`;

            updateModeButtons();
            applyMonthBtnLabel.textContent = selectedLabel;

            kpiCard1Title.textContent = `${selectedLabel} Revenue`;
            kpiCard1Badge.textContent = `${selectedStats.paid_count} paid`;
            kpiCard1Value.textContent = formatRm(selectedStats.paid_revenue);
            kpiCard1Meta.textContent = `Voided: ${formatRm(selectedStats.void_total)} (${selectedStats.void_count})`;

            if (currentMode === 'yoy') {
                reportMainTitle.textContent = 'Monthly Revenue Report & YoY Comparison';

                kpiCard2Title.textContent = `${yoyLabel} (Last Year)`;
                kpiCard2Badge.textContent = `${yoyStats.paid_count} paid`;
                kpiCard2Value.textContent = formatRm(yoyStats.paid_revenue);
                kpiCard2Meta.textContent = 'Same month previous year';

                kpiCard3Title.textContent = `YoY Diff (vs ${yoyLabel})`;
                kpiCard3Badge.textContent = yoy.pct;
                setStateClass(kpiCard3Badge, yoy.state);
                kpiCard3Value.textContent = yoy.formatted;
                setStateClass(kpiCard3Value, yoy.state);
                kpiCard3Meta.textContent = `${selectedLabel} vs ${yoyLabel}`;

                kpiCard4Title.textContent = `${year} vs ${prevYear} YoY Total`;
                kpiCard4Badge.textContent = yrYoy.pct;
                setStateClass(kpiCard4Badge, yrYoy.state);
                kpiCard4Value.textContent = yrYoy.formatted;
                setStateClass(kpiCard4Value, yrYoy.state);
                kpiCard4Meta.textContent = `${year}: ${formatRm(yearTotal)} · ${prevYear}: ${formatRm(prevYearTotal)}`;

                chartTitle.textContent = `Monthly Revenue YoY Bar Chart (${year} vs ${prevYear})`;
                chartSubtitle.textContent = `Compare all 12 months year-over-year (${year} vs ${prevYear}). Click any month bar to focus that month.`;
                chartFooterLabel.textContent = `YoY Diff (${selectedLabel} vs ${yoyLabel}):`;
                chartFooterBadge.textContent = `${yoy.formatted} (${yoy.pct})`;
                setStateClass(chartFooterBadge, yoy.state);
            } else {
                reportMainTitle.textContent = 'Monthly Revenue Comparison';

                kpiCard2Title.textContent = `${prevMonthLabel} (Prev Month)`;
                kpiCard2Badge.textContent = `${prevMonthStats.paid_count} paid`;
                kpiCard2Value.textContent = formatRm(prevMonthStats.paid_revenue);
                kpiCard2Meta.textContent = 'Previous calendar month';

                kpiCard3Title.textContent = `MoM Diff (vs ${prevMonthLabel})`;
                kpiCard3Badge.textContent = mom.pct;
                setStateClass(kpiCard3Badge, mom.state);
                kpiCard3Value.textContent = mom.formatted;
                setStateClass(kpiCard3Value, mom.state);
                kpiCard3Meta.textContent = `${selectedLabel} vs ${prevMonthLabel}`;

                kpiCard4Title.textContent = `${year} Annual Revenue`;
                kpiCard4Badge.textContent = `${yearPaidCount} paid`;
                setStateClass(kpiCard4Badge, 'neutral');
                kpiCard4Value.textContent = formatRm(yearTotal);
                setStateClass(kpiCard4Value, '');
                kpiCard4Meta.textContent = `All 12 months of ${year}`;

                chartTitle.textContent = `Monthly Revenue Bar Chart (${year})`;
                chartSubtitle.textContent = `Compare every month in ${year} (${selectedLabel} in indigo, ${prevMonthLabel} in sky blue). Click any bar to switch month.`;
                chartFooterLabel.textContent = `MoM Diff (${selectedLabel} vs ${prevMonthLabel}):`;
                chartFooterBadge.textContent = `${mom.formatted} (${mom.pct})`;
                setStateClass(chartFooterBadge, mom.state);
            }

            renderChart(year, month, currentMode);
            renderBreakdownTable(year, month, currentMode);
        }

        modeBtnYoy.addEventListener('click', () => {
            if (currentMode !== 'yoy') {
                currentMode = 'yoy';
                updateReport();
            }
        });

        modeBtnMonthly.addEventListener('click', () => {
            if (currentMode !== 'monthly') {
                currentMode = 'monthly';
                updateReport();
            }
        });

        // Payment Ledger Filtering (with Payment Record Date)
        const rows = [...document.querySelectorAll('#paymentRows tr')];
        const search = document.getElementById('paymentSearch');
        const status = document.getElementById('paymentStatus');
        const monthFilter = document.getElementById('paymentMonthFilter');
        const dateFrom = document.getElementById('paymentDateFrom');
        const dateTo = document.getElementById('paymentDateTo');
        const empty = document.getElementById('paymentEmpty');
        const count = document.getElementById('paymentCount');
        const filteredSummary = document.getElementById('paymentFilteredSummary');

        function applyLedgerFilters() {
            const q = search.value.trim().toLowerCase();
            const fromVal = dateFrom.value;
            const toVal = dateTo.value;

            let n = 0;
            let filteredPaid = 0;
            let filteredVoid = 0;
            let filteredPending = 0;

            rows.forEach(row => {
                const statusMatch = status.value === 'all'
                    || (status.value === 'REFUND_REVIEW' ? row.dataset.refundReview === '1' : row.dataset.status === status.value);
                const rowDate = row.dataset.date || '';
                const afterFrom = !fromVal || (rowDate !== '' && rowDate >= fromVal);
                const beforeTo = !toVal || (rowDate !== '' && rowDate <= toVal);
                const searchMatch = (row.dataset.search || '').includes(q);
                const show = statusMatch && afterFrom && beforeTo && searchMatch;

                row.hidden = !show;
                if (show) {
                    n++;
                    const amt = Number(row.dataset.amount || 0);
                    if (row.dataset.status === 'PAID') {
                        filteredPaid += amt;
                    } else if (row.dataset.status === 'VOID') {
                        filteredVoid += amt;
                    } else if (row.dataset.status === 'IN PROGRESS') {
                        filteredPending += amt;
                    }
                }
            });

            count.textContent = `Showing ${n} of ${rows.length} record${rows.length === 1 ? '' : 's'}`;
            filteredSummary.innerHTML = `Filtered Paid Revenue: <strong>${formatRm(filteredPaid)}</strong> &middot; Voided: ${formatRm(filteredVoid)}${filteredPending > 0 ? ` &middot; In Progress: ${formatRm(filteredPending)}` : ''}`;
            empty.hidden = n !== 0;
        }

        function setLedgerMonth(ym) {
            if (!ym || ym === 'all') {
                monthFilter.value = 'all';
                dateFrom.value = '';
                dateTo.value = '';
                applyLedgerFilters();
                return;
            }
            const parts = ym.split('-');
            if (parts.length !== 2) {
                return;
            }
            const y = Number(parts[0]);
            const m = Number(parts[1]);
            const range = getMonthRange(y, m);
            if (![...monthFilter.options].some(opt => opt.value === range.ym)) {
                const opt = document.createElement('option');
                opt.value = range.ym;
                opt.textContent = `${MONTH_SHORT[m - 1]} ${y} (${range.ym})`;
                monthFilter.insertBefore(opt, monthFilter.querySelector('option[value="custom"]'));
            }
            monthFilter.value = range.ym;
            dateFrom.value = range.from;
            dateTo.value = range.to;
            applyLedgerFilters();
        }

        function syncMonthDropdownFromDates() {
            const f = dateFrom.value;
            const t = dateTo.value;
            if (!f && !t) {
                monthFilter.value = 'all';
                return;
            }
            if (f && t && f.slice(0, 7) === t.slice(0, 7)) {
                const ym = f.slice(0, 7);
                const [y, m] = ym.split('-').map(Number);
                const range = getMonthRange(y, m);
                if (f === range.from && t === range.to && [...monthFilter.options].some(opt => opt.value === ym)) {
                    monthFilter.value = ym;
                    return;
                }
            }
            monthFilter.value = 'custom';
        }

        reportYearEl.addEventListener('change', updateReport);
        reportMonthEl.addEventListener('change', updateReport);

        reportCurrentMonthBtn.addEventListener('click', () => {
            reportYearEl.value = String(salesMatrix.current_year);
            reportMonthEl.value = String(salesMatrix.current_month);
            updateReport();
        });

        applyMonthToLedgerBtn.addEventListener('click', () => {
            const year = Number(reportYearEl.value);
            const month = Number(reportMonthEl.value);
            const range = getMonthRange(year, month);
            setLedgerMonth(range.ym);
            document.getElementById('paymentLedgerSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });

        monthlyBreakdownRows.addEventListener('click', event => {
            const btn = event.target.closest('.report-row-filter-btn');
            if (!btn) {
                return;
            }
            const ym = btn.dataset.filterYm;
            if (ym) {
                const [y, m] = ym.split('-').map(Number);
                reportYearEl.value = String(y);
                reportMonthEl.value = String(m);
                updateReport();
                setLedgerMonth(ym);
                document.getElementById('paymentLedgerSection').scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });

        monthFilter.addEventListener('change', () => {
            if (monthFilter.value === 'custom') {
                return;
            }
            setLedgerMonth(monthFilter.value);
        });

        dateFrom.addEventListener('change', () => {
            syncMonthDropdownFromDates();
            applyLedgerFilters();
        });

        dateTo.addEventListener('change', () => {
            syncMonthDropdownFromDates();
            applyLedgerFilters();
        });

        document.getElementById('paymentFilterForm').addEventListener('submit', event => {
            event.preventDefault();
            applyLedgerFilters();
        });

        status.addEventListener('change', applyLedgerFilters);

        document.getElementById('paymentReset').addEventListener('click', () => {
            search.value = '';
            status.value = 'all';
            monthFilter.value = 'all';
            dateFrom.value = '';
            dateTo.value = '';
            if (window.location.search) {
                window.history.replaceState({}, '', window.location.pathname);
            }
            applyLedgerFilters();
        });

        // Initial URL query support (?search=&status=&month=YYYY-MM&from=YYYY-MM-DD&to=YYYY-MM-DD&view=yoy|monthly)
        const urlParams = new URLSearchParams(window.location.search);
        const initialSearch = (urlParams.get('search') || '').trim();
        const initialStatus = (urlParams.get('status') || '').trim().toUpperCase();
        const initialMonth = (urlParams.get('month') || '').trim();
        const initialFrom = (urlParams.get('from') || '').trim();
        const initialTo = (urlParams.get('to') || '').trim();

        if (initialSearch) {
            search.value = initialSearch;
        }
        if (['ALL', 'REFUND_REVIEW', 'PAID', 'VOID'].includes(initialStatus)) {
            status.value = initialStatus === 'ALL' ? 'all' : initialStatus;
        } else if (initialStatus === 'IN PROGRESS') {
            status.value = 'REFUND_REVIEW';
        }
        if (/^\d{4}-(0[1-9]|1[0-2])$/.test(initialMonth)) {
            setLedgerMonth(initialMonth);
        } else if (initialFrom || initialTo) {
            if (/^\d{4}-\d{2}-\d{2}$/.test(initialFrom)) dateFrom.value = initialFrom;
            if (/^\d{4}-\d{2}-\d{2}$/.test(initialTo)) dateTo.value = initialTo;
            syncMonthDropdownFromDates();
            applyLedgerFilters();
        } else if (initialSearch || status.value === 'REFUND_REVIEW') {
            applyLedgerFilters();
        } else {
            setLedgerMonth(salesMatrix.current_year_month);
        }

        updateReport();

        function showPaymentReviewAlert(options) {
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

        document.querySelectorAll('.js-refund-decision-form').forEach(form => {
            form.addEventListener('submit', async event => {
                if (form.dataset.confirmed === '1') {
                    return;
                }
                event.preventDefault();

                const isApprove = form.dataset.decision === 'approve';
                const wrap = form.closest('.payments-actions');
                const paymentId = wrap ? (wrap.dataset.paymentId || '') : '';
                const bookingRef = wrap ? (wrap.dataset.bookingRef || '') : '';
                const customerName = wrap ? (wrap.dataset.customerName || '') : '';
                const amountText = wrap ? (wrap.dataset.amount || '') : '';
                const contextParts = [bookingRef, customerName, amountText].filter(Boolean);
                const contextSuffix = contextParts.length > 0 ? ` (${contextParts.join(' • ')})` : '';

                const confirmResult = await showPaymentReviewAlert({
                    icon: isApprove ? 'question' : 'warning',
                    title: isApprove ? 'Approve Refund Request?' : 'Reject Refund Request?',
                    text: isApprove
                        ? `Approve refund for ${paymentId}${contextSuffix}? The payment will be recorded as VOID.`
                        : `Reject refund request for ${paymentId}${contextSuffix}? The payment status will remain PAID.`,
                    showCancelButton: true,
                    confirmButtonText: isApprove ? 'Yes, Approve Refund' : 'Yes, Reject',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: isApprove ? '#16a34a' : '#dc2626',
                    cancelButtonColor: '#64748b',
                    reverseButtons: true
                });

                if (!confirmResult || !confirmResult.isConfirmed) {
                    return;
                }

                form.dataset.confirmed = '1';
                const submitBtn = form.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                }
                form.submit();
            });
        });

        const paymentsAlertPayload = <?= json_encode($paymentsAlertPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        if (paymentsAlertPayload && paymentsAlertPayload.message) {
            const alertIcon = ['success', 'info', 'warning', 'error'].includes(paymentsAlertPayload.type)
                ? paymentsAlertPayload.type
                : 'info';
            const confirmColorMap = {
                success: '#16a34a',
                info: '#4f46e5',
                warning: '#d97706',
                error: '#dc2626'
            };
            showPaymentReviewAlert({
                icon: alertIcon,
                title: paymentsAlertPayload.title || 'Refund Review',
                text: paymentsAlertPayload.message,
                confirmButtonText: 'OK',
                confirmButtonColor: confirmColorMap[alertIcon] || '#4f46e5'
            });
        }
    })();
</script>
<?php include(__DIR__ . '/layouts/footer.php'); ?>