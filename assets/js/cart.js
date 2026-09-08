/**
 * Cart Operations Helper
 * College Canteen Ordering & Management System
 */

window.cartState = window.cartState || {};
window.pendingAddRequests = window.pendingAddRequests || {};
window.pendingQtyUpdates = window.pendingQtyUpdates || {};

const pendingAddRequests = window.pendingAddRequests;
const pendingQtyUpdates = window.pendingQtyUpdates;

function getCartApiUrl(params = '') {
    const base = (typeof window !== 'undefined' && window.BASE_URL) ? window.BASE_URL : '../';
    const cleanBase = base.endsWith('/') ? base : base + '/';
    return cleanBase + 'api/cart_action.php' + (params ? (params.startsWith('?') ? params : '?' + params) : '');
}

/* ============================================================
   FLOATING CART BUTTON (kept for all customer pages)
   ============================================================ */

/**
 * Handle clicking on the floating cart button
 * If Domino's drawer exists on the page (e.g. browse.php), open it;
 * otherwise navigate directly to the cart page.
 */
function handleFloatingCartClick() {
    if (document.getElementById('dominos-cart-panel')) {
        toggleDominosCartDrawer(true);
    } else {
        const base = (typeof window !== 'undefined' && window.BASE_URL) ? window.BASE_URL : '../';
        const cleanBase = base.endsWith('/') ? base : base + '/';
        const role = (typeof window !== 'undefined' && window.USER_ROLE) ? window.USER_ROLE : 'student';
        window.location.href = cleanBase + role + '/cart.php';
    }
}

/**
 * Show or hide the floating "View Cart" button and update all count badges and total price.
 * @param {number} cartCount
 * @param {number|null} total
 */
function syncFloatingCart(cartCount, total = null) {
    const count = parseInt(cartCount) || 0;
    const floatBtn   = document.getElementById('floating-cart-btn');
    const floatBadge = document.getElementById('floating-cart-badge');
    const floatTotal = document.getElementById('floating-cart-total');
    
    if (floatBadge) {
        floatBadge.textContent = count;
        if (count > 0) {
            floatBadge.classList.remove('d-none');
        } else {
            floatBadge.classList.add('d-none');
        }
    }
    if (floatBtn) {
        if (count > 0) {
            floatBtn.classList.add('show');
        } else {
            floatBtn.classList.remove('show');
            toggleDominosCartDrawer(false);
        }
    }
    
    if (floatTotal && total !== null && total !== undefined) {
        floatTotal.textContent = '₹' + parseFloat(total).toFixed(2);
    }

    // Sync Desktop & Mobile navbar badges
    const badges = [document.getElementById('cart-badge'), document.getElementById('m-cart-badge')];
    badges.forEach(badge => {
        if (badge) {
            badge.innerText = count;
            if (count > 0) {
                badge.classList.remove('d-none');
            } else {
                badge.classList.add('d-none');
            }
        }
    });

    // Sync Domino's cart header count
    const countEl = document.getElementById('dcp-item-count');
    if (countEl) {
        countEl.textContent = count + (count === 1 ? ' item' : ' items');
    }
}

/**
 * Toggle the visibility of the Domino's always-visible cart drawer and its backdrop.
 * @param {boolean} show
 */
function toggleDominosCartDrawer(show) {
    const cartCol = document.querySelector('.dominos-cart-col');
    const backdrop = document.getElementById('dominos-cart-backdrop');
    if (!cartCol) return;

    if (show) {
        refreshDominosCart();
        cartCol.classList.add('show');
        if (backdrop) backdrop.classList.add('show');
        document.body.style.overflow = 'hidden'; // prevent page scroll while drawer is open
    } else {
        cartCol.classList.remove('show');
        if (backdrop) backdrop.classList.remove('show');
        document.body.style.overflow = '';
    }
}

/* ============================================================
   DOMINO'S STYLE ALWAYS-VISIBLE CART PANEL
   ============================================================ */

/**
 * Refresh the Domino's always-visible right-side cart panel.
 * Fetches latest cart from API and re-renders items, totals.
 * No-op if the panel doesn't exist on this page.
 */
