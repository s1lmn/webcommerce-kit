<?php
/**
 * Plugin Name: WebCommerce Kit
 * Description: Каталог, оптовые предложения, обмен с поставщиками и диагностика WooCommerce.
 * Version: 1.1.0
 * Requires at least: 7.0
 * Requires PHP: 8.2
 * Requires Plugins: woocommerce
 * WC requires at least: 11.3
 * WC tested up to: 11.3
 * Text Domain: webcommerce-kit
 * License: GPL-3.0-or-later
 *
 * @package WebCommerceKit
 */

namespace WCK;

defined( 'ABSPATH' ) || exit;

const VERSION   = '1.1.0';
const FILE_PATH = __FILE__;

require_once __DIR__ . '/includes/class-store.php';

register_activation_hook( __FILE__, array( Store::class, 'install' ) );
register_deactivation_hook( __FILE__, array( Store::class, 'stop' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', FILE_PATH, true );
		}
	}
);

/** Bilingual copy follows the current WordPress locale. */
function text( string $ru, string $en ): string {
	return str_starts_with( determine_locale(), 'ru' ) ? $ru : $en;
}

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>WebCommerce Kit: ' . esc_html( text( 'Активируйте WooCommerce.', 'Activate WooCommerce.' ) ) . '</p></div>';
				}
			);
			return;
		}
		if ( Store::SCHEMA !== (int) get_option( 'wck_schema' ) ) {
			Store::install();
		}
		foreach ( array( 'feed', 'catalog', 'pricing', 'diagnostics', 'webhook', 'api', 'admin' ) as $module ) {
			require_once __DIR__ . '/includes/class-' . $module . '.php';
		}

		add_action( 'wck_batch', array( Catalog::class, 'batch' ) );
		add_action( 'wck_dispatch', array( Webhook::class, 'dispatch' ) );
		add_action( 'rest_api_init', array( Api::class, 'register' ) );
		Pricing::register();
		Diagnostics::register();
		Admin::register();
		add_filter(
			'woocommerce_prevent_admin_access',
			static fn( $deny ) => current_user_can( 'wck_view' ) ? false : $deny
		);
		add_action(
			'template_redirect',
			static function () {
				if ( Pricing::tier() ) {
					nocache_headers();
				}
			},
			1
		);
	},
	20
);
