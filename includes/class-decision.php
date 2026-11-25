<?php
/**
 * Structured Decision Object.
 *
 * Value object returned by the centralized Policy Evaluator for every upload check.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

defined( 'ABSPATH' ) || exit;

/**
 * Class Decision
 */
final class Decision {

	/**
	 * Standard Reason Codes.
	 */
	const REASON_ALLOWED                   = 'upload_allowed';
	const REASON_INVALID_UPLOAD            = 'invalid_upload';
	const REASON_FILE_TYPE_DISALLOWED      = 'file_type_disallowed';
	const REASON_EXTENSION_BLOCKED         = 'extension_blocked';
	const REASON_FILE_TOO_LARGE            = 'file_too_large';
	const REASON_RESOLUTION_EXCEEDED       = 'resolution_exceeded';
	const REASON_SVG_DISABLED              = 'svg_uploads_disabled';
	const REASON_SVG_SANITIZATION_FAILED   = 'svg_sanitization_failed';
	const REASON_SVG_SANITIZER_UNAVAILABLE = 'svg_sanitizer_unavailable';
	const REASON_SERVER_LIMIT_EXCEEDED     = 'server_limit_exceeded';
	const REASON_ROUTE_NOT_VERIFIED        = 'route_not_verified';
	const REASON_SECURITY_VIOLATION        = 'security_violation';

	/**
	 * Whether upload is allowed.
	 *
	 * @var bool
	 */
	private $allowed;

	/**
	 * Decision reason code.
	 *
	 * @var string
	 */
	private $reason_code;

	/**
	 * User-facing decision message.
	 *
	 * @var string
	 */
	private $message;

	/**
	 * File extension.
	 *
	 * @var string
	 */
	private $extension;

	/**
	 * Detected MIME/file type.
	 *
	 * @var string
	 */
	private $file_type;

	/**
	 * File size in bytes.
	 *
	 * @var int
	 */
	private $file_size;

	/**
	 * Effective size limit in bytes.
	 *
	 * @var int
	 */
	private $effective_limit;

	/**
	 * Applied rule identifier.
	 *
	 * @var string|null
	 */
	private $rule_id;

	/**
	 * Upload route name.
	 *
	 * @var string
	 */
	private $route;

	/**
	 * Additional metadata attributes.
	 *
	 * @var array
	 */
	private $extra;

	/**
	 * Constructor.
	 *
	 * @param array $args Data attributes.
	 */
	public function __construct( array $args ) {
		$this->allowed         = ! empty( $args['allowed'] );
		$this->reason_code     = isset( $args['reason_code'] ) ? (string) $args['reason_code'] : self::REASON_ALLOWED;
		$this->message         = isset( $args['message'] ) ? (string) $args['message'] : '';
		$this->extension       = isset( $args['extension'] ) ? strtolower( trim( (string) $args['extension'], " \t\n\r\0\x0B." ) ) : '';
		$this->file_type       = isset( $args['file_type'] ) ? (string) $args['file_type'] : '';
		$this->file_size       = isset( $args['file_size'] ) ? max( 0, (int) $args['file_size'] ) : 0;
		$this->effective_limit = isset( $args['effective_limit'] ) ? max( 0, (int) $args['effective_limit'] ) : 0;
		$this->rule_id         = isset( $args['rule_id'] ) ? (string) $args['rule_id'] : null;
		$this->route           = isset( $args['route'] ) ? (string) $args['route'] : 'unknown';
		$this->extra           = isset( $args['extra'] ) && is_array( $args['extra'] ) ? $args['extra'] : array();
	}

	/**
	 * Create an ALLOW decision.
	 *
	 * @param array       $file_info       File attributes (extension, file_type, file_size).
	 * @param int         $effective_limit Effective limit in bytes.
	 * @param string|null $rule_id         Applied rule identifier.
	 * @param string      $route           Upload route/source.
	 * @param array       $extra           Additional metadata.
	 * @return self
	 */
	public static function allow( array $file_info, $effective_limit = 0, $rule_id = null, $route = 'unknown', array $extra = array() ) {
		return new self(
			array(
				'allowed'         => true,
				'reason_code'     => self::REASON_ALLOWED,
				'message'         => '',
				'extension'       => isset( $file_info['extension'] ) ? $file_info['extension'] : '',
				'file_type'       => isset( $file_info['file_type'] ) ? $file_info['file_type'] : '',
				'file_size'       => isset( $file_info['file_size'] ) ? (int) $file_info['file_size'] : 0,
				'effective_limit' => (int) $effective_limit,
				'rule_id'         => $rule_id,
				'route'           => $route,
				'extra'           => $extra,
			)
		);
	}

