<?php
/**
 * Database Layer for Kepaso Analytics.
 *
 * Manages the four core tables (placements, creatives, events, daily_archive),
 * CRUD operations, rate limiting, click deduplication, analytics queries across
 * both live events and archived history, and daily maintenance.
 *
 * @package Kepaso_Analytics
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Kepaso_DB
 */
class Kepaso_DB {

	/**
	 * Resolve full prefixed table name.
	 *
	 * @param string $suffix Table suffix.
	 * @return string
	 */
	public static function table( $suffix ) {
		global $wpdb;
		return $wpdb->prefix . 'kepaso_' . $suffix;
	}

	/**
	 * Create or update the four plugin database tables.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset      = $wpdb->get_charset_collate();
		$t_placements = self::table( 'placements' );
		$t_creatives  = self::table( 'creatives' );
		$t_events     = self::table( 'events' );
		$t_archive    = self::table( 'daily_archive' );

		$sql_placements = "CREATE TABLE {$t_placements} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			slug VARCHAR(80) NOT NULL,
			title VARCHAR(190) NOT NULL,
			campaign_name VARCHAR(140) NOT NULL DEFAULT '',
			channel VARCHAR(20) NOT NULL DEFAULT 'web',
			destination_url TEXT NOT NULL,
			publisher_url VARCHAR(255) NOT NULL DEFAULT '',
			active_creative_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY channel_status (channel, status)
		) {$charset};";

		$sql_creatives = "CREATE TABLE {$t_creatives} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			placement_id BIGINT UNSIGNED NOT NULL,
			version_label VARCHAR(80) NOT NULL DEFAULT 'v1',
			desktop_url TEXT NOT NULL,
			mobile_url TEXT NULL,
			alt_text VARCHAR(255) NOT NULL DEFAULT '',
			is_active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY placement_active (placement_id, is_active)
		) {$charset};";

		$sql_events = "CREATE TABLE {$t_events} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			placement_id BIGINT UNSIGNED NOT NULL,
			creative_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			event_type VARCHAR(20) NOT NULL,
			view_duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
			visitor_hash CHAR(64) NOT NULL,
			page_url VARCHAR(500) NOT NULL DEFAULT '',
			referrer_domain VARCHAR(190) NOT NULL DEFAULT '',
			source_channel VARCHAR(20) NOT NULL DEFAULT 'web',
			device_class VARCHAR(20) NOT NULL DEFAULT 'desktop',
			os_name VARCHAR(40) NOT NULL DEFAULT 'Other',
			country VARCHAR(64) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_main (placement_id, event_type, created_at),
			KEY idx_time (created_at),
			KEY idx_hash (placement_id, visitor_hash, created_at),
			KEY idx_geo (country)
		) {$charset};";

		$sql_archive = "CREATE TABLE {$t_archive} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			placement_id BIGINT UNSIGNED NOT NULL,
			stat_date DATE NOT NULL,
			stat_hour TINYINT UNSIGNED NOT NULL DEFAULT 0,
			device_class VARCHAR(20) NOT NULL DEFAULT 'desktop',
			loads INT UNSIGNED NOT NULL DEFAULT 0,
			unique_views INT UNSIGNED NOT NULL DEFAULT 0,
			viewable_views INT UNSIGNED NOT NULL DEFAULT 0,
			valid_clicks INT UNSIGNED NOT NULL DEFAULT 0,
			bot_views INT UNSIGNED NOT NULL DEFAULT 0,
			total_view_ms BIGINT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_bucket (placement_id, stat_date, stat_hour, device_class),
			KEY idx_date (stat_date, placement_id)
		) {$charset};";

		dbDelta( $sql_placements );
		dbDelta( $sql_creatives );
		dbDelta( $sql_events );
		dbDelta( $sql_archive );

		update_option( 'kepaso_db_version', KEPASO_DB_VERSION );
	}

	/**
	 * Fetch a single placement by numeric ID or slug.
	 *
	 * @param int|string $id_or_slug Placement ID or slug.
	 * @return object|null
	 */
	public static function get_placement( $id_or_slug ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );

