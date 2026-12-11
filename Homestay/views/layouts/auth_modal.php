<?php
    $isUserLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $currentRole = $isUserLoggedIn
        ? strtolower(trim((string)($_SESSION["role"] ?? "customer")))
        : "guest";
    $canMakeReservation = !$isUserLoggedIn || $currentRole === "customer";

    $customerSetupStatus = [
        'ready' => true,
        'missing_phone' => false,
        'must_change_password' => false,
        'title' => '',
        'message' => ''
    ];
    if ($isUserLoggedIn && $currentRole === "customer" && !empty($_SESSION["user_id"])) {
        require_once(__DIR__ . "/../../config/db/database.php");
        require_once(__DIR__ . "/../../app/helper/SchemaHelper.php");
        $setupUserId = SchemaHelper::normalizeUserId($_SESSION["user_id"], '');
        if (isset($conn) && $conn instanceof mysqli && $setupUserId !== '') {
            $customerSetupStatus = SchemaHelper::getReservationSetupStatus($conn, $setupUserId);
        }
    }
    $pagesWithSwalLoaded = ['checkout', 'resident', 'admin_reservations', 'admin_payments', 'admin_mc', 'profile'];
    $needsSwalInFooter = empty($customerSetupStatus['ready']) && !in_array((string)($currentPage ?? ''), $pagesWithSwalLoaded, true);
?>
<?php if ($needsSwalInFooter): ?>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11.26.26"></script>
<?php endif; ?>
<script>
    window.IS_LOGGED_IN = <?= json_encode($isUserLoggedIn) ?>;
    window.USER_ROLE = <?= json_encode($currentRole) ?>;
    window.CAN_MAKE_RESERVATION = <?= json_encode($canMakeReservation) ?>;
    window.CUSTOMER_SETUP_STATUS = <?= json_encode($customerSetupStatus) ?>;

    window.ensureCustomerBookingReady = function () {
        const st = window.CUSTOMER_SETUP_STATUS || { ready: true };
        if (!window.IS_LOGGED_IN || String(window.USER_ROLE || '').toLowerCase() !== 'customer' || st.ready) {
            return true;
        }
        const profileUrl = '/Mini_Project/Homestay/public/profile.php?setup_required=1';
        if (window.Swal) {
            Swal.fire({
                icon: 'warning',
                title: st.title || 'Complete Account Setup First',
                text: st.message || 'Before making a reservation, please update your phone number and change your temporary password in My Profile.',
                showCancelButton: true,
                confirmButtonText: 'Go to My Profile',
                cancelButtonText: 'Later',
                confirmButtonColor: '#4f46e5',
                cancelButtonColor: '#64748b',
                reverseButtons: true
            }).then(result => {
                if (result && result.isConfirmed) {
                    window.location.href = profileUrl;
                }
            });
        } else if (window.confirm(`${st.title || 'Complete Account Setup First'}\n\n${st.message || 'Please update your phone number and temporary password in My Profile before booking.'}\n\nOpen My Profile now?`)) {
            window.location.href = profileUrl;
        }
        return false;
    };

    /**
     * Redirect guests to the dedicated Sign In page instead of opening a pop-up modal.
     * Preserves any pending reservation/cart action in sessionStorage so it resumes after login.
     */
    function openLoginModal(actionPayload = null, initialTab = 'signin') {
        try {
            if (actionPayload) {
                sessionStorage.setItem('ghs_pending_auth_action', JSON.stringify(actionPayload));
                sessionStorage.setItem('ghs_pending_return_url', window.location.href);
            } else {
                sessionStorage.removeItem('ghs_pending_auth_action');
                sessionStorage.removeItem('ghs_pending_return_url');
            }
        } catch (e) {}

        const params = new URLSearchParams();
        if (initialTab === 'register') {
            params.set('tab', 'register');
        }
        if (!actionPayload) {
            const currentPath = window.location.pathname + window.location.search;
            if (currentPath.indexOf('/Mini_Project/Homestay/') === 0 && currentPath.indexOf('login.php') === -1) {
                params.set('redirect', currentPath);
            }
        }
        const qs = params.toString();
        window.location.href = '/Mini_Project/Homestay/public/login.php' + (qs ? '?' + qs : '');
    }

    // Resume any pending room/cart action once the user lands back after signing in
    document.addEventListener('DOMContentLoaded', () => {
        if (!window.IS_LOGGED_IN) return;
        try {
            const rawPending = sessionStorage.getItem('ghs_pending_auth_action');
            if (!rawPending) return;
            const action = JSON.parse(rawPending);
            sessionStorage.removeItem('ghs_pending_auth_action');
            sessionStorage.removeItem('ghs_pending_return_url');

            if (String(window.USER_ROLE || '').toLowerCase() !== 'customer') return;
            if (!action || !action.nextAction) return;
            if ((action.nextAction === 'reserve_modal' || action.nextAction === 'cart_checkout') && !window.ensureCustomerBookingReady()) {
                return;
            }

            if (action.nextAction === 'reserve_modal' && typeof openReserveModal === 'function') {
                openReserveModal(action.roomId, action.code, action.name, action.price);
            } else if (action.nextAction === 'cart' && typeof addRoomToFamilyCart === 'function') {
                addRoomToFamilyCart(action.roomId, action.code, action.name, action.price, action.capacity, action.img, action.fallback);
            } else if (action.nextAction === 'cart_checkout' && typeof proceedCartCheckout === 'function') {
                proceedCartCheckout();
            } else if (action.nextAction === 'open_cart' && typeof openCartDrawer === 'function') {
                openCartDrawer();
            }
        } catch (e) {}
    });
</script>
