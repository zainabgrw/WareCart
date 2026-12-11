
<?php
session_start();

if (!isset($_SESSION["user_id"])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/config/database.php";

$message = "";
$error = false;

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_promotion"])) {
    $discount = filter_var($_POST["discount"] ?? "", FILTER_VALIDATE_FLOAT);

    if ($discount === false || $discount < 0 || $discount > 100) {
        $message = "Discount must be between 0 and 100.";
        $error = true;
    } else {
        $result = $conn->query(
            "SELECT COALESCE(MAX(promotion_id), 0) + 1 AS next_id FROM promotions"
        );
        $promotion_id = (int)$result->fetch_assoc()["next_id"];

        $stmt = $conn->prepare(
            "INSERT INTO promotions (promotion_id, discount) VALUES (?, ?)"
        );
        $stmt->bind_param("id", $promotion_id, $discount);

        if ($stmt->execute()) {
            header("Location: promotions.php?status=added");
            exit;
        } else {
            $message = "Unable to add promotion.";
            $error = true;
        }
        $stmt->close();
    }
}

if (($_GET["status"] ?? "") === "added") {
    $message = "Promotion added successfully!";
}

$search = trim($_GET["search"] ?? "");

if ($search !== "") {
    $stmt = $conn->prepare(
        "SELECT promotion_id, discount FROM promotions
         WHERE CAST(promotion_id AS CHAR) LIKE ?
         ORDER BY promotion_id DESC LIMIT 200"
    );
    $term = "%" . $search . "%";
    $stmt->bind_param("s", $term);
} else {
    $stmt = $conn->prepare(
        "SELECT promotion_id, discount FROM promotions
         ORDER BY promotion_id DESC LIMIT 200"
    );
}

$stmt->execute();
$promotions = $stmt->get_result();

$stats = $conn->query(
    "SELECT COUNT(*) AS total FROM promotions"
)->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Promotions | WareCart</title>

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

.logo { font-size: 25px; font-weight: bold; margin-bottom: 40px; }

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
    margin-bottom: 28px;
    gap: 15px;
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
    grid-template-columns: 1fr auto;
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

.search-form { display: flex; gap: 10px; margin-bottom: 18px; }
.search-form input { max-width: 350px; }
.search-form a { padding: 12px; color: #7773d9; text-decoration: none; }

.table-wrap { overflow-x: auto; }
table { width: 100%; border-collapse: collapse; min-width: 350px; }

th, td {
    padding: 14px 12px;
    text-align: left;
    border-bottom: 1px solid #eeeeF5;
    font-size: 13px;
}

th { color: #777991; background: #fafaff; }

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
    <a href="promotions.php" class="active">Promotions</a>
    <a href="logout.php">Logout</a>
</aside>

<main class="main">

    <div class="topbar">
        <div>
            <h1>Promotions</h1>
            <p>Manage discounts for your store.</p>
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
        <p>Total Promotions</p>
        <h2><?= number_format((int)$stats["total"]) ?></h2>
    </section>

    <section class="panel">
        <h2>+ Add New Promotion</h2>

        <form method="POST" action="promotions.php">
            <div class="form-grid">
                <div>
                    <label for="discount">Discount Percentage (%)</label>
                    <input
                        type="number"
                        id="discount"
                        name="discount"
                        min="0"
                        max="100"
                        step="0.01"
                        placeholder="Example: 15.50"
                        required
                    >
                </div>
                <button type="submit" name="add_promotion">
                    Add Promotion
                </button>
            </div>
        </form>
    </section>

    <section class="panel">
        <h2>Promotion Records</h2>

        <form method="GET" class="search-form">
            <input
                type="text"
                name="search"
                placeholder="Search by promotion ID..."
                value="<?= htmlspecialchars($search) ?>"
            >
            <button type="submit">Search</button>
            <?php if ($search !== ""): ?>
                <a href="promotions.php">Clear</a>
            <?php endif; ?>
        </form>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th>Promotion ID</th>
                        <th>Discount</th>
                    </tr>
                </thead>
                <tbody>
                <?php if ($promotions->num_rows > 0): ?>
                    <?php while ($row = $promotions->fetch_assoc()): ?>
                        <tr>
                            <td>#<?= (int)$row["promotion_id"] ?></td>
                            <td><?= number_format((float)$row["discount"], 2) ?>%</td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr><td colspan="2">No promotions found.</td></tr>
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
