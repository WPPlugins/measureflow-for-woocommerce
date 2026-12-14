<?php
/**
 * WooCommerce Product Data "MeasureFlow" admin tab and CRUD save handler.
 *
 * @package MeasureFlow\Core\Admin
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Admin;

use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\Engine\TypeRegistry;
use MeasureFlow\Core\WooCommerce\ProductSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductMetaTab {

	public function register(): void {
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAdminAssets' ] );
		add_filter( 'woocommerce_product_data_tabs', [ $this, 'addProductDataTab' ] );
		add_action( 'woocommerce_product_data_panels', [ $this, 'renderProductDataPanel' ] );
		add_action( 'woocommerce_admin_process_product_object', [ $this, 'saveProductMeta' ], 10, 1 );
	}

	/**
	 * Enqueue admin CSS and vanilla JS strictly on product editor and MeasureFlow settings screens.
	 */
	public function enqueueAdminAssets( mixed $hookSuffix ): void {
		$hook = is_string( $hookSuffix ) ? $hookSuffix : '';
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php', 'woocommerce_page_measureflow' ], true ) ) {
			return;
		}

		if ( ! defined( 'MEASUREFLOW_URL' ) || ! defined( 'MEASUREFLOW_VERSION' ) ) {
			return;
		}

		wp_enqueue_style(
			'measureflow-admin',
			MEASUREFLOW_URL . 'assets/css/measureflow-admin.css',
			[],
			MEASUREFLOW_VERSION
		);

		if ( 'post.php' === $hook || 'post-new.php' === $hook ) {
			wp_enqueue_script(
				'measureflow-admin',
				MEASUREFLOW_URL . 'assets/js/measureflow-admin.js',
				[],
				MEASUREFLOW_VERSION,
				[
					'in_footer' => true,
					'strategy'  => 'defer',
				]
			);
		}
	}

	/**
	 * Register the MeasureFlow tab in WooCommerce Product Data metabox.
	 *
	 * @param array<string, mixed> $tabs Existing tabs.
	 * @return array<string, mixed>
	 */
	public function addProductDataTab( mixed $tabs ): array {
		if ( ! is_array( $tabs ) ) {
			$tabs = [];
		}
		$tabs['measureflow'] = [
			'label'    => __( 'MeasureFlow', 'measureflow-for-woocommerce' ),
			'target'   => 'measureflow_product_data',
			'class'    => [ 'show_if_simple', 'show_if_variable' ],
			'priority' => 65,
		];
		return $tabs;
	}

	/**
	 * Render the MeasureFlow settings panel.
	 */
	public function renderProductDataPanel(): void {
		global $post;

		if ( ! $post instanceof \WP_Post || ! function_exists( 'wc_get_product' ) ) {
			return;
		}

		$product = wc_get_product( $post->ID );
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		$settings = ProductSettings::getRaw( $product );
		$types    = $this->getTypeLabels();
		$units    = $this->getUnitOptions();

		echo '<div id="measureflow_product_data" class="panel woocommerce_options_panel hidden">';
		wp_nonce_field( 'measureflow_save_product_meta', 'measureflow_product_meta_nonce' );

		echo '<div class="mf-preset-bar">';
		echo '<span class="mf-preset-bar__label">' . esc_html__( 'Quick Industry Presets', 'measureflow-for-woocommerce' ) . '</span>';
		echo '<div class="mf-preset-bar__buttons">';
		echo '<button type="button" class="button button-secondary button-small" data-mf-preset="flooring_box">' . esc_html__( 'Flooring Box (m²)', 'measureflow-for-woocommerce' ) . '</button>';
		echo '<button type="button" class="button button-secondary button-small" data-mf-preset="tile_box">' . esc_html__( 'Tile Box (sq ft)', 'measureflow-for-woocommerce' ) . '</button>';
		echo '<button type="button" class="button button-secondary button-small" data-mf-preset="curtain_fabric">' . esc_html__( 'Curtain Fabric (m)', 'measureflow-for-woocommerce' ) . '</button>';
		echo '<button type="button" class="button button-secondary button-small" data-mf-preset="bulk_weight">' . esc_html__( 'Bulk Material (kg)', 'measureflow-for-woocommerce' ) . '</button>';
		echo '</div>';
		echo '<p class="mf-preset-bar__status" data-mf-preset-status data-applied-msg="' . esc_attr__( 'Preset applied. Set your Regular Price in the General tab and save.', 'measureflow-for-woocommerce' ) . '"></p>';
		echo '</div>';

		echo '<div class="options_group">';
		woocommerce_wp_checkbox(
			[
				'id'          => '_measureflow_enabled',
				'name'        => 'measureflow[enabled]',
				'label'       => __( 'Enable MeasureFlow', 'measureflow-for-woocommerce' ),
				'description' => __( 'Calculate product price dynamically from customer measurements.', 'measureflow-for-woocommerce' ),
				'value'       => ! empty( $settings['enabled'] ) ? 'yes' : 'no',
			]
		);

		woocommerce_wp_select(
			[
				'id'      => '_measureflow_mode',
				'name'    => 'measureflow[mode]',
				'label'   => __( 'Pricing Mode', 'measureflow-for-woocommerce' ),
				'value'   => ProductSettings::asScalarString( $settings['mode'] ?? CalculatorConfig::MODE_USER_DEFINED, CalculatorConfig::MODE_USER_DEFINED ),
				'options' => [
					CalculatorConfig::MODE_USER_DEFINED   => __( 'User-Defined (Price per Unit)', 'measureflow-for-woocommerce' ),
					CalculatorConfig::MODE_QUANTITY_BASED => __( 'Quantity-Based (Box / Roll Coverage)', 'measureflow-for-woocommerce' ),
				],
			]
		);

		woocommerce_wp_select(
			[
				'id'      => '_measureflow_type',
				'name'    => 'measureflow[type]',
				'label'   => __( 'Calculator Type', 'measureflow-for-woocommerce' ),
				'value'   => ProductSettings::asScalarString( $settings['type'] ?? CalculatorConfig::TYPE_AREA_LW, CalculatorConfig::TYPE_AREA_LW ),
				'options' => $types,
			]
		);

		woocommerce_wp_select(
			[
				'id'      => '_measureflow_pricing_unit',
				'name'    => 'measureflow[pricing_unit]',
				'label'   => __( 'Pricing Unit', 'measureflow-for-woocommerce' ),
				'value'   => ProductSettings::asScalarString( $settings['pricing_unit'] ?? 'sq_m', 'sq_m' ),
				'options' => $units,
			]
		);

		woocommerce_wp_text_input(
			[
				'id'            => '_measureflow_package_coverage',
				'name'          => 'measureflow[package_coverage]',
				'label'         => __( 'Coverage per Box / Roll', 'measureflow-for-woocommerce' ),
				'description'   => __( 'Used in Quantity-Based mode (in the Pricing Unit, e.g. 1.44 m² per box).', 'measureflow-for-woocommerce' ),
				'desc_tip'      => true,
				'wrapper_class' => 'mf-field-box-only',
				'value'         => ProductSettings::asScalarString( $settings['package_coverage'] ?? '' ),
			]
		);

		woocommerce_wp_select(
			[
				'id'            => '_measureflow_package_price_basis',
				'name'          => 'measureflow[package_price_basis]',
				'label'         => __( 'Box / Roll Price Basis', 'measureflow-for-woocommerce' ),
				'description'   => __( 'Choose whether the product Regular/Sale price is per Box/Roll or per Pricing Unit (e.g. per m², auto-multiplied by coverage).', 'measureflow-for-woocommerce' ),
				'desc_tip'      => true,
				'wrapper_class' => 'mf-field-box-only',
				'value'         => ProductSettings::asScalarString( $settings['package_price_basis'] ?? CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE, CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE ),
				'options'       => [
					CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE => __( 'Price is per Box / Roll', 'measureflow-for-woocommerce' ),
					CalculatorConfig::PACKAGE_PRICE_PER_UNIT    => __( 'Price is per Pricing Unit (e.g. / m², auto-multiplied by coverage)', 'measureflow-for-woocommerce' ),
				],
			]
		);

		woocommerce_wp_text_input(
			[
				'id'          => '_measureflow_min_price',
				'name'        => 'measureflow[min_price]',
				'label'       => __( 'Minimum Line Price', 'measureflow-for-woocommerce' ),
				'description' => __( 'Optional minimum charge for small custom measurements.', 'measureflow-for-woocommerce' ),
				'desc_tip'    => true,
				'value'       => ProductSettings::asScalarString( $settings['min_price'] ?? '' ),
			]
		);
		echo '</div>';

		echo '<div class="options_group">';
		$lengthUnit = ProductSettings::asScalarString( $settings['input_units']['length'] ?? 'm', 'm' );
		$widthUnit  = ProductSettings::asScalarString( $settings['input_units']['width'] ?? 'm', 'm' );
		$areaUnit   = ProductSettings::asScalarString( $settings['input_units']['area'] ?? 'sq_m', 'sq_m' );
		$weightUnit = ProductSettings::asScalarString( $settings['input_units']['weight'] ?? 'kg', 'kg' );

		woocommerce_wp_select(
			[
				'id'            => '_measureflow_input_length',
				'name'          => 'measureflow[input_units][length]',
				'label'         => __( 'Length Input Unit', 'measureflow-for-woocommerce' ),
				'wrapper_class' => 'mf-field-unit mf-unit-length',
				'value'         => $lengthUnit,
				'options'       => $this->getLengthUnitOptions(),
			]
		);

		woocommerce_wp_select(
			[
				'id'            => '_measureflow_input_width',
				'name'          => 'measureflow[input_units][width]',
				'label'         => __( 'Width Input Unit', 'measureflow-for-woocommerce' ),
				'wrapper_class' => 'mf-field-unit mf-unit-width',
				'value'         => $widthUnit,
				'options'       => $this->getLengthUnitOptions(),
			]
		);

		woocommerce_wp_select(
			[
				'id'            => '_measureflow_input_area',
				'name'          => 'measureflow[input_units][area]',
				'label'         => __( 'Area Input Unit', 'measureflow-for-woocommerce' ),
				'wrapper_class' => 'mf-field-unit mf-unit-area',
				'value'         => $areaUnit,
				'options'       => $this->getAreaUnitOptions(),
			]
		);

		woocommerce_wp_select(
			[
				'id'            => '_measureflow_input_weight',
				'name'          => 'measureflow[input_units][weight]',
				'label'         => __( 'Weight Input Unit', 'measureflow-for-woocommerce' ),
				'wrapper_class' => 'mf-field-unit mf-unit-weight',
				'value'         => $weightUnit,
				'options'       => $this->getWeightUnitOptions(),
			]
		);
		echo '</div>';

		echo '<div class="options_group">';
		woocommerce_wp_text_input(
			[
				'id'    => '_measureflow_total_min',
				'name'  => 'measureflow[total_min]',
				'label' => __( 'Min Total Measurement', 'measureflow-for-woocommerce' ),
				'value' => ProductSettings::asScalarString( $settings['total_min'] ?? '' ),
			]
		);

		woocommerce_wp_text_input(
			[
				'id'    => '_measureflow_total_max',
				'name'  => 'measureflow[total_max]',
				'label' => __( 'Max Total Measurement', 'measureflow-for-woocommerce' ),
				'value' => ProductSettings::asScalarString( $settings['total_max'] ?? '' ),
			]
		);

		woocommerce_wp_text_input(
			[
				'id'          => '_measureflow_unit_label',
				'name'        => 'measureflow[unit_label]',
				'label'       => __( 'Custom Unit Label', 'measureflow-for-woocommerce' ),
				'description' => __( 'Optional display override (e.g. sq ft, linear m).', 'measureflow-for-woocommerce' ),
				'desc_tip'    => true,
				'value'       => ProductSettings::asScalarString( $settings['unit_label'] ?? '' ),
			]
		);

		woocommerce_wp_select(
			[
				'id'      => '_measureflow_skin',
				'name'    => 'measureflow[skin]',
				'label'   => __( 'Calculator Theme Skin', 'measureflow-for-woocommerce' ),
				'value'   => ProductSettings::asScalarString( $settings['skin'] ?? 'minimal-card', 'minimal-card' ),
				'options' => [
					'minimal-card'   => __( 'Minimal Card (Modern Clean)', 'measureflow-for-woocommerce' ),
					'architect-grid' => __( 'Architect Grid (Precision Spec)', 'measureflow-for-woocommerce' ),
					'soft-pill'      => __( 'Soft Pill (Home & Decor)', 'measureflow-for-woocommerce' ),
				],
			]
		);

		woocommerce_wp_checkbox(
			[
				'id'    => '_measureflow_show_price_suffix',
				'name'  => 'measureflow[show_price_suffix]',
				'label' => __( 'Show Price Unit Suffix', 'measureflow-for-woocommerce' ),
				'value' => ! empty( $settings['show_price_suffix'] ) ? 'yes' : 'no',
			]
		);
		echo '</div>';

		$constraints = is_array( $settings['constraints'] ?? null ) ? $settings['constraints'] : [];
		$labels      = is_array( $settings['labels'] ?? null ) ? $settings['labels'] : [];
		$fieldRows   = [
			'length' => __( 'Length', 'measureflow-for-woocommerce' ),
			'width'  => __( 'Width', 'measureflow-for-woocommerce' ),
			'area'   => __( 'Area', 'measureflow-for-woocommerce' ),
			'weight' => __( 'Weight', 'measureflow-for-woocommerce' ),
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filteredRows = apply_filters( 'measureflow_admin_constraint_fields', $fieldRows );
			if ( is_array( $filteredRows ) && [] !== $filteredRows ) {
				$fieldRows = $filteredRows;
			}
		}

		echo '<div class="options_group mf-constraints-group">';
		echo '<details>';
		echo '<summary class="mf-constraints-summary">' . esc_html__( 'Per-Field Min / Max / Step Rules & Custom Labels (Optional)', 'measureflow-for-woocommerce' ) . '</summary>';
		echo '<table class="widefat striped mf-constraints-table"><thead><tr>';
		echo '<th>' . esc_html__( 'Dimension', 'measureflow-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Custom Label', 'measureflow-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Min', 'measureflow-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Max', 'measureflow-for-woocommerce' ) . '</th>';
		echo '<th>' . esc_html__( 'Step', 'measureflow-for-woocommerce' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $fieldRows as $fKey => $fTitle ) {
			$fc = is_array( $constraints[ $fKey ] ?? null ) ? $constraints[ $fKey ] : [];
			echo '<tr data-mf-dim="' . esc_attr( $fKey ) . '">';
			echo '<td><strong>' . esc_html( $fTitle ) . '</strong></td>';
			echo '<td><input type="text" name="measureflow[labels][' . esc_attr( $fKey ) . ']" value="' . esc_attr( ProductSettings::asScalarString( $labels[ $fKey ] ?? '' ) ) . '" placeholder="' . esc_attr( $fTitle ) . '" /></td>';
			echo '<td><input type="text" class="short" name="measureflow[constraints][' . esc_attr( $fKey ) . '][min]" value="' . esc_attr( ProductSettings::asScalarString( $fc['min'] ?? '' ) ) . '" placeholder="0.5" /></td>';
			echo '<td><input type="text" class="short" name="measureflow[constraints][' . esc_attr( $fKey ) . '][max]" value="' . esc_attr( ProductSettings::asScalarString( $fc['max'] ?? '' ) ) . '" placeholder="100" /></td>';
			echo '<td><input type="text" class="short" name="measureflow[constraints][' . esc_attr( $fKey ) . '][step]" value="' . esc_attr( ProductSettings::asScalarString( $fc['step'] ?? '' ) ) . '" placeholder="0.1" /></td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
		echo '</details>';
		echo '</div>';

		/**
		 * Fires inside the MeasureFlow product data panel so extensions can add settings.
		 *
		 * @param \WC_Product          $product  Current WooCommerce product.
		 * @param array<string, mixed> $settings Sanitized settings.
		 */
		do_action( 'measureflow_admin_panel_fields', $product, $settings );

		echo '</div>';
	}

	/**
	 * Save product meta via WooCommerce CRUD object.
	 */
	public function saveProductMeta( mixed $product ): void {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}

		if ( ! isset( $_POST['measureflow_product_meta_nonce'] ) || ! is_string( $_POST['measureflow_product_meta_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['measureflow_product_meta_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'measureflow_save_product_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $product->get_id() ) ) {
			return;
		}

		$posted = [];
		if ( isset( $_POST['measureflow'] ) && is_array( $_POST['measureflow'] ) ) {
			$sanitizedPost = map_deep( wp_unslash( $_POST['measureflow'] ), 'sanitize_text_field' );
			$cleanArray    = ProductSettings::sanitizeRawInput( $sanitizedPost );
			if ( is_array( $cleanArray ) ) {
				$posted = $cleanArray;
			}
		}

		// Unchecked checkboxes are omitted from $_POST; normalize explicitly.
		$posted['enabled']           = ! empty( $posted['enabled'] ) ? 'yes' : 'no';
		$posted['show_price_suffix'] = ! empty( $posted['show_price_suffix'] ) ? 'yes' : 'no';

		ProductSettings::save( $product, $posted );
	}

	/**
	 * @return array<string, string>
	 */
	private function getTypeLabels(): array {
		return TypeRegistry::getTypeLabels();
	}

	/**
	 * @return array<string, string>
	 */
	private function getUnitOptions(): array {
		$options = array_merge(
			$this->getLengthUnitOptions(),
			$this->getAreaUnitOptions(),
			$this->getWeightUnitOptions()
		);

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_admin_unit_options', $options );
			if ( is_array( $filtered ) && [] !== $filtered ) {
				$options = $filtered;
			}
		}

		return $options;
	}

	/**
	 * @return array<string, string>
	 */
	private function getLengthUnitOptions(): array {
		return [
			'mm' => 'mm',
			'cm' => 'cm',
			'm'  => 'm',
			'km' => 'km',
			'in' => 'in',
			'ft' => 'ft',
			'yd' => 'yd',
			'mi' => 'mi',
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function getAreaUnitOptions(): array {
		return [
			'sq_mm' => 'mm²',
			'sq_cm' => 'cm²',
			'sq_m'  => 'm²',
			'sq_km' => 'km²',
			'ha'    => 'ha',
			'sq_in' => 'sq in',
			'sq_ft' => 'sq ft',
			'sq_yd' => 'sq yd',
			'acre'  => 'acre',
		];
	}

	/**
	 * @return array<string, string>
	 */
	private function getWeightUnitOptions(): array {
		return [
			'mg'  => 'mg',
			'g'   => 'g',
			'kg'  => 'kg',
			't'   => 't',
			'oz'  => 'oz',
			'lb'  => 'lb',
			'ton' => 'ton',
		];
	}
}
