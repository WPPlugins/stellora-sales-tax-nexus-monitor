<?php
/**
 * Dismissible admin notices when an unregistered state reaches a threshold.
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Threshold notices (WooCommerce screens and the WordPress dashboard).
 */
class Nexus_STR_Notices {

	const CACHE = 'nexus_str_notice_states';
	const META  = 'nexus_str_dismissed';
	const NONCE = 'nexus_str_dismiss_notice';
	const TTL   = 43200;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_notices', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_nexus_str_dismiss_notice', array( __CLASS__, 'ajax_dismiss' ) );
		add_action( 'admin_post_nexus_str_dismiss_notice', array( __CLASS__, 'link_dismiss' ) );
		add_action( 'add_option_' . Nexus_STR_Settings::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'update_option_' . Nexus_STR_Settings::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'nexus_str_data_changed', array( __CLASS__, 'flush' ) );
	}

	/**
	 * Forget cached threshold results.
	 */
	public static function flush() {
		delete_transient( self::CACHE );
	}

	/**
	 * Notice year (dismissals last for this calendar year).
	 *
	 * @return string
	 */
	public static function year() {
		return (string) current_time( 'Y' );
	}

	/**
	 * Reduce nexus status to the unregistered states at or over 100%.
	 *
	 * @param array $status Nexus_STR_Data::nexus_status().
	 * @return array<string,array>
	 */
	public static function exceeded_from_status( $status ) {
		$out = array();
		foreach ( (array) $status as $code => $row ) {
			if ( ! empty( $row['not_applicable'] ) || ! empty( $row['registered'] ) || null === $row['pct'] || (float) $row['pct'] < 100 ) {
				continue;
			}
			$out[ $code ] = array(
				'code'      => $code,
				'name'      => $row['name'],
				'sales'     => (float) $row['sales'],
				'sales_thr' => (float) $row['sales_thr'],
				'orders'    => (int) $row['orders'],
				'tx_thr'    => (int) $row['tx_thr'],
				'sales_pct' => null === $row['sales_pct'] ? null : (float) $row['sales_pct'],
				'tx_pct'    => null === $row['tx_pct'] ? null : (float) $row['tx_pct'],
				'period'    => isset( $row['range']['label'] ) ? (string) $row['range']['label'] : '',
			);
		}
		return $out;
	}

	/**
	 * Store fresh results computed elsewhere (e.g. the dashboard).
	 *
	 * @param array $status Nexus status.
	 */
	public static function store_from_status( $status ) {
		set_transient( self::CACHE, self::exceeded_from_status( $status ), self::TTL );
	}

	/**
	 * Exceeded states (cached).
	 *
	 * @return array<string,array>
	 */
	public static function exceeded_states() {
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$states = self::exceeded_from_status( Nexus_STR_Data::nexus_status() );
		set_transient( self::CACHE, $states, self::TTL );
		return $states;
	}

	/**
	 * Dismissed keys for a user ("CODE|YEAR" => timestamp).
	 *
	 * @param int $user_id User.
	 * @return array<string,int>
	 */
	public static function dismissed( $user_id ) {
		$value = get_user_option( self::META, (int) $user_id );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Whether a state notice is dismissed for a year.
	 *
	 * @param int    $user_id User.
	 * @param string $code    State.
	 * @param string $year    Year.
	 * @return bool
	 */
	public static function is_dismissed( $user_id, $code, $year = '' ) {
		$year = '' !== (string) $year ? (string) $year : self::year();
		return array_key_exists( $code . '|' . $year, self::dismissed( $user_id ) );
	}

	/**
	 * Dismiss a state's notice for a year.
	 *
	 * @param int    $user_id User.
	 * @param string $code    State code.
	 * @param string $year    Year ('' = current).
	 * @return bool
	 */
	public static function dismiss( $user_id, $code, $year = '' ) {
		$code = strtoupper( sanitize_text_field( (string) $code ) );
		if ( ! $user_id || ! Nexus_STR_States::is_valid( $code ) ) {
			return false;
		}
		$year = '' !== (string) $year ? (string) absint( $year ) : self::year();
		$list = array();
		foreach ( self::dismissed( $user_id ) as $key => $time ) {
			// Keep only dismissals of the current year so the list stays small.
			if ( '|' . $year === substr( (string) $key, -5 ) ) {
				$list[ $key ] = (int) $time;
			}
		}
		$list[ $code . '|' . $year ] = time();
		update_user_option( (int) $user_id, self::META, $list );
		return true;
	}

	/**
	 * States that should show a notice for a user.
	 *
	 * @param int $user_id User.
	 * @return array<string,array>
	 */
	public static function pending( $user_id ) {
		if ( ! $user_id || ! user_can( $user_id, Nexus_STR_Admin::CAP ) ) {
			return array();
		}
		$year = self::year();
		$out  = array();
		foreach ( self::exceeded_states() as $code => $row ) {
			if ( ! self::is_dismissed( $user_id, $code, $year ) ) {
				$out[ $code ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Notice message for a state.
	 *
	 * @param array $row Exceeded state row.
	 * @return string Plain text.
	 */
	public static function message( $row ) {
		if ( null !== $row['sales_pct'] && $row['sales_pct'] >= 100 && $row['sales_thr'] > 0 ) {
			return sprintf(
				/* translators: 1: state name, 2: sales, 3: threshold, 4: period. */
				__( 'You may have economic nexus in %1$s — %2$s of %3$s in sales (%4$s).', 'stellora-sales-tax-nexus-monitor' ),
				$row['name'],
				Nexus_STR_Admin::money_short( $row['sales'] ),
				Nexus_STR_Admin::money_short( $row['sales_thr'] ),
				$row['period']
			);
		}
		return sprintf(
			/* translators: 1: state name, 2: transactions, 3: threshold, 4: period. */
			__( 'You may have economic nexus in %1$s — %2$s of %3$s transactions (%4$s).', 'stellora-sales-tax-nexus-monitor' ),
			$row['name'],
			number_format_i18n( $row['orders'] ),
			number_format_i18n( $row['tx_thr'] ),
			$row['period']
		);
	}

	/**
	 * Whether the current admin screen shows notices.
	 *
	 * @return bool
	 */
	public static function is_notice_screen() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return false;
		}
		if ( 'dashboard' === $screen->id || false !== strpos( (string) $screen->id, Nexus_STR_Admin::SLUG ) ) {
			return true;
		}
		$ids = function_exists( 'wc_get_screen_ids' ) ? (array) wc_get_screen_ids() : array();
		return in_array( $screen->id, $ids, true ) || false !== strpos( (string) $screen->id, 'woocommerce' );
	}

	/**
	 * admin_notices callback.
	 */
	public static function render() {
		if ( ! current_user_can( Nexus_STR_Admin::CAP ) || ! self::is_notice_screen() ) {
			return;
		}
		if ( self::render_for_user( get_current_user_id() ) ) {
			self::enqueue_script();
		}
	}

	/**
	 * Load the small dismiss script (only on admin screens that print a notice).
	 */
	public static function enqueue_script() {
		wp_enqueue_script(
			'nexus-str-notice',
			NEXUS_STR_URL . 'assets/notice.js',
			array(),
			NEXUS_STR_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'nexus-str-notice',
			'nexusStrNotice',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
			)
		);
	}

	/**
	 * Print notices for a user.
	 *
	 * @param int $user_id User.
	 * @return bool Whether any notice was printed.
	 */
	public static function render_for_user( $user_id ) {
		$pending = self::pending( $user_id );
		if ( empty( $pending ) ) {
			return false;
		}
		$year = self::year();
		foreach ( $pending as $code => $row ) {
			$dismiss = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'nexus_str_dismiss_notice',
						'state'  => $code,
					),
					admin_url( 'admin-post.php' )
				),
				self::NONCE
			);
			echo '<div class="notice notice-warning is-dismissible nexus-str-threshold-notice" data-state="' . esc_attr( $code ) . '"><p><strong>' . esc_html( self::message( $row ) ) . '</strong> ';
			echo esc_html__( 'Check the state\'s rules and consider registering. This is not tax advice.', 'stellora-sales-tax-nexus-monitor' ) . '</p><p>';
			echo '<a href="' . esc_url( Nexus_STR_Admin::orders_url( $code, 'dashboard' ) ) . '">' . esc_html__( 'View counted orders', 'stellora-sales-tax-nexus-monitor' ) . '</a> | ';
			echo '<a href="' . esc_url( Nexus_STR_Admin::url( 'settings' ) ) . '">' . esc_html__( 'Mark as registered', 'stellora-sales-tax-nexus-monitor' ) . '</a> | ';
			/* translators: %s: year. */
			echo '<a href="' . esc_url( $dismiss ) . '" class="nexus-str-dismiss-link">' . esc_html( sprintf( __( 'Dismiss for %s', 'stellora-sales-tax-nexus-monitor' ), $year ) ) . '</a></p></div>';
		}
		return true;
	}

	/**
	 * AJAX dismiss (the notice's close button).
	 */
	public static function ajax_dismiss() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( Nexus_STR_Admin::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Not allowed.', 'stellora-sales-tax-nexus-monitor' ) ), 403 );
		}
		$state = isset( $_POST['state'] ) ? sanitize_text_field( wp_unslash( $_POST['state'] ) ) : '';
		if ( ! self::dismiss( get_current_user_id(), $state ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown state.', 'stellora-sales-tax-nexus-monitor' ) ), 400 );
		}
		wp_send_json_success();
	}

	/**
	 * Link dismiss (works without JavaScript).
	 */
	public static function link_dismiss() {
		$verified = isset( $_GET['_wpnonce'] ) && false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), self::NONCE );
		if ( ! $verified || ! current_user_can( Nexus_STR_Admin::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'stellora-sales-tax-nexus-monitor' ), '', array( 'response' => 403 ) );
		}
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		self::dismiss( get_current_user_id(), $state );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : Nexus_STR_Admin::url() );
		exit;
	}
}
