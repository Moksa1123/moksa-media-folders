=== Moksa Media Folders ===
Contributors: moksa0923
Tags: media library, media folders, media organizer, folders, gallery
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sort your WordPress media library into folders. Drag and drop, upload straight into a folder, and switch over from other folder plugins.

== Description ==

**Moksa Media Folders** puts folders in your WordPress media library, so you can find a picture without scrolling through everything you have ever uploaded.

= What you can do =

* **Folders right in your media library** — See the folder tree next to your files in grid view, in list view, and in the window that opens when you add an image to a post, page or product.
* **Drag and drop** — Drag one file or many onto a folder. Drag folders to nest them or move them back to the top level.
* **Upload straight into a folder** — Open a folder, upload, and the new files are already filed.
* **Find things faster** — Search folders by name, give them colors, include subfolders with one click, and start where you left off. The numbers next to your folders can count the files in subfolders too.
* **Sort your way** — Sort folders A–Z or Z–A, and sort files by date, title, file name or file size. Sorting by file name or size works for up to 5,000 files in the current view; with more, the newest files are shown first.
* **Download a folder as a ZIP** — Right-click a folder to download its files.
* **Folder gallery block** — Show the images of a folder on any page, in 2 to 6 columns. Add a file to the folder and the page follows.
* **Switch from another folder plugin** — Import folders and file assignments from FileBird (Free/Pro), Premio Folders / Folders Pro, HappyFiles, Real Media Library, Wicked Folders and CatFolders. The other plugin's data is only read, never changed or deleted. FileBird, Real Media Library and CatFolders must be active during the import.
* **Move folders between sites** — Export your folders to a file and import them on another site that has the same media files. Files that cannot be matched, for example after converting them to another format, are counted in the result and need to be filed by hand.
* **One shared library, or one per person** — By default everyone who can upload shares the same folders. You can also show everyone except administrators only their own folders and files. This keeps libraries tidy; it is not access control (see the FAQ).
* **Automation** — Other systems, such as an inventory or product tool, can create folders and upload files with a WordPress account that is allowed to upload. Administrators find examples under Media → Folder Tools.

= Safe for your site =

* Your files stay where they are. Folders are only labels, so file addresses never change and deleting a folder never deletes a file.
* No scripts or styles are loaded on admin pages that do not use the media library.
* No tracking and no connections to outside services.
* Folders are stored the way WordPress stores categories, so they are part of your normal backups.

= Source Code =

