<?php
/**
 * Gift card designs: a colour, a title and an optional image. The buyer picks
 * one on the product page; it is used in the gift card email, on the share
 * page and on the printable card. The store owner edits the list under
 * Settings → Gift cards.
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

defined( 'ABSPATH' ) || exit;

/**
 * Designs.
 */
class Designs {

	const MAX = 12;

	/**
	 * Built-in designs (also the setting's default).
	 *
	 * @param bool $translate Translate the titles (false before init).
	 * @return array[] Rows: id, title, color, image (attachment id), enabled (yes|no).
	 */
	public static function defaults( $translate = true ) {
		$rows = array(
			array( 'classic', $translate ? __( 'Gift card', 'thought-bulb-loyalty-rewards' ) : 'Gift card', '#1f2937' ),
			array( 'birthday', $translate ? __( 'Happy birthday', 'thought-bulb-loyalty-rewards' ) : 'Happy birthday', '#db2777' ),
			array( 'thanks', $translate ? __( 'Thank you', 'thought-bulb-loyalty-rewards' ) : 'Thank you', '#0f766e' ),
			array( 'congrats', $translate ? __( 'Congratulations', 'thought-bulb-loyalty-rewards' ) : 'Congratulations', '#7c3aed' ),
			array( 'love', $translate ? __( 'With love', 'thought-bulb-loyalty-rewards' ) : 'With love', '#be123c' ),
			array( 'anniversary', $translate ? __( 'Happy anniversary', 'thought-bulb-loyalty-rewards' ) : 'Happy anniversary', '#b45309' ),
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array(
				'id'      => $row[0],
				'title'   => $row[1],
				'color'   => $row[2],
				'image'   => 0,
				'enabled' => 'yes',
			);
		}
		return $out;
	}

