import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { readFile } from 'node:fs/promises';
import { join, extname } from 'node:path';
import { test } from 'node:test';
import { chromium } from 'playwright-core';

const root = process.cwd();
const mime = { '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json' };

test('remaining setup button opens its learner form and reports navigation failure', async () => {
  const modules = ['people', 'academics', 'attendance', 'learning', 'family', 'agenda'].map(key => ({ key, enabled: true, basic: true }));
  let failModuleCheck = false;
  const server = createServer(async (request, response) => {
    const path = new URL(request.url, 'http://localhost').pathname;
    if (path.startsWith('/api/v1/')) {
      const body = path === '/api/v1/auth/me'
        ? { user_id: 1, tenant_id: 1, tenant_name: 'Demo academy', role: 'organization_owner', display_name: 'Demo Owner', tenant_type: 'coaching_institute' }
        : path === '/api/v1/workspace/modules'
          ? failModuleCheck ? { messages: { error: 'Module check unavailable' } } : { effective_plan: 'trial', modules }
        : path === '/api/v1/workspace/theme' ? { theme: { palette: 'violet', density: 'comfortable', text_size: 'standard' }, effective_theme: { palette: 'violet', density: 'comfortable', text_size: 'standard' } }
        : path === '/api/v1/home' ? { title: 'Workspace priorities', items: [{ kind: 'setup', title: 'Workspace setup', steps: { profile: true, period: true, program: true, section: true, subject: true, learner: false, enrollment: false, activity: false, lesson: false } }], overview: { role: 'organization_owner', workspace_type: 'coaching_institute', cards: [], date: '2026-12-27', timezone: 'Asia/Kolkata', generated_at: '2026-12-27T00:00:00Z' } }
        : path === '/api/v1/students' ? { data: [], meta: { total: 0 } } : { data: [] };
      response.writeHead(path === '/api/v1/workspace/modules' && failModuleCheck ? 503 : 200, { 'Content-Type': 'application/json' });
      response.end(JSON.stringify(body)); return;
    }
    const file = path === '/portal' || path.startsWith('/portal/') ? join(root, 'assets/admin/portal.html')
      : path.startsWith('/admin/') ? join(root, 'assets', path.slice(1)) : join(root, path.slice(1));
    try { const content = await readFile(file); response.writeHead(200, { 'Content-Type': mime[extname(file)] || 'application/octet-stream' }); response.end(content); }
    catch { response.writeHead(404); response.end(); }
  });
  await new Promise(resolve => server.listen(0, '127.0.0.1', resolve));
  const origin = `http://127.0.0.1:${server.address().port}`;
  const browser = await chromium.launch({ executablePath: process.env.EDUVERSE_TEST_BROWSER || 'C:/Program Files/Google/Chrome/Application/chrome.exe', args: ['--no-proxy-server'] });
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(7000);
    await page.addInitScript(() => { localStorage.setItem('eduverse_token', 'mock'); localStorage.setItem('eduverse_tenant', 'demo'); });
    await page.goto(origin + '/portal');
    const guide = page.getByRole('region', { name: 'Workspace setup checklist' });
    await guide.getByRole('button', { name: 'Learners', exact: true }).waitFor();
    await guide.getByRole('button', { name: 'Learners', exact: true }).click();
    await page.waitForURL('**/portal/people');
    await page.getByRole('dialog').getByRole('heading', { name: /Add learner/i }).waitFor();
    await page.getByRole('dialog').getByRole('button', { name: /close/i }).click();
    await guide.getByRole('button', { name: 'Learners', exact: true }).click();
    await page.getByRole('dialog').getByRole('heading', { name: /Add learner/i }).waitFor();
    await page.getByRole('dialog').getByRole('button', { name: /close/i }).click();
    await page.goto(origin + '/portal');
    await guide.getByRole('button', { name: 'Learners', exact: true }).waitFor();
    failModuleCheck = true;
    await guide.getByRole('button', { name: 'Learners', exact: true }).click();
    await guide.getByRole('alert').getByText('Module check unavailable').waitFor();
    assert.equal(new URL(page.url()).pathname, '/portal');
  } finally { await browser.close(); await new Promise(resolve => server.close(resolve)); }
});
