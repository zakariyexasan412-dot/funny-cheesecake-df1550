document.addEventListener('DOMContentLoaded', () => {
  const l = document.documentElement.lang || 'en';
  document.querySelectorAll('[data-en][data-so]').forEach(e => {
    e.textContent = e.dataset[l] || e.dataset.en;
  });

  const roleSelect = document.getElementById('role');
  const groupWrap = document.getElementById('group');
  if (roleSelect && groupWrap) {
    const syncGroup = () => {
      groupWrap.style.display = roleSelect.value === 'donor' ? 'flex' : 'none';
    };
    roleSelect.addEventListener('change', syncGroup);
    syncGroup();
  }

  document.querySelectorAll('form').forEach(form => {
    form.addEventListener('submit', () => {
      const btn = form.querySelector('button[type="submit"]:not(.no-lock), button:not([type]):not(.no-lock)');
      if (btn && !btn.dataset.submitted) {
        btn.dataset.submitted = '1';
        setTimeout(() => { btn.disabled = true; }, 10);
      }
    });
  });
});
