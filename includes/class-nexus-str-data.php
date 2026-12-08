<?php
/**
 * Order aggregation (HPOS compatible, wc_get_orders only).
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aggregates stored WooCommerce orders per US state.
 */
class Nexus_STR_Data {

	/**
	 * Warning level in percent.
	 */
	const WARNING_PCT = 70;

	/**
	 * Reconciliation figures collected during the last aggregation walks.
	 *
	 * @var array<string,array>
	 */
	private static $reconcile_memo = array();

	/**
	 * Empty figures row.
	 *
	 * @return array<string,float|int>
	 */
	public static function empty_row() {
		return array(
			'orders'                   => 0,
			'gross'                    => 0.0,
			'taxable'                  => 0.0,
			'tax'                      => 0.0,
			'refunds'                  => 0.0,
			'tax_refunded'             => 0.0,
			'refunded_taxable'         => 0.0,
			'net_sales'                => 0.0,
			'net_taxable'              => 0.0,
			'net_tax'                  => 0.0,
			'shipping'                 => 0.0,
			'shipping_refunded'        => 0.0,
			'exempt_orders'            => 0,
			'exempt_gross'             => 0.0,
			'exempt_net'               => 0.0,
			'exempt_shipping'          => 0.0,
			'exempt_shipping_refunded' => 0.0,
		);
	}

	/**
	 * Keys of a figures row holding counts (integers).
	 *
	 * @return string[]
	 */
	public static function count_keys() {
		return array( 'orders', 'exempt_orders' );
	}

	/**
	 * Whether an order collected no tax at all (treated as exempt).
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_zero_tax( $order ) {
		return abs( (float) $order->get_total_tax() ) < 0.005;
	}

	/**
	 * Build a date range for a report period.
	 *
	 * @param string $type   month|quarter|year.
	 * @param int    $year   Year.
	 * @param int    $number Month (1-12) or quarter (1-4).
	 * @return array{start:int,end:int,key:string,label:string}
	 */
	public static function period_range( $type, $year, $number = 1 ) {
		$tz   = wp_timezone();
		$year = max( 2000, min( 2100, (int) $year ) );
		if ( 'quarter' === $type ) {
			$number      = max( 1, min( 4, (int) $number ) );
			$start_month = ( $number - 1 ) * 3 + 1;
			$start       = new DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', $year, $start_month ), $tz );
			$end         = $start->modify( '+3 months' );
			/* translators: 1: quarter number, 2: year. */
			$label = sprintf( __( 'Q%1$d %2$d', 'stellora-sales-tax-nexus-monitor' ), $number, $year );
			$key   = sprintf( 'q-%04d-%d', $year, $number );
		} elseif ( 'year' === $type ) {
			$start = new DateTimeImmutable( sprintf( '%04d-01-01 00:00:00', $year ), $tz );
			$end   = $start->modify( '+1 year' );
			$label = (string) $year;
			$key   = sprintf( 'y-%04d', $year );
		} else {
			$number = max( 1, min( 12, (int) $number ) );
			$start  = new DateTimeImmutable( sprintf( '%04d-%02d-01 00:00:00', $year, $number ), $tz );
			$end    = $start->modify( '+1 month' );
			$label  = wp_date( 'F Y', $start->getTimestamp() );
			$key    = sprintf( 'm-%04d-%02d', $year, $number );
		}
		return array(
			'start' => $start->getTimestamp(),
			'end'   => $end->getTimestamp() - 1,
			'key'   => $key,
			'label' => $label,
		);
	}

	/**
	 * Current calendar year to date (default nexus measurement period).
	 *
	 * @return array{start:int,end:int,key:string,label:string}
	 */
	public static function calendar_year_range() {
		$year  = (int) current_time( 'Y' );
		$range = self::period_range( 'year', $year );
		/* translators: %d: year. */
		$range['label'] = sprintf( __( 'Calendar year %d', 'stellora-sales-tax-nexus-monitor' ), $year );
		$range['key']   = 'calendar-' . $year;
		return $range;
	}

	/**
	 * Resolve the US state code of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string State code or ''.
	 */
	public static function order_state( $order ) {
		$country = $order->get_shipping_country();
		$state   = $order->get_shipping_state();
		if ( '' === (string) $country && '' === (string) $state ) {
			$country = $order->get_billing_country();
			$state   = $order->get_billing_state();
		}
		if ( 'US' !== strtoupper( (string) $country ) ) {
			return '';
		}
		$state = strtoupper( trim( (string) $state ) );
		return Nexus_STR_States::is_valid( $state ) ? $state : '';
	}