	/**
	 * Clean the designs setting.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array[]
	 */
	public static function sanitize( $rows ) {
		$out  = array();
		$seen = array();
		$n    = 0;
		foreach ( is_array( $rows ) ? array_slice( $rows, 0, self::MAX ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			++$n;
			$id = isset( $row['id'] ) ? substr( sanitize_key( (string) $row['id'] ), 0, 40 ) : '';
			if ( '' === $id || isset( $seen[ $id ] ) ) {
				$id = 'design-' . $n;
				while ( isset( $seen[ $id ] ) ) {
					$id .= 'x';
				}
			}
			$seen[ $id ] = true;
			$title       = isset( $row['title'] ) && is_scalar( $row['title'] ) ? mb_substr( trim( sanitize_text_field( (string) $row['title'] ) ), 0, 60 ) : '';
			$color       = isset( $row['color'] ) && is_scalar( $row['color'] ) ? sanitize_hex_color( trim( (string) $row['color'] ) ) : '';
			$image       = isset( $row['image'] ) ? absint( $row['image'] ) : 0;
			$out[]       = array(
				'id'      => $id,
				'title'   => $title,
				'color'   => $color ? strtolower( $color ) : '#1f2937',
				'image'   => $image && wp_attachment_is_image( $image ) ? $image : 0,
				'enabled' => ! isset( $row['enabled'] ) || in_array( $row['enabled'], array( true, 1, '1', 'yes', 'true', 'on' ), true ) ? 'yes' : 'no',
			);
		}
		return $out;
	}

	/**
	 * Every design from the settings.
	 *
	 * @return array[]
	 */
	public static function all() {
		$rows = tblr()->settings()->get( 'gift_card_designs' );
		$rows = is_array( $rows ) ? $rows : self::defaults();
		/**
		 * Gift card designs (id, title, color, image, enabled).
		 *
		 * @param array[] $rows Designs.
		 */
		return (array) apply_filters( 'tblr_gift_card_designs', $rows );
	}

	/**
	 * Designs buyers can pick, in order. Never empty: falls back to the first
	 * built-in design.
	 *
	 * @return array[]
	 */
	public static function enabled() {
		$rows = array_values(
			array_filter(
				self::all(),
				function ( $row ) {
					return is_array( $row ) && ! empty( $row['id'] ) && 'yes' === ( isset( $row['enabled'] ) ? $row['enabled'] : 'yes' );
				}
			)
		);
		return $rows ? $rows : array( self::defaults()[0] );
	}

	/**
	 * A design by id, or the first enabled one.
	 *
	 * @param string $id Design id.
	 * @return array
	 */
	public static function get( $id ) {
		foreach ( self::all() as $row ) {
			if ( is_array( $row ) && isset( $row['id'] ) && (string) $row['id'] === (string) $id ) {
				return $row;
			}
		}
		return self::enabled()[0];
	}

	/**
	 * Black or white text, whichever reads better on a background.
	 *
	 * @param string $hex Background (#rrggbb).
	 * @return string
	 */
	public static function text_color( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$c = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		$l = 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
		return $l > 0.4 ? '#111111' : '#ffffff';
	}

	/**
	 * Image URL of a design ('' for none).
	 *
	 * @param array $design Design.
	 * @return string
	 */
	public static function image_url( array $design ) {
		$id = isset( $design['image'] ) ? (int) $design['image'] : 0;
		$u  = $id ? wp_get_attachment_image_url( $id, 'large' ) : '';
		return $u ? (string) $u : '';
	}

	/**
	 * The card itself: design colour, optional image, title, amount and
	 * (optionally) the code. Table markup with inline styles so it renders the
	 * same in email clients, on the share page and when printed.
	 *
	 * @param object $card Gift card row.
	 * @param array  $args show_code (bool), amount (float|null, default: balance).
	 * @return string HTML.
	 */
	public static function card_html( $card, array $args = array() ) {
		$args   = wp_parse_args(
			$args,
			array(
				'show_code' => true,
				'amount'    => null,
			)
		);
		$design = self::get( isset( $card->design ) ? (string) $card->design : '' );
		$bg     = sanitize_hex_color( $design['color'] ) ? $design['color'] : '#1f2937';
		$fg     = self::text_color( $bg );
		$title  = '' !== (string) $design['title'] ? $design['title'] : __( 'Gift card', 'thought-bulb-loyalty-rewards' );
		$image  = self::image_url( $design );
		$amount = null === $args['amount'] ? (float) $card->balance : (float) $args['amount'];
		$store  = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

		$html = '<table role="presentation" class="tblr-gc-card" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:520px;margin:0 auto 16px;border-collapse:separate;background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';border-radius:14px;">';
		if ( $image ) {
			$html .= '<tr><td style="padding:0;"><img src="' . esc_url( $image ) . '" alt="" width="520" style="display:block;width:100%;height:auto;border:0;border-radius:14px 14px 0 0;" /></td></tr>';
		}
		$html .= '<tr><td style="padding:24px 24px 22px;font-family:inherit;">';
		$html .= '<div style="font-size:13px;letter-spacing:0.04em;text-transform:uppercase;opacity:0.85;color:' . esc_attr( $fg ) . ';">' . esc_html( $store ) . '</div>';
		$html .= '<div style="font-size:26px;line-height:1.25;font-weight:700;margin:6px 0 16px;color:' . esc_attr( $fg ) . ';">' . esc_html( $title ) . '</div>';
		$html .= '<div style="font-size:32px;line-height:1.1;font-weight:700;color:' . esc_attr( $fg ) . ';">' . wp_kses_post( wc_price( $amount, array( 'currency' => $card->currency ) ) ) . '</div>';
		if ( $args['show_code'] ) {
			$html .= '<div style="margin-top:16px;padding:10px 12px;background:#ffffff;color:#111111;border-radius:8px;text-align:center;">';
			$html .= '<div style="font-size:11px;letter-spacing:0.04em;text-transform:uppercase;color:#555555;">' . esc_html__( 'Gift card code', 'thought-bulb-loyalty-rewards' ) . '</div>';
			$html .= '<div class="tblr-gc-card__code" style="font-family:Menlo,Consolas,monospace;font-size:20px;font-weight:700;letter-spacing:2px;color:#111111;word-break:break-all;">' . esc_html( $card->code ) . '</div>';
			$html .= '</div>';
		}
		$html .= '</td></tr></table>';
		/**
		 * Gift card design markup (email, share page and printable card).
		 *
		 * @param string $html   HTML.
		 * @param object $card   Gift card.
		 * @param array  $design Design.
		 * @param array  $args   Args.
		 */
		return (string) apply_filters( 'tblr_gift_card_html', $html, $card, $design, $args );
	}
}
