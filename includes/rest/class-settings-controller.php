<?php
/**
 * Settings REST: tblr/v1/admin/settings (free settings only; Pro has its own route).
 *
 * @package TBLR
 */

namespace TBLR\Rest;

use TBLR\Data\Admin_Queries;
use TBLR\Settings;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings controller.
 */
class Settings_Controller extends Abstract_Controller {

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Admin_Queries $queries  Queries.
	 * @param Settings      $settings Settings.
	 */
	public function __construct( Admin_Queries $queries, Settings $settings ) {
		parent::__construct( $queries );
		$this->settings = $settings;
	}

	/**
	 * Routes.
	 */
	public function routes() {
		register_rest_route(
			self::NS,
			'/admin/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
			)
		);
	}

	/**
	 * Current values plus defaults (for "reset" hints).
	 *
	 * @return \WP_REST_Response
	 */
	public function get() {
		return rest_ensure_response(
			array(
				'settings' => $this->settings->editable(),
				'defaults' => array_intersect_key( Settings::defaults(), Settings::schema() ),
			)
		);
	}

	/**
	 * Save. Accepts the changed keys as a JSON object (or form params).
	 * Values are sanitized and clamped by Settings::sanitize(); tiers and
	 * add-on keys stored in the same option are left untouched.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save( WP_REST_Request $request ) {
		$input = $request->get_json_params();
		if ( ! is_array( $input ) || ! $input ) {
			$input = $request->get_body_params();
		}
		if ( isset( $input['settings'] ) && is_array( $input['settings'] ) ) {
			$input = $input['settings'];
		}
		$this->settings->save( (array) $input );
		return $this->get();
	}
}
