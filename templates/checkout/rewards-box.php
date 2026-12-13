<?php
/**
 * Rewards box on the cart and checkout.
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/checkout/rewards-box.php.
 * Keep the form field names (tblr_action, tblr_nonce, tblr_code, tblr_points)
 * and the data-tblr-box attribute: the script and the form handler rely on them.
 *
 * @package TBLR
 * @version 1.1.0
 *
 * @var string                $context    classic|blocks.
 * @var string                $nonce      Nonce.
 * @var array[]               $notices    Messages (message, type).
 * @var \TBLR\Rewards_Service $rewards    Rewards service.
 * @var int                   $earn       Points earned with this order.
 * @var array|null            $points     Points section.
 * @var array|null            $credit     Store credit section.
 * @var array|null            $gift_cards Gift card section.
 * @var string                $login_url  Login link for guests.
 */

defined( 'ABSPATH' ) || exit;

$tblr_hidden = static function ( $action ) use ( $nonce ) {
	printf( '<input type="hidden" name="tblr_nonce" value="%s" />', esc_attr( $nonce ) );
	if ( $action ) {
		printf( '<input type="hidden" name="tblr_action" value="%s" />', esc_attr( $action ) );
	}
};
$tblr_uid    = wp_unique_id( 'tblr-' );
?>
<section class="tblr-box tblr-box--<?php echo esc_attr( $context ); ?>" data-tblr-box data-tblr-context="<?php echo esc_attr( $context ); ?>" aria-labelledby="<?php echo esc_attr( $tblr_uid ); ?>-title">
	<h2 class="tblr-box__title" id="<?php echo esc_attr( $tblr_uid ); ?>-title"><?php esc_html_e( 'Rewards', 'thought-bulb-loyalty-rewards' ); ?></h2>

	<div class="tblr-box__notices" role="status" aria-live="polite">
		<?php foreach ( $notices as $tblr_notice ) : ?>
			<p class="tblr-notice tblr-notice--<?php echo esc_attr( $tblr_notice['type'] ); ?>"><?php echo esc_html( $tblr_notice['message'] ); ?></p>
		<?php endforeach; ?>
	</div>

	<?php if ( $earn > 0 ) : ?>
		<p class="tblr-box__earn">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: points, e.g. "120 points" */
					__( 'You’ll earn %s with this order.', 'thought-bulb-loyalty-rewards' ),
					'<strong>' . esc_html( $rewards->points_label( $earn ) ) . '</strong>'
				),
				array( 'strong' => array() )
			);
			?>
		</p>
	<?php endif; ?>

	<?php if ( $points ) : ?>
		<div class="tblr-box__section tblr-box__section--points">
			<?php if ( $points['applied'] ) : ?>
				<form method="post" class="tblr-box__row">
					<?php $tblr_hidden( 'remove_points' ); ?>
					<span class="tblr-box__applied">
						<?php
						/* translators: 1: points, e.g. "500 points", 2: amount */
						echo esc_html( sprintf( __( '%1$s applied: −%2$s', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $points['applied']['points'] ), \TBLR\Rewards_Service::money( $points['applied']['amount'] ) ) );
						?>
					</span>
					<button type="submit" class="tblr-box__link button-link"><?php esc_html_e( 'Remove', 'thought-bulb-loyalty-rewards' ); ?></button>
				</form>
			<?php else : ?>
				<p class="tblr-box__help">
					<?php
					/* translators: 1: points, e.g. "1,200 points", 2: their value */
					echo esc_html( sprintf( __( 'You have %1$s (worth %2$s).', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $points['available'] ), \TBLR\Rewards_Service::money( $points['value'] ) ) );
					?>
				</p>
				<?php if ( $points['max'] >= $points['min'] ) : ?>
					<form method="post" class="tblr-box__row">
						<?php $tblr_hidden( 'use_points' ); ?>
						<label for="<?php echo esc_attr( $tblr_uid ); ?>-points"><?php esc_html_e( 'Points to use', 'thought-bulb-loyalty-rewards' ); ?></label>
						<input type="number" class="input-text tblr-box__input tblr-box__input--points" id="<?php echo esc_attr( $tblr_uid ); ?>-points" name="tblr_points" min="<?php echo esc_attr( $points['min'] ); ?>" max="<?php echo esc_attr( $points['max'] ); ?>" step="1" value="<?php echo esc_attr( $points['max'] ); ?>" inputmode="numeric" />
						<button type="submit" class="button tblr-box__button"><?php esc_html_e( 'Use points', 'thought-bulb-loyalty-rewards' ); ?></button>
					</form>
					<p class="tblr-box__hint">
						<?php
						/* translators: 1: points, e.g. "800 points", 2: amount */
						echo esc_html( sprintf( __( 'Up to %1$s (%2$s) can be used on this order.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $points['max'] ), \TBLR\Rewards_Service::money( $rewards->points_to_money( $points['max'] ) ) ) );
						?>
					</p>
				<?php elseif ( $points['available'] < $points['min'] ) : ?>
					<p class="tblr-box__hint">
						<?php
						/* translators: %s: points, e.g. "500 points" */
						echo esc_html( sprintf( __( 'You can use your points once you have %s.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $points['min'] ) ) );
						?>
					</p>
				<?php else : ?>
					<p class="tblr-box__hint"><?php esc_html_e( 'Points can’t be used on this order.', 'thought-bulb-loyalty-rewards' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $credit ) : ?>
		<div class="tblr-box__section tblr-box__section--credit">
			<form method="post" class="tblr-box__row">
				<?php if ( $credit['chosen'] ) : ?>
					<?php $tblr_hidden( 'remove_credit' ); ?>
					<span class="tblr-box__applied">
						<?php
						if ( $credit['applied'] ) {
							/* translators: %s: amount */
							echo esc_html( sprintf( __( 'Store credit applied: −%s', 'thought-bulb-loyalty-rewards' ), \TBLR\Rewards_Service::money( $credit['applied']['amount'] ) ) );
						} else {
							esc_html_e( 'Store credit will be used for this order.', 'thought-bulb-loyalty-rewards' );
						}
						?>
					</span>
					<button type="submit" class="tblr-box__link button-link"><?php esc_html_e( 'Remove', 'thought-bulb-loyalty-rewards' ); ?></button>
				<?php else : ?>
					<?php $tblr_hidden( 'use_credit' ); ?>
					<span class="tblr-box__help">
						<?php
						/* translators: %s: amount */
						echo esc_html( sprintf( __( 'You have %s in store credit.', 'thought-bulb-loyalty-rewards' ), \TBLR\Rewards_Service::money( $credit['available'] ) ) );
						?>
					</span>
					<button type="submit" class="button tblr-box__button"><?php esc_html_e( 'Use my store credit', 'thought-bulb-loyalty-rewards' ); ?></button>
				<?php endif; ?>
			</form>
		</div>
	<?php endif; ?>

	<?php if ( $gift_cards ) : ?>
		<div class="tblr-box__section tblr-box__section--gift-cards">
			<?php foreach ( $gift_cards['applied'] as $tblr_card ) : ?>
				<form method="post" class="tblr-box__row">
					<?php $tblr_hidden( 'remove_gift_card' ); ?>
					<input type="hidden" name="tblr_code" value="<?php echo esc_attr( $tblr_card['code'] ); ?>" />
					<span class="tblr-box__applied">
						<?php
						if ( $tblr_card['amount'] > 0 ) {
							/* translators: 1: masked gift card code, 2: amount */
							echo esc_html( sprintf( __( 'Gift card %1$s: −%2$s', 'thought-bulb-loyalty-rewards' ), $tblr_card['masked'], \TBLR\Rewards_Service::money( $tblr_card['amount'] ) ) );
						} else {
							/* translators: %s: masked gift card code */
							echo esc_html( sprintf( __( 'Gift card %s: not needed for this total', 'thought-bulb-loyalty-rewards' ), $tblr_card['masked'] ) );
						}
						?>
					</span>
					<button type="submit" class="tblr-box__link button-link">
						<?php esc_html_e( 'Remove', 'thought-bulb-loyalty-rewards' ); ?>
						<span class="screen-reader-text"><?php echo esc_html( $tblr_card['masked'] ); ?></span>
					</button>
				</form>
			<?php endforeach; ?>
			<?php if ( $gift_cards['blocked'] ) : ?>
				<p class="tblr-box__hint"><?php esc_html_e( 'Gift cards can’t be used to buy gift cards.', 'thought-bulb-loyalty-rewards' ); ?></p>
			<?php elseif ( $gift_cards['can_add'] ) : ?>
				<form method="post" class="tblr-box__row">
					<?php $tblr_hidden( 'apply_gift_card' ); ?>
					<label for="<?php echo esc_attr( $tblr_uid ); ?>-code"><?php esc_html_e( 'Gift card code', 'thought-bulb-loyalty-rewards' ); ?></label>
					<input type="text" class="input-text tblr-box__input" id="<?php echo esc_attr( $tblr_uid ); ?>-code" name="tblr_code" autocomplete="off" autocapitalize="characters" spellcheck="false" required />
					<button type="submit" class="button tblr-box__button"><?php esc_html_e( 'Apply gift card', 'thought-bulb-loyalty-rewards' ); ?></button>
				</form>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( $login_url ) : ?>
		<p class="tblr-box__login">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: login URL */
					__( '<a href="%s">Log in</a> to use your points and store credit.', 'thought-bulb-loyalty-rewards' ),
					esc_url( $login_url )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			?>
		</p>
	<?php endif; ?>
</section>
