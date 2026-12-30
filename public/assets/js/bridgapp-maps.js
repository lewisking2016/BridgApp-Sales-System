/* BridgApp Maps Engine — Google Maps (when key configured) + Leaflet/OSM fallback
 * Supports:
 *  - BridgAppMap.capturePicker(opts): fetch GPS, reverse-geocode address, render live pin
 *  - BridgAppMap.showPins(elId, pins, connectLine): plot 1+ pins with optional polyline route
 */
(function () {
  "use strict";

  const NAIROBI = { lat: -1.286389, lng: 36.817223 };
  const isGoogle = () => window.BA_MAP_PROVIDER === "google" && window.google && window.google.maps;
  const isOsm = () => typeof window.L !== "undefined";

  function reverseGeocode(lat, lng, cb) {
    if (isGoogle()) {
      const geocoder = new google.maps.Geocoder();
      geocoder.geocode({ location: { lat, lng } }, (results, status) => {
        if (status === "OK" && results && results[0]) {
          cb(results[0].formatted_address);
        } else {
          cb(`${lat.toFixed(5)}, ${lng.toFixed(5)}`);
        }
      });
      return;
    }
    fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${encodeURIComponent(lat)}&lon=${encodeURIComponent(lng)}`)
      .then((r) => (r.ok ? r.json() : null))
      .then((data) => {
        if (data && data.display_name) cb(data.display_name);
        else cb(`${lat.toFixed(5)}, ${lng.toFixed(5)}`);
      })
      .catch(() => cb(`${lat.toFixed(5)}, ${lng.toFixed(5)}`));
  }

  function showPins(elId, pins, connectLine) {
    const el = document.getElementById(elId);
    if (!el) return null;
    const valid = (pins || []).filter((p) => Number.isFinite(Number(p.lat)) && Number.isFinite(Number(p.lng)));
    const center = valid.length ? { lat: Number(valid[0].lat), lng: Number(valid[0].lng) } : NAIROBI;

    if (isGoogle()) {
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
        new google.maps.Polyline({ path, map, strokeColor: "#1d70b8", strokeOpacity: 0.85, strokeWeight: 3 });
      }
      if (valid.length > 1) map.fitBounds(bounds, 40);
      return map;
    }

    if (isOsm()) {
      if (el._baLeafletMap) {
        el._baLeafletMap.remove();
      }
      const map = L.map(el).setView([center.lat, center.lng], valid.length === 1 ? 16 : 13);
      L.tileLayer("https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png", {
        maxZoom: 19,
        attribution: "© OpenStreetMap",
      }).addTo(map);

      const latlngs = [];
      const colorMap = {
        clock_in: "#1d70b8",
        clock_out: "#b53822",
        lead: "#08b37f",
        visit: "#167a4e",
        warn: "#9e650d",
      };
      valid.forEach((p) => {
        const ll = [Number(p.lat), Number(p.lng)];
        latlngs.push(ll);
        const fill = colorMap[p.kind] || "#1d70b8";
        const marker = L.circleMarker(ll, {
          radius: 9,
          color: "#15212b",
          weight: 2,
          fillColor: fill,
          fillOpacity: 0.92,
        }).addTo(map);
        if (p.label || p.sub) {
          marker.bindPopup(`<strong>${escapeHtml(p.label || "")}</strong>${p.sub ? `<br><span style="color:#4c6173;font-size:12px;">${escapeHtml(p.sub)}</span>` : ""}`);
        }
      });
      if (connectLine && latlngs.length > 1) {
        L.polyline(latlngs, { color: "#1d70b8", weight: 3, opacity: 0.85 }).addTo(map);
      }
      if (latlngs.length > 1) {
        map.fitBounds(L.latLngBounds(latlngs), { padding: [28, 28] });
      }
      setTimeout(() => map.invalidateSize(), 150);
      el._baLeafletMap = map;
      return map;
    }

    el.innerHTML = `<div style="display:grid;place-items:center;height:100%;font-size:12.5px;color:var(--text-muted);padding:12px;text-align:center;">Map library offline. Coords: ${escapeHtml(valid.map((p) => `${p.lat}, ${p.lng}`).join(" | "))}</div>`;
    return null;
  }

  function escapeHtml(str) {
    return String(str).replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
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
        statusEl.textContent = `GPS locked: ${lat.toFixed(5)}, ${lng.toFixed(5)}${acc !== null ? ` (±${Math.round(acc)}m)` : ""} · Resolving nearest place…`;
      }
      if (mapId) {
        showPins(mapId, [{ lat, lng, label, kind: opts.kind || "lead" }], false);
      }
      reverseGeocode(lat, lng, (addr) => {
        if (addrEl) addrEl.value = addr;
        if (statusEl) {
          statusEl.textContent = `📍 ${addr}${acc !== null ? ` (±${Math.round(acc)}m)` : ""}`;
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
          if (statusEl) statusEl.textContent = "Location permission denied. Enable GPS / Location in your browser and tap Fetch Location again.";
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
      );
    }

    // If coords are already present (e.g. edit form), show them immediately
    if (latEl && lngEl && latEl.value && lngEl.value) {
      updatePin(parseFloat(latEl.value), parseFloat(lngEl.value), null);
    } else if (opts.autoFetch !== false) {
      fetchNow();
    }

    return { fetchNow, updatePin };
  }

  window.BridgAppMap = { showPins, capturePicker, reverseGeocode };
})();
