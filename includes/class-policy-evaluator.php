<?php
/**
 * Central Upload Policy Evaluator.
 *
 * Implements deterministic policy evaluation, rule precedence, reason code assignment,
 * and custom error message formatting for all WordPress upload routes.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Policy_Evaluator
 */
class Policy_Evaluator {

	/**
	 * Policy repository instance.
	 *
	 * @var Policy_Repository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param Policy_Repository|null $repository Policy repository.
	 */
	public function __construct( ?Policy_Repository $repository = null ) {
		$this->repository = $repository ? $repository : new Policy_Repository();
	}

	/**
	 * Evaluate an upload request against configured policies.
	 *
	 * @param array  $file  Upload file array (name, size, type, tmp_name, error).
	 * @param string $route Upload route/source (e.g. 'media_library', 'rest_api', 'sideload').
	 * @return Decision Structured decision.
	 */
	public function evaluate( array $file, $route = 'unknown' ) {
		$enforcement_enabled = (bool) Settings::get( 'enforcement_enabled', true );
		if ( ! $enforcement_enabled ) {
			// Enforcement is disabled globally; SVG sanitisation is a security measure and still always runs.
			$off_ext = isset( $file['name'] ) ? self::extract_extension( $file['name'] ) : '';
			$off_typ = isset( $file['type'] ) ? (string) $file['type'] : '';
			if ( SVG_Security::is_svg( $off_ext, $off_typ ) ) {
				$off_tmp = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
				if ( ! SVG_Security::is_enabled() ) {
					return Decision::reject(
						Decision::REASON_SVG_DISABLED,
						$this->msg_svg_disabled(),
						array(
							'extension' => $off_ext,
							'file_type' => $off_typ,
						),
						0,
						'svg_disabled',
						$route
					);
				}
				$off_cap = (int) Settings::get( 'svg_max_size_bytes', Settings::BYTES_PER_MB );
				if ( '' !== $off_tmp && file_exists( $off_tmp ) && $off_cap > 0 && filesize( $off_tmp ) > $off_cap ) {
					return Decision::reject(
						Decision::REASON_FILE_TOO_LARGE,
						$this->msg_too_large( array( 'extension' => 'svg' ), $off_cap ),
						array(
							'extension' => $off_ext,
							'file_type' => $off_typ,
						),
						$off_cap,
						'rule_svg_size',
						$route
					);
				}
				if ( ! SVG_Security::is_sanitizer_ready() || ( '' !== $off_tmp && file_exists( $off_tmp ) && ! SVG_Security::sanitize_file( $off_tmp ) ) ) {
					return Decision::reject(
						Decision::REASON_SVG_SANITIZATION_FAILED,
						$this->msg_svg_unsafe(),
						array(
							'extension' => $off_ext,
							'file_type' => $off_typ,
						),
						0,
						'svg_hostile_markup',
						$route
					);
				}
			}
			return Decision::allow(
				array(
					'extension' => isset( $file['name'] ) ? self::extract_extension( $file['name'] ) : '',
					'file_type' => isset( $file['type'] ) ? $file['type'] : '',
					'file_size' => isset( $file['size'] ) ? (int) $file['size'] : 0,
				),
				0,
				'enforcement_disabled',
				$route,
				array( 'enforcement_enabled' => false )
			);
		}

		// 1. Initial Validation: Check for standard PHP upload errors
		if ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
			$php_error_code = (int) $file['error'];
			if ( UPLOAD_ERR_INI_SIZE === $php_error_code || UPLOAD_ERR_FORM_SIZE === $php_error_code ) {
				$msg = $this->msg_server_limit();
				return Decision::reject( Decision::REASON_SERVER_LIMIT_EXCEEDED, $msg, $file, 0, null, $route, array( 'php_error' => $php_error_code ) );
			}
			$msg = $this->msg_php_error( $php_error_code );
			return Decision::reject( Decision::REASON_INVALID_UPLOAD, $msg, $file, 0, null, $route, array( 'php_error' => $php_error_code ) );
		}

		$file_name = isset( $file['name'] ) ? sanitize_file_name( $file['name'] ) : '';
		$file_size = isset( $file['size'] ) ? max( 0, (int) $file['size'] ) : 0;
		$tmp_name  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';