function refreshDominosCart() {
    const panel    = document.getElementById('dominos-cart-panel');
    if (!panel) return;

    const emptyEl  = document.getElementById('dcp-empty-state');
    const itemsEl  = document.getElementById('dcp-items-list');
    const footerEl = document.getElementById('dcp-footer');
    const countEl  = document.getElementById('dcp-item-count');

    fetch(getCartApiUrl('action=get'))
        .then(r => r.json())
        .then(response => {
            if (!response.success || !response.items || response.items.length === 0) {
                // Show empty state
                if (emptyEl)  emptyEl.style.display  = '';
                if (itemsEl)  itemsEl.style.display   = 'none';
                if (footerEl) footerEl.style.display  = 'none';
                if (countEl)  countEl.textContent      = '0 items';
                syncFloatingCart(0, 0);
                return;
            }

            // Calculate total quantity across all items
            const totalQty = response.items.reduce((s, i) => s + (parseInt(i.quantity) || 0), 0);
            
            // Sync floating button, navbar badges, and drawer header with exact total quantity
            syncFloatingCart(totalQty, response.total);

            let html = '';
            response.items.forEach(item => {
                const safeName = escapeHtml(item.name);
                html += `
                    <div class="dcp-item" id="dcp-item-${item.id}">
                        <div class="dcp-item-info">
                            <div class="d-flex align-items-center justify-content-between gap-2">
                                <span class="dcp-item-name" title="${safeName}">${safeName}</span>
                                <button type="button" class="cart-remove-btn" onclick="removeFromCart(${item.id})" aria-label="Remove ${safeName} from cart" title="Remove ${safeName}">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </div>
                            <span class="dcp-item-price">&#8377;${parseFloat(item.price).toFixed(2)}</span>
                        </div>
                        <div class="dcp-item-controls">
                            <button class="dcp-qty-btn" onclick="dcpUpdateQty(${item.id}, ${item.quantity - 1}, this)" aria-label="Decrease quantity">
                                <i class="bi bi-dash-lg"></i>
                            </button>
                            <span class="dcp-qty-val">${item.quantity}</span>
                            <button class="dcp-qty-btn" onclick="dcpUpdateQty(${item.id}, ${item.quantity + 1}, this)" aria-label="Increase quantity">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                        <span class="dcp-item-total">&#8377;${parseFloat(item.total).toFixed(2)}</span>
                    </div>
                `;
            });
            if (itemsEl) itemsEl.innerHTML = html;

            // Totals
            const subtotalEl = document.getElementById('dcp-subtotal');
            const gstEl      = document.getElementById('dcp-gst');
            const totalEl    = document.getElementById('dcp-total');
            if (subtotalEl) subtotalEl.textContent = '\u20B9' + parseFloat(response.subtotal).toFixed(2);
            if (gstEl)      gstEl.textContent      = '\u20B9' + parseFloat(response.gst).toFixed(2);
            if (totalEl)    totalEl.textContent     = '\u20B9' + parseFloat(response.total).toFixed(2);

            // Dynamic wallet capacity check for sidebar cart selector
            const dcpWalletOpt = document.getElementById('dcp-opt-wallet');
            const dcpSelect = document.getElementById('dcp-payment-method');
            if (dcpWalletOpt && typeof USER_WALLET_BALANCE !== 'undefined') {
                if (USER_WALLET_BALANCE < response.total) {
                    dcpWalletOpt.disabled = true;
                    dcpWalletOpt.textContent = `College Wallet (Insufficient: ₹${USER_WALLET_BALANCE.toFixed(2)})`;
                    if (dcpSelect && dcpSelect.value === 'wallet') {
                        dcpSelect.value = 'upi';
                    }
                } else {
                    dcpWalletOpt.disabled = false;
                    dcpWalletOpt.textContent = `College Wallet (Bal: ₹${USER_WALLET_BALANCE.toFixed(2)})`;
                }
            }

            // Show panel
            if (emptyEl)  emptyEl.style.display  = 'none';
            if (itemsEl)  itemsEl.style.display   = '';
            if (footerEl) footerEl.style.display  = '';
        })
        .catch(err => console.error('Dominos cart refresh error:', err));
}

/**
 * Handle qty change from inside the Domino's cart panel.
 * @param {number} itemId
 * @param {number} qty
 * @param {HTMLElement|null} btn
 */
function dcpUpdateQty(itemId, qty, btn = null) {
    if (window.event) {
        window.event.stopPropagation();
    }
    const targetBtn = btn || (window.event ? window.event.currentTarget : null);
    updateItemQty(itemId, qty, targetBtn);
}

