@extends('layouts.app')
@section('title', $book ? 'Ubah buku' : 'Tambah buku')
@section('content')
@php
    $back = $book ? '/buku/'.rawurlencode($book['id']) : '/pengecekan';
@endphp
<a href="{{ $back }}" class="text-sm">&larr; Kembali</a>
<h1 class="mb-4 mt-2 font-serif text-2xl font-semibold">{{ $book ? 'Ubah buku' : 'Tambah buku' }}</h1>
<form method="post" action="{{ $book ? $back.'/ubah' : '/buku/baru' }}" class="card grid max-w-3xl gap-4 md:grid-cols-2" novalidate>
  @csrf
  <div class="md:col-span-2"><x-field name="title" label="Judul" :value="$values['title'] ?? ''" maxlength="200" required autofocus /></div>
  <x-field name="author" label="Pengarang" :value="$values['author'] ?? ''" maxlength="120" />
  <x-field name="publisher" label="Penerbit" :value="$values['publisher'] ?? ''" maxlength="120" />
  <div class="field">
    <label for="f-category">Kategori (kelas DDC)</label>
    <select id="f-category" name="category" class="select">
      @foreach ($categories as $code => $name)<option value="{{ $code }}" @selected($v->old($values, 'category') === (string) $code)>{{ $code.' '.$name }}</option>@endforeach
    </select>
    @error('category')<p class="text-[13px] font-medium text-crit">{{ $message }}</p>@enderror
  </div>
  <x-field name="year" label="Tahun terbit" :value="$values['year'] ?? ''" maxlength="4" inputmode="numeric" data-min="1000" data-max="2100" />
  <x-field name="copies" label="Jumlah eksemplar" :value="$values['copies'] ?? '1'" maxlength="3" inputmode="numeric" data-min="1" data-max="999" required />
  <x-field name="shelf" label="Rak" :value="$values['shelf'] ?? ''" maxlength="20" />
  @if (! $book)
    <p class="hint md:col-span-2">Kode buku (BK-0001, BK-0002, ...) dibuat otomatis setelah disimpan.</p>
  @endif
  <div class="flex gap-2 md:col-span-2"><button class="btn btn-primary">Simpan</button><a class="btn" href="{{ $back }}">Batal</a></div>
</form>
@endsection
