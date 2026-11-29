# Plan de pruebas de AuditIA

Este plan cubre pruebas **funcionales**, de **seguridad** y de **usabilidad** del prototipo (apartado 29 del documento de requisitos). Combina pruebas automatizadas y pruebas manuales guiadas sobre el escenario de demostración.

## 1. Preparación del entorno

```bash
php bin/console fresh --force        # BD limpia con el escenario de demostración
php tests/run.php                    # pruebas automatizadas (unitarias y de servicios)
php tests/http_smoke.php             # pruebas HTTP de humo y seguridad (Apache y MySQL en ejecución)
```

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

Las sesiones manuales de seguridad y de usabilidad (S-xx, U-xx y SUS) quedan pendientes de ejecución con participantes.

| Conjunto | Fecha | Entorno | Superadas | Fallidas | Observaciones |
|---|---|---|---|---|---|
| Automatizadas (`tests/run.php`) | 2026-11-28 | PHP 8.0.30, MariaDB 10.4.32, Windows (XAMPP) | 64 | 0 | 28 unitarias, 18 de integración y 18 de seguridad, sobre la BD aislada `auditia_test` |
| HTTP (`tests/http_smoke.php`) | 2026-11-28 | Apache 2.4 + mod_php (XAMPP) | 62 | 0 | Todas las pantallas, CSRF, SQLi, XSS, IDOR, RBAC, archivos internos no accesibles y cabeceras de seguridad |
| Flujo E2E por HTTP (manual guiado con cURL) | 2026-11-28 | Ídem | 9 pasos | 0 | Crear auditoría, riesgo, carga de evidencia, rechazo de un archivo `evil.php.txt`, análisis IA, aceptación de una sugerencia (relación con origen IA), reporte y descarga con verificación de integridad |
| Seguridad manual (S-xx) | — | — | — | — | Pendiente |
| Usabilidad (U-xx, SUS) | — | — | — | — | Pendiente |

### Incidencias detectadas y corregidas durante las pruebas

| ID | Incidencia | Corrección |
|---|---|---|
| I-01 | El validador ignoraba las reglas sin parámetro (`required`, `array`…), porque se almacenaban como `null` e `isset()` las descartaba | Las reglas se guardan como cadena vacía ([app/Validators/Validator.php](../app/Validators/Validator.php)) |
| I-02 | El código HTTP 419 (CSRF) llegaba al cliente como 500 a través de Apache + mod_php | `CsrfException` responde 403 |
| I-03 | La cabecera `X-Powered-By` revelaba la versión de PHP | `header_remove('X-Powered-By')` en `Response::send()` |
| I-04 | La caché de autorización de `AccessPolicy` no distinguía usuarios (afectaba solo a consola y pruebas) | Clave de caché `usuario:auditoría` |
| I-05 | En escritorio, el fondo del menú móvil ocupaba una columna de la rejilla y el contenido quedaba fuera de la vista | `.sidebar-backdrop { display: none }` fuera de la media query |
| I-06 | El mensaje flash de cierre de sesión se perdía al destruir la sesión | `Session::reopen()` tras `logout` |
