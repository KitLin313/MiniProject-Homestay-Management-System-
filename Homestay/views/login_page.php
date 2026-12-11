<?php
require_once(__DIR__ . "/../app/helper/EnvHelper.php");

$googleClientId = trim((string)EnvHelper::get('GOOGLE_CLIENT_ID', ''));
$initialTab = (($_GET['tab'] ?? '') === 'register') ? 'register' : 'signin';
$safeRedirect = trim((string)($_GET['redirect'] ?? ''));
if ($safeRedirect !== '' && strpos($safeRedirect, '/Mini_Project/Homestay/') !== 0) {
    $safeRedirect = '';
}
$targetParam = trim((string)($_GET['target'] ?? ''));

include(__DIR__ . "/layouts/head.php");
include(__DIR__ . "/layouts/header.php");
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.0/build/css/intlTelInput.css">
<?php if ($googleClientId !== ''): ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
<?php endif; ?>

<main class="auth_page_main">
    <div class="auth_page_card">
        <div class="auth_modal_header" id="auth_page_header_bar">
            <div class="auth_header_brand">
                <span class="auth_header_icon"><img src="/Mini_Project/Homestay/public/assest/images/icon/brand_logo.png?v=1" alt="Golden Homestay" class="brand_logo_img"></span>
                <div>
                    <h4 id="auth_modal_title">Golden Homestay Portal</h4>
                </div>
            </div>
        </div>

        <div class="auth_modal_body" id="auth_page_main_body">
            <!-- Segmented Pill Switcher: Sign In | Register -->
            <div class="auth_tab_switcher" role="tablist" aria-label="Authentication mode">
                <button type="button" id="tab_btn_signin" class="auth_tab_btn <?= $initialTab === 'signin' ? 'is_active' : '' ?>" role="tab" aria-selected="<?= $initialTab === 'signin' ? 'true' : 'false' ?>" onclick="switchAuthTab('signin')">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    <span>Sign In</span>
                </button>
                <button type="button" id="tab_btn_register" class="auth_tab_btn <?= $initialTab === 'register' ? 'is_active' : '' ?>" role="tab" aria-selected="<?= $initialTab === 'register' ? 'true' : 'false' ?>" onclick="switchAuthTab('register')">
                    <i class="fas fa-user-plus"></i>
                    <span>Register</span>
                </button>
            </div>

            <!-- Feedback Banner (Error / Info) -->
            <div id="auth_page_error" class="auth_alert auth_alert_error" style="display: none;"></div>
            <div id="auth_page_info" class="auth_alert auth_alert_info" style="display: none;"></div>

            <!-- ===============================================================
                 PANEL 1: SIGN IN (Standard + Continue with Google)
                 =============================================================== -->
            <div id="auth_panel_signin" style="display: <?= $initialTab === 'signin' ? 'block' : 'none' ?>;">
                <div class="auth_section_heading">
                    <h3>Welcome Back</h3>
                    <p>Sign in with your homestay account or Google</p>
                </div>

                <!-- Continue with Google -->
                <div class="sso_section">
                    <?php if ($googleClientId !== ''): ?>
                        <div id="google_signin_wrapper" class="google_gsi_wrapper">
                            <div id="g_id_signin_btn" class="g_id_signin_slot"></div>
                            <div id="g_id_loading_fallback" class="g_id_fallback_note" style="display: none;">
                                Unable to load Google Sign-In right now. Please check your internet connection or sign in with email &amp; password below.
                            </div>
                        </div>
                    <?php else: ?>
                        <div class="sso_btn_grid">
                            <button type="button" class="btn_sso_provider btn_sso_google" onclick="openGooglePanel()">
                                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                                    <path fill="#EA4335" d="M12 5c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 1.09 14.97 0 12 0 7.31 0 3.26 2.69 1.27 6.61l3.67 2.84C5.8 6.86 8.65 5 12 5z"/>
                                    <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58l3.76 2.91c2.2-2.03 3.66-5.02 3.66-8.73z"/>
                                    <path fill="#FBBC05" d="M4.94 14.55c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09L1.27 7.53C.46 9.15 0 10.97 0 12.46s.46 3.31 1.27 4.93l3.67-2.84z"/>
                                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.76-2.91c-1.08.72-2.45 1.16-4.17 1.16-3.35 0-6.2-1.86-7.06-4.45l-3.67 2.84C3.26 21.31 7.31 24 12 24z"/>
                                </svg>
                                <span>Continue with Google</span>
                            </button>
                        </div>

                        <!-- Fallback Google Email Form when GOOGLE_CLIENT_ID is unset -->
                        <div id="google_inline_panel" class="sso_inline_panel" style="display: none;">
                            <div class="sso_inline_header">
                                <span class="sso_panel_badge">Google Sign-In</span>
                                <button type="button" class="sso_panel_close" onclick="closeGooglePanel()" aria-label="Close Google sign-in panel">&times;</button>
                            </div>
                            <p class="sso_panel_hint">Enter your Google email to sign in:</p>

                            <form id="google_custom_form" onsubmit="submitCustomGoogle(event)" class="sso_custom_form">
                                <div class="auth_field_group" style="margin-bottom: 10px;">
                                    <label for="google_email_input" class="auth_field_label">
                                        Google Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                                    </label>
                                    <input type="email" id="google_email_input" class="auth_field_input" placeholder="e.g. alex.tan@gmail.com" maxlength="50" required>
                                </div>
                                <div class="auth_field_group" style="margin-bottom: 12px;">
                                    <label for="google_name_input" class="auth_field_label">
                                        Display Name <small style="font-weight: 500; color: #64748b;">(for first-time Google sign-in)</small>
                                    </label>
                                    <input type="text" id="google_name_input" class="auth_field_input" placeholder="e.g. Alex Tan Wei Sheng" maxlength="30">
                                </div>
                                <button type="submit" id="btn_google_submit" class="btn_auth_sso_submit">
                                    <i class="fas fa-arrow-right-to-bracket"></i>
                                    <span>Continue with Google Account</span>
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="auth_divider">
                    <span>or sign in with email &amp; password</span>
                </div>

                <!-- Standard Login Form -->
                <form id="auth_login_form" onsubmit="submitAuthLoginForm(event)" novalidate>
                    <div class="auth_field_group">
                        <label for="auth_email" class="auth_field_label">
                            Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="email"
                            id="auth_email"
                            class="auth_field_input"
                            placeholder="e.g. alex.tan@gmail.com"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="auth_field_group">
                        <label for="auth_password" class="auth_field_label">
                            Password <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <div class="auth_password_wrap">
                            <input
                                type="password"
                                id="auth_password"
                                class="auth_field_input"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="btn_toggle_pw" onclick="togglePasswordVisibility('auth_password', this)" aria-label="Toggle password visibility">
                                <i class="far fa-eye"></i>
                            </button>
                        </div>
                        <div style="text-align: right; margin-top: 6px;">
                            <button type="button" class="auth_text_link" id="btn_forgot_password" onclick="requestForgotPassword()" style="font-size: 13px;">
                                Forgot Password?
                            </button>
                        </div>
                    </div>

                    <button type="submit" id="btn_auth_submit" class="btn_auth_primary">
                        <i class="fas fa-arrow-right-to-bracket"></i>
                        <span id="auth_submit_label">Sign In &amp; Continue</span>
                    </button>
                </form>

                <div class="auth_switch_footer">
                    New to Golden Homestay?
                    <button type="button" class="auth_text_link" onclick="switchAuthTab('register')">Create an Account</button>
                </div>
            </div>

            <!-- ===============================================================
                 PANEL 2: REGISTER (Pattern 1, 2, 3, 4)
                 =============================================================== -->
            <div id="auth_panel_register" style="display: <?= $initialTab === 'register' ? 'block' : 'none' ?>;">
                <div class="auth_section_heading">
                    <h3>Create an Account</h3>
                    <p>Register as a new homestay guest</p>
                </div>

                <form id="auth_register_form" onsubmit="submitRegisterForm(event)" novalidate>
                    <div class="auth_field_group">
                        <label for="reg_name" class="auth_field_label">
                            Full Legal Name <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="text"
                            id="reg_name"
                            class="auth_field_input"
                            placeholder="Tan Wei Sheng"
                            autocomplete="name"
                            maxlength="30"
                            required
                        >
                    </div>

                    <div class="auth_field_group">
                        <label for="reg_email" class="auth_field_label">
                            Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="email"
                            id="reg_email"
                            class="auth_field_input"
                            placeholder="tan.weisheng@gmail.com"
                            autocomplete="email"
                            maxlength="50"
                            required
                        >
                    </div>

                    <div class="auth_field_group">
                        <label for="reg_phone" class="auth_field_label">
                            Phone Number <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="tel"
                            id="reg_phone"
                            class="auth_field_input"
                            autocomplete="tel"
                            required
                        >
                        <small id="reg_phone_hint" class="auth_field_guide">
                            Select country code &amp; enter a valid number (e.g. 012-345 6789).
                        </small>
                    </div>

                    <div class="auth_two_col">
                        <div class="auth_field_group">
                            <label for="reg_password" class="auth_field_label">
                                Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <div class="auth_password_wrap">
                                <input
                                    type="password"
                                    id="reg_password"
                                    class="auth_field_input"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="btn_toggle_pw" onclick="togglePasswordVisibility('reg_password', this)" aria-label="Toggle password visibility">
                                    <i class="far fa-eye"></i>
                                </button>
                            </div>
                        </div>

                        <div class="auth_field_group">
                            <label for="reg_confirm_password" class="auth_field_label">
                                Confirm Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <div class="auth_password_wrap">
                                <input
                                    type="password"
                                    id="reg_confirm_password"
                                    class="auth_field_input"
                                    autocomplete="new-password"
                                    required
                                >
                                <button type="button" class="btn_toggle_pw" onclick="togglePasswordVisibility('reg_confirm_password', this)" aria-label="Toggle password visibility">
                                    <i class="far fa-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                    <small class="auth_field_guide" style="margin-top: -8px; margin-bottom: 16px; display: block;">
                        <i class="fas fa-circle-info" style="color: #0284c7;"></i>
                        Password must be 12&ndash;20 characters and include uppercase, lowercase, numbers, and symbols.
                    </small>

                    <button type="submit" id="btn_reg_submit" class="btn_auth_primary">
                        <i class="fas fa-user-plus"></i>
                        <span id="reg_submit_label">Complete Registration</span>
                    </button>
                </form>

                <div class="auth_switch_footer">
                    Already have an account?
                    <button type="button" class="auth_text_link" onclick="switchAuthTab('signin')">Sign In Here</button>
                </div>
            </div>
        </div>

        <!-- ===================================================================
             LOGIN SUCCESSFUL UI (Matches Picture 2)
             =================================================================== -->
        <div id="auth_login_success_view" class="auth_success_view" style="display: none;">
            <div class="auth_success_circle">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="#4ade80" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
            </div>
            <h2 class="auth_success_title">Login Successful!</h2>
            <p class="auth_success_welcome">
                Welcome back, <strong id="login_success_user_label">Guest</strong>!
            </p>
            <p class="auth_success_sub" id="login_success_redirect_label">
                Access granted. Redirecting to the homepage...
            </p>
            <div class="auth_success_progress_track">
                <div id="auth_success_progress_bar" class="auth_success_progress_bar"></div>
            </div>
        </div>
    </div>
