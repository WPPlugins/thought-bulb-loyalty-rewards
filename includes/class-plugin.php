<?php
/**
 * Main plugin container.
 *
 * @package TBLR
 */

namespace TBLR;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap / service container.
 */
final class Plugin {

	/**
	 * Instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Services.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * Get instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot all services. Runs on plugins_loaded once WooCommerce is present.
	 */
	public function boot() {
		Install::maybe_upgrade();

		$this->services['settings']   = new Settings();
		$this->services['store']      = new Data\Store();
		$this->services['rewards']    = new Rewards_Service( $this->store(), $this->settings() );
		$this->services['imports']    = new Import\Manager( $this->rewards() );
		$this->services['rest_admin'] = new Rest\Admin_Controller( $this->settings(), $this->store(), $this->imports() );
		$this->services['privacy']    = new Privacy( $this->store() );
		$this->services['lifecycle']  = new Lifecycle();

		// Storefront: redemption at checkout, earning, referrals, My Account, gift card products and emails.
		$this->services['redemption']         = new Checkout\Redemption( $this->rewards() );
		$this->services['order_redemptions']  = new Checkout\Order_Redemptions( $this->rewards() );
		$this->services['rewards_box']        = new Checkout\Box( $this->services['redemption'] );
		$this->services['coupon_capture']     = new Checkout\Coupon_Capture( $this->services['redemption'] );
		$this->services['earning']            = new Earning\Earning( $this->rewards() );
		$this->services['referrals']          = new Earning\Referrals( $this->rewards(), $this->services['earning'] );
		$this->services['my_account']         = new Frontend\My_Account( $this->rewards(), $this->services['referrals'] );
		$this->services['social']             = new Earning\Social( $this->rewards() );
		$this->services['widget']             = new Frontend\Widget( $this->rewards(), $this->services['referrals'], $this->services['social'] );
		$this->services['gift_card_products'] = new Gift_Cards\Products();
		$this->services['gift_card_issuer']   = new Gift_Cards\Issuer( $this->rewards() );
		$this->services['gift_card_share']    = new Gift_Cards\Share( $this->rewards() );
		$this->services['emails']             = new Gift_Cards\Emails();

		foreach ( $this->services as $service ) {
			if ( method_exists( $service, 'hooks' ) ) {
				$service->hooks();
			}
		}

		if ( is_admin() ) {
			$this->services['admin'] = new Admin\Admin( $this->settings(), $this->store(), $this->imports() );
			$this->services['admin']->hooks();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'tblr', new Cli( $this->store(), $this->imports() ) );
		}

		/**
		 * Fires after Thought Bulb Loyalty & Rewards has booted. Add-ons (e.g. Pro) hook here.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'tblr_loaded', $this );
	}

	/**
	 * Register/replace a service (used by add-ons).
	 *
	 * @param string $id      Service id.
	 * @param object $service Service.
	 */
	public function set( $id, $service ) {
		$this->services[ $id ] = $service;
	}

	/**
	 * Get a service.
	 *
	 * @param string $id Service id.
	 * @return object|null
	 */
	public function get( $id ) {
		return isset( $this->services[ $id ] ) ? $this->services[ $id ] : null;
	}

	/**
	 * Settings.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->services['settings'];
	}

	/**
	 * Data store.
	 *
	 * @return Data\Store
	 */
	public function store() {
		return $this->services['store'];
	}

	/**
	 * Rewards service (balances, ledger, gift cards).
	 *
	 * @return Rewards_Service
	 */
	public function rewards() {
		return $this->services['rewards'];
	}

	/**
	 * Import manager.
	 *
	 * @return Import\Manager
	 */
	public function imports() {
		return $this->services['imports'];
	}
}
