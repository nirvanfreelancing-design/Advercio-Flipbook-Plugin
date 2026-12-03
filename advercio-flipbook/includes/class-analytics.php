<?php
/**
 * Lightweight, privacy-friendly analytics (daily aggregated counters, no
 * personal data stored).
 *
 * @package Advercio\Flipbook
 */

namespace Advercio\Flipbook;

defined( 'ABSPATH' ) || exit;

/**
 * Analytics.
 */
final class Analytics {

	const METRICS = array( 'view', 'page', 'download', 'print', 'share', 'fullscreen', 'search' );

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'afb_stats';
	}

	/**
	 * Create/upgrade table.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$table   = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			flipbook_id bigint(20) unsigned NOT NULL,
			stat_date date NOT NULL,
			metric varchar(20) NOT NULL,
			value bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY fb_day_metric (flipbook_id,stat_date,metric),
			KEY stat_date (stat_date)
			) {$charset};"
		);
		update_option( 'advercio_flipbook_db', '1', false );
	}

	/**
	 * Increment a counter.
	 *
	 * @param int    $flipbook_id ID.
	 * @param string $metric      Metric.
	 * @param int    $by          Increment.
	 * @return bool
	 */
	public static function record( int $flipbook_id, string $metric, int $by = 1 ): bool {
		global $wpdb;
		if ( ! in_array( $metric, self::METRICS, true ) || $flipbook_id <= 0 || $by <= 0 || ! Settings::get( 'analytics' ) ) {
			return false;
		}
		$table = self::table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$result = $wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (flipbook_id, stat_date, metric, value) VALUES (%d, %s, %s, %d) ON DUPLICATE KEY UPDATE value = value + %d", $flipbook_id, current_time( 'Y-m-d' ), $metric, $by, $by ) );
		return false !== $result;
	}

	/**
	 * Totals per metric for a period (optionally one flipbook).
	 *
	 * @param int $days        Days back.
	 * @param int $flipbook_id 0 for all.
	 * @return array<string,int>
	 */
	public static function totals( int $days = 30, int $flipbook_id = 0 ): array {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS );
		if ( $flipbook_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(value) AS total FROM {$table} WHERE stat_date >= %s AND flipbook_id = %d GROUP BY metric", $since, $flipbook_id ), ARRAY_A );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT metric, SUM(value) AS total FROM {$table} WHERE stat_date >= %s GROUP BY metric", $since ), ARRAY_A );
		}
		$out = array_fill_keys( self::METRICS, 0 );
		foreach ( (array) $rows as $row ) {
			$out[ $row['metric'] ] = (int) $row['total'];
		}
		return $out;
	}

	/**
	 * Daily series for one metric.
	 *
	 * @param string $metric      Metric.
	 * @param int    $days        Days.
	 * @param int    $flipbook_id 0 = all.
	 * @return array<string,int> date => value, continuous.
	 */
	public static function series( string $metric, int $days = 30, int $flipbook_id = 0 ): array {
		global $wpdb;
		$table = self::table();
		$days  = max( 1, min( 365, $days ) );
		$end   = strtotime( current_time( 'Y-m-d' ) );
		$since = gmdate( 'Y-m-d', $end - ( $days - 1 ) * DAY_IN_SECONDS );
		$sql   = "SELECT stat_date, SUM(value) AS total FROM {$table} WHERE metric = %s AND stat_date >= %s";
		$args  = array( $metric, $since );
		if ( $flipbook_id ) {
			$sql   .= ' AND flipbook_id = %d';
			$args[] = $flipbook_id;
		}
		$sql .= ' GROUP BY stat_date';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$map  = array();
		foreach ( (array) $rows as $row ) {
			$map[ substr( (string) $row['stat_date'], 0, 10 ) ] = (int) $row['total'];
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$d         = gmdate( 'Y-m-d', $end - $i * DAY_IN_SECONDS );
			$out[ $d ] = $map[ $d ] ?? 0;
		}
		return $out;
	}

	/**
	 * Top flipbooks by views.
	 *
	 * @param int $days  Days.
	 * @param int $limit Limit.
	 * @return array<int,array{id:int,views:int,pages:int,downloads:int}>
	 */
	public static function top( int $days = 30, int $limit = 10 ): array {
		global $wpdb;
		$table = self::table();
		$since = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) ) - ( max( 1, $days ) - 1 ) * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT flipbook_id, SUM(CASE WHEN metric = 'view' THEN value ELSE 0 END) AS views, SUM(CASE WHEN metric = 'page' THEN value ELSE 0 END) AS pages, SUM(CASE WHEN metric = 'download' THEN value ELSE 0 END) AS downloads FROM {$table} WHERE stat_date >= %s GROUP BY flipbook_id ORDER BY views DESC LIMIT %d", $since, max( 1, $limit ) ), ARRAY_A );
		return array_map(
			static function ( $r ) {
				return array(
					'id'        => (int) $r['flipbook_id'],
					'views'     => (int) $r['views'],
					'pages'     => (int) $r['pages'],
					'downloads' => (int) $r['downloads'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Delete stats of a flipbook.
	 *
	 * @param int $flipbook_id ID.
	 */
	public static function delete_for( int $flipbook_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'flipbook_id' => $flipbook_id ), array( '%d' ) );
	}

	/**
	 * Basic abuse throttle for public tracking: one count per visitor
	 * fingerprint (salted hash, never stored raw) per flipbook+metric window.
	 *
	 * @param int    $flipbook_id ID.
	 * @param string $metric      Metric.
	 * @param int    $window      Seconds.
	 * @return bool True if allowed.
	 */
	public static function throttle( int $flipbook_id, string $metric, int $window ): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 200 ) : '';
		$key = 'afb_t_' . substr( wp_hash( $ip . '|' . $ua . '|' . $flipbook_id . '|' . $metric ), 0, 32 );
		if ( get_transient( $key ) ) {
			return false;
		}
		set_transient( $key, 1, $window );
		return true;
	}
}
