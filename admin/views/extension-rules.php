<?php
/**
 * Extension Rules and SVG Management View.
 *
 * @package GlobalUploadPolicyController\Admin
 */

defined( 'ABSPATH' ) || exit;

use GlobalUploadPolicyController\Policy_Repository;
use GlobalUploadPolicyController\Settings;

/**
 * Variables passed from Admin::render_admin_page.
 *
 * @var array  $settings        Settings array.
 * @var array  $rules           Rules array.
 * @var bool   $sanitizer_ready Whether SVG sanitizer is available.
 * @var string $active_tab      Active tab identifier.
 */
$gupc_settings        = isset( $settings ) && is_array( $settings ) ? $settings : Settings::get_all();
$gupc_rules           = isset( $rules ) && is_array( $rules ) ? $rules : array();
$gupc_sanitizer_ready = isset( $sanitizer_ready ) ? (bool) $sanitizer_ready : false;
$gupc_active_tab      = isset( $active_tab ) ? (string) $active_tab : 'general';

$gupc_svg_enabled    = ! empty( $gupc_settings['svg_enabled'] );
$gupc_svg_size_bytes = isset( $gupc_settings['svg_max_size_bytes'] ) ? (int) $gupc_settings['svg_max_size_bytes'] : 1048576;
$gupc_split_svg_size = Settings::split_bytes( $gupc_svg_size_bytes );
$gupc_existing_rules = array_keys( $gupc_rules );
?>

