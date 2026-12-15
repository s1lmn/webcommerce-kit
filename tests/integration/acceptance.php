<?php
/**
 * Run only with wp eval-file --user=wck-admin against provisioned local fixtures.
 */
if ( ! defined( 'WP_CLI' ) || ! defined( 'WCK_DEMO' ) || ! WCK_DEMO || ! current_user_can( 'manage_options' ) || ! get_option( 'wck_demo_seeded' ) ) {
	throw new RuntimeException( 'Refusing to test an unmarked store' );
}
$checks = 0;
$verify = static function ( $condition, string $name ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $name );
	}
	++$checks;
	WP_CLI::log( 'PASS ' . $name );
};
$fixture = static fn( string $name ) => file_get_contents( getenv( 'WCK_ROOT' ) . '/demo/feeds/' . $name );
$admin = get_current_user_id();
$counts = static function () {
	return array( (int) wp_count_posts( 'product' )->publish, (int) wp_count_posts( 'product_variation' )->publish );
};
$go = static function ( $id ) {
	WCK\Catalog::control( $id, 'start' );
	for ( $i = 0; $i < 25 && 'running' === WCK\Catalog::run( $id )['status']; $i++ ) {
		WCK\Catalog::batch( $id );
	}
	return WCK\Catalog::run( $id );
};
$verify( 2 === (int) get_option( 'wck_schema' ) && 2 === WCK\Store::SCHEMA, 'versioned tables' );
$verify( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(), 'HPOS enabled' );
$verify( array( 200, 30 ) === $counts(), '200 unique products + 30 variations' );
$verify( 20 === count( get_users( array( 'role' => 'customer', 'fields' => 'ID' ) ) ), '20 synthetic accounts' );
$verify( 3 === count( get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) ) ), '3 populated categories' );
$verify( 3 === count( array_filter( array_map( static fn( $kind ) => wp_attachment_is_image( get_option( 'nord_drawing_' . $kind ) ), array( 'monitor', 'lamp', 'chair' ) ) ) ), '3 generated product images' );
$verify( wc_get_order( get_option( 'wck_sample_order' ) ) instanceof WC_Order, 'unpaid sample order via WC API' );
$full = WCK\Catalog::stage( $fixture( 'catalog.csv' ), 'csv' );
$verify( 0 === WCK\Catalog::run( $full )['failed'], 'repeat feed has no SKU or variation conflicts' );
$go( $full );
$verify( 230 === WCK\Catalog::run( $full )['done'] && array( 200, 30 ) === $counts(), 'same catalog can be reapplied without duplicates' );
$price_snapshot = static function () {
	$prices = array();
	for ( $i = 1; $i <= 190; ++$i ) {
		$sku = sprintf( 'NORD-%03d', $i );
		$prices[ $sku ] = wc_get_product( wc_get_product_id_by_sku( $sku ) )->get_regular_price();
	}
	return $prices;
};
$before = $price_snapshot();
$change = WCK\Catalog::stage( $fixture( 'update-20.csv' ), 'csv' );
$verify( $price_snapshot() === $before, 'preview leaves live catalog unchanged' );
$go( $change );
$after = $price_snapshot();
$verify( 20 === count( array_diff_assoc( $after, $before ) ) && 300 === (int) $after['NORD-004'] - (int) $before['NORD-004'], 'only 20 retail prices updated' );
$verify( 'done' === WCK\Catalog::control( $change, 'start' )['status'], 'duplicate start is inert' );
$go( WCK\Catalog::stage( $fixture( 'update-20.csv' ), 'csv' ) );
$verify( $after === $price_snapshot() && array( 200, 30 ) === $counts(), 'repeat price feed idempotent' );
// Commit a price edit and a sale-like stock decrement AFTER preview, before the batch.
$slice = implode( "\n", array_slice( explode( "\n", trim( $fixture( 'update-20.csv' ) ) ), 0, 4 ) ) . "\n";
$stale = WCK\Catalog::stage( $slice, 'csv' );
$sample_rows = WCK\Catalog::rows( $stale );
$verify( '13210' === (string) $sample_rows[0]['previous']['price'] && 21 === $sample_rows[0]['previous']['stock'] && ! isset( $sample_rows[0]['payload']['_basis'] ), 'preview surfaces source price and stock, not internal digests' );
$changed = wc_get_product( wc_get_product_id_by_sku( 'NORD-004' ) );
$changed->set_regular_price( '13333' );
$changed->save();
$sold = wc_get_product( wc_get_product_id_by_sku( 'NORD-005' ) );
wc_update_product_stock( $sold, 1, 'decrease' );
$stale_result = $go( $stale );
$verify( 'partial' === $stale_result['status'] && 2 === $stale_result['failed'] && 1 === $stale_result['done'], 'two stale rows skipped, unrelated SKU completed' );
$verify( array( 'stale_preview', 'stale_preview' ) === array_column( WCK\Catalog::rows( $stale, true ), 'reason' ), 'error CSV retains both stale preview reasons' );
$verify( 13333 === (int) wc_get_product( $changed->get_id() )->get_regular_price( 'edit' ) && 21 === wc_get_product( $sold->get_id() )->get_stock_quantity( 'edit' ), 'new price and intervening stock decrement preserved' );
$verify( 3 === $go( WCK\Catalog::stage( $slice, 'csv' ) )['done'] && $after === $price_snapshot() && 22 === wc_get_product( $sold->get_id() )->get_stock_quantity( 'edit' ), 'freshly reviewed fixture reapplies all three SKUs' );
$invalid = WCK\Catalog::stage( $fixture( 'invalid.csv' ), 'csv' );
$bad = $go( $invalid );
$errors = WCK\Catalog::rows( $invalid, true );
$verify( 4 === $bad['failed'] && 'partial' === $bad['status'] && 'missing_or_invalid_sku' === $errors[0]['reason'] && 'variation_conflict' === $errors[1]['reason'], 'missing SKU and variant conflicts retained in error export' );
foreach ( array( 'xml', 'yml' ) as $type ) {
	$sample = WCK\Catalog::stage( $fixture( 'sample.' . $type ), $type );
	$verify( 3 === $go( $sample )['done'], 'real ' . $type . ' import' );
}
foreach ( array( 'csv', 'yml' ) as $format ) {
	$export = WCK\Catalog::export( array( 'NORD-001', 'NORD-002', 'NORD-191', 'NORD-191-1' ), $format );
	$items = WCK\Feed::parse( $export, $format );
	$verify( 4 === count( $items ) && ! array_filter( array_column( $items, 'reason' ) ), $format . ' selection exports valid rows' );
}
$cancel = WCK\Catalog::stage( $fixture( 'sample.xml' ), 'xml' );
WCK\Catalog::control( $cancel, 'start' );
WCK\Catalog::control( $cancel, 'cancel' );
WCK\Catalog::batch( $cancel );
$verify( ! WCK\Catalog::run( $cancel )['done'] && 'cancelled' === WCK\Catalog::run( $cancel )['status'], 'late worker respects cancellation' );
WCK\Catalog::control( $cancel, 'erase' );
$verify( ! WCK\Store::trusted( 'https://example.test/feed.csv' ), 'remote feed disabled in demo' );
$monitor = wc_get_product( wc_get_product_id_by_sku( 'NORD-001' ) );
$variant = wc_get_product( wc_get_product_id_by_sku( 'NORD-191-1' ) );
foreach ( array( 'buyer-01' => array( 11520, 10586 ), 'buyer-11' => array( 10400, 10200 ), 'guest' => array( 12800, 12030 ) ) as $account => $expected ) {
	wp_set_current_user( 'guest' === $account ? 0 : username_exists( $account ) );
	$verify( $expected === array( (int) $monitor->get_price(), (int) $variant->get_price() ), 'server pricing: ' . $account );
}
wp_set_current_user( 0 );
$verify( 401 === rest_do_request( new WP_REST_Request( 'GET', '/webcommerce/v1/health' ) )->get_status(), 'no anonymous access to health' );
$forged = new WP_REST_Request( 'POST', '/webcommerce/v1/events' );
$forged->set_header( 'X-WC-Webhook-Topic', 'product.updated' );
$forged->set_header( 'X-WC-Webhook-Signature', 'invalid' );
$forged->set_body( '{"id":1}' );
$verify( 401 === rest_do_request( $forged )->get_status(), 'reject bad webhook signature' );
wp_set_current_user( $admin );
$verify( 200 === rest_do_request( new WP_REST_Request( 'GET', '/webcommerce/v1/health' ) )->get_status(), 'authorized health' );
$event_key = wp_generate_uuid4();
$event_id = WCK\Webhook::enqueue_product( 'NORD-001', $event_key );
$verify( $event_id === WCK\Webhook::enqueue_product( 'NORD-001', $event_key ), 'duplicate outbound request suppressed' );
$conflict = false;
try {
	WCK\Webhook::enqueue_product( 'NORD-002', $event_key );
} catch ( InvalidArgumentException $exception ) {
	$conflict = 'event_product_conflict' === $exception->getMessage();
}
$verify( $conflict && $event_id === WCK\Webhook::enqueue_product( 'NORD-001', $event_key ), 'request key cannot silently change product' );

