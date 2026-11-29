# Seguridad de AuditIA

La seguridad se diseñó como un componente transversal desde la Fase 1 (fundación), no como una capa añadida al final. Este documento describe los controles **implementados**, su ubicación en el código, su correspondencia con OWASP Top 10 (2021) y con el apartado 19 del documento de requisitos, y los riesgos residuales.

## 1. Mapeo con OWASP Top 10 (2021)

| Riesgo OWASP | Controles implementados | Código |
|---|---|---|
| **A01 Pérdida de control de acceso** | RBAC por ruta (`can:permiso`); autorización por recurso: una auditoría y sus riesgos, evidencias, relaciones y análisis solo son accesibles para el administrador, el responsable, el creador o los miembros asignados; respuesta **404** ante acceso ajeno (no revela existencia); bloqueo de escritura en auditorías finalizadas o archivadas; transiciones de validación exigen permisos específicos (`risks.validate`, `evidence.validate`, `relations.validate`); listados filtrados por auditorías accesibles; accesos denegados registrados (`security.access_denied`) | [Middleware/PermissionMiddleware.php](../app/Middleware/PermissionMiddleware.php), [Security/AccessPolicy.php](../app/Security/AccessPolicy.php), [Repositories/BaseRepository.php](../app/Repositories/BaseRepository.php) `scope()` |
| **A02 Fallos criptográficos** | Argon2id (o bcrypt) con rehash transparente; tokens con `random_bytes`; nombres de archivo de 240 bits; SHA-256 para integridad de evidencias, fragmentos y trazabilidad; HSTS y cookie `Secure` con HTTPS; TLS verificado hacia el proveedor de IA | [Security/PasswordPolicy.php](../app/Security/PasswordPolicy.php), [Services/FileStorageService.php](../app/Services/FileStorageService.php), [AI/Providers/AnthropicProvider.php](../app/AI/Providers/AnthropicProvider.php) |
| **A03 Inyección** | PDO con `ATTR_EMULATE_PREPARES=false` y parámetros enlazados en todas las consultas; nombres de tabla y columna y `ORDER BY` solo desde listas blancas en código; comodines de `LIKE` escapados; escape HTML contextual `e()`; CSP `script-src 'self'`; datos para JS en `<script type="application/json">` con `JSON_HEX_*`; sin parser XML con entidades (sin XXE); prompt injection mitigada (sección 4) | [Core/Database.php](../app/Core/Database.php), [Helpers/functions.php](../app/Helpers/functions.php), [Services/TextExtractionService.php](../app/Services/TextExtractionService.php) |
| **A04 Diseño inseguro** | Máquinas de estado declarativas con transiciones controladas; revisión humana obligatoria en la lógica (sin aceptar sugerencias ni marcar revisado de forma automática; no se finaliza con análisis pendientes); eliminación lógica; reglas de negocio en servicios; agentes sin herramientas | [app/Models/](../app/Models/), [Services/ReviewService.php](../app/Services/ReviewService.php) |
| **A05 Configuración insegura** | `display_errors=0`; debug desactivado siempre en `production`; solo `public/` expuesto; bloqueo de archivos ocultos y extensiones sensibles; solo `index.php` ejecutable; `Options -Indexes`; cabeceras de seguridad en toda respuesta; `storage/` denegado | [.htaccess](../.htaccess), [public/.htaccess](../public/.htaccess), [Core/ErrorHandler.php](../app/Core/ErrorHandler.php), [Middleware/SecurityHeadersMiddleware.php](../app/Middleware/SecurityHeadersMiddleware.php) |
| **A06 Componentes vulnerables** | Sin dependencias PHP de terceros; Chart.js y Lucide en versiones fijadas y servidos localmente | [public/assets/vendor/](../public/assets/vendor/) |
| **A07 Fallos de identificación y autenticación** | Política de contraseñas (≥ 12 caracteres, mayúscula, minúscula, dígito, símbolo, sin el usuario del correo); limitación por correo (5 intentos en 15 min) y por IP (×4); mensajes genéricos; hash ficticio que iguala tiempos si el usuario no existe; regeneración de sesión y rotación de CSRF tras el login; expiración por inactividad y absoluta; usuario recargado en cada petición (una cuenta desactivada pierde el acceso al instante); cambio de contraseña con verificación de la actual | [Services/AuthService.php](../app/Services/AuthService.php), [Security/LoginThrottle.php](../app/Security/LoginThrottle.php), [Security/Auth.php](../app/Security/Auth.php), [Core/Session.php](../app/Core/Session.php) |
| **A08 Fallos de integridad de software y datos** | Hash SHA-256 de cada evidencia verificado en cada descarga; cadena de hashes en la trazabilidad; triggers de inmutabilidad; validación de la estructura de las respuestas de IA | [Services/EvidenceService.php](../app/Services/EvidenceService.php), [Services/AuditLogService.php](../app/Services/AuditLogService.php) |
| **A09 Fallos de registro y monitorización** | Audit log centralizado de eventos de negocio y seguridad (login, logout, fallos, bloqueos, accesos denegados, descargas, cambios de estado, análisis, decisiones, configuración); log técnico de archivo con redacción de secretos y referencia de error; consulta filtrada y verificación de integridad | [Services/AuditLogService.php](../app/Services/AuditLogService.php), [Core/Logger.php](../app/Core/Logger.php) |
| **A10 SSRF** | No se descargan URLs suministradas por el usuario (las evidencias de tipo enlace solo guardan la URL, validada como http/https). La única salida de red es el endpoint fijo del proveedor de IA, restringido a HTTPS (`CURLPROTO_HTTPS`) | [Validators/Validator.php](../app/Validators/Validator.php), [AI/Providers/AnthropicProvider.php](../app/AI/Providers/AnthropicProvider.php) |

