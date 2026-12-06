<?php
    $isUserLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $currentRole = $_SESSION["role"] ?? ($isUserLoggedIn ? "customer" : "guest");
?>

<!-- =========================================================================
     Interactive Modal: Guest Sign In, Registration & Single Sign-In (SSO)
     ========================================================================= -->
<div class="room_modal_overlay" id="auth_login_modal" onclick="closeAuthModalOnBackdrop(event)">
    <div class="room_modal_card auth_modal_card">
        <div class="modal_header auth_modal_header">
            <div class="auth_header_brand">
                <span class="auth_header_icon">🏨</span>
                <div>
                    <h4 id="auth_modal_title">Golden Homestay Portal</h4>
                    <small id="auth_modal_subtitle_bar">Sign in, register, or use Single Sign-In</small>
                </div>
            </div>
            <button type="button" class="modal_close_btn auth_close_btn" onclick="closeLoginModal()" aria-label="Close modal">&times;</button>
        </div>

        <div class="modal_body auth_modal_body" id="auth_modal_main_body">
            <!-- Segmented Pill Switcher: Sign In | Register -->
            <div class="auth_tab_switcher" role="tablist" aria-label="Authentication mode">
                <button type="button" id="tab_btn_signin" class="auth_tab_btn is_active" role="tab" aria-selected="true" onclick="switchAuthTab('signin')">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    <span>Sign In</span>
                </button>
                <button type="button" id="tab_btn_register" class="auth_tab_btn" role="tab" aria-selected="false" onclick="switchAuthTab('register')">
                    <i class="fas fa-user-plus"></i>
                    <span>Register</span>
                </button>
            </div>

            <!-- Feedback Banner (Error / Info) -->
            <div id="auth_modal_error" class="auth_alert auth_alert_error" style="display: none;"></div>
            <div id="auth_modal_info" class="auth_alert auth_alert_info" style="display: none;"></div>

            <!-- ===============================================================
                 PANEL 1: SIGN IN (Standard + Single Sign-In SSO)
                 =============================================================== -->
            <div id="auth_panel_signin">
                <div class="auth_section_heading">
                    <h3>Welcome Back</h3>
                    <p>Sign in with your homestay account or Single Sign-In (SSO)</p>
                </div>

                <!-- Single Sign-In (SSO) Buttons -->
                <div class="sso_section">
                    <span class="sso_label">
                        <i class="fas fa-shield-halved" style="color: #0284c7;"></i> Single Sign-In (SSO)
                    </span>
                    <div class="sso_btn_grid">
                        <button type="button" class="btn_sso_provider btn_sso_google" onclick="openSsoPanel('google')">
                            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                                <path fill="#EA4335" d="M12 5c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 1.09 14.97 0 12 0 7.31 0 3.26 2.69 1.27 6.61l3.67 2.84C5.8 6.86 8.65 5 12 5z"/>
                                <path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58l3.76 2.91c2.2-2.03 3.66-5.02 3.66-8.73z"/>
                                <path fill="#FBBC05" d="M4.94 14.55c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09L1.27 7.53C.46 9.15 0 10.97 0 12.46s.46 3.31 1.27 4.93l3.67-2.84z"/>
                                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.76-2.91c-1.08.72-2.45 1.16-4.17 1.16-3.35 0-6.2-1.86-7.06-4.45l-3.67 2.84C3.26 21.31 7.31 24 12 24z"/>
                            </svg>
                            <span>Continue with Google</span>
                        </button>

                        <button type="button" class="btn_sso_provider btn_sso_campus" onclick="openSsoPanel('campus')">
                            <i class="fas fa-id-badge" style="color: #0284c7; font-size: 1rem;"></i>
                            <span>Guest / University SSO</span>
                        </button>
                    </div>

                    <!-- Interactive SSO Provider Selector / Prompt -->
                    <div id="sso_inline_panel" class="sso_inline_panel" style="display: none;">
                        <div class="sso_inline_header">
                            <span id="sso_panel_badge" class="sso_panel_badge">Google Single Sign-In</span>
                            <button type="button" class="sso_panel_close" onclick="closeSsoPanel()" aria-label="Close SSO panel">&times;</button>
                        </div>
                        <p class="sso_panel_hint">Choose a connected SSO identity or enter your SSO email to sign in instantly without a password:</p>

                        <div class="sso_quick_accounts">
                            <button type="button" class="btn_sso_quick" onclick="submitQuickSso('Alice Johnson', 'jllim-wm25@student.tarc.edu.my')">
                                <span class="demo_avatar_circle" style="background: linear-gradient(135deg, #2563eb, #06b6d4);">AJ</span>
                                <span class="sso_quick_text">
                                    <strong>Alice Johnson</strong>
                                    <small>jllim-wm25@student.tarc.edu.my</small>
                                </span>
                                <span class="sso_pill_tag">SSO</span>
                            </button>
                            <button type="button" class="btn_sso_quick" onclick="submitQuickSso('Muhammad Fikri', 'fikri.m@yahoo.com')">
                                <span class="demo_avatar_circle" style="background: linear-gradient(135deg, #059669, #10b981);">MF</span>
                                <span class="sso_quick_text">
                                    <strong>Muhammad Fikri</strong>
                                    <small>fikri.m@yahoo.com</small>
                                </span>
                                <span class="sso_pill_tag">SSO</span>
                            </button>
                        </div>

                        <form id="sso_custom_form" onsubmit="submitCustomSso(event)" class="sso_custom_form">
                            <div class="auth_field_group" style="margin-bottom: 10px;">
                                <label for="sso_email_input" class="auth_field_label">
                                    SSO Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                                </label>
                                <input type="email" id="sso_email_input" class="auth_field_input" placeholder="e.g. alex.tan@gmail.com" required>
                            </div>
                            <div class="auth_field_group" style="margin-bottom: 12px;">
                                <label for="sso_name_input" class="auth_field_label">
                                    Display Name <small style="font-weight: 500; color: #64748b;">(for first-time SSO)</small>
                                </label>
                                <input type="text" id="sso_name_input" class="auth_field_input" placeholder="e.g. Alex Tan Wei Sheng">
                            </div>
                            <button type="submit" id="btn_sso_submit" class="btn_auth_sso_submit">
                                <i class="fas fa-key"></i>
                                <span>Authenticate via Single Sign-In</span>
                            </button>
                        </form>
                    </div>
                </div>

                <div class="auth_divider">
                    <span>or sign in with email &amp; password</span>
                </div>

                <!-- Standard Login Form -->
                <form id="auth_modal_form" onsubmit="submitAuthLoginForm(event)" novalidate>
                    <div class="auth_field_group">
                        <label for="auth_email" class="auth_field_label">
                            Email Address <span class="required_asterisk" aria-hidden="true">*</span>
                        </label>
                        <input
                            type="email"
                            id="auth_email"
                            class="auth_field_input"
                            placeholder="e.g. jllim-wm25@student.tarc.edu.my"
                            value="jllim-wm25@student.tarc.edu.my"
                            autocomplete="email"
                            required
                        >
                    </div>

                    <div class="auth_field_group">
                        <div class="auth_label_row">
                            <label for="auth_password" class="auth_field_label" style="margin-bottom: 0;">
                                Password <span class="required_asterisk" aria-hidden="true">*</span>
                            </label>
                            <small class="auth_hint_inline">(Demo: <code>Alice@Pass1234</code>)</small>
                        </div>
                        <div class="auth_password_wrap">
                            <input
                                type="password"
                                id="auth_password"
                                class="auth_field_input"
                                value="Alice@Pass1234"
                                placeholder="Enter your password"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="btn_toggle_pw" onclick="togglePasswordVisibility('auth_password', this)" aria-label="Toggle password visibility">
                                <i class="far fa-eye"></i>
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
            <div id="auth_panel_register" style="display: none;">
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
                            placeholder="student@university.edu.my"
                            autocomplete="email"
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
                            placeholder="+60 12-345 6789"
                            autocomplete="tel"
                            required
                        >
                        <small class="auth_field_guide">Format example: +60 12-345 6789 or 012-3456789</small>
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
                                    placeholder="••••••••"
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
                                    placeholder="••••••••"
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
                        Password must be at least 8 characters and include letters, numbers, and symbols.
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
             SUCCESS VIEW 1: LOGIN SUCCESSFUL UI (Matches Picture 2)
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
                Access granted. Redirecting to Guest Portal...
            </p>
            <div class="auth_success_progress_track">
                <div id="auth_success_progress_bar" class="auth_success_progress_bar"></div>
            </div>
        </div>

        <!-- ===================================================================
             SUCCESS VIEW 2: REGISTRATION SUCCESSFUL POP-UP
             =================================================================== -->
        <div id="auth_register_success_view" class="auth_success_view" style="display: none;">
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
.auth_modal_card {
    max-width: 490px;
    width: 95%;
    overflow: hidden;
    border-radius: 18px;
    background-color: #ffffff;
}

