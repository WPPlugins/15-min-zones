/**
 * 15 Min Zones — Ajustes: probar conexión ORS.
 */
(function () {
  "use strict";

  var cfg = window.CoberturaLocalSettings || {};
  var btn = document.getElementById("cobertura-local-test-ors");
  var msg = document.getElementById("cobertura-local-test-ors-msg");
  var statusEl = document.getElementById("cobertura-local-ors-status");

  function setMsg(text, isError) {
    if (!msg) {
      return;
    }
    msg.textContent = text || "";
    msg.classList.toggle("is-error", !!isError);
    msg.classList.toggle("is-ok", !isError && !!text);
  }

  function applyStatus(status) {
    if (!statusEl || !status) {
      return;
    }
    statusEl.setAttribute("data-code", status.code || "");
    statusEl.className =
      "cobertura-local-ors-status cobertura-local-ors-status--" +
      (status.code || "ready");
    var label = statusEl.querySelector(".cobertura-local-ors-status__label");
    var detail = statusEl.querySelector(".cobertura-local-ors-status__detail");
    if (label) {
      label.textContent = status.label || "";
    }
    if (detail) {
      detail.textContent = status.detail || "";
    }
  }

  if (!btn) {
    return;
  }

  btn.addEventListener("click", function () {
    btn.disabled = true;
    setMsg((cfg.i18n && cfg.i18n.testing) || "…", false);

    var body = new FormData();
    body.append("action", "cobertura_local_test_ors");
    body.append("nonce", cfg.nonce || "");

    fetch(cfg.ajaxUrl || (window.ajaxurl || ""), {
      method: "POST",
      credentials: "same-origin",
      body: body,
    })
      .then(function (r) {
        return r.json();
      })
      .then(function (payload) {
        btn.disabled = false;
        if (!payload || !payload.success) {
          var err =
            (payload && payload.data && payload.data.message) ||
            (cfg.i18n && cfg.i18n.error) ||
            "";
          setMsg(err, true);
          if (payload && payload.data && payload.data.status) {
            applyStatus(payload.data.status);
          }
          return;
        }
        var data = payload.data || {};
        setMsg(data.message || "", false);
        if (data.status) {
          applyStatus(data.status);
        }
      })
      .catch(function () {
        btn.disabled = false;
        setMsg((cfg.i18n && cfg.i18n.error) || "", true);
      });
  });
})();
