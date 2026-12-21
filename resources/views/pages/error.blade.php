@extends('layouts.bare')
@section('title', $title)
@section('content')
<div class="card text-center">
  <p class="font-mono text-sm text-ink-3">{{ (int) $status }}</p>
  <h1 class="mt-1 font-serif text-xl font-semibold">{{ $title }}</h1>
  <p class="mt-2 text-ink-2">{{ $message }}</p>
  @if (! empty($ref))<p class="mt-2 font-mono text-[13px] text-ink-3">Kode rujukan: {{ $ref }}</p>@endif
  <div class="mt-5 flex flex-wrap justify-center gap-2">
    <a class="btn btn-primary" href="/pemantauan">Ke halaman utama</a>
  </div>
</div>
@endsection