document.addEventListener('DOMContentLoaded', function() {
    // Intercept all navbar cart link clicks if on browse page (opens drawer instead of full page navigation)
    document.querySelectorAll('a[aria-label="View shopping cart"], a.mobile-header-cart').forEach(function(cartLink) {
        if (document.getElementById('dominos-cart-panel')) {
            cartLink.addEventListener('click', function(e) {
                e.preventDefault();
                toggleDominosCartDrawer(true);
            });
        }
    });

    // Handle Domino's cart drawer direct checkout submission
    const dcpForm = document.getElementById('dcp-checkout-form');
    if (dcpForm) {
        dcpForm.addEventListener('submit', function(e) {
            const btn = document.getElementById('dcp-checkout-submit-btn');
            if (btn) {
                if (btn.disabled) {
                    e.preventDefault();
                    return false;
                }
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing Order...';
            }
        });
    }

    // Initialize cart state and badges based on current page
    if (document.getElementById('dominos-cart-panel')) {
        refreshDominosCart();
    } else {
        fetch(getCartApiUrl('action=get'))
            .then(r => r.json())
            .then(response => {
                if (response.success) {
                    syncFloatingCart(response.cart_count, response.total);
                }
            })
            .catch(err => console.error('Init cart sync error:', err));
    }
});


/* ============================================================
   CART SIDEBAR DRAWER (Zomato / Swiggy style)
   ============================================================ */

/**
 * Open or close the right-side cart drawer overlay.
 * @param {boolean} show
 */
function toggleCartSidebar(show) {
    const sidebar  = document.getElementById('cartSidebar');
    const backdrop = document.getElementById('sidebarBackdropCart');
    if (!sidebar || !backdrop) return;

    if (show) {
        loadSidebarCartItems();
        sidebar.classList.add('show');
        backdrop.classList.add('show');
        document.body.style.overflow = 'hidden'; // prevent page scroll while drawer open
    } else {
        sidebar.classList.remove('show');
        backdrop.classList.remove('show');
        document.body.style.overflow = '';
    }
}

/**
 * Fetch cart items from the API and render them inside the sidebar drawer.
 */
function loadSidebarCartItems() {
    const container = document.getElementById('cart-sidebar-items');
    const summary   = document.getElementById('cart-sidebar-summary');
    if (!container) return;

    // Loading spinner
    container.innerHTML = `
        <div class="text-center py-5">
            <div class="spinner-border" style="color: var(--primary);" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    `;

    fetch(getCartApiUrl('action=get'))
        .then(r => r.json())
        .then(response => {
            if (!response.success || !response.items || response.items.length === 0) {
                container.innerHTML = `
                    <div class="text-center py-5">
                        <i class="bi bi-cart-x" style="font-size: 3.5rem; color: var(--text-secondary);"></i>
                        <h6 class="mt-3 fw-bold" style="color: var(--text-primary);">Your cart is empty</h6>
                        <p class="small" style="color: var(--text-secondary);">Add items from the menu to get started!</p>
                    </div>
                `;
                if (summary) summary.classList.add('d-none');
                return;
            }

            let html = '';
            response.items.forEach(item => {
                const imgSrc = getProductImageUrlJS(item.image_path);
                const safeName = escapeHtml(item.name);
                html += `
                    <div class="cart-sidebar-item" id="sidebar-item-${item.id}">
                        <div class="cart-sidebar-item-info">
                            <img src="${imgSrc}" alt="${safeName}" class="cart-sidebar-item-img">
                            <div class="w-100 min-w-0">
                                <div class="d-flex align-items-center justify-content-between gap-2">
                                    <span class="cart-sidebar-item-name">${safeName}</span>
                                    <button type="button" class="cart-remove-btn" onclick="removeFromCart(${item.id})" aria-label="Remove ${safeName} from cart" title="Remove ${safeName}">
                                        <i class="bi bi-x-lg"></i>
                                    </button>
                                </div>
                                <span class="cart-sidebar-item-price">₹${parseFloat(item.price).toFixed(2)} each</span>
                            </div>
                        </div>
                        <div class="cart-sidebar-item-controls">
                            <div class="qty-control">
                                <button class="qty-btn" onclick="updateSidebarCartQty(${item.id}, ${item.quantity - 1}, this)" aria-label="Decrease quantity">
                                    <i class="bi bi-dash-lg"></i>
                                </button>
                                <span class="qty-value">${item.quantity}</span>
                                <button class="qty-btn" onclick="updateSidebarCartQty(${item.id}, ${item.quantity + 1}, this)" aria-label="Increase quantity">
                                    <i class="bi bi-plus-lg"></i>
                                </button>
                            </div>
                            <span class="cart-sidebar-item-total">₹${parseFloat(item.total).toFixed(2)}</span>
                        </div>
                    </div>
                `;
            });
            container.innerHTML = html;

            // Update subtotal
            const subtotalEl = document.getElementById('sidebar-subtotal');
            if (subtotalEl) subtotalEl.textContent = '₹' + parseFloat(response.subtotal).toFixed(2);

            if (summary) summary.classList.remove('d-none');
        })
        .catch(err => {
            console.error('Cart sidebar load error:', err);
            container.innerHTML = `<div class="text-center py-4" style="color: var(--danger);">Failed to load cart. Please try again.</div>`;
        });
}

