// ══════════════════════════════════════════════════════════
// WearWise Admin Portal — API-Driven Interactive Engine
// All data sourced from real API calls — zero hardcoded numbers
// ══════════════════════════════════════════════════════════

// 1. Constants & Chart registry
const API_BASE = "";
const TAN = "#C9A96E",
  DARK = "#2C2416",
  DARK_MID = "#4A3F35",
  MUTED = "#B8A99A",
  GREEN = "#5A8A6A",
  AMBER = "#C49A3A",
  RED = "#C0806A";

const chartInstances = {};
function destroyChart(id) {
  if (chartInstances[id]) {
    chartInstances[id].destroy();
    delete chartInstances[id];
  }
}

// Chart.js global defaults
if (window.Chart) {
  Chart.defaults.font.family = "'Inter', sans-serif";
  Chart.defaults.font.size = 11;
  Chart.defaults.color = MUTED;
}

// 2. Formatters
function fmtRM(val) {
  const n = Number(val) || 0;
  return (
    "RM " +
    n.toLocaleString("en-MY", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })
  );
}
function fmtCompact(val) {
  const n = Number(val) || 0;
  if (n >= 1000000) return "RM " + (n / 1000000).toFixed(1) + "M";
  if (n >= 1000) return "RM " + (n / 1000).toFixed(1) + "K";
  return "RM " + n.toFixed(0);
}

// 3. API fetch helper
async function apiFetch(endpoint) {
  try {
    const r = await fetch(API_BASE + endpoint);
    if (!r.ok) return null;
    return await r.json();
  } catch (e) {
    console.error("apiFetch error:", endpoint, e);
    return null;
  }
}

// 4. Toast notification
function showToast(msg) {
  let toast = document.getElementById("ww-toast");
  if (!toast) {
    toast = document.createElement("div");
    toast.id = "ww-toast";
    Object.assign(toast.style, {
      position: "fixed",
      bottom: "24px",
      right: "24px",
      background: DARK,
      color: "#FAF7F2",
      padding: "12px 20px",
      borderRadius: "8px",
      fontFamily: "Inter, sans-serif",
      fontSize: "13px",
      boxShadow: "0 4px 16px rgba(44,36,22,0.18)",
      zIndex: "9999",
      transition: "opacity 0.3s",
      maxWidth: "340px",
      lineHeight: "1.5",
    });
    document.body.appendChild(toast);
  }
  toast.textContent = msg;
  toast.style.opacity = "1";
  clearTimeout(toast._timer);
  toast._timer = setTimeout(() => {
    toast.style.opacity = "0";
  }, 4000);
}

// 5. Date display
function updateDate() {
  const el = document.getElementById("topbarDate");
  if (!el) return;
  const now = new Date();
  el.textContent = now.toLocaleDateString("en-MY", {
    weekday: "short",
    year: "numeric",
    month: "short",
    day: "numeric",
  });
}

// 6. View switching
let currentView = "dashboard";
function switchView(viewId, navEl) {
  document
    .querySelectorAll(".view")
    .forEach((v) => v.classList.remove("active"));
  document
    .querySelectorAll(".nav-item")
    .forEach((n) => n.classList.remove("active"));

  const target = document.getElementById("view-" + viewId);
  if (target) target.classList.add("active");
  if (navEl) navEl.classList.add("active");

  const titles = {
    dashboard: "Control Panel",
    pricepulse: "Price Pulse",
    heatmap: "Inventory Heatmap",
    clearance: "Clearance Engine",
    products: "Products Management",
    orders: "Orders Management",
  };
  const breadcrumbs = {
    dashboard: "Admin → Control Panel",
    pricepulse: "Admin → Price Pulse",
    heatmap: "Admin → Inventory Heatmap",
    clearance: "Admin → Clearance Engine",
    products: "Admin → Products Management",
    orders: "Admin → Orders Management",
  };

  const pageTitle = document.getElementById("pageTitle");
  const breadcrumb = document.getElementById("breadcrumb");
  if (pageTitle) pageTitle.textContent = titles[viewId] || viewId;
  if (breadcrumb) breadcrumb.textContent = breadcrumbs[viewId] || "";

  currentView = viewId;

  if (viewId === "dashboard") loadDashboard();
  if (viewId === "pricepulse") loadPricePulse(currentPricePulseProduct);
  if (viewId === "heatmap")
    loadHeatmap(currentHeatmapProduct, currentHeatmapMetric);
  if (viewId === "clearance") loadClearance();
  if (viewId === "products") loadProducts();
  if (viewId === "orders") loadOrders();
}
window.switchView = switchView;

// ════════════════════════════════════════════
// 7. DASHBOARD
// ════════════════════════════════════════════
let currentSalesRange = "7d";

async function loadDashboard() {
  // Fire all requests in parallel
  const [dash, cats, activity] = await Promise.all([
    apiFetch("/api/dashboard"),
    apiFetch("/api/categories"),
    apiFetch("/api/activity"),
  ]);

  // — KPI Cards —
  renderDashboardKPIs(dash);

  // — Sales Chart —
  await renderSalesChart(currentSalesRange);

  // — Categories —
  renderCategories(cats);

  // — Activity Feed —
  renderActivity(activity);
}

function renderDashboardKPIs(dash) {
  const d = dash || {};
  const revCard = document.getElementById("kpi-revenue");
  const ordCard = document.getElementById("kpi-orders");
  const invCard = document.getElementById("kpi-inventory");
  const clCard = document.getElementById("kpi-clearance");

  if (revCard) {
    const revVal = Number(d.revenue_mtd) || 0;
    const revDelta = Number(d.revenue_change_pct) || 0;
    const revSign = revDelta >= 0 ? "▲" : "▼";
    const revCls = revDelta >= 0 ? "positive" : "negative";
    revCard.querySelector(".kpi-value").textContent = fmtCompact(revVal);
    const revDeltaEl = revCard.querySelector(".kpi-delta");
    revDeltaEl.textContent =
      revSign + " " + Math.abs(revDelta).toFixed(1) + "% vs last month";
    revDeltaEl.className = "kpi-delta " + revCls;
  }

  if (ordCard) {
    const ordVal = Number(d.orders_mtd) || 0;
    const ordDelta = Number(d.orders_change_pct) || 0;
    const ordSign = ordDelta >= 0 ? "▲" : "▼";
    const ordCls = ordDelta >= 0 ? "positive" : "negative";
    ordCard.querySelector(".kpi-value").textContent =
      ordVal.toLocaleString("en-MY");
    const ordDeltaEl = ordCard.querySelector(".kpi-delta");
    ordDeltaEl.textContent =
      ordSign + " " + Math.abs(ordDelta).toFixed(1) + "% vs last month";
    ordDeltaEl.className = "kpi-delta " + ordCls;
  }

  if (invCard) {
    invCard.querySelector(".kpi-value").textContent = (
      Number(d.active_skus) || 0
    ).toLocaleString("en-MY");
    invCard.querySelector(".kpi-delta").textContent =
      "Active SKUs in catalogue";
    invCard.querySelector(".kpi-delta").className = "kpi-delta neutral";
  }

  if (clCard) {
    clCard.querySelector(".kpi-value").textContent =
      Number(d.flagged_count) || 0;
    clCard.querySelector(".kpi-delta").textContent =
      "Variants flagged for clearance";
    clCard.querySelector(".kpi-delta").className = "kpi-delta negative";
  }
}

