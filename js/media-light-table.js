(function ($, Drupal, drupalSettings, once) {
  "use strict";

  // Sortable's multiDrag plugin clears the active selection whenever a drag
  // starts on an unselected item, even if that selection belongs to another
  // list (see dragStartGlobal in MultiDrag.js). Keep the elements that were
  // selected before the drag so they can be restored without patching the
  // vendored Sortable.js library.
  let dragSelectionSnapshot = [];

  Drupal.behaviors.sortableFlexGrid = {
    attach: function (context, settings) {
      // ========================================
      // SORTABLE - Gestion du drag & drop
      // ========================================
      if ((settings?.dragtool?.dragtool ?? "") != "sortable") {
        return;
      }
      const sortableInstances = [];
      const selectedClass =
        settings?.dragtool?.lightTable?.selectedClass ?? "selected";
      const mediaItemSelector =
        "." +
        (settings?.dragtool?.lightTable?.mediaItem ??
          "media-light-table-media-item");
      const gridContainerSelector =
        "." +
        (settings?.dragtool?.lightTable?.gridContainer ??
          "js-draggable-flexgrid");

      once(
        "sortable-flexgrid",
        gridContainerSelector,
        context,
      ).forEach(function (grid) {
        console.log("Initializing Sortable on grid:", grid);

        // Get CSS class names from settings with fallback defaults
        const thumbnailClass =
          "." + (settings?.dragtool?.lightTable?.thumbnail ?? "media-light-table-thumbnail");

        // Get group name from data attribute
        const groupClass = grid.dataset.albumGrp;

        // Check if this group is valid based on settings
        const albumGroups = settings?.dragtool?.sortable?.albumsGroup ?? [];
        const isValidGroup =
          albumGroups.length === 0 ||
          albumGroups.some((id) => groupClass === `album-group-${id}`);

        // Capture the selection before Sortable's dragStartGlobal clears it.
        // The listener runs in capture phase so the snapshot is taken before
        // Sortable handles the same pointerdown.
        grid.addEventListener(
          "pointerdown",
          function () {
            const viewRoot = grid.closest("[data-view-id]") || document;
            dragSelectionSnapshot = Array.from(
              viewRoot.querySelectorAll(
                `${mediaItemSelector}.${selectedClass}`,
              ),
            );
          },
          true,
        );

        // Initialiser Sortable sur le conteneur
        const sortable = Sortable.create(grid, {
          ...(settings?.dragtool?.sortable?.options ?? {}),
          ...(groupClass ? { group: groupClass } : {}),
          dataIdAttr: "data-id",
          // Multi-drag support for selected items
          multiDrag: true,
          avoidImplicitDeselect: true,
          selectedClass: selectedClass,
          // filter: '.zoom-icon, .media-light-table-name-field, .media-light-table-info-wrapper',
          // preventOnFilter: false,
          // Called when dragging element changes position
          onChange_: function (/**Event*/ evt) {
            // most likely why this event is used is to get the dragging element's current index
            // same properties as onEnd
            var toElement = evt.to; // Target list
            var fromElement = evt.from; // Previous list
            var oldIndex = evt.oldIndex; // Previous index within parent
            var newIndex = evt.newIndex; // New index within parent
            var itemEl = evt.item;
            var order = this.toArray();
            var albumorder = getAlbumContainersOrder(evt.from.dataset.albumGrp);
            console.log("Current order:", order);
            console.log("Album order:", albumorder);
          },
          // On utilise onStart pour le tracking d'origine (plus fiable)
          onStart: function (evt) {
            console.log("Drag Start");
            const item = evt.item;
            const thumbnailEl = item.querySelector(thumbnailClass);
            if (thumbnailEl && !thumbnailEl.dataset.origTermid) {
              thumbnailEl.dataset.origTermid = thumbnailEl.dataset.termid;
            }

            // Restore the visual selection immediately; the internal
            // multi-drag state is restored on end, once Sortable has finished
            // its drag lifecycle.
            restoreCrossGroupSelection(evt, false);
          },
          onEnd: function (evt) {
            // On utilise onEnd, mais on ajoute un log de sécurité
            console.log("Drag End Triggered!"); // Si ça ne s'affiche pas, le handler est écrasé

            updateOnEnd(evt);
          },
        });

        // onEnd dans Sortable peut être écrasé par d'autres listeners (ex: Drupal Toolbar)
        // SOLUTION RADICALE : On écoute l'événement 'end' que Sortable émet sur le DOM
        // On utilise 'true' (mode capture) pour passer devant les listeners de Drupal/Toolbar
        grid.addEventListener(
          "end",
          function (evt) {
            console.log("!!! VICTOIRE : onEnd capturé via DOM Event !!!");

            updateOnEnd(evt);
            restoreCrossGroupSelection(evt, true);
          },
          true,
        );
        // Store reference to Sortable instance on the grid element
        grid._sortableInstance = sortable;

        // Sauvegarder l'instance avec le nom du groupe
        sortableInstances.push({
          group: groupClass,
          sortable: sortable,
        });
      });

      /**
       * Restores a selection cleared by Sortable during a drag from another
       * list.
       *
       * The visual classes are restored on drag start. Sortable's internal
       * multi-drag state is restored only on drag end, because restoring it
       * during the drag would make MultiDrag move or remove those elements.
       *
       * @param {Object} evt
       *   Sortable start/end event.
       * @param {boolean} restoreInternal
       *   Whether Sortable's internal multi-drag selection must be restored.
       */
      function restoreCrossGroupSelection(evt, restoreInternal) {
        const sourceGrid = evt.from;
        const draggedItem = evt.item;

        // Same-list drags and drags of an already selected item are managed
        // by Sortable itself.
        if (
          !sourceGrid ||
          !draggedItem ||
          draggedItem.classList.contains(selectedClass)
        ) {
          dragSelectionSnapshot = [];
          return;
        }

        dragSelectionSnapshot.forEach(function (item) {
          if (!item.isConnected) return;

          const itemGrid = item.closest(gridContainerSelector);
          if (!itemGrid || itemGrid === sourceGrid) return;

          const itemSortable = itemGrid._sortableInstance;
          if (!itemSortable) return;

          if (restoreInternal) {
            // Restore Sortable's internal multi-drag selection only after the
            // drag, so MultiDrag cannot move or remove these elements.
            Sortable.utils.select(item);
          } else {
            // Clear any stale internal selection before Sortable continues
            // the drag. This is required when multiDragSortable was never set
            // (for example when items were selected through
            // Sortable.utils.select): MultiDrag would otherwise keep them in
            // multiDragElements and remove them from the DOM while dragging
            // another list.
            Sortable.utils.deselect(item);
          }

          if (!item.classList.contains(selectedClass)) {
            item.classList.add(selectedClass);
          }
        });

        if (restoreInternal) {
          dragSelectionSnapshot = [];
        }
      }

      function updateOnEnd(evt) {
        const fromTermId = evt.from.dataset.termid;
        const toTermId = evt.to.dataset.termid;


        // Logique multi-drag : SortableJS met les éléments dans evt.items
        const items =
          evt.items && evt.items.length > 0 ? evt.items : [evt.item];

        items.forEach((itemEl) => {
          const thumbnail = itemEl.querySelector(
            "." + (settings?.dragtool?.lightTable?.thumbnail ?? "media-light-table-thumbnail"),
          );
          if (!thumbnail) {
            console.warn(
              "Thumbnail element not found for item:",
              itemEl,
            );
            return;
          }
          thumbnail.dataset.termid = toTermId;

          console.log(
            "Element moved:",
            thumbnail.dataset.mediaId,
            "from termid",
            fromTermId,
            "to termid",
            toTermId,
          );
        });
      }
      /**
       * Retourne l'ordre des médias par conteneur pour un album donné
       * @param {string} groupName ex: '23'
       * @returns {Array} tableau d'objets : { album, containerId, order }
       */
      function getAlbumContainersOrder(groupName) {
        // Filtrer toutes les instances correspondant à ce groupe
        const instances = sortableInstances.filter(
          (s) => s.group === groupName,
        );

        // Construire le tableau résultat
        const result = instances.map((inst) => {
          const containerEl = inst.sortable.el; // conteneur DOM
          const containerId = containerEl.dataset.termid; // data-termid du conteneur
          const containerOldId = containerEl.dataset.origTermid; // data-termid-orig du conteneur
          const order = inst.sortable.toArray(); // IDs des médias (data-id)

          return {
            album: groupName,
            containerId: containerId,
            containerOldId: containerOldId,
            order: order,
          };
        });

        return result;
      }
    },
  };
})(jQuery, Drupal, drupalSettings, once);

