<?php
/**
 * Conditional asset loader for the Media Library and wp.media modals.
 *
 * Loads zero bytes on non-media admin screens. Assets enqueue strictly on
 * upload.php or whenever wp_enqueue_media() is invoked.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Admin;

use MoksaMediaFolders\Repository\FolderRepository;
use MoksaMediaFolders\Support\OtherFolderFilters;
use MoksaMediaFolders\Taxonomy\FolderTaxonomy;

defined( 'ABSPATH' ) || exit;

final class MediaAssets {

	private static bool $enqueued = false;

	public static function init(): void {
		add_action( 'wp_enqueue_media', array( self::class, 'enqueue_media_assets' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_on_upload_screen' ) );
		add_action( 'load-media-new.php', array( self::class, 'prepare_add_media_page' ) );
	}

	/**
	 * Lets the "Add Media File" page upload into the folder named in its address.
	 *
	 * The folder is only passed along and shown here. Whether the user may use it is checked
	 * again for every uploaded file, in FolderTaxonomy::on_add_attachment().
	 */
	public static function prepare_add_media_page(): void {
		$raw_folder = filter_input( INPUT_GET, 'mkmf_folder', FILTER_DEFAULT );
		if ( ! is_string( $raw_folder ) || ! ctype_digit( $raw_folder ) ) {
			return;
		}
		$folder_id = absint( $raw_folder );
		$term      = $folder_id > 0 ? get_term( $folder_id, MKMF_TAXONOMY ) : null;
		if ( ! $term instanceof \WP_Term || ! FolderRepository::can_access_folder( $folder_id ) ) {
			return;
		}

		// Sent with every file by the multi-file uploader.
		add_filter(
			'upload_post_params',
			static function ( $params ) use ( $folder_id ) {
				$params                = (array) $params;
				$params['mkmf_folder'] = $folder_id;
				return $params;
			}
		);

		// Printed inside the form, so the field is also sent by the browser uploader.
		add_action(
			'pre-upload-ui',
			static function () use ( $folder_id, $term ): void {
				printf(
					'<div class="notice notice-info inline mkmf-upload-target"><p>%s</p></div><input type="hidden" name="mkmf_folder" value="%d" />',
					esc_html(
						sprintf(
							/* translators: %s: target folder name */
							__( 'Uploads go to: %s', 'moksa-media-folders' ),
							FolderRepository::display_name( $term )
						)
					),
					absint( $folder_id )
				);
			}
		);
	}

	public static function enqueue_on_upload_screen( string $hook_suffix ): void {
		if ( 'upload.php' === $hook_suffix ) {
			self::enqueue_media_assets();
		}
	}

	public static function enqueue_media_assets(): void {
		if ( self::$enqueued || ! current_user_can( 'upload_files' ) ) {
			return;
		}
		self::$enqueued = true;

		wp_enqueue_style(
			'mkmf-media-folders',
			MKMF_PLUGIN_URL . 'assets/css/media-folders.css',
			array(),
			MKMF_VERSION
		);

		wp_enqueue_script(
			'mkmf-media-folders',
			MKMF_PLUGIN_URL . 'assets/js/media-folders.js',
			array( 'jquery' ),
			MKMF_VERSION,
			true
		);

		$is_list_mode = false;
		$current_list = 'all';
		$others       = OtherFolderFilters::active();
		$other_shown  = false;
		if ( is_admin() ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( $screen && 'upload' === $screen->id ) {
				$raw_mode     = filter_input( INPUT_GET, 'mode', FILTER_DEFAULT );
				$mode         = is_string( $raw_mode )
					? sanitize_key( wp_unslash( $raw_mode ) )
					: (string) get_user_option( 'media_library_mode', get_current_user_id() );
				$is_list_mode = ( 'list' === $mode );
				$list_folder  = FolderTaxonomy::list_folder();
				if ( '' !== $list_folder ) {
					$current_list = $list_folder;
				}
				// Without a folder of ours in the address, the other plugin decides what the list shows.
				$other_shown = $is_list_mode && '' === $list_folder && ! OtherFolderFilters::shows_all();
			}
		}

		$startup_mode = sanitize_key( (string) get_option( 'mkmf_startup_folder_mode', 'all' ) );
		if ( ! in_array( $startup_mode, array( 'all', 'last', 'uncategorized', 'specific' ), true ) ) {
			$startup_mode = 'all';
		}

		wp_localize_script(
			'mkmf-media-folders',
			'mkmfConfig',
			array(
				'restUrl'         => esc_url_raw( rest_url( 'moksa-folders/v1' ) ),
				'nonce'           => wp_create_nonce( 'wp_rest' ),
				'uploadUrl'       => esc_url_raw( admin_url( 'upload.php' ) ),
				'toolsUrl'        => esc_url_raw( admin_url( 'upload.php?page=mkmf-tools' ) ),
				'canManage'       => current_user_can( 'manage_options' ),
				'isListMode'      => $is_list_mode,
				'currentList'     => $current_list,
				'otherFilters'    => $others,
				'otherShown'      => $other_shown,
				'startupMode'     => $startup_mode,
				'startupFolderId' => absint( get_option( 'mkmf_startup_folder_id', 0 ) ),
				'userBasedMode'   => '1' === get_option( 'mkmf_user_based_folders', '0' ),
				'palette'         => array(
					'#3b82f6',
					'#10b981',
					'#f59e0b',
					'#ef4444',
					'#8b5cf6',
					'#ec4899',
					'#06b6d4',
					'#64748b',
				),
				'i18n'            => array(
					'folders'           => __( 'Folders', 'moksa-media-folders' ),
					'allFiles'          => __( 'All Files', 'moksa-media-folders' ),
					'uncategorized'     => __( 'Uncategorized', 'moksa-media-folders' ),
					'newFolder'         => __( 'New Folder', 'moksa-media-folders' ),
					'newSubfolder'      => __( 'New Subfolder', 'moksa-media-folders' ),
					'searchPlaceholder' => __( 'Search folders…', 'moksa-media-folders' ),
					'rename'            => __( 'Rename', 'moksa-media-folders' ),
					'moreActions'       => __( 'More actions', 'moksa-media-folders' ),
					'color'             => __( 'Color Tag', 'moksa-media-folders' ),
					'clearColor'        => __( 'No Color', 'moksa-media-folders' ),
					'downloadZip'       => __( 'Download ZIP', 'moksa-media-folders' ),
					'delete'            => __( 'Delete', 'moksa-media-folders' ),
					/* translators: %s: folder name */
					'deleteConfirm'     => __( 'Delete folder "%s"? Your media files will NOT be deleted — they will simply become uncategorized.', 'moksa-media-folders' ),
					'enterFolderName'   => __( 'Folder name', 'moksa-media-folders' ),
					'save'              => __( 'Save', 'moksa-media-folders' ),
					'cancel'            => __( 'Cancel', 'moksa-media-folders' ),
					'collapseSidebar'   => __( 'Collapse sidebar', 'moksa-media-folders' ),
					'expandSidebar'     => __( 'Expand sidebar', 'moksa-media-folders' ),
					'expandAll'         => __( 'Expand all folders', 'moksa-media-folders' ),
					'collapseAll'       => __( 'Collapse all folders', 'moksa-media-folders' ),
					'sortFoldersAz'     => __( 'Sort folders A–Z', 'moksa-media-folders' ),
					'sortFoldersZa'     => __( 'Sort folders Z–A', 'moksa-media-folders' ),
					'foldersSorted'     => __( 'Folders sorted.', 'moksa-media-folders' ),
					'includeSubfolders' => __( 'Include subfolders', 'moksa-media-folders' ),
					/* translators: 1: number of files in the folder itself, 2: number of files in the folder and its subfolders */
					'countBoth'         => __( 'This folder: %1$d. With subfolders: %2$d.', 'moksa-media-folders' ),
					/* translators: %d: number of files */
					'filesBelow'        => __( 'This folder is empty, but its subfolders contain %d file(s). Tick "Include subfolders" to see them.', 'moksa-media-folders' ),
					'sortMediaLabel'    => __( 'Sort media', 'moksa-media-folders' ),
					'sortDateDesc'      => __( 'Date: Newest', 'moksa-media-folders' ),
					'sortDateAsc'       => __( 'Date: Oldest', 'moksa-media-folders' ),
					'sortTitleAsc'      => __( 'Title: A → Z', 'moksa-media-folders' ),
					'sortTitleDesc'     => __( 'Title: Z → A', 'moksa-media-folders' ),
					'sortFilenameAsc'   => __( 'Filename: A → Z', 'moksa-media-folders' ),
					'sortFilenameDesc'  => __( 'Filename: Z → A', 'moksa-media-folders' ),
					'sortSizeDesc'      => __( 'Size: Largest', 'moksa-media-folders' ),
					'sortSizeAsc'       => __( 'Size: Smallest', 'moksa-media-folders' ),
					'sortLimitNote'     => sprintf(
						/* translators: %s: maximum number of files that can be sorted by file name or size */
						__( 'Sorting by file name or size works for up to %s files. When the current view has more, files are shown newest first instead.', 'moksa-media-folders' ),
						number_format_i18n( \MoksaMediaFolders\Taxonomy\FolderTaxonomy::SORT_LIMIT )
					),
					/* translators: %d: number of selected media items */
					'movingItems'       => __( 'Move %d item(s)', 'moksa-media-folders' ),
					/* translators: 1: number of moved media items, 2: target folder name */
					'movedSuccess'      => __( 'Moved %1$d item(s) to "%2$s".', 'moksa-media-folders' ),
					'folderCreated'     => __( 'Folder created.', 'moksa-media-folders' ),
					'folderRenamed'     => __( 'Folder renamed.', 'moksa-media-folders' ),
					'folderDeleted'     => __( 'Folder deleted. Media files were kept safely.', 'moksa-media-folders' ),
					'errorGeneric'      => __( 'Action failed. Please try again.', 'moksa-media-folders' ),
					'noFoldersFound'    => __( 'No matching folders.', 'moksa-media-folders' ),
					'toolsLink'         => __( 'Import / Tools', 'moksa-media-folders' ),
					/* translators: %s: target folder name */
					'uploadHint'        => __( 'Uploads go to: %s', 'moksa-media-folders' ),
				),
			)
		);
	}
}
