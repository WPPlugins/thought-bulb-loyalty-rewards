<?php
/**
 * "You received a gift card" email (WooCommerce → Settings → Emails).
 *
 * Templates: templates/emails/gift-card-received.php and
 * templates/emails/plain/gift-card-received.php, overridable from
 * yourtheme/thought-bulb-loyalty-rewards/emails/….
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

use TBLR\Frontend\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Gift card email.
 */
class Email_Gift_Card extends \WC_Email {

	/**
	 * Card row.
	 *
	 * @var object|null
	 */
	public $card = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'tblr_gift_card';
		$this->customer_email = true;
		$this->title          = __( 'Gift card received', 'thought-bulb-loyalty-rewards' );
		$this->description    = __( 'Sent to the recipient of a gift card bought in your store, with the code and the buyer’s message. Cards with a delivery date are sent on that date.', 'thought-bulb-loyalty-rewards' );
		$this->email_group    = 'accounts';
		$this->template_base  = Templates::base();
		$this->template_html  = 'emails/gift-card-received.php';
		$this->template_plain = 'emails/plain/gift-card-received.php';
		$this->placeholders   = array(
			'{sender}' => '',
			'{amount}' => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '{sender} sent you a {amount} gift card for {site_title}', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'You’ve received a gift card', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Enter the code at checkout to use it. Any balance left stays on the card for next time.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Send for a card.
	 *
	 * @param int $gift_card_id Card.
	 */
	public function trigger( $gift_card_id ) {
		$this->setup_locale();
		$card = tblr()->store()->get_gift_card( (int) $gift_card_id );
		if ( $card && is_email( $card->recipient_email ) ) {
			$this->card                     = $card;
			$this->object                   = $card;
			$this->recipient                = $card->recipient_email;
			$this->placeholders['{sender}'] = $card->sender_name ? $card->sender_name : $this->get_blogname();
			$this->placeholders['{amount}'] = \TBLR\Rewards_Service::money( $card->balance, array( 'currency' => $card->currency ) );
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
				if ( $sent ) {
					tblr()->store()->update_gift_card( (int) $card->id, array( 'notified_at' => current_time( 'mysql', true ) ) );
				}
			}
		}
		$this->restore_locale();
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain_text Plain.
	 * @return array
	 */
	private function template_args( $plain_text ) {
		return array(
			'card'               => $this->card,
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'shop_url'           => wc_get_page_permalink( 'shop' ),
			'sent_to_admin'      => false,
			'plain_text'         => $plain_text,
			'email'              => $this,
		);
	}

	/**
	 * HTML.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return Templates::html( $this->template_html, $this->template_args( false ) );
	}

	/**
	 * Plain text.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return Templates::html( $this->template_plain, $this->template_args( true ) );
	}
}
