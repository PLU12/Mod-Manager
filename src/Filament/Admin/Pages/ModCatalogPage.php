<?php

namespace PelicanModManager\Filament\Admin\Pages;

use PelicanModManager\Models\ModRecord;
use PelicanModManager\Services\ModCatalog;
use Filament\Actions\Action;
use Filament\Schemas\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class ModCatalogPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'mod-manager::filament.pages.mod-catalog';

    protected static ?string $slug = 'mod-manager';

    protected static ?int $navigationSort = 95;

    public string $category = 'all';

    protected ModCatalog $catalog;

    public function boot(ModCatalog $catalog): void
    {
        $this->catalog = $catalog;
    }

    public function getTitle(): string
    {
        return trans('mod-manager::mod_manager.admin_title');
    }

    public static function getNavigationLabel(): string
    {
        return trans('mod-manager::mod_manager.admin_navigation');
    }

    public function getHeading(): string
    {
        return trans('mod-manager::mod_manager.admin_heading');
    }

    public static function getNavigationIcon(): string
    {
        return 'tabler-package-import';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => ModRecord::query()
                ->where('source', 'admin')
                ->when($this->category !== 'all', fn (Builder $query) => $query->where('category', $this->category))
                ->orderBy('category')
                ->orderBy('name'))
            ->columns([
                TextColumn::make('name')
                    ->label(trans('mod-manager::mod_manager.table.name'))
                    ->weight('bold')
                    ->description(fn (ModRecord $record) => Str::limit($record->description ?? '', 90))
                    ->searchable(),
                TextColumn::make('category')
                    ->label(trans('mod-manager::mod_manager.table.category'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('version')
                    ->label(trans('mod-manager::mod_manager.table.version')),
                TextColumn::make('target_directory')
                    ->label(trans('mod-manager::mod_manager.table.target'))
                    ->badge()
                    ->color('gray'),
                TextColumn::make('file_name')
                    ->label(trans('mod-manager::mod_manager.table.file'))
                    ->searchable(),
                TextColumn::make('image_url')
                    ->label(trans('mod-manager::mod_manager.table.image'))
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->limit(40),
                TextColumn::make('uninstall_path')
                    ->label(trans('mod-manager::mod_manager.table.uninstall_path'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('restriction_summary')
                    ->label(trans('mod-manager::mod_manager.table.eggs'))
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('auto_inject_server_cfg')
                    ->label(trans('mod-manager::mod_manager.table.server_cfg'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Injects server.cfg' : 'No inject')
                    ->color(fn ($state) => $state ? 'success' : 'gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('server_cfg_ensure_name')
                    ->label(trans('mod-manager::mod_manager.table.ensure_name'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('active')
                    ->label(trans('mod-manager::mod_manager.table.active'))
                    ->badge()
                    ->formatStateUsing(fn ($state) => $state ? 'Active' : 'Hidden')
                    ->color(fn ($state) => $state ? 'success' : 'gray'),
            ])
            ->searchable()
            ->searchPlaceholder(trans('mod-manager::mod_manager.search_placeholder'))
            ->recordActions([
                Action::make('edit')
                    ->label(trans('mod-manager::mod_manager.actions.edit'))
                    ->icon('tabler-pencil')
                    ->color('primary')
                    ->visible(fn (ModRecord $record) => $record->source === 'admin')
                    ->fillForm(fn (ModRecord $record) => $this->recordFormData($record))
                    ->modalWidth('7xl')
                    ->schema($this->modFormSchema())
                    ->action(function (ModRecord $record, array $data): void {
                        $updated = $this->catalog->updateAdminItem((string) $record->getKey(), $data);

                        Notification::make()
                            ->title($updated ? trans('mod-manager::mod_manager.notifications.catalog_updated') : trans('mod-manager::mod_manager.notifications.failed'))
                            ->{$updated ? 'success' : 'danger'}()
                            ->send();

                        $this->resetTable();
                    }),

                Action::make('delete')
                    ->label(trans('mod-manager::mod_manager.actions.delete'))
                    ->icon('tabler-trash')
                    ->color('danger')
                    ->visible(fn (ModRecord $record) => $record->source === 'admin')
                    ->requiresConfirmation()
                    ->modalHeading(fn (ModRecord $record) => trans('mod-manager::mod_manager.actions.delete_heading', ['name' => $record->name]))
                    ->action(function (ModRecord $record): void {
                        $deleted = $this->catalog->deleteAdminItem((string) $record->getKey());

                        Notification::make()
                            ->title($deleted ? trans('mod-manager::mod_manager.notifications.catalog_deleted') : trans('mod-manager::mod_manager.notifications.failed'))
                            ->{$deleted ? 'success' : 'danger'}()
                            ->send();

                        $this->resetTable();
                    }),

                Action::make('github')
                    ->label(trans('mod-manager::mod_manager.actions.github'))
                    ->icon('tabler-brand-github')
                    ->color('gray')
                    ->url(fn (ModRecord $record) => $record->homepage_url ?: $record->install_url)
                    ->openUrlInNewTab(),
            ])
            ->headerActions([
                Action::make('add_mod')
                    ->label(trans('mod-manager::mod_manager.actions.add_mod'))
                    ->icon('tabler-plus')
                    ->color('primary')
                    ->modalWidth('7xl')
                    ->schema($this->modFormSchema())
                    ->action(function (array $data): void {
                        $item = $this->catalog->createAdminItem($data);

                        Notification::make()
                            ->title(trans('mod-manager::mod_manager.notifications.catalog_added'))
                            ->success()
                            ->body(trans('mod-manager::mod_manager.notifications.catalog_added_body', ['name' => $item['name']]))
                            ->send();

                        $this->resetTable();
                    }),

                Action::make('filters')
                    ->label(trans('mod-manager::mod_manager.filters.label'))
                    ->icon('tabler-filter')
                    ->color('gray')
                    ->fillForm(['category' => $this->category])
                    ->schema([
                        Select::make('category')
                            ->label(trans('mod-manager::mod_manager.filters.category'))
                            ->options(array_merge([
                                'all' => trans('mod-manager::mod_manager.filters.all_categories'),
                            ], $this->catalog->adminCategoryOptions()))
                            ->required()
                            ->native(false),
                    ])
                    ->action(function (array $data): void {
                        $this->category = $data['category'] ?? 'all';
                        $this->resetTable();
                    }),
            ])
            ->paginated([10, 25, 50, 100])
            ->defaultPaginationPageOption(25)
            ->emptyStateIcon('tabler-package-off')
            ->emptyStateHeading(trans('mod-manager::mod_manager.empty_heading'))
            ->emptyStateDescription(trans('mod-manager::mod_manager.empty_description'));
    }

    /**
     * @return array<int, mixed>
     */
    protected function modFormSchema(): array
    {
        return [
            Section::make(trans('mod-manager::mod_manager.form.sections.basic'))
                ->description(trans('mod-manager::mod_manager.form.sections.basic_help'))
                ->schema([
                    TextInput::make('name')
                        ->label(trans('mod-manager::mod_manager.form.name'))
                        ->required()
                        ->maxLength(120),

                    TextInput::make('category')
                        ->label(trans('mod-manager::mod_manager.form.category'))
                        ->default('General')
                        ->required()
                        ->maxLength(80),

                    TextInput::make('version')
                        ->label(trans('mod-manager::mod_manager.form.version'))
                        ->default('latest')
                        ->maxLength(80),

                    Toggle::make('active')
                        ->label(trans('mod-manager::mod_manager.form.active'))
                        ->default(true)
                        ->inline(false),
                ])
                ->columns(4),

            Section::make(trans('mod-manager::mod_manager.form.sections.install'))
                ->description(trans('mod-manager::mod_manager.form.sections.install_help'))
                ->schema([
                    TextInput::make('install_url')
                        ->label(trans('mod-manager::mod_manager.form.install_url'))
                        ->helperText(trans('mod-manager::mod_manager.form.install_url_help'))
                        ->required()
                        ->url()
                        ->maxLength(2048)
                        ->columnSpanFull(),

                    TextInput::make('image_url')
                        ->label(trans('mod-manager::mod_manager.form.image_url'))
                        ->helperText(trans('mod-manager::mod_manager.form.image_url_help'))
                        ->url()
                        ->maxLength(2048)
                        ->columnSpanFull(),

                    TextInput::make('target_directory')
                        ->label(trans('mod-manager::mod_manager.form.target_directory'))
                        ->helperText(trans('mod-manager::mod_manager.form.target_directory_help'))
                        ->default(config('mod-manager.default_target_directory', '/mods'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('file_name')
                        ->label(trans('mod-manager::mod_manager.form.file_name'))
                        ->helperText(trans('mod-manager::mod_manager.form.file_name_help'))
                        ->maxLength(255),

                    TextInput::make('uninstall_path')
                        ->label(trans('mod-manager::mod_manager.form.uninstall_path'))
                        ->helperText(trans('mod-manager::mod_manager.form.uninstall_path_help'))
                        ->maxLength(255)
                        ->columnSpanFull(),
                ])
                ->columns(2),

            Section::make(trans('mod-manager::mod_manager.form.sections.eggs'))
                ->description(trans('mod-manager::mod_manager.form.sections.eggs_help'))
                ->schema([
                    TextInput::make('egg_ids')
                        ->label(trans('mod-manager::mod_manager.form.egg_ids'))
                        ->helperText(trans('mod-manager::mod_manager.form.egg_ids_help'))
                        ->maxLength(255),

                    TextInput::make('egg_names')
                        ->label(trans('mod-manager::mod_manager.form.egg_names'))
                        ->helperText(trans('mod-manager::mod_manager.form.egg_names_help'))
                        ->maxLength(255),

                    TextInput::make('egg_tags')
                        ->label(trans('mod-manager::mod_manager.form.egg_tags'))
                        ->helperText(trans('mod-manager::mod_manager.form.egg_tags_help'))
                        ->maxLength(255),
                ])
                ->columns(3),

            Section::make(trans('mod-manager::mod_manager.form.sections.options'))
                ->description(trans('mod-manager::mod_manager.form.sections.options_help'))
                ->schema([
                    Toggle::make('extract_archive')
                        ->label(trans('mod-manager::mod_manager.form.extract_archive'))
                        ->helperText(trans('mod-manager::mod_manager.form.extract_archive_help'))
                        ->default(true)
                        ->inline(false),

                    Toggle::make('delete_after_extract')
                        ->label(trans('mod-manager::mod_manager.form.delete_after_extract'))
                        ->helperText(trans('mod-manager::mod_manager.form.delete_after_extract_help'))
                        ->default(true)
                        ->inline(false),
                ])
                ->columns(2),

            Section::make(trans('mod-manager::mod_manager.form.sections.server_cfg'))
                ->description(trans('mod-manager::mod_manager.form.sections.server_cfg_help'))
                ->schema([
                    Toggle::make('auto_inject_server_cfg')
                        ->label(trans('mod-manager::mod_manager.form.auto_inject_server_cfg'))
                        ->helperText(trans('mod-manager::mod_manager.form.auto_inject_server_cfg_help'))
                        ->default(false)
                        ->inline(false),

                    TextInput::make('server_cfg_ensure_name')
                        ->label(trans('mod-manager::mod_manager.form.server_cfg_ensure_name'))
                        ->helperText(trans('mod-manager::mod_manager.form.server_cfg_ensure_name_help'))
                        ->maxLength(120),

                    TextInput::make('server_cfg_path')
                        ->label(trans('mod-manager::mod_manager.form.server_cfg_path'))
                        ->helperText(trans('mod-manager::mod_manager.form.server_cfg_path_help'))
                        ->default('/server.cfg')
                        ->maxLength(255),
                ])
                ->columns(3),

            Textarea::make('description')
                ->label(trans('mod-manager::mod_manager.form.description'))
                ->rows(2)
                ->columnSpanFull(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function recordFormData(ModRecord $record): array
    {
        $item = $this->catalog->find((string) $record->getKey(), true) ?? [];

        return [
            'name' => (string) ($item['name'] ?? $record->name),
            'install_url' => (string) ($item['install_url'] ?? $record->install_url),
            'category' => (string) ($item['category'] ?? $record->category),
            'version' => (string) ($item['version'] ?? $record->version),
            'target_directory' => (string) ($item['target_directory'] ?? $record->target_directory),
            'file_name' => (string) ($item['file_name'] ?? $record->file_name),
            'image_url' => (string) ($item['image_url'] ?? $record->image_url),
            'egg_ids' => implode(', ', (array) ($item['egg_ids'] ?? [])),
            'egg_names' => implode(', ', (array) ($item['egg_names'] ?? [])),
            'egg_tags' => implode(', ', (array) ($item['egg_tags'] ?? [])),
            'uninstall_path' => (string) ($item['uninstall_path'] ?? $record->uninstall_path),
            'extract_archive' => (bool) ($item['extract_archive'] ?? true),
            'delete_after_extract' => (bool) ($item['delete_after_extract'] ?? false),
            'auto_inject_server_cfg' => (bool) ($item['auto_inject_server_cfg'] ?? false),
            'server_cfg_path' => (string) ($item['server_cfg_path'] ?? '/server.cfg'),
            'server_cfg_ensure_name' => (string) ($item['server_cfg_ensure_name'] ?? ''),
            'active' => (bool) ($item['active'] ?? true),
            'description' => (string) ($item['description'] ?? $record->description),
        ];
    }
}
