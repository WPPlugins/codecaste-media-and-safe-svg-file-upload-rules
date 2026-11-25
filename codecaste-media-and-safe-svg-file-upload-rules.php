<?php
/**
 * Plugin Name:       Media and Safe SVG File Upload Rules by CodeCaste
 * Plugin URI:        https://wordpress.org/plugins/codecaste-media-and-safe-svg-file-upload-rules/
 * Description:       Centralized file upload size limits, extension rules, and pre-storage security enforcement across WordPress upload workflows.
 * Version:           1.0.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            CodeCaste
 * Author URI:        https://codecaste.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       codecaste-media-and-safe-svg-file-upload-rules
 * Domain Path:       /languages
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

define( 'GUPC_VERSION', '1.0.1' );
define( 'GUPC_DB_VERSION', '1.0.0' );
define( 'GUPC_PLUGIN_FILE', __FILE__ );
define( 'GUPC_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GUPC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GUPC_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Autoloader for GlobalUploadPolicyController classes.
 *
 * @param string $class_name Class name.
 * @return void
 */
spl_autoload_register(
	function ( $class_name ) {
		$prefix = 'GlobalUploadPolicyController\\';
		$len    = strlen( $prefix );
		if ( 0 !== strncmp( $prefix, $class_name, $len ) ) {
			return;
		}

		$relative_class = substr( $class_name, $len );

		// 1. Admin classes (admin/class-*.php)
		if ( 0 === strncmp( $relative_class, 'Admin\\', 6 ) ) {
			$admin_class = substr( $relative_class, 6 );
			$file        = GUPC_PLUGIN_DIR . 'admin/class-' . strtolower( str_replace( '_', '-', $admin_class ) ) . '.php';
			if ( file_exists( $file ) ) {
				// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
				require_once $file;
			}
			return;
		}

		// 2. Adapters classes & interfaces (includes/adapters/)
		if ( 0 === strncmp( $relative_class, 'Adapters\\', 9 ) ) {
			$adapter_class = substr( $relative_class, 9 );
			$clean_name    = str_replace( array( 'Interface_', '_Interface' ), '', $adapter_class );
			$interface     = GUPC_PLUGIN_DIR . 'includes/adapters/interface-' . strtolower( str_replace( '_', '-', $clean_name ) ) . '.php';
			if ( file_exists( $interface ) ) {
				// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
				require_once $interface;
				return;
			}
			$file = GUPC_PLUGIN_DIR . 'includes/adapters/class-' . strtolower( str_replace( '_', '-', $adapter_class ) ) . '.php';
			if ( file_exists( $file ) ) {
				// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
				require_once $file;
			}
			return;
		}

		// 3. Includes classes & interfaces (includes/class-*.php or interface-*.php)
		$is_interface = ( 0 === strpos( $relative_class, 'Interface_' ) || substr( $relative_class, -10 ) === '_Interface' );
		$clean_name   = str_replace( array( 'Interface_', '_Interface' ), '', $relative_class );
		$prefix_tag   = $is_interface ? 'interface-' : 'class-';
		$file         = GUPC_PLUGIN_DIR . 'includes/' . $prefix_tag . strtolower( str_replace( '_', '-', $clean_name ) ) . '.php';
		if ( file_exists( $file ) ) {
			// phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable
			require_once $file;
		}
	}
);

// Load Developer API helper functions.
require_once GUPC_PLUGIN_DIR . 'includes/functions-api.php';

/**
 * Plugin activation hook.
 */
function gupc_activate() {
	Activator::activate();
}
register_activation_hook( __FILE__, __NAMESPACE__ . '\\gupc_activate' );

/**
 * Plugin deactivation hook.
 */
function gupc_deactivate() {
	Deactivator::deactivate();
}
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\gupc_deactivate' );

/**
 * Initialize the core plugin instance on plugins_loaded.
 */
function gupc_init() {
	Plugin::get_instance()->init();
}
add_action( 'plugins_loaded', __NAMESPACE__ . '\\gupc_init' );
