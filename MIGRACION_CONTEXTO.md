# Base de Conocimiento — Migración SIMA a `sima-app`

**Fecha de creación:** 2026-11-26  
**Proyecto origen (legado):** `d:\workspace\sima` (Producción: `C:\xampp\htdocs\sima`)  
**Proyecto nuevo (modular):** `d:\workspace\sima-app` (Producción sugerida: `C:\xampp\htdocs\sima-app`)  
**Estrategia:** *Strangler Fig* (migración progresiva por módulos compartiendo la base de datos MySQL `sima`).

---

## 1. Contexto del Sistema Legado (`sima`)

- **Arquitectura:** PHP legado estilo LegoBox (`index.php` -> `core/autoload.php` -> `core/modules/index/{model,action,view}`).
- **Servidor de producción:** Windows Server con XAMPP y **PHP 7.4.23** (`mysql`/`mysqli` sin prepared statements en modelos legados).
- **Entorno de desarrollo:** Windows con PHP **8.2.12** y Composer.
- **Autenticación legada:**
  - Tabla `user` con columna `password` hasheada con `sha1(md5($pass))`.
  - Roles fijos por entero en `user.is_admin`: `0` (Consultas), `1` (Turnero), `2` (Turnero-Caja), `3` (Facturación), `4` (Informes), `10` (Administrador), más `user.modulo` (`1` Imágenes, `7` Consultorio, `8` Laboratorio).
  - Sesión estándar PHP (`PHPSESSID`, `$_SESSION['user_id']`).

### 1.1. Módulos migrados en esta primera etapa

1. **WhatsApp Cloud API (Meta)**
   - Migración origen: `database/migrations/001_whatsapp_module_up.sql`
   - Tablas propias: `whatsapp_config`, `whatsapp_consentimientos_log`, `whatsapp_recordatorios`, `whatsapp_eventos`, `whatsapp_webhook_log`.
   - Columnas añadidas en tabla `pacient`: `wa_codigo_area`, `wa_numero`, `telefono_whatsapp`, `acepta_whatsapp`, `wa_fecha_aceptacion`, `wa_fecha_revocacion`.
   - Cifrado: AES-256-GCM sobre `access_token` y `app_secret` usando `WHATSAPP_ENCRYPTION_KEY` o archivo `whatsapp_secret.key`.
2. **Facturación Electrónica ARCA (ex AFIP) + Atenciones**
   - Migraciones origen: `database/migrations/002_arca_module_up.sql` y `003_arca_solo_estudios_up.sql`.
   - Tablas propias: `arca_config`, `arca_emisores`, `arca_certificados`, `arca_puntos_venta`, `arca_ta`, `arca_parametros`, `arca_comprobantes`, `arca_comprobante_items`, `arca_envios`, `arca_eventos`, `arca_log_ws`, `arca_categorias_estudio`.
   - Cifrado: AES-256-GCM sobre `email_smtp_pass`, `arca_certificados.clave_privada_enc` y tokens `arca_ta` usando `ARCA_ENCRYPTION_KEY` o archivo `arca_secret.key`.
   - Reglas de negocio vigentes:
     - **RN-02:** No emitir si la atención (`consulta_id`) ya tiene una factura autorizada vigente (`anulado = 0`).
     - **RN-03 / RN-16:** Receptor siempre es el paciente de la ficha (`pacient`), Condición IVA Consumidor Final (`5`).
     - **RN-04 / RN-05 / RN-06:** Numeración serializada con `GET_LOCK` de MySQL, reserva previa de número en BD, y recuperación automática vía `FECompConsultar` ante timeout.
     - **RN-08:** Si el importe supera `umbral_consumidor_final`, el DNI del paciente es obligatorio.
     - **RN-15 / RN-17 / RN-18:** Solo estudios de categorías habilitadas en `arca_categorias_estudio` (`facturable = 1`), cobertura particular (`osocial_id` vacío, `2`, o nombre con `particular`), con ítem único genérico de la categoría.