/**
 * Update a cart item quantity from inside the sidebar, then reload sidebar.
 * @param {number} itemId
 * @param {number} qty
 * @param {HTMLElement|null} btn
 */
function updateSidebarCartQty(itemId, qty, btn = null) {
    if (window.event) {
        window.event.stopPropagation();
    }
    const targetBtn = btn || (window.event ? window.event.currentTarget : null);
    updateItemQty(itemId, qty, targetBtn);
}

/* ============================================================
   FUNCTIONAL CART STATE STORE & UI SYNC
   ============================================================ */

/**
 * Functional state setter for cart state.
 * Guarantees that state calculations are based on the latest prior cart state.
 * @param {function(Object): Object|Object} updater
 * @return {Object} updatedCart
 */
function setCartState(updater) {
    const previousCart = Object.assign({}, window.cartState || {});
    const updatedCart = (typeof updater === 'function') ? updater(previousCart) : updater;
    window.cartState = updatedCart || {};
    return window.cartState;
}

/**
 * Functional Add to Cart state helper.
 * If product does not exist: quantity = 1
 * If product already exists: quantity = previousQuantity + 1
 * @param {number} itemId
 * @param {number} delta
 * @return {Object}
 */
function applyAddToCartState(itemId, delta = 1) {
    return setCartState(previousCart => {
        const nextCart = Object.assign({}, previousCart);
        const prevQty = parseInt(nextCart[itemId], 10) || 0;
        const addAmount = parseInt(delta, 10) || 1;
        
        if (prevQty <= 0) {
            nextCart[itemId] = addAmount;
        } else {
            nextCart[itemId] = prevQty + addAmount;
        }
        return nextCart;
    });
}

/**
 * Sync window.cartState after a card quantity changes.
 * @param {number} itemId
 * @param {number} qty
 */
function updateCardQtyUI(itemId, qty) {
    const numericQty = parseInt(qty, 10) || 0;
    setCartState(previousCart => {
        const nextCart = Object.assign({}, previousCart);
        if (numericQty > 0) {
            nextCart[itemId] = numericQty;
        } else {
            delete nextCart[itemId];
        }
        return nextCart;
    });
}

/* ============================================================
   LOCAL QTY ADJUSTMENT (browse page stepper)
   ============================================================ */

function incrementLocalQty(itemId) {
    const el = document.getElementById('local-qty-' + itemId);
    if (!el) return;
    let currentVal = parseInt(el.innerText) || 1;
    let newVal = currentVal + 1;
    if (window.cartState[itemId] !== undefined) {
        updateItemQty(itemId, newVal);
    } else {
        el.innerText = newVal;
    }
}

function decrementLocalQty(itemId) {
    const el = document.getElementById('local-qty-' + itemId);
    if (!el) return;
    let currentVal = parseInt(el.innerText) || 1;
    if (currentVal <= 1) {
        if (window.cartState[itemId] !== undefined) {
            updateItemQty(itemId, 0);
        }
        return;
    }
    let newVal = currentVal - 1;
    if (window.cartState[itemId] !== undefined) {
        updateItemQty(itemId, newVal);
    } else {
        el.innerText = newVal;
    }
}

