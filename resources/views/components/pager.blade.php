@props(['pg', 'base', 'query' => []])
@if (($pg['pages'] ?? 1) > 1)
  @php($link = static fn (int $n): string => href($base, $query + ['hal' => $n > 1 ? $n : null]))
  <nav class="mt-4 flex items-center justify-between gap-3 text-sm" aria-label="Halaman">
    @if ($pg['page'] > 1)<a class="btn btn-sm" href="{{ $link($pg['page'] - 1) }}" rel="prev">Sebelumnya</a>@else<span></span>@endif
    <span class="text-ink-2">Halaman {{ (int) $pg['page'] }} dari {{ (int) $pg['pages'] }} · {{ (int) $pg['total'] }} data</span>
    @if ($pg['page'] < $pg['pages'])<a class="btn btn-sm" href="{{ $link($pg['page'] + 1) }}" rel="next">Berikutnya</a>@else<span></span>@endif
  </nav>
@endif
