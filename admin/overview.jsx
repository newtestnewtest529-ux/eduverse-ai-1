import React, { lazy, Suspense, useEffect, useState } from 'react';

const HelpOverview=lazy(()=>import('./learning-help.jsx').then(module=>({default:module.HelpOverview})));
const LearnerEngagement=lazy(()=>import('./learner-engagement.jsx'));
const descriptions = {
  'learning-companion':'Teacher-approved AI explanations, practice and teacher escalation',
  'learning-help':'Private lesson questions, teacher replies and resolution',
  'fee-plans':'Reusable fee schedules, learner installments and invoice balances',
  enquiries: 'Public enquiries, assigned counselling and application conversion',
  'custom-forms': 'Complete published custom forms and review saved values',
  agenda: 'Upcoming sessions, deadlines and reminders', people: 'Learner profiles and identifiers', family: 'Linked learners and family permissions',
  academic: 'Periods, programs, batches and subjects', 'school-holidays': 'Non-teaching dates and calendar changes', catalogue: 'Create and organize course records',
  'course-workspace': 'Lessons, assignments and course progress', attendance: 'Enrollment, sessions and attendance registers', 'school-exams': 'Assessments, attempts and results',
  admissions: 'Applications, review and admission decisions', operations: 'Announcements, messages and notifications', finance: 'Invoices, payments, balances and receipts',
  'report-cards': 'Review, publish and download academic reports', library: 'Books, copies, loans and reservations', campus: 'Transport and hostel assignments',
  'workspace-reporting': 'Permitted summaries from connected workspaces', 'workspace-settings': 'Institution profile, invitations and staff access',
  appearance: 'Workspace colours, spacing and text size', subscription: 'Inspect the plan and enabled modules', 'platform-workspaces': 'Deployment administration and workspace access',
};
export default function Overview({ links, catalogue, navigate }) {
  const [data, setData] = useState(null), [error, setError] = useState(''), [loading, setLoading] = useState(true), [refresh, setRefresh] = useState(0);
  useEffect(() => {
    let active = true; setLoading(true); setError('');
    window.portalLegacy.api('/home').then(result => { if (active) setData(result.overview); }).catch(failure => { if (active) setError(failure.message); }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [refresh, catalogue.effective_plan]);
  const available = links.filter(([key, , required, , group]) => key !== 'overview' && group !== 'Platform' && (!required || catalogue.modules.some(item => item.key === required && item.enabled)));
  const allowed = key => available.some(entry => entry[0] === key);
  const managerTitle = ({ coaching_institute: 'Your institute, today', training_center: 'Your training center, today' })[data?.workspace_type] || 'Your institution, today';
  const title = ({ organization_owner: managerTitle, platform_admin: managerTitle, teacher: 'Your teaching day', accountant: 'Your finance desk', librarian: 'Your library desk', student: 'Your learning day', guardian: 'Your family overview', parent: 'Your family overview' })[data?.role] || 'Your workspace, today';
  const cards=(data?.cards||[]).filter(card=>allowed(card.module));
  const rank=card=>/Learners|My learners/.test(card.label)?0:/Sessions today/.test(card.label)?1:/Attendance to record/.test(card.label)?2:/Outstanding/.test(card.label)?3:4;
  const ordered=[...cards].sort((a,b)=>rank(a)-rank(b));
  const attention=cards.filter(card=>/Waiting for grading|Applications to review|Attendance to record/.test(card.label)&&Number(card.value)>0);
  const metric=card=><button className="admin-metric" key={card.label} onClick={()=>navigate(card.module)}><span>{card.label}</span><strong>{card.value}</strong><small>{card.detail}</small><span className="admin-metric-action">View details</span></button>;
  return <section className="admin-overview" aria-label="Workspace modules">
    <div className="admin-overview-intro"><div><p className="eyebrow">DAILY COMMAND CENTER</p><h2>{title}</h2><p>{data ? data.date + ' · ' + data.timezone : 'Live information for your role'}</p><small>{data && 'Updated ' + new Date(data.generated_at).toLocaleTimeString()}</small></div><button onClick={() => setRefresh(value => value + 1)} disabled={loading}>Refresh dashboard</button></div>
    {attention.length>0&&<div className="admin-attention-bar" aria-label="Pending workspace work"><strong>Needs attention</strong>{attention.map(card=><button key={card.label} onClick={()=>navigate(card.module)}>{card.value} {card.label.toLowerCase()}</button>)}</div>}
    {loading && <p role="status">Updating dashboard…</p>}{error && <p role="alert">Could not refresh dashboard: {error}{data && ' Previously loaded values remain below.'}</p>}
    {loading&&!data&&<div className="admin-metric-grid admin-metric-skeleton" aria-hidden="true">{[1,2,3,4].map(n=><div key={n}/>)}</div>}
    <div className="admin-metric-grid">{ordered.slice(0,4).map(metric)}</div>
    {ordered.length>4&&<details className="admin-extra-metrics"><summary>More workspace metrics ({ordered.length-4})</summary><div className="admin-metric-grid">{ordered.slice(4).map(metric)}</div></details>}

    {data?.attendance && <div className="admin-daily-grid"><section className="panel"><h3>Attendance coverage today</h3><p><strong>{data.attendance.marked}</strong> of {data.attendance.expected} expected marks recorded</p><progress max={data.attendance.expected || 1} value={data.attendance.marked} aria-label="Attendance recording coverage" /><p>{data.attendance.unmarked} unmarked · {data.attendance.absent} recorded absent</p><small>Includes sessions that have not started. This measures recording progress, not attendance percentage.</small><button onClick={() => navigate('attendance')}>Open attendance</button></section><section className="panel"><h3>Today’s teaching schedule</h3>{data.sessions.length ? <ol className="admin-session-list">{data.sessions.map(session => <li key={session.id}><time>{session.starts_at.slice(11,16)}</time><div><strong>{session.subject}</strong><p>{session.program} · {session.group_name}</p><small>{session.marked}/{session.expected} marks recorded</small></div></li>)}</ol> : <p>No sessions scheduled for today.</p>}<p><small>Showing up to six sessions in workspace local time.</small></p>{allowed('agenda') && <button onClick={() => navigate('agenda')}>Open agenda</button>}</section></div>}
    {['student','teacher'].includes(data?.role)&&<Suspense fallback={<p role="status">Loading learning space...</p>}><LearnerEngagement role={data.role} navigate={navigate}/></Suspense>}
    {['student','teacher','organization_owner','platform_admin'].includes(data?.role)&&allowed('learning-help')&&<Suspense fallback={<p>Loading learner support…</p>}><HelpOverview role={data.role} navigate={navigate}/></Suspense>}
    {data?.role==='student'&&allowed('learning-companion')&&<section className="panel companion-overview"><p className="eyebrow">A CLEARER NEXT STEP</p><h3>Understand it in your language</h3><p>Explore teacher-approved AI explanations and practice in English, Hindi or Marathi. Availability depends on institute authorization and provider setup.</p><button onClick={()=>navigate('learning-companion')}>Open AI learning companion</button></section>}
    <details className="admin-all-sections"><summary>All workspace sections ({available.length})</summary>
    {['Workspace', 'Learning', 'Operations', 'Administration'].map(group => {
      const entries = available.filter(entry => entry[4] === group);
      return entries.length > 0 && <section key={group} aria-label={group + ' shortcuts'}><h3>{group}</h3><div className="admin-shortcut-grid">{entries.map(([key, label]) => <button type="button" key={key} onClick={() => navigate(key)}><strong>{label}</strong><span>{descriptions[key]}</span><span className="admin-shortcut-open">Open section →</span></button>)}</div></section>;
    })}</details>
  </section>;
}
