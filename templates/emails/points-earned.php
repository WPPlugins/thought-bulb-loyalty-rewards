<?php
/**
 * Points earned email (HTML).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/emails/points-earned.php.
 *
 * @package TBLR
 * @version 1.1.0
 *
 * @var object                $account            Account row (new balance in points_balance).
 * @var int                   $points             Points earned.
 * @var string                $reason             earn|signup|review|birthday|referral.
 * @var int                   $order_id           Order (0 if none).
 * @var \TBLR\Rewards_Service $rewards            Rewards service.
 * @var string                $account_url        My Account rewards page.
 * @var string                $email_heading      Heading.
 * @var string                $additional_content Additional content.
 * @var \WC_Email             $email              Email.
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook. ?>

<p>
	<?php
	if ( $account->first_name ) {
		/* translators: %s: first name */
		printf( esc_html__( 'Hi %s,', 'thought-bulb-loyalty-rewards' ), esc_html( $account->first_name ) );
	} else {
		esc_html_e( 'Hi,', 'thought-bulb-loyalty-rewards' );
	}
	?>
</p>
<p>
	<?php
	/* translators: 1: points earned, 2: why */
	printf( esc_html__( 'You just earned %1$s %2$s.', 'thought-bulb-loyalty-rewards' ), '<strong>' . esc_html( $rewards->points_label( $points ) ) . '</strong>', esc_html( \TBLR\Frontend\My_Account::reason_phrase( $reason, $order_id ) ) );
	?>
</p>
<p>
	<?php
	/* translators: %s: points balance */
	printf( esc_html__( 'Your balance is now %s.', 'thought-bulb-loyalty-rewards' ), '<strong>' . esc_html( $rewards->points_label( (int) $account->points_balance ) ) . '</strong>' );
	?>
</p>
<?php if ( $account_url ) : ?>
	<p><a href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'See your rewards', 'thought-bulb-loyalty-rewards' ); ?></a></p>
<?php endif; ?>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce core email hook.
