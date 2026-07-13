<?php

namespace PelicanModManager\Models;

use PelicanModManager\Services\ModCatalog;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Sushi\Sushi;

class ModRecord extends Model
{
    use Sushi;

    protected $primaryKey = 'id';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $casts = [
        'active' => 'boolean',
        'extract_archive' => 'boolean',
        'delete_after_extract' => 'boolean',
        'auto_inject_server_cfg' => 'boolean',
    ];

    /** @var array<string, string> */
    protected $schema = [
        'id' => 'string',
        'name' => 'string',
        'description' => 'text',
        'category' => 'string',
        'version' => 'string',
        'install_url' => 'text',
        'homepage_url' => 'text',
        'image_url' => 'text',
        'file_name' => 'string',
        'target_directory' => 'string',
        'uninstall_path' => 'string',
        'restriction_summary' => 'text',
        'source' => 'string',
        'active' => 'boolean',
        'extract_archive' => 'boolean',
        'delete_after_extract' => 'boolean',
        'auto_inject_server_cfg' => 'boolean',
    ];

    protected function sushiShouldCache(): bool
    {
        return false;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRows(): array
    {
        /** @var ModCatalog $catalog */
        $catalog = app(ModCatalog::class);
        $server = Filament::getTenant();
        $includeInactive = !$server;

        return $catalog->items($server, $includeInactive)
            ->map(fn (array $item) => [
                'id' => (string) $item['id'],
                'name' => (string) $item['name'],
                'description' => (string) $item['description'],
                'category' => (string) $item['category'],
                'version' => (string) $item['version'],
                'install_url' => (string) $item['install_url'],
                'homepage_url' => (string) $item['homepage_url'],
                'image_url' => (string) ($item['image_url'] ?? ''),
                'file_name' => (string) $item['file_name'],
                'target_directory' => (string) $item['target_directory'],
                'uninstall_path' => (string) ($item['uninstall_path'] ?? $item['file_name']),
                'restriction_summary' => $catalog->restrictionSummary($item),
                'source' => (string) ($item['source'] ?? 'config'),
                'active' => (bool) $item['active'],
                'extract_archive' => (bool) ($item['extract_archive'] ?? false),
                'delete_after_extract' => (bool) ($item['delete_after_extract'] ?? false),
                'auto_inject_server_cfg' => (bool) ($item['auto_inject_server_cfg'] ?? false),
                'server_cfg_path' => (string) ($item['server_cfg_path'] ?? '/server.cfg'),
                'server_cfg_ensure_name' => (string) ($item['server_cfg_ensure_name'] ?? ''),
            ])
            ->values()
            ->all();
    }
}
