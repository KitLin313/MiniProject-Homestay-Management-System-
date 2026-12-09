<?php
    $isUserLoggedIn = !empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true;
    $currentRole = $isUserLoggedIn
        ? strtolower(trim((string)($_SESSION["role"] ?? "customer")))
        : "guest";
    $canMakeReservation = !$isUserLoggedIn || $currentRole === "customer";
?>
<script>
    window.IS_LOGGED_IN = <?= json_encode($isUserLoggedIn) ?>;
    window.USER_ROLE = <?= json_encode($currentRole) ?>;
    window.CAN_MAKE_RESERVATION = <?= json_encode($canMakeReservation) ?>;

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