.auth_modal_header {
    background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%);
    color: #ffffff;
    border-top-left-radius: 16px;
    border-top-right-radius: 16px;
    padding: 16px 22px;
}

.auth_header_brand {
    display: flex;
    align-items: center;
    gap: 10px;
}

.auth_header_icon {
    font-size: 1.45rem;
    line-height: 1;
}

.auth_header_brand h4 {
    margin: 0;
    color: #ffffff;
    font-size: 1.08rem;
    font-weight: 800;
}

.auth_header_brand small {
    display: block;
    color: #c7d2fe;
    font-size: 0.74rem;
    margin-top: 1px;
}

.auth_close_btn {
    color: #cbd5e1;
}

.auth_modal_body {
    padding: 24px 26px 26px;
    max-height: 82vh;
    overflow-y: auto;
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

.auth_label_row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 6px;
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

.auth_hint_inline {
    font-size: 0.72rem;
    color: #64748b;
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
    .auth_two_col,
    .sso_btn_grid {
        grid-template-columns: 1fr;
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

/* Single Sign-In (SSO) Section */
.sso_section {
    margin-bottom: 14px;
}

.sso_label {
    display: flex;
    align-items: center;
    gap: 6px;
    font-size: 0.74rem;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 8px;
}

.sso_btn_grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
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
    padding: 10px 12px;
    font-family: inherit;
    font-size: 0.82rem;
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

.sso_quick_accounts {
    display: flex;
    flex-direction: column;
    gap: 7px;
    margin-bottom: 12px;
}

.btn_sso_quick {
    display: flex;
    align-items: center;
    gap: 10px;
    width: 100%;
    padding: 8px 10px;
    background: #ffffff;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    cursor: pointer;
    font-family: inherit;
    text-align: left;
    transition: all 0.15s ease;
}

.btn_sso_quick:hover {
    border-color: #38bdf8;
    background: #f0f9ff;
}

.demo_avatar_circle {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    color: #ffffff;
    font-size: 0.76rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.sso_quick_text {
    flex: 1;
    min-width: 0;
}

.sso_quick_text strong {
    display: block;
    font-size: 0.83rem;
    color: #0f172a;
}

.sso_quick_text small {
    display: block;
    font-size: 0.72rem;
    color: #64748b;
    overflow: hidden;
    text-overflow: ellipsis;
}

.sso_pill_tag {
    background: #e0e7ff;
    color: #4338ca;
    font-size: 0.68rem;
    font-weight: 800;
    padding: 3px 8px;
    border-radius: 9999px;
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

/* Success Views (Matches Picture 2 + Registration Confirmation) */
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

<script>
    window.IS_LOGGED_IN = <?= json_encode($isUserLoggedIn) ?>;
    window.USER_ROLE = <?= json_encode($currentRole) ?>;

    let authPendingAction = null;
    let activeSsoProvider = 'google';
    let lastRegisteredEmail = '';

    function resetAuthModalViews() {
        const mainBody = document.getElementById('auth_modal_main_body');
        const loginSuccess = document.getElementById('auth_login_success_view');
        const regSuccess = document.getElementById('auth_register_success_view');
        const headerBar = document.querySelector('.auth_modal_header');

        if (mainBody) mainBody.style.display = 'block';
        if (headerBar) headerBar.style.display = 'flex';
        if (loginSuccess) loginSuccess.style.display = 'none';
        if (regSuccess) regSuccess.style.display = 'none';
        clearAuthAlerts();
    }

    function clearAuthAlerts() {
        const err = document.getElementById('auth_modal_error');
        const info = document.getElementById('auth_modal_info');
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
        const err = document.getElementById('auth_modal_error');
        const info = document.getElementById('auth_modal_info');
        if (info) info.style.display = 'none';
        if (err) {
            err.textContent = msg;
            err.style.display = 'block';
        }
    }

    function showAuthInfo(msg) {
        const err = document.getElementById('auth_modal_error');
        const info = document.getElementById('auth_modal_info');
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
            setTimeout(() => document.getElementById('reg_name')?.focus(), 60);
        } else {
            setTimeout(() => document.getElementById('auth_email')?.focus(), 60);
        }
    }

    function openLoginModal(actionPayload = null, initialTab = 'signin') {
        authPendingAction = actionPayload;
        resetAuthModalViews();
        switchAuthTab(initialTab);
        const modal = document.getElementById('auth_login_modal');
        if (modal) modal.classList.add('is_active');
    }

    function closeLoginModal() {
        const modal = document.getElementById('auth_login_modal');
        if (modal) modal.classList.remove('is_active');
    }

    function closeAuthModalOnBackdrop(event) {
        if (event.target.id === 'auth_login_modal') {
            closeLoginModal();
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

    function openSsoPanel(provider) {
        activeSsoProvider = provider || 'google';
        const panel = document.getElementById('sso_inline_panel');
        const badge = document.getElementById('sso_panel_badge');
        if (badge) {
            badge.textContent = provider === 'campus'
                ? 'Guest / University Single Sign-In'
                : 'Google Single Sign-In';
        }
        if (panel) {
            panel.style.display = 'block';
            setTimeout(() => document.getElementById('sso_email_input')?.focus(), 60);
        }
    }

    function closeSsoPanel() {
        const panel = document.getElementById('sso_inline_panel');
        if (panel) panel.style.display = 'none';
    }

    function showLoginSuccessUI(userData) {
        window.IS_LOGGED_IN = true;
        window.USER_ROLE = userData.role || 'customer';

        const mainBody = document.getElementById('auth_modal_main_body');
        const headerBar = document.querySelector('.auth_modal_header');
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

        let targetDestination = 'Guest Portal';
        if (window.USER_ROLE === 'admin') {
            targetDestination = 'Admin Console';
        } else if (authPendingAction && authPendingAction.nextAction === 'checkout') {
            targetDestination = 'Checkout';
        } else if (authPendingAction) {
            targetDestination = 'your reservation';
        }
        if (redirectLabel) {
            redirectLabel.textContent = `Access granted. Redirecting to ${targetDestination}...`;
        }

        if (progressBar) {
            progressBar.style.width = '0%';
            requestAnimationFrame(() => {
                requestAnimationFrame(() => {
                    progressBar.style.width = '100%';
                });
            });
        }

        setTimeout(() => {
            if (authPendingAction) {
                const action = authPendingAction;
                authPendingAction = null;

                if (action.nextAction === 'checkout') {
                    window.location.href = `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(action.roomId)}&check_in=${encodeURIComponent(action.checkIn)}&check_out=${encodeURIComponent(action.checkOut)}&nights=${encodeURIComponent(action.nights)}`;
                    return;
                }
                if (action.nextAction === 'reserve_modal' && typeof openReserveModal === 'function') {
                    closeLoginModal();
                    openReserveModal(action.roomId, action.code, action.name, action.price);
                    return;
                }
                if (action.nextAction === 'cart' && typeof addRoomToFamilyCart === 'function') {
                    closeLoginModal();
                    addRoomToFamilyCart(action.roomId, action.code, action.name, action.price, action.capacity, action.img, action.fallback);
                    return;
                }
                if (action.nextAction === 'cart_checkout' && typeof proceedCartCheckout === 'function') {
                    closeLoginModal();
                    proceedCartCheckout();
                    return;
                }
                if (action.nextAction === 'open_cart' && typeof openCartDrawer === 'function') {
                    closeLoginModal();
                    openCartDrawer();
                    return;
                }
            }

            const loginTarget = new URLSearchParams(window.location.search).get('target');
            if (loginTarget === 'staff' && window.USER_ROLE === 'staff') {
                window.location.href = '/Mini_Project/Homestay/public/staff.php';
                return;
            }
            if (loginTarget === 'admin_timetable' && window.USER_ROLE === 'admin') {
                window.location.href = '/Mini_Project/Homestay/public/admin_timetable.php';
                return;
            }

            if (window.USER_ROLE === 'customer') {
                const urlParams = new URLSearchParams(window.location.search);
                if (urlParams.get('target') === 'resident') {
                    window.location.href = '/Mini_Project/Homestay/public/resident.php';
                    return;
                }
                if (urlParams.get('target') === 'profile') {
                    window.location.href = '/Mini_Project/Homestay/public/profile.php';
                    return;
                }
                window.location.reload();
            } else if (window.USER_ROLE === 'admin') {
                window.location.href = '/Mini_Project/Homestay/public/admin_rooms.php';
            } else {
                window.location.reload();
            }
        }, 1450);
    }

    function showRegisterSuccessPopup(regUser) {
        lastRegisteredEmail = regUser?.email || '';
        const mainBody = document.getElementById('auth_modal_main_body');
        const headerBar = document.querySelector('.auth_modal_header');
        const regSuccess = document.getElementById('auth_register_success_view');
        const nameEl = document.getElementById('reg_success_name_label');
        const emailEl = document.getElementById('reg_success_email_label');

        if (mainBody) mainBody.style.display = 'none';
        if (headerBar) headerBar.style.display = 'none';
        if (nameEl) nameEl.textContent = regUser?.name || 'Guest';
        if (emailEl) emailEl.textContent = regUser?.email || '';
        if (regSuccess) regSuccess.style.display = 'block';
    }

    function proceedToLoginAfterRegister() {
        resetAuthModalViews();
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

    function submitQuickSso(name, email) {
        clearAuthAlerts();
        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'sso_login',
                provider: activeSsoProvider,
                name: name,
                email: email
            })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showLoginSuccessUI(data.user);
            } else {
                showAuthError(data.message || 'Single Sign-In failed.');
            }
        })
        .catch(() => {
            showAuthError('Server connection error during Single Sign-In.');
        });
    }

    function submitCustomSso(event) {
        event.preventDefault();
        clearAuthAlerts();

        const email = (document.getElementById('sso_email_input')?.value || '').trim();
        const name = (document.getElementById('sso_name_input')?.value || '').trim();
        const btn = document.getElementById('btn_sso_submit');

        if (!email) {
            showAuthError('Please enter your SSO email address.');
            return;
        }

        if (btn) btn.disabled = true;

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'sso_login',
                provider: activeSsoProvider,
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
                showAuthError(data.message || 'Single Sign-In failed.');
            }
        })
        .catch(() => {
            if (btn) btn.disabled = false;
            showAuthError('Server connection error during Single Sign-In.');
        });
    }

    function quickDemoLogin(userId) {
        clearAuthAlerts();
        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'demo_login', user_id: userId })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showLoginSuccessUI(data.user);
            } else {
                showAuthError(data.message || 'Login failed');
            }
        })
        .catch(() => {
            showAuthError('Server connection error during login');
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

    function submitRegisterForm(event) {
        event.preventDefault();
        clearAuthAlerts();

        const name = (document.getElementById('reg_name')?.value || '').trim();
        const email = (document.getElementById('reg_email')?.value || '').trim();
        const phoneNum = (document.getElementById('reg_phone')?.value || '').trim();
        const password = document.getElementById('reg_password')?.value || '';
        const confirmPassword = document.getElementById('reg_confirm_password')?.value || '';
        const submitBtn = document.getElementById('btn_reg_submit');
        const submitLabel = document.getElementById('reg_submit_label');

        if (!name || !email || !phoneNum || !password || !confirmPassword) {
            showAuthError('Please fill in all mandatory (*) fields.');
            return;
        }
        if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password) || !/[^A-Za-z0-9]/.test(password)) {
            showAuthError('Password must be at least 8 characters and include letters, numbers, and symbols.');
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
                phone_num: phoneNum,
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

    // Auto-trigger login modal if redirected with ?auth=required
    document.addEventListener('DOMContentLoaded', () => {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('auth') === 'required') {
            const roomId = urlParams.get('room_id');
            const checkIn = urlParams.get('check_in') || urlParams.get('checkin');
            const checkOut = urlParams.get('check_out') || urlParams.get('checkout');
            const nights = urlParams.get('nights') || 3;

            if (roomId) {
                openLoginModal({
                    nextAction: 'checkout',
                    roomId: roomId,
                    checkIn: checkIn,
                    checkOut: checkOut,
                    nights: nights
                });
            } else {
                openLoginModal();
            }
        }
    });
</script>
