<?php
require_once __DIR__ . '/../config/database.php';
apiHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$db     = getDB();
$id     = $_GET['id'] ?? null;
$action = $_GET['action'] ?? '';

// ── GET /api/orders ────────────────────────────────────────────
if ($method === 'GET' && !$id) {
    $user    = requireAuth();
    $isAdmin = $user['role'] === 'admin';
    $page    = max((int)($_GET['page'] ?? 1), 1);
    $perPage = 10;
    $offset  = ($page - 1) * $perPage;

    if ($isAdmin) {
        $stmt = $db->prepare("SELECT o.*, u.name AS customer_name, u.email AS customer_email FROM orders o LEFT JOIN users u ON u.id = o.user_id ORDER BY o.created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute();
    } else {
        $stmt = $db->prepare("SELECT * FROM orders WHERE user_id = ? ORDER BY created_at DESC LIMIT $perPage OFFSET $offset");
        $stmt->execute([$user['id']]);
    }
    $orders = $stmt->fetchAll();
    jsonResponse(['success' => true, 'data' => $orders]);
}

// ── GET /api/orders/{id} ───────────────────────────────────────
if ($method === 'GET' && $id) {
    $user  = requireAuth();
    $isAdm = $user['role'] === 'admin';

    $stmt = $db->prepare("SELECT * FROM orders WHERE id = ?" . ($isAdm ? '' : ' AND user_id = ?'));
    $params = $isAdm ? [$id] : [$id, $user['id']];
    $stmt->execute($params);
    $order = $stmt->fetch();
    if (!$order) jsonResponse(['success' => false, 'message' => 'Commande introuvable'], 404);

    $iStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $iStmt->execute([$id]);
    $order['items'] = $iStmt->fetchAll();

    jsonResponse(['success' => true, 'data' => $order]);
}

// ── POST /api/orders ───────────────────────────────────────────
if ($method === 'POST' && !$id) {
    $body = getJsonBody();
    $user = getAuthUser(); // optional auth

    // Validate required fields
    $required = ['shipping_name','shipping_email','shipping_phone','shipping_address','shipping_city','shipping_country','payment_method','delivery_method'];
    foreach ($required as $f) {
        if (empty($body[$f])) jsonResponse(['success' => false, 'message' => "Champ requis : $f"], 422);
    }

    // Validate items
    $items = $body['items'] ?? [];
    if (empty($items)) jsonResponse(['success' => false, 'message' => 'Aucun article dans la commande'], 422);

    // Validate coupon
    $couponData = null;
    if (!empty($body['coupon_code'])) {
        $cStmt = $db->prepare("SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND (expires_at IS NULL OR expires_at > NOW()) AND (max_uses IS NULL OR uses_count < max_uses)");
        $cStmt->execute([strtoupper(trim($body['coupon_code']))]);
        $couponData = $cStmt->fetch() ?: null;
    }

    // Calculate totals + check stock
    $subtotal   = 0;
    $orderItems = [];
    $db->beginTransaction();

    try {
        foreach ($items as $item) {
            $pId  = (int)($item['product_id'] ?? 0);
            $qty  = max(1, (int)($item['quantity'] ?? 1));

            $pStmt = $db->prepare("SELECT * FROM products WHERE id = ? AND is_active = 1 AND deleted_at IS NULL FOR UPDATE");
            $pStmt->execute([$pId]);
            $product = $pStmt->fetch();
            if (!$product) {
                $db->rollBack();
                jsonResponse(['success' => false, 'message' => "Produit ID $pId introuvable"], 422);
            }
            if ($product['stock'] < $qty) {
                $db->rollBack();
                jsonResponse(['success' => false, 'message' => "Stock insuffisant pour {$product['name']}"], 422);
            }

            $lineTotal   = (float)$product['price'] * $qty;
            $subtotal   += $lineTotal;
            $imgs        = json_decode($product['images_json'], true) ?? [];
            $orderItems[] = [
                'product_id'   => $pId,
                'product_name' => $product['name'],
                'product_img'  => $imgs[0] ?? null,
                'product_size' => $item['size'] ?? $product['size'],
                'price'        => (float)$product['price'],
                'quantity'     => $qty,
                'subtotal'     => $lineTotal,
            ];

            // Decrement stock
            $db->prepare("UPDATE products SET stock = stock - ?, sold_count = sold_count + ? WHERE id = ?")
               ->execute([$qty, $qty, $pId]);
        }

        $totals = calcCartTotals($orderItems, $body['delivery_method'], $couponData);

        $orderNum = 'BP-' . strtoupper(substr(uniqid('', true), -8));

        $db->prepare("
            INSERT INTO orders (user_id, order_number, status, payment_status, payment_method,
                subtotal, discount, shipping_cost, total, currency, coupon_code,
                shipping_name, shipping_email, shipping_phone, shipping_address,
                shipping_city, shipping_country, shipping_zip, delivery_method, notes)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)
        ")->execute([
            $user['id']                     ?? null,
            $orderNum,
            'pending',
            'pending',
            $body['payment_method'],
            $totals['subtotal'],
            $totals['discount'],
            $totals['shipping'],
            $totals['total'],
            'NGN',
            $couponData['code']             ?? null,
            $body['shipping_name'],
            $body['shipping_email'],
            $body['shipping_phone'],
            $body['shipping_address'],
            $body['shipping_city'],
            $body['shipping_country'],
            $body['shipping_zip']           ?? null,
            $body['delivery_method'],
            $body['notes']                  ?? null,
        ]);

        $orderId = $db->lastInsertId();

        foreach ($orderItems as $item) {
            $db->prepare("INSERT INTO order_items (order_id, product_id, product_name, product_img, product_size, price, quantity, subtotal) VALUES (?,?,?,?,?,?,?,?)")
               ->execute([$orderId, $item['product_id'], $item['product_name'], $item['product_img'], $item['product_size'], $item['price'], $item['quantity'], $item['subtotal']]);
        }

        // Update coupon uses
        if ($couponData) {
            $db->prepare("UPDATE coupons SET uses_count = uses_count + 1 WHERE id = ?")->execute([$couponData['id']]);
        }

        // Clear cart if session provided
        $sid = $_SERVER['HTTP_X_SESSION_ID'] ?? null;
        if ($sid) {
            $db->prepare("DELETE FROM cart_items WHERE session_id = ?")->execute([$sid]);
        }

        $db->commit();

        $oStmt = $db->prepare("SELECT * FROM orders WHERE id = ?");
        $oStmt->execute([$orderId]);
        $order = $oStmt->fetch();
        $order['items'] = $orderItems;

        jsonResponse(['success' => true, 'message' => "Commande {$orderNum} créée", 'data' => $order], 201);

    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Erreur lors de la création de la commande'], 500);
    }
}

