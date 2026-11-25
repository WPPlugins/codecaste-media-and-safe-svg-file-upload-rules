<?php
/**
 * Plugin Activation Handler.
 *
 * Checks system requirements and seeds default settings and extension rules.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Activator
 */
class Activator {

	/**
	 * Run activation logic.
	 *
	 * @return void
	 */
	public static function activate() {
		// 1. Validate PHP version requirement
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			deactivate_plugins( GUPC_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'Media and Safe SVG File Upload Rules by CodeCaste requires PHP 7.4 or higher.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				esc_html__( 'Plugin Activation Error', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				array( 'back_link' => true )
			);
		}

		// 2. Validate WordPress version requirement
		if ( isset( $GLOBALS['wp_version'] ) && version_compare( $GLOBALS['wp_version'], '6.0', '<' ) ) {
			deactivate_plugins( GUPC_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'Media and Safe SVG File Upload Rules by CodeCaste requires WordPress 6.0 or higher.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				esc_html__( 'Plugin Activation Error', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				array( 'back_link' => true )
			);
		}

		// 3. Seed default settings if not exists
		if ( false === get_option( Settings::OPTION_NAME ) ) {
			update_option( Settings::OPTION_NAME, Settings::defaults(), false );
		}

		// 4. Seed default rules if not exists
		if ( false === get_option( Policy_Repository::OPTION_RULES ) ) {
			update_option( Policy_Repository::OPTION_RULES, Policy_Repository::default_rules(), false );
		}
	}
}
