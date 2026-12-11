
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_return"])) {

    $item_input = trim($_POST["order_item_id"] ?? "");
    $refund = filter_var($_POST["refund"] ?? "", FILTER_VALIDATE_FLOAT);

    $order_item_id = null;

    if ($item_input !== "") {
        $order_item_id = filter_var($item_input, FILTER_VALIDATE_INT);
    }

    if (
        $refund === false || $refund < 0 ||
        ($item_input !== "" &&
            ($order_item_id === false || $order_item_id <= 0))
    ) {
        $message = "Please enter a valid order item ID and refund amount.";
        $error = true;
    } else {

        $validItem = true;

        if ($order_item_id !== null) {
            $check = $conn->prepare(
                "SELECT order_item_id FROM order_items WHERE order_item_id = ?"
            );
            $check->bind_param("i", $order_item_id);
            $check->execute();
            $validItem = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$validItem) {
                $message = "This order item does not exist.";
                $error = true;
            }
        }

        if ($validItem) {
            $result = $conn->query(
                "SELECT COALESCE(MAX(return_id), 0) + 1 AS next_id
                 FROM returns"
            );

            $return_id = (int)$result->fetch_assoc()["next_id"];

            $stmt = $conn->prepare(
                "INSERT INTO returns (return_id, order_item_id, refund)
                 VALUES (?, ?, ?)"
            );

            $stmt->bind_param("iid", $return_id, $order_item_id, $refund);

            if ($stmt->execute()) {
                header("Location: returns.php?status=added");
                exit;
            } else {
                $message = "Unable to add return. Please try again.";
                $error = true;
            }

            $stmt->close();
        }
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Return record added successfully!";
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT return_id, order_item_id, refund
         FROM returns
         WHERE CAST(return_id AS CHAR) LIKE ?
            OR CAST(order_item_id AS CHAR) LIKE ?
         ORDER BY return_id DESC
         LIMIT 200"
    );

    $term = "%" . $search . "%";
    $stmt->bind_param("ss", $term, $term);
} else {
    $stmt = $conn->prepare(
        "SELECT return_id, order_item_id, refund
         FROM returns
         ORDER BY return_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$returns = $stmt->get_result();

$stats = $conn->query(
    "SELECT COUNT(*) AS total_returns,
            COALESCE(SUM(refund), 0) AS total_refund
     FROM returns"
)->fetch_assoc();

$total_items = $conn->query(
    "SELECT COUNT(*) AS total FROM order_items"
)->fetch_assoc()["total"];
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Returns | WareCart</title>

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

.stats {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 18px;
    margin-bottom: 24px;
}

.stat-card p { color: #777991; font-size: 14px; }
.stat-card h2 { margin-top: 12px; font-size: 26px; }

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

@media(max-width: 850px) {
    .form-grid { grid-template-columns: 1fr 1fr; }
}

@media(max-width: 600px) {
    .sidebar { position: static; width: 100%; height: auto; }
    .main { margin-left: 0; padding: 16px; }
    .form-grid, .stats { grid-template-columns: 1fr; }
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
    <a href="returns.php" class="active">Returns</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Returns</h1>
            <p>Manage returned order items and refunds.</p>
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
            <p>Total Returns</p>
            <h2><?= number_format((int)$stats["total_returns"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Refund Amount</p>
            <h2><?= number_format((float)$stats["total_refund"], 2) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Return</h2>

        <form method="POST" action="returns.php">
            <div class="form-grid">
                <div>
                    <label for="order_item_id">Order Item ID (Optional)</label>
                    <input
                        type="number"
                        id="order_item_id"
                        name="order_item_id"
                        min="1"
                        placeholder="Enter existing order item ID"
                    >
                    <small><?= number_format((int)$total_items) ?> order items available</small>
                </div>

                <div>
                    <label for="refund">Refund Amount</label>
                    <input
                        type="number"
                        id="refund"
                        name="refund"
                        min="0"
                        step="0.01"
                        placeholder="Enter refund amount"
                        required
                    >
                </div>

                <button type="submit" name="add_return">
                    Add Return
                </button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Return Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search return ID or order item ID..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="returns.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Return ID</th>
                        <th>Order Item ID</th>
                        <th>Refund Amount</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($returns->num_rows > 0): ?>
                    <?php while ($row = $returns->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["return_id"] ?></td>
                            <td>
                                <?= $row["order_item_id"] === null
                                    ? "Not linked"
                                    : "#" . (int)$row["order_item_id"] ?>
                            </td>
                            <td><?= number_format((float)$row["refund"], 2) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="3">No return records found.</td></tr>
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
