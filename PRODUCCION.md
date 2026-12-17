# Preparación para producción — POS + Facturación SRI

Revisión del 2026-12-14 (rama `prueba/retomar-2026-12-14`). Cada punto indica si quedó **resuelto** en la rama o sigue **pendiente**, con la evidencia y el arreglo mínimo propuesto.

> **Instalación para clientes:** con Docker, ver `INSTALACION.md`. Cubre los puntos 2 (API solo interna), 17 (reintentos), 22 (Apache en vez de `php -S`) y 25 (requisitos). Con ese método `deploy/pos.sh` aplica las migraciones; los pasos manuales de este documento valen para instalaciones sin Docker.

## Resuelto en esta rama

| Commit | Qué |
|---|---|
| `3632a8c` | Admins con contraseña vacía entraban con cualquier clave |
| `474043e` | Subida/borrado de archivos sin sesión (escribía en disco antes de validar) |
| `38aaa77` | Un `.p12` con el mismo nombre sobrescribía la firma; permisos 0777/0644 → 0700/0600 |
| `de7b034` | `app_key` de ejemplo o corto aceptado para cifrar la clave del `.p12` |
| `cda997b` | Cobrar dos veces la misma orden emitía una segunda factura |
| `f9f7f2c` | Factura fallida dejaba líneas bloqueadas como Completada |
| `ab0ace3` | Facturas a clientes con nombre rechazadas por el SRI (error 69) |
| `8268771` | Fecha de autorización guardada en UTC / hora de actualización |
| `ce7fef7` `8aa3557` `b2f891d` `0e72c6b` | PDF de la orden: P.Unit, warnings con ruta del servidor, dirección, encabezado |
| ramas `feature/p0-produccion` | **Notas de crédito electrónicas (codDoc 04)** implementadas: total y parcial sobre facturas AUTORIZADAS, solo superadmin/admin. Devuelven stock, registran el reembolso en efectivo como egreso (`bills`) de la caja abierta del día, usan el mismo pipeline SRI/cola de reintentos (`--nc=ID`) y generan su RIDE. Migraciones, en orden (idempotentes, respaldo antes con `~/docker-templates/mysql-shared/backup.sh`): `migrations/2026-12-15-credit-notes.sql`, `migrations/2026-12-16-credit-note-effects.sql` (sin ella no se guarda el pendiente de efectos y la recuperación no funciona) y `migrations/2026-12-17-document-recipient.sql` (correo del comprador guardado con cada comprobante). Decisión: stock y caja se mueven al **crear** la nota y se revierten solos si el SRI la rechaza definitivamente (NO AUTORIZADO / DEVUELTA por contenido); solo las facturas pagadas en efectivo generan egreso de caja. Pendiente: notas de débito, anulación por plazo y el XSD oficial `notaCredito` no está en el repo (estructura según la ficha técnica; el SRI de pruebas la autorizó) |
| datos (no versionado) | Las 3 firmas `.p12` estaban en `cms/certificados/` (docroot) y se descargaban por HTTP. Movidas a `certificados/` con 0600 y rutas actualizadas en `informations` y `files` |

## BLOCKER — corregir antes de producción

1. ✅ **Resuelto (563a393).** **Endpoints AJAX sin autenticación.** Ningún `cms/ajax/*.php` (salvo `files.ajax.php`, ya corregido) verifica sesión. `CurlController` agrega la API key del servidor, así que un visitante anónimo puede leer y modificar datos a través del CMS (`pos.ajax.php`, `dynamic-tables.ajax.php`, `modules.ajax.php`, `pages.ajax.php`, `stock.ajax.php`).
   *Arreglo:* guard de sesión común al inicio de cada archivo y usar el `token_admin` de la sesión en vez de `$_POST["token"]`.
2. ✅ **Resuelto en el CMS (c44b7f2); pendiente en la API** (lista de tablas por rol, y que la API escuche solo en 127.0.0.1). **Permisos por rol solo en la interfaz.** `rol_admin` / `permissions_admin` se leen únicamente en vistas (`template.php`, `sidebar.php`). Un editor puede llamar cualquier endpoint, y cualquier token válido escribe en cualquier tabla de la API.
   *Arreglo:* validar rol/permiso por acción en AJAX y lista de tablas permitidas por rol en la API (`admins`, `informations`, `modules`, `pages`, `folders` solo superadmin/admin).
3. ✅ **Resuelto (ca1a398).** **Inyección SQL en `api/models/get.model.php`** — verificado: `search=zzz' OR 1=1 -- ` devuelve todas las filas. También `orderBy/orderMode`, `startAt/endAt`, `between`, `in`.
   *Arreglo:* parámetros enlazados (`LIKE CONCAT('%',:s,'%')`), lista blanca de columnas para `orderBy`, `ASC|DESC` para `orderMode`, `(int)` para límites.
