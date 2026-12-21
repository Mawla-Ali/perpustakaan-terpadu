@php
    $user = auth()->user();
    $isAdmin = $user->role === 'admin';
    $path = '/'.ltrim(request()->path(), '/');
    $menu = [
        ['/pemantauan', 'Pemantauan', 'dash', ['/pemantauan']],
        ['/peminjaman', 'Peminjaman', 'swap', ['/peminjaman']],
        ['/pengecekan', 'Pengecekan', 'search', ['/pengecekan', '/buku', '/anggota']],
    ];
    if ($isAdmin) {
        $menu[] = ['/pengguna', 'Pengguna', 'user', ['/pengguna']];
    }
    $isActive = static fn (array $prefixes): bool => collect($prefixes)->contains(static fn ($p) => $path === $p || str_starts_with($path, $p.'/'));
    $heads = [
        '/pemantauan' => ['Pemantauan', d_long($today)],
        '/peminjaman' => ['Peminjaman', 'Masa pinjam '.$settings['loanDays'].' hari, denda '.rp($settings['finePerDay']).' per hari, maksimal '.$settings['maxLoans'].' buku per anggota'],
        '/pengecekan' => ['Pengecekan', 'Cek ketersediaan buku dan status anggota'],
        '/pengguna' => ['Pengguna', 'Atur siapa yang bisa masuk dan apa yang boleh dilakukan'],
    ];
    $head = $heads[$path] ?? null;
    $name = trim($settings['name'] ?? '');
    $pageTitle = $head[0] ?? trim($__env->yieldContent('title'));
    $flash = session('flash');
    $flashKind = in_array($flash[0] ?? '', ['ok', 'warn', 'crit'], true) ? $flash[0] : 'ok';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="robots" content="noindex, nofollow">
<title>{{ ($pageTitle !== '' ? $pageTitle.' · ' : '').($name !== '' ? $name : 'Sirkulasi Perpustakaan') }}</title>
<link rel="icon" href="{{ asset_v('icon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset_v('app.css') }}">
<script src="{{ asset_v('app.js') }}" defer></script>
</head>
<body class="bg-paper text-ink font-sans antialiased">
<a class="skip" href="#main">Lewati ke isi halaman</a>
<header class="sticky top-0 z-20 flex items-center gap-3 border-b-[3px] border-double border-topbar-ink/30 bg-topbar px-4 py-2.5 text-topbar-ink">
  <a href="/pemantauan" class="mr-auto flex min-w-0 items-center gap-2.5 no-underline text-topbar-ink">
    <span class="grid size-9 flex-none place-items-center rounded-full border-[1.5px] border-topbar-ink/55">{{ $v->icon('book', 18) }}</span>
    <span class="min-w-0 truncate font-serif text-[17px] font-semibold">{{ $name !== '' ? $name : 'Perpustakaan' }}</span>
  </a>
  @if ($isAdmin && $name === '')
    <a href="/pengaturan" class="hidden text-[13px] text-topbar-ink-2 underline underline-offset-2 sm:inline">Isi nama perpustakaan</a>
  @endif
  @if ($isAdmin)
    <a href="/pengaturan" class="inline-flex min-h-[38px] items-center gap-1.5 rounded-[9px] px-2.5 text-sm font-semibold text-topbar-ink no-underline hover:bg-topbar-ink/15" title="Pengaturan perpustakaan">{{ $v->icon('gear', 20) }}<span class="hidden sm:inline">Pengaturan</span><span class="sr-only sm:hidden">Pengaturan</span></a>
  @endif
  <details class="menu relative">
    <summary class="icon-btn cursor-pointer list-none text-topbar-ink hover:bg-topbar-ink/15" aria-label="Akun">{{ $v->icon('user', 20) }}</summary>
    <div class="absolute right-0 top-11 z-30 w-64 rounded-xl border border-line-2 bg-card p-1.5 text-ink shadow-pop">
      <div class="px-3 py-2">
        <strong class="block">{{ $user->name }}</strong>
        <span class="block text-[13px] text-ink-2 break-all">{{ $user->email }}</span>
        <span class="mt-1 inline-block rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent">{{ $isAdmin ? 'Admin' : 'Petugas' }}</span>
      </div>
      <a href="/akun" class="menu-item">{{ $v->icon('key', 16) }}Ganti kata sandi</a>
      <form method="post" action="/keluar">@csrf<button class="menu-item w-full text-left">{{ $v->icon('logout', 16) }}Keluar</button></form>
    </div>
  </details>
</header>

<div class="mx-auto grid max-w-[1280px] md:grid-cols-[208px_minmax(0,1fr)]">
  <nav class="fixed inset-x-0 bottom-0 z-30 flex justify-around gap-0.5 border-t border-line bg-card px-2 pb-[calc(6px+env(safe-area-inset-bottom))] pt-1.5 md:sticky md:top-[60px] md:inset-x-auto md:bottom-auto md:flex-col md:justify-start md:gap-1 md:self-start md:border-0 md:bg-transparent md:p-3" aria-label="Menu utama">
    @foreach ($menu as [$href, $label, $icon, $prefixes])
      <a href="{{ $href }}" @if ($isActive($prefixes)) aria-current="page" @endif class="navlink">
        {{ $v->icon($icon, 20) }}<span>{{ $label }}</span>
        @if ($href === '/peminjaman' && $lateCount > 0)
          <span class="navbadge" aria-label="{{ (int) $lateCount }} terlambat">{{ (int) $lateCount }}</span>
        @endif
      </a>
    @endforeach
  </nav>

  <main id="main" tabindex="-1" class="min-w-0 px-4 pb-24 pt-5 md:px-5 md:pb-12">
    @if ($head)
      <div class="mb-4 flex flex-wrap items-baseline gap-x-4 gap-y-0.5">
        <h1 class="font-serif text-2xl font-semibold leading-tight tracking-tight md:text-[27px]">{{ $head[0] }}</h1>
        <p class="text-sm text-ink-2">{{ $head[1] }}</p>
      </div>
    @endif
    @if ($flash)
      <div class="flash flash-{{ $flashKind }}" role="{{ $flashKind === 'crit' ? 'alert' : 'status' }}">
        {{ $v->icon($flashKind === 'ok' ? 'check' : 'alert', 18) }}<span>{{ $flash[1] }}</span>
      </div>
    @endif
    @yield('content')
  </main>
</div>
</body>
</html>
