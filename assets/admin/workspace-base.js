function workspaceTerms(type) {
  return ['coaching_institute', 'training_center'].includes(type)
    ? { period: 'Training cycle', program: 'Program', group: 'Batch', person: 'Learner', level: 'Program level' }
    : { period: 'Academic year', program: 'Class', group: 'Section', person: 'Student', level: 'Grade level' };
}

function showWorkspaceLogo(value) {
  const logo = document.querySelector('#workspace-logo');
  logo.hidden = true;
  logo.removeAttribute('src');
  if (!value) return;
  try {
    const source = new URL(value);
    if (!(source.protocol === 'https:' && !source.username && !source.password) && !/^data:image\/png;base64,[A-Za-z0-9+/]+={0,2}$/.test(value)) return;
    logo.onload = () => { logo.hidden = false; };
    logo.onerror = () => { logo.hidden = true; };
    logo.src = source.href;
  } catch {
    // The institution name remains visible if the configured image is unavailable.
  }
}

