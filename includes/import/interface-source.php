<?php
/**
 * Import source contract.
 *
 * A source turns external data (a CSV export, a remote API) into normalized
 * rows of ONE entity. The Manager does customer resolution, idempotency and
 * writing, so sources stay tiny. App presets (Smile.io, Rise.ai, LoyaltyLion,
 * Yotpo, Shopify gift cards / store credit…) only declare column aliases and
 * a transform(); add-ons register more through the `tblr_import_sources` filter.
 *
 * Entities and their normalized row keys (see Manager::target_fields()):
 *   balances      email, customer_ref, first_name, last_name, points, points_lifetime,
 *                 credit, tier, referral_code, referred_by, birthday, status
 *   transactions  email, customer_ref, kind, amount, tx_date, tx_ref, note, expires_at
 *   gift_cards    gc_code, gc_last, gc_ref, gc_initial, gc_balance, gc_currency, gc_expires,
 *                 gc_status, gc_recipient, gc_purchaser, gc_note, gc_created
 *
 * @package TBLR
 */

namespace TBLR\Import;

defined( 'ABSPATH' ) || exit;

interface Source_Interface {

	/**
	 * Unique id, e.g. "csv", "smile".
	 *
	 * @return string
	 */
	public function id();

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label();

	/**
	 * Short description / export instructions (may contain basic HTML).
	 *
	 * @return string
	 */
	public function description();

	/**
	 * Either "csv" (file upload) or "api" (credentials form).
	 *
	 * @return string
	 */
	public function type();

	/**
	 * Platform customer ids belong to: "shopify", "woocommerce", "generic" or "config".
	 *
	 * @return string
	 */
	public function platform();

	/**
	 * Entity produced: balances|transactions|gift_cards, or "config" when the merchant chooses.
	 *
	 * @return string
	 */
	public function entity();

	/**
	 * Extra settings fields: [ key => [ label, type(text|password|url|select|checkbox|number), help, options, default, required ] ].
	 *
	 * @return array
	 */
	public function fields();

	/**
	 * For CSV sources: map of normalized key => list of header aliases (case-insensitive).
	 *
	 * @return array<string,string[]>
	 */
	public function column_aliases();

	/**
	 * For API sources: fetch the next page of normalized rows.
	 *
	 * @param array      $config Job config (fields values).
	 * @param mixed|null $cursor Cursor from previous call, null on first.
	 * @return array{rows:array[],next:mixed|null}|\WP_Error
	 */
	public function fetch( array $config, $cursor );

	/**
	 * Optionally post-process a CSV row after column mapping.
	 *
	 * @param array $row    Normalized row.
	 * @param array $config Job config.
	 * @return array|null Null to skip.
	 */
	public function transform( array $row, array $config );
}
