<?php
/**
 * Activation / deactivation.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Handles plugin lifecycle hooks.
 */
class Activator {

	/**
	 * On activation: seed default settings and create (protected) storage directories.
	 */
	public static function activate() {
		if ( false === get_option( Settings::OPTION ) ) {
			add_option( Settings::OPTION, Settings::defaults(), '', false );
		}
		$dirs = array( Storage::base_dir() );
		foreach ( $dirs as $dir ) {
			self::protect_dir( $dir );
		}
		update_option( 'wpsf_version', WPSF_VERSION, false );
	}

	/**
	 * On deactivation: clear scheduled background work. Generated files are kept.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Generator::CRON_HOOK );
	}

	/**
	 * Create a directory and drop protective files so it is not listable/served.
	 *
	 * @param string $dir Directory path.
	 */
	public static function protect_dir( $dir ) {
		if ( ! wp_mkdir_p( $dir ) ) {
			return;
		}
		$files = array(
			'.htaccess'  => "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n",
			'index.html' => '',
			'web.config' => "<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $contents ) {
			$path = trailingslashit( $dir ) . $name;
			if ( ! file_exists( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				@file_put_contents( $path, $contents );
			}
		}
	}
}
