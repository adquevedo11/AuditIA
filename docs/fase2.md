# Fase 2 — Evolución del prototipo

La Fase 2 amplía la primera versión funcional con las mejoras derivadas de la evaluación heurística y con las capacidades que la Fase 1 dejó preparadas en la arquitectura. Cada incremento se verificó con las pruebas automatizadas antes de integrarse.

| # | Incremento | Estado |
|---|---|---|
| 1 | Mejoras de usabilidad (evaluación heurística) | Completado |
| 2 | Ejecución asíncrona de análisis con progreso real | Completado |
| 3 | Exportación nativa del reporte a PDF | Completado |
| 4 | Catálogo de organizaciones auditadas | Completado |
| 5 | Recuperación híbrida (léxica + vectorial) | Pendiente |
| 6 | OCR de imágenes mediante adaptador | Pendiente |

## 1. Mejoras de usabilidad

Respuesta a los hallazgos de la evaluación heurística ([testing.md](testing.md), apartado 5.3):

| Hallazgo | Cambio |
|---|---|
| H6 · Selector de objetivos sin búsqueda | El modal de ejecución de agentes incluye un filtro por código o nombre (`data-filter-select`) y una lista desplegada de 8 filas |
| H3 · Decisiones irreversibles sin explicar | El bloque de sugerencias explica que una decisión registrada no se puede deshacer y cómo revertir una relación aceptada por error |
| H8 · Resumen del espacio de trabajo denso | «Información general» es una sección plegable (`<details>`), cerrada por defecto |
| H10 · Sin ayuda de primer uso | Guía de «Primeros pasos» en el dashboard con el recorrido recomendado; se puede ocultar (preferencia local del navegador) |
| H2 · Códigos técnicos visibles | En la trazabilidad, el código del evento pasa a un `title`; se muestra la descripción legible |

## 2. Ejecución asíncrona de análisis con progreso real

**Problema.** En la Fase 1 el análisis se ejecutaba dentro de la petición que lo solicitaba: la interfaz quedaba bloqueada y con un proveedor real (decenas de segundos) existía riesgo de *timeout*.

**Diseño.**

```mermaid
sequenceDiagram
    actor A as Auditor
    participant UI as Navegador
    participant C as AIController
    participant O as Orchestrator
    participant DB as ai_analyses
    A->>UI: Ejecutar agente
    UI->>C: POST /ai/run
    C->>O: queue() — valida permisos, estado y límite de uso
    O->>DB: INSERT status=pending, progress=6 pasos
    C-->>UI: 302 → /ai/analyses/{id}
    UI->>C: POST /ai/analyses/{id}/execute (fetch, CSRF en cabecera)
    C->>C: session_write_close()
    C->>O: execute()
    O->>DB: claim(): UPDATE … WHERE status='pending' (atómico)
    loop Cada paso
        O->>DB: progress[paso] = running → done
    end
    loop Cada 700 ms
        UI->>C: GET /ai/analyses/{id}/status
        C-->>UI: JSON {status, progress}
    end
    O->>DB: status = pending_review
    UI->>UI: recarga con el resultado
```

- **Pasos registrados:** validación de la solicitud y permisos → construcción del contexto mínimo → recuperación de referencias (RAG) → ejecución del agente → validación de la respuesta → registro de resultados y sugerencias. El progreso es real: cada paso se escribe en `ai_analyses.progress` (JSON) y en `current_step` cuando ocurre.
- **Sin dobles ejecuciones:** `AnalysisRepository::claim()` usa una actualización condicional; si el navegador y el worker intentan ejecutar el mismo análisis, solo uno lo consigue.
- **Bloqueo de sesión:** el endpoint de ejecución libera la sesión (`Session::close()`) antes de trabajar, para que las consultas de estado del mismo usuario no queden en espera.
- **Worker de consola:** `php bin/console ai:work` (o `--loop` como proceso permanente) ejecuta los análisis pendientes que ningún navegador procesó, actuando con la identidad y los permisos de quien los solicitó, y marca como `failed` (`interrupted`) las ejecuciones que quedaron a medias más de 5 minutos.
- **Sin JavaScript:** la página ofrece un botón «Ejecutar ahora» (`<noscript>`) que usa el mismo endpoint.
- **Compatibilidad:** `Orchestrator::run()` conserva la ejecución síncrona (seeders, pruebas, consola).
- **Seguridad:** `execute` y `status` aplican RBAC (`ai.run` / `ai.view`) y la autorización por recurso de la auditoría; la ejecución exige token CSRF (cabecera `X-CSRF-Token`).

Migración: [007_async_analysis_progress.sql](../database/migrations/007_async_analysis_progress.sql). Pruebas: [tests/Integration/Phase2Test.php](../tests/Integration/Phase2Test.php).

