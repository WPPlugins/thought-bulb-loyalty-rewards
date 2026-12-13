<?php
/**
 * Customer rewards page (My Account → Rewards and the [tblr_rewards] shortcode).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/myaccount/rewards.php.
 *
 * @package TBLR
 * @version 1.2.0
 *
 * @var string                $context          account|shortcode.
 * @var \TBLR\Rewards_Service $rewards          Rewards service.
 * @var object                $account          Account row.
 * @var float                 $points_value     Money value of the points.
 * @var bool                  $can_redeem       Points can be used at checkout.
 * @var bool                  $points_enabled   The store runs a points program (false: store credit / cashback only).
 * @var string[]              $ways_to_earn     Ways to earn.
 * @var object[]              $gift_cards       Gift cards received or bought.
 * @var object[]              $history          Recent ledger entries.
 * @var bool                  $birthday_enabled Birthday bonus is on.
 * @var string                $birthday_nonce   Nonce.
 * @var array|null            $referral         link, referrer_points, friend_points.
 * @var string                $max_birthday     Latest allowed birthday (Y-m-d).
 */

defined( 'ABSPATH' ) || exit;

$tblr_uid = wp_unique_id( 'tblr-account-' );
// Overrides of the 1.1.0 template, or filtered data, may not pass this.
$points_enabled = isset( $points_enabled ) ? (bool) $points_enabled : true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variable.
?>
<div class="tblr-account tblr-account--<?php echo esc_attr( $context ); ?>">
	<div class="tblr-account__balances">
		<?php if ( $points_enabled ) : ?>
		<div class="tblr-account__balance">
			<span><?php esc_html_e( 'Points', 'thought-bulb-loyalty-rewards' ); ?></span>
			<strong><?php echo esc_html( $rewards->points_label( (int) $account->points_balance ) ); ?></strong>
			<?php if ( $can_redeem && $points_value > 0 ) : ?>
				<small>
					<?php
					/* translators: %s: amount */
					echo esc_html( sprintf( __( 'Worth %s at checkout', 'thought-bulb-loyalty-rewards' ), \TBLR\Rewards_Service::money( $points_value ) ) );
					?>
				</small>
			<?php endif; ?>
		</div>
		<?php endif; ?>
		<?php if ( ! $points_enabled || (float) $account->credit_balance > 0 ) : ?>
			<div class="tblr-account__balance">
				<span><?php esc_html_e( 'Store credit', 'thought-bulb-loyalty-rewards' ); ?></span>
				<strong><?php echo wp_kses_post( wc_price( (float) $account->credit_balance ) ); ?></strong>
			</div>
		<?php endif; ?>
		<?php if ( ! empty( $account->tier ) ) : ?>
			<div class="tblr-account__balance">
				<span><?php esc_html_e( 'VIP tier', 'thought-bulb-loyalty-rewards' ); ?></span>
				<strong><?php echo esc_html( $account->tier ); ?></strong>
			</div>
		<?php endif; ?>
	</div>

	<?php if ( $ways_to_earn ) : ?>
		<h3><?php esc_html_e( 'Ways to earn', 'thought-bulb-loyalty-rewards' ); ?></h3>
		<ul class="tblr-account__ways">
			<?php foreach ( $ways_to_earn as $tblr_way ) : ?>
				<li><?php echo esc_html( $tblr_way ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<?php if ( $referral && $referral['link'] ) : ?>
		<h3><?php esc_html_e( 'Refer a friend', 'thought-bulb-loyalty-rewards' ); ?></h3>
		<p>
			<?php
			if ( $referral['friend_points'] > 0 ) {
				/* translators: 1: points for the friend, 2: points for the customer */
				echo esc_html( sprintf( __( 'Share your link. Your friend gets %1$s and you get %2$s when they place their first order.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $referral['friend_points'] ), $rewards->points_label( $referral['referrer_points'] ) ) );
			} else {
				/* translators: %s: points for the customer */
				echo esc_html( sprintf( __( 'Share your link. You get %s when a friend places their first order.', 'thought-bulb-loyalty-rewards' ), $rewards->points_label( $referral['referrer_points'] ) ) );
			}
			?>
		</p>
		<p class="tblr-account__copy">
			<label class="screen-reader-text" for="<?php echo esc_attr( $tblr_uid ); ?>-ref"><?php esc_html_e( 'Your referral link', 'thought-bulb-loyalty-rewards' ); ?></label>
			<input type="text" class="input-text" id="<?php echo esc_attr( $tblr_uid ); ?>-ref" value="<?php echo esc_attr( $referral['link'] ); ?>" readonly />
			<button type="button" class="button" data-tblr-copy="<?php echo esc_attr( $tblr_uid ); ?>-ref"><?php esc_html_e( 'Copy link', 'thought-bulb-loyalty-rewards' ); ?></button>
		</p>
	<?php endif; ?>

	<?php if ( $birthday_enabled ) : ?>
		<h3><?php esc_html_e( 'Your birthday', 'thought-bulb-loyalty-rewards' ); ?></h3>
		<?php if ( ! empty( $account->birthday ) ) : ?>
			<p>
				<?php
				$tblr_bday = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $account->birthday, wp_timezone() );
				/* translators: %s: date */
				echo esc_html( sprintf( __( 'We’ll celebrate on %s.', 'thought-bulb-loyalty-rewards' ), $tblr_bday ? wp_date( _x( 'F j', 'birthday date format', 'thought-bulb-loyalty-rewards' ), $tblr_bday->getTimestamp() ) : $account->birthday ) );
				?>
			</p>
		<?php else : ?>
			<form method="post" class="tblr-account__birthday">
				<input type="hidden" name="tblr_birthday_nonce" value="<?php echo esc_attr( $birthday_nonce ); ?>" />
				<p class="form-row">
					<label for="<?php echo esc_attr( $tblr_uid ); ?>-bday"><?php esc_html_e( 'Tell us your birthday and get bonus points every year.', 'thought-bulb-loyalty-rewards' ); ?></label>
					<input type="date" class="input-text" id="<?php echo esc_attr( $tblr_uid ); ?>-bday" name="tblr_birthday" max="<?php echo esc_attr( $max_birthday ); ?>" required />
				</p>
				<p><button type="submit" class="button" name="tblr_save_birthday" value="1"><?php esc_html_e( 'Save birthday', 'thought-bulb-loyalty-rewards' ); ?></button></p>
			</form>
		<?php endif; ?>
	<?php endif; ?>

	<?php if ( $gift_cards ) : ?>
		<h3><?php esc_html_e( 'Gift cards', 'thought-bulb-loyalty-rewards' ); ?></h3>
		<table class="shop_table shop_table_responsive tblr-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Code', 'thought-bulb-loyalty-rewards' ); ?></th>
					<th><?php esc_html_e( 'Balance', 'thought-bulb-loyalty-rewards' ); ?></th>
					<th><?php esc_html_e( 'Status', 'thought-bulb-loyalty-rewards' ); ?></th>
					<th><?php esc_html_e( 'Expires', 'thought-bulb-loyalty-rewards' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $gift_cards as $tblr_card ) : ?>
					<?php $tblr_expired = \TBLR\Checkout\Redemption::is_expired( $tblr_card ); ?>
					<tr>
						<td data-title="<?php esc_attr_e( 'Code', 'thought-bulb-loyalty-rewards' ); ?>"><code class="tblr-code"><?php echo esc_html( $tblr_card->code ); ?></code></td>
						<td data-title="<?php esc_attr_e( 'Balance', 'thought-bulb-loyalty-rewards' ); ?>"><?php echo wp_kses_post( wc_price( (float) $tblr_card->balance, array( 'currency' => $tblr_card->currency ) ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Status', 'thought-bulb-loyalty-rewards' ); ?>"><?php echo esc_html( \TBLR\Gift_Cards\Issuer::status_label( $tblr_expired ? 'expired' : $tblr_card->status ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Expires', 'thought-bulb-loyalty-rewards' ); ?>"><?php echo esc_html( $tblr_card->expires_at ? wp_date( get_option( 'date_format' ), strtotime( $tblr_card->expires_at . ' UTC' ) ) : __( 'Never', 'thought-bulb-loyalty-rewards' ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>

	<h3><?php esc_html_e( 'History', 'thought-bulb-loyalty-rewards' ); ?></h3>
	<?php if ( $history ) : ?>
		<table class="shop_table shop_table_responsive tblr-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'thought-bulb-loyalty-rewards' ); ?></th>
					<th><?php esc_html_e( 'Activity', 'thought-bulb-loyalty-rewards' ); ?></th>
					<th><?php esc_html_e( 'Change', 'thought-bulb-loyalty-rewards' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $history as $tblr_entry ) : ?>
					<tr>
						<td data-title="<?php esc_attr_e( 'Date', 'thought-bulb-loyalty-rewards' ); ?>"><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $tblr_entry->created_at . ' UTC' ) ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Activity', 'thought-bulb-loyalty-rewards' ); ?>"><?php echo esc_html( \TBLR\Frontend\My_Account::ledger_label( $tblr_entry ) ); ?></td>
						<td data-title="<?php esc_attr_e( 'Change', 'thought-bulb-loyalty-rewards' ); ?>">
							<?php
							$tblr_amount = (float) $tblr_entry->amount;
							$tblr_sign   = $tblr_amount > 0 ? '+' : '−';
							if ( 'points' === $tblr_entry->kind ) {
								echo esc_html( $tblr_sign . $rewards->points_label( abs( $tblr_amount ) ) );
							} else {
								/* translators: %s: amount */
								echo esc_html( $tblr_sign . sprintf( __( '%s store credit', 'thought-bulb-loyalty-rewards' ), \TBLR\Rewards_Service::money( abs( $tblr_amount ) ) ) );
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<p><?php esc_html_e( 'No activity yet.', 'thought-bulb-loyalty-rewards' ); ?></p>
	<?php endif; ?>
</div>
