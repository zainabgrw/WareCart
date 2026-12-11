<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// UPDATE REORDER LEVEL
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_reorder_level"])) {

    $inventory_id = (int)($_POST["inventory_id"] ?? 0);
    $reorder_level = filter_var(
        $_POST["reorder_level"] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($inventory_id <= 0 || $reorder_level === false || $reorder_level === null || $reorder_level < 0) {
        $message = "Please enter a valid reorder level (0 or greater).";
        $messageType = "error";
    } else {
        try {
            $check = $conn->prepare(
                "SELECT inventory_id FROM inventory WHERE inventory_id = ?"
            );
            $check->bind_param("i", $inventory_id);
            $check->execute();

            $exists = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$exists) {
                throw new Exception("Inventory record not found.");
            }

            $update = $conn->prepare(
                "UPDATE inventory
                 SET reorder_level = ?, last_updated = CURDATE()
                 WHERE inventory_id = ?"
            );

            $update->bind_param("ii", $reorder_level, $inventory_id);
            $update->execute();
            $update->close();

            header("Location: inventory.php?status=reorder");
            exit;

        } catch (Throwable $error) {
            $message = $error->getMessage();
            $messageType = "error";
        }
    }
}

// STOCK IN / OUT
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["stock_action"])) {

    $product_id = (int)($_POST["product_id"] ?? 0);
    $store_id = (int)($_POST["store_id"] ?? 0);
    $quantity = (int)($_POST["quantity"] ?? 0);
    $action = $_POST["stock_action"];

    if ($product_id <= 0 || $store_id <= 0 || $quantity <= 0) {
        $message = "Please select a product, store and valid quantity.";
        $messageType = "error";
    } elseif (!in_array($action, ["IN", "OUT"], true)) {
        $message = "Invalid transaction type.";
        $messageType = "error";
    } else {
        try {
            $conn->begin_transaction();

            $verify = $conn->prepare(
                "SELECT product_id FROM products WHERE product_id = ?"
            );
            $verify->bind_param("i", $product_id);
            $verify->execute();
            $validProduct = $verify->get_result()->num_rows > 0;
            $verify->close();

            $verify = $conn->prepare(
                "SELECT store_id FROM stores WHERE store_id = ?"
            );
            $verify->bind_param("i", $store_id);
            $verify->execute();
            $validStore = $verify->get_result()->num_rows > 0;
            $verify->close();

            if (!$validProduct || !$validStore) {
                throw new Exception("Invalid product or store selected.");
            }

            $check = $conn->prepare(
                "SELECT inventory_id, stock_quantity
                 FROM inventory
                 WHERE product_id = ? AND store_id = ?
                 ORDER BY inventory_id
                 LIMIT 1
                 FOR UPDATE"
            );

            $check->bind_param("ii", $product_id, $store_id);
            $check->execute();
            $existing = $check->get_result()->fetch_assoc();
            $check->close();

            if ($action === "OUT" && !$existing) {
                throw new Exception("No inventory exists for this product at the selected store.");
            }

            if ($existing) {

                $inventory_id = (int)$existing["inventory_id"];
                $currentStock = (int)$existing["stock_quantity"];

                if ($action === "OUT" && $quantity > $currentStock) {
                    throw new Exception(
                        "Insufficient stock! Available quantity: " . $currentStock
                    );
                }

                $newStock = ($action === "IN")
                    ? $currentStock + $quantity
                    : $currentStock - $quantity;

                $update = $conn->prepare(
                    "UPDATE inventory
                     SET stock_quantity = ?, last_updated = CURDATE()
                     WHERE inventory_id = ?"
                );

                $update->bind_param("ii", $newStock, $inventory_id);
                $update->execute();
                $update->close();

            } else {

                if ($action !== "IN") {
                    throw new Exception("New inventory can only be created through Stock IN.");
                }

                $nextInventoryId = $conn->query(
                    "SELECT COALESCE(MAX(inventory_id), 0) + 1 AS next_id
                     FROM inventory"
                )->fetch_assoc()["next_id"];

                $defaultReorderLevel = 10;

                $insert = $conn->prepare(
                    "INSERT INTO inventory
                     (inventory_id, product_id, store_id,
                      stock_quantity, reorder_level, last_updated)
                     VALUES (?, ?, ?, ?, ?, CURDATE())"
                );

                $insert->bind_param(
                    "iiiii",
                    $nextInventoryId,
                    $product_id,
                    $store_id,
                    $quantity,
                    $defaultReorderLevel
                );

                $insert->execute();
                $insert->close();
            }

            $nextTransactionId = $conn->query(
                "SELECT COALESCE(MAX(transaction_id), 0) + 1 AS next_id
                 FROM stock_transactions"
            )->fetch_assoc()["next_id"];

            $transaction = $conn->prepare(
                "INSERT INTO stock_transactions
                 (transaction_id, product_id, store_id,
                  transaction_type, quantity, transaction_date)
                 VALUES (?, ?, ?, ?, ?, CURDATE())"
            );

            $transaction->bind_param(
                "iiisi",
                $nextTransactionId,
                $product_id,
                $store_id,
                $action,
                $quantity
            );

            $transaction->execute();
            $transaction->close();

            $conn->commit();

            header("Location: inventory.php?status=" . $action);
            exit;

        } catch (Throwable $error) {
            $conn->rollback();
            $message = $error->getMessage();
            $messageType = "error";
        }
    }
}

