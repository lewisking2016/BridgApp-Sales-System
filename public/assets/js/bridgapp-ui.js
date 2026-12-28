/* BridgApp CRM — Active PHP UI behaviors (vanilla JS, zero deps)
 * Includes Mandela MobileNav clone: floating pill dock + 2-col module sheet + sub-page drill-down
 */
(function () {
  "use strict";

  const THEME_KEY = "bridgapp_theme";
  const VIEW_KEY = "bridgapp_view";

  function applyTheme(theme) {
    const isDark = theme === "dark";
    document.documentElement.classList.toggle("dark", isDark);
    document.querySelectorAll("[data-theme-toggle]").forEach((btn) => {
      btn.setAttribute("aria-pressed", String(isDark));
      const label = btn.querySelector("[data-theme-label]");
      if (label) label.textContent = isDark ? "Light" : "Dark";
    });
  }

  function initTheme() {
    let saved = null;
    try { saved = localStorage.getItem(THEME_KEY); } catch (_) {}
    if (!saved && window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches) {
      saved = "dark";
    }
    applyTheme(saved === "dark" ? "dark" : "light");

    document.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-theme-toggle]");
      if (!btn) return;
      const next = document.documentElement.classList.contains("dark") ? "light" : "dark";
      try { localStorage.setItem(THEME_KEY, next); } catch (_) {}
      applyTheme(next);
    });
  }

  function applyView(mode) {
    const m = mode === "list" ? "list" : "cards";
    const main = document.querySelector("main[data-view]");
    if (main) main.setAttribute("data-view", m);
    document.querySelectorAll("[data-view-btn]").forEach((b) => {
      const active = b.getAttribute("data-view-btn") === m;
      b.classList.toggle("is-active", active);
      b.setAttribute("aria-pressed", String(active));
    });
  }

  function initViewToggle() {
    let saved = "cards";
    try { saved = localStorage.getItem(VIEW_KEY) || "cards"; } catch (_) {}
    applyView(saved);

    document.addEventListener("click", (e) => {
      const btn = e.target.closest("[data-view-btn]");
      if (!btn) return;
      const mode = btn.getAttribute("data-view-btn");
      try { localStorage.setItem(VIEW_KEY, mode); } catch (_) {}
      applyView(mode);
    });
  }

  /* Mandela MobileNav clone: slide-up 2-column Menu sheet + sub-page drill-down */
  function initMobileSheet() {
    const moreBtn = document.querySelector("[data-sheet-toggle]");
    const sheet = document.querySelector("[data-mobile-sheet]");
    const backdrop = document.querySelector("[data-mobile-backdrop]");
    if (!moreBtn || !sheet || !backdrop) return;

    const closeBtn = sheet.querySelector("[data-sheet-close]");
    const backBtn = sheet.querySelector("[data-sheet-back]");
    const titleWrap = sheet.querySelector("[data-sheet-title-wrap]");
    const gridView = sheet.querySelector("[data-sheet-grid]");
    const subViews = sheet.querySelectorAll("[data-sheet-sub]");
    const backLabel = sheet.querySelector("[data-sheet-back-label]");

    function showGrid() {
      subViews.forEach((el) => { el.hidden = true; });
      if (gridView) gridView.hidden = false;
      if (backBtn) backBtn.hidden = true;
      if (titleWrap) titleWrap.hidden = false;
    }

    function openSheet() {
      showGrid();
      sheet.hidden = false;
      backdrop.hidden = false;
      moreBtn.setAttribute("aria-expanded", "true");
      moreBtn.classList.add("is-active");
      document.body.style.overflow = "hidden";
      if (closeBtn) closeBtn.focus();
    }

    function closeSheet() {
      sheet.hidden = true;
      backdrop.hidden = true;
      moreBtn.setAttribute("aria-expanded", "false");
      if (!moreBtn.dataset.moreCurrent) moreBtn.classList.remove("is-active");
      document.body.style.overflow = "";
      moreBtn.focus();
    }

    moreBtn.addEventListener("click", () => {
      if (sheet.hidden) openSheet();
      else closeSheet();
    });
    backdrop.addEventListener("click", closeSheet);
    if (closeBtn) closeBtn.addEventListener("click", closeSheet);
    if (backBtn) backBtn.addEventListener("click", showGrid);

    sheet.addEventListener("click", (e) => {
      const drill = e.target.closest("[data-open-sub]");
      if (!drill) return;
      const key = drill.getAttribute("data-open-sub");
      const name = drill.getAttribute("data-sub-label") || key;
      const target = sheet.querySelector(`[data-sheet-sub="${key}"]`);
      if (!target) return;
      if (gridView) gridView.hidden = true;
      subViews.forEach((el) => { el.hidden = true; });
      target.hidden = false;
      if (backLabel) backLabel.textContent = name;
      if (backBtn) backBtn.hidden = false;
      if (titleWrap) titleWrap.hidden = true;
    });

    window.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !sheet.hidden) {
        if (backBtn && !backBtn.hidden) showGrid();
        else closeSheet();
      }
    });
  }

  /* Shared filtered picker logic (Lead & Rep pickers) */
  function initFilteredPickers() {
    document.querySelectorAll("[data-filtered-picker]").forEach((wrap) => {
      const select = wrap.querySelector("select[data-picker-target]");
      const filters = wrap.querySelectorAll("[data-picker-filter]");
      const search = wrap.querySelector("[data-picker-search]");
      if (!select) return;

      const allOptions = Array.from(select.querySelectorAll("option")).map((opt) => ({
        value: opt.value,
        text: opt.textContent,
        attrs: Object.assign({}, opt.dataset),
        isPlaceholder: opt.value === "",
      }));

      function refresh() {
        const criteria = {};
        filters.forEach((f) => {
          if (f.value) criteria[f.getAttribute("data-picker-filter")] = f.value;
        });
        const q = (search && search.value || "").trim().toLowerCase();
        const prev = select.value;

        select.innerHTML = "";
        allOptions.forEach((o) => {
          if (o.isPlaceholder) {
            const el = document.createElement("option");
            el.value = "";
            el.textContent = o.text;
            select.appendChild(el);
            return;
          }
          for (const k in criteria) {
            if ((o.attrs[k] || "") !== criteria[k]) return;
          }
          if (q && !o.text.toLowerCase().includes(q)) return;
          const el = document.createElement("option");
          el.value = o.value;
          el.textContent = o.text;
          Object.keys(o.attrs).forEach((k) => { el.dataset[k] = o.attrs[k]; });
          if (o.value === prev) el.selected = true;
          select.appendChild(el);
        });
      }

      filters.forEach((f) => f.addEventListener("change", refresh));
      if (search) search.addEventListener("input", refresh);
    });
  }

  /* Global GPS capture helper (records lat, lng, and accuracy in metres) */
  window.BridgAppGPS = function (options) {
    const opts = options || {};
    const statusEl = opts.statusEl ? document.querySelector(opts.statusEl) : null;
    const latEl = opts.latEl ? document.querySelector(opts.latEl) : null;
    const lngEl = opts.lngEl ? document.querySelector(opts.lngEl) : null;
    const accEl = opts.accEl ? document.querySelector(opts.accEl) : null;

    if (!navigator.geolocation) {
      if (statusEl) statusEl.textContent = "Location unavailable in this browser (recorded as No location proof).";
      return;
    }

    if (statusEl) statusEl.textContent = "Capturing GPS location…";
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        const lat = pos.coords.latitude.toFixed(7);
        const lng = pos.coords.longitude.toFixed(7);
        const acc = Math.round(pos.coords.accuracy || 0);
        if (latEl) latEl.value = lat;
        if (lngEl) lngEl.value = lng;
        if (accEl) accEl.value = String(acc);
        if (statusEl) statusEl.textContent = `GPS captured (±${acc}m)`;
      },
      () => {
        if (statusEl) statusEl.textContent = "Location permission denied (recorded as No location proof).";
      },
      { enableHighAccuracy: true, timeout: 12000, maximumAge: 0 }
    );
  };

  document.addEventListener("DOMContentLoaded", () => {
    initTheme();
    initViewToggle();
    initMobileSheet();
    initFilteredPickers();
  });
})();
