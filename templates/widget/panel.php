<?php
/**
 * Rewards panel content (floating launcher and [tblr_rewards_panel]).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/widget/panel.php. Keep
 * the data-tblr-* attributes: the script fills them for signed-in members.
 *
 * @package TBLR
 * @version 1.3.1
 *
 * @var array  $data   Panel content (see TBLR\Frontend\Widget::data()).
 * @var string $uid    Unique id prefix.
 * @var bool   $dialog Inside the floating dialog (has a close button).
 */

use TBLR\Frontend\Icons;

defined( 'ABSPATH' ) || exit;

$tblr_rewards = tblr()->rewards();
$tblr_new_tab = __( '(opens in a new tab)', 'thought-bulb-loyalty-rewards' );
// Older data (filters, overrides) may not have the keys added in 1.1.0.
$tblr_data = wp_parse_args(
	$data,
	array(
		'eyebrow'       => $data['label'],
		'lead'          => __( 'Join our rewards program and earn points every time you shop.', 'thought-bulb-loyalty-rewards' ),
		'balance_label' => __( 'Your points', 'thought-bulb-loyalty-rewards' ),
		'card_title'    => __( 'Points', 'thought-bulb-loyalty-rewards' ),
		'layout'        => 'tabs',
		'list_heading'  => '',
		'credit'        => false,
	)
);
?>
<div class="tblr-w__body">
	<div class="tblr-w__head">
		<div class="tblr-w__head-top">
			<div>
				<p class="tblr-w__eyebrow"><?php echo esc_html( $tblr_data['eyebrow'] ); ?></p>
				<h2 class="tblr-w__title" id="<?php echo esc_attr( $uid ); ?>-title"><?php echo esc_html( $tblr_data['title'] ); ?></h2>
			</div>
			<?php if ( $dialog ) : ?>
				<button type="button" class="tblr-w__close" data-tblr-close aria-label="<?php esc_attr_e( 'Close', 'thought-bulb-loyalty-rewards' ); ?>"><?php Icons::render( 'close', 20 ); ?></button>
			<?php endif; ?>
		</div>

		<div class="tblr-w__loading" data-tblr-when="loading" aria-hidden="true"><span></span><span></span></div>

		<div class="tblr-w__guest" data-tblr-when="guest" hidden>
			<p class="tblr-w__lead"><?php echo esc_html( $tblr_data['lead'] ); ?></p>
			<a class="tblr-w__btn tblr-w__btn--primary" href="<?php echo esc_url( $tblr_data['join_url'] ); ?>" data-tblr-join><?php esc_html_e( 'Join now', 'thought-bulb-loyalty-rewards' ); ?></a>
			<p class="tblr-w__signin">
				<?php esc_html_e( 'Already a member?', 'thought-bulb-loyalty-rewards' ); ?>
				<a href="<?php echo esc_url( $tblr_data['login_url'] ); ?>"><?php esc_html_e( 'Sign in', 'thought-bulb-loyalty-rewards' ); ?></a>
			</p>
		</div>

		<div class="tblr-w__member" data-tblr-when="member" hidden>
			<p class="tblr-w__balance-label"><?php echo esc_html( $tblr_data['balance_label'] ); ?></p>
			<p class="tblr-w__balance" data-tblr-field="points_label"></p>
			<p class="tblr-w__worth"><span data-tblr-field="worth"></span> <span class="tblr-w__credit" data-tblr-field="credit"></span></p>
			<div class="tblr-w__progress" data-tblr-progress hidden>
				<div class="tblr-w__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="<?php echo esc_attr( $uid ); ?>-progress"><span></span></div>
				<p class="tblr-w__progress-text" id="<?php echo esc_attr( $uid ); ?>-progress" data-tblr-field="progress_text"></p>
			</div>
		</div>
	</div>

	<div class="tblr-w__status" role="status" aria-live="polite" data-tblr-status></div>

	<div class="tblr-w__content">
		<?php if ( $tblr_data['earn'] || $tblr_data['redeem'] ) : ?>
			<?php $tblr_single = 'tabs' !== $tblr_data['layout']; ?>
			<section class="tblr-w__card<?php echo $tblr_single ? ' tblr-w__card--list' : ''; ?>" aria-labelledby="<?php echo esc_attr( $uid ); ?>-points-h">
				<h3 class="tblr-w__card-title" id="<?php echo esc_attr( $uid ); ?>-points-h"><?php echo esc_html( $tblr_single ? $tblr_data['list_heading'] : $tblr_data['card_title'] ); ?></h3>
				<?php
				$tblr_tabs = array_filter(
					array(
						'earn'   => $tblr_data['earn'] ? __( 'Ways to earn', 'thought-bulb-loyalty-rewards' ) : '',
						'redeem' => $tblr_data['redeem'] ? __( 'Ways to redeem', 'thought-bulb-loyalty-rewards' ) : '',
					)
				);
				if ( $tblr_single ) {
					// One list under the heading: ways to earn, then ways to redeem.
					$tblr_data['all'] = array_merge( $tblr_data['earn'], $tblr_data['redeem'] );
					$tblr_tabs        = array( 'all' => '' );
				}
				?>
				<?php if ( ! $tblr_single ) : ?>
				<div class="tblr-w__tabs" role="tablist" aria-labelledby="<?php echo esc_attr( $uid ); ?>-points-h">
					<?php
					$tblr_first = true;
					foreach ( $tblr_tabs as $tblr_tab => $tblr_tab_label ) :
						?>
						<button type="button" role="tab" class="tblr-w__tab" id="<?php echo esc_attr( $uid . '-tab-' . $tblr_tab ); ?>" aria-controls="<?php echo esc_attr( $uid . '-' . $tblr_tab ); ?>" aria-selected="<?php echo $tblr_first ? 'true' : 'false'; ?>" tabindex="<?php echo $tblr_first ? '0' : '-1'; ?>"><?php echo esc_html( $tblr_tab_label ); ?></button>
						<?php
						$tblr_first = false;
					endforeach;
					?>
				</div>
				<?php endif; ?>
				<?php
				$tblr_first = true;
				foreach ( array_keys( $tblr_tabs ) as $tblr_tab ) :
					?>
					<?php if ( $tblr_single ) : ?>
					<div class="tblr-w__tabpanel">
					<?php else : ?>
					<div class="tblr-w__tabpanel" role="tabpanel" id="<?php echo esc_attr( $uid . '-' . $tblr_tab ); ?>" aria-labelledby="<?php echo esc_attr( $uid . '-tab-' . $tblr_tab ); ?>" tabindex="0"<?php echo $tblr_first ? '' : ' hidden'; ?>>
					<?php endif; ?>
						<ul class="tblr-w__list">
							<?php foreach ( $tblr_data[ $tblr_tab ] as $tblr_item ) : ?>
								<li class="tblr-w__item" data-tblr-item="<?php echo esc_attr( $tblr_item['id'] ); ?>">
									<span class="tblr-w__icon"><?php Icons::render( $tblr_item['icon'], 20 ); ?></span>
									<span class="tblr-w__item-text">
										<span class="tblr-w__item-title"><?php echo esc_html( $tblr_item['title'] ); ?></span>
										<span class="tblr-w__item-desc"><?php echo esc_html( $tblr_item['desc'] ); ?></span>
										<?php if ( ! empty( $tblr_item['social'] ) && 'share' === $tblr_item['social']['type'] ) : ?>
											<span class="tblr-w__count" data-tblr-share-count="<?php echo esc_attr( $tblr_item['social']['network'] ); ?>" data-period="<?php echo esc_attr( $tblr_item['social']['period'] ); ?>" data-limit="<?php echo esc_attr( (string) $tblr_item['social']['limit'] ); ?>" hidden></span>
										<?php endif; ?>
									</span>
									<?php if ( ! empty( $tblr_item['social'] ) ) : ?>
										<?php
										$tblr_social = $tblr_item['social'];
										$tblr_href   = 'follow' === $tblr_social['type'] ? $tblr_social['url'] : str_replace( array( '{url}', '{text}' ), array( rawurlencode( $tblr_data['store_url'] ), rawurlencode( $tblr_data['title'] ) ), $tblr_social['template'] );
										?>
										<a class="tblr-w__action" href="<?php echo esc_url( $tblr_href ); ?>" target="_blank" rel="noopener noreferrer"
											data-tblr-social="<?php echo esc_attr( $tblr_social['type'] ); ?>"
											data-network="<?php echo esc_attr( $tblr_social['network'] ); ?>"
											<?php if ( 'share' === $tblr_social['type'] ) : ?>
												data-template="<?php echo esc_attr( $tblr_social['template'] ); ?>"
												data-target="<?php echo esc_attr( $tblr_social['target'] ); ?>"
												data-store-url="<?php echo esc_url( $tblr_data['store_url'] ); ?>"
												data-text="<?php echo esc_attr( $tblr_data['title'] ); ?>"
											<?php endif; ?>
										><span data-tblr-action-label><?php echo esc_html( $tblr_social['label'] ); ?></span><span class="tblr-w-sr"> <?php echo esc_html( $tblr_item['title'] . ' ' . $tblr_new_tab ); ?></span></a>
									<?php elseif ( ! empty( $tblr_item['link'] ) ) : ?>
										<a class="tblr-w__action tblr-w__action--quiet" href="<?php echo esc_url( $tblr_item['link']['url'] ); ?>" data-tblr-when="no-birthday" hidden><?php echo esc_html( $tblr_item['link']['label'] ); ?></a>
									<?php endif; ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
					<?php
					$tblr_first = false;
				endforeach;
				?>
			</section>
		<?php endif; ?>

		<?php if ( $tblr_data['referral'] ) : ?>
			<section class="tblr-w__card" aria-labelledby="<?php echo esc_attr( $uid ); ?>-ref-h" data-tblr-section="referrals">
				<h3 class="tblr-w__card-title" id="<?php echo esc_attr( $uid ); ?>-ref-h"><?php esc_html_e( 'Refer a friend', 'thought-bulb-loyalty-rewards' ); ?></h3>
				<p class="tblr-w__muted"><?php esc_html_e( 'Give your friends a reward and get one when they place their first order.', 'thought-bulb-loyalty-rewards' ); ?></p>
				<div class="tblr-w__split">
					<div class="tblr-w__split-cell">
						<span class="tblr-w__icon"><?php Icons::render( 'gift', 20 ); ?></span>
						<span class="tblr-w__split-label"><?php esc_html_e( 'You get', 'thought-bulb-loyalty-rewards' ); ?></span>
						<strong><?php echo esc_html( $tblr_rewards->points_label( $tblr_data['referral']['you'] ) ); ?></strong>
					</div>
					<?php if ( $tblr_data['referral']['they'] > 0 ) : ?>
						<div class="tblr-w__split-cell">
							<span class="tblr-w__icon"><?php Icons::render( 'users', 20 ); ?></span>
							<span class="tblr-w__split-label"><?php esc_html_e( 'They get', 'thought-bulb-loyalty-rewards' ); ?></span>
							<strong><?php echo esc_html( $tblr_rewards->points_label( $tblr_data['referral']['they'] ) ); ?></strong>
						</div>
					<?php endif; ?>
				</div>
				<p class="tblr-w__muted" data-tblr-when="guest" hidden><?php esc_html_e( 'Join now to get your personal referral link.', 'thought-bulb-loyalty-rewards' ); ?></p>
				<div class="tblr-w__copy" data-tblr-when="member" hidden>
					<label class="tblr-w-sr" for="<?php echo esc_attr( $uid ); ?>-ref"><?php esc_html_e( 'Your referral link', 'thought-bulb-loyalty-rewards' ); ?></label>
					<input type="text" class="tblr-w__input" id="<?php echo esc_attr( $uid ); ?>-ref" data-tblr-field="referral_link" readonly />
					<button type="button" class="tblr-w__btn tblr-w__btn--primary tblr-w__btn--small" data-tblr-copy="<?php echo esc_attr( $uid ); ?>-ref"><?php Icons::render( 'copy', 16 ); ?><span data-tblr-copy-label><?php esc_html_e( 'Copy link', 'thought-bulb-loyalty-rewards' ); ?></span></button>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( $tblr_data['vip'] ) : ?>
			<section class="tblr-w__card" aria-labelledby="<?php echo esc_attr( $uid ); ?>-vip-h" data-tblr-section="vip">
				<h3 class="tblr-w__card-title" id="<?php echo esc_attr( $uid ); ?>-vip-h"><?php esc_html_e( 'VIP tiers', 'thought-bulb-loyalty-rewards' ); ?></h3>
				<?php if ( ! empty( $tblr_data['vip']['intro'] ) ) : ?>
					<p class="tblr-w__muted"><?php echo esc_html( $tblr_data['vip']['intro'] ); ?></p>
				<?php endif; ?>
				<div class="tblr-w__vip-me" data-tblr-when="member" hidden>
					<p><span class="tblr-w__muted"><?php esc_html_e( 'Your tier', 'thought-bulb-loyalty-rewards' ); ?></span> <strong data-tblr-field="vip_current"></strong></p>
					<div class="tblr-w__progress" data-tblr-vip-progress hidden>
						<div class="tblr-w__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" aria-labelledby="<?php echo esc_attr( $uid ); ?>-vip-progress"><span></span></div>
						<p class="tblr-w__progress-text" id="<?php echo esc_attr( $uid ); ?>-vip-progress" data-tblr-field="vip_progress_text"></p>
					</div>
				</div>
				<ol class="tblr-w__tiers">
					<?php foreach ( $tblr_data['vip']['tiers'] as $tblr_tier ) : ?>
						<li class="tblr-w__tier" data-tblr-tier="<?php echo esc_attr( $tblr_tier['name'] ); ?>">
							<div class="tblr-w__tier-head">
								<span class="tblr-w__icon"><?php Icons::render( 'crown', 20 ); ?></span>
								<span>
									<strong class="tblr-w__tier-name"><?php echo esc_html( $tblr_tier['name'] ); ?></strong>
									<span class="tblr-w__item-desc"><?php echo esc_html( $tblr_tier['requirement'] ); ?></span>
								</span>
								<span class="tblr-w__badge" hidden><?php esc_html_e( 'Your tier', 'thought-bulb-loyalty-rewards' ); ?></span>
							</div>
							<?php if ( ! empty( $tblr_tier['benefits'] ) ) : ?>
								<ul class="tblr-w__benefits">
									<?php foreach ( $tblr_tier['benefits'] as $tblr_benefit ) : ?>
										<li><?php Icons::render( 'check', 16 ); ?><?php echo esc_html( $tblr_benefit ); ?></li>
									<?php endforeach; ?>
								</ul>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			</section>
		<?php endif; ?>

		<?php if ( $tblr_data['rewards'] ) : ?>
			<p class="tblr-w__foot" data-tblr-when="member" hidden>
				<a href="<?php echo esc_url( $tblr_data['rewards'] ); ?>"><?php esc_html_e( 'See your rewards history', 'thought-bulb-loyalty-rewards' ); ?></a>
			</p>
		<?php endif; ?>
	</div>
	<?php if ( $tblr_data['credit'] ) : ?>
		<p class="tblr-w__powered">
			<a href="<?php echo esc_url( 'https://thoughtbulb.dev/plugins/tb-loyalty-rewards/' ); ?>" target="_blank" rel="noopener">
				<?php
				echo wp_kses(
					sprintf(
						/* translators: %s: "Thought Bulb", the plugin maker's name. */
						esc_html__( 'Powered by %s', 'thought-bulb-loyalty-rewards' ),
						'<span class="tblr-w__powered-name">Thought Bulb</span>'
					),
					array( 'span' => array( 'class' => true ) )
				);
				?>
				<span class="tblr-w-sr"> <?php echo esc_html( $tblr_new_tab ); ?></span>
			</a>
		</p>
	<?php endif; ?>
</div>
