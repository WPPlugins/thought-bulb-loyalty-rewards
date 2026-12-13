<?php
/**
 * Gift cards REST: tblr/v1/admin/gift-cards (list, create, adjust, enable/disable, email).
 *
 * @package TBLR
 */

namespace TBLR\Rest;

use TBLR\Data\Admin_Queries;
use TBLR\Rewards_Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Gift cards controller.
 */
class Gift_Cards_Controller extends Abstract_Controller {

	const STATUSES = array( 'active', 'disabled', 'expired', 'redeemed' );

	/**
	 * Rewards service.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Constructor.
	 *
	 * @param Admin_Queries   $queries Queries.
	 * @param Rewards_Service $rewards Rewards.
	 */
	public function __construct( Admin_Queries $queries, Rewards_Service $rewards ) {
		parent::__construct( $queries );
		$this->rewards = $rewards;
	}

	/**
	 * Whether something sends gift card emails (the gift card email class hooks this action).
	 *
	 * @return bool
	 */
	public static function can_email() {
		return (bool) has_action( 'tblr_send_gift_card_email' );
	}

	/**
	 * Routes.
	 */
	public function routes() {
		$perm = array( $this, 'can_manage' );
		register_rest_route(
			self::NS,
			'/admin/gift-cards',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'index' ),
					'permission_callback' => $perm,
					'args'                => array_merge(
						$this->page_args(),
						array(
							'search' => array(
								'type'              => 'string',
								'default'           => '',
								'sanitize_callback' => 'sanitize_text_field',
							),
							'status' => array(
								'type'    => 'string',
								'default' => '',
								'enum'    => array_merge( array( '' ), self::STATUSES ),
							),
						)
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $perm,
					'args'                => array(
						'amount'          => array(
							'type'     => 'number',
							'required' => true,
						),
						'recipient_email' => array(
							'type'    => 'string',
							'default' => '',
						),
						'message'         => array(
							'type'    => 'string',
							'default' => '',
						),
						'expires'         => array(
							'type'    => 'string',
							'default' => '',
						),
						'send_email'      => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/gift-cards/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/gift-cards/(?P<id>\d+)/ledger',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'ledger' ),
				'permission_callback' => $perm,
				'args'                => array_merge( $this->id_arg(), $this->page_args() ),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/gift-cards/(?P<id>\d+)/adjust',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'adjust' ),
				'permission_callback' => $perm,
				'args'                => array_merge(
					$this->id_arg(),
					array(
						'amount' => array(
							'type'     => 'number',
							'required' => true,
						),
						'note'   => array(
							'type'     => 'string',
							'required' => true,
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/gift-cards/(?P<id>\d+)/status',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'set_status' ),
				'permission_callback' => $perm,
				'args'                => array_merge(
					$this->id_arg(),
					array(
						'status' => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'active', 'disabled' ),
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/gift-cards/(?P<id>\d+)/email',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'email' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg(),
			)
		);
	}

	/**
	 * Format a gift card row.
	 *
	 * @param object $row Gift card.
	 * @return array
	 */
	private function card( $row ) {
		$expires = ! empty( $row->expires_at ) ? strtotime( $row->expires_at . ' UTC' ) : 0;
		$status  = (string) $row->status;
		if ( 'active' === $status && $expires && $expires < time() ) {
			$status = 'expired';
		}
		return array(
			'id'              => (int) $row->id,
			'code'            => (string) $row->code,
			'legacy_ref'      => (string) $row->legacy_ref,
			'initial_value'   => round( (float) $row->initial_value, 2 ),
			'balance'         => round( (float) $row->balance, 2 ),
			'currency'        => (string) $row->currency,
			'status'          => $status,
			'stored_status'   => (string) $row->status,
			'recipient_email' => (string) $row->recipient_email,
			'purchaser_email' => (string) $row->purchaser_email,
			'user'            => $this->user( (int) $row->user_id ),
			'message'         => (string) $row->message,
			'delivery'        => isset( $row->delivery ) ? (string) $row->delivery : 'email',
			'design'          => isset( $row->design ) && '' !== (string) $row->design ? (string) \TBLR\Gift_Cards\Designs::get( $row->design )['title'] : '',
			'source'          => (string) $row->source,
			'expires'         => $this->date( $row->expires_at, false ),
			'notified'        => $this->date( $row->notified_at ),
			'created'         => $this->date( $row->created_at ),
		);
	}

	/**
	 * Load a card or a 404 error.
	 *
	 * @param int $id Id.
	 * @return object|WP_Error
	 */
	private function find( $id ) {
		$row = $this->queries->gift_card( (int) $id );
		return $row ? $row : new WP_Error( 'tblr_not_found', __( 'Gift card not found.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
	}

	/**
	 * List / search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function index( WP_REST_Request $request ) {
		$per    = (int) $request['per_page'];
		$result = $this->queries->gift_cards(
			array(
				'search'   => (string) $request['search'],
				'status'   => (string) $request['status'],
				'page'     => (int) $request['page'],
				'per_page' => $per,
			)
		);
		return rest_ensure_response(
			$this->paged(
				array_map( array( $this, 'card' ), $result['items'] ),
				$result['total'],
				$per,
				array( 'counts' => $this->queries->gift_card_status_counts() )
			)
		);
	}

	/**
	 * One card.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$row = $this->find( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$card              = $this->card( $row );
		$card['share_url'] = \TBLR\Gift_Cards\Share::url( $row ); // Detail view only: creates the link for older cards.
		return rest_ensure_response( $card );
	}

	/**
	 * Ledger page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function ledger( WP_REST_Request $request ) {
		$row = $this->find( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$per    = (int) $request['per_page'];
		$result = $this->queries->gift_card_ledger( (int) $row->id, (int) $request['page'], $per );
		return rest_ensure_response( $this->paged( $this->ledger_rows( $result['items'] ), $result['total'], $per ) );
	}

	/**
	 * Issue a gift card by hand.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create( WP_REST_Request $request ) {
		$amount = round( (float) $request['amount'], 2 );
		if ( $amount <= 0 || $amount > 1000000 ) {
			return new WP_Error( 'tblr_amount', __( 'Enter a gift card amount greater than zero.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$email = strtolower( trim( (string) $request['recipient_email'] ) );
		if ( '' !== $email && ! is_email( $email ) ) {
			return new WP_Error( 'tblr_email', __( 'Enter a valid recipient email address, or leave it empty.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$expires = $this->expiry( (string) $request['expires'] );
		if ( is_wp_error( $expires ) ) {
			return $expires;
		}
		$user = $email ? get_user_by( 'email', $email ) : false;
		$id   = $this->rewards->create_gift_card(
			array(
				'balance'         => $amount,
				'initial_value'   => $amount,
				'recipient_email' => $email,
				'user_id'         => $user ? (int) $user->ID : 0,
				'message'         => sanitize_textarea_field( (string) $request['message'] ),
				'expires_at'      => $expires,
				'source'          => 'native',
			)
		);
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 400 ) );
			return $id;
		}
		$sent = false;
		if ( $request['send_email'] && $email && self::can_email() ) {
			/**
			 * Ask the gift card email class to send the code to its recipient.
			 *
			 * @param int $gift_card_id Gift card.
			 */
			do_action( 'tblr_send_gift_card_email', (int) $id );
			$sent = true;
		}
		$request->set_param( 'id', (int) $id );
		$response = $this->show( $request );
		if ( ! is_wp_error( $response ) ) {
			$data               = $response->get_data();
			$data['email_sent'] = $sent;
			$response->set_data( $data );
			$response->set_status( 201 );
		}
		return $response;
	}

	/**
	 * Expiry for a new card: an explicit Y-m-d date (end of that day, site time),
	 * else the default from settings, else none.
	 *
	 * @param string $date Y-m-d or ''.
	 * @return string|null|WP_Error UTC datetime or null.
	 */
	private function expiry( $date ) {
		$date = trim( $date );
		if ( '' !== $date ) {
			$dt = \DateTime::createFromFormat( '!Y-m-d H:i:s', $date . ' 23:59:59', wp_timezone() );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $date ) {
				return new WP_Error( 'tblr_expiry', __( 'Enter the expiry date as YYYY-MM-DD, or leave it empty.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
			}
			if ( $dt->getTimestamp() < time() ) {
				return new WP_Error( 'tblr_expiry', __( 'The expiry date must be in the future.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
			}
			return gmdate( 'Y-m-d H:i:s', $dt->getTimestamp() );
		}
		$days = (int) $this->rewards->settings()->get( 'gift_card_expiry_days' );
		return $days > 0 ? gmdate( 'Y-m-d H:i:s', time() + $days * DAY_IN_SECONDS ) : null;
	}

	/**
	 * Manual balance change through Rewards_Service::adjust_gift_card().
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function adjust( WP_REST_Request $request ) {
		$row = $this->find( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$note = $this->required_note( $request['note'] );
		if ( is_wp_error( $note ) ) {
			return $note;
		}
		$amount = round( (float) $request['amount'], 2 );
		if ( 0.0 === (float) $amount || abs( $amount ) > 1000000 ) {
			return new WP_Error( 'tblr_amount', __( 'Enter an amount to add, or a negative amount to remove.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		if ( (float) $row->balance + $amount < -0.00001 ) {
			return new WP_Error( 'tblr_negative', __( 'A balance cannot go below zero. Remove at most the current balance.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		if ( ! method_exists( $this->rewards, 'adjust_gift_card' ) ) {
			return new WP_Error( 'tblr_unavailable', __( 'Gift card balances cannot be changed on this version.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 501 ) );
		}
		$result = $this->rewards->adjust_gift_card(
			(int) $row->id,
			$amount,
			array(
				'reason' => 'adjust',
				'note'   => $note,
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 400 ) );
			return $result;
		}
		if ( ! $result ) {
			return new WP_Error( 'tblr_adjust', __( 'The change could not be saved. Please try again.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 409 ) );
		}
		return $this->show( $request );
	}

	/**
	 * Enable or disable a card. Disabled cards cannot be used at checkout.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function set_status( WP_REST_Request $request ) {
		$row = $this->find( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$status = (string) $request['status'];
		if ( 'active' === $status && (float) $row->balance <= 0.00001 ) {
			// Nothing left to spend: re-enabling puts it back to "used up".
			$status = 'redeemed';
		}
		if ( $status !== $row->status ) {
			$this->rewards->store()->update_gift_card( (int) $row->id, array( 'status' => $status ) );

			/**
			 * Fires when an admin enables or disables a gift card.
			 *
			 * @param int    $gift_card_id Gift card.
			 * @param string $status       New status.
			 * @param string $old          Previous status.
			 */
			do_action( 'tblr_gift_card_status_changed', (int) $row->id, $status, (string) $row->status );
		}
		return $this->show( $request );
	}

	/**
	 * (Re)send the code to the recipient.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function email( WP_REST_Request $request ) {
		$row = $this->find( $request['id'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! is_email( $row->recipient_email ) ) {
			return new WP_Error( 'tblr_email', __( 'This gift card has no recipient email address.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		if ( ! self::can_email() ) {
			return new WP_Error( 'tblr_unavailable', __( 'Gift card emails are not available.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 501 ) );
		}
		/** This action is documented in includes/rest/class-gift-cards-controller.php */
		do_action( 'tblr_send_gift_card_email', (int) $row->id );
		return $this->show( $request );
	}
}