	/**
	 * Figures for a single order.
	 *
	 * @param WC_Order $order Order.
	 * @return array<string,float|int>
	 */
	public static function order_figures( $order ) {
		$row           = self::empty_row();
		$total         = (float) $order->get_total();
		$tax           = (float) $order->get_total_tax();
		$row['orders'] = 1;
		$row['gross']  = $total - $tax;
		$row['tax']    = $tax;

		foreach ( $order->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
			if ( abs( (float) $item->get_total_tax() ) > 0 ) {
				$row['taxable'] += (float) $item->get_total();
			}
		}

		$row['shipping'] = (float) $order->get_shipping_total();

		$row['refunds']      = (float) $order->get_total_refunded();
		$row['tax_refunded'] = (float) $order->get_total_tax_refunded();
		foreach ( $order->get_refunds() as $refund ) {
			foreach ( $refund->get_items( array( 'line_item', 'shipping', 'fee' ) ) as $item ) {
				if ( abs( (float) $item->get_total_tax() ) > 0 ) {
					$row['refunded_taxable'] += abs( (float) $item->get_total() );
				}
				if ( 'shipping' === $item->get_type() ) {
					$row['shipping_refunded'] += abs( (float) $item->get_total() );
				}
			}
		}

		$row['net_sales']   = $row['gross'] - ( $row['refunds'] - $row['tax_refunded'] );
		$row['net_taxable'] = max( 0.0, $row['taxable'] - $row['refunded_taxable'] );
		$row['net_tax']     = $row['tax'] - $row['tax_refunded'];

		if ( self::is_zero_tax( $order ) ) {
			$row['exempt_orders']            = 1;
			$row['exempt_gross']             = $row['gross'];
			$row['exempt_net']               = $row['net_sales'];
			$row['exempt_shipping']          = $row['shipping'];
			$row['exempt_shipping_refunded'] = $row['shipping_refunded'];
		}
		return $row;
	}

	/**
	 * Sales amount and transaction count that count toward a nexus threshold,
	 * according to the basis options in the settings.
	 *
	 * @param array $row      Figures row (state aggregate or single order).
	 * @param array $settings Settings (Nexus_STR_Settings::get()).
	 * @return array{sales:float,orders:int}
	 */
	public static function basis_figures( $row, $settings ) {
		$row       = wp_parse_args( is_array( $row ) ? $row : array(), self::empty_row() );
		$net       = isset( $settings['basis'] ) && 'net' === $settings['basis'];
		$with_ship = ! isset( $settings['include_shipping'] ) || ! empty( $settings['include_shipping'] );
		$no_exempt = ! empty( $settings['exclude_exempt'] );

		$sales  = $net ? (float) $row['net_sales'] : (float) $row['gross'];
		$orders = (int) $row['orders'];
		if ( ! $with_ship ) {
			$sales -= $net ? (float) $row['shipping'] - (float) $row['shipping_refunded'] : (float) $row['shipping'];
		}
		if ( $no_exempt ) {
			$exempt = $net ? (float) $row['exempt_net'] : (float) $row['exempt_gross'];
			if ( ! $with_ship ) {
				// Shipping of exempt orders was already removed above.
				$exempt -= $net ? (float) $row['exempt_shipping'] - (float) $row['exempt_shipping_refunded'] : (float) $row['exempt_shipping'];
			}
			$sales  -= $exempt;
			$orders -= (int) $row['exempt_orders'];
		}
		return array(
			'sales'  => round( $sales, 2 ),
			'orders' => max( 0, $orders ),
		);
	}

	/**
	 * Measurement range used on the nexus dashboard for a state.
	 *
	 * @param string     $code    State code.
	 * @param array|null $default Default range (calendar year to date).
	 * @return array
	 */
	public static function measurement_range( $code, $default = null ) {
		$default = $default ? $default : self::calendar_year_range();
		$range   = apply_filters( 'nexus_str_measurement_range', $default, $code );
		if ( ! is_array( $range ) || ! isset( $range['start'], $range['end'], $range['key'] ) ) {
			$range = $default;
		}
		return $range;
	}

