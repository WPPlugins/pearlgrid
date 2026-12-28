(function () {
  function copyFrom(fieldId, buttonId) {
    var field = document.getElementById(fieldId);
    var button = document.getElementById(buttonId);
    if (!field || !button) return;
    button.addEventListener("click", function () {
      var text = field.value;
      var label = button.getAttribute("data-label") || button.textContent;
      button.setAttribute("data-label", label);
      var finish = function () {
        button.textContent = "Copied";
        window.setTimeout(function () {
          button.textContent = label;
        }, 1600);
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(finish).catch(function () {
          field.focus();
          field.select();
          document.execCommand("copy");
          finish();
        });
        return;
      }
      field.focus();
      field.select();
      document.execCommand("copy");
      finish();
    });
  }

  copyFrom("pearlgrid-shortcode", "pearlgrid-copy");
  copyFrom("pearlgrid-shortcode-locked", "pearlgrid-copy-locked");

  Array.prototype.forEach.call(document.querySelectorAll("[data-pearlgrid-color]"), function (picker) {
    var hex = picker.parentNode && picker.parentNode.querySelector("[data-pearlgrid-hex]");
    if (!hex) return;
    picker.addEventListener("input", function () {
      hex.value = picker.value;
    });
    hex.addEventListener("input", function () {
      var value = hex.value.trim();
      if (/^#([0-9a-f]{6})$/i.test(value)) {
        picker.value = value;
      }
    });
  });
})();
