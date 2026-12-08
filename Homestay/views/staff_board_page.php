<?php
$currentPage = 'staff_board';
$escapeStaff = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$openWorkOrders = array_values(array_filter($workOrders, static fn($o) => strtoupper((string)($o['status'] ?? '')) !== 'COMPLETED'));
$openCount = count($openWorkOrders);
$urgentCount = count(array_filter($openWorkOrders, static fn($o) => in_array(strtoupper((string)($o['type'] ?? '')), ['URGENT', 'HIGH'], true)));
$pendingCount = count(array_filter($workOrders, static fn($o) => strtoupper((string)($o['status'] ?? '')) === 'PENDING'));
$inProgressCount = count(array_filter($workOrders, static fn($o) => strtoupper((string)($o['status'] ?? '')) === 'IN PROGRESS'));
$completedCount = count(array_filter($workOrders, static fn($o) => strtoupper((string)($o['status'] ?? '')) === 'COMPLETED'));
$formatStaffDate = static function ($date): string {
    $timestamp = strtotime((string)$date);
    return $timestamp ? date('D, d M', $timestamp) : (string)$date;
};
$pageStylesheet = '/Mini_Project/Homestay/public/assest/css/staff.css?v=10';
include(__DIR__ . '/layouts/head.php');
include(__DIR__ . '/layouts/header.php');
?>
<main class="staff-board-page">
    <div class="staff-board-heading">
        <div>
            <p class="staff-eyebrow">GOLDEN HOMESTAY OPERATIONS</p>
            <h1>Staff Board</h1>
            <p>Welcome, <?= $escapeStaff($staffProfile ? $staffProfile->get_name() : 'Staff') ?>. Review assigned repairs, your shifts, and leave requests.</p>
        </div>
        <?php if ($staffProfile && $staffProfile->get_position()): ?>
            <span class="staff-role-chip"><i class="fa-solid fa-user-gear"></i> <?= $escapeStaff($staffProfile->get_position()) ?></span>
        <?php endif; ?>
    </div>

    <?php if (!empty($staffLoadError)): ?>
        <div class="staff-alert staff-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation"></i> <?= $escapeStaff($staffLoadError) ?></div>
    <?php endif; ?>
    <?php if ($staffFlash): ?>
        <div class="staff-alert staff-alert-<?= $escapeStaff($staffFlash['type'] ?? 'success') ?>" role="status">
            <i class="fa-solid <?= ($staffFlash['type'] ?? '') === 'error' ? 'fa-circle-exclamation' : 'fa-circle-check' ?>"></i>
            <?= $escapeStaff($staffFlash['message'] ?? '') ?>
        </div>
    <?php endif; ?>

    <?php if ($staffProfile): ?>
        <div class="staff-board-grid">
            <section class="staff-panel staff-work-panel">
                <div class="staff-panel-heading">
                    <div>
                        <h2><i class="fa-solid fa-list-check"></i> Maintenance Requests &amp; Work Orders</h2>
                        <p>Review urgency level, start pending repairs, and complete active maintenance tasks.</p>
                    </div>
                    <div class="staff-work-badges">
                        <?php if ($urgentCount > 0): ?>
                            <span class="staff-urgent-alert-chip">
                                <i class="fa-solid fa-triangle-exclamation"></i> <?= $urgentCount ?> Urgent / High
                            </span>
                        <?php endif; ?>
                        <span class="staff-count-chip"><?= $openCount ?> Open <?= $openCount === 1 ? 'Task' : 'Tasks' ?></span>
                    </div>
                </div>

                <!-- Maintenance Status & Urgency Filter Bar -->
                <div class="staff-filter-bar" role="tablist" aria-label="Filter maintenance requests">
                    <button type="button" class="staff-filter-btn is-active" data-filter="open" onclick="filterMaintenanceOrders('open', this)">
                        Open (<?= $openCount ?>)
                    </button>
                    <button type="button" class="staff-filter-btn" data-filter="urgent" onclick="filterMaintenanceOrders('urgent', this)">
                        Urgent / High (<?= $urgentCount ?>)
                    </button>
                    <button type="button" class="staff-filter-btn" data-filter="pending" onclick="filterMaintenanceOrders('pending', this)">
                        Pending (<?= $pendingCount ?>)
                    </button>
                    <button type="button" class="staff-filter-btn" data-filter="in_progress" onclick="filterMaintenanceOrders('in_progress', this)">
                        In Progress (<?= $inProgressCount ?>)
                    </button>
                    <button type="button" class="staff-filter-btn" data-filter="completed" onclick="filterMaintenanceOrders('completed', this)">
                        Completed (<?= $completedCount ?>)
                    </button>
                    <button type="button" class="staff-filter-btn" data-filter="all" onclick="filterMaintenanceOrders('all', this)">
                        All (<?= count($workOrders) ?>)
                    </button>
                </div>

                <?php if (!$workOrders): ?>
                    <div class="staff-empty-state"><i class="fa-regular fa-circle-check"></i><strong>No maintenance requests</strong><span>New resident defect reports will appear here.</span></div>
                <?php endif; ?>

                <div id="staffFilterEmptyState" class="staff-empty-state" style="display: <?= ($workOrders && $openCount === 0) ? 'grid' : 'none' ?>;">
                    <i class="fa-regular fa-circle-check"></i>
                    <strong>No matching maintenance requests</strong>
                    <span>Try another status or urgency filter above.</span>
                </div>

                <?php foreach ($workOrders as $order): ?>
                    <?php
                    $priority = strtoupper((string)$order['type']);
                    $status = strtoupper((string)$order['status']);
                    $isUrgentOrHigh = in_array($priority, ['URGENT', 'HIGH'], true);
                    $isCompleted = $status === 'COMPLETED';
                    $statusSlug = strtolower(str_replace(' ', '_', $status));
                    ?>
                    <article class="staff-work-card<?= ($isUrgentOrHigh && !$isCompleted) ? ' is-urgent-card' : '' ?><?= $isCompleted ? ' is-completed-card' : '' ?>"
                             data-status="<?= $escapeStaff($statusSlug) ?>"
                             data-priority="<?= $escapeStaff(strtolower($priority)) ?>"
                             <?= $isCompleted ? 'style="display: none;"' : '' ?>>
                        <div class="staff-work-card-top">
                            <div class="staff-work-tags">
                                <span class="staff-priority staff-priority-<?= $escapeStaff(strtolower($priority)) ?>">
                                    <?php if ($priority === 'URGENT'): ?>
                                        <i class="fa-solid fa-triangle-exclamation" style="margin-right: 4px;"></i>
                                    <?php elseif ($priority === 'HIGH'): ?>
                                        <i class="fa-solid fa-circle-exclamation" style="margin-right: 4px;"></i>
                                    <?php endif; ?>
                                    <?= $escapeStaff($priority) ?>
                                </span>
                                <span class="staff-room-tag"><?= $escapeStaff($order['room_name'] ?: $order['room_id']) ?></span>
                                <span class="staff-ticket-id-tag">#<?= $escapeStaff($order['maintenance_id']) ?></span>
                            </div>
                            <span class="staff-status staff-status-<?= $escapeStaff(strtolower(str_replace(' ', '-', $status))) ?>"><?= $escapeStaff(ucwords(strtolower($status))) ?></span>
                        </div>
                        <h3><?= $escapeStaff($order['title']) ?></h3>
                        <p class="staff-work-description"><?= nl2br($escapeStaff($order['description'] ?: 'No description provided.')) ?></p>
                        <p class="staff-work-meta">
                            Reported <?= $escapeStaff(date('d M Y, g:i A', strtotime($order['reported_date']))) ?> &middot; <?= $escapeStaff($order['reported_by']) ?>
                            <?php if ($isCompleted && !empty($order['completed_date'])): ?>
                                &middot; Completed <?= $escapeStaff(date('d M Y, g:i A', strtotime($order['completed_date']))) ?>
                            <?php endif; ?>
                        </p>

                        <?php if ($status === 'PENDING'): ?>
                            <form method="POST" action="/Mini_Project/Homestay/public/staff.php" class="staff-action-row">
                                <input type="hidden" name="csrf_token" value="<?= $escapeStaff($staffCsrfToken) ?>">
                                <input type="hidden" name="action" value="start_work_order">
                                <input type="hidden" name="maintenance_id" value="<?= $escapeStaff($order['maintenance_id']) ?>">
                                <button type="submit" class="staff-button staff-button-outline"><i class="fa-solid fa-play"></i> Start Repair</button>
                            </form>
                        <?php elseif ($status === 'IN PROGRESS'): ?>
                            <form method="POST" action="/Mini_Project/Homestay/public/staff.php" class="staff-resolution-form">
                                <input type="hidden" name="csrf_token" value="<?= $escapeStaff($staffCsrfToken) ?>">
                                <input type="hidden" name="maintenance_id" value="<?= $escapeStaff($order['maintenance_id']) ?>">
                                <label for="notes-<?= $escapeStaff($order['maintenance_id']) ?>">Technician Resolution Notes:</label>
                                <textarea id="notes-<?= $escapeStaff($order['maintenance_id']) ?>" name="resolution_notes" rows="3" maxlength="10000" placeholder="Describe actions taken (e.g. Flushed drain pan, replaced seal)..."><?= $escapeStaff($order['resolution_notes'] ?? '') ?></textarea>
                                <div class="staff-action-row">
                                    <button type="submit" name="action" value="save_work_order" class="staff-button staff-button-secondary">Save Draft</button>
                                    <button type="submit" name="action" value="complete_work_order" class="staff-button staff-button-success"><i class="fa-solid fa-circle-check"></i> Complete &amp; Close Ticket</button>
                                </div>
                            </form>
                        <?php elseif ($isCompleted && !empty($order['resolution_notes'])): ?>
                            <div class="staff-completed-notes">
                                <strong><i class="fa-solid fa-clipboard-check"></i> Technician Resolution Notes:</strong>
                                <p><?= nl2br($escapeStaff($order['resolution_notes'])) ?></p>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>

            <aside class="staff-sidebar">
                <section class="staff-panel">
                    <div class="staff-panel-heading">
                        <div><h2><i class="fa-regular fa-calendar-days"></i> My Scheduled Shifts</h2><p>Your upcoming assigned timetable</p></div>
                    </div>
                    <?php if (!$upcomingSchedules): ?>
                        <div class="staff-empty-compact">No upcoming shifts are scheduled.</div>
                    <?php else: ?>
                        <div class="staff-schedule-list">
                            <?php foreach ($upcomingSchedules as $shift): ?>
                                <div class="staff-schedule-item">
                                    <div class="staff-schedule-item-main">
                                        <strong><?= $escapeStaff($formatStaffDate($shift['date'])) ?></strong>
                                        <span><i class="fa-solid fa-clock"></i> <?= $escapeStaff(date('H:i', strtotime($shift['start_time']))) ?> – <?= $escapeStaff(date('H:i', strtotime($shift['end_time']))) ?></span>
                                    </div>
                                    <span class="staff-schedule-duty" title="Assigned duty">
                                        <small>Assigned duty</small>
                                        <i class="fa-solid fa-location-dot"></i> <?= $escapeStaff(trim((string)($shift['duty_zone'] ?? '')) ?: 'General Duty') ?>
                                    </span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>

                <section class="staff-panel staff-leave-panel">
                    <div class="staff-panel-heading">
                        <div><h2><i class="fa-solid fa-file-medical"></i> My Leave Requests</h2><p>Submit or review your medical and personal leave.</p></div>
                    </div>
                    <?php if (!$leaveRequests): ?>
                        <div class="staff-empty-compact">You have not submitted a leave request yet.</div>
                    <?php else: ?>
                        <div class="staff-leave-tools">
                            <label class="staff-leave-status-label" for="staffLeaveStatus">Filter by status</label>
                            <select class="staff-leave-status-filter" id="staffLeaveStatus" aria-label="Filter leave requests by status">
                                <option value="all">All statuses</option>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        <p class="staff-leave-result-count" id="staffLeaveResultCount" aria-live="polite"></p>
                        <div class="staff-leave-list">
                            <?php foreach ($leaveRequests as $leave): ?>
                                <?php $reviewStatus = $leave['review_status']; ?>
                                <article class="staff-leave-card" data-status="<?= $escapeStaff(strtolower($reviewStatus)) ?>">
                                    <div class="staff-leave-card-top">
                                        <strong>Ref: <?= $escapeStaff($leave['leave_id']) ?></strong>
                                        <span class="staff-review-status staff-review-<?= $escapeStaff(strtolower($reviewStatus)) ?>"><?= $escapeStaff(ucwords(strtolower($reviewStatus))) ?></span>
                                    </div>
                                    <p><?= $escapeStaff(date('d M Y', strtotime($leave['start_date']))) ?> – <?= $escapeStaff(date('d M Y', strtotime($leave['end_date']))) ?></p>
                                    <?php if (!empty($leave['reason'])): ?><p class="staff-leave-reason"><?= $escapeStaff($leave['reason']) ?></p><?php endif; ?>
                                    <?php if (!empty($leave['file_support'])): ?><a class="staff-document-link" href="/Mini_Project/Homestay/public/staff_document.php?leave_id=<?= rawurlencode($leave['leave_id']) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-paperclip"></i> Supporting document</a><?php endif; ?>
                                    <?php if ($reviewStatus !== 'PENDING' && !empty($leave['reviewer_name'])): ?><small>Reviewed by <?= $escapeStaff($leave['reviewer_name']) ?></small><?php endif; ?>
                                </article>
                            <?php endforeach; ?>
                        </div>
                        <div class="staff-leave-no-results" id="staffLeaveNoResults" hidden>No leave requests match these filters.</div>
                        <nav class="staff-leave-pagination" id="staffLeavePagination" aria-label="Leave request pages">
                            <div class="staff-leave-page-buttons" id="staffLeavePageButtons"></div>
                        </nav>
                    <?php endif; ?>
                    <button type="button" class="staff-button staff-button-danger-outline staff-leave-open" onclick="openStaffLeaveDialog()"><i class="fa-solid fa-plus"></i> Submit Medical Certificate</button>
                </section>
            </aside>
        </div>
    <?php endif; ?>
