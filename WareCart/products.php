<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/config/database.php';

$message = '';
$messageType = 'success';
$showForm = false;
$editProduct = null;

/* -------------------- Helpers -------------------- */
function h($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirectProducts(string $query = ''): void {
    header('Location: products.php' . ($query !== '' ? '?' . $query : ''));
    exit;
}

/* -------------------- Filters and pagination -------------------- */
$search = trim($_GET['search'] ?? '');
$filterCategory = trim($_GET['category_id'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 50;
$offset = ($page - 1) * $perPage;

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    if (ctype_digit($search)) {
        $where[] = '(p.product_name LIKE ? OR p.product_id = ?)';
        $params[] = '%' . $search . '%';
        $params[] = (int)$search;
        $types .= 'si';
    } else {
        $where[] = 'p.product_name LIKE ?';
        $params[] = '%' . $search . '%';
        $types .= 's';
    }
}

if ($filterCategory !== '' && ctype_digit($filterCategory)) {
    $where[] = 'p.category_id = ?';
    $params[] = (int)$filterCategory;
    $types .= 'i';
}

$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

/* -------------------- Dropdown data -------------------- */
$categories = [];
$catResult = $conn->query("SELECT category_id, category_name FROM categories ORDER BY category_name");
if ($catResult) {
    while ($row = $catResult->fetch_assoc()) {
        $categories[] = $row;
    }
}

$suppliers = [];
$supResult = $conn->query("SELECT supplier_id, country FROM suppliers ORDER BY supplier_id");
if ($supResult) {
    while ($row = $supResult->fetch_assoc()) {
        $suppliers[] = $row;
    }
}

/* -------------------- Delete product -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product'])) {
    $deleteId = (int)($_POST['product_id'] ?? 0);

    if ($deleteId > 0) {
        $stmt = $conn->prepare("DELETE FROM products WHERE product_id = ?");
        if ($stmt) {
            $stmt->bind_param('i', $deleteId);
            if ($stmt->execute()) {
                $message = $stmt->affected_rows > 0
                    ? 'Product deleted successfully.'
                    : 'Product was not found.';
                $messageType = $stmt->affected_rows > 0 ? 'success' : 'error';
            } else {
                $message = 'This product cannot be deleted because it is linked with other records.';
                $messageType = 'error';
            }
            $stmt->close();
        } else {
            $message = 'Unable to prepare delete query.';
            $messageType = 'error';
        }
    }
}

/* -------------------- Add product -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_product'])) {
    $productId = (int)($_POST['product_id'] ?? 0);
    $productName = trim($_POST['product_name'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);

    if ($productId <= 0 || $productName === '' || $categoryId <= 0 || $supplierId <= 0 || $price < 0) {
        $message = 'Please fill all fields with valid values.';
        $messageType = 'error';
        $showForm = true;
    } else {
        $stmt = $conn->prepare("INSERT INTO products (product_id, product_name, category_id, supplier_id, price) VALUES (?, ?, ?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('isiid', $productId, $productName, $categoryId, $supplierId, $price);
            if ($stmt->execute()) {
                $stmt->close();
                redirectProducts('added=1');
            }
            $message = ($stmt->errno === 1062)
                ? 'This Product ID already exists. Please use another ID.'
                : 'Could not add product. Please check the entered details.';
            $messageType = 'error';
            $stmt->close();
            $showForm = true;
        } else {
            $message = 'Unable to prepare add query.';
            $messageType = 'error';
            $showForm = true;
        }
    }
}

/* -------------------- Update product -------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_product'])) {
    $productId = (int)($_POST['product_id'] ?? 0);
    $productName = trim($_POST['product_name'] ?? '');
    $categoryId = (int)($_POST['category_id'] ?? 0);
    $supplierId = (int)($_POST['supplier_id'] ?? 0);
    $price = (float)($_POST['price'] ?? 0);

    if ($productId <= 0 || $productName === '' || $categoryId <= 0 || $supplierId <= 0 || $price < 0) {
        $message = 'Please fill all fields with valid values.';
        $messageType = 'error';
        $showForm = true;
        $editProduct = [
            'product_id' => $productId,
            'product_name' => $productName,
            'category_id' => $categoryId,
            'supplier_id' => $supplierId,
            'price' => $price
        ];
    } else {
        $stmt = $conn->prepare("UPDATE products SET product_name = ?, category_id = ?, supplier_id = ?, price = ? WHERE product_id = ?");
        if ($stmt) {
            $stmt->bind_param('siidi', $productName, $categoryId, $supplierId, $price, $productId);
            if ($stmt->execute()) {
                $stmt->close();
                redirectProducts('updated=1');
            }
            $message = 'Could not update product. Please check the entered details.';
            $messageType = 'error';
            $stmt->close();
        } else {
            $message = 'Unable to prepare update query.';
            $messageType = 'error';
        }
        $showForm = true;
        $editProduct = [
            'product_id' => $productId,
            'product_name' => $productName,
            'category_id' => $categoryId,
            'supplier_id' => $supplierId,
            'price' => $price
        ];
    }
}

/* -------------------- Edit mode -------------------- */
$editId = (int)($_GET['edit'] ?? 0);
if ($editId > 0 && !$showForm) {
    $stmt = $conn->prepare("SELECT product_id, product_name, category_id, supplier_id, price FROM products WHERE product_id = ?");
    if ($stmt) {
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        $result = $stmt->get_result();
        $editProduct = $result->fetch_assoc();
        $stmt->close();
        if ($editProduct) {
            $showForm = true;
        } else {
            $message = 'Product not found.';
            $messageType = 'error';
        }
    }
}

if (isset($_GET['added'])) {
    $message = 'Product added successfully.';
}
if (isset($_GET['updated'])) {
    $message = 'Product updated successfully.';
}

/* -------------------- Statistics -------------------- */
$totalProducts = 0;
$totalCategories = count($categories);
$lowStockCount = 0;
$averagePrice = 0;

$statsResult = $conn->query("SELECT COUNT(*) AS total, COALESCE(AVG(price), 0) AS avg_price FROM products");
if ($statsResult && $stats = $statsResult->fetch_assoc()) {
    $totalProducts = (int)$stats['total'];
    $averagePrice = (float)$stats['avg_price'];
}

$lowResult = $conn->query("
    SELECT COUNT(*) AS total
    FROM (
        SELECT product_id
        FROM inventory
        GROUP BY product_id
        HAVING SUM(stock_quantity) <= MIN(reorder_level)
    ) AS low_items
");
if ($lowResult && $low = $lowResult->fetch_assoc()) {
    $lowStockCount = (int)$low['total'];
}

/* -------------------- Count filtered rows -------------------- */
$countSql = "SELECT COUNT(*) AS total FROM products p $whereSql";
$countStmt = $conn->prepare($countSql);
if ($countStmt) {
    if ($types !== '') {
        $countStmt->bind_param($types, ...$params);
    }
    $countStmt->execute();
    $countResult = $countStmt->get_result();
    $filteredTotal = (int)($countResult->fetch_assoc()['total'] ?? 0);
    $countStmt->close();
} else {
    $filteredTotal = 0;
}

$totalPages = max(1, (int)ceil($filteredTotal / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

/* -------------------- Fetch current page only -------------------- */
$listSql = "
    SELECT p.product_id, p.product_name, p.category_id, p.supplier_id, p.price,
           c.category_name, s.country AS supplier_country,
           COALESCE(i.total_stock, 0) AS total_stock
    FROM products p
    LEFT JOIN categories c ON p.category_id = c.category_id
    LEFT JOIN suppliers s ON p.supplier_id = s.supplier_id
    LEFT JOIN (
        SELECT product_id, SUM(stock_quantity) AS total_stock
        FROM inventory
        GROUP BY product_id
    ) i ON i.product_id = p.product_id
    $whereSql
    ORDER BY p.product_id DESC
    LIMIT ? OFFSET ?
";
$listStmt = $conn->prepare($listSql);
$products = [];
if ($listStmt) {
    $listTypes = $types . 'ii';
    $listParams = $params;
    $listParams[] = $perPage;
    $listParams[] = $offset;
    $listStmt->bind_param($listTypes, ...$listParams);
    $listStmt->execute();
    $listResult = $listStmt->get_result();
    while ($row = $listResult->fetch_assoc()) {
        $products[] = $row;
    }
    $listStmt->close();
}

function pageUrl(int $pageNo, string $search, string $category): string {
    $query = ['page' => $pageNo];
    if ($search !== '') $query['search'] = $search;
    if ($category !== '') $query['category_id'] = $category;
    return 'products.php?' . http_build_query($query);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Products | WareCart</title>
    <link rel="stylesheet" href="assets/css/theme.css">
    <style>
        :root{--pc-primary:#7166d8;--pc-dark:#252442;--pc-muted:#77778d;--pc-bg:#f5f6fc;--pc-card:#fff;--pc-border:#e8e8f2;--pc-green:#1c9b75;--pc-red:#d94b68}
        body{background:var(--pc-bg);color:var(--pc-dark);font-family:Inter,Segoe UI,Arial,sans-serif}
        .page-wrap{max-width:1450px;margin:0 auto;padding:28px}
        .topbar{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:28px}
        .brand{font-size:22px;font-weight:800;letter-spacing:-.5px}.brand span{color:var(--pc-primary)}
        .top-actions{display:flex;align-items:center;gap:10px}
        .top-actions a,.top-actions button{border:1px solid var(--pc-border);background:var(--pc-card);color:var(--pc-dark);padding:10px 14px;border-radius:12px;text-decoration:none;cursor:pointer}
        .intro{display:flex;justify-content:space-between;align-items:flex-end;gap:18px;margin-bottom:24px}
        .eyebrow{color:var(--pc-primary);font-size:12px;font-weight:800;text-transform:uppercase;letter-spacing:1.5px}
        h1{font-size:32px;margin:7px 0}.intro p{color:var(--pc-muted);margin:0}
        .btn{border:0;border-radius:11px;padding:11px 16px;background:var(--pc-primary);color:#fff;font-weight:700;text-decoration:none;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;gap:7px}
        .btn.secondary{background:#eeedff;color:var(--pc-primary)}.btn.danger{background:#fff0f2;color:var(--pc-red)}
        .stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-bottom:22px}
        .stat,.panel{background:var(--pc-card);border:1px solid var(--pc-border);border-radius:18px;padding:20px;box-shadow:0 8px 28px rgba(37,36,66,.035)}
        .stat-label{color:var(--pc-muted);font-size:13px;font-weight:600}.stat-value{font-size:27px;font-weight:800;margin-top:9px}.stat-icon{float:right;font-size:22px}
        .message{padding:13px 16px;border-radius:12px;margin-bottom:18px;background:#e9f8f1;color:#147653}.message.error{background:#fff0f2;color:#b83250}
        .panel{margin-bottom:20px}.panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:17px}.panel h2{font-size:18px;margin:0}
        .form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}
        .field label{display:block;font-size:13px;font-weight:700;margin-bottom:7px}.field input,.field select,.toolbar input,.toolbar select{width:100%;box-sizing:border-box;padding:12px 13px;border:1px solid var(--pc-border);border-radius:10px;background:var(--pc-card);color:var(--pc-dark);outline:none}
        .field input:focus,.field select:focus,.toolbar input:focus,.toolbar select:focus{border-color:var(--pc-primary);box-shadow:0 0 0 3px rgba(113,102,216,.12)}
        .form-buttons{display:flex;gap:10px;margin-top:17px}.toolbar{display:grid;grid-template-columns:1fr 230px auto auto;gap:10px;align-items:center}
        .table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;min-width:850px}th{text-align:left;color:var(--pc-muted);font-size:12px;text-transform:uppercase;letter-spacing:.6px;background:rgba(113,102,216,.055)}
        th,td{padding:14px 13px;border-bottom:1px solid var(--pc-border)}td{font-size:14px}tbody tr:hover{background:rgba(113,102,216,.035)}
        .product-name{font-weight:700}.subtext{color:var(--pc-muted);font-size:12px;margin-top:4px}.stock{font-weight:700}.stock.low{color:var(--pc-red)}.stock.ok{color:var(--pc-green)}
        .actions{display:flex;gap:7px}.small-btn{padding:7px 10px;border-radius:8px;text-decoration:none;font-size:12px;font-weight:700;background:#eeedff;color:var(--pc-primary);border:0;cursor:pointer}.small-btn.delete{background:#fff0f2;color:var(--pc-red)}
        .pagination{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-top:18px;color:var(--pc-muted);font-size:13px}.pages{display:flex;gap:6px;flex-wrap:wrap}.pages a,.pages span{padding:8px 11px;border-radius:8px;text-decoration:none;background:var(--pc-bg);color:var(--pc-dark)}.pages .active{background:var(--pc-primary);color:white}
        .empty{text-align:center;padding:38px;color:var(--pc-muted)}
        @media(max-width:850px){.stats{grid-template-columns:repeat(2,1fr)}.toolbar{grid-template-columns:1fr 1fr}.intro{align-items:flex-start;flex-direction:column}}
        @media(max-width:560px){.page-wrap{padding:15px}.stats{grid-template-columns:1fr 1fr;gap:9px}.stat{padding:14px}.stat-value{font-size:22px}.form-grid{grid-template-columns:1fr}.toolbar{grid-template-columns:1fr}.topbar{align-items:flex-start}.pagination{align-items:flex-start;flex-direction:column}}


        /* ===== WARECART PASTEL DOODLE PAGE THEME ===== */
        :root {
            --pc-primary: #8964df;
            --pc-dark: #303052;
            --pc-muted: #77758f;
            --pc-bg: #faf7ff;
            --pc-card: rgba(255,255,255,.95);
            --pc-border: #e8defb;
            --pc-green: #209d79;
            --pc-red: #d94e70;
            --pc-shadow: 0 8px 28px rgba(100,75,150,.09);
            --doodle-pattern: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%27%20width%3D%27320%27%20height%3D%27280%27%20viewBox%3D%270%200%20320%20280%27%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%23bda9e8%27%20stroke-width%3D%272.2%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%20opacity%3D%27.20%27%3E%3Cpath%20d%3D%27M28%2035h34l-4%2034H32z%20M35%2035q1-17%2010-17t10%2017%27%2F%3E%3Cpath%20d%3D%27M126%2045h38l-4%2027h-30z%20M132%2045q1-13%2013-13t13%2013%27%2F%3E%3Cpath%20d%3D%27M236%2030h34v27h-34z%20M242%2030q1-13%2011-13t11%2013%27%2F%3E%3Cpath%20d%3D%27M25%20154h46l-5%2034H30z%20M34%20154q1-16%2014-16t14%2016%27%2F%3E%3Cpath%20d%3D%27M145%20157h48l-5%2028h-38z%20M151%20157q2-15%2018-15t18%2015%27%2F%3E%3Cpath%20d%3D%27M257%20153h38l-5%2030h-28z%20M264%20153q1-14%2013-14t13%2014%27%2F%3E%3Cpath%20d%3D%27M96%20105l8-7%208%207-8%207z%20M211%20105l8-7%208%207-8%207z%27%2F%3E%3Cpath%20d%3D%27M82%20226q-14-14%200-28%2012-12%2025%200l-3%2020-17%208z%27%2F%3E%3Cpath%20d%3D%27M213%20226q-14-14%200-28%2012-12%2025%200l-3%2020-17%208z%27%2F%3E%3C%2Fg%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%238fb9d8%27%20stroke-width%3D%272%27%20opacity%3D%27.17%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M91%20174h44l-5%2024H99z%20M98%20174l-7-14h-8%20M103%20201a3%203%200%201%200%200%206%203%203%200%200%200%200-6%20M127%20201a3%203%200%201%200%200%206%203%203%200%200%200%200-6%27%2F%3E%3Cpath%20d%3D%27M191%2070h43l-5%2024h-32z%20M198%2070l-7-14h-8%20M203%2097a3%203%200%201%200%200%206%203%203%200%200%200%200-6%20M226%2097a3%203%200%201%200%200%206%203%203%200%200%200%200-6%27%2F%3E%3C%2Fg%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%23d9a8c9%27%20stroke-width%3D%272%27%20opacity%3D%27.16%27%3E%3Cpath%20d%3D%27M155%20232l4%208%209%201-7%206%202%209-8-5-8%205%202-9-7-6%209-1z%27%2F%3E%3Cpath%20d%3D%27M45%20100l3%206%207%201-5%205%201%207-6-4-6%204%201-7-5-5%207-1z%27%2F%3E%3C%2Fg%3E%3C%2Fsvg%3E");
        }

        html[data-theme="dark"],
        html.dark-mode,
        body.dark-mode {
            --pc-primary: #b49aff;
            --pc-dark: #eeeaff;
            --pc-muted: #c0bad8;
            --pc-bg: #171629;
            --pc-card: rgba(37,35,61,.97);
            --pc-border: #494263;
            --pc-green: #6de0b5;
            --pc-red: #ff91a9;
            --pc-shadow: 0 8px 28px rgba(0,0,0,.22);
            --doodle-pattern: url("data:image/svg+xml,%3Csvg%20xmlns%3D%27http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%27%20width%3D%27320%27%20height%3D%27280%27%20viewBox%3D%270%200%20320%20280%27%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%23a99ad2%27%20stroke-width%3D%272.2%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%20opacity%3D%27.17%27%3E%3Cpath%20d%3D%27M28%2035h34l-4%2034H32z%20M35%2035q1-17%2010-17t10%2017%27%2F%3E%3Cpath%20d%3D%27M126%2045h38l-4%2027h-30z%20M132%2045q1-13%2013-13t13%2013%27%2F%3E%3Cpath%20d%3D%27M236%2030h34v27h-34z%20M242%2030q1-13%2011-13t11%2013%27%2F%3E%3Cpath%20d%3D%27M25%20154h46l-5%2034H30z%20M34%20154q1-16%2014-16t14%2016%27%2F%3E%3Cpath%20d%3D%27M145%20157h48l-5%2028h-38z%20M151%20157q2-15%2018-15t18%2015%27%2F%3E%3Cpath%20d%3D%27M257%20153h38l-5%2030h-28z%20M264%20153q1-14%2013-14t13%2014%27%2F%3E%3Cpath%20d%3D%27M96%20105l8-7%208%207-8%207z%20M211%20105l8-7%208%207-8%207z%27%2F%3E%3Cpath%20d%3D%27M82%20226q-14-14%200-28%2012-12%2025%200l-3%2020-17%208z%27%2F%3E%3Cpath%20d%3D%27M213%20226q-14-14%200-28%2012-12%2025%200l-3%2020-17%208z%27%2F%3E%3C%2Fg%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%238aaecb%27%20stroke-width%3D%272%27%20opacity%3D%27.16%27%20stroke-linecap%3D%27round%27%20stroke-linejoin%3D%27round%27%3E%3Cpath%20d%3D%27M91%20174h44l-5%2024H99z%20M98%20174l-7-14h-8%20M103%20201a3%203%200%201%200%200%206%203%203%200%200%200%200-6%20M127%20201a3%203%200%201%200%200%206%203%203%200%200%200%200-6%27%2F%3E%3Cpath%20d%3D%27M191%2070h43l-5%2024h-32z%20M198%2070l-7-14h-8%20M203%2097a3%203%200%201%200%200%206%203%203%200%200%200%200-6%20M226%2097a3%203%200%201%200%200%206%203%203%200%200%200%200-6%27%2F%3E%3C%2Fg%3E%3Cg%20fill%3D%27none%27%20stroke%3D%27%23c89dbd%27%20stroke-width%3D%272%27%20opacity%3D%27.15%27%3E%3Cpath%20d%3D%27M155%20232l4%208%209%201-7%206%202%209-8-5-8%205%202-9-7-6%209-1z%27%2F%3E%3Cpath%20d%3D%27M45%20100l3%206%207%201-5%205%201%207-6-4-6%204%201-7-5-5%207-1z%27%2F%3E%3C%2Fg%3E%3C%2Fsvg%3E");
        }

        body {
            background-color: var(--pc-bg) !important;
            background-image: var(--doodle-pattern) !important;
            background-size: 360px 300px !important;
            background-repeat: repeat !important;
            background-attachment: fixed !important;
            color: var(--pc-dark) !important;
            font-family: Inter, "Segoe UI", Arial, sans-serif;
            transition: background-color .25s ease, color .25s ease;
        }

        .page-wrap { position: relative; }
        .brand { color: var(--pc-dark); }
        .brand span { color: var(--pc-primary); }

        .top-actions a,
        .top-actions button {
            background: var(--pc-card) !important;
            color: var(--pc-dark) !important;
            border: 1px solid var(--pc-border) !important;
            box-shadow: var(--pc-shadow);
            transition: .2s ease;
        }
        .top-actions a:hover,
        .top-actions button:hover {
            border-color: var(--pc-primary) !important;
            transform: translateY(-2px);
        }

        .eyebrow { color: var(--pc-primary) !important; }
        h1, h2, h3, .panel h2 { color: var(--pc-dark) !important; }
        .intro p, .stat-label, .subtext, .pagination { color: var(--pc-muted) !important; }

        .stat, .panel {
            background: var(--pc-card) !important;
            color: var(--pc-dark) !important;
            border: 1px solid var(--pc-border) !important;
            border-radius: 20px !important;
            box-shadow: var(--pc-shadow) !important;
            backdrop-filter: blur(5px);
        }
        .stat { transition: transform .2s ease, box-shadow .2s ease; }
        .stat:hover {
            transform: translateY(-3px);
            box-shadow: 0 13px 32px rgba(100,75,150,.14) !important;
        }
        .stat-value { color: var(--pc-dark) !important; }
        .stat-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: #eee6ff;
        }

        .btn {
            background: var(--pc-primary) !important;
            color: #fff !important;
            border-radius: 12px !important;
            box-shadow: 0 5px 13px rgba(137,100,223,.18);
            transition: .2s ease;
        }
        .btn:hover { filter: brightness(1.04); transform: translateY(-2px); }
        .btn.secondary {
            background: #eee6ff !important;
            color: #7655c6 !important;
            box-shadow: none;
        }
        .btn.danger {
            background: #fff0f3 !important;
            color: #d94e70 !important;
            box-shadow: none;
        }

        .field label { color: var(--pc-dark) !important; }
        .field input, .field select,
        .toolbar input, .toolbar select {
            background: var(--pc-card) !important;
            color: var(--pc-dark) !important;
            border: 1px solid var(--pc-border) !important;
            border-radius: 12px !important;
        }
        .field input::placeholder, .toolbar input::placeholder {
            color: var(--pc-muted) !important;
            opacity: .85;
        }
        .field input:focus, .field select:focus,
        .toolbar input:focus, .toolbar select:focus {
            border-color: var(--pc-primary) !important;
            box-shadow: 0 0 0 3px rgba(137,100,223,.15) !important;
            outline: none;
        }
        select option { background: var(--pc-card); color: var(--pc-dark); }

        .table-wrap {
            border: 1px solid var(--pc-border);
            border-radius: 15px;
            overflow-x: auto;
            background: var(--pc-card);
        }
        table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            color: var(--pc-dark) !important;
            background: transparent !important;
        }
        thead th {
            background: #f0eaff !important;
            color: #5d4b89 !important;
            border-bottom: 1px solid var(--pc-border) !important;
            font-size: 11px !important;
            letter-spacing: .8px;
            padding: 16px 14px !important;
        }
        tbody td {
            background: var(--pc-card) !important;
            color: var(--pc-dark) !important;
            border-bottom: 1px solid var(--pc-border) !important;
            padding: 16px 14px !important;
        }
        tbody tr { transition: background .18s ease; }
        tbody tr:hover td { background: #f8f4ff !important; }
        .product-name { color: var(--pc-dark) !important; }
        .subtext { color: var(--pc-muted) !important; }
        .stock.ok { color: var(--pc-green) !important; }
        .stock.low { color: var(--pc-red) !important; }

        .small-btn {
            background: #eee6ff !important;
            color: #7655c6 !important;
            border-radius: 9px !important;
            padding: 8px 12px !important;
            transition: .18s ease;
        }
        .small-btn:hover { transform: translateY(-1px); }
        .small-btn.delete {
            background: #fff0f3 !important;
            color: #d94e70 !important;
        }

        .pages a, .pages span {
            background: var(--pc-bg) !important;
            color: var(--pc-dark) !important;
            border: 1px solid var(--pc-border);
        }
        .pages .active {
            background: var(--pc-primary) !important;
            color: #fff !important;
            border-color: var(--pc-primary);
        }
        .message {
            background: #e4f7ef !important;
            color: #187653 !important;
            border: 1px solid #c9efdf;
        }
        .message.error {
            background: #fff0f3 !important;
            color: #b83250 !important;
            border-color: #f7d4de;
        }

        /* Dark mode: readable text and controls */
        html[data-theme="dark"] body,
        html.dark-mode body,
        body.dark-mode {
            background-color: var(--pc-bg) !important;
            color: var(--pc-dark) !important;
        }
        html[data-theme="dark"] .stat,
        html[data-theme="dark"] .panel,
        html.dark-mode .stat,
        html.dark-mode .panel,
        body.dark-mode .stat,
        body.dark-mode .panel {
            background: var(--pc-card) !important;
            color: var(--pc-dark) !important;
            border-color: var(--pc-border) !important;
        }
        html[data-theme="dark"] h1,
        html[data-theme="dark"] h2,
        html[data-theme="dark"] .stat-value,
        html[data-theme="dark"] .product-name,
        html[data-theme="dark"] .field label,
        html[data-theme="dark"] tbody td,
        html.dark-mode h1,
        html.dark-mode h2,
        html.dark-mode .stat-value,
        html.dark-mode .product-name,
        html.dark-mode .field label,
        html.dark-mode tbody td,
        body.dark-mode h1,
        body.dark-mode h2,
        body.dark-mode .stat-value,
        body.dark-mode .product-name,
        body.dark-mode .field label,
        body.dark-mode tbody td {
            color: #eeeaff !important;
        }
        html[data-theme="dark"] thead th,
        html.dark-mode thead th,
        body.dark-mode thead th {
            background: #393251 !important;
            color: #e7ddff !important;
            border-color: var(--pc-border) !important;
        }
        html[data-theme="dark"] tbody td,
        html.dark-mode tbody td,
        body.dark-mode tbody td {
            background: var(--pc-card) !important;
            border-color: var(--pc-border) !important;
        }
        html[data-theme="dark"] tbody tr:hover td,
        html.dark-mode tbody tr:hover td,
        body.dark-mode tbody tr:hover td {
            background: #302b4c !important;
        }
        html[data-theme="dark"] .subtext,
        html[data-theme="dark"] .intro p,
        html[data-theme="dark"] .stat-label,
        html[data-theme="dark"] .pagination,
        html.dark-mode .subtext,
        html.dark-mode .intro p,
        html.dark-mode .stat-label,
        html.dark-mode .pagination,
        body.dark-mode .subtext,
        body.dark-mode .intro p,
        body.dark-mode .stat-label,
        body.dark-mode .pagination {
            color: #c0bad8 !important;
        }
        html[data-theme="dark"] input,
        html[data-theme="dark"] select,
        html.dark-mode input,
        html.dark-mode select,
        body.dark-mode input,
        body.dark-mode select {
            background: #25233d !important;
            color: #eeeaff !important;
            border-color: #494263 !important;
        }
        html[data-theme="dark"] .top-actions a,
        html[data-theme="dark"] .top-actions button,
        html.dark-mode .top-actions a,
        html.dark-mode .top-actions button,
        body.dark-mode .top-actions a,
        body.dark-mode .top-actions button {
            background: #25233d !important;
            color: #eeeaff !important;
            border-color: #494263 !important;
        }
        html[data-theme="dark"] .btn.secondary,
        html.dark-mode .btn.secondary,
        body.dark-mode .btn.secondary {
            background: #3b345a !important;
            color: #e5dcff !important;
        }
        html[data-theme="dark"] .small-btn,
        html.dark-mode .small-btn,
        body.dark-mode .small-btn {
            background: #3b345a !important;
            color: #e5dcff !important;
        }
        html[data-theme="dark"] .small-btn.delete,
        html.dark-mode .small-btn.delete,
        body.dark-mode .small-btn.delete {
            background: #503044 !important;
            color: #ffadc0 !important;
        }
        html[data-theme="dark"] .pages a,
        html[data-theme="dark"] .pages span,
        html.dark-mode .pages a,
        html.dark-mode .pages span,
        body.dark-mode .pages a,
        body.dark-mode .pages span {
            background: #302b4c !important;
            color: #eeeaff !important;
            border-color: #494263 !important;
        }
        html[data-theme="dark"] .pages .active,
        html.dark-mode .pages .active,
        body.dark-mode .pages .active {
            background: var(--pc-primary) !important;
            color: #211a35 !important;
        }

        @media (max-width: 700px) {
            .page-wrap { padding: 16px !important; }
            .topbar { flex-wrap: wrap; }
            .top-actions { flex-wrap: wrap; }
            .stats { grid-template-columns: repeat(2, minmax(0,1fr)); }
            .stat { min-width: 0; }
        }



        /* ===== CLEAR, EASY-TO-READ PRODUCT TABLE ===== */
        .table-wrap {
            width: 100% !important;
            overflow-x: auto !important;
            overflow-y: visible !important;
            border: 1px solid var(--pc-border) !important;
            border-radius: 16px !important;
            background: var(--pc-card) !important;
            box-shadow: var(--pc-shadow) !important;
        }

        .table-wrap table {
            width: 100% !important;
            min-width: 900px !important;
            border-collapse: separate !important;
            border-spacing: 0 !important;
            table-layout: auto !important;
            background: transparent !important;
        }

        .table-wrap thead th {
            position: sticky;
            top: 0;
            z-index: 2;
            padding: 17px 18px !important;
            background: #eee8ff !important;
            color: #55447f !important;
            font-size: 12px !important;
            font-weight: 800 !important;
            text-align: left !important;
            white-space: nowrap;
            border-bottom: 2px solid #dcd0f5 !important;
        }

        .table-wrap tbody td {
            padding: 17px 18px !important;
            min-height: 58px;
            color: #34314f !important;
            font-size: 14px !important;
            vertical-align: middle !important;
            background: rgba(255,255,255,.94) !important;
            border-bottom: 1px solid #e7e0f2 !important;
            border-right: 1px solid #f0ebf7 !important;
        }

        .table-wrap tbody td:last-child,
        .table-wrap thead th:last-child {
            border-right: 0 !important;
        }

        .table-wrap tbody tr:nth-child(even) td {
            background: #f8f5ff !important;
        }

        .table-wrap tbody tr:hover td {
            background: #eee8ff !important;
        }

        .table-wrap tbody tr:last-child td {
            border-bottom: 0 !important;
        }

        .table-wrap .product-name {
            color: #302d4c !important;
            font-weight: 750 !important;
        }

        .table-wrap .subtext {
            color: #77738e !important;
        }

        .table-wrap .stock.ok {
            color: #168866 !important;
            font-weight: 800 !important;
        }

        .table-wrap .stock.low {
            color: #cf4564 !important;
            font-weight: 800 !important;
        }

        .table-wrap .actions {
            display: flex !important;
            align-items: center !important;
            gap: 9px !important;
            white-space: nowrap;
        }

        .table-wrap .small-btn {
            padding: 9px 13px !important;
            border-radius: 10px !important;
            font-size: 12px !important;
            font-weight: 800 !important;
            border: 1px solid #e2d8fa !important;
        }

        .table-wrap .small-btn.delete {
            border-color: #f5d7df !important;
        }

        html[data-theme="dark"] .table-wrap,
        html.dark-mode .table-wrap,
        body.dark-mode .table-wrap {
            background: #25233d !important;
            border-color: #494263 !important;
        }

        html[data-theme="dark"] .table-wrap thead th,
        html.dark-mode .table-wrap thead th,
        body.dark-mode .table-wrap thead th {
            background: #393251 !important;
            color: #eee6ff !important;
            border-color: #51496c !important;
        }

        html[data-theme="dark"] .table-wrap tbody td,
        html.dark-mode .table-wrap tbody td,
        body.dark-mode .table-wrap tbody td {
            background: #25233d !important;
            color: #eeeaff !important;
            border-color: #403a59 !important;
        }

        html[data-theme="dark"] .table-wrap tbody tr:nth-child(even) td,
        html.dark-mode .table-wrap tbody tr:nth-child(even) td,
        body.dark-mode .table-wrap tbody tr:nth-child(even) td {
            background: #2d2948 !important;
        }

        html[data-theme="dark"] .table-wrap tbody tr:hover td,
        html.dark-mode .table-wrap tbody tr:hover td,
        body.dark-mode .table-wrap tbody tr:hover td {
            background: #393251 !important;
        }

        html[data-theme="dark"] .table-wrap .product-name,
        html.dark-mode .table-wrap .product-name,
        body.dark-mode .table-wrap .product-name {
            color: #f0ebff !important;
        }

        html[data-theme="dark"] .table-wrap .subtext,
        html.dark-mode .table-wrap .subtext,
        body.dark-mode .table-wrap .subtext {
            color: #c0bad8 !important;
        }


    </style>
</head>
<body>
<div class="page-wrap">
    <header class="topbar">
        <div class="brand">Ware<span>Cart</span></div>
        <div class="top-actions">
            <a href="dashboard.php">← Dashboard</a>
            <button type="button" id="themeToggle">☼ Theme</button>
            <a href="logout.php">Logout</a>
        </div>
    </header>

    <section class="intro">
        <div>
            <div class="eyebrow">Inventory management</div>
            <h1>Products</h1>
            <p>Manage your product catalogue, prices and stock levels.</p>
        </div>
        <a class="btn" href="products.php?new=1">＋ Add Product</a>
    </section>

    <?php if ($message !== ''): ?>
        <div class="message <?= $messageType === 'error' ? 'error' : '' ?>"><?= h($message) ?></div>
    <?php endif; ?>

    <section class="stats">
        <div class="stat"><span class="stat-icon">📦</span><div class="stat-label">Total Products</div><div class="stat-value"><?= number_format($totalProducts) ?></div></div>
        <div class="stat"><span class="stat-icon">🗂️</span><div class="stat-label">Categories</div><div class="stat-value"><?= number_format($totalCategories) ?></div></div>
        <div class="stat"><span class="stat-icon">⚠️</span><div class="stat-label">Low Stock Products</div><div class="stat-value"><?= number_format($lowStockCount) ?></div></div>
        <div class="stat"><span class="stat-icon">💰</span><div class="stat-label">Average Price</div><div class="stat-value"><?= number_format($averagePrice, 2) ?></div></div>
    </section>

    <?php if (isset($_GET['new']) || $showForm): ?>
        <?php if (isset($_GET['new']) && !$showForm) $editProduct = null; ?>
        <section class="panel" id="productForm">
            <div class="panel-head">
                <h2><?= $editProduct ? 'Edit Product' : 'Add New Product' ?></h2>
                <a class="btn secondary" href="products.php">Close</a>
            </div>
            <form method="POST" action="products.php">
                <div class="form-grid">
                    <div class="field">
                        <label for="product_id">Product ID</label>
                        <input id="product_id" type="number" name="product_id" min="1" required value="<?= h($editProduct['product_id'] ?? '') ?>" <?= $editProduct ? 'readonly' : '' ?> placeholder="Enter unique product ID">
                    </div>
                    <div class="field">
                        <label for="product_name">Product Name</label>
                        <input id="product_name" type="text" name="product_name" maxlength="150" required value="<?= h($editProduct['product_name'] ?? '') ?>" placeholder="Enter product name">
                    </div>
                    <div class="field">
                        <label for="category_id">Category</label>
                        <select id="category_id" name="category_id" required>
                            <option value="">Select category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int)$category['category_id'] ?>" <?= (string)($editProduct['category_id'] ?? '') === (string)$category['category_id'] ? 'selected' : '' ?>><?= h($category['category_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="supplier_id">Supplier</label>
                        <select id="supplier_id" name="supplier_id" required>
                            <option value="">Select supplier</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option value="<?= (int)$supplier['supplier_id'] ?>" <?= (string)($editProduct['supplier_id'] ?? '') === (string)$supplier['supplier_id'] ? 'selected' : '' ?>><?= h($supplier['country']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="price">Price</label>
                        <input id="price" type="number" name="price" min="0" step="0.01" required value="<?= h($editProduct['price'] ?? '') ?>" placeholder="0.00">
                    </div>
                </div>
                <div class="form-buttons">
                    <?php if ($editProduct): ?>
                        <button class="btn" type="submit" name="update_product">Save Changes</button>
                    <?php else: ?>
                        <button class="btn" type="submit" name="add_product">Add Product</button>
                    <?php endif; ?>
                    <a class="btn secondary" href="products.php">Cancel</a>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="panel">
        <div class="panel-head">
            <h2>Product Catalogue</h2>
            <span class="subtext"><?= number_format($filteredTotal) ?> matching products</span>
        </div>
        <form class="toolbar" method="GET" action="products.php">
            <input type="search" name="search" value="<?= h($search) ?>" placeholder="Search by product name or ID...">
            <select name="category_id">
                <option value="">All Categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int)$category['category_id'] ?>" <?= (string)$filterCategory === (string)$category['category_id'] ? 'selected' : '' ?>><?= h($category['category_name']) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn" type="submit">Search</button>
            <a class="btn secondary" href="products.php">Reset</a>
        </form>
        <div class="table-wrap" style="margin-top:18px">
            <table>
                <thead>
                <tr>
                    <th>Product</th><th>Category</th><th>Supplier</th><th>Price</th><th>Total Stock</th><th>Actions</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$products): ?>
                    <tr><td colspan="6" class="empty">No products found. Try another search or add a product.</td></tr>
                <?php else: ?>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><div class="product-name"><?= h($product['product_name']) ?></div><div class="subtext">ID: <?= (int)$product['product_id'] ?></div></td>
                            <td><?= h($product['category_name'] ?? '—') ?></td>
                            <td><?= h($product['supplier_country'] ?? '—') ?></td>
                            <td><strong><?= number_format((float)$product['price'], 2) ?></strong></td>
                            <td><span class="stock <?= (int)$product['total_stock'] <= 0 ? 'low' : 'ok' ?>"><?= number_format((int)$product['total_stock']) ?></span></td>
                            <td>
                                <div class="actions">
                                    <a class="small-btn" href="products.php?edit=<?= (int)$product['product_id'] ?>">Edit</a>
                                    <form method="POST" action="products.php" onsubmit="return confirm('Are you sure you want to delete this product?');">
                                        <input type="hidden" name="product_id" value="<?= (int)$product['product_id'] ?>">
                                        <button class="small-btn delete" type="submit" name="delete_product">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination">
            <div>Showing <?= $filteredTotal ? ($offset + 1) : 0 ?>–<?= min($offset + $perPage, $filteredTotal) ?> of <?= number_format($filteredTotal) ?></div>
            <div class="pages">
                <?php if ($page > 1): ?><a href="<?= h(pageUrl($page - 1, $search, $filterCategory)) ?>">‹ Prev</a><?php endif; ?>
                <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    for ($p = $startPage; $p <= $endPage; $p++):
                ?>
                    <?php if ($p === $page): ?><span class="active"><?= $p ?></span><?php else: ?><a href="<?= h(pageUrl($p, $search, $filterCategory)) ?>"><?= $p ?></a><?php endif; ?>
                <?php endfor; ?>
                <?php if ($page < $totalPages): ?><a href="<?= h(pageUrl($page + 1, $search, $filterCategory)) ?>">Next ›</a><?php endif; ?>
            </div>
        </div>
    </section>
</div>
<script src="assets/js/theme.js"></script>
<script>
document.getElementById('themeToggle')?.addEventListener('click', function () {
    document.body.classList.toggle('dark-mode');
    document.documentElement.classList.toggle('dark-mode');
});
</script>
</body>
</html>
