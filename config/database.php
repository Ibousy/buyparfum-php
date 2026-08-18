<?php
/**
 * BuyParfum — Configuration de la base de données
 * Modifiez ces paramètres selon votre environnement
 */

define('DB_HOST',     getenv('DB_HOST')     ?: 'localhost');
define('DB_PORT',     getenv('DB_PORT')     ?: '3306');
define('DB_NAME',     getenv('DB_NAME')     ?: 'buyparfum');
define('DB_USER',     getenv('DB_USER')     ?: 'root');
define('DB_PASS',     getenv('DB_PASS')     ?: '');
define('DB_CHARSET',  'utf8mb4');

define('APP_NAME',    'BuyParfum');
define('APP_URL',     getenv('APP_URL')     ?: 'http://localhost:8080');
define('APP_ENV',     getenv('APP_ENV')     ?: 'development');
define('JWT_SECRET',  getenv('JWT_SECRET')  ?: 'buyparfum_secret_key_change_in_production');
define('PAYPAL_CLIENT_ID', getenv('PAYPAL_CLIENT_ID') ?: 'sb'); // 'sb' = sandbox

/** Connexion PDO singleton */
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT
             . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Erreur de connexion à la base de données.']));
        }
    }
    return $pdo;
}

/** Headers CORS + JSON pour l'API */
function apiHeaders(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: ' . APP_URL);
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Session-Id');
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit(0); }
}

/** Réponse JSON */
function jsonResponse(array $data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Lire le body JSON */
function getJsonBody(): array {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

/** Authentification par token */
function getAuthUser(): ?array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/Bearer\s+(.+)/i', $header, $m)) return null;
    $token = $m[1];
    $db = getDB();
    $stmt = $db->prepare("
        SELECT u.* FROM users u
        JOIN auth_tokens t ON t.user_id = u.id
        WHERE t.token = ? AND t.expires_at > NOW() AND u.is_active = 1
    ");
    $stmt->execute([$token]);
    return $stmt->fetch() ?: null;
}

/** Exiger auth */
function requireAuth(): array {
    $user = getAuthUser();
    if (!$user) jsonResponse(['success' => false, 'message' => 'Non authentifié'], 401);
    return $user;
}

/** Exiger rôle admin */
function requireAdmin(): array {
    $user = requireAuth();
    if ($user['role'] !== 'admin') jsonResponse(['success' => false, 'message' => 'Accès refusé'], 403);
    return $user;
}

/** Calculer totaux panier */
function calcCartTotals(array $items, string $deliveryMethod = 'standard', ?array $coupon = null): array {
    $subtotal = array_sum(array_map(fn($i) => $i['price'] * $i['quantity'], $items));
    $discount = 0;
    if ($coupon) {
        $discount = $coupon['type'] === 'percent'
            ? round($subtotal * $coupon['value'] / 100)
            : (float)$coupon['value'];
    }
    $ship = match($deliveryMethod) {
        'pickup'  => 0,
        'express' => 5000,
        default   => ($subtotal - $discount >= 15000) ? 0 : 2000,
    };
    return [
        'subtotal' => $subtotal,
        'discount' => $discount,
        'shipping' => $ship,
        'total'    => max(0, $subtotal - $discount + $ship),
        'count'    => array_sum(array_column($items, 'quantity')),
    ];
}
