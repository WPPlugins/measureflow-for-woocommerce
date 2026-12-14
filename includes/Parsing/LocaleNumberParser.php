<?php
/**
 * Locale-aware number parser supporting European comma decimals, thousand separators,
 * Swiss apostrophes, non-breaking spaces, and imperial mixed fractions.
 *
 * @package MeasureFlow\Core\Parsing
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Parsing;

use MeasureFlow\Core\Engine\ValidationException;
use MeasureFlow\Core\Math\Decimal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class LocaleNumberParser {

	/**
	 * Parse a raw user input into a canonical decimal string.
	 *
	 * @param mixed       $raw               Raw user input (string, int, float).
	 * @param string      $decimalSeparator  Store decimal separator (e.g. '.' or ',').
	 * @param string      $thousandSeparator Store thousand separator (e.g. ',', '.', ' ', "'").
	 * @param bool        $allowFractions    Whether to accept imperial fractions like "12 1/2" or "3/4".
	 * @param string|null $field             Optional field name for ValidationException.
	 * @return string Canonical trimmed decimal string.
	 * @throws ValidationException On empty, non-scalar, malformed, or malicious inputs.
	 */
	public static function parse(
		mixed $raw,
		string $decimalSeparator = '.',
		string $thousandSeparator = ',',
		bool $allowFractions = true,
		?string $field = null
	): string {
		if ( is_int( $raw ) ) {
			return (string) $raw;
		}

		if ( is_float( $raw ) ) {
			if ( is_nan( $raw ) || is_infinite( $raw ) ) {
				self::failInvalidNumber( 'Number cannot be NaN or infinite.', $field );
			}
			return Decimal::trim( Decimal::normalize( $raw ) );
		}

		if ( ! is_string( $raw ) ) {
			self::failInvalidNumber( 'Input must be a numeric string or number.', $field );
		}

		// Trim ASCII whitespace, NBSP (\xC2\xA0), and narrow NBSP (\xE2\x80\xAF).
		$trimmed = preg_replace( '/^[\s\x{00A0}\x{202F}]+|[\s\x{00A0}\x{202F}]+$/u', '', $raw );
		if ( ! is_string( $trimmed ) || '' === $trimmed ) {
			self::failInvalidNumber( 'Numeric input cannot be empty.', $field );
		}

		// Reject any letters (including scientific notation like 1e999, NaN, INF, units like 12m, HTML/XSS).
		if ( preg_match( '/[a-zA-Z<>]/', $trimmed ) ) {
			self::failInvalidNumber( sprintf( 'Invalid numeric input: "%s".', $trimmed ), $field );
		}

		// Handle imperial fractions before separator normalization.
		if ( $allowFractions && str_contains( $trimmed, '/' ) ) {
			return self::parseFraction( $trimmed, $field );
		}

		// Reject unexpected characters (only digits, +, -, ., ,, ', and whitespace allowed).
		if ( preg_match( '/[^0-9+\-.,\'\s\x{00A0}\x{202F}]/u', $trimmed ) ) {
			self::failInvalidNumber( sprintf( 'Invalid characters in numeric input: "%s".', $trimmed ), $field );
		}

		// Extract optional leading sign.
		$sign = '';
		if ( str_starts_with( $trimmed, '+' ) || str_starts_with( $trimmed, '-' ) ) {
			$sign    = $trimmed[0];
			$trimmed = substr( $trimmed, 1 );
		}

		// Reject stray signs inside the string.
		if ( str_contains( $trimmed, '+' ) || str_contains( $trimmed, '-' ) || '' === $trimmed ) {
			self::failInvalidNumber( 'Malformed numeric sign.', $field );
		}

		// Strip valid space thousand groupings (French / ISO / SI spaces).
		if ( preg_match( '/[\s\x{00A0}\x{202F}]/u', $trimmed ) ) {
			$isSpaceThousand = in_array( $thousandSeparator, [ ' ', "\xC2\xA0", "\xE2\x80\xAF" ], true );
			if ( preg_match( '/^\d{1,3}(?:[\s\x{00A0}\x{202F}]\d{3})+(?:[.,]\d+)?$/u', $trimmed ) ) {
				$trimmed = preg_replace( '/[\s\x{00A0}\x{202F}]+/u', '', $trimmed );
			} elseif ( $isSpaceThousand ) {
				self::failInvalidNumber( 'Malformed space-grouped number.', $field );
			} else {
				self::failInvalidNumber( 'Unexpected whitespace in numeric input.', $field );
			}
		}

		// Strip Swiss apostrophe thousand separators.
		if ( str_contains( $trimmed, "'" ) ) {
			if ( "'" === $thousandSeparator && preg_match( "/^\d{1,3}(?:'\d{3})+(?:[.,]\d+)?$/", $trimmed ) ) {
				$trimmed = str_replace( "'", '', $trimmed );
			} else {
				self::failInvalidNumber( 'Malformed apostrophe-grouped number.', $field );
			}
		}

		$hasDot   = str_contains( $trimmed, '.' );
		$hasComma = str_contains( $trimmed, ',' );

		if ( $hasDot && $hasComma ) {
			$canonical = self::normalizeBothSeparators( $trimmed, $decimalSeparator, $thousandSeparator, $field );
		} elseif ( $hasComma ) {
			$canonical = self::normalizeCommaOnly( $trimmed, $decimalSeparator, $thousandSeparator, $field );
		} elseif ( $hasDot ) {
			$canonical = self::normalizeDotOnly( $trimmed, $decimalSeparator, $thousandSeparator, $field );
		} else {
			if ( ! preg_match( '/^\d+$/', $trimmed ) ) {
				self::failInvalidNumber( 'Invalid digits in numeric input.', $field );
			}
			$canonical = $trimmed;
		}

		try {
			return Decimal::trim( Decimal::normalize( $sign . $canonical ) );
		} catch ( \InvalidArgumentException $e ) {
			self::failInvalidNumber( $e->getMessage(), $field );
		}
	}

	/**
	 * Parse using WooCommerce's configured price separators when available.
	 */
	public static function fromWooCommerce( mixed $raw, bool $allowFractions = true, ?string $field = null ): string {
		$decSep  = function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.';
		$thouSep = function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',';

		return self::parse( $raw, $decSep, $thouSep, $allowFractions, $field );
	}

	/**
	 * Parse imperial mixed ("12 1/2") or simple ("3/4") fractions.
	 */
	private static function parseFraction( string $trimmed, ?string $field ): string {
		// Mixed fraction: e.g. "12 1/2" or "-1 3/8".
		if ( preg_match( '/^([+-]?)(\d+)[\s\x{00A0}\x{202F}]+(\d+)\s*\/\s*(\d+)$/u', $trimmed, $m ) ) {
			$sign = ( '-' === $m[1] ) ? '-' : '';
			$whole = $m[2];
			$num   = $m[3];
			$den   = $m[4];
			if ( '0' === ltrim( $den, '0' ) || '' === ltrim( $den, '0' ) ) {
				self::failInvalidNumber( 'Fraction denominator cannot be zero.', $field );
			}
			$frac = Decimal::div( $num, $den, 12 );
			$sum  = Decimal::add( $whole, $frac, 12 );
			return Decimal::trim( $sign . $sum );
		}

		// Simple fraction: e.g. "3/4".
		if ( preg_match( '/^([+-]?)(\d+)\s*\/\s*(\d+)$/', $trimmed, $m ) ) {
			$sign = ( '-' === $m[1] ) ? '-' : '';
			$num  = $m[2];
			$den  = $m[3];
			if ( '0' === ltrim( $den, '0' ) || '' === ltrim( $den, '0' ) ) {
				self::failInvalidNumber( 'Fraction denominator cannot be zero.', $field );
			}
			$frac = Decimal::div( $num, $den, 12 );
			return Decimal::trim( $sign . $frac );
		}

		self::failInvalidNumber( sprintf( 'Malformed fraction: "%s".', $trimmed ), $field );
	}

	/**
	 * Handle strings containing both '.' and ','.
	 */
	private static function normalizeBothSeparators(
		string $value,
		string $decimalSeparator,
		string $thousandSeparator,
		?string $field
	): string {
		if ( ',' === $decimalSeparator && '.' === $thousandSeparator ) {
			if ( preg_match( '/^\d{1,3}(?:\.\d{3})+,\d+$/', $value ) ) {
				return str_replace( ',', '.', str_replace( '.', '', $value ) );
			}
			self::failInvalidNumber( 'Malformed European grouped decimal.', $field );
		}

		if ( '.' === $decimalSeparator && ',' === $thousandSeparator ) {
			if ( preg_match( '/^\d{1,3}(?:,\d{3})+\.\d+$/', $value ) ) {
				return str_replace( ',', '', $value );
			}
			self::failInvalidNumber( 'Malformed grouped decimal.', $field );
		}

		self::failInvalidNumber( 'Ambiguous decimal and thousand separators.', $field );
	}

	/**
	 * Handle strings containing only ','.
	 */
	private static function normalizeCommaOnly(
		string $value,
		string $decimalSeparator,
		string $thousandSeparator,
		?string $field
	): string {
		$commaCount = substr_count( $value, ',' );

		if ( ',' === $decimalSeparator ) {
			if ( 1 === $commaCount && preg_match( '/^\d*,\d+$/', $value ) ) {
				return str_replace( ',', '.', $value );
			}
			self::failInvalidNumber( 'Malformed comma decimal.', $field );
		}

		if ( ',' === $thousandSeparator ) {
			if ( preg_match( '/^\d{1,3}(?:,\d{3})+$/', $value ) ) {
				return str_replace( ',', '', $value );
			}
			// Cross-locale courtesy: European buyer typing "12,5" or "12,50" on a US store.
			if ( 1 === $commaCount && preg_match( '/^\d+,\d+$/', $value ) ) {
				return str_replace( ',', '.', $value );
			}
			self::failInvalidNumber( 'Malformed comma-separated number.', $field );
		}

		if ( 1 === $commaCount && preg_match( '/^\d*,\d+$/', $value ) ) {
			return str_replace( ',', '.', $value );
		}

		self::failInvalidNumber( 'Malformed comma-separated number.', $field );
	}

	/**
	 * Handle strings containing only '.'.
	 */
	private static function normalizeDotOnly(
		string $value,
		string $decimalSeparator,
		string $thousandSeparator,
		?string $field
	): string {
		$dotCount = substr_count( $value, '.' );

		if ( '.' === $decimalSeparator ) {
			if ( 1 === $dotCount && preg_match( '/^\d*\.\d+$/', $value ) ) {
				return $value;
			}
			self::failInvalidNumber( 'Malformed decimal number.', $field );
		}

		if ( '.' === $thousandSeparator ) {
			if ( preg_match( '/^\d{1,3}(?:\.\d{3})+$/', $value ) ) {
				return str_replace( '.', '', $value );
			}
			// Cross-locale courtesy: numpad dot ("12.5" / "12.50") on a German/French store.
			if ( 1 === $dotCount && preg_match( '/^\d+\.\d+$/', $value ) ) {
				return $value;
			}
			self::failInvalidNumber( 'Malformed dot-separated number.', $field );
		}

		if ( 1 === $dotCount && preg_match( '/^\d*\.\d+$/', $value ) ) {
			return $value;
		}

		self::failInvalidNumber( 'Malformed dot-separated number.', $field );
	}

	private static function failInvalidNumber( string $message, ?string $field ): never {
		throw new ValidationException(
			'invalid_number',
			esc_html( $message ),
			null !== $field ? esc_html( $field ) : null
		);
	}
}
