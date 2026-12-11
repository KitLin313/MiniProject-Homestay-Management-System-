<?php
$escapeMc = static function ($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$formatMcDate = static function ($date): string {
    $timestamp = strtotime((string)$date);
    return $timestamp ? date('d M Y', $timestamp) : (string)$date;
};
$mcAlertPayload = null;
if (!empty($flash)) {
    if (is_array($flash)) {
        $mcAlertPayload = [
            'type' => (string)($flash['type'] ?? 'info'),
            'title' => (string)($flash['title'] ?? 'MC Review'),
            'message' => (string)($flash['message'] ?? ''),
        ];
    } else {
        $mcAlertPayload = [
            'type' => 'info',
            'title' => 'MC Review',
            'message' => (string)$flash,
        ];
    }
}
include(__DIR__ . '/layouts/head.php');
include(__DIR__ . '/layouts/header.php');
?>
<main class="admin-mc-page">
    <section class="mc-heading">
        <div><p class="mc-eyebrow">ADMIN CONSOLE</p><h1><i class="fa-solid fa-notes-medical"></i> MC Approvals &amp; Replacement</h1><p>Review supporting documents and assign available staff to affected shifts.</p></div>
    </section>

    <?php if ($mcError): ?>
        <div class="mc-alert mc-alert-error" role="alert"><?= $escapeMc($mcError) ?></div>
    <?php endif; ?>

    <section class="mc-summary-grid" aria-label="Leave request summary">
        <article><span>Pending review</span><strong class="mc-pending-count"><?= $pendingCount ?></strong></article>
        <article><span>Approved</span><strong><?= $approvedCount ?></strong></article>
        <article><span>Rejected</span><strong><?= $rejectedCount ?></strong></article>
    </section>

    <section class="mc-panel">
        <div class="mc-panel-heading">
            <div><h2><i class="fa-solid fa-file-medical"></i> Medical Certificate Requests</h2><p>Approving a request reassigns all scheduled shifts that fall within the approved leave dates.</p></div>
            <span class="mc-count-badge"><?= $pendingCount ?> Pending Approval<?= $pendingCount === 1 ? '' : 's' ?></span>
        </div>

        <?php if ($mcError): ?>
            <div class="mc-empty-state">MC requests could not be loaded. Please try again later.</div>
        <?php elseif (!$mcRequests): ?>
            <div class="mc-empty-state"><i class="fa-solid fa-circle-check"></i><strong>No MC requests found.</strong></div>
        <?php else: ?>
            <form class="mc-filter-toolbar" id="mcFilterForm" role="search">
                <label class="mc-visually-hidden" for="mcSearchInput">Search MC requests</label>
                <div class="mc-search-field"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i><input type="search" id="mcSearchInput" placeholder="Search ref, staff, reason, or date..."></div>
                <label class="mc-visually-hidden" for="mcStatusFilter">Filter by review status</label>
                <select id="mcStatusFilter">
                    <option value="all">All statuses</option>
                    <option value="pending">Pending</option>
                    <option value="approved">Approved</option>
                    <option value="rejected">Rejected</option>
                </select>
                <button type="submit" class="mc-filter-button"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
                <button type="button" class="mc-reset-button" id="mcResetFilters">Reset</button>
            </form>
            <p class="mc-filter-results" id="mcFilterResults" aria-live="polite"></p>
            <div class="mc-table-wrap">
                <table class="mc-table">
                    <thead><tr><th>MC Ref</th><th>Staff Member</th><th>Leave Dates</th><th>Reason</th><th>Document</th><th>Affected Shifts</th><th>Review</th></tr></thead>
                    <tbody>
                    <?php foreach ($mcRequests as $request): ?>
                        <tr data-mc-status="<?= $escapeMc(strtolower($request['review_status'])) ?>">
                            <td data-label="MC Ref"><strong><?= $escapeMc('MC-' . $request['leave_id']) ?></strong><small>Submitted <?= $escapeMc($formatMcDate($request['submitted_date'])) ?></small></td>
                            <td data-label="Staff Member"><strong><?= $escapeMc($request['staff_name']) ?></strong><small><?= $escapeMc($request['position'] ?: 'Staff member') ?></small></td>
                            <td data-label="Leave Dates"><?= $escapeMc($formatMcDate($request['start_date'])) ?><br>to <?= $escapeMc($formatMcDate($request['end_date'])) ?></td>
                            <td class="mc-reason-cell" data-label="Reason"><?= $escapeMc($request['reason'] ?: 'No reason provided') ?></td>
                            <td data-label="Document"><?php if (!empty($request['file_support'])): ?><a class="mc-document-link" href="/Mini_Project/Homestay/public/admin_leave_document.php?leave_id=<?= rawurlencode($request['leave_id']) ?>" target="_blank" rel="noopener"><i class="fa-regular fa-file-lines"></i> View document</a><?php else: ?><span class="mc-muted">No document</span><?php endif; ?></td>
                            <td data-label="Affected Shifts">
                                <?php if ($request['review_status'] === 'PENDING'): ?>
                                    <strong><?= count($request['affected_shifts']) ?> shift<?= count($request['affected_shifts']) === 1 ? '' : 's' ?></strong>
                                    <?php foreach ($request['affected_shifts'] as $shift): ?><small><?= $escapeMc($formatMcDate($shift['date'])) ?> · <?= $escapeMc(substr($shift['start_time'], 0, 5)) ?>–<?= $escapeMc(substr($shift['end_time'], 0, 5)) ?></small><?php endforeach; ?>
                                <?php else: ?>
                                    <?php if ($request['replacements']): ?>
                                        <?php foreach ($request['replacements'] as $replacement): ?><small><?= $escapeMc($formatMcDate($replacement['date'])) ?> · <?= $escapeMc($replacement['replacement_name']) ?></small><?php endforeach; ?>
                                    <?php else: ?><span class="mc-muted">No replacement recorded</span><?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td data-label="Review">
                                <?php if ($request['review_status'] === 'PENDING'): ?>
                                    <div class="mc-actions">
                                        <button type="button" class="mc-approve-button" onclick="document.getElementById('mc-review-<?= $escapeMc($request['leave_id']) ?>').showModal()"><i class="fa-solid fa-check"></i> Approve &amp; Assign</button>
                                        <button type="button" class="mc-reject-button" aria-label="Reject MC request" title="Reject MC request"
                                            data-leave-id="<?= $escapeMc($request['leave_id']) ?>"
                                            data-staff-name="<?= $escapeMc($request['staff_name']) ?>"
                                            data-start-date="<?= $escapeMc($formatMcDate($request['start_date'])) ?>"
                                            data-end-date="<?= $escapeMc($formatMcDate($request['end_date'])) ?>"
                                            onclick="openMcRejectDialog(this)"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                <?php else: ?>
                                    <span class="mc-status mc-status-<?= strtolower($escapeMc($request['review_status'])) ?>"><?= $escapeMc(ucfirst(strtolower($request['review_status']))) ?></span>
                                    <small>Reviewed by <?= $escapeMc($request['reviewer_name'] ?: 'Administrator') ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="mc-mobile-list" aria-label="Medical certificate requests">
                <?php foreach ($mcRequests as $request): ?>
                    <?php $isPending = $request['review_status'] === 'PENDING'; ?>
                    <details class="mc-mobile-card" data-mc-status="<?= $escapeMc(strtolower($request['review_status'])) ?>">
                        <summary>
                            <span class="mc-mobile-summary-main">
                                <strong><?= $escapeMc('MC-' . $request['leave_id']) ?></strong>
                                <span class="<?= $isPending ? 'mc-mobile-pending' : 'mc-status mc-status-' . strtolower($escapeMc($request['review_status'])) ?>"><?= $isPending ? 'Pending' : $escapeMc(ucfirst(strtolower($request['review_status']))) ?></span>
                            </span>
                            <span class="mc-mobile-summary-staff"><?= $escapeMc($request['staff_name']) ?> · <?= $escapeMc($request['position'] ?: 'Staff member') ?></span>
                            <span class="mc-mobile-summary-date"><?= $escapeMc($formatMcDate($request['start_date'])) ?><?= $request['end_date'] !== $request['start_date'] ? ' – ' . $escapeMc($formatMcDate($request['end_date'])) : '' ?></span>
                        </summary>
                        <div class="mc-mobile-details">
                            <div class="mc-mobile-field"><span>Submitted</span><strong><?= $escapeMc($formatMcDate($request['submitted_date'])) ?></strong></div>
                            <div class="mc-mobile-field"><span>Reason</span><strong><?= $escapeMc($request['reason'] ?: 'No reason provided') ?></strong></div>
                            <div class="mc-mobile-field"><span>Document</span>
                                <?php if (!empty($request['file_support'])): ?><a class="mc-document-link" href="/Mini_Project/Homestay/public/admin_leave_document.php?leave_id=<?= rawurlencode($request['leave_id']) ?>" target="_blank" rel="noopener"><i class="fa-regular fa-file-lines"></i> View document</a><?php else: ?><span class="mc-muted">No document</span><?php endif; ?>
                            </div>
                            <div class="mc-mobile-field"><span><?= $isPending ? 'Affected Shifts' : 'Replacement' ?></span>
                                <?php if ($isPending): ?>
                                    <div><strong><?= count($request['affected_shifts']) ?> shift<?= count($request['affected_shifts']) === 1 ? '' : 's' ?></strong>
                                        <?php foreach ($request['affected_shifts'] as $shift): ?><small><?= $escapeMc($formatMcDate($shift['date'])) ?> · <?= $escapeMc(substr($shift['start_time'], 0, 5)) ?>–<?= $escapeMc(substr($shift['end_time'], 0, 5)) ?></small><?php endforeach; ?>
                                    </div>
                                <?php elseif ($request['replacements']): ?>
                                    <div><?php foreach ($request['replacements'] as $replacement): ?><small><?= $escapeMc($formatMcDate($replacement['date'])) ?> · <?= $escapeMc($replacement['replacement_name']) ?></small><?php endforeach; ?></div>
                                <?php else: ?><span class="mc-muted">No replacement recorded</span><?php endif; ?>
                            </div>
                            <div class="mc-mobile-field"><span>Review</span>
                                <?php if ($isPending): ?>
                                    <div class="mc-actions">
                                        <button type="button" class="mc-approve-button" onclick="document.getElementById('mc-review-<?= $escapeMc($request['leave_id']) ?>').showModal()"><i class="fa-solid fa-check"></i> Approve &amp; Assign</button>
                                        <button type="button" class="mc-reject-button" aria-label="Reject MC request" title="Reject MC request" data-leave-id="<?= $escapeMc($request['leave_id']) ?>" data-staff-name="<?= $escapeMc($request['staff_name']) ?>" data-start-date="<?= $escapeMc($formatMcDate($request['start_date'])) ?>" data-end-date="<?= $escapeMc($formatMcDate($request['end_date'])) ?>" onclick="openMcRejectDialog(this)"><i class="fa-solid fa-xmark"></i></button>
                                    </div>
                                <?php else: ?>
                                    <div><span class="mc-status mc-status-<?= strtolower($escapeMc($request['review_status'])) ?>"><?= $escapeMc(ucfirst(strtolower($request['review_status']))) ?></span><small>Reviewed by <?= $escapeMc($request['reviewer_name'] ?: 'Administrator') ?></small></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </details>
                <?php endforeach; ?>
            </div>
            <div class="mc-filter-empty" id="mcFilterEmpty" hidden>No requests match your search or status filter.</div>
        <?php endif; ?>
    </section>
</main>

<?php foreach ($mcRequests as $request): ?>
    <?php if ($request['review_status'] !== 'PENDING') continue; ?>
    <dialog class="mc-dialog" id="mc-review-<?= $escapeMc($request['leave_id']) ?>">
        <form method="POST" action="/Mini_Project/Homestay/public/admin_mc.php" class="js-mc-approve-form"
            data-leave-id="<?= $escapeMc($request['leave_id']) ?>"
            data-staff-name="<?= $escapeMc($request['staff_name']) ?>"
            data-start-date="<?= $escapeMc($formatMcDate($request['start_date'])) ?>"
            data-end-date="<?= $escapeMc($formatMcDate($request['end_date'])) ?>">
            <input type="hidden" name="csrf_token" value="<?= $escapeMc($csrfToken) ?>"><input type="hidden" name="leave_id" value="<?= $escapeMc($request['leave_id']) ?>"><input type="hidden" name="action" value="approve">
            <header><div><h2><i class="fa-solid fa-user-clock"></i> Approve MC &amp; Assign Replacement</h2><p><?= $escapeMc($request['staff_name']) ?> · <?= $escapeMc($formatMcDate($request['start_date'])) ?> to <?= $escapeMc($formatMcDate($request['end_date'])) ?></p></div><button type="button" class="mc-dialog-close" onclick="this.closest('dialog').close()" aria-label="Close">&times;</button></header>
            <div class="mc-dialog-body">
                <?php if (!$request['affected_shifts']): ?>
                    <div class="mc-no-shifts">No timetable assignments fall within these leave dates. You can approve this request without assigning shift coverage.</div>
                <?php else: ?>
                    <p class="mc-dialog-instructions">Choose an available replacement for every affected shift. The system rechecks availability before saving.</p>
                    <?php foreach ($request['affected_shifts'] as $shift): ?>
                        <label class="mc-replacement-row">
                            <span><strong><?= $escapeMc($formatMcDate($shift['date'])) ?> · <?= $escapeMc(substr($shift['start_time'], 0, 5)) ?>–<?= $escapeMc(substr($shift['end_time'], 0, 5)) ?></strong><small><?= $escapeMc($shift['duty_zone'] ?: 'General Duty') ?></small></span>
                            <select name="replacement_staff[<?= $escapeMc($shift['schedule_id']) ?>]" required>
                                <option value="">Select available staff</option>
                                <?php foreach ($shift['available_staff'] as $candidate): ?><option value="<?= $escapeMc($candidate['staff_id']) ?>"><?= $escapeMc($candidate['name']) ?><?= $candidate['position'] ? ' · ' . $escapeMc($candidate['position']) : '' ?></option><?php endforeach; ?>
                            </select>
                            <?php if (!$shift['available_staff']): ?><small class="mc-no-candidates">No replacement staff are available. Staff with overlapping shifts or pending or approved leave cannot be selected.</small><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            <footer><button type="button" class="mc-cancel-button" onclick="this.closest('dialog').close()">Cancel</button><button type="submit" class="mc-confirm-button" <?= count($request['affected_shifts']) && count(array_filter($request['affected_shifts'], static fn($shift) => !empty($shift['available_staff']))) !== count($request['affected_shifts']) ? 'disabled' : '' ?>><i class="fa-solid fa-check-double"></i> Approve MC</button></footer>
        </form>
    </dialog>
<?php endforeach; ?>

<form method="POST" action="/Mini_Project/Homestay/public/admin_mc.php" id="mc-reject-form" hidden>
    <input type="hidden" name="csrf_token" value="<?= $escapeMc($csrfToken) ?>">
    <input type="hidden" name="leave_id" id="mc-reject-leave-id" value="">
    <input type="hidden" name="action" value="reject">
</form>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script>
function showMcAlert(options) {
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

async function openMcRejectDialog(button) {
    const leaveId = button.dataset.leaveId || '';
    const staffName = button.dataset.staffName || 'Staff member';
    const startDate = button.dataset.startDate || '';
    const endDate = button.dataset.endDate || '';
    const dateRange = startDate && endDate
        ? (startDate === endDate ? startDate : `${startDate} to ${endDate}`)
        : '';
    const summary = dateRange ? `MC-${leaveId} (${staffName} • ${dateRange})` : `MC-${leaveId} (${staffName})`;

    const confirmResult = await showMcAlert({
        icon: 'warning',
        title: 'Reject MC Request?',
        text: `Reject ${summary}? The staff member’s roster will not be changed.`,
        showCancelButton: true,
        confirmButtonText: 'Yes, Reject',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        reverseButtons: true
    });

    if (!confirmResult || !confirmResult.isConfirmed) {
        return;
    }

    const form = document.getElementById('mc-reject-form');
    const leaveInput = document.getElementById('mc-reject-leave-id');
    if (form && leaveInput) {
        leaveInput.value = leaveId;
        button.disabled = true;
        form.submit();
    }
}

document.querySelectorAll('.js-mc-approve-form').forEach(form => {
    form.addEventListener('submit', async event => {
        if (form.dataset.confirmed === '1') {
            return;
        }
        event.preventDefault();
        if (typeof form.reportValidity === 'function' && !form.reportValidity()) {
            return;
        }

        const dialog = form.closest('dialog');
        const leaveId = form.dataset.leaveId || '';
        const staffName = form.dataset.staffName || 'Staff member';
        const startDate = form.dataset.startDate || '';
        const endDate = form.dataset.endDate || '';
        const dateRange = startDate && endDate
            ? (startDate === endDate ? startDate : `${startDate} to ${endDate}`)
            : '';
        const shiftCount = form.querySelectorAll('select[name^="replacement_staff"]').length;
        const summary = dateRange ? `MC-${leaveId} (${staffName} • ${dateRange})` : `MC-${leaveId} (${staffName})`;
        const shiftNote = shiftCount > 0
            ? `Approve ${summary} and assign ${shiftCount} affected shift${shiftCount === 1 ? '' : 's'} to the selected replacement${shiftCount === 1 ? '' : 's'}?`
            : `Approve ${summary}? No timetable shifts fall within these leave dates.`;

        // Close native <dialog> before opening SweetAlert so it doesn't stay above Swal in the top layer
        const wasOpen = Boolean(dialog && dialog.open);
        if (wasOpen) {
            dialog.close();
        }

        const confirmResult = await showMcAlert({
            icon: 'question',
            title: 'Approve MC Request?',
            text: shiftNote,
            showCancelButton: true,
            confirmButtonText: 'Yes, Approve MC',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#16a34a',
            cancelButtonColor: '#64748b',
            reverseButtons: true
        });

        if (!confirmResult || !confirmResult.isConfirmed) {
            if (wasOpen && dialog && !dialog.open) {
                dialog.showModal();
            }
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

const mcAlertPayload = <?= json_encode($mcAlertPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
if (mcAlertPayload && mcAlertPayload.message) {
    const alertIcon = ['success', 'info', 'warning', 'error'].includes(mcAlertPayload.type)
        ? mcAlertPayload.type
        : 'info';
    const confirmColorMap = {
        success: '#16a34a',
        info: '#4f46e5',
        warning: '#d97706',
        error: '#dc2626'
    };
    showMcAlert({
        icon: alertIcon,
        title: mcAlertPayload.title || 'MC Review',
        text: mcAlertPayload.message,
        confirmButtonText: 'OK',
        confirmButtonColor: confirmColorMap[alertIcon] || '#4f46e5'
    });
}

const mcFilterForm = document.getElementById('mcFilterForm');
if (mcFilterForm) {
    const searchInput = document.getElementById('mcSearchInput');
    const statusFilter = document.getElementById('mcStatusFilter');
    const resultLabel = document.getElementById('mcFilterResults');
    const emptyLabel = document.getElementById('mcFilterEmpty');
    const tableRows = Array.from(document.querySelectorAll('.mc-table tbody tr[data-mc-status]'));
    const mobileCards = Array.from(document.querySelectorAll('.mc-mobile-card[data-mc-status]'));

    const applyMcFilters = () => {
        const query = searchInput.value.trim().toLocaleLowerCase();
        const status = statusFilter.value;
        let matchCount = 0;
        tableRows.forEach(row => {
            const matches = (status === 'all' || row.dataset.mcStatus === status)
                && (!query || row.textContent.toLocaleLowerCase().includes(query));
            row.hidden = !matches;
            if (matches) matchCount++;
        });
        mobileCards.forEach(card => {
            const matches = (status === 'all' || card.dataset.mcStatus === status)
                && (!query || card.textContent.toLocaleLowerCase().includes(query));
            card.hidden = !matches;
            if (matches && query && matchCount === 1) {
                card.open = true;
            }
        });

        resultLabel.textContent = `Showing ${matchCount} of ${tableRows.length} request${tableRows.length === 1 ? '' : 's'}`;
        emptyLabel.hidden = matchCount > 0;
    };

    const urlParams = new URLSearchParams(window.location.search);
    const initialSearch = (urlParams.get('search') || '').trim();
    const initialStatus = (urlParams.get('status') || '').trim().toLowerCase();
    if (initialSearch) {
        searchInput.value = initialSearch;
    }
    if (['all', 'pending', 'approved', 'rejected'].includes(initialStatus)) {
        statusFilter.value = initialStatus;
    }

    mcFilterForm.addEventListener('submit', event => {
        event.preventDefault();
        applyMcFilters();
    });
    statusFilter.addEventListener('change', applyMcFilters);
    document.getElementById('mcResetFilters').addEventListener('click', () => {
        mcFilterForm.reset();
        if (window.location.search) {
            window.history.replaceState({}, '', window.location.pathname);
        }
        applyMcFilters();
        searchInput.focus();
    });
    applyMcFilters();
}
</script>

<?php include(__DIR__ . '/layouts/footer.php'); ?>