	/**
	 * Walk all counted orders in a range in batches.
	 *
	 * @param int      $start    Start timestamp.
	 * @param int      $end      End timestamp.
	 * @param callable $callback Receives WC_Order.
	 * @param string[] $statuses Statuses (null = settings).
	 */
	public static function each_order( $start, $end, $callback, $statuses = null ) {
		if ( null === $statuses ) {
			$settings = Nexus_STR_Settings::get();
			$statuses = $settings['statuses'];
		}
		$batch = max( 20, (int) apply_filters( 'nexus_str_batch_size', 100 ) );
		$page  = 1;
		do {
			$orders = wc_get_orders(
				array(
					'type'         => 'shop_order',
					'status'       => $statuses,
					'date_created' => (int) $start . '...' . (int) $end,
					'limit'        => $batch,
					'page'         => $page,
					'orderby'      => 'ID',
					'order'        => 'ASC',
					'return'       => 'objects',
				)
			);
			foreach ( $orders as $order ) {
				if ( $order instanceof WC_Order ) {
					call_user_func( $callback, $order );
				}
			}
			$count = count( $orders );
			unset( $orders );
			++$page;
		} while ( $count === $batch );
	}

	/**
	 * Aggregate orders per state for a range.
	 *
	 * @param int      $start    Start timestamp.
	 * @param int      $end      End timestamp.
	 * @param string[] $statuses Statuses (null = settings).
	 * @return array<string,array> state => figures.
	 */
	public static function aggregate( $start, $end, $statuses = null ) {
		if ( null === $statuses ) {
			$settings = Nexus_STR_Settings::get();
			$statuses = $settings['statuses'];
		}
		$args = array(
			'start'    => (int) $start,
			'end'      => (int) $end,
			'statuses' => array_values( (array) $statuses ),
		);

		$pre = apply_filters( 'nexus_str_pre_aggregate', null, $args );
		if ( is_array( $pre ) ) {
			return $pre;
		}

		$result    = array();
		$reconcile = self::empty_reconcile();
		self::each_order(
			$args['start'],
			$args['end'],
			function ( $order ) use ( &$result, &$reconcile ) {
				$state = Nexus_STR_Data::order_state( $order );
				Nexus_STR_Data::add_to_reconcile( $reconcile, $order, $state );
				if ( '' === $state ) {
					return;
				}
				if ( ! isset( $result[ $state ] ) ) {
					$result[ $state ] = Nexus_STR_Data::empty_row();
				}
				foreach ( Nexus_STR_Data::order_figures( $order ) as $key => $value ) {
					$result[ $state ][ $key ] += $value;
				}
			},
			$args['statuses']
		);

		$counts = self::count_keys();
		foreach ( $result as $state => $row ) {
			foreach ( $row as $key => $value ) {
				$result[ $state ][ $key ] = in_array( $key, $counts, true ) ? (int) $value : round( (float) $value, 2 );
			}
		}
		ksort( $result );

		$reconcile = self::finish_reconcile( $reconcile );
		self::$reconcile_memo[ self::args_key( $args ) ] = $reconcile;
		do_action( 'nexus_str_reconciled', $reconcile, $args );

		do_action( 'nexus_str_aggregated', $result, $args );
		return $result;
	}

	/**
	 * Stable key for aggregation arguments.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private static function args_key( $args ) {
		return md5( (string) wp_json_encode( $args ) );
	}

	/**
	 * Empty reconciliation figures.
	 *
	 * @return array<string,float|int>
	 */
	public static function empty_reconcile() {
		return array(
			'all_orders'        => 0,
			'all_gross'         => 0.0,
			'counted_orders'    => 0,
			'counted_gross'     => 0.0,
			'unassigned_orders' => 0,
			'unassigned_gross'  => 0.0,
		);
	}

	/**
	 * Add one order to reconciliation figures.
	 *
	 * @param array    $reconcile Figures (by reference).
	 * @param WC_Order $order     Order.
	 * @param string   $state     Resolved state ('' when not counted).
	 */
	public static function add_to_reconcile( &$reconcile, $order, $state ) {
		$gross = (float) $order->get_total() - (float) $order->get_total_tax();
		++$reconcile['all_orders'];
		$reconcile['all_gross'] += $gross;
		if ( '' !== $state ) {
			++$reconcile['counted_orders'];
			$reconcile['counted_gross'] += $gross;
		}
	}

	/**
	 * Round and derive reconciliation figures.
	 *
	 * @param array $reconcile Figures.
	 * @return array
	 */
	private static function finish_reconcile( $reconcile ) {
		$reconcile['unassigned_orders'] = (int) $reconcile['all_orders'] - (int) $reconcile['counted_orders'];
		$reconcile['unassigned_gross']  = round( (float) $reconcile['all_gross'] - (float) $reconcile['counted_gross'], 2 );
		$reconcile['all_gross']         = round( (float) $reconcile['all_gross'], 2 );
		$reconcile['counted_gross']     = round( (float) $reconcile['counted_gross'], 2 );
		$reconcile['all_orders']        = (int) $reconcile['all_orders'];
		$reconcile['counted_orders']    = (int) $reconcile['counted_orders'];
		return $reconcile;
	}