function addSelectedToCart(itemId) {
    const el = document.getElementById('local-qty-' + itemId);
    let qty = el ? (parseInt(el.innerText) || 1) : 1;
    updateItemQty(itemId, qty);
}

/* ============================================================
   CORE CART AJAX OPERATIONS
   ============================================================ */

/**
 * Update the quantity of an item in cart (also handles remove when qty=0).
 * @param {number} itemId
 * @param {number} qty
 * @param {HTMLElement|null} btnElement
 */
function updateItemQty(itemId, qty, btnElement = null) {
    const id = parseInt(itemId, 10);
    if (!id || id <= 0 || qty < 0) return;
    
    if (pendingQtyUpdates[id] || pendingAddRequests[id]) {
        return;
    }
    pendingQtyUpdates[id] = true;

    if (btnElement) {
        if (btnElement.disabled !== undefined) btnElement.disabled = true;
        btnElement.style.pointerEvents = 'none';
    }

    ajaxPost(getCartApiUrl(), {
        action: 'update',
        item_id: id,
        quantity: qty
    }, function(response) {
        setTimeout(() => { 
            delete pendingQtyUpdates[id];
            if (btnElement) {
                if (btnElement.disabled !== undefined) btnElement.disabled = false;
                btnElement.style.pointerEvents = '';
            }
        }, 300);

        if (response.success) {
            // Sync state
            if (response.cart) window.cartState = response.cart;
            updateCardQtyUI(id, qty);

            // Floating cart button and navbar badges
            syncFloatingCart(response.cart_count, response.total);

            // Refresh Domino's panel if present
            if (document.getElementById('dominos-cart-panel')) {
                refreshDominosCart();
            }

            // Refresh Sidebar drawer if present and open
            if (document.getElementById('cartSidebar') && document.getElementById('cartSidebar').classList.contains('show')) {
                loadSidebarCartItems();
            }

            // Full cart page (if open)
            if (document.getElementById('cart-items-list')) {
                loadCartDetails();
            }
        } else {
            showToast('Stock Issue', response.message, 'danger');
        }
    }, function(err) {
        setTimeout(() => { 
            delete pendingQtyUpdates[id];
            if (btnElement) {
                if (btnElement.disabled !== undefined) btnElement.disabled = false;
                btnElement.style.pointerEvents = '';
            }
        }, 300);
    });
}

/**
 * Add an item to the cart (keeps user on menu page).
 * @param {number} itemId
 * @param {number} quantity
 * @param {HTMLElement|null} btnElement
 */
/**
 * Add an item to the cart (keeps user on menu page).
 * @param {number} itemId
 * @param {number} quantity
 * @param {HTMLElement|null} btnElement
 */
window.lastAddToCartTimestamp = window.lastAddToCartTimestamp || {};

function addToCart(itemId, quantity = 1, btnElement = null) {
    const id = parseInt(itemId, 10);
    if (!id || id <= 0) return;

    const now = Date.now();
    if (window.lastAddToCartTimestamp[id] && (now - window.lastAddToCartTimestamp[id] < 1000)) {
        return;
    }

    // Check module locks and element-level busy flags to prevent duplicate concurrent triggers
    if (window.pendingAddRequests[id] || window.pendingQtyUpdates[id]) {
        return;
    }

    window.lastAddToCartTimestamp[id] = now;
    window.pendingAddRequests[id] = true;

    // Lock all matching add buttons on the page for this item to prevent dual-triggering
    const matchingBtns = Array.from(document.querySelectorAll(`[onclick*="buyNow(${id},"], [onclick*="addToCart(${id},"]`));
    if (btnElement && !matchingBtns.includes(btnElement)) {
        matchingBtns.push(btnElement);
    }

    matchingBtns.forEach(b => {
        if (b.dataset) b.dataset.busy = 'true';
        if (b.disabled !== undefined) b.disabled = true;
        b.style.pointerEvents = 'none';
    });

    ajaxPost(getCartApiUrl(), {
        action: 'add',
        item_id: id,
        quantity: quantity
    }, function(response) {
        setTimeout(() => {
            delete window.pendingAddRequests[id];
            matchingBtns.forEach(b => {
                if (b.dataset) delete b.dataset.busy;
                if (b.disabled !== undefined) b.disabled = false;
                b.style.pointerEvents = '';
            });
        }, 400);

        if (response.success) {
            showToast('Added!', response.message, 'success');

            // 1. Authoritative Cart State Update (Exactly ONCE)
            setCartState(response.cart || {});

            // 2. Authoritative UI Badge & Floating Cart Sync
            syncFloatingCart(response.cart_count, response.total);

            // 3. Refresh Domino's drawer if present on page
            if (document.getElementById('dominos-cart-panel')) {
                refreshDominosCart();
            }

            // 4. Refresh Sidebar drawer if present and open
            if (document.getElementById('cartSidebar') && document.getElementById('cartSidebar').classList.contains('show')) {
                loadSidebarCartItems();
            }

            // 5. Full cart page (if open)
            if (document.getElementById('cart-items-list')) {
                loadCartDetails();
            }
        } else {
            showToast('Unable to Add', response.message, 'danger');
        }
    }, function(err) {
        setTimeout(() => {
            delete window.pendingAddRequests[id];
            matchingBtns.forEach(b => {
                if (b.dataset) delete b.dataset.busy;
                if (b.disabled !== undefined) b.disabled = false;
                b.style.pointerEvents = '';
            });
        }, 400);
    });
}

