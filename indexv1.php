<?php
session_start();

header("X-Frame-Options: DENY");
header("X-XSS-Protection: 1; mode=block");
header("X-Content-Type-Options: nosniff");

require_once __DIR__ . '/vendor/autoload.php';
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$hcaptcha_site_key = $_ENV['HCAPTCHA_SITE_KEY'];
$hcaptcha_secret_key = $_ENV['HCAPTCHA_SECRET_KEY'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION['csrf_token'];

function verificar_csrf_token($token) {
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

function obtener_ip() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        return $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'])[0];
    }
    return $_SERVER['REMOTE_ADDR'];
}

$ip_cliente = obtener_ip();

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
    die("Error de conexión a la base de datos. Verifica tu archivo .env");
}

function verificar_rate_limit($mysqli, $ip, $accion, $limite = 5, $minutos = 1) {
    $timestamp_limite = date('Y-m-d H:i:s', strtotime("-$minutos minutes"));

    $stmt = $mysqli->prepare("SELECT COUNT(*) as intentos FROM seguridad_intentos WHERE ip = ? AND accion = ? AND timestamp > ?");
    $stmt->bind_param("sss", $ip, $accion, $timestamp_limite);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();

    return $row['intentos'] < $limite;
}

function registrar_intento($mysqli, $ip, $accion) {
    $stmt = $mysqli->prepare("INSERT INTO seguridad_intentos (ip, accion, timestamp) VALUES (?, ?, NOW())");
    $stmt->bind_param("ss", $ip, $accion);
    $stmt->execute();
    $stmt->close();
}

function verificar_hcaptcha($token, $secret_key) {
    $ch = curl_init('https://hcaptcha.com/siteverify');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
        'secret'   => $secret_key,
        'response' => $token
    ]));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $response = curl_exec($ch);
    if ($response === false) {
        return false;
    }
    $result = json_decode($response, true);
    return isset($result['success']) && $result['success'] === true;
}

$error_mensaje = '';
$exito_mensaje = '';

$registros_por_pagina = 50;
$pagina_actual = isset($_GET['pagina']) ? max(1, intval($_GET['pagina'])) : 1;
$offset = ($pagina_actual - 1) * $registros_por_pagina;

