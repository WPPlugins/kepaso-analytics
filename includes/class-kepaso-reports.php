<?php
/**
 * RFC-4180 CSV Export Handler for Kepaso Analytics.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Kepaso_Reports
 */
class Kepaso_Reports {

	/**
	 * Register CSV export admin_post action.
	 */
	public static function init() {
		add_action( 'admin_post_kepaso_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	/**
	 * Format a single RFC-4180 CSV row without filesystem calls.
	 *
	 * @param array<int, scalar> $fields Row values.
	 * @return string
	 */
	private static function csv_row( $fields ) {
		$escaped = array();
		foreach ( $fields as $val ) {
			$str = (string) $val;
			if ( false !== strpbrk( $str, ",\"\r\n" ) ) {
				$str = '"' . str_replace( '"', '""', $str ) . '"';
			}
			$escaped[] = $str;
		}
		return implode( ',', $escaped ) . "\r\n";
	}

	/**
	 * Build CSV string from analytics payload.
	 *
	 * @param array<string, mixed> $data Analytics payload.
	 * @return string
	 */
	public static function build_csv_string( $data ) {
		$k   = $data['kpi'];
		$csv = '';

		$csv .= self::csv_row(
			array(
				'Kepaso Analytics Report',
				(string) $data['bounds']['label'],
				'Generated UTC: ' . gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$csv .= self::csv_row(
			array(
				'Page Impressions',
				'Unique Visitors',
				'Frequency',
				'Verified Views (MRC)',
				'Viewability %',
				'Valid Clicks',
				'vCTR %',
				'Avg Dwell (s)',
				'Filtered Bots',
			)
		);
		$csv .= self::csv_row(
			array(
				$k['loads'],
				$k['unique_views'],
				$k['frequency'],
				$k['viewable_views'],
				$k['viewability_pct'],
				$k['valid_clicks'],
				$k['vctr_pct'],
				$k['avg_view_sec'],
				$k['bot_views'],
			)
		);
		$csv .= "\r\n";
		$csv .= self::csv_row( array( 'Date', 'Page Impressions', 'Verified Views', 'Valid Clicks' ) );

		foreach ( (array) $data['series'] as $pt ) {
			$csv .= self::csv_row(
				array(
					$pt['bucket'],
					$pt['loads'],
					$pt['viewable'],
					$pt['clicks'],
				)
			);
		}

		return $csv;
	}

	/**
	 * Handle authenticated CSV download request across any date window or custom bounds.
	 */
	public static function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export reports.', 'kepaso-analytics' ) );
		}

		check_admin_referer( 'kepaso_report_action' );

		$allowed_ranges = array( '7d', '14d', '30d', '90d', '365d', 'all', 'custom' );
		$range          = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '7d';
		if ( ! in_array( $range, $allowed_ranges, true ) ) {
			$range = '7d';
		}

		$placement_id = isset( $_GET['placement_id'] ) ? absint( wp_unslash( $_GET['placement_id'] ) ) : 0;
		$start_date   = isset( $_GET['start_date'] ) ? sanitize_text_field( wp_unslash( $_GET['start_date'] ) ) : '';
		$end_date     = isset( $_GET['end_date'] ) ? sanitize_text_field( wp_unslash( $_GET['end_date'] ) ) : '';

		$data     = Kepaso_DB::get_analytics( $placement_id, $range, $start_date, $end_date );
		$filename = 'kepaso-analytics-' . $data['bounds']['range'] . '-' . gmdate( 'Ymd' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		echo self::build_csv_string( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- RFC-4180 CSV download stream.
		exit;
	}
}
