<?php
/**
 * Plugin Name:        Moksa Media Folders
 * Plugin URI:         https://github.com/Moksa1123/moksa-media-folders
 * Description:        Lightweight, zero-custom-table WordPress media library folders with drag-and-drop organization, modal support across every editor, ERP-ready REST API (ensure-path & SHA-1 deduplicated upload), lossless migration from FileBird / Premio Folders, cross-site JSON export/import, and a dynamic folder gallery block.
 * Version:            1.0.0
 * Requires at least:  7.0
 * Requires PHP:       8.2
 * Author:             MoksaWeb
 * Author URI:         https://moksaweb.com/
 * License:            GPLv2 or later
 * License URI:        https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:        moksa-media-folders
 * Domain Path:        /languages
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

const MKMF_VERSION    = '1.0.0';
const MKMF_MIN_PHP    = '8.2';
const MKMF_MIN_WP     = '7.0';
const MKMF_TEXTDOMAIN = 'moksa-media-folders';
const MKMF_TAXONOMY   = 'mkmf_folder';

define( 'MKMF_PLUGIN_FILE', __FILE__ );
define( 'MKMF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MKMF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MKMF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'MoksaMediaFolders\\';
		$length = strlen( $prefix );
		if ( 0 !== strncmp( $prefix, $class_name, $length ) ) {
			return;
		}
		$relative = substr( $class_name, $length );
		$path     = MKMF_PLUGIN_DIR . 'src/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		\MoksaMediaFolders\Plugin::instance()->boot();
	}
);

register_activation_hook(
	__FILE__,
	static function (): void {
		\MoksaMediaFolders\Taxonomy\FolderTaxonomy::register();
		flush_rewrite_rules();
	}
);
