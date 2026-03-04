<?php
/**
 * EJEMPLO DE USO DEL SECURITY PLUGIN
 *
 * Este archivo muestra cómo usar el SecurityPlugin en otros proyectos PHP
 *
 * @version 1.0.0
 */

// ============================================
// 1. INCLUIR Y CONFIGURAR
// ============================================

session_start();
require_once 'SecurityPlugin.php';

// Conectar a base de datos (usar el método que prefieras)
$mysqli = new mysqli('localhost', 'usuario', 'contraseña', 'base_datos');
$mysqli->set_charset('utf8mb4');

// Crear instancia del plugin
$security = new SecurityPlugin($mysqli, [
    'csrf_token_length' => 32,
    'rate_limit_table' => 'seguridad_intentos',
    'enable_logging' => true
]);

// Establecer headers de seguridad
$security->establecerHeadersSeguridad();

// ============================================
// 2. OBTENER TOKEN CSRF PARA FORMULARIOS
// ============================================

$csrf_token = $security->generarCSRFToken();

?>
<!DOCTYPE html>
<html>
<head>
    <title>Ejemplo SecurityPlugin</title>
</head>
<body>

<h1>Ejemplo de Uso SecurityPlugin</h1>

<!-- FORMULARIO CON PROTECCIÓN CSRF -->
<form method="POST">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

    <label>Nombre:</label>
    <input type="text" name="nombre" required>

    <button type="submit">Enviar</button>
</form>

<?php

// ============================================
// 3. PROCESAR FORMULARIO CON VALIDACIÓN
// ============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 3.1. Verificar CSRF Token
    if (!$security->verificarCSRFToken($_POST['csrf_token'] ?? '')) {
        die('❌ Token CSRF inválido. Intenta de nuevo.');
    }

    echo "✅ CSRF token válido\n";

    // 3.2. Obtener IP del cliente
    $ip_cliente = $security->obtenerIP();
    echo "IP: $ip_cliente\n";

    // 3.3. Validar entrada
    $validacion = $security->validarTexto(
        $_POST['nombre'] ?? '',
        1,      // mínimo 1 carácter
        100,    // máximo 100 caracteres
        null    // patrón regex (opcional)
    );

    if (!$validacion['valid']) {
        die("❌ Validación fallida: " . $validacion['error']);
    }

    echo "✅ Entrada válida\n";

    // 3.4. Verificar Rate Limiting
    $rate_limit = $security->verificarRateLimit(
        $ip_cliente,
        'formulario_ejemplo',
        5,  // máximo 5 intentos
        1   // por 1 minuto
    );

    if (!$rate_limit['allowed']) {
        echo "⏱️ Rate limit excedido. Intentos restantes: 0\n";
        echo "Reset en: " . $rate_limit['reset_time'] . "\n";
        exit;
    }

    echo "✅ Rate limiting OK (Intentos restantes: " . $rate_limit['remaining'] . ")\n";

    // 3.5. Registrar intento
    $security->registrarIntento(
        $ip_cliente,
        'formulario_ejemplo',
        'Usuario: ' . $_POST['nombre']
    );

    echo "✅ Intento registrado\n";

    // 3.6. Hacer operación (INSERT, UPDATE, etc.)
    try {
        $nombre = trim($_POST['nombre']);

        // USAR PREPARED STATEMENTS
        $stmt = $mysqli->prepare("INSERT INTO usuarios (nombre) VALUES (?)");
        $stmt->bind_param("s", $nombre);
        $stmt->execute();
        $stmt->close();

        echo "✅ Registro insertado exitosamente\n";

        // 3.7. Regenerar token CSRF
        $csrf_token = $security->regenerarCSRFToken();
        echo "✅ Token CSRF regenerado\n";

    } catch (Exception $e) {
        echo "❌ Error en operación: " . $e->getMessage() . "\n";
    }
}

?>

<!-- ============================================
     4. EJEMPLOS DE MÉTODOS DEL PLUGIN
     ============================================ -->

<h2>Otros Métodos Disponibles</h2>

<h3>4.1 Sanitizar Entrada (contra XSS)</h3>
<pre><?php
$entrada_peligrosa = '<script>alert("XSS")</script>';
echo "Original: " . $entrada_peligrosa . "\n";
echo "Sanitizada: " . $security->sanitizar($entrada_peligrosa, 'html') . "\n";
?></pre>

<h3>4.2 Validar ID de Base de Datos</h3>
<pre><?php
$validacion_id = $security->validarID(-5);
if (!$validacion_id['valid']) {
    echo "ID inválido: " . $validacion_id['error'] . "\n";
} else {
    echo "ID válido: " . $validacion_id['sanitized'] . "\n";
}
?></pre>

