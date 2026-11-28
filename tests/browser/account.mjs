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
  await page.getByRole('tab', { name: 'Log in' }).waitFor();
});

await step('register', async () => {
  await page.getByRole('tab', { name: 'Create account' }).click();
  await page.getByLabel('Email').fill(email);
  await page.getByLabel('Player name').fill('Browser');
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).last().click();
  await page.getByText('Account created').waitFor();
});

await step('log in', async () => {
  await page.getByRole('tab', { name: 'Log in' }).click();
  await page.getByLabel('Email or player name').fill(email);
  await page.getByLabel('Password').fill(password);
  await page.getByRole('button', { name: 'Log in' }).last().click();
  await page.getByRole('heading', { name: 'Profiles' }).waitFor();
  await page.getByRole('heading', { name: 'Browser', exact: true }).waitFor();
  await page.getByText('not verified').waitFor();
});

await step('upload a slim skin and display it', async () => {
  await page.locator('input[name="file"]').first().setInputFiles(skinPath);
  await page.getByLabel('Slim arms').check();
  await page.getByRole('button', { name: 'Upload skin' }).click();
  const img = page.locator('img.skin');
  await img.waitFor();
  await page.waitForFunction(() => document.querySelector('img.skin')?.naturalWidth === 64);
  if (!(await page.getByLabel('Slim arms').isChecked())) throw new Error('slim model not kept');
});

await step('rename the profile', async () => {
  await page.getByPlaceholder('New player name').fill('BrowserRenamed');
  await page.getByRole('button', { name: 'Rename' }).click();
  await page.getByRole('heading', { name: 'BrowserRenamed', exact: true }).waitFor();
});

await step('rename again is refused (cooldown) with a visible message', async () => {
  await page.getByPlaceholder('New player name').fill('BrowserOther');
  await page.getByRole('button', { name: 'Rename' }).click();
  await page.getByText('Name can be changed again after').waitFor();
});

await step('add a second profile', async () => {
  await page.getByPlaceholder('Player name', { exact: true }).fill('BrowserAlt');
  await page.getByRole('button', { name: 'Add', exact: true }).click();
  await page.getByRole('heading', { name: 'BrowserAlt', exact: true }).waitFor();
});

await step('session survives a reload', async () => {
  await page.reload();
  await page.getByRole('heading', { name: 'BrowserAlt', exact: true }).waitFor();
});

await step('log out', async () => {
  await page.getByRole('button', { name: 'Log out' }).click();
  await page.getByRole('tab', { name: 'Log in' }).waitFor();
});

await browser.close();

if (errors.length > 0) {
  console.log(`FAIL browser errors (CSP violations show up here):\n  ${errors.join('\n  ')}`);
  process.exit(1);
}
console.log('All browser checks passed');
