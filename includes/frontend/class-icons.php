<?php
/**
 * Simple line icons (24×24, stroked with currentColor) for the rewards
 * launcher and panel. Drawn for this plugin; generic shapes only.
 *
 * @package TBLR
 */

namespace TBLR\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Icons.
 */
class Icons {

	/**
	 * Icons the merchant can pick for the launcher.
	 *
	 * @return string[]
	 */
	public static function launcher_icons() {
		return array( 'gift', 'star', 'trophy', 'crown', 'heart', 'coin', 'tag', 'sparkle' );
	}

	/**
	 * Inner SVG markup by name.
	 *
	 * @return array<string,string>
	 */
	private static function shapes() {
		return array(
			// Launcher choices.
			'gift'      => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-8M12 8v13M12 8C10.5 5 7 4.5 7 6.5S10 8 12 8zm0 0c1.5-3 5-3.5 5-1.5S14 8 12 8z"/>',
			'star'      => '<path d="M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8L12 16.8l-5.2 2.8 1-5.8-4.3-4.1 5.9-.9z"/>',
			'trophy'    => '<path d="M8 4h8v5a4 4 0 0 1-8 0zM8 6H5v1a3 3 0 0 0 3 3M16 6h3v1a3 3 0 0 1-3 3M12 13v4M8.5 20.5h7M9.5 17h5v3.5h-5z"/>',
			'crown'     => '<path d="M3.5 8l4.5 4 4-6 4 6 4.5-4-1.5 10h-14zM5 21h14"/>',
			'heart'     => '<path d="M12 20s-7.5-4.6-7.5-10.2A4.3 4.3 0 0 1 12 7.2a4.3 4.3 0 0 1 7.5 2.6C19.5 15.4 12 20 12 20z"/>',
			'coin'      => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="5"/><path d="M12 9.5v5"/>',
			'tag'       => '<path d="M3.5 12.5V4.5a1 1 0 0 1 1-1h8l8 8a1.5 1.5 0 0 1 0 2.1l-7 7a1.5 1.5 0 0 1-2.1 0z"/><circle cx="8" cy="8" r="1.5"/>',
			'sparkle'   => '<path d="M11 4l1.8 5.2L18 11l-5.2 1.8L11 18l-1.8-5.2L4 11l5.2-1.8zM18.5 3v4M16.5 5h4"/>',
			// Panel.
			'bag'       => '<path d="M5 8h14l-1 12.5H6zM9 8V6.5a3 3 0 0 1 6 0V8"/>',
			'user-plus' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M19 8v6M16 11h6"/>',
			'cake'      => '<path d="M4 21h16M5 21v-8h14v8M5 16.5c2.3 1.3 4.7 1.3 7 0s4.7-1.3 7 0M12 13V9.5M12 6.5c-.9-.9-.9-2 0-3 .9 1 .9 2.1 0 3z"/>',
			'review'    => '<path d="M4 5h16v11H9.5L5 19.5V16H4z"/><path d="M12 7.8l1 2 2.2.3-1.6 1.5.4 2.2-2-1-2 1 .4-2.2-1.6-1.5 2.2-.3z"/>',
			'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16 14.2a5 5 0 0 1 5.5 5.3"/>',
			'share'     => '<circle cx="18" cy="5.5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="18.5" r="2.5"/><path d="M8.3 10.8l7.4-4M8.3 13.2l7.4 4"/>',
			'wallet'    => '<path d="M3.5 7h16a1.5 1.5 0 0 1 1.5 1.5v10a1.5 1.5 0 0 1-1.5 1.5h-16zM3.5 7V5.5A1.5 1.5 0 0 1 5 4h11.5M16 13.5h2"/>',
			'card'      => '<rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h4"/>',
			'discount'  => '<circle cx="12" cy="12" r="8.5"/><path d="M9 15l6-6"/><circle cx="9.5" cy="9.5" r=".8"/><circle cx="14.5" cy="14.5" r=".8"/>',
			'check'     => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'close'     => '<path d="M6 6l12 12M18 6L6 18"/>',
			'copy'      => '<rect x="8.5" y="8.5" width="11.5" height="11.5" rx="2"/><path d="M15.5 8.5V5.5a1.5 1.5 0 0 0-1.5-1.5H5.5A1.5 1.5 0 0 0 4 5.5V14a1.5 1.5 0 0 0 1.5 1.5h3"/>',
			'lock'      => '<rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V8a4 4 0 0 1 8 0v2.5"/>',
			'external'  => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
			// Networks (generic shapes, not logos).
			'instagram' => '<path d="M4 8.5h3.2l1.8-3h6l1.8 3H20v11H4z"/><circle cx="12" cy="13.5" r="3.5"/>',
			'x'         => '<path d="M5 5l14 14M19 5L5 19"/>',
			'facebook'  => '<path d="M7.5 11v9H4v-9zM7.5 11l3.8-7a2 2 0 0 1 3.2 2.1L13.5 10H19a2 2 0 0 1 2 2.4l-1.5 6A2 2 0 0 1 17.6 20H7.5"/>',
			'tiktok'    => '<circle cx="7" cy="17.5" r="2.8"/><circle cx="17" cy="15.5" r="2.8"/><path d="M9.8 17.5V5.5l10-2v12"/>',
			'youtube'   => '<rect x="2.5" y="5.5" width="19" height="13" rx="3.5"/><path d="M10 9.3v5.4l4.6-2.7z"/>',
			'linkedin'  => '<rect x="3" y="7.5" width="18" height="12.5" rx="2"/><path d="M8.5 7.5V5.5a1.5 1.5 0 0 1 1.5-1.5h4a1.5 1.5 0 0 1 1.5 1.5v2M3 12.5h18"/>',
			'pinterest' => '<path d="M12 21s-6.5-6.4-6.5-11a6.5 6.5 0 0 1 13 0c0 4.6-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/>',
			'whatsapp'  => '<path d="M4 20.5l1.4-4.2A8.5 8.5 0 1 1 8.6 19.3z"/><path d="M9 9.5c.3 2.4 2.3 4.6 5.2 5.3l1.2-1.3-1.8-.9-.8.8c-1-.4-2-1.4-2.5-2.5l.8-.8-.8-1.8z"/>',
		);
	}

