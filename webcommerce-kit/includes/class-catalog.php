<?php
/**
 * Staged import and resumable, bounded WooCommerce CRUD writes.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Catalog {
	public static function stage( string $data, string $format, array $mapping = array() ): int {
		global $wpdb;
		$items   = Feed::parse( $data, $format, $mapping );
		$parents = array();
		$invalid = 0;
		foreach ( $items as &$item ) {
			$product = $item['product'];
			if ( ! $item['reason'] ) {
				$item['reason'] = self::conflict( $product, $parents );
			}
			if ( $item['reason'] ) {
				++$invalid;
			} else {
				$item['product']['_basis'] = self::snapshot( $product['sku'] );
				if ( 'variable' === $product['type'] ) {
					$parents[ strtolower( $product['sku'] ) ] = true;
				}
			}
		}
		unset( $item );
		ksort( $mapping );
		$profile = wp_json_encode(
			array(
				'format'  => $format,
				'mapping' => $mapping,
			)
		);
		$digest  = hash( 'sha256', $profile );
		$wpdb->query( 'START TRANSACTION' );
		try {
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (map_hash, mapping) VALUES (%s, %s) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',
					Store::table( 'import_profile' ),
					$digest,
					$profile
				)
			);
			$profile_id = (int) $wpdb->insert_id;
			if ( ! $profile_id ) {
				throw new \RuntimeException( 'profile_failed' );
			}
			$id = Store::insert(
				'import_run',
				array(
					'created_at' => current_time( 'mysql', true ),
					'owner_id'   => get_current_user_id(),
					'profile_id' => $profile_id,
					'checksum'   => hash( 'sha256', $data ),
					'status'     => 'preview',
					'total'      => count( $items ),
					'failed'     => $invalid,
				)
			);
			foreach ( $items as $item ) {
				$product = $item['product'];
				Store::insert(
					'import_item',
					array(
						'run_id'  => $id,
						'line_no' => $item['line'],
						'sku'     => Feed::sku( $product['sku'] ) ? $product['sku'] : '',
						'payload' => $item['reason'] ? '{}' : wp_json_encode( $product ),
						'status'  => $item['reason'] ? 'failed' : 'ready',
						'reason'  => $item['reason'],
					)
				);
			}
			Store::event( 'preview', $invalid ? 'invalid_rows' : 'ok', $id );
			$wpdb->query( 'COMMIT' );
			return $id;
		} catch ( \Throwable $error ) {
			$wpdb->query( 'ROLLBACK' );
			throw $error;
		}
	}

	/** Capture raw store values, not the current customer's contract discount. */
	private static function snapshot( string $sku ): array {
		$id      = wc_get_product_id_by_sku( $sku );
		$product = $id ? wc_get_product( $id ) : false;
		if ( ! $product ) {
			return array( 'version' => 'absent' );
		}
		$base = array(
			$id,
			$product->get_type(),
			$product->get_status( 'edit' ),
			$product->get_name( 'edit' ),
			$product->get_category_ids( 'edit' ),
			$product->get_parent_id( 'edit' ),
		);
		$view = array();
		// Parent price and stock derive from variations; this importer never sets them.
		if ( ! $product->is_type( 'variable' ) ) {
			$view['price'] = $product->get_regular_price( 'edit' );
			$view['stock'] = $product->get_stock_quantity( 'edit' );
			$base[]        = $product->get_manage_stock( 'edit' );
			$base[]        = $product->get_stock_status( 'edit' );
			$base[]        = $product->get_sale_price( 'edit' );
		}
		if ( $product->is_type( 'variation' ) ) {
			$base[] = $product->get_attributes( 'edit' );
		}
		$view['version'] = hash( 'sha256', wp_json_encode( array( $base, $view ) ) );
		return $view;
	}

	private static function conflict( array $item, array $parents = array() ): string {
		$id       = wc_get_product_id_by_sku( $item['sku'] );
		$existing = $id ? wc_get_product( $id ) : false;
		if ( $existing && ( ! $existing->is_type( $item['type'] ) || 'publish' !== $existing->get_status() ) ) {
			return 'sku_conflict';
		}
		if ( 'variation' === $item['type'] ) {
			$parent_id = wc_get_product_id_by_sku( $item['parent'] );
			if ( ! $parent_id && ! $existing && isset( $parents[ strtolower( $item['parent'] ) ] ) ) {
				return '';
			}
			$parent = $parent_id ? wc_get_product( $parent_id ) : false;
			if ( ! $parent || ! $parent->is_type( 'variable' ) || 'publish' !== $parent->get_status()
				|| ( $existing && $existing->get_parent_id() !== $parent_id ) ) {
				return 'variation_conflict';
			}
			foreach ( $parent->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( $child && $child_id !== $id && mb_strtolower( $child->get_attribute( 'finish' ) ) === mb_strtolower( $item['option'] ) ) {
					return 'variation_conflict';
				}
			}
		}
		return '';
	}

	public static function run( int $id ): array {
		global $wpdb;
		$run = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Store::table( 'import_run' ), $id ), ARRAY_A );
		if ( ! $run ) {
			throw new \InvalidArgumentException( 'missing_run' );
		}
		foreach ( array( 'id', 'owner_id', 'total', 'done', 'failed', 'attempt' ) as $field ) {
			$run[ $field ] = (int) $run[ $field ];
		}
		return $run;
	}

	public static function rows( int $id, bool $errors = false ): array {
		global $wpdb;
		if ( $errors ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT line_no,sku,reason FROM %i WHERE run_id=%d AND status='failed' ORDER BY line_no",
					Store::table( 'import_item' ),
					$id
				),
				ARRAY_A
			);
		}
		$items = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT line_no,sku,status,reason,payload FROM %i WHERE run_id=%d ORDER BY reason DESC,line_no LIMIT 15',
				Store::table( 'import_item' ),
				$id
			),
			ARRAY_A
		);
		foreach ( $items as &$item ) {
			$item['payload'] = json_decode( $item['payload'], true );
			if ( isset( $item['payload']['_basis'] ) ) {
				$item['previous'] = array_intersect_key( $item['payload']['_basis'], array_flip( array( 'price', 'stock' ) ) );
				unset( $item['payload']['_basis'] );
			}
		}
		return $items;
	}

	/** State transition is conditional, so a duplicate POST cannot replay a completed job. */
	public static function control( int $id, string $command ): array {
		global $wpdb;
		$run = self::run( $id );
		if ( get_current_user_id() !== $run['owner_id'] && ! current_user_can( 'wck_config' ) ) {
			throw new \InvalidArgumentException( 'not_owner' );
		}
		if ( 'erase' === $command && in_array( $run['status'], array( 'preview', 'done', 'partial', 'cancelled' ), true ) ) {
			$wpdb->delete( Store::table( 'import_item' ), array( 'run_id' => $id ) );
			$wpdb->delete( Store::table( 'import_run' ), array( 'id' => $id ) );
			Store::event( 'erase', 'history_only', $id );
			return array();
		}
		$next = match ( $command ) {
			'start' => 'running',
			'pause' => 'paused',
			'cancel' => 'cancelled',
			default => throw new \InvalidArgumentException( 'invalid_transition' ),
		};
		$old = $run['status'];
		if ( $next === $old || ( 'start' === $command && in_array( $old, array( 'done', 'partial' ), true ) ) ) {
			return $run;
		}
		$allowed = array(
			'preview' => array( 'running', 'cancelled' ),
			'running' => array( 'paused', 'cancelled' ),
			'paused'  => array( 'running', 'cancelled' ),
		);
		if ( ! in_array( $next, $allowed[ $old ] ?? array(), true ) ) {
			throw new \InvalidArgumentException( 'invalid_transition' );
		}
		$changed = $wpdb->update(
			Store::table( 'import_run' ),
			array(
				'status'  => $next,
				'attempt' => 0,
			),
			array(
				'id'     => $id,
				'status' => $old,
			)
		);
		if ( $changed ) {
			Store::event( 'import', $next, $id );
			if ( 'running' === $next ) {
				self::schedule( $id );
			} else {
				as_unschedule_all_actions( 'wck_batch', array( $id ), 'wck' );
			}
		}
		return self::run( $id );
	}

	private static function schedule( int $id, int $delay = 0 ): void {
		global $wpdb;
		if ( ! as_schedule_single_action( time() + $delay, 'wck_batch', array( $id ), 'wck' ) ) {
			$wpdb->update(
				Store::table( 'import_run' ),
				array( 'status' => 'paused' ),
				array(
					'id'     => $id,
					'status' => 'running',
				)
			);
			throw new \RuntimeException( 'queue_failed' );
		}
	}

	public static function batch( int $id ): void {
		global $wpdb;
		if ( ! Store::lock( 'catalog' ) ) {
			self::schedule( $id, wp_rand( 2, 5 ) );
			return;
		}
		$started = microtime( true );
		$jobs    = Store::table( 'import_run' );
		$items   = Store::table( 'import_item' );
		try {
			$run = self::run( $id );
			if ( 'running' !== $run['status'] ) {
				return;
			}
			// Crash safety: this delayed action is cleared only on a clean checkpoint.
			self::schedule( $id, 120 );
			$limit   = max( 1, min( 40, (int) get_option( 'wck_batch_size', 20 ) ) );
			$pending = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id,payload FROM %i WHERE run_id=%d AND status='ready' ORDER BY line_no LIMIT %d",
					$items,
					$id,
					$limit
				),
				ARRAY_A
			);
			foreach ( $pending as $row ) {
				if ( 'running' !== self::run( $id )['status'] || microtime( true ) - $started > 15 ) {
					break;
				}
				$product = json_decode( $row['payload'], true );
				$reason  = self::conflict( $product );
				if ( '' === $reason ) {
					// Never silently approve a queued job from before the snapshot feature.
					if ( ! isset( $product['_basis']['version'] ) ) {
						$reason = 'fresh_preview_required';
					} elseif ( self::snapshot( $product['sku'] )['version'] !== $product['_basis']['version'] ) {
						$reason = 'stale_preview';
					}
				}
				if ( '' === $reason ) {
					unset( $product['_basis'] );
					self::upsert( $product, $id );
				}
				$wpdb->update(
					$items,
					array(
						'status' => $reason ? 'failed' : 'done',
						'reason' => $reason,
					),
					array( 'id' => $row['id'] )
				);
			}
			$counts = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT SUM(status='done') AS processed, SUM(status='failed') AS errors FROM %i WHERE run_id=%d",
					$items,
					$id
				),
				ARRAY_A
			);
			$done   = (int) $counts['processed'];
			$failed = (int) $counts['errors'];
			$wpdb->update(
				$jobs,
				array(
					'done'    => $done,
					'failed'  => $failed,
					'attempt' => 0,
				),
				array( 'id' => $id )
			);
			as_unschedule_all_actions( 'wck_batch', array( $id ), 'wck' );
			if ( 'running' !== self::run( $id )['status'] ) {
				return;
			}
			if ( $done + $failed === $run['total'] ) {
				$status = $failed ? 'partial' : 'done';
				$wpdb->update(
					$jobs,
					array( 'status' => $status ),
					array(
						'id'     => $id,
						'status' => 'running',
					)
				);
				Store::event( 'import', $status, $id );
			} else {
				self::schedule( $id );
			}
		} catch ( \Throwable $error ) {
			$attempt = ( $run['attempt'] ?? 0 ) + 1;
			$wpdb->update( $jobs, array( 'attempt' => $attempt ), array( 'id' => $id ) );
			as_unschedule_all_actions( 'wck_batch', array( $id ), 'wck' );
			if ( $attempt <= 3 && isset( $run ) && 'running' === self::run( $id )['status'] ) {
				self::schedule( $id, 2 ** $attempt + wp_rand( 0, 3 ) );
				Store::event( 'import', 'retry', $id );
			} else {
				$wpdb->update(
					$jobs,
					array( 'status' => 'paused' ),
					array(
						'id'     => $id,
						'status' => 'running',
					)
				);
				Store::event( 'import', 'check_catalog', $id );
			}
		} finally {
			Store::unlock( 'catalog' );
		}
	}

	private static function upsert( array $row, int $run ): void {
		global $wpdb;
		$id      = wc_get_product_id_by_sku( $row['sku'] );
		$product = $id ? wc_get_product( $id ) : match ( $row['type'] ) {
			'variation' => new \WC_Product_Variation(),
			'variable' => new \WC_Product_Variable(),
			default => new \WC_Product_Simple(),
		};
		$product->set_sku( $row['sku'] );
		$product->set_name( $row['name'] );
		$product->set_status( 'publish' );
		if ( 'variation' === $row['type'] ) {
			$parent     = wc_get_product( wc_get_product_id_by_sku( $row['parent'] ) );
			$attributes = $parent->get_attributes();
			$attribute  = $attributes['finish'] ?? new \WC_Product_Attribute();
			$attribute->set_name( 'Finish' );
			$attribute->set_visible( true );
			$attribute->set_variation( true );
			$attribute->set_options( array_values( array_unique( array_merge( $attribute->get_options(), array( $row['option'] ) ) ) ) );
			$attributes['finish'] = $attribute;
			$parent->set_attributes( $attributes );
			$parent->save();
			$product->set_parent_id( $parent->get_id() );
			$product->set_attributes( array( 'finish' => $row['option'] ) );
		} else {
			$category = term_exists( $row['category'], 'product_cat' );
			if ( ! $category ) {
				$category = wp_insert_term( $row['category'], 'product_cat' );
			}
			if ( is_wp_error( $category ) ) {
				throw new \RuntimeException( 'category_failed' );
			}
			$product->set_category_ids( array( (int) $category['term_id'] ) );
		}
		if ( 'variable' !== $row['type'] ) {
			$product->set_regular_price( $row['price'] );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $row['stock'] );
			$product->set_stock_status( (int) $row['stock'] > 0 ? 'instock' : 'outofstock' );
		}
		$id = $product->save();
		if ( ! $id ) {
			throw new \RuntimeException( 'write_failed' );
		}
		if ( 'variation' === $row['type'] ) {
			\WC_Product_Variable::sync( $product->get_parent_id() );
		}
		$wpdb->replace(
			Store::table( 'external_id_map' ),
			array(
				'sku'        => $row['sku'],
				'product_id' => $id,
				'run_id'     => $run,
			)
		);
	}

	public static function export( array $skus, string $format ): string {
		if ( ! $skus || count( $skus ) > Feed::MAX_ROWS || ! in_array( $format, array( 'csv', 'yml' ), true ) ) {
			throw new \InvalidArgumentException( 'invalid_selection' );
		}
		$rows = array();
		foreach ( array_unique( $skus ) as $sku ) {
			$id      = Feed::sku( $sku ) ? wc_get_product_id_by_sku( $sku ) : 0;
			$product = $id ? wc_get_product( $id ) : false;
			if ( ! $product || 'publish' !== $product->get_status() ) {
				throw new \InvalidArgumentException( 'unknown_sku' );
			}
			$parent     = $product->is_type( 'variation' ) ? wc_get_product( $product->get_parent_id() ) : null;
			$categories = ( $parent ?? $product )->get_category_ids();
			$category   = get_term( $categories[0] ?? 0, 'product_cat' );
			$price      = $product->is_type( 'variable' ) ? $product->get_variation_regular_price( 'min' ) : $product->get_regular_price( 'edit' );
			$quantity   = $product->get_stock_quantity();
			if ( $product->is_type( 'variable' ) ) {
				$quantity = array_sum( array_map( static fn( $variant ) => wc_get_product( $variant )->get_stock_quantity(), $product->get_children() ) );
			}
			$rows[] = array(
				'sku'      => $product->get_sku(),
				'name'     => $product->get_name(),
				'price'    => $price,
				'stock'    => $quantity,
				'category' => $category->name ?? '',
				'type'     => $product->get_type(),
				'parent'   => $parent ? $parent->get_sku() : '',
				'option'   => $parent ? $product->get_attribute( 'finish' ) : '',
			);
		}
		$file = 'csv' === $format ? Feed::csv( Feed::FIELDS, $rows ) : Feed::yml( $rows, get_bloginfo( 'name' ), home_url( '/' ), get_woocommerce_currency() );
		Store::event( 'export', $format, count( $rows ) );
		return $file;
	}
}
