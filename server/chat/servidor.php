<?php
// ============================================================
// server/chat/servidor.php — Servidor WebSocket con Ratchet
//
// EJECUTAR en el servidor con:
//   php servidor.php
//
// Escucha en el puerto 8080.
// ============================================================

require __DIR__ . '/vendor/autoload.php';

/**
 * BibliotecaChat — maneja todos los clientes WebSocket
 *
 * Tipos de mensaje JSON:
 *   { "tipo": "mensaje",      "usuario": "...", "mensaje": "..." }
 *   { "tipo": "libro_preview","usuario": "...", "mensaje": "..." }
 *   { "tipo": "sistema",      "usuario": "...", "mensaje": "..." }
 */
class BibliotecaChat implements Ratchet\MessageComponentInterface {

    protected $clients;
    protected $usuarios = []; // resourceId => nombre

    public function __construct() {
        $this->clients = new \SplObjectStorage;
        echo "🚀 Servidor de chat iniciado en ws://localhost:8080/chat\n";
    }

    public function onOpen(Ratchet\ConnectionInterface $conn) {
        $this->clients->attach($conn);
        $total = count($this->clients);
        echo "✅ Nueva conexión #{$conn->resourceId} — Total: $total\n";
    }

    public function onMessage(Ratchet\ConnectionInterface $from, $msg) {
        $datos   = json_decode($msg, true);
        $tipo    = $datos['tipo']    ?? 'mensaje';
        $usuario = htmlspecialchars(trim($datos['usuario'] ?? 'Anónimo'), ENT_QUOTES);
        $texto   = htmlspecialchars(trim($datos['mensaje'] ?? ''), ENT_QUOTES);

        // Guardar nombre del usuario
        $this->usuarios[$from->resourceId] = $usuario;

        echo "💬 [{$tipo}] {$usuario}: {$texto}\n";

        $respuesta = json_encode([
            'tipo'    => $tipo,
            'usuario' => $usuario,
            'mensaje' => $texto,
            'hora'    => date('H:i'),
        ]);

        foreach ($this->clients as $client) {
            if ($tipo === 'libro_preview') {
                // Vista previa: llega a TODOS (incluyendo quien lo envió)
                $client->send($respuesta);
            } else {
                // Mensaje normal: llega a todos MENOS al remitente
                if ($from !== $client) {
                    $client->send($respuesta);
                }
            }
        }
    }

    public function onClose(Ratchet\ConnectionInterface $conn) {
        $nombre = $this->usuarios[$conn->resourceId] ?? 'Usuario';
        $this->clients->detach($conn);
        unset($this->usuarios[$conn->resourceId]);
        $total = count($this->clients);
        echo "👋 Desconectado #{$conn->resourceId} ({$nombre}) — Total: $total\n";
    }

    public function onError(Ratchet\ConnectionInterface $conn, \Exception $e) {
        echo "❌ Error #{$conn->resourceId}: {$e->getMessage()}\n";
        $conn->close();
    }
}

// Iniciar servidor
$app = new Ratchet\App('localhost', 8080);
$app->route('/chat', new BibliotecaChat, ['*']);
$app->run();
