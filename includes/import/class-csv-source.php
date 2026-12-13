<?php
/**
 * Generic CSV import with manual column mapping (free).
 *
 * Works for any app's export: the merchant picks what the file holds
 * (balances, transaction history or gift cards) and which column is which.
 * Thought Bulb Loyalty & Rewards' own balance export is recognised automatically.
 *
 * @package TBLR
 */

namespace TBLR\Import;

defined( 'ABSPATH' ) || exit;

/**
 * CSV source.
 */
class Csv_Source extends Abstract_Source {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'csv';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'CSV file (any app)', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Upload any CSV of customer balances, points / store credit history or gift cards and choose which column is which. Use this for apps without a preset (BON, Growave, Joy, Stamped…) or your own spreadsheet.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * The merchant chooses the entity.
	 *
	 * @return string
	 */
	public function entity() {
		return 'config';
	}

	/**
	 * Platform depends on the user's choice.
	 *
	 * @return string
	 */
	public function platform() {
		return 'config';
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'entity'        => array(
				'label'   => __( 'This file contains', 'thought-bulb-loyalty-rewards' ),
				'type'    => 'select',
				'options' => array(
					'balances'     => __( 'One row per customer (points / store credit balance, VIP tier)', 'thought-bulb-loyalty-rewards' ),
					'transactions' => __( 'One row per transaction (points or credit history)', 'thought-bulb-loyalty-rewards' ),
					'gift_cards'   => __( 'One row per gift card', 'thought-bulb-loyalty-rewards' ),
				),
				'default' => 'balances',
			),
			'tx_kind'       => array(
				'label'   => __( 'Transactions without a type column are', 'thought-bulb-loyalty-rewards' ),
				'type'    => 'select',
				'options' => array(
					'points' => __( 'Points', 'thought-bulb-loyalty-rewards' ),
					'credit' => __( 'Store credit', 'thought-bulb-loyalty-rewards' ),
				),
				'default' => 'points',
			),
			'tx_apply'      => self::tx_apply_field(),
			'id_platform'   => array(
				'label'   => __( 'Customer IDs in this file come from', 'thought-bulb-loyalty-rewards' ),
				'type'    => 'select',
				'options' => array(
					'shopify'     => __( 'Shopify', 'thought-bulb-loyalty-rewards' ),
					'woocommerce' => __( 'This WooCommerce store', 'thought-bulb-loyalty-rewards' ),
					'generic'     => __( 'Somewhere else (match by email only)', 'thought-bulb-loyalty-rewards' ),
				),
				'default' => 'shopify',
			),
			'balance_mode'  => self::balance_mode_field(),
			'multiplier'    => self::multiplier_field(),
			'skip_inactive' => self::skip_inactive_field(),
		);
	}

	/**
	 * Aliases (for the default entity; the Manager asks aliases_for() per entity).
	 *
	 * @return array
	 */
	public function column_aliases() {
		return array();
	}

	/**
	 * Header aliases per entity: our own export + the most common app headers.
	 *
	 * @param string $entity Entity.
	 * @return array<string,string[]>
	 */
	public static function aliases_for( $entity ) {
		$customer = array(
			'email'        => array( 'email', 'customer email', 'customer_email', 'e-mail', 'email address', 'user_email' ),
			'customer_ref' => array( 'customer id', 'customer_id', 'shopify customer id', 'platform customer id', 'user_id', 'customer external id' ),
		);
		switch ( $entity ) {
			case 'transactions':
				return $customer + array(
					'kind'       => array( 'type', 'kind', 'currency type', 'balance type' ),
					'amount'     => array( 'amount', 'points', 'points_amount', 'points amount', 'points approved', 'points change', 'change', 'credits_amount', 'value' ),
					'tx_date'    => array( 'date', 'created at', 'created_at', 'applied_at', 'transaction date', 'timestamp' ),
					'tx_ref'     => array( 'transaction id', 'transaction_id', 'id', 'activity id' ),
					'note'       => array( 'description', 'note', 'activity title', 'reason', 'external_note', 'internal_note', 'source' ),
					'expires_at' => array( 'expires at', 'expires_at', 'expiry', 'expiration date' ),
				);
			case 'gift_cards':
				return array(
					'gc_code'      => array( 'code', 'gift card code', 'full code', 'card code' ),
					'gc_last'      => array( 'last characters', 'last 4', 'last4', 'last_characters', 'masked code' ),
					'gc_ref'       => array( 'id', 'gift card id', 'gift_card_id' ),
					'gc_initial'   => array( 'initial balance', 'initial value', 'initial_value', 'original value', 'amount issued' ),
					'gc_balance'   => array( 'current balance', 'balance', 'remaining balance', 'value' ),
					'gc_currency'  => array( 'currency', 'currency code' ),
					'gc_expires'   => array( 'expires on', 'expires_on', 'expires at', 'expiry date', 'expiration date' ),
					'gc_status'    => array( 'activated?', 'enabled?', 'enabled', 'status', 'active' ),
					'gc_recipient' => array( 'recipient email', 'customer email', 'email' ),
					'gc_purchaser' => array( 'purchaser email', 'buyer email' ),
					'gc_note'      => array( 'note', 'message' ),
					'gc_created'   => array( 'date issued', 'created at', 'created_at', 'issued at' ),
				);
			default:
				return $customer + array(
					'first_name'      => array( 'first name', 'first_name', 'firstname' ),
					'last_name'       => array( 'last name', 'last_name', 'lastname' ),
					'points'          => array( 'points_balance', 'points balance', 'points', 'points approved', 'current points', 'balance' ),
					'points_lifetime' => array( 'points_lifetime', 'lifetime points', 'points earned', 'total points earned' ),
					'credit'          => array( 'credit_balance', 'store credit', 'store credit balance', 'credits balance', 'credit balance', 'credit' ),
					'tier'            => array( 'tier', 'vip tier', 'vip_tier', 'loyalty tier name', 'tier name', 'vip tier name' ),
					'referral_code'   => array( 'referral_code', 'referral code', 'referral url', 'referral link' ),
					'referred_by'     => array( 'referred_by', 'referred by', 'referrer email' ),
					'birthday'        => array( 'birthday', 'birthdate', 'date of birth', 'dob' ),
					'status'          => array( 'status', 'membership status', 'blocked', 'state' ),
				);
		}
	}

	/**
	 * Field: transactions change balances or are history only.
	 *
	 * @return array
	 */
	public static function tx_apply_field() {
		return array(
			'label'   => __( 'Transaction history', 'thought-bulb-loyalty-rewards' ),
			'type'    => 'select',
			'help'    => __( 'If you also import a balances file, choose “history only” so points are not counted twice.', 'thought-bulb-loyalty-rewards' ),
			'options' => array(
				'history' => __( 'History only: show it to customers, do not change balances', 'thought-bulb-loyalty-rewards' ),
				'apply'   => __( 'Rebuild balances from these transactions', 'thought-bulb-loyalty-rewards' ),
			),
			'default' => 'history',
		);
	}

	/**
	 * Field: skip used-up, disabled and expired cards.
	 *
	 * @return array
	 */
	public static function skip_inactive_field() {
		return array(
			'label'   => __( 'Skip gift cards that are used up, disabled or expired', 'thought-bulb-loyalty-rewards' ),
			'type'    => 'checkbox',
			'default' => true,
		);
	}
}
