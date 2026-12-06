<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/repository/ReservationRepository.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");

$userId = SchemaHelper::normalizeUserId($_SESSION['user_id'] ?? 'U004', 'U004');
$role = strtolower(trim((string)($_SESSION['role'] ?? 'customer')));

// Fetch user row
$stmtUser = $conn->prepare("SELECT user_id, role, name, email, phone_num, created_at FROM users WHERE user_id = ? LIMIT 1");
$stmtUser->bind_param("s", $userId);
$stmtUser->execute();
$userRow = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

$userName = $userRow['name'] ?? ($_SESSION['name'] ?? 'Guest');
$userEmail = $userRow['email'] ?? ($_SESSION['email'] ?? '');
$userPhone = $userRow['phone_num'] ?? '';
$memberSinceRaw = $userRow['created_at'] ?? date('Y-m-d');
$memberSinceLabel = date('d M Y', strtotime($memberSinceRaw));

// Initials for avatar
$nameParts = array_values(array_filter(explode(" ", trim($userName))));
if (count($nameParts) >= 2) {
    $avatarInitials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));
} elseif (count($nameParts) === 1) {
    $avatarInitials = strtoupper(substr($nameParts[0], 0, 2));
} else {
    $avatarInitials = 'GU';
}

// Fetch customer & latest reservation/payment info
$repo = new ReservationRepository($conn);
$custId = $repo->getCustIdByUserId($userId);

$icPassport = '';
$stmtCust = $conn->prepare("SELECT ic_passport FROM customer WHERE cust_id = ? LIMIT 1");
if ($stmtCust) {
    $stmtCust->bind_param("s", $custId);
    $stmtCust->execute();
    $custRow = $stmtCust->get_result()->fetch_assoc();
    $stmtCust->close();
    $icPassport = trim((string)($custRow['ic_passport'] ?? ''));
}

$allReservations = $repo->getReservationsByCustomer($custId);
$latestReservation = null;
foreach ($allReservations as $resItem) {
    if (strtoupper(trim((string)($resItem['reservation_status'] ?? 'CONFIRM'))) !== 'CANCEL') {
        $latestReservation = $resItem;
        break;
    }
}
if ($latestReservation === null && !empty($allReservations)) {
    $latestReservation = $allReservations[0];
}

$assignedUnitText = 'No active suite';
$bookingRefText = null;
if ($latestReservation) {
    $bookingRefText = $latestReservation['booking_reference'] ?? null;
    if (!empty($latestReservation['rooms'])) {
        $firstRoom = $latestReservation['rooms'][0];
        $roomName = trim((string)($firstRoom['room_name'] ?? 'Suite'));
        $roomType = trim((string)($firstRoom['room_type'] ?? ''));
        $assignedUnitText = $roomType !== '' ? "{$roomName} ({$roomType})" : $roomName;
        if (count($latestReservation['rooms']) > 1) {
            $assignedUnitText .= ' +' . (count($latestReservation['rooms']) - 1) . ' more';
        }
    }
}

$paymentHistory = $repo->getPaymentHistoryByCustomer($custId);
$latestPaymentStatus = !empty($paymentHistory) ? strtoupper(trim((string)($paymentHistory[0]['status'] ?? ''))) : '';
if ($latestPaymentStatus === 'PAID') {
    $paymentBadgeClass = 'is_paid';
    $paymentBadgeText = 'Cleared & Confirmed';
} elseif ($latestPaymentStatus === 'IN PROGRESS') {
    $paymentBadgeClass = 'is_pending';
    $paymentBadgeText = 'In Progress';
} elseif ($latestPaymentStatus === 'VOID') {
    $paymentBadgeClass = 'is_void';
    $paymentBadgeText = 'Voided';
} else {
    $paymentBadgeClass = 'is_none';
    $paymentBadgeText = 'No Payments Yet';
}

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>

