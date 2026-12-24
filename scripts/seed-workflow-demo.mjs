import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const base = process.env.EDUVERSE_TEST_URL || 'http://localhost:8080';
assert.ok(['localhost', '127.0.0.1', '[::1]'].includes(new URL(base).hostname), 'Demo seeding is restricted to localhost.');
const slug = 'workflow_demo_' + randomUUID().slice(0, 8);
const directory = resolve('tmp/demo-workflow', slug);
await mkdir(directory, { recursive: true });
const password = 'Demo-' + randomUUID();
const manifest = { workspace: slug, signIn: base + '/sign-in/' + slug, createdAt: new Date().toISOString(), status: 'running', steps: [], ids: {} };
const credentials = { workspace: slug, password, accounts: { owner: 'owner@example.test', teacher: 'teacher@example.test', learner: 'aarav@example.test', guardian: 'guardian@example.test' } };
await writeFile(directory + '/credentials.json', JSON.stringify(credentials, null, 2), { mode: 0o600 });
const save = () => writeFile(directory + '/verification.json', JSON.stringify(manifest, null, 2));
let ownerHeaders = {};
async function api(path, method = 'GET', data, status = 200, headers = ownerHeaders) {
  const response = await fetch(base + '/api/v1' + path, { method, headers: { 'Content-Type': 'application/json', ...headers }, body: data === undefined ? undefined : JSON.stringify(data), signal: AbortSignal.timeout(30000) });
  const result = await response.json();
  assert.equal(response.status, status, method + ' ' + path + ': ' + JSON.stringify(result.messages || result.error || 'Unexpected response'));
  return result;
}
const post = (path, data, status = 201) => api(path, 'POST', data, status);
async function login(email) {
  const account = await api('/auth/login', 'POST', { tenant_slug: slug, email, password }, 200, {});
  return { Authorization: 'Bearer ' + account.access_token, 'X-Tenant-Slug': slug };
}
async function step(name, work) {
  const record = { number: manifest.steps.length + 1, name, status: 'running' };
  manifest.steps.push(record); await save();
  try { record.evidence = await work(); record.status = 'passed'; await save(); console.log(record.number + '. PASS ' + name); }
  catch (error) { record.status = 'failed'; record.error = error.message; manifest.status = 'failed'; await save(); throw error; }
}
const ids = manifest.ids;
try {
  await step('Register a separate coaching workspace and verify owner identity', async () => {
    const account = await api('/auth/register', 'POST', { tenant_name: 'Workflow Demo Institute', tenant_slug: slug, tenant_type: 'coaching_institute', display_name: 'Demo Owner', email: credentials.accounts.owner, password }, 201, {});
    ownerHeaders = { Authorization: 'Bearer ' + account.access_token, 'X-Tenant-Slug': slug };
    const identity = await api('/auth/me');
    assert.equal(identity.role, 'organization_owner');
    ids.tenant = identity.tenant_id;
    return { tenant_id: ids.tenant, role: identity.role };
  });
  await step('Save and read back institution settings', async () => {
    await api('/workspace/profile', 'PUT', { contact_email: 'office@example.test', city: 'Pune', country: 'India', timezone: 'Asia/Kolkata', currency: 'INR', tagline: 'Fictional data for workflow verification' });
    const { profile } = await api('/workspace/profile');
    assert.equal(profile.timezone, 'Asia/Kolkata'); assert.equal(profile.currency, 'INR');
    return { city: profile.city, timezone: profile.timezone, currency: profile.currency };
  });
  await step('Create training cycle, program, batch and subjects in dependency order', async () => {
    ids.year = (await post('/academic-years', { name: 'Demo Training Cycle 2026–27', starts_on: '2026-01-01', ends_on: '2027-12-31', status: 'active' })).id;
    ids.program = (await post('/school/classes', { academic_year_id: ids.year, name: 'Foundation Mathematics', grade_level: 'Foundation' })).id;
    ids.batch = (await post('/school/sections', { class_id: ids.program, name: 'Morning Batch', capacity: 20 })).id;
    ids.subject = (await post('/subjects', { code: 'DEMO-MATH', name: 'Mathematics', description: 'Fictional foundation subject' })).id;
    const school = await api('/school/register');
    assert.ok(school.classes.some(row => Number(row.id) === Number(ids.program) && Number(row.academic_year_id) === Number(ids.year)));
    assert.ok(school.sections.some(row => Number(row.id) === Number(ids.batch) && Number(row.class_id) === Number(ids.program)));
    assert.ok((await api('/subjects')).data.some(row => Number(row.id) === Number(ids.subject)));
    return { period: ids.year, program: ids.program, batch: ids.batch, subject: ids.subject };
  });
  await step('Create teacher and grant batch/subject teaching access', async () => {
    ids.teacher = await post('/teachers', { display_name: 'Demo Teacher Meera', email: credentials.accounts.teacher, staff_number: 'DEMO-T01', password });
    ids.teachingGrant = (await post('/school/teaching-assignments', { staff_id: ids.teacher.id, section_id: ids.batch, subject_id: ids.subject })).id;
    assert.ok((await api('/teachers')).data.some(row => Number(row.id) === Number(ids.teacher.id)));
    return { teacher: ids.teacher.id, grant: ids.teachingGrant };
  });
  const learners = [];
  await step('Create three learner profiles, then enroll them in the batch', async () => {
    for (const [index, name] of ['Aarav', 'Diya', 'Kabir'].entries()) {
      const person = await post('/students', { display_name: 'Demo ' + name, email: name.toLowerCase() + '@example.test', student_number: 'DEMO-L0' + (index + 1), password });
      const enrollment = await post('/school/enrollments', { student_id: person.id, section_id: ids.batch, enrolled_on: '2026-11-01' });
      learners.push({ ...person, enrollment_id: enrollment.id, student_number: 'DEMO-L0' + (index + 1) });
    }
    ids.learners = learners;
    assert.equal((await api('/students')).data.length, 3);
    return { learner_ids: learners.map(row => row.id), enrollment_ids: learners.map(row => row.enrollment_id) };
  });
  await step('Schedule a session, verify roster, and save three attendance marks', async () => {
    ids.session = (await post('/school/sessions', { section_id: ids.batch, subject_id: ids.subject, starts_at: '2026-11-29 09:00:00', ends_at: '2026-11-29 10:00:00', room: 'Demo Room 1' })).id;
    assert.equal((await api('/school/sessions/' + ids.session + '/roster')).data.length, 3);
    for (const [index, learner] of learners.entries()) await post('/attendance', { session_id: ids.session, student_id: learner.id, status: ['present', 'late', 'absent'][index] }, 200);
    const rows = (await api('/school/sessions/' + ids.session + '/roster')).data;
    assert.deepEqual(rows.map(row => row.status).sort(), ['absent', 'late', 'present']);
    return { session: ids.session, roster_count: rows.length, statuses: rows.map(row => row.status) };
  });
  await step('Create draft course, module and lesson before publishing and enrolling the batch', async () => {
    ids.course = (await post('/courses', { title: 'Demo Mathematics Foundations', description: 'Fictional course demonstrating connected workflows.', status: 'draft' })).id;
    ids.module = (await post('/learning/courses/' + ids.course + '/modules', { title: 'Numbers and Evidence', position: 1 })).id;
    ids.lesson = (await post('/learning/modules/' + ids.module + '/lessons', { title: 'Demo: Understanding fractions', position: 1, content_type: 'text', content: 'One half plus one quarter equals three quarters. Explain the steps in your own words.', published: true })).id;
    await api('/courses/' + ids.course, 'PUT', { status: 'published' });
    const enrolled = await post('/learning/courses/' + ids.course + '/batch-enrollment', { section_id: ids.batch }, 200);
    assert.equal(enrolled.added_count, 3);
    return { course: ids.course, module: ids.module, lesson: ids.lesson, enrolled: enrolled.active_count };
  });
  const learnerHeaders = await login(credentials.accounts.learner);
  await step('Sign in as learner, read course and persist lesson completion', async () => {
    const course = await api('/learning/courses/' + ids.course, 'GET', undefined, 200, learnerHeaders);
    assert.equal(course.modules[0].lessons[0].title, 'Demo: Understanding fractions');
    await api('/learning/lessons/' + ids.lesson + '/completion', 'PUT', undefined, 200, learnerHeaders);
    assert.ok((await api('/learning/courses/' + ids.course, 'GET', undefined, 200, learnerHeaders)).modules[0].lessons[0].completed_at);
    return { learner: learners[0].id, completed_lesson: ids.lesson };
  });
  await step('Create assignment, submit as learner, grade and verify gradebook', async () => {
    ids.assignment = (await post('/learning/courses/' + ids.course + '/assignments', { title: 'Demo Fraction Practice', instructions: 'Explain one half plus one quarter.', max_score: '10.00', available_at: '2026-01-01 00:00:00', due_at: '2027-12-31 23:59:59' })).id;
    await api('/learning/assignments/' + ids.assignment + '/submission', 'PUT', { submission_text: 'Two quarters plus one quarter equals three quarters.' }, 200, learnerHeaders);
    const submissions = await api('/learning/assignments/' + ids.assignment + '/submissions');
    const submission = submissions.data[0];
    ids.submission = submission.id;
    await api('/learning/assignments/' + ids.assignment + '/submissions/' + submission.id + '/grade', 'PUT', { score: '9.00', feedback: 'Clear explanation.', version_number: submission.version_number });
    const book = await api('/learning/courses/' + ids.course + '/gradebook');
    assert.ok(book.data.some(row => Number(row.points_earned) === 9));
    return { assignment: ids.assignment, submission: ids.submission, points_earned: 9 };
  });
  await step('Issue invoice, record a partial payment and verify learner balance', async () => {
    ids.invoice = (await post('/fees/invoices', { student_id: learners[0].id, issued_on: '2026-11-29', due_on: '2026-12-15', currency: 'INR', items: [{ description: 'Demo tuition', amount: '1000.00' }, { description: 'Demo materials', amount: '200.00' }] })).id;
    ids.payment = (await post('/fees/invoices/' + ids.invoice + '/payments', { amount: '500.00', reference: 'DEMO-PAY-001', paid_on: '2026-11-29' }, 200)).id;
    const invoice = await api('/fees/invoices/' + ids.invoice, 'GET', undefined, 200, learnerHeaders);
    assert.equal(invoice.data.balance, '700.00'); assert.equal(invoice.data.status, 'partial');
    return { invoice: ids.invoice, payment: ids.payment, total: '1200.00', paid: '500.00', balance: invoice.data.balance };
  });
  await step('Create guardian, link learner and verify permitted family records', async () => {
    ids.guardian = (await post('/guardians', { display_name: 'Demo Guardian', email: credentials.accounts.guardian, password })).id;
    await api('/guardians/' + ids.guardian + '/students/' + learners[0].id, 'PUT', { relationship: 'Parent', can_view_attendance: true, can_view_academics: true, can_view_fees: true });
    const headers = await login(credentials.accounts.guardian);
    assert.equal((await api('/family/students', 'GET', undefined, 200, headers)).data.length, 1);
    assert.equal((await api('/family/students/' + learners[0].id + '/attendance', 'GET', undefined, 200, headers)).data[0].status, 'present');
    assert.equal((await api('/fees/invoices/' + ids.invoice, 'GET', undefined, 200, headers)).data.balance, '700.00');
    return { guardian: ids.guardian, learner: learners[0].id, balance: '700.00' };
  });
  await step('Add library book, two physical copies and an active loan', async () => {
    ids.book = (await post('/library/books', { title: 'Demo Practical Mathematics', author: 'Fictional Author' })).id;
    for (const barcode of ['DEMO-BOOK-01', 'DEMO-BOOK-02']) await post('/library/copies', { book_id: ids.book, barcode });
    ids.loan = (await post('/library/loans', { barcode: 'DEMO-BOOK-01', student_number: learners[0].student_number, due_on: '2026-12-15' })).id;
    assert.equal((await api('/library/loans', 'GET', undefined, 200, learnerHeaders)).data.length, 1);
    return { book: ids.book, copies: 2, loan: ids.loan };
  });
  await step('Publish announcement and verify learner visibility', async () => {
    ids.announcement = (await post('/announcements', { title: 'Demo: Welcome to Morning Batch', body: 'This is fictional workflow demonstration data. Bring a notebook to the next session.', audience: 'students' })).id;
    assert.ok((await api('/announcements', 'GET', undefined, 200, learnerHeaders)).data.some(row => Number(row.id) === Number(ids.announcement)));
    return { announcement: ids.announcement };
  });
  await step('Create campus services and dated learner assignments', async () => {
    ids.vehicle = (await post('/campus/vehicles', { name: 'Demo Shuttle', vehicle_identifier: 'DEMO-BUS-01', capacity: 10 })).id;
    ids.route = (await post('/campus/routes', { vehicle_id: ids.vehicle, name: 'Demo North Route', position: 1 })).id;
    ids.transport = (await post('/campus/transport-assignments', { route_id: ids.route, student_id: learners[0].id, pickup_point: 'Demo Stop', valid_from: '2026-11-29' })).id;
    ids.hostel = (await post('/campus/hostels', { name: 'Demo Residence' })).id;
    ids.room = (await post('/campus/rooms', { hostel_id: ids.hostel, room_number: 'D101', capacity: 2 })).id;
    ids.hostelAssignment = (await post('/campus/hostel-assignments', { room_id: ids.room, student_id: learners[1].id, starts_on: '2026-11-29', ends_on: '2026-12-31' })).id;
    assert.equal((await api('/campus/transport-assignments')).data.length, 1);
    assert.equal((await api('/campus/hostel-assignments')).data.length, 1);
    return { transport: ids.transport, hostel_assignment: ids.hostelAssignment };
  });
  await step('Create admission application and admit a fourth learner into the batch', async () => {
    ids.application = (await post('/admissions', { applicant_name: 'Demo Isha', applicant_email: 'isha@example.test', requested_grade: 'Foundation', academic_year_id: ids.year })).id;
    const result = await post('/admissions/' + ids.application + '/decision', { decision: 'admit', section_id: ids.batch, enrolled_on: '2026-11-29', student_number: 'DEMO-L04', password }, 200);
    const application = await api('/admissions/' + ids.application);
    assert.equal(application.data.status, 'admitted');
    assert.ok(result.enrollment_id); assert.equal((await api('/students')).data.length, 4);
    return { application: ids.application, enrollment: result.enrollment_id, learner_count: 4, note: 'The fourth learner is not automatically enrolled in the course; batch course enrollment happened earlier.' };
  });
  manifest.status = 'passed'; await save();
  console.log('Verified demo workspace: ' + slug);
  console.log('Evidence and local demo credentials: ' + directory);
} catch (error) {
  console.error(error.message); console.error('Stopped; inspect ' + directory + '/verification.json'); process.exitCode = 1;
}
