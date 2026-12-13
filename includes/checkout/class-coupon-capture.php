<?php
/**
 * Customers often type a gift card code into the coupon field. Instead of
 * "coupon does not exist", apply it as a gift card.
 *
 * Classic cart/checkout: WC_Cart::apply_coupon() reports a missing coupon
 * through the woocommerce_coupon_error filter, where the gift card is applied
 * and the error is replaced by a success notice.
 * Blocks: the Store API apply-coupon route throws before any filter, so the
 * error response is rewritten into a normal cart response after the route ran
 * (the cart session and nonce have been checked by then).
 *
 * Unknown codes count as failed gift card guesses (rate limited).
 *
 * @package TBLR
 */

namespace TBLR\Checkout;

use TBLR\Frontend\Rate_Limiter;
use TBLR\Rewards_Service;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Coupon field capture.
 */
class Coupon_Capture {

	/**
	 * Redemption.
	 *
	 * @var Redemption
	 */
	private $redemption;

	/**
	 * Constructor.
	 *
	 * @param Redemption $redemption Redemption.
	 */
	public function __construct( Redemption $redemption ) {
		$this->redemption = $redemption;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_coupon_error', array( $this, 'coupon_error' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'store_api_apply_coupon' ), 10, 3 );
	}

	/**
	 * Whether a typed code could be a gift card.
	 *
	 * @param string $code Code.
	 * @return string Normalized code or ''.
	 */
	private function candidate( $code ) {
		if ( ! $this->redemption->enabled( 'gift_card' ) ) {
			return '';
		}
		$code = Rewards_Service::normalize_code( $code );
		return strlen( $code ) >= 6 && strlen( $code ) <= 64 ? $code : '';
	}

	/**
	 * Try a code as a gift card.
	 *
	 * @param string $code Raw code.
	 * @return string|\WP_Error|null Success message, error, or null when it is not a gift card.
	 */
	private function try_code( $code ) {
		$code = $this->candidate( $code );
		if ( '' === $code || Rate_Limiter::blocked() ) {
			return null;
		}
		if ( ! $this->redemption->rewards()->store()->get_gift_card_by_code( $code ) ) {
			Rate_Limiter::hit();
			return null;
		}
		return $this->redemption->apply_gift_card( $code );
	}

	/**
	 * Classic: replace "coupon does not exist" for gift card codes.
	 *
	 * @param string          $message Error message.
	 * @param int             $code    Error code.
	 * @param \WC_Coupon|null $coupon  Coupon.
	 * @return string
	 */
	public function coupon_error( $message, $code, $coupon ) {
		if ( \WC_Coupon::E_WC_COUPON_NOT_EXIST !== (int) $code || ! $coupon instanceof \WC_Coupon || ! function_exists( 'WC' ) || ! WC()->session ) {
			return $message;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return $message; // Store API requests are handled in store_api_apply_coupon().
		}
		$result = $this->try_code( $coupon->get_code() );
		if ( null === $result ) {
			return $message;
		}
		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		wc_add_notice( $result, 'success' );
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		return '';
	}

	/**
	 * Blocks: turn a failed apply-coupon response for a gift card code into
	 * a successful cart response.
	 *
	 * @param mixed           $response Response.
	 * @param array           $handler  Route handler.
	 * @param WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public function store_api_apply_coupon( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $response instanceof WP_REST_Response || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return $response;
		}
		if ( ! preg_match( '#^/wc/store(/v\d+)?/cart/apply-coupon/?$#', $request->get_route() ) || 400 !== $response->get_status() ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || empty( $data['code'] ) || 'woocommerce_rest_cart_coupon_error' !== $data['code'] || ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return $response;
		}
		$typed = (string) $request->get_param( 'code' );
		if ( '' === $typed || ( function_exists( 'wc_get_coupon_id_by_code' ) && wc_get_coupon_id_by_code( wc_format_coupon_code( $typed ) ) ) ) {
			return $response; // A real coupon that failed for its own reasons.
		}
		$normalized = Rewards_Service::normalize_code( $typed );
		$choices    = $this->redemption->choices();
		$result     = in_array( $normalized, $choices['gift_cards'], true )
			? __( 'This gift card is already applied.', 'thought-bulb-loyalty-rewards' )
			: $this->try_code( $typed );
		if ( null === $result ) {
			return $response;
		}
		if ( is_wp_error( $result ) ) {
			$data['message'] = $result->get_error_message();
			$response->set_data( $data );
			return $response;
		}
		$this->redemption->flash( $result, 'success' );
		try {
			$schema = \Automattic\WooCommerce\StoreApi\StoreApi::container()->get( \Automattic\WooCommerce\StoreApi\SchemaController::class )->get( 'cart' );
			WC()->cart->calculate_totals();
			$response->set_data( $schema->get_item_response( WC()->cart ) );
			$response->set_status( 200 );
		} catch ( \Throwable $e ) {
			// The gift card is applied in the session either way; the next cart refresh shows it.
			$data['message'] = $result;
			$response->set_data( $data );
		}
		return $response;
	}
}
