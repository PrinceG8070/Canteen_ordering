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

    // Use event delegation to handle clicks on the theme toggle button robustly
    document.addEventListener('click', function(e) {
        const themeToggleBtn = e.target.closest('#theme-toggle');
        if (themeToggleBtn) {
            e.preventDefault();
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
    });

    // 2. Auto-hide alerts after 5 seconds
    const alerts = document.querySelectorAll('.alert-dismissible');
    alerts.forEach(function(alert) {
        setTimeout(function() {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            if (bsAlert) bsAlert.close();
        }, 5000);
    });
}

if (document.readyState !== 'loading') {
    initApp();
} else {
    document.addEventListener('DOMContentLoaded', initApp);
}

/**
 * Updates the theme toggle button icon
 * @param {string} theme 
 */
function updateThemeToggleIcon(theme) {
    const icon = document.querySelector('#theme-toggle i');
    if (!icon) return;
    if (theme === 'dark') {
        icon.className = 'bi bi-sun';
    } else {
        icon.className = 'bi bi-moon-stars';
    }
}

/**
 * Dynamic Toast Notification Builder
 * @param {string} title 
 * @param {string} message 
 * @param {string} type 'success' | 'danger' | 'warning' | 'info'
 */
function showToast(title, message, type = 'info') {
    let container = document.getElementById('toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '9999';
        document.body.appendChild(container);
    }

    const toastId = 'toast-' + Date.now();
    const bgClass = type === 'success' ? 'bg-success text-white' : 
                    type === 'danger' ? 'bg-danger text-white' :
                    type === 'warning' ? 'bg-warning text-dark' : 'bg-info text-white';

    const toastHTML = `
        <div id="${toastId}" class="toast align-items-center ${bgClass} border-0 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="d-flex">
                <div class="toast-body">
                    <strong>${title}</strong>: ${message}
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    `;

    container.insertAdjacentHTML('beforeend', toastHTML);
    const toastEl = document.getElementById(toastId);
    const toast = new bootstrap.Toast(toastEl, { delay: 4000 });
    toast.show();

    toastEl.addEventListener('hidden.bs.toast', function() {
        toastEl.remove();
    });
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
    .then(response => {
        if (!response.ok) {
            throw new Error('Network response was not ok');
        }
        return response.json();
    })
    .then(jsonData => {
        if (successCallback) successCallback(jsonData);
    })
    .catch(error => {
        console.error('AJAX Error:', error);
        if (errorCallback) errorCallback(error);
        else showToast('System Error', 'Failed to complete transaction. Please try again.', 'danger');
    });
}