	/**
	 * Convenience alias for creating an ALLOW decision.
	 *
	 * @param int         $effective_limit Effective limit in bytes.
	 * @param string|null $rule_id         Applied rule identifier.
	 * @param string      $route           Upload route/source.
	 * @param array       $file_info       File attributes.
	 * @param array       $extra           Additional metadata.
	 * @return self
	 */
	public static function allowed( $effective_limit = 0, $rule_id = null, $route = 'unknown', array $file_info = array(), array $extra = array() ) {
		return self::allow( $file_info, $effective_limit, $rule_id, $route, $extra );
	}

	/**
	 * Create a REJECT decision.
	 *
	 * @param string      $reason_code     Reason code.
	 * @param string      $message         Human-readable error message.
	 * @param array       $file_info       File attributes.
	 * @param int         $effective_limit Effective limit in bytes.
	 * @param string|null $rule_id         Applied rule identifier.
	 * @param string      $route           Upload route/source.
	 * @param array       $extra           Additional metadata.
	 * @return self
	 */
	public static function reject( $reason_code, $message, array $file_info = array(), $effective_limit = 0, $rule_id = null, $route = 'unknown', array $extra = array() ) {
		return new self(
			array(
				'allowed'         => false,
				'reason_code'     => (string) $reason_code,
				'message'         => (string) $message,
				'extension'       => isset( $file_info['extension'] ) ? $file_info['extension'] : '',
				'file_type'       => isset( $file_info['file_type'] ) ? $file_info['file_type'] : '',
				'file_size'       => isset( $file_info['file_size'] ) ? (int) $file_info['file_size'] : 0,
				'effective_limit' => (int) $effective_limit,
				'rule_id'         => $rule_id,
				'route'           => $route,
				'extra'           => $extra,
			)
		);
	}

	/**
	 * Convenience alias for creating a REJECT decision.
	 *
	 * @param string      $reason_code     Reason code.
	 * @param string      $message         Human-readable error message.
	 * @param int         $effective_limit Effective limit in bytes.
	 * @param string|null $rule_id         Applied rule identifier.
	 * @param string      $route           Upload route/source.
	 * @param array       $file_info       File attributes.
	 * @param array       $extra           Additional metadata.
	 * @return self
	 */
	public static function rejected( $reason_code, $message, $effective_limit = 0, $rule_id = null, $route = 'unknown', array $file_info = array(), array $extra = array() ) {
		return self::reject( $reason_code, $message, $file_info, $effective_limit, $rule_id, $route, $extra );
	}

	/**
	 * Check if the upload was allowed.
	 *
	 * @return bool
	 */
	public function is_allowed() {
		return $this->allowed;
	}

	/**
	 * Get the reason code.
	 *
	 * @return string
	 */
	public function get_reason_code() {
		return $this->reason_code;
	}

	/**
	 * Get user-facing message.
	 *
	 * @return string
	 */
	public function get_message() {
		return $this->message;
	}

	/**
	 * Get file extension.
	 *
	 * @return string
	 */
	public function get_extension() {
		return $this->extension;
	}

	/**
	 * Get detected file type.
	 *
	 * @return string
	 */
	public function get_file_type() {
		return $this->file_type;
	}

	/**
	 * Get file size in bytes.
	 *
	 * @return int
	 */
	public function get_file_size() {
		return $this->file_size;
	}

	/**
	 * Get effective size limit in bytes.
	 *
	 * @return int
	 */
	public function get_effective_limit() {
		return $this->effective_limit;
	}

	/**
	 * Get applied rule ID.
	 *
	 * @return string|null
	 */
	public function get_rule_id() {
		return $this->rule_id;
	}

	/**
	 * Get applied rule ID (alias).
	 *
	 * @return string|null
	 */
	public function get_rule_applied() {
		return $this->rule_id;
	}

	/**
	 * Get upload route name.
	 *
	 * @return string
	 */
	public function get_route() {
		return $this->route;
	}

	/**
	 * Get extra attributes array.
	 *
	 * @return array
	 */
	public function get_extra() {
		return $this->extra;
	}

	/**
	 * Convert to array representation for logging / serialization.
	 *
	 * @return array
	 */
	public function to_array() {
		return array(
			'allowed'         => $this->allowed,
			'reason_code'     => $this->reason_code,
			'message'         => $this->message,
			'extension'       => $this->extension,
			'file_type'       => $this->file_type,
			'file_size'       => $this->file_size,
			'effective_limit' => $this->effective_limit,
			'rule_id'         => $this->rule_id,
			'route'           => $this->route,
			'extra'           => $this->extra,
		);
	}
}
