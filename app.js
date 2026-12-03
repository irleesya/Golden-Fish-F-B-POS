/* =========================================================================
   APPLICATION SHELL, ROUTER, UI HELPERS & TEAM INTEGRATION API
   ========================================================================= */
let toastTimer;
function showToast(message) {
  const toastEl = qs("#toastBanner");
  toastEl.textContent = message;
  toastEl.classList.add("on");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toastEl.classList.remove("on"), 2600);
}

function openModal(htmlContent) {
  const dlg = qs("#modalDialog");
  dlg.innerHTML = htmlContent;
  dlg.showModal();
}

function closeModal() {
  qs("#modalDialog").close();
}

function bindDropdownMenu(triggerBtn, menuEl) {
  triggerBtn.onclick = (event) => {
    event.stopPropagation();
    const isAlreadyOpen = menuEl.classList.contains("on");
    document.querySelectorAll(".menu").forEach((m) => m.classList.remove("on"));
    if (!isAlreadyOpen) menuEl.classList.add("on");
  };
}

document.addEventListener("click", () => {
  document.querySelectorAll(".menu").forEach((m) => m.classList.remove("on"));
});

function renderPillGroup(containerEl, labels, activeValue, onSelect, baseClass = "cp") {
  containerEl.innerHTML = "";
  labels.forEach((label) => {
    const btn = document.createElement("button");
    btn.className = baseClass + (label === activeValue ? " on" : "");
    btn.textContent = label;
    btn.onclick = () => onSelect(label);
    containerEl.appendChild(btn);
  });
}

function renderMenuOptions(menuEl, entries, activeKey, onSelect) {
  menuEl.innerHTML = "";
  entries.forEach(([key, label]) => {
    const btn = document.createElement("button");
    btn.className = key === activeKey ? "on" : "";
    btn.textContent = label;
    btn.onclick = () => onSelect(key);
    menuEl.appendChild(btn);
  });
}

const VIEW_RENDERERS = {
  home: renderHomeView,
  menu: renderMenuPosView,
  orders: renderOrdersView,
  inv: renderInventoryView,
  was: renderWastageView,
  ana: renderAnalyticsView,
  staff: renderStaffView,
  set: () => {}
};

function navigateTo(viewName) {
  if (!isManager() && (viewName === "ana" || viewName === "staff")) {
    showToast("Manager access required for that screen");
    viewName = "home";
  }
  currentView = viewName;
  document.querySelectorAll(".view").forEach((sec) => sec.classList.toggle("on", sec.id === "v-" + viewName));
  document.querySelectorAll(".nv[data-v]").forEach((btn) => btn.classList.toggle("on", btn.dataset.v === viewName));
  qs("#mainWorkspace").scrollTop = 0;
  renderApp();
}

document.querySelectorAll(".nv[data-v]").forEach((btn) => {
  btn.onclick = () => navigateTo(btn.dataset.v);
});

function renderApp() {
  const pendingCount = state.orders.filter((o) => o.status === "Pending").length;
  qs("#pendingOrderBadge").textContent = pendingCount;
  qs("#pendingOrderBadge").style.display = pendingCount ? "" : "none";
  qs("#inventoryAlertDot").style.display = state.inventory.some(isStockAlertActive) ? "" : "none";
  qs("#navAnalyticsBtn").style.display = qs("#navStaffBtn").style.display = isManager() ? "" : "none";

  VIEW_RENDERERS[currentView]();
  persistState();
}

qs("#resetDemoBtn").onclick = () => {
  state = createInitialSeedState();
  restockStepsById = {};
  try {
    localStorage.removeItem(STORAGE_KEY);
  } catch (_) {
    // Ignore storage errors
  }
  showLoginOverlay();
  showToast("Demo reset to the starting data");
};

function showLoginOverlay() {
  qs("#login").classList.add("on");
}

document.querySelectorAll("[data-role]").forEach((btn) => {
  btn.onclick = () => {
    state.role = btn.dataset.role;
    qs("#login").classList.remove("on");
    navigateTo("home");
  };
});

qs("#logoutBtn").onclick = () => {
  state.role = null;
  persistState();
  showLoginOverlay();
};

// Public integration bridge so Au's and Eddie's scripts can read/update state safely
window.GoldenFishPOS = {
  getState: () => state,
  settlePaidOrder,
  applyInventoryDeduction,
  restockInventoryItem,
  recordWastageEntry,
  refreshUI: renderApp
};

initializeWastageFormDefaults();
if (state.role) {
  navigateTo("home");
} else {
  showLoginOverlay();
  navigateTo("home");
}