
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$messageType = "success";

// Add employee
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_employee"])) {

    $store_id = ($_POST["store_id"] ?? "") === ""
        ? null
        : filter_var($_POST["store_id"], FILTER_VALIDATE_INT);

    $salaryInput = trim($_POST["salary"] ?? "");

    if (
        $salaryInput === "" ||
        !is_numeric($salaryInput) ||
        (float)$salaryInput < 0 ||
        (float)$salaryInput > 99999999.99 ||
        (($store_id !== null) && ($store_id === false || $store_id <= 0))
    ) {
        $message = "Please enter a valid salary and store.";
        $messageType = "error";
    } else {

        // Verify selected store
        $storeExists = true;

        if ($store_id !== null) {
            $check = $conn->prepare(
                "SELECT store_id FROM stores WHERE store_id = ?"
            );
            $check->bind_param("i", $store_id);
            $check->execute();
            $storeExists = $check->get_result()->num_rows > 0;
            $check->close();
        }

        if (!$storeExists) {
            $message = "Selected store does not exist.";
            $messageType = "error";
        } else {

            // Generate next employee ID
            $stmt = $conn->prepare(
                "SELECT COALESCE(MAX(employee_id), 0) + 1 AS next_id
                 FROM employees"
            );
            $stmt->execute();
            $employee_id = (int)$stmt->get_result()->fetch_assoc()["next_id"];
            $stmt->close();

            $salary = (float)$salaryInput;

            $stmt = $conn->prepare(
                "INSERT INTO employees (employee_id, store_id, salary)
                 VALUES (?, ?, ?)"
            );

            $stmt->bind_param("iid", $employee_id, $store_id, $salary);

            if ($stmt->execute()) {
                header("Location: employees.php?status=added");
                exit;
            } else {
                $message = "Unable to add employee. Please try again.";
                $messageType = "error";
            }

            $stmt->close();
        }
    }
}

if (isset($_GET["status"]) && $_GET["status"] === "added") {
    $message = "Employee added successfully!";
}

// Search employees
$search = trim($_GET["search"] ?? "");

$sql = "SELECT
            e.employee_id,
            e.store_id,
            e.salary,
            s.city AS store_city
        FROM employees e
        LEFT JOIN stores s ON e.store_id = s.store_id";

if ($search !== "") {
    $sql .= " WHERE CAST(e.employee_id AS CHAR) LIKE ?
              OR CAST(e.store_id AS CHAR) LIKE ?
              OR s.city LIKE ?";
}

$sql .= " ORDER BY e.employee_id DESC LIMIT 200";

$stmt = $conn->prepare($sql);

if ($search !== "") {
    $term = "%" . $search . "%";
    $stmt->bind_param("sss", $term, $term, $term);
}

$stmt->execute();
$employees = $stmt->get_result();

// Statistics
$stats = $conn->query("
    SELECT
        COUNT(*) AS total_employees,
        COUNT(DISTINCT store_id) AS assigned_stores,
        COALESCE(AVG(salary), 0) AS average_salary,
        COALESCE(SUM(salary), 0) AS total_salary
    FROM employees
")->fetch_assoc();

// Store dropdown
$stores = $conn->query(
    "SELECT store_id, city FROM stores ORDER BY city, store_id"
);

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Employees | WareCart</title>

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
    grid-template-columns: repeat(4, minmax(150px, 1fr));
    gap: 16px;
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
    font-size: 13px;
}

.stat-card h2 {
    margin-top: 12px;
    font-size: 25px;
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
    min-width: 650px;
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

@media (max-width: 1000px) {
    .stats {
        grid-template-columns: repeat(2, 1fr);
    }
}

@media (max-width: 850px) {
    .sidebar { width: 190px; }
    .main { margin-left: 190px; padding: 20px; }
    .form-grid { grid-template-columns: 1fr 1fr; }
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
    <a href="suppliers.php">Suppliers</a>
    <a href="employees.php" class="active">Employees</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Employees</h1>
            <p>Manage employee records and store assignments.</p>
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
            <p>Total Employees</p>
            <h2><?= number_format((int)$stats["total_employees"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Assigned Stores</p>
            <h2><?= number_format((int)$stats["assigned_stores"]) ?></h2>
        </div>

        <div class="stat-card">
            <p>Average Salary</p>
            <h2><?= number_format((float)$stats["average_salary"], 2) ?></h2>
        </div>

        <div class="stat-card">
            <p>Total Salary</p>
            <h2><?= number_format((float)$stats["total_salary"], 2) ?></h2>
        </div>
    </section>

    <section class="panel">
        <h2>+ Add New Employee</h2>

        <form method="POST" action="employees.php">
            <div class="form-grid">

                <div>
                    <label for="store_id">Assigned Store (Optional)</label>
                    <select name="store_id" id="store_id">
                        <option value="">No Store Assigned</option>

                        <?php while ($store = $stores->fetch_assoc()): ?>
                            <option value="<?= (int)$store["store_id"] ?>">
                                <?= htmlspecialchars($store["city"]) ?>
                                — Store #<?= (int)$store["store_id"] ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <div>
                    <label for="salary">Salary</label>
                    <input
                        type="number"
                        id="salary"
                        name="salary"
                        min="0"
                        max="99999999.99"
                        step="0.01"
                        placeholder="Enter salary"
                        required
                    >
                </div>

                <button type="submit" name="add_employee">
                    Add Employee
                </button>

            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Employee Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search employee ID, store or city..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>

            <?php if ($search !== ""): ?>
                <a href="employees.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Store</th>
                        <th>City</th>
                        <th>Salary</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if ($employees->num_rows > 0): ?>
                        <?php while ($employee = $employees->fetch_assoc()): ?>
                            <tr>
                                <td>#<?= (int)$employee["employee_id"] ?></td>
                                <td>
                                    <?= $employee["store_id"] !== null
                                        ? "#" . (int)$employee["store_id"]
                                        : "Not assigned" ?>
                                </td>
                                <td>
                                    <?= htmlspecialchars($employee["store_city"] ?? "—") ?>
                                </td>
                                <td>
                                    <?= number_format((float)$employee["salary"], 2) ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4">No employees found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</main>

</body>
</html>
