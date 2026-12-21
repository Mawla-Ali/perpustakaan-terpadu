@extends('layouts.app')
@section('title', 'Kembalikan buku')
@section('content')
@php($action = '/peminjaman/'.rawurlencode($loan['id']).'/kembali')
<div class="mx-auto max-w-lg">
  <a href="{{ $back }}" class="text-sm">&larr; Kembali</a>
  <h1 class="mt-2 font-serif text-2xl font-semibold">Kembalikan buku</h1>
  <div class="card mt-4 grid gap-4">
    <div>
      <p class="book-title">{{ \App\Domain\Rules::bookTitle($ix, $loan['bookId']) }}</p>
      <p class="text-sm text-ink-2">{{ \App\Domain\Rules::memberName($ix, $loan['memberId']) }} · jatuh tempo {{ d_day($loan['dueDate']) }}</p>
    </div>
    @if ($fine > 0)
      <div class="flash flash-warn">{{ $v->icon('alert', 18) }}<span>Terlambat <strong>{{ (int) $late }} hari</strong>. Denda <strong>{{ rp($fine) }}</strong> ({{ rp($ix->settings['finePerDay']) }} per hari). Apakah denda sudah dibayar sekarang?</span></div>
      <form method="post" action="{{ $action }}" class="flex flex-wrap gap-2">
        @csrf<input type="hidden" name="kembali" value="{{ $back }}">
        <button class="btn btn-primary" name="denda" value="lunas">Sudah dibayar</button>
        <button class="btn" name="denda" value="belum">Belum dibayar</button>
      </form>
      <p class="hint">Denda yang belum dibayar membuat anggota tidak bisa meminjam lagi sampai dilunasi.</p>
    @else
      <form method="post" action="{{ $action }}">@csrf<input type="hidden" name="kembali" value="{{ $back }}"><button class="btn btn-primary">Catat pengembalian</button></form>
    @endif
  </div>
</div>
@endsection
