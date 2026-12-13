<?php
/**
 * WP-CLI commands.
 *
 * @package TBLR
 */

namespace TBLR;

use TBLR\Data\Store;
use TBLR\Import\Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Manage Thought Bulb Loyalty & Rewards from the command line.
 */
class Cli {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	private $store;

	/**
	 * Imports.
	 *
	 * @var Manager
	 */
	private $imports;

	/**
	 * Constructor.
	 *
	 * @param Store   $store   Store.
	 * @param Manager $imports Imports.
	 */
	public function __construct( Store $store, Manager $imports ) {
		$this->store   = $store;
		$this->imports = $imports;
	}

	/**
	 * Show program totals (members, outstanding points, store credit and gift card balances).
	 *
	 * ## EXAMPLES
	 *
	 *     wp tblr stats
	 */
	public function stats() {
		foreach ( $this->store->totals() as $k => $v ) {
			\WP_CLI::line( str_pad( $k, 20 ) . $v );
		}
	}

	/**
	 * List import sources.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tblr sources
	 *
	 * @subcommand sources
	 */
	public function list_sources() {
		$rows = array();
		foreach ( $this->imports->sources() as $source ) {
			$rows[] = array(
				'id'     => $source->id(),
				'label'  => $source->label(),
				'entity' => $source->entity(),
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'label', 'entity' ) );
	}

	/**
	 * Import a CSV export synchronously.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : CSV or Excel (.xlsx) file path. For a workbook, the sheet whose headers match the source is imported.
	 *
	 * [--source=<source>]
	 * : Import source id (csv, shopify_gift_cards, shopify_store_credit, smile, rise, loyaltylion, yotpo, rivo…). Default: csv.
	 *
	 * [--entity=<entity>]
	 * : For csv / loyaltylion: balances|transactions|gift_cards. Default: guessed from the headers.
	 *
	 * [--mode=<mode>]
	 * : replace|add — how balances are applied. Default: replace.
	 *
	 * [--multiplier=<number>]
	 * : Multiply imported points. Default: 1.
	 *
	 * [--notify]
	 * : Email customers whose gift card got a new code.
	 *
	 * [--dry-run]
	 * : Report what would happen without writing.
	 *
	 * [--skip-guests]
	 * : Skip customers who have no account on this site yet (default keeps them as pending).
	 *
	 * ## EXAMPLES
	 *
	 *     wp tblr import gift_cards_export.csv --source=shopify_gift_cards --dry-run
	 *     wp tblr import rise-gift-card-report.xlsx --source=rise --dry-run
	 *     wp tblr import smile-customers.csv --source=smile --mode=replace
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 */
	public function import( $args, $assoc ) {
		$file = $args[0];
		if ( ! is_readable( $file ) ) {
			\WP_CLI::error( 'File not readable.' );
		}
		$source_id = isset( $assoc['source'] ) ? $assoc['source'] : 'csv';
		$source    = $this->imports->source( $source_id );
		if ( ! $source ) {
			\WP_CLI::error( "Unknown source {$source_id}. Available: " . implode( ', ', array_keys( $this->imports->sources() ) ) );
		}
		$dir = Manager::upload_dir();
		if ( is_wp_error( $dir ) ) {
			\WP_CLI::error( $dir->get_error_message() );
		}
		if ( preg_match( '/\.(xlsm|xltm|xlsb|xls)$/i', $file ) ) {
			\WP_CLI::error( 'Macro-enabled and old-style Excel files can’t be imported. Save the file as .xlsx or CSV.' );
		}
		$copy = $dir . '/import-' . wp_generate_password( 16, false ) . ( preg_match( '/\.xlsx$/i', $file ) ? '.xlsx' : '.csv' );
		copy( $file, $copy );
		$info = $this->imports->prepare_file( $copy, $source );
		if ( is_wp_error( $info ) ) {
			\WP_CLI::error( $info->get_error_message() );
		}
		$name = $info['file'];
		if ( ! empty( $info['sheet'] ) ) {
			\WP_CLI::log( sprintf( 'Workbook sheet "%s" (%d rows) of: %s', $info['sheet'], $info['rows_estimate'], implode( ', ', $info['sheets'] ) ) );
		}
		$entity = isset( $assoc['entity'] ) ? $assoc['entity'] : ( 'config' === $source->entity() ? $this->imports->guess_entity( $info['headers'] ) : $source->entity() );
		$config = array(
			'entity'       => $entity,
			'balance_mode' => isset( $assoc['mode'] ) ? $assoc['mode'] : 'replace',
			'multiplier'   => isset( $assoc['multiplier'] ) ? $assoc['multiplier'] : '1',
			'notify'       => isset( $assoc['notify'] ),
		);
		$job    = $this->imports->create_job(
			array(
				'source'        => $source_id,
				'file'          => $name,
				'delimiter'     => $info['delimiter'],
				'mapping'       => $this->imports->suggest_mapping( $source, $info['headers'], $entity ),
				'config'        => $config,
				'dry_run'       => isset( $assoc['dry-run'] ),
				'guests'        => isset( $assoc['skip-guests'] ) ? 'skip' : 'keep',
				'rows_estimate' => $info['rows_estimate'],
			)
		);
		if ( is_wp_error( $job ) ) {
			wp_delete_file( $dir . '/' . $name );
			\WP_CLI::error( $job->get_error_message() );
		}
		do {
			$this->imports->run_batch( $job['id'] );
			$job = $this->imports->get_job( $job['id'] );
			\WP_CLI::log( sprintf( 'Rows: %d  accounts: %d  gift cards: %d  problems: %d', $job['stats']['rows'], $job['stats']['accounts_created'] + $job['stats']['accounts_matched'], $job['stats']['gift_cards'], $job['stats']['errors'] ) );
		} while ( in_array( $job['status'], array( 'queued', 'running' ), true ) );

		if ( $job['dry_run'] ) {
			wp_delete_file( $dir . '/' . $name );
		}
		\WP_CLI::print_value( $job['stats'], array( 'format' => 'yaml' ) );
		$public = $this->imports->public_job( $job );
		if ( $public['groups'] ) {
			$table = array();
			foreach ( $public['groups'] as $label => $g ) {
				$table[] = array_merge( array( 'group' => $label ), $g );
			}
			\WP_CLI\Utils\format_items( 'table', $table, array( 'group', 'rows', 'balance', 'imported', 'skipped', 'history' ) );
		}
		\WP_CLI::log( sprintf( 'Liability (store credit + gift card value): %s', number_format( $public['liability'], 2, '.', '' ) ) );
		foreach ( array_slice( $job['problems'], 0, 20 ) as $p ) {
			\WP_CLI::warning( sprintf( 'Row %d (%s): %s', $p['row'], $p['ref'], $p['message'] ) );
		}
		if ( 'done' === $job['status'] ) {
			\WP_CLI::success( $job['dry_run'] ? 'Dry run complete. Nothing was written.' : 'Import complete.' );
		} else {
			\WP_CLI::error( implode( ' ', $job['messages'] ) );
		}
	}
}
