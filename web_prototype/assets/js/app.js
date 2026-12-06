/**
 * Golden Homestay — Web Reservation & Management System
 * Interactive UI Engine & Business Prototype Controllers
 */

// Predefined Facilities Catalog (matches FACILITIES: facility_id, facility_name, category)
const FacilitiesCatalog = [
  // Climate & Comfort
  { id: 1, name: "Air Conditioning (Inverter)", category: "climate", icon: "fa-wind" },
  { id: 2, name: "King / Queen Size Bed", category: "climate", icon: "fa-bed" },
  { id: 3, name: "Wardrobe & Clothes Hangers", category: "climate", icon: "fa-shirt" },
  { id: 4, name: "Ceiling Fan", category: "climate", icon: "fa-fan" },
  { id: 5, name: "Blackout Window Curtains", category: "climate", icon: "fa-cloud-moon" },

  // Tech & Media
  { id: 6, name: "High-Speed Wi-Fi (500Mbps)", category: "tech", icon: "fa-wifi" },
  { id: 7, name: "55\" 4K Smart TV with Netflix", category: "tech", icon: "fa-tv" },
  { id: 8, name: "Work Desk & Ergonomic Chair", category: "tech", icon: "fa-laptop" },
  { id: 9, name: "Keyless Smart Card Lock", category: "tech", icon: "fa-fingerprint" },
  { id: 10, name: "Universal Power Sockets", category: "tech", icon: "fa-plug" },

  // Bathroom & Sanitation
  { id: 11, name: "Attached Private Bathroom", category: "bath", icon: "fa-bath" },
  { id: 12, name: "Instant Hot Water Shower", category: "bath", icon: "fa-shower" },
  { id: 13, name: "Bidet Toilet Spray", category: "bath", icon: "fa-toilet" },
  { id: 14, name: "Ionic Hairdryer", category: "bath", icon: "fa-wind" },
  { id: 15, name: "Organic Toiletries & Towels", category: "bath", icon: "fa-pump-soap" },

  // Kitchen & Dining
  { id: 16, name: "Refrigerator & Freezer", category: "kitchen", icon: "fa-temperature-low" },
  { id: 17, name: "Microwave Oven", category: "kitchen", icon: "fa-circle-dot" },
  { id: 18, name: "Electric Kettle & Tea Set", category: "kitchen", icon: "fa-mug-hot" },
  { id: 19, name: "Kitchenette with Induction Stove", category: "kitchen", icon: "fa-fire-burner" },
  { id: 20, name: "Washing Machine & Dryer", category: "kitchen", icon: "fa-soap" },

  // Safety & Services
  { id: 21, name: "Smoke & Carbon Detector", category: "safety", icon: "fa-shield-halved" },
  { id: 22, name: "Fire Extinguisher", category: "safety", icon: "fa-fire-extinguisher" },
  { id: 23, name: "First Aid Safety Kit", category: "safety", icon: "fa-kit-medical" },
  { id: 24, name: "Free Reserved Parking Lot", category: "safety", icon: "fa-square-parking" }
];

// Selected Facilities for Room Creation
let selectedFacilityIds = [1, 2, 6, 7, 11, 12, 16];

// Global Application State (matches ERD schema: USERS, CUSTOMERS, ROOMS, ROOM_RESERVATIONS, PAYMENTS)
const AppState = {
  currentRole: localStorage.getItem('hostel_role') || 'guest',
  timerMinutes: 14,
  timerSeconds: 59,
  timerInterval: null,
  activeBooking: {
    ref: 'GHS-2026-0891',
    room: 'Room A-101',
    roomType: 'Deluxe Suite with Balcony',
    checkIn: '2026-11-15',
    checkOut: '2026-11-18',
    durationNights: 3,
    nightlyRate: 180,
    subtotal: 540,
    serviceTaxRate: 0.06, // 6% Service Tax
    taxes: 32.40,
    grandTotal: 572.40,
    status: 'Confirmed',
    paymentMethod: 'Credit Card (Visa •••• 8821)',
    dateChangeRequest: null
  },
  userProfile: {
    name: 'Alex Tan Wei Sheng',
    email: 'resident@goldenhomestay.com',
    phone: '+60 12-987 6543',
    idNumber: '950412-10-5831 / PASSPORT A882910',
    guestType: 'Vacation Passenger & Traveler'
  }
};

// Set User Role Simulation
function setRole(role) {
  AppState.currentRole = role;
  localStorage.setItem('hostel_role', role);
  
  document.querySelectorAll('.btn-role').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.role === role);
  });

  showToast(`Switched active perspective to: ${role.toUpperCase()}`, 'info');
}