	/**
	 * Reconciliation for a range: orders counted in a US state versus all
	 * orders with the counted statuses. Reuses the figures of an aggregation
	 * run in the same request; otherwise walks the orders in batches.
	 *
	 * @param int      $start    Start timestamp.
	 * @param int      $end      End timestamp.
	 * @param string[] $statuses Statuses (null = settings).
	 * @return array
	 */
	public static function reconcile( $start, $end, $statuses = null ) {
		if ( null === $statuses ) {
			$settings = Nexus_STR_Settings::get();
			$statuses = $settings['statuses'];
		}
		$args = array(
			'start'    => (int) $start,
			'end'      => (int) $end,
			'statuses' => array_values( (array) $statuses ),
		);
		$key = self::args_key( $args );
		if ( isset( self::$reconcile_memo[ $key ] ) ) {
			return self::$reconcile_memo[ $key ];
		}
		$pre = apply_filters( 'nexus_str_pre_reconcile', null, $args );
		if ( is_array( $pre ) ) {
			return wp_parse_args( $pre, self::empty_reconcile() );
		}

		$reconcile = self::empty_reconcile();
		self::each_order(
			$args['start'],
			$args['end'],
			function ( $order ) use ( &$reconcile ) {
				Nexus_STR_Data::add_to_reconcile( $reconcile, $order, Nexus_STR_Data::order_state( $order ) );
			},
			$args['statuses']
		);
		$reconcile                    = self::finish_reconcile( $reconcile );
		self::$reconcile_memo[ $key ] = $reconcile;
		do_action( 'nexus_str_reconciled', $reconcile, $args );
		return $reconcile;
	}

	/**
	 * Orders counted for one state and range, paginated. Orders are read in
	 * batches; only the requested page is kept in memory.
	 *
	 * @param string $code  State code.
	 * @param int    $start Start timestamp.
	 * @param int    $end   End timestamp.
	 * @param array  $args  page, per_page, exclude_exempt, statuses.
	 * @return array{total:int,page:int,per_page:int,pages:int,rows:array,sum:array}
	 */
	public static function state_orders( $code, $start, $end, $args = array() ) {
		$args     = wp_parse_args(
			$args,
			array(
				'page'           => 1,
				'per_page'       => 50,
				'exclude_exempt' => false,
				'statuses'       => null,
			)
		);
		$per_page = max( 1, min( 500, (int) $args['per_page'] ) );
		$page     = max( 1, (int) $args['page'] );
		$offset   = ( $page - 1 ) * $per_page;
		$out      = array(
			'total'    => 0,
			'page'     => $page,
			'per_page' => $per_page,
			'pages'    => 1,
			'rows'     => array(),
			'sum'      => array(
				'gross' => 0.0,
				'tax'   => 0.0,
			),
		);
		if ( ! Nexus_STR_States::is_valid( $code ) ) {
			return $out;
		}
		$exclude = ! empty( $args['exclude_exempt'] );

		self::each_order(
			$start,
			$end,
			function ( $order ) use ( &$out, $code, $exclude, $offset, $per_page ) {
				if ( Nexus_STR_Data::order_state( $order ) !== $code ) {
					return;
				}
				if ( $exclude && Nexus_STR_Data::is_zero_tax( $order ) ) {
					return;
				}
				$tax   = (float) $order->get_total_tax();
				$gross = (float) $order->get_total() - $tax;
				$index = $out['total'];
				++$out['total'];
				$out['sum']['gross'] += $gross;
				$out['sum']['tax']   += $tax;
				if ( $index >= $offset && $index < $offset + $per_page ) {
					$created       = $order->get_date_created();
					$out['rows'][] = array(
						'id'       => $order->get_id(),
						'number'   => (string) $order->get_order_number(),
						'date'     => $created ? $created->getTimestamp() : 0,
						'status'   => $order->get_status(),
						'gross'    => round( $gross, 2 ),
						'tax'      => round( $tax, 2 ),
						'refunds'  => round( (float) $order->get_total_refunded(), 2 ),
						'edit_url' => $order->get_edit_order_url(),
					);
				}
			},
			$args['statuses']
		);
		$out['sum']['gross'] = round( $out['sum']['gross'], 2 );
		$out['sum']['tax']   = round( $out['sum']['tax'], 2 );
		$out['pages']        = max( 1, (int) ceil( $out['total'] / $per_page ) );
		return $out;
	}

