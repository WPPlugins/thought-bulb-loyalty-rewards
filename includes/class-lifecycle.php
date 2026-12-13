<?php
/**
 * Opt-in setup emails (onboarding, setup guide, program milestones and, for stores switching from another app, migration reminders).
 *
 * Nothing leaves the site unless a store manager ticks the opt-in on the
 * Dashboard. After that, the admin's email address and a few import
 * milestones (never customer data) are posted to a Thought Bulb relay, which
 * passes them to Loops (loops.so) to send the emails. The plugin never holds
 * a Loops API key.
 *
 * Milestones are always recorded locally (so a merchant who opts in late is
 * not reminded about steps they already finished); they are only sent after
 * consent.
 *
 * Event names are prefixed `tblr_` because the Loops account is shared with
 * other Thought Bulb products (see docs/emails/README.md).
 *
 * Define TBLR_LIFECYCLE_ENDPOINT to point at another relay, or
 * TBLR_DISABLE_LIFECYCLE_EMAILS to hide the opt-in and never send anything.
 *
 * @package TBLR
 */

namespace TBLR;

use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lifecycle emails.
 */
class Lifecycle {

	const OPTION         = 'tblr_lifecycle';
	const SITE_ID_OPTION = 'tblr_lifecycle_site_id';
	const ENDPOINT       = 'https://thoughtbulb.dev/api/tblr/v1/lifecycle';
	const PRIVACY        = 'https://thoughtbulb.dev/privacy/';
	const TERMS          = 'https://thoughtbulb.dev/terms/';

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'tblr_import_finished', array( $this, 'import_finished' ) );
		add_action( 'tblr_settings_saved', array( $this, 'program_configured' ) );
		add_action( 'tblr_points_earned', array( $this, 'points_earned' ), 10, 4 );
		add_action( 'tblr_order_redeemed', array( $this, 'order_redeemed' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_updated' ) );
	}

	/**
	 * After an update, tell the relay once which version the site moved from
	 * and to (only with consent, like every event here).
	 */
	public static function maybe_updated() {
		$seen = (string) get_option( 'tblr_version_seen', '' );
		if ( TBLR_VERSION === $seen ) {
			return;
		}
		update_option( 'tblr_version_seen', TBLR_VERSION, false );
		if ( '' !== $seen ) {
			self::send(
				'tblr_plugin_updated',
				array(
					'from' => $seen,
					'to'   => TBLR_VERSION,
				)
			);
		}
	}

	/**
	 * Whether the feature is available on this site.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return ! ( defined( 'TBLR_DISABLE_LIFECYCLE_EMAILS' ) && TBLR_DISABLE_LIFECYCLE_EMAILS );
	}

	/**
	 * Relay URL.
	 *
	 * @return string
	 */
	public static function endpoint() {
		$url = defined( 'TBLR_LIFECYCLE_ENDPOINT' ) ? (string) TBLR_LIFECYCLE_ENDPOINT : self::ENDPOINT;
		/**
		 * Filter the relay URL setup-email events are posted to.
		 *
		 * @param string $url URL.
		 */
		return (string) apply_filters( 'tblr_lifecycle_endpoint', $url );
	}

	/**
	 * Stored state.
	 *
	 * @return array
	 */
	public static function state() {
		$state = get_option( self::OPTION, array() );
		return wp_parse_args(
			is_array( $state ) ? $state : array(),
			array(
				'consent'      => '',      // Empty until asked, then yes or no.
				'email'        => '',
				'path'         => '',      // new (starting a program) or migrating (switching from another app).
				'consented_at' => 0,
				'consented_by' => 0,
				'dismissed'    => false,
				'milestones'   => array(), // Milestone => timestamp, recorded locally either way.
				'imported'     => array(), // "source:entity" => timestamp of first real import.
				'sent'         => array(), // Event => timestamp, so each once-only event goes once.
			)
		);
	}

	/**
	 * Save state.
	 *
	 * @param array $state State.
	 */
	private static function save( array $state ) {
		update_option( self::OPTION, $state, false );
	}

	/**
	 * Whether a store manager agreed to setup emails.
	 *
	 * @return bool
	 */
	public static function subscribed() {
		$state = self::state();
		return self::enabled() && 'yes' === $state['consent'] && is_email( $state['email'] );
	}

	/**
	 * What the admin app needs.
	 *
	 * @return array
	 */
	public static function public_state() {
		$state = self::state();
		$user  = wp_get_current_user();
		return array(
			'enabled'     => self::enabled(),
			'subscribed'  => self::subscribed(),
			'dismissed'   => (bool) $state['dismissed'],
			'email'       => self::subscribed() ? $state['email'] : ( $user && $user->exists() ? $user->user_email : '' ),
			'path'        => (string) $state['path'],
			'privacyUrl'  => self::PRIVACY,
			'termsUrl'    => self::TERMS,
			'serviceHost' => (string) wp_parse_url( self::endpoint(), PHP_URL_HOST ),
		);
	}

	/**
	 * Activation: tell the relay the plugin is back (only if already subscribed).
	 */
	public static function activated() {
		$state = self::state();
		if ( empty( $state['milestones']['activated'] ) ) {
			$state['milestones']['activated'] = time();
			self::save( $state );
		}
		self::send( 'tblr_plugin_activated' );
	}

	/**
	 * Deactivation: stops reminder sequences on the Loops side.
	 */
	public static function deactivated() {
		self::send( 'tblr_plugin_deactivated' );
	}

	/**
	 * Record a program milestone once and send its event.
	 *
	 * @param string $milestone Milestone key.
	 * @param string $event     Event name.
	 */
	private static function milestone( $milestone, $event ) {
		$state = self::state();
		if ( ! empty( $state['milestones'][ $milestone ] ) ) {
			return;
		}
		$state['milestones'][ $milestone ] = time();
		self::save( $state );
		self::send( $event, array(), true );
	}

	/**
	 * First save of the program settings.
	 */
	public function program_configured() {
		self::milestone( 'configured', 'tblr_program_configured' );
	}

	/**
	 * First points a customer earned on an order.
	 *
	 * @param int    $account_id Account.
	 * @param int    $points     Points.
	 * @param string $reason     Reason.
	 * @param int    $order_id   Order.
	 */
	public function points_earned( $account_id, $points, $reason = '', $order_id = 0 ) {
		if ( (int) $order_id > 0 && (int) $points > 0 ) {
			self::milestone( 'first_earn', 'tblr_first_points_earned' );
		}
	}

	/**
	 * First order that used points, store credit or a gift card.
	 */
	public function order_redeemed() {
		self::milestone( 'first_redeem', 'tblr_first_redemption' );
	}

	/**
	 * Record milestones from finished imports and send the matching events.
	 *
	 * @param array $job Finished job.
	 */
	public function import_finished( $job ) {
		if ( ! is_array( $job ) || empty( $job['source'] ) ) {
			return;
		}
		$stats  = isset( $job['stats'] ) && is_array( $job['stats'] ) ? $job['stats'] : array();
		$entity = isset( $job['entity'] ) ? (string) $job['entity'] : '';
		$props  = array(
			'source' => (string) $job['source'],
			'entity' => $entity,
			'rows'   => isset( $stats['rows'] ) ? (int) $stats['rows'] : 0,
		);
		$state  = self::state();

		if ( ! empty( $job['dry_run'] ) ) {
			if ( empty( $state['milestones']['first_dry_run'] ) ) {
				$state['milestones']['first_dry_run'] = time();
				self::save( $state );
				self::send( 'tblr_first_dry_run', $props, true );
			}
			return;
		}

		$key     = $props['source'] . ':' . $entity;
		$is_sync = isset( $state['imported'][ $key ] );
		if ( ! $is_sync ) {
			$state['imported'][ $key ] = time();
		}
		$events = array();
		if ( empty( $state['milestones']['first_import'] ) ) {
			$state['milestones']['first_import'] = time();
			$events[]                            = 'tblr_first_import_completed';
		} elseif ( $is_sync && empty( $state['milestones']['resync'] ) ) {
			$state['milestones']['resync'] = time();
			$events[]                      = 'tblr_cutover_resync_done';
		}
		if ( 'gift_cards' === $entity && empty( $state['milestones']['gift_cards'] ) ) {
			$state['milestones']['gift_cards'] = time();
			$events[]                          = 'tblr_gift_cards_imported';
		}
		self::save( $state );

		$props['newCodes'] = isset( $stats['gift_cards_new_code'] ) ? (int) $stats['gift_cards_new_code'] : 0;
		$props['notified'] = ! empty( $job['config']['notify'] );
		foreach ( $events as $event ) {
			self::send( $event, $props, true );
		}
	}

	/**
	 * Post one event to the relay. Does nothing without consent.
	 *
	 * @param string $event Event name (tblr_*).
	 * @param array  $props Event properties (no customer data).
	 * @param bool   $once  Send at most once per site.
	 * @return bool Whether a request was made.
	 */
	public static function send( $event, array $props = array(), $once = false ) {
		if ( ! self::subscribed() ) {
			return false;
		}
		$state = self::state();
		if ( $once && ! empty( $state['sent'][ $event ] ) ) {
			return false;
		}
		$state['sent'][ $event ] = time();
		self::save( $state );
		return self::post( $event, $state['email'], $props, $state );
	}

	/**
	 * The HTTP call: short timeout and non-blocking so it never slows the admin.
	 *
	 * @param string $event Event.
	 * @param string $email Email.
	 * @param array  $props Event properties.
	 * @param array  $state State.
	 * @return bool
	 */
	private static function post( $event, $email, array $props, array $state ) {
		$url = self::endpoint();
		if ( ! wp_http_validate_url( $url ) ) {
			return false;
		}
		$site     = self::site_id();
		$event_id = 'tblr:' . $site . ':' . $event . ( 'tblr_plugin_activated' === $event || 'tblr_plugin_deactivated' === $event ? ':' . time() : ( 'tblr_plugin_updated' === $event ? ':' . TBLR_VERSION : '' ) );
		$body     = array(
			'event'         => $event,
			'eventId'       => $event_id,
			'verify'        => self::verify_code( $event_id ),
			'email'         => $email,
			'firstName'     => self::first_name( $state ),
			'siteName'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'siteUrl'       => home_url( '/' ),
			'adminUrl'      => admin_url( 'admin.php?page=' . \TBLR\Admin\Admin::SLUG ),
			'siteId'        => $site,
			'country'       => function_exists( 'WC' ) && WC()->countries ? (string) WC()->countries->get_base_country() : '',
			'locale'        => get_locale(),
			'pluginVersion' => defined( 'TBLR_VERSION' ) ? TBLR_VERSION : '',
			'isPro'         => defined( 'TBLR_PRO_VERSION' ),
			'milestones'    => (object) array_map( 'intval', (array) $state['milestones'] ),
			'properties'    => (object) $props,
			'sentAt'        => time(),
		);
		$response = wp_remote_post(
			$url,
			array(
				'timeout'  => 3,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( $body ),
			)
		);
		return ! is_wp_error( $response );
	}

	/**
	 * One-time code for the relay's site check. The relay sends it back to this site's REST API
	 * (GET /tblr/v1/lifecycle/verify) before it accepts the event, which proves the event came from
	 * a real install at this URL and not from someone posting to the relay directly. Kept 15 minutes.
	 *
	 * @param string $event_id Event id sent with the code.
	 * @return string 32 lowercase hex characters.
	 */
	private static function verify_code( $event_id ) {
		try {
			$code = bin2hex( random_bytes( 16 ) );
		} catch ( \Exception $e ) {
			$code = str_replace( '-', '', wp_generate_uuid4() );
		}
		set_transient( 'tblr_lc_' . $code, (string) $event_id, 15 * MINUTE_IN_SECONDS );
		return $code;
	}

	/**
	 * Site check for the relay: answers with the site id and event id for a code this site sent,
	 * once. Public on purpose (the relay has no login); without a live code it reveals nothing.
	 *
	 * @param WP_REST_Request $request Request with `code`.
	 * @return \WP_REST_Response|WP_Error
	 */
	public static function verify( WP_REST_Request $request ) {
		$key      = 'tblr_lc_' . (string) $request['code'];
		$event_id = get_transient( $key );
		if ( ! is_string( $event_id ) || '' === $event_id ) {
			return new WP_Error( 'tblr_unknown_code', 'Unknown or expired code.', array( 'status' => 404 ) );
		}
		delete_transient( $key );
		$response = rest_ensure_response(
			array(
				'siteId'  => self::site_id(),
				'eventId' => $event_id,
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Random site id (for idempotency on the relay), generated once and kept
	 * in an option. It is not derived from the URL or any secret.
	 *
	 * @return string 20 lowercase hex characters.
	 */
	private static function site_id() {
		$id = (string) get_option( self::SITE_ID_OPTION, '' );
		if ( ! preg_match( '/^[a-f0-9]{20}$/', $id ) ) {
			$id = substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 20 );
			update_option( self::SITE_ID_OPTION, $id, false );
		}
		return $id;
	}

	/**
	 * First name of the person who opted in, if they set one.
	 *
	 * @param array $state State.
	 * @return string
	 */
	private static function first_name( array $state ) {
		$user = $state['consented_by'] ? get_userdata( (int) $state['consented_by'] ) : null;
		return $user ? (string) $user->first_name : '';
	}

	/**
	 * REST routes.
	 */
	public function routes() {
		register_rest_route(
			'tblr/v1',
			'/lifecycle/verify',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'verify' ),
				'permission_callback' => '__return_true', // The relay's site check; needs a live one-time code.
				'args'                => array(
					'code' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[a-f0-9]{32}$',
					),
				),
			)
		);
		register_rest_route(
			'tblr/v1',
			'/admin/emails',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
				},
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'enum'     => array( 'subscribe', 'unsubscribe', 'dismiss' ),
						'required' => true,
					),
					'email'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
					'path'   => array(
						'type' => 'string',
						'enum' => array( 'new', 'migrating' ),
					),
				),
			)
		);
	}

	/**
	 * Subscribe, unsubscribe or dismiss the opt-in.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update( WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'tblr_emails_disabled', __( 'Setup emails are turned off on this site.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$state  = self::state();
		$action = (string) $request->get_param( 'action' );

		if ( 'subscribe' === $action ) {
			$email = (string) $request->get_param( 'email' );
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'tblr_email', __( 'Enter a valid email address.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
			}
			$changed               = $email !== $state['email'];
			$state['consent']      = 'yes';
			$state['email']        = $email;
			$state['consented_at'] = time();
			$state['consented_by'] = get_current_user_id();
			$state['dismissed']    = false;
			$state['path']         = 'migrating' === $request->get_param( 'path' ) ? 'migrating' : 'new';
			if ( $changed ) {
				$state['sent'] = array();
			}
			self::save( $state );
			self::send( 'tblr_opted_in', array( 'path' => $state['path'] ), true );
		} elseif ( 'unsubscribe' === $action ) {
			if ( self::subscribed() ) {
				// Last call, so the relay takes the address off the list.
				self::post( 'tblr_opted_out', $state['email'], array(), $state );
			}
			$state['consent']   = 'no';
			$state['email']     = '';
			$state['sent']      = array();
			$state['dismissed'] = true;
			self::save( $state );
		} else {
			$state['dismissed'] = true;
			if ( '' === $state['consent'] ) {
				$state['consent'] = 'no';
			}
			self::save( $state );
		}
		return rest_ensure_response( self::public_state() );
	}
}
