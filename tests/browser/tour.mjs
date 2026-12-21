import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const [base, email, password, out] = process.argv.slice(2);

const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const problems = [];
for (const [label, viewport] of [['hp', { width: 390, height: 844 }], ['pc', { width: 1280, height: 860 }]]) {
  const ctx = await browser.newContext({ viewport, locale: 'id-ID' });
  const page = await ctx.newPage();
  page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) problems.push(`[${label}] console ${m.type()}: ${m.text()}`); });
  page.on('pageerror', (e) => problems.push(`[${label}] pageerror: ${e.message}`));
  page.on('requestfailed', (r) => problems.push(`[${label}] requestfailed: ${r.url()}`));
  page.on('response', (r) => { if (r.status() >= 400 && !r.url().endsWith('.pdf')) problems.push(`[${label}] HTTP ${r.status()} ${r.url()}`); });

  await page.goto(base + '/masuk');
  await page.screenshot({ path: `${out}/${label}-01-masuk.png` });
  await page.fill('#email', email);
  await page.fill('#password', password);
  await Promise.all([page.waitForURL('**/pemantauan'), page.click('button.btn-primary')]);
  const pages = [
    ['02-pemantauan', '/pemantauan'], ['03-peminjaman', '/peminjaman'], ['04-terlambat', '/peminjaman?tab=terlambat'], ['05-pesanan', '/peminjaman?tab=pesanan'],
    ['07-riwayat', '/peminjaman?tab=riwayat'], ['08-buku', '/pengecekan'], ['09-anggota', '/pengecekan?tab=anggota'],
    ['10-buku-baru', '/buku/baru'], ['11-anggota-baru', '/anggota/baru'], ['12-pengguna', '/pengguna'], ['12b-buku-rinci', '/buku/BK-0001'], ['12c-anggota-rinci', '/anggota/AGT-0001'], ['12d-buku-ubah', '/buku/BK-0001/ubah'], ['12e-anggota-ubah', '/anggota/AGT-0001/ubah'], ['12f-pengguna-baru', '/pengguna/baru'], ['13-pengaturan', '/pengaturan'], ['15-akun', '/akun'], ['16-pinjam-terisi', '/peminjaman?anggota=AGT-0002&buku=BK-0003'],
  ];
  for (const [name, path] of pages) {
    await page.goto(base + path);
    await page.screenshot({ path: `${out}/${label}-${name}.png`, fullPage: true });
  }
  await ctx.close();
}
await browser.close();
console.log(problems.length ? problems.join('\n') : 'tidak ada galat konsol/HTTP');
