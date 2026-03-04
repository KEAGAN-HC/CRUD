<?php
/**
 * SecurityPlugin - Plugin de Seguridad Reutilizable para PHP
 *
 * Proporciona protección contra:
 * - CSRF (Cross-Site Request Forgery)
 * - XSS (Cross-Site Scripting)
 * - SQL Injection (con prepared statements)
 * - Rate Limiting / Brute Force
 * - Input Validation
 *
 * @version 1.0.0
 * @author Tu Nombre
 */

class SecurityPlugin {

    private $mysqli;
    private $config = [];

    /**
     * Constructor
     *
     * @param mysqli $mysqli Conexión a base de datos
     * @param array $config Configuración personalizada
     */
    public function __construct($mysqli, $config = []) {
        $this->mysqli = $mysqli;
        $this->config = array_merge([
            'csrf_token_length' => 32,
            'rate_limit_table' => 'seguridad_intentos',
            'ip_header' => 'REMOTE_ADDR',
            'enable_logging' => true,
            'log_file' => __DIR__ . '/logs/security.log'
        ], $config);

        // Crear tabla de rate limiting si no existe
        $this->crearTablaSiNoExiste();

        // Crear tabla de logs si no existe
        if ($this->config['enable_logging']) {
            $this->crearTablaLogs();
        }
    }

