<?php
// ============================================================
// api/pagos/index.php — CRUD Pagos [JWT requerido]
// ============================================================

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/JWT.php';
require_once __DIR__ . '/../../middleware/auth.php';

$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id'])    ? (int)$_GET['id']    : null;
$idVenta = isset($_GET['venta']) ? (int)$_GET['venta'] : null;
$payload = requireAuth();

try { $pdo = Database::getInstance(); }
catch (Exception $e) { respond(false, null, 'Error BD: ' . $e->getMessage(), 500); }

// ---- GET ----
if ($method === 'GET') {

    if ($idVenta) {
        $stmt = $pdo->prepare(
            'SELECT p.*, v.id_cliente, v.total AS total_venta
             FROM Pagos p JOIN Ventas v ON p.id_venta = v.id_venta
             WHERE p.id_venta = ? LIMIT 1'
        );
        $stmt->execute([$idVenta]);
        $pago = $stmt->fetch();
        if (!$pago) respond(false, null, 'Pago no encontrado', 404);
        if ($payload['rol'] !== 'admin' && (int)$pago['id_cliente'] !== (int)$payload['id_cliente']) {
            respond(false, null, 'Acceso denegado', 403);
        }
        respond(true, ['pago' => $pago]);
    }

    if ($id) {
        $stmt = $pdo->prepare(
            'SELECT p.*, v.id_cliente, v.total AS total_venta, l.titulo
             FROM Pagos p
             JOIN Ventas v ON p.id_venta = v.id_venta
             JOIN Libros l ON v.id_libro = l.id_libro
             WHERE p.id_pago = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $pago = $stmt->fetch();
        if (!$pago) respond(false, null, 'Pago no encontrado', 404);
        if ($payload['rol'] !== 'admin' && (int)$pago['id_cliente'] !== (int)$payload['id_cliente']) {
            respond(false, null, 'Acceso denegado', 403);
        }
        respond(true, ['pago' => $pago]);
    }

    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);

    $rows = $pdo->query(
        'SELECT p.*, c.nombre AS cliente, l.titulo, v.total AS total_venta
         FROM Pagos p
         JOIN Ventas v   ON p.id_venta   = v.id_venta
         JOIN Clientes c ON v.id_cliente = c.id_cliente
         JOIN Libros l   ON v.id_libro   = l.id_libro
         ORDER BY p.fecha_pago DESC'
    )->fetchAll();
    respond(true, ['pagos' => $rows]);
}

// ---- POST ----
if ($method === 'POST') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    if (empty($body['id_venta']) || empty($body['metodo_pago'])) {
        respond(false, null, 'id_venta y metodo_pago son requeridos', 400);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO Pagos (id_venta, metodo_pago, numero_tarjeta_ultimos4, nombre_titular, estado_pago)
         VALUES (?,?,?,?,?)'
    );
    $stmt->execute([
        (int)$body['id_venta'],
        $body['metodo_pago'],
        $body['ultimos4']      ?? null,
        $body['nombre_titular']?? null,
        $body['estado_pago']   ?? 'aprobado',
    ]);
    respond(true, ['id_pago' => (int)$pdo->lastInsertId()], 'Pago registrado', 201);
}

// ---- PUT ----
if ($method === 'PUT') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $estado = $body['estado_pago'] ?? '';
    if (!in_array($estado, ['pendiente','aprobado','rechazado'])) {
        respond(false, null, 'Estado inválido', 400);
    }

    $stmt = $pdo->prepare('UPDATE Pagos SET estado_pago = ? WHERE id_pago = ?');
    $stmt->execute([$estado, $id]);
    if ($stmt->rowCount() === 0) respond(false, null, 'Pago no encontrado', 404);
    respond(true, null, 'Pago actualizado');
}

// ---- DELETE ----
if ($method === 'DELETE') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    $stmt = $pdo->prepare('DELETE FROM Pagos WHERE id_pago = ?');
    $stmt->execute([$id]);
    if ($stmt->rowCount() === 0) respond(false, null, 'Pago no encontrado', 404);
    respond(true, null, 'Pago eliminado');
}

respond(false, null, 'Método no permitido', 405);
