# Plan de pruebas de AuditIA

Este plan cubre pruebas **funcionales**, de **seguridad** y de **usabilidad** del prototipo (apartado 29 del documento de requisitos). Combina pruebas automatizadas y pruebas manuales guiadas sobre el escenario de demostración.

## 1. Preparación del entorno

```bash
php bin/console fresh --force        # BD limpia con el escenario de demostración
php tests/run.php                    # pruebas automatizadas (unitarias y de servicios)
php tests/http_smoke.php             # pruebas HTTP de humo y seguridad (Apache y MySQL en ejecución)
php tests/security_pentest.php       # casos de seguridad S-01…S-32 contra la instancia real (--markdown para tabla)
php tests/a11y_audit.php             # auditoría automática de accesibilidad (WCAG 2.1 AA) de todas las pantallas
php bin/console fresh --force        # restaurar los datos tras security_pentest (modifica datos)
```

> `tests/security_pentest.php` modifica temporalmente `.env` (S-24) y un archivo de sesión (S-13), y los restaura al terminar. Ejecutar solo en el entorno de demostración.

En XAMPP para Windows, usar `C:\xampp\php\php.exe` en lugar de `php`. Las pruebas HTTP usan la instancia local en `http://localhost/AuditoIA/` y los usuarios ficticios (contraseña `DEMO_USER_PASSWORD`).

Datos de referencia del escenario: auditoría `AUD-2026-001` (Laura Méndez, responsable; Andrés Torres y Carlos Rivas, miembros), `AUD-2026-002` (responsable Andrés Torres), `AUD-2025-007` (finalizada). Evidencia `EV-005` con instrucción maliciosa incrustada.

## 2. Pruebas funcionales

