
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

// Sales and payment summary
$sales = $conn->query("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(amount), 0) AS total_revenue,
        COALESCE(AVG(amount), 0) AS average_payment
    FROM payments
")->fetch_assoc();

// Orders summary
$orders = $conn->query("
    SELECT
        COUNT(*) AS total_orders,
        COUNT(DISTINCT customer_id) AS unique_customers
    FROM orders
")->fetch_assoc();

// Order item summary
$item_stats = $conn->query("
    SELECT
        COALESCE(SUM(qty), 0) AS total_units,
        COALESCE(SUM(qty * price), 0) AS order_item_value
    FROM order_items
")->fetch_assoc();

// Top selling products
$top_products = $conn->query("
    SELECT
        oi.product_id,
        COALESCE(p.product_name, 'Name not added') AS product_name,
        SUM(oi.qty) AS units_sold,
        SUM(oi.qty * oi.price) AS sales_value
    FROM order_items oi
    LEFT JOIN products p ON oi.product_id = p.product_id
    WHERE oi.product_id IS NOT NULL
    GROUP BY oi.product_id, p.product_name
    ORDER BY units_sold DESC
    LIMIT 10
");

// Store-wise inventory
$store_inventory = $conn->query("
    SELECT
        s.store_id,
        s.city,
        COUNT(i.inventory_id) AS inventory_records,
        COALESCE(SUM(i.stock_quantity), 0) AS total_stock
    FROM stores s
    LEFT JOIN inventory i ON s.store_id = i.store_id
    GROUP BY s.store_id, s.city
    ORDER BY total_stock DESC
    LIMIT 20
");

// Low stock
$low_stock = $conn->query("
    SELECT
        i.inventory_id,
        i.product_id,
        COALESCE(p.product_name, 'Name not added') AS product_name,
        s.city,
        i.stock_quantity,
        i.reorder_level
    FROM inventory i
    LEFT JOIN products p ON i.product_id = p.product_id
    LEFT JOIN stores s ON i.store_id = s.store_id
    WHERE i.stock_quantity <= i.reorder_level
    ORDER BY i.stock_quantity ASC
    LIMIT 100
");

$low_stock_count = $low_stock->num_rows;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reports | WareCart</title>

<style>
* {
    box-sizing: border-box;
    margin: 0;
    padding: 0;
}

body {
    font-family: Arial, sans-serif;
    background: #f4f3fb;
    color: #252746;
}

.sidebar {
    width: 240px;
    height: 100vh;
    position: fixed;
    background: #202343;
    padding: 28px 18px;
    color: white;
    overflow-y: auto;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 35px;
}

.sidebar a {
    display: block;
    padding: 13px 15px;
    margin-bottom: 8px;
    border-radius: 9px;
    color: #d9d9eb;
    text-decoration: none;
    font-size: 14px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #7773d9;
    color: white;
}

.main {
    margin-left: 240px;
    padding: 32px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

h1 {
    font-size: 27px;
}

.subtitle {
    color: #777991;
    margin-top: 7px;
    font-size: 14px;
}

.user,
.panel,
.stat-card {
    background: white;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 18px rgba(35,35,70,.05);
}

.stats {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}

.stat-card p {
    color: #777991;
    font-size: 14px;
}

.stat-card h2 {
    margin-top: 12px;
    font-size: 24px;
}

.panel {
    margin-bottom: 24px;
}

.panel h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 600px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #eeeeF5;
    font-size: 13px;
}

th {
    color: #777991;
    background: #fafaff;
}

.badge {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #fff0d9;
    color: #9b6500;
    font-size: 12px;
}

.report-note {
    color: #777991;
    font-size: 13px;
    margin-top: 10px;
}

@media(max-width: 1050px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 850px) {
    .sidebar {
        width: 190px;
    }

    .main {
        margin-left: 190px;
        padding: 20px;
    }
}

@media(max-width: 600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }

    .main {
        margin-left: 0;
        padding: 16px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">WareCart</div>

    <a href="dashboard.php">Dashboard</a>
    <a href="products.php">Products</a>
    <a href="inventory.php">Inventory</a>
    <a href="categories.php">Categories</a>
    <a href="customers.php">Customers</a>
    <a href="orders.php">Orders</a>
    <a href="order_items.php">Order Items</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="promotions.php">Promotions</a>
    <a href="payments.php">Payments</a>
    <a href="returns.php">Returns</a>
    <a href="shipments.php">Shipments</a>
    <a href="customer_complaints.php">Complaints</a>
    <a href="reports.php" class="active">Reports</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Reports & Analytics</h1>
            <p class="subtitle">Business performance and warehouse insights.</p>
        </div>

        <div class="user">
            Welcome, <?= htmlspecialchars($_SESSION["full_name"] ?? "User") ?>
        </div>
    </div>

    <section class="stats">

        <div class="stat-card">
            <p>Total Payments</p>
            <h2><?= number_format((int)$sales["total_payments"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Payment Amount</p>
            <h2><?= number_format((float)$sales["total_revenue"], 2) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Orders</p>
            <h2><?= number_format((int)$orders["total_orders"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Unique Customers</p>
            <h2><?= number_format((int)$orders["unique_customers"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Units Ordered</p>
            <h2><?= number_format((int)$item_stats["total_units"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Order Items Value</p>
            <h2><?= number_format((float)$item_stats["order_item_value"], 2) ?></h2>
        </div>

        <div class="stat-card">
            <p>Average Payment</p>
            <h2><?= number_format((float)$sales["average_payment"], 2) ?></h2>
        </div>

        <div class="stat-card">
            <p>Low Stock Records</p>
            <h2><?= number_format($low_stock_count) ?></h2>
        </div>

    </section>

    <section class="panel">
        <h2>Top 10 Selling Products</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Units Sold</th>
                        <th>Sales Value</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($top_products->num_rows > 0): ?>
                    <?php while ($row = $top_products->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["product_id"] ?></td>
                            <td><?= htmlspecialchars($row["product_name"]) ?></td>
                            <td><?= number_format((int)$row["units_sold"]) ?></td>
                            <td><?= number_format((float)$row["sales_value"], 2) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4">No product sales found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>Store-wise Inventory</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Store ID</th>
                        <th>City</th>
                        <th>Inventory Records</th>
                        <th>Total Stock Units</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($store_inventory->num_rows > 0): ?>
                    <?php while ($row = $store_inventory->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["store_id"] ?></td>
                            <td><?= htmlspecialchars($row["city"]) ?></td>
                            <td><?= number_format((int)$row["inventory_records"]) ?></td>
                            <td><?= number_format((int)$row["total_stock"]) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="4">No store inventory found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <h2>Low Stock Alerts</h2>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Inventory ID</th>
                        <th>Product ID</th>
                        <th>Product Name</th>
                        <th>Store City</th>
                        <th>Available Stock</th>
                        <th>Reorder Level</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($low_stock_count > 0): ?>
                    <?php while ($row = $low_stock->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["inventory_id"] ?></td>
                            <td><?= $row["product_id"] === null ? "N/A" : "#" . (int)$row["product_id"] ?></td>
                            <td><?= htmlspecialchars($row["product_name"]) ?></td>
                            <td><?= htmlspecialchars($row["city"] ?? "N/A") ?></td>
                            <td><?= number_format((int)$row["stock_quantity"]) ?></td>
                            <td><?= number_format((int)$row["reorder_level"]) ?></td>
                            <td><span class="badge">Low Stock</span></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="7">No low-stock records found.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>

        <p class="report-note">
            Low stock means available stock is equal to or below the reorder level.
        </p>
    </section>

</main>
</body>
</html>

<?php
$conn->close();
?>
