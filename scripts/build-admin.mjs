import { build } from 'esbuild';
import { mkdir, readFile, writeFile } from 'node:fs/promises';

const out = 'assets/admin';
await mkdir(out + '/legacy', { recursive: true });
const read = async file => (await readFile(file, 'utf8')).replaceAll('\r\n', '\n');
await mkdir(out + '/templates', { recursive: true });
const portal = await read('portal.html');
const panels = JSON.parse(await read('admin/module-panels.json'));
function elementRange(html, id) {
  const opening = new RegExp('<([a-z][a-z0-9]*)\\b[^>]*\\bid="' + id + '"[^>]*>', 'i').exec(html);
  if (!opening) throw new Error('Missing module element: ' + id);
  const tags = new RegExp('</?' + opening[1] + '\\b[^>]*>', 'gi');
  tags.lastIndex = opening.index;
  let depth = 0;
  for (let tag; (tag = tags.exec(html));) {
    depth += tag[0].startsWith('</') ? -1 : 1;
    if (depth === 0) return [opening.index, tags.lastIndex];
  }
  throw new Error('Unclosed module element: ' + id);
}
for (const [key, ids] of Object.entries(panels)) {
  const html = ids.map(id => { const [start, end] = elementRange(portal, id); return portal.slice(start, end); }).join('\n');
  await writeFile(out + '/templates/' + key + '.html', html);
}
const [stashStart, stashEnd] = elementRange(portal, 'portal-module-stash');
await writeFile(out + '/portal.html', portal.slice(0, stashStart) + '<div id="portal-module-stash" hidden></div>' + portal.slice(stashEnd));
const workspace = await read('workspace.js');
const workspaceAt = workspace.indexOf("document.addEventListener('DOMContentLoaded'");
await writeFile(out + '/workspace-base.js', workspace.slice(0, workspaceAt));
await writeFile(out + '/legacy/settings.js', workspace.slice(workspaceAt)
  .replace("document.addEventListener('DOMContentLoaded', async () => {", '(async () => {')
  .replace('});\n\nfunction setupInvitations', '})();\n\nfunction setupInvitations'));
const operations = (await read('operations.js')).replaceAll('\r\n', '\n');
const chunks = operations.split(/\n(?=\(\(\) => \{)/);
if (chunks.length !== 9) throw new Error('Review operations script boundaries before building.');
const names = ['shared', 'holidays', 'platform', 'messages', 'notifications', 'workspace-reports', 'campus', 'announcements', 'library'];
for (let i = 0; i < chunks.length; i++) await writeFile(out + (i ? '/legacy/' : '/') + names[i] + '.js', chunks[i]);
const home = await read('home.js');
await writeFile(out + '/legacy/home.js', home.slice(home.indexOf('(() => {'))
  .replace("document.addEventListener('DOMContentLoaded', async () => {", '(async () => {')
  .replace('  });\n})();', '  })();\n})();'));
const quizzes = await read('quizzes.js');
const quizAt = quizzes.indexOf('const mountCourseQuizzes');
await writeFile(out + '/downloads.js', quizzes.slice(0, quizAt));
await writeFile(out + '/legacy/quizzes.js', quizzes.slice(quizAt));
await build({ entryPoints: ['admin/main.jsx','admin/public-enquiry.jsx'], outdir: out, bundle: true, splitting: true, format: 'esm',
  minify: true, sourcemap: false, target: ['es2022'], define: { 'process.env.NODE_ENV': '"production"' },
  chunkNames: 'chunks/[name]-[hash]' });
