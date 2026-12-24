<?php
/**
 * Reads folders and file assignments from third-party media folder plugins.
 *
 * Only the PHP functions of each source plugin and WordPress core taxonomy functions are used.
 * Source data is never written to or deleted.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Importer;

defined( 'ABSPATH' ) || exit;

/**
 * Every read returns:
 *  - nodes:       source folder ID => name, parent, order, owner (0 = shared folder)
 *  - files:       source folder ID => attachment IDs
 *  - total:       number of folders according to a separate count in the source, null when there is none
 *  - unsupported: names of source folders of a type that has no counterpart here
 *
 * @phpstan-type Source array{nodes: array<int, array{name: string, parent: int, order: int, owner: int}>, files: array<int, int[]>, total: int|null, unsupported: string[]}
 */
final class SourceReader {

	/**
	 * Source plugin versions this importer has been tested against.
	 */
	public const TESTED_FILEBIRD   = '6.6.1';
	public const TESTED_RML        = '4.23.20';
	public const TESTED_CATFOLDERS = '2.5.9';

	private const API_SOURCES = array( 'filebird', 'real_media_library', 'catfolders' );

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
	 * Source keys in the order they are shown.
	 *
	 * @return string[]
	 */
	public static function keys(): array {
		return array( 'filebird', 'premio_folders', 'happyfiles', 'real_media_library', 'wicked_folders', 'catfolders' );
	}

