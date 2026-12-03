/* =========================================================================
   MODULE 3C: SALES & EMPLOYEE ANALYTICS, STAFF DIRECTORY & EXPORT
   ========================================================================= */
function generateBaselineDailyRevenue(dayIndex) {
  const base = 1250 + 420 * Math.sin(dayIndex * 0.9) + 160 * Math.cos(dayIndex * 2.3);
  const isWeekend = dayIndex % 7 === 5 || dayIndex % 7 === 6;
  return Math.round(base * (isWeekend ? 1.25 : 1));
}

const DAILY_REVENUE_SERIES = Array.from({ length: 75 }, (_, idx) => generateBaselineDailyRevenue(idx));

function renderAnalyticsView() {
  renderPillGroup(qs("#analyticsPeriodPills"), ["Today", "This Week", "This Month", "Yearly"], analyticsPeriod, (period) => {
    analyticsPeriod = period;
    renderAnalyticsView();
  });

  const selectedBranch = qs("#branchSelect").value;
  const branchFactor = BRANCH_MULTIPLIERS[selectedBranch];
  const livePaidOrders = state.orders.filter((o) => o.isLiveDemoOrder && o.status === "Paid");
  const liveRevenueAdd = selectedBranch === "Campus Kiosk" ? 0 : sumArray(livePaidOrders.map((o) => o.total));
  const isYearly = analyticsPeriod === "Yearly";

  const scaledDaily = DAILY_REVENUE_SERIES.map((v) => v * branchFactor);
  scaledDaily[74] += liveRevenueAdd;

  const scaledMonthly = [
    ...MONTHLY_BASELINE_REVENUE.map((v) => v * branchFactor),
    (DAILY_REVENUE_SERIES[73] + DAILY_REVENUE_SERIES[74]) * branchFactor + liveRevenueAdd
  ];

  const daysInPeriod = PERIOD_DAY_COUNTS[analyticsPeriod];
  const currentSeries = isYearly ? scaledMonthly : scaledDaily.slice(75 - daysInPeriod);
  const previousSeries = isYearly
    ? currentSeries.map((v) => v * 0.87)
    : scaledDaily.slice(75 - 2 * daysInPeriod, 75 - daysInPeriod);

  const periodRevenue = sumArray(currentSeries);
  const prevRevenue = sumArray(previousSeries);
  const approxOrderCount = Math.round(periodRevenue / 36.7);
  const prevOrderCount = Math.round(prevRevenue / 36.7);
  const avgOrderValue = periodRevenue / approxOrderCount;
  const prevAvgOrderValue = prevRevenue / prevOrderCount;

  const formatDelta = (currentVal, prevVal) => {
    const pctChange = (currentVal / prevVal - 1) * 100;
    const cssClass = pctChange >= 0 ? "up" : "dn";
    const sign = pctChange >= 0 ? "+" : "";
    return `<span class="${cssClass}">${sign}${pctChange.toFixed(1)}% vs ${isYearly ? "last year" : "last period"}</span>`;
  };

  const alertCount = state.inventory.filter(isStockAlertActive).length;
  const shortDateFormatter = (d) => d.toLocaleDateString("en-GB", { day: "numeric", month: "short" });
  const startDate = new Date(DEMO_TODAY);
  startDate.setDate(startDate.getDate() - daysInPeriod + 1);

  qs("#analyticsDateRangeNote").textContent =
    (isYearly
      ? "Jan to 2 Dec 2026"
      : daysInPeriod === 1
        ? "2 Dec 2026"
        : `${shortDateFormatter(startDate)} to 2 Dec 2026`) +
    " · " +
    selectedBranch;

  qs("#analyticsKpiGrid").innerHTML = `
    <div class="k">Total Revenue<b>${formatRM(periodRevenue)}</b>${formatDelta(periodRevenue, prevRevenue)}</div>
    <div class="k">Total Orders<b>${approxOrderCount.toLocaleString()}</b>${formatDelta(approxOrderCount, prevOrderCount)}</div>
    <div class="k">Average Order Value<b>${formatRM(avgOrderValue)}</b>${formatDelta(avgOrderValue, prevAvgOrderValue)}</div>
    <button class="k c" onclick="navigateTo('inv')">
      Low Stock Alerts<b style="color:var(--status-warn-text)">${alertCount} Items</b><span class="note">Open inventory</span>
    </button>
    <div class="k">Top Selling Product<b style="font-size:22px">Kaya Fish Waffle</b><span class="note">${Math.round(approxOrderCount * 0.21)} sold</span></div>
  `;

  const monthNames = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
  const chartPoints = isYearly
    ? scaledMonthly.map((val, idx) => ({ label: monthNames[idx], value: val }))
    : scaledDaily.slice(75 - Math.max(7, daysInPeriod)).map((val, idx, arr) => {
        const pointDate = new Date(DEMO_TODAY);
        pointDate.setDate(pointDate.getDate() - (arr.length - 1 - idx));
        return { label: shortDateFormatter(pointDate), value: val };
      });

  qs("#trendLegendAvgLabel").textContent = isYearly ? "3-month average" : "7-day average";

  const svgWidth = 620;
  const svgHeight = 240;
  const pointCount = chartPoints.length;
  const maxAxisValue = Math.max(...chartPoints.map((p) => p.value)) * 1.1;
  const barSlotWidth = (svgWidth - 52) / pointCount;

  let svgMarkup = `<svg viewBox="0 0 ${svgWidth} ${svgHeight + 30}" width="100%" role="img" aria-label="Revenue bars with moving average line">`;
  [0, 0.33, 0.66, 1].forEach((ratio) => {
    const yPos = svgHeight - ratio * svgHeight;
    const axisLabel = Math.round((ratio * maxAxisValue) / 100) * 100;
    svgMarkup += `<line x1="52" x2="${svgWidth}" y1="${yPos}" y2="${yPos}" stroke="var(--border-warm)"/>`;
    svgMarkup += `<text x="0" y="${yPos + 4}" font-size="11" fill="var(--ink-muted)">RM ${axisLabel}</text>`;
  });

  chartPoints.forEach((pt, idx) => {
    const barHeight = (pt.value / maxAxisValue) * svgHeight;
    const xPos = 52 + idx * barSlotWidth + 3;
    const barWidth = Math.max(3, barSlotWidth - 6);
    svgMarkup += `<rect x="${xPos}" y="${svgHeight - barHeight}" width="${barWidth}" height="${barHeight}" rx="4" fill="var(--brand-red)"><title>${pt.label}: ${formatRM(pt.value)}</title></rect>`;
    if (pointCount <= 12 || idx % 5 === 0) {
      svgMarkup += `<text x="${xPos + barWidth / 2}" y="${svgHeight + 20}" font-size="11" text-anchor="middle" fill="var(--ink-muted)">${pt.label}</text>`;
    }
  });

  const movingWindow = isYearly ? 3 : 7;
  const avgLinePoints = chartPoints
    .map((pt, idx) => {
      const windowSlice = chartPoints.slice(Math.max(0, idx - movingWindow + 1), idx + 1);
      const avgVal = sumArray(windowSlice.map((q) => q.value)) / windowSlice.length;
      const xCenter = 52 + idx * barSlotWidth + barSlotWidth / 2;
      const yCenter = svgHeight - (avgVal / maxAxisValue) * svgHeight;
      return `${xCenter},${yCenter}`;
    })
    .join(" ");

  svgMarkup += `<polyline fill="none" stroke="var(--status-warn-bg)" stroke-width="3" stroke-linecap="round" points="${avgLinePoints}"/></svg>`;
  qs("#analyticsChartContainer").innerHTML = svgMarkup;

  const scaleRatio = (periodRevenue - liveRevenueAdd) / 45820.5;
  const leaderboardRows = STAFF_RECORDS.map(([staffName, baseOrders, baseSales]) => {
    const staffLiveOrders = selectedBranch === "Campus Kiosk" ? [] : livePaidOrders.filter((o) => o.staff === staffName);
    const totalOrders = Math.round(baseOrders * scaleRatio) + staffLiveOrders.length;
    const totalSales = baseSales * scaleRatio + sumArray(staffLiveOrders.map((o) => o.total));
    return [staffName, totalOrders, totalSales];
  }).sort((a, b) => b[2] - a[2]);

  qs("#employeeLeaderboard").innerHTML = leaderboardRows
    .map(([staffName, totalOrders, totalSales]) => {
      const initials = staffName
        .split(" ")
        .map((w) => w[0])
        .slice(0, 2)
        .join("");
      return `
        <div class="lr">
          <span class="av">${initials}</span>
          <span>${staffName}</span>
          <span class="r">${totalOrders}</span>
          <b class="r">${formatRM(totalSales).replace(".00", "")}</b>
        </div>
      `;
    })
    .join("");
}

