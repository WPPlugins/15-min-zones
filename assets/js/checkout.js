/**
 * 15 Min Zones — mapa en checkout
 * Dirección → geocode (REST /check) → pin; arrastre/clic → update_checkout / Store API
 */
(function () {
	'use strict';

	var TILE_URL =
		'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}';
	var TILE_ATTR =
		'Tiles &copy; Esri | &copy; <a href="https://openrouteservice.org/">openrouteservice</a> by HeiGIT | Data from <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

	var cfg = window.coberturaLocalCheckout || null;
	if (!cfg || typeof L === 'undefined') {
		return;
	}

	function qs(root, sel) {
		return root.querySelector(sel);
	}

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function stripHtml(html) {
		var d = document.createElement('div');
		d.innerHTML = html || '';
		return (d.textContent || d.innerText || '').trim();
	}

	function formatPrice(zone) {
		if (!zone) return '';
		if (zone.cost_html) return stripHtml(zone.cost_html);
		if (typeof zone.cost === 'number') return zone.cost.toFixed(2);
		return '';
	}

	function PinIcon(ok) {
		return L.divIcon({
			className: '',
			html:
				'<div class="cl-checkout-pin' +
				(ok ? '' : ' is-no') +
				'"><span class="cl-checkout-pin__dot"></span><span class="cl-checkout-pin__pulse"></span></div>',
			iconSize: [22, 22],
			iconAnchor: [11, 22],
		});
	}

	function debounce(fn, ms) {
		var t = null;
		return function () {
			var args = arguments;
			var ctx = this;
			clearTimeout(t);
			t = setTimeout(function () {
				fn.apply(ctx, args);
			}, ms);
		};
	}

	function ensureMarkup() {
		var existing = document.querySelector('[data-cl-checkout]');
		if (existing) return existing;

		var wrap = document.createElement('div');
		wrap.innerHTML =
			'<section class="cl-checkout" id="cobertura-local-checkout-map" data-cl-checkout aria-label="' +
			escapeHtml((cfg.messages && cfg.messages.title) || 'Punto de entrega') +
			'">' +
			'<header class="cl-checkout__head">' +
			'<h3 class="cl-checkout__title">' +
			escapeHtml((cfg.messages && cfg.messages.title) || '') +
			'</h3>' +
			'<p class="cl-checkout__hint">' +
			escapeHtml((cfg.messages && cfg.messages.hint) || '') +
			'</p>' +
			'</header>' +
			'<div class="cl-checkout__stage">' +
			'<div class="cl-checkout__map" role="presentation"></div>' +
			'<aside class="cl-checkout__legend" aria-label="' +
			escapeHtml((cfg.messages && cfg.messages.legendTitle) || 'Zonas') +
			'">' +
			'<span class="cl-checkout__legend-title">' +
			escapeHtml((cfg.messages && cfg.messages.legendTitle) || 'Zonas') +
			'</span>' +
			'<ul class="cl-checkout__legend-list"></ul>' +
			'</aside>' +
			'</div>' +
			'<p class="cl-checkout__status" data-cl-status aria-live="polite">' +
			escapeHtml((cfg.messages && cfg.messages.idle) || '') +
			'</p>' +
			'<input type="hidden" name="cobertura_local_lat" id="cobertura_local_lat" value="" />' +
			'<input type="hidden" name="cobertura_local_lng" id="cobertura_local_lng" value="" />' +
			'</section>';

		var el = wrap.firstChild;
		var anchor =
			document.querySelector('.wp-block-woocommerce-checkout-shipping-address-block') ||
			document.querySelector('.wp-block-woocommerce-checkout-billing-address-block') ||
			document.querySelector('.wp-block-woocommerce-checkout-contact-information-block') ||
			document.querySelector('.wp-block-woocommerce-checkout') ||
			document.querySelector('form.checkout');

		if (anchor && anchor.parentNode) {
			if (anchor.classList && anchor.classList.contains('wp-block-woocommerce-checkout')) {
				var ship = anchor.querySelector('.wp-block-woocommerce-checkout-shipping-address-block');
				if (ship) {
					ship.parentNode.insertBefore(el, ship.nextSibling);
				} else {
					anchor.insertBefore(el, anchor.firstChild);
				}
			} else {
				anchor.parentNode.insertBefore(el, anchor.nextSibling);
			}
		} else {
			document.body.appendChild(el);
		}
		return el;
	}

	function useShippingFields() {
		var cb = document.getElementById('ship-to-different-address-checkbox');
		if (cb && cb.checked) return true;
		// Bloques: si hay campos shipping visibles con valor.
		var shipLine = document.getElementById('shipping-address_1') || document.querySelector('#shipping-address_1');
		if (shipLine && shipLine.offsetParent !== null) return true;
		return false;
	}

	function fieldVal(ids) {
		for (var i = 0; i < ids.length; i++) {
			var el = document.getElementById(ids[i]) || document.querySelector('#' + ids[i]);
			if (el && el.value) return String(el.value).trim();
		}
		return '';
	}

	function buildAddress() {
		var prefix = useShippingFields() ? 'shipping' : 'billing';
		var parts = [
			fieldVal([prefix + '_address_1', prefix + '-address_1']),
			fieldVal([prefix + '_address_2', prefix + '-address_2']),
			fieldVal([prefix + '_postcode', prefix + '-postcode']),
			fieldVal([prefix + '_city', prefix + '-city']),
			fieldVal([prefix + '_state', prefix + '-state']),
			fieldVal([prefix + '_country', prefix + '-country']),
		].filter(Boolean);
		return parts.join(', ');
	}

	function addressFingerprint() {
		return buildAddress();
	}

	function setStatus(root, text, state) {
		var el = qs(root, '[data-cl-status]');
		if (!el) return;
		el.textContent = text || '';
		el.classList.remove('is-yes', 'is-no', 'is-busy');
		if (state) el.classList.add(state);
	}

	function init(root) {
		if (root.getAttribute('data-cl-ready')) return;
		root.setAttribute('data-cl-ready', '1');

		var mapEl = qs(root, '.cl-checkout__map');
		var legendList = qs(root, '.cl-checkout__legend-list');
		var latInput = qs(root, '#cobertura_local_lat') || document.getElementById('cobertura_local_lat');
		var lngInput = qs(root, '#cobertura_local_lng') || document.getElementById('cobertura_local_lng');
		if (!mapEl) return;

		var center = cfg.center || { lat: 40.4168, lng: -3.7038, zoom: 12 };
		var map = L.map(mapEl, {
			zoomControl: false,
			attributionControl: true,
			scrollWheelZoom: false,
		}).setView([center.lat, center.lng], Math.min(center.zoom || 12, 12));

		L.control.zoom({ position: 'bottomright' }).addTo(map);
		L.tileLayer(TILE_URL, {
			attribution: TILE_ATTR,
			maxZoom: 19,
		}).addTo(map);

		var zonesLayer = L.featureGroup().addTo(map);
		var marker = null;
		var busy = false;
		var pinSource = 'none'; // address | manual | none
		var lastAddressFp = '';
		var zones = Array.isArray(cfg.zones) ? cfg.zones : [];
		var suppressAddress = false;

		function buildLegend() {
			if (!legendList) return;
			legendList.innerHTML = '';
			zones.forEach(function (z) {
				var li = document.createElement('li');
				li.className = 'cl-checkout__legend-item';
				li.innerHTML =
					'<span class="cl-checkout__swatch" style="background:' +
					(z.color || '#F0B429') +
					'"></span>' +
					'<span class="cl-checkout__legend-name"></span>' +
					'<span class="cl-checkout__legend-price"></span>';
				li.querySelector('.cl-checkout__legend-name').textContent = z.name || z.id || '';
				li.querySelector('.cl-checkout__legend-price').textContent = formatPrice(z);
				legendList.appendChild(li);
			});
		}

		function drawZones() {
			zonesLayer.clearLayers();
			zones.forEach(function (z) {
				if (!z.geojson) return;
				var layer = L.geoJSON(z.geojson, {
					style: function () {
						return {
							color: z.color || '#F0B429',
							weight: 1.5,
							opacity: 0.95,
							fillColor: z.color || '#F0B429',
							fillOpacity: 0.2,
						};
					},
					onEachFeature: function (feature, lyr) {
						var price = formatPrice(z);
						var label = (z.name || '') + (price ? ' · ' + price : '');
						if (label) {
							lyr.bindTooltip(label, {
								sticky: true,
								opacity: 0.95,
								className: 'cl-checkout-tooltip',
							});
						}
					},
				});
				zonesLayer.addLayer(layer);
			});
			if (zones.length && zonesLayer.getLayers().length) {
				try {
					map.fitBounds(zonesLayer.getBounds(), { padding: [28, 28], maxZoom: 12 });
				} catch (e) {
					/* ignore */
				}
			}
		}

		function writeHidden(lat, lng) {
			if (latInput) latInput.value = String(lat);
			if (lngInput) lngInput.value = String(lng);
		}

		function refreshShipping(lat, lng) {
			writeHidden(lat, lng);

			if (window.jQuery && !cfg.isBlock) {
				window.jQuery(document.body).trigger('update_checkout');
			}

			// Store API / bloques: extensionCartUpdate.
			try {
				if (
					window.wp &&
					wp.data &&
					wp.data.dispatch &&
					wp.data.dispatch('wc/store/cart') &&
					typeof wp.data.dispatch('wc/store/cart').applyExtensionCartUpdate === 'function'
				) {
					wp.data.dispatch('wc/store/cart').applyExtensionCartUpdate({
						namespace: cfg.extNs || 'cobertura-local',
						data: { lat: lat, lng: lng },
					});
				}
			} catch (e) {
				/* Store API no disponible en clásico */
			}
		}

		function setMarker(lat, lng, ok, pan) {
			if (marker) {
				marker.setLatLng([lat, lng]);
				marker.setIcon(PinIcon(!!ok));
			} else {
				marker = L.marker([lat, lng], {
					icon: PinIcon(!!ok),
					draggable: true,
					keyboard: true,
					autoPan: true,
				}).addTo(map);
				marker.on('dragend', function () {
					var ll = marker.getLatLng();
					pinSource = 'manual';
					applyCoords(ll.lat, ll.lng, true);
				});
			}
			if (pan !== false) {
				map.panTo([lat, lng], { animate: true, duration: 0.4 });
			}
		}

		function applyStatusFromCheck(data) {
			var msgs = cfg.messages || {};
			if (data && data.covered && data.zone) {
				var price = formatPrice(data.zone);
				var text = (msgs.covered || '')
					.replace('{price}', price)
					.replace('{zone}', data.zone.name || '');
				if (data.zone.free_note) {
					text += ' · ' + data.zone.free_note;
				}
				if (data.zone.schedule) {
					text += ' · ' + data.zone.schedule;
				}
				setStatus(root, text, 'is-yes');
			} else if (data && data.covered === false) {
				setStatus(root, msgs.uncovered || data.message || '', 'is-no');
			}
		}

		function applyCoords(lat, lng, doRefresh) {
			if (busy) return;
			busy = true;
			setStatus(root, (cfg.messages && cfg.messages.checking) || '', 'is-busy');

			fetch((cfg.restUrl || '').replace(/\/$/, '') + '/check', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce || '',
				},
				body: JSON.stringify({ lat: lat, lng: lng, source: 'checkout' }),
			})
				.then(function (res) {
					return res.json().then(function (json) {
						return { ok: res.ok, json: json };
					});
				})
				.then(function (pack) {
					busy = false;
					if (!pack.ok) {
						setMarker(lat, lng, false);
						setStatus(root, (cfg.messages && cfg.messages.error) || '', 'is-no');
						if (doRefresh) refreshShipping(lat, lng);
						return;
					}
					var data = pack.json;
					setMarker(data.lat, data.lng, !!data.covered);
					applyStatusFromCheck(data);
					if (doRefresh) refreshShipping(data.lat, data.lng);
				})
				.catch(function () {
					busy = false;
					setMarker(lat, lng, false);
					setStatus(root, (cfg.messages && cfg.messages.error) || '', 'is-no');
					if (doRefresh) refreshShipping(lat, lng);
				});
		}

		function geocodeAddress() {
			var addr = buildAddress();
			var fp = addressFingerprint();
			if (!addr || addr.length < 8) {
				return;
			}
			// Exige ciudad o CP para no spamear Nominatim a media escritura.
			var hasCity = !!(fieldVal(['shipping_city', 'shipping-city', 'billing_city', 'billing-city']));
			var hasZip = !!(fieldVal(['shipping_postcode', 'shipping-postcode', 'billing_postcode', 'billing-postcode']));
			if (!hasCity && !hasZip) {
				return;
			}
			if (pinSource === 'manual' && fp === lastAddressFp) {
				return;
			}
			if (pinSource === 'address' && fp === lastAddressFp && !busy) {
				return;
			}
			pinSource = 'address';
			busy = true;
			setStatus(root, (cfg.messages && cfg.messages.geocoding) || '', 'is-busy');

			fetch((cfg.restUrl || '').replace(/\/$/, '') + '/check', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce || '',
				},
				body: JSON.stringify({ address: addr, source: 'checkout' }),
			})
				.then(function (res) {
					return res.json().then(function (json) {
						return { ok: res.ok, json: json };
					});
				})
				.then(function (pack) {
					busy = false;
					if (!pack.ok || typeof pack.json.lat !== 'number') {
						// No fijar fingerprint: permite reintentar la misma dirección.
						setStatus(root, (cfg.messages && cfg.messages.error) || '', 'is-no');
						return;
					}
					lastAddressFp = fp;
					var data = pack.json;
					suppressAddress = true;
					setMarker(data.lat, data.lng, !!data.covered);
					applyStatusFromCheck(data);
					refreshShipping(data.lat, data.lng);
					setTimeout(function () {
						suppressAddress = false;
					}, 50);
				})
				.catch(function () {
					busy = false;
					setStatus(root, (cfg.messages && cfg.messages.error) || '', 'is-no');
				});
		}

		var onAddressChange = debounce(function () {
			if (suppressAddress) return;
			// Si el pin es manual, solo re-geocodificar si cambió la dirección.
			var fp = addressFingerprint();
			if (pinSource === 'manual' && fp === lastAddressFp) return;
			geocodeAddress();
		}, cfg.debounceMs || 700);

		function bindAddressFields() {
			var ids = [
				'billing_address_1',
				'billing_address_2',
				'billing_postcode',
				'billing_city',
				'billing_state',
				'billing_country',
				'shipping_address_1',
				'shipping_address_2',
				'shipping_postcode',
				'shipping_city',
				'shipping_state',
				'shipping_country',
				'ship-to-different-address-checkbox',
			];
			ids.forEach(function (id) {
				var el = document.getElementById(id);
				if (!el) return;
				el.addEventListener('change', onAddressChange);
				el.addEventListener('blur', onAddressChange);
				el.addEventListener('input', onAddressChange);
			});

			// Bloques: inputs con ids con guiones / data attributes.
			document.addEventListener(
				'change',
				function (e) {
					var t = e.target;
					if (!t || !t.id) return;
					if (/^(billing|shipping)-/.test(t.id) || /^(billing|shipping)_/.test(t.id)) {
						onAddressChange();
					}
				},
				true
			);
		}

		map.on('click', function (e) {
			if (!e || !e.latlng) return;
			pinSource = 'manual';
			lastAddressFp = addressFingerprint();
			applyCoords(e.latlng.lat, e.latlng.lng, true);
		});

		buildLegend();
		drawZones();
		bindAddressFields();

		if (cfg.pin && typeof cfg.pin.lat === 'number' && typeof cfg.pin.lng === 'number') {
			pinSource = 'manual';
			applyCoords(cfg.pin.lat, cfg.pin.lng, false);
		} else {
			var initial = buildAddress();
			if (initial && initial.length >= 6) {
				geocodeAddress();
			}
		}

		setTimeout(function () {
			map.invalidateSize();
		}, 150);
		window.addEventListener('resize', function () {
			map.invalidateSize();
		});

		if (window.jQuery) {
			window.jQuery(document.body).on('updated_checkout', function () {
				setTimeout(function () {
					map.invalidateSize();
				}, 80);
			});
		}
	}

	function boot() {
		var root = ensureMarkup();
		if (!root) return;
		init(root);
	}

	function waitForBlocks(attempts) {
		attempts = attempts || 0;
		if (document.querySelector('[data-cl-checkout]')) {
			boot();
			return;
		}
		if (
			document.querySelector('.wp-block-woocommerce-checkout') ||
			document.querySelector('form.checkout')
		) {
			boot();
			return;
		}
		if (attempts > 40) return;
		setTimeout(function () {
			waitForBlocks(attempts + 1);
		}, 250);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () {
			waitForBlocks(0);
		});
	} else {
		waitForBlocks(0);
	}
})();