### 1.2. Puntos de acoplamiento con el SIMA legado

Mientras `sima` viejo siga cargando pacientes y turnos en producción:

- `core/modules/index/action/addreservation/action-default.php` y `updatereservation/action-default.php` invocan `WhatsAppEngine::generateForTurno(...)`. Como respaldo adicional, el cron de `sima-app` también ejecuta `ReminderService::generateUpcomingReminders(4)` para generar recordatorios de turnos próximos cargados en BD.
- `addpacient`, `editpacient` y `updatepacient` en `sima` viejo mantienen los campos de teléfono/consentimiento WhatsApp en `pacient`.
- `view/layout.php` en `sima` viejo sigue teniendo los menús a WhatsApp y ARCA (ocultar o redirigir cuando se haga el corte definitivo).

---

## 2. Decisiones Arquitectónicas de `sima-app`

### 2.1. Compatibilidad PHP 7.4 – 8.2 (sin múltiples versiones de PHP en XAMPP)

- En Windows Server con XAMPP, Apache `mod_php` carga un único módulo PHP por instancia. Correr dos versiones simultáneas requiere `mod_fcgid`/doble Apache, doble `php.ini` (`openssl`, `soap`, `curl`, `pdo_mysql`, `mbstring`, `cacert.pem`) y riesgo de desfase en el `PATH` del Programador de Tareas.
- **Solución adoptada:** todo el código de `sima-app` usa sintaxis compatible con **PHP 7.4+ y 8.2+** (sin `match`, sin `str_contains`/`str_starts_with`/`str_ends_with`, sin *union types*, *enums* ni *arrow functions*). Ambos sistemas corren sobre el mismo XAMPP PHP 7.4 de producción.

### 2.2. Aislamiento completo entre `sima` y `sima-app`

| Aspecto | SIMA Legado (`sima`) | SIMA Nuevo (`sima-app`) |
|---|---|---|
| Carpeta raíz | `C:\xampp\htdocs\sima` | `C:\xampp\htdocs\sima-app` |
| Entrada web | `/index.php` | `/public/index.php` (Front Controller + `.htaccess`) |
| Cookie de sesión | `PHPSESSID` (path `/`) | `SIMA_APP_SESSID` (path `/sima-app/`, `HttpOnly`, `SameSite=Lax`) |
| Clave de sesión UID | `$_SESSION['user_id']` | `$_SESSION['sima_app_user_id']` |
| Capa BD | `mysqli` concatenado (`Executor`) | **PDO** con Prepared Statements (`utf8mb4`) |
| Seguridad | Sin CSRF centralizado | `Csrf` en POST/AJAX + `Auth` + RBAC por ruta |
| Clases / Autoload | Clases globales LegoBox | PSR-4 bajo `namespace App\*` (`composer.json`) |
| Librerías y Assets | En raíz pública | Copiados localmente en `lib/` (protegido) y `public/assets/` (offline-ready) |

---

## 3. Modelo RBAC (Usuarios, Roles y Permisos)

Definido en `database/migrations/004_rbac_up.sql` (reversible con `004_rbac_down.sql`):

- `sys_roles`: roles del sistema (`admin`, `facturacion`, `whatsapp_op`, `auditor` + roles personalizados).
- `sys_permissions`: catálogo granular por módulo:
  - `general`: `dashboard.view`
  - `seguridad`: `users.view`, `users.manage`, `roles.view`, `roles.manage`
  - `whatsapp`: `whatsapp.view`, `whatsapp.send`, `whatsapp.config`
  - `arca`: `arca.view`, `arca.emit`, `arca.void`, `arca.send`, `arca.config`
