<?php
/**
 * Admin Interface Controller.
 *
 * Manages admin menus, tab routing, asset enqueuing, and view rendering.
 *
 * @package GlobalUploadPolicyController\Admin
 */

namespace GlobalUploadPolicyController\Admin;

use GlobalUploadPolicyController\Policy_Repository;
use GlobalUploadPolicyController\Settings;
use GlobalUploadPolicyController\SVG_Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
class Admin {

	const MENU_SLUG = 'gupc-policies';

	/**
	 * Policy repository instance.
	 *
	 * @var Policy_Repository
	 */
	private $repository;

	/**
	 * Admin actions handler.
	 *
	 * @var Admin_Actions
	 */
	private $actions;

	/**
	 * Constructor.
	 *
	 * @param Policy_Repository $repository Policy repository.
	 */
	public function __construct( Policy_Repository $repository ) {
		$this->repository = $repository;
		$this->actions    = new Admin_Actions( $repository );
	}

	/**
	 * Initialize admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_menu', array( Menu_Folder::class, 'group_menus' ), 99999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'render_notices' ) );
		$this->actions->init();
	}

	/**
	 * Register the WordPress admin menu item.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Media upload restrictions', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			__( 'Media upload restrictions', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-upload',
			80
		);
	}

	/**
	 * Enqueue admin stylesheets and scripts only on plugin pages.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, self::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style(
			'gupc-admin-css',
			GUPC_PLUGIN_URL . 'admin/css/admin.css',
			array(),
			GUPC_VERSION
		);

		wp_enqueue_script(
			'gupc-admin-js',
			GUPC_PLUGIN_URL . 'admin/js/admin.js',
			array( 'updates' ),
			GUPC_VERSION,
			true
		);

		wp_localize_script(
			'gupc-admin-js',
			'gupcConfig',
			array(
				'adminPostUrl'      => esc_url( admin_url( 'admin-post.php' ) ),
				'ajaxUrl'           => esc_url( admin_url( 'admin-ajax.php' ) ),
				'ajaxNonce'         => wp_create_nonce( 'gupc_ajax_rules' ),
				'saveRuleNonce'     => wp_create_nonce( 'gupc_save_rule_nonce' ),
				'initialRules'      => $this->actions->rules_for_js(),
				'standardExts'      => Policy_Repository::standard_extensions(),
				'resolutionPresets' => Policy_Repository::resolution_presets(),
				'confirmDeleteRule' => __( 'The rule will be removed and the global default will apply.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'pluginInstalling'  => __( 'Installing...', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'pluginActivate'    => __( 'Activate plugin', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'pluginFailed'      => __( 'Install failed. Try again or install from Plugins > Add New.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'errorGeneric'      => __( 'An error occurred while processing your request.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			)
		);
	}

	/**
	 * Render administrative feedback notices.
	 *
	 * @return void
	 */
	public function render_notices() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! isset( $_GET['page'] ) || self::MENU_SLUG !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$msg = isset( $_GET['gupc_msg'] ) ? sanitize_key( $_GET['gupc_msg'] ) : '';
		// The "settings saved" confirmation is shown inline under the Save button instead.
		if ( '' === $msg || 'settings_saved' === $msg ) {
			return;
		}

