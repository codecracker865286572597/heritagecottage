<?php
/**
 * Reports & Business Intelligence Dashboard
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/analytics_functions.php';

// Restrict full financial & analytics reports to admin and manager roles
require_admin_login(['admin', 'manager']);

$preset      = trim($_GET['preset'] ?? 'this_month');
$customStart = $_GET['start_date'] ?? '';
$customEnd   = $_GET['end_date'] ?? '';

$report    = build_full_analytics_report($pdo, $preset, $customStart, $customEnd);
$range     = $report['range'];
$bookings  = $report['bookings'];
$revenue   = $report['revenue'];
$occupancy = $report['occupancy'];
$roomPerf  = $report['room_performance'];
$guests    = $report['guests'];

$exportQuery = http_build_query([
    'preset'     => $range['preset'],
    'start_date' => $range['start_date'],
    'end_date'   => $range['end_date'],
]);

$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="margin-bottom: 22px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin: 0;">
            Reports & Analytics
        </h1>
        <p style="color: var(--muted); font-size: 0.92rem; margin-top: 4px;">
            Reporting Period: <strong><?= e($range['label']) ?></strong> &bull; Verified-only cash collections
        </p>
    </div>

    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="export-report.php?format=pdf&<?= e($exportQuery) ?>" class="btn-primary btn-sm">Export PDF</a>
        <a href="export-report.php?format=xlsx&<?= e($exportQuery) ?>" class="btn-secondary btn-sm">Export Excel (XLSX)</a>
        <a href="export-report.php?format=csv&<?= e($exportQuery) ?>" class="btn-secondary btn-sm">Export CSV</a>
    </div>
</div>

<!-- Date Filter Bar -->
<div class="card" style="padding: 16px 20px; margin-bottom: 22px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <?php
            $presets = [
                'today'      => 'Today',
                'yesterday'  => 'Yesterday',
                'this_week'  => 'This Week',
                'this_month' => 'This Month',
                'this_year'  => 'This Year',
            ];
            foreach ($presets as $key => $label):
            ?>
                <a href="reports.php?preset=<?= $key ?>" class="btn-secondary btn-sm <?= $range['preset'] === $key ? 'btn-primary' : '' ?>">
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form action="reports.php" method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <input type="hidden" name="preset" value="custom">
            <label style="font-size: 0.8rem; color: var(--muted);">From:</label>
            <input type="date" name="start_date" value="<?= e($range['start_date']) ?>" required style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.84rem;">
            <label style="font-size: 0.8rem; color: var(--muted);">To:</label>
            <input type="date" name="end_date" value="<?= e($range['end_date']) ?>" required style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.84rem;">
            <button type="submit" class="btn-primary btn-sm">Apply Range</button>
        </form>
    </div>
</div>

<!-- Executive KPI Strip -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 16px; margin-bottom: 24px;">
    <div class="card" style="margin:0; padding:18px; border-left:4px solid var(--admin-success);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Verified Revenue Collected</div>
        <div style="font-size:1.65rem; font-weight:700; color:var(--admin-success); margin-top:4px;"><?= format_price($revenue['verified_collected']) ?></div>
        <div style="font-size:0.78rem; color:var(--muted); margin-top:2px;"><?= $revenue['verified_count'] ?> verified payment(s)</div>
    </div>

    <div class="card" style="margin:0; padding:18px; border-left:4px solid var(--admin-primary);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Booking Value (Period)</div>
        <div style="font-size:1.65rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= format_price($bookings['total_booking_value']) ?></div>
        <div style="font-size:0.78rem; color:var(--muted); margin-top:2px;"><?= $bookings['total_bookings'] ?> reservation(s) &bull; <?= $bookings['cancelled_bookings'] ?> cancelled</div>
    </div>

    <div class="card" style="margin:0; padding:18px; border-left:4px solid #D97706;">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Outstanding Balances</div>
        <div style="font-size:1.65rem; font-weight:700; color:#D97706; margin-top:4px;"><?= format_price($revenue['outstanding_balance']) ?></div>
        <div style="font-size:0.78rem; color:var(--muted); margin-top:2px;"><?= $revenue['partial_count'] ?> partial &bull; <?= $revenue['unpaid_count'] ?> unpaid</div>
    </div>

    <div class="card" style="margin:0; padding:18px; border-left:4px solid #1E40AF;">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Room-Night Occupancy</div>
        <div style="font-size:1.65rem; font-weight:700; color:#1E40AF; margin-top:4px;"><?= $occupancy['occupancy_pct'] ?>%</div>
        <div style="font-size:0.78rem; color:var(--muted); margin-top:2px;"><?= $occupancy['occupied_room_nights'] ?> / <?= $occupancy['available_room_nights'] ?> room-nights</div>
    </div>

    <div class="card" style="margin:0; padding:18px; border-left:4px solid var(--admin-accent);">
        <div style="font-size:0.75rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Unique Guests</div>
        <div style="font-size:1.65rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= $guests['total_unique_guests'] ?></div>
        <div style="font-size:0.78rem; color:var(--muted); margin-top:2px;"><?= $guests['new_guests'] ?> new &bull; <?= $guests['returning_guests'] ?> returning &bull; Avg <?= $guests['avg_length_of_stay'] ?>n</div>
    </div>
</div>

<!-- Charts Grid -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 22px; margin-bottom: 24px;">
    <div class="card" style="margin:0;">
        <div class="card-header"><h2>Verified Revenue Trend</h2></div>
        <canvas id="revenueTrendChart" height="190"></canvas>
    </div>

    <div class="card" style="margin:0;">
        <div class="card-header"><h2>Booking Trends</h2></div>
        <canvas id="bookingTrendChart" height="190"></canvas>
    </div>

    <div class="card" style="margin:0;">
        <div class="card-header"><h2>Payments by Method</h2></div>
        <canvas id="paymentMethodChart" height="190"></canvas>
    </div>

    <div class="card" style="margin:0;">
        <div class="card-header">
            <h2>Room Occupancy & Category Revenue</h2>
        </div>
        <canvas id="categoryPerfChart" height="190"></canvas>
    </div>
</div>

<!-- Occupancy Methodology & Snapshot -->
<div class="card">
    <div class="card-header">
        <h2>Room Occupancy & Inventory Breakdown</h2>
    </div>
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 14px;">
        <div><span style="color:var(--muted); font-size:0.8rem;">Total Rooms:</span><br><strong><?= $occupancy['total_rooms'] ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Occupied Now:</span><br><strong><?= $occupancy['occupied_now'] ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Available Now:</span><br><strong style="color:var(--admin-success);"><?= $occupancy['available_now'] ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Maintenance:</span><br><strong><?= $occupancy['maintenance_rooms'] ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Out of Service:</span><br><strong><?= $occupancy['inactive_rooms'] ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Pending Payments:</span><br><strong><?= format_price($revenue['pending_amount']) ?></strong></div>
        <div><span style="color:var(--muted); font-size:0.8rem;">Refunded:</span><br><strong><?= format_price($revenue['refunded_amount']) ?></strong></div>
    </div>
    <p style="font-size: 0.82rem; color: var(--muted); background: #FAF9F5; padding: 10px 14px; border-radius: 6px; margin: 0;">
        <strong>Occupancy Methodology:</strong> Historical occupancy percentage is calculated using room-nights:
        <code>(Occupied Room-Nights &divide; (Active Physical Rooms &times; Days in Period)) &times; 100</code>,
        counting confirmed, checked-in, and completed stays overlapping the selected period.
    </p>
</div>

<!-- Room Category Performance Table -->
<div class="card">
    <div class="card-header">
        <h2>Room Category Performance</h2>
    </div>
    <div style="overflow-x: auto;">
        <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
            <thead>
                <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                    <th style="padding:10px 12px;">Category</th>
                    <th style="padding:10px 12px;">Active Units</th>
                    <th style="padding:10px 12px;">Bookings</th>
                    <th style="padding:10px 12px;">Room-Nights</th>
                    <th style="padding:10px 12px;">Avg Duration</th>
                    <th style="padding:10px 12px;">Utilization</th>
                    <th style="padding:10px 12px;">Booked Value</th>
                    <th style="padding:10px 12px;">Verified Collected</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($roomPerf as $rp): ?>
                    <tr style="border-bottom:1px solid var(--admin-border);">
                        <td style="padding:10px 12px; font-weight:600; color:var(--admin-primary);"><?= e($rp['type_name']) ?></td>
                        <td style="padding:10px 12px;"><?= (int)$rp['active_units'] ?></td>
                        <td style="padding:10px 12px;"><?= (int)$rp['bookings_count'] ?></td>
                        <td style="padding:10px 12px;"><?= (int)$rp['room_nights'] ?></td>
                        <td style="padding:10px 12px;"><?= $rp['avg_duration'] ?> night(s)</td>
                        <td style="padding:10px 12px; font-weight:600;"><?= $rp['utilization_pct'] ?>%</td>
                        <td style="padding:10px 12px;"><?= format_price($rp['booked_value']) ?></td>
                        <td style="padding:10px 12px; font-weight:700; color:var(--admin-success);"><?= format_price($rp['verified_revenue']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Guest Analytics Table -->
<div class="card">
    <div class="card-header">
        <h2>Guest Activity & Top Guests (Selected Period)</h2>
    </div>
    <?php if (empty($guests['top_guests'])): ?>
        <p style="color:var(--muted); text-align:center; padding:20px;">No guest reservations recorded in this period.</p>
    <?php else: ?>
        <div style="overflow-x: auto;">
            <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                <thead>
                    <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                        <th style="padding:10px 12px;">Guest</th>
                        <th style="padding:10px 12px;">Contact</th>
                        <th style="padding:10px 12px;">Type</th>
                        <th style="padding:10px 12px;">Bookings</th>
                        <th style="padding:10px 12px;">Nights</th>
                        <th style="padding:10px 12px;">Billed</th>
                        <th style="padding:10px 12px;">Verified Paid</th>
                        <th style="padding:10px 12px;">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($guests['top_guests'] as $tg): ?>
                        <?php
                            $isRet = ((int)$tg['prior_bookings_count'] > 0 || (int)$tg['bookings_in_period'] > 1);
                            $bal = max(0.0, (float)$tg['billed_in_period'] - (float)$tg['paid_in_period']);
                        ?>
                        <tr style="border-bottom:1px solid var(--admin-border);">
                            <td style="padding:10px 12px; font-weight:600;">
                                <a href="guests.php?email=<?= urlencode($tg['guest_email']) ?>" style="color:var(--admin-primary); text-decoration:none;">
                                    <?= e($tg['guest_name']) ?>
                                </a>
                            </td>
                            <td style="padding:10px 12px; font-size:0.82rem; color:var(--muted);"><?= e($tg['guest_email']) ?></td>
                            <td style="padding:10px 12px;">
                                <span class="badge-status <?= $isRet ? 'badge-active' : 'badge-maintenance' ?>">
                                    <?= $isRet ? 'Returning' : 'New' ?>
                                </span>
                            </td>
                            <td style="padding:10px 12px;"><?= (int)$tg['bookings_in_period'] ?></td>
                            <td style="padding:10px 12px;"><?= (int)$tg['nights_in_period'] ?></td>
                            <td style="padding:10px 12px;"><?= format_price($tg['billed_in_period']) ?></td>
                            <td style="padding:10px 12px; color:var(--admin-success); font-weight:600;"><?= format_price($tg['paid_in_period']) ?></td>
                            <td style="padding:10px 12px; color:<?= $bal > 0 ? '#D97706' : 'var(--admin-success)' ?>; font-weight:600;"><?= format_price($bal) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script src="../assets/js/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const revLabels  = <?= json_encode(array_column($revenue['daily_trend'], 'trend_date')) ?>;
    const revData    = <?= json_encode(array_map('floatval', array_column($revenue['daily_trend'], 'verified_amount'))) ?>;

    const bkLabels   = <?= json_encode(array_column($bookings['daily_trend'], 'trend_date')) ?>;
    const bkData     = <?= json_encode(array_map('intval', array_column($bookings['daily_trend'], 'bookings_count'))) ?>;

    const pmLabels   = <?= json_encode(array_map(fn($m) => ucwords(str_replace('_', ' ', $m['payment_method'])), $revenue['method_breakdown'])) ?>;
    const pmData     = <?= json_encode(array_map('floatval', array_column($revenue['method_breakdown'], 'total_amount'))) ?>;

    const catLabels  = <?= json_encode(array_column($roomPerf, 'type_name')) ?>;
    const catRev     = <?= json_encode(array_map('floatval', array_column($roomPerf, 'verified_revenue'))) ?>;
    const catUtil    = <?= json_encode(array_map('floatval', array_column($roomPerf, 'utilization_pct'))) ?>;

    new Chart(document.getElementById('revenueTrendChart'), {
        type: 'line',
        data: {
            labels: revLabels.length ? revLabels : ['No verified payments'],
            datasets: [{
                label: 'Verified Revenue (TZS)',
                data: revData.length ? revData : [0],
                borderColor: '#294A36',
                backgroundColor: 'rgba(41, 74, 54, 0.12)',
                fill: true,
                tension: 0.3
            }]
        },
        options: { responsive: true, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('bookingTrendChart'), {
        type: 'bar',
        data: {
            labels: bkLabels.length ? bkLabels : ['No bookings'],
            datasets: [{
                label: 'Reservations',
                data: bkData.length ? bkData : [0],
                backgroundColor: '#B58A43',
                borderRadius: 4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { display: false } } }
    });

    new Chart(document.getElementById('paymentMethodChart'), {
        type: 'doughnut',
        data: {
            labels: pmLabels.length ? pmLabels : ['No verified payments'],
            datasets: [{
                data: pmData.length ? pmData : [1],
                backgroundColor: pmData.length ? ['#294A36', '#B58A43', '#1E40AF', '#027A48'] : ['#E5E7EB']
            }]
        },
        options: { responsive: true }
    });

    new Chart(document.getElementById('categoryPerfChart'), {
        type: 'bar',
        data: {
            labels: catLabels,
            datasets: [{
                label: 'Utilization %',
                data: catUtil,
                backgroundColor: '#294A36',
                borderRadius: 4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, max: 100 } } }
    });
});
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
