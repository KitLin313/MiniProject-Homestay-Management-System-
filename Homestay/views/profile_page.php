<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once(__DIR__ . "/../config/db/database.php");
require_once(__DIR__ . "/../app/helper/SchemaHelper.php");

$userId = SchemaHelper::normalizeUserId($_SESSION['user_id'] ?? 'U004', 'U004');
$role = strtolower(trim((string)($_SESSION['role'] ?? 'customer')));

// Fetch user row
$stmtUser = $conn->prepare("SELECT user_id, role, name, email, phone_num, must_change_password FROM users WHERE user_id = ? LIMIT 1");
$stmtUser->bind_param("s", $userId);
$stmtUser->execute();
$userRow = $stmtUser->get_result()->fetch_assoc();
$stmtUser->close();

$userName = $userRow['name'] ?? ($_SESSION['name'] ?? 'Guest');
$userEmail = $userRow['email'] ?? ($_SESSION['email'] ?? '');
$userPhone = $userRow['phone_num'] ?? '';
$mustChangePassword = !empty($userRow['must_change_password']);
$setupStatus = SchemaHelper::evaluateReservationSetup($userPhone, $mustChangePassword);
$setupRedirectNotice = $_SESSION['profile_setup_notice'] ?? null;
unset($_SESSION['profile_setup_notice']);

