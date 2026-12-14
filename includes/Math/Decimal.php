<?php
/**
 * Arbitrary-precision decimal arithmetic with ext-bcmath fast path and exact pure-PHP fallback.
 *
 * @package MeasureFlow\Core\Math
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Math;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Decimal {

	/**
	 * When true, forces the pure-PHP arithmetic engine even if ext-bcmath is installed.
	 * Used by unit tests to prove 100% parity between both implementations.
	 */
	public static bool $forcePurePhp = false;

	/**
	 * Normalize a numeric value into a canonical decimal string.
	 *
	 * @param string|int|float $value Input numeric value.
	 * @return string Canonical decimal string (no leading +, no scientific notation, -0 normalized to 0).
	 * @throws \InvalidArgumentException When value is NaN, INF, empty, or non-numeric.
	 */
	public static function normalize( string|int|float $value ): string {
		if ( is_int( $value ) ) {
			return (string) $value;
		}

		if ( is_float( $value ) ) {
			if ( is_nan( $value ) || is_infinite( $value ) ) {
				throw new \InvalidArgumentException( 'Decimal value cannot be NaN or infinite.' );
			}
			// Use 15 significant digits to avoid trailing binary representation noise.
			$str = sprintf( '%.15G', $value );
		} else {
			$str = trim( $value );
		}

		if ( '' === $str ) {
			throw new \InvalidArgumentException( 'Decimal value cannot be empty.' );
		}

		if ( ! preg_match( '/^([+-]?)(?:(\d+)(?:\.(\d+))?|\.(\d+))(?:[eE]([+-]?\d+))?$/', $str, $m ) ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Invalid decimal string: "%s".', $str ) ) );
		}

		$sign = ( isset( $m[1] ) && '-' === $m[1] ) ? '-' : '';
		$int  = ( isset( $m[2] ) && '' !== $m[2] ) ? $m[2] : '0';
		$frac = ( isset( $m[3] ) && '' !== $m[3] ) ? $m[3] : ( $m[4] ?? '' );
		$exp  = ( isset( $m[5] ) && '' !== $m[5] ) ? (int) $m[5] : 0;

		if ( 0 !== $exp ) {
			$digits = $int . $frac;
			$pos    = strlen( $int ) + $exp;

			if ( $pos <= 0 ) {
				$int  = '0';
				$frac = str_repeat( '0', -$pos ) . $digits;
			} elseif ( $pos >= strlen( $digits ) ) {
				$int  = $digits . str_repeat( '0', $pos - strlen( $digits ) );
				$frac = '';
			} else {
				$int  = substr( $digits, 0, $pos );
				$frac = substr( $digits, $pos );
			}
			$frac = rtrim( $frac, '0' );
		}

		$int = ltrim( $int, '0' );
		if ( '' === $int ) {
			$int = '0';
		}

		$isZero = ( '0' === $int ) && ( '' === $frac || '' === trim( $frac, '0' ) );
		if ( $isZero ) {
			return '' === $frac ? '0' : '0.' . $frac;
		}

		return $sign . $int . ( '' === $frac ? '' : '.' . $frac );
	}

	/**
	 * Add two decimal numbers with bcmath-compatible truncation to $scale.
	 */
	public static function add( string $a, string $b, int $scale = 12 ): string {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		$s  = max( 0, $scale );

		if ( self::useBcMath() ) {
			return self::normalizeZeroScale( bcadd( $na, $nb, $s ), $s );
		}

		return self::pureAddSub( $na, $nb, false, $s );
	}

	/**
	 * Subtract $b from $a with bcmath-compatible truncation to $scale.
	 */
	public static function sub( string $a, string $b, int $scale = 12 ): string {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		$s  = max( 0, $scale );

		if ( self::useBcMath() ) {
			return self::normalizeZeroScale( bcsub( $na, $nb, $s ), $s );
		}

		return self::pureAddSub( $na, $nb, true, $s );
	}

	/**
	 * Multiply two decimal numbers with bcmath-compatible truncation to $scale.
	 */
	public static function mul( string $a, string $b, int $scale = 12 ): string {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		$s  = max( 0, $scale );

		if ( self::useBcMath() ) {
			return self::normalizeZeroScale( bcmul( $na, $nb, $s ), $s );
		}

		return self::pureMul( $na, $nb, $s );
	}

	/**
	 * Divide $a by $b with bcmath-compatible truncation to $scale.
	 *
	 * @throws \InvalidArgumentException When $b is zero.
	 */
	public static function div( string $a, string $b, int $scale = 12 ): string {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		$s  = max( 0, $scale );

		if ( self::isZero( $nb ) ) {
			throw new \InvalidArgumentException( 'Division by zero.' );
		}

		if ( self::useBcMath() ) {
			return self::normalizeZeroScale( bcdiv( $na, $nb, $s ), $s );
		}

		return self::pureDiv( $na, $nb, $s );
	}

	/**
	 * Compare two decimal numbers up to $scale decimal places.
	 *
	 * @return int -1 if $a < $b, 0 if equal, 1 if $a > $b.
	 */
	public static function comp( string $a, string $b, int $scale = 12 ): int {
		$na = self::normalize( $a );
		$nb = self::normalize( $b );
		$s  = max( 0, $scale );

		if ( self::useBcMath() ) {
			return bccomp( $na, $nb, $s );
		}

		return self::pureComp( $na, $nb, $s );
	}

	/**
	 * Round a decimal value to exact $precision decimal places.
	 *
	 * @param string $value     Decimal string.
	 * @param int    $precision Number of fractional digits (>= 0).
	 * @param string $mode      'half_up' (away from zero) or 'half_even' (banker's rounding).
	 */
	public static function round( string $value, int $precision = 2, string $mode = 'half_up' ): string {
		if ( $precision < 0 ) {
			throw new \InvalidArgumentException( 'Rounding precision must be >= 0.' );
		}
		if ( 'half_up' !== $mode && 'half_even' !== $mode ) {
			throw new \InvalidArgumentException( esc_html( sprintf( 'Unsupported rounding mode: "%s".', $mode ) ) );
		}

		$norm = self::normalize( $value );
		[ $neg, $int, $frac ] = self::splitParts( $norm );

		if ( strlen( $frac ) <= $precision ) {
			$paddedFrac = str_pad( $frac, $precision, '0', STR_PAD_RIGHT );
			return self::formatSigned( $neg, $int, $paddedFrac );
		}

		$keptFrac = substr( $frac, 0, $precision );
		$nextDig  = (int) $frac[ $precision ];
		$rest     = substr( $frac, $precision + 1 );
		$hasRest  = '' !== trim( $rest, '0' );

		$roundUp = false;
		if ( $nextDig > 5 ) {
			$roundUp = true;
		} elseif ( 5 === $nextDig ) {
			if ( $hasRest ) {
				$roundUp = true;
			} elseif ( 'half_up' === $mode ) {
				$roundUp = true;
			} else {
				// half_even: round up magnitude only if last kept digit is odd.
				$lastDigit = $precision > 0
					? (int) $keptFrac[ $precision - 1 ]
					: (int) $int[ strlen( $int ) - 1 ];
				$roundUp   = ( 1 === ( $lastDigit % 2 ) );
			}
		}

		if ( $roundUp ) {
			$combined = $int . $keptFrac;
			$inc      = self::bigIntAdd( $combined, '1' );
			if ( $precision > 0 ) {
				if ( strlen( $inc ) <= $precision ) {
					$inc = str_pad( $inc, $precision + 1, '0', STR_PAD_LEFT );
				}
				$int      = substr( $inc, 0, -$precision );
				$keptFrac = substr( $inc, -$precision );
			} else {
				$int = $inc;
			}
		}

		return self::formatSigned( $neg, $int, $keptFrac );
	}

	/**
	 * Anti-drift ceiling: snaps values within $epsilon above an integer back down
	 * to prevent phantom +1 box charges from irrational/cross-system unit round-trips.
	 */
	public static function ceil( string $value, string $epsilon = '0.000000001' ): string {
		$norm = self::normalize( $value );
		$eps  = self::normalize( $epsilon );

		[ $neg, $int, $frac ] = self::splitParts( $norm );
		$fracTrimmed = rtrim( $frac, '0' );

		if ( '' === $fracTrimmed ) {
			return self::isZero( $norm ) ? '0' : ( $neg ? '-' . $int : $int );
		}

		if ( ! $neg ) {
			$fracVal = '0.' . $fracTrimmed;
			if ( self::comp( $fracVal, $eps, 18 ) <= 0 ) {
				return $int;
			}
			return self::bigIntAdd( $int, '1' );
		}

		// Negative non-integer: ceiling moves toward zero, i.e. -$int, unless value is
		// within $epsilon above -($int + 1) (which shouldn't happen on normal ceil, but handle symmetrically).
		$fracVal = '0.' . $fracTrimmed;
		$distToLower = self::sub( '1', $fracVal, 18 );
		if ( self::comp( $distToLower, $eps, 18 ) <= 0 ) {
			return '-' . self::bigIntAdd( $int, '1' );
		}

		return '0' === $int ? '0' : '-' . $int;
	}

	/**
	 * Exact decimal floor.
	 */
	public static function floor( string $value ): string {
		$norm = self::normalize( $value );
		[ $neg, $int, $frac ] = self::splitParts( $norm );
		$fracTrimmed = rtrim( $frac, '0' );

		if ( '' === $fracTrimmed ) {
			return self::isZero( $norm ) ? '0' : ( $neg ? '-' . $int : $int );
		}

		if ( ! $neg ) {
			return $int;
		}

		return '-' . self::bigIntAdd( $int, '1' );
	}

	/**
	 * Check whether ($value - $base) is an exact multiple of $step within $epsilon.
	 */
	public static function isMultipleOf(
		string $value,
		string $step,
		string $base = '0',
		string $epsilon = '0.000000001'
	): bool {
		$nStep = self::normalize( $step );
		if ( self::comp( $nStep, '0', 18 ) <= 0 ) {
			throw new \InvalidArgumentException( 'Step must be greater than zero.' );
		}

		$diff     = self::sub( $value, $base, 18 );
		$quotient = self::div( $diff, $nStep, 18 );
		$nearest  = self::round( $quotient, 0, 'half_up' );
		$delta    = self::abs( self::sub( $quotient, $nearest, 18 ) );

		return self::comp( $delta, $epsilon, 18 ) <= 0;
	}

	/**
	 * Absolute value.
	 */
	public static function abs( string $value ): string {
		$norm = self::normalize( $value );
		return str_starts_with( $norm, '-' ) ? substr( $norm, 1 ) : $norm;
	}

	/**
	 * Return the smaller of two decimal strings.
	 */
	public static function min( string $a, string $b, int $scale = 12 ): string {
		return self::comp( $a, $b, $scale ) <= 0 ? self::normalize( $a ) : self::normalize( $b );
	}

	/**
	 * Return the larger of two decimal strings.
	 */
	public static function max( string $a, string $b, int $scale = 12 ): string {
		return self::comp( $a, $b, $scale ) >= 0 ? self::normalize( $a ) : self::normalize( $b );
	}

	/**
	 * Trim insignificant trailing fractional zeros (e.g. '12.5000' -> '12.5', '12.000' -> '12').
	 */
	public static function trim( string $value ): string {
		$norm = self::normalize( $value );
		if ( str_contains( $norm, '.' ) ) {
			$norm = rtrim( $norm, '0' );
			$norm = rtrim( $norm, '.' );
		}
		return ( '-0' === $norm || '' === $norm ) ? '0' : $norm;
	}

	/**
	 * Whether ext-bcmath should be used.
	 */
	private static function useBcMath(): bool {
		return ! self::$forcePurePhp && function_exists( 'bcadd' );
	}

	/**
	 * Check whether a normalized decimal string is zero.
	 */
	private static function isZero( string $norm ): bool {
		$stripped = ltrim( str_replace( [ '-', '.' ], '', $norm ), '0' );
		return '' === $stripped;
	}

	/**
	 * Ensure bcmath output '-0.00' becomes '0.00'.
	 */
	private static function normalizeZeroScale( string $result, int $scale ): string {
		if ( self::isZero( $result ) ) {
			return 0 === $scale ? '0' : '0.' . str_repeat( '0', $scale );
		}
		return $result;
	}

	/**
	 * Split a normalized decimal string into [isNegative, intDigits, fracDigits].
	 *
	 * @return array{0: bool, 1: string, 2: string}
	 */
	private static function splitParts( string $norm ): array {
		$neg = str_starts_with( $norm, '-' );
		if ( $neg ) {
			$norm = substr( $norm, 1 );
		}
		$parts = explode( '.', $norm, 2 );
		$int   = ltrim( $parts[0], '0' );
		if ( '' === $int ) {
			$int = '0';
		}
		$frac = $parts[1] ?? '';
		return [ $neg, $int, $frac ];
	}

	/**
	 * Format sign, intPart, fracPart while normalizing negative zero to positive zero.
	 */
	private static function formatSigned( bool $neg, string $int, string $frac ): string {
		$int = ltrim( $int, '0' );
		if ( '' === $int ) {
			$int = '0';
		}
		$isZero = ( '0' === $int ) && ( '' === $frac || '' === trim( $frac, '0' ) );
		$prefix = ( $neg && ! $isZero ) ? '-' : '';
		return '' === $frac ? $prefix . $int : $prefix . $int . '.' . $frac;
	}

	/**
	 * Truncate or right-pad fractional part to exact $scale digits.
	 */
	private static function fitScale( bool $neg, string $int, string $frac, int $scale ): string {
		if ( 0 === $scale ) {
			return self::formatSigned( $neg, $int, '' );
		}
		if ( strlen( $frac ) > $scale ) {
			$frac = substr( $frac, 0, $scale );
		} elseif ( strlen( $frac ) < $scale ) {
			$frac = str_pad( $frac, $scale, '0', STR_PAD_RIGHT );
		}
		return self::formatSigned( $neg, $int, $frac );
	}

	/**
	 * Pure-PHP arbitrary-precision addition / subtraction.
	 */
	private static function pureAddSub( string $na, string $nb, bool $subtract, int $scale ): string {
		[ $negA, $intA, $fracA ] = self::splitParts( $na );
		[ $negB, $intB, $fracB ] = self::splitParts( $nb );

		if ( $subtract ) {
			$negB = ! $negB;
		}

		$maxFrac = max( strlen( $fracA ), strlen( $fracB ) );
		$digitsA = ltrim( $intA . str_pad( $fracA, $maxFrac, '0', STR_PAD_RIGHT ), '0' );
		$digitsB = ltrim( $intB . str_pad( $fracB, $maxFrac, '0', STR_PAD_RIGHT ), '0' );
		$digitsA = '' === $digitsA ? '0' : $digitsA;
		$digitsB = '' === $digitsB ? '0' : $digitsB;

		if ( $negA === $negB ) {
			$sum    = self::bigIntAdd( $digitsA, $digitsB );
			$resNeg = $negA;
		} else {
			$cmp = self::bigIntComp( $digitsA, $digitsB );
			if ( 0 === $cmp ) {
				return self::fitScale( false, '0', '', $scale );
			}
			if ( $cmp > 0 ) {
				$sum    = self::bigIntSub( $digitsA, $digitsB );
				$resNeg = $negA;
			} else {
				$sum    = self::bigIntSub( $digitsB, $digitsA );
				$resNeg = $negB;
			}
		}

		[ $resInt, $resFrac ] = self::insertDecimalPoint( $sum, $maxFrac );
		return self::fitScale( $resNeg, $resInt, $resFrac, $scale );
	}

	/**
	 * Pure-PHP arbitrary-precision multiplication.
	 */
	private static function pureMul( string $na, string $nb, int $scale ): string {
		[ $negA, $intA, $fracA ] = self::splitParts( $na );
		[ $negB, $intB, $fracB ] = self::splitParts( $nb );

		$digitsA = ltrim( $intA . $fracA, '0' );
		$digitsB = ltrim( $intB . $fracB, '0' );

		if ( '' === $digitsA || '' === $digitsB ) {
			return self::fitScale( false, '0', '', $scale );
		}

		$totalFrac            = strlen( $fracA ) + strlen( $fracB );
		$prod                 = self::bigIntMul( $digitsA, $digitsB );
		$resNeg               = ( $negA !== $negB );
		[ $resInt, $resFrac ] = self::insertDecimalPoint( $prod, $totalFrac );

		return self::fitScale( $resNeg, $resInt, $resFrac, $scale );
	}

	/**
	 * Pure-PHP arbitrary-precision division with bcdiv-compatible truncation to $scale.
	 */
	private static function pureDiv( string $na, string $nb, int $scale ): string {
		[ $negA, $intA, $fracA ] = self::splitParts( $na );
		[ $negB, $intB, $fracB ] = self::splitParts( $nb );

		$digitsA = ltrim( $intA . $fracA, '0' );
		$digitsB = ltrim( $intB . $fracB, '0' );

		if ( '' === $digitsA ) {
			return self::fitScale( false, '0', '', $scale );
		}

		// Value = (digitsA * 10^-len(fracA)) / (digitsB * 10^-len(fracB))
		// Scaled integer quotient = floor((digitsA * 10^(scale + len(fracB) - len(fracA))) / digitsB)
		$shift = $scale + strlen( $fracB ) - strlen( $fracA );
		if ( $shift >= 0 ) {
			$dividend = $digitsA . str_repeat( '0', $shift );
			$divisor  = $digitsB;
		} else {
			$dividend = $digitsA;
			$divisor  = $digitsB . str_repeat( '0', -$shift );
		}

		$quotient             = self::bigIntDiv( $dividend, $divisor );
		$resNeg               = ( $negA !== $negB );
		[ $resInt, $resFrac ] = self::insertDecimalPoint( $quotient, $scale );

		return self::fitScale( $resNeg, $resInt, $resFrac, $scale );
	}

	/**
	 * Pure-PHP comparison up to $scale decimal places (matches bccomp).
	 */
	private static function pureComp( string $na, string $nb, int $scale ): int {
		[ $negA, $intA, $fracA ] = self::splitParts( $na );
		[ $negB, $intB, $fracB ] = self::splitParts( $nb );

		$fracA = $scale > 0 ? str_pad( substr( $fracA, 0, $scale ), $scale, '0', STR_PAD_RIGHT ) : '';
		$fracB = $scale > 0 ? str_pad( substr( $fracB, 0, $scale ), $scale, '0', STR_PAD_RIGHT ) : '';

		$zeroA = ( '0' === $intA ) && ( '' === trim( $fracA, '0' ) );
		$zeroB = ( '0' === $intB ) && ( '' === trim( $fracB, '0' ) );

		if ( $zeroA && $zeroB ) {
			return 0;
		}
		if ( $zeroA ) {
			return $negB ? 1 : -1;
		}
		if ( $zeroB ) {
			return $negA ? -1 : 1;
		}
		if ( $negA !== $negB ) {
			return $negA ? -1 : 1;
		}

		$magA = ltrim( $intA . $fracA, '0' );
		$magB = ltrim( $intB . $fracB, '0' );
		$cmp  = self::bigIntComp( '' === $magA ? '0' : $magA, '' === $magB ? '0' : $magB );

		return $negA ? -$cmp : $cmp;
	}

	/**
	 * Split a non-negative integer digit string into [intPart, fracPart] given $fracDigits.
	 *
	 * @return array{0: string, 1: string}
	 */
	private static function insertDecimalPoint( string $digits, int $fracDigits ): array {
		if ( 0 === $fracDigits ) {
			return [ '' === $digits ? '0' : $digits, '' ];
		}
		if ( strlen( $digits ) <= $fracDigits ) {
			$padded = str_pad( $digits, $fracDigits, '0', STR_PAD_LEFT );
			return [ '0', $padded ];
		}
		return [
			substr( $digits, 0, -$fracDigits ),
			substr( $digits, -$fracDigits ),
		];
	}

	/**
	 * Compare two non-negative integer strings.
	 */
	private static function bigIntComp( string $a, string $b ): int {
		$a = ltrim( $a, '0' );
		$b = ltrim( $b, '0' );
		$a = '' === $a ? '0' : $a;
		$b = '' === $b ? '0' : $b;

		$lenA = strlen( $a );
		$lenB = strlen( $b );
		if ( $lenA !== $lenB ) {
			return $lenA <=> $lenB;
		}
		return $a <=> $b;
	}

	/**
	 * Add two non-negative integer strings.
	 */
	private static function bigIntAdd( string $a, string $b ): string {
		$i     = strlen( $a ) - 1;
		$j     = strlen( $b ) - 1;
		$carry = 0;
		$out   = '';

		while ( $i >= 0 || $j >= 0 || $carry > 0 ) {
			$da    = $i >= 0 ? (int) $a[ $i ] : 0;
			$db    = $j >= 0 ? (int) $b[ $j ] : 0;
			$sum   = $da + $db + $carry;
			$out   = ( $sum % 10 ) . $out;
			$carry = intdiv( $sum, 10 );
			--$i;
			--$j;
		}

		$out = ltrim( $out, '0' );
		return '' === $out ? '0' : $out;
	}

	/**
	 * Subtract two non-negative integer strings assuming $a >= $b.
	 */
	private static function bigIntSub( string $a, string $b ): string {
		$i      = strlen( $a ) - 1;
		$j      = strlen( $b ) - 1;
		$borrow = 0;
		$out    = '';

		while ( $i >= 0 ) {
			$da   = (int) $a[ $i ] - $borrow;
			$db   = $j >= 0 ? (int) $b[ $j ] : 0;
			if ( $da < $db ) {
				$da    += 10;
				$borrow = 1;
			} else {
				$borrow = 0;
			}
			$out = ( $da - $db ) . $out;
			--$i;
			--$j;
		}

		$out = ltrim( $out, '0' );
		return '' === $out ? '0' : $out;
	}

	/**
	 * Multiply two non-negative integer strings.
	 */
	private static function bigIntMul( string $a, string $b ): string {
		$lenA = strlen( $a );
		$lenB = strlen( $b );
		$res  = array_fill( 0, $lenA + $lenB, 0 );

		for ( $i = $lenA - 1; $i >= 0; --$i ) {
			$da = (int) $a[ $i ];
			for ( $j = $lenB - 1; $j >= 0; --$j ) {
				$mul               = $da * (int) $b[ $j ];
				$sum               = $mul + $res[ $i + $j + 1 ];
				$res[ $i + $j + 1 ] = $sum % 10;
				$res[ $i + $j ]    += intdiv( $sum, 10 );
			}
		}

		$str = ltrim( implode( '', $res ), '0' );
		return '' === $str ? '0' : $str;
	}

	/**
	 * Integer long division of non-negative integer strings: floor($dividend / $divisor).
	 */
	private static function bigIntDiv( string $dividend, string $divisor ): string {
		$dividend = ltrim( $dividend, '0' );
		$divisor  = ltrim( $divisor, '0' );

		if ( '' === $dividend ) {
			return '0';
		}

		if ( self::bigIntComp( $dividend, $divisor ) < 0 ) {
			return '0';
		}

		// Precompute multiples 1..9 of divisor for fast digit extraction.
		$multiples = [ 0 => '0', 1 => $divisor ];
		for ( $d = 2; $d <= 9; ++$d ) {
			$multiples[ $d ] = self::bigIntAdd( $multiples[ $d - 1 ], $divisor );
		}

		$quotient  = '';
		$remainder = '0';
		$len       = strlen( $dividend );

		for ( $i = 0; $i < $len; ++$i ) {
			$remainder = ( '0' === $remainder ? '' : $remainder ) . $dividend[ $i ];
			$remainder = ltrim( $remainder, '0' );
			if ( '' === $remainder ) {
				$remainder = '0';
			}

			if ( self::bigIntComp( $remainder, $divisor ) < 0 ) {
				$quotient .= '0';
				continue;
			}

			// Binary search digit 1..9.
			$lo    = 1;
			$hi    = 9;
			$digit = 0;
			while ( $lo <= $hi ) {
				$mid = intdiv( $lo + $hi, 2 );
				$cmp = self::bigIntComp( $multiples[ $mid ], $remainder );
				if ( $cmp <= 0 ) {
					$digit = $mid;
					$lo    = $mid + 1;
				} else {
					$hi = $mid - 1;
				}
			}

			$quotient .= (string) $digit;
			$remainder = self::bigIntSub( $remainder, $multiples[ $digit ] );
		}

		$quotient = ltrim( $quotient, '0' );
		return '' === $quotient ? '0' : $quotient;
	}
}
