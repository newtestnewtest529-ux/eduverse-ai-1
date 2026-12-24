(() => {
  if (!token || !tenant) return;
  const { element } = operationsEditor;
  const panel = document.querySelector('#notifications');
  const list = document.querySelector('#notifications-list');
  const status = document.querySelector('#notifications-status');
  const previous = document.querySelector('#notifications-prev');
  const next = document.querySelector('#notifications-next');
  let page = 1;
  async function render() {
    status.textContent = 'Loading notifications…';
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/notifications?page=' + page);
      list.replaceChildren();
      status.textContent = data.length ? '' : 'No personal notifications.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const row of data) {
        const item = element('article', '');
        item.className = 'operations-card';
        const date = new Date(row.created_at.replace(' ', 'T') + 'Z').toLocaleString();
        const state = element('small', (row.read_at ? 'Read · ' : 'Unread · ') + date);
        item.append(element('h3', row.title), element('p', row.body), state);
        if (!row.read_at) {
          const button = element('button', 'Mark notification as read');
          button.type = 'button';
          button.className = 'text-button';
          button.onclick = async () => {
            button.disabled = true;
            try {
              await api('/notifications/' + row.id + '/read', { method: 'PUT' });
              state.textContent = 'Read · ' + date;
              button.remove();
            } catch (failure) {
              notify(failure.message);
              button.disabled = false;
            }
          };
          item.append(button);
        }
        list.append(item);
      }
    } catch (failure) {
      status.textContent = failure.message;
    }
  }
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    if (role !== 'student') return;
    panel.hidden = false;
    return render();
  }).catch(failure => notify(failure.message));
})();