4. ✅ **Resuelto (cc1214c).** **Archivos subidos servidos sin control de contenido.** Solo se valida la extensión; se permite `svg` (XSS almacenado) en `cms/views/assets/files/`.
   *Arreglo:* quitar `svg`, validar MIME real con `finfo`, cabecera `X-Content-Type-Options: nosniff`, sin ejecución de scripts en esa carpeta.
5. ✅ **Resuelto (a3d6c70):** tokens impredecibles (clave aleatoria por token). La API sigue validando por búsqueda exacta del token en BD. **Secreto JWT en el código** (`api/controllers/post.controller.php`) y la API no verifica la firma del JWT (solo busca el token en BD).
   *Arreglo:* `random_bytes(32)` como token o secreto desde `.env`; rotar antes de salir.
6. ✅ **Resuelto (469edce)**, con migración transparente al iniciar sesión. **Hash de contraseñas con sal fija y costo 7** (`crypt(..., '$2a$07$azybx...')` en API y CMS).
   *Arreglo:* `password_hash`/`password_verify` con migración transparente al iniciar sesión.
7. ✅ **Mitigado (46414f6, enfoque mínimo):** el secuencial reservado se guarda en la orden y se reutiliza en reintentos seguros; las ventas se completan solo tras firmar. Requiere aplicar `migrations/2026-12-14-orders-secuencial.sql`. Sigue sin transacción real. **Venta sin transacción.** Ventas, orden y factura se actualizan en llamadas HTTP separadas; el secuencial se consume aunque la factura falle (huecos en la numeración SRI).
   *Arreglo:* endpoint único en la API con transacción PDO; reutilizar el secuencial de la orden en reintentos.
8. ✅ **Resuelto (e6f6b4a):** `router.php` para `php -S` y reglas en `.htaccess`. **Datos y logs dentro del docroot.** `cms/xml/` (XML firmados/autorizados, RIDE PDF de clientes), `cms/xml/logs/`, `cms/php_error_log`, `cms/firmado_log.txt` se sirven por HTTP; `cms/ajax/php_error_log` está versionado.
   *Arreglo:* denegar esas rutas en el servidor web o moverlas fuera de `cms/`; `git rm --cached` del log.

## HIGH

> Pendientes detectados al corregir B1/B2: `idOffice`/vendedor llegan desde la petición (un editor puede operar otra sucursal), los formularios de página (`cms/controllers/*`) no validan rol, y no se verifica que la orden/venta pertenezca al usuario.