</main>

<div class="staff-dialog-backdrop" id="staffLeaveDialog" hidden onclick="if(event.target===this) closeStaffLeaveDialog()">
    <section class="staff-dialog" role="dialog" aria-modal="true" aria-labelledby="staffLeaveTitle">
        <div class="staff-dialog-heading"><div><h2 id="staffLeaveTitle">Submit Leave Request</h2><p>Requests are sent to management for review.</p></div><button type="button" aria-label="Close" onclick="closeStaffLeaveDialog()">&times;</button></div>
        <form method="POST" action="/Mini_Project/Homestay/public/staff.php" enctype="multipart/form-data" class="staff-leave-form">
            <input type="hidden" name="csrf_token" value="<?= $escapeStaff($staffCsrfToken) ?>">
            <input type="hidden" name="action" value="submit_leave">
            <div class="staff-date-grid">
                <label>Start date <span class="staff-required" aria-hidden="true">*</span><input type="date" name="start_date" min="<?= date('Y-m-d') ?>" required></label>
                <label>End date <span class="staff-required" aria-hidden="true">*</span><input type="date" name="end_date" min="<?= date('Y-m-d') ?>" required></label>
            </div>
            <label>Reason<textarea name="reason" rows="3" maxlength="5000" placeholder="Briefly explain your leave request"></textarea></label>
            <label>Supporting document <span class="staff-required" aria-hidden="true">*</span> <span class="staff-muted">(PDF/JPG/PNG, up to 5 MB)</span><input type="file" name="file_support" accept="application/pdf,image/jpeg,image/png" required onclick="this.value=''"></label>
            <div class="staff-dialog-actions"><button type="button" class="staff-button staff-button-secondary" onclick="closeStaffLeaveDialog()">Cancel</button><button type="submit" class="staff-button staff-button-danger"><i class="fa-solid fa-paper-plane"></i> Submit Request</button></div>
        </form>
    </section>
