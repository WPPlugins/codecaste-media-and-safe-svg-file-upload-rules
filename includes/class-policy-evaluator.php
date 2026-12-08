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

			// SVG size is governed only by the SVG size setting, never by the global default limit.
			// An explicit block rule for the extension still wins.
			$svg_rule = $this->repository->find_by_extension( $extension );
			if ( $svg_rule && ! empty( $svg_rule['enabled'] ) && ! empty( $svg_rule['blocked'] ) ) {
				$msg = $this->msg_blocked( $file_info );
				return Decision::reject( Decision::REASON_EXTENSION_BLOCKED, $msg, $file_info, 0, $svg_rule['id'], $route );
			}

			return Decision::allow( $file_info, $svg_limit, 'rule_svg_size', $route, array( 'rule_type' => 'svg_size' ) );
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

			$resolution_decision = $this->check_resolution( $rule, $file_info, $tmp_name, $effective_limit, $route );
			if ( null !== $resolution_decision ) {
				return $resolution_decision;
			}

			return Decision::allow( $file_info, $effective_limit, $rule_id, $route, array( 'rule_type' => 'extension_override' ) );
		}

		// A rule without its own size limit can still restrict image resolution.
		if ( $rule && ! empty( $rule['enabled'] ) && empty( $rule['blocked'] ) ) {
			$resolution_decision = $this->check_resolution( $rule, $file_info, $tmp_name, 0, $route );
			if ( null !== $resolution_decision ) {
				return $resolution_decision;
			}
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
	 * Check an image against the rule's maximum width and height (in pixels).
	 *
	 * @param array  $rule            Extension rule.
	 * @param array  $file_info       File information array.
	 * @param string $tmp_name        Path to the uploaded file.
	 * @param int    $effective_limit Size limit in bytes (for the decision record).
	 * @param string $route           Upload route.
	 * @return Decision|null Rejection decision, or null when the image is within limits or cannot be measured.
	 */
	private function check_resolution( array $rule, array $file_info, $tmp_name, $effective_limit, $route ) {
		$max_width  = isset( $rule['max_width'] ) ? (int) $rule['max_width'] : 0;
		$max_height = isset( $rule['max_height'] ) ? (int) $rule['max_height'] : 0;
		if ( ( $max_width <= 0 && $max_height <= 0 ) || '' === $tmp_name || ! file_exists( $tmp_name ) || ! is_readable( $tmp_name ) ) {
			return null;
		}

		// Only raster images have pixel dimensions; anything else (SVG, PDF, video) is skipped.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- getimagesize() warns on non-image files.
		$dimensions = @getimagesize( $tmp_name );
		if ( ! is_array( $dimensions ) || empty( $dimensions[0] ) || empty( $dimensions[1] ) ) {
			return null;
		}

		$width  = (int) $dimensions[0];
		$height = (int) $dimensions[1];
		if ( ( $max_width > 0 && $width > $max_width ) || ( $max_height > 0 && $height > $max_height ) ) {
			$file_info['width']  = $width;
			$file_info['height'] = $height;
			return Decision::reject(
				Decision::REASON_RESOLUTION_EXCEEDED,
				$this->msg_resolution( $file_info, $max_width, $max_height ),
				$file_info,
				$effective_limit,
				isset( $rule['id'] ) ? $rule['id'] : null,
				$route,
				array(
					'image_width'  => $width,
					'image_height' => $height,
					'max_width'    => $max_width,
					'max_height'   => $max_height,
				)
			);
		}
		return null;
	}

	/**
	 * Message for an image whose resolution exceeds the rule.
	 *
	 * @param array $file_info  File information (extension, width, height).
	 * @param int   $max_width  Maximum width in pixels (0 = no limit).
	 * @param int   $max_height Maximum height in pixels (0 = no limit).
	 * @return string Rejection message.
	 */
	public function msg_resolution( array $file_info, $max_width, $max_height ) {
		$ext   = ! empty( $file_info['extension'] ) ? strtoupper( (string) $file_info['extension'] ) : '';
		$label = '' !== $ext ? sprintf( /* translators: %s: file extension, e.g. PNG */ __( '%s images', 'codecaste-media-and-safe-svg-file-upload-rules' ), $ext ) : __( 'this image type', 'codecaste-media-and-safe-svg-file-upload-rules' );

		if ( $max_width > 0 && $max_height > 0 ) {
			/* translators: 1: max width, 2: max height */
			$limit = sprintf( __( '%1$d × %2$d px', 'codecaste-media-and-safe-svg-file-upload-rules' ), (int) $max_width, (int) $max_height );
		} elseif ( $max_width > 0 ) {
			/* translators: %d: max width */
			$limit = sprintf( __( 'a width of %d px', 'codecaste-media-and-safe-svg-file-upload-rules' ), (int) $max_width );
		} else {
			/* translators: %d: max height */
			$limit = sprintf( __( 'a height of %d px', 'codecaste-media-and-safe-svg-file-upload-rules' ), (int) $max_height );
		}

		if ( ! empty( $file_info['width'] ) && ! empty( $file_info['height'] ) ) {
			return sprintf(
				/* translators: 1: image resolution, 2: maximum resolution, 3: file type label */
				__( 'Upload failed: the image resolution (%1$d × %2$d px) is larger than the maximum allowed for %4$s (%3$s). Please resize the image and try again.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				(int) $file_info['width'],
				(int) $file_info['height'],
				$limit,
				$label
			);
		}
		return sprintf(
			/* translators: 1: maximum resolution, 2: file type label */
			__( 'Upload failed: the image resolution is larger than the maximum allowed for %2$s (%1$s). Please resize the image and try again.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
			$limit,
			$label
		);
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
				__( 'Upload failed: the file size (%1$s) is larger than the %2$s limit set for %3$s. Please reduce the file size and try again.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				Settings::format_bytes( (int) $file_info['file_size'] ),
				Settings::format_bytes( (int) $limit ),
				$label
			);
		}
		return sprintf(
			/* translators: 1: maximum size, 2: file type label */
			__( 'Upload failed: the file is larger than the %1$s limit set for %2$s. Please reduce the file size and try again.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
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
