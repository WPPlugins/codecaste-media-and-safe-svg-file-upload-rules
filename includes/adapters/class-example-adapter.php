<?php
/**
 * Working Example Upload Adapter.
 *
 * Demonstrates how a third-party form plugin, membership system, or custom AJAX
 * upload endpoint can integrate with the Global Upload Policy Controller.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController\Adapters;

use GlobalUploadPolicyController\Decision;
use GlobalUploadPolicyController\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Class Example_Adapter
 */
class Example_Adapter implements Upload_Adapter_Interface {

	/**
	 * Upload validator instance.
	 *
	 * @var Upload_Validator
	 */
	private $validator;

	/**
	 * Constructor.
	 *
	 * @param Upload_Validator|null $validator Validator instance.
	 */
	public function __construct( ?Upload_Validator $validator = null ) {
		$this->validator = $validator ? $validator : new Upload_Validator();
	}

	/**
	 * Get adapter identifier.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'example_form_adapter';
	}

	/**
	 * Get adapter human-readable name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Example front-end form adapter', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Check if adapter is active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return true; // Active for testing and developer integration.
	}

	/**
	 * Register hook listeners.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'gupc_example_form_validate_file', array( $this, 'filter_validate_file' ), 10, 2 );
	}

	/**
	 * Evaluate the file context.
	 *
	 * @param array $file_context File attributes.
	 * @return Decision
	 */
	public function evaluate( array $file_context ) {
		return $this->validator->validate_file( $file_context, 'custom_adapter' );
	}

	/**
	 * Process and evaluate an upload file context.
	 *
	 * @param array $file_context File attributes.
	 * @return array array( 'success' => bool, 'error' => string|null, 'decision' => Decision )
	 */
	public function process_upload( array $file_context ) {
		$decision = $this->evaluate( $file_context );
		if ( ! $decision->is_allowed() ) {
			return array(
				'success'     => false,
				'error'       => $decision->get_message(),
				'reason_code' => $decision->get_reason_code(),
				'decision'    => $decision,
			);
		}
		return array(
			'success'  => true,
			'error'    => null,
			'decision' => $decision,
		);
	}

	/**
	 * Hook callback example.
	 *
	 * @param bool|array $pass         Previous pass status or file array.
	 * @param array      $file_context Upload file info.
	 * @return bool|array Returns file context if valid, or array with error if rejected.
	 */
	public function filter_validate_file( $pass, array $file_context ) {
		$decision = $this->evaluate( $file_context );
		if ( ! $decision->is_allowed() ) {
			return array(
				'valid'       => false,
				'error'       => $decision->get_message(),
				'reason_code' => $decision->get_reason_code(),
			);
		}
		return is_array( $pass ) ? $pass : array( 'valid' => true );
	}
}
