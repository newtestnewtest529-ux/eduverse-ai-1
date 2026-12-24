(() => {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'text-button';
  button.textContent = 'Signed-in devices';
  document.querySelector('#signOut').before(button);
  const dialog = document.createElement('dialog');
  dialog.className = 'panel';
  dialog.setAttribute('aria-label', 'Signed-in devices');
  const title = document.createElement('h2');
  title.textContent = 'Signed-in devices';
  const status = document.createElement('p');
  status.setAttribute('role', 'status');
  const list = document.createElement('div');
  const previous = document.createElement('button');
  previous.textContent = 'Previous devices';
  const next = document.createElement('button');
  next.textContent = 'Next devices';
  const others = document.createElement('button');
  others.textContent = 'Sign out other devices';
  const close = document.createElement('button');
  close.textContent = 'Close';
  close.onclick = () => dialog.close();
  dialog.append(title, status, list, previous, next, others, close);
  document.body.append(dialog);
  let page = 1;
  let pending = false;
  async function refresh() {
    if (pending) return;
    pending = true;
    others.disabled = previous.disabled = next.disabled = true;
    list.replaceChildren();
    status.textContent = 'Loading devices…';
    try {
      const { data, meta } = await api('/auth/sessions?page=' + page);
      status.textContent = meta.total + ' active sessions. Device names are supplied when signing in.';
      for (const session of data) {
        const card = document.createElement('article');
        card.className = 'operations-card';
        const name = document.createElement('h3');
        name.textContent = session.device_name + (session.current ? ' · This device' : '');
        const seen = document.createElement('p');
        seen.textContent = 'Last active ' + session.last_seen_at + ' · Expires ' + session.expires_at;
        const revoke = document.createElement('button');
        revoke.textContent = session.current ? 'Sign out this device' : 'Sign out device';
        revoke.onclick = () => remove('/auth/sessions/' + session.id, session.current);
        card.append(name, seen, revoke);
        list.append(card);
      }
      previous.hidden = page === 1;
      next.hidden = page * meta.per_page >= meta.total;
    } catch (failure) { status.textContent = failure.message; }
    finally { pending = false; others.disabled = previous.disabled = next.disabled = false; }
  }
  function signedOut() {
    localStorage.removeItem('eduverse_token');
    localStorage.removeItem('eduverse_tenant');
    location.replace('/sign-in');
  }
  async function remove(path, current = false) {
    if (pending) return;
    pending = true;
    try {
      await api(path, { method: 'DELETE' });
      if (current) { signedOut(); return; }
      page = 1;
    } catch (failure) { status.textContent = failure.message; return; }
    finally { pending = false; }
    await refresh();
  }
  button.onclick = () => { dialog.showModal(); page = 1; refresh(); };
  previous.onclick = () => { page--; refresh(); };
  next.onclick = () => { page++; refresh(); };
  others.onclick = () => remove('/auth/sessions/others');
  document.querySelector('#signOut').onclick = async event => {
    event.currentTarget.disabled = true;
    try { await api('/auth/logout', { method: 'POST' }); signedOut(); }
    catch (failure) { notify(failure.message); document.querySelector('#signOut').disabled = false; }
  };
})();

const operationsEditor = (() => {
  const dialog = document.querySelector('#operations-dialog');
  const form = document.querySelector('#operations-form');
  const submit = form.querySelector('[type="submit"]');
  const error = form.querySelector('.form-error');
  const element = (tag, label) => {
    const node = document.createElement(tag);
    node.textContent = label;
    return node;
  };
  function field(name, label, type = 'text', options = {}) {
    const wrapper = element('label', label);
    wrapper.className = 'form-field';
    const control = document.createElement(['select', 'textarea'].includes(type) ? type : 'input');
    if (control.tagName === 'INPUT') control.type = type;
    control.name = name;
    control.setAttribute('aria-label', label);
    control.required = !options.optional;
    if (options.max) control.maxLength = options.max;
    if (type === 'number') { control.min = '1'; control.max = '65535'; }
    if (options.choices) control.replaceChildren(new Option('Choose…', ''),
      ...options.choices.map(([value, title]) => new Option(title, value)));
    if (options.value !== undefined) control.value = options.value;
    wrapper.append(control);
    return wrapper;
  }
  function open(title, fields, label, operation, after) {
    document.querySelector('#operations-title').textContent = title;
    document.querySelector('#operations-fields').replaceChildren(...fields);
    error.hidden = true;
    submit.textContent = label;
    form.onsubmit = async event => {
      event.preventDefault();
      if (submit.disabled) return;
      submit.disabled = true;
      error.hidden = true;
      clearFormErrors(form);
      try {
        await operation(Object.fromEntries(new FormData(form)));
        dialog.close();
        await after();
      } catch (failure) {
        if (dialog.open) showFormErrors(form, error, failure);
        else notify(failure.message);
      } finally {
        submit.disabled = false;
      }
    };
    dialog.showModal();
  }
  form.querySelector('.close').onclick = () => { if (!submit.disabled) dialog.close(); };
  dialog.addEventListener('cancel', event => { if (submit.disabled) event.preventDefault(); });
  return { open, field, element };
})();