// ── PUT /api/orders/{id}/status ────────────────────────────────
if ($method === 'PUT' && $id && $action === 'status') {
    requireAdmin();
    $body   = getJsonBody();
    $status = $body['status'] ?? '';
    $payStatus = $body['payment_status'] ?? null;

    $allowed = ['pending','confirmed','processing','shipped','delivered','cancelled','refunded'];
    if (!in_array($status, $allowed)) jsonResponse(['success' => false, 'message' => 'Statut invalide'], 422);

    $updates = "status = ?";
    $params  = [$status];
    if ($payStatus) { $updates .= ", payment_status = ?"; $params[] = $payStatus; }
    if ($status === 'shipped') { $updates .= ", shipped_at = NOW()"; }
    if ($status === 'delivered') { $updates .= ", delivered_at = NOW()"; }
    $params[] = $id;

    $db->prepare("UPDATE orders SET $updates WHERE id = ?")->execute($params);
    jsonResponse(['success' => true, 'message' => 'Commande mise à jour']);
}

// ── POST /api/orders/{id}/cancel ──────────────────────────────
if ($method === 'POST' && $id && $action === 'cancel') {
    $user  = requireAuth();
    $isAdm = $user['role'] === 'admin';

    $stmt = $db->prepare("SELECT * FROM orders WHERE id = ?" . ($isAdm ? '' : ' AND user_id = ?'));
    $stmt->execute($isAdm ? [$id] : [$id, $user['id']]);
    $order = $stmt->fetch();
    if (!$order) jsonResponse(['success' => false, 'message' => 'Commande introuvable'], 404);
    if (!in_array($order['status'], ['pending','confirmed'])) {
        jsonResponse(['success' => false, 'message' => 'Cette commande ne peut plus être annulée'], 422);
    }

    // Restore stock
    $iStmt = $db->prepare("SELECT * FROM order_items WHERE order_id = ?");
    $iStmt->execute([$id]);
    foreach ($iStmt->fetchAll() as $item) {
        if ($item['product_id']) {
            $db->prepare("UPDATE products SET stock = stock + ?, sold_count = GREATEST(sold_count - ?, 0) WHERE id = ?")
               ->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
        }
    }

    $db->prepare("UPDATE orders SET status = 'cancelled' WHERE id = ?")->execute([$id]);
    jsonResponse(['success' => true, 'message' => 'Commande annulée']);
}

jsonResponse(['success' => false, 'message' => 'Route non trouvée'], 404);
