<?php
/**
 * REST API controller for administrator tools: migration, JSON export/import, and settings.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Rest;

use MoksaMediaFolders\Importer\JsonPorter;
use MoksaMediaFolders\Importer\MigrationManager;
use MoksaMediaFolders\Repository\FolderRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

final class ToolsController {

	public function register_routes(): void {
		register_rest_route(
			FolderController::REST_NAMESPACE,
			'/import/detect',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'detect_sources' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			FolderController::REST_NAMESPACE,
			'/import/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_migration' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array(
					'source'   => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
					'personal' => array(
						'description' => 'What to do with folders that belong to one user in the source: keep their owner, or skip them. Required when there are any.',
						'type'        => 'string',
						'enum'        => array( MigrationManager::PERSONAL_KEEP, MigrationManager::PERSONAL_SKIP ),
					),
					'run'      => array(
						'description' => 'The run value of the response before, to continue an import that is not done.',
						'type'        => 'string',
						'default'     => '',
					),
				),
			)
		);

		register_rest_route(
			FolderController::REST_NAMESPACE,
			'/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export_json' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			FolderController::REST_NAMESPACE,
			'/import/json',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'import_json' ),
				'permission_callback' => array( $this, 'can_manage' ),
			)
		);

		register_rest_route(
			FolderController::REST_NAMESPACE,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	public function detect_sources(): WP_REST_Response {
		return new WP_REST_Response(
			array( 'sources' => MigrationManager::detect_sources() ),
			200
		);
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function run_migration( WP_REST_Request $request ) {
		// A large library takes several requests: while the response says 'done' => false, repeat the request
		// and add the 'run' value of the response.
		$limit  = (int) ini_get( 'max_execution_time' );
		$budget = $limit > 0 ? min( 10.0, $limit / 3 ) : 10.0;
		$result = MigrationManager::migrate( (string) $request->get_param( 'source' ), (string) $request->get_param( 'personal' ), $budget, (string) $request->get_param( 'run' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	public function export_json(): WP_REST_Response {
		return new WP_REST_Response( JsonPorter::export(), 200 );
	}

	/**
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_json( WP_REST_Request $request ) {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			return new WP_Error(
				'mkmf_empty_payload',
				__( 'Please provide a valid JSON export payload.', 'moksa-media-folders' ),
				array( 'status' => 400 )
			);
		}
		$result = JsonPorter::import( $payload );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new WP_REST_Response( $result, 200 );
	}

	public function get_settings(): WP_REST_Response {
		$startup_mode = sanitize_key( (string) get_option( 'mkmf_startup_folder_mode', 'all' ) );
		if ( ! in_array( $startup_mode, array( 'all', 'last', 'uncategorized', 'specific' ), true ) ) {
			$startup_mode = 'all';
		}

		return new WP_REST_Response(
			array(
				'delete_data_on_uninstall' => '1' === get_option( 'mkmf_delete_data_on_uninstall', '0' ),
				'default_upload_folder'    => absint( get_option( 'mkmf_default_upload_folder', 0 ) ),
				'startup_folder_mode'      => $startup_mode,
				'startup_folder_id'        => absint( get_option( 'mkmf_startup_folder_id', 0 ) ),
				'user_based_folders'       => '1' === get_option( 'mkmf_user_based_folders', '0' ),
				'folder_count_mode'        => FolderRepository::counts_subfolders() ? 'total' : 'direct',
			),
			200
		);
	}

	public function save_settings( WP_REST_Request $request ): WP_REST_Response {
		if ( $request->has_param( 'delete_data_on_uninstall' ) ) {
			$val = (bool) $request->get_param( 'delete_data_on_uninstall' ) ? '1' : '0';
			update_option( 'mkmf_delete_data_on_uninstall', $val, false );
		}
		if ( $request->has_param( 'default_upload_folder' ) ) {
			$folder_id = absint( $request->get_param( 'default_upload_folder' ) );
			if ( $folder_id > 0 && ! ( get_term( $folder_id, MKMF_TAXONOMY ) instanceof \WP_Term ) ) {
				$folder_id = 0;
			}
			update_option( 'mkmf_default_upload_folder', $folder_id, false );
		}
		if ( $request->has_param( 'startup_folder_mode' ) ) {
			$mode = sanitize_key( (string) $request->get_param( 'startup_folder_mode' ) );
			if ( ! in_array( $mode, array( 'all', 'last', 'uncategorized', 'specific' ), true ) ) {
				$mode = 'all';
			}
			update_option( 'mkmf_startup_folder_mode', $mode, false );
		}
		if ( $request->has_param( 'startup_folder_id' ) ) {
			$startup_id = absint( $request->get_param( 'startup_folder_id' ) );
			if ( $startup_id > 0 && ! ( get_term( $startup_id, MKMF_TAXONOMY ) instanceof \WP_Term ) ) {
				$startup_id = 0;
			}
			update_option( 'mkmf_startup_folder_id', $startup_id, false );
		}
		if ( $request->has_param( 'user_based_folders' ) ) {
			$val = (bool) $request->get_param( 'user_based_folders' ) ? '1' : '0';
			update_option( 'mkmf_user_based_folders', $val, false );
			FolderRepository::flush_cache();
		}
		if ( $request->has_param( 'folder_count_mode' ) ) {
			$mode = 'total' === $request->get_param( 'folder_count_mode' ) ? 'total' : 'direct';
			update_option( 'mkmf_folder_count_mode', $mode, false );
		}
		return $this->get_settings();
	}
}
