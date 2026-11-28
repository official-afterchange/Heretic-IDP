'use strict';

// Heretic IDP account manager. Talks only to this server's JSON APIs.
// The access token lives in sessionStorage (closed tab = logged out); the client token in localStorage.

const app = document.getElementById('app');
const serverName = document.body.dataset.serverName || 'Heretic IDP';

const store = {
  get token() { return sessionStorage.getItem('heretic.accessToken'); },
  set token(v) { v ? sessionStorage.setItem('heretic.accessToken', v) : sessionStorage.removeItem('heretic.accessToken'); },
  get clientToken() {
    let t = localStorage.getItem('heretic.clientToken');
    if (!t) {
      // getRandomValues works on plain http too, unlike crypto.randomUUID().
      t = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, '0')).join('');
      localStorage.setItem('heretic.clientToken', t);
    }
    return t;
  },
};

// ---------- helpers

/** h('div', {class: 'x', onclick: fn}, child, 'text', ...) — never uses innerHTML. */
function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag);
  for (const [key, value] of Object.entries(attrs)) {
    if (value === undefined || value === null || value === false) continue;
    if (key.startsWith('on')) el.addEventListener(key.slice(2), value);
    else if (value === true) el.setAttribute(key, '');
    else el.setAttribute(key, value);
  }
  for (const child of children.flat()) {
    if (child === null || child === undefined || child === false) continue;
    el.append(child instanceof Node ? child : document.createTextNode(String(child)));
  }
  return el;
}

class ApiError extends Error {
  constructor(status, message) { super(message); this.status = status; }
}

async function api(method, path, { body, form, auth = true } = {}) {
  const headers = {};
  if (auth && store.token) headers.Authorization = `Bearer ${store.token}`;
  let payload;
  if (form) payload = form;
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }

  const res = await fetch(path, { method, headers, body: payload });
  const text = await res.text();
  let data = null;
  try { data = text ? JSON.parse(text) : null; } catch { /* non-JSON body */ }

  if (!res.ok) throw new ApiError(res.status, data?.errorMessage || `Request failed (${res.status}).`);
  return data;
}

/** Wraps a form submit: disables the button, shows success / error in the form's .msg. */
function onSubmit(handler) {
  return async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const button = form.querySelector('button[type="submit"]');
    const msg = form.querySelector('.msg');
    if (msg) { msg.textContent = ''; msg.className = 'msg'; }
    button && (button.disabled = true);
    try {
      const done = await handler(new FormData(form), form);
      if (msg && done) { msg.textContent = done; msg.className = 'msg ok'; }
    } catch (err) {
      if (err instanceof ApiError && err.status === 401) return logout();
      if (msg) { msg.textContent = err.message; msg.className = 'msg error'; }
    } finally {
      button && (button.disabled = false);
    }
  };
}

const field = (label, attrs) => h('label', {}, label, h('input', attrs));
const msgLine = () => h('p', { class: 'msg', role: 'status' });

// ---------- auth screens

