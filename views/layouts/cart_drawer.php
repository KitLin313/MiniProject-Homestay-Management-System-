<?php
    $cartRole = (!empty($_SESSION["log_in"]) && $_SESSION["log_in"] === true)
        ? strtolower(trim((string)($_SESSION["role"] ?? "customer")))
        : "guest";
?>
<?php if ($cartRole === "customer" || $cartRole === "guest"): ?>
<!-- =========================================================================
     Shared Multi-Room Family Booking Cart Drawer (Slide-in) & Toast
     Synchronized across Home, Suites & Rates, Guest Portal, and Checkout
     ========================================================================= -->
<div class="cart_drawer_backdrop" id="Cart_drawer_backdrop" onclick="closeCartDrawer()"></div>
<aside class="cart_drawer_panel" id="Cart_drawer_panel" aria-label="Family Booking Cart">
    <div class="cart_drawer_header">
        <h4 class="cart_drawer_title">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="#4f46e5" viewBox="0 0 16 16">
                <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .491.592l-1.5 8A.5.5 0 0 1 13 12H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5M3.102 4l1.313 7h8.17l1.313-7zM5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2m7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2"/>
            </svg>
            Family Booking Cart
            <span class="cart_drawer_pill" id="Cart_drawer_badge">0</span>
        </h4>
        <button type="button" class="cart_drawer_close" onclick="closeCartDrawer()" title="Close cart">&times;</button>
    </div>

    <!-- Scrollable Items Area -->
    <div class="cart_drawer_body" id="Cart_drawer_items">
        <!-- Rendered dynamically by BookingCart -->
    </div>

    <!-- Cart Summary & Checkout Footer -->
    <div class="cart_drawer_footer" id="Cart_drawer_footer">
        <div class="cart_summary_line">
            <span>Combined Accommodation Subtotal:</span>
            <strong id="cart_subtotal_display">RM 0.00</strong>
        </div>
        <div class="cart_summary_line">
            <span>Service Tax (6% SST):</span>
            <strong id="cart_tax_display">RM 0.00</strong>
        </div>
        <div class="cart_grand_total_box">
            <div>
                <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700; display: block;">Overall Grand Total</span>
                <span class="cart_grand_total_amount" id="cart_total_display">RM 0.00</span>
            </div>
            <span style="background: #eef2ff; color: #4f46e5; font-size: 0.74rem; font-weight: 700; padding: 4px 8px; border-radius: 6px;">Best Rate</span>
        </div>

        <button type="button" class="btn_cart_checkout" onclick="proceedCartCheckout()">
            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2zm2-1a1 1 0 0 0-1 1v1h14V4a1 1 0 0 0-1-1zm13 4H1v5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1z"/>
            </svg>
            Book All Rooms (Checkout)
        </button>
        <button type="button" class="btn_cart_clear" onclick="clearCart()">Clear Family Cart</button>
    </div>
</aside>

<!-- Floating Toast Notification -->
<div class="cart_toast" id="Cart_toast">
    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="#10b981" viewBox="0 0 16 16">
        <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0m-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
    </svg>
    <span id="Cart_toast_msg">Added to Family Cart!</span>
</div>
<?php endif; ?>