// Toast notification helper
function showToast(message, type = 'success') {
  let toastContainer = document.getElementById('toast-container');
  if (!toastContainer) {
    toastContainer = document.createElement('div');
    toastContainer.id = 'toast-container';
    toastContainer.className = 'position-fixed bottom-0 end-0 p-3';
    toastContainer.style.zIndex = '9999';
    document.body.appendChild(toastContainer);
  }

  const bgClass = type === 'success' ? 'bg-success' : type === 'info' ? 'bg-primary' : type === 'warning' ? 'bg-warning' : 'bg-danger';
  const icon = type === 'success' ? 'fa-check-circle' : type === 'info' ? 'fa-info-circle' : type === 'warning' ? 'fa-exclamation-triangle' : 'fa-times-circle';

  const toastEl = document.createElement('div');
  toastEl.className = `toast align-items-center text-white ${bgClass} border-0 show mb-2 shadow`;
  toastEl.setAttribute('role', 'alert');
  toastEl.innerHTML = `
    <div class="d-flex">
      <div class="toast-body d-flex align-items-center gap-2">
        <i class="fas ${icon}"></i>
        <span>${message}</span>
      </div>
      <button type="button" class="btn-close btn-close-white me-2 m-auto" onclick="this.parentElement.parentElement.remove()"></button>
    </div>
  `;
  toastContainer.appendChild(toastEl);
  setTimeout(() => toastEl.remove(), 4500);
}

// Dynamic QR Code Generator for Canvas
function generateQRCode(canvasId, text) {
  const canvas = document.getElementById(canvasId);
  if (!canvas) return;
  const ctx = canvas.getContext('2d');
  const size = canvas.width;
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(0, 0, size, size);

  let hash = 0;
  for (let i = 0; i < text.length; i++) {
    hash = (hash << 5) - hash + text.charCodeAt(i);
    hash |= 0;
  }

  const modules = 25;
  const cellSize = Math.floor(size / modules);
  ctx.fillStyle = '#0f172a';

  function drawCorner(x, y) {
    ctx.fillRect(x * cellSize, y * cellSize, 7 * cellSize, 7 * cellSize);
    ctx.fillStyle = '#ffffff';
    ctx.fillRect((x + 1) * cellSize, (y + 1) * cellSize, 5 * cellSize, 5 * cellSize);
    ctx.fillStyle = '#0f172a';
    ctx.fillRect((x + 2) * cellSize, (y + 2) * cellSize, 3 * cellSize, 3 * cellSize);
  }

  drawCorner(1, 1);
  drawCorner(modules - 8, 1);
  drawCorner(1, modules - 8);

  let seed = Math.abs(hash);
  for (let r = 0; r < modules; r++) {
    for (let c = 0; c < modules; c++) {
      if ((r < 9 && c < 9) || (r < 9 && c >= modules - 9) || (r >= modules - 9 && c < 9)) {
        continue;
      }
      seed = (seed * 9301 + 49297) % 233280;
      if (seed / 233280 > 0.45) {
        ctx.fillRect(c * cellSize, r * cellSize, cellSize - 0.5, cellSize - 0.5);
      }
    }
  }

  const centerBox = 6 * cellSize;
  const centerPos = Math.floor((size - centerBox) / 2);
  ctx.fillStyle = '#ffffff';
  ctx.fillRect(centerPos, centerPos, centerBox, centerBox);
  ctx.fillStyle = '#d97706'; // Golden accent
  ctx.fillRect(centerPos + 3, centerPos + 3, centerBox - 6, centerBox - 6);
  ctx.fillStyle = '#ffffff';
  ctx.font = 'bold 12px sans-serif';
  ctx.textAlign = 'center';
  ctx.textBaseline = 'middle';
  ctx.fillText('GH', size / 2, size / 2);
}

// Payment Countdown Timer
function startPaymentTimer(displayElementId) {
  const display = document.getElementById(displayElementId);
  if (!display) return;

  if (AppState.timerInterval) clearInterval(AppState.timerInterval);

  AppState.timerInterval = setInterval(() => {
    if (AppState.timerSeconds === 0) {
      if (AppState.timerMinutes === 0) {
        clearInterval(AppState.timerInterval);
        display.innerHTML = '<span class="text-danger">EXPIRED</span>';
        showToast('Payment window has expired. Please re-generate QR.', 'danger');
        return;
      }
      AppState.timerMinutes--;
      AppState.timerSeconds = 59;
    } else {
      AppState.timerSeconds--;
    }

    const min = String(AppState.timerMinutes).padStart(2, '0');
    const sec = String(AppState.timerSeconds).padStart(2, '0');
    display.textContent = `${min}:${sec}`;
  }, 1000);
}

// Switch Payment Method (Card vs QR)
function switchPaymentMethod(method) {
  const cardSection = document.getElementById('card-payment-panel');
  const qrSection = document.getElementById('qr-payment-panel');
  const optCard = document.getElementById('opt-card');
  const optQR = document.getElementById('opt-qr');

  if (method === 'card') {
    if (cardSection) cardSection.classList.remove('d-none');
    if (qrSection) qrSection.classList.add('d-none');
    if (optCard) optCard.classList.add('active');
    if (optQR) optQR.classList.remove('active');
  } else {
    if (cardSection) cardSection.classList.add('d-none');
    if (qrSection) qrSection.classList.remove('d-none');
    if (optCard) optCard.classList.remove('active');
    if (optQR) optQR.classList.add('active');
    generateQRCode('checkout-qr-canvas', 'DUITNOW-GOLDEN-HOMESTAY:REF-GHS-2026-0891:TOTAL');
    startPaymentTimer('checkout-qr-timer');
  }
}

