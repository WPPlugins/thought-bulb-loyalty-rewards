<?php
/**
 * Shopify native gift cards (Admin → Products → Gift cards → Export). Free.
 *
 * Shopify's export has only the LAST 4 characters of each code, never the
 * full code (also not via the API), so these cards are re-issued with new
 * codes and the old last-4 is kept for support look-ups. (Pro adds Rise.ai
 * wallet routing and "your new code" emails through import filters.)
 *
 * Export columns: Id, Last Characters, Customer Name, Email, Recipient Name,
 * Recipient Email, Order Name, Date Issued, Send At, Expires On, Initial Balance,
 * Current Balance, Currency, Issue method, Expired?, Activated?, Deactivated At,
 * Issuing Staff Member, Message, Note.
 *
 * @package TBLR
 */

namespace TBLR\Import\Sources;

use TBLR\Import\Abstract_Source;
use TBLR\Import\Csv_Source;

defined( 'ABSPATH' ) || exit;

/**
 * Shopify gift cards.
 */
class Shopify_Gift_Cards_Source extends Abstract_Source {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'shopify_gift_cards';
	}

	/**
	 * Label.
	 *
	 * @return string
	 */
	public function label() {
		return __( 'Shopify gift cards', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Description.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'In Shopify go to <strong>Products → Gift cards → Export</strong> and choose “All gift cards”. Shopify only exports the last 4 characters of each code, so every card gets a new code here with the same balance, expiry and owner. The old last 4 characters are kept so you can still look a card up.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Entity.
	 *
	 * @return string
	 */
	public function entity() {
		return 'gift_cards';
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array(
			'skip_inactive' => Csv_Source::skip_inactive_field(),
		);
	}

	/**
	 * Aliases.
	 *
	 * @return array
	 */
	public function column_aliases() {
		return array(
			'gc_ref'         => array( 'id' ),
			'gc_last'        => array( 'last characters' ),
			'gc_code'        => array( 'code' ),
			'gc_purchaser'   => array( 'email' ),
			'gc_recipient'   => array( 'recipient email' ),
			'gc_initial'     => array( 'initial balance', 'initial value' ),
			'gc_balance'     => array( 'current balance', 'balance' ),
			'gc_currency'    => array( 'currency' ),
			'gc_expires'     => array( 'expires on' ),
			'gc_status'      => array( 'activated?', 'enabled?' ),
			'gc_disabled_at' => array( 'deactivated at', 'disabled at' ),
			'gc_note'        => array( 'note' ),
			'gc_message'     => array( 'message' ),
			'gc_created'     => array( 'date issued', 'created at' ),
		);
	}

	/**
	 * Transform.
	 *
	 * @param array $row    Row.
	 * @param array $config Config.
	 * @return array|null
	 */
	public function transform( array $row, array $config ) {
		if ( ! empty( $row['gc_disabled_at'] ) ) {
			$row['gc_status'] = 'disabled';
		}
		if ( ! empty( $row['gc_message'] ) ) {
			$row['gc_note'] = $row['gc_message'];
		}
		return $row;
	}
}
