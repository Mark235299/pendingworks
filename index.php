<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
require_once 'includes/helpers.php';

$statusFilter = $_GET['status'] ?? '';
$search = trim($_GET['search'] ?? '');

$where = [];
$params = [];
$types = '';

if ($statusFilter !== '') {
    $where[] = 'status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
if ($search !== '') {
    $where[] = '(job_no LIKE ? OR department LIKE ? OR requestor LIKE ? OR category LIKE ? OR title LIKE ? OR assigned_to LIKE ?)';
    $like = "%$search%";
    for ($i = 0; $i < 6; $i++) { $params[] = $like; $types .= 's'; }
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT * FROM pending_works $whereSql ORDER BY FIELD(status,'Pending','In Progress','Completed','Cancelled'), work_date DESC, id DESC";
$stmt = $conn->prepare($sql);
if ($params) { $stmt->bind_param($types, ...$params); }
$stmt->execute();
$works = $stmt->get_result();

$stats = [];
$res = $conn->query("SELECT status, COUNT(*) total FROM pending_works GROUP BY status");
while ($row = $res->fetch_assoc()) { $stats[$row['status']] = (int)$row['total']; }
$total = array_sum($stats);

$categorySummary = [];
$res = $conn->query("SELECT category, COUNT(*) total FROM pending_works GROUP BY category ORDER BY total DESC, category ASC");
while ($row = $res->fetch_assoc()) { $categorySummary[] = $row; }

$prioritySummary = [];
$res = $conn->query("SELECT priority, COUNT(*) total FROM pending_works GROUP BY priority ORDER BY FIELD(priority,'Urgent','High','Medium','Low')");
while ($row = $res->fetch_assoc()) { $prioritySummary[$row['priority']] = (int)$row['total']; }

$statusSummary = [];
$res = $conn->query("SELECT status, COUNT(*) total FROM pending_works GROUP BY status ORDER BY FIELD(status,'Pending','In Progress','Completed','Cancelled')");
while ($row = $res->fetch_assoc()) { $statusSummary[$row['status']] = (int)$row['total']; }

$grouped = [];
$res = $conn->query("SELECT * FROM pending_works ORDER BY category ASC, FIELD(priority,'Urgent','High','Medium','Low'), work_date ASC, id DESC");
while ($row = $res->fetch_assoc()) { $grouped[$row['category']][] = $row; }

function jsData($value) { return json_encode($value, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | Pending Works</title>
    <link rel="stylesheet" href="assets/style.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<div class="app">
    <?php include 'sidebar.php'; ?>
    <main class="main">
        <header class="topbar">
            <div>
                <h1>Job Order Task Overview</h1>
                <p>Summary chart, priority status bar, and category task monitoring.</p>
            </div>
            <div class="top-actions">
                <button onclick="window.print()" class="btn ghost">Print / Save PDF</button>
                <a href="add_work.php" class="btn primary">+ Add Job Order</a>
            </div>
        </header>

        <section class="stats-grid">
            <div class="stat-card"><span>Total Works</span><strong><?= $total ?></strong></div>
            <div class="stat-card"><span>Pending</span><strong><?= $stats['Pending'] ?? 0 ?></strong></div>
            <div class="stat-card"><span>In Progress</span><strong><?= $stats['In Progress'] ?? 0 ?></strong></div>
            <div class="stat-card"><span>Completed</span><strong><?= $stats['Completed'] ?? 0 ?></strong></div>
        </section>

        <section class="overview-grid">
            <div class="panel overview-card">
                <div class="panel-head slim"><h2>Category Overview</h2></div>
                <table class="compact-table">
                    <thead><tr><th>Category</th><th>Total</th></tr></thead>
                    <tbody>
                    <?php foreach($categorySummary as $cat): ?>
                        <tr><td><?= e($cat['category']) ?></td><td><strong><?= (int)$cat['total'] ?></strong></td></tr>
                    <?php endforeach; ?>
                    <?php if(empty($categorySummary)): ?><tr><td colspan="2" class="empty">No data</td></tr><?php endif; ?>
                    </tbody>
                </table>
                <div class="priority-highlight">
                    <span>Priority Highlighter</span>
                    <b><?= array_key_first($prioritySummary) ?: 'None' ?></b>
                </div>
            </div>

            <div class="panel chart-card">
                <div class="panel-head slim"><h2>Works by Category</h2></div>
                <canvas id="categoryChart" height="240"></canvas>
            </div>

            <div class="panel chart-card">
                <div class="panel-head slim"><h2>Status Bar</h2></div>
                <canvas id="statusChart" height="240"></canvas>
            </div>
        </section>

        <section class="category-board">
            <?php foreach($grouped as $category => $items): ?>
                <div class="panel category-panel">
                    <h2><?= e($category) ?></h2>
                    <div class="table-wrap mini-wrap">
                        <table class="mini-table">
                            <thead>
                                <tr><th>Task</th><th>Control #</th><th>Date</th><th>Priority</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach($items as $item): ?>
                                    <tr>
                                        <td><?= e($item['title']) ?></td>
                                        <td><strong><?= e($item['job_no']) ?></strong></td>
                                        <td><?= e(date('M d', strtotime($item['work_date']))) ?></td>
                                        <td><span class="<?= priorityClass($item['priority']) ?>"><?= e($item['priority']) ?></span></td>
                                        <td><span class="<?= badgeClass($item['status']) ?>"><?= e($item['status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            <?php endforeach; ?>
        </section>

        <section class="panel">
            <div class="panel-head">
                <h2>Work Log</h2>
                <form class="filters" method="GET">
                    <input name="search" value="<?= e($search) ?>" placeholder="Search job, department, category...">
                    <select name="status">
                        <option value="">All Status</option>
                        <?php foreach(['Pending','In Progress','Completed','Cancelled'] as $s): ?>
                            <option value="<?= $s ?>" <?= $statusFilter === $s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn small">Filter</button>
                </form>
            </div>
            <div class="table-wrap">
                <table>
                    <thead>
                    <tr>
                        <th>Job No.</th><th>Work Date</th><th>Department</th><th>Category</th><th>Title</th><th>Priority</th><th>Assigned</th><th>Status</th><th class="no-print">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if ($works->num_rows === 0): ?>
                        <tr><td colspan="9" class="empty">No records found.</td></tr>
                    <?php endif; ?>
                    <?php while($work = $works->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= e($work['job_no']) ?></strong></td>
                            <td><?= e(date('M d, Y', strtotime($work['work_date']))) ?></td>
                            <td><?= e($work['department']) ?></td>
                            <td><?= e($work['category']) ?></td>
                            <td><b><?= e($work['title']) ?></b><small><?= e($work['description']) ?></small></td>
                            <td><span class="<?= priorityClass($work['priority']) ?>"><?= e($work['priority']) ?></span></td>
                            <td><?= e($work['assigned_to']) ?></td>
                            <td><span class="<?= badgeClass($work['status']) ?>"><?= e($work['status']) ?></span></td>
                            <td class="actions no-print">
                                <a href="job_order_slip.php?id=<?= $work['id'] ?>" target="_blank">Slip PDF</a>
                                <a href="edit_work.php?id=<?= $work['id'] ?>">Edit</a>
                                <a href="delete_work.php?id=<?= $work['id'] ?>" onclick="return confirm('Delete this work?')" class="danger">Delete</a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
<script>
const categoryLabels = <?= jsData(array_column($categorySummary, 'category')) ?>;
const categoryData = <?= jsData(array_map('intval', array_column($categorySummary, 'total'))) ?>;
const statusLabels = <?= jsData(array_keys($statusSummary)) ?>;
const statusData = <?= jsData(array_values($statusSummary)) ?>;

new Chart(document.getElementById('categoryChart'), {
    type: 'doughnut',
    data: { labels: categoryLabels, datasets: [{ data: categoryData, borderWidth: 2 }] },
    options: { responsive: true, plugins: { legend: { position: 'right', labels: { color: '#dff6ff' } } } }
});

new Chart(document.getElementById('statusChart'), {
    type: 'bar',
    data: { labels: statusLabels, datasets: [{ label: 'Total', data: statusData, borderWidth: 1 }] },
    options: {
        indexAxis: 'y', responsive: true,
        scales: {
            x: { ticks: { color: '#dff6ff', precision: 0 }, grid: { color: 'rgba(255,255,255,.08)' } },
            y: { ticks: { color: '#dff6ff' }, grid: { color: 'rgba(255,255,255,.08)' } }
        },
        plugins: { legend: { display: false } }
    }
});
</script>
</body>
</html>
