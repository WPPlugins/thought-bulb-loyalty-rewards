<?php
/**
 * Minimal, streaming .xlsx reader for imports (no external library).
 *
 * Some apps export Excel workbooks instead of CSV (Rise.ai's gift card report
 * has an "Instructions" sheet followed by the data). Imports convert an
 * uploaded workbook to a CSV once, so the batched CSV pipeline stays the same.
 *
 * What it handles: shared strings (including rich text runs), inline strings,
 * numbers, booleans, formula results, empty cells and gaps between columns,
 * and dates stored as Excel serial numbers (1900 and 1904 date systems).
 * The data sheet is picked by matching its header row against the source's
 * known column names, not by position.
 *
 * Safety: needs ZipArchive and XMLReader. Macro-enabled workbooks
 * (vbaProject.bin or a macroEnabled content type) are refused, XML with a
 * DOCTYPE is refused (no entity expansion), network access is off, and the
 * uncompressed size of each part is capped against zip bombs. Parts are copied
 * to temporary files and read with XMLReader, so memory stays flat for large
 * sheets (only the shared strings table is held in memory).
 *
 * @package TBLR
 */

namespace TBLR\Import;

use WP_Error;
use XMLReader;
use ZipArchive;

defined( 'ABSPATH' ) || exit;

/**
 * Xlsx reader.
 */
class Xlsx_Reader {

	const NS_MAIN     = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
	const NS_REL      = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
	const MAX_PART    = 268435456; // 256 MB uncompressed per sheet.
	const MAX_SMALL   = 67108864;  // 64 MB for shared strings, styles, workbook.
	const MAX_COLUMNS = 500;

	/**
	 * Zip.
	 *
	 * @var ZipArchive
	 */
	private $zip;

	/**
	 * Temp files to remove.
	 *
	 * @var string[]
	 */
	private $temps = array();

	/**
	 * Shared strings.
	 *
	 * @var string[]|null
	 */
	private $shared = null;

	/**
	 * Style index => is a date format.
	 *
	 * @var bool[]|null
	 */
	private $date_styles = null;

	/**
	 * 1904 date system.
	 *
	 * @var bool
	 */
	private $date1904 = false;

	/**
	 * Can this server read .xlsx files?
	 *
	 * @return bool
	 */
	public static function supported() {
		return class_exists( 'ZipArchive' ) && class_exists( 'XMLReader' );
	}

