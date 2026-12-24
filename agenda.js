(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#agenda');
  const navigation = document.querySelector('a[href="#agenda"]');
  const form = document.querySelector('#agenda-filters');
  const start = form.elements.namedItem('start');
  const submit = form.querySelector('[type="submit"]');
  const status = document.querySelector('#agenda-status');
  const items = document.querySelector('#agenda-items');
  const previous = document.querySelector('#agenda-prev');
  const next = document.querySelector('#agenda-next');
  const reminderForm = document.querySelector('#agenda-reminder-form');
  const reminderSettings = document.querySelector('#agenda-reminder-settings');
  const reminderStatus = document.querySelector('#agenda-reminder-status');
  const reminderFeedback = document.querySelector('#agenda-reminder-feedback');
  const reminderItems = document.querySelector('#agenda-reminder-items');
  const reminderCount = document.querySelector('#agenda-reminder-count');
  const reminderPages = document.querySelector('#agenda-reminder-pages');
  const reminderRefresh = document.querySelector('#agenda-reminder-refresh');
  const reminderPrevious = document.querySelector('#agenda-reminder-prev');
  const reminderNext = document.querySelector('#agenda-reminder-next');
  const types = { session: 'Session', assignment: 'Assignment due', exam: 'School exam opens', quiz: 'Course quiz opens',
    exam_close: 'School exam closes', quiz_close: 'Course quiz closes', holiday: 'Holiday' };
  let role;
  let page = 1;
  let filters = new URLSearchParams();
  let request = 0;
  let reminderPage = 1;
  let loadingReminders = false;
  let reminderRequest = 0;
  let savingReminders = false;
  let editingPreferences = false;
  let reminderSnapshot;

  function node(tag, value) {
    const element = document.createElement(tag);
    element.textContent = value;
    return element;
  }

  function card(item, timezone) {
    const details = document.createElement('details');
    details.className = 'agenda-event';
    const allDay = item.kind === 'holiday';
    const date = item.local_at.slice(0, 10);
    const endDate = item.local_end?.slice(0, 10);
    const time = node('time', allDay ? date : item.local_at.slice(0, 16).replace(' ', ' · '));
    time.dateTime = allDay ? date : item.local_at.replace(' ', 'T');
    const summary = node('summary', item.title + ' ');
    const caption = node('small', types[item.kind] + ' · ');
    caption.append(time);
    if (allDay && endDate !== date) {
      const end = node('time', endDate);
      end.dateTime = endDate;
      caption.append(' – ', end);
    }
    if (allDay) caption.append(' · All day');
    summary.append(caption);
    details.append(summary, node('p', item.context));
    if (item.room) details.append(node('p', 'Room ' + item.room));
    if (!allDay && item.local_end) details.append(node('p', 'Ends ' + item.local_end.slice(0, 16) + ' · ' + timezone));
    const staff = ['teacher', 'organization_owner', 'platform_admin'].includes(role);
    const guardian = ['parent', 'guardian'].includes(role);
    const destination = guardian ? null : ({
      session: staff ? ['attendance', 'Open attendance register', '#attendance'] : null,
      assignment: ['assignment', 'Open assignment', '#course-workspace'],
      exam: ['exam', 'Open exam', '#school-exams'],
      quiz: ['quiz', 'Open quiz', '#course-workspace'],
      exam_close: ['exam', 'Open exam', '#school-exams'],
      quiz_close: ['quiz', 'Open quiz', '#course-workspace'],
    })[item.kind];
    if (destination) {
      const [action, label, fallback] = destination;
      const link = node('a', label);
      link.href = fallback;
      link.onclick = async event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || !homeActions[action]) return;
        event.preventDefault();
        try {
          await homeActions[action]({ ...item, kind: item.kind === 'quiz_close' ? 'quiz' : item.kind,
            course: item.context, starts_at: item.local_at, schedule_timezone: timezone });
        } catch (failure) { notify(failure.message); }
      };
      details.append(link);
    }
    return details;
  }

  for (const select of reminderForm.querySelectorAll('select')) {
    for (const [label, minutes] of [['Off', 0], ['15 minutes before', 15], ['1 hour before', 60], ['24 hours before', 1440]]) {
      select.add(new Option(label, minutes));
    }
  }

  async function loadReminders(force = false) {
    if (savingReminders || (loadingReminders && !force)) return;
    const version = ++reminderRequest;
    loadingReminders = true;
    reminderRefresh.disabled = reminderPrevious.disabled = reminderNext.disabled = true;
    try {
      let { data, meta, preferences } = await api('/agenda/reminders?page=' + reminderPage);
      if (version !== reminderRequest) return;
      const lastPage = Math.max(1, Math.ceil(meta.total / meta.per_page));
      if (reminderPage > lastPage) {
        reminderPage = lastPage;
        ({ data, meta, preferences } = await api('/agenda/reminders?page=' + reminderPage));
        if (version !== reminderRequest) return;
      }
      if (!editingPreferences && !savingReminders) {
        for (const [kind, lead] of Object.entries(preferences)) reminderForm.elements.namedItem(kind).value = String(lead);
      }
      reminderSettings.hidden = false;
      const zone = meta.timezone.replaceAll('_', ' ');
      if (meta.total) {
        reminderStatus.textContent = meta.total + (meta.total === 1 ? ' reminder due' : ' reminders due') + ' · ' + zone;
      } else {
        reminderStatus.textContent = Object.values(preferences).some(Boolean)
          ? 'No reminders due.' : 'Reminders are off. Set a notice period to turn them on.';
      }
      reminderCount.textContent = meta.total ? String(meta.total) : '';
      reminderCount.hidden = meta.total === 0;
      if (meta.total) navigation.setAttribute('aria-label', 'Agenda, ' + meta.total + (meta.total === 1 ? ' reminder' : ' reminders'));
      else navigation.removeAttribute('aria-label');
      const snapshot = JSON.stringify([zone, data]);
      if (snapshot !== reminderSnapshot) reminderItems.replaceChildren(...data.map(item => card(item, zone)));
      reminderSnapshot = snapshot;
      reminderPrevious.hidden = reminderPage === 1;
      reminderNext.hidden = reminderPage * meta.per_page >= meta.total;
      reminderPages.hidden = reminderPrevious.hidden && reminderNext.hidden;
    } catch (failure) {
      if (version !== reminderRequest) return;
      reminderSnapshot = undefined;
      reminderItems.replaceChildren();
      reminderPages.hidden = reminderCount.hidden = true;
      navigation.removeAttribute('aria-label');
      reminderStatus.textContent = failure.message;
    } finally {
      if (version === reminderRequest) {
        loadingReminders = false;
        reminderRefresh.disabled = reminderPrevious.disabled = reminderNext.disabled = false;
      }
    }
  }

  reminderForm.onchange = () => { editingPreferences = true; reminderFeedback.textContent = ''; };
  reminderForm.onsubmit = async event => {
    event.preventDefault();
    const values = Object.fromEntries([...new FormData(reminderForm)].map(([kind, lead]) => [kind, Number(lead)]));
    savingReminders = true;
    for (const control of reminderForm.elements) control.disabled = true;
    try {
      await api('/agenda/reminders/preferences', { method: 'PUT', body: JSON.stringify(values) });
      reminderFeedback.textContent = 'Reminder preferences saved.';
      editingPreferences = false;
      reminderPage = 1;
    } catch (failure) {
      reminderFeedback.textContent = failure.message;
    } finally {
      for (const control of reminderForm.elements) control.disabled = false;
      savingReminders = false;
      await loadReminders(true);
    }
  };
  reminderRefresh.onclick = () => loadReminders();
  reminderPrevious.onclick = () => { reminderPage--; loadReminders(); };
  reminderNext.onclick = () => { reminderPage++; loadReminders(); };
  navigation.addEventListener('click', () => loadReminders());
  document.addEventListener('visibilitychange', () => { if (!panel.hidden && !document.hidden) loadReminders(); });

  const emailForm = document.querySelector('#agenda-email-form');
  const emailStatus = document.querySelector('#agenda-email-status');
  const verifyEmail = document.createElement('button');
  verifyEmail.type = 'button';
  verifyEmail.textContent = 'Send email confirmation';
  verifyEmail.hidden = true;
  emailStatus.after(verifyEmail);
  verifyEmail.onclick = async () => {
    verifyEmail.disabled = true;
    try {
      await api('/auth/email-verification', { method: 'POST' });
      emailStatus.textContent = 'Check your email. The confirmation link expires in 30 minutes. Sending another link replaces the previous one.';
    } catch (failure) {
      emailStatus.textContent = failure.message;
    } finally {
      verifyEmail.disabled = false;
    }
  };
  const emailToggle = emailForm.elements.namedItem('enabled');
  const emailSave = emailForm.querySelector('[type="submit"]');
  let emailPending = false;
  reminderSettings.addEventListener('toggle', async () => {
    if (!reminderSettings.open || emailPending) return;
    emailPending = true;
    emailForm.hidden = true;
    try {
      const { enabled, available, verified } = await api('/agenda/reminders/email');
      verifyEmail.hidden = !available || verified;
      emailToggle.checked = enabled;
      emailForm.hidden = !(enabled || (available && verified));
      emailStatus.textContent = !available ? 'Email reminders are unavailable for this deployment.'
        : !verified ? 'Confirm your email address to enable email reminders.'
          : 'Email uses your saved reminder times. Activity details stay in your agenda.';
    } catch (failure) {
      emailStatus.textContent = failure.message;
    } finally {
      emailPending = false;
    }
  });
  emailForm.onsubmit = async event => {
    event.preventDefault();
    if (emailPending) return;
    emailPending = emailSave.disabled = true;
    try {
      const { enabled } = await api('/agenda/reminders/email', {
        method: 'PUT', body: JSON.stringify({ enabled: emailToggle.checked }),
      });
      emailStatus.textContent = enabled ? 'Email reminders are on.' : 'Email reminders are off.';
    } catch (failure) {
      emailStatus.textContent = failure.message;
    } finally {
      emailPending = emailSave.disabled = false;
    }
  };

  const calendar = document.querySelector('#agenda-calendar');
  const calendarStatus = document.querySelector('#agenda-calendar-status');
  const calendarCreate = document.querySelector('#agenda-calendar-create');
  const calendarRevoke = document.querySelector('#agenda-calendar-revoke');
  const calendarLink = document.querySelector('#agenda-calendar-link');
  const calendarInput = calendarLink.querySelector('input');
  const calendarCopy = calendarLink.querySelector('button');
  let calendarPending = false;

  async function updateCalendar(method = 'GET') {
    if (calendarPending) return;
    calendarPending = true;
    calendarCreate.disabled = calendarRevoke.disabled = calendarCopy.disabled = true;
    try {
      const { active, path, allowed = true } = await api('/agenda/calendar', { method });
      if (path) calendarInput.value = new URL(path, location.origin).href;
      if (!active) calendarInput.value = '';
      calendarLink.hidden = !calendarInput.value;
      calendarCreate.textContent = active ? 'Replace calendar link' : 'Create calendar link';
      calendarCreate.hidden = !allowed;
      calendarRevoke.hidden = !active;
      if (!allowed) calendarStatus.textContent = 'Calendar subscriptions are disabled for this workspace.';
      else if (path) calendarStatus.textContent = 'Link ready. Copy it now. It is only shown when created.';
      else if (active) calendarStatus.textContent = 'A link is active. Replacing it stops updates on the previous link.';
      else calendarStatus.textContent = method === 'DELETE' ? 'Calendar link revoked.' : 'No calendar link is active.';
    } catch (failure) {
      calendarStatus.textContent = failure.message;
    } finally {
      calendarPending = false;
      calendarCreate.disabled = calendarRevoke.disabled = calendarCopy.disabled = false;
    }
  }

  calendar.addEventListener('toggle', () => { if (calendar.open) updateCalendar(); });
  calendarCreate.onclick = () => updateCalendar('POST');
  calendarRevoke.onclick = () => updateCalendar('DELETE');
  calendarCopy.onclick = async () => {
    try {
      await navigator.clipboard.writeText(calendarInput.value);
      calendarStatus.textContent = 'Calendar URL copied.';
    } catch {
      calendarInput.select();
      calendarStatus.textContent = 'Select and copy the calendar URL to use it.';
    }
  };

  async function loadAgenda() {
    const version = ++request;
    submit.disabled = true;
    previous.disabled = next.disabled = true;
    status.textContent = 'Loading activities…';
    items.replaceChildren();
    const query = new URLSearchParams(filters);
    query.set('page', page);
    try {
      const { data, meta } = await api('/agenda?' + query);
      if (version !== request) return;
      if (!start.value) start.value = meta.start;
      const zone = meta.timezone.replaceAll('_', ' ');
      status.textContent = data.length
        ? 'Showing ' + ((meta.page - 1) * meta.per_page + 1) + '–' + ((meta.page - 1) * meta.per_page + data.length)
          + ' of ' + meta.total + ' activities · ' + zone
        : 'No activities in this date range · ' + zone;
      items.replaceChildren(...data.map(item => card(item, zone)));
      previous.hidden = meta.page === 1;
      next.hidden = meta.page * meta.per_page >= meta.total;
    } catch (failure) {
      if (version !== request) return;
      items.replaceChildren();
      previous.hidden = next.hidden = true;
      status.textContent = failure.message;
    } finally {
      if (version === request) submit.disabled = previous.disabled = next.disabled = false;
    }
  }

  form.onsubmit = event => {
    event.preventDefault();
    page = 1;
    filters = new URLSearchParams(new FormData(form));
    loadAgenda();
  };
  previous.onclick = () => { page--; loadAgenda(); };
  next.onclick = () => { page++; loadAgenda(); };
  api('/auth/me').then(identity => {
    if (!['student', 'teacher', 'organization_owner', 'platform_admin', 'guardian', 'parent'].includes(identity.role)) return;
    role = identity.role;
    panel.hidden = false;
    navigation.hidden = false;
    loadAgenda();
    loadReminders();
    document.addEventListener('agenda:refresh', () => { loadAgenda(); loadReminders(true); });
    window.setInterval(() => { if (!document.hidden && (!window.adminPortal || window.adminPortal.active() === 'agenda')) loadReminders(); }, 60000);
    if (location.hash === '#agenda') focusHomeDestination(panel.querySelector('h2'));
  }).catch(failure => { status.textContent = failure.message; });
})();
