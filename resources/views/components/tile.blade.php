@props(['tone', 'label', 'value', 'sub', 'money' => false, 'icon' => null])
<div class="tile tile-{{ $tone }}">
  <div class="flex items-center justify-between gap-2 text-[13px] font-medium text-ink-2"><span>{{ $label }}</span>@if ($icon)<span class="tile-icon" aria-hidden="true">{{ $v->icon($icon, 16) }}</span>@endif</div>
  <div class="font-serif font-semibold leading-tight tracking-tight {{ $money ? 'pt-1.5 text-[25px]' : 'text-[34px]' }} {{ $tone === 'crit' ? 'text-crit' : '' }}">{{ $value }}</div>
  <div class="text-[12.5px] text-ink-2">{{ $sub }}</div>
</div>
