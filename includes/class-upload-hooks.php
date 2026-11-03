<?php
/**
 * Standard WordPress Upload Hooks Integration.
 *
 * Enforces policies on standard WordPress upload workflows:
 * wp_handle_upload_prefilter and wp_handle_sideload_prefilter.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Upload_Hooks
 */
class Upload_Hooks {

	/**
	 * Upload validator instance.
	 *
	 * @var Upload_Validator
	 */
	private $validator;

	/**
	 * In-memory cache of already evaluated files in this request.
	 *
	 * @var array
	 */
	private $evaluated_files = array();

	/**
	 * Constructor.
	 *
	 * @param Upload_Validator|null $validator Validator instance.
	 */
	public function __construct( ?Upload_Validator $validator = null ) {
		$this->validator = $validator ? $validator : new Upload_Validator();
	}

	/**
	 * Register WordPress filters.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'filter_handle_upload' ), 10, 1 );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'filter_handle_sideload' ), 10, 1 );
		add_filter( 'wp_upload_bits', array( $this, 'filter_upload_bits' ), 10, 1 );
		// phpcs:ignore WordPressVIPMinimum.Hooks.RestrictedHooks.upload_mimes -- Safe: SVG uploads are sanitized pre-storage.
		add_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ), 10, 1 );
	}

	/**
	 * Prefilter handler for standard uploads (Media Library, form uploads).
	 *
	 * @param array $file File array: name, type, tmp_name, error, size.
	 * @return array File array (with $file['error'] set if rejected).
	 */
	public function filter_handle_upload( array $file ) {
		return $this->process_prefilter( $file, 'media_library' );
	}

	/**
	 * Alias for filter_handle_upload.
	 *
	 * @param array $file File array.
	 * @return array
	 */
	public function filter_upload( array $file ) {
		return $this->filter_handle_upload( $file );
	}

	/**
	 * Prefilter handler for sideloaded files (media_handle_sideload, importers).
	 *
	 * @param array $file File array: name, type, tmp_name, error, size.
	 * @return array File array (with $file['error'] set if rejected).
	 */
	public function filter_handle_sideload( array $file ) {
		return $this->process_prefilter( $file, 'sideload' );
	}

	/**
	 * Alias for filter_handle_sideload.
	 *
	 * @param array $file File array.
	 * @return array
	 */
	public function filter_sideload( array $file ) {
		return $this->filter_handle_sideload( $file );
	}

	/**
	 * Processes prefilter execution safely.
	 *
	 * @param array  $file  Upload file array.
	 * @param string $route Route identifier.
	 * @return array
	 */
	private function process_prefilter( array $file, $route ) {
		// If already carrying an error from WordPress or a previous filter, don't overwrite.
		if ( ! empty( $file['error'] ) ) {
			return $file;
		}

		// Prevent duplicate processing of the same file within the same request.
		$file_fingerprint = self::fingerprint( $file );
		if ( isset( $this->evaluated_files[ $file_fingerprint ] ) ) {
			$previous_decision = $this->evaluated_files[ $file_fingerprint ];
			if ( ! $previous_decision->is_allowed() ) {
				$file['error'] = $previous_decision->get_message();
			}
			return $file;
		}

		$decision                                   = $this->validator->validate_file( $file, $route );
		$this->evaluated_files[ $file_fingerprint ] = $decision;

		if ( ! $decision->is_allowed() ) {
			$file['error'] = $decision->get_message();
		}

		return $file;
	}

	/**
	 * Enforces policy on wp_upload_bits() (XML-RPC uploads, importers, remote fetches).
	 *
	 * Core treats any non-array return value as an error message. SVG data cannot be sanitised in place here,
	 * so SVG is refused on this route.
	 *
	 * @param array $args Array with name, bits, time.
	 * @return array|string Original args when allowed, error string when rejected.
	 */
	public function filter_upload_bits( $args ) {
		if ( ! is_array( $args ) || ! isset( $args['name'] ) ) {
			return $args;
		}
		$bits      = isset( $args['bits'] ) ? (string) $args['bits'] : '';
		$extension = Policy_Evaluator::extract_extension( (string) $args['name'] );
		if ( SVG_Security::is_svg( $extension ) ) {
			return __( 'SVG files cannot be uploaded through this method.', 'codecaste-media-and-safe-svg-file-upload-rules' );
		}
		$decision = $this->validator->validate_file(
			array(
				'name'  => (string) $args['name'],
				'type'  => '',
				'size'  => strlen( $bits ),
				'error' => 0,
			),
			'upload_bits'
		);
		return $decision->is_allowed() ? $args : $decision->get_message();
	}

	/**
	 * Adjusts allowed upload MIME types to include SVG only when enabled and safe.
	 *
	 * @param array $mimes Existing allowed MIME types.
	 * @return array Modified MIME types.
	 */
	public function filter_upload_mimes( array $mimes ) {
		if ( SVG_Security::is_enabled() && SVG_Security::is_sanitizer_ready() ) {
			$mimes['svg']  = 'image/svg+xml';
			$mimes['svgz'] = 'image/svg+xml';
		} else {
			// Explicitly remove SVG if disabled by policy.
			unset( $mimes['svg'], $mimes['svgz'] );
		}
		return $mimes;
	}

	/**
	 * Generates a fingerprint for duplicate check.
	 *
	 * @param array $file File array.
	 * @return string
	 */
	private static function fingerprint( array $file ) {
		$name     = isset( $file['name'] ) ? (string) $file['name'] : '';
		$tmp_name = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$size     = isset( $file['size'] ) ? (string) $file['size'] : '';
		return md5( $name . '|' . $tmp_name . '|' . $size );
	}
}
