<?php
/**
 * Core Plugin Orchestrator.
 *
 * Singleton that initializes and wires services, upload hooks, REST integration,
 * compatibility adapters, and administration interface.
 *
 * @package GlobalUploadPolicyController
 */

namespace GlobalUploadPolicyController;

use GlobalUploadPolicyController\Admin\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Plugin
 */
final class Plugin {

	/**
	 * Plugin singleton instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Policy repository instance.
	 *
	 * @var Policy_Repository
	 */
	private $repository;

	/**
	 * Policy evaluator instance.
	 *
	 * @var Policy_Evaluator
	 */
	private $evaluator;

	/**
	 * Upload validator instance.
	 *
	 * @var Upload_Validator
	 */
	private $validator;

	/**
	 * Upload hooks handler.
	 *
	 * @var Upload_Hooks
	 */
	private $upload_hooks;

	/**
	 * Request guard for third-party upload handlers.
	 *
	 * @var Request_Guard
	 */
	private $request_guard;

	/**
	 * REST API integration.
	 *
	 * @var REST_Integration
	 */
	private $rest_integration;

	/**
	 * Compatibility manager.
	 *
	 * @var Compatibility_Manager
	 */
	private $compatibility_manager;

	/**
	 * Admin controller.
	 *
	 * @var Admin|null
	 */
	private $admin = null;

	/**
	 * Get singleton instance.
	 *
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->repository            = new Policy_Repository();
		$this->evaluator             = new Policy_Evaluator( $this->repository );
		$this->validator             = new Upload_Validator( $this->evaluator );
		$this->upload_hooks          = new Upload_Hooks( $this->validator );
		$this->request_guard         = new Request_Guard( $this->validator );
		$this->rest_integration      = new REST_Integration( $this->validator );
		$this->compatibility_manager = new Compatibility_Manager();
	}

	/**
	 * Bootstraps the plugin lifecycle and hooks.
	 *
	 * @return void
	 */
	public function init() {
		// Register upload enforcement filters.
		$this->upload_hooks->register();

		// Guard uploads received by third-party plugins' own handlers.
		$this->request_guard->register();

		// Register REST media endpoint upload filters.
		$this->rest_integration->register();

		// Boot third-party compatibility adapters.
		$this->compatibility_manager->boot();

		// Initialize Admin Interface.
		if ( is_admin() ) {
			$this->admin = new Admin( $this->repository );
			$this->admin->init();
		}
	}

	/**
	 * Get policy repository instance.
	 *
	 * @return Policy_Repository
	 */
	public function get_repository() {
		return $this->repository;
	}

	/**
	 * Get policy evaluator instance.
	 *
	 * @return Policy_Evaluator
	 */
	public function get_evaluator() {
		return $this->evaluator;
	}

	/**
	 * Get upload validator instance.
	 *
	 * @return Upload_Validator
	 */
	public function get_validator() {
		return $this->validator;
	}

	/**
	 * Get upload hooks handler.
	 *
	 * @return Upload_Hooks
	 */
	public function get_upload_hooks() {
		return $this->upload_hooks;
	}

	/**
	 * Get REST integration instance.
	 *
	 * @return REST_Integration
	 */
	public function get_rest_integration() {
		return $this->rest_integration;
	}

	/**
	 * Get compatibility manager.
	 *
	 * @return Compatibility_Manager
	 */
	public function get_compatibility_manager() {
		return $this->compatibility_manager;
	}

	/**
	 * Get admin controller instance.
	 *
	 * @return Admin|null
	 */
	public function get_admin() {
		return $this->admin;
	}
}
