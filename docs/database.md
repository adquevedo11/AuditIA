# Modelo de datos de AuditIA

Motor: **MySQL 8.x / MariaDB 10.4+**, InnoDB, `utf8mb4_unicode_ci`. El esquema se definió antes de implementar los módulos y está versionado en [database/migrations/](../database/migrations/). El diagrama entidad–relación está en [architecture/README.md](architecture/README.md#226-diagrama-entidad-relación).

Principios aplicados:

- Claves primarias sustitutas (`AUTO_INCREMENT`) y códigos de negocio únicos (`code`) con alcance explícito (global o por auditoría).
- Claves foráneas en todas las relaciones, con `ON DELETE` deliberado (`RESTRICT` para datos de auditoría, `CASCADE` en tablas dependientes, `SET NULL` para referencias de autoría).
- Estados como `ENUM` coincidentes con las máquinas de estado de [app/Models/](../app/Models/); las transiciones se controlan en los servicios.
- Restricciones `CHECK` para invariantes (fechas, rango de probabilidad e impacto, `score = probability × impact`, bandas 1–25).
- Eliminación lógica (`deleted_at`) en auditorías, riesgos, evidencias y criterios para preservar la trazabilidad.
- Indicador `is_demo` para identificar los datos de prueba.
- Sesión SQL estricta (`STRICT_ALL_TABLES, NO_ZERO_DATE`) y *prepared statements* reales ([app/Core/Database.php](../app/Core/Database.php)).

## Migraciones

| Archivo | Contenido |
|---|---|
| `001_identity_and_config.sql` | `roles`, `permissions`, `role_permissions`, `users`, `login_attempts`, `settings` |
| `002_knowledge_and_criteria.sql` | `knowledge_sources`, `criteria`, `knowledge_chunks` |
| `003_audits_risks_evidence.sql` | `audits`, `audit_members`, `audit_criteria`, `risk_scale_levels`, `risk_levels`, `risks`, `evidence` |
| `004_ai_layer.sql` | `ai_agents`, `ai_analyses`, `ai_analysis_references`, `ai_suggestions`, `ai_reviews` |
| `005_relations_and_log.sql` | `risk_criteria`, `risk_evidence`, `evidence_criteria`, `activity_logs` |
| `006_log_immutability_triggers.sql` | Triggers que impiden `UPDATE`/`DELETE` en `activity_logs` y `UPDATE` en `ai_reviews` |

[database/Migrator.php](../database/Migrator.php) crea la base de datos si no existe, registra cada archivo aplicado en la tabla `migrations` y no vuelve a ejecutarlo. Comandos: `php bin/console migrate | seed | fresh [--force] | status`.

## Tablas

### Identidad, RBAC y configuración

| Tabla | Propósito | Columnas clave | Índices / restricciones |
|---|---|---|---|
| `roles` | Roles (admin, auditor, reviewer) | `slug`, `name`, `description` | `UNIQUE(slug)` |
| `permissions` | Permisos granulares por módulo (25) | `slug` (p. ej. `ai.review`), `module` | `UNIQUE(slug)` |
| `role_permissions` | Asignación rol ↔ permiso | `role_id`, `permission_id` | PK compuesta; FKs `CASCADE` |
| `users` | Cuentas de usuario | `role_id`, `email`, `password_hash` (Argon2id/bcrypt), `status` (`active`/`inactive`/`locked`), `last_login_at`, `password_changed_at`, `is_demo` | `UNIQUE(email)`, `idx_users_status`, FK a `roles` |
| `login_attempts` | Protección contra fuerza bruta | `identifier_hash` (SHA-256 del correo normalizado, no se guarda el correo), `ip_address`, `success`, `attempted_at` | `(identifier_hash, attempted_at)`, `(ip_address, attempted_at)` |
| `settings` | Parámetros de plataforma (nombre, límite de carga, aviso de reporte...) | `setting_key`, `setting_value`, `value_type`, `is_editable`, `updated_by` | `UNIQUE(setting_key)`; `human_review_required` no editable |

### Base de conocimiento y criterios

| Tabla | Propósito | Columnas clave | Índices / restricciones |
|---|---|---|---|
| `knowledge_sources` | Fuentes de referencia (normas, marcos, políticas, procedimientos) | `code`, `source_type`, `version`, `publisher`, `reference_location`, `license_note`, `status` | `UNIQUE(code)`, `(source_type, status)` |
| `criteria` | Catálogo de criterios, requisitos y controles | `source_id`, `code`, `criterion_type`, `version`, `reference`, `section`, `category`, `status`, `notes` | `UNIQUE(source_id, code)`; FK a fuente `RESTRICT` |
| `knowledge_chunks` | Fragmentos autorizados para RAG | `source_id`, `criterion_id`, `chunk_index`, `section`, `content`, `keywords`, `content_hash`, `token_count`, `embedding_ref` (reservado) | `UNIQUE(source_id, content_hash)` (sin duplicados), `FULLTEXT(content, keywords)` preparado para búsqueda nativa |

No se almacenan textos completos de normas protegidas. Las fuentes ISO/IEC del seeder contienen descripciones propias parafraseadas y una nota de licencia.

### Auditorías, riesgos y evidencias

| Tabla | Propósito | Columnas clave | Índices / restricciones |
|---|---|---|---|
| `audits` | Auditoría y su planificación | `code`, `name`, `auditee_organization`, `objective`, `scope`, `audit_type`, `start_date`, `end_date`, `responsible_id`, `status`, `reference_notes`, `created_by`, `deleted_at` | `UNIQUE(code)`, `CHECK(end_date >= start_date)`, `(status, deleted_at)`, `(responsible_id)` |
| `audit_members` | Equipo asignado: base de la autorización por recurso | `audit_id`, `user_id`, `member_role` (`lead`/`auditor`/`reviewer`/`observer`) | PK compuesta; `idx_am_user` |
| `audit_criteria` | Criterio ↔ Auditoría (criterios de referencia) | `audit_id`, `criterion_id`, `notes`, `added_by` | PK compuesta; FK a criterio `RESTRICT` |
| `risk_scale_levels` | Escalas de probabilidad e impacto (1–5) | `dimension`, `value`, `label`, `description` | `UNIQUE(dimension, value)`, `CHECK(value 1..5)` |
| `risk_levels` | Bandas de nivel sobre el valor P×I | `code`, `label`, `min_score`, `max_score`, `color` | `UNIQUE(code)`, `CHECK(1 ≤ min ≤ max ≤ 25)` |
| `risks` | Riesgos de una auditoría | `audit_id`, `code`, `category`, `asset_process`, `threat`, `vulnerability`, `consequence`, `probability`, `impact`, `score`, `risk_level_id`, `treatment`, `treatment_plan`, `responsible_id`, `risk_owner`, `status`, `identified_at` | `UNIQUE(audit_id, code)`, `CHECK(probability/impact 1..5)`, `CHECK(score = probability * impact)`, `(audit_id, status, deleted_at)` |
| `evidence` | Evidencias (archivo, texto o enlace) | `audit_id`, `code`, `evidence_type`, `source_origin`, `obtained_at`, `storage_name` (aleatorio), `original_name` (solo metadato), `mime_type`, `file_size`, `file_hash` (SHA-256), `external_url`, `text_content`, `extracted_text`, `extraction_status`, `classification`, `status` | `UNIQUE(audit_id, code)`, `UNIQUE(storage_name)`, `(audit_id, status, deleted_at)` |

El nivel de riesgo nunca se asigna manualmente: [app/Services/RiskMatrixService.php](../app/Services/RiskMatrixService.php) calcula `score` y la banda correspondiente, y la BD comprueba la coherencia del valor con el `CHECK`. Las bandas se configuran desde *Configuración*, con validación de cobertura 1–25 contigua y sin solapes. Valores iniciales: Bajo 1–4, Moderado 5–9, Alto 10–15, Crítico 16–25.

### Relaciones entre riesgos, evidencias y criterios

| Tabla | Relación | Tipos (`relation_type`) |
|---|---|---|
| `risk_criteria` | Riesgo ↔ Criterio | `applicable_control`, `requirement`, `related` |
| `risk_evidence` | Riesgo ↔ Evidencia | `supports`, `contradicts`, `partial`, `context` |
| `evidence_criteria` | Evidencia ↔ Criterio | `demonstrates`, `partially_demonstrates`, `related` |

Columnas comunes: `origin` (`manual` / `ai_suggested`), `status` (`suggested`, `accepted`, `modified`, `rejected`, `validated`), `rationale`, `analysis_id` (FK opcional al análisis que la originó), `created_by`, `reviewed_by`, `reviewed_at`. Cada tabla tiene `UNIQUE` sobre el par, de modo que no hay relaciones duplicadas.

**Decisión de diseño: tablas de enlace estrictas en lugar de una tabla polimórfica.** El modelo conceptual (`tipo_origen, id_origen, tipo_destino, id_destino`) impide declarar claves foráneas: la BD no podría garantizar que el elemento exista ni evitar registros huérfanos. Con tres tablas, cada extremo tiene su FK real y la eliminación en cascada es coherente. La regla de que ambos extremos pertenezcan a la misma auditoría se valida en [app/Services/RelationService.php](../app/Services/RelationService.php). [app/Repositories/RelationRepository.php](../app/Repositories/RelationRepository.php) ofrece una interfaz común (lista blanca de tablas, consulta unificada con `UNION ALL`). La "relación validada por auditor" se representa con `status = validated` combinado con cualquier origen.

### Capa de IA

| Tabla | Propósito | Columnas clave | Índices / restricciones |
|---|---|---|---|
| `ai_agents` | Registro operativo de agentes (la lógica y el prompt versionado viven en código) | `slug`, `name`, `agent_type`, `target_type`, `version`, `status`, `config` | `UNIQUE(slug)` |
| `ai_analyses` | Cada ejecución de análisis | `uuid`, `audit_id`, `agent_id`, `analysis_type`, `target_type`, `target_id`, `status`, `execution_mode` (`demo`/`live`), `provider`, `model`, `agent_version`, `input_snapshot` (minimizado, sin textos completos), `result` (JSON validado), `error_code`, `error_message`, `attempts`, `duration_ms`, `tokens_in`, `tokens_out`, `parent_id` (reanálisis), `requested_by`, `reviewed_by`, `reviewed_at`, `started_at`, `completed_at` | `UNIQUE(uuid)`, `(target_type, target_id)`, `(audit_id, status)`, `(requested_by, created_at)` (límite de uso) |
| `ai_analysis_references` | Trazabilidad contextual: qué se recuperó y qué se citó | `analysis_id`, `source_id`, `criterion_id`, `chunk_id`, `reference_label`, `source_version`, `fragment`, `relevance_score`, `cited_by_agent`, `retrieved_at` | FK `CASCADE` al análisis, `SET NULL` a fuente/criterio/fragmento |
| `ai_suggestions` | Sugerencias accionables decididas una a una | `analysis_id`, `suggestion_type` (`relationship`, `recommendation`, ...), `title`, `detail`, `payload`, `status` (`pending`/`accepted`/`modified`/`rejected`), `auditor_note`, `modified_payload`, `decided_by`, `decided_at` | `(analysis_id, status)` |
| `ai_reviews` | Registro de decisiones del auditor | `analysis_id`, `suggestion_id`, `user_id`, `action` (`accept`, `modify`, `reject`, `comment`, `mark_reviewed`, `rerun`), `element_label`, `previous_state`, `new_state`, `comment`, `created_at` | Trigger: no admite `UPDATE` |

### Trazabilidad

| Tabla | Propósito | Columnas clave |
|---|---|---|
| `activity_logs` | Audit log centralizado | `user_id`, `action` (p. ej. `risk.status_changed`), `entity_type`, `entity_id`, `audit_id`, `result` (`success`/`failure`/`denied`), `ip_address`, `user_agent`, `metadata` (JSON saneado), `prev_hash`, `hash`, `created_at` |

Índices: `(entity_type, entity_id)`, `(audit_id, created_at)`, `(user_id, created_at)`, `(action, created_at)`.

**Inmutabilidad.** Los triggers `trg_activity_logs_no_update` y `trg_activity_logs_no_delete` lanzan `SIGNAL SQLSTATE '45000'` ante cualquier modificación. La interfaz no ofrece edición.

**Cadena de hashes.** [app/Services/AuditLogService.php](../app/Services/AuditLogService.php) calcula para cada evento:

```
hash = SHA-256(prev_hash | user_id | action | entity_type | entity_id | audit_id | result | metadata_canónico | created_at)
```

El primer evento usa `prev_hash = 0…0` (64 ceros). La inserción se serializa con `SELECT … FOR UPDATE` sobre el último hash dentro de una transacción. `verifyChain()` recalcula toda la cadena por lotes y señala el primer `id` alterado. Así se detecta tanto la modificación de un evento como la eliminación o inserción intermedia (por ejemplo, por un DBA con privilegios que deshabilite los triggers). Los metadatos se canonicalizan (decodificar y volver a codificar el JSON) porque MySQL/MariaDB pueden reformatear el JSON al almacenarlo. Antes de registrar se eliminan claves sensibles (`password`, `token`, `secret`, `api_key`, `csrf`, contenido documental) y se truncan los textos a 300 caracteres.

## Seeders

Ejecutados por [database/seeders/DatabaseSeeder.php](../database/seeders/DatabaseSeeder.php). Si la tabla `users` ya tiene datos no hacen nada; para recrear se usa `fresh`.

| Seeder | Carga |
|---|---|
| `CatalogSeeder` | 25 permisos, 3 roles con sus permisos, configuración inicial, escalas 5×5, bandas de nivel y sincronización de `ai_agents` desde `AgentRegistry` |
| `UsersSeeder` | 4 usuarios ficticios `@auditia.test` (contraseña de `DEMO_USER_PASSWORD` o generada) |
| `KnowledgeSeeder` | 8 fuentes (ISO/IEC 27001, 27002, 19011, 31000, 27005, NIST CSF 2.0, política y procedimiento ficticios), 21 criterios con descripciones propias y fragmentos autorizados |
| `DemoScenarioSeeder` | 3 auditorías, riesgos, 6 evidencias (con archivos generados), relaciones manuales, 4 análisis ejecutados por el orquestador en modo demo y decisiones de revisión. Usa los **mismos servicios** que la interfaz, de modo que todo queda en la trazabilidad |

## Preparado para ampliaciones

- **Organizaciones y equipos:** `auditee_organization` es texto; puede sustituirse por una FK a una futura tabla `organizations`. `audit_members.member_role` ya distingue roles dentro de la auditoría.
- **Control de acceso granular:** el RBAC está normalizado (`permissions`, `role_permissions`) y admite nuevos roles sin cambios de esquema.
- **Agentes y proveedores adicionales:** `ai_agents` y `ai_analyses.provider/model` son genéricos.
- **RAG vectorial:** `knowledge_chunks.embedding_ref` y el índice `FULLTEXT`.
- **Versionado y gestión documental:** `evidence.file_hash` y `knowledge_chunks.content_hash` permiten detectar versiones.
- **Evaluación de agentes:** `ai_suggestions` y `ai_reviews` registran la tasa de aceptación, modificación y rechazo por agente y versión.

## Cambios de la Fase 2

| Migración | Cambio | Motivo |
|---|---|---|
| `007_async_analysis_progress.sql` | `ai_analyses.progress` (JSON), `current_step` e índice `(status, created_at)` | Ejecución asíncrona con progreso real por pasos y consulta del worker |
| `008_organizations.sql` | Tabla `organizations` (nombre e identificador únicos), FK `audits.organization_id` con `ON DELETE RESTRICT`, conversión de datos existentes y permisos `organizations.view/manage` | Catálogo de organizaciones auditadas con integridad referencial. `audits.auditee_organization` se conserva como instantánea histórica del nombre |
| `009_chunk_embeddings.sql` | `knowledge_chunks.embedding` (JSON) y `embedding_model` | Recuperación vectorial e híbrida; el modelo permite detectar vectores obsoletos (`rag:reindex`) |
| `010_evidence_extraction_method.sql` | `evidence.extraction_method` (`native`, `ocr`, `manual`, `none`) | Distinguir el texto reconocido por OCR, que puede contener errores |

El `CatalogSeeder` usa `INSERT IGNORE` para los permisos, de modo que una base nueva (migraciones + seeder) y una base existente actualizada con `migrate` terminan con el mismo catálogo RBAC.
