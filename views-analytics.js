const LIVE_SALES_ANALYTICS_URL = "Golden%20Fish%20POS%20system/admin/sales_analytics.php";

function renderAnalyticsView() {
  window.location.assign(LIVE_SALES_ANALYTICS_URL);
}

function renderStaffView() {
  window.location.assign(LIVE_SALES_ANALYTICS_URL + "#employee-performance");
}
