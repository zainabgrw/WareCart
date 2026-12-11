
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "success";

// Add order
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_order"])) {

    $customer_id = filter_var($_POST["customer_id"] ?? "", FILTER_VALIDATE_INT);
    $store_id = ($_POST["store_id"] ?? "") === "" ? null : filter_var($_POST["store_id"], FILTER_VALIDATE_INT);
    $order_date = $_POST["order_date"] ?? "";
    $promotion_id = ($_POST["promotion_id"] ?? "") === "" ? null : filter_var($_POST["promotion_id"], FILTER_VALIDATE_INT);

    if (!$customer_id || !$order_date ||
        ($store_id !== null && $store_id === false) ||
        ($promotion_id !== null && $promotion_id === false)) {

        $message = "Please enter valid order details.";
        $messageType = "error";

    } else {

        // Verify customer
        $check = $conn->prepare("SELECT customer_id FROM customers WHERE customer_id = ?");
        $check->bind_param("i", $customer_id);
        $check->execute();
        $customerExists = $check->get_result()->num_rows > 0;
        $check->close();

        // Verify optional store
        $storeExists = true;
        if ($store_id !== null) {
            $check = $conn->prepare("SELECT store_id FROM stores WHERE store_id = ?");
            $check->bind_param("i", $store_id);
            $check->execute();
            $storeExists = $check->get_result()->num_rows > 0;
            $check->close();
        }

        // Verify optional promotion
        $promotionExists = true;
        if ($promotion_id !== null) {
            $check = $conn->prepare("SELECT promotion_id FROM promotions WHERE promotion_id = ?");
            $check->bind_param("i", $promotion_id);
            $check->execute();
            $promotionExists = $check->get_result()->num_rows > 0;
            $check->close();
        }

        if (!$customerExists) {
            $message = "Selected customer does not exist.";
            $messageType = "error";
        } elseif (!$storeExists) {
            $message = "Selected store does not exist.";
            $messageType = "error";
        } elseif (!$promotionExists) {
            $message = "Selected promotion does not exist.";
            $messageType = "error";
        } else {

            $stmt = $conn->prepare(
                "SELECT COALESCE(MAX(order_id), 0) + 1 AS next_id FROM orders"
            );
            $stmt->execute();
            $order_id = (int)$stmt->get_result()->fetch_assoc()["next_id"];
            $stmt->close();

            $stmt = $conn->prepare(
                "INSERT INTO orders
                (order_id, customer_id, store_id, order_date, promotion_id)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "iiisi",
                $order_id,
                $customer_id,
                $store_id,
                $order_date,
                $promotion_id
            );

            if ($stmt->execute()) {
                header("Location: orders.php?status=added");
                exit;
            } else {
                $message = "Could not add order. Please check the selected details.";
                $messageType = "error";
            }

            $stmt->close();
        }
    }
}

if (isset($_GET["status"]) && $_GET["status"] === "added") {
    $message = "Order added successfully!";
}

// Search
$search = trim($_GET["search"] ?? "");

$sql = "SELECT
            o.order_id,
            o.customer_id,
            c.city AS customer_city,
            o.store_id,
            s.city AS store_city,
            o.order_date,
            o.promotion_id
        FROM orders o
        INNER JOIN customers c ON o.customer_id = c.customer_id
        LEFT JOIN stores s ON o.store_id = s.store_id";

if ($search !== "") {
    $sql .= " WHERE CAST(o.order_id AS CHAR) LIKE ?
              OR CAST(o.customer_id AS CHAR) LIKE ?
              OR c.city LIKE ?
              OR CAST(o.store_id AS CHAR) LIKE ?
              OR o.order_date LIKE ?";
}

$sql .= " ORDER BY o.order_id DESC LIMIT 200";

$stmt = $conn->prepare($sql);

if ($search !== "") {
    $term = "%" . $search . "%";
    $stmt->bind_param("sssss", $term, $term, $term, $term, $term);
}

$stmt->execute();
$orders = $stmt->get_result();

// Statistics
$stats = $conn->query("
    SELECT
        COUNT(*) AS total_orders,
        COUNT(DISTINCT customer_id) AS customers_ordered,
        COUNT(DISTINCT store_id) AS active_stores
    FROM orders
")->fetch_assoc();

// Dropdown data
$customers = $conn->query(
    "SELECT customer_id, city FROM customers ORDER BY customer_id DESC LIMIT 500"
);

$stores = $conn->query(
    "SELECT store_id, city FROM stores ORDER BY city, store_id"
);

$promotions = $conn->query(
    "SELECT promotion_id FROM promotions ORDER BY promotion_id DESC"
);

$today = date("Y-m-d");

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Orders | WareCart</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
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
    left: 0;
    top: 0;
    background: #202343;
    padding: 28px 18px;
    color: white;
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 40px;
}