</main>

<!-- =========================================================================
     POP-UP: REGISTRATION SUCCESSFUL CONFIRMATION
     ========================================================================= -->
<div class="room_modal_overlay" id="reg_success_popup_overlay">
    <div class="room_modal_card auth_popup_card">
        <div class="auth_success_view" style="padding: 40px 28px 34px;">
            <div class="auth_success_circle">
                <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="#4ade80" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="20 6 9 17 4 12"></polyline>
                </svg>
            </div>
            <h2 class="auth_success_title">Registration Successful!</h2>
            <p class="auth_success_welcome">
                Welcome to Golden Homestay, <strong id="reg_success_name_label">Guest</strong>!
            </p>
            <p class="auth_success_sub" style="margin-bottom: 22px;">
                Your account (<span id="reg_success_email_label" style="font-weight: 600; color: #334155;"></span>) has been created. Please proceed to login to continue.
            </p>
            <div style="width: 100%; max-width: 320px; margin: 0 auto;">
                <button type="button" class="btn_auth_primary" onclick="proceedToLoginAfterRegister()">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    <span>Proceed to Login</span>
                </button>
            </div>
        </div>
    </div>
</div>

<style>
.auth_page_main {
    flex: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 42px 16px 64px;
    background: linear-gradient(180deg, #f8fafc 0%, #eef2ff 100%);
}

.auth_page_card {
    width: 100%;
    max-width: 500px;
    background-color: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 18px;
    box-shadow: 0 20px 40px -15px rgba(15, 23, 42, 0.12);
    overflow: hidden;
}

.auth_popup_card {
    max-width: 440px;
    width: 94%;
    background-color: #ffffff;
    border-radius: 18px;
    overflow: hidden;
}

.auth_modal_header {
    background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
    color: #ffffff;
    padding: 18px 24px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.auth_header_brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.auth_header_icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 28px;
    height: 28px;
    flex-shrink: 0;
}

.auth_header_icon .brand_logo_img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    display: block;
}