// Execute Payment Simulation & Confirm Reservation (Business logic: Only success upon payment)
function processBookingPayment(method = 'Card') {
  const submitBtn = document.getElementById('btn-submit-payment');
  if (submitBtn) {
    submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Authorizing Payment...';
    submitBtn.disabled = true;
  }

  setTimeout(() => {
    localStorage.setItem('booking_confirmed', 'true');
    localStorage.setItem('payment_method', method);

    const successModal = new bootstrap.Modal(document.getElementById('paymentSuccessModal'));
    successModal.show();
    showToast('Payment authorized successfully! Your reservation is now CONFIRMED.', 'success');
  }, 1200);
}

// -------------------------------------------------------------
// REQUIREMENT 2 & 3: Flexible Duration & Service Tax Calculation
// -------------------------------------------------------------
let bookingSelectionMode = 'date_range'; // 'date_range' or 'duration'

function setBookingMode(mode) {
  bookingSelectionMode = mode;
  document.querySelectorAll('.duration-toggle-pill').forEach(el => {
    el.classList.toggle('active', el.dataset.mode === mode);
  });

  const rangeWrapper = document.getElementById('checkout-date-range-fields');
  const durationWrapper = document.getElementById('checkout-duration-fields');

  if (mode === 'date_range') {
    if (rangeWrapper) rangeWrapper.classList.remove('d-none');
    if (durationWrapper) durationWrapper.classList.add('d-none');
  } else {
    if (rangeWrapper) rangeWrapper.classList.add('d-none');
    if (durationWrapper) durationWrapper.classList.remove('d-none');
  }
  recalculateBookingSummary();
}

function handleDateRangeChange() {
  const checkinInput = document.getElementById('booking-checkin');
  const checkoutInput = document.getElementById('booking-checkout');
  if (!checkinInput || !checkoutInput) return;

  const d1 = new Date(checkinInput.value);
  const d2 = new Date(checkoutInput.value);

  if (d2 <= d1) {
    // Auto advance checkout by 1 day
    const nextDay = new Date(d1);
    nextDay.setDate(d1.getDate() + 1);
    checkoutInput.value = nextDay.toISOString().split('T')[0];
  }

  recalculateBookingSummary();
}

function handleDurationSelectChange() {
  const checkinInput = document.getElementById('booking-checkin');
  const durationSelect = document.getElementById('booking-duration-select');
  const checkoutInput = document.getElementById('booking-checkout');

  if (!checkinInput || !durationSelect || !checkoutInput) return;

  const nights = parseInt(durationSelect.value || 3);
  const d1 = new Date(checkinInput.value || '2026-11-15');
  const d2 = new Date(d1);
  d2.setDate(d1.getDate() + nights);

  checkoutInput.value = d2.toISOString().split('T')[0];
  recalculateBookingSummary();
}

function recalculateBookingSummary() {
  const checkinInput = document.getElementById('booking-checkin');
  const checkoutInput = document.getElementById('booking-checkout');
  const rateInput = document.getElementById('room-price-val');

  if (!checkinInput || !checkoutInput) return;

  const rate = parseFloat(rateInput ? rateInput.value : 180);
  const d1 = new Date(checkinInput.value || '2026-11-15');
  const d2 = new Date(checkoutInput.value || '2026-11-18');

  let diffTime = d2.getTime() - d1.getTime();
  let nights = Math.max(1, Math.round(diffTime / (1000 * 3600 * 24)));

  const subtotal = rate * nights;
  const serviceTax = Math.round(subtotal * 0.06 * 100) / 100; // 6% SST Service Tax
  const grandTotal = subtotal + serviceTax;

  // Update Displays in Modal / Page
  const durationLabels = document.querySelectorAll('.display-duration-nights');
  durationLabels.forEach(el => el.textContent = `${nights} Night${nights > 1 ? 's' : ''}`);

  const subtotalLabels = document.querySelectorAll('.display-subtotal');
  subtotalLabels.forEach(el => el.textContent = `RM ${subtotal.toFixed(2)}`);

  const taxLabels = document.querySelectorAll('.display-service-tax');
  taxLabels.forEach(el => el.textContent = `RM ${serviceTax.toFixed(2)}`);

  const totalLabels = document.querySelectorAll('.display-grand-total');
  totalLabels.forEach(el => el.textContent = `RM ${grandTotal.toFixed(2)}`);

  // Update date displays
  const checkinLabels = document.querySelectorAll('.display-checkin-date');
  checkinLabels.forEach(el => el.textContent = checkinInput.value);

  const checkoutLabels = document.querySelectorAll('.display-checkout-date');
  checkoutLabels.forEach(el => el.textContent = checkoutInput.value);
}

