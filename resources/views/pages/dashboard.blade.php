@extends('layouts.app')
@section('content')
@php
    $t = $ix->t;
    $c = $ix->settings;
    $pct = $copies ? (int) round(count($ix->active) / $copies * 100) : 0;
    $upcoming = count($dueToday) + count($soon);
    $shown = array_slice($attention, 0, 8);

    $peak = max(array_column($days, 'n'));
    $topY = max(4, (int) (ceil($peak / 2) * 2));
    $W = 560; $H = 150; $left = 26; $slot = ($W - $left) / count($days); $bw = $slot * 0.6;
    $barH = static fn (int $n): float => $n / $topY * $H;
@endphp
<div class="quick mb-4">
  <form method="get" action="/pengecekan" role="search" class="search-wrap">
    {{ $v->icon('search', 20) }}
    <input type="search" name="q" class="input" placeholder="Cari judul, pengarang, atau kode" aria-label="Cari buku di katalog" maxlength="60" autocomplete="off">
  </form>
  <a class="btn btn-primary btn-lg" href="/peminjaman">{{ $v->icon('out', 18) }}Pinjamkan buku</a>
  <a class="btn btn-lg" href="/pengecekan">{{ $v->icon('book', 18) }}Katalog</a>
</div>

<div class="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
  <x-tile tone="accent" icon="swap" label="Sedang dipinjam" :value="(string) count($ix->active)" :sub="$pct.'% dari '.$copies.' eksemplar'" />
  <x-tile :tone="$late ? 'crit' : 'good'" icon="alert" label="Terlambat" :value="(string) count($late)" :sub="$late ? 'Denda berjalan '.rp($running) : 'Tidak ada yang terlambat'" />
  <x-tile :tone="$upcoming ? 'warn' : 'good'" icon="clock" label="Jatuh tempo 3 hari" :value="(string) $upcoming" :sub="count($dueToday).' jatuh tempo hari ini'" />
  <x-tile :tone="$unpaid ? 'warn' : 'good'" icon="file" label="Denda belum dibayar" :value="rp($unpaidSum)" :sub="$unpaid ? count($unpaid).' catatan, '.count(array_unique(array_column($unpaid, 'memberId'))).' anggota' : 'Semua denda lunas'" :money="true" />
</div>

