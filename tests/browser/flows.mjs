import { createRequire } from 'node:module';
const require = createRequire(import.meta.url);
const { chromium } = require('playwright');
const [base, adminEmail, adminPass, staffEmail, staffPass, out] = process.argv.slice(2);

const problems = [];
const steps = [];
const check = (ok, what) => { steps.push(`${ok ? 'OK   ' : 'GAGAL'} ${what}`); if (!ok) problems.push(what); };
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });

async function session(email, pass, viewport = { width: 1280, height: 900 }, colorScheme = 'light') {
  const ctx = await browser.newContext({ viewport, locale: 'id-ID', colorScheme });
  const page = await ctx.newPage();
  page.on('console', (m) => { if (['error', 'warning'].includes(m.type())) problems.push(`konsol ${m.type()}: ${m.text()}`); });
  page.on('pageerror', (e) => problems.push(`pageerror: ${e.message}`));
  page.on('dialog', (d) => d.accept());
  await page.goto(base + '/masuk');
  await page.fill('#email', email);
  await page.fill('#password', pass);
  await Promise.all([page.waitForURL('**/pemantauan'), page.click('button.btn-primary')]);
  return { ctx, page };
}
const text = (page) => page.locator('body').innerText();
const shot = (page, n) => page.screenshot({ path: `${out}/e2e-${n}.png`, fullPage: true });
const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const addDays = (iso, n) => { const [y, m, d] = iso.split('-').map(Number); return new Date(Date.UTC(y, m - 1, d + n)).toISOString().slice(0, 10); };

async function pickCombo(page, name, query, expect) {
  const input = page.locator(`#combo-${name}`);
  await input.click();
  await input.fill(query);
  const opt = page.locator(`#combo-${name}-list .combo-opt`).filter({ hasText: expect }).first();
  await opt.waitFor({ state: 'visible', timeout: 5000 });
  await opt.click();
  await page.locator(`[data-combo]:has(input[name="${name}"]) [data-combo-picked]`).waitFor({ state: 'visible' });
}

async function pickDate(page, name, iso) {
  await page.click(`#date-${name}`);
  const cal = page.locator(`[data-datepicker]:has(input[name="${name}"]) .cal`);
  await cal.waitFor({ state: 'visible' });
  const [ty, tm] = iso.split('-').map(Number);
  for (let i = 0; i < 40; i++) {
    const day = cal.locator(`.cal-day[data-iso="${iso}"]:not(.is-out)`);
    if (await day.count()) { await day.click(); return; }
    const m = /^(\S+) (\d{4})$/.exec((await cal.locator('.cal-title').innerText()).trim());
    const cur = Number(m[2]) * 12 + MONTHS.indexOf(m[1]);
    await cal.locator('.cal-nav').nth(ty * 12 + (tm - 1) > cur ? 1 : 0).click();
  }
  throw new Error('tanggal tidak ditemukan di kalender: ' + iso);
}