	/**
	 * Full SVG element (decorative: aria-hidden).
	 *
	 * @param string $name Icon.
	 * @param int    $size Size in px.
	 * @return string
	 */
	public static function svg( $name, $size = 20 ) {
		$shapes = self::shapes();
		$inner  = isset( $shapes[ $name ] ) ? $shapes[ $name ] : $shapes['star'];
		return '<svg class="tblr-w-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $inner . '</svg>';
	}

	/**
	 * Launcher icons as SVG strings, for the admin preview.
	 *
	 * @return array<string,string>
	 */
	public static function launcher_svgs() {
		$out = array();
		foreach ( self::launcher_icons() as $name ) {
			$out[ $name ] = self::svg( $name, 24 );
		}
		return $out;
	}

	/**
	 * Allowed SVG markup for wp_kses().
	 *
	 * @return array
	 */
	public static function kses() {
		$common = array(
			'class'           => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		);
		return array(
			'svg'    => $common + array(
				'width'       => true,
				'height'      => true,
				'viewbox'     => true,
				'aria-hidden' => true,
				'focusable'   => true,
				'xmlns'       => true,
			),
			'path'   => $common + array( 'd' => true ),
			'circle' => $common + array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => $common + array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}

	/**
	 * Echo an icon.
	 *
	 * @param string $name Icon.
	 * @param int    $size Size.
	 */
	public static function render( $name, $size = 20 ) {
		echo wp_kses( self::svg( $name, $size ), self::kses() );
	}
}
