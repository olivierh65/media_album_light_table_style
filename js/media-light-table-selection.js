/**
 * @file
 * Media light table item selection management.
 */

(function ($, Drupal, drupalSettings, once) {
  // Stocker l'état global par album si nécessaire
  window.mediaLightTableState = window.mediaLightTableState || {
    reorganizationState: {},
  };
  const reorganizationState = window.mediaLightTableState.reorganizationState;
  const lightTableContentClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.container ?? "light-table-content");
  // TODO: harmoniser avec les autres classes (ex: media-light-table-content)
  // et verifier settings
  const AlbumClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.album ?? "media-light-table-group");
  const gridContainerClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.gridContainer ??
      "media-light-table-album-container");
  const mediaItemClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.mediaItem ??
      "media-light-table-media-item");
  const zoomTriggerClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.zoomTrigger ??
      "media-light-table-zoom-trigger");
  const handleClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.handle ??
      "media-light-table-handle");
  const menuHandleClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.menuHandle ??
      "media-light-table-menu-handle");
  const selectedClass =
    drupalSettings?.dragtool?.lightTable?.selectedClass ?? "selected";
  const groupContainerClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.groupContainer ??
      "media-light-table-group-container");
  const counterWrapperClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.counterWrapper ??
      "media-light-table-group-counter-wrapper");
  const counterClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.counter ??
      "media-light-table-group-selection-counter");
  const saveButtonClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.saveButton ??
      "media-light-table-save-button");
  const thumbnailClass =
    "." +
    (drupalSettings?.dragtool?.lightTable?.thumbnail ??
      "media-light-table-thumbnail");

  /**
   * Returns the group container of an album group.
   *
   * @param {string} albumGrp
   *   The album group id.
   *
   * @return {Element|null}
   *   The group container.
   */
  function getGroupContainer(albumGrp) {
    return document.querySelector(
      `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
    );
  }

  /**
   * Returns the action bar of an album group.
   *
   * The action forms are mounted in the unified toolbar by
   * media-light-table-columns.js, so the bar is looked up from the document
   * instead of the group container.
   *
   * @param {string} albumGrp
   *   The album group id ("all" for the global bar).
   *
   * @return {Element|null}
   *   The action bar.
   */
  function getActionBar(albumGrp) {
    if (albumGrp === "all") {
      return document.querySelector(
        '.media-light-table-group-info-action[data-global="1"]',
      );
    }
    const form = document.querySelector(
      `.media-light-table-group-commandes[data-album-grp="${albumGrp}"]`,
    );
    return form
      ? form.querySelector(".media-light-table-group-info-action")
      : null;
  }

  // Définir vos fonctions dans la portée globale ou Drupal
  window.MediaAlbumFunctions = {
    /**
     * Retourne les objets media de tous les médias d'un groupe (dans l'ordre DOM).
     * @param {string} albumGrp
     * @returns {Object[]}
     */
    _getAllMedia: function (albumGrp) {
      const albumView = document.querySelector(
        `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
      );
      if (!albumView) return [];

      const items = [];
      albumView
        .querySelectorAll(`${gridContainerClass}[data-album-grp="${albumGrp}"]`)
        .forEach((grid) => {
          Array.from(grid.querySelectorAll(mediaItemClass)).forEach(
            (item, index) => {
              const thumbnail = item.querySelector(thumbnailClass);
              if (!thumbnail) return;
              const mediaId =
                thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
              if (!mediaId) return;
              items.push({
                media_id: mediaId,
                weight: index,
                album_grp: albumGrp,
                termid: thumbnail.dataset.termid ?? null,
                orig_termid: thumbnail.dataset.origTermid ?? null,
                nid: grid.dataset.nid ?? 0,
                field_name: grid.dataset.fieldName ?? "",
                field_type: grid.dataset.fieldType ?? "",
                orig_field_name: thumbnail.dataset.origFieldName ?? "",
                orig_field_type: thumbnail.dataset.origFieldType ?? "",
              });
            },
          );
        });

      return items;
    },

    /**
     * Retourne les objets media des médias sélectionnés d'un groupe (dans l'ordre DOM).
     * @param {string} albumGrp
     * @returns {Object[]}
     */
    _getSelectedMedia: function (albumGrp) {
      const albumView = document.querySelector(
        `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
      );
      if (!albumView) return [];

      const items = [];
      albumView
        .querySelectorAll(`${gridContainerClass}[data-album-grp="${albumGrp}"]`)
        .forEach((grid) => {
          Array.from(
            grid.querySelectorAll(`${mediaItemClass}.${selectedClass}`),
          ).forEach((item, index) => {
            const thumbnail = item.querySelector(thumbnailClass);
            if (!thumbnail) return;
            const mediaId =
              thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
            if (!mediaId) return;
            items.push({
              media_id: mediaId,
              weight: index,
              album_grp: albumGrp,
              termid: thumbnail.dataset.termid ?? null,
              orig_termid: thumbnail.dataset.origTermid ?? null,
              nid: grid.dataset.nid ?? 0,
              field_name: grid.dataset.fieldName ?? "",
              field_type: grid.dataset.fieldType ?? "",
              orig_field_name: thumbnail.dataset.origFieldName ?? "",
              orig_field_type: thumbnail.dataset.origFieldType ?? "",
            });
          });
        });

      return items;
    },

    prepareReorgData: function (albumGrp) {
      if (!albumGrp) return null;
      const albumView = document.querySelector(
        `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
      );
      if (!albumView) return null;

      const mediaOrder = [];
      albumView
        .querySelectorAll(`${gridContainerClass}[data-album-grp="${albumGrp}"]`)
        .forEach((grid) => {
          Array.from(grid.querySelectorAll(mediaItemClass)).forEach(function (
            item,
            index,
          ) {
            const thumbnail = item.querySelector(thumbnailClass);
            if (!thumbnail) return;
            const mediaId =
              thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
            if (!mediaId) return;
            mediaOrder.push({
              media_id: mediaId,
              weight: index,
              album_grp: albumGrp,
              termid: thumbnail.dataset.termid,
              orig_termid: thumbnail.dataset.origTermid ?? null,
              nid: this.dataset.nid ?? 0,
              field_name: this.dataset.fieldName ?? "",
              field_type: this.dataset.fieldType ?? "",
              orig_field_name: thumbnail.dataset.origFieldName ?? "",
              orig_field_type: thumbnail.dataset.origFieldType ?? "",
            });
          }, grid);
        });

      return {
        action: "reorg",
        album_grp: albumGrp,
        media_order: mediaOrder,
        timestamp: new Date().toISOString(),
      };
    },

    prepareSortData: function (albumGrp) {
      if (!albumGrp) return null;

      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);
      if (selectedItems.length === 0) return null;

      const allItems = window.MediaAlbumFunctions._getAllMedia(albumGrp);

      return {
        action: "sort",
        album_grp: albumGrp,
        selected_items: selectedItems,
        all_items: allItems,
        timestamp: new Date().toISOString(),
      };
    },

    prepareBulkEditData: function (albumGrp) {
      if (!albumGrp) return null;

      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);
      if (selectedItems.length === 0) return null;

      const allItems = window.MediaAlbumFunctions._getAllMedia(albumGrp);

      return {
        action: "bulk_edit",
        album_grp: albumGrp,
        selected_items: selectedItems,
        all_items: allItems,
        timestamp: new Date().toISOString(),
      };
    },

    prepareActionData: function (albumGrp) {
      const albumView = getGroupContainer(albumGrp);
      if (!albumView) return null;

      const actionType = document.getElementById(
        `media-light-table-action-select-${albumGrp}`,
      )?.value;
      if (!actionType) return null;

      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);

      return {
        action: actionType,
        album_grp: albumGrp,
        selected_items: selectedItems,
        timestamp: new Date().toISOString(),
      };
    },

    // ========================================
    // GLOBAL (all groups) helper functions
    // ========================================
    GLOBAL_ALBUM_GRP: "all",

    _getAllMediaGlobal: function () {
      const root = document.querySelector(lightTableContentClass) || document;
      const items = [];
      root.querySelectorAll(mediaItemClass).forEach((item, index) => {
        const thumbnail = item.querySelector(thumbnailClass);
        if (!thumbnail) return;
        const grid = item.closest(gridContainerClass);
        const groupContainer = item.closest(groupContainerClass);
        const albumGrp = grid?.dataset.albumGrp || groupContainer?.dataset.albumGrp || null;
        if (!albumGrp) return;
        const mediaId = thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
        if (!mediaId) return;
        items.push({
          media_id: mediaId,
          weight: index,
          album_grp: albumGrp,
          termid: thumbnail.dataset.termid ?? null,
          orig_termid: thumbnail.dataset.origTermid ?? null,
          nid: grid?.dataset.nid ?? 0,
          field_name: grid?.dataset.fieldName ?? "",
          field_type: grid?.dataset.fieldType ?? "",
          orig_field_name: thumbnail.dataset.origFieldName ?? "",
          orig_field_type: thumbnail.dataset.origFieldType ?? "",
        });
      });
      return items;
    },

    _getSelectedMediaGlobal: function () {
      const root = document.querySelector(lightTableContentClass) || document;
      const items = [];
      root.querySelectorAll(`${mediaItemClass}.${selectedClass}`).forEach((item, index) => {
        const thumbnail = item.querySelector(thumbnailClass);
        if (!thumbnail) return;
        const grid = item.closest(gridContainerClass);
        const groupContainer = item.closest(groupContainerClass);
        const albumGrp = grid?.dataset.albumGrp || groupContainer?.dataset.albumGrp || null;
        if (!albumGrp) return;
        const mediaId = thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
        if (!mediaId) return;
        items.push({
          media_id: mediaId,
          weight: index,
          album_grp: albumGrp,
          termid: thumbnail.dataset.termid ?? null,
          orig_termid: thumbnail.dataset.origTermid ?? null,
          nid: grid?.dataset.nid ?? 0,
          field_name: grid?.dataset.fieldName ?? "",
          field_type: grid?.dataset.fieldType ?? "",
          orig_field_name: thumbnail.dataset.origFieldName ?? "",
          orig_field_type: thumbnail.dataset.origFieldType ?? "",
        });
      });
      return items;
    },

    prepareReorgData: function (albumGrp) {
      if (!albumGrp) return null;
      if (albumGrp === this.GLOBAL_ALBUM_GRP) {
        // Pas de réorganisation globale pour l'instant (use_save_reorg=0 en mode global)
        return null;
      }
      const albumView = document.querySelector(
        `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
      );
      if (!albumView) return null;

      const mediaOrder = [];
      albumView
        .querySelectorAll(`${gridContainerClass}[data-album-grp="${albumGrp}"]`)
        .forEach((grid) => {
          Array.from(grid.querySelectorAll(mediaItemClass)).forEach(function (
            item,
            index,
          ) {
            const thumbnail = item.querySelector(thumbnailClass);
            if (!thumbnail) return;
            const mediaId =
              thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
            if (!mediaId) return;
            mediaOrder.push({
              media_id: mediaId,
              weight: index,
              album_grp: albumGrp,
              termid: thumbnail.dataset.termid,
              orig_termid: thumbnail.dataset.origTermid ?? null,
              nid: this.dataset.nid ?? 0,
              field_name: this.dataset.fieldName ?? "",
              field_type: this.dataset.fieldType ?? "",
              orig_field_name: thumbnail.dataset.origFieldName ?? "",
              orig_field_type: thumbnail.dataset.origFieldType ?? "",
            });
          }, grid);
        });

      return {
        action: "reorg",
        album_grp: albumGrp,
        media_order: mediaOrder,
        timestamp: new Date().toISOString(),
      };
    },

    prepareSortData: function (albumGrp) {
      if (!albumGrp) return null;
      if (albumGrp === this.GLOBAL_ALBUM_GRP) {
        const selectedItems = this._getSelectedMediaGlobal();
        if (selectedItems.length === 0) return null;
        const allItems = this._getAllMediaGlobal();
        return {
          action: "sort",
          album_grp: albumGrp,
          selected_items: selectedItems,
          all_items: allItems,
          timestamp: new Date().toISOString(),
        };
      }
      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);
      if (selectedItems.length === 0) return null;

      const allItems = window.MediaAlbumFunctions._getAllMedia(albumGrp);

      return {
        action: "sort",
        album_grp: albumGrp,
        selected_items: selectedItems,
        all_items: allItems,
        timestamp: new Date().toISOString(),
      };
    },

    prepareBulkEditData: function (albumGrp) {
      if (!albumGrp) return null;
      if (albumGrp === this.GLOBAL_ALBUM_GRP) {
        const selectedItems = this._getSelectedMediaGlobal();
        if (selectedItems.length === 0) return null;
        const allItems = this._getAllMediaGlobal();
        return {
          action: "bulk_edit",
          album_grp: albumGrp,
          selected_items: selectedItems,
          all_items: allItems,
          timestamp: new Date().toISOString(),
        };
      }
      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);
      if (selectedItems.length === 0) return null;

      const allItems = window.MediaAlbumFunctions._getAllMedia(albumGrp);

      return {
        action: "bulk_edit",
        album_grp: albumGrp,
        selected_items: selectedItems,
        all_items: allItems,
        timestamp: new Date().toISOString(),
      };
    },

    prepareActionData: function (albumGrp) {
      if (albumGrp === this.GLOBAL_ALBUM_GRP) {
        const actionType = document.getElementById(
          `media-light-table-action-select-${albumGrp}`,
        )?.value;
        if (!actionType) return null;
        const selectedItems = this._getSelectedMediaGlobal();
        return {
          action: actionType,
          album_grp: albumGrp,
          selected_items: selectedItems,
          timestamp: new Date().toISOString(),
        };
      }
      const albumView = getGroupContainer(albumGrp);
      if (!albumView) return null;

      const actionType = document.getElementById(
        `media-light-table-action-select-${albumGrp}`,
      )?.value;
      if (!actionType) return null;

      const selectedItems =
        window.MediaAlbumFunctions._getSelectedMedia(albumGrp);

      return {
        action: actionType,
        album_grp: albumGrp,
        selected_items: selectedItems,
        timestamp: new Date().toISOString(),
      };
    },

    // Referenced by SetAlbumAccessAction (prepare_js_function =
    // "prepareAccessData") but never defined: the AJAX prepare step
    // found no function, sent no prepared_media_data, and the action
    // dialog answered "No media selected" despite a valid selection.
    // The access action consumes the same payload shape as a generic
    // action (selected_items carrying media_id + nid of the album).
    prepareAccessData: function (albumGrp) {
      return window.MediaAlbumFunctions.prepareActionData(albumGrp);
    },

    reorderMediaByIds: function (albumGrp, orderedIds) {
      if (!albumGrp || !orderedIds?.length) return false;

      console.log("🔄 reorderMediaByIds", albumGrp, orderedIds);

      const isGlobal = albumGrp === this.GLOBAL_ALBUM_GRP;
      const gridsInGroup = isGlobal
        ? document.querySelectorAll(gridContainerClass)
        : document.querySelectorAll(
            `${gridContainerClass}[data-album-grp="${albumGrp}"]`,
          );
      if (!gridsInGroup.length) {
        console.warn("❌ Aucun grid trouvé pour albumGrp:", albumGrp);
        return false;
      }

      // Map id → element DOM et gridContainer associé.
      const elementMap = {};
      gridsInGroup.forEach((grid) => {
        grid.querySelectorAll(mediaItemClass).forEach((item) => {
          const thumbnail = item.querySelector(thumbnailClass);
          if (!thumbnail) return;
          const mediaId =
            thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
          if (mediaId) {
            elementMap[mediaId] = { element: item, grid: grid };
            console.log("📦 Mapped mediaId:", mediaId, "→", item);
          }
        });
      });

      console.log("🗺️ elementMap keys:", Object.keys(elementMap));
      console.log("📋 orderedIds:", orderedIds);

      // Vérifier que tous les IDs sont trouvés.
      orderedIds.forEach((mediaId) => {
        if (!elementMap[String(mediaId)]) {
          console.warn("⚠️ ID non trouvé dans le DOM:", mediaId);
        }
      });

      // Réordonner dans chaque grille en utilisant appendChild pour chaque container.
      orderedIds.forEach((mediaId) => {
        const itemData = elementMap[String(mediaId)];
        if (itemData) {
          const { element, grid } = itemData;
          // Ajouter à la fin de sa grille (appendChild réordonne dans le même parent)
          grid.appendChild(element);
          console.log("✅ Déplacé:", mediaId, "dans sa grille");
        } else {
          console.warn("⚠️ Élément non trouvé pour:", mediaId);
        }
      });

      // Notifier Sortable du changement via les événements
      gridsInGroup.forEach((grid) => {
        // Déclencher l'événement sortupdate sur chaque grille
        const event = new CustomEvent("sortupdate", { detail: { from: grid } });
        grid.dispatchEvent(event);
      });

      // Vérifier l'ordre après réordonnancement.
      console.log("📋 Ordre DOM après réordonnancement:");
      gridsInGroup.forEach((grid, gridIdx) => {
        console.log(`  Grid ${gridIdx}:`);
        grid.querySelectorAll(mediaItemClass).forEach((item, idx) => {
          const thumbnail = item.querySelector(thumbnailClass);
          const mediaId =
            thumbnail?.dataset.mediaId || thumbnail?.dataset.entityId;
          console.log(`    ${idx}: ${mediaId}`);
        });
      });

      return true;
    },
  };

  // Gérer la fermeture de la modal via le bouton Cancel
  Drupal.behaviors.mediaActionFormCancel = {
    attach(context) {
      /* once("media-action-form-cancel", ".dialog-cancel", context).forEach(
        (cancelBtn) => {
          cancelBtn.addEventListener("click", function (e) {
            e.preventDefault();
            e.stopPropagation();

            // Trouver la modal parente et la fermer
            const modal = this.closest(".ui-dialog");
            if (modal) {
              $(modal).dialog("close");
            } else {
              // Fallback: fermer via le wrapper de la modal
              const dialogWrapper = this.closest('[role="dialog"]');
              if (dialogWrapper && dialogWrapper.parentElement) {
                $(dialogWrapper.parentElement).dialog("destroy");
                dialogWrapper.parentElement.style.display = "none";
              }
            }
          });
        },
      ); */

      //
      // Gérer le clic sur le bouton d'exécution d'action
      // Note: ce code est nécessaire pour déclencher l'appel AJAX avec les données préparées,
      // car nous avons retiré la configuration AJAX du bouton dans le formulaire PHP.
      // remplace '__ACTION__' par le nom de l'action sélectionnée dans le select correspondant à ce groupe d'album

      once(
        "media-light-table-action",
        ".media-light-table-execute-action",
        context,
      ).forEach((el) => {
        el.addEventListener("click", function (e) {
          // Bloquer COMPLÈTEMENT le comportement par défaut et les autres handlers
          e.preventDefault();
          e.stopPropagation();
          e.stopImmediatePropagation();

          // preparation des données et ou URL faite dans le beforeSerialize,
          // on n'a plus qu'à laisser faire Drupal AJAX
          /* const albumGrp = this.dataset.albumGrp;
          const action = document.querySelector(
            `#media-light-table-action-select-${albumGrp}`,
          ).value;
          const data = window.MediaAlbumFunctions.prepareActionData(albumGrp); // ta fonction existante

          Drupal.ajax({
            url: this.href.replace("__ACTION__", action),
            submit: { prepared_media_data: JSON.stringify(data) },
          }).execute(); */
        });
      });
    },
  };

  Drupal.behaviors.mediaLightTableAjaxOverride = {
    attach: function (context, settings) {
      // ✅ Surcharger UNE SEULE FOIS
      once("ajax-override-beforeserialize", "body", context).forEach(
        function () {
          // Sauvegarder la méthode originale
          const originalBeforeSerialize = Drupal.Ajax.prototype.beforeSerialize;

          /**
           * Surcharge de beforeSerialize pour ajouter nos données personnalisées.
           */
          Drupal.Ajax.prototype.beforeSerialize = function (element, options) {
            // ✅ Appeler la méthode originale d'abord
            if (originalBeforeSerialize) {
              originalBeforeSerialize.call(this, element, options);
            }

            // ✅ 'this.element' contient l'élément déclencheur (le bouton)
            const $button = $(this.element);

            console.log("=== beforeSerialize override ===");
            console.log("Element:", this.element);
            console.log("Element tag:", this.element?.tagName);
            console.log("Element classes:", this.element?.className);

            // Vérifier si c'est un de nos boutons
            const albumGrp = $button.data("album-grp");
            let prepareFuncName = $button.data("prepare-function"); // Récupérer le nom de la fonction de préparation depuis les data attributes
            const actionSelectId = $button.data("action-select-id"); // Récupérer l'ID du select d'action depuis les data attributes
            const baseUrl = $button.data("base-url"); // Récupérer l'URL de base depuis les data attributes
            if (
              !(
                (albumGrp != null && prepareFuncName != null) || // Prepare function for actions
                (albumGrp != null && actionSelectId != null)
              )
            ) {
              // Simple button (Cancel, OK, Save reorg)
              console.log("❌ Pas notre bouton");
              return;
            }

            console.log("✅ Notre bouton détecté !");
            console.log("Album:", albumGrp);
            console.log("Function:", prepareFuncName);
            console.log("Action Select ID:", actionSelectId);
            console.log("Base URL:", baseUrl);

            // options.data est un objet à ce stade (avant sérialisation)
            options.data = options.data || {};

            if (actionSelectId) {
              // Bouton d'action avec un l'identifiant a recuperer dans le select
              // Récupérer l'action sélectionnée
              const selectedAction =
                document.getElementById(actionSelectId)?.value;
              // Splitter sur '|' pour extraire action et fonction optionnelle
              const [actionId, prepareFuncNameParam] =
                selectedAction.split("|");
              // Utiliser le nom de la fonction de préparation spécifique à l'action si défini, sinon celui du bouton
              if (prepareFuncNameParam) {
                prepareFuncName = prepareFuncNameParam;
                console.log(
                  "✅ prepareFuncName depuis l'action:",
                  prepareFuncName,
                );
              }

              // Mettre à jour l'URL avec l'action
              if (actionId && baseUrl) {
                this.url = baseUrl + "/" + actionId + "/" + albumGrp; // Exemple: ajouter l'action et l'album à la fin de l'URL
                options.url = this.url; // S'assurer que l'option URL est également mise à jour
                options.data.url = this.url; // S'assurer que l'option URL est également mise à jour
                console.log("✅ URL mise à jour:", this.url);
              }
            }

            // ✅ Préparer les données
            if (
              prepareFuncName &&
              typeof window.MediaAlbumFunctions[prepareFuncName] === "function"
            ) {
              const preparedData =
                window.MediaAlbumFunctions[prepareFuncName](albumGrp);

              console.log("📦 Données préparées:", preparedData);

              if (preparedData) {
                // ✅ For action execution: Add data to POST payload
                if (actionSelectId) {
                  options.data.prepared_media_data =
                    JSON.stringify(preparedData);
                  console.log("✅ Données ajoutées au POST payload");
                  console.log("Options.data:", options.data);
                } else {
                  // ✅ For reorganization: Populate the form field
                  const reorgDataField = document.querySelector(
                    `#reorg-data-${albumGrp}`,
                  );
                  if (reorgDataField) {
                    reorgDataField.value = JSON.stringify(preparedData);
                    console.log(
                      "✅ Données injectées dans le champ du formulaire",
                    );
                    console.log("Champ:", reorgDataField);
                  } else {
                    console.warn(
                      "⚠️ Champ reorg-data non trouvé:",
                      `#reorg-data-${albumGrp}`,
                    );
                  }
                }
              } else {
                console.warn("⚠️ prepareData a retourné null");
              }
            } else if (prepareFuncName) {
              console.warn("⚠️ Fonction non trouvée:", prepareFuncName);
            }
          };

          console.log("✅ Drupal.Ajax.prototype.beforeSerialize surchargé");
        },
      );
    },
  };

  Drupal.behaviors.mediaLightTableSelection = {
    attach(context, settings) {
      once("media-light-table-selection", AlbumClass, context).forEach(
        (albumView) => {
          const allGrids = albumView.querySelectorAll(gridContainerClass);
          const allItems = albumView.querySelectorAll(mediaItemClass);

          // --- Click / Double-click ---
          allItems.forEach((item) => {
            // Double-click: select/deselect all
            item.addEventListener("dblclick", (e) => {
              const grid = item.closest(gridContainerClass);
              if (!grid) return;
              e.preventDefault();
              e.stopPropagation();
              const albumGrp = grid.dataset.albumGrp;
              const items = grid.querySelectorAll(mediaItemClass);
              const sortableInstance = grid._sortableInstance || null;
              const shouldSelect = !e.shiftKey;

              items.forEach((el) => {
                if (shouldSelect) {
                  el.classList.add(selectedClass);
                  if (sortableInstance) Sortable.utils.select(el);
                } else {
                  el.classList.remove(selectedClass);
                  if (sortableInstance) Sortable.utils.deselect(el);
                }
              });

              if (albumGrp) updateSelectionCountForGroup(albumView, albumGrp);
            });

            // Click: toggle / shift+click range
            // Ne jamais sélectionner quand le clic vient d'un bouton d'action
            // de la barre latérale (œil, cadenas, corbeille, zoom...).
            item.addEventListener("click", (e) => {
              var actionButton = null;
              if (e.target && e.target.closest) {
                actionButton = e.target.closest(
                  ".draggable-flexgrid__menu-button, .draggable-flexgrid__menu-handle, .draggable-flexgrid__menu-handle-left, button, a",
                );
              }
              if (
                actionButton ||
                e.target.closest(zoomTriggerClass) ||
                e.target.closest(handleClass) ||
                e.target.closest(menuHandleClass)
              )
                return;
              const grid = item.closest(gridContainerClass);
              if (!grid) return;
              const sortableInstance = grid._sortableInstance || null;

              /* // Si multiDrag est activé, le laisser gérer la sélection
              // Sinon, utiliser notre système de sélection personnalisé
              if (!grid._sortableInstance?.multiDrag) { */
              e.preventDefault();
              e.stopPropagation();
              if (grid._sortableInstance?.multiDrag) {
                // To avoid conflicts with Sortable's multi-drag selection, we stop propagation to let Sortable handle it
                e.stopImmediatePropagation();
              }

              if (e.shiftKey) {
                const gridItems = Array.from(
                  grid.querySelectorAll(mediaItemClass),
                );
                const currentIndex = gridItems.indexOf(item);
                const lastSelectedIndex =
                  gridItems
                    .map((i, idx) =>
                      i.classList.contains(selectedClass) ? idx : -1,
                    )
                    .filter((i) => i !== -1)
                    .pop() ?? -1;

                if (lastSelectedIndex !== -1) {
                  const start = Math.min(lastSelectedIndex, currentIndex);
                  const end = Math.max(lastSelectedIndex, currentIndex);
                  for (let i = start; i <= end; i++) {
                    gridItems[i].classList.add(selectedClass);
                    if (sortableInstance) Sortable.utils.select(gridItems[i]);
                  }
                }
              } else {
                const isSelected = item.classList.contains(selectedClass);
                item.classList.toggle(selectedClass);
                if (sortableInstance) {
                  if (isSelected) Sortable.utils.deselect(item);
                  else Sortable.utils.select(item);
                }
              }
              /*  } else {
                // Quand multiDrag gère la sélection, on doit quand même appeler stopPropagation
                // pour éviter les défauts de comportement, mais on laisse multiDrag faire son travail
                e.stopPropagation();
              } */

              const albumGrp = grid.dataset.albumGrp;
              if (albumGrp) updateSelectionCountForGroup(albumView, albumGrp);
            });
          });

          // --- Suppression de média ---
          once(
            "media-light-table-remove",
            ".media-light-table-remove-trigger",
            context,
          ).forEach((removeBtn) => {
            removeBtn.addEventListener("click", function (e) {
              e.preventDefault();
              e.stopPropagation();
              e.stopImmediatePropagation();

              const mediaItem = removeBtn.closest(mediaItemClass);
              const grid = removeBtn.closest(gridContainerClass);
              if (!mediaItem || !grid) return;

              // Media ID from the button (or from the item).
              const mediaId =
                removeBtn.getAttribute("data-media-id") ||
                (mediaItem && (mediaItem.getAttribute("data-media-id") ||
                  (mediaItem.querySelector("[data-media-id]") &&
                    mediaItem.querySelector("[data-media-id]").getAttribute("data-media-id"))));

              // Try to delete the media entity via the light table
              // delete endpoint. Failure is non-fatal: the item is
              // removed from the UI anyway (fallback).
              if (mediaId) {
                const csrfToken = (typeof drupalSettings !== "undefined" &&
                  drupalSettings.path && drupalSettings.path.currentPath)
                  ? (drupalSettings.mediaAlbumAvSecurity &&
                    drupalSettings.mediaAlbumAvSecurity.csrfToken) || ""
                  : "";
                fetch(`/media-light-table/delete-media/${mediaId}`, {
                  method: "POST",
                  credentials: "same-origin",
                  headers: {
                    "X-Requested-With": "XMLHttpRequest",
                    ...(csrfToken ? { "X-CSRF-Token": csrfToken } : {}),
                  },
                })
                  .catch(() => {});
              }

              const albumGrp = grid.dataset.albumGrp;
              const albumView =
                removeBtn.closest(groupContainerClass) ||
                document.querySelector(
                  `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
                );

              // Animation de suppression
              mediaItem.style.transition =
                "opacity 0.2s ease, transform 0.2s ease";
              mediaItem.style.opacity = "0";
              mediaItem.style.transform = "scale(0.8)";

              setTimeout(() => {
                mediaItem.remove();
                // Marquer comme modifié pour activer le bouton de sauvegarde
                reorganizationState[albumGrp] = true;
                if (albumView && albumGrp) {
                  updateSelectionCountForGroup(albumView, albumGrp);
                }
              }, 200);
            });
          });
          
          // --- Drag & drop ---
          allGrids.forEach((grid) => {
            const sortableInstance = grid._sortableInstance;
            if (sortableInstance) {
              sortableInstance.option("onEnd", (evt) => {
                const grp = evt.from.dataset.albumGrp;
                if (grp) {
                  reorganizationState[grp] = true;
                  updateSelectionCountForGroup(albumView, grp);
                }
              });
            }
            const grp = grid.dataset.albumGrp;
            if (grp) {
              grid.addEventListener("sortupdate", () => {
                reorganizationState[grp] = true;
                updateSelectionCountForGroup(albumView, grp);
              });
            }
          });

          // --- Init counters ---
          allGrids.forEach((grid) => {
            const grp = grid.dataset.albumGrp;
            if (grp) updateSelectionCountForGroup(albumView, grp);
          });
        },
      );

      // --- Sauvegarde ---
      once("media-save-binding", ".js-media-save-reorg", context).forEach(
        (saveBtn) => {
          // Fonction spécifique à ce bouton / album
          saveBtn.handleReorgAjaxResponse = function () {
            const albumGrp = saveBtn.dataset.albumGrp;
            const data = drupalSettings.mediaReorg;
            let albumView;

            console.log("AJAX terminé pour album", albumGrp);
            if (data?.result.success == true) {
              console.log("Réorganisation réussie pour album", albumGrp);
              delete reorganizationState[albumGrp];

              saveBtn.disabled = true;
              saveBtn.classList.remove("is-loading");

              albumView = saveBtn.closest(lightTableContentClass);
            } else {
              console.error(
                "Erreur lors de la réorganisation de l'album",
                albumGrp,
                data?.result?.message ?? "Aucun message d'erreur fourni",
              );
              alert(
                "Une erreur est survenue lors de la sauvegarde de la réorganisation. Veuillez réessayer.",
              );
            }
            if (albumView) updateSelectionCountForGroup(albumView, albumGrp);
          };

          // Écouter l'événement jQuery déclenché par InvokeCommand
          (saveBtn._jQuery || jQuery(saveBtn)).on(
            "reorgAjaxResponse",
            function () {
              saveBtn.handleReorgAjaxResponse();
            },
          );
        },
      );

      // --- Deselect all ---
      once(
        "media-deselect-all",
        ".media-light-table-deselect-all",
        context,
      ).forEach((btn) => {
        btn.addEventListener("click", function (e) {
          e.preventDefault();
          e.stopPropagation();

          const albumGrp = btn.dataset.albumGrp;
          const isGlobal = albumGrp === "all" || document.querySelector(
            '.media-light-table-group-info-action[data-global="1"]',
          );

          if (isGlobal) {
            // Déselectionner tout dans toutes les grilles
            const root = document.querySelector(lightTableContentClass) || document;
            root
              .querySelectorAll(`${mediaItemClass}.${selectedClass}`)
              .forEach((item) => {
                item.classList.remove(selectedClass);
                const grid = item.closest(gridContainerClass);
                const sortableInstance = grid?._sortableInstance || null;
                if (sortableInstance) Sortable.utils.deselect(item);
              });
            // Mettre à jour le bandeau global
            updateSelectionCountForGroup(root, "all");
            return;
          }

          const albumView =
            btn.closest(groupContainerClass) ||
            document.querySelector(
              `${groupContainerClass}[data-album-grp="${albumGrp}"]`,
            );
          if (!albumView) return;

          albumView
            .querySelectorAll(
              `${gridContainerClass}[data-album-grp="${albumGrp}"]`,
            )
            .forEach((grid) => {
              const sortableInstance = grid._sortableInstance || null;
              grid
                .querySelectorAll(`${mediaItemClass}.${selectedClass}`)
                .forEach((item) => {
                  item.classList.remove(selectedClass);
                  if (sortableInstance) Sortable.utils.deselect(item);
                });
            });

          updateSelectionCountForGroup(albumView, albumGrp);
        });
      });

      // --- Exécution d'action (déplacement ET tri) ---
      // FONCTIONNEMENT MIXTE (PHP + JavaScript):
      // - PHP: gère le state 'disabled' du bouton par rapport au select d'action (value === 'none')
      //   car c'est une interaction standard que Drupal States gère bien.
      // - JavaScript: gère le state 'disabled' du bouton par rapport au nombre d'éléments sélectionnés,
      //   car les inputs hidden ne sont pas bien détectés par Drupal States en cas de mise à jour dynamique.
      // Cette approche hybride assure un comportement fiable et réactif du bouton d'exécution.
      // Le handler unique traite les deux types d'actions: moved_ids (déplacement) ou reordered_ids (tri)
      once(
        "media-action-binding",
        ".media-light-table-execute-action",
        context,
      ).forEach((actionBtn) => {
        // Fonction spécifique à ce bouton / action
        // Traite à la fois les déplacements (moved_ids) et les tris (reordered_ids)
        actionBtn.handleExecuteActionResponse = function () {
          const dataAction = drupalSettings.mediaAction;
          const dataSort = drupalSettings.mediaSort;
          const albumGrp = actionBtn.dataset.albumGrp;

          // 🎯 Déterminer quel type d'action a été exécutée
          if (
            dataAction?.result?.success == true &&
            dataAction.result.moved_ids
          ) {
            // ========== ACTION DE DÉPLACEMENT ==========
            console.log("🎯 Traitement déplacement (moved_ids)");
            const movedIds = (dataAction.result.moved_ids ?? []).map(String);

            if (movedIds.length > 0) {
              const albumView = actionBtn.closest(lightTableContentClass);
              movedIds.forEach((mediaId) => {
                const thumb = albumView?.querySelector(
                  `${thumbnailClass}[data-media-id="${mediaId}"], ${thumbnailClass}[data-entity-id="${mediaId}"]`,
                );
                thumb?.closest(mediaItemClass)?.remove();
              });
              console.log("✅ Médias déplacés:", movedIds);
            }

            actionBtn.disabled = true;
            actionBtn.classList.remove("is-loading");
            const albumView = actionBtn.closest(lightTableContentClass);
            if (albumView && albumGrp)
              updateSelectionCountForGroup(albumView, albumGrp);
          } else if (
            dataSort?.result?.success == true &&
            dataSort.result.reordered_ids
          ) {
            // ========== ACTION DE TRI ==========
            console.log("🎯 Traitement tri (reordered_ids)");
            const orderedIds = (dataSort.result.reordered_ids ?? []).map(
              String,
            );

            if (orderedIds.length > 0) {
              const reordered = window.MediaAlbumFunctions.reorderMediaByIds(
                albumGrp,
                orderedIds,
              );
              if (reordered) {
                console.log("✅ Médias réorganisés selon le tri");
              }
            }

            actionBtn.disabled = true;
            actionBtn.classList.remove("is-loading");
            const albumView = actionBtn.closest(lightTableContentClass);
            if (albumView && albumGrp)
              updateSelectionCountForGroup(albumView, albumGrp);
          } else {
            // Erreur
            const errorMsg =
              dataAction?.result?.message ||
              dataSort?.result?.message ||
              "Erreur inconnue";
            console.error("❌ Erreur action", errorMsg);
            alert("Une erreur est survenue. Veuillez réessayer.");
          }
        };

        // Écouter l'événement jQuery déclenché par InvokeCommand
        (actionBtn._jQuery || jQuery(actionBtn)).on(
          "executeActionResponse",
          function () {
            actionBtn.handleExecuteActionResponse();
          },
        );
        // Rafraîchissement ciblé après une action qui modifie les valeurs des
        // médias sans les déplacer ni les trier (ex. "Edit media (grouped)").
        (actionBtn._jQuery || jQuery(actionBtn)).on(
          "refreshLightTableResponse",
          function () {
            refreshLightTable(actionBtn);
          },
        );
      });

      // --- Fonctions utilitaires ---
      /**
       * Recharge uniquement la light table courante (pas la page entière).
       *
       * Seul le contenu du groupe de niveau 0 est remplacé : la barre
       * d'actions (et donc le bouton Exécuter avec son binding AJAX) reste
       * en place. Le groupe est ensuite réattaché pour reconstruire les
       * handlers de sélection sur les nouveaux médias.
       */
      function refreshLightTable(fromElement) {
        const current =
          fromElement?.closest?.(".draggable-flexgrid[data-view-id]") ||
          document.querySelector(".draggable-flexgrid[data-view-id]");
        if (!current) return;
        const viewId = current.getAttribute("data-view-id") || "";
        const displayId = current.getAttribute("data-display-id") || "";
        fetch(window.location.href, {
          headers: {
            Accept: "text/html",
            "X-Requested-With": "XMLHttpRequest",
          },
          credentials: "same-origin",
        })
          .then((response) => {
            if (!response.ok) throw new Error("HTTP " + response.status);
            return response.text();
          })
          .then((html) => {
            const doc = new DOMParser().parseFromString(html, "text/html");
            let selector = `.draggable-flexgrid[data-view-id="${viewId}"]`;
            if (displayId) selector += `[data-display-id="${displayId}"]`;
            const fresh = doc.querySelector(selector);
            if (!fresh || !current.isConnected) return;

            // data-album-grp is regenerated with rand() on every render:
            // match groups on their stable term/node ids, then on order.
            const groupKey = (group) =>
              `${group.getAttribute("data-nid") || ""}|${group.getAttribute("data-termid") || ""}`;
            const freshGroups = Array.from(
              fresh.querySelectorAll(groupContainerClass),
            );
            const freshByKey = {};
            freshGroups.forEach((group) => {
              const key = groupKey(group);
              (freshByKey[key] = freshByKey[key] || []).push(group);
            });

            const level0Selector =
              ".media-light-table-level-0, .draggable-flexgrid__group-wrapper[data-level=\"0\"]";

            const refreshedGroups = [];
            Array.from(current.querySelectorAll(groupContainerClass)).forEach(
              (group, index) => {
                const key = groupKey(group);
                const freshGroup =
                  (freshByKey[key] && freshByKey[key].shift()) ||
                  freshGroups[index];
                if (!freshGroup) return;
                const currentWrapper = group.querySelector(
                  `:scope > ${level0Selector}`,
                );
                const freshWrapper = freshGroup.querySelector(
                  `:scope > ${level0Selector}`,
                );
                if (!currentWrapper || !freshWrapper) {
                  console.warn(
                    "Light-table refresh: level-0 wrapper not found",
                    {
                      group: key,
                      current: Boolean(currentWrapper),
                      fresh: Boolean(freshWrapper),
                    },
                  );
                  return;
                }

                const imported = document.importNode(freshWrapper, true);

                // The fresh render regenerated every album_group id with
                // rand(), while the preserved action bar keeps the current
                // one. Align the imported subtree on the current id so the
                // selection counter, the deselect-all button and the action
                // payload keep finding their grids.
                const freshGrp = freshGroup.getAttribute("data-album-grp") || "";
                const currentGrp = group.getAttribute("data-album-grp") || "";
                if (freshGrp && currentGrp && freshGrp !== currentGrp) {
                  if (imported.getAttribute("data-album-grp") === freshGrp) {
                    imported.setAttribute("data-album-grp", currentGrp);
                  }
                  imported
                    .querySelectorAll(`[data-album-grp="${freshGrp}"]`)
                    .forEach((element) => {
                      element.setAttribute("data-album-grp", currentGrp);
                    });
                  imported
                    .querySelectorAll(`.album-group-${freshGrp}`)
                    .forEach((element) => {
                      element.classList.remove(`album-group-${freshGrp}`);
                      element.classList.add(`album-group-${currentGrp}`);
                    });
                }

                currentWrapper.replaceWith(imported);

                // The group element itself is kept, so its once marker must
                // be cleared for the selection behavior to bind the new items.
                once.remove("media-light-table-selection", group);
                refreshedGroups.push(group);
              },
            );

            // Attach on the flexgrid, not on the group: once() queries
            // descendants of the context and would never match the group
            // element itself. Already-processed elements are skipped by once.
            if (refreshedGroups.length && window.Drupal && Drupal.attachBehaviors) {
              Drupal.attachBehaviors(current, window.drupalSettings || {});
            }
            // The thumbnails were re-rendered: let the lazy loader observe
            // the new images instead of downloading them all at once.
            if (typeof Drupal.mediaLightTableLazyloadUpdate === "function") {
              Drupal.mediaLightTableLazyloadUpdate(current);
            }
            // Refreshed items are not selected: resync counter and bars.
            refreshedGroups.forEach((group) => {
              updateSelectionCountForGroup(
                group,
                group.getAttribute("data-album-grp") || "",
              );
            });
          })
          .catch(() => {});
      }

      function updateSelectionCountForGroup(albumView, albumGrp) {
        if (!albumView || !albumGrp) return;

        // --- MODE GLOBAL ---
        // Si un bandeau global existe (data-global="1"), on met à jour uniquement lui
        // avec le total des sélections sur tous les groupes.
        const globalBar = document.querySelector(
          '.media-light-table-group-info-action[data-global="1"]',
        );
        const isGlobalMode = globalBar !== null;

        if (isGlobalMode) {
          const root = document.querySelector(lightTableContentClass) || document;
          let totalSelected = root.querySelectorAll(
            `${mediaItemClass}.${selectedClass}`,
          ).length;
          const hiddenCountField = globalBar.querySelector(
            'input[name="selected_items_count"]',
          );
          if (hiddenCountField) hiddenCountField.value = totalSelected;

          const counterWrapper = globalBar.querySelector(counterWrapperClass);
          const counter = counterWrapper?.querySelector(counterClass);
          const saveBtn = counterWrapper?.querySelector(saveButtonClass);
          if (counterWrapper && counter && saveBtn) {
            if (totalSelected > 0) {
              counterWrapper.style.display = "flex";
              counter.textContent =
                `${totalSelected} sélectionné${totalSelected > 1 ? "s" : ""}`;
            } else {
              counterWrapper.style.display = "none";
            }
            saveBtn.disabled = true; // pas de sauvegarde globale
            globalBar.classList.toggle("is-visible", totalSelected > 0);
          }
          return;
        }

        // --- MODE PAR GROUPE (comportement existant) ---
        const gridsInGroup = albumView.querySelectorAll(
          `${gridContainerClass}[data-album-grp="${albumGrp}"]`,
        );
        let totalSelected = 0;
        gridsInGroup.forEach(
          (grid) =>
            (totalSelected += grid.querySelectorAll(
              `${mediaItemClass}.${selectedClass}`,
            ).length),
        );
        const hasChanges = reorganizationState[albumGrp] || false;

        // Le bandeau d'actions est monté dans la barre unifiée, hors du
        // conteneur de groupe.
        const actionBar = getActionBar(albumGrp);
        if (!actionBar) return;
        const counterWrapper = actionBar.querySelector(counterWrapperClass);
        if (!counterWrapper) return;
        const counter = counterWrapper.querySelector(counterClass);
        const saveBtn = counterWrapper.querySelector(saveButtonClass);
        if (!counter || !saveBtn) return;

        // Le bouton de sauvegarde n'est présent que si la réorganisation est
        // activée pour ce style (sinon il porte la classe "visually-hidden").
        const reorgEnabled = !saveBtn.classList.contains("visually-hidden");

        // Mettre à jour le champ caché avec le nombre d'éléments sélectionnés
        const hiddenCountField = actionBar.querySelector(
          `#selected-items-count-${albumGrp}`,
        );
        if (hiddenCountField) {
          hiddenCountField.value = totalSelected;
        }

        if (hasChanges || totalSelected > 0) {
          counterWrapper.style.display = "flex";
          counter.textContent =
            totalSelected > 0
              ? `${totalSelected} sélectionné${totalSelected > 1 ? "s" : ""}`
              : "-- Aucune sélection --";
          saveBtn.disabled = !hasChanges;
        } else counterWrapper.style.display = "none";

        // N'ouvrir le bandeau que lorsqu'il y a quelque chose à traiter :
        // des éléments sélectionnés, ou une réorganisation à sauvegarder.
        actionBar.classList.toggle(
          "is-visible",
          totalSelected > 0 || (hasChanges && reorgEnabled),
        );
      }

      function prepareReorgData(saveBtn) {
        const albumGrp = saveBtn.dataset.albumGrp;
        const albumView =
          getGroupContainer(albumGrp) || saveBtn.closest(groupContainerClass);
        if (!albumView) return;

        const mediaOrder = [];
        albumView
          .querySelectorAll(
            `${gridContainerClass}[data-album-grp="${albumGrp}"]`,
          )
          .forEach((grid) => {
            Array.from(grid.querySelectorAll(mediaItemClass)).forEach(function (
              item,
              index,
            ) {
              const thumbnail = item.querySelector(thumbnailClass);
              if (!thumbnail) return;
              const mediaId =
                thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
              if (!mediaId) return;
              mediaOrder.push({
                media_id: mediaId,
                weight: index,
                album_grp: albumGrp,
                termid: thumbnail.dataset.termid,
                orig_termid: thumbnail.dataset.origTermid ?? null,
                nid: this.dataset.nid ?? 0,
                field_name: this.dataset.fieldName ?? "",
                field_type: this.dataset.fieldType ?? "",
                orig_field_name: thumbnail.dataset.origFieldName ?? "",
                orig_field_type: thumbnail.dataset.origFieldType ?? "",
              });
              // this is the grid element
            }, grid);
          });

        // The action form is mounted in the unified toolbar, outside the
        // group container: look the hidden field up from the document.
        const hiddenInput = document.getElementById(`reorg-data-${albumGrp}`);
        if (hiddenInput) hiddenInput.value = JSON.stringify(mediaOrder);
      }

      function prepareActionData(actionBtn) {
        const albumGrp = actionBtn.dataset.albumGrp;
        const albumView =
          getGroupContainer(albumGrp) || actionBtn.closest(groupContainerClass);
        const actionType = document.getElementById(
          "media-light-table-action-select-" + albumGrp,
        )?.value;

        if (!albumView || !actionType) return;

        const selectedItems = [];
        const gridsInGroup = albumView.querySelectorAll(
          `${gridContainerClass}[data-album-grp="${albumGrp}"]`,
        );
        gridsInGroup.forEach((grid) => {
          Array.from(
            grid.querySelectorAll(`${mediaItemClass}.${selectedClass}`),
          ).forEach(function (item) {
            const thumbnail = item.querySelector(thumbnailClass);
            if (!thumbnail) return;
            const mediaId =
              thumbnail.dataset.mediaId || thumbnail.dataset.entityId;
            if (!mediaId) return;
            selectedItems.push({
              media_id: mediaId,
              album_grp: albumGrp,
              termid: thumbnail.dataset.termid,
              nid: this.dataset.nid ?? 0,
              field_name: this.dataset.fieldName ?? "",
              field_type: this.dataset.fieldType ?? "",
            });
          }, grid);
        });

        const hiddenInput = albumView.querySelector(`#action-data-${albumGrp}`);
        if (hiddenInput)
          hiddenInput.value = JSON.stringify({
            action_type: actionType,
            selected_items: selectedItems,
          });
      }
    }, // attach
  };
})(jQuery, Drupal, drupalSettings, once);