<div class="grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
  <div class="grid min-w-0 gap-4">
    <section class="card">
      <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
        <h2 class="card-title">Perlu ditindak</h2>
        @if (count($attention) > count($shown))<a class="text-[13px] font-semibold" href="/peminjaman?tab=terlambat">Lihat semua {{ count($attention) }}</a>@endif
      </div>
      @if ($shown)
        <ul class="list">
          @foreach ($shown as $l)
            <li class="row border-l-4 @2xl:flex-row @2xl:items-center @2xl:gap-3 {{ $l['dueDate'] < $t ? 'border-l-crit' : 'border-l-warn' }}">
              @php
                  $bk = $ix->bookById[$l['bookId']] ?? null;
              @endphp
              <div class="flex min-w-0 items-start gap-3 @2xl:flex-1">
                @if ($bk)<x-cover :cat="$bk['category']" :title="$bk['title']" size="sm" />@endif
                <div class="min-w-0">
                  <a class="book-title" href="/buku/{{ rawurlencode($l['bookId']) }}">{{ \App\Domain\Rules::bookTitle($ix, $l['bookId']) }}</a>
                  <span class="sub"><a class="text-ink-2" href="/anggota/{{ rawurlencode($l['memberId']) }}">{{ \App\Domain\Rules::memberName($ix, $l['memberId']) }}</a> · jatuh tempo {{ d_day($l['dueDate']) }}</span>
                </div>
              </div>
              <div>{{ $v->loanPill($l, $t) }}</div>
              <div class="row-actions">@include('partials.loan_actions', ['ix' => $ix, 'l' => $l, 'here' => $here])</div>
            </li>
          @endforeach
        </ul>
      @else
        <p class="ok-line">{{ $v->icon('check', 18) }}Tidak ada buku yang terlambat atau segera jatuh tempo.</p>
      @endif
    </section>

    <section class="card">
      <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 class="card-title">Pesanan buku</h2>
          <p class="text-[13px] text-ink-2">{{ $reservations ? count($needs).' perlu ditangani, '.(count($reservations) - count($needs)).' masih antre' : 'Belum ada yang memesan' }}</p>
        </div>
        @if ($reservations)<a class="text-[13px] font-semibold" href="/peminjaman?tab=pesanan">Buka</a>@endif
      </div>
      @if ($needs)
        <ul class="list">@foreach (array_slice($needs, 0, 5) as $rv)@include('partials.res_row', ['ix' => $ix, 'r' => $rv, 'here' => $here])@endforeach</ul>
      @else
        <p class="ok-line">{{ $v->icon('check', 18) }}{{ $reservations ? 'Tidak ada pesanan yang perlu ditangani sekarang.' : 'Pesanan muncul di sini ketika buku yang dicari sedang dipinjam.' }}</p>
      @endif
    </section>

    <section class="card">
      <h2 class="card-title mb-3">Aktivitas terbaru</h2>
      @if ($events)
        <ul class="list">
          @foreach ($events as $ev)
            <li class="flex items-start gap-3 px-3 py-2.5 text-sm">
              <span class="mt-0.5 grid size-7 flex-none place-items-center rounded-full {{ $ev['kind'] === 'out' ? 'bg-accent-soft text-accent' : 'bg-good-bg text-good' }}">{{ $v->icon($ev['kind'] === 'out' ? 'out' : 'inn', 16) }}</span>
              <span class="min-w-0 flex-1"><strong>{{ \App\Domain\Rules::memberName($ix, $ev['memberId']) }}</strong>{{ $ev['kind'] === 'out' ? ' meminjam ' : ' mengembalikan ' }}<em class="book-title not-italic">{{ \App\Domain\Rules::bookTitle($ix, $ev['bookId']) }}</em></span>
              <span class="flex-none text-[13px] text-ink-2">{{ \App\Domain\Fmt::when($ev['at'], $c['timezone'], $t) }}</span>
            </li>
          @endforeach
        </ul>
      @else
        <p class="hint">Belum ada aktivitas.</p>
      @endif
    </section>
  </div>

  <div class="grid min-w-0 gap-4">
    <section class="card">
      <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
        <div>
          <h2 class="card-title">Peminjaman per hari</h2>
          <p class="text-[13px] text-ink-2">14 hari terakhir, {{ d_short($days[0]['date']) }} sampai {{ d_short($days[13]['date']) }}</p>
        </div>
      </div>
      <svg viewBox="0 0 {{ $W }} {{ $H + 22 }}" class="w-full" role="img" aria-label="Grafik batang jumlah buku dipinjam per hari selama 14 hari terakhir. Tabel ada di bawahnya.">
        @foreach ([0, $topY / 2, $topY] as $g)
          @php
              $y = $H - $barH((int) $g);
          @endphp
          <line x1="{{ $left }}" x2="{{ $W }}" y1="{{ round($y, 1) }}" y2="{{ round($y, 1) }}" class="stroke-line" stroke-width="1"/>
          <text x="{{ $left - 6 }}" y="{{ round($y + 4, 1) }}" text-anchor="end" class="fill-ink-3 text-[11px]">{{ (int) $g }}</text>
        @endforeach
        @foreach ($days as $i => $d)
          @php
              $x = $left + $i * $slot + ($slot - $bw) / 2;
              $h = $barH($d['n']);
              $isLast = $i === count($days) - 1;
          @endphp
          <g>
            <title>{{ d_day($d['date']).': '.$d['n'].' dipinjam, '.$d['r'].' dikembalikan' }}</title>
            <rect x="{{ round($left + $i * $slot, 1) }}" y="0" width="{{ round($slot, 1) }}" height="{{ $H }}" class="fill-transparent"/>
            @if ($d['n'] > 0)
              <rect x="{{ round($x, 1) }}" y="{{ round($H - $h, 1) }}" width="{{ round($bw, 1) }}" height="{{ round($h, 1) }}" rx="3" class="{{ $isLast ? 'fill-accent' : 'fill-bar' }}"/>
              @if ($d['n'] === $peak || $isLast)<text x="{{ round($x + $bw / 2, 1) }}" y="{{ round($H - $h - 4, 1) }}" text-anchor="middle" class="fill-ink text-[11px] font-semibold">{{ (int) $d['n'] }}</text>@endif
            @endif
            <text x="{{ round($x + $bw / 2, 1) }}" y="{{ $H + 15 }}" text-anchor="middle" class="{{ \App\Domain\Dates::isWeekend($d['date']) ? 'fill-crit' : 'fill-ink-2' }} text-[11px]">{{ (int) substr($d['date'], 8) }}</text>
          </g>
        @endforeach
      </svg>
      <details class="mt-2 text-sm">
        <summary class="cursor-pointer text-ink-2">Lihat sebagai tabel</summary>
        <div class="mt-2 overflow-x-auto"><table class="tbl">
          <thead><tr><th>Tanggal</th><th class="num">Dipinjam</th><th class="num">Dikembalikan</th></tr></thead>
          <tbody>@foreach (array_reverse($days) as $d)<tr><td>{{ d_day($d['date']) }}</td><td class="num">{{ (int) $d['n'] }}</td><td class="num">{{ (int) $d['r'] }}</td></tr>@endforeach</tbody>
        </table></div>
      </details>
    </section>

    <section class="card">
      <div class="mb-3"><h2 class="card-title">Paling sering dipinjam</h2><p class="text-[13px] text-ink-2">Seluruh riwayat</p></div>
      @if ($top)
        @php
            $max = $top[0]['n'];
        @endphp
        <ol class="grid gap-2.5">
          @foreach ($top as $x)
            <li class="grid grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-1">
              <x-cover :cat="$x['book']['category']" :title="$x['book']['title']" size="sm" class="row-span-2" />
              <a class="book-title truncate" href="/buku/{{ rawurlencode($x['book']['id']) }}" title="{{ $x['book']['title'] }}">{{ $x['book']['title'] }}</a>
              <span class="text-sm font-semibold tabular-nums">{{ (int) $x['n'] }}x</span>
              <svg class="col-span-2 h-2 w-full" viewBox="0 0 100 8" preserveAspectRatio="none" aria-hidden="true"><rect width="100" height="8" rx="4" class="fill-neutral"/><rect width="{{ round(max(3, $x['n'] / $max * 100), 1) }}" height="8" rx="4" class="fill-bar"/></svg>
            </li>
          @endforeach
        </ol>
      @else
        <p class="hint">Belum ada riwayat peminjaman.</p>
      @endif
    </section>
  </div>
</div>
@endsection
