
<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once 'config/database.php';

function getCount($conn, $table) {
    $allowed = [
        'products', 'customers', 'orders',
        'suppliers', 'employees', 'categories',
        'inventory', 'payments', 'returns',
        'shipments', 'customer_complaints',
        'order_items', 'stock_transactions'
    ];

    if (!in_array($table, $allowed, true)) {
        return 0;
    }

    $result = $conn->query("SELECT COUNT(*) AS total FROM `$table`");
    return $result ? (int)$result->fetch_assoc()['total'] : 0;
}

$products = getCount($conn, 'products');
$customers = getCount($conn, 'customers');
$orders = getCount($conn, 'orders');
$suppliers = getCount($conn, 'suppliers');
$employees = getCount($conn, 'employees');
$categories = getCount($conn, 'categories');
$inventoryRecords = getCount($conn, 'inventory');
$payments = getCount($conn, 'payments');
$returns = getCount($conn, 'returns');
$shipments = getCount($conn, 'shipments');
$complaints = getCount($conn, 'customer_complaints');
$orderItems = getCount($conn, 'order_items');
$transactions = getCount($conn, 'stock_transactions');
// MONTHLY ORDERS (All Available Data)
$monthlyOrders = [];

$result = $conn->query("
    SELECT
        DATE_FORMAT(order_date, '%b %Y') AS month,
        COUNT(*) AS total
    FROM orders
    GROUP BY DATE_FORMAT(order_date, '%b %Y')
    ORDER BY MIN(order_date) ASC
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $monthlyOrders[] = $row;
    }
}



// TOP 5 SELLING PRODUCTS
$topProducts = [];

$result = $conn->query("
    SELECT
        COALESCE(
            NULLIF(TRIM(p.product_name), ''),
            CONCAT('Product #', p.product_id)
        ) AS product_name,
        SUM(oi.qty) AS total_sold
    FROM order_items oi
    JOIN products p ON oi.product_id = p.product_id
    GROUP BY p.product_id, p.product_name
    ORDER BY total_sold DESC
    LIMIT 5
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $topProducts[] = $row;
    }
}

// INVENTORY OVERVIEW
$inventoryOverview = [
    'available' => 0,
    'low' => 0
];

