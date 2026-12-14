<?php
// Executed by wp eval-file only, never installed in a plugin or theme.
if ( ! defined( 'WP_CLI' ) || ! defined( 'WCK_DEMO' ) || ! WCK_DEMO || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Not a demo admin' );
}
if ( get_option( 'wck_catalog_ready' ) ) {
	WP_CLI::success( 'Catalog already seeded' );
	return;
}
$file = getenv( 'WCK_ROOT' ) . '/demo/feeds/catalog.csv';

$id = (int) get_option( 'wck_seed_job', 0 );
if ( ! $id ) {
	$id = WCK\Catalog::stage( file_get_contents( $file ), 'csv' );
	update_option( 'wck_seed_job', $id );
}
$start = WCK\Catalog::control( $id, 'start' );
if ( 230 !== $start['total'] || $start['failed'] ) {
	throw new RuntimeException( 'Catalog preflight failed' );
}
if ( $start['done'] < 20 ) {
	$started = hrtime( true );
	WCK\Catalog::batch( $id );
	WCK\Store::event( 'probe', 'first_20_skus', (int) round( ( hrtime( true ) - $started ) / 1000000 ) );
	$checkpoint = WCK\Catalog::control( $id, 'pause' );
	WCK\Catalog::batch( $id );
	if ( ! $checkpoint['done'] || WCK\Catalog::run( $id )['done'] !== $checkpoint['done'] ) {
		throw new RuntimeException( 'Unexpected checkpoint: ' . wp_json_encode( $checkpoint ) );
	}
	WP_CLI::log( 'Checkpoint confirmed: ' . $checkpoint['done'] . '/230. Resuming through Action Scheduler.' );
	WCK\Catalog::control( $id, 'start' );
}
// Under load Action Scheduler can return without work several times within the same second.
// Wait on elapsed time, preserving the job ID for a restart rather than spinning up another import.
$deadline = time() + 210;
$end = WCK\Catalog::run( $id );
while ( time() < $deadline && 'running' === $end['status'] ) {
	$previous = $end['done'];
	ActionScheduler::runner()->run();
	$end = WCK\Catalog::run( $id );
	if ( $end['done'] === $previous ) {
		usleep( 300000 );
	} else {
		WP_CLI::log( 'Ready: ' . $end['done'] );
	}
}
if ( 'done' !== $end['status'] || 230 !== $end['done'] ) {
	throw new RuntimeException( 'Check catalog queue: ' . wp_json_encode( $end ) );
}
update_option( 'wck_catalog_ready', $id );
delete_option( 'wck_seed_job' );
WP_CLI::success( 'Catalog loaded: 200 products + 30 variations.' );
