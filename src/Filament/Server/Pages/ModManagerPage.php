<?php

namespace PelicanModManager\Filament\Server\Pages;

use App\Facades\Activity;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use PelicanModManager\Models\ModRecord;
use PelicanModManager\Services\ModCatalog;
use Exception;
use Throwable;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Str;

class ModManagerPage extends Page
{
    protected string $view = 'mod-manager::filament.pages.mod-manager';

    protected static ?string $slug = 'mod-manager';

    protected static ?int $navigationSort = 10;

    public string $category = 'all';

    public string $search = '';

    public ?string $pendingInstallModId = null;

    public ?string $pendingUninstallModId = null;

    protected DaemonFileRepository $fileRepository;

    protected ModCatalog $catalog;

    public function boot(DaemonFileRepository $fileRepository, ModCatalog $catalog): void
    {
        $this->fileRepository = $fileRepository;
        $this->catalog = $catalog;
    }

    public static function canAccess(): bool
    {
        if (!config('mod-manager.enabled', true)) {
            return false;
        }

        $server = Filament::getTenant();

        if (!$server) {
            return false;
        }

        return parent::canAccess() && app(ModCatalog::class)->hasVisibleItems($server);
    }

    public function getTitle(): string
    {
        return trans('mod-manager::mod_manager.title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('mod-manager::mod_manager.navigation');
    }

    public function getHeading(): string
    {
        return trans('mod-manager::mod_manager.heading');
    }

    public static function getNavigationIcon(): string
    {
        return 'tabler-package-import';
    }

    /**
     * Used by the Blade view to render the server-side overview cards.
     *
     * @return array{total:int,categories:int,egg:string,active_category:string}
     */
    public function getServerModSummary(): array
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();
        $items = $this->catalog->items($server);

        $server?->loadMissing('egg');

        return [
            'total' => $items->count(),
            'categories' => $items->pluck('category')->filter()->unique()->count(),
            'egg' => (string) ($server?->egg?->name ?? 'Current server'),
            'active_category' => $this->category === 'all' ? trans('mod-manager::mod_manager.filters.all_categories') : $this->category,
        ];
    }

    /**
     * @return array<int, array{value:string,label:string,count:int,active:bool}>
     */
    public function getServerCategoryBadges(): array
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();
        $items = $this->catalog->items($server);

        $badges = [[
            'value' => 'all',
            'label' => trans('mod-manager::mod_manager.filters.all_categories'),
            'count' => $items->count(),
            'active' => $this->category === 'all',
        ]];

