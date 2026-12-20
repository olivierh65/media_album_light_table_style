/**
 * @file
 * "Add existing media" block in the light table editor.
 *
 * The entity browser element updates its hidden target input and triggers
 * "entity_browser_value_updated" once entities are selected. Keep the
 * selection counter in sync so editors know what will be attached.
 */

(function (Drupal, once) {
  "use strict";

  function updateSummary(form) {
    var summary = form.querySelector(".media-light-table-add-existing-selected");
    if (!summary) {
      return;
    }
    var target = form.querySelector("input.eb-target");
    var count = 0;
    if (target && target.value) {
      var ids = target.value.trim();
      count = ids ? ids.split(/\s+/).length : 0;
    }
    if (count === 0) {
      summary.textContent = summary.getAttribute("data-empty-text") || "";
      return;
    }
    summary.textContent = Drupal.formatPlural(
      count,
      "1 media selected.",
      "@count media selected."
    );
  }

  Drupal.behaviors.mediaLightTableAddExisting = {
    attach: function (context) {
      once("media-light-table-add-existing", ".media-light-table-add-existing-form", context).forEach(function (form) {
        var $form = window.jQuery(form);

        // entity_browser.common.js triggers this on the hidden target input.
        $form.on("entity_browser_value_updated", function () {
          updateSummary(form);
        });

        // Initialise the counter (e.g. after an AJAX form rebuild).
        updateSummary(form);
      });
    },
  };
})(Drupal, once);
