<?php
// Router for a local PHP development server, never used in Apache.
$path = rawurldecode( parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$root = realpath( $_SERVER['DOCUMENT_ROOT'] );
$file = realpath( $root . $path );
if ( $file && str_starts_with( $file, $root . '/' ) && ( is_file( $file ) || is_dir( $file ) ) ) {
	return false;
}
require $root . '/index.php';