$result = $conn->query("
    SELECT
        COUNT(CASE WHEN stock_quantity > reorder_level THEN 1 END) AS available,
        COUNT(CASE WHEN stock_quantity <= reorder_level THEN 1 END) AS low
    FROM inventory
");

if ($result) {
    $inventoryOverview = $result->fetch_assoc();
}


// MONTHLY PAYMENTS (Last 6 Months)
 $monthlyPayments = [];

$result = $conn->query("
    SELECT
        DATE_FORMAT(o.order_date, '%b %Y') AS month,
        SUM(p.amount) AS total
    FROM payments p
    INNER JOIN orders o ON p.order_id = o.order_id
    GROUP BY DATE_FORMAT(o.order_date, '%b %Y')
    ORDER BY MIN(o.order_date)
");

if ($result) {
    while ($row = $result->fetch_assoc()) {
        $monthlyPayments[] = $row;
    }
}

$lowStock = 0;
$result = $conn->query(
    "SELECT COUNT(*) AS total FROM inventory
     WHERE stock_quantity <= reorder_level"
);

if ($result) {
    $lowStock = (int)$result->fetch_assoc()['total'];
}

$name = htmlspecialchars($_SESSION['full_name'] ?? 'User', ENT_QUOTES, 'UTF-8');
$role = htmlspecialchars($_SESSION['role'] ?? 'staff', ENT_QUOTES, 'UTF-8');

$menu = [
    ['dashboard.php', '▦', 'Dashboard'],
    ['products.php', '📦', 'Products'],
    ['inventory.php', '🏬', 'Inventory'],
    ['orders.php', '🛒', 'Orders'],
    ['order_items.php', '🧾', 'Order Items'],
    ['customers.php', '👥', 'Customers'],
    ['suppliers.php', '🚚', 'Suppliers'],
    ['employees.php', '👨‍💼', 'Employees'],
    ['categories.php', '🗂️', 'Categories'],
    ['promotions.php', '🏷️', 'Promotions'],
    ['payments.php', '💳', 'Payments'],
    ['returns.php', '↩️', 'Returns'],
    ['shipments.php', '📍', 'Shipments'],
    ['customer_complaints.php', '💬', 'Complaints'],
    ['reports.php', '📊', 'Reports']
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WareCart | Dashboard</title>
<link rel="stylesheet" href="assets/css/theme.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>





<style>
@import url('https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&display=swap');

* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'DM Sans', 'Segoe UI', sans-serif;
}

body {
    background: #f6f7fc;
    color: #28304e;
}

.sidebar {
    width: 250px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;
    background: #252c4d;
    padding: 25px 15px;
    display: flex;
    flex-direction: column;
    z-index: 10;
    overflow-y: auto;
}

.logo {
    color: white;
    font-size: 27px;
    font-weight: 800;
    padding: 5px 12px;
    margin-bottom: 35px;
}

.logo span { color: #b8b3ff; }

.menu-label {
    color: #929ab9;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 1.5px;
    padding: 0 13px;
    margin-bottom: 10px;
}

.sidebar a {
    display: flex;
    align-items: center;
    gap: 12px;
    color: #c5cbe0;
    text-decoration: none;
    padding: 11px 13px;
    margin: 3px 0;
    border-radius: 10px;
    font-size: 13px;
    transition: .25s;
}

.sidebar a:hover,
.sidebar a.active {
    background: #7774bd;
    color: white;
}

.menu-icon {
    font-size: 18px;
    width: 24px;
    text-align: center;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 20px;
}

.sidebar-bottom a { color: #ffc6d0; }

.main {
    margin-left: 250px;
    padding: 30px 38px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    gap: 15px;
}

.topbar h2 {
    font-size: 23px;
    font-weight: 800;
    color: #293253;
}

.topbar p {
    color: #9298ad;
    font-size: 13px;
    margin-top: 4px;
}

.profile {
    display: flex;
    align-items: center;
    gap: 12px;
    background: white;
    padding: 10px 16px;
    border-radius: 14px;
    box-shadow: 0 4px 15px rgba(40,45,80,.05);
}

.avatar {
    width: 39px;
    height: 39px;
    background: #eae8ff;
    color: #6f6ab4;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
}

.profile-info strong {
    display: block;
    font-size: 13px;
}

.profile-info small {
    color: #999fb1;
    font-size: 11px;
}

.welcome {
    background: linear-gradient(110deg, #6666a9, #9690dc);
    padding: 32px 35px;
    border-radius: 20px;
    color: white;
    margin-bottom: 30px;
    box-shadow: 0 10px 25px rgba(102,102,169,.18);
}

.welcome h1 {
    font-size: 26px;
    margin-bottom: 9px;
}

.welcome p {
    color: #eeedff;
    font-size: 14px;
}

.welcome-tag {
    display: inline-block;
    background: rgba(255,255,255,.17);
    padding: 7px 12px;
    border-radius: 20px;
    font-size: 11px;
    margin-top: 19px;
}

.section-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 18px;
}

.section-heading h3 {
    font-size: 18px;
    color: #303957;
}

.section-heading span {
    color: #9298ad;
    font-size: 12px;
}

.cards {
    display: grid;
    grid-template-columns: repeat(3, minmax(0,1fr));
    gap: 19px;
}

.card {
    background: white;
    border: 1px solid #eceefa;
    border-radius: 17px;
    padding: 23px;
    transition: .25s;
    box-shadow: 0 4px 18px rgba(40,45,80,.035);
}

.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 10px 25px rgba(40,45,80,.08);
}

.card-icon {
    width: 47px;
    height: 47px;
    border-radius: 14px;
    display: flex;
    justify-content: center;
    align-items: center;
    font-size: 22px;
    margin-bottom: 18px;
}

.purple { background: #eeecff; }
.green { background: #e5f8ef; }
.orange { background: #fff0e5; }
.blue { background: #e7f1ff; }
.pink { background: #ffedf1; }
.teal { background: #e2f7f7; }

.card-label {
    font-size: 13px;
    color: #9298ad;
    margin-bottom: 7px;
}

.card h2 {
    font-size: 29px;
    color: #303957;
    font-weight: 800;
}

.lower-grid {
    display: grid;
    grid-template-columns: 1.5fr 1fr;
    gap: 20px;
    margin-top: 28px;
}

.panel {
    background: white;
    border: 1px solid #eceefa;
    border-radius: 17px;
    padding: 25px;
    box-shadow: 0 4px 18px rgba(40,45,80,.035);
}

.panel h3 {
    font-size: 17px;
    margin-bottom: 19px;
}

.quick-actions {
    display: grid;
    grid-template-columns: repeat(2,1fr);
    gap: 13px;
}

.action {
    background: #f7f7ff;
    padding: 16px;
    border-radius: 12px;
    color: #555a87;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: .2s;
}

.action:hover {
    background: #eeecff;
    color: #6662ad;
}

.action span {
    display: block;
    font-size: 22px;
    margin-bottom: 9px;
}

.stock-number {
    font-size: 38px;
    color: #e58c79;
    font-weight: 800;
    margin: 12px 0;
}

.stock-note {
    color: #9298ad;
    font-size: 13px;
    line-height: 1.7;
}

.stock-status {
    display: inline-block;
    background: #fff0e9;
    color: #d47c68;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    margin-top: 12px;
}

.footer {
    text-align: center;
    color: #a0a5b8;
    font-size: 12px;
    padding: 30px 0 5px;
}

@media (max-width: 1050px) {
    .cards { grid-template-columns: repeat(2,minmax(0,1fr)); }
    .lower-grid { grid-template-columns: 1fr; }
}

@media (max-width: 700px) {
    .sidebar {
        width: 68px;
        padding: 20px 7px;
    }

    .logo {
        font-size: 13px;
        padding: 5px;
        margin-bottom: 25px;
    }

    .menu-label { display: none; }

    .sidebar a {
        justify-content: center;
        padding: 12px 5px;
        font-size: 0;
    }

    .sidebar a .menu-icon { font-size: 20px; }

    .main {
        margin-left: 68px;
        padding: 20px 14px;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }

    .welcome { padding: 25px 20px; }
    .welcome h1 { font-size: 21px; }
    .cards { grid-template-columns: 1fr; }
}
/* ANALYTICS CHARTS */

.charts-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 28px;
}

.chart-panel {
    position: relative;
    min-width: 0;
    height: 340px;
}

.chart-panel canvas {
    width: 100% !important;
    max-height: 270px;
}

.chart-heading {
    margin-top: 30px;
}

@media (max-width: 850px) {
    .charts-grid {
        grid-template-columns: 1fr;
    }
}


/* ==========================================
   WARECART DASHBOARD - PASTEL DOODLE FINISH
   Keep this block INSIDE the style element.
========================================== */
:root {
    --dash-bg: #faf7ff;
    --dash-surface: rgba(255,255,255,.94);
    --dash-text: #303052;
    --dash-heading: #292447;
    --dash-muted: #77758f;
    --dash-border: #e8defb;
    --dash-accent: #8964df;
    --dash-soft: #eee6ff;
}

html[data-theme="dark"] {
    --dash-bg: #171629;
    --dash-surface: rgba(37,35,61,.96);
    --dash-text: #eeeaff;
    --dash-heading: #ffffff;
    --dash-muted: #c0bad8;
    --dash-border: #494263;
    --dash-accent: #b49aff;
    --dash-soft: #3b345a;
}

body {
    background-color: var(--dash-bg) !important;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='360' height='300' viewBox='0 0 360 300'%3E%3Cg fill='none' stroke='%23b9a2ed' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' opacity='.42'%3E%3Cpath d='M38 44h31l-4 23H43z M44 44l4-9h12l5 9 M48 53h12'/%3E%3Cpath d='M143 37h36l-4 30h-28z M151 37q10-20 20 0'/%3E%3Cpath d='M256 46q-12-14-20 0t20 19q28-17 0-33'/%3E%3Cpath d='M75 164h44l-7 22H83z M82 164l5 22 M111 164l-5 22 M78 164l-8-13h-7 M88 190a4 4 0 1 0 0 8 4 4 0 0 0 0-8 M109 190a4 4 0 1 0 0 8 4 4 0 0 0 0-8'/%3E%3Cpath d='M205 158h28v30h-28z M210 158q9-19 18 0'/%3E%3Cpath d='M305 170l5 10 11 2-8 8 2 11-10-5-10 5 2-11-8-8 11-2z'/%3E%3Cpath d='M35 253q-10-12-18 0t18 18q21-13 0-26'/%3E%3Cpath d='M160 244l4 9 10 2-7 7 2 10-9-5-9 5 2-10-7-7 10-2z'/%3E%3Cpath d='M275 245h25l-4 23h-17z M280 245q8-15 16 0'/%3E%3C/g%3E%3C/svg%3E") !important;
    background-size: 360px 300px !important;
    background-repeat: repeat !important;
    background-attachment: fixed !important;
    color: var(--dash-text) !important;
}

html[data-theme="dark"] body {
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='360' height='300' viewBox='0 0 360 300'%3E%3Cg fill='none' stroke='%239b87ce' stroke-width='2' stroke-linecap='round' stroke-linejoin='round' opacity='.25'%3E%3Cpath d='M38 44h31l-4 23H43z M44 44l4-9h12l5 9'/%3E%3Cpath d='M143 37h36l-4 30h-28z M151 37q10-20 20 0'/%3E%3Cpath d='M256 46q-12-14-20 0t20 19q28-17 0-33'/%3E%3Cpath d='M75 164h44l-7 22H83z M82 164l5 22 M111 164l-5 22'/%3E%3Cpath d='M205 158h28v30h-28z M210 158q9-19 18 0'/%3E%3Cpath d='M305 170l5 10 11 2-8 8 2 11-10-5-10 5'/%3E%3C/g%3E%3C/svg%3E") !important;
}

.main { background: transparent !important; }
.sidebar {
    background: #292541 !important;
    border-right: 1px solid rgba(255,255,255,.08);
}
.sidebar a:hover, .sidebar a.active {
    background: #8871c9 !important;
    color: #fff !important;
}
.topbar h2, .section-heading h3, .panel h3,
.card h2, .profile-info strong {
    color: var(--dash-heading) !important;
}
.topbar p, .section-heading span, .card-label,
.profile-info small, .stock-note, .footer {
    color: var(--dash-muted) !important;
}
.profile, .card, .panel {
    background: var(--dash-surface) !important;
    color: var(--dash-text) !important;
    border: 1px solid var(--dash-border) !important;
    box-shadow: 0 8px 26px rgba(94,72,145,.09) !important;
    backdrop-filter: blur(5px);
}
.card { border-radius: 19px !important; }
.card:hover {
    transform: translateY(-4px);
    box-shadow: 0 13px 30px rgba(94,72,145,.15) !important;
}
.purple { background: #eee8ff !important; }
.green { background: #e2f7ed !important; }
.orange { background: #fff0e4 !important; }
.blue { background: #e6f1ff !important; }
.pink { background: #ffedf3 !important; }
.teal { background: #e2f7f7 !important; }
.action {
    background: var(--dash-soft) !important;
    color: var(--dash-text) !important;
    border: 1px solid var(--dash-border);
}
.action:hover {
    background: var(--dash-accent) !important;
    color: #fff !important;
}
.stock-status {
    background: #fff0e9 !important;
    color: #b86655 !important;
}
.avatar {
    background: var(--dash-soft) !important;
    color: var(--dash-accent) !important;
}
html[data-theme="dark"] .profile,
html[data-theme="dark"] .card,
html[data-theme="dark"] .panel {
    background: var(--dash-surface) !important;
    color: var(--dash-text) !important;
    border-color: var(--dash-border) !important;
}
html[data-theme="dark"] .topbar h2,
html[data-theme="dark"] .section-heading h3,
html[data-theme="dark"] .panel h3,
html[data-theme="dark"] .card h2,
html[data-theme="dark"] .profile-info strong,
html[data-theme="dark"] .welcome h1,
html[data-theme="dark"] .welcome p {
    color: #fff !important;
}
html[data-theme="dark"] .topbar p,
html[data-theme="dark"] .section-heading span,
html[data-theme="dark"] .card-label,
html[data-theme="dark"] .profile-info small,
html[data-theme="dark"] .stock-note,
html[data-theme="dark"] .footer {
    color: #c0bad8 !important;
}
html[data-theme="dark"] .purple,
html[data-theme="dark"] .green,
html[data-theme="dark"] .orange,
html[data-theme="dark"] .blue,
html[data-theme="dark"] .pink,
html[data-theme="dark"] .teal {
    background: var(--dash-soft) !important;
}
html[data-theme="dark"] .action {
    background: var(--dash-soft) !important;
    color: #eeeaff !important;
    border-color: var(--dash-border) !important;
}
html[data-theme="dark"] .stock-status {
    background: #503b42 !important;
    color: #ffd0c5 !important;
}

</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">Ware<span>Cart.</span></div>
    <div class="menu-label">MAIN MENU</div>

    <?php foreach ($menu as $item): ?>
        <a href="<?php echo htmlspecialchars($item[0]); ?>"
           class="<?php echo $item[0] === 'dashboard.php' ? 'active' : ''; ?>">
            <span class="menu-icon"><?php echo $item[1]; ?></span>
            <?php echo htmlspecialchars($item[2]); ?>
        </a>
    <?php endforeach; ?>

    <div class="sidebar-bottom">
        <a href="logout.php">
            <span class="menu-icon">↪</span> Logout
        </a>
    </div>
</aside>

<main class="main">

    <header class="topbar">
        <div>
            <h2>Dashboard Overview</h2>
            <p>Manage your warehouse operations in one place.</p>
        </div>
<button type="button" class="theme-toggle" id="themeToggle">
    🌙 Dark Mode
</button>
        <div class="profile">
            <div class="avatar">
                <?php echo strtoupper(substr($name, 0, 1)); ?>
            </div>
            <div class="profile-info">
                <strong><?php echo $name; ?></strong>
                <small><?php echo ucfirst($role); ?> Account</small>
            </div>
        </div>
    </header>

    <section class="welcome">
        <h1>Welcome back, <?php echo $name; ?>! 👋</h1>
        <p>Your warehouse is ready. Here's your business overview.</p>
        <div class="welcome-tag">✦ WareCart Management Portal</div>
    </section>

    <div class="section-heading">
        <h3>Business Overview</h3>
        <span>Live database counts</span>
    </div>

    <section class="cards">
        <?php
        $stats = [
            ['📦', 'Total Products', $products, 'purple'],
            ['👥', 'Total Customers', $customers, 'green'],
            ['🛒', 'Total Orders', $orders, 'orange'],
            ['🚚', 'Total Suppliers', $suppliers, 'blue'],
            ['⚠️', 'Low Stock Records', $lowStock, 'pink'],
            ['👨‍💼', 'Total Employees', $employees, 'teal'],
            ['🏬', 'Inventory Records', $inventoryRecords, 'purple'],
            ['🧾', 'Order Items', $orderItems, 'green'],
            ['💳', 'Payments', $payments, 'blue'],
            ['↩️', 'Returns', $returns, 'pink'],
            ['📍', 'Shipments', $shipments, 'orange'],
            ['💬', 'Customer Complaints', $complaints, 'teal'],
            ['🏷️', 'Categories', $categories, 'purple'],
            ['🔄', 'Stock Transactions', $transactions, 'green']
        ];

        foreach ($stats as $stat):
        ?>
            <div class="card">
                <div class="card-icon <?php echo $stat[3]; ?>">
                    <?php echo $stat[0]; ?>
                </div>
                <p class="card-label"><?php echo $stat[1]; ?></p>
                <h2><?php echo number_format($stat[2]); ?></h2>
            </div>
        <?php endforeach; ?>
    </section>
<!-- ANALYTICS CHARTS -->
<div class="section-heading chart-heading">
    <h3>Business Analytics</h3>
    <span>Live database insights</span>
</div>

<section class="charts-grid">

    <div class="panel chart-panel">
        <h3>Monthly Orders</h3>
        <canvas id="ordersChart"></canvas>
    </div>

    <div class="panel chart-panel">
        <h3>Top-Selling Products</h3>
        <canvas id="productsChart"></canvas>
    </div>

    <div class="panel chart-panel">
        <h3>Inventory Overview</h3>
        <canvas id="inventoryChart"></canvas>
    </div>

    <div class="panel chart-panel">
        <h3>Monthly Payments</h3>
        <canvas id="paymentsChart"></canvas>
    </div>

</section>
    <section class="lower-grid">

        <div class="panel">
            <h3>Quick Access</h3>

            <div class="quick-actions">
                <a href="products.php" class="action">
                    <span>📦</span> Manage Products
                </a>
                <a href="inventory.php" class="action">
                    <span>🏬</span> View Inventory
                </a>
                <a href="orders.php" class="action">
                    <span>🛒</span> Manage Orders
                </a>
                <a href="customers.php" class="action">
                    <span>👥</span> View Customers
                </a>
                <a href="reports.php" class="action">
                    <span>📊</span> View Reports
                </a>
                <a href="payments.php" class="action">
                    <span>💳</span> Manage Payments
                </a>
            </div>
        </div>

        <div class="panel">
            <h3>Inventory Alert</h3>
            <div class="stock-number">
                <?php echo number_format($lowStock); ?>
            </div>
            <p class="stock-note">
                Inventory records currently at or below their reorder level.
                Open Inventory to review stock availability.
            </p>
            <a href="inventory.php" class="stock-status"
               style="text-decoration:none;">
                ⚠ Review Inventory
            </a>
        </div>

    </section>

    <footer class="footer">
        © 2026 WareCart. All rights reserved.
    </footer>

</main>
 
<script src="assets/js/theme.js"></script>

<script>
// PHP database results safely passed to JavaScript
const monthlyOrders = <?php echo json_encode($monthlyOrders, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
const topProducts = <?php echo json_encode($topProducts, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
const inventoryOverview = <?php echo json_encode($inventoryOverview, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
const monthlyPayments = <?php echo json_encode($monthlyPayments, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;

// Shared chart appearance
Chart.defaults.color = '#9298ad';
Chart.defaults.font.family = "'DM Sans', 'Segoe UI', sans-serif";

// Monthly Orders
new Chart(document.getElementById('ordersChart'), {
    type: 'line',
    data: {
        labels: monthlyOrders.map(item => item.month),
        datasets: [{
            label: 'Orders',
            data: monthlyOrders.map(item => Number(item.total)),
            borderColor: '#8b7cf6',
            backgroundColor: 'rgba(139,124,246,0.16)',
            fill: true,
            tension: 0.3,
            pointRadius: 3
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } }
    }
});

// Top-Selling Products
new Chart(document.getElementById('productsChart'), {
    type: 'bar',
    data: {
        labels: topProducts.map(item => item.product_name || 'Unnamed product'),
        datasets: [{
            label: 'Units Sold',
            data: topProducts.map(item => Number(item.total_sold)),
            backgroundColor: '#65b9ed',
            borderRadius: 6
        }]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { x: { beginAtZero: true } }
    }
});

// Inventory Overview
new Chart(document.getElementById('inventoryChart'), {
    type: 'doughnut',
    data: {
        labels: ['Available Records', 'Low Stock Records'],
        datasets: [{
            data: [Number(inventoryOverview.available || 0), Number(inventoryOverview.low || 0)],
            backgroundColor: ['#55c99a', '#f2a65a'],
            borderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false
    }
});

// Monthly Payments (grouped by the related order date)
new Chart(document.getElementById('paymentsChart'), {
    type: 'bar',
    data: {
        labels: monthlyPayments.map(item => item.month),
        datasets: [{
            label: 'Payment Amount',
            data: monthlyPayments.map(item => Number(item.total)),
            backgroundColor: '#9b8cf5',
            borderRadius: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } }
    }
});
</script>

</body>
</html>
