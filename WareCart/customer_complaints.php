
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

// Add complaint
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_complaint"])) {

    $customer_input = trim($_POST["customer_id"] ?? "");
    $order_input = trim($_POST["order_id"] ?? "");

    $customer_id = null;
    $order_id = null;

    if ($customer_input !== "") {
        $customer_id = filter_var($customer_input, FILTER_VALIDATE_INT);
    }

    if ($order_input !== "") {
        $order_id = filter_var($order_input, FILTER_VALIDATE_INT);
    }

    $complaint_type = trim($_POST["complaint_type"] ?? "");
    $description = trim($_POST["complaint_description"] ?? "");
    $complaint_date = trim($_POST["complaint_date"] ?? "");
    $status = trim($_POST["status"] ?? "Pending");
    $resolution = trim($_POST["resolution"] ?? "");

    $allowed_statuses = ["Pending", "In Progress", "Resolved", "Closed"];

    if (
        ($customer_input !== "" && ($customer_id === false || $customer_id <= 0)) ||
        ($order_input !== "" && ($order_id === false || $order_id <= 0)) ||
        $complaint_type === "" || strlen($complaint_type) > 100 ||
        $description === "" || strlen($description) > 500 ||
        !in_array($status, $allowed_statuses, true) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/', $complaint_date) ||
        !checkdate(
            (int)substr($complaint_date, 5, 2),
            (int)substr($complaint_date, 8, 2),
            (int)substr($complaint_date, 0, 4)
        ) ||
        strlen($resolution) > 500
    ) {
        $message = "Please check all fields and enter valid information.";
        $error = true;
    } else {

        $valid = true;

        if ($customer_id !== null) {
            $check = $conn->prepare(
                "SELECT customer_id FROM customers WHERE customer_id = ?"
            );
            $check->bind_param("i", $customer_id);
            $check->execute();
            $valid = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$valid) {
                $message = "Customer ID does not exist.";
                $error = true;
            }
        }

        if ($valid && $order_id !== null) {
            $check = $conn->prepare(
                "SELECT order_id FROM orders WHERE order_id = ?"
            );
            $check->bind_param("i", $order_id);
            $check->execute();
            $valid = $check->get_result()->num_rows > 0;
            $check->close();

            if (!$valid) {
                $message = "Order ID does not exist.";
                $error = true;
            }
        }

        if ($valid) {

            if ($resolution === "") {
                $resolution = "Pending";
            }

            $result = $conn->query(
                "SELECT COALESCE(MAX(complaint_id), 0) + 1 AS next_id
                 FROM customer_complaints"
            );

            $complaint_id = (int)$result->fetch_assoc()["next_id"];

            $stmt = $conn->prepare(
                "INSERT INTO customer_complaints
                (complaint_id, customer_id, order_id, complaint_type,
                 complaint_description, complaint_date, status, resolution)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $stmt->bind_param(
                "iiisssss",
                $complaint_id,
                $customer_id,
                $order_id,
                $complaint_type,
                $description,
                $complaint_date,
                $status,
                $resolution
            );

            if ($stmt->execute()) {
                header("Location: customer_complaints.php?status=added");
                exit;
            } else {
                $message = "Unable to add complaint. Please try again.";
                $error = true;
            }

            $stmt->close();
        }
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Customer complaint added successfully!";
}

// Search complaints
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT complaint_id, customer_id, order_id, complaint_type,
                complaint_description, complaint_date, status, resolution
         FROM customer_complaints
         WHERE CAST(complaint_id AS CHAR) LIKE ?
            OR CAST(customer_id AS CHAR) LIKE ?
            OR CAST(order_id AS CHAR) LIKE ?
            OR complaint_type LIKE ?
            OR status LIKE ?
         ORDER BY complaint_id DESC
         LIMIT 200"
    );

    $term = "%" . $search . "%";
    $stmt->bind_param("sssss", $term, $term, $term, $term, $term);

} else {
    $stmt = $conn->prepare(
        "SELECT complaint_id, customer_id, order_id, complaint_type,
                complaint_description, complaint_date, status, resolution
         FROM customer_complaints
         ORDER BY complaint_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$complaints = $stmt->get_result();

// Statistics
$stats = $conn->query(
    "SELECT COUNT(*) AS total,
            SUM(status = 'Pending') AS pending,
            SUM(status = 'Resolved') AS resolved
     FROM customer_complaints"
)->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Customer Complaints | WareCart</title>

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
.stat-card h2 { margin-top: 12px; font-size: 26px; }

.panel { margin-bottom: 24px; }
.panel h2 { font-size: 19px; margin-bottom: 20px; }

.form-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px;
}

.field.full { grid-column: 1 / -1; }

label {
    display: block;
    font-size: 13px;
    font-weight: bold;
    margin-bottom: 8px;
}

input, select, textarea {
    width: 100%;
    padding: 12px;
    border: 1px solid #deddec;
    border-radius: 9px;
    font-size: 14px;
    outline: none;
    font-family: Arial, sans-serif;
    background: white;
}

textarea { resize: vertical; min-height: 85px; }

input:focus, select:focus, textarea:focus {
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
    min-width: 850px;
}

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #eeeeF5;
    font-size: 13px;
    vertical-align: top;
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
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 20px; }
    .stats { grid-template-columns: 1fr 1fr; }
}

