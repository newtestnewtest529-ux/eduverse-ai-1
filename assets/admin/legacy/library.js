(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#library');
  const toggle = document.querySelector('#library-toggle');
  const book = document.querySelector('#library-book');
  const issue = document.querySelector('#library-issue');
  const inventory = document.createElement('button');
  inventory.type = 'button';
  inventory.className = 'text-button';
  inventory.textContent = 'View copy inventory';
  inventory.hidden = true;
  issue.after(inventory);
  const reservations = document.createElement('button');
  reservations.type = 'button';
  reservations.className = 'text-button';
  reservations.textContent = 'View reservations';
  reservations.hidden = true;
  inventory.after(reservations);
  const fines = document.createElement('button');
  fines.type = 'button';
  fines.className = 'text-button';
  fines.textContent = 'View library fines';
  fines.hidden = true;
  reservations.after(fines);
  const exportReport = document.createElement('button');
  exportReport.type = 'button';
  exportReport.className = 'text-button';
  exportReport.hidden = true;
  fines.after(exportReport);
  const exportFormatLabel = element('label', 'Report format');
  exportFormatLabel.className = 'form-field';
  const exportFormat = document.createElement('select');
  exportFormat.setAttribute('aria-label', 'Library report format');
  for (const [value, label] of [['csv', 'CSV'], ['pdf', 'PDF'], ['xlsx', 'Excel']]) exportFormat.add(new Option(label, value));
  exportFormatLabel.append(exportFormat);
  exportFormatLabel.hidden = true;
  exportReport.before(exportFormatLabel);
  const search = document.querySelector('#library-search');
  const status = document.querySelector('#library-status');
  const list = document.querySelector('#library-list');
  const previous = document.querySelector('#library-prev');
  const next = document.querySelector('#library-next');
  let resource = 'books';
  let page = 1;
  let manager = false;
  let canManageFines = false;
  let canReserve = false;
  let version = 0;
  const save = (suffix, data, method = 'POST') => api('/library/' + suffix, { method, body: JSON.stringify(data) });
  function action(title, callback) {
    const button = element('button', title);
    button.className = 'text-button';
    button.type = 'button';
    button.onclick = callback;
    return button;
  }
  async function render() {
    const request = ++version;
    exportReport.hidden = !['loans', 'fines'].includes(resource);
    exportFormatLabel.hidden = exportReport.hidden;
    exportReport.textContent = (resource === 'fines' ? 'Export fines ' : 'Export loan history ') + exportFormat.selectedOptions[0].text;
    status.textContent = 'Loading library…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const query = new URLSearchParams({ page });
      if (resource === 'books') query.set('search', search.elements.search.value.trim());
      const { data, meta } = await api('/library/' + resource + '?' + query);
      if (version !== request) return;
      if (page > 1 && !data.length) { page--; return render(); }
      const empty = { books: 'No books found.', copies: 'No copies in inventory.', reservations: 'No active reservations.', fines: 'No library fines.', loans: 'No loans to show.' };
      status.textContent = data.length ? '' : empty[resource];
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const record of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        card.append(element('h3', record.title));
        if (resource === 'books') {
          const details = [record.author, record.category, record.isbn ? 'ISBN ' + record.isbn : ''].filter(Boolean);
          if (details.length) card.append(element('p', details.join(' · ')));
          if (canReserve) card.append(action('Reserve book', () => open('Reserve library book', [
            element('p', record.title), ...(manager ? [field('student_number', 'Student or learner number', 'text', { max: 60 })] : []),
          ], 'Confirm reservation', data => save('reservations', { ...data, book_id: Number(record.id) }), async () => {
            resource = 'reservations';
            toggle.textContent = 'View book catalog';
            search.hidden = true;
            page = 1;
            await render();
          })));
          if (manager) card.append(action('Edit book', () => open('Edit library book', [
            field('title', 'Book title', 'text', { max: 220, value: record.title }),
            field('author', 'Author (optional)', 'text', { optional: true, max: 180, value: record.author ?? '' }),
            field('isbn', 'ISBN (optional)', 'text', { optional: true, max: 20, value: record.isbn ?? '' }),
            field('category', 'Category (optional)', 'text', { optional: true, max: 100, value: record.category ?? '' }),
          ], 'Save book changes', data => save('books/' + record.id, {
            ...data, revision: Number(record.revision),
          }, 'PUT'), render)));
          if (manager) card.append(action('Add copy', () => open('Add copy', [
            element('p', record.title), field('barcode', 'Copy barcode', 'text', { max: 80 }),
          ], 'Save copy', data => save('copies', { ...data, book_id: record.id }), render)));
        } else if (resource === 'fines') {
          card.append(element('p', (manager ? record.display_name + ' · ' : '') + record.currency + ' ' + record.amount
            + ' · Outstanding ' + record.balance + ' · ' + (record.waived_at ? 'Waived' : record.invoice_status)));
          card.append(element('p', record.overdue_days + ' chargeable days · Daily rate ' + record.daily_rate
            + ' · Grace days ' + record.grace_days + ' · Cap ' + record.cap_amount));
          if (record.waived_at) card.append(element('p', 'Waiver reason · ' + record.waiver_reason));
          card.append(action('View fine invoice', () => document.dispatchEvent(new CustomEvent('finance:open-invoice', { detail: { id: record.invoice_id } }))));
          if (canManageFines && !record.waived_at && Number(record.paid) === 0) card.append(action('Waive fine', () => open('Waive library fine', [
            element('p', record.title + ' · ' + record.currency + ' ' + record.amount), field('reason', 'Waiver reason', 'textarea', { max: 1000 }),
          ], 'Confirm waiver', data => save('fines/' + record.id + '/waive', data, 'PUT'), render)));
        } else if (resource === 'reservations') {
          card.append(element('p', 'Queue position ' + record.position + (manager ? ' · ' + record.display_name + ' · ' + record.student_number : '')));
          card.append(action('Cancel reservation', () => open('Cancel library reservation', [element('p', record.title)],
            'Confirm cancellation', () => save('reservations/' + record.id, {}, 'DELETE'), render)));
        } else if (resource === 'copies') {
          card.append(element('p', record.barcode + ' · ' + record.status));
          if (record.status === 'loaned') card.append(element('p', 'Return the active loan before editing this copy.'));
          else card.append(action('Edit copy', () => open('Edit library copy', [
            element('p', record.title), field('barcode', 'Copy barcode', 'text', { max: 80, value: record.barcode }),
            field('status', 'Copy status', 'select', { choices: [['available', 'Available'], ['lost', 'Lost'], ['withdrawn', 'Withdrawn']], value: record.status }),
          ], 'Save copy changes', data => save('copies/' + record.id, { ...data, revision: Number(record.revision) }, 'PUT'), render)));
        } else {
          const due = record.due_at.slice(0, 10);
          const state = record.returned_at ? 'Returned ' + record.returned_at.slice(0, 10)
            : due < new Date().toISOString().slice(0, 10) ? 'Overdue since ' + due : 'Due ' + due;
          card.append(element('p', [record.barcode, ...(manager ? [record.display_name] : []), state].join(' · ')));
          if (canManageFines && record.returned_at) card.append(action('Assess overdue fine', () => open('Assess overdue fine', [
            element('p', record.title + ' · Due ' + due + ' · Returned ' + record.returned_at.slice(0, 10)),
            element('p', 'Charges use overdue UTC calendar days after the grace period, limited by the cap. Saving issues a Finance invoice.'),
            field('daily_rate', 'Daily fine rate', 'text', { value: '1.00', max: 13 }),
            field('grace_days', 'Grace days', 'text', { value: '0', max: 3 }),
            field('cap_amount', 'Maximum fine', 'text', { value: '100.00', max: 13 }),
            field('currency', 'Fine currency', 'select', { choices: ['INR', 'USD', 'EUR', 'GBP'].map(value => [value, value]), value: 'INR' }),
          ], 'Issue fine invoice', data => save('loans/' + record.id + '/fine', { ...data, grace_days: Number(data.grace_days) }), async () => {
            resource = 'fines'; toggle.textContent = 'View book catalog'; search.hidden = true; page = 1; await render();
          })));
          if (manager && !record.returned_at) card.append(action('Return copy', () => open('Return library copy', [
            element('p', record.title + ' · ' + record.barcode),
          ], 'Confirm return', () => save('loans/' + record.id + '/return', {}, 'PUT'), render)));
          if (manager && !record.returned_at) card.append(action('Renew loan', () => open('Renew library loan', [
            element('p', record.title + ' · ' + record.barcode),
            element('p', 'Current due date ' + due), field('due_on', 'New due date', 'date'),
          ], 'Save renewal', data => save('loans/' + record.id + '/renew', {
            ...data, expected_due_at: record.due_at,
          }, 'PUT'), render)));
        }
        list.append(card);
      }
    } catch (failure) {
      if (version === request) status.textContent = failure.message;
    }
  }
  toggle.onclick = () => {
    resource = resource === 'books' ? 'loans' : 'books';
    toggle.textContent = resource === 'books' ? 'View loans' : 'View book catalog';
    search.hidden = resource !== 'books';
    page = 1;
    return render();
  };
  inventory.onclick = () => {
    resource = 'copies';
    toggle.textContent = 'View book catalog';
    search.hidden = true;
    page = 1;
    return render();
  };
  reservations.onclick = () => {
    resource = 'reservations';
    toggle.textContent = 'View book catalog';
    search.hidden = true;
    page = 1;
    return render();
  };
  fines.onclick = () => {
    resource = 'fines'; toggle.textContent = 'View book catalog'; search.hidden = true; page = 1; return render();
  };
  exportFormat.onchange = () => { exportReport.textContent = (resource === 'fines' ? 'Export fines ' : 'Export loan history ') + exportFormat.selectedOptions[0].text; };
  exportReport.onclick = () => downloadAssessmentReport('/library/reports/' + resource + '?format=' + exportFormat.value, 'library-' + resource + '.' + exportFormat.value, exportReport);
  document.querySelector('#fees-dialog').addEventListener('close', () => { if (resource === 'fines') render(); });
  book.onclick = () => open('Add book', [
    field('title', 'Book title', 'text', { max: 220 }),
    field('author', 'Author (optional)', 'text', { optional: true, max: 180 }),
    field('isbn', 'ISBN (optional)', 'text', { optional: true, max: 20 }),
    field('category', 'Category (optional)', 'text', { optional: true, max: 100 }),
  ], 'Save book', data => save('books', data), async () => {
    if (resource === 'loans') return toggle.onclick();
    search.reset();
    page = 1;
    await render();
  });
  issue.onclick = () => open('Issue library loan', [
    field('barcode', 'Copy barcode', 'text', { max: 80 }),
    field('student_number', 'Student or learner number', 'text', { max: 60 }),
    field('due_on', 'Due date', 'date'),
  ], 'Issue loan', data => save('loans', data), async () => {
    if (resource === 'books') return toggle.onclick();
    page = 1;
    await render();
  });
  search.onsubmit = event => { event.preventDefault(); page = 1; return render(); };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    manager = ['organization_owner', 'platform_admin', 'librarian'].includes(role);
    const financeEnabled = window.adminPortal?.modules().modules.find(module => module.key === 'finance')?.enabled !== false;
    canManageFines = ['organization_owner', 'platform_admin'].includes(role) && financeEnabled;
    canReserve = manager || role === 'student';
    reservations.hidden = !canReserve;
    fines.hidden = !canReserve || !financeEnabled;
    if (!manager && !['student', 'teacher'].includes(role)) return;
    book.hidden = issue.hidden = !manager;
    inventory.hidden = !manager;
    panel.hidden = false;
    document.querySelector('a[href="#library"]').hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
