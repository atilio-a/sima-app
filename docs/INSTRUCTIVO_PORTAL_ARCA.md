# Instructivo en el Portal ARCA (ex AFIP) para habilitar `sima-app`

Este instructivo complementa la **Sección 3 (*Facturación Electrónica ARCA*)** de [GUIA_CONFIGURACION.md](GUIA_CONFIGURACION.md) y detalla paso a paso **qué servicios, certificados, relaciones y puntos de venta tenés que preparar dentro del portal de ARCA (ex AFIP)** para que `sima-app` pueda conectarse a **WSAA** y **WSFEv1**.

> **Requisito previo en `sima-app`:** antes de empezar en ARCA, completá el **Paso 1** y el inicio del **Paso 2** en `/arca/config` (*Emisor y Certificado* → **Guardar Emisor** → **1. Generar CSR y Clave Privada**) y copiá el bloque `-----BEGIN CERTIFICATE REQUEST----- ... -----END CERTIFICATE REQUEST-----` generado para el ambiente correspondiente.

---

## Requisitos en ARCA
- **CUIT y Clave Fiscal Nivel 3 o superior.**
- Si vas a operar en **Homologación (pruebas)**, el servicio **WSASS** exige ingresar con la Clave Fiscal de una **Persona Física** (el titular o un apoderado).
- Si vas a configurar **ambos ambientes**, tenés que generar **un CSR y certificado distinto para Homologación y otro para Producción** (los endpoints `wsaahomo` / `wswhomo` y `wsaa` / `servicios1` no comparten certificados).

---

## Parte A — Ambiente de Homologación (Pruebas sin validez fiscal)

### A.1. Adherir el servicio `WSASS`
1. Ingresá con tu CUIT y Clave Fiscal al portal de **ARCA**.
2. Abrí **Administrador de Relaciones de Clave Fiscal**.
3. Hacé clic en **Adherir Servicio**.
4. Navegá por: **ARCA** → **Servicios Interactivos** → **WSASS - Autogestión Certificados Homologación**.
5. Confirmá la adhesión, **cerrá sesión** y volvé a iniciar sesión para que `WSASS` aparezca en tu menú principal.

### A.2. Crear el Certificado de Homologación en `WSASS`
1. Ingresá al servicio **WSASS**.
2. Entrá a la pestaña **Nuevo Certificado**.
3. Completá:
   - **Nombre simbólico del DN:** un identificador descriptivo (ej. `sima_homo`).
   - **Solicitud de certificado (CSR):** pegá el CSR completo generado en `sima-app` (incluyendo las líneas `-----BEGIN...` y `-----END...`).
4. Hacé clic en **Crear DN y obtener certificado**.
5. Copiá el certificado devuelto (`-----BEGIN CERTIFICATE----- ... -----END CERTIFICATE-----`) y guardalo como archivo `sima_homo.crt` (codificación UTF-8 / texto plano).

### A.3. Autorizar el servicio `wsfe` en `WSASS`
> Sin este paso, WSAA devolverá error de computador no autorizado al probar la conexión.

1. Dentro de **WSASS**, entrá a la pestaña **Crear Autorización a Servicio**.
2. Seleccioná:
   - **Nombre simbólico del DN (Computador Fiscal):** el alias que creaste en A.2 (`sima_homo`).
   - **Servicio:** **`wsfe`** (Facturación Electrónica).
3. Confirmá la autorización.

---

## Parte B — Ambiente de Producción (Comprobantes fiscales reales)

### B.1. Habilitar `Administración de Certificados Digitales`
1. Ingresá al portal de **ARCA** con la Clave Fiscal del contribuyente emisor (Nivel 3+).
2. Si no ves el servicio **Administración de Certificados Digitales** en tu menú:
   - Entrá a **Administrador de Relaciones de Clave Fiscal** → **Adherir Servicio**.
   - Seleccioná **ARCA** → **Servicios Interactivos** → **Administración de Certificados Digitales** y confirmá.
   - Cerrá sesión y volvé a entrar.

### B.2. Subir el CSR y descargar el certificado `.crt`
1. Ingresá a **Administración de Certificados Digitales**.
2. Seleccioná el **Contribuyente** (CUIT emisor).
3. Hacé clic en **Agregar Alias**.
4. Completá:
   - **Alias:** un nombre identificador (ej. `SIMA_PROD`).
   - **Archivo CSR:** guardá el texto CSR generado en `sima-app` en un archivo `sima_prod.csr` y subilo.
