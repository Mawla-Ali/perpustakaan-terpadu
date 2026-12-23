@extends('layouts.bare')
@section('title', 'Masuk')
@section('content')
<div class="card">
  <h1 class="font-serif text-xl font-semibold">Masuk</h1>
  <p class="mt-1 text-sm text-ink-2">Khusus petugas dan admin perpustakaan.</p>
  @if (! empty($error))
    <div class="flash flash-crit mt-4" role="alert">{{ $v->icon('alert', 18) }}<span>{{ $error }}</span></div>
  @elseif (session('flash'))
    <div class="flash flash-warn mt-4" role="status">{{ $v->icon('alert', 18) }}<span>{{ session('flash')[1] }}</span></div>
  @endif
  <form method="post" action="/masuk" class="mt-4 grid gap-4" autocomplete="on">
    @csrf
    <input type="hidden" name="lanjut" value="{{ $next }}">
    <div class="field">
      <label for="email">Email</label>
      <input id="email" name="email" type="email" class="input" value="{{ $email }}" autocomplete="username" maxlength="120" required autofocus>
    </div>
    <div class="field">
      <label for="password">Kata sandi</label>
      <input id="password" name="password" type="password" class="input" autocomplete="current-password" maxlength="200" required>
    </div>
    <button class="btn btn-primary btn-lg">Masuk</button>
  </form>
</div>
<p class="mt-4 text-center text-[13px] text-ink-2">Lupa kata sandi? Minta admin mengaturnya ulang.</p>
@endsection