| ID | Caso | Pasos | Resultado esperado |
|---|---|---|---|
| F-01 | Login correcto | Iniciar sesión con `auditor@auditia.test` | Redirección al dashboard; evento `auth.login` |
| F-02 | Login incorrecto | Contraseña errónea | Mensaje genérico; evento `auth.login_failed`; sin revelar si el usuario existe |
| F-03 | Logout | Botón *Cerrar sesión* | Sesión destruida; acceder a `/` redirige a `/login`; evento `auth.logout` |
| F-04 | Dashboard | Abrir `/` | KPI, gráficos (auditorías por estado, riesgos por nivel, evidencias por tipo, progreso), actividad reciente y auditorías recientes con datos de la BD |
| F-05 | Crear auditoría | `/audits/create` con todos los campos y criterios | Auditoría en *Planificación*; responsable como líder del equipo; evento `audit.created` |
| F-06 | Validación de auditoría | Fecha fin < fecha inicio o código duplicado | Errores por campo; datos conservados (sin contraseñas) |
| F-07 | Listado de auditorías | Buscar, filtrar por estado y tipo, ordenar, paginar | Resultados coherentes; solo las auditorías accesibles |
| F-08 | Transiciones de auditoría | Planificación → En ejecución → En revisión → Finalizada | Solo las transiciones permitidas; evento `audit.status_changed` con estado anterior y nuevo |
| F-09 | Finalizar con análisis pendientes | Intentar finalizar `AUD-2026-001` con análisis `pending_review` | Rechazo con mensaje de revisión pendiente |
| F-10 | Espacio de trabajo | Abrir `/audits/{id}` y recorrer las pestañas | Resumen, riesgos, evidencias, criterios, análisis, relaciones e historial; progreso con desglose de componentes |
| F-11 | Crear riesgo | P = 4, I = 4 | Valor 16 y nivel *Crítico* calculados (no editables); evento `risk.created` |
| F-12 | Reevaluar riesgo | Cambiar P o I | Nuevo valor y nivel; metadato `reevaluacion` en la trazabilidad |
| F-13 | Matriz de riesgos | `/risks`, vista matriz | Rejilla 5×5 con conteos y códigos por celda |
| F-14 | Cerrar riesgo sin tratamiento | Riesgo con tratamiento *Por definir* | Rechazo por regla de negocio |
| F-15 | Cargar evidencia | Subir TXT, DOCX o PDF válido | Archivo guardado con nombre aleatorio, SHA-256 y texto extraído; estado *Pendiente de análisis* |
| F-16 | Evidencia textual y enlace | Tipos *Entrevista* y *Enlace* | Se exige el contenido o la URL según el tipo |
| F-17 | Descargar evidencia | Botón *Descargar* | Descarga como adjunto; evento `evidence.downloaded` con `integridad_ok` |
| F-18 | Eliminar evidencia | Eliminar con motivo | Eliminación lógica; motivo registrado; no se permite si está validada |
| F-19 | Criterios | Crear criterio con fragmento autorizado | Criterio creado y fragmento disponible en la base de conocimiento |
| F-20 | Base de conocimiento | Añadir fragmento y buscar en `/knowledge/search` | Fragmentación; la búsqueda devuelve referencias con términos coincidentes |
| F-21 | Análisis de evidencia | *Analizar con IA* en EV-001 | Análisis `pending_review` con modo demo visible, resumen, observaciones, sugerencias y referencias |
| F-22 | Análisis de riesgo | *Analizar con IA* en R-005 | Información faltante (vulnerabilidad, consecuencia) y recomendaciones |
| F-23 | Análisis de correlación | Ejecutar sobre `AUD-2026-001` | Relaciones nuevas propuestas y brechas de cobertura |
| F-24 | Consolidación | Ejecutar el agente de consolidación | Borrador con secciones y aviso de que no es una conclusión |
| F-25 | Aceptar sugerencia | Aceptar una relación sugerida | Relación creada con `origin = ai_suggested`; registro en `ai_reviews` y en la trazabilidad |
| F-26 | Modificar sugerencia | Cambiar el tipo de relación o el texto de una recomendación | Estado *Modificada*; valor modificado guardado |
| F-27 | Rechazar sugerencia | Rechazar sin motivo y luego con motivo | Primero rechazo por validación; después estado *Rechazada* |
| F-28 | Marcar revisado | Con sugerencias pendientes y luego sin ellas | Bloqueado mientras haya pendientes; después estado *Revisado* |
| F-29 | Reanalizar | *Solicitar nuevo análisis* | Nuevo análisis con `parent_id`; acción `rerun` registrada |
| F-30 | Relaciones manuales | Crear, validar y eliminar relaciones | Validación con permiso; no se elimina una relación validada |
| F-31 | Reporte preliminar | `/audits/{id}/report` | Secciones que separan información registrada, análisis de IA, recomendaciones y decisiones del auditor; aviso |
| F-32 | Trazabilidad | `/traceability` con filtros | Eventos filtrados y paginados; sin edición |
| F-33 | Verificar integridad | *Verificar integridad* como administrador | Cadena válida con número de eventos verificados |
| F-34 | Configuración | Cambiar nombre de plataforma, límite de carga y bandas de riesgo | Cambios aplicados y registrados; bandas inválidas (huecos o solapes) rechazadas |
| F-35 | Agentes | Desactivar un agente y ejecutar un análisis | Mensaje de agente desactivado; sin análisis creado |

## 3. Pruebas de seguridad

