<?php
/**
 * Request Guard: policy enforcement for third-party upload handlers.
 *
 * Many plugins (file managers, form builders, page builders, membership and e-commerce plugins)
 * receive files through their own endpoints and never call the WordPress upload functions, so the
 * standard upload filters cannot see them. The guard inspects every incoming multipart request
 * (PHP's $_FILES) as early as possible and rejects the whole request when any file breaks policy.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

use GlobalUploadPolicyController\Adapters\File_Manager_Adapter;

defined( 'ABSPATH' ) || exit;

/**
 * Class Request_Guard
 */
class Request_Guard {

	/**
	 * File field names that core uses for non-media uploads (plugin/theme ZIPs, importers).
	 */
	const CORE_FIELDS = array( 'pluginzip', 'themezip', 'import', 'import_file' );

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
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'inspect_request' ), 1 );
	}

	/**
	 * Inspect the current request and stop it when an uploaded file is not allowed.
	 *
	 * @return void
	 */
	public function inspect_request() {
		// phpcs:disable WordPress.Security.NonceVerification -- This guard only inspects and may reject a request; it never acts on request data, and requests from other plugins carry their own nonces.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only.
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( (string) wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method || empty( $_FILES ) || ! is_array( $_FILES ) ) {
			return;
		}
		if ( ! Settings::get( 'third_party_enforcement', true ) ) {
			return;
		}
		if ( $this->should_skip_request() ) {
			return;
		}

		$message = $this->find_violation( $_FILES, $_REQUEST ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Inspection only; values are sanitized when validated.
		// phpcs:enable WordPress.Security.NonceVerification

		if ( null === $message ) {
			return;
		}

		$this->deny( $message );
	}

	/**
	 * Requests handled elsewhere or intentionally left alone.
	 *
	 * @return bool
	 */
	private function should_skip_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended,WordPress.Security.NonceVerification.Missing -- Read-only inspection.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		$cmd    = isset( $_REQUEST['cmd'] ) ? sanitize_key( wp_unslash( $_REQUEST['cmd'] ) ) : '';
		// phpcs:enable

		// Media Library / media modal uploads are checked by the wp_handle_upload_prefilter hook, which returns the
		// rejection message in a normal response the uploader can display. Rejecting here with HTTP 400 would make the
		// uploader show a generic "server cannot process the image" error instead of the real reason.
		if ( 'upload-attachment' === $action ) {
			return true;
		}

		// WordPress core: plugin/theme installation from ZIP and importers are not media uploads.
		if ( in_array( $action, array( 'upload-plugin', 'upload-theme' ), true ) ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only inspection.
		if ( is_admin() && isset( $_GET['import'] ) ) {
			return true;
		}

		// File manager connectors are handled (with chunk awareness) by the file manager adapter.
		if ( 'upload' === $cmd && in_array( $action, File_Manager_Adapter::get_ajax_actions(), true ) ) {
			return true;
		}

		/**
		 * Filters whether the request guard skips the current request.
		 *
		 * @param bool $skip Whether to skip. Default false.
		 */
		return (bool) apply_filters( 'gupc_skip_request_guard', false );
	}

	/**
	 * Find the first policy violation among uploaded files.
	 *
	 * @param array $files   Raw $_FILES.
	 * @param array $request Raw $_REQUEST (used for chunked-upload hints).
	 * @return string|null Error message or null if all files are allowed.
	 */
	public function find_violation( array $files, array $request = array() ) {
		/**
		 * Filters the file field names the request guard ignores.
		 *
		 * @param string[] $fields Field names.
		 */
		$skip_fields = (array) apply_filters( 'gupc_request_guard_skip_fields', self::CORE_FIELDS );

		// Chunked uploaders send slices named "blob" together with the real name and total size.
		$chunked    = isset( $request['chunks'] ) && (int) $request['chunks'] > 1;
		$real_name  = ( $chunked && isset( $request['name'] ) && is_string( $request['name'] ) ) ? sanitize_file_name( wp_unslash( $request['name'] ) ) : '';
		$total_size = isset( $request['dztotalfilesize'] ) ? (int) $request['dztotalfilesize'] : 0;

		foreach ( $files as $field => $entry ) {
			if ( in_array( (string) $field, $skip_fields, true ) || ! is_array( $entry ) ) {
				continue;
			}
			foreach ( self::flatten_entry( $entry ) as $file ) {
				if ( '' === $file['name'] || UPLOAD_ERR_NO_FILE === $file['error'] ) {
					continue;
				}
				// Slices of chunked uploads cannot be judged on their own.
				if ( preg_match( '/\.\d+_\d+\.part$/', $file['name'] ) ) {
					continue;
				}
				if ( '' !== $real_name ) {
					$file['name'] = $real_name;
				}
				if ( $total_size > 0 ) {
					$file['size'] = $total_size;
				}
				$decision = $this->validator->validate_file( $file, 'third_party_request' );
				if ( ! $decision->is_allowed() ) {
					return sprintf(
						/* translators: 1: file name, 2: reason */
						__( '%1$s: %2$s', 'codecaste-media-and-safe-svg-file-upload-rules' ),
						sanitize_file_name( wp_unslash( $file['name'] ) ),
						$decision->get_message()
					);
				}
			}
		}
		return null;
	}

	/**
	 * Flatten a $_FILES entry, including nested array-style fields, into single-file arrays.
	 *
	 * @param array $entry Raw $_FILES entry.
	 * @return array[] Files with name, type, tmp_name, error, size.
	 */
	public static function flatten_entry( array $entry ) {
		if ( ! isset( $entry['name'] ) ) {
			return array();
		}
		if ( ! is_array( $entry['name'] ) ) {
			return array(
				array(
					'name'     => (string) $entry['name'],
					'type'     => isset( $entry['type'] ) ? (string) $entry['type'] : '',
					'tmp_name' => isset( $entry['tmp_name'] ) ? (string) $entry['tmp_name'] : '',
					'error'    => isset( $entry['error'] ) ? (int) $entry['error'] : 0,
					'size'     => isset( $entry['size'] ) ? (int) $entry['size'] : 0,
				),
			);
		}
		$out = array();
		foreach ( array_keys( $entry['name'] ) as $key ) {
			$sub = array();
			foreach ( array( 'name', 'type', 'tmp_name', 'error', 'size' ) as $prop ) {
				if ( isset( $entry[ $prop ] ) && is_array( $entry[ $prop ] ) && array_key_exists( $key, $entry[ $prop ] ) ) {
					$sub[ $prop ] = $entry[ $prop ][ $key ];
				}
			}
			$out = array_merge( $out, self::flatten_entry( $sub ) );
		}
		return $out;
	}

	/**
	 * Stop the request with a rejection response suited to the request type.
	 *
	 * @param string $message Error message.
	 * @return void
	 */
	private function deny( $message ) {
		$is_json = wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( ! $is_json ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Header inspected, not output.
			$accept  = isset( $_SERVER['HTTP_ACCEPT'] ) ? (string) $_SERVER['HTTP_ACCEPT'] : '';
			$is_json = false !== stripos( $accept, 'application/json' ) && false === stripos( $accept, 'text/html' );
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Compared only.
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
		if ( ! $is_json && false !== strpos( $uri, '/wp-json/' ) ) {
			$is_json = true;
		}

		if ( $is_json ) {
			wp_send_json(
				array(
					'success' => false,
					'code'    => 'gupc_upload_rejected',
					'message' => $message,
					'error'   => $message,
					'data'    => array( 'message' => $message ),
				),
				400
			);
		}

		wp_die(
			esc_html( $message ),
			esc_html__( 'Upload rejected', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			array(
				'response'  => 400,
				'back_link' => true,
			)
		);
	}
}