9. ✅ **Resuelto (2026-12-15).** **Cookie de sesión sin `HttpOnly`/`Secure`/`SameSite`** y sin `session_regenerate_id` al iniciar sesión. Toda sesión del CMS arranca por `SessionConfig::start()` (`cms/controllers/session.controller.php`; `template.php`, `AjaxGuard::enforce` y la descarga de PDF): `HttpOnly`, `SameSite=Lax` y `Secure` cuando la petición llega por HTTPS. Detrás de un proxy que termina TLS, `Secure` solo se activa con `POS_TRUST_PROXY_HTTPS=1` en `.env` (honra `X-Forwarded-Proto`; sin esa variable la cabecera se ignora porque el cliente la puede falsificar). El login y el código de seguridad llaman `SessionConfig::regenerate()` (`session_regenerate_id(true)`). Un test falla si algún archivo de `cms/` vuelve a llamar `session_start()` directo.
10. ✅ **Resuelto (2026-12-15).** **XSS almacenado en el gestor de archivos y otras vistas dinámicas.** `cms/controllers/escape.helper.php` suma `pos_url` (solo http/https o relativo; rechaza `javascript:`/`data:` incluso ofuscados), `pos_json_attr` (JSON en atributos), `pos_json_script` (JSON en `<script>`) y `pos_css_value` (colores). Se aplican en `files.ajax.php`, las miniaturas de `TemplateController`, los módulos del gestor de archivos, `tables.php` y `dynamic-tables.ajax.php`, los formularios `manage/blocks/forms/*`, `pos.ajax.php`, `dynamic-forms.ajax.php`, la barra lateral/nav/perfil, `report_facturas.php` y las gráficas (se corrigió además `nav.php`, que imprimía `$_GET["offices"]` sin escapar). Se escapa **después** de `urldecode` (los valores se guardan codificados con `encodeURIComponent`), así no hay doble codificación: en `value=`/`<textarea>` el navegador devuelve el texto original. **Se deja sin escapar a propósito** (HTML de configuración editable solo por admin): `symbol_admin` y `font_admin` (iconos/`<link>` de fuente en `template.php`, `sidebar.php`, `login.php`), y el HTML ya escapado en origen (`CashRefund::reportHtml`, `InvoiceAlert`, `CreditNoteUi`). Pendiente: el JS de `assets/js/*` que arma HTML con respuestas JSON no se auditó en esta tanda.
11. ✅ **Resuelto en el código (2026-12-15); pendiente exponer la API solo en `127.0.0.1`.** **La API devolvía columnas sensibles.** `api/models/sensitivecolumns.php` lista los secretos (`admins`: `password_admin`, `token_admin`, `token_exp_admin`, `scode_admin`, `chatgpt_admin`; `informations`: `password_certification_information`; `folders`: `keys_folder`). `GetModel` los quita del conjunto de columnas contra el que valida cada petición: `select=*`/`tabla.*` se expande a las columnas visibles y un `select`, `linkTo`, `filterTo`, `orderBy` o `search` sobre un secreto se rechaza (404), así que tampoco sirven de oráculo (`equalTo=<token>`). Aplica a todas las variantes (simple, `relations`, `search`, rango). Los usos internos de la API piden acceso explícito con `GetModel::trusted()` (validación de token, login/registro). Las respuestas de login/registro ya no incluyen `scode_admin` ni `chatgpt_admin` (el `token_admin` de sesión sí, es lo que necesita el CMS). **Consumidores del CMS ajustados:** la clave cifrada del `.p12` para firmar y la clave de ChatGPT usan rutas estrechas (`informations?secret=certificate&ruc=…&office=…&token=…`, `admins?secret=chatgpt&token=…`); ambas exigen el token vigente de un usuario, no solo la clave compartida de la API, y la del certificado devuelve archivo y clave de la sucursal que emite el documento, solo si es la del usuario (los generales, sucursal 0, para cualquiera). **Desplegar `api/` y `cms/` juntos**: un CMS nuevo con la API anterior no puede usar la clave de ChatGPT. Antes de desplegar, comprobar que **cada sucursal que factura** tenga su propio `.p12` y su clave en `informations`: ya no se usa el de otra sucursal con el mismo RUC; «Actualizar perfil» ya no lee el hash (si la clave queda vacía no se envía); los formularios dinámicos no muestran ni escriben `token_admin`/`token_exp_admin`/`scode_admin`/`chatgpt_admin` (`SecretColumns`, la lista se compara con la de la API en un test). **El ingreso con código de seguridad (`scode_admin`) queda inactivo:** consultaba por GET el código; su envío ya estaba comentado en `admins.controller.php`, por lo que no hay un flujo vivo que romper. Decisión de producto pendiente: si se quiere reactivarlo, hace falta una ruta POST propia que valide y consuma el código.
12. **URLs fijas:** `127.0.0.1:8001` y `http://localhost/pos/printer/` en `curl.controller.php`; pasarlas a `.env`. Además `ticketPrint()` (sin llamadas, código muerto) apunta a un túnel ngrok de desarrollo: eliminarla.
13. ✅ **Resuelto (2026-12-15).** **Parámetros sin `urlencode`/`(int)` al armar URLs de la API** (`idOrderPay`, `folder`, `idFolder`, `sortBy`, búsqueda, rangos de fecha, sucursal, tablas/columnas que llegan en el JSON del módulo). `cms/controllers/apiurl.helper.php` (`ApiUrl::int/value/csv/intCsv/name/sort`) se usa en `files.ajax.php`, `pos.ajax.php`, `dynamic-tables.ajax.php`, `stock.ajax.php`, `pages.ajax.php`, `modules.ajax.php`, `dynamic-forms.ajax.php`, los controladores de admins/páginas/módulos/dinámico/órdenes y las vistas dinámicas; un valor como `1&token=x` ya no agrega parámetros. Las listas separadas por comas (sucursales, filtros múltiples) se codifican elemento a elemento y siguen funcionando; un valor con coma literal nunca pudo expresarse (la API separa por `,` tras decodificar). `sortBy` se valida como `columna-ASC|DESC`. Los ids que ya estaban validados como enteros (facturas, notas de crédito, claves de acceso de 49 dígitos) no se tocaron. Además `email_admin` y `name_file` se codifican en el cuerpo del PUT (antes `email_admin=a@b&rol_admin=superadmin` escalaba el rol). **Pendiente:** el resto de los cuerpos PUT/POST armados a mano en `pages.controller.php`, `modules.controller.php` y la rama superadmin de «Actualizar perfil» siguen sin codificar; no se tocaron porque codificarlos cambia el formato guardado (ver punto 21).
14. ✅ **Resuelto (2026-12-16).** **CSRF solo en login y cobro.** `template.php` llama a `CsrfController::guardPageRequest()` antes de cualquier controlador: un POST sin el token de la sesión responde 403 y pierde sus datos. Los AJAX lo exigen en `AjaxGuard::enforce()` (cabecera `X-CSRF-Token`). Todo `<form method="POST">` nuevo debe incluir `CsrfController::field()`; `tests/Unit/CsrfFormsTest.php` falla si falta.
15. ✅ **Resuelto (2026-12-16).** **Clave del `.p12` visible en `ps`:** la firma se hace en PHP, sin `java` ni `keytool`; si hace falta el programa `openssl`, recibe la clave por un canal interno.