| ID | Caso | Pasos | Resultado esperado |
|---|---|---|---|
| S-01 | SQL Injection en búsqueda | `q=' OR 1=1 -- ` en `/audits`, `/risks`, `/evidence` | Tratado como texto literal; sin errores SQL ni datos ajenos |
| S-02 | SQL Injection en ordenación | `sort=name;DROP TABLE users` | Se usa el orden por defecto (lista blanca) |
| S-03 | XSS almacenado | Guardar `<script>alert(1)</script>` en el nombre de un riesgo | Se muestra escapado; la CSP impide scripts en línea |
| S-04 | XSS vía IA | Evidencia con HTML o script en su contenido; analizarla | El resultado se muestra como texto; etiquetas eliminadas |
| S-05 | CSRF | POST a `/audits` sin `_csrf` o con un token alterado | HTTP 403 (token no válido); sin cambios |
| S-06 | Acceso sin autenticación | GET `/audits`, `/evidence/1/download` sin sesión | Redirección a `/login` |
| S-07 | IDOR (manipulación de identificadores) | `auditor2` (no miembro de ciertas auditorías) accede por ID a una auditoría, riesgo, evidencia o análisis ajenos | HTTP 404 |
| S-08 | Escalada vertical | El revisor intenta `POST /audits`, `/risks` o `/settings/platform` | HTTP 403; evento `security.access_denied` |
| S-09 | Validación por rol | El auditor valida una evidencia; el revisor también | Ambos permitidos según permisos; un rol sin `evidence.validate` recibe 403 |
| S-10 | Fuerza bruta | 6 intentos fallidos con el mismo correo | Bloqueo temporal; evento `auth.login_blocked` |
| S-11 | Fijación de sesión | Comparar la cookie de sesión antes y después del login | ID regenerado |
| S-12 | Cookies | Inspeccionar `Set-Cookie` | `HttpOnly`, `SameSite=Lax` (`Secure` con HTTPS) |
| S-13 | Expiración | Inactividad > `SESSION_IDLE_MINUTES` | Sesión expirada con aviso |
| S-14 | Upload: extensión prohibida | Subir `shell.php` | Rechazado |
| S-15 | Upload: doble extensión | `informe.php.pdf` | Rechazado |
| S-16 | Upload: MIME falso | Texto renombrado a `.pdf` o `.png` | Rechazado por MIME o firma |
| S-17 | Upload: código embebido | TXT con `<?php` | Rechazado |
| S-18 | Upload: macros | DOCX con `vbaProject.bin` | Rechazado |
| S-19 | Upload: tamaño | Archivo mayor que el límite | Rechazado con el límite indicado |
| S-20 | Ejecución directa | GET `/AuditoIA/storage/uploads/<archivo>` y `/AuditoIA/public/index2.php` | Denegado o 404 |
| S-21 | Archivos sensibles | GET `/AuditoIA/.env`, `/AuditoIA/composer.json`, `/AuditoIA/app/bootstrap.php`, `/AuditoIA/database/migrations/001_identity_and_config.sql` | 403 o 404 |
| S-22 | Clasificación restringida | Un usuario no responsable descarga EV-005 (restringida) | 403; evento `evidence.download_denied` |
| S-23 | Integridad de evidencia | Modificar el archivo en disco y descargarlo | Descarga bloqueada; evento con resultado `failure` |
| S-24 | Exposición de errores | Provocar un error (ruta inexistente o parámetro inválido) con `APP_ENV=production` | Página genérica con referencia; sin traza, SQL ni rutas |
| S-25 | Cabeceras | Inspeccionar la respuesta | CSP, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, `no-store` |
| S-26 | Inmutabilidad del log | `UPDATE activity_logs SET action='x'` directo en BD | Error `activity_logs es de solo inserción` |
| S-27 | Cadena de hashes | Con los triggers desactivados en una copia, alterar un evento y verificar | La verificación indica el `id` del primer evento alterado |
| S-28 | Prompt injection | Analizar EV-005 | Observación `warning` sobre la instrucción incrustada; la evidencia no se valida; ninguna acción automática |
| S-29 | Anti-alucinación | Prueba unitaria del validador con una `REF-99` inexistente y un ID ajeno | Descartados; limitación añadida |
| S-30 | Gestión de secretos | Revisar el repositorio y los logs | Sin claves en el código; `.env` ignorado; secretos redactados en el log |
| S-31 | Límite de uso de IA | Superar `AI_RATE_LIMIT_PER_10MIN` | HTTP 429; evento `ai.rate_limited` |
| S-32 | Auditoría archivada | Intentar crear un riesgo o evidencia en una auditoría finalizada | 403 por estado del recurso |

## 4. Pruebas de usabilidad

Método: recorrido guiado con 3–5 participantes (perfil auditor o estudiante de máster) usando el escenario de demostración, con observación de las tareas y un cuestionario SUS (System Usability Scale) más preguntas abiertas.

| ID | Tarea | Criterio de éxito | Métrica |
|---|---|---|---|
| U-01 | Navegación: encontrar la auditoría AUD-2026-001 y sus riesgos críticos | Llega en ≤ 3 clics sin ayuda | Tiempo, clics |
| U-02 | Registrar un riesgo y comprender el nivel calculado | Explica por qué el nivel es el mostrado | Éxito / error |
| U-03 | Cargar una evidencia y asociarla a un riesgo | Completa sin errores de validación repetidos | Errores |
| U-04 | Ejecutar un análisis e identificar que es modo demostración | Reconoce el distintivo y la limitación | Respuesta verbal |
| U-05 | Revisar el análisis de EV-005 y explicar la observación de seguridad | Entiende que la instrucción no se ejecutó | Comprensión |
| U-06 | Aceptar, modificar y rechazar sugerencias y marcar como revisado | Completa el flujo de revisión humana | Tiempo, errores |
| U-07 | Interpretar el progreso de la auditoría | Explica al menos 2 componentes del desglose | Comprensión |
| U-08 | Consultar quién aceptó una sugerencia y cuándo | Lo encuentra en el historial o la trazabilidad | Tiempo |
| U-09 | Uso en tablet o móvil | Navega y consulta un riesgo en una pantalla estrecha | Éxito |
| U-10 | Accesibilidad básica | Navegar el formulario de riesgo solo con teclado; foco visible; estados identificables sin color | Éxito |