	/**
	 * Is this file a zip (xlsx) rather than a CSV?
	 *
	 * @param string $path Path.
	 * @return bool
	 */
	public static function is_zip( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$magic = (string) fread( $fh, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return "PK\x03\x04" === $magic;
	}

	/**
	 * Open a workbook.
	 *
	 * @param string $path Path.
	 * @return Xlsx_Reader|WP_Error
	 */
	public static function open( $path ) {
		if ( ! self::supported() ) {
			return new WP_Error( 'tblr_xlsx', __( 'This server can’t read Excel files (the PHP Zip and XMLReader extensions are needed). Open the file in Excel or Google Sheets and save the data sheet as CSV.', 'thought-bulb-loyalty-rewards' ) );
		}
		$zip = new ZipArchive();
		if ( true !== $zip->open( $path ) ) {
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file could not be opened. Is it a valid .xlsx file?', 'thought-bulb-loyalty-rewards' ) );
		}
		$reader      = new self();
		$reader->zip = $zip;
		$check       = $reader->validate();
		if ( is_wp_error( $check ) ) {
			$reader->close();
			return $check;
		}
		return $reader;
	}

	/**
	 * Refuse macros, non-workbooks and oversized parts.
	 *
	 * @return true|WP_Error
	 */
	private function validate() {
		if ( false === $this->zip->locateName( 'xl/workbook.xml' ) ) {
			return new WP_Error( 'tblr_xlsx', __( 'This is not an Excel .xlsx workbook.', 'thought-bulb-loyalty-rewards' ) );
		}
		for ( $i = 0; $i < $this->zip->numFiles; $i++ ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive property.
			$stat = $this->zip->statIndex( $i );
			if ( ! $stat ) {
				continue;
			}
			if ( preg_match( '~(^|/)vbaProject\.bin$|(^|/)vbaProjectSignature\.bin$~i', $stat['name'] ) ) {
				return new WP_Error( 'tblr_xlsx_macro', __( 'Workbooks with macros can’t be imported. Save the file as a normal .xlsx workbook or as CSV.', 'thought-bulb-loyalty-rewards' ) );
			}
			if ( (int) $stat['size'] > self::MAX_PART ) {
				return new WP_Error( 'tblr_xlsx_size', __( 'The Excel file is too large to import. Split it, or save the data sheet as CSV.', 'thought-bulb-loyalty-rewards' ) );
			}
		}
		$types = $this->part( '[Content_Types].xml', self::MAX_SMALL );
		if ( is_wp_error( $types ) ) {
			return $types;
		}
		if ( false !== stripos( $types, 'macroEnabled' ) ) {
			return new WP_Error( 'tblr_xlsx_macro', __( 'Workbooks with macros can’t be imported. Save the file as a normal .xlsx workbook or as CSV.', 'thought-bulb-loyalty-rewards' ) );
		}
		return true;
	}

	/**
	 * Close and remove temporary files.
	 */
	public function close() {
		if ( $this->zip ) {
			$this->zip->close();
			$this->zip = null;
		}
		foreach ( $this->temps as $tmp ) {
			wp_delete_file( $tmp );
		}
		$this->temps = array();
	}

	/**
	 * A small XML part as a string (DOCTYPE refused).
	 *
	 * @param string $name Part name.
	 * @param int    $max  Max bytes.
	 * @return string|WP_Error '' when missing.
	 */
	private function part( $name, $max ) {
		$stat = $this->zip->statName( $name );
		if ( ! $stat ) {
			return '';
		}
		if ( (int) $stat['size'] > $max ) {
			return new WP_Error( 'tblr_xlsx_size', __( 'The Excel file is too large to import. Split it, or save the data sheet as CSV.', 'thought-bulb-loyalty-rewards' ) );
		}
		$xml = (string) $this->zip->getFromName( $name );
		if ( false !== stripos( $xml, '<!DOCTYPE' ) ) {
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file contains content that can’t be imported safely.', 'thought-bulb-loyalty-rewards' ) );
		}
		return $xml;
	}

	/**
	 * Copy a part to a temp file and open it with XMLReader.
	 *
	 * @param string $name Part name.
	 * @return XMLReader|WP_Error
	 */
	private function stream( $name ) {
		$in = $this->zip->getStream( $name );
		if ( ! $in ) {
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file is incomplete.', 'thought-bulb-loyalty-rewards' ) );
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp           = wp_tempnam( 'tblr-xlsx' );
		$this->temps[] = $tmp;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out  = fopen( $tmp, 'wb' );
		$head = (string) fread( $in, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		if ( false !== stripos( $head, '<!DOCTYPE' ) ) {
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file contains content that can’t be imported safely.', 'thought-bulb-loyalty-rewards' ) );
		}
		fwrite( $out, $head ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		$copied = stream_copy_to_stream( $in, $out, self::MAX_PART );
		fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		if ( false === $copied ) {
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file is incomplete.', 'thought-bulb-loyalty-rewards' ) );
		}
		$xml = new XMLReader();
		if ( ! $xml->open( $tmp, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE ) ) {
			return new WP_Error( 'tblr_xlsx', __( 'The Excel file is incomplete.', 'thought-bulb-loyalty-rewards' ) );
		}
		return $xml;
	}

	/**
	 * Parse a small part with SimpleXML.
	 *
	 * @param string $name Part.
	 * @return \SimpleXMLElement|null|WP_Error
	 */
	private function simple( $name ) {
		$xml = $this->part( $name, self::MAX_SMALL );
		if ( is_wp_error( $xml ) || '' === $xml ) {
			return is_wp_error( $xml ) ? $xml : null;
		}
		$prev = libxml_use_internal_errors( true );
		$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		return false === $doc ? null : $doc;
	}

	/**
	 * Sheets in workbook order.
	 *
	 * @return array[]|WP_Error [ { name, part } ]
	 */
	public function sheets() {
		$book = $this->simple( 'xl/workbook.xml' );
		$rels = $this->simple( 'xl/_rels/workbook.xml.rels' );
		if ( is_wp_error( $book ) || is_wp_error( $rels ) ) {
			return is_wp_error( $book ) ? $book : $rels;
		}
		if ( ! $book ) {
			return new WP_Error( 'tblr_xlsx', __( 'This is not an Excel .xlsx workbook.', 'thought-bulb-loyalty-rewards' ) );
		}
		$targets = array();
		foreach ( $rels ? $rels->children() : array() as $rel ) {
			$target = (string) $rel['Target'];
			$target = 0 === strpos( $target, '/' ) ? ltrim( $target, '/' ) : 'xl/' . $target;
			// Resolve "xl/../xl/worksheets/sheet1.xml" style targets.
			$parts = array();
			foreach ( explode( '/', $target ) as $seg ) {
				if ( '..' === $seg ) {
					array_pop( $parts );
				} elseif ( '' !== $seg && '.' !== $seg ) {
					$parts[] = $seg;
				}
			}
			$targets[ (string) $rel['Id'] ] = implode( '/', $parts );
		}
		$main = $book->children( self::NS_MAIN );
		if ( isset( $main->workbookPr ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
			$pr             = $main->workbookPr->attributes(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
			$this->date1904 = isset( $pr['date1904'] ) && in_array( strtolower( (string) $pr['date1904'] ), array( '1', 'true' ), true );
		}
		$sheets = array();
		if ( isset( $main->sheets ) ) {
			foreach ( $main->sheets->sheet as $sheet ) {
				$rid  = (string) $sheet->attributes( self::NS_REL )->id;
				$attr = $sheet->attributes(); // Unprefixed attributes: array access looks in the children's namespace.
				if ( isset( $targets[ $rid ] ) && false !== $this->zip->locateName( $targets[ $rid ] ) ) {
					$sheets[] = array(
						'name' => (string) $attr['name'],
						'part' => $targets[ $rid ],
					);
				}
			}
		}
		return $sheets;
	}

	/**
	 * Shared strings table.
	 *
	 * @return string[]|WP_Error
	 */
	private function shared_strings() {
		if ( null !== $this->shared ) {
			return $this->shared;
		}
		$this->shared = array();
		$stat         = $this->zip->statName( 'xl/sharedStrings.xml' );
		if ( ! $stat ) {
			return $this->shared;
		}
		if ( (int) $stat['size'] > self::MAX_SMALL ) {
			return new WP_Error( 'tblr_xlsx_size', __( 'The Excel file is too large to import. Split it, or save the data sheet as CSV.', 'thought-bulb-loyalty-rewards' ) );
		}
		$xml = $this->stream( 'xl/sharedStrings.xml' );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$text  = null;
		$depth = 0; // Inside <rPh> (phonetic hints: not part of the text).
		while ( $xml->read() ) {
			if ( XMLReader::ELEMENT === $xml->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
				if ( 'si' === $xml->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
					$text = '';
					if ( $xml->isEmptyElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
						$this->shared[] = '';
						$text           = null;
					}
				} elseif ( 'rPh' === $xml->localName && ! $xml->isEmptyElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
					++$depth;
				} elseif ( 't' === $xml->localName && null !== $text && 0 === $depth ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
					$text .= $xml->readString();
				}
			} elseif ( XMLReader::END_ELEMENT === $xml->nodeType ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
				if ( 'si' === $xml->localName && null !== $text ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
					$this->shared[] = $text;
					$text           = null;
				} elseif ( 'rPh' === $xml->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
					$depth = max( 0, $depth - 1 );
				}
			}
		}
		$xml->close();
		return $this->shared;
	}

	/**
	 * Which cell styles are dates.
	 *
	 * @return bool[]
	 */
	private function date_styles() {
		if ( null !== $this->date_styles ) {
			return $this->date_styles;
		}
		$this->date_styles = array();
		$styles            = $this->simple( 'xl/styles.xml' );
		if ( ! $styles || is_wp_error( $styles ) ) {
			return $this->date_styles;
		}
		$main   = $styles->children( self::NS_MAIN );
		$custom = array();
		if ( isset( $main->numFmts ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
			foreach ( $main->numFmts->numFmt as $fmt ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
				$attr                              = $fmt->attributes();
				$code                              = preg_replace( '/"[^"]*"|\[[^\]]*\]|\\\\./', '', (string) $attr['formatCode'] );
				$custom[ (int) $attr['numFmtId'] ] = (bool) preg_match( '/[dmyhs]/i', (string) $code );
			}
		}
		$builtin = array_flip( array( 14, 15, 16, 17, 18, 19, 20, 21, 22, 27, 30, 36, 45, 46, 47, 50, 57 ) );
		if ( isset( $main->cellXfs ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
			foreach ( $main->cellXfs->xf as $xf ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XML element.
				$id                  = (int) $xf->attributes()['numFmtId'];
				$this->date_styles[] = isset( $custom[ $id ] ) ? $custom[ $id ] : isset( $builtin[ $id ] );
			}
		}
		return $this->date_styles;
	}

	/**
	 * Excel serial date to "Y-m-d" (or "Y-m-d H:i:s" with a time part).
	 *
	 * @param float $serial Serial.
	 * @return string
	 */
	public function serial_to_date( $serial ) {
		$serial = (float) $serial;
		$epoch  = $this->date1904 ? gmmktime( 0, 0, 0, 1, 1, 1904 ) : gmmktime( 0, 0, 0, 12, 30, 1899 );
		$ts     = (int) round( $epoch + $serial * DAY_IN_SECONDS );
		return abs( $serial - floor( $serial ) ) < 1e-9 ? gmdate( 'Y-m-d', $ts ) : gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * Column index from a cell reference ("C7" → 2).
	 *
	 * @param string $ref Ref.
	 * @return int -1 when missing.
	 */
	public static function column( $ref ) {
		if ( ! preg_match( '/^([A-Z]{1,3})\d*$/i', (string) $ref, $m ) ) {
			return -1;
		}
		$n = 0;
		foreach ( str_split( strtoupper( $m[1] ) ) as $ch ) {
			$n = $n * 26 + ( ord( $ch ) - 64 );
		}
		return $n - 1;
	}

	/**
	 * Read a sheet row by row.
	 *
	 * @param string   $part     Sheet part name.
	 * @param callable $callback Called with each row (list of strings); return false to stop.
	 * @return true|WP_Error
	 */
	public function each_row( $part, callable $callback ) {
		$shared = $this->shared_strings();
		if ( is_wp_error( $shared ) ) {
			return $shared;
		}
		$dates = $this->date_styles();
		$xml   = $this->stream( $part );
		if ( is_wp_error( $xml ) ) {
			return $xml;
		}
		$row  = null;
		$cell = null;
		while ( $xml->read() ) {
			$type = $xml->nodeType; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
			$name = $xml->localName; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
			if ( XMLReader::ELEMENT === $type ) {
				if ( 'row' === $name ) {
					$row = array();
					if ( $xml->isEmptyElement && false === $callback( array() ) ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
						break;
					}
					if ( $xml->isEmptyElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
						$row = null;
					}
				} elseif ( 'c' === $name && null !== $row ) {
					$col  = self::column( (string) $xml->getAttribute( 'r' ) );
					$cell = array(
						'col'   => $col >= 0 ? $col : ( $row ? max( array_keys( $row ) ) + 1 : 0 ),
						't'     => (string) $xml->getAttribute( 't' ),
						's'     => (int) $xml->getAttribute( 's' ),
						'value' => '',
					);
					if ( $xml->isEmptyElement ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- XMLReader property.
						$cell = null;
					}
				} elseif ( null !== $cell && ( 'v' === $name || 't' === $name ) ) {
					$cell['value'] .= $xml->readString();
				}
			} elseif ( XMLReader::END_ELEMENT === $type ) {
				if ( 'c' === $name && null !== $cell ) {
					if ( $cell['col'] < self::MAX_COLUMNS ) {
						$row[ $cell['col'] ] = $this->cell_value( $cell, $shared, $dates );
					}
					$cell = null;
				} elseif ( 'row' === $name && null !== $row ) {
					$list = array();
					if ( $row ) {
						$list = array_fill( 0, max( array_keys( $row ) ) + 1, '' );
						foreach ( $row as $i => $v ) {
							$list[ $i ] = $v;
						}
					}
					$row = null;
					if ( false === $callback( $list ) ) {
						break;
					}
				}
			}
		}
		$xml->close();
		return true;
	}

	/**
	 * Cell value as a string.
	 *
	 * @param array    $cell   Cell {t, s, value}.
	 * @param string[] $shared Shared strings.
	 * @param bool[]   $dates  Date styles.
	 * @return string
	 */
	private function cell_value( array $cell, array $shared, array $dates ) {
		$raw = $cell['value'];
		switch ( $cell['t'] ) {
			case 's':
				return isset( $shared[ (int) $raw ] ) ? $shared[ (int) $raw ] : '';
			case 'inlineStr':
			case 'str':
				return $raw;
			case 'b':
				return '1' === trim( $raw ) ? 'TRUE' : 'FALSE';
			case 'e':
				return '';
			case 'd':
				return $raw; // ISO 8601 date cell.
		}
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return $raw;
		}
		if ( ! empty( $dates[ $cell['s'] ] ) ) {
			return $this->serial_to_date( (float) $raw );
		}
		// Plain number: drop float noise like 12.300000000000001.
		$num = (float) $raw;
		if ( floor( $num ) === $num && abs( $num ) < 1e15 ) {
			return (string) (int) $num === $raw ? $raw : number_format( $num, 0, '.', '' );
		}
		return rtrim( rtrim( sprintf( '%.10F', $num ), '0' ), '.' );
	}

	/**
	 * First non-empty row of a sheet.
	 *
	 * @param string $part Sheet part.
	 * @return string[]|WP_Error
	 */
	public function header( $part ) {
		$header = array();
		$seen   = 0;
		$res    = $this->each_row(
			$part,
			static function ( $row ) use ( &$header, &$seen ) {
				++$seen;
				if ( array_filter( array_map( 'trim', $row ), 'strlen' ) ) {
					$header = array_map( 'trim', $row );
					return false;
				}
				return $seen < 20;
			}
		);
		return is_wp_error( $res ) ? $res : $header;
	}

	/**
	 * Pick the data sheet: the one whose header matches the most known column
	 * names. Without a match, the first sheet with at least two headers that
	 * isn't an instructions page.
	 *
	 * @param string[] $known Known header names (lowercase).
	 * @return array|WP_Error { name, part, header, score }
	 */
	public function pick_sheet( array $known ) {
		$sheets = $this->sheets();
		if ( is_wp_error( $sheets ) ) {
			return $sheets;
		}
		$known    = array_flip( array_map( 'strtolower', $known ) );
		$best     = null;
		$fallback = null;
		foreach ( $sheets as $sheet ) {
			$header = $this->header( $sheet['part'] );
			if ( is_wp_error( $header ) ) {
				return $header;
			}
			$filled = array_filter( $header, 'strlen' );
			$score  = 0;
			foreach ( $filled as $h ) {
				$score += isset( $known[ strtolower( $h ) ] ) ? 1 : 0;
			}
			$sheet['header'] = $header;
			$sheet['score']  = $score;
			if ( $score > 0 && ( ! $best || $score > $best['score'] ) ) {
				$best = $sheet;
			}
			if ( ! $fallback && count( $filled ) >= 2 && ! preg_match( '/instruction|read\s*me|about|info|help/i', $sheet['name'] ) ) {
				$fallback = $sheet;
			}
		}
		$pick = $best ? $best : $fallback;
		if ( ! $pick ) {
			return new WP_Error( 'tblr_xlsx', __( 'No sheet in this workbook has a header row with column names.', 'thought-bulb-loyalty-rewards' ) );
		}
		return $pick;
	}

	/**
	 * Convert a workbook's data sheet to CSV.
	 *
	 * @param string   $path  Workbook.
	 * @param string   $dest  CSV to write.
	 * @param string[] $known Known header names (to pick the sheet).
	 * @return array|WP_Error { sheet, rows, sheets }
	 */
	public static function to_csv( $path, $dest, array $known = array() ) {
		$reader = self::open( $path );
		if ( is_wp_error( $reader ) ) {
			return $reader;
		}
		$sheet = $reader->pick_sheet( $known );
		if ( is_wp_error( $sheet ) ) {
			$reader->close();
			return $sheet;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = fopen( $dest, 'wb' );
		if ( ! $out ) {
			$reader->close();
			return new WP_Error( 'tblr_xlsx', __( 'Could not save the converted file.', 'thought-bulb-loyalty-rewards' ) );
		}
		$width   = count( $sheet['header'] );
		$rows    = 0;
		$started = false;
		$res     = $reader->each_row(
			$sheet['part'],
			static function ( $row ) use ( $out, &$width, &$rows, &$started ) {
				$filled = array_filter( array_map( 'trim', $row ), 'strlen' );
				if ( ! $started ) {
					if ( ! $filled ) {
						return true; // Blank rows above the header.
					}
					$started = true;
					$width   = count( $row );
					fputcsv( $out, array_map( 'trim', $row ), ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
					return true;
				}
				if ( ! $filled ) {
					return true;
				}
				$row = array_slice( array_pad( $row, $width, '' ), 0, max( $width, count( $row ) ) );
				fputcsv( $out, $row, ',', '"', '\\' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
				++$rows;
				return true;
			}
		);
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$names = wp_list_pluck( (array) $reader->sheets(), 'name' );
		$reader->close();
		if ( is_wp_error( $res ) ) {
			wp_delete_file( $dest );
			return $res;
		}
		return array(
			'sheet'  => $sheet['name'],
			'rows'   => $rows,
			'sheets' => $names,
		);
	}
}
