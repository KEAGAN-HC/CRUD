<?php
/**
 * VILLA - Sistema CRUD Seguro
 *
 * Aplicación de gestión de usuarios con protección contra:
 * - CSRF (Cross-Site Request Forgery)
 * - XSS (Cross-Site Scripting)
 * - SQL Injection (con prepared statements)
 * - Rate Limiting / Brute Force
 * - Input Validation
 *
 * @version 2.0.0 (Secure Edition)
 * @requires PHP 7.4+
 */

// ============================================
// INICIO DE SESIÓN (ANTES DE CUALQUIER OUTPUT)
// ============================================
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_lifetime' => intval($_ENV['SESSION_LIFETIME'] ?? 3600),
    'gc_maxlifetime' => intval($_ENV['SESSION_LIFETIME'] ?? 3600)
]);

// Cargar dependencias
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/SecurityPlugin.php';

// ============================================
// CONFIGURACIÓN DE VARIABLES DE ENTORNO
// ============================================
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$debug_mode = filter_var($_ENV['DEBUG_MODE'] ?? false, FILTER_VALIDATE_BOOLEAN);

if (!$debug_mode) {
    ini_set('display_errors', 0);
    error_reporting(E_ALL);
}

// ============================================
// INSTANCIAR PLUGIN DE SEGURIDAD
// ============================================
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $mysqli = new mysqli(
        $_ENV['DB_HOST'] ?? 'localhost',
        $_ENV['DB_USER'] ?? 'root',
        $_ENV['DB_PASS'] ?? '',
        $_ENV['DB_NAME'] ?? 'test'
    );
    $mysqli->set_charset($_ENV['DB_CHARSET'] ?? 'utf8mb4');
} catch (Exception $e) {
    http_response_code(500);
    if ($debug_mode) {
        die("Error de conexión: " . htmlspecialchars($e->getMessage()));
    }
    die("Error de conexión a la base de datos. Por favor, intenta más tarde.");
}

// Inicializar Security Plugin
$security = new SecurityPlugin($mysqli, [
    'csrf_token_length' => 32,
    'rate_limit_table' => 'seguridad_intentos',
    'enable_logging' => filter_var($_ENV['ENABLE_SECURITY_LOG'] ?? true, FILTER_VALIDATE_BOOLEAN)
]);

// Establecer headers de seguridad
$security->establecerHeadersSeguridad();

// ============================================
// OBTENER CONFIGURACIÓN DE CAPTCHA
// ============================================
$hcaptcha_site_key = $_ENV['HCAPTCHA_SITE_KEY'] ?? '';
$hcaptcha_secret_key = $_ENV['HCAPTCHA_SECRET_KEY'] ?? '';

if (empty($hcaptcha_site_key) || empty($hcaptcha_secret_key)) {
    http_response_code(500);
    die("Configuración de hCaptcha incompleta. Por favor, verifica las variables de entorno.");
}

// ============================================
// OBTENER CONFIGURACIÓN DE RATE LIMITING
// ============================================
$rate_limit_insert = intval($_ENV['RATE_LIMIT_INSERT'] ?? 5);
$rate_limit_insert_min = intval($_ENV['RATE_LIMIT_INSERT_MINUTOS'] ?? 1);
$rate_limit_modify = intval($_ENV['RATE_LIMIT_MODIFY'] ?? 10);
$rate_limit_modify_min = intval($_ENV['RATE_LIMIT_MODIFY_MINUTOS'] ?? 1);

// ============================================
// OBTENER IP DEL CLIENTE
// ============================================
$ip_cliente = $security->obtenerIP();

// ============================================
// GENERAR TOKEN CSRF
// ============================================
$csrf_token = $security->generarCSRFToken();

// ============================================
// VARIABLES DE ESTADO Y MENSAJES
// ============================================
$error_mensaje = '';
$exito_mensaje = '';
$warning_mensaje = '';

// ============================================
// PAGINACIÓN
// ============================================
$registros_por_pagina = 50;
$pagina_actual = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
$offset = ($pagina_actual - 1) * $registros_por_pagina;

