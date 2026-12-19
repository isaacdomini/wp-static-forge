<?php
/**
 * Dynamic element handling: capture, leave blank (empty/strip), placeholder.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

/**
 * Applies dynamic-element rules to a parsed HTML document.
 */
class Dynamic_Elements {

	const MODE_CAPTURE     = 'capture';
	const MODE_BLANK       = 'blank';
	const MODE_PLACEHOLDER = 'placeholder';

	const BLANK_EMPTY = 'empty';
	const BLANK_STRIP = 'strip';

	/**
	 * Built-in presets for common WordPress dynamic elements.
	 *
	 * Each preset: label, description, selectors (css|xpath), default mode,
	 * default blank behaviour, default placeholder.
	 *
	 * @return array<string,array>
	 */
	public static function presets() {
		return array(
			'admin_bar'     => array(
				'label'       => 'Admin bar & edit links',
				'description' => 'The logged-in admin bar and "Edit" links.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => '#wpadminbar' ),
					array( 'type' => 'css', 'selector' => '.post-edit-link' ),
				),
				'mode'        => self::MODE_BLANK,
				'blank'       => self::BLANK_STRIP,
				'placeholder' => '',
			),
			'comments'      => array(
				'label'       => 'Comments & comment forms',
				'description' => 'Comment lists, comment areas and the reply form.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => '#comments' ),
					array( 'type' => 'css', 'selector' => '.comments-area' ),
					array( 'type' => 'css', 'selector' => '#respond' ),
					array( 'type' => 'css', 'selector' => '.comment-respond' ),
				),
				'mode'        => self::MODE_CAPTURE,
				'blank'       => self::BLANK_EMPTY,
				'placeholder' => '<p class="wpsf-placeholder">Comments are closed.</p>',
			),
			'search'        => array(
				'label'       => 'Search forms & widgets',
				'description' => 'Search forms, the Search block and search widgets. Static sites cannot run WordPress search.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => 'form[role="search"]' ),
					array( 'type' => 'css', 'selector' => '.wp-block-search' ),
					array( 'type' => 'css', 'selector' => '.widget_search' ),
					array( 'type' => 'css', 'selector' => 'form.search-form' ),
				),
				'mode'        => self::MODE_CAPTURE,
				'blank'       => self::BLANK_EMPTY,
				'placeholder' => '',
			),
			'contact_forms' => array(
				'label'       => 'Contact & interactive forms',
				'description' => 'Contact Form 7, WPForms, Gravity Forms, Ninja Forms and other forms that post back to WordPress.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => '.wpcf7' ),
					array( 'type' => 'css', 'selector' => '.wpforms-container' ),
					array( 'type' => 'css', 'selector' => '.gform_wrapper' ),
					array( 'type' => 'css', 'selector' => '.nf-form-cont' ),
					array( 'type' => 'css', 'selector' => 'form:not([role="search"]):not(.search-form)' ),
				),
				'mode'        => self::MODE_CAPTURE,
				'blank'       => self::BLANK_EMPTY,
				'placeholder' => '<p class="wpsf-placeholder">This form is not available on the static version of this site.</p>',
			),
			'account_cart'  => array(
				'label'       => 'Login / account / cart widgets',
				'description' => 'Login links and forms, account links, WooCommerce cart fragments and mini-cart.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => '.widget_meta a[href*="wp-login.php"]' ),
					array( 'type' => 'css', 'selector' => 'a[href*="wp-login.php"]' ),
					array( 'type' => 'css', 'selector' => '#loginform' ),
					array( 'type' => 'css', 'selector' => '.widget_shopping_cart' ),
					array( 'type' => 'css', 'selector' => '.widget_shopping_cart_content' ),
					array( 'type' => 'css', 'selector' => '.wc-block-mini-cart' ),
					array( 'type' => 'css', 'selector' => '.woocommerce-cart-form' ),
					array( 'type' => 'css', 'selector' => '.woocommerce-account .woocommerce' ),
					array( 'type' => 'css', 'selector' => '.menu-item-type-woocommerce' ),
				),
				'mode'        => self::MODE_BLANK,
				'blank'       => self::BLANK_STRIP,
				'placeholder' => '',
			),
			'head_links'    => array(
				'label'       => 'Dynamic <head> links',
				'description' => 'REST API, oEmbed, RSD/EditURI, wlwmanifest, pingback, shortlink and generator tags that point at dynamic WordPress endpoints.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => 'link[rel="https://api.w.org/"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="alternate"][type="application/json"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="alternate"][type="application/json+oembed"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="alternate"][type="text/xml+oembed"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="EditURI"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="wlwmanifest"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="pingback"]' ),
					array( 'type' => 'css', 'selector' => 'link[rel="shortlink"]' ),
					array( 'type' => 'css', 'selector' => 'meta[name="generator"]' ),
					array( 'type' => 'xpath', 'selector' => '//link[contains(concat(" ", normalize-space(@rel), " "), " https://api.w.org/ ")]' ),
				),
				'mode'        => self::MODE_BLANK,
				'blank'       => self::BLANK_STRIP,
				'placeholder' => '',
			),
			'nonces'        => array(
				'label'       => 'Nonce fields',
				'description' => 'Hidden nonce inputs and the wp-emoji nonce-like inline data that are meaningless in a static export.',
				'selectors'   => array(
					array( 'type' => 'css', 'selector' => 'input[name="_wpnonce"]' ),
					array( 'type' => 'css', 'selector' => 'input[name$="nonce"]' ),
					array( 'type' => 'css', 'selector' => 'input[id$="nonce"]' ),
					array( 'type' => 'css', 'selector' => 'input[name="_wp_http_referer"]' ),
				),
				'mode'        => self::MODE_BLANK,
				'blank'       => self::BLANK_STRIP,
				'placeholder' => '',
			),
		);
	}

	/**
	 * Allowed modes.
	 *
	 * @return string[]
	 */
	public static function modes() {
		return array( self::MODE_CAPTURE, self::MODE_BLANK, self::MODE_PLACEHOLDER );
	}

	/**
	 * Allowed blank behaviours.
	 *
	 * @return string[]
	 */
	public static function blank_behaviours() {
		return array( self::BLANK_EMPTY, self::BLANK_STRIP );
	}

	/**
	 * Build the effective rule list from settings.
	 *
	 * @param array $settings Plugin settings.
	 * @return array List of rules: id, selectors[], mode, blank, placeholder, enabled.
	 */
	public static function rules_from_settings( array $settings ) {
		$rules   = array();
		$dynamic = isset( $settings['dynamic'] ) && is_array( $settings['dynamic'] ) ? $settings['dynamic'] : array();

		foreach ( self::presets() as $id => $preset ) {
			$conf    = isset( $dynamic[ $id ] ) && is_array( $dynamic[ $id ] ) ? $dynamic[ $id ] : array();
			$rules[] = array(
				'id'          => $id,
				'enabled'     => ! isset( $conf['enabled'] ) || (bool) $conf['enabled'],
				'selectors'   => $preset['selectors'],
				'mode'        => isset( $conf['mode'] ) && in_array( $conf['mode'], self::modes(), true ) ? $conf['mode'] : $preset['mode'],
				'blank'       => isset( $conf['blank'] ) && in_array( $conf['blank'], self::blank_behaviours(), true ) ? $conf['blank'] : $preset['blank'],
				'placeholder' => isset( $conf['placeholder'] ) ? (string) $conf['placeholder'] : $preset['placeholder'],
			);
		}

		$custom = isset( $settings['custom_rules'] ) && is_array( $settings['custom_rules'] ) ? $settings['custom_rules'] : array();
		foreach ( $custom as $i => $rule ) {
			if ( empty( $rule['selector'] ) ) {
				continue;
			}
			$rules[] = array(
				'id'          => 'custom_' . $i,
				'enabled'     => ! isset( $rule['enabled'] ) || (bool) $rule['enabled'],
				'selectors'   => array(
					array(
						'type'     => ( isset( $rule['type'] ) && 'xpath' === $rule['type'] ) ? 'xpath' : 'css',
						'selector' => (string) $rule['selector'],
					),
				),
				'mode'        => isset( $rule['mode'] ) && in_array( $rule['mode'], self::modes(), true ) ? $rule['mode'] : self::MODE_BLANK,
				'blank'       => isset( $rule['blank'] ) && in_array( $rule['blank'], self::blank_behaviours(), true ) ? $rule['blank'] : self::BLANK_EMPTY,
				'placeholder' => isset( $rule['placeholder'] ) ? (string) $rule['placeholder'] : '',
			);
		}
		return $rules;
	}

	/**
	 * Apply rules to a document.
	 *
	 * @param \DOMDocument $doc   Document.
	 * @param array        $rules Rules from rules_from_settings().
	 * @return array Stats: rule id => number of matched elements.
	 */
	public static function apply( \DOMDocument $doc, array $rules ) {
		$xpath = new \DOMXPath( $doc );
		$stats = array();

		foreach ( $rules as $rule ) {
			if ( empty( $rule['enabled'] ) ) {
				continue;
			}
			$matched = array();
			foreach ( $rule['selectors'] as $sel ) {
				$query = self::selector_to_xpath( $sel );
				if ( '' === $query ) {
					continue;
				}
				$nodes = @$xpath->query( $query ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( false === $nodes ) {
					continue;
				}
				foreach ( $nodes as $node ) {
					if ( $node instanceof \DOMElement ) {
						$matched[ spl_object_hash( $node ) ] = $node;
					}
				}
			}

			$stats[ $rule['id'] ] = count( $matched );

			if ( self::MODE_CAPTURE === $rule['mode'] ) {
				// Keep rendered output as-is. Mark so later rules can be told, and for debugging.
				continue;
			}

			// Drop nodes that are descendants of another matched node; the ancestor handles them.
			$nodes = array_values( $matched );
			foreach ( $nodes as $node ) {
				if ( ! $node->parentNode ) {
					continue;
				}
				$nested = false;
				for ( $p = $node->parentNode; $p; $p = $p->parentNode ) {
					foreach ( $nodes as $other ) {
						if ( $other !== $node && $other === $p ) {
							$nested = true;
							break 2;
						}
					}
				}
				if ( $nested ) {
					continue;
				}
				self::apply_to_node( $node, $rule );
			}
		}
		return $stats;
	}

	/**
	 * Apply one non-capture rule to a node.
	 *
	 * @param \DOMElement $node Node.
	 * @param array       $rule Rule.
	 */
	private static function apply_to_node( \DOMElement $node, array $rule ) {
		if ( self::MODE_BLANK === $rule['mode'] && self::BLANK_STRIP === $rule['blank'] ) {
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
			return;
		}

		if ( Dom::is_void( $node ) ) {
			// Void elements have no inner HTML: blanking removes them; placeholders go after them.
			if ( self::MODE_PLACEHOLDER === $rule['mode'] && '' !== trim( $rule['placeholder'] ) && $node->parentNode ) {
				$tmp = Dom::load( '<!DOCTYPE html><html><body><div id="wpsf-fragment-root">' . $rule['placeholder'] . '</div></body></html>' );
				$root = $tmp->getElementById( 'wpsf-fragment-root' );
				$next = $node->nextSibling;
				if ( $root ) {
					foreach ( iterator_to_array( $root->childNodes ) as $child ) {
						$node->parentNode->insertBefore( $node->ownerDocument->importNode( $child, true ), $next );
					}
				}
			}
			if ( $node->parentNode ) {
				$node->parentNode->removeChild( $node );
			}
			return;
		}

		if ( self::MODE_PLACEHOLDER === $rule['mode'] ) {
			Dom::set_inner_html( $node, $rule['placeholder'] );
			$node->setAttribute( 'data-wpsf', 'placeholder' );
			return;
		}

		// Blank + empty: clear inner HTML, keep wrapper/layout.
		Dom::set_inner_html( $node, '' );
		$node->setAttribute( 'data-wpsf', 'blank' );
	}

	/**
	 * Convert a rule selector definition to XPath.
	 *
	 * @param array $sel { type, selector }.
	 * @return string Empty string if invalid.
	 */
	public static function selector_to_xpath( array $sel ) {
		$selector = isset( $sel['selector'] ) ? trim( (string) $sel['selector'] ) : '';
		if ( '' === $selector ) {
			return '';
		}
		if ( isset( $sel['type'] ) && 'xpath' === $sel['type'] ) {
			return $selector;
		}
		try {
			return Css_Selector::to_xpath( $selector );
		} catch ( \Exception $e ) {
			return '';
		}
	}
}