        return collect($badges)
            ->merge($items
                ->groupBy('category')
                ->sortKeys()
                ->map(fn ($group, string $category) => [
                    'value' => $category,
                    'label' => $category,
                    'count' => $group->count(),
                    'active' => $this->category === $category,
                ])
                ->values())
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getServerModCards(): array
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        return $this->catalog->items($server)
            ->when($this->category !== 'all', fn ($items) => $items->filter(fn (array $item) => (string) $item['category'] === $this->category))
            ->when(trim($this->search) !== '', function ($items) {
                $search = Str::lower(trim($this->search));

                return $items->filter(function (array $item) use ($search) {
                    return Str::contains(Str::lower((string) ($item['name'] ?? '')), $search)
                        || Str::contains(Str::lower((string) ($item['description'] ?? '')), $search)
                        || Str::contains(Str::lower((string) ($item['category'] ?? '')), $search)
                        || Str::contains(Str::lower((string) ($item['version'] ?? '')), $search);
                });
            })
            ->map(fn (array $item) => [
                'id' => (string) $item['id'],
                'name' => (string) $item['name'],
                'description' => (string) ($item['description'] ?: trans('mod-manager::mod_manager.cards.no_description')),
                'category' => (string) $item['category'],
                'version' => (string) ($item['version'] ?: 'latest'),
                'target_directory' => (string) $item['target_directory'],
                'file_name' => (string) $item['file_name'],
                'uninstall_path' => (string) ($item['uninstall_path'] ?: $item['file_name']),
                'homepage_url' => (string) ($item['homepage_url'] ?: $item['install_url']),
                'image_url' => (string) ($item['image_url'] ?? ''),
                'installed' => $this->catalog->isInstalled($server, (string) $item['id']),
                'restriction_summary' => $this->catalog->restrictionSummary($item),
                'extract_archive' => (bool) ($item['extract_archive'] ?? false),
                'delete_after_extract' => (bool) ($item['delete_after_extract'] ?? false),
                'is_zip' => Str::endsWith(Str::lower((string) $item['file_name']), '.zip'),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingInstallMod(): ?array
    {
        return $this->pendingInstallModId ? $this->findVisibleModCard($this->pendingInstallModId) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getPendingUninstallMod(): ?array
    {
        return $this->pendingUninstallModId ? $this->findVisibleModCard($this->pendingUninstallModId) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function findVisibleModCard(string $id): ?array
    {
        foreach ($this->getServerModCards() as $mod) {
            if ((string) ($mod['id'] ?? '') === $id) {
                return $mod;
            }
        }

        return null;
    }

    public function openInstallConfirm(string $id): void
    {
        /** @var Server|null $server */
        $server = Filament::getTenant();

        if ($server && $this->catalog->isInstalled($server, $id)) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.already_installed'))
                ->info()
                ->send();

            return;
        }

        $this->pendingInstallModId = $id;
        $this->pendingUninstallModId = null;
    }

    public function openUninstallConfirm(string $id): void
    {
        $this->pendingUninstallModId = $id;
        $this->pendingInstallModId = null;
    }

    public function cancelModAction(): void
    {
        $this->pendingInstallModId = null;
        $this->pendingUninstallModId = null;
    }

    public function confirmInstallCatalogMod(): void
    {
        $id = $this->pendingInstallModId;
        $this->cancelModAction();

        if ($id) {
            $this->installCatalogMod($id);
        }
    }

    public function confirmUninstallCatalogMod(): void
    {
        $id = $this->pendingUninstallModId;
        $this->cancelModAction();

        if ($id) {
            $this->uninstallCatalogMod($id);
        }
    }

    public function setCategoryFilter(string $category): void
    {
        $this->category = $category === '' ? 'all' : $category;
    }

    public function installCatalogMod(string $id): void
    {
        $record = ModRecord::query()->whereKey($id)->first();

        if (!$record) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body(trans('mod-manager::mod_manager.notifications.not_found'))
                ->send();

            return;
        }

        /** @var Server|null $server */
        $server = Filament::getTenant();

        if ($server && $this->catalog->isInstalled($server, $id)) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.already_installed'))
                ->info()
                ->send();

            return;
        }

        $this->install($record);
    }

    public function uninstallCatalogMod(string $id): void
    {
        $record = ModRecord::query()->whereKey($id)->first();

        if (!$record) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body(trans('mod-manager::mod_manager.notifications.not_found'))
                ->send();

            return;
        }

        $this->uninstall($record);
    }

    public function install(ModRecord $record): void
    {
        /** @var Server $server */
        $server = Filament::getTenant();
        $item = $this->catalog->find((string) $record->getKey());

        if (!$item || !$this->catalog->isAllowedForServer($item, $server)) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body(trans('mod-manager::mod_manager.notifications.not_allowed'))
                ->send();

            return;
        }

        $installUrl = (string) $item['install_url'];

        if ($installUrl === '' || !filter_var($installUrl, FILTER_VALIDATE_URL)) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body(trans('mod-manager::mod_manager.notifications.missing_url'))
                ->send();