/**
 * Remove an item completely from the cart.
 * @param {number} itemId
 */
function removeFromCart(itemId) {
    const id = parseInt(itemId, 10);
    if (!id || id <= 0) return;

    if (window.pendingQtyUpdates[id] || window.pendingAddRequests[id]) return;
    window.pendingQtyUpdates[id] = true;

    ajaxPost(getCartApiUrl(), {
        action: 'remove',
        item_id: id
    }, function(response) {
        setTimeout(() => { delete window.pendingQtyUpdates[id]; }, 250);
        if (response.success) {
            showToast('Removed', response.message, 'info');
            if (response.cart) window.cartState = response.cart;
            updateCardQtyUI(id, 0);

            // Floating cart button and navbar badges
            syncFloatingCart(response.cart_count, response.total);

            // Refresh Domino's panel if present
            if (document.getElementById('dominos-cart-panel')) {
                refreshDominosCart();
            }

            // Refresh Sidebar drawer if present and open
            if (document.getElementById('cartSidebar') && document.getElementById('cartSidebar').classList.contains('show')) {
                loadSidebarCartItems();
            }

            // Reload full cart page view
            if (document.getElementById('cart-items-list')) {
                loadCartDetails();
            }
        }
    }, function(err) {
        setTimeout(() => { delete window.pendingQtyUpdates[itemId]; }, 250);
    });
}

/**
 * Reset / Clear the entire cart.
 * @param {HTMLElement|null} btnElement
 */
function resetCart(btnElement = null) {
    if (!confirm('Are you sure you want to reset and clear all items from your cart?')) {
        return;
    }
    if (btnElement && btnElement.disabled !== undefined) {
        btnElement.disabled = true;
    }

    ajaxPost(getCartApiUrl(), {
        action: 'clear'
    }, function(response) {
        if (btnElement && btnElement.disabled !== undefined) {
            btnElement.disabled = false;
        }
        if (response.success) {
            showToast('Cart Cleared', 'Your cart has been reset.', 'info');
            window.cartState = {};
            syncFloatingCart(0, 0);

            if (document.getElementById('dominos-cart-panel')) {
                refreshDominosCart();
            }
            if (document.getElementById('cartSidebar') && document.getElementById('cartSidebar').classList.contains('show')) {
                loadSidebarCartItems();
            }
            if (document.getElementById('cart-items-list')) {
                loadCartDetails();
            }
        }
    }, function(err) {
        if (btnElement && btnElement.disabled !== undefined) {
            btnElement.disabled = false;
        }
    });
}

/**
 * Alias used by cart.php page quantity steppers.
 * @param {number} itemId
 * @param {number} qty
 * @param {HTMLElement|null} btn
 */
function updateCartQty(itemId, qty, btn = null) {
    const ev = window.event;
    if (ev) {
        if (typeof ev.stopPropagation === 'function') ev.stopPropagation();
    }
    const targetBtn = btn || (ev ? (ev.currentTarget || ev.target) : null);
    updateItemQty(itemId, qty, targetBtn);
}

/**
 * Direct purchase – delegates to addToCart with event stoppage.
 * @param {number} itemId
 * @param {HTMLElement|null} btn
 * @param {Event|null} event
 */
