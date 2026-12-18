<?php
/**
 * Admin Actions and Form Submissions Processor.
 *
 * Handles settings saves, rule updates, deletions, and toggles,
 * with strict capability checks and nonce verification.
 *
 * @package GlobalUploadPolicyController\Admin
 */

namespace GlobalUploadPolicyController\Admin;

use GlobalUploadPolicyController\Policy_Repository;
use GlobalUploadPolicyController\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Actions
 */
class Admin_Actions {

	/**
	 * Policy repository instance.
	 *
	 * @var Policy_Repository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param Policy_Repository $repository Policy repository.
	 */
	public function __construct( Policy_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Register POST/GET action hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_post_gupc_save_settings', array( $this, 'handle_save_settings' ) );
		add_action( 'admin_post_gupc_toggle_folder', array( $this, 'handle_toggle_folder' ) );
		add_action( 'admin_post_gupc_save_rule', array( $this, 'handle_save_rule' ) );
		add_action( 'admin_post_gupc_delete_rule', array( $this, 'handle_delete_rule' ) );
		add_action( 'admin_post_gupc_toggle_rule', array( $this, 'handle_toggle_rule' ) );

		// AJAX endpoints used by the Extension rules list so the page does not reload.
		add_action( 'wp_ajax_gupc_ajax_save_rule', array( $this, 'ajax_save_rule' ) );
		add_action( 'wp_ajax_gupc_ajax_toggle_rule', array( $this, 'ajax_toggle_rule' ) );
		add_action( 'wp_ajax_gupc_ajax_delete_rule', array( $this, 'ajax_delete_rule' ) );
	}

	/**
	 * Rules formatted for the admin JavaScript.
	 *
	 * @return array[]
	 */
	public function rules_for_js() {
		$rules_data = array();
		foreach ( $this->repository->get_all() as $r ) {
			$mb           = isset( $r['max_size_bytes'] ) ? round( (int) $r['max_size_bytes'] / Settings::BYTES_PER_MB, 4 ) : 0;
			$rules_data[] = array(
				'id'      => isset( $r['id'] ) ? $r['id'] : 'r_' . $r['extension'],
				'ext'     => isset( $r['extension'] ) ? $r['extension'] : '',
				'al'      => ! empty( $r['aliases'] ) && is_array( $r['aliases'] ) ? array_values( $r['aliases'] ) : array(),
				'mb'      => $mb,
				'w'       => isset( $r['max_width'] ) ? (int) $r['max_width'] : 0,
				'h'       => isset( $r['max_height'] ) ? (int) $r['max_height'] : 0,
				'blocked' => ! empty( $r['blocked'] ),
				'on'      => ! empty( $r['enabled'] ),
				'note'    => ! empty( $r['description'] ) ? $r['description'] : '',
			);
		}
		return $rules_data;
	}

