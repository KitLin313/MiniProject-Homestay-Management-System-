<?php
$currentPage = 'staff_board';
$escapeStaff = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$openCount = count($workOrders);
$formatStaffDate = static function ($date): string {
    $timestamp = strtotime((string)$date);
    return $timestamp ? date('D, d M', $timestamp) : (string)$date;
};
$pageStylesheet = '/Mini_Project/Homestay/public/assest/css/staff.css?v=2';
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
                        <h2><i class="fa-solid fa-list-check"></i> Assigned Repair Work Orders</h2>
                        <p>Claim open work, record what you did, and close completed repairs.</p>
                    </div>
                    <span class="staff-count-chip"><?= $openCount ?> Open <?= $openCount === 1 ? 'Task' : 'Tasks' ?></span>
                </div>

                <?php if (!$workOrders): ?>
                    <div class="staff-empty-state"><i class="fa-regular fa-circle-check"></i><strong>No open work orders</strong><span>New repair requests will appear here.</span></div>
                <?php endif; ?>

                <?php foreach ($workOrders as $order): ?>
                    <?php
                    $priority = strtoupper((string)$order['type']);
                    $status = strtoupper((string)$order['status']);
                    $isAssigned = (string)($order['assigned_staff_id'] ?? '') === $staffProfile->get_staff_id();
                    ?>
                    <article class="staff-work-card">
                        <div class="staff-work-card-top">
                            <div class="staff-work-tags">
                                <span class="staff-priority staff-priority-<?= $escapeStaff(strtolower($priority)) ?>"><?= $escapeStaff($priority) ?></span>
                                <span class="staff-room-tag"><?= $escapeStaff($order['room_name'] ?: $order['room_id']) ?></span>
                                <?php if (!$isAssigned): ?><span class="staff-unassigned-tag">Unassigned</span><?php endif; ?>
                            </div>
                            <span class="staff-status staff-status-<?= $escapeStaff(strtolower(str_replace(' ', '-', $status))) ?>"><?= $escapeStaff(ucwords(strtolower($status))) ?></span>
                        </div>
                        <h3><?= $escapeStaff($order['title']) ?></h3>
                        <p class="staff-work-description"><?= nl2br($escapeStaff($order['description'] ?? 'No description provided.')) ?></p>
                        <p class="staff-work-meta">Reported <?= $escapeStaff(date('d M Y, g:i A', strtotime($order['reported_date']))) ?> · <?= $escapeStaff($order['reported_by']) ?></p>

                        <?php if ($status === 'PENDING'): ?>
                            <form method="POST" action="/Mini_Project/Homestay/public/staff.php" class="staff-action-row">
                                <input type="hidden" name="csrf_token" value="<?= $escapeStaff($staffCsrfToken) ?>">
                                <input type="hidden" name="action" value="start_work_order">
                                <input type="hidden" name="maintenance_id" value="<?= $escapeStaff($order['maintenance_id']) ?>">
                                <button type="submit" class="staff-button staff-button-outline"><i class="fa-solid fa-play"></i> Start Repair</button>
                            </form>
                        <?php elseif ($status === 'IN PROGRESS' && $isAssigned): ?>
                            <form method="POST" action="/Mini_Project/Homestay/public/staff.php" class="staff-resolution-form">
                                <input type="hidden" name="csrf_token" value="<?= $escapeStaff($staffCsrfToken) ?>">
                                <input type="hidden" name="maintenance_id" value="<?= $escapeStaff($order['maintenance_id']) ?>">
                                <label for="notes-<?= $escapeStaff($order['maintenance_id']) ?>">Technician Resolution Notes</label>
                                <textarea id="notes-<?= $escapeStaff($order['maintenance_id']) ?>" name="resolution_notes" rows="3" maxlength="10000" placeholder="Describe the actions taken…"><?= $escapeStaff($order['resolution_notes'] ?? '') ?></textarea>
                                <div class="staff-action-row">
                                    <button type="submit" name="action" value="save_work_order" class="staff-button staff-button-secondary">Save Draft</button>
                                    <button type="submit" name="action" value="complete_work_order" class="staff-button staff-button-success"><i class="fa-solid fa-circle-check"></i> Complete &amp; Close</button>
                                </div>
                            </form>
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
                        <div class="staff-leave-list">
                            <?php foreach ($leaveRequests as $leave): ?>
                                <?php $reviewStatus = $leave['review_status']; ?>
                                <article class="staff-leave-card">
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
</script>

<?php include(__DIR__ . '/layouts/footer.php'); ?>