<div class="profile_header_banner">
    <div class="profile_header_inner">
        <div class="profile_breadcrumb">
            <a href="/Mini_Project/Homestay/public/index.php?page=home">Home</a>
            <span>/</span>
            <a href="/Mini_Project/Homestay/public/resident.php">Resident Portal</a>
            <span>/</span>
            <span>Account Profile</span>
        </div>
        <h1 class="profile_page_title">Customer Profile &amp; Security</h1>
        <p class="profile_page_subtitle">
            Manage your personal identification, contact details, authentication credentials, and security settings.
        </p>
    </div>
</div>

<main class="profile_main_container">
    <div class="profile_layout_grid">
        <!-- ===============================================================
             LEFT SIDEBAR: Profile Summary + Resident Services
             =============================================================== -->
        <aside>
            <div class="profile_card profile_summary_card">
                <div class="profile_hero_avatar" id="profile_avatar_circle"><?= htmlspecialchars($avatarInitials) ?></div>
                <h2 class="profile_summary_name" id="profile_sidebar_name"><?= htmlspecialchars($userName) ?></h2>
                <p class="profile_summary_email" id="profile_sidebar_email"><?= htmlspecialchars($userEmail) ?></p>

                <span class="profile_verified_badge">
                    <i class="fas fa-user-check"></i>
                    Verified Vacation Guest &amp; Passenger
                </span>

                <div class="profile_meta_list">
                    <div class="profile_meta_row">
                        <span class="profile_meta_label">Assigned Unit:</span>
                        <span class="profile_meta_val"><?= htmlspecialchars($assignedUnitText) ?></span>
                    </div>
                    <div class="profile_meta_row">
                        <span class="profile_meta_label">Booking Reference:</span>
                        <?php if ($bookingRefText): ?>
                            <a href="/Mini_Project/Homestay/public/resident.php" class="profile_meta_link">
                                <?= htmlspecialchars($bookingRefText) ?>
                            </a>
                        <?php else: ?>
                            <span class="profile_meta_val" style="color: #64748b;">None</span>
                        <?php endif; ?>
                    </div>
                    <div class="profile_meta_row">
                        <span class="profile_meta_label">Payment Status:</span>
                        <span class="profile_payment_pill <?= $paymentBadgeClass ?>"><?= htmlspecialchars($paymentBadgeText) ?></span>
                    </div>
                    <div class="profile_meta_row">
                        <span class="profile_meta_label">Member Since:</span>
                        <span class="profile_meta_val"><?= htmlspecialchars($memberSinceLabel) ?></span>
                    </div>
                </div>
            </div>

            <div class="profile_card">
                <h3 class="profile_services_title">Resident Services</h3>
                <a href="/Mini_Project/Homestay/public/resident.php" class="profile_service_link">
                    <i class="fas fa-calendar-check" style="color: #2563eb;"></i>
                    <span>View My Bookings</span>
                </a>
                <a href="/Mini_Project/Homestay/public/resident.php#ticketsList" class="profile_service_link">
                    <i class="fas fa-screwdriver-wrench" style="color: #f59e0b;"></i>
                    <span>Report Maintenance Defect</span>
                </a>
            </div>
        </aside>

        <!-- ===============================================================
             RIGHT COLUMN: Personal Details, Update Password, Delete Account
             =============================================================== -->
        <section>
            <!-- Card 1: Personal Details -->
            <div class="profile_card">
                <div class="profile_card_header">
                    <h2 class="profile_card_title">
                        <i class="fas fa-user-pen" style="color: #2563eb;"></i>
                        <span>Personal Details</span>
                    </h2>
                    <span class="profile_card_tag">General Information</span>
                </div>
                <p class="profile_card_desc">
                    Update your profile username, official name, and primary correspondence email address.
                </p>

                <div id="profile_details_feedback" class="profile_feedback" role="status"></div>

                <form id="profile_details_form" onsubmit="submitProfileUpdate(event)" novalidate>
                    <div class="profile_form_grid">
                        <div class="profile_field_group">
                            <label for="prof_name" class="profile_field_label">
                                Username / Full Legal Name <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="text"
                                id="prof_name"
                                class="profile_input"
                                value="<?= htmlspecialchars($userName) ?>"
                                placeholder="Alex Tan Wei Sheng"
                                required
                            >
                            <small class="profile_field_hint">Used for booking records and room keycard registry.</small>
                        </div>

                        <div class="profile_field_group">
                            <label for="prof_email" class="profile_field_label">
                                Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="email"
                                id="prof_email"
                                class="profile_input"
                                value="<?= htmlspecialchars($userEmail) ?>"
                                placeholder="resident@goldenhomestay.com"
                                required
                            >
                            <small class="profile_field_hint">Confirmation receipts and notices are sent here.</small>
                        </div>

                        <div class="profile_field_group">
                            <label for="prof_phone" class="profile_field_label">
                                Contact Phone Number <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="tel"
                                id="prof_phone"
                                class="profile_input"
                                value="<?= htmlspecialchars($userPhone) ?>"
                                placeholder="+60 12-987 6543"
                                required
                            >
                        </div>

                        <div class="profile_field_group">
                            <label for="prof_ic_passport" class="profile_field_label">
                                IC / Passport Number
                            </label>
                            <input
                                type="text"
                                id="prof_ic_passport"
                                class="profile_input"
                                value="<?= htmlspecialchars($icPassport) ?>"
                                placeholder="950412-10-5831 / PASSPORT A882910"
                            >
                        </div>
                    </div>

                    <div class="profile_card_actions_right">
                        <button type="submit" id="btn_save_profile" class="btn_profile_primary">
                            <i class="fas fa-floppy-disk"></i>
                            <span>Save Changes to Profile</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Card 2: Update Password -->
            <div class="profile_card">
                <div class="profile_card_header">
                    <h2 class="profile_card_title">
                        <i class="fas fa-key" style="color: #f59e0b;"></i>
                        <span>Update Password</span>
                    </h2>
                    <span class="profile_card_tag">Security</span>
                </div>
                <p class="profile_card_desc">
                    Ensure your password contains at least 8 characters including numbers and symbols.
                </p>

                <div id="profile_password_feedback" class="profile_feedback" role="status"></div>

                <form id="profile_password_form" onsubmit="submitPasswordUpdate(event)" novalidate>
                    <div class="profile_field_group">
                        <label for="prof_curr_pw" class="profile_field_label">
                            Current Password <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="password"
                            id="prof_curr_pw"
                            class="profile_input"
                            placeholder="••••••••"
                            autocomplete="current-password"
                            required
                        >
                    </div>

                    <div class="profile_form_grid">
                        <div class="profile_field_group">
                            <label for="prof_new_pw" class="profile_field_label">
                                New Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="password"
                                id="prof_new_pw"
                                class="profile_input"
                                placeholder="••••••••"
                                autocomplete="new-password"
                                required
                            >
                        </div>

                        <div class="profile_field_group">
                            <label for="prof_confirm_pw" class="profile_field_label">
                                Confirm New Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <input
                                type="password"
                                id="prof_confirm_pw"
                                class="profile_input"
                                placeholder="••••••••"
                                autocomplete="new-password"
                                required
                            >
                        </div>
                    </div>

                    <div class="profile_security_footer">
                        <span class="profile_bcrypt_note">
                            <i class="fas fa-shield-halved" style="color: #16a34a;"></i>
                            Password hashed securely via bcrypt.
                        </span>
                        <button type="submit" id="btn_update_password" class="btn_profile_secondary">
                            <i class="fas fa-lock"></i>
                            <span>Update Password</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- Card 3: Delete Account -->
            <div class="profile_card profile_danger_card">
                <div>
                    <h2 class="profile_danger_title">
                        <i class="fas fa-triangle-exclamation"></i>
                        <span>Delete Account</span>
                    </h2>
                    <p class="profile_danger_desc">
                        Permanently close your account, purge active sessions, and remove data.
                    </p>
                </div>
                <button type="button" class="btn_profile_danger" onclick="openDeleteAccountModal()">
                    Delete Account
                </button>
            </div>
        </section>
    </div>
