<?php
/**
 * The "Rewards" box on the cart and checkout.
 *
 * Classic pages: rendered above the cart / outside the checkout form, with
 * plain POST forms (nonce) handled on wp_loaded, then a redirect back.
 * Blocks: the same HTML is prepended to the Cart/Checkout blocks. A small
 * script sends the forms through the Store API (extensionCartUpdate, namespace
 * "tblr") so totals refresh without a reload, and re-renders the box from the
 * cart response (extensions.tblr.box_html). Without JavaScript the forms
 * still post and reload.
 *
 * @package TBLR
 */

namespace TBLR\Checkout;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use TBLR\Frontend\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Rewards box.
 */
class Box {

	const NONCE = 'tblr_redeem';

	/**
	 * Redemption.
	 *
	 * @var Redemption
	 */
	private $redemption;

	/**
	 * Whether the box was already printed on this page.
	 *
	 * @var bool
	 */
	private $printed = false;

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
		add_action( 'woocommerce_before_cart', array( $this, 'print_classic' ), 5 );
		add_action( 'woocommerce_before_checkout_form', array( $this, 'print_classic' ), 15 );
		add_filter( 'render_block', array( $this, 'render_block' ), 10, 2 );
		add_action( 'wp_loaded', array( $this, 'handle_post' ), 20 );
		add_action( 'wc_ajax_tblr_box', array( $this, 'ajax_box' ) );
		add_action( 'wc_ajax_tblr_redeem', array( $this, 'ajax_redeem' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ) );
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_store_api();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api' ) );
		}
	}

	/**
	 * Whether there is anything to offer at all.
	 *
	 * @return bool
	 */
	private function active() {
		$r = $this->redemption;
		return $r->enabled( 'points' ) || $r->enabled( 'credit' ) || $r->enabled( 'gift_card' ) || $r->rewards()->settings()->on( 'earn_enabled' );
	}

	/**
	 * Box variables.
	 *
	 * @param string $context classic|blocks.
	 * @return array|null Null when there is nothing to show.
	 */
	public function data( $context ) {
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() || ! $this->active() ) {
			return null;
		}
		$r        = $this->redemption;
		$rewards  = $r->rewards();
		$settings = $rewards->settings();
		$account  = $r->account();
		$choices  = $r->choices();
		$applied  = array(
			'points'    => null,
			'credit'    => null,
			'gift_card' => array(),
		);
		foreach ( $r->cart_redemptions() as $line ) {
			if ( 'gift_card' === $line['type'] ) {
				$applied['gift_card'][ $line['ref'] ] = $line;
			} else {
				$applied[ $line['type'] ] = $line;
			}
		}

		$data = array(
			'context'    => $context,
			'nonce'      => wp_create_nonce( self::NONCE ),
			'notices'    => $r->take_flash(),
			'rewards'    => $rewards,
			'earn'       => 0,
			'points'     => null,
			'credit'     => null,
			'gift_cards' => null,
			'login_url'  => '',
		);

		/**
		 * Points the customer will earn for the current cart.
		 *
		 * @param int      $points Points.
		 * @param \WC_Cart $cart   Cart.
		 */
		$data['earn'] = (int) apply_filters( 'tblr_cart_earn_points', 0, WC()->cart );

		if ( $r->enabled( 'points' ) && $account && ! $r->blocked_by_cart( 'points' ) ) {
			$available = $r->points_available( $account );
			if ( $available > 0 || $applied['points'] ) {
				$data['points'] = array(
					'available' => $available,
					'value'     => $rewards->points_to_money( $available ),
					'max'       => $r->max_points(),
					'min'       => max( 1, (int) $settings->get( 'redeem_min_points' ) ),
					'applied'   => $applied['points'],
					'chosen'    => $choices['points'],
				);
			}
		}
		if ( $r->enabled( 'credit' ) && $account && ! $r->blocked_by_cart( 'credit' ) ) {
			$available = $r->credit_available( $account );
			if ( $available > 0 || $applied['credit'] ) {
				$data['credit'] = array(
					'available' => $available,
					'applied'   => $applied['credit'],
					'chosen'    => $choices['credit'],
				);
			}
		}
		if ( $r->enabled( 'gift_card' ) ) {
			$cards = array();
			foreach ( $choices['gift_cards'] as $code ) {
				$card = $rewards->store()->get_gift_card_by_code( $code );
				if ( ! $card ) {
					continue;
				}
				$cards[] = array(
					'code'    => $card->code,
					'masked'  => Redemption::mask( $card->code ),
					'amount'  => isset( $applied['gift_card'][ (int) $card->id ] ) ? (float) $applied['gift_card'][ (int) $card->id ]['amount'] : 0.0,
					'balance' => (float) $card->balance,
				);
			}
			$data['gift_cards'] = array(
				'blocked' => $r->blocked_by_cart( 'gift_card' ),
				'applied' => $cards,
				'can_add' => count( $cards ) < Redemption::MAX_CARDS,
			);
		}
		if ( ! is_user_logged_in() && ( $r->enabled( 'points' ) || $r->enabled( 'credit' ) ) ) {
			$return = 'blocks' === $context || is_checkout() ? wc_get_checkout_url() : wc_get_cart_url();
			if ( wp_doing_ajax() && wp_get_raw_referer() ) {
				$return = wp_validate_redirect( wp_get_raw_referer(), $return );
			}
			$data['login_url'] = wp_login_url( $return );
		}

		if ( ! $data['earn'] && ! $data['points'] && ! $data['credit'] && ! $data['gift_cards'] && ! $data['login_url'] && ! $data['notices'] ) {
			return null;
		}
		/**
		 * Filter the rewards box variables.
		 *
		 * @param array  $data    Variables.
		 * @param string $context classic|blocks.
		 */
		return apply_filters( 'tblr_rewards_box_data', $data, $context );
	}

	/**
	 * Box HTML.
	 *
	 * @param string $context classic|blocks.
	 * @return string
	 */
	public function html( $context ) {
		$data = $this->data( $context );
		return $data ? Templates::html( 'checkout/rewards-box.php', $data ) : '';
	}

	/**
	 * Classic cart / checkout.
	 */
	public function print_classic() {
		if ( $this->printed ) {
			return;
		}
		$this->printed = true;
		// The slot stays even when the box is empty, so the script can fill it after a cart change.
		printf( '<div class="tblr-box-slot" data-tblr-classic-slot data-tblr-nonce="%s">', esc_attr( wp_create_nonce( self::NONCE ) ) );
		echo $this->html( 'classic' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the template.
		echo '</div>';
	}

	/**
	 * Prepend the box to the Cart / Checkout blocks.
	 *
	 * @param string $content Block HTML.
	 * @param array  $block   Block.
	 * @return string
	 */
	public function render_block( $content, $block ) {
		if ( is_admin() || $this->printed || empty( $block['blockName'] ) || ! in_array( $block['blockName'], array( 'woocommerce/cart', 'woocommerce/checkout' ), true ) ) {
			return $content;
		}
		$this->printed = true;
		$html          = $this->html( 'blocks' );
		// Keep an empty container so the box can appear once the cart has something to show.
		return '<div class="tblr-box-slot" data-tblr-slot>' . $html . '</div>' . $content;
	}

	/**
	 * Where to go after a form post: the page the form was on (forms post to
	 * their own URL).
	 *
	 * @return string
	 */
	public static function return_url() {
		$fallback = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri || 0 === strpos( $uri, '/wp-json/' ) ) {
			$referer = wp_get_raw_referer();
			return $referer ? wp_validate_redirect( $referer, $fallback ) : $fallback;
		}
		$home   = wp_parse_url( home_url( '/' ) );
		$origin = ( isset( $home['scheme'] ) ? $home['scheme'] : 'http' ) . '://' . ( isset( $home['host'] ) ? $home['host'] : '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );
		return wp_validate_redirect( $origin . $uri, $fallback );
	}

	/**
	 * Handle the box forms (no-JS and classic pages).
	 */
	public function handle_post() {
		if ( ! isset( $_POST['tblr_action'] ) || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; the AJAX handlers verify the nonce.
		if ( isset( $_GET['wc-ajax'] ) || wp_doing_ajax() ) {
			return;
		}
		$nonce = isset( $_POST['tblr_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) ) {
			$this->redemption->flash( __( 'Your session expired. Please try again.', 'thought-bulb-loyalty-rewards' ), 'error' );
			wp_safe_redirect( $this->return_url() );
			exit;
		}
		$action = sanitize_key( wp_unslash( $_POST['tblr_action'] ) );
		$result = $this->redemption->handle(
			$action,
			array(
				'code'   => isset( $_POST['tblr_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_code'] ) ) : '',
				'points' => isset( $_POST['tblr_points'] ) ? absint( wp_unslash( $_POST['tblr_points'] ) ) : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			$this->redemption->flash( $result->get_error_message(), 'error' );
		} elseif ( $result ) {
			$this->redemption->flash( $result, 'success' );
		}
		wp_safe_redirect( $this->return_url() );
		exit;
	}

	/**
	 * Classic pages (AJAX): fresh box HTML after WooCommerce updated the cart
	 * or checkout. GET/POST ?wc-ajax=tblr_box with tblr_nonce.
	 */
	public function ajax_box() {
		if ( ! check_ajax_referer( self::NONCE, 'tblr_nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please reload the page.', 'thought-bulb-loyalty-rewards' ) ), 403 );
		}
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		wp_send_json_success( array( 'html' => $this->html( 'classic' ) ) );
	}

	/**
	 * Classic pages (AJAX): apply/remove without a reload. POST
	 * ?wc-ajax=tblr_redeem with the box form fields (tblr_nonce, tblr_action,
	 * tblr_code, tblr_points). Returns the re-rendered box; the script then
	 * asks WooCommerce to refresh the cart totals / order review.
	 */
	public function ajax_redeem() {
		if ( ! check_ajax_referer( self::NONCE, 'tblr_nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please reload the page.', 'thought-bulb-loyalty-rewards' ) ), 403 );
		}
		$action = isset( $_POST['tblr_action'] ) ? sanitize_key( wp_unslash( $_POST['tblr_action'] ) ) : '';
		$result = $this->redemption->handle(
			$action,
			array(
				'code'   => isset( $_POST['tblr_code'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_code'] ) ) : '',
				'points' => isset( $_POST['tblr_points'] ) ? absint( wp_unslash( $_POST['tblr_points'] ) ) : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			$this->redemption->flash( $result->get_error_message(), 'error' );
		} elseif ( $result ) {
			$this->redemption->flash( $result, 'success' );
		}
		if ( WC()->cart ) {
			WC()->cart->calculate_totals();
		}
		wp_send_json_success(
			array(
				'ok'   => ! is_wp_error( $result ),
				'html' => $this->html( 'classic' ),
			)
		);
	}

	/**
	 * Register / enqueue assets.
	 */
	public function assets() {
		wp_register_style( 'tblr-frontend', TBLR_URL . 'assets/css/frontend.css', array(), TBLR_VERSION );
		wp_register_script( 'tblr-frontend', TBLR_URL . 'assets/js/frontend.js', array(), TBLR_VERSION, array( 'in_footer' => true ) );
		wp_localize_script(
			'tblr-frontend',
			'tblrFrontend',
			array(
				'i18n'      => array(
					'error'  => __( 'Something went wrong. Please try again.', 'thought-bulb-loyalty-rewards' ),
					'copied' => __( 'Copied!', 'thought-bulb-loyalty-rewards' ),
				),
				'boxUrl'    => class_exists( '\WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'tblr_box' ) : '',
				'redeemUrl' => class_exists( '\WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'tblr_redeem' ) : '',
			)
		);
		if ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() && ! is_order_received_page() ) ) {
			wp_enqueue_style( 'tblr-frontend' );
			wp_enqueue_script( 'tblr-frontend' );
		} elseif ( function_exists( 'is_product' ) && is_product() ) {
			wp_enqueue_style( 'tblr-frontend' );
		}
	}

	/**
	 * Store API: update callback + cart extension data.
	 */
	public function register_store_api() {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) || ! class_exists( CartSchema::class ) ) {
			return;
		}
		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => 'tblr',
				'callback'  => array( $this, 'store_api_update' ),
			)
		);
		woocommerce_store_api_register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => 'tblr',
				'data_callback'   => array( $this, 'store_api_data' ),
				'schema_callback' => array( $this, 'store_api_schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * POST /wc/store/v1/cart/extensions {namespace: "tblr", data: {action, code, points}}.
	 *
	 * The Store API checks its own nonce / cart token before calling this.
	 *
	 * @param array $data Data.
	 * @throws RouteException On a refused action.
	 */
	public function store_api_update( $data ) {
		$data   = is_array( $data ) ? $data : array();
		$action = isset( $data['action'] ) ? sanitize_key( $data['action'] ) : '';
		$result = $this->redemption->handle(
			$action,
			array(
				'code'   => isset( $data['code'] ) ? sanitize_text_field( (string) $data['code'] ) : '',
				'points' => isset( $data['points'] ) ? absint( $data['points'] ) : 0,
			)
		);
		if ( is_wp_error( $result ) ) {
			throw new RouteException( esc_html( $result->get_error_code() ), esc_html( $result->get_error_message() ), 400 );
		}
		if ( $result ) {
			$this->redemption->flash( $result, 'success' );
		}
	}

	/**
	 * Cart extension data.
	 *
	 * @return array
	 */
	public function store_api_data() {
		$choices = $this->redemption->choices();
		return array(
			'box_html'   => $this->html( 'blocks' ),
			'points'     => (int) $choices['points'],
			'credit'     => (bool) $choices['credit'],
			'gift_cards' => array_map( array( Redemption::class, 'mask' ), $choices['gift_cards'] ),
		);
	}

	/**
	 * Cart extension schema.
	 *
	 * @return array
	 */
	public function store_api_schema() {
		return array(
			'box_html'   => array(
				'description' => __( 'Rendered rewards box.', 'thought-bulb-loyalty-rewards' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'points'     => array(
				'description' => __( 'Points chosen for this order.', 'thought-bulb-loyalty-rewards' ),
				'type'        => 'integer',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'credit'     => array(
				'description' => __( 'Whether store credit is used.', 'thought-bulb-loyalty-rewards' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'gift_cards' => array(
				'description' => __( 'Applied gift cards (masked).', 'thought-bulb-loyalty-rewards' ),
				'type'        => 'array',
				'items'       => array( 'type' => 'string' ),
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
		);
	}
}
