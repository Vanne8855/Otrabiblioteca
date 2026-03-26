<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/JWT.php';
require_once __DIR__ . '/../../middleware/auth.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = isset($_GET['id'])     ? (int)$_GET['id']     : null;
$action = isset($_GET['action']) ? trim($_GET['action']) : null;

// SQL base — NO usa vistas, consulta directamente la tabla
// Así funciona aunque las vistas no estén creadas en la BD
define('SQL_CATALOGO',
    "SELECT
        id_libro, titulo, autor, categoria, anio_publicacion,
        descripcion, cantidad_disponible, precio, imagen_url,
        fecha_ingreso,
        CASE
            WHEN cantidad_disponible > 10 THEN 'En Stock'
            WHEN cantidad_disponible BETWEEN 1 AND 10 THEN 'Pocas unidades'
            ELSE 'Agotado'
        END AS estado_stock
     FROM Libros"
);

define('SQL_VENDIDOS',
    "SELECT
        l.id_libro, l.titulo, l.autor, l.categoria, l.precio, l.cantidad_disponible,
        COALESCE(SUM(v.cantidad_venta), 0) AS total_unidades_vendidas,
        COALESCE(SUM(v.total), 0)          AS ingresos_generados,
        COUNT(v.id_venta)                  AS numero_de_ventas
     FROM Libros l
     LEFT JOIN Ventas v ON l.id_libro = v.id_libro
        AND v.estado_venta != 'cancelado'
     GROUP BY l.id_libro, l.titulo, l.autor, l.categoria, l.precio, l.cantidad_disponible
     ORDER BY total_unidades_vendidas DESC"
);

try {
    $pdo = Database::getInstance();
} catch (Exception $e) {
    respond(false, null, 'Error de conexión: ' . $e->getMessage(), 500);
}

// ── GET ───────────────────────────────────────────────────
if ($method === 'GET') {

    // Más vendidos — solo admin
    if ($action === 'stats') {
        $p = requireAuth();
        if ($p['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
        try {
            $rows = $pdo->query(SQL_VENDIDOS . ' LIMIT 10')->fetchAll();
            respond(true, ['libros' => $rows]);
        } catch (Exception $e) {
            respond(false, null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    // Categorías — público
    if ($action === 'categorias') {
        try {
            $rows = $pdo->query(
                'SELECT DISTINCT categoria FROM Libros
                 WHERE categoria IS NOT NULL AND categoria != ""
                 ORDER BY categoria'
            )->fetchAll();
            respond(true, ['categorias' => array_column($rows, 'categoria')]);
        } catch (Exception $e) {
            respond(true, ['categorias' => []]);
        }
    }

    // Un libro por ID — público
    if ($id) {
        try {
            $stmt = $pdo->prepare(SQL_CATALOGO . ' WHERE id_libro = ? LIMIT 1');
            $stmt->execute([$id]);
            $libro = $stmt->fetch();
            if (!$libro) respond(false, null, 'Libro no encontrado', 404);
            respond(true, ['libro' => $libro]);
        } catch (Exception $e) {
            respond(false, null, 'Error: ' . $e->getMessage(), 500);
        }
    }

    // Listado con búsqueda y filtros — PÚBLICO, sin token
    try {
        $where = []; $params = [];

        if (!empty($_GET['q'])) {
            $where[]  = '(titulo LIKE ? OR autor LIKE ?)';
            $params[] = '%' . $_GET['q'] . '%';
            $params[] = '%' . $_GET['q'] . '%';
        }
        if (!empty($_GET['categoria'])) {
            $where[]  = 'categoria = ?';
            $params[] = $_GET['categoria'];
        }

        $sql = SQL_CATALOGO;
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= ' ORDER BY titulo ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $libros = $stmt->fetchAll();

        respond(true, ['libros' => $libros]);

    } catch (Exception $e) {
        respond(false, null, 'Error al obtener libros: ' . $e->getMessage(), 500);
    }
}

// ── POST — crear [admin] ──────────────────────────────────
if ($method === 'POST') {
    $p = requireAuth();
    if ($p['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    foreach (['titulo', 'autor', 'precio'] as $f) {
        if (empty($body[$f])) respond(false, null, "Campo '$f' requerido", 400);
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO Libros
             (titulo, isbn, autor, categoria, anio_publicacion,
              descripcion, cantidad_disponible, precio, imagen_url)
             VALUES (?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([
            htmlspecialchars($body['titulo']),
            $body['isbn']             ?? null,
            htmlspecialchars($body['autor']),
            $body['categoria']        ?? null,
            $body['anio_publicacion'] ?? null,
            $body['descripcion']      ?? null,
            (int)($body['cantidad_disponible'] ?? 0),
            (float)$body['precio'],
            $body['imagen_url']       ?? null,
        ]);
        respond(true, ['id_libro' => (int)$pdo->lastInsertId()], 'Libro creado', 201);
    } catch (Exception $e) {
        respond(false, null, 'Error al crear: ' . $e->getMessage(), 500);
    }
}

// ── PUT — editar [admin] ──────────────────────────────────
if ($method === 'PUT') {
    $p = requireAuth();
    if ($p['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    $body   = json_decode(file_get_contents('php://input'), true) ?? [];
    $campos = ['titulo','isbn','autor','categoria','anio_publicacion',
               'descripcion','cantidad_disponible','precio','imagen_url'];
    $set = []; $params = [];
    foreach ($campos as $f) {
        if (array_key_exists($f, $body)) {
            $set[]    = "$f = ?";
            $params[] = in_array($f, ['titulo','autor','descripcion'])
                ? htmlspecialchars($body[$f]) : $body[$f];
        }
    }
    if (!$set) respond(false, null, 'Sin campos para actualizar', 400);
    $params[] = $id;

    try {
        $stmt = $pdo->prepare('UPDATE Libros SET ' . implode(', ', $set) . ' WHERE id_libro = ?');
        $stmt->execute($params);
        if ($stmt->rowCount() === 0) respond(false, null, 'Libro no encontrado o sin cambios', 404);
        respond(true, null, 'Libro actualizado');
    } catch (Exception $e) {
        respond(false, null, 'Error al actualizar: ' . $e->getMessage(), 500);
    }
}

// ── DELETE — borrar [admin] ───────────────────────────────
if ($method === 'DELETE') {
    $p = requireAuth();
    if ($p['rol'] !== 'admin') respond(false, null, 'Acceso denegado', 403);
    if (!$id) respond(false, null, 'ID requerido', 400);

    try {
        $stmt = $pdo->prepare('DELETE FROM Libros WHERE id_libro = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) respond(false, null, 'Libro no encontrado', 404);
        respond(true, null, 'Libro eliminado');
    } catch (Exception $e) {
        respond(false, null, 'Error al eliminar: ' . $e->getMessage(), 500);
    }
}

respond(false, null, 'Método no permitido', 405);