.sidebar a {
    display: block;
    text-decoration: none;
    color: #d9d9eb;
    padding: 13px 15px;
    border-radius: 9px;
    margin-bottom: 8px;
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

.topbar h1 {
    font-size: 27px;
}

.topbar p {
    color: #777991;
    margin-top: 7px;
    font-size: 14px;
}

.user {
    background: white;
    padding: 12px 18px;
    border-radius: 12px;
    font-size: 14px;
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card,
.panel {
    background: white;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 18px rgba(35, 35, 70, 0.05);
}

.stat-card p {
    color: #777991;
    font-size: 14px;
}

.stat-card h2 {
    margin-top: 12px;
    font-size: 28px;
}

.panel {
    margin-bottom: 24px;
}

.panel h2 {
    font-size: 19px;
    margin-bottom: 20px;
}

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(180px, 1fr));
    gap: 17px;
}

label {
    display: block;
    font-size: 13px;
    margin-bottom: 8px;
    font-weight: bold;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #deddec;
    border-radius: 9px;
    outline: none;
    font-size: 14px;
    background: white;
}

input:focus, select:focus {
    border-color: #7773d9;
}

button {
    background: #7773d9;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 9px;
    cursor: pointer;
    font-weight: bold;
}

button:hover {
    background: #625dc5;
}

.submit-row {
    grid-column: 1 / -1;
}

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    background: #e4f7ec;
    color: #187344;
}

.alert.error {
    background: #fde9e9;
    color: #b42323;
}

.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 18px;
}

.search-form input {
    max-width: 350px;
}

.search-form a {
    padding: 12px;
    color: #7773d9;
    text-decoration: none;
    font-size: 14px;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 750px;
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

@media (max-width: 850px) {
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 20px; }
}

@media (max-width: 600px) {
    .sidebar {
        position: static;
        width: 100%;
        height: auto;
    }
    .main { margin-left: 0; padding: 16px; }
    .stats, .form-grid { grid-template-columns: 1fr; }
    .topbar {
        align-items: flex-start;
        flex-direction: column;
    }
    .submit-row { grid-column: auto; }
}
</style>
</head>

<body>

<aside class="sidebar">
    <div class="logo">WareCart</div>
    <a href="dashboard.php">Dashboard</a>
    <a href="products.php">Products</a>
    <a href="inventory.php">Inventory</a>
    <a href="customers.php">Customers</a>
    <a href="orders.php" class="active">Orders</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Orders</h1>
            <p>Manage customer orders in WareCart.</p>
        </div>
        <div class="user">
            Welcome, <?= htmlspecialchars($_SESSION["full_name"] ?? "User") ?>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $messageType === "error" ? "error" : "" ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <p>Total Orders</p>
            <h2><?= number_format((int)$stats["total_orders"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Customers with Orders</p>
            <h2><?= number_format((int)$stats["customers_ordered"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Stores with Orders</p>
            <h2><?= number_format((int)$stats["active_stores"]) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Order</h2>

        <form method="POST" action="orders.php">
            <div class="form-grid">

                <div>
                    <label for="customer_id">Customer *</label>
                    <select name="customer_id" id="customer_id" required>
                        <option value="">Select Customer</option>
                        <?php while ($customer = $customers->fetch_assoc()): ?>
                            <option value="<?= (int)$customer["customer_id"] ?>">
                                Customer #<?= (int)$customer["customer_id"] ?>
                                — <?= htmlspecialchars($customer["city"]) ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label for="store_id">Store (Optional)</label>
                    <select name="store_id" id="store_id">
                        <option value="">Select Store</option>
                        <?php while ($store = $stores->fetch_assoc()): ?>
                            <option value="<?= (int)$store["store_id"] ?>">
                                <?= htmlspecialchars($store["city"]) ?>
                                — Store #<?= (int)$store["store_id"] ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label for="order_date">Order Date *</label>
                    <input
                        type="date"
                        name="order_date"
                        id="order_date"
                        value="<?= htmlspecialchars($today) ?>"
                        max="<?= htmlspecialchars($today) ?>"
                        required
                    >
                </div>

                <div>
                    <label for="promotion_id">Promotion (Optional)</label>
                    <select name="promotion_id" id="promotion_id">
                        <option value="">No Promotion</option>
                        <?php while ($promotion = $promotions->fetch_assoc()): ?>
                            <option value="<?= (int)$promotion["promotion_id"] ?>">
                                Promotion #<?= (int)$promotion["promotion_id"] ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div class="submit-row">
                    <button type="submit" name="add_order">Add Order</button>
                </div>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Order Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search order, customer, city, store..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>
            <?php if ($search !== ""): ?>
                <a href="orders.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Customer</th>
                        <th>Customer City</th>
                        <th>Store</th>
                        <th>Order Date</th>
                        <th>Promotion</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($orders->num_rows > 0): ?>
                        <?php while ($order = $orders->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$order["order_id"] ?></td>
                                <td>#<?= (int)$order["customer_id"] ?></td>
                                <td><?= htmlspecialchars($order["customer_city"]) ?></td>
                                <td>
                                    <?php if ($order["store_id"] !== null): ?>
                                        <?= htmlspecialchars($order["store_city"] ?? "Store") ?>
                                        (#<?= (int)$order["store_id"] ?>)
                                    <?php else: ?>
                                        Not assigned
                                    <?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($order["order_date"]) ?></td>
                                <td>
                                    <?= $order["promotion_id"] !== null
                                        ? "#" . (int)$order["promotion_id"]
                                        : "None" ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6">No orders found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
