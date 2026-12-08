# Campus Resource Exchange (SCC Cebu) — Demo/Capstone Prototype

A PHP + JSON web prototype for **St. Cecilia’s College (Cebu)** that enables students to share campus resources through **Free, Donate, Reuse, Swap, and Sell** listings, with admin approval/moderation, claim/request coordination, in-app messaging, and notifications.

> **Scope:** This is a demo/capstone prototype using flat-file JSON storage (`data.json`). It is not production-hardened.

## Features

- **Public browse**: search, type/category filters, sort, pagination, listing details (description, quantity, meetup, condition, status, price for Sell).
- **Accounts & approval**: registration requires school ID format `SCC-##-########` and a password of at least 8 characters including a number; sign in with email or school ID, with an optional 30-day remembered session. Unique ID/email checks, **admin approval required** before login; roles (`user`/`admin`) and account status controls.
- **Listings**: share resources with rich details and **photo upload** (JPG/PNG/GIF/WEBP) or image URL; owner can edit, hide/activate, mark sold/claimed/completed/reserved, and delete their listings.
- **Requests & coordination**: claim/buy/swap requests per listing, in-app message thread, status updates (accept/decline/cancel/complete). Accepting a request reserves the item and auto-declines other pending requests; completing updates item/request status.
- **Notifications**: in-app notifications for requests/messages/status updates with unread badge and notifications page.
- **Profiles**: edit name/password, upload/remove profile picture.
- **Admin dashboard**: responsive overview with exchange activity charts, CSV reports, category summaries, recent approvals/exchanges, listing moderation (edit/hide/status/delete), user approval/role/status management, and activity log.
- **Security/UX (prototype-level)**: session auth, CSRF tokens on POST actions, basic input validation, file upload checks, and advisory file locking for JSON reads/writes.

## Requirements

- PHP **8.x** (tested with PHP 8.2.x on Windows/XAMPP)
- A browser (Chrome/Edge/Firefox)
- No database required (uses `data.json`)

## How to run (Windows / PowerShell)

### Option A: PHP built-in server (recommended for demo)
1. Open PowerShell in the project folder:
   ```powershell
   cd c:\Users\Paul\OneDrive\Desktop\thesis
   ```
2. Ensure `BASE_URL` is empty in `config.php` for root serving:
   ```php
   define('BASE_URL', '');
   ```
3. Start the server:
   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t c:\Users\Paul\OneDrive\Desktop\thesis
   ```
4. Open: http://localhost:8000/

### Option B: XAMPP/Apache (subfolder)
1. Place/copy the project under your Apache document root (e.g. `htdocs\thesis`).
2. Set `BASE_URL` in `config.php` to match the subfolder:
   ```php
   define('BASE_URL', '/thesis');
   ```
3. Start Apache in XAMPP and open: http://localhost/thesis/

## Deployment recommendation

For an online thesis demo, use **PHP 8.x shared hosting with cPanel** (or equivalent PHP hosting). This app needs a PHP runtime and writable file storage, so static-site hosting such as GitHub Pages is not suitable.

Before deploying:

1. Confirm the host supports PHP 8.x, HTTPS, and writable application storage.
2. Upload the project and set `BASE_URL` in `config.php` to `''` when served from the domain root, or to the subfolder path (for example, `'/thesis'`).
3. Ensure `data.json` and the `uploads/` directories are writable by PHP. Prevent direct web access to `data.json` using the host's web-server configuration; it contains account and application data.
4. Change the seeded admin password and remove sample data before making the demo public. Keep backups of `data.json` and `uploads/`.

This prototype's JSON-file storage has limited concurrency and operational safeguards. Do not use it for real users or sensitive data without first improving deployment protections and migrating to a database.

## Demo accounts & flow

- **Admin (seeded):** `admin@campus.test` / `admin123` (School ID: `SCC-00-00000001`)
- **Student registration:** requires a unique ID in format `SCC-##-########` (example format only; each student uses their own ID). New accounts are **pending** until approved by an admin in the Admin dashboard.
- **Suggested demo flow:** register student → admin approves → student signs in → share listing (upload photo) → another student requests/claims and messages → owner accepts/completes → review notifications and admin requests/activity.

`data.json` may already contain sample users, listings, requests, and activity for demonstration; you can reset/edit it as needed (keep valid JSON and required top-level keys).

## Project structure

- `config.php` — bootstrap, JSON storage/helpers, auth/CSRF, notifications, normalization
- `data.json` — application data (`items`, `users`, `requests`, `notifications`, `activity_log`)
- `index.php`, `browse.php`, `listing.php`, `operations.php` — core UI and exchange flows
- `signin.php`/`login.php`, `signup.php`/`register.php`, `profile.php` — auth and profile
- `admin.php` — admin dashboard/moderation
- `notifications.php` — in-app notifications
- `share.php` — listing creation handler
- `uploads/profiles/`, `uploads/listings/` — uploaded images
- `style.css`, `js/app.js` — UI styling and client behavior

## Known limitations (prototype)

- **Flat-file JSON storage**: no database, limited concurrency/transaction safety, and not suitable for production scale (basic locking/atomic writes only).
- **No email services**: no email verification or password reset delivery; the forgot-password link directs users to contact a campus administrator.
- **Limited abuse protection**: no production-grade rate limiting/captcha and only baseline input/upload validation.
- **Simplified workflows**: request/item lifecycle is pragmatic (e.g. accept reserves and auto-declines other pending requests; completion marks sold/claimed) and does not cover disputes, partial quantities, ratings/reputation, or scheduling.
- **Operational concerns**: backups, deployment hardening, audit/compliance, and accessibility/performance tuning are minimal.

## Recommended future work

- Migrate to SQLite/MySQL with proper schema, transactions, and migrations.
- Add email verification, password reset, stronger auth/rate limiting, and audit trails.
- Expand trust/safety features (ratings, verified history, reporting/disputes) and richer coordination.
- Improve deployment, backups, monitoring, and automated tests.