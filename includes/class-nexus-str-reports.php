<?php
/**
 * Sales tax summary report and CSV building.
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report helpers.
 */
class Nexus_STR_Reports {

	/**
	 * Read period request parameters (already unslashed array).
	 *
	 * @param array $src Source array (e.g. wp_unslash( $_GET )).
	 * @return array{type:string,year:int,month:int,quarter:int}
	 */
	public static function parse_period( $src ) {
		$now     = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$type    = isset( $src['period'] ) ? sanitize_key( $src['period'] ) : 'month';
		$type    = in_array( $type, array( 'month', 'quarter', 'year' ), true ) ? $type : 'month';
		$year    = isset( $src['y'] ) ? absint( $src['y'] ) : (int) gmdate( 'Y', $now );
		$month   = isset( $src['m'] ) ? absint( $src['m'] ) : (int) gmdate( 'n', $now );
		$quarter = isset( $src['q'] ) ? absint( $src['q'] ) : (int) ceil( (int) gmdate( 'n', $now ) / 3 );
		return array(
			'type'    => $type,
			'year'    => max( 2000, min( 2100, $year ? $year : (int) gmdate( 'Y', $now ) ) ),
			'month'   => max( 1, min( 12, $month ) ),
			'quarter' => max( 1, min( 4, $quarter ) ),
		);
	}

	/**
	 * Period from the current GET request (read-only report filters).
	 *
	 * @return array
	 */
	public static function period_from_request() {
		$src = array();
		foreach ( array( 'period', 'y', 'm', 'q' ) as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filters; exports verify their nonce first.
			if ( isset( $_GET[ $key ] ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$src[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		return self::parse_period( $src );
	}

	/**
	 * Range for parsed period.
	 *
	 * @param array $period Parsed period.
	 * @return array
	 */
	public static function range_for( $period ) {
		$number = 'quarter' === $period['type'] ? $period['quarter'] : $period['month'];
		return Nexus_STR_Data::period_range( $period['type'], $period['year'], $number );
	}

	/**
	 * Summary rows for a range.
	 *
	 * @param array $range Range.
	 * @return array{rows:array,totals:array}
	 */
	public static function summary( $range ) {
		$rows = Nexus_STR_Data::aggregate( $range['start'], $range['end'] );
		return array(
			'rows'   => $rows,
			'totals' => Nexus_STR_Data::totals( $rows ),
		);
	}

	/**
	 * Column definitions.
	 *
	 * @return array<string,string>
	 */
	public static function columns() {
		return array(
			'orders'       => __( 'Orders', 'stellora-sales-tax-nexus-monitor' ),
			'gross'        => __( 'Gross sales', 'stellora-sales-tax-nexus-monitor' ),
			'taxable'      => __( 'Taxable sales', 'stellora-sales-tax-nexus-monitor' ),
			'tax'          => __( 'Tax collected', 'stellora-sales-tax-nexus-monitor' ),
			'refunds'      => __( 'Refunds', 'stellora-sales-tax-nexus-monitor' ),
			'tax_refunded' => __( 'Tax refunded', 'stellora-sales-tax-nexus-monitor' ),
			'net_taxable'  => __( 'Net taxable sales', 'stellora-sales-tax-nexus-monitor' ),
			'net_tax'      => __( 'Net tax', 'stellora-sales-tax-nexus-monitor' ),
		);
	}

	/**
	 * Neutralise spreadsheet formula injection in text cells.
	 *
	 * @param mixed $value Cell.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && ! is_numeric( $value ) && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			$value = "'" . $value;
		}
		return $value;
	}

	/**
	 * CSV rows for a summary.
	 *
	 * @param array $summary Summary.
	 * @param array $range   Range.
	 * @return array<int,array>
	 */
	public static function csv_rows( $summary, $range ) {
		$columns = self::columns();
		$out     = array();
		$out[]   = array_merge( array( __( 'Period', 'stellora-sales-tax-nexus-monitor' ), __( 'State', 'stellora-sales-tax-nexus-monitor' ), __( 'State name', 'stellora-sales-tax-nexus-monitor' ) ), array_values( $columns ) );
		foreach ( $summary['rows'] as $code => $row ) {
			$line = array( $range['label'], $code, Nexus_STR_States::name( $code ) );
			foreach ( array_keys( $columns ) as $key ) {
				$line[] = 'orders' === $key ? (string) (int) $row[ $key ] : number_format( (float) $row[ $key ], 2, '.', '' );
			}
			$out[] = $line;
		}
		$line = array( $range['label'], 'TOTAL', __( 'All states', 'stellora-sales-tax-nexus-monitor' ) );
		foreach ( array_keys( $columns ) as $key ) {
			$line[] = 'orders' === $key ? (string) (int) $summary['totals'][ $key ] : number_format( (float) $summary['totals'][ $key ], 2, '.', '' );
		}
		$out[] = $line;
		return $out;
	}

	/**
	 * Encode rows as CSV text.
	 *
	 * @param array $rows Rows.
	 * @return string
	 */
	public static function to_csv( $rows ) {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		foreach ( $rows as $row ) {
			fputcsv( $handle, array_map( array( __CLASS__, 'csv_cell' ), $row ), ',', '"', '\\' );
		}
		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return (string) $csv;
	}

	/**
	 * Send a CSV download and stop.
	 *
	 * @param string $filename File name.
	 * @param string $csv      CSV text.
	 */
	public static function send_csv( $filename, $csv ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		echo "\xEF\xBB\xBF" . $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download, cells neutralised in csv_cell().
		exit;
	}
}
