/**
 * MeasureFlow WP-Admin Product Data Tab — Conditional Field Visibility & Quick Industry Presets.
 * Zero-jQuery Vanilla JS.
 */
(function () {
	'use strict';

	var CORE_DIMS = ['length', 'width', 'area', 'weight'];

	var TYPE_DIM_MAP = {
		length: ['length'],
		area_lw: ['length', 'width'],
		area: ['area'],
		weight: ['weight']
	};

	var PRESETS = {
		flooring_box: {
			enabled: true,
			mode: 'quantity_based',
			type: 'area_lw',
			pricing_unit: 'sq_m',
			package_coverage: '1.85',
			package_price_basis: 'per_unit',
			input_length: 'm',
			input_width: 'm',
			skin: 'minimal-card',
			show_price_suffix: true
		},
		tile_box: {
			enabled: true,
			mode: 'quantity_based',
			type: 'area_lw',
			pricing_unit: 'sq_ft',
			package_coverage: '12',
			package_price_basis: 'per_package',
			input_length: 'ft',
			input_width: 'ft',
			skin: 'architect-grid',
			show_price_suffix: true
		},
		curtain_fabric: {
			enabled: true,
			mode: 'user_defined',
			type: 'length',
			pricing_unit: 'm',
			package_coverage: '',
			package_price_basis: 'per_package',
			input_length: 'm',
			skin: 'soft-pill',
			show_price_suffix: true
		},
		bulk_weight: {
			enabled: true,
			mode: 'user_defined',
			type: 'weight',
			pricing_unit: 'kg',
			package_coverage: '',
			package_price_basis: 'per_package',
			input_weight: 'kg',
			skin: 'minimal-card',
			show_price_suffix: true
		}
	};

	function setVal(panel, selector, value) {
		var el = panel.querySelector(selector);
		if (!el) return;
		if (el.type === 'checkbox') {
			el.checked = Boolean(value);
		} else if (typeof value === 'string') {
			el.value = value;
		}
	}

	function updateVisibility(panel) {
		var modeEl = panel.querySelector('#_measureflow_mode');
		var typeEl = panel.querySelector('#_measureflow_type');
		if (!modeEl || !typeEl) return;

		var isBox = modeEl.value === 'quantity_based';
		var activeType = typeEl.value || 'area_lw';
		var activeDims = TYPE_DIM_MAP[activeType] || ['length', 'width'];

		var boxRows = panel.querySelectorAll('.mf-field-box-only');
		for (var i = 0; i < boxRows.length; i++) {
			boxRows[i].classList.toggle('mf-is-hidden', !isBox);
		}

		for (var d = 0; d < CORE_DIMS.length; d++) {
			var dim = CORE_DIMS[d];
			var showDim = activeDims.indexOf(dim) !== -1;
			var unitRows = panel.querySelectorAll('.mf-unit-' + dim);
			for (var u = 0; u < unitRows.length; u++) {
				unitRows[u].classList.toggle('mf-is-hidden', !showDim);
			}
			var constraintRows = panel.querySelectorAll('tr[data-mf-dim="' + dim + '"]');
			for (var c = 0; c < constraintRows.length; c++) {
				constraintRows[c].classList.toggle('mf-is-hidden', !showDim);
			}
		}
	}

	function applyPreset(panel, presetKey, statusEl) {
		var preset = PRESETS[presetKey];
		if (!preset) return;

		setVal(panel, '#_measureflow_enabled', preset.enabled);
		setVal(panel, '#_measureflow_mode', preset.mode);
		setVal(panel, '#_measureflow_type', preset.type);
		setVal(panel, '#_measureflow_pricing_unit', preset.pricing_unit);
		setVal(panel, '#_measureflow_package_coverage', preset.package_coverage);
		setVal(panel, '#_measureflow_package_price_basis', preset.package_price_basis);
		if (preset.input_length) setVal(panel, '#_measureflow_input_length', preset.input_length);
		if (preset.input_width) setVal(panel, '#_measureflow_input_width', preset.input_width);
		if (preset.input_weight) setVal(panel, '#_measureflow_input_weight', preset.input_weight);
		setVal(panel, '#_measureflow_skin', preset.skin);
		setVal(panel, '#_measureflow_show_price_suffix', preset.show_price_suffix);

		var modeEl = panel.querySelector('#_measureflow_mode');
		var typeEl = panel.querySelector('#_measureflow_type');
		if (modeEl) modeEl.dispatchEvent(new Event('change', { bubbles: true }));
		if (typeEl) typeEl.dispatchEvent(new Event('change', { bubbles: true }));

		updateVisibility(panel);

		if (statusEl) {
			var msg = statusEl.getAttribute('data-applied-msg') || 'Preset applied. Set your Regular Price in the General tab and save.';
			statusEl.textContent = msg;
		}
	}

	function init() {
		var panel = document.getElementById('measureflow_product_data');
		if (!panel) return;

		var modeEl = panel.querySelector('#_measureflow_mode');
		var typeEl = panel.querySelector('#_measureflow_type');
		var statusEl = panel.querySelector('[data-mf-preset-status]');

		if (modeEl) {
			modeEl.addEventListener('change', function () {
				updateVisibility(panel);
			});
		}
		if (typeEl) {
			typeEl.addEventListener('change', function () {
				updateVisibility(panel);
			});
		}

		var presetButtons = panel.querySelectorAll('[data-mf-preset]');
		for (var i = 0; i < presetButtons.length; i++) {
			presetButtons[i].addEventListener('click', function (ev) {
				ev.preventDefault();
				var key = this.getAttribute('data-mf-preset');
				applyPreset(panel, key, statusEl);
			});
		}

		updateVisibility(panel);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
