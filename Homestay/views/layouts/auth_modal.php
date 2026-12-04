<?php
    $isUserLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $currentRole = $_SESSION["role"] ?? ($isUserLoggedIn ? "customer" : "guest");
?>

<!-- =========================================================================
     Interactive Modal: Guest Login & Authentication Prompt
     ========================================================================= -->
<div class="room_modal_overlay" id="auth_login_modal" onclick="closeAuthModalOnBackdrop(event)">
    <div class="room_modal_card" style="max-width: 480px; width: 95%;">
        <div class="modal_header" style="background: linear-gradient(135deg, #1e1b4b 0%, #312e81 100%); color: #ffffff; border-top-left-radius: 14px; border-top-right-radius: 14px;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span style="font-size: 1.3rem;">🏨</span>
                <h4 style="margin: 0; color: #ffffff; font-size: 1.15rem; font-weight: 800;">Sign In to Reserve</h4>
            </div>
            <button type="button" class="modal_close_btn" onclick="closeLoginModal()" style="color: #cbd5e1;" aria-label="Close modal">&times;</button>
        </div>

        <div class="modal_body" style="padding: 24px;">
            <!-- Informational Prompt Banner -->
            <div style="background-color: #eef2ff; border: 1px solid #c7d2fe; border-radius: 10px; padding: 12px 14px; margin-bottom: 20px; font-size: 0.85rem; color: #3730a3; line-height: 1.45;">
                <div style="font-weight: 700; display: flex; align-items: center; gap: 6px; margin-bottom: 4px;">
                    <i class="fas fa-circle-info"></i> Customer Sign-In Required
                </div>
                Guests can explore suites and rates freely. Please sign in to finalize your reservation or add rooms to your cart.
            </div>

            <!-- Error message container (hidden by default) -->
            <div id="auth_modal_error" style="display: none; background: #fef2f2; border: 1.5px solid #f87171; border-radius: 8px; padding: 10px 14px; margin-bottom: 16px; font-size: 0.82rem; color: #991b1b;"></div>

            <!-- Quick Demo One-Click Sign In -->
            <div style="margin-bottom: 20px;">
                <span style="display: block; font-size: 0.76rem; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 8px;">
                    <i class="fas fa-wand-magic-sparkles" style="color: #eab308; margin-right: 4px;"></i> Quick Demo Customer Login:
                </span>
                <div style="display: flex; flex-direction: column; gap: 8px;">
                    <button type="button" class="btn_demo_auth" onclick="quickDemoLogin('U004')">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <div class="demo_avatar_circle" style="background:#4f46e5;">AJ</div>
                            <div style="text-align: left;">
                                <strong style="display: block; font-size: 0.85rem; color: #0f172a;">Alice Johnson</strong>
                                <small style="color: #64748b; font-size: 0.72rem;">alice.j@gmail.com (Traveler Customer)</small>
                            </div>
                        </div>
                        <i class="fas fa-arrow-right" style="color: #4f46e5; font-size: 0.85rem;"></i>
                    </button>

                    <button type="button" class="btn_demo_auth" onclick="quickDemoLogin('U005')">
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <div class="demo_avatar_circle" style="background:#059669;">MF</div>
                            <div style="text-align: left;">
                                <strong style="display: block; font-size: 0.85rem; color: #0f172a;">Muhammad Fikri</strong>
                                <small style="color: #64748b; font-size: 0.72rem;">fikri.m@yahoo.com (Traveler Customer)</small>
                            </div>
                        </div>
                        <i class="fas fa-arrow-right" style="color: #059669; font-size: 0.85rem;"></i>
                    </button>
                </div>
            </div>

            <div style="position: relative; text-align: center; margin: 18px 0;">
                <hr style="border: 0; border-top: 1px solid #e2e8f0; margin: 0;">
                <span style="position: absolute; top: -10px; left: 50%; transform: translateX(-50%); background: #ffffff; padding: 0 10px; font-size: 0.72rem; color: #94a3b8; font-weight: 700; text-transform: uppercase;">or sign in with password</span>
            </div>

            <!-- Standard Login Form -->
            <form id="auth_modal_form" onsubmit="submitAuthLoginForm(event)">
                <div style="margin-bottom: 14px;">
                    <label for="auth_email" style="display: block; font-size: 0.78rem; font-weight: 700; color: #475569; margin-bottom: 4px;">Email Address</label>
                    <input type="email" id="auth_email" class="search_date_input" placeholder="e.g. alice.j@gmail.com" value="alice.j@gmail.com" required style="width: 100%;">
                </div>

                <div style="margin-bottom: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                        <label for="auth_password" style="font-size: 0.78rem; font-weight: 700; color: #475569;">Password</label>
                        <small style="font-size: 0.7rem; color: #64748b;">(Demo: <code>Alice@Pass1234</code>)</small>
                    </div>
                    <input type="password" id="auth_password" class="search_date_input" value="Alice@Pass1234" placeholder="Enter password" required style="width: 100%;">
                </div>

                <button type="submit" id="btn_auth_submit" class="btn_search_submit" style="width: 100%; padding: 11px;">
                    <i class="fas fa-arrow-right-to-bracket"></i>
                    <span id="auth_submit_label">Sign In &amp; Continue</span>
                </button>
            </form>
        </div>
    </div>