## MEDIUM

16. ✅ **Resuelto (2026-12-15), con decisión explícita sobre MySQL.** **Zona horaria:** `api/index.php` carga `api/config/timezone.php` (`America/Guayaquil`) antes que nada; antes la API usaba UTC por defecto. **La sesión de MySQL se deja en `SYSTEM` (UTC en el contenedor) a propósito:** las columnas `TIMESTAMP` (`date_updated_*`, `date_order`, `queued_at_*`…) y los `DEFAULT CURRENT_TIMESTAMP` se guardan en UTC y `InvoiceRetry` las interpreta como UTC (`strtotime($v." UTC")`); cambiar la zona de sesión desplazaría esos valores 5 h y rompería los reintentos y el backoff. Excepción: `authorization_date_invoice` guarda la hora de Ecuador que devuelve el SRI, tal como se imprime. **Requisito:** si el servidor MySQL no corre en UTC (instalación nativa en lugar del contenedor), fijar `default-time-zone='+00:00'`. Las fechas de negocio (`date_created_*`, tipo `DATE`) las escribe el CMS con `date()`: `template.php`, `pos.ajax.php`, `creditnotes.ajax.php` y `procesar_factura.php` ya fijan `America/Guayaquil`. **Pendiente (CMS, no API):** `files.ajax.php` y los controladores de módulos/páginas que escriben `date("Y-m-d")` sin fijarla usan la zona por defecto de PHP; fijar `date.timezone=America/Guayaquil` en `php.ini` del servidor lo cubre. Los PDF de la orden imprimen `date_created_order` (la fecha del XML firmado), no `date_order`, que está en UTC y cambia con cada actualización.
17. **Worker sin reintentos ni alertas — RESUELTO (2026-12-15):** `cms/workers/reprocesar_facturas.php` reintenta las facturas `PENDIENTE`, `ERROR`, `RECIBIDA`, `EN PROCESO` y las `DEVUELTA` sin respuesta del SRI / con clave ya registrada (códigos 43 y 70). Una `DEVUELTA` por contenido (firma, estructura, secuencial) y `NO AUTORIZADO` nunca se reintentan solas. Una sola instancia (`flock`), backoff 1, 2, 5, 10, 30 min y luego cada 60 min; deja de reintentar a las 24 h (`reintentos_factura` en `cms/config/facturacion.config.php`: `backoff_segundos`, `horas_max`, `alerta_minutos`). Si el SRI ya tiene la clave solo consulta la autorización; si no, reenvía recepción y autorización y completa igual que el worker (XML, RIDE, correo). Migración: `migrations/2026-12-15-invoices-retry.sql`. En el CMS, un banner avisa a superadmin/admin de las facturas sin autorizar tras 10 min y Facturación tiene la acción «Reenviar al SRI».

    **Identidad del scheduler:** el cron / LaunchAgent debe correr con el MISMO usuario del sistema que el servidor web (el que escribe `cms/xml/*`). `cms/xml/logs` y los `.lock` los crea el worker del web; si otro usuario intenta abrirlos, la redirección del log falla antes de que arranque PHP y el `flock` no puede abrir el archivo. El reprocesador lo distingue de «otro worker en ejecución»: sale con código 2 y un error explícito en el log (y `procesar_factura` registra «no se pudo abrir el archivo de bloqueo»). Preparar antes de activar el job: `chown -R <usuario-web> cms/xml/logs` y crear `reprocesar.log` con ese usuario (cron del usuario web: `crontab -u <usuario-web> -e`; LaunchAgent solo en la sesión de ese usuario). Un código de salida 2 significa pasada incompleta (falló una consulta a la API o no se pudo abrir el lock): revisar el log.

    Programarlo (cada 5 min; el SRI exige transmisión inmediata, no lo dejes más espaciado):

    ```cron
    */5 * * * * /opt/homebrew/opt/php@8.5/bin/php /ruta/pos/cms/workers/reprocesar_facturas.php >> /ruta/pos/cms/xml/logs/reprocesar.log 2>&1
    ```

    En macOS puede usarse un LaunchAgent (`~/Library/LaunchAgents/com.pos.reprocesar-facturas.plist`) con `ProgramArguments` = php + script, `StartInterval` = 300 y `StandardOutPath`/`StandardErrorPath` = `cms/xml/logs/reprocesar.log`. Prueba manual: `php cms/workers/reprocesar_facturas.php --dry-run`, o `--id=<id_invoice>` para forzar una factura.
