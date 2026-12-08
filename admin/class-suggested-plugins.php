<?php
/**
 * Suggested plugins shown on the "More Plugins" tab.
 *
 * To suggest another plugin later, add one more entry to get_suggestions().
 *
 * @package GlobalUploadPolicyController\Admin
 */

namespace GlobalUploadPolicyController\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Suggested_Plugins
 */
class Suggested_Plugins {

	/**
	 * Plugins to suggest. 'slug' must be the WordPress.org plugin slug.
	 *
	 * @return array[]
	 */
	public static function get_suggestions() {
		return array(
			array(
				'slug'        => 'codecaste-unused-media-usage-audit',
				'name'        => __( 'Unused Media Usage Audit by CodeCaste', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'description' => __( 'Find potentially unused files in your Media Library. Scans posts, custom fields, ACF, Elementor, WooCommerce and themes, then lets you review files before deleting them.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				// Icon loaded from the WordPress.org plugin assets. A file name inside admin/images/ also works.
				'icon'        => 'https://ps.w.org/codecaste-unused-media-usage-audit/assets/icon-256x256.png',
				'learn_more'  => 'https://wordpress.org/plugins/codecaste-unused-media-usage-audit/',
			),
		);
	}

	/**
	 * Icon URL: a full https URL as given, or the URL of a bundled file, or '' if the file is missing.
	 *
	 * @param string $file File name inside admin/images/.
	 * @return string
	 */
	public static function get_icon_url( $file ) {
		// Full URL (for example a WordPress.org plugin icon): use it as it is.
		if ( 0 === strpos( (string) $file, 'https://' ) ) {
			return esc_url_raw( $file );
		}
		$file = sanitize_file_name( (string) $file );
		if ( '' === $file || ! file_exists( GUPC_PLUGIN_DIR . 'admin/images/' . $file ) ) {
			return '';
		}
		return GUPC_PLUGIN_URL . 'admin/images/' . rawurlencode( $file );
	}

	/**
	 * Find the installed plugin file (e.g. "slug/slug.php") for a WordPress.org slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return string Plugin basename, or '' if not installed.
	 */
	public static function get_installed_file( $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $plugin_file ) {
			if ( 0 === strpos( $plugin_file, $slug . '/' ) ) {
				return $plugin_file;
			}
		}
		return '';
	}

	/**
	 * Render the suggestion cards.
	 *
	 * @return void
	 */
	public static function render() {
		$suggestions = self::get_suggestions();
		if ( empty( $suggestions ) ) {
			return;
		}
		$can_install  = current_user_can( 'install_plugins' );
		$can_activate = current_user_can( 'activate_plugins' );
		?>
		<p class="gupc-sub"><?php esc_html_e( 'Other free plugins from CodeCaste that work well with this one.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
		<div class="gupc-suggest-grid">
			<?php
			foreach ( $suggestions as $plugin ) :
				$installed_file = self::get_installed_file( $plugin['slug'] );
				$is_active      = '' !== $installed_file && is_plugin_active( $installed_file );
				$icon_url       = self::get_icon_url( $plugin['icon'] );
				?>
				<div class="gupc-card gupc-suggest-card" data-slug="<?php echo esc_attr( $plugin['slug'] ); ?>">
					<div class="gupc-suggest-logo">
						<?php if ( '' !== $icon_url ) : ?>
							<img src="<?php echo esc_url( $icon_url ); ?>" alt="<?php echo esc_attr( $plugin['name'] ); ?>" width="128" height="128" />
						<?php else : ?>
							<span class="dashicons dashicons-admin-plugins gupc-suggest-fallback" aria-hidden="true"></span>
						<?php endif; ?>
					</div>
					<h3><?php echo esc_html( $plugin['name'] ); ?></h3>
					<p><?php echo esc_html( $plugin['description'] ); ?></p>
					<div class="gupc-suggest-actions">
						<?php if ( $is_active ) : ?>
							<span class="gupc-suggest-active"><?php esc_html_e( 'Active', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
						<?php elseif ( '' !== $installed_file && $can_activate ) : ?>
							<a class="gupc-btn gupc-btn-primary" href="<?php echo esc_url( wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $installed_file ) ), 'activate-plugin_' . $installed_file ) ); ?>">
								<?php esc_html_e( 'Activate plugin', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
							</a>
						<?php elseif ( '' === $installed_file && $can_install ) : ?>
							<button type="button" class="gupc-btn gupc-btn-primary gupc-install-plugin" data-slug="<?php echo esc_attr( $plugin['slug'] ); ?>">
								<?php esc_html_e( 'Install plugin now', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
							</button>
						<?php endif; ?>
						<a class="gupc-suggest-learn" href="<?php echo esc_url( $plugin['learn_more'] ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Learn More', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
						</a>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
