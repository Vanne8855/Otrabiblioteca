<?php
// ============================================================
// api/ventas/index.php — CRUD Ventas [JWT requerido]
// ============================================================

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/JWT.php';
require_once __DIR__ . '/../../middleware/auth.php';

$method  = $_SERVER['REQUEST_METHOD'];
$id      = isset($_GET['id'])     ? (int)$_GET['id']     : null;
$action  = isset($_GET['action']) ? trim($_GET['action']) : null;
$payload = requireAuth();

try { $pdo = Database::getInstance(); }
catch (Exception $e) { respond(false, null, 'Error BD: ' . $e->getMessage(), 500); }

// ---- GET ----
if ($method === 'GET') {

    // Resumen estadístico (admin)
    if ($action === 'resumen') {
        if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
        $row = $pdo->query(
            'SELECT
                COUNT(*) AS total_ventas,
                COALESCE(SUM(total),0) AS ingresos_totales,
                SUM(estado_venta="pendiente")  AS pendientes,
                SUM(estado_venta="procesando") AS procesando,
                SUM(estado_venta="enviado")    AS enviados,
                SUM(estado_venta="entregado")  AS entregados,
                SUM(estado_venta="cancelado")  AS cancelados
             FROM Ventas'
        )->fetch();
        respond(true, ['resumen' => $row]);
    }

    // Detalle de una venta
    if ($id) {
        $stmt = $pdo->prepare(
            'SELECT v.*, l.titulo, l.autor, l.imagen_url,
                    c.nombre AS nombre_cliente, c.correo AS correo_cliente
             FROM Ventas v
             JOIN Libros l   ON v.id_libro   = l.id_libro
             JOIN Clientes c ON v.id_cliente = c.id_cliente
             WHERE v.id_venta = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $venta = $stmt->fetch();
        if (!$venta) respond(false, null, 'Venta no encontrada', 404);
        if ($payload['rol'] !== 'admin' && (int)$venta['id_cliente'] !== (int)$payload['id_cliente']) {
            respond(false, null, 'Acceso denegado', 403);
        }

        $sp = $pdo->prepare('SELECT * FROM Pagos WHERE id_venta = ? LIMIT 1');
        $sp->execute([$id]);
        $venta['pago'] = $sp->fetch() ?: null;

        respond(true, ['venta' => $venta]);
    }

    // Listado
    if ($payload['rol'] === 'admin') {
        $stmt = $pdo->query(
            'SELECT v.id_venta, v.fecha_venta, v.total, v.estado_venta,
                    v.cantidad_venta, l.titulo, c.nombre AS cliente
             FROM Ventas v
             JOIN Libros l   ON v.id_libro   = l.id_libro
             JOIN Clientes c ON v.id_cliente = c.id_cliente
             ORDER BY v.fecha_venta DESC'
        );
    } else {
        $stmt = $pdo->prepare(
            'SELECT v.id_venta, v.fecha_venta, v.total, v.estado_venta,
                    v.cantidad_venta, l.titulo, l.imagen_url
             FROM Ventas v
             JOIN Libros l ON v.id_libro = l.id_libro
             WHERE v.id_cliente = ?
             ORDER BY v.fecha_venta DESC'
        );
        $stmt->execute([$payload['id_cliente']]);
    }
    respond(true, ['ventas' => $stmt->fetchAll()]);
}

// ---- POST (crear venta) ----
if ($method === 'POST') {
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    foreach (['id_libro','cantidad_venta','metodo_pago','direccion_envio','ciudad','estado','codigo_postal'] as $f) {
        if (empty($body[$f])) respond(false, null, "Campo '$f' requerido", 400);
    }

    $idLibro  = (int)$body['id_libro'];
    $cantidad = (int)$body['cantidad_venta'];

    $pdo->beginTransaction();
    try {
        $stmtL = $pdo->prepare('SELECT precio, cantidad_disponible, titulo FROM Libros WHERE id_libro = ? FOR UPDATE');
        $stmtL->execute([$idLibro]);
        $libro = $stmtL->fetch();

        if (!$libro) throw new Exception('Libro no encontrado');
        if ((int)$libro['cantidad_disponible'] < $cantidad) {
            throw new Exception('Stock insuficiente. Disponible: ' . $libro['cantidad_disponible']);
        }

        $total = round((float)$libro['precio'] * $cantidad, 2);

        $stmtV = $pdo->prepare(
            'INSERT INTO Ventas (id_cliente, id_libro, cantidad_venta, total,
             direccion_envio, ciudad, estado, codigo_postal, latitud, longitud, referencia, instrucciones)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmtV->execute([
            $payload['id_cliente'], $idLibro, $cantidad, $total,
            $body['direccion_envio'], $body['ciudad'], $body['estado'], $body['codigo_postal'],
            $body['latitud']       ?? null,
            $body['longitud']      ?? null,
            $body['referencia']    ?? null,
            $body['instrucciones'] ?? null,
        ]);
        $idVenta = (int)$pdo->lastInsertId();

        $stmtP = $pdo->prepare(
            'INSERT INTO Pagos (id_venta, metodo_pago, numero_tarjeta_ultimos4, nombre_titular)
             VALUES (?,?,?,?)'
        );
        $stmtP->execute([
            $idVenta,
            $body['metodo_pago'],
            $body['ultimos4']       ?? null,
            $body['nombre_titular'] ?? null,
        ]);

        $pdo->prepare('UPDATE Libros SET cantidad_disponible = cantidad_disponible - ? WHERE id_libro = ?')
            ->execute([$cantidad, $idLibro]);

        $pdo->commit();
        respond(true, [
            'id_venta' => $idVenta,
            'total'    => $total,
            'titulo'   => $libro['titulo'],
        ], 'Compra realizada con éxito', 201);

    } catch (Exception $e) {
        $pdo->rollBack();
        respond(false, null, $e->getMessage(), 400);
    }
}

// ---- PUT (cambiar estado) ----
if ($method === 'PUT') {
    if ($payload['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $estado = $body['estado_venta'] ?? '';
    $valid  = ['pendiente','procesando','enviado','entregado','cancelado'];

    if (!in_array($estado, $valid)) {
        respond(false, null, 'Estado inválido. Valores: ' . implode(', ', $valid), 400);
    }

    $stmt = $pdo->prepare('UPDATE Ventas SET estado_venta = ? WHERE id_venta = ?');
    $stmt->execute([$estado, $id]);
    if ($stmt->rowCount() === 0) respond(false, null, 'Venta no encontrada', 404);
    respond(true, null, 'Estado actualizado');
}

// ---- DELETE (cancelar) ----
if ($method === 'DELETE') {
    if (!$id) respond(false, null, 'ID requerido', 400);

    $check = $pdo->prepare('SELECT id_cliente, estado_venta FROM Ventas WHERE id_venta = ? LIMIT 1');
    $check->execute([$id]);
    $v = $check->fetch();
    if (!$v) respond(false, null, 'Venta no encontrada', 404);

    if ($payload['rol'] !== 'admin' && (int)$v['id_cliente'] !== (int)$payload['id_cliente']) {
        respond(false, null, 'Acceso denegado', 403);
    }
    if (in_array($v['estado_venta'], ['enviado','entregado'])) {
        respond(false, null, 'No se puede cancelar una venta ya enviada o entregada', 400);
    }

    $pdo->prepare('UPDATE Ventas SET estado_venta = "cancelado" WHERE id_venta = ?')->execute([$id]);
    respond(true, null, 'Venta cancelada');
}

respond(false, null, 'Método no permitido', 405);
