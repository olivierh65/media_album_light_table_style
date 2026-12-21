/**
 * @file
 * Dynamic column count control for the media light table.
 *
 * Album grids are auto-fill grids: the browser computes the number of
 * columns from the available width (the device standard display). The
 * control lets the user ask for fewer columns (bigger thumbnails) but never
 * more than that standard count. The responsive behaviour is kept on
 * resize: each grid is clamped to its own standard count.
 */

(function (Drupal, drupalSettings, once) {
  "use strict";

  // Minimum width of a media item, in pixels. The base value is read from
  // the --mlt-item-min custom property set on the light table container
  // (see media-light-table.css); these are only fallbacks.
  const DEFAULT_MIN_ITEM = 190;
  const DEFAULT_THUMB_HEIGHT = 150;
  // Matches the largest derivative offered by default ("large", 480px):
  // beyond that the image would only be upscaled.
  const MAX_THUMB_HEIGHT = 480;

  const gridSelector =
    "." +
    (drupalSettings?.dragtool?.lightTable?.gridContainer ??
      "media-light-table-album-container");

  // Initialized controls, keyed by element, with their refresh function.
  const controls = new WeakMap();

  Drupal.behaviors.mediaLightTableColumns = {
    attach(context) {
      once(
        "media-light-table-columns",
        ".media-light-table-columns-control",
        context,
      ).forEach((control) => {
        controls.set(control, initControl(control));
      });

      // The light table can be refreshed by AJAX (new grids, replaced
      // groups): mount the new action bars and refresh every control
      // already initialized on the page.
      document
        .querySelectorAll(".media-light-table-columns-control")
        .forEach((control) => {
          mountActionBars(control);
          controls.get(control)?.update();
        });
    },
  };

  /**
   * Moves the group action forms into the toolbar actions zone.
   *
   * The forms are rendered inside each group (or once for global actions);
   * moving the whole form keeps every input associated with it while giving
   * the toolbar its two zones. Idempotent, so it is safe to call again after
   * an AJAX refresh.
   *
   * @param {Element} control
   *   The toolbar element.
   */
  function mountActionBars(control) {
    const zone = control.querySelector(
      ".media-light-table-columns-control__actions",
    );
    if (!zone) {
      return;
    }
    const root = control.closest("[data-view-id]") || control.ownerDocument;
    root
      .querySelectorAll(".media-light-table-group-commandes")
      .forEach((form) => {
        if (form.parentElement !== zone) {
          zone.appendChild(form);
        }
      });
  }

  /**
   * Initializes one column control.
   *
   * @param {Element} control
   *   The control container.
   *
   * @return {{update: Function}}
   *   The control API.
   */
  function initControl(control) {
    const root =
      control.closest("[data-view-id]") || control.ownerDocument.documentElement;
    const valueEl = control.querySelector(".media-light-table-columns-value");
    const minusBtn = control.querySelector(".mlt-columns-minus");
    const plusBtn = control.querySelector(".mlt-columns-plus");
    const resetBtn = control.querySelector(".mlt-columns-reset");

    // Requested column count: null means automatic (standard display).
    let requested = null;
    // Standard column count of the widest visible grid, for the UI.
    let maxAuto = 1;
    let frame = 0;
    const widths = new WeakMap();
    const observed = new WeakSet();
    const observer =
      typeof ResizeObserver === "undefined"
        ? null
        : new ResizeObserver(onResize);

    /**
     * Visible album grids of this light table.
     */
    function visibleGrids() {
      return Array.from(root.querySelectorAll(gridSelector)).filter(
        (grid) => grid.offsetWidth > 0,
      );
    }

    /**
     * Base minimum item width, shared with CSS through --mlt-item-min.
     */
    function baseMinItem() {
      const raw = Number.parseFloat(
        getComputedStyle(root).getPropertyValue("--mlt-item-min"),
      );
      return Number.isFinite(raw) && raw > 0 ? raw : DEFAULT_MIN_ITEM;
    }

    /**
     * Content-box width of a grid (padding excluded).
     */
    function contentWidth(grid) {
      const style = getComputedStyle(grid);
      const padding =
        (Number.parseFloat(style.paddingLeft) || 0) +
        (Number.parseFloat(style.paddingRight) || 0);
      return Math.max(0, grid.clientWidth - padding);
    }

    /**
     * Column gap of a grid, in pixels.
     */
    function columnGap(grid) {
      const gap = Number.parseFloat(getComputedStyle(grid).columnGap);
      return Number.isFinite(gap) ? gap : 0;
    }

    /**
     * Standard column count of a grid: what auto-fill computes natively.
     */
    function autoColumns(grid, minItem) {
      const width = contentWidth(grid);
      if (width <= 0) {
        return 0;
      }
      const gap = columnGap(grid);
      return Math.max(1, Math.floor((width + gap) / (minItem + gap)));
    }

    /**
     * Applies the requested column count to one grid, clamped to its own
     * standard count.
     *
     * The grid-template-columns declaration is left untouched: only the
     * minimum item width changes, so auto-fill keeps handling the
     * responsive behaviour natively.
     */
    function applyGrid(grid, auto) {
      const effective = requested === null ? auto : Math.min(requested, auto);

      // Use the larger derivative and fill the frame while the thumbnails
      // are displayed bigger.
      const zoomed = effective < auto;
      grid.classList.toggle("media-light-table-grid--zoomed", zoomed);
      applyThumbnails(grid, zoomed);

      if (effective >= auto) {
        // Standard display: restore the CSS-driven auto-fill grid.
        grid.style.removeProperty("--mlt-item-min");
        grid.style.removeProperty("--mlt-thumb-height");
        return;
      }

      // Track width giving exactly "effective" columns at this width.
      // 0.5px is removed so pixel rounding never yields one column less.
      const gap = columnGap(grid);
      const track = Math.max(
        1,
        (contentWidth(grid) - (effective - 1) * gap) / effective - 0.5,
      );
      grid.style.setProperty("--mlt-item-min", track + "px");

      // Enlarge thumbnails proportionally to the column reduction.
      const height = Math.min(
        MAX_THUMB_HEIGHT,
        DEFAULT_THUMB_HEIGHT * (auto / effective),
      );
      grid.style.setProperty("--mlt-thumb-height", height.toFixed(0) + "px");
    }

    /**
     * Swaps thumbnails to the larger derivative while zoomed.
     *
     * The original source is remembered on first use so switching back to
     * the standard display restores exactly the server-rendered URL.
     * Off-screen images stay deferred by the native loading="lazy" attribute
     * of the template, even when their src is changed here.
     */
    function applyThumbnails(grid, zoomed) {
      grid.querySelectorAll("img[data-zoom-src]").forEach((img) => {
        if (!img.dataset.autoSrc) {
          img.dataset.autoSrc = img.getAttribute("src") || "";
        }
        const target = zoomed ? img.dataset.zoomSrc : img.dataset.autoSrc;
        if (target && img.getAttribute("src") !== target) {
          img.setAttribute("src", target);
        }
      });
    }

    /**
     * Recomputes the standard count and (re)applies the requested one.
     */
    function update() {
      const minItem = baseMinItem();
      maxAuto = 1;

      visibleGrids().forEach((grid) => {
        const auto = autoColumns(grid, minItem);
        if (auto < 1) {
          return;
        }
        maxAuto = Math.max(maxAuto, auto);
        applyGrid(grid, auto);
        observe(grid);
      });

      const auto = maxAuto;
      const effective =
        requested === null ? auto : Math.min(requested, auto);

      if (valueEl) {
        valueEl.textContent =
          requested === null
            ? Drupal.t("Auto (@count)", { "@count": auto })
            : effective + " / " + auto;
      }
      if (minusBtn) {
        minusBtn.disabled = effective <= 1;
      }
      if (plusBtn) {
        plusBtn.disabled = effective >= auto;
      }
      if (resetBtn) {
        resetBtn.disabled = requested === null;
      }
    }

    /**
     * Observes a grid so width changes (resize, sidebar, collapse) refresh
     * the control.
     */
    function observe(grid) {
      if (!observer || observed.has(grid)) {
        return;
      }
      observed.add(grid);
      observer.observe(grid);
    }

    /**
     * Debounces updates on the next animation frame.
     */
    function scheduleUpdate() {
      if (frame) {
        return;
      }
      frame = window.requestAnimationFrame(() => {
        frame = 0;
        update();
      });
    }

    /**
     * ResizeObserver callback: only react to width changes. Changing the
     * thumbnail height resizes grids vertically and must not loop.
     */
    function onResize(entries) {
      let changed = false;
      entries.forEach((entry) => {
        const width = Math.round(entry.contentRect.width);
        if (widths.get(entry.target) !== width) {
          widths.set(entry.target, width);
          changed = true;
        }
      });
      if (changed) {
        scheduleUpdate();
      }
    }

    /**
     * Current effective column count.
     */
    function effectiveColumns() {
      return requested === null ? maxAuto : Math.min(requested, maxAuto);
    }

    minusBtn?.addEventListener("click", () => {
      requested = Math.max(1, effectiveColumns() - 1);
      update();
    });

    plusBtn?.addEventListener("click", () => {
      requested = Math.min(maxAuto, effectiveColumns() + 1);
      update();
    });

    resetBtn?.addEventListener("click", () => {
      requested = null;
      update();
    });

    update();

    return { update };
  }
})(Drupal, drupalSettings, once);