async function renderSalesChart(range) {
  currentSalesRange = range;

  // Update chip UI
  document
    .querySelectorAll("#chip-7d, #chip-30d, #chip-90d")
    .forEach((c) => c.classList.remove("active"));
  const rangeMap = { "7d": "chip-7d", "30d": "chip-30d", "90d": "chip-90d" };
  const chipEl = document.getElementById(rangeMap[range]);
  if (chipEl) chipEl.classList.add("active");

  const data = await apiFetch("/api/sales?range=" + range);
  const rows = Array.isArray(data) ? data : [];

  const labels = rows.map((r) => r.label || "");
  const revenues = rows.map((r) => Number(r.revenue) || 0);
  const units = rows.map((r) => Number(r.units_sold) || 0);

  destroyChart("salesChart");
  const canvas = document.getElementById("salesChart");
  if (!canvas) return;
  const ctx = canvas.getContext("2d");

  chartInstances["salesChart"] = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: "line",
          label: "Revenue (RM)",
          data: revenues,
          borderColor: TAN,
          backgroundColor: "rgba(201,169,110,0.08)",
          borderWidth: 2,
          pointRadius: 4,
          pointBackgroundColor: TAN,
          fill: true,
          tension: 0.4,
          yAxisID: "yRevenue",
        },
        {
          type: "bar",
          label: "Units Sold",
          data: units,
          backgroundColor: "rgba(74,63,53,0.45)",
          borderRadius: 4,
          yAxisID: "yUnits",
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: "index", intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              if (ctx.dataset.label === "Revenue (RM)")
                return " Revenue: " + fmtRM(ctx.parsed.y);
              return " Units: " + ctx.parsed.y;
            },
          },
        },
      },
      scales: {
        x: { grid: { color: "rgba(184,169,154,0.12)" } },
        yRevenue: {
          type: "linear",
          position: "left",
          grid: { color: "rgba(184,169,154,0.12)" },
          ticks: { callback: (v) => fmtCompact(v) },
        },
        yUnits: {
          type: "linear",
          position: "right",
          grid: { display: false },
          ticks: { callback: (v) => v + "u" },
        },
      },
    },
  });
}

function renderCategories(data) {
  const list = document.querySelector("#card-categories .category-list");
  if (!list) return;
  const rows = Array.isArray(data) ? data : [];

  if (rows.length === 0) {
    list.innerHTML =
      '<div style="padding:16px;color:#B8A99A;font-size:13px;font-family:Inter;">No category data available.</div>';
    return;
  }

  list.innerHTML = rows
    .map((row) => {
      const pct = Number(row.pct) || 0;
      return `
      <div class="category-row">
        <div class="category-name">${escHtml(row.name || "")}</div>
        <div class="category-bar-wrap"><div class="category-bar" style="width:${pct.toFixed(1)}%"></div></div>
        <div class="category-pct">${pct.toFixed(0)}%</div>
      </div>`;
    })
    .join("");
}

function renderActivity(data) {
  const list = document.querySelector("#card-activity .activity-list");
  if (!list) return;
  const rows = Array.isArray(data) ? data : [];

  if (rows.length === 0) {
    list.innerHTML =
      '<div style="padding:16px;color:#B8A99A;font-size:13px;font-family:Inter;">No recent activity.</div>';
    return;
  }

  list.innerHTML = rows
    .map((r) => {
      const dotColor =
        r.type === "order" ? "green" : r.type === "alert" ? "red" : "amber";
      const timeAgo = r.time_ago || relativeTime(r.order_date || r.time || "");
      const text =
        r.text ||
        `Order ${escHtml(r.order_ref || "")} — ${escHtml(r.customer_name || "")}`;
      return `
      <div class="activity-item">
        <div class="activity-dot ${dotColor}"></div>
        <div class="activity-content">
          <div class="activity-text">${text}</div>
          <div class="activity-time">${timeAgo}</div>
        </div>
      </div>`;
    })
    .join("");
}

function relativeTime(dateStr) {
  if (!dateStr) return "";
  const diff = Date.now() - new Date(dateStr).getTime();
  const mins = Math.floor(diff / 60000);
  if (mins < 1) return "just now";
  if (mins < 60) return mins + " min ago";
  const hrs = Math.floor(mins / 60);
  if (hrs < 24) return hrs + " hr ago";
  const days = Math.floor(hrs / 24);
  return days + " day" + (days > 1 ? "s" : "") + " ago";
}

function renderDonut(health) {
  const h = health || {};
  const inStock = Number(h.in_stock_pct) || 0;
  const lowStock = Number(h.low_stock_pct) || 0;
  const clr = Number(h.clearance_pct) || 0;

  // Update legend labels
  const lIs = document.getElementById("legend-instock");
  const lLs = document.getElementById("legend-lowstock");
  const lCl = document.getElementById("legend-clearance");
  if (lIs) lIs.textContent = "In Stock (" + inStock.toFixed(0) + "%)";
  if (lLs) lLs.textContent = "Low Stock (" + lowStock.toFixed(0) + "%)";
  if (lCl) lCl.textContent = "Clearance (" + clr.toFixed(0) + "%)";

  destroyChart("donutChart");
  const canvas = document.getElementById("donutChart");
  if (!canvas) return;
  const ctx = canvas.getContext("2d");

  const hasData = inStock + lowStock + clr > 0;
  chartInstances["donutChart"] = new Chart(ctx, {
    type: "doughnut",
    data: {
      labels: ["In Stock", "Low Stock", "Clearance"],
      datasets: [
        {
          data: hasData ? [inStock, lowStock, clr] : [1, 0, 0],
          backgroundColor: [TAN, DARK_MID, RED],
          borderWidth: 0,
          hoverOffset: 4,
        },
      ],
    },
    options: {
      responsive: false,
      cutout: "68%",
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) =>
              " " + ctx.label + ": " + ctx.parsed.toFixed(1) + "%",
          },
        },
      },
    },
  });
}

// ════════════════════════════════════════════
// 8. PRICE PULSE
// ════════════════════════════════════════════
let currentPricePulseProduct = "1";
let currentPricePulseMonths = "6";

async function loadPricePulse(productId) {
  currentPricePulseProduct = String(productId || "1");
  const rangeEl = document.getElementById("pp-range-select");
  currentPricePulseMonths = rangeEl ? rangeEl.value : "6";

  const [ppData, histData] = await Promise.all([
    apiFetch(
      "/api/price-pulse?product_id=" +
        currentPricePulseProduct +
        "&months=" +
        encodeURIComponent(currentPricePulseMonths),
    ),
    apiFetch("/api/price-history?product_id=" + currentPricePulseProduct),
  ]);

  renderPricePulseChart(ppData);
  renderPriceAuditTable(histData, ppData);
}

