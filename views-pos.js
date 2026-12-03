/* =========================================================================
   HOME DASHBOARD, MENU / POS CART & ORDERS QUEUE
   ========================================================================= */
function renderHomeView() {
  const paidToday = state.orders.filter((o) => o.date === "2026-12-02" && o.status === "Paid");
  const todayRevenue = paidToday.reduce((sum, o) => sum + o.total, 0);
  const alertItems = state.inventory
    .filter(isStockAlertActive)
    .sort((a, b) => getAttentionPriorityRank(a) - getAttentionPriorityRank(b));
  const pendingCount = state.orders.filter((o) => o.status === "Pending").length;
  const firstName = getCurrentStaffName().split(" ")[0];

  qs("#v-home").innerHTML = `
    <div class="hd">
      <h1>Good day, ${firstName}
        <div class="note" style="font-weight:500;font-size:17px">Telipok Branch · ${isManager() ? "Manager" : "Cashier"} · 2 Dec 2026</div>
      </h1>
    </div>
    <div class="kp">
      ${
        isManager()
          ? `<div class="k">Counter sales today<b>${formatRM(todayRevenue)}</b><span class="note">${paidToday.length} paid orders</span></div>`
          : `<div class="k">Paid orders today<b>${paidToday.length}</b></div>`
      }
      <button class="k c" onclick="navigateTo('orders')">
        Pending orders<b>${pendingCount}</b><span class="note">Tap to take payment</span>
      </button>
      <button class="k c" onclick="navigateTo('inv')">
        Stock alerts<b style="color:var(--status-warn-text)">${alertItems.length} items</b><span class="note">Tap to open inventory</span>
      </button>
    </div>
    <div class="two" style="grid-template-columns:1fr minmax(260px,380px)">
      <div class="box">
        <h2 style="margin-bottom:10px">Needs attention</h2>
        ${
          alertItems.slice(0, 5).map((item) => {
            const daysLeft = getDaysUntilExpiry(item);
            const expiryNote = item.expiryDate && daysLeft <= 14 ? ` · expires in ${daysLeft} days` : "";
            return `
              <div class="mid" style="align-items:center;padding:10px 0">
                <span>
                  ${item.emoji} <b>${item.name}</b>
                  <div class="mt">${round2(item.quantity)} ${item.unit} left${expiryNote}</div>
                </span>
                ${renderStockStatusBadge(item)}
              </div>
            `;
          }).join("") || "<p class='note'>Everything is stocked and in date.</p>"
        }
      </div>
      <div style="display:grid;gap:14px">
        <button class="btn" style="min-height:84px;font-size:22px;border-radius:20px" onclick="navigateTo('menu')">Start new order</button>
        <button class="btn alt" style="min-height:70px;font-size:20px;border-radius:20px" onclick="navigateTo('was')">Log wastage</button>
      </div>
    </div>
  `;
}

function canAddProductToCart(productId) {
  const projectedItems = [
    ...state.cart.map((c) => ({ productId: c.productId, qty: c.qty })),
    { productId, qty: 1 }
  ];
  return hasSufficientStockForItems(projectedItems);
}

