<?php
/**
 * Public Developer Integration API.
 *
 * Provides functions and filter hooks for third-party plugin authors to evaluate file uploads
 * through the central policy engine before accepting files.
 *
 * @package GlobalUploadPolicyController
 */

defined( 'ABSPATH' ) || exit;

use GlobalUploadPolicyController\Decision;
use GlobalUploadPolicyController\Plugin;
use GlobalUploadPolicyController\Policy_Evaluator;
use GlobalUploadPolicyController\Policy_Repository;
use GlobalUploadPolicyController\Settings;

if ( ! function_exists( 'gupc_evaluate_upload' ) ) {
	/**
	 * Evaluates an upload file array against the central upload policy.
	 *
	 * Reuses the central policy repository, policy evaluator, file inspection,
	 * SVG safety checks, and standard audit logger.
	 *
	 * @param array  $file  Upload file array. Required keys: 'name'. Recommended: 'size', 'type', 'tmp_name'.
	 * @param string $route Route or source identifier (e.g. 'custom_form', 'api_endpoint').
	 * @return Decision Structured decision object with is_allowed(), get_reason_code(), get_message(), etc.
	 */
	function gupc_evaluate_upload( array $file, $route = 'custom_adapter' ) {
		/**
		 * Pre-evaluation filter to allow short-circuiting.
		 *
		 * @param Decision|null $override Return a Decision instance to override evaluation.
		 * @param array         $file     Upload file data.
		 * @param string        $route    Route name.
		 */
		$override = apply_filters( 'gupc_pre_evaluate_decision', null, $file, $route );
		if ( ! $override instanceof Decision ) {
			$override = apply_filters( 'gupc_pre_evaluate_upload', null, $file, $route );
		}
		if ( $override instanceof Decision ) {
			return $override;
		}

		$validator = Plugin::get_instance()->get_validator();
		$decision  = $validator->validate_file( $file, $route );

		/**
		 * Fires after an upload has been evaluated by the policy controller.
		 *
		 * @param Decision $decision Resulting decision.
		 * @param array    $file     Upload file data.
		 * @param string   $route    Route name.
		 */
		do_action( 'gupc_upload_evaluated', $decision, $file, $route );

		return $decision;
	}
}

if ( ! function_exists( 'gupc_is_upload_allowed' ) ) {
	/**
	 * Convenience boolean check for an upload file.
	 *
	 * @param array  $file  Upload file data.
	 * @param string $route Route name.
	 * @return bool True if allowed, false if rejected.
	 */
	function gupc_is_upload_allowed( array $file, $route = 'custom_adapter' ) {
		$decision = gupc_evaluate_upload( $file, $route );
		return $decision->is_allowed();
	}
}

if ( ! function_exists( 'gupc_get_effective_limit' ) ) {
	/**
	 * Gets the effective maximum size limit in bytes for a given extension or filename.
	 *
	 * Takes into account explicit rules, aliases, and the global default.
	 *
	 * @param string $filename_or_ext Filename (e.g. "photo.jpg") or extension (e.g. "jpg").
	 * @return int Effective limit in bytes, or 0 if blocked.
	 */
	function gupc_get_effective_limit( $filename_or_ext ) {
		$ext = Policy_Evaluator::extract_extension( $filename_or_ext );
		if ( '' === $ext ) {
			$ext = Policy_Repository::normalize_extension( $filename_or_ext );
		}

		$repo = Plugin::get_instance()->get_repository();
		$rule = $repo->find_by_extension( $ext );
		if ( $rule && ! empty( $rule['enabled'] ) ) {
			if ( ! empty( $rule['blocked'] ) ) {
				return 0; // Blocked.
			}
			if ( isset( $rule['max_size_bytes'] ) && (int) $rule['max_size_bytes'] > 0 ) {
				return (int) $rule['max_size_bytes'];
			}
		}

		// Fallback to global default.
		return (int) Settings::get( 'global_max_size_bytes', 5 * Settings::BYTES_PER_MB );
	}
}
