<?php
/**
 * File manager upload adapter (elFinder based plugins such as WP File Manager).
 *
 * File manager plugins receive uploads through their own AJAX connector and move the file
 * into place themselves, so the standard WordPress upload filters never run for them.
 * This adapter inspects those connector requests before the file manager sees them and
 * rejects any upload that breaks the configured policy.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController\Adapters;

use GlobalUploadPolicyController\Decision;
use GlobalUploadPolicyController\REST_Integration;
use GlobalUploadPolicyController\Upload_Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Class File_Manager_Adapter
 */
class File_Manager_Adapter implements Upload_Adapter_Interface {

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
		return 'file_manager_adapter';
	}

	/**
	 * Get adapter human-readable name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'File manager plugins (elFinder connector)', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Check if adapter is active. The hook only does work on matching AJAX requests, so it is always on.
	 *
	 * @return bool
	 */
	public function is_active() {
		return true;
	}

	/**
	 * Register hook listeners.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'maybe_block_upload' ), 0 );
	}

	/**
	 * Evaluate the file context.
	 *
	 * @param array $file_context File attributes.
	 * @return Decision
	 */
	public function evaluate( array $file_context ) {
		return $this->validator->validate_file( $file_context, 'file_manager' );
	}

	/**
	 * AJAX action names used by supported file manager connectors.
	 *
	 * @return string[]
	 */
	public static function get_ajax_actions() {
		/**
		 * Filters the admin-ajax actions treated as file manager connectors.
		 *
		 * @param string[] $actions Action names.
		 */
		$actions = apply_filters( 'gupc_file_manager_ajax_actions', array( 'mk_file_folder_manager' ) );
		return is_array( $actions ) ? array_map( 'strval', $actions ) : array();
	}

	/**
	 * Reject a file manager upload request that violates policy.
	 *
	 * @return void
	 */
	public function maybe_block_upload() {
		if ( ! function_exists( 'wp_doing_ajax' ) || ! wp_doing_ajax() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- Read-only inspection; the file manager verifies its own nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		$cmd    = isset( $_REQUEST['cmd'] ) ? sanitize_key( wp_unslash( $_REQUEST['cmd'] ) ) : '';
		// phpcs:enable

		if ( 'upload' !== $cmd || ! in_array( $action, self::get_ajax_actions(), true ) ) {
			return;
		}

		$error = $this->find_violation( $_FILES, $_POST ); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Inspection only; values are sanitized when validated.
		if ( null === $error ) {
			return;
		}

		wp_send_json( array( 'error' => $error ) );
	}

	/**
	 * Find the first policy violation in an upload request.
	 *
	 * @param array $files Raw $_FILES.
	 * @param array $post  Raw $_POST.
	 * @return string|null Error message, or null when everything is allowed.
	 */
	public function find_violation( array $files, array $post ) {
		// Chunked uploads: each request carries a slice, the total size is in "range" (start,length,total).
		$total_size = 0;
		if ( isset( $post['range'] ) && is_string( $post['range'] ) ) {
			$parts = explode( ',', wp_unslash( $post['range'] ) );
			if ( 3 === count( $parts ) ) {
				$total_size = (int) $parts[2];
			}
		}

		if ( isset( $files['upload'] ) && is_array( $files['upload'] ) ) {
			foreach ( REST_Integration::normalize_file_entries( $files['upload'] ) as $file ) {
				if ( '' === $file['name'] ) {
					continue;
				}
				$name = wp_unslash( $file['name'] );
				// Strip elFinder's chunk suffix, e.g. "video.mp4.0_5.part".
				$name = preg_replace( '/\.\d+_\d+\.part$/', '', $name );
				if ( $total_size > 0 ) {
					$file['size'] = $total_size;
				}
				$file['name'] = (string) $name;

				$decision = $this->evaluate( $file );
				if ( ! $decision->is_allowed() ) {
					return $decision->get_message();
				}
			}
		}

		// Uploads by URL: only the extension can be checked up front.
		if ( isset( $post['upload'] ) && is_array( $post['upload'] ) ) {
			foreach ( $post['upload'] as $url ) {
				if ( ! is_string( $url ) ) {
					continue;
				}
				$path = (string) wp_parse_url( wp_unslash( $url ), PHP_URL_PATH );
				$name = basename( $path );
				if ( '' === $name ) {
					continue;
				}
				$decision = $this->evaluate(
					array(
						'name'  => $name,
						'type'  => '',
						'size'  => 0,
						'error' => 0,
					)
				);
				if ( ! $decision->is_allowed() ) {
					return $decision->get_message();
				}
			}
		}

		return null;
	}
}