## 2. Controles por apartado del documento de requisitos (19.x)

### 19.1 Autenticación
- Inicio y cierre de sesión (`POST /logout` con CSRF; la sesión se destruye y se invalida la cookie).
- `password_hash` con Argon2id si está disponible (si no, bcrypt) y `password_needs_rehash` en el login.
- Política de contraseñas en [config/security.php](../config/security.php) y [Security/PasswordPolicy.php](../app/Security/PasswordPolicy.php).
- `login_attempts` guarda el SHA-256 del correo (no el correo en claro) y la IP. El bloqueo se calcula desde el último acceso correcto.
- Mensajes que no revelan si el usuario existe o si la cuenta está inactiva.

### 19.2 Autorización
- Roles iniciales: Administrador, Auditor y Revisor, con 25 permisos normalizados en tablas. Es posible añadir roles sin cambiar código.
- Cada operación verifica: usuario autenticado (`auth`), permiso (`can:`), acceso al recurso (`AccessPolicy::authorizeAudit`), relación con la auditoría (pertenencia de ambos extremos en `RelationService`) y estado del recurso (`authorizeAuditWritable` y transiciones).
- Ocultar botones en la interfaz es solo una ayuda: el backend aplica todos los controles.

### 19.3 SQL Injection
- Todas las consultas usan PDO con parámetros. No se concatena entrada del usuario en SQL; las únicas interpolaciones son nombres de tabla o columna definidos en código (`$fillable`, `SORTS`, `RelationRepository::TABLES` validado con `assertTable`).

### 19.4 XSS
- Toda salida dinámica pasa por `e()` (`htmlspecialchars` con `ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5`).
- Los textos de IA se sanean (`strip_tags`, caracteres de control) y se muestran como texto plano escapado.
- CSP: `default-src 'self'; script-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`.
- `style-src` incluye `'unsafe-inline'` para atributos de estilo de presentación (colores de nivel, progreso); los scripts en línea no están permitidos.

### 19.5 CSRF
- Token *synchronizer* de 256 bits en sesión, comparado con `hash_equals`; exigido en **todo** POST por el middleware global (campo `_csrf` o cabecera `X-CSRF-Token`). Se rota en el login. Si falta o no es válido, la respuesta es 403 con un mensaje de token expirado (se evita el código no estándar 419, que algunos servidores Apache + mod_php convierten en 500). Se complementa con la cookie `SameSite=Lax`.

