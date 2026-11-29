# Arquitectura de AuditIA (Fase 1)

Este documento describe la arquitectura **realmente implementada** en el prototipo. Los diagramas usan Mermaid y se pueden ver en GitHub, VS Code (con extensión Mermaid) o en https://mermaid.live.

| # | Diagrama | Sección |
|---|---|---|
| 22.1 | Arquitectura de alto nivel | [Alto nivel](#221-arquitectura-de-alto-nivel) |
| 22.2 | Arquitectura MVC | [MVC](#222-arquitectura-mvc) |
| 22.3 | Arquitectura de agentes | [Agentes](#223-arquitectura-de-agentes) |
| 22.4 | Recuperación contextual (RAG) | [RAG](#224-diagrama-rag) |
| 22.5 | Despliegue | [Despliegue](#225-diagrama-de-despliegue) |
| 22.6 | Entidad–relación | [ER](#226-diagrama-entidad-relación) |
| 22.7 | Secuencia del análisis de evidencia | [Secuencia](#227-diagrama-de-secuencia-análisis-de-evidencia) |
| 22.8 | Flujo de auditoría | [Flujo](#228-diagrama-de-flujo-de-auditoría) |
| 22.9 | Seguridad transversal | [Seguridad](#229-diagrama-de-seguridad) |

## Decisiones arquitectónicas principales

| Decisión | Justificación |
|---|---|
| MVC propio sin framework ni dependencias PHP de terceros | El entorno objetivo (XAMPP, PHP 8.0, sin Composer) y el propósito académico: cada control de seguridad es visible y auditable en el código. |
| Front controller único ([public/index.php](../../public/index.php)) y raíz redirigida a `public/` | Ningún archivo interno es accesible por HTTP. |
| Contenedor con autowiring ([app/Core/Container.php](../../app/Core/Container.php)) | Dependencias explícitas por constructor y servicios sin estado. |
| Lógica de negocio en `Services`, persistencia en `Repositories` | Los controladores solo coordinan; las vistas solo presentan. |
| Autorización en dos niveles: RBAC por ruta + `AccessPolicy` por recurso | Ocultar botones no es un control; cada operación se verifica en el backend. |
| Tablas de enlace estrictas para relaciones (en lugar de polimórficas) | Integridad referencial garantizada por la BD (ver [database.md](../database.md)). |
| Capa de IA desacoplada mediante contratos (`AIProviderInterface`, `RetrieverInterface`, `AgentInterface`) | Permite cambiar de proveedor, de estrategia RAG o añadir agentes sin tocar los módulos funcionales. |
| Resultados de IA como propuestas con estado `pending_review` | La revisión humana forma parte de la lógica del sistema, no es opcional. |
| Trazabilidad de solo inserción y encadenada con hashes | Evidencia de integridad ante manipulación del registro. |

## Componentes por capa

| Capa | Componentes (rutas) |
|---|---|
| Núcleo | `Application`, `Router`, `Request`, `Response`, `Container`, `Config`, `Env`, `Session`, `View`, `Database`, `ErrorHandler`, `Logger` ([app/Core/](../../app/Core/)) |
| Middleware | `SecurityHeadersMiddleware`, `CsrfMiddleware`, `AuthMiddleware`, `GuestMiddleware`, `PermissionMiddleware` ([app/Middleware/](../../app/Middleware/)) |
| Seguridad | `Auth`, `AccessPolicy`, `Csrf`, `PasswordPolicy`, `LoginThrottle`, `UploadValidator` ([app/Security/](../../app/Security/)) |
| Servicios | `AuditService`, `RiskService`, `RiskMatrixService`, `EvidenceService`, `FileStorageService`, `TextExtractionService`, `CriterionService`, `KnowledgeService`, `RelationService`, `ReviewService`, `ProgressService`, `DashboardService`, `ReportService`, `NotificationService`, `SettingsService`, `AuthService`, `AuditLogService` ([app/Services/](../../app/Services/)) |
| Repositorios | `Audit`, `Risk`, `Evidence`, `Criterion`, `Source`, `Chunk`, `Relation`, `Analysis`, `Agent`, `User`, `Setting`, `RiskMatrix`, `ActivityLog` ([app/Repositories/](../../app/Repositories/)) |
| Dominio | Máquinas de estado `AuditStatus`, `RiskStatus`, `EvidenceStatus`, `AnalysisStatus`, `SuggestionStatus`, `RelationStatus` y `Catalog` ([app/Models/](../../app/Models/)) |
| IA | `Orchestrator`, `AgentRegistry`, `ContextBuilder`, `AnalysisContext`, `KeywordRetriever`, `TextAnalyzer`, `PromptGuard`, `ResponseValidator`, `ProviderFactory`, `DemoProvider`, `AnthropicProvider` ([app/AI/](../../app/AI/)) |
| Agentes | `RiskAnalysisAgent`, `EvidenceAnalysisAgent`, `CorrelationAgent`, `ConsolidationAgent` ([app/Agents/](../../app/Agents/)) |

---

## 22.1 Arquitectura de alto nivel

```mermaid
flowchart LR
    U([Auditor / Revisor / Administrador]) -->|HTTPS| FE

    subgraph FE[Frontend]
        V[Vistas PHP + HTML5 semántico]
        JS[JS propio: modales, toasts,<br/>cálculo de matriz, gráficos]
        LIB[Chart.js + Lucide<br/>servidos localmente]
    end

    FE -->|peticiones GET/POST + token CSRF| BE

    subgraph BE[Backend PHP — MVC]
        FC[public/index.php<br/>front controller]
        MW[Middleware<br/>cabeceras · CSRF · auth · RBAC]
        C[Controladores]
        S[Servicios de negocio]
        R[Repositorios PDO]
        SEC[Seguridad<br/>Auth · AccessPolicy · UploadValidator]
        LOG[AuditLogService<br/>trazabilidad encadenada]
        FC --> MW --> C --> S --> R
        S --> SEC
        S --> LOG
    end

    subgraph AI[Capa de IA desacoplada]
        ORQ[Orchestrator]
        AG[Agentes especializados]
        CTX[ContextBuilder + PromptGuard]
        RAG[KeywordRetriever]
        VAL[ResponseValidator]
        PF[ProviderFactory]
        ORQ --> AG
        ORQ --> CTX --> RAG
        ORQ --> PF
        ORQ --> VAL
    end

    S --> ORQ
    R --> DB[(MySQL / MariaDB<br/>InnoDB utf8mb4)]
    RAG --> KB[(Base de conocimiento<br/>knowledge_sources · criteria · knowledge_chunks)]
    KB -.-> DB
    S --> FS[[storage/uploads<br/>fuera de public/]]
    PF --> DEMO[DemoProvider<br/>simulación determinista]
    PF -->|HTTPS · API key en .env| EXT[Proveedor de IA<br/>Claude Messages API]
```

## 22.2 Arquitectura MVC

```mermaid
flowchart TB
    REQ[Petición HTTP] --> FC[public/index.php]
    FC --> APP[Application::handleHttp<br/>Session::start · buildRouter]
    APP --> RT[Router::dispatch<br/>rutas en routes/web.php]
    RT --> MWG[Middleware global<br/>SecurityHeaders → Csrf]
    MWG --> MWR[Middleware de ruta<br/>auth → can:permiso]
    MWR --> CTRL[Controller<br/>recibe · valida · coordina]
    CTRL --> VALI[Validator<br/>lista blanca de campos]
    CTRL --> SRV[Service<br/>reglas de negocio · transacciones<br/>AccessPolicy · trazabilidad]
    SRV --> MOD[Models<br/>máquinas de estado y catálogos]
    SRV --> REPO[Repository<br/>SQL parametrizado]
    REPO --> PDO[Database PDO<br/>prepares reales]
    PDO --> DB[(MySQL / MariaDB)]
    CTRL --> VIEW[View::render<br/>layouts + componentes + escape e]
    VIEW --> RESP[Response<br/>+ cabeceras de seguridad]
    CTRL -. excepciones .-> EH[ErrorHandler<br/>ValidationException → volver con errores<br/>BusinessRuleException → mensaje<br/>HttpException → página 403/404/429<br/>otras → 500 con referencia, log técnico]
    EH --> RESP
```

## 22.3 Arquitectura de agentes

```mermaid
flowchart TB
    AUD([Auditor]) -->|POST /ai/run · permiso ai.run| CTRL[AIController]
    CTRL --> ORQ

    subgraph ORQ[Orchestrator]
        direction TB
        O1[1. AgentRegistry::getActive<br/>agente activo en ai_agents]
        O2[2. Resolver auditoría del objetivo<br/>AccessPolicy::authorizeAuditWritable]
        O3[3. Límite de análisis por usuario]
        O4[4. Registrar análisis: pending → running]
        O5[5. ContextBuilder: contexto mínimo + RAG]
        O6[6. Proveedor: generate]
        O7[7. ResponseValidator]
        O8[8. Persistir resultado, referencias y sugerencias<br/>estado pending_review]
        O1 --> O2 --> O3 --> O4 --> O5 --> O6 --> O7 --> O8
    end

    O1 --- REG[AgentRegistry]
    REG --> A1[RiskAnalysisAgent<br/>risk_analyst · objetivo: riesgo]
    REG --> A2[EvidenceAnalysisAgent<br/>evidence_analyst · objetivo: evidencia]
    REG --> A3[CorrelationAgent<br/>correlation_analyst · objetivo: auditoría]
    REG --> A4[ConsolidationAgent<br/>consolidation_assistant · objetivo: auditoría]

    O5 --> CTX[(Contexto autorizado<br/>auditoría · riesgos · evidencias · criterios<br/>relaciones existentes · referencias REF-n)]
    O5 --> FUEN[(Fuentes: knowledge_chunks + fichas de criterios)]
    O6 --> PROV{AI_PROVIDER}
    PROV -->|demo| SIM[DemoProvider → agent.simulate]
    PROV -->|anthropic| LLM[AnthropicProvider → Messages API<br/>JSON Schema forzado]

    O8 --> SUG[(ai_suggestions · ai_analysis_references)]
    SUG --> HUM{{Supervisión humana<br/>aceptar · modificar · rechazar<br/>comentar · marcar revisado · reanalizar}}
    HUM -->|ReviewService| REL[(Relaciones con origen ai_suggested)]
    HUM --> REV[(ai_reviews + activity_logs)]

    classDef none fill:#fff,stroke:#999,stroke-dasharray: 4 3
    NOTOOLS[Agentes SIN herramientas:<br/>no ejecutan código ni comandos,<br/>no acceden a archivos, red ni BD,<br/>no escriben datos]:::none
    A1 -.-> NOTOOLS
```

## 22.4 Diagrama RAG

```mermaid
flowchart LR
    subgraph ING[Preparación — KnowledgeService]
        F1[Registrar fuente<br/>tipo · versión · referencia · nota de licencia] --> F2[Contenido autorizado<br/>fragmentos propios o internos]
        F2 --> F3[Fragmentación<br/>120 palabras, solapamiento 20]
        F3 --> F4[Metadatos<br/>criterio · sección · SHA-256 · palabras clave]
        F4 --> KC[(knowledge_chunks)]
        CR[(criteria<br/>código · nombre · descripción propia)]
    end

    subgraph RET[Recuperación — KeywordRetriever]
        Q[Consulta desde el elemento analizado<br/>nombre, descripción, amenaza, vulnerabilidad<br/>o primeros 3.000 caracteres de la evidencia]
        Q --> T[TextAnalyzer<br/>normalización · stopwords · raíz]
        FM[Filtro por metadatos<br/>fuentes activas · criterios vigentes] --> CAND[Candidatos<br/>fragmentos + fichas de criterios]
        KC --> FM
        CR --> FM
        T --> SC[Puntuación tipo BM25<br/>idf · normalización por longitud<br/>≥ 2 términos comunes<br/>refuerzo ×1,25 a criterios de la auditoría]
        CAND --> SC
        SC --> TOP[Top-N diversificado<br/>1 fragmento por criterio · REF-1..REF-n]
    end

    TOP --> CTX[Contexto del agente<br/>referencias con etiqueta y versión]
    CTX --> AG[Agente]
    AG --> MOD[Modelo o motor demo]
    MOD --> RESP[Respuesta JSON]
    RESP --> VAL[ResponseValidator<br/>descarta REF no recuperadas]
    VAL --> TR[(ai_analysis_references<br/>fuente · versión · criterio · fragmento<br/>puntuación · cited_by_agent · fecha)]
```

Extensión prevista: implementar `RetrieverInterface` con embeddings o recuperación híbrida; `knowledge_chunks.embedding_ref` está reservado para referenciar el vector externo.

## 22.5 Diagrama de despliegue

```mermaid
flowchart LR
    subgraph CL[Equipo del usuario]
        BR[Navegador<br/>CSP · cookies HttpOnly/SameSite]
    end

    subgraph SRV[Servidor de aplicación — XAMPP / Linux]
        AP[Apache 2.4 + mod_rewrite<br/>.htaccess: raíz → public/<br/>bloqueo de ocultos y PHP salvo index.php]
        PHP[PHP 8.x<br/>AuditIA MVC]
        ST[[storage/<br/>uploads · logs · processed<br/>Require all denied]]
        ENV[[.env<br/>secretos fuera del repositorio]]
        AP --> PHP
        PHP --> ST
        PHP --> ENV
    end

    subgraph DBS[Servidor de BD]
        MY[(MySQL 8 / MariaDB 10.4<br/>usuario dedicado · triggers de inmutabilidad)]
    end

    subgraph EXT[Servicio externo opcional]
        API[Claude Messages API<br/>api.anthropic.com]
    end

    BR -->|HTTPS 443<br/>HTTP solo en local| AP
    PHP -->|PDO TCP 3306| MY
    PHP -->|HTTPS · cURL · TLS verificado<br/>solo si AI_PROVIDER=anthropic| API
```

## 22.6 Diagrama entidad–relación

Tablas reales definidas en [database/migrations/](../../database/migrations/). Atributos abreviados a las columnas clave; detalle en [database.md](../database.md).

```mermaid
erDiagram
    roles ||--o{ users : "asigna"
    roles ||--o{ role_permissions : ""
    permissions ||--o{ role_permissions : ""
    users ||--o{ settings : "updated_by"

    users ||--o{ audits : "responsable / creador"
    audits ||--o{ audit_members : "equipo"
    users ||--o{ audit_members : ""
    audits ||--o{ audit_criteria : "criterios de referencia"
    criteria ||--o{ audit_criteria : ""

    knowledge_sources ||--o{ criteria : "fuente"
    knowledge_sources ||--o{ knowledge_chunks : "fragmentos"
    criteria ||--o{ knowledge_chunks : "asociado a"

    audits ||--o{ risks : "contiene"
    risk_levels ||--o{ risks : "nivel derivado"
    audits ||--o{ evidence : "contiene"
    users ||--o{ risks : "responsable"
    users ||--o{ evidence : "responsable"

    risks ||--o{ risk_criteria : ""
    criteria ||--o{ risk_criteria : ""
    risks ||--o{ risk_evidence : ""
    evidence ||--o{ risk_evidence : ""
    evidence ||--o{ evidence_criteria : ""
    criteria ||--o{ evidence_criteria : ""

    ai_agents ||--o{ ai_analyses : "ejecuta"
    audits ||--o{ ai_analyses : ""
    ai_analyses ||--o{ ai_analyses : "reanálisis (parent_id)"
    users ||--o{ ai_analyses : "solicita / revisa"
    ai_analyses ||--o{ ai_analysis_references : "contexto recuperado"
    knowledge_sources ||--o{ ai_analysis_references : ""
    criteria ||--o{ ai_analysis_references : ""
    knowledge_chunks ||--o{ ai_analysis_references : ""
    ai_analyses ||--o{ ai_suggestions : "propone"
    ai_analyses ||--o{ ai_reviews : "decisiones"
    ai_suggestions ||--o{ ai_reviews : ""
    users ||--o{ ai_reviews : "decide"
    ai_analyses ||--o{ risk_criteria : "origen IA"
    ai_analyses ||--o{ risk_evidence : "origen IA"
    ai_analyses ||--o{ evidence_criteria : "origen IA"

    users ||--o{ activity_logs : "actor"

    users {
        int id PK
        smallint role_id FK
        varchar email UK
        varchar password_hash
        enum status
    }
    audits {
        int id PK
        varchar code UK
        varchar auditee_organization
        enum audit_type
        date start_date
        date end_date
        int responsible_id FK
        enum status
    }
    risks {
        int id PK
        int audit_id FK
        varchar code
        tinyint probability
        tinyint impact
        tinyint score
        smallint risk_level_id FK
        enum treatment
        enum status
    }
    risk_levels {
        smallint id PK
        varchar code UK
        tinyint min_score
        tinyint max_score
        char color
    }
    risk_scale_levels {
        smallint id PK
        enum dimension
        tinyint value
        varchar label
    }
    evidence {
        int id PK
        int audit_id FK
        varchar code
        enum evidence_type
        char storage_name UK
        char file_hash
        enum classification
        enum status
    }
    criteria {
        int id PK
        int source_id FK
        varchar code
        enum criterion_type
        enum status
    }
    knowledge_sources {
        int id PK
        varchar code UK
        enum source_type
        varchar version
        varchar license_note
    }
    knowledge_chunks {
        bigint id PK
        int source_id FK
        int criterion_id FK
        text content
        char content_hash
    }
    ai_analyses {
        int id PK
        char uuid UK
        int audit_id FK
        smallint agent_id FK
        enum target_type
        int target_id
        enum status
        enum execution_mode
        json result
    }
    ai_suggestions {
        int id PK
        int analysis_id FK
        enum suggestion_type
        json payload
        enum status
    }
    ai_reviews {
        int id PK
        int analysis_id FK
        int suggestion_id FK
        int user_id FK
        enum action
        varchar previous_state
        varchar new_state
    }
    activity_logs {
        bigint id PK
        int user_id FK
        varchar action
        varchar entity_type
        int entity_id
        int audit_id
        char prev_hash
        char hash
    }
    login_attempts {
        bigint id PK
        char identifier_hash
        varchar ip_address
        tinyint success
    }
```

`login_attempts` no tiene claves foráneas a propósito: almacena el SHA-256 del correo, no un usuario. La tabla técnica `migrations` la crea [database/Migrator.php](../../database/Migrator.php).

## 22.7 Diagrama de secuencia: análisis de evidencia

```mermaid
sequenceDiagram
    autonumber
    actor A as Auditor
    participant C as AIController
    participant O as Orchestrator
    participant G as AgentRegistry
    participant P as AccessPolicy
    participant B as ContextBuilder
    participant K as KeywordRetriever
    participant PG as PromptGuard
    participant F as ProviderFactory / Provider
    participant V as ResponseValidator
    participant R as AnalysisRepository
    participant L as AuditLogService
    actor RV as Auditor (revisión)

    A->>C: POST /ai/run (agent=evidence_analyst, target_id, _csrf)
    Note over C: Middleware: CSRF, auth, can:ai.run
    C->>O: run('evidence_analyst', evidenceId)
    O->>G: getActive(slug)
    G-->>O: agente + registro ai_agents (activo)
    O->>P: authorizeAuditWritable(auditoría de la evidencia)
    O->>O: límite de análisis por usuario (10 min)
    O->>R: insert(status=pending, modo, proveedor, versión)
    O->>L: ai.analysis.requested
    O->>R: update(status=running)
    O->>B: build(agente, evidenceId, modo)
    B->>PG: clean / redact (modo real con AI_REDACT_PII)
    B->>PG: detectInjection(texto extraído)
    B->>K: retrieve(consulta, boost criterios de la auditoría)
    K-->>B: REF-1..REF-n con términos coincidentes
    B-->>O: AnalysisContext (mínimo + notas de minimización)
    O->>PG: wrapUntrusted(contenido) vía agent.userPrompt
    O->>F: generate(agente, contexto, system, user)
    alt modo demo
        F-->>O: agent.simulate(contexto) (sin modelo)
    else proveedor real
        F->>F: POST Messages API (json_schema, reintentos 429/529/5xx)
        F-->>O: JSON + tokens
    end
    O->>V: validate(datos, contexto)
    V-->>O: normalizado (descarta REF y relaciones fuera de contexto,<br/>requires_human_review=true, confidence=null)
    O->>R: update(result, snapshot, pending_review) + referencias + sugerencias [transacción]
    O->>O: evidencia registered/pending_analysis → pending_review
    O->>L: ai.analysis.completed (o ai.analysis.failed)
    O-->>C: analysisId
    C-->>A: redirección a /ai/analyses/{id}
    RV->>C: POST /ai/suggestions/{id}/decide (accept | modify | reject)
    C->>R: ReviewService: sugerencia + ai_reviews (estado anterior/posterior)
    Note over C,R: accept/modify de una relación → RelationService::create(origin=ai_suggested)
    RV->>C: POST /ai/analyses/{id}/reviewed
    C->>R: pending_review → reviewed (requiere 0 sugerencias pendientes)
    C->>L: ai.analysis.reviewed
```

## 22.8 Diagrama de flujo de auditoría

```mermaid
flowchart TD
    S([Inicio]) --> CR[Crear auditoría<br/>código, objetivo, alcance, periodo,<br/>responsable, equipo, criterios]
    CR --> PL{{Estado: Planificación}}
    PL -->|iniciar| EJ{{En ejecución}}
    EJ --> RK[Registrar riesgos<br/>P × I → nivel por matriz 5×5]
    EJ --> EV[Cargar evidencias<br/>validación de archivo, SHA-256,<br/>extracción de texto]
    EJ --> CT[Asociar criterios y controles]
    RK --> AN[Análisis IA de riesgo]
    EV --> AN2[Análisis IA de evidencia]
    CT --> CO[Análisis de correlación<br/>de la auditoría]
    AN --> RV
    AN2 --> RV
    CO --> RV
    RV[Revisión humana<br/>aceptar · modificar · rechazar] --> RL[Relaciones riesgo–evidencia–criterio<br/>aceptadas / validadas]
    RL --> VA[Validación de riesgos y evidencias<br/>permiso de validación]
    VA --> CN[Consolidación preliminar<br/>agente de consolidación + reporte]
    CN --> ER{{En revisión}}
    ER -->|correcciones| EJ
    ER -->|sin análisis pendientes de revisión| FI{{Finalizada}}
    FI --> AR{{Archivada}}
    FI -->|reabrir| ER
    PL -->|cancelar| AR
```

Transiciones exactas en [app/Models/AuditStatus.php](../../app/Models/AuditStatus.php); los estados de riesgo, evidencia, análisis, sugerencia y relación están en las demás clases de [app/Models/](../../app/Models/).

## 22.9 Diagrama de seguridad

```mermaid
flowchart TB
    subgraph PER[Perímetro / transporte]
        H1[HTTPS + HSTS cuando hay TLS]
        H2[.htaccess: solo public/ expuesto,<br/>ocultos y PHP bloqueados, sin listados]
        H3[Cabeceras: CSP · X-Frame-Options DENY · nosniff<br/>Referrer-Policy · Permissions-Policy · COOP · no-store]
    end
    subgraph APPL[Aplicación]
        A1[Autenticación<br/>Argon2id · política de contraseñas · throttling correo/IP<br/>mensajes genéricos · hash ficticio anti-enumeración]
        A2[Sesión<br/>HttpOnly · SameSite · Secure · strict mode<br/>regeneración · expiración inactividad/absoluta]
        A3[CSRF en todo POST]
        A4[RBAC por ruta + AccessPolicy por recurso<br/>404 ante acceso ajeno · estados que bloquean escritura]
        A5[Validación central en servidor<br/>listas blancas · control de caracteres]
        A6[Escape contextual e · JSON no ejecutable]
        A7[Errores sin trazas/SQL/rutas · referencia + log redactado]
    end
    subgraph DATA[Datos]
        D1[PDO prepares reales · ORDER BY por lista blanca]
        D2[Uploads: extensión+MIME finfo+firma, sin macros,<br/>nombre aleatorio, fuera de public/, SHA-256 en descarga]
        D3[Clasificación restringida limita descarga]
        D4[Eliminación lógica · retención]
        D5[Secretos solo en .env · .env.example sin valores]
    end
    subgraph TRZ[Trazabilidad]
        T1[activity_logs de solo inserción · triggers]
        T2[Cadena SHA-256 prev_hash → hash · verificación]
        T3[Metadatos saneados: sin contraseñas, tokens ni contenido]
    end
    subgraph IA[Seguridad de IA]
        I1[Contenido documental = dato no confiable<br/>delimitado y neutralizado]
        I2[Detección de prompt injection → observación warning]
        I3[Minimización + redacción PII + envío de contenido opcional]
        I4[Salida JSON Schema · validación · anti-alucinación]
        I5[Agentes sin herramientas · revisión humana obligatoria]
        I6[Límite de análisis por usuario · timeouts · reintentos acotados]
    end
    PER --> APPL --> DATA
    APPL --> TRZ
    APPL --> IA
    IA --> TRZ
```

## Actualización Fase 2

Los diagramas anteriores describen la arquitectura base. La Fase 2 añadió estos componentes (detalle en [../fase2.md](../fase2.md)).

### Recuperación híbrida (RAG)

```mermaid
flowchart LR
    Q[Consulta del agente<br/>texto del riesgo o evidencia] --> KC[KnowledgeCandidates<br/>filtrado por metadatos]
    KC --> LEX[KeywordRetriever<br/>BM25 simplificado]
    KC --> VEC[VectorRetriever<br/>coseno]
    EMB[EmbeddingProviderInterface<br/>LocalHashEmbedding 512d] --> VEC
    IDX[(knowledge_chunks.embedding<br/>+ embedding_model)] --> VEC
    LEX --> RRF[HybridRetriever<br/>Reciprocal Rank Fusion k=60]
    VEC --> RRF
    RRF --> DIV[AbstractRetriever<br/>1 fragmento por criterio · REF-n]
    DIV --> CTX[ContextBuilder] --> AG[Agente]
    DIV --> REF[(ai_analysis_references)]
```

### Ejecución asíncrona de análisis

```mermaid
stateDiagram-v2
    [*] --> pending: queue() · permisos, estado, límite de uso
    pending --> running: claim() atómico (navegador o worker ai:work)
    running --> pending_review: validate → context → retrieval → generate → validate_output → persist
    running --> failed: error del proveedor / validación
    running --> failed: interrumpido > 5 min (recoverStale)
    pending_review --> reviewed: decisión humana de todas las sugerencias
```

### Entidades añadidas

```mermaid
erDiagram
    ORGANIZATIONS ||--o{ AUDITS : "auditada en"
    ORGANIZATIONS {
        int id PK
        varchar name UK
        varchar identifier UK
        varchar sector
        enum status
    }
    AUDITS {
        int organization_id FK
        varchar auditee_organization "instantánea histórica"
    }
    AI_ANALYSES {
        json progress "pasos de ejecución"
        varchar current_step
    }
    KNOWLEDGE_CHUNKS {
        json embedding
        varchar embedding_model
    }
    EVIDENCE {
        enum extraction_method "native, ocr, manual, none"
    }
```

### Servicios externos opcionales

```mermaid
flowchart LR
    EV[Evidencia PNG/JPG] --> TX[TextExtractionService]
    TX --> OCRI{OcrProviderInterface}
    OCRI -->|OCR_PROVIDER=tesseract| TES[TesseractOcr] --> PR[ProcessRunner<br/>sin shell · timeout] --> BIN[[tesseract.exe]]
    OCRI -->|por defecto| NUL[NullOcr<br/>sin texto, sin simulación]
    REP[ReportService] --> PDF[ReportPdfService] --> PDOC[PdfDocument<br/>PDF 1.4 propio]
```
