<?php
/**
 * Rewards domain service: accounts, balances (via the ledger) and gift cards.
 *
 * Every balance change goes through adjust(), which writes a ledger entry with
 * balance_after inside a transaction. Imports, checkout redemption and admin
 * adjustments all share this path, so the ledger always explains the balance.
 *
 * @package TBLR
 */

namespace TBLR;

use TBLR\Data\Store;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Rewards service.
 */
class Rewards_Service {

	const KINDS = array( 'points', 'credit' );

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param Store    $store    Store.
	 * @param Settings $settings Settings.
	 */
	public function __construct( Store $store, Settings $settings ) {
		$this->store    = $store;
		$this->settings = $settings;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		// Imported customers without a WP account claim their balance when they register or log in.
		add_action( 'user_register', array( $this, 'claim_for_user' ) );
		add_action(
			'wp_login',
			function ( $login, $user ) {
				$this->claim_for_user( $user->ID );
			},
			10,
			2
		);
	}

	/**
	 * Store accessor.
	 *
	 * @return Store
	 */
	public function store() {
		return $this->store;
	}

	/**
	 * Settings accessor.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}

	/**
	 * Attach pending accounts for the user's email.
	 *
	 * @param int $user_id User.
	 */
	public function claim_for_user( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( $user && $user->user_email && ! $this->store->get_account_by_user( $user->ID ) ) {
			if ( $this->store->claim_accounts( (int) $user->ID, $user->user_email ) ) {
				$account = $this->store->get_account_by_user( $user->ID );
				if ( $account ) {
					$this->store->fill_names_from_users( (int) $account->id );
				}
			}
		}
	}

	// Accounts.

