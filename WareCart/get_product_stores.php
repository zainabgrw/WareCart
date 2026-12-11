
<?php
session_start();

header("Content-Type: application/json");

if (!isset($_SESSION["user_id"])) {
    http_response_code(401);
    echo json_encode([]);
    exit;
}

require_once __DIR__ . "/config/database.php";

$product_id = (int)($_GET["product_id"] ?? 0);

if ($product_id <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $conn->prepare(
    "SELECT
        s.store_id,
        s.city,
        COALESCE(i.stock_quantity, 0) AS stock_quantity,
        i.inventory_id
     FROM stores s
     LEFT JOIN inventory i
        ON i.store_id = s.store_id
        AND i.product_id = ?
     ORDER BY s.city, s.store_id"
);

$stmt->bind_param("i", $product_id);
$stmt->execute();

$result = $stmt->get_result();
$stores = [];

while ($row = $result->fetch_assoc()) {
    $stores[] = [
        "store_id" => (int)$row["store_id"],
        "city" => $row["city"],
        "stock_quantity" => (int)$row["stock_quantity"],
        "has_inventory" => !empty($row["inventory_id"])
    ];
}

echo json_encode($stores);

$stmt->close();
$conn->close();
?>
