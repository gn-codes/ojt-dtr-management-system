(function () {
  'use strict';

  // Confirmation prompt for consequential actions: <form data-confirm="Message">
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute && form.getAttribute('data-confirm');
    // A submit button may carry its own message: <button data-confirm="...">
    var btn = ev.submitter;
    if (btn && btn.getAttribute('data-confirm')) { msg = btn.getAttribute('data-confirm'); }
    if (msg && !window.confirm(msg)) { ev.preventDefault(); }
  });

  // Attendance form: show time fields for Present, reason field for Absent.
  var radios = document.querySelectorAll('input[name="status"]');
  var presentBox = document.getElementById('present-fields');
  var absentBox = document.getElementById('absent-fields');
  function syncStatus() {
    var checked = document.querySelector('input[name="status"]:checked');
    if (!presentBox || !absentBox) { return; }
    var isAbsent = checked && checked.value === 'absent';
    presentBox.hidden = isAbsent;
    absentBox.hidden = !isAbsent;
    presentBox.querySelectorAll('input').forEach(function (i) { i.disabled = isAbsent; });
    absentBox.querySelectorAll('input,textarea').forEach(function (i) { i.disabled = !isAbsent; });
  }
  radios.forEach(function (r) { r.addEventListener('change', syncStatus); });
  syncStatus();

  // Account form: show student fields only for the Student role.
  var roleSel = document.querySelector('select[data-role-toggle]');
  if (roleSel) {
    roleSel.addEventListener('change', function () {
      var box = document.getElementById(roleSel.getAttribute('data-role-toggle'));
      if (box) { box.hidden = roleSel.value !== 'student'; }
    });
  }

  // Required-hours field and similar: prevent double submit
  document.querySelectorAll('form[data-once]').forEach(function (f) {
    f.addEventListener('submit', function () {
      f.querySelectorAll('button[type=submit]').forEach(function (b) { setTimeout(function () { b.disabled = true; }, 0); });
    });
  });
})();
