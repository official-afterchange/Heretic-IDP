'use strict';

// Heretic IDP account manager. Talks only to this server's JSON APIs.
// The access token lives in sessionStorage (closed tab = logged out); the client token in localStorage.

const app = document.getElementById('app');
const siteName = document.body.dataset.siteName || 'Heretic';
const websiteUrl = document.body.dataset.websiteUrl || '';
// Added to the home page link: tells the website who is playing (#jeton=<JWT signed by this server, with
// the pseudo and the skin URL>) or that they left (#deconnexion). The JWT is public data only, not a session,
// and the fragment is never sent to a server.
let homeHash = '';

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

// The server answers in English (the launcher relies on the Yggdrasil wording): translate for the page.
const ERRORS = {
  'Invalid credentials. Invalid username or password.': 'Identifiant ou mot de passe incorrect.',
  'Invalid credentials.': 'Connexion refusée. Après plusieurs essais ratés, attendez quelques minutes avant de réessayer.',
  'Too many requests, try again later.': 'Trop de demandes. Réessayez plus tard.',
  'Registration is disabled.': 'Les inscriptions sont fermées pour le moment.',
  'Email address not verified. Check your inbox.': 'Votre adresse email n’est pas encore vérifiée. Ouvrez le lien reçu par email.',
  'Email address already verified.': 'Votre adresse email est déjà vérifiée.',
  'Invalid email address.': 'Adresse email invalide.',
  'Email already registered.': 'Un compte existe déjà avec cette adresse email.',
  'Email or player name already taken.': 'Cette adresse email ou ce pseudo est déjà pris.',
  'Player name must be 3-16 characters: letters, digits, underscore.': 'Le pseudo doit faire de 3 à 16 caractères : lettres, chiffres et _ uniquement.',
  'Player name already taken.': 'Ce pseudo est déjà pris.',
  'Player name was recently used by another player.': 'Ce pseudo a été utilisé récemment par un autre joueur. Choisissez-en un autre.',
  'You do not own this profile.': 'Ce profil ne vous appartient pas.',
  'Texture file is too large.': 'Ce fichier est trop lourd.',
  'Texture must be a PNG image.': 'Le fichier doit être une image PNG.',
  'Missing or invalid "file" field.': 'Choisissez un fichier PNG.',
  'Missing or invalid access token.': 'Votre session a expiré. Reconnectez-vous.',
  'An internal error occurred.': 'Erreur du serveur. Réessayez dans un instant.',
};
const ERROR_PATTERNS = [
  [/^Password must be at least (\d+) characters\.$/, (n) => `Le mot de passe doit faire au moins ${n} caractères.`],
  [/^Password must be at most (\d+) bytes\.$/, () => 'Ce mot de passe est trop long.'],
  [/^An account can have at most (\d+) profile\(s\)\.$/, (n) => `Un compte peut avoir ${n} profil${n > 1 ? 's' : ''} au maximum.`],
  [/^Invalid (skin|cape) dimensions (\d+)x(\d+)\.$/, (type, w, hh) => `Dimensions refusées pour ${type === 'skin' ? 'un skin' : 'une cape'} : ${w}×${hh} pixels.`],
  [/^Name can be changed again after (.+)\.$/, (when) => `Vous pourrez changer de pseudo à nouveau le ${new Date(when).toLocaleString('fr-FR', { dateStyle: 'long', timeStyle: 'short' })}.`],
];
function translateError(message, status) {
  if (!message) return `La requête a échoué (erreur ${status}).`;
  if (ERRORS[message]) return ERRORS[message];
  for (const [pattern, text] of ERROR_PATTERNS) {
    const match = message.match(pattern);
    if (match) return text(...match.slice(1));
  }
  return message;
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

  if (!res.ok) throw new ApiError(res.status, translateError(data?.errorMessage, res.status));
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

// ---------- 3D player model, built from the skin texture with CSS 3D transforms

const DEFAULT_SKIN = '/assets/default-skin.png';

/** Where each face of a w×h×d box sits in a Minecraft skin, from the box's corner (u, v). */
function boxUv(u, v, w, h, d) {
  return {
    front: [u + d, v + d, w, h], back: [u + 2 * d + w, v + d, w, h],
    right: [u, v + d, d, h], left: [u + d + w, v + d, d, h],
    top: [u + d, v, w, d], bottom: [u + d + w, v, w, d],
  };
}

const u = (n) => `calc(var(--u) * ${n})`;

/** One textured box, centered on (x, y, z), in skin pixels. inflate > 0 makes an outer layer. */
function box([w, ht, d], [tu, tv], [x, y, z], inflate = 0) {
  const uv = boxUv(tu, tv, w, ht, d);
  // The player's right side faces the viewer's left.
  const faces = {
    front: ['', d / 2, w, ht], back: ['rotateY(180deg)', d / 2, w, ht],
    right: ['rotateY(-90deg)', w / 2, d, ht], left: ['rotateY(90deg)', w / 2, d, ht],
    top: ['rotateX(90deg)', ht / 2, w, d], bottom: ['rotateX(-90deg)', ht / 2, w, d],
  };
  const part = h('div', { class: inflate ? 'part layer' : 'part' });
  const scale = inflate ? ` scale3d(${(w + 2 * inflate) / w}, ${(ht + 2 * inflate) / ht}, ${(d + 2 * inflate) / d})` : '';
  // Set through the CSSOM: the CSP forbids inline style attributes, not this.
  part.style.transform = `translate3d(${u(x)}, ${u(y)}, ${u(z)})${scale}`;
  for (const [name, [rotate, dist, fw, fh]] of Object.entries(faces)) {
    const [fx, fy] = uv[name];
    const face = h('div', { class: `face ${name}` });
    Object.assign(face.style, {
      width: u(fw), height: u(fh), left: u(-fw / 2), top: u(-fh / 2),
      backgroundPosition: `${u(-fx)} ${u(-fy)}`,
      transform: `${rotate} translateZ(${u(dist)})`,
    });
    part.append(face);
  }
  return part;
}

/**
 * A player bust (head, hat, torso, arms) from a skin URL. Legacy 64×32 skins have no left-arm texture
 * and no outer layers but the hat: they reuse the right arm, like the game.
 */
function playerModel(skinUrl, { slim = false, label = 'Modèle 3D du skin', idle = false } = {}) {
  const model = h('div', { class: idle ? 'model idle' : 'model' });
  const figure = h('div', { class: 'figure', role: 'img', 'aria-label': label }, model);
  figure.style.setProperty('--skin', `url("${skinUrl.replace(/["\\n]/g, encodeURIComponent)}")`);

  const build = (legacy) => {
    const arm = slim ? 3 : 4;
    const armX = 4 + arm / 2;
    model.replaceChildren(
      box([8, 8, 8], [0, 0], [0, -10, 0]),
      box([8, 8, 8], [32, 0], [0, -10, 0], 0.5),
      box([8, 12, 4], [16, 16], [0, 0, 0]),
      box([arm, 12, 4], [40, 16], [-armX, 0, 0]),
      box([arm, 12, 4], legacy ? [40, 16] : [32, 48], [armX, 0, 0]),
      !legacy && box([8, 12, 4], [16, 32], [0, 0, 0], 0.25),
      !legacy && box([arm, 12, 4], [40, 32], [-armX, 0, 0], 0.25),
      !legacy && box([arm, 12, 4], [48, 48], [armX, 0, 0], 0.25),
    );
  };

  const probe = new Image();
  probe.onload = () => {
    build(probe.naturalHeight === 32);
    figure.dataset.texture = `${probe.naturalWidth}x${probe.naturalHeight}`;
    figure.classList.toggle('legacy', probe.naturalHeight === 32);
  };
  probe.onerror = () => { figure.dataset.texture = 'error'; };
  probe.src = skinUrl;
  build(false);
  return figure;
}

/** The halo of light behind a model. */
const haloed = (figure, cls = '') => h('div', { class: `haloed ${cls}`.trim() }, h('div', { class: 'halo', 'aria-hidden': 'true' }), figure);

/** Top navigation on the four columns: the site, its home page, then the page's own links. */
function topnav(label, ...groups) {
  return h('nav', { class: 'topnav', 'aria-label': label },
    h('div', { class: 'navcol' }, h('span', { class: 'mark' }, siteName)),
    h('div', { class: 'navcol' }, websiteUrl ? h('a', { href: websiteUrl + homeHash }, 'Accueil') : null),
    ...groups.map((links) => h('div', { class: 'navcol' }, links)));
}

const field = (label, attrs) => h('label', {}, label, h('input', attrs));
const msgLine = () => h('p', { class: 'msg', role: 'status' });

// ---------- auth screens

const AUTH_VIEWS = ['login', 'register', 'forgot'];
const authView = () => {
  const view = location.hash.replace(/^#\/?/, '');
  return AUTH_VIEWS.includes(view) ? view : 'login';
};

/** Login, register and forgot password are separate views, linked through the URL hash (#/register...). */
function renderAuth(view = authView()) {
  const link = (to, label) => h('a', { href: `#/${to}` }, label);

  const views = {
    login: () => [
      'Connexion',
      h('form', {
        onsubmit: onSubmit(async (data) => {
          const res = await api('POST', '/authserver/authenticate', {
            auth: false,
            body: { username: data.get('username'), password: data.get('password'), clientToken: store.clientToken },
          });
          store.token = res.accessToken;
          history.replaceState(null, '', location.pathname);
          await renderDashboard();
        }),
      },
      field('Email ou pseudo', { name: 'username', type: 'text', required: true, autocomplete: 'username' }),
      field('Mot de passe', { name: 'password', type: 'password', required: true, autocomplete: 'current-password' }),
      h('p', { class: 'forgot' }, link('forgot', 'Mot de passe oublié ?')),
      h('button', { type: 'submit' }, 'Se connecter'),
      msgLine()),
      h('p', { class: 'switch' }, 'Pas encore de compte ? ', link('register', 'Créer un compte')),
    ],

    register: () => [
      'Créer un compte',
      h('form', {
        onsubmit: onSubmit(async (data, form) => {
          await api('POST', '/api/account/register', {
            auth: false,
            body: { email: data.get('email'), password: data.get('password'), playerName: data.get('playerName') },
          });
          form.reset();
          return 'Compte créé. Ouvrez le lien reçu par email pour vérifier votre adresse, puis connectez-vous.';
        }),
      },
      field('Email', { name: 'email', type: 'email', required: true, autocomplete: 'email' }),
      field('Pseudo Minecraft', { name: 'playerName', type: 'text', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}', autocomplete: 'nickname' }),
      field('Mot de passe', { name: 'password', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
      h('button', { type: 'submit' }, 'Créer mon compte'),
      msgLine()),
      h('p', { class: 'switch' }, 'Vous avez déjà un compte ? ', link('login', 'Se connecter')),
    ],

    forgot: () => [
      'Mot de passe oublié',
      h('form', {
        onsubmit: onSubmit(async (data) => {
          await api('POST', '/api/account/password/forgot', { auth: false, body: { email: data.get('email') } });
          return 'Si un compte utilise cette adresse, un lien de réinitialisation vient d’être envoyé.';
        }),
      },
      h('p', { class: 'hint' }, 'Entrez l’adresse email de votre compte. Vous recevrez un lien pour choisir un nouveau mot de passe.'),
      field('Email', { name: 'email', type: 'email', required: true, autocomplete: 'email' }),
      h('button', { type: 'submit' }, 'Envoyer le lien'),
      msgLine()),
      h('p', { class: 'switch' }, 'Vous l’avez retrouvé ? ', link('login', 'Retour à la connexion')),
    ],
  };

  const [title, form, footer] = views[view]();
  const nav = [['login', 'Connexion'], ['register', 'Inscription'], ['forgot', 'Mot de passe oublié']];
  const navLink = ([id, label]) => h('a', { href: `#/${id}`, 'aria-current': id === view ? 'page' : null }, label);
  app.replaceChildren(h('div', { class: 'stage' },
    topnav('Site',
      nav.slice(0, 2).map(navLink),
      nav.slice(2).map(navLink)),
    h('div', { class: 'hero' },
      haloed(playerModel(DEFAULT_SKIN, { idle: true, label: 'Un joueur encapuchonné, en 3D' })),
      h('p', { class: 'title' }, siteName)),
    h('section', { class: 'panel' }, h('h1', {}, title), form, footer)));
  app.querySelector('input')?.focus();
}

window.addEventListener('hashchange', () => {
  if (!store.token) renderAuth();
});

async function logout() {
  const token = store.token;
  store.token = null;
  homeHash = '#deconnexion';
  if (token) api('POST', '/authserver/invalidate', { auth: false, body: { accessToken: token } }).catch(() => {});
  history.replaceState(null, '', location.pathname);
  renderAuth('login');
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
    'aria-label': isSkin ? 'Skin' : 'Cape',
    onsubmit: onSubmit(async (data) => {
      const form = new FormData();
      form.append('file', data.get('file'));
      if (isSkin) form.append('model', data.get('slim') ? 'slim' : '');
      await api('PUT', `/api/user/profile/${profile.id}/${type}`, { form });
      await renderDashboard();
    }),
  },
  h('h3', {}, isSkin ? 'Skin' : 'Cape'),
  h('div', { class: 'row' },
    h('input', { type: 'file', name: 'file', accept: 'image/png', required: true }),
    isSkin && h('label', { class: 'inline' }, h('input', { type: 'checkbox', name: 'slim', checked: current.slim }), 'Bras fins'),
    h('button', { type: 'submit' }, isSkin ? 'Envoyer le skin' : 'Envoyer la cape'),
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
    }, 'Retirer')),
  msgLine());
}

/** The player card for the website link; the server picks the profile (first one with a skin). */
async function websiteHash() {
  if (!websiteUrl) return '';
  try {
    const res = await api('POST', '/api/account/website-token');
    return res?.token ? `#jeton=${res.token}` : '#deconnexion';
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) throw err;
    return ''; // The website keeps what it knew.
  }
}

