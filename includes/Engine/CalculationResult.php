<?php
/**
 * Immutable server-side calculation result DTO.
 *
 * @package MeasureFlow\Core\Engine
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CalculationResult {

	/**
	 * @param array<string, array{value: string, unit: string}> $normalizedInputs
	 * @param array<string, mixed>                              $meta
	 */
	public function __construct(
		public readonly string $rawMeasurement,
		public readonly string $effectiveMeasurement,
		public readonly string $pricingUnit,
		public readonly string $unitPrice,
		public readonly int $packagesRequired,
		public readonly string $totalCoveredMeasurement,
		public readonly string $lineSubtotal,
		public readonly string $unitCartPrice,
		public readonly int $cartQuantity,
		public readonly string $totalPrice,
		public readonly array $normalizedInputs,
		public readonly array $meta = []
	) {}

	/**
	 * JSON-serializable snapshot for Store API, order item meta, and tests.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(): array {
		return array_merge(
			$this->meta,
			[
				'raw_measurement'           => $this->rawMeasurement,
				'effective_measurement'     => $this->effectiveMeasurement,
				'pricing_unit'              => $this->pricingUnit,
				'unit_price'                => $this->unitPrice,
				'packages_required'         => $this->packagesRequired,
				'total_covered_measurement' => $this->totalCoveredMeasurement,
				'line_subtotal'             => $this->lineSubtotal,
				'unit_cart_price'           => $this->unitCartPrice,
				'cart_quantity'             => $this->cartQuantity,
				'total_price'               => $this->totalPrice,
				'normalized_inputs'         => $this->normalizedInputs,
			]
		);
	}
}