// -------------------------------------------------------------
// REQUIREMENT 4: Facility Catalog Category Filter for Admin
// -------------------------------------------------------------
function renderAdminFacilitiesList(categoryFilter = 'all') {
  const container = document.getElementById('admin-facilities-grid');
  if (!container) return;

  container.innerHTML = '';
  const filtered = categoryFilter === 'all' 
    ? FacilitiesCatalog 
    : FacilitiesCatalog.filter(f => f.category === categoryFilter);

  filtered.forEach(facility => {
    const isChecked = selectedFacilityIds.includes(facility.id);
    const card = document.createElement('div');
    card.className = `col-md-6 col-lg-4`;
    card.innerHTML = `
      <div class="facility-card-item ${isChecked ? 'selected' : ''}" onclick="toggleFacilitySelection(${facility.id}, this)">
        <div class="form-check m-0">
          <input class="form-check-input" type="checkbox" id="fac-check-${facility.id}" ${isChecked ? 'checked' : ''} onclick="event.stopPropagation(); toggleFacilitySelection(${facility.id}, this.parentElement.parentElement);">
        </div>
        <i class="fas ${facility.icon} text-primary"></i>
        <div class="small fw-semibold text-dark text-truncate">${facility.name}</div>
      </div>
    `;
    container.appendChild(card);
  });

  renderSelectedFacilityBadges();
}

function filterFacilityCategory(category, buttonEl) {
  document.querySelectorAll('.facility-filter-btn').forEach(btn => btn.classList.remove('active'));
  buttonEl.classList.add('active');
  renderAdminFacilitiesList(category);
}

function toggleFacilitySelection(facilityId, cardEl) {
  const idx = selectedFacilityIds.indexOf(facilityId);
  const checkbox = document.getElementById(`fac-check-${facilityId}`);

  if (idx > -1) {
    selectedFacilityIds.splice(idx, 1);
    if (cardEl) cardEl.classList.remove('selected');
    if (checkbox) checkbox.checked = false;
  } else {
    selectedFacilityIds.push(facilityId);
    if (cardEl) cardEl.classList.add('selected');
    if (checkbox) checkbox.checked = true;
  }

  renderSelectedFacilityBadges();
}

function renderSelectedFacilityBadges() {
  const badgeContainer = document.getElementById('selected-facilities-preview');
  if (!badgeContainer) return;

  badgeContainer.innerHTML = '';
  if (selectedFacilityIds.length === 0) {
    badgeContainer.innerHTML = '<span class="text-muted small">No basic facilities selected yet. Click from catalog above.</span>';
    return;
  }

  selectedFacilityIds.forEach(id => {
    const item = FacilitiesCatalog.find(f => f.id === id);
    if (item) {
      const badge = document.createElement('span');
      badge.className = 'badge bg-light text-dark border me-1 mb-1 p-2 small';
      badge.innerHTML = `<i class="fas ${item.icon} text-primary me-1"></i> ${item.name}`;
      badgeContainer.appendChild(badge);
    }
  });

  const countEl = document.getElementById('selected-facilities-count');
  if (countEl) countEl.textContent = `${selectedFacilityIds.length} Facilities Attached`;
}

// Date Change Request Flow (Resident picks dates -> Sent to Staff/Admin for approval)
function submitDateChangeRequest() {
  const newCheckIn = document.getElementById('new-checkin-date').value;
  const newCheckOut = document.getElementById('new-checkout-date')?.value || '2026-12-05';
  const reason = document.getElementById('date-change-reason').value;

  if (!newCheckIn) {
    alert('Please select a new check-in date.');
    return;
  }

  localStorage.setItem('pending_date_change', JSON.stringify({
    newCheckIn,
    newCheckOut,
    reason,
    timestamp: new Date().toLocaleDateString()
  }));

  const modal = bootstrap.Modal.getInstance(document.getElementById('dateChangeModal'));
  if (modal) modal.hide();

  const badgeEl = document.getElementById('res-status-badge');
  if (badgeEl) {
    badgeEl.className = 'badge bg-warning text-dark fs-6 px-3 py-2 rounded-pill';
    badgeEl.innerHTML = '<i class="fas fa-clock me-1"></i> Date Change Pending Approval';
  }

  showToast('Rescheduling request sent to Golden Homestay Management for review & approval.', 'info');
}

// Admin approves Date Change Request
function approveDateChange() {
  localStorage.removeItem('pending_date_change');
  showToast('Date change request APPROVED! Check-in updated to 01 Dec 2026.', 'success');
  const reqRow = document.getElementById('date-change-req-row');
  if (reqRow) reqRow.remove();
}

// Admin rejects Date Change Request
function rejectDateChange() {
  localStorage.removeItem('pending_date_change');
  showToast('Date change request rejected. Existing schedule maintained.', 'warning');
  const reqRow = document.getElementById('date-change-req-row');
  if (reqRow) reqRow.remove();
}

