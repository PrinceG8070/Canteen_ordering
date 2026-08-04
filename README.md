# College Canteen Ordering & Management System

A modern, responsive, secure digital canteen ecosystem designed with **Core PHP** and **MySQL** for XAMPP local server deployments. The system coordinates orders, dynamically schedules pickup intervals, prioritizes teachers in the kitchen queue, generates digital tokens with unique verification QR codes, and compiles real-time reporting analytics.

---

## 🛠️ Technology Stack

- **Frontend**: HTML5, CSS3 (Vanilla Glassmorphic Design), Bootstrap 5, Vanilla JavaScript, AJAX, Chart.js (via CDN).
- **Backend**: Core PHP 8+ (PDO Transactions, strict input sanitization, CSRF tokens, RBAC sessions).
- **Database**: MySQL.
- **Third-Party Libraries** (Installed via Composer):
  - **PHPMailer**: For transactional email notifications.
  - **DomPDF**: For compiled PDF billing invoices and business reports.
  - **chillerlan/php-qrcode**: For secure, vector SVG-based dynamic pickup QR codes.

---

## 🔑 Default Accounts (Pre-Seeded)

The database includes pre-hashed test profiles for all three roles. Passwords follow the convention: `[role]123` or `[role]password`.

| Role | Username | Password | Purpose / Features |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin` | `admin123` | Control Panel, Menus & Inventory CRUD, User Control, Settings, Reports, Chart.js |
| **Teacher** | `teacher1` | `teacher123` | Quick Reorder, Browse, Priority Booking, Wallet checkout |
| **Teacher** | `teacher2` | `teacher123` | Alternative Teacher Account |
| **Student** | `student1` | `student123` | Cart Checkout, Favorites, Reviews, Support Ticket, Wallet checkout |
| **Student** | `student2` | `student123` | Alternative Student Account |

---

## ⚙️ XAMPP Local Deployment Setup Guide

Follow these steps to import and run the application on your local machine:

### 1. File Placement
Copy the complete `Canteen_ordering` project folder and paste it into your XAMPP web directory:
```
C:\xampp\htdocs\Canteen_ordering\
```

### 2. Enable GD PHP Extension
The DomPDF and QR Code generator require XAMPP's graphic rendering libraries.
1. Open the XAMPP Control Panel.
2. Click the **Config** button next to Apache, and select **PHP (php.ini)**.
3. Search for the line: `;extension=gd`
4. Remove the semi-colon `;` to uncomment and activate it:
   ```ini
   extension=gd
   ```
5. Save the file and close it.

### 3. Start Servers
1. Open XAMPP Control Panel.
2. Start the **Apache** web server.
3. Start the **MySQL** database server.

### 4. Database Setup & Seeding
Our database connection utility automatically sets up the database named `canteen_db` on connect. To seed the database with all categories, inventory levels, menu items, reviews, coupons, and default users:
- **CLI Method** (Recommended - from project root folder):
  ```bash
  C:\xampp\php\php.exe database/seed.php
  ```
- **Web Method**:
  Simply access `http://localhost/Canteen_ordering/index.php` in your browser. (The database will create itself, and you can run the seeder script dynamically).

### 5. Access Portals
Once seeded, open your browser and navigate to:
- **Main Portal**: `http://localhost/Canteen_ordering/` (Redirects to Consolidated Login screen).
- **TV Display Queue Board**: `http://localhost/Canteen_ordering/display.php` (Auto-refresh counter screen).

---

## 💡 System Design Highlights

### ⚡ Smart Pickup Scheduling
Pickup intervals are grouped in **15-minute increments** (e.g. 12:15, 12:30, 12:45). The default is always **Current Time + 30-Minute preparation buffer** (aligned to the next slot). 
Slot bookings check real-time capacities (`max_orders_per_slot`). If a slot is fully occupied, checkout automatically disables that selection to prevent kitchen congestion.

### 🏫 Teacher Priority Queue
Teacher orders automatically receive a priority rank boost within their targeted pickup slot. The queue sorting is governed by:
1. `pickup_time` ASC (ensuring food is made for the closest delivery targets first).
2. `role_priority` ASC (Teachers always jump ahead of students in identical slots).
3. `created_at` ASC (First-Come, First-Served within the same priority level).

### 🚨 Automatic Sold Out Status
Menu items are linked to raw ingredients in the `inventory` table. When an order is placed, or if an administrator edits inventory stock levels, an automatic dependency check is triggered. If any ingredient falls below the required quantity for a food item (or if the item's daily preparation limit reaches zero), the system flags the item as **Sold Out**, preventing further orders.
