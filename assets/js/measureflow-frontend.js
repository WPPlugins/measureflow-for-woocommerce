/**
 * MeasureFlow Live Measurement Preview (Zero-jQuery Vanilla JS)
 *
 * Security note: This script only renders live UI previews.
 * It NEVER creates or submits any hidden price field; the server recalculates authoritatively.
 */
(function () {
	'use strict';

	var EPSILON = 1e-9;

	function parseLocaleNumber(raw, decSep, thouSep) {
		if (typeof raw !== 'string') {
			return NaN;
		}
		var s = raw.replace(/^[\s\u00A0\u202F]+|[\s\u00A0\u202F]+$/g, '');
		if (!s || /[a-zA-Z<>]/.test(s)) {
			return NaN;
		}

		// Imperial mixed fraction e.g. "12 1/2"
		var mixed = s.match(/^(\d+)[\s\u00A0\u202F]+(\d+)\s*\/\s*(\d+)$/);
		if (mixed) {
			var den = parseInt(mixed[3], 10);
			if (den === 0) return NaN;
			return parseInt(mixed[1], 10) + parseInt(mixed[2], 10) / den;
		}

		// Simple fraction e.g. "3/4"
		var simple = s.match(/^(\d+)\s*\/\s*(\d+)$/);
		if (simple) {
			var sDen = parseInt(simple[2], 10);
			if (sDen === 0) return NaN;
			return parseInt(simple[1], 10) / sDen;
		}

		// Strip space / apostrophe thousands
		s = s.replace(/[\s\u00A0\u202F']/g, '');

		var hasDot = s.indexOf('.') !== -1;
		var hasComma = s.indexOf(',') !== -1;

		if (hasDot && hasComma) {
			if (decSep === ',' && thouSep === '.') {
				s = s.replace(/\./g, '').replace(',', '.');
			} else if (decSep === '.' && thouSep === ',') {
				s = s.replace(/,/g, '');
			} else {
				return NaN;
			}
		} else if (hasComma) {
			if (decSep === ',') {
				if ((s.match(/,/g) || []).length > 1) return NaN;
				s = s.replace(',', '.');
			} else if (thouSep === ',' && /^\d{1,3}(,\d{3})+$/.test(s)) {
				s = s.replace(/,/g, '');
			} else if ((s.match(/,/g) || []).length === 1) {
				s = s.replace(',', '.');
			} else {
				return NaN;
			}
		} else if (hasDot) {
			if (thouSep === '.' && /^\d{1,3}(\.\d{3})+$/.test(s)) {
				s = s.replace(/\./g, '');
			} else if ((s.match(/\./g) || []).length > 1) {
				return NaN;
			}
		}

		if (!/^\d+(\.\d+)?$/.test(s)) {
			return NaN;
		}
		return parseFloat(s);
	}

	function antiDriftCeil(val) {
		var floored = Math.floor(val);
		if (val - floored <= EPSILON) {
			return floored;
		}
		return Math.ceil(val);
	}

	function formatCurrency(amount, cfg) {
		var dec = typeof cfg.currency_decimals === 'number' ? cfg.currency_decimals : 2;
		var fixed = amount.toFixed(dec);
		var parts = fixed.split('.');
		var intPart = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, cfg.thousand_separator || ',');
		var formatted = dec > 0 ? intPart + (cfg.decimal_separator || '.') + parts[1] : intPart;
		var sym = cfg.currency_symbol || '$';

		switch (cfg.currency_pos) {
			case 'right':
				return formatted + sym;
			case 'left_space':
				return sym + ' ' + formatted;
			case 'right_space':
				return formatted + ' ' + sym;
			default:
				return sym + formatted;
		}
	}

	function formatMeasure(num, cfg) {
		var rounded = Math.round(num * 10000) / 10000;
		var str = String(rounded);
		if (cfg.decimal_separator && cfg.decimal_separator !== '.') {
			str = str.replace('.', cfg.decimal_separator);
		}
		return str + ' ' + (cfg.pricing_unit_label || cfg.pricing_unit || '');
	}

	function initCalculator(root) {
		var cfgRaw = root.getAttribute('data-mf-config');
		if (!cfgRaw) return;

		var cfg;
		try {
			cfg = JSON.parse(cfgRaw);
		} catch (e) {
			return;
		}

		var errorEl = root.querySelector('[data-mf-error]');
		var measureEl = root.querySelector('[data-mf-total-measurement]');
		var pkgEl = root.querySelector('[data-mf-packages]');
		var priceEl = root.querySelector('[data-mf-total-price]');
		var form = root.closest('form.cart');
		if (!form) {
			var pid = root.getAttribute('data-mf-product');
			var forms = document.querySelectorAll('form.cart');
			for (var fIdx = 0; fIdx < forms.length; fIdx++) {
				var btn = forms[fIdx].querySelector('[name="add-to-cart"], [name="product_id"]');
				if (!pid || !btn || String(btn.value) === String(pid)) {
					form = forms[fIdx];
					break;
				}
			}
			if (form && !form.contains(root)) {
				form.addEventListener('submit', function () {
					var oldSynced = form.querySelectorAll('[data-mf-synced="1"]');
					for (var r = 0; r < oldSynced.length; r++) {
						oldSynced[r].parentNode.removeChild(oldSynced[r]);
					}
					var fieldsToSync = root.querySelectorAll('input[name^="measureflow_"], select[name^="measureflow_"]');
					for (var s = 0; s < fieldsToSync.length; s++) {
						var src = fieldsToSync[s];
						if (src.disabled) continue;
						if ((src.type === 'checkbox' || src.type === 'radio') && !src.checked) continue;
						var clone = document.createElement('input');
						clone.type = 'hidden';
						clone.name = src.name;
						clone.value = src.value;
						clone.setAttribute('data-mf-synced', '1');
						form.appendChild(clone);
					}
				});
			}
		}
		var qtyInput = form ? form.querySelector('input.qty') : null;
		var baseUnitPrice = cfg.unit_price;

		function showError(msg) {
			if (errorEl) {
				errorEl.textContent = msg;
				errorEl.hidden = !msg;
			}
		}

		function resetDisplay() {
			if (measureEl) measureEl.textContent = '—';
			if (pkgEl) pkgEl.textContent = '—';
			if (priceEl) priceEl.textContent = '—';
		}

		function recalculate() {
			var values = {};
			var anyEmpty = false;
			var fieldError = '';

			for (var i = 0; i < cfg.fields.length; i++) {
				var def = cfg.fields[i];
				var wrap = root.querySelector('[data-mf-field="' + def.key + '"]');
				var input = root.querySelector('[data-mf-input="' + def.key + '"]');
				if (!input) continue;

				if (wrap) wrap.classList.remove('mf-field--invalid');
				var raw = input.value.trim();
				if (raw === '') {
					anyEmpty = true;
					continue;
				}

				var num = parseLocaleNumber(raw, cfg.decimal_separator || '.', cfg.thousand_separator || ',');
				if (isNaN(num) || num <= 0) {
					if (wrap) wrap.classList.add('mf-field--invalid');
					fieldError = def.label + ' must be a positive number.';
					continue;
				}

				if (def.min !== null && def.min !== '' && num + EPSILON < parseFloat(def.min)) {
					if (wrap) wrap.classList.add('mf-field--invalid');
					fieldError = def.label + ' must be at least ' + def.min + ' ' + def.unit_label + '.';
					continue;
				}
				if (def.max !== null && def.max !== '' && num - EPSILON > parseFloat(def.max)) {
					if (wrap) wrap.classList.add('mf-field--invalid');
					fieldError = def.label + ' must be at most ' + def.max + ' ' + def.unit_label + '.';
					continue;
				}

				var unitEl = root.querySelector('[data-mf-unit-input="' + def.key + '"]');
				var liveFactor = parseFloat(def.factor || '1');
				if (unitEl) {
					if (unitEl.tagName === 'SELECT' && unitEl.selectedIndex >= 0) {
						var optFactor = unitEl.options[unitEl.selectedIndex].getAttribute('data-mf-factor');
						if (optFactor) liveFactor = parseFloat(optFactor);
					} else {
						var attrFactor = unitEl.getAttribute('data-mf-factor');
						if (attrFactor) liveFactor = parseFloat(attrFactor);
					}
				}

				values[def.key] = {
					val: num,
					factor: liveFactor
				};
			}

			if (fieldError) {
				showError(fieldError);
				resetDisplay();
				return;
			}

			if (anyEmpty) {
				showError('');
				resetDisplay();
				return;
			}

			var pricingFactor = parseFloat(cfg.pricing_factor || '1');
			var rawMeasure = NaN;
			var handled = false;

			if (cfg.type === 'length') {
				rawMeasure = (values.length.val * values.length.factor) / pricingFactor;
				handled = true;
			} else if (cfg.type === 'weight') {
				rawMeasure = (values.weight.val * values.weight.factor) / pricingFactor;
				handled = true;
			} else if (cfg.type === 'area') {
				rawMeasure = (values.area.val * values.area.factor) / pricingFactor;
				handled = true;
			} else if (cfg.type === 'area_lw') {
				rawMeasure = ((values.length.val * values.length.factor) * (values.width.val * values.width.factor)) / pricingFactor;
				handled = true;
			}

			var computeDetail = {
				root: root,
				cfg: cfg,
				values: values,
				pricingFactor: pricingFactor,
				parseLocaleNumber: parseLocaleNumber,
				rawMeasure: rawMeasure,
				handled: handled,
				error: '',
				meta: {}
			};
			root.dispatchEvent(new CustomEvent('measureflow:compute_measurement', {
				bubbles: true,
				detail: computeDetail
			}));

			if (computeDetail.error) {
				showError(computeDetail.error);
				resetDisplay();
				return;
			}

			rawMeasure = computeDetail.rawMeasure;
			if (!computeDetail.handled || isNaN(rawMeasure)) {
				resetDisplay();
				return;
			}

			if (cfg.total_min && rawMeasure + EPSILON < parseFloat(cfg.total_min)) {
				showError('Total measurement must be at least ' + cfg.total_min + ' ' + cfg.pricing_unit_label + '.');
				resetDisplay();
				return;
			}
			if (cfg.total_max && rawMeasure - EPSILON > parseFloat(cfg.total_max)) {
				showError('Total measurement cannot exceed ' + cfg.total_max + ' ' + cfg.pricing_unit_label + '.');
				resetDisplay();
				return;
			}

			showError('');

			var priceDetail = {
				root: root,
				cfg: cfg,
				rawMeasure: rawMeasure,
				effectiveMeasure: rawMeasure,
				unitPrice: parseFloat(cfg.unit_price || '0') || 0,
				meta: computeDetail.meta
			};
			root.dispatchEvent(new CustomEvent('measureflow:before_price', {
				bubbles: true,
				detail: priceDetail
			}));

			var effective = priceDetail.effectiveMeasure;
			var unitPrice = priceDetail.unitPrice;
			var minPrice = cfg.min_price ? parseFloat(cfg.min_price) : 0;

			if (measureEl) {
				measureEl.textContent = formatMeasure(effective, cfg);
			}

			var totalPrice = 0;
			var boxes = 1;
			if (cfg.mode === 'quantity_based') {
				var coverage = parseFloat(cfg.package_coverage || '1') || 1;
				boxes = Math.max(1, antiDriftCeil(effective / coverage));
				var covered = boxes * coverage;
				var boxRate = cfg.package_price_basis === 'per_unit' ? (unitPrice * coverage) : unitPrice;
				totalPrice = boxes * boxRate;
				if (minPrice > 0 && totalPrice < minPrice) {
					totalPrice = minPrice;
				}
				if (pkgEl) {
					pkgEl.textContent = boxes + ' (' + formatMeasure(covered, cfg) + ')';
				}
				if (qtyInput) {
					qtyInput.value = String(boxes);
				}
			} else {
				totalPrice = effective * unitPrice;
				if (minPrice > 0 && totalPrice < minPrice) {
					totalPrice = minPrice;
				}
			}

			if (priceEl) {
				priceEl.textContent = formatCurrency(totalPrice, cfg);
			}

			root.dispatchEvent(new CustomEvent('measureflow:calculated', {
				bubbles: true,
				detail: {
					rawMeasure: rawMeasure,
					effective: effective,
					boxes: boxes,
					unitPrice: unitPrice,
					totalPrice: totalPrice,
					meta: priceDetail.meta,
					cfg: cfg
				}
			}));
		}

		var inputs = root.querySelectorAll('[data-mf-input]');
		for (var j = 0; j < inputs.length; j++) {
			inputs[j].addEventListener('input', recalculate);
			inputs[j].addEventListener('change', recalculate);
		}
		var unitControls = root.querySelectorAll('select[data-mf-unit-input]');
		for (var u = 0; u < unitControls.length; u++) {
			unitControls[u].addEventListener('change', recalculate);
		}
		root.addEventListener('measureflow:recalculate', recalculate);

		if (form && window.jQuery) {
			window.jQuery(form).on('found_variation', function (_ev, variation) {
				if (!variation) return;
				if (variation.measureflow_unit_price !== undefined && variation.measureflow_unit_price !== '') {
					cfg.unit_price = variation.measureflow_unit_price;
				} else if (variation.display_price !== undefined) {
					cfg.unit_price = String(variation.display_price);
				}
				root.dispatchEvent(new CustomEvent('measureflow:variation_changed', {
					bubbles: true,
					detail: { variation: variation, cfg: cfg }
				}));
				recalculate();
			});
			window.jQuery(form).on('reset_data', function () {
				cfg.unit_price = baseUnitPrice;
				root.dispatchEvent(new CustomEvent('measureflow:variation_reset', {
					bubbles: true,
					detail: { cfg: cfg }
				}));
				recalculate();
			});
		}
	}

	function boot() {
		var nodes = document.querySelectorAll('.mf-calc[data-mf-config]');
		for (var i = 0; i < nodes.length; i++) {
			initCalculator(nodes[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
