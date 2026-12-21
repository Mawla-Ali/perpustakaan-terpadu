@extends('layouts.app')
@section('content')
@php
    $t = $ix->t;
    $isBook = $tab === 'buku';
    $params = ['tab' => $isBook ? null : 'anggota', 'q' => $q, 'kategori' => $cats ?: null, 'tersedia' => $onlyFree ? '1' : null];
    $total = $isBook ? $bookCount : $memberCount;
@endphp
<section class="card">
  <div class="flex flex-wrap items-center gap-2">
    <nav class="seg" aria-label="Jenis pengecekan">
      <a href="/pengecekan" @if ($isBook) aria-current="page" @endif>{{ $v->icon('book', 16) }}<span>Buku</span><span class="cnt">{{ (int) $bookCount }}</span></a>
      <a href="/pengecekan?tab=anggota" @if (! $isBook) aria-current="page" @endif>{{ $v->icon('users', 16) }}<span>Anggota</span><span class="cnt">{{ (int) $memberCount }}</span></a>
    </nav>
    <div class="flex-1"></div>
    <a class="btn btn-primary" href="{{ $isBook ? '/buku/baru' : '/anggota/baru' }}">{{ $v->icon('plus', 16) }}{{ $isBook ? 'Tambah buku' : 'Tambah anggota' }}</a>
  </div>

  <form method="get" action="/pengecekan" class="mt-3 grid gap-3" data-live="#check-results">
    @if (! $isBook)<input type="hidden" name="tab" value="anggota">@endif
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
      <div class="search-wrap">
        {{ $v->icon('search', 20) }}
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="{{ $isBook ? 'Cari judul, pengarang, atau kode' : 'Cari nama atau nomor anggota' }}" aria-label="Cari" maxlength="60" autocomplete="off">
      </div>
      @if ($isBook)<label class="check"><input type="checkbox" name="tersedia" value="1" @checked($onlyFree) data-autosubmit>Hanya yang tersedia</label>@endif
    </div>
    @if ($isBook)
      <fieldset class="m-0 min-w-0 border-0 p-0">
        <legend class="mb-1.5 p-0 text-[13px] font-semibold text-ink-2">Kategori (boleh lebih dari satu)</legend>
        <div class="chips">
          @foreach (\App\Domain\Lists::CATEGORIES as $code => $name)
            <label class="chip" title="{{ $code.' '.$name }}"><input type="checkbox" name="kategori[]" value="{{ $code }}" @checked(in_array((string) $code, $cats, true)) data-autosubmit><span class="cat-dot" data-cat="{{ $code }}" aria-hidden="true"></span>{{ $name }}</label>
          @endforeach
        </div>
      </fieldset>
    @endif
  </form>

  <div id="check-results">
  <p class="mt-3 text-[13px] text-ink-2" aria-live="polite">{{ $pg['total'] ? 'Menampilkan '.count($pg['items']).' dari '.$pg['total'].' '.($isBook ? 'buku' : 'anggota') : '' }}</p>

  @if (! $pg['items'])
    <div class="py-8 text-center">
      <p class="font-serif text-lg font-semibold">{{ $total ? 'Tidak ada yang cocok' : ($isBook ? 'Belum ada buku' : 'Belum ada anggota') }}</p>
      <p class="text-sm text-ink-2">{{ $total ? 'Ubah kata kunci atau filter.' : 'Tambahkan lewat tombol di kanan atas.' }}</p>
    </div>
  @else
    <div class="catalog-box mt-1"><ul class="catalog">
      @foreach ($pg['items'] as $x)
        @if ($isBook)
          @php
              $av = \App\Domain\Rules::bookAvail($ix, $x);
              $free = \App\Domain\Rules::bookFree($ix, $x);
              $earliest = \App\Domain\Rules::earliestDue($ix, $x);
              $queued = count(\App\Domain\Rules::queueOf($ix, $x['id']));
          @endphp
          <li><a class="bcard" href="/buku/{{ rawurlencode($x['id']) }}">
            <x-cover :cat="$x['category']" :title="$x['title']" />
            <span class="flex min-w-0 flex-1 flex-col gap-1">
              <span class="flex min-w-0 items-center gap-1.5 text-xs text-ink-2"><span class="cat-dot" data-cat="{{ $x['category'] }}" aria-hidden="true"></span><span class="truncate">{{ \App\Domain\Lists::categoryName($x['category']) }}</span></span>
              <span class="book-title block">{{ $x['title'] }}</span>
              <span class="sub truncate">{{ $x['author'] ?: 'Tanpa pengarang' }}{{ $x['year'] ? ' · '.(int) $x['year'] : '' }}</span>
              <span class="mt-auto flex flex-wrap items-center gap-x-2 gap-y-1 pt-1">
                @if ($av > 0)
                  {{ $v->pill('good', $av.' dari '.$x['copies'].' tersedia', 'check') }}
                @elseif ($free > 0)
                  {{ $v->pill('warn', 'Ditahan untuk pemesan', 'hold') }}
                @else
                  {{ $v->pill('crit', $earliest && $earliest < $t ? 'Belum kembali' : 'Dipinjam semua', 'alert') }}
                @endif
                <span class="tag mono">{{ $x['category'].' '.strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $x['author'] ?: 'XXX'), 0, 3)) }}</span>@if ($x['shelf'] !== '')<span class="tag">Rak {{ $x['shelf'] }}</span>@endif
              </span>
              @if (($av === 0 && $free === 0 && $earliest) || $queued)<span class="sub">{{ ($av === 0 && $free === 0 && $earliest) ? ($earliest < $t ? 'Jatuh tempo '.d_short($earliest) : 'Kembali ±'.d_short($earliest)) : '' }}{{ ($av === 0 && $free === 0 && $earliest && $queued) ? ' · ' : '' }}{{ $queued ? $queued.' antre' : '' }}</span>@endif
            </span>
          </a></li>
        @else
          @php($st = \App\Domain\Rules::standing($ix, $x))
          <li><a class="bcard items-center" href="/anggota/{{ rawurlencode($x['id']) }}">
            <span class="avatar size-12 text-lg" aria-hidden="true">{{ \App\Domain\Fmt::initials($x['name']) }}</span>
            <span class="flex min-w-0 flex-1 flex-col gap-1">
              <span class="book-title block">{{ $x['name'] }}</span>
              <span class="sub"><span class="mono">{{ $x['id'] }}</span> · {{ $x['type'] ?: 'Umum' }}</span>
              <span class="flex flex-wrap items-center gap-x-2 gap-y-1">{{ $v->standingPill($st) }}<span class="sub">{{ count($st['act']) }} dari {{ (int) $ix->settings['maxLoans'] }} buku{{ $st['unpaidSum'] + $st['running'] > 0 ? ' · denda '.rp($st['unpaidSum'] + $st['running']) : '' }}</span></span>
            </span>
          </a></li>
        @endif
      @endforeach
    </ul></div>
    <x-pager :pg="$pg" base="/pengecekan" :query="$params" />
  @endif
  </div>
</section>
@endsection
