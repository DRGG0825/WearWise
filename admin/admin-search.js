document.querySelectorAll('[data-filter-select]').forEach((input) => {
  const select = document.getElementById(input.dataset.filterSelect);
  if (!select) return;
  input.addEventListener('input', () => {
    const query = input.value.trim().toLocaleLowerCase();
    [...select.options].forEach((option) => { option.hidden = !option.textContent.toLocaleLowerCase().includes(query); });
  });
});

document.querySelectorAll('[data-filter-table]').forEach((input) => {
  const rows = [...document.querySelectorAll(`[data-filter-group="${input.dataset.filterTable}"]`)];
  const controls = document.querySelector(`[data-pagination="${input.dataset.filterTable}"]`);
  const size = Number(input.dataset.pageSize) || 0;
  const selectedIndex = rows.findIndex((row) => row.dataset.productId === input.dataset.selectedProduct);
  let page = size && selectedIndex >= 0 ? Math.floor(selectedIndex / size) + 1 : 1;
  const render = () => {
    const query = input.value.trim().toLocaleLowerCase();
    const matches = rows.filter((row) => row.dataset.searchText.toLocaleLowerCase().includes(query));
    const totalPages = size ? Math.max(1, Math.ceil(matches.length / size)) : 1;
    page = Math.min(Math.max(page, 1), totalPages);
    const visible = new Set(size ? matches.slice((page - 1) * size, page * size) : matches);
    rows.forEach((row) => { row.hidden = !visible.has(row); });
    if (controls && size) {
      const first = matches.length ? (page - 1) * size + 1 : 0;
      const last = Math.min(page * size, matches.length);
      controls.querySelector('[data-page-info]').textContent = `Showing ${first}–${last} of ${matches.length} products`;
      controls.querySelector('[data-page-label]').textContent = `Page ${page} of ${totalPages}`;
      controls.querySelector('[data-page-previous]').disabled = page <= 1;
      controls.querySelector('[data-page-next]').disabled = page >= totalPages;
    }
  };
  input.addEventListener('input', () => { page = 1; render(); });
  controls?.querySelector('[data-page-previous]')?.addEventListener('click', () => { page--; render(); });
  controls?.querySelector('[data-page-next]')?.addEventListener('click', () => { page++; render(); });
  render();
});
