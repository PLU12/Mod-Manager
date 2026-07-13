<x-filament-panels::page>
    @php
        $mods = $this->getServerModCards();
    @endphp

    <style>
        .pmm-mod-grid {
            display: grid;
            grid-template-columns: repeat(1, minmax(0, 1fr));
            gap: 0.85rem;
        }

        @media (min-width: 900px) {
            .pmm-mod-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1280px) {
            .pmm-mod-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        .pmm-mod-card {
            display: flex;
            min-height: 116px;
            gap: 0.75rem;
            padding: 0.75rem;
            border-radius: 1rem;
            border: 1px solid rgba(148, 163, 184, 0.26);
            background: rgba(255, 255, 255, 0.92);
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
            transition: transform 160ms ease, box-shadow 160ms ease, border-color 160ms ease;
        }

        .dark .pmm-mod-card {
            border-color: rgba(255, 255, 255, 0.10);
            background: rgba(17, 24, 39, 0.88);
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.22);
        }

        .pmm-mod-card:hover {
            transform: translateY(-1px);
            border-color: rgba(99, 102, 241, 0.35);
            box-shadow: 0 8px 20px rgba(15, 23, 42, 0.08);
        }

        .dark .pmm-mod-card:hover {
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.24);
        }

        .pmm-mod-thumb {
            width: 58px;
            height: 58px;
            flex: 0 0 58px;
            overflow: hidden;
            border-radius: 0.8rem;
            background: rgba(148, 163, 184, 0.16);
            border: 1px solid rgba(148, 163, 184, 0.22);
        }

        .dark .pmm-mod-thumb {
            background: rgba(255, 255, 255, 0.06);
            border-color: rgba(255, 255, 255, 0.10);
        }

        .pmm-mod-thumb img {
            display: block;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
        }

        .pmm-mod-fallback {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            height: 100%;
            font-size: 1.15rem;
            font-weight: 800;
            color: rgb(79, 70, 229);
        }

        .dark .pmm-mod-fallback {
            color: rgb(165, 180, 252);
        }

        .pmm-mod-body {
            min-width: 0;
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.55rem;
        }

        .pmm-mod-title {
            margin: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 0.96rem;
            line-height: 1.3rem;
            font-weight: 750;
            color: rgb(17, 24, 39);
        }

        .dark .pmm-mod-title {
            color: rgb(255, 255, 255);
        }

        .pmm-mod-description {
            margin-top: 0.16rem;
            display: -webkit-box;
            overflow: hidden;
            -webkit-box-orient: vertical;
            -webkit-line-clamp: 2;
            font-size: 0.78rem;
            line-height: 1.12rem;
            color: rgb(100, 116, 139);
        }

        .dark .pmm-mod-description {
            color: rgb(156, 163, 175);
        }

        .pmm-mod-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.45rem;
        }

        .pmm-button {
            appearance: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 30px;
            padding: 0.38rem 0.72rem;
            border: 0 !important;
            border-radius: 0.65rem;
            color: #ffffff !important;
            font-size: 0.76rem;
            font-weight: 750;
            line-height: 1;
            text-decoration: none;
            cursor: pointer;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.15);
            transition: transform 120ms ease, filter 120ms ease, opacity 120ms ease;
        }

        .pmm-button:hover {
            filter: brightness(1.06);
        }

        .pmm-button:active {
            transform: translateY(1px);
        }

        .pmm-button:disabled {
            cursor: not-allowed;
            opacity: 0.72;
            transform: none;
            filter: none;
        }

        .pmm-button-install {
            background: #2563eb;
        }

        .pmm-button-installed {
            background: #16a34a;
        }

        .pmm-button-uninstall {
            background: #dc2626;
        }

        .pmm-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
            background: rgba(15, 23, 42, 0.58);
            backdrop-filter: blur(4px);
        }

        .pmm-modal-card {
            width: min(100%, 430px);
            border-radius: 1rem;
            border: 1px solid rgba(148, 163, 184, 0.28);
            background: #ffffff;
            padding: 1rem;
            box-shadow: 0 20px 60px rgba(15, 23, 42, 0.24);
        }

        .dark .pmm-modal-card {
            border-color: rgba(255, 255, 255, 0.10);
            background: rgb(17, 24, 39);
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.42);
        }

        .pmm-modal-title {
            margin: 0;
            font-size: 1rem;
            font-weight: 800;
            color: rgb(17, 24, 39);
        }

        .dark .pmm-modal-title {
            color: #ffffff;
        }

        .pmm-modal-text {
            margin: 0.5rem 0 0;
            font-size: 0.86rem;
            line-height: 1.35rem;
            color: rgb(71, 85, 105);
        }

        .dark .pmm-modal-text {
            color: rgb(209, 213, 219);
        }

        .pmm-modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
            margin-top: 1rem;
        }

        .pmm-modal-button {
            appearance: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 34px;
            padding: 0.48rem 0.82rem;
            border: 0;
            border-radius: 0.65rem;
            font-size: 0.8rem;
            font-weight: 750;
            cursor: pointer;
        }

        .pmm-modal-cancel {
            background: rgba(148, 163, 184, 0.18);
            color: rgb(51, 65, 85);
        }

        .dark .pmm-modal-cancel {
            color: #ffffff;
            background: rgba(255, 255, 255, 0.10);
        }

        .pmm-modal-install {
            background: #2563eb;
            color: #ffffff;
        }

        .pmm-modal-uninstall {
            background: #dc2626;
            color: #ffffff;
        }
    </style>

    <div>
        @if (count($mods) > 0)
            <section class="pmm-mod-grid">
                @foreach ($mods as $mod)
                    <article wire:key="mod-manager-card-{{ $mod['id'] }}" class="pmm-mod-card">
                        <div class="pmm-mod-thumb">
                            @if ($mod['image_url'])
                                <img
                                    src="{{ $mod['image_url'] }}"
                                    alt="{{ $mod['name'] }}"
                                    loading="lazy"
                                />
                            @else
                                <div class="pmm-mod-fallback">
                                    {{ strtoupper(substr($mod['name'], 0, 1)) }}
                                </div>
                            @endif
                        </div>

                        <div class="pmm-mod-body">
                            <div>
                                <h3 class="pmm-mod-title">{{ $mod['name'] }}</h3>
                                <p class="pmm-mod-description">{{ $mod['description'] }}</p>
                            </div>

                            <div class="pmm-mod-actions">
                                @if ($mod['installed'])
                                    <button
                                        type="button"
                                        disabled
                                        class="pmm-button pmm-button-installed"
                                    >
                                        {{ trans('mod-manager::mod_manager.actions.installed') }}
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="openInstallConfirm('{{ $mod['id'] }}')"
                                        wire:loading.attr="disabled"
                                        class="pmm-button pmm-button-install"
                                    >
                                        {{ trans('mod-manager::mod_manager.actions.install') }}
                                    </button>
                                @endif

                                <button
                                    type="button"
                                    wire:click="openUninstallConfirm('{{ $mod['id'] }}')"
                                    wire:loading.attr="disabled"
                                    class="pmm-button pmm-button-uninstall"
                                >
                                    {{ trans('mod-manager::mod_manager.actions.uninstall') }}
                                </button>
                            </div>
                        </div>
                    </article>
                @endforeach
            </section>
        @else
            <section class="rounded-2xl border border-dashed border-gray-300 bg-white p-8 text-center dark:border-white/10 dark:bg-gray-900">
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">{{ trans('mod-manager::mod_manager.empty_heading') }}</h3>
                <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">{{ trans('mod-manager::mod_manager.empty_description') }}</p>
            </section>
        @endif

        @if ($pendingInstall = $this->getPendingInstallMod())
            <div class="pmm-modal-backdrop" wire:key="pmm-install-confirm">
                <div class="pmm-modal-card">
                    <h3 class="pmm-modal-title">{{ trans('mod-manager::mod_manager.cards.install_modal_title', ['name' => $pendingInstall['name']]) }}</h3>
                    <p class="pmm-modal-text">{{ trans('mod-manager::mod_manager.cards.install_modal_body', ['name' => $pendingInstall['name']]) }}</p>

                    <div class="pmm-modal-actions">
                        <button type="button" wire:click="cancelModAction" class="pmm-modal-button pmm-modal-cancel">
                            {{ trans('mod-manager::mod_manager.actions.cancel') }}
                        </button>
                        <button type="button" wire:click="confirmInstallCatalogMod" wire:loading.attr="disabled" class="pmm-modal-button pmm-modal-install">
                            {{ trans('mod-manager::mod_manager.actions.install_now') }}
                        </button>
                    </div>
                </div>
            </div>
        @endif

        @if ($pendingUninstall = $this->getPendingUninstallMod())
            <div class="pmm-modal-backdrop" wire:key="pmm-uninstall-confirm">
                <div class="pmm-modal-card">
                    <h3 class="pmm-modal-title">{{ trans('mod-manager::mod_manager.cards.uninstall_modal_title', ['name' => $pendingUninstall['name']]) }}</h3>
                    <p class="pmm-modal-text">{{ trans('mod-manager::mod_manager.cards.uninstall_modal_body', ['name' => $pendingUninstall['name']]) }}</p>

                    <div class="pmm-modal-actions">
                        <button type="button" wire:click="cancelModAction" class="pmm-modal-button pmm-modal-cancel">
                            {{ trans('mod-manager::mod_manager.actions.cancel') }}
                        </button>
                        <button type="button" wire:click="confirmUninstallCatalogMod" wire:loading.attr="disabled" class="pmm-modal-button pmm-modal-uninstall">
                            {{ trans('mod-manager::mod_manager.actions.uninstall_now') }}
                        </button>
                    </div>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
