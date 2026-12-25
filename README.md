# Moksa Media Folders (`moksa-media-folders`)

Sort your WordPress media library into folders. Drag and drop, upload straight into a folder, and switch over from other folder plugins.

> This repository holds the same files as the WordPress.org package (no build step required), plus this README and the directory artwork in `.wordpress-org/`. Drop the `moksa-media-folders/` folder into `wp-content/plugins/` and activate.

- **Requires:** WordPress 7.0+ (tested up to 7.2) · PHP 8.2+
- **Version:** 1.1.0 · **License:** GPLv2 or later

---

## What you can do

- **Folders right in your media library** — See the folder tree next to your files in grid view, in list view, and in the window that opens when you add an image to a post, page or product.
- **Drag and drop** — Drag one file or many onto a folder. Drag folders to nest them or move them back to the top level.
- **Upload straight into a folder** — Open a folder, upload, and the new files are already filed.
- **Find things faster** — Search folders by name, give them colors, include subfolders with one click, and start where you left off. The numbers next to your folders can count the files in subfolders too.
- **Sort your way** — Sort folders A–Z or Z–A, and sort files by date, title, file name or file size. Sorting by file name or size works for up to 5,000 files in the current view; with more, the newest files are shown first.
- **Download a folder as a ZIP** — Right-click a folder to download its files.
- **Folder gallery block** — Show the images of a folder on any page, in 2 to 6 columns. Add a file to the folder and the page follows.
- **Switch from another folder plugin** — Import folders and file assignments from FileBird (Free/Pro), Premio Folders / Folders Pro, HappyFiles, Real Media Library, Wicked Folders and CatFolders. The other plugin's data is only read, never changed or deleted. FileBird, Real Media Library and CatFolders must be active during the import.
- **Move folders between sites** — Export your folders to a file and import them on another site that has the same media files. Files that cannot be matched, for example after converting them to another format, are counted in the result and need to be filed by hand.
- **One shared library, or one per person** — By default everyone who can upload shares the same folders. You can also show everyone except administrators only their own folders and files. This keeps libraries tidy; it is not access control (users who can edit other people's files, such as editors, can still change which folder those files are in).
- **Automation** — Other systems, such as an inventory or product tool, can create folders and upload files with a WordPress account that is allowed to upload. Administrators find examples under Media → Folder Tools.

## Safe for your site

- Your files stay where they are. Folders are only labels, so file addresses never change and deleting a folder never deletes a file.
- No scripts or styles are loaded on admin pages that do not use the media library.
- No tracking and no connections to outside services.
- Folders are stored the way WordPress stores categories, so they are part of your normal backups.

---

## Import: Supported Versions

FileBird, Real Media Library and CatFolders must be active while you import. The importer was tested with the free version of FileBird 6.6.1, Real Media Library (Lite) 4.23.20 and CatFolders 2.5.9. Other versions are still attempted and marked as not verified; if a version cannot be read, use the JSON export/import instead. When FileBird or CatFolders has folders that belong to individual users, you choose before the import: import them too and keep their owners, or import only the shared folders. For the other plugins, all folders are imported as shared folders.

Premio Folders, HappyFiles and Wicked Folders can be imported even after they are deactivated. The Premio Folders import was tested with version 3.3.2. The HappyFiles and Wicked Folders imports have not been tested with the real plugins yet.

Each file can be in one folder only. If you have already sorted a file in Moksa Media Folders and the other plugin also has it in a folder, the import moves it to the imported folder.

---

## Uninstall

Uninstalling keeps your folders by default. To remove all folder data, enable "Delete all folder data on plugin uninstall" under **Media → Folder Tools** before uninstalling. Media files are never deleted.

---

## Installation

1. Download or clone this repository into `/wp-content/plugins/moksa-media-folders/`.
2. Activate **Moksa Media Folders** in WordPress Plugins.
3. Open **Media → Library** to organize your files, or go to **Media → Folder Tools** to import from an existing folder plugin.

---

## License

GPLv2 or later — see [LICENSE](LICENSE).
