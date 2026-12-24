(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const compose = document.querySelector('#message-new');
  const list = document.querySelector('#message-list');
  const status = document.querySelector('#message-status');
  const previous = document.querySelector('#message-prev');
  const next = document.querySelector('#message-next');
  let page = 1;
  function write(reply) {
    const target = reply ? element('p', 'To ' + reply.contact) : field('recipient_email', 'Recipient workspace email', 'email', { max: 254 });
    open(reply ? 'Reply to message' : 'New message', [target, field('body', 'Message', 'textarea', { max: 5000 })],
      'Send message', data => api('/messages', { method: 'POST', body: JSON.stringify(reply ? { ...data, reply_to: reply.id } : data) }),
      async () => { page = 1; await render(); });
  }
  function action(label, operation) {
    const button = element('button', label);
    button.className = 'text-button';
    button.type = 'button';
    button.onclick = operation;
    return button;
  }
  async function render() {
    status.textContent = 'Loading messages…';
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/messages?page=' + page);
      list.replaceChildren();
      status.textContent = data.length ? '' : 'No direct messages.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const row of data) {
        const incoming = row.direction === 'received';
        const item = element('article', '');
        item.className = 'operations-card';
        const body = element('p', row.body);
        body.className = 'message-body';
        const date = new Date(row.sent_at.replace(' ', 'T') + 'Z').toLocaleString();
        const state = element('small', incoming ? (row.read_at ? 'Read · ' : 'Unread · ') + date : date);
        item.append(element('h3', (incoming ? 'From ' : 'To ') + row.contact), body, state);
        const actions = element('div', '');
        actions.className = 'learning-actions';
        if (row.can_reply) actions.append(action('Reply', () => write(row)));
        if (incoming && !row.read_at) actions.append(action('Mark message as read', async event => {
          const button = event.currentTarget;
          button.disabled = true;
          try {
            await api('/messages/' + row.id + '/read', { method: 'PUT' });
            state.textContent = 'Read · ' + date;
            button.remove();
          } catch (failure) {
            notify(failure.message);
            button.disabled = false;
          }
        }));
        item.append(actions);
        list.append(item);
      }
    } catch (failure) {
      status.textContent = failure.message;
    }
  }
  compose.onclick = () => write();
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    compose.hidden = !['organization_owner', 'platform_admin'].includes(role);
    return render();
  }).catch(failure => notify(failure.message));
})();
