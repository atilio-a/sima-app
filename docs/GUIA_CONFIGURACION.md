# Guía Paso a Paso: Configuración de ARCA y WhatsApp en `sima-app`

Esta guía detalla el orden de configuración, los requisitos previos y los **niveles de acceso (RBAC)** necesarios para configurar y operar los módulos de **Facturación Electrónica ARCA** y **WhatsApp Cloud API** en `sima-app`.

---

## 1. Niveles de Acceso, Roles y Permisos (RBAC)

`sima-app` utiliza control de acceso basado en roles (`sys_roles`, `sys_permissions`, `sys_role_permissions`, `sys_user_roles`), manteniendo compatibilidad inicial con el campo `user.is_admin` del SIMA legado.

> [!IMPORTANT]
> **Quién puede configurar cada módulo:**  
> Los operadores diarios (`facturacion` y `whatsapp_op`) **no** tienen acceso a las pantallas de configuración por defecto. Para acceder a `/arca/config` o `/whatsapp/config` el usuario debe tener un rol con el permiso `arca.config` o `whatsapp.config` respectivamente (por defecto, solo el rol **`admin`**).

### 1.1. Roles del sistema y equivalencia inicial

| Rol (`slug`) | Origen legado (`user.is_admin`) | Permisos asignados por defecto | ¿Puede configurar? |
|---|---|---|---|
| `admin` (**Administrador**) | `10` | Todos los permisos del sistema (`general`, `seguridad`, `whatsapp`, `arca`) | **Sí** (ARCA y WhatsApp) |
| `facturacion` (**Facturación ARCA**) | `3` | `dashboard.view`, `arca.view`, `arca.emit`, `arca.void`, `arca.send` | **No** (solo opera facturación) |
| `whatsapp_op` (**Operador WhatsApp**) | `1`, `2` | `dashboard.view`, `whatsapp.view`, `whatsapp.send` | **No** (solo opera recordatorios) |
| `auditor` (**Solo Consulta**) | `0`, `4` | `dashboard.view`, `whatsapp.view`, `arca.view` | **No** (solo lectura) |

> [!NOTE]
> Si un usuario legado con `is_admin = 10` aún no tiene filas asignadas en `sys_user_roles`, `Auth::can()` le otorga acceso completo como respaldo automático.

### 1.2. Permisos requeridos por funcionalidad

#### Módulo ARCA
| Permiso | Nivel | Qué habilita | Rutas protegidas |
|---|---|---|---|
| **`arca.config`** | **Configuración** | Ver y guardar emisor, generar CSR, subir `.crt`, sincronizar puntos de venta/parámetros, configurar categorías, SMTP y diagnóstico | `/arca/config`, `/arca/config/*` |
| `arca.view` | Lectura / Consulta | Ver atenciones facturables y listado/detalle de comprobantes | `/arca/atenciones`, `/arca/atenciones/datos`, `/arca/comprobantes`, `/arca/comprobantes/detalle` |
| `arca.emit` | Operación | Emitir facturas electrónicas ante ARCA | `/arca/emitir` |
| `arca.void` | Operación crítica | Anular comprobantes mediante Nota de Crédito | `/arca/anular` |
| `arca.send` | Operación | Descargar PDF, exportar CSV y reenviar por Email/WhatsApp | `/arca/pdf`, `/arca/exportar-csv`, `/arca/reenviar` |

#### Módulo WhatsApp
| Permiso | Nivel | Qué habilita | Rutas protegidas |
|---|---|---|---|
| **`whatsapp.config`** | **Configuración** | Ver y guardar credenciales Meta, token, app secret, webhook verify token, plantillas, franjas horarias y pruebas de conexión/envío | `/whatsapp/config`, `/whatsapp/test-connection`, `/whatsapp/test-send` |
| `whatsapp.view` | Lectura / Consulta | Ver cola de recordatorios, estado, trazabilidad y detalle | `/whatsapp/recordatorios`, `/whatsapp/detalle` |
| `whatsapp.send` | Operación | Enviar recordatorios manuales (individual o lote) y regenerar cola | `/whatsapp/enviar`, `/whatsapp/enviar-lote`, `/whatsapp/generar` |
| *(Público sin auth ni CSRF)* | Integración externa | Endpoint consumido por los servidores de Meta | `GET/POST /webhook/whatsapp` |

### 1.3. Cómo otorgar permisos de configuración a un usuario

Si necesitás que un usuario que no es `admin` pueda configurar ARCA o WhatsApp (sin darle acceso total de administrador):