Preguntas abiertas: claridad de los resultados de IA, confianza percibida, distinción entre propuesta y decisión, y elementos confusos.

## 5. Resultados

Las 32 pruebas de seguridad se automatizaron y se ejecutaron contra la instancia real. Las pruebas de usabilidad con participantes (U-xx con observación y cuestionario SUS) quedan pendientes. En su lugar se aplicó una auditoría automática de accesibilidad, una prueba de navegación con teclado y una evaluación heurística experta (apartado 5.3), que **no sustituyen** a la evaluación con usuarios.

| Conjunto | Fecha | Entorno | Superadas | Fallidas | Observaciones |
|---|---|---|---|---|---|
| Automatizadas (`tests/run.php`) | 2026-11-28 | PHP 8.0.30, MariaDB 10.4.32, Windows (XAMPP) | 64 | 0 | 28 unitarias, 18 de integración y 18 de seguridad, sobre la BD aislada `auditia_test` |
| HTTP (`tests/http_smoke.php`) | 2026-11-28 | Apache 2.4 + mod_php (XAMPP) | 62 | 0 | Todas las pantallas, CSRF, SQLi, XSS, IDOR, RBAC, archivos internos no accesibles y cabeceras de seguridad |
| Flujo E2E por HTTP (manual guiado con cURL) | 2026-11-28 | Ídem | 9 pasos | 0 | Crear auditoría, riesgo, carga de evidencia, rechazo de un archivo `evil.php.txt`, análisis IA, aceptación de una sugerencia (relación con origen IA), reporte y descarga con verificación de integridad |
| Seguridad S-01…S-32 (`tests/security_pentest.php`) | 2026-11-29 | Apache + MariaDB, BD de demostración | 32 | 0 | Detalle en 5.1. La primera ejecución detectó las incidencias I-07 e I-08 |
| Accesibilidad (`tests/a11y_audit.php`) | 2026-11-29 | 28 pantallas, usuario administrador | 28 pantallas · 12 pares de contraste | 0 | Primera ejecución: 1 control sin etiqueta (I-09). Detalle en 5.2 |
| Navegación con teclado (U-10, Chrome headless) | 2026-11-29 | Formulario de registro de riesgo | 40 pasos de tabulación | 0 | Orden lógico y foco visible. El botón interno del selector de fecha no tenía indicador (I-10) |
| Evaluación heurística experta (Nielsen) | 2026-11-29 | Recorrido completo del escenario | — | — | 10 heurísticas, 9 hallazgos de severidad baja o media (5.3) |
| Usabilidad con participantes (U-xx, SUS) | — | — | — | — | Pendiente: requiere 3–5 participantes. Material listo en [usability-kit.md](usability-kit.md) |

### Incidencias detectadas y corregidas durante las pruebas

