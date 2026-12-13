<?php
/**
 * Data store for accounts, ledger and gift cards (custom tables).
 *
 * All SQL lives here. Every query that takes input uses $wpdb->prepare().
 *
 * @package TBLR
 */

namespace TBLR\Data;

use TBLR\Install;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom tables. Every query goes through prepare(), table and column names as %i.

/**
 * Repository.
 */
class Store {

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

	// Transactions.

	/**
	 * Begin a DB transaction (InnoDB).
	 */
	public function begin() {
		global $wpdb;
		$wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Commit.
	 */
	public function commit() {
		global $wpdb;
		$wpdb->query( 'COMMIT' );
	}

	/**
	 * Roll back.
	 */
	public function rollback() {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	// Accounts.

	/**
	 * Account by id.
	 *
	 * @param int  $id         Id.
	 * @param bool $for_update Lock the row inside a transaction.
	 * @return object|null
	 */
	public function get_account( $id, $for_update = false ) {
		global $wpdb;
		if ( $for_update ) {
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->accounts, $id ) );
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->accounts, $id ) );
	}

	/**
	 * Account by email.
	 *
	 * @param string $email Email.
	 * @return object|null
	 */
	public function get_account_by_email( $email ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', $this->accounts, strtolower( (string) $email ) ) );
	}

	/**
	 * Account by user id.
	 *
	 * @param int $user_id User.
	 * @return object|null
	 */
	public function get_account_by_user( $user_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id ASC LIMIT 1', $this->accounts, $user_id ) );
	}

	/**
	 * Create an account.
	 *
	 * @param array $data Columns.
	 * @return int Id (0 on failure).
	 */
	public function create_account( array $data ) {
		global $wpdb;
		$now           = current_time( 'mysql', true );
		$data          = wp_parse_args(
			$data,
			array(
				'user_id'    => 0,
				'email'      => '',
				'source'     => 'native',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$data['email'] = strtolower( (string) $data['email'] );
		$ok            = $wpdb->insert( $this->accounts, $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update account columns.
	 *
	 * @param int   $id   Id.
	 * @param array $data Columns.
	 * @return bool
	 */
	public function update_account( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		return false !== $wpdb->update( $this->accounts, $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Atomically add to a balance column and return the new value.
	 *
	 * @param int    $id     Account id.
	 * @param string $column points_balance|credit_balance|points_lifetime.
	 * @param float  $delta  Amount.
	 * @return float|null New balance.
	 */
	public function increment_account( $id, $column, $delta ) {
		global $wpdb;
		if ( ! in_array( $column, array( 'points_balance', 'credit_balance', 'points_lifetime' ), true ) ) {
			return null;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET %i = %i + %f, updated_at = %s WHERE id = %d', $this->accounts, $column, $column, $delta, current_time( 'mysql', true ), $id ) );
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT %i FROM %i WHERE id = %d', $column, $this->accounts, $id ) );
		return null === $value ? null : (float) $value;
	}

	/**
	 * Attach accounts created for an email (e.g. by an import) to a user.
	 *
	 * @param int    $user_id User.
	 * @param string $email   Email.
	 * @return int Rows claimed.
	 */
	public function claim_accounts( $user_id, $email ) {
		global $wpdb;
		return (int) $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET user_id = %d, updated_at = %s WHERE user_id = 0 AND email = %s',
				$this->accounts,
				$user_id,
				current_time( 'mysql', true ),
				strtolower( (string) $email )
			)
		);
	}

	/**
	 * Copy first and last names from the linked WordPress user into accounts
	 * that have none (accounts made by imports often start without them).
	 * Uses the profile name, else the billing name. Portable SQL (MySQL and
	 * SQLite): correlated subqueries, no UPDATE … JOIN.
	 *
	 * @param int $account_id One account, or 0 for every account.
	 * @return int Rows changed.
	 */
	public function fill_names_from_users( $account_id = 0 ) {
		global $wpdb;
		$changed = 0;
		foreach ( array( 'first_name', 'last_name' ) as $column ) {
			$changed += (int) $wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET %i = SUBSTR( ( SELECT m.meta_value FROM %i m WHERE m.user_id = %i.user_id AND m.meta_key IN ( %s, %s ) AND m.meta_value <> '' ORDER BY m.meta_key = %s DESC LIMIT 1 ), 1, 100 )
					WHERE user_id > 0 AND %i = '' AND ( %d = 0 OR id = %d )
					AND EXISTS ( SELECT 1 FROM %i m2 WHERE m2.user_id = %i.user_id AND m2.meta_key IN ( %s, %s ) AND m2.meta_value <> '' )",
					$this->accounts,
					$column,
					$wpdb->usermeta,
					$this->accounts,
					$column,
					'billing_' . $column,
					$column,
					$column,
					(int) $account_id,
					(int) $account_id,
					$wpdb->usermeta,
					$this->accounts,
					$column,
					'billing_' . $column
				)
			);
		}
		return $changed;
	}

	/**
	 * Accounts after an id (keyset pagination for exports).
	 *
	 * @param int $after Last id seen.
	 * @param int $limit Limit.
	 * @return object[]
	 */
	public function export_accounts( $after, $limit = 500 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE id > %d ORDER BY id ASC LIMIT %d', $this->accounts, $after, $limit ) );
	}

	/**
	 * Delete an account and its ledger.
	 *
	 * @param int $id Id.
	 */
	public function delete_account( $id ) {
		global $wpdb;
		$wpdb->delete( $this->ledger, array( 'account_id' => (int) $id ) );
		$wpdb->delete( $this->accounts, array( 'id' => (int) $id ) );
	}

	// Ledger.

	/**
	 * Whether a ledger entry with this external id already exists.
	 *
	 * @param string $source      Source.
	 * @param string $external_id External id.
	 * @return bool
	 */
	public function ledger_exists( $source, $external_id ) {
		global $wpdb;
		if ( '' === (string) $external_id ) {
			return false;
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE source = %s AND external_id = %s LIMIT 1', $this->ledger, $source, $external_id ) );
	}

	/**
	 * Insert a ledger entry.
	 *
	 * @param array $data Columns.
	 * @return int Id (0 on failure, e.g. duplicate external id).
	 */
	public function insert_ledger( array $data ) {
		global $wpdb;
		$data = wp_parse_args(
			$data,
			array(
				'created_at' => current_time( 'mysql', true ),
				'created_by' => get_current_user_id(),
			)
		);
		if ( isset( $data['external_id'] ) && '' === (string) $data['external_id'] ) {
			$data['external_id'] = null;
		}
		$ok = $wpdb->insert( $this->ledger, $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Ledger entries for an account.
	 *
	 * @param int $account_id Account.
	 * @param int $limit      Limit.
	 * @return object[]
	 */
	public function ledger_for_account( $account_id, $limit = 500 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE account_id = %d ORDER BY id DESC LIMIT %d', $this->ledger, $account_id, $limit ) );
	}

	// Gift cards.

	/**
	 * Gift card by code.
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	public function get_gift_card_by_code( $code ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE code = %s', $this->gift_cards, strtoupper( (string) $code ) ) );
	}

	/**
	 * Gift card by its share-link token.
	 *
	 * @param string $token Token (32 hex characters).
	 * @return object|null
	 */
	public function get_gift_card_by_token( $token ) {
		global $wpdb;
		$token = strtolower( (string) $token );
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE share_token = %s', $this->gift_cards, $token ) );
	}

	/**
	 * Gift card by external id.
	 *
	 * @param string $source      Source.
	 * @param string $external_id External id.
	 * @return object|null
	 */
	public function get_gift_card_by_external( $source, $external_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source = %s AND external_id = %s', $this->gift_cards, $source, $external_id ) );
	}

	/**
	 * Create a gift card.
	 *
	 * @param array $data Columns.
	 * @return int Id (0 on failure).
	 */
	public function create_gift_card( array $data ) {
		global $wpdb;
		$now  = current_time( 'mysql', true );
		$data = wp_parse_args(
			$data,
			array(
				'status'     => 'active',
				'source'     => 'native',
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( isset( $data['external_id'] ) && '' === (string) $data['external_id'] ) {
			$data['external_id'] = null;
		}
		$data['code'] = strtoupper( (string) $data['code'] );
		$ok           = $wpdb->insert( $this->gift_cards, $data );
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Update gift card columns.
	 *
	 * @param int   $id   Id.
	 * @param array $data Columns.
	 * @return bool
	 */
	public function update_gift_card( $id, array $data ) {
		global $wpdb;
		$data['updated_at'] = current_time( 'mysql', true );
		return false !== $wpdb->update( $this->gift_cards, $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Gift cards sent to or bought by an email.
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	public function gift_cards_for_email( $email ) {
		global $wpdb;
		$email = strtolower( (string) $email );
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE recipient_email = %s OR purchaser_email = %s', $this->gift_cards, $email, $email ) );
	}

	/**
	 * Imported gift cards from a source that still need their new code emailed.
	 *
	 * @param string $source Source.
	 * @param int    $limit  Limit.
	 * @return object[]
	 */
	public function gift_cards_to_notify( $source, $limit = 50 ) {
		global $wpdb;
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE source = %s AND notified_at IS NULL AND recipient_email <> '' AND status = 'active' AND balance > 0 ORDER BY id ASC LIMIT %d",
				$this->gift_cards,
				$source,
				$limit
			)
		);
	}

	/**
	 * Gift card by id.
	 *
	 * @param int  $id         Id.
	 * @param bool $for_update Lock the row inside a transaction.
	 * @return object|null
	 */
	public function get_gift_card( $id, $for_update = false ) {
		global $wpdb;
		if ( $for_update ) {
			return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->gift_cards, $id ) );
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $this->gift_cards, $id ) );
	}

	/**
	 * Atomically add to a gift card balance and return the new value.
	 *
	 * @param int   $id    Gift card id.
	 * @param float $delta Amount.
	 * @return float|null New balance.
	 */
	public function increment_gift_card( $id, $delta ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET balance = balance + %f, updated_at = %s WHERE id = %d', $this->gift_cards, $delta, current_time( 'mysql', true ), $id ) );
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT balance FROM %i WHERE id = %d', $this->gift_cards, $id ) );
		return null === $value ? null : (float) $value;
	}

	/**
	 * Gift cards issued for an order (gift card products).
	 *
	 * @param int $order_id Order.
	 * @return object[]
	 */
	public function gift_cards_for_order( $order_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE order_id = %d ORDER BY id ASC', $this->gift_cards, $order_id ) );
	}

	/**
	 * Gift cards a customer received or bought, newest first.
	 *
	 * @param string $email Email.
	 * @param int    $limit Limit.
	 * @return object[]
	 */
	public function gift_cards_for_customer( $email, $limit = 50 ) {
		global $wpdb;
		$email = strtolower( (string) $email );
		if ( '' === $email ) {
			return array();
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE recipient_email = %s OR purchaser_email = %s ORDER BY id DESC LIMIT %d', $this->gift_cards, $email, $email, $limit ) );
	}

	// Frontend helpers.

	/**
	 * Account by referral code.
	 *
	 * @param string $code Code.
	 * @return object|null
	 */
	public function get_account_by_referral_code( $code ) {
		global $wpdb;
		$code = (string) $code;
		if ( '' === $code ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE referral_code = %s LIMIT 1', $this->accounts, $code ) );
	}

	/**
	 * Accounts whose birthday falls on a month/day, after an id (keyset pagination).
	 *
	 * @param int $month Month (1-12).
	 * @param int $days  Day(s) of month, consecutive (today, or 28 and 29 for
	 *                   leap-day birthdays in a common year).
	 * @param int $after Last id seen.
	 * @param int $limit Limit.
	 * @return object[]
	 */
	public function accounts_with_birthday( $month, $days, $after = 0, $limit = 200 ) {
		global $wpdb;
		$days = array_values( array_filter( array_map( 'absint', (array) $days ) ) );
		if ( ! $days ) {
			return array();
		}
		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE birthday IS NOT NULL AND status = 'active' AND MONTH(birthday) = %d AND DAYOFMONTH(birthday) BETWEEN %d AND %d AND id > %d ORDER BY id ASC LIMIT %d",
				$this->accounts,
				(int) $month,
				min( $days ),
				max( $days ),
				(int) $after,
				(int) $limit
			)
		);
	}

	/**
	 * Ledger entry by source + external id.
	 *
	 * @param string $source      Source.
	 * @param string $external_id External id.
	 * @return object|null
	 */
	public function get_ledger_by_external( $source, $external_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source = %s AND external_id = %s LIMIT 1', $this->ledger, $source, $external_id ) );
	}

	/**
	 * External ids of an account's ledger entries that start with a prefix
	 * (social actions: which networks were followed, shares in a period).
	 *
	 * @param int    $account_id Account.
	 * @param string $source     Source.
	 * @param string $prefix     External id prefix.
	 * @param int    $limit      Limit.
	 * @return string[]
	 */
	public function ledger_external_ids( $account_id, $source, $prefix, $limit = 500 ) {
		global $wpdb;
		return array_map(
			'strval',
			(array) $wpdb->get_col( $wpdb->prepare( 'SELECT external_id FROM %i WHERE account_id = %d AND source = %s AND external_id LIKE %s ORDER BY id DESC LIMIT %d', $this->ledger, $account_id, $source, $wpdb->esc_like( $prefix ) . '%', $limit ) )
		);
	}

	/**
	 * Has an account any ledger entry from a source (e.g. an earlier import)?
	 *
	 * @param int    $account_id Account.
	 * @param string $source     Source.
	 * @return bool
	 */
	public function account_has_source( $account_id, $source ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE account_id = %d AND source = %s LIMIT 1', $this->ledger, $account_id, $source ) );
	}

	/**
	 * Accounts holding store credit, for a reconcile run (accounts missing at
	 * the source go to zero).
	 *
	 * @param string $scope  imported: only accounts whose credit came from an import
	 *                       or an earlier reconcile (any app), or from $source;
	 *                       all: every account with store credit.
	 * @param string $source Source id of the running job.
	 * @return object[] id, user_id, email, credit_balance.
	 */
	public function accounts_with_credit( $scope, $source ) {
		global $wpdb;
		if ( 'all' === $scope ) {
			return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, email, credit_balance FROM %i WHERE credit_balance <> 0 ORDER BY id', $this->accounts ) );
		}
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT a.id, a.user_id, a.email, a.credit_balance FROM %i a WHERE a.credit_balance <> 0 AND EXISTS ( SELECT 1 FROM %i l WHERE l.account_id = a.id AND l.kind = 'credit' AND ( l.reason = 'import' OR l.source = %s OR l.external_id LIKE %s ) ) ORDER BY a.id",
				$this->accounts,
				$this->ledger,
				$source,
				$wpdb->esc_like( 'reconcile-' ) . '%'
			)
		);
	}

	/**
	 * Ledger entries for a gift card.
	 *
	 * @param int $gift_card_id Gift card.
	 * @param int $limit        Limit.
	 * @return object[]
	 */
	public function ledger_for_gift_card( $gift_card_id, $limit = 100 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE gift_card_id = %d ORDER BY id DESC LIMIT %d', $this->ledger, $gift_card_id, $limit ) );
	}

	/**
	 * Recent ledger entries for an account (points and credit).
	 *
	 * @param int $account_id Account.
	 * @param int $limit      Limit.
	 * @param int $offset     Offset.
	 * @return object[]
	 */
	public function recent_ledger( $account_id, $limit = 20, $offset = 0 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE account_id = %d AND kind IN ('points','credit') ORDER BY id DESC LIMIT %d OFFSET %d", $this->ledger, $account_id, $limit, $offset ) );
	}

	// Reporting.

	/**
	 * Program totals for the dashboard (outstanding liability).
	 *
	 * @return array
	 */
	public function totals() {
		global $wpdb;
		$acc = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS accounts, SUM(user_id = 0) AS pending, COALESCE(SUM(points_balance),0) AS points, COALESCE(SUM(credit_balance),0) AS credit FROM %i', $this->accounts ) );
		$gc  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS cards, COALESCE(SUM(balance),0) AS balance FROM %i WHERE status = 'active'", $this->gift_cards ) );
		return array(
			'accounts'          => (int) $acc->accounts,
			'pending_accounts'  => (int) $acc->pending,
			'points_out'        => (int) $acc->points,
			'credit_out'        => (float) $acc->credit,
			'gift_cards_active' => (int) $gc->cards,
			'gift_card_balance' => (float) $gc->balance,
		);
	}

	/**
	 * Count records created by an import source (for the "undo" summary).
	 *
	 * @param string $source Source id.
	 * @return array
	 */
	public function source_counts( $source ) {
		global $wpdb;
		return array(
			'accounts'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', $this->accounts, $source ) ),
			'ledger'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', $this->ledger, $source ) ),
			'gift_cards' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source = %s', $this->gift_cards, $source ) ),
		);
	}
}
// phpcs:enable
