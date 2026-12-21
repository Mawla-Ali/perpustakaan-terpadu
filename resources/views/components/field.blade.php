@props(['name', 'label', 'type' => 'text', 'value' => '', 'hint' => null])
@php
    $id = 'f-'.$name;
    $error = $errors->first($name);
    $current = $type === 'password' ? '' : $v->old([$name => $value], $name);
    $describedBy = $error !== '' || $hint ? $id.'-msg' : null;
@endphp
<div class="field">
  <label for="{{ $id }}">{{ $label }}</label>
  <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}" value="{{ $current }}" class="input"
    @if ($error !== '') aria-invalid="true" @endif @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif {{ $attributes }}>
  @if ($error !== '')
    <p id="{{ $id }}-msg" class="text-[13px] font-medium text-crit">{{ $error }}</p>
  @elseif ($hint)
    <p id="{{ $id }}-msg" class="hint">{{ $hint }}</p>
  @endif
</div>
