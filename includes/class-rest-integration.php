<?php
/**
 * WordPress REST API Media Upload Integration.
 *
 * Intercepts authenticated POST /wp/v2/media requests, evaluates uploaded payloads
 * (both multipart/form-data and raw binary streams), and returns appropriate REST errors.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

use WP_Error;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Class REST_Integration
 */
class REST_Integration {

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
	 * Register REST API hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'rest_pre_dispatch', array( $this, 'filter_rest_pre_dispatch' ), 10, 3 );
	}

	/**
	 * Intercept and evaluate a REST upload request (alias for filter_rest_pre_dispatch).
	 *
	 * @param mixed           $result  Response to replace dispatch, or null to continue.
	 * @param \WP_REST_Server $server  Server instance.
	 * @param WP_REST_Request $request Dispatched request.
	 * @return mixed
	 */
	public function intercept_rest_upload( $result, $server, $request ) {
		return $this->filter_rest_pre_dispatch( $result, $server, $request );
	}

	/**
	 * Filter dispatched REST requests targeting /wp/v2/media.
	 *
	 * @param mixed           $result  Response to replace dispatch, or null to continue.
	 * @param \WP_REST_Server $server  Server instance.
	 * @param WP_REST_Request $request Dispatched request.
	 * @return mixed WP_Error if rejected, or original $result.
	 */
	public function filter_rest_pre_dispatch( $result, $server, $request ) {
		// Only intercept POST /wp/v2/media.
		if ( ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return $result;
		}

		// Only the "create attachment" route uploads a file; other routes (updates, edits, other plugins' /media-* routes) are not ours.
		if ( '/wp/v2/media' !== untrailingslashit( $request->get_route() ) ) {
			return $result;
		}

		// 1. Check permissions first (standard WP behavior: requires upload_files)
		if ( function_exists( 'current_user_can' ) && ! current_user_can( 'upload_files' ) ) {
			return new WP_Error(
				'rest_cannot_create',
				__( 'Sorry, you are not allowed to upload media as this user.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				array( 'status' => function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ? 401 : 403 )
			);
		}

		// 2. Extract uploaded files from $_FILES or request file params
		$files = $request->get_file_params();
		if ( ! empty( $files['file'] ) && is_array( $files['file'] ) ) {
			foreach ( self::normalize_file_entries( $files['file'] ) as $file_entry ) {
				$decision = $this->validator->validate_file( $file_entry, 'rest_api' );
				if ( ! $decision->is_allowed() ) {
					return new WP_Error(
						'rest_upload_rejected',
						$decision->get_message(),
						array(
							'status'          => 400,
							'reason_code'     => $decision->get_reason_code(),
							'effective_limit' => $decision->get_effective_limit(),
						)
					);
				}
			}
		}

		// 3. Check for raw body upload (Content-Disposition: attachment; filename="...")
		$content_disposition  = $request->get_header( 'content_disposition' );
		$disposition_filename = $content_disposition ? self::parse_disposition_filename( $content_disposition ) : '';
		if ( '' !== $disposition_filename ) {
			$raw_filename = sanitize_file_name( $disposition_filename );
			$raw_body     = $request->get_body();
			$body_size    = strlen( (string) $raw_body );
			if ( 0 === $body_size && null !== $request->get_header( 'content-length' ) ) {
				$body_size = (int) $request->get_header( 'content-length' );
			} elseif ( 0 === $body_size && null !== $request->get_header( 'content_length' ) ) {
				$body_size = (int) $request->get_header( 'content_length' );
			}
			$content_type = $request->get_header( 'content_type' );

			$file_context = array(
				'name'  => $raw_filename,
				'type'  => $content_type ? $content_type : '',
				'size'  => $body_size,
				'error' => UPLOAD_ERR_OK,
			);

			$decision = $this->validator->validate_file( $file_context, 'rest_api' );
			if ( ! $decision->is_allowed() ) {
				return new WP_Error(
					'rest_upload_rejected',
					$decision->get_message(),
					array(
						'status'          => 400,
						'reason_code'     => $decision->get_reason_code(),
						'effective_limit' => $decision->get_effective_limit(),
					)
				);
			}
		}

		return $result;
	}

	/**
	 * Extracts the filename from a Content-Disposition header, including the RFC 5987 `filename*=` form.
	 *
	 * @param string $header Header value.
	 * @return string Filename or empty string.
	 */
	public static function parse_disposition_filename( $header ) {
		if ( preg_match( "/filename\*\s*=\s*[^']*'[^']*'([^;]+)/i", $header, $m ) ) {
			return basename( str_replace( '\\', '/', rawurldecode( trim( $m[1], ' "' ) ) ) );
		}
		if ( preg_match( '/filename\s*=\s*"?([^";]+)"?/i', $header, $m ) ) {
			return basename( str_replace( '\\', '/', trim( $m[1] ) ) );
		}
		return '';
	}

	/**
	 * Converts a PHP array-style $_FILES entry (name[]=...) into a list of single-file entries.
	 *
	 * @param array $entry Raw entry.
	 * @return array[] List of file arrays.
	 */
	public static function normalize_file_entries( array $entry ) {
		if ( ! isset( $entry['name'] ) || ! is_array( $entry['name'] ) ) {
			return array( $entry );
		}
		$out = array();
		foreach ( array_keys( $entry['name'] ) as $i ) {
			$out[] = array(
				'name'     => isset( $entry['name'][ $i ] ) ? (string) $entry['name'][ $i ] : '',
				'type'     => isset( $entry['type'][ $i ] ) ? (string) $entry['type'][ $i ] : '',
				'tmp_name' => isset( $entry['tmp_name'][ $i ] ) ? (string) $entry['tmp_name'][ $i ] : '',
				'error'    => isset( $entry['error'][ $i ] ) ? (int) $entry['error'][ $i ] : 0,
				'size'     => isset( $entry['size'][ $i ] ) ? (int) $entry['size'][ $i ] : 0,
			);
		}
		return $out;
	}
}