.auth_header_brand h4 {
    margin: 0;
    color: #ffffff;
    font-size: 1.1rem;
    font-weight: 800;
}

.auth_modal_body {
    padding: 26px 28px 28px;
    background-color: #ffffff;
}

/* Segmented Pill Switcher (Prominent & Distinct) */
.auth_tab_switcher {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 4px;
    padding: 4px;
    background: #f8fafc;
    border: 1.5px solid #e2e8f0;
    border-radius: 9999px;
    margin-bottom: 20px;
}

.auth_tab_btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    border: none;
    background: transparent;
    color: #334155;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 700;
    padding: 9px 14px;
    border-radius: 9999px;
    cursor: pointer;
    transition: all 0.2s ease;
}

.auth_tab_btn:hover:not(.is_active) {
    background: #e2e8f0;
    color: #0f172a;
}

.auth_tab_btn.is_active {
    background: linear-gradient(135deg, #2563eb 0%, #4f46e5 100%);
    color: #ffffff;
    box-shadow: 0 3px 10px rgba(37, 99, 235, 0.35);
}

.auth_section_heading {
    margin-bottom: 16px;
}

.auth_section_heading h3 {
    margin: 0 0 3px;
    font-size: 1.32rem;
    font-weight: 800;
    color: #0f172a;
}

.auth_section_heading p {
    margin: 0;
    font-size: 0.84rem;
    color: #64748b;
}

/* Alerts */
.auth_alert {
    border-radius: 10px;
    padding: 10px 14px;
    margin-bottom: 14px;
    font-size: 0.82rem;
    font-weight: 600;
    line-height: 1.45;
}

.auth_alert_error {
    background: #fef2f2;
    border: 1.5px solid #f87171;
    color: #991b1b;
}

.auth_alert_info {
    background: #f0fdf4;
    border: 1.5px solid #86efac;
    color: #166534;
}

/* Labels & Mandatory Red Asterisk (Pattern 4) */
.auth_field_group {
    margin-bottom: 14px;
}

.auth_field_label {
    display: block;
    font-size: 0.82rem;
    font-weight: 700;
    color: #1e293b;
    margin-bottom: 6px;
}

.required_asterisk {
    color: #ef4444;
    font-weight: 800;
    margin-left: 3px;
}

.auth_field_guide {
    display: block;
    margin-top: 5px;
    font-size: 0.73rem;
    color: #64748b;
    line-height: 1.35;
}

/* Inputs + Light Cyan-Blue Focus Ring (Pattern 1 & 2) */
.auth_field_input {
    width: 100%;
    padding: 10px 13px;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    font-family: inherit;
    font-size: 0.9rem;
    font-weight: 500;
    color: #0f172a;
    background-color: #ffffff;
    transition: border-color 0.18s ease, box-shadow 0.18s ease, background-color 0.18s ease;
}

.auth_field_input::placeholder {
    color: #94a3b8;
    font-weight: 400;
}

.auth_field_input:focus {
    outline: none;
    border-color: #38bdf8;
    background-color: #ffffff;
    box-shadow: 0 0 0 4px rgba(125, 211, 252, 0.55);
}

.auth_password_wrap {
    position: relative;
    display: flex;
    align-items: center;
}

.auth_password_wrap .auth_field_input {
    padding-right: 40px;
}

.btn_toggle_pw {
    position: absolute;
    right: 10px;
    background: transparent;
    border: none;
    color: #64748b;
    cursor: pointer;
    padding: 4px 6px;
    font-size: 0.9rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.btn_toggle_pw:hover {
    color: #0284c7;
}

.auth_two_col {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}

@media (max-width: 480px) {
    .auth_two_col {
        grid-template-columns: 1fr;
    }
    .auth_modal_body {
        padding: 20px 18px 22px;
    }
}

/* Prominent Action Buttons (Pattern 3) */
.btn_auth_primary {
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
    color: #ffffff;
    border: none;
    border-radius: 10px;
    padding: 12px 18px;
    font-family: inherit;
    font-size: 0.95rem;
    font-weight: 700;
    cursor: pointer;
    box-shadow: 0 6px 16px rgba(79, 70, 229, 0.28);
    transition: transform 0.15s ease, box-shadow 0.15s ease, filter 0.15s ease;
}

.btn_auth_primary:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 20px rgba(79, 70, 229, 0.38);
    filter: brightness(1.04);
}

.btn_auth_primary:active {
    transform: translateY(0);
}

.btn_auth_primary:disabled {
    opacity: 0.65;
    cursor: not-allowed;
    transform: none;
}

/* Google Sign-In Section */
.sso_section {
    margin-bottom: 14px;
}

.google_gsi_wrapper {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 100%;
}

.g_id_signin_slot {
    width: 100%;
    display: flex;
    justify-content: center;
    min-height: 44px;
}

.g_id_fallback_note {
    width: 100%;
    margin-top: 8px;
    padding: 10px 12px;
    border-radius: 9px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 0.78rem;
    text-align: center;
}

.sso_btn_grid {
    display: grid;
    grid-template-columns: 1fr;
    gap: 10px;
}

.btn_sso_provider {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #ffffff;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    padding: 11px 14px;
    font-family: inherit;
    font-size: 0.88rem;
    font-weight: 700;
    color: #0f172a;
    cursor: pointer;
    transition: all 0.18s ease;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05);
}

