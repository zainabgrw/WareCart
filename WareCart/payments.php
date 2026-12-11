
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_payment"])) {

    $order_input = trim($_POST["order_id"] ?? "");
    $amount = filter_var($_POST["amount"] ?? "", FILTER_VALIDATE_FLOAT);

    $order_id = null;

    if ($order_input !== "") {
        $order_id = filter_var($order_input, FILTER_VALIDATE_INT);
    }

    if (
        $amount === false || $amount < 0 ||
        ($order_input !== "" && ($order_id === false || $order_id <= 0))
    ) {
        $message = "Please enter a valid order ID and amount.";
        $error = true;
    } else {

        if ($order_id !== null) {
            $check = $conn->prepare(
                "SELECT order_id FROM orders WHERE order_id = ?"
            );
            $check->bind_param("i", $order_id);
            $check->execute();
            $validOrder = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$validOrder) {
                $message = "Selected order does not exist.";
                $error = true;
            }
        } else {
            $validOrder = true;
        }

        if ($validOrder) {
            $result = $conn->query(
                "SELECT COALESCE(MAX(payment_id), 0) + 1 AS next_id
                 FROM payments"
            );

            $payment_id = (int)$result->fetch_assoc()["next_id"];

            $stmt = $conn->prepare(
                "INSERT INTO payments (payment_id, order_id, amount)
                 VALUES (?, ?, ?)"
            );

            $stmt->bind_param("iid", $payment_id, $order_id, $amount);

            if ($stmt->execute()) {
                header("Location: payments.php?status=added");
                exit;
            } else {
                $message = "Unable to add payment. Please try again.";
                $error = true;
            }

            $stmt->close();
        }
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Payment added successfully!";
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT p.payment_id, p.order_id, p.amount
         FROM payments p
         WHERE CAST(p.payment_id AS CHAR) LIKE ?
            OR CAST(p.order_id AS CHAR) LIKE ?
         ORDER BY p.payment_id DESC
         LIMIT 200"
    );

    $term = "%" . $search . "%";
    $stmt->bind_param("ss", $term, $term);

} else {
    $stmt = $conn->prepare(
        "SELECT payment_id, order_id, amount
         FROM payments
         ORDER BY payment_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$payments = $stmt->get_result();

$stats = $conn->query(
    "SELECT COUNT(*) AS total_payments,
            COALESCE(SUM(amount), 0) AS total_amount
     FROM payments"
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
<title>Payments | WareCart</title>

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
    <a href="payments.php" class="active">Payments</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Payments</h1>
            <p>Manage and view order payments.</p>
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
            <p>Total Payments</p>
            <h2><?= number_format((int)$stats["total_payments"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Payment Amount</p>
            <h2><?= number_format((float)$stats["total_amount"], 2) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Payment</h2>

        <form method="POST" action="payments.php">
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
                    <small><?= number_format((int)$total_orders) ?> orders available in database</small>
                </div>

                <div>
                    <label for="amount">Payment Amount</label>
                    <input
                        type="number"
                        id="amount"
                        name="amount"
                        min="0"
                        step="0.01"
                        placeholder="Enter amount"
                        required
                    >
                </div>

                <button type="submit" name="add_payment">
                    Add Payment
                </button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Payment Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search payment ID or order ID..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="payments.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Payment ID</th>
                        <th>Order ID</th>
                        <th>Amount</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($payments->num_rows > 0): ?>
                    <?php while ($row = $payments->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["payment_id"] ?></td>
                            <td>
                                <?= $row["order_id"] === null
                                    ? "Not linked"
                                    : "#" . (int)$row["order_id"] ?>
                            </td>
                            <td><?= number_format((float)$row["amount"], 2) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="3">No payment records found.</td></tr>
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
