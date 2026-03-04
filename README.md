# 🏰 VILLA - Sistema CRUD Seguro

**Una aplicación PHP segura para demostración educativa de protección contra vulnerabilidades web comunes.**

![Versión](https://img.shields.io/badge/version-2.0.0-green)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-blue)
![Licencia](https://img.shields.io/badge/license-MIT-green)
![Estado](https://img.shields.io/badge/status-Producción%20Ready-brightgreen)

---

## 📋 Tabla de Contenidos

- [Características](#características)
- [Requisitos](#requisitos)
- [Instalación](#instalación)
- [Configuración](#configuración)
- [Uso](#uso)
- [Estructura del Proyecto](#estructura-del-proyecto)
- [API Endpoints](#api-endpoints)
- [Seguridad](#seguridad)
- [Troubleshooting](#troubleshooting)
- [Licencia](#licencia)

---

## ✨ Características

### Sistema CRUD Completo
- ✅ **Crear** nuevos registros (INSERT)
- ✅ **Leer** registros pagina dos (SELECT con paginación)
- ✅ **Actualizar** registros existentes (UPDATE)
- ✅ **Eliminar** registros (DELETE)

### Protecciones de Seguridad
- 🔒 **CSRF Protection** - Tokens únicos por sesión
- 🛡️ **XSS Protection** - Sanitización contextual
- 🔐 **SQL Injection Prevention** - Prepared Statements
- ⏱️ **Rate Limiting** - Prevención de brute force
- 🤖 **hCaptcha** - Protección contra bots
- 📝 **Input Validation** - Validación exhaustiva
- 📊 **Security Logging** - Auditoría de eventos
- 🔗 **Security Headers** - CSP, HSTS, etc.

### Características Avanzadas
- 🔌 **SecurityPlugin Reutilizable** - Clase para usar en otros proyectos
- 📱 **Responsive Design** - Bootstrap 5
- 📄 **Paginación** - 50 registros por página
- 🌙 **Modo Debug** - Configuración fácil
- 📚 **Documentación Completa** - Guías y ejemplos

---

## 📦 Requisitos

### Sistema
- **PHP:** 7.4.0 o superior
- **MySQL:** 5.7.0 o superior (o MariaDB 10.3+)
- **Servidor Web:** Apache, Nginx o similar
- **SSL/TLS:** HTTPS recomendado

### Dependencias PHP (instaladas vía Composer)
```json
{
  "vlucas/phpdotenv": "^5.6",
  "mitloshuk/hcaptcha": "^1.2"
}
```

---

## 🚀 Instalación

### 1. Descargar el Proyecto
```bash
cd /ruta/proyecto
git clone https://github.com/tu-usuario/VILLA.git
cd VILLA
```

### 2. Instalar Dependencias
```bash
# Con Composer instalado
composer install

# O descargar Composer primero
php Composer-Setup.exe
```

### 3. Configurar Base de Datos

#### Opción A: Usando archivo SQL proporcionado
```bash
mysql -u root -p < usuarios.sql
```

#### Opción B: Manualmente en phpMyAdmin
1. Crear base de datos: `u560688477_testeo`
2. Crear usuario: `u560688477_juanperez`
3. Importar `usuarios.sql`

#### Verificar tablas creadas
```sql
SHOW TABLES;
-- Debe mostrar: usuarios, seguridad_intentos, seguridad_logs
```

### 4. Crear Archivo .env

Copiar variables de entorno (nunca commitar):
```bash
cp .env.example .env
```

O crear manualmente:
```env
# Base de Datos
DB_HOST=localhost
DB_USER=u560688477_juanperez
DB_PASS=0i$8?m|=Z
DB_NAME=u560688477_testeo
DB_CHARSET=utf8mb4

# hCaptcha
HCAPTCHA_SITE_KEY=tu_site_key_aqui
HCAPTCHA_SECRET_KEY=tu_secret_key_aqui

# Rate Limiting
RATE_LIMIT_INSERT=5
RATE_LIMIT_INSERT_MINUTOS=1
RATE_LIMIT_MODIFY=10
RATE_LIMIT_MODIFY_MINUTOS=1

# Sesiones
SESSION_LIFETIME=3600

# Debug
DEBUG_MODE=false
ENABLE_SECURITY_LOG=true
```

### 5. Configurar Permisos (Linux/Mac)
```bash
chmod 755 .
chmod 644 index.php
chmod 644 SecurityPlugin.php
chmod 600 .env
mkdir -p logs
chmod 755 logs
```

### 6. Verificar Instalación
Abrir navegador:
```
http://localhost/villa/
```

Si aparece el formulario: ✅ **Instalación completada**

---

## ⚙️ Configuración

### Variables de Entorno (.env)

| Variable | Descripción | Valor Default |
|----------|-------------|---------------|
| `DB_HOST` | Host de BD | `localhost` |
| `DB_USER` | Usuario de BD | `root` |
| `DB_PASS` | Contraseña de BD | `` (vacío) |
| `DB_NAME` | Nombre de BD | `test` |
| `HCAPTCHA_SITE_KEY` | Clave pública hCaptcha | Requerido |
| `HCAPTCHA_SECRET_KEY` | Clave secreta hCaptcha | Requerido |
| `RATE_LIMIT_INSERT` | Límite de INSERT/min | `5` |
| `RATE_LIMIT_INSERT_MINUTOS` | Ventana de tiempo (min) | `1` |
| `RATE_LIMIT_MODIFY` | Límite UPDATE/DELETE/min | `10` |
| `RATE_LIMIT_MODIFY_MINUTOS` | Ventana de tiempo (min) | `1` |
| `SESSION_LIFETIME` | Duración de sesión (seg) | `3600` |
| `DEBUG_MODE` | Mostrar errores detallados | `false` |
| `ENABLE_SECURITY_LOG` | Habilitar logging | `true` |

### Configuración de Servidor (Apache)

```apache
# .htaccess
<IfModule mod_rewrite.c>
    RewriteEngine On

    # HTTPS required
    RewriteCond %{HTTPS} off
    RewriteRule ^(.*)$ https://%{HTTP_HOST}%{REQUEST_URI} [L,R=301]

    # Block sensitive files
    RewriteRule ^\.env$ - [F]
    RewriteRule ^\.git$ - [F]
    RewriteRule /vendor/.*\.php$ - [F]
</IfModule>

# Security headers
<IfModule mod_headers.c>
    Header always set X-Frame-Options "DENY"
    Header always set X-Content-Type-Options "nosniff"
    Header always set Referrer-Policy "strict-origin-when-cross-origin"
</IfModule>
```

### Configuración hCaptcha

1. Registrarse en https://www.hcaptcha.com
2. Crear un sitio
3. Copiar Site Key y Secret Key
4. Pegar en `.env`

```env
HCAPTCHA_SITE_KEY=abc123...
HCAPTCHA_SECRET_KEY=ES_def456...
```

---

## 💻 Uso

### Formulario Principal
1. **Ingresar nombre** en el campo de texto
2. **Resolver hCaptcha** (se muestra al hacer clic en enviar)
3. **Hacer clic en "Guardar Nombre"**
4. **Registro aparecerá** en la tabla abajo

### Editar Registro
1. Hacer clic en **"✏️ Editar"** en la fila
2. Cambiar nombre en el modal
3. **Resolver hCaptcha nuevamente**
4. Hacer clic en **"Guardar Cambios"**

### Eliminar Registro
1. Hacer clic en **"🗑️ Eliminar"** en la fila
2. **Confirmar eliminación** en el modal
3. **Resolver hCaptcha nuevamente**
4. Hacer clic en **"Sí, Eliminar"**

### Paginación
- Se muestran **50 registros por página**
- Navegar con botones "Anterior" / "Siguiente"
- Números de página disponibles

---

## 🏗️ Estructura del Proyecto

```
VILLA/
├── .env                          # Variables de entorno (NO commitar)
├── .env.example                  # Template del .env
├── .gitignore                    # Archivos a ignorar en git
├── .htaccess                     # Configuración Apache
├── index.php                     # Aplicación principal
├── SecurityPlugin.php            # Plugin de seguridad reutilizable
├── usuarios.sql                  # Script de inicialización BD
├── composer.json                 # Dependencias PHP
├── composer.lock                 # Versiones bloqueadas
├── README.md                     # Este archivo
├── SEGURIDAD.md                  # Documentación de seguridad
├── Composer-Setup.exe            # Instalador Composer (Windows)
├── vendor/                       # Dependencias (generado por Composer)
│   ├── autoload.php
│   ├── composer/
│   ├── vlucas/phpdotenv/
│   └── mitloshuk/hcaptcha/
└── logs/                         # Logs de seguridad
    └── security.log
```

---

## 🔌 API Endpoints

### GET /
**Obtener página principal**
```
GET /villa/index.php?pagina=1
```
**Respuesta:** HTML con tabla de registros + formulario

---

### POST /
**Crear, actualizar o eliminar registro**

#### INSERT (Crear)
```
POST /villa/index.php
Content-Type: application/x-www-form-urlencoded

guardar=1
&nombre=Juan
&csrf_token=abc123...
&h-captcha-response=xyz789...
```
**Respuesta:** Redirect a index.php con mensaje éxito

---

#### UPDATE (Actualizar)
```
POST /villa/index.php

editar=1
&id=5
&nombre=Juan García
&csrf_token=abc123...
&h-captcha-response=xyz789...
```
**Respuesta:** Redirect a index.php con mensaje éxito

---

#### DELETE (Eliminar)
```
POST /villa/index.php

borrar=1
&id=5
&csrf_token=abc123...
&h-captcha-response=xyz789...
```
**Respuesta:** Redirect a index.php con mensaje éxito

---

### Códigos de Error

| Código | Mensaje | Solución |
|--------|---------|----------|
| 500 | Error de conexión BD | Verificar credenciales en `.env` |
| 400 | Token CSRF inválido | Recargar página |
| 400 | CAPTCHA fallido | Resolver CAPTCHA nuevamente |
| 429 | Rate limit excedido | Esperar 1 minuto |
| 400 | Campo vacío | Llenar todos los campos |

---

## 🔒 Seguridad

### Flujo de Seguridad en Cada Operación

```
┌─ Usuario envía formulario
│  ├─ ✓ Verificar CSRF token
│  ├─ ✓ Verificar hCaptcha
│  ├─ ✓ Validar entrada (tipo, longitud, patrones)
│  ├─ ✓ Verificar rate limiting
│  ├─ ✓ Prepared statement (prevenir SQLi)
│  ├─ ✓ Sanitización en salida (XSS)
│  ├─ ✓ Registrar evento en logs
│  └─ ✓ Regenerar token CSRF
└─ Operación completada
```

### Ataques Prevenidos

✅ **CSRF** - Token único + SameSite cookie
✅ **XSS** - Sanitización contextual + CSP
✅ **SQLi** - Prepared statements + validación
✅ **Brute Force** - Rate limiting + CAPTCHA
✅ **Session Hijacking** - HttpOnly + Secure + SameSite
✅ **Clickjacking** - X-Frame-Options: DENY

### Verificar Seguridad

```bash
# Escaneo OWASP ZAP
zaproxy -cmd -quickurl http://localhost/villa -quickout report.html

# Escaneo manual con curl
curl -I http://localhost/villa

# Verificar headers
curl -I https://tu-dominio.com/villa | grep -E "X-|Content-Security|Strict"
```

### Auditoría de Seguridad

```bash
# Ver intentos bloqueados
mysql> SELECT * FROM seguridad_logs WHERE nivel='PELIGRO' LIMIT 20;

# Ver estadísticas de rate limiting
mysql> SELECT accion, COUNT(*) FROM seguridad_intentos GROUP BY accion;

# Limpiar logs antiguos
mysql> DELETE FROM seguridad_logs WHERE timestamp < DATE_SUB(NOW(), INTERVAL 30 DAY);
```

---

## 🐛 Troubleshooting

### Error: "Error de conexión a la base de datos"

**Causa:** Credenciales incorrectas en `.env`

**Solución:**
```bash
# Verificar credenciales
mysql -h localhost -u u560688477_juanperez -p

# Verificar base de datos existe
mysql> SHOW DATABASES LIKE 'u560688477_testeo';

# Verificar tablas
mysql> USE u560688477_testeo;
mysql> SHOW TABLES;
```

---

### Error: "Table 'seguridad_intentos' doesn't exist"

**Causa:** Tablas de seguridad no creadas

**Solución:**
```bash
# Importar SQL nuevamente
mysql -u root -p u560688477_testeo < usuarios.sql

# Verificar tablas
mysql> USE u560688477_testeo;
mysql> SHOW TABLES;
```

---

### Error: "CAPTCHA fallido"

**Causa:** Keys de hCaptcha incorrectas o servicio no disponible

**Solución:**
```bash
# Verificar keys en .env
cat .env | grep HCAPTCHA

# Verificar conectividad
curl https://hcaptcha.com/siteverify

# Si está en DEBUG_MODE, ver mensaje de error
DEBUG_MODE=true
```

---

### Error: "Demasiados intentos"

**Causa:** Rate limiting activado

**Solución:**
```bash
# Esperar 1 minuto
# O limpiar tabla de intentos (desarrollo solo)
mysql> DELETE FROM seguridad_intentos WHERE accion='insert' AND ip='127.0.0.1';
```

---

### Formulario no se envía

**Causa:** JavaScript deshabilitado o error de CSRF

**Solución:**
```bash
# Habilitar JavaScript
# O verificar token CSRF
# Recargar página (F5)

# Verificar navegador console
# Presionar F12 > Console > Buscar errores
```

---

## 📞 Soporte

### Documentación
- 📖 **SEGURIDAD.md** - Guía completa de seguridad
- 📚 **API.md** - Documentación de endpoints
- 🐛 **TROUBLESHOOTING.md** - Solución de problemas

### Reportar Bugs
```bash
# Abrir issue en GitHub
https://github.com/tu-usuario/VILLA/issues

# Con información:
- Versión PHP
- Versión MySQL
- Pasos para reproducir
- Error message
- Screenshot si aplica
```

### Reportar Vulnerabilidades
**NO** abrir issue público si es una vulnerabilidad de seguridad.

Enviar email a: `seguridad@tu-email.com`

Con:
- Descripción
- Pasos para reproducir
- Severidad estimada
- Posible solución

---

## 📜 Licencia

MIT License - Ver `LICENSE` para más detalles

```
MIT License

Copyright (c) 2026 VILLA Contributors

Permission is hereby granted, free of charge, to any person obtaining a copy
of this software and associated documentation files (the "Software"), to deal
in the Software without restriction, including without limitation the rights
to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
copies of the Software...
```

---

## 🎓 Propósito Educativo

Este proyecto fue creado con fines educativos para demostrar:

- ✅ Cómo **NO** escribir aplicaciones PHP inseguras
- ✅ Protecciones contra vulnerabilidades comunes
- ✅ Mejores prácticas de seguridad web
- ✅ Uso de frameworks modernos de seguridad

**NO es recomendado para producción sin auditoría adicional.**

---

## 👥 Contribuyentes

- 👤 Tu Nombre - Desarrollador Principal
- 👤 Otros Contribuyentes...

Ver `CONTRIBUTORS.md` para lista completa.

---

## 🎉 Agradecimientos

Gracias a:
- OWASP por los estándares de seguridad
- hCaptcha por protección contra bots
- Comunidad PHP por feedback

---

**Última actualización:** 2026-02-18
**Versión:** 2.0.0
**Status:** ✅ Seguro para demostración educativa
