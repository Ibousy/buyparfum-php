<?php
require_once __DIR__ . '/../config/database.php';
apiHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$db     = getDB();
$action = $_GET['action'] ?? '';

// ── POST /api/auth/register ────────────────────────────────────
if ($method === 'POST' && $action === 'register') {
    $body  = getJsonBody();
    $name  = trim($body['name']  ?? '');
    $email = strtolower(trim($body['email'] ?? ''));
    $pass  = $body['password'] ?? '';
    $phone = trim($body['phone'] ?? '');

    if (!$name)  jsonResponse(['success' => false, 'message' => 'Nom requis'], 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) jsonResponse(['success' => false, 'message' => 'Email invalide'], 422);
    if (strlen($pass) < 6) jsonResponse(['success' => false, 'message' => 'Mot de passe trop court (min 6 caractères)'], 422);

    $dup = $db->prepare("SELECT id FROM users WHERE email = ?");
    $dup->execute([$email]);
    if ($dup->fetch()) jsonResponse(['success' => false, 'message' => 'Email déjà utilisé'], 409);

    $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);
    $db->prepare("INSERT INTO users (name, email, password_hash, phone, role) VALUES (?,?,?,?,'customer')")
       ->execute([$name, $email, $hash, $phone]);

    $userId = $db->lastInsertId();
    $stmt   = $db->prepare("SELECT id, name, email, phone, role, created_at FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user  = $stmt->fetch();
    $token = generateToken($db, $userId);

    jsonResponse(['success' => true, 'message' => 'Compte créé avec succès', 'user' => $user, 'token' => $token], 201);
}

// ── POST /api/auth/login ───────────────────────────────────────
if ($method === 'POST' && $action === 'login') {
    $body  = getJsonBody();
    $email = strtolower(trim($body['email'] ?? ''));
    $pass  = $body['password'] ?? '';

    $stmt = $db->prepare("SELECT * FROM users WHERE email = ? AND is_active = 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($pass, $user['password_hash'])) {
        jsonResponse(['success' => false, 'message' => 'Identifiants incorrects'], 401);
    }

    $token = generateToken($db, $user['id']);
    unset($user['password_hash'], $user['remember_token']);

    jsonResponse(['success' => true, 'user' => $user, 'token' => $token]);
}

// ── POST /api/auth/logout ──────────────────────────────────────
if ($method === 'POST' && $action === 'logout') {
    $user = requireAuth();
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    preg_match('/Bearer\s+(.+)/i', $header, $m);
    if (!empty($m[1])) {
        $db->prepare("DELETE FROM auth_tokens WHERE token = ?")->execute([$m[1]]);
    }
    jsonResponse(['success' => true, 'message' => 'Déconnexion réussie']);
}

// ── GET /api/auth/me ───────────────────────────────────────────
if ($method === 'GET' && $action === 'me') {
    $user = requireAuth();
    unset($user['password_hash'], $user['remember_token']);
    jsonResponse(['success' => true, 'user' => $user]);
}

// ── PUT /api/auth/profile ──────────────────────────────────────
if ($method === 'PUT' && $action === 'profile') {
    $user = requireAuth();
    $body = getJsonBody();
    $name    = trim($body['name']    ?? $user['name']);
    $phone   = trim($body['phone']   ?? '');
    $address = trim($body['address'] ?? '');
    $city    = trim($body['city']    ?? '');
    $country = trim($body['country'] ?? '');

    $db->prepare("UPDATE users SET name=?, phone=?, address=?, city=?, country=? WHERE id=?")
       ->execute([$name, $phone, $address, $city, $country, $user['id']]);

    $stmt = $db->prepare("SELECT id,name,email,phone,address,city,country,role,created_at FROM users WHERE id=?");
    $stmt->execute([$user['id']]);
    jsonResponse(['success' => true, 'user' => $stmt->fetch()]);
}

// ── PUT /api/auth/password ─────────────────────────────────────
if ($method === 'PUT' && $action === 'password') {
    $user = requireAuth();
    $body = getJsonBody();
    $current = $body['current_password'] ?? '';
    $new     = $body['new_password']     ?? '';

    $stmt = $db->prepare("SELECT password_hash FROM users WHERE id = ?");
    $stmt->execute([$user['id']]);
    $row = $stmt->fetch();

    if (!password_verify($current, $row['password_hash'])) {
        jsonResponse(['success' => false, 'message' => 'Mot de passe actuel incorrect'], 422);
    }
    if (strlen($new) < 6) {
        jsonResponse(['success' => false, 'message' => 'Nouveau mot de passe trop court (min 6)'], 422);
    }

    $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
    $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $user['id']]);
    jsonResponse(['success' => true, 'message' => 'Mot de passe modifié']);
}

function generateToken(PDO $db, int $userId): string {
    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+30 days'));
    $db->prepare("INSERT INTO auth_tokens (user_id, token, expires_at) VALUES (?,?,?)")
       ->execute([$userId, $token, $expires]);
    return $token;
}

jsonResponse(['success' => false, 'message' => 'Route non trouvée'], 404);
