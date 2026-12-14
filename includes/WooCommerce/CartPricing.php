<?php
/**
 * Server-side single-source-of-truth cart, checkout, and HPOS order pricing engine.
 *
 * Security & correctness invariants:
 * - NEVER trusts or reads any frontend price, subtotal, or total field.
 * - Uses an idempotent recalculation guard (NEVER the broken `did_action >= 2` skip).
 * - Persists order item metadata via WooCommerce CRUD APIs (100% HPOS compatible).
 *
 * @package MeasureFlow\Core\WooCommerce
 */

declare(strict_types=1);

namespace MeasureFlow\Core\WooCommerce;

use MeasureFlow\Core\Engine\CalculationResult;
use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\Engine\CalculatorEngine;
use MeasureFlow\Core\Engine\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CartPricing {

	private CalculatorEngine $engine;
	private bool $isRecalculating = false;

	public function __construct( ?CalculatorEngine $engine = null ) {
		$this->engine = $engine ?? new CalculatorEngine();
	}

	public function register(): void {
		add_filter( 'woocommerce_add_to_cart_validation', [ $this, 'validateAddToCart' ], 10, 5 );
		add_filter( 'woocommerce_add_cart_item_data', [ $this, 'attachCartItemData' ], 10, 4 );
		add_filter( 'woocommerce_add_to_cart_quantity', [ $this, 'adjustQuantityBasedCount' ], 10, 2 );
		add_filter( 'woocommerce_get_cart_item_from_session', [ $this, 'restoreFromSession' ], 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', [ $this, 'recalculateCartTotals' ], 20, 1 );
		add_filter( 'woocommerce_get_item_data', [ $this, 'displayCartItemData' ], 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', [ $this, 'persistOrderLineItemMeta' ], 10, 4 );
	}

	/**
	 * Validate measurement inputs before adding to cart.
	 *
	 * @param bool                 $passed        Current validation status.
	 * @param int                  $productId     Product ID.
	 * @param int                  $quantity      Requested quantity.
	 * @param int                  $variationId   Variation ID (if variable product).
	 * @param array<string, mixed> $variations    Variation attributes.
	 */
	public function validateAddToCart(
		mixed $passed,
		mixed $productId,
		mixed $quantity,
		mixed $variationId = 0,
		mixed $variations = []
	): bool {
		if ( ! $passed ) {
			return false;
		}

		$prodIdInt = is_numeric( $productId ) ? (int) $productId : 0;
		$varIdInt  = is_numeric( $variationId ) ? (int) $variationId : 0;
		$qtyInt    = is_numeric( $quantity ) ? max( 1, (int) round( (float) $quantity ) ) : 1;

		$product = $this->resolveProduct( $prodIdInt, $varIdInt );
		if ( null === $product ) {
			return true;
		}

		$config = ProductSettings::buildConfig( $product );
		if ( null === $config ) {
			return true;
		}

		$payload = $this->extractSubmissionFromPost();
		$context = $this->buildCalculationContext( $product, $config );

		try {
			$this->engine->calculate(
				$config,
				$payload['inputs'],
				$qtyInt,
				$payload['units'],
				$context
			);
			return true;
		} catch ( ValidationException $e ) {
			if ( function_exists( 'wc_add_notice' ) ) {
				wc_add_notice( $e->getMessage(), 'error' );
			}
			return false;
		}
	}

	/**
	 * Attach ONLY canonical dimensional inputs & unique signature to cart item data.
	 *
	 * @param mixed $cartItemData Existing cart item data.
	 * @param mixed $productId    Product ID.
	 * @param mixed $variationId  Variation ID.
	 * @param mixed $quantity     Requested quantity.
	 * @return array<string, mixed>
	 */
	public function attachCartItemData(
		mixed $cartItemData,
		mixed $productId,
		mixed $variationId = 0,
		mixed $quantity = 1
	): array {
		if ( ! is_array( $cartItemData ) ) {
			$cartItemData = [];
		}

		$prodIdInt = is_numeric( $productId ) ? (int) $productId : 0;
		$varIdInt  = is_numeric( $variationId ) ? (int) $variationId : 0;
		$qtyInt    = is_numeric( $quantity ) ? max( 1, (int) round( (float) $quantity ) ) : 1;

		$product = $this->resolveProduct( $prodIdInt, $varIdInt );
		if ( null === $product ) {
			return $cartItemData;
		}

		$config = ProductSettings::buildConfig( $product );
		if ( null === $config ) {
			return $cartItemData;
		}

		// Accept programmatic cart_item_data inputs OR verified form POST inputs.
		if ( isset( $cartItemData['measureflow_inputs'] ) && is_array( $cartItemData['measureflow_inputs'] ) ) {
			$rawInputs = $cartItemData['measureflow_inputs'];
			$rawUnits  = isset( $cartItemData['measureflow_units'] ) && is_array( $cartItemData['measureflow_units'] )
				? $cartItemData['measureflow_units']
				: [];
		} else {
			$payload   = $this->extractSubmissionFromPost();
			$rawInputs = $payload['inputs'];
			$rawUnits  = $payload['units'];
		}

		$context = $this->buildCalculationContext( $product, $config, $cartItemData );

		try {
			$result = $this->engine->calculate(
				$config,
				$rawInputs,
				$qtyInt,
				$rawUnits,
				$context
			);
		} catch ( ValidationException ) {
			return $cartItemData;
		}

		$canonicalInputs = [];
		$canonicalUnits  = [];
		foreach ( $result->normalizedInputs as $field => $entry ) {
			$canonicalInputs[ $field ] = $entry['value'];
			$canonicalUnits[ $field ]  = $entry['unit'];
		}

		ksort( $canonicalInputs );
		ksort( $canonicalUnits );

		$signaturePayload = wp_json_encode(
			[
				'product_id' => $product->get_id(),
				'inputs'     => $canonicalInputs,
				'units'      => $canonicalUnits,
			]
		);

		$cartItemData['measureflow_inputs']    = $canonicalInputs;
		$cartItemData['measureflow_units']     = $canonicalUnits;
		$cartItemData['measureflow_signature'] = hash( 'sha256', (string) $signaturePayload );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_cart_item_data', $cartItemData, $result, $product, $qtyInt, $context );
			if ( is_array( $filtered ) ) {
				$cartItemData = $filtered;
			}
		}

		return $cartItemData;
	}

	/**
	 * In quantity_based mode, set authoritative cart quantity to packagesRequired.
	 */
	public function adjustQuantityBasedCount( mixed $quantity, mixed $productId ): int|float {
		$fallbackQty = is_int( $quantity ) || is_float( $quantity )
			? $quantity
			: ( is_numeric( $quantity ) ? (int) round( (float) $quantity ) : 1 );

		if ( ! function_exists( 'wc_get_product' ) || ! is_numeric( $productId ) ) {
			return $fallbackQty;
		}

		$product = wc_get_product( (int) $productId );
		if ( ! $product instanceof \WC_Product ) {
			return $fallbackQty;
		}

		$config = ProductSettings::buildConfig( $product );
		if ( null === $config || CalculatorConfig::MODE_QUANTITY_BASED !== $config->mode ) {
			return $fallbackQty;
		}

		$payload = $this->extractSubmissionFromPost();
		if ( [] === $payload['inputs'] ) {
			return $fallbackQty;
		}

		$context = $this->buildCalculationContext( $product, $config );

		try {
			$result = $this->engine->calculate(
				$config,
				$payload['inputs'],
				1,
				$payload['units'],
				$context
			);
			return $result->packagesRequired;
		} catch ( ValidationException ) {
			return $fallbackQty;
		}
	}

	/**
	 * Restore MeasureFlow cart item metadata from WooCommerce session.
	 *
	 * @param mixed $cartItem Cart item.
	 * @param mixed $values   Stored session values.
	 * @return array<string, mixed>
	 */
	public function restoreFromSession( mixed $cartItem, mixed $values ): array {
		if ( ! is_array( $cartItem ) ) {
			$cartItem = [];
		}
		if ( ! is_array( $values ) ) {
			return $cartItem;
		}

		foreach ( [ 'measureflow_inputs', 'measureflow_units', 'measureflow_signature' ] as $key ) {
			if ( array_key_exists( $key, $values ) ) {
				$cartItem[ $key ] = $values[ $key ];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_restore_cart_item_from_session', $cartItem, $values );
			if ( is_array( $filtered ) ) {
				$cartItem = $filtered;
			}
		}

		return $cartItem;
	}

	/**
	 * Idempotent server-side recalculation across Classic Cart, Classic Checkout, and Store API Blocks.
	 */
	public function recalculateCartTotals( mixed $cart ): void {
		if ( ! $cart instanceof \WC_Cart || $this->isRecalculating ) {
			return;
		}

		if ( is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$this->isRecalculating = true;

		try {
			foreach ( $cart->get_cart() as $cartItemKey => $cartItem ) {
				if ( empty( $cartItem['measureflow_inputs'] ) || ! is_array( $cartItem['measureflow_inputs'] ) ) {
					continue;
				}

				$product = $cartItem['data'] ?? null;
				if ( ! $product instanceof \WC_Product ) {
					continue;
				}

				$config = ProductSettings::buildConfig( $product );
				if ( null === $config ) {
					continue;
				}

				$units   = isset( $cartItem['measureflow_units'] ) && is_array( $cartItem['measureflow_units'] )
					? $cartItem['measureflow_units']
					: [];
				$context = $this->buildCalculationContext( $product, $config, $cartItem );

				try {
					$result = $this->engine->calculate(
						$config,
						$cartItem['measureflow_inputs'],
						1,
						$units,
						$context
					);
				} catch ( ValidationException ) {
					continue;
				}

				// Authoritative server-side unit cart price (numeric string avoids float drift).
				$product->set_price( $result->unitCartPrice );

				// Persist fresh authoritative snapshot onto cart contents for Store API & order creation.
				if ( isset( $cart->cart_contents[ $cartItemKey ] ) ) {
					$cart->cart_contents[ $cartItemKey ]['measureflow_result'] = $result->toArray();
				}

				/**
				 * Fires after authoritative server-side calculation on a cart item.
				 *
				 * @param CalculationResult    $result      Authoritative calculation result.
				 * @param array<string, mixed> $cartItem    WooCommerce cart item array.
				 * @param \WC_Cart             $cart        WooCommerce cart instance.
				 * @param string               $cartItemKey Cart item key.
				 */
				do_action( 'measureflow_after_calculation', $result, $cartItem, $cart, $cartItemKey );
			}
		} finally {
			$this->isRecalculating = false;
		}
	}

	/**
	 * Display human-readable measurement rows in Classic Cart, Classic Checkout, and Cart/Checkout Blocks.
	 *
	 * @param array<int, array<string, string>> $itemData Existing display rows.
	 * @param array<string, mixed>              $cartItem Cart item data.
	 * @return array<int, array<string, string>>
	 */
	public function displayCartItemData( mixed $itemData, mixed $cartItem ): array {
		if ( ! is_array( $itemData ) ) {
			$itemData = [];
		}
		if ( ! is_array( $cartItem ) ) {
			return $itemData;
		}

		if ( empty( $cartItem['measureflow_inputs'] ) || ! is_array( $cartItem['measureflow_inputs'] ) ) {
			if ( function_exists( 'apply_filters' ) ) {
				$filtered = apply_filters( 'measureflow_cart_item_display_data', $itemData, $cartItem );
				if ( is_array( $filtered ) ) {
					$itemData = $filtered;
				}
			}

			return $itemData;
		}

		$product  = $cartItem['data'] ?? null;
		$settings = $product instanceof \WC_Product ? ProductSettings::getRaw( $product ) : ProductSettings::defaults();
		$units    = is_array( $cartItem['measureflow_units'] ?? null ) ? $cartItem['measureflow_units'] : [];
		$fields   = ProductSettings::getFieldsForType( ProductSettings::asScalarString( $settings['type'] ?? '' ) );

		foreach ( $cartItem['measureflow_inputs'] as $field => $val ) {
			if ( ! is_scalar( $val ) ) {
				continue;
			}
			$fieldStr  = (string) $field;
			$label     = ProductSettings::asScalarString( $settings['labels'][ $fieldStr ] ?? $fields[ $fieldStr ] ?? ucfirst( $fieldStr ), ucfirst( $fieldStr ) );
			$unit      = ProductSettings::asScalarString( $units[ $fieldStr ] ?? '' );
			$unitLabel = '' !== $unit ? ' ' . ProductSettings::getUnitDisplayLabel( $unit ) : '';

			$itemData[] = [
				'key'     => $label,
				'value'   => (string) $val . $unitLabel,
				'display' => (string) $val . $unitLabel,
			];
		}

		if ( isset( $cartItem['measureflow_result'] ) && is_array( $cartItem['measureflow_result'] ) ) {
			$res       = $cartItem['measureflow_result'];
			$unitLabel = ProductSettings::getUnitDisplayLabel(
				ProductSettings::asScalarString( $res['pricing_unit'] ?? $settings['pricing_unit'] ?? 'sq_m', 'sq_m' ),
				ProductSettings::asScalarString( $settings['unit_label'] ?? '' )
			);

			$totalDisplay = ProductSettings::asScalarString( $res['effective_measurement'] ?? '' ) . ' ' . $unitLabel;
			$itemData[]   = [
				'key'     => __( 'Total Measurement', 'measureflow-for-woocommerce' ),
				'value'   => $totalDisplay,
				'display' => $totalDisplay,
			];

			if ( CalculatorConfig::MODE_QUANTITY_BASED === ProductSettings::asScalarString( $settings['mode'] ?? '' ) && ! empty( $res['packages_required'] ) ) {
				$covDisplay = sprintf(
					/* translators: 1: number of boxes/rolls, 2: total covered measurement, 3: unit label */
					__( '%1$d boxes (covers %2$s %3$s)', 'measureflow-for-woocommerce' ),
					(int) $res['packages_required'],
					ProductSettings::asScalarString( $res['total_covered_measurement'] ?? '' ),
					$unitLabel
				);
				$itemData[] = [
					'key'     => __( 'Coverage', 'measureflow-for-woocommerce' ),
					'value'   => $covDisplay,
					'display' => $covDisplay,
				];
			}
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_cart_item_display_data', $itemData, $cartItem );
			if ( is_array( $filtered ) ) {
				$itemData = $filtered;
			}
		}

		return $itemData;
	}

	/**
	 * Persist measurement rows and JSON calculation snapshot to HPOS-compatible WC_Order_Item_Product.
	 *
	 * @param mixed $item        Order line item.
	 * @param mixed $cartItemKey Cart item key.
	 * @param mixed $values      Cart item values.
	 * @param mixed $order       Order object.
	 */
	public function persistOrderLineItemMeta(
		mixed $item,
		mixed $cartItemKey,
		mixed $values,
		mixed $order
	): void {
		if ( ! $item instanceof \WC_Order_Item_Product || ! $order instanceof \WC_Order || ! is_array( $values ) ) {
			return;
		}
		if ( empty( $values['measureflow_inputs'] ) || ! is_array( $values['measureflow_inputs'] ) ) {
			return;
		}

		$rows = $this->displayCartItemData( [], $values );
		foreach ( $rows as $row ) {
			$item->add_meta_data( $row['key'], $row['value'], false );
		}

		if ( isset( $values['measureflow_result'] ) && is_array( $values['measureflow_result'] ) ) {
			$item->add_meta_data( '_measureflow_calculation', wp_json_encode( $values['measureflow_result'] ), true );
		}

		/**
		 * Fires after MeasureFlow persists core calculation metadata onto an HPOS order line item.
		 *
		 * @param \WC_Order_Item_Product $item        Order line item.
		 * @param string                 $cartItemKey Cart item key.
		 * @param array<string, mixed>   $values      Cart item values.
		 * @param \WC_Order              $order       WooCommerce order.
		 */
		do_action( 'measureflow_persist_order_line_item', $item, $cartItemKey, $values, $order );
	}

	/**
	 * Build extensible calculation context for the current product and cart item.
	 *
	 * @param \WC_Product          $product      Product or variation.
	 * @param CalculatorConfig     $config       Authoritative server config.
	 * @param array<string, mixed> $cartItemData Optional cart item data.
	 * @return array<string, mixed>
	 */
	private function buildCalculationContext(
		\WC_Product $product,
		CalculatorConfig $config,
		array $cartItemData = []
	): array {
		$context = [
			'product'        => $product,
			'cart_item_data' => $cartItemData,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_calculation_context', $context, $product, $config, $cartItemData );
			if ( is_array( $filtered ) ) {
				$context = $filtered;
			}
		}

		return $context;
	}

	/**
	 * Extract ONLY sanitized dimensional inputs from $_POST (never price/total fields).
	 *
	 * @return array{inputs: array<string, string>, units: array<string, string>}
	 */
	private function extractSubmissionFromPost(): array {
		$empty = [
			'inputs' => [],
			'units'  => [],
		];

		if ( ! isset( $_POST['measureflow_nonce'] ) || ! is_string( $_POST['measureflow_nonce'] ) ) {
			return $empty;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['measureflow_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'measureflow_add_to_cart' ) ) {
			return $empty;
		}

		$inputs = [];
		if ( isset( $_POST['measureflow_inputs'] ) && is_array( $_POST['measureflow_inputs'] ) ) {
			$sanitizedInputs = map_deep( wp_unslash( $_POST['measureflow_inputs'] ), 'sanitize_text_field' );
			if ( is_array( $sanitizedInputs ) ) {
				foreach ( $sanitizedInputs as $key => $val ) {
					if ( is_scalar( $val ) ) {
						$inputs[ sanitize_key( (string) $key ) ] = (string) $val;
					}
				}
			}
		}

		$units = [];
		if ( isset( $_POST['measureflow_units'] ) && is_array( $_POST['measureflow_units'] ) ) {
			$sanitizedUnits = map_deep( wp_unslash( $_POST['measureflow_units'] ), 'sanitize_text_field' );
			if ( is_array( $sanitizedUnits ) ) {
				foreach ( $sanitizedUnits as $key => $val ) {
					if ( is_scalar( $val ) ) {
						$units[ sanitize_key( (string) $key ) ] = (string) $val;
					}
				}
			}
		}

		return [
			'inputs' => $inputs,
			'units'  => $units,
		];
	}

	private function resolveProduct( int $productId, int $variationId ): ?\WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$targetId = $variationId > 0 ? $variationId : $productId;
		$product  = wc_get_product( $targetId );
		return $product instanceof \WC_Product ? $product : null;
	}
}
