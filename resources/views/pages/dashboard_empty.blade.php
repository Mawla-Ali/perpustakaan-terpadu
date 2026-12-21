@extends('layouts.app')
@section('title', 'Pemantauan')
@section('content')
<div class="card text-center">
  <h2 class="font-serif text-xl font-semibold">Belum ada data perpustakaan</h2>
  <p class="mx-auto mt-2 max-w-md text-ink-2">Mulai dengan menambahkan buku dan anggota.</p>
  <div class="mt-5 flex flex-wrap justify-center gap-2">
    <a class="btn btn-primary" href="/buku/baru">Tambah buku</a>
    <a class="btn" href="/anggota/baru">Tambah anggota</a>
  </div>
</div>
@endsection
