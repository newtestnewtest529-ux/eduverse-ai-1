(() => {
  if (!token || !tenant) return;
  const { open, field, element } = operationsEditor;
  const panel = document.querySelector('#operations');
  const create = document.querySelector('#announcement-new');
  const manage = document.querySelector('#announcement-manage');
  const status = document.querySelector('#announcement-status');
  const list = document.querySelector('#announcement-list');
  const previous = document.querySelector('#announcement-prev');
  const next = document.querySelector('#announcement-next');
  const audiences = [['all', 'Everyone'], ['staff', 'Staff'], ['students', 'Learners'], ['guardians', 'Guardians']];
  let managerView = false;
  let page = 1;
  let version = 0;
  const save = (suffix, method, value) => api('/announcements' + suffix, { method, body: JSON.stringify(value) });
  const utc = value => value ? new Date(value).toISOString().slice(0, 19).replace('T', ' ') : '';
  const localDisplay = value => new Date(value.replace(' ', 'T') + 'Z').toLocaleString();
  function button(label, click) {
    const control = element('button', label);
    control.className = 'text-button';
    control.type = 'button';
    control.onclick = click;
    return control;
  }
  async function render() {
    const current = ++version;
    status.textContent = 'Loading announcements…';
    list.replaceChildren();
    previous.hidden = next.hidden = true;
    try {
      const { data, meta } = await api('/announcements?page=' + page + (managerView ? '&manage=1' : ''));
      if (current !== version) return;
      if (page > 1 && !data.length) { page--; return render(); }
      status.textContent = data.length ? '' : 'No announcements to show.';
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
      for (const record of data) {
        const card = element('article', '');
        card.className = 'operations-card';
        const heading = element('h3', record.title);
        const message = element('p', record.body);
        message.className = 'report-comments';
        const publication = record.publish_at ? localDisplay(record.publish_at) : '';
        const state = record.status === 'withdrawn' ? 'Withdrawn' : record.status === 'draft' ? 'Draft'
          : record.expires_at && new Date(record.expires_at.replace(' ', 'T') + 'Z') <= new Date() ? 'Expired'
            : record.publish_at && new Date(record.publish_at.replace(' ', 'T') + 'Z') > new Date() ? 'Scheduled' : 'Published';
        const description = managerView ? (audiences.find(([value]) => value === record.audience)?.[1] || 'Audience')
          + ' · ' + state + (publication ? ' · ' + publication : '') : publication + (record.read_at ? ' · Read' : ' · Unread');
        card.append(heading, element('p', description), message);
        if (managerView && record.status === 'published') {
          card.append(button('Withdraw', () => open('Withdraw announcement', [
            element('p', 'This removes “' + record.title + '” from the announcement feed.'),
          ], 'Withdraw announcement', () => save('/' + record.id + '/withdraw', 'PUT', {}), render)));
        } else if (!managerView && !record.read_at) {
          card.append(button('Mark as read', async event => {
            const control = event.currentTarget;
            control.disabled = true;
            try {
              await save('/' + record.id + '/read', 'PUT', {});
              await render();
            } catch (failure) {
              notify(failure.message);
              control.disabled = false;
            }
          }));
        }
        list.append(card);
      }
    } catch (failure) {
      if (current === version) status.textContent = failure.message;
    }
  }
  create.onclick = () => open('New announcement', [
    field('title', 'Title', 'text', { max: 180 }),
    field('body', 'Message', 'textarea', { max: 5000 }),
    field('audience', 'Audience', 'select', { choices: audiences, value: 'all' }),
    field('publish_at', 'Publish time (optional, device time)', 'datetime-local', { optional: true }),
    field('expires_at', 'Expiry time (optional, device time)', 'datetime-local', { optional: true }),
  ], 'Save announcement', value => save('', 'POST', { ...value, publish_at: utc(value.publish_at), expires_at: utc(value.expires_at) }),
  async () => {
    managerView = true;
    manage.textContent = 'Back to inbox';
    page = 1;
    await render();
  });
  manage.onclick = () => {
    managerView = !managerView;
    manage.textContent = managerView ? 'Back to inbox' : 'Manage announcements';
    page = 1;
    return render();
  };
  previous.onclick = () => { page--; return render(); };
  next.onclick = () => { page++; return render(); };
  api('/auth/me').then(({ role }) => {
    const manager = ['organization_owner', 'platform_admin'].includes(role);
    create.hidden = manage.hidden = !manager;
    panel.hidden = false;
    document.querySelector('a[href="#operations"]').textContent = 'Announcements';
    return render();
  }).catch(failure => notify(failure.message));
})();
