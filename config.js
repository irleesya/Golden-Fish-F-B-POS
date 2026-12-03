/* =========================================================================
   CONFIGURATION, CONSTANTS & FORMATTING HELPERS
   ========================================================================= */
const DEMO_TODAY = new Date("2026-12-02T00:00:00");
const STORAGE_KEY = "gf-pos-v3";

// Loyalty program rules: 1 pt per RM 1 spent; 100 pts = RM 2.00 discount
const LOYALTY_POINTS_PER_BLOCK = 100;
const LOYALTY_BLOCK_VALUE_RM = 2.0;
const LOYALTY_POINT_VALUE_RM = LOYALTY_BLOCK_VALUE_RM / LOYALTY_POINTS_PER_BLOCK;

const INVENTORY_CATEGORIES = [
  "Batter & Mix",
  "Fillings & Spreads",
  "Toppings & Fresh",
  "Packaging"
];

// deductions: array of [inventoryId, quantityConsumedPerUnit]
const MENU_PRODUCTS = [
  { id: 1, name: "Kaya Fish Waffle", price: 4.5, category: "Waffles", emoji: "🐟", deductions: [[1, 0.06], [3, 0.03], [11, 1]] },
  { id: 2, name: "Chocolate Fish Waffle", price: 4.5, category: "Waffles", emoji: "🍫", deductions: [[1, 0.06], [4, 0.03], [11, 1]] },
  { id: 3, name: "Matcha Fish Waffle", price: 5.5, category: "Waffles", emoji: "🍵", deductions: [[1, 0.06], [5, 0.03], [11, 1]] },
  { id: 4, name: "Butter Fish Waffle", price: 4.0, category: "Waffles", emoji: "🧈", deductions: [[1, 0.06], [8, 0.02], [11, 1]] },
  { id: 5, name: "Corn in Cup (Butter)", price: 5.0, category: "Corn in Cup", emoji: "🌽", deductions: [[9, 0.12], [8, 0.01], [12, 1], [15, 1]] },
  { id: 6, name: "Corn in Cup (Mayo)", price: 5.5, category: "Corn in Cup", emoji: "🌽", deductions: [[9, 0.12], [6, 0.02], [12, 1], [15, 1]] },
  { id: 7, name: "Iced Lemon Tea", price: 3.5, category: "Drinks", emoji: "🥤", deductions: [[13, 1], [14, 1]] },
  { id: 8, name: "Iced Milo", price: 4.0, category: "Drinks", emoji: "🥤", deductions: [[13, 1], [14, 1]] }
];

// [fullName, baselineOrders, baselineSalesRM, role]
const STAFF_RECORDS = [
  ["Eddie Tang Yong Kong", 142, 5120, "Manager"],
  ["Irleesya Erza", 135, 4820, "Cashier"],
  ["Au Ka Chuin", 118, 4100, "Cashier"],
  ["Ivan Foo", 95, 3200, "Cashier"],
  ["Jay Chan", 82, 2950, "Cashier"]
];

const WASTAGE_TYPES = ["Expired", "Spoiled", "Damaged", "Spillage"];
const QUICK_WASTAGE_REASONS = [
  "Stored beyond expiry date",
  "Dropped during prep",
  "Chiller power outage",
  "Packaging torn"
];

const PERIOD_DAY_COUNTS = { Today: 1, "This Week": 7, "This Month": 30 };
const BRANCH_MULTIPLIERS = { "Telipok Branch": 1, "Campus Kiosk": 0.7, "All Branches": 1.7 };
const MONTHLY_BASELINE_REVENUE = [39800, 37200, 41500, 40100, 42800, 43900, 41200, 44600, 42300, 45100, 46400];

const formatRM = (amount) => "RM " + (+amount).toFixed(2);
const round2 = (num) => +(+num).toFixed(2);
const qs = (selector) => document.querySelector(selector);
const sumArray = (arr) => arr.reduce((acc, val) => acc + val, 0);

const formatDisplayDate = (isoDate) =>
  new Date(isoDate + "T00:00:00").toLocaleDateString("en-GB", {
    day: "numeric",
    month: "short",
    year: "numeric"
  });

const formatShortName = (fullName) => {
  const parts = fullName.split(" ");
  return `${parts[0]} ${parts[1][0]}.`;
};
