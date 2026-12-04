# 🐟 Golden Fish F&B POS System

A touch-friendly POS and branch operations system for JJ Golden Fish Food Supply Sdn Bhd. The integrated PHP modules run on XAMPP with MySQL and share the `goldenfish_db` database.

---

## 📋 Overview & Objectives

The repository combines several modules at different completion stages:
* **Administrators:** Manage staff and products, review members and orders, and view database-backed paid sales and employee attribution.
* **Service Staff & Cashiers:** Use the PHP ordering and payment workflow.
* **Inventory and wastage:** Inventory items, stock batches, recipes and movements are stored in MySQL. Configured recipes are deducted at payment and restored when an authorized administrator voids a paid order.
* **Member loyalty:** Registered members can earn and redeem points through the live ordering and payment workflow.

---

## 🗂️ Project Structure

```text
golden-fish-pos/
├── index.php               # Authenticated live dashboard
├── index.html              # Redirects to the live dashboard
├── theme.css               # Shared browser UI theme
├── app.js                  # Browser demo navigation and rendering
├── views-analytics.js      # Routes analytics/performance screens to the live PHP report
├── Golden Fish POS system/ # Au authentication, member and staff modules
├── ProdManage&odering/     # Eddie product, ordering, payment and void modules
├── config/database.php     # Shared MySQL connection
└── database/schema.sql     # Canonical unified schema
```

---

## 🧩 Team Module Ownership & Integration

The repository includes a live PHP/MySQL application and a separate browser demo. Most screens inside the browser demo still persist sample state in `localStorage`; use the PHP navigation for live business data.

| Module Scope | Developer | Primary Files | Database Entities Covered |
| :--- | :--- | :--- | :--- |
| **Authentication, staff accounts & member registration** | Au | `Golden Fish POS system/` | `users`, `members` |
| **Product management, ordering, payment & void** | Eddie | `ProdManage&odering/` | `products`, `orders`, `order_items`, `order_payments`, `orders.member_id`, option and loyalty tables |
| **Inventory & wastage; sales analytics** | Irleesya | `Golden Fish POS system/inventory.php`, `Golden Fish POS system/admin/sales_analytics.php` | `inventory_items`, `inventory_batches`, `product_inventory_recipes`, `inventory_movements`, `orders`, `order_items`, `products`, `users` |

Live inventory starts empty by design. An administrator must enter actual stock and configure each product's recipe before that product will deduct stock when paid; products without a configured recipe remain sellable and are flagged on the dashboard and receipt. No sample inventory or recipes are inserted. Live analytics includes paid orders only, excludes void/pending orders, and reports historical orders without staff attribution separately.

---

## 🚀 Getting Started Locally (XAMPP)

1. Start Apache and MySQL in the XAMPP Control Panel.
2. The PHP modules connect to the local `goldenfish_db` database through `config/database.php` (default XAMPP credentials: `root` with an empty password).
3. Use `database/schema.sql` only to create a fresh, empty database. It defines structure only and does not create login accounts or import business records.
4. For an existing database, back it up and apply `database/add_member_loyalty.sql` and `database/add_inventory_management.sql` once each, if their changes are not already present. The inventory migration creates the inventory tables only; it does not add stock or product recipes.
5. Open `http://localhost/Golden-Fish-F-B-POS/` to reach the authenticated dashboard, or go to `http://localhost/Golden-Fish-F-B-POS/Golden%20Fish%20POS%20system/login.php` to sign in. Product administration, inventory configuration and order voiding are restricted to the `admin` role.
6. After signing in, use the shared navigation for Ordering, Inventory, Member Registration and Sales Analytics. Configure real stock batches and product recipes before relying on automatic stock tracking.
7. Do not re-run one-time migrations against a database where their tables or columns already exist.

---

## 🗄️ Database

`database/schema.sql` is the canonical structure-only schema. Existing databases may need one-time migrations for authentication/member integration, order attribution, member links, loyalty and inventory; back up first and do not run a migration twice. The original `golden_fish_pos_db` database is retained locally as a rollback source.

The application retains separate `members` and `customers` tables for compatibility. New orders can be linked to an active registered member through `orders.member_id`; the existing `loyalty_transactions` ledger now tracks member points. Pending orders reserve redeemed points, successful payment records redemption and earning once, and voiding a paid order reverses the order's net point effect. The policy is 1 point per whole RM 1 paid after discounts and 100 points for RM 2 off. A member can redeem only in 100-point increments, and a discount cannot reduce an order total to zero. Payment refunds remain outside this system; a paid-order void does not issue a refund.

For existing databases, back up first and apply `database/add_member_loyalty.sql` once. The migration adds the redeemed-points order field and member-linked ledger support; do not re-run it. Historical orders and legacy customer point records are not automatically assigned or converted.

The inventory migration is `database/add_inventory_management.sql`. It creates item and batch records, product recipes, and an auditable movement ledger without seeding business data. Record real opening stock as a stock batch; do not set stock by editing or deleting movement history. Sales deduct configured recipes using available, non-expired batches, and voided paid orders receive a reversal movement. A product without an active recipe does not deduct stock, and the dashboard indicates this configuration gap.
