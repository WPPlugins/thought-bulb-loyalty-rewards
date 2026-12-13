<?php
/**
 * "You earned points" email (optional, off by default; WooCommerce →
 * Settings → Emails).
 *
 * @package TBLR
 */

namespace TBLR\Earning;

use TBLR\Frontend\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Points earned email.
 */
class Email_Points_Earned extends \WC_Email {

	/**
	 * Account row.
	 *
	 * @var object|null
	 */
	public $account = null;

	/**
	 * Points earned.
	 *
	 * @var int
	 */
	public $points = 0;

	/**
	 * Reason.
	 *
	 * @var string
	 */
	public $reason = '';

	/**
	 * Order id.
	 *
	 * @var int
	 */
	public $order_id = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'tblr_points_earned';
		$this->customer_email = true;
		$this->title          = __( 'Points earned', 'thought-bulb-loyalty-rewards' );
		$this->description    = __( 'Tells customers how many reward points they earned and their new balance (purchases, reviews, birthdays, referrals, sign-up).', 'thought-bulb-loyalty-rewards' );
		$this->email_group    = 'accounts';
		$this->template_base  = Templates::base();
		$this->template_html  = 'emails/points-earned.php';
		$this->template_plain = 'emails/plain/points-earned.php';
		$this->placeholders   = array(
			'{points}' => '',
		);
		parent::__construct();
	}

	/**
	 * Off by default.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
		if ( isset( $this->form_fields['enabled'] ) ) {
			$this->form_fields['enabled']['default'] = 'no';
		}
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( 'You earned {points} at {site_title}', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'You earned {points}', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Use your points at checkout on your next order.', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Send.
	 *
	 * @param int    $account_id Account.
	 * @param int    $points     Points.
	 * @param string $reason     Reason.
	 * @param int    $order_id   Order.
	 */
	public function trigger( $account_id, $points, $reason = '', $order_id = 0 ) {
		if ( ! $this->is_enabled() ) {
			return;
		}
		$this->setup_locale();
		$account = tblr()->store()->get_account( (int) $account_id );
		if ( $account && is_email( $account->email ) && (int) $points > 0 ) {
			$this->account                  = $account;
			$this->object                   = $account;
			$this->points                   = (int) $points;
			$this->reason                   = (string) $reason;
			$this->order_id                 = (int) $order_id;
			$this->recipient                = $account->email;
			$this->placeholders['{points}'] = tblr()->rewards()->points_label( $this->points );
			if ( $this->get_recipient() ) {
				$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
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
			'account'            => $this->account,
			'points'             => $this->points,
			'reason'             => $this->reason,
			'order_id'           => $this->order_id,
			'rewards'            => tblr()->rewards(),
			'account_url'        => \TBLR\Frontend\My_Account::url(),
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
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
