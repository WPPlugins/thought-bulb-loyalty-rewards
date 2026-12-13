<?php
/**
 * Social actions: points for following the store on a network or sharing it.
 *
 * Like the Shopify loyalty apps, this is an honor system: networks offer no
 * way to check that a follow or share happened, so the customer gets the
 * points when they click through. Abuse is bounded by the ledger ids:
 *
 *   social:follow:{network}:{account}                     once ever per network
 *   social:share:{network}:{account}:{period}:{n}         n = 1..limit per period
 *
 * The ledger's unique (source, external_id) key makes double clicks and
 * concurrent requests pay once, and claims are rate limited per customer.
 *
 * @package TBLR
 */

namespace TBLR\Earning;

use TBLR\Rewards_Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Social.
 */
class Social {

	const SOURCE = 'social';
	const REASON = 'social';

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
	 * Networks customers can follow (key => name).
	 *
	 * @return array<string,string>
	 */
	public static function follow_networks() {
		return array(
			'instagram' => 'Instagram',
			'x'         => 'X',
			'facebook'  => 'Facebook',
			'tiktok'    => 'TikTok',
			'youtube'   => 'YouTube',
			'linkedin'  => 'LinkedIn',
			'pinterest' => 'Pinterest',
		);
	}

	/**
	 * Networks customers can share on (key => name).
	 *
	 * @return array<string,string>
	 */
	public static function share_networks() {
		return array(
			'x'        => 'X',
			'facebook' => 'Facebook',
			'linkedin' => 'LinkedIn',
			'whatsapp' => 'WhatsApp',
		);
	}

	/**
	 * Share link template for a network; {url} and {text} are replaced
	 * (URL-encoded) in the browser.
	 *
	 * @param string $network Network.
	 * @return string
	 */
	public static function share_template( $network ) {
		$templates = array(
			'x'        => 'https://x.com/intent/tweet?url={url}&text={text}',
			'facebook' => 'https://www.facebook.com/sharer/sharer.php?u={url}',
			'linkedin' => 'https://www.linkedin.com/sharing/share-offsite/?url={url}',
			'whatsapp' => 'https://wa.me/?text={text}%20{url}',
		);
		return isset( $templates[ $network ] ) ? $templates[ $network ] : '';
	}

	/**
	 * Whether social actions can earn (earning switched on).
	 *
	 * @return bool
	 */
	private function earning_on() {
		return $this->rewards->settings()->on( 'earn_enabled' );
	}

	/**
	 * Active follow actions (points above 0 and a valid URL), in settings order.
	 *
	 * @return array[] network, name, url, points.
	 */
	public function follow_actions() {
		if ( ! $this->earning_on() ) {
			return array();
		}
		$names = self::follow_networks();
		$out   = array();
		foreach ( \TBLR\Settings::sanitize_follow( $this->rewards->settings()->get( 'social_follow' ) ) as $row ) {
			if ( $row['points'] > 0 && '' !== $row['url'] ) {
				$row['name']            = $names[ $row['network'] ];
				$out[ $row['network'] ] = $row;
			}
		}
		/**
		 * Filter the follow actions customers can earn points for.
		 *
		 * @param array[] $out Actions keyed by network.
		 */
		return (array) apply_filters( 'tblr_social_follow_actions', $out );
	}

	/**
	 * Active share actions (points above 0), in settings order.
	 *
	 * @return array[] network, name, target, points, limit, period.
	 */
	public function share_actions() {
		if ( ! $this->earning_on() ) {
			return array();
		}
		$names = self::share_networks();
		$out   = array();
		foreach ( \TBLR\Settings::sanitize_share( $this->rewards->settings()->get( 'social_share' ) ) as $row ) {
			if ( $row['points'] > 0 ) {
				$row['name']            = $names[ $row['network'] ];
				$out[ $row['network'] ] = $row;
			}
		}
		/**
		 * Filter the share actions customers can earn points for.
		 *
		 * @param array[] $out Actions keyed by network.
		 */
		return (array) apply_filters( 'tblr_social_share_actions', $out );
	}

