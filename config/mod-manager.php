<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Mod Manager
    |--------------------------------------------------------------------------
    |
    | This plugin lets admins build a controlled one-click catalog from GitHub
    | release/raw links. Admin-created entries are saved to:
    |
    | storage/app/pelicanmodmanager/catalog.json
    |
    | Users only see active entries that match their server egg restrictions.
    |
    */

    'enabled' => env('MOD_MANAGER_ENABLED', true),

    /*
    | Optional remote catalog URL. The URL should return either an array of mods
    | or an object like { "mods": [...] }. Local config, admin-created entries,
    | and remote entries are merged. Use a raw GitHub URL for this.
    */
    'remote_catalog_url' => env('MOD_MANAGER_REMOTE_CATALOG_URL', ''),

    /*
    | If true, entries with no egg restrictions appear on every server.
    | If false, entries must specify egg_ids, egg_names, egg_tags, or server_ids.
    */
    'allow_unmatched_eggs' => env('MOD_MANAGER_ALLOW_UNMATCHED_EGGS', true),

    'default_target_directory' => env('MOD_MANAGER_DEFAULT_TARGET_DIRECTORY', '/mods'),

    /*
    | ZIP downloads from GitHub releases are extracted by default. This fixes
    | FiveM resources such as vMenu being left as vMenu-x.x.x.zip in /resources.
    */
    'auto_extract_zips' => env('MOD_MANAGER_AUTO_EXTRACT_ZIPS', true),
    'delete_zips_after_extract' => env('MOD_MANAGER_DELETE_ZIPS_AFTER_EXTRACT', true),

    /*
    | Larger GitHub release/archive ZIP files can take longer than Pelican's
    | default daemon HTTP timeout. These settings control how long the panel
    | waits for Wings to finish /files/pull when foreground downloads are used.
    */
    'download_timeout' => env('MOD_MANAGER_DOWNLOAD_TIMEOUT', 900),
    'download_connect_timeout' => env('MOD_MANAGER_DOWNLOAD_CONNECT_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Built-in Catalog Entries
    |--------------------------------------------------------------------------
    |
    | You can keep this empty and add mods from Admin > Mod Manager > Add Mod.
    |
    | Required: id, name, install_url
    | Recommended: category, description, version, file_name, target_directory
    |
    | Egg restrictions:
    | - egg_ids: [1, 2]
    | - egg_names: ['FiveM', 'Forge', 'Fabric', 'Paper']
    | - egg_tags: ['fivem', 'minecraft', 'forge']
    | - server_ids: ['server-uuid-or-id']
    |
    | ZIP handling:
    | - extract_archive: true extracts .zip files after download if Wings supports it
    | - delete_after_extract: true removes the downloaded .zip after extraction
    | - auto_extract_zips makes .zip extraction happen by default
    | - uninstall_path controls what the uninstall button removes
    |
    */
    // Keep this empty when you want the admin panel to be the only source of mods.
    // This stops sample/config entries from appearing next to admin-created mods.
    'catalog' => [],
];