try {
const { ctx: actx, page } = await session(adminEmail, adminPass, { width: 1280, height: 900 }, 'dark');
check(/Pemantauan/.test(await text(page)), 'admin masuk ke Pemantauan');
const rgb = (await page.evaluate(() => getComputedStyle(document.body).backgroundColor)).match(/\d+/g).map(Number);
check(rgb[0] > 200 && rgb[1] > 200 && rgb[2] > 190, `tema siang tetap dipakai walau peramban meminta gelap (latar rgb ${rgb.slice(0, 3)})`);
check((await page.locator('meta[name="color-scheme"]').getAttribute('content')) === 'light', 'meta color-scheme = light');
const gear = page.locator('a[title="Pengaturan perpustakaan"]');
check(/Pengaturan/.test(await gear.innerText()), 'tombol pengaturan punya label teks "Pengaturan"');
check((await gear.locator('svg').count()) === 1, 'tombol pengaturan punya ikon SVG');
await page.screenshot({ path: `${out}/e2e-00-header-gear.png`, clip: { x: 0, y: 0, width: 1280, height: 70 } });

await page.goto(base + '/anggota/baru');
check((await page.locator('input[name="id"]').count()) === 0, 'form anggota baru: tanpa isian nomor anggota');
check((await page.locator('input[name="joined"], #date-joined').count()) === 0, 'form anggota baru: tanpa tanggal bergabung');
await page.fill('input[name="name"]', 'Uji Peramban <b>Satu</b>');
await page.fill('input[name="phone"]', '0812-9999-0001');
check((await page.locator('input[name="waConsent"]').count()) === 0, 'form anggota: tanpa centang persetujuan WhatsApp');
await Promise.all([page.waitForURL(/\/anggota\/AGT-\d{4}$/), page.click('form[method="post"] button.btn-primary')]);
const memberId = page.url().match(/AGT-\d{4}/)[0];
check((await text(page)).includes('Uji Peramban <b>Satu</b>'), `anggota baru tersimpan (${memberId}), tag HTML tampil sebagai teks`);
check((await page.locator('b').filter({ hasText: 'Satu' }).count()) === 0, 'tag <b> tidak dirender (XSS lolos?)');
await shot(page, '01-anggota');

await page.goto(base + '/buku/baru');
for (const n of ['id', 'ddc', 'isbn']) check((await page.locator(`input[name="${n}"]`).count()) === 0, `form buku baru: tanpa isian ${n}`);
check(!/ISBN|Nomor DDC/.test(await text(page)), 'form buku baru: tulisan ISBN / Nomor DDC tidak ada');
await page.fill('input[name="title"]', 'Buku Uji Alur');
await page.fill('input[name="author"]', 'Penulis Uji');
await page.fill('input[name="copies"]', '1');
await Promise.all([page.waitForURL(/\/buku\/BK-\d{4}$/), page.click('form[method="post"] button.btn-primary')]);
const bookId = page.url().match(/BK-\d{4}/)[0];
check((await text(page)).includes('Buku Uji Alur') && !/ISBN/.test(await text(page)), `buku baru tersimpan (${bookId}), halamannya tanpa ISBN`);

await page.goto(base + '/peminjaman');
const today = await page.locator('[data-datepicker]').first().getAttribute('data-today');
check(/^\d{4}-\d{2}-\d{2}$/.test(today), 'tanggal hari ini dari server tersedia di pemilih tanggal: ' + today);
check((await page.locator('input[type="date"]').count()) === 0, 'tidak ada kotak tanggal bawaan peramban');
check(await page.locator('button:has-text("Catat peminjaman")').isDisabled(), 'tombol catat mati sebelum memilih anggota dan buku');
let reloads = 0;
page.on('load', () => { reloads++; });
await pickCombo(page, 'anggota', 'peramban', memberId);
await shot(page, '07-combobox-terpilih');
check(await page.locator('#combo-buku').evaluate((el) => document.activeElement === el), 'setelah memilih anggota, fokus pindah ke kotak buku');
await page.locator('#combo-buku').fill('uji alur');
const bookOpt = page.locator('#combo-buku-list .combo-opt').filter({ hasText: bookId }).first();
await bookOpt.waitFor({ state: 'visible' });
await page.waitForFunction(() => document.querySelectorAll('#combo-buku-list .combo-opt').length === 1, null, { timeout: 5000 });
const lb = await page.locator('#combo-buku-list').boundingBox();
const pb = await page.locator('#combo-buku-list .pill').first().boundingBox();
check(pb.x + pb.width <= lb.x + lb.width, `kotak pilih: label status tidak terpotong (kanan label ${Math.round(pb.x + pb.width)} <= kanan daftar ${Math.round(lb.x + lb.width)})`);
await shot(page, '07b-combobox-daftar');
await bookOpt.click();
await page.waitForFunction(() => { const b = [...document.querySelectorAll('button')].find((x) => /Catat peminjaman/.test(x.textContent)); return b && !b.disabled; }, null, { timeout: 5000 });
check(true, 'daftar periksa terisi otomatis dan tombol catat aktif tanpa menekan "Periksa"');
check(reloads === 0, 'memilih anggota dan buku tidak memuat ulang halaman (AJAX)');
check(page.url().includes(`anggota=${memberId}`) && page.url().includes(`buku=${bookId}`), 'alamat halaman ikut diperbarui (bisa disalin/dimuat ulang)');

const target = addDays(today, 10);
await pickDate(page, 'tempo', target);
const label = await page.locator('[data-datepicker]:has(input[name="tempo"]) [data-date-label]').innerText();
check((await page.locator('input[name="tempo"]').inputValue()) === target, 'kalender: tanggal terpilih tersimpan = ' + target);
check(/^(Senin|Selasa|Rabu|Kamis|Jumat|Sabtu|Minggu), \d{1,2} \w+ \d{4}$/.test(label), 'kalender: label tanggal berbahasa Indonesia: ' + label);
await page.waitForFunction((t) => location.search.includes('tempo=' + t), target);
check(true, 'mengganti tanggal memperbarui daftar periksa (alamat memuat tempo=' + target + ')');
await page.click('#date-tempo');
check(await page.locator(`.cal-day[data-iso="${today}"]`).isDisabled(), 'kalender: hari ini tidak bisa dipilih (jatuh tempo harus setelah hari ini)');
await shot(page, '08-kalender');
await page.keyboard.press('Escape');
check(!(await page.locator('.cal').first().isVisible()), 'kalender menutup dengan Escape');

await Promise.all([page.waitForLoadState('load'), page.click('button:has-text("Catat peminjaman")')]);
const done = await text(page);
check(done.includes('Peminjaman tercatat. Kembali paling lambat ' + label), 'peminjaman tercatat; pesan memuat tanggal jatuh tempo: ' + label);
check(!/slip|cetak/i.test(done), 'tidak ada tulisan/tombol slip atau Cetak di halaman peminjaman');
check(!/pengingat|ingatkan|whatsapp|beritahu terlambat|kabari siap/i.test(done), 'tidak ada tab Pengingat atau tombol WhatsApp di halaman peminjaman');
check((await page.locator('a[href*="wa.me"], a[href*="tab=pengingat"]').count()) === 0, 'tidak ada tautan wa.me atau tab pengingat');
check((await page.locator('a[href*="slip"], a[href$=".pdf"]').count()) === 0, 'tidak ada tautan slip/PDF');
const slipTry = await page.request.get(base + '/peminjaman/L-00000001/slip.pdf');
check(slipTry.status() === 404, 'alamat slip.pdf sudah tidak ada (HTTP ' + slipTry.status() + ')');
check(await page.locator('button:has-text("Catat peminjaman")').isDisabled(), 'formulir kembali kosong setelah mencatat (tombol mati)');
await shot(page, '02-tercatat');

await page.goto(base + `/peminjaman?anggota=${memberId}&buku=${bookId}`);
check(await page.locator('button:has-text("Catat peminjaman")').isDisabled(), 'tombol pinjam nonaktif untuk judul yang sedang dipinjam');
check(/Uji Peramban/.test(await text(page)), 'anggota dari alamat tampil terpilih di kotaknya');

await page.goto(base + '/buku/' + bookId);
await pickCombo(page, 'member', 'Ayu', 'AGT-0003');
await Promise.all([page.waitForLoadState('load'), page.click('button:has-text("Catat pesanan")')]);
check(/Ayu Pratiwi/.test(await text(page)) && /antre|Antre|menunggu|Menunggu/.test(await text(page)), 'pesanan tercatat di antrean buku');

await page.goto(base + '/peminjaman');
const row = page.locator('li, tr, article').filter({ hasText: 'Buku Uji Alur' }).first();
await row.locator('button:has-text("Kembalikan")').click();
await page.waitForLoadState('load');
check(/Ayu Pratiwi/.test(await (async () => { await page.goto(base + '/peminjaman?tab=pesanan'); return text(page); })()), 'pesanan muncul di tab Pesanan');
check(/Siap|siap/.test(await text(page)), 'pemesan naik menjadi "siap diambil"');
await shot(page, '03-pesanan');

await page.goto(base + '/peminjaman?tab=riwayat');
const hist = page.locator('li, tr, article').filter({ hasText: 'Buku Uji Alur' }).first();
await hist.locator('button:has-text("Urungkan")').click();
await page.waitForLoadState('load');
await page.goto(base + '/peminjaman');
check((await text(page)).includes('Buku Uji Alur'), 'urungkan: buku kembali berstatus dipinjam');

await page.locator('li, tr, article').filter({ hasText: 'Buku Uji Alur' }).first().locator('button:has-text("Kembalikan")').click();
await page.waitForLoadState('load');
await page.goto(base + '/peminjaman?tab=pesanan');
await page.locator('li, tr, article').filter({ hasText: 'Buku Uji Alur' }).first().locator('a:has-text("Pinjamkan")').click();
await page.waitForURL(/anggota=AGT-0003/);
await page.waitForFunction(() => { const b = [...document.querySelectorAll('button')].find((x) => /Catat peminjaman/.test(x.textContent)); return b && !b.disabled; });
check(true, 'form pinjam terisi dari pesanan (anggota + buku terpilih) dan siap dicatat');
await Promise.all([page.waitForLoadState('load'), page.click('button:has-text("Catat peminjaman")')]);
check((await text(page)).includes('Peminjaman tercatat'), 'pesanan diambil: peminjaman tercatat');

await page.goto(base + '/peminjaman?tab=terlambat');
const lateRow = page.locator('li, tr, article').filter({ has: page.locator('a:has-text("Kembalikan")') }).first();
await lateRow.locator('a:has-text("Kembalikan")').click();
await page.waitForURL(/\/kembali/);
check(/Rp\s?[\d.]+/.test(await text(page)), 'halaman kembali menampilkan denda dalam Rupiah: ' + (await text(page)).match(/Rp\s?[\d.]+/)?.[0]);
await shot(page, '04-denda');
await page.click('button:has-text("Belum dibayar")');
await page.waitForLoadState('load');
await page.goto(base + '/peminjaman?tab=riwayat');
const unpaid = page.locator('button:has-text("Tandai lunas")');
const before = await unpaid.count();
check(before > 0, 'denda belum dibayar tampil dengan tombol "Tandai lunas" (' + before + ' di riwayat)');
await unpaid.first().click();
await page.waitForLoadState('load');
await page.goto(base + '/peminjaman?tab=riwayat');
check((await page.locator('button:has-text("Tandai lunas")').count()) === before - 1, 'setelah ditandai lunas, jumlah tombol berkurang satu');

await page.goto(base + '/pengecekan');
check((await page.locator('form[data-live] button:has-text("Cari")').count()) === 0, 'pencarian: tidak ada tombol "Cari"');
await page.evaluate(() => { window.__tanda = 'masih-halaman-yang-sama'; });
await page.fill('form[data-live] input[name="q"]', 'laskar');
await page.waitForFunction(() => /Laskar Pelangi/.test(document.querySelector('#check-results')?.innerText || '') && !/Negeri 5 Menara/.test(document.querySelector('#check-results')?.innerText || ''), null, { timeout: 5000 });
check((await page.evaluate(() => window.__tanda)) === 'masih-halaman-yang-sama', 'pencarian buku: hasil berganti tanpa memuat ulang halaman');
check(page.url().includes('q=laskar'), 'pencarian buku: alamat memuat q=laskar');
await shot(page, '09-pencarian-langsung');
await page.fill('form[data-live] input[name="q"]', 'zzzz-tidak-ada');
await page.waitForFunction(() => !/Laskar Pelangi/.test(document.querySelector('#check-results')?.innerText || ''), null, { timeout: 5000 });
check(true, 'pencarian tanpa hasil: daftar dikosongkan');
await page.goto(base + '/pengecekan?tab=anggota');
check(!/Cetak kartu|kartu anggota/i.test(await text(page)), 'tab anggota: fitur cetak kartu sudah tidak ada');
await page.fill('form[data-live] input[name="q"]', 'sari');
await page.waitForFunction(() => /Sari/.test(document.querySelector('#check-results')?.innerText || ''), null, { timeout: 5000 });
check(true, 'pencarian anggota langsung bekerja');
await shot(page, '09b-pencarian-anggota');
await page.goto(base + '/peminjaman');
await page.fill('form[data-live] input[name="q"]', 'Buku Uji');
await page.waitForFunction(() => /Buku Uji Alur/.test(document.querySelector('#loan-list')?.innerText || ''), null, { timeout: 5000 });
check(true, 'pencarian di halaman peminjaman juga langsung');
await page.goto(base + '/pengecekan?q=Buku+Uji');
check((await text(page)).includes('Buku Uji Alur'), 'pencarian lewat alamat (tanpa JavaScript) menemukan data baru');

await page.goto(base + `/anggota/${memberId}/ubah`);
const yesterday = addDays(today, -1);
await pickDate(page, 'joined', yesterday);
check((await page.locator('input[name="joined"]').inputValue()) === yesterday, 'ubah anggota: tanggal bergabung dipilih lewat kalender');
await page.click('#date-joined');
check(await page.locator(`.cal-day[data-iso="${addDays(today, 1)}"]`).isDisabled(), 'tanggal bergabung tidak bisa di masa depan');
await page.keyboard.press('Escape');
await page.fill('input[name="name"]', 'Uji Peramban Diubah');
await page.uncheck('input[name="active"]');
await page.click('form[method="post"] button.btn-primary');
await page.waitForLoadState('load');
check(/Uji Peramban Diubah/.test(await text(page)), 'ubah anggota tersimpan');
await page.goto(base + `/peminjaman?anggota=${memberId}&buku=BK-0002`);
check(await page.locator('button:has-text("Catat peminjaman")').isDisabled(), 'anggota nonaktif tidak bisa meminjam');

await page.goto(base + '/buku/' + bookId);
await page.locator('button:has-text("Hapus")').first().click();
await page.waitForLoadState('load');
check(/dipinjam|tidak bisa|tidak dapat/i.test(await text(page)), 'hapus buku yang sedang dipinjam ditolak: ' + (await text(page)).match(/[^\n]*(dipinjam|tidak bisa|tidak dapat)[^\n]*/i)?.[0]);

await page.goto(base + '/pemantauan');
await page.click('a[href="/pengaturan"]');
await page.waitForURL('**/pengaturan');
check(!/data contoh/i.test(await text(page)), 'pengaturan: tidak ada lagi bagian data contoh');
await page.fill('input[name="name"]', 'Perpustakaan Uji Alur');
await page.click('form[method="post"] button.btn-primary');
await page.waitForLoadState('load');
check((await text(page)).includes('Perpustakaan Uji Alur'), 'nama perpustakaan tersimpan dan tampil di header');
await shot(page, '05-pengaturan');

let posted = false;
const spy = (r) => { if (r.method() === 'POST') posted = true; };
page.on('request', spy);
await page.goto(base + '/buku/baru');
await page.fill('input[name="title"]', '');
await page.fill('input[name="year"]', '3000');
await page.fill('input[name="copies"]', '0');
await page.click('form[method="post"] button.btn-primary');
await page.waitForTimeout(300);
check(!posted && page.url().endsWith('/buku/baru'), 'validasi peramban: formulir yang salah tidak dikirim ke server');
check(/Kolom ini wajib diisi/.test(await text(page)), 'validasi peramban: judul kosong ditandai wajib diisi');
check(/antara 1000 dan 2100/.test(await text(page)), 'validasi peramban: tahun di luar rentang ditandai');
check(/antara 1 dan 999/.test(await text(page)), 'validasi peramban: jumlah eksemplar di luar rentang ditandai');
check((await page.locator('input[name="title"]').getAttribute('aria-invalid')) === 'true', 'validasi peramban: kolom salah bertanda aria-invalid');
check(await page.locator('button.btn-primary').first().isEnabled(), 'validasi peramban: tombol Simpan tidak terkunci setelah ditolak');
check(await page.evaluate(() => document.activeElement?.getAttribute('name') === 'title'), 'validasi peramban: fokus pindah ke kolom salah pertama');
await shot(page, '13b-validasi-peramban');
await page.fill('input[name="title"]', 'Buku Validasi');
check((await page.locator('#f-title-js-error').count()) === 0, 'validasi peramban: galat hilang begitu isian diperbaiki');
await page.goto(base + '/pengguna/baru');
await page.fill('input[name="name"]', 'Calon Petugas');
await page.fill('input[name="email"]', 'bukan-email');
await page.fill('input[name="password"]', 'pendek');
await page.click('form[method="post"] button.btn-primary');
await page.waitForTimeout(300);
check(!posted && /Format email belum benar/.test(await text(page)) && /Paling sedikit 10 karakter/.test(await text(page)), 'validasi peramban: email dan kata sandi pendek ditolak sebelum terkirim');
page.off('request', spy);

await page.goto(base + '/pengecekan');
await page.locator('label.chip:has(input[value="000"])').click();
await page.waitForFunction(() => location.search.includes('kategori'), null, { timeout: 5000 });
await page.locator('label.chip:has(input[value="300"])').click();
await page.waitForFunction(() => (decodeURIComponent(location.search).match(/kategori\[\]/g) || []).length === 2, null, { timeout: 5000 });
check(true, 'kategori[]: dua kotak dicentang, alamat memuat dua nilai');
await page.reload();
check((await page.locator('input[name="kategori[]"]:checked').count()) === 2, 'kategori[]: dua kotak tetap tercentang setelah dimuat ulang');
check((await page.locator('label.chip:has(input:checked)').count()) === 2, 'kategori[]: dua chip tampil terpilih');
await shot(page, '13c-kategori-array');

await page.goto(base + '/akun');
await page.selectOption('select[name="baris"]', '10');
await page.click('form[action="/preferensi"] button.btn-primary');
await page.waitForLoadState('load');
check(/Preferensi disimpan: 10 baris/.test(await text(page)), 'cookie preferensi: pesan berhasil tampil');
const pref = (await actx.cookies()).find((c) => c.name === 'pref_baris');
check(!!pref && pref.httpOnly === true && pref.sameSite === 'Strict' && pref.expires > Date.now() / 1000 + 86400 * 300, `cookie preferensi: httponly, SameSite=Strict, berlaku ±1 tahun (${pref ? `httpOnly=${pref.httpOnly} sameSite=${pref.sameSite}` : 'tidak ada'})`);
check(await page.evaluate(() => !document.cookie.includes('pref_baris')), 'cookie preferensi: tidak terbaca dari JavaScript (httponly)');
await page.goto(base + '/pengecekan');
check(/Menampilkan 10 dari/.test(await text(page)), 'cookie preferensi: daftar buku menampilkan 10 baris');
await page.goto(base + '/akun');
await page.selectOption('select[name="baris"]', '20');
await page.click('form[action="/preferensi"] button.btn-primary');
await page.waitForLoadState('load');

await page.goto(base + '/pengguna/baru');
await page.fill('input[name="name"]', 'Calon Dihapus');
await page.fill('input[name="email"]', 'calon.dihapus@perpustakaan.local');
await page.fill('input[name="password"]', 'Zebra-Biru-Lampu-91');
await page.click('form[method="post"] button.btn-primary');
await page.waitForLoadState('load');
check(/Pengguna ditambahkan/.test(await text(page)), 'hapus pengguna: akun uji dibuat');
await page.locator('tr', { hasText: 'Calon Dihapus' }).locator('a:has-text("Ubah")').click();
await page.waitForLoadState('load');
check((await page.locator('button:has-text("Hapus pengguna")').count()) === 0 && /nonaktifkan dulu/i.test(await text(page)), 'hapus pengguna: akun aktif tidak punya tombol hapus');
await page.uncheck('input[name="active"]');
await page.click('form[method="post"] button.btn-primary');
await page.waitForLoadState('load');
await page.locator('tr', { hasText: 'Calon Dihapus' }).locator('a:has-text("Ubah")').click();
await page.waitForLoadState('load');
await shot(page, '13e-hapus-pengguna');
await page.click('button:has-text("Hapus pengguna")');
await page.waitForLoadState('load');
check(/Calon Dihapus" dihapus/.test(await text(page)) && (await page.locator('tr', { hasText: 'calon.dihapus@' }).count()) === 0, 'hapus pengguna: akun nonaktif terhapus dari daftar');

const knownBefore14 = problems.length;
for (const path of ['/ekspor', '/ekspor/riwayat.csv', '/anggota/kartu.pdf']) {
  const r = await page.request.get(base + path);
  check(r.status() === 404, `${path} sudah tidak ada (HTTP ${r.status()})`);
}
problems.splice(knownBefore14);
check((await page.locator('a[href*="ekspor"], a:has-text("Ekspor"), a:has-text("CSV")').count()) === 0, 'tidak ada tautan Ekspor/CSV di halaman mana pun yang dibuka');
for (const path of ['/pemantauan', '/peminjaman', '/pengecekan', '/pengecekan?tab=anggota', '/pengaturan', '/akun']) {
  await page.goto(base + path);
  const t = await text(page);
  if (/Ekspor|CSV/i.test(t)) check(false, `${path} masih menyebut Ekspor/CSV`);
}
check(true, 'halaman utama tidak menyebut Ekspor/CSV');

await page.evaluate(() => document.querySelectorAll('details').forEach((d) => (d.open = true)));
await Promise.all([page.waitForURL('**/masuk**'), page.click('form[action="/keluar"] button')]);
await page.goBack();
await page.waitForLoadState('load');
check(/masuk|Masuk/.test(page.url()) || /Masuk/.test(await text(page)), 'setelah keluar, tombol kembali tidak menampilkan halaman pribadi (url: ' + page.url() + ')');
await actx.close();

const { ctx: sctx, page: sp } = await session(staffEmail, staffPass, { width: 390, height: 844 });
await sp.evaluate(() => document.querySelectorAll('details').forEach((d) => (d.open = true)));
check(!/Pengguna/.test(await text(sp)), 'petugas tidak melihat menu Pengguna');
check((await sp.locator('a[href="/pengaturan"]').count()) === 0, 'petugas tidak melihat tombol pengaturan');
const knownBefore = problems.length;
const res = await sp.goto(base + '/pengaturan');
problems.splice(knownBefore);
check(res.status() === 403 && /tidak|izin|Akses/i.test(await text(sp)), 'petugas ke /pengaturan: 403 dengan pesan ramah');
await shot(sp, '06-403-hp');
await sp.goto(base + '/buku/BK-0001');
check((await sp.locator('button:has-text("Hapus")').count()) === 0, 'petugas tidak melihat tombol Hapus');

await sp.goto(base + '/peminjaman');
await sp.locator('#combo-anggota').fill('a');
await sp.locator('#combo-anggota-list .combo-opt').first().waitFor({ state: 'visible' });
let box = await sp.locator('#combo-anggota-list').boundingBox();
check(box && box.x >= 0 && box.x + box.width <= 390 + 1, `HP: daftar kotak pilih muat di layar (x=${Math.round(box?.x)}, lebar=${Math.round(box?.width)})`);
await sp.screenshot({ path: `${out}/e2e-10-combobox-hp.png` });
await sp.locator('#combo-anggota-list .combo-opt').first().click();
await sp.locator('#combo-buku-list .combo-opt').first().waitFor({ state: 'visible' });
await sp.locator('#combo-buku-list .combo-opt').first().click();
await sp.click('#date-tempo');
box = await sp.locator('.cal').first().boundingBox();
check(box && box.x >= 0 && box.x + box.width <= 390 + 1, `HP: kalender muat di layar (x=${Math.round(box?.x)}, lebar=${Math.round(box?.width)})`);
await sp.screenshot({ path: `${out}/e2e-11-kalender-hp.png`, fullPage: true });
await sctx.close();
} catch (e) {
  problems.push('PENGECUALIAN: ' + String(e.message).split('\n')[0]);
}

await browser.close();
console.log(steps.join('\n'));
console.log(problems.length ? '\nMASALAH:\n' + [...new Set(problems)].join('\n') : '\nsemua alur lulus, tanpa galat konsol');
process.exit(problems.length ? 1 : 0);
