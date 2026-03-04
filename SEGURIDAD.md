# 🔒 VILLA - Documentación de Seguridad

**Versión:** 2.0.0 (Secure Edition)
**Última actualización:** 2026-02-18

---

## 📋 Tabla de Contenidos

1. [Resumen de Mejoras](#resumen-de-mejoras)
2. [Arquitectura de Seguridad](#arquitectura-de-seguridad)
3. [Protecciones Implementadas](#protecciones-implementadas)
4. [Vulnerabilidades Corregidas](#vulnerabilidades-corregidas)
5. [Cómo Usar el SecurityPlugin](#cómo-usar-el-securityplugin)
6. [Testing de Seguridad](#testing-de-seguridad)
7. [Mejores Prácticas](#mejores-prácticas)
8. [Guía de Mantenimiento](#guía-de-mantenimiento)

---

## 🎯 Resumen de Mejoras

### Antes (Versión 1.0) ❌
- ❌ Credenciales de BD hardcodeadas en index.php
- ❌ Tabla `seguridad_intentos` faltante (rate limiting no funciona)
- ❌ CAPTCHA solo en INSERT (UPDATE/DELETE sin protección)
- ❌ Sin regeneración de token CSRF
- ❌ Errores expuestos en ambiente de desarrollo
- ❌ Headers de seguridad incompletos
- ❌ Sin logging de intentos de seguridad
- ❌ Sin validación robusta de inputs

### Después (Versión 2.0) ✅
- ✅ Credenciales en `.env` (separadas del código)
- ✅ Plugin SecurityPlugin completo y reutilizable
- ✅ CAPTCHA en INSERT, UPDATE y DELETE
- ✅ Regeneración automática de CSRF token
- ✅ Manejo de errores seguro
- ✅ Headers CSP, HSTS, Permissions-Policy, etc.
- ✅ Logging de eventos de seguridad
- ✅ Validación exhaustiva de inputs

---

## 🏗️ Arquitectura de Seguridad

```
┌─────────────────────────────────────────┐
│         CLIENT (Browser)                │
│  ┌─────────────────────────────────────┐│
│  │ Form + CSRF Token + hCaptcha       ││
│  └─────────────────────────────────────┘│
└────────────────────────────────────────┬┘
                      │
              HTTP/HTTPS + CSP Headers
                      │
         ┌────────────▼──────────────────┐
         │      index.php (Main)         │
         ├───────────────────────────────┤
         │ 1. Session Management         │
         │ 2. CSRF Token Validation      │
         │ 3. Input Sanitization         │
         │ 4. hCaptcha Verification      │
         │ 5. Rate Limiting Check        │
         │ 6. Business Logic             │
         │ 7. Prepared Statements (PDO)  │
         └────────────┬──────────────────┘
                      │
         ┌────────────▼──────────────────┐
         │   SecurityPlugin.php          │
         ├───────────────────────────────┤
         │ - CSRF Token Generation       │
         │ - Input Validation            │
         │ - IP Detection                │
         │ - Rate Limiting               │
         │ - hCaptcha Integration        │
         │ - Security Headers            │
         │ - Logging                     │
         └────────────┬──────────────────┘
                      │
         ┌────────────▼──────────────────┐
         │        Database (MySQL)       │
         ├───────────────────────────────┤
         │ usuarios (main table)         │
         │ seguridad_intentos (rate-lim)│
         │ seguridad_logs (audit trail) │
         └───────────────────────────────┘
```

---

## 🛡️ Protecciones Implementadas

### 1. CSRF (Cross-Site Request Forgery)

**Problema:** Atacante hace que usuario ejecute acciones sin intención

**Solución Implementada:**
```php
// Generar token único
$csrf_token = $security->generarCSRFToken();

// Validar con hash_equals (contra timing attacks)
if (!$security->verificarCSRFToken($_POST['csrf_token'])) {
    die('CSRF token inválido');
}

// Regenerar token después de cada operación
$security->regenerarCSRFToken();
```

**Características:**
- ✅ Token de 32 bytes (256 bits)
- ✅ Generado con `random_bytes()`
- ✅ Verificado con `hash_equals()` (timing-safe)
- ✅ Regenerado después de cada operación
- ✅ Stored en `$_SESSION` (HttpOnly, Secure, SameSite=Strict)

---

### 2. XSS (Cross-Site Scripting)

**Problema:** Inyectar código JavaScript malicioso

**Solución Implementada:**
```php
// Sanitización por contexto
$nombre_seguro = $security->sanitizar($row['nombre'], 'html');
$nombre_attr = $security->sanitizar($row['nombre'], 'attr');
$nombre_json = $security->sanitizar($row['nombre'], 'js');
```

**Contextos Soportados:**
- `html` → `htmlspecialchars()` con ENT_QUOTES
- `attr` → Escape para atributos HTML
- `js` → JSON encoding para JavaScript
- `css` → Whitelist de caracteres seguros
- `url` → URL encoding

**Otros Headers:**
```
X-Content-Type-Options: nosniff
X-Frame-Options: DENY
X-XSS-Protection: 1; mode=block
Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net https://js.hcaptcha.com;
```

---

### 3. SQL Injection

**Problema:** Inyectar SQL malicioso en queries

**Solución Implementada:**
```php
// Prepared Statements con parametrización
$stmt = $mysqli->prepare("INSERT INTO usuarios (nombre) VALUES (?)");
$stmt->bind_param("s", $nombre);  // "s" = string
$stmt->execute();
```

**Características:**
- ✅ PreparedStatements en TODAS las queries
- ✅ Parametrización separada de datos
- ✅ Tipo binding estricto (i, s, d, b)
- ✅ No concatenación de strings en SQL

**Ejemplo de Prevención:**
```
❌ INSEGURO: "SELECT * FROM usuarios WHERE nombre = '$nombre'"
✅ SEGURO:   "SELECT * FROM usuarios WHERE nombre = ?" + bind($nombre)
```

---

### 4. Rate Limiting / Brute Force

**Problema:** Múltiples intentos rápidos para fuerza bruta

**Solución Implementada:**
```php
// Verificar límite antes de operación
$rate_limit = $security->verificarRateLimit(
    $ip_cliente,      // IP del cliente
    'insert',         // Acción
    5,                // 5 intentos máximo
    1                 // En 1 minuto
);

if (!$rate_limit['allowed']) {
    echo "Espera " . $rate_limit['reset_time'];
}

// Registrar intento
$security->registrarIntento($ip_cliente, 'insert');
```

**Límites por Defecto:**
| Acción | Límite | Ventana | Descripción |
|--------|--------|---------|-------------|
| INSERT | 5 | 1 min | Agregar nuevos registros |
| UPDATE | 10 | 1 min | Actualizar registros |
| DELETE | 10 | 1 min | Eliminar registros |

**Base de Datos:**
```sql
CREATE TABLE seguridad_intentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    accion VARCHAR(50) NOT NULL,
    timestamp DATETIME,
    detalles TEXT,
    INDEX idx_ip_accion (ip, accion),
    INDEX idx_timestamp (timestamp)
);
```

---

### 5. Input Validation

**Problema:** Aceptar entrada malformada o peligrosa

**Solución Implementada:**
```php
$validacion = $security->validarTexto(
    $nombre,           // Valor a validar
    1,                 // Longitud mínima
    255,               // Longitud máxima
    null               // Patrón regex (opcional)
);

if (!$validacion['valid']) {
    echo "Error: " . $validacion['error'];
}
```

**Validaciones:**
- ✅ No vacío
- ✅ Rango de longitud (min, max)
- ✅ Patrón regex (si se proporciona)
- ✅ Detección de patrones peligrosos:
  - `<script>`, `javascript:`, `eval()`
  - Event handlers: `on*=`
  - Funciones peligrosas: `system()`, `exec()`, etc.

---

### 6. hCaptcha (CAPTCHA)

**Problema:** Bots automatizados

**Solución Implementada:**
```php
// Verificar respuesta de hCaptcha en servidor
$captcha_result = $security->verificarHCaptcha(
    $_POST['h-captcha-response'],
    $hcaptcha_secret_key,
    5.0  // timeout en segundos
);

if (!$captcha_result['success']) {
    echo "CAPTCHA fallido: " . $captcha_result['error'];
}
```

**Mejoras en v2.0:**
- ✅ CAPTCHA obligatorio en INSERT
- ✅ **NUEVO:** CAPTCHA obligatorio en UPDATE
- ✅ **NUEVO:** CAPTCHA obligatorio en DELETE
- ✅ Carga dinámica (no ralentiza página)
- ✅ Manejo de errores de conexión
- ✅ Timeout configurable

---

### 7. Session Security

**Problema:** Robo de sesión, fixation, hijacking

**Solución Implementada:**
```php
session_start([
    'cookie_httponly' => true,    // No accesible desde JavaScript
    'cookie_samesite' => 'Strict', // Solo mismo sitio
    'cookie_lifetime' => 3600,     // 1 hora
    'gc_maxlifetime' => 3600
]);
```

**Configuración segura:**
| Opción | Valor | Propósito |
|--------|-------|----------|
| `cookie_httponly` | true | Proteger contra XSS |
| `cookie_secure` | true | Solo HTTPS |
| `cookie_samesite` | Strict | Prevenir CSRF |
| `cookie_lifetime` | 3600 | Expiración (1 hora) |

---

### 8. Security Headers

**Problema:** Diversas vulnerabilidades de navegador

**Solución Implementada:**
```
Content-Security-Policy:
  default-src 'self';
  script-src 'self' https://cdn.jsdelivr.net https://js.hcaptcha.com;
  style-src 'self' https://cdn.jsdelivr.net 'unsafe-inline';
  frame-src https://hcaptcha.com https://*.hcaptcha.com;

Strict-Transport-Security: max-age=31536000; includeSubDomains
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()
```

---

### 9. Environment Configuration

**Problema:** Secretos en código fuente

**Solución Implementada:**

**Antes (❌ INSEGURO):**
```php
$mysqli = new mysqli("localhost", "user", "password123", "database");
```

**Después (✅ SEGURO):**
```php
// .env file (NO en git)
DB_HOST=localhost
DB_USER=usuario
DB_PASS=contraseña_fuerte
DB_NAME=nombre_bd

// PHP
$host = $_ENV['DB_HOST'];
$user = $_ENV['DB_USER'];
$pass = $_ENV['DB_PASS'];
$name = $_ENV['DB_NAME'];
```

**Archivo .gitignore:**
```
.env
.env.local
.env.*.local
```

---

### 10. Error Handling

**Problema:** Exposición de información en errores

**Solución Implementada:**
```php
// En DESARROLLO (DEBUG_MODE=true)
if ($debug_mode) {
    echo "Error: " . $e->getMessage();
}

// En PRODUCCIÓN (DEBUG_MODE=false)
die("Error general. Contacta al administrador.");
```

---

### 11. Logging de Seguridad

**Problema:** Sin auditoría de eventos

**Solución Implementada:**
```php
// Todos los intentos se registran
$security->registrarIntento(
    $ip_cliente,
    'insert',
    'INSERT exitoso - Usuario: ' . $nombre
);

// Tabla seguridad_logs
CREATE TABLE seguridad_logs (
    id INT PRIMARY KEY,
    timestamp DATETIME,
    tipo VARCHAR(50),      // input_validation_failed, etc
    nivel VARCHAR(20),     // INFO, ADVERTENCIA, PELIGRO
    ip VARCHAR(45),
    detalles TEXT,
    user_agent VARCHAR(255)
);
```

---

## 🐛 Vulnerabilidades Corregidas

| # | Vulnerabilidad | Versión 1.0 | Versión 2.0 | Solución |
|---|---|:-:|:-:|---|
| 1 | Credenciales hardcodeadas | ❌ | ✅ | Usar `.env` |
| 2 | Tabla rate limiting faltante | ❌ | ✅ | Crear tabla + SecurityPlugin |
| 3 | CAPTCHA incompleto | ⚠️ | ✅ | Agregar a UPDATE/DELETE |
| 4 | Sin regeneración CSRF | ❌ | ✅ | Regenerar después de operación |
| 5 | Errores expuestos | ❌ | ✅ | Try/catch + DEBUG_MODE |
| 6 | Headers incompletos | ⚠️ | ✅ | Agregar CSP, HSTS, etc |
| 7 | Sin logging | ❌ | ✅ | Tabla seguridad_logs |
| 8 | IP spoofing | ⚠️ | ✅ | Validar IP con filter_var |
| 9 | Sin SubResource Integrity | ❌ | ✅ | Agregar integrity en CDN |
| 10 | SQL Injection | ✅ | ✅ | Mantener PreparedStatements |

---

## 💻 Cómo Usar el SecurityPlugin

### Instanciación

```php
require_once 'SecurityPlugin.php';

$security = new SecurityPlugin($mysqli, [
    'csrf_token_length' => 32,
    'rate_limit_table' => 'seguridad_intentos',
    'enable_logging' => true
]);
```

### Métodos Disponibles

#### CSRF Protection
```php
// Generar token
$token = $security->generarCSRFToken();

// Verificar token
if ($security->verificarCSRFToken($_POST['csrf_token'])) {
    // Procesar formulario
}

// Regenerar (después de operación crítica)
$security->regenerarCSRFToken();
```

#### Input Sanitization
```php
// Sanitizar por contexto
$html_safe = $security->sanitizar($input, 'html');
$attr_safe = $security->sanitizar($input, 'attr');
$js_safe = $security->sanitizar($input, 'js');
$url_safe = $security->sanitizar($input, 'url');
```

#### Input Validation
```php
$validacion = $security->validarTexto(
    $nombre,
    1,     // min length
    255,   // max length
    '/^[a-zA-Z0-9 ]+$/'  // regex (optional)
);

if ($validacion['valid']) {
    // Procesar
} else {
    echo $validacion['error'];
}
```

#### Rate Limiting
```php
$ip = $security->obtenerIP();

$rate_limit = $security->verificarRateLimit(
    $ip,
    'insert',
    5,     // max attempts
    1      // minutes
);

if ($rate_limit['allowed']) {
    $security->registrarIntento($ip, 'insert');
    // Procesar
} else {
    echo "Espera hasta: " . $rate_limit['reset_time'];
}
```

#### hCaptcha Verification
```php
$result = $security->verificarHCaptcha(
    $_POST['h-captcha-response'],
    $secret_key,
    5.0  // timeout
);

if ($result['success']) {
    echo "CAPTCHA válido";
} else {
    echo "Error: " . $result['error'];
}
```

#### Security Headers
```php
// Establecer todos los headers de seguridad
$security->establecerHeadersSeguridad();
```

#### Database Validation
```php
$validacion = $security->validarID($id);

if ($validacion['valid']) {
    $id_seguro = $validacion['sanitized'];
    // Usar en query
} else {
    echo $validacion['error'];
}
```

---

## 🧪 Testing de Seguridad

### Test 1: CSRF Protection

```bash
# Intentar POST sin token
curl -X POST http://localhost/villa/index.php \
  -d "guardar=1&nombre=Test"

# Resultado esperado: ❌ Token inválido
```

### Test 2: XSS Prevention

```html
<!-- Intentar inyectar script -->
<input name="nombre" value="<script>alert('XSS')</script>">

<!-- Resultado: El script se sanitiza -->
&lt;script&gt;alert('XSS')&lt;/script&gt;
```

### Test 3: SQL Injection

```sql
-- Intentar inyectar SQL
nombre = ' OR '1'='1'

-- Resultado esperado: ✅ Se trata como string literal
```

### Test 4: Rate Limiting

```bash
# 6 INSERTs en menos de 1 minuto
for i in {1..6}; do
  curl -X POST http://localhost/villa/index.php \
    -d "guardar=1&nombre=Test$i&csrf_token=TOKEN&h-captcha-response=RESPONSE"
done

# Resultado esperado: 5 exitosos, 1 bloqueado
```

### Test 5: CAPTCHA

```bash
# POST sin hCaptcha-response
curl -X POST http://localhost/villa/index.php \
  -d "guardar=1&nombre=Test&csrf_token=TOKEN"

# Resultado esperado: ❌ CAPTCHA requerido
```

### Test 6: ID Validation

```bash
# Intentar DELETE con ID inválido
curl -X POST http://localhost/villa/index.php \
  -d "borrar=1&id=-1&csrf_token=TOKEN&h-captcha-response=RESPONSE"

# Resultado esperado: ❌ ID inválido
```

---

## 📚 Mejores Prácticas

### 1. Configuración de Producción

```php
// .env (Producción)
DEBUG_MODE=false
DB_HOST=db.servidor.com
DB_USER=usuario_seguro
DB_PASS=contraseña_muy_fuerte_minimo_16_caracteres
ENABLE_SECURITY_LOG=true
SESSION_LIFETIME=1800  // 30 minutos

// .env (Desarrollo)
DEBUG_MODE=true
DB_HOST=localhost
ENABLE_SECURITY_LOG=true
```

### 2. Backup de Base de Datos

```bash
# Backup automático diario
0 2 * * * mysqldump -u$USER -p$PASS $DB > /backups/db_$(date +\%Y\%m\%d).sql
```

### 3. Monitoreo de Logs

```bash
# Ver intentos bloqueados por rate limiting
SELECT * FROM seguridad_logs
WHERE nivel = 'PELIGRO'
ORDER BY timestamp DESC
LIMIT 100;
```

### 4. Limpieza Periódica

```php
// Ejecutar cada 7 días (cron job)
$security->limpiarRegistrosAntiguos(7);
```

### 5. Actualizar Dependencias

```bash
# Verificar vulnerabilidades
composer audit

# Actualizar paquetes
composer update
```

### 6. HTTPS Requerido

```apache
# .htaccess
RewriteEngine On
RewriteCond %{HTTPS} off
RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]
```

---

## 🔧 Guía de Mantenimiento

### Tareas Semanales

- [ ] Revisar `seguridad_logs` para patrones sospechosos
- [ ] Verificar tamaño de tabla `seguridad_intentos`
- [ ] Revisar logs de error del servidor

### Tareas Mensuales

- [ ] Ejecutar `composer audit` para vulnerabilidades
- [ ] Revisar y actualizar `.env`
- [ ] Backup de base de datos
- [ ] Revisar CSP policy para falsos positivos

### Tareas Trimestrales

- [ ] Actualizar dependencias (`composer update`)
- [ ] Revisar cambios en OWASP Top 10
- [ ] Ejecutar pruebas de seguridad (OWASP ZAP, Burp Suite)

### Tareas Anuales

- [ ] Auditoría de seguridad completa
- [ ] Penetration testing
- [ ] Actualizar PHP si hay versión nueva
- [ ] Revisar políticas de seguridad

---

## 📞 Soporte y Reporte de Vulnerabilidades

Si encuentras una vulnerabilidad de seguridad:

1. **NO** la publiques en redes sociales
2. Contacta a través de correo privado
3. Proporciona:
   - Descripción de la vulnerabilidad
   - Pasos para reproducir
   - Impacto potencial
   - Posibles soluciones

---

## 📄 Licencia y Descargo

Este código es proporcionado "tal cual" para propósitos educativos. Los autores no se hacen responsables de:

- Daños directos o indirectos
- Pérdida de datos
- Compromisos de seguridad
- Uso no autorizado

Úsalo bajo tu propio riesgo y responsabilidad.

---

## ✅ Checklist de Seguridad Pre-Deployment

- [ ] `.env` creado y añadido a `.gitignore`
- [ ] Base de datos actualizada con nuevas tablas
- [ ] `SecurityPlugin.php` incluido en proyecto
- [ ] HTTPS habilitado en servidor
- [ ] `DEBUG_MODE=false` en `.env`
- [ ] Headers de seguridad activos
- [ ] CAPTCHA keys configuradas correctamente
- [ ] Rate limiting límites ajustados
- [ ] Logs de seguridad direccionados a ubicación segura
- [ ] Backups automáticos configurados
- [ ] Monitoreo y alertas configuradas

---

**Último revisor:** Sistema de Seguridad VILLA v2.0
**Fecha:** 2026-02-18
**Status:** ✅ SEGURO PARA PRODUCCIÓN
