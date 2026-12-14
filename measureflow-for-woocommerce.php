<?php
/**
 * Plugin Name: MeasureFlow — Measurement Price Calculator for WooCommerce
 * Plugin URI: https://measureflow.berylapps.com
 * Description: Accurate measurement, area, weight, and box-coverage price calculator for WooCommerce with native HPOS, Checkout Blocks, and Elementor support.
 * Version: 1.2.0
 * Requires at least: 6.4
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.5
 * WC tested up to: 11.3
 * Author: Beryl Apps
 * Author URI: https://berylapps.com
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: measureflow-for-woocommerce
 * Domain Path: /languages
 *
 * @package MeasureFlow
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'MEASUREFLOW_VERSION' ) ) {
	define( 'MEASUREFLOW_VERSION', '1.2.0' );
}

if ( ! defined( 'MEASUREFLOW_FILE' ) ) {
	define( 'MEASUREFLOW_FILE', __FILE__ );
}

if ( ! defined( 'MEASUREFLOW_DIR' ) ) {
	define( 'MEASUREFLOW_DIR', __DIR__ . DIRECTORY_SEPARATOR );
}

if ( ! defined( 'MEASUREFLOW_URL' ) ) {
	define( 'MEASUREFLOW_URL', function_exists( 'plugin_dir_url' ) ? plugin_dir_url( __FILE__ ) : '' );
}

spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'MeasureFlow\\Core\\';
		$length = strlen( $prefix );
		if ( strncmp( $prefix, $class, $length ) !== 0 ) {
			return;
		}

		$relative = substr( $class, $length );
		$path     = MEASUREFLOW_DIR . 'includes' . DIRECTORY_SEPARATOR . str_replace( '\\', DIRECTORY_SEPARATOR, $relative ) . '.php';

		if ( is_file( $path ) ) {
			require_once $path;
		}
	}
);

if ( function_exists( 'add_action' ) ) {
	add_action(
		'before_woocommerce_init',
		static function (): void {
			if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
					'custom_order_tables',
					MEASUREFLOW_FILE,
					true
				);
				\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
					'cart_checkout_blocks',
					MEASUREFLOW_FILE,
					true
				);
			}
		}
	);

	\MeasureFlow\Core\Plugin::instance()->init();
}
