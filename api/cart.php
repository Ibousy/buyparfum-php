<?php
require_once __DIR__ . '/../config/database.php';
apiHeaders();

$method    = $_SERVER['REQUEST_METHOD'];
$db        = getDB();
$sessionId = $_SERVER['HTTP_X_SESSION_ID'] ?? ($_COOKIE['bp_session'] ?? session_id());

if (!$sessionId) {
    $sessionId = bin2hex(random_bytes(16));
}

// Helper: get cart items with product details
function getCartItems(PDO $db, string $sid): array {
    $stmt = $db->prepare("
        SELECT ci.id, ci.product_id, ci.quantity, ci.size,
               p.name, p.price, p.compare_price, p.images_json, p.slug, p.stock
        FROM cart_items ci
        JOIN products p ON p.id = ci.product_id
        WHERE ci.session_id = ? AND p.is_active = 1 AND p.deleted_at IS NULL
    ");
    $stmt->execute([$sid]);
    $rows = $stmt->fetchAll();
    return array_map(function($r) {
        $imgs = json_decode($r['images_json'], true) ?? [];
        return [
            'id'         => $r['id'],
            'product_id' => $r['product_id'],
            'name'       => $r['name'],
            'price'      => (float)$r['price'],
            'size'       => $r['size'],
            'quantity'   => (int)$r['quantity'],
            'stock'      => (int)$r['stock'],
            'image'      => $imgs[0] ?? null,
            'slug'       => $r['slug'],
        ];
    }, $rows);
}

// ── GET /api/cart ──────────────────────────────────────────────
if ($method === 'GET') {
    $items   = getCartItems($db, $sessionId);
    $dlv     = $_GET['delivery'] ?? 'standard';
    $totals  = calcCartTotals($items, $dlv);
    jsonResponse(['success' => true, 'session_id' => $sessionId, 'data' => $items, 'totals' => $totals]);
}

// ── POST /api/cart/add ─────────────────────────────────────────
if ($method === 'POST') {
    $body      = getJsonBody();
    $productId = (int)($body['product_id'] ?? 0);
    $qty       = max(1, (int)($body['quantity'] ?? 1));
    $size      = trim($body['size'] ?? '');

    if (!$productId) jsonResponse(['success' => false, 'message' => 'product_id requis'], 422);

    // Check product exists & has stock
    $pStmt = $db->prepare("SELECT id, name, price, stock, images_json FROM products WHERE id = ? AND is_active = 1");
    $pStmt->execute([$productId]);
    $product = $pStmt->fetch();
    if (!$product) jsonResponse(['success' => false, 'message' => 'Produit introuvable'], 404);
    if ($product['stock'] < $qty) jsonResponse(['success' => false, 'message' => 'Stock insuffisant'], 422);

    // Upsert cart item
    $db->prepare("
        INSERT INTO cart_items (session_id, product_id, quantity, size)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE quantity = LEAST(quantity + VALUES(quantity), 10)
    ")->execute([$sessionId, $productId, $qty, $size]);

    $items  = getCartItems($db, $sessionId);
    $totals = calcCartTotals($items);
    jsonResponse(['success' => true, 'message' => $product['name'] . ' ajouté au panier', 'data' => $items, 'totals' => $totals]);
}

// ── PUT /api/cart/update ───────────────────────────────────────
if ($method === 'PUT') {
    $body      = getJsonBody();
    $productId = (int)($body['product_id'] ?? 0);
    $qty       = (int)($body['quantity'] ?? 0);
    $size      = trim($body['size'] ?? '');

    if ($qty <= 0) {
        $db->prepare("DELETE FROM cart_items WHERE session_id = ? AND product_id = ?")->execute([$sessionId, $productId]);
    } else {
        $db->prepare("UPDATE cart_items SET quantity = ? WHERE session_id = ? AND product_id = ?")->execute([$qty, $sessionId, $productId]);
    }

    $items  = getCartItems($db, $sessionId);
    $totals = calcCartTotals($items);
    jsonResponse(['success' => true, 'data' => $items, 'totals' => $totals]);
}

// ── DELETE /api/cart/clear ─────────────────────────────────────
if ($method === 'DELETE') {
    $body      = getJsonBody();
    $productId = (int)($body['product_id'] ?? 0);

    if ($productId) {
        $db->prepare("DELETE FROM cart_items WHERE session_id = ? AND product_id = ?")->execute([$sessionId, $productId]);
    } else {
        $db->prepare("DELETE FROM cart_items WHERE session_id = ?")->execute([$sessionId]);
    }

    $items  = getCartItems($db, $sessionId);
    $totals = calcCartTotals($items);
    jsonResponse(['success' => true, 'message' => 'Panier mis à jour', 'data' => $items, 'totals' => $totals]);
}

jsonResponse(['success' => false, 'message' => 'Méthode non supportée'], 405);
