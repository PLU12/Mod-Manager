# Pelican Mod Manager

One-click GitHub-based mod installer / uninstaller for Pelican Panel servers.

This version is built for a controlled admin catalog. Admins add a mod/resource from the Pelican admin panel by entering the mod name, GitHub direct download link, allowed egg, and install folder. Users only see mods that match their server egg.

## 1.2.6 update

- Replaced the browser confirm popup with a cleaner in-page confirmation modal for install/uninstall.
- Added installed-state tracking in `storage/app/pelicanmodmanager/installed.json`.
- The Install button now changes to a disabled **Installed** button after a successful install.
- Uninstall clears the installed state so the mod can be installed again.

## 1.2.5 update

- Made the left-side thumbnail smaller.
- Shortened the server mod cards.
- Added a responsive 3-column card grid on large screens.
- Reworked Install and Uninstall into proper compact buttons.
- Kept the server cards simple: image, name, description, Install, and Uninstall only.

## 1.2.2 update

- Removed the server-side summary/stat boxes: Available, Categories, and Server egg.
- Removed the Browse categories area, category filter buttons, and Search mods box.
- Server-side Mod Manager now only shows the available mod cards.
- Kept category/version/ZIP badges on the cards and kept the existing install/uninstall logic.

## What changed

- Namespace changed from `EVH\\ModManager` to `PelicanModManager`.
- Admin page now has **Add Mod**, **Edit**, and **Delete** for admin-created catalog entries.
- Admin-created entries are stored in:

```text
storage/app/pelicanmodmanager/catalog.json
```

- Users can one-click **Install** and **Uninstall** from the card-only server page. Install/uninstall uses an in-page confirmation modal instead of a browser popup.
- Supports direct GitHub release asset links such as:

```text
https://github.com/TomGrobbe/vMenu/releases/download/v3.8.21/vMenu-3.8.21.zip
```

- Supports install folders like `/mods`, `/plugins`, `/resources`, or any folder inside the server files.
- Supports egg restrictions by egg ID, egg name, egg tag, egg UUID, or server ID.
- ZIP downloads are pulled in foreground mode, then auto-extracted by default.
- GitHub ZIP releases can be deleted after extraction so users do not get left with only `vMenu-3.8.21.zip`.

## Install

1. Upload `mod-manager.zip` in Pelican Admin > Plugins > Import.
2. Or manually extract the `mod-manager` folder into:

```bash
/var/www/pelican/plugins
```

3. From `/var/www/pelican`, run:

```bash
php artisan p:plugin:install
```

4. Select `mod-manager`.
5. Clear cache:

```bash
php artisan optimize:clear
```

## Add a mod from the admin panel

Go to:

```text
Admin Panel > Mod Manager > Add Mod
```

Fill in:

| Field | Example |
|---|---|
| Mod name | vMenu |
| GitHub download link | `https://github.com/TomGrobbe/vMenu/releases/download/v3.8.21/vMenu-3.8.21.zip` |
| Category | FiveM Resources |
| Version | 3.8.21 |
| Card image URL | Optional direct image link, for example a raw GitHub image URL. |
| Install folder | `/resources` for ZIPs that already contain a resource folder, or `/resources/vMenu` when the ZIP contents should extract directly inside a dedicated vMenu folder. |
| Downloaded file name | Leave blank recommended. The installer will use `vMenu-3.8.21.zip` from the GitHub URL automatically. |
| Allowed egg IDs | `15` |
| Allowed egg names | `FiveM` |
| Allowed egg tags | `fivem` |
| Uninstall file/folder name | Leave blank for `/resources/vMenu`, or use `vMenu` when installing into `/resources`. |
| Extract ZIP after download | On for ZIP resources. This is enabled by default. |
| Delete ZIP after extraction | On if you do not want to keep the ZIP file. This is enabled by default. |

For Minecraft plugins, use `/plugins`.

For Forge/Fabric mods, use `/mods`.

For FiveM resources, use `/resources`.

## vMenu example

A vMenu entry could look like this:

```json
{
  "name": "vMenu",
  "category": "FiveM Resources",
  "version": "3.8.21",
  "install_url": "https://github.com/TomGrobbe/vMenu/releases/download/v3.8.21/vMenu-3.8.21.zip",
  "image_url": "https://raw.githubusercontent.com/YOUR-ORG/YOUR-REPO/main/images/vmenu.png",
  "file_name": "vMenu-3.8.21.zip",
  "target_directory": "/resources/vMenu",
  "uninstall_path": "vMenu",
  "egg_names": ["FiveM"],
  "egg_tags": ["fivem"],
  "extract_archive": true,
  "delete_after_extract": true,
  "active": true
}
```

This plugin sends the pull request with `foreground=true` so Wings finishes downloading the ZIP before the plugin asks Wings to extract it. It also uses the actual GitHub ZIP filename for extraction, so entries named `Vmenu` still extract `vMenu-3.8.21.zip` correctly.


### Uninstall behaviour for ZIPs without a folder

Some FiveM ZIP files, including vMenu, do not include a top-level `vMenu` folder. For those, set the install folder to the final folder you want:

```text
/resources/vMenu
```

The installer extracts the ZIP contents into `/resources/vMenu`. When uninstalling, the plugin now deletes `/resources/vMenu` by calling delete on root `/resources` with file/folder `vMenu`. It will not delete the full `/resources` folder.

If ZIP extraction is not supported by your Pelican/Wings version, turn off **Extract ZIP after download**. In that case, the installer will download the ZIP into the folder you set, but it will not unpack it.

If you already added vMenu before installing this update, edit the existing entry and make sure **Extract ZIP after download** and **Delete ZIP after extraction** are both enabled, then reinstall it.

## Built-in config catalog

You can still add built-in entries in:

```text
plugins/mod-manager/config/mod-manager.php
```

But the recommended way is using the admin page, because it saves to `storage/app/pelicanmodmanager/catalog.json` and does not require editing PHP files.

## Remote GitHub catalog

You can also host a JSON catalog on GitHub and paste the raw URL into plugin settings or `.env`:

```env
MOD_MANAGER_REMOTE_CATALOG_URL=https://raw.githubusercontent.com/YOUR-ORG/YOUR-REPO/main/catalog.json
MOD_MANAGER_AUTO_EXTRACT_ZIPS=true
MOD_MANAGER_DELETE_ZIPS_AFTER_EXTRACT=true
```

JSON format:

```json
{
  "mods": [
    {
      "id": "my-mod",
      "name": "My Mod",
      "category": "Fabric Mods",
      "install_url": "https://github.com/YOUR-ORG/YOUR-REPO/releases/download/v1.0.0/my-mod.jar",
      "image_url": "https://raw.githubusercontent.com/YOUR-ORG/YOUR-REPO/main/images/my-mod.png",
      "file_name": "my-mod.jar",
      "target_directory": "/mods",
      "egg_names": ["Fabric"],
      "active": true
    }
  ]
}
```

## Egg restriction options

Use one or more of these fields:

```php
'egg_ids' => [15, 21],
'egg_names' => ['FiveM', 'Fabric', 'Forge', 'Paper'],
'egg_tags' => ['fivem', 'minecraft', 'fabric'],
'egg_uuids' => ['egg-uuid-here'],
'server_ids' => ['server-uuid-or-id'],
```

If no restrictions are set, the mod appears on every egg when:

```env
MOD_MANAGER_ALLOW_UNMATCHED_EGGS=true
```
