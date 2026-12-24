import assert from 'node:assert/strict';
import { readFile, writeFile } from 'node:fs/promises';
import { resolve, relative } from 'node:path';
import { execFileSync } from 'node:child_process';
import { chromium } from 'playwright-core';
import { openModule } from '../tests/admin-navigation.mjs';

const directory = resolve(process.argv[2] || '');
assert.ok(relative(resolve('tmp/demo-workflow'), directory).split(/[\\/]/).every(part => part !== '..'), 'Choose a local demo-workflow evidence directory.');
const credentials = JSON.parse(await readFile(directory + '/credentials.json'));
const manifest = JSON.parse(await readFile(directory + '/verification.json'));
assert.equal(manifest.status, 'passed');
const tenant = Number(manifest.ids.tenant);
assert.ok(Number.isSafeInteger(tenant) && tenant > 0);
const summary = {};
const sql = `SELECT JSON_OBJECT(
  'learners',(SELECT COUNT(*) FROM student_profiles WHERE tenant_id=${tenant}),
  'batch_enrollments',(SELECT COUNT(*) FROM enrollments WHERE tenant_id=${tenant}),
  'attendance',(SELECT COUNT(*) FROM attendance_records WHERE tenant_id=${tenant}),
  'lessons',(SELECT COUNT(*) FROM lessons WHERE tenant_id=${tenant}),
  'invalid_batch_links',(SELECT COUNT(*) FROM enrollments e LEFT JOIN student_profiles p ON p.id=e.student_id AND p.tenant_id=e.tenant_id LEFT JOIN sections s ON s.id=e.section_id AND s.tenant_id=e.tenant_id WHERE e.tenant_id=${tenant} AND (p.id IS NULL OR s.id IS NULL)),
  'invalid_session_links',(SELECT COUNT(*) FROM class_sessions cs LEFT JOIN sections s ON s.id=cs.section_id AND s.tenant_id=cs.tenant_id LEFT JOIN subjects sub ON sub.id=cs.subject_id AND sub.tenant_id=cs.tenant_id WHERE cs.tenant_id=${tenant} AND (s.id IS NULL OR sub.id IS NULL))
);`;
const output = execFileSync('docker', ['compose', '-p', process.env.EDUVERSE_TEST_COMPOSE_PROJECT || 'eduverse-ai', 'exec', '-T', 'mysql', '/bin/sh', '-c', 'exec mysql -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE" -N -B -e "$1"', 'sh', sql], { encoding: 'utf8', stdio: ['pipe', 'pipe', 'pipe'] });
summary.database = JSON.parse(output.trim());
assert.deepEqual(summary.database, { learners: 4, batch_enrollments: 4, attendance: 3, lessons: 1, invalid_batch_links: 0, invalid_session_links: 0 });
summary.browser = [];
const browser = await chromium.launch({ executablePath: process.env.EDUVERSE_TEST_BROWSER || undefined });
try {
  const page = await browser.newPage({ viewport: { width: 390, height: 844 } });
  await page.goto(manifest.signIn, { waitUntil: 'domcontentloaded' });
  await page.locator('#loginForm input[name=email]').fill(credentials.accounts.owner);
  await page.locator('#loginForm input[name=password]').fill(credentials.password);
  await page.getByRole('button', { name: 'Sign in', exact: true }).click();
  await page.waitForURL('**/portal');
  for (const [module, target, text] of [
    ['people', '#students', 'Demo Isha'],
    ['academic', '#class-session', 'Morning Batch'],
    ['catalogue', '#courses', 'Demo Mathematics Foundations'],
    ['finance', '#finance', '700.00'],
    ['library', '#library', 'Demo Practical Mathematics'],
  ]) {
    await openModule(page, module);
    await page.waitForFunction(({ target, text }) => document.querySelector(target)?.textContent.includes(text), { target, text });
    assert.equal(await page.evaluate(() => document.documentElement.scrollWidth > innerWidth), false, module + ' must fit mobile width');
    summary.browser.push({ module, saved_record_visible: true, mobile_overflow: false });
  }
} finally { await browser.close(); }
await writeFile(directory + '/database-and-ui.json', JSON.stringify(summary, null, 2));
console.log(JSON.stringify(summary, null, 2));
