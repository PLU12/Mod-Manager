<?php

namespace PelicanModManager\Services;

use App\Models\Server;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class ModCatalog
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function items(?Server $server = null, bool $includeInactive = false): Collection
    {
        $items = collect(config('mod-manager.catalog', []))
            ->map(fn (array $item) => array_merge(['source' => 'config'], $item));

        $adminItems = $this->adminItems()
            ->map(fn (array $item) => array_merge(['source' => 'admin'], $item));

        $remoteItems = $this->remoteItems()
            ->map(fn (array $item) => array_merge(['source' => 'remote'], $item));

        return $items
            ->merge($adminItems)
            ->merge($remoteItems)
            ->map(fn (array $item) => $this->normalize($item))
            ->filter(fn (array $item) => $includeInactive || (bool) ($item['active'] ?? true))
            ->filter(fn (array $item) => !$server || $includeInactive || $this->isAllowedForServer($item, $server))
            ->unique('id')
            ->sortBy([['category', 'asc'], ['name', 'asc']])
            ->values();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $id, bool $includeInactive = true): ?array
    {
        return $this->items(null, $includeInactive)
            ->first(fn (array $item) => (string) $item['id'] === $id);
    }

    public function hasVisibleItems(?Server $server): bool
    {
        if (!$server || !config('mod-manager.enabled', true)) {
            return false;
        }

        return $this->items($server)->isNotEmpty();
    }

    public function isInstalled(?Server $server, string $modId): bool
    {
        if (!$server) {
            return false;
        }

        return isset($this->installedItems($server)[$modId]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function installedItems(?Server $server): array
    {
        if (!$server) {
            return [];
        }

        $catalog = $this->installedCatalog();
        $key = $this->serverInstallKey($server);
        $items = $catalog[$key] ?? [];

        return is_array($items) ? $items : [];
    }

    /**
     * @param array<string, mixed> $item
     */
    public function markInstalled(Server $server, string $modId, array $item): void
    {
        $catalog = $this->installedCatalog();
        $key = $this->serverInstallKey($server);

        if (!isset($catalog[$key]) || !is_array($catalog[$key])) {
            $catalog[$key] = [];
        }

        $catalog[$key][$modId] = [
            'id' => $modId,
            'name' => (string) ($item['name'] ?? $modId),
            'installed_at' => now()->toIso8601String(),
        ];

        $this->saveInstalledCatalog($catalog);
    }

    public function markUninstalled(Server $server, string $modId): void
    {
        $catalog = $this->installedCatalog();
        $key = $this->serverInstallKey($server);

        if (isset($catalog[$key]) && is_array($catalog[$key])) {
            unset($catalog[$key][$modId]);

            if ($catalog[$key] === []) {
                unset($catalog[$key]);
            }

            $this->saveInstalledCatalog($catalog);
        }
    }

    protected function installedCatalogPath(): string
    {
        return storage_path('app/pelicanmodmanager/installed.json');
    }

    protected function serverInstallKey(Server $server): string
    {
        $uuid = (string) ($server->uuid ?? '');

        if ($uuid !== '') {
            return Str::lower($uuid);
        }

        return 'server-'.(string) ($server->id ?? 'unknown');
    }

    /**
     * @return array<string, mixed>
     */
    protected function installedCatalog(): array
    {
        $path = $this->installedCatalogPath();

        if (!File::exists($path)) {
            return [];
        }

        try {
            $json = json_decode((string) File::get($path), true);

            return is_array($json) ? $json : [];
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param array<string, mixed> $catalog
     */
    protected function saveInstalledCatalog(array $catalog): void
    {
        $path = $this->installedCatalogPath();

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($catalog, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return array<string, string>
     */
    public function categoryOptions(?Server $server = null, bool $includeInactive = false): array
    {
        return $this->items($server, $includeInactive)
            ->pluck('category')
            ->filter()
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $category) => [$category => $category])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public function adminCategoryOptions(): array
    {
        return $this->adminItems()
            ->map(fn (array $item) => $this->normalize(array_merge(['source' => 'admin'], $item)))
            ->pluck('category')
            ->filter()
            ->unique()
            ->sort()
            ->mapWithKeys(fn (string $category) => [$category => $category])
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function adminItems(): Collection
    {
        $path = $this->adminCatalogPath();

        if (!File::exists($path)) {
            return collect();
        }

        try {
            $json = json_decode((string) File::get($path), true);
            $entries = is_array($json) && isset($json['mods']) && is_array($json['mods'])
                ? $json['mods']
                : $json;

            return collect(is_array($entries) ? $entries : [])
                ->filter(fn ($item) => is_array($item))
                ->values();
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public function createAdminItem(array $data): array
    {
        $items = $this->adminItems();
        $item = $this->normalize($this->formDataToItem($data));
        $item['source'] = 'admin';
        $item['id'] = $this->uniqueId((string) $item['id']);

        $items->push($this->stripRuntimeFields($item));
        $this->saveAdminItems($items);

        return $item;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    public function updateAdminItem(string $id, array $data): ?array
    {
        $items = $this->adminItems();
        $index = $items->search(fn (array $item) => (string) ($item['id'] ?? '') === $id);

        if ($index === false) {
            return null;
        }

        $item = $this->normalize(array_merge($items->get($index), $this->formDataToItem($data), ['id' => $id, 'source' => 'admin']));
        $items->put($index, $this->stripRuntimeFields($item));
        $this->saveAdminItems($items->values());

        return $item;
    }

    public function deleteAdminItem(string $id): bool
    {
        $items = $this->adminItems();
        $filtered = $items->reject(fn (array $item) => (string) ($item['id'] ?? '') === $id)->values();

        if ($filtered->count() === $items->count()) {
            return false;
        }

        $this->saveAdminItems($filtered);

        return true;
    }

    public function adminCatalogPath(): string
    {
        return storage_path('app/pelicanmodmanager/catalog.json');
    }

    public function isAllowedForServer(array $item, Server $server): bool
    {
        $server->loadMissing('egg');
        $egg = $server->egg;

        $eggId = (int) ($egg->id ?? 0);
        $eggUuid = Str::lower((string) ($egg->uuid ?? ''));
        $eggName = Str::lower((string) ($egg->name ?? ''));
        $eggSlug = Str::slug($eggName);

        $tags = collect($egg->tags ?? [])
            ->merge($egg->features ?? [])
            ->map(fn ($value) => Str::lower((string) $value))
            ->filter()
            ->values();

        $serverIdentifiers = collect([
            (string) ($server->id ?? ''),
            (string) ($server->uuid ?? ''),
            (string) ($server->uuidShort ?? ''),
            (string) ($server->external_id ?? ''),
        ])->filter()->map(fn ($value) => Str::lower($value));

        $deniedTags = collect($item['deny_egg_tags'] ?? [])
            ->map(fn ($value) => Str::lower((string) $value));

        if ($deniedTags->intersect($tags)->isNotEmpty()) {
            return false;
        }

        $hasRestrictions = !empty($item['egg_ids'])
            || !empty($item['egg_uuids'])
            || !empty($item['egg_names'])
            || !empty($item['egg_tags'])
            || !empty($item['server_ids']);

        if (!$hasRestrictions) {
            return (bool) config('mod-manager.allow_unmatched_eggs', true);
        }

        if (collect($item['egg_ids'] ?? [])->map(fn ($id) => (int) $id)->contains($eggId)) {
            return true;
        }

        if (collect($item['egg_uuids'] ?? [])->map(fn ($id) => Str::lower((string) $id))->contains($eggUuid)) {
            return true;
        }

        if (collect($item['server_ids'] ?? [])->map(fn ($id) => Str::lower((string) $id))->intersect($serverIdentifiers)->isNotEmpty()) {
            return true;
        }

        $nameMatches = collect($item['egg_names'] ?? [])->contains(function ($allowedName) use ($eggName, $eggSlug) {
            $allowedName = Str::lower((string) $allowedName);

            return $allowedName !== ''
                && (Str::contains($eggName, $allowedName) || $eggSlug === Str::slug($allowedName));
        });

        if ($nameMatches) {
            return true;
        }

        $allowedTags = collect($item['egg_tags'] ?? [])
            ->map(fn ($value) => Str::lower((string) $value))
            ->filter();

        return $allowedTags->intersect($tags)->isNotEmpty();
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    public function normalize(array $item): array
    {
        $installUrl = $this->normalizeUrl((string) ($item['install_url'] ?? $item['github_url'] ?? $item['url'] ?? ''));
        $id = (string) ($item['id'] ?? Str::slug((string) ($item['name'] ?? $this->filenameFromUrl($installUrl) ?? 'mod')));
        $id = Str::slug($id);

        $targetDirectory = $this->cleanDirectory((string) ($item['target_directory'] ?? $item['install_folder'] ?? config('mod-manager.default_target_directory', '/mods')));
        $urlFileName = $this->githubArchiveFileNameFromUrl($installUrl) ?? $this->filenameFromUrl($installUrl);
        $rawFileName = trim((string) ($item['file_name'] ?? ''));

        // If the URL clearly points to a ZIP, prefer that real archive filename
        // over a catalog/display name like "Vmenu". For GitHub branch/tag
        // archives, use Repo-ref.zip instead of plain main.zip/v1.zip.
        if ($urlFileName && Str::endsWith(Str::lower($urlFileName), '.zip') && !Str::endsWith(Str::lower($rawFileName), '.zip')) {
            $fileName = $urlFileName;
        } else {
            $fileName = $this->cleanFileName($rawFileName !== '' ? $rawFileName : ($urlFileName ?? ($id.'.jar')));
        }

        $isZip = Str::endsWith(Str::lower($fileName), '.zip') || ($urlFileName && Str::endsWith(Str::lower($urlFileName), '.zip'));
        $extractArchive = array_key_exists('extract_archive', $item) ? (bool) $item['extract_archive'] : ($isZip && (bool) config('mod-manager.auto_extract_zips', true));
        $deleteAfterExtract = array_key_exists('delete_after_extract', $item) ? (bool) $item['delete_after_extract'] : ($isZip && (bool) config('mod-manager.delete_zips_after_extract', true));
        $uninstallPath = $this->resolveDefaultUninstallPath(
            $targetDirectory,
            $fileName,
            (string) ($item['uninstall_path'] ?? ''),
            $isZip,
            $extractArchive,
            $deleteAfterExtract,
        );

        return array_merge($item, [
            'id' => $id,
            'name' => (string) ($item['name'] ?? Str::headline($id)),
            'category' => (string) ($item['category'] ?? 'General'),
            'description' => (string) ($item['description'] ?? ''),
            'version' => (string) ($item['version'] ?? 'latest'),
            'install_url' => $installUrl,
            'homepage_url' => (string) ($item['homepage_url'] ?? $this->homepageFromInstallUrl($installUrl)),
            'image_url' => $this->normalizeImageUrl((string) ($item['image_url'] ?? $item['icon_url'] ?? $item['thumbnail_url'] ?? '')),
            'file_name' => $fileName,
            'target_directory' => $targetDirectory,
            'uninstall_path' => $uninstallPath,
            'active' => array_key_exists('active', $item) ? (bool) $item['active'] : true,
            'restart_required' => false,
            'extract_archive' => $extractArchive,
            'delete_after_extract' => $deleteAfterExtract,
            'auto_inject_server_cfg' => (bool) ($item['auto_inject_server_cfg'] ?? false),
            'server_cfg_path' => $this->cleanCfgPath((string) ($item['server_cfg_path'] ?? '/server.cfg')),
            'server_cfg_ensure_name' => $this->cleanEnsureName((string) ($item['server_cfg_ensure_name'] ?? $item['ensure_name'] ?? '')),
            'egg_ids' => $this->arrayValues($item['egg_ids'] ?? []),
            'egg_uuids' => $this->arrayValues($item['egg_uuids'] ?? []),
            'egg_names' => $this->arrayValues($item['egg_names'] ?? []),
            'egg_tags' => $this->arrayValues($item['egg_tags'] ?? []),
            'deny_egg_tags' => $this->arrayValues($item['deny_egg_tags'] ?? []),
            'server_ids' => $this->arrayValues($item['server_ids'] ?? []),
            'source' => (string) ($item['source'] ?? 'config'),
        ]);
    }

    public function restrictionSummary(array $item): string
    {
        $parts = [];

        if (!empty($item['egg_ids'])) {
            $parts[] = 'Egg IDs: '.implode(', ', $item['egg_ids']);
        }

        if (!empty($item['egg_names'])) {
            $parts[] = 'Egg names: '.implode(', ', $item['egg_names']);
        }

        if (!empty($item['egg_tags'])) {
            $parts[] = 'Egg tags: '.implode(', ', $item['egg_tags']);
        }

        if (!empty($item['server_ids'])) {
            $parts[] = 'Server IDs: '.implode(', ', $item['server_ids']);
        }

        return empty($parts) ? 'All eggs' : implode(' / ', $parts);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function remoteItems(): Collection
    {
        $url = trim((string) config('mod-manager.remote_catalog_url', ''));

        if ($url === '') {
            return collect();
        }

        try {
            $response = Http::timeout(10)->acceptJson()->get($this->normalizeUrl($url));

            if (!$response->successful()) {
                return collect();
            }

            $json = $response->json();
            $entries = is_array($json) && isset($json['mods']) && is_array($json['mods'])
                ? $json['mods']
                : $json;

            return collect(is_array($entries) ? $entries : [])
                ->filter(fn ($item) => is_array($item))
                ->values();
        } catch (Throwable) {
            return collect();
        }
    }

    /**
     * @param Collection<int, array<string, mixed>> $items
     */
    protected function saveAdminItems(Collection $items): void
    {
        $path = $this->adminCatalogPath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['mods' => $items->values()->all()], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function formDataToItem(array $data): array
    {
        $installUrl = $this->normalizeUrl((string) ($data['install_url'] ?? ''));
        $fileName = (string) ($data['file_name'] ?? '');
        $urlFileName = $this->githubArchiveFileNameFromUrl($installUrl) ?? $this->filenameFromUrl($installUrl);

        if ($urlFileName && Str::endsWith(Str::lower($urlFileName), '.zip') && !Str::endsWith(Str::lower(trim($fileName)), '.zip')) {
            $fileName = $urlFileName;
        } elseif (trim($fileName) === '') {
            $fileName = $urlFileName ?? (Str::slug((string) ($data['name'] ?? 'mod')).'.jar');
        }

        $uninstallPath = trim((string) ($data['uninstall_path'] ?? ''));

        return [
            'id' => (string) ($data['id'] ?? Str::slug((string) ($data['name'] ?? $fileName))),
            'name' => (string) ($data['name'] ?? ''),
            'category' => (string) ($data['category'] ?? 'General'),
            'description' => (string) ($data['description'] ?? ''),
            'version' => (string) ($data['version'] ?? 'latest'),
            'install_url' => $installUrl,
            'homepage_url' => (string) ($data['homepage_url'] ?? $this->homepageFromInstallUrl($installUrl)),
            'image_url' => $this->normalizeImageUrl((string) ($data['image_url'] ?? '')),
            'file_name' => $fileName,
            'target_directory' => (string) ($data['target_directory'] ?? config('mod-manager.default_target_directory', '/mods')),
            'uninstall_path' => $uninstallPath,
            'egg_ids' => $this->csvToArray($data['egg_ids'] ?? ''),
            'egg_names' => $this->csvToArray($data['egg_names'] ?? ''),
            'egg_tags' => $this->csvToArray($data['egg_tags'] ?? ''),
            'egg_uuids' => $this->csvToArray($data['egg_uuids'] ?? ''),
            'server_ids' => $this->csvToArray($data['server_ids'] ?? ''),
            'active' => (bool) ($data['active'] ?? true),
            'extract_archive' => (bool) ($data['extract_archive'] ?? true),
            'delete_after_extract' => (bool) ($data['delete_after_extract'] ?? true),
            'auto_inject_server_cfg' => (bool) ($data['auto_inject_server_cfg'] ?? false),
            'server_cfg_path' => $this->cleanCfgPath((string) ($data['server_cfg_path'] ?? '/server.cfg')),
            'server_cfg_ensure_name' => $this->cleanEnsureName((string) ($data['server_cfg_ensure_name'] ?? '')),
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array<string, mixed>
     */
    protected function stripRuntimeFields(array $item): array
    {
        unset($item['source']);

        return $item;
    }

    protected function uniqueId(string $baseId): string
    {
        $baseId = Str::slug($baseId ?: 'mod');
        $id = $baseId;
        $counter = 2;
        $existing = $this->items(null, true)->pluck('id')->map(fn ($value) => (string) $value);

        while ($existing->contains($id)) {
            $id = $baseId.'-'.$counter;
            $counter++;
        }

        return $id;
    }

    protected function normalizeImageUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        $url = $this->normalizeUrl($url);
        $scheme = parse_url($url, PHP_URL_SCHEME);

        if (!in_array(strtolower((string) $scheme), ['http', 'https'], true)) {
            return '';
        }

        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    /**
     * Keep GitHub release/archive URLs download-safe while still converting
     * browser file links to raw.githubusercontent.com. GitHub archive links are
     * valid direct downloads, but their URL basename can be just main.zip; the
     * filename/extracted folder helpers below handle the cleaner repo-ref names.
     */
    protected function normalizeUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '') {
            return '';
        }

        // GitHub release asset links.
        if (preg_match('#^https://github\.com/[^/]+/[^/]+/releases/download/.+#i', $url)) {
            return $url;
        }

        // GitHub archive ZIP links for tags and branches.
        if (preg_match('#^https://github\.com/[^/]+/[^/]+/archive/refs/(tags|heads)/.+\.zip$#i', $url)) {
            return $url;
        }

        // GitHub codeload archive links.
        if (preg_match('#^https://codeload\.github\.com/[^/]+/[^/]+/(zip|tar\.gz)/.+#i', $url)) {
            return $url;
        }

        // Convert GitHub browser links to direct raw links where possible.
        if (preg_match('#^https://github\.com/([^/]+)/([^/]+)/blob/([^/]+)/(.*)$#i', $url, $matches)) {
            return sprintf('https://raw.githubusercontent.com/%s/%s/%s/%s', $matches[1], $matches[2], $matches[3], $matches[4]);
        }

        if (preg_match('#^https://github\.com/([^/]+)/([^/]+)/raw/([^/]+)/(.*)$#i', $url, $matches)) {
            return sprintf('https://raw.githubusercontent.com/%s/%s/%s/%s', $matches[1], $matches[2], $matches[3], $matches[4]);
        }

        return $url;
    }

    protected function githubArchiveNameFromUrl(string $url): ?string
    {
        if (preg_match('#^https://github\.com/[^/]+/([^/]+)/archive/refs/(tags|heads)/(.+)\.zip$#i', $url, $matches)) {
            $repo = $this->cleanArchivePart((string) $matches[1]);
            $ref = $this->cleanArchivePart((string) $matches[3]);

            return $repo !== '' && $ref !== '' ? $repo.'-'.$ref : null;
        }

        if (preg_match('#^https://codeload\.github\.com/[^/]+/([^/]+)/zip/refs/(tags|heads)/(.+)$#i', $url, $matches)) {
            $repo = $this->cleanArchivePart((string) $matches[1]);
            $ref = $this->cleanArchivePart((string) $matches[3]);

            return $repo !== '' && $ref !== '' ? $repo.'-'.$ref : null;
        }

        return null;
    }

    protected function githubArchiveFileNameFromUrl(string $url): ?string
    {
        $archiveName = $this->githubArchiveNameFromUrl($url);

        return $archiveName ? $archiveName.'.zip' : null;
    }

    protected function cleanArchivePart(string $part): string
    {
        $part = rawurldecode(trim($part));
        $part = preg_replace('#/+#', '-', $part) ?: '';
        $part = str_replace(['..', '\\', '/', ' '], ['', '-', '-', '-'], $part);
        $part = preg_replace('/[^A-Za-z0-9._-]/', '-', $part) ?: '';
        $part = trim($part, '-_.');

        return $part;
    }

    protected function filenameFromUrl(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (!is_string($path) || $path === '') {
            return null;
        }

        $basename = basename($path);
        $basename = rawurldecode($basename);

        return $basename && $basename !== '/' ? $this->cleanFileName($basename) : null;
    }

    protected function homepageFromInstallUrl(string $url): string
    {
        if (preg_match('#^https://github\.com/([^/]+)/([^/]+)/#i', $url, $matches)) {
            return sprintf('https://github.com/%s/%s', $matches[1], $matches[2]);
        }

        if (preg_match('#^https://raw\.githubusercontent\.com/([^/]+)/([^/]+)/#i', $url, $matches)) {
            return sprintf('https://github.com/%s/%s', $matches[1], $matches[2]);
        }

        return $url;
    }

    public function cleanDirectory(string $directory): string
    {
        $directory = str_replace('\\', '/', trim($directory));
        $directory = preg_replace('#/+#', '/', $directory) ?: '/';
        $directory = str_replace('..', '', $directory);
        $directory = '/'.trim($directory, '/');

        return $directory === '' ? '/' : $directory;
    }

    public function cleanFileName(string $fileName): string
    {
        $fileName = str_replace('\\', '/', trim($fileName));
        $fileName = basename($fileName);
        $fileName = str_replace(['..', '/', '\\'], '', $fileName);

        return $fileName !== '' ? $fileName : 'mod.jar';
    }

    public function cleanUninstallPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = trim(str_replace('..', '', $path), '/');

        return $path;
    }

    protected function resolveDefaultUninstallPath(
        string $targetDirectory,
        string $fileName,
        string $rawUninstallPath,
        bool $isZip,
        bool $extractArchive,
        bool $deleteAfterExtract,
    ): string {
        $cleanUninstallPath = $rawUninstallPath !== '' ? $this->cleanUninstallPath($rawUninstallPath) : '';

        if ($this->shouldUseTargetFolderAsUninstallPath(
            $targetDirectory,
            $fileName,
            $cleanUninstallPath,
            $isZip,
            $extractArchive,
        )) {
            return basename($targetDirectory);
        }

        return $cleanUninstallPath !== '' ? $cleanUninstallPath : $fileName;
    }

    protected function shouldUseTargetFolderAsUninstallPath(
        string $targetDirectory,
        string $fileName,
        string $cleanUninstallPath,
        bool $isZip,
        bool $extractArchive,
    ): bool {
        if (!$isZip || !$extractArchive || !$this->targetDirectoryLooksLikeDedicatedModFolder($targetDirectory)) {
            return false;
        }

        if ($cleanUninstallPath === '') {
            return true;
        }

        $lowerUninstallPath = Str::lower($cleanUninstallPath);

        return $lowerUninstallPath === Str::lower($fileName) || Str::endsWith($lowerUninstallPath, '.zip');
    }

    protected function targetDirectoryLooksLikeDedicatedModFolder(string $targetDirectory): bool
    {
        $segments = collect(explode('/', trim($targetDirectory, '/')))
            ->filter(fn (string $segment) => $segment !== '')
            ->values();

        return $segments->count() >= 2;
    }

    public function cleanCfgPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#/+#', '/', $path) ?: '/server.cfg';
        $path = str_replace('..', '', $path);
        $path = '/'.trim($path, '/');

        return $path === '/' ? '/server.cfg' : $path;
    }

    public function cleanEnsureName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/', ' ', $name) ?: '';
        $name = str_replace([';', '&', '|', '`', '\n', '\r'], '', $name);
        $name = trim($name);

        if (Str::startsWith(Str::lower($name), 'ensure ')) {
            $name = trim(substr($name, 7));
        }

        if (Str::startsWith(Str::lower($name), 'start ')) {
            $name = trim(substr($name, 6));
        }

        return $name;
    }

    /**
     * @return array<int, string>
     */
    protected function csvToArray(mixed $value): array
    {
        if (is_array($value)) {
            return $this->arrayValues($value);
        }

        return collect(explode(',', (string) $value))
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function arrayValues(mixed $value): array
    {
        return collect((array) $value)
            ->map(fn ($item) => trim((string) $item))
            ->filter(fn ($item) => $item !== '')
            ->values()
            ->all();
    }
}
