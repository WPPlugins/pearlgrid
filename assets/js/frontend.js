(function () {
  function bind(wrap) {
    if (wrap.getAttribute("data-bound") === "1") return;
    wrap.setAttribute("data-bound", "1");

    var button = wrap.querySelector(".pearlgrid__load");
    if (!button) return;

    button.addEventListener("click", function () {
      var config = window.pearlgridData || {};
      var grid = wrap.querySelector(".pearlgrid");
      var page = parseInt(wrap.getAttribute("data-page") || "1", 10) + 1;
      button.disabled = true;
      button.textContent = config.loading || "Loading…";

      var body = new FormData();
      body.append("action", "pearlgrid_load");
      body.append("nonce", config.nonce || "");
      body.append("grid", wrap.getAttribute("data-grid") || "");
      body.append("page", String(page));
      body.append("per_page", wrap.getAttribute("data-per-page") || "6");
      body.append("orderby", wrap.getAttribute("data-orderby") || "date");
      body.append("order", wrap.getAttribute("data-order") || "DESC");
      body.append("seed", wrap.getAttribute("data-seed") || "1");

      fetch(config.ajaxUrl || "", {
        method: "POST",
        credentials: "same-origin",
        body: body,
      })
        .then(function (response) {
          return response.json();
        })
        .then(function (json) {
          if (!json || !json.success) throw new Error("load");
          if (grid) grid.insertAdjacentHTML("beforeend", json.data.html || "");
          wrap.setAttribute("data-page", String(page));
          if (!json.data.hasMore) {
            var holder = wrap.querySelector(".pearlgrid__more");
            if (holder) {
              holder.innerHTML = '<p class="pearlgrid__end">' + (config.end || "All posts shown") + "</p>";
            }
          } else {
            button.disabled = false;
            button.textContent = config.load || "Load more";
          }
        })
        .catch(function () {
          button.disabled = false;
          button.textContent = config.error || "Could not load more posts.";
        });
    });
  }

  function init() {
    Array.prototype.forEach.call(document.querySelectorAll(".pearlgrid-wrap"), bind);
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }
})();
