<?php
/**
 * Template loader. Themes override any file in templates/ by copying it to
 * yourtheme/thought-bulb-loyalty-rewards/<same path>.
 *
 * @package TBLR
 */

namespace TBLR\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Templates.
 */
class Templates {

	const THEME_PATH = 'thought-bulb-loyalty-rewards/';

	/**
	 * Default template directory.
	 *
	 * @return string
	 */
	public static function base() {
		return TBLR_DIR . 'templates/';
	}

	/**
	 * Output a template.
	 *
	 * @param string $name Template path relative to templates/ (e.g. myaccount/rewards.php).
	 * @param array  $args Variables.
	 */
	public static function render( $name, array $args = array() ) {
		wc_get_template( $name, $args, self::THEME_PATH, self::base() );
	}

	/**
	 * Return a template as a string.
	 *
	 * @param string $name Template.
	 * @param array  $args Variables.
	 * @return string
	 */
	public static function html( $name, array $args = array() ) {
		return wc_get_template_html( $name, $args, self::THEME_PATH, self::base() );
	}
}
