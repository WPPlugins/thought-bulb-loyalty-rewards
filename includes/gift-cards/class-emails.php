<?php
/**
 * Registers the customer emails with WooCommerce and sends them.
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

defined( 'ABSPATH' ) || exit;

/**
 * Emails.
 */
class Emails {

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_email_classes', array( $this, 'register' ) );
		add_action( 'tblr_points_earned', array( $this, 'points_earned' ), 20, 4 );
	}

	/**
	 * Add our WC_Email classes.
	 *
	 * @param array $emails Emails.
	 * @return array
	 */
	public function register( $emails ) {
		$emails['TBLR_Email_Gift_Card']     = new Email_Gift_Card();
		$emails['TBLR_Email_Points_Earned'] = new \TBLR\Earning\Email_Points_Earned();
		return $emails;
	}

	/**
	 * Points earned email (only when the merchant enabled it).
	 *
	 * @param int    $account_id Account.
	 * @param int    $points     Points.
	 * @param string $reason     Reason.
	 * @param int    $order_id   Order.
	 */
	public function points_earned( $account_id, $points, $reason, $order_id ) {
		/**
		 * Whether points for following or sharing are emailed (off by default:
		 * the customer just saw them in the rewards panel).
		 *
		 * @param bool $send Send.
		 */
		if ( 'social' === $reason && ! apply_filters( 'tblr_email_social_points', false ) ) {
			return;
		}
		$emails = WC()->mailer()->get_emails();
		if ( isset( $emails['TBLR_Email_Points_Earned'] ) && $emails['TBLR_Email_Points_Earned']->is_enabled() ) {
			$emails['TBLR_Email_Points_Earned']->trigger( $account_id, $points, $reason, $order_id );
		}
	}
}
