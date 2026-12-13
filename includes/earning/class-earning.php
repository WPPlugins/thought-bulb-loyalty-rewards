<?php
/**
 * Earning points: purchases (with reversal on refund/cancel), sign-up,
 * product reviews and birthdays, plus the "earn X points" messages.
 *
 * Every award has a deterministic ledger id (order:{id}:earn, signup:{user},
 * review:{account}:{product}, birthday:{account}:{year}), so hooks firing
 * twice never pay twice.
 *
 * @package TBLR
 */

namespace TBLR\Earning;

use TBLR\Gift_Cards\Products;
use TBLR\Rewards_Service;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Earning.
 */
class Earning {

	const META          = '_tblr_earned';
	const BIRTHDAY_HOOK = 'tblr_birthday_points';

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Product message printed (block + classic templates).
	 *
	 * @var bool
	 */
	private $product_message_done = false;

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
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 20, 4 );
		add_action( 'woocommerce_order_refunded', array( $this, 'order_refunded' ), 10, 2 );
		add_action( 'user_register', array( $this, 'signup' ), 20 );
		add_action( 'comment_post', array( $this, 'review_posted' ), 20, 2 );
		add_action( 'transition_comment_status', array( $this, 'review_status' ), 10, 3 );
		add_action( 'init', array( $this, 'schedule_birthdays' ), 20 );
		add_action( self::BIRTHDAY_HOOK, array( $this, 'run_birthdays' ) );

		add_filter( 'tblr_cart_earn_points', array( $this, 'cart_points' ), 10, 2 );
		add_action( 'woocommerce_single_product_summary', array( $this, 'print_product_message' ), 25 );
		add_filter( 'render_block', array( $this, 'product_block_message' ), 10, 2 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'order_view' ) );
	}

	/**
	 * Settings shortcut.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function setting( $key ) {
		return $this->rewards->settings()->get( $key );
	}

	/**
	 * Whether earning is on.
	 *
	 * @return bool
	 */
	public function enabled() {
		return $this->rewards->settings()->on( 'earn_enabled' );
	}

	/**
	 * Order statuses that earn points.
	 *
	 * @return string[]
	 */
	public function earn_statuses() {
		$statuses = 'processing' === $this->setting( 'earn_on_status' ) ? array( 'processing', 'completed' ) : array( 'completed' );
		/**
		 * Order statuses at which purchase points are given.
		 *
		 * @param string[] $statuses Statuses (without wc-).
		 */
		return (array) apply_filters( 'tblr_earn_statuses', $statuses );
	}

	// Purchases.

	/**
	 * Amount of an order that earns points: item totals after coupons (no
	 * tax, shipping or gift card products) minus the value paid with points.
	 *
	 * @param WC_Order $order Order.
	 * @return float
	 */
	public function order_base( WC_Order $order ) {
		$base = 0.0;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			if ( 'yes' === $item->get_meta( Products::META ) || Products::is_gift_card( $item->get_product() ) ) {
				continue;
			}
			$base += (float) $item->get_total();
		}
		foreach ( $order->get_fees() as $fee ) {
			if ( 'points' === $fee->get_meta( '_tblr_type' ) ) {
				$base += (float) $fee->get_total(); // Negative.
			}
		}
		/**
		 * Amount of an order that earns points.
		 *
		 * @param float    $base  Amount.
		 * @param WC_Order $order Order.
		 */
		return max( 0.0, (float) apply_filters( 'tblr_order_earn_base', $base, $order ) );
	}

	/**
	 * Order status change: earn, or reverse on cancel/refund.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old.
	 * @param string   $to       New.
	 * @param WC_Order $order    Order.
	 */
	public function order_status_changed( $order_id, $from, $to, $order = null ) {
		unset( $from );
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( in_array( $to, $this->earn_statuses(), true ) ) {
			$this->award_order( $order );
		} elseif ( in_array( $to, array( 'cancelled', 'refunded' ), true ) ) {
			$this->reverse( $order, 1.0, 'order:' . $order->get_id() . ':earn-' . $to . ':' . $this->award_count( $order ) );
		}
	}

	/**
	 * Earn record of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{account:int,points:int,base:float,reversed:int,awards:int}|null
	 */
	public static function earned( WC_Order $order ) {
		$data = $order->get_meta( self::META );
		return is_array( $data ) ? wp_parse_args(
			$data,
			array(
				'account'  => 0,
				'points'   => 0,
				'base'     => 0.0,
				'reversed' => 0,
				'awards'   => 1,
			)
		) : null;
	}

	/**
	 * How many times this order has earned (an order reinstated after a
	 * cancellation earns again).
	 *
	 * @param WC_Order $order Order.
	 * @return int
	 */
	private function award_count( WC_Order $order ) {
		$earned = self::earned( $order );
		return $earned ? (int) $earned['awards'] : 0;
	}

	/**
	 * Give purchase points for an order.
	 *
	 * @param WC_Order $order Order.
	 */
	public function award_order( WC_Order $order ) {
		if ( ! $this->enabled() || $order instanceof \WC_Order_Refund || \TBLR\Import\Manager::quiet() ) {
			return;
		}
		$earned = self::earned( $order );
		if ( $earned && $earned['reversed'] < $earned['points'] ) {
			return; // Already earned and not taken back.
		}
		$awards = $earned ? (int) $earned['awards'] + 1 : 1;
		$email  = (string) $order->get_billing_email();
		if ( ! $order->get_customer_id() && ! is_email( $email ) ) {
			return;
		}
		$account = $this->rewards->find_or_create_account(
			(int) $order->get_customer_id(),
			$email,
			array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
			)
		);
		if ( is_wp_error( $account ) || 'active' !== $account->status ) {
			return;
		}
		$base   = $this->order_base( $order );
		$points = $this->rewards->points_for_amount( $base, $account );
		/**
		 * Points given for an order.
		 *
		 * @param int      $points  Points.
		 * @param WC_Order $order   Order.
		 * @param object   $account Account.
		 */
		$points = (int) apply_filters( 'tblr_order_earn_points', $points, $order, $account );
		if ( $points <= 0 ) {
			return;
		}
		$result = $this->rewards->award_points(
			(int) $account->id,
			$points,
			'earn',
			array(
				'source'      => 'order',
				'external_id' => 'order:' . $order->get_id() . ':earn' . ( $awards > 1 ? ':' . $awards : '' ),
				'order_id'    => $order->get_id(),
				/* translators: %s: order number */
				'note'        => sprintf( __( 'Order #%s', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return;
		}
		$order->update_meta_data(
			self::META,
			array(
				'account'  => (int) $account->id,
				'points'   => $points,
				'base'     => $base,
				'reversed' => 0,
				'awards'   => $awards,
			)
		);
		$order->save();
		if ( null !== $result ) {
			/* translators: %s: points, e.g. "120 points" */
			$order->add_order_note( sprintf( __( 'Rewards: the customer earned %s.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $points ) ) );
		}
	}

	/**
	 * Take back a share of the points earned by an order.
	 *
	 * @param WC_Order $order       Order.
	 * @param float    $share       0–1 of the earned points (1 = whatever is left).
	 * @param string   $external_id Ledger id.
	 */
	private function reverse( WC_Order $order, $share, $external_id ) {
		$earned = self::earned( $order );
		if ( ! $earned || $earned['points'] <= 0 ) {
			return;
		}
		$left = (int) $earned['points'] - (int) $earned['reversed'];
		if ( $left <= 0 ) {
			return;
		}
		$points = $share >= 1 ? $left : min( $left, (int) round( $earned['points'] * $share ) );
		if ( $points <= 0 ) {
			return;
		}
		// The balance may go below zero: points already spent are owed back.
		$result = $this->rewards->adjust(
			(int) $earned['account'],
			'points',
			-$points,
			array(
				'reason'      => 'refund',
				'source'      => 'order',
				'external_id' => $external_id,
				'order_id'    => $order->get_id(),
				'lifetime'    => false,
				/* translators: %s: order number */
				'note'        => sprintf( __( 'Order #%s refunded or cancelled', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return;
		}
		$earned['reversed'] = (int) $earned['reversed'] + $points;
		$order->update_meta_data( self::META, $earned );
		$order->save();
		if ( null !== $result ) {
			/* translators: %s: points, e.g. "120 points" */
			$order->add_order_note( sprintf( __( 'Rewards: %s earned with this order were taken back.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $points ) ) );
		}
	}

	/**
	 * Refund: take back points in proportion to what was refunded.
	 *
	 * @param int $order_id  Order.
	 * @param int $refund_id Refund.
	 */
	public function order_refunded( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $order instanceof WC_Order || ! $refund || ! self::earned( $order ) ) {
			return;
		}
		$earned = self::earned( $order );
		$ext    = 'order:' . $order->get_id() . ':earn-refund:' . (int) $refund_id;
		if ( (float) $order->get_remaining_refund_amount() <= 0 && (float) $order->get_total() > 0 ) {
			$this->reverse( $order, 1.0, $ext );
			return;
		}
		$items = 0.0;
		foreach ( $refund->get_items() as $refund_item ) {
			if ( ! $refund_item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$original = $order->get_item( (int) $refund_item->get_meta( '_refunded_item_id' ) );
			if ( $original && 'yes' === $original->get_meta( Products::META ) ) {
				continue;
			}
			$items += abs( (float) $refund_item->get_total() );
		}
		if ( $items > 0 && $earned['base'] > 0 ) {
			$share = $items / (float) $earned['base'];
		} elseif ( (float) $order->get_total() > 0 ) {
			$share = abs( (float) $refund->get_amount() ) / (float) $order->get_total();
		} else {
			return;
		}
		$this->reverse( $order, min( 1.0, $share ), $ext );
	}

	// Other ways to earn.

	/**
	 * Sign-up bonus.
	 *
	 * @param int $user_id User.
	 */
	public function signup( $user_id ) {
		if ( \TBLR\Import\Manager::quiet() ) {
			return; // Accounts created by an import are not new sign-ups.
		}
		$points = (int) $this->setting( 'earn_signup_points' );
		/**
		 * Whether a new user gets the sign-up bonus.
		 *
		 * @param bool $give    Give.
		 * @param int  $user_id User.
		 */
		if ( ! $this->enabled() || $points <= 0 || ! apply_filters( 'tblr_award_signup_bonus', true, $user_id ) ) {
			return;
		}
		$account = $this->rewards->account_for_user( $user_id );
		if ( ! $account || 'active' !== $account->status ) {
			return;
		}
		$this->rewards->award_points(
			(int) $account->id,
			$points,
			'signup',
			array(
				'source'      => 'earn',
				'external_id' => 'signup:' . (int) $user_id,
				'note'        => __( 'Welcome bonus', 'thought-bulb-loyalty-rewards' ),
			)
		);
	}

	/**
	 * New approved review.
	 *
	 * @param int        $comment_id Comment.
	 * @param int|string $approved   1 when approved.
	 */
	public function review_posted( $comment_id, $approved ) {
		if ( 1 === (int) $approved ) {
			$this->award_review( $comment_id );
		}
	}

	/**
	 * Review approved later.
	 *
	 * @param string      $new_status New.
	 * @param string      $old_status Old.
	 * @param \WP_Comment $comment    Comment.
	 */
	public function review_status( $new_status, $old_status, $comment ) {
		if ( 'approved' === $new_status && 'approved' !== $old_status && $comment instanceof \WP_Comment ) {
			$this->award_review( (int) $comment->comment_ID );
		}
	}

	/**
	 * Review points: once per product per customer, verified owners only.
	 *
	 * @param int $comment_id Comment.
	 */
	public function award_review( $comment_id ) {
		$points = (int) $this->setting( 'earn_review_points' );
		if ( ! $this->enabled() || $points <= 0 ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment || (int) $comment->comment_parent > 0 || ! in_array( $comment->comment_type, array( 'review', 'comment', '' ), true ) ) {
			return;
		}
		$product_id = (int) $comment->comment_post_ID;
		if ( 'product' !== get_post_type( $product_id ) ) {
			return;
		}
		$user_id = (int) $comment->user_id;
		$email   = strtolower( (string) $comment->comment_author_email );
		if ( ! wc_customer_bought_product( $email, $user_id, $product_id ) ) {
			return;
		}
		$account = $this->rewards->find_or_create_account( $user_id, $email );
		if ( is_wp_error( $account ) || 'active' !== $account->status ) {
			return;
		}
		/**
		 * Whether a native WooCommerce review earns points. Add-ons that take
		 * reviews from another service (Pro: Yotpo) use this so a customer is
		 * paid once per product, whichever source the review came from.
		 *
		 * @param bool        $award      Award.
		 * @param \WP_Comment $comment    Review.
		 * @param object      $account    Rewards account.
		 * @param int         $product_id Product.
		 */
		if ( ! apply_filters( 'tblr_award_native_review', true, $comment, $account, $product_id ) ) {
			return;
		}
		$this->rewards->award_points(
			(int) $account->id,
			$points,
			'review',
			array(
				'source'      => 'earn',
				'external_id' => 'review:' . (int) $account->id . ':' . $product_id,
				/* translators: %s: product name */
				'note'        => sprintf( __( 'Review of %s', 'thought-bulb-loyalty-rewards' ), get_the_title( $product_id ) ),
			)
		);
	}

	/**
	 * Daily birthday job (Action Scheduler). Checked once a day.
	 */
	public function schedule_birthdays() {
		if ( ! function_exists( 'as_has_scheduled_action' ) || get_transient( 'tblr_birthday_check' ) ) {
			return;
		}
		set_transient( 'tblr_birthday_check', 1, DAY_IN_SECONDS );
		if ( ! as_has_scheduled_action( self::BIRTHDAY_HOOK, array(), 'tblr' ) ) {
			$next = current_datetime()->modify( 'tomorrow' )->setTime( 0, 15 )->getTimestamp();
			as_schedule_recurring_action( $next, DAY_IN_SECONDS, self::BIRTHDAY_HOOK, array(), 'tblr' );
		}
	}

	/**
	 * Give birthday points to everyone whose birthday is today (site time).
	 */
	public function run_birthdays() {
		$points = (int) $this->setting( 'earn_birthday_points' );
		if ( ! $this->enabled() || $points <= 0 ) {
			return;
		}
		$today = current_datetime();
		$month = (int) $today->format( 'n' );
		$day   = (int) $today->format( 'j' );
		$days  = array( $day );
		if ( 2 === $month && 28 === $day && ! (int) $today->format( 'L' ) ) {
			$days[] = 29; // Leap day birthdays are celebrated on 28 February.
		}
		$year    = $today->format( 'Y' );
		$started = time();
		$after   = 0;
		do {
			$rows  = $this->rewards->store()->accounts_with_birthday( $month, $days, $after, 200 );
			$count = count( $rows );
			foreach ( $rows as $account ) {
				$after = (int) $account->id;
				$this->rewards->award_points(
					(int) $account->id,
					$points,
					'birthday',
					array(
						'source'      => 'earn',
						'external_id' => 'birthday:' . (int) $account->id . ':' . $year,
						'note'        => __( 'Happy birthday!', 'thought-bulb-loyalty-rewards' ),
					)
				);
			}
			if ( $rows && time() - $started > 20 ) {
				// Continue in a fresh request; ledger ids make the re-run safe.
				if ( function_exists( 'as_enqueue_async_action' ) ) {
					as_enqueue_async_action( self::BIRTHDAY_HOOK, array(), 'tblr' );
				}
				return;
			}
		} while ( 200 === $count );
	}

	// Messages.

	/**
	 * Points for the current cart.
	 *
	 * @param int      $points Points.
	 * @param \WC_Cart $cart   Cart.
	 * @return int
	 */
	public function cart_points( $points, $cart ) {
		if ( ! $this->enabled() || ! $cart ) {
			return 0;
		}
		$base = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item['data'] ) && Products::is_gift_card( $item['data'] ) ) {
				continue;
			}
			$base += isset( $item['line_total'] ) ? (float) $item['line_total'] : 0.0;
		}
		foreach ( $cart->get_fees() as $id => $fee ) {
			if ( 0 === strpos( (string) $id, 'tblr-points-' ) ) {
				$base += (float) $fee->total;
			}
		}
		$account = is_user_logged_in() ? $this->rewards->store()->get_account_by_user( get_current_user_id() ) : null;
		return $this->rewards->points_for_amount( max( 0.0, $base ), $account );
	}

	/**
	 * Earn message for a product.
	 *
	 * @param \WC_Product $product Product.
	 * @return string HTML.
	 */
	public function product_message( $product ) {
		if ( ! $this->enabled() || ! $product instanceof \WC_Product || Products::is_gift_card( $product ) ) {
			return '';
		}
		$account = is_user_logged_in() ? $this->rewards->store()->get_account_by_user( get_current_user_id() ) : null;
		if ( $product->is_type( 'variable' ) ) {
			$min = $this->rewards->points_for_amount( (float) wc_get_price_excluding_tax( $product, array( 'price' => $product->get_variation_price( 'min' ) ) ), $account );
			$max = $this->rewards->points_for_amount( (float) wc_get_price_excluding_tax( $product, array( 'price' => $product->get_variation_price( 'max' ) ) ), $account );
		} else {
			$min = $this->rewards->points_for_amount( (float) wc_get_price_excluding_tax( $product ), $account );
			$max = $min;
		}
		if ( $max <= 0 ) {
			return '';
		}
		if ( $min === $max ) {
			$text = sprintf(
				/* translators: %s: points, e.g. "120 points" */
				esc_html__( 'Earn %s with this purchase.', 'thought-bulb-loyalty-rewards' ),
				'<strong>' . esc_html( $this->rewards->points_label( $max ) ) . '</strong>'
			);
		} else {
			$text = sprintf(
				/* translators: 1: smallest number of points, 2: points, e.g. "120 points" */
				esc_html__( 'Earn %1$s–%2$s with this purchase.', 'thought-bulb-loyalty-rewards' ),
				'<strong>' . esc_html( number_format_i18n( $min ) ),
				esc_html( $this->rewards->points_label( $max ) ) . '</strong>'
			);
		}
		$html = '<p class="tblr-earn-message">' . $text . '</p>';
		/**
		 * Filter the "earn X points" message on product pages (return '' to hide it).
		 *
		 * @param string      $html    HTML.
		 * @param \WC_Product $product Product.
		 * @param int         $min     Fewest points.
		 * @param int         $max     Most points.
		 */
		return (string) apply_filters( 'tblr_product_earn_message', $html, $product, $min, $max );
	}

	/**
	 * Classic product template.
	 */
	public function print_product_message() {
		global $product;
		if ( $this->product_message_done ) {
			return;
		}
		$this->product_message_done = true;
		wp_enqueue_style( 'tblr-frontend' );
		echo wp_kses_post( $this->product_message( $product ) );
	}

	/**
	 * Block product template: before the add to cart form.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public function product_block_message( $content, $block ) {
		if ( $this->product_message_done || empty( $block['blockName'] ) || 'woocommerce/add-to-cart-form' !== $block['blockName'] || ! is_product() ) {
			return $content;
		}
		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return $content;
		}
		$this->product_message_done = true;
		wp_enqueue_style( 'tblr-frontend' );
		return wp_kses_post( $this->product_message( $product ) ) . $content;
	}

	/**
	 * Customer's order view: points earned (or to be earned).
	 *
	 * @param WC_Order $order Order.
	 */
	public function order_view( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		$earned = self::earned( $order );
		if ( $earned && $earned['points'] > 0 ) {
			$net = (int) $earned['points'] - (int) $earned['reversed'];
			if ( $net > 0 ) {
				/* translators: %s: points, e.g. "120 points" */
				echo '<p class="tblr-order-points">' . esc_html( sprintf( __( 'You earned %s with this order.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $net ) ) ) . '</p>';
			}
			return;
		}
		if ( ! $this->enabled() || $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) {
			return;
		}
		$points = $this->rewards->points_for_amount( $this->order_base( $order ), $order->get_customer_id() ? $this->rewards->store()->get_account_by_user( $order->get_customer_id() ) : null );
		if ( $points > 0 ) {
			/* translators: %s: points, e.g. "120 points" */
			echo '<p class="tblr-order-points">' . esc_html( sprintf( __( 'You’ll earn %s when this order is complete.', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( $points ) ) ) . '</p>';
		}
	}
}