function renderPricePulseChart(data) {
  const d = data || {};
  const pricePoints = Array.isArray(d.price_points) ? d.price_points : [];
  const salesPoints = Array.isArray(d.sales_points) ? d.sales_points : [];

  // Build aligned label set (union of dates)
  const allDates = [
    ...new Set([
      ...pricePoints.map((p) => p.date),
      ...salesPoints.map((p) => p.date),
    ]),
  ];

  const priceMap = {};
  pricePoints.forEach((p) => {
    priceMap[p.date] = p.price;
  });
  const salesMap = {};
  salesPoints.forEach((p) => {
    salesMap[p.date] = p.weekly_units;
  });

  const labels = allDates.length > 0 ? allDates : ["No data"];
  const prices = allDates.map((d) =>
    priceMap[d] != null ? Number(priceMap[d]) : null,
  );
  const units = allDates.map((d) =>
    salesMap[d] != null ? Number(salesMap[d]) : 0,
  );

  // Event annotations (price-change points)
  const eventAnnotations = {};
  pricePoints
    .filter((p) => p.event_label)
    .forEach((p, i) => {
      const idx = allDates.indexOf(p.date);
      if (idx >= 0) {
        eventAnnotations["evt" + i] = {
          type: "point",
          xValue: idx,
          yValue: Number(p.price),
          radius: 7,
          backgroundColor: AMBER,
          borderColor: "#fff",
          borderWidth: 2,
        };
      }
    });

  destroyChart("pricePulseChart");
  const canvas = document.getElementById("pricePulseChart");
  if (!canvas) return;
  const ctx = canvas.getContext("2d");

  const productName = d.product_name || "Product";
  const cardTitle = document.querySelector(
    "#card-price-pulse-main .card-title",
  );
  if (cardTitle)
    cardTitle.textContent = "Price History vs. Sales Velocity — " + productName;

  chartInstances["pricePulseChart"] = new Chart(ctx, {
    data: {
      labels,
      datasets: [
        {
          type: "line",
          label: "Unit Price (RM)",
          data: prices,
          borderColor: TAN,
          backgroundColor: "rgba(201,169,110,0.07)",
          borderWidth: 2.5,
          pointRadius: pricePoints.map((p) => (p.event_label ? 7 : 4)),
          pointBackgroundColor: pricePoints.map((p) =>
            p.event_label ? AMBER : TAN,
          ),
          fill: false,
          tension: 0.3,
          spanGaps: true,
          yAxisID: "yPrice",
        },
        {
          type: "bar",
          label: "Units Sold / Week",
          data: units,
          backgroundColor: "rgba(74,63,53,0.4)",
          borderRadius: 3,
          yAxisID: "yUnits",
        },
      ],
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: "index", intersect: false },
      plugins: {
        legend: { display: false },
        tooltip: {
          callbacks: {
            label: (ctx) => {
              if (ctx.dataset.label === "Unit Price (RM)")
                return " Price: " + fmtRM(ctx.parsed.y);
              return " Units/wk: " + ctx.parsed.y;
            },
          },
        },
      },
      scales: {
        x: { grid: { color: "rgba(184,169,154,0.12)" } },
        yPrice: {
          type: "linear",
          position: "left",
          grid: { color: "rgba(184,169,154,0.12)" },
          ticks: { callback: (v) => "RM " + v },
        },
        yUnits: {
          type: "linear",
          position: "right",
          grid: { display: false },
          ticks: { callback: (v) => v + "u" },
        },
      },
    },
  });
}

function renderPriceAuditTable(histData, ppData) {
  const tbody = document.querySelector("#priceHistoryTable tbody");
  if (!tbody) return;
  const rows = Array.isArray(histData) ? histData : [];

  if (rows.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="8" style="text-align:center;color:#B8A99A;padding:20px;">No price history records found.</td></tr>';
    return;
  }

  tbody.innerHTML = rows
    .map((r) => {
      const oldP = Number(r.old_price) || 0;
      const newP = Number(r.new_price) || 0;
      const pct = Number(r.change_pct) || 0;
      const isUp = newP >= oldP;
      const pctClass = isUp ? "badge-up" : "badge-down";
      const priceClass = isUp ? "price-up" : "price-down";
      const pctStr = (isUp ? "+" : "") + pct.toFixed(1) + "%";
      const rawDate = r.changed_at || r.effective_date;
      const dateStr = rawDate
        ? new Date(rawDate).toLocaleDateString("en-GB", {
            day: "numeric",
            month: "short",
            year: "numeric",
          })
        : "—";

      return `
      <tr>
        <td>${escHtml(r.sku || r.sku_code || "—")}</td>
        <td>${fmtRM(oldP)}</td>
        <td class="${priceClass}">${fmtRM(newP)}</td>
        <td><span class="${pctClass}">${escHtml(pctStr)}</span></td>
        <td>${escHtml(r.reason || r.change_reason || "—")}</td>
        <td>—</td>
      </tr>`;
    })
    .join("");
}

// ════════════════════════════════════════════
// 9. HEATMAP
// ════════════════════════════════════════════
let currentHeatmapProduct = "1";
let currentHeatmapMetric = "units_sold";

async function loadHeatmap(productId, metric) {
  currentHeatmapProduct = String(productId || "1");
  currentHeatmapMetric = metric || "units_sold";

  const data = await apiFetch(
    "/api/heatmap?product_id=" +
      currentHeatmapProduct +
      "&metric=" +
      currentHeatmapMetric,
  );
  renderHeatmapGrid(data);
}

function renderHeatmapGrid(data) {
  const d = data || {};
  const sizes = Array.isArray(d.sizes)
    ? d.sizes
    : ["XS", "S", "M", "L", "XL", "XXL"];
  const colors = Array.isArray(d.colors)
    ? d.colors
    : ["Sand", "Camel", "Black", "Olive", "Steel Blue", "Ivory"];
  const matrix = Array.isArray(d.data) ? d.data : [];

  // Flatten to find max val
  let maxVal = 0;
  matrix.forEach((row) => {
    if (Array.isArray(row))
      row.forEach((v) => {
        if (Number(v) > maxVal) maxVal = Number(v);
      });
  });

  const tbody = document.getElementById("heatmapBody");
  if (!tbody) return;

  if (matrix.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="' +
      (colors.length + 1) +
      '" style="text-align:center;color:#B8A99A;padding:20px;">No heatmap data available.</td></tr>';
    updateHeatmapInsights(null, null, sizes, colors);
    return;
  }

  tbody.innerHTML = sizes
    .map((size, si) => {
      const row = matrix[si] || [];
      const cells = colors
        .map((color, ci) => {
          const val = Number(row[ci]) || 0;
          const intensity = maxVal > 0 ? val / maxVal : 0;
          const bg =
            intensity > 0
              ? `rgba(201,169,110,${(0.12 + intensity * 0.78).toFixed(2)})`
              : "#F5F2EE";
          const textColor =
            intensity > 0.6 ? DARK : intensity > 0.2 ? DARK_MID : MUTED;
          const label =
            currentHeatmapMetric === "stock_remaining"
              ? val + " left"
              : val + " units";
          return `<td style="background:${bg};color:${textColor};cursor:default;" title="${escHtml(size)} × ${escHtml(color)}: ${val} ${currentHeatmapMetric === "stock_remaining" ? "remaining" : "sold"}">${val}</td>`;
        })
        .join("");
      return `<tr><th style="text-align:left;font-weight:600;font-size:12px;color:${DARK_MID};padding:8px 12px;">${escHtml(size)}</th>${cells}</tr>`;
    })
    .join("");

  updateHeatmapInsights(d.hottest, d.coldest, sizes, colors);
}

