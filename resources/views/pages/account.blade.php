@extends('layouts.app')
@section('title', 'Ganti kata sandi')
@section('content')
<div class="mx-auto max-w-lg">
  <h1 class="font-serif text-2xl font-semibold">Ganti kata sandi</h1>
  <p class="mb-4 mt-1 text-sm text-ink-2">Setelah diganti, perangkat lain akan keluar otomatis.</p>
  <form method="post" action="/akun" class="card grid gap-4">
    @csrf
    <x-field name="current" label="Kata sandi saat ini" type="password" autocomplete="current-password" maxlength="200" required autofocus />
    <x-field name="next" label="Kata sandi baru" type="password" :hint="'Paling sedikit '.$min.' karakter. Kalimat panjang lebih kuat daripada kata rumit.'" autocomplete="new-password" :minlength="$min" maxlength="200" required />
    <x-field name="confirm" label="Ulangi kata sandi baru" type="password" autocomplete="new-password" maxlength="200" required />
    <div class="flex gap-2"><button class="btn btn-primary">Simpan</button><a class="btn" href="/pemantauan">Batal</a></div>
  </form>

  <h2 class="mt-8 font-serif text-xl font-semibold">Preferensi tampilan</h2>
  <p class="mb-3 mt-1 text-sm text-ink-2">Disimpan di peramban ini (cookie), dan berlaku untuk daftar buku, anggota, dan peminjaman.</p>
  <form method="post" action="/preferensi" class="card grid gap-4">
    @csrf
    <div class="field">
      <label for="f-baris">Baris per halaman</label>
      <select id="f-baris" name="baris" class="select">
        @foreach ($choices as $n)<option value="{{ $n }}" @selected($perPage === $n)>{{ $n }} baris</option>@endforeach
      </select>
    </div>
    <div class="flex gap-2"><button class="btn btn-primary">Simpan preferensi</button></div>
  </form>
</div>
@endsection
