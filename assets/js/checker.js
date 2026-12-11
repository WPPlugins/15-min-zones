/**
 * 15 Min Zones — storefront coverage checker
 * Map + search + geolocation → REST /check (no ORS at runtime)
 * Config: <script type="application/json" class="cl-checker__config"> inside each root.
 */
(function () {
	'use strict';

	// Esri Dark Gray Canvas — atmósfera nocturna sin API key (demo/local).
	var TILE_URL =
		'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}';
	var TILE_ATTR =
		'Tiles &copy; Esri | &copy; <a href="https://openrouteservice.org/">openrouteservice</a> by HeiGIT | Data from <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

	function qs(root, sel) {
		return root.querySelector(sel);
	}

	function readConfig(root) {
		var el = qs(root, 'script.cl-checker__config');
		if (!el) return null;
		try {
			return JSON.parse(el.textContent || '{}');
		} catch (e) {
			return null;
		}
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

	function escapeHtml(str) {
		return String(str == null ? '' : str)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function PinIcon(ok) {
		return L.divIcon({
			className: '',
			html:
				'<div class="cl-checker-pin' +
				(ok ? '' : ' is-no') +
				'"><span class="cl-checker-pin__dot"></span><span class="cl-checker-pin__pulse"></span></div>',
			iconSize: [22, 22],
			iconAnchor: [11, 22],
		});
	}

	function initOne(root) {
		if (typeof L === 'undefined') return;
		var cfg = readConfig(root);
		if (!cfg) return;

		var mapEl = qs(root, '.cl-checker__map');
		var form = qs(root, '.cl-checker__search');
		var input = qs(root, '.cl-checker__input');
		var locateBtn = qs(root, '.cl-checker__locate');
		var resultEl = qs(root, '.cl-checker__result');
		var legendList = qs(root, '.cl-checker__legend-list');
		if (!mapEl || !form || !input || !resultEl) return;

		var center = cfg.center || { lat: 40.4168, lng: -3.7038, zoom: 12 };
		var map = L.map(mapEl, {
			zoomControl: false,
			attributionControl: true,
			scrollWheelZoom: true,
		}).setView([center.lat, center.lng], center.zoom || 12);

		L.control.zoom({ position: 'bottomright' }).addTo(map);

		L.tileLayer(TILE_URL, {
			attribution: TILE_ATTR,
			subdomains: 'abcd',
			maxZoom: 19,
		}).addTo(map);

		var zonesLayer = L.featureGroup().addTo(map);
		var marker = null;
		var busy = false;
		var zones = Array.isArray(cfg.zones) ? cfg.zones : [];

		function buildLegend() {
			if (!legendList) return;
			legendList.innerHTML = '';
			zones.forEach(function (z) {
				var li = document.createElement('li');
				li.className = 'cl-checker__legend-item';
				li.innerHTML =
					'<span class="cl-checker__swatch" style="background:' +
					(z.color || '#F0B429') +
					'"></span>' +
					'<span class="cl-checker__legend-name"></span>' +
					'<span class="cl-checker__legend-price"></span>';
				li.querySelector('.cl-checker__legend-name').textContent = z.name || z.id || '';
				li.querySelector('.cl-checker__legend-price').textContent = formatPrice(z);
				legendList.appendChild(li);
			});
		}

		function drawZones() {
			zonesLayer.clearLayers();
			zones.forEach(function (z, idx) {
				if (!z.geojson) return;
				var layer = L.geoJSON(z.geojson, {
					style: function () {
						return {
							color: z.color || '#F0B429',
							weight: 1.5,
							opacity: 0.95,
							fillColor: z.color || '#F0B429',
							fillOpacity: 0.22,
							className: 'cl-checker-zone-path',
						};
					},
					onEachFeature: function (feature, lyr) {
						var price = formatPrice(z);
						var label = (z.name || '') + (price ? ' · ' + price : '');
						if (label) {
							lyr.bindTooltip(label, {
								sticky: true,
								opacity: 0.95,
								className: 'cl-checker-tooltip',
							});
						}
						lyr.on('click', function (e) {
							if (e && e.latlng) {
								runCheck({ lat: e.latlng.lat, lng: e.latlng.lng });
							}
						});
					},
				});
				layer.eachLayer(function (path) {
					if (path._path) {
						path._path.style.animationDelay = idx * 0.12 + 's';
					}
				});
				zonesLayer.addLayer(layer);
			});

			if (zones.length && zonesLayer.getLayers().length) {
				try {
					map.fitBounds(zonesLayer.getBounds(), { padding: [48, 48], maxZoom: 13 });
				} catch (e) {
					/* ignore empty */
				}
			}
		}

		function setMarker(lat, lng, ok) {
			if (marker) {
				map.removeLayer(marker);
			}
			marker = L.marker([lat, lng], { icon: PinIcon(!!ok), keyboard: false });
			marker.addTo(map);
			map.panTo([lat, lng], { animate: true, duration: 0.55 });
		}

		function showResult(data) {
			resultEl.hidden = false;
			resultEl.classList.remove('is-visible', 'is-yes', 'is-no');
			void resultEl.offsetWidth;

			var covered = !!(data && data.covered);
			resultEl.classList.add(covered ? 'is-yes' : 'is-no');

			var title = covered
				? data.message || (cfg.messages && cfg.messages.success) || ''
				: (data && data.message) || (cfg.messages && cfg.messages.fail) || '';

			var meta = '';
			if (covered && data.zone) {
				// El nombre de la zona ya va encima del titular (kicker).
				if (data.zone.schedule) {
					meta +=
						'<p class="cl-checker__result-meta">' +
						escapeHtml(data.zone.schedule) +
						'</p>';
				}
				if (data.zone.free_note) {
					meta +=
						'<p class="cl-checker__result-free">' +
						escapeHtml(data.zone.free_note) +
						'</p>';
				}
			} else if (!covered && data && data.cta) {
				meta = '<p class="cl-checker__result-cta">' + escapeHtml(data.cta) + '</p>';
			}

			resultEl.innerHTML =
				(covered && data.zone
					? '<p class="cl-checker__result-kicker">' + escapeHtml(data.zone.name) + '</p>'
					: '') +
				'<p class="cl-checker__result-title">' +
				escapeHtml(title) +
				'</p>' +
				meta;

			requestAnimationFrame(function () {
				resultEl.classList.add('is-visible');
				root.classList.add('is-result');
			});
			// Aviso para extensiones: resultado pintado en resultEl.
			root.dispatchEvent(new CustomEvent('cl:result', { bubbles: true, detail: { data: data || {}, resultEl: resultEl } }));
		}

		function showError(msg) {
			showResult({
				covered: false,
				message: msg || (cfg.messages && cfg.messages.error) || 'Error',
				cta: '',
			});
		}

		function setBusy(on) {
			busy = !!on;
			form.classList.toggle('is-busy', busy);
			input.disabled = busy;
		}

		function runCheck(payload) {
			if (busy) return;
			setBusy(true);
			resultEl.classList.remove('is-visible');

			var body = { source: 'checker' };
			if (payload.address) body.address = payload.address;
			if (typeof payload.lat === 'number' && typeof payload.lng === 'number') {
				body.lat = payload.lat;
				body.lng = payload.lng;
			}

			fetch((cfg.restUrl || '').replace(/\/$/, '') + '/check', {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					Accept: 'application/json',
					'X-WP-Nonce': cfg.nonce || '',
				},
				body: JSON.stringify(body),
			})
				.then(function (res) {
					return res.json().then(function (json) {
						return { ok: res.ok, status: res.status, json: json };
					});
				})
				.then(function (pack) {
					setBusy(false);
					if (!pack.ok) {
						var msg =
							(pack.json && pack.json.message) ||
							(cfg.messages && cfg.messages.error) ||
							'Error';
						showError(msg);
						return;
					}
					var data = pack.json;
					if (typeof data.lat === 'number' && typeof data.lng === 'number') {
						setMarker(data.lat, data.lng, data.covered);
					}
					showResult(data);
					if (data.label && payload.address) {
						input.value = payload.address;
					}
				})
				.catch(function () {
					setBusy(false);
					showError((cfg.messages && cfg.messages.error) || 'Error');
				});
		}

		form.addEventListener('submit', function (e) {
			e.preventDefault();
			var q = (input.value || '').trim();
			if (!q) {
				showError((cfg.messages && cfg.messages.empty) || '');
				return;
			}
			runCheck({ address: q });
		});

		map.on('click', function (e) {
			if (!e || !e.latlng) return;
			runCheck({ lat: e.latlng.lat, lng: e.latlng.lng });
		});

		if (locateBtn) {
			locateBtn.addEventListener('click', function () {
				if (!navigator.geolocation) {
					showError((cfg.messages && cfg.messages.geoUnavailable) || '');
					return;
				}
				setBusy(true);
				navigator.geolocation.getCurrentPosition(
					function (pos) {
						setBusy(false);
						runCheck({
							lat: pos.coords.latitude,
							lng: pos.coords.longitude,
						});
					},
					function () {
						setBusy(false);
						showError((cfg.messages && cfg.messages.geoDenied) || '');
					},
					{ enableHighAccuracy: true, timeout: 10000, maximumAge: 30000 }
				);
			});
		}

		buildLegend();
		drawZones();

		setTimeout(function () {
			map.invalidateSize();
		}, 120);
		window.addEventListener('resize', function () {
			map.invalidateSize();
		});
	}

	function boot() {
		var nodes = document.querySelectorAll('[data-cl-checker]');
		if (!nodes.length) return;
		nodes.forEach(initOne);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
