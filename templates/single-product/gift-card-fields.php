<?php
/**
 * Gift card fields on the product page: how to deliver it, the card design,
 * the recipient and a message.
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/single-product/gift-card-fields.php.
 * Keep the field names (tblr_gc_*) and the data-tblr-email-only markers (the
 * script hides those fields unless the card is sent by email).
 *
 * @package TBLR
 * @version 1.4.1
 *
 * @var \WC_Product          $product  Product.
 * @var array                $values   Current values.
 * @var string               $min_date Earliest delivery date (Y-m-d).
 * @var string               $max_date Latest delivery date (Y-m-d).
 * @var array<string,string> $methods  Delivery methods (email, link, print) => label.
 * @var array[]              $designs  Designs buyers can pick (id, title, color, image).
 */

use TBLR\Gift_Cards\Designs;

defined( 'ABSPATH' ) || exit;

// Older callers may not pass these (template overrides calling it directly).
$tblr_methods = isset( $methods ) ? $methods : array( 'email' => __( 'Email it', 'thought-bulb-loyalty-rewards' ) );
$tblr_designs = isset( $designs ) ? $designs : array();
?>
<div class="tblr-gift-card-fields">
	<?php if ( count( $tblr_methods ) > 1 ) : ?>
		<fieldset class="tblr-gc-choices">
			<legend><?php esc_html_e( 'How should we deliver it?', 'thought-bulb-loyalty-rewards' ); ?></legend>
			<?php foreach ( $tblr_methods as $tblr_method => $tblr_label ) : ?>
				<label class="tblr-gc-choice">
					<input type="radio" name="tblr_gc_delivery" value="<?php echo esc_attr( $tblr_method ); ?>" <?php checked( $values['delivery'], $tblr_method ); ?> />
					<?php echo esc_html( $tblr_label ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php else : ?>
		<input type="hidden" name="tblr_gc_delivery" value="email" />
	<?php endif; ?>

	<?php if ( count( $tblr_designs ) > 1 ) : ?>
		<fieldset class="tblr-gc-choices">
			<legend><?php esc_html_e( 'Card design', 'thought-bulb-loyalty-rewards' ); ?></legend>
			<?php foreach ( $tblr_designs as $tblr_design ) : ?>
				<?php
				$tblr_image = Designs::image_url( $tblr_design );
				$tblr_style = 'background-color:' . $tblr_design['color'] . ';' . ( $tblr_image ? 'background-image:url(' . esc_url( $tblr_image ) . ');' : '' );
				?>
				<label class="tblr-gc-choice">
					<input type="radio" name="tblr_gc_design" value="<?php echo esc_attr( $tblr_design['id'] ); ?>" <?php checked( $values['design'], $tblr_design['id'] ); ?> />
					<span class="tblr-gc-swatch" style="<?php echo esc_attr( $tblr_style ); ?>" aria-hidden="true"></span>
					<?php echo esc_html( '' !== (string) $tblr_design['title'] ? $tblr_design['title'] : __( 'Gift card', 'thought-bulb-loyalty-rewards' ) ); ?>
				</label>
			<?php endforeach; ?>
		</fieldset>
	<?php elseif ( $tblr_designs ) : ?>
		<input type="hidden" name="tblr_gc_design" value="<?php echo esc_attr( $tblr_designs[0]['id'] ); ?>" />
	<?php endif; ?>

	<fieldset class="tblr-gc-recipient">
		<legend><?php esc_html_e( 'Who is this gift card for?', 'thought-bulb-loyalty-rewards' ); ?></legend>
		<p class="tblr-gift-card-fields__hint" data-tblr-email-only><?php esc_html_e( 'Leave the email empty to receive the gift card yourself.', 'thought-bulb-loyalty-rewards' ); ?></p>
		<p class="form-row">
			<label for="tblr_gc_recipient_name"><?php esc_html_e( 'Recipient name', 'thought-bulb-loyalty-rewards' ); ?> <span class="optional"><?php esc_html_e( '(optional)', 'thought-bulb-loyalty-rewards' ); ?></span></label>
			<input type="text" class="input-text" id="tblr_gc_recipient_name" name="tblr_gc_recipient_name" maxlength="100" autocomplete="off" value="<?php echo esc_attr( $values['recipient_name'] ); ?>" />
		</p>
		<p class="form-row" data-tblr-email-only>
			<label for="tblr_gc_recipient_email"><?php esc_html_e( 'Recipient email', 'thought-bulb-loyalty-rewards' ); ?> <span class="optional"><?php esc_html_e( '(optional)', 'thought-bulb-loyalty-rewards' ); ?></span></label>
			<input type="email" class="input-text" id="tblr_gc_recipient_email" name="tblr_gc_recipient_email" autocomplete="off" value="<?php echo esc_attr( $values['recipient_email'] ); ?>" />
		</p>
		<p class="form-row">
			<label for="tblr_gc_message"><?php esc_html_e( 'Message', 'thought-bulb-loyalty-rewards' ); ?> <span class="optional"><?php esc_html_e( '(optional)', 'thought-bulb-loyalty-rewards' ); ?></span></label>
			<textarea id="tblr_gc_message" name="tblr_gc_message" rows="3" maxlength="500"><?php echo esc_textarea( $values['message'] ); ?></textarea>
		</p>
		<p class="form-row" data-tblr-email-only>
			<label for="tblr_gc_delivery_date"><?php esc_html_e( 'Delivery date', 'thought-bulb-loyalty-rewards' ); ?> <span class="optional"><?php esc_html_e( '(optional, sends right away if empty)', 'thought-bulb-loyalty-rewards' ); ?></span></label>
			<input type="date" class="input-text" id="tblr_gc_delivery_date" name="tblr_gc_delivery_date" min="<?php echo esc_attr( $min_date ); ?>" max="<?php echo esc_attr( $max_date ); ?>" value="<?php echo esc_attr( $values['delivery_date'] ); ?>" />
		</p>
		<p class="tblr-gift-card-fields__hint" data-tblr-not-email hidden><?php esc_html_e( 'After checkout you will find the gift card link and a printable card on the order confirmation page and in your order email.', 'thought-bulb-loyalty-rewards' ); ?></p>
	</fieldset>
</div>
