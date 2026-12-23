@extends('layouts.app')
@section('title', 'Pengaturan')
@section('content')
<a href="/pemantauan" class="text-sm">&larr; Pemantauan</a>
<h1 class="mb-4 mt-2 font-serif text-2xl font-semibold">Pengaturan</h1>
<div class="grid max-w-3xl gap-4">
  <form method="post" action="/pengaturan" class="card grid gap-4 md:grid-cols-2" novalidate>
    @csrf
    <div class="md:col-span-2"><x-field name="name" label="Nama perpustakaan" :value="$values['name'] ?? ''" hint="Tampil di bilah atas." maxlength="60" /></div>
    <x-field name="loanDays" label="Masa pinjam (hari)" :value="$values['loanDays'] ?? ''" hint="1 sampai 90" inputmode="numeric" maxlength="2" data-min="1" data-max="90" required />
    <x-field name="finePerDay" label="Denda per hari (Rp)" :value="$values['finePerDay'] ?? ''" hint="0 berarti tanpa denda" inputmode="numeric" maxlength="7" data-min="0" data-max="1000000" required />
    <x-field name="maxLoans" label="Maksimal buku dipinjam" :value="$values['maxLoans'] ?? ''" hint="Per anggota, 1 sampai 50" inputmode="numeric" maxlength="2" data-min="1" data-max="50" required />
    <x-field name="maxRenew" label="Maksimal perpanjangan" :value="$values['maxRenew'] ?? ''" hint="0 berarti tidak boleh diperpanjang" inputmode="numeric" maxlength="2" data-min="0" data-max="20" required />
    <x-field name="holdDays" label="Pesanan ditahan (hari)" :value="$values['holdDays'] ?? ''" hint="Sejak buku siap diambil" inputmode="numeric" maxlength="2" data-min="1" data-max="14" required />
    <x-field name="maxReserve" label="Maksimal pesanan aktif" :value="$values['maxReserve'] ?? ''" hint="Per anggota" inputmode="numeric" maxlength="2" data-min="1" data-max="20" required />
    <div class="field">
      <label for="f-timezone">Zona waktu</label>
      <select id="f-timezone" name="timezone" class="select">@foreach ($zones as $zone => $label)<option value="{{ $zone }}" @selected($v->old($values, 'timezone') === $zone)>{{ $label }}</option>@endforeach</select>
      @error('timezone')<p class="text-[13px] font-medium text-crit">{{ $message }}</p>@enderror
    </div>
    <div class="flex gap-2 md:col-span-2"><button class="btn btn-primary">Simpan pengaturan</button></div>
    <p class="hint md:col-span-2">Perubahan aturan berlaku untuk peminjaman berikutnya. Denda peminjaman yang sudah dikembalikan tidak berubah.</p>
  </form>

</div>
@endsection