function buyNow(itemId, btn = null, event = null) {
    const ev = event || window.event;
    if (ev) {
        if (typeof ev.preventDefault === 'function') ev.preventDefault();
        if (typeof ev.stopPropagation === 'function') ev.stopPropagation();
        if (typeof ev.stopImmediatePropagation === 'function') ev.stopImmediatePropagation();
    }
    const targetBtn = btn || (ev ? (ev.currentTarget || ev.target) : null);
    addToCart(itemId, 1, targetBtn);
}

/* ============================================================
   FULL CART PAGE RENDER  (cart.php)
   ============================================================ */

function loadCartDetails() {
    const itemsContainer = document.getElementById('cart-items-list');
    if (!itemsContainer) return;

    fetch(getCartApiUrl('action=get'))
        .then(r => r.json())
        .then(response => {
            if (!response.success || !response.items || response.items.length === 0) {
                itemsContainer.innerHTML = `
                    <div class="text-center py-5 text-secondary">
                        <i class="bi bi-cart-x text-muted" style="font-size: 3rem;"></i>
                        <h5 class="mt-3 fw-bold">Your cart is empty</h5>
                        <p class="small mb-4">Go to the Browse Menu to add some delicious food!</p>
                        <a href="browse.php" class="btn btn-primary">Browse Menu</a>
                    </div>
                `;
                const billCard = document.getElementById('billing-summary-card');
                if (billCard) billCard.classList.add('d-none');
                return;
            }

            const billCard = document.getElementById('billing-summary-card');
            if (billCard) billCard.classList.remove('d-none');

            let html = '';
            response.items.forEach(item => {
                const safeName = escapeHtml(item.name);
                html += `
                    <div class="cart-item-row" id="cart-item-${item.id}">
                        <!-- Thumbnail -->
                        <img src="${getProductImageUrlJS(item.image_path)}" alt="${safeName}" class="cart-item-thumb">
                        <!-- Info -->
                        <div class="cart-item-info">
                            <span class="cart-item-name">${safeName}</span>
                            <span class="cart-item-meta">&#8377;${parseFloat(item.price).toFixed(2)} &bull; <i class="bi bi-clock" style="font-size:10px;"></i> ${item.prep_time}m</span>
                        </div>
                        <!-- Qty stepper -->
                        <div class="cart-item-stepper">
                            <button class="cart-stepper-btn" onclick="updateCartQty(${item.id}, ${item.quantity - 1}, this)" aria-label="Decrease quantity">
                                <i class="bi bi-dash-lg" style="font-size:11px;"></i>
                            </button>
                            <span class="cart-stepper-val">${item.quantity}</span>
                            <button class="cart-stepper-btn" onclick="updateCartQty(${item.id}, ${item.quantity + 1}, this)" aria-label="Increase quantity">
                                <i class="bi bi-plus-lg" style="font-size:11px;"></i>
                            </button>
                        </div>
                        <!-- Line total -->
                        <span class="cart-item-total">&#8377;${parseFloat(item.total).toFixed(2)}</span>
                        <!-- Remove -->
                        <button type="button" class="cart-remove-btn" onclick="removeFromCart(${item.id})" aria-label="Remove ${safeName} from cart" title="Remove ${safeName}">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                `;
            });
            itemsContainer.innerHTML = html;

            document.getElementById('bill-subtotal').innerText = '₹' + parseFloat(response.subtotal).toFixed(2);
            document.getElementById('bill-discount').innerText = '-₹' + parseFloat(response.discount).toFixed(2);
            const gstEl = document.getElementById('bill-gst');
            if (gstEl) gstEl.innerText = '₹' + parseFloat(response.gst).toFixed(2);
            document.getElementById('bill-total').innerText = '₹' + parseFloat(response.total).toFixed(2);

            const couponInput = document.getElementById('coupon-code');
            const couponBtn   = document.getElementById('coupon-btn');
            if (couponInput && couponBtn) {
                if (response.coupon_code) {
                    couponInput.value    = response.coupon_code;
                    couponInput.disabled = true;
                    couponBtn.innerText  = 'Remove';
                    couponBtn.className  = 'btn btn-outline-danger';
                    couponBtn.setAttribute('onclick', 'removeCoupon()');
                } else {
                    couponInput.value    = '';
                    couponInput.disabled = false;
                    couponBtn.innerText  = 'Apply';
                    couponBtn.className  = 'btn btn-primary';
                    couponBtn.setAttribute('onclick', 'applyCoupon()');
                }
            }
        });
}

