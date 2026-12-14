```
# README — Golden Fish F&B POS System

This document explains how to set up, configure, and run the **Golden Fish F&B POS System** for JJ Golden Fish Food Supply Sdn Bhd on a local XAMPP environment or access the live deployment. The system is a web-based Point of Sale (POS) and branch operations application developed with PHP, HTML, CSS, JavaScript, and MySQL (`goldenfish_db`).

---

## 1. Project Overview

The **Golden Fish F&B POS System** is a browser-based POS and branch operations platform supporting menu/product management, ordering and payments, loyalty point tracking, inventory and wastage management, staff account registration and access control, and sales analytics reporting.

* **Course / Subject:** AMCS2194 Mini Project (Diploma in Software Engineering, TAR UMT)
* **Developers:**
  * Irleesya Erza Binti Runzee @ Syamree (25SMD05589) — Inventory Management, Staff Registration, Sales Analytics Dashboard
  * Eddie Tang Yong Kong — Product Management, Ordering Module, Loyalty Points
  * Au Ka Chuin (25SMD04117) — Authentication & Access Control, Member Registration, Employee Sales Performance
* **Database Name:** `goldenfish_db`
* **Live Deployment:** Railway (`golden-fish-f-b-pos-production.up.railway.app`)

---

## 2. Requirements and Dependencies

| Software / Component | Requirement |
| :--- | :--- |
| **Operating System** | Windows 10 or 11 (or macOS / Linux supported by XAMPP) |
| **XAMPP** | PHP 8.x with PDO / MySQL support, Apache, MySQL/MariaDB, phpMyAdmin |
| **Web Browser** | Modern browser such as Google Chrome, Microsoft Edge, or Mozilla Firefox |
| **Code Editor (Optional)** | Visual Studio Code |
| **Version Control / Containers (Optional)** | Git, GitHub, or Docker |

No Composer, Node.js, external API keys, or third-party paid dependencies are required for local XAMPP execution once the project files and XAMPP are downloaded.

---

## 3. Project Package

```text
golden-fish-pos/
├── index.php               # Authenticated live dashboard
├── index.html              # Redirects to the live dashboard
├── theme.css               # Shared browser UI theme
├── app.js                  # Browser demo navigation and rendering
├── views-analytics.js      # Routes analytics/performance screens to the live PHP report
├── Golden Fish POS system/ # Authentication, member, staff, inventory & sales analytics modules
├── ProdManage&odering/     # Product management, ordering, payment & void modules
├── config/database.php     # Shared MySQL/PDO database connection
└── database/
    ├── schema.sql          # Canonical structure-only schema
    ├── add_member_loyalty.sql
    └── add_inventory_management.sql