	/**
	 * Find or create the loyalty account for a customer.
	 *
	 * @param int    $user_id WP user id (0 for not-yet-registered customers).
	 * @param string $email   Email.
	 * @param array  $profile Optional columns to set on create (first_name, source, external_id…).
	 * @return object|WP_Error Account row.
	 */
	public function find_or_create_account( $user_id, $email, array $profile = array() ) {
		$email = strtolower( trim( (string) $email ) );
		if ( ! $user_id && is_email( $email ) ) {
			// Guest checkout or REST order with the email of an existing customer account.
			$user    = get_user_by( 'email', $email );
			$user_id = $user ? (int) $user->ID : 0;
		}
		if ( $user_id ) {
			$account = $this->store->get_account_by_user( $user_id );
			if ( $account ) {
				return $account;
			}
			if ( ! $email ) {
				$user  = get_userdata( $user_id );
				$email = $user ? strtolower( $user->user_email ) : '';
			}
		}
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'tblr_email', __( 'A valid email is required for a rewards account.', 'thought-bulb-loyalty-rewards' ) );
		}
		$account = $this->store->get_account_by_email( $email );
		if ( $account ) {
			if ( $user_id && ! (int) $account->user_id ) {
				$this->store->update_account( (int) $account->id, array( 'user_id' => (int) $user_id ) );
				$account->user_id = (int) $user_id;
				if ( '' === (string) $account->first_name && '' === (string) $account->last_name && $this->store->fill_names_from_users( (int) $account->id ) ) {
					$account = $this->store->get_account( (int) $account->id );
				}
			}
			return $account;
		}
		$allowed = array_intersect_key( $profile, array_flip( array( 'first_name', 'last_name', 'tier', 'referral_code', 'referred_by_email', 'birthday', 'source', 'external_id' ) ) );
		$id      = $this->store->create_account(
			array_merge(
				$allowed,
				array(
					'user_id' => (int) $user_id,
					'email'   => $email,
				)
			)
		);
		if ( ! $id ) {
			return new WP_Error( 'tblr_account', __( 'Could not create the rewards account.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( $user_id && empty( $allowed['first_name'] ) && empty( $allowed['last_name'] ) ) {
			$this->store->fill_names_from_users( $id ); // So customers can be found by name.
		}
		return $this->store->get_account( $id );
	}

	// Balances.

	/**
	 * Change a balance and record it in the ledger.
	 *
	 * @param int    $account_id Account.
	 * @param string $kind       points|credit.
	 * @param float  $amount     Signed amount.
	 * @param array  $args       reason, note, source, external_id, created_at, expires_at, order_id, lifetime (bool),
	 *                           floor_zero (bool: a debit never takes the balance below zero; the applied amount is returned).
	 * @return array|WP_Error|null {ledger_id, balance, amount}; null when external_id was already recorded (idempotent replay).
	 */
	public function adjust( $account_id, $kind, $amount, array $args = array() ) {
		if ( ! in_array( $kind, self::KINDS, true ) ) {
			return new WP_Error( 'tblr_kind', 'Unknown balance kind.' );
		}
		$amount = 'points' === $kind ? (float) round( (float) $amount ) : round( (float) $amount, 4 );
		$args   = wp_parse_args(
			$args,
			array(
				'reason'      => 'adjust',
				'note'        => '',
				'source'      => 'native',
				'external_id' => '',
				'created_at'  => '',
				'expires_at'  => null,
				'order_id'    => 0,
				'lifetime'    => true,
				'floor_zero'  => false,
			)
		);
		if ( $this->store->ledger_exists( $args['source'], $args['external_id'] ) ) {
			return null;
		}
		$column = 'points' === $kind ? 'points_balance' : 'credit_balance';

		$this->store->begin();
		$account = $this->store->get_account( $account_id, true );
		if ( ! $account ) {
			$this->store->rollback();
			return new WP_Error( 'tblr_account', __( 'Rewards account not found.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( $args['floor_zero'] && $amount < 0 ) {
			$current = max( 0.0, (float) $account->{$column} );
			if ( -$amount > $current ) {
				$amount = 'points' === $kind ? -floor( $current ) : -round( $current, 4 );
			}
			if ( abs( $amount ) < 0.00001 ) {
				$this->store->rollback();
				return array(
					'ledger_id' => 0,
					'balance'   => (float) $account->{$column},
					'amount'    => 0.0,
				);
			}
		}
		$balance = $this->store->increment_account( (int) $account_id, $column, $amount );
		if ( 'points' === $kind && $amount > 0 && $args['lifetime'] ) {
			$this->store->increment_account( (int) $account_id, 'points_lifetime', $amount );
		}
		$entry = array(
			'account_id'    => (int) $account_id,
			'kind'          => $kind,
			'amount'        => $amount,
			'balance_after' => (float) $balance,
			'reason'        => sanitize_key( $args['reason'] ),
			'note'          => mb_substr( sanitize_text_field( (string) $args['note'] ), 0, 255 ),
			'order_id'      => (int) $args['order_id'],
			'source'        => sanitize_key( $args['source'] ),
			'external_id'   => (string) $args['external_id'],
			'expires_at'    => $args['expires_at'] ? $args['expires_at'] : null,
		);
		if ( $args['created_at'] ) {
			$entry['created_at'] = $args['created_at'];
		}
		$ledger_id = $this->store->insert_ledger( $entry );
		if ( ! $ledger_id ) {
			// Most likely a concurrent duplicate external id: undo the balance change.
			$this->store->rollback();
			return null;
		}
		$this->store->commit();

		if ( ! Import\Manager::quiet() ) { // Imports stay silent: no webhooks, Klaviyo events or emails.
			/**
			 * Fires after any balance change.
			 *
			 * @param int    $account_id Account.
			 * @param string $kind       points|credit.
			 * @param float  $amount     Signed amount.
			 * @param float  $balance    New balance.
			 * @param array  $args       Args.
			 */
			do_action( 'tblr_balance_changed', (int) $account_id, $kind, $amount, (float) $balance, $args );
		}

		return array(
			'ledger_id' => $ledger_id,
			'balance'   => (float) $balance,
			'amount'    => (float) $amount,
		);
	}

	/**
	 * Change a gift card balance and record it in the ledger (kind gift_card).
	 *
	 * The card row is locked for the duration of the change, a debit never takes
	 * the balance below zero and a repeated source + external_id is a no-op, so
	 * checkout retries and webhook replays are safe. A debit larger than the
	 * balance fails with tblr_gc_insufficient unless allow_partial is true, in
	 * which case what is there is taken and the applied amount returned.
	 *
	 * @param int   $gift_card_id Gift card.
	 * @param float $amount       Signed amount (negative to spend).
	 * @param array $args         reason (redeem|restore|adjust|issue), note, source, external_id, order_id,
	 *                            allow_partial (bool, default false).
	 * @return array|WP_Error|null {ledger_id, balance, amount}; null when external_id was already recorded.
	 */
	public function adjust_gift_card( $gift_card_id, $amount, array $args = array() ) {
		$amount = round( (float) $amount, 4 );
		$args   = wp_parse_args(
			$args,
			array(
				'reason'        => 'adjust',
				'note'          => '',
				'source'        => 'native',
				'external_id'   => '',
				'order_id'      => 0,
				'allow_partial' => false,
			)
		);
		if ( $this->store->ledger_exists( $args['source'], $args['external_id'] ) ) {
			return null;
		}

		$this->store->begin();
		$card = $this->store->get_gift_card( $gift_card_id, true );
		if ( ! $card ) {
			$this->store->rollback();
			return new WP_Error( 'tblr_gift_card', __( 'Gift card not found.', 'thought-bulb-loyalty-rewards' ) );
		}
		$current = (float) $card->balance;
		if ( $amount < 0 && -$amount > $current + 0.00001 ) {
			if ( ! $args['allow_partial'] ) {
				$this->store->rollback();
				return new WP_Error( 'tblr_gc_insufficient', __( 'The gift card balance is too low.', 'thought-bulb-loyalty-rewards' ) );
			}
			$amount = -round( max( 0.0, $current ), 4 );
		}
		if ( abs( $amount ) < 0.00001 ) {
			$this->store->rollback();
			return array(
				'ledger_id' => 0,
				'balance'   => $current,
				'amount'    => 0.0,
			);
		}
		$balance = (float) $this->store->increment_gift_card( (int) $card->id, $amount );
		if ( $balance <= 0.00001 && 'active' === $card->status ) {
			$this->store->update_gift_card( (int) $card->id, array( 'status' => 'redeemed' ) );
		} elseif ( $balance > 0.00001 && 'redeemed' === $card->status ) {
			$this->store->update_gift_card( (int) $card->id, array( 'status' => 'active' ) );
		}
		$ledger_id = $this->store->insert_ledger(
			array(
				'gift_card_id'  => (int) $card->id,
				'kind'          => 'gift_card',
				'amount'        => $amount,
				'balance_after' => $balance,
				'reason'        => sanitize_key( $args['reason'] ),
				'note'          => mb_substr( sanitize_text_field( (string) $args['note'] ), 0, 255 ),
				'order_id'      => (int) $args['order_id'],
				'source'        => sanitize_key( $args['source'] ),
				'external_id'   => (string) $args['external_id'],
			)
		);
		if ( ! $ledger_id ) {
			$this->store->rollback();
			return null;
		}
		$this->store->commit();

		if ( ! Import\Manager::quiet() ) { // Imports stay silent: no webhooks, Klaviyo events or emails.
			/**
			 * Fires after a gift card balance changes.
			 *
			 * @param int   $gift_card_id Gift card.
			 * @param float $amount       Signed amount applied.
			 * @param float $balance      New balance.
			 * @param array $args         Args (reason redeem|restore|adjust|issue, order_id…).
			 */
			do_action( 'tblr_gift_card_balance_changed', (int) $card->id, (float) $amount, $balance, $args );
		}

		return array(
			'ledger_id' => $ledger_id,
			'balance'   => $balance,
			'amount'    => (float) $amount,
		);
	}

	/**
	 * Add earned points and announce them.
	 *
	 * @param int    $account_id Account.
	 * @param int    $points     Points (positive).
	 * @param string $reason     earn|signup|review|birthday|referral.
	 * @param array  $args       See adjust() (external_id, note, order_id…).
	 * @return array|WP_Error|null
	 */
	public function award_points( $account_id, $points, $reason, array $args = array() ) {
		$points = (int) floor( (float) $points );
		if ( $points <= 0 ) {
			return null;
		}
		$args['reason'] = $reason;
		$result         = $this->adjust( $account_id, 'points', $points, $args );
		if ( is_array( $result ) && $result['ledger_id'] ) {
			/**
			 * Fires after a customer earns points.
			 *
			 * @param int    $account_id Account.
			 * @param int    $points     Points earned.
			 * @param string $reason     earn|signup|review|birthday|referral.
			 * @param int    $order_id   Order (0 when not order related).
			 */
			do_action( 'tblr_points_earned', (int) $account_id, $points, $reason, isset( $args['order_id'] ) ? (int) $args['order_id'] : 0 );
		}
		return $result;
	}

	// Points helpers.

	/**
	 * "1 point" / "5 points", plural-aware.
	 *
	 * The default label goes through _n() so languages with several plural
	 * forms (Polish: 1 punkt, 2 punkty, 5 punktów) are right. A custom label set
	 * by the merchant uses the singular for exactly one and the plural otherwise.
	 *
	 * @param int|float $n Number of points.
	 * @return string
	 */
	public function points_label( $n ) {
		$n         = (int) round( (float) $n );
		$singular  = trim( (string) $this->settings->get( 'points_label_singular' ) );
		$plural    = trim( (string) $this->settings->get( 'points_label_plural' ) );
		$formatted = number_format_i18n( $n );
		$defaults  = array( '', 'point', 'points', __( 'point', 'thought-bulb-loyalty-rewards' ), __( 'points', 'thought-bulb-loyalty-rewards' ) );
		if ( in_array( $singular, $defaults, true ) && in_array( $plural, $defaults, true ) ) {
			/* translators: %s: number of points */
			$label = sprintf( _n( '%s point', '%s points', $n, 'thought-bulb-loyalty-rewards' ), $formatted );
		} else {
			$word = 1 === abs( $n ) ? ( '' !== $singular ? $singular : $plural ) : ( '' !== $plural ? $plural : $singular );
			/* translators: 1: number of points, 2: the store's name for points (e.g. "stars") */
			$label = sprintf( _x( '%1$s %2$s', 'points amount and label', 'thought-bulb-loyalty-rewards' ), $formatted, $word );
		}
		/**
		 * Filter the points label.
		 *
		 * @param string $label Label.
		 * @param int    $n     Points.
		 */
		return (string) apply_filters( 'tblr_points_label', $label, $n );
	}

	/**
	 * Whether the store runs a points program at all. Off when customers can
	 * neither earn points (earning off) nor spend them at checkout: the panel
	 * and My Account then talk about store credit instead of points. Add-ons
	 * that give points another way (Pro cashback tiers paying points) turn it
	 * back on through the `tblr_points_enabled` filter.
	 *
	 * @return bool
	 */
	public function points_enabled() {
		$on = $this->settings->on( 'earn_enabled' ) || $this->settings->on( 'redeem_points_enabled' );
		/**
		 * Whether the store runs a points program (false = store credit wording).
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'tblr_points_enabled', $on );
	}

	/**
	 * Whether orders earn cashback through an add-on (Pro cashback tiers).
	 * The core has no cashback of its own; with points off, the panel uses
	 * cashback wording ("Cashback rewards") instead of plain store credit.
	 *
	 * @since 1.2.0
	 *
	 * @return bool
	 */
	public function has_cashback() {
		/**
		 * Whether orders earn cashback (store credit or points per order).
		 *
		 * @since 1.2.0
		 *
		 * @param bool $has Has cashback. Default false.
		 */
		return (bool) apply_filters( 'tblr_has_cashback', false );
	}

	/**
	 * Money value of a number of points at checkout.
	 *
	 * @param int $points Points.
	 * @return float
	 */
	public function points_to_money( $points ) {
		$rate = (float) $this->settings->get( 'redeem_points_per_unit' );
		if ( $rate <= 0 ) {
			return 0.0;
		}
		return round( (int) $points / $rate, wc_get_price_decimals() );
	}

	/**
	 * Points needed to pay an amount (rounded up so the value is covered).
	 *
	 * @param float $amount Amount.
	 * @return int
	 */
	public function money_to_points( $amount ) {
		$rate = (float) $this->settings->get( 'redeem_points_per_unit' );
		if ( $rate <= 0 ) {
			return 0;
		}
		return (int) ceil( round( (float) $amount * $rate, 6 ) );
	}

	/**
	 * Points earned for spending an amount, after the multiplier (Pro tiers etc.).
	 *
	 * @param float       $amount  Eligible amount.
	 * @param object|null $account Account (for the multiplier).
	 * @return int
	 */
	public function points_for_amount( $amount, $account = null ) {
		$rate = (float) $this->settings->get( 'earn_points_per_unit' );
		if ( $rate <= 0 || $amount <= 0 ) {
			return 0;
		}
		/**
		 * Points multiplier for an account (Pro VIP tiers use this).
		 *
		 * @param float       $multiplier Multiplier.
		 * @param object|null $account    Account row or null for a guest.
		 */
		$multiplier = (float) apply_filters( 'tblr_points_multiplier', 1.0, $account );
		return max( 0, (int) floor( round( (float) $amount * $rate * max( 0.0, $multiplier ), 6 ) ) );
	}

	/**
	 * The account of a logged-in user (created on demand).
	 *
	 * @param int $user_id User.
	 * @return object|null
	 */
	public function account_for_user( $user_id ) {
		$user_id = (int) $user_id;
		if ( ! $user_id ) {
			return null;
		}
		$account = $this->store->get_account_by_user( $user_id );
		if ( ! $account ) {
			$account = $this->find_or_create_account( $user_id, '' );
		}
		return is_wp_error( $account ) ? null : $account;
	}

	/**
	 * The referral code of an account (generated on first use).
	 *
	 * @param object $account Account.
	 * @return string
	 */
	public function referral_code( $account ) {
		if ( ! empty( $account->referral_code ) ) {
			return (string) $account->referral_code;
		}
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		for ( $attempt = 0; $attempt < 10; $attempt++ ) {
			$code = '';
			for ( $i = 0; $i < 8; $i++ ) {
				$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			if ( ! $this->store->get_account_by_referral_code( $code ) ) {
				$this->store->update_account( (int) $account->id, array( 'referral_code' => $code ) );
				$account->referral_code = $code;
				return $code;
			}
		}
		return '';
	}

	/**
	 * Set a balance to an absolute value by recording the difference.
	 *
	 * @param int    $account_id Account.
	 * @param string $kind       points|credit.
	 * @param float  $target     Target balance.
	 * @param array  $args       See adjust().
	 * @return array|WP_Error|null|false False when the balance already equals the target.
	 */
	public function set_balance( $account_id, $kind, $target, array $args = array() ) {
		$account = $this->store->get_account( $account_id );
		if ( ! $account ) {
			return new WP_Error( 'tblr_account', __( 'Rewards account not found.', 'thought-bulb-loyalty-rewards' ) );
		}
		$current = 'points' === $kind ? (float) $account->points_balance : (float) $account->credit_balance;
		$delta   = (float) $target - $current;
		if ( abs( $delta ) < 0.0001 ) {
			return false;
		}
		return $this->adjust( $account_id, $kind, $delta, $args );
	}

	// Gift cards.

	/**
	 * Generate a unique, unambiguous gift card code.
	 *
	 * @return string
	 */
	public function generate_code() {
		$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // No 0/O/1/I.
		$length   = max( 8, min( 32, (int) $this->settings->get( 'gift_card_length' ) ) );
		$prefix   = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $this->settings->get( 'gift_card_prefix' ) ) );
		do {
			$code = '';
			for ( $i = 0; $i < $length; $i++ ) {
				$code .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
			}
			$code = $prefix . $code;
		} while ( $this->store->get_gift_card_by_code( $code ) );
		return $code;
	}

	/**
	 * A price as plain text (for notices, notes, plain-text emails and API messages).
	 *
	 * @param float $amount Amount.
	 * @param array $args   wc_price() args (currency…).
	 * @return string
	 */
	public static function money( $amount, array $args = array() ) {
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, $args ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Normalize a typed code (spaces/dashes removed, uppercase).
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function normalize_code( $code ) {
		return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
	}

	/**
	 * Issue a gift card and record its opening balance in the ledger.
	 *
	 * @param array $data code (optional), initial_value, balance, currency, status, recipient_email,
	 *                    purchaser_email, user_id, message, expires_at, legacy_ref, source, external_id, created_at,
	 *                    recipient_name, sender_name, order_id, order_item_id, deliver_at, reason (ledger reason).
	 * @return int|WP_Error Gift card id.
	 */
	public function create_gift_card( array $data ) {
		$code = isset( $data['code'] ) ? self::normalize_code( $data['code'] ) : '';
		if ( '' === $code ) {
			$code = $this->generate_code();
		} elseif ( strlen( $code ) < 6 || strlen( $code ) > 64 ) {
			return new WP_Error( 'tblr_gc_code', __( 'Gift card codes must be 6–64 letters or numbers.', 'thought-bulb-loyalty-rewards' ) );
		} elseif ( $this->store->get_gift_card_by_code( $code ) ) {
			return new WP_Error( 'tblr_gc_exists', __( 'A gift card with this code already exists.', 'thought-bulb-loyalty-rewards' ) );
		}
		$balance = isset( $data['balance'] ) ? round( (float) $data['balance'], 4 ) : 0.0;
		$initial = isset( $data['initial_value'] ) && '' !== $data['initial_value'] ? round( (float) $data['initial_value'], 4 ) : $balance;
		$row     = array(
			'code'            => $code,
			'legacy_ref'      => isset( $data['legacy_ref'] ) ? (string) $data['legacy_ref'] : '',
			'initial_value'   => $initial,
			'balance'         => $balance,
			'currency'        => ! empty( $data['currency'] ) ? strtoupper( substr( (string) $data['currency'], 0, 3 ) ) : get_woocommerce_currency(),
			'status'          => isset( $data['status'] ) && in_array( $data['status'], array( 'active', 'disabled', 'expired', 'redeemed' ), true ) ? $data['status'] : 'active',
			'user_id'         => isset( $data['user_id'] ) ? (int) $data['user_id'] : 0,
			'recipient_email' => isset( $data['recipient_email'] ) ? strtolower( (string) $data['recipient_email'] ) : '',
			'purchaser_email' => isset( $data['purchaser_email'] ) ? strtolower( (string) $data['purchaser_email'] ) : '',
			'message'         => isset( $data['message'] ) ? sanitize_textarea_field( (string) $data['message'] ) : null,
			'recipient_name'  => isset( $data['recipient_name'] ) ? mb_substr( sanitize_text_field( (string) $data['recipient_name'] ), 0, 100 ) : '',
			'sender_name'     => isset( $data['sender_name'] ) ? mb_substr( sanitize_text_field( (string) $data['sender_name'] ), 0, 100 ) : '',
			'order_id'        => isset( $data['order_id'] ) ? (int) $data['order_id'] : 0,
			'order_item_id'   => isset( $data['order_item_id'] ) ? (int) $data['order_item_id'] : 0,
			'deliver_at'      => ! empty( $data['deliver_at'] ) ? $data['deliver_at'] : null,
			'delivery'        => isset( $data['delivery'] ) && in_array( $data['delivery'], array( 'email', 'link', 'print' ), true ) ? $data['delivery'] : 'email',
			'design'          => isset( $data['design'] ) ? substr( sanitize_key( (string) $data['design'] ), 0, 40 ) : '',
			'share_token'     => \TBLR\Gift_Cards\Share::new_token(),
			'expires_at'      => ! empty( $data['expires_at'] ) ? $data['expires_at'] : null,
			'source'          => isset( $data['source'] ) ? sanitize_key( $data['source'] ) : 'native',
			'external_id'     => isset( $data['external_id'] ) ? (string) $data['external_id'] : '',
		);
		if ( ! empty( $data['created_at'] ) ) {
			$row['created_at'] = $data['created_at'];
		}
		$id = $this->store->create_gift_card( $row );
		if ( ! $id ) {
			return new WP_Error( 'tblr_gc_insert', __( 'Could not save the gift card.', 'thought-bulb-loyalty-rewards' ) );
		}
		$this->store->insert_ledger(
			array(
				'gift_card_id'  => $id,
				'kind'          => 'gift_card',
				'amount'        => $balance,
				'balance_after' => $balance,
				'reason'        => ! empty( $data['reason'] ) ? sanitize_key( $data['reason'] ) : ( 'native' === $row['source'] ? 'issue' : 'import' ),
				'order_id'      => $row['order_id'],
				'source'        => $row['source'],
				'external_id'   => '' !== $row['external_id'] ? 'gc:' . $row['external_id'] : '',
			)
		);
		if ( ! Import\Manager::quiet() ) { // Imports stay silent: no webhooks, Klaviyo events or emails.
			do_action( 'tblr_gift_card_created', $id, $row );
		}
		return $id;
	}
}
