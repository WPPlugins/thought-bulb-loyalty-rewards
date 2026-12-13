<?php
/**
 * GDPR: personal data exporter + eraser, and privacy policy text.
 *
 * Erasing removes the rewards account and its points/credit history. Gift
 * cards are a financial liability owned by whoever holds the code, so they
 * are kept but stripped of personal data.
 *
 * @package TBLR
 */

namespace TBLR;

use TBLR\Data\Store;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy.
 */
class Privacy {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'policy_text' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( $this, 'export_order' ), 10, 2 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'erase_order' ) );
	}

	/**
	 * Gift card recipient details stored on order items.
	 *
	 * @return array<string,string> Meta key => label.
	 */
	private function order_item_fields() {
		return array(
			'_tblr_recipient_name'  => __( 'Gift card recipient name', 'thought-bulb-loyalty-rewards' ),
			'_tblr_recipient_email' => __( 'Gift card recipient email', 'thought-bulb-loyalty-rewards' ),
			'_tblr_message'         => __( 'Gift card message', 'thought-bulb-loyalty-rewards' ),
		);
	}

	/**
	 * Add gift card recipient details to WooCommerce's order export.
	 *
	 * @param array     $data  Personal data (name/value pairs).
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public function export_order( $data, $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return $data;
		}
		foreach ( $order->get_items() as $item ) {
			foreach ( $this->order_item_fields() as $key => $label ) {
				$value = (string) $item->get_meta( $key );
				if ( '' !== $value ) {
					$data[] = array(
						'name'  => $label,
						'value' => $value,
					);
				}
			}
		}
		return $data;
	}

	/**
	 * Remove gift card recipient details when WooCommerce anonymizes an order.
	 *
	 * @param \WC_Order $order Order.
	 */
	public function erase_order( $order ) {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( $order->get_items() as $item ) {
			$changed = false;
			foreach ( array_keys( $this->order_item_fields() ) as $key ) {
				if ( $item->meta_exists( $key ) ) {
					$item->delete_meta_data( $key );
					$changed = true;
				}
			}
			if ( $changed ) {
				$item->save();
			}
		}
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['thought-bulb-loyalty-rewards'] = array(
			'exporter_friendly_name' => __( 'Loyalty & rewards', 'thought-bulb-loyalty-rewards' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['thought-bulb-loyalty-rewards'] = array(
			'eraser_friendly_name' => __( 'Loyalty & rewards', 'thought-bulb-loyalty-rewards' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Account for an email (direct or via the user).
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	private function account_for_email( $email ) {
		$account = $this->store->get_account_by_email( $email );
		if ( ! $account ) {
			$user    = get_user_by( 'email', $email );
			$account = $user ? $this->store->get_account_by_user( $user->ID ) : null;
		}
		return $account;
	}

	/**
	 * Export.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public function export( $email ) {
		$data    = array();
		$account = $this->account_for_email( $email );
		if ( $account ) {
			$data[] = array(
				'group_id'    => 'tblr-account',
				'group_label' => __( 'Rewards account', 'thought-bulb-loyalty-rewards' ),
				'item_id'     => 'tblr-account-' . $account->id,
				'data'        => array(
					array(
						'name'  => __( 'Points balance', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->points_balance,
					),
					array(
						'name'  => __( 'Store credit', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->credit_balance,
					),
					array(
						'name'  => __( 'VIP tier', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->tier,
					),
					array(
						'name'  => __( 'Birthday', 'thought-bulb-loyalty-rewards' ),
						'value' => (string) $account->birthday,
					),
					array(
						'name'  => __( 'Referral code', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->referral_code,
					),
					array(
						'name'  => __( 'Referred by', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->referred_by_email,
					),
					array(
						'name'  => __( 'Points earned (lifetime)', 'thought-bulb-loyalty-rewards' ),
						'value' => $account->points_lifetime,
					),
				),
			);
			foreach ( $this->store->ledger_for_account( (int) $account->id ) as $entry ) {
				$data[] = array(
					'group_id'    => 'tblr-history',
					'group_label' => __( 'Rewards history', 'thought-bulb-loyalty-rewards' ),
					'item_id'     => 'tblr-ledger-' . $entry->id,
					'data'        => array(
						array(
							'name'  => __( 'Date', 'thought-bulb-loyalty-rewards' ),
							'value' => $entry->created_at,
						),
						array(
							'name'  => __( 'Type', 'thought-bulb-loyalty-rewards' ),
							'value' => $entry->kind,
						),
						array(
							'name'  => __( 'Amount', 'thought-bulb-loyalty-rewards' ),
							'value' => $entry->amount,
						),
						array(
							'name'  => __( 'Description', 'thought-bulb-loyalty-rewards' ),
							'value' => $entry->note,
						),
					),
				);
			}
		}
		foreach ( $this->store->gift_cards_for_email( $email ) as $card ) {
			$data[] = array(
				'group_id'    => 'tblr-gift-cards',
				'group_label' => __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
				'item_id'     => 'tblr-gc-' . $card->id,
				'data'        => array_values(
					array_filter(
						array(
							array(
								'name'  => __( 'Card ending', 'thought-bulb-loyalty-rewards' ),
								'value' => substr( $card->code, -4 ),
							),
							array(
								'name'  => __( 'Balance', 'thought-bulb-loyalty-rewards' ),
								'value' => $card->balance . ' ' . $card->currency,
							),
							array(
								'name'  => __( 'Initial value', 'thought-bulb-loyalty-rewards' ),
								'value' => $card->initial_value . ' ' . $card->currency,
							),
							array(
								'name'  => __( 'Status', 'thought-bulb-loyalty-rewards' ),
								'value' => $card->status,
							),
							array(
								'name'  => __( 'Bought by', 'thought-bulb-loyalty-rewards' ),
								'value' => trim( $card->sender_name . ' ' . $card->purchaser_email ),
							),
							array(
								'name'  => __( 'Sent to', 'thought-bulb-loyalty-rewards' ),
								'value' => trim( $card->recipient_name . ' ' . $card->recipient_email ),
							),
							array(
								'name'  => __( 'Message', 'thought-bulb-loyalty-rewards' ),
								'value' => (string) $card->message,
							),
							array(
								'name'  => __( 'Order', 'thought-bulb-loyalty-rewards' ),
								'value' => $card->order_id ? '#' . $card->order_id : '',
							),
							array(
								'name'  => __( 'Expires', 'thought-bulb-loyalty-rewards' ),
								'value' => (string) $card->expires_at,
							),
						),
						static function ( $row ) {
							return '' !== (string) $row['value'];
						}
					)
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public function erase( $email ) {
		$removed  = 0;
		$retained = 0;
		$messages = array();
		$account  = $this->account_for_email( $email );
		if ( $account ) {
			$this->store->delete_account( (int) $account->id );
			++$removed;
			/**
			 * Fires after a rewards account was erased (personal data eraser).
			 *
			 * @param string $email   Email the erasure was requested for.
			 * @param object $account Account row as it was before deletion.
			 */
			do_action( 'tblr_account_erased', $email, $account );
		}
		foreach ( $this->store->gift_cards_for_email( $email ) as $card ) {
			$this->store->update_gift_card(
				(int) $card->id,
				array(
					'recipient_email' => '',
					'purchaser_email' => '',
					'recipient_name'  => '',
					'sender_name'     => '',
					'user_id'         => 0,
					'message'         => null,
				)
			);
			++$retained;
		}
		if ( $retained ) {
			$messages[] = __( 'Gift cards were kept (their balance belongs to whoever holds the code) but personal details were removed from them.', 'thought-bulb-loyalty-rewards' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}

	/**
	 * Suggested privacy policy text.
	 */
	public function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text = '<p>' . __( 'If you join our rewards program we store your points and store credit balance, how you earned and spent them, your VIP tier, your referral code, who referred you and, if you give it to us, your birthday. When you open a friend’s referral link we store a cookie (tblr_ref) with their referral code for up to 30 days so they can be rewarded for your first order. When you buy a gift card for someone we store their name, email address and your message to send them the card. If you moved with us from our previous store, your balance was imported from that store’s rewards app. Gift cards are linked to the email of the person who bought or received them.', 'thought-bulb-loyalty-rewards' ) . '</p>';
		if ( Lifecycle::subscribed() ) {
			$text .= '<p>' . __( 'A store manager has subscribed this site to setup emails from Thought Bulb, the maker of the rewards plugin. Their email address, the site name, address, country and language, and which setup steps have been completed are sent to Thought Bulb (thoughtbulb.dev), which sends the emails through Loops (loops.so). No customer data is included.', 'thought-bulb-loyalty-rewards' ) . '</p>';
		}
		wp_add_privacy_policy_content( 'Thought Bulb Loyalty & Rewards', wp_kses_post( $text ) );
	}
}
