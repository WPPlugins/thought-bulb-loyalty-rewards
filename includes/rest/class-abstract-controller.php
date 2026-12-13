<?php
/**
 * Shared helpers for the admin REST controllers (tblr/v1/admin/*).
 *
 * @package TBLR
 */

namespace TBLR\Rest;

use TBLR\Data\Admin_Queries;

defined( 'ABSPATH' ) || exit;

/**
 * Base controller.
 */
abstract class Abstract_Controller {

	const NS = 'tblr/v1';

	/**
	 * Admin queries.
	 *
	 * @var Admin_Queries
	 */
	protected $queries;

	/**
	 * Constructor.
	 *
	 * @param Admin_Queries $queries Queries.
	 */
	public function __construct( Admin_Queries $queries ) {
		$this->queries = $queries;
	}

	/**
	 * Register routes.
	 */
	abstract public function routes();

	/**
	 * Permission: store managers only. Core verifies the REST nonce.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Common pagination args.
	 *
	 * @return array
	 */
	protected function page_args() {
		return array(
			'page'     => array(
				'type'              => 'integer',
				'default'           => 1,
				'minimum'           => 1,
				'sanitize_callback' => 'absint',
			),
			'per_page' => array(
				'type'              => 'integer',
				'default'           => 20,
				'minimum'           => 1,
				'maximum'           => 100,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Id route arg.
	 *
	 * @return array
	 */
	protected function id_arg() {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * A paginated response body.
	 *
	 * @param array $items    Formatted items.
	 * @param int   $total    Total rows.
	 * @param int   $per_page Rows per page.
	 * @param array $extra    Extra keys.
	 * @return array
	 */
	protected function paged( array $items, $total, $per_page, array $extra = array() ) {
		return array_merge(
			array(
				'items' => $items,
				'total' => (int) $total,
				'pages' => max( 1, (int) ceil( $total / max( 1, (int) $per_page ) ) ),
			),
			$extra
		);
	}

	/**
	 * Format a UTC MySQL datetime for display in the site's timezone.
	 *
	 * @param string|null $utc       Y-m-d H:i:s in UTC.
	 * @param bool        $with_time Include the time.
	 * @return array{iso:string,display:string}|null
	 */
	protected function date( $utc, $with_time = true ) {
		if ( empty( $utc ) || 0 === strpos( (string) $utc, '0000' ) ) {
			return null;
		}
		$ts = strtotime( $utc . ' UTC' );
		if ( ! $ts ) {
			return null;
		}
		$format = get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' );
		return array(
			'iso'     => gmdate( 'c', $ts ),
			'display' => wp_date( $format, $ts ),
		);
	}

	/**
	 * WordPress user summary with an edit link.
	 *
	 * @param int $user_id User.
	 * @return array|null
	 */
	protected function user( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : false;
		if ( ! $user ) {
			return null;
		}
		return array(
			'id'   => (int) $user->ID,
			'name' => $user->display_name,
			'url'  => current_user_can( 'edit_user', $user->ID ) ? get_edit_user_link( $user->ID ) : '',
		);
	}

	/**
	 * Order summary with an admin link that works with HPOS and legacy storage.
	 *
	 * @param int $order_id Order.
	 * @return array|null
	 */
	protected function order( $order_id ) {
		$order_id = (int) $order_id;
		if ( ! $order_id ) {
			return null;
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		if ( ! $order ) {
			return array(
				'id'     => $order_id,
				'number' => (string) $order_id,
				'url'    => '',
			);
		}
		return array(
			'id'     => $order_id,
			'number' => (string) $order->get_order_number(),
			'url'    => method_exists( $order, 'get_edit_order_url' ) ? $order->get_edit_order_url() : '',
		);
	}

	/**
	 * Format ledger rows (users and orders are resolved once per page).
	 *
	 * @param object[] $rows Ledger rows.
	 * @return array[]
	 */
	protected function ledger_rows( array $rows ) {
		$users  = array();
		$orders = array();
		$out    = array();
		foreach ( $rows as $row ) {
			$by       = (int) $row->created_by;
			$order_id = (int) $row->order_id;
			if ( $by && ! array_key_exists( $by, $users ) ) {
				$users[ $by ] = $this->user( $by );
			}
			if ( $order_id && ! array_key_exists( $order_id, $orders ) ) {
				$orders[ $order_id ] = $this->order( $order_id );
			}
			$kind  = (string) $row->kind;
			$out[] = array(
				'id'            => (int) $row->id,
				'kind'          => $kind,
				'amount'        => 'points' === $kind ? (int) round( (float) $row->amount ) : round( (float) $row->amount, 2 ),
				'balance_after' => 'points' === $kind ? (int) round( (float) $row->balance_after ) : round( (float) $row->balance_after, 2 ),
				'reason'        => (string) $row->reason,
				'note'          => (string) $row->note,
				'source'        => (string) $row->source,
				'order'         => $order_id ? $orders[ $order_id ] : null,
				'by'            => $by ? $users[ $by ] : null,
				'date'          => $this->date( $row->created_at ),
				'expires'       => $this->date( isset( $row->expires_at ) ? $row->expires_at : null, false ),
			);
		}
		return $out;
	}

	/**
	 * Validate a required note for manual changes.
	 *
	 * @param mixed $note Raw note.
	 * @return string|\WP_Error
	 */
	protected function required_note( $note ) {
		$note = trim( sanitize_text_field( is_scalar( $note ) ? (string) $note : '' ) );
		if ( '' === $note ) {
			return new \WP_Error( 'tblr_note', __( 'Add a note explaining the change. It is saved in the history.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 400 ) );
		}
		return mb_substr( $note, 0, 255 );
	}
}