		// Resolve size if size was omitted but file exists on disk.
		if ( 0 === $file_size && '' !== $tmp_name && file_exists( $tmp_name ) ) {
			$disk_size = filesize( $tmp_name );
			if ( false !== $disk_size ) {
				$file_size = (int) $disk_size;
			}
		}

		$extension = self::extract_extension( $file_name );
		$file_type = isset( $file['type'] ) ? (string) $file['type'] : '';

		$file_info = array(
			'file_name' => $file_name,
			'extension' => $extension,
			'file_type' => $file_type,
			'file_size' => $file_size,
		);

		// 2. Precedence Level 1: SVG Security Check.
		if ( SVG_Security::is_svg( $extension, $file_type ) ) {
			if ( ! SVG_Security::is_enabled() ) {
				$msg = $this->msg_svg_disabled();
				return Decision::reject( Decision::REASON_SVG_DISABLED, $msg, $file_info, 0, 'svg_disabled', $route );
			}

			if ( ! SVG_Security::is_sanitizer_ready() ) {
				$msg = $this->msg_svg_unavailable();
				return Decision::reject( Decision::REASON_SVG_SANITIZER_UNAVAILABLE, $msg, $file_info, 0, 'svg_sanitizer_missing', $route );
			}

			// Reject oversized SVGs before parsing them (protects memory) with the proper reason.
			$pre_limit = (int) Settings::get( 'svg_max_size_bytes', Settings::BYTES_PER_MB );
			if ( $pre_limit > 0 && $file_size > $pre_limit ) {
				$msg = $this->msg_too_large( $file_info, $pre_limit );
				return Decision::reject( Decision::REASON_FILE_TOO_LARGE, $msg, $file_info, $pre_limit, 'rule_svg_size', $route );
			}

			// Pre-storage sanitization check if tmp_name exists.
			if ( '' !== $tmp_name && file_exists( $tmp_name ) ) {
				$clean = SVG_Security::sanitize_file( $tmp_name );
				if ( ! $clean ) {
					$msg = $this->msg_svg_unsafe();
					return Decision::reject( Decision::REASON_SVG_SANITIZATION_FAILED, $msg, $file_info, 0, 'svg_hostile_markup', $route );
				}
				// Re-read file size after sanitization.
				$sanitized_size = filesize( $tmp_name );
				if ( false !== $sanitized_size ) {
					$file_size              = (int) $sanitized_size;
					$file_info['file_size'] = $file_size;
				}
			}

			// Apply specific SVG size limit.
			$svg_limit = (int) Settings::get( 'svg_max_size_bytes', Settings::BYTES_PER_MB );
			if ( $svg_limit > 0 && $file_size > $svg_limit ) {
				$msg = $this->msg_too_large( $file_info, $svg_limit );
				return Decision::reject( Decision::REASON_FILE_TOO_LARGE, $msg, $file_info, $svg_limit, 'rule_svg_size', $route );
			}
		}

		// 3. Precedence Level 2: Explicit Block Rule
		$rule = $this->repository->find_by_extension( $extension );

		if ( $rule && ! empty( $rule['enabled'] ) && ! empty( $rule['blocked'] ) ) {
			$msg = $this->msg_blocked( $file_info );
			return Decision::reject( Decision::REASON_EXTENSION_BLOCKED, $msg, $file_info, 0, $rule['id'], $route );
		}

		// 4. Precedence Level 3: Per-Extension Size Limit
		if ( $rule && ! empty( $rule['enabled'] ) && empty( $rule['blocked'] ) && isset( $rule['max_size_bytes'] ) && (int) $rule['max_size_bytes'] > 0 ) {
			$effective_limit = (int) $rule['max_size_bytes'];
			$rule_id         = $rule['id'];

			if ( $file_size > $effective_limit ) {
				$msg = $this->msg_too_large( $file_info, $effective_limit );
				return Decision::reject( Decision::REASON_FILE_TOO_LARGE, $msg, $file_info, $effective_limit, $rule_id, $route );
			}

			return Decision::allow( $file_info, $effective_limit, $rule_id, $route, array( 'rule_type' => 'extension_override' ) );
		}

