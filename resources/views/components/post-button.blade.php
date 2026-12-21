@props(['action', 'label', 'here', 'class' => '', 'icon' => null, 'confirm' => null, 'disabled' => false, 'title' => null])
<form method="post" action="{{ $action }}" class="inline" @if ($confirm) data-confirm="{{ $confirm }}" @endif>
  @csrf<input type="hidden" name="kembali" value="{{ $here }}">
  <button class="btn btn-sm {{ $class }}" @disabled($disabled) @if ($title) title="{{ $title }}" @endif>@if ($icon){{ $v->icon($icon, 15) }}@endif{{ $label }}</button>
</form>
