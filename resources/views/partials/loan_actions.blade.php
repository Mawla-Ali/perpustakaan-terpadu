@php
    $t = $ix->t;
    $k = \App\Domain\Rules::loanState($l, $t)['k'];
    $to = '/peminjaman/'.rawurlencode($l['id']);
@endphp
@if ($l['returnDate'] === null)
  @php($renew = \App\Domain\Rules::canRenew($ix, $l))
  <x-post-button :action="$to.'/perpanjang'" label="Perpanjang" icon="renew" :here="$here" :disabled="! $renew['ok']" :title="$renew['ok'] ? 'Perpanjang masa pinjam' : $renew['why']" />
  @if ($k === 'late')
    <a class="btn btn-sm btn-primary" href="{{ href($to.'/kembali', ['kembali' => $here]) }}">{{ $v->icon('inn', 15) }}Kembalikan</a>
  @else
    <x-post-button :action="$to.'/kembali'" label="Kembalikan" icon="inn" class="btn-primary" :here="$here" />
  @endif
@else
  @if ($l['fine'] > 0 && ! $l['finePaid'])
    <x-post-button :action="$to.'/lunas'" label="Tandai lunas" :here="$here" />
  @endif
  @if ($l['returnDate'] === $t)
    <x-post-button :action="$to.'/urungkan'" label="Urungkan" icon="undo" class="btn-ghost" confirm="Batalkan pengembalian buku ini?" :here="$here" />
  @endif
@endif
