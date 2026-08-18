<?php
require_once __DIR__ . '/../config/database.php';
apiHeaders();

$method   = $_SERVER['REQUEST_METHOD'];
$db       = getDB();
$endpoint = $_GET['endpoint'] ?? '';

// ── GET /api/categories ────────────────────────────────────────
if ($endpoint === 'categories' && $method === 'GET') {
    $stmt = $db->query("SELECT c.*, COUNT(p.id) AS product_count FROM categories c LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1 AND p.deleted_at IS NULL WHERE c.is_active = 1 GROUP BY c.id ORDER BY c.sort_order");
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── GET /api/sliders ───────────────────────────────────────────
if ($endpoint === 'sliders' && $method === 'GET') {
    $stmt = $db->query("SELECT * FROM sliders WHERE is_active = 1 ORDER BY sort_order");
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST /api/coupon/validate ──────────────────────────────────
if ($endpoint === 'coupon' && $method === 'POST') {
    $body = getJsonBody();
    $code = strtoupper(trim($body['code'] ?? ''));
    $orderTotal = (float)($body['order_total'] ?? 0);

    if (!$code) jsonResponse(['success' => false, 'message' => 'Code requis'], 422);

    $stmt = $db->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) AND (max_uses IS NULL OR uses_count < max_uses)");
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon) jsonResponse(['success' => false, 'message' => 'Code promo invalide ou expiré'], 422);
    if ($orderTotal < $coupon['min_order']) {
        jsonResponse(['success' => false, 'message' => 'Montant minimum non atteint (₦' . number_format($coupon['min_order']) . ')'], 422);
    }

    $discount = $coupon['type'] === 'percent'
        ? round($orderTotal * $coupon['value'] / 100)
        : (float)$coupon['value'];

    jsonResponse([
        'success'  => true,
        'message'  => 'Code appliqué !',
        'coupon'   => ['code' => $coupon['code'], 'type' => $coupon['type'], 'value' => (float)$coupon['value']],
        'discount' => $discount,
    ]);
}

// ── POST /api/newsletter ───────────────────────────────────────
if ($endpoint === 'newsletter' && $method === 'POST') {
    $body  = getJsonBody();
    $email = strtolower(trim($body['email'] ?? ''));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Email invalide'], 422);
    }
    $db->prepare("INSERT INTO newsletter (email) VALUES (?) ON DUPLICATE KEY UPDATE is_active = 1, subscribed_at = NOW()")->execute([$email]);
    jsonResponse(['success' => true, 'message' => 'Inscription confirmée ! Merci.']);
}

// ── GET /api/wishlist (auth required) ─────────────────────────
if ($endpoint === 'wishlist' && $method === 'GET') {
    $user = requireAuth();
    $stmt = $db->prepare("SELECT w.*, p.name, p.price, p.images_json, p.slug FROM wishlists w JOIN products p ON p.id = w.product_id WHERE w.user_id = ?");
    $stmt->execute([$user['id']]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) { $r['images_json'] = json_decode($r['images_json'], true) ?? []; }
    jsonResponse(['success' => true, 'data' => $rows]);
}

// ── POST /api/wishlist/toggle (auth required) ─────────────────
if ($endpoint === 'wishlist' && $method === 'POST') {
    $user      = requireAuth();
    $body      = getJsonBody();
    $productId = (int)($body['product_id'] ?? 0);
    if (!$productId) jsonResponse(['success' => false, 'message' => 'product_id requis'], 422);

    $exist = $db->prepare("SELECT id FROM wishlists WHERE user_id = ? AND product_id = ?");
    $exist->execute([$user['id'], $productId]);
    if ($exist->fetch()) {
        $db->prepare("DELETE FROM wishlists WHERE user_id = ? AND product_id = ?")->execute([$user['id'], $productId]);
        jsonResponse(['success' => true, 'in_wishlist' => false, 'message' => 'Retiré des favoris']);
    } else {
        $db->prepare("INSERT INTO wishlists (user_id, product_id) VALUES (?,?)")->execute([$user['id'], $productId]);
        jsonResponse(['success' => true, 'in_wishlist' => true, 'message' => 'Ajouté aux favoris']);
    }
}

jsonResponse(['success' => false, 'message' => 'Endpoint non trouvé'], 404);
