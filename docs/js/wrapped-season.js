// Yen Wrapped season: a festive "Wrapped" tab, and the home page's featured
// card (the #eventFeature card home.js uses for events, styled by home.css)
// pointing at /wrapped/. Both go away after WRAPPED_SEASON_END. Added to the
// QA build only (pipeline.yml), next to the Wrapped nav entry, so production
// never points at a /wrapped/ it doesn't have. Each year, update the dates
// and text below (gsbdarc/yen-wrapped, docs/runbook.md).
(function () {
  var WRAPPED_SEASON_END = new Date("2027-01-16T00:00:00-08:00"); // through Jan 15, Pacific

  var FEATURE = {
    eyebrow: "❄ Yen Wrapped · Dec 2025 – Nov 2026",
    title: "Thanks for computing with us!",
    paragraphs: [
      "A year of compute on the Yens, wrapped up for you: your Slurm jobs, GPUs, tools, storage and the people you worked with.",
      "Reports are made for everyone who used the Yens on at least 15 days, or ran at least 50 core-hours of jobs."
    ],
    details: [
      { icon: "📅", text: "Dec 1, 2025 – Nov 30, 2026" },
      { icon: "⏳", text: "Available through January 15, 2027" }
    ],
    ctaText: "See your Wrapped",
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

  // Same markup as home.js's featuredEvent card, so it picks up home.css.
  function homeFeature() {
    var content = document.getElementById("contentDiv");
    // A live event card from home.js keeps the slot; Wrapped waits for it to expire.
    if (!content || document.getElementById("eventFeature")) return;
    var card = el("section");
    card.id = "eventFeature";
    card.classList.add("wrapped-season-feature");

    var head = el("div", "event-text event-head");
    head.appendChild(el("div", "event-eyebrow", FEATURE.eyebrow));
    head.appendChild(el("h2", "event-title", FEATURE.title));

    var body = el("div", "event-text event-body");
    FEATURE.paragraphs.forEach(function (t) { body.appendChild(el("p", "", t)); });

    var panel = el("div", "event-panel");
    var list = el("ul", "event-details");
    FEATURE.details.forEach(function (d) {
      var li = el("li");
      var icon = el("span", "event-icon", d.icon);
      icon.setAttribute("aria-hidden", "true");
      li.appendChild(icon);
      li.appendChild(el("span", "", d.text));
      list.appendChild(li);
    });
    panel.appendChild(list);

    var cta = el("a", "event-cta");
    cta.href = FEATURE.ctaLink;
    cta.appendChild(el("span", "", FEATURE.ctaText));
    var chevron = el("span", "inline-icon");
    chevron.style.mask = "url('/assets/svg/right-chevron.svg') no-repeat center";
    cta.appendChild(chevron);
    panel.appendChild(cta);

    card.appendChild(head);
    card.appendChild(panel);
    card.appendChild(body);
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
      homeFeature();
    }, 0);
  });
})();
