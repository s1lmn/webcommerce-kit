<?php
/**
 * Catalog, cart and quote policy. Browser input never sets the contract amount.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Pricing {
	public const TIERS = array( 'studio', 'office' );

	public static function register(): void {
		foreach ( array( 'woocommerce_product_get_price', 'woocommerce_product_variation_get_price', 'woocommerce_variation_prices_price' ) as $filter ) {
			add_filter( $filter, array( self::class, 'price' ), 90, 2 );
		}
		add_filter(
			'woocommerce_get_variation_prices_hash',
			static function ( $hash ) {
				$hash['wck'] = self::tier() . ':' . get_option( 'wck_rule_revision', 0 );
				return $hash;
			}
		);
		add_action( 'woocommerce_check_cart_items', array( self::class, 'check' ) );
		add_action( 'woocommerce_checkout_process', array( self::class, 'check' ) );
		add_action(
			'woocommerce_cart_has_errors',
			static function () {
				foreach ( self::violations( WC()->cart ) as $issue ) {
					wc_print_notice( esc_html( $issue ), 'error' );
				}
			}
		);
		add_action(
			'woocommerce_store_api_cart_errors',
			static function ( $errors, $cart ) {
				foreach ( self::violations( $cart ) as $message ) {
					$errors->add( 'wck_pack', $message );
				}
			},
			10,
			2
		);
		add_action( 'woocommerce_single_product_summary', array( self::class, 'badge' ), 21 );
		add_action( 'woocommerce_after_cart_totals', array( self::class, 'form' ) );
		add_action( 'template_redirect', array( self::class, 'request' ) );
		add_action(
			'init',
			static function () {
				register_post_status(
					'wc-wck-quote',
					array(
						'label'                     => text( 'Запрос КП', 'Quote request' ),
						'public'                    => false,
						'exclude_from_search'       => true,
						'show_in_admin_all_list'    => true,
						'show_in_admin_status_list' => true,
						/* translators: %s: number of quote requests. */
						'label_count'               => _n_noop( 'Quote <span class="count">(%s)</span>', 'Quotes <span class="count">(%s)</span>', 'webcommerce-kit' ),
					)
				);
			}
		);
		add_filter(
			'wc_order_statuses',
			static function ( $statuses ) {
				$statuses['wc-wck-quote'] = text( 'Запрос КП', 'Quote request' );
				return $statuses;
			}
		);
	}

	public static function tier(): string {
		$user  = get_current_user_id();
		$value = $user ? get_user_meta( $user, '_wck_tier', true ) : '';
		return in_array( $value, self::TIERS, true ) ? $value : '';
	}

	public static function assign( int $customer_id, string $tier ): void {
		$customer = get_userdata( $customer_id );
		if ( ! $customer || ! in_array( 'customer', $customer->roles, true ) || ( '' !== $tier && ! in_array( $tier, self::TIERS, true ) ) ) {
			throw new \InvalidArgumentException( 'invalid_customer' );
		}
		update_user_meta( $customer_id, '_wck_tier', $tier );
		Store::event( 'customer_group', $tier ? $tier : 'retail' );
	}

	public static function set( string $tier, string $sku, string $fixed, string $percent, int $minimum ): void {
		global $wpdb;
		if ( ! in_array( $tier, self::TIERS, true ) || ! Feed::sku( $sku ) || ! wc_get_product_id_by_sku( $sku )
			|| $minimum < 1 || $minimum > 10000 || ! preg_match( '/^\d{1,2}(?:\.\d{1,2})?$/D', $percent )
			|| ( '' !== $fixed && ( ! preg_match( '/^\d{1,9}(?:\.\d{1,2})?$/D', $fixed ) || (float) $fixed <= 0 || (float) $percent > 0 ) ) ) {
			throw new \InvalidArgumentException( 'invalid_rule' );
		}
		$ok = $wpdb->replace(
			Store::table( 'price_rule' ),
			array(
				'tier'    => $tier,
				'sku'     => $sku,
				'fixed'   => '' === $fixed ? null : $fixed,
				'percent' => $percent,
				'minimum' => $minimum,
			)
		);
		if ( ! $ok ) {
			throw new \RuntimeException( 'storage_failed' );
		}
		update_option( 'wck_rule_revision', wp_generate_uuid4(), false );
		Store::event( 'pricing', 'saved' );
	}

	public static function remove( int $id ): void {
		global $wpdb;
		$wpdb->delete( Store::table( 'price_rule' ), array( 'id' => $id ) );
		update_option( 'wck_rule_revision', wp_generate_uuid4(), false );
		Store::event( 'pricing', 'removed' );
	}

	private static function rule( \WC_Product $product ): ?array {
		global $wpdb;
		$tier = self::tier();
		if ( ! $tier ) {
			return null;
		}
		$skus = array( $product->get_sku( 'edit' ) );
		if ( $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				$skus[] = $parent->get_sku();
			}
		}
		foreach ( $skus as $sku ) {
			$row = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT fixed,percent,minimum FROM %i WHERE tier=%s AND sku=%s',
					Store::table( 'price_rule' ),
					$tier,
					$sku
				),
				ARRAY_A
			);
			if ( $row ) {
				return $row;
			}
		}
		return null;
	}

	public static function minimum( \WC_Product $product ): int {
		return (int) ( self::rule( $product )['minimum'] ?? 1 );
	}

	public static function amount( string $regular, array $rule, int $decimals ): string {
		$price = null !== $rule['fixed'] ? (float) $rule['fixed'] : (float) $regular * ( 1 - (float) $rule['percent'] / 100 );
		return number_format( round( $price, $decimals ), $decimals, '.', '' );
	}

	public static function price( $current, \WC_Product $product ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || $product->is_type( 'variable' ) ) {
			return $current;
		}
		$rule    = self::rule( $product );
		$regular = $product->get_regular_price( 'edit' );
		return $rule && '' !== $regular ? self::amount( $regular, $rule, wc_get_price_decimals() ) : $current;
	}

	public static function violations( \WC_Cart $cart ): array {
		$issues = array();
		foreach ( $cart->get_cart() as $line ) {
			$rule = self::rule( $line['data'] );
			if ( $rule && $line['quantity'] < $rule['minimum'] ) {
				$issues[] = sprintf(
					text( '%1$s: минимальная партия %2$d шт.', '%1$s: minimum lot %2$d units.' ),
					$line['data']->get_sku(),
					$rule['minimum']
				);
			}
		}
		return $issues;
	}

	public static function check(): void {
		foreach ( self::violations( WC()->cart ) as $message ) {
			if ( ! wc_has_notice( $message, 'error' ) ) {
				wc_add_notice( esc_html( $message ), 'error' );
			}
		}
	}

	public static function badge(): void {
		global $product;
		$rule = self::rule( $product );
		if ( $rule ) {
			echo '<p class="wck-contract">' . esc_html( sprintf( text( 'Договор %1$s · от %2$d шт.', 'Contract %1$s · from %2$d units' ), ucfirst( self::tier() ), $rule['minimum'] ) ) . '</p>';
		}
	}

	public static function form(): void {
		if ( ! self::tier() || WC()->cart->is_empty() ) {
			return;
		}
		echo '<form class="wck-quote" method="post" action="' . esc_url( wc_get_cart_url() ) . '">';
		wp_nonce_field( 'wck_quote', 'wck_quote_nonce' );
		echo '<input type="hidden" name="wck_cart" value="' . esc_attr( WC()->cart->get_cart_hash() ) . '">';
		echo '<button type="submit" class="button">' . esc_html( text( 'Запросить КП', 'Request a quote' ) ) . '</button>';
		echo '<p>' . esc_html( text( 'Без списания денег и бронирования товара.', 'No charge or stock reservation.' ) ) . '</p></form>';
	}

	public static function request(): void {
		if ( ! is_cart() || ! isset( $_POST['wck_quote_nonce'] ) ) {
			return;
		}
		if ( ! self::tier() || ! current_user_can( 'read' ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wck_quote_nonce'] ) ), 'wck_quote' ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		if ( ! Store::rate_limit( 'quote', 6 ) ) {
			wp_die( 'Rate limit', '', array( 'response' => 429 ) );
		}
		$cart = WC()->cart;
		$cart->calculate_totals();
		$expected = sanitize_text_field( wp_unslash( $_POST['wck_cart'] ?? '' ) );
		if ( $cart->is_empty() || self::violations( $cart ) || ! hash_equals( $cart->get_cart_hash(), $expected ) || ! $cart->check_cart_items() ) {
			wc_add_notice( text( 'Проверьте состав корзины и минимальную партию.', 'Check the cart and minimum quantities.' ), 'error' );
		} else {
			try {
				$id = self::quote( $cart );
				wc_add_notice( sprintf( text( 'Запрос КП №%d сохранён.', 'Quote request #%d saved.' ), $id ), 'success' );
			} catch ( \Throwable $error ) {
				wc_add_notice( text( 'Требуется проверка запроса оператором.', 'Please ask the operator to check the request.' ), 'error' );
			}
		}
		wp_safe_redirect( wc_get_cart_url(), 303 );
		exit;
	}

	private static function quote( \WC_Cart $cart ): int {
		global $wpdb;
		$key = hash( 'sha256', 'quote:' . get_current_user_id() . ':' . gmdate( 'Y-m-d' ) . ':' . $cart->get_cart_hash() );
		if ( ! Store::lock( $key ) ) {
			throw new \RuntimeException( 'busy' );
		}
		try {
			$existing = $wpdb->get_row( $wpdb->prepare( 'SELECT magnitude FROM %i WHERE dedupe=%s', Store::table( 'event_log' ), $key ), ARRAY_A );
			if ( $existing ) {
				if ( ! $existing['magnitude'] ) {
					throw new \RuntimeException( 'reconcile' );
				}
				return (int) $existing['magnitude'];
			}
			$log   = Store::event( 'quote', 'reconcile', 0, $key );
			$order = new \WC_Order();
			$order->set_customer_id( get_current_user_id() );
			$order->set_status( 'wck-quote' );
			$order->set_created_via( 'webcommerce-kit' );
			$order->update_meta_data( '_wck_tier', self::tier() );
			$order->update_meta_data( '_wck_ref', $key );
			foreach ( $cart->get_cart() as $line ) {
				$product = wc_get_product( $line['data']->get_id() );
				$sum     = (float) $product->get_price() * $line['quantity'];
				$order->add_product(
					$product,
					$line['quantity'],
					array(
						'subtotal' => $sum,
						'total'    => $sum,
					)
				);
			}
			$order->calculate_totals( false );
			$id = $order->save();
			if ( ! $id ) {
				throw new \RuntimeException( 'quote_failed' );
			}
			$wpdb->update(
				Store::table( 'event_log' ),
				array(
					'outcome'   => 'created',
					'magnitude' => $id,
				),
				array( 'id' => $log )
			);
			return $id;
		} finally {
			Store::unlock( $key );
		}
	}
}
