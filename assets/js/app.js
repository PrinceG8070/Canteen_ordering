/**
 * Global Javascript Utilities
 * College Canteen Ordering & Management System
 */

function initApp() {
    // 1. Theme Management (Dark / Light Mode)
    let savedTheme = 'light';
    try {
        savedTheme = localStorage.getItem('theme') || 'light';
    } catch (e) {
        // Handle disabled localStorage gracefully
    }
    document.documentElement.setAttribute('data-theme', savedTheme);
    updateThemeToggleIcon(savedTheme);

    // Use event delegation to handle clicks on any theme toggle button robustly
    document.addEventListener('click', function(e) {
        const themeToggleBtn = e.target.closest('.theme-toggle-btn');
        if (themeToggleBtn) {
            e.preventDefault();
            e.stopPropagation();
            toggleTheme();
        }
    });

    // 2. Auto-hide alerts after 5 seconds safely
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            if (typeof bootstrap !== 'undefined' && bootstrap.Alert) {
                try {
                    const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
                    if (bsAlert) bsAlert.close();
                } catch (e) {
                    alert.remove();
                }
            } else {
                alert.remove();
            }
        }, 5000);
    });
}

if (document.readyState !== 'loading') {
    initApp();
} else {
    document.addEventListener('DOMContentLoaded', initApp);
}

/**
 * Toggles theme between dark and light mode
 */
function toggleTheme() {
    const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
    const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
    document.documentElement.setAttribute('data-theme', newTheme);
    try {
        localStorage.setItem('theme', newTheme);
    } catch (err) {
        // Handle disabled localStorage gracefully
    }
    updateThemeToggleIcon(newTheme);
}
window.toggleTheme = toggleTheme;

/**
 * Updates the theme toggle button icon
 * @param {string} theme 
 */
function updateThemeToggleIcon(theme) {
    const icons = document.querySelectorAll('.theme-toggle-btn i');
    icons.forEach(function(icon) {
        if (theme === 'dark') {
            icon.className = 'bi bi-sun';
        } else {
            icon.className = 'bi bi-moon-stars';
        }
    });
}

/**
 * Dynamic Toast Notification Builder
 * @param {string} title 
 * @param {string} message 
 * @param {string} type 'success' | 'danger' | 'warning' | 'info'
 */
let notificationTimeout = null;

function showToast(title, message, type = 'info') {
    // 1. Find or create the persistent notification container
    let container = document.getElementById('notification-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'notification-container';
        container.className = 'toast-container position-fixed top-0 end-0 p-3';
        container.style.cssText = 'position: fixed !important; top: 90px !important; right: 24px !important; z-index: 9999999 !important; pointer-events: none !important;';
        document.body.appendChild(container);
    }

    // 2. Cancel the previous notification timeout
    if (notificationTimeout) {
        clearTimeout(notificationTimeout);
        notificationTimeout = null;
    }

    // 3. Find and remove the existing active notification element immediately
    const existing = document.getElementById('active-notification');
    if (existing) {
        existing.remove();
    }

    // 4. Create ONE notification element with pure CSS transitions (never steals focus or affects scroll)
    const toastEl = document.createElement('div');
    toastEl.id = 'active-notification';
    toastEl.className = `toast toast-custom toast-${type} align-items-center border-0 show`;
    toastEl.setAttribute('role', 'status');
    toastEl.setAttribute('aria-live', 'polite');
    toastEl.setAttribute('tabindex', '-1');
    toastEl.style.cssText = 'pointer-events: auto !important; opacity: 1 !important; transition: opacity 0.25s ease, transform 0.25s ease !important;';

    const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    const closeBtnClass = isDark ? 'btn-close-white' : '';

    // 5. Populate text and structure
    toastEl.innerHTML = `
        <div class="d-flex align-items-center">
            <div class="toast-body flex-grow-1">
                <strong>${escapeHtml(title)}</strong>: ${escapeHtml(message)}
            </div>
            <button type="button" class="btn-close ${closeBtnClass} me-3" aria-label="Close" onclick="this.closest('.toast').remove()" style="min-width:auto; min-height:auto;"></button>
        </div>
    `;

    container.appendChild(toastEl);

    // 6. Auto hide and remove after 3 seconds with smooth CSS fade out
    notificationTimeout = setTimeout(() => {
        toastEl.style.opacity = '0';
        toastEl.style.transform = 'translateY(-8px)';
        setTimeout(() => {
            if (toastEl.parentNode) {
                toastEl.remove();
            }
        }, 260);
    }, 3000);
}


