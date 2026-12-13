<?php
/**
 * Gift card share page: a private link (home_url/?tblr-gift=<token>) that
 * shows one card, its code, message and balance. The buyer can paste it into
 * a messaging app or open the print layout (&print=1) to print the card.
 *
 * The token is 128 random bits, so the link itself is the key (like a
 * password-reset link). The page is read-only, never cached or indexed, and
 * sends no referrer, so the token does not leak to other sites.
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

use TBLR\Frontend\Templates;
use TBLR\Rewards_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Share page.
 */
class Share {

	const QUERY = 'tblr-gift';

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards Rewards.
	 */
	public function __construct( Rewards_Service $rewards ) {
		$this->rewards = $rewards;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'init', array( __CLASS__, 'register_assets' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 0 );
	}

	/**
	 * Styles and script shared by the share page and the product page fields.
	 */
	public static function register_assets() {
		wp_register_style( 'tblr-gift-card', TBLR_URL . 'assets/css/gift-card.css', array(), TBLR_VERSION );
		wp_register_script( 'tblr-gift-card', TBLR_URL . 'assets/js/gift-card.js', array(), TBLR_VERSION, true );
	}

	/**
	 * A new share token (32 hex characters, 128 random bits).
	 *
	 * @return string
	 */
	public static function new_token() {
		return bin2hex( random_bytes( 16 ) );
	}

	/**
	 * Share link of a card (creates the token for older cards).
	 *
	 * @param object $card     Gift card row.
	 * @param bool   $printable Link to the print layout.
	 * @return string
	 */
	public static function url( $card, $printable = false ) {
		if ( ! $card || empty( $card->id ) ) {
			return '';
		}
		$token = isset( $card->share_token ) ? (string) $card->share_token : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			$token = self::new_token();
			tblr()->store()->update_gift_card( (int) $card->id, array( 'share_token' => $token ) );
			$card->share_token = $token;
		}
		$args = array( self::QUERY => $token );
		if ( $printable ) {
			$args['print'] = '1';
		}
		return add_query_arg( $args, home_url( '/' ) );
	}

	/**
	 * Render the share page when the link is opened.
	 */
	public function maybe_render() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only page opened from a link; the unguessable token is the key, like a password-reset link.
		if ( ! isset( $_GET[ self::QUERY ] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY ] ) );
		$print = isset( $_GET['print'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$card = $this->rewards->store()->get_gift_card_by_token( $token );

		nocache_headers();
		if ( ! headers_sent() ) {
			header( 'X-Robots-Tag: noindex, nofollow' );
			header( 'Referrer-Policy: no-referrer' );
			header( 'CDN-Cache-Control: no-store' );
			header( 'Cloudflare-CDN-Cache-Control: no-store' );
		}
		if ( ! $card || 'disabled' === $card->status ) {
			status_header( 404 );
			$card = null;
		}
		wp_enqueue_style( 'tblr-gift-card' );
		wp_enqueue_script( 'tblr-gift-card' );

		$expired = $card && ( 'expired' === $card->status || ( $card->expires_at && strtotime( $card->expires_at . ' UTC' ) < time() ) );
		Templates::render(
			'gift-card/share.php',
			array(
				'card'     => $card,
				'print'    => $print,
				'expired'  => $expired,
				'used_up'  => $card && ( 'redeemed' === $card->status || (float) $card->balance <= 0 ),
				'shop_url' => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
			)
		);
		exit;
	}
}
