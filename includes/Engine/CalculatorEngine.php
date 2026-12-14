<?php
/**
 * Stateless, server-side single-source-of-truth measurement price calculator engine.
 *
 * Security invariant: NEVER reads price, total, unit_price, subtotal, or discount keys
 * from user inputs. All prices are derived exclusively from server-side CalculatorConfig.
 *
 * @package MeasureFlow\Core\Engine
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Engine;

use MeasureFlow\Core\Math\Decimal;
use MeasureFlow\Core\Parsing\LocaleNumberParser;
use MeasureFlow\Core\Units\UnitConverter;
use MeasureFlow\Core\Units\UnitRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CalculatorEngine {

	private const INTERNAL_SCALE = 18;
	private const OUTPUT_SCALE   = 12;

	/**
	 * Calculate authoritative measurement, package count, and line price.
	 *
	 * @param CalculatorConfig      $config             Server-side product calculator configuration.
	 * @param array<string, mixed>  $rawInputs          Untrusted dimensional inputs from frontend/API.
	 * @param int                   $requestedQuantity  Requested item quantity (>= 1).
	 * @param array<string, string> $inputUnitOverrides Optional buyer-selected frontend units per field.
	 * @param array<string, mixed>  $context            Optional execution context for extensions.
	 * @return CalculationResult
	 * @throws ValidationException On missing, invalid, or out-of-range inputs.
	 */
	public function calculate(
		CalculatorConfig $config,
		array $rawInputs,
		int $requestedQuantity = 1,
		array $inputUnitOverrides = [],
		array $context = []
	): CalculationResult {
		if ( $requestedQuantity < 1 ) {
			throw new ValidationException( 'invalid_quantity', 'Quantity must be at least 1.', 'quantity' );
		}

		// 1. Validate, normalize, and compute raw measurement for primary inputs.
		$single           = $this->computeSingleRawMeasurement( $config, $rawInputs, $inputUnitOverrides, $context );
		$rawMeasurement   = $single['raw_measurement'];
		$normalizedInputs = $single['normalized_inputs'];

		// 2. Allow extensions to adjust raw measurement (e.g. combining additional entries).
		if ( function_exists( 'apply_filters' ) ) {
			$filteredRaw = apply_filters( 'measureflow_raw_measurement', $rawMeasurement, $config, $normalizedInputs, $context, $this );
			if ( is_string( $filteredRaw ) && '' !== $filteredRaw ) {
				$rawMeasurement = $filteredRaw;
			}
		}

		// 3. Validate totalMin / totalMax against rawMeasurement.
		if ( null !== $config->totalMin && Decimal::comp( $rawMeasurement, $config->totalMin, self::OUTPUT_SCALE ) < 0 ) {
			throw new ValidationException(
				'total_below_min',
				esc_html( sprintf( 'Total measurement (%s %s) is below minimum (%s %s).', $rawMeasurement, $config->pricingUnit, $config->totalMin, $config->pricingUnit ) )
			);
		}
		if ( null !== $config->totalMax && Decimal::comp( $rawMeasurement, $config->totalMax, self::OUTPUT_SCALE ) > 0 ) {
			throw new ValidationException(
				'total_above_max',
				esc_html( sprintf( 'Total measurement (%s %s) exceeds maximum (%s %s).', $rawMeasurement, $config->pricingUnit, $config->totalMax, $config->pricingUnit ) )
			);
		}

		// 4. Resolve effective measurement (extensions may adjust before pricing).
		$effectiveMeasurement = $rawMeasurement;
		if ( function_exists( 'apply_filters' ) ) {
			$filteredEffective = apply_filters( 'measureflow_effective_measurement', $effectiveMeasurement, $rawMeasurement, $config, $normalizedInputs, $context );
			if ( is_string( $filteredEffective ) && '' !== $filteredEffective ) {
				$effectiveMeasurement = $filteredEffective;
			}
		}

		// 5. Resolve authoritative unit price.
		$unitPrice = $config->effectiveBasePrice();
		if ( function_exists( 'apply_filters' ) ) {
			$filteredUnitPrice = apply_filters( 'measureflow_unit_price', $unitPrice, $effectiveMeasurement, $config, $context );
			if ( is_string( $filteredUnitPrice ) && '' !== $filteredUnitPrice ) {
				$unitPrice = $filteredUnitPrice;
			}
		}

		// 6. Compute packages and line totals.
		if ( CalculatorConfig::MODE_QUANTITY_BASED === $config->mode ) {
			$coverage                = (string) $config->packageCoverage;
			$exactPackages           = Decimal::div( $effectiveMeasurement, $coverage, self::OUTPUT_SCALE );
			$packagesRequired        = max( 1, (int) Decimal::ceil( $exactPackages ) );
			$totalCoveredMeasurement = Decimal::trim( Decimal::mul( (string) $packagesRequired, $coverage, self::OUTPUT_SCALE ) );

			$effectiveBoxPrice = CalculatorConfig::PACKAGE_PRICE_PER_UNIT === $config->packagePriceBasis
				? Decimal::mul( $unitPrice, $coverage, self::INTERNAL_SCALE )
				: $unitPrice;

			$rawLineSubtotal = Decimal::mul( (string) $packagesRequired, $effectiveBoxPrice, self::OUTPUT_SCALE );
			$minPriceApplied = false;
			if ( null !== $config->minPrice && Decimal::comp( $rawLineSubtotal, $config->minPrice, self::OUTPUT_SCALE ) < 0 ) {
				$rawLineSubtotal = $config->minPrice;
				$minPriceApplied = true;
			}

			$lineSubtotal = Decimal::round( $rawLineSubtotal, $config->currencyDecimals, $config->roundingMode );
			$cartQuantity = $packagesRequired * $requestedQuantity;

			if ( $minPriceApplied ) {
				$totalPrice    = Decimal::round( Decimal::mul( $lineSubtotal, (string) $requestedQuantity, self::OUTPUT_SCALE ), $config->currencyDecimals, $config->roundingMode );
				$unitCartPrice = Decimal::round( Decimal::div( $totalPrice, (string) $cartQuantity, self::OUTPUT_SCALE ), $config->currencyDecimals, $config->roundingMode );
			} else {
				$unitCartPrice = Decimal::round( $effectiveBoxPrice, $config->currencyDecimals, $config->roundingMode );
				$totalPrice    = Decimal::round( Decimal::mul( $effectiveBoxPrice, (string) $cartQuantity, self::OUTPUT_SCALE ), $config->currencyDecimals, $config->roundingMode );
			}
		} else {
			$packagesRequired        = 1;
			$totalCoveredMeasurement = $effectiveMeasurement;

			$rawSubtotal = Decimal::mul( $effectiveMeasurement, $unitPrice, self::OUTPUT_SCALE );
			if ( null !== $config->minPrice && Decimal::comp( $rawSubtotal, $config->minPrice, self::OUTPUT_SCALE ) < 0 ) {
				$rawSubtotal = $config->minPrice;
			}

			$lineSubtotal  = Decimal::round( $rawSubtotal, $config->currencyDecimals, $config->roundingMode );
			$unitCartPrice = $lineSubtotal;
			$cartQuantity  = $requestedQuantity;
			$totalPrice    = Decimal::round(
				Decimal::mul( $unitCartPrice, (string) $cartQuantity, self::OUTPUT_SCALE ),
				$config->currencyDecimals,
				$config->roundingMode
			);
		}

		// 7. Collect optional extension metadata.
		$meta = [];
		if ( function_exists( 'apply_filters' ) ) {
			$filteredMeta = apply_filters(
				'measureflow_result_meta',
				$meta,
				[
					'config'                    => $config,
					'raw_measurement'           => $rawMeasurement,
					'effective_measurement'     => $effectiveMeasurement,
					'unit_price'                => $unitPrice,
					'packages_required'         => $packagesRequired,
					'total_covered_measurement' => $totalCoveredMeasurement,
					'requested_quantity'        => $requestedQuantity,
					'normalized_inputs'         => $normalizedInputs,
				],
				$context
			);
			if ( is_array( $filteredMeta ) ) {
				$meta = $filteredMeta;
			}
		}

		return new CalculationResult(
			rawMeasurement: $rawMeasurement,
			effectiveMeasurement: $effectiveMeasurement,
			pricingUnit: $config->pricingUnit,
			unitPrice: Decimal::trim( $unitPrice ),
			packagesRequired: $packagesRequired,
			totalCoveredMeasurement: $totalCoveredMeasurement,
			lineSubtotal: $lineSubtotal,
			unitCartPrice: $unitCartPrice,
			cartQuantity: $cartQuantity,
			totalPrice: $totalPrice,
			normalizedInputs: $normalizedInputs,
			meta: $meta
		);
	}

	/**
	 * Validate, normalize, and compute the raw measurement for a single dimensional input set.
	 *
	 * @param CalculatorConfig      $config             Product config.
	 * @param array<string, mixed>  $rawInputs          Dimensional inputs.
	 * @param array<string, string> $inputUnitOverrides Optional per-field unit overrides.
	 * @param array<string, mixed>  $context            Optional execution context.
	 * @return array{raw_measurement: string, normalized_inputs: array<string, array{value: string, unit: string}>}
	 * @throws ValidationException On missing, invalid, or out-of-range inputs.
	 */
	public function computeSingleRawMeasurement(
		CalculatorConfig $config,
		array $rawInputs,
		array $inputUnitOverrides = [],
		array $context = []
	): array {
		$typeDef = TypeRegistry::getType( $config->type );
		if ( null === $typeDef || empty( $typeDef['fields'] ) || ! is_array( $typeDef['fields'] ) || ! is_callable( $typeDef['compute'] ?? null ) ) {
			throw new ValidationException( 'invalid_config', esc_html( sprintf( 'Unsupported calculator type: "%s".', $config->type ) ) );
		}

		$normalizedInputs = [];

		foreach ( $typeDef['fields'] as $field => $expectedCategory ) {
			$fieldKey = (string) $field;
			$expCat   = (string) $expectedCategory;

			if ( ! array_key_exists( $fieldKey, $rawInputs ) || '' === $rawInputs[ $fieldKey ] || null === $rawInputs[ $fieldKey ] ) {
				throw new ValidationException(
					'missing_input',
					esc_html( sprintf( 'Required measurement input "%s" is missing.', $fieldKey ) ),
					esc_html( $fieldKey )
				);
			}

			$unitRaw = $inputUnitOverrides[ $fieldKey ] ?? $config->getDefaultInputUnit( $fieldKey );
			$unit    = UnitRegistry::canonicalize( $unitRaw );
			if ( UnitRegistry::getCategory( $unit ) !== $expCat ) {
				throw new ValidationException(
					'invalid_unit',
					esc_html( sprintf( 'Unit "%s" is invalid for field "%s" (expected %s).', $unitRaw, $fieldKey, $expCat ) ),
					esc_html( $fieldKey )
				);
			}

			$parsed = LocaleNumberParser::parse(
				$rawInputs[ $fieldKey ],
				$config->decimalSeparator,
				$config->thousandSeparator,
				true,
				$fieldKey
			);

			if ( Decimal::comp( $parsed, '0', self::OUTPUT_SCALE ) <= 0 ) {
				throw new ValidationException(
					'non_positive_input',
					esc_html( sprintf( 'Measurement "%s" must be greater than zero.', $fieldKey ) ),
					esc_html( $fieldKey )
				);
			}

			$this->validateFieldConstraint( $config, $fieldKey, $parsed, $unit );

			$normalizedInputs[ $fieldKey ] = [
				'value' => $parsed,
				'unit'  => $unit,
			];
		}

		$compute  = $typeDef['compute'];
		$computed = $compute( $config, $normalizedInputs, $context, $rawInputs, $inputUnitOverrides );
		if ( is_array( $computed ) && isset( $computed['raw_measurement'] ) ) {
			$rawMeasurement = (string) $computed['raw_measurement'];
			if ( isset( $computed['normalized_inputs'] ) && is_array( $computed['normalized_inputs'] ) ) {
				$normalizedInputs = $computed['normalized_inputs'];
			}
		} else {
			$rawMeasurement = (string) $computed;
		}

		return [
			'raw_measurement'   => $rawMeasurement,
			'normalized_inputs' => $normalizedInputs,
		];
	}

	/**
	 * Validate a parsed input against its FieldConstraint (converting unit first if needed).
	 */
	private function validateFieldConstraint(
		CalculatorConfig $config,
		string $field,
		string $parsedValue,
		string $inputUnit
	): void {
		if ( ! isset( $config->constraints[ $field ] ) ) {
			return;
		}

		$constraint   = $config->constraints[ $field ];
		$valueInBound = UnitConverter::convert( $parsedValue, $inputUnit, $constraint->unit, self::OUTPUT_SCALE );

		if ( null !== $constraint->min && Decimal::comp( $valueInBound, $constraint->min, self::OUTPUT_SCALE ) < 0 ) {
			throw new ValidationException(
				'below_min',
				esc_html( sprintf( 'Field "%s" (%s %s) is below minimum (%s %s).', $field, $valueInBound, $constraint->unit, $constraint->min, $constraint->unit ) ),
				esc_html( $field )
			);
		}

		if ( null !== $constraint->max && Decimal::comp( $valueInBound, $constraint->max, self::OUTPUT_SCALE ) > 0 ) {
			throw new ValidationException(
				'above_max',
				esc_html( sprintf( 'Field "%s" (%s %s) exceeds maximum (%s %s).', $field, $valueInBound, $constraint->unit, $constraint->max, $constraint->unit ) ),
				esc_html( $field )
			);
		}

		if ( null !== $constraint->step ) {
			$base = $constraint->min ?? '0';
			if ( ! Decimal::isMultipleOf( $valueInBound, $constraint->step, $base ) ) {
				throw new ValidationException(
					'invalid_step',
					esc_html( sprintf( 'Field "%s" (%s %s) does not match required step %s.', $field, $valueInBound, $constraint->unit, $constraint->step ) ),
					esc_html( $field )
				);
			}
		}
	}
}
