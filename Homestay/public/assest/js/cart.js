/**
 * Shared Multi-Room Family Booking Cart Engine
 * Synchronizes cart items, check-in date, badge count, and drawer UI
 * across Home, Suites & Rates, Guest Portal, and Checkout.
 */
(function () {
    const CART_STORAGE_KEY = 'gh_booking_cart';
    const CHECKIN_STORAGE_KEY = 'gh_cart_checkin';
    let toastTimer = null;

    function formatLocalYmd(dateObj) {
        const y = dateObj.getFullYear();
        const m = String(dateObj.getMonth() + 1).padStart(2, '0');
        const d = String(dateObj.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function getCartDateOffset(offsetDays = 1) {
        const d = new Date();
        d.setHours(0, 0, 0, 0);
        d.setDate(d.getDate() + offsetDays);
        return formatLocalYmd(d);
    }

    function formatCartDateDisplay(dateStr) {
        if (!dateStr) return '';
        const parts = String(dateStr).split('-');
        if (parts.length < 3) return dateStr;
        const d = new Date(parts[0], parts[1] - 1, parts[2]);
        return d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
    }

    function calcCartCheckOutDate(checkInStr, nights) {
        const parts = String(checkInStr || getCartDateOffset(1)).split('-');
        if (parts.length < 3) return getCartDateOffset(4);
        const d = new Date(Number(parts[0]), Number(parts[1]) - 1, Number(parts[2]));
        d.setDate(d.getDate() + (parseInt(nights, 10) || 3));
        return formatLocalYmd(d);
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function deriveRoomId(item) {
        if (item.roomId) return String(item.roomId).trim();
        const match = String(item.id || '').match(/(\d+)/);
        return match ? 'R' + match[1] : 'R102';
    }

    function normalizeCartItems(rawItems, fallbackCheckIn) {
        if (!Array.isArray(rawItems)) return [];
        return rawItems
            .filter(item => item && typeof item === 'object' && (item.id || item.roomId))
            .map(item => {
                const nights = Math.max(1, parseInt(item.nights, 10) || 3);
                const checkIn = item.checkIn || fallbackCheckIn || getCartDateOffset(1);
                const rate = parseFloat(item.rate) || 0;
                const roomId = deriveRoomId(item);
                const id = String(item.id || roomId);
                return {
                    ...item,
                    id,
                    roomId,
                    name: String(item.name || id),
                    rate,
                    nights,
                    checkIn,
                    checkOut: calcCartCheckOutDate(checkIn, nights),
                    image: item.image || `/Mini_Project/Homestay/public/assest/images/rooms/room_${roomId.replace(/^R/i, '')}.jpg`
                };
            });
    }

    function readCartFromStorage() {
        const storedCheckIn = localStorage.getItem(CHECKIN_STORAGE_KEY) || getCartDateOffset(1);
        let parsed = [];
        try {
            parsed = JSON.parse(localStorage.getItem(CART_STORAGE_KEY) || '[]');
        } catch (err) {
            parsed = [];
        }
        return {
            globalCheckIn: storedCheckIn,
            items: normalizeCartItems(parsed, storedCheckIn)
        };
    }

    function isBookingRestrictedRole() {
        return Boolean(window.IS_LOGGED_IN && String(window.USER_ROLE || '').toLowerCase() !== 'customer');
    }

    function notifyCustomerOnlyBooking() {
        const msg = 'Only customer accounts can make reservations.';
        if (document.getElementById('Cart_toast')) {
            showToast(msg);
        } else {
            window.alert(msg);
        }
    }

    const BookingCart = {
        items: [],
        globalCheckIn: getCartDateOffset(1),

        init() {
            this.syncFromStorage();
        },

        syncFromStorage() {
            const state = readCartFromStorage();
            this.globalCheckIn = state.globalCheckIn;
            this.items = state.items;
            this.updateBadge();
            this.renderDrawer();
        },

        add(room) {
            if (isBookingRestrictedRole()) {
                notifyCustomerOnlyBooking();
                return;
            }
            this.syncFromStorage();
            const existing = this.items.find(item => item.id === room.id || (room.roomId && item.roomId === room.roomId));
            if (existing) {
                showToast(`${existing.id} is already in your family booking cart!`);
                openCartDrawer();
                return;
            }
            const nights = Math.max(1, parseInt(room.nights, 10) || 3);
            const checkIn = room.checkIn || this.globalCheckIn || getCartDateOffset(1);
            const normalized = normalizeCartItems([{ ...room, nights, checkIn }], checkIn)[0];

            this.globalCheckIn = checkIn;
            this.items.push(normalized);
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Added ${normalized.name} (${normalized.id}) to Family Cart!`);
            openCartDrawer();
        },

        updateNights(roomId, delta) {
            this.syncFromStorage();
            const item = this.items.find(i => i.id === roomId);
            if (item) {
                const currentNights = parseInt(item.nights, 10) || 3;
                const newNights = Math.max(1, currentNights + delta);
                item.nights = newNights;
                item.checkOut = calcCartCheckOutDate(item.checkIn, newNights);
                this.save();
                this.updateBadge();
                this.renderDrawer();
                showToast(`Updated ${item.id} stay to ${newNights} night${newNights > 1 ? 's' : ''}`);
            }
        },

        updateGlobalCheckIn(newDate) {
            if (!newDate) return;
            this.syncFromStorage();
            this.globalCheckIn = newDate;
            this.items.forEach(item => {
                item.checkIn = newDate;
                item.checkOut = calcCartCheckOutDate(newDate, item.nights || 3);
            });
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Check-in date set to ${formatCartDateDisplay(newDate)} for all rooms`);
        },

        moveItem(roomId, direction) {
            this.syncFromStorage();
            const index = this.items.findIndex(i => i.id === roomId);
            if (index < 0) return;
            const targetIndex = index + direction;
            if (targetIndex < 0 || targetIndex >= this.items.length) return;

            const temp = this.items[index];
            this.items[index] = this.items[targetIndex];
            this.items[targetIndex] = temp;

            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Reordered ${temp.id} to position #${targetIndex + 1}`);
        },

        remove(roomId) {
            this.syncFromStorage();
            this.items = this.items.filter(item => item.id !== roomId);
            this.save();
            this.updateBadge();
            this.renderDrawer();
            showToast(`Removed ${roomId} from cart.`);
        },

        clear(silent = false) {
            this.items = [];
            this.save();
            this.updateBadge();
            this.renderDrawer();
            if (!silent) {
                showToast('Family booking cart cleared.');
            }
        },

        getSubtotal() {
            return this.items.reduce((sum, item) => sum + ((parseFloat(item.rate) || 0) * (parseInt(item.nights, 10) || 3)), 0);
        },

        getTax() {
            return Math.round(this.getSubtotal() * 0.06 * 100) / 100;
        },

        getGrandTotal() {
            return Math.round((this.getSubtotal() + this.getTax()) * 100) / 100;
        },

        save() {
            localStorage.setItem(CART_STORAGE_KEY, JSON.stringify(this.items));
            localStorage.setItem(CHECKIN_STORAGE_KEY, this.globalCheckIn);
        },

        updateBadge() {
            const count = this.items.length;
            const headerBadge = document.getElementById('Cart_badge');
            if (headerBadge) {
                headerBadge.textContent = count;
                headerBadge.style.display = count > 0 ? 'inline-flex' : 'none';
            }
            const drawerBadge = document.getElementById('Cart_drawer_badge');
            if (drawerBadge) {
                drawerBadge.textContent = count;
            }
        },

        renderDrawer() {
            const container = document.getElementById('Cart_drawer_items');
            const footer = document.getElementById('Cart_drawer_footer');
            if (!container) return;

            if (this.items.length === 0) {
                container.innerHTML = `
                    <div class="cart_empty_state">
                        <div class="cart_empty_icon">🛒</div>
                        <h5 class="cart_empty_title">Your booking cart is empty</h5>
                        <p class="cart_empty_desc">Browse our suites and click "Add to Family Cart" to book multiple suites for your group.</p>
                        <a href="/Mini_Project/Homestay/public/index.php?page=rooms" class="btn_reserve" style="display: inline-flex; padding: 9px 18px; width: auto; text-decoration: none;">
                            Browse Available Suites
                        </a>
                    </div>
                `;
                if (footer) footer.style.display = 'none';
                return;
            }

            if (footer) footer.style.display = 'flex';

            let html = `
                <div class="cart_dates_bar">
                    <div class="cart_date_field">
                        <i class="fas fa-calendar-day" style="color: #4f46e5;"></i>
                        <span>Check-in:</span>
                        <input type="date" value="${escapeHtml(this.globalCheckIn)}" min="${getCartDateOffset(0)}" onchange="BookingCart.updateGlobalCheckIn(this.value)">
                    </div>
                    <span class="cart_date_hint"><i class="fas fa-pen me-1"></i>Change dates or nights</span>
                </div>
            `;

            this.items.forEach((item, index) => {
                const nights = item.nights || 3;
                const subtotal = item.rate * nights;
                const checkInDisp = formatCartDateDisplay(item.checkIn);
                const checkOutDisp = formatCartDateDisplay(item.checkOut);
                const safeIdAttr = escapeHtml(item.id).replace(/&#39;/g, "\\'");

                html += `
                    <div class="cart_item_card">
                        <img src="${escapeHtml(item.image)}" alt="${escapeHtml(item.name)}" class="cart_item_thumb" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=200&q=80';">
                        <div class="cart_item_info">
                            <div style="display: flex; justify-content: space-between; align-items: baseline;">
                                <span class="cart_item_badge">${escapeHtml(item.id)}</span>
                                <span class="cart_item_price">RM ${subtotal.toFixed(2)}</span>
                            </div>
                            <h6 class="cart_item_title">${escapeHtml(item.name)}</h6>
                            <div class="cart_item_meta" style="color: #475569;">
                                <i class="fas fa-calendar-alt" style="font-size: 0.7rem; color: #4f46e5;"></i> ${escapeHtml(checkInDisp)} &rarr; ${escapeHtml(checkOutDisp)}
                            </div>
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 4px;">
                                <span style="font-size: 0.72rem; color: #64748b;">RM ${item.rate.toFixed(2)}/night</span>
                                <div class="cart_nights_stepper">
                                    <span class="stepper_label">Stay:</span>
                                    <button type="button" class="btn_stepper" onclick="BookingCart.updateNights('${safeIdAttr}', -1)" title="Decrease 1 night" ${nights <= 1 ? 'disabled' : ''}>&minus;</button>
                                    <span class="stepper_val">${nights} Night${nights > 1 ? 's' : ''}</span>
                                    <button type="button" class="btn_stepper" onclick="BookingCart.updateNights('${safeIdAttr}', 1)" title="Increase 1 night">&plus;</button>
                                </div>
                            </div>
                        </div>
                        <div class="cart_item_actions">
                            <button type="button" class="cart_item_remove" onclick="BookingCart.remove('${safeIdAttr}')" title="Remove Room">&times;</button>
                            <button type="button" class="btn_cart_reorder" onclick="BookingCart.moveItem('${safeIdAttr}', -1)" title="Move up in order" ${index === 0 ? 'disabled' : ''}>
                                <i class="fas fa-chevron-up"></i>
                            </button>
                            <button type="button" class="btn_cart_reorder" onclick="BookingCart.moveItem('${safeIdAttr}', 1)" title="Move down in order" ${index === this.items.length - 1 ? 'disabled' : ''}>
                                <i class="fas fa-chevron-down"></i>
                            </button>
                        </div>
                    </div>
                `;
            });

            container.innerHTML = html;

            const subtotalEl = document.getElementById('cart_subtotal_display');
            const taxEl = document.getElementById('cart_tax_display');
            const totalEl = document.getElementById('cart_total_display');

            if (subtotalEl) subtotalEl.textContent = `RM ${this.getSubtotal().toFixed(2)}`;
            if (taxEl) taxEl.textContent = `RM ${this.getTax().toFixed(2)}`;
            if (totalEl) totalEl.textContent = `RM ${this.getGrandTotal().toFixed(2)}`;
        }
    };

    function addRoomToFamilyCart(roomId, code, name, rate, capacity, img, fallback) {
        if (isBookingRestrictedRole()) {
            notifyCustomerOnlyBooking();
            return;
        }
        if (!window.IS_LOGGED_IN && typeof openLoginModal === 'function') {
            openLoginModal({
                nextAction: 'cart',
                roomId: roomId,
                code: code,
                name: name,
                price: parseFloat(rate),
                capacity: capacity,
                img: img,
                fallback: fallback
            });
            return;
        }

        const topCin = document.getElementById('filter_checkin')?.value || BookingCart.globalCheckIn || getCartDateOffset(1);
        const topCout = document.getElementById('filter_checkout')?.value;
        let nights = 3;
        if (topCin && topCout) {
            const diff = (new Date(topCout).getTime() - new Date(topCin).getTime()) / (1000 * 3600 * 24);
            if (diff > 0) nights = Math.round(diff);
        }

        BookingCart.add({
            id: code,
            roomId: roomId,
            name: name,
            rate: parseFloat(rate),
            capacity: capacity,
            checkIn: topCin,
            checkOut: topCout || calcCartCheckOutDate(topCin, nights),
            nights: nights,
            image: img || fallback
        });
    }

    function openCartDrawer() {
        BookingCart.syncFromStorage();
        const backdrop = document.getElementById('Cart_drawer_backdrop');
        const panel = document.getElementById('Cart_drawer_panel');
        if (backdrop && panel) {
            backdrop.classList.add('is_open');
            panel.classList.add('is_open');
        }
    }

    function closeCartDrawer() {
        const backdrop = document.getElementById('Cart_drawer_backdrop');
        const panel = document.getElementById('Cart_drawer_panel');
        if (backdrop && panel) {
            backdrop.classList.remove('is_open');
            panel.classList.remove('is_open');
        }
    }

    function clearCart() {
        BookingCart.clear();
    }

    function proceedCartCheckout() {
        if (isBookingRestrictedRole()) {
            closeCartDrawer();
            notifyCustomerOnlyBooking();
            return;
        }
        BookingCart.syncFromStorage();
        if (BookingCart.items.length === 0) {
            showToast('Your booking cart is empty.');
            return;
        }
        if (!window.IS_LOGGED_IN && typeof openLoginModal === 'function') {
            closeCartDrawer();
            openLoginModal({
                nextAction: 'cart_checkout'
            });
            return;
        }
        if (typeof window.ensureCustomerBookingReady === 'function' && !window.ensureCustomerBookingReady()) {
            closeCartDrawer();
            return;
        }
        showToast(`Proceeding to multi-room family checkout for ${BookingCart.items.length} suites...`, 'info');

        const roomIds = BookingCart.items.map(i => deriveRoomId(i));
        const nights = BookingCart.items[0]?.nights || 3;
        const checkIn = BookingCart.globalCheckIn || BookingCart.items[0]?.checkIn || getCartDateOffset(1);

        setTimeout(() => {
            window.location.href = `/Mini_Project/Homestay/public/checkout.php?multi=true&rooms=${encodeURIComponent(roomIds.join(','))}&nights=${encodeURIComponent(nights)}&check_in=${encodeURIComponent(checkIn)}`;
        }, 400);
    }

    function attachHeaderCartTrigger() {
        const cartButtons = document.querySelectorAll('.cart');
        cartButtons.forEach(btn => {
            if (btn.dataset.cartBound === '1') return;
            btn.dataset.cartBound = '1';
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                openCartDrawer();
            });
        });
    }

    function showToast(message) {
        const toast = document.getElementById('Cart_toast');
        const toastMsg = document.getElementById('Cart_toast_msg');
        if (toast && toastMsg) {
            toastMsg.textContent = message;
            toast.classList.add('is_visible');
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(() => {
                toast.classList.remove('is_visible');
            }, 3200);
        }
    }

    window.getCartDateOffset = getCartDateOffset;
    window.formatCartDateDisplay = formatCartDateDisplay;
    window.calcCartCheckOutDate = calcCartCheckOutDate;
    window.BookingCart = BookingCart;
    window.addRoomToFamilyCart = addRoomToFamilyCart;
    window.openCartDrawer = openCartDrawer;
    window.closeCartDrawer = closeCartDrawer;
    window.clearCart = clearCart;
    window.proceedCartCheckout = proceedCartCheckout;
    window.attachHeaderCartTrigger = attachHeaderCartTrigger;
    window.showToast = showToast;

    function initSharedCart() {
        BookingCart.init();
        attachHeaderCartTrigger();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initSharedCart);
    } else {
        initSharedCart();
    }

    window.addEventListener('storage', (event) => {
        if (event.key === CART_STORAGE_KEY || event.key === CHECKIN_STORAGE_KEY || event.key === null) {
            BookingCart.syncFromStorage();
        }
    });

    window.addEventListener('pageshow', () => {
        BookingCart.syncFromStorage();
    });

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            BookingCart.syncFromStorage();
        }
    });
})();
