/**
 * 15 Min Zones — heatmap demanda sin cubrir (admin)
 * Direction: «Reparto nocturno» — Esri Dark Gray + Leaflet.heat
 */
(function () {
	'use strict';

	var TILE_URL =
		'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}';
	var TILE_ATTR =
		'Tiles &copy; Esri | &copy; <a href="https://openrouteservice.org/">openrouteservice</a> by HeiGIT | Data from <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';

	var cfg = window.CoberturaLocalDemand || null;
	if (!cfg || typeof L === 'undefined') {
		return;
	}

	var el = document.getElementById('cobertura-local-demand-map');
	if (!el) {
		return;
	}

	var center = cfg.center || { lat: 40.4168, lng: -3.7038, zoom: 11 };
	var map = L.map(el, {
		zoomControl: true,
		attributionControl: true,
		scrollWheelZoom: true,
	}).setView([center.lat, center.lng], center.zoom || 11);
	window.CoberturaLocalDemandMap = map;

	L.tileLayer(TILE_URL, {
		attribution: TILE_ATTR,
		maxZoom: 16,
		opacity: 0.95,
	}).addTo(map);

	var zones = Array.isArray(cfg.zones) ? cfg.zones : [];
	zones.forEach(function (z) {
		if (!z || !z.geojson) return;
		try {
			var layer = L.geoJSON(z.geojson, {
				// Tus zonas: solo una línea fina blanca. El color queda para la demanda.
				style: {
					color: '#ffffff',
					weight: 1.25,
					opacity: 0.6,
					fill: false,
				},
				interactive: false,
			});
			layer.addTo(map);
		} catch (e) {
			/* ignore bad geojson */
		}
	});

	var points = Array.isArray(cfg.points) ? cfg.points : [];
	var heatData = points
		.filter(function (p) {
			return p && typeof p.lat === 'number' && typeof p.lng === 'number';
		})
		.map(function (p) {
			return [p.lat, p.lng, 1.0];
		});

	var emptyEl = document.getElementById('cobertura-local-demand-empty');

	if (heatData.length && typeof L.heatLayer === 'function') {
		L.heatLayer(heatData, {
			radius: 36,
			blur: 26,
			maxZoom: 13,
			minOpacity: 0.55,
			gradient: {
				0.15: '#1a3344',
				0.35: '#3d9b8f',
				0.55: '#f0b429',
				0.75: '#e07a5f',
				1.0: '#ffd978',
			},
		}).addTo(map);

		if (emptyEl) emptyEl.hidden = true;

		try {
			var bounds = L.latLngBounds(heatData.map(function (h) {
				return [h[0], h[1]];
			}));
			if (bounds.isValid()) {
				map.fitBounds(bounds.pad(0.35), { maxZoom: 12 });
			}
		} catch (e2) {
			/* keep default center */
		}
	} else if (heatData.length) {
		// Fallback sin leaflet.heat: círculos ámbar con opacidad.
		heatData.forEach(function (h) {
			L.circleMarker([h[0], h[1]], {
				radius: 10,
				color: '#f0b429',
				weight: 1,
				fillColor: '#f0b429',
				fillOpacity: 0.35,
				opacity: 0.7,
			}).addTo(map);
		});
		if (emptyEl) emptyEl.hidden = true;
	} else if (emptyEl) {
		emptyEl.hidden = false;
	}

	setTimeout(function () {
		map.invalidateSize();
	}, 80);
})();
