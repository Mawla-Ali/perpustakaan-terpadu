@extends('layouts.app')
@section('title', $member ? 'Ubah anggota' : 'Tambah anggota')
@section('content')
@php
    $back = $member ? '/anggota/'.rawurlencode($member['id']) : '/pengecekan?tab=anggota';
@endphp
<a href="{{ $back }}" class="text-sm">&larr; Kembali</a>
<h1 class="mb-4 mt-2 font-serif text-2xl font-semibold">{{ $member ? 'Ubah anggota' : 'Tambah anggota' }}</h1>
<form method="post" action="{{ $member ? '/anggota/'.rawurlencode($member['id']).'/ubah' : '/anggota/baru' }}" class="card grid max-w-2xl gap-4 md:grid-cols-2" novalidate>
  @csrf
  <div class="md:col-span-2"><x-field name="name" label="Nama" :value="$values['name'] ?? ''" maxlength="100" required autofocus autocomplete="off" /></div>
  <div class="field">
    <label for="f-type">Jenis anggota</label>
    <select id="f-type" name="type" class="select">@foreach ($types as $tp)<option @selected($v->old($values, 'type') === $tp)>{{ $tp }}</option>@endforeach</select>
    @error('type')<p class="text-[13px] font-medium text-crit">{{ $message }}</p>@enderror
  </div>
  <x-field name="phone" label="Nomor telepon" type="tel" :value="$values['phone'] ?? ''" hint="Contoh: 0812 3456 7890" maxlength="30" autocomplete="off" />
  @if ($member)
    <x-date name="joined" label="Tanggal bergabung" :value="$v->old($values, 'joined')" :today="$today" :max="$today" />
    <label class="check self-end"><input type="checkbox" name="active" value="1" @checked($v->old($values, 'active') !== '')>Keanggotaan aktif</label>
  @else
    <p class="hint md:col-span-2">Nomor anggota (AGT-0001, AGT-0002, ...) dibuat otomatis setelah disimpan.</p>
  @endif
  <div class="flex gap-2 md:col-span-2"><button class="btn btn-primary">Simpan</button><a class="btn" href="{{ $back }}">Batal</a></div>
</form>
@endsection
