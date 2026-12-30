// Développeurs Auditron X — interactions du site statique (aucun backend).

(function () {
  "use strict";

  // ---- Thème clair/sombre (persisté en localStorage) ----
  var root = document.documentElement;
  var toggle = document.getElementById("theme-toggle");

  function appliquerTheme(theme) {
    root.setAttribute("data-theme", theme);
    if (toggle) {
      toggle.textContent = theme === "dark" ? "☀️ Clair" : "🌙 Sombre";
    }
  }

  var stocke = null;
  try { stocke = localStorage.getItem("auditron-dev-theme"); } catch (e) { stocke = null; }
  var initial = stocke
    || (window.matchMedia && window.matchMedia("(prefers-color-scheme: dark)").matches ? "dark" : "light");
  appliquerTheme(initial);

  if (toggle) {
    toggle.addEventListener("click", function () {
      var prochain = root.getAttribute("data-theme") === "dark" ? "light" : "dark";
      appliquerTheme(prochain);
      try { localStorage.setItem("auditron-dev-theme", prochain); } catch (e) {}
    });
  }

  // ---- Onglets d'exemples de code ----
  document.querySelectorAll(".tabs").forEach(function (groupe) {
    groupe.querySelectorAll(".tab").forEach(function (bouton) {
      bouton.addEventListener("click", function () {
        var cible = bouton.getAttribute("data-tab");

        groupe.querySelectorAll(".tab").forEach(function (b) {
          b.classList.toggle("active", b === bouton);
        });

        // Les panneaux sont les frères qui suivent le groupe d'onglets.
        var parent = groupe.parentElement;
        parent.querySelectorAll(".tabpanel").forEach(function (panel) {
          panel.classList.toggle("active", panel.id === cible);
        });
      });
    });
  });
})();