		// 5. Precedence Level 4: Global Default Size Limit
		$global_limit = (int) Settings::get( 'global_max_size_bytes', 5 * Settings::BYTES_PER_MB );
		if ( $global_limit > 0 && $file_size > $global_limit ) {
			$msg = $this->msg_too_large( $file_info, $global_limit );
			return Decision::reject( Decision::REASON_FILE_TOO_LARGE, $msg, $file_info, $global_limit, 'global_default', $route );
		}

		return Decision::allow( $file_info, $global_limit, 'global_default', $route, array( 'rule_type' => 'global_default' ) );
	}

	/**
	 * Extract normalized extension from filename.
	 *
	 * @param string $file_name Filename.
	 * @return string Lowercase extension without dot.
	 */
	public static function extract_extension( $file_name ) {
		$clean = sanitize_file_name( (string) $file_name );
		$ext   = pathinfo( $clean, PATHINFO_EXTENSION );
		return Policy_Repository::normalize_extension( $ext );
	}

	/**
	 * Message for file exceeding its size limit.
	 *
	 * @param array $file_info File information array.
	 * @param int   $limit     Size limit in bytes.
	 * @return string Rejection message.
	 */
	public function msg_too_large( array $file_info, $limit ) {
		$ext   = ! empty( $file_info['extension'] ) ? strtoupper( (string) $file_info['extension'] ) : '';
		$label = '' !== $ext ? sprintf( /* translators: %s: file extension, e.g. PNG */ __( '%s files', 'codecaste-media-and-safe-svg-file-upload-rules' ), $ext ) : __( 'this file type', 'codecaste-media-and-safe-svg-file-upload-rules' );
		if ( isset( $file_info['file_size'] ) && (int) $file_info['file_size'] > 0 ) {
			return sprintf(
				/* translators: 1: file size, 2: maximum size, 3: file type label */
				__( 'The file size (%1$s) exceeds the maximum allowed size of %2$s for %3$s.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				Settings::format_bytes( (int) $file_info['file_size'] ),
				Settings::format_bytes( (int) $limit ),
				$label
			);
		}
		return sprintf(
			/* translators: 1: maximum size, 2: file type label */
			__( 'The file exceeds the maximum allowed size of %1$s for %2$s.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			Settings::format_bytes( (int) $limit ),
			$label
		);
	}

	/**
	 * Message for extension blocked by a rule.
	 *
	 * @param array $file_info File information array.
	 * @return string Rejection message.
	 */
	public function msg_blocked( array $file_info ) {
		$ext = isset( $file_info['extension'] ) ? (string) $file_info['extension'] : '';
		return sprintf(
			/* translators: %s: file extension */
			__( 'Files with the .%s extension are not permitted on this site.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			$ext
		);
	}

	/**
	 * Message for SVG uploads disabled.
	 *
	 * @return string Rejection message.
	 */
	public function msg_svg_disabled() {
		return __( 'SVG uploads are not enabled on this site.', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Message for SVG containing unsafe or hostile markup.
	 *
	 * @return string Rejection message.
	 */
	public function msg_svg_unsafe() {
		return __( 'This SVG contains unsafe content, such as scripts or external references, and was rejected.', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Message for SVG sanitizer unavailable on this server.
	 *
	 * @return string Rejection message.
	 */
	public function msg_svg_unavailable() {
		return __( 'SVG files cannot be uploaded because this server is unable to sanitize them safely.', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Message for upload exceeding the server maximum limit.
	 *
	 * @return string Rejection message.
	 */
	public function msg_server_limit() {
		return __( 'The file exceeds the maximum upload size allowed by the server.', 'codecaste-media-and-safe-svg-file-upload-rules' );
	}

	/**
	 * Message for PHP upload error.
	 *
	 * @param int $code PHP upload error code.
	 * @return string Rejection message.
	 */
	public function msg_php_error( $code ) {
		return sprintf(
			/* translators: %d: PHP upload error code */
			__( 'The upload could not be completed (error code %d). Please try again.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			(int) $code
		);
	}
}