// Contar total de registros
try {
    $resultado_total = $mysqli->query("SELECT COUNT(*) as total FROM usuarios");
    $fila_total = $resultado_total->fetch_assoc();
    $total_registros = intval($fila_total['total']);
    $total_paginas = max(1, ceil($total_registros / $registros_por_pagina));

    // Validar página actual
    if ($pagina_actual > $total_paginas) {
        $pagina_actual = $total_paginas;
        $offset = ($pagina_actual - 1) * $registros_por_pagina;
    }
} catch (Exception $e) {
    $total_registros = 0;
    $total_paginas = 1;
    $error_mensaje = "Error al contar registros.";
}

// ============================================
// PROCESAR FORMULARIOS POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // ====== CREAR NUEVO USUARIO ======
    if (isset($_POST['guardar'])) {
        // 1. Verificar CSRF token
        if (empty($_POST['csrf_token']) || !$security->verificarCSRFToken($_POST['csrf_token'])) {
            $error_mensaje = '❌ Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        }
        // 2. Verificar hCaptcha (REQUERIDO para INSERT)
        else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = '❌ Por favor completa el CAPTCHA.';
        }
        // 3. Validar entrada
        else if (empty($_POST['nombre'])) {
            $error_mensaje = '❌ El nombre no puede estar vacío.';
        }
        // 4. Sanitizar y validar nombre
        else {
            $nombre = trim($_POST['nombre']);
            $validacion = $security->validarTexto($nombre, 1, 255);

            if (!$validacion['valid']) {
                $error_mensaje = '❌ ' . htmlspecialchars($validacion['error']);
            }
            // 5. Verificar hCaptcha
            else {
                $captcha_result = $security->verificarHCaptcha(
                    $_POST['h-captcha-response'],
                    $hcaptcha_secret_key
                );

                if (!$captcha_result['success']) {
                    $error_mensaje = '❌ Verificación hCaptcha fallida: ' .
                                   htmlspecialchars($captcha_result['error'] ?? 'Error desconocido');
                }
                // 6. Verificar Rate Limiting
                else {
                    $rate_limit = $security->verificarRateLimit(
                        $ip_cliente,
                        'insert',
                        $rate_limit_insert,
                        $rate_limit_insert_min
                    );

                    if (!$rate_limit['allowed']) {
                        $error_mensaje = '⏱️ Demasiados intentos. Espera ' .
                                       $rate_limit_modify_min . ' minuto(s) antes de insertar de nuevo.';
                    }
                    // 7. Insertar en base de datos
                    else {
                        try {
                            $stmt = $mysqli->prepare("INSERT INTO usuarios (nombre) VALUES (?)");
                            if (!$stmt) {
                                throw new Exception("Error en prepared statement");
                            }

                            $stmt->bind_param("s", $nombre);
                            $stmt->execute();
                            $stmt->close();

                            // Registrar intento en rate limiting
                            $security->registrarIntento($ip_cliente, 'insert', 'INSERT exitoso');

                            // Regenerar token CSRF (mejora de seguridad)
                            $csrf_token = $security->regenerarCSRFToken();

                            $exito_mensaje = '✅ Nombre guardado exitosamente.';

                            // Redirigir para refrescar datos
                            header("Refresh: 2; url=index.php");

                        } catch (Exception $e) {
                            $error_mensaje = '❌ Error al guardar el nombre. Por favor, intenta de nuevo.';
                            if ($debug_mode) {
                                $error_mensaje .= ' (' . htmlspecialchars($e->getMessage()) . ')';
                            }
                        }
                    }
                }
            }
        }
    }

    // ====== ACTUALIZAR USUARIO ======
    else if (isset($_POST['editar'])) {
        // 1. Verificar CSRF token
        if (empty($_POST['csrf_token']) || !$security->verificarCSRFToken($_POST['csrf_token'])) {
            $error_mensaje = '❌ Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        }
        // 2. Verificar hCaptcha (AHORA REQUERIDO PARA UPDATE)
        else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = '❌ Por favor completa el CAPTCHA para actualizar.';
        }
        // 3. Validar ID
        else if (empty($_POST['id'])) {
            $error_mensaje = '❌ ID inválido.';
        }
        // 4. Validar nombre
        else if (empty($_POST['nombre'])) {
            $error_mensaje = '❌ El nombre no puede estar vacío.';
        }
        // 5. Sanitizar y validar datos
        else {
            $id_validacion = $security->validarID($_POST['id']);
            if (!$id_validacion['valid']) {
                $error_mensaje = '❌ ' . htmlspecialchars($id_validacion['error']);
            } else {
                $id = $id_validacion['sanitized'];
                $nombre = trim($_POST['nombre']);
                $validacion = $security->validarTexto($nombre, 1, 255);

                if (!$validacion['valid']) {
                    $error_mensaje = '❌ ' . htmlspecialchars($validacion['error']);
                }
                // 6. Verificar hCaptcha
                else {
                    $captcha_result = $security->verificarHCaptcha(
                        $_POST['h-captcha-response'],
                        $hcaptcha_secret_key
                    );

                    if (!$captcha_result['success']) {
                        $error_mensaje = '❌ Verificación hCaptcha fallida.';
                    }
                    // 7. Verificar Rate Limiting
                    else {
                        $rate_limit = $security->verificarRateLimit(
                            $ip_cliente,
                            'update',
                            $rate_limit_modify,
                            $rate_limit_modify_min
                        );

                        if (!$rate_limit['allowed']) {
                            $error_mensaje = '⏱️ Demasiados intentos de actualización. Espera ' .
                                           $rate_limit_modify_min . ' minuto(s).';
                        }
                        // 8. Actualizar en base de datos
                        else {
                            try {
                                $stmt = $mysqli->prepare("UPDATE usuarios SET nombre = ? WHERE id = ?");
                                if (!$stmt) {
                                    throw new Exception("Error en prepared statement");
                                }

                                $stmt->bind_param("si", $nombre, $id);
                                $stmt->execute();
                                $stmt->close();

                                // Registrar intento
                                $security->registrarIntento($ip_cliente, 'update', 'UPDATE exitoso - ID: ' . $id);

                                // Regenerar token CSRF
                                $csrf_token = $security->regenerarCSRFToken();

                                $exito_mensaje = '✅ Registro actualizado exitosamente.';

                                header("Refresh: 2; url=index.php");

                            } catch (Exception $e) {
                                $error_mensaje = '❌ Error al actualizar el nombre.';
                                if ($debug_mode) {
                                    $error_mensaje .= ' (' . htmlspecialchars($e->getMessage()) . ')';
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    // ====== ELIMINAR USUARIO ======
    else if (isset($_POST['borrar'])) {
        // 1. Verificar CSRF token
        if (empty($_POST['csrf_token']) || !$security->verificarCSRFToken($_POST['csrf_token'])) {
            $error_mensaje = '❌ Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        }
        // 2. Verificar hCaptcha (AHORA REQUERIDO PARA DELETE)
        else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = '❌ Por favor completa el CAPTCHA para eliminar.';
        }
        // 3. Validar ID
        else if (empty($_POST['id'])) {
            $error_mensaje = '❌ ID inválido.';
        }
        // 4. Sanitizar ID
        else {
            $id_validacion = $security->validarID($_POST['id']);
            if (!$id_validacion['valid']) {
                $error_mensaje = '❌ ' . htmlspecialchars($id_validacion['error']);
            } else {
                $id = $id_validacion['sanitized'];

                // 5. Verificar hCaptcha
                $captcha_result = $security->verificarHCaptcha(
                    $_POST['h-captcha-response'],
                    $hcaptcha_secret_key
                );

                if (!$captcha_result['success']) {
                    $error_mensaje = '❌ Verificación hCaptcha fallida.';
                }
                // 6. Verificar Rate Limiting
                else {
                    $rate_limit = $security->verificarRateLimit(
                        $ip_cliente,
                        'delete',
                        $rate_limit_modify,
                        $rate_limit_modify_min
                    );

                    if (!$rate_limit['allowed']) {
                        $error_mensaje = '⏱️ Demasiados intentos de eliminación. Espera ' .
                                       $rate_limit_modify_min . ' minuto(s).';
                    }
                    // 7. Eliminar de base de datos
                    else {
                        try {
                            $stmt = $mysqli->prepare("DELETE FROM usuarios WHERE id = ?");
                            if (!$stmt) {
                                throw new Exception("Error en prepared statement");
                            }

                            $stmt->bind_param("i", $id);
                            $stmt->execute();
                            $stmt->close();

                            // Registrar intento
                            $security->registrarIntento($ip_cliente, 'delete', 'DELETE exitoso - ID: ' . $id);

                            // Regenerar token CSRF
                            $csrf_token = $security->regenerarCSRFToken();

                            $exito_mensaje = '✅ Registro eliminado exitosamente.';

                            header("Refresh: 2; url=index.php");

                        } catch (Exception $e) {
                            $error_mensaje = '❌ Error al eliminar el nombre.';
                            if ($debug_mode) {
                                $error_mensaje .= ' (' . htmlspecialchars($e->getMessage()) . ')';
                            }
                        }
                    }
                }
            }
        }
    }
}

// ============================================
// OBTENER DATOS PARA MOSTRAR
// ============================================
$registros = [];
try {
    $query = "SELECT id, nombre FROM usuarios ORDER BY id DESC LIMIT ? OFFSET ?";
    $stmt = $mysqli->prepare($query);
    if (!$stmt) {
        throw new Exception("Error en prepared statement");
    }

    $stmt->bind_param("ii", $registros_por_pagina, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    $registros = $result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

} catch (Exception $e) {
    $error_mensaje = "Error al obtener registros.";
    if ($debug_mode) {
        $error_mensaje .= ' (' . htmlspecialchars($e->getMessage()) . ')';
    }
}

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sistema CRUD Seguro con Protección de Seguridad">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <title>VILLA - Sistema CRUD Seguro</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-9ndCyUaIbzAi2FUarbnLutKucVccqXafdT/8J8qMVMLR8gUUMhDylyLf3b6RoqT5" crossorigin="anonymous">
    <style>
        body { background-color: #f8f9fa; }
        .card { border-top: 4px solid #28a745; }
        .table { background-color: white; }
        .modal-header { background-color: #28a745; color: white; }
        .btn-group-small .btn { padding: 0.35rem 0.65rem; font-size: 0.875rem; }
        .alert { border-radius: 0.25rem; }
        .form-control:focus { border-color: #28a745; box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.25); }
    </style>
</head>
<body class="container mt-5">

    <h2 class="text-center text-success mb-2">
        <i class="bi bi-shield-check"></i> VILLA - Sistema CRUD Seguro
    </h2>
    <div class="alert alert-info text-center mb-4">
        Sistema de Gestión de Usuarios con Protección de Seguridad Avanzada
    </div>

    <!-- ===== ALERTAS ===== -->
    <?php if (!empty($error_mensaje)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <?= $error_mensaje ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($exito_mensaje)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <?= $exito_mensaje ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($warning_mensaje)): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
            <?= $warning_mensaje ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ===== FORMULARIO DE ENTRADA ===== -->
    <div class="card p-4 mb-4 shadow">
        <h5 class="card-title text-success mb-3">Agregar Nuevo Nombre</h5>
        <form method="POST" id="formGuardar">
            <!-- Token CSRF -->
            <input type="hidden" name="csrf_token" value="<?= $security->sanitizar($csrf_token, 'attr') ?>">

            <div class="mb-3">
                <label class="form-label fw-bold">Nombre del Usuario:</label>
                <input type="text" name="nombre" class="form-control" placeholder="Escribe un nombre aquí..." required maxlength="255" autocomplete="off">
                <small class="form-text text-muted">Máximo 255 caracteres. Sin caracteres especiales peligrosos.</small>
            </div>

            <!-- hCAPTCHA (Se carga dinámicamente) -->
            <div id="captchaContainer" class="mb-3 d-flex justify-content-center" style="display: none;"></div>

            <button type="submit" name="guardar" class="btn btn-success w-100">
                <i class="bi bi-plus-circle"></i> Guardar Nombre
            </button>
        </form>
    </div>

    <!-- ===== TABLA DE REGISTROS ===== -->
    <div class="card shadow mb-4">
        <div class="card-header bg-success text-white">
            <h5 class="mb-0">Registros (Total: <?= $total_registros ?>)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-striped text-center mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 10%;">ID</th>
                        <th>Nombre</th>
                        <th style="width: 20%;">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($registros)): ?>
                        <tr>
                            <td colspan="3" class="text-muted">No hay registros aún.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($registros as $row):
                            // Sanitización contra XSS
                            $nombre_seguro = $security->sanitizar($row['nombre'], 'html');
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['id']) ?></strong></td>
                            <td><?= $nombre_seguro ?></td>
                            <td>
                                <div class="btn-group btn-group-sm" role="group">
                                    <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#editModal<?= $row['id'] ?>" title="Editar">
                                        ✏️ Editar
                                    </button>
                                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal<?= $row['id'] ?>" title="Eliminar">
                                        🗑️ Eliminar
                                    </button>
                                </div>
                            </td>
                        </tr>

                        <!-- MODAL PARA EDITAR -->
                        <div class="modal fade" id="editModal<?= $row['id'] ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <form method="POST" id="editForm<?= $row['id'] ?>">
                                        <div class="modal-header bg-warning">
                                            <h5 class="modal-title">Editar Nombre</h5>
                                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="csrf_token" value="<?= $security->sanitizar($csrf_token, 'attr') ?>">
                                            <input type="hidden" name="id" value="<?= htmlspecialchars($row['id']) ?>">

                                            <div class="mb-3">
                                                <label class="form-label fw-bold">Nombre</label>
                                                <input type="text" name="nombre" class="form-control" value="<?= $nombre_seguro ?>" required maxlength="255">
                                            </div>

                                            <div id="captchaContainerEdit<?= $row['id'] ?>" class="mb-3 d-flex justify-content-center"></div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                            <button type="submit" name="editar" class="btn btn-warning editBtn" data-id="<?= $row['id'] ?>">
                                                Guardar Cambios
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- MODAL PARA ELIMINAR -->
                        <div class="modal fade" id="deleteModal<?= $row['id'] ?>" tabindex="-1">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <form method="POST" id="deleteForm<?= $row['id'] ?>">
                                        <div class="modal-header bg-danger text-white">
                                            <h5 class="modal-title">Confirmar Eliminación</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <div class="modal-body">
                                            <input type="hidden" name="csrf_token" value="<?= $security->sanitizar($csrf_token, 'attr') ?>">
                                            <input type="hidden" name="id" value="<?= htmlspecialchars($row['id']) ?>">

                                            <p class="text-danger fw-bold">⚠️ ¿Eliminar este registro?</p>
                                            <p class="text-muted">Nombre: <strong><?= $nombre_seguro ?></strong></p>
                                            <p class="small text-muted">Esta acción no se puede deshacer.</p>

                                            <div id="captchaContainerDelete<?= $row['id'] ?>" class="mb-3 d-flex justify-content-center"></div>
                                        </div>
                                        <div class="modal-footer">
                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                            <button type="submit" name="borrar" class="btn btn-danger deleteBtn" data-id="<?= $row['id'] ?>">
                                                Sí, Eliminar
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- ===== PAGINACIÓN ===== -->
    <?php if ($total_paginas > 1): ?>
    <nav aria-label="Paginación" class="mt-4 mb-5">
        <ul class="pagination justify-content-center">
            <!-- Botón Anterior -->
            <?php if ($pagina_actual > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=<?= $pagina_actual - 1 ?>">← Anterior</a>
                </li>
            <?php else: ?>
                <li class="page-item disabled">
                    <span class="page-link">← Anterior</span>
                </li>
            <?php endif; ?>

            <!-- Números de página -->
            <?php
            $inicio = max(1, $pagina_actual - 2);
            $fin = min($total_paginas, $pagina_actual + 2);

            if ($inicio > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=1">1</a>
                </li>
                <?php if ($inicio > 2): ?>
                    <li class="page-item disabled">
                        <span class="page-link">...</span>
                    </li>
                <?php endif; ?>
            <?php endif; ?>

            <?php for ($i = $inicio; $i <= $fin; $i++): ?>
                <?php if ($i == $pagina_actual): ?>
                    <li class="page-item active">
                        <span class="page-link"><?= $i ?></span>
                    </li>
                <?php else: ?>
                    <li class="page-item">
                        <a class="page-link" href="?pagina=<?= $i ?>"><?= $i ?></a>
                    </li>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($fin < $total_paginas): ?>
                <?php if ($fin < $total_paginas - 1): ?>
                    <li class="page-item disabled">
                        <span class="page-link">...</span>
                    </li>
                <?php endif; ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=<?= $total_paginas ?>"><?= $total_paginas ?></a>
                </li>
            <?php endif; ?>

            <!-- Botón Siguiente -->
            <?php if ($pagina_actual < $total_paginas): ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=<?= $pagina_actual + 1 ?>">Siguiente →</a>
                </li>
            <?php else: ?>
                <li class="page-item disabled">
                    <span class="page-link">Siguiente →</span>
                </li>
            <?php endif; ?>
        </ul>
    </nav>

    <!-- Info de registros -->
    <div class="alert alert-info text-center mb-5">
        Mostrando registros del <strong><?= ($offset + 1) ?></strong> al <strong><?= min($offset + $registros_por_pagina, $total_registros) ?></strong> de <strong><?= $total_registros ?></strong> total
    </div>
    <?php endif; ?>

    <!-- ===== SCRIPTS ===== -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" integrity="sha384-geWF76RCwLtnZ8qwWbSxccPQtF3EpF3fnUrostZy0cbeUQXh+gnwpIeO7TtKrX97t" crossorigin="anonymous"></script>

    <script>
        // Configuración de hCaptcha
        const HCAPTCHA_SITE_KEY = '<?= $security->sanitizar($hcaptcha_site_key, 'js') ?>';
        let hcaptchaScriptLoaded = false;
        let captchaInstances = {};

        // Cargar script de hCaptcha si no está cargado
        function loadHCaptchaScript() {
            if (hcaptchaScriptLoaded || window.hcaptcha) {
                return;
            }
            hcaptchaScriptLoaded = true;
            const script = document.createElement('script');
            script.src = 'https://js.hcaptcha.com/1/api.js';
            script.async = true;
            script.defer = true;
            document.body.appendChild(script);
        }

        // Cargar CAPTCHA en contenedor
        function cargarCaptcha(containerId) {
            if (captchaInstances[containerId]) {
                return; // Ya está cargado
            }

            loadHCaptchaScript();
            const container = document.getElementById(containerId);
            if (!container) return;

            container.style.display = 'block';
            container.innerHTML = '<div class="h-captcha" data-sitekey="' + HCAPTCHA_SITE_KEY + '"></div>';

            // Esperar a que el script esté listo
            if (window.hcaptcha && window.hcaptcha.render) {
                try {
                    captchaInstances[containerId] = true;
                    window.hcaptcha.render(containerId, {
                        sitekey: HCAPTCHA_SITE_KEY
                    });
                } catch (e) {
                    console.error('Error al renderizar hCaptcha:', e);
                }
            } else {
                // Si el script no está listo, reintentar en 500ms
                setTimeout(() => cargarCaptcha(containerId), 500);
            }
        }

        // Formulario principal (INSERT)
        document.getElementById('formGuardar').addEventListener('submit', function(e) {
            e.preventDefault();
            cargarCaptcha('captchaContainer');

            // Esperar a que se cargue el CAPTCHA
            setTimeout(() => {
                const captchaResponse = document.querySelector('[name="h-captcha-response"]');
                if (captchaResponse && captchaResponse.value) {
                    this.submit();
                } else {
                    alert('Por favor completa el CAPTCHA antes de enviar.');
                }
            }, 1000);
        });

        // Modales de EDICIÓN
        document.querySelectorAll('.editBtn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const id = this.getAttribute('data-id');
                const containerId = 'captchaContainerEdit' + id;
                cargarCaptcha(containerId);

                setTimeout(() => {
                    const captchaResponse = document.querySelector(
                        '#editForm' + id + ' [name="h-captcha-response"]'
                    );
                    if (captchaResponse && captchaResponse.value) {
                        document.getElementById('editForm' + id).submit();
                    } else {
                        alert('Por favor completa el CAPTCHA antes de guardar.');
                    }
                }, 1000);
            });
        });

        // Modales de ELIMINACIÓN
        document.querySelectorAll('.deleteBtn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.preventDefault();
                const id = this.getAttribute('data-id');
                const containerId = 'captchaContainerDelete' + id;
                cargarCaptcha(containerId);

                setTimeout(() => {
                    const captchaResponse = document.querySelector(
                        '#deleteForm' + id + ' [name="h-captcha-response"]'
                    );
                    if (captchaResponse && captchaResponse.value) {
                        document.getElementById('deleteForm' + id).submit();
                    } else {
                        alert('Por favor completa el CAPTCHA antes de eliminar.');
                    }
                }, 1000);
            });
        });

        // Mostrar CAPTCHA automáticamente si hay error
        document.addEventListener('DOMContentLoaded', function() {
            const errorAlert = document.querySelector('.alert-danger');
            if (errorAlert && errorAlert.textContent.includes('CAPTCHA')) {
                cargarCaptcha('captchaContainer');
            }
        });
    </script>
</body>
</html>