- `sys_role_permissions`: matriz rol <-> permiso.
- `sys_user_roles`: asignación múltiple de roles por `user.id`.
- `sys_user_auth`: almacena `password_hash` moderno (`password_hash(..., PASSWORD_DEFAULT)`).
  - **Migración transparente de contraseñas:** al iniciar sesión, si el usuario aún no tiene fila en `sys_user_auth`, valida contra `user.password` (`sha1(md5(...))`) y guarda automáticamente su `password_hash` moderno sin romper el login del SIMA legado.
- `sys_audit_log`: auditoría de logins, cambios de seguridad, configuración y emisión/anulación ARCA.
- **Seed inicial desde `user.is_admin`:** `10 -> admin`, `3 -> facturacion`, `1,2 -> whatsapp_op`, `0,4 -> auditor`.

---

## 4. Estructura de Archivos de `d:\workspace\sima-app`

```text
sima-app/
├── .env / .env.example                 # Variables de entorno (DB, sesión, llaves, storage)
├── .htaccess                           # Redirección hacia public/
├── composer.json                       # Autoload PSR-4 ("App\\": "app/")
├── MIGRACION_CONTEXTO.md               # Este documento
├── config/
│   └── .htaccess                       # Acceso web denegado
├── cron/
│   ├── arca_procesar_pendientes.php    # Verificación timeouts WSFE + reintentos envíos
│   └── whatsapp_enviar_pendientes.php  # Cola de recordatorios WhatsApp
├── database/migrations/
│   ├── 004_rbac_up.sql                 # Tablas RBAC + seed inicial
│   ├── 004_rbac_down.sql               # Rollback RBAC
│   └── migrate.php                     # Ejecutor único (registra en schema_migrations)
├── lib/                                # PHPMailer y TCPDF locales (.htaccess denegado)
├── public/
│   ├── .htaccess                       # Rewrite a index.php
│   ├── index.php                       # Front Controller y mapa de rutas
│   └── assets/                         # bootstrap3, font-awesome, jquery.min.js, logo.png
├── storage/
│   ├── .htaccess                       # Acceso web denegado
│   ├── comprobantes/                   # PDFs nuevos generados por ARCA
│   └── logs/
├── app/
│   ├── Core/                           # Auth, Audit, Crypto, Csrf, Database, Env, Router, Session, View
│   ├── Models/                         # UserModel, RoleModel, PermissionModel
│   ├── Controllers/                    # AuthController, DashboardController, UserController, RoleController, WhatsAppController, ArcaController
│   └── Services/
│       ├── WhatsApp/                   # CloudApiClient, ConfigService, ErrorCatalog, PhoneNormalizer, ReminderService
│       └── Arca/                       # ArcaService, ConfigService, DispatchService, ErrorCatalog, MailerService, PdfService, WsaaClient, WsfeClient
└── views/
    ├── layouts/app.php
    ├── auth/ (login.php, password.php)
    ├── dashboard/index.php
    ├── users/ (index.php, form.php)
    ├── roles/ (index.php, form.php)
    ├── whatsapp/ (config.php, reminders.php)
    ├── arca/ (atenciones.php, comprobantes.php, config.php)
    └── errors/ (403.php, 404.php)
```

---

## 5. Rutas Registradas (`public/index.php`)

- **Auth y Perfil:** `GET/POST /login`, `GET /logout`, `GET/POST /perfil/password`
- **Inicio:** `GET /`
- **Seguridad (RBAC):**
  - `GET /usuarios`, `GET/POST /usuarios/nuevo`, `GET/POST /usuarios/editar`
  - `GET /roles`, `GET/POST /roles/nuevo`, `GET/POST /roles/editar`
- **WhatsApp:**
  - `GET/POST /whatsapp/config`, `POST /whatsapp/test-connection`, `POST /whatsapp/test-send`
  - `GET /whatsapp/recordatorios`, `GET /whatsapp/detalle`, `POST /whatsapp/enviar`, `POST /whatsapp/enviar-lote`, `POST /whatsapp/generar`
  - Webhook público Meta (sin auth ni CSRF): `GET/POST /webhook/whatsapp`
