<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Database;
use App\Services\KnowledgeService;

/**
 * Base de conocimiento de demostración.
 * IMPORTANTE (derechos de autor): para normas ISO/IEC solo se registran
 * identificadores, títulos breves de referencia y DESCRIPCIONES PROPIAS
 * parafraseadas con fines académicos. No se incorpora texto normativo.
 * Las fuentes internas (política y procedimiento) son documentos ficticios
 * redactados para la demostración, por lo que su texto sí es "autorizado".
 */
final class KnowledgeSeeder
{
    private const ISO_NOTE = 'Norma protegida por derechos de autor. En AuditIA solo se registran identificadores, títulos de referencia y descripciones propias parafraseadas. Consulte el texto oficial adquirido para cualquier uso de auditoría.';

    public function __construct(private Database $db, private KnowledgeService $knowledge)
    {
    }

    public function run(): void
    {
        $sources = [
            ['ISO27001', 'ISO/IEC 27001 — Sistemas de gestión de seguridad de la información. Requisitos', 'standard', '2022', 'ISO/IEC', 'Norma de requisitos para establecer, implementar, mantener y mejorar un SGSI. Incluye un anexo de controles de referencia.', 'Ejemplar oficial adquirido por la organización (biblioteca normativa interna)', self::ISO_NOTE],
            ['ISO27002', 'ISO/IEC 27002 — Controles de seguridad de la información', 'standard', '2022', 'ISO/IEC', 'Guía de implementación de controles de seguridad de la información.', 'Ejemplar oficial adquirido por la organización', self::ISO_NOTE],
            ['ISO19011', 'ISO 19011 — Directrices para la auditoría de sistemas de gestión', 'standard', '2018', 'ISO', 'Orientación sobre principios de auditoría, gestión de programas y realización de auditorías.', 'Ejemplar oficial adquirido por la organización', self::ISO_NOTE],
            ['ISO31000', 'ISO 31000 — Gestión del riesgo. Directrices', 'standard', '2018', 'ISO', 'Principios, marco de referencia y proceso de gestión del riesgo.', 'Ejemplar oficial adquirido por la organización', self::ISO_NOTE],
            ['ISO27005', 'ISO/IEC 27005 — Orientación sobre la gestión de riesgos de seguridad de la información', 'standard', '2022', 'ISO/IEC', 'Guía para la gestión de riesgos de seguridad de la información en el contexto de un SGSI.', 'Ejemplar oficial adquirido por la organización', self::ISO_NOTE],
            ['NIST-CSF', 'NIST Cybersecurity Framework', 'framework', '2.0', 'NIST', 'Marco de ciberseguridad organizado en funciones (Gobernar, Identificar, Proteger, Detectar, Responder, Recuperar).', 'https://www.nist.gov/cyberframework', 'Publicación del Gobierno de EE. UU.; se registran descripciones propias de las subcategorías.'],
            ['POL-SI-001', 'Política de seguridad de la información — Empresa Demo Andina (ficticia)', 'policy', '3.1', 'Comité de Seguridad (ficticio)', 'Política corporativa de seguridad de la información de la organización ficticia del escenario de demostración.', 'Repositorio documental interno (ficticio)', 'Documento ficticio creado para la demostración: contenido autorizado.'],
            ['PROC-AC-002', 'Procedimiento de gestión de accesos — Empresa Demo Andina (ficticio)', 'procedure', '1.4', 'Área de TI (ficticia)', 'Procedimiento de alta, modificación, revisión y baja de accesos.', 'Repositorio documental interno (ficticio)', 'Documento ficticio creado para la demostración: contenido autorizado.'],
        ];
        $ids = [];
        foreach ($sources as $s) {
            $this->db->execute(
                "INSERT INTO knowledge_sources (code, name, source_type, version, publisher, description, reference_location, license_note, status, is_demo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', 1)",
                $s
            );
            $ids[$s[0]] = $this->db->lastInsertId();
        }

        // [fuente, código, nombre, tipo, sección, categoría, descripción propia, nota de auditoría (fragmento autorizado propio)]
        $criteria = [
            ['ISO27001', '6.1.2', 'Valoración de riesgos de seguridad de la información', 'requirement', 'Cláusula 6.1.2', 'Gestión de riesgos',
                'La organización debe definir y aplicar un proceso de valoración de riesgos con criterios de aceptación, identificando riesgos, propietarios, probabilidad, impacto y nivel resultante de forma consistente y repetible.',
                'Nota de auditoría (parafraseo propio): verificar que exista una metodología documentada de valoración de riesgos, que los resultados sean comparables entre ejecuciones y que cada riesgo tenga un propietario asignado y criterios de aceptación definidos.'],
            ['ISO27001', 'A.5.1', 'Políticas de seguridad de la información', 'control', 'Anexo A 5.1', 'Gobierno',
                'Existencia de una política de seguridad aprobada por la dirección, comunicada al personal y revisada periódicamente o ante cambios significativos.',
                'Nota de auditoría (parafraseo propio): solicitar la política vigente, evidencia de aprobación por la dirección, registro de comunicación al personal y fecha de la última revisión planificada.'],
            ['ISO27001', 'A.5.15', 'Control de acceso', 'control', 'Anexo A 5.15', 'Control de acceso',
                'Reglas para controlar el acceso físico y lógico a la información y a los activos según requisitos de negocio y de seguridad, aplicando mínimo privilegio y necesidad de conocer.',
                'Nota de auditoría (parafraseo propio): revisar que las reglas de control de acceso estén documentadas, que apliquen el principio de mínimo privilegio y que los accesos a sistemas críticos estén justificados por el rol.'],
            ['ISO27001', 'A.5.17', 'Información de autenticación', 'control', 'Anexo A 5.17', 'Control de acceso',
                'Gestión de la asignación y uso de información de autenticación (contraseñas, factores adicionales), incluyendo requisitos de complejidad y protección de cuentas privilegiadas.',
                'Nota de auditoría (parafraseo propio): comprobar la configuración de contraseñas (longitud, complejidad, caducidad), el uso de autenticación multifactor en accesos remotos y privilegiados y la protección de credenciales de cuentas administrativas.'],
            ['ISO27001', 'A.5.18', 'Derechos de acceso', 'control', 'Anexo A 5.18', 'Control de acceso',
                'Provisión, revisión periódica, modificación y retirada de derechos de acceso conforme a la política, incluida la baja oportuna de usuarios desvinculados.',
                'Nota de auditoría (parafraseo propio): obtener las revisiones periódicas de accesos, contrastar la lista de usuarios activos con las desvinculaciones de recursos humanos y verificar el tiempo transcurrido entre la desvinculación y la revocación de cuentas.'],
            ['ISO27001', 'A.5.19', 'Seguridad de la información en las relaciones con proveedores', 'control', 'Anexo A 5.19', 'Gestión de proveedores',
                'Procesos para gestionar los riesgos de seguridad asociados al uso de productos y servicios de proveedores, incluidos requisitos contractuales.',
                'Nota de auditoría (parafraseo propio): revisar contratos con proveedores críticos y servicios en la nube para confirmar cláusulas de seguridad, confidencialidad, notificación de incidentes y derecho de auditoría.'],
            ['ISO27001', 'A.5.24', 'Planificación y preparación de la gestión de incidentes', 'control', 'Anexo A 5.24', 'Gestión de incidentes',
                'Definición de procesos, roles y responsabilidades para la gestión de incidentes de seguridad de la información.',
                'Nota de auditoría (parafraseo propio): verificar que exista un procedimiento de respuesta a incidentes con roles definidos y que los registros de eventos permitan reconstruir un incidente.'],
            ['ISO27001', 'A.8.8', 'Gestión de vulnerabilidades técnicas', 'control', 'Anexo A 8.8', 'Seguridad de operaciones',
                'Obtención de información sobre vulnerabilidades técnicas, evaluación de la exposición y aplicación oportuna de parches o medidas de mitigación en servidores y aplicaciones.',
                'Nota de auditoría (parafraseo propio): revisar los informes de escaneo de vulnerabilidades, los plazos de corrección según criticidad y la evidencia de aplicación de parches en servidores expuestos a internet.'],
            ['ISO27001', 'A.8.13', 'Copias de seguridad de la información', 'control', 'Anexo A 8.13', 'Continuidad del negocio',
                'Realización, protección y prueba periódica de copias de seguridad de información, software y sistemas conforme a una política acordada.',
                'Nota de auditoría (parafraseo propio): obtener el registro de copias de seguridad, verificar su resultado, la existencia de pruebas de restauración periódicas y la protección de las copias frente a pérdida o cifrado malicioso.'],
            ['ISO27001', 'A.8.15', 'Registro de eventos (logging)', 'control', 'Anexo A 8.15', 'Seguridad de operaciones',
                'Generación, protección, conservación y análisis de registros de actividades, excepciones, fallos y eventos relevantes.',
                'Nota de auditoría (parafraseo propio): comprobar qué eventos se registran en sistemas críticos, el periodo de retención de los registros y su protección frente a modificación o borrado.'],
            ['ISO27001', 'A.8.16', 'Actividades de seguimiento', 'control', 'Anexo A 8.16', 'Seguridad de operaciones',
                'Supervisión de redes, sistemas y aplicaciones para detectar comportamientos anómalos y posibles incidentes.',
                'Nota de auditoría (parafraseo propio): revisar alertas configuradas en la herramienta de monitorización y evidencia de su atención por parte del equipo de operaciones.'],
            ['ISO27001', 'A.6.3', 'Concienciación, educación y formación en seguridad', 'control', 'Anexo A 6.3', 'Recursos humanos',
                'Programas de concienciación y formación adecuados al rol del personal, actualizados periódicamente.',
                'Nota de auditoría (parafraseo propio): solicitar el plan de formación, registros de asistencia y resultados de campañas de concienciación como simulaciones de phishing.'],
            ['ISO19011', '6.4.7', 'Recopilación y verificación de la información de auditoría', 'guideline', 'Apartado 6.4.7', 'Proceso de auditoría',
                'La información relevante para los objetivos de la auditoría debe recopilarse mediante muestreo apropiado y verificarse antes de aceptarse como evidencia.',
                'Nota de auditoría (parafraseo propio): solo la información verificable puede constituir evidencia; registrar la fuente, la fecha de obtención y el método de verificación de cada evidencia.'],
            ['ISO31000', '6.5', 'Tratamiento del riesgo', 'guideline', 'Apartado 6.5', 'Gestión de riesgos',
                'Selección e implementación de opciones de tratamiento (evitar, mitigar, transferir, aceptar) con planes que identifiquen responsables, recursos, plazos e indicadores.',
                'Nota de auditoría (parafraseo propio): un plan de tratamiento completo identifica acciones, responsables, plazos, recursos y la forma de medir su eficacia; la aceptación de riesgos debe estar justificada y aprobada.'],
            ['NIST-CSF', 'PR.AA-05', 'Gestión de permisos de acceso', 'framework', 'Proteger / Gestión de identidades', 'Control de acceso',
                'Los permisos y autorizaciones de acceso se definen, gestionan, revisan y aplican incorporando mínimo privilegio y separación de funciones.',
                null],
            ['NIST-CSF', 'PR.DS-11', 'Copias de respaldo de datos', 'framework', 'Proteger / Seguridad de datos', 'Continuidad del negocio',
                'Las copias de respaldo de los datos se crean, protegen, mantienen y prueban.',
                null],
            ['NIST-CSF', 'ID.RA-01', 'Identificación de vulnerabilidades en activos', 'framework', 'Identificar / Evaluación de riesgos', 'Seguridad de operaciones',
                'Se identifican, validan y registran las vulnerabilidades de los activos.',
                null],
            ['POL-SI-001', 'POL-4', 'Gestión de contraseñas y autenticación', 'policy', 'Sección 4', 'Control de acceso',
                'Requisitos internos de contraseñas y autenticación multifactor.',
                'Sección 4 — Contraseñas y autenticación. Las contraseñas de usuarios deben tener al menos 12 caracteres y combinar mayúsculas, minúsculas, números y símbolos. Las cuentas privilegiadas y administrativas deben usar autenticación multifactor obligatoria. Las contraseñas no deben compartirse ni almacenarse en texto plano. Las cuentas de servicio deben rotar sus credenciales cada 90 días.'],
            ['POL-SI-001', 'POL-5', 'Revisión periódica de accesos', 'policy', 'Sección 5', 'Control de acceso',
                'Obligación interna de revisar accesos trimestralmente.',
                'Sección 5 — Revisión de accesos. Los responsables de cada sistema deben revisar trimestralmente los usuarios y privilegios asignados. Las cuentas de personal desvinculado deben desactivarse en un plazo máximo de 24 horas desde la notificación de recursos humanos. El resultado de cada revisión debe documentarse y aprobarse.'],
            ['POL-SI-001', 'POL-7', 'Copias de seguridad y restauración', 'policy', 'Sección 7', 'Continuidad del negocio',
                'Requisitos internos de respaldo y pruebas de restauración.',
                'Sección 7 — Copias de seguridad. Los sistemas críticos deben respaldarse diariamente. Las copias deben almacenarse cifradas y al menos una copia debe mantenerse fuera de línea. Se deben realizar pruebas de restauración como mínimo cada seis meses y registrar su resultado.'],
            ['PROC-AC-002', 'PROC-3', 'Baja de usuarios por desvinculación', 'procedure', 'Paso 3', 'Control de acceso',
                'Pasos para revocar accesos de personal desvinculado.',
                'Paso 3 — Baja de usuarios. Recursos humanos notifica la desvinculación mediante el formulario de baja. Mesa de servicio desactiva la cuenta del directorio activo y del ERP en un máximo de 24 horas y registra la evidencia en el ticket. Seguridad de la información verifica mensualmente el cruce entre la nómina activa y las cuentas habilitadas.'],
        ];

        foreach ($criteria as [$src, $code, $name, $type, $section, $category, $desc, $fragment]) {
            $this->db->execute(
                "INSERT INTO criteria (source_id, code, name, description, criterion_type, version, reference, section, category, status, notes, is_demo)
                 SELECT id, ?, ?, ?, ?, version, CONCAT(code, ' ', ?), ?, ?, 'active', ?, 1 FROM knowledge_sources WHERE code = ?",
                [$code, $name, $desc, $type, $code, $section, $category,
                 str_starts_with($src, 'ISO') ? 'Descripción parafraseada con fines académicos; no reproduce el texto de la norma.' : null, $src]
            );
            $criterionId = $this->db->lastInsertId();
            if ($fragment) {
                $this->knowledge->addFragment($ids[$src], $fragment, $criterionId, $section);
            }
        }
    }
}