/**
 * AJAX Helper Wrapper using fetch
 * @param {string} url 
 * @param {object} data 
 * @param {function} successCallback 
 * @param {function} errorCallback 
 */
function ajaxPost(url, data, successCallback, errorCallback) {
    // Generate URLSearchParams
    const params = new URLSearchParams();
    for (const key in data) {
        params.append(key, data[key]);
    }

    fetch(url, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: params.toString()
    })
    .then(async response => {
        let jsonData = null;
        try {
            jsonData = await response.json();
        } catch (e) {
            // Non-JSON response
        }

        if (!response.ok) {
            const errorMsg = (jsonData && jsonData.message) ? jsonData.message : `Server returned status ${response.status}`;
            const err = new Error(errorMsg);
            err.status = response.status;
            err.data = jsonData;
            throw err;
        }

        return jsonData;
    })
    .then(jsonData => {
        if (successCallback) successCallback(jsonData);
    })
    .catch(error => {
        console.error('AJAX Error:', error);
        if (errorCallback) {
            errorCallback(error);
        } else {
            const displayMsg = (error && error.message) ? error.message : 'Failed to complete transaction. Please try again.';
            showToast('System Error', displayMsg, 'danger');
        }
    });
}

window.pendingFavoriteToggles = window.pendingFavoriteToggles || {};
window.favoriteState = window.favoriteState || {};

/**
 * Resolves the dynamic favorite toggle API endpoint URL
 * @return {string}
 */
function getFavoriteApiUrl() {
    if (typeof window !== 'undefined' && window.location) {
        const path = window.location.pathname || '';
        if (path.endsWith('browse.php') || path.endsWith('favorites.php')) {
            return path.replace('favorites.php', 'browse.php');
        }
        if (path.includes('/teacher/')) {
            return (window.BASE_URL ? (window.BASE_URL.replace(/\/+$/, '') + '/teacher/browse.php') : '../teacher/browse.php');
        }
        if (path.includes('/student/')) {
            return (window.BASE_URL ? (window.BASE_URL.replace(/\/+$/, '') + '/student/browse.php') : '../student/browse.php');
        }
    }
    const role = (typeof window !== 'undefined' && window.USER_ROLE) ? window.USER_ROLE : 'student';
    const base = (typeof window !== 'undefined' && window.BASE_URL) ? window.BASE_URL.replace(/\/+$/, '') : '';
    return (base ? base + '/' : '') + role + '/browse.php';
}
window.getFavoriteApiUrl = getFavoriteApiUrl;

/**
 * Global Shared Favorite Toggle System
 * Handles desktop & mobile favorites with idempotent actions, optimistic UI, and in-flight locking
 */
