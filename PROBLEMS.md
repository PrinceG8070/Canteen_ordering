# YummyGo Canteen Ordering System — Problem Audit & Issue Tracker

> **Last Updated**: 2026-09-04  
> **Repository**: `PrinceG8070/Canteen-order-System`  
> **Status**: Active Issue Tracker  
> **Summary**: This document details all identified bugs, syntax errors, security vulnerabilities, query discrepancies, and architectural flaws discovered across the YummyGo codebase.

---

## Issue Summary Matrix

| ID | Issue Title | Severity | Affected Area | File(s) | Status |
|---|---|---|---|---|---|
| **BUG-01** | Unclosed `<script>` tag breaking Floating Cart Button DOM & JS | 🔴 **CRITICAL** | Student & Teacher Browse Menu | [`student/browse.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/student/browse.php#L759-L965) | ✅ Resolved |
| **BUG-02** | Undefined `sanitize()` fatal PHP error crashing TV display | 🔴 **CRITICAL** | TV Queue Display Board | [`display.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/display.php#L229) | ✅ Resolved |
| **BUG-03** | Broken category filtering on Public Landing Page | 🟠 **HIGH** | Homepage / Public Menu | [`index.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/index.php#L196-L201) | ✅ Resolved |
| **BUG-04** | Admin order cancellation missing wallet refund & inventory restoral | 🟠 **HIGH** | Admin Dashboard / Financial Integrity | [`admin/dashboard.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/dashboard.php#L110-L145) | ✅ Resolved |
| **BUG-05** | Student self-registration dead-end / disabled redirect | 🟠 **HIGH** | User Onboarding & Auth | [`register.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/register.php), [`auth/register_process.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/auth/register_process.php) | ✅ Resolved |
| **BUG-06** | State-mutating GET requests lacking CSRF protection | 🟡 **MEDIUM** | Admin Management Endpoints | [`admin/users.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/users.php), [`admin/menu.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/menu.php), [`admin/inventory.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/inventory.php) | ✅ Resolved |
| **BUG-07** | Unthrottled public polling on live queue endpoint | 🟡 **MEDIUM** | Real-time Queue API | [`api/queue_update.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/api/queue_update.php#L1-L50) | ✅ Resolved |
| **BUG-08** | Legacy SQL migration scripts out of sync with current schema | 🟢 **LOW** | Database Migrations | [`database/migrate_data.sql`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/database/migrate_data.sql), [`database/restructure_db.sql`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/database/restructure_db.sql) | ⚠️ Open |
| **BUG-09** | Session storage directory accumulating unpruned session files | 🟢 **LOW** | System Performance & Storage | [`sessions/`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/sessions) | ⚠️ Open |

---

## Detailed Problem Catalog

---

### 🔴 BUG-01: Unclosed `<script>` Tag Breaking Floating Cart Button DOM & JS Execution
- **Severity**: Critical
- **Affected Role / Area**: Student & Teacher Browse Menu (`browse.php`)
- **File**: [`student/browse.php:759-965`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/student/browse.php#L759-L965) (Also affects [`teacher/browse.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/teacher/browse.php) via delegation)
- **Root Cause**:
  In [`student/browse.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/student/browse.php#L759), a `<script>` tag is opened for `toggleFavorite()` and search debounce logic. However, the closing `</script>` tag was omitted before line 951 (`<?php $initialCartCount = 0; ... ?> <button class="floating-cart-btn" ...>`). As a result, the Floating Cart HTML button and the subsequent `includes/footer.php` script tags are parsed as raw JavaScript strings by the browser.
- **Impact**:
  1. Browser logs `Uncaught SyntaxError: Unexpected token '<'` upon loading `browse.php`.
  2. The floating cart button fails to render as an HTML DOM node.
  3. Subsequent scripts in `footer.php` (such as `bootstrap.bundle.min.js`, `app.js`, and `cart.js`) may fail to initialize or attach their event listeners properly.
- **Reproduction**:
  1. Log in as a Student or Teacher.
  2. Navigate to `student/browse.php`.
  3. Inspect Browser Console (F12) → observe syntax error; observe floating cart button missing or unstyled inside script context.
- **Recommended Fix**:
  Close the `<script>` tag at line 950 immediately after `performSearch()` and the `DOMContentLoaded` listener before emitting the floating cart button HTML:
  ```html
          });
      }
  });
  </script>

  <?php
  $initialCartCount = 0;
  if (isset($_SESSION['cart'])) {
      foreach ($_SESSION['cart'] as $qty) {
          $initialCartCount += (int)$qty;
      }
  }
  ?>
  <button class="floating-cart-btn <?php echo $initialCartCount > 0 ? 'show' : ''; ?>" id="floating-cart-btn" onclick="toggleDominosCartDrawer(true)" aria-label="View Cart">
      <i class="bi bi-cart-plus"></i>
      <span class="floating-cart-badge" id="floating-cart-badge"><?php echo $initialCartCount; ?></span>
  </button>
  ```

---

### 🔴 BUG-02: Undefined `sanitize()` Function Call Crashing Standalone TV Display
- **Severity**: Critical
- **Affected Role / Area**: TV Queue Display Board (`display.php`)
- **File**: [`display.php:7, 229`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/display.php#L229)
- **Root Cause**:
  Line 7 of [`display.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/display.php#L7) only includes `includes/db_connect.php`. At line 229, the announcement ticker attempts to output `<?php echo sanitize($announcement); ?>`. The function `sanitize()` is defined inside `includes/auth_helper.php`, which is never required by `display.php`.
