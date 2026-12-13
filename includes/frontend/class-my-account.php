<?php
/**
 * My Account → Rewards, and the [tblr_rewards] / [tblr_gift_card_balance]
 * shortcodes.
 *
 * @package TBLR
 */

namespace TBLR\Frontend;

use TBLR\Earning\Referrals;
use TBLR\Install;
use TBLR\Rewards_Service;

defined( 'ABSPATH' ) || exit;

/**
 * My Account.
 */
class My_Account {

	/**
	 * WooCommerce account endpoint key (prefixed).
	 */
	const ENDPOINT = 'tblr-rewards';

	/**
	 * Default URL slug of the page (/my-account/rewards/), filterable.
	 */
	const DEFAULT_SLUG = 'rewards';

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Referrals.
	 *
	 * @var Referrals
	 */
	private $referrals;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards   Rewards.
	 * @param Referrals       $referrals Referrals.
	 */
	public function __construct( Rewards_Service $rewards, Referrals $referrals ) {
		$this->rewards   = $rewards;
		$this->referrals = $referrals;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_filter( 'woocommerce_get_query_vars', array( $this, 'query_vars' ) );
		add_filter( 'woocommerce_account_menu_items', array( $this, 'menu_items' ) );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( $this, 'endpoint' ) );
		add_filter( 'woocommerce_endpoint_' . self::ENDPOINT . '_title', array( $this, 'title' ) );
		add_action( 'init', array( Install::class, 'maybe_flush_rewrite_rules' ), 99 );
		add_action( 'template_redirect', array( $this, 'save_birthday' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_shortcode( 'tblr_rewards', array( $this, 'shortcode_rewards' ) );
		add_shortcode( 'tblr_gift_card_balance', array( $this, 'shortcode_balance' ) );
	}

	/**
	 * Endpoint slug (filterable).
	 *
	 * @return string
	 */
	public static function slug() {
		/**
		 * URL slug of the My Account rewards page.
		 *
		 * @param string $slug Slug.
		 */
		return sanitize_title( (string) apply_filters( 'tblr_my_account_endpoint', self::DEFAULT_SLUG ) );
	}

	/**
	 * URL of the rewards page.
	 *
	 * @return string
	 */
	public static function url() {
		if ( ! function_exists( 'wc_get_page_id' ) || wc_get_page_id( 'myaccount' ) <= 0 ) {
			return '';
		}
		return wc_get_account_endpoint_url( self::ENDPOINT );
	}

	/**
	 * Whether the page is switched on.
	 *
	 * @return bool
	 */
	private function enabled() {
		return $this->rewards->settings()->on( 'my_account_enabled' );
	}

	/**
	 * Register the endpoint with WooCommerce (it adds the rewrite endpoint).
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function query_vars( $vars ) {
		$vars[ self::ENDPOINT ] = self::slug();
		return $vars;
	}

	/**
	 * Menu entry before "Log out".
	 *
	 * @param array $items Items.
	 * @return array
	 */
	public function menu_items( $items ) {
		if ( ! $this->enabled() ) {
			return $items;
		}
		$out = array();
		foreach ( $items as $key => $label ) {
			if ( 'customer-logout' === $key ) {
				$out[ self::ENDPOINT ] = __( 'Rewards', 'thought-bulb-loyalty-rewards' );
			}
			$out[ $key ] = $label;
		}
		if ( ! isset( $out[ self::ENDPOINT ] ) ) {
			$out[ self::ENDPOINT ] = __( 'Rewards', 'thought-bulb-loyalty-rewards' );
		}
		return $out;
	}

	/**
	 * Page title.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Rewards', 'thought-bulb-loyalty-rewards' );
	}

	/**
	 * Assets on the account page.
	 */
	public function assets() {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			wp_enqueue_style( 'tblr-frontend' );
			wp_enqueue_script( 'tblr-frontend' );
		}
	}

	// Labels.

