const toast = document.querySelector('#toast');
let toastTimer;

if (window.location.protocol !== 'file:' && !localStorage.getItem('eduverse_token')) {
  window.location.replace('/sign-in');
}

async function api(path, options = {}) {
  const response = await fetch(`/api/v1${path}`, {...options, headers: {
    'Content-Type': 'application/json',
    Authorization: `Bearer ${localStorage.getItem('eduverse_token')}`,
    'X-Tenant-Slug': localStorage.getItem('eduverse_tenant')
  }});
  if (response.status === 401) {
    localStorage.removeItem('eduverse_token');
    window.location.replace('/sign-in');
    return null;
  }
  const body = await response.json();
  if (!response.ok) throw new Error(Object.values(body.messages ?? {}).join(' ') || 'The request could not be completed.');
  return body;
}

function escapeHtml(value) {
  const element = document.createElement('span');
  element.textContent = value ?? '';
  return element.innerHTML;
}

async function loadWorkspace() {
  if (window.location.protocol === 'file:') return;
  const identity = await api('/auth/me');
  if (identity) {
    const name = document.querySelector('.welcome-row h1');
    if (name) name.innerHTML = `Good morning, ${escapeHtml(identity.display_name || 'there')} <span class="wave">✦</span>`;
  }
}

loadWorkspace().catch(error => showToast(error.message));

async function loadMetrics() {
  const status = document.querySelector('#metrics-status');
  try {
    const result = await api('/dashboard/metrics');
    if (!result) return;
    const metrics = result.data;
    document.querySelectorAll('[data-metric]').forEach(element => {
      element.textContent = metrics[element.dataset.metric];
    });
    status.textContent = metrics.lessons_completed + ' of ' + metrics.lessons_total + ' published lessons completed · ' + metrics.timezone;
    document.querySelector('.date-line').textContent = new Intl.DateTimeFormat(undefined, { timeZone: metrics.timezone, dateStyle: 'full' }).format(new Date());
    document.querySelector('.note-one').textContent = metrics.focus_streak_days + ' day focus streak';
    const courseCount = document.querySelector('a[href="#courses"] .nav-count');
    if (courseCount) courseCount.textContent = metrics.enrolled_courses;
  } catch (error) {
    document.querySelectorAll('[data-metric]').forEach(element => { element.textContent = '—'; });
    status.textContent = error.message;
  }
}
loadMetrics();
let previewRequest = 0;
async function loadPreviews() {
  const version = ++previewRequest;
  const schedule = document.querySelector('#dashboard-schedule-items');
  const tasks = document.querySelector('#dashboard-tasks-items');
  const scheduleStatus = document.querySelector('#dashboard-schedule-status');
  const tasksStatus = document.querySelector('#dashboard-tasks-status');
  schedule.replaceChildren();
  tasks.replaceChildren();
  scheduleStatus.textContent = tasksStatus.textContent = 'Loading…';
  const [agenda, home] = await Promise.allSettled([api('/agenda?days=7&kind=session'), api('/home')]);
  if (version !== previewRequest) return;
  if (agenda.status === 'fulfilled' && agenda.value) {
    const { data, meta } = agenda.value;
    scheduleStatus.textContent = data.length ? meta.start + ' – ' + meta.end + ' · ' + meta.timezone : 'No sessions in the next seven days.';
    for (const item of data.slice(0, 4)) {
      const row = document.createElement('article');
      row.className = 'dashboard-preview';
      const link = document.createElement('a');
      link.className = 'text-link';
      link.href = '/portal#agenda';
      link.textContent = item.title;
      const details = document.createElement('p');
      details.textContent = [item.local_at.slice(0, 16), item.context, item.room].filter(Boolean).join(' · ');
      row.append(link, details);
      schedule.append(row);
    }
  } else scheduleStatus.textContent = agenda.reason?.message || 'Schedule could not be loaded.';
  if (home.status === 'fulfilled' && home.value) {
    const { title, items } = home.value;
    document.querySelector('#dashboard-tasks-title').textContent = title || 'Next steps';
    tasksStatus.textContent = items.length ? 'Your current priorities' : 'No pending next steps.';
    const destinations = { assignment: 'course-workspace', lesson: 'course-workspace', grading: 'course-workspace',
      attendance: 'attendance', session: 'agenda', admissions: 'admissions', setup: 'academic', family: 'family' };
    for (const item of items.slice(0, 5)) {
      const row = document.createElement('article');
      row.className = 'dashboard-preview';
      const link = document.createElement('a');
      link.className = 'text-link';
      link.href = '/portal#' + (destinations[item.kind] || 'overview');
      link.textContent = item.title;
      const details = document.createElement('p');
      details.textContent = [item.course, item.due_at ? 'Due ' + item.due_at.slice(0, 16) + ' UTC' : '',
        item.pending !== undefined ? item.pending + ' pending' : ''].filter(Boolean).join(' · ');
      row.append(link, details);
      tasks.append(row);
    }
  } else tasksStatus.textContent = home.reason?.message || 'Next steps could not be loaded.';
}
document.querySelector('#dashboard-preview-refresh').onclick = loadPreviews;
loadPreviews();
document.addEventListener('visibilitychange', () => { if (!document.hidden) loadMetrics(); });

