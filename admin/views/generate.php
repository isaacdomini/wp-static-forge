<?php
/**
 * Generate tab.
 *
 * @package WPStaticForge
 *
 * @var array $settings
 * @var array $progress
 */

defined( 'ABSPATH' ) || exit;

use WPStaticForge\Storage;

$wpsf_running = ! empty( $progress['status'] ) && in_array( $progress['status'], array( 'running', 'cancelling' ), true );
?>
<div class="wpsf-generate" data-running="<?php echo $wpsf_running ? '1' : '0'; ?>">
	<p><?php esc_html_e( 'Generate a static copy of this site using the current settings. The build runs in small batches so large sites do not time out.', 'wp-static-forge' ); ?></p>

	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Output directory', 'wp-static-forge' ); ?></th>
			<td><code><?php echo esc_html( Storage::export_dir( $settings ) ); ?></code></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'URL mode', 'wp-static-forge' ); ?></th>
			<td><code><?php echo esc_html( $settings['url_mode'] . ( $settings['base_url'] ? ' → ' . $settings['base_url'] : '' ) ); ?></code></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-run-output"><?php esc_html_e( 'Output for this build', 'wp-static-forge' ); ?></label></th>
			<td>
				<select id="wpsf-run-output">
					<?php foreach ( array( 'both' => __( 'Directory + ZIP', 'wp-static-forge' ), 'directory' => __( 'Directory only', 'wp-static-forge' ), 'zip' => __( 'ZIP only', 'wp-static-forge' ) ) as $wpsf_v => $wpsf_l ) : ?>
						<option value="<?php echo esc_attr( $wpsf_v ); ?>" <?php selected( $settings['output_mode'], $wpsf_v ); ?>><?php echo esc_html( $wpsf_l ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
	</table>

	<p class="wpsf-actions">
		<button type="button" class="button button-primary button-hero" id="wpsf-start" <?php disabled( $wpsf_running ); ?>><?php esc_html_e( 'Generate static site', 'wp-static-forge' ); ?></button>
		<button type="button" class="button" id="wpsf-cancel" <?php disabled( ! $wpsf_running ); ?>><?php esc_html_e( 'Cancel', 'wp-static-forge' ); ?></button>
		<a class="button wpsf-download" id="wpsf-download" href="#" data-base="<?php echo esc_attr( admin_url( 'admin-post.php?action=wpsf_download_zip' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wpsf_download_zip' ) ); ?>" hidden><?php esc_html_e( 'Download ZIP', 'wp-static-forge' ); ?></a>
	</p>

	<div class="wpsf-progress-wrap">
		<div class="wpsf-progress"><div class="wpsf-progress-bar" id="wpsf-bar" style="width:<?php echo esc_attr( isset( $progress['percent'] ) ? (int) $progress['percent'] : 0 ); ?>%"></div></div>
		<p id="wpsf-status-text" class="wpsf-status-text"></p>
		<p id="wpsf-error" class="wpsf-error" hidden></p>
	</div>

	<h2><?php esc_html_e( 'Build log', 'wp-static-forge' ); ?></h2>
	<pre id="wpsf-log" class="wpsf-log"><?php echo esc_html( ! empty( $progress['log'] ) ? implode( "\n", $progress['log'] ) : '' ); ?></pre>

	<p class="description"><?php esc_html_e( 'WP-CLI: wp static-forge generate [--output-dir=<dir>] [--zip] [--url-mode=<relative|root|absolute>] [--base-url=<url>] [--dynamic-mode=<capture|blank|placeholder>] [--blank=<empty|strip>]', 'wp-static-forge' ); ?></p>
</div>
<script type="application/json" id="wpsf-initial"><?php echo wp_json_encode( $progress ); ?></script>
