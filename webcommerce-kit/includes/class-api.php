<?php
/**
 * Restricted WordPress REST interface.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Api {
	public static function register(): void {
		foreach ( array(
			array( '/health', 'GET', 'wck_view', 'health' ),
			array( '/imports/preview', 'POST', 'wck_manage', 'preview' ),
			array( '/imports', 'POST', 'wck_manage', 'control' ),
			array( '/imports/(?P<id>\d+)', 'GET', 'wck_view', 'run' ),
			array( '/events', 'POST', 'signature', 'events' ),
		) as [ $path, $method, $permission, $command ] ) {
			register_rest_route(
				'webcommerce/v1',
				$path,
				array(
					'methods'             => $method,
					'permission_callback' => static function ( $request ) use ( $permission, $method ) {
						if ( 'signature' === $permission ) {
							return Webhook::signed( $request );
						}
						if ( ! current_user_can( $permission ) ) {
							return false;
						}
						// Mutations require a logged-in user AND wp_rest nonce, not a URL token.
						return 'GET' === $method || (bool) wp_verify_nonce( $request->get_header( 'X-WP-Nonce' ) ?? '', 'wp_rest' );
					},
					'callback'            => static fn( $request ) => self::handle( $command, $request ),
				)
			);
		}
	}

	private static function handle( string $command, \WP_REST_Request $request ) {
		if ( ! Store::rate_limit( 'api_' . $command, 'preview' === $command ? 8 : 90 ) ) {
			return new \WP_REST_Response( array( 'code' => 'rate_limit' ), 429, array( 'Retry-After' => '60' ) );
		}
		if ( 'events' === $command ) {
			return Webhook::accept( $request );
		}
		if ( strlen( $request->get_body() ) > Feed::MAX_BYTES + 65536 ) {
			return new \WP_Error( 'too_large', 'Upload limit', array( 'status' => 413 ) );
		}
		try {
			switch ( $command ) {
				case 'health':
					return array(
						'ready'   => Store::SCHEMA === (int) get_option( 'wck_schema' ),
						'queue'   => function_exists( 'as_schedule_single_action' ),
						'version' => VERSION,
					);
				case 'preview':
					$id = Catalog::stage( (string) $request['content'], (string) $request['format'], (array) ( $request['mapping'] ?? array() ) );
					return new \WP_REST_Response(
						array(
							'job'    => Catalog::run( $id ),
							'sample' => Catalog::rows( $id ),
						),
						201
					);
				case 'control':
					return new \WP_REST_Response( Catalog::control( absint( $request['id'] ), (string) ( $request['command'] ?? 'start' ) ), 202 );
				case 'run':
					$run = Catalog::run( absint( $request['id'] ) );
					unset( $run['owner_id'], $run['checksum'] );
					return $run;
			}
		} catch ( \InvalidArgumentException $error ) {
			return new \WP_Error( 'invalid_request', $error->getMessage(), array( 'status' => 'not_owner' === $error->getMessage() ? 403 : 422 ) );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'processing_error', 'Request not processed', array( 'status' => 500 ) );
		}
		return new \WP_Error( 'invalid_request', 'Unknown command', array( 'status' => 400 ) );
	}
}
