<?php
// Deliberately narrow portability probe: no exported credential or customer values.
if ( ! defined( 'WP_CLI' ) || ! defined( 'WCK_DEMO' ) || true !== WCK_DEMO ) {
	throw new RuntimeException( 'Not a demo store' );
}
$media_ids = get_posts( array(
	'post_type' => 'attachment', 'post_status' => 'inherit', 'fields' => 'ids', 'numberposts' => -1,
) );
$digests = array();
foreach ( $media_ids as $id ) {
	$file = get_attached_file( $id );
	if ( ! $file || ! is_file( $file ) ) {
		throw new RuntimeException( 'Missing media' );
	}
	$digests[] = hash_file( 'sha256', $file );
}
sort( $digests );
$orders = wc_get_orders( array(
	'status' => array_values( array_unique( array_merge( array_keys( wc_get_order_statuses() ), array( 'wc-wck-quote' ) ) ) ), 'type' => 'shop_order', 'return' => 'ids', 'limit' => -1,
) );
$products = wp_count_posts( 'product' );
$variants = wp_count_posts( 'product_variation' );
$data = array(
	'counts' => array(
		'products' => (int) $products->publish,
		'variations' => (int) $variants->publish,
		'orders' => count( $orders ),
		'media' => count( $media_ids ),
	),
	'media_sha256' => $digests,
	'sample' => array(
		'home' => home_url(),
		'siteurl' => get_option( 'siteurl' ),
		'serialized' => get_option( 'wck_url_probe' ),
		'product' => get_permalink( wc_get_product_id_by_sku( 'NORD-001' ) ),
		'image' => wp_get_attachment_url( get_option( 'nord_drawing_monitor' ) ),
	),
);
echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . PHP_EOL;
