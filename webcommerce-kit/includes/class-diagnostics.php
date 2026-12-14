<?php
/**
 * Scoped image audit and an optional reversible display policy. Never writes media.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Diagnostics {
	public static function register(): void {
		add_filter( 'woocommerce_product_get_image', array( self::class, 'responsive' ), 95, 4 );
		add_action(
			'wck_heartbeat',
			static function () {
				update_option( 'wck_heartbeat_at', time(), false );
			}
		);
		add_action(
			'action_scheduler_init',
			static function () {
				if ( ! as_has_scheduled_action( 'wck_heartbeat', array(), 'wck' ) ) {
					as_schedule_recurring_action( time() + 5, 300, 'wck_heartbeat', array(), 'wck', true );
				}
			}
		);
	}

	public static function responsive( $html, $product, $size, $attributes ) {
		if ( is_admin() || 'woocommerce_thumbnail' !== $size ) {
			return $html;
		}
		$id        = $product->get_image_id();
		$selection = get_option( 'wck_sizes', array() );
		if ( isset( $selection[ $id ] ) && image_get_intermediate_size( $id, $selection[ $id ] ) ) {
			$attributes['sizes'] = '(max-width: 540px) 92vw, (max-width: 900px) 44vw, 300px';
			return wp_get_attachment_image( $id, $selection[ $id ], false, $attributes );
		}
		return $html;
	}

	private static function scan( string $size ): array {
		if ( ! in_array( $size, array( 'medium', 'medium_large', 'woocommerce_thumbnail' ), true ) ) {
			throw new \InvalidArgumentException( 'invalid_size' );
		}
		$ids       = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'numberposts'    => 100,
				'fields'         => 'ids',
			)
		);
		$selection = get_option( 'wck_sizes', array() );
		$media     = array();
		foreach ( $ids as $id ) {
			$meta  = wp_get_attachment_metadata( $id );
			$bytes = (int) ( $meta['filesize'] ?? 0 );
			$width = (int) ( $meta['width'] ?? 0 );
			if ( $bytes <= 450000 && $width <= 1600 ) {
				continue;
			}
			$variant = image_get_intermediate_size( $id, $size );
			$media[] = array(
				'id'        => $id,
				'width'     => $width,
				'bytes'     => $bytes,
				'variant'   => $variant['width'] ?? 0,
				'candidate' => $variant && $variant['width'] < $width && ( $selection[ $id ] ?? '' ) !== $size,
				'current'   => $selection[ $id ] ?? '',
			);
		}
		return $media;
	}

	public static function status(): array {
		global $wpdb;
		$begin = hrtime( true );
		wc_get_products(
			array(
				'limit'  => 12,
				'return' => 'ids',
				'status' => 'publish',
			)
		);
		$duration = round( ( hrtime( true ) - $begin ) / 1000000, 2 );
		$last     = (int) get_option( 'wck_heartbeat_at', 0 );
		return array(
			'wp'                 => get_bloginfo( 'version' ),
			'php'                => PHP_VERSION,
			'wc'                 => WC_VERSION,
			'cron'               => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'external' : 'wp-cron',
			'heartbeat'          => $last ? max( 0, time() - $last ) : null,
			'database'           => (int) $wpdb->get_var(
				$wpdb->prepare(
					'SELECT SUM(data_length+index_length) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name LIKE %s',
					$wpdb->esc_like( $wpdb->prefix ) . '%'
				)
			),
			'integration_errors' => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE subject IN ('outgoing','incoming','delivery') AND outcome IN ('failed','retry','reconcile','invalid')",
					Store::table( 'event_log' )
				)
			),
			'last_slow_ms'       => (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT magnitude FROM %i WHERE subject='probe' AND magnitude>150 ORDER BY id DESC LIMIT 1",
					Store::table( 'event_log' )
				)
			),
			'query_ms'           => $duration,
			'object_cache'       => wp_using_ext_object_cache(),
			'page_cache'         => defined( 'WP_CACHE' ) && WP_CACHE && file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'images'             => self::scan( 'medium_large' ),
		);
	}

	public static function preview( string $size ): array {
		$plan = array(
			'size'   => $size,
			'images' => self::scan( $size ),
			'token'  => wp_generate_uuid4(),
		);
		set_transient( 'wck_dry_' . get_current_user_id(), $plan, 600 );
		Store::event( 'diagnostics', 'dry_run', count( $plan['images'] ) );
		return $plan;
	}

	public static function apply( string $token ): int {
		$key  = 'wck_dry_' . get_current_user_id();
		$plan = get_transient( $key );
		if ( ! $plan || ! hash_equals( $plan['token'], $token ) || self::scan( $plan['size'] ) !== $plan['images'] ) {
			throw new \InvalidArgumentException( 'preview_expired' );
		}
		delete_transient( $key );
		$selection = get_option( 'wck_sizes', array() );
		$count     = 0;
		foreach ( $plan['images'] as $image ) {
			if ( $image['candidate'] ) {
				$selection[ $image['id'] ] = $plan['size'];
				++$count;
			}
		}
		update_option( 'wck_sizes', $selection, false );
		Store::event( 'diagnostics', 'applied', $count );
		return $count;
	}

	public static function reset(): void {
		delete_option( 'wck_sizes' );
		delete_transient( 'wck_dry_' . get_current_user_id() );
		Store::event( 'diagnostics', 'reset' );
	}
}