function applyCoupon() {
    const code = document.getElementById('coupon-code').value;
    ajaxPost(getCartApiUrl(), { action: 'apply_coupon', coupon_code: code }, function(response) {
        if (response.success) {
            showToast('Coupon Applied!', response.message, 'success');
            loadCartDetails();
        } else {
            showToast('Invalid Coupon', response.message, 'danger');
        }
    });
}

function removeCoupon() {
    ajaxPost(getCartApiUrl(), { action: 'remove_coupon' }, function(response) {
        if (response.success) {
            showToast('Coupon Removed', response.message, 'info');
            loadCartDetails();
        }
    });
}

/* ============================================================
   IMAGE URL HELPER
   ============================================================ */

function getProductImageUrlJS(imagePath) {
    const localImages = ['biryani.jpg', 'idli.jpg', 'paneer.jpg', 'sandwich.jpg', 'tea.jpg'];
    if (localImages.includes(imagePath)) return '../uploads/' + imagePath;

    const unsplashMappings = {
        'classic_maggi.jpg':    'https://images.unsplash.com/photo-1612927601601-6638404737ce?auto=format&fit=crop&w=500&q=80',
        'cheese_maggi.jpg':     'https://images.unsplash.com/photo-1551183053-bf91a1d81141?auto=format&fit=crop&w=500&q=80',
        'veggie_maggi.jpg':     'https://images.unsplash.com/photo-1569718212165-3a8278d5f624?auto=format&fit=crop&w=500&q=80',
        'samosa.jpg':           'https://images.unsplash.com/photo-1601050690597-df056fb4ce78?auto=format&fit=crop&w=500&q=80',
        'fries.jpg':            'https://images.unsplash.com/photo-1573080496219-bb080dd4f877?auto=format&fit=crop&w=500&q=80',
        'sandwich.jpg':         'https://images.unsplash.com/photo-1528735602780-2552fd46c7af?auto=format&fit=crop&w=500&q=80',
        'paneer_roll.jpg':      'https://images.unsplash.com/photo-1668236543090-82eba5ee5976?auto=format&fit=crop&w=500&q=80',
        'aloo_tikki.jpg':       'https://images.unsplash.com/photo-1589301760014-d929f3979dbc?auto=format&fit=crop&w=500&q=80',
        'hot_coffee.jpg':       'https://images.unsplash.com/photo-1541167760496-1628856ab772?auto=format&fit=crop&w=500&q=80',
        'masala_chai.jpg':      'https://images.unsplash.com/photo-1576092768241-dec231879fc3?auto=format&fit=crop&w=500&q=80',
        'hot_chocolate.jpg':    'https://images.unsplash.com/photo-1544787219-7f47ccb76574?auto=format&fit=crop&w=500&q=80',
        'iced_coffee.jpg':      'https://images.unsplash.com/photo-1517701604599-bb29b565090c?auto=format&fit=crop&w=500&q=80',
        'lime_soda.jpg':        'https://images.unsplash.com/photo-1513558161293-cdaf765ed2fd?auto=format&fit=crop&w=500&q=80',
        'cold_drink.jpg':       'https://images.unsplash.com/photo-1622483767028-3f66f32aef97?auto=format&fit=crop&w=500&q=80',
        'cold_coffee.jpg':      'https://images.unsplash.com/photo-1541658016709-82535e94bc69?auto=format&fit=crop&w=500&q=80',
        'brownie.jpg':          'https://images.unsplash.com/photo-1564355808539-22fda35bed7e?auto=format&fit=crop&w=500&q=80',
        'ice_cream.jpg':        'https://images.unsplash.com/photo-1497034825429-c343d7c6a68f?auto=format&fit=crop&w=500&q=80',
        'chocolate_shake.jpg':  'https://images.unsplash.com/photo-1572490122747-3968b75cc699?auto=format&fit=crop&w=500&q=80'
    };
    return unsplashMappings[imagePath] || 'https://images.unsplash.com/photo-1546069901-ba9599a7e63c?auto=format&fit=crop&w=500&q=80';
}