</main>

<!-- Delete Account Confirmation Modal -->
<div class="room_modal_overlay" id="delete_account_modal" onclick="closeDeleteModalOnBackdrop(event)">
    <div class="room_modal_card" style="max-width: 440px; width: 95%;">
        <div class="modal_header" style="background: #dc2626;">
            <h4 style="margin: 0; color: #ffffff; font-size: 1.05rem; font-weight: 800;">
                <i class="fas fa-triangle-exclamation"></i> Confirm Account Deletion
            </h4>
            <button type="button" class="modal_close_btn" onclick="closeDeleteAccountModal()" style="color: #fee2e2;">&times;</button>
        </div>
        <div class="modal_body" style="padding: 22px;">
            <p style="font-size: 0.88rem; color: #334155; margin: 0 0 12px; line-height: 1.5;">
                This action is permanent and will delete your profile, reservations, and session data. Type <strong>DELETE</strong> below to confirm.
            </p>
            <div id="delete_account_error" class="profile_feedback" style="margin-bottom: 12px;"></div>
            <div class="profile_field_group">
                <label for="delete_confirm_input" class="profile_field_label">
                    Confirmation Text <span class="required_asterisk">*</span>
                </label>
                <input type="text" id="delete_confirm_input" class="profile_input" placeholder="Type DELETE to confirm">
            </div>
            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 14px;">
                <button type="button" class="btn_profile_secondary" onclick="closeDeleteAccountModal()">Cancel</button>
                <button type="button" id="btn_confirm_delete_acct" class="btn_profile_danger" onclick="confirmDeleteAccount()">
                    <i class="fas fa-trash-can"></i> Permanently Delete
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function setProfileFeedback(elId, isSuccess, message) {
    const el = document.getElementById(elId);
    if (!el) return;
    el.className = 'profile_feedback ' + (isSuccess ? 'is_success' : 'is_error');
    el.innerHTML = `<i class="fas ${isSuccess ? 'fa-circle-check' : 'fa-circle-exclamation'}"></i><span>${escapeHtml(message)}</span>`;
}

