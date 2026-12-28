import React, { lazy, Suspense, useEffect, useRef, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { applyTheme } from './theme.js';
import WorkflowGuide from './workflow-guide.jsx';
import Overview from './overview.jsx';
import { installFormExtensions } from './dynamic-fields.jsx';
import { ensure, script } from './runtime.js';
const AppearancePage = lazy(() => import('./appearance-page.jsx'));
const PlatformOverview = lazy(() => import('./platform-overview.jsx'));
const AiControlCenter=lazy(()=>import('./ai-control-center.jsx'));
const LearningCompanion=lazy(()=>import('./learning-companion.jsx'));
const LearningHelp=lazy(()=>import('./learning-help.jsx'));
const InspirationStudio=lazy(()=>import('./inspiration-studio.jsx'));
const Enquiries = lazy(() => import('./enquiries.jsx'));
const FeePlanWorkspace=lazy(()=>import('./fee-plans.jsx'));
const FormBuilder = lazy(() => import('./form-builder.jsx'));
const LegacyPage = lazy(() => import('./legacy-page.jsx'));
const SubscriptionPage = lazy(() => import('./subscription-page.jsx'));
const managers = ['organization_owner', 'platform_admin'];
const learningRoles = [...managers, 'teacher', 'student'];
const familyRoles = [...managers, 'guardian', 'parent'];
const links = [
  ['overview', 'Overview', null, null, 'Workspace'], ['agenda', 'Agenda', 'agenda', [...learningRoles, 'guardian', 'parent'], 'Workspace'],
  ['custom-forms', 'Custom forms', null, null, 'Workspace'],
  ['people', 'People', 'people', [...managers, 'teacher'], 'Workspace'], ['family', 'Family', 'family', familyRoles, 'Workspace'],
  ['academic', 'Academics', 'academics', [...managers, 'teacher'], 'Learning'], ['school-holidays', 'Holidays', 'academics', managers, 'Learning'],
  ['catalogue', 'Course catalogue', 'learning', managers, 'Learning'], ['course-workspace', 'Learning', 'learning', learningRoles, 'Learning'],
  ['learning-companion','AI learning companion','learning',learningRoles,'Learning'],
  ['learning-help','Lesson questions','learning',learningRoles,'Learning'],
  ['engagement-studio','Inspiration studio','learning',managers,'Learning'],
  ['attendance', 'Attendance', 'attendance', learningRoles, 'Learning'], ['school-exams', 'Exams', 'assessments', learningRoles, 'Learning'],
  ['enquiries', 'Enquiries & counselling', 'admissions', [...managers,'teacher'], 'Operations'],
  ['admissions', 'Admissions', 'admissions', managers, 'Operations'], ['operations', 'Communications', 'communications', null, 'Operations'],
  ['fee-plans','Fee plans','finance',[...managers,'accountant'],'Operations'], ['finance', 'Finance', 'finance', [...managers, 'accountant', 'student'], 'Operations'], ['report-cards', 'Report cards', 'reports', [...familyRoles, 'student'], 'Operations'],
  ['library', 'Library', 'library', [...learningRoles, 'librarian'], 'Operations'], ['campus', 'Campus', 'campus', [...managers, 'student'], 'Operations'],
  ['workspace-reporting', 'Workspace reports', 'workspace_reporting', managers, 'Administration'],
  ['workspace-settings', 'Settings', null, managers, 'Administration'], ['appearance', 'Appearance', null, managers, 'Administration'], ['subscription', 'Plan & modules', null, managers, 'Administration'],
  ['platform-overview', 'Platform overview', null, managers, 'Platform'],
  ['platform-ai','AI access & providers',null,managers,'Platform'],
  ['platform-inspiration','Platform inspiration',null,managers,'Platform'],
  ['platform-forms', 'Form templates', null, managers, 'Platform'],
  ['platform-workspaces', 'Platform workspaces', null, managers, 'Platform'],
];
const navSymbols={overview:'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',agenda:'M5 5h14v16H5z M8 3v4 M16 3v4 M5 10h14',people:'M8 7a4 4 0 1 0 8 0a4 4 0 1 0-8 0 M4 21v-2a8 8 0 0 1 16 0v2',family:'M8 5a3 3 0 1 0 0 6a3 3 0 1 0 0-6 M17 8a2 2 0 1 0 0 4a2 2 0 1 0 0-4 M2 21v-3a6 6 0 0 1 12 0v3 M16 16a4 4 0 0 1 6 4v1',academic:'M2 8l10-5 10 5-10 5z M6 11v6c4 3 8 3 12 0v-6',catalogue:'M3 4h7v16H3z M14 4h7v16h-7z',learning:'M12 6C8 3 5 3 2 4v15c4-1 7-1 10 1c3-2 6-2 10-1V4c-3-1-6-1-10 2z M12 6v14',attendance:'M7 3h10v3H7z M6 5H4v16h16V5h-2 M8 13l3 3 5-6',finance:'M3 5h18v14H3z M3 9h18 M15 14h3',operations:'M4 5h16v12H9l-5 4z M8 9h8 M8 13h5',settings:'M4 6h16 M4 12h16 M4 18h16 M8 3v6 M16 9v6 M10 15v6'};
function NavIcon({name}){const key=name==='course-workspace'?'learning':/settings|appearance|subscription/.test(name)?'settings':/fee|finance/.test(name)?'finance':/exam|attendance/.test(name)?'attendance':/holiday/.test(name)?'agenda':name;return <svg className="admin-nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false"><path d={navSymbols[key]||'M5 3h14v18H5z M9 8h6 M9 12h6 M9 16h3'}/></svg>;}
class ModuleBoundary extends React.Component {
  state = { error: false };
  static getDerivedStateFromError() { return { error: true }; }
  render() {
    return this.state.error ? <div className="admin-state" role="alert"><h2>This module could not load</h2><p>Reload this view to try again.</p><button onClick={() => location.reload()}>Reload view</button></div> : this.props.children;
  }
}
function nextSetupStep(steps) {
  if (!steps) return null;
  return [
    ['workspace-settings', 'Institution profile', steps.profile],
    ['academic', 'Academic structure', steps.period && steps.program && steps.section && steps.subject],
    ['people', 'Learners', steps.learner],
    ['attendance', 'Enrollment and activities', steps.enrollment && steps.activity],
    ['course-workspace', 'Learning content', steps.lesson],
  ].find(step => !step[2]);
}
function SetupGuide({ openStep }) {
  const [steps, setSteps] = useState(window.portalSetupSteps || null);
  const [expanded, setExpanded] = useState(false);
  const [opening, setOpening] = useState('');
  const [openError, setOpenError] = useState('');
  async function open(key) {
    if (opening) return;
    setOpening(key); setOpenError('');
    try { await openStep(key, steps); }
    catch (error) { setOpenError(error.message || 'This step could not open. Please try again.'); }
    finally { setOpening(''); }
  }
  useEffect(() => { const listener = event => setSteps(event.detail); document.addEventListener('setup:loaded', listener); return () => document.removeEventListener('setup:loaded', listener); }, []);
  const tasks = [
    ['workspace-settings', 'Institution profile', 'Confirm official email, time zone, and currency.', steps?.profile],
    ['academic', 'Academic structure', 'Create a period, a class or program, a section or batch, and subjects.', steps?.period && steps?.program && steps?.section && steps?.subject],
    ['people', 'Learners', 'Add the learners who will attend your courses.', steps?.learner],
    ['attendance', 'Enrollment and activities', 'Enroll learners and schedule a session or publish a course.', steps?.enrollment && steps?.activity],
    ['course-workspace', 'Learning content', 'Add a lesson to your learning catalogue.', steps?.lesson],
  ];
  const completed = tasks.filter(task => task[3]).length;
  const next = tasks.find(task => !task[3]);
  const complete = Boolean(steps) && !next;
  useEffect(() => { if (complete) setExpanded(false); }, [complete]);
  if (complete) return <section className="panel admin-setup-guide admin-setup-complete" aria-label="Workspace setup checklist">
    <div className="admin-setup-complete-label"><span aria-hidden="true">&#10003;</span><div><h2>Initial setup complete</h2><p role="status">{completed} of {tasks.length} setup steps complete</p></div></div>
    <details open={expanded} onToggle={event => setExpanded(event.currentTarget.open)}><summary>Review completed setup ({completed})</summary>
      <ol>{tasks.map(([key, title, help]) => <li key={key}><button type="button" disabled={!!opening} onClick={() => open(key)}>{title}</button><p>{help}</p></li>)}</ol>
      <p>These checks confirm initial records exist. Review each program, group and learner separately before teaching.</p>
    </details></section>;
  return <section className="panel admin-setup-guide" aria-label="Workspace setup checklist"><h2>Start here</h2>
    <p role="status">{steps ? completed + ' of ' + tasks.length + ' setup steps complete' : 'Checking workspace setup…'}</p>
    {steps && <><progress value={completed} max={tasks.length} aria-label="Workspace setup progress" />
    <p>{next ? 'Recommended next step: ' + next[1] : 'Your initial workspace setup is complete. You can revisit any step below.'}</p>
    {next && <button type="button" className="primary" disabled={!!opening} onClick={() => open(next[0])}>{opening === next[0] ? 'Opening ' + next[1] + '…' : 'Continue setup: ' + next[1]}</button>}</>}
    {openError && <p role="alert">{openError}</p>}
    {!complete && <ol aria-label="Remaining setup steps">{tasks.filter(task => !task[3]).map(([key, title, help]) => <li key={key}><button type="button" disabled={!!opening} onClick={() => open(key)}>{opening === key ? 'Opening ' + title + '…' : title}</button><p>{help}</p></li>)}</ol>}
    <details open={expanded} onToggle={event => setExpanded(event.currentTarget.open)}><summary>{complete ? 'Review completed setup' : 'View completed steps'} ({completed})</summary>
      <ol>{tasks.filter(task => task[3]).map(([key, title, help]) => <li key={key}><button type="button" disabled={!!opening} onClick={() => open(key)}>{title}</button><strong className="admin-setup-state">Complete</strong><p>{help}</p></li>)}</ol>
      {!completed && <p>No setup steps completed yet.</p>}
    </details>
    <details><summary>What do I need to add, and why?</summary>
      <p>For classroom attendance, follow the order below. For self-paced courses, start with Course catalogue and Learning; batches and scheduled sessions are needed when you run classes.</p>
      <ol>{[
        ['period', 'academic', 'Academic year / training cycle', 'The dates for teaching, for example 2026–27.'],
        ['program', 'academic', 'Class / program', 'What you offer, for example Grade 8 or IELTS preparation.'],
        ['section', 'academic', 'Section / batch', 'A group studying together, for example Morning batch. Create the period and program first.'],
        ['subject', 'academic', 'Subject', 'What a session teaches, for example Mathematics. Required for scheduling classroom sessions.'],
        ['learner', 'people', 'Student / learner', 'A person who will study with you. Creating a profile does not enroll them in a batch.'],
        ['enrollment', 'attendance', 'Enrollment', 'Assign each learner to the correct section or batch before recording attendance.'],
        ['activity', 'attendance', 'Session', 'Schedule the batch, subject, date and time, then open attendance. This activity check also counts published courses.'],
      ].map(([key, destination, title, explanation]) => <li key={key}><strong>{title}</strong><span className="admin-setup-state">{steps ? (steps[key] ? 'Added' : 'Not added yet') : 'Checking'}</span><p>{explanation}</p><button type="button" disabled={!!opening} onClick={() => open(destination)}>Open {destination === 'academic' ? 'Academics' : destination === 'people' ? 'People' : 'Attendance'}</button></li>)}</ol>
    </details>
    <p>Progress checks for at least one saved record, not every program or learner. Repeat enrollment for each learner and schedule sessions for each batch.</p></section>;
}

function currentRoute() {
  const raw = location.hash.slice(1) || location.pathname.split('/')[2] || 'overview';
  return ({ 'role-home': 'overview', 'institution-profile': 'workspace-settings', 'teaching-access': 'workspace-settings', learning: 'catalogue', notifications: 'operations', messages: 'operations' })[raw] || raw;
}
function App({ identity, initialModules }) {
  const [active, setActive] = useState(() => identity.platform_operator && currentRoute() === 'overview' ? 'platform-overview' : currentRoute());
  const [catalogue, setCatalogue] = useState(initialModules);
  const [search, setSearch] = useState('');
  useEffect(() => {
    if (!window.portalTheme) return;
    const branding = ['growth', 'enterprise', 'trial', 'legacy_all'].includes(catalogue.effective_plan);
    applyTheme({ ...window.portalTheme, can_brand: branding, effective_theme: { ...window.portalTheme.theme, palette: branding ? window.portalTheme.theme.palette : 'violet' } });
  }, [catalogue.effective_plan]);
  const layoutKey = 'eduverse_layout_' + identity.tenant_id + '_' + identity.user_id;
  const [compactMenu, setCompactMenu] = useState(() => localStorage.getItem(layoutKey) === 'enabled');
  const [customize, setCustomize] = useState(false);
  const [savedSetup, setSavedSetup] = useState(null);
  const [setupFeedback, setSetupFeedback] = useState('');
  useEffect(() => {
    if (!managers.includes(identity.role)) return;
    let timer, active = true, version = 0;
    const refresh = () => {
      const request = ++version;
      clearTimeout(timer);
      timer = setTimeout(async () => {
        try {
          const home = await window.portalLegacy.api('/home');
          if (!active || request !== version) return;
          const setup = home.items.find(item => item.kind === 'setup');
          if (setup) {
            window.portalSetupSteps = setup.steps;
            setSavedSetup(setup.steps);
            const next = nextSetupStep(setup.steps);
            const group = links.find(link => link[0] === next?.[0])?.[4];
            if (group) setCollapsed(previous => ({ ...previous, [group]: false }));
            setSetupFeedback('Changes saved successfully.');
            document.dispatchEvent(new CustomEvent('setup:loaded', { detail: setup.steps }));
          }
        } catch {
          if (active && request === version) setSetupFeedback('Changes were saved. Refresh the overview to update setup progress.');
        }
      }, 200);
    };
    document.addEventListener('setup:saved', refresh);
    return () => { active = false; clearTimeout(timer); document.removeEventListener('setup:saved', refresh); };
  }, []);

  const [collapsed, setCollapsed] = useState(() => {
    try { const saved = JSON.parse(localStorage.getItem(layoutKey + '_sections') || '{}'); return saved && typeof saved === 'object' && !Array.isArray(saved) ? saved : {}; } catch { return {}; }
  });
  useEffect(() => { localStorage.setItem(layoutKey + '_sections', JSON.stringify(collapsed)); }, [collapsed]);
  useEffect(() => {
    const group = links.find(link => link[0] === active)?.[4];
    if (group) setCollapsed(previous => previous[group] ? { ...previous, [group]: false } : previous);
  }, [active]);

  function toggleLayout(value) { setCompactMenu(value); localStorage.setItem(layoutKey, value ? 'enabled' : 'all'); }

  const [mobile, setMobile] = useState(false);
  const navigationRequest = useRef(0);
  const visible = links.filter(([key, , , roles]) => (!roles || roles.includes(identity.role)) && (!['platform-workspaces', 'platform-overview', 'platform-forms','platform-inspiration','platform-ai'].includes(key) || identity.platform_operator));
  const selected = visible.find(([key]) => key === active);
  const platformMode = identity.platform_operator && (active.startsWith('platform-') || active === 'subscription');
  useEffect(() => {
    document.getElementById('tenantName').textContent = platformMode ? 'Platform owner · all workspaces' : identity.tenant_name;
    if (active === 'platform-overview' && location.pathname === '/portal') history.replaceState({}, '', '/portal/platform-overview');
  }, [active, platformMode]);
  const module = catalogue.modules.find(item => item.key === selected?.[2]);
  const locked = module && !module.enabled;
  async function navigate(key, push = true) {
    if (key!==active && (window.dynamicFormUnsaved||window.dynamicEntryUnsaved||window.engagementUnsaved||window.learningHelpUnsaved||window.companionUnsaved||window.aiControlUnsaved) && !confirm('You have unsaved form changes. Leave this page?')) return false;
    const request = ++navigationRequest.current;
    document.body.dataset.portalNavigating = key;
    const previousUrl = location.pathname + location.search + location.hash;
    if (push) history.pushState({}, '', key === 'overview' ? '/portal' : '/portal/' + encodeURIComponent(key));
    try {
      const fresh = await window.portalLegacy.api('/workspace/modules');
      if (request !== navigationRequest.current) return false;
      setCatalogue(fresh);

      setActive(key); setMobile(false);
      const entry = visible.find(([id]) => id === key);
      const required = fresh.modules.find(item => item.key === entry?.[2]);
      if (entry && (!required || required.enabled) && !['subscription', 'appearance', 'platform-overview', 'custom-forms', 'platform-forms','enquiries','fee-plans','engagement-studio','platform-inspiration','learning-help','learning-companion','platform-ai'].includes(key)) {
        await ensure(key);
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
      }
      return true;
    } catch (error) {
      if (request === navigationRequest.current && push) history.replaceState({}, '', previousUrl);
      throw error;
    } finally {
      if (request === navigationRequest.current) delete document.body.dataset.portalNavigating;
    }
  }
  async function openSetupStep(key, steps) {
    if (!await navigate(key)) return;
    const control = key === 'academic'
      ? !steps?.period ? '#academic [data-open="year"]'
        : !steps?.program ? '#school-actions [data-setup-kind="classes"]'
        : !steps?.section ? '#school-actions [data-setup-kind="sections"]'
        : !steps?.subject ? '#school-actions button:first-child' : ''
      : key === 'people' && !steps?.learner ? '#people [data-open="student"]'
      : key === 'attendance' ? !steps?.enrollment ? '#school-actions [data-setup-kind="enrollments"]'
        : !steps?.activity ? '#school-actions [data-setup-kind="sessions"]' : '' : '';
    const destination = key === 'workspace-settings' ? '#institution-profile'
      : key === 'academic' ? '#academic' : key === 'people' ? '#people'
      : key === 'attendance' ? '#attendance' : '#course-workspace';
    let target;
    for (let attempt = 0; attempt < 30; attempt++) {
      target = control && document.querySelector(control);
      if (target && target.getClientRects().length && !target.disabled) break;
      target = null;
      if (!control) break;
      await new Promise(resolve => setTimeout(resolve, 100));
    }
    const section = document.querySelector(destination);
    if (target) { target.click(); return; }
    if (section && section.getClientRects().length) {
      section.scrollIntoView({ behavior: 'smooth', block: 'start' });
      const focus = section.querySelector('h2, h3, button:not(:disabled), input:not(:disabled)') || section;
      if (!focus.hasAttribute('tabindex') && !focus.matches('button, input, a, select')) focus.tabIndex = -1;
      focus.focus({ preventScroll: true });
    }
  }
  useEffect(() => {
    window.learningCompanionOpen = async context => { window.companionLessonContext=context; await navigate('learning-companion'); };
    window.openLearningLesson = async context => { await navigate('course-workspace'); if(window.adminPortal.active()==='course-workspace')await window.learningWorkspaceOpen?.(context); };
    window.learningHelpOpen = async context => { window.learningHelpContext=context; await navigate('learning-help'); };
    window.adminPortal = { navigate, active: () => active, modules: () => catalogue,
      reloadModules: async () => { const next = await window.portalLegacy.api('/workspace/modules'); setCatalogue(next); return next; } };
    const listener = () => { navigate(currentRoute(), false).catch(error => window.portalLegacy.notify(error.message)); };
    window.addEventListener('popstate', listener); window.addEventListener('hashchange', listener);
    if (location.hash) history.replaceState({}, '', active === 'overview' ? '/portal' : '/portal/' + active);
    return () => { window.removeEventListener('popstate', listener); window.removeEventListener('hashchange', listener); };
  }, [active, catalogue]);
  return <>
    <button className="admin-menu-button" aria-label="Open navigation" aria-expanded={mobile} aria-controls="admin-navigation" onClick={() => setMobile(!mobile)}>Menu</button>
    <aside className={'admin-sidebar' + (mobile ? ' is-open' : '')} id="admin-navigation">
      <a className="brand" href="/portal" onClick={event => { event.preventDefault(); navigate(identity.platform_operator ? 'platform-overview' : 'overview').catch(error => window.portalLegacy.notify(error.message)); }}><b>e</b>eduverse<i>.ai</i></a>
      <label className="admin-nav-search">Find a module<input value={search} onChange={event => setSearch(event.target.value)} placeholder="Search modules" type="search" /></label>
      {identity.platform_operator && <div className="admin-operator-mode"><strong>{platformMode ? 'Platform owner console' : 'Your own workspace'}</strong><button onClick={() => navigate(platformMode ? 'overview' : 'platform-overview').catch(error => window.portalLegacy.notify(error.message))}>{platformMode ? 'Open my workspace' : 'Open platform console'}</button>{platformMode && <button onClick={() => navigate('subscription').catch(error => window.portalLegacy.notify(error.message))}>Platform subscriptions</button>}</div>}
      {(platformMode ? ['Platform'] : ['Workspace', 'Learning', 'Operations', 'Administration']).map(group => <section className="admin-nav-group" key={group}>
        <button type="button" className="admin-section-toggle" aria-label={'Toggle ' + group + ' navigation'} aria-expanded={Boolean(search) || !collapsed[group]} aria-controls={'admin-group-' + group.toLowerCase()} onClick={() => setCollapsed(previous => ({ ...previous, [group]: !previous[group] }))}>{group}<span aria-hidden="true">{!search && collapsed[group] ? '+' : '−'}</span></button><nav id={'admin-group-' + group.toLowerCase()} aria-label={group} hidden={!search && Boolean(collapsed[group])}>{visible.filter(link => link[4] === group).map(([key, label, required]) => {
          const entitlement = catalogue.modules.find(item => item.key === required);
          const paid = entitlement && !entitlement.basic;
          return <a key={key} href={'#' + key} hidden={!label.toLowerCase().includes(search.toLowerCase()) || (compactMenu && entitlement && !entitlement.enabled)} aria-current={active === key ? 'page' : undefined}
            aria-label={label} className={(savedSetup && nextSetupStep(savedSetup)?.[0] === key ? 'admin-next-step ' : '') + (active === key ? 'active ' : '') + (entitlement && !entitlement.enabled ? 'admin-link-locked' : '')}
            onClick={event => { event.preventDefault(); navigate(key).catch(error => window.portalLegacy.notify(error.message)); }}>
            <span className="admin-nav-label"><NavIcon name={key}/><span>{label}</span></span>{key === 'agenda' && <span id="agenda-reminder-count" hidden />}{paid && <small>{entitlement.enabled ? 'Add-on' : 'Locked'}</small>}</a>;
        })}</nav>
      </section>)}
      <div className="admin-plan-note"><strong>{platformMode ? 'Platform owner' : ({ basic: 'Basic', growth: 'Growth', enterprise: 'Enterprise', trial: 'Full access trial', legacy_all: 'Existing full access' })[catalogue.effective_plan]}</strong><span>{platformMode ? 'Cross-workspace administration' : 'Basic modules always included'}</span></div>
    </aside>
    <div className="admin-route-content">
      {setupFeedback && <section className="admin-save-feedback" aria-label="Setup save result"><p role="status">{setupFeedback}</p>
        {savedSetup && nextSetupStep(savedSetup) ? <><p>Recommended next: <strong>{nextSetupStep(savedSetup)[1]}</strong></p><button className="primary" onClick={() => { const next = nextSetupStep(savedSetup); setSetupFeedback(''); navigate(next[0]); }}>Continue to {nextSetupStep(savedSetup)[1]}</button></> : savedSetup && <p>Your initial setup checklist is complete.</p>}
        <button type="button" onClick={() => setSetupFeedback('')} aria-label="Dismiss save confirmation">Dismiss</button>
      </section>}

      {managers.includes(identity.role) && <div className="admin-layout-toolbar"><button type="button" onClick={() => setCustomize(!customize)} aria-expanded={customize}>Customize navigation</button>{customize && <fieldset><legend>Navigation visibility</legend><label><input type="checkbox" checked={compactMenu} onChange={event => toggleLayout(event.target.checked)} /> Show only modules included in this subscription</label><p>Saved for your account in this browser. This changes navigation visibility; subscription grants remain controlled by the deployment administrator.</p></fieldset>}</div>}


      <div className="admin-page-heading"><div><p className="eyebrow">{active.startsWith('platform-') ? 'PLATFORM ADMINISTRATION' : 'INSTITUTION WORKSPACE'}</p><h1 tabIndex="-1">{selected?.[1] || 'Page unavailable'}</h1></div>
        <span className="admin-module-badge">{platformMode ? 'Platform owner' : active==='learning-companion' ? 'AI access' : module ? (module.basic ? 'Included' : 'Subscription module') : 'Workspace'}</span></div>
      {['overview', 'academic', 'people', 'attendance'].includes(active) && managers.includes(identity.role) && <SetupGuide openStep={openSetupStep} />}


      {active === 'overview' && <Overview links={visible} catalogue={catalogue} navigate={key => navigate(key).catch(error => window.portalLegacy.notify(error.message))} />}
      {!selected ? <div className="admin-state"><h2>This page is unavailable</h2><p>Choose a module available to your role.</p><button onClick={() => navigate('overview')}>Go to overview</button></div>
        : locked ? <div className="admin-state"><h2>{selected[1]} is not enabled</h2><p>Your workspace’s current plan does not include this module. A deployment administrator can enable it through Plan &amp; modules.</p><p>Your existing records are retained.</p>{managers.includes(identity.role) && <button onClick={() => navigate('subscription')}>View plan &amp; modules</button>}</div>
        : <ModuleBoundary key={active}><Suspense fallback={<div className="admin-skeleton" role="status">Loading workspace…</div>}>
          <WorkflowGuide module={active} role={identity.role} />
          {active==='platform-ai'?<AiControlCenter identity={identity} platform/>:active==='learning-companion'?(managers.includes(identity.role)?<AiControlCenter identity={identity}/>:<LearningCompanion identity={identity}/>):active==='learning-help'?<LearningHelp identity={identity}/>:['engagement-studio','platform-inspiration'].includes(active)?<InspirationStudio key={active} platform={active==='platform-inspiration'}/>:active==='fee-plans'?<FeePlanWorkspace/>:active==='enquiries'?<Enquiries identity={identity}/>:['custom-forms','platform-forms'].includes(active) ? <FormBuilder key={active} identity={identity} platform={active==='platform-forms'}/> : active === 'platform-overview' ? <PlatformOverview navigate={key => navigate(key).catch(error => window.portalLegacy.notify(error.message))} /> : active === 'appearance' ? <AppearancePage /> : active === 'subscription' ? <SubscriptionPage identity={identity} catalogue={catalogue} onChange={next => setCatalogue(next)} /> : <LegacyPage key={active} module={active} />}
        </Suspense></ModuleBoundary>}
    </div>
  </>;
}
async function boot() {
  const host = document.getElementById('admin-shell');
  try {
    const identity = await window.portalLegacy.api('/auth/me');
    window.portalIdentity = identity;
    window.portalLegacy.setTerms(identity.tenant_type);
    if (workspaceTerms(identity.tenant_type).group === 'Batch') {
      document.querySelectorAll('[data-institute-label]').forEach(node => { node.textContent = node.dataset.instituteLabel; });
      document.querySelectorAll('[data-institute-aria]').forEach(node => { node.setAttribute('aria-label', node.dataset.instituteAria); });
    }
    document.getElementById('tenantName').textContent = identity.tenant_name;
    document.getElementById('avatar').textContent = identity.display_name.split(' ').map(word => word[0]).join('').slice(0, 2);
    showWorkspaceLogo(identity.workspace_logo_url);
    const catalogue = await window.portalLegacy.api('/workspace/modules');
    applyTheme(await window.portalLegacy.api('/workspace/theme'));
    await script('/admin/shared.js');
    installFormExtensions();
    createRoot(host).render(<App identity={identity} initialModules={catalogue} />);
  } catch (error) {
    host.replaceChildren();
    const message = document.createElement('p'); message.setAttribute('role', 'alert'); message.textContent = error.message;
    const retry = document.createElement('button'); retry.textContent = 'Retry workspace'; retry.onclick = boot;
    host.append(message, retry);
  }
}
boot();
