<?php
/**
 * Product-level MeasureFlow settings repository and CalculatorConfig builder.
 *
 * Uses WooCommerce CRUD product meta APIs exclusively (HPOS-safe).
 *
 * @package MeasureFlow\Core\WooCommerce
 */

declare(strict_types=1);

namespace MeasureFlow\Core\WooCommerce;

use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\Engine\FieldConstraint;
use MeasureFlow\Core\Engine\TypeRegistry;
use MeasureFlow\Core\Engine\ValidationException;
use MeasureFlow\Core\Math\Decimal;
use MeasureFlow\Core\Parsing\LocaleNumberParser;
use MeasureFlow\Core\Units\UnitRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ProductSettings {

	public const META_KEY = '_measureflow_settings';

	public const DEFAULT_SKIN_OPTION = 'measureflow_default_skin';

	public const SKINS = [
		'minimal-card',
		'architect-grid',
		'soft-pill',
	];

	private const UNIT_LABELS = [
		'mm'    => 'mm',
		'cm'    => 'cm',
		'm'     => 'm',
		'km'    => 'km',
		'in'    => 'in',
		'ft'    => 'ft',
		'yd'    => 'yd',
		'mi'    => 'mi',
		'sq_mm' => 'mm²',
		'sq_cm' => 'cm²',
		'sq_m'  => 'm²',
		'sq_km' => 'km²',
		'ha'    => 'ha',
		'sq_in' => 'sq in',
		'sq_ft' => 'sq ft',
		'sq_yd' => 'sq yd',
		'acre'  => 'acre',
		'mg'    => 'mg',
		'g'     => 'g',
		'kg'    => 'kg',
		't'     => 't',
		'oz'    => 'oz',
		'lb'    => 'lb',
		'ton'   => 'ton',
	];

	/** @var array<string, string> */
	private static array $extraUnitLabels = [];

	/**
	 * Register display labels for extension units.
	 *
	 * @param array<string, string> $labels Map of canonical unit => display label.
	 */
	public static function registerUnitLabels( array $labels ): void {
		self::$extraUnitLabels = array_merge( self::$extraUnitLabels, $labels );
	}

	/**
	 * Default settings schema.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$inputUnits = [
			'length' => 'm',
			'width'  => 'm',
			'area'   => 'sq_m',
			'weight' => 'kg',
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_default_input_units', $inputUnits );
			if ( is_array( $filtered ) && [] !== $filtered ) {
				$inputUnits = $filtered;
			}
		}

		$defaultSkin = 'minimal-card';
		if ( function_exists( 'get_option' ) ) {
			$savedSkin = get_option( self::DEFAULT_SKIN_OPTION, 'minimal-card' );
			if ( is_string( $savedSkin ) && in_array( $savedSkin, self::SKINS, true ) ) {
				$defaultSkin = $savedSkin;
			}
		}

		return [
			'enabled'             => false,
			'mode'                => CalculatorConfig::MODE_USER_DEFINED,
			'type'                => CalculatorConfig::TYPE_AREA_LW,
			'pricing_unit'        => 'sq_m',
			'input_units'         => $inputUnits,
			'package_coverage'    => '',
			'package_price_basis' => CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE,
			'min_price'           => '',
			'constraints'         => [],
			'total_min'           => '',
			'total_max'           => '',
			'unit_label'          => '',
			'show_price_suffix'   => true,
			'skin'                => $defaultSkin,
			'labels'              => [],
		];
	}

	/**
	 * Active calculator types registered with TypeRegistry.
	 *
	 * @return list<string>
	 */
	public static function getAllowedTypes(): array {
		return array_values( array_map( 'strval', array_keys( TypeRegistry::getTypes() ) ) );
	}

	/**
	 * Safely convert a scalar value to string, returning $default for arrays/objects/null.
	 */
	public static function asScalarString( mixed $value, string $default = '' ): string {
		return is_scalar( $value ) ? (string) $value : $default;
	}

	/**
	 * Recursively sanitize raw incoming arrays (keys via sanitize_key, values via sanitize_text_field).
	 *
	 * @param mixed $value Raw input value.
	 * @return mixed Sanitized value.
	 */
	public static function sanitizeRawInput( mixed $value ): mixed {
		if ( is_array( $value ) ) {
			$out = [];
			foreach ( $value as $k => $v ) {
				if ( is_int( $k ) ) {
					$cleanKey = $k;
				} else {
					$rawKey   = (string) $k;
					$cleanKey = function_exists( 'sanitize_key' )
						? sanitize_key( $rawKey )
						: strtolower( (string) preg_replace( '/[^a-zA-Z0-9_\-]/', '', $rawKey ) );
				}
				if ( '' === $cleanKey && ! is_int( $k ) ) {
					continue;
				}
				$out[ $cleanKey ] = self::sanitizeRawInput( $v );
			}
			return $out;
		}

		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_scalar( $value ) ) {
			return self::cleanText( (string) $value );
		}

		return '';
	}

	/**
	 * Read merged settings for a product (variations inherit parent settings unless overridden).
	 *
	 * @return array<string, mixed>
	 */
	public static function getRaw( \WC_Product $product ): array {
		$meta = $product->get_meta( self::META_KEY, true );

		if ( ( ! is_array( $meta ) || [] === $meta ) && $product->is_type( 'variation' ) ) {
			$parentId = $product->get_parent_id();
			if ( $parentId > 0 && function_exists( 'wc_get_product' ) ) {
				$parent = wc_get_product( $parentId );
				if ( $parent instanceof \WC_Product ) {
					$meta = $parent->get_meta( self::META_KEY, true );
				}
			}
		}

		$defaults = self::defaults();
		if ( ! is_array( $meta ) ) {
			return $defaults;
		}

		$merged                = array_merge( $defaults, $meta );
		$merged['input_units'] = array_merge(
			$defaults['input_units'],
			is_array( $meta['input_units'] ?? null ) ? $meta['input_units'] : []
		);
		$merged['constraints'] = is_array( $meta['constraints'] ?? null ) ? $meta['constraints'] : [];
		$merged['labels']      = is_array( $meta['labels'] ?? null ) ? $meta['labels'] : [];

		return $merged;
	}

	/**
	 * Check whether MeasureFlow is enabled for a product.
	 */
	public static function isEnabled( \WC_Product $product ): bool {
		$settings = self::getRaw( $product );
		return ! empty( $settings['enabled'] );
	}

	/**
	 * Sanitize incoming admin or programmatic settings.
	 *
	 * @param array<string, mixed> $raw Raw input array.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ): array {
		$sanitizedRaw = self::sanitizeRawInput( $raw );
		if ( ! is_array( $sanitizedRaw ) ) {
			$sanitizedRaw = [];
		}

		$defaults     = self::defaults();
		$allowedTypes = self::getAllowedTypes();

		$enabledRaw = $sanitizedRaw['enabled'] ?? false;
		$enabled    = is_bool( $enabledRaw )
			? $enabledRaw
			: ( is_scalar( $enabledRaw ) && ! empty( $enabledRaw ) && 'no' !== (string) $enabledRaw && '0' !== (string) $enabledRaw );

		$modeRaw = self::asScalarString( $sanitizedRaw['mode'] ?? '' );
		$mode    = in_array( $modeRaw, [ CalculatorConfig::MODE_USER_DEFINED, CalculatorConfig::MODE_QUANTITY_BASED ], true )
			? $modeRaw
			: $defaults['mode'];

		$typeRaw = self::asScalarString( $sanitizedRaw['type'] ?? '' );
		$type    = in_array( $typeRaw, $allowedTypes, true )
			? $typeRaw
			: $defaults['type'];

		$pricingUnit = $defaults['pricing_unit'];
		if ( isset( $sanitizedRaw['pricing_unit'] ) && is_string( $sanitizedRaw['pricing_unit'] ) && UnitRegistry::isValid( $sanitizedRaw['pricing_unit'] ) ) {
			$pricingUnit = UnitRegistry::canonicalize( $sanitizedRaw['pricing_unit'] );
		}

		// Ensure pricingUnit category matches calculator type; otherwise pick a valid category default.
		$expectedCategory = self::expectedCategoryForType( $type );
		if ( UnitRegistry::getCategory( $pricingUnit ) !== $expectedCategory ) {
			try {
				$catUnits    = UnitRegistry::getUnitsByCategory( $expectedCategory );
				$pricingUnit = match ( $expectedCategory ) {
					'length' => 'm',
					'area'   => 'sq_m',
					'weight' => 'kg',
					default  => $catUnits[0] ?? 'sq_m',
				};
			} catch ( ValidationException ) {
				$pricingUnit = 'sq_m';
			}
		}

		$inputUnits = $defaults['input_units'];
		if ( isset( $sanitizedRaw['input_units'] ) && is_array( $sanitizedRaw['input_units'] ) ) {
			foreach ( $sanitizedRaw['input_units'] as $field => $val ) {
				if ( is_string( $val ) && '' !== $val && UnitRegistry::isValid( $val ) ) {
					$inputUnits[ (string) $field ] = UnitRegistry::canonicalize( $val );
				}
			}
		}

		$constraints = [];
		if ( isset( $sanitizedRaw['constraints'] ) && is_array( $sanitizedRaw['constraints'] ) ) {
			foreach ( $sanitizedRaw['constraints'] as $field => $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$fieldKey = self::cleanText( (string) $field );
				$min      = self::cleanNonNegativeDecimal( $c['min'] ?? '' );
				$max      = self::cleanNonNegativeDecimal( $c['max'] ?? '' );
				$step     = self::cleanPositiveDecimal( $c['step'] ?? '' );

				if ( '' !== $min && '' !== $max && Decimal::comp( $min, $max ) > 0 ) {
					$max = '';
				}

				if ( '' === $min && '' === $max && '' === $step ) {
					continue;
				}

				$unit = isset( $c['unit'] ) && is_string( $c['unit'] ) && UnitRegistry::isValid( $c['unit'] )
					? UnitRegistry::canonicalize( $c['unit'] )
					: ( $inputUnits[ $fieldKey ] ?? $pricingUnit );

				$constraints[ $fieldKey ] = [
					'unit' => $unit,
					'min'  => $min,
					'max'  => $max,
					'step' => $step,
				];
			}
		}

		$skinRaw = self::asScalarString( $sanitizedRaw['skin'] ?? '' );
		$skin    = in_array( $skinRaw, self::SKINS, true )
			? $skinRaw
			: $defaults['skin'];

		if ( array_key_exists( 'show_price_suffix', $sanitizedRaw ) ) {
			$suffixRaw  = $sanitizedRaw['show_price_suffix'];
			$showSuffix = is_bool( $suffixRaw )
				? $suffixRaw
				: ( is_scalar( $suffixRaw ) && ! empty( $suffixRaw ) && 'no' !== (string) $suffixRaw && '0' !== (string) $suffixRaw );
		} else {
			$showSuffix = true;
		}

		$labels = [];
		if ( isset( $sanitizedRaw['labels'] ) && is_array( $sanitizedRaw['labels'] ) ) {
			foreach ( $sanitizedRaw['labels'] as $k => $v ) {
				if ( ! is_scalar( $v ) ) {
					continue;
				}
				$cleanVal = self::cleanText( (string) $v );
				if ( '' !== $cleanVal ) {
					$labels[ self::cleanText( (string) $k ) ] = $cleanVal;
				}
			}
		}

		$packagePriceBasisRaw = self::asScalarString( $sanitizedRaw['package_price_basis'] ?? '' );
		$packagePriceBasis    = CalculatorConfig::PACKAGE_PRICE_PER_UNIT === $packagePriceBasisRaw
			? CalculatorConfig::PACKAGE_PRICE_PER_UNIT
			: CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE;

		$totalMin = self::cleanNonNegativeDecimal( $sanitizedRaw['total_min'] ?? '' );
		$totalMax = self::cleanNonNegativeDecimal( $sanitizedRaw['total_max'] ?? '' );
		if ( '' !== $totalMin && '' !== $totalMax && Decimal::comp( $totalMin, $totalMax ) > 0 ) {
			$totalMax = '';
		}

		$clean = [
			'enabled'             => $enabled,
			'mode'                => $mode,
			'type'                => $type,
			'pricing_unit'        => $pricingUnit,
			'input_units'         => $inputUnits,
			'package_coverage'    => self::cleanPositiveDecimal( $sanitizedRaw['package_coverage'] ?? '' ),
			'package_price_basis' => $packagePriceBasis,
			'min_price'           => self::cleanNonNegativeDecimal( $sanitizedRaw['min_price'] ?? '' ),
			'constraints'         => $constraints,
			'total_min'           => $totalMin,
			'total_max'           => $totalMax,
			'unit_label'          => self::cleanText( self::asScalarString( $sanitizedRaw['unit_label'] ?? '' ) ),
			'show_price_suffix'   => $showSuffix,
			'skin'                => $skin,
			'labels'              => $labels,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_sanitize_product_settings', $clean, $sanitizedRaw );
			if ( is_array( $filtered ) ) {
				$clean = $filtered;
			}
		}

		return $clean;
	}

	/**
	 * Sanitize and write settings onto a WC_Product CRUD object.
	 *
	 * @param array<string, mixed> $raw Raw input settings.
	 * @return array<string, mixed> Sanitized settings saved to product meta.
	 */
	public static function save( \WC_Product $product, array $raw ): array {
		$clean = self::sanitize( $raw );
		$product->update_meta_data( self::META_KEY, $clean );
		return $clean;
	}

	/**
	 * Build an authoritative server-side CalculatorConfig from a WC_Product.
	 *
	 * Reads regular_price and sale_price in 'edit' context so dynamic cart price
	 * mutations NEVER feed back into base pricing on repeated calculate_totals() passes.
	 * Always returns null gracefully instead of throwing uncaught exceptions on corrupt meta.
	 */
	public static function buildConfig( \WC_Product $product ): ?CalculatorConfig {
		$settings = self::getRaw( $product );
		if ( empty( $settings['enabled'] ) ) {
			return null;
		}

		$type = self::asScalarString( $settings['type'] ?? '' );
		if ( ! TypeRegistry::hasType( $type ) ) {
			return null;
		}

		$regularRaw = (string) $product->get_regular_price( 'edit' );
		$saleRaw    = (string) $product->get_sale_price( 'edit' );
		$fallback   = (string) $product->get_price( 'edit' );

		$basePrice = self::cleanNonNegativeDecimal( '' !== $regularRaw ? $regularRaw : ( '' !== $fallback ? $fallback : '0' ) );
		if ( '' === $basePrice ) {
			$basePrice = '0';
		}

		$saleClean = self::cleanNonNegativeDecimal( $saleRaw );
		$salePrice = '' !== $saleClean ? $saleClean : null;

		$decimals = function_exists( 'wc_get_price_decimals' ) ? max( 0, min( 6, (int) wc_get_price_decimals() ) ) : 2;
		$decSep   = function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.';
		$thouSep  = function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',';

		try {
			$pricingUnit      = self::asScalarString( $settings['pricing_unit'] ?? 'sq_m', 'sq_m' );
			$expectedCategory = TypeRegistry::getOutputCategory( $type );
			if ( ! UnitRegistry::isValid( $pricingUnit ) || UnitRegistry::getCategory( $pricingUnit ) !== $expectedCategory ) {
				return null;
			}

			$validInputUnits = [];
			foreach ( (array) ( $settings['input_units'] ?? [] ) as $fieldKey => $u ) {
				if ( is_string( $u ) && '' !== $u && UnitRegistry::isValid( $u ) ) {
					$validInputUnits[ (string) $fieldKey ] = UnitRegistry::canonicalize( $u );
				}
			}

			$constraints = [];
			foreach ( (array) ( $settings['constraints'] ?? [] ) as $field => $c ) {
				if ( ! is_array( $c ) ) {
					continue;
				}
				$fallbackUnit = $validInputUnits[ $field ] ?? UnitRegistry::defaultLinearUnitFor( $pricingUnit );
				try {
					$constraints[ (string) $field ] = FieldConstraint::fromArray( $c, $fallbackUnit );
				} catch ( ValidationException | \InvalidArgumentException ) {
					continue;
				}
			}

			$mode            = self::asScalarString( $settings['mode'] ?? CalculatorConfig::MODE_USER_DEFINED, CalculatorConfig::MODE_USER_DEFINED );
			$pkgClean        = self::cleanPositiveDecimal( $settings['package_coverage'] ?? '' );
			$packageCoverage = '' !== $pkgClean ? $pkgClean : null;

			if ( CalculatorConfig::MODE_QUANTITY_BASED === $mode && null === $packageCoverage ) {
				$packageCoverage = '1';
			}

			$minPriceClean = self::cleanNonNegativeDecimal( $settings['min_price'] ?? '' );
			$minPrice      = '' !== $minPriceClean ? $minPriceClean : null;

			$totalMinClean = self::cleanNonNegativeDecimal( $settings['total_min'] ?? '' );
			$totalMaxClean = self::cleanNonNegativeDecimal( $settings['total_max'] ?? '' );
			$totalMin      = '' !== $totalMinClean ? $totalMinClean : null;
			$totalMax      = '' !== $totalMaxClean ? $totalMaxClean : null;

			if ( null !== $totalMin && null !== $totalMax && Decimal::comp( $totalMin, $totalMax ) > 0 ) {
				$totalMax = null;
			}

			$config = new CalculatorConfig(
				mode: $mode,
				type: $type,
				pricingUnit: $pricingUnit,
				basePrice: $basePrice,
				inputUnits: $validInputUnits,
				salePrice: $salePrice,
				packageCoverage: $packageCoverage,
				minPrice: $minPrice,
				constraints: $constraints,
				totalMin: $totalMin,
				totalMax: $totalMax,
				currencyDecimals: $decimals,
				roundingMode: 'half_up',
				decimalSeparator: $decSep,
				thousandSeparator: $thouSep,
				packagePriceBasis: self::asScalarString( $settings['package_price_basis'] ?? CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE, CalculatorConfig::PACKAGE_PRICE_PER_PACKAGE )
			);
		} catch ( ValidationException | \InvalidArgumentException ) {
			return null;
		}

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_calculator_config', $config, $product, $settings );
			if ( $filtered instanceof CalculatorConfig ) {
				$config = $filtered;
			}
		}

		return $config;
	}

	/**
	 * Build safe JSON configuration for frontend live preview JS.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getFrontendConfig( \WC_Product $product ): ?array {
		$config = self::buildConfig( $product );
		if ( null === $config ) {
			return null;
		}

		$settings = self::getRaw( $product );
		$fields   = self::getFieldsForType( $config->type );

		try {
			$fieldDefs = [];
			foreach ( $fields as $fieldKey => $defaultLabel ) {
				$unit        = $config->getDefaultInputUnit( $fieldKey );
				$constraint  = $config->constraints[ $fieldKey ] ?? null;
				$fieldDefs[] = [
					'key'        => $fieldKey,
					'label'      => self::asScalarString( $settings['labels'][ $fieldKey ] ?? $defaultLabel, $defaultLabel ),
					'unit'       => $unit,
					'unit_label' => self::getUnitDisplayLabel( $unit ),
					'factor'     => UnitRegistry::getFactorToBase( $unit ),
					'min'        => $constraint?->min,
					'max'        => $constraint?->max,
					'step'       => $constraint?->step,
					'bound_unit' => $constraint?->unit ?? $unit,
				];
			}

			$pricingFactor = UnitRegistry::getFactorToBase( $config->pricingUnit );
		} catch ( ValidationException ) {
			return null;
		}

		$currencySymbol = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
			: '$';
		$currencyPos    = function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_currency_pos', 'left' ) : 'left';

		$data = [
			'product_id'          => $product->get_id(),
			'mode'                => $config->mode,
			'type'                => $config->type,
			'pricing_unit'        => $config->pricingUnit,
			'pricing_unit_label'  => self::getUnitDisplayLabel( $config->pricingUnit, self::asScalarString( $settings['unit_label'] ?? '' ) ),
			'pricing_factor'      => $pricingFactor,
			'unit_price'          => $config->effectiveBasePrice(),
			'package_coverage'    => $config->packageCoverage,
			'package_price_basis' => $config->packagePriceBasis,
			'min_price'           => $config->minPrice,
			'total_min'           => $config->totalMin,
			'total_max'           => $config->totalMax,
			'currency_decimals'   => $config->currencyDecimals,
			'currency_symbol'     => $currencySymbol,
			'currency_pos'        => $currencyPos,
			'decimal_separator'   => $config->decimalSeparator,
			'thousand_separator'  => $config->thousandSeparator,
			'skin'                => self::asScalarString( $settings['skin'] ?? 'minimal-card', 'minimal-card' ),
			'fields'              => $fieldDefs,
		];

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_frontend_config', $data, $product, $config, $settings );
			if ( is_array( $filtered ) ) {
				$data = $filtered;
			}
		}

		return $data;
	}

	/**
	 * Human-readable display label for a canonical unit.
	 */
	public static function getUnitDisplayLabel( string $unit, string $customLabel = '' ): string {
		if ( '' !== trim( $customLabel ) ) {
			return trim( $customLabel );
		}

		$labels = array_merge( self::UNIT_LABELS, self::$extraUnitLabels );
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_unit_labels', $labels );
			if ( is_array( $filtered ) ) {
				$labels = $filtered;
			}
		}

		try {
			$canonical = UnitRegistry::canonicalize( $unit );
			return isset( $labels[ $canonical ] ) && is_string( $labels[ $canonical ] ) ? $labels[ $canonical ] : $canonical;
		} catch ( ValidationException ) {
			return $unit;
		}
	}

	/**
	 * Dimensional fields required for a calculator type with default English labels.
	 *
	 * @return array<string, string>
	 */
	public static function getFieldsForType( string $type ): array {
		return TypeRegistry::getFieldLabels( $type );
	}

	private static function expectedCategoryForType( string $type ): string {
		return TypeRegistry::getOutputCategory( $type ) ?? 'area';
	}

	private static function cleanNonNegativeDecimal( mixed $raw ): string {
		if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) ) {
			return '';
		}
		try {
			$val = LocaleNumberParser::fromWooCommerce( $raw, false );
			if ( Decimal::comp( $val, '0' ) < 0 ) {
				return '';
			}
			return Decimal::trim( $val );
		} catch ( ValidationException | \InvalidArgumentException ) {
			return '';
		}
	}

	private static function cleanPositiveDecimal( mixed $raw ): string {
		$val = self::cleanNonNegativeDecimal( $raw );
		if ( '' === $val || Decimal::comp( $val, '0' ) <= 0 ) {
			return '';
		}
		return $val;
	}

	private static function cleanText( string $value ): string {
		if ( function_exists( 'sanitize_text_field' ) ) {
			return sanitize_text_field( $value );
		}
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			return trim( wp_strip_all_tags( $value ) );
		}
		return trim( (string) preg_replace( '/<[^>]*>/', '', $value ) );
	}
}
