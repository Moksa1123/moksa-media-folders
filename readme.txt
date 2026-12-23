=== Moksa Media Folders ===
Contributors: moksa0923
Tags: media library, media folders, media organizer, folders, rest api
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Zero-custom-table WordPress media library folders with drag-and-drop, smart sorting, ERP REST API, lossless migration, and gallery block.

== Description ==

**Moksa Media Folders** is a fast, open-source WordPress media organizer built purely on native WordPress taxonomies and term metadata — zero custom database tables, zero telemetry, and **0 KB loaded on non-media admin pages**.

= Key Features =

* **Zero Custom Tables** — Powered by a native hierarchical taxonomy (`mkmf_folder`) and term meta (`_mkmf_order`, `_mkmf_color`), keeping backups and migrations clean.
* **0 KB on Non-Media Screens** — CSS and JS load strictly on `upload.php` and pages that invoke `wp_enqueue_media()`. Folder trees are fetched and cached via REST API rather than injected inline into every admin page.
* **Works Everywhere `wp.media` Opens** — Full folder sidebar in Media Library Grid mode, List mode (`upload.php?mode=list` with folder column, dropdown filter, and bulk move actions), Block Editor (Gutenberg), Classic Editor, WooCommerce product galleries, and custom admin pages.
* **Drag & Drop + Upload-to-Folder** — Drag single or multiple media items directly into folders, drag folders to nest or move to root, and automatically assign newly uploaded files to the currently active folder.
* **Desktop-Grade Sidebar UX** — Right-click context menu, drag-to-resize sidebar width, one-click expand/collapse all, include-subfolders view toggle, startup/last-opened folder memory, color tags, inline rename, instant search, and ZIP download.
* **Multi-Dimensional Smart Sorting** — Sort folders A–Z or Z–A, and sort media by date, title, filename, or file size (largest/smallest) inside Grid mode and `wp.media` modals. List mode sorts by title, date, and file size from its column headings. Filename and file size sorting work for up to 5,000 files in the current view; with more, files are shown newest first.
* **Attachment Details & User-Based Isolation** — Quick folder dropdown inside the Attachment Details panel and edit screen, plus optional User-Based Folder Isolation so non-administrators only see their own folders and files in the folder tree and the media list. It keeps each library tidy; it is not access control (see the FAQ).
* **ERP & Automation REST API (`moksa-folders/v1`)**:
  * `POST /ensure-path` — Idempotent `mkdir -p` folder creation from slash-delimited paths (e.g., `Products/2027-SS/SKU-1001`).
  * `POST /upload` — Direct multipart upload into a folder or path with automatic **SHA-1 deduplication** (`_mkmf_sha1`), reusing attachments you can edit instead of duplicating files.
  * `GET /folders/{id}/zip` — Download folder contents as a ZIP archive.
* **One-Click Lossless Migration** — Idempotently imports folder trees and file assignments from FileBird (Free/Pro), Premio Folders / Folders Pro, HappyFiles, Real Media Library, Wicked Folders, and CatFolders. The other plugin's data is only read, never changed or deleted. FileBird, Real Media Library and CatFolders must be active during the import.
* **Cross-Site Resilient JSON Export / Import** — Matches attachments across sites by relative `_wp_attached_file` path first, then SHA-1 digest, so changed attachment IDs do not break folder assignments. Attachment IDs are only used as a last resort, for files exported from the same site whose file name still matches and whose content is not known to be different. Files that cannot be matched, for example after converting them to another format, are counted in the result and need to be filed by hand.
* **Dynamic Gutenberg Block (`moksa/folder-gallery`)** — Render a responsive 2–6 column CSS Grid gallery directly from any folder.

= REST API Quick Reference =

All endpoints require WordPress authentication (Application Passwords or logged-in cookie + `X-WP-Nonce`) and `upload_files` capability (admin tools require `manage_options`).

* `GET /wp-json/moksa-folders/v1/tree` — Full folder tree, order, colors, and counts.
* `POST /wp-json/moksa-folders/v1/folders` — Create a folder (`name`, `parent`, `color`).
* `PATCH /wp-json/moksa-folders/v1/folders/{id}` — Rename, move parent, update color or order.
* `DELETE /wp-json/moksa-folders/v1/folders/{id}` — Delete a folder (never deletes media files).
* `POST /wp-json/moksa-folders/v1/folders/reorder` — Batch update folder parent and set a custom folder order (REST only).
* `POST /wp-json/moksa-folders/v1/folders/sort` — Sort folders alphabetically (`asc` or `desc`).
* `POST /wp-json/moksa-folders/v1/assign` — Assign `attachment_ids` to `folder_id` (`0` = Uncategorized).
* `POST /wp-json/moksa-folders/v1/ensure-path` — Resolve or create nested folder path (`path`, `delimiter`).
* `POST /wp-json/moksa-folders/v1/upload` — Multipart file upload with `folder_id` or `path` and `dedupe=true`.
* `GET /wp-json/moksa-folders/v1/folders/{id}/zip` — Stream folder files as ZIP (`?include_children=true`).