		$messages = array(
			'settings_saved' => array( 'success', __( 'Settings saved successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'menus_separate' => array( 'success', __( 'CodeCaste plugins are now shown in their normal menu locations.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'menus_grouped'  => array( 'success', __( 'CodeCaste plugins are now grouped under the CodeCaste menu.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'rule_saved'     => array( 'success', __( 'Extension rule saved successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'rule_deleted'   => array( 'success', __( 'Extension rule deleted successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'rule_toggled'   => array( 'success', __( 'Rule status updated.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'rule_invalid'   => array( 'error', __( 'The rule was not saved. Pick an extension that has no rule yet, and set a size limit or block it.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
			'error'          => array( 'error', __( 'An error occurred while processing your request.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
		);

		if ( isset( $messages[ $msg ] ) ) {
			list( $type, $text ) = $messages[ $msg ];
			printf(
				'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
				esc_attr( $type ),
				esc_html( $text )
			);
		}
	}

	/**
	 * Render the redesigned single-view page with tabs.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'codecaste-media-and-safe-svg-file-upload-rules' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'general';
		if ( 'svg' === $active_tab ) {
			$active_tab = 'rules';
		}
		if ( ! in_array( $active_tab, array( 'general', 'rules', 'plugins' ), true ) ) {
			$active_tab = 'general';
		}

		$settings        = Settings::get_all();
		$rules           = $this->repository->get_all();
		$sanitizer_ready = SVG_Security::is_sanitizer_ready();
		$split_global    = Settings::split_bytes( (int) $settings['global_max_size_bytes'] );

		// Stat calculations.
		$enforcement_on = ! empty( $settings['enforcement_enabled'] );
		$active_rules   = 0;
		foreach ( $rules as $rule ) {
			if ( ! empty( $rule['enabled'] ) ) {
				++$active_rules;
			}
		}
		$total_rules       = count( $rules );
		$svg_enabled       = ! empty( $settings['svg_enabled'] );
		$default_limit_str = $split_global['value'] . ' ' . $split_global['unit'];

		?>
		<div id="gupc-app" data-active-tab="<?php echo esc_attr( $active_tab ); ?>">
			<div class="wrap gupc-wrap">
				<?php /* WordPress moves admin notices (from any plugin) to right after this marker, so they appear above the plugin header instead of inside it. */ ?>
				<hr class="wp-header-end">
				<header class="gupc-hdr">
					<div class="gupc-brand">
						<div class="gupc-logo" aria-hidden="true">
							<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<path d="M12 16V4M7 9l5-5 5 5M4 20h16"/>
							</svg>
						</div>
						<div>
							<h1><?php esc_html_e( 'Media and Safe SVG File Upload Rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h1>
							<p><?php esc_html_e( 'Central size limits, extension rules and SVG security.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
						</div>
					</div>
					<div class="gupc-hdr-r">
						<span class="gupc-pill <?php echo $enforcement_on ? '' : 'off'; ?>" id="statusPill">
							<i></i><span id="statusTxt"><?php echo $enforcement_on ? esc_html__( 'Enforcement on', 'codecaste-media-and-safe-svg-file-upload-rules' ) : esc_html__( 'Enforcement off', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
						</span>
					</div>
				</header>

				<section class="gupc-stats" aria-label="<?php esc_attr_e( 'Policy summary', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
					<div class="gupc-stat">
						<small><?php esc_html_e( 'Default limit', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></small>
						<b id="stLimit"><?php echo esc_html( $default_limit_str ); ?></b>
					</div>
					<div class="gupc-stat">
						<small><?php esc_html_e( 'Active rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></small>
						<b id="stRules"><?php echo (int) $active_rules; ?></b>
					</div>
					<div class="gupc-stat">
						<small><?php esc_html_e( 'SVG uploads', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></small>
						<b id="stSvg"><?php echo $svg_enabled ? esc_html__( 'On', 'codecaste-media-and-safe-svg-file-upload-rules' ) : esc_html__( 'Off', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></b>
					</div>
				</section>

				<nav class="gupc-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Settings sections', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>">
					<button class="gupc-tab" role="tab" id="t-general" aria-controls="p-general" aria-selected="<?php echo 'general' === $active_tab ? 'true' : 'false'; ?>" tabindex="<?php echo 'general' === $active_tab ? '0' : '-1'; ?>">
						<?php esc_html_e( 'General', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
					</button>
					<button class="gupc-tab" role="tab" id="t-rules" aria-controls="p-rules" aria-selected="<?php echo 'rules' === $active_tab ? 'true' : 'false'; ?>" tabindex="<?php echo 'rules' === $active_tab ? '0' : '-1'; ?>">
						<?php esc_html_e( 'Extension rules', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?> <span class="gupc-cnt" id="ruleCnt"><?php echo (int) $total_rules; ?></span>
					</button>
					<button class="gupc-tab" role="tab" id="t-plugins" aria-controls="p-plugins" aria-selected="<?php echo 'plugins' === $active_tab ? 'true' : 'false'; ?>" tabindex="<?php echo 'plugins' === $active_tab ? '0' : '-1'; ?>">
						<?php esc_html_e( 'More Plugins', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?>
					</button>
				</nav>

				<?php
				// Include panels.
				include GUPC_PLUGIN_DIR . 'admin/views/general-settings.php';
				include GUPC_PLUGIN_DIR . 'admin/views/extension-rules.php';
				include GUPC_PLUGIN_DIR . 'admin/views/more-plugins.php';
				?>
				<div class="gupc-savebar" id="gupcSavebar" <?php echo 'plugins' === $active_tab ? 'hidden' : ''; ?>>
					<span><?php esc_html_e( 'Changes to all settings apply site-wide after saving.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
					<button class="gupc-btn gupc-btn-primary" type="submit" form="fGeneral"><?php esc_html_e( 'Save settings', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></button>
				</div>
				<?php
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( isset( $_GET['gupc_msg'] ) && 'settings_saved' === sanitize_key( $_GET['gupc_msg'] ) ) :
					?>
					<div class="gupc-saved-msg" id="gupcSaved" role="status" aria-live="polite">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 13l4 4L19 7"/></svg>
						<span><?php esc_html_e( 'Settings saved successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></span>
					</div>
				<?php endif; ?>
			</div>

			<dialog id="gupc-dlg">
				<h3><?php esc_html_e( 'Delete this rule?', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></h3>
				<p id="dlgTxt"><?php esc_html_e( 'The rule will be removed and the global default will apply.', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></p>
				<div class="gupc-dlg-acts">
					<button class="gupc-btn" id="dNo" type="button"><?php esc_html_e( 'Cancel', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></button>
				<button class="gupc-btn gupc-btn-danger-solid" id="dYes" type="button"><?php esc_html_e( 'Delete', 'codecaste-media-and-safe-svg-file-upload-rules' ); ?></button>
				</div>
			</dialog>
			<div class="gupc-toast" id="toast" role="status" aria-live="polite"></div>
		</div>
		<?php
	}
}
