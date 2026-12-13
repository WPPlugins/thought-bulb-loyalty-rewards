<?php
/**
 * Gift card received email (plain text).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/emails/plain/gift-card-received.php.
 *
 * @package TBLR
 * @version 1.4.0
 *
 * @var object    $card               Gift card row.
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var string    $shop_url           Shop URL.
 * @var \WC_Email $email              Email.
 */

defined( 'ABSPATH' ) || exit;

$tblr_amount = \TBLR\Rewards_Service::money( $card->balance, array( 'currency' => $card->currency ) );
$tblr_store  = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

echo "=================================================================\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=================================================================\n\n";

if ( $card->sender_name && strtolower( (string) $card->purchaser_email ) !== strtolower( (string) $card->recipient_email ) ) {
	/* translators: 1: sender name, 2: amount, 3: store name */
	echo esc_html( sprintf( __( '%1$s sent you a %2$s gift card for %3$s.', 'thought-bulb-loyalty-rewards' ), $card->sender_name, $tblr_amount, $tblr_store ) ) . "\n\n";
} else {
	/* translators: 1: amount, 2: store name */
	echo esc_html( sprintf( __( 'Here is your %1$s gift card for %2$s.', 'thought-bulb-loyalty-rewards' ), $tblr_amount, $tblr_store ) ) . "\n\n";
}
if ( $card->message ) {
	echo esc_html( $card->message ) . "\n\n";
}
/* translators: %s: code */
echo esc_html( sprintf( __( 'Gift card code: %s', 'thought-bulb-loyalty-rewards' ), $card->code ) ) . "\n";
if ( $card->expires_at ) {
	/* translators: %s: date */
	echo esc_html( sprintf( __( 'Valid until %s', 'thought-bulb-loyalty-rewards' ), wp_date( get_option( 'date_format' ), strtotime( $card->expires_at . ' UTC' ) ) ) ) . "\n";
}
/* translators: %s: link */
echo "\n" . esc_html( sprintf( __( 'View or print your gift card: %s', 'thought-bulb-loyalty-rewards' ), \TBLR\Gift_Cards\Share::url( $card ) ) ) . "\n";
if ( $shop_url ) {
	echo "\n" . esc_url_raw( $shop_url ) . "\n";
}
echo "\n----------------------------------------\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) );
	echo "\n\n----------------------------------------\n\n";
}
echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core filter.
