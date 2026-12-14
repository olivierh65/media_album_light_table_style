/**
 * @file
 * Inline description editing for the media light table.
 *
 * Under each thumbnail (above the file name) the media description is
 * displayed truncated (CSS line-clamp, full text in the title). Clicking
 * it turns it into a textarea; blur or Ctrl/Cmd+Enter saves via AJAX
 * (POST /media-light-table/media-description/{id}), Escape cancels.
 * An empty description shows an "Add a description…" placeholder so a
 * description can be added quickly during album organization.
 *
 * Clicks/keys inside the field are captured and stopped so they never
 * select the media or start a drag, mirroring the side-menu buttons.
 */

(function (Drupal, once) {
  'use strict';

  var PLACEHOLDER = Drupal.t('Add a description…');

  function setDisplayText(textEl, value) {
    var hasText = value.trim() !== '';
    textEl.textContent = hasText ? value : PLACEHOLDER;
    textEl.classList.toggle('is-empty', !hasText);
    textEl.title = hasText ? value : Drupal.t('Add a description');
  }

  function syncAll(mediaId, value) {
    document.querySelectorAll('.media-light-table-description-field[data-media-id="' + mediaId + '"]').forEach(function (field) {
      var textEl = field.querySelector('.media-light-table-description-text');
      var input = field.querySelector('.media-light-table-description-input');
      if (textEl) {
        setDisplayText(textEl, value);
      }
      if (input) {
        input.value = value;
      }
    });
  }

  function save(field, textEl, input, previous) {
    if (field.dataset.saving === '1') {
      return;
    }
    var mediaId = field.getAttribute('data-media-id');
    var value = input.value;
    if (value.trim() === previous.trim()) {
      exitEdit(field, textEl, input, previous);
      return;
    }
    field.classList.add('is-saving');
    field.dataset.saving = '1';
    var body = 'description=' + encodeURIComponent(value);
    fetch('/media-light-table/media-description/' + mediaId, {
      method: 'POST',
      credentials: 'same-origin',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
        'X-Requested-With': 'XMLHttpRequest',
      },
      body: body,
    })
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        if (data && data.success) {
          syncAll(mediaId, data.description || '');
          exitEdit(field, textEl, input, data.description || '');
        }
        else {
          throw new Error('Save refused');
        }
      })
      .catch(function () {
        if (window.console && window.console.warn) {
          window.console.warn('Media description save failed for media ' + mediaId + '.');
        }
        field.classList.add('is-error');
        exitEdit(field, textEl, input, previous);
      })
      .finally(function () {
        field.classList.remove('is-saving');
        field.classList.remove('is-error');
        delete field.dataset.saving;
      });
  }

  function exitEdit(field, textEl, input, value) {
    input.hidden = true;
    input.value = value;
    textEl.hidden = false;
    setDisplayText(textEl, value);
    field.classList.remove('is-editing');
  }

  function enterEdit(field, textEl, input) {
    if (field.classList.contains('is-editing')) {
      return;
    }
    field.classList.add('is-editing');
    field.dataset.previous = input.value;
    textEl.hidden = true;
    input.hidden = false;
    input.focus();
    // Cursor at the end (appending) rather than selecting everything.
    var len = input.value.length;
    try {
      input.setSelectionRange(len, len);
    }
    catch (e) { /* noop */ }
  }

  Drupal.behaviors.mediaLightTableDescription = {
    attach: function (context) {
      once('media-light-table-description', '.media-light-table-description-field', context).forEach(function (field) {
        var textEl = field.querySelector('.media-light-table-description-text');
        var input = field.querySelector('.media-light-table-description-input');
        if (!textEl || !input) {
          return;
        }

        // Never let interactions here select the media or drag it.
        ['click', 'mousedown', 'keydown', 'dragstart'].forEach(function (eventName) {
          field.addEventListener(eventName, function (e) {
            e.stopPropagation();
          }, true);
        });

        textEl.addEventListener('keydown', function (e) {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            enterEdit(field, textEl, input);
          }
        });

        field.addEventListener('click', function () {
          enterEdit(field, textEl, input);
        }, true);

        input.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            e.preventDefault();
            exitEdit(field, textEl, input, field.dataset.previous || '');
          }
          else if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
            e.preventDefault();
            save(field, textEl, input, field.dataset.previous || '');
          }
        });

        input.addEventListener('blur', function () {
          if (field.classList.contains('is-editing')) {
            save(field, textEl, input, field.dataset.previous || '');
          }
        });
      });
    },
  };
})(Drupal, once);
