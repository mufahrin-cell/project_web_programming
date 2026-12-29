document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('.portal-content table').forEach((table) => {
    const heads = [...table.querySelectorAll('thead th')].map((th) => th.textContent.trim());
    if (!heads.length) return;
    table.classList.add('cards');
    const rows = [...table.querySelectorAll('tbody tr')];
    rows.forEach((tr) => [...tr.children].forEach((td, i) => {
      if (td.colSpan === 1 && heads[i]) td.dataset.label = heads[i];
    }));
    if (rows.length > 4) {
      const box = document.createElement('input');
      box.type = 'search';
      box.className = 'table-search';
      box.placeholder = 'Search this list';
      box.setAttribute('aria-label', 'Search this list');
      box.addEventListener('input', () => {
        const q = box.value.toLowerCase();
        rows.forEach((tr) => { tr.hidden = !tr.textContent.toLowerCase().includes(q); });
      });
      table.before(box);
    }
  });
});