```

`database/schema.sql` defines table structure only and does not seed login accounts or business records. Live inventory starts empty by design, and products without configured recipes remain sellable while being flagged on the dashboard and receipt until recipes are configured.

---

## 4. Download and Prepare the Application

1. Download and install XAMPP (default `C:\xampp`) from `https://www.apachefriends.org/`.
2. Extract the submitted project archive or clone/download the repository into `C:\xampp\htdocs` (for example, `C:\xampp\htdocs\Golden-Fish-F-B-POS\`).
3. Confirm that `index.php` and the module folders (`Golden Fish POS system/`, `ProdManage&odering/`, `config/`, and `database/`) are in place.

---

## 5. Start the Server and Import the Database

1. Open the **XAMPP Control Panel** and click **Start** for **Apache** and **MySQL** so both services show as running.
2. Open `http://localhost/phpmyadmin` in your web browser, select **New**, create a database named `goldenfish_db` (using `utf8mb4` collation), and import `database/schema.sql` for a fresh database.
3. If updating an existing database, back it up first and apply `database/add_member_loyalty.sql` and `database/add_inventory_management.sql` **once each** only if those tables or columns are not already present—do not re-run one-time migrations twice.

---

## 6. Configure the Database

1. Open `config/database.php` and verify the database connection settings for `goldenfish_db`.
2. Default local XAMPP settings use `root` with an empty password; update the host, port, username, or password if your local MySQL configuration differs.
3. Do not commit real production credentials or sensitive secrets to public repositories.

---

## 7. Run and Log In

1. Keep **Apache** and **MySQL** running in XAMPP.
2. Open `http://localhost/Golden-Fish-F-B-POS/` or `http://localhost/Golden-Fish-F-B-POS/Golden%20Fish%20POS%20system/login.php` in your browser (do not open `.php` files by double-clicking them in File Explorer).
3. Sign in with an authorized **Administrator** (`admin`) or **Staff** account configured in your local database.

## 🚀 Live Demo

Check out the live application here: **[Live App Link]([https://your-demo-link.com](https://golden-fish-f-b-pos-production.up.railway.app/Golden%20Fish%20POS%20system/login.php))**

You can test the application using the following demo credentials:

| Role | Username | Password |
| **Admin** | `Admin` | `gffnb10` |
| **Staff** | `Eddie` | `EddieTang123` |

---

## 8. Demonstration Procedure

1. **Sign In & Navigation:** Log in as an administrator and verify access to the left sidebar (`Dashboard`, `Staff Accounts`, `Product Management`, `Inventory`, `Orders`, `Member Registration`, `Sales Analytics`, `Change Password`) and `Sign out`.
2. **Staff Registration:** Create a new staff account with full name, 12-digit IC without dashes, username, and matching password/confirmation; verify automatic Staff ID assignment, search/filter results, edit details, reset passwords, or toggle active/inactive status.
3. **Inventory Management:** Add an inventory item with unit, low-stock threshold, optional initial batch quantity, unit cost, batch code, and expiry date; configure a product recipe; log a stock wastage entry (`Expired`, `Spoiled`, `Damaged`, `Spillage`) and confirm stock level and movement history updates.
4. **Sales Analytics:** Filter by preset period (`Today`, `This Week`, `This Month`, `This Year`) or apply a valid `From` / `To` date range; verify KPI cards, sales performance trend, and employee sales performance for paid orders, and test **Export CSV** and **Print / Save PDF**.
5. **Ordering & Role Access:** Create an order, link an active member if applicable, complete payment, and confirm restricted actions (product administration, inventory setup, order voiding) are protected by role checks.

---

## 9. Troubleshooting

| Problem | Solution |
| --- | --- |
| **Apache or MySQL will not start** | Inspect XAMPP logs and check for port conflicts (such as port 80 or 3306); adjust ports and URLs if needed. |
| **404 Not Found** | Verify the folder name under `C:\xampp\htdocs` and ensure the requested path matches the project directory. |
| **Database connection failed** | Start MySQL and confirm the database name (`goldenfish_db`), host, port, and credentials in `config/database.php`. |
| **Table does not exist or migration error** | Import `database/schema.sql` into `goldenfish_db`, or apply one-time migration scripts only once after backing up. |
| **Login or access fails** | Verify the user account exists, password hash matches, role permissions allow access, and session/CSRF state is valid. |
| **Stock not deducting after order** | Check that the product has an active recipe in **Inventory > Recipes** and available stock batches exist. |

---

## 10. Stop, Restart and Reset

* **Stop:** Log out of the application, close the browser, and click **Stop** for **Apache** and **MySQL** in the XAMPP Control Panel.
* **Restart:** Click **Start** for **Apache** and **MySQL** in XAMPP Control Panel and reopen the application URL in your browser.
* **Reset Local Test Data:** Export a backup of `goldenfish_db` via phpMyAdmin first, then recreate `goldenfish_db` and re-import `database/schema.sql` (and required one-time migrations) to start fresh locally.

---

## 11. Online Access and Security

* Local XAMPP is intended for local development and testing, while the live deployment runs on Railway (`golden-fish-f-b-pos-production.up.railway.app`).
* Enforce HTTPS, role-based access control, prepared statements, CSRF protection, password hashing, and output escaping, and never expose real credentials or unverified personal data publicly.

---

## 12. Submission and Support

* **Submission Contents:** Include the complete source code, `config/database.php`, `database/schema.sql`, migration scripts, and this `README` (plus repository access / live URL details as required by your assignment brief).
* **Pre-Submission Verification:** Test the installation and module workflows on a clean setup before submission, and record your actual test date, operating system, PHP version, and test results.
* **Known Scope Notes:** Live sales analytics covers **Paid** orders only (excluding **Pending** and **Void** orders), and products without configured recipes do not deduct inventory stock until recipes are set up.