// SUCCESS MESSAGES
if (isset($_GET["status"])) {
    if ($_GET["status"] === "IN" || $_GET["status"] === "OUT") {
        $message = "Stock " . $_GET["status"] . " transaction completed successfully!";
        $messageType = "success";
    } elseif ($_GET["status"] === "reorder") {
        $message = "Reorder level updated successfully!";
        $messageType = "success";
    }
}

// DASHBOARD STATISTICS
$totalRecords = 0;
$totalStock = 0;
$lowStockCount = 0;

$result = $conn->query(
    "SELECT
        COUNT(*) AS total_records,
        COALESCE(SUM(stock_quantity), 0) AS total_stock,
        COALESCE(SUM(
            CASE WHEN stock_quantity <= reorder_level THEN 1 ELSE 0 END
        ), 0) AS low_stock
     FROM inventory"
);

if ($result) {
    $stats = $result->fetch_assoc();
    $totalRecords = (int)$stats["total_records"];
    $totalStock = (int)$stats["total_stock"];
    $lowStockCount = (int)$stats["low_stock"];
}

// PRODUCTS DROPDOWN
$products = $conn->query(
    "SELECT product_id, product_name
     FROM products
     ORDER BY product_id DESC"
);

// INVENTORY SEARCH
$search = trim($_GET["search"] ?? "");

$sql = "SELECT
            i.inventory_id,
            i.product_id,
            i.store_id,
            i.stock_quantity,
            i.reorder_level,
            i.last_updated,
            p.product_name,
            s.city
        FROM inventory i
        LEFT JOIN products p ON i.product_id = p.product_id
        LEFT JOIN stores s ON i.store_id = s.store_id";

if ($search !== "") {
    $sql .= " WHERE
        p.product_name LIKE ?
        OR CAST(i.product_id AS CHAR) LIKE ?
        OR s.city LIKE ?
        OR CAST(i.store_id AS CHAR) LIKE ?";
}

$sql .= " ORDER BY i.inventory_id DESC";

if ($search !== "") {
    $stmt = $conn->prepare($sql);
    $term = "%" . $search . "%";
    $stmt->bind_param("ssss", $term, $term, $term, $term);
    $stmt->execute();
    $inventoryRows = $stmt->get_result();
} else {
    $inventoryRows = $conn->query($sql);
}

// RECENT TRANSACTIONS
$history = $conn->query(
    "SELECT
        t.transaction_id,
        t.transaction_type,
        t.quantity,
        t.transaction_date,
        t.product_id,
        t.store_id,
        p.product_name,
        s.city
     FROM stock_transactions t
     LEFT JOIN products p ON t.product_id = p.product_id
     LEFT JOIN stores s ON t.store_id = s.store_id
     ORDER BY t.transaction_id DESC
     LIMIT 10"
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Inventory Management | WareCart</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
}

body {
    font-family: "Segoe UI", Arial, sans-serif;
    background: #f5f4fb;
    color: #25243a;
}

.layout {
    display: flex;
    min-height: 100vh;
}

.sidebar {
    width: 245px;
    background: #24213f;
    color: white;
    padding: 28px 18px;
    flex-shrink: 0;
}

.logo {
    font-size: 27px;
    font-weight: 800;
    margin: 0 0 8px 10px;
}

.logo span {
    color: #b9a8ff;
}

.sidebar small {
    display: block;
    color: #aaa5c5;
    margin: 0 0 35px 10px;
}

