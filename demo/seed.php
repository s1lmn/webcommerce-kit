<?php
/**
 * Demo provisioning, only after a real catalog import by the administrator.
 */
if ( ! defined( 'WP_CLI' ) || ! defined( 'WCK_DEMO' ) || ! WCK_DEMO || ! current_user_can( 'manage_options' ) || ! get_option( 'wck_catalog_ready' ) ) {
	throw new RuntimeException( 'Validate demo and catalog first.' );
}
if ( get_option( 'wck_demo_seeded' ) ) {
	WP_CLI::success( 'Demo already provisioned.' );
	return;
}
$other_password = getenv( 'DEMO_CUSTOMER_PASS' );
if ( strlen( $other_password ) < 20 || $other_password === getenv( 'DEMO_PASS' ) ) {
	throw new RuntimeException( 'Use separate generated demo credentials.' );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once getenv( 'WCK_ROOT' ) . '/demo/illustrations.php';
foreach ( array(
	'woocommerce_currency' => 'RUB',
	'woocommerce_currency_pos' => 'right_space',
	'woocommerce_price_num_decimals' => 0,
	'woocommerce_price_thousand_sep' => ' ',
	'woocommerce_price_decimal_sep' => ',',
	'woocommerce_default_country' => 'RU',
	'woocommerce_default_customer_address' => 'base',
	'woocommerce_coming_soon' => 'no',
	'woocommerce_store_pages_only' => 'no',
	'woocommerce_calc_taxes' => 'no',
	'woocommerce_enable_coupons' => 'no',
	'woocommerce_manage_stock' => 'yes',
	'woocommerce_custom_orders_table_enabled' => 'yes',
	'woocommerce_allow_tracking' => 'no',
	'woocommerce_enable_myaccount_registration' => 'no',
	'woocommerce_enable_checkout_login_reminder' => 'no',
	'woocommerce_enable_guest_checkout' => 'no',
	'woocommerce_onboarding_profile' => array( 'completed' => true, 'skipped' => true ),
	'show_on_front' => 'page',
	'blogdescription' => 'Оборудование для рабочего пространства',
	'users_can_register' => 0,
	'blog_public' => 0,
) as $option => $value ) {
	update_option( $option, $value );
}
$illustrations = array_map( 'nord_illustration', array( 'monitor', 'lamp', 'chair' ) );
$labels = array(
	'Матовый экран для работы с текстом и таблицами. Регулируемая подставка, кабель в комплекте.',
	'Поворотная лампа с тёплым светом для рабочего стола. Регулируемое плечо и устойчивое основание.',
	'Рабочее кресло с поддержкой поясницы, регулируемой высотой и мягкими подлокотниками.',
);
$featured = array();
for ( $i = 0; $i < 200; ++$i ) {
	$sku = sprintf( 'NORD-%03d', $i + 1 );
	$product = wc_get_product( wc_get_product_id_by_sku( $sku ) );
	if ( ! $product ) {
		throw new RuntimeException( $sku . ' missing' );
	}
	$product->set_image_id( $illustrations[ $i % 3 ] );
	$product->set_short_description( $labels[ $i % 3 ] );
	$product->set_menu_order( $i );
	$product->set_slug( strtolower( $sku ) );
	$product->save();
	if ( $i < 3 ) {
		$featured[] = $product->get_id();
	}
}
$default = get_option( 'default_product_cat' );
$first = wc_get_product( $featured[0] )->get_category_ids()[0];
if ( $default && (int) $default !== (int) $first ) {
	update_option( 'default_product_cat', $first );
	$old = get_term( $default, 'product_cat' );
	if ( $old && ! is_wp_error( $old ) && ! $old->count ) {
		wp_delete_term( $default, 'product_cat' );
	}
}
$pages = array(
	'shop' => array( 'Каталог', '' ),
	'cart' => array( 'Корзина', '[woocommerce_cart]' ),
	'checkout' => array( 'Оформление', '[woocommerce_checkout]' ),
	'myaccount' => array( 'Личный кабинет', '[woocommerce_my_account]' ),
	'desk' => array( 'Бюро Север', '[nord_intro]' . "\n\n" . '[products ids="' . implode( ',', $featured ) . '" columns="3" orderby="menu_order" order="ASC"]' . "\n\n" . '[nord_order_table]' ),
);
foreach ( $pages as $key => [ $title, $content ] ) {
	$page = wc_get_page_id( $key );
	$page = wp_insert_post( array(
		'ID' => $page > 0 ? $page : 0, 'post_title' => $title, 'post_name' => $key, 'post_type' => 'page',
		'post_status' => 'publish', 'post_content' => $content,
	), true );
	if ( is_wp_error( $page ) ) {
		throw new RuntimeException( 'Page installation failed' );
	}
	update_option( 'woocommerce_' . $key . '_page_id', $page );
	if ( 'desk' === $key ) {
		update_option( 'page_on_front', $page );
	}
}
$accounts = array( 'nord-viewer' => 'wck_viewer', 'nord-operator' => 'wck_operator' );
for ( $i = 1; $i <= 20; ++$i ) {
	$accounts[ sprintf( 'buyer-%02d', $i ) ] = 'customer';
}
foreach ( $accounts as $login => $role ) {
	$id = username_exists( $login );
	if ( ! $id ) {
		$id = wp_insert_user( array( 'user_login' => $login, 'user_pass' => $other_password, 'user_email' => $login . '@example.test', 'role' => $role ) );
	}
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( 'User installation failed' );
	}
	if ( 'customer' === $role ) {
		WCK\Pricing::assign( $id, (int) substr( $login, -2 ) <= 10 ? 'studio' : 'office' );
	}
}
WCK\Pricing::set( 'studio', 'NORD-001', '', '10', 2 );
WCK\Pricing::set( 'office', 'NORD-001', '10400', '0', 3 );
WCK\Pricing::set( 'studio', 'NORD-191', '', '12', 2 );
WCK\Pricing::set( 'office', 'NORD-191-1', '10200', '0', 4 );
if ( ! get_option( 'wck_sample_order' ) ) {
	$order = wc_create_order( array( 'customer_id' => username_exists( 'buyer-10' ), 'created_via' => 'wck-demo' ) );
	$order->add_product( wc_get_product( $featured[1] ), 1 );
	$order->calculate_totals();
	$order->set_status( 'pending' );
	$order->save();
	update_option( 'wck_sample_order', $order->get_id() );
}
update_option( 'wck_url_probe', array( 'shop' => home_url( '/shop/' ), 'nested' => array( 'cart' => home_url( '/cart/' ) ) ) );
update_option( 'wck_demo_seeded', 1 );
flush_rewrite_rules( false );
WP_CLI::success( 'Demo: 3 categories, 20 buyers, 4 price rules, 3 original images and 1 unpaid order.' );
