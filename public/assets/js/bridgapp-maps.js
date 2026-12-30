/* BridgApp Google Maps Engine — 100% Google Maps (JS API when key is set, Google Maps embed preview before key)
 * Supports:
 *  - BridgAppMap.capturePicker(opts): fetch GPS, resolve address via Google Geocoder, render Google Map pin
 *  - BridgAppMap.showPins(elId, pins, connectLine): plot 1+ Google Maps pins with optional route polyline
 */
(function () {
  "use strict";

  const NAIROBI = { lat: -1.286389, lng: 36.817223 };
  const hasGoogleJS = () => window.BA_GMAPS_KEY_SET && window.google && window.google.maps;

  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  }

  function renderGoogleEmbed(el, lat, lng) {
    const src = `https://maps.google.com/maps?q=${encodeURIComponent(lat + "," + lng)}&z=16&output=embed`;
    el.innerHTML = `<iframe title="Google Maps pin" src="${src}" style="border:0;width:100%;height:100%;display:block;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>`;
  }

  function reverseGeocode(lat, lng, cb) {
    if (!hasGoogleJS()) {
      cb(`${lat.toFixed(5)}, ${lng.toFixed(5)}`);
      return;
    }
    const geocoder = new google.maps.Geocoder();
    geocoder.geocode({ location: { lat, lng } }, (results, status) => {
      if (status === "OK" && results && results[0]) {
        cb(results[0].formatted_address);
      } else {
        cb(`${lat.toFixed(5)}, ${lng.toFixed(5)}`);
      }
    });
  }

  function showPins(elId, pins, connectLine) {
    const el = document.getElementById(elId);
    if (!el) return null;
    const valid = (pins || []).filter((p) => Number.isFinite(Number(p.lat)) && Number.isFinite(Number(p.lng)));
    const center = valid.length ? { lat: Number(valid[0].lat), lng: Number(valid[0].lng) } : NAIROBI;

    if (hasGoogleJS()) {
      const map = new google.maps.Map(el, {
        center,
        zoom: valid.length === 1 ? 16 : 13,
        mapTypeControl: false,
        streetViewControl: false,
      });
      const bounds = new google.maps.LatLngBounds();
      const path = [];
      valid.forEach((p) => {
        const pos = { lat: Number(p.lat), lng: Number(p.lng) };
        path.push(pos);
        bounds.extend(pos);
        const marker = new google.maps.Marker({
          position: pos,
          map,
          title: p.label || "",
          label: p.badge ? String(p.badge) : undefined,
        });
        if (p.label || p.sub) {
          const info = new google.maps.InfoWindow({
            content: `<div style="font-family:Inter,sans-serif;font-size:12.5px;"><strong>${escapeHtml(p.label || "")}</strong>${p.sub ? `<div style="color:#4c6173;margin-top:2px;">${escapeHtml(p.sub)}</div>` : ""}</div>`,
          });
          marker.addListener("click", () => info.open(map, marker));
        }
      });
      if (connectLine && path.length > 1) {
        new google.maps.Polyline({ path, map, strokeColor: "#1d70b8", strokeOpacity: 0.9, strokeWeight: 3 });
      }
      if (valid.length > 1) map.fitBounds(bounds, 40);
      return map;
    }

    // No API key yet: render official Google Maps embed iframe centered on the latest pin
    if (valid.length === 1) {
      renderGoogleEmbed(el, Number(valid[0].lat), Number(valid[0].lng));
    } else if (valid.length > 1) {
      const last = valid[valid.length - 1];
      renderGoogleEmbed(el, Number(last.lat), Number(last.lng));
    } else {
      el.innerHTML = `<div style="display:grid;place-items:center;height:100%;padding:16px;text-align:center;font-size:13px;color:var(--text-muted);">Add your <strong>Google Maps API Key</strong> in <a href="/settings/index.php" style="margin:0 4px;">Settings</a> to enable interactive multi-pin trails &amp; automatic street names.</div>`;
    }
    return null;
  }

  function capturePicker(opts) {
    const mapId = opts.mapId;
    const latEl = opts.latEl ? document.querySelector(opts.latEl) : null;
    const lngEl = opts.lngEl ? document.querySelector(opts.lngEl) : null;
    const accEl = opts.accEl ? document.querySelector(opts.accEl) : null;
    const addrEl = opts.addrEl ? document.querySelector(opts.addrEl) : null;
    const statusEl = opts.statusEl ? document.querySelector(opts.statusEl) : null;
    const submitBtn = opts.submitBtn ? document.querySelector(opts.submitBtn) : null;
    const label = opts.label || "Current Location";

    function updatePin(lat, lng, acc) {
      if (latEl) latEl.value = lat.toFixed(7);
      if (lngEl) lngEl.value = lng.toFixed(7);
      if (accEl && acc !== null) accEl.value = String(Math.round(acc));
      if (submitBtn) submitBtn.disabled = false;

      if (statusEl) {
        const lowAcc = acc !== null && acc > 500;
        statusEl.textContent = `GPS locked: ${lat.toFixed(5)}, ${lng.toFixed(5)}${acc !== null ? ` (±${Math.round(acc)}m)` : ""}${lowAcc ? " — Low accuracy (typical on laptops without GPS; use your phone for field pins)." : ""}`;
      }
      if (mapId) {
        showPins(mapId, [{ lat, lng, label, kind: opts.kind || "lead" }], false);
      }
      reverseGeocode(lat, lng, (addr) => {
        if (addrEl && (hasGoogleJS() || !addrEl.value)) addrEl.value = addr;
        if (statusEl && hasGoogleJS()) {
          statusEl.textContent = `Google Maps: ${addr}${acc !== null ? ` (±${Math.round(acc)}m)` : ""}`;
        }
      });
    }

    function fetchNow() {
      if (!navigator.geolocation) {
        if (statusEl) statusEl.textContent = "GPS is not supported by this browser. Location is required.";
        return;
      }
      if (statusEl) statusEl.textContent = "Fetching live GPS location…";
      navigator.geolocation.getCurrentPosition(
        (pos) => updatePin(pos.coords.latitude, pos.coords.longitude, pos.coords.accuracy || 0),
        () => {
          if (statusEl) statusEl.textContent = "Location permission denied. Enable GPS in your browser and tap Fetch Location again.";
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
      );
    }

    if (latEl && lngEl && latEl.value && lngEl.value) {
      updatePin(parseFloat(latEl.value), parseFloat(lngEl.value), null);
    } else if (opts.autoFetch !== false) {
      fetchNow();
    }

    return { fetchNow, updatePin };
  }

  window.BridgAppMap = { showPins, capturePicker, reverseGeocode };
})();
