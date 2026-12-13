<?php
/**
 * Import engine for points, store credit, transaction history and gift cards.
 *
 * Jobs are stored as options and processed in batches by Action Scheduler
 * (bundled with WooCommerce), so imports of 100k+ rows never time out and
 * survive page reloads. Every job can run as a dry run first, and every write
 * is idempotent, so the same export can be re-imported at cutover to pick up
 * balances that changed since the first run ("final sync").
 *
 * @package TBLR
 */

namespace TBLR\Import;

use TBLR\Rewards_Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Import manager.
 */
class Manager {

	const BATCH      = 200;
	const HOOK       = 'tblr_import_batch';
	const JOB_PREFIX = 'tblr_import_job_';
	const ENTITIES   = array( 'balances', 'transactions', 'gift_cards' );

	/**
	 * Reconcile jobs: sources (API sources, opted in per job) report each
	 * customer's balance at the source, and every account's store credit is set
	 * to its total there with one ledger entry per account, keyed by the run tag.
	 */
	const RECONCILE = 'reconcile';

	/**
	 * Report files of reconcile runs are deleted after this many days.
	 */
	const REPORT_DAYS = 30;

	/**
	 * Nesting depth of "quiet" import work in this request (see quiet()).
	 *
	 * @var int
	 */
	private static $quiet = 0;

	/**
	 * Rewards service.
	 *
	 * @var Rewards_Service
	 */
	private $rewards;

	/**
	 * Sources cache.
	 *
	 * @var Source_Interface[]|null
	 */
	private $sources = null;

	/**
	 * Constructor.
	 *
	 * @param Rewards_Service $rewards Rewards service.
	 */
	public function __construct( Rewards_Service $rewards ) {
		$this->rewards = $rewards;
	}

	/**
	 * Hooks.
	 */
	public function hooks() {
		add_action( self::HOOK, array( $this, 'run_batch' ) );
		add_action( 'admin_post_tblr_import_report', array( $this, 'download_report' ) );
	}

	// Quiet mode.

	/**
	 * Is an import batch running in this request? While it is, no email is
	 * sent (wp_mail is short-circuited), balance and gift card events
	 * (tblr_balance_changed, tblr_gift_card_created, tblr_gift_card_balance_changed)
	 * are not fired, so webhooks, Klaviyo and other listeners stay silent, and
	 * no points (or Pro cashback, which checks this too) are earned for orders.
	 *
	 * @return bool
	 */
	public static function quiet() {
		return self::$quiet > 0;
	}

	/**
	 * Enter quiet mode (nestable).
	 */
	public static function begin_quiet() {
		if ( 0 === self::$quiet++ ) {
			add_filter( 'pre_wp_mail', array( __CLASS__, 'hold_mail' ), 999 );
		}
	}

	/**
	 * Leave quiet mode.
	 */
	public static function end_quiet() {
		if ( self::$quiet > 0 && 0 === --self::$quiet ) {
			remove_filter( 'pre_wp_mail', array( __CLASS__, 'hold_mail' ), 999 );
		}
	}

	/**
	 * Short-circuit wp_mail() during an import batch.
	 *
	 * @param null|bool $short Earlier short-circuit value.
	 * @return bool
	 */
	public static function hold_mail( $short ) {
		return null !== $short ? $short : false;
	}

	// Sources.

	/**
	 * Registered sources.
	 *
	 * @return Source_Interface[]
	 */
	public function sources() {
		if ( null === $this->sources ) {
			$sources = array(
				new Csv_Source(),
				new Sources\Shopify_Gift_Cards_Source(),
			);
			/**
			 * Register import sources.
			 *
			 * @param Source_Interface[] $sources Sources.
			 */
			$sources       = apply_filters( 'tblr_import_sources', $sources );
			$this->sources = array();
			foreach ( $sources as $source ) {
				if ( $source instanceof Source_Interface ) {
					$this->sources[ $source->id() ] = $source;
				}
			}
		}
		return $this->sources;
	}

