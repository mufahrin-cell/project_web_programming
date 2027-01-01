document.addEventListener('DOMContentLoaded', () => {
  // Collapsible mobile/tablet sidebar
  const menuBtn = document.getElementById('menuToggleBtn');
  const sidebar = document.getElementById('sidebar');
  const scrim = document.getElementById('sidebarScrim');

  const toggleSidebar = (forceOpen) => {
    if (!sidebar || !scrim) return;
    const isOpen = typeof forceOpen === 'boolean'
      ? forceOpen
      : !sidebar.classList.contains('sidebar-open');
    sidebar.classList.toggle('sidebar-open', isOpen);
    scrim.classList.toggle('hidden', !isOpen);
    if (menuBtn) {
      menuBtn.setAttribute('aria-expanded', String(isOpen));
    }
  };

  if (menuBtn) menuBtn.addEventListener('click', () => toggleSidebar());
  if (scrim) scrim.addEventListener('click', () => toggleSidebar(false));

  // Password show/hide toggles
  document.querySelectorAll('[data-toggle-password]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = document.getElementById(btn.dataset.togglePassword);
      if (!target) return;
      const show = target.type === 'password';
      target.type = show ? 'text' : 'password';
      btn.textContent = show ? 'Hide' : 'Show';
    });
  });

  // Confirmation dialogs for sensitive state updates
  document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      if (!window.confirm(form.dataset.confirm)) {
        event.preventDefault();
      }
    });
  });

  // Date-range validation helper (forms using data-date-range)
  document.querySelectorAll('form[data-date-range]').forEach((form) => {
    form.addEventListener('submit', (event) => {
      const start = form.querySelector('[name="from"]')?.value || '';
      const end = form.querySelector('[name="to"]')?.value || '';
      if (start && end && start > end) {
        event.preventDefault();
        window.alert('The start date cannot be later than the end date.');
      }
    });
  });

  // Basic password confirmation check on registration form
  const registerForm = document.getElementById('registerForm');
  if (registerForm) {
    registerForm.addEventListener('submit', (event) => {
      const password = registerForm.querySelector('[name="password"]')?.value || '';
      const confirm = registerForm.querySelector('[name="confirm_password"]')?.value || '';
      const phone = (registerForm.querySelector('[name="phone"]')?.value || '').trim();

      if (phone && !/^[0-9+\-]+$/.test(phone)) {
        event.preventDefault();
        window.alert('Phone number may contain only digits, +, and -.');
        return;
      }
      if (password !== confirm) {
        event.preventDefault();
        window.alert('Passwords do not match.');
      }
    });
  }
});