- **Impact**:
  When accessed in any browser or TV screen, `display.php` throws a PHP Fatal Error: `Fatal error: Uncaught Error: Call to undefined function sanitize() in display.php:229`. The entire live queue board fails to load.
- **Reproduction**:
  1. Open `http://localhost/Canteen_ordering/display.php` in a browser.
  2. The page crashes with an HTTP 500 / fatal PHP error.
- **Recommended Fix**:
  Add `require_once __DIR__ . '/includes/auth_helper.php';` at line 8 of `display.php`, or replace `sanitize($announcement)` with standard `htmlspecialchars($announcement, ENT_QUOTES, 'UTF-8')`.

---

### 🟠 BUG-03: Broken Category Filters on Public Landing Page
- **Severity**: High
- **Affected Role / Area**: Homepage / Public Menu (`index.php`)
- **File**: [`index.php:196-201, 427-435`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/index.php#L196-L201)
- **Root Cause**:
  In [`index.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/index.php), the JavaScript filter logic checks for hardcoded legacy names:
  ```javascript
  if (filterVal === 'Maggi' && categoryName === 'Maggi Specials') ...
  else if (filterVal === 'Snacks' && categoryName === 'Crunchy Bites') ...
  else if (filterVal === 'Beverages' && (categoryName === 'Hot Beverages' || categoryName === 'Cold Drinks')) ...
  else if (filterVal === 'Desserts' && categoryName === 'Desserts') ...
  ```
  However, the database seeded categories are `Breakfast`, `Lunch`, `Snacks`, `Beverages`, and `Dessert`.
- **Impact**:
  Clicking any category filter button (`Maggi`, `Snacks`, `Beverages`, `Desserts`) hides 100% of the food items on the public menu. Furthermore, `Breakfast` and `Lunch` categories are missing from the filter tab list.
- **Reproduction**:
  1. Open `index.php` without logging in.
  2. Scroll to "Browse Canteen Offerings".
  3. Click "Snacks", "Beverages", or "Desserts".
  4. Notice all food cards disappear and sections remain empty.
- **Recommended Fix**:
  1. Dynamically render category buttons in `index.php` from `$categoriesList` fetched from the database.
  2. Update JavaScript matching logic to compare `categoryName.toLowerCase() === filterVal.toLowerCase()` or match category IDs directly.

---

### 🟠 BUG-04: Admin Order Cancellation Missing Wallet Refund & Inventory Restoral
- **Severity**: High
- **Affected Role / Area**: Kitchen & Admin Dashboard (`admin/dashboard.php`)
- **File**: [`admin/dashboard.php:110-145`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/dashboard.php#L110-L145)
- **Root Cause**:
  When an admin changes an order status to `cancelled` via the dashboard quick action (`dashboard.php?action=cancelled&order_id=...`), the script only executes:
  `UPDATE orders SET status = 'cancelled' WHERE id = ?`.
  Unlike user cancellation in [`includes/order_tracker_view.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/includes/order_tracker_view.php), it fails to:
  1. Check if the payment method was `wallet` and payment status was `completed` / `paid`, and refund the user's wallet balance in `users` / `students`.
  2. Insert a wallet refund transaction record into `wallet_transactions`.
  3. Call `refundInventoryForOrder($pdo, $ordId)` from `includes/inventory_helper.php` to restore deducted stock quantities.
- **Impact**:
  Customers whose orders are rejected or cancelled by the canteen staff lose their wallet money, and the kitchen inventory count remains permanently inaccurate.
- **Reproduction**:
  1. Place an order as a Student using Wallet balance.
  2. Log in as Admin and cancel the order from `admin/dashboard.php`.
  3. Check Student wallet balance → funds were not refunded. Check inventory stock → raw materials were not restored.
- **Recommended Fix**:
  In `admin/dashboard.php`, when `$action === 'cancelled'`, invoke `refundInventoryForOrder($pdo, $ordId)` and execute wallet refund transaction if paid via wallet.

---

### 🟠 BUG-05: Student Self-Registration Disabled / Dead-End Redirect
- **Severity**: High
- **Affected Role / Area**: User Onboarding & Authentication
- **File**: [`register.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/register.php), [`auth/register_process.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/auth/register_process.php)
- **Root Cause**:
  `register.php` and `auth/register_process.php` contain only immediate redirects to `login.php`. No registration form or backend account creation handler is implemented for prospective students.
- **Impact**:
  New college students cannot register accounts independently; they must be manually created by administrators in `admin/users.php` or seeded via SQL.
- **Reproduction**:
  1. Navigate to `/register.php`.
  2. Instantly redirected back to `/login.php`.
- **Recommended Fix**:
  Implement a secure registration form with validation for College ID, Department, Name, Email, Password, and default starting wallet balance, or explicitly document in the UI that student accounts are managed centrally by the college administration.

---

### 🟡 BUG-06: State-Mutating Actions Lacking CSRF Protection via GET Requests
- **Severity**: Medium
- **Affected Role / Area**: Admin Management (`users.php`, `menu.php`, `inventory.php`, `dashboard.php`)
- **File**:
  - [`admin/users.php:186, 222`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/users.php#L186)
  - [`admin/menu.php:120`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/menu.php#L120)
  - [`admin/inventory.php:71`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/inventory.php#L71)
  - [`admin/dashboard.php:109`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/dashboard.php#L109)
- **Root Cause**:
  Destructive operations (deleting users, deleting menu items, deleting raw ingredients, and toggling user active status) are handled via HTTP `GET` parameters (e.g. `users.php?delete_user=5` or `menu.php?delete=12`) without CSRF token verification.
- **Impact**:
  Vulnerable to Cross-Site Request Forgery (CSRF). If an authenticated administrator is tricked into visiting a malicious webpage or clicking an embedded image link, an attacker could silently trigger account deactivations or menu item deletions.
- **Recommended Fix**:
  Convert all delete and toggle actions into `POST` forms with `<input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">` and validate tokens with `validateCSRFToken()`.

---

### 🟡 BUG-07: Unthrottled Public Polling on Live Queue Endpoint
- **Severity**: Medium
- **Affected Role / Area**: Real-time TV Queue API
- **File**: [`api/queue_update.php:1-50`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/api/queue_update.php#L1-L50)
- **Root Cause**:
  [`api/queue_update.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/api/queue_update.php) executes heavy SQL queries (`AVG(TIMESTAMPDIFF(...))` and multiple `SELECT` joins) every 3 seconds per client connection with no rate limiting, authentication requirement, or HTTP caching headers (`Cache-Control`, `ETag`).
- **Impact**:
  Multiple active TV screens or open browser tabs can cause unnecessary database CPU load under heavy campus traffic.
- **Recommended Fix**:
  Add basic rate limiting / cache header response (e.g. `Cache-Control: max-age=2`) or debounce client requests to 5-10 second intervals.

---

### 🟢 BUG-08: Legacy Database SQL Migration Scripts Out of Sync with Schema
- **Severity**: Low
- **Affected Role / Area**: Database Setup & Migrations
- **File**: [`database/migrate_data.sql`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/database/migrate_data.sql), [`database/restructure_db.sql`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/database/restructure_db.sql)
- **Root Cause**:
  The backup and restructure scripts contain legacy column references (`users.id` vs `users.user_id`, `orders.token` vs `orders.token_number`) that conflict with the production `database/schema.sql` and `database/seed.php`.
- **Impact**:
  Running legacy SQL files on a fresh database environment leads to schema corruption or foreign key constraint errors.
- **Recommended Fix**:
  Archive or update legacy SQL files with clear headers indicating they are historical migration scripts, and standardize on `database/schema.sql` and `database/seed.php`.

---

### 🟢 BUG-09: Unpruned PHP Session Storage Directory
- **Severity**: Low
- **Affected Role / Area**: Server Environment & Session Management
- **File**: [`sessions/`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/sessions)
- **Root Cause**:
  The custom `sessions/` directory in the repository root stores active session files generated by `session_save_path()`. In Windows/local environments without automatic session garbage collection cron jobs, stale session files accumulate indefinitely.
- **Impact**:
  Workspace bloat and potential filesystem lookup slowdown over extended periods of time.
- **Recommended Fix**:
  Add `.gitignore` entry for `sessions/*` (excluding `.gitkeep`) and ensure automated session garbage cleanup (`session.gc_probability = 1`, `session.gc_divisor = 100`).

---

## Recommended Action Plan

1. **Phase 1 (Immediate Fixes — Critical & High Impact)**:
   - Fix unclosed `<script>` tag in [`student/browse.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/student/browse.php).
   - Fix missing `auth_helper.php` include in [`display.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/display.php).
   - Fix category filter mapping in [`index.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/index.php).
   - Implement wallet refund & inventory restoral on Admin order cancellation in [`admin/dashboard.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/dashboard.php).

2. **Phase 2 (Security & Hardening)**:
   - Migrate Admin `GET` delete/toggle actions in [`admin/users.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/users.php), [`admin/menu.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/menu.php), and [`admin/inventory.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/admin/inventory.php) to CSRF-protected `POST` requests.
   - Add caching headers and rate limiting to [`api/queue_update.php`](file:///c:/Users/Mr.Gupta/OneDrive/Apps/Desktop/Canteen_ordering/api/queue_update.php).
