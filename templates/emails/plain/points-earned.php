<?php
/**
 * Points earned email (plain text).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/emails/plain/points-earned.php.
 *
 * @package TBLR
 * @version 1.1.0
 *
 * @var object                $account            Account row.
 * @var int                   $points             Points earned.
 * @var string                $reason             Reason.
 * @var int                   $order_id           Order.
 * @var \TBLR\Rewards_Service $rewards            Rewards service.
 * @var string                $account_url        My Account rewards page.
 * @var string                $email_heading      Heading.
 * @var string                $additional_content Additional content.
 */

defined( 'ABSPATH' ) || exit;

echo "=================================================================\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=================================================================\n\n";
/* translators: 1: points earned, 2: why */
echo esc_html( sprintf( __( 'You just earned %1$s %2$s.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $points ), \TBLR\Frontend\My_Account::reason_phrase( $reason, $order_id ) ) ) . "\n\n";
/* translators: %s: points balance */
echo esc_html( sprintf( __( 'Your balance is now %s.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( (int) $account->points_balance ) ) ) . "\n";
if ( $account_url ) {
	echo "\n" . esc_url_raw( $account_url ) . "\n";
}
echo "\n----------------------------------------\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
