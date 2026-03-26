<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/JWT.php';
require_once __DIR__ . '/../../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? trim($_GET['action']) : 'login';

// ── LOGIN ──────────────────────────────────────────────────
if ($method === 'POST' && $action === 'login') {
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $correo   = trim($body['correo']   ?? '');
    $password = trim($body['password'] ?? '');

    if (!$correo || !$password)
        respond(false, null, 'Correo y contraseña son requeridos', 400);
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL))
        respond(false, null, 'Formato de correo inválido', 400);

    try {
        $pdo  = Database::getInstance();
        $stmt = $pdo->prepare(
            'SELECT id_cliente, nombre, correo, contrasena, telefono
             FROM Clientes WHERE correo = ? AND activo = 1 LIMIT 1'
        );
        $stmt->execute([$correo]);
        $c = $stmt->fetch();

        if (!$c || !password_verify($password, $c['contrasena']))
            respond(false, null, 'Credenciales incorrectas', 401);

        $rol   = esAdmin($c['correo']) ? 'admin' : 'cliente';
        $token = JWT::generate([
            'id_cliente' => (int)$c['id_cliente'],
            'nombre'     => $c['nombre'],
            'correo'     => $c['correo'],
            'rol'        => $rol,
        ]);

        respond(true, [
            'token'  => $token,
            'expiry' => JWT_EXPIRY,
            'user'   => [
                'id_cliente' => (int)$c['id_cliente'],
                'nombre'     => $c['nombre'],
                'correo'     => $c['correo'],
                'telefono'   => $c['telefono'] ?? '',
                'rol'        => $rol,
            ]
        ], 'Login exitoso');
    } catch (Exception $e) {
        respond(false, null, 'Error del servidor: ' . $e->getMessage(), 500);
    }
}

// ── REGISTER ──────────────────────────────────────────────
if ($method === 'POST' && $action === 'register') {
    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $nombre   = trim($body['nombre']   ?? '');
    $correo   = trim($body['correo']   ?? '');
    $password = trim($body['password'] ?? '');
    $telefono = trim($body['telefono'] ?? '');

    if (!$nombre || !$correo || !$password)
        respond(false, null, 'Nombre, correo y contraseña son requeridos', 400);
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL))
        respond(false, null, 'Correo inválido', 400);
    if (strlen($password) < 6)
        respond(false, null, 'La contraseña debe tener al menos 6 caracteres', 400);

    try {
        $pdo = Database::getInstance();
        $chk = $pdo->prepare('SELECT id_cliente FROM Clientes WHERE correo = ? LIMIT 1');
        $chk->execute([$correo]);
        if ($chk->fetch()) respond(false, null, 'El correo ya está registrado', 409);

        $stmt = $pdo->prepare(
            'INSERT INTO Clientes (nombre, correo, contrasena, telefono) VALUES (?,?,?,?)'
        );
        $stmt->execute([
            htmlspecialchars($nombre), $correo,
            password_hash($password, PASSWORD_BCRYPT),
            $telefono ?: null,
        ]);
        respond(true, ['id_cliente' => (int)$pdo->lastInsertId()], 'Registro exitoso', 201);
    } catch (Exception $e) {
        respond(false, null, 'Error: ' . $e->getMessage(), 500);
    }
}

// ── ME ────────────────────────────────────────────────────
if ($method === 'GET' && $action === 'me') {
    $payload = requireAuth();
    try {
        $pdo  = Database::getInstance();
        $stmt = $pdo->prepare(
            'SELECT id_cliente, nombre, correo, telefono, fecha_registro
             FROM Clientes WHERE id_cliente = ? AND activo = 1 LIMIT 1'
        );
        $stmt->execute([$payload['id_cliente']]);
        $u = $stmt->fetch();
        if (!$u) respond(false, null, 'Usuario no encontrado', 404);
        $u['rol'] = esAdmin($u['correo']) ? 'admin' : 'cliente';
        respond(true, ['user' => $u]);
    } catch (Exception $e) {
        respond(false, null, $e->getMessage(), 500);
    }
}

// ── REFRESH ───────────────────────────────────────────────
if ($method === 'POST' && $action === 'refresh') {
    $p = requireAuth();
    respond(true, [
        'token'  => JWT::generate([
            'id_cliente' => $p['id_cliente'],
            'nombre'     => $p['nombre'],
            'correo'     => $p['correo'],
            'rol'        => $p['rol'],
        ]),
        'expiry' => JWT_EXPIRY
    ], 'Token renovado');
}

respond(false, null, "Endpoint no encontrado: $method/$action", 404);
