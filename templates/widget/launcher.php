<?php
/**
 * Floating rewards launcher and its panel (dialog).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/widget/launcher.php.
 * The markup is the same for every visitor (cache-safe); member details are
 * filled in by assets/js/widget.js after the panel opens.
 *
 * @package TBLR
 * @version 1.0.0
 *
 * @var array  $data    Panel content (see TBLR\Frontend\Widget::data()).
 * @var string $uid     Unique id prefix.
 * @var string $classes Root classes.
 * @var string $style   CSS custom properties.
 * @var string $icon    Launcher icon.
 * @var string $mode    icon_text|icon|text.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="<?php echo esc_attr( $classes ); ?>" style="<?php echo esc_attr( $style ); ?>" data-tblr-widget>
	<button type="button" class="tblr-w__launcher" aria-expanded="false" aria-haspopup="dialog" aria-controls="<?php echo esc_attr( $uid ); ?>-panel"<?php echo 'icon' === $mode ? ' aria-label="' . esc_attr( $data['label'] ) . '"' : ''; ?>>
		<?php if ( 'text' !== $mode ) : ?>
			<span class="tblr-w__launcher-icon"><?php \TBLR\Frontend\Icons::render( $icon, 22 ); ?></span>
		<?php endif; ?>
		<?php if ( 'icon' !== $mode ) : ?>
			<span class="tblr-w__launcher-text"><?php echo esc_html( $data['label'] ); ?></span>
		<?php endif; ?>
	</button>
	<div class="tblr-w__panel" id="<?php echo esc_attr( $uid ); ?>-panel" role="dialog" aria-modal="true" aria-labelledby="<?php echo esc_attr( $uid ); ?>-title" hidden>
		<?php
		\TBLR\Frontend\Templates::render(
			'widget/panel.php',
			array(
				'data'   => $data,
				'uid'    => $uid,
				'dialog' => true,
			)
		);
		?>
	</div>
</div>