18. **Errores que filtran detalles:** `Connection::connect` hace `die($e->getMessage())`; respuestas de la API se muestran en la UI.
19. **Logs sin rotación** (`cms/xml/logs/` crece sin límite). `mkdir(..., 0777)` en `xml/firmados` y `xml/logs`.
20. **Dependencias:** ✅ `firebase/php-jwt` 7 (con `api/composer.lock`), `dompdf` 3.1.6 y PHPMailer 7.5 (`cms/mail` y `cms/extensions`), sin avisos de seguridad; `tests/Unit/DependencyVersionsTest.php` falla si un lock vuelve a una versión vulnerable. **Pendiente:** revisar `isRemoteEnabled` de dompdf.

    `vendor/` no se versiona: tras cada `git pull` hay que instalar lo que fijan los `composer.lock` (usar `install`, no `update`). Composer borra cada librería antes de poner la nueva, así que **detener antes el CMS, la API y el cron de facturas**, y volver a levantarlos solo si el comando termina sin error. Desde la raíz del proyecto:

    ```bash
    (
      set -e
      for d in api cms/extensions cms/mail; do
        docker run --rm -u "$(id -u):$(id -g)" -v "$PWD/$d":/app composer:2 composer install --no-dev --no-interaction
      done
      echo "Dependencias instaladas"
    )
    ```

    Si no aparece `Dependencias instaladas`, algo falló: corregirlo y repetir antes de levantar el sistema. Si el error es `The .git directory is missing`, la copia instalada es antigua: borrar la carpeta `vendor/` de ese proyecto (se regenera sola) y repetir.

    Para revisar avisos nuevos en los tres proyectos (termina con error si alguno tiene):

    ```bash
    (
      fallo=0
      for d in api cms/extensions cms/mail; do
        docker run --rm -u "$(id -u):$(id -g)" -v "$PWD/$d":/app composer:2 composer audit --locked || fallo=1
      done
      exit $fallo
    )
    ```
21. **Edición dinámica guarda texto decodificado** mientras la creación lo guarda codificado (inconsistencia de datos).

## Funcionalidad pendiente: operación sin internet (offline)

> Mejoras de producto para competir: ver `COMPETENCIA.md`.

El POS debe poder vender aunque se caiga el internet. Hoy depende de la red en tres niveles:

1. **Servidor:** el CMS es una aplicación web. Si el servidor está en la nube, sin internet no hay POS. Si está en la red local del local, sigue funcionando.
2. **Recursos externos:** íconos (cdnjs), fuentes (Google Fonts), favicon (flaticon) y bootstrap desde jsdelivr en algunos formularios. Sin internet, la interfaz se ve rota aunque el servidor sea local. Arreglo: servirlos desde `views/assets/`.
3. **SRI y correo:** la recepción y la autorización del SRI, y el envío del RIDE por correo, necesitan internet.

Propuesta por etapas:

- **Etapa 1, offline con servidor local:**
  - Instalar el servidor (PHP + MySQL) en una PC del local y servir todos los assets localmente.
  - Al cobrar, firmar y guardar la factura como `PENDIENTE` aunque no haya red, y entregar el RIDE impreso.
  - Un proceso de reintento (ver punto 17: cron con `flock`) envía al SRI y manda los correos apenas vuelve la conexión, y alerta cualquier factura que siga sin transmitir.
  - **Ojo con la normativa:** según varias fuentes (no verificadas en el SRI), desde enero de 2026 los comprobantes deben transmitirse en el momento de la emisión (Resolución NAC-DGERCGC25-00000017); se eliminó el margen de 4 días hábiles. Vender sin conexión implica, entonces, transmitir apenas haya red y alertar los retrasos. Confirmar la regla vigente en sri.gob.ec antes de implementar.
- **Etapa 2, varios locales o servidor en la nube:**
  - El POS como PWA: service worker con caché del POS y de los productos, y cola local en IndexedDB para ventas.
  - Sincronización con el servidor al reconectar, con resolución de conflictos de stock.
  - Numeración de secuenciales por caja/punto de emisión para no chocar entre equipos.
  - Es un cambio de arquitectura grande: decidirlo antes de empezar.

### Etapa 1: estado (hecho)

