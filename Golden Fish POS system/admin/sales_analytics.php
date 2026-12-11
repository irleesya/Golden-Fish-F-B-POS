<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
$user = require_role($pdo, 'admin');

$period = $_GET['period'] ?? 'year';
if (!is_string($period) || !in_array($period, ['today', 'week', 'month', 'year', 'custom'], true)) {
    $period = 'month';
}

$databaseTodayValue = $pdo->query('SELECT CURRENT_DATE()')->fetchColumn();
if (!is_string($databaseTodayValue)) {
    throw new RuntimeException('The database date could not be determined.');
}

$today = DateTimeImmutable::createFromFormat(
    '!Y-m-d',
    $databaseTodayValue,
    new DateTimeZone('Asia/Kuala_Lumpur')
);
if ($today === false) {
    throw new RuntimeException('The database returned an invalid date.');
}

$customError = null;
$customFrom = '';
$customTo = '';
$parseDate = static function ($value) use ($today): ?DateTimeImmutable {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $today->getTimezone());
    return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
};
if ($period === 'custom') {
    $from = $parseDate($_GET['from'] ?? null);
    $to = $parseDate($_GET['to'] ?? null);
    if ($from === null || $to === null) {
        $customError = 'Choose both a start date and an end date.';
    } elseif ($from > $today || $to > $today) {
        $customError = 'Future dates are not allowed. Choose today or an earlier date.';
    } elseif ($from > $to) {
        $customError = 'The start date cannot be after the end date.';
    } elseif ($from->modify('+5 years') < $to) {
        $customError = 'The date range cannot be longer than 5 years.';
    }
    if ($customError !== null) {
        // Fall back to the current month so the page still renders.
        $period = 'month';
    } else {
        $customFrom = $from->format('Y-m-d');
        $customTo = $to->format('Y-m-d');
    }
}

if ($period === 'custom') {
    $periodStart = $from;
    $periodLabel = $from->format('d M Y') . ' - ' . $to->format('d M Y');
} elseif ($period === 'today') {
    $periodStart = $today;
    $periodLabel = $today->format('d M Y');
} elseif ($period === 'week') {
    $periodStart = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
    $periodLabel = $periodStart->format('d M') . ' - ' . $today->format('d M Y');
} elseif ($period === 'year') {
    $periodStart = $today->setDate((int) $today->format('Y'), 1, 1);
    $periodLabel = $today->format('Y');
} else {
    $periodStart = $today->modify('first day of this month');
    $periodLabel = $today->format('F Y');
}
$rangeLastDay = $period === 'custom' ? $to : $today;
$periodEnd = $rangeLastDay->modify('+1 day');
$startDate = $periodStart->format('Y-m-d');
$endDate = $periodEnd->format('Y-m-d');

$summaryStatement = $pdo->prepare(
    "SELECT COUNT(*) AS order_count,
            COALESCE(SUM(total_amount), 0) AS revenue,
            COALESCE(AVG(total_amount), 0) AS average_order_value
     FROM orders
     WHERE order_status = 'Paid'
       AND order_date >= :start_date
       AND order_date < :end_date"
);
$summaryStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
$summary = $summaryStatement->fetch();

$monthlyChart = $period === 'year'
    || ($period === 'custom' && $periodStart->diff($rangeLastDay)->days > 120);
$trendFormat = $monthlyChart ? '%Y-%m' : '%Y-%m-%d';
$trendStatement = $pdo->prepare(
    "SELECT DATE_FORMAT(order_date, :date_format) AS report_period,
            COALESCE(SUM(total_amount), 0) AS revenue
     FROM orders
     WHERE order_status = 'Paid'
       AND order_date >= :start_date
       AND order_date < :end_date
     GROUP BY report_period
     ORDER BY report_period"
);
$trendStatement->execute([
    'date_format' => $trendFormat,
    'start_date' => $startDate,
    'end_date' => $endDate,
]);
$trendByPeriod = [];
foreach ($trendStatement->fetchAll() as $trendRow) {
    $trendByPeriod[$trendRow['report_period']] = (float) $trendRow['revenue'];
}

