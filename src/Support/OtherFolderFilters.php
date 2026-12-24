<?php
/**
 * Folder filters of other media folder plugins that are active at the same time.
 *
 * Both plugins filter the same media query. The folder that was chosen last decides what is shown, so
 * the other filter has to be left out of that query. Nothing is changed in the other plugin.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Support;

use MoksaMediaFolders\Importer\SourceReader;

defined( 'ABSPATH' ) || exit;

final class OtherFolderFilters {

	/**
	 * Query parameter => source key, value for "all files", whether the plugin filters the list view by
	 * a default folder when the address does not name one, and whether it loads files in the grid only
	 * while its parameter is present.
	 *
	 * @var array<string, array{0: string, 1: int, 2: bool, 3: bool}>
	 */
	private const FILTERS = array(
		'fbv'        => array( 'filebird', -1, true, false ),
		'catf'       => array( 'catfolders', -1, true, false ),
		'rml_folder' => array( 'real_media_library', 0, false, true ),
	);

	/**
	 * Filters of the plugins that are active, for the browser.
	 *
	 * @return array<int, array{param: string, all: int, keep: bool}>
	 */
	public static function active(): array {
		$active = array();
		foreach ( self::FILTERS as $param => list( $source, $all, , $keep ) ) {
			if ( SourceReader::describe( $source )['active'] ) {
				$active[] = array(
					'param' => $param,
					'all'   => $all,
					'keep'  => $keep,
				);
			}
		}
		return $active;
	}

	/**
	 * Whether the address of the list view names a folder of another plugin, "all files" included.
	 */
	public static function is_requested(): bool {
		foreach ( self::active() as $filter ) {
			if ( null !== self::from_address( $filter['param'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether the other plugins leave a list view unfiltered that names none of our folders.
	 */
	public static function shows_all(): bool {
		foreach ( self::active() as $filter ) {
			$value = self::from_address( $filter['param'] );
			if ( null === $value ? self::FILTERS[ $filter['param'] ][2] : $filter['all'] !== $value ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Keeps the default folder of another plugin out of a list view that shows one of our folders.
	 *
	 * FileBird and CatFolders add it in "posts_clauses" at priority 10. Only their step is left out, and
	 * only for this query. The query itself stays as it is, because other plugins read it to limit which
	 * files a user can see.
	 *
	 * @param \WP_Query $query Main query of the list view.
	 */
	public static function leave_out_of( \WP_Query $query ): void {
		$active = array_column( self::active(), 'param' );
		if ( ! array_intersect( array( 'fbv', 'catf' ), $active ) ) {
			return;
		}

		$filebird = array( 'FileBird\Classes\Core', 'getInstance' );
		$filebird = in_array( 'fbv', $active, true ) && is_callable( $filebird )
			? array( call_user_func( $filebird ), 'postsClauses' )
			: null;
		$paused   = false;

		add_filter(
			'posts_clauses',
			static function ( $clauses, $current ) use ( $query, $filebird, &$paused ) {
				if ( $current === $query ) {
					$paused = null !== $filebird && remove_filter( 'posts_clauses', $filebird, 10 );
					add_filter( 'catf_post_type_validator', '__return_empty_array', PHP_INT_MAX );
				}
				return $clauses;
			},
			9,
			2
		);
		add_filter(
			'posts_clauses',
			static function ( $clauses, $current ) use ( $query, $filebird, &$paused ) {
				if ( $current === $query ) {
					remove_filter( 'catf_post_type_validator', '__return_empty_array', PHP_INT_MAX );
					if ( $paused ) {
						add_filter( 'posts_clauses', $filebird, 10, 2 );
						$paused = false;
					}
				}
				return $clauses;
			},
			11,
			2
		);
	}

	private static function from_address( string $param ): ?int {
		$raw = filter_input( INPUT_GET, $param, FILTER_DEFAULT );
		return is_string( $raw ) ? (int) $raw : null;
	}
}