// Fixed bar for group actions
(function ($, Drupal) {
  Drupal.behaviors.mediaLightTableFixedBar = {
    attach: function (context, settings) {
      // Le conteneur est configurable par vue (media_drop_manage utilise
      // "media-light-table-group", media_album_av_editor "light-table-content").
      const containerClass =
        settings?.dragtool?.lightTable?.container ?? "light-table-content";
      const content = document.querySelector("." + containerClass);
      const getBars = () =>
        document.querySelectorAll(".draggable-flexgrid__group-info-action");

      if (!getBars().length) return;

      function getBaseTop() {
        // Drupal Toolbar définit --drupal-displace-offset-top sur <html>/<body>
        // après l'initialisation de la page. On la relit à chaque calcul.
        let offset = Number.parseFloat(
          getComputedStyle(document.documentElement).getPropertyValue(
            "--drupal-displace-offset-top",
          ),
        );
        if (Number.isNaN(offset)) {
          offset = Number.parseFloat(
            getComputedStyle(document.body).getPropertyValue(
              "--drupal-displace-offset-top",
            ),
          );
        }
        return Number.isNaN(offset) ? 80 : offset;
      }

      function syncBars() {
        const bars = Array.from(getBars());
        if (!bars.length) return;

        const baseTop = getBaseTop();
        const rect = content ? content.getBoundingClientRect() : null;
        // Empiler verticalement les bandeaux ouverts pour éviter qu'ils se
        // superposent lorsqu'une sélection existe dans plusieurs groupes.
        let offset = 0;

        bars.forEach((bar) => {
          if (rect) {
            // Utiliser les coordonnées viewport (pas de scroll offset)
            // pour position: fixed, getBoundingClientRect est parfait
            bar.style.left = Math.max(0, rect.left) + "px";
            bar.style.width =
              Math.min(rect.width, window.innerWidth - Math.max(0, rect.left)) +
              "px";
            bar.style.right = "auto";
            bar.style.boxSizing = "border-box";
          }

          if (bar.classList.contains("is-visible")) {
            bar.style.top = baseTop + offset + "px";
            offset += bar.offsetHeight + 8;
          } else {
            // Laisse le CSS reprendre la main (bandeau masqué).
            bar.style.top = "";
          }
        });
      }

      window.mediaLightTableSyncBars = syncBars;
      syncBars();

      if (!window.mediaLightTableFixedBarListeners) {
        window.mediaLightTableFixedBarListeners = true;
        window.addEventListener("resize", () =>
          window.mediaLightTableSyncBars?.(),
        );
        // Recalculer aussi au scroll horizontal (sidebar Drupal qui se réduit)
        window.addEventListener(
          "scroll",
          () => window.mediaLightTableSyncBars?.(),
          { passive: true },
        );
      }
    },
  };
})(jQuery, Drupal);

