<?php
/**
 * Catalog & product price display enhancements for measurement products.
 *
 * @package MeasureFlow\Core\WooCommerce
 */

declare(strict_types=1);

namespace MeasureFlow\Core\WooCommerce;

use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\Math\Decimal;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CatalogDisplay {

	public function register(): void {
		add_filter( 'woocommerce_get_price_html', [ $this, 'appendUnitSuffix' ], 20, 2 );
		add_filter( 'woocommerce_product_supports', [ $this, 'disableArchiveAjaxAddToCart' ], 20, 3 );
		add_filter( 'woocommerce_product_add_to_cart_url', [ $this, 'redirectArchiveToProduct' ], 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', [ $this, 'customizeArchiveButtonText' ], 20, 2 );
	}

	/**
	 * Append a clean unit suffix to price HTML without ever mutating numeric product price.
	 */
	public function appendUnitSuffix( mixed $priceHtml, mixed $product ): string {
		$priceStr = is_string( $priceHtml ) ? $priceHtml : '';
		if ( '' === $priceStr || ! $product instanceof \WC_Product ) {
			return $priceStr;
		}

		$config = ProductSettings::buildConfig( $product );
		if ( null === $config ) {
			return $priceStr;
		}

		$settings = ProductSettings::getRaw( $product );
		if ( empty( $settings['show_price_suffix'] ) ) {
			return $priceStr;
		}

		$unitLabel = ProductSettings::getUnitDisplayLabel(
			$config->pricingUnit,
			ProductSettings::asScalarString( $settings['unit_label'] ?? '' )
		);

		if ( CalculatorConfig::MODE_QUANTITY_BASED === $config->mode && null !== $config->packageCoverage ) {
			if ( CalculatorConfig::PACKAGE_PRICE_PER_UNIT === $config->packagePriceBasis && function_exists( 'wc_price' ) ) {
				$basePrice = $config->effectiveBasePrice();
				if ( Decimal::comp( $basePrice, '0' ) > 0 ) {
					$boxExact    = Decimal::mul( $basePrice, $config->packageCoverage, 12 );
					$boxRounded  = Decimal::round( $boxExact, $config->currencyDecimals, $config->roundingMode );
					$boxPriceStr = html_entity_decode( wp_strip_all_tags( wc_price( (float) $boxRounded ) ), ENT_QUOTES, 'UTF-8' );
					$suffix      = sprintf(
						/* translators: 1: measurement unit label, 2: formatted box price, 3: coverage value */
						__( '/ %1$s (%2$s / box of %3$s %1$s)', 'measureflow-for-woocommerce' ),
						$unitLabel,
						$boxPriceStr,
						$config->packageCoverage
					);
					return $priceStr . ' <span class="measureflow-price-suffix">' . esc_html( $suffix ) . '</span>';
				}
			}

			$suffix = sprintf(
				/* translators: 1: coverage numeric value, 2: measurement unit label */
				__( '/ box (covers %1$s %2$s)', 'measureflow-for-woocommerce' ),
				$config->packageCoverage,
				$unitLabel
			);
		} else {
			/* translators: %s: measurement unit label */
			$suffix = sprintf( __( '/ %s', 'measureflow-for-woocommerce' ), $unitLabel );
		}

		return $priceStr . ' <span class="measureflow-price-suffix">' . esc_html( $suffix ) . '</span>';
	}

	/**
	 * Disable AJAX add-to-cart on archive loops so shoppers enter measurements on the product page.
	 */
	public function disableArchiveAjaxAddToCart( mixed $supports, mixed $feature, mixed $product ): bool {
		$isSupported = (bool) $supports;
		if ( 'ajax_add_to_cart' === $feature && $product instanceof \WC_Product && null !== ProductSettings::buildConfig( $product ) ) {
			return false;
		}
		return $isSupported;
	}

	/**
	 * Point shop archive CTA directly to the product page.
	 */
	public function redirectArchiveToProduct( mixed $url, mixed $product ): string {
		$urlStr = is_string( $url ) ? $url : '';
		if ( $product instanceof \WC_Product && null !== ProductSettings::buildConfig( $product ) && $product->is_purchasable() && $product->is_in_stock() ) {
			return $product->get_permalink();
		}
		return $urlStr;
	}

	/**
	 * Replace generic "Add to cart" text in archive loops with "Select Measurements".
	 */
	public function customizeArchiveButtonText( mixed $text, mixed $product ): string {
		$textStr = is_string( $text ) ? $text : '';
		if ( $product instanceof \WC_Product && null !== ProductSettings::buildConfig( $product ) && $product->is_purchasable() && $product->is_in_stock() ) {
			return __( 'Select Measurements', 'measureflow-for-woocommerce' );
		}
		return $textStr;
	}
}