	/**
	 * Short phrase for why points were earned (emails).
	 *
	 * @param string $reason   Reason.
	 * @param int    $order_id Order.
	 * @return string
	 */
	public static function reason_phrase( $reason, $order_id = 0 ) {
		switch ( $reason ) {
			case 'earn':
				/* translators: %s: order number */
				return $order_id ? sprintf( __( 'for order #%s', 'thought-bulb-loyalty-rewards' ), self::order_number( $order_id ) ) : __( 'for your purchase', 'thought-bulb-loyalty-rewards' );
			case 'signup':
				return __( 'for joining', 'thought-bulb-loyalty-rewards' );
			case 'review':
				return __( 'for your review', 'thought-bulb-loyalty-rewards' );
			case 'birthday':
				return __( 'for your birthday', 'thought-bulb-loyalty-rewards' );
			case 'referral':
				return __( 'for a referral', 'thought-bulb-loyalty-rewards' );
			case 'social':
				return __( 'for following or sharing us', 'thought-bulb-loyalty-rewards' );
			case 'cashback':
				/* translators: %s: order number */
				return $order_id ? sprintf( __( 'as cashback on order #%s', 'thought-bulb-loyalty-rewards' ), self::order_number( $order_id ) ) : __( 'as cashback', 'thought-bulb-loyalty-rewards' );
		}
		return '';
	}

	/**
	 * Order number for display.
	 *
	 * @param int $order_id Order.
	 * @return string
	 */
	private static function order_number( $order_id ) {
		$order = wc_get_order( $order_id );
		return $order ? (string) $order->get_order_number() : (string) $order_id;
	}

	/**
	 * Human label for a ledger entry.
	 *
	 * @param object $entry Ledger row.
	 * @return string
	 */
	public static function ledger_label( $entry ) {
		$order = (int) $entry->order_id ? self::order_number( (int) $entry->order_id ) : '';
		switch ( $entry->reason ) {
			case 'earn':
				/* translators: %s: order number */
				$label = $order ? sprintf( __( 'Earned on order #%s', 'thought-bulb-loyalty-rewards' ), $order ) : __( 'Earned on a purchase', 'thought-bulb-loyalty-rewards' );
				break;
			case 'cashback':
				/* translators: %s: order number */
				$label = $order ? sprintf( __( 'Cashback on order #%s', 'thought-bulb-loyalty-rewards' ), $order ) : __( 'Cashback', 'thought-bulb-loyalty-rewards' );
				break;
			case 'redeem':
				/* translators: %s: order number */
				$label = $order ? sprintf( __( 'Used on order #%s', 'thought-bulb-loyalty-rewards' ), $order ) : __( 'Used at checkout', 'thought-bulb-loyalty-rewards' );
				break;
			case 'restore':
				/* translators: %s: order number */
				$label = $order ? sprintf( __( 'Returned from order #%s', 'thought-bulb-loyalty-rewards' ), $order ) : __( 'Returned from an order', 'thought-bulb-loyalty-rewards' );
				break;
			case 'refund':
				/* translators: %s: order number */
				$label = $order ? sprintf( __( 'Order #%s refunded or cancelled', 'thought-bulb-loyalty-rewards' ), $order ) : __( 'Order refunded or cancelled', 'thought-bulb-loyalty-rewards' );
				break;
			case 'signup':
				$label = __( 'Welcome bonus', 'thought-bulb-loyalty-rewards' );
				break;
			case 'review':
				$label = __( 'Product review', 'thought-bulb-loyalty-rewards' );
				break;
			case 'birthday':
				$label = __( 'Birthday bonus', 'thought-bulb-loyalty-rewards' );
				break;
			case 'referral':
				$label = __( 'Referral', 'thought-bulb-loyalty-rewards' );
				break;
			case 'social':
				$label = \TBLR\Earning\Social::ledger_label( $entry );
				break;
			case 'import':
				$label = __( 'Balance from our previous store', 'thought-bulb-loyalty-rewards' );
				break;
			case 'expire':
				$label = __( 'Expired', 'thought-bulb-loyalty-rewards' );
				break;
			case 'tier':
				$label = __( 'VIP tier reward', 'thought-bulb-loyalty-rewards' );
				break;
			default:
				$label = __( 'Adjusted by the store', 'thought-bulb-loyalty-rewards' );
		}
		/**
		 * Label for a rewards history entry shown to customers.
		 *
		 * @param string $label Label.
		 * @param object $entry Ledger row.
		 */
		return (string) apply_filters( 'tblr_ledger_label', $label, $entry );
	}

	// Page.