### 19.6 Validación
- [Validators/Validator.php](../app/Validators/Validator.php) valida en el servidor (tipos, longitudes, formatos, fechas, URL http/https, listas `in:`, expresiones regulares para códigos) y devuelve solo los campos declarados (lista blanca), sin caracteres de control. La validación del frontend es solo de apoyo.
- Los identificadores y estados se validan contra la BD y las máquinas de estado.

### 19.7 Gestión de archivos
[Security/UploadValidator.php](../app/Security/UploadValidator.php) y [Services/FileStorageService.php](../app/Services/FileStorageService.php):
- Lista blanca de formatos: PDF, DOCX, XLSX, TXT, CSV, PNG y JPG.
- MIME detectado con `finfo` (no se confía en el navegador) y coherente con la extensión; firma mágica por formato.
- Rechazo de dobles extensiones peligrosas (`.php.pdf`), de código ejecutable embebido (`<?php`, `<script`, *shebang*) y de documentos Office con macros (`vbaProject`) o rutas `..` dentro del ZIP.
- Tamaño parametrizable (1–50 MB; `upload_max_mb`).
- `is_uploaded_file` y `move_uploaded_file`; nombre en disco aleatorio (`bin2hex(random_bytes(30))`). El nombre original se sanea y solo se guarda como metadato.
- Almacenamiento en `storage/uploads` (fuera de `public/`, denegado por `.htaccess`).
- La resolución de rutas valida el nombre con una expresión regular y comprueba con `realpath` que el archivo esté dentro del directorio, lo que impide el *path traversal*.
- Descarga solo a través del controlador: requiere permiso y acceso a la auditoría, verifica el SHA-256 y se transmite como `attachment` con `no-store`. Las evidencias clasificadas como *restringidas* solo las descargan su responsable, su creador o un administrador. Cada carga, descarga y denegación queda registrada.
- La extracción de texto limita entradas ZIP a 20 MB (protección frente a zip bombs) y el texto conservado a 60.000 caracteres.
- Eliminación lógica con motivo obligatorio; las evidencias validadas no pueden eliminarse.

### 19.8 Seguridad de APIs
- La llamada al proveedor de IA tiene timeout, reintentos acotados solo ante errores transitorios, límite de tamaño de respuesta, verificación TLS, control de proveedores por lista (`ProviderFactory`) y límite de análisis por usuario.

### 19.9 Gestión de secretos
- Las credenciales (BD, API key, contraseña demo) solo están en `.env`, excluido del control de versiones. [.env.example](../.env.example) no contiene secretos.
- `Logger::redact()` enmascara patrones de claves, `password`, `token` y `authorization` en el log técnico.
- La trazabilidad omite las claves sensibles de los metadatos y el *old input* de formularios nunca conserva contraseñas ni tokens.

### 19.10 Sesiones
- `session.use_strict_mode`, solo cookies, ID de 48 caracteres y cookie `HttpOnly` con `SameSite=Lax`. `Secure` se activa con HTTPS o con `SESSION_SECURE_COOKIE`, y la ruta se limita a la base de la aplicación.
- Expiración por inactividad (30 min) y absoluta (8 h); regeneración en el login; destrucción completa en el logout.
- Páginas con `Cache-Control: no-store`.

### 19.11 Protección de datos
- **Minimización:** el contexto de IA se limita a lo necesario, con textos truncados e instantáneas sin contenido completo.
- **Redacción de PII:** correos y números largos se redactan antes de enviar a terceros (`AI_REDACT_PII`).
- **Envío de evidencias:** el contenido de evidencias no se envía a terceros salvo autorización expresa (`AI_SEND_EVIDENCE_CONTENT=false` por defecto).
- **Confidencialidad:** clasificación de evidencias que restringe la descarga.
- **Integridad:** hashes de evidencias y cadena de hashes de la trazabilidad.
- **Datos de prueba:** son ficticios y están marcados con `is_demo`.

