<?php

namespace PelicanModManager;

use App\Contracts\Plugins\HasPluginSettings;
use App\Traits\EnvironmentWriterTrait;
use PelicanModManager\Filament\Admin\Pages\ModCatalogPage;
use PelicanModManager\Filament\Server\Pages\ModManagerPage;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Section;

class ModManagerPlugin implements HasPluginSettings, Plugin
{
    use EnvironmentWriterTrait;

    public function getId(): string
    {
        return 'mod-manager';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([
                ModManagerPage::class,
            ]);
        }

        if ($panel->getId() === 'admin') {
            $panel->pages([
                ModCatalogPage::class,
            ]);
        }
    }

    public function boot(Panel $panel): void {}

    public function getSettingsForm(): array
    {
        return [
            Section::make(trans('mod-manager::mod_manager.settings.general'))
                ->description(trans('mod-manager::mod_manager.settings.general_description'))
                ->columns(2)
                ->schema([
                    Toggle::make('enabled')
                        ->label(trans('mod-manager::mod_manager.settings.enabled'))
                        ->helperText(trans('mod-manager::mod_manager.settings.enabled_help'))
                        ->default(config('mod-manager.enabled'))
                        ->inline(false),

                    Toggle::make('allow_unmatched_eggs')
                        ->label(trans('mod-manager::mod_manager.settings.allow_unmatched_eggs'))
                        ->helperText(trans('mod-manager::mod_manager.settings.allow_unmatched_eggs_help'))
                        ->default(config('mod-manager.allow_unmatched_eggs'))
                        ->inline(false),

                    Toggle::make('auto_extract_zips')
                        ->label(trans('mod-manager::mod_manager.settings.auto_extract_zips'))
                        ->helperText(trans('mod-manager::mod_manager.settings.auto_extract_zips_help'))
                        ->default(config('mod-manager.auto_extract_zips'))
                        ->inline(false),

                    Toggle::make('delete_zips_after_extract')
                        ->label(trans('mod-manager::mod_manager.settings.delete_zips_after_extract'))
                        ->helperText(trans('mod-manager::mod_manager.settings.delete_zips_after_extract_help'))
                        ->default(config('mod-manager.delete_zips_after_extract'))
                        ->inline(false),

                    TextInput::make('default_target_directory')
                        ->label(trans('mod-manager::mod_manager.settings.default_target_directory'))
                        ->helperText(trans('mod-manager::mod_manager.settings.default_target_directory_help'))
                        ->default(config('mod-manager.default_target_directory', '/mods'))
                        ->required()
                        ->maxLength(128),

                    TextInput::make('remote_catalog_url')
                        ->label(trans('mod-manager::mod_manager.settings.remote_catalog_url'))
                        ->helperText(trans('mod-manager::mod_manager.settings.remote_catalog_url_help'))
                        ->default(config('mod-manager.remote_catalog_url'))
                        ->url()
                        ->maxLength(2048)
                        ->columnSpanFull(),
                ]),
        ];
    }

    public function saveSettings(array $data): void
    {
        $this->writeToEnvironment([
            'MOD_MANAGER_ENABLED' => (bool) ($data['enabled'] ?? true),
            'MOD_MANAGER_ALLOW_UNMATCHED_EGGS' => (bool) ($data['allow_unmatched_eggs'] ?? true),
            'MOD_MANAGER_AUTO_EXTRACT_ZIPS' => (bool) ($data['auto_extract_zips'] ?? true),
            'MOD_MANAGER_DELETE_ZIPS_AFTER_EXTRACT' => (bool) ($data['delete_zips_after_extract'] ?? true),
            'MOD_MANAGER_DEFAULT_TARGET_DIRECTORY' => $data['default_target_directory'] ?? '/mods',
            'MOD_MANAGER_REMOTE_CATALOG_URL' => $data['remote_catalog_url'] ?? '',
        ]);

        Notification::make()
            ->title(trans('mod-manager::mod_manager.settings.saved'))
            ->success()
            ->body(trans('mod-manager::mod_manager.settings.saved_body'))
            ->send();
    }
}