	/**
	 * Variables for the rewards template.
	 *
	 * @param string $context account|shortcode.
	 * @return array|null
	 */
	public function data( $context = 'account' ) {
		$user = wp_get_current_user();
		if ( ! $user || ! $user->ID ) {
			return null;
		}
		$account = $this->rewards->account_for_user( $user->ID );
		if ( ! $account ) {
			return null;
		}
		$settings = $this->rewards->settings();
		$emails   = array_unique( array_filter( array( strtolower( $user->user_email ), strtolower( (string) $account->email ) ) ) );
		$cards    = array();
		foreach ( $emails as $email ) {
			foreach ( $this->rewards->store()->gift_cards_for_customer( $email ) as $card ) {
				$cards[ (int) $card->id ] = $card;
			}
		}
		krsort( $cards );
		$earn = $settings->on( 'earn_enabled' );
		/**
		 * Lines added at the top of "Ways to earn" in My Account → Rewards, for
		 * earning rules that live in an add-on (Pro: "Buy over $40, get $5
		 * cashback"). Plain text; return the lines you were given plus your own.
		 *
		 * @since 1.2.0
		 *
		 * @param string[]        $lines   Lines.
		 * @param Rewards_Service $rewards Rewards service.
		 */
		$ways = array();
		foreach ( (array) apply_filters( 'tblr_account_earn_lines', array(), $this->rewards ) as $line ) {
			if ( is_scalar( $line ) && '' !== (string) $line ) {
				$ways[] = (string) $line;
			}
		}
		$rate = (float) $settings->get( 'earn_points_per_unit' );
		if ( $earn && $rate > 0 ) {
			$ways[] = $rate >= 1 && floor( $rate ) === $rate
				? sprintf(
					/* translators: 1: points, e.g. "1 point", 2: amount, e.g. "$1.00" */
					__( '%1$s for every %2$s you spend', 'thought-bulb-loyalty-rewards' ),
					$this->rewards->points_label( (int) $rate ),
					\TBLR\Rewards_Service::money( 1 )
				)
				: sprintf(
					/* translators: 1: points, e.g. "1 point", 2: amount, e.g. "$1.00" */
					__( '%1$s for every %2$s you spend', 'thought-bulb-loyalty-rewards' ),
					$this->rewards->points_label( 1 ),
					\TBLR\Rewards_Service::money( 1 / $rate )
				);
		}
		if ( $earn && (int) $settings->get( 'earn_review_points' ) > 0 ) {
			/* translators: %s: points */
			$ways[] = sprintf( __( '%s for reviewing a product you bought', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( (int) $settings->get( 'earn_review_points' ) ) );
		}
		if ( $earn && (int) $settings->get( 'earn_birthday_points' ) > 0 ) {
			/* translators: %s: points */
			$ways[] = sprintf( __( '%s on your birthday', 'thought-bulb-loyalty-rewards' ), $this->rewards->points_label( (int) $settings->get( 'earn_birthday_points' ) ) );
		}
		$referral = null;
		if ( $this->referrals->enabled() ) {
			$referral = array(
				'link'            => $this->referrals->link( $account ),
				'referrer_points' => (int) $settings->get( 'referral_referrer_points' ),
				'friend_points'   => (int) $settings->get( 'referral_friend_points' ),
			);
		}
		$data = array(
			'context'          => $context,
			'rewards'          => $this->rewards,
			'account'          => $account,
			'points_value'     => $this->rewards->points_to_money( (int) $account->points_balance ),
			'can_redeem'       => $settings->on( 'redeem_points_enabled' ),
			'points_enabled'   => $this->rewards->points_enabled(),
			'ways_to_earn'     => $ways,
			'gift_cards'       => array_values( $cards ),
			'history'          => $this->rewards->store()->recent_ledger( (int) $account->id, 'shortcode' === $context ? 5 : 20 ),
			'birthday_enabled' => $earn && (int) $settings->get( 'earn_birthday_points' ) > 0,
			'birthday_nonce'   => wp_create_nonce( 'tblr_birthday' ),
			'referral'         => $referral,
			'max_birthday'     => current_datetime()->format( 'Y-m-d' ),
		);
		/**
		 * Filter the My Account rewards variables.
		 *
		 * @param array  $data    Variables.
		 * @param string $context account|shortcode.
		 */
		return apply_filters( 'tblr_my_account_data', $data, $context );
	}

	/**
	 * My Account → Rewards.
	 */
	public function endpoint() {
		if ( ! $this->enabled() ) {
			echo '<p>' . esc_html__( 'This page is not available.', 'thought-bulb-loyalty-rewards' ) . '</p>';
			return;
		}
		$data = $this->data( 'account' );
		if ( ! $data ) {
			echo '<p>' . esc_html__( 'Your rewards account could not be loaded.', 'thought-bulb-loyalty-rewards' ) . '</p>';
			return;
		}
		Templates::render( 'myaccount/rewards.php', $data );
	}

	/**
	 * Save the birthday (once; the store can change it afterwards).
	 */
	public function save_birthday() {
		if ( ! isset( $_POST['tblr_save_birthday'] ) || ! is_user_logged_in() ) {
			return;
		}
		$nonce = isset( $_POST['tblr_birthday_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_birthday_nonce'] ) ) : '';
		$back  = \TBLR\Checkout\Box::return_url();
		if ( ! wp_verify_nonce( $nonce, 'tblr_birthday' ) ) {
			wc_add_notice( __( 'Your session expired. Please try again.', 'thought-bulb-loyalty-rewards' ), 'error' );
			wp_safe_redirect( $back );
			exit;
		}
		$account = $this->rewards->account_for_user( get_current_user_id() );
		$value   = isset( $_POST['tblr_birthday'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_birthday'] ) ) : '';
		$date    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value, wp_timezone() );
		$today   = current_datetime();
		if ( ! $account ) {
			wc_add_notice( __( 'Your rewards account could not be loaded.', 'thought-bulb-loyalty-rewards' ), 'error' );
		} elseif ( ! empty( $account->birthday ) ) {
			wc_add_notice( __( 'Your birthday is already saved. Please contact us to change it.', 'thought-bulb-loyalty-rewards' ), 'error' );
		} elseif ( ! $date || $date->format( 'Y-m-d' ) !== $value || (int) $date->format( 'Y' ) < 1900 || $date > $today ) {
			wc_add_notice( __( 'Please enter a valid date of birth.', 'thought-bulb-loyalty-rewards' ), 'error' );
		} else {
			$this->rewards->store()->update_account( (int) $account->id, array( 'birthday' => $date->format( 'Y-m-d' ) ) );
			wc_add_notice( __( 'Thanks! Your birthday has been saved.', 'thought-bulb-loyalty-rewards' ) );
		}
		wp_safe_redirect( $back );
		exit;
	}

	// Shortcodes.

	/**
	 * [tblr_rewards]: the customer's rewards summary.
	 *
	 * @return string
	 */
	public function shortcode_rewards() {
		wp_enqueue_style( 'tblr-frontend' );
		wp_enqueue_script( 'tblr-frontend' );
		if ( ! is_user_logged_in() ) {
			$login = function_exists( 'wc_get_page_permalink' ) && wc_get_page_id( 'myaccount' ) > 0 ? wc_get_page_permalink( 'myaccount' ) : wp_login_url( get_permalink() );
			return '<div class="tblr-rewards tblr-rewards--guest"><p>' . wp_kses(
				sprintf(
					/* translators: %s: login URL */
					__( '<a href="%s">Log in or create an account</a> to see your points and rewards.', 'thought-bulb-loyalty-rewards' ),
					esc_url( $login )
				),
				array( 'a' => array( 'href' => array() ) )
			) . '</p></div>';
		}
		$data = $this->data( 'shortcode' );
		return $data ? Templates::html( 'myaccount/rewards.php', $data ) : '';
	}

	/**
	 * [tblr_gift_card_balance]: anyone can check a code's balance.
	 *
	 * @return string
	 */
	public function shortcode_balance() {
		wp_enqueue_style( 'tblr-frontend' );
		$result = null;
		$code   = '';
		if ( isset( $_POST['tblr_balance_code'] ) ) {
			$nonce = isset( $_POST['tblr_balance_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['tblr_balance_nonce'] ) ) : '';
			$valid = wp_verify_nonce( $nonce, 'tblr_gift_card_balance' );
			$code  = $valid ? Rewards_Service::normalize_code( sanitize_text_field( wp_unslash( $_POST['tblr_balance_code'] ) ) ) : '';
			if ( ! $valid ) {
				$result = new \WP_Error( 'tblr_nonce', __( 'Your session expired. Please try again.', 'thought-bulb-loyalty-rewards' ) );
			} elseif ( Rate_Limiter::blocked() ) {
				$result = new \WP_Error( 'tblr_rate_limited', Rate_Limiter::message() );
			} elseif ( '' === $code ) {
				$result = new \WP_Error( 'tblr_gc_empty_code', __( 'Please enter a gift card code.', 'thought-bulb-loyalty-rewards' ) );
			} else {
				$card = $this->rewards->store()->get_gift_card_by_code( $code );
				if ( ! $card ) {
					Rate_Limiter::hit();
					$result = new \WP_Error( 'tblr_gc_not_found', __( 'This gift card code is not valid.', 'thought-bulb-loyalty-rewards' ) );
				} else {
					$result = $card;
				}
			}
		}
		return Templates::html(
			'shortcodes/gift-card-balance.php',
			array(
				'nonce'  => wp_create_nonce( 'tblr_gift_card_balance' ),
				'code'   => $code,
				'result' => $result,
			)
		);
	}
}
