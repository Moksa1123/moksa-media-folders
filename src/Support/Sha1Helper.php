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

	public const META_KEY = '_mkmf_sha1';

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

		$indexed = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 10,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_key'       => self::META_KEY,
				'meta_value'     => $sha1,
			)
		);

		foreach ( $indexed as $candidate_id ) {
			$candidate_id = (int) $candidate_id;
			if ( self::is_reusable_attachment( $candidate_id, $require_read_cap ) ) {
				return $candidate_id;
			}
		}

		if ( $file_size <= 0 ) {
			return 0;
		}

		$unindexed = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'     => self::META_KEY,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		foreach ( $unindexed as $attachment_id ) {
			$attachment_id = (int) $attachment_id;
			if ( ! self::is_reusable_attachment( $attachment_id, $require_read_cap ) ) {
				continue;
			}
			$path = get_attached_file( $attachment_id );
			if ( ! is_string( $path ) ) {
				continue;
			}
			$size = filesize( $path );
			if ( false === $size || (int) $size !== $file_size ) {
				continue;
			}
			$computed = self::compute_and_store( $attachment_id );
			if ( '' !== $computed && hash_equals( $sha1, $computed ) ) {
				return $attachment_id;
			}
		}

		return 0;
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
