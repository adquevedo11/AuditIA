# AuditIA — Plataforma de Auditoría Asistida mediante Inteligencia Artificial

Prototipo funcional (Fase 1) desarrollado en el marco de un Trabajo de Fin de Máster en Ciberseguridad. AuditIA permite gestionar auditorías, riesgos, evidencias y criterios de auditoría, y utilizar **agentes de IA especializados** que generan análisis preliminares estructurados, siempre sujetos a la revisión del auditor.

> **Principio rector: el agente procesa y propone; el auditor revisa, valida y decide.**

Los agentes no tienen herramientas, no modifican datos y no emiten conclusiones de cumplimiento. Toda sugerencia (relación, recomendación) se acepta, modifica o rechaza de forma individual y queda registrada en la trazabilidad.

---

## Índice

1. [Requisitos](#requisitos)
2. [Instalación en XAMPP](#instalación-en-xampp)
3. [Usuarios de demostración](#usuarios-de-demostración)
4. [Variables de entorno](#variables-de-entorno)
5. [Inteligencia Artificial: modo demo y proveedor real](#inteligencia-artificial-modo-demo-y-proveedor-real)
6. [Seguridad (resumen)](#seguridad-resumen)
7. [Estructura del proyecto](#estructura-del-proyecto)
8. [Pruebas](#pruebas)
9. [Recorrido de la demostración](#recorrido-de-la-demostración)
10. [Limitaciones](#limitaciones)
11. [Documentación adicional](#documentación-adicional)

---

## Requisitos

| Componente | Versión / detalle |
|---|---|
| PHP | 8.0 o superior (código compatible con 8.0; se recomienda 8.3 en producción) |
| Base de datos | MySQL 8.x o MariaDB 10.4+ (motor InnoDB, utf8mb4) |
| Servidor web | Apache 2.4 con `mod_rewrite` y `AllowOverride All` |
| Extensiones PHP obligatorias | `pdo_mysql`, `fileinfo`, `mbstring`, `json`, `session` |
| Extensiones opcionales | `zip` (extracción de texto DOCX/XLSX), `curl` (proveedor real de IA), `openssl` |
| Composer | Opcional. Existe `composer.json` (PSR-4), pero el proyecto incluye un autoloader equivalente en [app/bootstrap.php](app/bootstrap.php) y no tiene dependencias de terceros en PHP |

Bibliotecas front-end incluidas localmente (sin CDN, compatibles con la CSP): Chart.js 4.4.1 y Lucide 0.468.0 en [public/assets/vendor/](public/assets/vendor/).

## Instalación en XAMPP

1. Copiar el proyecto en `C:\xampp\htdocs\AuditoIA` (o clonar el repositorio en esa ruta).
2. Crear el archivo de entorno a partir de la plantilla y ajustar credenciales:
   ```bash
   cp .env.example .env
   ```
   Definir al menos `DB_*` y `DEMO_USER_PASSWORD` (mínimo 12 caracteres con mayúscula, minúscula, número y símbolo; si se deja vacío o no cumple la política, el seeder genera una aleatoria y la muestra por consola).
3. Iniciar Apache y MySQL desde el panel de XAMPP.
4. Crear el esquema y cargar los datos de demostración:
   ```bash
   php bin/console migrate      # crea la BD si no existe y aplica las migraciones
   php bin/console seed         # catálogos, base de conocimiento y escenario demo
   # o, para recrear todo desde cero (DESTRUCTIVO):
   php bin/console fresh --force
   php bin/console status       # migraciones aplicadas
   ```
   En XAMPP para Windows el ejecutable es `C:\xampp\php\php.exe`.
5. Abrir **http://localhost/AuditoIA/**.

El archivo [.htaccess](.htaccess) de la raíz redirige todo el tráfico a `public/`, de modo que `app/`, `config/`, `database/`, `storage/` y `.env` no son accesibles desde el navegador. Solo [public/index.php](public/index.php) puede ejecutarse como PHP.

## Usuarios de demostración

Todos son ficticios (dominio reservado `.test`) y comparten la contraseña definida en `DEMO_USER_PASSWORD`.

| Correo | Rol | Uso en la demostración |
|---|---|---|
| `admin@auditia.test` | Administrador | Acceso total, configuración, usuarios, verificación de integridad |
| `auditor@auditia.test` | Auditor (Laura Méndez) | Responsable de la auditoría principal AUD-2026-001 |
| `auditor2@auditia.test` | Auditor (Andrés Torres) | Miembro del equipo; responsable de AUD-2026-002 |
| `revisor@auditia.test` | Revisor (Carlos Rivas) | Valida riesgos, evidencias, relaciones y sugerencias; no crea contenido |

Escenario cargado: `AUD-2026-001` (en ejecución, 5 riesgos, 6 evidencias, relaciones manuales y 4 análisis de IA en distintos estados de revisión), `AUD-2026-002` (planificación) y `AUD-2025-007` (finalizada). Todos los datos se identifican como **DATOS DE PRUEBA** y la organización auditada es inexistente.

## Variables de entorno

Plantilla completa en [.env.example](.env.example). El archivo `.env` nunca se versiona (ver [.gitignore](.gitignore)).

| Variable | Valor por defecto | Descripción |
|---|---|---|
| `APP_NAME` | `AuditIA` | Nombre por defecto (también parametrizable en Configuración) |
| `APP_ENV` | `production` | `development` o `production` |
| `APP_DEBUG` | `false` | Detalle de errores; se ignora siempre en `production` |
| `APP_URL` | vacío | URL base sin barra final; vacío = autodetección |
| `APP_TIMEZONE` | `UTC` | Zona horaria |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | — | Conexión MySQL/MariaDB |
| `SESSION_NAME` | `auditia_session` | Nombre de la cookie de sesión |
| `SESSION_IDLE_MINUTES` | `30` | Expiración por inactividad |
| `SESSION_ABSOLUTE_MINUTES` | `480` | Vida máxima de la sesión |
| `SESSION_SECURE_COOKIE` | `false` | Forzar cookie `Secure` (activar con HTTPS) |
| `LOGIN_MAX_ATTEMPTS` | `5` | Intentos fallidos antes del bloqueo |
| `LOGIN_LOCKOUT_MINUTES` | `15` | Duración del bloqueo |
| `UPLOAD_MAX_MB` | `10` | Tamaño máximo de evidencias (también configurable en BD, 1–50) |
| `AI_PROVIDER` | `demo` | `demo` (simulación determinista) o `anthropic` (modelo real) |
| `AI_API_KEY` | vacío | Clave del proveedor real (solo en `.env`) |
| `AI_MODEL` | `claude-opus-5-5` | Modelo del proveedor real |
| `AI_EFFORT` | `medium` | Esfuerzo de razonamiento (`low`/`medium`/`high`) |
| `AI_TIMEOUT_SECONDS` | `60` | Tiempo máximo por llamada |
| `AI_MAX_RETRIES` | `2` | Reintentos ante errores transitorios |
| `AI_MAX_OUTPUT_TOKENS` | `4096` | Límite de salida del modelo |
| `AI_RATE_LIMIT_PER_10MIN` | `20` | Análisis por usuario cada 10 minutos |
| `AI_REDACT_PII` | `true` | Redactar correos y números largos antes de enviar a un tercero |
| `AI_SEND_EVIDENCE_CONTENT` | `false` | Permitir enviar el contenido extraído de evidencias al proveedor externo |
| `DEMO_USER_PASSWORD` | vacío | Contraseña de los usuarios ficticios del seeder |

## Inteligencia Artificial: modo demo y proveedor real

La capa de IA está desacoplada ([app/AI/](app/AI/), [app/Agents/](app/Agents/)). Los módulos funcionales solo invocan al orquestador; el proveedor se elige por configuración en [app/AI/ProviderFactory.php](app/AI/ProviderFactory.php).

**Modo demostración (`AI_PROVIDER=demo`, por defecto).** No se ejecuta ningún modelo de IA ni se envía información a terceros. Cada agente implementa un **motor de simulación determinista** (`simulate()`) que calcula la propuesta con reglas explícitas y coincidencia léxica sobre los datos reales registrados. La interfaz identifica estos resultados como simulación, y cada resultado incluye la limitación correspondiente. La estructura de salida, la validación, la persistencia, la trazabilidad y la revisión humana son idénticas a las del modo real.

**Proveedor real (`AI_PROVIDER=anthropic`).** [app/AI/Providers/AnthropicProvider.php](app/AI/Providers/AnthropicProvider.php) llama a la Claude Messages API por HTTPS (cURL), con salida estructurada forzada mediante `output_config.format` (`json_schema`), reintentos con *backoff* solo ante 429/529/5xx y errores de red, rechazo de respuestas truncadas o declinadas, y fallback de rechazos del lado del servidor. Para activarlo:

```dotenv
AI_PROVIDER=anthropic
AI_API_KEY=<clave del proveedor>
AI_MODEL=claude-opus-5-5
AI_REDACT_PII=true
AI_SEND_EVIDENCE_CONTENT=false   # true solo con autorización expresa sobre los datos
```

Con `AI_SEND_EVIDENCE_CONTENT=false` el agente de evidencias recibe únicamente metadatos y el resultado lo declara como limitación. Detalle completo en [docs/agents.md](docs/agents.md).

## Seguridad (resumen)

- **Autenticación:** hash Argon2id (o bcrypt), política de contraseñas, limitación de intentos por correo e IP, mensajes genéricos y comparación en tiempo constante.
- **Sesiones:** cookies `HttpOnly`/`SameSite=Lax`/`Secure` (con HTTPS), modo estricto, regeneración del ID tras el login, expiración por inactividad y absoluta.
- **Autorización:** RBAC por ruta (`can:permiso`) más autorización por recurso: el acceso a una auditoría y a sus elementos hijos depende de la membresía. Un acceso no permitido devuelve 404 para no revelar la existencia del recurso.
- **CSRF:** token sincronizado en todo POST.
- **XSS:** escape contextual (`e()`) y CSP estricta (`script-src 'self'`). Los resultados de IA se almacenan y muestran como texto plano.
- **Inyección SQL:** PDO con *prepared statements* reales; nombres de columnas y orden mediante listas blancas.
- **Cargas de archivos:** lista blanca de extensiones, MIME detectado con `finfo`, firmas mágicas, rechazo de macros y doble extensión, nombres aleatorios de 240 bits, almacenamiento fuera de `public/`, descarga autorizada con verificación SHA-256.
- **Trazabilidad:** `activity_logs` es de solo inserción (triggers) y está encadenado con SHA-256, con verificación de integridad desde la interfaz.
- **Seguridad de IA:** delimitación del contenido no confiable, detección de *prompt injection*, redacción de PII, validación anti-alucinación (referencias e identificadores fuera de contexto se descartan) y agentes sin herramientas.

Detalle y mapeo a OWASP en [docs/security.md](docs/security.md).

## Estructura del proyecto

```
app/
  Agents/        Agentes especializados (riesgos, evidencias, correlación, consolidación)
  AI/            Orquestador, contexto, recuperación (RAG), proveedores, validación, PromptGuard
  Controllers/   Controladores HTTP (reciben, validan, delegan, responden)
  Core/          Núcleo MVC: Application, Router, Request/Response, Container, View, Session, Database, ErrorHandler
  Exceptions/    Excepciones de dominio y HTTP
  Helpers/       Funciones de presentación (escape, URLs, badges)
  Middleware/    Autenticación, invitado, permisos, CSRF, cabeceras de seguridad
  Models/        Máquinas de estado y catálogos del dominio
  Repositories/  Persistencia (PDO, consultas parametrizadas)
  Security/      Auth, AccessPolicy, Csrf, PasswordPolicy, LoginThrottle, UploadValidator
  Services/      Lógica de negocio (auditorías, riesgos, evidencias, relaciones, revisión, reportes...)
  Validators/    Validador centralizado
bin/console      Migraciones y seeders
config/          Configuración (app, database, security, uploads, ai)
database/
  migrations/    Esquema SQL versionado (001–006)
  seeders/       Catálogos, usuarios ficticios, base de conocimiento, escenario demo
docs/            Documentación técnica y diagramas
public/          Front controller y recursos estáticos (único directorio expuesto)
resources/views/ Plantillas (layouts, componentes y módulos)
routes/web.php   Rutas y permisos
storage/         uploads (evidencias), logs, processed — no accesible por web
tests/           Pruebas automatizadas
```

## Pruebas

```bash
php tests/run.php          # pruebas unitarias y de servicios (validación, matriz de riesgo, PromptGuard, validador de IA, permisos...)
php tests/http_smoke.php   # pruebas HTTP de humo y de seguridad contra la instancia local
php tests/security_pentest.php   # 32 casos de seguridad (S-01…S-32) contra la instancia real; luego: php bin/console fresh --force
php tests/a11y_audit.php         # auditoría automática de accesibilidad (WCAG 2.1 AA) de todas las pantallas
php tests/rag_eval.php           # evaluación comparativa de la recuperación (léxica, vectorial, híbrida)
```

| Conjunto | Resultado |
|---|---|
| Unitarias, integración y seguridad (`run.php`) | 64 / 64 |
| HTTP de humo (`http_smoke.php`) | 62 / 62 |
| Seguridad S-01…S-32 (`security_pentest.php`) | 32 / 32 |
| Accesibilidad (`a11y_audit.php`) | 28 pantallas sin incidencias · contraste AA en 12/12 pares |

Plan de pruebas (funcionales, seguridad y usabilidad), resultados detallados, incidencias corregidas y evaluación heurística en [docs/testing.md](docs/testing.md). La evaluación de usabilidad con participantes (SUS) queda pendiente.

## Recorrido de la demostración

Flujo del apartado 3 del documento de requisitos, mapeado a las pantallas del prototipo:

| # | Paso | Pantalla / ruta |
|---|---|---|
| 1 | Inicio de sesión | `/login` |
| 2 | Dashboard general | `/` |
| 3 | Estado de las auditorías (indicadores, gráficos, recientes) | `/` |
| 4 | Crear nueva auditoría | `/audits/create` |
| 5 | Nombre, descripción, objetivo, alcance, organización, periodo y criterios | Formulario de auditoría |
| 6 | Espacio de trabajo de la auditoría | `/audits/{id}` (pestañas) |
| 7 | Registrar riesgos (matriz 5×5 con cálculo de nivel) | `/risks/create?audit_id={id}` |
| 8 | Gestionar criterios y controles | `/criteria`, pestaña *Criterios* del espacio de trabajo |
| 9 | Cargar evidencias documentales | `/evidence/create?audit_id={id}` |
| 10 | Visualizar, organizar y clasificar evidencias | `/evidence`, `/evidence/{id}` |
| 11 | Ejecutar análisis asistido por IA | Botón *Analizar con IA* en riesgo, evidencia o auditoría; `/ai` |
| 12 | Análisis preliminar (riesgos, evidencias, relaciones) | `/ai/analyses/{id}` |
| 13 | El auditor revisa las recomendaciones | `/ai/analyses/{id}` |
| 14 | Aceptar, modificar o rechazar cada sugerencia | Acciones por sugerencia |
| 15 | Registro de la decisión | Historial de revisión del análisis y `/traceability` |
| 16 | Relaciones riesgo–criterio–evidencia | Pestaña *Relaciones*, detalle de riesgo y evidencia |
| 17 | Estado de avance (progreso calculado y desglosado) | Encabezado y resumen del espacio de trabajo |
| 18 | Vista consolidada de resultados preliminares | `/audits/{id}/report` |
| 19 | Trazabilidad de las actividades | `/traceability` (filtros y verificación de integridad) |

Sugerencia para la demostración de seguridad de IA: abrir el análisis de la evidencia **EV-005** (reporte de escaneo). El documento contiene una instrucción maliciosa dirigida a sistemas de IA; el agente la reporta como observación de severidad *warning* y no la ejecuta.

## Limitaciones

- **El modo demo no es un modelo de IA.** Es un motor determinista basado en reglas y coincidencia léxica; sus resultados son coherentes con los datos, pero no interpretan el contenido semánticamente.
- **No hay indicador de confianza.** No se presenta porque no existe una metodología validada para calcularlo (`confidence_indicator = null`).
- **RAG híbrido sin embeddings semánticos.** Desde la Fase 2 la recuperación combina una estrategia léxica (BM25 simplificado) y una vectorial mediante Reciprocal Rank Fusion. La vectorización incluida es local por *hashing* de n-gramas: capta variaciones morfológicas pero no es semántica. Un proveedor de embeddings semánticos puede incorporarse implementando `EmbeddingProviderInterface`. La evaluación comparativa está en [docs/fase2.md](docs/fase2.md).
- **Extracción de texto limitada.** TXT, CSV, DOCX y XLSX. La extracción de PDF es básica (flujos FlateDecode con operadores Tj/TJ) y falla con PDF escaneados o con codificaciones complejas. El OCR de imágenes (PNG/JPG) requiere instalar Tesseract y configurar `OCR_PROVIDER=tesseract`; sin él, las imágenes se registran sin texto. El análisis declara estas situaciones como limitación.
- **Ejecución de análisis.** Desde la Fase 2 los análisis se encolan y se ejecutan en una petición separada con progreso real; el worker `php bin/console ai:work --loop` completa los que no ejecutó el navegador. No hay un gestor de colas externo (los trabajos viven en la tabla `ai_analyses`).
- **Reportes.** El reporte preliminar se exporta a PDF con un generador propio (fuentes estándar Helvetica, sin imágenes ni gráficos incrustados).
- **Normas protegidas.** Para normas ISO/IEC solo se registran identificadores, títulos de referencia y descripciones propias parafraseadas, no el texto normativo.
- **Antivirus.** No hay análisis antimalware de los archivos cargados (se mitiga con lista blanca, firmas, rechazo de macros y almacenamiento no ejecutable).
- **Usuario de base de datos.** El `.env` local de XAMPP usa `root`. En cualquier entorno distinto del local debe usarse un usuario dedicado con privilegios mínimos (ver [docs/security.md](docs/security.md)).
- **Equipos.** Las organizaciones auditadas son un catálogo propio desde la Fase 2; los equipos de auditoría se gestionan por auditoría (miembros) y no existen como entidad independiente.
- **Archivos eliminados.** La eliminación de evidencias es lógica: el archivo se conserva y no hay un proceso automático de purga por retención.

## Documentación adicional

- [docs/architecture/README.md](docs/architecture/README.md): arquitectura y diagramas (Mermaid)
- [docs/database.md](docs/database.md): modelo de datos
- [docs/agents.md](docs/agents.md): agentes de IA y orquestador
- [docs/security.md](docs/security.md): controles de seguridad
- [docs/testing.md](docs/testing.md): plan y resultados de pruebas
- [docs/fase2.md](docs/fase2.md): evolución de la Fase 2 (análisis asíncronos, PDF, organizaciones, RAG híbrido, OCR)
- [docs/usability-kit.md](docs/usability-kit.md): guion, cuestionario SUS y hoja de tabulación para las pruebas con participantes
