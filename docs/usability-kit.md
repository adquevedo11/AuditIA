# Kit de evaluación de usabilidad con participantes

Material para ejecutar las pruebas U-01…U-10 ([testing.md](testing.md), apartado 4) y el cuestionario SUS con 3–5 participantes (perfil: auditor, profesional de seguridad o estudiante de máster).

## 1. Preparación (antes de cada sesión)

1. Restaurar los datos: `php bin/console fresh --force`.
2. Abrir `http://localhost/AuditoIA/` en una ventana privada.
3. Entregar al participante las credenciales `auditor@auditia.test` y la contraseña de demostración.
4. Preparar cronómetro y una hoja de observación por participante (apartado 4).
5. Pedir consentimiento para tomar notas. No se graba la pantalla salvo autorización expresa y no se recogen datos personales: identificar a cada participante como P1, P2…

## 2. Guion del moderador

**Introducción (2 min):**

> «Vamos a evaluar la herramienta, no a usted. No hay respuestas incorrectas. Piense en voz alta mientras trabaja: diga qué busca, qué espera que ocurra y qué le sorprende. Puedo no responder algunas preguntas para no influir en su uso.»

**Tareas.** Leer cada tarea en voz alta, sin indicar dónde está la función. Registrar el tiempo, los clics aproximados, los errores y si necesitó ayuda.

| ID | Tarea leída al participante | Criterio de éxito |
|---|---|---|
| U-01 | «Encuentre la auditoría interna del SGSI 2026 y consulte sus riesgos críticos.» | Llega en ≤ 3 clics sin ayuda |
| U-02 | «Registre un riesgo nuevo en esa auditoría y explíqueme por qué tiene el nivel que muestra.» | Explica probabilidad × impacto |
| U-03 | «Cargue una evidencia (le facilito un archivo TXT) y relaciónela con el riesgo que acaba de crear.» | Completa sin errores repetidos |
| U-04 | «Ejecute un análisis asistido sobre esa evidencia. ¿Qué tipo de motor generó el resultado?» | Identifica el modo demostración |
| U-05 | «Abra el análisis de la evidencia EV-005. ¿Qué advierte el sistema sobre ese documento?» | Entiende que la instrucción maliciosa no se ejecutó |
| U-06 | «En ese análisis, acepte una sugerencia, modifique otra, rechace una tercera y cierre la revisión.» | Completa el flujo de revisión humana |
| U-07 | «¿Por qué la auditoría tiene el porcentaje de progreso que muestra?» | Menciona al menos 2 componentes |
| U-08 | «¿Quién aceptó la primera sugerencia y cuándo?» | Lo localiza en el registro de decisiones o en la trazabilidad |
| U-09 | (En móvil o con la ventana estrecha) «Consulte el riesgo R-001.» | Navega y lo consulta |
| U-10 | «Registre un riesgo usando solo el teclado.» | Completa con foco visible |

**Preguntas abiertas (5 min):**

1. ¿Qué tan claro le resultó distinguir lo que propuso la IA de lo que decidió usted?
2. ¿Confiaría en las sugerencias? ¿Qué necesitaría para confiar más o menos en ellas?
3. ¿Qué fue lo más confuso o lo que más tiempo le tomó?
4. ¿Qué echaría en falta para usarla en una auditoría real?

## 3. Cuestionario SUS (System Usability Scale)

Escala: 1 = Totalmente en desacuerdo … 5 = Totalmente de acuerdo.

| # | Afirmación | 1 | 2 | 3 | 4 | 5 |
|---|---|---|---|---|---|---|
| 1 | Creo que me gustaría usar esta plataforma con frecuencia. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 2 | Encontré la plataforma innecesariamente compleja. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 3 | Pensé que la plataforma era fácil de usar. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 4 | Creo que necesitaría el apoyo de un técnico para poder usarla. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 5 | Las distintas funciones de la plataforma estaban bien integradas. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 6 | Pensé que había demasiada inconsistencia en la plataforma. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 7 | Imagino que la mayoría de las personas aprendería a usarla muy rápido. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 8 | Encontré la plataforma muy engorrosa de usar. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 9 | Me sentí muy seguro/a usando la plataforma. | ☐ | ☐ | ☐ | ☐ | ☐ |
| 10 | Necesité aprender muchas cosas antes de poder manejarla. | ☐ | ☐ | ☐ | ☐ | ☐ |

**Cálculo de la puntuación:**

1. Ítems impares (1, 3, 5, 7, 9): respuesta − 1.
2. Ítems pares (2, 4, 6, 8, 10): 5 − respuesta.
3. Puntuación SUS = suma de los 10 valores × 2,5 (rango 0–100).
4. Referencia habitual (Bangor, Kortum y Miller, 2009): 68 es el promedio; más de 80,3 es excelente; menos de 51 es deficiente.

## 4. Hoja de tabulación

| Participante | Perfil | U-01 t / éxito | U-02 | U-03 errores | U-04 | U-05 | U-06 t / éxito | U-07 | U-08 t | U-09 | U-10 | SUS |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| P1 | | | | | | | | | | | | |
| P2 | | | | | | | | | | | | |
| P3 | | | | | | | | | | | | |
| P4 | | | | | | | | | | | | |
| P5 | | | | | | | | | | | | |
| **Media** | | | | | | | | | | | | |

**Observaciones cualitativas:** citas relevantes, problemas encontrados (heurística afectada y severidad 0–4) y propuestas de mejora. Registrar los resultados en [testing.md](testing.md), apartado 5, fila «Usabilidad con participantes».
