<?php
/**
 * Resolve external customer references to a WordPress user and email.
 *
 * Order (first hit wins):
 *   1. Email → existing WP user.
 *   2. Customer ID: a WooCommerce user ID (platform "woocommerce"), or a Shopify
 *      customer ID stored in user meta by the store migration tool (platform
 *      "shopify"; numeric or gid://shopify/Customer/123 values both match).
 *   3. Email with no WP user → "pending" customer: the balance is kept on an
 *      email-keyed account and claimed when they register or log in.
 *
 * @package TBLR
 */

namespace TBLR\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Customer resolver.
 */
class Customer_Resolver {

	/**
	 * Per-run cache.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Config.
	 *
	 * @var array
	 */
	private $config;

	/**
	 * Constructor.
	 *
	 * @param array $config Job config: platform, customer_meta_key.
	 */
	public function __construct( array $config ) {
		$this->config = $config;
	}

	/**
	 * Resolve.
	 *
	 * @param array $row Normalized row with email and/or customer_ref.
	 * @return array{user_id:int,email:string,how:string}|null
	 */
	public function resolve( array $row ) {
		$email = isset( $row['email'] ) ? strtolower( trim( (string) $row['email'] ) ) : '';
		$email = is_email( $email ) ? $email : '';
		$ref   = isset( $row['customer_ref'] ) ? trim( (string) $row['customer_ref'] ) : '';
		$ck    = $email . '|' . $ref;
		if ( array_key_exists( $ck, $this->cache ) ) {
			return $this->cache[ $ck ];
		}
		$result             = apply_filters( 'tblr_import_resolve_customer', $this->do_resolve( $email, $ref ), $row, $this->config );
		$this->cache[ $ck ] = $result;
		return $result;
	}

	/**
	 * Do resolve.
	 *
	 * @param string $email Email.
	 * @param string $ref   Customer reference.
	 * @return array|null
	 */
	private function do_resolve( $email, $ref ) {
		if ( $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return array(
					'user_id' => (int) $user->ID,
					'email'   => $email,
					'how'     => 'email',
				);
			}
		}

		$platform = isset( $this->config['platform'] ) ? $this->config['platform'] : 'generic';
		$numeric  = self::numeric_id( $ref );
		if ( $numeric ) {
			$user_id = 0;
			if ( 'woocommerce' === $platform ) {
				$user    = get_user_by( 'id', (int) $numeric );
				$user_id = $user ? (int) $user->ID : 0;
			} elseif ( 'shopify' === $platform ) {
				foreach ( $this->customer_meta_keys() as $key ) {
					$user_id = $this->user_by_meta( $key, $numeric );
					if ( $user_id ) {
						break;
					}
				}
			}
			if ( $user_id ) {
				$user = get_userdata( $user_id );
				return array(
					'user_id' => $user_id,
					'email'   => $user ? strtolower( $user->user_email ) : $email,
					'how'     => 'customer_id',
				);
			}
		}

		if ( $email ) {
			return array(
				'user_id' => 0,
				'email'   => $email,
				'how'     => 'pending',
			);
		}
		return null;
	}

	/**
	 * Find a user by meta value (numeric or GID).
	 *
	 * @param string $key   Meta key.
	 * @param string $value Numeric id.
	 * @return int
	 */
	private function user_by_meta( $key, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT user_id FROM %i WHERE meta_key = %s AND (meta_value = %s OR meta_value LIKE %s) LIMIT 1',
				$wpdb->usermeta,
				$key,
				$value,
				'%/' . $wpdb->esc_like( $value )
			)
		);
	}

	/**
	 * Meta keys that may hold a Shopify customer id.
	 *
	 * @return string[]
	 */
	private function customer_meta_keys() {
		$keys = array( '_shopify_customer_id', 'shopify_customer_id', '_shopify_id', 'shopify_id' );
		if ( ! empty( $this->config['customer_meta_key'] ) ) {
			array_unshift( $keys, (string) $this->config['customer_meta_key'] );
		}
		return array_unique( apply_filters( 'tblr_shopify_customer_meta_keys', $keys ) );
	}

	/**
	 * Strip GID prefix ("gid://shopify/Customer/123" -> "123").
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function numeric_id( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '~/(\d+)$~', $value, $m ) ) {
			return $m[1];
		}
		return preg_match( '/^\d+$/', $value ) ? $value : '';
	}
}