    /**
     * Generar y obtener token CSRF
     *
     * @return string Token CSRF
     */
    public function generarCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes($this->config['csrf_token_length']));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Verificar token CSRF de forma segura
     *
     * @param string $token Token a verificar
     * @return bool True si es válido
     */
    public function verificarCSRFToken($token) {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        // hash_equals previene timing attacks
        return hash_equals($_SESSION['csrf_token'], trim($token));
    }

    /**
     * Regenerar token CSRF después de cada operación
     * Mejora de seguridad: previene token reuse
     */
    public function regenerarCSRFToken() {
        $_SESSION['csrf_token'] = bin2hex(random_bytes($this->config['csrf_token_length']));
        return $_SESSION['csrf_token'];
    }

    /**
     * Sanitizar entrada contra XSS
     *
     * @param string $input Entrada a sanitizar
     * @param string $context Contexto de salida (html, attr, js, css, url)
     * @return string Entrada sanitizada
     */
    public function sanitizar($input, $context = 'html') {
        $input = trim($input);

        switch ($context) {
            case 'html':
                return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            case 'attr':
                return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            case 'js':
                return json_encode($input, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            case 'css':
                return preg_replace('/[^a-zA-Z0-9_-]/', '', $input);

            case 'url':
                return urlencode($input);

            default:
                return htmlspecialchars($input, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
    }

    /**
     * Validar entrada de texto
     *
     * @param string $value Valor a validar
     * @param int $minLength Longitud mínima
     * @param int $maxLength Longitud máxima
     * @param string $pattern Patrón regex opcional
     * @return array ['valid' => bool, 'error' => string|null]
     */
    public function validarTexto($value, $minLength = 1, $maxLength = 255, $pattern = null) {
        $value = trim($value);

        if (empty($value)) {
            return ['valid' => false, 'error' => 'El campo no puede estar vacío'];
        }

        if (strlen($value) < $minLength) {
            return ['valid' => false, 'error' => "Mínimo $minLength caracteres"];
        }

        if (strlen($value) > $maxLength) {
            return ['valid' => false, 'error' => "Máximo $maxLength caracteres"];
        }

        if ($pattern && !preg_match($pattern, $value)) {
            return ['valid' => false, 'error' => 'Formato inválido'];
        }

        // Detectar intentos de inyección comunes
        $dangerous_patterns = [
            '/(<|%3C)script/i',
            '/javascript:/i',
            '/on\w+\s*=/i',
            '/eval\s*\(/i',
            '/base64_decode/i',
            '/system|exec|passthru|shell_exec|proc_open/i'
        ];

        foreach ($dangerous_patterns as $pattern) {
            if (preg_match($pattern, $value)) {
                $this->registrarIntento('input_validation_failed', 'PELIGRO', $value);
                return ['valid' => false, 'error' => 'Entrada contiene caracteres no permitidos'];
            }
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * Validar ID de base de datos
     *
     * @param mixed $id ID a validar
     * @return array ['valid' => bool, 'sanitized' => int|null, 'error' => string|null]
     */
    public function validarID($id) {
        $id = intval($id);

        if ($id <= 0) {
            return ['valid' => false, 'sanitized' => null, 'error' => 'ID inválido'];
        }

        return ['valid' => true, 'sanitized' => $id, 'error' => null];
    }

    /**
     * Obtener IP del cliente de forma segura
     *
     * @return string IP del cliente
     */
    public function obtenerIP() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';

        // Intentar obtener IP real detrás de proxy
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            // Obtener solo la primera IP (cliente real)
            $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
            $ip = trim($ips[0]);
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED'];
        } elseif (!empty($_SERVER['HTTP_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_FORWARDED_FOR'];
        } elseif (!empty($_SERVER['HTTP_FORWARDED'])) {
            $ip = $_SERVER['HTTP_FORWARDED'];
        }

        // Validar que sea una IP válida
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = '0.0.0.0';
        }

        return $ip;
    }

    /**
     * Verificar rate limiting
     *
     * @param string $ip IP del cliente
     * @param string $accion Acción a limitar (insert, update, delete)
     * @param int $limite Número máximo de intentos permitidos
     * @param int $minutos Ventana de tiempo en minutos
     * @return array ['allowed' => bool, 'remaining' => int, 'reset_time' => string]
     */
    public function verificarRateLimit($ip, $accion, $limite = 5, $minutos = 1) {
        $timestamp_limite = date('Y-m-d H:i:s', strtotime("-$minutos minutes"));

        try {
            $stmt = $this->mysqli->prepare(
                "SELECT COUNT(*) as intentos, MAX(timestamp) as ultimo FROM " .
                $this->config['rate_limit_table'] .
                " WHERE ip = ? AND accion = ? AND timestamp > ?"
            );

            if (!$stmt) {
                throw new Exception("Error en prepared statement");
            }

            $stmt->bind_param("sss", $ip, $accion, $timestamp_limite);
            $stmt->execute();
            $result = $stmt->get_result();
            $row = $result->fetch_assoc();
            $stmt->close();

            $intentos = intval($row['intentos'] ?? 0);
            $permitido = $intentos < $limite;
            $restantes = max(0, $limite - $intentos);

            // Calcular tiempo de reset (siguiente minuto)
            $ultimo = $row['ultimo'] ?? $timestamp_limite;
            $reset_time = date('Y-m-d H:i:s', strtotime("+$minutos minutes", strtotime($ultimo)));

            return [
                'allowed' => $permitido,
                'remaining' => $restantes,
                'reset_time' => $reset_time,
                'attempts' => $intentos
            ];

        } catch (Exception $e) {
            $this->registrarIntento('rate_limit_error', 'ERROR', $e->getMessage());
            // En caso de error, permitir (mejor UX que bloquear)
            return ['allowed' => true, 'remaining' => $limite, 'reset_time' => date('Y-m-d H:i:s')];
        }
    }

    /**
     * Registrar intento de acceso para rate limiting
     *
     * @param string $ip IP del cliente
     * @param string $accion Acción realizada
     * @return bool Success
     */
    public function registrarIntento($ip, $accion, $detalles = '') {
        try {
            $stmt = $this->mysqli->prepare(
                "INSERT INTO " . $this->config['rate_limit_table'] .
                " (ip, accion, timestamp, detalles) VALUES (?, ?, NOW(), ?)"
            );

            if (!$stmt) {
                return false;
            }

            $stmt->bind_param("sss", $ip, $accion, $detalles);
            $resultado = $stmt->execute();
            $stmt->close();

            return $resultado;

        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Verificar respuesta de hCaptcha
     *
     * @param string $token Token de hCaptcha
     * @param string $secret Secret key de hCaptcha
     * @param float $timeout Timeout en segundos
     * @return array ['success' => bool, 'error' => string|null, 'score' => float]
     */
    public function verificarHCaptcha($token, $secret, $timeout = 5.0) {
        if (empty($token)) {
            return ['success' => false, 'error' => 'Token vacío', 'score' => 0];
        }

        $url = 'https://hcaptcha.com/siteverify';

        $data = [
            'secret' => $secret,
            'response' => $token
        ];

        try {
            $options = [
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-type: application/x-www-form-urlencoded\r\n",
                    'content' => http_build_query($data),
                    'timeout' => $timeout
                ]
            ];

            $context = stream_context_create($options);
            $response = @file_get_contents($url, false, $context);

            if ($response === false) {
                return ['success' => false, 'error' => 'No se pudo conectar con hCaptcha', 'score' => 0];
            }

            $result = json_decode($response, true);

            if (!is_array($result)) {
                return ['success' => false, 'error' => 'Respuesta inválida de hCaptcha', 'score' => 0];
            }

            $success = ($result['success'] === true);
            $error = $success ? null : ($result['error-codes'][0] ?? 'Error desconocido');

            return [
                'success' => $success,
                'error' => $error,
                'score' => 1.0, // hCaptcha no devuelve score
                'challenge_ts' => $result['challenge_ts'] ?? null,
                'hostname' => $result['hostname'] ?? null
            ];

        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage(), 'score' => 0];
        }
    }

    /**
     * Generar headers de seguridad HTTP
     */
    public function establecerHeadersSeguridad() {
        // Protección contra clickjacking
        header("X-Frame-Options: DENY", true);

        // Protección contra XSS (deprecated pero aún útil)
        header("X-XSS-Protection: 1; mode=block", true);

        // Prevenir MIME type sniffing
        header("X-Content-Type-Options: nosniff", true);

        // Política de referrer
        header("Referrer-Policy: strict-origin-when-cross-origin", true);

        // Content Security Policy
        header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net https://js.hcaptcha.com; style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline'; frame-src https://hcaptcha.com https://*.hcaptcha.com", true);

        // HSTS (solo en HTTPS)
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header("Strict-Transport-Security: max-age=31536000; includeSubDomains", true);
        }

        // Permisos de características
        header("Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()", true);

        // Tipo de contenido
        header("Content-Type: text/html; charset=utf-8", true);
    }

    /**
     * Registrar evento de seguridad
     *
     * @param string $tipo Tipo de evento
     * @param string $nivel Nivel (INFO, ADVERTENCIA, PELIGRO, ERROR)
     * @param string $detalles Detalles del evento
     */
    private function registrarIntento($tipo, $nivel, $detalles) {
        if (!$this->config['enable_logging']) {
            return;
        }

        try {
            $timestamp = date('Y-m-d H:i:s');
            $ip = $this->obtenerIP();
            $usuario_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'Unknown', 0, 255);

            // Intentar registrar en BD si existe tabla
            $stmt = $this->mysqli->prepare(
                "INSERT INTO seguridad_logs (timestamp, tipo, nivel, ip, detalles, user_agent)
                 VALUES (NOW(), ?, ?, ?, ?, ?)"
            );

            if ($stmt) {
                $stmt->bind_param("sssss", $tipo, $nivel, $ip, $detalles, $usuario_agent);
                $stmt->execute();
                $stmt->close();
            }

        } catch (Exception $e) {
            // Silenciosamente ignorar errores de logging
        }
    }

    /**
     * Crear tabla de rate limiting si no existe
     */
    private function crearTablaSiNoExiste() {
        try {
            $sql = "CREATE TABLE IF NOT EXISTS `" . $this->config['rate_limit_table'] . "` (
                id INT AUTO_INCREMENT PRIMARY KEY,
                ip VARCHAR(45) NOT NULL,
                accion VARCHAR(50) NOT NULL,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                detalles TEXT,
                INDEX idx_ip_accion (ip, accion),
                INDEX idx_timestamp (timestamp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

            $this->mysqli->query($sql);

        } catch (Exception $e) {
            // Tabla podría ya existir
        }
    }

    /**
     * Crear tabla de logs de seguridad si no existe
     */
    private function crearTablaLogs() {
        try {
            $sql = "CREATE TABLE IF NOT EXISTS `seguridad_logs` (
                id INT AUTO_INCREMENT PRIMARY KEY,
                timestamp DATETIME DEFAULT CURRENT_TIMESTAMP,
                tipo VARCHAR(50) NOT NULL,
                nivel VARCHAR(20) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                detalles TEXT,
                user_agent VARCHAR(255),
                INDEX idx_nivel (nivel),
                INDEX idx_timestamp (timestamp)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

            $this->mysqli->query($sql);

        } catch (Exception $e) {
            // Tabla podría ya existir
        }
    }

    /**
     * Limpiar registros antiguos de rate limiting (ejecutar regularmente)
     *
     * @param int $dias Días para retener registros
     */
    public function limpiarRegistrosAntiguos($dias = 7) {
        try {
            $fecha_limite = date('Y-m-d H:i:s', strtotime("-$dias days"));

            // Limpiar table de intentos
            $stmt = $this->mysqli->prepare(
                "DELETE FROM " . $this->config['rate_limit_table'] . " WHERE timestamp < ?"
            );
            $stmt->bind_param("s", $fecha_limite);
            $stmt->execute();
            $stmt->close();

            // Limpiar logs
            $stmt = $this->mysqli->prepare("DELETE FROM seguridad_logs WHERE timestamp < ?");
            $stmt->bind_param("s", $fecha_limite);
            $stmt->execute();
            $stmt->close();

        } catch (Exception $e) {
            // Ignorar errores en limpieza
        }
    }
}

?>