$resultado_total = $mysqli->query("SELECT COUNT(*) as total FROM usuarios");
$fila_total = $resultado_total->fetch_assoc();
$total_registros = $fila_total['total'];
$total_paginas = ceil($total_registros / $registros_por_pagina);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {

    if (isset($_POST['guardar'])) {
        if (empty($_POST['csrf_token']) || !verificar_csrf_token($_POST['csrf_token'])) {
            $error_mensaje = 'Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        } else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = 'Por favor completa el CAPTCHA.';
        } else {
            if (!verificar_hcaptcha($_POST['h-captcha-response'], $hcaptcha_secret_key)) {
                $error_mensaje = 'Verificación hCaptcha fallida. Intenta nuevamente.';
            } else if (!verificar_rate_limit($mysqli, $ip_cliente, 'insert', 5, 1)) {
                $error_mensaje = 'Demasiados intentos. Espera 1 minuto antes de insertar de nuevo.';
            } else if (empty($_POST['nombre'])) {
                $error_mensaje = 'El nombre no puede estar vacío.';
            } else {
                $nombre = trim($_POST['nombre']);
                if (strlen($nombre) > 255) {
                    $error_mensaje = 'El nombre es muy largo (máximo 255 caracteres).';
                } else {
                    $stmt = $mysqli->prepare("INSERT INTO usuarios (nombre) VALUES (?)");
                    $stmt->bind_param("s", $nombre);
                    $stmt->execute();
                    $stmt->close();

                    registrar_intento($mysqli, $ip_cliente, 'insert');

                    $exito_mensaje = 'Nombre guardado exitosamente.';

                    header("Refresh: 1; url=index.php");
                }
            }
        }
    }

    if (isset($_POST['borrar'])) {
        if (empty($_POST['csrf_token']) || !verificar_csrf_token($_POST['csrf_token'])) {
            $error_mensaje = 'Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        } else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = 'Por favor completa el CAPTCHA para eliminar.';
        } else if (!verificar_hcaptcha($_POST['h-captcha-response'], $hcaptcha_secret_key)) {
            $error_mensaje = 'Verificación hCaptcha fallida. Intenta nuevamente.';
        } else if (!verificar_rate_limit($mysqli, $ip_cliente, 'delete', 10, 1)) {
            $error_mensaje = 'Demasiados intentos de eliminación. Espera 1 minuto.';
        } else if (empty($_POST['id'])) {
            $error_mensaje = 'ID inválido.';
        } else {
            $id = intval($_POST['id']);
            $stmt = $mysqli->prepare("DELETE FROM usuarios WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();

            registrar_intento($mysqli, $ip_cliente, 'delete');
            $exito_mensaje = 'Registro eliminado exitosamente.';

            header("Refresh: 1; url=index.php");
        }
    }

    if (isset($_POST['editar'])) {
        if (empty($_POST['csrf_token']) || !verificar_csrf_token($_POST['csrf_token'])) {
            $error_mensaje = 'Token de seguridad inválido. Recarga la página e intenta de nuevo.';
        } else if (empty($_POST['h-captcha-response'])) {
            $error_mensaje = 'Por favor completa el CAPTCHA para actualizar.';
        } else if (!verificar_hcaptcha($_POST['h-captcha-response'], $hcaptcha_secret_key)) {
            $error_mensaje = 'Verificación hCaptcha fallida. Intenta nuevamente.';
        } else if (!verificar_rate_limit($mysqli, $ip_cliente, 'update', 10, 1)) {
            $error_mensaje = 'Demasiados intentos de actualización. Espera 1 minuto.';
        } else if (empty($_POST['id']) || empty($_POST['nombre'])) {
            $error_mensaje = 'Datos incompletos.';
        } else {
            $id = intval($_POST['id']);
            $nombre = trim($_POST['nombre']);

            if (strlen($nombre) > 255) {
                $error_mensaje = 'El nombre es muy largo.';
            } else {
                $stmt = $mysqli->prepare("UPDATE usuarios SET nombre = ? WHERE id = ?");
                $stmt->bind_param("si", $nombre, $id);
                $stmt->execute();
                $stmt->close();

                registrar_intento($mysqli, $ip_cliente, 'update');
                $exito_mensaje = 'Registro actualizado exitosamente.';

                header("Refresh: 1; url=index.php");
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>CRUD Para Seguridad de Apps (1 Campo)</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="container mt-5">

    <h2 class="text-center text-success">Nombres</h2>
    <div class="alert alert-info text-center">
        Sistema de Gestion de Usuarios
    </div>

    <?php if (!empty($error_mensaje)): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <?= $error_mensaje ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (!empty($exito_mensaje)): ?>
        <div class="alert alert-success alert-dismissible fade show">
            <?= $exito_mensaje ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card p-4 mb-4 shadow">
        <form method="POST" id="formGuardar">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">

            <div class="mb-3">
                <label class="form-label fw-bold">Nombre del Usuario:</label>
                <input type="text" name="nombre" class="form-control" placeholder="Escribe un nombre aquí..." required maxlength="255">
            </div>

            <div id="captchaContainer" class="mb-3" style="display: none;"></div>

            <button type="submit" name="guardar" class="btn btn-success w-100">Guardar Nombre</button>
        </form>
    </div>

    <table class="table table-bordered table-striped text-center">
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $result = $mysqli->query("SELECT * FROM usuarios ORDER BY id DESC LIMIT $registros_por_pagina OFFSET $offset");
            while ($row = $result->fetch_assoc()):
                $nombre_seguro = htmlspecialchars($row['nombre'], ENT_QUOTES, 'UTF-8');
            ?>
            <tr>
                <td><?= $row['id'] ?></td>
                <td><?= $nombre_seguro ?></td>
                <td>
                    <button class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#editModal<?= $row['id'] ?>">Editar</button>
                    <button class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal<?= $row['id'] ?>">Eliminar</button>
                </td>
            </tr>

            <div class="modal fade" id="editModal<?= $row['id'] ?>" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" id="editForm<?= $row['id'] ?>">
                            <div class="modal-header bg-warning text-dark">
                                <h5 class="modal-title">Editar Nombre</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <div class="mb-3">
                                    <label>Nombre</label>
                                    <input type="text" name="nombre" class="form-control" value="<?= $nombre_seguro ?>" required>
                                </div>
                                <div id="captchaContainerEdit<?= $row['id'] ?>" class="mb-3"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" name="editar" class="btn btn-warning editBtn" data-id="<?= $row['id'] ?>">Guardar Cambios</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="modal fade" id="deleteModal<?= $row['id'] ?>" tabindex="-1">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" id="deleteForm<?= $row['id'] ?>">
                            <div class="modal-header bg-danger text-white">
                                <h5 class="modal-title">Confirmar Eliminación</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token) ?>">
                                <input type="hidden" name="id" value="<?= $row['id'] ?>">
                                <p class="text-danger fw-bold">Eliminar este registro?</p>
                                <p class="text-muted">Nombre: <strong><?= $nombre_seguro ?></strong></p>
                                <p class="small text-muted">Esta acción no se puede deshacer.</p>
                                <div id="captchaContainerDelete<?= $row['id'] ?>" class="mb-3"></div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                <button type="submit" name="borrar" class="btn btn-danger deleteBtn" data-id="<?= $row['id'] ?>">Si, Eliminar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <?php endwhile; ?>
        </tbody>
    </table>

    <?php if ($total_paginas > 1): ?>
    <nav aria-label="Paginación" class="mt-4">
        <ul class="pagination justify-content-center">
            <?php if ($pagina_actual > 1): ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=<?= $pagina_actual - 1 ?>">Anterior</a>
                </li>
            <?php else: ?>
                <li class="page-item disabled">
                    <span class="page-link">Anterior</span>
                </li>
            <?php endif; ?>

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

            <?php if ($pagina_actual < $total_paginas): ?>
                <li class="page-item">
                    <a class="page-link" href="?pagina=<?= $pagina_actual + 1 ?>">Siguiente</a>
                </li>
            <?php else: ?>
                <li class="page-item disabled">
                    <span class="page-link">Siguiente</span>
                </li>
            <?php endif; ?>
        </ul>
    </nav>

    <div class="alert alert-info text-center mt-3">
        Mostrando registros del <?= ($offset + 1) ?> al <?= min($offset + $registros_por_pagina, $total_registros) ?> de <?= $total_registros ?> total
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        const HCAPTCHA_SITE_KEY = '<?= htmlspecialchars($hcaptcha_site_key) ?>';
        let hcaptchaScriptLoaded = false;
        const captchaLoaded = new Set();

        function loadHCaptchaScript() {
            if (hcaptchaScriptLoaded || window.hcaptcha) {
                hcaptchaScriptLoaded = true;
                return;
            }
            hcaptchaScriptLoaded = true;
            const script = document.createElement('script');
            script.src = 'https://js.hcaptcha.com/1/api.js';
            script.async = true;
            script.defer = true;
            document.body.appendChild(script);
        }

        function cargarCaptcha(containerId) {
            if (captchaLoaded.has(containerId)) return;
            captchaLoaded.add(containerId);
            loadHCaptchaScript();
            const container = document.getElementById(containerId);
            if (!container) return;
            container.style.display = 'block';
            const renderFn = () => {
                if (window.hcaptcha && window.hcaptcha.render) {
                    try {
                        window.hcaptcha.render(container, { sitekey: HCAPTCHA_SITE_KEY });
                    } catch(e) {}
                } else {
                    setTimeout(renderFn, 300);
                }
            };
            renderFn();
        }

        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('show.bs.modal', function() {
                this.querySelectorAll('[id^="captchaContainer"]').forEach(c => cargarCaptcha(c.id));
            });
        });

        document.getElementById('formGuardar').addEventListener('submit', function(e) {
            const captchaResponse = this.querySelector('[name="h-captcha-response"]');
            if (!captchaResponse || !captchaResponse.value) {
                e.preventDefault();
                cargarCaptcha('captchaContainer');
                alert('Por favor completa el CAPTCHA antes de enviar.');
            }
        });

        document.querySelectorAll('.editBtn, .deleteBtn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                const captchaResponse = this.closest('form').querySelector('[name="h-captcha-response"]');
                if (!captchaResponse || !captchaResponse.value) {
                    e.preventDefault();
                    alert('Por favor completa el CAPTCHA antes de continuar.');
                }
            });
        });

        document.addEventListener('DOMContentLoaded', function() {
            const errorAlert = document.querySelector('.alert-danger');
            if (errorAlert && errorAlert.textContent.includes('CAPTCHA')) {
                cargarCaptcha('captchaContainer');
            }
        });
    </script>
</body>
</html>
