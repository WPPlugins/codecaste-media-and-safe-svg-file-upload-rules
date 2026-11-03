<?php
/**
 * General Settings View.
 *
 * @package GlobalUploadPolicyController\Admin
 */

defined( 'ABSPATH' ) || exit;

use GlobalUploadPolicyController\Settings;

/**
 * Variables passed from Admin::render_admin_page.
 *
 * @var array  $settings   Settings array.
 * @var string $active_tab Active tab identifier.
 */
$gupc_settings     = isset( $settings ) && is_array( $settings ) ? $settings : Settings::get_all();
$gupc_active_tab   = isset( $active_tab ) ? (string) $active_tab : 'general';
$gupc_split_global = Settings::split_bytes( (int) $gupc_settings['global_max_size_bytes'] );
?>

<!-- PANEL 1: GENERAL -->
<section class="gupc-panel" id="p-general" role="tabpanel" aria-labelledby="t-general" <?php echo 'general' === $gupc_active_tab ? '' : 'hidden'; ?>>
	<form id="fGeneral" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="gupc_save_settings">
		<?php wp_nonce_field( 'gupc_save_settings_nonce' ); ?>

		<div class="gupc-card">
			<h2><?php esc_html_e( 'Enforcement', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h2>
			<p class="gupc-sub"><?php esc_html_e( 'Turn the policy engine on or off for the whole site.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
			<div class="gupc-row">
				<div>
					<b><?php esc_html_e( 'Enforce upload policies', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></b>
					<span class="gupc-row-desc"><?php esc_html_e( 'When off, WordPress uploads are allowed without any plugin checks.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
				</div>
				<label class="gupc-sw">
					<span class="gupc-sr"><?php esc_html_e( 'Enforce upload policies', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
					<input type="checkbox" id="enf" name="gupc_settings[enforcement_enabled]" value="1" <?php checked( ! empty( $gupc_settings['enforcement_enabled'] ) ); ?>>
					<i></i>
				</label>
			</div>
			<div class="gupc-row">
				<div>
					<b><?php esc_html_e( 'Also check uploads from other plugins', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></b>
					<span class="gupc-row-desc"><?php esc_html_e( 'Applies the same limits to file managers, form builders and other plugins that receive files through their own upload handlers.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
				</div>
				<label class="gupc-sw">
					<span class="gupc-sr"><?php esc_html_e( 'Also check uploads from other plugins', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
					<input type="checkbox" id="tpe" name="gupc_settings[third_party_enforcement]" value="1" <?php checked( ! isset( $gupc_settings['third_party_enforcement'] ) || ! empty( $gupc_settings['third_party_enforcement'] ) ); ?>>
					<i></i>
				</label>
			</div>
		</div>

		<div class="gupc-card">
			<h2><?php esc_html_e( 'Default size limit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h2>
			<p class="gupc-sub"><?php esc_html_e( 'The maximum upload size for every file type. Add an extension rule to give one type its own limit or block it.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>

			<div class="gupc-field">
				<label for="gv"><?php esc_html_e( 'Maximum file size', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
				<div class="gupc-size-group">
					<input type="number" id="gv" name="gupc_settings[global_size_val]" value="<?php echo esc_attr( $gupc_split_global['value'] ); ?>" step="0.01" min="0.01" max="102400" required inputmode="decimal">
					<select id="gu" name="gupc_settings[global_size_unit]" aria-label="<?php esc_attr_e( 'Unit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
						<option value="KB" <?php selected( 'KB', $gupc_split_global['unit'] ); ?>>KB</option>
						<option value="MB" <?php selected( 'MB', $gupc_split_global['unit'] ); ?>>MB</option>
						<option value="GB" <?php selected( 'GB', $gupc_split_global['unit'] ); ?>>GB</option>
					</select>
				</div>
				<p class="gupc-hint"><?php esc_html_e( 'Applies to every file type that has no extension rule.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
			</div>
		</div>

		<input type="hidden" name="gupc_tab" id="gupcTab" value="<?php echo esc_attr( $active_tab ); ?>">
	</form>
</section>