// Admin MC Approval Flow: Prompts for Replacement from Available Workers
let pendingMCStaff = '';
let pendingMCDate = '';
let pendingMCShift = '';

function openMCApprovalWithReplacement(mcRef, staffName, date, shift) {
  pendingMCStaff = staffName;
  pendingMCDate = date;
  pendingMCShift = shift;

  document.getElementById('mc-replace-staff-name').textContent = staffName;
  document.getElementById('mc-replace-shift-details').textContent = `${date} (${shift})`;

  const modal = new bootstrap.Modal(document.getElementById('mcReplacementModal'));
  modal.show();
}

function selectWorkerReplacement(workerName, el) {
  document.querySelectorAll('.worker-card').forEach(c => c.classList.remove('selected'));
  el.classList.add('selected');
  document.getElementById('selected-replacement-worker').value = workerName;
}

function confirmMCWithReplacement() {
  const replacementWorker = document.getElementById('selected-replacement-worker').value;
  if (!replacementWorker) {
    alert('Please select an available replacement staff member.');
    return;
  }

  const modal = bootstrap.Modal.getInstance(document.getElementById('mcReplacementModal'));
  modal.hide();

  showToast(`MC Approved for ${pendingMCStaff}! ${replacementWorker} has been scheduled as replacement for the shift.`, 'success');

  const shiftCell = document.getElementById('timetable-thu-afternoon');
  if (shiftCell) {
    shiftCell.innerHTML = `
      <div class="timetable-shift-card afternoon">
        <strong>${replacementWorker}</strong>
        <div class="text-muted" style="font-size:0.72rem;">Afternoon (14:00 - 22:00)</div>
        <span class="badge bg-warning text-dark" style="font-size:0.65rem;">Replacement for ${pendingMCStaff}</span>
      </div>
    `;
  }

  const mcRow = document.getElementById('mc-row-005');
  if (mcRow) {
    mcRow.innerHTML = `
      <td class="fw-bold text-dark">MC-2026-005</td>
      <td>${pendingMCStaff} (Technician)</td>
      <td>${pendingMCDate} (1 Day)</td>
      <td>Poliklinik Mediviron</td>
      <td><span class="badge bg-success"><i class="fas fa-check me-1"></i> Approved</span></td>
      <td><span class="badge bg-info text-dark">Replaced by ${replacementWorker}</span></td>
      <td class="text-end"><span class="text-success small fw-bold">Completed</span></td>
    `;
  }
}

// User Profile Update Form Handler
function handleProfileUpdate(e) {
  e.preventDefault();
  const name = document.getElementById('profile-name').value;
  const email = document.getElementById('profile-email').value;
  const phone = document.getElementById('profile-phone').value;
  const idNumber = document.getElementById('profile-id')?.value;

  AppState.userProfile.name = name;
  AppState.userProfile.email = email;
  AppState.userProfile.phone = phone;

  localStorage.setItem('user_name', name);
  localStorage.setItem('user_email', email);

  document.querySelectorAll('.profile-display-name').forEach(el => el.textContent = name);
  document.querySelectorAll('.profile-display-email').forEach(el => el.textContent = email);

  showToast('Guest profile details (Name, Email, Phone & Passport) updated successfully!', 'success');
}

// Change Password Handler
function handlePasswordChange(e) {
  e.preventDefault();
  const current = document.getElementById('pwd-current').value;
  const newPwd = document.getElementById('pwd-new').value;
  const confirmPwd = document.getElementById('pwd-confirm').value;

  if (newPwd !== confirmPwd) {
    alert('New passwords do not match. Please re-enter.');
    return;
  }

  showToast('Password updated securely with bcrypt hash encryption.', 'success');
  document.getElementById('pwd-current').value = '';
  document.getElementById('pwd-new').value = '';
  document.getElementById('pwd-confirm').value = '';
}


