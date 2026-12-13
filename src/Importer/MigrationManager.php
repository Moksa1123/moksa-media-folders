<?php
/**
 * Lossless, idempotent migration engine for third-party media folder plugins.
 *
 * Reads existing database tables or taxonomy terms directly without deleting source data
 * and without requiring the source plugin to remain active.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Importer;

use MoksaMediaFolders\Repository\FolderRepository;

defined( 'ABSPATH' ) || exit;

final class MigrationManager {

	public const MAP_OPTION  = 'mkmf_migration_map';
	public const CACHE_GROUP = 'moksa_media_folders_mig';

	/**
	 * Detects all supported third-party folder data present in the database.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function detect_sources(): array {
		$sources = array(
			self::detect_filebird(),
			self::detect_taxonomy_source( 'premio_folders', 'Premio Folders / Folders Pro', 'media_folder' ),
			self::detect_taxonomy_source( 'happyfiles', 'HappyFiles', 'happyfiles_category' ),
			self::detect_rml(),
			self::detect_taxonomy_source( 'wicked_folders', 'Wicked Folders', 'wf_attachment_folders' ),
			self::detect_catfolders(),
		);

		return $sources;
	}

	/**
	 * Runs an idempotent migration from the requested source key.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function migrate( string $source ) {
		return match ( $source ) {
			'filebird'           => self::migrate_filebird(),
			'premio_folders'     => self::migrate_taxonomy_source( 'premio_folders', 'media_folder', 'wcp_custom_order' ),
			'happyfiles'         => self::migrate_taxonomy_source( 'happyfiles', 'happyfiles_category', 'happyfiles_folder_position' ),
			'real_media_library' => self::migrate_rml(),
			'wicked_folders'     => self::migrate_taxonomy_source( 'wicked_folders', 'wf_attachment_folders', 'wf_order' ),
			'catfolders'         => self::migrate_catfolders(),
			default              => new \WP_Error(
				'mkmf_unknown_source',
				__( 'Unsupported migration source.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			),
		};
	}

	private static function table_exists( string $table_name ): bool {
		$cache_key = 'tbl_' . md5( $table_name );
		$cached    = wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( '1' === $cached || '0' === $cached ) {
			return '1' === $cached;
		}
		global $wpdb;
		$found  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table_name ) ) );
		$exists = ( $found === $table_name );
		wp_cache_set( $cache_key, $exists ? '1' : '0', self::CACHE_GROUP, 30 );
		return $exists;
	}

	/**
	 * Detects FileBird tables (`fbv` & `fbv_attachment_folder`).
	 *
	 * @return array<string, mixed>
	 */
	private static function detect_filebird(): array {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'fbv';
		$table_rel     = $wpdb->prefix . 'fbv_attachment_folder';

		if ( ! self::table_exists( $table_folders ) ) {
			return array(
				'key'         => 'filebird',
				'label'       => 'FileBird (Free / Pro)',
				'detected'    => false,
				'folders'     => 0,
				'assignments' => 0,
			);
		}

		$folder_count = wp_cache_get( 'cnt_fb_folders', self::CACHE_GROUP );
		if ( false === $folder_count ) {
			$folder_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = 0', $table_folders ) );
			wp_cache_set( 'cnt_fb_folders', $folder_count, self::CACHE_GROUP, 30 );
		}

		$rel_count = 0;
		if ( self::table_exists( $table_rel ) ) {
			$rel_count = wp_cache_get( 'cnt_fb_rel', self::CACHE_GROUP );
			if ( false === $rel_count ) {
				$rel_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_rel ) );
				wp_cache_set( 'cnt_fb_rel', $rel_count, self::CACHE_GROUP, 30 );
			}
		}

		return array(
			'key'         => 'filebird',
			'label'       => 'FileBird (Free / Pro)',
			'detected'    => (int) $folder_count > 0,
			'folders'     => (int) $folder_count,
			'assignments' => (int) $rel_count,
		);
	}

	/**
	 * Detects Real Media Library tables.
	 *
	 * @return array<string, mixed>
	 */
	private static function detect_rml(): array {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'realmedialibrary';
		$table_rel     = $wpdb->prefix . 'realmedialibrary_posts';

		if ( ! self::table_exists( $table_folders ) ) {
			return array(
				'key'         => 'real_media_library',
				'label'       => 'Real Media Library',
				'detected'    => false,
				'folders'     => 0,
				'assignments' => 0,
			);
		}

		$folder_count = wp_cache_get( 'cnt_rml_folders', self::CACHE_GROUP );
		if ( false === $folder_count ) {
			$folder_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_folders ) );
			wp_cache_set( 'cnt_rml_folders', $folder_count, self::CACHE_GROUP, 30 );
		}

		$rel_count = 0;
		if ( self::table_exists( $table_rel ) ) {
			$rel_count = wp_cache_get( 'cnt_rml_rel', self::CACHE_GROUP );
			if ( false === $rel_count ) {
				$rel_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_rel ) );
				wp_cache_set( 'cnt_rml_rel', $rel_count, self::CACHE_GROUP, 30 );
			}
		}

		return array(
			'key'         => 'real_media_library',
			'label'       => 'Real Media Library',
			'detected'    => (int) $folder_count > 0,
			'folders'     => (int) $folder_count,
			'assignments' => (int) $rel_count,
		);
	}

	/**
	 * Detects CatFolders tables (`catfolders` & `catfolders_posts`).
	 *
	 * @return array<string, mixed>
	 */
	private static function detect_catfolders(): array {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'catfolders';
		$table_rel     = $wpdb->prefix . 'catfolders_posts';

		if ( ! self::table_exists( $table_folders ) ) {
			return array(
				'key'         => 'catfolders',
				'label'       => 'CatFolders',
				'detected'    => false,
				'folders'     => 0,
				'assignments' => 0,
			);
		}

		$folder_count = wp_cache_get( 'cnt_catf_folders', self::CACHE_GROUP );
		if ( false === $folder_count ) {
			$folder_count = (int) $wpdb->get_var(
				$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE type = %s', $table_folders, 'attachment' )
			);
			wp_cache_set( 'cnt_catf_folders', $folder_count, self::CACHE_GROUP, 30 );
		}

		$rel_count = 0;
		if ( self::table_exists( $table_rel ) ) {
			$rel_count = wp_cache_get( 'cnt_catf_rel', self::CACHE_GROUP );
			if ( false === $rel_count ) {
				$rel_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table_rel ) );
				wp_cache_set( 'cnt_catf_rel', $rel_count, self::CACHE_GROUP, 30 );
			}
		}

		return array(
			'key'         => 'catfolders',
			'label'       => 'CatFolders',
			'detected'    => (int) $folder_count > 0,
			'folders'     => (int) $folder_count,
			'assignments' => (int) $rel_count,
		);
	}

	/**
	 * Detects taxonomy-based media folder plugins directly from core taxonomy tables.
	 *
	 * @return array<string, mixed>
	 */
	private static function detect_taxonomy_source( string $key, string $label, string $taxonomy ): array {
		global $wpdb;

		$cnt_key      = 'cnt_tax_' . md5( $taxonomy );
		$folder_count = wp_cache_get( $cnt_key, self::CACHE_GROUP );
		if ( false === $folder_count ) {
			$folder_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
					$taxonomy
				)
			);
			wp_cache_set( $cnt_key, $folder_count, self::CACHE_GROUP, 30 );
		}

		$rel_count = 0;
		if ( (int) $folder_count > 0 ) {
			$rel_key   = 'cnt_tax_rel_' . md5( $taxonomy );
			$rel_count = wp_cache_get( $rel_key, self::CACHE_GROUP );
			if ( false === $rel_count ) {
				$rel_count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(tr.object_id)
						FROM {$wpdb->term_relationships} tr
						INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
						WHERE tt.taxonomy = %s",
						$taxonomy
					)
				);
				wp_cache_set( $rel_key, $rel_count, self::CACHE_GROUP, 30 );
			}
		}

		return array(
			'key'         => $key,
			'label'       => $label,
			'detected'    => (int) $folder_count > 0,
			'folders'     => (int) $folder_count,
			'assignments' => (int) $rel_count,
		);
	}

	/**
	 * Migrates FileBird folders and attachment relationships.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function migrate_filebird() {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'fbv';
		$table_rel     = $wpdb->prefix . 'fbv_attachment_folder';

		if ( ! self::table_exists( $table_folders ) ) {
			return new \WP_Error(
				'mkmf_source_missing',
				__( 'FileBird tables were not found in this database.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		$rows = wp_cache_get( 'mig_fb_rows', self::CACHE_GROUP );
		if ( ! is_array( $rows ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, name, parent, ord FROM %i WHERE type = 0 ORDER BY parent ASC, ord ASC, id ASC',
					$table_folders
				),
				ARRAY_A
			);
			wp_cache_set( 'mig_fb_rows', is_array( $rows ) ? $rows : array(), self::CACHE_GROUP, 15 );
		}

		$nodes = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$nodes[] = array(
					'source_id' => (int) $row['id'],
					'name'      => (string) $row['name'],
					'parent'    => (int) $row['parent'],
					'order'     => (int) $row['ord'],
				);
			}
		}

		$rel_rows = array();
		if ( self::table_exists( $table_rel ) ) {
			$raw_rel = wp_cache_get( 'mig_fb_rel', self::CACHE_GROUP );
			if ( ! is_array( $raw_rel ) ) {
				$raw_rel = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT folder_id, attachment_id FROM %i',
						$table_rel
					),
					ARRAY_A
				);
				wp_cache_set( 'mig_fb_rel', is_array( $raw_rel ) ? $raw_rel : array(), self::CACHE_GROUP, 15 );
			}
			if ( is_array( $raw_rel ) ) {
				foreach ( $raw_rel as $rel ) {
					$rel_rows[] = array(
						'source_folder_id' => (int) $rel['folder_id'],
						'attachment_id'    => (int) $rel['attachment_id'],
					);
				}
			}
		}

		return self::import_nodes_and_relations( 'filebird', $nodes, $rel_rows );
	}

	/**
	 * Migrates Real Media Library folders and relationships.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function migrate_rml() {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'realmedialibrary';
		$table_rel     = $wpdb->prefix . 'realmedialibrary_posts';

		if ( ! self::table_exists( $table_folders ) ) {
			return new \WP_Error(
				'mkmf_source_missing',
				__( 'Real Media Library tables were not found in this database.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		$rows = wp_cache_get( 'mig_rml_rows', self::CACHE_GROUP );
		if ( ! is_array( $rows ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, name, parent, ord FROM %i ORDER BY parent ASC, ord ASC, id ASC',
					$table_folders
				),
				ARRAY_A
			);
			wp_cache_set( 'mig_rml_rows', is_array( $rows ) ? $rows : array(), self::CACHE_GROUP, 15 );
		}

		$nodes = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$parent  = (int) $row['parent'];
				$nodes[] = array(
					'source_id' => (int) $row['id'],
					'name'      => (string) $row['name'],
					'parent'    => $parent > 0 ? $parent : 0,
					'order'     => (int) $row['ord'],
				);
			}
		}

		$rel_rows = array();
		if ( self::table_exists( $table_rel ) ) {
			$raw_rel = wp_cache_get( 'mig_rml_rel', self::CACHE_GROUP );
			if ( ! is_array( $raw_rel ) ) {
				$raw_rel = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT fid, attachment FROM %i',
						$table_rel
					),
					ARRAY_A
				);
				wp_cache_set( 'mig_rml_rel', is_array( $raw_rel ) ? $raw_rel : array(), self::CACHE_GROUP, 15 );
			}
			if ( is_array( $raw_rel ) ) {
				foreach ( $raw_rel as $rel ) {
					$rel_rows[] = array(
						'source_folder_id' => (int) $rel['fid'],
						'attachment_id'    => (int) $rel['attachment'],
					);
				}
			}
		}

		return self::import_nodes_and_relations( 'real_media_library', $nodes, $rel_rows );
	}

	/**
	 * Migrates CatFolders folders and attachment relationships.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function migrate_catfolders() {
		global $wpdb;
		$table_folders = $wpdb->prefix . 'catfolders';
		$table_rel     = $wpdb->prefix . 'catfolders_posts';

		if ( ! self::table_exists( $table_folders ) ) {
			return new \WP_Error(
				'mkmf_source_missing',
				__( 'CatFolders tables were not found in this database.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		$rows = wp_cache_get( 'mig_catf_rows', self::CACHE_GROUP );
		if ( ! is_array( $rows ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, title, parent, ord FROM %i WHERE type = %s ORDER BY parent ASC, ord ASC, id ASC',
					$table_folders,
					'attachment'
				),
				ARRAY_A
			);
			wp_cache_set( 'mig_catf_rows', is_array( $rows ) ? $rows : array(), self::CACHE_GROUP, 15 );
		}

		$nodes = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$nodes[] = array(
					'source_id' => (int) $row['id'],
					'name'      => (string) $row['title'],
					'parent'    => (int) $row['parent'],
					'order'     => (int) $row['ord'],
				);
			}
		}

		$rel_rows = array();
		if ( self::table_exists( $table_rel ) ) {
			$raw_rel = wp_cache_get( 'mig_catf_rel', self::CACHE_GROUP );
			if ( ! is_array( $raw_rel ) ) {
				$raw_rel = $wpdb->get_results(
					$wpdb->prepare(
						'SELECT folder_id, post_id FROM %i',
						$table_rel
					),
					ARRAY_A
				);
				wp_cache_set( 'mig_catf_rel', is_array( $raw_rel ) ? $raw_rel : array(), self::CACHE_GROUP, 15 );
			}
			if ( is_array( $raw_rel ) ) {
				foreach ( $raw_rel as $rel ) {
					$rel_rows[] = array(
						'source_folder_id' => (int) $rel['folder_id'],
						'attachment_id'    => (int) $rel['post_id'],
					);
				}
			}
		}

		return self::import_nodes_and_relations( 'catfolders', $nodes, $rel_rows );
	}

	/**
	 * Migrates any taxonomy-based media folder plugin (Premio Folders, HappyFiles, Wicked Folders).
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function migrate_taxonomy_source( string $source_key, string $taxonomy, string $order_meta_key ) {
		global $wpdb;

		$rows_key = 'mig_tax_rows_' . md5( $taxonomy );
		$rows     = wp_cache_get( $rows_key, self::CACHE_GROUP );
		if ( ! is_array( $rows ) ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT t.term_id, t.name, tt.parent, tt.term_taxonomy_id
					FROM {$wpdb->terms} t
					INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
					WHERE tt.taxonomy = %s
					ORDER BY tt.parent ASC, t.term_id ASC",
					$taxonomy
				),
				ARRAY_A
			);
			wp_cache_set( $rows_key, is_array( $rows ) ? $rows : array(), self::CACHE_GROUP, 15 );
		}

		if ( empty( $rows ) ) {
			return new \WP_Error(
				'mkmf_source_missing',
				__( 'No folders were found for the selected plugin.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		$orders = array();
		if ( '' !== $order_meta_key ) {
			$meta_key  = 'mig_tax_meta_' . md5( $taxonomy . ':' . $order_meta_key );
			$meta_rows = wp_cache_get( $meta_key, self::CACHE_GROUP );
			if ( ! is_array( $meta_rows ) ) {
				$meta_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT tm.term_id, tm.meta_value
						FROM {$wpdb->termmeta} tm
						INNER JOIN {$wpdb->term_taxonomy} tt ON tm.term_id = tt.term_id
						WHERE tt.taxonomy = %s AND tm.meta_key = %s",
						$taxonomy,
						$order_meta_key
					),
					ARRAY_A
				);
				wp_cache_set( $meta_key, is_array( $meta_rows ) ? $meta_rows : array(), self::CACHE_GROUP, 15 );
			}
			if ( is_array( $meta_rows ) ) {
				foreach ( $meta_rows as $mr ) {
					$orders[ (int) $mr['term_id'] ] = (int) $mr['meta_value'];
				}
			}
		}

		$tt_to_term = array();
		$nodes      = array();
		foreach ( $rows as $row ) {
			$term_id                                      = (int) $row['term_id'];
			$tt_to_term[ (int) $row['term_taxonomy_id'] ] = $term_id;
			$nodes[]                                      = array(
				'source_id' => $term_id,
				'name'      => (string) $row['name'],
				'parent'    => (int) $row['parent'],
				'order'     => $orders[ $term_id ] ?? 0,
			);
		}

		$rel_key   = 'mig_tax_rel_' . md5( $taxonomy );
		$rel_query = wp_cache_get( $rel_key, self::CACHE_GROUP );
		if ( ! is_array( $rel_query ) ) {
			$rel_query = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT tr.object_id, tr.term_taxonomy_id
					FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					WHERE tt.taxonomy = %s",
					$taxonomy
				),
				ARRAY_A
			);
			wp_cache_set( $rel_key, is_array( $rel_query ) ? $rel_query : array(), self::CACHE_GROUP, 15 );
		}

		$rel_rows = array();
		if ( is_array( $rel_query ) ) {
			foreach ( $rel_query as $rel ) {
				$tt_id = (int) $rel['term_taxonomy_id'];
				if ( isset( $tt_to_term[ $tt_id ] ) ) {
					$rel_rows[] = array(
						'source_folder_id' => $tt_to_term[ $tt_id ],
						'attachment_id'    => (int) $rel['object_id'],
					);
				}
			}
		}

		return self::import_nodes_and_relations( $source_key, $nodes, $rel_rows );
	}

	/**
	 * Topologically imports folder nodes and assigns attachments idempotently.
	 *
	 * @param string                           $source_key Source identifier.
	 * @param array<int, array<string, mixed>> $nodes      Flat list of source folder rows.
	 * @param array<int, array<string, int>>   $relations  Attachment-to-folder pairs.
	 * @return array<string, mixed>
	 */
	private static function import_nodes_and_relations( string $source_key, array $nodes, array $relations ): array {
		$all_maps   = get_option( self::MAP_OPTION, array() );
		$all_maps   = is_array( $all_maps ) ? $all_maps : array();
		$source_map = isset( $all_maps[ $source_key ] ) && is_array( $all_maps[ $source_key ] )
			? $all_maps[ $source_key ]
			: array();

		$remaining = array();
		foreach ( $nodes as $node ) {
			$remaining[ (int) $node['source_id'] ] = $node;
		}

		$id_map          = array();
		$folders_created = 0;
		$folders_reused  = 0;
		$max_passes      = count( $remaining ) + 2;
		$pass            = 0;

		while ( ! empty( $remaining ) && $pass < $max_passes ) {
			++$pass;
			$progressed = false;

			foreach ( $remaining as $src_id => $node ) {
				$src_parent = (int) $node['parent'];
				if ( $src_parent > 0 && isset( $remaining[ $src_parent ] ) ) {
					continue;
				}

				$target_parent = 0;
				if ( $src_parent > 0 && isset( $id_map[ $src_parent ] ) ) {
					$target_parent = $id_map[ $src_parent ];
				}

				$mapped_id = 0;
				if ( isset( $source_map[ (string) $src_id ] ) ) {
					$candidate = absint( $source_map[ (string) $src_id ] );
					if ( $candidate > 0 && get_term( $candidate, MKMF_TAXONOMY ) instanceof \WP_Term ) {
						$mapped_id = $candidate;
					}
				}

				if ( 0 === $mapped_id ) {
					$mapped_id = FolderRepository::find_sibling_by_name( (string) $node['name'], $target_parent );
				}

				if ( $mapped_id > 0 ) {
					$id_map[ $src_id ]              = $mapped_id;
					$source_map[ (string) $src_id ] = $mapped_id;
					++$folders_reused;
				} else {
					$created = FolderRepository::create_folder(
						(string) $node['name'],
						$target_parent,
						'',
						(int) $node['order']
					);
					if ( ! is_wp_error( $created ) ) {
						$new_id                         = (int) $created['id'];
						$id_map[ $src_id ]              = $new_id;
						$source_map[ (string) $src_id ] = $new_id;
						++$folders_created;
					}
				}

				unset( $remaining[ $src_id ] );
				$progressed = true;
			}

			if ( ! $progressed ) {
				// Break orphan cycles by attaching remaining nodes at root.
				foreach ( $remaining as $src_id => $node ) {
					$remaining[ $src_id ]['parent'] = 0;
				}
			}
		}

		$all_maps[ $source_key ] = $source_map;
		update_option( self::MAP_OPTION, $all_maps, false );

		// Group attachments by target folder ID.
		$by_folder = array();
		foreach ( $relations as $rel ) {
			$src_folder_id = (int) $rel['source_folder_id'];
			$att_id        = (int) $rel['attachment_id'];
			if ( ! isset( $id_map[ $src_folder_id ] ) || $att_id <= 0 ) {
				continue;
			}
			$target_folder_id                 = $id_map[ $src_folder_id ];
			$by_folder[ $target_folder_id ][] = $att_id;
		}

		$assigned = 0;
		foreach ( $by_folder as $target_folder_id => $att_ids ) {
			$assigned += FolderRepository::assign_attachments( (int) $target_folder_id, array_unique( $att_ids ) );
		}

		FolderRepository::flush_cache();

		return array(
			'source'          => $source_key,
			'folders_created' => $folders_created,
			'folders_reused'  => $folders_reused,
			'assigned'        => $assigned,
			'tree'            => FolderRepository::get_tree( true ),
		);
	}
}
