(function () {
  'use strict';

  var csrfToken = window.__adminCsrf;

  function postForm(url, formData) {
    formData.set('csrf_token', csrfToken);
    return fetch(url, { method: 'POST', body: formData })
      .then(function (res) { return res.json().catch(function () { return { success: false }; }); });
  }

  function showToast(message) {
    var toast = document.createElement('div');
    toast.textContent = message;
    toast.style.cssText = 'position:fixed;bottom:24px;left:50%;transform:translateX(-50%);' +
      'background:var(--text);color:var(--bg);padding:.6rem 1.1rem;border-radius:.6rem;font-size:12.5px;z-index:100;';
    document.body.appendChild(toast);
    setTimeout(function () { toast.remove(); }, 2500);
  }

  document.querySelectorAll('[data-toggle-role]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var newRole = btn.dataset.newRole;
      var verb = newRole === 'admin' ? 'Make this doctor an admin?' : 'Remove admin access from this doctor?';
      if (!window.confirm(verb)) return;
      var fd = new FormData();
      fd.set('doctor_id', btn.dataset.toggleRole);
      fd.set('role', newRole);
      postForm('/api/admin/save-doctor-role.php', fd).then(function (res) {
        if (res.success) window.location.reload();
        else showToast(res.error || 'Could not update role');
      });
    });
  });
})();
