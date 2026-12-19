<?php
/**
 * Plugin settings.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage, defaults and sanitization.
 */
class Settings {

	const OPTION = 'wpsf_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$dynamic = array();
		foreach ( Dynamic_Elements::presets() as $id => $preset ) {
			$dynamic[ $id ] = array(
				'enabled'     => true,
				'mode'        => $preset['mode'],
				'blank'       => $preset['blank'],
				'placeholder' => $preset['placeholder'],
			);
		}
		return array(
			// Crawl scope.
			'include_posts'       => true,
			'include_pages'       => true,
			'include_cpts'        => true,
			'include_taxonomies'  => true,
			'include_archives'    => true,
			'include_authors'     => false,
			'include_feeds'       => false,
			'include_sitemap'     => true,
			'follow_links'        => true,
			'max_pages'           => 2000,
			'extra_urls'          => '',
			'exclude_patterns'    => "/wp-admin/\n/wp-login.php\n/wp-json/\n/xmlrpc.php\n/wp-cron.php\n?replytocom=\n/trackback/\n?add-to-cart=\n?wc-ajax=",
			'post_types'          => array(),
			// Assets.
			'include_assets'      => true,
			'asset_hosts'         => '',
			// URL rewriting.
			'url_mode'            => 'relative',
			'base_url'            => '',
			// Output.
			'output_mode'         => 'both',
			'output_dir'          => '',
			'batch_size'          => 5,
			'request_timeout'     => 20,
			'use_cron'            => true,
			// Dynamic elements.
			'dynamic'             => $dynamic,
			'custom_rules'        => array(),
			'keep_form_actions'   => false,
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$defaults = self::defaults();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$settings = array_merge( $defaults, $saved );
		foreach ( $defaults['dynamic'] as $id => $conf ) {
			$settings['dynamic'][ $id ] = array_merge( $conf, isset( $saved['dynamic'][ $id ] ) && is_array( $saved['dynamic'][ $id ] ) ? $saved['dynamic'][ $id ] : array() );
		}
		return $settings;
	}

