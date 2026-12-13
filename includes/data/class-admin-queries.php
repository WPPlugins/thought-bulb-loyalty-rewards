<?php
/**
 * Read-only queries for the admin screens: account and gift card listings,
 * paginated ledgers and program activity for the dashboard.
 *
 * Every query that takes input uses $wpdb->prepare(). Listing filters use
 * indexed columns where possible (email, status, gift_card_id, account_kind,
 * created_at); free-text search is a bounded LIKE scan on the admin side only.
 *
 * @package TBLR
 */

namespace TBLR\Data;

use TBLR\Install;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables. Every query goes through prepare(), table and column names as %i.

/**
 * Admin queries.
 */
class Admin_Queries {

	const ACTIVITY_CACHE = 'tblr_admin_activity_v2'; // v2: adds series and revenue.

	/**
	 * Dashboard periods (days) offered in the admin.
	 */
	const RANGES = array( 7, 30, 90, 365 );

	/**
	 * Accounts table.
	 *
	 * @var string
	 */
	private $accounts;

	/**
	 * Ledger table.
	 *
	 * @var string
	 */
	private $ledger;

	/**
	 * Gift cards table.
	 *
	 * @var string
	 */
	private $gift_cards;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$t                = Install::tables();
		$this->accounts   = $t['accounts'];
		$this->ledger     = $t['ledger'];
		$this->gift_cards = $t['gift_cards'];
	}

	/**
	 * Escape a search term for LIKE '%term%'.
	 *
	 * @param string $term Term.
	 * @return string
	 */
	private function like( $term ) {
		global $wpdb;
		return '%' . $wpdb->esc_like( $term ) . '%';
	}

	// Accounts.

	/**
	 * Search accounts.
	 *
	 * @param array $args search, orderby (points|credit|activity|email|lifetime), order (asc|desc), page, per_page.
	 * @return array{items:object[],total:int}
	 */
	public function accounts( array $args ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'orderby'  => 'activity',
				'order'    => 'desc',
				'page'     => 1,
				'per_page' => 20,
			)
		);

		$columns = array(
			'points'   => 'points_balance',
			'credit'   => 'credit_balance',
			'lifetime' => 'points_lifetime',
			'activity' => 'updated_at',
			'email'    => 'email',
		);
		$orderby = isset( $columns[ $args['orderby'] ] ) ? $columns[ $args['orderby'] ] : 'updated_at';
		$order   = 'asc' === strtolower( (string) $args['order'] ) ? 'ASC' : 'DESC';
		$limit   = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset  = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;

		// One fixed query: each filter is switched on or off by a placeholder.
		$search = trim( (string) $args['search'] );
		$exact  = '' !== $search && is_email( $search );
		$fuzzy  = '' !== $search && ! $exact;
		$like   = $fuzzy ? $this->like( $search ) : '';
		$id     = $fuzzy && ctype_digit( $search ) ? (int) $search : -1;
		$total  = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %d = 0 OR email = %s ) AND ( %d = 0 OR email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT(first_name, ' ', last_name) LIKE %s OR tier LIKE %s OR id = %d OR user_id = %d )",
				$this->accounts,
				$exact ? 1 : 0,
				$exact ? strtolower( $search ) : '',
				$fuzzy ? 1 : 0,
				$like,
				$like,
				$like,
				$like,
				$like,
				$id,
				$id
			)
		);
		if ( 'ASC' === $order ) {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %d = 0 OR email = %s ) AND ( %d = 0 OR email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT(first_name, ' ', last_name) LIKE %s OR tier LIKE %s OR id = %d OR user_id = %d ) ORDER BY %i ASC, id ASC LIMIT %d OFFSET %d",
					$this->accounts,
					$exact ? 1 : 0,
					$exact ? strtolower( $search ) : '',
					$fuzzy ? 1 : 0,
					$like,
					$like,
					$like,
					$like,
					$like,
					$id,
					$id,
					$orderby,
					$limit,
					$offset
				)
			);
		} else {
			$items = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE ( %d = 0 OR email = %s ) AND ( %d = 0 OR email LIKE %s OR first_name LIKE %s OR last_name LIKE %s OR CONCAT(first_name, ' ', last_name) LIKE %s OR tier LIKE %s OR id = %d OR user_id = %d ) ORDER BY %i DESC, id DESC LIMIT %d OFFSET %d",
					$this->accounts,
					$exact ? 1 : 0,
					$exact ? strtolower( $search ) : '',
					$fuzzy ? 1 : 0,
					$like,
					$like,
					$like,
					$like,
					$like,
					$id,
					$id,
					$orderby,
					$limit,
					$offset
				)
			);
		}

		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Last ledger entry date for a set of accounts (one indexed lookup per page).
	 *
	 * @param int[] $ids Account ids.
	 * @return array<int,string> id => created_at (UTC).
	 */
	public function last_activity( array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$out = array();
		// One indexed lookup per account (a page holds at most 100).
		foreach ( array_slice( $ids, 0, 100 ) as $id ) {
			$last = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(created_at) FROM %i WHERE account_id = %d', $this->ledger, $id ) );
			if ( $last ) {
				$out[ $id ] = (string) $last;
			}
		}
		return $out;
	}

	/**
	 * Ledger page for an account (points and credit).
	 *
	 * @param int    $account_id Account.
	 * @param int    $page       Page (1-based).
	 * @param int    $per_page   Rows per page.
	 * @param string $kind    Optional kind filter (points|credit).
	 * @return array{items:object[],total:int}
	 */
	public function account_ledger( $account_id, $page = 1, $per_page = 20, $kind = '' ) {
		global $wpdb;
		$limit  = max( 1, min( 100, (int) $per_page ) );
		$offset = ( max( 1, (int) $page ) - 1 ) * $limit;
		if ( in_array( $kind, array( 'points', 'credit' ), true ) ) {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE account_id = %d AND kind = %s', $this->ledger, $account_id, $kind ) );
			$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE account_id = %d AND kind = %s ORDER BY id DESC LIMIT %d OFFSET %d', $this->ledger, $account_id, $kind, $limit, $offset ) );
		} else {
			$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE account_id = %d', $this->ledger, $account_id ) );
			$items = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE account_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $this->ledger, $account_id, $limit, $offset ) );
		}
		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	// Gift cards.

	/**
	 * Search gift cards.
	 *
	 * @param array $args search (code, last characters of a legacy code, or email), status, page, per_page.
	 * @return array{items:object[],total:int}
	 */
	public function gift_cards( array $args ) {
		global $wpdb;
		$args   = wp_parse_args(
			$args,
			array(
				'search'   => '',
				'status'   => '',
				'page'     => 1,
				'per_page' => 20,
			)
		);
		$limit  = max( 1, min( 100, (int) $args['per_page'] ) );
		$offset = ( max( 1, (int) $args['page'] ) - 1 ) * $limit;

		$status = in_array( $args['status'], array( 'active', 'disabled', 'expired', 'redeemed' ), true ) ? $args['status'] : '';
		$search = trim( (string) $args['search'] );
		$exact  = '' !== $search && is_email( $search );
		$fuzzy  = '' !== $search && ! $exact;
		$code   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $search ) );
		$email  = $exact ? strtolower( $search ) : '';
		$total  = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR recipient_email = %s OR purchaser_email = %s ) AND ( %d = 0 OR code LIKE %s OR legacy_ref LIKE %s OR recipient_email LIKE %s OR purchaser_email LIKE %s )",
				$this->gift_cards,
				$status,
				$status,
				$exact ? 1 : 0,
				$email,
				$email,
				$fuzzy ? 1 : 0,
				'' !== $code ? $this->like( $code ) : $this->like( $search ),
				'%' . $wpdb->esc_like( '' !== $code ? $code : $search ),
				$this->like( strtolower( $search ) ),
				$this->like( strtolower( $search ) )
			)
		);
		$items  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE ( %s = '' OR status = %s ) AND ( %d = 0 OR recipient_email = %s OR purchaser_email = %s ) AND ( %d = 0 OR code LIKE %s OR legacy_ref LIKE %s OR recipient_email LIKE %s OR purchaser_email LIKE %s ) ORDER BY id DESC LIMIT %d OFFSET %d",
				$this->gift_cards,
				$status,
				$status,
				$exact ? 1 : 0,
				$email,
				$email,
				$fuzzy ? 1 : 0,
				'' !== $code ? $this->like( $code ) : $this->like( $search ),
				'%' . $wpdb->esc_like( '' !== $code ? $code : $search ),
				$this->like( strtolower( $search ) ),
				$this->like( strtolower( $search ) ),
				$limit,
				$offset
			)
		);

		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Gift card by id.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public function gift_card( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->gift_cards, $id ) );
	}

	/**
	 * Gift card counts by status (for the filter tabs).
	 *
	 * @return array<string,int>
	 */
	public function gift_card_status_counts() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i GROUP BY status', $this->gift_cards ) );
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row->status ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * Ledger page for a gift card.
	 *
	 * @param int $gift_card_id Gift card.
	 * @param int $page         Page.
	 * @param int $per_page     Rows per page.
	 * @return array{items:object[],total:int}
	 */
	public function gift_card_ledger( $gift_card_id, $page = 1, $per_page = 20 ) {
		global $wpdb;
		$limit  = max( 1, min( 100, (int) $per_page ) );
		$offset = ( max( 1, (int) $page ) - 1 ) * $limit;
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE gift_card_id = %d', $this->ledger, $gift_card_id ) );
		$items  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gift_card_id = %d ORDER BY id DESC LIMIT %d OFFSET %d', $this->ledger, $gift_card_id, $limit, $offset ) );
		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	// Dashboard.

	/**
	 * Program activity over the last N days. Range scans on the created_at index.
	 *
	 * Redeemed totals are net of refunds: what a cancelled or refunded order
	 * gives back is recorded with reason "restore" (points, credit and gift
	 * cards alike; "refund" is earned points taken back).
	 *
	 * @param int $days Days.
	 * @return array
	 */
	public function activity( $days = 30 ) {
		$days   = max( 1, min( 365, (int) $days ) );
		$cached = get_transient( self::ACTIVITY_CACHE . '_' . $days );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT kind, reason, SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS plus, SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) AS minus
				FROM %i WHERE created_at >= %s GROUP BY kind, reason',
				$this->ledger,
				$since
			)
		);

		$not_earned = array( 'import', 'adjust', 'refund', 'restore', 'issue', 'redeem' );
		$out        = array(
			'days'               => $days,
			'points_earned'      => 0,
			'points_redeemed'    => 0,
			'credit_redeemed'    => 0.0,
			'gift_card_redeemed' => 0.0,
			'gift_cards_issued'  => 0.0,
			'orders_redeemed'    => 0,
			'by_reason'          => array(),
			'top_customers'      => array(),
		);
		foreach ( (array) $rows as $row ) {
			$plus  = (float) $row->plus;
			$minus = (float) $row->minus;
			$kind  = (string) $row->kind;
			$why   = (string) $row->reason;
			if ( 'points' === $kind ) {
				if ( ! in_array( $why, $not_earned, true ) ) {
					$out['points_earned']    += (int) round( $plus );
					$out['by_reason'][ $why ] = ( isset( $out['by_reason'][ $why ] ) ? $out['by_reason'][ $why ] : 0 ) + (int) round( $plus );
				} elseif ( 'redeem' === $why ) {
					$out['points_redeemed'] += (int) round( -$minus );
				} elseif ( 'restore' === $why ) {
					$out['points_redeemed'] -= (int) round( $plus );
				}
			} elseif ( 'credit' === $kind ) {
				if ( 'redeem' === $why ) {
					$out['credit_redeemed'] += -$minus;
				} elseif ( 'restore' === $why ) {
					$out['credit_redeemed'] -= $plus;
				}
			} elseif ( 'gift_card' === $kind ) {
				if ( 'redeem' === $why ) {
					$out['gift_card_redeemed'] += -$minus;
				} elseif ( 'restore' === $why ) {
					$out['gift_card_redeemed'] -= $plus;
				} elseif ( 'issue' === $why ) {
					$out['gift_cards_issued'] += $plus;
				}
			}
		}
		$out['points_redeemed']    = max( 0, $out['points_redeemed'] );
		$out['credit_redeemed']    = round( max( 0, $out['credit_redeemed'] ), 2 );
		$out['gift_card_redeemed'] = round( max( 0, $out['gift_card_redeemed'] ), 2 );
		$out['gift_cards_issued']  = round( $out['gift_cards_issued'], 2 );

		$out['orders_redeemed'] = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT order_id) FROM %i WHERE created_at >= %s AND reason = 'redeem' AND order_id > 0",
				$this->ledger,
				$since
			)
		);

		// Same reasons as $not_earned above.
		$top = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT l.account_id, SUM(l.amount) AS earned, a.email, a.first_name, a.last_name, a.points_balance
				FROM %i l INNER JOIN %i a ON a.id = l.account_id
				WHERE l.created_at >= %s AND l.kind = 'points' AND l.amount > 0 AND l.reason NOT IN ('import','adjust','refund','restore','issue','redeem')
				GROUP BY l.account_id, a.email, a.first_name, a.last_name, a.points_balance ORDER BY earned DESC LIMIT 5",
				$this->ledger,
				$this->accounts,
				$since
			)
		);
		foreach ( (array) $top as $row ) {
			$out['top_customers'][] = array(
				'id'     => (int) $row->account_id,
				'email'  => (string) $row->email,
				'name'   => trim( $row->first_name . ' ' . $row->last_name ),
				'earned' => (int) round( (float) $row->earned ),
				'points' => (int) $row->points_balance,
			);
		}

		$out['series']  = $this->daily_series( $since, $days, $not_earned );
		$out['revenue'] = $this->reward_revenue( $since );

		set_transient( self::ACTIVITY_CACHE . '_' . $days, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Drop cached dashboard activity (called when balances change).
	 */
	public static function flush_activity() {
		foreach ( self::RANGES as $days ) {
			delete_transient( self::ACTIVITY_CACHE . '_' . $days );
		}
	}

	/**
	 * Points earned and redeemed, and money value used (store credit + gift
	 * cards), per day in the site's time zone. Days with nothing are included.
	 *
	 * @param string   $since      UTC start.
	 * @param int      $days       Days.
	 * @param string[] $not_earned Reasons that are not earning.
	 * @return array[] { date: Y-m-d, earned, redeemed, used }
	 */
	private function daily_series( $since, $days, array $not_earned ) {
		global $wpdb;
		$offset = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(DATE_ADD(created_at, INTERVAL %d SECOND)) AS d, kind, reason,
					SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) AS plus, SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) AS minus
				FROM %i WHERE created_at >= %s GROUP BY d, kind, reason',
				$offset,
				$this->ledger,
				$since
			)
		);
		$series = array();
		$start  = time() + $offset - ( $days - 1 ) * DAY_IN_SECONDS;
		for ( $i = 0; $i < $days; $i++ ) {
			$date            = gmdate( 'Y-m-d', $start + $i * DAY_IN_SECONDS );
			$series[ $date ] = array(
				'date'     => $date,
				'earned'   => 0,
				'redeemed' => 0,
				'used'     => 0.0,
			);
		}
		foreach ( (array) $rows as $row ) {
			if ( ! isset( $series[ $row->d ] ) ) {
				continue;
			}
			$plus  = (float) $row->plus;
			$minus = (float) $row->minus;
			$day   = &$series[ $row->d ];
			// Net of refunds, like activity(): what a cancelled or refunded
			// order gave back is recorded as "restore".
			if ( 'points' === $row->kind ) {
				if ( ! in_array( $row->reason, $not_earned, true ) ) {
					$day['earned'] += (int) round( $plus );
				} elseif ( 'redeem' === $row->reason ) {
					$day['redeemed'] += (int) round( -$minus );
				} elseif ( 'restore' === $row->reason ) {
					$day['redeemed'] -= (int) round( $plus );
				}
			} elseif ( 'redeem' === $row->reason ) {
				$day['used'] += -$minus;
			} elseif ( 'restore' === $row->reason ) {
				$day['used'] -= $plus;
			}
			unset( $day );
		}
		foreach ( $series as &$day ) {
			$day['redeemed'] = max( 0, $day['redeemed'] );
			$day['used']     = round( max( 0.0, $day['used'] ), 2 );
		}
		unset( $day );
		return array_values( $series );
	}

	/**
	 * Value of orders linked to the program in the period: orders that earned
	 * rewards, and orders paid partly with points, store credit or gift cards.
	 * Cancelled, refunded, failed, unpaid and trashed orders are left out;
	 * partial refunds are not taken off the totals.
	 *
	 * @param string $since UTC start.
	 * @return array{orders:int,total:float,redeem_orders:int,redeem_total:float}
	 */
	private function reward_revenue( $since ) {
		global $wpdb;
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$orders = \Automattic\WooCommerce\Utilities\OrderUtil::get_table_for_orders();
			$a      = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS n, COALESCE(SUM(o.total_amount),0) AS total FROM %i o WHERE o.id IN ( SELECT DISTINCT order_id FROM %i WHERE created_at >= %s AND order_id > 0 AND reason NOT IN ('import','adjust','history','expire','issue','refund','restore') ) AND o.status NOT IN ('wc-cancelled','wc-refunded','wc-failed','wc-pending','trash','auto-draft')",
					$orders,
					$this->ledger,
					$since
				)
			);
			$r      = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS n, COALESCE(SUM(o.total_amount),0) AS total FROM %i o WHERE o.id IN ( SELECT DISTINCT order_id FROM %i WHERE created_at >= %s AND order_id > 0 AND reason = 'redeem' ) AND o.status NOT IN ('wc-cancelled','wc-refunded','wc-failed','wc-pending','trash','auto-draft')",
					$orders,
					$this->ledger,
					$since
				)
			);
		} else {
			$a = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS n, COALESCE(SUM(m.meta_value),0) AS total FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = '_order_total' AND p.post_status NOT IN ('wc-cancelled','wc-refunded','wc-failed','wc-pending','trash','auto-draft') AND m.post_id IN ( SELECT DISTINCT order_id FROM %i WHERE created_at >= %s AND order_id > 0 AND reason NOT IN ('import','adjust','history','expire','issue','refund','restore') )",
					$wpdb->postmeta,
					$wpdb->posts,
					$this->ledger,
					$since
				)
			);
			$r = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT COUNT(*) AS n, COALESCE(SUM(m.meta_value),0) AS total FROM %i m INNER JOIN %i p ON p.ID = m.post_id WHERE m.meta_key = '_order_total' AND p.post_status NOT IN ('wc-cancelled','wc-refunded','wc-failed','wc-pending','trash','auto-draft') AND m.post_id IN ( SELECT DISTINCT order_id FROM %i WHERE created_at >= %s AND order_id > 0 AND reason = 'redeem' )",
					$wpdb->postmeta,
					$wpdb->posts,
					$this->ledger,
					$since
				)
			);
		}
		return array(
			'orders'        => $a ? (int) $a->n : 0,
			'total'         => $a ? round( (float) $a->total, 2 ) : 0.0,
			'redeem_orders' => $r ? (int) $r->n : 0,
			'redeem_total'  => $r ? round( (float) $r->total, 2 ) : 0.0,
		);
	}

	/**
	 * Latest history across every customer, newest first.
	 *
	 * @param int $page     Page (1-based).
	 * @param int $per_page Rows per page.
	 * @return array{items:object[],total:int}
	 */
	public function recent_ledger( $page = 1, $per_page = 10 ) {
		global $wpdb;
		$limit  = max( 1, min( 50, (int) $per_page ) );
		$offset = ( max( 1, (int) $page ) - 1 ) * $limit;
		$total  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE account_id > 0', $this->ledger ) );
		$items  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT l.*, a.email, a.first_name, a.last_name FROM %i l
				INNER JOIN %i a ON a.id = l.account_id
				ORDER BY l.id DESC LIMIT %d OFFSET %d',
				$this->ledger,
				$this->accounts,
				$limit,
				$offset
			)
		);
		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}
}
// phpcs:enable
