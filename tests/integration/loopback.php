<?php
/**
 * Test only, WP-CLI. Replay one genuine WC-signed request through the local HTTP
 * server. No endpoint, message, transport policy or keys change in the plugin.
 */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'WCK_DEMO' ) || ! WCK_DEMO
	|| 'wck_a' !== DB_NAME || 'http://127.0.0.1:8505' !== get_site_url()
	|| ! get_option( 'wck_demo_seeded' ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Requires local shop A' );
}
$endpoint = '1' === getenv( 'WCK_CHECK_HTTP' )
	? 'http://127.0.0.1:8505/wp-json/webcommerce/v1/events'
	: 'http://127.0.0.1:8080/wp-json/webcommerce/v1/events';
global $wpdb;
$events = WCK\Store::table( 'event_log' );
$count  = static function () use ( $wpdb, $events ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE subject='incoming'", $events ) );
};
$before = $count();
$record = WCK\Webhook::enqueue_product( 'NORD-002', wp_generate_uuid4() );
$result = array();
// This hook sees the serialized, signed payload immediately before the normal
// in-process handler. Only the test process sends it over HTTP, twice.
$probe = static function ( $pre, $args, $url ) use ( $endpoint, $record, &$result ) {
	if ( WCK\Webhook::target() !== $url ) {
		return $pre;
	}
	$body = $args['body'];
	$headers = $args['headers'];
	if ( 'action.wc_wck_catalog' !== $headers['X-WC-Webhook-Topic']
		|| $record !== ( json_decode( $body, true )['arg']['event_id'] ?? null ) ) {
		throw new RuntimeException( 'Expected signed catalog event' );
	}
	foreach ( array( 'original', 'replay', 'invalid' ) as $kind ) {
		$signature = 'invalid' === $kind ? 'invalid' : $headers['X-WC-Webhook-Signature'];
		$curl = curl_init( $endpoint );
		curl_setopt_array(
			$curl,
			array(
				CURLOPT_HTTPHEADER => array(
					'Content-Type: application/json',
					'X-WC-Webhook-Topic: action.wc_wck_catalog',
					'X-WC-Webhook-Signature: ' . $signature,
				),
				CURLOPT_POSTFIELDS => $body,
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_PROXY => '',
				CURLOPT_CONNECTTIMEOUT => 2,
				CURLOPT_TIMEOUT => 8,
			)
		);
		$response = curl_exec( $curl );
		$result[] = array( curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ), json_decode( (string) $response, true )['duplicate'] ?? null );
		unset( $curl );
	}
	return $pre;
};
add_filter( 'pre_http_request', $probe, 999, 3 );
try {
	WCK\Webhook::dispatch( $record );
} finally {
	remove_filter( 'pre_http_request', $probe, 999 );
}
if ( array( array( 202, false ), array( 200, true ), array( 401, null ) ) !== $result || $before + 1 !== $count() ) {
	throw new RuntimeException( 'Local HTTP acceptance failed: ' . wp_json_encode( $result ) );
}
WP_CLI::log( 'PASS WC signed body over loopback HTTP: 202 accepted, 200 replay, 401 bad signature; one incoming event' );
