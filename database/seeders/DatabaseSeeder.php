<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Core\Container;
use App\Core\Database;

/** Orquesta la carga de catálogos y del escenario de demostración. */
final class DatabaseSeeder
{
    public function __construct(private Database $db)
    {
    }

    public function run(): void
    {
        if ((int) $this->db->scalar('SELECT COUNT(*) FROM users') > 0) {
            echo "La base de datos ya contiene datos. Use 'php bin/console fresh' para recrearla.\n";
            return;
        }
        $c = Container::getInstance();
        foreach ([
            CatalogSeeder::class => 'Roles, permisos, configuración y matriz de riesgo',
            UsersSeeder::class => 'Usuarios de demostración',
            KnowledgeSeeder::class => 'Base de conocimiento y criterios',
            DemoScenarioSeeder::class => 'Escenario de auditoría de demostración',
        ] as $class => $label) {
            echo "→ {$label}\n";
            $c->get($class)->run();
        }
        echo "Datos cargados correctamente.\n";
    }
}
