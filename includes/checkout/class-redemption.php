<?php
/**
 * Checkout redemption: points, store credit and gift cards as payment-like,
 * non-taxable negative cart fees.
 *
 * The customer's choice (points to use, use credit yes/no, gift card codes)
 * lives in the WooCommerce session; the money amounts are worked out again on
 * every cart calculation from the live balances, so a balance spent elsewhere
 * in the meantime can never be used twice. Balances are only deducted when the
 * order is created (see Order_Redemptions).
 *
 * Works the same for the classic cart/checkout and the Cart/Checkout blocks:
 * both run WC_Cart::calculate_totals() and create order fee lines through
 * WC_Checkout::create_order_fee_lines().
 *
 * @package TBLR
 */

namespace TBLR\Checkout;

use TBLR\Frontend\Rate_Limiter;
use TBLR\Gift_Cards\Products;
use TBLR\Rewards_Service;
use TBLR\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Redemption.
 */
class Redemption {

	const SESSION   = 'tblr_redeem';
	const FLASH     = 'tblr_flash';
	const FEE       = 'tblr-';
	const MAX_CARDS = 5;

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Amount we asked for per fee id in the current calculation (before
	 * WooCommerce's own cap, which ignores taxes).
	 *
	 * @var array<string,float>
	 */
	private $requested = array();

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards Rewards.
	 */
	public function __construct( Rewards_Service $rewards ) {
		$this->rewards  = $rewards;
		$this->settings = $rewards->settings();
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fees' ), 999 );
		add_filter( 'woocommerce_cart_totals_get_fees_from_cart_taxes', array( $this, 'fee_taxes' ), 10, 2 );
		add_action( 'woocommerce_after_calculate_totals', array( $this, 'extend_fees' ), 50 );
		add_action( 'woocommerce_checkout_create_order_fee_item', array( $this, 'tag_fee_item' ), 10, 4 );
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear' ) );
	}

	// Settings.

	/**
	 * Whether a redemption method is switched on.
	 *
	 * @param string $type points|credit|gift_card.
	 * @return bool
	 */
	public function enabled( $type ) {
		$map = array(
			'points'    => 'redeem_points_enabled',
			'credit'    => 'redeem_credit_enabled',
			'gift_card' => 'redeem_gift_cards_enabled',
		);
		$on  = isset( $map[ $type ] ) && $this->settings->on( $map[ $type ] );
		if ( 'points' === $type && (float) $this->settings->get( 'redeem_points_per_unit' ) <= 0 ) {
			$on = false;
		}
		/**
		 * Whether customers can pay with a reward type at checkout.
		 *
		 * @param bool   $on   Enabled.
		 * @param string $type points|credit|gift_card.
		 */
		return (bool) apply_filters( 'tblr_redemption_enabled', $on, $type );
	}

	/**
	 * Rewards service.
	 *
	 * @return Rewards_Service
	 */
	public function rewards() {
		return $this->rewards;
	}

	// Session.

	/**
	 * Current choices.
	 *
	 * @return array{points:int,credit:bool,gift_cards:string[]}
	 */
	public function choices() {
		$stored = function_exists( 'WC' ) && WC()->session ? WC()->session->get( self::SESSION ) : null;
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'points'     => isset( $stored['points'] ) ? max( 0, (int) $stored['points'] ) : 0,
			'credit'     => ! empty( $stored['credit'] ),
			'gift_cards' => isset( $stored['gift_cards'] ) ? array_values( array_unique( array_filter( array_map( array( Rewards_Service::class, 'normalize_code' ), (array) $stored['gift_cards'] ) ) ) ) : array(),
		);
	}

