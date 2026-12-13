<?php
/**
 * Referrals: each account has a code, ?tblr_ref=CODE sets a cookie, and the
 * friend's first paid order (as a new customer, not the referrer themselves)
 * gives points to both.
 *
 * @package TBLR
 */

namespace TBLR\Earning;

use TBLR\Rewards_Service;
use WC_Order;

defined( 'ABSPATH' ) || exit;

/**
 * Referrals.
 */
class Referrals {

	const COOKIE = 'tblr_ref';
	const META   = '_tblr_referral_code';
	const DONE   = '_tblr_referral';

	/**
	 * Rewards.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Earning (for the paid statuses).
	 *
	 * @var Earning
	 */
	private $earning;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards Rewards.
	 * @param Earning         $earning Earning.
	 */
	public function __construct( Rewards_Service $rewards, Earning $earning ) {
		$this->rewards = $rewards;
		$this->earning = $earning;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( 'template_redirect', array( $this, 'capture' ), 5 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'stamp_order' ), 10, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'stamp_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( $this, 'order_status_changed' ), 30, 4 );
	}

	/**
	 * Whether referrals are on.
	 *
	 * @return bool
	 */
	public function enabled() {
		return $this->rewards->settings()->on( 'referral_enabled' );
	}

	/**
	 * Share link for an account.
	 *
	 * @param object $account Account.
	 * @return string
	 */
	public function link( $account ) {
		$code = $this->rewards->referral_code( $account );
		if ( '' === $code ) {
			return '';
		}
		/**
		 * Page the referral link points to.
		 *
		 * @param string $url Home URL.
		 */
		$base = (string) apply_filters( 'tblr_referral_landing_url', home_url( '/' ) );
		return add_query_arg( 'tblr_ref', rawurlencode( $code ), $base );
	}

	/**
	 * Clean a code.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	private static function clean( $code ) {
		return substr( strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) ), 0, 64 );
	}

	/**
	 * Remember the referral code from the link.
	 */
	public function capture() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public share link, read-only lookup.
		if ( ! $this->enabled() || empty( $_GET['tblr_ref'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see above.
		$code     = self::clean( sanitize_text_field( wp_unslash( $_GET['tblr_ref'] ) ) );
		$referrer = $this->rewards->store()->get_account_by_referral_code( $code );
		if ( ! $referrer || 'active' !== $referrer->status ) {
			return;
		}
		if ( is_user_logged_in() && get_current_user_id() === (int) $referrer->user_id ) {
			return;
		}
		/**
		 * How long a referral link is remembered (seconds).
		 *
		 * @param int $seconds Seconds.
		 */
		$ttl = (int) apply_filters( 'tblr_referral_cookie_lifetime', 30 * DAY_IN_SECONDS );
		wc_setcookie( self::COOKIE, $code, time() + $ttl, is_ssl(), true );
		$_COOKIE[ self::COOKIE ] = $code;
	}

	/**
	 * Copy the cookie onto the order (classic + Store API).
	 *
	 * @param WC_Order $order Order.
	 */
	public function stamp_order( $order ) {
		if ( ! $this->enabled() || ! $order instanceof WC_Order || empty( $_COOKIE[ self::COOKIE ] ) ) {
			return;
		}
		$code = self::clean( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) );
		if ( '' !== $code ) {
			$order->update_meta_data( self::META, $code );
		}
	}

	/**
	 * Complete the referral when the order is paid, undo it if the order is
	 * cancelled or refunded.
	 *
	 * @param int      $order_id Order.
	 * @param string   $from     Old.
	 * @param string   $to       New.
	 * @param WC_Order $order    Order.
	 */
	public function order_status_changed( $order_id, $from, $to, $order = null ) {
		unset( $from );
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof WC_Order ) {
			return;
		}
		if ( in_array( $to, array( 'cancelled', 'refunded' ), true ) ) {
			$this->reverse( $order );
			return;
		}
		/**
		 * Order statuses that complete a referral.
		 *
		 * @param string[] $statuses Statuses.
		 */
		$statuses = (array) apply_filters( 'tblr_referral_statuses', $this->earning->earn_statuses() );
		if ( $this->enabled() && in_array( $to, $statuses, true ) ) {
			$this->complete( $order );
		}
	}

