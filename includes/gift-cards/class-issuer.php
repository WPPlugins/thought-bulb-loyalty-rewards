<?php
/**
 * Issues gift cards for paid orders, emails them (now or on the chosen
 * delivery date through Action Scheduler), shows the codes on the order, and
 * disables unused cards when the order is cancelled or refunded.
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

use TBLR\Checkout\Redemption;
use TBLR\Rewards_Service;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Issuer.
 */
class Issuer {

	const SEND_HOOK = 'tblr_send_gift_card';
	const ITEM_META = '_tblr_gift_card_ids';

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
		add_action( 'woocommerce_payment_complete', array( $this, 'issue' ) );
		add_action( 'woocommerce_order_status_processing', array( $this, 'issue' ) );
		add_action( 'woocommerce_order_status_completed', array( $this, 'issue' ) );
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'void_order' ) );
		add_action( 'woocommerce_order_status_refunded', array( $this, 'void_order' ) );
		add_action( 'woocommerce_order_fully_refunded', array( $this, 'void_order' ) );
		add_action( 'woocommerce_order_refunded', array( $this, 'void_refunded_items' ), 10, 2 );
		add_action( self::SEND_HOOK, array( $this, 'send' ) );
		add_action( 'tblr_send_gift_card_email', array( $this, 'send' ) ); // Admin "email the code" button.

		add_action( 'woocommerce_order_item_meta_end', array( $this, 'customer_codes' ), 10, 4 );
		add_action( 'woocommerce_after_order_itemmeta', array( $this, 'admin_codes' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hidden_meta' ) );
	}

	/**
	 * Card value for one unit of a line (price paid before coupons, with tax).
	 *
	 * @param \WC_Order_Item_Product $item  Item.
	 * @param WC_Order               $order Order.
	 * @return float
	 */
	private function unit_value( $item, $order ) {
		$qty   = max( 1, (int) $item->get_quantity() );
		$value = round( ( (float) $item->get_subtotal() + (float) $item->get_subtotal_tax() ) / $qty, wc_get_price_decimals() );
		/**
		 * Value of a gift card bought in an order.
		 *
		 * @param float                  $value Value.
		 * @param \WC_Order_Item_Product $item  Item.
		 * @param WC_Order               $order Order.
		 */
		return (float) apply_filters( 'tblr_gift_card_purchase_value', $value, $item, $order );
	}

	/**
	 * Issue the cards of a paid order (idempotent).
	 *
	 * @param int $order_id Order.
	 */
	public function issue( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order || ( ! $order->is_paid() && ! $order->has_status( array( 'processing', 'completed' ) ) ) ) {
			return;
		}
		$expiry_days = (int) $this->rewards->settings()->get( 'gift_card_expiry_days' );
		$issued      = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product || ( 'yes' !== $item->get_meta( Products::META ) && ! Products::is_gift_card( $item->get_product() ) ) ) {
				continue;
			}
			$qty   = (int) $item->get_quantity() - absint( $order->get_qty_refunded_for_item( $item_id ) );
			$ids   = array_values( array_filter( array_map( 'intval', (array) $item->get_meta( self::ITEM_META ) ) ) );
			$value = $this->unit_value( $item, $order );
			if ( $value <= 0 ) {
				continue;
			}
			$recipient  = strtolower( (string) $item->get_meta( '_tblr_recipient_email' ) );
			$buyer      = strtolower( (string) $order->get_billing_email() );
			$deliver    = (string) $item->get_meta( '_tblr_delivery_date' );
			$delivery   = (string) $item->get_meta( '_tblr_delivery' );
			$delivery   = in_array( $delivery, array( 'link', 'print' ), true ) ? $delivery : 'email';
			$deliver_at = null;
			if ( 'email' !== $delivery ) {
				// The buyer shares the link or prints the card: it is theirs to pass on.
				$recipient = '';
				$deliver   = '';
			}
			if ( $deliver ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $deliver, wp_timezone() );
				if ( $date && $date->getTimestamp() > time() ) {
					$deliver_at = gmdate( 'Y-m-d H:i:s', $date->setTime( 8, 0 )->getTimestamp() );
				}
			}
			for ( $n = 1; $n <= $qty; $n++ ) {
				$external = 'order:' . $order->get_id() . ':' . $item_id . ':' . $n;
				$existing = $this->rewards->store()->get_gift_card_by_external( 'native', $external );
				if ( $existing ) {
					$ids[] = (int) $existing->id;
					continue;
				}
				$id = $this->rewards->create_gift_card(
					array(
						'initial_value'   => $value,
						'balance'         => $value,
						'currency'        => $order->get_currency(),
						'recipient_email' => $recipient ? $recipient : $buyer,
						'recipient_name'  => (string) $item->get_meta( '_tblr_recipient_name' ),
						'purchaser_email' => $buyer,
						'sender_name'     => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
						'message'         => (string) $item->get_meta( '_tblr_message' ),
						'expires_at'      => $expiry_days > 0 ? gmdate( 'Y-m-d H:i:s', time() + $expiry_days * DAY_IN_SECONDS ) : null,
						'order_id'        => $order->get_id(),
						'order_item_id'   => $item_id,
						'deliver_at'      => $deliver_at,
						'delivery'        => $delivery,
						'design'          => (string) $item->get_meta( '_tblr_design' ),
						'source'          => 'native',
						'external_id'     => $external,
						'reason'          => 'issue',
					)
				);
				if ( is_wp_error( $id ) ) {
					/* translators: %s: error */
					$order->add_order_note( sprintf( __( 'Gift card could not be issued: %s', 'thought-bulb-loyalty-rewards' ), $id->get_error_message() ) );
					continue;
				}
				$ids[]    = (int) $id;
				$issued[] = (int) $id;
				/**
				 * Fires after a gift card balance changes (here: issued).
				 *
				 * @param int   $gift_card_id Gift card.
				 * @param float $amount       Amount.
				 * @param float $balance      Balance.
				 * @param array $args         Args.
				 */
				do_action(
					'tblr_gift_card_balance_changed',
					(int) $id,
					$value,
					$value,
					array(
						'reason'   => 'issue',
						'order_id' => $order->get_id(),
					)
				);
				if ( 'email' !== $delivery ) {
					continue; // Link and print cards are handed over by the buyer.
				}
				if ( $deliver_at && function_exists( 'as_schedule_single_action' ) ) {
					as_schedule_single_action( strtotime( $deliver_at . ' UTC' ), self::SEND_HOOK, array( 'gift_card_id' => (int) $id ), 'tblr' );
				} else {
					$this->send( (int) $id );
				}
			}
			$item->update_meta_data( self::ITEM_META, array_values( array_unique( $ids ) ) );
			$item->save();
		}
		if ( $issued ) {
			$labels = array();
			foreach ( $issued as $id ) {
				$card     = $this->rewards->store()->get_gift_card( $id );
				$labels[] = $card ? Redemption::mask( $card->code ) . ' (' . \TBLR\Rewards_Service::money( $card->initial_value, array( 'currency' => $card->currency ) ) . ')' : '#' . $id;
			}
			/* translators: %s: list of gift cards */
			$order->add_order_note( sprintf( __( 'Gift cards issued: %s', 'thought-bulb-loyalty-rewards' ), implode( ', ', $labels ) ) );
		}
	}

	/**
	 * Email a card to its recipient.
	 *
	 * @param int $gift_card_id Card.
	 */
	public function send( $gift_card_id ) {
		$card = $this->rewards->store()->get_gift_card( (int) $gift_card_id );
		if ( ! $card || 'active' !== $card->status || (float) $card->balance <= 0 || ! is_email( $card->recipient_email ) ) {
			return;
		}
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['TBLR_Email_Gift_Card'] ) ) {
			$emails['TBLR_Email_Gift_Card']->trigger( (int) $card->id );
		}
	}

	/**
	 * Disable one card if nobody has spent from it.
	 *
	 * @param object   $card  Card.
	 * @param WC_Order $order Order.
	 * @return bool|null True disabled, false used (kept), null already inactive.
	 */
	private function void_card( $card, WC_Order $order ) {
		if ( 'active' !== $card->status ) {
			return null;
		}
		if ( abs( (float) $card->balance - (float) $card->initial_value ) > 0.004 ) {
			/* translators: 1: masked code, 2: balance */
			$order->add_order_note( sprintf( __( 'Gift card %1$s was already used (balance %2$s), so it stays active.', 'thought-bulb-loyalty-rewards' ), Redemption::mask( $card->code ), \TBLR\Rewards_Service::money( $card->balance, array( 'currency' => $card->currency ) ) ) );
			return false;
		}
		$this->rewards->adjust_gift_card(
			(int) $card->id,
			-1 * (float) $card->balance,
			array(
				'reason'        => 'refund',
				'allow_partial' => true,
				'source'        => 'checkout',
				'external_id'   => 'order:' . $order->get_id() . ':gift-card-void:' . $card->id,
				'order_id'      => $order->get_id(),
				/* translators: %s: order number */
				'note'          => sprintf( __( 'Order #%s cancelled or refunded', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() ),
			)
		);
		$this->rewards->store()->update_gift_card( (int) $card->id, array( 'status' => 'disabled' ) );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::SEND_HOOK, array( 'gift_card_id' => (int) $card->id ), 'tblr' );
		}
		/* translators: %s: masked code */
		$order->add_order_note( sprintf( __( 'Gift card %s disabled.', 'thought-bulb-loyalty-rewards' ), Redemption::mask( $card->code ) ) );
		return true;
	}

	/**
	 * Cancelled / fully refunded: disable all unused cards.
	 *
	 * @param int $order_id Order.
	 */
	public function void_order( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		foreach ( $this->rewards->store()->gift_cards_for_order( $order->get_id() ) as $card ) {
			$this->void_card( $card, $order );
		}
	}

	/**
	 * Partial refund of gift card lines: disable that many unused cards.
	 *
	 * @param int $order_id  Order.
	 * @param int $refund_id Refund.
	 */
	public function void_refunded_items( $order_id, $refund_id ) {
		$order  = wc_get_order( $order_id );
		$refund = wc_get_order( $refund_id );
		if ( ! $order instanceof WC_Order || ! $refund ) {
			return;
		}
		$cards = $this->rewards->store()->gift_cards_for_order( $order->get_id() );
		if ( ! $cards ) {
			return;
		}
		foreach ( $refund->get_items() as $refund_item ) {
			$item_id = (int) $refund_item->get_meta( '_refunded_item_id' );
			$qty     = absint( $refund_item->get_quantity() );
			if ( ! $item_id || ! $qty ) {
				continue;
			}
			$item_cards = array_reverse(
				array_filter(
					$cards,
					static function ( $card ) use ( $item_id ) {
						return (int) $card->order_item_id === $item_id && 'active' === $card->status;
					}
				)
			);
			foreach ( $item_cards as $card ) {
				if ( $qty <= 0 ) {
					break;
				}
				if ( $this->void_card( $card, $order ) ) {
					--$qty;
				}
			}
		}
	}

	/**
	 * Codes on the customer's order view and emails.
	 *
	 * @param int                    $item_id    Item.
	 * @param \WC_Order_Item_Product $item       Item.
	 * @param WC_Order               $order      Order.
	 * @param bool                   $plain_text Plain text email.
	 */
	public function customer_codes( $item_id, $item, $order, $plain_text = false ) {
		unset( $item_id );
		if ( ! $item instanceof \WC_Order_Item_Product || ! $order instanceof WC_Order || 'yes' !== $item->get_meta( Products::META ) ) {
			return;
		}
		$ids = array_filter( array_map( 'intval', (array) $item->get_meta( self::ITEM_META ) ) );
		if ( ! $ids ) {
			if ( ! $order->is_paid() ) {
				$text = __( 'Your gift card will be issued once payment is received.', 'thought-bulb-loyalty-rewards' );
				echo $plain_text ? "\n" . esc_html( $text ) . "\n" : '<p class="tblr-gift-card-pending"><small>' . esc_html( $text ) . '</small></p>';
			}
			return;
		}
		$lines = array();
		foreach ( $ids as $id ) {
			$card = $this->rewards->store()->get_gift_card( $id );
			if ( ! $card ) {
				continue;
			}
			$status = 'active' === $card->status ? '' : ' (' . self::status_label( $card->status ) . ')';
			if ( $card->deliver_at && strtotime( $card->deliver_at . ' UTC' ) > time() ) {
				/* translators: %s: date */
				$status .= ' ' . sprintf( __( '(emailed on %s)', 'thought-bulb-loyalty-rewards' ), wp_date( get_option( 'date_format' ), strtotime( $card->deliver_at . ' UTC' ) ) );
			}
			$lines[] = array( $card->code, $status, $card );
		}
		if ( ! $lines ) {
			return;
		}
		if ( $plain_text ) {
			echo "\n" . esc_html__( 'Gift card codes:', 'thought-bulb-loyalty-rewards' ) . "\n";
			foreach ( $lines as $line ) {
				echo esc_html( $line[0] . $line[1] ) . "\n";
				if ( 'active' === $line[2]->status ) {
					/* translators: %s: link */
					echo esc_html( sprintf( __( 'Gift link: %s', 'thought-bulb-loyalty-rewards' ), Share::url( $line[2] ) ) ) . "\n";
				}
			}
			return;
		}
		echo '<div class="tblr-gift-card-codes"><strong>' . esc_html__( 'Gift card codes:', 'thought-bulb-loyalty-rewards' ) . '</strong><ul>';
		foreach ( $lines as $line ) {
			echo '<li><code class="tblr-code">' . esc_html( $line[0] ) . '</code>' . esc_html( $line[1] );
			if ( 'active' === $line[2]->status ) {
				printf(
					' <span class="tblr-gift-card-links"><a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a> · <a href="%3$s" target="_blank" rel="noopener noreferrer">%4$s</a></span>',
					esc_url( Share::url( $line[2] ) ),
					esc_html__( 'Gift link to share', 'thought-bulb-loyalty-rewards' ),
					esc_url( Share::url( $line[2], true ) ),
					esc_html__( 'Print card', 'thought-bulb-loyalty-rewards' )
				);
			}
			echo '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * Codes under the item in the order admin.
	 *
	 * @param int            $item_id Item.
	 * @param \WC_Order_Item $item    Item.
	 */
	public function admin_codes( $item_id, $item ) {
		unset( $item_id );
		if ( ! $item instanceof \WC_Order_Item_Product || 'yes' !== $item->get_meta( Products::META ) ) {
			return;
		}
		$ids = array_filter( array_map( 'intval', (array) $item->get_meta( self::ITEM_META ) ) );
		if ( ! $ids ) {
			echo '<p><small>' . esc_html__( 'Gift card: issued when the order is paid.', 'thought-bulb-loyalty-rewards' ) . '</small></p>';
			return;
		}
		echo '<div class="tblr-admin-gift-cards"><strong>' . esc_html__( 'Gift cards:', 'thought-bulb-loyalty-rewards' ) . '</strong><ul>';
		foreach ( $ids as $id ) {
			$card = $this->rewards->store()->get_gift_card( $id );
			if ( $card ) {
				printf(
					'<li><code>%1$s</code> %2$s / %3$s · %4$s · <a href="%5$s" target="_blank" rel="noopener noreferrer">%6$s</a></li>',
					esc_html( $card->code ),
					wp_kses_post( wc_price( $card->balance, array( 'currency' => $card->currency ) ) ),
					wp_kses_post( wc_price( $card->initial_value, array( 'currency' => $card->currency ) ) ),
					esc_html( self::status_label( $card->status ) ),
					esc_url( Share::url( $card ) ),
					esc_html__( 'Gift link', 'thought-bulb-loyalty-rewards' )
				);
			}
		}
		echo '</ul></div>';
	}

	/**
	 * Hide our item meta from the default meta list.
	 *
	 * @param string[] $keys Keys.
	 * @return string[]
	 */
	public function hidden_meta( $keys ) {
		return array_merge( $keys, array( self::ITEM_META, Products::META, '_tblr_type', '_tblr_ref', '_tblr_points' ) );
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function status_label( $status ) {
		$labels = array(
			'active'   => __( 'Active', 'thought-bulb-loyalty-rewards' ),
			'disabled' => __( 'Disabled', 'thought-bulb-loyalty-rewards' ),
			'expired'  => __( 'Expired', 'thought-bulb-loyalty-rewards' ),
			'redeemed' => __( 'Used up', 'thought-bulb-loyalty-rewards' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}
}