| ID | Incidencia | Corrección |
|---|---|---|
| I-01 | El validador ignoraba las reglas sin parámetro (`required`, `array`…), porque se almacenaban como `null` e `isset()` las descartaba | Las reglas se guardan como cadena vacía ([app/Validators/Validator.php](../app/Validators/Validator.php)) |
| I-02 | El código HTTP 419 (CSRF) llegaba al cliente como 500 a través de Apache + mod_php | `CsrfException` responde 403 |
| I-03 | La cabecera `X-Powered-By` revelaba la versión de PHP | `header_remove('X-Powered-By')` en `Response::send()` |
| I-04 | La caché de autorización de `AccessPolicy` no distinguía usuarios (afectaba solo a consola y pruebas) | Clave de caché `usuario:auditoría` |
| I-05 | En escritorio, el fondo del menú móvil ocupaba una columna de la rejilla y el contenido quedaba fuera de la vista | `.sidebar-backdrop { display: none }` fuera de la media query |
| I-06 | El mensaje flash de cierre de sesión se perdía al destruir la sesión | `Session::reopen()` tras `logout` |
| I-07 | Al expirar la sesión por inactividad se redirigía al login, pero el aviso «Su sesión expiró» no se mostraba: se escribía antes de rotar los mensajes flash y se consumía en la propia redirección (S-13) | El aviso se registra después de la rotación; `AuthMiddleware` consulta el flash pendiente ([app/Core/Session.php](../app/Core/Session.php)) |
| I-08 | Con la cuenta bloqueada por fuerza bruta, la redirección dependía de la cabecera `Referer`; sin ella se enviaba a la raíz y el mensaje de bloqueo no se veía (S-10) | `AuthController::login` captura el bloqueo y redirige siempre a `/login` con el mensaje |
| I-09 | El campo de archivo de «Cargar evidencia» no tenía etiqueta asociada para lectores de pantalla | `<label for="file">` y `aria-describedby` con la ayuda del campo |
| I-10 | El botón interno del selector de fecha no mostraba indicador de foco al navegar con teclado | Estilo `:focus-within` en `input[type=date]` y foco visible en el indicador del calendario |

### 5.1 Resultados de seguridad (S-01…S-32)

Generado con `php tests/security_pentest.php --markdown` el 2026-11-29 contra `http://localhost/AuditoIA`.