.btn_sso_provider:hover {
    border-color: #38bdf8;
    background: #f0f9ff;
    transform: translateY(-1px);
    box-shadow: 0 4px 10px rgba(56, 189, 248, 0.18);
}

.sso_inline_panel {
    margin-top: 12px;
    padding: 14px;
    border-radius: 12px;
    background: #f8fafc;
    border: 1.5px solid #bae6fd;
}

.sso_inline_header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
}

.sso_panel_badge {
    display: inline-block;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 0.74rem;
    font-weight: 800;
    padding: 3px 10px;
    border-radius: 9999px;
}

.sso_panel_close {
    background: transparent;
    border: none;
    font-size: 1.2rem;
    color: #64748b;
    cursor: pointer;
    line-height: 1;
}

.sso_panel_hint {
    font-size: 0.76rem;
    color: #475569;
    margin: 0 0 10px;
    line-height: 1.4;
}

.btn_auth_sso_submit {
    width: 100%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    background: #0284c7;
    color: #ffffff;
    border: none;
    border-radius: 9px;
    padding: 10px 14px;
    font-family: inherit;
    font-size: 0.86rem;
    font-weight: 700;
    cursor: pointer;
    transition: background-color 0.18s ease;
}

.btn_auth_sso_submit:hover {
    background: #0369a1;
}

.auth_divider {
    position: relative;
    text-align: center;
    margin: 16px 0;
}

.auth_divider::before {
    content: "";
    position: absolute;
    left: 0;
    right: 0;
    top: 50%;
    border-top: 1px solid #e2e8f0;
}

.auth_divider span {
    position: relative;
    background: #ffffff;
    padding: 0 10px;
    font-size: 0.71rem;
    color: #94a3b8;
    font-weight: 700;
    text-transform: uppercase;
}

.auth_switch_footer {
    margin-top: 14px;
    text-align: center;
    font-size: 0.82rem;
    color: #64748b;
}

