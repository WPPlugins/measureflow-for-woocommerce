<?php
/**
 * Exact SI / NIST international unit definitions and alias normalization.
 *
 * Ships core length, area, and weight units. Extensions may register
 * additional physical categories via UnitRegistry::registerCategory().
 *
 * @package MeasureFlow\Core\Units
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Units;

use MeasureFlow\Core\Engine\ValidationException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UnitRegistry {

	/**
	 * Exact conversion factors from each unit to its category base unit.
	 * Base units: length -> m, area -> sq_m, weight -> kg.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const UNITS = [
		'length' => [
			'mm' => '0.001',
			'cm' => '0.01',
			'm'  => '1',
			'km' => '1000',
			'in' => '0.0254',
			'ft' => '0.3048',
			'yd' => '0.9144',
			'mi' => '1609.344',
		],
		'area'   => [
			'sq_mm' => '0.000001',
			'sq_cm' => '0.0001',
			'sq_m'  => '1',
			'sq_km' => '1000000',
			'ha'    => '10000',
			'sq_in' => '0.00064516',
			'sq_ft' => '0.09290304',
			'sq_yd' => '0.83612736',
			'acre'  => '4046.8564224',
		],
		'weight' => [
			'mg'  => '0.000001',
			'g'   => '0.001',
			'kg'  => '1',
			't'   => '1000',
			'oz'  => '0.028349523125',
			'lb'  => '0.45359237',
			'ton' => '907.18474',
		],
	];

	/**
	 * Normalized alias lookup table (lowercased, dots removed, whitespace collapsed).
	 *
	 * @var array<string, string>
	 */
	private const ALIASES = [
		// Length
		'millimeter'  => 'mm',
		'millimeters' => 'mm',
		'millimetre'  => 'mm',
		'millimetres' => 'mm',
		'centimeter'  => 'cm',
		'centimeters' => 'cm',
		'centimetre'  => 'cm',
		'centimetres' => 'cm',
		'meter'       => 'm',
		'meters'      => 'm',
		'metre'       => 'm',
		'metres'      => 'm',
		'kilometer'   => 'km',
		'kilometers'  => 'km',
		'kilometre'   => 'km',
		'kilometres'  => 'km',
		'inch'        => 'in',
		'inches'      => 'in',
		'foot'        => 'ft',
		'feet'        => 'ft',
		'yard'        => 'yd',
		'yards'       => 'yd',
		'mile'        => 'mi',
		'miles'       => 'mi',

		// Area
		'sq mm'       => 'sq_mm',
		'mm2'         => 'sq_mm',
		'mm²'         => 'sq_mm',
		'sq cm'       => 'sq_cm',
		'cm2'         => 'sq_cm',
		'cm²'         => 'sq_cm',
		'sq m'        => 'sq_m',
		'm2'          => 'sq_m',
		'm²'          => 'sq_m',
		'sq km'       => 'sq_km',
		'km2'         => 'sq_km',
		'km²'         => 'sq_km',
		'hectare'     => 'ha',
		'hectares'    => 'ha',
		'sq in'       => 'sq_in',
		'in2'         => 'sq_in',
		'in²'         => 'sq_in',
		'sq ft'       => 'sq_ft',
		'ft2'         => 'sq_ft',
		'ft²'         => 'sq_ft',
		'sq yd'       => 'sq_yd',
		'yd2'         => 'sq_yd',
		'yd²'         => 'sq_yd',
		'acres'       => 'acre',

		// Weight
		'milligram'   => 'mg',
		'milligrams'  => 'mg',
		'gram'        => 'g',
		'grams'       => 'g',
		'kilogram'    => 'kg',
		'kilograms'   => 'kg',
		'tonne'       => 't',
		'tonnes'      => 't',
		'ounce'       => 'oz',
		'ounces'      => 'oz',
		'lbs'         => 'lb',
		'pound'       => 'lb',
		'pounds'      => 'lb',
		'tons'        => 'ton',
	];

	private const LINEAR_TO_AREA = [
		'mm' => 'sq_mm',
		'cm' => 'sq_cm',
		'm'  => 'sq_m',
		'km' => 'sq_km',
		'in' => 'sq_in',
		'ft' => 'sq_ft',
		'yd' => 'sq_yd',
	];

	private const AREA_TO_LINEAR = [
		'sq_mm' => 'mm',
		'sq_cm' => 'cm',
		'sq_m'  => 'm',
		'sq_km' => 'km',
		'ha'    => 'm',
		'sq_in' => 'in',
		'sq_ft' => 'ft',
		'sq_yd' => 'yd',
		'acre'  => 'ft',
	];

	/** @var array<string, array<string, string>> */
	private static array $extraUnits = [];

	/** @var array<string, string> */
	private static array $extraAliases = [];

	/** @var array<string, string> */
	private static array $extraToLinear = [];

	/**
	 * Register an extension unit category with its base-unit factors, aliases, and linear defaults.
	 *
	 * @param string                $category Category name.
	 * @param array<string, string> $units    Map of canonical unit => factor to category base unit.
	 * @param array<string, string> $aliases  Map of normalized alias => canonical unit.
	 * @param array<string, string> $toLinear Map of canonical unit => default linear input unit.
	 */
	public static function registerCategory(
		string $category,
		array $units,
		array $aliases = [],
		array $toLinear = []
	): void {
		if ( ! isset( self::$extraUnits[ $category ] ) ) {
			self::$extraUnits[ $category ] = [];
		}
		self::$extraUnits[ $category ] = array_merge( self::$extraUnits[ $category ], $units );
		self::$extraAliases            = array_merge( self::$extraAliases, $aliases );
		self::$extraToLinear           = array_merge( self::$extraToLinear, $toLinear );
	}

	/**
	 * Clear dynamically registered unit categories (primarily for unit tests).
	 */
	public static function resetExtensions(): void {
		self::$extraUnits    = [];
		self::$extraAliases  = [];
		self::$extraToLinear = [];
	}

	/**
	 * Canonicalize a unit string (handles common aliases and superscripts).
	 *
	 * @throws ValidationException When unit is unknown.
	 */
	public static function canonicalize( string $unit ): string {
		$trimmed = trim( $unit );
		$key     = function_exists( 'mb_strtolower' ) ? mb_strtolower( $trimmed, 'UTF-8' ) : strtolower( $trimmed );
		$key     = str_replace( '.', '', $key );
		$key     = (string) preg_replace( '/\s+/', ' ', $key );

		if ( isset( self::ALIASES[ $key ] ) ) {
			return self::ALIASES[ $key ];
		}
		if ( isset( self::$extraAliases[ $key ] ) ) {
			return self::$extraAliases[ $key ];
		}

		$underscored = str_replace( ' ', '_', $key );
		foreach ( self::getAllUnits() as $units ) {
			if ( isset( $units[ $underscored ] ) ) {
				return $underscored;
			}
		}

		throw new ValidationException( 'invalid_unit', esc_html( sprintf( 'Unknown measurement unit: "%s".', $unit ) ) );
	}

	/**
	 * Check whether a unit string is recognized.
	 */
	public static function isValid( string $unit ): bool {
		try {
			self::canonicalize( $unit );
			return true;
		} catch ( ValidationException ) {
			return false;
		}
	}

	/**
	 * Return the physical category of a unit.
	 *
	 * @throws ValidationException When unit is unknown.
	 */
	public static function getCategory( string $unit ): string {
		$canonical = self::canonicalize( $unit );
		foreach ( self::getAllUnits() as $category => $units ) {
			if ( isset( $units[ $canonical ] ) ) {
				return $category;
			}
		}
		throw new ValidationException( 'invalid_unit', esc_html( sprintf( 'Unknown measurement unit: "%s".', $unit ) ) );
	}

	/**
	 * Return the exact multiplication factor to convert the unit into its category base unit.
	 *
	 * @throws ValidationException When unit is unknown.
	 */
	public static function getFactorToBase( string $unit ): string {
		$canonical = self::canonicalize( $unit );
		foreach ( self::getAllUnits() as $units ) {
			if ( isset( $units[ $canonical ] ) ) {
				return $units[ $canonical ];
			}
		}
		throw new ValidationException( 'invalid_unit', esc_html( sprintf( 'Unknown measurement unit: "%s".', $unit ) ) );
	}

	/**
	 * Return all canonical unit keys for a category.
	 *
	 * @return list<string>
	 */
	public static function getUnitsByCategory( string $category ): array {
		$all = self::getAllUnits();
		if ( ! isset( $all[ $category ] ) ) {
			throw new ValidationException( 'invalid_unit', esc_html( sprintf( 'Unknown unit category: "%s".', $category ) ) );
		}
		return array_keys( $all[ $category ] );
	}

	/**
	 * Map a linear unit to its corresponding square area unit.
	 */
	public static function linearToAreaUnit( string $lengthUnit ): string {
		$canonical = self::canonicalize( $lengthUnit );
		if ( ! isset( self::LINEAR_TO_AREA[ $canonical ] ) ) {
			throw new ValidationException( 'invalid_unit', esc_html( sprintf( 'No area unit mapping for "%s".', $lengthUnit ) ) );
		}
		return self::LINEAR_TO_AREA[ $canonical ];
	}

	/**
	 * Suggest a default linear input unit corresponding to a pricing unit.
	 */
	public static function defaultLinearUnitFor( string $pricingUnit ): string {
		$canonical = self::canonicalize( $pricingUnit );
		$category  = self::getCategory( $canonical );

		if ( 'length' === $category ) {
			return $canonical;
		}
		if ( 'area' === $category && isset( self::AREA_TO_LINEAR[ $canonical ] ) ) {
			return self::AREA_TO_LINEAR[ $canonical ];
		}
		if ( isset( self::$extraToLinear[ $canonical ] ) ) {
			return self::$extraToLinear[ $canonical ];
		}
		return 'm';
	}

	/**
	 * @return array<string, array<string, string>>
	 */
	private static function getAllUnits(): array {
		if ( [] === self::$extraUnits ) {
			return self::UNITS;
		}
		$merged = self::UNITS;
		foreach ( self::$extraUnits as $category => $units ) {
			$merged[ $category ] = isset( $merged[ $category ] )
				? array_merge( $merged[ $category ], $units )
				: $units;
		}
		return $merged;
	}
}
