<?php
/**
 * Dynamic Gutenberg block: moksa/folder-gallery.
 *
 * Renders a responsive CSS Grid gallery from the latest images in a chosen media folder.
 * Uses vanilla WordPress block editor globals with zero bundled react/jsx-runtime.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Block;

use MoksaMediaFolders\Repository\FolderRepository;

defined( 'ABSPATH' ) || exit;

final class FolderGalleryBlock {

	public static function init(): void {
		add_action( 'init', array( self::class, 'register_block' ) );
	}

	public static function register_block(): void {
		wp_register_style(
			'mkmf-folder-gallery',
			MKMF_PLUGIN_URL . 'assets/css/folder-gallery.css',
			array(),
			MKMF_VERSION
		);

		wp_register_script(
			'mkmf-folder-gallery-editor',
			MKMF_PLUGIN_URL . 'assets/js/folder-gallery-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-api-fetch' ),
			MKMF_VERSION,
			true
		);

		wp_localize_script(
			'mkmf-folder-gallery-editor',
			'mkmfBlockConfig',
			array(
				'restPath' => '/moksa-folders/v1/tree',
				'i18n'     => array(
					'title'           => __( 'Moksa Folder Gallery', 'moksa-media-folders' ),
					'description'     => __( 'Display a responsive image gallery dynamically sourced from a Moksa Media Folder.', 'moksa-media-folders' ),
					'settingsTitle'   => __( 'Folder Gallery Settings', 'moksa-media-folders' ),
					'selectFolder'    => __( 'Select Folder', 'moksa-media-folders' ),
					'chooseOption'    => __( '— Choose a folder —', 'moksa-media-folders' ),
					'columns'         => __( 'Columns', 'moksa-media-folders' ),
					'imageSize'       => __( 'Image Size', 'moksa-media-folders' ),
					'sizeThumbnail'   => __( 'Thumbnail', 'moksa-media-folders' ),
					'sizeMedium'      => __( 'Medium', 'moksa-media-folders' ),
					'sizeMediumLarge' => __( 'Medium Large', 'moksa-media-folders' ),
					'sizeLarge'       => __( 'Large', 'moksa-media-folders' ),
					'sizeFull'        => __( 'Full Size', 'moksa-media-folders' ),
					'linkTo'          => __( 'Link Images To', 'moksa-media-folders' ),
					'linkNone'        => __( 'None', 'moksa-media-folders' ),
					'linkFile'        => __( 'Full-size Image File', 'moksa-media-folders' ),
					'linkAttachment'  => __( 'Attachment Page', 'moksa-media-folders' ),
					'includeSubs'     => __( 'Include Subfolders', 'moksa-media-folders' ),
					'maxItems'        => __( 'Maximum Images', 'moksa-media-folders' ),
					'promptSelect'    => __( 'Select a media folder in the block sidebar to display its gallery.', 'moksa-media-folders' ),
				),
			)
		);

		register_block_type(
			'moksa/folder-gallery',
			array(
				'api_version'     => 3,
				'title'           => __( 'Moksa Folder Gallery', 'moksa-media-folders' ),
				'category'        => 'media',
				'icon'            => 'format-gallery',
				'editor_script'   => 'mkmf-folder-gallery-editor',
				'style'           => 'mkmf-folder-gallery',
				'editor_style'    => 'mkmf-folder-gallery',
				'attributes'      => array(
					'folderId'        => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'columns'         => array(
						'type'    => 'integer',
						'default' => 3,
					),
					'imageSize'       => array(
						'type'    => 'string',
						'default' => 'medium_large',
					),
					'linkTo'          => array(
						'type'    => 'string',
						'default' => 'file',
					),
					'includeChildren' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'limit'           => array(
						'type'    => 'integer',
						'default' => 24,
					),
				),
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * Renders the dynamic folder gallery on the front end and in ServerSideRender.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render( array $attributes ): string {
		$folder_id        = isset( $attributes['folderId'] ) ? absint( $attributes['folderId'] ) : 0;
		$columns          = isset( $attributes['columns'] ) ? max( 2, min( 6, absint( $attributes['columns'] ) ) ) : 3;
		$image_size       = isset( $attributes['imageSize'] ) ? sanitize_key( (string) $attributes['imageSize'] ) : 'medium_large';
		$link_to          = isset( $attributes['linkTo'] ) ? sanitize_key( (string) $attributes['linkTo'] ) : 'file';
		$include_children = ! empty( $attributes['includeChildren'] );
		$limit            = isset( $attributes['limit'] ) ? max( 1, min( 100, absint( $attributes['limit'] ) ) ) : 24;

		$allowed_sizes = array( 'thumbnail', 'medium', 'medium_large', 'large', 'full' );
		if ( ! in_array( $image_size, $allowed_sizes, true ) ) {
			$image_size = 'medium_large';
		}

		// A preview can ask for any folder, so people who write posts need access to the media library to
		// see one. Published content is shown to everyone.
		$post       = get_post();
		$is_preview = null === $post ? wp_is_serving_rest_request() : ! is_post_publicly_viewable( $post );
		if ( $folder_id <= 0 || ( $is_preview && current_user_can( 'edit_posts' ) && ! current_user_can( 'upload_files' ) ) ) {
			return '<div class="mkmf-gallery-empty">' . esc_html__( 'Please select a media folder.', 'moksa-media-folders' ) . '</div>';
		}

		$folder_ids = array( $folder_id );
		if ( $include_children ) {
			$children = get_term_children( $folder_id, MKMF_TAXONOMY );
			if ( is_array( $children ) ) {
				$folder_ids = array_merge( $folder_ids, array_map( 'intval', $children ) );
			}
		}
		$attachment_ids = FolderRepository::get_attachment_ids_in_folders( $folder_ids );

		$query = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => 'image',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'post__in'       => empty( $attachment_ids ) ? array( 0 ) : $attachment_ids,
			)
		);

		if ( ! $query->have_posts() ) {
			return '<div class="mkmf-gallery-empty">' . esc_html__( 'No images found in this folder.', 'moksa-media-folders' ) . '</div>';
		}

		$wrapper_attributes = get_block_wrapper_attributes(
			array(
				'class' => 'mkmf-folder-gallery mkmf-cols-' . $columns,
				'style' => '--mkmf-cols:' . $columns . ';',
			)
		);

		$html = '<div ' . $wrapper_attributes . '>';

		foreach ( $query->posts as $attachment ) {
			$att_id  = (int) $attachment->ID;
			$img     = wp_get_attachment_image( $att_id, $image_size, false, array( 'loading' => 'lazy' ) );
			$caption = wp_get_attachment_caption( $att_id );

			$inner = $img;
			if ( 'file' === $link_to ) {
				$full_url = wp_get_attachment_url( $att_id );
				if ( is_string( $full_url ) && '' !== $full_url ) {
					$inner = sprintf(
						'<a href="%s" target="_blank" rel="noopener noreferrer" class="mkmf-gallery-link">%s</a>',
						esc_url( $full_url ),
						$img
					);
				}
			} elseif ( 'attachment' === $link_to ) {
				$perm = get_attachment_link( $att_id );
				if ( is_string( $perm ) && '' !== $perm ) {
					$inner = sprintf(
						'<a href="%s" class="mkmf-gallery-link">%s</a>',
						esc_url( $perm ),
						$img
					);
				}
			}

			$html .= '<figure class="mkmf-gallery-item">';
			$html .= $inner;
			if ( is_string( $caption ) && '' !== trim( $caption ) ) {
				$html .= '<figcaption class="mkmf-gallery-caption">' . esc_html( $caption ) . '</figcaption>';
			}
			$html .= '</figure>';
		}

		$html .= '</div>';

		return $html;
	}
}