1. Iniciá sesión con un usuario **`admin`** (que posea `roles.manage` y `users.manage`).
2. Andá a **Seguridad → Roles** (`/roles/nuevo` o `/roles/editar`) y creá o editá un rol asignándole el permiso `arca.config` y/o `whatsapp.config` según corresponda.
3. Andá a **Seguridad → Usuarios** (`/usuarios/editar`) y asignale ese rol al usuario.

---

## 2. Prerrequisitos Técnicos y Cifrado (`.env`)

Antes de configurar desde la interfaz web, verificá el archivo `.env` en la raíz del proyecto:

1. **Extensiones PHP habilitadas** (en `php.ini` tanto para Apache/web como para CLI/cron):
   - `openssl`, `soap`, `curl`, `pdo_mysql`, `mbstring`.
2. **Llaves de cifrado AES-256-GCM** (`App\Core\Crypto`):
   - `ARCA_ENCRYPTION_KEY` o `ARCA_KEY_FILE` (ej. `D:/workspace/sima/config/arca_secret.key`).
   - `WHATSAPP_ENCRYPTION_KEY` o `WHATSAPP_KEY_FILE` (ej. `D:/workspace/sima/config/whatsapp_secret.key`).
   - > [!WARNING]
     > Si compartís base de datos con el SIMA legado y ya existen tokens, claves privadas o contraseñas SMTP guardadas, `ARCA_KEY_FILE` y `WHATSAPP_KEY_FILE` **deben apuntar a las mismas claves** del SIMA legado; de lo contrario no se podrán descifrar y habrá que volver a cargarlos. Si no existe ningún archivo ni variable, `Crypto::getKey()` generará automáticamente uno nuevo en `config/<modulo>_secret.key`.
3. **Almacenamiento de PDFs** (solo ARCA):
   - `STORAGE_COMPROBANTES`: carpeta con permisos de escritura para guardar los PDFs nuevos.
   - `LEGACY_STORAGE_COMPROBANTES`: carpeta de comprobantes del SIMA legado (para poder descargar PDFs históricos).

---

## 3. Configuración Paso a Paso: Facturación Electrónica ARCA

> **Requisito de acceso:** usuario autenticado con permiso **`arca.config`**.  
> **Ruta en el menú:** **Facturación ARCA → Configuración ARCA** (`/arca/config`).

Se recomienda comenzar siempre en ambiente **`homologacion`** (pruebas sin validez fiscal) y luego repetir los pasos de certificado y puntos de venta en **`produccion`**.

### Paso 1: Cargar los Datos del Emisor Fiscal
1. Ingresá a la pestaña **Emisor y Certificado**.
2. Seleccioná el **Ambiente** (`Homologación` o `Producción`).
3. Completá los datos obligatorios y fiscales:
   - **CUIT** (`*`): 11 dígitos sin guiones (el sistema valida el dígito verificador).
   - **Razón Social** (`*`).
   - **Domicilio**.
   - **Condición IVA**: `Responsable Inscripto` o `Monotributo`.
   - **IIBB / Inicio Act.**: número de Ingresos Brutos y fecha de inicio de actividades.
4. Hacé clic en **Guardar Emisor**. La página recargará dejando el `emisor_id` asociado.

### Paso 2: Generar CSR y Cargar el Certificado Digital X.509
En la columna derecha de la misma pestaña **Emisor y Certificado**:

1. Hacé clic en **1. Generar CSR y Clave Privada**.
   - El sistema genera internamente una clave privada RSA de 2048 bits (`sha256`), la cifra con AES-256-GCM en `arca_certificados` y muestra el texto del **CSR** (`-----BEGIN CERTIFICATE REQUEST-----...`) en el cuadro de texto.
2. Copiá ese CSR y tramitá el certificado `.crt` en el portal de **ARCA (ex AFIP)**:
   - **En Homologación:** ingresá al servicio **WSASS** (Autogestión Certificados Homologación), creá un nuevo certificado pegando el CSR y descargá el `.crt`. Además, asociá el computador fiscal al servicio **`wsfe` (Factura Electrónica)**.
   - **En Producción:** ingresá con Clave Fiscal a **Administración de Certificados Digitales**, generá/subí el alias con el CSR, descargá el `.crt`, y luego en **Administrador de Relaciones de Clave Fiscal** adherí el servicio **`wsfe` (Facturación Electrónica)** asociándolo a ese computador fiscal.
