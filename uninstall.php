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

register_taxonomy(
	'mkmf_folder',
	array( 'attachment' ),
	array(
		'hierarchical' => true,
		'public'       => false,
	)
);

$mkmf_terms = get_terms(
	array(
		'taxonomy'   => 'mkmf_folder',
		'hide_empty' => false,
		'fields'     => 'ids',
	)
);

if ( is_array( $mkmf_terms ) ) {
	foreach ( $mkmf_terms as $mkmf_term_id ) {
		wp_delete_term( (int) $mkmf_term_id, 'mkmf_folder' );
	}
}

delete_post_meta_by_key( '_mkmf_sha1' );
delete_post_meta_by_key( '_mkmf_filesize' );
delete_option( 'mkmf_delete_data_on_uninstall' );
delete_option( 'mkmf_migration_map' );
delete_option( 'mkmf_default_upload_folder' );
delete_option( 'mkmf_startup_folder_mode' );
delete_option( 'mkmf_startup_folder_id' );
delete_option( 'mkmf_user_based_folders' );
delete_transient( 'mkmf_tree_cache' );