const courseList = document.querySelector('.course-list');
const courseSearch = document.createElement('form');
courseSearch.className = 'course-search';
courseSearch.innerHTML = '<label>Search courses<input name="search" type="search" maxlength="120" placeholder="Course title or description"></label><button type="submit" class="primary-button">Search courses</button>';
const courseStatus = document.createElement('p');
courseStatus.setAttribute('role', 'status');
const previousCourses = document.createElement('button');
previousCourses.textContent = 'Previous courses';
const nextCourses = document.createElement('button');
nextCourses.textContent = 'Next courses';
courseList.before(courseSearch, courseStatus);
courseList.after(previousCourses, nextCourses);
let coursePage = 1;
let courseQuery = '';
let courseRequest = 0;
async function loadCourses() {
  const version = ++courseRequest;
  previousCourses.disabled = nextCourses.disabled = true;
  courseList.replaceChildren();
  courseStatus.textContent = 'Loading courses…';
  try {
    const query = new URLSearchParams({ search: courseQuery, page: coursePage, per_page: 5 });
    const result = await api('/courses?' + query);
    if (version !== courseRequest || !result) return;
    const { data, meta } = result;
    courseStatus.textContent = meta.total ? meta.total + ' courses found' : 'No courses match this search.';
    courseList.innerHTML = data.map(course => `<article class="course-row"><div class="course-info"><div class="course-category">${escapeHtml(course.status)}</div><h4>${escapeHtml(course.title)}</h4><div class="course-meta"><span>${escapeHtml(course.description || '')}</span></div></div><a class="text-link" href="/portal#course-workspace">Open learning</a></article>`).join('');
    previousCourses.hidden = meta.page === 1;
    nextCourses.hidden = meta.page * meta.per_page >= meta.total;
  } catch (error) {
    if (version === courseRequest) {
      courseStatus.textContent = error.message;
      previousCourses.hidden = nextCourses.hidden = true;
    }
  } finally {
    if (version === courseRequest) previousCourses.disabled = nextCourses.disabled = false;
  }
}
courseSearch.onsubmit = event => {
  event.preventDefault();
  coursePage = 1;
  courseQuery = courseSearch.elements.search.value.trim();
  loadCourses();
};
previousCourses.onclick = () => { coursePage--; loadCourses(); };
nextCourses.onclick = () => { coursePage++; loadCourses(); };
loadCourses();

function showToast(message) {
  toast.textContent = message;
  toast.classList.add('show');
  window.clearTimeout(toastTimer);
  toastTimer = window.setTimeout(() => toast.classList.remove('show'), 2600);
}

document.querySelector('#continueButton').addEventListener('click', () => {
  location.assign('/portal#course-workspace');
});

document.querySelectorAll('.round-play').forEach((button) => {
  button.addEventListener('click', () => {
    const course = button.closest('.course-row').querySelector('h4').textContent;
    showToast(`Opening ${course}…`);
  });
});

