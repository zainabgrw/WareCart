
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

// Add new order item
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_item"])) {

    $order_id = filter_var($_POST["order_id"] ?? "", FILTER_VALIDATE_INT);
    $product_id = filter_var($_POST["product_id"] ?? "", FILTER_VALIDATE_INT);
    $qty = filter_var($_POST["qty"] ?? "", FILTER_VALIDATE_INT);
    $price = $_POST["price"] ?? "";

    if (
        $order_id === false || $order_id <= 0 ||
        $product_id === false || $product_id <= 0 ||
        $qty === false || $qty <= 0 ||
        !is_numeric($price) || (float)$price < 0
    ) {
        $message = "Please enter valid order, product, quantity and price.";
        $error = true;
    } else {

        // Verify order
        $check = $conn->prepare(
            "SELECT order_id FROM orders WHERE order_id = ?"
        );
        $check->bind_param("i", $order_id);
        $check->execute();
        $order_exists = $check->get_result()->num_rows > 0;
        $check->close();

        // Verify product
        $check = $conn->prepare(
            "SELECT product_id FROM products WHERE product_id = ?"
        );
        $check->bind_param("i", $product_id);
        $check->execute();
        $product_exists = $check->get_result()->num_rows > 0;
        $check->close();

        if (!$order_exists) {
            $message = "Order ID does not exist.";
            $error = true;
        } elseif (!$product_exists) {
            $message = "Product ID does not exist.";
            $error = true;
        } else {

            $result = $conn->query(
                "SELECT COALESCE(MAX(order_item_id), 0) + 1 AS next_id
                 FROM order_items"
            );

            $new_id = (int)$result->fetch_assoc()["next_id"];
            $price = (float)$price;

            $stmt = $conn->prepare(
                "INSERT INTO order_items
                (order_item_id, order_id, product_id, qty, price)
                VALUES (?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "iiiid",
                $new_id,
                $order_id,
                $product_id,
                $qty,
                $price
            );

            if ($stmt->execute()) {
                header("Location: order_items.php?status=added");
                exit;
            } else {
                $message = "Unable to add order item. Please try again.";
                $error = true;
            }

            $stmt->close();
        }
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Order item added successfully!";
}

// Search
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT order_item_id, order_id, product_id, qty, price
         FROM order_items
         WHERE CAST(order_item_id AS CHAR) LIKE ?
            OR CAST(order_id AS CHAR) LIKE ?
            OR CAST(product_id AS CHAR) LIKE ?
         ORDER BY order_item_id DESC
         LIMIT 200"
    );

    $term = "%" . $search . "%";
    $stmt->bind_param("sss", $term, $term, $term);

} else {
    $stmt = $conn->prepare(
        "SELECT order_item_id, order_id, product_id, qty, price
         FROM order_items
         ORDER BY order_item_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$items = $stmt->get_result();

// Statistics
$stats = $conn->query(
    "SELECT COUNT(*) AS total_items,
            COALESCE(SUM(qty), 0) AS total_quantity,
            COALESCE(SUM(qty * price), 0) AS total_value
     FROM order_items"
)->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Order Items | WareCart</title>

<style>
* { box-sizing: border-box; margin: 0; padding: 0; }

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

.sidebar a:hover, .sidebar a.active {
    background: #7773d9;
    color: white;
}

.main { margin-left: 240px; padding: 32px; }

.topbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 15px;
    margin-bottom: 28px;
}

h1 { font-size: 27px; }
.subtitle { color: #777991; margin-top: 7px; font-size: 14px; }

.user, .panel, .stat-card {
    background: white;
    border-radius: 15px;
    padding: 22px;
    box-shadow: 0 4px 18px rgba(35,35,70,.05);
}

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}

.stat-card p { color: #777991; font-size: 14px; }
.stat-card h2 { margin-top: 12px; font-size: 25px; }

.panel { margin-bottom: 24px; }
.panel h2 { font-size: 19px; margin-bottom: 20px; }

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #deddec;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
}

input:focus { border-color: #7773d9; }

button {
    background: #7773d9;
    color: white;
    border: none;
    padding: 13px 20px;
    border-radius: 9px;
    cursor: pointer;
    font-weight: bold;
}

button:hover { background: #625dc5; }

.form-button { grid-column: 1 / -1; }

.alert {
    padding: 13px 16px;
    border-radius: 9px;
    margin-bottom: 20px;
    background: #e4f7ec;
    color: #187344;
}

.alert.error { background: #fde9e9; color: #b42323; }

.search-form {
    display: flex;
    gap: 10px;
    margin-bottom: 18px;
}

.search-form input { max-width: 350px; }

.search-form a {
    padding: 12px;
    color: #7773d9;
    text-decoration: none;
}

.table-wrap { overflow-x: auto; }

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 650px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #eeeeF5;
    font-size: 13px;
}

th { color: #777991; background: #fafaff; }

@media(max-width: 850px) {
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 20px; }
    .stats { grid-template-columns: 1fr 1fr; }
}

@media(max-width: 600px) {
    .sidebar { position: static; width: 100%; height: auto; }
    .main { margin-left: 0; padding: 16px; }
    .form-grid, .stats { grid-template-columns: 1fr; }
    .form-button { grid-column: auto; }
    .topbar { align-items: flex-start; flex-direction: column; }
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
    <a href="order_items.php" class="active">Order Items</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="promotions.php">Promotions</a>
    <a href="payments.php">Payments</a>
    <a href="returns.php">Returns</a>
    <a href="shipments.php">Shipments</a>
    <a href="customer_complaints.php">Complaints</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Order Items</h1>
            <p class="subtitle">Manage products and quantities linked to customer orders.</p>
        </div>

        <div class="user">
            Welcome, <?= htmlspecialchars($_SESSION["full_name"] ?? "User") ?>
        </div>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert <?= $error ? "error" : "" ?>">
            <?= htmlspecialchars($message) ?>
        </div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat-card">
            <p>Total Order Items</p>
            <h2><?= number_format((int)$stats["total_items"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Quantity</p>
            <h2><?= number_format((int)$stats["total_quantity"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Item Value</p>
            <h2><?= number_format((float)$stats["total_value"], 2) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Order Item</h2>

        <form method="POST" action="order_items.php">
            <div class="form-grid">

                <div>
                    <label for="order_id">Order ID</label>
                    <input type="number" id="order_id" name="order_id"
                           min="1" placeholder="Enter existing order ID" required>
                </div>

                <div>
                    <label for="product_id">Product ID</label>
                    <input type="number" id="product_id" name="product_id"
                           min="1" placeholder="Enter existing product ID" required>
                </div>

                <div>
                    <label for="qty">Quantity</label>
                    <input type="number" id="qty" name="qty"
                           min="1" placeholder="Enter quantity" required>
                </div>

                <div>
                    <label for="price">Unit Price</label>
                    <input type="number" id="price" name="price"
                           min="0" step="0.01" placeholder="Enter unit price" required>
                </div>

                <div class="form-button">
                    <button type="submit" name="add_item">Add Order Item</button>
                </div>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Order Item Records</h2>

        <form method="GET" class="search-form">
            <input type="text" name="search"
                   placeholder="Search item, order or product ID..."
                   value="<?= htmlspecialchars($search) ?>">
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="order_items.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Item ID</th>
                        <th>Order ID</th>
                        <th>Product ID</th>
                        <th>Quantity</th>
                        <th>Unit Price</th>
                        <th>Line Total</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($items->num_rows > 0): ?>
                    <?php while ($row = $items->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["order_item_id"] ?></td>
                            <td><?= $row["order_id"] === null ? "Not linked" : "#" . (int)$row["order_id"] ?></td>
                            <td><?= $row["product_id"] === null ? "Not linked" : "#" . (int)$row["product_id"] ?></td>
                            <td><?= number_format((int)$row["qty"]) ?></td>
                            <td><?= number_format((float)$row["price"], 2) ?></td>
                            <td><?= number_format((int)$row["qty"] * (float)$row["price"], 2) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6">No order items found.</td>
                    </tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>
</body>
</html>

<?php
$stmt->close();
$conn->close();
?>

