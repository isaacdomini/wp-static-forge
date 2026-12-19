<?php
/**
 * Export storage paths and safe path handling.
 *
 * @package WPStaticForge
 */

namespace WPStaticForge;

defined( 'ABSPATH' ) || exit;

/**
 * Locates and manages export directories.
 */
class Storage {

	/**
	 * Base directory for plugin data: uploads/wp-static-forge.
	 *
	 * @return string
	 */
	public static function base_dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( wp_normalize_path( $uploads['basedir'] ) ) . 'wp-static-forge';
	}

	/**
	 * Directory holding ZIP archives.
	 *
	 * @return string
	 */
	public static function zip_dir() {
		return self::base_dir() . '/zips';
	}

	/**
	 * Directory holding build logs.
	 *
	 * @return string
	 */
	public static function log_dir() {
		return self::base_dir() . '/logs';
	}

	/**
	 * Default export directory.
	 *
	 * @return string
	 */
	public static function default_export_dir() {
		return self::base_dir() . '/export';
	}

	/**
	 * Resolve the export directory from settings.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function export_dir( array $settings ) {
		if ( ! empty( $settings['output_dir'] ) ) {
			return untrailingslashit( wp_normalize_path( $settings['output_dir'] ) );
		}
		return self::default_export_dir();
	}

	/**
	 * Validate a custom output directory.
	 *
	 * Must be an absolute path, contain no traversal, and live inside the
	 * uploads directory, WP_CONTENT_DIR or ABSPATH (filterable).
	 *
	 * @param string $dir Directory.
	 * @return string|\WP_Error Normalized path or error.
	 */
	public static function validate_output_dir( $dir ) {
		$dir = wp_normalize_path( trim( $dir ) );
		if ( '' === $dir ) {
			return self::default_export_dir();
		}
		if ( ! path_is_absolute( $dir ) ) {
			return new \WP_Error( 'wpsf_relative', __( 'Output directory must be an absolute path.', 'wp-static-forge' ) );
		}
		if ( preg_match( '#(^|/)\.\.(/|$)#', $dir ) || false !== strpos( $dir, "\0" ) ) {
			return new \WP_Error( 'wpsf_traversal', __( 'Output directory must not contain "..".', 'wp-static-forge' ) );
		}
		$dir     = untrailingslashit( $dir );
		$uploads = wp_upload_dir( null, false );
		$allowed = array(
			untrailingslashit( wp_normalize_path( $uploads['basedir'] ) ),
			untrailingslashit( wp_normalize_path( WP_CONTENT_DIR ) ),
		);
		/**
		 * Filter allowed root directories for custom export locations.
		 *
		 * @param string[] $allowed Allowed roots.
		 */
		$allowed = apply_filters( 'wpsf_allowed_output_roots', $allowed );
		$ok      = false;
		foreach ( $allowed as $root ) {
			if ( $dir === $root ) {
				return new \WP_Error( 'wpsf_root', __( 'Output directory must be a subdirectory, not the root itself.', 'wp-static-forge' ) );
			}
			if ( 0 === strpos( $dir . '/', $root . '/' ) ) {
				$ok = true;
				break;
			}
		}
		if ( ! $ok ) {
			return new \WP_Error( 'wpsf_outside', __( 'Output directory must be inside the uploads or wp-content directory.', 'wp-static-forge' ) );
		}
		return $dir;
	}

	/**
	 * Safely join a relative file path onto a base directory.
	 *
	 * @param string $base Base directory.
	 * @param string $rel  Relative path.
	 * @return string|null Absolute path or null if unsafe.
	 */
	public static function join( $base, $rel ) {
		$rel = str_replace( '\\', '/', (string) $rel );
		if ( '' === $rel || '/' === $rel[0] || preg_match( '#(^|/)\.\.(/|$)#', $rel ) || false !== strpos( $rel, "\0" ) ) {
			return null;
		}
		return untrailingslashit( wp_normalize_path( $base ) ) . '/' . $rel;
	}

	/**
	 * Write a file, creating parent directories.
	 *
	 * @param string $base     Base dir.
	 * @param string $rel      Relative file.
	 * @param string $contents Contents.
	 * @return bool
	 */
	public static function write( $base, $rel, $contents ) {
		$path = self::join( $base, $rel );
		if ( null === $path ) {
			return false;
		}
		$dir = dirname( $path );
		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		return false !== file_put_contents( $path, $contents, LOCK_EX ); // phpcs:ignore
	}

	/**
	 * Recursively delete directory contents (keeps the directory).
	 *
	 * @param string $dir Directory.
	 */
	public static function empty_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $item ) {
			if ( $item->isDir() && ! $item->isLink() ) {
				@rmdir( $item->getPathname() ); // phpcs:ignore
			} else {
				@unlink( $item->getPathname() ); // phpcs:ignore
			}
		}
	}

	/**
	 * Directory size and file count.
	 *
	 * @param string $dir Directory.
	 * @return array { files, bytes }
	 */
	public static function stats( $dir ) {
		$files = 0;
		$bytes = 0;
		if ( is_dir( $dir ) ) {
			$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $item ) {
				if ( $item->isFile() ) {
					++$files;
					$bytes += $item->getSize();
				}
			}
		}
		return array(
			'files' => $files,
			'bytes' => $bytes,
		);
	}
}
