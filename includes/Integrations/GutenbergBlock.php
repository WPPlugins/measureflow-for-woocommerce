<?php
/**
 * Native Gutenberg dynamic block registration (measureflow/calculator).
 *
 * @package MeasureFlow\Core\Integrations
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Integrations;

use MeasureFlow\Core\Frontend\CalculatorRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class GutenbergBlock {

	private CalculatorRenderer $renderer;

	public function __construct( CalculatorRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register(): void {
		add_action( 'init', [ $this, 'registerBlockType' ] );
	}

	public function registerBlockType(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'measureflow-block-editor',
			MEASUREFLOW_URL . 'assets/js/measureflow-block-editor.js',
			[ 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ],
			MEASUREFLOW_VERSION,
			[
				'in_footer' => true,
			]
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'measureflow-block-editor', 'measureflow-for-woocommerce' );
		}

		register_block_type(
			'measureflow/calculator',
			[
				'api_version'     => 3,
				'editor_script'   => 'measureflow-block-editor',
				'render_callback' => [ $this->renderer, 'renderForBlock' ],
				'attributes'      => [
					'productId' => [
						'type'    => 'integer',
						'default' => 0,
					],
					'skin'          => [
						'type'    => 'string',
						'default' => '',
					],
					'showAddToCart' => [
						'type'    => 'boolean',
						'default' => false,
					],
				],
			]
		);
	}
}