### 19.12 Seguridad de la IA
| Amenaza | Mitigación |
|---|---|
| Prompt injection / instrucciones en documentos | El contenido va delimitado en `<contenido_no_confiable>` y las etiquetas incrustadas se neutralizan. El prompt de sistema obliga a tratarlo como dato. `PromptGuard::detectInjection()` (10 patrones en español e inglés) genera una observación `warning` y una recomendación, y queda registrado en la trazabilidad |
| Respuestas no confiables y alucinaciones | Salida forzada por JSON Schema; `ResponseValidator` descarta referencias no recuperadas e identificadores ajenos al contexto; las relaciones solo pueden involucrar el elemento analizado |
| Referencias inventadas | Solo se pueden citar `REF-n` del contexto. Las referencias almacenadas son las recuperadas por el backend, con fuente y versión reales |
| Exceso de autonomía | Agentes sin herramientas; todo resultado queda en `pending_review`; cada sugerencia exige una decisión humana; la auditoría no se finaliza con análisis sin revisar |
| Dependencia de los resultados de IA | Avisos en la interfaz y en el reporte; sin indicador de confianza ficticio; limitaciones explícitas; reporte que separa información registrada, IA y decisiones del auditor |
| Filtración de información | Minimización, redacción, envío opcional de contenido y API key fuera del código y de los logs |
| Abuso / coste | Límite de análisis por usuario cada 10 minutos, timeouts y reintentos acotados |