.auth_text_link {
    background: none;
    border: none;
    color: #4f46e5;
    font-family: inherit;
    font-size: 0.82rem;
    font-weight: 700;
    cursor: pointer;
    padding: 0 2px;
    text-decoration: underline;
}

/* Success Views (Matches Picture 2 + Registration Pop-Up) */
.auth_success_view {
    position: relative;
    background: #ffffff;
    padding: 46px 28px 38px;
    text-align: center;
}

.auth_success_circle {
    width: 72px;
    height: 72px;
    margin: 0 auto 18px;
    border-radius: 50%;
    border: 4px solid #dcfce7;
    background: #ffffff;
    display: flex;
    align-items: center;
    justify-content: center;
    animation: authPopScale 0.32s ease-out;
}

@keyframes authPopScale {
    0% { transform: scale(0.75); opacity: 0.3; }
    100% { transform: scale(1); opacity: 1; }
}

.auth_success_title {
    margin: 0 0 8px;
    font-size: 1.55rem;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.02em;
}

.auth_success_welcome {
    margin: 0 0 6px;
    font-size: 0.96rem;
    color: #475569;
}

.auth_success_welcome strong {
    color: #334155;
    font-weight: 700;
}

.auth_success_sub {
    margin: 0;
    font-size: 0.84rem;
    color: #64748b;
}

.auth_success_progress_track {
    position: absolute;
    left: 0;
    right: 0;
    bottom: 0;
    height: 4px;
    background: #e2e8f0;
    overflow: hidden;
}

