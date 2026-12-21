@php
    $t = $ix->t;
    $s = \App\Domain\Rules::loanState($l, $t);
    $tone = ['late' => 'border-l-crit', 'today' => 'border-l-warn', 'soon' => 'border-l-warn'][$s['k']] ?? 'border-l-transparent';
    $book = $ix->bookById[$l['bookId']] ?? null;
    $member = $ix->memberById[$l['memberId']] ?? null;
@endphp
<li class="row row-wide border-l-4 {{ $tone }}">
  <div class="flex min-w-0 items-start gap-3">
    @if ($book && empty($noCover))<x-cover :cat="$book['category']" :title="$book['title']" size="sm" />@endif
    <div class="min-w-0">
    @if ($book)<a class="book-title" href="/buku/{{ rawurlencode($book['id']) }}">{{ $book['title'] }}</a>@else<span class="book-title text-ink-3">(buku dihapus)</span>@endif
    <span class="sub mono">{{ $l['bookId'] }}</span>
    </div>
  </div>
  <div class="min-w-0">
    @if ($member)<a class="font-semibold text-ink no-underline hover:underline" href="/anggota/{{ rawurlencode($member['id']) }}">{{ $member['name'] }}</a>@else<span class="text-ink-3">(anggota dihapus)</span>@endif
    <span class="sub mono">{{ $l['memberId'] }}</span>
  </div>
  <div class="min-w-0 text-[13px] text-ink-2">
    <span class="block">Pinjam {{ d_short($l['loanDate']) }}</span>
    @if ($l['returnDate'] !== null)
      <span class="block">Kembali {{ d_short($l['returnDate']) }}</span>
      @if ($l['fine'] > 0)<span class="block font-semibold {{ $l['finePaid'] ? 'text-good' : 'text-crit' }}">Denda {{ rp($l['fine']) }} {{ $l['finePaid'] ? 'lunas' : 'belum dibayar' }}</span>@endif
    @else
      <span class="block">Jatuh tempo {{ d_day($l['dueDate']) }}</span>
      @if ($s['k'] === 'late')<span class="block font-semibold text-crit">Denda berjalan {{ rp(\App\Domain\Rules::fineOf($l, $t, $ix->settings['finePerDay'])) }}</span>@endif
      @if ($l['renewals'])<span class="block">Diperpanjang {{ (int) $l['renewals'] }}x</span>@endif
    @endif
  </div>
  <div class="min-w-0">{{ $v->loanPill($l, $t) }}</div>
  <div class="row-actions">@include('partials.loan_actions', ['ix' => $ix, 'l' => $l, 'here' => $here])</div>
</li>