// Initials for avatar
$nameParts = array_values(array_filter(explode(" ", trim($userName))));
if (count($nameParts) >= 2) {
    $avatarInitials = strtoupper(substr($nameParts[0], 0, 1) . substr($nameParts[1], 0, 1));
} elseif (count($nameParts) === 1) {
    $avatarInitials = strtoupper(substr($nameParts[0], 0, 2));
} else {
    $avatarInitials = 'GU';
}

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.0/build/css/intlTelInput.css">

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
            Manage your contact details, authentication credentials, and security settings.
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
            <?php if (!$setupStatus['ready']): ?>
            <div class="profile_card" id="profile_setup_checklist" style="background: linear-gradient(135deg, #fffbeb 0%, #fef9c3 100%); border: 1.5px solid #f59e0b;">
                <div class="profile_card_header" style="margin-bottom: 8px;">
                    <h2 class="profile_card_title" style="color: #92400e;">
                        <i class="fas fa-shield-halved" style="color: #d97706;"></i>
                        <span id="setup_checklist_heading">Complete Account Setup Before Booking</span>
                    </h2>
                    <span class="profile_card_tag" id="setup_checklist_tag" style="background: #f59e0b; color: #0f172a;">Action Required</span>
                </div>
                <p id="setup_checklist_desc" style="margin: 0 0 14px; font-size: 0.88rem; color: #78350f; line-height: 1.5;">
                    Before making a homestay reservation, please complete both required updates below:
                </p>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(230px, 1fr)); gap: 10px; margin-bottom: 12px;">
                    <div id="setup_step_phone" style="background: #ffffff; border: 1px solid <?= $setupStatus['missing_phone'] ? '#fcd34d' : '#86efac' ?>; border-radius: 10px; padding: 10px 12px; display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                        <div style="font-size: 0.84rem; font-weight: 700; color: #0f172a;">
                            <i class="fas fa-phone" style="color: #2563eb; margin-right: 6px;"></i>1. Contact Phone Number
                        </div>
                        <span id="setup_step_phone_badge" style="font-size: 0.72rem; font-weight: 800; padding: 3px 9px; border-radius: 9999px; <?= $setupStatus['missing_phone'] ? 'background: #fef3c7; color: #92400e;' : 'background: #dcfce7; color: #166534;' ?>">
                            <?= $setupStatus['missing_phone'] ? 'Required' : 'Completed' ?>
                        </span>
                    </div>
                    <div id="setup_step_pw" style="background: #ffffff; border: 1px solid <?= $setupStatus['must_change_password'] ? '#fcd34d' : '#86efac' ?>; border-radius: 10px; padding: 10px 12px; display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                        <div style="font-size: 0.84rem; font-weight: 700; color: #0f172a;">
                            <i class="fas fa-key" style="color: #d97706; margin-right: 6px;"></i>2. Change Temp Password
                        </div>
                        <span id="setup_step_pw_badge" style="font-size: 0.72rem; font-weight: 800; padding: 3px 9px; border-radius: 9999px; <?= $setupStatus['must_change_password'] ? 'background: #fef3c7; color: #92400e;' : 'background: #dcfce7; color: #166534;' ?>">
                            <?= $setupStatus['must_change_password'] ? 'Required' : 'Completed' ?>
                        </span>
                    </div>
                </div>
                <?php if ($setupStatus['must_change_password']): ?>
                <div id="setup_resend_row" style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; font-size: 0.82rem; color: #78350f;">
                    <span>Check <strong class="js_temp_pw_email"><?= htmlspecialchars($userEmail) ?></strong> for your temporary password and enter it in <em>Current Password</em> below.</span>
                    <button type="button" id="btn_resend_temp_pw" class="btn_profile_secondary" style="padding: 6px 12px; font-size: 0.78rem;" onclick="resendTempPasswordEmail(this)">
                        <i class="fas fa-envelope"></i> Resend Temp Password
                    </button>
                </div>
                <?php endif; ?>
                <div id="setup_complete_actions" style="display: none; margin-top: 10px;">
                    <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn_profile_primary" style="display: inline-flex; text-decoration: none;">
                        <i class="fas fa-bed"></i> Browse Suites &amp; Book Now
                    </a>
                </div>
            </div>
            <?php endif; ?>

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
                                maxlength="30"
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
                                maxlength="50"
                                oninput="handleProfileEmailChange()"
                                onchange="handleProfileEmailChange()"
                                required
                            >
                            <small class="profile_field_hint">Confirmation receipts and notices are sent here. Changing email requires your current password.</small>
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
                                autocomplete="tel"
                                required
                            >
                            <small id="prof_phone_hint" class="profile_field_hint">Select country code &amp; enter a valid number for check-in coordination.</small>
                        </div>

                        <div class="profile_field_group profile_email_pw_group" id="prof_email_password_group" style="display: none;">
                            <label for="prof_email_pw" class="profile_field_label">
                                Current Password to Change Email <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <div class="profile_password_wrap">
                                <input
                                    type="password"
                                    id="prof_email_pw"
                                    class="profile_input"
                                    placeholder="Enter current password"
                                    autocomplete="current-password"
                                    disabled
                                >
                                <button type="button" class="profile_toggle_pw" onclick="toggleProfilePasswordVisibility('prof_email_pw', this)" aria-label="Show current password">
                                    <i class="far fa-eye"></i>
                                </button>
                            </div>
                            <small class="profile_field_hint">Required for security verification when updating your email address.</small>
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
                    Ensure your password is 12&ndash;20 characters and includes uppercase, lowercase, numbers, and symbols.
                </p>

                <div id="profile_password_feedback" class="profile_feedback" role="status"></div>

                <?php if ($setupStatus['must_change_password']): ?>
                <div id="temp_pw_hint_banner" style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 10px 12px; font-size: 0.82rem; color: #1e40af; margin-bottom: 14px;">
                    <i class="fas fa-envelope-open-text" style="margin-right: 6px;"></i>
                    Enter the temporary password sent to <strong class="js_temp_pw_email"><?= htmlspecialchars($userEmail) ?></strong> as your <strong>Current Password</strong> below to activate your personal password.
                </div>
                <?php endif; ?>

                <form id="profile_password_form" onsubmit="submitPasswordUpdate(event)" novalidate>
                    <div class="profile_field_group">
                        <label for="prof_curr_pw" class="profile_field_label">
                            Current Password <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <div class="profile_password_wrap">
                            <input
                                type="password"
                                id="prof_curr_pw"
                                class="profile_input"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="profile_toggle_pw" onclick="toggleProfilePasswordVisibility('prof_curr_pw', this)" aria-label="Show current password">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="profile_form_grid">
                        <div class="profile_field_group">
                            <label for="prof_new_pw" class="profile_field_label">
                                New Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <div class="profile_password_wrap">
                                <input
                                    type="password"
                                    id="prof_new_pw"
                                    class="profile_input"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="profile_toggle_pw" onclick="toggleProfilePasswordVisibility('prof_new_pw', this)" aria-label="Show new password">
                                    <i class="far fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="profile_field_group">
                            <label for="prof_confirm_pw" class="profile_field_label">
                                Confirm New Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <div class="profile_password_wrap">
                                <input
                                    type="password"
                                    id="prof_confirm_pw"
                                    class="profile_input"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="profile_toggle_pw" onclick="toggleProfilePasswordVisibility('prof_confirm_pw', this)" aria-label="Show confirm new password">
                                    <i class="far fa-eye"></i>
                                </button>
                            </div>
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

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<script src="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.0/build/js/intlTelInputWithUtils.min.js"></script>
<script src="/Mini_Project/Homestay/public/assest/js/phone_input.js?v=2"></script>
<script>
let profilePhoneInput = null;
let wasBookingReadyInitially = <?= json_encode((bool)$setupStatus['ready']) ?>;
let savedProfileEmail = <?= json_encode((string)$userEmail, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const setupRedirectNotice = <?= json_encode($setupRedirectNotice, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

document.addEventListener('DOMContentLoaded', () => {
    const profPhoneEl = document.getElementById('prof_phone');
    if (profPhoneEl && window.HomestayPhoneInput) {
        profilePhoneInput = window.HomestayPhoneInput.create(profPhoneEl, {
            initialCountry: 'my',
            hintEl: document.getElementById('prof_phone_hint')
        });
    }

    handleProfileEmailChange();

    if (setupRedirectNotice && setupRedirectNotice.message && window.Swal) {
        Swal.fire({
            icon: 'warning',
            title: setupRedirectNotice.title || 'Complete Account Setup First',
            text: setupRedirectNotice.message,
            confirmButtonText: 'OK',
            confirmButtonColor: '#4f46e5'
        });
    }
});

function updateBookingSetupChecklist(bookingSetup) {
    if (!bookingSetup) return;
    const prevReady = window.CUSTOMER_SETUP_STATUS ? Boolean(window.CUSTOMER_SETUP_STATUS.ready) : wasBookingReadyInitially;
    window.CUSTOMER_SETUP_STATUS = Object.assign({}, window.CUSTOMER_SETUP_STATUS || {}, bookingSetup);

    const phoneStep = document.getElementById('setup_step_phone');
    const phoneBadge = document.getElementById('setup_step_phone_badge');
    const pwStep = document.getElementById('setup_step_pw');
    const pwBadge = document.getElementById('setup_step_pw_badge');
    const resendRow = document.getElementById('setup_resend_row');
    const tempHint = document.getElementById('temp_pw_hint_banner');

    if (phoneStep && phoneBadge) {
        const miss = Boolean(bookingSetup.missing_phone);
        phoneStep.style.borderColor = miss ? '#fcd34d' : '#86efac';
        phoneBadge.style.background = miss ? '#fef3c7' : '#dcfce7';
        phoneBadge.style.color = miss ? '#92400e' : '#166534';
        phoneBadge.textContent = miss ? 'Required' : 'Completed';
    }
    if (pwStep && pwBadge) {
        const needPw = Boolean(bookingSetup.must_change_password);
        pwStep.style.borderColor = needPw ? '#fcd34d' : '#86efac';
        pwBadge.style.background = needPw ? '#fef3c7' : '#dcfce7';
        pwBadge.style.color = needPw ? '#92400e' : '#166534';
        pwBadge.textContent = needPw ? 'Required' : 'Completed';
        if (!needPw && resendRow) resendRow.style.display = 'none';
        if (!needPw && tempHint) tempHint.style.display = 'none';
    }

    if (bookingSetup.ready) {
        const card = document.getElementById('profile_setup_checklist');
        const heading = document.getElementById('setup_checklist_heading');
        const tag = document.getElementById('setup_checklist_tag');
        const desc = document.getElementById('setup_checklist_desc');
        const completeActions = document.getElementById('setup_complete_actions');
        if (card) {
            card.style.background = 'linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%)';
            card.style.borderColor = '#22c55e';
        }
        if (heading) {
            heading.textContent = 'Account Setup Complete!';
            heading.style.color = '#166534';
        }
        if (tag) {
            tag.textContent = 'Ready to Book';
            tag.style.background = '#16a34a';
            tag.style.color = '#ffffff';
        }
        if (desc) {
            desc.textContent = 'Both your contact phone number and personal password are saved. You can now reserve suites.';
            desc.style.color = '#166534';
        }
        if (completeActions) completeActions.style.display = 'block';

        if (!prevReady && window.Swal) {
            Swal.fire({
                icon: 'success',
                title: 'Account Setup Complete!',
                text: 'Your contact phone number and personal password are saved. You can now proceed to book rooms.',
                showCancelButton: true,
                confirmButtonText: 'Browse Suites',
                cancelButtonText: 'Stay Here',
                confirmButtonColor: '#16a34a',
                cancelButtonColor: '#64748b',
                reverseButtons: true
            }).then(res => {
                if (res && res.isConfirmed) {
                    window.location.href = '/Mini_Project/Homestay/public/index.php?page=rooms';
                }
            });
        }
        wasBookingReadyInitially = true;
    }
}

function resendTempPasswordEmail(btnEl) {
    if (btnEl) btnEl.disabled = true;
    fetch('/Mini_Project/Homestay/public/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'resend_temp_password' })
    })
    .then(res => res.json())
    .then(data => {
        if (btnEl) btnEl.disabled = false;
        if (data.status === 'success') {
            if (window.Swal) {
                Swal.fire({
                    icon: 'success',
                    title: 'Temporary Password Sent',
                    text: data.message || 'Check your inbox for the temporary password.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#16a34a'
                });
            } else {
                setProfileFeedback('profile_password_feedback', true, data.message);
            }
        } else {
            if (window.Swal) {
                Swal.fire({
                    icon: 'error',
                    title: 'Unable to Send Email',
                    text: data.message || 'Failed to resend temporary password.',
                    confirmButtonText: 'OK',
                    confirmButtonColor: '#dc2626'
                });
            } else {
                setProfileFeedback('profile_password_feedback', false, data.message || 'Failed to resend temporary password.');
            }
        }
    })
    .catch(() => {
        if (btnEl) btnEl.disabled = false;
        setProfileFeedback('profile_password_feedback', false, 'Server error while sending temporary password email.');
    });
}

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

function isProfileEmailChanged() {
    const emailInput = document.getElementById('prof_email');
    const currentEmail = (emailInput?.value || '').trim().toLowerCase();
    const savedEmail = (savedProfileEmail || '').trim().toLowerCase();
    return currentEmail !== '' && currentEmail !== savedEmail;
}

function handleProfileEmailChange() {
    const group = document.getElementById('prof_email_password_group');
    const pwInput = document.getElementById('prof_email_pw');
    const toggleBtn = group ? group.querySelector('.profile_toggle_pw') : null;
    if (!group || !pwInput) return;

    const changed = isProfileEmailChanged();
    group.style.display = changed ? 'block' : 'none';
    pwInput.disabled = !changed;

    if (!changed) {
        pwInput.value = '';
        pwInput.type = 'password';
        if (toggleBtn) {
            const icon = toggleBtn.querySelector('i');
            if (icon) icon.className = 'far fa-eye';
            toggleBtn.setAttribute('aria-label', 'Show current password');
        }
    }
}

function submitProfileUpdate(event) {
    event.preventDefault();
    handleProfileEmailChange();

    const name = (document.getElementById('prof_name')?.value || '').trim();
    const email = (document.getElementById('prof_email')?.value || '').trim();
    const rawPhone = (document.getElementById('prof_phone')?.value || '').trim();
    const emailChanged = isProfileEmailChanged();
    const emailPwEl = document.getElementById('prof_email_pw');
    const currentPassword = emailPwEl ? emailPwEl.value : '';
    const btn = document.getElementById('btn_save_profile');

    if (!name || !email || !rawPhone) {
        setProfileFeedback('profile_details_feedback', false, 'Name, Email Address, and Contact Phone Number are mandatory.');
        return;
    }

    const phoneCheck = profilePhoneInput
        ? profilePhoneInput.validate()
        : { valid: false, message: 'Please enter a valid phone number with country code.' };
    if (!phoneCheck.valid) {
        setProfileFeedback('profile_details_feedback', false, phoneCheck.message);
        document.getElementById('prof_phone')?.focus();
        return;
    }

    if (emailChanged && currentPassword === '') {
        setProfileFeedback('profile_details_feedback', false, 'Please enter your current password to confirm your new email address.');
        emailPwEl?.focus();
        return;
    }

    if (btn) btn.disabled = true;

    const payload = {
        action: 'update_profile',
        name: name,
        email: email,
        phone_num: phoneCheck.formatted,
        phone_country: phoneCheck.country,
        phone_dial_code: phoneCheck.dialCode
    };
    if (emailChanged) {
        payload.current_password = currentPassword;
    }

    fetch('/Mini_Project/Homestay/public/api/auth.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
    })
    .then(res => res.json())
    .then(data => {
        if (btn) btn.disabled = false;
        if (data.status === 'success') {
            setProfileFeedback('profile_details_feedback', true, data.message || 'Profile details updated.');
            savedProfileEmail = (data.user && data.user.email) ? data.user.email : email;
            const profEmailEl = document.getElementById('prof_email');
            if (profEmailEl) profEmailEl.value = savedProfileEmail;
            handleProfileEmailChange();
            if (profilePhoneInput && data.user && data.user.phone_num) {
                profilePhoneInput.setNumber(data.user.phone_num);
            }
            const sidebarName = document.getElementById('profile_sidebar_name');
            const sidebarEmail = document.getElementById('profile_sidebar_email');
            const avatarCircle = document.getElementById('profile_avatar_circle');
            const initials = computeInitials(name);
            if (sidebarName) sidebarName.textContent = name;
            if (sidebarEmail) sidebarEmail.textContent = savedProfileEmail;
            if (avatarCircle) avatarCircle.textContent = initials;
            document.querySelectorAll('.js_temp_pw_email').forEach(el => { el.textContent = savedProfileEmail; });
            document.querySelectorAll('.header .profile_name').forEach(el => { el.textContent = name; });
            document.querySelectorAll('.header .profile_avatar').forEach(el => { el.textContent = initials; });
            if (data.booking_setup) {
                updateBookingSetupChecklist(data.booking_setup);
            }
        } else {
            setProfileFeedback('profile_details_feedback', false, data.message || 'Could not update profile.');
            if (data.require_password && emailPwEl) {
                handleProfileEmailChange();
                emailPwEl.focus();
                emailPwEl.select();
            }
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
    if (newPassword.length < 12 || newPassword.length > 20 || !/[A-Z]/.test(newPassword) || !/[a-z]/.test(newPassword) || !/[0-9]/.test(newPassword) || !/[^A-Za-z0-9]/.test(newPassword)) {
        setProfileFeedback('profile_password_feedback', false, 'New password must be 12-20 characters including uppercase, lowercase, numbers, and symbols.');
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
            const pwForm = document.getElementById('profile_password_form');
            if (pwForm) {
                pwForm.reset();
                pwForm.querySelectorAll('.profile_password_wrap input').forEach(inp => { inp.type = 'password'; });
                pwForm.querySelectorAll('.profile_toggle_pw i').forEach(icon => { icon.className = 'far fa-eye'; });
            }
            if (data.booking_setup) {
                updateBookingSetupChecklist(data.booking_setup);
            }
        } else {
            setProfileFeedback('profile_password_feedback', false, data.message || 'Could not update password.');
        }
    })
    .catch(() => {
        if (btn) btn.disabled = false;
        setProfileFeedback('profile_password_feedback', false, 'Server connection error while updating password.');
    });
}

function toggleProfilePasswordVisibility(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    if (btn) {
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = isPassword ? 'far fa-eye-slash' : 'far fa-eye';
        }
        btn.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    }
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