	/**
	 * Totals across states.
	 *
	 * @param array $rows state => figures.
	 * @return array
	 */
	public static function totals( $rows ) {
		$total = self::empty_row();
		foreach ( $rows as $row ) {
			foreach ( $total as $key => $value ) {
				$total[ $key ] += isset( $row[ $key ] ) ? $row[ $key ] : 0;
			}
		}
		return $total;
	}

	/**
	 * States where both the sales and the transaction test must be met.
	 *
	 * @return string[]
	 */
	public static function both_tests_states() {
		return (array) apply_filters( 'nexus_str_both_tests_states', array( 'NY', 'CT' ) );
	}

	/**
	 * Status level for a percentage.
	 *
	 * @param float|null $pct Percentage or null when no threshold.
	 * @return string none|ok|warning|exceeded
	 */
	public static function level( $pct ) {
		if ( null === $pct ) {
			return 'none';
		}
		if ( $pct >= 100 ) {
			return 'exceeded';
		}
		if ( $pct >= self::WARNING_PCT ) {
			return 'warning';
		}
		return 'ok';
	}

	/**
	 * Nexus status for all states.
	 *
	 * @return array<string,array> code => status data.
	 */
	public static function nexus_status() {
		$settings = Nexus_STR_Settings::get();
		$default  = self::calendar_year_range();
		$ranges   = array();
		$by_state = array();
		foreach ( array_keys( Nexus_STR_States::all() ) as $code ) {
			$range                   = self::measurement_range( $code, $default );
			$ranges[ $range['key'] ] = $range;
			$by_state[ $code ]       = $range['key'];
		}

		$data = array();
		foreach ( $ranges as $key => $range ) {
			$data[ $key ] = self::aggregate( $range['start'], $range['end'], $settings['statuses'] );
		}

		$out = array();
		foreach ( Nexus_STR_States::all() as $code => $name ) {
			$range  = $ranges[ $by_state[ $code ] ];
			$row    = isset( $data[ $range['key'] ][ $code ] ) ? $data[ $range['key'] ][ $code ] : self::empty_row();
			$fig    = self::basis_figures( $row, $settings );
			$extra  = apply_filters(
				'nexus_str_extra_sales',
				array(
					'sales'  => 0.0,
					'orders' => 0,
				),
				$code,
				$range,
				$settings
			);
			$x_sale = is_array( $extra ) && isset( $extra['sales'] ) ? (float) $extra['sales'] : 0.0;
			$x_ord  = is_array( $extra ) && isset( $extra['orders'] ) ? (int) $extra['orders'] : 0;
			$sales  = $fig['sales'] + $x_sale;
			$orders = $fig['orders'] + $x_ord;
			$thr    = $settings['thresholds'][ $code ];
			$s_thr  = '' !== (string) $thr['sales'] ? (float) $thr['sales'] : 0.0;
			$t_thr  = '' !== (string) $thr['transactions'] ? (int) $thr['transactions'] : 0;
			$s_pct  = $s_thr > 0 ? ( $sales / $s_thr ) * 100 : null;
			$t_pct  = $t_thr > 0 ? ( $orders / $t_thr ) * 100 : null;
			if ( null === $s_pct && null === $t_pct ) {
				$pct = null;
			} elseif ( null !== $s_pct && null !== $t_pct && in_array( $code, self::both_tests_states(), true ) ) {
				// Both tests must be met (e.g. New York, Connecticut): progress is the lower of the two.
				$pct = min( $s_pct, $t_pct );
			} else {
				$pct = max( (float) $s_pct, (float) $t_pct );
			}
			$no_tax = Nexus_STR_States::is_no_tax( $code );

			$out[ $code ] = array(
				'code'          => $code,
				'name'          => $name,
				'range'         => $range,
				'sales'         => round( $sales, 2 ),
				'orders'        => (int) $orders,
				'extra_sales'   => round( $x_sale, 2 ),
				'extra_orders'  => $x_ord,
				'sales_thr'     => $s_thr,
				'tx_thr'        => $t_thr,
				'sales_pct'     => $s_pct,
				'tx_pct'        => $t_pct,
				'pct'           => $no_tax ? null : $pct,
				'level'         => $no_tax ? 'na' : self::level( $pct ),
				'registered'    => in_array( $code, $settings['registered'], true ),
				'not_applicable' => $no_tax,
			);
		}
		return $out;
	}
}
