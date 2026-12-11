
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "success";

// Add supplier
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_supplier"])) {

    $country = trim($_POST["country"] ?? "");

    if ($country === "" || strlen($country) > 100) {
        $message = "Please enter a valid country name.";
        $messageType = "error";
    } else {

        $stmt = $conn->prepare(
            "SELECT COALESCE(MAX(supplier_id), 0) + 1 AS next_id FROM suppliers"
        );
        $stmt->execute();
        $supplier_id = (int)$stmt->get_result()->fetch_assoc()["next_id"];
        $stmt->close();

        $stmt = $conn->prepare(
            "INSERT INTO suppliers (supplier_id, country) VALUES (?, ?)"
        );
        $stmt->bind_param("is", $supplier_id, $country);

        if ($stmt->execute()) {
            header("Location: suppliers.php?status=added");
            exit;
        } else {
            $message = "Unable to add supplier. Please try again.";
            $messageType = "error";
        }

        $stmt->close();
    }
}

if (isset($_GET["status"]) && $_GET["status"] === "added") {
    $message = "Supplier added successfully!";
}

// Search suppliers
$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT supplier_id, country
         FROM suppliers
         WHERE country LIKE ? OR CAST(supplier_id AS CHAR) LIKE ?
         ORDER BY supplier_id DESC
         LIMIT 200"
    );
    $term = "%" . $search . "%";
    $stmt->bind_param("ss", $term, $term);
} else {
    $stmt = $conn->prepare(
        "SELECT supplier_id, country
         FROM suppliers
         ORDER BY supplier_id DESC
         LIMIT 200"
    );
}

$stmt->execute();
$suppliers = $stmt->get_result();

// Statistics
$stats = $conn->query("
    SELECT
        COUNT(*) AS total_suppliers,
        COUNT(DISTINCT country) AS total_countries
    FROM suppliers
")->fetch_assoc();

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Suppliers | WareCart</title>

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
    grid-template-columns: repeat(2, minmax(180px, 1fr));
    gap: 18px;
    margin-bottom: 25px;
}

.stat-card, .panel {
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
    grid-template-columns: 1fr auto;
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
    min-width: 450px;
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
    <a href="orders.php">Orders</a>
    <a href="suppliers.php" class="active">Suppliers</a>
    <a href="employees.php">Employees</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Suppliers</h1>
            <p>Manage your WareCart supplier records.</p>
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
            <p>Total Suppliers</p>
            <h2><?= number_format((int)$stats["total_suppliers"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Countries</p>
            <h2><?= number_format((int)$stats["total_countries"]) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Supplier</h2>

        <form method="POST" action="suppliers.php">
            <div class="form-grid">
                <div>
                    <label for="country">Supplier Country</label>
                    <input
                        type="text"
                        id="country"
                        name="country"
                        maxlength="100"
                        placeholder="Enter supplier country"
                        required
                    >
                </div>

                <button type="submit" name="add_supplier">
                    Add Supplier
                </button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Supplier Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search by supplier ID or country..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="suppliers.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Supplier ID</th>
                        <th>Country</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($suppliers->num_rows > 0): ?>
                        <?php while ($supplier = $suppliers->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$supplier["supplier_id"] ?></td>
                                <td><?= htmlspecialchars($supplier["country"]) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="2">No suppliers found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
