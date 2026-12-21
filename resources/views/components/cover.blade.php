@props(['cat' => '', 'title' => '', 'size' => 'md'])
@php
    $cat = array_key_exists((string) $cat, \App\Domain\Lists::CATEGORIES) ? (string) $cat : '';
    $letter = mb_strtoupper(mb_substr(trim((string) $title), 0, 1)) ?: '?';
@endphp
<span {{ $attributes->merge(['class' => 'cover '.($size === 'sm' ? 'cover-sm' : ($size === 'lg' ? 'cover-lg' : ''))]) }} @if ($cat !== '') data-cat="{{ $cat }}" @endif aria-hidden="true"><span class="cover-letter">{{ $letter }}</span><span class="cover-code">{{ $cat }}</span></span>
