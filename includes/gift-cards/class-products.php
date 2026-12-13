<?php
/**
 * Selling gift cards: a "Gift card" option on simple and variable products
 * (like "Virtual"), recipient fields on the product page, and the cart/order
 * data that goes with them. The card is issued when the order is paid (see
 * Issuer). The product price is the card's value; use variations for amounts.
 *
 * @package TBLR
 */

namespace TBLR\Gift_Cards;

use TBLR\Frontend\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Gift card products.
 */
class Products {

	const META = '_tblr_gift_card';

	/**
	 * Nonce for the recipient fields on the product page.
	 */
	const NONCE_ACTION = 'tblr_gift_card_recipient';
	const NONCE_FIELD  = 'tblr_gc_nonce';

	/**
	 * Per-request cache.
	 *
	 * @var array<int,bool>
	 */
	private static $cache = array();

	/**
	 * Fields collected on the product page (key => item meta key).
	 *
	 * @return array<string,string>
	 */
	public static function fields() {
		return array(
			'recipient_name'  => '_tblr_recipient_name',
			'recipient_email' => '_tblr_recipient_email',
			'message'         => '_tblr_message',
			'delivery_date'   => '_tblr_delivery_date',
			'delivery'        => '_tblr_delivery',
			'design'          => '_tblr_design',
		);
	}

	/**
	 * Delivery methods the buyer can choose (email is always offered).
	 *
	 * @return array<string,string> Method => label.
	 */
	public static function delivery_methods() {
		$settings = tblr()->settings();
		$methods  = array( 'email' => __( 'Email it', 'thought-bulb-loyalty-rewards' ) );
		if ( 'yes' === $settings->get( 'gift_card_delivery_link' ) ) {
			$methods['link'] = __( 'Get a link to share', 'thought-bulb-loyalty-rewards' );
		}
		if ( 'yes' === $settings->get( 'gift_card_delivery_print' ) ) {
			$methods['print'] = __( 'Print it', 'thought-bulb-loyalty-rewards' );
		}
		/**
		 * Gift card delivery methods offered on the product page.
		 *
		 * @param array<string,string> $methods Method => label (email, link, print).
		 */
		return (array) apply_filters( 'tblr_gift_card_delivery_methods', $methods );
	}

	/**
	 * Whether a product (or the parent of a variation) is a gift card.
	 *
	 * @param \WC_Product|int|null $product Product.
	 * @return bool
	 */
	public static function is_gift_card( $product ) {
		if ( is_numeric( $product ) ) {
			$product = wc_get_product( (int) $product );
		}
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}
		$id = $product->is_type( 'variation' ) ? (int) $product->get_parent_id() : (int) $product->get_id();
		if ( ! isset( self::$cache[ $id ] ) ) {
			$owner              = $product->is_type( 'variation' ) ? wc_get_product( $id ) : $product;
			self::$cache[ $id ] = $owner && 'yes' === $owner->get_meta( self::META );
		}
		/**
		 * Whether a product is sold as a gift card.
		 *
		 * @param bool        $is_gift_card Gift card.
		 * @param \WC_Product $product      Product.
		 */
		return (bool) apply_filters( 'tblr_is_gift_card_product', self::$cache[ $id ], $product );
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'product_type_options', array( $this, 'type_option' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );

