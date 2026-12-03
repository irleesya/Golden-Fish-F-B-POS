# 🐟 Golden Fish F&B Portal (POS & Branch Operations System)

A lightweight, touch-friendly web Point of Sale (POS) and Branch Management portal designed for **JJ Golden Fish Food Supply Sdn Bhd** (Telipok Branch & Campus Kiosk). Built with pure HTML, CSS, and modular JavaScript for zero-config static deployment on **Vercel**.

---

## 📋 Overview & Objectives

This portal reduces daily operational friction across three key user groups:
* **Kiosk & Branch Managers:** Real-time visibility into low-stock and expiring ingredients, automated wastage cost calculation, branch-level KPIs, employee sales leaderboards, and one-click CSV/PDF report exports.
* **Service Staff & Cashiers:** Fast touch-optimized POS ordering with automatic recipe-based stock deduction, hold/resume order queue, and quick member phone lookup.
* **Customers & Members:** Seamless loyalty point earning (`RM 1 = 1 point`) and instant point redemption (`100 points = RM 2.00 off`) at checkout.

---

## 🗂️ Project Structure

```text
golden-fish-pos/
├── index.html              # Application shell, sidebar navigation, view containers & modals
├── css/
│   └── theme.css           # Pure CSS design tokens, grid layouts, cards, tables & print styles
└── js/
    ├── config.js           # Constants, loyalty rules, menu recipes, staff records & formatters
    ├── seed-data.js        # Initial demo data factories (inventory, wastage logs, members, orders)
    ├── store.js            # Shared state, localStorage persistence & domain business logic
    ├── views-pos.js        # Home overview, Menu POS cart, checkout, receipt & Orders queue
    ├── views-branch.js     # Branch Inventory Monitor, restock modal & Stock Wastage Log
    ├── views-analytics.js  # Sales & Employee Analytics chart, KPIs, exports & Staff directory
    └── app.js              # Router/navigation, master render loop, login/reset & integration API
```

---

## 🧩 Team Module Ownership & Integration

The codebase is modularized so each developer can edit their assigned screens cleanly and integrate via `window.GoldenFishPOS`:

| Module Scope | Developer | Primary Files | Database Entities Covered |
| :--- | :--- | :--- | :--- |
| **Auth, Staff & Customer Loyalty** | Au | `js/app.js` (login/roles), `js/store.js` (loyalty helpers) | `Staff`, `Member`, `Customers`, `LoyaltyTransaction` |
| **Product Catalog & POS Checkout** | Eddie | `js/views-pos.js`, `js/config.js` (`MENU_PRODUCTS`) | `Product`, `Orders`, `OrderItems` |
| **Branch Inventory, Wastage & Analytics** | Irleesya | `js/views-branch.js`, `js/views-analytics.js` | `Inventory`, `WastageLog`, `SalesAnalyticsSummary`, `EmployeeSalesSummary` |

### Integration Bridge (`window.GoldenFishPOS`)
External modules or extensions can read state and trigger synchronized UI updates using the global API exposed in `js/app.js`:
* `window.GoldenFishPOS.getState()` — Access current reactive state (`inventory`, `orders`, `wastageLog`, `members`, `role`).
* `window.GoldenFishPOS.settlePaidOrder(order)` — Deducts recipe ingredients from `Inventory` and updates member `loyalty_points`.
* `window.GoldenFishPOS.restockInventoryItem(id, qty, batch, expiry)` — Adds received stock and updates batch/expiry metadata.
* `window.GoldenFishPOS.recordWastageEntry({ inventoryId, qty, type, reason, orderId })` — Deducts written-off stock and logs cost.
* `window.GoldenFishPOS.refreshUI()` — Re-renders active views, updates alert badges, and persists state to `localStorage`.

---

## 🚀 Getting Started Locally (VS Code)

1. **Clone the repository:**
   ```bash
   git clone https://github.com/<your-username>/golden-fish-pos.git
   cd golden-fish-pos
   ```
2. **Open in VS Code:**
   ```bash
   code .
   ```
3. **Run with a local static server:**
   * Right-click `index.html` and select **Open with Live Server** (VS Code Live Server extension), or run:
     ```bash
     npx serve .
     ```
4. **Sign in to test roles:**
   * **Manager (`Eddie Tang Yong Kong`):** Full access to POS, Inventory Restocking, Wastage Log, Sales Analytics, Staff Directory, and Order Cancellations.
   * **Cashier (`Irleesya Erza`):** Access to Home, Menu POS, Orders Payment Collection, Inventory Monitoring, and Wastage Logging.

---

## ☁️ Deploying to Vercel (For Pitching)

1. Push your project folder (`index.html`, `css/`, and `js/`) to a **GitHub** repository.
2. Log in to [Vercel](https://vercel.com) and click **Add New → Project**.
3. Import your GitHub repository.
4. Leave **Framework Preset** as `Other` (no build command or output directory override needed for static files) and click **Deploy**.
5. **Demo Pitch Tip:** Before presenting, open **Settings → Reset demo** to restore clean baseline inventory levels, pending orders, and wastage logs.

---

## 🗄️ Relational Schema Summary (3NF)

The application state mirrors an 11-table Third Normal Form (3NF) relational schema:
`Staff` · `Member` · `Customers` · `LoyaltyTransaction` · `Product` · `Orders` · `OrderItems` · `Inventory` · `WastageLog` · `SalesAnalyticsSummary` · `EmployeeSalesSummary`
