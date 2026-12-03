/* =========================================================================
   MODULE 3A & 3B: BRANCH INVENTORY MONITOR & STOCK WASTAGE LOG
   ========================================================================= */
function renderInventoryView() {
  renderPillGroup(qs("#inventoryCategoryPills"), ["All Stock", ...INVENTORY_CATEGORIES], invCategoryFilter, (cat) => {
    invCategoryFilter = cat;
    renderInventoryView();
  });

  renderMenuOptions(
    qs("#inventoryFilterMenu"),
    Object.entries({
      all: "All stock",
      out: "Out of stock",
      low: "Low stock",
      exp: "Expiring in 14 days"
    }),
    invAlertFilter,
    (key) => {
      invAlertFilter = key;
      renderInventoryView();
    }
  );

  qs("#inventoryFilterBtn").textContent = "☰ Filter" + (invAlertFilter !== "all" ? " · 1" : "");

  const filteredStock = state.inventory
    .filter((item) => {
      const matchesCategory = invCategoryFilter === "All Stock" || item.category === invCategoryFilter;
      const matchesSearch = !invSearchQuery || (item.name + item.batchCode).toLowerCase().includes(invSearchQuery);
      const daysLeft = getDaysUntilExpiry(item);
      const matchesAlert =
        invAlertFilter === "all" ||
        (invAlertFilter === "exp" ? item.expiryDate && daysLeft <= 14 : getStockStatus(item) === invAlertFilter);
      return matchesCategory && matchesSearch && matchesAlert;
    })
    .sort(
      (a, b) =>
        getAttentionPriorityRank(a) - getAttentionPriorityRank(b) ||
        (getDaysUntilExpiry(a) ?? 999) - (getDaysUntilExpiry(b) ?? 999)
    );

  const gridEl = qs("#inventoryGrid");
  gridEl.innerHTML = filteredStock.length
    ? ""
    : '<div class="empty">No stock matches. Clear the search or choose another filter.</div>';

  filteredStock.forEach((item) => {
    const daysLeft = getDaysUntilExpiry(item);
    const expiryTag =
      item.expiryDate && daysLeft < 0
        ? '<span class="tg t-bd">Expired</span>'
        : item.expiryDate && daysLeft <= 14
          ? `<span class="tg t-wn">Expires in ${daysLeft} days</span>`
          : "";

    const cardEl = document.createElement("div");
    cardEl.className = "ic";
    cardEl.innerHTML = `
      <div class="ph" style="background:${item.bgColor}">${item.emoji}</div>
      <h3>${item.name}</h3>
      <div class="ln">Stock: ${round2(item.quantity)} ${item.unit} | Reorder: ${item.reorderLevel} ${item.unit}</div>
      <div class="tags">${renderStockStatusBadge(item)}${expiryTag}</div>
      <div class="mid">
        <div>
          <div>Expiry: ${item.expiryDate ? formatDisplayDate(item.expiryDate) : "N/A"}</div>
          <div>Batch: ${item.batchCode}</div>
        </div>
        <div class="stp" title="Each step adds ${item.restockStep} ${item.unit}">
          <button onclick="adjustRestockStep(${item.id},-1)" aria-label="Less">−</button>
          <span>${restockStepsById[item.id] || 0}</span>
          <button onclick="adjustRestockStep(${item.id},1)" aria-label="More">+</button>
        </div>
      </div>
      <div class="acts">
        ${isManager() ? `<button class="btn" onclick="openRestockModal(${item.id})">Restock</button>` : ""}
        <button class="btn ghost" onclick="openWastageForItem(${item.id})">Log Wastage</button>
      </div>
    `;
    gridEl.appendChild(cardEl);
  });
}

function adjustRestockStep(inventoryId, delta) {
  restockStepsById[inventoryId] = Math.max(0, (restockStepsById[inventoryId] || 0) + delta);
  renderInventoryView();
}

qs("#inventorySearchInput").oninput = (e) => {
  invSearchQuery = e.target.value.toLowerCase();
  renderInventoryView();
};

bindDropdownMenu(qs("#inventoryFilterBtn"), qs("#inventoryFilterMenu"));

