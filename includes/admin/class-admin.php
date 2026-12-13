<?php
/**
 * Admin: one React app page (WordPress components) under WooCommerce.
 *
 * @package TBLR
 */

namespace TBLR\Admin;

use TBLR\Data\Store;
use TBLR\Import\Manager;
use TBLR\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Admin bootstrap.
 */
class Admin {

	const SLUG = 'thought-bulb-loyalty-rewards';

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Imports.
	 *
	 * @var Manager
	 */
	private $imports;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings.
	 * @param Store    $store    Store.
	 * @param Manager  $imports  Imports.
	 */
	public function __construct( Settings $settings, Store $store, Manager $imports ) {
		$this->settings = $settings;
		$this->store    = $store;
		$this->imports  = $imports;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'admin_post_tblr_export', array( $this, 'export' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TBLR_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Menu under WooCommerce.
	 */
	public function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Thought Bulb Loyalty & Rewards', 'thought-bulb-loyalty-rewards' ),
			__( 'Loyalty & Rewards', 'thought-bulb-loyalty-rewards' ),
			'manage_woocommerce',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * App mount point.
	 */
	public function render() {
		echo '<div class="wrap tblr-admin-wrap"><div id="tblr-admin-app" class="tblr-admin"><p>' . esc_html__( 'Loading…', 'thought-bulb-loyalty-rewards' ) . '</p></div></div>';
	}

	/**
	 * Enqueue the built app on our page only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		$asset_file = TBLR_DIR . 'build/admin.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array(
			'dependencies' => array( 'wp-element', 'wp-components', 'wp-api-fetch', 'wp-i18n', 'wp-hooks', 'wp-primitives' ),
			'version'      => TBLR_VERSION,
		);
		wp_enqueue_script( 'tblr-admin', TBLR_URL . 'build/admin.js', $asset['dependencies'], $asset['version'], true );
		wp_set_script_translations( 'tblr-admin', 'thought-bulb-loyalty-rewards' );
		wp_enqueue_style( 'wp-components' );
		// Media library, for gift card design images (Settings → Gift cards).
		wp_enqueue_media();
		// Storefront launcher styles, for the live preview in Settings.
		wp_enqueue_style( 'tblr-widget', TBLR_URL . 'assets/css/widget.css', array(), TBLR_VERSION );
		if ( is_readable( TBLR_DIR . 'build/admin.css' ) ) {
			wp_enqueue_style( 'tblr-admin', TBLR_URL . 'build/admin.css', array( 'wp-components' ), $asset['version'] );
		}

		wp_add_inline_script(
			'tblr-admin',
			'window.tblrAdmin = ' . wp_json_encode( $this->boot_data() ) . ';',
			'before'
		);

		/**
		 * Let add-ons (Pro) enqueue scripts that extend the admin app via wp.hooks.
		 */
		do_action( 'tblr_admin_enqueue' );
	}

	/**
	 * Data the app needs on first paint.
	 *
	 * @return array
	 */
	private function boot_data() {
		return array(
			'version'       => TBLR_VERSION,
			'logoUrl'       => TBLR_URL . 'assets/images/logo-mark.png',
			'isPro'         => defined( 'TBLR_PRO_VERSION' ),
			'proActive'     => defined( 'TBLR_PRO_VERSION' ),
			'currency'      => get_woocommerce_currency(),
			'symbol'        => html_entity_decode( get_woocommerce_currency_symbol() ),
			// Store price format, so previews match what customers see.
			'price'         => array(
				'decimals'    => wc_get_price_decimals(),
				'decimalSep'  => wc_get_price_decimal_separator(),
				'thousandSep' => wc_get_price_thousand_separator(),
				'position'    => get_option( 'woocommerce_currency_pos', 'left' ),
			),
			'labels'        => $this->points_labels(),
			'dismissed'     => \TBLR\Rest\Admin_Controller::dismissed(),
			'canEmail'      => \TBLR\Rest\Gift_Cards_Controller::can_email(),
			'adminUrl'      => admin_url(),
			'exportUrl'     => wp_nonce_url( admin_url( 'admin-post.php?action=tblr_export' ), 'tblr_export' ),
			'upgradeUrl'    => 'https://thoughtbulb.dev/plugins/tb-loyalty-rewards/pricing/',
			'docsUrl'       => 'https://thoughtbulb.dev/plugins/tb-loyalty-rewards/docs/',
			'supportUrl'    => 'https://thoughtbulb.dev/support/',
			'emails'        => \TBLR\Lifecycle::public_state(),
			'siteName'      => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'widgetIcons'   => \TBLR\Frontend\Icons::launcher_svgs(),
			'programEmails' => $this->program_emails(),
			'credit'        => 'yes' === tblr()->settings()->get( 'widget_credit' ),
			'designImages'  => $this->design_images(),
		);
	}

	/**
	 * Preview URLs of the gift card design images (attachment id => URL).
	 *
	 * @return array<int,string>
	 */
	private function design_images() {
		$out = array();
		foreach ( \TBLR\Gift_Cards\Designs::all() as $design ) {
			$url = is_array( $design ) ? \TBLR\Gift_Cards\Designs::image_url( $design ) : '';
			if ( $url ) {
				$out[ (int) $design['image'] ] = $url;
			}
		}
		return $out;
	}

	/**
	 * Rewards emails registered with WooCommerce (ours and add-ons'), for the
	 * Settings → Emails page. Their settings stay in WooCommerce.
	 *
	 * @return array
	 */
	private function program_emails() {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return array();
		}
		$out = array();
		foreach ( WC()->mailer()->get_emails() as $key => $email ) {
			if ( ! is_object( $email ) || empty( $email->id ) || 0 !== strpos( $email->id, 'tblr_' ) ) {
				continue;
			}
			$out[] = array(
				'id'          => $email->id,
				'title'       => wp_strip_all_tags( $email->get_title() ),
				'description' => wp_strip_all_tags( $email->get_description() ),
				'enabled'     => $email->is_enabled(),
				'url'         => admin_url( 'admin.php?page=wc-settings&tab=email&section=' . rawurlencode( strtolower( (string) $key ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Points labels; "custom" is false while they are the (translated) defaults,
	 * so the app can use proper plural forms for the admin's language.
	 *
	 * @return array
	 */
	private function points_labels() {
		$singular = trim( (string) $this->settings->get( 'points_label_singular' ) );
		$plural   = trim( (string) $this->settings->get( 'points_label_plural' ) );
		$defaults = array( '', 'point', 'points', __( 'point', 'thought-bulb-loyalty-rewards' ), __( 'points', 'thought-bulb-loyalty-rewards' ) );
		return array(
			'singular' => $singular,
			'plural'   => $plural,
			'custom'   => ! in_array( $singular, $defaults, true ) || ! in_array( $plural, $defaults, true ),
		);
	}

	/**
	 * Settings link on Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Settings', 'thought-bulb-loyalty-rewards' ) . '</a>' );
		if ( ! defined( 'TBLR_PRO_VERSION' ) ) {
			$links[] = '<a href="https://thoughtbulb.dev/plugins/tb-loyalty-rewards/pricing/" target="_blank" rel="noopener" style="font-weight:600">' . esc_html__( 'Go Pro', 'thought-bulb-loyalty-rewards' ) . '</a>';
		}
		return $links;
	}

	/**
	 * CSV export of balances (re-importable with the CSV source).
	 */
	public function export() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to export rewards data.', 'thought-bulb-loyalty-rewards' ), 403 );
		}
		check_admin_referer( 'tblr_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=rewards-balances-' . gmdate( 'Y-m-d' ) . '.csv' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Excel.
		$this->imports->export_to( $out );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
