<?php
/**
 * Gift card share page and printable card (?tblr-gift=<token>, &print=1).
 *
 * A standalone page, so it looks the same in every theme and prints cleanly.
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/gift-card/share.php.
 *
 * @package TBLR
 * @version 1.4.0
 *
 * @var object|null $card     Gift card row (null: link not valid).
 * @var bool        $print    Print layout (opens the print dialog).
 * @var bool        $expired  Card expired.
 * @var bool        $used_up  No balance left.
 * @var string      $shop_url Shop URL.
 */

use TBLR\Gift_Cards\Designs;

defined( 'ABSPATH' ) || exit;

$tblr_store = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<meta name="referrer" content="no-referrer" />
	<title>
	<?php
	/* translators: %s: store name */
	echo esc_html( sprintf( __( 'Gift card for %s', 'thought-bulb-loyalty-rewards' ), $tblr_store ) );
	?>
	</title>
	<?php
	wp_site_icon();
	wp_print_styles( array( 'tblr-gift-card' ) );
	?>
</head>
<body class="tblr-gc-page<?php echo $print ? ' is-print' : ''; ?>"<?php echo $print ? ' data-tblr-autoprint="1"' : ''; ?>>
<main class="tblr-gc">
	<?php if ( ! $card ) : ?>
		<h1 class="tblr-gc__title"><?php esc_html_e( 'This gift card link is not valid', 'thought-bulb-loyalty-rewards' ); ?></h1>
		<p class="tblr-gc__muted"><?php esc_html_e( 'Check that you copied the whole link, or ask the person who sent it.', 'thought-bulb-loyalty-rewards' ); ?></p>
		<p><a class="tblr-gc__btn tblr-gc__btn--primary" href="<?php echo esc_url( $shop_url ); ?>">
			<?php
			/* translators: %s: store name */
			echo esc_html( sprintf( __( 'Go to %s', 'thought-bulb-loyalty-rewards' ), $tblr_store ) );
			?>
		</a></p>
	<?php else : ?>
		<?php if ( $card->recipient_name || $card->sender_name ) : ?>
			<p class="tblr-gc__to">
				<?php
				if ( $card->recipient_name && $card->sender_name ) {
					/* translators: 1: recipient name, 2: sender name */
					echo esc_html( sprintf( __( 'For %1$s, from %2$s', 'thought-bulb-loyalty-rewards' ), $card->recipient_name, $card->sender_name ) );
				} elseif ( $card->recipient_name ) {
					/* translators: %s: recipient name */
					echo esc_html( sprintf( __( 'For %s', 'thought-bulb-loyalty-rewards' ), $card->recipient_name ) );
				} else {
					/* translators: %s: sender name */
					echo esc_html( sprintf( __( 'From %s', 'thought-bulb-loyalty-rewards' ), $card->sender_name ) );
				}
				?>
			</p>
		<?php endif; ?>

		<?php echo Designs::card_html( $card, array( 'amount' => $print ? (float) $card->initial_value : (float) $card->balance ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in card_html(). ?>

		<?php if ( $card->message ) : ?>
			<blockquote class="tblr-gc__message"><?php echo wp_kses_post( wpautop( esc_html( $card->message ) ) ); ?></blockquote>
		<?php endif; ?>

		<?php if ( $expired ) : ?>
			<p class="tblr-gc__notice"><?php esc_html_e( 'This gift card has expired.', 'thought-bulb-loyalty-rewards' ); ?></p>
		<?php elseif ( $used_up ) : ?>
			<p class="tblr-gc__notice"><?php esc_html_e( 'This gift card has been used up.', 'thought-bulb-loyalty-rewards' ); ?></p>
		<?php else : ?>
			<p class="tblr-gc__how">
				<?php
				/* translators: %s: store name */
				echo esc_html( sprintf( __( 'Enter the code in the cart or at checkout on %s. Anything you don’t spend stays on the card for next time.', 'thought-bulb-loyalty-rewards' ), $tblr_store ) );
				if ( $card->expires_at ) {
					echo ' ';
					/* translators: %s: date */
					echo esc_html( sprintf( __( 'Valid until %s.', 'thought-bulb-loyalty-rewards' ), wp_date( get_option( 'date_format' ), strtotime( $card->expires_at . ' UTC' ) ) ) );
				}
				?>
			</p>
			<p class="tblr-gc__print-only tblr-gc__muted"><?php echo esc_html( preg_replace( '#^https?://#', '', untrailingslashit( home_url() ) ) ); ?></p>
		<?php endif; ?>

		<div class="tblr-gc__actions">
			<?php if ( ! $expired && ! $used_up ) : ?>
				<button type="button" class="tblr-gc__btn tblr-gc__btn--primary" data-tblr-copy="<?php echo esc_attr( $card->code ); ?>" data-tblr-copied="<?php esc_attr_e( 'Code copied', 'thought-bulb-loyalty-rewards' ); ?>"><?php esc_html_e( 'Copy code', 'thought-bulb-loyalty-rewards' ); ?></button>
			<?php endif; ?>
			<button type="button" class="tblr-gc__btn" data-tblr-print><?php esc_html_e( 'Print', 'thought-bulb-loyalty-rewards' ); ?></button>
			<a class="tblr-gc__btn" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Start shopping', 'thought-bulb-loyalty-rewards' ); ?></a>
		</div>
		<p class="tblr-gc__status" role="status" aria-live="polite"></p>
	<?php endif; ?>
</main>
<?php wp_print_scripts( array( 'tblr-gift-card' ) ); ?>
</body>
</html>
