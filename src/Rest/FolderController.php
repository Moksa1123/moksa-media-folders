<?php
/**
 * REST API controller for folder tree, CRUD, assignment, ensure-path, deduplicated upload, and ZIP export.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Rest;

use MoksaMediaFolders\Repository\FolderRepository;
use MoksaMediaFolders\Support\Sha1Helper;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class FolderController {

	public const REST_NAMESPACE = 'moksa-folders/v1';
	public const MAX_ZIP_FILES  = 500;
	public const MAX_ZIP_BYTES  = 268435456; // 256 MiB.

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/tree',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_tree' ),
				'permission_callback' => array( $this, 'can_upload' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/folders',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_folder' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'name'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'parent' => array(
						'required'          => false,
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
					'color'  => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/folders/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'update_folder' ),
					'permission_callback' => array( $this, 'can_upload' ),
					'args'                => array(
						'id'     => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
						'name'   => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'parent' => array(
							'type'              => 'integer',
							'sanitize_callback' => 'absint',
						),
						'color'  => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'order'  => array(
							'type'              => 'integer',
							'sanitize_callback' => 'intval',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_folder' ),
					'permission_callback' => array( $this, 'can_upload' ),
					'args'                => array(
						'id' => array(
							'required'          => true,
							'sanitize_callback' => 'absint',
						),
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/folders/reorder',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reorder_folders' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'items' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/folders/sort',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'sort_folders' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'direction' => array(
						'required'          => true,
						'type'              => 'string',
						'enum'              => array( 'asc', 'desc' ),
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/assign',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'assign_attachments' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'folder_id'      => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'attachment_ids' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/ensure-path',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'ensure_path' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'path'      => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'delimiter' => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '/',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/upload',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload_file' ),
				'permission_callback' => array( $this, 'can_upload' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/folders/(?P<id>\d+)/zip',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'download_zip' ),
				'permission_callback' => array( $this, 'can_upload' ),
				'args'                => array(
					'id'               => array(
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'include_children' => array(
						'required' => false,
						'type'     => 'boolean',
						'default'  => false,
					),
				),
			)
		);
	}

	public function can_upload(): bool {
		return current_user_can( 'upload_files' );
	}

	public function get_tree( WP_REST_Request $request ): WP_REST_Response {
		$fresh = (bool) $request->get_param( 'fresh' );
		return new WP_REST_Response( FolderRepository::get_tree( $fresh ), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_folder( WP_REST_Request $request ) {
		$folder = FolderRepository::create_folder(
			(string) $request->get_param( 'name' ),
			(int) $request->get_param( 'parent' ),
			(string) $request->get_param( 'color' )
		);

		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		return new WP_REST_Response(
			array(
				'folder' => $folder,
				'tree'   => FolderRepository::get_tree( true ),
			),
			201
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_folder( WP_REST_Request $request ) {
		$id   = (int) $request->get_param( 'id' );
		$data = array();

		foreach ( array( 'name', 'parent', 'color', 'order' ) as $field ) {
			if ( $request->has_param( $field ) ) {
				$data[ $field ] = $request->get_param( $field );
			}
		}

		$folder = FolderRepository::update_folder( $id, $data );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}

		return new WP_REST_Response(
			array(
				'folder' => $folder,
				'tree'   => FolderRepository::get_tree( true ),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_folder( WP_REST_Request $request ) {
		$id  = (int) $request->get_param( 'id' );
		$res = FolderRepository::delete_folder( $id );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return new WP_REST_Response(
			array(
				'deleted' => true,
				'id'      => $id,
				'tree'    => FolderRepository::get_tree( true ),
			),
			200
		);
	}

	public function reorder_folders( WP_REST_Request $request ): WP_REST_Response {
		$items = $request->get_param( 'items' );
		$items = is_array( $items ) ? $items : array();

		$updated = FolderRepository::reorder_folders( $items );
		return new WP_REST_Response(
			array(
				'updated' => $updated,
				'tree'    => FolderRepository::get_tree( true ),
			),
			200
		);
	}

	public function sort_folders( WP_REST_Request $request ): WP_REST_Response {
		$direction = (string) $request->get_param( 'direction' );
		$updated   = FolderRepository::sort_folders_alphabetically( $direction );
		return new WP_REST_Response(
			array(
				'updated'   => $updated,
				'direction' => $direction,
				'tree'      => FolderRepository::get_tree( true ),
			),
			200
		);
	}

	public function assign_attachments( WP_REST_Request $request ): WP_REST_Response {
		$folder_id      = (int) $request->get_param( 'folder_id' );
		$attachment_ids = $request->get_param( 'attachment_ids' );
		$attachment_ids = is_array( $attachment_ids ) ? array_map( 'absint', $attachment_ids ) : array();

		$assigned = FolderRepository::assign_attachments( $folder_id, $attachment_ids );
		return new WP_REST_Response(
			array(
				'assigned'  => $assigned,
				'folder_id' => $folder_id,
				'tree'      => FolderRepository::get_tree( true ),
			),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function ensure_path( WP_REST_Request $request ) {
		$path      = (string) $request->get_param( 'path' );
		$delimiter = (string) $request->get_param( 'delimiter' );

		$result = FolderRepository::ensure_path( $path, $delimiter );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new WP_REST_Response( $result, 200 );
	}

	/**
	 * Handles multipart/form-data file upload with optional SHA-1 deduplication and folder/path assignment.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function upload_file( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files ) || empty( $files['file'] ) || empty( $files['file']['tmp_name'] ) ) {
			return new WP_Error(
				'mkmf_missing_file',
				__( 'No file was uploaded. Send the file under the "file" field.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		$file_param = $files['file'];
		$tmp_path   = (string) $file_param['tmp_name'];
		$orig_name  = isset( $file_param['name'] ) ? sanitize_file_name( (string) $file_param['name'] ) : '';
		if ( ! is_readable( $tmp_path ) || '' === $orig_name ) {
			return new WP_Error(
				'mkmf_unreadable_file',
				__( 'Uploaded file could not be read.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$checked = wp_check_filetype_and_ext( $tmp_path, $orig_name );
		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			return new WP_Error(
				'mkmf_disallowed_file_type',
				__( 'Sorry, you are not allowed to upload this file type.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}

		// Resolve target folder via folder_id or path.
		$folder_id = absint( $request->get_param( 'folder_id' ) );
		$path      = sanitize_text_field( (string) $request->get_param( 'path' ) );
		$delimiter = sanitize_text_field( (string) ( $request->get_param( 'delimiter' ) ?? '/' ) );

		if ( $folder_id > 0 && ! FolderRepository::can_access_folder( $folder_id ) ) {
			return new WP_Error(
				'mkmf_forbidden',
				__( 'You do not have permission to upload into this folder.', 'moksa-media-folders' ),
				array( 'status' => 403 )
			);
		}

		if ( $folder_id <= 0 && '' !== $path ) {
			$ensured = FolderRepository::ensure_path( $path, '' !== $delimiter ? $delimiter : '/' );
			if ( is_wp_error( $ensured ) ) {
				return $ensured;
			}
			$folder_id = (int) $ensured['folder_id'];
		}

		$raw_dedupe = $request->get_param( 'dedupe' );
		$dedupe     = ! ( false === $raw_dedupe || 'false' === $raw_dedupe || '0' === $raw_dedupe || 0 === $raw_dedupe );

		$sha1      = (string) sha1_file( $tmp_path );
		$file_size = (int) filesize( $tmp_path );

		if ( $dedupe && '' !== $sha1 ) {
			$existing_id = Sha1Helper::find_attachment_by_sha1( $sha1, $file_size, true );
			if ( $existing_id > 0 ) {
				if ( $folder_id > 0 && current_user_can( 'edit_post', $existing_id ) ) {
					FolderRepository::assign_attachments( $folder_id, array( $existing_id ), true );
				}
				return new WP_REST_Response(
					array(
						'reused'        => true,
						'attachment_id' => $existing_id,
						'url'           => (string) wp_get_attachment_url( $existing_id ),
						'sha1'          => $sha1,
						'folder_id'     => $folder_id,
					),
					200
				);
			}
		}

		$overrides = array( 'test_form' => false );
		$uploaded  = wp_handle_upload( $file_param, $overrides );

		if ( isset( $uploaded['error'] ) ) {
			return new WP_Error(
				'mkmf_upload_failed',
				(string) $uploaded['error'],
				array( 'status' => 400 )
			);
		}

		$file_path = (string) $uploaded['file'];
		$file_type = (string) $uploaded['type'];
		$file_name = wp_basename( $file_path );
		$title     = sanitize_text_field( (string) ( $request->get_param( 'title' ) ?? pathinfo( $file_name, PATHINFO_FILENAME ) ) );

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $file_type,
				'post_title'     => $title,
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$file_path,
			0,
			true
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $file_path );
			return $attachment_id;
		}

		$metadata = wp_generate_attachment_metadata( $attachment_id, $file_path );
		if ( is_array( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		$stored_sha1 = Sha1Helper::compute_and_store( $attachment_id );
		if ( $folder_id > 0 ) {
			FolderRepository::assign_attachments( $folder_id, array( $attachment_id ) );
		}

		return new WP_REST_Response(
			array(
				'reused'        => false,
				'attachment_id' => $attachment_id,
				'url'           => (string) wp_get_attachment_url( $attachment_id ),
				'sha1'          => $stored_sha1,
				'folder_id'     => $folder_id,
			),
			201
		);
	}

	/**
	 * Builds and streams a ZIP archive of all physical media files inside a folder.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function download_zip( WP_REST_Request $request ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new WP_Error(
				'mkmf_zip_unavailable',
				__( 'PHP ZipArchive extension is not enabled on this server.', 'moksa-media-folders' ),
				array( 'status' => 500 )
			);
		}

		$folder_id        = (int) $request->get_param( 'id' );
		$include_children = (bool) $request->get_param( 'include_children' );

		$term = get_term( $folder_id, MKMF_TAXONOMY );
		if ( ! ( $term instanceof \WP_Term ) ) {
			return new WP_Error(
				'mkmf_not_found',
				__( 'Folder not found.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}
		if ( ! FolderRepository::can_access_folder( $folder_id ) ) {
			return new WP_Error(
				'mkmf_forbidden',
				__( 'You do not have permission to download this folder.', 'moksa-media-folders' ),
				array( 'status' => 403 )
			);
		}

		$built = self::build_folder_zip_file( $folder_id, $include_children, true );
		if ( is_wp_error( $built ) ) {
			return $built;
		}

		$zip_path = $built['path'];
		ignore_user_abort( true );
		register_shutdown_function(
			static function () use ( $zip_path ): void {
				if ( '' !== $zip_path && file_exists( $zip_path ) ) {
					wp_delete_file( $zip_path );
				}
			}
		);

		$fallback  = 'folder-' . $folder_id . '.zip';
		$file_name = sanitize_file_name( wp_specialchars_decode( $term->name, ENT_QUOTES ) );
		$file_name = '' === $file_name ? $fallback : $file_name . '.zip';
		// Browsers use filename*, which can hold any language. The plain filename is for clients that do not know it.
		$ascii_name = 1 === preg_match( '/^[A-Za-z0-9._-]+$/', $file_name ) ? $file_name : $fallback;

		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-Content-Type-Options: nosniff' );
			header( 'Content-Type: application/zip' );
			header( 'Content-Disposition: attachment; filename="' . $ascii_name . '"; filename*=UTF-8\'\'' . rawurlencode( $file_name ) );
			header( 'Content-Length: ' . (string) filesize( $zip_path ) );
		}

		$reader = new \SplFileObject( $zip_path, 'rb' );
		$output = new \SplFileObject( 'php://output', 'wb' );
		while ( ! $reader->eof() ) {
			$chunk = $reader->fread( 65536 );
			if ( ! is_string( $chunk ) || '' === $chunk ) {
				break;
			}
			$output->fwrite( $chunk );
		}
		unset( $reader, $output );

		wp_delete_file( $zip_path );
		exit;
	}

	/**
	 * Creates a temporary ZIP archive for a folder with uploads path checks and size caps.
	 *
	 * @param int  $folder_id        Folder term ID.
	 * @param bool $include_children Whether to include descendant folders.
	 * @param bool $check_caps       Whether to enforce per-attachment read_post capability.
	 * @return array{path: string, file_count: int}|WP_Error
	 */
	public static function build_folder_zip_file( int $folder_id, bool $include_children = false, bool $check_caps = true ) {
		if ( ! class_exists( '\ZipArchive' ) ) {
			return new WP_Error(
				'mkmf_zip_unavailable',
				__( 'PHP ZipArchive extension is not enabled on this server.', 'moksa-media-folders' ),
				array( 'status' => 500 )
			);
		}

		$max_files = max( 1, (int) apply_filters( 'mkmf_zip_max_files', self::MAX_ZIP_FILES ) );
		$max_bytes = max( 1048576, (int) apply_filters( 'mkmf_zip_max_bytes', self::MAX_ZIP_BYTES ) );

		$attachment_ids = FolderRepository::get_attachment_ids_in_folder( $folder_id, $include_children, $max_files + 1 );
		if ( empty( $attachment_ids ) ) {
			return new WP_Error(
				'mkmf_empty_folder',
				__( 'This folder contains no media files to download.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}
		if ( count( $attachment_ids ) > $max_files ) {
			return new WP_Error(
				'mkmf_zip_too_many_files',
				sprintf(
					/* translators: %d: maximum number of files allowed per ZIP download */
					__( 'This folder exceeds the maximum of %d files per ZIP archive.', 'moksa-media-folders' ),
					$max_files
				),
				array( 'status' => 413 )
			);
		}

		$upload_dir  = wp_get_upload_dir();
		$allowed_dir = realpath( (string) $upload_dir['basedir'] );
		if ( false === $allowed_dir ) {
			return new WP_Error(
				'mkmf_uploads_missing',
				__( 'Uploads directory could not be resolved.', 'moksa-media-folders' ),
				array( 'status' => 500 )
			);
		}
		$allowed_dir = trailingslashit( wp_normalize_path( $allowed_dir ) );

		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp_zip = wp_tempnam( 'mkmf-folder-' . $folder_id . '.zip' );
		if ( ! is_string( $tmp_zip ) || '' === $tmp_zip ) {
			return new WP_Error(
				'mkmf_temp_failed',
				__( 'Could not create a temporary ZIP file.', 'moksa-media-folders' ),
				array( 'status' => 500 )
			);
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp_zip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE ) ) {
			wp_delete_file( $tmp_zip );
			return new WP_Error(
				'mkmf_zip_open_failed',
				__( 'Could not open ZIP archive for writing.', 'moksa-media-folders' ),
				array( 'status' => 500 )
			);
		}

		$used_names  = array();
		$added       = 0;
		$total_bytes = 0;

		foreach ( $attachment_ids as $att_id ) {
			if ( 'attachment' !== get_post_type( $att_id ) ) {
				continue;
			}
			if ( $check_caps && ! current_user_can( 'read_post', $att_id ) ) {
				continue;
			}
			$file = get_attached_file( $att_id );
			if ( ! is_string( $file ) || '' === $file ) {
				continue;
			}
			$real_file = realpath( $file );
			if ( false === $real_file || ! is_file( $real_file ) || ! is_readable( $real_file ) ) {
				continue;
			}
			$normalized = wp_normalize_path( $real_file );
			if ( ! str_starts_with( $normalized, $allowed_dir ) ) {
				continue;
			}

			$size = filesize( $real_file );
			if ( false === $size ) {
				continue;
			}
			$total_bytes += (int) $size;
			if ( $total_bytes > $max_bytes ) {
				$zip->close();
				wp_delete_file( $tmp_zip );
				return new WP_Error(
					'mkmf_zip_too_large',
					__( 'This folder exceeds the maximum total size allowed for ZIP downloads.', 'moksa-media-folders' ),
					array( 'status' => 413 )
				);
			}

			$base_name = sanitize_file_name( wp_basename( $real_file ) );
			if ( '' === $base_name ) {
				$base_name = 'file-' . $att_id;
			}
			$entry_name = $base_name;
			$counter    = 1;
			while ( isset( $used_names[ strtolower( $entry_name ) ] ) ) {
				$info       = pathinfo( $base_name );
				$ext        = isset( $info['extension'] ) ? '.' . $info['extension'] : '';
				$entry_name = ( $info['filename'] ?? 'file' ) . '-' . $counter . $ext;
				++$counter;
			}
			$used_names[ strtolower( $entry_name ) ] = true;

			if ( $zip->addFile( $real_file, $entry_name ) ) {
				++$added;
			}
		}

		$zip->close();

		if ( 0 === $added ) {
			wp_delete_file( $tmp_zip );
			return new WP_Error(
				'mkmf_no_readable_files',
				__( 'No readable physical files were found in this folder.', 'moksa-media-folders' ),
				array( 'status' => 404 )
			);
		}

		return array(
			'path'       => $tmp_zip,
			'file_count' => $added,
		);
	}
}