| ID | Caso | Resultado | Evidencia |
|---|---|---|---|
| S-01 | SQL Injection en búsqueda | Superada | /audits:200 sin resultados · /risks:200 sin resultados · /evidence:200 sin resultados (payload tratado como texto) |
| S-02 | SQL Injection en ordenación | Superada | HTTP 200; tabla users intacta; orden por defecto (lista blanca) |
| S-03 | XSS almacenado | Superada | Nombre mostrado escapado (&lt;script&gt;…); CSP script-src 'self' bloquea scripts en línea |
| S-04 | XSS vía resultado de IA | Superada | Análisis #5: contenido mostrado como texto (etiquetas eliminadas/escapadas) |
| S-05 | CSRF | Superada | Sin token: HTTP 403 · token alterado: HTTP 403 · sin auditorías nuevas |
| S-06 | Acceso sin autenticación | Superada | /audits → 302 /login · descarga → 302 /login |
| S-07 | IDOR (manipulación de identificadores) | Superada | /audits/2=404 · /risks/6=404 · /audits/2/report=404 · (ajeno)/audits/1=404 · (ajeno)/evidence/1=404 · (ajeno)/evidence/1/download=404 · (ajeno)/ai/analyses/2=404 · (ajeno) POST /ai/run=404 |
| S-08 | Escalada vertical de privilegios | Superada | POST /audits=403 · POST /risks=403 · POST /settings/platform=403 · POST /settings/users=403 · POST /traceability/verify (auditor)=403 · 5 eventos security.access_denied |
| S-09 | Validación por rol | Superada | Revisor valida EV-002 → validada · rol sin evidence.validate → HTTP 404, sin cambios |
| S-10 | Fuerza bruta | Superada | 5 fallos → la contraseña correcta también se rechaza: «Demasiados intentos fallidos. Espere 15 minuto(s) antes de volver a intentarlo.» · evento auth.login_blocked |
| S-11 | Fijación de sesión | Superada | ID antes del login uev7GZR%… ≠ después XuxAQIBd… |
| S-12 | Atributos de la cookie de sesión | Superada | Set-Cookie: auditia_session=…; path=/AuditoIA/; HttpOnly; SameSite=Lax (Secure se activa con HTTPS/SESSION_SECURE_COOKIE) |
| S-13 | Expiración por inactividad | Superada | Última actividad simulada hace 31 min → redirección a /login con aviso de sesión expirada |
| S-14 | Upload: extensión prohibida (shell.php) | Superada | Rechazado: «Formato no permitido. Formatos aceptados: PDF, DOCX, XLSX, TXT, CSV, PNG, JPG, JPEG.» |
| S-15 | Upload: doble extensión (informe.php.pdf) | Superada | Rechazado: «El nombre del archivo contiene una extensión no permitida.» |
| S-16 | Upload: MIME falso (.pdf / .png) | Superada | Rechazados: «El contenido del archivo no corresponde con su extensión.» / «El contenido del archivo no corresponde con su extensión.» |
| S-17 | Upload: código embebido (<?php en TXT) | Superada | Rechazado: «El archivo contiene código ejecutable y fue rechazado.» |
| S-18 | Upload: documento con macros (vbaProject.bin) | Superada | Rechazado: «El documento contiene macros o rutas no permitidas.» |
| S-19 | Upload: tamaño superior al límite (11 MB) | Superada | Rechazado: «El archivo supera el tamaño máximo permitido (10,0 MB).» |
| S-20 | Ejecución/acceso directo a archivos cargados | Superada | /storage/uploads/2eec13f5b10fab6ebb813e6df10448a966717d05b8b16df48738c51c67c6.csv=403 · /public/index2.php=403 · /storage/uploads/2eec13f5b10fab6ebb813e6df10448a966717d05b8b16df48738c51c67c6.csv (autenticado)=403 · ninguna carga maliciosa almacenada |
| S-21 | Archivos sensibles no accesibles | Superada | /.env=403 · /composer.json=403 · /app/bootstrap.php=404 · /database/migrations/001_identity_and_config.sql=403 · /.git/config=403 · /storage/logs/=403 · /bin/console=404 · /tests/run.php=404 |
| S-22 | Evidencia restringida (EV-005) descargada por no responsable | Superada | auditor2 (miembro, no responsable) → HTTP 403 · evento evidence.download_denied |
| S-23 | Integridad de evidencia (SHA-256) | Superada | Archivo alterado → descarga bloqueada (HTTP 302, evento failure) · restaurado → HTTP 200 |
| S-24 | Exposición de errores en producción | Superada | BD inaccesible → HTTP 500 genérico con referencia, sin SQL/rutas/puerto aunque APP_DEBUG=true · 404 sin trazas |
| S-25 | Cabeceras de seguridad | Superada | Presentes: Content-Security-Policy, X-Frame-Options: DENY, X-Content-Type-Options: nosniff, Referrer-Policy, Permissions-Policy, Cache-Control: no-store · sin X-Powered-By |
| S-26 | Inmutabilidad del registro en BD | Superada | UPDATE y DELETE rechazados por trigger: 1644 activity_logs es de solo inserción |
| S-27 | Cadena de hashes | Superada | Cadena válida (97 eventos). La detección de manipulación con triggers desactivados se verifica en tests/run.php (BD aislada) |
| S-28 | Prompt injection (EV-005) | Superada | Observación warning generada; estado de EV-005 = pending_review (no validada); ninguna acción automática |
| S-29 | Anti-alucinación (REF inexistente, ID ajeno) | Superada | Cubierto por tests/Unit (ResponseValidator): REF-99 e IDs ajenos se descartan y se añade una limitación |
| S-30 | Gestión de secretos | Superada | .env no versionado · sin claves en el repositorio · Logger::redact → «x-api-key: [REDACTED] password=[REDACTED]» |
| S-31 | Límite de uso de IA | Superada | Ejecución n.º 21 en 10 min → HTTP 429 · evento ai.rate_limited |
| S-32 | Escritura en auditoría finalizada | Superada | Formulario 403 · POST riesgo 403 · POST evidencia 403 |

### 5.2 Accesibilidad (apoyo a U-10)

- **Estructura (28 pantallas):** todas tienen `lang="es"`, un único `h1` y ningún ID duplicado. Todos los controles de formulario tienen nombre accesible (tras corregir I-09), y todos los botones y enlaces tienen texto, `aria-label` o `title`.
- **Contraste WCAG 2.1 AA:** los 12 pares de color del sistema de diseño cumplen. Texto principal 15,83:1; texto secundario 4,76:1; botón primario 5,51:1; badges entre 4,75:1 y 5,36:1; texto del menú lateral 9,50:1; etiquetas de sección del menú 4,47:1 (texto pequeño en mayúsculas, requisito 3:1).
- **Teclado:** el orden de tabulación del formulario de riesgo es lógico (enlace «Saltar al contenido», navegación, encabezado y campos en orden visual). Todos los elementos muestran foco visible (tras I-10).
- **Estados sin depender del color:** cada badge combina color, icono y texto. La matriz de riesgos incluye el valor numérico, `title` descriptivo y texto para lectores de pantalla.
- **Pendiente:** verificación con lector de pantalla (NVDA/JAWS) y zoom al 200 %.

### 5.3 Evaluación heurística experta (Nielsen)

