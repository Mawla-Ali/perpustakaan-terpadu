@extends('layouts.app')
@section('title', $m['name'])
@section('content')
@php
    $id = rawurlencode($m['id']);
    $money = $st['unpaidSum'] + $st['running'];
@endphp
<a href="/pengecekan?tab=anggota" class="text-sm">&larr; Pengecekan</a>
<div class="mt-2 grid gap-4">
  <section class="card">
    <div class="flex flex-wrap items-start gap-4">
      <span class="avatar size-14 text-lg" aria-hidden="true">{{ \App\Domain\Fmt::initials($m['name']) }}</span>
      <div class="min-w-0 flex-1">
        <h1 class="font-serif text-2xl font-semibold">{{ $m['name'] }}</h1>
        <p class="text-sm text-ink-2"><span class="mono">{{ $m['id'] }}</span> · {{ $m['type'] ?: 'Umum' }} · bergabung {{ d_full($m['joined']) }}</p>
        <div class="mt-2">{{ $v->standingPill($st) }}</div>
      </div>
    </div>
    <dl class="mt-4 grid grid-cols-2 gap-3 text-sm md:grid-cols-4">
      <div><dt class="text-ink-2">Sedang dipinjam</dt><dd class="font-serif text-xl font-semibold">{{ count($st['act']) }} <span class="text-sm font-normal text-ink-2">dari {{ (int) $ix->settings['maxLoans'] }}</span></dd></div>
      <div><dt class="text-ink-2">Terlambat</dt><dd class="font-serif text-xl font-semibold {{ $st['late'] ? 'text-crit' : '' }}">{{ count($st['late']) }}</dd></div>
      <div><dt class="text-ink-2">Denda</dt><dd class="font-serif text-xl font-semibold {{ $money ? 'text-crit' : '' }}">{{ rp($money) }}</dd></div>
      <div><dt class="text-ink-2">Telepon</dt><dd>{{ $m['phone'] !== '' ? $m['phone'] : '-' }}</dd></div>
    </dl>
    <div class="mt-4 flex flex-wrap gap-2">
      @if (! $st['block'])<a class="btn btn-primary" href="{{ href('/peminjaman', ['anggota' => $m['id']]) }}">{{ $v->icon('out', 16) }}Pinjamkan buku</a>@endif
      <a class="btn" href="/anggota/{{ $id }}/ubah">{{ $v->icon('edit', 16) }}Ubah</a>
      @if ($isAdmin)
        <form method="post" action="/anggota/{{ $id }}/hapus" data-confirm="Hapus anggota ini? Anggota yang pernah meminjam tidak bisa dihapus; nonaktifkan saja.">@csrf<button class="btn btn-danger">Hapus</button></form>
      @endif
    </div>
  </section>

  <section class="card">
    <h2 class="card-title mb-2">Sedang dipinjam</h2>
    @if ($loans)
      <ul class="list">@foreach ($loans as $l)@include('partials.loan_row', ['ix' => $ix, 'l' => $l, 'here' => $here])@endforeach</ul>
    @else
      <p class="hint">Tidak ada buku yang sedang dipinjam.</p>
    @endif
  </section>

  @if ($reservations)
    <section class="card">
      <h2 class="card-title mb-2">Pesanan aktif</h2>
      <ul class="list">@foreach ($reservations as $rv)@include('partials.res_row', ['ix' => $ix, 'r' => $rv, 'here' => $here])@endforeach</ul>
    </section>
  @endif

  <section class="card">
    <h2 class="card-title mb-2">Riwayat terakhir</h2>
    @if ($history)
      <ul class="list">@foreach ($history as $l)@include('partials.loan_row', ['ix' => $ix, 'l' => $l, 'here' => $here])@endforeach</ul>
    @else
      <p class="hint">Belum ada riwayat.</p>
    @endif
  </section>
</div>
@endsection
