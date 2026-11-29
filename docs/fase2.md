# Fase 2 — Evolución del prototipo

La Fase 2 amplía la primera versión funcional con las mejoras derivadas de la evaluación heurística y con las capacidades que la Fase 1 dejó preparadas en la arquitectura. Cada incremento se verificó con las pruebas automatizadas antes de integrarse.

| # | Incremento | Estado |
|---|---|---|
| 1 | Mejoras de usabilidad (evaluación heurística) | Completado |
| 2 | Ejecución asíncrona de análisis con progreso real | Completado |
| 3 | Exportación nativa del reporte a PDF | Completado |
| 4 | Catálogo de organizaciones auditadas | Completado |
| 5 | Recuperación híbrida (léxica + vectorial) | Completado |
| 6 | OCR de imágenes mediante adaptador | Completado |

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

## 5. Recuperación híbrida (léxica + vectorial)

**Problema.** La recuperación léxica de la Fase 1 exige términos compartidos con el catálogo: falla cuando el auditor usa otro vocabulario («doble factor» frente a «autenticación multifactor», «exempleados» frente a «desvinculados»).

**Arquitectura** ([app/AI/Retrieval/](../app/AI/Retrieval/)):

| Componente | Responsabilidad |
|---|---|
| `KnowledgeCandidates` | Candidatos filtrados por metadatos (fuentes activas, criterios vigentes): fragmentos autorizados + fichas de criterios. Compartido por todas las estrategias |
| `KeywordRetriever` | Ranking léxico (BM25 simplificado, al menos 2 términos en común) |
| `Embeddings\EmbeddingProviderInterface` | Contrato de vectorización: `model()`, `dimensions()`, `embed()` |
| `Embeddings\LocalHashEmbedding` | Vectorización local por *feature hashing* con signo: palabras + n-gramas de 3 caracteres, 512 dimensiones, L2 |
| `VectorRetriever` | Ranking por similitud coseno (umbral 0,12). Usa el vector almacenado del fragmento si corresponde al mismo modelo |
| `HybridRetriever` | Fusión de ambos rankings con *Reciprocal Rank Fusion*: `RRF(d) = Σ 1/(60 + rango)`. No requiere normalizar puntuaciones heterogéneas |
| `AbstractRetriever` | Diversificación (un fragmento por criterio), numeración REF-n y detalle de cada estrategia por referencia |

- **Indexación:** los fragmentos se vectorizan al incorporarse a la base de conocimiento. El vector se guarda con el identificador del modelo (`knowledge_chunks.embedding`, `embedding_model`, migración [009](../database/migrations/009_chunk_embeddings.sql)). Si cambia el modelo, `php bin/console rag:reindex` recalcula los vectores desactualizados.
- **Configuración:** `RAG_STRATEGY=hybrid|lexical|vector` (por defecto `hybrid`). El orquestador, los agentes y la trazabilidad no cambian, porque todo pasa por `RetrieverInterface`. La estrategia queda registrada en cada análisis.
- **Interfaz:** la *Prueba de recuperación* compara las tres estrategias lado a lado, con rango, puntuación léxica, coseno, RRF y términos coincidentes de cada referencia.

**Limitación explícita.** `LocalHashEmbedding` **no es un modelo semántico**. Aproxima variaciones morfológicas mediante n-gramas, pero no relaciona sinónimos sin raíz común y produce falsos positivos por coincidencia de n-gramas. Se incluye para demostrar la arquitectura vectorial e híbrida sin servicios externos. Un proveedor de embeddings semánticos solo debe implementar `EmbeddingProviderInterface`.

### Evaluación

`php tests/rag_eval.php` mide las tres estrategias sobre 12 consultas redactadas con vocabulario distinto del catálogo (sinónimos y paráfrasis), cada una etiquetada con sus criterios relevantes (k = 5):

| Estrategia | Recall@5 | Precisión@5 | MRR | Éxito@1 | Resultados medios |
|---|---|---|---|---|---|
| Léxica (BM25 simplificado) | 0.681 | 0.200 | 0.833 | 0.833 | 1.5 |
| Vectorial (hash local, no semántica) | 0.917 | 0.317 | 0.958 | 0.917 | 5.0 |
| Híbrida (RRF) | 0.917 | 0.317 | 0.958 | 0.917 | 5.0 |

| Consulta | Léxica (BM25 simplificado) | Vectorial (hash local, no semántica) | Híbrida (RRF) |
|---|---|---|---|
| Siguen activas las cuentas de exempleados en el directorio después de su retiro | 1/3 | 3/3 | 3/3 |
| No se hacen pruebas de restauración de los respaldos de los servidores | 2/3 | 3/3 | 3/3 |
| Parches críticos pendientes en servidores publicados en internet | 1/2 | 1/2 | 1/2 |
| Los administradores entran sin doble factor y con claves cortas | 0/2 | 2/2 | 2/2 |
| Los logs de los servidores se borran a los siete días y no permiten investigar | 0/2 | 1/2 | 1/2 |
| El contrato con el proveedor de la nube no obliga a notificar incidentes | 1/1 | 1/1 | 1/1 |
| No hay un procedimiento definido para responder a incidentes de seguridad | 1/1 | 1/1 | 1/1 |
| El personal no recibe capacitación sobre phishing ni concienciación | 1/1 | 1/1 | 1/1 |
| No existe una metodología documentada para valorar los riesgos y sus propietarios | 1/1 | 1/1 | 1/1 |
| El plan de tratamiento del riesgo no define responsables, plazos ni indicadores | 1/1 | 1/1 | 1/1 |
| Revisión trimestral de usuarios y privilegios de los sistemas | 2/3 | 3/3 | 3/3 |
| Verificar la evidencia antes de aceptarla y registrar su fuente | 1/1 | 1/1 | 1/1 |

