<?php
/**
 * Storefront rewards launcher and panel, and the [tblr_rewards_panel]
 * shortcode (the same panel inline on a page).
 *
 * Cache-safe: the markup and script are the same for every visitor. After the
 * panel opens, the script asks ?wc-ajax=tblr_widget_session (never cached)
 * whether the visitor is signed in and gets a REST nonce, then loads the
 * member's balance from GET tblr/v1/widget/me. Social actions are claimed
 * with POST tblr/v1/widget/social.
 *
 * @package TBLR
 */

namespace TBLR\Frontend;

use TBLR\Earning\Referrals;
use TBLR\Earning\Social;
use TBLR\Rewards_Service;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Widget.
 */
class Widget {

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
	 * Social actions.
	 *
	 * @var Social
	 */
	private $social;

	/**
	 * Static panel data (built once per request).
	 *
	 * @var array|null
	 */
	private $data = null;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards   Rewards.
	 * @param Referrals       $referrals Referrals.
	 * @param Social          $social    Social.
	 */
	public function __construct( Rewards_Service $rewards, Referrals $referrals, Social $social ) {
		$this->rewards   = $rewards;
		$this->referrals = $referrals;
		$this->social    = $social;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'wp_enqueue_scripts', array( $this, 'assets' ), 20 );
		add_action( 'wp_footer', array( $this, 'render_launcher' ), 20 );
		add_action( 'wc_ajax_tblr_widget_session', array( $this, 'ajax_session' ) );
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_shortcode( 'tblr_rewards_panel', array( $this, 'shortcode' ) );
	}

	/**
	 * Settings shortcut.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	private function setting( $key ) {
		return $this->rewards->settings()->get( $key );
	}

	/**
	 * Whether the floating launcher shows on this page.
	 *
	 * @return bool
	 */
	public function show_launcher() {
		$show = $this->rewards->settings()->on( 'widget_enabled' ) && ! is_admin() && ! is_embed() && ! is_feed();
		if ( $show && 'no_cart_checkout' === $this->setting( 'widget_pages' ) ) {
			$show = ! ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) );
		}
		/**
		 * Whether the floating rewards launcher shows on the current page.
		 *
		 * @param bool $show Show.
		 */
		return (bool) apply_filters( 'tblr_widget_show', $show );
	}

	/**
	 * Register (and on launcher pages enqueue) the script and styles.
	 */
	public function assets() {
		wp_register_style( 'tblr-widget', TBLR_URL . 'assets/css/widget.css', array(), TBLR_VERSION );
		wp_register_script(
			'tblr-widget',
			TBLR_URL . 'assets/js/widget.js',
			array(),
			TBLR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'tblr-widget',
			'tblrWidget',
			array(
				'sessionUrl' => class_exists( '\WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'tblr_widget_session' ) : '',
				'restUrl'    => esc_url_raw( rest_url( 'tblr/v1/widget/' ) ),
				'i18n'       => array(
					'error'       => __( 'Something went wrong. Please try again.', 'thought-bulb-loyalty-rewards' ),
					'copied'      => __( 'Copied!', 'thought-bulb-loyalty-rewards' ),
					'copy'        => __( 'Copy link', 'thought-bulb-loyalty-rewards' ),
					'done'        => __( 'Done', 'thought-bulb-loyalty-rewards' ),
					'doneDay'     => __( 'Done today', 'thought-bulb-loyalty-rewards' ),
					'doneWeek'    => __( 'Done this week', 'thought-bulb-loyalty-rewards' ),
					'doneMonth'   => __( 'Done this month', 'thought-bulb-loyalty-rewards' ),
					'joinToEarn'  => __( 'Join now or sign in to collect points for this.', 'thought-bulb-loyalty-rewards' ),
					/* translators: %s: points, e.g. "10 points" */
					'earned'      => __( 'You earned %s. Thanks!', 'thought-bulb-loyalty-rewards' ),
					'already'     => __( 'You already collected these points.', 'thought-bulb-loyalty-rewards' ),
					'limit'       => __( 'You reached the limit for this action. Try again later.', 'thought-bulb-loyalty-rewards' ),
					/* translators: 1: shares used, 2: shares allowed */
					'countDay'    => __( '%1$s/%2$s today', 'thought-bulb-loyalty-rewards' ),
					/* translators: 1: shares used, 2: shares allowed */
					'countWeek'   => __( '%1$s/%2$s this week', 'thought-bulb-loyalty-rewards' ),
					/* translators: 1: shares used, 2: shares allowed */
					'countMonth'  => __( '%1$s/%2$s this month', 'thought-bulb-loyalty-rewards' ),
					/* translators: 1: shares used, 2: shares allowed */
					'countEver'   => __( '%1$s/%2$s', 'thought-bulb-loyalty-rewards' ),
					'currentTier' => __( 'Your tier', 'thought-bulb-loyalty-rewards' ),
				),
			)
		);
		if ( $this->show_launcher() ) {
			wp_enqueue_style( 'tblr-widget' );
			wp_enqueue_script( 'tblr-widget' );
		}
	}

	// Data.

	/**
	 * Static panel content, the same for every visitor.
	 *
	 * @return array
	 */
	public function data() {
		if ( null !== $this->data ) {
			return $this->data;
		}
		$settings = $this->rewards->settings();
		$r        = $this->rewards;
		$earn     = $settings->on( 'earn_enabled' );
		$account  = function_exists( 'wc_get_page_id' ) && wc_get_page_id( 'myaccount' ) > 0 ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$rewards  = $settings->on( 'my_account_enabled' ) ? My_Account::url() : '';
		$ways     = array();
		$points   = $r->points_enabled();
		$cashback = $r->has_cashback();

		/**
		 * Rows added at the top of "Ways to earn" in the rewards panel, for
		 * earning rules that live in an add-on (Pro: one row per cashback tier).
		 *
		 * Each row is an array with `id` (unique, becomes data-tblr-item),
		 * `title`, `desc` and optionally `icon` (a name from Icons, default
		 * "star"). Return the rows you were given plus your own.
		 *
		 * @since 1.2.0
		 *
		 * @param array[]         $rows    Rows: id, title, desc, icon.
		 * @param Rewards_Service $rewards Rewards service.
		 */
		foreach ( (array) apply_filters( 'tblr_panel_earn_actions', array(), $r ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) || ! isset( $row['title'] ) ) {
				continue;
			}
			$ways[] = array(
				'id'    => sanitize_key( (string) $row['id'] ),
				'icon'  => isset( $row['icon'] ) ? sanitize_key( (string) $row['icon'] ) : 'star',
				'title' => (string) $row['title'],
				'desc'  => isset( $row['desc'] ) ? (string) $row['desc'] : '',
			);
		}

		$rate = (float) $settings->get( 'earn_points_per_unit' );
		if ( $earn && $rate > 0 ) {
			$ways[] = array(
				'id'    => 'order',
				'icon'  => 'bag',
				'title' => __( 'Place an order', 'thought-bulb-loyalty-rewards' ),
				'desc'  => $rate >= 1 && floor( $rate ) === $rate
					/* translators: 1: points, e.g. "1 point", 2: amount, e.g. "$1.00" */
					? sprintf( __( '%1$s for every %2$s you spend', 'thought-bulb-loyalty-rewards' ), $r->points_label( (int) $rate ), Rewards_Service::money( 1 ) )
					/* translators: 1: points, e.g. "1 point", 2: amount, e.g. "$1.00" */
					: sprintf( __( '%1$s for every %2$s you spend', 'thought-bulb-loyalty-rewards' ), $r->points_label( 1 ), Rewards_Service::money( 1 / $rate ) ),
			);
		}
		$signup = (int) $settings->get( 'earn_signup_points' );
		if ( $earn && $signup > 0 ) {
			$ways[] = array(
				'id'    => 'signup',
				'icon'  => 'user-plus',
				'title' => __( 'Create an account', 'thought-bulb-loyalty-rewards' ),
				'desc'  => $r->points_label( $signup ),
			);
		}
		$review = (int) $settings->get( 'earn_review_points' );
		if ( $earn && $review > 0 ) {
			$ways[] = array(
				'id'    => 'review',
				'icon'  => 'review',
				'title' => __( 'Write a review', 'thought-bulb-loyalty-rewards' ),
				/* translators: %s: points */
				'desc'  => sprintf( __( '%s for reviewing a product you bought', 'thought-bulb-loyalty-rewards' ), $r->points_label( $review ) ),
			);
		}
		$birthday = (int) $settings->get( 'earn_birthday_points' );
		if ( $earn && $birthday > 0 ) {
			$ways[] = array(
				'id'    => 'birthday',
				'icon'  => 'cake',
				'title' => __( 'Birthday reward', 'thought-bulb-loyalty-rewards' ),
				/* translators: %s: points */
				'desc'  => sprintf( __( '%s on your birthday', 'thought-bulb-loyalty-rewards' ), $r->points_label( $birthday ) ),
				'link'  => $rewards ? array(
					'url'   => $rewards,
					'label' => __( 'Add your birthday', 'thought-bulb-loyalty-rewards' ),
				) : null,
			);
		}
		foreach ( $this->social->follow_actions() as $network => $action ) {
			$ways[] = array(
				'id'     => 'follow-' . $network,
				'icon'   => $network,
				/* translators: %s: social network name, e.g. Instagram */
				'title'  => sprintf( __( 'Follow us on %s', 'thought-bulb-loyalty-rewards' ), $action['name'] ),
				'desc'   => $r->points_label( $action['points'] ),
				'social' => array(
					'type'    => 'follow',
					'network' => $network,
					'url'     => $action['url'],
					'label'   => __( 'Follow', 'thought-bulb-loyalty-rewards' ),
				),
			);
		}
		foreach ( $this->social->share_actions() as $network => $action ) {
			$ways[] = array(
				'id'     => 'share-' . $network,
				'icon'   => $network,
				/* translators: %s: social network name, e.g. Facebook */
				'title'  => sprintf( __( 'Share on %s', 'thought-bulb-loyalty-rewards' ), $action['name'] ),
				'desc'   => self::share_desc( $r->points_label( $action['points'] ), (int) $action['limit'], $action['period'] ),
				'social' => array(
					'type'     => 'share',
					'network'  => $network,
					'template' => Social::share_template( $network ),
					'target'   => $action['target'],
					'period'   => $action['period'],
					'limit'    => (int) $action['limit'],
					'label'    => __( 'Share', 'thought-bulb-loyalty-rewards' ),
				),
			);
		}
		$referral = null;
		if ( $this->referrals->enabled() ) {
			$referral = array(
				'you'  => (int) $settings->get( 'referral_referrer_points' ),
				'they' => (int) $settings->get( 'referral_friend_points' ),
			);
			if ( $referral['you'] > 0 ) {
				$ways[] = array(
					'id'    => 'referral',
					'icon'  => 'users',
					'title' => __( 'Refer a friend', 'thought-bulb-loyalty-rewards' ),
					/* translators: %s: points */
					'desc'  => sprintf( __( '%s for each friend who places their first order', 'thought-bulb-loyalty-rewards' ), $r->points_label( $referral['you'] ) ),
				);
			}
		}

		$redeem = array();
		if ( $settings->on( 'redeem_points_enabled' ) ) {
			$per  = max( 1, (int) $settings->get( 'redeem_points_per_unit' ) );
			$min  = (int) $settings->get( 'redeem_min_points' );
			$desc = __( 'Order discount at checkout', 'thought-bulb-loyalty-rewards' );
			if ( $min > 0 ) {
				/* translators: 1: "Order discount at checkout", 2: points, e.g. "500 points" */
				$desc = sprintf( __( '%1$s. Minimum %2$s.', 'thought-bulb-loyalty-rewards' ), $desc, $r->points_label( $min ) );
			}
			$redeem[] = array(
				'id'    => 'points',
				'icon'  => 'discount',
				/* translators: 1: points, e.g. "100 points", 2: money, e.g. $1.00 */
				'title' => sprintf( __( '%1$s = %2$s off', 'thought-bulb-loyalty-rewards' ), $r->points_label( $per ), Rewards_Service::money( 1 ) ),
				'desc'  => $desc,
			);
		}
		if ( $settings->on( 'redeem_credit_enabled' ) ) {
			$redeem[] = array(
				'id'    => 'credit',
				'icon'  => 'wallet',
				'title' => __( 'Store credit', 'thought-bulb-loyalty-rewards' ),
				'desc'  => __( 'Pay for orders with your store credit at checkout', 'thought-bulb-loyalty-rewards' ),
			);
		}
		if ( $settings->on( 'redeem_gift_cards_enabled' ) ) {
			$redeem[] = array(
				'id'    => 'gift-cards',
				'icon'  => 'card',
				'title' => __( 'Gift cards', 'thought-bulb-loyalty-rewards' ),
				'desc'  => __( 'Enter a gift card code in the cart or at checkout', 'thought-bulb-loyalty-rewards' ),
			);
		}

		$title   = trim( (string) $this->setting( 'widget_title' ) );
		$vip     = apply_filters( 'tblr_widget_vip', array(), null );
		$eyebrow = trim( (string) $this->setting( 'widget_eyebrow' ) );
		$lead    = trim( (string) $this->setting( 'widget_guest_text' ) );
		if ( '' === $lead ) {
			if ( $points ) {
				$lead = __( 'Join our rewards program and earn points every time you shop.', 'thought-bulb-loyalty-rewards' );
			} elseif ( $cashback ) {
				$lead = __( 'Sign up to collect cashback on your orders and spend it at checkout.', 'thought-bulb-loyalty-rewards' );
			} else {
				$lead = __( 'Sign up to collect store credit and spend it at checkout.', 'thought-bulb-loyalty-rewards' );
			}
		}
		$layout  = (string) $this->setting( 'widget_layout' );
		$layout  = in_array( $layout, array( 'tabs', 'list', 'earn_list' ), true ) ? $layout : 'tabs';
		$heading = trim( (string) $this->setting( 'widget_list_heading' ) );
		if ( 'tabs' !== $layout && '' === $heading ) {
			$heading = 'earn_list' === $layout ? __( 'Ways to earn', 'thought-bulb-loyalty-rewards' ) : __( 'Your rewards', 'thought-bulb-loyalty-rewards' );
		}
		if ( $points ) {
			$card_title = __( 'Points', 'thought-bulb-loyalty-rewards' );
		} elseif ( $cashback ) {
			$card_title = __( 'Cashback rewards', 'thought-bulb-loyalty-rewards' );
		} else {
			$card_title = __( 'Rewards', 'thought-bulb-loyalty-rewards' );
		}

		$this->data = array(
			'title'         => '' !== $title ? $title : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'label'         => (string) $this->setting( 'widget_label' ),
			'eyebrow'       => '' !== $eyebrow ? $eyebrow : (string) $this->setting( 'widget_label' ),
			'lead'          => $lead,
			'points'        => $points,
			'balance_label' => $points ? __( 'Your points', 'thought-bulb-loyalty-rewards' ) : __( 'Your store credit', 'thought-bulb-loyalty-rewards' ),
			'card_title'    => $card_title,
			'layout'        => $layout,
			'list_heading'  => $heading,
			'earn'          => $ways,
			'redeem'        => 'earn_list' === $layout ? array() : $redeem,
			'referral'      => $referral,
			'vip'           => is_array( $vip ) && ! empty( $vip['tiers'] ) ? $vip : null,
			'join_url'      => $account,
			'login_url'     => $account,
			'rewards'       => $rewards,
			'store_url'     => home_url( '/' ),
			// Only when the store owner switched it on (never by default).
			'credit'        => 'yes' === $this->setting( 'widget_credit' ),
		);
		/**
		 * Filter the static content of the rewards panel (the same for everyone).
		 *
		 * @param array $data Data.
		 */
		$this->data = (array) apply_filters( 'tblr_widget_data', $this->data );
		return $this->data;
	}

	/**
	 * "25 points each time, up to 3 times a day".
	 *
	 * @param string $points Points label.
	 * @param int    $limit  Limit.
	 * @param string $period day|week|month|ever.
	 * @return string
	 */
	public static function share_desc( $points, $limit, $period ) {
		if ( 1 === $limit ) {
			switch ( $period ) {
				case 'day':
					/* translators: %s: points, e.g. "25 points" */
					return sprintf( __( '%s, once a day', 'thought-bulb-loyalty-rewards' ), $points );
				case 'week':
					/* translators: %s: points, e.g. "25 points" */
					return sprintf( __( '%s, once a week', 'thought-bulb-loyalty-rewards' ), $points );
				case 'month':
					/* translators: %s: points, e.g. "25 points" */
					return sprintf( __( '%s, once a month', 'thought-bulb-loyalty-rewards' ), $points );
			}
			/* translators: %s: points, e.g. "25 points" */
			return sprintf( __( '%s, once', 'thought-bulb-loyalty-rewards' ), $points );
		}
		$n = number_format_i18n( $limit );
		switch ( $period ) {
			case 'day':
				/* translators: 1: points, e.g. "25 points", 2: number of times */
				return sprintf( _n( '%1$s each time, up to %2$s time a day', '%1$s each time, up to %2$s times a day', $limit, 'thought-bulb-loyalty-rewards' ), $points, $n );
			case 'week':
				/* translators: 1: points, e.g. "25 points", 2: number of times */
				return sprintf( _n( '%1$s each time, up to %2$s time a week', '%1$s each time, up to %2$s times a week', $limit, 'thought-bulb-loyalty-rewards' ), $points, $n );
			case 'month':
				/* translators: 1: points, e.g. "25 points", 2: number of times */
				return sprintf( _n( '%1$s each time, up to %2$s time a month', '%1$s each time, up to %2$s times a month', $limit, 'thought-bulb-loyalty-rewards' ), $points, $n );
		}
		/* translators: 1: points, e.g. "25 points", 2: number of times */
		return sprintf( _n( '%1$s each time, up to %2$s time', '%1$s each time, up to %2$s times', $limit, 'thought-bulb-loyalty-rewards' ), $points, $n );
	}

	/**
	 * The signed-in member's data for the panel.
	 *
	 * @param object $account Account.
	 * @return array
	 */
	public function member( $account ) {
		$settings = $this->rewards->settings();
		$r        = $this->rewards;
		$points   = (int) $account->points_balance;
		$out      = array(
			'points'        => $points,
			'points_label'  => $r->points_label( $points ),
			'worth'         => '',
			'credit'        => '',
			'progress'      => null,
			'progress_text' => '',
			'referral_link' => '',
			'birthday_set'  => ! empty( $account->birthday ),
			'social'        => $this->social->status( $account ),
			'vip'           => null,
		);
		if ( $settings->on( 'redeem_points_enabled' ) ) {
			$per       = max( 1, (int) $settings->get( 'redeem_points_per_unit' ) );
			$threshold = max( $per, (int) $settings->get( 'redeem_min_points' ) );
			if ( $points > 0 ) {
				/* translators: %s: amount */
				$out['worth'] = sprintf( __( 'Worth %s at checkout', 'thought-bulb-loyalty-rewards' ), Rewards_Service::money( $r->points_to_money( $points ) ) );
			}
			if ( $points < $threshold ) {
				$out['progress']      = (int) floor( max( 0, $points ) * 100 / $threshold );
				$out['progress_text'] = sprintf(
					/* translators: 1: points still needed, e.g. "40 points", 2: amount, e.g. $1.00 */
					__( '%1$s more to unlock %2$s off', 'thought-bulb-loyalty-rewards' ),
					$r->points_label( $threshold - max( 0, $points ) ),
					Rewards_Service::money( $r->points_to_money( $threshold ) )
				);
			} else {
				$out['progress']      = 100;
				$out['progress_text'] = __( 'You have enough points for a reward. Use them at checkout.', 'thought-bulb-loyalty-rewards' );
			}
		}
		if ( ! $r->points_enabled() ) {
			// Store credit / cashback program: the headline balance is the credit.
			$out['points_label'] = Rewards_Service::money( max( 0.0, (float) $account->credit_balance ) );
			$out['worth']        = '';
			$out['progress']     = null;
		} elseif ( $settings->on( 'redeem_credit_enabled' ) && (float) $account->credit_balance > 0 ) {
			/* translators: %s: amount */
			$out['credit'] = sprintf( __( '%s store credit', 'thought-bulb-loyalty-rewards' ), Rewards_Service::money( (float) $account->credit_balance ) );
		}
		if ( $this->referrals->enabled() ) {
			$out['referral_link'] = $this->referrals->link( $account );
		}
		$vip = apply_filters( 'tblr_widget_vip', array(), $account );
		if ( is_array( $vip ) && ! empty( $vip['tiers'] ) ) {
			$out['vip'] = array(
				'current'       => isset( $vip['current'] ) ? (string) $vip['current'] : '',
				'progress'      => isset( $vip['progress'] ) && null !== $vip['progress'] ? max( 0, min( 100, (int) $vip['progress'] ) ) : null,
				'progress_text' => isset( $vip['progress_text'] ) ? (string) $vip['progress_text'] : '',
			);
		}
		/**
		 * Filter the signed-in member's data shown in the rewards panel.
		 *
		 * @param array  $out     Data.
		 * @param object $account Account.
		 */
		return (array) apply_filters( 'tblr_widget_member', $out, $account );
	}

	// Output.

	/**
	 * CSS custom properties for the root element (sanitized settings).
	 *
	 * @return string
	 */
	public function style_vars() {
		$defaults = \TBLR\Settings::defaults();
		$color    = function ( $key ) use ( $defaults ) {
			$c = sanitize_hex_color( (string) $this->setting( $key ) );
			return $c ? $c : $defaults[ $key ];
		};
		$px       = function ( $key ) {
			return max( 0, min( 200, (int) $this->setting( $key ) ) ) . 'px';
		};
		$radius   = max( 0, min( 32, (int) $this->setting( 'widget_radius' ) ) );
		$accent   = $color( 'widget_accent' );
		$vars     = array(
			'--tblr-w-bg'        => $color( 'widget_bg' ),
			'--tblr-w-fg'        => $color( 'widget_fg' ),
			'--tblr-w-accent'    => $accent,
			'--tblr-w-accent-fg' => self::readable_on( $accent ),
			'--tblr-w-radius'    => $radius >= 32 ? '999px' : $radius . 'px',
			'--tblr-w-bottom'    => $px( 'widget_offset_bottom' ),
			'--tblr-w-side'      => $px( 'widget_offset_side' ),
			'--tblr-w-bottom-m'  => $px( 'widget_offset_bottom_m' ),
			'--tblr-w-side-m'    => $px( 'widget_offset_side_m' ),
		);
		$join     = sanitize_hex_color( (string) $this->setting( 'widget_join_bg' ) );
		if ( $join ) {
			$vars['--tblr-w-join-bg'] = $join;
			$vars['--tblr-w-join-fg'] = self::readable_on( $join );
		}
		$css = '';
		foreach ( $vars as $name => $value ) {
			$css .= $name . ':' . $value . ';';
		}
		return $css;
	}

	/**
	 * Black or white, whichever reads better on a colour.
	 *
	 * @param string $hex #rgb or #rrggbb.
	 * @return string
	 */
	public static function readable_on( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( 6 !== strlen( $hex ) ) {
			return '#ffffff';
		}
		$lum = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $weight ) {
			$c    = hexdec( substr( $hex, $i * 2, 2 ) ) / 255;
			$c    = $c <= 0.03928 ? $c / 12.92 : pow( ( $c + 0.055 ) / 1.055, 2.4 );
			$lum += $weight * $c;
		}
		// Contrast with white vs. with black.
		return ( 1.05 / ( $lum + 0.05 ) ) >= ( ( $lum + 0.05 ) / 0.05 ) ? '#ffffff' : '#111111';
	}

	/**
	 * Root classes for the launcher.
	 *
	 * @return string
	 */
	private function launcher_classes() {
		$size  = (string) $this->setting( 'widget_size' );
		$style = (string) $this->setting( 'widget_style' );
		return implode(
			' ',
			array(
				'tblr-w',
				'tblr-w--float',
				'left' === $this->setting( 'widget_position' ) ? 'tblr-w--left' : 'tblr-w--right',
				'tblr-w--' . ( in_array( $size, array( 'small', 'medium', 'large' ), true ) ? $size : 'medium' ),
				'tblr-w--' . ( in_array( $style, array( 'icon_text', 'icon', 'text' ), true ) ? str_replace( '_', '-', $style ) : 'icon-text' ),
				$this->rewards->settings()->on( 'widget_shadow' ) ? 'tblr-w--shadow' : '',
			)
		);
	}

	/**
	 * Floating launcher in the footer.
	 */
	public function render_launcher() {
		if ( ! $this->show_launcher() ) {
			return;
		}
		$icon = (string) $this->setting( 'widget_icon' );
		Templates::render(
			'widget/launcher.php',
			array(
				'data'    => $this->data(),
				'uid'     => wp_unique_id( 'tblr-w-' ),
				'classes' => $this->launcher_classes(),
				'style'   => $this->style_vars(),
				'icon'    => in_array( $icon, Icons::launcher_icons(), true ) ? $icon : 'gift',
				'mode'    => (string) $this->setting( 'widget_style' ),
			)
		);
	}

	/**
	 * [tblr_rewards_panel]: the panel inline on a page.
	 *
	 * @return string
	 */
	public function shortcode() {
		wp_enqueue_style( 'tblr-widget' );
		wp_enqueue_script( 'tblr-widget' );
		return Templates::html(
			'widget/inline.php',
			array(
				'data'  => $this->data(),
				'uid'   => wp_unique_id( 'tblr-wi-' ),
				'style' => $this->style_vars(),
			)
		);
	}

	// Endpoints.

	/**
	 * ?wc-ajax=tblr_widget_session: whether the visitor is signed in, plus a
	 * REST nonce for the member endpoints. Never cached.
	 */
	public function ajax_session() {
		nocache_headers();
		$member = is_user_logged_in();
		wp_send_json(
			array(
				'member' => $member,
				'nonce'  => $member ? wp_create_nonce( 'wp_rest' ) : '',
			)
		);
	}

	/**
	 * REST routes (cookie auth; core checks the X-WP-Nonce header).
	 */
	public function routes() {
		register_rest_route(
			'tblr/v1',
			'/widget/me',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_me' ),
				'permission_callback' => array( $this, 'can_use' ),
			)
		);
		register_rest_route(
			'tblr/v1',
			'/widget/social',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_social' ),
				'permission_callback' => array( $this, 'can_use' ),
				'args'                => array(
					'type'    => array(
						'type'     => 'string',
						'required' => true,
						'enum'     => array( 'follow', 'share' ),
					),
					'network' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Signed-in customers only.
	 *
	 * @return bool|WP_Error
	 */
	public function can_use() {
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'rest_forbidden', __( 'Please sign in to see your rewards.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 401 ) );
		}
		return true;
	}

	/**
	 * GET widget/me.
	 *
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_me() {
		$account = $this->rewards->account_for_user( get_current_user_id() );
		if ( ! $account ) {
			return new WP_Error( 'tblr_account', __( 'Your rewards account could not be loaded.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		$response = rest_ensure_response( $this->member( $account ) );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * POST widget/social.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function rest_social( WP_REST_Request $request ) {
		$result = $this->social->claim( get_current_user_id(), (string) $request['type'], (string) $request['network'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$account                = $this->rewards->account_for_user( get_current_user_id() );
		$result['points_label'] = $result['points'] > 0 ? $this->rewards->points_label( $result['points'] ) : '';
		$result['member']       = $account ? $this->member( $account ) : null;
		return rest_ensure_response( $result );
	}
}
