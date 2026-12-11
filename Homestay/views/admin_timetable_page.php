<?php
$escapeSchedule = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$assignmentsByCell = [];
foreach ($assignments as $assignment) {
    $key = $assignment['date'] . '|' . $assignment['start_time'] . '|' . $assignment['end_time'];
    $assignmentsByCell[$key][] = $assignment;
}
$defaultShiftDate = $weekStart < date('Y-m-d') ? date('Y-m-d') : $weekStart;
include(__DIR__ . '/layouts/head.php');
include(__DIR__ . '/layouts/header.php');
?>
<main class="admin-timetable-page">
    <div class="timetable-page-heading">
        <div>
            <p class="timetable-eyebrow">ADMIN CONSOLE</p>
            <h1><i class="fa-regular fa-calendar-days"></i> Staff Timetable Scheduler</h1>
            <p>View weekly working shifts, assign staff, and manage on-duty coverage.</p>
        </div>
    </div>

    <section class="timetable-panel">
        <div class="timetable-panel-heading">
            <div>
                <h2><i class="fa-solid fa-calendar-days"></i> Staff Working Time &amp; Shift Timetable</h2>
                <p>View weekly working hours, reassign staff shifts, and manage on-duty coverage.</p>
            </div>
            <button type="button" class="timetable-primary-button" onclick="openShiftDialog()"><i class="fa-solid fa-plus"></i> Add Shift</button>
        </div>

        <div class="timetable-toolbar">
            <div class="timetable-week-controls">
                <a href="/Mini_Project/Homestay/public/admin_timetable.php?week=<?= $escapeSchedule($previousWeek) ?>" aria-label="Previous week"><i class="fa-solid fa-chevron-left"></i></a>
                <strong><?= $escapeSchedule($currentWeekLabel) ?></strong>
                <a href="/Mini_Project/Homestay/public/admin_timetable.php?week=<?= $escapeSchedule($nextWeek) ?>" aria-label="Next week"><i class="fa-solid fa-chevron-right"></i></a>
                <a class="timetable-this-week" href="/Mini_Project/Homestay/public/admin_timetable.php">This week</a>
            </div>
            <span class="timetable-staff-count"><i class="fa-solid fa-users"></i> <?= count($staffMembers) ?> active staff</span>
        </div>

        <div class="timetable-scroll-wrap">
            <table class="staff-timetable">
                <thead>
                    <tr>
                        <th class="shift-period-heading">SHIFT PERIOD</th>
                        <?php foreach ($weekDays as $day): ?><th><?= $escapeSchedule($day['label']) ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($shiftRows as $shift): ?>
                        <tr>
                            <th class="shift-period-cell shift-period-<?= $escapeSchedule($shift['class']) ?>">
                                <strong><i class="fa-solid <?= $escapeSchedule($shift['icon']) ?>"></i> <?= $escapeSchedule($shift['name']) ?></strong>
                                <span><?= $escapeSchedule($shift['start']) ?> – <?= $escapeSchedule($shift['end']) ?><?= $shift['class'] === 'night' ? ' (next day)' : '' ?></span>
                            </th>
                            <?php foreach ($weekDays as $day): ?>
                                <?php
                                $cellKey = $day['date'] . '|' . $shift['start'] . ':00|' . $shift['end'] . ':00';
                                $cellAssignments = $assignmentsByCell[$cellKey] ?? [];
                                ?>
                                <td>
                                    <?php if (!$cellAssignments): ?>
                                        <span class="timetable-empty-cell">—</span>
                                    <?php else: ?>
                                        <?php foreach ($cellAssignments as $assignment): ?>
                                            <button type="button" class="shift-assignment shift-assignment-<?= $escapeSchedule($shift['class']) ?><?= !empty($assignment['has_pending_leave']) ? ' shift-assignment-pending-leave' : '' ?><?= (string)$assignment['date'] < date('Y-m-d') ? ' shift-assignment-past' : '' ?>"
                                                data-schedule-id="<?= $escapeSchedule($assignment['schedule_id']) ?>"
                                                data-staff-id="<?= $escapeSchedule($assignment['staff_id']) ?>"
                                                data-staff-name="<?= $escapeSchedule($assignment['staff_name']) ?>"
                                                data-date="<?= $escapeSchedule($assignment['date']) ?>"
                                                data-start-time="<?= $escapeSchedule(substr($assignment['start_time'], 0, 5)) ?>"
                                                data-end-time="<?= $escapeSchedule(substr($assignment['end_time'], 0, 5)) ?>"
                                                data-duty-zone="<?= $escapeSchedule($assignment['duty_zone'] ?? '') ?>"
                                            <?= ((string)$assignment['date'] < date('Y-m-d') || !empty($assignment['has_pending_leave'])) ? 'disabled aria-disabled="true"' : 'onclick="openShiftDialog(this)"' ?>
                                                title="<?= (string)$assignment['date'] < date('Y-m-d') ? 'Past shifts cannot be edited or deleted.' : (!empty($assignment['has_pending_leave']) ? 'Locked while the leave request is pending. Review it in MC Approvals & Replacement.' : 'Click to edit this shift assignment') ?>">
                                                <strong><?= $escapeSchedule($assignment['staff_name']) ?></strong>
                                                <span class="shift-assignment-role"><?= $escapeSchedule($assignment['position'] ?: 'Staff member') ?></span>
                                                <span class="shift-assignment-zone"><?= $escapeSchedule($assignment['duty_zone'] ?: 'General Duty') ?></span>
                                            </button>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="timetable-mobile-days" aria-label="Weekly staff shifts">
            <?php foreach ($weekDays as $day): ?>
                <article class="timetable-mobile-day">
                    <h3><?= $escapeSchedule($day['label']) ?></h3>
                    <?php foreach ($shiftRows as $shift): ?>
                        <?php
                        $cellKey = $day['date'] . '|' . $shift['start'] . ':00|' . $shift['end'] . ':00';
                        $cellAssignments = $assignmentsByCell[$cellKey] ?? [];
                        ?>
                        <div class="timetable-mobile-shift">
                            <div class="timetable-mobile-shift-label timetable-mobile-shift-<?= $escapeSchedule($shift['class']) ?>">
                                <strong><?= $escapeSchedule($shift['name']) ?></strong>
                                <small><?= $escapeSchedule($shift['start']) ?>–<?= $escapeSchedule($shift['end']) ?></small>
                            </div>
                            <div class="timetable-mobile-shift-assignments">
                                <?php if (!$cellAssignments): ?>
                                    <span class="timetable-mobile-empty">No assignment</span>
                                <?php else: ?>
                                    <?php foreach ($cellAssignments as $assignment): ?>
                                        <button type="button" class="shift-assignment shift-assignment-<?= $escapeSchedule($shift['class']) ?><?= !empty($assignment['has_pending_leave']) ? ' shift-assignment-pending-leave' : '' ?><?= (string)$assignment['date'] < date('Y-m-d') ? ' shift-assignment-past' : '' ?>"
                                            data-schedule-id="<?= $escapeSchedule($assignment['schedule_id']) ?>"
                                            data-staff-id="<?= $escapeSchedule($assignment['staff_id']) ?>"
                                            data-staff-name="<?= $escapeSchedule($assignment['staff_name']) ?>"
                                            data-date="<?= $escapeSchedule($assignment['date']) ?>"
                                            data-start-time="<?= $escapeSchedule(substr($assignment['start_time'], 0, 5)) ?>"
                                            data-end-time="<?= $escapeSchedule(substr($assignment['end_time'], 0, 5)) ?>"
                                            data-duty-zone="<?= $escapeSchedule($assignment['duty_zone'] ?? '') ?>"
                                            <?= ((string)$assignment['date'] < date('Y-m-d') || !empty($assignment['has_pending_leave'])) ? 'disabled aria-disabled="true"' : 'onclick="openShiftDialog(this)"' ?>
                                            title="<?= (string)$assignment['date'] < date('Y-m-d') ? 'Past shifts cannot be edited or deleted.' : (!empty($assignment['has_pending_leave']) ? 'Locked while the leave request is pending. Review it in MC Approvals & Replacement.' : 'Click to edit this shift assignment') ?>">
                                            <strong><?= $escapeSchedule($assignment['staff_name']) ?></strong>
                                            <span class="shift-assignment-role"><?= $escapeSchedule($assignment['position'] ?: 'Staff member') ?></span>
                                            <span class="shift-assignment-zone"><?= $escapeSchedule($assignment['duty_zone'] ?: 'General Duty') ?></span>
                                        </button>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="timetable-footer">
            <p><span class="timetable-info-chip"><i class="fa-solid fa-circle-info"></i> Click a shift card to edit it; past dates and pending leave shifts are locked</span></p>
            <div class="timetable-legend">
                <span><i class="legend-dot legend-morning"></i> Morning (08:00 – 16:00)</span>
                <span><i class="legend-dot legend-afternoon"></i> Afternoon (14:00 – 22:00)</span>
                <span><i class="legend-dot legend-night"></i> Night (22:00 – 06:00)</span>
                <span><i class="legend-dot legend-pending-leave"></i> Pending Leave</span>
            </div>
            <button type="button" class="timetable-export-button" onclick="exportTimetableCsv()"><i class="fa-solid fa-download"></i> Export Schedule</button>
        </div>
    </section>
