@props(['name', 'label', 'value' => '', 'today', 'min' => null, 'max' => null])
@php
    $id = 'date-'.$name;
    $error = $errors->first($name);
@endphp
<div class="field" data-datepicker data-today="{{ $today }}" @if ($min) data-min="{{ $min }}" @endif @if ($max) data-max="{{ $max }}" @endif>
  <label for="{{ $id }}">{{ $label }}</label>
  <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-date-value>
  <div class="relative">
    <button type="button" id="{{ $id }}" class="input date-btn" aria-haspopup="dialog" aria-expanded="false" @if ($error !== '') aria-invalid="true" @endif>
      {{ $v->icon('calendar', 16) }}<span data-date-label>{{ \App\Domain\Dates::isDate($value) ? d_long($value) : 'Pilih tanggal' }}</span>
    </button>
    <div class="cal" role="dialog" aria-label="Pilih tanggal" hidden></div>
  </div>
  @if ($error !== '')<p class="text-[13px] font-medium text-crit">{{ $error }}</p>@endif
</div>