function openRestockModal(inventoryId) {
  const item = findInventoryById(inventoryId);
  const suggestedQty = (restockStepsById[inventoryId] || 0) * item.restockStep;

  openModal(`
    <h2>Restock ${item.name}</h2>
    <div class="note">Now ${round2(item.quantity)} ${item.unit} · batch ${item.batchCode}</div>
    <label class="f" for="restockQtyInput">Quantity received (${item.unit})</label>
    <input class="in" id="restockQtyInput" type="number" min="0" step="0.1" value="${suggestedQty || ""}" placeholder="Step is ${item.restockStep} ${item.unit}">
    <label class="f" for="restockBatchInput">New batch code</label>
    <input class="in" id="restockBatchInput" placeholder="${item.batchCode}">
    <label class="f" for="restockExpiryInput">Expiry date</label>
    <input class="in" id="restockExpiryInput" type="date" value="${item.expiryDate}">
    <p class="err" id="restockErrorMsg"></p>
    <div class="r2">
      <button class="btn alt" onclick="closeModal()">Cancel</button>
      <button class="btn" onclick="confirmRestockItem(${inventoryId})">Add stock</button>
    </div>
  `);
}

function confirmRestockItem(inventoryId) {
  const item = findInventoryById(inventoryId);
  const addedQty = parseFloat(qs("#restockQtyInput").value);
  if (!(addedQty > 0)) {
    qs("#restockErrorMsg").textContent = "Enter the quantity received. It must be above zero.";
    return;
  }
  const newBatch = qs("#restockBatchInput").value.trim() || item.batchCode;
  const newExpiry = qs("#restockExpiryInput").value;
  restockInventoryItem(inventoryId, addedQty, newBatch, newExpiry);
  closeModal();
  renderApp();
  showToast(`Added ${addedQty} ${item.unit} of ${item.name}`);
}

function openWastageForItem(inventoryId) {
  navigateTo("was");
  qs("#wastageItemSelect").value = inventoryId;
  recalculateWastagePreview();
}

function populateWastageDropdowns(selectedInventoryId = 3) {
  qs("#wastageItemSelect").innerHTML = state.inventory
    .map((item) => `<option value="${item.id}">${item.name} (INV-${String(item.id).padStart(3, "0")})</option>`)
    .join("");
  qs("#wastageItemSelect").value = selectedInventoryId;
}

function initializeWastageFormDefaults() {
  populateWastageDropdowns(3);
  qs("#wastageTypeSelect").innerHTML = WASTAGE_TYPES.map((t) => `<option>${t}</option>`).join("");
  qs("#wastageTypeSelect").value = "Spoiled";
  qs("#wastageReasonInput").value = "Stored beyond expiry date in back chiller";
  qs("#wastageReasonChips").innerHTML = QUICK_WASTAGE_REASONS.map((r) => `<button type="button">${r}</button>`).join("");
  qs("#wastageReasonChips").onclick = (e) => {
    if (e.target.tagName === "BUTTON") {
      qs("#wastageReasonInput").value = e.target.textContent;
      recalculateWastagePreview();
    }
  };
}

function recalculateWastagePreview() {
  const item = findInventoryById(qs("#wastageItemSelect").value);
  const qty = parseFloat(qs("#wastageQtyInput").value) || 0;
  const remainingQty = round2(item.quantity - qty);
  const resultingStatus = remainingQty <= 0 ? "out" : remainingQty <= item.reorderLevel ? "low" : "ok";
  const singularUnit = item.unit.replace(/s$/, "");

  qs("#wastageUnitNote").textContent = "Unit: " + item.unit;
  qs("#wastageCostDisplay").textContent = formatRM(qty * item.unitCost);
  qs("#wastageMathNote").textContent = `${qty} ${item.unit} × ${formatRM(item.unitCost)} per ${singularUnit}`;

  const statusHint =
    resultingStatus === "ok"
      ? " · still Normal"
      : resultingStatus === "low"
        ? " · becomes Low Stock"
        : " · becomes Out of Stock";
  qs("#wastageAfterStockNote").textContent = `Stock after write-off: ${remainingQty} ${item.unit}${statusHint}`;
  qs("#wastageAfterStockNote").className = "note" + (resultingStatus === "ok" ? "" : " w");
}

["wastageItemSelect", "wastageQtyInput", "wastageReasonInput", "wastageTypeSelect"].forEach((id) => {
  qs("#" + id).oninput = recalculateWastagePreview;
});