<!-- PANEL 2: RULES -->
<section class="gupc-panel" id="p-rules" role="tabpanel" aria-labelledby="t-rules" <?php echo 'rules' === $gupc_active_tab ? '' : 'hidden'; ?>>
		<div class="gupc-card">
		<h2><?php esc_html_e( 'SVG upload security', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h2>
		<p class="gupc-sub"><?php esc_html_e( 'SVGs can carry scripts. Each file is sanitized before it is stored, to prevent stored XSS and XXE attacks. WordPress blocks SVG by default.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
		
		<div class="gupc-banner <?php echo $gupc_sanitizer_ready ? 'gupc-banner-ok' : 'gupc-banner-warn'; ?>" id="bnr" role="status">
			<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
				<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/>
				<path d="M9 12l2 2 4-4"/>
			</svg>
			<div>
				<strong>
					<?php
					if ( $gupc_sanitizer_ready ) {
						esc_html_e( 'Sanitizer ready', 'codecaste-media-and-safe-svg-file-upload-rules' );
					} else {
						esc_html_e( 'PHP XML / DOM extension missing', 'codecaste-media-and-safe-svg-file-upload-rules' );
					}
					?>
				</strong>
				<p>
					<?php
					if ( $gupc_sanitizer_ready ) {
						esc_html_e( 'DOMDocument and libxml are available. Scripts, object tags and event handlers are stripped before saving.', 'codecaste-media-and-safe-svg-file-upload-rules' );
					} else {
						esc_html_e( 'Your PHP environment lacks DOMDocument or libxml. SVG uploads cannot be safely sanitized and will remain blocked regardless of settings.', 'codecaste-media-and-safe-svg-file-upload-rules' );
					}
					?>
				</p>
			</div>
		</div>

		<div class="gupc-row">
			<div>
				<b><?php esc_html_e( 'Allow SVG uploads', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></b>
				<span class="gupc-row-desc"><?php esc_html_e( 'Off by default. Malformed or unsafe SVGs are rejected.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
			</div>
			<label class="gupc-sw">
				<span class="gupc-sr"><?php esc_html_e( 'Allow SVG uploads', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
				<input form="fGeneral" type="checkbox" id="se" name="gupc_settings[svg_enabled]" value="1" <?php checked( $gupc_svg_enabled ); ?> <?php disabled( ! $gupc_sanitizer_ready ); ?>>
				<i></i>
			</label>
		</div>

		<div class="gupc-field gupc-field-svg-size <?php echo $gupc_svg_enabled ? '' : 'gupc-disabled'; ?>" id="svgSize">
			<label for="sv"><?php esc_html_e( 'SVG maximum size', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
			<div class="gupc-size-group">
				<input form="fGeneral" type="number" id="sv" name="gupc_settings[svg_size_val]" value="<?php echo esc_attr( $gupc_split_svg_size['value'] ); ?>" step="any" min="0.01" inputmode="decimal" <?php disabled( ! $gupc_svg_enabled ); ?>>
				<select form="fGeneral" id="su" name="gupc_settings[svg_size_unit]" aria-label="<?php esc_attr_e( 'Unit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" <?php disabled( ! $gupc_svg_enabled ); ?>>
					<option value="B" <?php selected( 'B', $gupc_split_svg_size['unit'] ); ?>><?php esc_html_e( 'Bytes', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
					<option value="KB" <?php selected( 'KB', $gupc_split_svg_size['unit'] ); ?>>KB</option>
					<option value="MB" <?php selected( 'MB', $gupc_split_svg_size['unit'] ); ?>>MB</option>
				</select>
			</div>
			<p class="gupc-hint" id="svgHint">
				<?php echo $gupc_svg_enabled ? esc_html__( 'Larger SVGs are rejected.', 'codecaste-media-and-safe-svg-file-upload-rules' ) : esc_html__( 'Turn on SVG uploads to set a limit.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
			</p>
		</div>
	</div>

	<div class="gupc-card">
		<h2><?php esc_html_e( 'Add extension rule', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h2>
		<p class="gupc-sub"><?php esc_html_e( 'Give one file type its own limit, or block it outright.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
		<form id="fAdd" class="gupc-grid2 gupc-add-grid" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="action" value="gupc_save_rule">
			<?php wp_nonce_field( 'gupc_save_rule_nonce' ); ?>

			<div>
				<label class="gupc-lbl" for="rx"><?php esc_html_e( 'File extension *', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
				<select id="rx" name="rule[extension]" required>
					<option value=""><?php esc_html_e( 'Select an extension…', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
					<?php foreach ( Policy_Repository::standard_extensions() as $gupc_group => $gupc_exts ) : ?>
						<optgroup label="<?php echo esc_attr( $gupc_group ); ?>">
							<?php foreach ( $gupc_exts as $gupc_ext ) : ?>
								<option value="<?php echo esc_attr( $gupc_ext ); ?>" <?php disabled( in_array( $gupc_ext, $gupc_existing_rules, true ) ); ?>>.<?php echo esc_html( $gupc_ext ); ?><?php echo in_array( $gupc_ext, $gupc_existing_rules, true ) ? ' ' . esc_html__( '(rule exists)', 'codecaste-media-and-safe-svg-file-upload-rules' ) : ''; ?></option>
							<?php endforeach; ?>
						</optgroup>
					<?php endforeach; ?>
				</select>
				<p class="gupc-hint"><?php esc_html_e( 'Choose the file type this rule applies to.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
			</div>

			<div id="addSize">
				<label class="gupc-lbl" for="rs"><?php esc_html_e( 'Maximum size', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
				<div class="gupc-size-group">
					<input type="number" id="rs" name="rule[size_value]" value="5" step="0.01" min="0.01" max="102400" inputmode="decimal" required>
					<select name="rule[size_unit]" id="ru" aria-label="<?php esc_attr_e( 'Unit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
						<option value="KB">KB</option>
						<option value="MB" selected>MB</option>
						<option value="GB">GB</option>
					</select>
				</div>
			</div>

			<div id="addRes">
				<label class="gupc-lbl" for="rr"><?php esc_html_e( 'Maximum resolution (images only)', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
				<select id="rr" class="gupc-res-select" name="rule[resolution]">
					<option value=""><?php esc_html_e( 'No resolution limit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
					<?php foreach ( Policy_Repository::resolution_presets() as $gupc_res_value => $gupc_res_label ) : ?>
						<option value="<?php echo esc_attr( $gupc_res_value ); ?>"><?php echo esc_html( $gupc_res_label ); ?></option>
					<?php endforeach; ?>
					<option value="custom"><?php esc_html_e( 'Custom…', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
				</select>
				<div class="gupc-size-group gupc-res-custom" id="resCustom" hidden>
					<input type="number" id="rw" name="rule[max_width]" step="1" min="1" max="100000" inputmode="numeric" placeholder="<?php esc_attr_e( 'Width (px)', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" aria-label="<?php esc_attr_e( 'Maximum width in pixels', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" disabled>
					<input type="number" id="rh" name="rule[max_height]" step="1" min="1" max="100000" inputmode="numeric" placeholder="<?php esc_attr_e( 'Height (px)', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" aria-label="<?php esc_attr_e( 'Maximum height in pixels', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" disabled>
				</div>
				<p class="gupc-hint"><?php esc_html_e( 'Larger images are rejected. Choose Custom to set your own width and height.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
			</div>

			<div class="gupc-row gupc-row-clean gupc-row-align-end">
				<div>
					<b><?php esc_html_e( 'Block this extension', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></b>
					<span class="gupc-row-desc"><?php esc_html_e( 'Always rejected, any size.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
				</div>
				<label class="gupc-sw">
					<span class="gupc-sr"><?php esc_html_e( 'Block this extension', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
					<input type="checkbox" id="rb" name="rule[blocked]" value="1">
					<i></i>
				</label>
			</div>

			<div class="gupc-full">
				<label class="gupc-lbl" for="rd"><?php esc_html_e( 'Note', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></label>
				<input type="text" id="rd" name="rule[description]" placeholder="<?php esc_attr_e( 'e.g. marketing photos', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
			</div>

			<div class="gupc-full">
				<button class="gupc-btn gupc-btn-primary" type="submit"><?php esc_html_e( 'Add rule', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></button>
			</div>
		</form>
	</div>

	<div class="gupc-card" id="rulesCard" hidden>
		<h2><?php esc_html_e( 'Configured rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h2>
		<p class="gupc-sub"><?php esc_html_e( 'Extensions without a rule use the global default.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
		<div class="gupc-tools">
			<input type="text" id="q" placeholder="<?php esc_attr_e( 'Search extension or note…', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>" aria-label="<?php esc_attr_e( 'Search rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
			<select id="flt" aria-label="<?php esc_attr_e( 'Filter rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
				<option value="all"><?php esc_html_e( 'All rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
				<option value="active"><?php esc_html_e( 'Active', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
				<option value="disabled"><?php esc_html_e( 'Disabled', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
				<option value="blocked"><?php esc_html_e( 'Blocked', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></option>
			</select>
		</div>
		<div class="gupc-list" id="list" role="list"></div>
	</div>

</section>