</main>

<div class="timetable-modal-backdrop" id="shiftModal" hidden onclick="if (event.target === this) closeShiftDialog()">
    <section class="timetable-modal" role="dialog" aria-modal="true" aria-labelledby="shiftModalTitle">
        <header class="timetable-modal-header">
            <h2 id="shiftModalTitle"><i class="fa-solid fa-calendar-plus"></i> Schedule Staff Working Shift</h2>
            <button type="button" class="timetable-modal-close" aria-label="Close" onclick="closeShiftDialog()">&times;</button>
        </header>
        <?php if (!$staffMembers): ?>
            <div class="timetable-modal-body"><p class="timetable-empty-message">There are no active staff accounts to assign. Add a staff member first.</p></div>
        <?php else: ?>
            <form method="POST" action="/Mini_Project/Homestay/public/admin_timetable.php" class="timetable-modal-form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $escapeSchedule($timetableCsrf) ?>">
                <input type="hidden" name="week" value="<?= $escapeSchedule($weekStart) ?>">
                <input type="hidden" name="schedule_id" id="shift_schedule_id" value="">
                <input type="hidden" name="old_staff_id" id="shift_old_staff_id" value="">
                <label for="shift_date">Day / Date <span class="timetable-required" aria-hidden="true">*</span></label>
                <input type="date" id="shift_date" name="shift_date" min="<?= date('Y-m-d') ?>" value="<?= $escapeSchedule($defaultShiftDate) ?>" required>

                <label for="shift_timing">Shift Timing <span class="timetable-required" aria-hidden="true">*</span></label>
                <select id="shift_timing" name="shift_timing" required>
                    <option value="08:00|16:00">Morning Shift (08:00 – 16:00)</option>
                    <option value="14:00|22:00">Afternoon Shift (14:00 – 22:00)</option>
                    <option value="22:00|06:00">Night Shift (22:00 – 06:00 next day)</option>
                </select>

                <label for="shift_staff_id">Assign Staff Member <span class="timetable-required" aria-hidden="true">*</span></label>
                <select id="shift_staff_id" name="staff_id" required>
                    <?php foreach ($staffMembers as $member): ?>
                        <option value="<?= $escapeSchedule($member['staff_id']) ?>"><?= $escapeSchedule($member['name']) ?><?= !empty($member['position']) ? ' (' . $escapeSchedule($member['position']) . ')' : '' ?></option>
                    <?php endforeach; ?>
                </select>

                <label for="shift_duty_zone">Assigned Duty / Patrol Zone <span class="timetable-required" aria-hidden="true">*</span></label>
                <input type="text" id="shift_duty_zone" name="duty_zone" maxlength="100" placeholder="e.g. Block A &amp; B Facility Inspection" required>

                <footer class="timetable-modal-actions">
                    <button type="button" class="timetable-cancel-button" onclick="closeShiftDialog()">Cancel</button>
                    <button type="submit" class="timetable-primary-button" id="shiftSubmitButton" name="action" value="save"><i class="fa-solid fa-floppy-disk"></i> Save Shift</button>
                    <button type="button" class="timetable-delete-button" id="shiftDeleteButton" hidden aria-label="Delete shift" title="Delete shift" onclick="openDeleteShiftConfirm()"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                    <button type="submit" id="shiftDeleteSubmitButton" name="action" value="delete" formnovalidate hidden></button>
                </footer>
            </form>
        <?php endif; ?>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