	/**
	 * Key of the current period in the site's timezone.
	 *
	 * @param string $period day|week|month|ever.
	 * @return string
	 */
	public static function period_key( $period ) {
		$now = current_datetime();
		switch ( $period ) {
			case 'day':
				return $now->format( 'Ymd' );
			case 'week':
				return $now->format( 'o\WW' );
			case 'month':
				return $now->format( 'Ym' );
		}
		return 'ever';
	}

	/**
	 * Ledger id prefix of the shares of one network in the current period.
	 *
	 * @param array $action     Share action.
	 * @param int   $account_id Account.
	 * @return string
	 */
	private static function share_prefix( array $action, $account_id ) {
		return 'social:share:' . $action['network'] . ':' . (int) $account_id . ':' . self::period_key( $action['period'] ) . ':';
	}

	/**
	 * What an account has already done: followed networks and shares used in
	 * the current period.
	 *
	 * @param object $account Account.
	 * @return array{follow:array<string,bool>,share:array<string,int>}
	 */
	public function status( $account ) {
		$out = array(
			'follow' => array(),
			'share'  => array(),
		);
		$id  = (int) $account->id;
		$ids = $this->rewards->store()->ledger_external_ids( $id, self::SOURCE, 'social:follow:' );
		foreach ( $this->follow_actions() as $network => $action ) {
			$out['follow'][ $network ] = in_array( 'social:follow:' . $network . ':' . $id, $ids, true );
		}
		foreach ( $this->share_actions() as $network => $action ) {
			$out['share'][ $network ] = count( $this->rewards->store()->ledger_external_ids( $id, self::SOURCE, self::share_prefix( $action, $id ), 101 ) );
		}
		return $out;
	}

	/**
	 * Claims allowed per customer per window, and the window in seconds.
	 *
	 * @return int[] [limit, window].
	 */
	private static function rate() {
		/**
		 * Social action claims allowed per customer in the window.
		 *
		 * @param int $limit Claims.
		 */
		$limit = max( 1, (int) apply_filters( 'tblr_social_claim_limit', 20 ) );
		/**
		 * Window (seconds) for the social claim limit.
		 *
		 * @param int $seconds Seconds.
		 */
		$window = max( 60, (int) apply_filters( 'tblr_social_claim_window', 10 * MINUTE_IN_SECONDS ) );
		return array( $limit, $window );
	}

	/**
	 * Count a claim; false when the customer is over the limit.
	 *
	 * @param int $user_id User.
	 * @return bool
	 */
	private function throttle( $user_id ) {
		list( $limit, $window ) = self::rate();
		$key                    = 'tblr_social_rl_' . (int) $user_id;
		$now                    = time();
		$entry                  = get_transient( $key );
		if ( ! is_array( $entry ) || $now - (int) $entry['t'] >= $window ) {
			$entry = array(
				'n' => 0,
				't' => $now,
			);
		}
		if ( (int) $entry['n'] >= $limit ) {
			return false;
		}
		++$entry['n'];
		set_transient( $key, $entry, max( 1, $window - ( $now - (int) $entry['t'] ) ) );
		return true;
	}