function toggleFavorite(btn, itemId, event) {
    const ev = event || window.event;
    if (ev) {
        if (typeof ev.preventDefault === 'function') ev.preventDefault();
        if (typeof ev.stopPropagation === 'function') ev.stopPropagation();
        if (typeof ev.stopImmediatePropagation === 'function') ev.stopImmediatePropagation();
        try { ev.returnValue = false; } catch (e) {}
    }

    window.pendingFavoriteToggles = window.pendingFavoriteToggles || {};
    window.favoriteState = window.favoriteState || {};

    const id = parseInt(itemId, 10);
    if (!id || id <= 0) return false;
    if (window.pendingFavoriteToggles[id]) return false;
    window.pendingFavoriteToggles[id] = true;

    // Find all matching buttons on the DOM for this item (Grid, Carousels, etc.)
    const matchingBtns = document.querySelectorAll(`.btn-favorite-circle[data-favorite-id="${id}"]`);
    const targetBtns = matchingBtns.length > 0 ? matchingBtns : (btn ? [btn] : []);

    // Determine current state: check DOM button class or cached state
    let isCurrentlyFav = false;
    if (btn && btn.classList) {
        isCurrentlyFav = btn.classList.contains('favorited');
    } else if (matchingBtns.length > 0) {
        isCurrentlyFav = matchingBtns[0].classList.contains('favorited');
    } else if (typeof window.favoriteState[id] !== 'undefined') {
        isCurrentlyFav = !!window.favoriteState[id];
    }

    const targetAction = isCurrentlyFav ? 'remove' : 'add';
    const newFavState = !isCurrentlyFav;

    // Optimistically update UI
    targetBtns.forEach(b => {
        b.classList.add('pop');
        setTimeout(() => b.classList.remove('pop'), 250);
        if (newFavState) {
            b.classList.add('favorited');
            const icon = b.querySelector('i');
            if (icon) icon.className = 'bi bi-star-fill text-warning';
        } else {
            b.classList.remove('favorited');
            const icon = b.querySelector('i');
            if (icon) icon.className = 'bi bi-star';
        }
    });

    // Move marked item to the top of the menu grid
    const menuGrid = document.getElementById('food-menu-grid');
    if (menuGrid) {
        const foodCard = menuGrid.querySelector(`.food-card[data-food-card-id="${id}"]`);
        if (foodCard) {
            if (newFavState) {
                menuGrid.prepend(foodCard);
            } else {
                const remainingFavs = Array.from(menuGrid.querySelectorAll('.food-card')).filter(c => {
                    const favBtn = c.querySelector('.btn-favorite-circle');
                    return favBtn && favBtn.classList.contains('favorited') && c !== foodCard;
                });
                if (remainingFavs.length > 0) {
                    const lastFav = remainingFavs[remainingFavs.length - 1];
                    if (lastFav.nextSibling) {
                        menuGrid.insertBefore(foodCard, lastFav.nextSibling);
                    } else {
                        menuGrid.appendChild(foodCard);
                    }
                }
            }
        }
    }

    const formData = new FormData();
    formData.append('toggle_favorite', '1');
    formData.append('menu_item_id', id);
    formData.append('action', targetAction);

    const endpoint = getFavoriteApiUrl();

    fetch(endpoint, {
        method: 'POST',
        body: formData,
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(r => r.json())
    .then(data => {
        delete window.pendingFavoriteToggles[id];
        if (data.status === 'added') {
            window.favoriteState[id] = true;
            targetBtns.forEach(b => {
                b.classList.add('favorited');
                const icon = b.querySelector('i');
                if (icon) icon.className = 'bi bi-star-fill text-warning';
            });
            if (menuGrid) {
                const foodCard = menuGrid.querySelector(`.food-card[data-food-card-id="${id}"]`);
                if (foodCard) menuGrid.prepend(foodCard);
            }
            showToast('Saved to Favorites', 'Item added to your favorites.', 'success');
        } else if (data.status === 'removed') {
            window.favoriteState[id] = false;
            targetBtns.forEach(b => {
                b.classList.remove('favorited');
                const icon = b.querySelector('i');
                if (icon) icon.className = 'bi bi-star';
            });
            showToast('Removed from Favorites', 'Item removed from your favorites.', 'info');

            // If on favorites page, smoothly animate and remove the card
            const favCard = document.getElementById('fav-card-' + id);
            if (favCard) {
                favCard.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                favCard.style.opacity = '0';
                favCard.style.transform = 'scale(0.95)';
                setTimeout(() => {
                    favCard.remove();
                    const favGrid = document.getElementById('favorites-grid');
                    if (favGrid && favGrid.querySelectorAll('.food-card').length === 0) {
                        favGrid.innerHTML = `
                            <div class="col-12 text-center py-5 text-secondary" style="grid-column: 1 / -1;">
                                <i class="bi bi-star text-muted" style="font-size: 3rem;"></i>
                                <h5 class="mt-3 fw-bold">No favorites saved yet</h5>
                                <p class="small mb-4">Tap the star icon on any food item in the browse menu to save it here!</p>
                                <a href="browse.php" class="btn-add-to-cart-gradient d-flex align-items-center justify-content-center" style="width: 200px; margin: 0 auto;">Browse Menu</a>
                            </div>
                        `;
                    }
                }, 300);
            }
        } else {
            // Revert state if unexpected response
            targetBtns.forEach(b => {
                if (isCurrentlyFav) {
                    b.classList.add('favorited');
                    const icon = b.querySelector('i');
                    if (icon) icon.className = 'bi bi-star-fill text-warning';
                } else {
                    b.classList.remove('favorited');
                    const icon = b.querySelector('i');
                    if (icon) icon.className = 'bi bi-star';
                }
            });
            showToast('Notice', data.message || 'Could not update favorite.', 'warning');
        }
    })
    .catch(err => {
        delete window.pendingFavoriteToggles[id];
        // Revert optimistic update on network failure
        targetBtns.forEach(b => {
            if (isCurrentlyFav) {
                b.classList.add('favorited');
                const icon = b.querySelector('i');
                if (icon) icon.className = 'bi bi-star-fill text-warning';
            } else {
                b.classList.remove('favorited');
                const icon = b.querySelector('i');
                if (icon) icon.className = 'bi bi-star';
            }
        });
        console.error('Favorite toggle error:', err);
        showToast('Error', 'Unable to update favorites right now.', 'danger');
    });

    return false;
}
window.toggleFavorite = toggleFavorite;

/**
 * Escapes HTML characters in strings for secure DOM injection
 * @param {string} str 
 * @return {string}
 */
function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

