<?php
/**
 * Discovers URLs to export from WordPress content.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Collects seed URLs: front page, posts, pages, CPTs, taxonomies, archives, sitemap.
 */
class Url_Discovery {

	/**
	 * Settings.
	 *
	 * @var array
	 */
	private $settings;

	/**
	 * Mapper.
	 *
	 * @var Path_Mapper
	 */
	private $mapper;

	/**
	 * Constructor.
	 *
	 * @param array       $settings Settings.
	 * @param Path_Mapper $mapper   Mapper.
	 */
	public function __construct( array $settings, Path_Mapper $mapper ) {
		$this->settings = $settings;
		$this->mapper   = $mapper;
	}

	/**
	 * Public post types to export.
	 *
	 * @return string[]
	 */
	public function post_types() {
		$types = array();
		if ( ! empty( $this->settings['include_posts'] ) ) {
			$types[] = 'post';
		}
		if ( ! empty( $this->settings['include_pages'] ) ) {
			$types[] = 'page';
		}
		if ( ! empty( $this->settings['include_cpts'] ) ) {
			$public = get_post_types(
				array(
					'public'   => true,
					'_builtin' => false,
				),
				'names'
			);
			$chosen = ! empty( $this->settings['post_types'] ) ? (array) $this->settings['post_types'] : $public;
			foreach ( $chosen as $pt ) {
				if ( isset( $public[ $pt ] ) || in_array( $pt, $public, true ) ) {
					$types[] = $pt;
				}
			}
		}
		return array_values( array_unique( $types ) );
	}

