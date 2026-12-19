<?php
/**
 * Static site generator: batched, resumable build engine.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates discovery, fetching, processing, asset download and zipping.
 */
class Generator {

	const STATE_OPTION   = 'wpsf_build_state';
	const HISTORY_OPTION = 'wpsf_build_history';
	const CRON_HOOK      = 'wpsf_process_build';
	const LOCK_KEY       = 'wpsf_build_lock';

	/**
	 * Singleton.
	 *
	 * @var Generator|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return Generator
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Get current/last build state.
	 *
	 * @return array
	 */
	public static function get_state() {
		$state = get_option( self::STATE_OPTION, array() );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * Persist state.
	 *
	 * @param array $state State.
	 */
	private static function save_state( array $state ) {
		$state['updated'] = time();
		update_option( self::STATE_OPTION, $state, false );
	}

	/**
	 * Build history.
	 *
	 * @return array
	 */
	public static function get_history() {
		$h = get_option( self::HISTORY_OPTION, array() );
		return is_array( $h ) ? $h : array();
	}

	/**
	 * Whether a build is currently active.
	 *
	 * @return bool
	 */
	public static function is_running() {
		$state = self::get_state();
		return ! empty( $state['status'] ) && in_array( $state['status'], array( 'running', 'cancelling' ), true );
	}

	/**
	 * Effective settings = saved settings + per-run overrides.
	 *
	 * @param array $overrides Overrides: output_dir, output_mode, url_mode, base_url, dynamic_mode.
	 * @return array
	 */
	public static function effective_settings( array $overrides = array() ) {
		$settings = Settings::get();
		foreach ( array( 'output_dir', 'output_mode', 'url_mode', 'base_url' ) as $key ) {
			if ( isset( $overrides[ $key ] ) && '' !== $overrides[ $key ] ) {
				$settings[ $key ] = $overrides[ $key ];
			}
		}
		if ( ! empty( $overrides['dynamic_mode'] ) && in_array( $overrides['dynamic_mode'], Dynamic_Elements::modes(), true ) ) {
			foreach ( $settings['dynamic'] as $id => $conf ) {
				$settings['dynamic'][ $id ]['mode'] = $overrides['dynamic_mode'];
			}
			foreach ( $settings['custom_rules'] as $i => $rule ) {
				$settings['custom_rules'][ $i ]['mode'] = $overrides['dynamic_mode'];
			}
		}
		if ( ! empty( $overrides['blank'] ) && in_array( $overrides['blank'], Dynamic_Elements::blank_behaviours(), true ) ) {
			foreach ( $settings['dynamic'] as $id => $conf ) {
				$settings['dynamic'][ $id ]['blank'] = $overrides['blank'];
			}
			foreach ( $settings['custom_rules'] as $i => $rule ) {
				$settings['custom_rules'][ $i ]['blank'] = $overrides['blank'];
			}
		}
		return $settings;
	}

	/**
	 * Start a new build.
	 *
	 * @param array  $overrides Overrides.
	 * @param string $trigger   admin|cli|cron.
	 * @return array|\WP_Error State or error.
	 */
	public static function start( array $overrides = array(), $trigger = 'admin' ) {
		if ( self::is_running() ) {
			return new \WP_Error( 'wpsf_running', __( 'A build is already running.', 'wp-static-forge' ) );
		}
		$settings = self::effective_settings( $overrides );
		$dir      = Storage::export_dir( $settings );
		if ( ! empty( $settings['output_dir'] ) ) {
			$check = Storage::validate_output_dir( $settings['output_dir'] );
			if ( is_wp_error( $check ) ) {
				return $check;
			}
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return new \WP_Error( 'wpsf_mkdir', sprintf( /* translators: %s: dir */ __( 'Cannot create output directory %s.', 'wp-static-forge' ), $dir ) );
		}
		Storage::empty_dir( $dir );
		Activator::protect_dir( Storage::base_dir() );
		wp_mkdir_p( Storage::zip_dir() );
		wp_mkdir_p( Storage::log_dir() );

		$id    = gmdate( 'Ymd-His' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 6 );
		$state = array(
			'id'         => $id,
			'status'     => 'running',
			'phase'      => 'discover',
			'trigger'    => $trigger,
			'settings'   => $settings,
			'output_dir' => $dir,
			'pages'      => array(),
			'assets'     => array(),
			'stats'      => array(
				'pages_done'   => 0,
				'pages_failed' => 0,
				'assets_done'  => 0,
				'assets_failed'=> 0,
			),
			'dynamic'    => array(),
			'started'    => time(),
			'finished'   => 0,
			'zip'        => '',
			'zip_bytes'  => 0,
			'error'      => '',
			'log_file'   => Storage::log_dir() . '/build-' . $id . '.log',
		);
		self::save_state( $state );
		self::log( $state, sprintf( 'Build %s started (%s). Output: %s. URL mode: %s. Output mode: %s.', $id, $trigger, $dir, $settings['url_mode'], $settings['output_mode'] ) );

		if ( ! empty( $settings['use_cron'] ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::CRON_HOOK );
		}
		return $state;
	}

	/**
	 * Request cancellation.
	 */
	public static function cancel() {
		$state = self::get_state();
		if ( ! empty( $state['status'] ) && 'running' === $state['status'] ) {
			$state['status'] = 'cancelling';
			self::save_state( $state );
		}
	}

	/**
	 * Append to build log (file + rolling tail in state).
	 *
	 * @param array  $state   State (by ref, tail stored).
	 * @param string $message Message.
	 * @param string $level   Level.
	 */
	public static function log( array &$state, $message, $level = 'info' ) {
		$line = sprintf( "[%s] [%s] %s\n", gmdate( 'Y-m-d H:i:s' ), strtoupper( $level ), $message );
		if ( ! empty( $state['log_file'] ) ) {
			wp_mkdir_p( dirname( $state['log_file'] ) );
			file_put_contents( $state['log_file'], $line, FILE_APPEND | LOCK_EX ); // phpcs:ignore
		}
		$state['log_tail']   = isset( $state['log_tail'] ) && is_array( $state['log_tail'] ) ? $state['log_tail'] : array();
		$state['log_tail'][] = trim( $line );
		if ( count( $state['log_tail'] ) > 200 ) {
			$state['log_tail'] = array_slice( $state['log_tail'], -200 );
		}
	}

	/**
	 * Mapper for settings.
	 *
	 * @param array $settings Settings.
	 * @return Path_Mapper
	 */
	public static function mapper( array $settings ) {
		return new Path_Mapper(
			home_url( '/' ),
			array(
				'mode'        => $settings['url_mode'],
				'base_url'    => $settings['base_url'],
				'pretty'      => (bool) get_option( 'permalink_structure' ),
				'extra_hosts' => Settings::lines( $settings['asset_hosts'] ),
			)
		);
	}

	/**
	 * Process one batch. Returns the updated state.
	 *
	 * @param int|null $batch_size Override batch size.
	 * @param float    $time_limit Max seconds to spend.
	 * @return array State.
	 */
	public static function step( $batch_size = null, $time_limit = 20.0 ) {
		$state = self::get_state();
		if ( empty( $state['status'] ) || 'running' !== $state['status'] && 'cancelling' !== $state['status'] ) {
			return $state;
		}

		// Simple lock to avoid concurrent batches (AJAX + cron).
		if ( get_transient( self::LOCK_KEY ) ) {
			return $state;
		}
		set_transient( self::LOCK_KEY, 1, 120 );

		try {
			if ( 'cancelling' === $state['status'] ) {
				$state['status']   = 'cancelled';
				$state['finished'] = time();
				self::log( $state, 'Build cancelled.', 'warning' );
				self::finish_history( $state );
				self::save_state( $state );
				return $state;
			}

			$settings = $state['settings'];
			$mapper   = self::mapper( $settings );
			$batch    = $batch_size ? (int) $batch_size : (int) $settings['batch_size'];
			$start    = microtime( true );

			if ( 'discover' === $state['phase'] ) {
				$discovery = new Url_Discovery( $settings, $mapper );
				$seeds     = $discovery->seeds();
				foreach ( $seeds as $url ) {
					$state['pages'][ $url ] = 'pending';
				}
				self::log( $state, sprintf( 'Discovered %d seed URLs.', count( $seeds ) ) );
				$state['phase'] = 'pages';
			}

			if ( 'pages' === $state['phase'] ) {
				$processor = new Html_Processor( $mapper, Dynamic_Elements::rules_from_settings( $settings ), array( 'keep_form_actions' => ! empty( $settings['keep_form_actions'] ) ) );
				$discovery = new Url_Discovery( $settings, $mapper );
				$done      = 0;
				$max       = (int) $settings['max_pages'];
				foreach ( $state['pages'] as $url => $status ) {
					if ( 'pending' !== $status ) {
						continue;
					}
					if ( $done >= $batch || microtime( true ) - $start > $time_limit ) {
						break;
					}
					if ( count( $state['pages'] ) > $max && $state['stats']['pages_done'] >= $max ) {
						$state['pages'][ $url ] = 'skipped';
						continue;
					}
					++$done;
					self::process_page( $state, $url, $processor, $discovery, $mapper );
				}
				if ( ! in_array( 'pending', $state['pages'], true ) ) {
					$state['phase'] = ! empty( $settings['include_assets'] ) ? 'assets' : 'finalize';
					self::log( $state, sprintf( 'Pages complete: %d exported, %d failed. Assets queued: %d.', $state['stats']['pages_done'], $state['stats']['pages_failed'], count( $state['assets'] ) ) );
				}
			}

			if ( 'assets' === $state['phase'] ) {
				$done = 0;
				foreach ( $state['assets'] as $url => $status ) {
					if ( 'pending' !== $status ) {
						continue;
					}
					if ( $done >= $batch * 3 || microtime( true ) - $start > $time_limit ) {
						break;
					}
					++$done;
					self::process_asset( $state, $url, $mapper );
				}
				if ( ! in_array( 'pending', $state['assets'], true ) ) {
					$state['phase'] = 'finalize';
					self::log( $state, sprintf( 'Assets complete: %d downloaded, %d failed.', $state['stats']['assets_done'], $state['stats']['assets_failed'] ) );
				}
			}

			if ( 'finalize' === $state['phase'] ) {
				self::finalize( $state );
			}
		} catch ( \Throwable $e ) {
			$state['status']   = 'failed';
			$state['error']    = $e->getMessage();
			$state['finished'] = time();
			self::log( $state, 'Build failed: ' . $e->getMessage(), 'error' );
			self::finish_history( $state );
		}

		self::save_state( $state );
		delete_transient( self::LOCK_KEY );

		if ( 'running' === $state['status'] && ! empty( $state['settings']['use_cron'] ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_single_event( time() + 15, self::CRON_HOOK );
		}
		return $state;
	}

	/**
	 * Fetch a URL from the site.
	 *
	 * @param string $url      URL.
	 * @param array  $settings Settings.
	 * @return array|\WP_Error { code, body, type }
	 */
	private static function fetch( $url, array $settings ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => (int) $settings['request_timeout'],
				'redirection' => 3,
				'sslverify'   => apply_filters( 'https_local_ssl_verify', false, 0 ),
				'user-agent'  => 'WPStaticForge/' . WPSF_VERSION . '; ' . home_url( '/' ),
				'headers'     => array( 'X-WPStaticForge' => '1' ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => wp_remote_retrieve_body( $response ),
			'type' => (string) wp_remote_retrieve_header( $response, 'content-type' ),
		);
	}

	/**
	 * Process a single page URL.
	 *
	 * @param array          $state     State.
	 * @param string         $url       URL.
	 * @param Html_Processor $processor Processor.
	 * @param Url_Discovery  $discovery Discovery.
	 * @param Path_Mapper    $mapper    Mapper.
	 */
	private static function process_page( array &$state, $url, Html_Processor $processor, Url_Discovery $discovery, Path_Mapper $mapper ) {
		$settings = $state['settings'];
		$res      = self::fetch( $url, $settings );
		if ( is_wp_error( $res ) ) {
			$state['pages'][ $url ] = 'failed';
			++$state['stats']['pages_failed'];
			self::log( $state, sprintf( 'Failed %s: %s', $url, $res->get_error_message() ), 'error' );
			return;
		}
		if ( 200 !== $res['code'] ) {
			$state['pages'][ $url ] = 'failed';
			++$state['stats']['pages_failed'];
			self::log( $state, sprintf( 'Skipped %s: HTTP %d', $url, $res['code'] ), 'warning' );
			return;
		}

		$type = strtolower( $res['type'] );
		$max  = (int) $settings['max_pages'];

		if ( false !== strpos( $type, 'xml' ) ) {
			$file = $mapper->page_file( $url );
			$body = $res['body'];
			$out  = $processor->process_feed( $body, $url );
			if ( false !== strpos( $url, 'sitemap' ) && ! empty( $settings['follow_links'] ) ) {
				if ( preg_match_all( '#<loc>\s*([^<]+?)\s*</loc>#i', $body, $m ) ) {
					foreach ( $m[1] as $loc ) {
						$loc  = Url_Helper::normalize( html_entity_decode( trim( $loc ), ENT_QUOTES | ENT_XML1, 'UTF-8' ) );
						$path = Url_Helper::path( $loc );
						if ( preg_match( '/\.xsl$/i', $path ) ) {
							$state['assets'][ $loc ] = isset( $state['assets'][ $loc ] ) ? $state['assets'][ $loc ] : 'pending';
							continue;
						}
						if ( ! isset( $state['pages'][ $loc ] ) && $discovery->is_allowed( $loc ) && count( $state['pages'] ) < $max ) {
							$state['pages'][ $loc ] = 'pending';
						}
					}
				}
			}
			if ( $file && Storage::write( $state['output_dir'], $file, $out['content'] ) ) {
				$state['pages'][ $url ] = 'done';
				++$state['stats']['pages_done'];
				self::log( $state, sprintf( 'Exported %s -> %s', $url, $file ) );
			} else {
				$state['pages'][ $url ] = 'failed';
				++$state['stats']['pages_failed'];
			}
			return;
		}

		if ( false === strpos( $type, 'html' ) && '' !== $type ) {
			// Non-HTML resource linked as a page: store as asset.
			$file = $mapper->asset_file( $url );
			if ( $file && Storage::write( $state['output_dir'], $file, $res['body'] ) ) {
				$state['pages'][ $url ] = 'done';
				++$state['stats']['assets_done'];
			} else {
				$state['pages'][ $url ] = 'failed';
			}
			return;
		}

		$result = $processor->process( $res['body'], $url );
		foreach ( $result['dynamic'] as $rule => $count ) {
			$state['dynamic'][ $rule ] = ( isset( $state['dynamic'][ $rule ] ) ? $state['dynamic'][ $rule ] : 0 ) + $count;
		}

		if ( ! Storage::write( $state['output_dir'], $result['file'], $result['html'] ) ) {
			$state['pages'][ $url ] = 'failed';
			++$state['stats']['pages_failed'];
			self::log( $state, sprintf( 'Could not write %s', $result['file'] ), 'error' );
			return;
		}
		$state['pages'][ $url ] = 'done';
		++$state['stats']['pages_done'];
		self::log( $state, sprintf( 'Exported %s -> %s', $url, $result['file'] ) );

		if ( ! empty( $settings['include_assets'] ) ) {
			foreach ( $result['assets'] as $asset ) {
				$norm = Url_Helper::normalize( $asset );
				if ( ( $mapper->is_internal( $norm ) || $mapper->is_extra_host( $norm ) ) && ! isset( $state['assets'][ $norm ] ) && $mapper->asset_file( $norm ) ) {
					$state['assets'][ $norm ] = 'pending';
				}
			}
		}

		if ( ! empty( $settings['follow_links'] ) ) {
			foreach ( $result['links'] as $link ) {
				$norm = Url_Helper::normalize( $link );
				if ( ! isset( $state['pages'][ $norm ] ) && $discovery->is_allowed( $norm ) && count( $state['pages'] ) < $max ) {
					$state['pages'][ $norm ] = 'pending';
				}
			}
		}
	}

	/**
	 * Download and store an asset; queue CSS dependencies.
	 *
	 * @param array       $state  State.
	 * @param string      $url    Asset URL.
	 * @param Path_Mapper $mapper Mapper.
	 */
	private static function process_asset( array &$state, $url, Path_Mapper $mapper ) {
		$settings = $state['settings'];
		$file     = $mapper->asset_file( $url );
		if ( ! $file ) {
			$state['assets'][ $url ] = 'skipped';
			return;
		}

		$body = null;
		// Prefer reading local files directly (faster, works when loopback is blocked).
		$local = self::local_path_for( $url, $mapper );
		if ( $local && is_file( $local ) && is_readable( $local ) ) {
			$body = file_get_contents( $local ); // phpcs:ignore
		} else {
			$res = self::fetch( $url, $settings );
			if ( is_wp_error( $res ) || 200 !== $res['code'] ) {
				$state['assets'][ $url ] = 'failed';
				++$state['stats']['assets_failed'];
				$why = is_wp_error( $res ) ? $res->get_error_message() : 'HTTP ' . $res['code'];
				self::log( $state, sprintf( 'Asset failed %s: %s', $url, $why ), 'warning' );
				return;
			}
			$body = $res['body'];
		}

		if ( Asset_Extractor::is_css( $url ) || preg_match( '/\.css/i', $file ) ) {
			$processor = new Html_Processor( $mapper );
			foreach ( Asset_Extractor::from_css( $body ) as $ref ) {
				$abs = Url_Helper::resolve( $ref, $url );
				if ( $abs ) {
					$norm = Url_Helper::normalize( $abs );
					if ( ( $mapper->is_internal( $norm ) || $mapper->is_extra_host( $norm ) ) && ! isset( $state['assets'][ $norm ] ) && $mapper->asset_file( $norm ) ) {
						$state['assets'][ $norm ] = 'pending';
					}
				}
			}
			$body = $processor->rewrite_css( $body, $url, $file );
		}

		if ( Storage::write( $state['output_dir'], $file, $body ) ) {
			$state['assets'][ $url ] = 'done';
			++$state['stats']['assets_done'];
		} else {
			$state['assets'][ $url ] = 'failed';
			++$state['stats']['assets_failed'];
			self::log( $state, sprintf( 'Could not write asset %s', $file ), 'error' );
		}
	}

	/**
	 * Map an internal asset URL to a local filesystem path if possible.
	 *
	 * @param string      $url    URL.
	 * @param Path_Mapper $mapper Mapper.
	 * @return string|null
	 */
	private static function local_path_for( $url, Path_Mapper $mapper ) {
		if ( ! $mapper->is_internal( $url ) ) {
			return null;
		}
		$uploads = wp_upload_dir( null, false );
		$path    = Url_Helper::path( $url );
		$rel     = Url_Helper::safe_relative_path( $path );
		if ( null === $rel || '' === $rel ) {
			return null;
		}
		$candidates = array( wp_normalize_path( ABSPATH ) . $rel );

		$home_path = Url_Helper::path( home_url( '/' ) );
		if ( '/' !== $home_path ) {
			$stripped = $mapper->site_path( $url );
			$candidates[] = wp_normalize_path( ABSPATH ) . ltrim( $stripped, '/' );
		}
		$content_url_path = Url_Helper::path( content_url() );
		if ( 0 === strpos( $path, trailingslashit( $content_url_path ) ) ) {
			$candidates[] = wp_normalize_path( WP_CONTENT_DIR ) . '/' . substr( $path, strlen( trailingslashit( $content_url_path ) ) );
		}
		$uploads_url_path = Url_Helper::path( $uploads['baseurl'] );
		if ( 0 === strpos( $path, trailingslashit( $uploads_url_path ) ) ) {
			$candidates[] = wp_normalize_path( $uploads['basedir'] ) . '/' . substr( $path, strlen( trailingslashit( $uploads_url_path ) ) );
		}
		foreach ( $candidates as $candidate ) {
			$candidate = rawurldecode( $candidate );
			// Never copy our own export into itself.
			if ( 0 === strpos( $candidate, Storage::base_dir() ) ) {
				continue;
			}
			if ( is_file( $candidate ) ) {
				return $candidate;
			}
		}
		return null;
	}

	/**
	 * Finalize: write manifest, zip, record history.
	 *
	 * @param array $state State.
	 */
	private static function finalize( array &$state ) {
		$settings = $state['settings'];
		$manifest = array(
			'generator' => 'WP Static Forge ' . WPSF_VERSION,
			'build'     => $state['id'],
			'site'      => home_url( '/' ),
			'created'   => gmdate( 'c' ),
			'url_mode'  => $settings['url_mode'],
			'pages'     => $state['stats']['pages_done'],
			'assets'    => $state['stats']['assets_done'],
		);
		Storage::write( $state['output_dir'], 'wpsf-manifest.json', wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );

		if ( in_array( $settings['output_mode'], array( 'zip', 'both' ), true ) ) {
			$zip = Storage::zip_dir() . '/wp-static-forge-' . $state['id'] . '.zip';
			try {
				$r                  = Zip_Exporter::create( $state['output_dir'], $zip, '' );
				$state['zip']       = $zip;
				$state['zip_bytes'] = $r['bytes'];
				self::log( $state, sprintf( 'Created ZIP %s (%d files, %s) using %s.', basename( $zip ), $r['files'], size_format( $r['bytes'] ), $r['engine'] ) );
			} catch ( \Throwable $e ) {
				self::log( $state, 'ZIP creation failed: ' . $e->getMessage(), 'error' );
				$state['error'] = $e->getMessage();
			}
		}

		if ( 'zip' === $settings['output_mode'] && $state['zip'] ) {
			// ZIP-only mode: keep the archive, remove the working directory contents.
			Storage::empty_dir( $state['output_dir'] );
		}

		$state['status']   = 'completed';
		$state['phase']    = 'done';
		$state['finished'] = time();
		self::log( $state, sprintf( 'Build completed in %d seconds.', $state['finished'] - $state['started'] ) );
		self::finish_history( $state );
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Record build in history.
	 *
	 * @param array $state State.
	 */
	private static function finish_history( array $state ) {
		$history = self::get_history();
		array_unshift(
			$history,
			array(
				'id'         => $state['id'],
				'status'     => $state['status'],
				'trigger'    => $state['trigger'],
				'started'    => $state['started'],
				'finished'   => $state['finished'],
				'pages'      => $state['stats']['pages_done'],
				'failed'     => $state['stats']['pages_failed'],
				'assets'     => $state['stats']['assets_done'],
				'output_dir' => $state['output_dir'],
				'zip'        => $state['zip'],
				'zip_bytes'  => $state['zip_bytes'],
				'url_mode'   => $state['settings']['url_mode'],
				'log_file'   => $state['log_file'],
				'error'      => $state['error'],
			)
		);
		$history = array_slice( $history, 0, 20 );
		update_option( self::HISTORY_OPTION, $history, false );
	}

	/**
	 * Progress summary for UI/CLI.
	 *
	 * @param array|null $state State.
	 * @return array
	 */
	public static function progress( $state = null ) {
		$state = null === $state ? self::get_state() : $state;
		if ( empty( $state ) ) {
			return array(
				'status'  => 'idle',
				'percent' => 0,
			);
		}
		$pages_total  = isset( $state['pages'] ) ? count( $state['pages'] ) : 0;
		$pages_left   = isset( $state['pages'] ) ? count( array_keys( $state['pages'], 'pending', true ) ) : 0;
		$assets_total = isset( $state['assets'] ) ? count( $state['assets'] ) : 0;
		$assets_left  = isset( $state['assets'] ) ? count( array_keys( $state['assets'], 'pending', true ) ) : 0;
		$total        = $pages_total + $assets_total;
		$done         = ( $pages_total - $pages_left ) + ( $assets_total - $assets_left );
		$percent      = $total > 0 ? (int) floor( 100 * $done / $total ) : 0;
		if ( 'completed' === $state['status'] ) {
			$percent = 100;
		} elseif ( $percent >= 100 ) {
			$percent = 99;
		}
		return array(
			'id'           => $state['id'],
			'status'       => $state['status'],
			'phase'        => $state['phase'],
			'percent'      => $percent,
			'pages_total'  => $pages_total,
			'pages_done'   => $state['stats']['pages_done'],
			'pages_failed' => $state['stats']['pages_failed'],
			'assets_total' => $assets_total,
			'assets_done'  => $state['stats']['assets_done'],
			'assets_failed'=> $state['stats']['assets_failed'],
			'output_dir'   => $state['output_dir'],
			'zip'          => $state['zip'] ? basename( $state['zip'] ) : '',
			'zip_available'=> ! empty( $state['zip'] ) && file_exists( $state['zip'] ),
			'started'      => $state['started'],
			'finished'     => $state['finished'],
			'error'        => $state['error'],
			'dynamic'      => isset( $state['dynamic'] ) ? $state['dynamic'] : array(),
			'log'          => isset( $state['log_tail'] ) ? $state['log_tail'] : array(),
		);
	}

	/**
	 * Cron callback: keep processing while time allows.
	 */
	public static function cron_tick() {
		$deadline = time() + 20;
		do {
			$state = self::step();
			if ( empty( $state['status'] ) || 'running' !== $state['status'] && 'cancelling' !== $state['status'] ) {
				break;
			}
		} while ( time() < $deadline );
	}
}
