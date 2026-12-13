<?php
/**
 * Throttles failed gift card code guesses, so codes can't be brute-forced
 * through the checkout box, the coupon field, the Store API or the balance
 * checker.
 *
 * Each visitor is limited by connection IP, WooCommerce session and user. The
 * IP is REMOTE_ADDR only: forwarding headers (X-Forwarded-For and the like)
 * are sent by the client and can be faked, so they are never trusted unless a
 * site behind a known proxy says so through the tblr_gift_card_client_ip
 * filter. A site-wide limit on failed guesses also applies, so changing IP
 * or session doesn't get around the per-visitor limit.
 *
 * @package TBLR
 */

namespace TBLR\Frontend;

defined( 'ABSPATH' ) || exit;

/**
 * Rate limiter.
 */
class Rate_Limiter {

	/**
	 * Failed attempts allowed per window.
	 *
	 * @return int
	 */
	public static function limit() {
		/**
		 * Failed gift card code attempts allowed per visitor per window.
		 *
		 * @param int $limit Attempts.
		 */
		return max( 1, (int) apply_filters( 'tblr_gift_card_attempt_limit', 10 ) );
	}

	/**
	 * Window length in seconds.
	 *
	 * @return int
	 */
	public static function window() {
		/**
		 * Window (seconds) for the failed gift card attempt limit.
		 *
		 * @param int $seconds Seconds.
		 */
		return max( 60, (int) apply_filters( 'tblr_gift_card_attempt_window', 15 * MINUTE_IN_SECONDS ) );
	}

	/**
	 * Failed attempts allowed across the whole site per window, from all
	 * visitors together.
	 *
	 * @return int
	 */
	public static function site_limit() {
		/**
		 * Failed gift card code attempts allowed site-wide per window.
		 *
		 * @param int $limit Attempts.
		 */
		return max( self::limit(), (int) apply_filters( 'tblr_gift_card_site_attempt_limit', 100 ) );
	}

	/**
	 * The connection's IP address. Only REMOTE_ADDR, which the client can't
	 * set; IPv6 addresses are grouped by /64, the block a single host
	 * usually gets.
	 *
	 * @return string Empty if unknown.
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		/**
		 * The visitor's IP address for the gift card attempt limit. Sites
		 * behind a reverse proxy or CDN can return the client IP from the
		 * header their proxy sets. Only do this when that proxy always
		 * overwrites the header, or visitors can fake it.
		 *
		 * @param string $ip REMOTE_ADDR.
		 */
		$ip = (string) apply_filters( 'tblr_gift_card_client_ip', $ip );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return '';
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			if ( false !== $packed ) {
				return inet_ntop( substr( $packed, 0, 8 ) . str_repeat( "\0", 8 ) ) . '/64';
			}
		}
		return $ip;
	}

	/**
	 * Transient key for the site-wide counter.
	 *
	 * @return string
	 */
	private static function site_key() {
		return 'tblr_rl_site';
	}

	/**
	 * Transient keys identifying the visitor.
	 *
	 * @return string[]
	 */
	private static function keys() {
		$keys = array();
		$ip   = self::client_ip();
		if ( '' !== $ip ) {
			$keys[] = 'tblr_rl_' . md5( 'ip|' . $ip );
		}
		if ( function_exists( 'WC' ) && WC()->session && WC()->session->get_customer_id() ) {
			$keys[] = 'tblr_rl_' . md5( 'session|' . WC()->session->get_customer_id() );
		}
		if ( is_user_logged_in() ) {
			$keys[] = 'tblr_rl_' . md5( 'user|' . get_current_user_id() );
		}
		return $keys;
	}

	/**
	 * Whether the visitor is currently blocked.
	 *
	 * @return bool
	 */
	public static function blocked() {
		$site = get_transient( self::site_key() );
		if ( is_array( $site ) && (int) $site['n'] >= self::site_limit() ) {
			return true;
		}
		foreach ( self::keys() as $key ) {
			$entry = get_transient( $key );
			if ( is_array( $entry ) && (int) $entry['n'] >= self::limit() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Record a failed attempt.
	 */
	public static function hit() {
		$now    = time();
		$keys   = self::keys();
		$keys[] = self::site_key();
		foreach ( $keys as $key ) {
			$entry = get_transient( $key );
			if ( ! is_array( $entry ) || $now - (int) $entry['t'] >= self::window() ) {
				$entry = array(
					'n' => 0,
					't' => $now,
				);
			}
			++$entry['n'];
			set_transient( $key, $entry, max( 1, self::window() - ( $now - (int) $entry['t'] ) ) );
		}
	}

	/**
	 * Message shown while blocked.
	 *
	 * @return string
	 */
	public static function message() {
		return __( 'Too many invalid gift card codes. Please wait a few minutes and try again.', 'thought-bulb-loyalty-rewards' );
	}
}
