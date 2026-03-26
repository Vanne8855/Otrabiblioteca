<?php
// api/clientes/index.php — CRUD Clientes [JWT requerido]

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/JWT.php';
require_once __DIR__ . '/../../middleware/auth.php';

$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id']) ? (int)$_GET['id'] : null;
$payload = requireAuth();

try { $pdo = Database::getInstance(); }
catch (Exception $e) { respond(false, null, 'Error BD: ' . $e->getMessage(), 500); }

// ---- GET ----
if ($method === 'GET') {
    if ($id) {
        if ($payload['rol'] !== 'admin' && (int)$payload['id_cliente'] !== $id)
            respond(false, null, 'Acceso denegado', 403);

        $stmt = $pdo->prepare(
            'SELECT id_cliente, nombre, correo, telefono, fecha_registro, activo
             FROM Clientes WHERE id_cliente = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $c = $stmt->fetch();
        if (!$c) respond(false, null, 'Cliente no encontrado', 404);
        $c['rol'] = ($c['correo'] === ADMIN_EMAIL) ? 'admin' : 'cliente';
        respond(true, ['cliente' => $c]);
    }

    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);

    $rows = $pdo->query(
        'SELECT id_cliente, nombre, correo, telefono, fecha_registro, activo
         FROM Clientes ORDER BY fecha_registro DESC'
    )->fetchAll();

    // Añadir rol calculado a cada fila
    foreach ($rows as &$r) {
        $r['rol'] = ($r['correo'] === ADMIN_EMAIL) ? 'admin' : 'cliente';
    }
    respond(true, ['clientes' => $rows]);
}

// ---- POST ----
if ($method === 'POST') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    foreach (['nombre','correo','password'] as $f) {
        if (empty($body[$f])) respond(false, null, "Campo '$f' requerido", 400);
    }
    if (!filter_var($body['correo'], FILTER_VALIDATE_EMAIL))
        respond(false, null, 'Correo inválido', 400);

    $check = $pdo->prepare('SELECT id_cliente FROM Clientes WHERE correo = ? LIMIT 1');
    $check->execute([$body['correo']]);
    if ($check->fetch()) respond(false, null, 'El correo ya está registrado', 409);

    $stmt = $pdo->prepare(
        'INSERT INTO Clientes (nombre, correo, contrasena, telefono) VALUES (?,?,?,?)'
    );
    $stmt->execute([
        htmlspecialchars($body['nombre']),
        $body['correo'],
        password_hash($body['password'], PASSWORD_BCRYPT),
        $body['telefono'] ?? null,
    ]);
    respond(true, ['id_cliente' => (int)$pdo->lastInsertId()], 'Cliente creado', 201);
}

// ---- PUT ----
if ($method === 'PUT') {
    if (!$id) respond(false, null, 'ID requerido', 400);
    if ($payload['rol'] !== 'admin' && (int)$payload['id_cliente'] !== $id)
        respond(false, null, 'Acceso denegado', 403);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $set = []; $params = [];

    if (!empty($body['nombre']))   { $set[] = 'nombre = ?';    $params[] = htmlspecialchars($body['nombre']); }
    if (!empty($body['telefono'])) { $set[] = 'telefono = ?';  $params[] = $body['telefono']; }
    if (!empty($body['password'])) { $set[] = 'contrasena = ?';$params[] = password_hash($body['password'], PASSWORD_BCRYPT); }
    if ($payload['rol'] === 'admin' && isset($body['activo'])) {
        $set[] = 'activo = ?'; $params[] = (int)$body['activo'];
    }

    if (!$set) respond(false, null, 'Sin campos para actualizar', 400);
    $params[] = $id;
    $stmt = $pdo->prepare('UPDATE Clientes SET ' . implode(', ', $set) . ' WHERE id_cliente = ?');
    $stmt->execute($params);
    respond(true, null, 'Cliente actualizado');
}

// ---- DELETE (soft delete) ----
if ($method === 'DELETE') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    $pdo->prepare('UPDATE Clientes SET activo = 0 WHERE id_cliente = ?')->execute([$id]);
    respond(true, null, 'Cliente desactivado');
}

respond(false, null, 'Método no permitido', 405);
