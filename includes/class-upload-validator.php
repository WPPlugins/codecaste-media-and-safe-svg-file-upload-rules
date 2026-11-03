<?php
/**
 * File Inspector and Upload Validator.
 *
 * Verifies real file MIME types, inspects spoofed extensions, checks WordPress allowed
 * filetypes, and coordinates with the Policy Evaluator.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Upload_Validator
 */
class Upload_Validator {

	/**
	 * Policy evaluator instance.
	 *
	 * @var Policy_Evaluator
	 */
	private $evaluator;

	/**
	 * Constructor.
	 *
	 * @param Policy_Evaluator|null $evaluator Evaluator instance.
	 */
	public function __construct( ?Policy_Evaluator $evaluator = null ) {
		$this->evaluator = $evaluator ? $evaluator : new Policy_Evaluator();
	}

	/**
	 * Evaluates an upload file array (alias for validate_file).
	 *
	 * @param array  $file  Standard WordPress file array.
	 * @param string $route Route or source identifier.
	 * @return Decision
	 */
	public function evaluate( array $file, $route = 'unknown' ) {
		return $this->validate_file( $file, $route );
	}

	/**
	 * Validates an upload file array, runs policy evaluation, logs the decision,
	 * and returns the decision.
	 *
	 * @param array  $file  Standard WordPress file array (name, type, tmp_name, error, size).
	 * @param string $route Route or source identifier.
	 * @return Decision Evaluated decision.
	 */
	public function validate_file( array $file, $route = 'unknown' ) {
		// 1. Verify file presence & extract basic info.
		$file_name = isset( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '';
		$tmp_name  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$extension = Policy_Evaluator::extract_extension( $file_name );

		// 2. Detect real MIME type if file is on disk.
		$detected_mime = '';
		if ( '' !== $tmp_name && file_exists( $tmp_name ) && is_readable( $tmp_name ) ) {
			$detected_mime = self::detect_real_mime( $tmp_name );
		}

		// Use detected real MIME if available, otherwise browser reported type.
		$reported_type  = isset( $file['type'] ) ? (string) $file['type'] : '';
		$effective_mime = '' !== $detected_mime ? $detected_mime : $reported_type;

		// 3. Security Check: Detect executable or script content spoofing safe extensions.
		if ( '' !== $detected_mime && self::is_executable_or_script_mime( $detected_mime ) && ! in_array( $extension, array( 'php', 'exe', 'sh', 'bat' ), true ) ) {
			$msg      = __( 'The file contents do not match its extension, so the upload was rejected.', 'codecaste-media-and-safe-svg-file-upload-rules' );
			$decision = Decision::reject(
				Decision::REASON_SECURITY_VIOLATION,
				$msg,
				array(
					'file_name' => $file_name,
					'extension' => $extension,
					'file_type' => $detected_mime,
					'file_size' => isset( $file['size'] ) ? (int) $file['size'] : 0,
				),
				0,
				'spoof_detected',
				$route,
				array(
					'reported_type' => $reported_type,
					'detected_mime' => $detected_mime,
				)
			);
			return $decision;
		}

		// 4. Check WordPress allowed MIME types unless user has unfiltered_upload.
		if ( ! SVG_Security::is_svg( $extension, $effective_mime ) && function_exists( 'get_allowed_mime_types' ) && function_exists( 'current_user_can' ) && ! current_user_can( 'unfiltered_upload' ) ) {
			$allowed_mimes = get_allowed_mime_types();
			if ( ! self::is_mime_or_ext_allowed( $extension, $effective_mime, $allowed_mimes ) ) {
				$msg = sprintf(
					/* translators: %s: file type or extension */
					__( 'This file type (%s) is not permitted on this site.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
					'' !== $extension ? '.' . $extension : $effective_mime
				);
				$decision = Decision::reject(
					Decision::REASON_FILE_TYPE_DISALLOWED,
					$msg,
					array(
						'file_name' => $file_name,
						'extension' => $extension,
						'file_type' => $effective_mime,
						'file_size' => isset( $file['size'] ) ? (int) $file['size'] : 0,
					),
					0,
					'wp_disallowed_mime',
					$route
				);
				return $decision;
			}
		}

		// 5. Evaluate against Policy Engine
		return $this->evaluator->evaluate(
			array_merge(
				$file,
				array(
					'name' => $file_name,
					'type' => $effective_mime,
				)
			),
			$route
		);
	}

	/**
	 * Detects real MIME type from file content using finfo.
	 *
	 * @param string $file_path Path to file on disk.
	 * @return string MIME type or empty string if undetectable.
	 */
	public static function detect_real_mime( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return '';
		}

		if ( class_exists( '\finfo' ) ) {
			$finfo = new \finfo( FILEINFO_MIME_TYPE );
			$mime  = $finfo->file( $file_path );
			if ( is_string( $mime ) && '' !== $mime ) {
				return strtolower( trim( $mime ) );
			}
		}

		if ( function_exists( 'mime_content_type' ) ) {
			$mime = mime_content_type( $file_path );
			if ( is_string( $mime ) && '' !== $mime ) {
				return strtolower( trim( $mime ) );
			}
		}

		return '';
	}

	/**
	 * Checks if a detected MIME type indicates an executable or script.
	 *
	 * @param string $mime MIME type.
	 * @return bool
	 */
	public static function is_executable_or_script_mime( $mime ) {
		$dangerous = array(
			'application/x-msdownload',
			'application/x-msdos-program',
			'application/x-executable',
			'application/x-sharedlib',
			'application/x-dosexec',
			'text/x-php',
			'application/x-php',
			'text/x-python',
			'text/x-shellscript',
			'text/x-perl',
		);
		return in_array( strtolower( trim( $mime ) ), $dangerous, true );
	}

	/**
	 * Checks if extension and MIME type match the WordPress allowed list.
	 *
	 * @param string $extension     Extension without dot.
	 * @param string $mime_type     MIME type.
	 * @param array  $allowed_mimes Allowed MIME types map.
	 * @return bool
	 */
	public static function is_mime_or_ext_allowed( $extension, $mime_type, array $allowed_mimes ) {
		// If SVG is handled and enabled by our plugin, treat as allowed.
		if ( ( 'svg' === $extension || 'image/svg+xml' === $mime_type ) && SVG_Security::is_enabled() ) {
			return true;
		}

		foreach ( $allowed_mimes as $ext_preg => $mime_match ) {
			$exts = explode( '|', $ext_preg );
			if ( in_array( $extension, $exts, true ) ) {
				return true;
			}
		}
		return false;
	}
}