</div>

<script>
function openStaffLeaveDialog() {
    const dialog = document.getElementById('staffLeaveDialog');
    dialog.hidden = false;
    document.body.classList.add('staff-dialog-open');
}
function closeStaffLeaveDialog() {
    const dialog = document.getElementById('staffLeaveDialog');
    const fileInput = dialog.querySelector('input[name="file_support"]');
    if (fileInput) fileInput.value = '';
    dialog.hidden = true;
    document.body.classList.remove('staff-dialog-open');
}
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') closeStaffLeaveDialog();
});

(() => {
    const list = document.querySelector('.staff-leave-list');
    if (!list) return;

    const cards = Array.from(list.querySelectorAll('.staff-leave-card'));
    const status = document.getElementById('staffLeaveStatus');
    const count = document.getElementById('staffLeaveResultCount');
    const noResults = document.getElementById('staffLeaveNoResults');
    const pagination = document.getElementById('staffLeavePagination');
    const pageButtons = document.getElementById('staffLeavePageButtons');
    const perPage = 4;
    let currentPage = 1;

    function render() {
        const selectedStatus = status.value;
        const filtered = cards.filter(card => selectedStatus === 'all' || card.dataset.status === selectedStatus);
        const pageCount = Math.ceil(filtered.length / perPage);
        currentPage = Math.min(Math.max(currentPage, 1), Math.max(pageCount, 1));
        const start = (currentPage - 1) * perPage;
        const visible = new Set(filtered.slice(start, start + perPage));

        cards.forEach(card => { card.hidden = !visible.has(card); });
        count.textContent = filtered.length
            ? `Showing ${start + 1}–${Math.min(start + perPage, filtered.length)} of ${filtered.length} leave requests`
            : 'Showing 0 leave requests';
        noResults.hidden = filtered.length !== 0;
        pagination.hidden = pageCount <= 1;
        pageButtons.replaceChildren();

        const addPageButton = (label, page, disabled = false, active = false) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `staff-leave-page-button${active ? ' is-active' : ''}`;
            button.textContent = label;
            button.disabled = disabled;
            if (active) button.setAttribute('aria-current', 'page');
            button.addEventListener('click', () => { currentPage = page; render(); });
            pageButtons.append(button);
        };

        addPageButton('Previous', currentPage - 1, currentPage <= 1);
        const pages = new Set([1, pageCount]);
        for (let page = currentPage - 1; page <= currentPage + 1; page++) {
            if (page >= 1 && page <= pageCount) pages.add(page);
        }
        const visiblePages = Array.from(pages).sort((a, b) => a - b);
        let previousPage = 0;
        visiblePages.forEach(page => {
            if (page - previousPage > 2) {
                const ellipsis = document.createElement('span');
                ellipsis.className = 'staff-leave-page-ellipsis';
                ellipsis.textContent = '…';
                ellipsis.setAttribute('aria-hidden', 'true');
                pageButtons.append(ellipsis);
            } else if (page - previousPage === 2) {
                addPageButton(String(previousPage + 1), previousPage + 1);
            }
            addPageButton(String(page), page, false, page === currentPage);
            previousPage = page;
        });
        addPageButton('Next', currentPage + 1, currentPage >= pageCount);
    }

    status.addEventListener('change', () => { currentPage = 1; render(); });
    render();
})();

function filterMaintenanceOrders(filterKey, btn) {
    document.querySelectorAll('.staff-filter-btn').forEach(b => b.classList.remove('is-active'));
    if (btn) btn.classList.add('is-active');

    const cards = document.querySelectorAll('.staff-work-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const status = card.dataset.status || '';
        const priority = card.dataset.priority || '';
        let show = false;

        if (filterKey === 'all') {
            show = true;
        } else if (filterKey === 'open') {
            show = status !== 'completed';
        } else if (filterKey === 'urgent') {
            show = status !== 'completed' && (priority === 'urgent' || priority === 'high');
        } else {
            show = status === filterKey;
        }

        card.style.display = show ? 'block' : 'none';
        if (show) visibleCount++;
    });

    const emptyState = document.getElementById('staffFilterEmptyState');
    if (emptyState && cards.length > 0) {
        emptyState.style.display = visibleCount === 0 ? 'grid' : 'none';
    }
}
</script>

<?php include(__DIR__ . '/layouts/footer.php'); ?>