	/**
	 * Give the referral points if the order qualifies.
	 *
	 * @param WC_Order $order Order.
	 */
	public function complete( WC_Order $order ) {
		$code = (string) $order->get_meta( self::META );
		if ( '' === $code || $order->get_meta( self::DONE ) ) {
			return;
		}
		$result   = $this->evaluate( $order, $code );
		$referrer = $result['referrer'];
		if ( ! empty( $result['error'] ) ) {
			$order->update_meta_data( self::DONE, array( 'status' => 'rejected' ) );
			$order->save();
			/* translators: %s: reason */
			$order->add_order_note( sprintf( __( 'Referral not rewarded: %s', 'thought-bulb-loyalty-rewards' ), $result['error'] ) );
			return;
		}
		$friend = $result['friend'];
		$this->rewards->store()->update_account( (int) $friend->id, array( 'referred_by_email' => $referrer->email ) );

		$settings = $this->rewards->settings();
		$given    = array();
		$pairs    = array(
			'referrer' => array( $referrer, (int) $settings->get( 'referral_referrer_points' ) ),
			'friend'   => array( $friend, (int) $settings->get( 'referral_friend_points' ) ),
		);
		foreach ( $pairs as $role => $pair ) {
			list( $account, $points ) = $pair;
			if ( $points <= 0 ) {
				continue;
			}
			$this->rewards->award_points(
				(int) $account->id,
				$points,
				'referral',
				array(
					'source'      => 'referral',
					'external_id' => 'referral:' . (int) $friend->id . ':' . $role,
					'order_id'    => $order->get_id(),
					'note'        => 'referrer' === $role
						/* translators: %s: order number */
						? sprintf( __( 'Referred a friend (order #%s)', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() )
						: __( 'Referred by a friend', 'thought-bulb-loyalty-rewards' ),
				)
			);
			$given[ $role ] = $points;
		}
		$order->update_meta_data(
			self::DONE,
			array(
				'status'   => 'rewarded',
				'referrer' => (int) $referrer->id,
				'friend'   => (int) $friend->id,
				'points'   => $given,
			)
		);
		$order->save();
		$order->add_order_note(
			sprintf(
				/* translators: 1: referrer email, 2: points for the referrer, 3: points for the customer */
				__( 'Referral by %1$s rewarded: %2$s to the referrer, %3$s to this customer.', 'thought-bulb-loyalty-rewards' ),
				$referrer->email,
				$this->rewards->points_label( isset( $given['referrer'] ) ? $given['referrer'] : 0 ),
				$this->rewards->points_label( isset( $given['friend'] ) ? $given['friend'] : 0 )
			)
		);

		/**
		 * Fires after a referral was rewarded.
		 *
		 * @param int $referrer_account_id Referrer.
		 * @param int $friend_account_id   Friend.
		 * @param int $order_id            Order.
		 */
		do_action( 'tblr_referral_completed', (int) $referrer->id, (int) $friend->id, $order->get_id() );
	}

	/**
	 * Check a referral.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $code  Code.
	 * @return array{referrer:object|null,friend:object|null,error:string}
	 */
	private function evaluate( WC_Order $order, $code ) {
		$out      = array(
			'referrer' => null,
			'friend'   => null,
			'error'    => '',
		);
		$store    = $this->rewards->store();
		$referrer = $store->get_account_by_referral_code( $code );
		if ( ! $referrer || 'active' !== $referrer->status ) {
			$out['error'] = __( 'the referral code no longer exists.', 'thought-bulb-loyalty-rewards' );
			return $out;
		}
		$out['referrer'] = $referrer;
		$email           = strtolower( (string) $order->get_billing_email() );
		$user_id         = (int) $order->get_customer_id();
		$referrer_user   = (int) $referrer->user_id ? get_userdata( (int) $referrer->user_id ) : null;
		if ( strtolower( $referrer->email ) === $email || ( $user_id && (int) $referrer->user_id === $user_id ) || ( $referrer_user && strtolower( $referrer_user->user_email ) === $email ) ) {
			$out['error'] = __( 'customers can’t refer themselves.', 'thought-bulb-loyalty-rewards' );
			return $out;
		}
		// Only new customers: no earlier paid order with this email or account.
		$paid    = array( 'wc-processing', 'wc-completed', 'wc-on-hold', 'wc-refunded' );
		$query   = array(
			'status'  => $paid,
			'exclude' => array( $order->get_id() ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- one id, limit 1.
			'limit'   => 1,
			'return'  => 'ids',
			'type'    => 'shop_order',
		);
		$earlier = wc_get_orders( array_merge( $query, array( 'billing_email' => $email ) ) );
		if ( ! $earlier && $user_id ) {
			$earlier = wc_get_orders( array_merge( $query, array( 'customer_id' => $user_id ) ) );
		}
		if ( $earlier ) {
			$out['error'] = __( 'the customer had ordered before.', 'thought-bulb-loyalty-rewards' );
			return $out;
		}
		$friend = $this->rewards->find_or_create_account(
			$user_id,
			$email,
			array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
			)
		);
		if ( is_wp_error( $friend ) ) {
			$out['error'] = $friend->get_error_message();
			return $out;
		}
		if ( (int) $friend->id === (int) $referrer->id ) {
			$out['error'] = __( 'customers can’t refer themselves.', 'thought-bulb-loyalty-rewards' );
			return $out;
		}
		if ( '' !== (string) $friend->referred_by_email || $store->ledger_exists( 'referral', 'referral:' . (int) $friend->id . ':referrer' ) || $store->ledger_exists( 'referral', 'referral:' . (int) $friend->id . ':friend' ) ) {
			$out['error'] = __( 'the customer was already referred.', 'thought-bulb-loyalty-rewards' );
			return $out;
		}
		$out['friend'] = $friend;
		return $out;
	}

	/**
	 * Take referral points back when the qualifying order is cancelled/refunded.
	 *
	 * @param WC_Order $order Order.
	 */
	private function reverse( WC_Order $order ) {
		$done = $order->get_meta( self::DONE );
		if ( ! is_array( $done ) || 'rewarded' !== ( isset( $done['status'] ) ? $done['status'] : '' ) ) {
			return;
		}
		$accounts = array(
			'referrer' => (int) $done['referrer'],
			'friend'   => (int) $done['friend'],
		);
		foreach ( (array) $done['points'] as $role => $points ) {
			if ( empty( $accounts[ $role ] ) || (int) $points <= 0 ) {
				continue;
			}
			$this->rewards->adjust(
				$accounts[ $role ],
				'points',
				-1 * (int) $points,
				array(
					'reason'      => 'refund',
					'source'      => 'referral',
					'external_id' => 'referral:' . (int) $done['friend'] . ':' . $role . ':reversed',
					'order_id'    => $order->get_id(),
					'lifetime'    => false,
					/* translators: %s: order number */
					'note'        => sprintf( __( 'Referral order #%s cancelled or refunded', 'thought-bulb-loyalty-rewards' ), $order->get_order_number() ),
				)
			);
		}
		$done['status'] = 'reversed';
		$order->update_meta_data( self::DONE, $done );
		$order->save();
		$order->add_order_note( __( 'Referral points taken back because the order was cancelled or refunded.', 'thought-bulb-loyalty-rewards' ) );
	}
}