$chartPoints = [];
$cursor = $periodStart;
if ($monthlyChart) {
    $cursor = $cursor->modify('first day of this month');
}
$lastChartDate = $monthlyChart ? $rangeLastDay->modify('first day of this month') : $rangeLastDay;
while ($cursor <= $lastChartDate) {
    $key = $monthlyChart ? $cursor->format('Y-m') : $cursor->format('Y-m-d');
    $chartPoints[] = [
        'key' => $key,
        'label' => $monthlyChart ? $cursor->format('M y') : $cursor->format('d M'),
        'revenue' => $trendByPeriod[$key] ?? 0.0,
    ];
    $cursor = $monthlyChart ? $cursor->modify('first day of next month') : $cursor->modify('+1 day');
}

$topProductStatement = $pdo->prepare(
    "SELECT p.product_name, SUM(oi.quantity) AS units_sold,
            SUM(oi.line_total) AS product_revenue
     FROM orders o
     JOIN order_items oi ON oi.order_id = o.order_id AND oi.item_status = 'Active'
     JOIN products p ON p.product_id = oi.product_id
     WHERE o.order_status = 'Paid'
       AND o.order_date >= :start_date
       AND o.order_date < :end_date
     GROUP BY p.product_id, p.product_name
     ORDER BY units_sold DESC, product_revenue DESC, p.product_name
     LIMIT 1"
);
$topProductStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
$topProduct = $topProductStatement->fetch();

$employeeStatement = $pdo->prepare(
    "SELECT u.full_name, u.role, COUNT(o.order_id) AS order_count,
            COALESCE(SUM(o.total_amount), 0) AS revenue
     FROM orders o
     JOIN users u ON u.id = o.staff_user_id
     WHERE o.order_status = 'Paid'
       AND o.order_date >= :start_date
       AND o.order_date < :end_date
     GROUP BY u.id, u.full_name, u.role
     ORDER BY revenue DESC, order_count DESC, u.full_name"
);
$employeeStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
$employees = $employeeStatement->fetchAll();

$unassignedStatement = $pdo->prepare(
    "SELECT COUNT(*) FROM orders
     WHERE order_status = 'Paid' AND staff_user_id IS NULL
       AND order_date >= :start_date AND order_date < :end_date"
);
$unassignedStatement->execute(['start_date' => $startDate, 'end_date' => $endDate]);
$unassignedOrderCount = (int) $unassignedStatement->fetchColumn();

