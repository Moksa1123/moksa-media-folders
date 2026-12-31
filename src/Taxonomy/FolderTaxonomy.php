<?php
/**
 * Custom taxonomy registration and WordPress media query / list-table integration.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Taxonomy;

use MoksaMediaFolders\Repository\FolderRepository;
use MoksaMediaFolders\Support\OtherFolderFilters;
use MoksaMediaFolders\Support\Sha1Helper;

defined( 'ABSPATH' ) || exit;

final class FolderTaxonomy {

	/**
	 * Largest number of matching files that can be sorted by file name or file size.
	 */
	public const SORT_LIMIT = 5000;

	/**
	 * Query variable that marks the media library queries whose equal files are ordered by ID.
	 */
	private const ORDER_TIES = 'mkmf_order_ties';

	public static function init(): void {
		add_action( 'init', array( self::class, 'register' ), 5 );
		add_filter( 'ajax_query_attachments_args', array( self::class, 'filter_ajax_attachments_query' ) );
		add_action( 'add_attachment', array( self::class, 'on_add_attachment' ) );
		add_filter( 'wp_generate_attachment_metadata', array( self::class, 'on_attachment_metadata' ), 10, 2 );
		add_filter( 'wp_update_attachment_metadata', array( self::class, 'on_attachment_metadata' ), 10, 2 );
		add_action( 'delete_attachment', array( self::class, 'on_delete_attachment' ) );
		add_action( 'deleted_post', array( self::class, 'on_post_state_change' ), 10, 2 );
		add_action( 'trashed_post', array( self::class, 'on_post_id_change' ) );
		add_action( 'untrashed_post', array( self::class, 'on_post_id_change' ) );
		add_action( 'deleted_term_relationships', array( self::class, 'on_term_relations_changed' ), 10, 3 );

		// Single attachment details modal & edit-media folder selector.
		add_filter( 'attachment_fields_to_edit', array( self::class, 'add_attachment_folder_field' ), 10, 2 );
		add_filter( 'attachment_fields_to_save', array( self::class, 'save_attachment_folder_field' ), 10, 2 );

		// List mode (upload.php?mode=list) support.
		add_action( 'restrict_manage_posts', array( self::class, 'render_list_filter' ), 10, 2 );
		add_action( 'pre_get_posts', array( self::class, 'filter_list_query' ) );
		add_filter( 'posts_orderby', array( self::class, 'order_ties_by_id' ), 10, 2 );
		add_filter( 'manage_media_columns', array( self::class, 'add_media_column' ) );
		add_filter( 'manage_upload_sortable_columns', array( self::class, 'register_sortable_columns' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'render_media_column' ), 10, 2 );
		add_filter( 'bulk_actions-upload', array( self::class, 'register_bulk_actions' ) );
		add_filter( 'handle_bulk_actions-upload', array( self::class, 'handle_bulk_actions' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'render_bulk_notice' ) );
	}

	public static function register(): void {
		Sha1Helper::register();

		$labels = array(
			'name'              => __( 'Media Folders', 'moksa-media-folders' ),
			'singular_name'     => __( 'Media Folder', 'moksa-media-folders' ),
			'search_items'      => __( 'Search Folders', 'moksa-media-folders' ),
			'all_items'         => __( 'All Folders', 'moksa-media-folders' ),
			'parent_item'       => __( 'Parent Folder', 'moksa-media-folders' ),
			'parent_item_colon' => __( 'Parent Folder:', 'moksa-media-folders' ),
			'edit_item'         => __( 'Edit Folder', 'moksa-media-folders' ),
			'update_item'       => __( 'Update Folder', 'moksa-media-folders' ),
			'add_new_item'      => __( 'Add New Folder', 'moksa-media-folders' ),
			'new_item_name'     => __( 'New Folder Name', 'moksa-media-folders' ),
			'menu_name'         => __( 'Folders', 'moksa-media-folders' ),
		);

		register_taxonomy(
			MKMF_TAXONOMY,
			array( 'attachment' ),
			array(
				'labels'                => $labels,
				'hierarchical'          => true,
				'public'                => false,
				'show_ui'               => false,
				'show_admin_column'     => false,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				// Folders are served only by the plugin's own REST routes, which check folder
				// ownership; the core /wp/v2 terms and media endpoints would not.
				'show_in_rest'          => false,
				'query_var'             => false,
				'rewrite'               => false,
				'update_count_callback' => '_update_generic_term_count',
			)
		);
	}

	/**
	 * Filters wp.media Grid and modal attachment AJAX queries by folder.
	 *
	 * WordPress strips custom query keys before passing $query to this filter,
	 * so we inspect both $query and the sanitized request payload.
	 *
	 * @param array<string, mixed> $query Attachment query arguments.
	 * @return array<string, mixed>
	 */
	public static function filter_ajax_attachments_query( array $query ): array {
		$query[ self::ORDER_TIES ] = true;

		$raw_query = filter_input( INPUT_POST, 'query', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		if ( ! is_array( $raw_query ) ) {
			$raw_query = filter_input( INPUT_GET, 'query', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		}

		$raw_folder = null;
		if ( isset( $query['mkmf_folder'] ) ) {
			$raw_folder = $query['mkmf_folder'];
			unset( $query['mkmf_folder'] );
		} elseif ( is_array( $raw_query ) && isset( $raw_query['mkmf_folder'] ) ) {
			$raw_folder = sanitize_text_field( wp_unslash( (string) $raw_query['mkmf_folder'] ) );
		}

		$include_children = false;
		if ( isset( $query['mkmf_include_children'] ) ) {
			$include_children = self::parse_bool_flag( $query['mkmf_include_children'] );
			unset( $query['mkmf_include_children'] );
		} elseif ( is_array( $raw_query ) && isset( $raw_query['mkmf_include_children'] ) ) {
			$include_children = self::parse_bool_flag( sanitize_text_field( wp_unslash( (string) $raw_query['mkmf_include_children'] ) ) );
		}

		$raw_sort = '';
		if ( isset( $query['mkmf_sort'] ) ) {
			$raw_sort = sanitize_key( (string) $query['mkmf_sort'] );
			unset( $query['mkmf_sort'] );
		} elseif ( is_array( $raw_query ) && isset( $raw_query['mkmf_sort'] ) ) {
			$raw_sort = sanitize_key( wp_unslash( (string) $raw_query['mkmf_sort'] ) );
		}

		if ( FolderRepository::is_scoped_user() ) {
			$query['author'] = get_current_user_id();
		}

		if ( null !== $raw_folder && '' !== $raw_folder && 'all' !== (string) $raw_folder ) {
			$folder_str = (string) $raw_folder;
			if ( '-1' !== $folder_str && FolderRepository::is_scoped_user() ) {
				$folder_id = absint( $folder_str );
				if ( $folder_id > 0 && ! FolderRepository::can_access_folder( $folder_id ) ) {
					$query['post__in'] = array( 0 );
					return $query;
				}
			}
			$query = self::apply_folder_tax_query( $query, $folder_str, $include_children );
		}

		if ( '' !== $raw_sort ) {
			$query = self::apply_media_sort( $query, $raw_sort );
		}

		return $query;
	}

	/**
	 * Applies media sort parameters to a WP_Query args array.
	 *
	 * @param array<string, mixed> $query_args Query arguments.
	 * @param string               $sort_key   Allowed sort preset key.
	 * @return array<string, mixed>
	 */
	public static function apply_media_sort( array $query_args, string $sort_key ): array {
		switch ( $sort_key ) {
			case 'date_desc':
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'DESC';
				break;
			case 'date_asc':
				$query_args['orderby'] = 'date';
				$query_args['order']   = 'ASC';
				break;
			case 'title_asc':
				$query_args['orderby'] = 'title';
				$query_args['order']   = 'ASC';
				break;
			case 'title_desc':
				$query_args['orderby'] = 'title';
				$query_args['order']   = 'DESC';
				break;
			case 'filename_asc':
				$query_args = self::apply_php_sort( $query_args, 'filename', false );
				break;
			case 'filename_desc':
				$query_args = self::apply_php_sort( $query_args, 'filename', true );
				break;
			case 'size_desc':
				$query_args = self::apply_php_sort( $query_args, 'size', true );
				break;
			case 'size_asc':
				$query_args = self::apply_php_sort( $query_args, 'size', false );
				break;
		}

		return $query_args;
	}

	/**
	 * Sorts the matching attachments by file name or file size in PHP.
	 *
	 * The matching IDs are collected first (up to SORT_LIMIT); when there are more, the query
	 * falls back to newest-first date order, as explained next to the sort menu.
	 *
	 * @param array<string, mixed> $query_args Query arguments, already limited to the folder.
	 * @param string               $field      'filename' or 'size'.
	 * @param bool                 $descending Whether to sort descending.
	 * @return array<string, mixed>
	 */
	public static function apply_php_sort( array $query_args, string $field, bool $descending ): array {
		$probe = $query_args;
		unset( $probe['paged'], $probe['offset'], $probe['posts_per_archive_page'], $probe['nopaging'] );
		$probe['post_type']              = 'attachment';
		$probe['fields']                 = 'ids';
		$probe['posts_per_page']         = self::SORT_LIMIT + 1;
		$probe['no_found_rows']          = true;
		$probe['orderby']                = 'ID';
		$probe['order']                  = 'ASC';
		$probe['update_post_term_cache'] = false;
		if ( empty( $probe['post_status'] ) ) {
			$probe['post_status'] = array( 'inherit', 'private' );
		}

		$ids = array_map( 'intval', get_posts( $probe ) );
		if ( count( $ids ) > self::SORT_LIMIT ) {
			$query_args['orderby'] = 'date';
			$query_args['order']   = 'DESC';
			return $query_args;
		}

		// Values are read from the primed meta cache directly: other plugins may filter
		// get_post_metadata for every call, which is slow across thousands of files.
		update_meta_cache( 'post', $ids );
		$values = array();
		foreach ( $ids as $id ) {
			$meta = wp_cache_get( $id, 'post_meta' );
			$meta = is_array( $meta ) ? $meta : array();
			if ( 'size' === $field ) {
				$raw           = $meta[ FolderRepository::META_FILESIZE ][0] ?? '';
				$values[ $id ] = is_numeric( $raw ) ? (int) $raw : FolderRepository::get_attachment_filesize( $id );
			} else {
				$values[ $id ] = strtolower( wp_basename( (string) ( $meta['_wp_attached_file'][0] ?? '' ) ) );
			}
		}

		usort(
			$ids,
			static function ( int $a, int $b ) use ( $values, $field, $descending ): int {
				$cmp = 'size' === $field ? $values[ $a ] <=> $values[ $b ] : strnatcmp( (string) $values[ $a ], (string) $values[ $b ] );
				if ( 0 === $cmp ) {
					$cmp = $a <=> $b;
				}
				return $descending ? -$cmp : $cmp;
			}
		);

		$query_args['post__in'] = empty( $ids ) ? array( 0 ) : $ids;
		$query_args['orderby']  = 'post__in';
		unset( $query_args['order'] );
		return $query_args;
	}

	/**
	 * Normalizes truthy flag values from AJAX/query parameters.
	 *
	 * @param mixed $value Raw flag value.
	 */
	private static function parse_bool_flag( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		$str = strtolower( trim( (string) $value ) );
		return in_array( $str, array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Limits attachment query arguments to the requested folder.
	 *
	 * @param array<string, mixed> $query_args       Query arguments.
	 * @param string               $folder           '-1' for uncategorized, or positive term ID.
	 * @param bool                 $include_children Whether to include descendant folders.
	 * @return array<string, mixed>
	 */
	public static function apply_folder_tax_query( array $query_args, string $folder, bool $include_children = false ): array {
		$folder_id = '-1' === $folder ? -1 : absint( $folder );
		return FolderRepository::restrict_query_to_folder( $query_args, $folder_id, $include_children );
	}

	/**
	 * Automatically computes SHA-1, filesize, and assigns uploaded attachments to the active folder.
	 */
	public static function on_add_attachment( int $attachment_id ): void {
		Sha1Helper::compute_and_store( $attachment_id );
		FolderRepository::ensure_attachment_filesize( $attachment_id );

		$folder_id = 0;
		if ( current_user_can( 'upload_files' ) ) {
			$raw_param = filter_input( INPUT_POST, 'mkmf_folder', FILTER_DEFAULT );
			if ( ! is_string( $raw_param ) ) {
				$raw_param = filter_input( INPUT_GET, 'mkmf_folder', FILTER_DEFAULT );
			}
			if ( is_string( $raw_param ) ) {
				$raw = sanitize_text_field( wp_unslash( $raw_param ) );
				if ( ctype_digit( $raw ) ) {
					$folder_id = absint( $raw );
				}
			}
		}

		if ( $folder_id <= 0 ) {
			$default = absint( get_option( 'mkmf_default_upload_folder', 0 ) );
			if ( $default > 0 ) {
				$folder_id = $default;
			}
		}

		if ( $folder_id > 0 && FolderRepository::can_access_folder( $folder_id ) ) {
			$term = get_term( $folder_id, MKMF_TAXONOMY );
			if ( $term instanceof \WP_Term ) {
				wp_set_object_terms( $attachment_id, array( $folder_id ), MKMF_TAXONOMY, false );
			}
		}

		FolderRepository::flush_cache();
	}

	/**
	 * Keeps filesize post meta synchronized whenever WordPress generates or updates attachment metadata.
	 *
	 * @param array<string, mixed> $metadata      Attachment metadata.
	 * @param int                  $attachment_id Attachment post ID.
	 * @return array<string, mixed>
	 */
	public static function on_attachment_metadata( $metadata, int $attachment_id ) {
		if ( is_array( $metadata ) ) {
			FolderRepository::ensure_attachment_filesize( $attachment_id, $metadata );
		}
		return $metadata;
	}

	/**
	 * Adds a quick folder assignment dropdown to the Attachment Details modal and edit screen.
	 *
	 * @param array<string, mixed> $form_fields Existing attachment fields.
	 * @param \WP_Post             $post        Attachment post object.
	 * @return array<string, mixed>
	 */
	public static function add_attachment_folder_field( array $form_fields, \WP_Post $post ): array {
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return $form_fields;
		}

		$terms      = wp_get_object_terms( $post->ID, MKMF_TAXONOMY, array( 'fields' => 'ids' ) );
		$current_id = ( is_array( $terms ) && ! empty( $terms ) ) ? (int) $terms[0] : 0;
		$tree       = FolderRepository::get_tree();

		$options_html = '';
		if ( self::is_hidden_folder( $current_id ) ) {
			// The user cannot see the folder this file is in. Saying so, without its name, keeps
			// an unrelated edit from moving the file.
			$options_html = '<option value="keep" selected="selected">' . esc_html__( 'Keep the current folder', 'moksa-media-folders' ) . '</option>';
		}
		$options_html .= '<option value="0"' . selected( $current_id, 0, false ) . '>';
		$options_html .= esc_html__( 'Uncategorized', 'moksa-media-folders' );
		$options_html .= '</option>';
		$options_html .= self::build_select_options_html( $tree['folders'], (string) $current_id, 0 );

		$select_html = sprintf(
			'<select name="attachments[%1$d][mkmf_folder_id]" id="attachments-%1$d-mkmf_folder_id" class="mkmf-attachment-folder-select">%2$s</select>',
			(int) $post->ID,
			$options_html
		);

		// The key must differ from the taxonomy name: WordPress saves a field named after a
		// taxonomy as term names, which would create a folder called "12".
		$form_fields['mkmf_folder_id'] = array(
			'label' => __( 'Folder', 'moksa-media-folders' ),
			'input' => 'html',
			'html'  => $select_html,
		);

		return $form_fields;
	}

	/**
	 * Saves the folder selected in the Attachment Details panel.
	 *
	 * @param array<string, mixed> $post       Attachment post data array.
	 * @param array<string, mixed> $attachment Submitted attachment field values.
	 * @return array<string, mixed>
	 */
	public static function save_attachment_folder_field( array $post, array $attachment ): array {
		if ( ! isset( $post['ID'] ) || ! array_key_exists( 'mkmf_folder_id', $attachment ) ) {
			return $post;
		}

		$attachment_id = absint( $post['ID'] );
		if ( $attachment_id <= 0 || ! current_user_can( 'edit_post', $attachment_id ) ) {
			return $post;
		}

		if ( 'keep' === $attachment['mkmf_folder_id'] ) {
			return $post;
		}

		$folder_id = absint( $attachment['mkmf_folder_id'] );
		if ( 0 === $folder_id ) {
			$terms = wp_get_object_terms( $attachment_id, MKMF_TAXONOMY, array( 'fields' => 'ids' ) );
			if ( is_array( $terms ) && ! empty( $terms ) && self::is_hidden_folder( (int) $terms[0] ) ) {
				return $post;
			}
		}
		FolderRepository::assign_attachments( $folder_id, array( $attachment_id ), true );

		return $post;
	}

	/**
	 * Whether a folder exists but is not visible to the current user.
	 *
	 * @param int $folder_id Folder term ID, 0 for none.
	 */
	private static function is_hidden_folder( int $folder_id ): bool {
		return $folder_id > 0 && ! FolderRepository::can_access_folder( $folder_id );
	}

	/**
	 * Recursively builds indented `<option>` HTML for folder selectors.
	 *
	 * @param array<int, array<string, mixed>> $nodes   Tree nodes.
	 * @param string                           $current Selected value.
	 * @param int                              $depth   Current nesting depth.
	 */
	private static function build_select_options_html( array $nodes, string $current, int $depth ): string {
		$prefix = str_repeat( '— ', $depth );
		$html   = '';
		foreach ( $nodes as $node ) {
			$id    = (string) $node['id'];
			$label = $prefix . $node['name'];
			$html .= sprintf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $id ),
				selected( $current, $id, false ),
				esc_html( $label )
			);
			if ( ! empty( $node['children'] ) ) {
				$html .= self::build_select_options_html( $node['children'], $current, $depth + 1 );
			}
		}
		return $html;
	}

	public static function on_delete_attachment( int $attachment_id ): void {
		$terms = wp_get_object_terms( $attachment_id, MKMF_TAXONOMY, array( 'fields' => 'tt_ids' ) );
		if ( is_array( $terms ) && ! empty( $terms ) ) {
			wp_delete_object_term_relationships( $attachment_id, MKMF_TAXONOMY );
			wp_update_term_count_now( array_map( 'intval', $terms ), MKMF_TAXONOMY );
		}
		FolderRepository::flush_cache();
	}

	/**
	 * Flushes folder cache when an attachment post is removed.
	 *
	 * @param int           $post_id Deleted post ID.
	 * @param \WP_Post|null $post    Deleted post object.
	 */
	public static function on_post_state_change( int $post_id, $post = null ): void {
		unset( $post_id );
		if ( $post instanceof \WP_Post && 'attachment' === $post->post_type ) {
			FolderRepository::flush_cache();
		}
	}

	public static function on_post_id_change( int $post_id ): void {
		if ( 'attachment' === get_post_type( $post_id ) ) {
			FolderRepository::flush_cache();
		}
	}

	/**
	 * Flushes folder cache when folder term relationships are removed.
	 *
	 * @param int        $object_id Object ID.
	 * @param array<int> $tt_ids    Term taxonomy IDs.
	 * @param string     $taxonomy  Taxonomy slug.
	 */
	public static function on_term_relations_changed( int $object_id, array $tt_ids, string $taxonomy ): void {
		unset( $object_id, $tt_ids );
		if ( MKMF_TAXONOMY === $taxonomy ) {
			FolderRepository::flush_cache();
		}
	}

	/**
	 * Outputs folder dropdown filter on upload.php?mode=list.
	 */
	public static function render_list_filter( string $post_type, string $which ): void {
		if ( 'attachment' !== $post_type || 'bar' !== $which ) {
			return;
		}

		$current = self::list_folder();
		if ( '' === $current ) {
			$current = 'all';
		}

		$tree = FolderRepository::get_tree();
		?>
		<label for="mkmf-list-filter" class="screen-reader-text">
			<?php esc_html_e( 'Filter by folder', 'moksa-media-folders' ); ?>
		</label>
		<select name="mkmf_folder" id="mkmf-list-filter" class="postform">
			<option value="all" <?php selected( $current, 'all' ); ?>>
				<?php
				printf(
					/* translators: %d: total media count */
					esc_html__( 'All Folders (%d)', 'moksa-media-folders' ),
					(int) $tree['counts']['all']
				);
				?>
			</option>
			<option value="-1" <?php selected( $current, '-1' ); ?>>
				<?php
				printf(
					/* translators: %d: uncategorized media count */
					esc_html__( 'Uncategorized (%d)', 'moksa-media-folders' ),
					(int) $tree['counts']['uncategorized']
				);
				?>
			</option>
			<?php self::render_select_options( $tree['folders'], $current, 0 ); ?>
		</select>
		<?php
	}

	/**
	 * Recursively renders indented folder options.
	 *
	 * @param array<int, array<string, mixed>> $nodes   Tree nodes.
	 * @param string                           $current Selected value.
	 * @param int                              $depth   Current nesting depth.
	 */
	private static function render_select_options( array $nodes, string $current, int $depth ): void {
		$prefix = str_repeat( '— ', $depth );
		foreach ( $nodes as $node ) {
			$id    = (string) $node['id'];
			$label = $prefix . $node['name'] . ' (' . (int) ( $node['count_total'] ?? $node['count'] ) . ')';
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( $id ),
				selected( $current, $id, false ),
				esc_html( $label )
			);
			if ( ! empty( $node['children'] ) ) {
				self::render_select_options( $node['children'], $current, $depth + 1 );
			}
		}
	}

	/**
	 * Folder the list view shows: 'all', '-1', a folder ID, or '' when the address does not name one or
	 * a folder of another plugin was chosen after it.
	 */
	public static function list_folder(): string {
		$raw_folder = filter_input( INPUT_GET, 'mkmf_folder', FILTER_DEFAULT );
		if ( ! is_string( $raw_folder ) || OtherFolderFilters::is_requested() ) {
			return '';
		}
		return sanitize_text_field( wp_unslash( $raw_folder ) );
	}

	/**
	 * Filters the main query on upload.php?mode=list.
	 */
	public static function filter_list_query( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}
		if ( 'attachment' !== $query->get( 'post_type' ) ) {
			return;
		}

		$query->set( self::ORDER_TIES, true );

		if ( FolderRepository::is_scoped_user() ) {
			$query->set( 'author', get_current_user_id() );
		}

		$folder = self::list_folder();
		if ( '' !== $folder ) {
			OtherFolderFilters::leave_out_of( $query );
		}

		if ( '' !== $folder && 'all' !== $folder ) {
			if ( '-1' !== $folder && FolderRepository::is_scoped_user() ) {
				$folder_id = absint( $folder );
				if ( $folder_id > 0 && ! FolderRepository::can_access_folder( $folder_id ) ) {
					$query->set( 'post__in', array( 0 ) );
					return;
				}
			}

			$raw_inc          = filter_input( INPUT_GET, 'mkmf_include_children', FILTER_DEFAULT );
			$include_children = is_string( $raw_inc ) && self::parse_bool_flag( sanitize_text_field( wp_unslash( $raw_inc ) ) );

			$args = self::apply_folder_tax_query( $query->query_vars, $folder, $include_children );
			if ( ! empty( $args['post__in'] ) ) {
				$query->set( 'post__in', $args['post__in'] );
			}
		}

		if ( 'mkmf_filesize' === $query->get( 'orderby' ) ) {
			$descending = 'DESC' === strtoupper( (string) $query->get( 'order' ) );
			$sorted     = self::apply_php_sort( $query->query_vars, 'size', $descending );
			foreach ( array( 'post__in', 'orderby', 'order' ) as $key ) {
				if ( array_key_exists( $key, $sorted ) ) {
					$query->set( $key, $sorted[ $key ] );
				}
			}
		}
	}

	/**
	 * Orders files that are otherwise equal by ID in the media library.
	 *
	 * Files uploaded within the same second have the same date. The database may return those in a different
	 * order for every page, which shows one file twice and leaves another one out.
	 *
	 * @param string    $orderby ORDER BY clause without the keyword.
	 * @param \WP_Query $query   Query the clause belongs to.
	 * @return string
	 */
	public static function order_ties_by_id( $orderby, $query ) {
		if ( ! is_string( $orderby ) || '' === trim( $orderby ) || ! ( $query instanceof \WP_Query ) || true !== $query->get( self::ORDER_TIES ) ) {
			return $orderby;
		}
		global $wpdb;
		$id = $wpdb->posts . '.ID';
		if ( str_contains( $orderby, $id ) ) {
			return $orderby;
		}
		// The direction of the last column, so that the database can still use its index on the date.
		return $orderby . ', ' . $id . ( 1 === preg_match( '/\sASC\s*$/i', $orderby ) ? ' ASC' : ' DESC' );
	}

	/**
	 * Adds the Folder and File Size columns to the Media list table.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_media_column( array $columns ): array {
		$new_columns = array();
		foreach ( $columns as $key => $label ) {
			$new_columns[ $key ] = $label;
			if ( 'title' === $key ) {
				$new_columns['mkmf_folder']   = __( 'Folder', 'moksa-media-folders' );
				$new_columns['mkmf_filesize'] = __( 'File Size', 'moksa-media-folders' );
			}
		}
		if ( ! isset( $new_columns['mkmf_folder'] ) ) {
			$new_columns['mkmf_folder'] = __( 'Folder', 'moksa-media-folders' );
		}
		if ( ! isset( $new_columns['mkmf_filesize'] ) ) {
			$new_columns['mkmf_filesize'] = __( 'File Size', 'moksa-media-folders' );
		}
		return $new_columns;
	}

	/**
	 * Registers sortable columns in upload.php?mode=list.
	 *
	 * @param array<string, string> $columns Sortable columns.
	 * @return array<string, string>
	 */
	public static function register_sortable_columns( array $columns ): array {
		$columns['mkmf_filesize'] = 'mkmf_filesize';
		return $columns;
	}

	/**
	 * Renders folder badges and formatted file size inside the Media list table.
	 */
	public static function render_media_column( string $column_name, int $post_id ): void {
		if ( 'mkmf_filesize' === $column_name ) {
			$stored = get_post_meta( $post_id, FolderRepository::META_FILESIZE, true );
			$bytes  = '' !== $stored ? (int) $stored : FolderRepository::ensure_attachment_filesize( $post_id );
			echo esc_html( $bytes > 0 ? size_format( $bytes, 1 ) : '—' );
			return;
		}
		if ( 'mkmf_folder' !== $column_name ) {
			return;
		}
		$terms = wp_get_object_terms( $post_id, MKMF_TAXONOMY );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			echo '<span class="mkmf-col-uncategorized">' . esc_html__( 'Uncategorized', 'moksa-media-folders' ) . '</span>';
			return;
		}
		$badges = array();
		foreach ( $terms as $term ) {
			if ( FolderRepository::is_scoped_user() && ! FolderRepository::can_access_folder( (int) $term->term_id ) ) {
				$badges[] = '<span class="mkmf-col-uncategorized">' . esc_html__( "Another user's folder", 'moksa-media-folders' ) . '</span>';
				continue;
			}
			$color    = FolderRepository::sanitize_hex_color( (string) get_term_meta( $term->term_id, FolderRepository::META_COLOR, true ) );
			$dot      = '' !== $color
				? sprintf( '<span class="mkmf-col-dot" style="background-color:%s"></span>', esc_attr( $color ) )
				: '';
			$url      = add_query_arg(
				array(
					'mode'        => 'list',
					'mkmf_folder' => $term->term_id,
				),
				admin_url( 'upload.php' )
			);
			$badges[] = sprintf(
				'<a class="mkmf-col-badge" href="%s">%s%s</a>',
				esc_url( $url ),
				$dot,
				esc_html( FolderRepository::display_name( $term ) )
			);
		}
		echo wp_kses_post( implode( ' ', $badges ) );
	}

	/**
	 * Adds bulk move actions to the Media list table.
	 *
	 * @param array<string, string> $actions Existing bulk actions.
	 * @return array<string, string>
	 */
	public static function register_bulk_actions( array $actions ): array {
		$actions['mkmf_move_0'] = __( 'Move to: Uncategorized', 'moksa-media-folders' );
		$tree                   = FolderRepository::get_tree();
		foreach ( $tree['flat'] as $folder ) {
			$actions[ 'mkmf_move_' . $folder['id'] ] = sprintf(
				/* translators: %s: folder name */
				__( 'Move to: %s', 'moksa-media-folders' ),
				esc_html( $folder['name'] )
			);
		}
		return $actions;
	}

	/**
	 * Executes bulk move actions on upload.php?mode=list.
	 *
	 * @param string     $redirect_to Redirect URL.
	 * @param string     $doaction    Bulk action identifier.
	 * @param array<int> $post_ids    Selected attachment IDs.
	 */
	public static function handle_bulk_actions( string $redirect_to, string $doaction, array $post_ids ): string {
		if ( ! str_starts_with( $doaction, 'mkmf_move_' ) || ! current_user_can( 'upload_files' ) ) {
			return $redirect_to;
		}
		$folder_id = absint( substr( $doaction, strlen( 'mkmf_move_' ) ) );
		$moved     = FolderRepository::assign_attachments( $folder_id, array_map( 'absint', $post_ids ) );

		return add_query_arg(
			array(
				'mkmf_bulk_moved'  => $moved,
				'_mkmf_notice_key' => wp_create_nonce( 'mkmf_bulk_notice' ),
			),
			$redirect_to
		);
	}

	public static function render_bulk_notice(): void {
		$raw_moved = filter_input( INPUT_GET, 'mkmf_bulk_moved', FILTER_DEFAULT );
		$raw_nonce = filter_input( INPUT_GET, '_mkmf_notice_key', FILTER_DEFAULT );
		if ( ! is_string( $raw_moved ) || ! is_string( $raw_nonce ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $raw_nonce ) ), 'mkmf_bulk_notice' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'upload' !== $screen->id ) {
			return;
		}
		$count = absint( $raw_moved );
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: number of media items moved */
					_n(
						'%d media item moved to folder.',
						'%d media items moved to folder.',
						$count,
						'moksa-media-folders'
					),
					$count
				)
			)
		);
	}
}
