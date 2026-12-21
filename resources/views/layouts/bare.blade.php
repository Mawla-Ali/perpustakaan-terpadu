@php($name = $libraryName ?? '')
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<meta name="robots" content="noindex, nofollow">
<title>{{ trim($__env->yieldContent('title')) !== '' ? trim($__env->yieldContent('title')).' · ' : '' }}{{ $name !== '' ? $name : 'Sirkulasi Perpustakaan' }}</title>
<link rel="icon" href="{{ asset_v('icon.svg') }}" type="image/svg+xml">
<link rel="stylesheet" href="{{ asset_v('app.css') }}">
<script src="{{ asset_v('app.js') }}" defer></script>
</head>
<body class="bg-paper text-ink font-sans antialiased">
<main id="main" class="mx-auto grid min-h-dvh max-w-md place-items-center px-4 py-10">
  <div class="w-full">
    <div class="mb-5 flex items-center justify-center gap-2.5 text-accent">
      <span class="grid size-11 place-items-center rounded-full border-[1.5px] border-accent">{{ $v->icon('book', 22) }}</span>
      <span class="font-serif text-xl font-semibold">{{ $name !== '' ? $name : 'Perpustakaan' }}</span>
    </div>
    @yield('content')
  </div>
</main>
</body>
</html>
