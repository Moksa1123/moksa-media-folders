<?php
/**
 * Attachment SHA-1 helper for deduplication and cross-site matching.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Support;

defined( 'ABSPATH' ) || exit;

final class Sha1Helper {

	public const META_KEY           = '_mkmf_sha1';
	public const TAXONOMY           = 'mkmf_sha1';
	public const SCAN_IDS_TRANSIENT = 'mkmf_sha1_scan_ids';
	public const SCAN_CURSOR_OPTION = 'mkmf_sha1_scan_cursor';
	public const SCAN_BATCH         = 100;

	/**
	 * Verifies that a resolved file path resides inside the WordPress uploads base directory.
	 */
	public static function is_path_within_uploads( string $file_path ): bool {
		if ( '' === $file_path ) {
			return false;
		}
		$upload_dir  = wp_get_upload_dir();
		$allowed_dir = realpath( (string) ( $upload_dir['basedir'] ?? '' ) );
		$real_file   = realpath( $file_path );
		if ( false === $allowed_dir || false === $real_file || ! is_file( $real_file ) ) {
			return false;
		}
		$allowed_norm = trailingslashit( wp_normalize_path( $allowed_dir ) );
		$file_norm    = wp_normalize_path( $real_file );
		return str_starts_with( $file_norm, $allowed_norm );
	}

	/**
	 * Computes and stores the SHA-1 digest of an attachment's physical file.
	 */
	public static function compute_and_store( int $attachment_id ): string {
		$file = get_attached_file( $attachment_id );
		if ( ! is_string( $file ) || '' === $file || ! is_readable( $file ) || ! self::is_path_within_uploads( $file ) ) {
			return '';
		}
		$digest = sha1_file( $file );
		if ( ! is_string( $digest ) || '' === $digest ) {
			return '';
		}
		update_post_meta( $attachment_id, self::META_KEY, $digest );
		wp_set_object_terms( $attachment_id, array( $digest ), self::TAXONOMY, false );
		return $digest;
	}

	/**
	 * Retrieves stored SHA-1 for an attachment, computing it lazily if missing.
	 */
	public static function get_or_compute( int $attachment_id ): string {
		$existing = get_post_meta( $attachment_id, self::META_KEY, true );
		if ( is_string( $existing ) && 40 === strlen( $existing ) ) {
			return $existing;
		}
		return self::compute_and_store( $attachment_id );
	}

	/**
	 * Finds an existing readable attachment matching the given SHA-1 digest.
	 *
	 * Ensures the physical file exists within uploads and checks read permissions
	 * when requested so private attachments are not exposed across users.
	 */
	public static function find_attachment_by_sha1( string $sha1, int $file_size = 0, bool $require_read_cap = true ): int {
		$sha1 = strtolower( trim( $sha1 ) );
		if ( 1 !== preg_match( '/^[a-f0-9]{40}$/', $sha1 ) ) {
			return 0;
		}

		foreach ( self::find_indexed( $sha1 ) as $candidate_id ) {
			if ( self::is_reusable_attachment( $candidate_id, $require_read_cap ) ) {
				return $candidate_id;
			}
		}

		if ( $file_size <= 0 ) {
			return 0;
		}

		foreach ( self::next_unindexed_batch() as $attachment_id ) {
			$path = get_attached_file( $attachment_id );
			$size = is_string( $path ) && '' !== $path && is_readable( $path ) ? filesize( $path ) : false;
			if ( false === $size || (int) $size !== $file_size ) {
				continue;
			}
			$computed = self::compute_and_store( $attachment_id );
			if ( '' !== $computed && hash_equals( $sha1, $computed ) && self::is_reusable_attachment( $attachment_id, $require_read_cap ) ) {
				return $attachment_id;
			}
		}

		return 0;
	}

	/**
	 * Registers the private taxonomy that indexes attachments by SHA-1 (term slug = digest).
	 */
	public static function register(): void {
		register_taxonomy(
			self::TAXONOMY,
			'attachment',
			array(
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => false,
				'show_in_menu'       => false,
				'show_in_nav_menus'  => false,
				'show_in_rest'       => false,
				'show_tagcloud'      => false,
				'show_admin_column'  => false,
				'query_var'          => false,
				'rewrite'            => false,
				'hierarchical'       => false,
			)
		);
	}

	/**
	 * Returns attachment IDs indexed under a SHA-1 digest.
	 *
	 * @return int[]
	 */
	private static function find_indexed( string $sha1 ): array {
		$term = get_term_by( 'slug', $sha1, self::TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return array();
		}
		$ids = get_objects_in_term( (int) $term->term_id, self::TAXONOMY );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Returns the next batch of attachments that have no SHA-1 index yet.
	 *
	 * All attachment IDs are read once per scan (IDs only, no meta conditions) and kept in a
	 * short-lived transient; a cursor option remembers the last ID handed out. Both are
	 * deleted when the scan reaches the end.
	 *
	 * @return int[]
	 */
	private static function next_unindexed_batch(): array {
		$all = get_transient( self::SCAN_IDS_TRANSIENT );
		if ( ! is_array( $all ) ) {
			$all = array_map(
				'intval',
				get_posts(
					array(
						'post_type'              => 'attachment',
						'post_status'            => 'inherit',
						'posts_per_page'         => -1,
						'fields'                 => 'ids',
						'orderby'                => 'ID',
						'order'                  => 'ASC',
						'no_found_rows'          => true,
						'update_post_term_cache' => false,
						'update_post_meta_cache' => false,
					)
				)
			);
			set_transient( self::SCAN_IDS_TRANSIENT, $all, 10 * MINUTE_IN_SECONDS );
		}

		$cursor = (int) get_option( self::SCAN_CURSOR_OPTION, 0 );
		$batch  = array();
		$last   = $cursor;
		foreach ( $all as $id ) {
			if ( $id <= $cursor ) {
				continue;
			}
			$last = $id;
			if ( '' === (string) get_post_meta( $id, self::META_KEY, true ) ) {
				$batch[] = $id;
			}
			if ( count( $batch ) >= self::SCAN_BATCH ) {
				break;
			}
		}

		if ( $last === $cursor || ( ! empty( $all ) && $last >= (int) end( $all ) ) ) {
			delete_transient( self::SCAN_IDS_TRANSIENT );
			delete_option( self::SCAN_CURSOR_OPTION );
		} else {
			update_option( self::SCAN_CURSOR_OPTION, $last, false );
		}

		return $batch;
	}

	/**
	 * Verifies that an attachment exists on disk inside uploads and is readable by the caller.
	 */
	private static function is_reusable_attachment( int $attachment_id, bool $require_read_cap ): bool {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return false;
		}
		if ( $require_read_cap && ! current_user_can( 'read_post', $attachment_id ) ) {
			return false;
		}
		$path = get_attached_file( $attachment_id );
		if ( ! is_string( $path ) || '' === $path || ! is_readable( $path ) ) {
			return false;
		}
		return self::is_path_within_uploads( $path );
	}
}