5. Hacé clic en **Agregar Alias**.
6. En la lista de certificados del contribuyente, ubicá el alias creado, hacé clic en **Ver** y luego en **Descargar** para obtener el archivo **`SIMA_PROD.crt`**.

### B.3. Vincular el Certificado al Web Service `wsfe` (Administrador de Relaciones)
> Este paso autoriza al certificado descargado a emitir facturas electrónicas en nombre del contribuyente.

1. Volvé al menú principal de ARCA y entrá a **Administrador de Relaciones de Clave Fiscal**.
2. Hacé clic en **Nueva Relación**.
3. En **Servicio**, hacé clic en **Buscar**:
   - Seleccioná **ARCA** → **WebServices** → **Facturación Electrónica** (`wsfe`).
4. En **Representante**, hacé clic en **Buscar**:
   - Seleccioná el **Computador Fiscal / Alias** que creaste en B.2 (`SIMA_PROD`).
5. Verificá los datos y hacé clic en **Confirmar**.

### B.4. Dar de alta un Punto de Venta exclusivo para Web Services
> **Importante:** No se puede reutilizar un punto de venta creado para *"Comprobantes en Línea"* (facturación manual web). Debe ser un número nuevo habilitado para Web Services (`RECE` / `WSFE`).

1. En el menú principal de ARCA, ingresá a **Administración de Puntos de Venta y Domicilios** *(si no lo ves, adherilo desde Administrador de Relaciones → ARCA → Servicios Interactivos)*.
2. Seleccioná el **Contribuyente** → **A/B/M de Puntos de Venta**.
3. Hacé clic en **Nuevo** (o **Agregar**).
4. Completá:
   - **Número:** un número de punto de venta libre (ej. `0002`, `0003`, etc.).
   - **Nombre de fantasía / Domicilio:** seleccioná el domicilio fiscal habilitado.
   - **Sistema:** elegí la opción de **Web Services** acorde a tu condición frente al IVA:
     - **Responsable Inscripto:** *RECE para aplicativo y web services* / *Factura Electrónica - Web Services* (Mercado Interno).
     - **Monotributista:** opción habilitada para *Web Services* / *RECE* en tu categoría.
5. Confirmá el alta.

---

## Parte C — Verificación final en `sima-app` (`/arca/config`)

Una vez completado **A** (Homologación) o **B** (Producción) en el portal de ARCA, volvé a `sima-app` en el mismo ambiente seleccionado:

1. **Emisor y Certificado → 2. Subir Certificado (.crt / PEM):** subí el archivo `.crt` descargado y presioná **Validar y Guardar Certificado**. Debe mostrar en verde el **Titular** y la fecha **Vence el**.
2. **Puntos de Venta:** presioná **Sincronizar Puntos de Venta desde ARCA**. Debe aparecer el punto de venta dado de alta con estado **Habilitado**.
3. **Parámetros y SMTP:** presioná **Sincronizar Parámetros ARCA** para traer las tablas oficiales (`cbte`, `doc`, `alicuota_iva`, `concepto`, `cond_iva_receptor`).
4. **Diagnóstico:** presioná **Probar Conexión WSAA / WSFE**. Debe responder **OK** con `App: OK, DB: OK, Auth: OK` y la fecha de vencimiento del Ticket de Acceso (`TA vto`).

---

## Solución rápida de errores comunes desde ARCA

| Mensaje o síntoma | Causa probable en ARCA / `sima-app` | Cómo resolverlo |
|---|---|---|
| *El certificado no corresponde a la clave privada* | Se volvió a pulsar **Generar CSR** después de tramitar el `.crt`, o se subió un `.crt` de otro ambiente | Generá un CSR nuevo o subí el `.crt` emitido exactamente para el último CSR generado |
| *Computador no autorizado / servicio no delegado* en WSAA | Falta autorizar `wsfe` para ese alias | Completá el paso **A.3** (en Homologación) o **B.3** (*Nueva Relación* en Producción) |
| Al sincronizar Puntos de Venta no aparece ninguno o sale bloqueado | No creaste el PV para Web Services o usaste el de *Comprobantes en Línea* | Creá un PV nuevo bajo sistema **Web Services / RECE** (paso **B.4**) y esperá unos minutos antes de re-sincronizar |
| Error SSL / cURL al conectar desde Windows Server 2012 | `cacert.pem` desactualizado o extensión `soap`/`openssl` inactiva | Configurá `curl.cainfo` y `openssl.cafile` en `C:\xampp\php\php.ini` con `cacert.pem` actualizado y reiniciá Apache |
