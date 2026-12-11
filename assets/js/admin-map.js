(function () {
  "use strict";

  var cfg = window.CoberturaLocalAdmin || {};
  var mapEl = document.getElementById("cobertura-local-map");
  var geoInput = document.getElementById("cobertura-local-geojson");
  var isoInput = document.getElementById("cobertura-local-isochrone");
  var hint = document.getElementById("cobertura-local-map-hint");
  var form = document.getElementById("cobertura-local-form");
  var latInput = document.getElementById("iso_lat");
  var lngInput = document.getElementById("iso_lng");
  var minutesInput = document.getElementById("iso_minutes");
  var profileInput = document.getElementById("iso_profile");
  var genBtn = document.getElementById("cobertura-local-generate-iso");
  var statusEl = document.getElementById("cobertura-local-iso-status");
  var nameInput = document.getElementById("zone_name");

  if (!mapEl || typeof L === "undefined") {
    return;
  }

  var map = L.map(mapEl).setView(
    [cfg.defaultLat || 40.4168, cfg.defaultLng || -3.7038],
    cfg.defaultZoom || 12
  );

  // Esri (sin clave), igual que checker/checkout/demanda pero en claro.
  L.tileLayer(
    "https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Light_Gray_Base/MapServer/tile/{z}/{y}/{x}",
    {
      attribution:
        'Tiles &copy; Esri | &copy; <a href="https://openrouteservice.org/">openrouteservice</a> by HeiGIT | Data from <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
      maxZoom: 16,
    }
  ).addTo(map);

  var drawnItems = new L.FeatureGroup();
  map.addLayer(drawnItems);

  var originMarker = null;

  var drawControl = new L.Control.Draw({
    draw: {
      polygon: {
        allowIntersection: false,
        showArea: true,
        shapeOptions: { color: "#0f6e56" },
      },
      polyline: false,
      rectangle: false,
      circle: false,
      circlemarker: false,
      marker: false,
    },
    edit: {
      featureGroup: drawnItems,
      remove: true,
    },
  });
  map.addControl(drawControl);

  function setStatus(msg, isError) {
    if (!statusEl) {
      return;
    }
    statusEl.textContent = msg || "";
    statusEl.className =
      "cobertura-local-iso-status" + (isError ? " is-error" : msg ? " is-ok" : "");
  }

  function setOrigin(lat, lng, pan) {
    lat = parseFloat(lat);
    lng = parseFloat(lng);
    if (isNaN(lat) || isNaN(lng)) {
      return;
    }
    if (latInput) {
      latInput.value = String(lat);
    }
    if (lngInput) {
      lngInput.value = String(lng);
    }
    if (originMarker) {
      originMarker.setLatLng([lat, lng]);
    } else {
      originMarker = L.marker([lat, lng], {
        draggable: true,
        title: (cfg.i18n && cfg.i18n.originHint) || "Origen",
      }).addTo(map);
      originMarker.on("dragend", function () {
        var ll = originMarker.getLatLng();
        setOrigin(ll.lat, ll.lng, false);
      });
    }
    if (pan) {
      map.panTo([lat, lng]);
    }
  }

  function syncInput() {
    var layers = drawnItems.getLayers();
    if (!layers.length) {
      if (geoInput) {
        geoInput.value = "";
      }
      if (hint) {
        hint.textContent = (cfg.i18n && cfg.i18n.draw) || "";
      }
      return;
    }
    var geojson = layers[0].toGeoJSON();
    if (geoInput) {
      geoInput.value = JSON.stringify(geojson);
    }
    if (hint) {
      hint.textContent = (cfg.i18n && cfg.i18n.edit) || "";
    }
  }

  function applyGeoJSON(geojson, fit) {
    drawnItems.clearLayers();
    var layer = L.geoJSON(geojson, {
      style: { color: "#0f6e56", weight: 2, fillOpacity: 0.2 },
    });
    layer.eachLayer(function (l) {
      drawnItems.addLayer(l);
    });
    syncInput();
    if (fit) {
      var bounds = drawnItems.getBounds();
      if (bounds.isValid()) {
        map.fitBounds(bounds.pad(0.15));
      }
    }
  }

  map.on(L.Draw.Event.CREATED, function (e) {
    drawnItems.clearLayers();
    drawnItems.addLayer(e.layer);
    if (isoInput) {
      isoInput.value = "";
    }
    syncInput();
  });

  map.on(L.Draw.Event.EDITED, syncInput);
  map.on(L.Draw.Event.DELETED, function () {
    syncInput();
    if (isoInput) {
      isoInput.value = "";
    }
  });

  map.on("click", function (e) {
    setOrigin(e.latlng.lat, e.latlng.lng, false);
    if (hint) {
      hint.textContent = (cfg.i18n && cfg.i18n.originHint) || "";
    }
  });

  if (latInput && lngInput) {
    function onOriginFields() {
      if (latInput.value && lngInput.value) {
        setOrigin(latInput.value, lngInput.value, true);
      }
    }
    latInput.addEventListener("change", onOriginFields);
    lngInput.addEventListener("change", onOriginFields);
  }

  if (cfg.originLat != null && cfg.originLng != null) {
    setOrigin(cfg.originLat, cfg.originLng, false);
  }

  if (cfg.geojson) {
    try {
      applyGeoJSON(cfg.geojson, true);
    } catch (err) {
      if (hint) {
        hint.textContent = (cfg.i18n && cfg.i18n.draw) || "";
      }
    }
  } else if (hint) {
    hint.textContent = (cfg.i18n && cfg.i18n.draw) || "";
  }

  if (genBtn) {
    genBtn.addEventListener("click", function () {
      var lat = latInput ? parseFloat(latInput.value) : NaN;
      var lng = lngInput ? parseFloat(lngInput.value) : NaN;
      if (isNaN(lat) || isNaN(lng)) {
        setStatus((cfg.i18n && cfg.i18n.needOrigin) || "", true);
        return;
      }

      var minutes = minutesInput ? parseInt(minutesInput.value, 10) : 15;
      var profile = profileInput ? profileInput.value : "cycling-regular";

      genBtn.disabled = true;
      setStatus((cfg.i18n && cfg.i18n.generating) || "…", false);

      var body = new FormData();
      body.append("action", "cobertura_local_generate_isochrone");
      body.append("nonce", cfg.nonce || "");
      body.append("lat", String(lat));
      body.append("lng", String(lng));
      body.append("minutes", String(minutes));
      body.append("profile", profile);

      fetch(cfg.ajaxUrl || ajaxurl, {
        method: "POST",
        credentials: "same-origin",
        body: body,
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (payload) {
          genBtn.disabled = false;
          if (!payload || !payload.success) {
            var msg =
              (payload && payload.data && payload.data.message) ||
              (cfg.i18n && cfg.i18n.error) ||
              "";
            setStatus(msg, true);
            return;
          }

          var data = payload.data || {};
          applyGeoJSON(data.geojson, true);
          setOrigin(lat, lng, false);

          if (isoInput) {
            isoInput.value = JSON.stringify(data.meta || {});
          }

          if (
            nameInput &&
            data.geojson &&
            data.geojson.properties &&
            data.geojson.properties.name
          ) {
            var current = (nameInput.value || "").trim();
            if (
              !current ||
              current === "Reparto local" ||
              /min/.test(current) ||
              /aproximada/i.test(current)
            ) {
              nameInput.value = data.geojson.properties.name;
            }
          }

          if (data.approximate) {
            setStatus(
              (cfg.i18n && cfg.i18n.generatedApprox) || data.message || "",
              false
            );
          } else {
            setStatus(
              (cfg.i18n && cfg.i18n.generated) || data.message || "",
              false
            );
          }
        })
        .catch(function () {
          genBtn.disabled = false;
          setStatus((cfg.i18n && cfg.i18n.error) || "", true);
        });
    });
  }

  if (form) {
    form.addEventListener("submit", function () {
      syncInput();
    });
  }

  setTimeout(function () {
    map.invalidateSize();
  }, 100);
})();
