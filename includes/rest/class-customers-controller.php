<?php
/**
 * Customers REST: tblr/v1/admin/customers (rewards accounts, ledger, manual adjustments).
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
 * Customers controller.
 */
class Customers_Controller extends Abstract_Controller {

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
	 * Routes.
	 */
	public function routes() {
		$perm = array( $this, 'can_manage' );
		register_rest_route(
			self::NS,
			'/admin/customers',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => $perm,
				'args'                => array_merge(
					$this->page_args(),
					array(
						'search'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'orderby' => array(
							'type'    => 'string',
							'default' => 'activity',
							'enum'    => array( 'points', 'credit', 'lifetime', 'activity', 'email' ),
						),
						'order'   => array(
							'type'    => 'string',
							'default' => 'desc',
							'enum'    => array( 'asc', 'desc' ),
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/activity',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'activity' ),
				'permission_callback' => $perm,
				'args'                => $this->page_args(),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/customers/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'show' ),
				'permission_callback' => $perm,
				'args'                => $this->id_arg(),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/customers/(?P<id>\d+)/ledger',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'ledger' ),
				'permission_callback' => $perm,
				'args'                => array_merge(
					$this->id_arg(),
					$this->page_args(),
					array(
						'kind' => array(
							'type'    => 'string',
							'default' => '',
							'enum'    => array( '', 'points', 'credit' ),
						),
					)
				),
			)
		);
		register_rest_route(
			self::NS,
			'/admin/customers/(?P<id>\d+)/adjust',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'adjust' ),
				'permission_callback' => $perm,
				'args'                => array_merge(
					$this->id_arg(),
					array(
						'kind'   => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( 'points', 'credit' ),
						),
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
	}

	/**
	 * Format an account row.
	 *
	 * @param object $row  Account.
	 * @param string $last Last ledger activity (UTC), if known.
	 * @return array
	 */
	private function account( $row, $last = '' ) {
		return array(
			'id'                => (int) $row->id,
			'email'             => (string) $row->email,
			'first_name'        => (string) $row->first_name,
			'last_name'         => (string) $row->last_name,
			'name'              => trim( $row->first_name . ' ' . $row->last_name ),
			'user'              => $this->user( (int) $row->user_id ),
			'user_id'           => (int) $row->user_id,
			'points'            => (int) $row->points_balance,
			'points_lifetime'   => (int) $row->points_lifetime,
			'credit'            => round( (float) $row->credit_balance, 2 ),
			'tier'              => (string) $row->tier,
			'status'            => (string) $row->status,
			'birthday'          => $row->birthday ? (string) $row->birthday : '',
			'referral_code'     => (string) $row->referral_code,
			'referred_by_email' => (string) $row->referred_by_email,
			'source'            => (string) $row->source,
			'created'           => $this->date( $row->created_at, false ),
			'last_activity'     => $this->date( $last ? $last : $row->updated_at ),
		);
	}

	/**
	 * List / search.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function index( WP_REST_Request $request ) {
		$per    = (int) $request['per_page'];
		$result = $this->queries->accounts(
			array(
				'search'   => (string) $request['search'],
				'orderby'  => (string) $request['orderby'],
				'order'    => (string) $request['order'],
				'page'     => (int) $request['page'],
				'per_page' => $per,
			)
		);
		$last   = $this->queries->last_activity( wp_list_pluck( $result['items'], 'id' ) );
		$items  = array();
		foreach ( $result['items'] as $row ) {
			$items[] = $this->account( $row, isset( $last[ (int) $row->id ] ) ? $last[ (int) $row->id ] : '' );
		}
		return rest_ensure_response( $this->paged( $items, $result['total'], $per ) );
	}

	/**
	 * One account with its gift cards.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$row = $this->rewards->store()->get_account( (int) $request['id'] );
		if ( ! $row ) {
			return new WP_Error( 'tblr_not_found', __( 'Rewards account not found.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		$last  = $this->queries->last_activity( array( (int) $row->id ) );
		$cards = array();
		foreach ( $this->rewards->store()->gift_cards_for_email( $row->email ) as $card ) {
			$cards[] = array(
				'id'      => (int) $card->id,
				'code'    => (string) $card->code,
				'balance' => round( (float) $card->balance, 2 ),
				'status'  => (string) $card->status,
				'role'    => strtolower( (string) $card->recipient_email ) === strtolower( (string) $row->email ) ? 'recipient' : 'purchaser',
			);
		}
		$data               = $this->account( $row, isset( $last[ (int) $row->id ] ) ? $last[ (int) $row->id ] : '' );
		$data['gift_cards'] = $cards;
		return rest_ensure_response( $data );
	}

	/**
	 * Ledger page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function ledger( WP_REST_Request $request ) {
		$id = (int) $request['id'];
		if ( ! $this->rewards->store()->get_account( $id ) ) {
			return new WP_Error( 'tblr_not_found', __( 'Rewards account not found.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		$per    = (int) $request['per_page'];
		$result = $this->queries->account_ledger( $id, (int) $request['page'], $per, (string) $request['kind'] );
		return rest_ensure_response( $this->paged( $this->ledger_rows( $result['items'] ), $result['total'], $per ) );
	}

	/**
	 * Latest history across all customers (dashboard feed).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function activity( WP_REST_Request $request ) {
		$per    = min( 50, (int) $request['per_page'] );
		$result = $this->queries->recent_ledger( (int) $request['page'], $per );
		$rows   = $this->ledger_rows( $result['items'] );
		foreach ( $result['items'] as $i => $raw ) {
			$rows[ $i ]['customer'] = array(
				'id'    => (int) $raw->account_id,
				'email' => (string) $raw->email,
				'name'  => trim( $raw->first_name . ' ' . $raw->last_name ),
			);
		}
		return rest_ensure_response( $this->paged( $rows, $result['total'], $per ) );
	}

	/**
	 * Manual adjustment (reason "adjust", recorded with the current user).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function adjust( WP_REST_Request $request ) {
		$id      = (int) $request['id'];
		$kind    = (string) $request['kind'];
		$account = $this->rewards->store()->get_account( $id );
		if ( ! $account ) {
			return new WP_Error( 'tblr_not_found', __( 'Rewards account not found.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		$note = $this->required_note( $request['note'] );
		if ( is_wp_error( $note ) ) {
			return $note;
		}
		$amount = (float) $request['amount'];
		$amount = 'points' === $kind ? (float) round( $amount ) : round( $amount, 2 );
		if ( 0.0 === (float) $amount ) {
			return new WP_Error( 'tblr_amount', __( 'Enter an amount to add, or a negative amount to remove.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		if ( abs( $amount ) > 100000000 ) {
			return new WP_Error( 'tblr_amount', __( 'That amount is too large.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$current = 'points' === $kind ? (float) $account->points_balance : (float) $account->credit_balance;
		if ( $current + $amount < -0.00001 ) {
			return new WP_Error( 'tblr_negative', __( 'A balance cannot go below zero. Remove at most the current balance.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		$result = $this->rewards->adjust(
			$id,
			$kind,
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
		$request->set_param( 'id', $id );
		return $this->show( $request );
	}
}