- **Assets 100 % locales:** íconos Bootstrap Icons 1.10.3 (`views/assets/plugins/bootstrap-icon/fonts/`), favicon SVG propio y sin bootstrap 4 desde jsdelivr (los dropdowns de Summernote se enlazan al bootstrap 5 local). `tests/Unit/OfflineAssetsTest.php` falla si una vista referencia un `src`/`href`/`url()` externo.
  - Excepción conocida: la tipografía del dashboard (`admins.font_admin`) es un `<link>` de Google Fonts guardado en la BD y configurado por el usuario. Sin internet la página cae a `sans-serif`; para evitar la espera, elegir una fuente local o vaciar el campo.
  - Las imágenes de módulos guardadas en la BD con URL absoluta (`http://cms.pos.com:8000/...`) dependen de que ese host resuelva en la red local.
- **Aviso de conexión:** `cms/ajax/connectivity.ajax.php` (GET, cualquier usuario con sesión) **solo lee** el resultado cacheado (`cms/xml/logs/sri_connectivity.json`, directorio propio de la instalación y bloqueado por HTTP, válido 60 s y por host de recepción); nunca sondea la red en la petición del cajero, porque la resolución DNS no está acotada por el timeout y bloquearía el servidor de un solo worker. Si el resultado está vencido o no existe, lanza **un** sondeo en segundo plano (`cms/workers/sri_connectivity_probe.php`, solo CLI, connect TCP de 2 s, un único proceso a la vez con `flock`) y responde con el último estado conocido (`stale: true`; sin dato o sin endpoint configurado no se muestra aviso). Como mucho se lanza un sondeo cada 30 s aunque haya varias pantallas abiertas; si el servidor no permite `exec`, el aviso conserva el último estado conocido. El reprocesador no lanza sondeos (un hijo heredaría su candado global). `connectivity.js` lo consulta cada 60 s y muestra «Sin conexión con el SRI: las facturas se guardan y se reenvían automáticamente al volver la conexión (hasta 24 h; después, un administrador debe usar «Reenviar al SRI»)» (las horas salen de `reintentos_factura.horas_max`). Nunca bloquea el render.
- **Venta sin SRI:** el cobro termina igual; la factura queda `PENDIENTE`/`ERROR` y la reprocesa el cron del punto 17. Probado en vivo cortando el host del SRI: la venta se completó, la factura quedó en `ERROR` y, al restaurar, `reprocesar_facturas.php` la dejó `AUTORIZADO` con PDF y correo.

**Cómo operar (servidor local):** PHP + MySQL en una PC del local. Levantar el CMS con `php -S 0.0.0.0:8000 router.php` **desde `cms/`** y la API con `php -S 127.0.0.1:8001 router.php` **desde `api/`** (solo en loopback: el CMS la llama por `127.0.0.1` y la API no debe quedar expuesta a la red del local; además `API_TOKEN` en `.env` debe ser un valor aleatorio propio, nunca el de `.env.example`) (pasos completos en `README.md`), o Apache/Nginx. **MySQL debe trabajar en UTC:** en la PC del local, `SYSTEM` suele ser la hora de Ecuador; fijar `default-time-zone='+00:00'` en la sección `[mysqld]` de `my.cnf` (ver punto 16), **reiniciar MySQL** y comprobarlo con `SELECT TIMEDIFF(NOW(), UTC_TIMESTAMP());`, que debe dar `00:00:00`. Si no, los reintentos de facturas leen las horas con 5 h de error. **Hacerlo antes de cargar datos.** Si ese MySQL ya tiene facturas guardadas en hora de Ecuador, el cambio adelanta 5 h la fecha de autorización impresa: detener el CMS y los reintentos, respaldar la base, cambiar la zona, reiniciar y, **una sola vez**, antes de volver a facturar, ejecutar `UPDATE invoices SET authorization_date_invoice = authorization_date_invoice - INTERVAL 5 HOUR, date_updated_invoice = date_updated_invoice WHERE status_invoice = 'AUTORIZADO';`. No ejecutarlo si MySQL ya trabajaba en UTC (el contenedor `mysql-dev`). El cron `reprocesar_facturas.php` cada 5 min es obligatorio: transmite las facturas retenidas cuando vuelve la red (el sondeo de conectividad del aviso lo lanza el propio CMS en segundo plano cuando hace falta). Si la conexión tarda en volver, el banner rojo para administradores («factura(s) sin autorizar hace más de N min») avisa de los retrasos; **es una muestra, no un inventario:** lee hasta 100 facturas por estado y lista como máximo cinco, así que la lista completa está en Facturación. Los reintentos automáticos se detienen a las 24 horas de entrar en cola (`reintentos_factura.horas_max`): pasado ese plazo la factura sigue en el aviso y hay que enviarla a mano con «Reenviar al SRI» en Facturación.

