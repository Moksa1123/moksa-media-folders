# Moksa Media Folders (`moksa-media-folders`)

Zero-custom-table WordPress media library folders with drag-and-drop organization, smart sorting, a REST API, lossless migration from six folder plugins, and a dynamic folder gallery block.

> This repository holds the same files as the WordPress.org package (no build step required), plus this README and the directory artwork in `.wordpress-org/`. Drop the `moksa-media-folders/` folder into `wp-content/plugins/` and activate.

- **Requires:** WordPress 7.0+ (tested up to 7.2) · PHP 8.2+
- **Version:** 1.0.0 · **License:** GPLv2 or later
- **Zero telemetry:** Makes zero outbound HTTP requests and loads **0 KB** on non-media admin screens.

---

## Key Features

- **Zero Custom Tables** — Powered by a native hierarchical taxonomy (`mkmf_folder`) and term meta (`_mkmf_order`, `_mkmf_color`), keeping database backups and migrations clean.
- **0 KB on Non-Media Screens** — CSS and JS load strictly on `upload.php` and pages that invoke `wp_enqueue_media()`.
- **Works Everywhere `wp.media` Opens** — Full folder sidebar in Media Library Grid mode, List mode (`upload.php?mode=list` with folder column, dropdown filter, and bulk move actions), Block Editor (Gutenberg), Classic Editor, WooCommerce product galleries, and custom admin pages.
- **Drag & Drop + Upload-to-Folder** — Drag single or multiple media items directly into folders, drag folders to nest or move to root, and automatically assign newly uploaded files to the active folder.
- **Desktop-Grade Sidebar UX** — Right-click context menu, drag-to-resize sidebar width, one-click expand/collapse all, include-subfolders toggle, startup/last-opened folder memory, color tags, inline rename, instant search, and ZIP download.
- **Multi-Dimensional Smart Sorting** — Sort folders A–Z or Z–A, and sort media by date, title, filename, or file size (largest/smallest) inside Grid mode and `wp.media` modals. List mode sorts by title, date, and file size from its column headings. Filename and file size sorting work for up to 5,000 files in the current view; with more, files are shown newest first.
- **Attachment Details & User-Based Isolation** — Quick folder dropdown inside the Attachment Details panel and edit screen, plus optional User-Based Folder Isolation so non-administrators only see their own folders and files in the folder tree and the media list. It keeps each library tidy; it is not access control: users who can edit other people's files, such as editors, can still change where those files are filed.
- **One-Click Lossless Migration** — Idempotently imports folder trees and file assignments from FileBird (Free/Pro), Premio Folders / Folders Pro, HappyFiles, Real Media Library, Wicked Folders, and CatFolders. The other plugin's data is only read, never changed or deleted. FileBird, Real Media Library and CatFolders must be active during the import.
- **Cross-Site Resilient JSON Export / Import** — Matches attachments across sites by relative `_wp_attached_file` path first, then SHA-1 digest. Attachment IDs are only used for files exported from the same site whose file name still matches and whose content is not known to be different. Files that cannot be matched, for example after converting them to another format, are counted in the result and need to be filed by hand.
- **Dynamic Gutenberg Block (`moksa/folder-gallery`)** — Render a responsive 2–6 column CSS Grid gallery directly from any folder.

---

## REST API Quick Reference (`moksa-folders/v1`)

All endpoints require WordPress authentication (Application Passwords or logged-in cookie + `X-WP-Nonce`) and `upload_files` capability (admin tools require `manage_options`).

| Method | Endpoint | Description |
| --- | --- | --- |
| `GET` | `/wp-json/moksa-folders/v1/tree` | Full folder tree, order, colors, and counts |
| `POST` | `/wp-json/moksa-folders/v1/folders` | Create a folder (`name`, `parent`, `color`) |
| `PATCH` | `/wp-json/moksa-folders/v1/folders/{id}` | Rename, move parent, update color or order |
| `DELETE` | `/wp-json/moksa-folders/v1/folders/{id}` | Delete a folder (never deletes media files) |
| `POST` | `/wp-json/moksa-folders/v1/folders/reorder` | Batch update folder parent and set a custom folder order (REST only) |
| `POST` | `/wp-json/moksa-folders/v1/folders/sort` | Sort folders alphabetically (`asc` or `desc`) |
| `POST` | `/wp-json/moksa-folders/v1/assign` | Assign `attachment_ids` to `folder_id` (`0` = Uncategorized) |
| `POST` | `/wp-json/moksa-folders/v1/ensure-path` | Idempotent `mkdir -p` folder creation (`path`, `delimiter`) |
| `POST` | `/wp-json/moksa-folders/v1/upload` | Multipart file upload with `folder_id` or `path` and SHA-1 deduplication (`dedupe=true`) |
| `GET` | `/wp-json/moksa-folders/v1/folders/{id}/zip` | Stream folder files as ZIP (`?include_children=true`) |

---

## Migration: Supported Versions

FileBird, Real Media Library and CatFolders are read through their own PHP code. The importer was tested with FileBird 6.6.0, Real Media Library (Lite) 4.23.16 and CatFolders 2.5.8. Other versions are still attempted and marked as not verified; if a version cannot be read, use the JSON export/import instead. When FileBird or CatFolders keeps separate folders per user, only the shared folders are imported.

Premio Folders, HappyFiles and Wicked Folders store folders as WordPress taxonomies and can be imported even after they are deactivated. The Premio Folders import was tested with version 3.3.2. The HappyFiles and Wicked Folders imports have not been tested with the real plugins yet.

Each file can be in one folder only. If you have already sorted a file in Moksa Media Folders and the other plugin also has it in a folder, the import moves it to the imported folder.

---

## Uninstall

Uninstalling keeps your folders by default. To remove all folder data, enable "Delete all folder data on plugin uninstall" under **Media → Folder Tools** before uninstalling. Media files are never deleted.

---

## Installation

1. Download or clone this repository into `/wp-content/plugins/moksa-media-folders/`.
2. Activate **Moksa Media Folders** in WordPress Plugins.
3. Open **Media → Library** to organize your files, or go to **Media → Folder Tools** to migrate from an existing folder plugin.

---

## License

GPLv2 or later — see [LICENSE](LICENSE).