.nav-title {
    color: #9994b5;
    font-size: 11px;
    letter-spacing: 1.5px;
    margin: 22px 10px 12px;
}

.nav-link {
    display: block;
    text-decoration: none;
    color: #d8d5e8;
    padding: 13px 14px;
    border-radius: 10px;
    margin: 5px 0;
    font-size: 14px;
    transition: .2s;
}

.nav-link:hover,
.nav-link.active {
    background: #49436e;
    color: white;
}

.main {
    flex: 1;
    min-width: 0;
    padding: 30px;
}

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

.topbar h1 {
    font-size: 26px;
}

.topbar p {
    color: #85829a;
    margin-top: 6px;
    font-size: 14px;
}

.user {
    background: white;
    border-radius: 12px;
    padding: 12px 17px;
    font-size: 14px;
    box-shadow: 0 3px 15px #29204a0a;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card {
    background: white;
    padding: 23px;
    border-radius: 16px;
    box-shadow: 0 4px 18px #29204a0a;
    border: 1px solid #eeebf6;
}

.stat-card p {
    color: #89869d;
    font-size: 13px;
    margin-bottom: 13px;
}

.stat-card h2 {
    font-size: 29px;
}

.stat-icon {
    font-size: 22px;
    margin-bottom: 13px;
}

.panel {
    background: white;
    border-radius: 16px;
    padding: 24px;
    margin-bottom: 24px;
    box-shadow: 0 4px 18px #29204a0a;
    border: 1px solid #eeebf6;
}

.panel-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}

.panel-heading h2 {
    font-size: 18px;
}

.panel-heading p {
    color: #89869d;
    font-size: 13px;
    margin-top: 5px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 15px;
    align-items: end;
}

label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #e3e0ed;
    border-radius: 9px;
    outline: none;
    background: #fff;
    color: #29263d;
    font-size: 13px;
}

input:focus, select:focus {
    border-color: #8e7be0;
    box-shadow: 0 0 0 3px #8e7be020;
}

.btn {
    border: none;
    border-radius: 9px;
    padding: 13px 17px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 700;
    width: 100%;
    transition: .2s;
}

.btn-primary {
    background: #7463c7;
    color: white;
}

.btn-primary:hover {
    background: #5f4eaf;
}

.btn-small {
    width: auto;
    padding: 10px 13px;
    background: #7463c7;
    color: white;
    white-space: nowrap;
}

.btn-small:hover {
    background: #5f4eaf;
}

.reorder-form {
    display: flex;
    align-items: center;
    gap: 7px;
}

.reorder-form input {
    width: 85px;
    min-width: 70px;
    padding: 9px;
}

.alert {
    padding: 13px 16px;
    border-radius: 10px;
    margin-bottom: 20px;
    font-size: 14px;
}

.alert.success {
    background: #e7f8ef;
    color: #187346;
}

.alert.error {
    background: #fff0f0;
    color: #b52c37;
}

.search-form {
    display: flex;
    gap: 10px;
    max-width: 430px;
}

.search-form input {
    flex: 1;
}

.search-form button {
    width: auto;
    min-width: 90px;
}

/* CLEAR TABLE BORDERS: each row and column is visibly separated */
.table-wrap {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #dcd7eb;
    border-radius: 12px;
    margin-top: 15px;
}

table {
    width: 100%;
    min-width: 850px;
    border-collapse: collapse;
    white-space: nowrap;
    background: #ffffff;
}

thead th {
    background: #eee9fc;
    color: #514477;
    text-align: left;
    padding: 16px 14px;
    font-size: 13px;
    font-weight: 800;
    border: 1px solid #d5cceb;
}

tbody td {
    padding: 15px 14px;
    border: 1px solid #e2deed;
    font-size: 13px;
    color: #343149;
    vertical-align: middle;
}

tbody tr:nth-child(even) {
    background: #faf9fe;
}

tbody tr:nth-child(odd) {
    background: #ffffff;
}

tbody tr:hover td {
    background: #f0ebff;
}

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 700;
}

.status.low {
    background: #fff0e8;
    color: #c35c24;
}

.status.good {
    background: #e6f7ed;
    color: #21804d;
}

.type-in {
    color: #18814b;
    font-weight: 700;
}

.type-out {
    color: #c24c4c;
    font-weight: 700;
}

.empty {
    text-align: center;
    color: #89849b;
    padding: 30px;
    font-weight: 600;
}

.store-info {
    display: block;
    margin-top: 7px;
    color: #77738e;
    font-size: 12px;
    line-height: 1.5;
}

