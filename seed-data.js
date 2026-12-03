/* =========================================================================
   SEED DATA FACTORIES (INITIAL DEMO STATE)
   ========================================================================= */
function createInventoryItem(id, name, category, quantity, unit, reorderLevel, expiryDate, batchCode, unitCost, restockStep, emoji, bgColor) {
  return {
    id,
    name,
    category,
    quantity,
    unit,
    reorderLevel,
    expiryDate,
    batchCode,
    unitCost,
    restockStep,
    emoji,
    bgColor
  };
}

function createSeedOrder(id, date, time, staff, rawItems, paymentMethod, status, memberId = null) {
  const items = rawItems.map(([productId, qty]) => {
    const product = MENU_PRODUCTS.find((p) => p.id === productId);
    return {
      productId,
      name: product.name,
      qty,
      unitPrice: product.price
    };
  });
  const subtotal = items.reduce((sum, line) => sum + line.qty * line.unitPrice, 0);

  return {
    id,
    date,
    time,
    staff,
    memberId,
    items,
    paymentMethod,
    status,
    redeemedPoints: 0,
    subtotal,
    discount: 0,
    total: subtotal,
    earnedPoints: Math.floor(subtotal),
    isLiveDemoOrder: false
  };
}

function createInitialSeedState() {
  const C = INVENTORY_CATEGORIES;

  const inventory = [
    createInventoryItem(1, "Waffle Batter Mix", C[0], 85, "kg", 40, "2027-02-15", "GF-BM-024", 6.8, 10, "🥞", "#f6dfae"),
    createInventoryItem(2, "Cooking Oil", C[0], 24, "L", 10, "2027-05-30", "GF-BM-031", 7.2, 5, "🫗", "#f3e7b2"),
    createInventoryItem(3, "Kaya Jam", C[1], 18, "kg", 12, "2026-12-12", "GF-FS-024", 12.5, 5, "🍯", "#f2d38a"),
    createInventoryItem(4, "Chocolate Spread", C[1], 9, "kg", 12, "2027-01-08", "GF-FS-099", 16.0, 5, "🍫", "#e2c1a6"),
    createInventoryItem(5, "Matcha Filling", C[1], 0, "kg", 4, "2027-01-20", "GF-FS-112", 38.0, 2, "🍵", "#cfe2b4"),
    createInventoryItem(6, "Mayonnaise", C[1], 22, "kg", 8, "2027-03-10", "GF-FS-140", 9.5, 5, "🥫", "#f7efc9"),
    createInventoryItem(7, "Margarine", C[1], 16, "kg", 8, "2027-02-02", "GF-DF-018", 8.4, 5, "🥣", "#f8e6a8"),
    createInventoryItem(8, "Butter", C[1], 11, "kg", 6, "2026-12-26", "GF-DF-021", 22.0, 5, "🧈", "#fbe38e"),
    createInventoryItem(9, "Sweet Corn Kernels", C[2], 30, "kg", 15, "2026-12-05", "GF-TF-052", 7.5, 10, "🌽", "#f9e08a"),
    createInventoryItem(10, "Raisins", C[2], 6, "kg", 5, "2027-04-12", "GF-TF-060", 18.0, 5, "🍇", "#d9c2e3"),
    createInventoryItem(11, "Paper Bags", C[3], 450, "units", 100, "", "GF-PA-152", 0.12, 100, "🛍️", "#e8d3b6"),
    createInventoryItem(12, "Corn Cups (8 oz)", C[3], 140, "units", 150, "", "GF-PA-160", 0.28, 100, "🥣", "#efe3cf"),
    createInventoryItem(13, "Drinking Cups (16 oz)", C[3], 600, "units", 200, "", "GF-PA-171", 0.35, 100, "🥤", "#e3eef0"),
    createInventoryItem(14, "Cup Caps", C[3], 580, "units", 200, "", "GF-PA-172", 0.08, 100, "🔘", "#ead9d2"),
    createInventoryItem(15, "Spoons", C[3], 700, "units", 250, "", "GF-PA-180", 0.05, 100, "🥄", "#e6e2d6")
  ];

  const makeLog = (date, inventoryId, qty, cost, type, staff, reason) => ({
    date,
    inventoryId,
    qty,
    cost,
    type,
    staff,
    reason,
    isFreshHighlight: false
  });

  const wastageLog = [
    makeLog("2026-11-30", 9, 1.5, 11.25, "Spoiled", "Ivan Foo", "Left out of the chiller overnight"),
    makeLog("2026-11-29", 3, 2, 25.0, "Expired", "Au Ka Chuin", "Stored beyond expiry date in back chiller"),
    makeLog("2026-11-28", 6, 3, 28.5, "Spoiled", "Jay Chan", "Tub opened and not sealed"),
    makeLog("2026-11-28", 5, 0.8, 30.4, "Spillage", "Irleesya Erza", "Knocked over while refilling"),
    makeLog("2026-11-27", 1, 2, 13.6, "Damaged", "Eddie Tang Yong Kong", "Bag torn during delivery"),
    makeLog("2026-11-26", 13, 40, 14.0, "Damaged", "Jay Chan", "Cartons crushed in stacking"),
    makeLog("2026-11-25", 7, 1.2, 10.08, "Spoiled", "Ivan Foo", "Left near the fryer"),
    makeLog("2026-11-24", 14, 60, 4.8, "Spillage", "Au Ka Chuin", "Box dropped on the floor")
  ];

  return {
    inventory,
    wastageLog,
    nextOrderSeq: 5,
    cart: [],
    activeMemberId: null,
    redeemPointsEnabled: false,
    paymentMethod: "Cash",
    role: null,
    members: [
      { id: 1, name: "Nurul Aina", phone: "012-3456789", points: 340 },
      { id: 2, name: "Daniel Lim", phone: "016-8812345", points: 120 },
      { id: 3, name: "Siti Marlina", phone: "019-7765432", points: 40 }
    ],
    orders: [
      createSeedOrder("ORD-202611-09", "2026-11-30", "10:42", "Ivan Foo", [[1, 2], [7, 2]], "Cash", "Paid"),
      createSeedOrder("ORD-202611-10", "2026-11-30", "13:15", "Jay Chan", [[5, 1], [6, 1]], "QR", "Paid"),
      createSeedOrder("ORD-202612-01", "2026-12-01", "11:08", "Au Ka Chuin", [[2, 3], [8, 1]], "Card", "Paid"),
      createSeedOrder("ORD-202612-02", "2026-12-01", "15:30", "Irleesya Erza", [[4, 2], [5, 2], [7, 1]], "Cash", "Paid"),
      createSeedOrder("ORD-202612-03", "2026-12-02", "09:50", "Eddie Tang Yong Kong", [[1, 1], [6, 1]], "Cash", "Paid"),
      createSeedOrder("ORD-202612-04", "2026-12-02", "10:20", "Irleesya Erza", [[2, 2], [8, 2]], "Cash", "Pending")
    ]
  };
}
