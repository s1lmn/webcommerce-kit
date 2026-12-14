<?php
/**
 * Local lab only. No email, remote HTTP, embeds or real payment gateways.
 */
defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WCK_DEMO' ) || true !== WCK_DEMO ) {
	return;
}
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline', 'Offline demo' ), 999 );
add_filter( 'woocommerce_available_payment_gateways', '__return_empty_array' );
add_filter( 'woocommerce_allow_marketplace_suggestions', '__return_false' );
add_filter( 'woocommerce_admin_disabled', '__return_true' );
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
add_filter( 'show_admin_bar', static fn() => current_user_can( 'manage_options' ) );
add_filter( 'pre_option_show_avatars', static fn() => '0' );
add_action( 'wp_enqueue_scripts', static function () {
	wp_dequeue_style( 'storefront-fonts' );
	wp_enqueue_style( 'wck-demo', plugins_url( 'store.css', __FILE__ ), array(), '1.1' );
}, 99 );
add_action( 'send_headers', static function () {
	header( "X-Robots-Tag: noindex, nofollow" );
	header( "Referrer-Policy: same-origin" );
} );

// Customize only this demo storefront. Products, cart and orders remain WooCommerce.
add_action( 'wp', static function () {
	if ( ! function_exists( 'WC' ) ) {
		return;
	}
	foreach ( array(
		'storefront_header' => array( 'storefront_site_branding' => 20, 'storefront_secondary_navigation' => 30, 'storefront_product_search' => 40, 'storefront_primary_navigation' => 50, 'storefront_header_cart' => 60 ),
		'storefront_sidebar' => array( 'storefront_get_sidebar' => 10 ),
		'storefront_footer' => array( 'storefront_footer_widgets' => 10, 'storefront_credit' => 20, 'storefront_handheld_footer_bar' => 999 ),
		'storefront_page' => array( 'storefront_edit_post_link' => 30 ),
		'storefront_after_footer' => array( 'storefront_sticky_single_add_to_cart' => 999 ),
	) as $hook => $functions ) {
		foreach ( $functions as $name => $priority ) {
			remove_action( $hook, $name, $priority );
		}
	}
	if ( is_front_page() ) {
		remove_action( 'storefront_page', 'storefront_page_header', 10 );
		remove_action( 'storefront_before_content', 'woocommerce_breadcrumb', 10 );
	}
	add_action( 'storefront_header', static function () {
		$tier = class_exists( 'WCK\Pricing' ) ? WCK\Pricing::tier() : '';

		$groups = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true ) );
		?>
		<div class="nord-mast">
			<a class="nord-mark" href="<?php echo esc_url( home_url( '/' ) ); ?>">
				<svg viewBox="0 0 38 38" width="32" height="32" aria-hidden="true" fill="currentColor"><path d="M0 33V5h8v20h5V5h8v28H0zm26 0V5h12v8h-4v4h4v8h-4v8z"/></svg>
				Бюро Север
			</a>
			<form role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
				<input type="hidden" name="post_type" value="product">
				<input type="search" name="s" required placeholder="Название или артикул товара" aria-label="Название или артикул товара" value="<?php echo esc_attr( get_search_query( false ) ); ?>">
				<button type="submit">Найти</button>
			</form>
			<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 6 0 0 1 16 0v2"/></svg>
				<?php echo esc_html( $tier ? ucfirst( $tier ) : 'Кабинет' ); ?>
			</a>
			<a class="nord-cart" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
				<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M1 3h3l3 12h13l2-9H5"/><circle cx="8" cy="20" r="1.4"/><circle cx="19" cy="20" r="1.4"/></svg>
				Корзина <span class="nord-qty" aria-live="polite"><?php echo esc_html( WC()->cart->get_cart_contents_count() ); ?></span>
			</a>
		</div>
		<nav id="site-navigation" class="nord-nav" aria-label="Магазин">
			<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Каталог</a>
			<?php foreach ( $groups as $term ) : ?>
				<a href="<?php echo esc_url( get_term_link( $term ) ); ?>"><?php echo esc_html( $term->name ); ?></a>
			<?php endforeach; ?>
			<span>Демонстрационный магазин · Оплата отключена</span>
		</nav>
		<?php
	}, 20 );
	add_action( 'storefront_footer', static function () {
		echo '<div class="nord-caption">Бюро Север · Локальный демомагазин · Все данные вымышлены · Оплата отключена</div>';
	} );
} );

add_filter( 'woocommerce_add_to_cart_fragments', static function ( $fragments ) {
	$fragments['span.nord-qty'] = '<span class="nord-qty">' . absint( WC()->cart->get_cart_contents_count() ) . '</span>';
	return $fragments;
} );

// Resolve exact stock codes, leave ordinary searches to the WooCommerce query.
add_action( 'template_redirect', static function () {
	if ( ! is_search() || 'product' !== get_query_var( 'post_type' ) ) {
		return;
	}
	$sku = strtoupper( trim( get_search_query( false ) ) );
	if ( ! preg_match( '/^NORD-\d{3}(?:-\d+)?$/D', $sku ) ) {
		return;
	}
	$product = wc_get_product( wc_get_product_id_by_sku( $sku ) );
	if ( $product && 'publish' === $product->get_status() && $product->is_visible() ) {
		wp_safe_redirect( $product->get_permalink() );
		exit;
	}
}, 5 );