function renderMenuPosView() {
  renderPillGroup(qs("#menuCategoryPills"), ["All", "Waffles", "Corn in Cup", "Drinks"], menuCategoryFilter, (selected) => {
    menuCategoryFilter = selected;
    renderMenuPosView();
  });

  const filteredProducts = MENU_PRODUCTS.filter(
    (p) => (menuCategoryFilter === "All" || p.category === menuCategoryFilter) && p.name.toLowerCase().includes(menuSearchQuery)
  );

  const tilesEl = qs("#menuTilesGrid");
  tilesEl.innerHTML = filteredProducts.length ? "" : '<div class="empty">No menu items match that search.</div>';

  filteredProducts.forEach((product) => {
    const available = canAddProductToCart(product.id);
    const tileBtn = document.createElement("button");
    tileBtn.className = "tile";
    tileBtn.disabled = !available;
    tileBtn.innerHTML = `
      <span class="e">${product.emoji}</span>
      <b>${product.name}</b>
      <span class="p">${formatRM(product.price)}</span>
      ${available ? "" : '<span class="note">Sold out</span>'}
    `;
    tileBtn.onclick = () => {
      const existingLine = state.cart.find((c) => c.productId === product.id);
      if (existingLine) existingLine.qty++;
      else state.cart.push({ productId: product.id, qty: 1 });
      renderMenuPosView();
    };
    tilesEl.appendChild(tileBtn);
  });

  qs("#previewOrderId").textContent = "#ORD-202612-" + String(state.nextOrderSeq).padStart(2, "0");

  const activeMember = state.activeMemberId ? findMemberById(state.activeMemberId) : null;
  qs("#memberStatusBox").innerHTML = activeMember
    ? `
      <div class="tl">
        <span><b>${activeMember.name}</b><div class="note">${activeMember.points} points</div></span>
        <button class="btn alt sm" onclick="state.activeMemberId=null;state.redeemPointsEnabled=false;qs('#memberPhoneInput').value='';renderMenuPosView()">Clear</button>
      </div>
    `
    : '<div class="note">Walk-in customer</div>';

  const pricedItems = state.cart.map((c) => ({
    productId: c.productId,
    qty: c.qty,
    unitPrice: findProductById(c.productId).price
  }));
  const totals = calculateOrderTotals(pricedItems, activeMember, state.redeemPointsEnabled);

  qs("#cartLinesBox").innerHTML = state.cart.length
    ? state.cart
        .map((line) => {
          const prod = findProductById(line.productId);
          return `
            <div class="ln2">
              <b>${prod.name}</b>
              <b>${formatRM(line.qty * prod.price)}</b>
              <span class="note">${formatRM(prod.price)} each</span>
              <span class="qb">
                <button onclick="adjustCartQty(${line.productId},-1)" aria-label="Remove one">−</button>
                <b>${line.qty}</b>
                <button onclick="adjustCartQty(${line.productId},1)" aria-label="Add one">+</button>
              </span>
            </div>
          `;
        })
        .join("")
    : '<div class="empty" style="padding:22px">Tap an item to start the order.</div>';

  const canRedeemBlock =
    activeMember &&
    Math.floor(Math.min(activeMember.points, totals.subtotal / LOYALTY_POINT_VALUE_RM) / LOYALTY_POINTS_PER_BLOCK) > 0;

  qs("#cartTotalsBox").innerHTML = `
    <div class="sumr"><span>Subtotal</span><span>${formatRM(totals.subtotal)}</span></div>
    ${
      activeMember
        ? `
          <button class="btn ${state.redeemPointsEnabled ? "" : "alt"} sm" style="width:100%"
            ${canRedeemBlock ? "" : "disabled"}
            onclick="state.redeemPointsEnabled=!state.redeemPointsEnabled;renderMenuPosView()">
            ${
              state.redeemPointsEnabled
                ? `Redeeming ${totals.redeemedPoints} points (−${formatRM(totals.discount)})`
                : canRedeemBlock
                  ? "Redeem points"
                  : "Not enough points to redeem"
            }
          </button>
        `
        : ""
    }
    <div class="sumr t"><span>Total</span><span>${formatRM(totals.total)}</span></div>
    ${activeMember ? `<div class="note">Earns ${totals.earnedPoints} points</div>` : ""}
  `;

  renderPillGroup(qs("#paymentMethodPills"), ["Cash", "Card", "QR"], state.paymentMethod, (method) => {
    state.paymentMethod = method;
    renderMenuPosView();
  }, "x");

  qs("#chargeOrderBtn").textContent = "Charge " + formatRM(totals.total);
  persistState();
}

function adjustCartQty(productId, delta) {
  const line = state.cart.find((c) => c.productId === productId);
  if (!line) return;
  if (delta > 0 && !canAddProductToCart(productId)) {
    showToast("Not enough stock for another " + findProductById(productId).name);
    return;
  }
  line.qty += delta;
  if (line.qty < 1) {
    state.cart = state.cart.filter((item) => item !== line);
  }
  renderMenuPosView();
}

qs("#menuSearchInput").oninput = (e) => {
  menuSearchQuery = e.target.value.toLowerCase();
  renderMenuPosView();
};

qs("#findMemberBtn").onclick = () => {
  const digits = qs("#memberPhoneInput").value.replace(/\D/g, "");
  if (digits.length < 3) {
    showToast("Type at least 3 digits of the phone number");
    return;
  }
  const matchedMember = state.members.find((m) => m.phone.replace(/\D/g, "").includes(digits));
  if (!matchedMember) {
    showToast("No member found. Continue as walk-in or check the number");
    return;
  }
  state.activeMemberId = matchedMember.id;
  renderMenuPosView();
};

function buildOrderRecord(status) {
  const member = state.activeMemberId ? findMemberById(state.activeMemberId) : null;
  const items = state.cart.map((c) => {
    const prod = findProductById(c.productId);
    return { productId: c.productId, name: prod.name, qty: c.qty, unitPrice: prod.price };
  });
  const totals = calculateOrderTotals(items, member, state.redeemPointsEnabled);

  return {
    id: "ORD-202612-" + String(state.nextOrderSeq).padStart(2, "0"),
    date: "2026-12-02",
    time: new Date().toTimeString().slice(0, 5),
    staff: getCurrentStaffName(),
    memberId: state.activeMemberId,
    items,
    subtotal: totals.subtotal,
    discount: totals.discount,
    total: totals.total,
    paymentMethod: state.paymentMethod,
    status,
    redeemedPoints: totals.redeemedPoints,
    earnedPoints: totals.earnedPoints,
    isLiveDemoOrder: true
  };
}

function resetCartAfterSubmission() {
  state.cart = [];
  state.activeMemberId = null;
  state.redeemPointsEnabled = false;
  qs("#memberPhoneInput").value = "";
  state.nextOrderSeq++;
}