            return;
        }

        $stage = 'download';

        try {
            $downloadFileName = $this->resolveDownloadFileName($item);
            $targetDirectory = (string) $item['target_directory'];

            $stage = 'prepare target folder';
            $this->ensureDirectoryPath($server, $targetDirectory);

            $stage = 'clean old archive '.$downloadFileName;
            $this->deleteFileIfPresent($server, $targetDirectory, $downloadFileName);

            $stage = 'download';
            $this->pullRemoteFile($server, $installUrl, $targetDirectory, $downloadFileName);

            $extracted = false;

            if ($this->shouldExtractArchive($item, $downloadFileName)) {
                $stage = 'extract '.$downloadFileName;
                $this->decompressArchive((string) $item['target_directory'], $downloadFileName);
                $extracted = true;

                if ($this->shouldDeleteArchiveAfterExtract($item)) {
                    $stage = 'delete archive '.$downloadFileName;
                    $this->fileRepository
                        ->setServer($server)
                        ->deleteFiles($item['target_directory'], [$downloadFileName]);
                }
            }

            $stage = 'server.cfg inject';
            $serverCfgInjected = $this->injectServerCfgEnsure($server, $item);

            Activity::event('server:file.pull')
                ->property('url', $installUrl)
                ->property('directory', $item['target_directory'])
                ->property('file_name', $downloadFileName)
                ->property('catalog_file_name', $item['file_name'] ?? null)
                ->property('extract_archive', $extracted)
                ->property('server_cfg_injected', $serverCfgInjected)
                ->property('source', 'mod-manager')
                ->property('mod', $item['name'])
                ->log();

            $this->catalog->markInstalled($server, (string) $item['id'], $item);

            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.installed'))
                ->success()
                ->body(trans($extracted
                    ? 'mod-manager::mod_manager.notifications.installed_and_extracted_body'
                    : 'mod-manager::mod_manager.notifications.installed_body', [
                    'name' => $item['name'],
                    'directory' => $item['target_directory'],
                ]))
                ->send();
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body('Failed during '.$stage.': '.$e->getMessage())
                ->send();
        }
    }


    /**
     * @param array<string, mixed> $item
     */
    protected function injectServerCfgEnsure(Server $server, array $item): bool
    {
        if (!(bool) ($item['auto_inject_server_cfg'] ?? false)) {
            return false;
        }

        $ensureName = $this->cleanEnsureName((string) ($item['server_cfg_ensure_name'] ?? ''));

        if ($ensureName === '') {
            return false;
        }

        $path = $this->cleanCfgPath((string) ($item['server_cfg_path'] ?? '/server.cfg'));
        $line = 'ensure '.$ensureName;

        $this->fileRepository->setServer($server);

        try {
            $response = $this->fileRepository->getContent($path);
            $contents = method_exists($response, 'body') ? (string) $response->body() : (string) $response;
        } catch (Throwable) {
            $contents = '';
        }

        if ($this->serverCfgAlreadyContainsEnsure($contents, $ensureName)) {
            return false;
        }

        $contents = rtrim($contents);
        $contents .= ($contents === '' ? '' : PHP_EOL.PHP_EOL);
        $contents .= '# Added by Pelican Mod Manager'.PHP_EOL.$line.PHP_EOL;

        $this->fileRepository
            ->setServer($server)
            ->putContent($path, $contents);

        return true;
    }

    protected function serverCfgAlreadyContainsEnsure(string $contents, string $ensureName): bool
    {
        $target = Str::lower($ensureName);
        $lines = preg_split('/\R/', $contents) ?: [];

        foreach ($lines as $line) {
            $line = trim((string) $line);

            if ($line === '' || Str::startsWith($line, ['#', '//', ';'])) {
                continue;
            }

            if (preg_match('/^(ensure|start)\s+(.+)$/i', $line, $matches)) {
                $resource = trim((string) ($matches[2] ?? ''));
                $resource = trim(preg_replace('/\s+#.*$/', '', $resource) ?: $resource);

                if (Str::lower($resource) === $target) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function cleanCfgPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = preg_replace('#/+#', '/', $path) ?: '/server.cfg';
        $path = str_replace('..', '', $path);
        $path = '/'.trim($path, '/');

        return $path === '/' ? '/server.cfg' : $path;
    }

    protected function cleanEnsureName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/', ' ', $name) ?: '';
        $name = str_replace([';', '&', '|', '`', "\n", "\r"], '', $name);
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
     * ZIP downloads should extract by default because GitHub releases for FiveM
     * resources are normally ZIP files. Existing catalog entries can still turn
     * extraction off by setting extract_archive=false and disabling auto_extract_zips.
     *
     * @param array<string, mixed> $item
     */
    protected function shouldExtractArchive(array $item, ?string $downloadFileName = null): bool
    {
        $isZip = collect([
            $downloadFileName,
            $item['file_name'] ?? null,
            $this->filenameFromUrl((string) ($item['install_url'] ?? '')),
        ])->filter()
            ->map(fn ($name) => Str::lower((string) $name))
            ->contains(fn ($name) => Str::endsWith($name, '.zip'));

        if (!$isZip) {
            return false;
        }

        if (array_key_exists('extract_archive', $item)) {
            return (bool) $item['extract_archive'];
        }

        return (bool) config('mod-manager.auto_extract_zips', true);
    }

    /**
     * @param array<string, mixed> $item
     */
    protected function shouldDeleteArchiveAfterExtract(array $item): bool
    {
        if (array_key_exists('delete_after_extract', $item)) {
            return (bool) $item['delete_after_extract'];
        }

        return (bool) config('mod-manager.delete_zips_after_extract', true);
    }

    /**
     * Resolve the actual filename Wings should save and later extract/delete.
     *
     * Admins often enter "vMenu" as the catalog/display or uninstall name,
     * while the GitHub release URL points to "vMenu-3.8.21.zip". If we use
     * the display name for the pull/extract step, Pelican will not see a .zip
     * and extraction is skipped. For archive URLs, the URL basename wins unless
     * the catalog file name is already an archive filename.
     *
     * @param array<string, mixed> $item
     */
    protected function resolveDownloadFileName(array $item): string
    {
        $catalogFileName = $this->cleanFileName((string) ($item['file_name'] ?? ''));
        $installUrl = (string) ($item['install_url'] ?? '');
        $urlFileName = $this->githubArchiveFileNameFromUrl($installUrl) ?? $this->filenameFromUrl($installUrl);

        if ($urlFileName && Str::endsWith(Str::lower($urlFileName), '.zip')) {
            return $urlFileName;
        }

        if ($catalogFileName !== '' && $catalogFileName !== 'mod.jar') {
            return $catalogFileName;
        }

        return $urlFileName ?: 'mod.jar';
    }

    protected function githubArchiveFileNameFromUrl(string $url): ?string
    {
        $archiveName = $this->githubArchiveNameFromUrl($url);

        return $archiveName ? $archiveName.'.zip' : null;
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

    protected function cleanFileName(string $fileName): string
    {
        $fileName = str_replace('\\', '/', trim($fileName));
        $fileName = basename($fileName);
        $fileName = str_replace(['..', '/', '\\'], '', $fileName);

        return $fileName !== '' ? $fileName : 'mod.jar';
    }

    protected function ensureDirectoryPath(Server $server, string $directory): void
    {
        $directory = $this->cleanDirectory($directory);

        if ($directory === '/') {
            return;
        }

        $segments = collect(explode('/', trim($directory, '/')))
            ->filter(fn (string $segment) => $segment !== '')
            ->values();

        $path = '/';
        $repository = $this->fileRepository->setServer($server);

        foreach ($segments as $segment) {
            try {
                $repository->createDirectory((string) $segment, $path);
            } catch (Throwable) {
                // Existing folders throw on some Pelican/Wings builds. Ignore here;
                // the following pull request will still fail with the real error if
                // the path cannot be used.
            }

            $path = $this->cleanDirectory(trim($path, '/').'/'.$segment);
        }
    }

    protected function deleteFileIfPresent(Server $server, string $directory, string $fileName): void
    {
        $fileName = $this->cleanFileName($fileName);

        if ($fileName === '') {
            return;
        }

        try {
            $this->fileRepository
                ->setServer($server)
                ->deleteFiles($this->cleanDirectory($directory), [$fileName]);
        } catch (Throwable) {
            // Missing files or already-clean installs should not block a fresh pull.
        }
    }

    protected function pullRemoteFile(Server $server, string $url, string $directory, string $fileName): void
    {
        $timeout = max(30, (int) config('mod-manager.download_timeout', 900));
        $connectTimeout = max(5, (int) config('mod-manager.download_connect_timeout', 30));

        $attributes = [
            'url' => $url,
            'root' => $directory !== '' ? $directory : '/',
            // Always pass the real downloaded archive name. GitHub release
            // links such as /vMenu-3.8.21.zip may save the archive under
            // the URL basename even when the catalog display/uninstall name
            // is just "vMenu". Extraction must target the actual .zip.
            'file_name' => $fileName !== '' ? $fileName : null,
            'use_header' => false,
            // Important: without foreground=true Wings may download the ZIP in
            // the background, so extraction can run before the file exists.
            'foreground' => true,
        ];

        $this->fileRepository
            ->setServer($server)
            ->getHttpClient()
            ->connectTimeout($connectTimeout)
            ->timeout($timeout)
            ->post(
                "/api/servers/{$server->uuid}/files/pull",
                array_filter($attributes, fn ($value) => !is_null($value))
            );
    }

    protected function decompressArchive(string $directory, string $fileName): void
    {
        if (!method_exists($this->fileRepository, 'decompressFile')) {
            throw new Exception('Archive extraction is not supported by this Pelican/Wings version. Disable Extract ZIP after download for this catalog entry.');
        }

        try {
            $this->fileRepository->decompressFile($directory, $fileName);
        } catch (\ArgumentCountError) {
            $this->fileRepository->decompressFile($fileName, $directory);
        }
    }

    protected function uninstallModalDescription(ModRecord $record): string
    {
        $item = $this->catalog->find((string) $record->getKey(), true);

        if (!$item) {
            return trans('mod-manager::mod_manager.actions.uninstall_description', [
                'file' => $record->uninstall_path ?: $record->file_name,
                'directory' => $record->target_directory,
            ]);
        }

        $target = $this->resolveUninstallTarget($item);

        return trans('mod-manager::mod_manager.actions.uninstall_description', [
            'file' => $target['display'],
            'directory' => $target['root'],
        ]);
    }

    /**
     * @param array<string, mixed> $item
     * @return array{root: string, files: array<int, string>, display: string}
     */
    protected function resolveUninstallTarget(array $item): array
    {
        $targetDirectory = $this->cleanDirectory((string) ($item['target_directory'] ?? '/'));
        $downloadFileName = $this->resolveDownloadFileName($item);
        $uninstallPath = $this->cleanUninstallPath((string) ($item['uninstall_path'] ?? ''));

        if ($uninstallPath === '') {
            $uninstallPath = $downloadFileName;
        }

        if ($this->shouldDeleteDedicatedInstallFolder($targetDirectory, $uninstallPath, $downloadFileName)) {
            $folderName = basename($targetDirectory);

            return [
                'root' => $this->parentDirectory($targetDirectory),
                'files' => [$folderName],
                'display' => $folderName,
            ];
        }

        return [
            'root' => $targetDirectory,
            'files' => [$uninstallPath],
            'display' => $uninstallPath,
        ];
    }

    protected function shouldDeleteDedicatedInstallFolder(string $targetDirectory, string $uninstallPath, string $downloadFileName): bool
    {
        if (!$this->targetDirectoryLooksLikeDedicatedModFolder($targetDirectory)) {
            return false;
        }

        $folderName = basename($targetDirectory);
        $lowerUninstallPath = Str::lower($uninstallPath);

        return $lowerUninstallPath === Str::lower($folderName)
            || $lowerUninstallPath === Str::lower($downloadFileName)
            || Str::endsWith($lowerUninstallPath, '.zip');
    }

    protected function cleanDirectory(string $directory): string
    {
        $directory = str_replace('\\', '/', trim($directory));
        $directory = preg_replace('#/+#', '/', $directory) ?: '/';
        $directory = str_replace('..', '', $directory);
        $directory = '/'.trim($directory, '/');

        return $directory === '' ? '/' : $directory;
    }

    protected function cleanUninstallPath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $path = trim(str_replace('..', '', $path), '/');

        return $path;
    }

    protected function targetDirectoryLooksLikeDedicatedModFolder(string $directory): bool
    {
        $segments = collect(explode('/', trim($directory, '/')))
            ->filter(fn (string $segment) => $segment !== '')
            ->values();

        return $segments->count() >= 2;
    }

    protected function parentDirectory(string $directory): string
    {
        $parent = str_replace('\\', '/', dirname($directory));

        return $parent === '' || $parent === '.' ? '/' : $this->cleanDirectory($parent);
    }

    public function uninstall(ModRecord $record): void
    {
        /** @var Server $server */
        $server = Filament::getTenant();
        $item = $this->catalog->find((string) $record->getKey());

        if (!$item || !$this->catalog->isAllowedForServer($item, $server)) {
            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body(trans('mod-manager::mod_manager.notifications.not_allowed'))
                ->send();

            return;
        }

        try {
            $target = $this->resolveUninstallTarget($item);

            $this->fileRepository
                ->setServer($server)
                ->deleteFiles($target['root'], $target['files']);

            Activity::event('server:file.delete')
                ->property('root', $target['root'])
                ->property('files', $target['files'])
                ->property('source', 'mod-manager')
                ->property('mod', $item['name'])
                ->log();

            $this->catalog->markUninstalled($server, (string) $item['id']);

            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.uninstalled'))
                ->success()
                ->body(trans('mod-manager::mod_manager.notifications.uninstalled_body', [
                    'file' => $target['display'],
                    'directory' => $target['root'],
                ]))
                ->send();
        } catch (Throwable $e) {
            report($e);

            Notification::make()
                ->title(trans('mod-manager::mod_manager.notifications.failed'))
                ->danger()
                ->body($e->getMessage())
                ->send();
        }
    }
}