<h3>4.3 Sanitizar por Contexto</h3>
<pre><?php
$texto = 'Hello "World" & <Friends>';

echo "HTML: " . $security->sanitizar($texto, 'html') . "\n";
echo "ATTR: " . $security->sanitizar($texto, 'attr') . "\n";
echo "URL: " . $security->sanitizar($texto, 'url') . "\n";
echo "JS: " . $security->sanitizar($texto, 'js') . "\n";
?></pre>

<!-- ============================================
     5. CASO DE USO: FORMULARIO DE CONTACTO
     ============================================ -->

<h2>5. Caso de Uso: Formulario de Contacto Seguro</h2>

<?php

class FormularioContacto {
    private $security;
    private $mysqli;

    public function __construct($security, $mysqli) {
        $this->security = $security;
        $this->mysqli = $mysqli;
    }

    public function procesar() {
        // Verificar método POST
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return ['error' => 'Método no permitido'];
        }

        // 1. Verificar CSRF
        if (!$this->security->verificarCSRFToken($_POST['csrf_token'] ?? '')) {
            return ['error' => 'Token CSRF inválido'];
        }

        // 2. Obtener IP
        $ip = $this->security->obtenerIP();

        // 3. Validar campos
        $nombre = $_POST['nombre'] ?? '';
        $email = $_POST['email'] ?? '';
        $mensaje = $_POST['mensaje'] ?? '';

        // Validar nombre
        $val_nombre = $this->security->validarTexto($nombre, 2, 100);
        if (!$val_nombre['valid']) {
            return ['error' => 'Nombre inválido: ' . $val_nombre['error']];
        }

        // Validar email
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['error' => 'Email inválido'];
        }

        // Validar mensaje
        $val_mensaje = $this->security->validarTexto($mensaje, 10, 1000);
        if (!$val_mensaje['valid']) {
            return ['error' => 'Mensaje inválido: ' . $val_mensaje['error']];
        }

        // 4. Verificar rate limiting
        $rate_limit = $this->security->verificarRateLimit($ip, 'contacto', 3, 1);
        if (!$rate_limit['allowed']) {
            return ['error' => 'Demasiados intentos. Espera un minuto.'];
        }

        // 5. Guardar en BD
        try {
            $stmt = $this->mysqli->prepare(
                "INSERT INTO contactos (nombre, email, mensaje, ip) VALUES (?, ?, ?, ?)"
            );
            $stmt->bind_param("ssss", $nombre, $email, $mensaje, $ip);
            $stmt->execute();
            $stmt->close();

            // 6. Registrar evento
            $this->security->registrarIntento($ip, 'contacto', $nombre);

            return ['success' => 'Mensaje enviado correctamente'];

        } catch (Exception $e) {
            return ['error' => 'Error al procesar: ' . $e->getMessage()];
        }
    }
}

// Usar el formulario
// $form = new FormularioContacto($security, $mysqli);
// $resultado = $form->procesar();
// if ($resultado) echo json_encode($resultado);

?>

<!-- ============================================
     6. MEJORES PRÁCTICAS
     ============================================ -->

<h2>6. Mejores Prácticas</h2>

<ul>
    <li>✅ <strong>Siempre</strong> verificar CSRF token en POST</li>
    <li>✅ <strong>Siempre</strong> usar prepared statements</li>
    <li>✅ <strong>Siempre</strong> validar entrada en servidor</li>
    <li>✅ <strong>Siempre</strong> sanitizar salida por contexto</li>
    <li>✅ <strong>Siempre</strong> usar HTTPS en producción</li>
    <li>✅ <strong>Siempre</strong> regenerar token después de operación crítica</li>
    <li>❌ <strong>Nunca</strong> confiar en validación de cliente solamente</li>
    <li>❌ <strong>Nunca</strong> exponer errores detallados al usuario</li>
    <li>❌ <strong>Nunca</strong> concatenar strings en SQL</li>
    <li>❌ <strong>Nunca</strong> guardar contraseñas en texto plano</li>
</ul>

<!-- ============================================
     7. TESTING
     ============================================ -->

<h2>7. Testing de Seguridad</h2>

<pre>
# Probar con curl
curl -X POST http://localhost/ejemplo.php \
  -d "csrf_token=&nombre=Test"

# Resultado esperado:
# ❌ "Token CSRF inválido"

# Probar XSS
curl -X POST http://localhost/ejemplo.php \
  -d "csrf_token=TOKEN&nombre=<script>alert('XSS')</script>"

# Resultado esperado:
# ✅ Script se sanitiza, no se ejecuta
</pre>

</body>
</html>

<?php
// ============================================
// CIERRE DE CONEXIÓN
// ============================================
$mysqli->close();
?>
