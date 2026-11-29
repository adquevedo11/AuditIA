<?php

declare(strict_types=1);

namespace App\Repositories;

final class SettingRepository extends BaseRepository
{
    protected string $table = 'settings';
    protected array $fillable = ['setting_key', 'setting_value', 'value_type', 'label', 'description', 'is_editable', 'updated_by'];

    public function all(): array
    {
        return $this->db->select('SELECT * FROM settings ORDER BY id');
    }

    public function setValue(string $key, string $value, ?int $userId): void
    {
        $this->db->execute('UPDATE settings SET setting_value = ?, updated_by = ? WHERE setting_key = ? AND is_editable = 1', [$value, $userId, $key]);
    }
}
