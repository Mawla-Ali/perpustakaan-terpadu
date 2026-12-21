@php
    $t = $ix->t;
    $k = \App\Domain\Rules::resState($r, $t)['k'];
    $tone = ['ready' => 'border-l-good', 'expired' => 'border-l-crit'][$k] ?? 'border-l-transparent';
    $book = $ix->bookById[$r['bookId']] ?? null;
    $member = $ix->memberById[$r['memberId']] ?? null;
@endphp
<li class="row row-wide border-l-4 {{ $tone }}">
  <div class="flex min-w-0 items-start gap-3">
    @if ($book)<x-cover :cat="$book['category']" :title="$book['title']" size="sm" />@endif
    <div class="min-w-0">
    @if ($book)<a class="book-title" href="/buku/{{ rawurlencode($book['id']) }}">{{ $book['title'] }}</a>@else<span class="book-title text-ink-3">(buku dihapus)</span>@endif
    <span class="sub mono">{{ $r['bookId'] }}</span>
    </div>
  </div>
  <div class="min-w-0">
    @if ($member)<a class="font-semibold text-ink no-underline hover:underline" href="/anggota/{{ rawurlencode($member['id']) }}">{{ $member['name'] }}</a>@else<span class="text-ink-3">(anggota dihapus)</span>@endif
    <span class="sub mono">{{ $r['memberId'] }}</span>
  </div>
  <div class="min-w-0 text-[13px] text-ink-2">@if (! empty($r['createdAt']))Dipesan {{ d_short(\App\Domain\Dates::dateOf($r['createdAt'])) }}@endif</div>
  <div class="min-w-0">{{ $v->resPill($r, $t) }}@if ($k === 'ready')<span class="sub mt-0.5 pl-1">sampai {{ d_day($r['holdUntil']) }}</span>@endif</div>
  <div class="row-actions">@include('partials.res_actions', ['ix' => $ix, 'r' => $r, 'here' => $here])</div>
</li>
