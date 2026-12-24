const api = '/api/v1';
const loginForm = document.querySelector('#loginForm');
const registerForm = document.querySelector('#registerForm');
const loginRecovery = document.querySelector('#login-recovery');
const recoveryForm = document.querySelector('#recoveryForm');
const accessForm = document.querySelector('#accessForm');
const accessStatus = document.createElement('p');
accessStatus.className = 'auth-success';
accessStatus.setAttribute('role', 'status');
accessStatus.hidden = true;
loginForm.prepend(accessStatus);

async function send(form, endpoint, errorElement, additional = {}) {
  errorElement.hidden = true;
  if (form === loginForm) loginRecovery.hidden = true;
  clearFormErrors(form);
  const payload = { ...Object.fromEntries(new FormData(form)), ...additional };
  const response = await fetch(`${api}${endpoint}`, {method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(payload)});
  const body = await response.json().catch(() => ({}));
  if (!response.ok) {
    if (form === loginForm && response.status === 401) loginRecovery.hidden = false;
    throw new FormRequestError(body, 'The request could not be completed.');
  }
  return body;
}
for (const [form, endpoint, errorId] of [
  [loginForm, '/auth/login', '#formError'],
  [registerForm, '/auth/register', '#registerError'],
]) {
  const summary = document.querySelector(errorId);
  form.addEventListener('submit', async event => {
    event.preventDefault();
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const body = await send(form, endpoint, summary);
      const workspace = form.elements.namedItem('tenant_slug').value;
      localStorage.setItem('eduverse_token', body.access_token);
      localStorage.setItem('eduverse_tenant', workspace);
      if (endpoint === '/auth/register') sessionStorage.setItem('eduverse_new_workspace', workspace.toLowerCase());
      window.location.assign('/portal');
    } catch (error) {
      showFormErrors(form, summary, error);
    } finally {
      submit.disabled = false;
    }
  });
}
function showForm(form, title, focus = false) {
  for (const card of [loginForm, registerForm, recoveryForm, accessForm]) card.hidden = card !== form;
  document.title = title + ' · EduVerse AI';
  if (focus) form.querySelector('input').focus();
}

function showRecovery(focus = false) {
  const email = loginForm.elements.namedItem('email');
  recoveryForm.elements.namedItem('email').value ||= email.value;
  recoveryForm.elements.namedItem('tenant_slug').value ||= loginForm.elements.namedItem('tenant_slug').value;
  showForm(recoveryForm, 'Recover account access', focus);
}

function showRegistration(register, focus = false) {
  showForm(register ? registerForm : loginForm, register ? 'Create a workspace' : 'Sign in', focus);
}
document.querySelector('#showRegister').addEventListener('click', () => {
  const registrationSlug = registerForm.elements.namedItem('tenant_slug');
  const loginSlug = loginForm.elements.namedItem('tenant_slug');
  if (!loginRecovery.hidden && !registrationSlug.value && loginSlug.validity.valid) {
    registrationSlug.value = loginSlug.value.toLowerCase();
  }
  openAccountPage('/register');
});
document.querySelector('#showLogin').addEventListener('click', () => openAccountPage(workspacePath('/sign-in')));
document.querySelector('#showRecovery').addEventListener('click', () => openAccountPage(workspacePath('/recover-account')));
document.querySelector('#requestAnotherLink').addEventListener('click', () => openAccountPage(workspacePath('/recover-account')));
document.querySelectorAll('[data-back-to-login]').forEach(button => {
  button.addEventListener('click', () => openAccountPage(workspacePath('/sign-in')));
});
document.querySelectorAll('.password-toggle').forEach(button => {
  const input = document.getElementById(button.getAttribute('aria-controls'));
  button.addEventListener('click', () => {
    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    button.textContent = reveal ? 'Hide password' : 'Show password';
  });
  button.hidden = false;
});
const workspaceType = registerForm.elements.namedItem('tenant_type');
const registrationTypes = new Map([['school', 'school'], ['coaching-institute', 'coaching_institute'], ['training-center', 'training_center']]);
const validWorkspace = value => /^[a-zA-Z0-9_-]{1,100}$/.test(value ?? '');
let accessLink;

function workspacePath(base) {
  const slug = loginForm.elements.namedItem('tenant_slug').value;
  return validWorkspace(slug) ? base + '/' + slug : base;
}

function openAccountPage(path) {
  if (location.pathname !== path || location.hash) {
    if (accessLink) history.replaceState(null, '', path);
    else history.pushState(null, '', path);
  }
  syncAccountPage(true);
}

