<?php
/**
 * Compatibility Manager.
 *
 * Discovers active upload-related plugins, coordinates compatibility adapters,
 * and boots verified integrations.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

use GlobalUploadPolicyController\Adapters\Upload_Adapter_Interface;
use GlobalUploadPolicyController\Adapters\Example_Adapter;
use GlobalUploadPolicyController\Adapters\File_Manager_Adapter;

defined( 'ABSPATH' ) || exit;

/**
 * Class Compatibility_Manager
 */
class Compatibility_Manager {

	/**
	 * Registered upload adapters.
	 *
	 * @var Upload_Adapter_Interface[]
	 */
	private $adapters = array();

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->register_builtin_adapters();
	}

	/**
	 * Register built-in adapters.
	 *
	 * @return void
	 */
	private function register_builtin_adapters() {
		$example = new Example_Adapter();
		$this->register_adapter( $example );
		$this->register_adapter( new File_Manager_Adapter() );
	}

	/**
	 * Register an adapter instance.
	 *
	 * @param Upload_Adapter_Interface $adapter Adapter instance.
	 * @return void
	 */
	public function register_adapter( Upload_Adapter_Interface $adapter ) {
		$this->adapters[ $adapter->get_id() ] = $adapter;
	}

	/**
	 * Boots all active registered adapters.
	 *
	 * @return void
	 */
	public function boot() {
		/**
		 * Allow third-party plugins to register custom adapters.
		 *
		 * @param Compatibility_Manager $this Compatibility manager instance.
		 */
		do_action( 'gupc_register_adapters', $this );

		foreach ( $this->adapters as $adapter ) {
			if ( $adapter->is_active() ) {
				$adapter->register();
			}
		}
	}

	/**
	 * Get all registered adapters.
	 *
	 * @return Upload_Adapter_Interface[]
	 */
	public function get_adapters() {
		return $this->adapters;
	}

	/**
	 * Get all registered adapters (alias for get_adapters).
	 *
	 * @return Upload_Adapter_Interface[]
	 */
	public function get_registered_adapters() {
		return $this->get_adapters();
	}

	/**
	 * Detect active third-party upload plugins in the current site.
	 *
	 * @return array Detected plugin statuses.
	 */
	public static function detect_plugins() {
		return array(
			'acf'         => class_exists( 'ACF' ) || defined( 'ACF_VERSION' ),
			'scf'         => class_exists( 'SCF' ) || defined( 'SCF_VERSION' ),
			'woocommerce' => class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' ),
			'wpforms'     => class_exists( 'WPForms' ) || function_exists( 'wpforms' ),
			'cf7'         => defined( 'WPCF7_VERSION' ),
		);
	}
}
