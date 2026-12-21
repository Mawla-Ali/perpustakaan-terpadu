@php
    $t = $ix->t;
    $k = \App\Domain\Rules::resState($r, $t)['k'];
    $m = $ix->memberById[$r['memberId']] ?? null;
    $b = $ix->bookById[$r['bookId']] ?? null;
    $to = '/pesanan/'.rawurlencode($r['id']);
@endphp
@if ($k === 'ready')
  <a class="btn btn-sm btn-primary" href="{{ href('/peminjaman', ['anggota' => $r['memberId'], 'buku' => $r['bookId']]) }}">{{ $v->icon('out', 15) }}Pinjamkan</a>
@elseif ($k === 'wait' && $m && $b && \App\Domain\Rules::ownsHold($ix, $m, $b))
  <x-post-button :action="$to.'/siap'" label="Siap diambil" icon="check" class="btn-primary" :here="$here" />
@endif
@if ($k === 'expired')
  <x-post-button :action="$to.'/tutup'" label="Tutup pesanan" :here="$here" />
@else
  <x-post-button :action="$to.'/batal'" label="Batalkan" class="btn-ghost" confirm="Batalkan pesanan ini?" :here="$here" />
@endif