const timetableFeedback = <?= json_encode([
    'flash' => $flash ? [
        'type' => ($flash['type'] ?? '') === 'error' ? 'error' : 'success',
        'message' => (string)($flash['message'] ?? '')
    ] : null,
    'schemaError' => $timetableSchemaError
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const timetableAssignments = <?= json_encode($assignments, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

async function showTimetableFeedback() {
    const messages = [];
    if (timetableFeedback.flash) {
        messages.push({
            icon: timetableFeedback.flash.type,
            title: timetableFeedback.flash.type === 'error' ? 'Schedule Error' : 'Schedule Updated',
            text: timetableFeedback.flash.message
        });
    }
    if (timetableFeedback.schemaError) {
        messages.push({
            icon: 'error',
            title: 'Schedule Unavailable',
            text: timetableFeedback.schemaError
        });
    }
    for (const message of messages) {
        await Swal.fire({
            ...message,
            confirmButtonText: 'OK',
            confirmButtonColor: '#2563eb'
        });
    }
}
showTimetableFeedback();

function openShiftDialog(card = null) {
    const modal = document.getElementById('shiftModal');
    const scheduleId = document.getElementById('shift_schedule_id');
    const oldStaffId = document.getElementById('shift_old_staff_id');
    const title = document.getElementById('shiftModalTitle');
    const button = document.getElementById('shiftSubmitButton');
    const deleteButton = document.getElementById('shiftDeleteButton');
    const form = modal.querySelector('form');
    if (!form) return;
    if (card) {
        deleteButton.hidden = false;
        scheduleId.value = card.dataset.scheduleId || '';
        oldStaffId.value = card.dataset.staffId || '';
        document.getElementById('shift_date').value = card.dataset.date || '';
        document.getElementById('shift_staff_id').value = card.dataset.staffId || '';
        document.getElementById('shift_duty_zone').value = card.dataset.dutyZone || '';
        const shiftSelect = document.getElementById('shift_timing');
        const shiftKey = `${card.dataset.startTime}|${card.dataset.endTime}`;
        if (!Array.from(shiftSelect.options).some(option => option.value === shiftKey)) {
            const legacyOption = new Option(`Existing shift (${card.dataset.startTime} – ${card.dataset.endTime})`, shiftKey, false, false);
            shiftSelect.add(legacyOption, 0);
        }
        shiftSelect.value = shiftKey;
        title.innerHTML = '<i class="fa-solid fa-calendar-plus"></i> Edit Staff Shift Assignment';
        button.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Update Timetable';
    } else {
        deleteButton.hidden = true;
        form.reset();
        scheduleId.value = '';
        oldStaffId.value = '';
        document.getElementById('shift_date').value = '<?= $escapeSchedule($defaultShiftDate) ?>';
        document.getElementById('shift_timing').value = '08:00|16:00';
        title.innerHTML = '<i class="fa-solid fa-calendar-plus"></i> Schedule Staff Working Shift';
        button.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Add Shift';
    }
    modal.hidden = false;
    document.body.classList.add('timetable-modal-open');
}
function closeShiftDialog() {
    document.getElementById('shiftModal').hidden = true;
    document.body.classList.remove('timetable-modal-open');
}
async function openDeleteShiftConfirm() {
    const form = document.querySelector('#shiftModal form');
    const submitButton = document.getElementById('shiftDeleteSubmitButton');
    if (!form || !submitButton) return;

    const selectedStaff = document.getElementById('shift_staff_id').selectedOptions[0];
    const result = await Swal.fire({
        icon: 'warning',
        title: 'Delete shift assignment?',
        text: `Remove ${selectedStaff?.textContent || 'this staff member'} from this shift? This action cannot be undone.`,
        showCancelButton: true,
        confirmButtonText: 'Delete Shift',
        cancelButtonText: 'Keep Shift',
        confirmButtonColor: '#e11d48',
        focusCancel: true,
        reverseButtons: true
    });

    if (result.isConfirmed) form.requestSubmit(submitButton);
}
const shiftForm = document.querySelector('#shiftModal form');
if (shiftForm) {
    shiftForm.addEventListener('submit', event => {
        if (event.submitter?.value === 'delete' || shiftForm.checkValidity()) return;

        event.preventDefault();
        const invalidField = shiftForm.querySelector(':invalid');
        Swal.fire({
            icon: 'error',
            title: 'Check the schedule details',
            text: invalidField?.validationMessage || 'Please complete all required fields.',
            confirmButtonText: 'OK',
            confirmButtonColor: '#2563eb'
        }).then(() => invalidField?.focus());
    });
}
document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    if (window.Swal && Swal.isVisible()) return;
    closeShiftDialog();
});
function exportTimetableCsv() {
    const rows = [['Date', 'Shift Start', 'Shift End', 'Staff', 'Position', 'Duty Zone']];
    timetableAssignments.forEach(item => rows.push([item.date, item.start_time, item.end_time, item.staff_name, item.position || '', item.duty_zone || '']));
    const csv = rows.map(row => row.map(value => `"${String(value ?? '').replace(/"/g, '""')}"`).join(',')).join('\r\n');
    const link = document.createElement('a');
    link.href = URL.createObjectURL(new Blob([csv], {type: 'text/csv;charset=utf-8'}));
    link.download = 'staff-timetable-<?= $escapeSchedule($weekStart) ?>.csv';
    link.click();
    URL.revokeObjectURL(link.href);
}
</script>

<?php include(__DIR__ . '/layouts/footer.php'); ?>
