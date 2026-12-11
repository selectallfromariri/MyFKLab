/* MyFKLab - layout.js
   Behaviour shared by every page. Loaded automatically by footer.php. */

(function () {
  'use strict';

  var body = document.body;

  // ---- Mobile sidebar: open / close ----
  var menuBtn = document.getElementById('menuBtn');
  var backdrop = document.getElementById('sidebarBackdrop');

  function setSidebar(open) {
    body.classList.toggle('sidebar-open', open);
    if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  if (menuBtn) {
    menuBtn.addEventListener('click', function () {
      setSidebar(!body.classList.contains('sidebar-open'));
    });
  }
  if (backdrop) {
    backdrop.addEventListener('click', function () { setSidebar(false); });
  }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setSidebar(false);
  });

  // ---- Confirm before a destructive action ----
  // Usage: <form data-confirm="Delete this venue?"> or <a data-confirm="...">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });
  document.addEventListener('click', function (e) {
    var link = e.target.closest('a[data-confirm]');
    if (link && !window.confirm(link.getAttribute('data-confirm'))) e.preventDefault();
  });

  // ---- Dismiss alerts ----
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.alert-close');
    if (btn) btn.closest('.alert').remove();
  });

  // Success messages fade away on their own; errors stay until dismissed.
  var success = document.querySelectorAll('.alert-success');
  if (success.length) {
    setTimeout(function () {
      success.forEach(function (el) { el.remove(); });
    }, 6000);
  }
})();
