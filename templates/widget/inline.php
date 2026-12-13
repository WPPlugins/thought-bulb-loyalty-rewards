<?php
/**
 * The rewards panel inline on a page ([tblr_rewards_panel]).
 *
 * Override by copying to yourtheme/thought-bulb-loyalty-rewards/widget/inline.php.
 *
 * @package TBLR
 * @version 1.0.0
 *
 * @var array  $data  Panel content (see TBLR\Frontend\Widget::data()).
 * @var string $uid   Unique id prefix.
 * @var string $style CSS custom properties.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="tblr-w tblr-w--inline" style="<?php echo esc_attr( $style ); ?>" data-tblr-widget data-tblr-inline>
	<div class="tblr-w__panel">
		<?php
		\TBLR\Frontend\Templates::render(
			'widget/panel.php',
			array(
				'data'   => $data,
				'uid'    => $uid,
				'dialog' => false,
			)
		);
		?>
	</div>
</div>