recoveryForm.onsubmit = async event => {
  event.preventDefault();
  const submit = recoveryForm.querySelector('[type="submit"]');
  const result = document.querySelector('#recoveryStatus');
  submit.disabled = true;
  result.hidden = true;
  const error = document.querySelector('#recoveryError');
  try {
    const body = await send(recoveryForm, '/auth/recovery', error);
    result.textContent = body.message;
    result.hidden = false;
  } catch (failure) {
    showFormErrors(recoveryForm, error, failure);
  } finally {
    submit.disabled = false;
  }
};

accessForm.onsubmit = async event => {
  event.preventDefault();
  if (!accessLink) return;
  const link = accessLink;
  const { token, invite, workspace } = link;
  const submit = accessForm.querySelector('[type="submit"]');
  const error = document.querySelector('#accessError');
  submit.disabled = true;
  try {
    await send(accessForm, '/auth/access-link', error, {
      token, tenant_slug: workspace, purpose: invite ? 'invitation' : 'password_reset',
    });
    if (accessLink !== link) return;
    accessForm.reset();
    accessLink = undefined;
    history.replaceState(null, '', '/sign-in/' + workspace);
    accessStatus.textContent = invite ? 'Your invitation is accepted. You can now sign in.' : 'Your password was updated. Sign in with your new password.';
    accessStatus.hidden = false;
    showRegistration(false, true);
  } catch (failure) {
    showFormErrors(accessForm, error, failure);
  } finally {
    submit.disabled = false;
  }
};

function openAccessLink(route, workspace) {
  const fragment = new URLSearchParams(location.hash.slice(1));
  const invite = route === 'accept-invitation' || (route === 'sign-in' && fragment.has('invite'));
  const kind = invite ? 'invite' : 'reset';
  const token = fragment.get(kind);
  if (!validWorkspace(workspace) || !/^[a-f0-9]{64}$/i.test(token ?? '')) return false;
  const accessRoute = invite ? 'accept-invitation' : 'reset-password';
  if (route !== accessRoute) history.replaceState(null, '', '/' + accessRoute + '/' + workspace + '#' + kind + '=' + token);
  accessLink = { token, invite, workspace };
  accessForm.reset();
  clearFormErrors(accessForm);
  document.querySelector('#accessError').hidden = true;
  const title = accessLink.invite ? 'Accept your workspace invitation' : 'Reset your password';
  document.querySelector('#access-title').textContent = title;
  document.querySelector('#access-workspace').textContent = 'Workspace · ' + workspace;
  showForm(accessForm, title);
  return true;
}
function syncAccountPage(focus = false) {
  const [, route, segment] = location.pathname.split('/');
  accessLink = undefined;
  const verificationToken = new URLSearchParams(location.hash.slice(1)).get('verify');
  if (route === 'sign-in' && validWorkspace(segment) && /^[a-f0-9]{64}$/i.test(verificationToken ?? '')) {
    showRegistration(false);
    accessStatus.textContent = 'Confirm ownership of your email address.';
    accessStatus.hidden = false;
    const confirm = document.createElement('button');
    confirm.type = 'button';
    confirm.textContent = 'Confirm email address';
    accessStatus.append(confirm);
    confirm.onclick = async () => {
      confirm.disabled = true;
      try {
        await send(loginForm, '/auth/email-verification/confirm', document.querySelector('#formError'), {
          tenant_slug: segment, token: verificationToken,
        });
        history.replaceState(null, '', '/sign-in/' + segment);
        accessStatus.textContent = 'Email confirmed. You can sign in and enable email reminders in Agenda.';
      } catch (failure) {
        showFormErrors(loginForm, document.querySelector('#formError'), failure);
        confirm.disabled = false;
      }
    };
    return;
  }
  if (route === 'register') {
    if (registrationTypes.has(segment)) workspaceType.value = registrationTypes.get(segment);
    showRegistration(true, focus);
    return;
  }
  if (validWorkspace(segment)) {
    loginForm.elements.namedItem('tenant_slug').value = segment;
    recoveryForm.elements.namedItem('tenant_slug').value = segment;
  }
  if (['sign-in', 'accept-invitation', 'reset-password'].includes(route) && openAccessLink(route, segment)) return;
  if (route === 'accept-invitation' || route === 'reset-password') {
    history.replaceState(null, '', workspacePath('/recover-account'));
    showRecovery(focus);
  } else if (route === 'recover-account') {
    showRecovery(focus);
  } else {
    showRegistration(false, focus);
  }
}
syncAccountPage();
window.addEventListener('popstate', () => syncAccountPage());
document.querySelectorAll('.card button[disabled]').forEach(button => { button.disabled = false; });
document.querySelector('#auth-unavailable').hidden = true;