function updateHeatmapInsights(hottest, coldest, sizes, colors) {
  const ins = document.getElementById("heatmapInsights");
  if (!ins) return;

  const hottestText = hottest
    ? `🔥 Hottest: ${escHtml(hottest.size)} × ${escHtml(hottest.color)} — ${hottest.value} units`
    : "🔥 Hottest: No data";
  const coldestText = coldest
    ? `❄ Coldest: ${escHtml(coldest.size)} × ${escHtml(coldest.color)} — ${coldest.value} units`
    : "❄ Coldest: No data";

  ins.innerHTML = `
    <div class="insight-chip hot">${hottestText}</div>
    <div class="insight-chip cold">${coldestText}</div>`;
}

// ════════════════════════════════════════════
// 10. CLEARANCE ENGINE
// ════════════════════════════════════════════
let currentClearancePriority = "all";

async function loadClearance() {
  const rule = document.getElementById("cl-rule-select")?.value || "";
  const cat = document.getElementById("cl-cat-select")?.value || "";
  const params = new URLSearchParams({
    priority: currentClearancePriority,
    rule: rule,
    category: cat,
  });

  const [kpis, items] = await Promise.all([
    apiFetch("/api/clearance/kpis"),
    apiFetch("/api/clearance?" + params.toString()),
  ]);

  renderClearanceKPIs(kpis);
  renderClearanceTable(items);
}

function renderClearanceKPIs(kpis) {
  const k = kpis || {};

  const flaggedEl = document.querySelector("#cl-kpi-flagged .kpi-value");
  const potentialEl = document.querySelector("#cl-kpi-potential .kpi-value");
  const avgDiscEl = document.querySelector("#cl-kpi-avg-discount .kpi-value");
  const velocityEl = document.querySelector("#cl-kpi-velocity .kpi-value");

  if (flaggedEl) flaggedEl.textContent = Number(k.total_flagged) || 0;
  if (potentialEl)
    potentialEl.textContent = fmtCompact(Number(k.potential_recovery) || 0);
  if (avgDiscEl)
    avgDiscEl.textContent =
      k.avg_discount != null
        ? "−" + Math.abs(Number(k.avg_discount)).toFixed(0) + "%"
        : "—";
  if (velocityEl)
    velocityEl.textContent = Number(k.avg_velocity)
      ? Number(k.avg_velocity).toFixed(1)
      : "—";

  // Update filter chips
  const fcAll = document.getElementById("fc-all");
  const fcCritical = document.getElementById("fc-critical");
  const fcHigh = document.getElementById("fc-high");
  const fcMedium = document.getElementById("fc-medium");
  if (fcAll) fcAll.textContent = "All (" + (Number(k.total_flagged) || 0) + ")";
  if (fcCritical)
    fcCritical.textContent =
      "Critical (" + (Number(k.critical_count) || 0) + ")";
  if (fcHigh) fcHigh.textContent = "High (" + (Number(k.high_count) || 0) + ")";
  if (fcMedium)
    fcMedium.textContent = "Medium (" + (Number(k.medium_count) || 0) + ")";
}

function renderClearanceTable(data) {
  const tbody = document.querySelector("#clearanceTable tbody");
  const footer = document.getElementById("clearanceTableFooter");
  if (!tbody) return;

  const rows = Array.isArray(data) ? data : [];

  if (rows.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="12" style="text-align:center;color:#B8A99A;padding:28px 20px;font-family:Inter;font-size:14px;">No variants flagged for clearance.</td></tr>';
    if (footer)
      footer.querySelector(".table-info").textContent = "No flagged variants";
    return;
  }

  tbody.innerHTML = rows
    .map((r) => {
      const priorityLower = (r.priority || "medium").toLowerCase();
      const rowClass = "row-" + priorityLower;
      const days = Number(r.days_listed) || 0;
      const stock = Number(r.stock ?? r.current_stock) || 0;
      const vel = Number(r.weekly_velocity ?? r.current_velocity) || 0;
      const discVal = r.recommended_discount_pct ?? r.suggested_markdown;
      const catName = r.category || r.category_name || "—";
      const daysBadgeCls = days > 75 ? "high" : days > 50 ? "medium" : "low";
      const velClass = vel < 3 ? "velocity-low" : "velocity-med";
      const discPct =
        discVal != null
          ? "−" + Math.abs(Number(discVal)).toFixed(0) + "%"
          : "—";
      const flagId = r.flag_id || r.clearance_id || r.id;

      return `
      <tr class="${rowClass}" id="cl-row-${flagId}">
        <td><input type="checkbox" class="cl-row-check" data-id="${flagId}"/></td>
        <td>
          <div class="product-cell">
            <div class="product-cell-name">${escHtml(r.product_name || "—")}</div>
            <div class="product-cell-variant">${escHtml(r.size || "")} · ${escHtml(r.color || "")}</div>
          </div>
        </td>
        <td>${escHtml(catName)}</td>
        <td><span class="days-badge ${daysBadgeCls}">${days} days</span></td>
        <td>${stock} units</td>
        <td><span class="${velClass}">${vel.toFixed(1)}</span></td>
        <td>${fmtRM(r.current_price)}</td>
        <td><span class="discount-rec">${discPct}</span></td>
        <td class="clearance-price">${fmtRM(r.clearance_price)}</td>
        <td><span class="rule-tag">${escHtml(r.trigger_rule || "—")}</span></td>
        <td><span class="priority-badge ${priorityLower}">${escHtml(r.priority || "Medium")}</span></td>
        <td><button class="action-btn" onclick="applyClearanceDiscount(${flagId})">Apply</button></td>
      </tr>`;
    })
    .join("");

  if (footer)
    footer.querySelector(".table-info").textContent =
      "Showing " +
      rows.length +
      " flagged variant" +
      (rows.length !== 1 ? "s" : "");
}

async function applyClearanceDiscount(flagId) {
  const data = await apiFetch("/api/clearance/apply/" + flagId, {
    method: "POST",
  });
  if (data && data.success) {
    showToast("✓ Clearance price applied for item #" + flagId);
    loadClearance();
  } else {
    showToast("⚠ Failed to apply clearance discount. Please try again.");
  }
}
window.applyClearanceDiscount = applyClearanceDiscount;

async function applyAllClearanceDiscounts() {
  const data = await apiFetch("/api/clearance/apply-all", { method: "POST" });
  if (data && data.success) {
    showToast("✓ All clearance discounts applied successfully.");
    loadClearance();
  } else {
    showToast("⚠ Failed to apply all discounts. Please try again.");
  }
}
window.applyAllClearanceDiscounts = applyAllClearanceDiscounts;

// POST-supporting apiFetch override
async function apiFetch(endpoint, opts) {
  try {
    const options = opts || {};
    const fetchOpts = {
      method: options.method || "GET",
      headers: {
        "Content-Type": "application/json",
        ...(options.headers || {}),
      },
    };
    if (options.body) fetchOpts.body = JSON.stringify(options.body);
    const r = await fetch(API_BASE + endpoint, fetchOpts);
    if (!r.ok) return null;
    return await r.json();
  } catch (e) {
    console.error("apiFetch error:", endpoint, e);
    return null;
  }
}

