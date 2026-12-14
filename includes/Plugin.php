<?php
/**
 * Main MeasureFlow plugin coordinator.
 *
 * @package MeasureFlow\Core
 */

declare(strict_types=1);

namespace MeasureFlow\Core;

use MeasureFlow\Core\Admin\ProductMetaTab;
use MeasureFlow\Core\Admin\SettingsPage;
use MeasureFlow\Core\Engine\CalculatorEngine;
use MeasureFlow\Core\Frontend\CalculatorRenderer;
use MeasureFlow\Core\Integrations\ElementorWidget;
use MeasureFlow\Core\Integrations\GutenbergBlock;
use MeasureFlow\Core\WooCommerce\CartPricing;
use MeasureFlow\Core\WooCommerce\CatalogDisplay;
use MeasureFlow\Core\WooCommerce\StoreApiIntegration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?self $instance = null;
	private bool $booted           = false;

	private function __construct() {}

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Attach plugin boot hook.
	 */
	public function init(): void {
		add_action( 'plugins_loaded', [ $this, 'boot' ], 20 );
	}

	/**
	 * Boot all WooCommerce, Gutenberg, and Elementor modules once WooCommerce is loaded.
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', [ $this, 'renderMissingWooCommerceNotice' ] );
			return;
		}

		$this->booted = true;

		$engine   = new CalculatorEngine();
		$renderer = new CalculatorRenderer();

		( new ProductMetaTab() )->register();
		( new SettingsPage() )->register();
		( new CatalogDisplay() )->register();
		$renderer->register();
		( new CartPricing( $engine ) )->register();
		( new StoreApiIntegration() )->register();
		( new GutenbergBlock( $renderer ) )->register();
		( new ElementorWidget( $renderer ) )->register();

		if ( defined( 'MEASUREFLOW_FILE' ) && function_exists( 'plugin_basename' ) ) {
			add_filter( 'plugin_action_links_' . plugin_basename( MEASUREFLOW_FILE ), [ $this, 'addPluginActionLinks' ] );
		}

		/**
		 * Fires after MeasureFlow core modules are loaded so extensions can initialize.
		 *
		 * @param self $plugin Core plugin instance.
		 */
		do_action( 'measureflow_loaded', $this );
	}

	/**
	 * Add Docs link on the WordPress Plugins screen.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public function addPluginActionLinks( mixed $links ): array {
		if ( ! is_array( $links ) ) {
			$links = [];
		}
		$extra = [
			'<a href="' . esc_url( admin_url( 'admin.php?page=' . SettingsPage::MENU_SLUG ) ) . '">' . esc_html__( 'Quick Start', 'measureflow-for-woocommerce' ) . '</a>',
			'<a href="' . esc_url( 'https://measureflow.berylapps.com/docs/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Docs', 'measureflow-for-woocommerce' ) . '</a>',
		];
		if ( ! defined( 'MEASUREFLOW_PRO_VERSION' ) ) {
			$extra[] = '<a href="' . esc_url( 'https://measureflow.berylapps.com/#pricing' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get Pro', 'measureflow-for-woocommerce' ) . '</a>';
		}
		return array_merge( $extra, $links );
	}

	public function renderMissingWooCommerceNotice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>';
		esc_html_e( 'MeasureFlow — Measurement Price Calculator for WooCommerce requires WooCommerce to be installed and active.', 'measureflow-for-woocommerce' );
		echo '</p></div>';
	}
}
