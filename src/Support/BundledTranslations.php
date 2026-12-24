<?php
/**
 * Bundled translations loader.
 *
 * Prefers official language packs in wp-content/languages/plugins/ and falls back
 * to bundled translations in the plugin's languages/ directory for untranslated strings.
 *
 * @package MoksaMediaFolders
 */

declare( strict_types=1 );

namespace MoksaMediaFolders\Support;

defined( 'ABSPATH' ) || exit;

final class BundledTranslations {

	public const DOMAIN = MKMF_TEXTDOMAIN;

	private static bool $loading = false;

	public static function init(): void {
		add_filter( 'lang_dir_for_domain', array( self::class, 'lang_dir' ), 10, 3 );
		add_filter( 'override_load_textdomain', array( self::class, 'load_with_fallback' ), 10, 4 );
	}

	/**
	 * Loads official translation first, then layers bundled translations underneath.
	 *
	 * @param bool        $override Whether loading is already handled.
	 * @param string      $domain   Text domain.
	 * @param string      $mofile   Path to translation file.
	 * @param string|null $locale   Locale identifier.
	 */
	public static function load_with_fallback( $override, $domain, $mofile, $locale = null ): bool {
		if ( $override || self::$loading || self::DOMAIN !== $domain || ! is_string( $mofile ) ) {
			return (bool) $override;
		}
		$locale  = is_string( $locale ) && '' !== $locale ? $locale : determine_locale();
		$bundled = self::bundled_file( $locale );
		if ( null === $bundled || str_starts_with( wp_normalize_path( $mofile ), wp_normalize_path( self::dir() ) ) ) {
			return false;
		}
		global $wp_textdomain_registry;
		self::$loading = true;
		$official      = load_textdomain( $domain, $mofile, $locale );
		$official_dir  = $official ? $wp_textdomain_registry->get( $domain, $locale ) : false;
		$own           = load_textdomain( $domain, $bundled, $locale );
		self::$loading = false;
		if ( is_string( $official_dir ) && '' !== $official_dir ) {
			$wp_textdomain_registry->set( $domain, $locale, $official_dir );
		}
		return $official || $own;
	}

	private static function bundled_file( string $locale ): ?string {
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $locale ) ) {
			return null;
		}
		$base = self::dir() . self::DOMAIN . '-' . $locale;
		if ( is_readable( $base . '.l10n.php' ) ) {
			return $base . '.l10n.php';
		}
		if ( is_readable( $base . '.mo' ) ) {
			return $base . '.mo';
		}
		return null;
	}

	public static function dir(): string {
		return trailingslashit( MKMF_PLUGIN_DIR . 'languages' );
	}

	/**
	 * Points WordPress to the bundled languages directory when no official pack exists.
	 *
	 * @param string|false $path   Resolved language directory.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale identifier.
	 * @return string|false
	 */
	public static function lang_dir( $path, $domain, $locale ) {
		if ( self::DOMAIN !== $domain || false !== $path || ! is_string( $locale ) ) {
			return $path;
		}
		return null !== self::bundled_file( $locale ) ? self::dir() : $path;
	}
}