	/**
	 * Static facts about a source plugin.
	 *
	 * @return array{label: string, tested: string, installed: string, active: bool}
	 */
	public static function describe( string $key ): array {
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
			case 'catfolders':
				return array(
					'label'     => 'CatFolders',
					'tested'    => self::TESTED_CATFOLDERS,
					'installed' => defined( 'CATF_VERSION' ) ? (string) constant( 'CATF_VERSION' ) : '',
					'active'    => class_exists( '\CatFolders\Models\FolderModel' ),
				);
			default:
				return array(
					'label'     => self::TAXONOMY_SOURCES[ $key ][0] ?? $key,
					'tested'    => '',
					'installed' => '',
					'active'    => taxonomy_exists( self::TAXONOMY_SOURCES[ $key ][1] ?? '' ),
				);
		}
	}

	/**
	 * Reads one source.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function read( string $key ) {
		if ( isset( self::TAXONOMY_SOURCES[ $key ] ) ) {
			return self::read_taxonomy( $key );
		}
		if ( ! in_array( $key, self::API_SOURCES, true ) ) {
			return new \WP_Error(
				'mkmf_unknown_source',
				__( 'Unsupported import source.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		$about = self::describe( $key );
		if ( ! $about['active'] ) {
			return new \WP_Error(
				'mkmf_source_inactive',
				sprintf(
					/* translators: %s: name of the other media folder plugin */
					__( 'Activate %s first, then come back to import its folders.', 'moksa-media-folders' ),
					$about['label']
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
					$about['label']
				),
				array( 'status' => 422 )
			);
		}
		return $result;
	}

	/**
	 * Reads FileBird media folders of every owner.
	 *
	 * FileBird's own folder list only returns the folders of one owner. The complete list comes from its
	 * export; the names there are escaped for spreadsheets, so each name is read from the folder itself.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function read_filebird(): ?array {
		$folder_class  = '\FileBird\Model\Folder';
		$helpers_class = '\FileBird\Classes\Helpers';
		foreach ( array( 'exportAll', 'findById', 'countFolder' ) as $method ) {
			if ( ! method_exists( $folder_class, $method ) ) {
				return null;
			}
		}
		if ( ! method_exists( $helpers_class, 'getAttachmentIdsByFolderId' ) ) {
			return null;
		}

		$rows = call_user_func( array( $folder_class, 'exportAll' ) );
		if ( ! is_array( $rows ) ) {
			return null;
		}

		$nodes       = array();
		$files       = array();
		$unsupported = array();
		foreach ( $rows as $row ) {
			// The export also lists the folders FileBird keeps for posts and pages.
			if ( ! is_array( $row ) || ! isset( $row['id'] ) || 'attachment' !== ( $row['post_type'] ?? 'attachment' ) ) {
				continue;
			}
			$id     = (int) $row['id'];
			$folder = call_user_func( array( $folder_class, 'findById' ), $id, 'id,name,parent,type,created_by,ord' );
			if ( ! is_object( $folder ) || ! isset( $folder->name ) ) {
				continue;
			}
			if ( 0 !== (int) ( $folder->type ?? 0 ) ) {
				$unsupported[] = (string) $folder->name;
				continue;
			}
			$nodes[ $id ] = self::node( $folder->name, $folder->parent ?? 0, $folder->ord ?? 0, $folder->created_by ?? 0 );
			$files[ $id ] = self::clean_ids( call_user_func( array( $helpers_class, 'getAttachmentIdsByFolderId' ), $id ) );
		}

		return array(
			'nodes'       => $nodes,
			'files'       => $files,
			'total'       => (int) call_user_func( array( $folder_class, 'countFolder' ) ),
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Reads Real Media Library folders through its public API. Its owner field only records who created
	 * a folder; every folder is shared.
	 *
	 * @return array<string, mixed>|null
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
		$files       = array();
		$unsupported = array();
		foreach ( $objects as $folder ) {
			if ( ! is_object( $folder ) || ! method_exists( $folder, 'getId' ) || ! method_exists( $folder, 'getName' ) ) {
				continue;
			}
			$id = (int) $folder->getId();
			if ( $id <= 0 ) {
				continue;
			}
			if ( method_exists( $folder, 'getType' ) && $folder_type !== (int) $folder->getType() ) {
				$unsupported[] = (string) $folder->getName();
				continue;
			}
			$nodes[ $id ] = self::node(
				$folder->getName(),
				method_exists( $folder, 'getParent' ) ? $folder->getParent() : 0,
				method_exists( $folder, 'getOrder' ) ? $folder->getOrder() : 0,
				0
			);
			$files[ $id ] = self::clean_ids( call_user_func( 'wp_rml_get_attachments', $id ) );
		}

		return array(
			'nodes'       => $nodes,
			'files'       => $files,
			'total'       => null,
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Reads CatFolders media folders of every owner through its query builder, because its folder list
	 * and its folder count only cover one owner.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function read_catfolders(): ?array {
		$model = '\CatFolders\Models\FolderModel';
		if ( ! method_exists( $model, 'builder' ) || ! method_exists( $model, 'getPostIdsFromFolder' ) || ! defined( $model . '::TABLE' ) ) {
			return null;
		}

		$table = (string) constant( $model . '::TABLE' );
		$rows  = call_user_func( array( $model, 'builder' ) )->select( '*' )->from( $table )->get();
		$total = call_user_func( array( $model, 'builder' ) )->select( 'COUNT(id)' )->from( $table )->value();
		if ( ! is_array( $rows ) || ! is_numeric( $total ) ) {
			return null;
		}

		$nodes       = array();
		$files       = array();
		$unsupported = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->id, $row->title ) ) {
				continue;
			}
			if ( isset( $row->type ) && 'attachment' !== (string) $row->type ) {
				$unsupported[] = (string) $row->title;
				continue;
			}
			$id           = (int) $row->id;
			$nodes[ $id ] = self::node( $row->title, $row->parent ?? 0, $row->ord ?? 0, $row->created_by ?? 0 );
			$relations    = call_user_func( array( $model, 'getPostIdsFromFolder' ), array( $id ) );
			$files[ $id ] = self::clean_ids(
				array_map(
					static function ( $relation ) {
						return is_array( $relation ) ? ( $relation['post_id'] ?? 0 ) : ( $relation->post_id ?? 0 );
					},
					is_array( $relations ) ? $relations : array()
				)
			);
		}

		return array(
			'nodes'       => $nodes,
			'files'       => $files,
			'total'       => (int) $total,
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Reads a taxonomy-based source through core term functions.
	 *
	 * The source taxonomy stays in the database after its plugin is deactivated; when it is
	 * not registered it is registered privately for the duration of the read.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function read_taxonomy( string $key ) {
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

		$nodes = array();
		$files = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				if ( ! ( $term instanceof \WP_Term ) ) {
					continue;
				}
				$id           = (int) $term->term_id;
				$nodes[ $id ] = self::node( $term->name, $term->parent, get_term_meta( $id, $order_meta_key, true ), 0 );
				$files[ $id ] = self::clean_ids( get_objects_in_term( $id, $taxonomy ) );
			}
		}

		if ( $registered_here ) {
			unregister_taxonomy( $taxonomy );
		}

		if ( is_wp_error( $terms ) ) {
			return $terms;
		}

		return array(
			'nodes'       => $nodes,
			'files'       => $files,
			'total'       => null,
			'unsupported' => array(),
		);
	}

	/**
	 * @param mixed $name      Folder name.
	 * @param mixed $parent_id Source ID of the parent folder.
	 * @param mixed $order     Position among its siblings.
	 * @param mixed $owner     User ID, or 0 for a shared folder.
	 * @return array{name: string, parent: int, order: int, owner: int}
	 */
	private static function node( $name, $parent_id, $order, $owner ): array {
		return array(
			'name'   => (string) $name,
			'parent' => max( 0, (int) $parent_id ),
			'order'  => (int) $order,
			'owner'  => max( 0, (int) $owner ),
		);
	}

	/**
	 * @param mixed $ids Attachment IDs returned by the source plugin.
	 * @return int[]
	 */
	private static function clean_ids( $ids ): array {
		if ( ! is_array( $ids ) ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'absint', array_filter( $ids, 'is_numeric' ) ) ) ) );
	}
}
