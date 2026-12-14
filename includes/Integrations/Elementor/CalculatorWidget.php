<?php
/**
 * Native Elementor Widget for MeasureFlow Measurement Price Calculator.
 *
 * Designed specifically for Elementor Single Product Templates with clean editor preview.
 *
 * @package MeasureFlow\Core\Integrations\Elementor
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Integrations\Elementor;

use MeasureFlow\Core\Frontend\CalculatorRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
	return;
}

final class CalculatorWidget extends \Elementor\Widget_Base {

	private ?CalculatorRenderer $renderer;

	/**
	 * @param array<string, mixed>    $data     Widget data.
	 * @param array<string, mixed>|null $args   Widget args.
	 * @param CalculatorRenderer|null $renderer Optional shared renderer instance.
	 */
	public function __construct( array $data = [], ?array $args = null, ?CalculatorRenderer $renderer = null ) {
		parent::__construct( $data, $args );
		$this->renderer = $renderer ?? new CalculatorRenderer();
	}

	public function get_name(): string {
		return 'measureflow_calculator';
	}

	public function get_title(): string {
		return __( 'MeasureFlow Calculator', 'measureflow-for-woocommerce' );
	}

	public function get_icon(): string {
		return 'eicon-calculator';
	}

	/**
	 * @return list<string>
	 */
	public function get_categories(): array {
		return [ 'woocommerce-elements', 'general' ];
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'measureflow_section_content',
			[
				'label' => __( 'Calculator Settings', 'measureflow-for-woocommerce' ),
			]
		);

		$this->add_control(
			'product_id',
			[
				'label'       => __( 'Product ID (0 = Current Product)', 'measureflow-for-woocommerce' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'description' => __( 'Leave 0 inside an Elementor Single Product Template to auto-detect the product.', 'measureflow-for-woocommerce' ),
			]
		);

		$this->add_control(
			'skin',
			[
				'label'   => __( 'Theme Skin', 'measureflow-for-woocommerce' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => [
					''               => __( 'Inherit Product Setting', 'measureflow-for-woocommerce' ),
					'minimal-card'   => __( 'Minimal Card', 'measureflow-for-woocommerce' ),
					'architect-grid' => __( 'Architect Grid', 'measureflow-for-woocommerce' ),
					'soft-pill'      => __( 'Soft Pill', 'measureflow-for-woocommerce' ),
				],
			]
		);

		$this->add_control(
			'show_add_to_cart',
			[
				'label'        => __( 'Show Standalone Add to Cart Button', 'measureflow-for-woocommerce' ),
				'type'         => \Elementor\Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'measureflow-for-woocommerce' ),
				'label_off'    => __( 'No', 'measureflow-for-woocommerce' ),
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Enable when placing this widget on a standalone landing page outside a WooCommerce Add to Cart form.', 'measureflow-for-woocommerce' ),
			]
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings      = $this->get_settings_for_display();
		$productId     = isset( $settings['product_id'] ) ? (int) $settings['product_id'] : 0;
		$skin          = isset( $settings['skin'] ) ? sanitize_key( (string) $settings['skin'] ) : '';
		$showAddToCart = isset( $settings['show_add_to_cart'] ) && 'yes' === (string) $settings['show_add_to_cart'];

		$rendered = null !== $this->renderer
			&& $this->renderer->outputForElementor( $productId, $skin, $showAddToCart );

		if ( $rendered ) {
			return;
		}

		if ( class_exists( '\Elementor\Plugin' ) && \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			echo '<div class="mf-calc mf-skin-minimal-card"><div class="mf-calc__header"><span class="mf-calc__title">';
			esc_html_e( 'MeasureFlow Calculator Preview', 'measureflow-for-woocommerce' );
			echo '</span><span class="mf-calc__badge">m²</span></div><p style="margin:0;opacity:0.75;">';
			esc_html_e( 'Enable MeasureFlow on this product or set a Product ID in widget settings to preview live fields.', 'measureflow-for-woocommerce' );
			echo '</p></div>';
		}
	}
}