	/**
	 * Source by id.
	 *
	 * @param string $id Id.
	 * @return Source_Interface|null
	 */
	public function source( $id ) {
		$all = $this->sources();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/**
	 * A source's option fields, extended by add-ons.
	 *
	 * @param Source_Interface $source Source.
	 * @return array
	 */
	public function fields_for( Source_Interface $source ) {
		/**
		 * Add or change a source's option fields.
		 *
		 * @param array            $fields Fields.
		 * @param Source_Interface $source Source.
		 */
		return (array) apply_filters( 'tblr_import_source_fields', $source->fields(), $source );
	}

	/**
	 * Sources described for the admin UI.
	 *
	 * When the Pro add-on is not installed, the ready-made imports it adds are
	 * listed by name (flagged "addon") so the screen can mention them. They
	 * are not import sources of this plugin and cannot be picked.
	 *
	 * @return array
	 */
	public function describe_sources() {
		$out = array();
		foreach ( $this->sources() as $source ) {
			$out[] = array(
				'id'          => $source->id(),
				'label'       => $source->label(),
				'description' => wp_kses_post( $source->description() ),
				'type'        => $source->type(),
				'platform'    => $source->platform(),
				'entity'      => $source->entity(),
				'fields'      => $this->fields_for( $source ),
			);
		}
		if ( ! defined( 'TBLR_PRO_VERSION' ) ) {
			foreach ( self::addon_sources() as $id => $label ) {
				if ( ! isset( $this->sources()[ $id ] ) ) {
					$out[] = array(
						'id'          => $id,
						'label'       => $label,
						'description' => __( 'Available in TB Loyalty & Rewards Pro.', 'thought-bulb-loyalty-rewards' ),
						'type'        => 'addon',
						'platform'    => 'shopify',
						'entity'      => 'config',
						'fields'      => array(),
						'addon'       => true,
					);
				}
			}
		}
		return $out;
	}

	/**
	 * Ready-made imports the separate Pro add-on provides (named in a note).
	 *
	 * @return array
	 */
	public static function addon_sources() {
		return array(
			'shopify_store_credit' => 'Shopify store credit',
			'smile'                => 'Smile.io',
			'rise'                 => 'Rise.ai',
			'loyaltylion'          => 'LoyaltyLion',
			'yotpo'                => 'Yotpo Loyalty (Swell)',
			'rivo'                 => 'Rivo',
			'shopify_api'          => 'Shopify Admin API (customers, store credit, gift cards)',
		);
	}

	// Files.

	/**
	 * Private upload dir for import files.
	 *
	 * @return string|WP_Error
	 */
	public static function upload_dir() {
		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) ) {
			return new WP_Error( 'tblr_upload_dir', $uploads['error'] );
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'tblr-imports';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . '/index.php', "<?php // Silence.\n" );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Store an uploaded CSV or Excel (.xlsx) file and return its headers + preview.
	 * A workbook is converted to CSV right away (data sheet only), so the rest
	 * of the import reads CSV either way.
	 *
	 * @param array                 $file   $_FILES entry.
	 * @param Source_Interface|null $source Source (its column names pick the workbook sheet).
	 * @return array|WP_Error {file, headers, delimiter, preview, rows_estimate, sheet?}
	 */
	public function accept_upload( array $file, $source = null ) {
		if ( empty( $file['tmp_name'] ) ) {
			return new WP_Error( 'tblr_upload', __( 'No file uploaded.', 'thought-bulb-loyalty-rewards' ) );
		}
		$ext = strtolower( pathinfo( (string) $file['name'], PATHINFO_EXTENSION ) );
		if ( in_array( $ext, array( 'xlsm', 'xltm', 'xlsb', 'xls' ), true ) ) {
			return new WP_Error( 'tblr_upload', __( 'Please upload a .csv or .xlsx file. Macro-enabled and old-style Excel files (.xlsm, .xlsb, .xls) can’t be imported: save the file as .xlsx or CSV first.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( ! in_array( $ext, array( 'csv', 'txt', 'xlsx' ), true ) ) {
			return new WP_Error( 'tblr_upload', __( 'Please upload a .csv or .xlsx file.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( 'xlsx' === $ext && ! Xlsx_Reader::supported() ) {
			return new WP_Error( 'tblr_upload', __( 'This server can’t read Excel files (the PHP Zip and XMLReader extensions are needed). Open the file in Excel or Google Sheets and save the data sheet as CSV.', 'thought-bulb-loyalty-rewards' ) );
		}
		/**
		 * Largest import file accepted, in bytes (default 50 MB, and never more than the server's upload limit).
		 *
		 * @param int $bytes Bytes.
		 */
		$max = (int) apply_filters( 'tblr_import_max_upload_bytes', 50 * MB_IN_BYTES );
		if ( ! empty( $file['size'] ) && (int) $file['size'] > $max ) {
			/* translators: %s: size limit, e.g. "50 MB" */
			return new WP_Error( 'tblr_upload', sprintf( __( 'The file is larger than %s. Split it into smaller files.', 'thought-bulb-loyalty-rewards' ), size_format( $max ) ) );
		}
		if ( ! is_uploaded_file( $file['tmp_name'] ) ) {
			return new WP_Error( 'tblr_upload', __( 'No file uploaded.', 'thought-bulb-loyalty-rewards' ) );
		}
		$dir = self::upload_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		// Let WordPress move the file (and check its type), into the private import folder under a random name.
		$file['name'] = 'import-' . wp_generate_password( 16, false ) . '.' . ( 'xlsx' === $ext ? 'xlsx' : 'csv' );
		$to_private   = static function ( $uploads ) use ( $dir ) {
			$uploads['path']   = $dir;
			$uploads['url']    = trailingslashit( $uploads['baseurl'] ) . 'tblr-imports';
			$uploads['subdir'] = '/tblr-imports';
			return $uploads;
		};
		add_filter( 'upload_dir', $to_private );
		$moved = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv'  => 'text/csv',
					'txt'  => 'text/plain',
					'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				),
			)
		);
		remove_filter( 'upload_dir', $to_private );
		if ( ! is_array( $moved ) || ! empty( $moved['error'] ) || empty( $moved['file'] ) ) {
			return new WP_Error( 'tblr_upload', ! empty( $moved['error'] ) ? (string) $moved['error'] : __( 'Could not save the uploaded file.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( 'xlsx' === $ext && ! Xlsx_Reader::is_zip( (string) $moved['file'] ) ) {
			wp_delete_file( (string) $moved['file'] );
			return new WP_Error( 'tblr_upload', __( 'This file is not a valid Excel .xlsx workbook.', 'thought-bulb-loyalty-rewards' ) );
		}
		return $this->prepare_file( (string) $moved['file'], $source );
	}

	/**
	 * Turn a stored import file into a CSV in the import folder and inspect it.
	 * Workbooks (.xlsx, detected by content) are converted and removed.
	 *
	 * @param string                $path   File in the import folder.
	 * @param Source_Interface|null $source Source.
	 * @return array|WP_Error Inspect info + file (CSV name) and sheet/sheets for workbooks.
	 */
	public function prepare_file( $path, $source = null ) {
		$sheet = null;
		if ( Xlsx_Reader::is_zip( $path ) ) {
			$csv   = dirname( $path ) . '/import-' . wp_generate_password( 16, false ) . '.csv';
			$sheet = Xlsx_Reader::to_csv( $path, $csv, $this->known_headers( $source ) );
			wp_delete_file( $path );
			if ( is_wp_error( $sheet ) ) {
				return $sheet;
			}
			$path = $csv;
		}
		$info = self::inspect_csv( $path );
		if ( is_wp_error( $info ) ) {
			wp_delete_file( $path );
			return $info;
		}
		$info['file'] = wp_basename( $path );
		if ( $sheet ) {
			$info['sheet']         = $sheet['sheet'];
			$info['sheets']        = $sheet['sheets'];
			$info['rows_estimate'] = (int) $sheet['rows'];
		}
		return $info;
	}

	/**
	 * Header names a source recognises (lowercase), to pick a workbook's data sheet.
	 *
	 * @param Source_Interface|null $source Source.
	 * @return string[]
	 */
	public function known_headers( $source = null ) {
		$sets = $source ? array( $source->column_aliases() ) : array();
		if ( ! $source || ! $sets[0] ) {
			foreach ( self::ENTITIES as $entity ) {
				$sets[] = Csv_Source::aliases_for( $entity );
			}
		}
		$names = array();
		foreach ( $sets as $aliases ) {
			foreach ( $aliases as $list ) {
				foreach ( (array) $list as $alias ) {
					$names[] = strtolower( (string) $alias );
				}
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Read headers, delimiter and a few rows.
	 *
	 * @param string $path Path.
	 * @return array|WP_Error
	 */
	public static function inspect_csv( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = fopen( $path, 'r' );
		if ( ! $fh ) {
			return new WP_Error( 'tblr_csv', __( 'Could not read the file.', 'thought-bulb-loyalty-rewards' ) );
		}
		$first = (string) fgets( $fh );
		$first = preg_replace( '/^\xEF\xBB\xBF/', '', $first ); // Strip BOM.
		$delim = self::detect_delimiter( $first );
		$head  = array_map( 'trim', str_getcsv( trim( $first ), $delim ) );
		if ( count( array_filter( $head ) ) < 1 ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'tblr_csv', __( 'The file has no header row.', 'thought-bulb-loyalty-rewards' ) );
		}
		$preview = array();
		$row     = fgetcsv( $fh, 0, $delim );
		while ( false !== $row ) {
			if ( array( null ) !== $row ) {
				$preview[] = $row;
				if ( 5 === count( $preview ) ) {
					break;
				}
			}
			$row = fgetcsv( $fh, 0, $delim );
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$size = (int) filesize( $path );
		return array(
			'headers'       => $head,
			'delimiter'     => $delim,
			'preview'       => $preview,
			'rows_estimate' => $preview ? (int) max( count( $preview ), round( $size / max( 1, strlen( $first ) ) ) - 1 ) : 0,
		);
	}

	/**
	 * Detect delimiter.
	 *
	 * @param string $line Header line.
	 * @return string
	 */
	private static function detect_delimiter( $line ) {
		$best = ',';
		$max  = 0;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$c = substr_count( $line, $d );
			if ( $c > $max ) {
				$max  = $c;
				$best = $d;
			}
		}
		return $best;
	}

	/**
	 * Suggest a mapping (normalized key => header index) from aliases.
	 *
	 * @param Source_Interface $source  Source.
	 * @param string[]         $headers Headers.
	 * @param string           $entity  Entity (for generic sources).
	 * @return array<string,int>
	 */
	public function suggest_mapping( Source_Interface $source, array $headers, $entity = '' ) {
		$aliases = $source->column_aliases();
		if ( ! $aliases ) {
			$aliases = Csv_Source::aliases_for( $entity ? $entity : 'balances' );
		}
		$lower = array_map(
			static function ( $h ) {
				return strtolower( trim( $h ) );
			},
			$headers
		);
		$map   = array();
		foreach ( $aliases as $key => $names ) {
			foreach ( $names as $name ) {
				$idx = array_search( strtolower( $name ), $lower, true );
				if ( false !== $idx && ! in_array( $idx, $map, true ) ) {
					$map[ $key ] = (int) $idx;
					break;
				}
			}
		}
		return $map;
	}

	/**
	 * Guess which entity a file holds from its headers (used by the generic CSV source).
	 *
	 * @param string[] $headers Headers.
	 * @return string
	 */
	public function guess_entity( array $headers ) {
		$best  = 'balances';
		$score = -1;
		foreach ( self::ENTITIES as $entity ) {
			$hits = count( $this->suggest_mapping( new Csv_Source(), $headers, $entity ) );
			if ( $hits > $score ) {
				$score = $hits;
				$best  = $entity;
			}
		}
		return $best;
	}

	/**
	 * Normalized fields shown in the mapping UI, per entity.
	 *
	 * @param string $entity Entity, or '' for all.
	 * @return array
	 */
	public static function target_fields( $entity = '' ) {
		$customer = array(
			'email'        => __( 'Customer email', 'thought-bulb-loyalty-rewards' ),
			'customer_ref' => __( 'Customer ID', 'thought-bulb-loyalty-rewards' ),
		);
		$all      = array(
			'balances'     => $customer + array(
				'first_name'      => __( 'First name', 'thought-bulb-loyalty-rewards' ),
				'last_name'       => __( 'Last name', 'thought-bulb-loyalty-rewards' ),
				'points'          => __( 'Points balance', 'thought-bulb-loyalty-rewards' ),
				'points_lifetime' => __( 'Lifetime points earned', 'thought-bulb-loyalty-rewards' ),
				'credit'          => __( 'Store credit balance', 'thought-bulb-loyalty-rewards' ),
				'tier'            => __( 'VIP tier', 'thought-bulb-loyalty-rewards' ),
				'referral_code'   => __( 'Referral code / URL', 'thought-bulb-loyalty-rewards' ),
				'referred_by'     => __( 'Referred by (email)', 'thought-bulb-loyalty-rewards' ),
				'birthday'        => __( 'Birthday', 'thought-bulb-loyalty-rewards' ),
				'status'          => __( 'Program status (member / excluded)', 'thought-bulb-loyalty-rewards' ),
			),
			'transactions' => $customer + array(
				'kind'       => __( 'Type (points / credit)', 'thought-bulb-loyalty-rewards' ),
				'amount'     => __( 'Amount (+ earned, − spent)', 'thought-bulb-loyalty-rewards' ),
				'tx_date'    => __( 'Date', 'thought-bulb-loyalty-rewards' ),
				'tx_ref'     => __( 'Transaction ID', 'thought-bulb-loyalty-rewards' ),
				'note'       => __( 'Description', 'thought-bulb-loyalty-rewards' ),
				'expires_at' => __( 'Expires on', 'thought-bulb-loyalty-rewards' ),
			),
			'gift_cards'   => array(
				'gc_code'      => __( 'Full gift card code', 'thought-bulb-loyalty-rewards' ),
				'gc_last'      => __( 'Last characters of code', 'thought-bulb-loyalty-rewards' ),
				'gc_ref'       => __( 'Gift card ID', 'thought-bulb-loyalty-rewards' ),
				'gc_initial'   => __( 'Initial value', 'thought-bulb-loyalty-rewards' ),
				'gc_balance'   => __( 'Current balance', 'thought-bulb-loyalty-rewards' ),
				'gc_currency'  => __( 'Currency', 'thought-bulb-loyalty-rewards' ),
				'gc_expires'   => __( 'Expires on', 'thought-bulb-loyalty-rewards' ),
				'gc_status'    => __( 'Enabled / status', 'thought-bulb-loyalty-rewards' ),
				'gc_recipient' => __( 'Recipient / customer email', 'thought-bulb-loyalty-rewards' ),
				'gc_purchaser' => __( 'Purchaser email', 'thought-bulb-loyalty-rewards' ),
				'gc_note'      => __( 'Note / message', 'thought-bulb-loyalty-rewards' ),
				'gc_created'   => __( 'Issued on', 'thought-bulb-loyalty-rewards' ),
			),
		);
		if ( $entity ) {
			return isset( $all[ $entity ] ) ? $all[ $entity ] : array();
		}
		return $all;
	}

	/**
	 * Readable labels for extra columns that presets map for their transform().
	 *
	 * @return array<string,string>
	 */
	public static function helper_labels() {
		return apply_filters(
			'tblr_import_helper_labels',
			array(
				'gc_disabled_at'  => __( 'Deactivated on', 'thought-bulb-loyalty-rewards' ),
				'gc_message'      => __( 'Gift message', 'thought-bulb-loyalty-rewards' ),
				'credit_currency' => __( 'Store credit currency', 'thought-bulb-loyalty-rewards' ),
				'points_pending'  => __( 'Pending points', 'thought-bulb-loyalty-rewards' ),
				'name'            => __( 'Full name', 'thought-bulb-loyalty-rewards' ),
				'activity'        => __( 'Activity', 'thought-bulb-loyalty-rewards' ),
			)
		);
	}

	// Jobs.

	/**
	 * Create and queue a job.
	 *
	 * @param array $args source, file, delimiter, mapping, config, dry_run, guests, rows_estimate.
	 * @return array|WP_Error Job.
	 */
	public function create_job( array $args ) {
		$source = $this->source( isset( $args['source'] ) ? (string) $args['source'] : '' );
		if ( ! $source ) {
			return new WP_Error( 'tblr_source', __( 'Unknown import source.', 'thought-bulb-loyalty-rewards' ) );
		}
		$config = isset( $args['config'] ) && is_array( $args['config'] ) ? $args['config'] : array();
		$config = $this->sanitize_config( $source, $config );
		if ( is_wp_error( $config ) ) {
			return $config;
		}

		$entity = $source->entity();
		if ( 'config' === $entity ) {
			$entity = isset( $config['entity'] ) && in_array( $config['entity'], self::ENTITIES, true ) ? $config['entity'] : 'balances';
		}
		if ( 'api' === $source->type() && isset( $config['entity'] ) && self::RECONCILE === $config['entity'] ) {
			$entity = self::RECONCILE;
			$tag    = isset( $config['reconcile_tag'] ) ? substr( sanitize_key( (string) $config['reconcile_tag'] ), 0, 40 ) : '';
			$scope  = isset( $config['reconcile_scope'] ) ? (string) $config['reconcile_scope'] : 'imported';

			$config['reconcile_tag']   = '' !== $tag ? $tag : gmdate( 'Ymd-Hi' );
			$config['reconcile_scope'] = in_array( $scope, array( 'imported', 'all', 'none' ), true ) ? $scope : 'imported';
		}
		$config['entity'] = $entity;

		if ( 'csv' === $source->type() ) {
			$file = isset( $args['file'] ) ? basename( (string) $args['file'] ) : '';
			$dir  = self::upload_dir();
			if ( is_wp_error( $dir ) || ! $file || ! preg_match( '/^import-[A-Za-z0-9]+\.csv$/', $file ) || ! is_readable( $dir . '/' . $file ) ) {
				return new WP_Error( 'tblr_file', __( 'Upload a CSV file first.', 'thought-bulb-loyalty-rewards' ) );
			}
			// Presets may map helper columns their transform() consumes (e.g. "Deactivated At").
			$fields  = self::target_fields( $entity ) + array_flip( array_keys( $source->column_aliases() ) );
			$mapping = array();
			foreach ( (array) ( isset( $args['mapping'] ) ? $args['mapping'] : array() ) as $key => $idx ) {
				if ( isset( $fields[ $key ] ) && '' !== $idx && null !== $idx && (int) $idx >= 0 ) {
					$mapping[ $key ] = (int) $idx;
				}
			}
			$valid = self::validate_mapping( $entity, array_keys( $mapping ) );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$config['file']          = $file;
			$config['delimiter']     = isset( $args['delimiter'] ) && in_array( $args['delimiter'], array( ',', ';', "\t", '|' ), true ) ? $args['delimiter'] : ',';
			$config['mapping']       = $mapping;
			$config['rows_estimate'] = isset( $args['rows_estimate'] ) ? absint( $args['rows_estimate'] ) : 0;
		}

		if ( 'config' === $source->platform() ) {
			$config['platform'] = isset( $config['id_platform'] ) ? $config['id_platform'] : 'shopify';
		} else {
			$config['platform'] = $source->platform();
		}
		$config['guests'] = isset( $args['guests'] ) && 'skip' === $args['guests'] ? 'skip' : 'keep';

		$id  = strtolower( wp_generate_password( 12, false ) );
		$job = array(
			'id'        => $id,
			'source'    => $source->id(),
			'label'     => $source->label(),
			'entity'    => $entity,
			'dry_run'   => ! empty( $args['dry_run'] ),
			'status'    => 'queued',
			'config'    => $config,
			'cursor'    => null,
			'offset'    => 0,
			'stats'     => self::empty_stats(),
			'tiers'     => array(),
			'unmatched' => array(),
			'problems'  => array(),
			'messages'  => array(),
			'created'   => time(),
			'updated'   => time(),
			'user'      => get_current_user_id(),
		);
		if ( self::RECONCILE === $entity ) {
			$job['reconcile'] = array(
				'phase'   => 'collect',
				'targets' => array(), // email => total, user, ref, parts.
				'queue'   => array(), // Emails, in apply order.
				'pos'     => 0,
				'orphans' => array(), // Balances that could not be brought over (report rows).
				'cards'   => array(), // Gift cards created from a codes file (report rows).
			);
			self::prune_reports();
		}
		$this->save_job( $job );
		$this->schedule( $id );
		update_option( 'tblr_last_import_job', $id, false );
		return $job;
	}

	/**
	 * Required columns per entity.
	 *
	 * @param string   $entity Entity.
	 * @param string[] $keys   Mapped keys.
	 * @return true|WP_Error
	 */
	public static function validate_mapping( $entity, array $keys ) {
		$has = static function ( array $any ) use ( $keys ) {
			return (bool) array_intersect( $any, $keys );
		};
		if ( 'gift_cards' === $entity ) {
			if ( ! $has( array( 'gc_code', 'gc_last', 'gc_ref' ) ) ) {
				return new WP_Error( 'tblr_mapping', __( 'Map the gift card code (or its ID / last characters).', 'thought-bulb-loyalty-rewards' ) );
			}
			if ( ! $has( array( 'gc_balance' ) ) ) {
				return new WP_Error( 'tblr_mapping', __( 'Map the gift card balance column.', 'thought-bulb-loyalty-rewards' ) );
			}
			return true;
		}
		if ( ! $has( array( 'email', 'customer_ref' ) ) ) {
			return new WP_Error( 'tblr_mapping', __( 'Map the customer email (or customer ID) column.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( 'transactions' === $entity && ! $has( array( 'amount', 'points' ) ) ) {
			return new WP_Error( 'tblr_mapping', __( 'Map the amount column.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( 'balances' === $entity && ! $has( array( 'points', 'credit', 'tier', 'points_lifetime' ) ) ) {
			return new WP_Error( 'tblr_mapping', __( 'Map at least one of: points balance, store credit balance or VIP tier.', 'thought-bulb-loyalty-rewards' ) );
		}
		return true;
	}

	/**
	 * Fresh stats.
	 *
	 * @return array
	 */
	private static function empty_stats() {
		return array(
			'rows'                => 0,
			'accounts_created'    => 0,
			'accounts_matched'    => 0,
			'pending_customers'   => 0,
			'points_imported'     => 0,
			'credit_imported'     => 0,
			'transactions'        => 0,
			'gift_cards'          => 0,
			'gift_cards_updated'  => 0,
			'gift_cards_new_code' => 0,
			'gift_card_value'     => 0,
			'unchanged'           => 0,
			'duplicates'          => 0,
			'skipped'             => 0,
			'history_only'        => 0,
			'unmatched'           => 0,
			'errors'              => 0,
			// Reconcile runs.
			'source_total'        => 0,
			'raised'              => 0,
			'lowered'             => 0,
			'net_change'          => 0,
			'credit_before'       => 0,
			'credit_after'        => 0,
			'not_at_source'       => 0,
			'orphan_cards'        => 0,
			'orphan_value'        => 0,
		);
	}

	/**
	 * Sanitize source fields.
	 *
	 * @param Source_Interface $source Source.
	 * @param array            $raw    Raw.
	 * @return array|WP_Error
	 */
	private function sanitize_config( Source_Interface $source, array $raw ) {
		$clean = array();
		foreach ( $this->fields_for( $source ) as $key => $field ) {
			$val = isset( $raw[ $key ] ) ? $raw[ $key ] : ( isset( $field['default'] ) ? $field['default'] : '' );
			switch ( isset( $field['type'] ) ? $field['type'] : 'text' ) {
				case 'url':
					$val = esc_url_raw( trim( (string) $val ) );
					break;
				case 'checkbox':
					$val = ! empty( $val ) && 'false' !== $val;
					break;
				case 'select':
					$val = isset( $field['options'][ $val ] ) ? $val : ( isset( $field['default'] ) ? $field['default'] : '' );
					break;
				case 'number':
					$val = is_numeric( $val ) && (float) $val > 0 ? (string) (float) $val : ( isset( $field['default'] ) ? $field['default'] : '1' );
					break;
				case 'password':
					$val = trim( (string) $val );
					break;
				default:
					$val = sanitize_text_field( (string) $val );
			}
			if ( ! empty( $field['required'] ) && ( '' === $val || false === $val ) ) {
				/* translators: %s field label */
				return new WP_Error( 'tblr_field', sprintf( __( '%s is required.', 'thought-bulb-loyalty-rewards' ), $field['label'] ) );
			}
			$clean[ $key ] = $val;
		}
		$clean['customer_meta_key'] = isset( $raw['customer_meta_key'] ) ? sanitize_key( $raw['customer_meta_key'] ) : '';
		return $clean;
	}

	/**
	 * Queue next batch.
	 *
	 * @param string $id Job id.
	 */
	private function schedule( $id ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array( 'job' => $id ), 'tblr' );
		} else {
			wp_schedule_single_event( time(), self::HOOK, array( $id ) );
		}
	}

	/**
	 * Get job.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public function get_job( $id ) {
		$id  = preg_replace( '/[^a-z0-9]/', '', (string) $id );
		$job = $id ? get_option( self::JOB_PREFIX . $id ) : null;
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Save job (not autoloaded).
	 *
	 * @param array $job Job.
	 */
	private function save_job( array $job ) {
		$job['updated'] = time();
		update_option( self::JOB_PREFIX . $job['id'], $job, false );
	}

	/**
	 * Cancel a job.
	 *
	 * @param string $id Id.
	 * @return bool
	 */
	public function cancel_job( $id ) {
		$job = $this->get_job( $id );
		if ( ! $job ) {
			return false;
		}
		$job['status'] = 'cancelled';
		$this->save_job( $job );
		$this->cleanup_file( $job, true );
		return true;
	}

	/**
	 * Public job view for the UI (no secrets).
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public function public_job( array $job ) {
		$out = array(
			'id'        => $job['id'],
			'source'    => $job['source'],
			'label'     => $job['label'],
			'entity'    => $job['entity'],
			'dry_run'   => (bool) $job['dry_run'],
			'status'    => $job['status'],
			'stats'     => $job['stats'],
			'tiers'     => array_keys( $job['tiers'] ),
			'unmatched' => array_slice( $job['unmatched'], 0, 50 ),
			'problems'  => array_slice( $job['problems'], 0, 50 ),
			'groups'    => isset( $job['groups'] ) ? $job['groups'] : array(),
			'liability' => round( (float) $job['stats']['credit_imported'] + (float) $job['stats']['gift_card_value'], 2 ),
			'messages'  => array_slice( $job['messages'], -20 ),
			'total'     => isset( $job['config']['rows_estimate'] ) ? (int) $job['config']['rows_estimate'] : 0,
			'file'      => isset( $job['config']['file'] ) ? $job['config']['file'] : '',
			'created'   => $job['created'],
			'updated'   => $job['updated'],
		);
		if ( isset( $job['reconcile'] ) ) {
			$r                = $job['reconcile'];
			$out['liability'] = round( (float) $job['stats']['source_total'] + (float) $job['stats']['gift_card_value'], 2 );
			$out['reconcile'] = array(
				'tag'     => (string) $job['config']['reconcile_tag'],
				'scope'   => (string) $job['config']['reconcile_scope'],
				'phase'   => (string) $r['phase'],
				'done'    => (int) $r['pos'],
				'total'   => count( $r['queue'] ),
				'orphans' => array_slice( $r['orphans'], 0, 50 ),
				'report'  => self::report_exists( $job ) ? $this->report_url( $job ) : '',
			);
		}
		return $out;
	}

	/**
	 * Process one batch (Action Scheduler callback).
	 *
	 * @param string $job_id Job id.
	 */
	public function run_batch( $job_id ) {
		$job = $this->get_job( $job_id );
		if ( ! $job || in_array( $job['status'], array( 'done', 'cancelled', 'failed' ), true ) ) {
			return;
		}
		// Simple lock so the UI's "run now" and Action Scheduler never process the same slice twice.
		$lock = 'tblr_import_lock_' . $job['id'];
		if ( get_transient( $lock ) ) {
			return;
		}
		set_transient( $lock, 1, 2 * MINUTE_IN_SECONDS );

		/**
		 * Run this job's batches in quiet mode: no emails, no balance / gift card
		 * events (webhooks, Klaviyo…), no points or cashback for orders. See quiet().
		 *
		 * @param bool  $quiet Quiet (default true).
		 * @param array $job   Job.
		 */
		$quiet = (bool) apply_filters( 'tblr_import_quiet', true, $job );
		if ( $quiet ) {
			self::begin_quiet();
		}
		try {
			$this->process_batch( $job );
		} finally {
			if ( $quiet ) {
				self::end_quiet();
			}
			delete_transient( $lock );
		}
	}

	/**
	 * Process one batch of a job (locked by run_batch).
	 *
	 * @param array $job Job.
	 */
	private function process_batch( array $job ) {
		$source = $this->source( $job['source'] );
		if ( ! $source ) {
			$job['status']     = 'failed';
			$job['messages'][] = __( 'The import source is no longer available (was the plugin that added it deactivated?).', 'thought-bulb-loyalty-rewards' );
			$this->save_job( $job );
			return;
		}
		$job['status'] = 'running';

		if ( isset( $job['reconcile'] ) && 'apply' === $job['reconcile']['phase'] ) {
			$this->apply_batch( $job );
			return;
		}

		if ( 'csv' === $source->type() ) {
			$result = $this->read_csv_batch( $job, $source );
		} else {
			$result = $source->fetch( $job['config'], $job['cursor'] );
		}

		if ( is_wp_error( $result ) ) {
			$job['status']     = 'failed';
			$job['messages'][] = $result->get_error_message();
			$this->save_job( $job );
			$this->cleanup_file( $job );
			return;
		}

		$resolver = new Customer_Resolver( $job['config'] );
		foreach ( $result['rows'] as $row ) {
			++$job['stats']['rows'];
			$before = $this->group_snapshot( $job );
			$this->import_row( $job, $row, $resolver );
			$this->track_group( $job, $row, $before );
		}
		$job['cursor'] = $result['next'];

		if ( null !== $result['next'] ) {
			$this->save_job( $job );
			$this->schedule( $job['id'] );
		} elseif ( isset( $job['reconcile'] ) ) {
			$this->start_apply( $job );
		} else {
			$this->finish( $job );
		}
	}

	/**
	 * Import one row. Sources and filters can steer a row with control keys:
	 *   _skip    reason: not imported, reported in the dry run (e.g. "Fraud risk").
	 *   _history reason: nothing to bring over (used up), counted as history only.
	 *   _route   "credit": a card that becomes the customer's store credit.
	 *            "gift_card": a gift card row in any job (e.g. a reconcile run).
	 *   _group   label for the per-group breakdown (e.g. "Loyalty Card · Active").
	 *   _warn    note listed with the rows that need attention (not an error).
	 *   _orphan  reason a balance can't be brought over (reconcile runs list
	 *            it in the report with gc_ref, gc_last, gc_balance, gc_note).
	 *
	 * In a reconcile job every other row is one part of a customer's balance at
	 * the source: email and/or customer_ref, credit, optional currency and _part
	 * (a label for the report, e.g. "Gift card …A1B2").
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function import_row( array &$job, array $row, Customer_Resolver $resolver ) {
		if ( ! empty( $row['_skip'] ) ) {
			++$job['stats']['skipped'];
			/* translators: %s: why the row was skipped, e.g. "Fraud risk" */
			$this->problem( $job, $row, sprintf( __( 'Skipped: %s', 'thought-bulb-loyalty-rewards' ), (string) $row['_skip'] ), false );
			return;
		}
		if ( ! empty( $row['_history'] ) ) {
			++$job['stats']['history_only'];
			return;
		}
		if ( ! empty( $row['_warn'] ) ) {
			$this->problem( $job, $row, (string) $row['_warn'], false );
		}
		if ( isset( $row['_route'] ) && 'credit' === $row['_route'] ) {
			$this->import_card_as_credit( $job, $row, $resolver );
			return;
		}
		if ( isset( $row['_route'] ) && 'gift_card' === $row['_route'] ) {
			$before = (int) $job['stats']['gift_cards'] + (int) $job['stats']['gift_cards_updated'];
			$this->import_gift_card( $job, $row, $resolver );
			if ( isset( $job['reconcile'] ) && (int) $job['stats']['gift_cards'] + (int) $job['stats']['gift_cards_updated'] > $before ) {
				$this->reconcile_note( $job, 'cards', $row, 'gift_card' );
			}
			return;
		}
		if ( isset( $job['reconcile'] ) ) {
			if ( ! empty( $row['_orphan'] ) ) {
				++$job['stats']['orphan_cards'];
				$job['stats']['orphan_value'] = round( (float) $job['stats']['orphan_value'] + self::parse_number( isset( $row['gc_balance'] ) ? $row['gc_balance'] : 0 ), 2 );
				$this->reconcile_note( $job, 'orphans', $row, (string) $row['_orphan'] );
				return;
			}
			$this->collect_target( $job, $row, $resolver );
			return;
		}
		switch ( $job['entity'] ) {
			case 'gift_cards':
				$this->import_gift_card( $job, $row, $resolver );
				break;
			case 'transactions':
				$this->import_transaction( $job, $row, $resolver );
				break;
			default:
				$this->import_balance( $job, $row, $resolver );
		}
	}

	/**
	 * Counters a group breakdown is computed from.
	 *
	 * @param array $job Job.
	 * @return float[]
	 */
	private function group_snapshot( array $job ) {
		$s = $job['stats'];
		return array(
			'value'   => (float) $s['credit_imported'] + (float) $s['gift_card_value'],
			'skipped' => (int) $s['skipped'] + (int) $s['unmatched'] + (int) $s['errors'],
			'history' => (int) $s['history_only'],
		);
	}

	/**
	 * Per-group breakdown (rows, balance in the file, value imported, skipped,
	 * history only) for rows that carry a _group label.
	 *
	 * @param array $job    Job (by ref).
	 * @param array $row    Row.
	 * @param array $before group_snapshot() before the row.
	 */
	private function track_group( array &$job, array $row, array $before ) {
		if ( empty( $row['_group'] ) ) {
			return;
		}
		$label = mb_substr( sanitize_text_field( (string) $row['_group'] ), 0, 80 );
		if ( ! isset( $job['groups'][ $label ] ) ) {
			if ( isset( $job['groups'] ) && count( $job['groups'] ) >= 30 ) {
				return;
			}
			$job['groups'][ $label ] = array(
				'rows'     => 0,
				'balance'  => 0.0,
				'imported' => 0.0,
				'skipped'  => 0,
				'history'  => 0,
			);
		}
		$after  = $this->group_snapshot( $job );
		$amount = isset( $row['gc_balance'] ) ? $row['gc_balance'] : ( isset( $row['credit'] ) ? $row['credit'] : 0 );
		$g      = &$job['groups'][ $label ];
		++$g['rows'];
		$g['balance']  = round( $g['balance'] + self::parse_number( $amount ), 2 );
		$g['imported'] = round( $g['imported'] + $after['value'] - $before['value'], 2 );
		$g['skipped'] += $after['skipped'] - $before['skipped'];
		$g['history'] += $after['history'] - $before['history'];
	}

	/**
	 * Wrap up a finished job.
	 *
	 * @param array $job Job.
	 */
	private function finish( array $job ) {
		$this->apply_credit_totals( $job );
		if ( isset( $job['reconcile'] ) ) {
			$this->finish_reconcile( $job );
		}
		$job['status'] = 'done';
		if ( ! $job['dry_run'] && $job['tiers'] ) {
			$this->rewards->settings()->register_tiers( array_keys( $job['tiers'] ) );
			/**
			 * Message shown after an import brought in VIP tier names.
			 *
			 * @param string $message Message.
			 */
			$job['messages'][] = apply_filters( 'tblr_import_tiers_message', __( 'VIP tier names were saved on each member.', 'thought-bulb-loyalty-rewards' ) );
		}
		/**
		 * Filter a finished job's messages (add-ons report follow-up work here).
		 *
		 * @param string[] $messages Messages.
		 * @param array    $job      Job.
		 */
		$job['messages'] = apply_filters( 'tblr_import_finished_messages', $job['messages'], $job );
		$this->save_job( $job );
		$this->cleanup_file( $job );
		do_action( 'tblr_import_finished', $job );
	}

	/**
	 * Read next CSV slice.
	 *
	 * @param array            $job    Job (by ref for offset).
	 * @param Source_Interface $source Source.
	 * @return array|WP_Error
	 */
	private function read_csv_batch( array &$job, Source_Interface $source ) {
		$dir  = self::upload_dir();
		$path = is_wp_error( $dir ) ? '' : $dir . '/' . $job['config']['file'];
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'tblr_file', __( 'Import file is missing.', 'thought-bulb-loyalty-rewards' ) );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = fopen( $path, 'r' );
		if ( ! $job['offset'] ) {
			fgets( $fh ); // Skip header.
		} else {
			fseek( $fh, (int) $job['offset'] );
		}
		$delim   = $job['config']['delimiter'];
		$mapping = $job['config']['mapping'];
		$rows    = array();
		$taken   = 0;
		while ( $taken < self::BATCH ) {
			$raw = fgetcsv( $fh, 0, $delim );
			if ( false === $raw ) {
				break;
			}
			if ( array( null ) === $raw ) {
				continue;
			}
			$row = array();
			foreach ( $mapping as $key => $idx ) {
				$row[ $key ] = isset( $raw[ $idx ] ) ? trim( (string) $raw[ $idx ] ) : '';
			}
			$row = $source->transform( $row, $job['config'] );
			/**
			 * Post-process a mapped row (add-ons use this, e.g. to route wallets to store credit).
			 *
			 * @param array|null       $row    Row, null when skipped.
			 * @param Source_Interface $source Source.
			 * @param array            $config Job config.
			 */
			$row = apply_filters( 'tblr_import_transform_row', $row, $source, $job['config'] );
			if ( null !== $row ) {
				$rows[] = $row;
				++$taken;
			} else {
				++$job['stats']['skipped'];
			}
		}
		$eof           = feof( $fh );
		$job['offset'] = ftell( $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return array(
			'rows' => $rows,
			'next' => $eof ? null : $job['offset'],
		);
	}

	// Row writers.

	/**
	 * Resolve the customer and (unless dry run) their rewards account.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row.
	 * @param Customer_Resolver $resolver Resolver.
	 * @param array             $profile  Columns for a new account.
	 * @return object|true|null Account row, true in dry runs, null when skipped.
	 */
	private function account_for_row( array &$job, array $row, Customer_Resolver $resolver, array $profile = array() ) {
		$customer = $resolver->resolve( $row );
		if ( ! $customer ) {
			++$job['stats']['unmatched'];
			if ( count( $job['unmatched'] ) < 500 ) {
				$job['unmatched'][] = array_intersect_key( $row, array_flip( array( 'email', 'customer_ref' ) ) );
			}
			return null;
		}
		if ( ! $customer['user_id'] && 'skip' === $job['config']['guests'] ) {
			++$job['stats']['skipped'];
			return null;
		}
		$store    = $this->rewards->store();
		$existing = $customer['user_id'] ? $store->get_account_by_user( $customer['user_id'] ) : null;
		if ( ! $existing ) {
			$existing = $store->get_account_by_email( $customer['email'] );
		}
		$counted = isset( $job['seen'][ $customer['email'] ] );
		if ( ! $counted ) {
			$job['seen'][ $customer['email'] ] = 1;
			if ( $existing ) {
				++$job['stats']['accounts_matched'];
			} else {
				++$job['stats']['accounts_created'];
			}
			if ( ! $customer['user_id'] ) {
				++$job['stats']['pending_customers'];
			}
		}
		if ( $job['dry_run'] ) {
			return $existing ? $existing : true;
		}
		if ( $existing ) {
			return $existing;
		}
		$profile['source']      = $job['source'];
		$profile['external_id'] = isset( $row['customer_ref'] ) ? Customer_Resolver::numeric_id( $row['customer_ref'] ) : '';
		$account                = $this->rewards->find_or_create_account( $customer['user_id'], $customer['email'], $profile );
		if ( is_wp_error( $account ) ) {
			$this->problem( $job, $row, $account->get_error_message() );
			return null;
		}
		return $account;
	}

	/**
	 * One customer's balances, tier and profile.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function import_balance( array &$job, array $row, Customer_Resolver $resolver ) {
		$profile = array();
		foreach ( array( 'first_name', 'last_name' ) as $k ) {
			if ( ! empty( $row[ $k ] ) ) {
				$profile[ $k ] = sanitize_text_field( $row[ $k ] );
			}
		}
		$account = $this->account_for_row( $job, $row, $resolver, $profile );
		if ( ! $account ) {
			return;
		}

		$multiplier = isset( $job['config']['multiplier'] ) ? (float) $job['config']['multiplier'] : 1.0;
		$mode       = isset( $job['config']['balance_mode'] ) && 'add' === $job['config']['balance_mode'] ? 'add' : 'replace';
		$amounts    = array();
		if ( isset( $row['points'] ) && '' !== $row['points'] ) {
			$amounts['points'] = round( self::parse_number( $row['points'] ) * $multiplier );
		}
		if ( isset( $row['credit'] ) && '' !== $row['credit'] ) {
			$amounts['credit'] = round( self::parse_number( $row['credit'] ), 2 );
		}
		$tier = ! empty( $row['tier'] ) ? sanitize_text_field( $row['tier'] ) : '';
		if ( $tier ) {
			$job['tiers'][ $tier ] = 1;
		}

		if ( $job['dry_run'] ) {
			foreach ( $amounts as $kind => $value ) {
				$job['stats'][ $kind . '_imported' ] += $value;
			}
			return;
		}

		$changed = false;
		foreach ( $amounts as $kind => $value ) {
			if ( 'add' === $mode && 0.0 === (float) $value ) {
				continue;
			}
			$args = array(
				'reason'   => 'import',
				/* translators: %s source app name */
				'note'     => sprintf( __( 'Balance imported from %s', 'thought-bulb-loyalty-rewards' ), $job['label'] ),
				'source'   => $job['source'],
				'lifetime' => false,
			);
			if ( 'add' === $mode ) {
				$args['external_id'] = 'bal:' . $kind . ':' . md5( $account->email );
				$res                 = $this->rewards->adjust( (int) $account->id, $kind, $value, $args );
			} else {
				$res = $this->rewards->set_balance( (int) $account->id, $kind, $value, $args );
			}
			if ( is_wp_error( $res ) ) {
				$this->problem( $job, $row, $res->get_error_message() );
			} elseif ( null === $res ) {
				++$job['stats']['duplicates'];
			} elseif ( false !== $res ) {
				$job['stats'][ $kind . '_imported' ] += $value;
				$changed                              = true;
			}
		}

		// Profile fields: never clobber data the customer already has here, except the tier.
		$fresh  = $this->rewards->store()->get_account( (int) $account->id );
		$update = array();
		if ( $tier && $fresh->tier !== $tier ) {
			$update['tier'] = $tier;
		}
		if ( isset( $row['points_lifetime'] ) && '' !== $row['points_lifetime'] ) {
			$lifetime = (int) round( self::parse_number( $row['points_lifetime'] ) * $multiplier );
			if ( $lifetime > (int) $fresh->points_lifetime ) {
				$update['points_lifetime'] = $lifetime;
			}
		}
		if ( ! empty( $row['referral_code'] ) && '' === $fresh->referral_code ) {
			$update['referral_code'] = self::referral_code( $row['referral_code'] );
		}
		if ( ! empty( $row['referred_by'] ) && '' === $fresh->referred_by_email && is_email( $row['referred_by'] ) ) {
			$update['referred_by_email'] = strtolower( $row['referred_by'] );
		}
		if ( ! empty( $row['birthday'] ) && empty( $fresh->birthday ) ) {
			$birthday = self::parse_birthday( $row['birthday'] );
			if ( $birthday ) {
				$update['birthday'] = $birthday;
			}
		}
		if ( ! empty( $row['status'] ) && in_array( strtolower( $row['status'] ), array( 'excluded', 'blocked', 'banned', 'opted_out', 'opted out' ), true ) ) {
			$update['status'] = 'excluded';
		}
		foreach ( array( 'first_name', 'last_name' ) as $k ) {
			if ( ! empty( $profile[ $k ] ) && '' === $fresh->$k ) {
				$update[ $k ] = $profile[ $k ];
			}
		}
		if ( $update ) {
			$this->rewards->store()->update_account( (int) $account->id, $update );
			$changed = true;
		}
		if ( ! $changed ) {
			++$job['stats']['unchanged'];
		}
	}

	/**
	 * A gift card that is really a store credit wallet (Rise.ai keeps credit in
	 * Shopify gift cards). Sets the customer's credit balance to the card balance;
	 * re-running the file at cutover updates it.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row with email + credit.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function import_card_as_credit( array &$job, array $row, Customer_Resolver $resolver ) {
		$currency = ! empty( $row['gc_currency'] ) ? strtoupper( substr( trim( $row['gc_currency'] ), 0, 3 ) ) : get_woocommerce_currency();
		if ( get_woocommerce_currency() !== $currency ) {
			/* translators: 1: card currency, 2: store currency */
			$this->problem( $job, $row, sprintf( __( 'Card is in %1$s but the store sells in %2$s.', 'thought-bulb-loyalty-rewards' ), $currency, get_woocommerce_currency() ) );
			return;
		}
		$credit = round( self::parse_number( $row['credit'] ), 2 );
		if ( $credit <= 0 ) {
			// A used-up card: nothing to bring over, unless an earlier run of this
			// import gave the customer credit that must now go back to zero.
			$customer = $resolver->resolve( $row );
			$existing = $customer ? $this->rewards->store()->get_account_by_email( $customer['email'] ) : null;
			if ( ! $existing || ( ! isset( $job['credit_totals'][ 'a:' . $existing->id ] ) && ! $this->rewards->store()->account_has_source( (int) $existing->id, $job['source'] ) ) ) {
				++$job['stats']['history_only'];
				return;
			}
		}
		$account = $this->account_for_row( $job, $row, $resolver );
		if ( ! $account ) {
			return;
		}
		// Several cards of one customer add up. Balances are written once per
		// account when the job finishes (apply_credit_totals), so re-running the
		// same file never moves a balance down and back up.
		$key                              = is_object( $account ) ? 'a:' . (int) $account->id : 'e:' . strtolower( (string) $row['email'] );
		$job['credit_totals'][ $key ]     = round( ( isset( $job['credit_totals'][ $key ] ) ? (float) $job['credit_totals'][ $key ] : 0.0 ) + $credit, 2 );
		$job['stats']['credit_imported'] += $credit;
	}

	/**
	 * Set each account's store credit to its total from this import.
	 *
	 * @param array $job Job (by ref).
	 */
	private function apply_credit_totals( array &$job ) {
		if ( $job['dry_run'] || empty( $job['credit_totals'] ) ) {
			return;
		}
		foreach ( $job['credit_totals'] as $key => $total ) {
			if ( 0 !== strpos( (string) $key, 'a:' ) ) {
				continue;
			}
			$res = $this->rewards->set_balance(
				(int) substr( $key, 2 ),
				'credit',
				(float) $total,
				array(
					'reason'   => 'import',
					/* translators: %s source app name */
					'note'     => sprintf( __( 'Store credit imported from %s', 'thought-bulb-loyalty-rewards' ), $job['label'] ),
					'source'   => $job['source'],
					'lifetime' => false,
				)
			);
			if ( is_wp_error( $res ) ) {
				$this->problem( $job, array( 'email' => $key ), $res->get_error_message() );
			} elseif ( false === $res ) {
				++$job['stats']['unchanged'];
			}
		}
		$job['credit_totals'] = array();
	}

	// Reconcile runs.

	/**
	 * Remember a row for the reconcile report (cards that could not be brought
	 * over, gift cards created from a codes file).
	 *
	 * @param array  $job    Job (by ref).
	 * @param string $bucket orphans|cards.
	 * @param array  $row    Row.
	 * @param string $reason Why / what happened.
	 */
	private function reconcile_note( array &$job, $bucket, array $row, $reason ) {
		if ( count( $job['reconcile'][ $bucket ] ) >= 5000 ) {
			return;
		}
		$job['reconcile'][ $bucket ][] = array(
			'ref'     => (string) ( $row['gc_ref'] ?? '' ),
			'last'    => strtoupper( (string) ( $row['gc_last'] ?? '' ) ),
			'balance' => round( self::parse_number( $row['gc_balance'] ?? ( $row['credit'] ?? 0 ) ), 2 ),
			'email'   => (string) ( $row['email'] ?? '' ),
			'note'    => mb_substr( sanitize_text_field( (string) ( $row['gc_note'] ?? '' ) ), 0, 120 ),
			'created' => (string) ( $row['gc_created'] ?? '' ),
			'reason'  => mb_substr( sanitize_text_field( $reason ), 0, 160 ),
		);
	}

	/**
	 * Add one part of a customer's balance at the source (a gift card they own,
	 * a store credit account…) to their target.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row: email / customer_ref, credit, currency, _part.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function collect_target( array &$job, array $row, Customer_Resolver $resolver ) {
		$currency = '';
		foreach ( array( 'currency', 'gc_currency' ) as $k ) {
			if ( ! empty( $row[ $k ] ) ) {
				$currency = strtoupper( substr( trim( (string) $row[ $k ] ), 0, 3 ) );
			}
		}
		if ( '' !== $currency && get_woocommerce_currency() !== $currency ) {
			/* translators: 1: balance currency, 2: store currency */
			$this->problem( $job, $row, sprintf( __( 'Balance is in %1$s but the store sells in %2$s.', 'thought-bulb-loyalty-rewards' ), $currency, get_woocommerce_currency() ) );
			return;
		}
		$amount = round( self::parse_number( isset( $row['credit'] ) ? $row['credit'] : 0 ), 2 );
		if ( $amount <= 0 ) {
			++$job['stats']['history_only'];
			return;
		}
		$customer = $resolver->resolve( $row );
		if ( ! $customer || ! is_email( $customer['email'] ) ) {
			++$job['stats']['orphan_cards'];
			$job['stats']['orphan_value'] = round( (float) $job['stats']['orphan_value'] + $amount, 2 );
			$this->reconcile_note( $job, 'orphans', $row, __( 'No valid customer email', 'thought-bulb-loyalty-rewards' ) );
			return;
		}
		$email = strtolower( $customer['email'] );
		if ( ! isset( $job['reconcile']['targets'][ $email ] ) ) {
			$job['reconcile']['targets'][ $email ] = array(
				'total' => 0.0,
				'user'  => 0,
				'ref'   => '',
				'parts' => array(),
			);
		}
		$t          = $job['reconcile']['targets'][ $email ];
		$t['total'] = round( $t['total'] + $amount, 2 );
		if ( ! $t['user'] && ! empty( $customer['user_id'] ) ) {
			$t['user'] = (int) $customer['user_id'];
		}
		if ( '' === $t['ref'] && ! empty( $row['customer_ref'] ) ) {
			$t['ref'] = Customer_Resolver::numeric_id( (string) $row['customer_ref'] );
		}
		if ( count( $t['parts'] ) < 25 ) {
			$label        = ! empty( $row['_part'] ) ? mb_substr( sanitize_text_field( (string) $row['_part'] ), 0, 60 ) : __( 'Balance', 'thought-bulb-loyalty-rewards' );
			$t['parts'][] = $label . ' = ' . number_format( $amount, 2, '.', '' );
		}
		$job['reconcile']['targets'][ $email ] = $t;
		$job['stats']['source_total']          = round( (float) $job['stats']['source_total'] + $amount, 2 );
	}

	/**
	 * All source rows are in: queue every account to set (customers at the
	 * source, then accounts with store credit that are no longer there).
	 *
	 * @param array $job Job.
	 */
	private function start_apply( array $job ) {
		$queue = array_map( 'strval', array_keys( $job['reconcile']['targets'] ) );
		if ( 'none' !== $job['config']['reconcile_scope'] ) {
			$known = array_flip( $queue );
			foreach ( $this->rewards->store()->accounts_with_credit( $job['config']['reconcile_scope'], $job['source'] ) as $account ) {
				if ( ! isset( $known[ strtolower( (string) $account->email ) ] ) ) {
					$queue[] = '#' . (int) $account->id;
				}
			}
		}
		$job['reconcile']['queue'] = $queue;
		$job['reconcile']['pos']   = 0;
		$job['reconcile']['seen']  = array();
		$job['reconcile']['phase'] = 'apply';
		$this->report_write(
			$job,
			array( array( 'email', 'account_id', 'action', 'before', 'source_balance', 'change', 'details' ) ),
			'w'
		);
		$this->save_job( $job );
		$this->schedule( $job['id'] );
	}

	/**
	 * Set the next slice of accounts to their source balance.
	 *
	 * @param array $job Job.
	 */
	private function apply_batch( array $job ) {
		$slice  = array_slice( $job['reconcile']['queue'], (int) $job['reconcile']['pos'], self::BATCH );
		$report = array();
		foreach ( $slice as $key ) {
			$line = $this->apply_one( $job, (string) $key );
			if ( $line ) {
				$report[] = $line;
			}
		}
		$job['reconcile']['pos'] += count( $slice );
		$this->report_write( $job, $report );
		if ( $job['reconcile']['pos'] >= count( $job['reconcile']['queue'] ) ) {
			$this->finish( $job );
		} else {
			$this->save_job( $job );
			$this->schedule( $job['id'] );
		}
	}

	/**
	 * Set one account to its source balance with a single ledger entry keyed
	 * "reconcile-<tag>-<account id>" (re-running a tag never writes twice).
	 *
	 * @param array  $job Job (by ref).
	 * @param string $key Email (customer at the source) or "#<account id>" (no longer there).
	 * @return array|null Report line.
	 */
	private function apply_one( array &$job, $key ) {
		$store = $this->rewards->store();
		$gone  = 0 === strpos( $key, '#' );
		if ( $gone ) {
			$account = $store->get_account( (int) substr( $key, 1 ) );
			if ( ! $account || isset( $job['reconcile']['seen'][ (int) $account->id ] ) ) {
				return null; // Already set through its customer's email.
			}
			$email   = strtolower( (string) $account->email );
			$target  = 0.0;
			$user    = (int) $account->user_id;
			$ref     = '';
			$details = __( 'Not at the source any more', 'thought-bulb-loyalty-rewards' );
		} else {
			$t       = $job['reconcile']['targets'][ $key ];
			$email   = $key;
			$target  = max( 0.0, round( (float) $t['total'], 2 ) );
			$user    = (int) $t['user'];
			$ref     = (string) $t['ref'];
			$details = implode( '; ', $t['parts'] );
			$account = $user ? $store->get_account_by_user( $user ) : null;
			if ( ! $account ) {
				$account = $store->get_account_by_email( $email );
			}
		}
		$line = array(
			'email'      => $email,
			'account_id' => $account ? (int) $account->id : '',
			'action'     => '',
			'before'     => $account ? round( (float) $account->credit_balance, 2 ) : 0.0,
			'target'     => $target,
			'change'     => 0.0,
			'details'    => $details,
		);

		$created = false;
		if ( $account ) {
			$job['reconcile']['seen'][ (int) $account->id ] = 1;
			++$job['stats']['accounts_matched'];
		} else {
			if ( $target <= 0 ) {
				return null;
			}
			if ( ! $user && 'skip' === $job['config']['guests'] ) {
				++$job['stats']['skipped'];
				$line['action'] = 'skipped_no_wp_account';
				return $line;
			}
			$created = true;
			++$job['stats']['accounts_created'];
			if ( ! $user ) {
				++$job['stats']['pending_customers'];
			}
			if ( ! $job['dry_run'] ) {
				$account = $this->rewards->find_or_create_account(
					$user,
					$email,
					array(
						'source'      => $job['source'],
						'external_id' => $ref,
					)
				);
				if ( is_wp_error( $account ) ) {
					$this->problem( $job, array( 'email' => $email ), $account->get_error_message() );
					$line['action'] = 'error';
					return $line;
				}
				$job['reconcile']['seen'][ (int) $account->id ] = 1;
				$line['account_id']                             = (int) $account->id;
				$line['before']                                 = round( (float) $account->credit_balance, 2 );
			}
		}

		$before                        = (float) $line['before'];
		$delta                         = round( $target - $before, 2 );
		$line['change']                = $delta;
		$job['stats']['credit_before'] = round( (float) $job['stats']['credit_before'] + $before, 2 );
		if ( abs( $delta ) < 0.005 ) {
			++$job['stats']['unchanged'];
			$line['action']               = 'unchanged';
			$job['stats']['credit_after'] = round( (float) $job['stats']['credit_after'] + $before, 2 );
			return $line;
		}

		if ( ! $job['dry_run'] ) {
			$tag = (string) $job['config']['reconcile_tag'];
			$res = $this->rewards->adjust(
				(int) $account->id,
				'credit',
				$delta,
				array(
					'reason'      => 'import',
					/* translators: 1: source name, 2: run tag */
					'note'        => sprintf( __( 'Store credit set to the %1$s balance (run %2$s)', 'thought-bulb-loyalty-rewards' ), $job['label'], $tag ),
					'source'      => $job['source'],
					'external_id' => 'reconcile-' . $tag . '-' . (int) $account->id,
					'lifetime'    => false,
				)
			);
			if ( is_wp_error( $res ) ) {
				$this->problem( $job, array( 'email' => $email ), $res->get_error_message() );
				$line['action'] = 'error';
				return $line;
			}
			if ( null === $res ) {
				++$job['stats']['duplicates'];
				$line['action']               = 'already_set_in_this_run';
				$line['change']               = 0.0;
				$job['stats']['credit_after'] = round( (float) $job['stats']['credit_after'] + $before, 2 );
				/* translators: %s run tag */
				$this->problem( $job, array( 'email' => $email ), sprintf( __( 'Already set in run “%s”; its balance changed since. Run again with a new run tag.', 'thought-bulb-loyalty-rewards' ), $tag ), false );
				return $line;
			}
		}

		if ( $created ) {
			$line['action'] = 'created';
		} elseif ( $delta > 0 ) {
			++$job['stats']['raised'];
			$line['action'] = 'raised';
		} else {
			++$job['stats']['lowered'];
			$line['action'] = $gone ? 'lowered_not_at_source' : 'lowered';
			if ( $gone ) {
				++$job['stats']['not_at_source'];
			}
		}
		$job['stats']['net_change']       = round( (float) $job['stats']['net_change'] + $delta, 2 );
		$job['stats']['credit_after']     = round( (float) $job['stats']['credit_after'] + $target, 2 );
		$job['stats']['credit_imported'] += max( 0.0, $delta );
		return $line;
	}

	/**
	 * Wrap up a reconcile run: cards that could not be brought over and gift
	 * cards created go to the end of the report; the dashboard cache is flushed
	 * (balance events were held back while the job ran).
	 *
	 * @param array $job Job (by ref).
	 */
	private function finish_reconcile( array &$job ) {
		$lines = array();
		foreach ( $job['reconcile']['cards'] as $c ) {
			$lines[] = array( $c['email'], '', 'gift_card_with_full_code', '', $c['balance'], '', self::card_label( $c ) );
		}
		foreach ( $job['reconcile']['orphans'] as $c ) {
			$lines[] = array( $c['email'], '', 'not_brought_over', '', $c['balance'], '', self::card_label( $c ) . ': ' . $c['reason'] );
		}
		$this->report_write( $job, $lines );
		$s                 = $job['stats'];
		$job['messages'][] = sprintf(
			/* translators: 1: accounts set, 2: total at the source, 3: net change */
			__( '%1$d accounts checked against %2$s of store credit at the source; net change %3$s.', 'thought-bulb-loyalty-rewards' ),
			(int) $s['accounts_matched'] + (int) $s['accounts_created'],
			number_format( (float) $s['source_total'], 2, '.', '' ),
			number_format( (float) $s['net_change'], 2, '.', '' )
		);
		if ( $s['orphan_cards'] ) {
			$job['messages'][] = sprintf(
				/* translators: 1: number of cards, 2: their value */
				__( '%1$d cards worth %2$s have no customer and no full code, so they were not brought over. They are listed in the report.', 'thought-bulb-loyalty-rewards' ),
				(int) $s['orphan_cards'],
				number_format( (float) $s['orphan_value'], 2, '.', '' )
			);
		}
		$job['reconcile']['targets'] = array(); // Kept in the report; the job option stays small.
		$job['reconcile']['seen']    = array();
		if ( ! $job['dry_run'] ) {
			\TBLR\Data\Admin_Queries::flush_activity();
		}
	}

	/**
	 * Report label for a card.
	 *
	 * @param array $c Card note.
	 * @return string
	 */
	private static function card_label( array $c ) {
		$label = __( 'Gift card', 'thought-bulb-loyalty-rewards' );
		if ( '' !== $c['last'] ) {
			$label .= ' …' . $c['last'];
		}
		if ( '' !== $c['ref'] ) {
			$label .= ' (#' . $c['ref'] . ')';
		}
		if ( '' !== $c['created'] ) {
			$label .= ' ' . substr( $c['created'], 0, 10 );
		}
		if ( '' !== $c['note'] ) {
			$label .= ' “' . $c['note'] . '”';
		}
		return $label;
	}

	/**
	 * Report file path of a reconcile job.
	 *
	 * @param array $job Job.
	 * @return string Empty when the upload dir is unavailable.
	 */
	public static function report_path( array $job ) {
		$dir = self::upload_dir();
		return is_wp_error( $dir ) ? '' : $dir . '/report-' . $job['id'] . '-' . substr( wp_hash( 'tblr-report-' . $job['id'] ), 0, 12 ) . '.csv';
	}

	/**
	 * Has the job a report file?
	 *
	 * @param array $job Job.
	 * @return bool
	 */
	public static function report_exists( array $job ) {
		$path = self::report_path( $job );
		return '' !== $path && is_readable( $path );
	}

	/**
	 * Download link of a job's report (admins only, nonce per job).
	 *
	 * @param array $job Job.
	 * @return string
	 */
	public function report_url( array $job ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=tblr_import_report&job=' . $job['id'] ), 'tblr_import_report_' . $job['id'] );
	}

	/**
	 * Append lines to a job's report.
	 *
	 * @param array   $job   Job.
	 * @param array[] $lines Lines.
	 * @param string  $mode  a (append) or w (start).
	 */
	private function report_write( array $job, array $lines, $mode = 'a' ) {
		$path = self::report_path( $job );
		if ( '' === $path || ( ! $lines && 'w' !== $mode ) ) {
			return;
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$fh = fopen( $path, 'w' === $mode ? 'w' : 'a' );
		if ( ! $fh ) {
			return;
		}
		if ( 'w' === $mode ) {
			fwrite( $fh, "\xEF\xBB\xBF" ); // UTF-8 BOM for Excel.
		}
		foreach ( $lines as $line ) {
			fputcsv( $fh, array_map( array( __CLASS__, 'csv_safe' ), array_values( $line ) ), ',', '"', '\\' );
		}
		fclose( $fh );
		// phpcs:enable
	}

	/**
	 * Stream a reconcile report (admin-post.php?action=tblr_import_report).
	 */
	public function download_report() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to download import reports.', 'thought-bulb-loyalty-rewards' ), 403 );
		}
		$id = isset( $_GET['job'] ) ? preg_replace( '/[^a-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['job'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked right below.
		check_admin_referer( 'tblr_import_report_' . $id );
		$job = $this->get_job( $id );
		if ( ! $job || ! self::report_exists( $job ) ) {
			wp_die( esc_html__( 'This report is no longer available.', 'thought-bulb-loyalty-rewards' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=reconcile-' . sanitize_file_name( $job['config']['reconcile_tag'] ?? $id ) . ( $job['dry_run'] ? '-dry-run' : '' ) . '.csv' );
		readfile( self::report_path( $job ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * Delete reconcile reports older than REPORT_DAYS (they hold customer emails).
	 */
	public static function prune_reports() {
		$dir = self::upload_dir();
		if ( is_wp_error( $dir ) ) {
			return;
		}
		foreach ( (array) glob( $dir . '/report-*.csv' ) as $file ) {
			if ( $file && filemtime( $file ) < time() - self::REPORT_DAYS * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * One historical points / credit transaction.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function import_transaction( array &$job, array $row, Customer_Resolver $resolver ) {
		$kind = isset( $row['kind'] ) ? self::normalize_kind( $row['kind'] ) : '';
		if ( ! $kind ) {
			$kind = isset( $job['config']['tx_kind'] ) && 'credit' === $job['config']['tx_kind'] ? 'credit' : 'points';
		}
		if ( ( ! isset( $row['amount'] ) || '' === $row['amount'] ) && isset( $row['points'] ) ) {
			$row['amount'] = $row['points'];
		}
		if ( ! isset( $row['amount'] ) || '' === $row['amount'] ) {
			++$job['stats']['skipped'];
			return;
		}
		$amount = self::parse_number( $row['amount'] );
		if ( 'points' === $kind ) {
			$amount = round( $amount * ( isset( $job['config']['multiplier'] ) ? (float) $job['config']['multiplier'] : 1.0 ) );
		}
		if ( 0.0 === (float) $amount ) {
			++$job['stats']['skipped'];
			return;
		}
		$date   = ! empty( $row['tx_date'] ) ? self::parse_date( $row['tx_date'] ) : '';
		$ext_id = ! empty( $row['tx_ref'] ) ? 'tx:' . sanitize_text_field( $row['tx_ref'] ) : 'txh:' . md5( wp_json_encode( array( $row['email'] ?? '', $row['customer_ref'] ?? '', $kind, $amount, $date, $row['note'] ?? '' ) ) );
		$ext_id = substr( $ext_id, 0, 191 );

		if ( $this->rewards->store()->ledger_exists( $job['source'], $ext_id ) ) {
			++$job['stats']['duplicates'];
			return;
		}
		$account = $this->account_for_row( $job, $row, $resolver );
		if ( ! $account ) {
			return;
		}
		if ( $job['dry_run'] ) {
			++$job['stats']['transactions'];
			$job['stats'][ $kind . '_imported' ] += $amount;
			return;
		}

		$note = ! empty( $row['note'] ) ? sanitize_text_field( $row['note'] ) : '';
		if ( isset( $job['config']['tx_apply'] ) && 'history' === $job['config']['tx_apply'] ) {
			// History only: shown to the customer, never changes the balance.
			$id  = $this->rewards->store()->insert_ledger(
				array(
					'account_id'    => (int) $account->id,
					'kind'          => $kind,
					'amount'        => $amount,
					'balance_after' => 0,
					'reason'        => 'history',
					'note'          => mb_substr( $note, 0, 255 ),
					'source'        => $job['source'],
					'external_id'   => $ext_id,
					'created_at'    => $date ? $date : current_time( 'mysql', true ),
				)
			);
			$res = $id ? array( 'ledger_id' => $id ) : null;
		} else {
			$res = $this->rewards->adjust(
				(int) $account->id,
				$kind,
				$amount,
				array(
					'reason'      => 'import',
					'note'        => $note,
					'source'      => $job['source'],
					'external_id' => $ext_id,
					'created_at'  => $date,
					'expires_at'  => ! empty( $row['expires_at'] ) ? self::parse_date( $row['expires_at'] ) : null,
				)
			);
		}
		if ( is_wp_error( $res ) ) {
			$this->problem( $job, $row, $res->get_error_message() );
		} elseif ( null === $res ) {
			++$job['stats']['duplicates'];
		} else {
			++$job['stats']['transactions'];
			$job['stats'][ $kind . '_imported' ] += $amount;
		}
	}

	/**
	 * One gift card.
	 *
	 * Shopify never exports full gift card codes (only the last 4 characters),
	 * so cards without a full code are re-issued with a new code that can be
	 * emailed to the customer. Cards whose full code is known (Rise.ai exports,
	 * merchant spreadsheets) keep it, so printed cards keep working.
	 *
	 * @param array             $job      Job (by ref).
	 * @param array             $row      Row.
	 * @param Customer_Resolver $resolver Resolver.
	 */
	private function import_gift_card( array &$job, array $row, Customer_Resolver $resolver ) {
		$store   = $this->rewards->store();
		$balance = isset( $row['gc_balance'] ) ? round( self::parse_number( $row['gc_balance'] ), 2 ) : 0.0;
		$initial = isset( $row['gc_initial'] ) && '' !== $row['gc_initial'] ? round( self::parse_number( $row['gc_initial'] ), 2 ) : $balance;
		$code    = isset( $row['gc_code'] ) ? Rewards_Service::normalize_code( $row['gc_code'] ) : '';
		$masked  = isset( $row['gc_code'] ) && preg_match( '/[*•x]{3,}/i', $row['gc_code'] );
		if ( $masked || strlen( $code ) < 6 ) {
			if ( ! $masked && $code && empty( $row['gc_last'] ) ) {
				$row['gc_last'] = $code;
			}
			$code = '';
		}
		$last = ! empty( $row['gc_last'] ) ? strtoupper( substr( Rewards_Service::normalize_code( $row['gc_last'] ), -4 ) ) : ( $code ? substr( $code, -4 ) : '' );
		$ref  = ! empty( $row['gc_ref'] ) ? Customer_Resolver::numeric_id( $row['gc_ref'] ) : '';
		$ref  = $ref ? $ref : ( ! empty( $row['gc_ref'] ) ? sanitize_text_field( $row['gc_ref'] ) : '' );
		$ref  = $ref ? $ref : ( $code ? 'code:' . md5( $code ) : 'row:' . md5( wp_json_encode( $row ) ) );
		$ref  = substr( $ref, 0, 180 );

		// Status.
		$status = 'active';
		if ( isset( $row['gc_status'] ) && '' !== $row['gc_status'] ) {
			$s = strtolower( trim( $row['gc_status'] ) );
			if ( in_array( $s, array( 'false', 'no', '0', 'disabled', 'deactivated', 'inactive', 'cancelled', 'canceled' ), true ) ) {
				$status = 'disabled';
			} elseif ( 'expired' === $s ) {
				$status = 'expired';
			}
		}
		$expires = ! empty( $row['gc_expires'] ) ? self::parse_date( $row['gc_expires'], true ) : '';
		if ( $expires && strtotime( $expires . ' UTC' ) < time() && 'active' === $status ) {
			$status = 'expired';
		}
		if ( 'active' === $status && $balance <= 0 ) {
			$status = 'redeemed';
		}
		// Cards imported before keep being re-synced (a card used up since the
		// last run goes to zero); new inactive cards can be left out.
		$existing = $store->get_gift_card_by_external( $job['source'], $ref );
		if ( ! $existing && 'active' !== $status && ! empty( $job['config']['skip_inactive'] ) ) {
			if ( 'redeemed' === $status ) {
				++$job['stats']['history_only'];
			} else {
				++$job['stats']['skipped'];
			}
			return;
		}

		// Currency.
		$currency = ! empty( $row['gc_currency'] ) ? strtoupper( substr( trim( $row['gc_currency'] ), 0, 3 ) ) : get_woocommerce_currency();
		if ( get_woocommerce_currency() !== $currency && empty( $job['config']['allow_currency'] ) ) {
			/* translators: 1: card currency, 2: store currency */
			$this->problem( $job, $row, sprintf( __( 'Card is in %1$s but the store sells in %2$s.', 'thought-bulb-loyalty-rewards' ), $currency, get_woocommerce_currency() ) );
			return;
		}

		// Already imported? Update the balance (final sync at cutover).
		if ( $existing ) {
			if ( abs( (float) $existing->balance - $balance ) < 0.005 && $existing->status === $status ) {
				++$job['stats']['unchanged'];
				return;
			}
			if ( ! $job['dry_run'] ) {
				$store->update_gift_card(
					(int) $existing->id,
					array(
						'balance' => $balance,
						'status'  => $status,
					)
				);
				$store->insert_ledger(
					array(
						'gift_card_id'  => (int) $existing->id,
						'kind'          => 'gift_card',
						'amount'        => $balance - (float) $existing->balance,
						'balance_after' => $balance,
						'reason'        => 'import',
						'note'          => __( 'Balance re-synced from import', 'thought-bulb-loyalty-rewards' ),
						'source'        => $job['source'],
					)
				);
			}
			++$job['stats']['gift_cards_updated'];
			$job['stats']['gift_card_value'] += $balance - (float) $existing->balance;
			return;
		}

		// Full code collides with a card from another source: keep both, re-issue this one.
		$collision = $code && $store->get_gift_card_by_code( $code );
		if ( $collision ) {
			$this->problem( $job, $row, __( 'That code already exists here, so this card gets a new code.', 'thought-bulb-loyalty-rewards' ), false );
			$code = '';
		}
		$new_code = '' === $code;

		$recipient = ! empty( $row['gc_recipient'] ) && is_email( $row['gc_recipient'] ) ? strtolower( $row['gc_recipient'] ) : '';
		$purchaser = ! empty( $row['gc_purchaser'] ) && is_email( $row['gc_purchaser'] ) ? strtolower( $row['gc_purchaser'] ) : '';
		$user_id   = 0;
		if ( $recipient ) {
			$customer = $resolver->resolve( array( 'email' => $recipient ) );
			$user_id  = $customer ? (int) $customer['user_id'] : 0;
		}

		++$job['stats']['gift_cards'];
		if ( $new_code ) {
			++$job['stats']['gift_cards_new_code'];
		}
		if ( 'active' === $status ) {
			$job['stats']['gift_card_value'] += $balance;
		}
		if ( $job['dry_run'] ) {
			return;
		}

		$id = $this->rewards->create_gift_card(
			array(
				'code'            => $code,
				'legacy_ref'      => $last ? 'last4:' . $last : '',
				'initial_value'   => $initial,
				'balance'         => $balance,
				'currency'        => $currency,
				'status'          => $status,
				'user_id'         => $user_id,
				'recipient_email' => $recipient ? $recipient : $purchaser,
				'purchaser_email' => $purchaser,
				'message'         => ! empty( $row['gc_note'] ) ? $row['gc_note'] : null,
				'expires_at'      => $expires ? $expires : null,
				'source'          => $job['source'],
				'external_id'     => $ref,
				'created_at'      => ! empty( $row['gc_created'] ) ? self::parse_date( $row['gc_created'] ) : '',
			)
		);
		if ( is_wp_error( $id ) ) {
			--$job['stats']['gift_cards'];
			$this->problem( $job, $row, $id->get_error_message() );
			return;
		}
		if ( ! $new_code ) {
			// Card keeps its code, nothing to tell the customer.
			$store->update_gift_card( (int) $id, array( 'notified_at' => current_time( 'mysql', true ) ) );
		}
	}

	/**
	 * Record a row-level problem.
	 *
	 * @param array  $job     Job (by ref).
	 * @param array  $row     Row.
	 * @param string $message Message.
	 * @param bool   $error   Count as error.
	 */
	private function problem( array &$job, array $row, $message, $error = true ) {
		if ( $error ) {
			++$job['stats']['errors'];
		}
		if ( count( $job['problems'] ) < 500 ) {
			$job['problems'][] = array(
				'row'     => (int) $job['stats']['rows'] + 1,
				'ref'     => (string) ( $row['email'] ?? $row['gc_ref'] ?? $row['gc_last'] ?? $row['customer_ref'] ?? '' ),
				'message' => $message,
			);
		}
	}

	/**
	 * Remove the uploaded file once a real import finishes (dry runs keep it for the real run).
	 *
	 * @param array $job   Job.
	 * @param bool  $force Remove even after a dry run.
	 */
	private function cleanup_file( array $job, $force = false ) {
		if ( ! empty( $job['config']['file'] ) && ( $force || empty( $job['dry_run'] ) ) ) {
			$dir = self::upload_dir();
			if ( ! is_wp_error( $dir ) ) {
				wp_delete_file( $dir . '/' . basename( $job['config']['file'] ) );
			}
		}
	}

	// Parsing helpers.

	/**
	 * Parse "1,234.50", "1.234,50", "$12", "-300 pts" into a float.
	 *
	 * @param mixed $value Value.
	 * @return float
	 */
	public static function parse_number( $value ) {
		$v = preg_replace( '/[^0-9,.\-]/', '', (string) $value );
		if ( '' === $v || '-' === $v ) {
			return 0.0;
		}
		$comma = strrpos( $v, ',' );
		$dot   = strrpos( $v, '.' );
		if ( false !== $comma && false !== $dot ) {
			// Whichever comes last is the decimal separator.
			$v = $comma > $dot ? str_replace( array( '.', ',' ), array( '', '.' ), $v ) : str_replace( ',', '', $v );
		} elseif ( false !== $comma ) {
			$v = preg_match( '/,\d{1,2}$/', $v ) ? str_replace( ',', '.', $v ) : str_replace( ',', '', $v );
		}
		return (float) $v;
	}

	/**
	 * Parse a date into MySQL UTC format.
	 *
	 * @param string $value    Value.
	 * @param bool   $end_of_day Treat a date without time as the end of that day (expiry).
	 * @return string '' when unparseable.
	 */
	public static function parse_date( $value, $end_of_day = false ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^\d{10,13}$/', $value ) ) {
			$ts = (int) ( strlen( $value ) > 10 ? substr( $value, 0, 10 ) : $value );
		} else {
			$ts = strtotime( $value );
		}
		if ( ! $ts ) {
			return '';
		}
		if ( $end_of_day && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$ts += DAY_IN_SECONDS - 1;
		}
		return gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * Birthdays come as full dates or as month/day only ("03-14", "March 14").
	 * Month/day-only values are stored with the placeholder leap year 1904.
	 *
	 * @param string $value Value.
	 * @return string Y-m-d or ''.
	 */
	public static function parse_birthday( $value ) {
		$value = trim( (string) $value );
		if ( preg_match( '/^(\d{1,2})[\/\-](\d{1,2})$/', $value, $m ) ) {
			return checkdate( (int) $m[1], (int) $m[2], 1904 ) ? sprintf( '1904-%02d-%02d', $m[1], $m[2] ) : '';
		}
		$ts = strtotime( $value );
		if ( ! $ts ) {
			return '';
		}
		$year = (int) gmdate( 'Y', $ts );
		// "March 14" parses to the current year: treat as month/day only.
		if ( ! preg_match( '/\d{4}/', $value ) ) {
			$year = 1904;
		}
		return sprintf( '%04d-%s', $year, gmdate( 'm-d', $ts ) );
	}

	/**
	 * "points", "Points earned", "store_credit" … → points|credit|''.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function normalize_kind( $value ) {
		$v = strtolower( (string) $value );
		if ( false !== strpos( $v, 'credit' ) || false !== strpos( $v, 'cash' ) ) {
			return 'credit';
		}
		if ( false !== strpos( $v, 'point' ) ) {
			return 'points';
		}
		return '';
	}

	/**
	 * Accept a referral code or a full referral URL and keep the code.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function referral_code( $value ) {
		$value = trim( (string) $value );
		if ( false !== strpos( $value, '/' ) ) {
			$path  = (string) wp_parse_url( $value, PHP_URL_PATH );
			$query = (string) wp_parse_url( $value, PHP_URL_QUERY );
			parse_str( $query, $q );
			foreach ( array( 'ref', 'referral', 'code', 'rc' ) as $k ) {
				if ( ! empty( $q[ $k ] ) && is_string( $q[ $k ] ) ) {
					return substr( sanitize_text_field( $q[ $k ] ), 0, 64 );
				}
			}
			$value = basename( rtrim( $path, '/' ) );
		}
		return substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', $value ), 0, 64 );
	}

	// Export (balances, re-importable by the CSV source).

	/**
	 * Export headers.
	 *
	 * @return string[]
	 */
	public static function export_headers() {
		return array( 'email', 'user_id', 'first_name', 'last_name', 'points_balance', 'points_lifetime', 'credit_balance', 'tier', 'referral_code', 'referred_by', 'birthday', 'status' );
	}

	/**
	 * Stream the balances export to output.
	 *
	 * @param resource $out Output handle.
	 */
	public function export_to( $out ) {
		fputcsv( $out, self::export_headers() );
		$after = 0;
		do {
			$rows = $this->rewards->store()->export_accounts( $after, 500 );
			foreach ( $rows as $r ) {
				$after = (int) $r->id;
				fputcsv(
					$out,
					array_map(
						array( __CLASS__, 'csv_safe' ),
						array( $r->email, $r->user_id, $r->first_name, $r->last_name, $r->points_balance, $r->points_lifetime, $r->credit_balance, $r->tier, $r->referral_code, $r->referred_by_email, $r->birthday, $r->status )
					)
				);
			}
		} while ( 500 === count( $rows ) ); // phpcs:ignore Squiz.PHP.DisallowSizeFunctionsInLoops -- new batch each pass.
	}

	/**
	 * Neutralise spreadsheet formula injection.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			$value = "'" . $value;
		}
		return $value;
	}
}