### Etapa 2: pendiente

PWA, cola en IndexedDB, sincronización entre equipos y secuenciales por caja siguen sin hacerse (ver arriba); requieren decidir la arquitectura antes de empezar.

## LOW / operación

22. `php -S` → PHP-FPM + Nginx/Apache con HTTPS. Con `php -S` usar siempre `router.php` (bloquea xml, logs, certificados, config, libs). Apache usa las reglas de `cms/.htaccess` y `api/.htaccess`; en Nginx hay que reescribirlas (`HttpGuard::DENIED_DIRS`).
23. CORS `*` en la API.
24. Cambiar `ambiente` a `"2"` (producción) en `facturacion.config.php` solo con todas las facturas de prueba cerradas; el ambiente forma parte de la clave de acceso.
25. Requisitos del servidor: programa `openssl`, extensiones `curl openssl mbstring soap pdo_mysql gd`, carpetas `cms/xml/{PDF,autorizados,facturas_no_firmadas,firmados,logs}` escribibles solo por el usuario web.
26. Limpiar antes de salir: credenciales de demo de `AGENTS.md`, admins de demo, facturas/órdenes de prueba, el dump `u590035688_pos2 (1).sql` del historial si contiene datos reales.
27. `cms/views/pages/reports/report_facturas.php` es código muerto.
27b. **P.Unit del PDF de la orden aproximado:** se reconstruye dividiendo el subtotal con descuento (ya redondeado). Con precios con centavos y descuento puede variar un centavo (p. ej. $0.99 al 50% imprime $1.00) y con 100% de descuento sale $0.00. El XML del SRI no se afecta. Arreglo: guardar el precio unitario en `sales` (columna nueva + migración).
28. Submódulo `cms/GeneratePDFfromXML` con puntero desalineado y `logo.png` borrado localmente.

## Pruebas que faltan

- AJAX sin sesión → 401 en cada endpoint.
- Fuzz de `search` / `orderBy` / `between` en el modelo GET.
- Subida de `.svg` / `.php` / `.p12` inválido rechazada.
- Cobro doble de una orden → una sola factura (hoy cubierto solo manualmente).
- CI con `phpunit` + `php -l`.

## Correo del negocio

1. Aplicar `migrations/2026-12-19-mail-settings.sql` y `migrations/2026-12-20-invoice-office.sql` (obligatoria: sin ella no se registran facturas nuevas) y después desplegar `api/` y `cms/` juntos. Sin la tabla `mail_settings` se usa la cuenta del archivo de configuración; con ella, solo la usan las sucursales sin cuenta adicional cuando tampoco hay cuenta principal. Al volver a una versión anterior del código, respaldar `mail_settings` y eliminar la tabla antes de abrir el CMS: esa versión no la usa, pero deja que cualquier admin borre sus filas. Si había cuentas adicionales, antes de volver hay que terminar los comprobantes pendientes (`reprocesar_facturas.php`): la versión anterior envía los de todas las sucursales por la cuenta del archivo.
2. Entrar a **Correo** como superadmin o admin general (sin sucursal asignada) y configurar la **cuenta principal**: sirve para todas las sucursales.
   - **Gmail:** correo y contraseña de aplicación (requiere la verificación en dos pasos).
   - **Otro:** servidor, puerto (587, 465 o 2525, siempre cifrados), correo que envía, usuario y contraseña; los da el hosting. Microsoft 365 y Outlook pueden exigir OAuth, que no está implementado.
3. Solo si hay un segundo negocio: **Agregar cuenta para otro negocio** y marcar sus sucursales. Para pasar una sucursal de una cuenta adicional a otra hay que quitarla primero de la anterior; hasta guardar la segunda usa la cuenta principal, así que conviene hacerlo sin ventas en curso.
4. Usar **Enviar prueba**: el motivo de un fallo se ve en la página. Si falla el correo de un comprobante, el detalle queda en `cms/xml/logs/<clave>.log`; la página Correo solo lo avisa en las cuentas configuradas ahí. El correo fallido no se reintenta solo.
5. La clave se cifra con `app_key` junto con su servidor, puerto y usuario: si `app_key` o uno de esos datos cambia fuera de la página Correo, hay que volver a escribirla.
6. Quitar o cambiar una cuenta vale para los comprobantes siguientes; uno que se esté enviando en ese momento puede salir por la anterior. Si la cuenta ya no es de confianza, revocar también su clave en el proveedor (en Gmail, eliminar la contraseña de aplicación).
7. El servidor SMTP debe estar en internet. Para uno propio dentro de la red local, definir `POS_SMTP_ALLOW_PRIVATE=1` en `.env`.

