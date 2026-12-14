<?php
/**
 * High-precision unit converter using exact SI/NIST factors at internal scale 18.
 *
 * @package MeasureFlow\Core\Units
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Units;

use MeasureFlow\Core\Engine\ValidationException;
use MeasureFlow\Core\Math\Decimal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class UnitConverter {

	private const INTERNAL_SCALE = 18;

	/**
	 * Convert a decimal quantity from $fromUnit to $toUnit.
	 *
	 * @param string $value    Canonical decimal string.
	 * @param string $fromUnit Source unit (or alias).
	 * @param string $toUnit   Target unit (or alias).
	 * @param int    $scale    Output decimal precision (default 12).
	 * @return string Trimmed decimal string in target unit.
	 * @throws ValidationException When units are unknown or belong to different categories.
	 */
	public static function convert( string $value, string $fromUnit, string $toUnit, int $scale = 12 ): string {
		$from = UnitRegistry::canonicalize( $fromUnit );
		$to   = UnitRegistry::canonicalize( $toUnit );

		$fromCat = UnitRegistry::getCategory( $from );
		$toCat   = UnitRegistry::getCategory( $to );

		if ( $fromCat !== $toCat ) {
			throw new ValidationException(
				'invalid_unit',
				esc_html( sprintf( 'Cannot convert "%s" (%s) to "%s" (%s).', $fromUnit, $fromCat, $toUnit, $toCat ) )
			);
		}

		$norm = Decimal::normalize( $value );
		if ( $from === $to ) {
			return Decimal::trim( $norm );
		}

		$fromFactor = UnitRegistry::getFactorToBase( $from );
		$toFactor   = UnitRegistry::getFactorToBase( $to );

		$inBase    = Decimal::mul( $norm, $fromFactor, self::INTERNAL_SCALE );
		$converted = Decimal::div( $inBase, $toFactor, self::INTERNAL_SCALE );
		$rounded   = Decimal::round( $converted, max( 0, $scale ), 'half_up' );

		return Decimal::trim( $rounded );
	}
}
