<?php

declare(strict_types=1);

namespace App\Repositories;

final class AgentRepository extends BaseRepository
{
    protected string $table = 'ai_agents';
    protected array $fillable = ['slug', 'name', 'description', 'agent_type', 'target_type', 'version', 'status', 'config'];

    public function all(): array
    {
        return $this->db->select(
            'SELECT g.*, (SELECT COUNT(*) FROM ai_analyses x WHERE x.agent_id = g.id) AS executions,
                    (SELECT MAX(created_at) FROM ai_analyses x WHERE x.agent_id = g.id) AS last_execution
             FROM ai_agents g ORDER BY g.id'
        );
    }

    public function findBySlug(string $slug): ?array
    {
        return $this->db->first('SELECT * FROM ai_agents WHERE slug = ?', [$slug]);
    }

    /** Sincroniza los metadatos declarados en código, conservando estado y configuración. */
    public function upsert(array $meta): void
    {
        $this->db->execute(
            'INSERT INTO ai_agents (slug, name, description, agent_type, target_type, version, status)
             VALUES (?, ?, ?, ?, ?, ?, \'active\')
             ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description), agent_type = VALUES(agent_type),
                target_type = VALUES(target_type), version = VALUES(version)',
            [$meta['slug'], $meta['name'], $meta['description'], $meta['agent_type'], $meta['target_type'], $meta['version']]
        );
    }

    public function setStatus(int $id, string $status): void
    {
        $this->db->execute('UPDATE ai_agents SET status = ? WHERE id = ?', [$status, $id]);
    }
}