**Lectura de los resultados:**

- **Léxica:** es precisa pero conservadora. Devuelve 1,5 referencias de media, acierta la primera en el 83 % de las consultas y no encuentra nada cuando no hay vocabulario común.
- **Vectorial:** eleva el Recall@5 de 0,68 a 0,92 porque recupera variantes morfológicas («autenticación»/«administradores»), a cambio de devolver siempre 5 referencias, incluidas algunas poco pertinentes (Precisión@5 de 0,32).
- **Híbrida:** con este catálogo pequeño coincide con la vectorial, porque la estrategia léxica aporta pocos candidatos a la fusión. La ventaja de RRF aparece cuando ambas listas son largas y complementarias.
- **Alcance:** el conjunto de evaluación es pequeño (12 consultas) y lo construyó el propio equipo. Los resultados ilustran el comportamiento de las estrategias, pero no son una evaluación estadísticamente concluyente.

Pruebas: [tests/Unit/RetrievalTest.php](../tests/Unit/RetrievalTest.php) (determinismo, normalización, similitud morfológica, fusión RRF y diversificación).

## 6. OCR de evidencias en imagen

**Problema.** Las capturas de pantalla y las fotografías de documentos se registraban sin texto, así que los agentes solo podían analizar sus metadatos.

**Diseño** ([app/Services/Ocr/](../app/Services/Ocr/)):

| Componente | Responsabilidad |
|---|---|
| `OcrProviderInterface` | Contrato: `name()`, `available()`, `extract()` |
| `TesseractOcr` | Adaptador para el motor de código abierto Tesseract: `tesseract <imagen> stdout -l <idiomas>` |
| `NullOcr` | Proveedor por defecto cuando no hay OCR configurado: no extrae texto y **no simula** reconocimiento |
| `ProcessRunner` | Ejecución controlada de procesos externos |

**Controles de seguridad de la ejecución externa.**

- **Sin shell:** el comando se pasa como array a `proc_open` con `bypass_shell`, así que no se interpretan metacaracteres y no hay inyección de comandos. Una prueba lo verifica con la cadena `"hola; echo inyectado"`.
- **Ejecutable fijo:** la ruta proviene de la configuración (`OCR_TESSERACT_PATH`), nunca del usuario. La imagen es un archivo del almacenamiento seguro, con nombre aleatorio y ya validado por tipo MIME y firma.
- **Idiomas validados:** la lista de idiomas se valida con una expresión regular; un valor inválido se sustituye por `spa`.
- **Tiempo límite y salida acotada:** el proceso se termina (`taskkill /T` en Windows) si supera el tiempo límite (`OCR_TIMEOUT_SECONDS`) o el tamaño máximo de salida.
- **Corrección multiplataforma:** las pruebas revelaron que en Windows la lectura de las tuberías bloqueaba hasta el fin del proceso e impedía aplicar el tiempo límite. La salida se redirige ahora a archivos temporales.

**Integración.**

- `TextExtractionService` usa el OCR para PNG y JPG cuando hay un proveedor disponible.
- La columna nueva `evidence.extraction_method` (`native`, `ocr`, `manual`, `none`; migración [010](../database/migrations/010_evidence_extraction_method.sql)) distingue el origen del texto.
- Si el texto procede de OCR, el contexto del agente añade la limitación «puede contener errores de reconocimiento», y la ficha de la evidencia muestra un aviso.
- *Configuración → Agentes e IA* muestra el estado del OCR y la estrategia de recuperación activa.

**Configuración:** `OCR_PROVIDER=tesseract`, `OCR_TESSERACT_PATH=C:\Program Files\Tesseract-OCR\tesseract.exe` y `OCR_LANGUAGES=spa+eng`, con el paquete de idioma español de Tesseract instalado.

**Limitaciones.**

- En el entorno de desarrollo Tesseract no está instalado: el adaptador se verificó con un ejecutor simulado y `ProcessRunner` con procesos reales.
- Los PDF escaneados (sin capa de texto) no se procesan con OCR, porque requerirían convertirlos antes a imagen.

Pruebas: [tests/Unit/OcrTest.php](../tests/Unit/OcrTest.php).

## Resumen de la Fase 2

| Indicador | Fase 1 | Fase 2 |
|---|---|---|
| Pruebas automatizadas (`run.php`) | 64 | 79 |
| Pruebas HTTP de humo | 62 | 68 |
| Casos de seguridad S-01…S-32 | 32/32 | 32/32 |
| Pantallas auditadas (accesibilidad) | 28 | 28, sin incidencias |
| Migraciones | 6 | 10 |

**Defectos detectados y corregidos durante la Fase 2:**

- Prueba S-13 intermitente: el ID de sesión llevaba una coma codificada en la cookie.
- Falso positivo en la búsqueda de secretos (S-30).
- Cálculo de Éxito@1 en el benchmark RAG: `1/1` es entero en PHP y fallaba la comparación estricta.
- Tiempo límite de procesos externos ineficaz en Windows.