### 19.13 Seguridad de herramientas
Ver [agents.md §8](agents.md#8-capacidades-restringidas): los agentes no ejecutan código ni comandos, no acceden a archivos, BD ni red y no modifican datos.

### 19.14 Manejo de errores
- `ErrorHandler` convierte los avisos de PHP en excepciones.
- Los errores de validación o de negocio vuelven al formulario con un mensaje seguro.
- 403/404/429 tienen páginas propias (el fallo de CSRF se presenta como 403 con mensaje específico).
- Los errores no controlados muestran una página 500 con un código de referencia aleatorio, sin traza, SQL, rutas internas ni secretos. El detalle va al log de archivo (redactado).

### 19.15 Configuración
- La configuración está centralizada en [config/](../config/) a partir de variables de entorno.
- La separación entre desarrollo y producción se controla con `APP_ENV`; el debug no puede activarse en producción.
- Los archivos internos no son accesibles por web.

### 19.16 Infraestructura (preparación)
- La aplicación está preparada para HTTPS (HSTS automático, cookie `Secure`) y los directorios están protegidos.
- En la sección 4 se indican las recomendaciones para producción.

## 3. Trazabilidad como control de seguridad

- **Eventos:** `auth.login`, `auth.login_failed`, `auth.login_blocked`, `auth.logout`, `auth.password_changed`, `security.access_denied`, `audit.*`, `risk.*`, `evidence.created|updated|status_changed|downloaded|download_denied|deleted`, `relation.*`, `criterion.*`, `knowledge.*`, `ai.analysis.requested|completed|failed|commented|reviewed`, `ai.suggestion.accepted|modified|rejected`, `ai.rate_limited`, `settings.*`, `report.viewed`.
- **Campos:** usuario, acción, entidad, identificador, auditoría, resultado, IP, *user agent*, metadatos saneados y fecha.
- **Inmutabilidad y detección:** triggers de solo inserción más una cadena SHA-256, verificable desde *Trazabilidad* (permiso `logs.verify`).
- **Acceso:** los usuarios sin rol de administrador solo ven los eventos de sus auditorías y los propios.

## 4. Riesgos residuales y limitaciones

| Riesgo residual | Comentario / mitigación futura |
|---|---|
| Sin análisis antimalware de archivos | Se mitiga con lista blanca, firmas, rechazo de macros, almacenamiento no ejecutable y descarga como adjunto. Futuro: ClamAV o un servicio de *sandboxing* |
| Detección de prompt injection por patrones | Puede eludirse con paráfrasis u ofuscación. La defensa principal es estructural (delimitación, esquema, validación, sin herramientas, revisión humana) |
| Un usuario con privilegios de BD puede desactivar los triggers | La cadena de hashes detecta la manipulación, pero no la impide. Futuro: anclaje periódico del último hash en un sistema externo (WORM o *timestamping*) |
| `style-src 'unsafe-inline'` | Limitado a estilos; los scripts están restringidos a `'self'` |
| Sin MFA para usuarios de la plataforma | Previsto para una fase posterior (TOTP) |
| Limitación de intentos solo en BD | Adecuado para el prototipo. En producción se complementa con WAF o limitación en el proxy |
| IP real detrás de un proxy | No se confía en `X-Forwarded-For` (decisión deliberada). Requiere configuración explícita de proxy de confianza |
| Ejecución síncrona de análisis | Un proveedor lento ocupa un proceso PHP hasta el timeout |
| `.env` local con `root` | Solo aceptable en desarrollo local (ver la sección siguiente) |

## 5. Recomendaciones para producción

1. **HTTPS obligatorio** con certificado válido, redirección de HTTP a HTTPS y `SESSION_SECURE_COOKIE=true` (HSTS se envía automáticamente).
2. `APP_ENV=production` y `APP_DEBUG=false`. Configurar `APP_URL`.
3. **Usuario de BD dedicado con privilegios mínimos** para la aplicación: `SELECT, INSERT, UPDATE, DELETE` sobre `auditia.*`, sin `DROP`, `ALTER`, `TRIGGER`, `CREATE` ni `SUPER`. Las migraciones se ejecutan con un usuario distinto y solo durante el despliegue. Opcionalmente, revocar `UPDATE, DELETE` sobre `activity_logs` y `UPDATE` sobre `ai_reviews` a nivel de privilegios, además de los triggers.
4. **Permisos del sistema de archivos:** código de solo lectura para el usuario del servidor web; `storage/` escribible solo por ese usuario (750/640); `.env` con 600 o 640.
5. Usar como *DocumentRoot* directamente `public/` (además del `.htaccess` de la raíz).
6. **Copias de seguridad** cifradas y periódicas de la BD y de `storage/uploads`, con pruebas de restauración. Conservar externamente el último hash de `activity_logs` de cada copia.
7. **Actualización de dependencias:** PHP, MySQL/MariaDB, Apache y las bibliotecas JS locales. Revisar los avisos de seguridad.
8. **Monitorización:** centralizar `storage/logs` y los eventos `failure` y `denied` de la trazabilidad en un SIEM, y configurar alertas de `auth.login_blocked` y `security.access_denied`.
9. **Proveedor de IA:** usar una clave dedicada con límite de gasto, evaluar la base legal y el acuerdo de tratamiento de datos antes de activar `AI_SEND_EVIDENCE_CONTENT` y mantener `AI_REDACT_PII=true`.
10. Revisar la configuración de PHP: `expose_php=Off`, `upload_max_filesize` y `post_max_size` coherentes con `upload_max_mb`, `session.gc_maxlifetime` ≥ la expiración absoluta.

## 6. Controles añadidos en la Fase 2

| Área | Control |
|---|---|
| Ejecución asíncrona | `POST /ai/analyses/{id}/execute` exige `ai.run`, token CSRF (cabecera `X-CSRF-Token`) y acceso a la auditoría. `GET …/status` exige `ai.view` y la misma autorización por recurso. El reclamo atómico impide ejecuciones duplicadas. La sesión se libera (`session_write_close`) sin modificar su contenido |
| Worker de consola | Ejecuta con la identidad y los permisos de quien solicitó el análisis (no como superusuario) y vuelve a comprobar el acceso y el estado de la auditoría antes de ejecutar |
| Organizaciones | RBAC propio (`organizations.view/manage`). Los conteos e historiales se limitan a las auditorías accesibles, y la ficha indica cuántas quedan ocultas. No se puede auditar una organización inactiva |
| Exportación PDF | Requiere `reports.view` y acceso a la auditoría; queda registrada (`report.exported`). Los textos se escapan según la sintaxis PDF y se envían con `Cache-Control: private, no-store` |
| OCR / procesos externos | `ProcessRunner` ejecuta sin shell (array de argumentos, `bypass_shell`), con ejecutable fijado por configuración, idiomas validados, tiempo límite efectivo (termina el árbol de procesos en Windows) y salida acotada. La imagen procede del almacenamiento seguro |
| Recuperación vectorial | Solo trabaja sobre fragmentos autorizados y fichas de criterios de fuentes activas (mismo filtrado por metadatos que la estrategia léxica). No envía información a terceros |
