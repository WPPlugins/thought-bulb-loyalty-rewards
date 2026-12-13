<?php
/**
 * PSR-4 style autoloader that follows WordPress file naming (class-foo-bar.php).
 *
 * TBLR\Admin\Settings_Page => includes/admin/class-settings-page.php
 * TBLR\Import\Source_Interface => includes/import/interface-source.php
 *
 * @package TBLR
 */

namespace TBLR;

defined( 'ABSPATH' ) || exit;

/**
 * Autoloader.
 */
class Autoloader {

	/**
	 * Register an autoloader for a namespace prefix.
	 *
	 * @param string $prefix Namespace prefix with trailing backslash.
	 * @param string $base   Base directory with trailing slash.
	 */
	public static function register( $prefix, $base ) {
		spl_autoload_register(
			static function ( $class_name ) use ( $prefix, $base ) {
				if ( 0 !== strpos( $class_name, $prefix ) ) {
					return;
				}
				$relative = substr( $class_name, strlen( $prefix ) );
				$parts    = explode( '\\', $relative );
				$name     = array_pop( $parts );
				$dir      = $parts ? strtolower( str_replace( '_', '-', implode( '/', $parts ) ) ) . '/' : '';
				$slug     = strtolower( str_replace( '_', '-', $name ) );

				$candidates = array( 'class-' . $slug . '.php' );
				if ( '-interface' === substr( $slug, -10 ) ) {
					$candidates[] = 'interface-' . substr( $slug, 0, -10 ) . '.php';
				}
				if ( 0 === strpos( $slug, 'abstract-' ) ) {
					$candidates[] = $slug . '.php';
				}
				foreach ( $candidates as $file ) {
					$path = $base . $dir . $file;
					if ( is_readable( $path ) ) {
						require_once $path;
						return;
					}
				}
			}
		);
	}
}