</div>

<style>
.btn_demo_auth {
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #ffffff;
    border: 1.5px solid #e2e8f0;
    border-radius: 10px;
    padding: 10px 14px;
    cursor: pointer;
    font-family: inherit;
    transition: all 0.2s ease;
    width: 100%;
}
.btn_demo_auth:hover {
    border-color: #818cf8;
    background-color: #f8fafc;
    transform: translateY(-1px);
    box-shadow: 0 2px 6px rgba(0,0,0,0.05);
}
.demo_avatar_circle {
    width: 32px;
    height: 32px;
    border-radius: 50%;
    color: #ffffff;
    font-size: 0.78rem;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
</style>

<script>
    // Global User State
    window.IS_LOGGED_IN = <?= json_encode($isUserLoggedIn) ?>;
    window.USER_ROLE = <?= json_encode($currentRole) ?>;

    let authPendingAction = null;

    function openLoginModal(actionPayload = null) {
        authPendingAction = actionPayload;
        const modal = document.getElementById('auth_login_modal');
        const err = document.getElementById('auth_modal_error');
        if (err) err.style.display = 'none';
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

    function handleAuthSuccess(userData) {
        window.IS_LOGGED_IN = true;
        window.USER_ROLE = userData.role || 'customer';
        closeLoginModal();

        if (typeof showToast === 'function') {
            showToast(`Signed in as ${userData.name}! Resuming your reservation...`, 'success');
        }

        // Resume whatever reservation action the guest was performing
        if (authPendingAction) {
            const action = authPendingAction;
            authPendingAction = null;

            if (action.nextAction === 'checkout') {
                setTimeout(() => {
                    window.location.href = `/Mini_Project/Homestay/public/checkout.php?room_id=${encodeURIComponent(action.roomId)}&check_in=${encodeURIComponent(action.checkIn)}&check_out=${encodeURIComponent(action.checkOut)}&nights=${encodeURIComponent(action.nights)}`;
                }, 300);
                return;
            } else if (action.nextAction === 'reserve_modal' && typeof openReserveModal === 'function') {
                openReserveModal(action.roomId, action.code, action.name, action.price);
                return;
            } else if (action.nextAction === 'cart' && typeof addRoomToFamilyCart === 'function') {
                addRoomToFamilyCart(action.roomId, action.code, action.name, action.price, action.capacity, action.img, action.fallback);
                return;
            } else if (action.nextAction === 'cart_checkout' && typeof proceedCartCheckout === 'function') {
                proceedCartCheckout();
                return;
            } else if (action.nextAction === 'open_cart' && typeof openCartDrawer === 'function') {
                openCartDrawer();
                return;
            }
        }

        // If no pending action, reload to update the header
        setTimeout(() => {
            window.location.reload();
        }, 300);
    }

    function quickDemoLogin(userId) {
        const btnSubmit = document.getElementById('btn_auth_submit');
        const err = document.getElementById('auth_modal_error');
        if (err) err.style.display = 'none';

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'demo_login', user_id: userId })
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                handleAuthSuccess(data.user);
            } else {
                if (err) {
                    err.textContent = data.message || 'Login failed';
                    err.style.display = 'block';
                }
            }
        })
        .catch(e => {
            if (err) {
                err.textContent = 'Server connection error during login';
                err.style.display = 'block';
            }
        });
    }

    function submitAuthLoginForm(event) {
        event.preventDefault();
        const email = document.getElementById('auth_email').value;
        const password = document.getElementById('auth_password').value;
        const err = document.getElementById('auth_modal_error');
        const submitLabel = document.getElementById('auth_submit_label');

        if (err) err.style.display = 'none';
        if (submitLabel) submitLabel.textContent = 'Authenticating...';

        fetch('/Mini_Project/Homestay/public/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'login', email: email, password: password })
        })
        .then(res => res.json())
        .then(data => {
            if (submitLabel) submitLabel.textContent = 'Sign In & Continue';
            if (data.status === 'success') {
                handleAuthSuccess(data.user);
            } else {
                if (err) {
                    err.textContent = data.message || 'Invalid email or password';
                    err.style.display = 'block';
                }
            }
        })
        .catch(e => {
            if (submitLabel) submitLabel.textContent = 'Sign In & Continue';
            if (err) {
                err.textContent = 'Authentication request failed. Please retry.';
                err.style.display = 'block';
            }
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
