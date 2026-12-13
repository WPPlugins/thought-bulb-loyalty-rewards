<?php
/**
 * Settings accessor (single option array, autoloaded).
 *
 * @package TBLR
 */

namespace TBLR;

defined( 'ABSPATH' ) || exit;

/**
 * Settings.
 */
class Settings {

	const OPTION = 'tblr_settings';

	/**
	 * Cached values.
	 *
	 * @var array|null
	 */
	private $values = null;

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		// Translations are only available from `init`; before that (add-ons reading
		// settings while booting) use the English labels and don't cache them.
		$translate = did_action( 'init' ) || doing_action( 'init' );
		return apply_filters(
			'tblr_settings_defaults',
			array(
				// Program.
				'points_label_singular'     => $translate ? __( 'point', 'thought-bulb-loyalty-rewards' ) : 'point',
				'points_label_plural'       => $translate ? __( 'points', 'thought-bulb-loyalty-rewards' ) : 'points',
				'tiers'                     => array(),
				// Earning.
				'earn_enabled'              => 'yes',
				'earn_points_per_unit'      => 1, // Points per 1 unit of store currency spent (items after discounts, no tax/shipping).
				'earn_on_status'            => 'completed', // completed|processing.
				'earn_signup_points'        => 0,
				'earn_review_points'        => 0,
				'earn_birthday_points'      => 0,
				// Referrals.
				'referral_enabled'          => 'no',
				'referral_referrer_points'  => 500, // To the referrer when the friend's first order is completed.
				'referral_friend_points'    => 0, // To the friend on their first completed order.
				// Redemption at checkout.
				'redeem_points_enabled'     => 'yes',
				'redeem_points_per_unit'    => 100, // Points needed for 1 unit of store currency.
				'redeem_min_points'         => 0,
				'redeem_max_percent'        => 100, // Max share of the order (items) payable with points.
				'redeem_credit_enabled'     => 'yes',
				'redeem_gift_cards_enabled' => 'yes',
				// Customer account.
				'my_account_enabled'        => 'yes',
				// Social actions (honor system). Rows: network, url, points / network, target, points, limit, period.
				'social_follow'             => array(),
				'social_share'              => array(),
				// Storefront rewards launcher and panel.
				'widget_enabled'            => 'yes',
				'widget_pages'              => 'all', // all|no_cart_checkout.
				'widget_title'              => '', // Empty = site name.
				'widget_label'              => $translate ? __( 'Rewards', 'thought-bulb-loyalty-rewards' ) : 'Rewards',
				'widget_position'           => 'right',
				'widget_offset_bottom'      => 20,
				'widget_offset_side'        => 20,
				'widget_offset_bottom_m'    => 16,
				'widget_offset_side_m'      => 16,
				'widget_style'              => 'icon_text', // icon_text|icon|text.
				'widget_icon'               => 'gift',
				'widget_bg'                 => '#1f2937',
				'widget_fg'                 => '#ffffff',
				'widget_accent'             => '#4f46e5',
				'widget_radius'             => 32, // 0 = square, 32 = pill / circle.
				'widget_size'               => 'medium',
				'widget_shadow'             => 'yes',
				'widget_eyebrow'            => '', // Small text above the title. Empty = the button text.
				'widget_guest_text'         => '', // Lead text for visitors. Empty = default for the program.
				'widget_join_bg'            => '', // "Join now" button colour. Empty = default.
				'widget_layout'             => 'tabs', // tabs|list (earn + redeem in one list)|earn_list (ways to earn only).
				'widget_list_heading'       => '', // Heading of the single list. Empty = default.
				'widget_credit'             => 'no', // Small "Powered by Thought Bulb" line. Opt-in only.
				// Gift cards.
				'gift_card_prefix'          => '',
				'gift_card_length'          => 16,
				'gift_card_expiry_days'     => 0, // 0 = never (required in some jurisdictions).
				'gift_card_delivery_link'   => 'yes', // Buyer can get a private link to share (messaging apps).
				'gift_card_delivery_print'  => 'yes', // Buyer can print the card.
				'gift_card_designs'         => Gift_Cards\Designs::defaults( $translate ),
				// Admin / data.
				'delete_on_uninstall'       => 'no',
			)
		);
	}

	/**
	 * All settings.
	 *
	 * @return array
	 */
	public function all() {
		if ( null !== $this->values ) {
			return $this->values;
		}
		$stored = get_option( self::OPTION, array() );
		$values = wp_parse_args( is_array( $stored ) ? $stored : array(), self::defaults() );
		if ( did_action( 'init' ) || doing_action( 'init' ) ) {
			$this->values = $values;
		}
		return $values;
	}

	/**
	 * Get one setting.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( $key ) {
		$all = $this->all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Yes/no helper.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public function on( $key ) {
		return 'yes' === $this->get( $key );
	}

	/**
	 * Flush cache after save.
	 */
	public function flush() {
		$this->values = null;
	}

	/**
	 * Type and range rules for every free setting the admin screen edits.
	 *
	 * Keys not listed here (tiers, Pro settings) are never touched by save().
	 *
	 * @return array<string,array>
	 */
	public static function schema() {
		$schema = array(
			'earn_enabled'              => array( 'type' => 'bool' ),
			'earn_points_per_unit'      => array(
				'type' => 'float',
				'min'  => 0,
				'max'  => 100000,
			),
			'earn_on_status'            => array(
				'type'    => 'enum',
				'choices' => array( 'completed', 'processing' ),
			),
			'earn_signup_points'        => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1000000,
			),
			'earn_review_points'        => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1000000,
			),
			'earn_birthday_points'      => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1000000,
			),
			'referral_enabled'          => array( 'type' => 'bool' ),
			'referral_referrer_points'  => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1000000,
			),
			'referral_friend_points'    => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 1000000,
			),
			'redeem_points_enabled'     => array( 'type' => 'bool' ),
			'redeem_points_per_unit'    => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => 1000000,
			),
			'redeem_min_points'         => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 100000000,
			),
			'redeem_max_percent'        => array(
				'type' => 'int',
				'min'  => 1,
				'max'  => 100,
			),
			'redeem_credit_enabled'     => array( 'type' => 'bool' ),
			'redeem_gift_cards_enabled' => array( 'type' => 'bool' ),
			'my_account_enabled'        => array( 'type' => 'bool' ),
			'social_follow'             => array( 'type' => 'social_follow' ),
			'social_share'              => array( 'type' => 'social_share' ),
			'widget_enabled'            => array( 'type' => 'bool' ),
			'widget_pages'              => array(
				'type'    => 'enum',
				'choices' => array( 'all', 'no_cart_checkout' ),
			),
			'widget_title'              => array(
				'type' => 'text',
				'max'  => 60,
			),
			'widget_label'              => array(
				'type' => 'label',
				'max'  => 30,
			),
			'widget_position'           => array(
				'type'    => 'enum',
				'choices' => array( 'right', 'left' ),
			),
			'widget_offset_bottom'      => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 200,
			),
			'widget_offset_side'        => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 200,
			),
			'widget_offset_bottom_m'    => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 200,
			),
			'widget_offset_side_m'      => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 200,
			),
			'widget_style'              => array(
				'type'    => 'enum',
				'choices' => array( 'icon_text', 'icon', 'text' ),
			),
			'widget_icon'               => array(
				'type'    => 'enum',
				'choices' => array( 'gift', 'star', 'trophy', 'crown', 'heart', 'coin', 'tag', 'sparkle' ),
			),
			'widget_bg'                 => array( 'type' => 'color' ),
			'widget_fg'                 => array( 'type' => 'color' ),
			'widget_accent'             => array( 'type' => 'color' ),
			'widget_radius'             => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 32,
			),
			'widget_size'               => array(
				'type'    => 'enum',
				'choices' => array( 'small', 'medium', 'large' ),
			),
			'widget_shadow'             => array( 'type' => 'bool' ),
			'widget_eyebrow'            => array(
				'type' => 'text',
				'max'  => 40,
			),
			'widget_guest_text'         => array(
				'type' => 'text',
				'max'  => 160,
			),
			'widget_join_bg'            => array( 'type' => 'color_optional' ),
			'widget_layout'             => array(
				'type'    => 'enum',
				'choices' => array( 'tabs', 'list', 'earn_list' ),
			),
			'widget_list_heading'       => array(
				'type' => 'text',
				'max'  => 60,
			),
			'widget_credit'             => array( 'type' => 'bool' ),
			'gift_card_prefix'          => array(
				'type' => 'code',
				'max'  => 10,
			),
			'gift_card_length'          => array(
				'type' => 'int',
				'min'  => 8,
				'max'  => 32,
			),
			'gift_card_expiry_days'     => array(
				'type' => 'int',
				'min'  => 0,
				'max'  => 3650,
			),
			'gift_card_delivery_link'   => array( 'type' => 'bool' ),
			'gift_card_delivery_print'  => array( 'type' => 'bool' ),
			'gift_card_designs'         => array( 'type' => 'gift_designs' ),
			'points_label_singular'     => array(
				'type' => 'label',
				'max'  => 30,
			),
			'points_label_plural'       => array(
				'type' => 'label',
				'max'  => 30,
			),
			'delete_on_uninstall'       => array( 'type' => 'bool' ),
		);

		/**
		 * Filter the admin-editable settings schema (add-ons with their own
		 * endpoint should not need this).
		 *
		 * @param array $schema Key => rule.
		 */
		return apply_filters( 'tblr_settings_schema', $schema );
	}

	/**
	 * Sanitize admin input against schema(). Unknown keys are dropped; out of
	 * range numbers are clamped; invalid choices fall back to the default.
	 *
	 * @param array $input Raw key => value pairs (only the keys to change).
	 * @return array Clean key => value pairs.
	 */
	public function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = array();
		foreach ( self::schema() as $key => $rule ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];
			// Invalid input keeps the current value (or the default when unset).
			$current = $this->get( $key );
			$default = null !== $current ? $current : ( isset( $defaults[ $key ] ) ? $defaults[ $key ] : null );
			switch ( $rule['type'] ) {
				case 'bool':
					$clean[ $key ] = in_array( $value, array( true, 1, '1', 'yes', 'true', 'on' ), true ) ? 'yes' : 'no';
					break;
				case 'int':
					$n             = is_numeric( $value ) ? (int) round( (float) $value ) : (int) $default;
					$clean[ $key ] = max( $rule['min'], min( $rule['max'], $n ) );
					break;
				case 'float':
					$n             = is_numeric( $value ) ? round( (float) $value, 4 ) : (float) $default;
					$clean[ $key ] = max( $rule['min'], min( $rule['max'], $n ) );
					break;
				case 'enum':
					$clean[ $key ] = in_array( $value, $rule['choices'], true ) ? $value : ( in_array( $default, $rule['choices'], true ) ? $default : $rule['choices'][0] );
					break;
				case 'code':
					$code          = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', wp_strip_all_tags( is_scalar( $value ) ? (string) $value : '' ) ) );
					$clean[ $key ] = substr( $code, 0, $rule['max'] );
					break;
				case 'label':
					$label         = trim( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );
					$label         = mb_substr( $label, 0, $rule['max'] );
					$clean[ $key ] = '' === $label ? $defaults[ $key ] : $label;
					break;
				case 'text':
					$text          = trim( sanitize_text_field( is_scalar( $value ) ? (string) $value : '' ) );
					$clean[ $key ] = mb_substr( $text, 0, $rule['max'] );
					break;
				case 'color':
					$color         = sanitize_hex_color( is_scalar( $value ) ? trim( (string) $value ) : '' );
					$clean[ $key ] = $color ? strtolower( $color ) : ( sanitize_hex_color( (string) $default ) ? $default : $defaults[ $key ] );
					break;
				case 'color_optional':
					$color         = sanitize_hex_color( is_scalar( $value ) ? trim( (string) $value ) : '' );
					$clean[ $key ] = $color ? strtolower( $color ) : '';
					break;
				case 'social_follow':
					$clean[ $key ] = self::sanitize_follow( $value );
					break;
				case 'social_share':
					$clean[ $key ] = self::sanitize_share( $value );
					break;
				case 'gift_designs':
					$clean[ $key ] = Gift_Cards\Designs::sanitize( $value );
					break;
			}
		}
		return $clean;
	}

	/**
	 * Clean follow actions: one row per known network, http(s) URL, points 0–1,000,000.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array[]
	 */
	public static function sanitize_follow( $rows ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $rows ) ? array_slice( $rows, 0, 20 ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$network = isset( $row['network'] ) ? sanitize_key( $row['network'] ) : '';
			if ( ! isset( Earning\Social::follow_networks()[ $network ] ) || isset( $seen[ $network ] ) ) {
				continue;
			}
			$seen[ $network ] = true;
			$out[]            = array(
				'network' => $network,
				'url'     => self::clean_url( isset( $row['url'] ) ? $row['url'] : '' ),
				'points'  => self::clean_points( isset( $row['points'] ) ? $row['points'] : 0 ),
			);
		}
		return $out;
	}

	/**
	 * Clean share actions: one row per known network.
	 *
	 * @param mixed $rows Raw rows.
	 * @return array[]
	 */
	public static function sanitize_share( $rows ) {
		$out  = array();
		$seen = array();
		foreach ( is_array( $rows ) ? array_slice( $rows, 0, 20 ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$network = isset( $row['network'] ) ? sanitize_key( $row['network'] ) : '';
			if ( ! isset( Earning\Social::share_networks()[ $network ] ) || isset( $seen[ $network ] ) ) {
				continue;
			}
			$seen[ $network ] = true;
			$target           = isset( $row['target'] ) ? (string) $row['target'] : '';
			$period           = isset( $row['period'] ) ? (string) $row['period'] : '';
			$limit            = isset( $row['limit'] ) && is_numeric( $row['limit'] ) ? (int) $row['limit'] : 1;
			$out[]            = array(
				'network' => $network,
				'target'  => in_array( $target, array( 'store', 'product' ), true ) ? $target : 'store',
				'points'  => self::clean_points( isset( $row['points'] ) ? $row['points'] : 0 ),
				'limit'   => max( 1, min( 100, $limit ) ),
				'period'  => in_array( $period, array( 'day', 'week', 'month', 'ever' ), true ) ? $period : 'day',
			);
		}
		return $out;
	}

	/**
	 * A profile URL: http(s) with a host, or '' when invalid.
	 *
	 * @param mixed $url Raw.
	 * @return string
	 */
	public static function clean_url( $url ) {
		$url = is_scalar( $url ) ? trim( (string) $url ) : '';
		if ( '' === $url ) {
			return '';
		}
		$url  = esc_url_raw( $url, array( 'http', 'https' ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return ( '' !== $url && '' !== $host && false !== strpos( $host, '.' ) ) ? substr( $url, 0, 500 ) : '';
	}

	/**
	 * Points for a social action.
	 *
	 * @param mixed $value Raw.
	 * @return int
	 */
	private static function clean_points( $value ) {
		return is_numeric( $value ) ? max( 0, min( 1000000, (int) round( (float) $value ) ) ) : 0;
	}

	/**
	 * Save admin changes. Merges into the stored option so tiers and add-on
	 * (Pro) keys are preserved untouched.
	 *
	 * @param array $input Raw input.
	 * @return array All settings after saving.
	 */
	public function save( $input ) {
		$clean  = $this->sanitize( $input );
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		update_option( self::OPTION, array_merge( $stored, $clean ) );
		$this->flush();

		/**
		 * Fires after the admin saved settings.
		 *
		 * @param array $clean Changed keys (sanitized).
		 */
		do_action( 'tblr_settings_saved', $clean );
		return $this->all();
	}

	/**
	 * Admin-editable settings with their current values.
	 *
	 * @return array
	 */
	public function editable() {
		return array_intersect_key( $this->all(), self::schema() );
	}

	/**
	 * Add tier names discovered during an import so the merchant can configure
	 * thresholds/perks for them afterwards.
	 *
	 * @param string[] $names Tier names.
	 */
	public function register_tiers( array $names ) {
		$all   = get_option( self::OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$tiers = isset( $all['tiers'] ) && is_array( $all['tiers'] ) ? $all['tiers'] : array();
		$known = wp_list_pluck( $tiers, 'name' );
		$added = false;
		foreach ( $names as $name ) {
			$name = sanitize_text_field( (string) $name );
			if ( '' !== $name && ! in_array( $name, $known, true ) ) {
				$tiers[] = array(
					'name'      => $name,
					'threshold' => 0,
					'imported'  => true,
				);
				$known[] = $name;
				$added   = true;
			}
		}
		if ( $added ) {
			$all['tiers'] = $tiers;
			update_option( self::OPTION, $all );
			$this->flush();
		}
	}
}