qs("#holdOrderBtn").onclick = () => {
  if (!state.cart.length) return showToast("Add an item before holding the order");
  const order = buildOrderRecord("Pending");
  state.orders.unshift(order);
  resetCartAfterSubmission();
  renderApp();
  showToast(`Order ${order.id} held. Take payment from Orders`);
};

qs("#chargeOrderBtn").onclick = () => {
  if (!state.cart.length) return showToast("Add an item before charging");
  const order = buildOrderRecord("Paid");
  if (!hasSufficientStockForItems(order.items)) {
    return showToast("Not enough stock to make this order");
  }
  settlePaidOrder(order);
  state.orders.unshift(order);
  resetCartAfterSubmission();
  renderApp();
  showOrderReceiptModal(order);
};

function showOrderReceiptModal(order) {
  const member = order.memberId && findMemberById(order.memberId);
  const lineRows = order.items
    .map((line) => `<div class="sumr"><span>${line.qty} × ${line.name}</span><span>${formatRM(line.qty * line.unitPrice)}</span></div>`)
    .join("");
  const discountRow = order.discount
    ? `<div class="sumr"><span>Points discount</span><span>−${formatRM(order.discount)}</span></div>`
    : "";
  const loyaltyNote = member
    ? `<p class="note">${member.name}: +${order.earnedPoints} points earned · balance ${member.points}</p>`
    : "";

  openModal(`
    <h2>Payment received</h2>
    <div class="note">${order.id} · ${order.paymentMethod} · ${formatShortName(order.staff)}</div>
    <div class="rc" style="margin:14px 0">
      ${lineRows}
      ${discountRow}
      <div class="sumr t"><span>Total</span><span>${formatRM(order.total)}</span></div>
    </div>
    ${loyaltyNote}
    <div class="r2">
      <button class="btn alt" onclick="window.print()">Print</button>
      <button class="btn" onclick="closeModal()">New order</button>
    </div>
  `);
}

function renderOrdersView() {
  qs("#ordersTableBody").innerHTML = state.orders
    .map((order) => {
      const badgeStyle = order.status === "Paid" ? "t-ok" : order.status === "Pending" ? "t-wn" : "t-bd";
      const itemsSummary = order.items.map((i) => `${i.qty} × ${i.name}`).join(", ");
      const takePaymentBtn =
        order.status === "Pending"
          ? `<button class="btn sm" onclick="collectPendingOrderPayment('${order.id}')">Take payment</button>`
          : "";
      const cancelBtn =
        order.status !== "Cancelled" && isManager()
          ? ` <button class="btn alt sm" onclick="promptCancelOrder('${order.id}')">Cancel</button>`
          : "";

      return `
        <tr>
          <td><b>${order.id}</b></td>
          <td>${formatDisplayDate(order.date)}<div class="mt">${order.time}</div></td>
          <td>${itemsSummary}</td>
          <td>${formatShortName(order.staff)}</td>
          <td class="r">${formatRM(order.total)}<div class="mt">${order.paymentMethod}</div></td>
          <td><span class="tg ${badgeStyle}">${order.status}</span></td>
          <td class="r">${takePaymentBtn}${cancelBtn}</td>
        </tr>
      `;
    })
    .join("");
}

function collectPendingOrderPayment(orderId) {
  const order = findOrderById(orderId);
  if (!hasSufficientStockForItems(order.items)) {
    return showToast("Not enough stock to make this order");
  }
  order.status = "Paid";
  order.isLiveDemoOrder = true;
  order.date = "2026-12-02";
  settlePaidOrder(order);
  renderApp();
  showOrderReceiptModal(order);
}

function promptCancelOrder(orderId) {
  openModal(`
    <h2>Cancel ${orderId}?</h2>
    <p class="note">Stock and points are put back, and the order stays in the list as Cancelled.</p>
    <label class="f" for="cancelReasonInput">Reason</label>
    <input class="in" id="cancelReasonInput" placeholder="e.g. Customer changed their mind">
    <p class="err" id="cancelReasonError"></p>
    <div class="r2">
      <button class="btn alt" onclick="closeModal()">Keep order</button>
      <button class="btn" onclick="confirmCancelOrder('${orderId}')">Cancel order</button>
    </div>
  `);
}

function confirmCancelOrder(orderId) {
  const reason = qs("#cancelReasonInput").value.trim();
  if (!reason) {
    qs("#cancelReasonError").textContent = "Enter a reason to cancel this order.";
    return;
  }
  const order = findOrderById(orderId);
  if (order.status === "Paid") {
    applyInventoryDeduction(order.items, -1);
    const member = order.memberId && findMemberById(order.memberId);
    if (member) member.points -= order.earnedPoints - order.redeemedPoints;
  }
  order.status = "Cancelled";
  order.cancelReason = reason;
  closeModal();
  renderApp();
  showToast(`${orderId} cancelled`);
}
