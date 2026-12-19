<?php
/**
 * WP-CLI commands.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge\CLI;

use WPStaticForge\Generator;
use WPStaticForge\Settings;
use WPStaticForge\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Generate and inspect static exports.
 */
class Command {

	/**
	 * Generate a static version of the site.
	 *
	 * ## OPTIONS
	 *
	 * [--output-dir=<dir>]
	 * : Absolute output directory inside uploads or wp-content. Defaults to the saved setting.
	 *
	 * [--zip]
	 * : Also create a ZIP archive (sets output mode to "both", or "zip" with --zip-only).
	 *
	 * [--zip-only]
	 * : Produce only the ZIP archive.
	 *
	 * [--url-mode=<mode>]
	 * : URL rewriting mode: relative, root or absolute.
	 *
	 * [--base-url=<url>]
	 * : Destination base URL for absolute mode (or path prefix for root mode).
	 *
	 * [--dynamic-mode=<mode>]
	 * : Override every dynamic element rule: capture, blank or placeholder.
	 *
	 * [--blank=<behaviour>]
	 * : Override blank behaviour for every rule: empty or strip.
	 *
	 * [--batch=<n>]
	 * : Items per batch. Default: saved batch size.
	 *
	 * [--quiet-log]
	 * : Do not print build log lines.
	 *
	 * ## EXAMPLES
	 *
	 *     wp static-forge generate --zip --url-mode=relative
	 *     wp static-forge generate --url-mode=absolute --base-url=https://me.github.io/site --dynamic-mode=blank --blank=strip
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Flags.
	 */
	public function generate( $args, $assoc_args ) {
		$overrides = array();

		if ( isset( $assoc_args['output-dir'] ) ) {
			$check = Storage::validate_output_dir( $assoc_args['output-dir'] );
			if ( is_wp_error( $check ) ) {
				\WP_CLI::error( $check->get_error_message() );
			}
			$overrides['output_dir'] = $check;
		}
		if ( isset( $assoc_args['url-mode'] ) ) {
			if ( ! in_array( $assoc_args['url-mode'], array( 'relative', 'root', 'absolute' ), true ) ) {
				\WP_CLI::error( 'Invalid --url-mode. Use relative, root or absolute.' );
			}
			$overrides['url_mode'] = $assoc_args['url-mode'];
		}
		if ( isset( $assoc_args['base-url'] ) ) {
			$overrides['base_url'] = rtrim( $assoc_args['base-url'], '/' );
		}
		if ( isset( $assoc_args['dynamic-mode'] ) ) {
			if ( ! in_array( $assoc_args['dynamic-mode'], array( 'capture', 'blank', 'placeholder' ), true ) ) {
				\WP_CLI::error( 'Invalid --dynamic-mode. Use capture, blank or placeholder.' );
			}
			$overrides['dynamic_mode'] = $assoc_args['dynamic-mode'];
		}
		if ( isset( $assoc_args['blank'] ) ) {
			if ( ! in_array( $assoc_args['blank'], array( 'empty', 'strip' ), true ) ) {
				\WP_CLI::error( 'Invalid --blank. Use empty or strip.' );
			}
			$overrides['blank'] = $assoc_args['blank'];
		}
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'zip-only', false ) ) {
			$overrides['output_mode'] = 'zip';
		} elseif ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'zip', false ) ) {
			$overrides['output_mode'] = 'both';
		}

		$effective = Generator::effective_settings( $overrides );
		if ( 'absolute' === $effective['url_mode'] && '' === $effective['base_url'] ) {
			\WP_CLI::error( 'URL mode "absolute" requires --base-url (or a saved destination base URL).' );
		}

		$state = Generator::start( $overrides, 'cli' );
		if ( is_wp_error( $state ) ) {
			\WP_CLI::error( $state->get_error_message() );
		}

		$batch    = isset( $assoc_args['batch'] ) ? max( 1, (int) $assoc_args['batch'] ) : null;
		$quiet    = (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'quiet-log', false );
		$printed  = 0;
		$progress = null;

		do {
			$state = Generator::step( $batch, 25.0 );
			$tail  = isset( $state['log_tail'] ) ? $state['log_tail'] : array();
			if ( ! $quiet ) {
				// Print new lines; the tail is capped at 200 so fall back to reprinting when it rotated.
				$new = count( $tail ) >= 200 ? array_slice( $tail, -1 ) : array_slice( $tail, $printed );
				foreach ( $new as $line ) {
					\WP_CLI::log( $line );
				}
			}
			$printed  = count( $tail ) >= 200 ? 0 : count( $tail );
			$progress = Generator::progress( $state );
		} while ( in_array( $state['status'], array( 'running', 'cancelling' ), true ) );

		if ( 'completed' !== $state['status'] ) {
			\WP_CLI::error( sprintf( 'Build %s: %s', $state['status'], $state['error'] ) );
		}

		\WP_CLI::success(
			sprintf(
				'Static site generated: %d pages, %d assets.%s%s',
				$progress['pages_done'],
				$progress['assets_done'],
				'directory' !== $state['settings']['output_mode'] || true ? ' Output: ' . $state['output_dir'] : '',
				$state['zip'] ? ' ZIP: ' . $state['zip'] : ''
			)
		);
	}

	/**
	 * Show status of the current or last build.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table or json. Default: table.
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public function status( $args, $assoc_args ) {
		$p = Generator::progress();
		unset( $p['log'], $p['dynamic'] );
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		if ( 'json' === $format ) {
			\WP_CLI::log( wp_json_encode( $p, JSON_PRETTY_PRINT ) );
			return;
		}
		$rows = array();
		foreach ( $p as $k => $v ) {
			$rows[] = array(
				'key'   => $k,
				'value' => is_bool( $v ) ? ( $v ? 'yes' : 'no' ) : (string) $v,
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'value' ) );
	}

	/**
	 * Cancel a running build.
	 */
	public function cancel() {
		if ( ! Generator::is_running() ) {
			\WP_CLI::warning( 'No build is running.' );
			return;
		}
		Generator::cancel();
		Generator::step();
		\WP_CLI::success( 'Build cancelled.' );
	}

	/**
	 * List build history.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : table, csv or json. Default: table.
	 *
	 * @param array $args       Positional.
	 * @param array $assoc_args Flags.
	 */
	public function history( $args, $assoc_args ) {
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'table';
		$rows   = array();
		foreach ( Generator::get_history() as $h ) {
			$rows[] = array(
				'id'      => $h['id'],
				'status'  => $h['status'],
				'trigger' => $h['trigger'],
				'pages'   => $h['pages'],
				'assets'  => $h['assets'],
				'zip'     => $h['zip'] ? basename( $h['zip'] ) : '',
			);
		}
		\WP_CLI\Utils\format_items( $format, $rows, array( 'id', 'status', 'trigger', 'pages', 'assets', 'zip' ) );
	}

	/**
	 * Print current settings as JSON.
	 */
	public function settings() {
		\WP_CLI::log( wp_json_encode( Settings::get(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}
}