qs("#branchSelect").onchange = renderAnalyticsView;
bindDropdownMenu(qs("#exportReportBtn"), qs("#exportReportMenu"));

qs("#exportReportMenu").onclick = (e) => {
  const exportType = e.target.dataset.x;
  if (!exportType) return;
  if (exportType === "CSV") {
    const csvLines = ["Date,Revenue (RM)"];
    const daysCount = PERIOD_DAY_COUNTS[analyticsPeriod] || 30;
    DAILY_REVENUE_SERIES.slice(75 - daysCount).forEach((val, idx) => {
      csvLines.push(`Day ${idx + 1},${val}`);
    });
    const downloadLink = document.createElement("a");
    downloadLink.href = "data:text/csv;charset=utf-8," + encodeURIComponent(csvLines.join("\n"));
    downloadLink.download = "golden-fish-sales.csv";
    downloadLink.click();
    showToast("CSV downloaded");
  } else {
    showToast("Choose Save as PDF in the print dialog");
    setTimeout(() => window.print(), 500);
  }
};

function renderStaffView() {
  qs("#staffTableBody").innerHTML = STAFF_RECORDS.map(([fullName, ordersCount, salesRM, role]) => {
    const initials = fullName
      .split(" ")
      .map((w) => w[0])
      .slice(0, 2)
      .join("");
    return `
      <tr>
        <td><span class="av" style="display:inline-grid;margin-right:10px;vertical-align:middle">${initials}</span><b>${fullName}</b></td>
        <td>${role}</td>
        <td>Telipok Branch</td>
        <td class="r">${ordersCount}</td>
        <td class="r">${formatRM(salesRM)}</td>
      </tr>
    `;
  }).join("");
}
