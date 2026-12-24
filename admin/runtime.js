const scripts = new Map();
const loaded = new Set();
export function script(url) {
  if (!scripts.has(url)) scripts.set(url, new Promise((resolve, reject) => {
    const tag = document.createElement('script');
    tag.src = url;
    tag.onload = () => resolve();
    tag.onerror = () => { scripts.delete(url); tag.remove(); reject(new Error('This module could not load. Check your connection and retry.')); };
    document.body.append(tag);
  }));
  return scripts.get(url);
}
const features = {
  overview: ['/admin/legacy/home.js'], people: [], catalogue: [],
  academic: ['/school.js', '/teaching.js'], attendance: ['/school.js', '/teaching.js'], 'school-holidays': ['/admin/legacy/holidays.js'],
  agenda: ['/agenda.js'], admissions: ['/admissions.js'], family: ['/family.js'],
  'course-workspace': ['/admin/legacy/quizzes.js', '/learning-delivery.js', '/learning.js'],
  'school-exams': ['/admin/legacy/quizzes.js', '/school-exams.js'],
  finance: ['/fees.js'], 'report-cards': ['/report-cards.js'],
  operations: ['/admin/legacy/announcements.js', '/admin/legacy/messages.js', '/admin/legacy/notifications.js'],
  library: ['/admin/legacy/library.js'], campus: ['/admin/legacy/campus.js'],
  'workspace-reporting': ['/admin/legacy/workspace-reports.js'],
  'workspace-settings': ['/admin/legacy/settings.js'],
  'platform-workspaces': ['/admin/legacy/platform.js'],
};
export { default as panels } from './module-panels.json';
import panels from './module-panels.json';
const templates = new Map();
export function template(key) {
  if (!panels[key]) return Promise.resolve();
  if (!templates.has(key)) templates.set(key, fetch('/admin/templates/' + key + '.html').then(async response => {
    if (!response.ok) throw new Error('This module could not load. Retry when your connection is available.');
    const fragment = document.createElement('template');
    fragment.innerHTML = await response.text();
    if (workspaceTerms(window.portalIdentity.tenant_type).group === 'Batch') {
      fragment.content.querySelectorAll('[data-institute-label]').forEach(node => { node.textContent = node.dataset.instituteLabel; });
      fragment.content.querySelectorAll('[data-institute-aria]').forEach(node => { node.setAttribute('aria-label', node.dataset.instituteAria); });
    }
    const stash = document.getElementById('portal-module-stash');
    for (const node of [...fragment.content.children]) { if (!node.id || !document.getElementById(node.id)) stash.append(node); }
  }).catch(error => { templates.delete(key); throw error; }));
  return templates.get(key);
}

const initializing = new Map();
export async function ensure(key) {
  if (loaded.has(key)) return;
  if (!initializing.has(key)) initializing.set(key, (async () => {
    await template(key);
    for (const url of features[key] || []) await script(url);
    if (key === 'people') await window.portalLegacy.load('student');
    if (key === 'catalogue') await window.portalLegacy.load('course');
    loaded.add(key);
  })().catch(error => { initializing.delete(key); throw error; }));
  return initializing.get(key);
}
export function has(key) { return loaded.has(key); }
const actions = { lesson: 'course-workspace', assignment: 'course-workspace', grading: 'course-workspace', quiz: 'course-workspace',
  attendance: 'attendance', setup: 'academic', admissions: 'admissions', family: 'family', exam: 'school-exams' };
window.homeActions = new Proxy({}, { get(target, key) {
  return async item => {
    if (!actions[key]) return;
    await window.adminPortal.navigate(actions[key]);
    return target[key]?.(item);
  };
} });
window.focusHomeDestination = element => { if (element) { if (!element.matches('button, a, summary, input, select, [tabindex]')) element.tabIndex = -1; element.focus(); element.scrollIntoView({ block: 'nearest' }); } };
for (const name of ['finance:open-invoice', 'finance:open-ledger']) document.addEventListener(name, async event => {
  if (has('finance') || event.detail?.portalReady) return;
  event.stopImmediatePropagation();
  const access = window.adminPortal.modules().modules.find(module => module.key === 'finance');
  if (!access?.enabled) { window.portalLegacy.notify('Finance is not included in this subscription.'); return; }
  await ensure('finance');
  document.dispatchEvent(new CustomEvent(name, { detail: { ...event.detail, portalReady: true } }));
}, true);
