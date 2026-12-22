@extends('layouts.app')
@section('content')
<section class="card">
  <div class="mb-3 flex flex-wrap items-start justify-between gap-2">
    <div><h2 class="card-title">Pengguna sistem</h2><p class="text-[13px] text-ink-2">Admin: semuanya. Petugas: pekerjaan harian, tanpa pengaturan, pengguna, dan penghapusan.</p></div>
    <a class="btn btn-primary" href="/pengguna/baru">{{ $v->icon('plus', 16) }}Tambah pengguna</a>
  </div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>Nama</th><th>Email</th><th>Peran</th><th>Status</th><th>Terakhir masuk</th><th></th></tr></thead>
      <tbody>
        @foreach ($users as $u)
          <tr>
            <td><strong>{{ $u['name'] }}</strong>@if ((int) $u['id'] === (int) auth()->id()) <span class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent">Anda</span>@endif</td>
            <td class="break-all">{{ $u['email'] }}</td>
            <td>{{ $u['role'] === 'admin' ? 'Admin' : 'Petugas' }}</td>
            <td>{{ $u['active'] ? $v->pill('good', 'Aktif', 'check') : $v->pill('neutral', 'Nonaktif', 'dot') }}</td>
            <td class="text-ink-2">{{ $u['last_login_at'] ? \App\Domain\Fmt::when((string) $u['last_login_at'], $settings['timezone'], $today) : 'Belum pernah' }}</td>
            <td class="text-right"><a class="btn btn-sm" href="/pengguna/{{ (int) $u['id'] }}/ubah">{{ $v->icon('edit', 15) }}Ubah</a></td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</section>
@endsection
