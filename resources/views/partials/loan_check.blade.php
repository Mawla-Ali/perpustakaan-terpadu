@php
    $check = $form['check'];
    $mark = ['good' => ['check', 'text-good'], 'crit' => ['alert', 'text-crit'], 'idle' => ['dot', 'text-ink-3']];
@endphp
<div id="loan-check" class="md:col-span-3">
  <ul class="grid gap-1.5" aria-live="polite">
    @foreach ($check['rows'] as $row)
      @php([$ic, $cls] = $mark[$row['k']] ?? $mark['idle'])
      <li class="flex items-start gap-2 text-sm {{ $cls }}"><span class="mt-0.5">{{ $v->icon($ic, 16) }}</span><span class="text-ink">{{ $row['text'] }}</span></li>
    @endforeach
  </ul>
  <button class="btn btn-primary btn-lg mt-4" @disabled(! $check['ok'])>{{ $v->icon('out', 17) }}Catat peminjaman</button>
</div>