Source code and issue tracker: [github.com/Moksa1123/moksa-media-folders](https://github.com/Moksa1123/moksa-media-folders).

== Installation ==

1. Upload the `moksa-media-folders` folder to `/wp-content/plugins/` or install it directly from the WordPress Plugins screen.
2. Activate the plugin.
3. Open **Media → Library** to organize your files, or go to **Media → Folder Tools** to import from an existing folder plugin.

== Frequently Asked Questions ==

= Will deleting a folder delete my images or break image URLs? =

No. Deleting a folder only removes the grouping and moves its files back to Uncategorized. The files and their addresses stay the same.

= Is the import from FileBird or Premio Folders safe to run more than once? =

Yes. The import only reads the other plugin's data. Running it again uses the folders that are already there instead of creating duplicates, and only files that are not in any folder yet are sorted. Imported folders that you have deleted since are created again.

Each file can be in one folder only. If you have already sorted a file in Moksa Media Folders and the other plugin also has it in a folder, the first import moves it to the imported folder.

= Can the numbers include the files in subfolders? =

Yes. An administrator can choose this under **Media → Folder Tools**, for everyone on the site. It only changes the numbers. Which files you see when you open a folder is still up to "Include subfolders" in the sidebar, which everyone sets for themselves.

= How much memory does a large import need? =

For about 1,000 folders and 20,000 files, set the PHP memory limit to 256 MB. In our tests an import of that size used up to about 165 MB with WooCommerce active, so the common limit of 128 MB may not be enough. Small libraries need much less. Your host can tell you the limit and raise it.

If an import stops because the limit is too low, no files are lost. Raise the limit, wait two minutes and run the import again; it adds what is missing.

= Which versions of the other folder plugins are supported? =

FileBird, Real Media Library and CatFolders must be active while you import. Deactivate them only after the import is complete and you have checked the numbers. The importer was tested with the free version of FileBird 6.6.1, Real Media Library (Lite) 4.23.20 and CatFolders 2.5.9. Other versions are still attempted and marked as not verified; if a version cannot be read, use the JSON export/import instead. When FileBird or CatFolders has folders that belong to individual users, you choose before the import: import them too and keep their owners, or import only the shared folders. For the other plugins, all folders are imported as shared folders.

Premio Folders, HappyFiles and Wicked Folders can be imported even after they are deactivated. The Premio Folders import was tested with version 3.3.2. The HappyFiles and Wicked Folders imports have not been tested with the real plugins yet.

= Files seem to be missing after the import. Are they gone? =

No. While the other folder plugin is still active, both plugins filter the same media library. With FileBird, CatFolders and Real Media Library, the folder you clicked last decides which files are shown. Other folder plugins may keep filtering, so a folder here can look empty although its files are in it. Check the numbers in the import result, then deactivate the other folder plugin.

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

No. It does not collect data and does not connect to outside services.

= What happens when I uninstall the plugin? =

By default, uninstalling the plugin keeps your folders, so you do not lose your organization by accident. If you want a complete cleanup, enable "Delete all folder data on plugin uninstall" under **Media → Folder Tools** before uninstalling.

== Screenshots ==

1. Media Library grid view with the folder tree: nested folders, color tags, folder search, and item counts.
2. The same folder tree inside the media modal, opened here from an Image block, with a Folder dropdown in the attachment details.
3. Drag files onto a folder to move them. Right-click a folder to add a subfolder, rename it, change its color tag, download it as a ZIP, or delete it.
4. List view with a Folder column and bulk "Move to" actions.
5. The Moksa Folder Gallery block shows the images of a chosen folder.
6. Media → Folder Tools: import from other folder plugins (Premio Folders detected in this example), JSON export/import, and settings.

== Changelog ==

= 1.1.1 =
* Fixed: files uploaded within the same second could be missing from a folder or from search results when they did not fit on one page. In list view a file could appear on two pages while another one was left out, and in grid view some files did not load while scrolling.
* Fixed: on sites with a persistent object cache such as Redis, an import that was cut off at the wrong moment could block every later import with the message that an import is already running.
* Fixed: with User-Based Folder Isolation and "Include subfolders" on, "Download ZIP" was missing for a folder whose files are below another user's folder. The ZIP still contains only files from your own folders.
* Improved: the FAQ now says how much PHP memory a large import needs.

= 1.1.0 =
* New: the numbers next to your folders can include the files in subfolders. Administrators turn this on for the whole site under Media → Folder Tools. If you leave the setting alone, the numbers stay as they were.
* New: with that setting on, a folder that is empty itself tells you how many files are in its subfolders.
* New: files that were in more than one folder in the other plugin are now listed after an import, with the folder each one is in now. Up to 200 files are listed.
* Improved: in list view, the folder menu above the files and the links in the Folder column now follow "Include subfolders".
* Improved: with "Include subfolders" on, you can also download a ZIP of a folder whose files are all in subfolders.
* Fixed: the numbers at the top of the Folder Tools page now update after an import, and the page no longer runs off narrow screens.

= 1.0.3 =
* Fixed: the import from FileBird and CatFolders left out folders that belong to individual users, and still reported success. **If you have imported from FileBird or CatFolders before, please run the import again after this update** to add what was left out. Files that are in a folder stay where they are. Files you have moved to Uncategorized, and imported folders you have deleted, come back if the other plugin still has them.
* New: before the import you see how many folders are shared and how many belong to individual users, and choose whether to import the personal ones too.
* Improved: folders with the same name that belong to different users are no longer merged.
* Improved: after an import the number of folders is compared with FileBird and CatFolders. Anything that is missing or could not be imported is listed instead of being reported as success.
* Fixed: while FileBird, CatFolders or Real Media Library was still active, folders could look empty after the import. The folder you click last, in either plugin, now decides which files are shown.
* Improved: the Folder Tools page now tells you to check the numbers after the import and then deactivate the other folder plugin.
* Improved: large libraries are imported in steps, and an interrupted import can be run again to add what is missing. Two imports can no longer run at the same time.
* Fixed: a ZIP download is now named after its folder. Folder names in Chinese and other languages turned into codes before.

= 1.0.2 =
* New: Traditional Chinese (Taiwan) translation included.
* New: in list view, "Add Media File" now uploads into the folder you have open. The page shows which folder that is.
* Improved: folder names keep their full width when you point at them. Rename, color, ZIP download and delete are now under the "More actions" button, the same menu as right-click. The buttons also work with the keyboard and on touch screens.
* Improved: in Grid mode the folder list stays in view while you scroll the page.
* Improved: the folder list scrolls by itself when you drag files or folders to its top or bottom edge.
* Improved: long command examples on the Folder Tools page wrap instead of being cut off.
* Fixed: an unneeded error in the Firefox console when you leave the page while folders are loading.

= 1.0.1 =
* Fixed: on HTTPS sites with WordPress 7.2, images uploaded in Chrome while a folder was open were left uncategorized instead of going into that folder.
* Fixed: in the media library list view, cancelling a drag and then dragging something else onto a folder could move the first file into that folder.
* Fixed: on sites with Plain permalinks, folder counts did not update after an upload until the page was reloaded, and ZIP downloads did not open. The ZIP command example on the Folder Tools page now also works on these sites.
* Changed: Folder Tools now explains that a JSON import can leave some files unmatched, and that these need to be filed by hand.

= 1.0.0 =
* Initial release: folders in the media library, drag and drop, upload into a folder, sorting, ZIP download, import from six folder plugins, folder export and import, and a folder gallery block.