// ========================================================
// Multi-Room Booking Cart System (Family & Group Stays)
// ========================================================
const BookingCart = {
  items: JSON.parse(localStorage.getItem('gh_booking_cart') || '[]'),
  
  init() {
    if (this.items.length === 0) {
      // Default sample items to showcase multi-room family booking capability
      this.items = [
        {
          id: 'Suite A-101',
          name: 'Deluxe Studio Suite',
          rate: 180,
          capacity: '1-2 Guests',
          checkIn: '2026-11-15',
          checkOut: '2026-11-18',
          nights: 3,
          image: 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80'
        },
        {
          id: 'Suite B-204',
          name: 'Twin Passenger Deluxe',
          rate: 210,
          capacity: '2-3 Guests',
          checkIn: '2026-11-15',
          checkOut: '2026-11-18',
          nights: 3,
          image: 'https://images.unsplash.com/photo-1595526114035-0d45ed16cfbf?auto=format&fit=crop&w=600&q=80'
        }
      ];
      this.save();
    }
    this.updateBadges();
    this.renderOffcanvas();
  },

  add(room) {
    const existing = this.items.find(item => item.id === room.id);
    if (existing) {
      showToast(`${room.id} is already in your family booking cart!`, 'info');
      this.openOffcanvas();
      return;
    }
    this.items.push(room);
    this.save();
    this.updateBadges();
    this.renderOffcanvas();
    showToast(`Added ${room.name} (${room.id}) to Family Cart! (${this.items.length} suites total)`, 'success');
    this.openOffcanvas();
  },

  remove(roomId) {
    this.items = this.items.filter(item => item.id !== roomId);
    this.save();
    this.updateBadges();
    this.renderOffcanvas();
    showToast(`Removed ${roomId} from cart.`, 'warning');
    if (window.location.pathname.includes('checkout.html') || document.getElementById('multi-room-checkout-list')) {
      renderMultiRoomCheckout();
    }
  },

  clear() {
    this.items = [];
    this.save();
    this.updateBadges();
    this.renderOffcanvas();
    showToast('Booking cart cleared.', 'info');
    if (window.location.pathname.includes('checkout.html') || document.getElementById('multi-room-checkout-list')) {
      renderMultiRoomCheckout();
    }
  },

  getSubtotal() {
    return this.items.reduce((sum, item) => sum + (item.rate * (item.nights || 3)), 0);
  },

  getTax() {
    return Math.round(this.getSubtotal() * 0.06 * 100) / 100; // 6% Service Tax (SST)
  },

  getGrandTotal() {
    return Math.round((this.getSubtotal() + this.getTax()) * 100) / 100;
  },

  getTotalGuests() {
    let total = 0;
    this.items.forEach(item => {
      if (item.capacity.includes('4-5') || item.capacity.includes('4-6')) total += 5;
      else if (item.capacity.includes('2-3')) total += 3;
      else total += 2;
    });
    return total;
  },

  save() {
    localStorage.setItem('gh_booking_cart', JSON.stringify(this.items));
  },

  updateBadges() {
    const count = this.items.length;
    document.querySelectorAll('.cart-count-badge').forEach(badge => {
      badge.textContent = count;
      badge.style.display = count > 0 ? 'inline-block' : 'none';
    });
    const subtotal = this.getSubtotal();
    document.querySelectorAll('.cart-subtotal-badge').forEach(el => {
      el.textContent = `RM ${subtotal.toFixed(2)}`;
    });
  },

  openOffcanvas() {
    const el = document.getElementById('cartOffcanvas');
    if (el && typeof bootstrap !== 'undefined') {
      const bsOffcanvas = bootstrap.Offcanvas.getInstance(el) || new bootstrap.Offcanvas(el);
      bsOffcanvas.show();
    }
  },

  renderOffcanvas() {
    const container = document.getElementById('cart-items-container');
    const emptyState = document.getElementById('cart-empty-state');
    const summaryBox = document.getElementById('cart-summary-box');
    const checkoutBtn = document.getElementById('cart-checkout-btn');

    if (!container) return;

    if (this.items.length === 0) {
      container.innerHTML = '';
      if (emptyState) emptyState.classList.remove('d-none');
      if (summaryBox) summaryBox.classList.add('d-none');
      if (checkoutBtn) checkoutBtn.disabled = true;
      return;
    }

    if (emptyState) emptyState.classList.add('d-none');
    if (summaryBox) summaryBox.classList.remove('d-none');
    if (checkoutBtn) checkoutBtn.disabled = false;

    let html = '';
    this.items.forEach(item => {
      const itemSubtotal = item.rate * (item.nights || 3);
      html += `
        <div class="cart-item-card mb-3">
          <div class="d-flex gap-3 align-items-start">
            <img src="${item.image}" alt="${item.name}" class="cart-item-thumb">
            <div class="flex-grow-1 min-w-0">
              <div class="d-flex justify-content-between align-items-start">
                <div>
                  <h6 class="fw-bold text-dark mb-0 text-truncate">${item.name}</h6>
                  <span class="badge bg-primary-subtle text-primary small py-0 px-2">${item.id}</span>
                </div>
                <button type="button" class="btn btn-sm text-danger p-0 ms-2" onclick="BookingCart.remove('${item.id}')" title="Remove Room">
                  <i class="fas fa-trash-can"></i>
                </button>
              </div>
              <div class="small text-muted mt-1">
                <i class="fas fa-users me-1 text-primary"></i> ${item.capacity} &bull; <i class="fas fa-calendar-day me-1 text-primary"></i> ${item.nights || 3} Nights
              </div>
              <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                <span class="small text-muted">RM ${item.rate}/night &times; ${item.nights || 3}n</span>
                <strong class="text-primary fs-6">RM ${itemSubtotal.toFixed(2)}</strong>
              </div>
            </div>
          </div>
        </div>
      `;
    });
    container.innerHTML = html;

    const subtotalEl = document.getElementById('cart-subtotal-val');
    const taxEl = document.getElementById('cart-tax-val');
    const totalEl = document.getElementById('cart-total-val');
    const countEl = document.getElementById('cart-rooms-count-label');

    if (subtotalEl) subtotalEl.textContent = `RM ${this.getSubtotal().toFixed(2)}`;
    if (taxEl) taxEl.textContent = `RM ${this.getTax().toFixed(2)}`;
    if (totalEl) totalEl.textContent = `RM ${this.getGrandTotal().toFixed(2)}`;
    if (countEl) countEl.innerHTML = `<i class="fas fa-bed me-1"></i> ${this.items.length} Room${this.items.length > 1 ? 's' : ''} (Up to ${this.getTotalGuests()} Guests)`;
  }
};

