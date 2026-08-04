/**
 * Cart Operations Helper
 * College Canteen Ordering & Management System
 */

window.cartState = window.cartState || {};

/**
 * Update the quantity UI inside the cards of the browse page dynamically
 * @param {number} itemId 
 * @param {number} qty 
 */
function updateCardQtyUI(itemId, qty) {
    // Sync window.cartState
    if (qty > 0) {
        window.cartState[itemId] = qty;
    } else {
        delete window.cartState[itemId];
    }
    // We keep the "Buy" button static and directly visible, so we do not swap layout here.
}

/**
 * Local quantity adjustment selectors
 */
function incrementLocalQty(itemId) {
    let currentVal = parseInt(document.getElementById('local-qty-' + itemId).innerText) || 1;
    let newVal = currentVal + 1;
    
    if (window.cartState[itemId] !== undefined) {
        updateItemQty(itemId, newVal);
    } else {
        document.getElementById('local-qty-' + itemId).innerText = newVal;
    }
}

function decrementLocalQty(itemId) {
    let currentVal = parseInt(document.getElementById('local-qty-' + itemId).innerText) || 1;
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
        document.getElementById('local-qty-' + itemId).innerText = newVal;
    }
}

function addSelectedToCart(itemId) {
    let qty = parseInt(document.getElementById('local-qty-' + itemId).innerText) || 1;
    updateItemQty(itemId, qty);
}

/**
 * Update the quantity of a menu item in cart and sync UI
 * @param {number} itemId 
 * @param {number} qty 
 */
function updateItemQty(itemId, qty) {
    if (qty < 0) return;
    ajaxPost('../api/cart_action.php', {
        action: 'update',
        item_id: itemId,
        quantity: qty
    }, function(response) {
        if (response.success) {
            showToast('Success', response.message, 'success');
            
            // Sync cartState with response
            if (response.cart) {
                window.cartState = response.cart;
            }
            
            // Update the grid card interface
            updateCardQtyUI(itemId, qty);
            
            // Sync Navbar badge
            const badge = document.getElementById('cart-badge');
            if (badge) {
                if (response.cart_count > 0) {
                    badge.innerText = response.cart_count;
                    badge.classList.remove('d-none');
                } else {
                    badge.classList.add('d-none');
                }
            }
            
            // Sync Cart View details if open
            if (document.getElementById('cart-items-list')) {
                loadCartDetails();
            }
        } else {
            showToast('Stock Issue', response.message, 'danger');
        }
    });
}

/**
 * Add an item to the cart via AJAX
 * @param {number} itemId 
 * @param {number} quantity 
 */
function addToCart(itemId, quantity = 1) {
    ajaxPost('../api/cart_action.php', {
        action: 'add',
        item_id: itemId,
        quantity: quantity
    }, function(response) {
        if (response.success) {
            showToast('Success', response.message, 'success');
            
            // Sync cartState with response
            if (response.cart) {
                window.cartState = response.cart;
            }
            
            // Update the grid card interface
            updateCardQtyUI(itemId, quantity);
            
            // Update Navbar badge
            const badge = document.getElementById('cart-badge');
            if (badge) {
                badge.innerText = response.cart_count;
                badge.classList.remove('d-none');
            }
        } else {
            showToast('Unable to Add', response.message, 'danger');
        }
    });
}

/**
 * Remove an item from the cart
 * @param {number} itemId 
 */
function removeFromCart(itemId) {
    ajaxPost('../api/cart_action.php', {
        action: 'remove',
        item_id: itemId
    }, function(response) {
        if (response.success) {
            showToast('Removed', response.message, 'info');
            // Update browse page card UI if present
            updateCardQtyUI(itemId, 0);
            
            // Reload cart details
            loadCartDetails();
            // Update badge
            const badge = document.getElementById('cart-badge');
            if (badge) {
                if (response.cart_count > 0) {
                    badge.innerText = response.cart_count;
                } else {
                    badge.classList.add('d-none');
                }
            }
        }
    });
}

/**
 * Update quantity of an item in cart
 * @param {number} itemId 
 * @param {number} qty 
 */
function updateCartQty(itemId, qty) {
    updateItemQty(itemId, qty);
}

/**
 * Render cart items on the Cart view page dynamically
 */
