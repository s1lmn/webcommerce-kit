<?php
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
[ , $origin, $copy, $old, $new ] = $argv;
$read = static fn( $file ) => json_decode( file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
$before = $read( $origin );
$after = $read( $copy );
$summary = array(
	'before' => $before['counts'], 'after' => $after['counts'],
	'counts_match' => $before['counts'] === $after['counts'],
	'media_digests_match' => $before['media_sha256'] === $after['media_sha256'],
	'old_url_in_sample' => str_contains( json_encode( $after['sample'], JSON_UNESCAPED_SLASHES ), $old ),
	'serialized_urls_replaced' => ( $after['sample']['serialized']['nested']['cart'] ?? null ) === $new . '/cart/' && ( $after['sample']['serialized']['shop'] ?? null ) === $new . '/shop/',
	'new_origin' => $new === $after['sample']['home'] && $new === $after['sample']['siteurl'],
);
$ok = $summary['counts_match'] && $summary['media_digests_match'] && ! $summary['old_url_in_sample'] && $summary['serialized_urls_replaced'] && $summary['new_origin'];
echo json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
if ( ! $ok ) {
	fwrite( STDERR, "Restore verification failed\n" );
	exit( 1 );
}
