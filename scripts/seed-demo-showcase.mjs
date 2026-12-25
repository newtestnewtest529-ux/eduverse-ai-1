import { spawnSync } from 'node:child_process';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
const count = Number(process.env.EDUVERSE_DEMO_SCENARIOS || 3);
if (!Number.isInteger(count) || count < 3 || count > 5) throw new Error('Choose 3–5 scenarios.');
const base = process.env.EDUVERSE_TEST_URL || 'http://localhost:8080';
const plan = { target: base, scenarios: count, expected: { workspaceAdmins: count, teachers: count, learners: count * 4, guardians: count }, scope: 'Separate institutes; one connected example of each implemented seed area per institute. No platform operators or live payments.' };
console.log(JSON.stringify(plan, null, 2));
if (process.argv.includes('--plan')) process.exit(0);
const directory = resolve('tmp/demo-workflow');
await mkdir(directory, { recursive: true });
const report = { ...plan, startedAt: new Date().toISOString(), runs: [] };
const file = resolve(directory, 'showcase-' + Date.now() + '.json');
for (let i = 0; i < count; i++) {
  console.log(`Institute scenario ${i + 1}/${count}`);
  const result = spawnSync(process.execPath, ['scripts/seed-workflow-demo.mjs'], { stdio: 'inherit', env: process.env });
  report.runs.push({ scenario: i + 1, passed: result.status === 0 });
  await writeFile(file, JSON.stringify(report, null, 2), { mode: 0o600 });
  if (result.status !== 0) { console.error('Stopped after failure. Existing demo records are preserved; inspect verification.json.'); process.exit(1); }
}
console.log('Demo complete. Private credentials and step evidence: tmp/demo-workflow/<workspace>/');
