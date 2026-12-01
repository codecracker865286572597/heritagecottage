<?php
/**
 * Reports & Business Intelligence Dashboard
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/payment_functions.php';
require_once __DIR__ . '/../includes/analytics_functions.php';

// Restrict full financial & analytics reports to admin and manager roles
require_admin_login(['admin', 'manager']);

$allowedTabs = ['overview', 'bookings', 'financial', 'occupancy', 'guests', 'payments'];
$activeTab   = trim($_GET['tab'] ?? 'overview');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'overview';
}

$preset      = trim($_GET['preset'] ?? 'this_month');
$customStart = $_GET['start_date'] ?? '';
$customEnd   = $_GET['end_date'] ?? '';
$granularity = trim($_GET['granularity'] ?? 'daily');
if (!in_array($granularity, ['daily', 'weekly', 'monthly'], true)) {
    $granularity = 'daily';
}
$bkPage = max(1, (int)($_GET['page'] ?? 1));

$report    = build_full_analytics_report($pdo, $preset, $customStart, $customEnd, $granularity);
$range     = $report['range'];
$bookings  = $report['bookings'];
$revenue   = $report['revenue'];
$occupancy = $report['occupancy'];
$roomPerf  = $report['room_performance'];
$guests    = $report['guests'];

// Fetch paginated booking performance table when on Overview or Bookings tab
$bookingList = ($activeTab === 'bookings' || $activeTab === 'overview')
    ? get_booking_performance_list($pdo, $range['start_date'], $range['end_date'], $bkPage, 12)
    : ['rows' => [], 'total_rows' => 0, 'page' => 1, 'total_pages' => 1];

$baseFilterParams = [
    'preset'      => $range['preset'],
    'granularity' => $granularity,
];
if ($range['preset'] === 'custom') {
    $baseFilterParams['start_date'] = $range['start_date'];
    $baseFilterParams['end_date']   = $range['end_date'];
}
$exportQuery = http_build_query([
    'preset'     => $range['preset'],
    'start_date' => $range['start_date'],
    'end_date'   => $range['end_date'],
]);

$tabUrl = function (string $tabName, array $extra = []) use ($baseFilterParams): string {
    return 'reports.php?' . http_build_query(array_merge($baseFilterParams, ['tab' => $tabName], $extra));
};

$pageTitle = 'Reports & Analytics';
require_once __DIR__ . '/../includes/admin_header.php';
?>
<style>
.rep-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    margin-bottom: 20px;
    border-bottom: 2px solid var(--admin-border);
    padding-bottom: 12px;
}
.rep-tab {
    padding: 8px 14px;
    border-radius: 7px;
    font-size: 0.86rem;
    font-weight: 600;
    text-decoration: none;
    color: var(--text);
    background: #FAF9F5;
    border: 1px solid var(--admin-border);
    transition: all 0.15s ease;
}
.rep-tab:hover {
    border-color: var(--admin-primary);
    color: var(--admin-primary);
}
.rep-tab.is-active {
    background: var(--admin-primary);
    color: #FFFFFF;
    border-color: var(--admin-primary);
}
.rep-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
    gap: 14px;
    margin-bottom: 22px;
}
.rep-charts-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(min(100%, 400px), 1fr));
    gap: 20px;
    margin-bottom: 22px;
}
.rep-note {
    font-size: 0.82rem;
    color: var(--muted);
    background: #FAF9F5;
    padding: 10px 14px;
    border-radius: 6px;
    border-left: 3px solid var(--admin-accent);
    margin: 0;
}
@media (max-width: 640px) {
    .rep-kpi-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
    .rep-charts-grid { grid-template-columns: 1fr; }
}
@media (max-width: 420px) {
    .rep-kpi-grid { grid-template-columns: 1fr; }
}
</style>

<!-- Header & Export Controls -->
<div style="margin-bottom: 18px; display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 14px;">
    <div>
        <h1 style="font-family: 'Playfair Display', serif; font-size: 1.8rem; color: var(--admin-primary); margin: 0;">
            Reports & Analytics
        </h1>
        <p style="color: var(--muted); font-size: 0.92rem; margin-top: 4px;">
            Active Period: <strong><?= e($range['label']) ?></strong> &bull; Verified-only revenue &bull; Room-night occupancy
        </p>
    </div>

    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
        <a href="export-report.php?format=pdf&<?= e($exportQuery) ?>" class="btn-primary btn-sm">Export PDF</a>
        <a href="export-report.php?format=xlsx&<?= e($exportQuery) ?>" class="btn-secondary btn-sm">Export Excel (XLSX)</a>
        <a href="export-report.php?format=csv&<?= e($exportQuery) ?>" class="btn-secondary btn-sm">Export CSV</a>
    </div>
</div>

<!-- Logical Section Tabs (Section 11) -->
<nav class="rep-tabs" aria-label="Reporting Sections">
    <a href="<?= e($tabUrl('overview')) ?>" class="rep-tab <?= $activeTab === 'overview' ? 'is-active' : '' ?>">1. Overview</a>
    <a href="<?= e($tabUrl('bookings')) ?>" class="rep-tab <?= $activeTab === 'bookings' ? 'is-active' : '' ?>">2. Booking Reports</a>
    <a href="<?= e($tabUrl('financial')) ?>" class="rep-tab <?= $activeTab === 'financial' ? 'is-active' : '' ?>">3. Financial Reports</a>
    <a href="<?= e($tabUrl('occupancy')) ?>" class="rep-tab <?= $activeTab === 'occupancy' ? 'is-active' : '' ?>">4. Room Occupancy</a>
    <a href="<?= e($tabUrl('guests')) ?>" class="rep-tab <?= $activeTab === 'guests' ? 'is-active' : '' ?>">5. Guest Analytics</a>
    <a href="<?= e($tabUrl('payments')) ?>" class="rep-tab <?= $activeTab === 'payments' ? 'is-active' : '' ?>">6. Payment Analysis</a>
</nav>

<!-- Date Filter & Granularity Bar (Section 8) -->
<div class="card" style="padding: 16px 20px; margin-bottom: 22px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px;">
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            <?php
            $presets = [
                'today'      => 'Today',
                'yesterday'  => 'Yesterday',
                'this_week'  => 'This Week',
                'last_week'  => 'Last Week',
                'this_month' => 'This Month',
                'last_month' => 'Last Month',
                'this_year'  => 'This Year',
                'last_year'  => 'Last Year',
            ];
            foreach ($presets as $key => $label):
            ?>
                <a href="reports.php?<?= e(http_build_query(['tab' => $activeTab, 'preset' => $key, 'granularity' => $granularity])) ?>"
                   class="btn-secondary btn-sm <?= $range['preset'] === $key ? 'btn-primary' : '' ?>">
                    <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form action="reports.php" method="GET" style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <input type="hidden" name="tab" value="<?= e($activeTab) ?>">
            <input type="hidden" name="preset" value="custom">
            <label style="font-size: 0.8rem; color: var(--muted);">From:</label>
            <input type="date" name="start_date" value="<?= e($range['start_date']) ?>" required style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.84rem;">
            <label style="font-size: 0.8rem; color: var(--muted);">To:</label>
            <input type="date" name="end_date" value="<?= e($range['end_date']) ?>" required style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.84rem;">
            <select name="granularity" title="Trend Grouping" style="padding: 5px 8px; border: 1.5px solid rgba(0,0,0,0.15); border-radius: 6px; font-size: 0.84rem;">
                <option value="daily" <?= $granularity === 'daily' ? 'selected' : '' ?>>Daily Trend</option>
                <option value="weekly" <?= $granularity === 'weekly' ? 'selected' : '' ?>>Weekly Trend</option>
                <option value="monthly" <?= $granularity === 'monthly' ? 'selected' : '' ?>>Monthly Trend</option>
            </select>
            <button type="submit" class="btn-primary btn-sm">Apply</button>
        </form>
    </div>
    <p style="font-size: 0.78rem; color: var(--muted); margin: 10px 0 0;">
        <strong>Date Basis:</strong> Booking reports filter by <code>bookings.created_at</code>; Revenue &amp; Payment reports filter by <code>COALESCE(payment_date, created_at)</code> for verified receipts; Occupancy reports evaluate actual room-nights overlapping <code>[check_in, check_out)</code>.
    </p>
</div>

<?php if ($activeTab === 'overview'): ?>
    <!-- 1. OVERVIEW: 8 Executive KPI Cards -->
    <div class="rep-kpi-grid">
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-primary);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Total Bookings</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= $bookings['total_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Value: <?= format_price($bookings['total_booking_value']) ?></div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Confirmed Bookings</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-success); margin-top:4px;"><?= $bookings['confirmed_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $bookings['checked_in_bookings'] ?> currently checked in</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #D97706;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Pending Bookings</div>
            <div style="font-size:1.6rem; font-weight:700; color:#D97706; margin-top:4px;"><?= $bookings['pending_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Awaiting confirmation</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-danger);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Cancelled Bookings</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-danger); margin-top:4px;"><?= $bookings['cancelled_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Excluded from booking value</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #3730A3;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Completed Stays</div>
            <div style="font-size:1.6rem; font-weight:700; color:#3730A3; margin-top:4px;"><?= $bookings['completed_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Avg stay: <?= $bookings['avg_stay_nights'] ?> night(s)</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Verified Payments Collected</div>
            <div style="font-size:1.5rem; font-weight:700; color:var(--admin-success); margin-top:4px;"><?= format_price($revenue['verified_collected']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $revenue['verified_count'] ?> verified receipt(s)</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #B58A43;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Outstanding Balances</div>
            <div style="font-size:1.5rem; font-weight:700; color:#92400E; margin-top:4px;"><?= format_price($revenue['outstanding_balance']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $revenue['partial_count'] ?> partial &bull; <?= $revenue['unpaid_count'] ?> unpaid</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #1E40AF;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Room Occupancy Rate</div>
            <div style="font-size:1.6rem; font-weight:700; color:#1E40AF; margin-top:4px;"><?= $occupancy['occupancy_pct'] ?>%</div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $occupancy['occupied_room_nights'] ?> / <?= $occupancy['available_room_nights'] ?> room-nights</div>
        </div>
    </div>

    <div class="rep-charts-grid">
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Verified Revenue Trend (<?= ucfirst($granularity) ?>)</h2></div>
            <canvas id="revenueTrendChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Booking Status Distribution</h2></div>
            <canvas id="bookingStatusChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Payments by Method</h2></div>
            <canvas id="paymentMethodChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Category Utilization (%)</h2></div>
            <canvas id="categoryPerfChart" height="190"></canvas>
        </div>
    </div>

<?php elseif ($activeTab === 'bookings'): ?>
    <!-- 2. BOOKING REPORTS -->
    <div class="rep-kpi-grid">
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-primary);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Total Reservations</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-primary);"><?= $bookings['total_bookings'] ?></div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Confirmed / Checked-In</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-success);"><?= $bookings['confirmed_bookings'] + $bookings['checked_in_bookings'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $bookings['confirmed_bookings'] ?> confirmed &bull; <?= $bookings['checked_in_bookings'] ?> in-house</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #D97706;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Pending / Cancelled</div>
            <div style="font-size:1.6rem; font-weight:700; color:#D97706;"><?= $bookings['pending_bookings'] ?> / <?= $bookings['cancelled_bookings'] ?></div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #3730A3;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Completed / Upcoming</div>
            <div style="font-size:1.6rem; font-weight:700; color:#3730A3;"><?= $bookings['completed_bookings'] ?> / <?= $bookings['upcoming_arrivals'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Upcoming arrivals from today</div>
        </div>
    </div>

    <div class="rep-charts-grid">
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Booking Trends (<?= ucfirst($granularity) ?>)</h2></div>
            <canvas id="bookingTrendChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Booking Status Distribution</h2></div>
            <canvas id="bookingStatusChart" height="190"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Booking Performance Table (<?= (int)$bookingList['total_rows'] ?>)</h2>
        </div>
        <?php if (empty($bookingList['rows'])): ?>
            <p style="color:var(--muted); text-align:center; padding:20px;">No reservations created in this period.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Reference</th>
                            <th style="padding:10px 12px;">Guest</th>
                            <th style="padding:10px 12px;">Booked On</th>
                            <th style="padding:10px 12px;">Stay Dates</th>
                            <th style="padding:10px 12px;">Room / Category</th>
                            <th style="padding:10px 12px;">Booking Status</th>
                            <th style="padding:10px 12px;">Booking Value</th>
                            <th style="padding:10px 12px;">Payment Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bookingList['rows'] as $row): ?>
                            <?php $ps = calculate_payment_status((float)$row['total_amount'], (float)$row['verified_paid'], ((int)$row['pending_cnt'] > 0)); ?>
                            <tr style="border-bottom:1px solid var(--admin-border);">
                                <td style="padding:10px 12px; font-weight:700;">
                                    <a href="booking-details.php?id=<?= (int)$row['booking_id'] ?>" style="color:var(--admin-primary); text-decoration:none;">
                                        <code><?= e($row['booking_reference']) ?></code>
                                    </a>
                                </td>
                                <td style="padding:10px 12px;"><?= e($row['guest_name']) ?></td>
                                <td style="padding:10px 12px; font-size:0.82rem; color:var(--muted);"><?= date('d M Y', strtotime($row['created_at'])) ?></td>
                                <td style="padding:10px 12px; font-size:0.82rem;"><?= date('d M', strtotime($row['check_in'])) ?> – <?= date('d M Y', strtotime($row['check_out'])) ?></td>
                                <td style="padding:10px 12px; font-size:0.82rem;"><?= e($row['room_label'] ?? 'Unassigned') ?></td>
                                <td style="padding:10px 12px;"><span class="badge-status <?= $row['booking_status'] === 'cancelled' ? 'badge-inactive' : 'badge-active' ?>"><?= ucfirst(str_replace('_', ' ', $row['booking_status'])) ?></span></td>
                                <td style="padding:10px 12px; font-weight:600;"><?= format_price($row['total_amount']) ?></td>
                                <td style="padding:10px 12px;"><span class="badge-status <?= e($ps['badge_class']) ?>"><?= e($ps['label']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($bookingList['total_pages'] > 1): ?>
                <div style="display:flex; justify-content:space-between; align-items:center; margin-top:14px; font-size:0.85rem;">
                    <span style="color:var(--muted);">Page <?= $bookingList['page'] ?> of <?= $bookingList['total_pages'] ?></span>
                    <div style="display:flex; gap:6px;">
                        <?php if ($bookingList['page'] > 1): ?>
                            <a href="<?= e($tabUrl('bookings', ['page' => $bookingList['page'] - 1])) ?>" class="btn-secondary btn-sm">&larr; Prev</a>
                        <?php endif; ?>
                        <?php if ($bookingList['page'] < $bookingList['total_pages']): ?>
                            <a href="<?= e($tabUrl('bookings', ['page' => $bookingList['page'] + 1])) ?>" class="btn-secondary btn-sm">Next &rarr;</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

<?php elseif ($activeTab === 'financial'): ?>
    <!-- 3. FINANCIAL REPORTS -->
    <div class="rep-kpi-grid">
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Verified Collected Revenue</div>
            <div style="font-size:1.55rem; font-weight:700; color:var(--admin-success); margin-top:4px;"><?= format_price($revenue['verified_collected']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Net after refunds: <?= format_price($revenue['net_revenue']) ?></div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-primary);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Expected Booking Value</div>
            <div style="font-size:1.55rem; font-weight:700; color:var(--admin-primary); margin-top:4px;"><?= format_price($bookings['total_booking_value']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Non-cancelled bookings in period</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #D97706;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Outstanding Balances</div>
            <div style="font-size:1.55rem; font-weight:700; color:#D97706; margin-top:4px;"><?= format_price($revenue['outstanding_balance']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $revenue['paid_count'] ?> paid &bull; <?= $revenue['partial_count'] ?> partial &bull; <?= $revenue['unpaid_count'] ?> unpaid</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #B42318;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Pending / Unverified Payments</div>
            <div style="font-size:1.55rem; font-weight:700; color:#B42318; margin-top:4px;"><?= format_price($revenue['pending_amount']) ?></div>
            <div style="font-size:0.76rem; color:var(--muted);"><?= $revenue['pending_count'] ?> pending &bull; <?= format_price($revenue['refunded_amount']) ?> refunded</div>
        </div>
    </div>

    <div class="card" style="margin-bottom:22px;">
        <div class="card-header"><h2>Verified Collected Revenue Trend (<?= ucfirst($granularity) ?>)</h2></div>
        <canvas id="revenueTrendChart" height="120"></canvas>
        <p class="rep-note" style="margin-top:12px;">
            <strong>Accounting Basis:</strong> Only payments with <code>payment_status = 'verified'</code> contribute to collected revenue, dated by <code>COALESCE(payment_date, created_at)</code>. Pending/unverified submissions and cancelled booking values are excluded. Refunded payments (<code>payment_status = 'refunded'</code>) are tracked separately and deducted in Net Revenue.
        </p>
    </div>

    <div class="card">
        <div class="card-header">
            <h2>Outstanding Balances Report (<?= count($revenue['outstanding_bookings']) ?>)</h2>
        </div>
        <?php if (empty($revenue['outstanding_bookings'])): ?>
            <p style="color:var(--muted); text-align:center; padding:20px;">All non-cancelled bookings created in this period are fully settled.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Booking Ref</th>
                            <th style="padding:10px 12px;">Guest</th>
                            <th style="padding:10px 12px;">Check-In</th>
                            <th style="padding:10px 12px;">Check-Out</th>
                            <th style="padding:10px 12px;">Status</th>
                            <th style="padding:10px 12px;">Booking Value</th>
                            <th style="padding:10px 12px;">Verified Paid</th>
                            <th style="padding:10px 12px;">Outstanding</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revenue['outstanding_bookings'] as $ob): ?>
                            <tr style="border-bottom:1px solid var(--admin-border);">
                                <td style="padding:10px 12px; font-weight:700;">
                                    <a href="booking-details.php?id=<?= (int)$ob['booking_id'] ?>" style="color:var(--admin-primary); text-decoration:none;">
                                        <code><?= e($ob['booking_reference']) ?></code>
                                    </a>
                                </td>
                                <td style="padding:10px 12px;"><?= e($ob['guest_name']) ?></td>
                                <td style="padding:10px 12px;"><?= date('d M Y', strtotime($ob['check_in'])) ?></td>
                                <td style="padding:10px 12px;"><?= date('d M Y', strtotime($ob['check_out'])) ?></td>
                                <td style="padding:10px 12px;"><span class="badge-status badge-maintenance"><?= ucfirst(str_replace('_', ' ', $ob['booking_status'])) ?></span></td>
                                <td style="padding:10px 12px;"><?= format_price($ob['total_amount']) ?></td>
                                <td style="padding:10px 12px; color:var(--admin-success); font-weight:600;"><?= format_price($ob['verified_paid']) ?></td>
                                <td style="padding:10px 12px; color:#B42318; font-weight:700;"><?= format_price($ob['outstanding_balance']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php elseif ($activeTab === 'occupancy'): ?>
    <!-- 4. ROOM OCCUPANCY -->
    <div class="card">
        <div class="card-header"><h2>Room Inventory &amp; Occupancy Snapshot</h2></div>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 14px; margin-bottom: 14px;">
            <div><span style="color:var(--muted); font-size:0.8rem;">Total Rooms:</span><br><strong><?= $occupancy['total_rooms'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Active Bookable:</span><br><strong><?= $occupancy['active_rooms'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Occupied Now:</span><br><strong><?= $occupancy['occupied_now'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Available Now:</span><br><strong style="color:var(--admin-success);"><?= $occupancy['available_now'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Maintenance:</span><br><strong><?= $occupancy['maintenance_rooms'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Out of Service:</span><br><strong><?= $occupancy['inactive_rooms'] ?></strong></div>
            <div><span style="color:var(--muted); font-size:0.8rem;">Period Occupancy:</span><br><strong style="color:#1E40AF;"><?= $occupancy['occupancy_pct'] ?>%</strong></div>
        </div>
        <p class="rep-note">
            <strong>Occupancy Methodology:</strong> <code>Occupancy Rate = (Occupied Room-Nights &divide; (Active Physical Rooms &times; Days in Period)) &times; 100</code>. Counts overlapping nights <code>[check_in, check_out)</code> for <code>confirmed</code>, <code>checked_in</code>, and <code>completed</code> stays only (booked occupancy; check-out day is not counted as an occupied night; pending &amp; cancelled bookings and maintenance/inactive rooms are excluded). <em>Limitation:</em> Because the database stores only current room status (<code>rooms.status</code>) without historical status-change intervals, the current active room count is applied to historical periods.
        </p>
    </div>

    <div class="rep-charts-grid">
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Daily Occupancy Trend (%)</h2></div>
            <canvas id="occupancyTrendChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Category Utilization (%)</h2></div>
            <canvas id="categoryPerfChart" height="190"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Room Category Performance</h2></div>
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

    <div class="card">
        <div class="card-header"><h2>Most Frequently Booked Physical Rooms</h2></div>
        <div style="overflow-x: auto;">
            <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                <thead>
                    <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                        <th style="padding:10px 12px;">Room</th>
                        <th style="padding:10px 12px;">Category</th>
                        <th style="padding:10px 12px;">Physical Status</th>
                        <th style="padding:10px 12px;">Bookings</th>
                        <th style="padding:10px 12px;">Room-Nights</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($occupancy['most_booked_rooms'] as $mr): ?>
                        <tr style="border-bottom:1px solid var(--admin-border);">
                            <td style="padding:10px 12px; font-weight:700; color:var(--admin-primary);">Room <?= e($mr['room_number']) ?></td>
                            <td style="padding:10px 12px;"><?= e($mr['type_name']) ?></td>
                            <td style="padding:10px 12px;"><span class="badge-status <?= $mr['status'] === 'active' ? 'badge-active' : 'badge-inactive' ?>"><?= ucfirst($mr['status']) ?></span></td>
                            <td style="padding:10px 12px;"><?= (int)$mr['bookings_count'] ?></td>
                            <td style="padding:10px 12px; font-weight:600;"><?= (int)$mr['room_nights'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($activeTab === 'guests'): ?>
    <!-- 5. GUEST ANALYTICS -->
    <div class="rep-kpi-grid">
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-primary);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Unique Guests (Period)</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-primary);"><?= $guests['total_unique_guests'] ?></div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #D97706;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">New Guests</div>
            <div style="font-size:1.6rem; font-weight:700; color:#D97706;"><?= $guests['new_guests'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">First-time bookings</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid var(--admin-success);">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Returning Guests</div>
            <div style="font-size:1.6rem; font-weight:700; color:var(--admin-success);"><?= $guests['returning_guests'] ?></div>
            <div style="font-size:0.76rem; color:var(--muted);">Prior or repeat stays</div>
        </div>
        <div class="card" style="margin:0; padding:16px; border-left:4px solid #1E40AF;">
            <div style="font-size:0.74rem; font-weight:600; color:var(--muted); text-transform:uppercase;">Avg Length of Stay</div>
            <div style="font-size:1.6rem; font-weight:700; color:#1E40AF;"><?= $guests['avg_length_of_stay'] ?> night(s)</div>
        </div>
    </div>

    <div class="card" style="margin-bottom:22px;">
        <div class="card-header"><h2>Guest Booking Activity Trend</h2></div>
        <canvas id="guestTrendChart" height="110"></canvas>
    </div>

    <div class="card">
        <div class="card-header"><h2>Most Frequent Guests (Selected Period)</h2></div>
        <?php if (empty($guests['top_guests'])): ?>
            <p style="color:var(--muted); text-align:center; padding:20px;">No guest reservations recorded in this period.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Guest</th>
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

<?php elseif ($activeTab === 'payments'): ?>
    <!-- 6. PAYMENT ANALYSIS -->
    <div class="rep-charts-grid">
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Verified Payments by Method</h2></div>
            <canvas id="paymentMethodChart" height="190"></canvas>
        </div>
        <div class="card" style="margin:0;">
            <div class="card-header"><h2>Payment Method Breakdown</h2></div>
            <?php if (empty($revenue['method_breakdown'])): ?>
                <p style="color:var(--muted); text-align:center; padding:24px;">No verified payments recorded in this period.</p>
            <?php else: ?>
                <div style="overflow-x: auto;">
                    <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
                        <thead>
                            <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                                <th style="padding:10px 12px;">Payment Method</th>
                                <th style="padding:10px 12px;">Verified Txns</th>
                                <th style="padding:10px 12px;">Total Verified</th>
                                <th style="padding:10px 12px;">% Share</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($revenue['method_breakdown'] as $mb): ?>
                                <tr style="border-bottom:1px solid var(--admin-border);">
                                    <td style="padding:10px 12px; font-weight:600;"><?= e(ucwords(str_replace('_', ' ', $mb['payment_method']))) ?></td>
                                    <td style="padding:10px 12px;"><?= (int)$mb['txn_count'] ?></td>
                                    <td style="padding:10px 12px; font-weight:700; color:var(--admin-success);"><?= format_price($mb['total_amount']) ?></td>
                                    <td style="padding:10px 12px; font-weight:600;"><?= $mb['share_pct'] ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Verified Payment History (<?= count($revenue['payment_history']) ?>)</h2></div>
        <?php if (empty($revenue['payment_history'])): ?>
            <p style="color:var(--muted); text-align:center; padding:20px;">No verified payments in this period.</p>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width:100%; border-collapse:collapse; font-size:0.88rem; text-align:left;">
                    <thead>
                        <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                            <th style="padding:10px 12px;">Date</th>
                            <th style="padding:10px 12px;">Booking Ref</th>
                            <th style="padding:10px 12px;">Guest</th>
                            <th style="padding:10px 12px;">Method / Channel</th>
                            <th style="padding:10px 12px;">Transaction Ref</th>
                            <th style="padding:10px 12px;">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($revenue['payment_history'] as $ph): ?>
                            <tr style="border-bottom:1px solid var(--admin-border);">
                                <td style="padding:10px 12px; font-size:0.82rem; color:var(--muted);"><?= date('d M Y, H:i', strtotime($ph['effective_date'])) ?></td>
                                <td style="padding:10px 12px;"><code><?= e($ph['booking_reference']) ?></code></td>
                                <td style="padding:10px 12px;"><?= e($ph['guest_name']) ?></td>
                                <td style="padding:10px 12px;"><?= e($ph['channel_name'] ?? ucwords(str_replace('_', ' ', $ph['payment_method']))) ?></td>
                                <td style="padding:10px 12px;"><code><?= e($ph['transaction_reference'] ?: '—') ?></code></td>
                                <td style="padding:10px 12px; font-weight:700; color:var(--admin-success);"><?= format_price($ph['amount']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<script src="../assets/js/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof Chart === 'undefined') return;
    const revLabels  = <?= json_encode(array_column($revenue['daily_trend'], 'trend_date')) ?>;
    const revData    = <?= json_encode(array_map('floatval', array_column($revenue['daily_trend'], 'verified_amount'))) ?>;

    const bkLabels   = <?= json_encode(array_column($bookings['daily_trend'], 'trend_date')) ?>;
    const bkData     = <?= json_encode(array_map('intval', array_column($bookings['daily_trend'], 'bookings_count'))) ?>;

    const statusData = [
        <?= (int)$bookings['confirmed_bookings'] ?>,
        <?= (int)$bookings['pending_bookings'] ?>,
        <?= (int)$bookings['checked_in_bookings'] ?>,
        <?= (int)$bookings['completed_bookings'] ?>,
        <?= (int)$bookings['cancelled_bookings'] ?>
    ];

    const pmLabels   = <?= json_encode(array_map(fn($m) => ucwords(str_replace('_', ' ', $m['payment_method'])), $revenue['method_breakdown'])) ?>;
    const pmData     = <?= json_encode(array_map('floatval', array_column($revenue['method_breakdown'], 'total_amount'))) ?>;

    const catLabels  = <?= json_encode(array_column($roomPerf, 'type_name')) ?>;
    const catUtil    = <?= json_encode(array_map('floatval', array_column($roomPerf, 'utilization_pct'))) ?>;

    const occLabels  = <?= json_encode(array_column($occupancy['daily_series'], 'date')) ?>;
    const occData    = <?= json_encode(array_map('floatval', array_column($occupancy['daily_series'], 'occupancy_pct'))) ?>;

    const gtLabels   = <?= json_encode(array_column($guests['guest_trend'], 'trend_date')) ?>;
    const gtData     = <?= json_encode(array_map('intval', array_column($guests['guest_trend'], 'unique_guests'))) ?>;

    const elRev = document.getElementById('revenueTrendChart');
    if (elRev) {
        new Chart(elRev, {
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
    }

    const elBk = document.getElementById('bookingTrendChart');
    if (elBk) {
        new Chart(elBk, {
            type: 'line',
            data: {
                labels: bkLabels.length ? bkLabels : ['No bookings'],
                datasets: [{
                    label: 'Reservations',
                    data: bkData.length ? bkData : [0],
                    borderColor: '#B58A43',
                    backgroundColor: 'rgba(181, 138, 67, 0.15)',
                    fill: true,
                    tension: 0.25
                }]
            },
            options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }, plugins: { legend: { display: false } } }
        });
    }

    const elStatus = document.getElementById('bookingStatusChart');
    if (elStatus) {
        const hasAny = statusData.some(v => v > 0);
        new Chart(elStatus, {
            type: 'doughnut',
            data: {
                labels: hasAny ? ['Confirmed', 'Pending', 'Checked In', 'Completed', 'Cancelled'] : ['No bookings'],
                datasets: [{
                    data: hasAny ? statusData : [1],
                    backgroundColor: hasAny ? ['#027A48', '#D97706', '#1E40AF', '#3730A3', '#B42318'] : ['#E5E7EB']
                }]
            },
            options: { responsive: true }
        });
    }

    const elPm = document.getElementById('paymentMethodChart');
    if (elPm) {
        new Chart(elPm, {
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
    }

    const elCat = document.getElementById('categoryPerfChart');
    if (elCat) {
        new Chart(elCat, {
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
    }

    const elOcc = document.getElementById('occupancyTrendChart');
    if (elOcc) {
        new Chart(elOcc, {
            type: 'line',
            data: {
                labels: occLabels.length ? occLabels : ['Daily series available for <= 35 days'],
                datasets: [{
                    label: 'Occupancy %',
                    data: occData.length ? occData : [0],
                    borderColor: '#1E40AF',
                    backgroundColor: 'rgba(30, 64, 175, 0.12)',
                    fill: true,
                    tension: 0.25
                }]
            },
            options: { responsive: true, scales: { y: { beginAtZero: true, max: 100 } } }
        });
    }

    const elGt = document.getElementById('guestTrendChart');
    if (elGt) {
        new Chart(elGt, {
            type: 'line',
            data: {
                labels: gtLabels.length ? gtLabels : ['No guest activity'],
                datasets: [{
                    label: 'Unique Guests',
                    data: gtData.length ? gtData : [0],
                    borderColor: '#294A36',
                    backgroundColor: 'rgba(41, 74, 54, 0.12)',
                    fill: true,
                    tension: 0.25
                }]
            },
            options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } } }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
