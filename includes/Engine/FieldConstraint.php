<?php
/**
 * Per-field min/max/step validation constraint DTO.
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

final class FieldConstraint {

	public readonly ?string $min;
	public readonly ?string $max;
	public readonly ?string $step;
	public readonly string $unit;

	public function __construct(
		string $unit,
		?string $min = null,
		?string $max = null,
		?string $step = null
	) {
		$this->unit = UnitRegistry::canonicalize( $unit );
		$this->min  = null !== $min && '' !== trim( $min ) ? Decimal::trim( Decimal::normalize( $min ) ) : null;
		$this->max  = null !== $max && '' !== trim( $max ) ? Decimal::trim( Decimal::normalize( $max ) ) : null;
		$this->step = null !== $step && '' !== trim( $step ) ? Decimal::trim( Decimal::normalize( $step ) ) : null;

		if ( null !== $this->min && null !== $this->max && Decimal::comp( $this->min, $this->max ) > 0 ) {
			throw new ValidationException( 'invalid_config', 'Field constraint min cannot exceed max.' );
		}
		if ( null !== $this->step && Decimal::comp( $this->step, '0' ) <= 0 ) {
			throw new ValidationException( 'invalid_config', 'Field constraint step must be > 0.' );
		}
	}

	/**
	 * @param array<string, mixed> $data
	 */
	public static function fromArray( array $data, string $fallbackUnit ): self {
		$unit = isset( $data['unit'] ) && is_string( $data['unit'] ) && '' !== $data['unit']
			? $data['unit']
			: $fallbackUnit;

		return new self(
			$unit,
			isset( $data['min'] ) ? (string) $data['min'] : null,
			isset( $data['max'] ) ? (string) $data['max'] : null,
			isset( $data['step'] ) ? (string) $data['step'] : null
		);
	}
}
