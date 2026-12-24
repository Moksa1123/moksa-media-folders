<?php
/**
 * Main plugin bootstrap coordinator.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders;

use MoksaMediaFolders\Admin\MediaAssets;
use MoksaMediaFolders\Admin\ToolsPage;
use MoksaMediaFolders\Block\FolderGalleryBlock;
use MoksaMediaFolders\Rest\FolderController;
use MoksaMediaFolders\Rest\ToolsController;
use MoksaMediaFolders\Support\BundledTranslations;
use MoksaMediaFolders\Taxonomy\FolderTaxonomy;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {}

	public function boot(): void {
		BundledTranslations::init();
		if ( ! self::requirements_met() ) {
			add_action( 'admin_notices', array( self::class, 'render_requirements_notice' ) );
			return;
		}

		FolderTaxonomy::init();
		MediaAssets::init();
		ToolsPage::init();
		FolderGalleryBlock::init();

		add_action(
			'rest_api_init',
			static function (): void {
				( new FolderController() )->register_routes();
				( new ToolsController() )->register_routes();
			}
		);
	}

	private static function requirements_met(): bool {
		global $wp_version;
		if ( version_compare( PHP_VERSION, MKMF_MIN_PHP, '<' ) ) {
			return false;
		}
		if ( is_string( $wp_version ) && version_compare( $wp_version, MKMF_MIN_WP, '<' ) ) {
			return false;
		}
		return true;
	}

	public static function render_requirements_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'plugins' !== $screen->id ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: minimum PHP version, 2: minimum WordPress version */
					__( 'Moksa Media Folders requires PHP %1$s+ and WordPress %2$s+.', 'moksa-media-folders' ),
					MKMF_MIN_PHP,
					MKMF_MIN_WP
				)
			)
		);
	}
}