.auth_success_progress_bar {
    height: 100%;
    width: 0%;
    background: linear-gradient(90deg, #4f46e5 0%, #38bdf8 100%);
    transition: width 1.35s linear;
}
</style>

<script src="https://cdn.jsdelivr.net/npm/intl-tel-input@25.3.0/build/js/intlTelInputWithUtils.min.js"></script>
<script src="/Mini_Project/Homestay/public/assest/js/phone_input.js?v=2"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const GOOGLE_CLIENT_ID = <?= json_encode($googleClientId) ?>;
    const AUTH_PAGE_REDIRECT = <?= json_encode($safeRedirect) ?>;
    const AUTH_PAGE_TARGET = <?= json_encode($targetParam) ?>;
    let lastRegisteredEmail = '';
    let registerPhoneInput = null;

    function clearAuthAlerts() {
        const err = document.getElementById('auth_page_error');
        const info = document.getElementById('auth_page_info');
        if (err) {
            err.textContent = '';
            err.style.display = 'none';
        }
        if (info) {
            info.textContent = '';
            info.style.display = 'none';
        }
    }

    function showAuthError(msg) {
        const err = document.getElementById('auth_page_error');
        const info = document.getElementById('auth_page_info');
        if (info) info.style.display = 'none';
        if (err) {
            err.textContent = msg;
            err.style.display = 'block';
        }
    }

    function showAuthInfo(msg) {
        const err = document.getElementById('auth_page_error');
        const info = document.getElementById('auth_page_info');
        if (err) err.style.display = 'none';
        if (info) {
            info.textContent = msg;
            info.style.display = 'block';
        }
    }

    function switchAuthTab(tab) {
        clearAuthAlerts();
        const isRegister = tab === 'register';
        const signinPanel = document.getElementById('auth_panel_signin');
        const registerPanel = document.getElementById('auth_panel_register');
        const btnSignin = document.getElementById('tab_btn_signin');
        const btnRegister = document.getElementById('tab_btn_register');

        if (signinPanel) signinPanel.style.display = isRegister ? 'none' : 'block';
        if (registerPanel) registerPanel.style.display = isRegister ? 'block' : 'none';

        if (btnSignin) {
            btnSignin.classList.toggle('is_active', !isRegister);
            btnSignin.setAttribute('aria-selected', !isRegister ? 'true' : 'false');
        }
        if (btnRegister) {
            btnRegister.classList.toggle('is_active', isRegister);
            btnRegister.setAttribute('aria-selected', isRegister ? 'true' : 'false');
        }

        if (isRegister) {
            ensureRegisterPhoneInput();
            setTimeout(() => document.getElementById('reg_name')?.focus(), 60);
        } else {
            setTimeout(() => document.getElementById('auth_email')?.focus(), 60);
        }
    }

    function togglePasswordVisibility(inputId, btn) {
        const input = document.getElementById(inputId);
        if (!input) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = isPassword ? 'far fa-eye-slash' : 'far fa-eye';
        }
    }

    function openGooglePanel() {
        const panel = document.getElementById('google_inline_panel');
        if (panel) {
            panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
            if (panel.style.display === 'block') {
                setTimeout(() => document.getElementById('google_email_input')?.focus(), 60);
            }
        }
    }

    function closeGooglePanel() {
        const panel = document.getElementById('google_inline_panel');
        if (panel) panel.style.display = 'none';
    }

    function resolvePostLoginDestination(userRole, userData = null) {
        const normalizedRole = String(userRole || 'customer').toLowerCase();
        const urlParams = new URLSearchParams(window.location.search);

        if (normalizedRole === 'customer' && userData && userData.profile_setup_required) {
            return {
                label: 'My Profile',
                url: '/Mini_Project/Homestay/public/profile.php?setup_required=1'
            };
        }

        if (normalizedRole === 'customer') {
            try {
                const rawPending = sessionStorage.getItem('ghs_pending_auth_action');
                if (rawPending) {
                    const pending = JSON.parse(rawPending);
                    if (pending && pending.nextAction === 'checkout') {
                        sessionStorage.removeItem('ghs_pending_auth_action');
                        sessionStorage.removeItem('ghs_pending_return_url');
                        return {
                            label: 'Checkout',
                            url: `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(pending.roomId)}&check_in=${encodeURIComponent(pending.checkIn)}&check_out=${encodeURIComponent(pending.checkOut)}&nights=${encodeURIComponent(pending.nights)}`
                        };
                    }
                    const returnUrl = sessionStorage.getItem('ghs_pending_return_url');
                    if (returnUrl && returnUrl.indexOf('/Mini_Project/Homestay/') !== -1) {
                        return {
                            label: 'your reservation',
                            url: returnUrl
                        };
                    }
                }
            } catch (e) {}

            const roomId = urlParams.get('room_id');
            const rooms = urlParams.get('rooms');
            if (roomId || rooms) {
                const passthrough = new URLSearchParams();
                ['room_id', 'rooms', 'multi', 'code', 'name', 'price', 'check_in', 'check_out', 'nights'].forEach(k => {
                    const v = urlParams.get(k);
                    if (v !== null && v !== '') passthrough.set(k, v);
                });
                return {
                    label: 'Checkout',
                    url: '/Mini_Project/Homestay/public/checkout.php?' + passthrough.toString()
                };
            }
        } else {
            try {
                sessionStorage.removeItem('ghs_pending_auth_action');
                sessionStorage.removeItem('ghs_pending_return_url');
            } catch (e) {}
        }

        if (AUTH_PAGE_TARGET === 'staff' && normalizedRole === 'staff') {
            return { label: 'Staff Board', url: '/Mini_Project/Homestay/public/staff.php' };
        }
        const adminTargets = {
            admin_mc: '/Mini_Project/Homestay/public/admin_mc.php',
            admin_timetable: '/Mini_Project/Homestay/public/admin_timetable.php',
            admin_rooms: '/Mini_Project/Homestay/public/admin_rooms.php',
            admin_reservations: '/Mini_Project/Homestay/public/admin_reservations.php',
            admin_payments: '/Mini_Project/Homestay/public/admin_payments.php'
        };
        if (normalizedRole === 'admin' && Object.prototype.hasOwnProperty.call(adminTargets, AUTH_PAGE_TARGET)) {
            return { label: 'Admin Console', url: adminTargets[AUTH_PAGE_TARGET] };
        }
        if (AUTH_PAGE_TARGET === 'resident' && normalizedRole === 'customer') {
            return { label: 'Homepage', url: '/Mini_Project/Homestay/public/index.php' };
        }
        if (AUTH_PAGE_TARGET === 'profile' && normalizedRole === 'customer') {
            return { label: 'My Profile', url: '/Mini_Project/Homestay/public/profile.php' };
        }

        if (AUTH_PAGE_REDIRECT) {
            const isCustomerOnlyRedirect = /\/(checkout|resident|profile)\.php(?:[?#]|$)/i.test(AUTH_PAGE_REDIRECT);
            if (normalizedRole === 'customer' || !isCustomerOnlyRedirect) {
                return { label: 'Golden Homestay', url: AUTH_PAGE_REDIRECT };
            }
        }

        if (normalizedRole === 'admin') {
            return { label: 'Golden Homestay', url: '/Mini_Project/Homestay/public/index.php' };
        }
        return { label: 'Homepage', url: '/Mini_Project/Homestay/public/index.php' };
    }

    function showLoginSuccessUI(userData) {
        window.IS_LOGGED_IN = true;
        window.USER_ROLE = userData.role || 'customer';

        const mainBody = document.getElementById('auth_page_main_body');
        const headerBar = document.getElementById('auth_page_header_bar');
        const successView = document.getElementById('auth_login_success_view');
        const userLabel = document.getElementById('login_success_user_label');
        const redirectLabel = document.getElementById('login_success_redirect_label');
        const progressBar = document.getElementById('auth_success_progress_bar');

        if (mainBody) mainBody.style.display = 'none';
        if (headerBar) headerBar.style.display = 'none';
        if (successView) successView.style.display = 'block';

        const roleText = userData.role_label || 'Vacation Guest';
        if (userLabel) {
            userLabel.textContent = `${userData.name} (${roleText})`;
        }

        const dest = resolvePostLoginDestination(window.USER_ROLE, userData);
        if (redirectLabel) {
            if (window.USER_ROLE === 'customer' && userData && userData.profile_setup_required) {
                redirectLabel.textContent = userData.missing_phone && userData.must_change_password
                    ? 'Temporary password emailed. Redirecting to My Profile to set phone & password...'
                    : 'Redirecting to My Profile to complete required booking setup...';
            } else {
                redirectLabel.textContent = `Access granted. Redirecting to ${dest.label}...`;
            }
        }

        if (progressBar) {
            progressBar.style.width = '0%';
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    progressBar.style.width = '100%';
                });
            });
        }

        if (userData && userData.must_change_password && window.Swal) {
            Swal.fire({
                icon: 'info',
                title: 'Temporary Password Used',
                text: 'You signed in with a temporary password. Enter your temporary password in the Current Password field (or leave it as prompted) to set a new password in My Profile.',
                confirmButtonText: 'Go to My Profile',
                allowOutsideClick: false,
                allowEscapeKey: false
            }).then(() => {
                window.location.href = dest.url;
            });
            return;
        }

        const redirectDelay = (userData && userData.profile_setup_required) ? 2000 : 1450;
        setTimeout(() => {
            window.location.href = dest.url;
        }, redirectDelay);
    }

    function showRegisterSuccessPopup(regUser) {
        lastRegisteredEmail = regUser?.email || '';
        const nameEl = document.getElementById('reg_success_name_label');
        const emailEl = document.getElementById('reg_success_email_label');
        const popup = document.getElementById('reg_success_popup_overlay');

        if (nameEl) nameEl.textContent = regUser?.name || 'Guest';
        if (emailEl) emailEl.textContent = regUser?.email || '';
        if (popup) popup.classList.add('is_active');
    }

    function proceedToLoginAfterRegister() {
        const popup = document.getElementById('reg_success_popup_overlay');
        if (popup) popup.classList.remove('is_active');
        switchAuthTab('signin');
        const emailInput = document.getElementById('auth_email');
        const pwInput = document.getElementById('auth_password');
        if (emailInput && lastRegisteredEmail) {
            emailInput.value = lastRegisteredEmail;
        }
        if (pwInput) {
            pwInput.value = '';
            setTimeout(() => pwInput.focus(), 80);
        }
        showAuthInfo('Registration confirmed! Please enter your password to sign in.');
    }

    function handleGoogleCredentialResponse(response) {
        clearAuthAlerts();
        if (!response || !response.credential) {
            showAuthError('Google Sign-In did not return a credential.');
            return;
        }

        showAuthInfo('Verifying your Google account...');

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'google_id_token',
                credential: response.credential
            })
        })
        .then(async res => {
            const rawText = await res.text();
            let data = null;
            try {
                data = JSON.parse(rawText);
            } catch (parseErr) {
                throw new Error(`Invalid server response (HTTP ${res.status})`);
            }
            if (data && data.status === 'success') {
                showLoginSuccessUI(data.user);
            } else {
                showAuthError((data && data.message) ? data.message : 'Google Sign-In verification failed.');
            }
        })
        .catch(err => {
            showAuthError(err && err.message && err.message.startsWith('Invalid server response')
                ? err.message + '. Please check server or database connection.'
                : 'Unable to reach the authentication server during Google Sign-In.');
        });
    }

    function initGoogleIdentityServices(attempt = 0) {
        if (!GOOGLE_CLIENT_ID) return;
        const btnSlot = document.getElementById('g_id_signin_btn');
        const fallbackEl = document.getElementById('g_id_loading_fallback');
        if (!btnSlot) return;

        if (window.google && window.google.accounts && window.google.accounts.id) {
            window.google.accounts.id.initialize({
                client_id: GOOGLE_CLIENT_ID,
                callback: handleGoogleCredentialResponse,
                ux_mode: 'popup'
            });
            const containerWidth = Math.min(400, Math.max(260, btnSlot.parentElement?.clientWidth || 380));
            window.google.accounts.id.renderButton(btnSlot, {
                type: 'standard',
                theme: 'outline',
                size: 'large',
                text: 'continue_with',
                shape: 'rectangular',
                logo_alignment: 'left',
                width: containerWidth
            });
            if (fallbackEl) fallbackEl.style.display = 'none';
            return;
        }

        if (attempt < 25) {
            setTimeout(() => initGoogleIdentityServices(attempt + 1), 200);
        } else if (fallbackEl) {
            fallbackEl.style.display = 'block';
        }
    }

    function submitCustomGoogle(event) {
        event.preventDefault();
        clearAuthAlerts();

        const email = (document.getElementById('google_email_input')?.value || '').trim();
        const name = (document.getElementById('google_name_input')?.value || '').trim();
        const btn = document.getElementById('btn_google_submit');

        if (!email) {
            showAuthError('Please enter your Google email address.');
            return;
        }

        if (btn) btn.disabled = true;

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'sso_login',
                provider: 'google',
                email: email,
                name: name
            })
        })
        .then(res => res.json())
        .then(data => {
            if (btn) btn.disabled = false;
            if (data.status === 'success') {
                showLoginSuccessUI(data.user);
            } else {
                showAuthError(data.message || 'Google sign-in failed.');
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            showAuthError('Server connection error during Google sign-in.');
        });
    }

    function submitAuthLoginForm(event) {
        event.preventDefault();
        clearAuthAlerts();

        const email = (document.getElementById('auth_email')?.value || '').trim();
        const password = document.getElementById('auth_password')?.value || '';
        const submitBtn = document.getElementById('btn_auth_submit');
        const submitLabel = document.getElementById('auth_submit_label');

        if (!email || !password) {
            showAuthError('Please enter both your email address and password.');
            return;
        }

        if (submitBtn) submitBtn.disabled = true;
        if (submitLabel) submitLabel.textContent = 'Authenticating...';

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login', email: email, password: password })
        })
        .then(res => res.json())
        .then(data => {
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) submitLabel.textContent = 'Sign In & Continue';
            if (data.status === 'success') {
                showLoginSuccessUI(data.user);
            } else {
                showAuthError(data.message || 'Invalid email or password.');
            }
        })
        .catch(() => {
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) submitLabel.textContent = 'Sign In & Continue';
            showAuthError('Authentication request failed. Please retry.');
        });
    }

    function requestForgotPassword() {
        clearAuthAlerts();
        const email = (document.getElementById('auth_email')?.value || '').trim();
        if (!email) {
            showAuthError('Please enter your email address above first, then click Forgot Password.');
            document.getElementById('auth_email')?.focus();
            return;
        }

        const btn = document.getElementById('btn_forgot_password');
        if (btn) {
            btn.disabled = true;
            btn.textContent = 'Sending...';
        }

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'forgot_password', email: email })
        })
        .then(res => res.json())
        .then(data => {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Forgot Password?';
            }
            if (data.status === 'success') {
                if (window.Swal) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Temporary Password Sent',
                        text: data.message || 'Temporary password sent to your email.'
                    });
                } else {
                    alert(data.message || 'Temporary password sent to your email.');
                }
            } else {
                showAuthError(data.message || 'Could not send temporary password.');
            }
        })
        .catch(() => {
            if (btn) {
                btn.disabled = false;
                btn.textContent = 'Forgot Password?';
            }
            showAuthError('Failed to send forgot password request. Please retry.');
        });
    }

    function ensureRegisterPhoneInput() {
        if (registerPhoneInput) {
            return registerPhoneInput;
        }
        const regPhoneEl = document.getElementById('reg_phone');
        if (regPhoneEl && window.HomestayPhoneInput) {
            registerPhoneInput = window.HomestayPhoneInput.create(regPhoneEl, {
                initialCountry: 'my',
                hintEl: document.getElementById('reg_phone_hint')
            });
        }
        return registerPhoneInput;
    }

    function submitRegisterForm(event) {
        event.preventDefault();
        clearAuthAlerts();
        ensureRegisterPhoneInput();

        const name = (document.getElementById('reg_name')?.value || '').trim();
        const email = (document.getElementById('reg_email')?.value || '').trim();
        const rawPhone = (document.getElementById('reg_phone')?.value || '').trim();
        const password = document.getElementById('reg_password')?.value || '';
        const confirmPassword = document.getElementById('reg_confirm_password')?.value || '';
        const submitBtn = document.getElementById('btn_reg_submit');
        const submitLabel = document.getElementById('reg_submit_label');

        if (!name || !email || !rawPhone || !password || !confirmPassword) {
            showAuthError('Please fill in all mandatory (*) fields.');
            return;
        }
        const phoneCheck = registerPhoneInput
            ? registerPhoneInput.validate()
            : { valid: false, message: 'Please enter a valid phone number with country code.' };
        if (!phoneCheck.valid) {
            showAuthError(phoneCheck.message);
            document.getElementById('reg_phone')?.focus();
            return;
        }
        if (password.length < 12 || password.length > 20 || !/[A-Z]/.test(password) || !/[a-z]/.test(password) || !/[0-9]/.test(password) || !/[^A-Za-z0-9]/.test(password)) {
            showAuthError('Password must be 12-20 characters and include uppercase, lowercase, numbers, and symbols.');
            return;
        }
        if (password !== confirmPassword) {
            showAuthError('Password and Confirm Password do not match.');
            return;
        }

        if (submitBtn) submitBtn.disabled = true;
        if (submitLabel) submitLabel.textContent = 'Creating Account...';

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'register',
                name: name,
                email: email,
                phone_num: phoneCheck.formatted,
                phone_country: phoneCheck.country,
                phone_dial_code: phoneCheck.dialCode,
                password: password,
                confirm_password: confirmPassword
            })
        })
        .then(res => res.json())
        .then(data => {
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) submitLabel.textContent = 'Complete Registration';
            if (data.status === 'success') {
                document.getElementById('auth_register_form')?.reset();
                if (registerPhoneInput) registerPhoneInput.reset();
                showRegisterSuccessPopup(data.registered_user || { name: name, email: email });
            } else {
                showAuthError(data.message || 'Registration failed. Please review your details.');
            }
        })
        .catch(() => {
            if (submitBtn) submitBtn.disabled = false;
            if (submitLabel) submitLabel.textContent = 'Complete Registration';
            showAuthError('Server connection error during registration. Please retry.');
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        const activeTab = <?= json_encode($initialTab) ?>;
        if (activeTab === 'register') {
            ensureRegisterPhoneInput();
        }
        initGoogleIdentityServices(0);
        setTimeout(() => {
            document.getElementById(activeTab === 'register' ? 'reg_name' : 'auth_email')?.focus();
        }, 80);
    });
</script>

<?php include(__DIR__ . "/layouts/footer.php"); ?>
