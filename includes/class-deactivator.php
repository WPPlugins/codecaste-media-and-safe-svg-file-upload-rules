<?php
/**
 * Plugin Deactivation Handler.
 *
 * Handles deactivation state cleanup without destroying settings or media.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Deactivator
 */
class Deactivator {

	/**
	 * Run deactivation logic.
	 *
	 * @return void
	 */
	public static function deactivate() {
		// Clean up temporary caches or transients if needed.
	}
}
