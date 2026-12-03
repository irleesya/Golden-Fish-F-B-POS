/* =========================================================================
   SHARED STATE, STORAGE & DOMAIN BUSINESS LOGIC
   ========================================================================= */
let state;
try {
  state = JSON.parse(localStorage.getItem(STORAGE_KEY));
} catch (_) {
  // Ignore storage read errors in restricted browser environments
}
state = state || createInitialSeedState();

function persistState() {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
  } catch (_) {
    // Ignore storage write errors
  }
}

let currentView = "home";
let restockStepsById = {};
let invCategoryFilter = "All Stock";
let invAlertFilter = "all";
let invSearchQuery = "";
let menuCategoryFilter = "All";
let menuSearchQuery = "";
let wastageTypeFilter = "All Logs";
let wastageSearchQuery = "";
let wastageSortMode = "new";
let showAllWastageRows = false;
let analyticsPeriod = "This Month";

const isManager = () => state.role === "Manager";
const getCurrentStaffName = () => (isManager() ? "Eddie Tang Yong Kong" : "Irleesya Erza");
const findInventoryById = (id) => state.inventory.find((item) => item.id == id);
const findProductById = (id) => MENU_PRODUCTS.find((prod) => prod.id == id);
const findMemberById = (id) => state.members.find((mem) => mem.id == id);
const findOrderById = (id) => state.orders.find((ord) => ord.id == id);

function getDaysUntilExpiry(item) {
  if (!item.expiryDate) return null;
  const msPerDay = 864e5;
  return Math.round((new Date(item.expiryDate + "T00:00:00") - DEMO_TODAY) / msPerDay);
}

function getStockStatus(item) {
  if (item.quantity <= 0) return "out";
  if (item.quantity <= item.reorderLevel) return "low";
  return "ok";
}

function isStockAlertActive(item) {
  const daysLeft = getDaysUntilExpiry(item);
  return getStockStatus(item) !== "ok" || (item.expiryDate && daysLeft <= 14);
}

function getAttentionPriorityRank(item) {
  const daysLeft = getDaysUntilExpiry(item);
  const status = getStockStatus(item);
  if (status === "out") return 0;
  if (item.expiryDate && daysLeft <= 14) return 1;
  if (status === "low") return 2;
  return 3;
}

function renderStockStatusBadge(item) {
  const status = getStockStatus(item);
  if (status === "out") return '<span class="tg t-bd">Out of Stock</span>';
  if (status === "low") return '<span class="tg t-wn">Low Stock</span>';
  return '<span class="tg t-ok">Normal</span>';
}

function calculateRequiredIngredients(orderItems) {
  const totalsByInvId = {};
  orderItems.forEach((line) => {
    const product = findProductById(line.productId);
    product.deductions.forEach(([inventoryId, qtyPerItem]) => {
      totalsByInvId[inventoryId] = (totalsByInvId[inventoryId] || 0) + qtyPerItem * line.qty;
    });
  });
  return totalsByInvId;
}

function hasSufficientStockForItems(orderItems) {
  const requiredMap = calculateRequiredIngredients(orderItems);
  return Object.entries(requiredMap).every(
    ([inventoryId, neededQty]) => findInventoryById(inventoryId).quantity >= neededQty - 1e-9
  );
}

// direction: +1 deducts stock on payment, -1 restores stock on cancellation
function applyInventoryDeduction(orderItems, direction = 1) {
  const requiredMap = calculateRequiredIngredients(orderItems);
  Object.entries(requiredMap).forEach(([inventoryId, neededQty]) => {
    const invItem = findInventoryById(inventoryId);
    invItem.quantity = round2(invItem.quantity - direction * neededQty);
  });
}

function calculateOrderTotals(items, member, shouldRedeemPoints) {
  const subtotal = items.reduce((sum, line) => sum + line.qty * line.unitPrice, 0);
  const maxRedeemableByPoints = member ? member.points : 0;
  const maxRedeemableByOrder = subtotal / LOYALTY_POINT_VALUE_RM;
  const eligibleBlocks = Math.floor(
    Math.min(maxRedeemableByPoints, maxRedeemableByOrder) / LOYALTY_POINTS_PER_BLOCK
  );
  const redeemedPoints = shouldRedeemPoints && member ? eligibleBlocks * LOYALTY_POINTS_PER_BLOCK : 0;
  const discount = redeemedPoints * LOYALTY_POINT_VALUE_RM;
  const total = subtotal - discount;
  const earnedPoints = Math.floor(total);

  return { subtotal, redeemedPoints, discount, total, earnedPoints };
}

function settlePaidOrder(order) {
  applyInventoryDeduction(order.items, 1);
  const member = order.memberId && findMemberById(order.memberId);
  if (member) {
    member.points += order.earnedPoints - order.redeemedPoints;
  }
}

function restockInventoryItem(inventoryId, addedQty, newBatchCode, newExpiryDate) {
  const item = findInventoryById(inventoryId);
  item.quantity = round2(item.quantity + addedQty);
  if (newBatchCode) item.batchCode = newBatchCode;
  item.expiryDate = newExpiryDate;
  restockStepsById[inventoryId] = 0;
}

function recordWastageEntry({ inventoryId, qty, type, reason, orderId = "" }) {
  const item = findInventoryById(inventoryId);
  const cost = round2(qty * item.unitCost);
  item.quantity = round2(item.quantity - qty);
  state.wastageLog.unshift({
    date: "2026-12-02",
    inventoryId: item.id,
    orderId: orderId || null,
    qty,
    cost,
    type,
    staff: getCurrentStaffName(),
    reason,
    isFreshHighlight: true
  });
  return { item, cost };
}