@media(max-width: 1000px) {
    .form-grid {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media(max-width: 750px) {
    .layout {
        display: block;
    }

    .sidebar {
        width: 100%;
    }

    .main {
        padding: 18px;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    .form-grid {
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
<div class="layout">

<aside class="sidebar">
    <div class="logo">Ware<span>Cart</span></div>
    <small>Warehouse Management</small>

    <div class="nav-title">MAIN MENU</div>
    <a href="dashboard.php" class="nav-link">⌂ &nbsp; Dashboard</a>
    <a href="products.php" class="nav-link">▣ &nbsp; Products</a>
    <a href="inventory.php" class="nav-link active">▤ &nbsp; Inventory</a>

    <div class="nav-title">MANAGEMENT</div>
    <a href="customers.php" class="nav-link">♙ &nbsp; Customers</a>
    <a href="orders.php" class="nav-link">▧ &nbsp; Orders</a>
    <a href="suppliers.php" class="nav-link">♧ &nbsp; Suppliers</a>
    <a href="employees.php" class="nav-link">♙ &nbsp; Employees</a>
    <a href="reports.php" class="nav-link">▥ &nbsp; Reports</a>

    <div class="nav-title">ACCOUNT</div>
    <a href="logout.php" class="nav-link">↪ &nbsp; Logout</a>
</aside>

<main class="main">
    <div class="topbar">
        <div>
            <h1>Inventory Management</h1>
            <p>Monitor stock levels and manage warehouse inventory.</p>
        </div>
        <div class="user">
            Welcome, <strong><?php echo e($_SESSION["full_name"]); ?></strong>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?php echo e($messageType); ?>">
            <?php echo e($message); ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <div class="stat-icon">📦</div>
            <p>Inventory Records</p>
            <h2><?php echo number_format($totalRecords); ?></h2>
        </div>
        <div class="stat-card">
            <div class="stat-icon">📊</div>
            <p>Total Units in Stock</p>
            <h2><?php echo number_format($totalStock); ?></h2>
        </div>
        <div class="stat-card">
            <div class="stat-icon">⚠️</div>
            <p>Low Stock Records</p>
            <h2><?php echo number_format($lowStockCount); ?></h2>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Stock IN / OUT</h2>
                <p>Select a product first to see its store-wise stock.</p>
            </div>
        </div>

        <form method="POST" action="inventory.php">
            <div class="form-grid">
                <div>
                    <label>Select Product</label>
                    <select name="product_id" id="product_id" required>
                        <option value="">Choose Product</option>
                        <?php if ($products): ?>
                            <?php while ($product = $products->fetch_assoc()): ?>
                                <option value="<?php echo (int)$product["product_id"]; ?>">
                                    <?php
                                    echo e(
                                        $product["product_name"]
                                        ?: "Product #" . $product["product_id"]
                                    );
                                    ?>
                                    (ID: <?php echo (int)$product["product_id"]; ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label>Select Store</label>
                    <select name="store_id" id="store_id" required disabled>
                        <option value="">First select a product</option>
                    </select>
                    <small id="store_stock_info" class="store-info">
                        Select a product to see its stores and current stock.
                    </small>
                </div>

                <div>
                    <label>Quantity</label>
                    <input type="number" name="quantity" min="1" placeholder="Enter quantity" required>
                </div>

                <div>
                    <label>Transaction Type</label>
                    <select name="stock_action" required>
                        <option value="">Choose Type</option>
                        <option value="IN">Stock IN</option>
                        <option value="OUT">Stock OUT</option>
                    </select>
                </div>

                <div>
                    <button type="submit" class="btn btn-primary">Save Transaction</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Inventory Records</h2>
                <p>Edit the minimum stock limit for each product at each store.</p>
            </div>
        </div>

        <form method="GET" action="inventory.php" class="search-form">
            <input type="text" name="search" value="<?php echo e($search); ?>" placeholder="Search product, ID or city...">
            <button type="submit" class="btn btn-primary">Search</button>
        </form>

        <br>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Inventory ID</th>
                        <th>Product</th>
                        <th>Store</th>
                        <th>Stock Quantity</th>
                        <th>Reorder Level</th>
                        <th>Status</th>
                        <th>Last Updated</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($inventoryRows && $inventoryRows->num_rows > 0): ?>
                    <?php while ($row = $inventoryRows->fetch_assoc()): ?>
                        <?php $isLow = (int)$row["stock_quantity"] <= (int)$row["reorder_level"]; ?>
                        <tr>
                            <td>#<?php echo (int)$row["inventory_id"]; ?></td>
                            <td>
                                <?php
                                echo e(
                                    $row["product_name"]
                                    ?: "Product #" . $row["product_id"]
                                );
                                ?>
                            </td>
                            <td><?php echo e($row["city"] ?: "Store #" . $row["store_id"]); ?></td>
                            <td><strong><?php echo number_format((int)$row["stock_quantity"]); ?></strong></td>
                            <td>
                                <form method="POST" action="inventory.php" class="reorder-form">
                                    <input type="hidden" name="update_reorder_level" value="1">
                                    <input type="hidden" name="inventory_id" value="<?php echo (int)$row["inventory_id"]; ?>">
                                    <input type="number" name="reorder_level" min="0" required value="<?php echo (int)$row["reorder_level"]; ?>" aria-label="New reorder level">
                                    <button type="submit" class="btn btn-small">Save</button>
                                </form>
                            </td>
                            <td>
                                <?php if ($isLow): ?>
                                    <span class="status low">Low Stock</span>
                                <?php else: ?>
                                    <span class="status good">In Stock</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo e($row["last_updated"]); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="7" class="empty">No inventory records found.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <h2>Recent Stock Transactions</h2>
                <p>Latest 10 stock IN and OUT activities.</p>
            </div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Transaction ID</th>
                        <th>Product</th>
                        <th>Store</th>
                        <th>Type</th>
                        <th>Quantity</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($history && $history->num_rows > 0): ?>
                    <?php while ($item = $history->fetch_assoc()): ?>
                        <tr>
                            <td>#<?php echo (int)$item["transaction_id"]; ?></td>
                            <td>
                                <?php
                                echo e(
                                    $item["product_name"]
                                    ?: "Product #" . $item["product_id"]
                                );
                                ?>
                            </td>
                            <td><?php echo e($item["city"] ?: "Store #" . $item["store_id"]); ?></td>
                            <td>
                                <?php if ($item["transaction_type"] === "IN"): ?>
                                    <span class="type-in">Stock IN</span>
                                <?php else: ?>
                                    <span class="type-out">Stock OUT</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format((int)$item["quantity"]); ?></td>
                            <td><?php echo e($item["transaction_date"]); ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="empty">No transactions available yet.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>
</div>

<script>
const productSelect = document.getElementById("product_id");
const storeSelect = document.getElementById("store_id");
const stockInfo = document.getElementById("store_stock_info");

productSelect.addEventListener("change", async function () {
    const productId = this.value;

    storeSelect.innerHTML = '<option value="">Loading stores...</option>';
    storeSelect.disabled = true;
    stockInfo.textContent = "";

    if (!productId) {
        storeSelect.innerHTML = '<option value="">First select a product</option>';
        stockInfo.textContent = "Select a product to see its stores and current stock.";
        return;
    }

    try {
        const response = await fetch(
            "get_product_stores.php?product_id=" + encodeURIComponent(productId)
        );

        if (!response.ok) {
            throw new Error("Could not load stores.");
        }

        const stores = await response.json();
        storeSelect.innerHTML = '<option value="">Choose Store</option>';

        stores.forEach(store => {
            const option = document.createElement("option");
            option.value = store.store_id;
            option.textContent =
                store.city +
                " — Store #" + store.store_id +
                " — Current Stock: " + store.stock_quantity;
            option.dataset.stock = store.stock_quantity;
            option.dataset.exists = store.has_inventory ? "yes" : "no";
            storeSelect.appendChild(option);
        });

        if (stores.length === 0) {
            storeSelect.innerHTML = '<option value="">No stores available</option>';
            stockInfo.textContent = "No stores were found.";
            return;
        }

        storeSelect.disabled = false;
        stockInfo.textContent = "Select a store to see its stock details.";

    } catch (error) {
        storeSelect.innerHTML = '<option value="">Unable to load stores</option>';
        stockInfo.textContent = error.message;
    }
});

storeSelect.addEventListener("change", function () {
    const selected = this.options[this.selectedIndex];

    if (!selected.value) {
        stockInfo.textContent = "";
        return;
    }

    const stock = selected.dataset.stock;
    const exists = selected.dataset.exists === "yes";

    stockInfo.textContent = exists
        ? "Current stock: " + stock + " units."
        : "No inventory record yet. Stock IN will create one.";
});
</script>

</body>
</html>