// CSV export
function exportClearanceCSV() {
  const table = document.getElementById("clearanceTable");
  if (!table) return;
  const rows = [...table.querySelectorAll("tr")];
  const csv = rows
    .map((row) =>
      [...row.querySelectorAll("th,td")]
        .map((cell) => '"' + cell.textContent.trim().replace(/"/g, '""') + '"')
        .join(","),
    )
    .join("\n");

  const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download =
    "wearwise-clearance-" + new Date().toISOString().slice(0, 10) + ".csv";
  a.click();
  URL.revokeObjectURL(url);
}
window.exportClearanceCSV = exportClearanceCSV;

// ════════════════════════════════════════════
// 11. ORDER SIMULATOR MODAL
// ════════════════════════════════════════════
let selectedSize = "M";
let selectedColor = "Sand";
let selectedColorAbbr = "SND";

function updateOrderPreview() {
  const sel = document.getElementById("orderProductSelect");
  if (!sel) return;
  const opt = sel.selectedOptions[0];
  const abbr = opt ? opt.dataset.abbr || "WW" : "WW";
  const price = opt ? Number(opt.dataset.price) || 0 : 0;
  const qty = Number(document.getElementById("orderQuantity")?.value) || 1;

  const skuEl = document.getElementById("orderSkuPreview");
  const totalEl = document.getElementById("orderTotalPreview");
  const stockEl = document.getElementById("orderStockPreview");

  if (skuEl)
    skuEl.textContent =
      "WW-" + abbr + "-" + selectedSize + "-" + selectedColorAbbr;
  if (totalEl) totalEl.textContent = fmtRM(price * qty);
  if (stockEl) stockEl.textContent = "● Checking stock…";
}

async function submitOrder() {
  const sel = document.getElementById("orderProductSelect");
  const nameEl = document.getElementById("orderCustomerName");
  const qtyEl = document.getElementById("orderQuantity");
  const submitEl = document.getElementById("btnSubmitOrder");

  if (!sel || !nameEl || !qtyEl) return;
  const productId = sel.value;
  const name = nameEl.value.trim() || "Anonymous";
  const qty = Number(qtyEl.value) || 1;

  if (submitEl) {
    submitEl.disabled = true;
    submitEl.textContent = "Placing order…";
  }

  const data = await apiFetch("/api/orders", {
    method: "POST",
    body: {
      customer_name: name,
      product_id: productId,
      size: selectedSize,
      color: selectedColor,
      quantity: qty,
    },
  });

  if (submitEl) {
    submitEl.disabled = false;
    submitEl.innerHTML = "Place Order &amp; Update Live Charts &rarr;";
  }

  if (data && data.success) {
    showToast("✓ Order " + (data.order_ref || "") + " placed successfully!");
    closeOrderModal();
    if (currentView === "dashboard") loadDashboard();
  } else {
    const msg =
      data && data.message ? data.message : "Unknown error. Please try again.";
    showToast("⚠ Order failed: " + msg);
  }
}

function openOrderModal() {
  const modal = document.getElementById("orderModal");
  if (modal) modal.classList.add("open");
  updateOrderPreview();
}
function closeOrderModal() {
  const modal = document.getElementById("orderModal");
  if (modal) modal.classList.remove("open");
}

// ════════════════════════════════════════════
// 12. Real-time Event Listener (Zero background timers, zero auto-polling)
// Updates the admin dashboard instantly ONLY when a customer places an order!
// ════════════════════════════════════════════
window.addEventListener("storage", (e) => {
  if (e.key === "wearwise_order_event") {
    if (currentView === "dashboard") {
      loadDashboard();
      showToast("✓ Real customer order placed! Live database updated.");
    }
  }
});

// ════════════════════════════════════════════
// 12. PRODUCTS MANAGER (CRUD)
// ════════════════════════════════════════════
let allProducts = [];
let pendingDeleteId = null;
let skuModalData = []; // flat array of SKU objects currently shown in SKU modal

// ── Load & render products table ──────────────────────────
async function loadProducts() {
  const data = await apiFetch("/api/products");
  allProducts = Array.isArray(data) ? data : [];
  renderProductsTable(allProducts);
}
window.loadProducts = loadProducts;

function renderProductsTable(products) {
  const tbody = document.getElementById("productsTableBody");
  const countEl = document.getElementById("pmCount");
  if (!tbody) return;

  if (countEl)
    countEl.textContent =
      products.length + " product" + (products.length !== 1 ? "s" : "");

  if (products.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="6" class="pm-loading">No products found.</td></tr>';
    return;
  }

  tbody.innerHTML = products
    .map((p) => {
      const skuCount =
        (p.available_sizes || []).length * (p.available_colors || []).length ||
        36;
      const stock = Number(p.total_stock) || 0;
      const stockClass =
        stock === 0
          ? "pm-stock-zero"
          : stock < 50
            ? "pm-stock-low"
            : "pm-stock-ok";
      return `
      <tr id="pm-row-${p.id}">
        <td><strong style="font-family:Inter;color:#2C2416">${escHtml(p.name)}</strong></td>
        <td>${escHtml(p.category_name || "—")}</td>
        <td>${fmtRM(p.base_price)}</td>
        <td style="text-align:center">${skuCount}</td>
        <td><span class="pm-stock-badge ${stockClass}">${stock.toLocaleString()} units</span></td>
        <td>
          <div class="pm-actions">
            <button class="pm-btn pm-btn-edit" title="Edit product" onclick="openProductModal(${p.id})">✏ Edit</button>
            <button class="pm-btn pm-btn-sku"  title="Manage SKUs"  onclick="openSkuModal(${p.id})">📦 SKUs</button>
            <button class="pm-btn pm-btn-del"  title="Delete product" onclick="confirmDeleteProduct(${p.id}, '${escHtml(p.name).replace(/'/g, "\\'")}')">🗑</button>
          </div>
        </td>
      </tr>`;
    })
    .join("");
}

function filterProducts(query) {
  const q = query.toLowerCase();
  const filtered = q
    ? allProducts.filter(
        (p) =>
          (p.name || "").toLowerCase().includes(q) ||
          (p.category_name || "").toLowerCase().includes(q),
      )
    : allProducts;
  renderProductsTable(filtered);
}
window.filterProducts = filterProducts;

// ── Add / Edit Product Modal ───────────────────────────────
async function openProductModal(productId) {
  const modal = document.getElementById("productModal");
  const title = document.getElementById("productModalTitle");
  const subtitle = document.getElementById("productModalSubtitle");
  const idInput = document.getElementById("editProductId");
  const nameEl = document.getElementById("pmProductName");
  const priceEl = document.getElementById("pmBasePrice");
  const descEl = document.getElementById("pmDescription");
  const catSel = document.getElementById("pmCategorySelect");
  const note = document.querySelector(".pm-modal-note");
  const imgFile = document.getElementById("pmImageFile");
  const imgUrlEl = document.getElementById("pmImageUrl");
  const imgPreview = document.getElementById("pmImagePreview");
  if (imgFile) imgFile.value = "";

  // Load categories into dropdown
  const cats = await apiFetch("/api/categories");
  if (Array.isArray(cats) && cats.length) {
    catSel.innerHTML = cats
      .map(
        (c) =>
          `<option value="${c.id || c.category_id}">${escHtml(c.name || c.category_name)}</option>`,
      )
      .join("");
  }

  if (productId) {
    if (imgUrlEl) imgUrlEl.value = p.image_url || "";
    if (imgPreview) {
      imgPreview.src = p.image_url || "";
      imgPreview.style.display = p.image_url ? "block" : "none";
    }
    // Edit mode — fetch product details
    title.textContent = "Edit Product";
    subtitle.textContent = "Update Details";
    if (note) note.style.display = "none";
    const p = await apiFetch("/api/products/" + productId);
    if (!p) {
      showToast("Could not load product details.");
      return;
    }
    idInput.value = productId;
    nameEl.value = p.name || "";
    priceEl.value = p.base_price || "";
    descEl.value = p.description || "";
    // Set category dropdown
    if (p.category_name) {
      [...catSel.options].forEach((o) => {
        if (o.text === p.category_name) o.selected = true;
      });
    }
  } else {
    if (imgUrlEl) imgUrlEl.value = "";
    if (imgPreview) {
      imgPreview.src = "";
      imgPreview.style.display = "none";
    }
    // Add mode
    title.textContent = "Add New Product";
    subtitle.textContent = "Products";
    if (note) note.style.display = "";
    idInput.value = "";
    nameEl.value = "";
    priceEl.value = "";
    descEl.value = "";
  }

  modal.classList.add("open");
  nameEl.focus();
}
window.openProductModal = openProductModal;

function closeProductModal() {
  document.getElementById("productModal")?.classList.remove("open");
}

async function saveProduct() {
  const id = document.getElementById("editProductId")?.value;
  const name = document.getElementById("pmProductName")?.value.trim();
  const catId = document.getElementById("pmCategorySelect")?.value;
  const price = parseFloat(document.getElementById("pmBasePrice")?.value);
  const desc = document.getElementById("pmDescription")?.value.trim();
  const imgFile = document.getElementById("pmImageFile");
  let imageUrl = document.getElementById("pmImageUrl")?.value || "";
  const saveBtn = document.getElementById("btnSaveProduct");

  if (!name) {
    showToast("⚠️ Product name is required.");
    return;
  }
  if (!catId) {
    showToast("⚠️ Please select a category.");
    return;
  }
  if (!price || price <= 0) {
    showToast("⚠️ Please enter a valid price.");
    return;
  }

  if (saveBtn) {
    saveBtn.disabled = true;
    saveBtn.textContent = "Saving…";
  }

  // Upload image if a new file was selected
  if (imgFile && imgFile.files && imgFile.files.length > 0) {
    const fd = new FormData();
    fd.append("image", imgFile.files[0]);
    try {
      const upRes = await fetch(API_BASE + "/api/upload", {
        method: "POST",
        body: fd,
      });
      const upData = await upRes.json();
      if (upData && upData.success) imageUrl = upData.image_url;
    } catch (err) {
      console.error("Image upload failed:", err);
    }
  }

  const isEdit = !!id;
  const endpoint = isEdit ? "/api/products/" + id : "/api/products";
  const method = isEdit ? "PUT" : "POST";

  const result = await apiFetch(endpoint, {
    method,
    body: {
      name,
      category_id: parseInt(catId),
      base_price: price,
      description: desc,
      image_url: imageUrl,
    },
  });

  if (saveBtn) {
    saveBtn.disabled = false;
    saveBtn.textContent = "Save Product";
  }

  if (result && result.success) {
    showToast(
      isEdit
        ? "✓ Product updated & Price Pulse synced."
        : "✓ Product created with 36 SKU variants (all stock = 0).",
    );
    closeProductModal();
    loadProducts();
    loadPricePulse(isEdit ? id : currentPricePulseProduct);
  } else {
    showToast("⚠️ " + (result?.error || "Failed to save product."));
  }
}
window.saveProduct = saveProduct;

// ── Delete Product ─────────────────────────────────────────
function confirmDeleteProduct(productId, productName) {
  pendingDeleteId = productId;
  const nameEl = document.getElementById("deleteConfirmName");
  if (nameEl) nameEl.textContent = '"' + productName + '"';
  document.getElementById("deleteConfirmModal")?.classList.add("open");
}
window.confirmDeleteProduct = confirmDeleteProduct;

function closeDeleteModal() {
  pendingDeleteId = null;
  document.getElementById("deleteConfirmModal")?.classList.remove("open");
}

async function executeDeleteProduct() {
  if (!pendingDeleteId) return;
  const btn = document.getElementById("btnConfirmDelete");
  if (btn) {
    btn.disabled = true;
    btn.textContent = "Deleting…";
  }

  const result = await apiFetch("/api/products/" + pendingDeleteId, {
    method: "DELETE",
  });

  if (btn) {
    btn.disabled = false;
    btn.textContent = "Yes, Delete";
  }

  if (result && result.success) {
    showToast("✓ Product deleted from database.");
    closeDeleteModal();
    loadProducts();
  } else {
    showToast("⚠️ " + (result?.error || "Delete failed. Please try again."));
  }
}

// ── SKU Manager Modal ──────────────────────────────────────
async function openSkuModal(productId) {
  const modal = document.getElementById("skuModal");
  const titleEl = document.getElementById("skuModalTitle");
  const head = document.getElementById("skuGridHead");
  const body = document.getElementById("skuGridBody");
  if (!modal) return;

  if (titleEl) titleEl.textContent = "Loading…";
  if (body)
    body.innerHTML =
      '<tr><td colspan="7" class="pm-loading">Fetching SKU data…</td></tr>';
  modal.classList.add("open");

  const p = await apiFetch("/api/products/" + productId);
  if (!p || !Array.isArray(p.skus)) {
    if (body)
      body.innerHTML =
        '<tr><td colspan="7" class="pm-loading">Could not load SKU data.</td></tr>';
    return;
  }

  if (titleEl) titleEl.textContent = p.name + " — SKU Variants";
  skuModalData = p.skus; // store for save

  const sizes = ["XS", "S", "M", "L", "XL", "XXL"];
  const colors = ["Sand", "Camel", "Black", "Olive", "Steel Blue", "Ivory"];

  // Build lookup: size+color => sku
  const skuMap = {};
  p.skus.forEach((s) => {
    skuMap[s.size + "|" + s.color] = s;
  });

  // Header row
  head.innerHTML =
    "<tr>" +
    '<th style="min-width:70px">Size</th>' +
    colors
      .map(
        (c) =>
          `<th style="min-width:140px;text-align:center">${escHtml(c)}</th>`,
      )
      .join("") +
    "</tr>";

  // Body rows
  body.innerHTML = sizes
    .map((size) => {
      const cells = colors
        .map((color) => {
          const sku = skuMap[size + "|" + color];
          if (!sku)
            return '<td style="background:#fafafa;text-align:center;color:#ccc">—</td>';
          return `
        <td class="sku-cell" data-sku-id="${sku.sku_id}">
          <div class="sku-cell-inner">
            <div class="sku-field-wrap">
              <span class="sku-field-label">📦</span>
              <input type="number" class="sku-input" data-field="stock" data-sku-id="${sku.sku_id}"
                value="${sku.stock_quantity}" min="0" step="1" placeholder="Stock" />
            </div>
            <div class="sku-field-wrap">
              <span class="sku-field-label">💰</span>
              <input type="number" class="sku-input" data-field="price" data-sku-id="${sku.sku_id}"
                value="${Number(sku.current_price).toFixed(2)}" min="0.01" step="0.01" placeholder="Price" />
            </div>
          </div>
        </td>`;
        })
        .join("");
      return `<tr><th class="sku-size-header">${escHtml(size)}</th>${cells}</tr>`;
    })
    .join("");
}
window.openSkuModal = openSkuModal;

function closeSkuModal() {
  document.getElementById("skuModal")?.classList.remove("open");
  skuModalData = [];
}

async function saveSkuChanges() {
  const inputs = document.querySelectorAll("#skuGridBody .sku-input");
  const btn = document.getElementById("btnSaveSku");

  // Group changes by sku_id
  const changes = {};
  inputs.forEach((inp) => {
    const skuId = inp.dataset.skuId;
    const field = inp.dataset.field;
    if (!changes[skuId]) changes[skuId] = {};
    changes[skuId][field] = inp.value;
  });

  if (Object.keys(changes).length === 0) {
    showToast("No changes to save.");
    return;
  }

  if (btn) {
    btn.disabled = true;
    btn.textContent = "Saving…";
  }

  let saved = 0,
    failed = 0;
  for (const [skuId, vals] of Object.entries(changes)) {
    const body = {};
    if (vals.stock !== undefined) body.stock_quantity = parseInt(vals.stock);
    if (vals.price !== undefined) body.current_price = parseFloat(vals.price);
    const result = await apiFetch("/api/skus/" + skuId, {
      method: "PUT",
      body,
    });
    if (result && result.success) saved++;
    else failed++;
  }

  if (btn) {
    btn.disabled = false;
    btn.textContent = "Save All Changes";
  }

  if (failed === 0) {
    showToast(
      `✓ All ${saved} SKU variant${saved !== 1 ? "s" : ""} saved successfully.`,
    );
    closeSkuModal();
    loadProducts(); // refresh table stock totals
  } else {
    showToast(
      `⚠️ ${saved} saved, ${failed} failed. Please check and try again.`,
    );
  }
}

// ════════════════════════════════════════════
// 12b. ORDERS MANAGEMENT
// ════════════════════════════════════════════
async function loadOrders() {
  const statusFilter =
    document.getElementById("orders-status-filter")?.value || "all";
  const tbody = document.getElementById("ordersTableBody");
  if (!tbody) return;

  const orders = await apiFetch(
    "/api/orders?status=" + encodeURIComponent(statusFilter),
  );
  if (!Array.isArray(orders) || orders.length === 0) {
    tbody.innerHTML =
      '<tr><td colspan="6" class="pm-loading">No orders found.</td></tr>';
    return;
  }

  const statuses = ["Pending", "Confirmed", "Out for Delivery", "Delivered"];
  tbody.innerHTML = orders
    .map((o) => {
      const itemsHtml = (o.items || [])
        .map(
          (i) =>
            `<div>${escHtml(i.product_name)} (${escHtml(i.size)}, ${escHtml(i.color)}) × ${i.quantity}</div>`,
        )
        .join("");
      const currentStatus = statuses.includes(o.order_status)
        ? o.order_status
        : "Pending";
      const optionsHtml = statuses
        .map(
          (s) =>
            `<option value="${s}" ${s === currentStatus ? "selected" : ""}>${s}</option>`,
        )
        .join("");

      return `
      <tr>
        <td><strong>${escHtml(o.order_ref || "")}</strong></td>
        <td>
          <div><strong>${escHtml(o.customer_name || "Guest")}</strong></div>
          <div style="font-size:12px;color:#8A7E72">${escHtml(o.customer_email || "—")}</div>
          <div style="font-size:12px;color:#8A7E72">${escHtml(o.shipping_address || "—")}</div>
        </td>
        <td>${itemsHtml || "—"}</td>
        <td><strong>${fmtRM(o.total_amount)}</strong></td>
        <td>${escHtml(o.order_date || "—")}</td>
        <td>
          <select class="select-control" onchange="updateOrderStatus(${o.order_id}, this.value)">
            ${optionsHtml}
          </select>
        </td>
      </tr>`;
    })
    .join("");
}
window.loadOrders = loadOrders;

async function updateOrderStatus(orderId, newStatus) {
  const res = await apiFetch("/api/orders/" + orderId + "/status", {
    method: "PUT",
    body: { status: newStatus },
  });
  if (res && res.success) {
    showToast("✓ Order status updated to " + newStatus);
  } else {
    showToast("⚠ Could not update order status.");
    loadOrders();
  }
}
window.updateOrderStatus = updateOrderStatus;

// ════════════════════════════════════════════
// 13. initUIEvents — wire up all event listeners
// ════════════════════════════════════════════
function initUIEvents() {
  // Sales range chips
  document
    .getElementById("chip-7d")
    ?.addEventListener("click", () => renderSalesChart("7d"));
  document
    .getElementById("chip-30d")
    ?.addEventListener("click", () => renderSalesChart("30d"));
  document
    .getElementById("chip-90d")
    ?.addEventListener("click", () => renderSalesChart("90d"));

  // Order modal open/close
  document
    .getElementById("btnOpenOrderModal")
    ?.addEventListener("click", openOrderModal);
  document
    .getElementById("btnCloseOrderModal")
    ?.addEventListener("click", closeOrderModal);
  document
    .getElementById("btnCancelOrder")
    ?.addEventListener("click", closeOrderModal);
  document.getElementById("orderModal")?.addEventListener("click", (e) => {
    if (e.target === e.currentTarget) closeOrderModal();
  });

  // Order modal: quantity
  document.getElementById("btnQtyMinus")?.addEventListener("click", () => {
    const el = document.getElementById("orderQuantity");
    if (el && Number(el.value) > 1) {
      el.value = Number(el.value) - 1;
      updateOrderPreview();
    }
  });
  document.getElementById("btnQtyPlus")?.addEventListener("click", () => {
    const el = document.getElementById("orderQuantity");
    if (el) {
      el.value = Number(el.value) + 1;
      updateOrderPreview();
    }
  });
  document
    .getElementById("orderQuantity")
    ?.addEventListener("input", updateOrderPreview);
  document
    .getElementById("orderProductSelect")
    ?.addEventListener("change", updateOrderPreview);

  // Size pills
  document.getElementById("orderSizeGrid")?.addEventListener("click", (e) => {
    const btn = e.target.closest(".size-pill");
    if (!btn) return;
    document
      .querySelectorAll("#orderSizeGrid .size-pill")
      .forEach((b) => b.classList.remove("selected"));
    btn.classList.add("selected");
    selectedSize = btn.dataset.size || "M";
    updateOrderPreview();
  });

  // Color pills
  document.getElementById("orderColorGrid")?.addEventListener("click", (e) => {
    const btn = e.target.closest(".color-pill");
    if (!btn) return;
    document
      .querySelectorAll("#orderColorGrid .color-pill")
      .forEach((b) => b.classList.remove("selected"));
    btn.classList.add("selected");
    selectedColor = btn.dataset.color || "Sand";
    selectedColorAbbr = btn.dataset.abbr || "SND";
    updateOrderPreview();
  });

  // Submit order
  document
    .getElementById("btnSubmitOrder")
    ?.addEventListener("click", submitOrder);

  // Manual Live DB Reload button
  const simToggle = document.getElementById("btnToggleSimulate");
  const simText = document.getElementById("simStatusText");
  const simPulse = document.getElementById("simPulse");
  if (simText) simText.textContent = "Live DB";
  if (simPulse) simPulse.style.background = GREEN;

  simToggle?.addEventListener("click", () => {
    loadDashboard();
    showToast("✓ Live database reloaded from SQLite");
  });

  // Price Pulse product selector
  const ppSelect = document.getElementById("pp-product-select");
  if (ppSelect) {
    // Populate options dynamically from API
    apiFetch("/api/products").then((prods) => {
      if (!Array.isArray(prods)) return;
      ppSelect.innerHTML = prods
        .map(
          (p, i) =>
            `<option value="${p.id}" ${i === 0 ? "selected" : ""}>${escHtml(p.name)}</option>`,
        )
        .join("");
      currentPricePulseProduct = String(prods[0]?.id || "1");
    });
    ppSelect.addEventListener("change", () => {
      currentPricePulseProduct = ppSelect.value;
      loadPricePulse(currentPricePulseProduct);
    });
  }

  document.getElementById("pp-range-select")?.addEventListener("change", () => {
    loadPricePulse(currentPricePulseProduct);
  });

  // PP display mode chips
  document.getElementById("pp-chip-both")?.addEventListener("click", (e) => {
    document
      .querySelectorAll("#pp-chip-both,#pp-chip-price,#pp-chip-sales")
      .forEach((c) => c.classList.remove("active"));
    e.target.classList.add("active");
    const ch = chartInstances["pricePulseChart"];
    if (ch) {
      ch.data.datasets[0].hidden = false;
      ch.data.datasets[1].hidden = false;
      ch.update();
    }
  });
  document.getElementById("pp-chip-price")?.addEventListener("click", (e) => {
    document
      .querySelectorAll("#pp-chip-both,#pp-chip-price,#pp-chip-sales")
      .forEach((c) => c.classList.remove("active"));
    e.target.classList.add("active");
    const ch = chartInstances["pricePulseChart"];
    if (ch) {
      ch.data.datasets[0].hidden = false;
      ch.data.datasets[1].hidden = true;
      ch.update();
    }
  });
  document.getElementById("pp-chip-sales")?.addEventListener("click", (e) => {
    document
      .querySelectorAll("#pp-chip-both,#pp-chip-price,#pp-chip-sales")
      .forEach((c) => c.classList.remove("active"));
    e.target.classList.add("active");
    const ch = chartInstances["pricePulseChart"];
    if (ch) {
      ch.data.datasets[0].hidden = true;
      ch.data.datasets[1].hidden = false;
      ch.update();
    }
  });

  // PP export
  document.getElementById("pp-export-btn")?.addEventListener("click", () => {
    const table = document.getElementById("priceHistoryTable");
    if (!table) return;
    const rows = [...table.querySelectorAll("tr")];
    const csv = rows
      .map((r) =>
        [...r.querySelectorAll("th,td")]
          .map((c) => '"' + c.textContent.trim().replace(/"/g, '""') + '"')
          .join(","),
      )
      .join("\n");
    const blob = new Blob([csv], { type: "text/csv;charset=utf-8;" });
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = "price-history.csv";
    a.click();
    URL.revokeObjectURL(url);
  });

  // Heatmap product & metric selectors
  const hmProductSelect = document.getElementById("hm-product-select");
  const hmMetricSelect = document.getElementById("hm-metric-select");
  if (hmProductSelect) {
    apiFetch("/api/products").then((prods) => {
      if (!Array.isArray(prods)) return;
      hmProductSelect.innerHTML = prods
        .map(
          (p, i) =>
            `<option value="${p.id}" ${i === 0 ? "selected" : ""}>${escHtml(p.name)}</option>`,
        )
        .join("");
      currentHeatmapProduct = String(prods[0]?.id || "1");
    });
    hmProductSelect.addEventListener("change", () => {
      currentHeatmapProduct = hmProductSelect.value;
      loadHeatmap(currentHeatmapProduct, currentHeatmapMetric);
    });
  }
  if (hmMetricSelect) {
    hmMetricSelect.addEventListener("change", () => {
      const val = hmMetricSelect.value.toLowerCase();
      currentHeatmapMetric = val.includes("stock")
        ? "stock_remaining"
        : "units_sold";
      loadHeatmap(currentHeatmapProduct, currentHeatmapMetric);
    });
  }

  // Clearance: apply all & export
  document
    .getElementById("cl-apply-btn")
    ?.addEventListener("click", applyAllClearanceDiscounts);
  document
    .getElementById("cl-export-btn")
    ?.addEventListener("click", exportClearanceCSV);

  // Clearance select-all checkbox
  document.getElementById("cl-select-all")?.addEventListener("change", (e) => {
    document.querySelectorAll(".cl-row-check").forEach((c) => {
      c.checked = e.target.checked;
    });
  });

  document
    .getElementById("cl-rule-select")
    ?.addEventListener("change", () => loadClearance());
  document
    .getElementById("cl-cat-select")
    ?.addEventListener("change", () => loadClearance());

  const priorityMap = {
    "fc-all": "all",
    "fc-critical": "Critical",
    "fc-high": "High",
    "fc-medium": "Medium",
  };
  Object.entries(priorityMap).forEach(([id, prio]) => {
    document.getElementById(id)?.addEventListener("click", (e) => {
      document
        .querySelectorAll("#clearanceFilterBar .filter-chip")
        .forEach((c) => c.classList.remove("active"));
      e.currentTarget.classList.add("active");
      currentClearancePriority = prio;
      loadClearance();
    });
  });

  // Notify bell (UI-only)
  document.getElementById("notifyBtn")?.addEventListener("click", () => {
    showToast("No new notifications.");
  });

  // ── Product Manager Modals ──────────────────────────────
  // Product add/edit modal
  document
    .getElementById("btnCloseProductModal")
    ?.addEventListener("click", closeProductModal);
  document
    .getElementById("btnCancelProduct")
    ?.addEventListener("click", closeProductModal);
  document
    .getElementById("btnSaveProduct")
    ?.addEventListener("click", saveProduct);
  document.getElementById("productModal")?.addEventListener("click", (e) => {
    if (e.target === e.currentTarget) closeProductModal();
  });
  document.getElementById("pmImageFile")?.addEventListener("change", (e) => {
    const file = e.target.files[0];
    const preview = document.getElementById("pmImagePreview");
    if (file && preview) {
      preview.src = URL.createObjectURL(file);
      preview.style.display = "block";
    }
  });

  // SKU manager modal
  document
    .getElementById("btnCloseSkuModal")
    ?.addEventListener("click", closeSkuModal);
  document
    .getElementById("btnCancelSku")
    ?.addEventListener("click", closeSkuModal);
  document
    .getElementById("btnSaveSku")
    ?.addEventListener("click", saveSkuChanges);
  document.getElementById("skuModal")?.addEventListener("click", (e) => {
    if (e.target === e.currentTarget) closeSkuModal();
  });

  // Delete confirm modal
  document
    .getElementById("btnCancelDelete")
    ?.addEventListener("click", closeDeleteModal);
  document
    .getElementById("btnConfirmDelete")
    ?.addEventListener("click", executeDeleteProduct);
  document
    .getElementById("deleteConfirmModal")
    ?.addEventListener("click", (e) => {
      if (e.target === e.currentTarget) closeDeleteModal();
    });
}

// ════════════════════════════════════════════
// Utility
// ════════════════════════════════════════════
function escHtml(str) {
  return String(str)
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;");
}

// ════════════════════════════════════════════
// 14. DOMContentLoaded — bootstrap
// ════════════════════════════════════════════
document.addEventListener("DOMContentLoaded", () => {
  updateDate();
  initUIEvents();
  loadDashboard();
});
