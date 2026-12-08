'use strict';

// Shared by the account pages (account.js) and the home page (home.js): the h() DOM helper and the 3D player
// model, built from a Minecraft skin with CSS 3D transforms. Loaded before them.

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

// ---------- 3D player model, built from the skin texture with CSS 3D transforms

const DEFAULT_SKIN = '/assets/default-skin.png';

/** A URL as a CSS url() value: quotes, backslashes and line breaks escaped. */
const cssUrl = (url) => `url("${url.replace(/["\\\n\r]/g, encodeURIComponent)}")`;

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
  figure.style.setProperty('--skin', cssUrl(skinUrl));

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

/** The face of a skin, hat included: 8×8 pixels, read straight from the texture. */
function face2d(skinUrl) {
  const el = h('span', { class: 'face2d', 'aria-hidden': 'true' }, h('span', { class: 'hat' }));
  el.style.setProperty('--skin', cssUrl(skinUrl));
  return el;
}
