# Event Ticketing System (PHP + MySQL / XAMPP)

A simple event ticketing web application built with PHP (mysqli) and MySQL.
It supports admin event management, seat selection with temporary holds, checkout/purchase, and customer ticket cancellation with a clear refund policy.

## 1) Requirements

- Windows + **XAMPP** (Apache + MySQL)
- Browser (Chrome/Edge)
- phpMyAdmin (included with XAMPP)

## 2) Project Location (Important)

This project is designed to run inside XAMPP’s `htdocs`.

Expected folders on your machine:

- `C:\xampp\htdocs\event-ticketing-system\` (convenience redirect entry)
- `C:\xampp\htdocs\event-ticketing-system\event-ticketing-system\` (the real app + git repo)

Main URL:

- `http://localhost/event-ticketing-system/` (redirects to the real app)
- Real app login: `http://localhost/event-ticketing-system/event-ticketing-system/login.php`

## 3) Configure the App

Edit:

- `config.php`

Default settings are XAMPP-friendly:

- DB host: `localhost`
- DB user: `root`
- DB password: empty
- DB name: `event_ticketing`

Also verify:

- `SITE_URL` in `config.php` matches your URL. In this workspace it is:
  - `http://localhost/event-ticketing-system/event-ticketing-system`

> Tip: `config.example.php` is a reference file showing the expected constants.

## 4) Database Setup (phpMyAdmin) — Step by Step

### Step 1 — Start Services

1. Open **XAMPP Control Panel**
2. Start:
   - **Apache**
   - **MySQL**

### Step 2 — Open phpMyAdmin

Go to:

- `http://localhost/phpmyadmin/`

### Step 3 — Import SQL in the Correct Order

There are 2 core SQL scripts:

1. `sql/database.sql` (creates the database)
2. `sql/schema.sql` (tables, procedures, triggers, seed data)

Run them in this order:

1. Open phpMyAdmin → click **SQL** tab
2. Paste/run **`sql/database.sql`**
3. Paste/run **`sql/schema.sql`**

#### If you already imported earlier and demo login failed

Run:

- `sql/demo account.sql`

This fixes demo users’ password hashes.

### About the “#1046 No database selected” error

If you see `#1046 No database selected`, it means MySQL doesn’t know which database to use.
This project is defensive: `sql/schema.sql` includes:

- `CREATE DATABASE IF NOT EXISTS event_ticketing;`
- `USE event_ticketing;`

So it should work even if you forget to select the DB.

## 5) Run the Web App

1. Start Apache + MySQL in XAMPP
2. In your browser, open:
   - `http://localhost/event-ticketing-system/`
3. You will be redirected to the login page.

## 6) Demo Accounts

Seed users are inserted by `sql/schema.sql`.

- Admin
  - Username: `admin`
  - Password: `admin123`
- Customers
  - Username: `john_doe` / Password: `admin123`
  - Username: `jane_smith` / Password: `admin123`

> The login page intentionally does NOT show demo credentials.

## 7) Main Features (What Each Page Does)

### Authentication

- `login.php` — Login UI (also shows one-time flash messages)
- `login_action.php` — Validates user/password, regenerates session ID, upserts into `sessions`
- `logout_action.php` — Clears session record + destroys PHP session + redirects with flash message

### Admin (Event Management)

- `admin_dashboard.php` — Lists events + seat summary (via DB view)
- `admin_event_form.php` — Add/Edit event
  - When adding a new event, it generates seats automatically via `generate_seats_for_event()`
- `admin_event_delete.php` — Delete event (blocks delete if there are orders)
- `admin_event_seats.php` — Seat map + held/sold details

### Customer (Browse, Hold Seats, Checkout)

- `customer_dashboard.php` — Upcoming events + your active holds + recent orders
- `seatmap.php?event_id=...` — Seat selection (VIP/regular pricing) and “Hold” seats
- `checkout.php?event_id=...` — Purchases seats that are currently held for that event

### Customer Cancellation + Refund Policy

- `cancel_order.php?order_id=...`
  - Shows the cancellation policy
  - Requires checkbox confirmation
  - Cancels the order and applies refund rule based on how close the event date/time is

## 8) How Booking Works (Important Logic)

### Seat Hold (Concurrency-safe)

The DB stored procedure `hold_seat`:

- Locks the seat row (`SELECT ... FOR UPDATE`)
- Only allows holding if seat is `available`
- Sets seat to `held` and inserts a row into `holds` with an expiry time

The app calls this procedure from `seatmap.php`.

### Checkout → Seats Become Sold

In `checkout.php`:

- An order is created in `orders`
- Seat lines are inserted into `order_items`
- Then `orders.payment_status` is updated to `completed`

A DB trigger `after_order_complete` then:

- Marks seats in that order as `sold`
- Deletes matching hold rows

### Expired Holds

`utility_functions.php` contains `clean_expired_holds()` which:

- Frees seats whose hold has expired
- Deletes expired hold rows

This is called on login and on customer pages.

## 9) Cancellation Policy (Customer)

When a customer clicks **Cancel**, the system shows:

- Cancel **7 days or more** before the event → **100% refund**
- Cancel **3 days or more** before the event → **50% refund**
- Cancel **within 2 days** → **0% refund**

The customer must tick the checkbox to confirm understanding.

Implementation details:

- The order is marked `payment_status = 'refunded'`
- Seats in that order are released back to `available`

> Note: This project simulates refunds logically in the database (no payment gateway integration).

## 10) Utilities / Helper Functions

`utility_functions.php` includes:

- `get_db_connection()`
- `check_admin()`, `check_customer()`
- `set_flash()`, `consume_flash()`
- `generate_seats_for_event()` (used when admin creates a new event)
- `h()` for HTML escaping

## 11) Troubleshooting

### A) 404 Not Found

Use this URL:

- `http://localhost/event-ticketing-system/`

This folder contains redirect entrypoints:

- `C:\xampp\htdocs\event-ticketing-system\index.php`
- `C:\xampp\htdocs\event-ticketing-system\login.php`

### B) #1046 No database selected

Run:

1. `sql/database.sql`
2. `sql/schema.sql`

### C) Login says “Invalid username or password”

- Make sure you imported `sql/schema.sql`
- If you imported an older version previously, run `sql/demo account.sql`

---

## Quick Start (Summary)

1. Copy folder to: `C:\xampp\htdocs\event-ticketing-system\event-ticketing-system\`
2. Start Apache + MySQL in XAMPP
3. Import DB scripts in phpMyAdmin:
   - `sql/database.sql`
   - `sql/schema.sql`
4. Open: `http://localhost/event-ticketing-system/`
5. Login as admin (`admin` / `admin123`) and create events, then login as customer to book.