	/**
	 * AJAX: save (edit) a rule.
	 *
	 * @return void
	 */
	public function ajax_save_rule() {
		$this->assert_ajax_authorized();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated in assert_ajax_authorized() and sanitized in Policy_Repository::save_rule().
		$raw_rule = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array();

		if ( false === $this->repository->save_rule( $raw_rule ) ) {
			wp_send_json_error(
				array( 'message' => __( 'The rule was not saved. Pick an extension that has no rule yet, and set a size limit or block it.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ),
				400
			);
		}

		wp_send_json_success(
			array(
				'message' => __( 'Extension rule saved successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'rules'   => $this->rules_for_js(),
			)
		);
	}

	/**
	 * AJAX: enable or disable a rule.
	 *
	 * @return void
	 */
	public function ajax_toggle_rule() {
		$this->assert_ajax_authorized();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_ajax_authorized().
		$rule_id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_ajax_authorized().
		$enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

		if ( ! $this->repository->toggle_rule( $rule_id, $enabled ) ) {
			wp_send_json_error( array( 'message' => __( 'An error occurred while processing your request.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Rule status updated.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'rules'   => $this->rules_for_js(),
			)
		);
	}

	/**
	 * AJAX: delete a rule.
	 *
	 * @return void
	 */
	public function ajax_delete_rule() {
		$this->assert_ajax_authorized();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_ajax_authorized().
		$rule_id = isset( $_POST['rule_id'] ) ? sanitize_key( wp_unslash( $_POST['rule_id'] ) ) : '';

		if ( ! $this->repository->delete_rule( $rule_id ) ) {
			wp_send_json_error( array( 'message' => __( 'An error occurred while processing your request.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ), 400 );
		}

		wp_send_json_success(
			array(
				'message' => __( 'Extension rule deleted successfully.', 'codecaste-media-and-safe-svg-file-upload-rules' ),
				'rules'   => $this->rules_for_js(),
			)
		);
	}

	/**
	 * Verify capability and AJAX nonce; sends a JSON error and stops on failure.
	 *
	 * @return void
	 */
	private function assert_ajax_authorized() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed: insufficient permissions.', 'codecaste-media-and-safe-svg-file-upload-rules' ) ), 403 );
		}
		if ( ! check_ajax_referer( 'gupc_ajax_rules', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed: invalid or expired security token (nonce).', 'codecaste-media-and-safe-svg-file-upload-rules' ) ), 403 );
		}
	}

	/**
	 * Handle saving General Settings form.
	 *
	 * @return void
	 */
	public function handle_save_settings() {
		$this->assert_authorized( 'gupc_save_settings_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated in assert_authorized() and sanitized by Settings::sanitize().
		$raw_data = isset( $_POST['gupc_settings'] ) && is_array( $_POST['gupc_settings'] ) ? wp_unslash( $_POST['gupc_settings'] ) : array();

		// Form checkbox normalization: unchecked boxes are not sent by browsers.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$is_submitted = isset( $_POST['gupc_settings'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$is_checked = ! empty( $_POST['gupc_settings']['enforcement_enabled'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$svg_checked = ! empty( $_POST['gupc_settings']['svg_enabled'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$third_party_checked = ! empty( $_POST['gupc_settings']['third_party_enforcement'] );
		if ( $is_submitted ) {
			$raw_data['third_party_enforcement'] = $third_party_checked;
			$raw_data['enforcement_enabled']     = $is_checked;
			$raw_data['svg_enabled']             = $svg_checked;
		}

		Settings::save( $raw_data );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$tab = isset( $_POST['gupc_tab'] ) && 'rules' === $_POST['gupc_tab'] ? 'rules' : 'general';

		$redirect = add_query_arg(
			array(
				'page'     => Admin::MENU_SLUG,
				'tab'      => $tab,
				'gupc_msg' => 'settings_saved',
			),
			admin_url( 'admin.php' )
		);
		$this->redirect_and_exit( $redirect );
	}

	/**
	 * Autosave the "Separate Menus" switch on its own, without touching other settings.
	 *
	 * @return void
	 */
	public function handle_toggle_folder() {
		$this->assert_authorized( 'gupc_toggle_folder_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Validated in assert_authorized().
		$ungroup = ! empty( $_POST['ungroup_codecaste_menus'] ) && Menu_Folder::has_multiple_plugins();
		Settings::save( array( 'ungroup_codecaste_menus' => $ungroup ) );

		$redirect = add_query_arg(
			array(
				'page'     => Admin::MENU_SLUG,
				'tab'      => 'general',
				'gupc_msg' => $ungroup ? 'menus_separate' : 'menus_grouped',
			),
			admin_url( 'admin.php' )
		);
		$this->redirect_and_exit( $redirect );
	}

	/**
	 * Handle saving or creating an Extension Rule.
	 *
	 * @return void
	 */
	public function handle_save_rule() {
		$this->assert_authorized( 'gupc_save_rule_nonce' );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated in assert_authorized() and sanitized in Policy_Repository::save_rule().
		$raw_rule = isset( $_POST['rule'] ) && is_array( $_POST['rule'] ) ? wp_unslash( $_POST['rule'] ) : array();

		$saved = $this->repository->save_rule( $raw_rule );
		$msg   = false !== $saved ? 'rule_saved' : 'rule_invalid';

		$redirect = add_query_arg(
			array(
				'page'     => Admin::MENU_SLUG,
				'tab'      => 'rules',
				'gupc_msg' => $msg,
			),
			admin_url( 'admin.php' )
		);
		$this->redirect_and_exit( $redirect );
	}

	/**
	 * Handle deleting an Extension Rule.
	 *
	 * @return void
	 */
	public function handle_delete_rule() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rule_id = isset( $_GET['rule_id'] ) ? sanitize_key( $_GET['rule_id'] ) : '';
		$this->assert_authorized( 'gupc_delete_rule_' . $rule_id, false );

		$deleted = $this->repository->delete_rule( $rule_id );
		$msg     = $deleted ? 'rule_deleted' : 'error';

		$redirect = add_query_arg(
			array(
				'page'     => Admin::MENU_SLUG,
				'tab'      => 'rules',
				'gupc_msg' => $msg,
			),
			admin_url( 'admin.php' )
		);
		$this->redirect_and_exit( $redirect );
	}

	/**
	 * Handle toggling rule active status.
	 *
	 * @return void
	 */
	public function handle_toggle_rule() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rule_id = isset( $_GET['rule_id'] ) ? sanitize_key( $_GET['rule_id'] ) : '';
		$this->assert_authorized( 'gupc_toggle_rule_' . $rule_id, false );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$enabled = ! empty( $_GET['enabled'] );
		$this->repository->toggle_rule( $rule_id, $enabled );

		$redirect = add_query_arg(
			array(
				'page'     => Admin::MENU_SLUG,
				'tab'      => 'rules',
				'gupc_msg' => 'rule_toggled',
			),
			admin_url( 'admin.php' )
		);
		$this->redirect_and_exit( $redirect );
	}

	/**
	 * Asserts permission and valid nonce.
	 *
	 * @param string $action Nonce action.
	 * @param bool   $is_post Whether submission was via POST.
	 * @return void
	 */
	private function assert_authorized( $action, $is_post = true ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Security check failed: insufficient permissions.', 'codecaste-media-and-safe-svg-file-upload-rules' ), 403 );
		}

		$nonce_field = '_wpnonce';
		$nonce       = '';
		if ( $is_post && isset( $_POST[ $nonce_field ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$nonce = sanitize_text_field( wp_unslash( $_POST[ $nonce_field ] ) );
		} elseif ( ! $is_post && isset( $_GET[ $nonce_field ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = sanitize_text_field( wp_unslash( $_GET[ $nonce_field ] ) );
		} elseif ( isset( $_REQUEST[ $nonce_field ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$nonce = sanitize_text_field( wp_unslash( $_REQUEST[ $nonce_field ] ) );
		}

		if ( ! wp_verify_nonce( $nonce, $action ) ) {
			wp_die( esc_html__( 'Security check failed: invalid or expired security token (nonce).', 'codecaste-media-and-safe-svg-file-upload-rules' ), 403 );
		}
	}

	/**
	 * Safe redirect and terminate request execution.
	 *
	 * @param string $url Redirect URL.
	 * @return void
	 */
	protected function redirect_and_exit( $url ) {
		// phpcs:ignore WordPressVIPMinimum.Security.ExitAfterRedirect.NoExit -- exit is executed immediately below except during automated tests.
		wp_safe_redirect( $url );
		if ( ! defined( 'GUPC_TESTING' ) || ! GUPC_TESTING ) {
			exit;
		}
	}
}
