@extends('layouts.app')
@section('title', $b['title'])
@section('content')
@php
    $res = array_values(array_filter($ix->resByBook[$b['id']] ?? [], \App\Domain\Rules::resActive(...)));
    usort($res, \App\Domain\Rules::byCreated(...));
    $rows = [
        'Kode' => $b['id'], 'Penerbit' => $b['publisher'] ?: '-', 'Tahun terbit' => $b['year'] ?: '-',
        'Kategori' => $b['category'].' '.\App\Domain\Lists::categoryName($b['category']), 'Rak' => $b['shelf'] ?: '-',
    ];
    $id = rawurlencode($b['id']);
@endphp
<a href="/pengecekan" class="text-sm">&larr; Pengecekan</a>
<div class="mt-2 grid items-start gap-4 lg:grid-cols-[3fr_2fr]">
  <div class="grid min-w-0 gap-4">
    <section class="card flex flex-col gap-4 sm:flex-row sm:gap-5">
      <x-cover :cat="$b['category']" :title="$b['title']" size="lg" class="self-start text-[15px] sm:text-[22px]" />
      <div class="min-w-0 flex-1">
      <p class="mb-1 flex items-center gap-1.5 text-sm text-ink-2"><span class="cat-dot" data-cat="{{ $b['category'] }}" aria-hidden="true"></span>{{ \App\Domain\Lists::categoryName($b['category']) }}</p>
      <h1 class="book-title text-2xl">{{ $b['title'] }}</h1>
      <p class="text-ink-2">{{ $b['author'] ?: 'Tanpa pengarang' }}</p>
      <div class="mt-3 flex flex-wrap items-center gap-2">
        @if ($avail > 0)
          {{ $v->pill('good', $avail.' dari '.$b['copies'].' tersedia', 'check') }}
        @elseif ($free > 0)
          {{ $v->pill('warn', 'Ditahan untuk pemesan', 'hold') }}
        @else
          {{ $v->pill('crit', 'Dipinjam semua', 'alert') }}
        @endif
        @if ($avail === 0 && $free === 0 && $earliest)<span class="text-sm text-ink-2">{{ $earliest < $t ? 'Jatuh tempo '.d_short($earliest).', belum kembali' : 'Perkiraan kembali '.d_short($earliest) }}</span>@endif
      </div>
      <div class="mt-4 flex flex-wrap gap-2">
        @if ($avail > 0)<a class="btn btn-primary" href="{{ href('/peminjaman', ['buku' => $b['id']]) }}">{{ $v->icon('out', 16) }}Pinjamkan</a>@endif
        <a class="btn" href="/buku/{{ $id }}/ubah">{{ $v->icon('edit', 16) }}Ubah</a>
        @if ($isAdmin)
          <form method="post" action="/buku/{{ $id }}/hapus" data-confirm="Hapus buku ini? Buku yang pernah dipinjam tidak bisa dihapus agar riwayatnya tetap utuh.">@csrf<button class="btn btn-danger">Hapus</button></form>
        @endif
      </div>
      </div>
    </section>

    <section class="card">
      <h2 class="card-title mb-2">Sedang dipinjam</h2>
      @if ($loans)
        <ul class="list">@foreach ($loans as $l)@include('partials.loan_row', ['ix' => $ix, 'l' => $l, 'here' => $here, 'noCover' => true])@endforeach</ul>
      @else
        <p class="hint">Tidak ada eksemplar yang sedang dipinjam.</p>
      @endif
    </section>

    <section class="card">
      <h2 class="card-title mb-2">Pesanan dan antrean</h2>
      @if ($res)
        <ul class="list">@foreach ($res as $rv)@include('partials.res_row', ['ix' => $ix, 'r' => $rv, 'here' => $here])@endforeach</ul>
      @else
        <p class="hint">Belum ada yang memesan buku ini.</p>
      @endif
      @if ($avail === 0)
        <form method="post" action="/pesanan" class="mt-3 flex flex-wrap items-end gap-2">
          @csrf<input type="hidden" name="book" value="{{ $b['id'] }}"><input type="hidden" name="kembali" value="{{ $here }}">
          <x-combo name="member" source="anggota" label="Catat pesanan untuk anggota" placeholder="Ketik nama atau nomor anggota" class="min-w-0 flex-1 basis-56" />
          <button class="btn btn-primary">Catat pesanan</button>
        </form>
      @endif
    </section>
  </div>

  <section class="card">
    <h2 class="card-title mb-2">Rincian</h2>
    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
      @foreach ($rows as $k => $val)<dt class="text-ink-2">{{ $k }}</dt><dd @class(['mono' => $k === 'Kode'])>{{ $val }}</dd>@endforeach
      <dt class="text-ink-2">Eksemplar</dt><dd>{{ (int) $b['copies'] }} ({{ count($loans) }} dipinjam)</dd>
      <dt class="text-ink-2">Total dipinjam</dt><dd>{{ (int) $total }} kali</dd>
    </dl>
  </section>
</div>
@endsection
