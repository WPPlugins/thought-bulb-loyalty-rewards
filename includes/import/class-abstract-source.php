<?php
/**
 * Base class with sensible defaults for sources.
 *
 * @package TBLR
 */

namespace TBLR\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract source.
 */
abstract class Abstract_Source implements Source_Interface {

	/**
	 * Type.
	 *
	 * @return string
	 */
	public function type() {
		return 'csv';
	}

	/**
	 * Platform.
	 *
	 * @return string
	 */
	public function platform() {
		return 'shopify';
	}

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public function fields() {
		return array();
	}

	/**
	 * Aliases.
	 *
	 * @return array
	 */
	public function column_aliases() {
		return array();
	}

	/**
	 * Fetch (API sources override).
	 *
	 * @param array $config Config.
	 * @param mixed $cursor Cursor.
	 * @return array|\WP_Error
	 */
	public function fetch( array $config, $cursor ) {
		return new \WP_Error( 'tblr_not_api', 'Not an API source.' );
	}

	/**
	 * Transform.
	 *
	 * @param array $row    Row.
	 * @param array $config Config.
	 * @return array|null
	 */
	public function transform( array $row, array $config ) {
		return $row;
	}

	// Helpers for presets.

	/**
	 * Common "how should balances be applied" field.
	 *
	 * @return array
	 */
	protected static function balance_mode_field() {
		return array(
			'label'   => __( 'If the customer already has a balance here', 'thought-bulb-loyalty-rewards' ),
			'type'    => 'select',
			'options' => array(
				'replace' => __( 'Replace it with the imported balance (safe to re-run)', 'thought-bulb-loyalty-rewards' ),
				'add'     => __( 'Add the imported balance on top', 'thought-bulb-loyalty-rewards' ),
			),
			'default' => 'replace',
		);
	}

	/**
	 * Points conversion field (when the WooCommerce program uses a different earn rate).
	 *
	 * @return array
	 */
	protected static function multiplier_field() {
		return array(
			'label'   => __( 'Points conversion rate', 'thought-bulb-loyalty-rewards' ),
			'type'    => 'number',
			'help'    => __( 'Multiply imported points by this number. Keep 1 if your new program values points the same way (e.g. 100 points = $1 off in both).', 'thought-bulb-loyalty-rewards' ),
			'default' => '1',
		);
	}

	/**
	 * True for "yes/true/1/enabled" style cells.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	protected static function truthy( $value ) {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'y', 'true', 'enabled', 'active' ), true );
	}
}