function loadCartDetails() {
    const itemsContainer = document.getElementById('cart-items-list');
    if (!itemsContainer) return;

    fetch('../api/cart_action.php?action=get')
    .then(r => r.json())
    .then(response => {
        if (!response.success || response.items.length === 0) {
            itemsContainer.innerHTML = `
                <div class="text-center py-5 text-secondary">
                    <i class="bi bi-cart-x text-muted" style="font-size: 3rem;"></i>
                    <h5 class="mt-3 fw-bold">Your cart is empty</h5>
                    <p class="small mb-4">Go to the Browse Menu to add some delicious food!</p>
                    <a href="browse.php" class="btn btn-primary">Browse Menu</a>
                </div>
            `;
            // Hide billing card details
            const billCard = document.getElementById('billing-summary-card');
            if (billCard) billCard.classList.add('d-none');
            return;
        }

        // Show billing card details
        const billCard = document.getElementById('billing-summary-card');
        if (billCard) billCard.classList.remove('d-none');

        let html = '';
        response.items.forEach(item => {
            html += `
                <div class="card-glass p-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <img src="../uploads/${item.image_path}" alt="${item.name}" style="width: 70px; height: 70px; object-fit: cover; border-radius: 8px;">
                        <div>
                            <h6 class="mb-1 fw-bold">${item.name}</h6>
                            <span class="text-secondary small">₹${item.price.toFixed(2)} each</span>
                            <div class="text-muted small mt-1"><i class="bi bi-clock me-1"></i>Prep: ${item.prep_time}m</div>
                        </div>
                    </div>
                    
                    <div class="d-flex align-items-center gap-4 flex-wrap">
                        <div class="d-flex align-items-center border rounded">
                            <button class="btn btn-link btn-sm text-secondary px-2" onclick="updateCartQty(${item.id}, ${item.quantity - 1})"><i class="bi bi-dash-lg"></i></button>
                            <span class="px-2 fw-bold" style="min-width: 25px; text-align: center;">${item.quantity}</span>
                            <button class="btn btn-link btn-sm text-secondary px-2" onclick="updateCartQty(${item.id}, ${item.quantity + 1})"><i class="bi bi-plus-lg"></i></button>
                        </div>
                        <div class="fw-bold text-primary" style="min-width: 80px; text-align: right;">₹${item.total.toFixed(2)}</div>
                        <button class="btn btn-outline-danger btn-sm" onclick="removeFromCart(${item.id})"><i class="bi bi-trash"></i></button>
                    </div>
                </div>
            `;
        });
        
        itemsContainer.innerHTML = html;

        // Populate prices
        document.getElementById('bill-subtotal').innerText = '₹' + response.subtotal.toFixed(2);
        document.getElementById('bill-discount').innerText = '-₹' + response.discount.toFixed(2);
        const gstEl = document.getElementById('bill-gst');
        if (gstEl) gstEl.innerText = '₹' + response.gst.toFixed(2);
        document.getElementById('bill-total').innerText = '₹' + response.total.toFixed(2);
        
        const couponInput = document.getElementById('coupon-code');
        const couponBtn = document.getElementById('coupon-btn');
        if (response.coupon_code) {
            couponInput.value = response.coupon_code;
            couponInput.disabled = true;
            couponBtn.innerText = "Remove";
            couponBtn.className = "btn btn-outline-danger";
            couponBtn.setAttribute('onclick', 'removeCoupon()');
        } else {
            couponInput.value = "";
            couponInput.disabled = false;
            couponBtn.innerText = "Apply";
            couponBtn.className = "btn btn-primary";
            couponBtn.setAttribute('onclick', 'applyCoupon()');
        }
    });
}

function applyCoupon() {
    const code = document.getElementById('coupon-code').value;
    ajaxPost('../api/cart_action.php', {
        action: 'apply_coupon',
        coupon_code: code
    }, function(response) {
        if (response.success) {
            showToast('Success', response.message, 'success');
            loadCartDetails();
        } else {
            showToast('Failed', response.message, 'danger');
        }
    });
}

function removeCoupon() {
    ajaxPost('../api/cart_action.php', {
        action: 'remove_coupon'
    }, function(response) {
        if (response.success) {
            showToast('Success', response.message, 'info');
            loadCartDetails();
        }
    });
}

/**
 * Direct purchase helper - adds item to cart and immediately redirects to cart.php
 * @param {number} itemId
 */
function buyNow(itemId) {
    ajaxPost('../api/cart_action.php', {
        action: 'add',
        item_id: itemId,
        quantity: 1
    }, function(response) {
        if (response.success) {
            window.location.href = 'cart.php';
        } else {
            showToast('Unable to Buy', response.message, 'danger');
        }
    });
}
