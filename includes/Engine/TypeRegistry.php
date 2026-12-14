<?php
/**
 * Extensible registry of calculator types and geometric compute formulas.
 *
 * Ships only the 4 fully enabled core types (length, area, area_lw, weight).
 * Extensions can register additional types via registerType() or the
 * `measureflow_calculator_types` filter.
 *
 * @package MeasureFlow\Core\Engine
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Engine;

use MeasureFlow\Core\Math\Decimal;
use MeasureFlow\Core\Units\UnitConverter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class TypeRegistry {

	private const INTERNAL_SCALE = 18;
	private const OUTPUT_SCALE   = 12;

	/**
	 * Dynamically registered extension calculator types.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $extraTypes = [];

	/**
	 * Register a custom calculator type definition.
	 *
	 * @param string               $id         Unique type identifier.
	 * @param array<string, mixed> $definition Type definition array (label, output_category, fields, field_labels, compute).
	 */
	public static function registerType( string $id, array $definition ): void {
		self::$extraTypes[ $id ] = $definition;
	}

	/**
	 * Clear dynamically registered extension types (primarily for unit tests).
	 */
	public static function resetExtensions(): void {
		self::$extraTypes = [];
	}

	/**
	 * Return all active calculator type definitions.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function getTypes(): array {
		$types = array_merge( self::getCoreTypes(), self::$extraTypes );

		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'measureflow_calculator_types', $types );
			if ( is_array( $filtered ) && [] !== $filtered ) {
				$types = $filtered;
			}
		}

		return $types;
	}

	/**
	 * Return a single calculator type definition, or null if unknown.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function getType( string $type ): ?array {
		$types = self::getTypes();
		return isset( $types[ $type ] ) && is_array( $types[ $type ] ) ? $types[ $type ] : null;
	}

	/**
	 * Check whether a calculator type is registered and active.
	 */
	public static function hasType( string $type ): bool {
		return null !== self::getType( $type );
	}

	/**
	 * Return the physical output unit category for a calculator type, or null if unknown.
	 */
	public static function getOutputCategory( string $type ): ?string {
		$def = self::getType( $type );
		if ( null === $def || empty( $def['output_category'] ) || ! is_string( $def['output_category'] ) ) {
			return null;
		}
		return $def['output_category'];
	}

	/**
	 * Return human-readable field labels keyed by field name for a calculator type.
	 *
	 * @return array<string, string>
	 */
	public static function getFieldLabels( string $type ): array {
		$def = self::getType( $type );
		if ( null !== $def && isset( $def['field_labels'] ) && is_array( $def['field_labels'] ) ) {
			return $def['field_labels'];
		}

		$canTranslate = self::canTranslate();
		return [
			'length' => $canTranslate ? __( 'Length', 'measureflow-for-woocommerce' ) : 'Length',
			'width'  => $canTranslate ? __( 'Width', 'measureflow-for-woocommerce' ) : 'Width',
		];
	}

	/**
	 * Return human-readable labels for all active calculator types.
	 *
	 * @return array<string, string>
	 */
	public static function getTypeLabels(): array {
		$labels = [];
		foreach ( self::getTypes() as $key => $def ) {
			if ( is_array( $def ) ) {
				$labels[ (string) $key ] = isset( $def['label'] ) && is_string( $def['label'] )
					? $def['label']
					: (string) $key;
			}
		}
		return $labels;
	}

	/**
	 * Core built-in calculator types (all 4 fully enabled in core).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function getCoreTypes(): array {
		$canTranslate = self::canTranslate();

		return [
			CalculatorConfig::TYPE_LENGTH  => [
				'label'           => $canTranslate ? __( 'Length', 'measureflow-for-woocommerce' ) : 'Length',
				'output_category' => 'length',
				'fields'          => [ 'length' => 'length' ],
				'field_labels'    => [
					'length' => $canTranslate ? __( 'Length', 'measureflow-for-woocommerce' ) : 'Length',
				],
				'compute'         => static fn( CalculatorConfig $config, array $inputs ): string => UnitConverter::convert(
					$inputs['length']['value'],
					$inputs['length']['unit'],
					$config->pricingUnit,
					self::OUTPUT_SCALE
				),
			],
			CalculatorConfig::TYPE_AREA    => [
				'label'           => $canTranslate ? __( 'Area (Single Input)', 'measureflow-for-woocommerce' ) : 'Area (Single Input)',
				'output_category' => 'area',
				'fields'          => [ 'area' => 'area' ],
				'field_labels'    => [
					'area' => $canTranslate ? __( 'Area', 'measureflow-for-woocommerce' ) : 'Area',
				],
				'compute'         => static fn( CalculatorConfig $config, array $inputs ): string => UnitConverter::convert(
					$inputs['area']['value'],
					$inputs['area']['unit'],
					$config->pricingUnit,
					self::OUTPUT_SCALE
				),
			],
			CalculatorConfig::TYPE_AREA_LW => [
				'label'           => $canTranslate ? __( 'Area (Length × Width)', 'measureflow-for-woocommerce' ) : 'Area (Length × Width)',
				'output_category' => 'area',
				'fields'          => [
					'length' => 'length',
					'width'  => 'length',
				],
				'field_labels'    => [
					'length' => $canTranslate ? __( 'Length', 'measureflow-for-woocommerce' ) : 'Length',
					'width'  => $canTranslate ? __( 'Width', 'measureflow-for-woocommerce' ) : 'Width',
				],
				'compute'         => static function ( CalculatorConfig $config, array $inputs ): string {
					$lM  = UnitConverter::convert( $inputs['length']['value'], $inputs['length']['unit'], 'm', self::INTERNAL_SCALE );
					$wM  = UnitConverter::convert( $inputs['width']['value'], $inputs['width']['unit'], 'm', self::INTERNAL_SCALE );
					$sqM = Decimal::mul( $lM, $wM, self::INTERNAL_SCALE );
					return UnitConverter::convert( $sqM, 'sq_m', $config->pricingUnit, self::OUTPUT_SCALE );
				},
			],
			CalculatorConfig::TYPE_WEIGHT  => [
				'label'           => $canTranslate ? __( 'Weight', 'measureflow-for-woocommerce' ) : 'Weight',
				'output_category' => 'weight',
				'fields'          => [ 'weight' => 'weight' ],
				'field_labels'    => [
					'weight' => $canTranslate ? __( 'Weight', 'measureflow-for-woocommerce' ) : 'Weight',
				],
				'compute'         => static fn( CalculatorConfig $config, array $inputs ): string => UnitConverter::convert(
					$inputs['weight']['value'],
					$inputs['weight']['unit'],
					$config->pricingUnit,
					self::OUTPUT_SCALE
				),
			],
		];
	}

	private static function canTranslate(): bool {
		return function_exists( '__' ) && ( ! function_exists( 'did_action' ) || did_action( 'init' ) || doing_action( 'init' ) );
	}
}
