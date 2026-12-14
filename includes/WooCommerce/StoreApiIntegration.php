<?php
/**
 * WooCommerce Cart & Checkout Blocks Store API integration.
 *
 * Exposes structured read-only measurement data on /wc/store/v1/cart items via ExtendSchema
 * and prevents Store API add-to-cart requests from bypassing measurement validation.
 *
 * @package MeasureFlow\Core\WooCommerce
 */

declare(strict_types=1);

namespace MeasureFlow\Core\WooCommerce;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartItemSchema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class StoreApiIntegration {

	public function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->registerStoreApiSchema();
		} else {
			add_action( 'woocommerce_blocks_loaded', [ $this, 'registerStoreApiSchema' ] );
		}
		add_action( 'woocommerce_store_api_validate_add_to_cart', [ $this, 'validateStoreApiAddToCart' ], 10, 2 );
	}

	/**
	 * Register MeasureFlow read-only extension data on CartItemSchema.
	 */
	public function registerStoreApiSchema(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_endpoint_data' ) ) {
			return;
		}

		if ( ! class_exists( CartItemSchema::class ) ) {
			return;
		}

		woocommerce_store_api_register_endpoint_data(
			[
				'endpoint'        => CartItemSchema::IDENTIFIER,
				'namespace'       => 'measureflow',
				'data_callback'   => [ $this, 'getCartItemExtensionData' ],
				'schema_callback' => [ $this, 'getCartItemExtensionSchema' ],
				'schema_type'     => ARRAY_A,
			]
		);
	}

	/**
	 * Reject direct Store API add-item calls for measurement-enabled products without measurements.
	 *
	 * @param \WC_Product          $product Product being added.
	 * @param array<string, mixed> $request Add-to-cart request payload.
	 * @throws RouteException When measurement inputs are missing.
	 */
	public function validateStoreApiAddToCart( mixed $product, mixed $request ): void {
		if ( ! $product instanceof \WC_Product || null === ProductSettings::buildConfig( $product ) ) {
			return;
		}

		$cartItemData = is_array( $request ) && isset( $request['cart_item_data'] ) && is_array( $request['cart_item_data'] )
			? $request['cart_item_data']
			: [];

		if ( empty( $cartItemData['measureflow_inputs'] ) || ! is_array( $cartItemData['measureflow_inputs'] ) ) {
			if ( class_exists( RouteException::class ) ) {
				throw new RouteException(
					'measureflow_missing_measurements',
					esc_html__( 'Please enter product measurements on the product page before adding to cart.', 'measureflow-for-woocommerce' ),
					400
				);
			}
		}
	}

	/**
	 * Return structured read-only measurement snapshot for a Store API cart item.
	 *
	 * @param array<string, mixed> $cartItem WooCommerce cart item array.
	 * @return array<string, mixed>
	 */
	public function getCartItemExtensionData( mixed $cartItem ): array {
		if ( ! is_array( $cartItem ) || empty( $cartItem['measureflow_result'] ) || ! is_array( $cartItem['measureflow_result'] ) ) {
			return [
				'enabled'                   => false,
				'raw_measurement'           => '',
				'effective_measurement'     => '',
				'pricing_unit'              => '',
				'packages_required'         => 0,
				'total_covered_measurement' => '',
				'unit_price'                => '',
				'total_price'               => '',
				'inputs'                    => [],
			];
		}

		$res = $cartItem['measureflow_result'];

		$data = [
			'enabled'                   => true,
			'raw_measurement'           => (string) ( $res['raw_measurement'] ?? '' ),
			'effective_measurement'     => (string) ( $res['effective_measurement'] ?? '' ),
			'pricing_unit'              => (string) ( $res['pricing_unit'] ?? '' ),
			'packages_required'         => (int) ( $res['packages_required'] ?? 1 ),
			'total_covered_measurement' => (string) ( $res['total_covered_measurement'] ?? '' ),
			'unit_price'                => (string) ( $res['unit_price'] ?? '' ),
			'total_price'               => (string) ( $res['total_price'] ?? '' ),
			'inputs'                    => is_array( $res['normalized_inputs'] ?? null ) ? $res['normalized_inputs'] : [],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_store_api_cart_item_data', $data, $cartItem );
			if ( is_array( $filtered ) ) {
				$data = $filtered;
			}
		}

		return $data;
	}

	/**
	 * JSON Schema for Store API cart-item extension data.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function getCartItemExtensionSchema(): array {
		$schema = [
			'enabled'                   => [
				'description' => __( 'Whether MeasureFlow calculation is active for this cart item.', 'measureflow-for-woocommerce' ),
				'type'        => 'boolean',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'raw_measurement'           => [
				'description' => __( 'Raw calculated measurement in pricing unit.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'effective_measurement'     => [
				'description' => __( 'Effective calculated measurement in the pricing unit.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'pricing_unit'              => [
				'description' => __( 'Canonical pricing unit.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'packages_required'         => [
				'description' => __( 'Number of boxes or rolls required.', 'measureflow-for-woocommerce' ),
				'type'        => 'integer',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'total_covered_measurement' => [
				'description' => __( 'Total area or quantity covered by required packages.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'unit_price'                => [
				'description' => __( 'Authoritative unit price.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'total_price'               => [
				'description' => __( 'Authoritative line price.', 'measureflow-for-woocommerce' ),
				'type'        => 'string',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
			'inputs'                    => [
				'description' => __( 'Normalized dimensional inputs submitted by the shopper.', 'measureflow-for-woocommerce' ),
				'type'        => 'object',
				'context'     => [ 'view', 'edit' ],
				'readonly'    => true,
			],
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_store_api_cart_item_schema', $schema );
			if ( is_array( $filtered ) ) {
				$schema = $filtered;
			}
		}

		return $schema;
	}
}