	/**
	 * Save choices.
	 *
	 * @param array $choices Choices.
	 */
	private function save_choices( array $choices ) {
		if ( ! WC()->session ) {
			return;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		WC()->session->set( self::SESSION, $choices );
	}

	/**
	 * Forget everything (cart emptied after a successful order).
	 */
	public function clear() {
		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION, null );
		}
	}

	/**
	 * Queue a message for the rewards box.
	 *
	 * @param string $message Message.
	 * @param string $type    success|error|info.
	 */
	public function flash( $message, $type = 'info' ) {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		$list = WC()->session->get( self::FLASH );
		$list = is_array( $list ) ? $list : array();
		foreach ( $list as $item ) {
			if ( $item['message'] === $message ) {
				return;
			}
		}
		$list[] = array(
			'message' => (string) $message,
			'type'    => $type,
		);
		WC()->session->set( self::FLASH, $list );
	}

	/**
	 * Take queued messages.
	 *
	 * @return array[]
	 */
	public function take_flash() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return array();
		}
		$list = WC()->session->get( self::FLASH );
		if ( $list ) {
			WC()->session->set( self::FLASH, null );
		}
		return is_array( $list ) ? $list : array();
	}

	// Customer data.

	/**
	 * The logged-in customer's account (null for guests or without one).
	 *
	 * @return object|null
	 */
	public function account() {
		if ( ! is_user_logged_in() ) {
			return null;
		}
		$account = $this->rewards->store()->get_account_by_user( get_current_user_id() );
		return $account && 'active' === $account->status ? $account : null;
	}

	/**
	 * Unpaid order of this session that already holds some of the customer's
	 * balances (a failed payment being retried, or a blocks draft order).
	 *
	 * @return \WC_Order|null
	 */
	private function pending_order() {
		if ( ! function_exists( 'WC' ) || ! WC()->session ) {
			return null;
		}
		foreach ( array( 'store_api_draft_order', 'order_awaiting_payment' ) as $key ) {
			$id = absint( WC()->session->get( $key ) );
			if ( ! $id ) {
				continue;
			}
			$order = wc_get_order( $id );
			if ( $order && $order->has_status( array( 'pending', 'failed', 'checkout-draft' ) ) && (int) $order->get_customer_id() === get_current_user_id() ) {
				return $order;
			}
		}
		return null;
	}

	/**
	 * Amount of a balance already reserved by this session's unpaid order. It
	 * counts as available again, because re-submitting that order reconciles
	 * the deduction instead of taking it twice.
	 *
	 * @param string $type points|credit|gift_card.
	 * @param int    $ref  Account or gift card id.
	 * @return float Points for points, money otherwise.
	 */
	public function reserved( $type, $ref ) {
		$order = $this->pending_order();
		if ( ! $order ) {
			return 0.0;
		}
		$recorded = Order_Redemptions::recorded( $order );
		$key      = $type . ':' . (int) $ref;
		if ( empty( $recorded[ $key ] ) ) {
			return 0.0;
		}
		return 'points' === $type ? (float) $recorded[ $key ]['points'] : (float) $recorded[ $key ]['amount'];
	}

	/**
	 * Points the customer can spend right now.
	 *
	 * @param object|null $account Account.
	 * @return int
	 */
	public function points_available( $account ) {
		if ( ! $account ) {
			return 0;
		}
		return max( 0, (int) $account->points_balance + (int) $this->reserved( 'points', (int) $account->id ) );
	}

	/**
	 * Store credit the customer can spend right now.
	 *
	 * @param object|null $account Account.
	 * @return float
	 */
	public function credit_available( $account ) {
		if ( ! $account ) {
			return 0.0;
		}
		return max( 0.0, round( (float) $account->credit_balance + $this->reserved( 'credit', (int) $account->id ), wc_get_price_decimals() ) );
	}

	// Gift cards.

	/**
	 * Mask a code for display (last 4 characters).
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function mask( $code ) {
		return '••••' . substr( (string) $code, -4 );
	}

	/**
	 * Whether a gift card can't be used because it expired.
	 *
	 * @param object $card Card row.
	 * @return bool
	 */
	public static function is_expired( $card ) {
		if ( 'expired' === $card->status ) {
			return true;
		}
		return ! empty( $card->expires_at ) && strtotime( $card->expires_at . ' UTC' ) < time();
	}

	/**
	 * Look a card up and check that it can pay for this cart.
	 *
	 * @param string $code Code (any format).
	 * @return object|WP_Error Card row (with ->available) or error. Error code tblr_gc_not_found counts as a failed guess.
	 */
	public function check_gift_card( $code ) {
		$code = Rewards_Service::normalize_code( $code );
		$card = '' !== $code ? $this->rewards->store()->get_gift_card_by_code( $code ) : null;
		if ( ! $card ) {
			return new WP_Error( 'tblr_gc_not_found', __( 'This gift card code is not valid.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( 'disabled' === $card->status ) {
			return new WP_Error( 'tblr_gc_disabled', __( 'This gift card has been disabled.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( self::is_expired( $card ) ) {
			return new WP_Error( 'tblr_gc_expired', __( 'This gift card has expired.', 'thought-bulb-loyalty-rewards' ) );
		}
		$currency = get_woocommerce_currency();
		if ( $card->currency && strtoupper( $card->currency ) !== strtoupper( $currency ) ) {
			return new WP_Error(
				'tblr_gc_currency',
				/* translators: 1: gift card currency code, 2: store currency code */
				sprintf( __( 'This gift card is in %1$s and can’t be used to pay in %2$s.', 'thought-bulb-loyalty-rewards' ), $card->currency, $currency )
			);
		}
		$card->available = max( 0.0, round( (float) $card->balance + $this->reserved( 'gift_card', (int) $card->id ), wc_get_price_decimals() ) );
		if ( $card->available <= 0 ) {
			return new WP_Error( 'tblr_gc_empty', __( 'This gift card has no balance left.', 'thought-bulb-loyalty-rewards' ) );
		}
		/**
		 * Last chance to refuse a gift card at checkout.
		 *
		 * @param object|WP_Error $card Card row.
		 */
		return apply_filters( 'tblr_check_gift_card', $card );
	}

	/**
	 * Whether the cart holds gift card products (which can't be paid with gift cards).
	 *
	 * @return bool
	 */
	public function cart_has_gift_cards() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return false;
		}
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item['data'] ) && Products::is_gift_card( $item['data'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Methods that can't pay for gift card products.
	 *
	 * @return string[]
	 */
	private function blocked_for_gift_card_purchases() {
		/**
		 * Reward types that can't be used when the cart contains a gift card product.
		 *
		 * @param string[] $types Types (points|credit|gift_card).
		 */
		return (array) apply_filters( 'tblr_gift_card_purchase_blocked_methods', array( 'gift_card' ) );
	}

	/**
	 * Whether a type is blocked by gift card products in the cart.
	 *
	 * @param string $type Type.
	 * @return bool
	 */
	public function blocked_by_cart( $type ) {
		return in_array( $type, $this->blocked_for_gift_card_purchases(), true ) && $this->cart_has_gift_cards();
	}

	// Actions (shared by the classic form, the Store API and the coupon field).

	/**
	 * Run a box action.
	 *
	 * @param string $action apply_gift_card|remove_gift_card|use_credit|remove_credit|use_points|remove_points.
	 * @param array  $data   code, points.
	 * @return string|WP_Error Success message.
	 */
	public function handle( $action, array $data ) {
		switch ( $action ) {
			case 'apply_gift_card':
				return $this->apply_gift_card( isset( $data['code'] ) ? (string) $data['code'] : '' );
			case 'remove_gift_card':
				return $this->remove_gift_card( isset( $data['code'] ) ? (string) $data['code'] : '' );
			case 'use_credit':
				return $this->use_credit();
			case 'remove_credit':
				return $this->remove_credit();
			case 'use_points':
				return $this->use_points( isset( $data['points'] ) ? $data['points'] : 0 );
			case 'remove_points':
				return $this->remove_points();
		}
		return new WP_Error( 'tblr_action', __( 'Unknown action.', 'thought-bulb-loyalty-rewards' ) );
	}

	/**
	 * Apply a gift card code.
	 *
	 * @param string $code Code.
	 * @return string|WP_Error
	 */
	public function apply_gift_card( $code ) {
		if ( ! $this->enabled( 'gift_card' ) ) {
			return new WP_Error( 'tblr_disabled', __( 'Gift cards can’t be used in this store.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( $this->blocked_by_cart( 'gift_card' ) ) {
			return new WP_Error( 'tblr_gc_for_gc', __( 'Gift cards can’t be used to buy gift cards.', 'thought-bulb-loyalty-rewards' ) );
		}
		$code = Rewards_Service::normalize_code( $code );
		if ( '' === $code ) {
			return new WP_Error( 'tblr_gc_empty_code', __( 'Please enter a gift card code.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( Rate_Limiter::blocked() ) {
			return new WP_Error( 'tblr_rate_limited', Rate_Limiter::message() );
		}
		$choices = $this->choices();
		if ( in_array( $code, $choices['gift_cards'], true ) ) {
			return new WP_Error( 'tblr_gc_applied', __( 'This gift card is already applied.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( count( $choices['gift_cards'] ) >= self::MAX_CARDS ) {
			/* translators: %d: maximum number of gift cards */
			return new WP_Error( 'tblr_gc_max', sprintf( __( 'You can use up to %d gift cards on one order.', 'thought-bulb-loyalty-rewards' ), self::MAX_CARDS ) );
		}
		$card = $this->check_gift_card( $code );
		if ( is_wp_error( $card ) ) {
			if ( 'tblr_gc_not_found' === $card->get_error_code() ) {
				Rate_Limiter::hit();
			}
			return $card;
		}
		$choices['gift_cards'][] = $card->code;
		$this->save_choices( $choices );
		return sprintf(
			/* translators: 1: masked gift card code, 2: available balance */
			__( 'Gift card %1$s applied (balance %2$s).', 'thought-bulb-loyalty-rewards' ),
			self::mask( $card->code ),
			\TBLR\Rewards_Service::money( $card->available, array( 'currency' => $card->currency ) )
		);
	}

	/**
	 * Remove a gift card.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public function remove_gift_card( $code ) {
		$code                  = Rewards_Service::normalize_code( $code );
		$choices               = $this->choices();
		$choices['gift_cards'] = array_values( array_diff( $choices['gift_cards'], array( $code ) ) );
		$this->save_choices( $choices );
		return __( 'Gift card removed.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Use store credit.
	 *
	 * @return string|WP_Error
	 */
	public function use_credit() {
		if ( ! $this->enabled( 'credit' ) || $this->blocked_by_cart( 'credit' ) ) {
			return new WP_Error( 'tblr_disabled', __( 'Store credit can’t be used for this order.', 'thought-bulb-loyalty-rewards' ) );
		}
		$account = $this->account();
		if ( ! $account ) {
			return new WP_Error( 'tblr_login', __( 'Please log in to use your store credit.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( $this->credit_available( $account ) <= 0 ) {
			return new WP_Error( 'tblr_no_credit', __( 'You have no store credit.', 'thought-bulb-loyalty-rewards' ) );
		}
		$choices           = $this->choices();
		$choices['credit'] = true;
		$this->save_choices( $choices );
		return __( 'Your store credit has been applied.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Stop using store credit.
	 *
	 * @return string
	 */
	public function remove_credit() {
		$choices           = $this->choices();
		$choices['credit'] = false;
		$this->save_choices( $choices );
		return __( 'Store credit removed.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Use points.
	 *
	 * @param mixed $points Points requested.
	 * @return string|WP_Error
	 */
	public function use_points( $points ) {
		if ( ! $this->enabled( 'points' ) || $this->blocked_by_cart( 'points' ) ) {
			return new WP_Error( 'tblr_disabled', __( 'Points can’t be used for this order.', 'thought-bulb-loyalty-rewards' ) );
		}
		$account = $this->account();
		if ( ! $account ) {
			return new WP_Error( 'tblr_login', __( 'Please log in to use your points.', 'thought-bulb-loyalty-rewards' ) );
		}
		$points = absint( $points );
		if ( $points <= 0 ) {
			return new WP_Error( 'tblr_points', __( 'Please enter how many points to use.', 'thought-bulb-loyalty-rewards' ) );
		}
		$min = (int) $this->settings->get( 'redeem_min_points' );
		if ( $min > 0 && $points < $min ) {
			/* translators: %s: points, e.g. "500 points" */
			return new WP_Error( 'tblr_points_min', sprintf( __( 'You need to use at least %s.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $min ) ) );
		}
		$available = $this->points_available( $account );
		if ( $points > $available ) {
			/* translators: %s: points, e.g. "500 points" */
			return new WP_Error( 'tblr_points_balance', sprintf( __( 'You only have %s.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $available ) ) );
		}
		$max = $this->max_points();
		if ( $max <= 0 || ( $min > 0 && $max < $min ) ) {
			return new WP_Error( 'tblr_points_none', __( 'Points can’t be used on this order.', 'thought-bulb-loyalty-rewards' ) );
		}
		$message = '';
		if ( $points > $max ) {
			$points = $max;
			/* translators: %s: points, e.g. "500 points" */
			$message = sprintf( __( 'Up to %s can be used on this order, so that many were applied.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $max ) );
		}
		$choices           = $this->choices();
		$choices['points'] = $points;
		$this->save_choices( $choices );
		return $message ? $message : sprintf(
			/* translators: 1: points, e.g. "500 points", 2: money value */
			__( '%1$s applied (%2$s off).', 'thought-bulb-loyalty-rewards' ),
			$this->rewards->points_label( $points ),
			\TBLR\Rewards_Service::money( $this->rewards->points_to_money( $points ) )
		);
	}

	/**
	 * Stop using points.
	 *
	 * @return string
	 */
	public function remove_points() {
		$choices           = $this->choices();
		$choices['points'] = 0;
		$this->save_choices( $choices );
		return __( 'Points removed.', 'thought-bulb-loyalty-rewards' );
	}

	// Cart amounts.

	/**
	 * Items total (after coupons, with tax) that points may pay for. Gift card
	 * products are excluded when points are blocked for them.
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return float
	 */
	public function points_base( $cart ) {
		$skip_gc = in_array( 'points', $this->blocked_for_gift_card_purchases(), true );
		$base    = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( $skip_gc && ! empty( $item['data'] ) && Products::is_gift_card( $item['data'] ) ) {
				continue;
			}
			$base += (float) ( isset( $item['line_total'] ) ? $item['line_total'] : 0 ) + (float) ( isset( $item['line_tax'] ) ? $item['line_tax'] : 0 );
		}
		return max( 0.0, $base );
	}

	/**
	 * Amount still to pay before our fees (items, shipping, taxes, other fees).
	 *
	 * @param \WC_Cart $cart Cart.
	 * @return float
	 */
	private function amount_due( $cart ) {
		$due = (float) $cart->get_cart_contents_total() + (float) $cart->get_cart_contents_tax() + (float) $cart->get_shipping_total() + (float) $cart->get_shipping_tax();
		foreach ( $cart->fees_api()->get_fees() as $id => $fee ) {
			if ( 0 !== strpos( (string) $id, self::FEE ) ) {
				$due += (float) $fee->amount;
			}
		}
		return max( 0.0, $due );
	}

	/**
	 * Most points usable on the current cart (balance, max percent, order total).
	 *
	 * @return int
	 */
	public function max_points() {
		$account = $this->account();
		if ( ! $account || ! WC()->cart ) {
			return 0;
		}
		$cart    = WC()->cart;
		$percent = min( 100, max( 0, (float) $this->settings->get( 'redeem_max_percent' ) ) );
		$cap     = $this->points_base( $cart ) * $percent / 100;
		// Order total without our own fees.
		$due = (float) $cart->get_total( 'edit' );
		foreach ( $cart->get_fees() as $id => $fee ) {
			if ( 0 === strpos( (string) $id, self::FEE ) ) {
				$due -= (float) $fee->total;
			}
		}
		$cap  = min( $cap, max( 0.0, $due ) );
		$rate = (float) $this->settings->get( 'redeem_points_per_unit' );
		$max  = (int) floor( round( $cap * $rate, 6 ) );
		return max( 0, min( $max, $this->points_available( $account ) ) );
	}

	/**
	 * Add our fees. Runs on every cart calculation.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function add_fees( $cart ) {
		$this->requested = array();
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! $cart || $cart->is_empty() ) {
			return;
		}
		$choices = $this->choices();
		if ( ! $choices['points'] && ! $choices['credit'] && ! $choices['gift_cards'] ) {
			return;
		}
		$decimals = wc_get_price_decimals();
		$due      = $this->amount_due( $cart );
		$changed  = false;
		$account  = $this->account();

		// Points first: they are limited to the items, credit and gift cards can also pay shipping and tax.
		if ( $choices['points'] ) {
			$points = 0;
			if ( ! $account || ! $this->enabled( 'points' ) || $this->blocked_by_cart( 'points' ) ) {
				$choices['points'] = 0;
				$changed           = true;
			} else {
				$min       = (int) $this->settings->get( 'redeem_min_points' );
				$available = $this->points_available( $account );
				$percent   = min( 100, max( 0, (float) $this->settings->get( 'redeem_max_percent' ) ) );
				$cap       = min( $this->points_base( $cart ) * $percent / 100, $due );
				$max       = (int) floor( round( $cap * (float) $this->settings->get( 'redeem_points_per_unit' ), 6 ) );
				$points    = min( $choices['points'], $available, $max );
				if ( $points <= 0 || ( $min > 0 && $points < $min ) ) {
					if ( $choices['points'] > $available ) {
						$this->flash( __( 'Your points balance changed, so the points were removed from this order.', 'thought-bulb-loyalty-rewards' ), 'error' );
						$choices['points'] = 0;
						$changed           = true;
					}
					$points = 0;
				}
			}
			$value = $points ? $this->rewards->points_to_money( $points ) : 0;
			if ( $value > 0 ) {
				$this->add_fee(
					$cart,
					'points',
					(int) $account->id,
					/* translators: %s: points, e.g. "500 points" */
					sprintf( __( 'Rewards: %s', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $points ) ),
					$value,
					$points
				);
				$due = max( 0.0, $due - $value );
			}
		}

		if ( $choices['credit'] ) {
			$available = ( $account && $this->enabled( 'credit' ) && ! $this->blocked_by_cart( 'credit' ) ) ? $this->credit_available( $account ) : 0.0;
			if ( $available <= 0 ) {
				$choices['credit'] = false;
				$changed           = true;
				if ( $account ) {
					$this->flash( __( 'Store credit was removed from this order.', 'thought-bulb-loyalty-rewards' ), 'error' );
				}
			} else {
				$amount = round( min( $available, $due ), $decimals );
				if ( $amount > 0 ) {
					$this->add_fee( $cart, 'credit', (int) $account->id, __( 'Store credit', 'thought-bulb-loyalty-rewards' ), $amount );
					$due = max( 0.0, $due - $amount );
				}
			}
		}

		if ( $choices['gift_cards'] ) {
			if ( ! $this->enabled( 'gift_card' ) || $this->blocked_by_cart( 'gift_card' ) ) {
				$choices['gift_cards'] = array();
				$changed               = true;
				$this->flash( __( 'Gift cards can’t be used to buy gift cards, so they were removed from this order.', 'thought-bulb-loyalty-rewards' ), 'error' );
			} else {
				foreach ( $choices['gift_cards'] as $i => $code ) {
					$card = $this->check_gift_card( $code );
					if ( is_wp_error( $card ) ) {
						unset( $choices['gift_cards'][ $i ] );
						$changed = true;
						/* translators: 1: masked gift card code, 2: reason */
						$this->flash( sprintf( __( 'Gift card %1$s was removed: %2$s', 'thought-bulb-loyalty-rewards' ), self::mask( $code ), $card->get_error_message() ), 'error' );
						continue;
					}
					$amount = round( min( (float) $card->available, $due ), $decimals );
					if ( $amount > 0 ) {
						/* translators: %s: masked gift card code */
						$this->add_fee( $cart, 'gift_card', (int) $card->id, sprintf( __( 'Gift card %s', 'thought-bulb-loyalty-rewards' ), self::mask( $card->code ) ), $amount );
						$due = max( 0.0, $due - $amount );
					}
				}
				$choices['gift_cards'] = array_values( $choices['gift_cards'] );
			}
		}

		if ( $changed ) {
			$this->save_choices( $choices );
		}
	}

	/**
	 * Add one fee.
	 *
	 * @param \WC_Cart $cart   Cart.
	 * @param string   $type   points|credit|gift_card.
	 * @param int      $ref    Account or gift card id.
	 * @param string   $name   Label.
	 * @param float    $amount Positive amount.
	 * @param int      $points Points (points type).
	 */
	private function add_fee( $cart, $type, $ref, $name, $amount, $points = 0 ) {
		$id = self::FEE . str_replace( '_', '-', $type ) . '-' . $ref;
		$cart->fees_api()->add_fee(
			array(
				'id'      => $id,
				'name'    => $name,
				'amount'  => -1 * $amount,
				'taxable' => false,
				'tblr'    => array(
					'type'   => $type,
					'ref'    => (int) $ref,
					'points' => (int) $points,
				),
			)
		);
		$this->requested[ $id ] = (float) $amount;
	}

	/**
	 * Our fees are a payment, not a discount: no negative tax is split onto them.
	 *
	 * @param array  $taxes Taxes.
	 * @param object $fee   Fee (WC_Cart_Totals wrapper with ->object).
	 * @return array
	 */
	public function fee_taxes( $taxes, $fee ) {
		if ( isset( $fee->object->id ) && 0 === strpos( (string) $fee->object->id, self::FEE ) ) {
			return array();
		}
		return $taxes;
	}

	/**
	 * WooCommerce caps a negative fee at items + shipping before tax. Gift cards
	 * and credit pay tax too, so extend our fees up to the requested amount,
	 * never below a zero total.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public function extend_fees( $cart ) {
		if ( ! $this->requested ) {
			return;
		}
		$precision = wc_get_price_decimals();
		$total     = (float) $cart->get_total( 'edit' );
		$fee_total = (float) $cart->get_fee_total();
		$changed   = false;
		foreach ( $cart->fees_api()->get_fees() as $id => $fee ) {
			if ( ! isset( $this->requested[ $id ] ) ) {
				continue;
			}
			$applied = -1 * (float) $fee->total;
			$missing = round( $this->requested[ $id ] - $applied, $precision );
			if ( $missing > 0 && $total > 0 ) {
				$extra       = round( min( $missing, $total ), $precision );
				$fee->total  = -1 * round( $applied + $extra, $precision );
				$fee->amount = $fee->total;
				$total      -= $extra;
				$fee_total  -= $extra;
				$changed     = true;
				$applied    += $extra;
			}
			if ( isset( $fee->tblr['type'] ) && 'points' === $fee->tblr['type'] && $applied + 0.00001 < $this->requested[ $id ] ) {
				// Fewer points needed than chosen: charge only what covers the amount.
				$tblr           = $fee->tblr;
				$tblr['points'] = min( (int) $tblr['points'], $this->rewards->money_to_points( $applied ) );
				$fee->tblr      = $tblr;
			}
		}
		if ( $changed ) {
			$cart->set_fee_total( round( $fee_total, $precision ) );
			$cart->set_total( max( 0, round( $total, $precision ) ) );
		}
	}

	/**
	 * Applied redemptions in the current cart.
	 *
	 * @return array[] Each: type, ref, amount, points, name.
	 */
	public function cart_redemptions() {
		$list = array();
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return $list;
		}
		foreach ( WC()->cart->get_fees() as $id => $fee ) {
			if ( empty( $fee->tblr ) || 0 !== strpos( (string) $id, self::FEE ) ) {
				continue;
			}
			$list[] = array(
				'type'   => $fee->tblr['type'],
				'ref'    => (int) $fee->tblr['ref'],
				'points' => (int) $fee->tblr['points'],
				'amount' => -1 * (float) $fee->total,
				'name'   => $fee->name,
			);
		}
		return $list;
	}

	/**
	 * Tag order fee lines so the order knows what to deduct.
	 *
	 * @param \WC_Order_Item_Fee $item     Item.
	 * @param string             $fee_key  Fee key.
	 * @param object             $fee      Cart fee.
	 * @param \WC_Order          $order    Order.
	 */
	public function tag_fee_item( $item, $fee_key, $fee, $order ) {
		unset( $order );
		if ( empty( $fee->tblr ) || ! is_array( $fee->tblr ) || 0 !== strpos( (string) $fee_key, self::FEE ) ) {
			return;
		}
		$item->add_meta_data( '_tblr_type', sanitize_key( $fee->tblr['type'] ), true );
		$item->add_meta_data( '_tblr_ref', (int) $fee->tblr['ref'], true );
		$item->set_taxes( false );
		if ( 'points' === $fee->tblr['type'] ) {
			$item->add_meta_data( '_tblr_points', (int) $fee->tblr['points'], true );
		}
	}
}