@media(max-width: 600px) {
    .sidebar { position: static; width: 100%; height: auto; }
    .main { margin-left: 0; padding: 16px; }
    .form-grid, .stats { grid-template-columns: 1fr; }
    .field.full, .form-button { grid-column: auto; }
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
    <a href="shipments.php">Shipments</a>
    <a href="customer_complaints.php" class="active">Complaints</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Customer Complaints</h1>
            <p class="subtitle">Manage customer feedback and complaint records.</p>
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
            <p>Total Complaints</p>
            <h2><?= number_format((int)$stats["total"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Pending Complaints</p>
            <h2><?= number_format((int)$stats["pending"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Resolved Complaints</p>
            <h2><?= number_format((int)$stats["resolved"]) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Complaint</h2>

        <form method="POST" action="customer_complaints.php">
            <div class="form-grid">

                <div class="field">
                    <label for="customer_id">Customer ID (Optional)</label>
                    <input
                        type="number"
                        id="customer_id"
                        name="customer_id"
                        min="1"
                        placeholder="Enter customer ID"
                    >
                </div>

                <div class="field">
                    <label for="order_id">Order ID (Optional)</label>
                    <input
                        type="number"
                        id="order_id"
                        name="order_id"
                        min="1"
                        placeholder="Enter order ID"
                    >
                </div>

                <div class="field">
                    <label for="complaint_type">Complaint Type</label>
                    <input
                        type="text"
                        id="complaint_type"
                        name="complaint_type"
                        maxlength="100"
                        placeholder="Example: Late Delivery"
                        required
                    >
                </div>

                <div class="field">
                    <label for="complaint_date">Complaint Date</label>
                    <input
                        type="date"
                        id="complaint_date"
                        name="complaint_date"
                        value="<?= date('Y-m-d') ?>"
                        required
                    >
                </div>

                <div class="field full">
                    <label for="complaint_description">Complaint Description</label>
                    <textarea
                        id="complaint_description"
                        name="complaint_description"
                        maxlength="500"
                        placeholder="Describe the complaint..."
                        required
                    ></textarea>
                </div>

                <div class="field">
                    <label for="status">Status</label>
                    <select id="status" name="status" required>
                        <option value="Pending">Pending</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Resolved">Resolved</option>
                        <option value="Closed">Closed</option>
                    </select>
                </div>

                <div class="field">
                    <label for="resolution">Resolution</label>
                    <textarea
                        id="resolution"
                        name="resolution"
                        maxlength="500"
                        placeholder="Enter resolution or leave blank for Pending..."
                    ></textarea>
                </div>

                <div class="form-button">
                    <button type="submit" name="add_complaint">
                        Add Complaint
                    </button>
                </div>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Complaint Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search complaint, customer, order or status..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="customer_complaints.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Customer ID</th>
                        <th>Order ID</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Resolution</th>
                    </tr>
                </thead>

                <tbody>
                <?php if ($complaints->num_rows > 0): ?>
                    <?php while ($row = $complaints->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["complaint_id"] ?></td>
                            <td>
                                <?= $row["customer_id"] === null
                                    ? "Not linked"
                                    : "#" . (int)$row["customer_id"] ?>
                            </td>
                            <td>
                                <?= $row["order_id"] === null
                                    ? "Not linked"
                                    : "#" . (int)$row["order_id"] ?>
                            </td>
                            <td><?= htmlspecialchars($row["complaint_type"]) ?></td>
                            <td><?= htmlspecialchars($row["complaint_description"]) ?></td>
                            <td><?= htmlspecialchars($row["complaint_date"]) ?></td>
                            <td>
                                <span class="status">
                                    <?= htmlspecialchars($row["status"]) ?>
                                </span>
                            </td>
                            <td><?= htmlspecialchars($row["resolution"]) ?></td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8">No complaints found.</td>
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
