(function ($) {
  function updateSelectedSlidesInput() {
    var ids = [];
    $("#dcss-selected-slides .dcss-slide-card").each(function () {
      ids.push($(this).data("slide-id"));
    });
    $("#dcss_selected_slides_input").val(ids.join(","));
  }

  function bindTabs() {
    $(".dcss-tab-link").on("click", function () {
      var target = $(this).data("tab");
      $(".dcss-tab-link").removeClass("is-active");
      $(this).addClass("is-active");
      $(".dcss-tab-panel").removeClass("is-active");
      $("#" + target).addClass("is-active");
    });
  }

  function bindDeviceTabs() {
    $(".dcss-device-tab-link").on("click", function () {
      var target = $(this).data("device-tab");
      $(".dcss-device-tab-link").removeClass("is-active");
      $(this).addClass("is-active");
      $(".dcss-device-tab-panel").removeClass("is-active");
      $("#" + target).addClass("is-active");
    });
  }

  function bindColorPickers() {
    $(".dcss-color").each(function () {
      var $input = $(this);
      if ($input.data("dcssColorInit")) return;
      $input.wpColorPicker();
      $input.data("dcssColorInit", true);
    });
  }

  function bindMediaButtons() {
    $(".dcss-media-btn").on("click", function () {
      var $btn = $(this);
      var $input = $btn.siblings(".dcss-media-input");
      var frame = wp.media({
        title: "Wybierz obraz",
        button: { text: "Użyj obrazu" },
        multiple: false,
      });
      frame.on("select", function () {
        var attachment = frame.state().get("selection").first().toJSON();
        $input.val(attachment.url).trigger("change");
      });
      frame.open();
    });
  }

  function bindSortablePanels() {
    $(".dcss-sortable").sortable({
      connectWith: ".dcss-sortable",
      placeholder: "dcss-sortable-placeholder",
      stop: function () {
        var selectedIds = {};
        $("#dcss-selected-slides .dcss-slide-card").each(function () {
          selectedIds[$(this).data("slide-id")] = true;
        });
        $("#dcss-available-slides .dcss-slide-card").each(function () {
          if (selectedIds[$(this).data("slide-id")]) {
            $(this).remove();
          }
        });
        updateSelectedSlidesInput();
      },
    });
  }

  function renderCard(item) {
    return (
      '<div class="dcss-slide-card" data-slide-id="' +
      item.id +
      '">' +
      '<img src="' +
      item.thumb +
      '" alt="" />' +
      "<div><strong>" +
      item.title +
      "</strong>" +
      '<div class="dcss-meta">' +
      item.date +
      " | ID: " +
      item.id +
      '</div><small>Przeciągnij do góry</small></div></div>'
    );
  }

  function bindSlideSearch() {
    var timeout;
    $("#dcss-slide-search").on("input", function () {
      var q = $(this).val().trim();
      clearTimeout(timeout);
      timeout = setTimeout(function () {
        if (q.length < (dcssAdmin.searchMinChars || 3)) {
          return;
        }
        var exclude = $("#dcss_selected_slides_input").val();
        $.get(dcssAdmin.ajaxUrl, {
          action: "dcss_search_slides",
          nonce: dcssAdmin.nonce,
          q: q,
          exclude: exclude,
        }).done(function (response) {
          if (!response || !response.success) return;
          var html = "";
          response.data.items.forEach(function (item) {
            html += renderCard(item);
          });
          $("#dcss-available-slides").html(html);
        });
      }, 250);
    });
  }

  $(function () {
    bindTabs();
    bindDeviceTabs();
    bindColorPickers();
    bindMediaButtons();
    bindSortablePanels();
    bindSlideSearch();
    updateSelectedSlidesInput();
  });
})(jQuery);
