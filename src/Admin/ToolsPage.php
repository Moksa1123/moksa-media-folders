<?php
/**
 * Admin submenu page: Media -> Folder Tools.
 *
 * Provides one-click lossless migration from other folder plugins,
 * cross-site resilient JSON export/import, ERP REST API reference, and plugin settings.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Admin;

use MoksaMediaFolders\Importer\MigrationManager;
use MoksaMediaFolders\Repository\FolderRepository;

defined( 'ABSPATH' ) || exit;

final class ToolsPage {

	public const MENU_SLUG = 'mkmf-tools';

	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	public static function register_menu(): void {
		add_media_page(
			__( 'Folder Tools', 'moksa-media-folders' ),
			__( 'Folder Tools', 'moksa-media-folders' ),
			'manage_options',
			self::MENU_SLUG,
			array( self::class, 'render' )
		);
	}

	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'media_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'mkmf-tools-page',
			MKMF_PLUGIN_URL . 'assets/css/tools-page.css',
			array(),
			MKMF_VERSION
		);

		wp_enqueue_script(
			'mkmf-tools-page',
			MKMF_PLUGIN_URL . 'assets/js/tools-page.js',
			array(),
			MKMF_VERSION,
			true
		);

		wp_localize_script(
			'mkmf-tools-page',
			'mkmfToolsConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( 'moksa-folders/v1' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'migrating'     => __( 'Migrating…', 'moksa-media-folders' ),
					'migrateNow'    => __( 'Import Now (Lossless)', 'moksa-media-folders' ),
					/* translators: 1: newly created folders count, 2: matched existing folders count, 3: assigned media items count */
					'migrateDone'   => __( 'Imported %1$d new folder(s), matched %2$d existing, assigned %3$d media item(s). Source data was left untouched.', 'moksa-media-folders' ),
					'exporting'     => __( 'Exporting…', 'moksa-media-folders' ),
					'importing'     => __( 'Importing…', 'moksa-media-folders' ),
					/* translators: 1: created folders count, 2: matched by path count, 3: matched by SHA-1 count, 4: matched by ID count, 5: unmatched items count */
					'importDone'    => __( 'Import complete: %1$d folder(s) created, matched %2$d by file path, %3$d by SHA-1, %4$d by ID (%5$d unmatched).', 'moksa-media-folders' ),
					'invalidJson'   => __( 'Invalid JSON file. Please select a valid Moksa Media Folders export.', 'moksa-media-folders' ),
					'settingsSaved' => __( 'Settings saved.', 'moksa-media-folders' ),
					'copied'        => __( 'Copied!', 'moksa-media-folders' ),
					'copy'          => __( 'Copy', 'moksa-media-folders' ),
					'errorGeneric'  => __( 'Operation failed. Please check the browser console or try again.', 'moksa-media-folders' ),
				),
			)
		);
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tree            = FolderRepository::get_tree( true );
		$sources         = MigrationManager::detect_sources();
		$delete_on_unins = '1' === get_option( 'mkmf_delete_data_on_uninstall', '0' );
		$default_folder  = absint( get_option( 'mkmf_default_upload_folder', 0 ) );
		$startup_mode    = sanitize_key( (string) get_option( 'mkmf_startup_folder_mode', 'all' ) );
		$startup_folder  = absint( get_option( 'mkmf_startup_folder_id', 0 ) );
		$user_based_mode = '1' === get_option( 'mkmf_user_based_folders', '0' );
		$rest_base       = rest_url( 'moksa-folders/v1' );
		?>
		<div class="wrap mkmf-tools-wrap">
			<header class="mkmf-tools-header">
				<div>
					<h1><?php esc_html_e( 'Moksa Media Folders — Tools & Migration', 'moksa-media-folders' ); ?></h1>
					<p class="mkmf-tools-subtitle">
						<?php esc_html_e( 'Zero custom database tables. Lossless migration, cross-site JSON portability, and ERP-ready REST API.', 'moksa-media-folders' ); ?>
					</p>
				</div>
				<div class="mkmf-tools-stats">
					<div class="mkmf-stat-pill">
						<span class="mkmf-stat-value"><?php echo esc_html( (string) count( $tree['flat'] ) ); ?></span>
						<span class="mkmf-stat-label"><?php esc_html_e( 'Folders', 'moksa-media-folders' ); ?></span>
					</div>
					<div class="mkmf-stat-pill">
						<span class="mkmf-stat-value"><?php echo esc_html( (string) $tree['counts']['all'] ); ?></span>
						<span class="mkmf-stat-label"><?php esc_html_e( 'Total Media', 'moksa-media-folders' ); ?></span>
					</div>
					<div class="mkmf-stat-pill">
						<span class="mkmf-stat-value"><?php echo esc_html( (string) $tree['counts']['uncategorized'] ); ?></span>
						<span class="mkmf-stat-label"><?php esc_html_e( 'Uncategorized', 'moksa-media-folders' ); ?></span>
					</div>
				</div>
			</header>

			<div id="mkmf-tools-notice" class="mkmf-tools-notice" hidden></div>

			<div class="mkmf-tools-grid">
				<!-- One-Click Lossless Migration -->
				<section class="mkmf-card mkmf-card-wide">
					<div class="mkmf-card-head">
						<h2><?php esc_html_e( 'One-Click Lossless Migration', 'moksa-media-folders' ); ?></h2>
						<p><?php esc_html_e( 'Imports folders from other media folder plugins. FileBird, Real Media Library and CatFolders must be active during the import. Imports can be run again safely and only read the other plugin\'s data; nothing is changed or deleted there. Each file can be in one folder only: a file you have already sorted here moves to the imported folder if the other plugin also has it in a folder.', 'moksa-media-folders' ); ?></p>
					</div>
					<div class="mkmf-sources-grid">
						<?php foreach ( $sources as $src ) : ?>
							<div class="mkmf-source-card <?php echo esc_attr( $src['detected'] ? 'is-detected' : 'is-empty' ); ?>">
								<div class="mkmf-source-top">
									<strong><?php echo esc_html( (string) $src['label'] ); ?></strong>
									<span class="mkmf-badge <?php echo esc_attr( $src['detected'] ? 'mkmf-badge-ok' : 'mkmf-badge-muted' ); ?>">
										<?php
										if ( $src['detected'] ) {
											esc_html_e( 'Detected', 'moksa-media-folders' );
										} else {
											esc_html_e( 'Not Found', 'moksa-media-folders' );
										}
										?>
									</span>
								</div>
								<div class="mkmf-source-meta">
									<span>
										<?php
										printf(
											/* translators: %d: folder count */
											esc_html__( '%d folders', 'moksa-media-folders' ),
											(int) $src['folders']
										);
										?>
									</span>
									<span>·</span>
									<span>
										<?php
										printf(
											/* translators: %d: assignment count */
											esc_html__( '%d file assignments', 'moksa-media-folders' ),
											(int) $src['assignments']
										);
										?>
									</span>
								</div>
								<?php if ( '' !== (string) $src['message'] ) : ?>
									<p class="mkmf-source-note"><?php echo esc_html( (string) $src['message'] ); ?></p>
								<?php endif; ?>
								<button
									type="button"
									class="button <?php echo esc_attr( $src['detected'] ? 'button-primary' : '' ); ?> mkmf-btn-migrate"
									data-source="<?php echo esc_attr( (string) $src['key'] ); ?>"
									<?php disabled( ! $src['detected'] ); ?>
								>
									<?php esc_html_e( 'Import Now (Lossless)', 'moksa-media-folders' ); ?>
								</button>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<!-- Cross-Site JSON Export / Import -->
				<section class="mkmf-card">
					<div class="mkmf-card-head">
						<h2><?php esc_html_e( 'Cross-Site JSON Export / Import', 'moksa-media-folders' ); ?></h2>
						<p><?php esc_html_e( 'Exports folder hierarchy, sort order, color tags, relative file paths, and SHA-1 digests. Imports match media by relative file path first, then SHA-1, so changed attachment IDs do not break folder assignments. Files that cannot be matched are counted in the result and need to be filed by hand.', 'moksa-media-folders' ); ?></p>
					</div>
					<div class="mkmf-porter-actions">
						<button type="button" id="mkmf-btn-export" class="button button-primary">
							<?php esc_html_e( 'Download JSON Export', 'moksa-media-folders' ); ?>
						</button>
						<div class="mkmf-import-box">
							<label for="mkmf-import-file" class="mkmf-file-label">
								<?php esc_html_e( 'Select JSON file to import:', 'moksa-media-folders' ); ?>
							</label>
							<input type="file" id="mkmf-import-file" accept=".json,application/json" />
							<button type="button" id="mkmf-btn-import" class="button" disabled>
								<?php esc_html_e( 'Import JSON', 'moksa-media-folders' ); ?>
							</button>
						</div>
					</div>
				</section>

				<!-- Settings -->
				<section class="mkmf-card">
					<div class="mkmf-card-head">
						<h2><?php esc_html_e( 'Settings', 'moksa-media-folders' ); ?></h2>
						<p><?php esc_html_e( 'Configure default upload behavior and uninstall cleanup preferences.', 'moksa-media-folders' ); ?></p>
					</div>
					<form id="mkmf-settings-form" class="mkmf-settings-form">
						<div class="mkmf-field">
							<label for="mkmf-default-upload-folder">
								<strong><?php esc_html_e( 'Default Upload Folder', 'moksa-media-folders' ); ?></strong>
							</label>
							<select id="mkmf-default-upload-folder" name="default_upload_folder">
								<option value="0" <?php selected( $default_folder, 0 ); ?>>
									<?php esc_html_e( '— None (Uncategorized unless uploaded inside a folder) —', 'moksa-media-folders' ); ?>
								</option>
								<?php foreach ( $tree['flat'] as $folder ) : ?>
									<option value="<?php echo esc_attr( (string) $folder['id'] ); ?>" <?php selected( $default_folder, (int) $folder['id'] ); ?>>
										<?php echo esc_html( FolderRepository::get_folder_path( (int) $folder['id'] ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="mkmf-field">
							<label for="mkmf-startup-folder-mode">
								<strong><?php esc_html_e( 'Startup Folder Behavior', 'moksa-media-folders' ); ?></strong>
							</label>
							<select id="mkmf-startup-folder-mode" name="startup_folder_mode">
								<option value="all" <?php selected( $startup_mode, 'all' ); ?>>
									<?php esc_html_e( 'All Files (Default)', 'moksa-media-folders' ); ?>
								</option>
								<option value="last" <?php selected( $startup_mode, 'last' ); ?>>
									<?php esc_html_e( 'Remember Last Opened Folder', 'moksa-media-folders' ); ?>
								</option>
								<option value="uncategorized" <?php selected( $startup_mode, 'uncategorized' ); ?>>
									<?php esc_html_e( 'Uncategorized', 'moksa-media-folders' ); ?>
								</option>
								<option value="specific" <?php selected( $startup_mode, 'specific' ); ?>>
									<?php esc_html_e( 'Specific Folder…', 'moksa-media-folders' ); ?>
								</option>
							</select>
						</div>

						<div class="mkmf-field" id="mkmf-startup-folder-wrap" <?php echo 'specific' !== $startup_mode ? 'hidden' : ''; ?>>
							<label for="mkmf-startup-folder-id">
								<strong><?php esc_html_e( 'Specific Startup Folder', 'moksa-media-folders' ); ?></strong>
							</label>
							<select id="mkmf-startup-folder-id" name="startup_folder_id">
								<option value="0" <?php selected( $startup_folder, 0 ); ?>>
									<?php esc_html_e( '— Select a folder —', 'moksa-media-folders' ); ?>
								</option>
								<?php foreach ( $tree['flat'] as $folder ) : ?>
									<option value="<?php echo esc_attr( (string) $folder['id'] ); ?>" <?php selected( $startup_folder, (int) $folder['id'] ); ?>>
										<?php echo esc_html( FolderRepository::get_folder_path( (int) $folder['id'] ) ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</div>

						<div class="mkmf-field mkmf-checkbox-field">
							<label>
								<input
									type="checkbox"
									id="mkmf-user-based-folders"
									name="user_based_folders"
									value="1"
									<?php checked( $user_based_mode ); ?>
								/>
								<span>
									<strong><?php esc_html_e( 'User-Based Folder Isolation', 'moksa-media-folders' ); ?></strong><br />
									<small><?php esc_html_e( 'When enabled, non-administrator users (such as authors or instructors) only see and manage their own folders. Administrators still see all folders.', 'moksa-media-folders' ); ?></small>
								</span>
							</label>
						</div>

						<div class="mkmf-field mkmf-checkbox-field">
							<label>
								<input
									type="checkbox"
									id="mkmf-delete-on-uninstall"
									name="delete_data_on_uninstall"
									value="1"
									<?php checked( $delete_on_unins ); ?>
								/>
								<span>
									<strong><?php esc_html_e( 'Delete all folder data on plugin uninstall', 'moksa-media-folders' ); ?></strong><br />
									<small><?php esc_html_e( 'Off by default to protect your folder structure. Media files are never deleted.', 'moksa-media-folders' ); ?></small>
								</span>
							</label>
						</div>

						<button type="submit" class="button button-primary">
							<?php esc_html_e( 'Save Settings', 'moksa-media-folders' ); ?>
						</button>
					</form>
				</section>

				<!-- ERP & Automation REST API Guide -->
				<section class="mkmf-card mkmf-card-wide">
					<div class="mkmf-card-head">
						<h2><?php esc_html_e( 'ERP & Automation REST API', 'moksa-media-folders' ); ?></h2>
						<p>
							<?php
							printf(
								/* translators: %s: REST namespace base URL */
								esc_html__( 'Authenticated via WordPress Application Passwords or cookie nonce. Base endpoint: %s', 'moksa-media-folders' ),
								'<code>' . esc_html( $rest_base ) . '</code>'
							);
							?>
						</p>
					</div>
					<div class="mkmf-api-grid">
						<div class="mkmf-api-block">
							<div class="mkmf-api-title">
								<span class="mkmf-method mkmf-method-post">POST</span>
								<code>/ensure-path</code>
								<button type="button" class="button button-small mkmf-btn-copy" data-copy-target="mkmf-code-ensure">
									<?php esc_html_e( 'Copy', 'moksa-media-folders' ); ?>
								</button>
							</div>
							<p class="mkmf-api-desc"><?php esc_html_e( 'Idempotently resolves or creates nested folders (like mkdir -p) and returns the final folder_id.', 'moksa-media-folders' ); ?></p>
							<?php
							$ensure_cmd = "curl -X POST \\\n  -u 'user:app_password' \\\n  -H 'Content-Type: application/json' \\\n  -d '{\"path\":\"Products/2027-SS/SKU-1001\",\"delimiter\":\"/\"}' \\\n  " . $rest_base . '/ensure-path';
							?>
							<pre id="mkmf-code-ensure"><code><?php echo esc_html( $ensure_cmd ); ?></code></pre>
						</div>

						<div class="mkmf-api-block">
							<div class="mkmf-api-title">
								<span class="mkmf-method mkmf-method-post">POST</span>
								<code>/upload</code>
								<button type="button" class="button button-small mkmf-btn-copy" data-copy-target="mkmf-code-upload">
									<?php esc_html_e( 'Copy', 'moksa-media-folders' ); ?>
								</button>
							</div>
							<p class="mkmf-api-desc"><?php esc_html_e( 'Uploads a file directly into a folder or path with automatic SHA-1 deduplication (reuses existing attachment_id if identical).', 'moksa-media-folders' ); ?></p>
							<?php
							$upload_cmd = "curl -X POST \\\n  -u 'user:app_password' \\\n  -F 'file=@./product.webp' \\\n  -F 'path=Products/2027-SS/SKU-1001' \\\n  -F 'dedupe=true' \\\n  " . $rest_base . '/upload';
							?>
							<pre id="mkmf-code-upload"><code><?php echo esc_html( $upload_cmd ); ?></code></pre>
						</div>

						<div class="mkmf-api-block">
							<div class="mkmf-api-title">
								<span class="mkmf-method mkmf-method-get">GET</span>
								<code>/folders/{id}/zip</code>
								<button type="button" class="button button-small mkmf-btn-copy" data-copy-target="mkmf-code-zip">
									<?php esc_html_e( 'Copy', 'moksa-media-folders' ); ?>
								</button>
							</div>
							<p class="mkmf-api-desc"><?php esc_html_e( 'Streams a ZIP archive of all physical media files inside a folder (pass ?include_children=true for subfolders).', 'moksa-media-folders' ); ?></p>
							<?php
							$zip_cmd = "curl -L -o folder.zip \\\n  -u 'user:app_password' \\\n  '" . add_query_arg( 'include_children', 'true', $rest_base . '/folders/12/zip' ) . "'";
							?>
							<pre id="mkmf-code-zip"><code><?php echo esc_html( $zip_cmd ); ?></code></pre>
						</div>
					</div>
				</section>
			</div>
		</div>
		<?php
	}
}