= Source Code =

Source code and issue tracker: [github.com/Moksa1123/moksa-media-folders](https://github.com/Moksa1123/moksa-media-folders).

== Installation ==

1. Upload the `moksa-media-folders` folder to `/wp-content/plugins/` or install it directly from the WordPress Plugins screen.
2. Activate the plugin.
3. Open **Media → Library** to organize your files, or go to **Media → Folder Tools** to migrate from an existing folder plugin.

== Frequently Asked Questions ==

= Will deleting a folder delete my images or break image URLs? =

Never. Folders are virtual WordPress taxonomy terms. Deleting a folder only removes the virtual grouping and moves its items back to Uncategorized — your physical files and URLs remain untouched.

= Is migration from FileBird or Premio Folders safe to run more than once? =

Yes. All migrations are idempotent and read-only on the source plugin's data. Running a migration again matches existing folders instead of creating duplicates, and never deletes source plugin tables or terms.

Each file can be in one folder only. If you have already sorted a file in Moksa Media Folders and the other plugin also has it in a folder, the import moves it to the imported folder.

= Which versions of the other folder plugins are supported? =

FileBird, Real Media Library and CatFolders are read through their own PHP code, so they must be active while you import. The importer was tested with FileBird 6.6.0, Real Media Library (Lite) 4.23.16 and CatFolders 2.5.8. Other versions are still attempted and marked as not verified; if a version cannot be read, use the JSON export/import instead. When FileBird or CatFolders keeps separate folders per user, only the shared folders are imported.

Premio Folders, HappyFiles and Wicked Folders store folders as WordPress taxonomies and can be imported even after they are deactivated. The Premio Folders import was tested with version 3.3.2. The HappyFiles and Wicked Folders imports have not been tested with the real plugins yet.

= Why does sorting by file name or size fall back to newest first? =

File name and file size sorting is done after collecting the matching files, which is limited to 5,000 files per view to keep the media library fast. Open a folder, or narrow the view with search or type filters, to sort larger libraries by name or size.

= Who can change folders? =

By default everyone who can upload files (authors, editors, administrators) shares one folder tree. They can create, rename, move, and delete any folder, and add their own files to it. Deleting a folder never deletes files. If you show a folder on a page with the gallery block, the page follows the folder: files added to it appear on the page.

To give each person their own folders, turn on User-Based Folder Isolation under **Media → Folder Tools**.

= Does User-Based Folder Isolation protect private files? =

No. It keeps each person's media library tidy and is not a security boundary, so do not rely on it for confidential files. When it is on:

* Non-administrators only see their own folders and files in the folder tree and the media list.
* A folder that also holds folders or files of other people can only be deleted by someone who can manage them.
* Editing other details of a file, such as its title, does not change its folder.
* Authors can move files they uploaded, including files an administrator has already put in a folder. They cannot move files uploaded by other people.
* Roles that can edit other people's files, such as editors, keep that WordPress permission and can still change which folder those files are in.

= Does this plugin phone home or collect telemetry? =

No. Moksa Media Folders makes zero outbound HTTP requests and collects zero telemetry.

= What happens when I uninstall the plugin? =

By default, uninstalling the plugin preserves your folder terms so you do not accidentally lose your organization. If you want a complete cleanup, enable "Delete all folder data on plugin uninstall" under **Media → Folder Tools** before uninstalling.

== Screenshots ==

1. Media Library grid view with the folder tree: nested folders, color tags, folder search, and item counts.
2. The same folder tree inside the media modal, opened here from an Image block, with a Folder dropdown in the attachment details.
3. Drag files onto a folder to move them. Right-click a folder to add a subfolder, rename it, change its color tag, download it as a ZIP, or delete it.
4. List view with a Folder column and bulk "Move to" actions.
5. The Moksa Folder Gallery block shows the images of a chosen folder.
6. Media → Folder Tools: migration from other folder plugins (Premio Folders detected in this example), JSON export/import, and settings.

== Changelog ==

= 1.0.0 =
* Initial release: native taxonomy folder engine, universal wp.media modal & list-mode UI, drag-and-drop, upload-to-folder, ERP REST API (ensure-path, SHA-1 deduplicated upload, ZIP download), lossless migration from six folder plugins, cross-site JSON export/import, and dynamic `moksa/folder-gallery` Gutenberg block.
