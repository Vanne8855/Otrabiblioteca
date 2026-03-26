<?php
// ============================================================
// middleware/auth.php — Middleware JWT
// ============================================================

require_once __DIR__ . '/JWT.php';

function requireAuth(): array {
    try {
        $token   = JWT::fromHeader();
        $payload = JWT::validate($token);
        return $payload;
    } catch (Exception $e) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        exit();
    }
}

function requireAdmin(): array {
    $payload = requireAuth();
    if (($payload['rol'] ?? '') !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Acceso denegado: se requiere rol admin.']);
        exit();
    }
    return $payload;
}

function respond(bool $success, $data = null, string $message = '', int $code = 200): void {
    http_response_code($code);
    $out = ['success' => $success];
    if ($message)     $out['message'] = $message;
    if ($data !== null) {
        if (is_array($data) && array_values($data) === $data) {
            // Array indexado → envolver en 'data'
            $out['data'] = $data;
        } elseif (is_array($data)) {
            // Array asociativo → mezclar en la raíz
            $out = array_merge($out, $data);
        } else {
            $out['data'] = $data;
        }
    }
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}
