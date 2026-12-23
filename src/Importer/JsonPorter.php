<?php
/**
 * Cross-site resilient JSON exporter and importer.
 *
 * Matches attachments across sites by relative `_wp_attached_file` path first,
 * then `_mkmf_sha1` digest, and finally original `attachment_id` as fallback.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Importer;

use MoksaMediaFolders\Repository\FolderRepository;
use MoksaMediaFolders\Support\Sha1Helper;

defined( 'ABSPATH' ) || exit;

final class JsonPorter {

	public const FORMAT_VERSION = '1.0';

	/**
	 * Exports the complete folder structure and attachment mappings as an array.
	 *
	 * @return array<string, mixed>
	 */
	public static function export(): array {
		$tree    = FolderRepository::get_tree( true );
		$folders = array();

		foreach ( $tree['flat'] as $folder ) {
			$folders[] = array(
				'path'  => FolderRepository::get_folder_path( (int) $folder['id'] ),
				'order' => (int) $folder['order'],
				'color' => (string) $folder['color'],
			);
		}

		$foldered    = FolderRepository::get_all_foldered_attachment_ids();
		$attachments = empty( $foldered ) ? array() : get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'post__in'       => $foldered,
			)
		);

		$items = array();
		foreach ( $attachments as $att_id ) {
			$att_id = (int) $att_id;
			$terms  = wp_get_object_terms( $att_id, MKMF_TAXONOMY, array( 'fields' => 'ids' ) );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				continue;
			}
			$paths = array();
			foreach ( $terms as $term_id ) {
				$path = FolderRepository::get_folder_path( (int) $term_id );
				if ( '' !== $path ) {
					$paths[] = $path;
				}
			}
			if ( empty( $paths ) ) {
				continue;
			}

			$items[] = array(
				'attachment_id' => $att_id,
				'attached_file' => (string) get_post_meta( $att_id, '_wp_attached_file', true ),
				'sha1'          => Sha1Helper::get_or_compute( $att_id ),
				'folder_paths'  => $paths,
			);
		}

		return array(
			'plugin'      => 'moksa-media-folders',
			'version'     => self::FORMAT_VERSION,
			'exported_at' => gmdate( 'c' ),
			'site_url'    => home_url(),
			'folders'     => $folders,
			'assignments' => $items,
		);
	}

	/**
	 * Imports folders and attachment assignments from exported JSON payload.
	 *
	 * @param array<string, mixed> $payload Decoded JSON array.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function import( array $payload ) {
		if ( ! isset( $payload['folders'] ) || ! is_array( $payload['folders'] ) ) {
			return new \WP_Error(
				'mkmf_invalid_json',
				__( 'Invalid export file: missing "folders" array.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		$folders_created = 0;
		$folders_reused  = 0;
		$path_to_id      = array();
		$folder_entries  = array_slice( $payload['folders'], 0, 5000 );

		foreach ( $folder_entries as $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['path'] ) ) {
				continue;
			}
			$path = sanitize_text_field( (string) $entry['path'] );
			$res  = FolderRepository::ensure_path( $path, '/' );
			if ( is_wp_error( $res ) ) {
				continue;
			}
			$folder_id           = (int) $res['folder_id'];
			$path_to_id[ $path ] = $folder_id;

			if ( (int) $res['created_count'] > 0 ) {
				$folders_created += (int) $res['created_count'];
			} else {
				++$folders_reused;
			}

			$meta_update = array();
			if ( isset( $entry['order'] ) ) {
				$meta_update['order'] = (int) $entry['order'];
			}
			if ( isset( $entry['color'] ) && '' !== (string) $entry['color'] ) {
				$clean_color = FolderRepository::sanitize_hex_color( (string) $entry['color'] );
				if ( '' !== $clean_color ) {
					$meta_update['color'] = $clean_color;
				}
			}
			if ( ! empty( $meta_update ) ) {
				FolderRepository::update_folder( $folder_id, $meta_update );
			}
		}

		// Pre-index all attachments on the destination site by `_wp_attached_file` and `_mkmf_sha1`.
		$by_attached_file = self::index_attachments_by_meta( '_wp_attached_file' );
		$by_sha1          = self::index_attachments_by_meta( Sha1Helper::META_KEY );

		$matched_by_path = 0;
		$matched_by_sha1 = 0;
		$matched_by_id   = 0;
		$unmatched       = 0;

		$assignments = isset( $payload['assignments'] ) && is_array( $payload['assignments'] )
			? array_slice( $payload['assignments'], 0, 50000 )
			: array();

		foreach ( $assignments as $item ) {
			if ( ! is_array( $item ) || empty( $item['folder_paths'] ) || ! is_array( $item['folder_paths'] ) ) {
				continue;
			}

			$target_att_id = 0;
			$attached_file = isset( $item['attached_file'] ) ? trim( (string) $item['attached_file'] ) : '';
			$sha1          = isset( $item['sha1'] ) ? strtolower( trim( (string) $item['sha1'] ) ) : '';
			$orig_id       = isset( $item['attachment_id'] ) ? absint( $item['attachment_id'] ) : 0;

			if ( '' !== $attached_file && isset( $by_attached_file[ $attached_file ] ) && 'attachment' === get_post_type( $by_attached_file[ $attached_file ] ) ) {
				$target_att_id = $by_attached_file[ $attached_file ];
				++$matched_by_path;
			} elseif ( '' !== $sha1 && isset( $by_sha1[ $sha1 ] ) && 'attachment' === get_post_type( $by_sha1[ $sha1 ] ) ) {
				$target_att_id = $by_sha1[ $sha1 ];
				++$matched_by_sha1;
			} elseif ( $orig_id > 0 && 'attachment' === get_post_type( $orig_id ) ) {
				$target_att_id = $orig_id;
				++$matched_by_id;
			} else {
				++$unmatched;
				continue;
			}

			$term_ids = array();
			foreach ( $item['folder_paths'] as $fpath ) {
				$fpath = sanitize_text_field( (string) $fpath );
				if ( '' === $fpath ) {
					continue;
				}
				if ( ! isset( $path_to_id[ $fpath ] ) ) {
					$ensured = FolderRepository::ensure_path( $fpath, '/' );
					if ( ! is_wp_error( $ensured ) ) {
						$path_to_id[ $fpath ] = (int) $ensured['folder_id'];
						$folders_created     += (int) $ensured['created_count'];
					}
				}
				if ( isset( $path_to_id[ $fpath ] ) ) {
					$term_ids[] = $path_to_id[ $fpath ];
				}
			}

			if ( ! empty( $term_ids ) ) {
				wp_set_object_terms( $target_att_id, array_unique( $term_ids ), MKMF_TAXONOMY, false );
			}
		}

		FolderRepository::flush_cache();

		return array(
			'folders_created' => $folders_created,
			'folders_reused'  => $folders_reused,
			'matched_by_path' => $matched_by_path,
			'matched_by_sha1' => $matched_by_sha1,
			'matched_by_id'   => $matched_by_id,
			'unmatched'       => $unmatched,
			'tree'            => FolderRepository::get_tree( true ),
		);
	}

	/**
	 * Builds a meta_value => attachment_id lookup map for all attachments via WP_Query.
	 *
	 * @return array<string, int>
	 */
	private static function index_attachments_by_meta( string $meta_key ): array {
		$map   = array();
		$paged = 1;
		$batch = 500;

		do {
			$ids = get_posts(
				array(
					'post_type'              => 'attachment',
					'post_status'            => array( 'inherit', 'private' ),
					'posts_per_page'         => $batch,
					'paged'                  => $paged,
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
				)
			);
			foreach ( $ids as $att_id ) {
				$att_id = (int) $att_id;
				$val    = trim( (string) get_post_meta( $att_id, $meta_key, true ) );
				if ( '' !== $val && ! isset( $map[ $val ] ) ) {
					$map[ $val ] = $att_id;
				}
			}
			$batch_count = count( $ids );
			++$paged;
		} while ( $batch_count === $batch );

		return $map;
	}
}