function nord_minimum( WC_Product $product ): int {
	return class_exists( 'WCK\Pricing' ) ? WCK\Pricing::minimum( $product ) : 1;
}

function nord_availability( WC_Product $product ): string {
	if ( ! $product->is_in_stock() ) {
		return 'Нет в наличии';
	}
	if ( $product->is_type( 'variable' ) ) {
		return count( $product->get_visible_children() ) . ' отделки';
	}
	return $product->managing_stock() ? (int) $product->get_stock_quantity() . ' шт. на складе' : 'В наличии';
}

add_action( 'woocommerce_before_shop_loop_item_title', static function () {
	global $product;
	echo '<div class="nord-meta"><span>' . esc_html( $product->get_sku() ) . '</span><span>' . esc_html( nord_availability( $product ) ) . '</span></div>';
}, 15 );
add_action( 'woocommerce_after_shop_loop_item_title', static function () {
	global $product;
	$minimum = $product->is_type( 'variable' ) ? 'Выберите отделку' : 'От ' . nord_minimum( $product ) . ' шт.';
	echo '<span class="nord-min">' . esc_html( $minimum ) . '</span>';
}, 12 );
add_filter( 'woocommerce_loop_add_to_cart_args', static function ( $args, $product ) {
	if ( $product->is_type( 'simple' ) ) {
		$args['quantity'] = nord_minimum( $product );
	}
	return $args;
}, 10, 2 );

add_shortcode( 'nord_intro', static function () {
	$tier = class_exists( 'WCK\Pricing' ) ? WCK\Pricing::tier() : '';
	ob_start();
	?>
	<section class="nord-hero">
		<h1>Оборудование для офиса</h1>
		<p><?php echo esc_html( $tier ? 'Цены за штуку по договору ' . ucfirst( $tier ) . '. Запросить КП можно в корзине.' : 'Розничные цены за штуку. Для договорных цен и запроса КП войдите в кабинет.' ); ?></p>
	</section>
	<?php
	return ob_get_clean();
} );

add_shortcode( 'nord_order_table', static function () {
	ob_start();
	?>
	<section class="nord-quick">
		<header>
			<h2>Быстрый заказ</h2>
			<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>">Все товары (<?php echo absint( wp_count_posts( 'product' )->publish ); ?>)</a>
		</header>
		<table aria-label="Заказ по артикулу">
			<thead><tr><th scope="col">Артикул</th><th scope="col">Наименование</th><th scope="col">Наличие</th><th scope="col">Цена за шт.</th><th scope="col">Количество</th></tr></thead>
			<tbody>
				<?php
				foreach ( range( 4, 9 ) as $index ) :
					$sku = sprintf( 'NORD-%03d', $index );
					$product = wc_get_product( wc_get_product_id_by_sku( $sku ) );
					if ( ! $product || ! $product->is_type( 'simple' ) || ! $product->is_visible() || ! $product->is_purchasable() ) {
						continue;
					}
					$minimum = nord_minimum( $product );
					?>
					<tr>
						<td><?php echo esc_html( $sku ); ?></td>
						<th scope="row"><a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></th>
						<td><?php echo esc_html( nord_availability( $product ) ); ?></td>
						<td><?php echo wp_kses_post( $product->get_price_html() ); ?></td>
						<td>
							<?php if ( $product->is_in_stock() && ( $product->get_max_purchase_quantity() < 0 || $minimum <= $product->get_max_purchase_quantity() ) ) : ?>
								<form action="<?php echo esc_url( wc_get_cart_url() ); ?>" method="post">
									<input name="quantity" type="number" required aria-label="Количество <?php echo esc_attr( $sku ); ?>" value="<?php echo absint( $minimum ); ?>" min="<?php echo absint( $minimum ); ?>" <?php if ( $product->get_max_purchase_quantity() > 0 ) { echo 'max="' . absint( $product->get_max_purchase_quantity() ) . '"'; } ?>>
									<button type="submit" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>">В корзину</button>
								</form>
							<?php else : ?>
								Нет партии
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
	<?php
	return ob_get_clean();
} );

// Reproducible baseline: only the benchmark card renders the original instead of srcset.
// The WebCommerce plugin can override this with a generated thumbnail at priority 95.
add_filter( 'woocommerce_product_get_image', static function ( $html, $product, $size ) {
	if ( ! is_front_page() || 'woocommerce_thumbnail' !== $size || 'NORD-001' !== $product->get_sku() ) {
		return $html;
	}
	$url = wp_get_attachment_image_url( $product->get_image_id(), 'full' );
	return '<img width="300" height="300" src="' . esc_url( $url ) . '" alt="Монитор с синим экраном" class="attachment-woocommerce_thumbnail">';
}, 40, 3 );
add_filter( 'woocommerce_enable_setup_wizard', '__return_false' );
add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );
