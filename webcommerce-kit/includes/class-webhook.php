<?php
/**
 * WooCommerce-native signed delivery; only IDs leave the site, never customer data.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Webhook extends \WC_Webhook {
	private int $response_status = 0;
	private string $retry_after  = '';

	public static function demo(): bool {
		return defined( 'WCK_DEMO' ) && WCK_DEMO;
	}

	private static function secret(): string {
		if ( self::demo() ) {
			return hash_hmac( 'sha256', 'wck-demo', wp_salt( 'auth' ) );
		}
		return defined( 'WCK_WEBHOOK_KEY' ) && is_string( WCK_WEBHOOK_KEY ) && strlen( WCK_WEBHOOK_KEY ) >= 32 ? WCK_WEBHOOK_KEY : '';
	}

	public static function target(): string {
		if ( self::demo() ) {
			return 'https://relay.example.invalid/webcommerce';
		}
		return self::secret() && defined( 'WCK_WEBHOOK_URL' ) && Store::trusted( WCK_WEBHOOK_URL ) ? WCK_WEBHOOK_URL : '';
	}

	public static function signed( \WP_REST_Request $request ): bool {
		$body = $request->get_body();
		if ( ! self::secret() || strlen( $body ) > 65536 || ! in_array( $request->get_header( 'X-WC-Webhook-Topic' ), array( 'action.wc_wck_catalog', 'product.updated' ), true ) ) {
			return false;
		}
		$signature = base64_encode( hash_hmac( 'sha256', $body, self::secret(), true ) );
		return hash_equals( $signature, (string) $request->get_header( 'X-WC-Webhook-Signature' ) );
	}

	public static function accept( \WP_REST_Request $request ) {
		global $wpdb;
		$input      = json_decode( $request->get_body(), true );
		$product_id = 'product.updated' === $request->get_header( 'X-WC-Webhook-Topic' ) ? ( $input['id'] ?? null ) : ( $input['arg']['product_id'] ?? null );
		if ( ! is_int( $product_id ) || $product_id < 1 ) {
			return new \WP_Error( 'bad_event', 'Invalid payload', array( 'status' => 422 ) );
		}
		$key = hash( 'sha256', 'incoming:' . $request->get_body() );
		if ( ! Store::lock( $key ) ) {
			return new \WP_Error( 'busy', 'Retry later', array( 'status' => 429 ) );
		}
		try {
			$seen = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT id FROM %i WHERE dedupe=%s',
					Store::table( 'event_log' ),
					$key
				)
			);
			if ( ! $seen ) {
				Store::event( 'incoming', 'verified', $product_id, $key );
			}
			return new \WP_REST_Response( array( 'duplicate' => (bool) $seen ), $seen ? 200 : 202 );
		} finally {
			Store::unlock( $key );
		}
	}

	public static function enqueue_product( string $sku, string $request_id ): int {
		global $wpdb;
		$product_id = Feed::sku( $sku ) ? wc_get_product_id_by_sku( $sku ) : 0;
		if ( ! self::target() || ! $product_id || ! wp_is_uuid( $request_id, 4 ) ) {
			throw new \InvalidArgumentException( 'invalid_target' );
		}
		$key = hash( 'sha256', 'outgoing:' . $request_id );
		if ( ! Store::lock( $key ) ) {
			throw new \RuntimeException( 'busy' );
		}
		try {
			$found = $wpdb->get_row( $wpdb->prepare( 'SELECT id, magnitude FROM %i WHERE dedupe=%s', Store::table( 'event_log' ), $key ) );
			if ( $found ) {
				if ( (int) $found->magnitude !== $product_id ) {
					throw new \InvalidArgumentException( 'event_product_conflict' );
				}
				return (int) $found->id;
			}
			$id = Store::event( 'outgoing', 'queued', $product_id, $key );
			if ( ! as_schedule_single_action( time(), 'wck_dispatch', array( $id, 0 ), 'wck' ) ) {
				$wpdb->update( Store::table( 'event_log' ), array( 'outcome' => 'failed' ), array( 'id' => $id ) );
				throw new \RuntimeException( 'queue_failed' );
			}
			return $id;
		} finally {
			Store::unlock( $key );
		}
	}

	/** Do not let the default transport logger persist request headers or bodies. */
	public function log_delivery( $delivery_id, $request, $response, $duration ) {
		$this->response_status = (int) wp_remote_retrieve_response_code( $response );
		$this->retry_after     = (string) wp_remote_retrieve_header( $response, 'retry-after' );
	}

	public static function delay( int $attempt, string $retry ): int {
		$server = is_numeric( $retry ) ? (int) $retry : max( 0, (int) strtotime( $retry ) - time() );
		return max( $server, 2 ** ( $attempt + 1 ) + wp_rand( 0, 3 ) );
	}

	/** Demo intercepts the exact synthetic endpoint; the native WC payload passes through REST. */
	public static function local( $pre, $args, $url ) {
		if ( ! self::demo() || self::target() !== $url ) {
			return $pre;
		}
		$request = new \WP_REST_Request( 'POST', '/webcommerce/v1/events' );
		foreach ( $args['headers'] as $name => $value ) {
			$request->set_header( $name, $value );
		}
		$request->set_body( $args['body'] );
		$response = rest_do_request( $request );
		return array(
			'headers'  => array(),
			'cookies'  => array(),
			'body'     => wp_json_encode( $response->get_data() ),
			'response' => array(
				'code'    => $response->get_status(),
				'message' => 'Local',
			),
		);
	}

	public static function dispatch( int $id, int $attempt = 0 ): void {
		global $wpdb;
		$table    = Store::table( 'event_log' );
		$expected = $attempt ? 'retry_' . $attempt : 'queued';
		$claimed  = $wpdb->update(
			$table,
			array( 'outcome' => 'reconcile' ),
			array(
				'id'      => $id,
				'subject' => 'outgoing',
				'outcome' => $expected,
			)
		);
		if ( ! $claimed || ! self::target() ) {
			return;
		}
		$product_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT magnitude FROM %i WHERE id=%d', $table, $id ) );
		$hook       = new self();
		$hook->set_topic( 'action.wc_wck_catalog' );
		$hook->set_api_version( 'wp_api_v3' );
		$hook->set_delivery_url( self::target() );
		$hook->set_secret( self::secret() );
		$short_timeout = static function ( $args ) {
			$args['timeout'] = 8;
			return $args;
		};
		add_filter( 'woocommerce_webhook_http_args', $short_timeout );
		add_filter( 'pre_http_request', array( self::class, 'local' ), 1000, 3 );
		try {
			$hook->deliver(
				array(
					'product_id' => $product_id,
					'event_id'   => $id,
				)
			);
		} catch ( \Throwable $error ) {
			Store::event( 'delivery', 'reconcile', $id );
			return;
		} finally {
			remove_filter( 'woocommerce_webhook_http_args', $short_timeout );
			remove_filter( 'pre_http_request', array( self::class, 'local' ), 1000 );
		}
		$code    = $hook->response_status;
		$outcome = $code >= 200 && $code < 300 ? 'delivered' : ( $code ? 'failed' : 'reconcile' );
		if ( ( 429 === $code || $code >= 500 ) && $attempt < 3 ) {
			$delay = self::delay( $attempt, $hook->retry_after );
			if ( $delay <= DAY_IN_SECONDS && as_schedule_single_action( time() + $delay, 'wck_dispatch', array( $id, $attempt + 1 ), 'wck' ) ) {
				$outcome = 'retry_' . ( $attempt + 1 );
				Store::event( 'delivery', 'retry', $code );
			}
		}
		$wpdb->update( $table, array( 'outcome' => $outcome ), array( 'id' => $id ) );
	}
}