function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function computeInitials(name) {
    const parts = (name || '').trim().split(/\s+/).filter(Boolean);
    if (parts.length >= 2) return (parts[0][0] + parts[1][0]).toUpperCase();
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return 'GU';
}

function submitProfileUpdate(event) {
    event.preventDefault();
    const name = (document.getElementById('prof_name')?.value || '').trim();
    const email = (document.getElementById('prof_email')?.value || '').trim();
    const phoneNum = (document.getElementById('prof_phone')?.value || '').trim();
    const icPassport = (document.getElementById('prof_ic_passport')?.value || '').trim();
    const btn = document.getElementById('btn_save_profile');

    if (!name || !email || !phoneNum) {
        setProfileFeedback('profile_details_feedback', false, 'Name, Email Address, and Contact Phone Number are mandatory.');
        return;
    }

    if (btn) btn.disabled = true;

    fetch('/Mini_Project/Homestay/public/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'update_profile',
            name: name,
            email: email,
            phone_num: phoneNum,
            ic_passport: icPassport
        })
    })
    .then(res => res.json())
    .then(data => {
        if (btn) btn.disabled = false;
        if (data.status === 'success') {
            setProfileFeedback('profile_details_feedback', true, data.message || 'Profile details updated.');
            const sidebarName = document.getElementById('profile_sidebar_name');
            const sidebarEmail = document.getElementById('profile_sidebar_email');
            const avatarCircle = document.getElementById('profile_avatar_circle');
            const initials = computeInitials(name);
            if (sidebarName) sidebarName.textContent = name;
            if (sidebarEmail) sidebarEmail.textContent = email;
            if (avatarCircle) avatarCircle.textContent = initials;
            document.querySelectorAll('.header .profile_name').forEach(el => { el.textContent = name; });
            document.querySelectorAll('.header .profile_avatar').forEach(el => { el.textContent = initials; });
        } else {
            setProfileFeedback('profile_details_feedback', false, data.message || 'Could not update profile.');
        }
    })
    .catch(() => {
        if (btn) btn.disabled = false;
        setProfileFeedback('profile_details_feedback', false, 'Server connection error while saving profile.');
    });
}