function renderWastageView() {
  if (!qs("#wastageItemSelect").options.length) {
    initializeWastageFormDefaults();
  } else {
    populateWastageDropdowns(qs("#wastageItemSelect").value);
  }

  renderPillGroup(qs("#wastageTypePills"), ["All Logs", ...WASTAGE_TYPES], wastageTypeFilter, (selectedType) => {
    wastageTypeFilter = selectedType;
    renderWastageView();
  });

  renderMenuOptions(
    qs("#wastageSortMenu"),
    [["new", "Newest first"], ["cost", "Highest cost first"]],
    wastageSortMode,
    (sortKey) => {
      wastageSortMode = sortKey;
      renderWastageView();
    }
  );

  recalculateWastagePreview();

  const weeklyCostTotal = state.wastageLog
    .filter((entry) => entry.date >= "2026-11-26")
    .reduce((sum, entry) => sum + entry.cost, 0);
  qs("#wastageWeeklySummary").textContent = "Wasted this week: " + formatRM(weeklyCostTotal);

  let filteredLogs = state.wastageLog.filter((entry) => {
    const item = findInventoryById(entry.inventoryId);
    const matchesType = wastageTypeFilter === "All Logs" || entry.type === wastageTypeFilter;
    const matchesSearch = !wastageSearchQuery || (item.name + item.batchCode).toLowerCase().includes(wastageSearchQuery);
    return matchesType && matchesSearch;
  });

  if (wastageSortMode === "cost") {
    filteredLogs = [...filteredLogs].sort((a, b) => b.cost - a.cost);
  }

  const totalMatched = filteredLogs.length;
  if (!showAllWastageRows) {
    filteredLogs = filteredLogs.slice(0, 4);
  }

  qs("#wastageLogTableBody").innerHTML = filteredLogs.length
    ? filteredLogs
        .map((entry) => {
          const item = findInventoryById(entry.inventoryId);
          return `
            <tr${entry.isFreshHighlight ? ' class="new"' : ""}>
              <td>${entry.date}</td>
              <td><b>${item.name}</b><div class="mt">${entry.reason || ""}</div></td>
              <td>${entry.qty} ${item.unit}</td>
              <td>${formatRM(entry.cost)}</td>
              <td>${entry.type}</td>
              <td><span class="badge">${formatShortName(entry.staff)}</span></td>
            </tr>
          `;
        })
        .join("")
    : '<tr><td colspan="6" class="note" style="text-align:center;padding:26px">Nothing logged for this filter yet.</td></tr>';

  qs("#toggleAllWastageBtn").textContent = showAllWastageRows ? "Show recent only" : `View All Logs (${totalMatched})`;
  state.wastageLog.forEach((entry) => {
    entry.isFreshHighlight = false;
  });
}

bindDropdownMenu(qs("#wastageSortBtn"), qs("#wastageSortMenu"));

const syncWastageSearch = (e) => {
  wastageSearchQuery = e.target.value.toLowerCase();
  qs("#wastageSearchTopInput").value = qs("#wastageSearchTableInput").value = e.target.value;
  renderWastageView();
};
qs("#wastageSearchTopInput").oninput = qs("#wastageSearchTableInput").oninput = syncWastageSearch;

qs("#toggleAllWastageBtn").onclick = () => {
  showAllWastageRows = !showAllWastageRows;
  renderWastageView();
};

qs("#refreshWastageBtn").onclick = () => {
  renderWastageView();
  showToast("Log refreshed");
};

qs("#submitWastageBtn").onclick = () => {
  const item = findInventoryById(qs("#wastageItemSelect").value);
  const qty = parseFloat(qs("#wastageQtyInput").value);
  const reason = qs("#wastageReasonInput").value.trim();
  const orderId = qs("#wastageOrderInput").value.trim().toUpperCase();
  const errorEl = qs("#wastageErrorMsg");

  if (!(qty > 0)) return (errorEl.textContent = "Enter a quantity above zero.");
  if (qty > item.quantity) {
    return (errorEl.textContent = `Only ${round2(item.quantity)} ${item.unit} of ${item.name} on hand. Lower the quantity.`);
  }
  if (!reason) return (errorEl.textContent = "Add a reason or pick one of the quick options.");
  if (orderId && !findOrderById(orderId)) {
    return (errorEl.textContent = "No order with that ID. Clear the field or check the number.");
  }

  errorEl.textContent = "";
  const { cost } = recordWastageEntry({
    inventoryId: item.id,
    qty,
    type: qs("#wastageTypeSelect").value,
    reason,
    orderId
  });

  qs("#wastageOrderInput").value = "";
  qs("#wastageReasonInput").value = "";
  wastageTypeFilter = "All Logs";
  renderApp();
  showToast(`Written off ${qty} ${item.unit} of ${item.name} (${formatRM(cost)})`);
};