3. Volvé a `sima-app` en **2. Subir Certificado (.crt / PEM)**, seleccioná el archivo `.crt` descargado y hacé clic en **Validar y Guardar Certificado**.
   - El sistema verifica que el `.crt` sea un PEM X.509 válido y corresponda a la clave privada almacenada, mostrando el **Titular** y la fecha **Vence el** en un recuadro verde.

### Paso 3: Sincronizar Puntos de Venta
1. Previamente, asegurate de tener dado de alta en el portal de ARCA (servicio *Administración de Puntos de Venta y Domicilios*) un punto de venta habilitado para **Web Services / Factura en Línea - RECE / WSFE**.
2. En `sima-app`, abrí la pestaña **Puntos de Venta**.
3. Hacé clic en **Sincronizar Puntos de Venta desde ARCA**.
4. Verificá que el punto de venta aparezca en la tabla con estado **Habilitado** (y no `Bloqueado`).

### Paso 4: Configurar Categorías Facturables
1. Abrí la pestaña **Categorías Facturables**.
2. Para cada categoría de estudio médico que quieras facturar desde `sima-app`:
   - Marcá el checkbox **Facturable**.
   - Seleccioná el **Emisor Asignado** (o dejá `-- Por defecto --`).
   - Escribí la **Descripción genérica en factura** que figurará en el ítem del comprobante.
   - Elegí la **Alícuota IVA** correspondiente (en Monotributo / Exento o según corresponda fiscalmente).
3. Hacé clic en **Guardar Categorías**.

### Paso 5: Parámetros Generales, SMTP y Plantilla WhatsApp
1. Abrí la pestaña **Parámetros y SMTP**.
2. Configurá:
   - **Ambiente Activo**: `Homologación` o `Producción`.
   - **Umbral Consumidor Final ($)**: importe máximo a partir del cual ARCA exige DNI obligatorio del paciente (valor por defecto: `344488`).
   - **SMTP Host / Puerto / Secure**: ej. `smtp.gmail.com`, `587`, `tls`.
   - **SMTP Usuario / Pass**: cuenta emisora y contraseña (o App Password si usás Gmail; dejá vacío si no querés sobreescribir una contraseña ya guardada).
   - **Remitente Email / Nombre**: dirección y nombre visible en los correos con el PDF adjunto.
   - **Plantilla WA Comprobante / Idioma**: nombre de plantilla aprobada en Meta (por defecto `comprobante_atencion` e idioma `es_AR`) para reenvíos por WhatsApp.
3. Hacé clic en **Guardar Parámetros**.
4. Luego hacé clic en **Sincronizar Parámetros ARCA** para descargar/actualizar desde WSFE las tablas oficiales (`cbte`, `doc`, `alicuota_iva`, `concepto`, `cond_iva_receptor`).

### Paso 6: Diagnóstico y Pruebas
1. Abrí la pestaña **Diagnóstico**.
2. Hacé clic en **Probar Conexión WSAA / WSFE**:
   - Debe devolver estado **OK**, los servidores (`App`, `DB`, `Auth`) y la fecha de vencimiento del Ticket de Acceso (`TA vto`).
3. Ingresá un correo en **Email de prueba** y hacé clic en **Probar SMTP** para confirmar el envío de correos.

### Paso 7: Tarea Programada (Cron) de ARCA
Configurá en el servidor (Programador de Tareas de Windows o cron) la ejecución periódica (ej. cada 5–10 minutos) de:
```powershell
php d:\workspace\sima-app\cron\arca_procesar_pendientes.php
```
*(Recupera comprobantes con timeout ante WSFE usando `FECompConsultar` y reintenta envíos pendientes de email/WhatsApp.)*

---

## 4. Configuración Paso a Paso: WhatsApp Cloud API (Meta)

> **Requisito de acceso:** usuario autenticado con permiso **`whatsapp.config`**.  
> **Ruta en el menú:** **WhatsApp → Configuración WhatsApp** (`/whatsapp/config`).

