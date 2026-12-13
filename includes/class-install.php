<?php
/**
 * Installation, schema and upgrades.
 *
 * @package TBLR
 */

namespace TBLR;

defined( 'ABSPATH' ) || exit;

/**
 * Install routines.
 */
class Install {

	/**
	 * Activation callback.
	 */
	public static function activate() {
		self::create_tables();
		// Reactivating over older data: names for accounts that have none
		// (only fills empty names, so it is safe to repeat).
		( new \TBLR\Data\Store() )->fill_names_from_users();
		update_option( 'tblr_db_version', TBLR_DB_VERSION );
		self::queue_rewrite_flush();
		delete_transient( 'tblr_birthday_check' );
		Lifecycle::activated();
	}

	/**
	 * Deactivation callback.
	 */
	public static function deactivate() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'tblr' );
		}
		Lifecycle::deactivated();
	}

	/**
	 * Run schema upgrades when the stored version is behind.
	 */
	public static function maybe_upgrade() {
		$from = (string) get_option( 'tblr_db_version', '0' );
		if ( version_compare( $from, TBLR_DB_VERSION, '<' ) ) {
			self::create_tables();
			if ( '0' !== $from && version_compare( $from, '1.3.2', '<' ) ) {
				// Accounts made by imports had no names: copy them from the linked users.
				( new \TBLR\Data\Store() )->fill_names_from_users();
			}
			update_option( 'tblr_db_version', TBLR_DB_VERSION );
			self::queue_rewrite_flush();
		}
	}

	/**
	 * Ask for rewrite rules to be flushed once our endpoints are registered
	 * (on the next init, after the My Account endpoint exists). Flushing here
	 * would run before the endpoint is added and drop it.
	 */
	public static function queue_rewrite_flush() {
		update_option( 'tblr_flush_rewrite_rules', 'yes', false );
	}

	/**
	 * Flush rewrite rules if an activation or upgrade asked for it. Runs on init
	 * after endpoints are registered.
	 */
	public static function maybe_flush_rewrite_rules() {
		if ( 'yes' === get_option( 'tblr_flush_rewrite_rules' ) ) {
			delete_option( 'tblr_flush_rewrite_rules' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Table names.
	 *
	 * @return array{accounts:string,ledger:string,gift_cards:string}
	 */
	public static function tables() {
		global $wpdb;
		return array(
			'accounts'   => $wpdb->prefix . 'tblr_accounts',
			'ledger'     => $wpdb->prefix . 'tblr_ledger',
			'gift_cards' => $wpdb->prefix . 'tblr_gift_cards',
		);
	}

	/**
	 * Create / update tables via dbDelta.
	 *
	 * Design notes:
	 * - Balances live on the account row for O(1) reads at checkout; the ledger is
	 *   the append-only source of truth and records balance_after on every entry,
	 *   so any balance can be audited or rebuilt.
	 * - Accounts are keyed by email so imported customers who don't have a
	 *   WordPress account yet keep their balance and claim it on registration.
	 * - (source, external_id) unique keys make every import idempotent: re-running
	 *   the same Smile/Rise/Shopify file never double-credits anyone.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$t       = self::tables();

		$sql = "CREATE TABLE {$t['accounts']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  email varchar(190) NOT NULL DEFAULT '',
  first_name varchar(100) NOT NULL DEFAULT '',
  last_name varchar(100) NOT NULL DEFAULT '',
  points_balance bigint(20) NOT NULL DEFAULT 0,
  points_lifetime bigint(20) NOT NULL DEFAULT 0,
  credit_balance decimal(19,4) NOT NULL DEFAULT 0,
  tier varchar(80) NOT NULL DEFAULT '',
  referral_code varchar(64) NOT NULL DEFAULT '',
  referred_by_email varchar(190) NOT NULL DEFAULT '',
  birthday date NULL DEFAULT NULL,
  status varchar(20) NOT NULL DEFAULT 'active',
  tier_expires_at datetime NULL DEFAULT NULL,
  expiry_notified_at datetime NULL DEFAULT NULL,
  source varchar(40) NOT NULL DEFAULT 'native',
  external_id varchar(191) NOT NULL DEFAULT '',
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY email (email),
  KEY user_id (user_id),
  KEY referral_code (referral_code),
  KEY source_external (source,external_id)
) $collate;
CREATE TABLE {$t['ledger']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  account_id bigint(20) unsigned NOT NULL DEFAULT 0,
  gift_card_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(20) NOT NULL DEFAULT 'points',
  amount decimal(19,4) NOT NULL DEFAULT 0,
  balance_after decimal(19,4) NOT NULL DEFAULT 0,
  reason varchar(40) NOT NULL DEFAULT 'adjust',
  note varchar(255) NOT NULL DEFAULT '',
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  source varchar(40) NOT NULL DEFAULT 'native',
  external_id varchar(191) NULL DEFAULT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  expires_at datetime NULL DEFAULT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY source_external (source,external_id),
  KEY account_kind (account_id,kind),
  KEY gift_card_id (gift_card_id),
  KEY order_id (order_id),
  KEY created_at (created_at)
) $collate;
CREATE TABLE {$t['gift_cards']} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  code varchar(64) NOT NULL,
  legacy_ref varchar(191) NOT NULL DEFAULT '',
  initial_value decimal(19,4) NOT NULL DEFAULT 0,
  balance decimal(19,4) NOT NULL DEFAULT 0,
  currency char(3) NOT NULL DEFAULT '',
  status varchar(20) NOT NULL DEFAULT 'active',
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recipient_email varchar(190) NOT NULL DEFAULT '',
  purchaser_email varchar(190) NOT NULL DEFAULT '',
  recipient_name varchar(100) NOT NULL DEFAULT '',
  sender_name varchar(100) NOT NULL DEFAULT '',
  message text NULL,
  order_id bigint(20) unsigned NOT NULL DEFAULT 0,
  order_item_id bigint(20) unsigned NOT NULL DEFAULT 0,
  deliver_at datetime NULL DEFAULT NULL,
  notified_at datetime NULL DEFAULT NULL,
  delivery varchar(10) NOT NULL DEFAULT 'email',
  design varchar(40) NOT NULL DEFAULT '',
  share_token varchar(64) NOT NULL DEFAULT '',
  expires_at datetime NULL DEFAULT NULL,
  source varchar(40) NOT NULL DEFAULT 'native',
  external_id varchar(191) NULL DEFAULT NULL,
  created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
  PRIMARY KEY  (id),
  UNIQUE KEY code (code),
  UNIQUE KEY source_external (source,external_id),
  KEY recipient_email (recipient_email),
  KEY user_id (user_id),
  KEY order_id (order_id),
  KEY status (status),
  KEY share_token (share_token)
) $collate;";

		dbDelta( $sql );
	}
}