const focusDialog = document.createElement('dialog');
focusDialog.className = 'notification-dialog';
focusDialog.setAttribute('aria-labelledby', 'focus-title');
focusDialog.innerHTML = '<h2 id="focus-title">Focus session</h2><p>Set aside 25 minutes for focused study.</p><p data-timer></p><p role="status"></p><div class="notification-actions"><button data-start>Start 25-minute session</button><button data-complete>Complete session</button><button data-cancel>Cancel session</button><button data-refresh>Refresh session</button><button data-close>Close focus session</button></div><h3>Recent sessions</h3><ul></ul>';
document.body.append(focusDialog);
const focusStatus = focusDialog.querySelector('[role=status]');
const focusTimer = focusDialog.querySelector('[data-timer]');
const focusStart = focusDialog.querySelector('[data-start]');
const focusComplete = focusDialog.querySelector('[data-complete]');
const focusCancel = focusDialog.querySelector('[data-cancel]');
let activeFocus = null;
let focusClockOffset = 0;
let focusPending = false;
function updateFocusTimer() {
  const seconds = activeFocus ? Math.max(0, Math.ceil((Date.parse(activeFocus.ends_at.replace(' ', 'T') + 'Z') - Date.now() - focusClockOffset) / 1000)) : 0;
  focusTimer.textContent = activeFocus ? Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0') + ' remaining' : 'No active focus session.';
  focusStart.hidden = !!activeFocus;
  focusComplete.hidden = focusCancel.hidden = !activeFocus;
  focusComplete.disabled = focusPending || seconds > 0;
}
async function updateFocus(method = 'GET', status = null) {
  if (focusPending) return;
  focusPending = true;
  focusDialog.querySelectorAll('button:not([data-close])').forEach(button => { button.disabled = true; });
  try {
    if (method !== 'GET') {
      const path = '/focus-sessions' + (method === 'PUT' ? '/' + activeFocus.id : '');
      await api(path, { method, ...(status ? { body: JSON.stringify({ status }) } : {}) });
    }
    const result = await api('/focus-sessions');
    if (!result) return;
    focusClockOffset = Date.parse(result.server_time.replace(' ', 'T') + 'Z') - Date.now();
    activeFocus = result.data.find(session => session.status === 'active') ?? null;
    const list = focusDialog.querySelector('ul');
    list.replaceChildren(...result.data.map(session => {
      const item = document.createElement('li');
      item.textContent = session.status + ' · ' + session.started_at + ' UTC';
      return item;
    }));
    focusStatus.textContent = status ? 'Session ' + status + '.' : '';
    if (status) loadMetrics();
  } catch (error) { focusStatus.textContent = error.message; }
  finally {
    focusPending = false;
    focusDialog.querySelectorAll('button').forEach(button => { button.disabled = false; });
    updateFocusTimer();
  }
}
document.querySelector('#focusButton').onclick = () => { focusDialog.showModal(); updateFocus(); };
focusStart.onclick = () => updateFocus('POST');
focusComplete.onclick = () => updateFocus('PUT', 'completed');
focusCancel.onclick = () => updateFocus('PUT', 'cancelled');
focusDialog.querySelector('[data-refresh]').onclick = () => updateFocus();
focusDialog.querySelector('[data-close]').onclick = () => focusDialog.close();
window.setInterval(() => { if (focusDialog.open) updateFocusTimer(); }, 1000);

document.querySelector('#askButton').addEventListener('click', () => {
  const question = window.prompt('What would you like help understanding?');
  if (question?.trim()) showToast('Your study buddy is ready to help.');
});