	/**
	 * Sanitize settings input.
	 *
	 * @param array $input   Raw input.
	 * @param array $current Current settings (for partial updates).
	 * @return array { settings, errors }
	 */
	public static function sanitize( array $input, array $current ) {
		$out    = $current;
		$errors = array();

		$bools = array( 'include_posts', 'include_pages', 'include_cpts', 'include_taxonomies', 'include_archives', 'include_authors', 'include_feeds', 'include_sitemap', 'follow_links', 'include_assets', 'use_cron', 'keep_form_actions' );
		foreach ( $bools as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		$out['max_pages']       = isset( $input['max_pages'] ) ? max( 1, min( 100000, absint( $input['max_pages'] ) ) ) : $current['max_pages'];
		$out['batch_size']      = isset( $input['batch_size'] ) ? max( 1, min( 100, absint( $input['batch_size'] ) ) ) : $current['batch_size'];
		$out['request_timeout'] = isset( $input['request_timeout'] ) ? max( 5, min( 120, absint( $input['request_timeout'] ) ) ) : $current['request_timeout'];

		foreach ( array( 'extra_urls', 'exclude_patterns', 'asset_hosts' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$lines = preg_split( '/\r\n|\r|\n/', (string) wp_unslash( $input[ $key ] ) );
				$lines = array_values( array_filter( array_map( 'trim', array_map( 'sanitize_text_field', $lines ) ), 'strlen' ) );
				$out[ $key ] = implode( "\n", $lines );
			}
		}

		$out['post_types'] = array();
		if ( ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) {
			foreach ( $input['post_types'] as $pt ) {
				$pt = sanitize_key( $pt );
				if ( post_type_exists( $pt ) ) {
					$out['post_types'][] = $pt;
				}
			}
		}

		if ( isset( $input['url_mode'] ) ) {
			$mode            = sanitize_key( $input['url_mode'] );
			$out['url_mode'] = in_array( $mode, array( 'relative', 'root', 'absolute' ), true ) ? $mode : 'relative';
		}
		if ( isset( $input['base_url'] ) ) {
			$base = trim( (string) wp_unslash( $input['base_url'] ) );
			if ( '' !== $base ) {
				$base = esc_url_raw( $base, array( 'http', 'https' ) );
				if ( '' === $base && '/' !== substr( trim( (string) $input['base_url'] ), 0, 1 ) ) {
					$errors[] = __( 'Destination base URL must be an http(s) URL or a root-relative path.', 'wp-static-forge' );
				}
				if ( '' === $base ) {
					$base = '/' . trim( sanitize_text_field( wp_unslash( $input['base_url'] ) ), '/' );
					$base = '/' === $base ? '' : $base;
				}
			}
			$out['base_url'] = rtrim( $base, '/' );
		}
		if ( 'absolute' === $out['url_mode'] && '' === $out['base_url'] ) {
			$errors[] = __( 'Custom destination base URL mode requires a base URL.', 'wp-static-forge' );
		}

		if ( isset( $input['output_mode'] ) ) {
			$mode               = sanitize_key( $input['output_mode'] );
			$out['output_mode'] = in_array( $mode, array( 'directory', 'zip', 'both' ), true ) ? $mode : 'both';
		}
		if ( isset( $input['output_dir'] ) ) {
			$dir = trim( sanitize_text_field( wp_unslash( $input['output_dir'] ) ) );
			if ( '' !== $dir ) {
				$check = Storage::validate_output_dir( $dir );
				if ( is_wp_error( $check ) ) {
					$errors[] = $check->get_error_message();
					$dir      = $current['output_dir'];
				} else {
					$dir = $check;
				}
			}
			$out['output_dir'] = $dir;
		}

		// Dynamic element matrix.
		$presets = Dynamic_Elements::presets();
		foreach ( $presets as $id => $preset ) {
			$row = isset( $input['dynamic'][ $id ] ) && is_array( $input['dynamic'][ $id ] ) ? $input['dynamic'][ $id ] : array();
			$out['dynamic'][ $id ] = array(
				'enabled'     => ! empty( $row['enabled'] ),
				'mode'        => isset( $row['mode'] ) && in_array( $row['mode'], Dynamic_Elements::modes(), true ) ? $row['mode'] : $preset['mode'],
				'blank'       => isset( $row['blank'] ) && in_array( $row['blank'], Dynamic_Elements::blank_behaviours(), true ) ? $row['blank'] : $preset['blank'],
				'placeholder' => isset( $row['placeholder'] ) ? self::sanitize_placeholder( wp_unslash( $row['placeholder'] ) ) : $preset['placeholder'],
			);
		}

		$out['custom_rules'] = array();
		if ( ! empty( $input['custom_rules'] ) && is_array( $input['custom_rules'] ) ) {
			foreach ( $input['custom_rules'] as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$selector = isset( $rule['selector'] ) ? trim( sanitize_text_field( wp_unslash( $rule['selector'] ) ) ) : '';
				if ( '' === $selector ) {
					continue;
				}
				$type = isset( $rule['type'] ) && 'xpath' === $rule['type'] ? 'xpath' : 'css';
				if ( 'css' === $type ) {
					$err = Css_Selector::validate( $selector );
					if ( '' !== $err ) {
						$errors[] = sprintf( /* translators: 1: selector 2: error */ __( 'Custom selector "%1$s" is invalid: %2$s', 'wp-static-forge' ), $selector, $err );
						continue;
					}
				} else {
					$prev  = libxml_use_internal_errors( true );
					$xp    = new \DOMXPath( new \DOMDocument() );
					$valid = false !== @$xp->query( $selector ); // phpcs:ignore
					libxml_clear_errors();
					libxml_use_internal_errors( $prev );
					if ( ! $valid ) {
						$errors[] = sprintf( /* translators: %s: xpath */ __( 'Custom XPath "%s" is invalid.', 'wp-static-forge' ), $selector );
						continue;
					}
				}
				$out['custom_rules'][] = array(
					'enabled'     => ! isset( $rule['enabled'] ) || ! empty( $rule['enabled'] ),
					'type'        => $type,
					'selector'    => $selector,
					'mode'        => isset( $rule['mode'] ) && in_array( $rule['mode'], Dynamic_Elements::modes(), true ) ? $rule['mode'] : 'blank',
					'blank'       => isset( $rule['blank'] ) && in_array( $rule['blank'], Dynamic_Elements::blank_behaviours(), true ) ? $rule['blank'] : 'empty',
					'placeholder' => isset( $rule['placeholder'] ) ? self::sanitize_placeholder( wp_unslash( $rule['placeholder'] ) ) : '',
				);
			}
		}

		return array(
			'settings' => $out,
			'errors'   => $errors,
		);
	}

	/**
	 * Sanitize placeholder HTML: allow safe post HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function sanitize_placeholder( $html ) {
		return wp_kses_post( (string) $html );
	}

	/**
	 * Lines of a textarea setting.
	 *
	 * @param string $value Value.
	 * @return string[]
	 */
	public static function lines( $value ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $value ) ), 'strlen' ) );
	}
}
