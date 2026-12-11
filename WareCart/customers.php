
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "success";

// Add new customer
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_customer"])) {

    $city = trim($_POST["city"] ?? "");
    $signup_date = $_POST["signup_date"] ?? "";

    if ($city === "" || $signup_date === "") {
        $message = "Please fill in all fields.";
        $messageType = "error";
    } else {
        $stmt = $conn->prepare(
            "SELECT COALESCE(MAX(customer_id), 0) + 1 AS next_id FROM customers"
        );
        $stmt->execute();
        $next_id = (int)$stmt->get_result()->fetch_assoc()["next_id"];
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO customers (customer_id, city, signup_date) VALUES (?, ?, ?)"
        );
        $stmt->bind_param("iss", $next_id, $city, $signup_date);

        if ($stmt->execute()) {
            header("Location: customers.php?status=added");
            exit;
        } else {
            $message = "Unable to add customer. Please try again.";
            $messageType = "error";
        }

        $stmt->close();
    }
}

// Success message
if (isset($_GET["status"]) && $_GET["status"] === "added") {
    $message = "Customer added successfully!";
}

// Search customers
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT customer_id, city, signup_date
         FROM customers
         WHERE city LIKE ? OR CAST(customer_id AS CHAR) LIKE ?
         ORDER BY customer_id DESC
         LIMIT 200"
    );
    $term = "%" . $search . "%";
    $stmt->bind_param("ss", $term, $term);
} else {
    $stmt = $conn->prepare(
        "SELECT customer_id, city, signup_date
         FROM customers
         ORDER BY customer_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$customers = $stmt->get_result();

// Dashboard statistics
$stats = $conn->query("
    SELECT
        COUNT(*) AS total_customers,
        COUNT(DISTINCT city) AS total_cities
    FROM customers
")->fetch_assoc();

$today = date("Y-m-d");
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Customers | WareCart</title>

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
    margin-bottom: 28px;
    gap: 15px;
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
    grid-template-columns: repeat(2, minmax(180px, 1fr));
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
    grid-template-columns: 1fr 1fr auto;
    gap: 15px;
    align-items: end;
}

label {
    display: block;
    font-size: 13px;
    margin-bottom: 8px;
    font-weight: bold;
}

input {
    width: 100%;
    padding: 12px;
    border: 1px solid #deddec;
    border-radius: 9px;
    outline: none;
    font-size: 14px;
}

input:focus {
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

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    min-width: 500px;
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

td {
    color: #353650;
}

@media (max-width: 850px) {
    .sidebar {
        width: 190px;
    }
    .main {
        margin-left: 190px;
        padding: 20px;
    }
    .form-grid {
        grid-template-columns: 1fr;
    }
}

@media (max-width: 600px) {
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
    <a href="customers.php" class="active">Customers</a>
    <a href="orders.php">Orders</a>
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Customers</h1>
            <p>Manage your WareCart customer records.</p>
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
            <p>Total Customers</p>
            <h2><?= number_format((int)$stats["total_customers"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Registered Cities</p>
            <h2><?= number_format((int)$stats["total_cities"]) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Customer</h2>

        <form method="POST" action="customers.php">
            <div class="form-grid">

                <div>
                    <label for="city">Customer City</label>
                    <input
                        type="text"
                        id="city"
                        name="city"
                        maxlength="100"
                        placeholder="Enter city"
                        required
                    >
                </div>

                <div>
                    <label for="signup_date">Signup Date</label>
                    <input
                        type="date"
                        id="signup_date"
                        name="signup_date"
                        value="<?= htmlspecialchars($today) ?>"
                        max="<?= htmlspecialchars($today) ?>"
                        required
                    >
                </div>

                <button type="submit" name="add_customer">
                    Add Customer
                </button>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Customer Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search by customer ID or city..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>
            <?php if ($search !== ""): ?>
                <a href="customers.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Customer ID</th>
                        <th>City</th>
                        <th>Signup Date</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($customers->num_rows > 0): ?>
                        <?php while ($customer = $customers->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$customer["customer_id"] ?></td>
                                <td><?= htmlspecialchars($customer["city"]) ?></td>
                                <td><?= htmlspecialchars($customer["signup_date"]) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="3">No customers found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
