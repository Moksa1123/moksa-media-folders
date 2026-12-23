<?php
/**
 * Lossless, idempotent migration engine for third-party media folder plugins.
 *
 * Reads source folders only through each source plugin's own PHP API or WordPress core
 * taxonomy functions. Source data is never written to or deleted.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Importer;

use MoksaMediaFolders\Repository\FolderRepository;

defined( 'ABSPATH' ) || exit;

final class MigrationManager {

	public const MAP_OPTION = 'mkmf_migration_map';

	/**
	 * Source plugin versions this importer has been tested against.
	 */
	public const TESTED_FILEBIRD   = '6.6.0';
	public const TESTED_RML        = '4.23.16';
	public const TESTED_CATFOLDERS = '2.5.8';

	/**
	 * Taxonomy-based sources: key => [ label, taxonomy, order term meta key ].
	 *
	 * @var array<string, array{0: string, 1: string, 2: string}>
	 */
	private const TAXONOMY_SOURCES = array(
		'premio_folders' => array( 'Premio Folders / Folders Pro', 'media_folder', 'wcp_custom_order' ),
		'happyfiles'     => array( 'HappyFiles', 'happyfiles_category', 'happyfiles_folder_position' ),
		'wicked_folders' => array( 'Wicked Folders', 'wf_attachment_folders', 'wf_order' ),
	);

	/**
	 * Lists every supported source with its availability and counts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function detect_sources(): array {
		$sources = array( self::describe_api_source( 'filebird' ) );
		foreach ( array( 'premio_folders', 'happyfiles' ) as $key ) {
			$sources[] = self::describe_taxonomy_source( $key );
		}
		$sources[] = self::describe_api_source( 'real_media_library' );
		$sources[] = self::describe_taxonomy_source( 'wicked_folders' );
		$sources[] = self::describe_api_source( 'catfolders' );
		return $sources;
	}

	/**
	 * Runs an idempotent migration from the requested source key.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function migrate( string $source ) {
		if ( isset( self::TAXONOMY_SOURCES[ $source ] ) ) {
			$read = self::read_taxonomy_source( $source );
		} elseif ( in_array( $source, array( 'filebird', 'real_media_library', 'catfolders' ), true ) ) {
			$read = self::read_api_source( $source );
		} else {
			return new \WP_Error(
				'mkmf_unknown_source',
				__( 'Unsupported migration source.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		if ( is_wp_error( $read ) ) {
			return $read;
		}
		if ( empty( $read['nodes'] ) ) {
			return new \WP_Error(
				'mkmf_source_missing',
				__( 'No folders were found for the selected plugin.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		return self::import_nodes_and_relations( $source, $read['nodes'], $read['relations'] );
	}

	/**
	 * Describes a source plugin that keeps folders in its own storage.
	 *
	 * @return array<string, mixed>
	 */
	private static function describe_api_source( string $key ): array {
		$meta = self::api_source_meta( $key );
		$info = array(
			'key'               => $key,
			'label'             => $meta['label'],
			'detected'          => false,
			'available'         => false,
			'folders'           => 0,
			'assignments'       => 0,
			'tested_version'    => $meta['tested'],
			'installed_version' => $meta['installed'],
			'verified'          => '' !== $meta['installed'] && $meta['installed'] === $meta['tested'],
			'message'           => '',
		);

		if ( ! $meta['active'] ) {
			$info['message'] = sprintf(
				/* translators: %s: name of the other media folder plugin */
				__( 'Activate %s first, then come back to import its folders.', 'moksa-media-folders' ),
				$meta['label']
			);
			return $info;
		}

		$read = self::read_api_source( $key );
		if ( is_wp_error( $read ) ) {
			$info['message'] = $read->get_error_message();
			return $info;
		}

		$info['available']   = true;
		$info['detected']    = ! empty( $read['nodes'] );
		$info['folders']     = count( $read['nodes'] );
		$info['assignments'] = count( $read['relations'] );
		if ( ! $info['verified'] ) {
			$info['message'] = sprintf(
				/* translators: 1: installed version, 2: tested version */
				__( 'Installed version %1$s has not been verified (tested with %2$s). The import will still be attempted.', 'moksa-media-folders' ),
				$meta['installed'],
				$meta['tested']
			);
		}
		return $info;
	}

	/**
	 * Static facts about an API-based source plugin.
	 *
	 * @return array{label: string, tested: string, installed: string, active: bool}
	 */
	private static function api_source_meta( string $key ): array {
		switch ( $key ) {
			case 'filebird':
				return array(
					'label'     => 'FileBird (Free / Pro)',
					'tested'    => self::TESTED_FILEBIRD,
					'installed' => defined( 'NJFB_VERSION' ) ? (string) constant( 'NJFB_VERSION' ) : '',
					'active'    => class_exists( '\FileBird\Model\Folder' ),
				);
			case 'real_media_library':
				return array(
					'label'     => 'Real Media Library',
					'tested'    => self::TESTED_RML,
					'installed' => defined( 'RML_VERSION' ) ? (string) constant( 'RML_VERSION' ) : '',
					'active'    => function_exists( 'wp_rml_objects' ),
				);
			default:
				return array(
					'label'     => 'CatFolders',
					'tested'    => self::TESTED_CATFOLDERS,
					'installed' => defined( 'CATF_VERSION' ) ? (string) constant( 'CATF_VERSION' ) : '',
					'active'    => class_exists( '\CatFolders\Models\FolderModel' ),
				);
		}
	}

	/**
	 * Reads folders and attachment relations through the source plugin's own API.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, relations: array<int, array<string, int>>}|\WP_Error
	 */
	private static function read_api_source( string $key ) {
		$meta = self::api_source_meta( $key );
		if ( ! $meta['active'] ) {
			return new \WP_Error(
				'mkmf_source_inactive',
				sprintf(
					/* translators: %s: name of the other media folder plugin */
					__( 'Activate %s first, then come back to import its folders.', 'moksa-media-folders' ),
					$meta['label']
				),
				array( 'status' => 409 )
			);
		}

		try {
			switch ( $key ) {
				case 'filebird':
					$result = self::read_filebird();
					break;
				case 'real_media_library':
					$result = self::read_rml();
					break;
				default:
					$result = self::read_catfolders();
					break;
			}
		} catch ( \Throwable $e ) {
			$result = null;
		}

		if ( ! is_array( $result ) ) {
			return new \WP_Error(
				'mkmf_source_unsupported',
				sprintf(
					/* translators: %s: name of the other media folder plugin */
					__( 'The installed version of %s could not be read. Please use the JSON import instead.', 'moksa-media-folders' ),
					$meta['label']
				),
				array( 'status' => 422 )
			);
		}

		return $result;
	}

	/**
	 * Reads FileBird media folders.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, relations: array<int, array<string, int>>}|null
	 */
	private static function read_filebird(): ?array {
		$folder_class  = '\FileBird\Model\Folder';
		$helpers_class = '\FileBird\Classes\Helpers';
		if ( ! method_exists( $folder_class, 'allFolders' ) || ! method_exists( $helpers_class, 'getAttachmentIdsByFolderId' ) ) {
			return null;
		}

		$rows = call_user_func( array( $folder_class, 'allFolders' ), 'id,name,parent,type,ord' );
		if ( ! is_array( $rows ) ) {
			return null;
		}

		$nodes     = array();
		$relations = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->id, $row->name ) ) {
				continue;
			}
			if ( isset( $row->type ) && 0 !== (int) $row->type ) {
				continue;
			}
			$id        = (int) $row->id;
			$nodes[]   = array(
				'source_id' => $id,
				'name'      => (string) $row->name,
				'parent'    => isset( $row->parent ) ? max( 0, (int) $row->parent ) : 0,
				'order'     => isset( $row->ord ) ? (int) $row->ord : 0,
			);
			$ids       = call_user_func( array( $helpers_class, 'getAttachmentIdsByFolderId' ), $id );
			$relations = array_merge( $relations, self::pair_relations( $id, $ids ) );
		}

		return array(
			'nodes'     => $nodes,
			'relations' => $relations,
		);
	}

	/**
	 * Reads Real Media Library folders through its public API.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, relations: array<int, array<string, int>>}|null
	 */
	private static function read_rml(): ?array {
		if ( ! function_exists( 'wp_rml_objects' ) || ! function_exists( 'wp_rml_get_attachments' ) ) {
			return null;
		}

		$objects = call_user_func( 'wp_rml_objects' );
		if ( ! is_array( $objects ) ) {
			return null;
		}

		$folder_type = defined( 'RML_TYPE_FOLDER' ) ? (int) constant( 'RML_TYPE_FOLDER' ) : 0;
		$nodes       = array();
		$relations   = array();
		foreach ( $objects as $folder ) {
			if ( ! is_object( $folder ) || ! method_exists( $folder, 'getId' ) || ! method_exists( $folder, 'getName' ) ) {
				continue;
			}
			if ( method_exists( $folder, 'getType' ) && $folder_type !== (int) $folder->getType() ) {
				continue;
			}
			$id = (int) $folder->getId();
			if ( $id <= 0 ) {
				continue;
			}
			$parent    = method_exists( $folder, 'getParent' ) ? (int) $folder->getParent() : 0;
			$nodes[]   = array(
				'source_id' => $id,
				'name'      => (string) $folder->getName(),
				'parent'    => max( 0, $parent ),
				'order'     => method_exists( $folder, 'getOrder' ) ? (int) $folder->getOrder() : 0,
			);
			$ids       = call_user_func( 'wp_rml_get_attachments', $id );
			$relations = array_merge( $relations, self::pair_relations( $id, $ids ) );
		}

		return array(
			'nodes'     => $nodes,
			'relations' => $relations,
		);
	}

	/**
	 * Reads CatFolders media folders.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, relations: array<int, array<string, int>>}|null
	 */
	private static function read_catfolders(): ?array {
		$model = '\CatFolders\Models\FolderModel';
		if ( ! method_exists( $model, 'get_all' ) || ! method_exists( $model, 'getPostIdsFromFolder' ) ) {
			return null;
		}

		$all = call_user_func( array( $model, 'get_all' ), null, true );
		if ( ! is_array( $all ) || ! isset( $all['tree'] ) || ! is_array( $all['tree'] ) ) {
			return null;
		}

		$nodes     = array();
		$relations = array();
		foreach ( $all['tree'] as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->id, $row->title ) ) {
				continue;
			}
			if ( isset( $row->type ) && 'attachment' !== (string) $row->type ) {
				continue;
			}
			$id      = (int) $row->id;
			$nodes[] = array(
				'source_id' => $id,
				'name'      => (string) $row->title,
				'parent'    => isset( $row->parent ) ? max( 0, (int) $row->parent ) : 0,
				'order'     => isset( $row->ord ) ? (int) $row->ord : 0,
			);

			$rows = call_user_func( array( $model, 'getPostIdsFromFolder' ), array( $id ) );
			$ids  = array();
			if ( is_array( $rows ) ) {
				foreach ( $rows as $rel ) {
					if ( is_array( $rel ) && isset( $rel['post_id'] ) ) {
						$ids[] = $rel['post_id'];
					} elseif ( is_object( $rel ) && isset( $rel->post_id ) ) {
						$ids[] = $rel->post_id;
					}
				}
			}
			$relations = array_merge( $relations, self::pair_relations( $id, $ids ) );
		}

		return array(
			'nodes'     => $nodes,
			'relations' => $relations,
		);
	}

	/**
	 * Turns a list of attachment IDs into relation pairs for one source folder.
	 *
	 * @param int   $source_folder_id Source folder ID.
	 * @param mixed $ids              Attachment IDs returned by the source plugin.
	 * @return array<int, array<string, int>>
	 */
	private static function pair_relations( int $source_folder_id, $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		$pairs = array();
		foreach ( $ids as $att_id ) {
			if ( ! is_numeric( $att_id ) || (int) $att_id <= 0 ) {
				continue;
			}
			$pairs[] = array(
				'source_folder_id' => $source_folder_id,
				'attachment_id'    => (int) $att_id,
			);
		}
		return $pairs;
	}

	/**
	 * Describes a taxonomy-based source plugin.
	 *
	 * @return array<string, mixed>
	 */
	private static function describe_taxonomy_source( string $key ): array {
		$read = self::read_taxonomy_source( $key );
		$ok   = ! is_wp_error( $read );
		return array(
			'key'               => $key,
			'label'             => self::TAXONOMY_SOURCES[ $key ][0],
			'detected'          => $ok && ! empty( $read['nodes'] ),
			'available'         => $ok,
			'folders'           => $ok ? count( $read['nodes'] ) : 0,
			'assignments'       => $ok ? count( $read['relations'] ) : 0,
			'tested_version'    => '',
			'installed_version' => '',
			'verified'          => true,
			'message'           => '',
		);
	}

	/**
	 * Reads a taxonomy-based source through core term functions.
	 *
	 * The source taxonomy stays in the database after its plugin is deactivated; when it is
	 * not registered it is registered privately for the duration of the read.
	 *
	 * @return array{nodes: array<int, array<string, mixed>>, relations: array<int, array<string, int>>}|\WP_Error
	 */
	private static function read_taxonomy_source( string $key ) {
		list( , $taxonomy, $order_meta_key ) = self::TAXONOMY_SOURCES[ $key ];

		$registered_here = false;
		if ( ! taxonomy_exists( $taxonomy ) ) {
			register_taxonomy(
				$taxonomy,
				'attachment',
				array(
					'public'            => false,
					'show_ui'           => false,
					'show_in_rest'      => false,
					'show_in_nav_menus' => false,
					'show_tagcloud'     => false,
					'show_admin_column' => false,
					'query_var'         => false,
					'rewrite'           => false,
					'hierarchical'      => true,
				)
			);
			$registered_here = true;
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);

		$nodes     = array();
		$relations = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! ( $term instanceof \WP_Term ) ) {
					continue;
				}
				$term_id   = (int) $term->term_id;
				$nodes[]   = array(
					'source_id' => $term_id,
					'name'      => (string) $term->name,
					'parent'    => (int) $term->parent,
					'order'     => (int) get_term_meta( $term_id, $order_meta_key, true ),
				);
				$ids       = get_objects_in_term( $term_id, $taxonomy );
				$relations = array_merge( $relations, self::pair_relations( $term_id, is_array( $ids ) ? $ids : array() ) );
			}
		}

		if ( $registered_here ) {
			unregister_taxonomy( $taxonomy );
		}

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		return array(
			'nodes'     => $nodes,
			'relations' => $relations,
		);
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
				// Nodes whose parent never resolves (cycles or missing parents) are placed at the root.
				foreach ( $remaining as $src_id => $node ) {
					$remaining[ $src_id ]['parent'] = 0;
				}
			}
		}

		$all_maps[ $source_key ] = $source_map;
		update_option( self::MAP_OPTION, $all_maps, false );

		$by_folder = array();
		foreach ( $relations as $rel ) {
			$src_folder_id = (int) $rel['source_folder_id'];
			$att_id        = (int) $rel['attachment_id'];
			if ( ! isset( $id_map[ $src_folder_id ] ) || $att_id <= 0 ) {
				continue;
			}
			$by_folder[ $id_map[ $src_folder_id ] ][] = $att_id;
		}

		$assigned = 0;
		foreach ( $by_folder as $target_folder_id => $att_ids ) {
			foreach ( array_chunk( array_values( array_unique( $att_ids ) ), FolderRepository::MAX_ASSIGN_BATCH ) as $chunk ) {
				$assigned += FolderRepository::assign_attachments( (int) $target_folder_id, $chunk );
			}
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