		add_action( 'woocommerce_before_add_to_cart_button', array( $this, 'fields_html' ) );
		add_action( 'template_redirect', array( $this, 'no_page_cache' ) );
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'validate' ), 10, 4 );
		add_filter( 'woocommerce_add_cart_item_data', array( $this, 'cart_item_data' ), 10, 3 );
		add_filter( 'woocommerce_get_item_data', array( $this, 'display_cart_item' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( $this, 'order_item_meta' ), 10, 4 );
		add_filter( 'woocommerce_order_item_get_formatted_meta_data', array( $this, 'formatted_meta' ), 10, 2 );
	}

	/**
	 * "Gift card" checkbox next to Virtual / Downloadable.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	public function type_option( $options ) {
		$options['tblr_gift_card'] = array(
			'id'            => self::META,
			'wrapper_class' => 'show_if_simple show_if_variable',
			'label'         => __( 'Gift card', 'thought-bulb-loyalty-rewards' ),
			'description'   => __( 'Sell this product as a gift card: the price is the card value, and a code is emailed to the recipient once the order is paid.', 'thought-bulb-loyalty-rewards' ),
			'default'       => 'no',
		);
		return $options;
	}

	/**
	 * Save the checkbox (WooCommerce has verified its nonce and the capability).
	 *
	 * @param \WC_Product $product Product.
	 */
	public function save_product( $product ) {
		$nonce = isset( $_POST['woocommerce_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['woocommerce_meta_nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'woocommerce_save_data' ) || ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}
		$product->update_meta_data( self::META, isset( $_POST[ self::META ] ) ? 'yes' : 'no' );
		unset( self::$cache[ (int) $product->get_id() ] );
	}

	/**
	 * Posted (sticky) value of a field after a failed add to cart.
	 *
	 * @param string $key Field.
	 * @return string
	 */
	private function posted( $key ) {
		if ( true !== $this->nonce_state() ) {
			return '';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in nonce_state().
		return isset( $_POST[ 'tblr_gc_' . $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ 'tblr_gc_' . $key ] ) ) : '';
	}

	/**
	 * Whether the recipient fields came from our product form.
	 *
	 * @return bool|null True when the nonce is valid, false when one was sent
	 *                   but is not valid (expired or forged), null when none was
	 *                   sent (e.g. an add-to-cart link: no recipient details).
	 */
	private function nonce_state() {
		if ( ! isset( $_POST[ self::NONCE_FIELD ] ) ) {
			return null;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) );
		return false !== wp_verify_nonce( $nonce, self::NONCE_ACTION );
	}

	/**
	 * Keep gift card product pages out of full-page caches: the recipient form
	 * carries a nonce, and a cached copy would go stale after a day and block
	 * buying the card. Honoured by WP Rocket, W3 Total Cache, WP Super Cache,
	 * LiteSpeed, host caches that respect Cache-Control, and CDNs that read
	 * CDN-Cache-Control (Cloudflare, Rocket.net).
	 */
	public function no_page_cache() {
		if ( ! function_exists( 'is_product' ) || ! is_product() || ! self::is_gift_card( (int) get_queried_object_id() ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard cache plugin flag.
		}
		nocache_headers();
		if ( ! headers_sent() ) {
			// Hosts behind a CDN (Cloudflare, Rocket.net…) may overwrite
			// Cache-Control at the server; these CDN-only headers get through.
			header( 'CDN-Cache-Control: no-store' );
			header( 'Cloudflare-CDN-Cache-Control: no-store' );
		}
	}

	/**
	 * Recipient fields on the product page.
	 */
	public function fields_html() {
		global $product;
		if ( ! $product instanceof \WC_Product || ! self::is_gift_card( $product ) ) {
			return;
		}
		$values = array();
		foreach ( array_keys( self::fields() ) as $key ) {
			$values[ $key ] = $this->posted( $key );
		}
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD, false );
		$methods = self::delivery_methods();
		$designs = Designs::enabled();
		if ( ! isset( $methods[ $values['delivery'] ] ) ) {
			$values['delivery'] = 'email';
		}
		if ( '' === $values['design'] ) {
			$values['design'] = $designs[0]['id'];
		}
		wp_enqueue_style( 'tblr-gift-card' );
		wp_enqueue_script( 'tblr-gift-card' );
		Templates::render(
			'single-product/gift-card-fields.php',
			array(
				'product'  => $product,
				'values'   => $values,
				'min_date' => current_datetime()->format( 'Y-m-d' ),
				'max_date' => current_datetime()->modify( '+1 year' )->format( 'Y-m-d' ),
				'methods'  => $methods,
				'designs'  => $designs,
			)
		);
	}

	/**
	 * Read and validate the posted recipient fields.
	 *
	 * @return array|\WP_Error
	 */
	private function read_fields() {
		$data = array(
			'recipient_name'  => mb_substr( sanitize_text_field( $this->posted( 'recipient_name' ) ), 0, 100 ),
			'recipient_email' => sanitize_email( $this->posted( 'recipient_email' ) ),
			'message'         => mb_substr( sanitize_textarea_field( $this->posted( 'message' ) ), 0, 500 ),
			'delivery_date'   => sanitize_text_field( $this->posted( 'delivery_date' ) ),
			'delivery'        => sanitize_key( $this->posted( 'delivery' ) ),
			'design'          => sanitize_key( $this->posted( 'design' ) ),
		);
		if ( ! isset( self::delivery_methods()[ $data['delivery'] ] ) ) {
			$data['delivery'] = 'email';
		}
		$design_ids = wp_list_pluck( Designs::enabled(), 'id' );
		if ( ! in_array( $data['design'], $design_ids, true ) ) {
			$data['design'] = (string) $design_ids[0];
		}
		if ( 'email' !== $data['delivery'] ) {
			// A link or a printed card goes to the buyer: no email, no send date.
			$data['recipient_email'] = '';
			$data['delivery_date']   = '';
			return $data;
		}
		if ( '' !== $this->posted( 'recipient_email' ) && ! is_email( $data['recipient_email'] ) ) {
			return new \WP_Error( 'tblr_gc_email', __( 'Please enter a valid email address for the gift card recipient.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( '' !== $data['delivery_date'] ) {
			$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $data['delivery_date'], wp_timezone() );
			$today = current_datetime()->setTime( 0, 0 );
			if ( ! $date || $date->format( 'Y-m-d' ) !== $data['delivery_date'] || $date < $today || $date > $today->modify( '+1 year' ) ) {
				return new \WP_Error( 'tblr_gc_date', __( 'Please choose a delivery date between today and one year from now.', 'thought-bulb-loyalty-rewards' ) );
			}
			if ( $date->format( 'Y-m-d' ) === $today->format( 'Y-m-d' ) ) {
				$data['delivery_date'] = '';
			}
		}
		return $data;
	}

	/**
	 * Validate add to cart.
	 *
	 * @param bool $passed       Passed.
	 * @param int  $product_id   Product.
	 * @param int  $quantity     Quantity.
	 * @param int  $variation_id Variation.
	 * @return bool
	 */
	public function validate( $passed, $product_id, $quantity, $variation_id = 0 ) {
		unset( $quantity );
		if ( ! $passed || ! self::is_gift_card( $variation_id ? $variation_id : $product_id ) ) {
			return $passed;
		}
		if ( false === $this->nonce_state() ) {
			wc_add_notice( __( 'This page has expired. Please refresh it and enter the gift card details again.', 'thought-bulb-loyalty-rewards' ), 'error' );
			return false;
		}
		$data = $this->read_fields();
		if ( is_wp_error( $data ) ) {
			wc_add_notice( $data->get_error_message(), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Store the recipient on the cart item.
	 *
	 * @param array $data         Cart item data.
	 * @param int   $product_id   Product.
	 * @param int   $variation_id Variation.
	 * @return array
	 */
	public function cart_item_data( $data, $product_id, $variation_id ) {
		if ( ! self::is_gift_card( $variation_id ? $variation_id : $product_id ) ) {
			return $data;
		}
		$fields = $this->read_fields();
		if ( is_wp_error( $fields ) ) {
			return $data;
		}
		$fields = array_filter( $fields, 'strlen' );
		if ( $fields ) {
			$data['tblr_gift_card'] = $fields;
		}
		return $data;
	}

	/**
	 * Labels for the recipient fields.
	 *
	 * @return array<string,string>
	 */
	public static function labels() {
		return array(
			'recipient_name'  => __( 'Recipient name', 'thought-bulb-loyalty-rewards' ),
			'recipient_email' => __( 'Recipient email', 'thought-bulb-loyalty-rewards' ),
			'message'         => __( 'Message', 'thought-bulb-loyalty-rewards' ),
			'delivery_date'   => __( 'Delivery date', 'thought-bulb-loyalty-rewards' ),
			'delivery'        => __( 'Delivery', 'thought-bulb-loyalty-rewards' ),
			'design'          => __( 'Card design', 'thought-bulb-loyalty-rewards' ),
		);
	}

	/**
	 * Display a date field.
	 *
	 * @param string $key   Field.
	 * @param string $value Value.
	 * @return string
	 */
	private static function display_value( $key, $value ) {
		if ( 'delivery_date' === $key && $value ) {
			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
			return $date ? wp_date( get_option( 'date_format' ), $date->getTimestamp() ) : $value;
		}
		if ( 'delivery' === $key ) {
			$labels = array(
				'email' => __( 'By email', 'thought-bulb-loyalty-rewards' ),
				'link'  => __( 'Link to share', 'thought-bulb-loyalty-rewards' ),
				'print' => __( 'Printed card', 'thought-bulb-loyalty-rewards' ),
			);
			return isset( $labels[ $value ] ) ? $labels[ $value ] : $value;
		}
		if ( 'design' === $key && $value ) {
			$design = Designs::get( $value );
			return '' !== (string) $design['title'] ? $design['title'] : $value;
		}
		return $value;
	}

	/**
	 * Show the recipient in the cart.
	 *
	 * @param array $item_data Display data.
	 * @param array $cart_item Cart item.
	 * @return array
	 */
	public function display_cart_item( $item_data, $cart_item ) {
		if ( empty( $cart_item['tblr_gift_card'] ) || ! is_array( $cart_item['tblr_gift_card'] ) ) {
			return $item_data;
		}
		foreach ( self::labels() as $key => $label ) {
			if ( ! empty( $cart_item['tblr_gift_card'][ $key ] ) ) {
				$item_data[] = array(
					'key'   => $label,
					'value' => self::display_value( $key, $cart_item['tblr_gift_card'][ $key ] ),
				);
			}
		}
		return $item_data;
	}

	/**
	 * Copy the recipient to the order item (classic and Store API checkout).
	 *
	 * @param \WC_Order_Item_Product $item          Item.
	 * @param string                 $cart_item_key Key.
	 * @param array                  $values        Cart item.
	 * @param \WC_Order              $order         Order.
	 */
	public function order_item_meta( $item, $cart_item_key, $values, $order ) {
		unset( $cart_item_key, $order );
		if ( empty( $values['data'] ) || ! self::is_gift_card( $values['data'] ) ) {
			return;
		}
		$item->add_meta_data( self::META, 'yes', true );
		$fields = isset( $values['tblr_gift_card'] ) && is_array( $values['tblr_gift_card'] ) ? $values['tblr_gift_card'] : array();
		foreach ( self::fields() as $key => $meta_key ) {
			if ( ! empty( $fields[ $key ] ) ) {
				$item->add_meta_data( $meta_key, $fields[ $key ], true );
			}
		}
	}

	/**
	 * Show the (hidden, underscored) recipient meta on orders and emails.
	 *
	 * @param array                  $formatted Formatted meta.
	 * @param \WC_Order_Item_Product $item      Item.
	 * @return array
	 */
	public function formatted_meta( $formatted, $item ) {
		if ( ! $item instanceof \WC_Order_Item_Product || 'yes' !== $item->get_meta( self::META ) ) {
			return $formatted;
		}
		$labels = self::labels();
		$keys   = array_flip( self::fields() );
		foreach ( $item->get_meta_data() as $meta ) {
			$data = $meta->get_data();
			if ( ! isset( $keys[ $data['key'] ] ) || '' === (string) $data['value'] ) {
				continue;
			}
			$field                    = $keys[ $data['key'] ];
			$formatted[ $data['id'] ] = (object) array(
				'key'           => $data['key'],
				'value'         => $data['value'],
				'display_key'   => $labels[ $field ],
				'display_value' => wpautop( esc_html( self::display_value( $field, (string) $data['value'] ) ) ),
			);
		}
		return $formatted;
	}
}
