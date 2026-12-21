@extends('layouts.app')
@section('content')
@php
    $t = $ix->t;
    $member = $form['member'];
    $book = $form['book'];
@endphp
<div class="grid gap-4">
  <section class="card">
    <div class="flex items-center gap-2.5"><span class="grid size-9 flex-none place-items-center rounded-full bg-accent-soft text-accent">{{ $v->icon('out', 18) }}</span><h2 class="card-title">Pinjamkan buku</h2></div>
    <p class="mb-3 mt-1.5 text-[13px] text-ink-2">Ketik nama, nomor, judul, atau kode, lalu pilih dari daftar. Pemindai kode batang juga bisa dipakai: pindai, lalu tekan Enter.</p>

    <form method="post" action="/peminjaman" class="grid gap-3 md:grid-cols-3" data-loan-form>
      @csrf
      <x-combo name="anggota" source="anggota" label="Anggota" :picked="$member" placeholder="Ketik nama atau nomor anggota" :autofocus="! $member" />
      <x-combo name="buku" source="buku" label="Buku" :picked="$book" placeholder="Ketik judul, pengarang, atau kode buku" :autofocus="$member && ! $book" />
      <x-date name="tempo" label="Jatuh tempo" :value="$form['due']" :today="$t" :min="\App\Domain\Dates::addDays($t, 1)" :max="\App\Domain\Dates::addDays($t, 365)" />
      @include('partials.loan_check', ['form' => $form])
      <noscript><p class="md:col-span-3 text-sm text-crit">Formulir ini memerlukan JavaScript. Aktifkan JavaScript di peramban.</p></noscript>
    </form>
  </section>

  <section class="card">
    <nav class="seg" aria-label="Filter peminjaman">
      @foreach ($tabs as $key => $label)
        @php($n = $counts[$key])
        <a href="{{ href('/peminjaman', ['tab' => $key === 'aktif' ? null : $key]) }}" @if ($tab === $key) aria-current="page" @endif>
          <span>{{ $label }}</span>@if ($n !== null)<span class="cnt {{ $key === 'terlambat' && $n ? 'cnt-crit' : '' }}">{{ (int) $n }}</span>@endif
        </a>
      @endforeach
    </nav>
    <form method="get" action="/peminjaman" class="mt-3 flex flex-wrap gap-2" data-live="#loan-list">
      @if ($tab !== 'aktif')<input type="hidden" name="tab" value="{{ $tab }}">@endif
      <input type="search" name="q" value="{{ $q }}" class="input min-w-0 flex-1 basis-48" placeholder="Cari judul, nama, atau kode" aria-label="Cari peminjaman" maxlength="60" autocomplete="off">
    </form>

    <div class="mt-3" id="loan-list">
      @if (! $pg['items'])
        <div class="py-8 text-center">
          <p class="font-serif text-lg font-semibold">{{ $q !== '' ? 'Tidak ada yang cocok' : ['aktif' => 'Tidak ada buku yang sedang dipinjam', 'terlambat' => 'Tidak ada buku yang terlambat', 'pesanan' => 'Belum ada pesanan buku', 'riwayat' => 'Belum ada riwayat'][$tab] }}</p>
          <p class="text-sm text-ink-2">{{ $q !== '' ? 'Coba kata kunci lain.' : (['pesanan' => 'Pesanan dicatat dari rincian buku yang sedang dipinjam semua.'][$tab] ?? '') }}</p>
        </div>
      @else
        <ul class="list">
          @foreach ($pg['items'] as $item)
            @if ($tab === 'pesanan')
              @include('partials.res_row', ['ix' => $ix, 'r' => $item, 'here' => $here])
            @else
              @include('partials.loan_row', ['ix' => $ix, 'l' => $item, 'here' => $here])
            @endif
          @endforeach
        </ul>
        <x-pager :pg="$pg" base="/peminjaman" :query="['tab' => $tab === 'aktif' ? null : $tab, 'q' => $q]" />
      @endif
    </div>
  </section>
</div>
@endsection