		if ( is_numeric( $id_or_slug ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$t_placements} WHERE id = %d LIMIT 1", (int) $id_or_slug ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		$slug = sanitize_title( (string) $id_or_slug );
		if ( '' === $slug ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$t_placements} WHERE slug = %s LIMIT 1", $slug ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Fetch all placements filtered optionally by channel ('web', 'telegram', or '').
	 *
	 * @param string $channel Optional channel filter.
	 * @return array<int, object>
	 */
	public static function get_placements( $channel = '' ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );
		$t_creatives  = self::table( 'creatives' );

		if ( in_array( $channel, array( 'web', 'telegram' ), true ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.*, c.desktop_url, c.mobile_url, c.alt_text, c.version_label
					 FROM {$t_placements} p
					 LEFT JOIN {$t_creatives} c ON c.id = p.active_creative_id
					 WHERE p.channel = %s
					 ORDER BY p.created_at DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$channel
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_results(
			"SELECT p.*, c.desktop_url, c.mobile_url, c.alt_text, c.version_label
			 FROM {$t_placements} p
			 LEFT JOIN {$t_creatives} c ON c.id = p.active_creative_id
			 ORDER BY p.created_at DESC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Fetch the single active creative for a placement.
	 *
	 * @param object $placement Placement row.
	 * @return object|null
	 */
	public static function get_active_creative( $placement ) {
		global $wpdb;
		if ( ! $placement || empty( $placement->id ) ) {
			return null;
		}
		$t_creatives = self::table( 'creatives' );

		if ( ! empty( $placement->active_creative_id ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$t_creatives} WHERE id = %d AND placement_id = %d AND is_active = 1 LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					(int) $placement->active_creative_id,
					(int) $placement->id
				)
			);
			if ( $row ) {
				return $row;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$t_creatives} WHERE placement_id = %d AND is_active = 1 ORDER BY id DESC LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(int) $placement->id
			)
		);
	}

	/**
	 * Verify that a creative ID belongs to a specific active placement.
	 *
	 * @param int $placement_id Placement ID.
	 * @param int $creative_id  Creative ID.
	 * @return bool
	 */
	public static function creative_belongs_to_placement( $placement_id, $creative_id ) {
		global $wpdb;
		if ( $placement_id <= 0 || $creative_id <= 0 ) {
			return false;
		}
		$t_creatives = self::table( 'creatives' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t_creatives} WHERE id = %d AND placement_id = %d AND is_active = 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$creative_id,
				$placement_id
			)
		);
		return $found > 0;
	}

	/**
	 * Generate a unique slug for a new placement.
	 *
	 * @param string $base Raw title or slug.
	 * @return string
	 */
	private static function unique_slug( $base ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );
		$slug         = sanitize_title( $base );
		if ( '' === $slug ) {
			$slug = 'slot-' . strtolower( wp_generate_password( 6, false, false ) );
		}
		$slug = substr( $slug, 0, 68 );

		$candidate = $slug;
		$counter   = 2;
		while ( true ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$t_placements} WHERE slug = %s", $candidate ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
			if ( 0 === $exists ) {
				return $candidate;
			}
			$candidate = $slug . '-' . $counter;
			++$counter;
		}
	}

	/**
	 * Create a new web placement or Telegram tracked link.
	 *
	 * @param array<string, mixed> $args Placement fields.
	 * @return int|WP_Error New placement ID or error.
	 */
	public static function create_placement( $args ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );
		$t_creatives  = self::table( 'creatives' );

		$title           = isset( $args['title'] ) ? sanitize_text_field( (string) $args['title'] ) : '';
		$campaign_name   = isset( $args['campaign_name'] ) ? sanitize_text_field( (string) $args['campaign_name'] ) : '';
		$channel         = isset( $args['channel'] ) && 'telegram' === $args['channel'] ? 'telegram' : 'web';
		$destination_url = isset( $args['destination_url'] ) ? esc_url_raw( (string) $args['destination_url'], array( 'http', 'https' ) ) : '';
		$publisher_url   = isset( $args['publisher_url'] ) ? esc_url_raw( (string) $args['publisher_url'], array( 'http', 'https' ) ) : '';
		$desktop_url     = isset( $args['desktop_url'] ) ? esc_url_raw( (string) $args['desktop_url'], array( 'http', 'https' ) ) : '';
		$mobile_url      = isset( $args['mobile_url'] ) ? esc_url_raw( (string) $args['mobile_url'], array( 'http', 'https' ) ) : '';
		$alt_text        = isset( $args['alt_text'] ) ? sanitize_text_field( (string) $args['alt_text'] ) : $title;

		if ( '' === $title ) {
			return new WP_Error( 'kepaso_missing_title', __( 'Please enter a placement title.', 'kepaso-analytics' ) );
		}
		if ( '' === $destination_url ) {
			return new WP_Error( 'kepaso_missing_url', __( 'Please enter a valid http/https destination URL.', 'kepaso-analytics' ) );
		}
		if ( 'web' === $channel && '' === $desktop_url ) {
			return new WP_Error( 'kepaso_missing_banner', __( 'Please provide a desktop banner image URL.', 'kepaso-analytics' ) );
		}

		$slug = self::unique_slug( ! empty( $args['slug'] ) ? (string) $args['slug'] : $title );
		$now  = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$t_placements,
			array(
				'slug'               => $slug,
				'title'              => $title,
				'campaign_name'      => $campaign_name,
				'channel'            => $channel,
				'destination_url'    => $destination_url,
				'publisher_url'      => $publisher_url,
				'active_creative_id' => 0,
				'status'             => 'active',
				'created_at'         => $now,
				'updated_at'         => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'kepaso_db_error', __( 'Could not save placement.', 'kepaso-analytics' ) );
		}

		$placement_id = (int) $wpdb->insert_id;

		if ( 'web' === $channel ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				$t_creatives,
				array(
					'placement_id'  => $placement_id,
					'version_label' => 'v1',
					'desktop_url'   => $desktop_url,
					'mobile_url'    => $mobile_url,
					'alt_text'      => $alt_text,
					'is_active'     => 1,
					'created_at'    => $now,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
			);
			$creative_id = (int) $wpdb->insert_id;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$t_placements,
				array( 'active_creative_id' => $creative_id ),
				array( 'id' => $placement_id ),
				array( '%d' ),
				array( '%d' )
			);
		}

		return $placement_id;
	}

	/**
	 * Replace the single active creative for a web placement (live banner swap).
	 *
	 * @param int    $placement_id Placement ID.
	 * @param string $desktop_url  Desktop banner URL.
	 * @param string $mobile_url   Optional mobile banner URL.
	 * @param string $alt_text     Banner alt text.
	 * @return int|WP_Error New creative ID or error.
	 */
	public static function replace_creative( $placement_id, $desktop_url, $mobile_url = '', $alt_text = '' ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );
		$t_creatives  = self::table( 'creatives' );

		$placement = self::get_placement( $placement_id );
		if ( ! $placement || 'web' !== $placement->channel ) {
			return new WP_Error( 'kepaso_invalid_placement', __( 'Web placement not found.', 'kepaso-analytics' ) );
		}

		$desktop_clean = esc_url_raw( $desktop_url, array( 'http', 'https' ) );
		$mobile_clean  = esc_url_raw( $mobile_url, array( 'http', 'https' ) );
		$alt_clean     = sanitize_text_field( $alt_text );
		if ( '' === $desktop_clean ) {
			return new WP_Error( 'kepaso_missing_banner', __( 'Please provide a valid desktop banner URL.', 'kepaso-analytics' ) );
		}

		// Deactivate prior creatives so strictly one creative is active per placement.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$t_creatives,
			array( 'is_active' => 0 ),
			array( 'placement_id' => (int) $placement->id ),
			array( '%d' ),
			array( '%d' )
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$t_creatives} WHERE placement_id = %d", (int) $placement->id ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$t_creatives,
			array(
				'placement_id'  => (int) $placement->id,
				'version_label' => 'v' . ( $count + 1 ),
				'desktop_url'   => $desktop_clean,
				'mobile_url'    => $mobile_clean,
				'alt_text'      => '' !== $alt_clean ? $alt_clean : (string) $placement->title,
				'is_active'     => 1,
				'created_at'    => $now,
			),
			array( '%d', '%s', '%s', '%s', '%s', '%d', '%s' )
		);

		$creative_id = (int) $wpdb->insert_id;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$t_placements,
			array(
				'active_creative_id' => $creative_id,
				'updated_at'         => $now,
			),
			array( 'id' => (int) $placement->id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		return $creative_id;
	}

	/**
	 * Toggle placement status between active and paused.
	 *
	 * @param int    $placement_id Placement ID.
	 * @param string $status       Target status ('active' or 'paused').
	 * @return bool
	 */
	public static function set_placement_status( $placement_id, $status ) {
		global $wpdb;
		$t_placements = self::table( 'placements' );
		$safe_status  = 'paused' === $status ? 'paused' : 'active';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$t_placements,
			array(
				'status'     => $safe_status,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $placement_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Delete a placement along with its creatives, events, and archive rows.
	 *
	 * @param int $placement_id Placement ID.
	 * @return bool
	 */
	public static function delete_placement( $placement_id ) {
		global $wpdb;
		$pid = (int) $placement_id;
		if ( $pid <= 0 ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table( 'events' ), array( 'placement_id' => $pid ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table( 'daily_archive' ), array( 'placement_id' => $pid ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table( 'creatives' ), array( 'placement_id' => $pid ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$deleted = $wpdb->delete( self::table( 'placements' ), array( 'id' => $pid ), array( '%d' ) );

		return false !== $deleted;
	}

	/**
	 * Check whether a visitor hash has exceeded the per-minute event cap for a placement.
	 * Uses the indexed events table directly to avoid creating per-IP transients.
	 *
	 * @param int    $placement_id  Placement ID.
	 * @param string $visitor_hash  64-char visitor hash.
	 * @param int    $limit_per_min Maximum events per 60 seconds.
	 * @return bool True if rate limit exceeded.
	 */
	public static function is_rate_limited( $placement_id, $visitor_hash, $limit_per_min = 20 ) {
		global $wpdb;
		$t_events = self::table( 'events' );
		$since    = gmdate( 'Y-m-d H:i:s', time() - 60 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t_events} WHERE placement_id = %d AND visitor_hash = %s AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(int) $placement_id,
				(string) $visitor_hash,
				$since
			)
		);

		return $recent >= (int) $limit_per_min;
	}

	/**
	 * Detect duplicate clicks within the configured deduplication window.
	 *
	 * @param int    $placement_id Placement ID.
	 * @param string $visitor_hash 64-char visitor hash.
	 * @param int    $window_sec   Deduplication window in seconds.
	 * @return bool
	 */
	public static function is_duplicate_click( $placement_id, $visitor_hash, $window_sec = 2 ) {
		global $wpdb;
		$t_events = self::table( 'events' );
		$since    = gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $window_sec ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$t_events} WHERE placement_id = %d AND event_type = 'click' AND visitor_hash = %s AND created_at >= %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				(int) $placement_id,
				(string) $visitor_hash,
				$since
			)
		);

		return $count > 0;
	}

	/**
	 * Insert a validated analytics event.
	 *
	 * @param array<string, mixed> $event Event fields.
	 * @return bool
	 */
	public static function log_event( $event ) {
		global $wpdb;
		$t_events = self::table( 'events' );

		$allowed_types = array( 'load', 'viewable', 'duration', 'click', 'bot_view' );
		$event_type    = isset( $event['event_type'] ) ? sanitize_key( (string) $event['event_type'] ) : '';
		if ( ! in_array( $event_type, $allowed_types, true ) ) {
			return false;
		}

		$device_class = isset( $event['device_class'] ) ? sanitize_key( (string) $event['device_class'] ) : 'desktop';
		if ( ! in_array( $device_class, array( 'desktop', 'mobile', 'tablet', 'bot' ), true ) ) {
			$device_class = 'desktop';
		}

		$source_channel = isset( $event['source_channel'] ) && 'telegram' === $event['source_channel'] ? 'telegram' : 'web';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$ok = $wpdb->insert(
			$t_events,
			array(
				'placement_id'     => (int) ( $event['placement_id'] ?? 0 ),
				'creative_id'      => (int) ( $event['creative_id'] ?? 0 ),
				'event_type'       => $event_type,
				'view_duration_ms' => min( 300000, max( 0, (int) ( $event['view_duration_ms'] ?? 0 ) ) ),
				'visitor_hash'     => substr( preg_replace( '/[^a-f0-9]/', '', strtolower( (string) ( $event['visitor_hash'] ?? '' ) ) ), 0, 64 ),
				'page_url'         => substr( (string) ( $event['page_url'] ?? '' ), 0, 500 ),
				'referrer_domain'  => substr( sanitize_text_field( (string) ( $event['referrer_domain'] ?? '' ) ), 0, 190 ),
				'source_channel'   => $source_channel,
				'device_class'     => $device_class,
				'os_name'          => substr( sanitize_text_field( (string) ( $event['os_name'] ?? 'Other' ) ), 0, 40 ),
				'country'          => substr( sanitize_text_field( (string) ( $event['country'] ?? '' ) ), 0, 64 ),
				'created_at'       => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $ok;
	}

	/**
	 * Daily cron maintenance: roll up expired raw events into daily_archive and prune old raw rows.
	 * When raw_retention_days is 0, raw events are kept indefinitely without pruning.
	 */
	public static function run_daily_maintenance() {
		global $wpdb;
		$settings       = kepaso_get_settings();
		$retention_days = (int) $settings['raw_retention_days'];
		if ( $retention_days <= 0 ) {
			return;
		}

		$retention_days = max( 7, $retention_days );
		$cutoff         = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

		$t_events  = self::table( 'events' );
		$t_archive = self::table( 'daily_archive' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT placement_id,
				        DATE(created_at) AS stat_date,
				        HOUR(created_at) AS stat_hour,
				        device_class,
				        SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
				        COUNT(DISTINCT CASE WHEN event_type = 'load' THEN visitor_hash ELSE NULL END) AS unique_views,
				        SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) AS viewable_views,
				        SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS valid_clicks,
				        SUM(CASE WHEN event_type = 'bot_view' THEN 1 ELSE 0 END) AS bot_views,
				        SUM(CASE WHEN event_type IN ('viewable','duration') THEN view_duration_ms ELSE 0 END) AS total_view_ms
				 FROM {$t_events}
				 WHERE created_at < %s
				 GROUP BY placement_id, DATE(created_at), HOUR(created_at), device_class", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cutoff
			)
		);

		foreach ( (array) $rows as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$t_archive}
					 (placement_id, stat_date, stat_hour, device_class, loads, unique_views, viewable_views, valid_clicks, bot_views, total_view_ms)
					 VALUES (%d, %s, %d, %s, %d, %d, %d, %d, %d, %d)
					 ON DUPLICATE KEY UPDATE
					 loads = loads + VALUES(loads),
					 unique_views = unique_views + VALUES(unique_views),
					 viewable_views = viewable_views + VALUES(viewable_views),
					 valid_clicks = valid_clicks + VALUES(valid_clicks),
					 bot_views = bot_views + VALUES(bot_views),
					 total_view_ms = total_view_ms + VALUES(total_view_ms)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					(int) $row->placement_id,
					(string) $row->stat_date,
					(int) $row->stat_hour,
					(string) $row->device_class,
					(int) $row->loads,
					(int) $row->unique_views,
					(int) $row->viewable_views,
					(int) $row->valid_clicks,
					(int) $row->bot_views,
					(int) $row->total_view_ms
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$t_events} WHERE created_at < %s", $cutoff ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);
	}

	/**
	 * Validate a YYYY-MM-DD date string.
	 *
	 * @param string $date_str Candidate date string.
	 * @return string Normalized YYYY-MM-DD string or empty string.
	 */
	public static function sanitize_ymd( $date_str ) {
		$clean = trim( (string) $date_str );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $clean ) ) {
			return '';
		}
		$parts = explode( '-', $clean );
		if ( ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
			return '';
		}
		return $clean;
	}

	/**
	 * Resolve date range bounds for preset windows (7d, 14d, 30d, 90d, 365d, all)
	 * or any custom start/end date pair with no artificial reporting cap.
	 *
	 * @param string $range      Range key.
	 * @param string $start_date Optional custom start date (YYYY-MM-DD).
	 * @param string $end_date   Optional custom end date (YYYY-MM-DD).
	 * @return array{range: string, days: int, start: string, end: string, start_date: string, end_date: string, label: string}
	 */
	public static function resolve_range( $range = '7d', $start_date = '', $end_date = '' ) {
		global $wpdb;

		$today_ymd = gmdate( 'Y-m-d' );
		$clean_s   = self::sanitize_ymd( $start_date );
		$clean_e   = self::sanitize_ymd( $end_date );

		if ( 'custom' === $range && '' !== $clean_s && '' !== $clean_e ) {
			if ( $clean_s > $clean_e ) {
				$tmp     = $clean_s;
				$clean_s = $clean_e;
				$clean_e = $tmp;
			}
			$s_ts = strtotime( $clean_s . ' 00:00:00 UTC' );
			$e_ts = strtotime( $clean_e . ' 00:00:00 UTC' );
			$days = max( 1, (int) floor( ( $e_ts - $s_ts ) / DAY_IN_SECONDS ) + 1 );

			return array(
				'range'      => 'custom',
				'days'       => $days,
				'start'      => $clean_s . ' 00:00:00',
				'end'        => $clean_e . ' 23:59:59',
				'start_date' => $clean_s,
				'end_date'   => $clean_e,
				'label'      => $clean_s . ' to ' . $clean_e,
			);
		}

		if ( 'all' === $range ) {
			$t_events  = self::table( 'events' );
			$t_archive = self::table( 'daily_archive' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$min_event = $wpdb->get_var( "SELECT MIN(DATE(created_at)) FROM {$t_events}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$min_arch = $wpdb->get_var( "SELECT MIN(stat_date) FROM {$t_archive}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$candidates = array_filter(
				array(
					self::sanitize_ymd( (string) $min_event ),
					self::sanitize_ymd( (string) $min_arch ),
				)
			);
			$earliest   = ! empty( $candidates ) ? min( $candidates ) : gmdate( 'Y-m-d', strtotime( '-29 days UTC' ) );
			$s_ts       = strtotime( $earliest . ' 00:00:00 UTC' );
			$e_ts       = strtotime( $today_ymd . ' 00:00:00 UTC' );
			$days       = max( 1, (int) floor( ( $e_ts - $s_ts ) / DAY_IN_SECONDS ) + 1 );

			return array(
				'range'      => 'all',
				'days'       => $days,
				'start'      => $earliest . ' 00:00:00',
				'end'        => $today_ymd . ' 23:59:59',
				'start_date' => $earliest,
				'end_date'   => $today_ymd,
				'label'      => __( 'All Time', 'kepaso-analytics' ),
			);
		}

		$map = array(
			'7d'   => array( 7, __( 'Last 7 Days', 'kepaso-analytics' ) ),
			'14d'  => array( 14, __( 'Last 14 Days', 'kepaso-analytics' ) ),
			'30d'  => array( 30, __( 'Last 30 Days', 'kepaso-analytics' ) ),
			'90d'  => array( 90, __( 'Last 90 Days', 'kepaso-analytics' ) ),
			'365d' => array( 365, __( 'Last 365 Days', 'kepaso-analytics' ) ),
		);

		$key      = isset( $map[ $range ] ) ? $range : '7d';
		$days     = $map[ $key ][0];
		$end_ts   = time();
		$start_ts = strtotime( '-' . ( $days - 1 ) . ' days 00:00:00 UTC', $end_ts );
		$s_ymd    = gmdate( 'Y-m-d', $start_ts );

		return array(
			'range'      => $key,
			'days'       => $days,
			'start'      => $s_ymd . ' 00:00:00',
			'end'        => $today_ymd . ' 23:59:59',
			'start_date' => $s_ymd,
			'end_date'   => $today_ymd,
			'label'      => $map[ $key ][1],
		);
	}

	/**
	 * Build complete analytics payload for Dashboard and CSV Export across both
	 * live events and rolled-up historical daily_archive records.
	 *
	 * @param int    $placement_id Optional placement ID (0 = all placements).
	 * @param string $range        Range key ('7d', '14d', '30d', '90d', '365d', 'all', 'custom').
	 * @param string $start_date   Optional custom start date (YYYY-MM-DD).
	 * @param string $end_date     Optional custom end date (YYYY-MM-DD).
	 * @return array<string, mixed>
	 */
	public static function get_analytics( $placement_id = 0, $range = '7d', $start_date = '', $end_date = '' ) {
		global $wpdb;
		$t_events  = self::table( 'events' );
		$t_archive = self::table( 'daily_archive' );
		$bounds    = self::resolve_range( $range, $start_date, $end_date );
		$pid       = max( 0, (int) $placement_id );

		$where_ev  = 'created_at >= %s AND created_at <= %s';
		$params_ev = array( $bounds['start'], $bounds['end'] );
		$where_ar  = 'stat_date >= %s AND stat_date <= %s';
		$params_ar = array( $bounds['start_date'], $bounds['end_date'] );

		if ( $pid > 0 ) {
			$where_ev   .= ' AND placement_id = %d';
			$params_ev[] = $pid;
			$where_ar   .= ' AND placement_id = %d';
			$params_ar[] = $pid;
		}

		// 1. Core KPIs (live events + daily archive).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$kpi_ev = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
					COUNT(DISTINCT CASE WHEN event_type IN ('load','click') THEN visitor_hash ELSE NULL END) AS unique_views,
					SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) AS viewable_views,
					SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS valid_clicks,
					SUM(CASE WHEN event_type = 'bot_view' THEN 1 ELSE 0 END) AS bot_views,
					SUM(CASE WHEN event_type IN ('viewable','duration') THEN view_duration_ms ELSE 0 END) AS total_view_ms
				 FROM {$t_events}
				 WHERE {$where_ev}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$kpi_ar = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(loads) AS loads,
					SUM(unique_views) AS unique_views,
					SUM(viewable_views) AS viewable_views,
					SUM(valid_clicks) AS valid_clicks,
					SUM(bot_views) AS bot_views,
					SUM(total_view_ms) AS total_view_ms
				 FROM {$t_archive}
				 WHERE {$where_ar}", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ar
			)
		);

		$loads          = ( $kpi_ev ? (int) $kpi_ev->loads : 0 ) + ( $kpi_ar ? (int) $kpi_ar->loads : 0 );
		$unique_views   = ( $kpi_ev ? (int) $kpi_ev->unique_views : 0 ) + ( $kpi_ar ? (int) $kpi_ar->unique_views : 0 );
		$viewable_views = ( $kpi_ev ? (int) $kpi_ev->viewable_views : 0 ) + ( $kpi_ar ? (int) $kpi_ar->viewable_views : 0 );
		$valid_clicks   = ( $kpi_ev ? (int) $kpi_ev->valid_clicks : 0 ) + ( $kpi_ar ? (int) $kpi_ar->valid_clicks : 0 );
		$bot_views      = ( $kpi_ev ? (int) $kpi_ev->bot_views : 0 ) + ( $kpi_ar ? (int) $kpi_ar->bot_views : 0 );
		$total_view_ms  = ( $kpi_ev ? (int) $kpi_ev->total_view_ms : 0 ) + ( $kpi_ar ? (int) $kpi_ar->total_view_ms : 0 );

		$viewability_pct = $loads > 0 ? round( ( $viewable_views / $loads ) * 100, 1 ) : 0.0;
		$vctr_base       = $viewable_views > 0 ? $viewable_views : $loads;
		$vctr_pct        = $vctr_base > 0 ? round( ( $valid_clicks / $vctr_base ) * 100, 2 ) : 0.0;
		$frequency       = $unique_views > 0 ? round( max( $loads, $valid_clicks ) / $unique_views, 2 ) : 0.0;
		$avg_view_sec    = $viewable_views > 0 ? round( ( $total_view_ms / $viewable_views ) / 1000, 1 ) : 0.0;

		// 2. Daily timeline series (merging live events and archived daily buckets).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$daily_ev = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(created_at) AS bucket,
					SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
					SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) AS viewable,
					SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
				 FROM {$t_events}
				 WHERE {$where_ev}
				 GROUP BY DATE(created_at)
				 ORDER BY bucket ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$daily_ar = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stat_date AS bucket,
					SUM(loads) AS loads,
					SUM(viewable_views) AS viewable,
					SUM(valid_clicks) AS clicks
				 FROM {$t_archive}
				 WHERE {$where_ar}
				 GROUP BY stat_date
				 ORDER BY bucket ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ar
			)
		);

		$daily_map = array();
		foreach ( array_merge( (array) $daily_ar, (array) $daily_ev ) as $dr ) {
			$b = (string) $dr->bucket;
			if ( ! isset( $daily_map[ $b ] ) ) {
				$daily_map[ $b ] = array(
					'bucket'   => $b,
					'loads'    => 0,
					'viewable' => 0,
					'clicks'   => 0,
				);
			}
			$daily_map[ $b ]['loads']    += (int) $dr->loads;
			$daily_map[ $b ]['viewable'] += (int) $dr->viewable;
			$daily_map[ $b ]['clicks']   += (int) $dr->clicks;
		}

		$series = array();
		if ( $bounds['days'] <= 90 ) {
			$start_ts = strtotime( $bounds['start_date'] . ' 00:00:00 UTC' );
			for ( $i = 0; $i < $bounds['days']; $i++ ) {
				$day      = gmdate( 'Y-m-d', $start_ts + ( $i * DAY_IN_SECONDS ) );
				$series[] = isset( $daily_map[ $day ] ) ? $daily_map[ $day ] : array(
					'bucket'   => $day,
					'loads'    => 0,
					'viewable' => 0,
					'clicks'   => 0,
				);
			}
		} else {
			ksort( $daily_map );
			$series = array_values( $daily_map );
		}

		// 3. 24-Hour Peak distribution (live events + archived buckets).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$hour_ev = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT HOUR(created_at) AS hr,
					SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
					SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) AS viewable,
					SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
				 FROM {$t_events}
				 WHERE {$where_ev}
				 GROUP BY HOUR(created_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$hour_ar = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT stat_hour AS hr,
					SUM(loads) AS loads,
					SUM(viewable_views) AS viewable,
					SUM(valid_clicks) AS clicks
				 FROM {$t_archive}
				 WHERE {$where_ar}
				 GROUP BY stat_hour", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ar
			)
		);

		$hour_map = array();
		foreach ( array_merge( (array) $hour_ar, (array) $hour_ev ) as $hr ) {
			$h = (int) $hr->hr;
			if ( ! isset( $hour_map[ $h ] ) ) {
				$hour_map[ $h ] = array( 'loads' => 0, 'viewable' => 0, 'clicks' => 0 );
			}
			$hour_map[ $h ]['loads']    += (int) $hr->loads;
			$hour_map[ $h ]['viewable'] += (int) $hr->viewable;
			$hour_map[ $h ]['clicks']   += (int) $hr->clicks;
		}
		$hourly = array();
		for ( $h = 0; $h < 24; $h++ ) {
			$row      = isset( $hour_map[ $h ] ) ? $hour_map[ $h ] : array( 'loads' => 0, 'viewable' => 0, 'clicks' => 0 );
			$hourly[] = array(
				'bucket'   => sprintf( '%02d:00', $h ),
				'loads'    => (int) $row['loads'],
				'viewable' => (int) $row['viewable'],
				'clicks'   => (int) $row['clicks'],
			);
		}

		// 4. Coarse Device Class breakdown (Desktop, Mobile, Tablet) across live + archive.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$dev_ev = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT device_class, COUNT(*) AS cnt
				 FROM {$t_events}
				 WHERE {$where_ev} AND event_type IN ('load','click') AND device_class != 'bot'
				 GROUP BY device_class", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$dev_ar = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT device_class, SUM(loads + valid_clicks) AS cnt
				 FROM {$t_archive}
				 WHERE {$where_ar} AND device_class != 'bot'
				 GROUP BY device_class", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ar
			)
		);

		$dev_totals = array();
		foreach ( array_merge( (array) $dev_ar, (array) $dev_ev ) as $dv ) {
			$cls = ucfirst( (string) $dv->device_class );
			if ( ! isset( $dev_totals[ $cls ] ) ) {
				$dev_totals[ $cls ] = 0;
			}
			$dev_totals[ $cls ] += (int) $dv->cnt;
		}
		arsort( $dev_totals );
		$devices = array();
		foreach ( $dev_totals as $label => $cnt ) {
			if ( $cnt > 0 ) {
				$devices[] = array( 'label' => $label, 'count' => $cnt );
			}
		}

		// 5. Coarse OS Group breakdown (Android, iOS, Windows, macOS, Linux, Other).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$os_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT os_name, COUNT(*) AS cnt
				 FROM {$t_events}
				 WHERE {$where_ev} AND event_type IN ('load','click') AND device_class != 'bot'
				 GROUP BY os_name
				 ORDER BY cnt DESC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);
		$os_groups = array();
		foreach ( (array) $os_rows as $orow ) {
			$os_groups[] = array(
				'label' => '' !== (string) $orow->os_name ? (string) $orow->os_name : 'Other',
				'count' => (int) $orow->cnt,
			);
		}

		// 6. Country-level coverage for the local SVG World Map.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$geo_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT country,
					SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
					SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
				 FROM {$t_events}
				 WHERE {$where_ev} AND country != '' AND device_class != 'bot'
				 GROUP BY country
				 ORDER BY loads DESC, clicks DESC
				 LIMIT 250", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);
		$countries = array();
		foreach ( (array) $geo_rows as $gr ) {
			$countries[] = array(
				'country' => (string) $gr->country,
				'loads'   => (int) $gr->loads,
				'clicks'  => (int) $gr->clicks,
			);
		}

		// 7. Top Canonical Referral URLs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ref_rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT page_url,
					SUM(CASE WHEN event_type = 'load' THEN 1 ELSE 0 END) AS loads,
					SUM(CASE WHEN event_type = 'viewable' THEN 1 ELSE 0 END) AS viewable,
					SUM(CASE WHEN event_type = 'click' THEN 1 ELSE 0 END) AS clicks
				 FROM {$t_events}
				 WHERE {$where_ev} AND page_url != '' AND device_class != 'bot'
				 GROUP BY page_url
				 ORDER BY loads DESC, clicks DESC
				 LIMIT 50", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$params_ev
			)
		);
		$referrers = array();
		foreach ( (array) $ref_rows as $rr ) {
			$referrers[] = array(
				'url'      => (string) $rr->page_url,
				'loads'    => (int) $rr->loads,
				'viewable' => (int) $rr->viewable,
				'clicks'   => (int) $rr->clicks,
			);
		}

		$kpi = array(
			'loads'           => $loads,
			'unique_views'    => $unique_views,
			'frequency'       => $frequency,
			'viewable_views'  => $viewable_views,
			'viewability_pct' => $viewability_pct,
			'valid_clicks'    => $valid_clicks,
			'vctr_pct'        => $vctr_pct,
			'avg_view_sec'    => $avg_view_sec,
			'bot_views'       => $bot_views,
		);

		return array(
			'bounds'    => $bounds,
			'kpi'       => $kpi,
			'series'    => $series,
			'hourly'    => $hourly,
			'devices'   => $devices,
			'os_groups' => $os_groups,
			'countries' => $countries,
			'referrers' => $referrers,
			'insights'  => self::build_insights( $kpi, $devices, $countries ),
		);
	}

	/**
	 * Generate concise human-readable campaign insights from active metrics.
	 *
	 * @param array<string, mixed>               $kpi       KPI metrics.
	 * @param array<int, array<string, mixed>>   $devices   Coarse device groups.
	 * @param array<int, array<string, mixed>>   $countries Country totals.
	 * @return array<int, string>
	 */
	private static function build_insights( $kpi, $devices, $countries ) {
		$out = array();

		if ( (int) $kpi['loads'] === 0 && (int) $kpi['valid_clicks'] === 0 ) {
			$out[] = __( 'No live human traffic recorded in this date window yet. Embed a placement snippet or share a Telegram tracked link to start collecting metrics.', 'kepaso-analytics' );
			return $out;
		}

		if ( (int) $kpi['loads'] > 0 ) {
			$out[] = sprintf(
				/* translators: 1: viewability percent, 2: average dwell seconds */
				__( 'MRC viewability stands at %1$s%% with an average time-in-view of %2$ss per verified impression.', 'kepaso-analytics' ),
				number_format_i18n( (float) $kpi['viewability_pct'], 1 ),
				number_format_i18n( (float) $kpi['avg_view_sec'], 1 )
			);
		}

		if ( ! empty( $devices ) ) {
			$top_dev = $devices[0];
			$out[]   = sprintf(
				/* translators: 1: device class name, 2: event count */
				__( 'Top device category is %1$s (%2$s human events).', 'kepaso-analytics' ),
				(string) $top_dev['label'],
				number_format_i18n( (int) $top_dev['count'] )
			);
		}

		if ( ! empty( $countries ) ) {
			$out[] = sprintf(
				/* translators: 1: top country name, 2: total countries reached */
				__( 'Leading country is %1$s across %2$d active countries.', 'kepaso-analytics' ),
				(string) $countries[0]['country'],
				count( $countries )
			);
		}

		if ( (int) $kpi['bot_views'] > 0 ) {
			$out[] = sprintf(
				/* translators: %s: filtered bot count */
				__( 'Automated filtering excluded %s bot and preview requests from human KPIs.', 'kepaso-analytics' ),
				number_format_i18n( (int) $kpi['bot_views'] )
			);
		}

		return $out;
	}
}
