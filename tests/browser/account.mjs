// Drives /account in headless Chromium against a running server with an empty-ish database.
// Usage: node tests/browser/account.mjs http://127.0.0.1:8080   (needs `npm i playwright`)
import { chromium } from 'playwright';
import { deflateSync } from 'node:zlib';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const BASE = process.argv[2] ?? 'http://127.0.0.1:8080';
const TIMEOUT = 15_000;

// ---- a valid 64x64 RGBA PNG, without any image library
const crcTable = Array.from({ length: 256 }, (_, n) => {
  let c = n;
  for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
  return c >>> 0;
});
const crc32 = (buf) => {
  let c = 0xffffffff;
  for (const b of buf) c = crcTable[(c ^ b) & 0xff] ^ (c >>> 8);
  return (c ^ 0xffffffff) >>> 0;
};
const chunk = (type, data) => {
  const len = Buffer.alloc(4); len.writeUInt32BE(data.length);
  const body = Buffer.concat([Buffer.from(type), data]);
  const crc = Buffer.alloc(4); crc.writeUInt32BE(crc32(body));
  return Buffer.concat([len, body, crc]);
};
const ihdr = Buffer.alloc(13);
ihdr.writeUInt32BE(64, 0); ihdr.writeUInt32BE(64, 4); ihdr[8] = 8; ihdr[9] = 6;
const row = Buffer.concat([Buffer.from([0]), Buffer.alloc(64 * 4, 0x88)]);
const png = Buffer.concat([
  Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
  chunk('IHDR', ihdr),
  chunk('IDAT', deflateSync(Buffer.concat(Array(64).fill(row)))),
  chunk('IEND', Buffer.alloc(0)),
]);
const skinPath = join(mkdtempSync(join(tmpdir(), 'heretic-')), 'skin.png');
writeFileSync(skinPath, png);

// ---- test
const errors = [];
const browser = await chromium.launch();
const page = await browser.newPage();
page.setDefaultTimeout(TIMEOUT);
page.on('pageerror', (e) => errors.push(`pageerror: ${e.message}`));
page.on('console', (m) => {
  if (m.type() !== 'error') return;
  // Chrome logs every 4xx/5xx response. API errors are expected in some steps (and shown in the
  // UI); assets, images and CSP violations must stay clean.
  const path = new URL(m.location().url || BASE, BASE).pathname;
  const expectedApiError = m.text().startsWith('Failed to load resource')
    && /^\/(api|authserver|sessionserver|minecraftservices)\//.test(path);
  if (!expectedApiError) errors.push(`console: ${m.text()} (${path})`);
});

const step = async (label, fn) => {
  try {
    await fn();
    console.log(`ok   ${label}`);
  } catch (e) {
    console.log(`FAIL ${label}: ${e.message.split('\n')[0]}`);
    await page.screenshot({ path: 'browser-failure.png', fullPage: true }).catch(() => {});
    await browser.close();
    process.exit(1);
  }
};

const email = `browser-${Date.now()}@example.com`;
const password = 'browser-password';

await step('account page loads', async () => {
  await page.goto(`${BASE}/account`);
  await page.getByRole('heading', { name: 'Connexion' }).waitFor();
});

await step('forgot password link opens its own view and comes back', async () => {
  await page.getByRole('link', { name: 'Mot de passe oublié ?' }).click();
  await page.getByRole('heading', { name: 'Mot de passe oublié' }).waitFor();
  await page.getByRole('link', { name: 'Retour à la connexion' }).click();
  await page.getByRole('heading', { name: 'Connexion' }).waitFor();
});

await step('register', async () => {
  await page.getByRole('link', { name: 'Créer un compte' }).click();
  await page.getByLabel('Email', { exact: true }).fill(email);
  await page.getByLabel('Pseudo Minecraft').fill('Browser');
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await page.getByText('Compte créé').waitFor();
});

await step('log in', async () => {
  await page.getByRole('link', { name: 'Se connecter' }).click();
  await page.getByLabel('Email ou pseudo').fill(email);
  await page.getByLabel('Mot de passe').fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await page.getByRole('heading', { name: 'Mes profils' }).waitFor();
  await page.getByRole('heading', { name: 'Browser', exact: true }).waitFor();
  await page.getByText('non vérifiée').waitFor();
});

await step('upload a slim skin and display it', async () => {
  await page.locator('input[name="file"]').first().setInputFiles(skinPath);
  await page.getByLabel('Bras fins').check();
  await page.getByRole('button', { name: 'Envoyer le skin' }).click();
  // The 3D model of the profile loads the uploaded texture (the placeholder one uses the default skin).
  // A selector, not waitForFunction: the page's CSP forbids the eval it relies on.
  await page.waitForSelector('.profile .haloed:not(.placeholder) .figure[data-texture="64x64"]', { timeout: TIMEOUT });
  if (!(await page.getByLabel('Bras fins').isChecked())) throw new Error('slim model not kept');
});

await step('rename the profile', async () => {
  await page.getByPlaceholder('Nouveau pseudo').fill('BrowserRenamed');
  await page.getByRole('button', { name: 'Renommer' }).click();
  await page.getByRole('heading', { name: 'BrowserRenamed', exact: true }).waitFor();
});

await step('rename again is refused (cooldown) with a visible message', async () => {
  await page.getByPlaceholder('Nouveau pseudo').fill('BrowserOther');
  await page.getByRole('button', { name: 'Renommer' }).click();
  await page.getByText('Vous pourrez changer de pseudo à nouveau').waitFor();
});

await step('add a second profile', async () => {
  await page.getByPlaceholder('Pseudo', { exact: true }).fill('BrowserAlt');
  await page.getByRole('button', { name: 'Ajouter', exact: true }).click();
  await page.getByRole('heading', { name: 'BrowserAlt', exact: true }).waitFor();
});

await step('session survives a reload', async () => {
  await page.reload();
  await page.getByRole('heading', { name: 'BrowserAlt', exact: true }).waitFor();
});

await step('log out', async () => {
  await page.getByRole('button', { name: 'Se déconnecter' }).click();
  await page.getByRole('heading', { name: 'Connexion' }).waitFor();
});

await browser.close();

if (errors.length > 0) {
  console.log(`FAIL browser errors (CSP violations show up here):\n  ${errors.join('\n  ')}`);
  process.exit(1);
}
console.log('All browser checks passed');
