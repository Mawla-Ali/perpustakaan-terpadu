@props(['name', 'source', 'label', 'picked' => null, 'placeholder' => '', 'autofocus' => false])
@php
    $isBook = $source === 'buku';
    $id = 'combo-'.$name;
    $title = $picked ? ($isBook ? $picked['title'] : $picked['name']) : '';
    $sub = $picked ? ($isBook ? (($picked['author'] ?? '') !== '' ? $picked['author'].' · ' : '').$picked['id'] : $picked['id'].' · '.($picked['type'] ?: 'Umum')) : '';
@endphp
<div {{ $attributes->class(['field']) }} data-combo data-source="{{ $source }}">
  <label for="{{ $id }}">{{ $label }}</label>
  <input type="hidden" name="{{ $name }}" value="{{ $picked['id'] ?? '' }}" data-combo-value>
  <div class="picked" data-combo-picked @if (! $picked) hidden @endif>
    <div class="combo-main"><strong class="combo-title" data-combo-title>{{ $title }}</strong><span class="combo-sub" data-combo-sub>{{ $sub }}</span></div>
    <button type="button" class="btn btn-sm btn-ghost" data-combo-clear>Ganti</button>
  </div>
  <div class="combo" data-combo-search @if ($picked) hidden @endif>
    <input id="{{ $id }}" type="text" class="input" role="combobox" aria-expanded="false" aria-controls="{{ $id }}-list" aria-autocomplete="list" autocomplete="off" maxlength="60" placeholder="{{ $placeholder }}" @if ($autofocus) autofocus @endif>
    <ul id="{{ $id }}-list" class="combo-list" role="listbox" aria-label="{{ $label }}" hidden></ul>
    <p class="hint mt-1" role="status" aria-live="polite" data-combo-msg></p>
  </div>
</div>