function renderAuth(tab = 'login') {
  const tabs = [['login', 'Log in'], ['register', 'Create account'], ['forgot', 'Forgot password']];

  const forms = {
    login: () => h('form', {
      onsubmit: onSubmit(async (data) => {
        const res = await api('POST', '/authserver/authenticate', {
          auth: false,
          body: { username: data.get('username'), password: data.get('password'), clientToken: store.clientToken },
        });
        store.token = res.accessToken;
        await renderDashboard();
      }),
    },
    field('Email or player name', { name: 'username', type: 'text', required: true, autocomplete: 'username' }),
    field('Password', { name: 'password', type: 'password', required: true, autocomplete: 'current-password' }),
    h('button', { type: 'submit' }, 'Log in'),
    msgLine()),

    register: () => h('form', {
      onsubmit: onSubmit(async (data, form) => {
        await api('POST', '/api/account/register', {
          auth: false,
          body: { email: data.get('email'), password: data.get('password'), playerName: data.get('playerName') },
        });
        form.reset();
        return 'Account created. Check your inbox to verify your email, then log in.';
      }),
    },
    field('Email', { name: 'email', type: 'email', required: true, autocomplete: 'email' }),
    field('Player name', { name: 'playerName', type: 'text', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}' }),
    field('Password', { name: 'password', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
    h('button', { type: 'submit' }, 'Create account'),
    msgLine()),

    forgot: () => h('form', {
      onsubmit: onSubmit(async (data) => {
        await api('POST', '/api/account/password/forgot', { auth: false, body: { email: data.get('email') } });
        return 'If an account uses this address, a reset link has been sent.';
      }),
    },
    field('Email', { name: 'email', type: 'email', required: true, autocomplete: 'email' }),
    h('button', { type: 'submit' }, 'Send reset link'),
    msgLine()),
  };

  app.replaceChildren(h('section', { class: 'panel narrow' },
    h('h1', {}, serverName),
    h('div', { class: 'tabs', role: 'tablist' }, tabs.map(([id, label]) =>
      h('button', { type: 'button', role: 'tab', 'aria-selected': String(id === tab), onclick: () => renderAuth(id) }, label))),
    forms[tab]()));
}

async function logout() {
  const token = store.token;
  store.token = null;
  if (token) api('POST', '/authserver/invalidate', { auth: false, body: { accessToken: token } }).catch(() => {});
  renderAuth();
}

// ---------- dashboard

async function skinUrl(profileId) {
  try {
    const profile = await api('GET', `/sessionserver/session/minecraft/profile/${profileId}`, { auth: false });
    const textures = JSON.parse(atob(profile.properties[0].value)).textures;
    return { skin: textures.SKIN?.url ?? null, slim: textures.SKIN?.metadata?.model === 'slim', cape: textures.CAPE?.url ?? null };
  } catch {
    return { skin: null, slim: false, cape: null };
  }
}

function textureForm(profile, type, current) {
  const isSkin = type === 'skin';
  return h('form', {
    onsubmit: onSubmit(async (data) => {
      const form = new FormData();
      form.append('file', data.get('file'));
      if (isSkin) form.append('model', data.get('slim') ? 'slim' : '');
      await api('PUT', `/api/user/profile/${profile.id}/${type}`, { form });
      await renderDashboard();
    }),
  },
  h('div', { class: 'row' },
    h('input', { type: 'file', name: 'file', accept: 'image/png', required: true }),
    isSkin && h('label', { class: 'inline' }, h('input', { type: 'checkbox', name: 'slim', checked: current.slim }), 'Slim arms'),
    h('button', { type: 'submit' }, isSkin ? 'Upload skin' : 'Upload cape'),
    (isSkin ? current.skin : current.cape) && h('button', {
      type: 'button',
      class: 'secondary',
      onclick: async (event) => {
        const msg = event.currentTarget.closest('form').querySelector('.msg');
        try {
          await api('DELETE', `/api/user/profile/${profile.id}/${type}`);
          await renderDashboard();
        } catch (err) {
          if (err instanceof ApiError && err.status === 401) return logout();
          msg.textContent = err.message;
          msg.className = 'msg error';
        }
      },
    }, 'Remove')),
  msgLine());
}

async function profileCard(profile) {
  const textures = await skinUrl(profile.id);
  return h('article', { class: 'panel profile' },
    textures.skin
      ? h('img', { class: 'skin', src: textures.skin, alt: `Skin of ${profile.name}` })
      : h('div', { class: 'skin', role: 'img', 'aria-label': 'No skin' }),
    h('div', {},
      h('h2', {}, profile.name),
      h('div', { class: 'uuid' }, profile.id),
      h('form', {
        onsubmit: onSubmit(async (data) => {
          await api('PUT', `/api/account/profiles/${profile.id}/name`, { body: { name: data.get('name') } });
          await renderDashboard();
        }),
      },
      h('div', { class: 'row' },
        h('input', { type: 'text', name: 'name', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}', placeholder: 'New player name', 'aria-label': 'New player name' }),
        h('button', { type: 'submit', class: 'secondary' }, 'Rename')),
      msgLine()),
      textureForm(profile, 'skin', textures),
      textureForm(profile, 'cape', textures)));
}

async function renderDashboard() {
  let account;
  try {
    account = await api('GET', '/api/account');
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) return logout();
    throw err;
  }

  const cards = await Promise.all(account.profiles.map(profileCard));

  app.replaceChildren(
    h('header', {},
      h('h1', {}, serverName),
      h('button', { type: 'button', class: 'secondary', onclick: logout }, 'Log out')),

    h('section', { class: 'panel' },
      h('h2', {}, 'Account'),
      h('div', { class: 'row' },
        h('span', {}, account.email),
        account.emailVerified
          ? h('span', { class: 'badge ok' }, 'verified')
          : h('span', { class: 'badge warn' }, 'not verified')),
      !account.emailVerified && h('form', {
        onsubmit: onSubmit(async () => {
          await api('POST', '/api/account/email/resend');
          return 'Verification email sent.';
        }),
      }, h('p', { class: 'muted' }, 'Verify your address to be able to recover your account.'),
      h('button', { type: 'submit', class: 'secondary' }, 'Resend verification email'), msgLine())),

    h('h2', {}, 'Profiles'),
    // replaceChildren() doesn't flatten arrays (h() does): spread them.
    ...cards,
    h('section', { class: 'panel' },
      h('h2', {}, 'Add a profile'),
      h('form', {
        onsubmit: onSubmit(async (data) => {
          await api('POST', '/api/account/profiles', { body: { name: data.get('name') } });
          await renderDashboard();
        }),
      },
      h('div', { class: 'row' },
        h('input', { type: 'text', name: 'name', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}', placeholder: 'Player name', 'aria-label': 'Player name' }),
        h('button', { type: 'submit' }, 'Add')),
      msgLine())),

    h('section', { class: 'panel' },
      h('h2', {}, 'Change password'),
      h('form', {
        onsubmit: onSubmit(async (data, form) => {
          if (data.get('newPassword') !== data.get('confirm')) throw new Error('Passwords do not match.');
          await api('POST', '/api/account/password', {
            body: { currentPassword: data.get('currentPassword'), newPassword: data.get('newPassword') },
          });
          form.reset();
          // Every token was revoked: log in again with the new password.
          store.token = null;
          renderAuth();
        }),
      },
      field('Current password', { name: 'currentPassword', type: 'password', required: true, autocomplete: 'current-password' }),
      field('New password', { name: 'newPassword', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
      field('Confirm new password', { name: 'confirm', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
      h('button', { type: 'submit' }, 'Change password'),
      h('p', { class: 'muted' }, 'You will be logged out everywhere, including the launcher.'),
      msgLine())),
  );
}

// ---------- start

if (store.token) {
  renderDashboard().catch(() => logout());
} else {
  renderAuth();
}