### Paso 1: Preparación en Meta for Developers / Business Manager
Antes de completar el formulario en `sima-app`, asegurate de tener en Meta:
1. Una App en [Meta for Developers](https://developers.facebook.com/) con el producto **WhatsApp** agregado.
2. Un **Usuario del Sistema** en Meta Business Suite con permisos sobre la app y el **WABA (WhatsApp Business Account)**, y un **Token de Acceso Permanente** generado con permisos `whatsapp_business_messaging` y `whatsapp_business_management`.
3. De la sección **WhatsApp → Configuración de la API**, anotar:
   - **Phone Number ID**
   - **WhatsApp Business Account ID (WABA ID)**
   - **Número de teléfono de salida**
4. De **Configuración de la app → Básica**, anotar el **App Secret** (se usa para verificar la firma `X-Hub-Signature-256` del webhook).
5. En **WhatsApp Manager → Plantillas de mensajes**, tener aprobadas las plantillas con idioma **`es_AR`** (o el configurado):
   - **`recordatorio_turno_24h`** (con 4 variables en el cuerpo: paciente, fecha, hora, centro).
   - **`recordatorio_turno_manana`** (con 4 variables en el cuerpo: paciente, fecha, hora, centro).
   - *(Opcional si usás ARCA + WhatsApp)*: **`comprobante_atencion`**.

### Paso 2: Cargar Identificación y Credenciales en `sima-app`
Ingresá a **WhatsApp → Configuración WhatsApp**:

1. **Identificación en Meta:**
   - **Número de Salida (Visible)**: ej. `+54 9 388 412-3456`.
   - **Phone Number ID (Meta)** (`*`): obligatorio para activar el servicio.
   - **WABA ID**: identificador de tu cuenta de WhatsApp Business.
   - **Versión Graph API**: por defecto `v21.0`.
2. **Credenciales (Cifradas AES-256-GCM):**
   - **Token de Acceso Permanente** (`*`): pegá el token permanente del Usuario del Sistema. *(Si ya hay uno guardado y no querés cambiarlo, dejá el valor enmascarado con `*`).*
   - **App Secret de Meta**: pegá el App Secret para validar las firmas entrantes del webhook. *(Si se deja vacío, el webhook acepta payloads sin validar firma HMAC — no recomendado en producción).*
   - **Webhook Verify Token**: escribí un token propio o hacé clic en el botón **Generar** para crear uno aleatorio de 32 caracteres.

### Paso 3: Configurar Plantillas, Horarios y Activar el Servicio
1. **Plantillas y Horarios:**
   - **Plantilla "24 hs antes"**: ej. `recordatorio_turno_24h`.
   - **Plantilla "Mañana del turno"**: ej. `recordatorio_turno_manana`.
   - **Idioma / Nombre Centro**: ej. `es_AR` y nombre visible de tu centro médico (ej. `SIMA`).
   - **Hora Mañana / Franja**: hora objetivo del recordatorio del día (ej. `07:30`) y franja permitida de envío automático (`09:00` a `20:00`).
   - **Zona Horaria / Reintentos**: zona horaria (ej. `America/Argentina/Jujuy`) y cantidad máxima de reintentos (1 a 10, por defecto `3`).
2. **Estado del Servicio:**
   - Marcá **ACTIVO (Envíos habilitados)** solo cuando tengas listos el `Phone Number ID` y el `Token de Acceso`.
3. Hacé clic en **Guardar Configuración**.

### Paso 4: Vincular el Webhook en Meta
En el panel derecho **Webhook de Meta** de `/whatsapp/config`:
1. Copiá el valor del campo **Callback URL** (por ejemplo: `https://tu-dominio.com/sima-app/public/webhook/whatsapp`).
   - > [!IMPORTANT]
     > En producción debe ser una URL **HTTPS** accesible públicamente desde internet. Este endpoint (`/webhook/whatsapp`) está exento de login y CSRF para que Meta pueda llamarlo.
   - > [!WARNING]
     > El **App Secret** es obligatorio: sin él, el webhook responde `403` y no procesa eventos, porque no hay forma de verificar la firma `X-Hub-Signature-256` de Meta (cualquiera podría dar de baja pacientes o falsificar estados).
2. En **Meta for Developers → WhatsApp → Configuración → Webhook**:
   - Pegá la **Callback URL**.
   - Pegá el mismo **Webhook Verify Token** que guardaste en el Paso 2.
   - Hacé clic en **Verificar y guardar** (ejecuta un `GET` contra `webhookVerify`).
   - Suscribí el campo **`messages`** (habilita recepción de estados `sent`/`delivered`/`read`/`failed` y detección automática de mensajes entrantes `BAJA` o `STOP` para opt-out del paciente).
3. Luego de recibir eventos, podés verificar en el panel derecho de `sima-app` que **Último webhook** tenga fecha reciente y **Última firma** figure como **`Válida`**.

### Paso 5: Diagnóstico y Envío de Prueba
1. En el panel derecho **Diagnóstico de Conexión**, hacé clic en **Probar Conexión**:
   - Debe mostrar **`Conectado:`** junto al número y nombre verificado en Meta. Si el `Número de Salida` difiere del registrado en Meta, mostrará una advertencia.
2. En **Enviar Mensaje de Prueba**:
   - Ingresá un teléfono argentino (ej. `388 4123456` — `PhoneNormalizer` lo normaliza a formato E.164).
   - Elegí una plantilla (`24 hs` o `Mañana`).
   - Hacé clic en **Enviar Prueba** y confirmá la recepción en el teléfono destino.

### Paso 6: Tarea Programada (Cron) de WhatsApp
Configurá en el servidor la ejecución periódica (ej. cada 5 minutos) de:
```powershell
php d:\workspace\sima-app\cron\whatsapp_enviar_pendientes.php
```
*(Procesa la cola de recordatorios pendientes respetando la franja horaria y el máximo de reintentos configurados.)*

*(Además, purga del log de webhooks los registros con más de `WHATSAPP_WEBHOOK_LOG_DIAS` días, por defecto 30, porque contienen teléfonos y textos de pacientes. Si el turno se reprogramó en el SIMA después de enviar el recordatorio, el cron lo detecta y reenvía el aviso con la nueva fecha.)*

---

## 5. Instalación, Migraciones y Publicación

### 5.1. Dependencias y autoload
```powershell
composer dump-autoload
```
*(No hay dependencias externas: solo genera `vendor/autoload.php`. El ejecutor de migraciones funciona aunque falte.)*

### 5.2. Migraciones de base de datos
Las migraciones se aplican con un único ejecutor que registra cada una en la tabla `schema_migrations` y **nunca vuelve a ejecutar** una ya aplicada:
```powershell
php database/migrations/migrate.php --status   # ver qué falta, sin cambiar nada
php database/migrations/migrate.php            # aplicar las pendientes
```
- En una base existente (donde el SIMA legado o los scripts anteriores ya crearon las tablas), la primera ejecución detecta las migraciones 001-004 por sus tablas y las registra **sin re-ejecutarlas**.
- `005` convierte las tablas `whatsapp_*` a `utf8mb4` y agrega un índice para la purga del log de webhooks.
- `run_migrations_001_to_003.php` y `run_migration_004.php` quedan como alias obsoletos de `migrate.php`.

### 5.3. Publicar con un VirtualHost apuntando a `public/` (recomendado)
Hoy la aplicación se sirve desde `htdocs/sima-app` y depende de `.htaccess` para ocultar `.env`, `app/`, `database/`, etc. Es más seguro que Apache solo pueda servir `public/`:

1. En `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:
   ```apache
   <VirtualHost *:80>
       ServerName sima-app.local
       DocumentRoot "C:/xampp/htdocs/sima-app/public"
       <Directory "C:/xampp/htdocs/sima-app/public">
           AllowOverride All
           Require all granted
       </Directory>
       ErrorLog "logs/sima-app-error.log"
       CustomLog "logs/sima-app-access.log" common
   </VirtualHost>
   ```
   *(En producción, usar `*:443` con el certificado TLS del dominio; el webhook de Meta exige HTTPS.)*
2. Verificar que `httpd.conf` incluya `Include conf/extra/httpd-vhosts.conf` y que `mod_rewrite` esté habilitado.
3. En los equipos de la red, apuntar `sima-app.local` al servidor (DNS interno o archivo `hosts`).
4. Ajustar `.env` para servir desde la raíz del dominio:
   ```ini
   APP_BASE_PATH=
   SESSION_COOKIE_PATH=/
   ```
5. Actualizar la **Callback URL** del webhook en Meta (ej. `https://sima-app.tu-dominio/webhook/whatsapp`) y reiniciar Apache.

### 5.4. Variables de `.env` agregadas
| Variable | Default | Uso |
|---|---|---|
| `SESSION_IDLE_TIMEOUT` | `3600` | Cierre de sesión por inactividad, en segundos (`0` lo desactiva). |
| `WHATSAPP_WEBHOOK_LOG_DIAS` | `30` | Días de retención del log de webhooks. |
| `ARCA_SSL_VERIFY` | `true` | Verificación TLS con ARCA. Poner `false` solo como último recurso temporal. |
| `ARCA_CA_FILE` | *(vacío)* | Bundle de CA alternativo; si está vacío se usa `curl.cainfo` de `php.ini`. |