	/**
	 * Collect seed URLs.
	 *
	 * @param callable|null $logger Logger callback.
	 * @return array List of absolute URLs.
	 */
	public function seeds( $logger = null ) {
		$urls  = array();
		$home  = home_url( '/' );
		$limit = max( 1, (int) $this->settings['max_pages'] );

		$urls[] = $home;

		$types = $this->post_types();
		if ( $types ) {
			$ids = get_posts(
				array(
					'post_type'              => $types,
					'post_status'            => 'publish',
					'posts_per_page'         => $limit,
					'fields'                 => 'ids',
					'orderby'                => 'modified',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_meta_cache' => false,
					'update_post_term_cache' => false,
					'has_password'           => false,
				)
			);
			foreach ( $ids as $id ) {
				if ( post_password_required( $id ) ) {
					continue;
				}
				$link = get_permalink( $id );
				if ( $link ) {
					$urls[] = $link;
				}
			}
			// Post type archives.
			if ( ! empty( $this->settings['include_archives'] ) ) {
				foreach ( $types as $pt ) {
					$archive = get_post_type_archive_link( $pt );
					if ( $archive ) {
						$urls[] = $archive;
					}
					if ( ! empty( $this->settings['include_feeds'] ) && $archive ) {
						$urls[] = trailingslashit( $archive ) . 'feed/';
					}
				}
			}
			// Pagination of the blog index.
			if ( ! empty( $this->settings['include_archives'] ) && 'posts' === get_option( 'show_on_front' ) ) {
				$per_page = max( 1, (int) get_option( 'posts_per_page' ) );
				$total    = (int) wp_count_posts( 'post' )->publish;
				$pages    = (int) ceil( $total / $per_page );
				for ( $i = 2; $i <= min( $pages, 500 ); $i++ ) {
					$urls[] = get_pagenum_link( $i );
				}
			}
		}

		// Posts page when a static front page is used.
		if ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) > 0 ) {
			$urls[] = get_permalink( (int) get_option( 'page_for_posts' ) );
		}

		if ( ! empty( $this->settings['include_taxonomies'] ) ) {
			$taxes = get_taxonomies( array( 'public' => true ), 'names' );
			foreach ( $taxes as $tax ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $tax,
						'hide_empty' => true,
						'number'     => $limit,
					)
				);
				if ( is_wp_error( $terms ) ) {
					continue;
				}
				foreach ( $terms as $term ) {
					$link = get_term_link( $term );
					if ( ! is_wp_error( $link ) ) {
						$urls[] = $link;
						if ( ! empty( $this->settings['include_feeds'] ) ) {
							$urls[] = trailingslashit( $link ) . 'feed/';
						}
					}
				}
			}
		}

		if ( ! empty( $this->settings['include_archives'] ) ) {
			global $wpdb;
			$months = $wpdb->get_results( "SELECT DISTINCT YEAR(post_date) AS y, MONTH(post_date) AS m FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type = 'post' ORDER BY post_date DESC LIMIT 600" ); // phpcs:ignore
			foreach ( (array) $months as $row ) {
				$urls[] = get_month_link( (int) $row->y, (int) $row->m );
				$urls[] = get_year_link( (int) $row->y );
			}
		}

		if ( ! empty( $this->settings['include_authors'] ) ) {
			$authors = get_users( array( 'has_published_posts' => true, 'fields' => 'ID' ) );
			foreach ( $authors as $author_id ) {
				$urls[] = get_author_posts_url( $author_id );
			}
		}

		if ( ! empty( $this->settings['include_feeds'] ) ) {
			$urls[] = get_feed_link();
		}

		if ( ! empty( $this->settings['include_sitemap'] ) ) {
			$urls[] = home_url( '/wp-sitemap.xml' );
		}

		foreach ( Settings::lines( $this->settings['extra_urls'] ) as $extra ) {
			$abs = Url_Helper::resolve( $extra, $home );
			if ( $abs ) {
				$urls[] = $abs;
			}
		}

		$out = array();
		foreach ( $urls as $url ) {
			$norm = Url_Helper::normalize( $url );
			if ( $this->is_allowed( $norm ) ) {
				$out[ $norm ] = true;
			}
		}
		if ( $logger ) {
			call_user_func( $logger, sprintf( 'Discovered %d seed URLs.', count( $out ) ) );
		}
		return array_keys( $out );
	}

	/**
	 * Whether a URL may be crawled/exported.
	 *
	 * @param string $url Absolute URL.
	 * @return bool
	 */
	public function is_allowed( $url ) {
		if ( ! $this->mapper->is_internal( $url ) ) {
			return false;
		}
		$parts = Url_Helper::parse( $url );
		$path  = isset( $parts['path'] ) ? $parts['path'] : '/';
		$query = isset( $parts['query'] ) ? $parts['query'] : '';
		$full  = $path . ( '' !== $query ? '?' . $query : '' );

		foreach ( Settings::lines( $this->settings['exclude_patterns'] ) as $pattern ) {
			if ( $this->matches( $pattern, $full ) ) {
				return false;
			}
		}

		// Skip non-HTML assets discovered as links; they are handled as assets.
		if ( preg_match( '/\.(jpe?g|png|gif|webp|avif|svg|ico|css|js|pdf|zip|mp4|mp3|woff2?|ttf)$/i', $path ) ) {
			return false;
		}
		// Skip admin endpoints and REST even if not excluded explicitly.
		if ( preg_match( '#/(wp-admin|wp-json)(/|$)|/wp-login\.php|/xmlrpc\.php#', $path ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Match an exclude pattern: wildcard glob, /regex/, or substring.
	 *
	 * @param string $pattern Pattern.
	 * @param string $subject Subject.
	 * @return bool
	 */
	public function matches( $pattern, $subject ) {
		$pattern = trim( (string) $pattern );
		if ( '' === $pattern ) {
			return false;
		}
		// Regex form: /pattern/ or #pattern# with optional flags.
		if ( strlen( $pattern ) >= 3 && in_array( $pattern[0], array( '/', '#' ), true ) ) {
			$delim = preg_quote( $pattern[0], '#' );
			if ( preg_match( '#' . $delim . '.+' . $delim . '[imsxu]*$#s', $pattern ) && false !== @preg_match( $pattern, '' ) ) { // phpcs:ignore
				return (bool) @preg_match( $pattern, $subject ); // phpcs:ignore
			}
		}
		if ( false !== strpos( $pattern, '*' ) ) {
			$regex = '#' . str_replace( '\*', '.*', preg_quote( $pattern, '#' ) ) . '#i';
			return (bool) preg_match( $regex, $subject );
		}
		return false !== stripos( $subject, $pattern );
	}

}
