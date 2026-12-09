'use strict';

// Heretic home page (GET /): the 3D player in the halo, and the copy button of the server address.
// A player logged in on /account (same origin, same localStorage) sees their skin, and their
// face and pseudo at the top right, linked back to their account. Needs player.js.

const ACCESS_TOKEN_KEY = 'heretic.accessToken'; // Written by account.js.

async function getJson(path, token) {
  const res = await fetch(path, { headers: token ? { Authorization: `Bearer ${token}` } : {} });
  if (!res.ok) throw new Error(`${path}: ${res.status}`);
  return res.json();
}

/**
 * Null when logged out (or the session expired), else { player }: the first profile with a skin, else the
 * first one, or null for an account without any profile.
 */
async function currentAccount() {
  const token = localStorage.getItem(ACCESS_TOKEN_KEY);
  if (!token) return null;

  const account = await getJson('/api/account', token);
  let first = null;
  for (const profile of account.profiles) {
    const full = await getJson(`/sessionserver/session/minecraft/profile/${profile.id}`);
    const skin = JSON.parse(atob(full.properties[0].value)).textures.SKIN;
    const player = { name: profile.name, skin: skin?.url ?? null, slim: skin?.metadata?.model === 'slim' };
    if (player.skin) return { player };
    first ??= player;
  }
  return { player: first };
}

function show(account) {
  const player = account?.player ?? null;
  const skin = player?.skin ?? DEFAULT_SKIN;
  const stage = document.getElementById('player');
  stage.replaceWith(haloed(playerModel(skin, {
    slim: player?.slim ?? false,
    idle: true,
    label: player?.skin ? `Skin de ${player.name}, en 3D` : stage.dataset.label,
  })));

  // The site's name stays at the top left; the player (face and pseudo) takes the place of "Mon compte",
  // at the top right. An account without any profile keeps the plain "Mon compte" link.
  if (player) {
    document.querySelector('[data-member]')?.replaceWith(
      h('a', { class: 'player', href: '/account', title: 'Mon compte' }, face2d(skin), h('span', { class: 'name' }, player.name)));
  }
  // Logged in: "Mon compte" instead of "Connexion" and "Créer un compte".
  if (account) {
    for (const el of document.querySelectorAll('[data-guest]')) el.remove();
    for (const el of document.querySelectorAll('[data-member]')) el.hidden = false;
  }
}

// Logged out, expired session or any error: the page as a visitor sees it.
currentAccount().then(show, () => show(null));

// ---------- Discord: the server's public widget data, drawn in the page's style

const STATUS = { online: 'En ligne', idle: 'Absent', dnd: 'Ne pas déranger' };
const MAX_MEMBERS = 12;
const httpsFrom = (url, prefixes) => typeof url === 'string' && prefixes.some((p) => url.startsWith(p)) ? url : null;
const plural = (n, one, many) => `${n.toLocaleString('fr-FR')} ${n > 1 ? many : one}`;

function discordCard(data) {
  const invite = httpsFrom(data.instant_invite, ['https://discord.com/invite/', 'https://discord.gg/']);
  const members = Array.isArray(data.members) ? data.members : [];
  const online = Number.isInteger(data.presence_count) ? data.presence_count : members.length;

  const member = (m) => {
    const avatar = httpsFrom(m.avatar_url, ['https://cdn.discordapp.com/']);
    const status = STATUS[m.status] ? m.status : 'online';
    return h('li', { class: 'member' },
      h('span', { class: 'avatar' },
        avatar ? h('img', { src: avatar, alt: '', width: 32, height: 32, loading: 'lazy', referrerpolicy: 'no-referrer' }) : null,
        h('span', { class: `status ${status}`, title: STATUS[status] })),
      h('span', { class: 'member-name' }, String(m.username ?? '')),
      h('span', { class: 'visually-hidden' }, ` (${STATUS[status]})`));
  };

  return [
    h('div', { class: 'discord-summary' },
      h('p', { class: 'small-caps' }, 'Discord · ', String(data.name ?? '')),
      h('p', { class: 'online' }, h('span', { class: 'count' }, online.toLocaleString('fr-FR')), online > 1 ? 'membres en ligne' : 'membre en ligne'),
      invite ? h('a', { class: 'button', href: invite, rel: 'noopener' }, 'Rejoindre le Discord') : null),
    h('div', { class: 'discord-members' },
      h('p', { class: 'small-caps' }, 'Membres en ligne'),
      members.length === 0
        ? h('p', { class: 'muted' }, 'Personne pour le moment.')
        : h('ul', {}, members.slice(0, MAX_MEMBERS).map(member)),
      members.length > MAX_MEMBERS && h('p', { class: 'muted more' }, `et ${plural(members.length - MAX_MEMBERS, 'autre', 'autres')}`)),
  ];
}

const discordSection = document.querySelector('[data-discord]');
if (discordSection) {
  const box = discordSection.querySelector('.discord');
  fetch(`https://discord.com/api/guilds/${encodeURIComponent(discordSection.dataset.discord)}/widget.json`, { credentials: 'omit', referrerPolicy: 'no-referrer' })
    .then((res) => { if (!res.ok) throw new Error(`Discord: ${res.status}`); return res.json(); })
    .then((data) => box.replaceChildren(...discordCard(data)))
    .catch(() => box.replaceChildren(h('p', { class: 'muted' }, 'Le Discord est indisponible pour le moment.')));
}

for (const button of document.querySelectorAll('[data-copy]')) {
  const target = document.getElementById(button.dataset.copy);
  const label = button.textContent;
  button.addEventListener('click', async () => {
    try {
      await navigator.clipboard.writeText(target.textContent.trim());
      button.textContent = 'Adresse copiée';
    } catch {
      // No clipboard (plain http, old browser): select the text so it can be copied by hand.
      getSelection().selectAllChildren(target);
      button.textContent = 'Copiez avec Ctrl+C';
    }
    setTimeout(() => { button.textContent = label; }, 2500);
  });
}
