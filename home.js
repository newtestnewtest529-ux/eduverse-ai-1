const homeActions = {};

function focusHomeDestination(element) {
  if (!element) return;
  if (!element.matches('button, a, summary, input, select, [tabindex]')) element.tabIndex = -1;
  element.focus();
  element.scrollIntoView({ block: 'nearest' });
}

(() => {
  if (!token || !tenant) return;
  const panel = document.querySelector('#role-home');
  const heading = document.querySelector('#role-home-title');
  const status = document.querySelector('#role-home-status');
  const list = document.querySelector('#role-home-items');
  const refresh = document.querySelector('#role-home-refresh');
  const anchor = {
    lesson: '#course-workspace', assignment: '#course-workspace', grading: '#course-workspace',
    session: '#role-home', attendance: '#attendance', admissions: '#admissions', setup: '#academic', family: '#family',
  };
  const labels = {
    lesson: 'Continue learning', assignment: 'Open assignment', grading: 'Review submissions',
    attendance: 'Open attendance register', admissions: 'Review admissions', setup: 'Continue setup', family: 'Open family records',
  };
  let identity;
  let request = 0;

  function node(tag, value) {
    const element = document.createElement(tag);
    element.textContent = value;
    return element;
  }

  function card(item) {
    const element = document.createElement('article');
    element.className = 'home-card';
    const date = item.starts_at && [item.starts_at.slice(0, 16), item.schedule_timezone].filter(Boolean).join(' ');
    if (item.kind === 'lesson') element.append(node('p', 'Next lesson'));
    if (item.kind === 'assignment') element.append(node('p', 'Due assignment'));
    if (item.kind === 'session') element.append(node('p', 'Upcoming session'));
    element.append(node('h3', item.title));
    if (item.course) element.append(node('p', item.course));
    if (item.due_at) element.append(node('p', 'Due ' + item.due_at.slice(0, 16) + ' UTC'));
    if (date) element.append(node('p', item.section + ' · ' + date));
    if (item.kind === 'admissions') element.append(node('p', item.pending ? item.pending + ' awaiting review' : 'No applications awaiting review.'));
    if (item.kind === 'attendance') element.append(node('p', item.pending ? item.pending + ' attendance marks remaining' : 'No attendance marks pending.'));
    if (item.kind === 'grading') element.append(node('p', item.pending + ' submissions to grade'));
    if (item.kind === 'setup') {
      const terms = workspaceTerms(identity.tenant_type);
      const setupLabels = { period: 'Set up your first ' + terms.period.toLowerCase(),
        program: 'Create a ' + terms.program.toLowerCase(), section: 'Create a ' + terms.group.toLowerCase(),
        learner: 'Add a ' + terms.person.toLowerCase(), activity: 'Schedule a session or publish a course' };
      const steps = document.createElement('ul');
      for (const [key, label] of Object.entries(setupLabels)) {
        steps.append(node('li', (item.steps[key] ? 'Complete · ' : 'To do · ') + label));
      }
      element.append(steps);
    }
    if (item.kind === 'family') {
      const permitted = ['attendance', 'academics', 'fees'].filter(type => Number(item['can_view_' + type]));
      element.append(node('p', permitted.length ? 'Shared records: ' + permitted.join(', ') : 'No records have been shared yet.'));
      if (item.latest_report_at) element.append(node('p', 'Latest report published ' + item.latest_report_at.slice(0, 10)));
    }
    if (labels[item.kind]) {
      const link = node('a', labels[item.kind]);
      link.href = anchor[item.kind];
      link.onclick = async event => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        const open = homeActions[item.kind];
        if (!open) return;
        event.preventDefault();
        try { await open(item); } catch (failure) { notify(failure.message); }
      };
      element.append(link);
    }
    return element;
  }

  async function render() {
    const version = ++request;
    refresh.disabled = true;
    status.textContent = 'Loading overview…';
    try {
      const { title, items } = await api('/home');
      const setup = items.find(item => item.kind === 'setup');
      if (setup) { window.portalSetupSteps = setup.steps; document.dispatchEvent(new CustomEvent('setup:loaded', { detail: setup.steps })); }
      if (version !== request) return;
      if (!title) { panel.hidden = true; return; }
      heading.textContent = title;
      status.textContent = items.length ? '' : 'Nothing needs your attention right now.';
      const shown = window.adminPortal ? items.filter(item => item.kind !== 'setup') : items;
      list.replaceChildren(...shown.map(card));
      if (!shown.length) status.textContent = 'No pending items in this overview. Open a section below to continue your work.';
    } catch (failure) {
      if (version === request) {
        list.replaceChildren();
        status.textContent = failure.message;
      }
    } finally {
      if (version === request) refresh.disabled = false;
    }
  }

  refresh.onclick = render;
  modal.addEventListener('close', () => {
    if (['year', 'student', 'course'].includes(action)) document.dispatchEvent(new Event('home:refresh'));
  });
  document.addEventListener('home:refresh', () => { if (identity && !panel.hidden) render(); });
  document.addEventListener('DOMContentLoaded', async () => {
    try {
      identity = await api('/auth/me');
      if (!['student', 'teacher', 'organization_owner', 'platform_admin', 'guardian', 'parent'].includes(identity.role)) return;
      panel.hidden = false;
      await render();
    } catch (failure) { notify(failure.message); }
  });
})();
