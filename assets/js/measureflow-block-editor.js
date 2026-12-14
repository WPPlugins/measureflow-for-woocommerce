/**
 * MeasureFlow Gutenberg Block Editor registration (zero-build vanilla wp.* API).
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element || !wp.blockEditor || !wp.components) {
		return;
	}

	var registerBlockType = wp.blocks.registerBlockType;
	var el = wp.element.createElement;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var ToggleControl = wp.components.ToggleControl;
	var __ = wp.i18n ? wp.i18n.__ : function (s) { return s; };

	registerBlockType('measureflow/calculator', {
		apiVersion: 3,
		title: __('MeasureFlow Calculator', 'measureflow-for-woocommerce'),
		description: __('Display the MeasureFlow measurement price calculator for the current or selected WooCommerce product.', 'measureflow-for-woocommerce'),
		icon: 'calculator',
		category: 'widgets',
		attributes: {
			productId: {
				type: 'integer',
				default: 0
			},
			skin: {
				type: 'string',
				default: ''
			},
			showAddToCart: {
				type: 'boolean',
				default: false
			}
		},
		edit: function (props) {
			var attrs = props.attributes;
			var blockProps = useBlockProps({
				className: 'mf-block-placeholder'
			});

			return el(
				wp.element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __('Calculator Settings', 'measureflow-for-woocommerce'), initialOpen: true },
						el(TextControl, {
							label: __('Product ID (0 = current product)', 'measureflow-for-woocommerce'),
							type: 'number',
							value: attrs.productId || 0,
							onChange: function (val) {
								props.setAttributes({ productId: parseInt(val, 10) || 0 });
							}
						}),
						el(SelectControl, {
							label: __('Theme Skin', 'measureflow-for-woocommerce'),
							value: attrs.skin || '',
							options: [
								{ label: __('Inherit Product Setting', 'measureflow-for-woocommerce'), value: '' },
								{ label: __('Minimal Card', 'measureflow-for-woocommerce'), value: 'minimal-card' },
								{ label: __('Architect Grid', 'measureflow-for-woocommerce'), value: 'architect-grid' },
								{ label: __('Soft Pill', 'measureflow-for-woocommerce'), value: 'soft-pill' }
							],
							onChange: function (val) {
								props.setAttributes({ skin: val });
							}
						}),
						ToggleControl ? el(ToggleControl, {
							label: __('Show Standalone Add to Cart Button', 'measureflow-for-woocommerce'),
							checked: !!attrs.showAddToCart,
							onChange: function (val) {
								props.setAttributes({ showAddToCart: !!val });
							}
						}) : null
					)
				),
				el(
					'div',
					blockProps,
					el('strong', null, __('MeasureFlow Measurement Price Calculator', 'measureflow-for-woocommerce')),
					el(
						'p',
						{ style: { margin: '6px 0 0', opacity: 0.75, fontSize: '13px' } },
						attrs.productId > 0
							? __('Product ID: ', 'measureflow-for-woocommerce') + attrs.productId
							: __('Auto-detects the current WooCommerce product on render.', 'measureflow-for-woocommerce')
					)
				)
			);
		},
		save: function () {
			return null;
		}
	});
})(window.wp);