## Subir la firma electrónica (.p12) de forma segura

1. Iniciar sesión como **superadmin o admin**: la subida exige sesión con ese rol.
2. **Información → editar** el emisor → campo *Certificado*: subir el `.p12`. Se guarda en `certificados/` (fuera del docroot) con nombre único y permisos 0600.
3. Escribir la clave en *Clave Certificado*. Se cifra con AES-256-CBC + HMAC usando `app_key` y nunca se vuelve a mostrar en el formulario. Dejar el campo vacío al editar conserva la clave actual.
4. Al facturar se validan el certificado, su vigencia y la clave antes de firmar; una clave incorrecta o una firma vencida da un error claro sin enviar nada al SRI.
5. `app_key` (en `cms/config/facturacion.config.php` o `POS_APP_KEY`) debe ser propio y de ≥ 32 caracteres (`openssl rand -hex 32`). **Respaldarlo**: si se pierde o cambia, las claves cifradas ya no se pueden descifrar y hay que volver a ingresarlas.
6. En producción, denegar en el servidor web cualquier acceso a `certificados/` y `cms/certificados/`.

## Despliegue de notas de crédito y reintentos (orden obligatorio)

1. Respaldo: `~/docker-templates/mysql-shared/backup.sh` y comprobar `~/mysql-backups/backup.log`.
2. Aplicar las migraciones del punto «Notas de crédito» (tabla del resumen) **antes** de desplegar código: `2026-12-15-invoices-retry`, `2026-12-15-credit-notes`, `2026-12-16-credit-note-effects`, `2026-12-17-document-recipient`.
3. Desplegar **CMS y API juntos**. El contador `secuencials` tiene ahora una fila por tipo de documento (`doc_type_secuencial`: `01` facturas, `04` notas de crédito). Una API anterior (sin filtro por tipo) puede elegir y avanzar la fila equivocada cuando existen ambas filas para la misma sucursal y caja: **no** debe quedar ninguna instancia antigua de la API emitiendo mientras haya notas de crédito. En este repositorio todas las reservas pasan por `SecuencialModel` (tipo por defecto `01`, `04` para notas de crédito); no hay otra ruta que asigne secuenciales.
4. Programar el reprocesador con el usuario del servidor web (punto 17).
5. Reversión: no volver a una versión anterior del binario una vez existan notas de crédito (numeración y stock). Antes de revertir, detener la emisión y dejar que el reprocesador termine las notas pendientes y sus efectos (`effects_pending_credit_note = 1`).
6. Si un código antiguo reconstruyó el stock (compras − ventas), volver a correr la reconstrucción con créditos desde Productos.
7. Medio de reembolso (`migrations/2026-12-18-refund-method.sql`): aplicar la migración y desplegar el CMS completo a la vez (pantalla de notas de crédito, endpoint y cierre de caja). Un CMS anterior ignora el medio elegido y suma los reembolsos con tarjeta o transferencia como gasto en efectivo, lo que descuadra el cierre: una vez registrados reembolsos que no son en efectivo, solo se puede revertir a una versión que conserve el cálculo por medio (`CashRefund`). Cerrar las cajas no basta: las filas de `bills` siguen ahí y un superadmin puede reabrir o editar un cierre, que el código anterior recalcula con todos los gastos.

## Pendientes tras PR #4

Hallazgos de revisión aplazados a propósito (no bloquean el PR):

- Cambio de impuesto del catálogo entre el checkout y la generación de la factura: guardar una instantánea de los impuestos en el checkout.
- Nota de crédito: la obligación de refrescar stock debe persistirse junto con la publicación (hoy solo se marca si el resultado es incierto).
- Los ítems de nota de crédito en estado CREANDO deben contarse en las reconstrucciones de stock.
- Reparto de centavos entre notas de crédito parciales (hoy cada una redondea por separado).
- Coordinación con el cierre de caja (ventas en curso durante el cierre).
- Seguimiento del estado de entrega (correo/PDF) después de la autorización del SRI.
- Pruebas del POS en navegador (hoy solo se prueba posmoney.js vía node).
- (PR #5) Rechazo definitivo del SRI de una nota de crédito cuando la caja de ese día ya se cerró: el reembolso se borra del registro pero el cierre guardado lo sigue contando. Falta definir cómo se ajusta un cierre ya guardado (asiento de corrección en la caja abierta o reapertura auditada).
- (PR #5) Egreso de reembolso cuyo insert vence por tiempo pero se completa después de que la nota ya se borró: queda un gasto huérfano sin nota que lo reencuentre. Hay que guardar un registro de recuperación antes de insertar (o insertar el gasto con una clave idempotente ligada a la nota) para que el reprocesador lo detecte y lo revierta.
