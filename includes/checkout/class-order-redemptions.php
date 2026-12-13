<?php
/**
 * Deducts redeemed points, store credit and gift card balances when an order
 * is created, and gives them back when the order is cancelled or fully
 * refunded.
 *
 * The order keeps a record (meta _tblr_redeemed) of what was actually taken
 * per balance. Every change is reconciled against the fee lines with
 * idempotent ledger ids (order:{id}:{type}:{ref}[:{n}]), so re-submitting a
 * failed checkout, Store API retries and duplicate status hooks never take or
 * return a balance twice.
 *
 * @package TBLR
 */

namespace TBLR\Checkout;

use TBLR\Rewards_Service;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Order redemptions.
 */
class Order_Redemptions {

	const META      = '_tblr_redeemed';
	const SHORTFALL = '_tblr_shortfall';
	const SOURCE    = 'checkout';

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards Rewards.
	 */
	public function __construct( Rewards_Service $rewards ) {
		$this->rewards = $rewards;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_checkout' ), 10, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_store_api_checkout' ), 10, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'restore' ), 10, 1 );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'restore' ), 10, 1 );
		add_action( 'woocommerce_order_fully_refunded', array( $this, 'restore' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_order_item_fee_after_calculate_taxes', array( $this, 'fee_item_taxes' ) );
		add_action( 'woocommerce_order_before_calculate_totals', array( $this, 'before_order_totals' ), 10, 2 );
		add_action( 'woocommerce_order_after_calculate_totals', array( $this, 'after_order_totals' ), 10, 2 );
	}

	/**
	 * Our fee totals before WC_Order::calculate_totals() caps them.
	 *
	 * @var array<int,array<int,float>> Order object id => fee item object id => amount.
	 */
	private $snapshot = array();

	/**
	 * Redemption fees are payments: no (negative) tax is apportioned onto them
	 * when an order recalculates its taxes (Store API checkout, admin "Recalculate").
	 *
	 * @param \WC_Order_Item_Fee $item Fee item.
	 */
	public function fee_item_taxes( $item ) {
		if ( $item instanceof \WC_Order_Item_Fee && $item->get_meta( '_tblr_type' ) ) {
			$item->set_taxes( false );
		}
	}

	/**
	 * Remember our fee totals before the order recalculates.
	 *
	 * @param bool     $and_taxes Taxes too.
	 * @param WC_Order $order     Order.
	 */
	public function before_order_totals( $and_taxes, $order ) {
		unset( $and_taxes );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$snap = array();
		foreach ( $order->get_fees() as $item ) {
			if ( $item->get_meta( '_tblr_type' ) ) {
				// Keyed by object: new items get their database id while the order saves.
				$snap[ spl_object_id( $item ) ] = -1 * (float) $item->get_total();
			}
		}
		$this->snapshot[ spl_object_id( $order ) ] = $snap;
	}

	/**
	 * WC_Order::calculate_totals() caps negative fees at items + shipping
	 * before tax. Gift cards, credit and points pay tax too, so put back what
	 * the cap removed (never below a zero order total), matching the cart.
	 *
	 * @param bool     $and_taxes Taxes too.
	 * @param WC_Order $order     Order.
	 */
	public function after_order_totals( $and_taxes, $order ) {
		unset( $and_taxes );
		$key = $order instanceof WC_Order ? spl_object_id( $order ) : 0;
		if ( ! $key || empty( $this->snapshot[ $key ] ) ) {
			return;
		}
		$snap = $this->snapshot[ $key ];
		unset( $this->snapshot[ $key ] );
		$decimals = wc_get_price_decimals();
		$total    = (float) $order->get_total();
		$changed  = false;
		foreach ( $order->get_fees() as $item ) {
			$id = spl_object_id( $item );
			if ( ! isset( $snap[ $id ] ) || $total <= 0 ) {
				continue;
			}
			$have    = -1 * (float) $item->get_total();
			$missing = round( $snap[ $id ] - $have, $decimals );
			if ( $missing > 0 ) {
				$extra = round( min( $missing, $total ), $decimals );
				$item->set_total( -1 * round( $have + $extra, $decimals ) );
				$item->set_amount( $item->get_total() );
				$total  -= $extra;
				$changed = true;
			}
		}
		if ( $changed ) {
			$order->set_total( max( 0, round( $total, $decimals ) ) );
		}
	}

	/**
	 * What has been taken for an order, keyed type:ref.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,array{type:string,ref:int,amount:float,points:int,ops:int}>
	 */
	public static function recorded( $order ) {
		$data = $order->get_meta( self::META );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Redemptions on the order's fee lines, keyed type:ref.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function from_fees( $order ) {
		$targets = array();
		foreach ( $order->get_fees() as $item ) {
			$type = (string) $item->get_meta( '_tblr_type' );
			if ( ! in_array( $type, array( 'points', 'credit', 'gift_card' ), true ) ) {
				continue;
			}
			$ref = (int) $item->get_meta( '_tblr_ref' );
			$key = $type . ':' . $ref;
			if ( ! isset( $targets[ $key ] ) ) {
				$targets[ $key ] = self::blank( $type, $ref );
			}
			$targets[ $key ]['amount'] += round( -1 * (float) $item->get_total(), wc_get_price_decimals() );
			$targets[ $key ]['points'] += (int) $item->get_meta( '_tblr_points' );
			$targets[ $key ]['name']    = $item->get_name();
		}
		return $targets;
	}

	/**
	 * Empty record.
	 *
	 * @param string $type Type.
	 * @param int    $ref  Ref.
	 * @return array
	 */
	private static function blank( $type, $ref ) {
		return array(
			'type'   => $type,
			'ref'    => (int) $ref,
			'amount' => 0.0,
			'points' => 0,
			'ops'    => 0,
			'name'   => '',
		);
	}

	/**
	 * Classic checkout.
	 *
	 * @param int      $order_id Order.
	 * @param array    $posted   Posted data.
	 * @param WC_Order $order    Order.
	 */
	public function on_checkout( $order_id, $posted = array(), $order = null ) {
		unset( $posted );
		$this->sync( $order instanceof WC_Order ? $order : wc_get_order( $order_id ) );
	}

	/**
	 * Blocks / Store API checkout.
	 *
	 * @param WC_Order $order Order.
	 */
	public function on_store_api_checkout( $order ) {
		$this->sync( $order );
	}

	/**
	 * Make the deducted balances match the order's fee lines.
	 *
	 * @param WC_Order|false $order Order.
	 */
	public function sync( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$this->reconcile( $order, self::from_fees( $order ), 'redeem' );
	}

	/**
	 * Give everything back (cancelled or fully refunded).
	 *
	 * @param int|WC_Order $order Order.
	 */
	public function restore( $order ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order || ! self::recorded( $order ) ) {
			return;
		}
		$this->reconcile( $order, array(), 'restore' );
	}

	/**
	 * Re-deduct when an order is reinstated after a cancellation/refund, and
	 * hold paid orders whose balances ran short.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param WC_Order $order    Order.
	 */
	public function status_changed( $order_id, $from, $to, $order = null ) {
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		if ( in_array( $from, array( 'cancelled', 'refunded' ), true ) && in_array( $to, array( 'pending', 'on-hold', 'processing', 'completed' ), true ) && self::from_fees( $order ) ) {
			$this->sync( $order );
			return;
		}
		if ( in_array( $to, array( 'processing', 'completed' ), true ) && (float) $order->get_meta( self::SHORTFALL ) > 0 && 'yes' !== $order->get_meta( '_tblr_shortfall_held' ) ) {
			$order->update_meta_data( '_tblr_shortfall_held', 'yes' );
			$order->update_status(
				'on-hold',
				sprintf(
					/* translators: %s: amount */
					__( 'On hold: the customer’s rewards balance was %s short of what was redeemed at checkout. Collect the difference or cancel the order.', 'thought-bulb-loyalty-rewards' ),
					\TBLR\Rewards_Service::money( (float) $order->get_meta( self::SHORTFALL ), array( 'currency' => $order->get_currency() ) )
				)
			);
		}
	}

	/**
	 * Move balances so that what is taken equals $targets.
	 *
	 * @param WC_Order $order   Order.
	 * @param array    $targets Wanted state (from_fees() format).
	 * @param string   $mode    redeem|restore (for notes).
	 */
	private function reconcile( WC_Order $order, array $targets, $mode ) {
		$recorded = self::recorded( $order );
		if ( ! $targets && ! $recorded ) {
			return;
		}
		$order_id  = (int) $order->get_id();
		$decimals  = wc_get_price_decimals();
		$currency  = $order->get_currency();
		$notes     = array();
		$taken     = array();
		$shortfall = 0.0;

		foreach ( array_unique( array_merge( array_keys( $targets ), array_keys( $recorded ) ) ) as $key ) {
			$want = isset( $targets[ $key ] ) ? $targets[ $key ] : null;
			$have = isset( $recorded[ $key ] ) ? $recorded[ $key ] : null;
			$base = $want ? $want : $have;
			$type = $base['type'];
			$ref  = (int) $base['ref'];
			if ( ! $have ) {
				$have = self::blank( $type, $ref );
			}
			$want_units = $want ? ( 'points' === $type ? (float) $want['points'] : (float) $want['amount'] ) : 0.0;
			$have_units = 'points' === $type ? (float) $have['points'] : (float) $have['amount'];
			$delta      = 'points' === $type ? round( $want_units - $have_units ) : round( $want_units - $have_units, $decimals );
			if ( abs( $delta ) < 0.00001 ) {
				continue;
			}
			$ops         = (int) $have['ops'] + 1;
			$external_id = 'order:' . $order_id . ':' . $type . ':' . $ref . ( $ops > 1 ? ':' . $ops : '' );
			$args        = array(
				'reason'      => $delta > 0 ? 'redeem' : 'restore',
				'source'      => self::SOURCE,
				'external_id' => $external_id,
				'order_id'    => $order_id,
				/* translators: %s: order number */
				'note'        => sprintf( __( 'Order #%s', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() ),
			);
			if ( 'gift_card' === $type ) {
				// Take what is left if a race emptied the card; the shortfall is handled below.
				$args['allow_partial'] = true;
				$result                = $this->rewards->adjust_gift_card( $ref, -1 * $delta, $args );
			} else {
				$args['floor_zero'] = true;
				$args['lifetime']   = false;
				$result             = $this->rewards->adjust( $ref, $type, -1 * $delta, $args );
			}
			if ( is_wp_error( $result ) ) {
				/* translators: 1: balance description, 2: error */
				$order->add_order_note( sprintf( __( 'Rewards: could not update %1$s: %2$s', 'thought-bulb-loyalty-rewards' ), $this->describe( $type, $ref ), $result->get_error_message() ) );
				continue;
			}
			// Null = this exact change was already recorded (replay): treat it as applied.
			$applied = null === $result ? -1 * $delta : (float) $result['amount'];
			$moved   = -1 * $applied; // Positive = taken from the customer.

			$have['ops'] = $ops;
			if ( 'points' === $type ) {
				$have['points'] = (int) round( $have['points'] + $moved );
				$value          = $want && $want['points'] > 0 ? $want['amount'] * min( 1, $have['points'] / $want['points'] ) : 0.0;
				if ( $delta > 0 && $moved + 0.5 < $delta ) {
					$shortfall += $this->rewards->points_to_money( (int) round( $delta - $moved ) );
				}
				$have['amount'] = round( $value, $decimals );
				$money          = $this->rewards->points_to_money( (int) abs( $moved ) );
				$notes[]        = sprintf( '%s %s (%s)', $moved >= 0 ? '−' : '+', $this->rewards->points_label( abs( $moved ) ), \TBLR\Rewards_Service::money( $money, array( 'currency' => $currency ) ) );
			} else {
				$have['amount'] = round( $have['amount'] + $moved, $decimals );
				if ( $delta > 0 && $moved + 0.00001 < $delta ) {
					$shortfall += $delta - $moved;
				}
				$notes[] = sprintf( '%s %s %s', $this->describe( $type, $ref ), $moved >= 0 ? '−' : '+', \TBLR\Rewards_Service::money( abs( $moved ), array( 'currency' => $currency ) ) );
			}
			if ( $want && $want['name'] ) {
				$have['name'] = $want['name'];
			}
			$recorded[ $key ] = $have;
			if ( $moved > 0 ) {
				$taken[] = array(
					'type'   => $type,
					'ref'    => $ref,
					'amount' => 'points' === $type ? $this->rewards->points_to_money( (int) $moved ) : round( $moved, $decimals ),
					'points' => 'points' === $type ? (int) $moved : 0,
				);
			}
		}

		if ( ! $notes ) {
			return;
		}
		$order->update_meta_data( self::META, $recorded );
		if ( $shortfall > 0 ) {
			$order->update_meta_data( self::SHORTFALL, round( (float) $order->get_meta( self::SHORTFALL ) + $shortfall, $decimals ) );
		}
		$order->save();

		$order->add_order_note(
			( 'restore' === $mode
				? __( 'Rewards returned to the customer:', 'thought-bulb-loyalty-rewards' )
				: __( 'Rewards used for this order:', 'thought-bulb-loyalty-rewards' ) ) . ' ' . implode( '; ', $notes )
		);
		if ( $shortfall > 0 ) {
			$order->add_order_note(
				sprintf(
					/* translators: %s: amount */
					__( 'The customer’s balance changed before the order was placed, so %s of the rewards discount could not be taken. The order will be put on hold when it is paid.', 'thought-bulb-loyalty-rewards' ),
					\TBLR\Rewards_Service::money( $shortfall, array( 'currency' => $currency ) )
				)
			);
			if ( $order->has_status( array( 'processing', 'completed' ) ) ) {
				$this->status_changed( $order_id, '', $order->get_status(), $order );
			}
		}
		if ( $taken && 'redeem' === $mode ) {
			/**
			 * Fires after rewards were taken for an order.
			 *
			 * @param int   $order_id    Order.
			 * @param array $redemptions Each: type points|credit|gift_card, ref, amount (money), points.
			 */
			do_action( 'tblr_order_redeemed', $order_id, $taken );
		}
	}

	/**
	 * Human description of a balance.
	 *
	 * @param string $type Type.
	 * @param int    $ref  Ref.
	 * @return string
	 */
	private function describe( $type, $ref ) {
		if ( 'gift_card' === $type ) {
			$card = $this->rewards->store()->get_gift_card( $ref );
			/* translators: %s: masked gift card code */
			return sprintf( __( 'gift card %s', 'thought-bulb-loyalty-rewards' ), $card ? Redemption::mask( $card->code ) : '#' . $ref );
		}
		if ( 'credit' === $type ) {
			return __( 'store credit', 'thought-bulb-loyalty-rewards' );
		}
		return __( 'points', 'thought-bulb-loyalty-rewards' );
	}
}
