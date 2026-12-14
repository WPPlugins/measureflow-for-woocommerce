<?php
/**
 * Immutable server-side calculator configuration DTO.
 *
 * @package MeasureFlow\Core\Engine
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Engine;

use MeasureFlow\Core\Math\Decimal;
use MeasureFlow\Core\Units\UnitRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CalculatorConfig {

	public const MODE_USER_DEFINED   = 'user_defined';
	public const MODE_QUANTITY_BASED = 'quantity_based';

	public const PACKAGE_PRICE_PER_PACKAGE = 'per_package';
	public const PACKAGE_PRICE_PER_UNIT    = 'per_unit';

	public const TYPE_LENGTH  = 'length';
	public const TYPE_WEIGHT  = 'weight';
	public const TYPE_AREA    = 'area';
	public const TYPE_AREA_LW = 'area_lw';

	public readonly string $mode;
	public readonly string $type;
	public readonly string $pricingUnit;
	/** @var array<string, string> */
	public readonly array $inputUnits;
	public readonly string $basePrice;
	public readonly ?string $salePrice;
	public readonly ?string $packageCoverage;
	public readonly ?string $minPrice;
	/** @var array<string, FieldConstraint> */
	public readonly array $constraints;
	public readonly ?string $totalMin;
	public readonly ?string $totalMax;
	public readonly int $currencyDecimals;
	public readonly string $roundingMode;
	public readonly string $decimalSeparator;
	public readonly string $thousandSeparator;
	public readonly string $packagePriceBasis;

	/**
	 * @param array<string, string>          $inputUnits
	 * @param array<string, FieldConstraint> $constraints
	 */
	public function __construct(
		string $mode,
		string $type,
		string $pricingUnit,
		string $basePrice,
		array $inputUnits = [],
		?string $salePrice = null,
		?string $packageCoverage = null,
		?string $minPrice = null,
		array $constraints = [],
		?string $totalMin = null,
		?string $totalMax = null,
		int $currencyDecimals = 2,
		string $roundingMode = 'half_up',
		string $decimalSeparator = '.',
		string $thousandSeparator = ',',
		string $packagePriceBasis = self::PACKAGE_PRICE_PER_PACKAGE
	) {
		if ( self::MODE_USER_DEFINED !== $mode && self::MODE_QUANTITY_BASED !== $mode ) {
			throw new ValidationException( 'invalid_config', esc_html( sprintf( 'Unsupported calculator mode: "%s".', $mode ) ) );
		}

		$expectedCategory = TypeRegistry::getOutputCategory( $type );
		if ( null === $expectedCategory ) {
			throw new ValidationException( 'invalid_config', esc_html( sprintf( 'Unsupported calculator type: "%s".', $type ) ) );
		}

		$canonicalPricingUnit = UnitRegistry::canonicalize( $pricingUnit );
		if ( UnitRegistry::getCategory( $canonicalPricingUnit ) !== $expectedCategory ) {
			throw new ValidationException(
				'invalid_config',
				esc_html( sprintf( 'Pricing unit "%s" does not match type "%s" (expected %s).', $pricingUnit, $type, $expectedCategory ) )
			);
		}

		$normBase = Decimal::trim( Decimal::normalize( $basePrice ) );
		if ( Decimal::comp( $normBase, '0' ) < 0 ) {
			throw new ValidationException( 'invalid_config', 'Base price cannot be negative.' );
		}

		$normSale = null !== $salePrice && '' !== trim( $salePrice )
			? Decimal::trim( Decimal::normalize( $salePrice ) )
			: null;
		if ( null !== $normSale && Decimal::comp( $normSale, '0' ) < 0 ) {
			throw new ValidationException( 'invalid_config', 'Sale price cannot be negative.' );
		}

		$normCoverage = null !== $packageCoverage && '' !== trim( $packageCoverage )
			? Decimal::trim( Decimal::normalize( $packageCoverage ) )
			: null;
		if ( self::MODE_QUANTITY_BASED === $mode ) {
			if ( null === $normCoverage || Decimal::comp( $normCoverage, '0' ) <= 0 ) {
				throw new ValidationException( 'invalid_config', 'Quantity-based mode requires packageCoverage > 0.' );
			}
		}

		$normMinPrice = null !== $minPrice && '' !== trim( $minPrice )
			? Decimal::trim( Decimal::normalize( $minPrice ) )
			: null;
		if ( null !== $normMinPrice && Decimal::comp( $normMinPrice, '0' ) < 0 ) {
			throw new ValidationException( 'invalid_config', 'Minimum price cannot be negative.' );
		}

		$normTotalMin = null !== $totalMin && '' !== trim( $totalMin )
			? Decimal::trim( Decimal::normalize( $totalMin ) )
			: null;
		$normTotalMax = null !== $totalMax && '' !== trim( $totalMax )
			? Decimal::trim( Decimal::normalize( $totalMax ) )
			: null;
		if ( null !== $normTotalMin && Decimal::comp( $normTotalMin, '0' ) < 0 ) {
			throw new ValidationException( 'invalid_config', 'totalMin cannot be negative.' );
		}
		if ( null !== $normTotalMax && Decimal::comp( $normTotalMax, '0' ) < 0 ) {
			throw new ValidationException( 'invalid_config', 'totalMax cannot be negative.' );
		}
		if ( null !== $normTotalMin && null !== $normTotalMax && Decimal::comp( $normTotalMin, $normTotalMax ) > 0 ) {
			throw new ValidationException( 'invalid_config', 'totalMin cannot exceed totalMax.' );
		}

		if ( $currencyDecimals < 0 || $currencyDecimals > 6 ) {
			throw new ValidationException( 'invalid_config', 'currencyDecimals must be between 0 and 6.' );
		}
		if ( 'half_up' !== $roundingMode && 'half_even' !== $roundingMode ) {
			throw new ValidationException( 'invalid_config', esc_html( sprintf( 'Unsupported rounding mode: "%s".', $roundingMode ) ) );
		}

		$canonicalInputUnits = [];
		foreach ( $inputUnits as $field => $u ) {
			$canonicalInputUnits[ $field ] = UnitRegistry::canonicalize( $u );
		}

		$this->mode              = $mode;
		$this->type              = $type;
		$this->pricingUnit       = $canonicalPricingUnit;
		$this->inputUnits        = $canonicalInputUnits;
		$this->basePrice         = $normBase;
		$this->salePrice         = $normSale;
		$this->packageCoverage   = $normCoverage;
		$this->minPrice          = $normMinPrice;
		$this->constraints       = $constraints;
		$this->totalMin          = $normTotalMin;
		$this->totalMax          = $normTotalMax;
		$this->currencyDecimals  = $currencyDecimals;
		$this->roundingMode      = $roundingMode;
		$this->decimalSeparator  = $decimalSeparator;
		$this->thousandSeparator = $thousandSeparator;
		$this->packagePriceBasis = self::PACKAGE_PRICE_PER_UNIT === $packagePriceBasis
			? self::PACKAGE_PRICE_PER_UNIT
			: self::PACKAGE_PRICE_PER_PACKAGE;
	}

	/**
	 * Effective base price (prefers salePrice when set and strictly lower than basePrice).
	 */
	public function effectiveBasePrice(): string {
		if ( null !== $this->salePrice && Decimal::comp( $this->salePrice, $this->basePrice ) < 0 ) {
			return $this->salePrice;
		}
		return $this->basePrice;
	}

	/**
	 * Default unit for a given input field name if not explicitly configured.
	 */
	public function getDefaultInputUnit( string $field ): string {
		if ( isset( $this->inputUnits[ $field ] ) ) {
			return $this->inputUnits[ $field ];
		}

		$resolved = match ( $field ) {
			'length', 'width' => UnitRegistry::defaultLinearUnitFor( $this->pricingUnit ),
			'area'                      => 'area' === UnitRegistry::getCategory( $this->pricingUnit )
				? $this->pricingUnit
				: UnitRegistry::linearToAreaUnit( UnitRegistry::defaultLinearUnitFor( $this->pricingUnit ) ),
			'weight'                    => $this->pricingUnit,
			default                     => $this->pricingUnit,
		};

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_default_input_unit', $resolved, $field, $this );
			if ( is_string( $filtered ) && '' !== $filtered ) {
				return $filtered;
			}
		}

		return $resolved;
	}

	/**
	 * Hydrate config from an associative array (e.g., WooCommerce product meta or test fixture).
	 *
	 * @param array<string, mixed> $data
	 */
	public static function fromArray( array $data ): self {
		$pricingUnit = (string) ( $data['pricing_unit'] ?? 'sq_m' );
		$inputUnits  = [];
		if ( isset( $data['input_units'] ) && is_array( $data['input_units'] ) ) {
			foreach ( $data['input_units'] as $k => $v ) {
				$inputUnits[ (string) $k ] = (string) $v;
			}
		}

		$constraints = [];
		if ( isset( $data['constraints'] ) && is_array( $data['constraints'] ) ) {
			foreach ( $data['constraints'] as $field => $c ) {
				if ( $c instanceof FieldConstraint ) {
					$constraints[ (string) $field ] = $c;
				} elseif ( is_array( $c ) ) {
					$fallback                       = $inputUnits[ (string) $field ] ?? UnitRegistry::defaultLinearUnitFor( $pricingUnit );
					$constraints[ (string) $field ] = FieldConstraint::fromArray( $c, $fallback );
				}
			}
		}

		return new self(
			mode: (string) ( $data['mode'] ?? self::MODE_USER_DEFINED ),
			type: (string) ( $data['type'] ?? self::TYPE_AREA_LW ),
			pricingUnit: $pricingUnit,
			basePrice: (string) ( $data['base_price'] ?? '0' ),
			inputUnits: $inputUnits,
			salePrice: isset( $data['sale_price'] ) && '' !== (string) $data['sale_price'] ? (string) $data['sale_price'] : null,
			packageCoverage: isset( $data['package_coverage'] ) && '' !== (string) $data['package_coverage'] ? (string) $data['package_coverage'] : null,
			minPrice: isset( $data['min_price'] ) && '' !== (string) $data['min_price'] ? (string) $data['min_price'] : null,
			constraints: $constraints,
			totalMin: isset( $data['total_min'] ) && '' !== (string) $data['total_min'] ? (string) $data['total_min'] : null,
			totalMax: isset( $data['total_max'] ) && '' !== (string) $data['total_max'] ? (string) $data['total_max'] : null,
			currencyDecimals: isset( $data['currency_decimals'] ) ? (int) $data['currency_decimals'] : 2,
			roundingMode: (string) ( $data['rounding_mode'] ?? 'half_up' ),
			decimalSeparator: (string) ( $data['decimal_separator'] ?? '.' ),
			thousandSeparator: (string) ( $data['thousand_separator'] ?? ',' ),
			packagePriceBasis: (string) ( $data['package_price_basis'] ?? self::PACKAGE_PRICE_PER_PACKAGE )
		);
	}
}