// toggle collapsible groups and save state in sessionStorage
(function ($, Drupal) {
  Drupal.behaviors.mediaLightTableCollapsible = {
    attach: function (context, settings) {
      const headers = context.querySelectorAll(
        '.media-light-table-group-wrapper .media-light-table-group-header'
      );

      headers.forEach(function (header) {
        if (header.dataset.collapseInit) return;
        header.dataset.collapseInit = '1';

        header.addEventListener('click', function () {
          const wrapper = header.closest('.media-light-table-group-wrapper');
          wrapper.classList.toggle('is-collapsed');

          const level = wrapper.dataset.level;
          const title = wrapper.querySelector('.media-light-table-group-title')?.textContent.trim();
          const key = 'mlt_collapsed_' + level + '_' + title;
          if (wrapper.classList.contains('is-collapsed')) {
            sessionStorage.setItem(key, '1');
          } else {
            sessionStorage.removeItem(key);
          }
        });

        // Restaurer l'état
        const wrapper = header.closest('.media-light-table-group-wrapper');
        const level = wrapper.dataset.level;
        const title = wrapper.querySelector('.media-light-table-group-title')?.textContent.trim();
        const key = 'mlt_collapsed_' + level + '_' + title;
        if (sessionStorage.getItem(key)) {
          wrapper.classList.add('is-collapsed');
        }
      });
    }
  };
})(jQuery, Drupal);
