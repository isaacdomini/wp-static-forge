<?php
/**
 * Uninstall cleanup: removes plugin options and generated exports.
 *
 * @package WPStaticForge
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'wpsf_settings' );
delete_option( 'wpsf_build_state' );
delete_option( 'wpsf_build_history' );
delete_option( 'wpsf_version' );
wp_clear_scheduled_hook( 'wpsf_process_build' );

$wpsf_uploads = wp_upload_dir( null, false );
$wpsf_base    = trailingslashit( $wpsf_uploads['basedir'] ) . 'wp-static-forge';

if ( is_dir( $wpsf_base ) ) {
	try {
		$wpsf_it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $wpsf_base, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $wpsf_it as $wpsf_item ) {
			if ( $wpsf_item->isDir() && ! $wpsf_item->isLink() ) {
				@rmdir( $wpsf_item->getPathname() ); // phpcs:ignore
			} else {
				@unlink( $wpsf_item->getPathname() ); // phpcs:ignore
			}
		}
		@rmdir( $wpsf_base ); // phpcs:ignore
	} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
		// Ignore: best-effort cleanup.
	}
}