// Global helper for Add to Cart
function addToCart(id, name, rate, capacity, image) {
  BookingCart.add({
    id,
    name,
    rate: parseFloat(rate),
    capacity: capacity || '1-2 Guests',
    checkIn: '2026-11-15',
    checkOut: '2026-11-18',
    nights: 3,
    image: image || 'https://images.unsplash.com/photo-1555854877-bab0e564b8d5?auto=format&fit=crop&w=600&q=80'
  });
}

function proceedCartToCheckout() {
  if (BookingCart.items.length === 0) {
    showToast('Your booking cart is empty. Please add at least 1 room.', 'warning');
    return;
  }
  showToast(`Proceeding to family checkout for ${BookingCart.items.length} suites...`, 'info');
  setTimeout(() => {
    window.location.href = 'checkout.html?multi=true';
  }, 350);
}

// Render Multi-Room Checkout page content dynamically
function renderMultiRoomCheckout() {
  const listContainer = document.getElementById('multi-room-checkout-list');
  if (!listContainer) return;

  const items = BookingCart.items;
  if (items.length === 0) {
    listContainer.innerHTML = '<div class="p-3 text-muted">No rooms currently in cart. <a href="rooms.html">Browse suites to add</a>.</div>';
    return;
  }

  let html = '';
  items.forEach((item, idx) => {
    const subtotal = item.rate * (item.nights || 3);
    html += `
      <div class="p-3 bg-light rounded-3 border mb-3">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div class="d-flex gap-3 align-items-center">
            <img src="${item.image}" alt="${item.name}" class="rounded" style="width:50px; height:50px; object-fit:cover;">
            <div>
              <span class="badge bg-primary me-1">Unit #${idx + 1}</span>
              <strong class="text-dark d-block">${item.id} — ${item.name}</strong>
              <small class="text-muted"><i class="fas fa-users text-primary me-1"></i> ${item.capacity}</small>
            </div>
          </div>
          <div class="text-end">
            <div class="fw-bold text-dark">RM ${subtotal.toFixed(2)}</div>
            <small class="text-muted">RM ${item.rate} &times; ${item.nights || 3} nights</small>
          </div>
        </div>
      </div>
    `;
  });
  listContainer.innerHTML = html;

  const subtotal = BookingCart.getSubtotal();
  const tax = BookingCart.getTax();
  const grandTotal = BookingCart.getGrandTotal();

  const subtotalEl = document.getElementById('multi-subtotal-display');
  const taxEl = document.getElementById('multi-tax-display');
  const totalEl = document.getElementById('multi-total-display');
  const payBtnText = document.getElementById('multi-pay-btn-text');

  if (subtotalEl) subtotalEl.textContent = `RM ${subtotal.toFixed(2)}`;
  if (taxEl) taxEl.textContent = `RM ${tax.toFixed(2)}`;
  if (totalEl) totalEl.textContent = `RM ${grandTotal.toFixed(2)}`;
  if (payBtnText) payBtnText.textContent = `Pay RM ${grandTotal.toFixed(2)} & Confirm ${items.length} Family Suites`;
}


// ========================================================
// Requirement 5: Room Maintenance & Stop Booking Feature
// ========================================================
function toggleRoomMaintenance(roomId) {
  const key = 'maintenance_' + roomId.replace(/\s+/g, '-');
  const currentState = localStorage.getItem(key) === 'true';
  const newState = !currentState;
  localStorage.setItem(key, newState ? 'true' : 'false');

  applyRoomMaintenanceState(roomId, newState);

  if (newState) {
    showToast(`${roomId} has been stopped from booking and marked as Under Maintenance.`, 'warning');
  } else {
    showToast(`${roomId} has been resumed and is now Available for bookings!`, 'success');
  }
}

