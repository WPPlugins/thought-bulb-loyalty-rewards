<?php
/**
 * Gift card received email (HTML).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/emails/gift-card-received.php.
 *
 * @package TBLR
 * @version 1.4.0
 *
 * @var object    $card               Gift card row.
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Additional content.
 * @var string    $shop_url           Shop URL.
 * @var bool      $sent_to_admin      Sent to admin.
 * @var bool      $plain_text         Plain text.
 * @var \WC_Email $email              Email.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook. ?>

<p>
	<?php
	if ( $card->recipient_name ) {
		/* translators: %s: first name */
		printf( esc_html__( 'Hi %s,', 'thought-bulb-loyalty-rewards' ), esc_html( $card->recipient_name ) );
	} else {
		esc_html_e( 'Hi,', 'thought-bulb-loyalty-rewards' );
	}
	?>
</p>
<p>
	<?php
	if ( $card->sender_name && strtolower( (string) $card->purchaser_email ) !== strtolower( (string) $card->recipient_email ) ) {
		/* translators: 1: sender name, 2: amount, 3: store name */
		printf( esc_html__( '%1$s sent you a %2$s gift card for %3$s.', 'thought-bulb-loyalty-rewards' ), esc_html( $card->sender_name ), wp_kses_post( wc_price( $card->balance, array( 'currency' => $card->currency ) ) ), esc_html( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ) );
	} else {
		/* translators: 1: amount, 2: store name */
		printf( esc_html__( 'Here is your %1$s gift card for %2$s.', 'thought-bulb-loyalty-rewards' ), wp_kses_post( wc_price( $card->balance, array( 'currency' => $card->currency ) ) ), esc_html( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) ) );
	}
	?>
</p>

<?php if ( $card->message ) : ?>
	<blockquote style="margin:0 0 16px;padding:12px 16px;border-left:4px solid #ddd;">
		<?php echo wp_kses_post( wpautop( esc_html( $card->message ) ) ); ?>
	</blockquote>
<?php endif; ?>

<?php echo \TBLR\Gift_Cards\Designs::card_html( $card ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html(). ?>

<?php if ( $card->expires_at ) : ?>
	<p style="text-align:center;">
		<?php
		/* translators: %s: date */
		printf( esc_html__( 'Valid until %s', 'thought-bulb-loyalty-rewards' ), esc_html( wp_date( get_option( 'date_format' ), strtotime( $card->expires_at . ' UTC' ) ) ) );
		?>
	</p>
<?php endif; ?>

<p style="text-align:center;"><a href="<?php echo esc_url( \TBLR\Gift_Cards\Share::url( $card ) ); ?>"><?php esc_html_e( 'View or print your gift card', 'thought-bulb-loyalty-rewards' ); ?></a></p>

<?php if ( $shop_url ) : ?>
	<p><a href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Start shopping', 'thought-bulb-loyalty-rewards' ); ?></a></p>
<?php endif; ?>

<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
