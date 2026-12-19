<?php
/**
 * Main plugin container.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Wires hooks.
 */
class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function boot() {
		add_action( Generator::CRON_HOOK, array( Generator::class, 'cron_tick' ) );

		if ( is_admin() ) {
			$admin = new Admin\Admin_Page();
			$admin->hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'static-forge', CLI\Command::class );
		}

		add_filter( 'cron_schedules', array( $this, 'noop' ) ); // phpcs:ignore

		add_filter(
			'plugin_action_links_' . WPSF_PLUGIN_BASENAME,
			static function ( $links ) {
				$url = admin_url( 'tools.php?page=wp-static-forge' );
				array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Open', 'wp-static-forge' ) . '</a>' );
				return $links;
			}
		);
	}

	/**
	 * Placeholder kept for compatibility.
	 *
	 * @param array $s Schedules.
	 * @return array
	 */
	public function noop( $s ) {
		return $s;
	}
}
