// Yen Wrapped season: a festive "Wrapped" tab and a centered home-page card,
// both gone after WRAPPED_SEASON_END. Added to the QA build only (pipeline.yml),
// next to the Wrapped nav entry, so production never points at a /wrapped/ it
// doesn't have. After the season, delete this file, wrapped-season.css and the
// pipeline step: until then, the tab and card simply hide themselves.
(function () {
  var WRAPPED_SEASON_END = new Date("2027-01-16T00:00:00-08:00"); // through Jan 15, Pacific

  function wrappedLinks() {
    return document.querySelectorAll('a.md-tabs__link[href$="/wrapped/"], a.md-nav__link[href$="/wrapped/"]');
  }

  function endOfSeason() {
    wrappedLinks().forEach(function (a) {
      var item = a.closest("li");
      (item || a).remove();
    });
  }

  function festiveTab() {
    wrappedLinks().forEach(function (a) {
      a.classList.add("wrapped-season-tab");
      if (!a.querySelector(".wrapped-season-icon")) {
        var icon = document.createElement("span");
        icon.className = "wrapped-season-icon";
        icon.setAttribute("aria-hidden", "true");
        icon.textContent = "❄";
        a.prepend(icon);
      }
    });
  }

  function homeCard() {
    var content = document.getElementById("contentDiv");
    if (!content || document.getElementById("wrapped-season-card")) return;
    var card = document.createElement("section");
    card.id = "wrapped-season-card";
    card.setAttribute("aria-labelledby", "wrapped-season-heading");
    card.innerHTML =
      '<p class="wrapped-season-kicker"><span aria-hidden="true">❄</span> Yen Wrapped · Dec 2025 – Nov 2026</p>' +
      '<h2 id="wrapped-season-heading">Your year on the Yens is here</h2>' +
      "<p>Your computing, GPUs, storage, coding agents and the people you worked with, in one page. " +
      "Sign in with Stanford to see yours.</p>" +
      '<a class="wrapped-season-button" href="/wrapped/">See your Wrapped</a>';
    content.prepend(card);
  }

  document.addEventListener("DOMContentLoaded", function () {
    // After home.js has moved the tabs and built #contentDiv (its handler runs later in the same tick).
    setTimeout(function () {
      if (new Date() >= WRAPPED_SEASON_END) {
        endOfSeason();
        return;
      }
      festiveTab();
      homeCard();
    }, 0);
  });
})();
