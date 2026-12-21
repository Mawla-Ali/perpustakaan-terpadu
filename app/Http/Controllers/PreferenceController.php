<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Prefs;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PreferenceController extends Controller
{
    public function save(Request $r): RedirectResponse
    {
        $n = $this->field($r, 'baris');
        if ($n === null || ! ctype_digit($n) || ! in_array((int) $n, Prefs::CHOICES, true)) {
            return $this->go('/akun', 'crit', 'Pilihan tidak dikenal. Pilih salah satu: '.implode(', ', Prefs::CHOICES).' baris.');
        }

        return $this->go('/akun', 'ok', 'Preferensi disimpan: '.(int) $n.' baris per halaman.')->withCookie(Prefs::cookie((int) $n));
    }
}
