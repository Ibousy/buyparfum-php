<?php
require_once __DIR__ . '/../config/database.php';
apiHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$db     = getDB();

// Route segments: /api/products, /api/products/{slug}, /api/products/{slug}/reviews
$parts = explode('/', trim($_GET['slug'] ?? '', '/'));
$slug  = $parts[0] ?? null;
$sub   = $parts[1] ?? null;

// ── GET /api/products ──────────────────────────────────────────
if ($method === 'GET' && !$slug) {
    $where  = ['p.is_active = 1', 'p.deleted_at IS NULL'];
    $params = [];

    if (!empty($_GET['category'])) {
        $where[] = 'c.slug = ?'; $params[] = $_GET['category'];
    }
    if (!empty($_GET['gender'])) {
        $where[] = 'p.gender = ?'; $params[] = $_GET['gender'];
    }
    if (!empty($_GET['min_price'])) {
        $where[] = 'p.price >= ?'; $params[] = (float)$_GET['min_price'];
    }
    if (!empty($_GET['max_price'])) {
        $where[] = 'p.price <= ?'; $params[] = (float)$_GET['max_price'];
    }
    if (!empty($_GET['badge'])) {
        $where[] = 'p.badge = ?'; $params[] = $_GET['badge'];
    }
    if (!empty($_GET['search'])) {
        $where[] = '(p.name LIKE ? OR p.description LIKE ?)';
        $params[] = '%' . $_GET['search'] . '%';
        $params[] = '%' . $_GET['search'] . '%';
    }
    if (!empty($_GET['featured'])) {
        $where[] = 'p.is_featured = 1';
    }

    $orderBy = match($_GET['sort'] ?? 'newest') {
        'price_asc'  => 'p.price ASC',
        'price_desc' => 'p.price DESC',
        'rating'     => 'p.rating_avg DESC',
        'bestseller' => 'p.sold_count DESC',
        default      => 'p.created_at DESC',
    };

    $perPage = min((int)($_GET['per_page'] ?? 12), 60);
    $page    = max((int)($_GET['page'] ?? 1), 1);
    $offset  = ($page - 1) * $perPage;

    $whereStr = implode(' AND ', $where);
    $countStmt = $db->prepare("
        SELECT COUNT(*) FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE $whereStr
    ");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $stmt = $db->prepare("
        SELECT p.*, c.name AS category_name, c.slug AS category_slug
        FROM products p
        JOIN categories c ON c.id = p.category_id
        WHERE $whereStr
        ORDER BY $orderBy
        LIMIT $perPage OFFSET $offset
    ");
    $stmt->execute($params);
    $products = array_map('decodeProduct', $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'data'    => $products,
        'meta'    => ['total' => $total, 'per_page' => $perPage, 'page' => $page, 'last_page' => ceil($total / $perPage)],
    ]);
}

// ── GET /api/products/{slug} ───────────────────────────────────
if ($method === 'GET' && $slug && !$sub) {
    $stmt = $db->prepare("
        SELECT p.*, c.name AS category_name, c.slug AS category_slug
        FROM products p JOIN categories c ON c.id = p.category_id
        WHERE p.slug = ? AND p.is_active = 1 AND p.deleted_at IS NULL
    ");
    $stmt->execute([$slug]);
    $product = $stmt->fetch();
    if (!$product) jsonResponse(['success' => false, 'message' => 'Produit introuvable'], 404);

    $db->prepare("UPDATE products SET views = views + 1 WHERE id = ?")->execute([$product['id']]);

    // Reviews
    $rStmt = $db->prepare("SELECT * FROM reviews WHERE product_id = ? AND is_approved = 1 ORDER BY created_at DESC LIMIT 10");
    $rStmt->execute([$product['id']]);
    $product['reviews'] = $rStmt->fetchAll();
    $product['reviews_count'] = count($product['reviews']);

    jsonResponse(['success' => true, 'data' => decodeProduct($product)]);
}

// ── GET /api/products/{slug}/reviews ──────────────────────────
if ($method === 'GET' && $sub === 'reviews') {
    $pStmt = $db->prepare("SELECT id FROM products WHERE slug = ? AND is_active = 1");
    $pStmt->execute([$slug]);
    $prod = $pStmt->fetch();
    if (!$prod) jsonResponse(['success' => false, 'message' => 'Produit introuvable'], 404);

    $stmt = $db->prepare("SELECT * FROM reviews WHERE product_id = ? AND is_approved = 1 ORDER BY created_at DESC");
    $stmt->execute([$prod['id']]);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST /api/products/{slug}/reviews ─────────────────────────
if ($method === 'POST' && $sub === 'reviews') {
    $body = getJsonBody();
    $rating = (int)($body['rating'] ?? 0);
    $text   = trim($body['body'] ?? '');
    $author = trim($body['author_name'] ?? 'Anonyme');

    if ($rating < 1 || $rating > 5) jsonResponse(['success' => false, 'message' => 'Note invalide (1-5)'], 422);
    if (strlen($text) < 10) jsonResponse(['success' => false, 'message' => 'Avis trop court (min 10 caractères)'], 422);

    $pStmt = $db->prepare("SELECT id FROM products WHERE slug = ? AND is_active = 1");
    $pStmt->execute([$slug]);
    $prod = $pStmt->fetch();
    if (!$prod) jsonResponse(['success' => false, 'message' => 'Produit introuvable'], 404);

    $user = getAuthUser();
    $db->prepare("INSERT INTO reviews (product_id, user_id, author_name, rating, title, body) VALUES (?,?,?,?,?,?)")
       ->execute([$prod['id'], $user['id'] ?? null, $author, $rating, $body['title'] ?? null, $text]);

    // Recalculer moyenne
    $db->prepare("UPDATE products SET rating_avg=(SELECT AVG(rating) FROM reviews WHERE product_id=? AND is_approved=1), rating_count=(SELECT COUNT(*) FROM reviews WHERE product_id=? AND is_approved=1) WHERE id=?")
       ->execute([$prod['id'], $prod['id'], $prod['id']]);

    jsonResponse(['success' => true, 'message' => 'Avis soumis, en attente de modération'], 201);
}

// ── Décoder les JSON stockés ───────────────────────────────────
function decodeProduct(array $p): array {
    foreach (['images_json','sizes_json','notes_top','notes_heart','notes_base'] as $key) {
        if (isset($p[$key])) {
            $p[$key] = json_decode($p[$key], true) ?? [];
        }
    }
    $p['discount_pct'] = ($p['compare_price'] && $p['compare_price'] > $p['price'])
        ? round(($p['compare_price'] - $p['price']) / $p['compare_price'] * 100)
        : null;
    $p['main_image'] = $p['images_json'][0] ?? null;
    return $p;
}

jsonResponse(['success' => false, 'message' => 'Route non trouvée'], 404);