function submitPasswordUpdate(event) {
    event.preventDefault();
    const currentPassword = document.getElementById('prof_curr_pw')?.value || '';
    const newPassword = document.getElementById('prof_new_pw')?.value || '';
    const confirmPassword = document.getElementById('prof_confirm_pw')?.value || '';
    const btn = document.getElementById('btn_update_password');

    if (!currentPassword || !newPassword || !confirmPassword) {
        setProfileFeedback('profile_password_feedback', false, 'Please fill in all password fields.');
        return;
    }
    if (newPassword.length < 8 || !/[A-Za-z]/.test(newPassword) || !/[0-9]/.test(newPassword) || !/[^A-Za-z0-9]/.test(newPassword)) {
        setProfileFeedback('profile_password_feedback', false, 'New password must be at least 8 characters including letters, numbers, and symbols.');
        return;
    }
    if (newPassword !== confirmPassword) {
        setProfileFeedback('profile_password_feedback', false, 'New Password and Confirm New Password do not match.');
        return;
    }

    if (btn) btn.disabled = true;

    fetch('/Mini_Project/Homestay/public/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'update_password',
            current_password: currentPassword,
            new_password: newPassword,
            confirm_password: confirmPassword
        })
    })
    .then(res => res.json())
    .then(data => {
        if (btn) btn.disabled = false;
        if (data.status === 'success') {
            setProfileFeedback('profile_password_feedback', true, data.message || 'Password updated.');
            document.getElementById('profile_password_form')?.reset();
        } else {
            setProfileFeedback('profile_password_feedback', false, data.message || 'Could not update password.');
        }
    })
    .catch(() => {
        if (btn) btn.disabled = false;
        setProfileFeedback('profile_password_feedback', false, 'Server connection error while updating password.');
    });
}

function openDeleteAccountModal() {
    const err = document.getElementById('delete_account_error');
    const inp = document.getElementById('delete_confirm_input');
    if (err) { err.className = 'profile_feedback'; err.innerHTML = ''; }
    if (inp) inp.value = '';
    document.getElementById('delete_account_modal')?.classList.add('is_active');
    setTimeout(() => inp?.focus(), 60);
}

function closeDeleteAccountModal() {
    document.getElementById('delete_account_modal')?.classList.remove('is_active');
}

function closeDeleteModalOnBackdrop(event) {
    if (event.target.id === 'delete_account_modal') {
        closeDeleteAccountModal();
    }
}

function confirmDeleteAccount() {
    const confirmText = (document.getElementById('delete_confirm_input')?.value || '').trim();
    const btn = document.getElementById('btn_confirm_delete_acct');
    if (confirmText.toUpperCase() !== 'DELETE') {
        setProfileFeedback('delete_account_error', false, 'Please type DELETE to confirm account deletion.');
        return;
    }

    if (btn) btn.disabled = true;
    fetch('/Mini_Project/Homestay/public/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'delete_account', confirm_text: confirmText })
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            window.location.href = '/Mini_Project/Homestay/public/index.php';
        } else {
            if (btn) btn.disabled = false;
            setProfileFeedback('delete_account_error', false, data.message || 'Failed to delete account.');
        }
    })
    .catch(() => {
        if (btn) btn.disabled = false;
        setProfileFeedback('delete_account_error', false, 'Server error while deleting account.');
    });
}
</script>

<?php include(__DIR__ . "/layouts/footer.php"); ?>
