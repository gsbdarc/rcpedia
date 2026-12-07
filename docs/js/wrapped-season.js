// Yen Wrapped season: the red snowflake "Wrapped" tab, and a festive card on
// the home page (cardinal, falling snow, a See your Wrapped button). Both go
// away after WRAPPED_SEASON_END. Added to the QA build only (pipeline.yml),
// next to the Wrapped nav entry, so production never points at a /wrapped/
// it doesn't have. Each year, update the dates and text below
// (gsbdarc/yen-wrapped, docs/runbook.md).
(function () {
  var WRAPPED_SEASON_END = new Date("2027-01-16T00:00:00-08:00"); // through Jan 15, Pacific

  var CARD = {
    kicker: "Yen Wrapped · Dec 2025 – Nov 2026",
    title: "Thanks for computing with us!",
    text: "A year of compute on the Yens, wrapped up for you: your Slurm jobs, GPUs, tools, storage and the people you worked with.",
    note: "Reports are made for everyone who used the Yens on at least 15 days, or ran at least 50 core-hours of jobs, and for faculty with a Yen account. Available through January 15, 2027.",
    ctaText: "See my Wrapped 🎁",
    // Straight to Stanford sign-in and then the person's own report.
    ctaLink: "/wrapped/protected.php"
  };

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

  function el(tag, classes, text) {
    var node = document.createElement(tag);
    if (classes) node.className = classes;
    if (text) node.textContent = text;
    return node;
  }

  function homeCard() {
    var content = document.getElementById("contentDiv");
    // A live event card from home.js keeps the top spot; Wrapped goes under it.
    if (!content || document.getElementById("wrapped-season-card")) return;
    var card = el("section");
    card.id = "wrapped-season-card";
    card.setAttribute("aria-labelledby", "wrapped-season-heading");

    var snow = el("div", "wrapped-season-snow");
    snow.setAttribute("aria-hidden", "true");
    card.appendChild(snow);

    var kicker = el("p", "wrapped-season-kicker");
    var flake = el("span", "", "❄ ");
    flake.setAttribute("aria-hidden", "true");
    kicker.appendChild(flake);
    kicker.appendChild(document.createTextNode(CARD.kicker));
    card.appendChild(kicker);

    var h = el("h2", "", CARD.title);
    h.id = "wrapped-season-heading";
    card.appendChild(h);
    card.appendChild(el("p", "", CARD.text));
    card.appendChild(el("p", "wrapped-season-note", CARD.note));

    var cta = el("a", "wrapped-season-button", CARD.ctaText);
    cta.href = CARD.ctaLink;
    card.appendChild(cta);

    var event = document.getElementById("eventFeature");
    if (event) event.after(card); else content.prepend(card);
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
