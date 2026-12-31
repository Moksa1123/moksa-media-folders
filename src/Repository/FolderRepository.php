<?php
/**
 * Folder data access, tree building, sorting, assignment, and ensure-path operations.
 *
 * Uses zero custom database tables — built exclusively on WordPress taxonomy and termmeta.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Repository;

defined( 'ABSPATH' ) || exit;

final class FolderRepository {

	public const META_ORDER        = '_mkmf_order';
	public const META_COLOR        = '_mkmf_color';
	public const META_AUTHOR       = '_mkmf_author';
	public const META_FILESIZE     = '_mkmf_filesize';
	public const CACHE_KEY         = 'mkmf_tree_cache';
	public const CACHE_VER_KEY     = 'mkmf_tree_cache_ver';
	public const MAX_NAME_LENGTH   = 200;
	public const MAX_PATH_DEPTH    = 20;
	public const MAX_ASSIGN_BATCH  = 500;
	public const MAX_REORDER_BATCH = 1000;

	/**
	 * Returns whether user-based folder isolation is enabled.
	 */
	public static function is_user_based_mode(): bool {
		return '1' === get_option( 'mkmf_user_based_folders', '0' );
	}

	/**
	 * Returns whether the current user should only see and manage their own folders.
	 */
	public static function is_scoped_user(): bool {
		return self::is_user_based_mode() && ! current_user_can( 'manage_options' );
	}

	/**
	 * Returns whether the numbers next to the folders include their subfolders.
	 */
	public static function counts_subfolders(): bool {
		return 'total' === get_option( 'mkmf_folder_count_mode', 'direct' );
	}

	/**
	 * Checks whether a user can access and manage a specific folder term.
	 */
	public static function can_access_folder( int $term_id, ?int $user_id = null ): bool {
		if ( ! self::is_user_based_mode() ) {
			return true;
		}
		if ( null === $user_id && current_user_can( 'manage_options' ) ) {
			return true;
		}
		$uid = null !== $user_id ? $user_id : get_current_user_id();
		if ( $uid <= 0 ) {
			return false;
		}
		if ( null !== $user_id && user_can( $uid, 'manage_options' ) ) {
			return true;
		}
		$owner = (int) get_term_meta( $term_id, self::META_AUTHOR, true );
		return $owner > 0 && $owner === $uid;
	}

	/**
	 * Clears cached tree data across all user scopes.
	 */
	public static function flush_cache(): void {
		delete_transient( self::CACHE_KEY );
		wp_cache_delete( self::CACHE_KEY, 'moksa_media_folders' );
		$ver = (int) wp_cache_get( self::CACHE_VER_KEY, 'moksa_media_folders' );
		wp_cache_set( self::CACHE_VER_KEY, $ver + 1, 'moksa_media_folders', 3600 );
	}

	/**
	 * Returns the full folder tree, flat list, and global media counts.
	 *
	 * "count" is the number of files in the folder itself. "count_total", with the files in its
	 * subfolders, is only there when the site shows that number. "above" is only there when the parent
	 * is hidden from the current user: the closest folder above it that is not, or 0.
	 *
	 * @return array{folders: array<int, array<string, mixed>>, flat: array<int, array<string, mixed>>, counts: array{all: int, uncategorized: int}}
	 */
	public static function get_tree( bool $skip_cache = false ): array {
		// Neither setting is autoloaded: read both with one query.
		wp_prime_option_caches( array( 'mkmf_user_based_folders', 'mkmf_folder_count_mode' ) );
		$scoped    = self::is_scoped_user();
		$uid       = $scoped ? get_current_user_id() : 0;
		$ver       = (int) wp_cache_get( self::CACHE_VER_KEY, 'moksa_media_folders' );
		$totals    = self::counts_subfolders();
		$cache_key = self::CACHE_KEY . '_v' . $ver . '_u' . $uid . ( $totals ? '_total' : '' );

		if ( ! $skip_cache ) {
			$cached = wp_cache_get( $cache_key, 'moksa_media_folders' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => MKMF_TAXONOMY,
				'hide_empty' => false,
			)
		);

		$flat    = array();
		$parents = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$parents[ (int) $term->term_id ] = (int) $term->parent;
				if ( $scoped && ! self::can_access_folder( (int) $term->term_id, $uid ) ) {
					continue;
				}
				$order = get_term_meta( $term->term_id, self::META_ORDER, true );
				$color = (string) get_term_meta( $term->term_id, self::META_COLOR, true );

				$flat[] = array(
					'id'       => (int) $term->term_id,
					'name'     => self::display_name( $term ),
					'slug'     => (string) $term->slug,
					'parent'   => (int) $term->parent,
					'order'    => '' !== $order ? (int) $order : 0,
					'color'    => self::sanitize_hex_color( $color ),
					'count'    => (int) $term->count,
					'author'   => (int) get_term_meta( $term->term_id, self::META_AUTHOR, true ),
					'children' => array(),
				);
			}
		}

		if ( $totals ) {
			$numbers = self::roll_up_counts( $parents, array_column( $flat, 'count', 'id' ), self::get_shared_attachments() );
			foreach ( $flat as $i => $node ) {
				$flat[ $i ]['count_total'] = $numbers[ $node['id'] ];
			}
		}

		if ( $scoped ) {
			$flat = self::link_past_hidden_folders( $flat, $parents );
		}

		usort(
			$flat,
			static function ( array $a, array $b ): int {
				if ( $a['order'] !== $b['order'] ) {
					return $a['order'] <=> $b['order'];
				}
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);

		$by_id = array();
		foreach ( $flat as $node ) {
			$by_id[ $node['id'] ] = $node;
		}

		$roots = array();
		foreach ( $by_id as $id => $node ) {
			$parent_id = $node['parent'];
			if ( $parent_id > 0 && isset( $by_id[ $parent_id ] ) ) {
				$by_id[ $parent_id ]['children'][] = &$by_id[ $id ];
			} else {
				$roots[] = &$by_id[ $id ];
			}
		}
		unset( $node );

		// Re-index flat list without recursive children references.
		$clean_flat = array_map(
			static function ( array $item ): array {
				unset( $item['children'] );
				return $item;
			},
			$flat
		);

		$result = array(
			'folders' => array_values( $roots ),
			'flat'    => array_values( $clean_flat ),
			'counts'  => self::get_counts(),
		);

		wp_cache_set( $cache_key, $result, 'moksa_media_folders', 300 );
		return $result;
	}

	/**
	 * Adds "above" to the folders whose parent is not in the list.
	 *
	 * @param array<int, array<string, mixed>> $flat    Folders the user can see.
	 * @param array<int, int>                  $parents Folder ID => parent ID, for all folders.
	 * @return array<int, array<string, mixed>>
	 */
	private static function link_past_hidden_folders( array $flat, array $parents ): array {
		$visible = array_flip( array_column( $flat, 'id' ) );
		foreach ( $flat as $i => $node ) {
			$at = $node['parent'];
			if ( $at <= 0 || isset( $visible[ $at ] ) ) {
				continue;
			}
			$seen = array();
			while ( $at > 0 && ! isset( $visible[ $at ] ) && ! isset( $seen[ $at ] ) ) {
				$seen[ $at ] = true;
				$at          = $parents[ $at ] ?? 0;
			}
			$flat[ $i ]['above'] = isset( $visible[ $at ] ) ? $at : 0;
		}
		return $flat;
	}

	/**
	 * Adds the number of files in each folder to all folders above it. A file that is in several
	 * folders counts once in every folder above them.
	 *
	 * @param array<int, int>   $parents Folder ID => parent ID, for all folders, so that a hidden folder does not cut off the ones below it.
	 * @param array<int, int>   $counts  Folder ID => number of files in it, for the folders to return.
	 * @param array<int, int[]> $shared  Attachment ID => folder IDs, for the files in more than one folder.
	 * @return array<int, int> Folder ID => number of files including subfolders.
	 */
	public static function roll_up_counts( array $parents, array $counts, array $shared ): array {
		$totals = array_fill_keys( array_keys( $counts ), 0 );
		$chains = array();
		foreach ( $counts as $id => $count ) {
			$seen  = array();
			$chain = array();
			for ( $at = $id; $at > 0 && ! isset( $seen[ $at ] ); $at = $parents[ $at ] ?? 0 ) {
				$seen[ $at ] = true;
				if ( isset( $counts[ $at ] ) ) {
					$chain[]        = $at;
					$totals[ $at ] += $count;
				}
			}
			$chains[ $id ] = $chain;
		}

		foreach ( $shared as $folders ) {
			$counted = array();
			foreach ( $folders as $folder ) {
				foreach ( $chains[ $folder ] ?? array() as $at ) {
					if ( isset( $counted[ $at ] ) ) {
						--$totals[ $at ];
					}
					$counted[ $at ] = true;
				}
			}
		}
		return $totals;
	}

	/**
	 * Returns the attachments that are in more than one folder, with their folders.
	 *
	 * @return array<int, int[]> Attachment ID => folder IDs.
	 */
	private static function get_shared_attachments(): array {
		$ids = array_keys(
			array_filter(
				array_count_values( self::get_foldered_rows() ),
				static function ( int $times ): bool {
					return $times > 1;
				}
			)
		);
		if ( empty( $ids ) ) {
			return array();
		}
		$terms  = wp_get_object_terms( $ids, MKMF_TAXONOMY, array( 'fields' => 'all_with_object_id' ) );
		$shared = array();
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			$shared[ (int) $term->object_id ][] = (int) $term->term_id;
		}
		return $shared;
	}

	/**
	 * Counts total attachments and uncategorized attachments.
	 *
	 * @return array{all: int, uncategorized: int}
	 */
	public static function get_counts(): array {
		$base_args = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'private' ),
			'posts_per_page' => 1,
			'fields'         => 'ids',
		);

		if ( self::is_scoped_user() ) {
			$base_args['author'] = get_current_user_id();
		}

		$all_query = new \WP_Query( $base_args );
		$all       = (int) $all_query->found_posts;

		$uncat_query   = new \WP_Query( self::restrict_query_to_folder( $base_args, -1 ) );
		$uncategorized = (int) $uncat_query->found_posts;

		return array(
			'all'           => $all,
			'uncategorized' => $uncategorized,
		);
	}

	/**
	 * Creates a new media folder. It belongs to the current user unless another owner is given.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function create_folder( string $name, int $parent_id = 0, string $color = '', ?int $order = null, ?int $owner_id = null ) {
		$name = sanitize_text_field( trim( $name ) );
		if ( '' === $name ) {
			return new \WP_Error(
				'mkmf_empty_name',
				__( 'Folder name cannot be empty.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}
		if ( mb_strlen( $name ) > self::MAX_NAME_LENGTH ) {
			return new \WP_Error(
				'mkmf_name_too_long',
				__( 'Folder name exceeds the maximum length.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		$raw_color = trim( $color );
		$color     = self::sanitize_hex_color( $raw_color );
		if ( '' !== $raw_color && '' === $color ) {
			return new \WP_Error(
				'mkmf_invalid_color',
				__( 'Folder color must be a valid 6-digit hex code (e.g. #3b82f6).', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		if ( $parent_id > 0 ) {
			$parent_term = get_term( $parent_id, MKMF_TAXONOMY );
			if ( ! ( $parent_term instanceof \WP_Term ) ) {
				return new \WP_Error(
					'mkmf_invalid_parent',
					__( 'Parent folder does not exist.', 'moksa-media-folders' ),
					array( 'status' => 404 )
				);
			}
			if ( ! self::can_access_folder( $parent_id ) ) {
				return new \WP_Error(
					'mkmf_forbidden',
					__( 'You do not have permission to use this parent folder.', 'moksa-media-folders' ),
					array( 'status' => 403 )
				);
			}
		}

		// Check if a sibling with the exact same name already exists.
		$existing = self::find_sibling_by_name( $name, $parent_id );
		if ( $existing > 0 ) {
			return new \WP_Error(
				'mkmf_duplicate_folder',
				__( 'A folder with this name already exists at the same level.', 'moksa-media-folders' ),
				array( 'status' => 409 )
			);
		}

		$slug   = sanitize_title( $name ) . '-' . wp_generate_password( 4, false, false );
		$result = wp_insert_term(
			wp_slash( $name ),
			MKMF_TAXONOMY,
			array(
				'parent' => $parent_id,
				'slug'   => $slug,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$term_id = (int) $result['term_id'];
		update_term_meta( $term_id, self::META_AUTHOR, $owner_id ?? get_current_user_id() );
		if ( '' !== $color ) {
			update_term_meta( $term_id, self::META_COLOR, $color );
		}

		if ( null === $order ) {
			$order = self::next_order_for_parent( $parent_id );
		}
		update_term_meta( $term_id, self::META_ORDER, $order );

		// Simultaneous requests can each create the same folder. The first one is kept and the others,
		// still empty, are removed again.
		$first = self::find_sibling_by_name( $name, $parent_id );
		if ( $first > 0 && $first !== $term_id ) {
			wp_delete_term( $term_id, MKMF_TAXONOMY );
			self::flush_cache();
			return new \WP_Error(
				'mkmf_duplicate_folder',
				__( 'A folder with this name already exists at the same level.', 'moksa-media-folders' ),
				array( 'status' => 409 )
			);
		}

		self::flush_cache();

		return self::format_folder( $term_id );
	}

	/**
	 * Updates a folder's name, parent, color, or order.
	 *
	 * @param int                  $term_id Folder term ID.
	 * @param array<string, mixed> $data    Fields to update.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function update_folder( int $term_id, array $data ) {
		$term = get_term( $term_id, MKMF_TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return new \WP_Error(
				'mkmf_not_found',
				__( 'Folder not found.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}
		if ( ! self::can_access_folder( $term_id ) ) {
			return new \WP_Error(
				'mkmf_forbidden',
				__( 'You do not have permission to modify this folder.', 'moksa-media-folders' ),
				array( 'status' => 403 )
			);
		}

		$update_args = array();

		if ( array_key_exists( 'name', $data ) ) {
			$name = sanitize_text_field( trim( (string) $data['name'] ) );
			if ( '' === $name ) {
				return new \WP_Error(
					'mkmf_empty_name',
					__( 'Folder name cannot be empty.', 'moksa-media-folders' ),
					array( 'status' => 400 )
				);
			}
			if ( mb_strlen( $name ) > self::MAX_NAME_LENGTH ) {
				return new \WP_Error(
					'mkmf_name_too_long',
					__( 'Folder name exceeds the maximum length.', 'moksa-media-folders' ),
					array( 'status' => 400 )
				);
			}
			$update_args['name'] = wp_slash( $name );
		}

		if ( array_key_exists( 'parent', $data ) ) {
			$new_parent = absint( $data['parent'] );
			if ( $new_parent === $term_id ) {
				return new \WP_Error(
					'mkmf_invalid_parent',
					__( 'A folder cannot be its own parent.', 'moksa-media-folders' ),
					array( 'status' => 400 )
				);
			}
			if ( $new_parent > 0 ) {
				$parent_term = get_term( $new_parent, MKMF_TAXONOMY );
				if ( ! ( $parent_term instanceof \WP_Term ) ) {
					return new \WP_Error(
						'mkmf_invalid_parent',
						__( 'Parent folder does not exist.', 'moksa-media-folders' ),
						array( 'status' => 404 )
					);
				}
				if ( ! self::can_access_folder( $new_parent ) ) {
					return new \WP_Error(
						'mkmf_forbidden',
						__( 'You do not have permission to move into this parent folder.', 'moksa-media-folders' ),
						array( 'status' => 403 )
					);
				}
				$ancestors = get_ancestors( $new_parent, MKMF_TAXONOMY, 'taxonomy' );
				if ( in_array( $term_id, $ancestors, true ) ) {
					return new \WP_Error(
						'mkmf_circular_parent',
						__( 'Cannot move a folder into one of its own descendants.', 'moksa-media-folders' ),
						array( 'status' => 400 )
					);
				}
			}
			$update_args['parent'] = $new_parent;
		}

		if ( ! empty( $update_args ) ) {
			$updated = wp_update_term( $term_id, MKMF_TAXONOMY, $update_args );
			if ( is_wp_error( $updated ) ) {
				return $updated;
			}
		}

		if ( array_key_exists( 'color', $data ) ) {
			$raw_color = trim( (string) $data['color'] );
			$color     = self::sanitize_hex_color( $raw_color );
			if ( '' !== $raw_color && '' === $color ) {
				return new \WP_Error(
					'mkmf_invalid_color',
					__( 'Folder color must be a valid 6-digit hex code (e.g. #3b82f6).', 'moksa-media-folders' ),
					array( 'status' => 400 )
				);
			}
			if ( '' === $color ) {
				delete_term_meta( $term_id, self::META_COLOR );
			} else {
				update_term_meta( $term_id, self::META_COLOR, $color );
			}
		}

		if ( array_key_exists( 'order', $data ) ) {
			update_term_meta( $term_id, self::META_ORDER, (int) $data['order'] );
		}

		self::flush_cache();

		return self::format_folder( $term_id );
	}

	/**
	 * Deletes a folder term without touching any media attachment files.
	 *
	 * @return true|\WP_Error
	 */
	public static function delete_folder( int $term_id ) {
		$term = get_term( $term_id, MKMF_TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return new \WP_Error(
				'mkmf_not_found',
				__( 'Folder not found.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}
		if ( ! self::can_access_folder( $term_id ) ) {
			return new \WP_Error(
				'mkmf_forbidden',
				__( 'You do not have permission to delete this folder.', 'moksa-media-folders' ),
				array( 'status' => 403 )
			);
		}
		if ( self::is_scoped_user() && self::holds_items_of_others( $term_id ) ) {
			return new \WP_Error(
				'mkmf_folder_in_use',
				__( 'This folder contains folders or files of other users. Ask an administrator to delete it.', 'moksa-media-folders' ),
				array( 'status' => 409 )
			);
		}

		$result = wp_delete_term( $term_id, MKMF_TAXONOMY );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		self::flush_cache();
		return true;
	}

	/**
	 * Checks whether deleting a folder would move folders or files the current user cannot manage.
	 */
	private static function holds_items_of_others( int $term_id ): bool {
		$children = get_term_children( $term_id, MKMF_TAXONOMY );
		foreach ( is_array( $children ) ? $children : array() as $child_id ) {
			if ( ! self::can_access_folder( (int) $child_id ) ) {
				return true;
			}
		}
		$ids = self::get_attachment_ids_in_folders( array( $term_id ) );
		_prime_post_caches( $ids, false, false );
		foreach ( $ids as $att_id ) {
			if ( ! current_user_can( 'edit_post', $att_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Batch updates folder ordering and parent hierarchy.
	 *
	 * @param array<int, array<string, mixed>> $items List of {id, parent, order}.
	 */
	public static function reorder_folders( array $items ): int {
		$items   = array_slice( $items, 0, self::MAX_REORDER_BATCH );
		$updated = 0;
		foreach ( $items as $item ) {
			$id = isset( $item['id'] ) ? absint( $item['id'] ) : 0;
			if ( $id <= 0 ) {
				continue;
			}
			$payload = array();
			if ( isset( $item['parent'] ) ) {
				$payload['parent'] = absint( $item['parent'] );
			}
			if ( isset( $item['order'] ) ) {
				$payload['order'] = (int) $item['order'];
			}
			if ( ! empty( $payload ) ) {
				$res = self::update_folder( $id, $payload );
				if ( ! is_wp_error( $res ) ) {
					++$updated;
				}
			}
		}
		self::flush_cache();
		return $updated;
	}

	/**
	 * Assigns attachments to a folder, or uncategorizes them when $folder_id is 0.
	 *
	 * Verifies that every target ID is an attachment and, when $check_caps is true,
	 * confirms the current user can edit each attachment.
	 *
	 * @param int        $folder_id      Target folder term ID, or 0 for Uncategorized.
	 * @param array<int> $attachment_ids List of attachment post IDs.
	 * @param bool       $check_caps     Whether to enforce per-attachment edit_post capability.
	 */
	public static function assign_attachments( int $folder_id, array $attachment_ids, bool $check_caps = true ): int {
		if ( $folder_id > 0 ) {
			$term = get_term( $folder_id, MKMF_TAXONOMY );
			if ( ! ( $term instanceof \WP_Term ) ) {
				return 0;
			}
			if ( $check_caps && ! self::can_access_folder( $folder_id ) ) {
				return 0;
			}
		}

		$attachment_ids = array_slice( array_values( array_unique( array_map( 'absint', $attachment_ids ) ) ), 0, self::MAX_ASSIGN_BATCH );
		$assigned       = 0;
		$terms          = $folder_id > 0 ? array( $folder_id ) : array();

		foreach ( $attachment_ids as $att_id ) {
			if ( $att_id <= 0 || 'attachment' !== get_post_type( $att_id ) ) {
				continue;
			}
			if ( $check_caps && ! current_user_can( 'edit_post', $att_id ) ) {
				continue;
			}
			$res = wp_set_object_terms( $att_id, $terms, MKMF_TAXONOMY, false );
			if ( ! is_wp_error( $res ) ) {
				++$assigned;
			}
		}

		self::flush_cache();
		return $assigned;
	}

	/**
	 * Idempotently creates or resolves a nested folder path (similar to mkdir -p).
	 *
	 * @return array{folder_id: int, created_count: int, path: string, chain: array<int, array<string, mixed>>}|\WP_Error
	 */
	public static function ensure_path( string $path, string $delimiter = '/' ) {
		$delimiter = '' !== $delimiter ? $delimiter : '/';
		return self::ensure_segments( explode( $delimiter, $path ), $delimiter );
	}

	/**
	 * Creates or resolves nested folders from a list of folder names, outermost first.
	 *
	 * @param string[] $names     Folder names.
	 * @param string   $delimiter Delimiter used in the returned path.
	 * @return array{folder_id: int, created_count: int, path: string, chain: array<int, array<string, mixed>>}|\WP_Error
	 */
	public static function ensure_segments( array $names, string $delimiter = '/' ) {
		$segments = array_values(
			array_filter(
				array_map(
					static fn( string $part ): string => sanitize_text_field( trim( $part ) ),
					$names
				),
				static fn( string $part ): bool => '' !== $part
			)
		);

		if ( empty( $segments ) ) {
			return new \WP_Error(
				'mkmf_empty_path',
				__( 'Folder path cannot be empty.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}
		if ( count( $segments ) > self::MAX_PATH_DEPTH ) {
			return new \WP_Error(
				'mkmf_path_too_deep',
				__( 'Folder path exceeds the maximum nesting depth.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		$parent_id     = 0;
		$created_count = 0;
		$chain         = array();

		foreach ( $segments as $segment ) {
			$existing_id = self::find_sibling_by_name( $segment, $parent_id );
			if ( $existing_id > 0 ) {
				$node      = self::format_folder( $existing_id );
				$parent_id = $existing_id;
			} else {
				$created = self::create_folder( $segment, $parent_id );
				if ( is_wp_error( $created ) ) {
					// Another request may have created the same folder in the meantime.
					$existing_id = 'mkmf_duplicate_folder' === $created->get_error_code() ? self::find_sibling_by_name( $segment, $parent_id ) : 0;
					if ( $existing_id <= 0 ) {
						return $created;
					}
					$created = self::format_folder( $existing_id );
				} else {
					++$created_count;
				}
				$node      = $created;
				$parent_id = (int) $created['id'];
			}
			$chain[] = $node;
		}

		return array(
			'folder_id'     => $parent_id,
			'created_count' => $created_count,
			'path'          => implode( $delimiter, $segments ),
			'chain'         => $chain,
		);
	}

	/**
	 * Returns a folder name as the user typed it. WordPress stores &, < and > in term names as HTML entities.
	 */
	public static function display_name( \WP_Term $term ): string {
		return wp_specialchars_decode( $term->name, ENT_NOQUOTES );
	}

	/**
	 * Finds a folder with an exact name under the given parent. When several match, the oldest one is returned.
	 */
	public static function find_sibling_by_name( string $name, int $parent_id ): int {
		// The name in the form WordPress stores it.
		$stored = wp_unslash( (string) sanitize_term_field( 'name', wp_slash( sanitize_text_field( trim( $name ) ) ), 0, MKMF_TAXONOMY, 'db' ) );

		// Looked up by name, not by parent: a query by parent relies on the cached folder hierarchy, which
		// can miss a folder that another request has just created.
		$terms = get_terms(
			array(
				'taxonomy'   => MKMF_TAXONOMY,
				'hide_empty' => false,
				'name'       => wp_slash( $stored ),
			)
		);
		if ( ! is_array( $terms ) ) {
			return 0;
		}
		$found = null;
		foreach ( $terms as $term ) {
			if ( (int) $term->parent !== $parent_id || $term->name !== $stored || ( null !== $found && $found->term_taxonomy_id < $term->term_taxonomy_id ) ) {
				continue;
			}
			if ( self::is_scoped_user() ) {
				self::wait_for_owner( (int) $term->term_id );
				if ( ! self::can_access_folder( (int) $term->term_id ) ) {
					continue;
				}
			}
			$found = $term;
		}
		return null !== $found ? (int) $found->term_id : 0;
	}

	/**
	 * Waits up to 0.2 seconds for the owner of a folder that another request is creating right now.
	 */
	private static function wait_for_owner( int $term_id ): void {
		for ( $i = 0; $i < 10; $i++ ) {
			if ( '' !== get_term_meta( $term_id, self::META_AUTHOR, true ) ) {
				return;
			}
			usleep( 20000 );
			wp_cache_delete( $term_id, 'term_meta' );
		}
	}

	/**
	 * Sorts accessible folders alphabetically by name within each parent level.
	 *
	 * @param string $direction 'asc' for A-Z or 'desc' for Z-A.
	 */
	public static function sort_folders_alphabetically( string $direction = 'asc' ): int {
		$desc  = ( 'desc' === strtolower( $direction ) );
		$terms = get_terms(
			array(
				'taxonomy'   => MKMF_TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return 0;
		}

		$scoped    = self::is_scoped_user();
		$by_parent = array();
		foreach ( $terms as $term ) {
			if ( $scoped && ! self::can_access_folder( (int) $term->term_id ) ) {
				continue;
			}
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$updated = 0;
		foreach ( $by_parent as $siblings ) {
			usort(
				$siblings,
				static function ( \WP_Term $a, \WP_Term $b ) use ( $desc ): int {
					$cmp = strnatcasecmp( (string) $a->name, (string) $b->name );
					return $desc ? -$cmp : $cmp;
				}
			);
			$order = 0;
			foreach ( $siblings as $term ) {
				update_term_meta( (int) $term->term_id, self::META_ORDER, $order );
				++$order;
				++$updated;
			}
		}

		self::flush_cache();
		return $updated;
	}

	/**
	 * Ensures an attachment has its byte filesize indexed in post meta for fast sorting.
	 */
	public static function ensure_attachment_filesize( int $attachment_id, ?array $metadata = null ): int {
		if ( $attachment_id <= 0 ) {
			return 0;
		}
		$size = 0;
		if ( is_array( $metadata ) && isset( $metadata['filesize'] ) && is_numeric( $metadata['filesize'] ) ) {
			$size = (int) $metadata['filesize'];
		} else {
			$stored_meta = wp_get_attachment_metadata( $attachment_id );
			if ( is_array( $stored_meta ) && isset( $stored_meta['filesize'] ) && is_numeric( $stored_meta['filesize'] ) ) {
				$size = (int) $stored_meta['filesize'];
			}
		}
		if ( $size <= 0 ) {
			$file = get_attached_file( $attachment_id );
			if ( is_string( $file ) && '' !== $file && is_readable( $file ) ) {
				$measured = filesize( $file );
				if ( false !== $measured ) {
					$size = (int) $measured;
				}
			}
		}
		update_post_meta( $attachment_id, self::META_FILESIZE, $size );
		return $size;
	}

	/**
	 * Returns the indexed byte size of an attachment, indexing it first when missing.
	 */
	public static function get_attachment_filesize( int $attachment_id ): int {
		$stored = get_post_meta( $attachment_id, self::META_FILESIZE, true );
		if ( '' !== $stored && is_numeric( $stored ) ) {
			return (int) $stored;
		}
		return self::ensure_attachment_filesize( $attachment_id );
	}

	/**
	 * Returns attachment IDs assigned to any of the given folders.
	 *
	 * @param int[] $folder_ids Folder term IDs.
	 * @return int[]
	 */
	public static function get_attachment_ids_in_folders( array $folder_ids ): array {
		$folder_ids = array_values( array_filter( array_map( 'intval', $folder_ids ) ) );
		if ( empty( $folder_ids ) ) {
			return array();
		}
		$ids = get_objects_in_term( $folder_ids, MKMF_TAXONOMY );
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/**
	 * Returns IDs of every attachment that sits in at least one folder.
	 *
	 * @return int[]
	 */
	public static function get_all_foldered_attachment_ids(): array {
		return array_values( array_unique( self::get_foldered_rows() ) );
	}

	/**
	 * Returns the attachment ID of every assignment to a folder. A file in two folders is listed twice.
	 *
	 * @return int[]
	 */
	private static function get_foldered_rows(): array {
		$folder_ids = get_terms(
			array(
				'taxonomy'   => MKMF_TAXONOMY,
				'hide_empty' => false,
				'fields'     => 'ids',
			)
		);
		if ( ! is_array( $folder_ids ) || empty( $folder_ids ) ) {
			return array();
		}
		$ids = get_objects_in_term( array_map( 'intval', $folder_ids ), MKMF_TAXONOMY );
		return is_array( $ids ) ? array_map( 'intval', $ids ) : array();
	}

	/**
	 * Limits WP_Query arguments to a folder, its accessible descendants, or the uncategorized set.
	 *
	 * Existing post__in restrictions are intersected, so an access restriction set earlier is kept.
	 *
	 * @param array<string, mixed> $args             Query arguments.
	 * @param int                  $folder_id        Folder term ID, or -1 for uncategorized.
	 * @param bool                 $include_children Whether to include accessible descendant folders.
	 * @return array<string, mixed>
	 */
	public static function restrict_query_to_folder( array $args, int $folder_id, bool $include_children = false ): array {
		if ( -1 === $folder_id ) {
			$foldered = self::get_all_foldered_attachment_ids();
			if ( empty( $foldered ) ) {
				return $args;
			}

			// Collect the IDs matching the other conditions, then keep the ones in no folder.
			$probe = $args;
			unset( $probe['paged'], $probe['offset'], $probe['posts_per_archive_page'], $probe['orderby'], $probe['order'] );
			$probe['post_type']              = 'attachment';
			$probe['fields']                 = 'ids';
			$probe['posts_per_page']         = -1;
			$probe['no_found_rows']          = true;
			$probe['update_post_term_cache'] = false;
			$probe['update_post_meta_cache'] = false;
			if ( empty( $probe['post_status'] ) ) {
				$probe['post_status'] = array( 'inherit', 'private' );
			}

			$ids              = array_values( array_diff( array_map( 'intval', get_posts( $probe ) ), $foldered ) );
			$args['post__in'] = empty( $ids ) ? array( 0 ) : $ids;
			return $args;
		}

		if ( $folder_id <= 0 ) {
			return $args;
		}

		$folders = $include_children ? self::get_accessible_folder_ids( $folder_id ) : array( $folder_id );
		$ids     = self::get_attachment_ids_in_folders( $folders );
		if ( isset( $args['post__in'] ) && is_array( $args['post__in'] ) && ! empty( $args['post__in'] ) ) {
			$ids = array_values( array_intersect( $ids, array_map( 'intval', $args['post__in'] ) ) );
		}
		$args['post__in'] = empty( $ids ) ? array( 0 ) : $ids;
		return $args;
	}

	/**
	 * Returns attachment IDs belonging to a folder (optionally including descendant folders).
	 *
	 * @param int  $folder_id        Folder term ID, or -1 for uncategorized.
	 * @param bool $include_children Whether to include descendant folders.
	 * @param int  $limit            Maximum number of IDs to return (0 for unlimited).
	 * @return array<int>
	 */
	public static function get_attachment_ids_in_folder( int $folder_id, bool $include_children = false, int $limit = 0 ): array {
		$args = array(
			'post_type'      => 'attachment',
			'post_status'    => array( 'inherit', 'private' ),
			'posts_per_page' => $limit > 0 ? $limit : -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		$ids = get_posts( self::restrict_query_to_folder( $args, $folder_id, $include_children ) );
		return array_map( 'intval', $ids );
	}

	/**
	 * Returns the folder and every descendant folder the current user may access.
	 *
	 * In user-based mode each descendant is checked on its own, so a folder owned by
	 * another user is left out even when it sits below one of the current user's folders.
	 *
	 * @param int $folder_id Root folder term ID.
	 * @return int[]
	 */
	public static function get_accessible_folder_ids( int $folder_id ): array {
		$ids      = array( $folder_id );
		$children = get_term_children( $folder_id, MKMF_TAXONOMY );
		if ( is_array( $children ) ) {
			foreach ( $children as $child_id ) {
				$child_id = (int) $child_id;
				if ( self::can_access_folder( $child_id ) ) {
					$ids[] = $child_id;
				}
			}
		}
		return $ids;
	}

	/**
	 * Builds the full slash-separated path for a folder term.
	 */
	public static function get_folder_path( int $term_id, string $delimiter = '/' ): string {
		return implode( $delimiter, self::get_folder_names( $term_id ) );
	}

	/**
	 * Returns the stored names from the top-level folder down to the given folder.
	 *
	 * @return string[]
	 */
	public static function get_folder_names( int $term_id ): array {
		$term = get_term( $term_id, MKMF_TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return array();
		}
		$ancestors = array_reverse( get_ancestors( $term_id, MKMF_TAXONOMY, 'taxonomy' ) );
		$parts     = array();
		foreach ( $ancestors as $ancestor_id ) {
			$anc = get_term( (int) $ancestor_id, MKMF_TAXONOMY );
			if ( $anc instanceof \WP_Term ) {
				$parts[] = $anc->name;
			}
		}
		$parts[] = $term->name;
		return $parts;
	}

	/**
	 * Formats a single folder term for API responses.
	 *
	 * @return array<string, mixed>
	 */
	public static function format_folder( int $term_id ): array {
		$term = get_term( $term_id, MKMF_TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return array();
		}
		return array(
			'id'     => (int) $term->term_id,
			'name'   => self::display_name( $term ),
			'slug'   => (string) $term->slug,
			'parent' => (int) $term->parent,
			'order'  => (int) get_term_meta( $term->term_id, self::META_ORDER, true ),
			'color'  => self::sanitize_hex_color( (string) get_term_meta( $term->term_id, self::META_COLOR, true ) ),
			'count'  => (int) $term->count,
		);
	}

	public static function sanitize_hex_color( string $color ): string {
		$color = trim( $color );
		if ( 1 === preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ) {
			return strtolower( $color );
		}
		return '';
	}

	private static function next_order_for_parent( int $parent_id ): int {
		$siblings = get_terms(
			array(
				'taxonomy'   => MKMF_TAXONOMY,
				'hide_empty' => false,
				'parent'     => $parent_id,
				'fields'     => 'ids',
			)
		);
		if ( ! is_array( $siblings ) || empty( $siblings ) ) {
			return 0;
		}
		$max = 0;
		foreach ( $siblings as $sid ) {
			$ord = (int) get_term_meta( (int) $sid, self::META_ORDER, true );
			if ( $ord >= $max ) {
				$max = $ord + 1;
			}
		}
		return $max;
	}
}