if (($_GET['export'] ?? '') === 'csv') {
    $safeCsvText = static function (string $value): string {
        return preg_match('/^[\s]*[=+\-@]/', $value) === 1 ? "'" . $value : $value;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="golden-fish-sales-' . ($period === 'custom' ? $customFrom . '_to_' . $customTo : $period) . '.csv"');
    $output = fopen('php://output', 'wb');
    if ($output === false) {
        throw new RuntimeException('The sales report export could not be opened.');
    }
    fputcsv($output, ['Type', 'Date / Employee', 'Orders', 'Units Sold', 'Revenue (RM)']);
    foreach ($chartPoints as $index => $point) {
        fputcsv($output, [
            'Sales trend',
            $point['key'],
            '', '', number_format($point['revenue'], 2, '.', ''),
        ]);
    }
    foreach ($employees as $employee) {
        fputcsv($output, [
            'Employee performance', $safeCsvText((string) $employee['full_name']),
            (int) $employee['order_count'], '', number_format((float) $employee['revenue'], 2, '.', ''),
        ]);
    }
    if ($unassignedOrderCount > 0) {
        fputcsv($output, ['Unassigned orders', 'Employee attribution unavailable', $unassignedOrderCount, '', '']);
    }
    fclose($output);
    exit;
}

$chartMaximum = max(1.0, ...array_column($chartPoints, 'revenue')) * 1.1;
$svgWidth = 680;
$svgHeight = 250;
$plotWidth = $svgWidth - 60;
$slotWidth = $plotWidth / max(1, count($chartPoints));
$chartSvg = '<svg viewBox="0 0 ' . $svgWidth . ' ' . ($svgHeight + 34) . '" width="100%" role="img" aria-label="Paid sales revenue trend for ' . escape($periodLabel) . '">';
foreach ([0, 0.33, 0.66, 1] as $ratio) {
    $y = $svgHeight - ($ratio * $svgHeight);
    $axisValue = number_format(($ratio * $chartMaximum), 0);
    $chartSvg .= '<line x1="58" x2="' . $svgWidth . '" y1="' . $y . '" y2="' . $y . '" stroke="var(--border-warm)"/>';
    $chartSvg .= '<text x="0" y="' . ($y + 4) . '" font-size="11" fill="var(--ink-muted)">RM ' . $axisValue . '</text>';
}
foreach ($chartPoints as $index => $point) {
    $barHeight = ($point['revenue'] / $chartMaximum) * $svgHeight;
    $x = 58 + ($index * $slotWidth) + 3;
    $barWidth = max(3, $slotWidth - 6);
    $chartSvg .= '<rect x="' . $x . '" y="' . ($svgHeight - $barHeight) . '" width="' . $barWidth . '" height="' . $barHeight . '" rx="4" fill="var(--brand-red)">';
    $chartSvg .= '<title>' . escape($point['label']) . ': RM ' . number_format($point['revenue'], 2) . '</title></rect>';
    if (count($chartPoints) <= 12 || $index % 5 === 0 || $index === count($chartPoints) - 1) {
        $chartSvg .= '<text x="' . ($x + ($barWidth / 2)) . '" y="' . ($svgHeight + 20) . '" font-size="11" text-anchor="middle" fill="var(--ink-muted)">' . escape($point['label']) . '</text>';
    }
}
$chartSvg .= '</svg>';

$pageTitle = 'Sales Analytics';
$activeModule = 'sales';
$periodOptions = ['today' => 'Today', 'week' => 'This Week', 'month' => 'This Month', 'year' => 'This Year'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=11'); ?>">
    <style>
        .period-link { text-decoration: none; }
        .report-controls { display: flex; flex-wrap: wrap; gap: 8px; }
        .report-empty { padding: 24px; text-align: center; color: var(--ink-muted); }
        .custom-range { display: flex; flex-wrap: wrap; align-items: end; gap: 12px; margin: 0 0 16px; }
        .custom-range label { display: flex; flex-direction: column; gap: 4px; font-size: 13px; font-weight: 600; }
        .custom-range input[type=date] { min-height: 40px; padding: 0 10px; border: 1px solid var(--border-warm); border-radius: 10px; font: inherit; background: #fff; }
        .range-error { color: #b42318; font-size: 13px; font-weight: 600; }
        .staff-note { margin: 0 0 16px; }
        #employee-performance .lr small { display: block; }
        @media print {
            .side, .report-controls { display: none !important; }
            .home-main { overflow: visible; padding: 0; }
            .home-app { display: block; height: auto; }
        }
    </style>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="home-app">
        <?php require __DIR__ . '/../includes/app_sidebar.php'; ?>
        <main class="home-main">
            <header class="home-header">
                <div>
                    <h1><?php echo escape($pageTitle); ?></h1>
                    <p class="note mb-0">Paid sales trends and employee performance</p>
                </div>
                <div class="report-controls">
                    <a class="btn alt sm" href="?period=<?php echo escape($period); ?><?php echo $period === 'custom' ? '&amp;from=' . escape($customFrom) . '&amp;to=' . escape($customTo) : ''; ?>&amp;export=csv">Export CSV</a>
                    <button class="btn sm" type="button" onclick="window.print()">Print / Save PDF</button>
                </div>
            </header>
            <div class="hd">
                <div class="cps" aria-label="Report period">
                    <?php foreach ($periodOptions as $periodKey => $periodName): ?>
                        <a class="cp period-link <?php echo $period === $periodKey ? 'on' : ''; ?>"
                           href="?period=<?php echo escape($periodKey); ?>" <?php echo $period === $periodKey ? 'aria-current="page"' : ''; ?>><?php echo escape($periodName); ?></a>
                    <?php endforeach; ?>
                </div>
                <span class="note"><?php echo escape($periodLabel); ?> · Paid orders only; pending and void orders are excluded.</span>
            </div>

            <form method="get" class="custom-range" id="custom-range-form" novalidate>
                <input type="hidden" name="period" value="custom">
                <label>From
                    <input type="date" name="from" id="range-from" value="<?php echo escape($customFrom); ?>" max="<?php echo escape($today->format('Y-m-d')); ?>" required>
                </label>
                <label>To
                    <input type="date" name="to" id="range-to" value="<?php echo escape($customTo); ?>" max="<?php echo escape($today->format('Y-m-d')); ?>" required>
                </label>
                <button class="btn sm" type="submit">Apply custom range</button>
                <span class="range-error" id="range-error" role="alert"><?php echo $customError !== null ? escape($customError) : ''; ?></span>
            </form>

            <div class="kp">
                <div class="k">Total Revenue<b><?php echo 'RM ' . number_format((float) $summary['revenue'], 2); ?></b></div>
                <div class="k">Paid Orders<b><?php echo number_format((int) $summary['order_count']); ?></b></div>
                <div class="k">Average Order Value<b><?php echo 'RM ' . number_format((float) $summary['average_order_value'], 2); ?></b></div>
                <div class="k">Top Selling Product
                    <b style="font-size:22px"><?php echo $topProduct === false ? 'No paid items' : escape((string) $topProduct['product_name']); ?></b>
                    <span class="note"><?php echo $topProduct === false ? 'No paid items in this period' : number_format((int) $topProduct['units_sold']) . ' units sold'; ?></span>
                </div>
            </div>

            <div class="an">
                <section class="card">
                    <div class="tl"><h2>Sales Performance Trend</h2><span class="note">Revenue from paid orders · RM</span></div>
                    <?php if ((int) $summary['order_count'] === 0): ?>
                        <p class="note">No paid sales were recorded during this period.</p>
                    <?php endif; ?>
                    <div><?php echo $chartSvg; ?></div>
                </section>

                <section class="card" id="employee-performance">
                    <h2 style="margin-bottom:12px">Employee Sales Performance</h2>
                    <p class="note staff-note">Revenue is attributed to the authenticated employee who created each order.</p>
                    <div class="note lr"><span></span><b>Employee</b><b class="r">Orders</b><b class="r">Revenue</b></div>
                    <?php if ($employees === []): ?>
                        <p class="report-empty">No attributed paid orders were recorded during this period.</p>
                    <?php else: ?>
                        <?php foreach ($employees as $employee): ?>
                            <?php
                            $initials = '';
                            foreach (preg_split('/\s+/', trim((string) $employee['full_name'])) as $namePart) {
                                if ($namePart !== '') {
                                    $initials .= mb_substr($namePart, 0, 1);
                                }
                                if (mb_strlen($initials) >= 2) {
                                    break;
                                }
                            }
                            ?>
                            <div class="lr">
                                <span class="av"><?php echo escape($initials); ?></span>
                                <span><?php echo escape((string) $employee['full_name']); ?><small class="note d-block"><?php echo escape(ucfirst((string) $employee['role'])); ?></small></span>
                                <span class="r"><?php echo number_format((int) $employee['order_count']); ?></span>
                                <b class="r"><?php echo 'RM ' . number_format((float) $employee['revenue'], 2); ?></b>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php if ($unassignedOrderCount > 0): ?>
                        <p class="note staff-note"><?php echo number_format($unassignedOrderCount); ?> paid order(s) in this period have no employee attribution and are excluded from employee totals.</p>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
<script>
(function () {
    const form = document.getElementById('custom-range-form');
    const from = document.getElementById('range-from');
    const to = document.getElementById('range-to');
    const error = document.getElementById('range-error');
    const today = from.max;
    from.addEventListener('change', function () { if (from.value) to.min = from.value; });
    if (from.value) to.min = from.value;
    form.addEventListener('submit', function (event) {
        let message = '';
        if (!from.value || !to.value) message = 'Choose both a start date and an end date.';
        else if (from.value > today || to.value > today) message = 'Future dates are not allowed. Choose today or an earlier date.';
        else if (from.value > to.value) message = 'The start date cannot be after the end date.';
        error.textContent = message;
        if (message) event.preventDefault();
    });
}());
</script>
</body>
</html>
