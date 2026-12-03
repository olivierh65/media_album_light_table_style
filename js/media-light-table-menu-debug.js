/**
 * @file
 * Debug helper for the media light table side menu buttons.
 *
 * On every click on a .draggable-flexgrid__menu-button inside a media item,
 * logs to the console the parameters that will be sent to PHP:
 * media ID, album ID (nid), grid context (termid, field name/type) and the
 * button action. Helps debugging which album/media pair is transmitted.
 */

(function (Drupal, once) {
  'use strict';

  function collectParams(button) {
    var item = button.closest('.media-item, .draggable-flexgrid__item, .js-drag-item');
    var grid = button.closest('[data-nid], [data-album-grp]');
    var thumb = item ? item.querySelector('[data-media-id], [data-entity-id]') : null;

    var cls = button.getAttribute('class') || '';
    var action = 'unknown';
    if (button.classList.contains('media-light-table-gallery-toggle')) { action = 'toggle-gallery'; }
    else if (button.classList.contains('media-light-table-roles-trigger')) { action = 'edit-roles'; }
    else if (button.classList.contains('media-light-table-remove-trigger')) { action = 'remove-from-album'; }
    else if (button.classList.contains('media-light-table-edit-trigger')) { action = 'edit-media'; }
    else if (button.classList.contains(button.dataset.zoomClass || 'media-light-table-zoom-trigger')) { action = 'zoom'; }

    var params = {
      button_classes: cls,
      action: action,
      media_id: button.getAttribute('data-media-id') || (thumb ? (thumb.getAttribute('data-media-id') || thumb.getAttribute('data-entity-id')) : null),
      album_id: button.getAttribute('data-album-id') || null,
      in_gallery: button.getAttribute('data-in-gallery'),
    };

    if (grid) {
      params.grid_nid = grid.getAttribute('data-nid');
      params.grid_album_grp = grid.getAttribute('data-album-grp');
      params.grid_termid = grid.getAttribute('data-termid');
      params.grid_field_name = grid.getAttribute('data-field-name');
      params.grid_field_type = grid.getAttribute('data-field-type');
    }

    if (item) {
      var itemThumb = item.querySelector('[data-media-id], [data-entity-id]');
      if (itemThumb && !params.media_id) {
        params.media_id = itemThumb.getAttribute('data-media-id') || itemThumb.getAttribute('data-entity-id');
      }
    }

    // Fallback album: closest grid with data-nid.
    if (!params.album_id && grid) {
      params.album_id = grid.getAttribute('data-nid') || null;
      params.album_id_source = 'grid-fallback';
    }
    else if (params.album_id) {
      params.album_id_source = 'button-data-attribute';
    }

    return params;
  }

  Drupal.behaviors.mediaLightTableMenuDebug = {
    attach: function (context) {
      once('media-light-table-menu-debug', '.draggable-flexgrid__menu-button, .draggable-flexgrid__menu-handle', context).forEach(function (button) {
        button.addEventListener('click', function () {
          var params = collectParams(button);
          // eslint-disable-next-line no-console
          console.log('[light-table] side menu click → PHP params:', params);
        }, true);
      });
    },
  };
})(Drupal, once);
