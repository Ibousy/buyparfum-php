<?php
/**
 * BuyParfum — Router principal
 * Point d'entrée unique pour toutes les requêtes
 */
require_once __DIR__ . '/config/database.php';

$uri    = strtok($_SERVER['REQUEST_URI'], '?');
$uri    = rtrim($uri, '/') ?: '/';
$method = $_SERVER['REQUEST_METHOD'];

// ── API ROUTES ────────────────────────────────────────────────
if (str_starts_with($uri, '/api/')) {
    header('Content-Type: application/json; charset=utf-8');

    // Products
    if (preg_match('#^/api/products(/(.+))?$#', $uri, $m)) {
        $_GET['slug'] = $m[2] ?? '';
        require __DIR__ . '/api/products.php';
        exit;
    }
    // Cart
    if (str_starts_with($uri, '/api/cart')) {
        require __DIR__ . '/api/cart.php';
        exit;
    }
    // Auth
    if (preg_match('#^/api/auth/(\w+)$#', $uri, $m)) {
        $_GET['action'] = $m[1];
        require __DIR__ . '/api/auth.php';
        exit;
    }
    // Orders
    if (preg_match('#^/api/orders(/(\d+)(/(\w+))?)?$#', $uri, $m)) {
        $_GET['id']     = $m[2] ?? null;
        $_GET['action'] = $m[4] ?? '';
        require __DIR__ . '/api/orders.php';
        exit;
    }
    // Misc (categories, sliders, coupons, newsletter, wishlist)
    if (preg_match('#^/api/(\w+)#', $uri, $m)) {
        $_GET['endpoint'] = $m[1];
        require __DIR__ . '/api/misc.php';
        exit;
    }

    http_response_code(404);
    echo json_encode(['success' => false, 'message' => 'Route API non trouvée']);
    exit;
}

// ── FRONTEND — Servir l'application SPA ──────────────────────
// Toutes les routes web renvoient l'index HTML
require __DIR__ . '/public/index.html';