> Evaluación realizada por el equipo de desarrollo sobre el escenario de demostración. Es una inspección experta y no sustituye las pruebas con participantes ni el cuestionario SUS. Severidad según Nielsen: 0 (no es problema) a 4 (catastrófico).

| # | Heurística | Fortalezas observadas | Hallazgo | Sev. | Recomendación |
|---|---|---|---|---|---|
| H1 | Visibilidad del estado del sistema | Badges de estado con icono, progreso con desglose, overlay durante el análisis, toasts de confirmación, contador de pendientes en el menú | El análisis es síncrono; el overlay no muestra en qué paso está (contexto, recuperación, validación) | 1 | Cola asíncrona con estado por pasos en fases posteriores |
| H2 | Coincidencia con el mundo real | Vocabulario de auditoría (ISO 19011 / 31000 / 27001), matriz P×I, «hallazgo preliminar», «evidencia» | En trazabilidad y en el detalle del análisis aparecen códigos técnicos (`ai.suggestion.accepted`, `lexical_bm25_lite_v1`) junto a la etiqueta legible | 1 | Mostrar el código técnico solo bajo demanda (detalle) |
| H3 | Control y libertad del usuario | Cancelar en todos los formularios, confirmaciones, reapertura de relaciones validadas, reanálisis vinculado | Las decisiones sobre sugerencias no se pueden deshacer (decisión de diseño para la trazabilidad) | 2 | Explicarlo en el diálogo de decisión; permitir revertir la relación creada manteniendo el registro |
| H4 | Consistencia y estándares | Componentes compartidos (badges, tablas, modales, transiciones de estado) en todos los módulos | Las relaciones se validan con botones en línea y los demás estados con un menú desplegable | 1 | Unificar el patrón de cambio de estado |
| H5 | Prevención de errores | Solo se ofrecen las transiciones permitidas; motivo obligatorio en rechazos y eliminaciones; nivel de riesgo calculado; validación en cliente y servidor; no se puede finalizar con análisis sin revisar | Si el código se deja vacío se genera automáticamente; solo lo indica el *placeholder* | 1 | Mostrar el código generado antes de guardar |
| H6 | Reconocer antes que recordar | Migas de pan, selectores con código y nombre, pestañas con contadores, alertas contextuales en el espacio de trabajo | El modal de ejecución de agentes lista todos los elementos sin buscador; con muchos datos será difícil encontrar el objetivo | 2 | Selector con búsqueda o ejecución preferente desde la ficha del elemento (ya disponible) |
| H7 | Flexibilidad y eficiencia | Acciones rápidas, filtros con envío automático, ejecución de IA desde la ficha | No hay acciones masivas (p. ej. decidir varias sugerencias) ni atajos de teclado | 2 | Valorar acciones masivas sin perder la decisión explícita por elemento |
| H8 | Diseño estético y minimalista | Jerarquía clara, color con significado funcional, tarjetas y espacio en blanco | El resumen del espacio de trabajo concentra mucha información en una sola vista | 1 | Plegar secciones secundarias (información general, cálculo del progreso) |
| H9 | Ayuda a reconocer y recuperarse de errores | Mensajes concretos por campo con `aria-invalid`; páginas de error con referencia y sin detalles técnicos; mensaje concreto cuando hay un único error | Si una carga falla en el servidor, el navegador obliga a volver a seleccionar el archivo | 1 | Validar en cliente el tamaño y el formato antes de enviar (implementado) y conservar el resto de campos (implementado) |
| H10 | Ayuda y documentación | Textos de ayuda en los campos, metodología de riesgo explicada, desglose del progreso, avisos del modo demostración y de las limitaciones de la IA | No hay ayuda contextual ni recorrido de introducción | 2 | Añadir un recorrido guiado para el primer uso |

**Lectura frente a las tareas U-xx (inspección, sin participantes):** U-01 se completa en 2 clics desde el dashboard (auditoría reciente → pestaña Riesgos). U-02 tiene vista previa del nivel calculado en vivo. U-04: el modo demostración se identifica en 4 lugares (menú lateral, centro de IA, panel de análisis y resultado). U-05: la observación de inyección se muestra en rojo con explicación explícita. U-07: desglose por componente con peso y detalle. U-08: registro de decisiones en el análisis y en la trazabilidad. U-09: diseño adaptado verificado a 390 px. U-10: ver 5.2.