const notificationButton = document.querySelector('#notificationButton');
const notificationDot = notificationButton.querySelector('i');
notificationDot.hidden = true;
const notificationDialog = document.createElement('dialog');
notificationDialog.className = 'notification-dialog';
notificationDialog.setAttribute('aria-labelledby', 'notification-title');
notificationDialog.innerHTML = '<h2 id="notification-title">Notifications</h2><p role="status"></p><div class="notification-list"></div><div class="notification-actions"><button type="button" data-previous>Previous notifications</button><button type="button" data-next>Next notifications</button><button type="button" data-refresh>Refresh notifications</button><button type="button" data-close>Close notifications</button></div>';
document.body.append(notificationDialog);
const notificationStatus = notificationDialog.querySelector('[role=status]');
const notificationList = notificationDialog.querySelector('.notification-list');
const notificationPrevious = notificationDialog.querySelector('[data-previous]');
const notificationNext = notificationDialog.querySelector('[data-next]');
const notificationRefresh = notificationDialog.querySelector('[data-refresh]');
let notificationPage = 1;
let notificationPending = false;
async function loadNotifications() {
  if (notificationPending) return;
  notificationPending = true;
  notificationPrevious.disabled = notificationNext.disabled = notificationRefresh.disabled = true;
  notificationStatus.textContent = 'Loading notifications…';
  notificationList.replaceChildren();
  try {
    const result = await api('/notifications?page=' + notificationPage);
    if (!result) return;
    const { data, meta } = result;
    notificationDot.hidden = meta.unread_total === 0;
    notificationButton.setAttribute('aria-label', meta.unread_total ? 'Notifications, ' + meta.unread_total + ' unread' : 'Notifications');
    notificationStatus.textContent = meta.total ? meta.unread_total + ' unread · ' + meta.total + ' total' : 'No notifications yet.';
    notificationPrevious.hidden = meta.page === 1;
    notificationNext.hidden = meta.page * meta.per_page >= meta.total;
    for (const item of data) {
      const card = document.createElement('article');
      const title = document.createElement('h3');
      title.textContent = item.title;
      const body = document.createElement('p');
      body.textContent = item.body ?? '';
      const state = document.createElement('p');
      state.textContent = item.read_at ? 'Read' : 'Unread';
      card.append(title, body, state);
      if (!item.read_at) {
        const read = document.createElement('button');
        read.type = 'button';
        read.textContent = 'Mark as read';
        read.onclick = async () => {
          if (notificationPending) return;
          notificationPending = true;
          read.disabled = true;
          try {
            await api('/notifications/' + item.id + '/read', { method: 'PUT' });
          } catch (error) {
            notificationStatus.textContent = error.message;
            read.disabled = false;
            return;
          } finally { notificationPending = false; }
          await loadNotifications();
        };
        card.append(read);
      }
      notificationList.append(card);
    }
  } catch (error) {
    notificationStatus.textContent = error.message;
    notificationPrevious.hidden = notificationNext.hidden = true;
  } finally {
    notificationPending = false;
    notificationPrevious.disabled = notificationNext.disabled = notificationRefresh.disabled = false;
  }
}
notificationButton.onclick = () => { notificationDialog.showModal(); notificationPage = 1; loadNotifications(); };
notificationPrevious.onclick = () => { notificationPage--; loadNotifications(); };
notificationNext.onclick = () => { notificationPage++; loadNotifications(); };
notificationRefresh.onclick = () => loadNotifications();
notificationDialog.querySelector('[data-close]').onclick = () => notificationDialog.close();
loadNotifications();

document.querySelector('#searchButton').addEventListener('click', () => {
  courseSearch.scrollIntoView({ behavior: 'smooth' });
  courseSearch.elements.search.focus();
});

document.querySelector('#menuButton').addEventListener('click', () => {
  document.querySelector('#sidebar').classList.toggle('open');
});

document.querySelectorAll('.nav-item').forEach((link) => {
  link.addEventListener('click', (event) => {
    const target = document.querySelector(link.getAttribute('href'));
    if (target) {
      event.preventDefault();
      target.scrollIntoView({ behavior: 'smooth' });
      document.querySelectorAll('.nav-item').forEach((item) => item.classList.remove('active'));
      link.classList.add('active');
      document.querySelector('#sidebar').classList.remove('open');
    } else {
      event.preventDefault();
      showToast(`${link.textContent.trim()} is part of your learning workspace.`);
    }
  });
});
