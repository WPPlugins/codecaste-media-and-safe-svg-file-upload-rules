<?php
/**
 * Upload Adapter Interface for Third-Party Integrations.
 *
 * Defines the contract that custom upload adapters must implement to route third-party
 * file uploads through the central Policy Engine.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController\Adapters;

use GlobalUploadPolicyController\Decision;

defined( 'ABSPATH' ) || exit;

/**
 * Interface Upload_Adapter_Interface
 */
interface Upload_Adapter_Interface {

	/**
	 * Unique identifier for the adapter.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Human-readable name of the integrated plugin or workflow.
	 *
	 * @return string
	 */
	public function get_name();

	/**
	 * Check if the target plugin or integration is active in the current environment.
	 *
	 * @return bool
	 */
	public function is_active();

	/**
	 * Register hooks required by this adapter to intercept uploads.
	 *
	 * @return void
	 */
	public function register();

	/**
	 * Evaluates an upload file array through the adapter and returns a Decision.
	 *
	 * @param array $file_context File attributes (name, type, size, tmp_name).
	 * @return Decision
	 */
	public function evaluate( array $file_context );
}
