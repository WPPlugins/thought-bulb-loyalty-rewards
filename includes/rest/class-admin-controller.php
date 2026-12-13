<?php
/**
 * Admin REST API used by the React admin app: tblr/v1/admin/*
 *
 * Every route requires manage_woocommerce; core verifies X-WP-Nonce.
 *
 * @package TBLR
 */

namespace TBLR\Rest;

use TBLR\Data\Admin_Queries;
use TBLR\Data\Store;
use TBLR\Import\Manager;
use TBLR\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Admin controller.
 */
class Admin_Controller {

	const NS = 'tblr/v1';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Imports.
	 *
	 * @var Manager
	 */
	private $imports;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Store    $store    Store.
	 * @param Manager  $imports  Imports.
	 */
	public function __construct( Settings $settings, Store $store, Manager $imports ) {
		$this->settings = $settings;
		$this->store    = $store;
		$this->imports  = $imports;
	}

	/**
	 * Admin queries.
	 *
	 * @var Admin_Queries|null
	 */
	private $queries = null;

	/**
	 * Hooks. Also wires the settings, customers and gift card controllers.
	 */
	public function hooks() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );

		$controllers = array(
			new Settings_Controller( $this->queries(), $this->settings ),
			new Customers_Controller( $this->queries(), tblr()->rewards() ),
			new Gift_Cards_Controller( $this->queries(), tblr()->rewards() ),
		);
		foreach ( $controllers as $controller ) {
			add_action( 'rest_api_init', array( $controller, 'routes' ) );
		}

		// Keep the dashboard activity numbers fresh.
		foreach ( array( 'tblr_balance_changed', 'tblr_gift_card_balance_changed', 'tblr_gift_card_created' ) as $hook ) {
			add_action( $hook, array( Admin_Queries::class, 'flush_activity' ) );
		}
	}

	/**
	 * Admin queries (shared).
	 *
	 * @return Admin_Queries
	 */
	public function queries() {
		if ( null === $this->queries ) {
			$this->queries = new Admin_Queries();
		}
		return $this->queries;
	}

	/**
	 * Permission.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Routes.
	 */
	public function routes() {
		$perm = array( $this, 'can_manage' );

		register_rest_route(
			self::NS,
			'/admin/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stats' ),
				'permission_callback' => $perm,
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'default' => 30,
						'enum'    => Admin_Queries::RANGES,
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss' ),
				'permission_callback' => $perm,
				'args'                => array(
					'key' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/import/sources',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'sources' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/import/upload',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'upload' ),
				'permission_callback' => $perm,
			)
		);
		register_rest_route(
			self::NS,
			'/admin/import/jobs',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_job' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'last_job' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/import/jobs/(?P<id>[a-z0-9]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_job' ),
					'permission_callback' => $perm,
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'cancel_job' ),
					'permission_callback' => $perm,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/import/jobs/(?P<id>[a-z0-9]+)/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_job_now' ),
				'permission_callback' => $perm,
			)
		);
	}

	/**
	 * Dashboard numbers: outstanding balances, the period's activity and setup.
	 *
	 * @param WP_REST_Request $request Request (days: the period).
	 * @return \WP_REST_Response
	 */
	public function stats( WP_REST_Request $request ) {
		$days = (int) $request['days'];
		return rest_ensure_response(
			apply_filters(
				'tblr_admin_stats',
				array(
					'totals'   => $this->store->totals(),
					'activity' => $this->queries()->activity( $days ? $days : 30 ),
					'setup'    => $this->setup_steps(),
				)
			)
		);
	}

	/**
	 * Getting-started checklist: which steps are done.
	 *
	 * @return array<string,bool>
	 */
	private function setup_steps() {
		global $wpdb;
		$saved    = get_option( Settings::OPTION, array() );
		$s        = $this->settings;
		$bonus    = (int) $s->get( 'earn_signup_points' ) + (int) $s->get( 'earn_review_points' ) + (int) $s->get( 'earn_birthday_points' );
		$social   = array_merge( (array) $s->get( 'social_follow' ), (array) $s->get( 'social_share' ) );
		$ledger   = \TBLR\Install::tables()['ledger'];
		$imported = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE reason IN ('import','history') LIMIT 1", $ledger ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- own table.
		$emailed  = false;
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( is_object( $email ) && 'tblr_points_earned' === $email->id ) {
					$emailed = $email->is_enabled();
				}
			}
		}
		return array(
			// Saved by the merchant, not just the defaults.
			'earning'  => is_array( $saved ) && ( isset( $saved['earn_points_per_unit'] ) || isset( $saved['redeem_points_per_unit'] ) || isset( $saved['earn_enabled'] ) ),
			'bonus'    => $bonus > 0 || 'yes' === $s->get( 'referral_enabled' ) || ! empty( $social ),
			'launcher' => is_array( $saved ) && ( isset( $saved['widget_enabled'] ) || isset( $saved['my_account_enabled'] ) ) && ( 'yes' === $s->get( 'widget_enabled' ) || 'yes' === $s->get( 'my_account_enabled' ) ),
			'import'   => $imported,
			'email'    => $emailed,
		);
	}

	/**
	 * Notices and tips the current user dismissed.
	 *
	 * @return string[]
	 */
	public static function dismissed() {
		$keys = get_user_meta( get_current_user_id(), 'tblr_dismissed', true );
		return is_array( $keys ) ? array_values( array_map( 'sanitize_key', $keys ) ) : array();
	}

	/**
	 * Remember that the current user dismissed a notice (e.g. a Pro tip).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function dismiss( WP_REST_Request $request ) {
		$keys   = self::dismissed();
		$key    = substr( (string) $request['key'], 0, 40 );
		$keys[] = $key;
		$keys   = array_slice( array_values( array_unique( array_filter( $keys ) ) ), -50 );
		update_user_meta( get_current_user_id(), 'tblr_dismissed', $keys );
		return rest_ensure_response( array( 'dismissed' => $keys ) );
	}

	/**
	 * Import sources.
	 *
	 * @return \WP_REST_Response
	 */
	public function sources() {
		return rest_ensure_response(
			array(
				'sources' => $this->imports->describe_sources(),
				'fields'  => Manager::target_fields() + array( '_helpers' => Manager::helper_labels() ),
			)
		);
	}

	/**
	 * Upload a CSV or .xlsx file (multipart, field "file"). Returns headers, preview and a suggested mapping (plus the sheet used, for workbooks).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function upload( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		if ( empty( $files['file'] ) ) {
			return new WP_Error( 'tblr_upload', __( 'No file uploaded.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$source = $this->imports->source( sanitize_key( (string) $request->get_param( 'source' ) ) );
		$info   = $this->imports->accept_upload( $files['file'], $source );
		if ( is_wp_error( $info ) ) {
			$info->add_data( array( 'status' => 400 ) );
			return $info;
		}
		$entity = sanitize_key( (string) $request->get_param( 'entity' ) );
		if ( $source && 'config' !== $source->entity() ) {
			$entity = $source->entity();
		} elseif ( ! in_array( $entity, Manager::ENTITIES, true ) ) {
			$entity = $this->imports->guess_entity( $info['headers'] );
		}
		$info['entity']  = $entity;
		$info['mapping'] = $source ? $this->imports->suggest_mapping( $source, $info['headers'], $entity ) : array();
		return rest_ensure_response( $info );
	}

	/**
	 * Create job.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_job( WP_REST_Request $request ) {
		$job = $this->imports->create_job(
			array(
				'source'        => sanitize_key( (string) $request->get_param( 'source' ) ),
				'file'          => (string) $request->get_param( 'file' ),
				'delimiter'     => (string) $request->get_param( 'delimiter' ),
				'mapping'       => (array) $request->get_param( 'mapping' ),
				'config'        => (array) $request->get_param( 'config' ),
				'dry_run'       => (bool) $request->get_param( 'dryRun' ),
				'guests'        => (string) $request->get_param( 'guests' ),
				'rows_estimate' => (int) $request->get_param( 'rowsEstimate' ),
			)
		);
		if ( is_wp_error( $job ) ) {
			$job->add_data( array( 'status' => 400 ) );
			return $job;
		}
		// Kick off the first batch right away so small imports finish instantly.
		$this->imports->run_batch( $job['id'] );
		return rest_ensure_response( $this->imports->public_job( $this->imports->get_job( $job['id'] ) ) );
	}

	/**
	 * Most recent job (to resume the progress view after reload).
	 *
	 * @return \WP_REST_Response
	 */
	public function last_job() {
		$job = $this->imports->get_job( (string) get_option( 'tblr_last_import_job' ) );
		return rest_ensure_response( $job ? $this->imports->public_job( $job ) : null );
	}

	/**
	 * Job status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_job( WP_REST_Request $request ) {
		$job = $this->imports->get_job( (string) $request['id'] );
		if ( ! $job ) {
			return new WP_Error( 'tblr_not_found', __( 'Import not found.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->imports->public_job( $job ) );
	}

	/**
	 * Process a batch now (the UI calls this while open so imports don't wait for WP-Cron).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function run_job_now( WP_REST_Request $request ) {
		$this->imports->run_batch( (string) $request['id'] );
		return $this->get_job( $request );
	}

	/**
	 * Cancel.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function cancel_job( WP_REST_Request $request ) {
		return rest_ensure_response( array( 'cancelled' => $this->imports->cancel_job( (string) $request['id'] ) ) );
	}
}
