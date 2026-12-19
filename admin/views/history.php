<?php
/**
 * History / status tab.
 *
 * @package WPStaticForge
 *
 * @var array $history
 * @var array $progress
 */

defined( 'ABSPATH' ) || exit;

use WPStaticForge\Storage;
?>
<h2><?php esc_html_e( 'Current status', 'wp-static-forge' ); ?></h2>
<?php if ( empty( $progress['id'] ) ) : ?>
	<p><?php esc_html_e( 'No builds yet.', 'wp-static-forge' ); ?></p>
<?php else : ?>
	<table class="widefat striped wpsf-status">
		<tbody>
			<tr><th><?php esc_html_e( 'Build', 'wp-static-forge' ); ?></th><td><code><?php echo esc_html( $progress['id'] ); ?></code></td></tr>
			<tr><th><?php esc_html_e( 'Status', 'wp-static-forge' ); ?></th><td><?php echo esc_html( $progress['status'] ); ?> (<?php echo esc_html( $progress['phase'] ); ?>, <?php echo esc_html( (int) $progress['percent'] ); ?>%)</td></tr>
			<tr><th><?php esc_html_e( 'Pages', 'wp-static-forge' ); ?></th><td><?php echo esc_html( sprintf( '%1$d exported, %2$d failed, %3$d discovered', $progress['pages_done'], $progress['pages_failed'], $progress['pages_total'] ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Assets', 'wp-static-forge' ); ?></th><td><?php echo esc_html( sprintf( '%1$d downloaded, %2$d failed, %3$d found', $progress['assets_done'], $progress['assets_failed'], $progress['assets_total'] ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Started', 'wp-static-forge' ); ?></th><td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $progress['started'] ) ); ?></td></tr>
			<tr><th><?php esc_html_e( 'Output', 'wp-static-forge' ); ?></th><td><code><?php echo esc_html( $progress['output_dir'] ); ?></code></td></tr>
			<?php if ( ! empty( $progress['dynamic'] ) ) : ?>
			<tr><th><?php esc_html_e( 'Dynamic elements matched', 'wp-static-forge' ); ?></th><td>
				<?php
				$wpsf_bits = array();
				foreach ( $progress['dynamic'] as $wpsf_rule => $wpsf_count ) {
					$wpsf_bits[] = $wpsf_rule . ': ' . (int) $wpsf_count;
				}
				echo esc_html( implode( ', ', $wpsf_bits ) );
				?>
			</td></tr>
			<?php endif; ?>
		</tbody>
	</table>
<?php endif; ?>

<h2><?php esc_html_e( 'Build history', 'wp-static-forge' ); ?></h2>
<table class="widefat striped">
	<thead>
		<tr>
			<th><?php esc_html_e( 'Build', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'Trigger', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'Finished', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'Pages', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'Assets', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'URL mode', 'wp-static-forge' ); ?></th>
			<th><?php esc_html_e( 'ZIP', 'wp-static-forge' ); ?></th>
		</tr>
	</thead>
	<tbody>
	<?php if ( empty( $history ) ) : ?>
		<tr><td colspan="8"><?php esc_html_e( 'No completed builds yet.', 'wp-static-forge' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $history as $wpsf_h ) : ?>
		<tr>
			<td><code><?php echo esc_html( $wpsf_h['id'] ); ?></code></td>
			<td><?php echo esc_html( $wpsf_h['status'] ); ?><?php echo $wpsf_h['error'] ? '<br /><span class="wpsf-error">' . esc_html( $wpsf_h['error'] ) . '</span>' : ''; ?></td>
			<td><?php echo esc_html( $wpsf_h['trigger'] ); ?></td>
			<td><?php echo esc_html( $wpsf_h['finished'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $wpsf_h['finished'] ) : '—' ); ?></td>
			<td><?php echo esc_html( (int) $wpsf_h['pages'] . ( $wpsf_h['failed'] ? ' (' . (int) $wpsf_h['failed'] . ' failed)' : '' ) ); ?></td>
			<td><?php echo esc_html( (int) $wpsf_h['assets'] ); ?></td>
			<td><?php echo esc_html( $wpsf_h['url_mode'] ); ?></td>
			<td>
			<?php if ( ! empty( $wpsf_h['zip'] ) && file_exists( $wpsf_h['zip'] ) ) : ?>
				<?php $wpsf_file = basename( $wpsf_h['zip'] ); ?>
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wpsf_download_zip&file=' . rawurlencode( $wpsf_file ) ), 'wpsf_download_zip' ) ); ?>"><?php echo esc_html( size_format( $wpsf_h['zip_bytes'] ) ); ?></a>
				| <a class="wpsf-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wpsf_delete_build&file=' . rawurlencode( $wpsf_file ) ), 'wpsf_delete_build' ) ); ?>"><?php esc_html_e( 'Delete', 'wp-static-forge' ); ?></a>
			<?php else : ?>
				—
			<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php $wpsf_stats = Storage::stats( Storage::zip_dir() ); ?>
<p class="description"><?php echo esc_html( sprintf( /* translators: 1: count 2: size */ __( 'Stored archives: %1$d (%2$s)', 'wp-static-forge' ), $wpsf_stats['files'], size_format( $wpsf_stats['bytes'] ) ) ); ?></p>