global $wpdb;
$log = WCK\Store::table( 'event_log' );
$state = static function ( $id ) use ( $wpdb, $log ) {
	return $wpdb->get_var( $wpdb->prepare( 'SELECT outcome FROM %i WHERE id=%d', $log, $id ) );
};
$incoming = static function () use ( $wpdb, $log ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE subject='incoming'", $log ) );
};
$prior = $incoming();
WCK\Webhook::dispatch( $event_id );
$verify( 'delivered' === $state( $event_id ) && $incoming() === $prior + 1, 'native WC webhook delivered through in-process REST transport' );
$payload = wp_json_encode( array( 'action' => 'wc_wck_catalog', 'arg' => array( 'product_id' => $monitor->get_id(), 'event_id' => $event_id ) ) );
$signed = new WP_REST_Request( 'POST', '/webcommerce/v1/events' );
$signed->set_header( 'X-WC-Webhook-Topic', 'action.wc_wck_catalog' );
$signed->set_body( $payload );
$secret = hash_hmac( 'sha256', 'wck-demo', wp_salt( 'auth' ) );
$signed->set_header( 'X-WC-Webhook-Signature', base64_encode( hash_hmac( 'sha256', $payload, $secret, true ) ) );
$verify( true === rest_do_request( $signed )->get_data()['duplicate'] && $incoming() === $prior + 1, 'signed duplicate body suppressed' );
$rate_limit = static fn() => array( 'headers' => array( 'retry-after' => '20' ), 'response' => array( 'code' => 429, 'message' => 'fixture' ), 'body' => '', 'cookies' => array() );
add_filter( 'pre_http_request', $rate_limit, 2000 );
$limited = WCK\Webhook::enqueue_product( 'NORD-001', wp_generate_uuid4() );
WCK\Webhook::dispatch( $limited );
remove_filter( 'pre_http_request', $rate_limit, 2000 );
$scheduled = as_next_scheduled_action( 'wck_dispatch', array( $limited, 1 ), 'wck' );
$verify( 'retry_1' === $state( $limited ) && $scheduled >= time() + 18, '429 respects Retry-After with bounded retry' );
$timeout = static fn() => new WP_Error( 'timeout', 'test no response' );
add_filter( 'pre_http_request', $timeout, 2000 );
$ambiguous = WCK\Webhook::enqueue_product( 'NORD-001', wp_generate_uuid4() );
WCK\Webhook::dispatch( $ambiguous );
remove_filter( 'pre_http_request', $timeout, 2000 );
$verify( 'reconcile' === $state( $ambiguous ), 'ambiguous remote result held for reconciliation' );
$origin = get_attached_file( $monitor->get_image_id() );
$hash = hash_file( 'sha256', $origin );
WCK\Diagnostics::reset();
$status = WCK\Diagnostics::status();
$verify( 1 === count( $status['images'] ) && 2048 === $status['images'][0]['width'] && $status['integration_errors'] >= 2, 'audit detects oversized image and integration faults' );
$rejected = false;
try {
	WCK\Diagnostics::apply( 'no-preview' );
} catch ( InvalidArgumentException $error ) {
	$rejected = true;
}
$verify( $rejected, 'no change without dry run' );
$plan = WCK\Diagnostics::preview( 'medium' );
$verify( false === get_option( 'wck_sizes' ), 'dry run has no display side effects' );
$verify( 1 === WCK\Diagnostics::apply( $plan['token'] ) && $hash === hash_file( 'sha256', $origin ), 'display rule applied; identical original SHA-256' );
WCK\Diagnostics::reset();
$verify( false === get_option( 'wck_sizes' ), 'rules reversible' );
WP_CLI::success( $checks . ' local integration checks.' );
