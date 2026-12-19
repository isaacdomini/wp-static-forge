<?php
/**
 * Admin page, settings handling and AJAX endpoints.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge\Admin;

use WPStaticForge\Dynamic_Elements;
use WPStaticForge\Generator;
use WPStaticForge\Settings;
use WPStaticForge\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Tools > WP Static Forge admin screen.
 */
class Admin_Page {

	const SLUG  = 'wp-static-forge';
	const NONCE = 'wpsf_admin';

	/**
	 * Hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_wpsf_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_wpsf_download_zip', array( $this, 'download_zip' ) );
		add_action( 'admin_post_wpsf_delete_build', array( $this, 'delete_build' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		foreach ( array( 'start', 'step', 'status', 'cancel' ) as $action ) {
			add_action( 'wp_ajax_wpsf_' . $action, array( $this, 'ajax_' . $action ) );
		}
	}

	/**
	 * Add menu.
	 */
	public function menu() {
		$this->hook = add_management_page(
			__( 'WP Static Forge', 'wp-static-forge' ),
			__( 'Static Forge', 'wp-static-forge' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Enqueue admin assets on our page only.
	 *
	 * @param string $hook Current hook.
	 */
	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'wpsf-admin', WPSF_PLUGIN_URL . 'admin/css/admin.css', array(), WPSF_VERSION );
		wp_enqueue_script( 'wpsf-admin', WPSF_PLUGIN_URL . 'admin/js/admin.js', array(), WPSF_VERSION, true );
		wp_localize_script(
			'wpsf-admin',
			'wpsfAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'i18n'    => array(
					'starting'  => __( 'Starting…', 'wp-static-forge' ),
					'confirm'   => __( 'Cancel the running build?', 'wp-static-forge' ),
					'error'     => __( 'Request failed.', 'wp-static-forge' ),
				),
			)
		);
	}

	/**
	 * Capability + nonce check for AJAX.
	 */
	private function check_ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wp-static-forge' ) ), 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/**
	 * AJAX: start build.
	 */
	public function ajax_start() {
		$this->check_ajax();
		$overrides = array();
		if ( ! empty( $_POST['output_mode'] ) ) {
			$mode = sanitize_key( wp_unslash( $_POST['output_mode'] ) );
			if ( in_array( $mode, array( 'directory', 'zip', 'both' ), true ) ) {
				$overrides['output_mode'] = $mode;
			}
		}
		$result = Generator::start( $overrides, 'admin' );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		// Run the first batch immediately.
		$state = Generator::step();
		wp_send_json_success( Generator::progress( $state ) );
	}

	/**
	 * AJAX: process a batch.
	 */
	public function ajax_step() {
		$this->check_ajax();
		$state = Generator::step();
		wp_send_json_success( Generator::progress( $state ) );
	}

	/**
	 * AJAX: status only.
	 */
	public function ajax_status() {
		$this->check_ajax();
		wp_send_json_success( Generator::progress() );
	}

	/**
	 * AJAX: cancel.
	 */
	public function ajax_cancel() {
		$this->check_ajax();
		Generator::cancel();
		$state = Generator::step();
		wp_send_json_success( Generator::progress( $state ) );
	}

	/**
	 * Save settings form.
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wp-static-forge' ), 403 );
		}
		check_admin_referer( 'wpsf_save_settings' );

		$result = Settings::sanitize( wp_unslash( $_POST ), Settings::get() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		update_option( Settings::OPTION, $result['settings'], false );

		$args = array(
			'page' => self::SLUG,
			'tab'  => 'settings',
		);
		if ( $result['errors'] ) {
			set_transient( 'wpsf_settings_errors_' . get_current_user_id(), $result['errors'], 60 );
			$args['wpsf_error'] = 1;
		} else {
			$args['wpsf_saved'] = 1;
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * Download a ZIP archive.
	 */
	public function download_zip() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wp-static-forge' ), 403 );
		}
		check_admin_referer( 'wpsf_download_zip' );

		$file  = isset( $_GET['file'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['file'] ) ) ) : '';
		$path  = $file ? Storage::join( Storage::zip_dir(), $file ) : null;
		if ( ! $path || ! preg_match( '/^wp-static-forge-[A-Za-z0-9-]+\.zip$/', $file ) || ! is_file( $path ) ) {
			wp_die( esc_html__( 'Archive not found.', 'wp-static-forge' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="' . $file . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		readfile( $path ); // phpcs:ignore
		exit;
	}

	/**
	 * Delete a generated ZIP from history.
	 */
	public function delete_build() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wp-static-forge' ), 403 );
		}
		check_admin_referer( 'wpsf_delete_build' );
		$file = isset( $_GET['file'] ) ? basename( sanitize_file_name( wp_unslash( $_GET['file'] ) ) ) : '';
		$path = $file ? Storage::join( Storage::zip_dir(), $file ) : null;
		if ( $path && preg_match( '/^wp-static-forge-[A-Za-z0-9-]+\.zip$/', $file ) && is_file( $path ) ) {
			wp_delete_file( $path );
		}
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'tab' => 'history' ), admin_url( 'tools.php' ) ) );
		exit;
	}

	/**
	 * Render the admin page.
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wp-static-forge' ), 403 );
		}
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'generate'; // phpcs:ignore WordPress.Security.NonceVerification
		$tabs     = array(
			'generate' => __( 'Generate', 'wp-static-forge' ),
			'settings' => __( 'Settings', 'wp-static-forge' ),
			'history'  => __( 'History / Status', 'wp-static-forge' ),
		);
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'generate';
		}
		$settings = Settings::get();
		$progress = Generator::progress();
		$history  = Generator::get_history();
		$presets  = Dynamic_Elements::presets();

		echo '<div class="wrap wpsf-wrap">';
		echo '<h1>' . esc_html__( 'WP Static Forge', 'wp-static-forge' ) . ' <span class="wpsf-version">v' . esc_html( WPSF_VERSION ) . '</span></h1>';

		if ( ! empty( $_GET['wpsf_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'wp-static-forge' ) . '</p></div>';
		}
		$errors = get_transient( 'wpsf_settings_errors_' . get_current_user_id() );
		if ( $errors ) {
			delete_transient( 'wpsf_settings_errors_' . get_current_user_id() );
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Some settings were not saved:', 'wp-static-forge' ) . '</p><ul>';
			foreach ( (array) $errors as $e ) {
				echo '<li>' . esc_html( $e ) . '</li>';
			}
			echo '</ul></div>';
		}

		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%s" class="nav-tab %s">%s</a>',
				esc_url( add_query_arg( array( 'page' => self::SLUG, 'tab' => $key ), admin_url( 'tools.php' ) ) ),
				$tab === $key ? 'nav-tab-active' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';

		$view = __DIR__ . '/views/' . $tab . '.php';
		if ( is_readable( $view ) ) {
			include $view;
		}
		echo '</div>';
	}

	/**
	 * Render a select.
	 *
	 * @param string $name    Name.
	 * @param array  $options value => label.
	 * @param string $current Current value.
	 * @param array  $attrs   Extra attributes.
	 */
	public static function select( $name, array $options, $current, array $attrs = array() ) {
		$extra = '';
		foreach ( $attrs as $k => $v ) {
			$extra .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		echo '<select name="' . esc_attr( $name ) . '"' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		foreach ( $options as $value => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Mode labels.
	 *
	 * @return array
	 */
	public static function mode_options() {
		return array(
			'capture'     => __( 'Capture (keep rendered HTML)', 'wp-static-forge' ),
			'blank'       => __( 'Leave blank', 'wp-static-forge' ),
			'placeholder' => __( 'Static placeholder', 'wp-static-forge' ),
		);
	}

	/**
	 * Blank behaviour labels.
	 *
	 * @return array
	 */
	public static function blank_options() {
		return array(
			'empty' => __( 'Empty inner HTML (keep wrapper)', 'wp-static-forge' ),
			'strip' => __( 'Remove element completely', 'wp-static-forge' ),
		);
	}
}
