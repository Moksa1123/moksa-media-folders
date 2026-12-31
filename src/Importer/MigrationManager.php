<?php
/**
 * Repeatable import of folders from third-party media folder plugins.
 *
 * An import can be split over several requests. Its progress is stored after every batch, so a run
 * that was interrupted continues where it stopped.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Importer;

use MoksaMediaFolders\Repository\FolderRepository;

defined( 'ABSPATH' ) || exit;

final class MigrationManager {

	/**
	 * Source key => source folder ID => folder ID here.
	 */
	public const MAP_OPTION = 'mkmf_migration_map';

	/**
	 * Source key => progress of an import that has not finished yet.
	 */
	public const JOB_OPTION = 'mkmf_migration_job';

	/**
	 * What to do with folders that belong to one user in the source.
	 */
	public const PERSONAL_KEEP = 'keep';
	public const PERSONAL_SKIP = 'skip';

	/**
	 * Name of the lock that keeps two requests from importing at the same time, and the seconds after which
	 * a lock without a sign of life is ignored.
	 */
	private const LOCK         = 'mkmf_migration';
	private const LOCK_TIMEOUT = 120;

	/**
	 * Seconds after its last batch during which an unfinished import counts as running.
	 */
	private const RUN_TIMEOUT = 30;

	private const FOLDER_BATCH = 25;
	private const FILE_BATCH   = 100;

	/**
	 * Longest list of folder names returned in a result. The counts always cover all of them.
	 */
	private const MAX_LISTED = 200;

	/**
	 * Lists every supported source with its availability and counts.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function detect_sources(): array {
		return array_map( array( self::class, 'describe_source' ), SourceReader::keys() );
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function describe_source( string $key ): array {
		$about = SourceReader::describe( $key );
		$info  = array(
			'key'                  => $key,
			'label'                => $about['label'],
			'detected'             => false,
			'available'            => false,
			'folders'              => 0,
			'assignments'          => 0,
			'shared_folders'       => 0,
			'shared_assignments'   => 0,
			'personal_folders'     => 0,
			'personal_assignments' => 0,
			'personal_owners'      => 0,
			'tested_version'       => $about['tested'],
			'installed_version'    => $about['installed'],
			'verified'             => '' === $about['tested'] || $about['installed'] === $about['tested'],
			'message'              => '',
		);

		$read = SourceReader::read( $key );
		if ( is_wp_error( $read ) ) {
			// A taxonomy that cannot be read simply has no folders to offer.
			$info['message'] = '' !== $about['tested'] ? $read->get_error_message() : '';
			return $info;
		}

		$info              = array_merge( $info, self::count_by_owner( $read ) );
		$info['available'] = true;
		$info['detected']  = ! empty( $read['nodes'] );
		if ( ! $info['verified'] ) {
			$info['message'] = sprintf(
				/* translators: 1: installed version, 2: tested version */
				__( 'Installed version %1$s has not been verified (tested with %2$s). The import will still be attempted.', 'moksa-media-folders' ),
				$about['installed'],
				$about['tested']
			);
		}
		return $info;
	}

	/**
	 * Counts folders and file assignments, split into shared and personal ones.
	 *
	 * @param array<string, mixed> $read Result of SourceReader::read().
	 * @return array<string, int>
	 */
	private static function count_by_owner( array $read ): array {
		$counts = array(
			'shared_folders'       => 0,
			'shared_assignments'   => 0,
			'personal_folders'     => 0,
			'personal_assignments' => 0,
		);
		$owners = array();
		foreach ( $read['nodes'] as $id => $node ) {
			$kind = $node['owner'] > 0 ? 'personal' : 'shared';
			++$counts[ $kind . '_folders' ];
			$counts[ $kind . '_assignments' ] += count( $read['files'][ $id ] ?? array() );
			if ( $node['owner'] > 0 ) {
				$owners[ $node['owner'] ] = true;
			}
		}
		$counts['personal_owners'] = count( $owners );
		$counts['folders']         = $counts['shared_folders'] + $counts['personal_folders'];
		$counts['assignments']     = $counts['shared_assignments'] + $counts['personal_assignments'];
		return $counts;
	}

	/**
	 * Imports the folders and file assignments of one source.
	 *
	 * @param string $source   Source key.
	 * @param string $personal PERSONAL_KEEP or PERSONAL_SKIP. Required when the source has personal folders.
	 * @param float  $budget   Seconds after which the import stops and reports 'done' => false and a 'run' value.
	 *                         At least one batch is done in every call. 0 runs to the end.
	 * @param string $run      The 'run' value of the call before, to continue the same import. Without it an
	 *                         unfinished import is started again and leaves files alone that are in a folder.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function migrate( string $source, string $personal = '', float $budget = 0.0, string $run = '' ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		self::forget_cached_lock();
		if ( ! \WP_Upgrader::create_lock( self::LOCK, self::LOCK_TIMEOUT ) ) {
			return self::running_error();
		}
		// Also runs when PHP stops the request because of its time or memory limit.
		$locked  = true;
		$release = static function () use ( &$locked ): void {
			if ( $locked ) {
				$locked = false;
				\WP_Upgrader::release_lock( self::LOCK );
			}
		};
		register_shutdown_function( $release );
		try {
			return self::run( $source, $personal, $budget, $run );
		} finally {
			$release();
		}
	}

	/**
	 * Makes the next read of the lock come from the database.
	 *
	 * A persistent object cache can still list the lock as missing while its row exists, because WordPress
	 * keeps that entry when the row is written twice within a second. create_lock() would then never see
	 * that a lock left behind by a stopped request has expired.
	 */
	private static function forget_cached_lock(): void {
		$name    = self::LOCK . '.lock';
		$missing = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
		wp_cache_delete( $name, 'options' );
	}

	private static function running_error(): \WP_Error {
		return new \WP_Error(
			'mkmf_import_running',
			__( 'An import is already running, or was interrupted a moment ago. Please wait two minutes and try again.', 'moksa-media-folders' ),
			array( 'status' => 409 )
		);
	}

	/**
	 * Does the work of migrate() while the lock is held.
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function run( string $source, string $personal, float $budget, string $run ) {
		$deadline = $budget > 0 ? microtime( true ) + $budget : 0.0;
		$read     = SourceReader::read( $source );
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

		$counts = self::count_by_owner( $read );
		if ( 0 === $counts['personal_folders'] ) {
			$personal = self::PERSONAL_KEEP;
		} elseif ( ! in_array( $personal, array( self::PERSONAL_KEEP, self::PERSONAL_SKIP ), true ) ) {
			return new \WP_Error(
				'mkmf_personal_choice_required',
				__( 'Some folders belong to individual users. Choose whether to import them too, or only the shared folders.', 'moksa-media-folders' ),
				array_merge( array( 'status' => 409 ), $counts )
			);
		}

		$map = self::stored( self::MAP_OPTION, $source );
		$job = self::stored( self::JOB_OPTION, $source );
		if ( empty( $job ) || $job['personal'] !== $personal || $job['run'] !== $run ) {
			if ( ! empty( $job ) && $job['run'] !== $run && time() - $job['time'] < self::RUN_TIMEOUT ) {
				return self::running_error();
			}
			$job = array(
				'run'      => wp_generate_password( 20, false ),
				'time'     => time(),
				'personal' => $personal,
				// Files that are already in a folder only move during the first import of a source, and only
				// while it runs without interruption: nobody has sorted files by hand in between.
				'move'     => empty( $job ) && empty( $map ),
				'folders'  => array(),
				'cursor'   => 0,
				'files'    => array(
					'assigned' => 0,
					'kept'     => 0,
					'missing'  => 0,
					'failed'   => 0,
					'multiple' => 0,
				),
			);
			self::store( self::JOB_OPTION, $source, $job );
		}

		$plan = self::plan( $read['nodes'], $personal );
		$tree = self::import_folders( $source, $read['nodes'], $plan, $map, $job, $deadline );
		$todo = self::files_by_attachment( $read, $plan, $tree['targets'] );
		if ( $tree['done'] && self::import_files( $source, $read['nodes'], $todo, $tree['targets'], $job, $deadline, $tree['worked'] ) ) {
			self::store( self::JOB_OPTION, $source, null );
			FolderRepository::flush_cache();
			return self::result( $source, $read, $plan, $tree, $todo, $job );
		}

		FolderRepository::flush_cache();
		return array(
			'source'        => $source,
			'done'          => false,
			'run'           => $job['run'],
			'folders_done'  => count( $job['folders'] ),
			'folders_total' => count( array_filter( $plan['import'] ) ),
			'files_done'    => $job['files']['assigned'] + $job['files']['kept'] + $job['files']['missing'] + $job['files']['failed'],
			'files_total'   => count( $todo['files'] ),
		);
	}

	/**
	 * Puts the source folders in an order where every parent comes before its children.
	 *
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes Source folders.
	 * @return array{order: int[], import: array<int, bool>, detached: array<int, bool>}
	 */
	private static function plan( array $nodes, string $personal ): array {
		$children = array();
		$detached = array();
		$queue    = array();
		foreach ( $nodes as $id => $node ) {
			if ( $node['parent'] > 0 && isset( $nodes[ $node['parent'] ] ) ) {
				$children[ $node['parent'] ][] = $id;
			} else {
				$queue[] = $id;
				if ( $node['parent'] > 0 ) {
					$detached[ $id ] = true;
				}
			}
		}

		$order = array();
		$left  = $nodes;
		while ( ! empty( $left ) ) {
			if ( empty( $queue ) ) {
				// Folders that are each other's parents cannot be reached from the top level.
				$id              = (int) array_key_first( $left );
				$queue[]         = $id;
				$detached[ $id ] = true;
			}
			// Shared folders first, so that they keep their name when a personal folder has the same one.
			usort(
				$queue,
				static function ( int $a, int $b ) use ( $nodes ): int {
					return array( $nodes[ $a ]['owner'] > 0, $a ) <=> array( $nodes[ $b ]['owner'] > 0, $b );
				}
			);
			$next = array();
			foreach ( $queue as $id ) {
				if ( ! isset( $left[ $id ] ) ) {
					continue;
				}
				unset( $left[ $id ] );
				$order[] = $id;
				$next    = array_merge( $next, $children[ $id ] ?? array() );
			}
			$queue = $next;
		}

		$import = array();
		foreach ( $nodes as $id => $node ) {
			$import[ $id ] = 0 === $node['owner'] || self::PERSONAL_KEEP === $personal;
		}
		return array(
			'order'    => $order,
			'import'   => $import,
			'detached' => $detached,
		);
	}

	/**
	 * Creates or finds the folder for every source folder.
	 *
	 * @param string                                                               $source   Source key.
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes    Source folders.
	 * @param array{order: int[], import: array<int, bool>, detached: array<int, bool>} $plan Result of plan().
	 * @param array<int, int>                                                      $map      Source folder ID => folder ID.
	 * @param array<string, mixed>                                                 $job      Progress, updated in place.
	 * @param float                                                                $deadline Time to stop, 0 for none.
	 * @return array{done: bool, worked: bool, targets: array<int, int>, relocated: int[], elsewhere: int[]}
	 */
	private static function import_folders( string $source, array $nodes, array $plan, array $map, array &$job, float $deadline ): array {
		$targets   = array();
		$anchors   = array();
		$relocated = array();
		$elsewhere = array();
		$used      = array_flip( array_map( 'absint', $map ) );
		$unsaved   = 0;
		$handled   = 0;
		$done      = true;

		foreach ( $plan['order'] as $id ) {
			$node   = $nodes[ $id ];
			$parent = isset( $plan['detached'][ $id ] ) ? 0 : $node['parent'];
			// The folder below which this one belongs: its parent, or the closest imported folder above it.
			$anchor         = $parent > 0 ? ( $anchors[ $parent ] ?? 0 ) : 0;
			$anchors[ $id ] = $anchor;
			if ( ! $plan['import'][ $id ] ) {
				continue;
			}

			$target = absint( $map[ $id ] ?? 0 );
			$term   = $target > 0 ? get_term( $target, MKMF_TAXONOMY ) : null;
			if ( $term instanceof \WP_Term ) {
				$job['folders'][ $id ] = $job['folders'][ $id ] ?? 'reused';
				if ( (int) $term->parent !== $anchor ) {
					$elsewhere[] = $id;
				}
			} elseif ( 'failed' === ( $job['folders'][ $id ] ?? '' ) ) {
				$target = 0;
			} else {
				// Reading the source can take longer than the limit; one batch is done in any case.
				if ( $deadline > 0 && $handled >= self::FOLDER_BATCH && microtime( true ) >= $deadline ) {
					$done = false;
					break;
				}
				++$handled;
				list( $target, $status ) = self::find_or_create( $node, $anchor, $used );
				$job['folders'][ $id ]   = $status;
				if ( $target > 0 ) {
					$map[ $id ]      = $target;
					$used[ $target ] = $id;
				}
				if ( ++$unsaved >= self::FOLDER_BATCH ) {
					self::store( self::MAP_OPTION, $source, $map );
					self::store( self::JOB_OPTION, $source, $job );
					$unsaved = 0;
				}
			}

			if ( $target > 0 ) {
				$targets[ $id ] = $target;
				$anchors[ $id ] = $target;
				if ( isset( $plan['detached'][ $id ] ) || ( $parent > 0 && ! isset( $targets[ $parent ] ) ) ) {
					$relocated[] = $id;
				}
			}
		}

		if ( $unsaved > 0 ) {
			self::store( self::MAP_OPTION, $source, $map );
			self::store( self::JOB_OPTION, $source, $job );
		}
		return array(
			'done'      => $done,
			'worked'    => $handled > 0,
			'targets'   => $targets,
			'relocated' => $relocated,
			'elsewhere' => $elsewhere,
		);
	}

	/**
	 * Finds the folder that stands for a source folder, or creates it.
	 *
	 * Two folders at the same level cannot have the same name here. A folder of another owner is never
	 * shared for that reason; the new one gets the name of its owner, or a number.
	 *
	 * @param array{name: string, parent: int, order: int, owner: int} $node   Source folder.
	 * @param int                                                      $anchor Parent folder ID here.
	 * @param array<int, int>                                          $used   Folder IDs that stand for another source folder.
	 * @return array{0: int, 1: string} Folder ID and 'created', 'reused' or 'failed'.
	 */
	private static function find_or_create( array $node, int $anchor, array $used ): array {
		$owner = self::effective_owner( $node['owner'] );
		$name  = trim( $node['name'] );
		if ( '' === $name ) {
			return array( 0, 'failed' );
		}

		for ( $try = 1; $try <= 100; $try++ ) {
			$candidate = self::name_for_try( $name, $node['owner'], $try );
			$existing  = FolderRepository::find_sibling_by_name( $candidate, $anchor );
			if ( $existing > 0 ) {
				if ( ! isset( $used[ $existing ] ) && self::may_reuse( $existing, $owner ) ) {
					self::complete_folder( $existing, $owner, $node['order'] );
					return array( $existing, 'reused' );
				}
				continue;
			}

			$created = FolderRepository::create_folder( $candidate, $anchor, '', $node['order'], $owner > 0 ? $owner : null );
			if ( is_wp_error( $created ) ) {
				return array( 0, 'failed' );
			}
			return array( (int) $created['id'], 'created' );
		}
		return array( 0, 'failed' );
	}

	/**
	 * Returns the name to try: the original one, then with the owner, then with a number.
	 */
	private static function name_for_try( string $name, int $owner, int $attempt ): string {
		if ( 1 === $attempt ) {
			return $name;
		}
		$user   = $owner > 0 ? get_userdata( $owner ) : false;
		$number = $attempt;
		if ( $user instanceof \WP_User && '' !== trim( $user->display_name ) ) {
			/* translators: 1: folder name, 2: display name of the user who owns the folder */
			$format = __( '%1$s (%2$s)', 'moksa-media-folders' );
			$label  = trim( $user->display_name );
			$number = $attempt - 1;
			$suffix = mb_strlen( sprintf( $format, '', $label ) );
			$name   = sprintf( $format, mb_substr( $name, 0, max( 1, FolderRepository::MAX_NAME_LENGTH - $suffix ) ), $label );
		}
		if ( $number < 2 ) {
			return $name;
		}
		$suffix = ' ' . $number;
		return mb_substr( $name, 0, FolderRepository::MAX_NAME_LENGTH - mb_strlen( $suffix ) ) . $suffix;
	}

	/**
	 * The user who will own a personal folder here. The folders of a deleted account go to the current user.
	 */
	private static function effective_owner( int $owner ): int {
		if ( $owner <= 0 ) {
			return 0;
		}
		return get_userdata( $owner ) instanceof \WP_User ? $owner : get_current_user_id();
	}

	/**
	 * Tells whether an existing folder may stand for a source folder with the same name and position.
	 */
	private static function may_reuse( int $folder_id, int $owner ): bool {
		$author = (int) get_term_meta( $folder_id, FolderRepository::META_AUTHOR, true );
		if ( $author <= 0 ) {
			// Every folder has an owner. One without it was being created when an earlier import was interrupted.
			return true;
		}
		if ( $owner > 0 ) {
			return $author === $owner;
		}
		// While everyone has their own folders, a folder of a non-administrator is a personal one.
		return ! FolderRepository::is_user_based_mode() || user_can( $author, 'manage_options' );
	}

	/**
	 * Adds the owner and position to a folder that was not finished by an interrupted import.
	 */
	private static function complete_folder( int $folder_id, int $owner, int $order ): void {
		if ( (int) get_term_meta( $folder_id, FolderRepository::META_AUTHOR, true ) > 0 ) {
			return;
		}
		update_term_meta( $folder_id, FolderRepository::META_AUTHOR, $owner > 0 ? $owner : get_current_user_id() );
		update_term_meta( $folder_id, FolderRepository::META_ORDER, $order );
	}

	/**
	 * Turns the file lists of the source into one list of source folders per file.
	 *
	 * @param array<string, mixed>                                                      $read    Result of SourceReader::read().
	 * @param array{order: int[], import: array<int, bool>, detached: array<int, bool>} $plan    Result of plan().
	 * @param array<int, int>                                                           $targets Source folder ID => folder ID.
	 * @return array{files: array<int, int[]>, skipped: int, without_folder: int}
	 */
	private static function files_by_attachment( array $read, array $plan, array $targets ): array {
		$files   = array();
		$skipped = array();
		$lost    = array();
		foreach ( $read['files'] as $folder => $ids ) {
			foreach ( $ids as $file ) {
				if ( ! $plan['import'][ $folder ] ) {
					$skipped[ $file ] = true;
				} elseif ( isset( $targets[ $folder ] ) ) {
					$files[ $file ][] = $folder;
				} else {
					$lost[ $file ] = true;
				}
			}
		}
		ksort( $files );
		return array(
			'files'          => $files,
			'skipped'        => count( array_diff_key( $skipped, $files, $lost ) ),
			'without_folder' => count( array_diff_key( $lost, $files ) ),
		);
	}

	/**
	 * Puts the files into their folders, in batches ordered by attachment ID.
	 *
	 * @param string                                                               $source   Source key.
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes    Source folders.
	 * @param array{files: array<int, int[]>, skipped: int, without_folder: int}   $todo     Result of files_by_attachment().
	 * @param array<int, int>                                                      $targets  Source folder ID => folder ID.
	 * @param array<string, mixed>                                                 $job      Progress, updated in place.
	 * @param float                                                                $deadline Time to stop, 0 for none.
	 * @param bool                                                                 $worked   Whether this request has already made progress.
	 * @return bool Whether all files are done.
	 */
	private static function import_files( string $source, array $nodes, array $todo, array $targets, array &$job, float $deadline, bool $worked ): bool {
		$cursor = (int) $job['cursor'];
		$left   = array_filter(
			$todo['files'],
			static function ( int $file ) use ( $cursor ): bool {
				return $file > $cursor;
			},
			ARRAY_FILTER_USE_KEY
		);

		foreach ( array_chunk( $left, self::FILE_BATCH, true ) as $batch ) {
			if ( $worked && $deadline > 0 && microtime( true ) >= $deadline ) {
				return false;
			}
			$worked = true;
			$ids    = array_keys( $batch );
			_prime_post_caches( $ids, true, false );

			// Folder counts are refreshed once per batch instead of once per file.
			wp_defer_term_counting( true );
			try {
				foreach ( $batch as $file => $folders ) {
					if ( count( $folders ) > 1 ) {
						++$job['files']['multiple'];
					}
					++$job['files'][ self::import_file( $file, $targets[ self::pick_folder( $file, $folders, $nodes ) ], (bool) $job['move'] ) ];
				}
			} finally {
				wp_defer_term_counting( false );
			}
			$job['cursor'] = (int) end( $ids );
			self::store( self::JOB_OPTION, $source, $job );
		}
		return true;
	}

	/**
	 * Puts one file into its folder.
	 *
	 * @return string 'assigned', 'kept', 'missing' or 'failed'.
	 */
	private static function import_file( int $file, int $folder, bool $move ): string {
		if ( 'attachment' !== get_post_type( $file ) ) {
			return 'missing';
		}
		$current = get_the_terms( $file, MKMF_TAXONOMY );
		if ( ! $move && is_array( $current ) && ! empty( $current ) ) {
			return 'kept';
		}
		if ( ! current_user_can( 'edit_post', $file ) ) {
			return 'failed';
		}
		return is_wp_error( wp_set_object_terms( $file, array( $folder ), MKMF_TAXONOMY, false ) ) ? 'failed' : 'assigned';
	}

	/**
	 * Chooses one folder for a file that several users have filed: a shared folder, then a folder of the
	 * user who uploaded the file, then the oldest folder.
	 *
	 * @param int                                                                  $file    Attachment ID.
	 * @param int[]                                                                $folders Source folder IDs.
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes   Source folders.
	 */
	private static function pick_folder( int $file, array $folders, array $nodes ): int {
		sort( $folders );
		if ( count( $folders ) > 1 ) {
			foreach ( array( 0, (int) get_post_field( 'post_author', $file ) ) as $owner ) {
				foreach ( $folders as $folder ) {
					if ( $nodes[ $folder ]['owner'] === $owner ) {
						return $folder;
					}
				}
			}
		}
		return $folders[0];
	}

	/**
	 * Builds the final report and compares it with the number of folders in the source.
	 *
	 * @param string               $source Source key.
	 * @param array<string, mixed> $read   Result of SourceReader::read().
	 * @param array<string, mixed> $plan   Result of plan().
	 * @param array<string, mixed> $tree   Result of import_folders().
	 * @param array<string, mixed> $todo   Result of files_by_attachment().
	 * @param array<string, mixed> $job    Progress of the finished import.
	 * @return array<string, mixed>
	 */
	private static function result( string $source, array $read, array $plan, array $tree, array $todo, array $job ): array {
		$nodes    = $read['nodes'];
		$statuses = array_count_values( $job['folders'] );
		$failed   = array_keys( $job['folders'], 'failed', true );
		$skipped  = count( $nodes ) - count( array_filter( $plan['import'] ) );
		$found    = count( $nodes ) + count( $read['unsupported'] );
		$total    = $read['total'] ?? $found;

		$orphaned = array();
		foreach ( $plan['order'] as $id ) {
			if ( $plan['import'][ $id ] && $nodes[ $id ]['owner'] > 0 && ! ( get_userdata( $nodes[ $id ]['owner'] ) instanceof \WP_User ) ) {
				$orphaned[] = $id;
			}
		}

		$paths = static function ( array $ids ) use ( $nodes ): array {
			return array_map(
				static function ( int $id ) use ( $nodes ): string {
					return self::source_path( $id, $nodes );
				},
				array_slice( $ids, 0, self::MAX_LISTED )
			);
		};
		$moves = static function ( array $ids ) use ( $nodes, $tree ): array {
			return array_map(
				static function ( int $id ) use ( $nodes, $tree ): array {
					return array(
						'from' => self::source_path( $id, $nodes ),
						'to'   => implode( ' / ', FolderRepository::get_folder_names( $tree['targets'][ $id ] ) ),
					);
				},
				array_slice( $ids, 0, self::MAX_LISTED )
			);
		};

		// A folder that was put elsewhere before is reported once, with its present position.
		$relocated      = array_values( array_unique( array_merge( $tree['relocated'], $tree['elsewhere'] ) ) );
		$files_failed   = $job['files']['failed'] + $todo['without_folder'];
		$folders_unread = max( 0, $total - $found );

		return array(
			'source'              => $source,
			'source_active'       => SourceReader::describe( $source )['active'],
			'done'                => true,
			'complete'            => 0 === $folders_unread && empty( $failed ) && 0 === $files_failed,
			'folders_total'       => max( $total, $found ),
			'folders_created'     => $statuses['created'] ?? 0,
			'folders_reused'      => $statuses['reused'] ?? 0,
			'folders_skipped'     => $skipped,
			'folders_unsupported' => count( $read['unsupported'] ),
			'folders_failed'      => count( $failed ),
			'folders_unread'      => $folders_unread,
			'folders_relocated'   => count( $relocated ),
			'folders_orphaned'    => count( $orphaned ),
			'assigned'            => $job['files']['assigned'],
			'files_kept'          => $job['files']['kept'],
			'files_missing'       => $job['files']['missing'],
			'files_failed'        => $files_failed,
			'files_skipped'       => $todo['skipped'],
			'files_multiple'      => $job['files']['multiple'],
			'details'             => array(
				'failed'      => $paths( $failed ),
				'unsupported' => array_slice( $read['unsupported'], 0, self::MAX_LISTED ),
				'relocated'   => $moves( $relocated ),
				'orphaned'    => $paths( $orphaned ),
				'multiple'    => self::list_multiple( $todo['files'], $nodes ),
			),
			'tree'                => FolderRepository::get_tree( true ),
		);
	}

	/**
	 * Lists the files that were in more than one source folder, with the folder each one is in now.
	 *
	 * @param array<int, int[]>                                                    $files Attachment ID => source folder IDs.
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes Source folders.
	 * @return array<int, array{from: string, to: string}>
	 */
	private static function list_multiple( array $files, array $nodes ): array {
		$files = array_filter(
			$files,
			static function ( array $folders ): bool {
				return count( $folders ) > 1;
			}
		);
		$files = array_slice( $files, 0, self::MAX_LISTED, true );
		_prime_post_caches( array_keys( $files ), true, true );

		$list = array();
		foreach ( $files as $file => $folders ) {
			$name  = wp_basename( (string) get_post_meta( $file, '_wp_attached_file', true ) );
			$paths = array();
			foreach ( $folders as $folder ) {
				$paths[] = self::source_path( $folder, $nodes );
			}
			if ( 'attachment' === get_post_type( $file ) ) {
				$terms = get_the_terms( $file, MKMF_TAXONOMY );
				$to    = is_array( $terms ) && ! empty( $terms )
					? implode( ' / ', FolderRepository::get_folder_names( (int) $terms[0]->term_id ) )
					: __( 'Uncategorized', 'moksa-media-folders' );
			} else {
				$to = __( 'no longer in the media library', 'moksa-media-folders' );
			}
			$list[] = array(
				'from' => ( '' !== $name ? $name : '#' . $file ) . ' (' . implode( '; ', $paths ) . ')',
				'to'   => $to,
			);
		}
		return $list;
	}

	/**
	 * Path of a folder in the source, for the report.
	 *
	 * @param int                                                                  $id    Source folder ID.
	 * @param array<int, array{name: string, parent: int, order: int, owner: int}> $nodes Source folders.
	 */
	private static function source_path( int $id, array $nodes ): string {
		$names = array();
		while ( isset( $nodes[ $id ] ) && ! isset( $names[ $id ] ) ) {
			$name         = trim( $nodes[ $id ]['name'] );
			$names[ $id ] = '' !== $name ? $name : '#' . $id;
			$id           = $nodes[ $id ]['parent'];
		}
		return implode( ' / ', array_reverse( $names ) );
	}

	/**
	 * Reads the entry of one source from an option that holds all sources.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function stored( string $option, string $source ): array {
		$all = get_option( $option, array() );
		return is_array( $all ) && isset( $all[ $source ] ) && is_array( $all[ $source ] ) ? $all[ $source ] : array();
	}

	/**
	 * Writes the entry of one source, or removes it when the value is null.
	 *
	 * @param string                        $option Option name.
	 * @param string                        $source Source key.
	 * @param array<int|string, mixed>|null $value  New entry.
	 */
	private static function store( string $option, string $source, ?array $value ): void {
		$all = get_option( $option, array() );
		$all = is_array( $all ) ? $all : array();
		if ( null === $value ) {
			unset( $all[ $source ] );
		} else {
			if ( self::JOB_OPTION === $option ) {
				$value['time'] = time();
				// Shows other requests that this one is still working.
				update_option( self::LOCK . '.lock', $value['time'], false );
			}
			$all[ $source ] = $value;
		}
		if ( empty( $all ) ) {
			delete_option( $option );
		} else {
			update_option( $option, $all, false );
		}
	}
}