function profileCard(profile, textures) {
  const figure = textures.skin
    ? playerModel(textures.skin, { slim: textures.slim, label: `Skin de ${profile.name}, en 3D` })
    : playerModel(DEFAULT_SKIN, { label: `${profile.name} n’a pas encore de skin` });
  return h('article', { class: 'profile' },
    h('div', { class: 'profile-figure' },
      haloed(figure, textures.skin ? '' : 'placeholder'),
      !textures.skin && h('p', { class: 'caption' }, 'Aucun skin envoyé')),
    h('div', { class: 'profile-body' },
      h('h2', {}, profile.name),
      h('div', { class: 'uuid' }, profile.id),
      h('form', {
        onsubmit: onSubmit(async (data) => {
          await api('PUT', `/api/account/profiles/${profile.id}/name`, { body: { name: data.get('name') } });
          await renderDashboard();
        }),
      },
      h('div', { class: 'row' },
        h('input', { type: 'text', name: 'name', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}', placeholder: 'Nouveau pseudo', 'aria-label': 'Nouveau pseudo' }),
        h('button', { type: 'submit', class: 'secondary' }, 'Renommer')),
      msgLine()),
      h('div', { class: 'wardrobe' },
        textureForm(profile, 'skin', textures),
        textureForm(profile, 'cape', textures))));
}

async function renderDashboard() {
  let account;
  try {
    account = await api('GET', '/api/account');
  } catch (err) {
    if (err instanceof ApiError && err.status === 401) return logout();
    throw err;
  }

  const [textures, hash] = await Promise.all([
    Promise.all(account.profiles.map((profile) => skinUrl(profile.id))),
    websiteHash(),
  ]);
  homeHash = hash;
  const cards = account.profiles.map((profile, i) => profileCard(profile, textures[i]));

  app.replaceChildren(
    topnav('Site',
      [h('a', { href: '#profils' }, 'Profils'), h('a', { href: '#ajouter' }, 'Ajouter un profil'), h('a', { href: '#mot-de-passe' }, 'Mot de passe')],
      [h('button', { type: 'button', class: 'link', onclick: logout }, 'Se déconnecter')]),

    h('header', { class: 'masthead' },
      h('p', { class: 'title' }, siteName),
      h('div', { class: 'masthead-side' },
        h('h1', {}, 'Mon compte'),
        h('div', { class: 'who' },
          h('span', {}, account.email),
          account.emailVerified
            ? h('span', { class: 'badge ok' }, 'vérifiée')
            : h('span', { class: 'badge warn' }, 'non vérifiée')))),

    // replaceChildren() doesn't flatten arrays or skip false (h() does): spread them.
    ...(account.emailVerified ? [] : [h('form', {
      class: 'notice',
      onsubmit: onSubmit(async () => {
        await api('POST', '/api/account/email/resend');
        return 'Email de vérification envoyé.';
      }),
    },
    h('p', {}, 'Vérifiez votre adresse email pour pouvoir récupérer votre compte si vous perdez votre mot de passe.'),
    h('button', { type: 'submit', class: 'secondary' }, 'Renvoyer l’email de vérification'),
    msgLine())]),

    h('div', { class: 'section-head', id: 'profils' },
      h('h2', {}, 'Mes profils'),
      h('span', { class: 'muted' }, account.profiles.length > 1 ? `${account.profiles.length} profils` : `${account.profiles.length} profil`)),
    ...(cards.length > 0 ? cards : [h('p', { class: 'empty' }, 'Aucun profil pour l’instant. Ajoutez-en un ci-dessous pour jouer.')]),

    h('div', { class: 'settings' },
      h('section', { id: 'ajouter' },
        h('h2', {}, 'Ajouter un profil'),
        h('form', {
          onsubmit: onSubmit(async (data) => {
            await api('POST', '/api/account/profiles', { body: { name: data.get('name') } });
            await renderDashboard();
          }),
        },
        h('div', { class: 'row' },
          h('input', { type: 'text', name: 'name', required: true, minlength: 3, maxlength: 16, pattern: '[A-Za-z0-9_]{3,16}', placeholder: 'Pseudo', 'aria-label': 'Pseudo' }),
          h('button', { type: 'submit' }, 'Ajouter')),
        msgLine())),

      h('section', { id: 'mot-de-passe' },
        h('h2', {}, 'Changer de mot de passe'),
        h('form', {
          onsubmit: onSubmit(async (data, form) => {
            if (data.get('newPassword') !== data.get('confirm')) throw new Error('Les deux mots de passe ne correspondent pas.');
            await api('POST', '/api/account/password', {
              body: { currentPassword: data.get('currentPassword'), newPassword: data.get('newPassword') },
            });
            form.reset();
            // Every token was revoked: log in again with the new password.
            store.token = null;
            history.replaceState(null, '', location.pathname);
            renderAuth('login');
          }),
        },
        field('Mot de passe actuel', { name: 'currentPassword', type: 'password', required: true, autocomplete: 'current-password' }),
        field('Nouveau mot de passe', { name: 'newPassword', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
        field('Confirmer le nouveau mot de passe', { name: 'confirm', type: 'password', required: true, minlength: 8, autocomplete: 'new-password' }),
        h('button', { type: 'submit' }, 'Changer le mot de passe'),
        h('p', { class: 'muted' }, 'Vous serez déconnecté partout, y compris dans le launcher.'),
        msgLine()))),
  );
}

// ---------- start

if (store.token) {
  renderDashboard().catch(() => logout());
} else {
  renderAuth();
}
