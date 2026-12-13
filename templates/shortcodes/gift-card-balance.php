<?php
/**
 * Gift card balance checker ([tblr_gift_card_balance]).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/shortcodes/gift-card-balance.php.
 *
 * @package TBLR
 * @version 1.1.0
 *
 * @var string                $nonce  Nonce.
 * @var string                $code   Code entered.
 * @var object|\WP_Error|null $result Card row, error, or null before a check.
 */

defined( 'ABSPATH' ) || exit;

$tblr_uid = wp_unique_id( 'tblr-balance-' );
?>
<div class="tblr-balance-check">
	<form method="post" class="tblr-box__row">
		<input type="hidden" name="tblr_balance_nonce" value="<?php echo esc_attr( $nonce ); ?>" />
		<label for="<?php echo esc_attr( $tblr_uid ); ?>"><?php esc_html_e( 'Gift card code', 'thought-bulb-loyalty-rewards' ); ?></label>
		<input type="text" class="input-text tblr-box__input" id="<?php echo esc_attr( $tblr_uid ); ?>" name="tblr_balance_code" value="<?php echo esc_attr( $code ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
		<button type="submit" class="button"><?php esc_html_e( 'Check balance', 'thought-bulb-loyalty-rewards' ); ?></button>
	</form>
	<div role="status" aria-live="polite">
		<?php if ( is_wp_error( $result ) ) : ?>
			<p class="tblr-notice tblr-notice--error"><?php echo esc_html( $result->get_error_message() ); ?></p>
		<?php elseif ( $result ) : ?>
			<?php $tblr_expired = \TBLR\Checkout\Redemption::is_expired( $result ); ?>
			<p class="tblr-notice tblr-notice--success">
				<?php
				/* translators: %s: balance */
				echo esc_html( sprintf( __( 'Balance: %s', 'thought-bulb-loyalty-rewards' ), \TBLR\Rewards_Service::money( (float) $result->balance, array( 'currency' => $result->currency ) ) ) );
				if ( $tblr_expired || 'active' !== $result->status ) {
					echo ' · ' . esc_html( \TBLR\Gift_Cards\Issuer::status_label( $tblr_expired ? 'expired' : $result->status ) );
				} elseif ( $result->expires_at ) {
					echo ' · ';
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'valid until %s', 'thought-bulb-loyalty-rewards' ), wp_date( get_option( 'date_format' ), strtotime( $result->expires_at . ' UTC' ) ) ) );
				}
				?>
			</p>
		<?php endif; ?>
	</div>
</div>
