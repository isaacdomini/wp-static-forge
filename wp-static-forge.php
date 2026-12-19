<?php
/**
 * Plugin Name:       WP Static Forge
 * Plugin URI:        https://github.com/isaacdomini/wp-static-forge
 * Description:       Generates a full static version of your WordPress site, with per-element options to capture dynamic elements, leave them blank (empty or strip), or replace them with a static placeholder.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Isaac Domini
 * Author URI:        https://github.com/isaacdomini
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-static-forge
 *
 * @package WPStaticForge
 */

defined( 'ABSPATH' ) || exit;

define( 'WPSF_VERSION', '1.0.0' );
define( 'WPSF_PLUGIN_FILE', __FILE__ );
define( 'WPSF_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPSF_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPSF_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * PSR-4 style autoloader for the WPStaticForge namespace.
 *
 * WPStaticForge\Foo_Bar      -> includes/class-foo-bar.php
 * WPStaticForge\Admin\Foo   -> admin/class-foo.php
 * WPStaticForge\CLI\Foo     -> includes/cli/class-foo.php
 */
spl_autoload_register(
	static function ( $class ) {
		$prefix = 'WPStaticForge\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}
		$relative = substr( $class, strlen( $prefix ) );
		$parts    = explode( '\\', $relative );
		$name     = array_pop( $parts );
		$dir      = WPSF_PLUGIN_DIR . 'includes/';
		if ( ! empty( $parts ) ) {
			$segment = strtolower( $parts[0] );
			$dir     = ( 'admin' === $segment ) ? WPSF_PLUGIN_DIR . 'admin/' : WPSF_PLUGIN_DIR . 'includes/' . $segment . '/';
		}
		$file = $dir . 'class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'WPStaticForge\\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPStaticForge\\Activator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		WPStaticForge\Plugin::instance()->boot();
	}
);
