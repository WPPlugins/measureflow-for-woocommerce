<?php
/**
 * Validation exception with machine-readable error code and optional field context.
 *
 * @package MeasureFlow\Core\Engine
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Engine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class ValidationException extends \InvalidArgumentException {

	private string $errorCode;
	private ?string $field;

	public function __construct( string $errorCode, string $message, ?string $field = null ) {
		parent::__construct( $message );
		$this->errorCode = $errorCode;
		$this->field     = $field;
	}

	public function getErrorCode(): string {
		return $this->errorCode;
	}

	public function getField(): ?string {
		return $this->field;
	}
}
