@extends('layouts.app')
@section('title', $u ? 'Ubah pengguna' : 'Tambah pengguna')
@section('content')
<a href="/pengguna" class="text-sm">&larr; Pengguna</a>
<h1 class="mb-4 mt-2 font-serif text-2xl font-semibold">{{ $u ? 'Ubah pengguna' : 'Tambah pengguna' }}</h1>
<form method="post" action="{{ $u ? '/pengguna/'.(int) $u['id'].'/ubah' : '/pengguna/baru' }}" class="card grid max-w-xl gap-4" novalidate autocomplete="off">
  @csrf
  <x-field name="name" label="Nama" :value="$values['name'] ?? ''" maxlength="80" required autofocus />
  <x-field name="email" label="Email" type="email" :value="$values['email'] ?? ''" :hint="$u ? 'Email tidak bisa diubah.' : null" maxlength="120" :readonly="(bool) $u" :required="! $u" />
  <x-field name="password" type="password" :label="$u ? 'Kata sandi baru (opsional)' : 'Kata sandi awal'"
    :hint="$u ? 'Kosongkan jika tidak diganti. Mengganti kata sandi mengeluarkan pengguna dari semua perangkat.' : 'Paling sedikit '.$min.' karakter. Sampaikan langsung, dan minta diganti setelah masuk.'"
    maxlength="200" minlength="{{ $min }}" autocomplete="new-password" :required="! $u" />
  <div class="grid gap-4 sm:grid-cols-2">
    @php($role = $v->old($values, 'role'))
    <div class="field">
      <label for="f-role">Peran</label>
      <select id="f-role" name="role" class="select" @disabled($self)>
        <option value="petugas" @selected($role === 'petugas')>Petugas</option>
        <option value="admin" @selected($role === 'admin')>Admin</option>
      </select>
      @if ($self)<input type="hidden" name="role" value="{{ $u['role'] }}">@endif
      @error('role')<p class="text-[13px] font-medium text-crit">{{ $message }}</p>@enderror
    </div>
    @if ($u)
      <label class="check self-end"><input type="checkbox" name="active" value="1" @checked($v->old($values, 'active') !== '') @disabled($self)>Akun aktif</label>
      @if ($self)<input type="hidden" name="active" value="1">@endif
    @endif
  </div>
  @if ($self)<p class="hint">Akun Anda sendiri tidak bisa diturunkan atau dinonaktifkan.</p>@endif
  <div class="flex gap-2"><button class="btn btn-primary">Simpan</button><a class="btn" href="/pengguna">Batal</a></div>
</form>
@if ($u && ! $self && ! $u['active'])
  <form method="post" action="/pengguna/{{ (int) $u['id'] }}/hapus" class="mt-4" data-confirm="Hapus akun ini selamanya? Jejak audit tetap tersimpan.">@csrf
    <p class="hint mb-2">Akun ini nonaktif, jadi boleh dihapus.</p>
    <button class="btn btn-danger">Hapus pengguna</button>
  </form>
@elseif ($u && ! $self)
  <p class="hint mt-4 max-w-xl">Untuk menghapus akun ini, nonaktifkan dulu (hapus centang Akun aktif), simpan, lalu buka halaman ini lagi.</p>
@endif
@endsection
