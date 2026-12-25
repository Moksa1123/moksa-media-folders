<?php
/**
 * Uninstall routine for Moksa Media Folders.
 *
 * Preserves user folder data by default; only removes taxonomy terms, term meta,
 * attachment hash meta, and plugin options when explicitly opted in via settings.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( '1' !== get_option( 'mkmf_delete_data_on_uninstall', '0' ) ) {
	return;
}

foreach ( array(
	'mkmf_folder' => true,
	'mkmf_sha1'   => false,
) as $mkmf_taxonomy => $mkmf_hierarchical ) {
	register_taxonomy(
		$mkmf_taxonomy,
		array( 'attachment' ),
		array(
			'hierarchical' => $mkmf_hierarchical,
			'public'       => false,
		)
	);

	// Terms are removed in batches of 100; wp_delete_term() also removes their relationships.
	do {
		$mkmf_terms = get_terms(
			array(
				'taxonomy'   => $mkmf_taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'number'     => 100,
			)
		);
		if ( ! is_array( $mkmf_terms ) ) {
			break;
		}
		$mkmf_deleted = 0;
		foreach ( $mkmf_terms as $mkmf_term_id ) {
			if ( true === wp_delete_term( (int) $mkmf_term_id, $mkmf_taxonomy ) ) {
				++$mkmf_deleted;
			}
		}
	} while ( $mkmf_deleted > 0 );
}

delete_post_meta_by_key( '_mkmf_sha1' );
delete_post_meta_by_key( '_mkmf_filesize' );
delete_option( 'mkmf_delete_data_on_uninstall' );
delete_option( 'mkmf_migration_map' );
delete_option( 'mkmf_migration_job' );
delete_option( 'mkmf_migration.lock' );
delete_option( 'mkmf_default_upload_folder' );
delete_option( 'mkmf_startup_folder_mode' );
delete_option( 'mkmf_startup_folder_id' );
delete_option( 'mkmf_user_based_folders' );
delete_option( 'mkmf_folder_count_mode' );
delete_option( 'mkmf_sha1_scan_cursor' );
delete_option( 'mkmf_folder_children' ); // Folder hierarchy cache kept by WordPress.
delete_transient( 'mkmf_sha1_scan_ids' );
delete_transient( 'mkmf_tree_cache' );
