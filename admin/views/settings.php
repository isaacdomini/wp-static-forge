<?php
/**
 * Settings tab.
 *
 * @package WPStaticForge
 *
 * @var array $settings
 */

defined( 'ABSPATH' ) || exit;

use WPStaticForge\Admin\Admin_Page;
use WPStaticForge\Storage;

$wpsf_export_dir = Storage::export_dir( $settings );
$wpsf_cpts       = get_post_types( array( 'public' => true, '_builtin' => false ), 'objects' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpsf-settings">
	<input type="hidden" name="action" value="wpsf_save_settings" />
	<?php wp_nonce_field( 'wpsf_save_settings' ); ?>

	<h2><?php esc_html_e( 'Crawl scope', 'wp-static-forge' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Include', 'wp-static-forge' ); ?></th>
			<td>
				<?php
				$wpsf_includes = array(
					'include_posts'      => __( 'Posts', 'wp-static-forge' ),
					'include_pages'      => __( 'Pages', 'wp-static-forge' ),
					'include_cpts'       => __( 'Custom post types', 'wp-static-forge' ),
					'include_taxonomies' => __( 'Categories, tags & custom taxonomies', 'wp-static-forge' ),
					'include_archives'   => __( 'Post type archives, date archives & blog pagination', 'wp-static-forge' ),
					'include_authors'    => __( 'Author archives', 'wp-static-forge' ),
					'include_feeds'      => __( 'Feeds', 'wp-static-forge' ),
					'include_sitemap'    => __( 'XML sitemap (wp-sitemap.xml) and URLs listed in it', 'wp-static-forge' ),
					'follow_links'       => __( 'Follow internal links recursively', 'wp-static-forge' ),
					'include_assets'     => __( 'Download assets (CSS, JS, images, fonts, favicons, uploads)', 'wp-static-forge' ),
				);
				foreach ( $wpsf_includes as $wpsf_key => $wpsf_label ) {
					printf( '<label><input type="checkbox" name="%1$s" value="1" %2$s /> %3$s</label><br />', esc_attr( $wpsf_key ), checked( ! empty( $settings[ $wpsf_key ] ), true, false ), esc_html( $wpsf_label ) );
				}
				?>
			</td>
		</tr>
		<?php if ( $wpsf_cpts ) : ?>
		<tr>
			<th scope="row"><?php esc_html_e( 'Custom post types', 'wp-static-forge' ); ?></th>
			<td>
				<?php foreach ( $wpsf_cpts as $wpsf_pt ) : ?>
					<label><input type="checkbox" name="post_types[]" value="<?php echo esc_attr( $wpsf_pt->name ); ?>" <?php checked( empty( $settings['post_types'] ) || in_array( $wpsf_pt->name, (array) $settings['post_types'], true ) ); ?> /> <?php echo esc_html( $wpsf_pt->labels->singular_name ); ?></label><br />
				<?php endforeach; ?>
				<p class="description"><?php esc_html_e( 'Leave all checked to export every public custom post type.', 'wp-static-forge' ); ?></p>
			</td>
		</tr>
		<?php endif; ?>
		<tr>
			<th scope="row"><label for="wpsf-max-pages"><?php esc_html_e( 'Maximum pages', 'wp-static-forge' ); ?></label></th>
			<td><input type="number" id="wpsf-max-pages" name="max_pages" min="1" max="100000" value="<?php echo esc_attr( $settings['max_pages'] ); ?>" class="small-text" /></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-extra"><?php esc_html_e( 'Extra URLs', 'wp-static-forge' ); ?></label></th>
			<td><textarea id="wpsf-extra" name="extra_urls" rows="4" class="large-text code"><?php echo esc_textarea( $settings['extra_urls'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One URL or path per line to always include.', 'wp-static-forge' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-exclude"><?php esc_html_e( 'Exclude patterns', 'wp-static-forge' ); ?></label></th>
			<td><textarea id="wpsf-exclude" name="exclude_patterns" rows="6" class="large-text code"><?php echo esc_textarea( $settings['exclude_patterns'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'One per line. Substring match, wildcard (*) glob, or /regex/. Matched against path + query.', 'wp-static-forge' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-hosts"><?php esc_html_e( 'Additional asset hosts', 'wp-static-forge' ); ?></label></th>
			<td><textarea id="wpsf-hosts" name="asset_hosts" rows="2" class="large-text code"><?php echo esc_textarea( $settings['asset_hosts'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'CDN hostnames (one per line) whose assets should be downloaded into /_cdn/.', 'wp-static-forge' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'URL rewriting', 'wp-static-forge' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'URL mode', 'wp-static-forge' ); ?></th>
			<td>
				<?php
				$wpsf_modes = array(
					'relative' => __( 'Relative URLs (works anywhere, including file:// and subfolders)', 'wp-static-forge' ),
					'root'     => __( 'Root-relative URLs (/about/)', 'wp-static-forge' ),
					'absolute' => __( 'Custom destination base URL (GitHub Pages, Cloudflare Pages, S3, Netlify…)', 'wp-static-forge' ),
				);
				foreach ( $wpsf_modes as $wpsf_val => $wpsf_label ) {
					printf( '<label><input type="radio" name="url_mode" value="%1$s" %2$s /> %3$s</label><br />', esc_attr( $wpsf_val ), checked( $settings['url_mode'], $wpsf_val, false ), esc_html( $wpsf_label ) );
				}
				?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-base-url"><?php esc_html_e( 'Destination base URL', 'wp-static-forge' ); ?></label></th>
			<td><input type="text" id="wpsf-base-url" name="base_url" value="<?php echo esc_attr( $settings['base_url'] ); ?>" class="regular-text code" placeholder="https://username.github.io/repo" />
			<p class="description"><?php esc_html_e( 'Used by custom base URL mode. In root-relative mode, its path (e.g. /repo) is prefixed.', 'wp-static-forge' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Output', 'wp-static-forge' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Output mode', 'wp-static-forge' ); ?></th>
			<td>
				<?php
				Admin_Page::select(
					'output_mode',
					array(
						'directory' => __( 'Local directory', 'wp-static-forge' ),
						'zip'       => __( 'Downloadable ZIP only', 'wp-static-forge' ),
						'both'      => __( 'Local directory + ZIP', 'wp-static-forge' ),
					),
					$settings['output_mode']
				);
				?>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-output-dir"><?php esc_html_e( 'Output directory', 'wp-static-forge' ); ?></label></th>
			<td><input type="text" id="wpsf-output-dir" name="output_dir" value="<?php echo esc_attr( $settings['output_dir'] ); ?>" class="large-text code" placeholder="<?php echo esc_attr( Storage::default_export_dir() ); ?>" />
			<p class="description"><?php printf( esc_html__( 'Absolute path inside uploads or wp-content. Leave empty for default. Current: %s', 'wp-static-forge' ), '<code>' . esc_html( $wpsf_export_dir ) . '</code>' ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-batch"><?php esc_html_e( 'Batch size', 'wp-static-forge' ); ?></label></th>
			<td><input type="number" id="wpsf-batch" name="batch_size" min="1" max="100" value="<?php echo esc_attr( $settings['batch_size'] ); ?>" class="small-text" />
			<p class="description"><?php esc_html_e( 'Pages processed per request, so large sites do not time out.', 'wp-static-forge' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpsf-timeout"><?php esc_html_e( 'Request timeout (seconds)', 'wp-static-forge' ); ?></label></th>
			<td><input type="number" id="wpsf-timeout" name="request_timeout" min="5" max="120" value="<?php echo esc_attr( $settings['request_timeout'] ); ?>" class="small-text" /></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Background processing', 'wp-static-forge' ); ?></th>
			<td><label><input type="checkbox" name="use_cron" value="1" <?php checked( ! empty( $settings['use_cron'] ) ); ?> /> <?php esc_html_e( 'Continue builds with WP-Cron if the browser tab is closed', 'wp-static-forge' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Forms', 'wp-static-forge' ); ?></th>
			<td><label><input type="checkbox" name="keep_form_actions" value="1" <?php checked( ! empty( $settings['keep_form_actions'] ) ); ?> /> <?php esc_html_e( 'Do not rewrite form action URLs (e.g. when forms post to an external service)', 'wp-static-forge' ); ?></label></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Dynamic elements', 'wp-static-forge' ); ?></h2>
	<p><?php esc_html_e( 'Choose what happens to each type of dynamic element in the static export. "Capture" keeps the HTML exactly as rendered at generation time. "Leave blank" either empties the element (keeping its wrapper for layout) or removes it entirely. "Static placeholder" replaces the inner HTML with your own fallback.', 'wp-static-forge' ); ?></p>
	<table class="widefat striped wpsf-matrix">
		<thead>
			<tr>
				<th><?php esc_html_e( 'On', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Element type', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Mode', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'When blank', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Placeholder HTML', 'wp-static-forge' ); ?></th>
			</tr>
		</thead>
		<tbody>
		<?php foreach ( $presets as $wpsf_id => $wpsf_preset ) : ?>
			<?php $wpsf_conf = $settings['dynamic'][ $wpsf_id ]; ?>
			<tr>
				<td><input type="checkbox" name="dynamic[<?php echo esc_attr( $wpsf_id ); ?>][enabled]" value="1" <?php checked( ! empty( $wpsf_conf['enabled'] ) ); ?> /></td>
				<td>
					<strong><?php echo esc_html( $wpsf_preset['label'] ); ?></strong>
					<p class="description"><?php echo esc_html( $wpsf_preset['description'] ); ?></p>
					<code class="wpsf-selectors"><?php
					echo esc_html(
						implode(
							', ',
							array_map(
								static function ( $s ) {
									return ( 'xpath' === $s['type'] ? 'xpath: ' : '' ) . $s['selector'];
								},
								$wpsf_preset['selectors']
							)
						)
					);
					?></code>
				</td>
				<td><?php Admin_Page::select( 'dynamic[' . $wpsf_id . '][mode]', Admin_Page::mode_options(), $wpsf_conf['mode'] ); ?></td>
				<td><?php Admin_Page::select( 'dynamic[' . $wpsf_id . '][blank]', Admin_Page::blank_options(), $wpsf_conf['blank'] ); ?></td>
				<td><textarea name="dynamic[<?php echo esc_attr( $wpsf_id ); ?>][placeholder]" rows="2" class="large-text code"><?php echo esc_textarea( $wpsf_conf['placeholder'] ); ?></textarea></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>

	<h3><?php esc_html_e( 'Custom selector rules', 'wp-static-forge' ); ?></h3>
	<p class="description"><?php esc_html_e( 'Applied after the presets. CSS selectors support tags, #id, .class, attributes, combinators (space, >, +, ~), groups and common pseudo-classes such as :not().', 'wp-static-forge' ); ?></p>
	<table class="widefat striped wpsf-custom" id="wpsf-custom-rules">
		<thead>
			<tr>
				<th><?php esc_html_e( 'On', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Type', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Selector / XPath', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Mode', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'When blank', 'wp-static-forge' ); ?></th>
				<th><?php esc_html_e( 'Placeholder HTML', 'wp-static-forge' ); ?></th>
				<th></th>
			</tr>
		</thead>
		<tbody>
		<?php
		$wpsf_custom   = (array) $settings['custom_rules'];
		$wpsf_custom[] = array(); // Empty template row.
		foreach ( $wpsf_custom as $wpsf_i => $wpsf_rule ) :
			$wpsf_rule = wp_parse_args(
				$wpsf_rule,
				array(
					'enabled'     => true,
					'type'        => 'css',
					'selector'    => '',
					'mode'        => 'blank',
					'blank'       => 'empty',
					'placeholder' => '',
				)
			);
			?>
			<tr>
				<td><input type="checkbox" name="custom_rules[<?php echo esc_attr( $wpsf_i ); ?>][enabled]" value="1" <?php checked( ! empty( $wpsf_rule['enabled'] ) ); ?> /></td>
				<td><?php Admin_Page::select( 'custom_rules[' . $wpsf_i . '][type]', array( 'css' => 'CSS', 'xpath' => 'XPath' ), $wpsf_rule['type'] ); ?></td>
				<td><input type="text" name="custom_rules[<?php echo esc_attr( $wpsf_i ); ?>][selector]" value="<?php echo esc_attr( $wpsf_rule['selector'] ); ?>" class="regular-text code" placeholder=".my-dynamic-widget" /></td>
				<td><?php Admin_Page::select( 'custom_rules[' . $wpsf_i . '][mode]', Admin_Page::mode_options(), $wpsf_rule['mode'] ); ?></td>
				<td><?php Admin_Page::select( 'custom_rules[' . $wpsf_i . '][blank]', Admin_Page::blank_options(), $wpsf_rule['blank'] ); ?></td>
				<td><input type="text" name="custom_rules[<?php echo esc_attr( $wpsf_i ); ?>][placeholder]" value="<?php echo esc_attr( $wpsf_rule['placeholder'] ); ?>" class="regular-text code" /></td>
				<td><button type="button" class="button-link-delete wpsf-remove-rule"><?php esc_html_e( 'Remove', 'wp-static-forge' ); ?></button></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<p><button type="button" class="button" id="wpsf-add-rule"><?php esc_html_e( 'Add rule', 'wp-static-forge' ); ?></button></p>

	<?php submit_button( __( 'Save settings', 'wp-static-forge' ) ); ?>
</form>
