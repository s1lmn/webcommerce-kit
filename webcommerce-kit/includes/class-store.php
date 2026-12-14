<?php
/**
 * Installation, minimal event ledger, locks and capability boundary.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Store {
	public const SCHEMA = 2;

	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'wck_' . $name;
	}

	public static function install(): void {
		global $wpdb;
		foreach ( array( 'mbstring', 'simplexml', 'xmlwriter' ) as $required ) {
			if ( ! extension_loaded( $required ) ) {
				wp_die( esc_html( 'WebCommerce Kit: missing PHP extension ' . $required ) );
			}
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$tables = array(
			'import_profile'  => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				map_hash char(64) NOT NULL,
				mapping text NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY map_hash (map_hash)',
			'import_run'      => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				profile_id bigint unsigned NOT NULL,
				owner_id bigint unsigned NOT NULL,
				created_at datetime NOT NULL,
				checksum char(64) NOT NULL,
				status varchar(24) NOT NULL,
				total int unsigned NOT NULL,
				done int unsigned NOT NULL DEFAULT 0,
				failed int unsigned NOT NULL DEFAULT 0,
				attempt int unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY owner_status (owner_id,status)',
			'import_item'     => "id bigint unsigned NOT NULL AUTO_INCREMENT,
				run_id bigint unsigned NOT NULL,
				line_no int unsigned NOT NULL,
				sku varchar(80) NOT NULL,
				payload text NOT NULL,
				status varchar(16) NOT NULL,
				reason varchar(96) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY run_line (run_id,line_no),
				KEY next_row (run_id,status,id)",
			'external_id_map' => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				sku varchar(80) NOT NULL,
				product_id bigint unsigned NOT NULL,
				run_id bigint unsigned NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY sku (sku)',
			'price_rule'      => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				tier varchar(20) NOT NULL,
				sku varchar(80) NOT NULL,
				fixed decimal(14,2) DEFAULT NULL,
				percent decimal(5,2) NOT NULL DEFAULT 0,
				minimum int unsigned NOT NULL DEFAULT 1,
				PRIMARY KEY  (id),
				UNIQUE KEY tier_sku (tier,sku)',
			'event_log'       => 'id bigint unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime NOT NULL,
				subject varchar(80) NOT NULL,
				outcome varchar(64) NOT NULL,
				magnitude bigint NOT NULL DEFAULT 0,
				dedupe char(64) DEFAULT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY dedupe (dedupe),
				KEY subject (subject)',
		);
		// Schema names and definitions are exclusively hardcoded, never request input.
		foreach ( $tables as $key => $definition ) {
			$name = self::table( $key );
			dbDelta( "CREATE TABLE $name (\n$definition\n) " . $wpdb->get_charset_collate() . ';' );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) !== $name ) {
				throw new \RuntimeException( 'schema_failed' );
			}
		}
		// v2 adds separate roles; a v1 zip upgrade keeps all products and jobs.
		add_role(
			'wck_operator',
			'Commerce Operator',
			array(
				'read'       => true,
				'wck_view'   => true,
				'wck_manage' => true,
			)
		);
		add_role(
			'wck_viewer',
			'Commerce Viewer',
			array(
				'read'     => true,
				'wck_view' => true,
			)
		);
		foreach ( array( 'wck_view', 'wck_manage', 'wck_config' ) as $capability ) {
			get_role( 'administrator' )->add_cap( $capability );
		}
		update_option( 'wck_schema', self::SCHEMA, false );
	}

	public static function stop(): void {
		global $wpdb;
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'wck' );
		}
		$wpdb->update( self::table( 'import_run' ), array( 'status' => 'paused' ), array( 'status' => 'running' ) );
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET outcome='reconcile' WHERE subject='outgoing' AND outcome IN ('queued','retry_1','retry_2','retry_3')",
				self::table( 'event_log' )
			)
		);
	}

	public static function insert( string $table, array $data ): int {
		global $wpdb;
		if ( false === $wpdb->insert( self::table( $table ), $data ) ) {
			throw new \RuntimeException( 'storage_failed' );
		}
		return (int) $wpdb->insert_id;
	}

	public static function event( string $subject, string $outcome, int $value = 0, ?string $dedupe = null ): int {
		return self::insert(
			'event_log',
			array(
				'created_at' => current_time( 'mysql', true ),
				'subject'    => $subject,
				'outcome'    => $outcome,
				'magnitude'  => $value,
				'dedupe'     => $dedupe,
			)
		);
	}

	public static function lock( string $key ): bool {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name( $key ) ) );
	}

	public static function unlock( string $key ): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name( $key ) ) );
	}

	private static function lock_name( string $key ): string {
		global $wpdb;
		return hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $key );
	}

	public static function rate_limit( string $scope, int $limit ): bool {
		$key = 'wck_rl_' . md5( $scope . ':' . get_current_user_id() . ':' . (int) ( time() / 60 ) );
		if ( ! self::lock( $key ) ) {
			return false;
		}
		try {
			$count = (int) get_transient( $key );
			if ( $count >= $limit ) {
				return false;
			}
			set_transient( $key, $count + 1, 65 );
			return true;
		} finally {
			self::unlock( $key );
		}
	}

	/** Only configured HTTPS hosts, no implicit subdomains, query tokens, ports or redirects. */
	public static function trusted( string $url ): bool {
		$parts = wp_parse_url( $url );
		$hosts = defined( 'WCK_ALLOWED_HOSTS' ) ? (array) WCK_ALLOWED_HOSTS : array();
		return ! ( defined( 'WCK_DEMO' ) && WCK_DEMO )
			&& is_array( $parts )
			&& 'https' === ( $parts['scheme'] ?? '' )
			&& empty( array_intersect( array_keys( $parts ), array( 'user', 'pass', 'port', 'query', 'fragment' ) ) )
			&& in_array( strtolower( $parts['host'] ?? '' ), $hosts, true )
			&& false !== wp_http_validate_url( $url );
	}
}