- **ARCA:**
  - `GET /arca/atenciones`, `GET /arca/atenciones/datos`, `POST /arca/emitir`
  - `GET /arca/comprobantes`, `GET /arca/comprobantes/detalle`, `GET /arca/pdf`, `GET /arca/exportar-csv`, `POST /arca/reenviar`, `POST /arca/anular`
  - `GET /arca/config`, `POST /arca/config/guardar`, `POST /arca/config/emisor`, `POST /arca/config/csr`, `POST /arca/config/certificado`, `POST /arca/config/puntos-venta`, `POST /arca/config/sync-params`, `POST /arca/config/categorias`, `POST /arca/config/test`, `POST /arca/config/test-email`

---

## 6. Estado de Verificación y Pendientes

### Verificado en desarrollo (2026-11-26)
- `php -l` sobre los 50 archivos PHP de `app/`, `public/`, `views/`, `cron/`, `database/`: **0 errores**.
- Revisión de compatibilidad PHP 7.4: sin funciones ni sintaxis exclusivas de PHP 8.
- Smoke test CLI de autoload PSR-4, `ConfigService::validarCuit`, `PhoneNormalizer::normalize` y `Crypto::encrypt`/`decrypt`: **OK**.

### Pendiente al abrir `d:\workspace\sima-app` y en despliegue
1. **Iniciar MySQL** y verificar credenciales en `.env`.
2. **Ejecutar migración RBAC:**
   ```powershell
   php database/migrations/migrate.php
   ```
3. **Configurar secretos y almacenamiento en `.env`:**
   - Asegurar que `WHATSAPP_KEY_FILE` / `ARCA_KEY_FILE` (o `WHATSAPP_ENCRYPTION_KEY` / `ARCA_ENCRYPTION_KEY`) apunten a las mismas claves usadas por el SIMA actual para descifrar tokens y certificados existentes.
   - Confirmar `STORAGE_COMPROBANTES` y `LEGACY_STORAGE_COMPROBANTES` (en producción `C:/xampp/htdocs/sima/storage/comprobantes`) para descargar PDFs emitidos anteriormente.
4. **Pruebas funcionales en vivo:**
   - Login con usuario existente, alta/edición de roles y usuarios.
   - WhatsApp: prueba de conexión, envío de prueba, filtros/detalle de recordatorios, verificación de webhook.
   - ARCA: prueba WSAA/WSFE (`homologacion`), facturación de atención particular, PDF con QR, Nota de Crédito y exportación CSV.
5. **Corte en producción (Windows Server XAMPP):**
   - Copiar `sima-app` a `C:\xampp\htdocs\sima-app` (ajustando `APP_BASE_PATH=/sima-app/public` y `SESSION_COOKIE_PATH=/sima-app/` en `.env`).
   - Reemplazar las tareas del Programador de Tareas de Windows hacia `sima-app\cron\whatsapp_enviar_pendientes.php` y `sima-app\cron\arca_procesar_pendientes.php` (deshabilitando las de `sima\cron\`).
   - Actualizar la URL de Callback del webhook en Meta Developers hacia `https://<dominio>/sima-app/public/webhook/whatsapp`.
   - Ocultar los accesos de WhatsApp y ARCA del menú en `sima/core/modules/index/view/layout.php`.

---

## 7. Próximos Módulos Sugeridos para Migrar desde `sima`

1. **Pacientes y Consentimiento WhatsApp** (CRUD de `pacient` + normalización de teléfono + log `whatsapp_consentimientos_log`).
2. **Agenda y Turnos** (`reservation` + integración directa con `ReminderService::generateForTurno`).
3. **Caja, Cierres y Gastos** (`cierrecaja`, `gastos` + vínculo con facturación).
4. **Informes y Reportes** (PDF/Excel nativos en PHP 7.4–8.2).
