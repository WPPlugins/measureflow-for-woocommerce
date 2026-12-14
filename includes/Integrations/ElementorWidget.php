<?php
/**
 * Conditional Elementor widget registrar (safe when Elementor is not installed).
 *
 * @package MeasureFlow\Core\Integrations
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Integrations;

use MeasureFlow\Core\Frontend\CalculatorRenderer;
use MeasureFlow\Core\Integrations\Elementor\CalculatorWidget;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ElementorWidget {

	private CalculatorRenderer $renderer;

	public function __construct( CalculatorRenderer $renderer ) {
		$this->renderer = $renderer;
	}

	public function register(): void {
		add_action( 'elementor/widgets/register', [ $this, 'registerWidget' ] );
	}

	/**
	 * Register the MeasureFlow widget with Elementor's widgets manager.
	 *
	 * @param object $widgetsManager Elementor Widgets_Manager instance.
	 */
	public function registerWidget( object $widgetsManager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}

		if ( method_exists( $widgetsManager, 'register' ) ) {
			$widgetsManager->register( new CalculatorWidget( [], null, $this->renderer ) );
		}
	}
}