	/**
	 * Give the points for a follow or share.
	 *
	 * @param int    $user_id User.
	 * @param string $type    follow|share.
	 * @param string $network Network key.
	 * @return array|WP_Error {status: earned|done|limit, points, used, limit}
	 */
	public function claim( $user_id, $type, $network ) {
		$actions = 'follow' === $type ? $this->follow_actions() : ( 'share' === $type ? $this->share_actions() : array() );
		if ( ! isset( $actions[ $network ] ) ) {
			return new WP_Error( 'tblr_social_action', __( 'This action is not available.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 404 ) );
		}
		$action  = $actions[ $network ];
		$account = $this->rewards->account_for_user( $user_id );
		if ( ! $account || 'active' !== $account->status ) {
			return new WP_Error( 'tblr_account', __( 'Your rewards account could not be loaded.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 403 ) );
		}
		$id = (int) $account->id;

		if ( 'follow' === $type ) {
			$external = 'social:follow:' . $network . ':' . $id;
			if ( $this->rewards->store()->ledger_exists( self::SOURCE, $external ) ) {
				return array(
					'status' => 'done',
					'points' => 0,
				);
			}
			if ( ! $this->throttle( $user_id ) ) {
				return self::too_many();
			}
			/* translators: %s: social network name, e.g. Instagram */
			$note   = sprintf( __( 'Followed us on %s', 'thought-bulb-loyalty-rewards' ), $action['name'] );
			$result = $this->award( $id, (int) $action['points'], $external, $note );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			return array(
				'status' => null === $result ? 'done' : 'earned',
				'points' => null === $result ? 0 : (int) $action['points'],
			);
		}

		$prefix = self::share_prefix( $action, $id );
		$used   = count( $this->rewards->store()->ledger_external_ids( $id, self::SOURCE, $prefix, 101 ) );
		$limit  = (int) $action['limit'];
		if ( $used >= $limit ) {
			return array(
				'status' => 'limit',
				'points' => 0,
				'used'   => $used,
				'limit'  => $limit,
			);
		}
		if ( ! $this->throttle( $user_id ) ) {
			return self::too_many();
		}
		/* translators: %s: social network name, e.g. Facebook */
		$note = sprintf( __( 'Shared our store on %s', 'thought-bulb-loyalty-rewards' ), $action['name'] );
		// Take the next free slot; a concurrent request that took it makes us try the one after.
		for ( $slot = $used + 1; $slot <= $limit; $slot++ ) {
			$result = $this->award( $id, (int) $action['points'], $prefix . $slot, $note );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( null !== $result ) {
				return array(
					'status' => 'earned',
					'points' => (int) $action['points'],
					'used'   => $slot,
					'limit'  => $limit,
				);
			}
		}
		return array(
			'status' => 'limit',
			'points' => 0,
			'used'   => $limit,
			'limit'  => $limit,
		);
	}

	/**
	 * Rate limit error.
	 *
	 * @return WP_Error
	 */
	private static function too_many() {
		return new WP_Error( 'tblr_rate_limited', __( 'Too many requests. Please wait a few minutes and try again.', 'thought-bulb-loyalty-rewards' ), array( 'status' => 429 ) );
	}

	/**
	 * Write the points.
	 *
	 * @param int    $account_id Account.
	 * @param int    $points     Points.
	 * @param string $external   Ledger id.
	 * @param string $note       Note.
	 * @return array|WP_Error|null Null when the ledger id already exists.
	 */
	private function award( $account_id, $points, $external, $note ) {
		return $this->rewards->award_points(
			$account_id,
			$points,
			self::REASON,
			array(
				'source'      => self::SOURCE,
				'external_id' => $external,
				'note'        => $note,
			)
		);
	}

	/**
	 * Customer-facing label of a social ledger entry, from its ledger id (so it
	 * is shown in the customer's language).
	 *
	 * @param object $entry Ledger row.
	 * @return string
	 */
	public static function ledger_label( $entry ) {
		$parts = explode( ':', (string) $entry->external_id );
		if ( count( $parts ) >= 3 && 'social' === $parts[0] ) {
			if ( 'follow' === $parts[1] && isset( self::follow_networks()[ $parts[2] ] ) ) {
				/* translators: %s: social network name, e.g. Instagram */
				return sprintf( __( 'Followed us on %s', 'thought-bulb-loyalty-rewards' ), self::follow_networks()[ $parts[2] ] );
			}
			if ( 'share' === $parts[1] && isset( self::share_networks()[ $parts[2] ] ) ) {
				/* translators: %s: social network name, e.g. Facebook */
				return sprintf( __( 'Shared our store on %s', 'thought-bulb-loyalty-rewards' ), self::share_networks()[ $parts[2] ] );
			}
		}
		return __( 'Social media bonus', 'thought-bulb-loyalty-rewards' );
	}
}