## 3. Exportación nativa del reporte a PDF

**Problema.** En la Fase 1 el reporte preliminar solo podía guardarse en PDF mediante la impresión del navegador.

**Solución.** [app/Services/Pdf/PdfDocument.php](../app/Services/Pdf/PdfDocument.php) es un generador PDF 1.4 propio, sin dependencias externas (el entorno no dispone de Composer):

- **Página y fuente:** A4 con las fuentes estándar Helvetica y Helvetica-Bold en codificación WinAnsi, que cubre tildes, ñ, ¿ y ¡. Las fuentes estándar no se incrustan porque todos los lectores PDF las incluyen.
- **Maquetación:** ajuste de línea con las métricas reales de Helvetica, títulos, listas de definiciones y bloques con barra de color.
- **Tablas:** ajuste de texto por celda y repetición de la cabecera en cada salto de página.
- **Encabezado y pie:** encabezado en todas las páginas y pie con «Página X de Y» (el total se resuelve al generar el archivo).
- **Estructura:** flujos comprimidos (FlateDecode), metadatos (título, autor, fecha) y tabla xref verificada por las pruebas unitarias.
- **Seguridad:** los textos se escapan según la sintaxis PDF; los símbolos fuera de WinAnsi (→, ≤…) se sustituyen por equivalentes legibles.

[app/Services/ReportPdfService.php](../app/Services/ReportPdfService.php) construye el documento a partir de los mismos datos que la vista HTML (`ReportService`). Conserva las 8 secciones y la convención de origen del contenido: turquesa para la información registrada, violeta para las propuestas de IA y verde para las decisiones del auditor.

- **Ruta:** `GET /audits/{id}/report/pdf` (permiso `reports.view` y acceso a la auditoría).
- **Trazabilidad:** evento `report.exported`.
- **Acceso:** botón «Descargar PDF» en el reporte y acceso directo «PDF» en el espacio de trabajo.
- **Verificación:** el archivo se validó con un lector independiente (`pypdf`: 3 páginas, texto extraíble) y con el visor PDF de Chrome. Pruebas: [tests/Unit/PdfDocumentTest.php](../tests/Unit/PdfDocumentTest.php).

## 4. Catálogo de organizaciones auditadas

**Problema.** En la Fase 1 la organización auditada era un texto libre en cada auditoría. No había integridad referencial, el mismo cliente podía escribirse de varias formas y no existía una vista consolidada por organización.

**Modelo** ([008_organizations.sql](../database/migrations/008_organizations.sql)):

- Tabla `organizations` con nombre e identificador únicos (NIT/CIF), sector, ubicación, contacto, estado y la marca `is_demo`.
- `audits.organization_id` es una clave foránea con `ON DELETE RESTRICT`: no se puede borrar una organización con auditorías.
- **Instantánea histórica:** `audits.auditee_organization` se conserva y guarda el nombre de la organización en el momento de la auditoría. Si la organización se renombra, las auditorías y los reportes anteriores no cambian.
- **Conversión de datos:** la migración crea una organización por cada nombre distinto existente y enlaza las auditorías, sin pérdida de información.
- **Permisos nuevos:** `organizations.view` (administrador, auditor y revisor) y `organizations.manage` (administrador y auditor).

**Reglas de negocio** ([OrganizationService](../app/Services/OrganizationService.php)):

- Solo se pueden auditar organizaciones **activas** del catálogo; una organización inexistente o inactiva se rechaza.
- Una organización con auditorías en curso no puede desactivarse.
- Nombre e identificador únicos; correo de contacto validado.
- Eventos de trazabilidad: `organization.created` y `organization.updated` (incluye el renombrado y el cambio de estado).

**Interfaz.**

- Nuevo módulo *Organizaciones* en la navegación: listado con búsqueda, auditorías, auditorías en curso y riesgos altos o críticos.
- **Ficha de la organización:** historial de auditorías con estado y progreso, y distribución de riesgos por nivel.
- **Formulario de auditoría:** la organización se elige del catálogo, con acceso directo para darla de alta.
- **Listado de auditorías:** filtro por organización.
- **Espacio de trabajo:** enlaza la organización con su ficha.
- **Control de acceso:** los conteos y el historial solo incluyen las auditorías a las que el usuario tiene acceso, y la ficha indica cuántas quedan ocultas por permisos.

Pruebas: [tests/Integration/Phase2Test.php](../tests/Integration/Phase2Test.php). Cubre la creación, los duplicados, el enlace por ID, el bloqueo de la desactivación, la instantánea histórica y el rechazo de organizaciones inactivas o inexistentes.
