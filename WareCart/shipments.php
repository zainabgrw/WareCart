
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_shipment"])) {

    $order_input = trim($_POST["order_id"] ?? "");
    $status = trim($_POST["status"] ?? "");

    $order_id = null;

    if ($order_input !== "") {
        $order_id = filter_var($order_input, FILTER_VALIDATE_INT);
    }

    if (
        $status === "" || strlen($status) > 100 ||
        ($order_input !== "" &&
            ($order_id === false || $order_id <= 0))
    ) {
        $message = "Please enter a valid order ID and shipment status.";
        $error = true;
    } else {

        $validOrder = true;

        if ($order_id !== null) {
            $check = $conn->prepare(
                "SELECT order_id FROM orders WHERE order_id = ?"
            );
            $check->bind_param("i", $order_id);
            $check->execute();
            $validOrder = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$validOrder) {
                $message = "This order does not exist.";
                $error = true;
            }
        }

        if ($validOrder) {
            $result = $conn->query(
                "SELECT COALESCE(MAX(shipment_id), 0) + 1 AS next_id
                 FROM shipments"
            );

            $shipment_id = (int)$result->fetch_assoc()["next_id"];

            $stmt = $conn->prepare(
                "INSERT INTO shipments (shipment_id, order_id, status)
                 VALUES (?, ?, ?)"
            );

            $stmt->bind_param("iis", $shipment_id, $order_id, $status);

            if ($stmt->execute()) {
                header("Location: shipments.php?status=added");
                exit;
            } else {
                $message = "Unable to add shipment. Please try again.";
                $error = true;
            }

            $stmt->close();
        }
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Shipment added successfully!";
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT shipment_id, order_id, status
         FROM shipments
         WHERE CAST(shipment_id AS CHAR) LIKE ?
            OR CAST(order_id AS CHAR) LIKE ?
            OR status LIKE ?
         ORDER BY shipment_id DESC
         LIMIT 200"
    );

    $term = "%" . $search . "%";
    $stmt->bind_param("sss", $term, $term, $term);

} else {
    $stmt = $conn->prepare(
        "SELECT shipment_id, order_id, status
         FROM shipments
         ORDER BY shipment_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$shipments = $stmt->get_result();

$stats = $conn->query(
    "SELECT COUNT(*) AS total_shipments FROM shipments"
)->fetch_assoc();

$total_orders = $conn->query(
    "SELECT COUNT(*) AS total FROM orders"
)->fetch_assoc()["total"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Shipments | WareCart</title>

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
}

.logo {
    font-size: 25px;
    font-weight: bold;
    margin-bottom: 40px;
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

.stat-card { margin-bottom: 24px; }
.stat-card p { color: #777991; font-size: 14px; }
.stat-card h2 { margin-top: 12px; font-size: 28px; }

.panel { margin-bottom: 24px; }
.panel h2 { font-size: 19px; margin-bottom: 20px; }

.form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr auto;
    gap: 15px;
    align-items: end;
}

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

input, select {
    width: 100%;
    padding: 12px;
    border: 1px solid #deddec;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
    background: white;
}

input:focus, select:focus { border-color: #7773d9; }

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
.search-form a { padding: 12px; color: #7773d9; text-decoration: none; }

.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; min-width: 400px; }

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #eeeeF5;
    font-size: 13px;
}

th { color: #777991; background: #fafaff; }

.status {
    display: inline-block;
    padding: 6px 10px;
    border-radius: 20px;
    background: #eeedff;
    color: #625dc5;
    font-size: 12px;
}

@media(max-width: 850px) {
    .form-grid { grid-template-columns: 1fr 1fr; }
}

@media(max-width: 600px) {
    .sidebar { position: static; width: 100%; height: auto; }
    .main { margin-left: 0; padding: 16px; }
    .form-grid { grid-template-columns: 1fr; }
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
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="promotions.php">Promotions</a>
    <a href="payments.php">Payments</a>
    <a href="returns.php">Returns</a>
    <a href="shipments.php" class="active">Shipments</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Shipments</h1>
            <p>Track and manage order shipments.</p>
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

    <section class="stat-card">
        <p>Total Shipments</p>
        <h2><?= number_format((int)$stats["total_shipments"]) ?></h2>
    </section>

    <section class="panel">
        <h2>+ Add New Shipment</h2>

        <form method="POST" action="shipments.php">
            <div class="form-grid">
                <div>
                    <label for="order_id">Order ID (Optional)</label>
                    <input
                        type="number"
                        id="order_id"
                        name="order_id"
                        min="1"
                        placeholder="Enter existing order ID"
                    >
                    <small><?= number_format((int)$total_orders) ?> orders available</small>
                </div>

                <div>
                    <label for="status">Shipment Status</label>
                    <select id="status" name="status" required>
                        <option value="">Select status</option>
                        <option value="Pending">Pending</option>
                        <option value="Processing">Processing</option>
                        <option value="Shipped">Shipped</option>
                        <option value="In Transit">In Transit</option>
                        <option value="Delivered">Delivered</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>

                <button type="submit" name="add_shipment">
                    Add Shipment
                </button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Shipment Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search shipment ID, order ID or status..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="shipments.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Shipment ID</th>
                        <th>Order ID</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($shipments->num_rows > 0): ?>
                    <?php while ($row = $shipments->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["shipment_id"] ?></td>
                            <td>
                                <?= $row["order_id"] === null
                                    ? "Not linked"
                                    : "#" . (int)$row["order_id"] ?>
                            </td>
                            <td>
                                <span class="status">
                                    <?= htmlspecialchars($row["status"]) ?>
                                </span>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="3">No shipment records found.</td></tr>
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
