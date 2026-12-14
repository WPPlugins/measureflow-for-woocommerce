<?php
/**
 * WooCommerce -> MeasureFlow admin page (Quick Start, Default Skin, Sample Product & Pro Add-Ons).
 *
 * Strictly WP.org guideline compliant: zero global admin nag notices, zero locked core features.
 *
 * @package MeasureFlow\Core\Admin
 */

declare(strict_types=1);

namespace MeasureFlow\Core\Admin;

use MeasureFlow\Core\Engine\CalculatorConfig;
use MeasureFlow\Core\WooCommerce\ProductSettings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class SettingsPage {

	public const MENU_SLUG = 'measureflow';

	private const NOTICE_TRANSIENT_PREFIX = 'measureflow_admin_notice_';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'registerMenu' ], 55 );
		add_action( 'admin_init', [ $this, 'handleActions' ] );
	}

	public function registerMenu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'MeasureFlow', 'measureflow-for-woocommerce' ),
			__( 'MeasureFlow', 'measureflow-for-woocommerce' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			[ $this, 'renderPage' ]
		);
	}

	/**
	 * Process Quick Start form submissions with capability and nonce verification.
	 */
	public function handleActions(): void {
		if ( ! isset( $_POST['measureflow_settings_action'] ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ! isset( $_POST['measureflow_settings_nonce'] ) || ! is_string( $_POST['measureflow_settings_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['measureflow_settings_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'measureflow_settings_action' ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( (string) $_POST['measureflow_settings_action'] ) );

		if ( 'save_defaults' === $action ) {
			$skinRaw = isset( $_POST['measureflow_default_skin'] ) && is_string( $_POST['measureflow_default_skin'] )
				? sanitize_key( wp_unslash( $_POST['measureflow_default_skin'] ) )
				: 'minimal-card';
			$skin    = in_array( $skinRaw, ProductSettings::SKINS, true ) ? $skinRaw : 'minimal-card';

			update_option( ProductSettings::DEFAULT_SKIN_OPTION, $skin, false );
			$this->storeNotice(
				'success',
				__( 'Default calculator skin saved.', 'measureflow-for-woocommerce' )
			);
			return;
		}

		if ( 'create_sample_product' === $action ) {
			$presetRaw = isset( $_POST['measureflow_sample_preset'] ) && is_string( $_POST['measureflow_sample_preset'] )
				? sanitize_key( wp_unslash( $_POST['measureflow_sample_preset'] ) )
				: 'flooring_box';

			$productId = $this->createSampleProduct( $presetRaw );
			if ( $productId > 0 ) {
				$this->storeNotice(
					'success',
					__( 'Sample product created.', 'measureflow-for-woocommerce' ),
					$productId
				);
			} else {
				$this->storeNotice(
					'error',
					__( 'Could not create the sample product. Verify WooCommerce is active.', 'measureflow-for-woocommerce' )
				);
			}
		}
	}

	/**
	 * Create a ready-to-test sample WooCommerce product with MeasureFlow settings.
	 */
	public function createSampleProduct( string $preset ): int {
		if ( ! class_exists( '\WC_Product_Simple' ) ) {
			return 0;
		}

		$defaultSkin = ProductSettings::defaults()['skin'] ?? 'minimal-card';
		$skin        = is_string( $defaultSkin ) && in_array( $defaultSkin, ProductSettings::SKINS, true )
			? $defaultSkin
			: 'minimal-card';

		$product = new \WC_Product_Simple();
		$product->set_status( 'publish' );

		if ( 'fabric_length' === $preset ) {
			$product->set_name( __( 'Belgian Linen Curtain Fabric (Sample)', 'measureflow-for-woocommerce' ) );
			$product->set_regular_price( '28.00' );
			$product->set_price( '28.00' );
			$settings = [
				'enabled'           => 'yes',
				'mode'              => CalculatorConfig::MODE_USER_DEFINED,
				'type'              => CalculatorConfig::TYPE_LENGTH,
				'pricing_unit'      => 'm',
				'input_units'       => [ 'length' => 'm' ],
				'skin'              => $skin,
				'show_price_suffix' => 'yes',
			];
		} else {
			$product->set_name( __( 'European White Oak Flooring (Sample)', 'measureflow-for-woocommerce' ) );
			$product->set_regular_price( '42.00' );
			$product->set_price( '42.00' );
			$settings = [
				'enabled'             => 'yes',
				'mode'                => CalculatorConfig::MODE_QUANTITY_BASED,
				'type'                => CalculatorConfig::TYPE_AREA_LW,
				'pricing_unit'        => 'sq_m',
				'package_coverage'    => '1.85',
				'package_price_basis' => CalculatorConfig::PACKAGE_PRICE_PER_UNIT,
				'input_units'         => [
					'length' => 'm',
					'width'  => 'm',
				],
				'skin'                => $skin,
				'show_price_suffix'   => 'yes',
			];
		}

		ProductSettings::save( $product, $settings );
		return (int) $product->save();
	}

	public function renderPage(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation allowlist.
		$rawTab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'quickstart';
		$tab    = in_array( $rawTab, [ 'quickstart', 'pro' ], true ) ? $rawTab : 'quickstart';

		$baseUrl = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$notice  = $this->consumeNotice();

		echo '<div class="wrap mf-settings-wrap">';
		echo '<h1>' . esc_html__( 'MeasureFlow', 'measureflow-for-woocommerce' ) . '</h1>';
		echo '<p class="mf-settings-lead">' . esc_html__( 'Measurement, area, weight, and box-coverage pricing for WooCommerce.', 'measureflow-for-woocommerce' ) . '</p>';

		if ( null !== $notice ) {
			$noticeClass = 'error' === $notice['type'] ? 'notice notice-error is-dismissible' : 'notice notice-success is-dismissible';
			echo '<div class="' . esc_attr( $noticeClass ) . '"><p>';
			echo esc_html( $notice['message'] );
			if ( ! empty( $notice['product_id'] ) ) {
				$pid     = (int) $notice['product_id'];
				$editUrl = get_edit_post_link( $pid, '' );
				$viewUrl = get_permalink( $pid );
				if ( is_string( $editUrl ) && '' !== $editUrl ) {
					echo ' <a href="' . esc_url( $editUrl ) . '">' . esc_html__( 'Edit Product', 'measureflow-for-woocommerce' ) . '</a>';
				}
				if ( is_string( $viewUrl ) && '' !== $viewUrl ) {
					echo ' &middot; <a href="' . esc_url( $viewUrl ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View in Storefront', 'measureflow-for-woocommerce' ) . '</a>';
				}
			}
			echo '</p></div>';
		}

		echo '<nav class="nav-tab-wrapper mf-nav-tabs" aria-label="' . esc_attr__( 'MeasureFlow sections', 'measureflow-for-woocommerce' ) . '">';
		echo '<a href="' . esc_url( add_query_arg( 'tab', 'quickstart', $baseUrl ) ) . '" class="nav-tab ' . ( 'quickstart' === $tab ? 'nav-tab-active' : '' ) . '">' . esc_html__( 'Quick Start & Defaults', 'measureflow-for-woocommerce' ) . '</a>';
		echo '<a href="' . esc_url( add_query_arg( 'tab', 'pro', $baseUrl ) ) . '" class="nav-tab ' . ( 'pro' === $tab ? 'nav-tab-active' : '' ) . '">' . esc_html__( 'Pro Add-Ons & Migration', 'measureflow-for-woocommerce' ) . '</a>';
		echo '</nav>';

		if ( 'pro' === $tab ) {
			$this->renderProTab();
		} else {
			$this->renderQuickStartTab();
		}

		echo '</div>';
	}

	private function renderQuickStartTab(): void {
		$currentSkin = ProductSettings::defaults()['skin'] ?? 'minimal-card';
		$productsUrl = admin_url( 'edit.php?post_type=product' );
		?>
		<div class="mf-settings-section">
			<h2><?php esc_html_e( 'Setup in 3 Steps', 'measureflow-for-woocommerce' ); ?></h2>
			<ol class="mf-setup-steps">
				<li>
					<?php
					printf(
						/* translators: %s: link to WooCommerce Products list */
						esc_html__( 'Open any simple or variable product in %s, or create a sample product below.', 'measureflow-for-woocommerce' ),
						'<a href="' . esc_url( $productsUrl ) . '">' . esc_html__( 'Products', 'measureflow-for-woocommerce' ) . '</a>'
					);
					?>
				</li>
				<li><?php esc_html_e( 'In the Product Data box, open the MeasureFlow tab and pick a Quick Industry Preset (Flooring Box, Tile Box, Curtain Fabric, or Bulk Material).', 'measureflow-for-woocommerce' ); ?></li>
				<li><?php esc_html_e( 'Set the product Regular Price in the General tab, save, and test dimensions on the product page. For Elementor or Block Themes, drop in the MeasureFlow Calculator widget or block.', 'measureflow-for-woocommerce' ); ?></li>
			</ol>
		</div>

		<div class="mf-settings-section">
			<h2><?php esc_html_e( 'Create a Sample Product', 'measureflow-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Publish one pre-configured product to test live calculation, cart recalculation, and Checkout Blocks immediately.', 'measureflow-for-woocommerce' ); ?></p>
			<form method="post" class="mf-inline-form">
				<?php wp_nonce_field( 'measureflow_settings_action', 'measureflow_settings_nonce' ); ?>
				<input type="hidden" name="measureflow_settings_action" value="create_sample_product" />
				<label for="measureflow_sample_preset" class="screen-reader-text"><?php esc_html_e( 'Sample preset', 'measureflow-for-woocommerce' ); ?></label>
				<select id="measureflow_sample_preset" name="measureflow_sample_preset">
					<option value="flooring_box"><?php esc_html_e( 'European White Oak Flooring — Box Coverage (1.85 m² / box, $42/m²)', 'measureflow-for-woocommerce' ); ?></option>
					<option value="fabric_length"><?php esc_html_e( 'Belgian Linen Curtain Fabric — Price per Meter ($28/m)', 'measureflow-for-woocommerce' ); ?></option>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Create Sample Product', 'measureflow-for-woocommerce' ); ?></button>
			</form>
		</div>

		<div class="mf-settings-section">
			<h2><?php esc_html_e( 'Store Default Calculator Skin', 'measureflow-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Applied automatically to newly configured products. Individual products can still override this setting.', 'measureflow-for-woocommerce' ); ?></p>
			<form method="post" class="mf-inline-form">
				<?php wp_nonce_field( 'measureflow_settings_action', 'measureflow_settings_nonce' ); ?>
				<input type="hidden" name="measureflow_settings_action" value="save_defaults" />
				<label for="measureflow_default_skin" class="screen-reader-text"><?php esc_html_e( 'Default skin', 'measureflow-for-woocommerce' ); ?></label>
				<select id="measureflow_default_skin" name="measureflow_default_skin">
					<option value="minimal-card" <?php selected( $currentSkin, 'minimal-card' ); ?>><?php esc_html_e( 'Minimal Card (Modern Clean)', 'measureflow-for-woocommerce' ); ?></option>
					<option value="architect-grid" <?php selected( $currentSkin, 'architect-grid' ); ?>><?php esc_html_e( 'Architect Grid (Precision Spec)', 'measureflow-for-woocommerce' ); ?></option>
					<option value="soft-pill" <?php selected( $currentSkin, 'soft-pill' ); ?>><?php esc_html_e( 'Soft Pill (Home & Decor)', 'measureflow-for-woocommerce' ); ?></option>
				</select>
				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Save Default', 'measureflow-for-woocommerce' ); ?></button>
			</form>
		</div>

		<div class="mf-settings-footer">
			<p>
				<a href="<?php echo esc_url( 'https://measureflow.berylapps.com/docs/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'measureflow-for-woocommerce' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/measureflow-for-woocommerce/' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Support Forum', 'measureflow-for-woocommerce' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/measureflow-for-woocommerce/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a Review', 'measureflow-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	private function renderProTab(): void {
		if ( defined( 'MEASUREFLOW_PRO_VERSION' ) ) {
			?>
			<div class="mf-settings-section">
				<h2><?php esc_html_e( 'MeasureFlow Pro is Active', 'measureflow-for-woocommerce' ); ?></h2>
				<p><?php esc_html_e( 'Manage your license, category bulk rules, CSV import, and SkyVerge migrator from the MeasureFlow Pro workspace.', 'measureflow-for-woocommerce' ); ?></p>
				<p>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=measureflow-pro' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Open MeasureFlow Pro', 'measureflow-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
			return;
		}

		$rows = [
			[ __( 'Length, Area (L x W), Single Area, Weight & Box/Roll Coverage', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ) ],
			[ __( 'Authoritative Server-Side Cart & Checkout Blocks Recalculation', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ) ],
			[ __( 'European Comma Decimals (3,5) & Imperial Fractions (12 1/2)', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ) ],
			[ __( 'Native HPOS, Elementor Widget, Gutenberg Block & 3 Skins', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ), __( 'Included', 'measureflow-for-woocommerce' ) ],
			[ __( 'Perimeter, Surface Area, Volume & Room Walls Calculators', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Multi-Room Measurement Totals & Printable Estimate Sheet', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Cutting Overage / Waste % (Optional or Required)', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Frontend Metric / Imperial Unit Switcher', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Tiered Volume Pricing Tables & Variation Overrides', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Per-Unit Decimal Inventory & Dynamic Shipping Weight', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Area-Linked Add-On Accessories (Underlay, Adhesive, Trim)', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
			[ __( 'Category Bulk Templates, CSV Import & 1-Click SkyVerge Migrator', 'measureflow-for-woocommerce' ), '—', __( 'Pro', 'measureflow-for-woocommerce' ) ],
		];
		?>
		<div class="mf-settings-section">
			<h2><?php esc_html_e( 'Free Core vs. Optional Pro Add-On', 'measureflow-for-woocommerce' ); ?></h2>
			<p class="description"><?php esc_html_e( 'MeasureFlow Free is permanently usable under GPLv2+ with no license key required. Add MeasureFlow Pro when you need multi-room totals, cutting waste %, tiered pricing, linked accessories, or 1-click SkyVerge migration.', 'measureflow-for-woocommerce' ); ?></p>
			<table class="widefat striped mf-compare-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Capability', 'measureflow-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'Free Core', 'measureflow-for-woocommerce' ); ?></th>
						<th><?php esc_html_e( 'MeasureFlow Pro', 'measureflow-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( $row[0] ); ?></td>
							<td><?php echo esc_html( $row[1] ); ?></td>
							<td><strong><?php echo esc_html( $row[2] ); ?></strong></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="mf-pro-actions">
				<a href="<?php echo esc_url( 'https://measureflow.berylapps.com/#pricing' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary"><?php esc_html_e( 'View Pro Pricing', 'measureflow-for-woocommerce' ); ?></a>
				<a href="<?php echo esc_url( 'https://measureflow.berylapps.com/#demo' ); ?>" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Try Interactive Pro Sandbox', 'measureflow-for-woocommerce' ); ?></a>
			</p>
		</div>
		<?php
	}

	private function storeNotice( string $type, string $message, int $productId = 0 ): void {
		$userId = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		set_transient(
			self::NOTICE_TRANSIENT_PREFIX . $userId,
			[
				'type'       => $type,
				'message'    => $message,
				'product_id' => $productId,
			],
			60
		);
	}

	/**
	 * @return array{type: string, message: string, product_id: int}|null
	 */
	private function consumeNotice(): ?array {
		$userId = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$key    = self::NOTICE_TRANSIENT_PREFIX . $userId;
		$data   = get_transient( $key );
		if ( ! is_array( $data ) || empty( $data['message'] ) ) {
			return null;
		}
		delete_transient( $key );
		return [
			'type'       => isset( $data['type'] ) && is_string( $data['type'] ) ? $data['type'] : 'success',
			'message'    => (string) $data['message'],
			'product_id' => isset( $data['product_id'] ) ? (int) $data['product_id'] : 0,
		];
	}
}
