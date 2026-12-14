<?php
/**
 * Frontend calculator renderer (single product hook, shortcode, Gutenberg Block, Elementor).
 *
 * Security invariant: NEVER renders or submits any hidden price/total input field.
 *
 * @package MeasureFlow\Core\Frontend
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Frontend;

use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\WooCommerce\ProductSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CalculatorRenderer {

	/** @var array<int, bool> */
	private array $renderedProductIds = [];

	public function register(): void {
		add_action( 'wp_enqueue_scripts', [ $this, 'registerAssets' ] );
		add_action( 'woocommerce_before_add_to_cart_button', [ $this, 'renderOnSingleProduct' ], 15 );
		add_filter( 'woocommerce_available_variation', [ $this, 'attachVariationPreviewData' ], 20, 3 );
		add_shortcode( 'measureflow_calculator', [ $this, 'renderShortcode' ] );
	}

	/**
	 * Attach read-only variation preview price for live frontend preview on variable products.
	 * Server-side CartPricing still recalculates authoritatively from wc_get_product($variationId).
	 *
	 * @param array<string, mixed>  $variationData Variation payload.
	 * @param \WC_Product_Variable  $product       Parent variable product.
	 * @param \WC_Product_Variation $variation     Variation instance.
	 * @return array<string, mixed>
	 */
	public function attachVariationPreviewData(
		mixed $variationData,
		mixed $product,
		mixed $variation
	): mixed {
		if ( ! is_array( $variationData ) || ! $variation instanceof \WC_Product ) {
			return $variationData;
		}

		$frontendConfig = ProductSettings::getFrontendConfig( $variation );
		if ( null === $frontendConfig ) {
			return $variationData;
		}

		$variationData['measureflow_unit_price'] = (string) ( $frontendConfig['unit_price'] ?? '' );

		return $variationData;
	}

	/**
	 * Register frontend CSS & Vanilla JS (enqueued on demand when calculator renders).
	 */
	public function registerAssets(): void {
		wp_register_style(
			'measureflow-frontend',
			MEASUREFLOW_URL . 'assets/css/measureflow-frontend.css',
			[],
			MEASUREFLOW_VERSION
		);

		wp_register_script(
			'measureflow-frontend',
			MEASUREFLOW_URL . 'assets/js/measureflow-frontend.js',
			[],
			MEASUREFLOW_VERSION,
			[
				'in_footer' => true,
				'strategy'  => 'defer',
			]
		);
	}

	/**
	 * Auto-render inside WooCommerce single product add-to-cart form.
	 */
	public function renderOnSingleProduct(): void {
		global $product;

		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$productId = $product->get_id();
		if ( ! empty( $this->renderedProductIds[ $productId ] ) ) {
			return;
		}

		if ( $this->outputForProduct( $product ) ) {
			$this->renderedProductIds[ $productId ] = true;
		}
	}

	/**
	 * Shortcode handler: [measureflow_calculator product_id="123" skin="architect-grid" show_add_to_cart="yes"].
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public function renderShortcode( array|string $atts = [] ): string {
		$atts = shortcode_atts(
			[
				'product_id'       => 0,
				'skin'             => '',
				'show_add_to_cart' => 'no',
			],
			is_array( $atts ) ? $atts : [],
			'measureflow_calculator'
		);

		$product = $this->resolveTargetProduct( (int) $atts['product_id'] );
		if ( null === $product ) {
			return '';
		}

		$showAddToCart = in_array( strtolower( (string) $atts['show_add_to_cart'] ), [ 'yes', '1', 'true', 'on' ], true );
		$html          = $this->renderForProduct( $product, sanitize_key( (string) $atts['skin'] ), $showAddToCart );
		if ( '' !== $html ) {
			$this->renderedProductIds[ $product->get_id() ] = true;
		}
		return $html;
	}

	/**
	 * Render callback for Gutenberg dynamic block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public function renderForBlock( array $attributes ): string {
		$productId     = isset( $attributes['productId'] ) ? (int) $attributes['productId'] : 0;
		$skin          = isset( $attributes['skin'] ) ? sanitize_key( (string) $attributes['skin'] ) : '';
		$showAddToCart = ! empty( $attributes['showAddToCart'] );
		$product       = $this->resolveTargetProduct( $productId );

		if ( null === $product ) {
			return '';
		}

		$html = $this->renderForProduct( $product, $skin, $showAddToCart );
		if ( '' !== $html ) {
			$this->renderedProductIds[ $product->get_id() ] = true;
		}
		return $html;
	}

	/**
	 * Direct-output callback for Elementor widget (escaped inline).
	 */
	public function outputForElementor( int $productId = 0, string $skin = '', bool $showAddToCart = false ): bool {
		$product = $this->resolveTargetProduct( $productId );
		if ( null === $product ) {
			return false;
		}
		$rendered = $this->outputForProduct( $product, sanitize_key( $skin ), $showAddToCart );
		if ( $rendered ) {
			$this->renderedProductIds[ $product->get_id() ] = true;
		}
		return $rendered;
	}

	/**
	 * Render callback for Elementor widget returning HTML string.
	 */
	public function renderForElementor( int $productId = 0, string $skin = '', bool $showAddToCart = false ): string {
		ob_start();
		$rendered = $this->outputForElementor( $productId, $skin, $showAddToCart );
		$html     = (string) ob_get_clean();
		return $rendered ? $html : '';
	}

	/**
	 * Render the semantic calculator markup for a WooCommerce product as a string.
	 */
	public function renderForProduct( \WC_Product $product, string $skinOverride = '', bool $showAddToCart = false ): string {
		ob_start();
		$rendered = $this->outputForProduct( $product, $skinOverride, $showAddToCart );
		$html     = (string) ob_get_clean();
		return $rendered ? $html : '';
	}

	/**
	 * Output the escaped semantic calculator markup directly for a WooCommerce product.
	 */
	public function outputForProduct( \WC_Product $product, string $skinOverride = '', bool $showAddToCart = false ): bool {
		$frontendConfig = ProductSettings::getFrontendConfig( $product );
		if ( null === $frontendConfig ) {
			return false;
		}

		$settings = ProductSettings::getRaw( $product );
		$config   = ProductSettings::buildConfig( $product );
		if ( null === $config ) {
			return false;
		}

		$skin = '' !== $skinOverride && in_array( $skinOverride, ProductSettings::SKINS, true )
			? $skinOverride
			: (string) $frontendConfig['skin'];

		$frontendConfig['skin'] = $skin;

		if ( ! wp_style_is( 'measureflow-frontend', 'registered' ) || ! wp_script_is( 'measureflow-frontend', 'registered' ) ) {
			$this->registerAssets();
		}
		wp_enqueue_style( 'measureflow-frontend' );
		wp_enqueue_script( 'measureflow-frontend' );

		$jsonConfig = wp_json_encode( $frontendConfig );
		if ( false === $jsonConfig ) {
			return false;
		}
		$isBoxMode  = CalculatorConfig::MODE_QUANTITY_BASED === $frontendConfig['mode'];
		$unitLabel  = (string) $frontendConfig['pricing_unit_label'];
		$wrapForm   = $showAddToCart
			&& ! doing_action( 'woocommerce_before_add_to_cart_button' )
			&& $product->is_type( 'simple' )
			&& $product->is_purchasable()
			&& $product->is_in_stock();

		if ( $wrapForm ) :
			?>
			<form class="cart mf-standalone-form" action="<?php echo esc_url( $product->get_permalink() ); ?>" method="post" enctype="multipart/form-data">
			<?php
		endif;
		?>
		<div class="mf-calc mf-skin-<?php echo esc_attr( $skin ); ?>"
			data-mf-product="<?php echo esc_attr( (string) $product->get_id() ); ?>"
			data-mf-config="<?php echo esc_attr( (string) $jsonConfig ); ?>">

			<?php wp_nonce_field( 'measureflow_add_to_cart', 'measureflow_nonce' ); ?>

			<div class="mf-calc__header">
				<span class="mf-calc__title"><?php esc_html_e( 'Calculate Your Measurements', 'measureflow-for-woocommerce' ); ?></span>
				<span class="mf-calc__badge"><?php echo esc_html( $unitLabel ); ?></span>
			</div>

			<div class="mf-calc__fields">
				<?php foreach ( $frontendConfig['fields'] as $field ) : ?>
					<?php
					$fieldKey   = (string) $field['key'];
					$inputId    = 'mf-' . $product->get_id() . '-' . $fieldKey;
					$hintParts  = [];
					if ( null !== $field['min'] && '' !== (string) $field['min'] ) {
						/* translators: %s: minimum allowed measurement */
						$hintParts[] = sprintf( __( 'Min: %s', 'measureflow-for-woocommerce' ), (string) $field['min'] );
					}
					if ( null !== $field['max'] && '' !== (string) $field['max'] ) {
						/* translators: %s: maximum allowed measurement */
						$hintParts[] = sprintf( __( 'Max: %s', 'measureflow-for-woocommerce' ), (string) $field['max'] );
					}
					$hintText = implode( ' · ', $hintParts );
					?>
					<div class="mf-field" data-mf-field="<?php echo esc_attr( $fieldKey ); ?>">
						<label class="mf-field__label" for="<?php echo esc_attr( $inputId ); ?>">
							<?php echo esc_html( (string) $field['label'] ); ?>
						</label>
						<div class="mf-field__control">
							<input
								type="text"
								inputmode="decimal"
								autocomplete="off"
								class="mf-field__input"
								id="<?php echo esc_attr( $inputId ); ?>"
								name="measureflow_inputs[<?php echo esc_attr( $fieldKey ); ?>]"
								data-mf-input="<?php echo esc_attr( $fieldKey ); ?>"
								placeholder="0"
								<?php if ( '' !== $hintText ) : ?>
									aria-describedby="<?php echo esc_attr( $inputId . '-hint' ); ?>"
								<?php endif; ?>
								required
							/>
							<?php
							$defaultUnitHtml = '<span class="mf-field__unit">' . esc_html( (string) $field['unit_label'] ) . '</span>'
								. '<input type="hidden" name="measureflow_units[' . esc_attr( $fieldKey ) . ']"'
								. ' data-mf-unit-input="' . esc_attr( $fieldKey ) . '"'
								. ' data-mf-factor="' . esc_attr( (string) $field['factor'] ) . '"'
								. ' value="' . esc_attr( (string) $field['unit'] ) . '" />';

							/**
							 * Filters the unit control markup inside a measurement input group.
							 *
							 * @param string               $unitHtml Default unit badge & hidden input HTML.
							 * @param array<string, mixed> $field    Field definition array.
							 * @param \WC_Product          $product  Current product.
							 * @param CalculatorConfig     $config   Authoritative server config.
							 * @param array<string, mixed> $settings Sanitized product settings.
							 */
							$unitControlHtml = (string) apply_filters( 'measureflow_field_unit_control_html', $defaultUnitHtml, $field, $product, $config, $settings );

							echo wp_kses(
								$unitControlHtml,
								[
									'span'   => [
										'class' => true,
									],
									'input'  => [
										'type'               => true,
										'name'               => true,
										'value'              => true,
										'class'              => true,
										'data-mf-unit-input' => true,
										'data-mf-factor'     => true,
									],
									'select' => [
										'id'                 => true,
										'name'               => true,
										'class'              => true,
										'aria-label'         => true,
										'data-mf-unit-input' => true,
										'data-mf-field-key'  => true,
									],
									'option' => [
										'value'          => true,
										'selected'       => true,
										'data-mf-factor' => true,
									],
								]
							);
							?>
						</div>
						<?php if ( '' !== $hintText ) : ?>
							<span class="mf-field__hint" id="<?php echo esc_attr( $inputId . '-hint' ); ?>">
								<?php echo esc_html( $hintText . ' ' . (string) $field['unit_label'] ); ?>
							</span>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>

			<?php
			/**
			 * Fires inside the calculator card so extensions can render additional controls.
			 *
			 * @param \WC_Product          $product  Current product.
			 * @param CalculatorConfig     $config   Authoritative server config.
			 * @param array<string, mixed> $settings Sanitized settings.
			 */
			do_action( 'measureflow_render_extra_fields', $product, $config, $settings );
			?>

			<div class="mf-calc__error" data-mf-error role="alert" hidden></div>

			<div class="mf-calc__summary" data-mf-summary>
				<div class="mf-summary__row">
					<span class="mf-summary__label"><?php esc_html_e( 'Total Measurement', 'measureflow-for-woocommerce' ); ?></span>
					<strong class="mf-summary__value" data-mf-total-measurement>—</strong>
				</div>
				<?php if ( $isBoxMode ) : ?>
					<div class="mf-summary__row">
						<span class="mf-summary__label"><?php esc_html_e( 'Boxes Needed', 'measureflow-for-woocommerce' ); ?></span>
						<strong class="mf-summary__value" data-mf-packages>—</strong>
					</div>
				<?php endif; ?>
				<div class="mf-summary__row mf-summary__row--price">
					<span class="mf-summary__label"><?php esc_html_e( 'Estimated Total', 'measureflow-for-woocommerce' ); ?></span>
					<strong class="mf-summary__price" data-mf-total-price>—</strong>
				</div>
			</div>
		</div>
		<?php if ( $wrapForm ) : ?>
			<input type="hidden" name="quantity" class="qty" value="1" />
			<input type="hidden" name="add-to-cart" value="<?php echo esc_attr( (string) $product->get_id() ); ?>" />
			<div class="mf-standalone-actions" style="margin-top:12px;">
				<button type="submit" class="single_add_to_cart_button button alt wp-element-button">
					<?php echo esc_html( $product->single_add_to_cart_text() ); ?>
				</button>
			</div>
			</form>
		<?php endif; ?>
		<?php
		return true;
	}

	private function resolveTargetProduct( int $productId ): ?\WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		if ( $productId > 0 ) {
			$product = wc_get_product( $productId );
			return $product instanceof \WC_Product ? $product : null;
		}

		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		$postId = get_the_ID();
		if ( is_int( $postId ) && $postId > 0 ) {
			$fallback = wc_get_product( $postId );
			return $fallback instanceof \WC_Product ? $fallback : null;
		}

		return null;
	}
}