function applyRoomMaintenanceState(roomId, isMaintenance) {
  const safeId = roomId.replace(/\s+/g, '-');
  
  // 1. Update in Admin Room Inventory Table
  const badgeEl = document.getElementById('status-badge-' + safeId);
  const btnEl = document.getElementById('btn-stop-' + safeId);

  if (badgeEl) {
    if (isMaintenance) {
      badgeEl.className = 'badge badge-maintenance';
      badgeEl.innerHTML = '<i class="fas fa-wrench me-1"></i> Under Maintenance';
    } else {
      badgeEl.className = 'badge badge-available';
      badgeEl.innerHTML = '<i class="fas fa-check-circle me-1"></i> Available';
    }
  }

  if (btnEl) {
    if (isMaintenance) {
      btnEl.className = 'btn btn-sm btn-outline-success btn-stop-maintenance me-1';
      btnEl.innerHTML = '<i class="fas fa-play me-1"></i> Resume Booking';
    } else {
      btnEl.className = 'btn btn-sm btn-outline-danger btn-stop-maintenance me-1';
      btnEl.innerHTML = '<i class="fas fa-ban me-1"></i> Stop (Maintenance)';
    }
  }

  // 2. Update in Guest-facing Catalog Cards (rooms.html and index.html)
  const cardEl = document.getElementById('card-' + safeId);
  if (cardEl) {
    const badge = cardEl.querySelector('.badge-available, .badge-maintenance, .badge-occupied');
    const reserveBtn = cardEl.querySelector('.btn-primary-custom, .btn-secondary.disabled');
    const cartBtn = cardEl.querySelector('button[onclick*="addToCart"]');

    if (isMaintenance) {
      if (badge) {
        badge.className = 'badge badge-maintenance position-absolute top-0 start-0 m-3 px-3 py-2 rounded-pill';
        badge.innerHTML = '<i class="fas fa-wrench me-1"></i> Under Maintenance';
      }
      if (reserveBtn) {
        reserveBtn.className = 'btn btn-secondary flex-grow-1 disabled';
        reserveBtn.disabled = true;
        reserveBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Unavailable';
      }
      if (cartBtn) {
        cartBtn.disabled = true;
        cartBtn.classList.add('disabled');
        cartBtn.innerHTML = '<i class="fas fa-ban me-1"></i> Maintenance';
      }
    } else {
      if (badge) {
        badge.className = 'badge badge-available position-absolute top-0 start-0 m-3 px-3 py-2 rounded-pill';
        badge.innerHTML = 'Available';
      }
      if (reserveBtn) {
        reserveBtn.className = 'btn btn-primary-custom flex-grow-1';
        reserveBtn.disabled = false;
        reserveBtn.innerHTML = '<i class="fas fa-bolt me-1"></i> Reserve';
      }
      if (cartBtn) {
        cartBtn.disabled = false;
        cartBtn.classList.remove('disabled');
        cartBtn.innerHTML = '<i class="fas fa-cart-plus me-1"></i> Add to Family Cart';
      }
    }
  }
}

function syncAllRoomMaintenanceStates() {
  const rooms = ['Suite-A-101', 'Suite-B-204', 'Suite-C-302'];
  rooms.forEach(r => {
    const key = 'maintenance_' + r;
    // Default Suite C-302 to maintenance if unset
    if (r === 'Suite-C-302' && localStorage.getItem(key) === null) {
      localStorage.setItem(key, 'true');
    }
    const isMaintenance = localStorage.getItem(key) === 'true';
    applyRoomMaintenanceState(r.replace('-', ' '), isMaintenance);
  });
}

// Initialize on DOM Ready
document.addEventListener('DOMContentLoaded', () => {
  // Initialize Booking Cart
  if (typeof BookingCart !== 'undefined') {
    BookingCart.init();
  syncAllRoomMaintenanceStates();
  }
  if (document.getElementById('multi-room-checkout-list')) {
    renderMultiRoomCheckout();
  }

  const savedRole = localStorage.getItem('hostel_role') || 'guest';
  document.querySelectorAll('.btn-role').forEach(btn => {
    btn.classList.toggle('active', btn.dataset.role === savedRole);
  });

  const storedName = localStorage.getItem('user_name');
  const storedEmail = localStorage.getItem('user_email');
  if (storedName) {
    document.querySelectorAll('.profile-display-name').forEach(el => el.textContent = storedName);
  }
  if (storedEmail) {
    document.querySelectorAll('.profile-display-email').forEach(el => el.textContent = storedEmail);
  }

  if (document.getElementById('checkout-qr-canvas')) {
    generateQRCode('checkout-qr-canvas', 'DUITNOW-GOLDEN-HOMESTAY:REF-GHS-2026-0891:TOTAL');
    startPaymentTimer('checkout-qr-timer');
  }

  const cardInput = document.getElementById('card-number');
  if (cardInput) {
    cardInput.addEventListener('input', (e) => {
      let val = e.target.value.replace(/\D/g, '');
      val = val.substring(0, 16);
      let formatted = val.match(/.{1,4}/g)?.join(' ') || val;
      e.target.value = formatted;
      const preview = document.getElementById('card-preview-number');
      if (preview) preview.textContent = formatted || '•••• •••• •••• 8821';
    });
  }

  // Render Admin Facility Catalog list if present
  if (document.getElementById('admin-facilities-grid')) {
    renderAdminFacilitiesList('all');
  }

  // Initialize booking calculation if booking inputs present
  if (document.getElementById('booking-checkin')) {
    recalculateBookingSummary();
  }
});
