<?php
// ============================================================
// middleware/JWT.php — JWT sin dependencias externas
// ============================================================

class JWT {

    public static function generate(array $payload): string {
        $header = self::b64u(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));

        $payload['iat'] = time();
        $payload['exp'] = time() + JWT_EXPIRY;

        $body = self::b64u(json_encode($payload));
        $sig  = hash_hmac('sha256', "$header.$body", JWT_SECRET, true);

        return "$header.$body." . self::b64u($sig);
    }

    public static function validate(string $token): array {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            throw new Exception('Token inválido: estructura incorrecta');
        }

        [$header, $body, $sig] = $parts;

        $expected = hash_hmac('sha256', "$header.$body", JWT_SECRET, true);
        if (!hash_equals(self::b64u($expected), $sig)) {
            throw new Exception('Token inválido: firma incorrecta');
        }

        $data = json_decode(self::b64uDecode($body), true);
        if (!$data) {
            throw new Exception('Token inválido: payload corrupto');
        }
        if (isset($data['exp']) && $data['exp'] < time()) {
            throw new Exception('Token expirado');
        }

        return $data;
    }

    // Extrae Bearer token — funciona en Apache, Nginx, CGI y FastCGI
    public static function fromHeader(): string {
        // Método 1: getallheaders() (Apache mod_php)
        $auth = '';
        if (function_exists('getallheaders')) {
            $hdrs = getallheaders();
            // getallheaders() puede devolver claves con distinto capitalizado
            foreach ($hdrs as $k => $v) {
                if (strtolower($k) === 'authorization') {
                    $auth = $v;
                    break;
                }
            }
        }

        // Método 2: $_SERVER (funciona en CGI/FastCGI/Nginx)
        if (!$auth) {
            $auth = $_SERVER['HTTP_AUTHORIZATION']
                 ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
                 ?? '';
        }

        if (!$auth) {
            throw new Exception('Token no proporcionado. Incluye el header: Authorization: Bearer <token>');
        }

        if (!preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
            throw new Exception('Formato de token inválido. Use: Authorization: Bearer <token>');
        }

        return $m[1];
    }

    private static function b64u(string $d): string {
        return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
    }
    private static function b64uDecode(string $d): string {
        return base64_decode(strtr($d, '-_', '+/') . str_repeat('=', (4 - strlen($d) % 4) % 4));
    }
}
