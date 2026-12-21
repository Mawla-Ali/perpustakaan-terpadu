<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

final class SettingsRequest extends StaffRequest
{
    public const ZONES = ['Asia/Jakarta' => 'WIB (Jakarta)', 'Asia/Makassar' => 'WITA (Makassar)', 'Asia/Jayapura' => 'WIT (Jayapura)'];

    public function rules(): array
    {
        return [
            'name' => $this->text(60),
            'loanDays' => ['required', 'integer', 'between:1,90'],
            'finePerDay' => ['required', 'integer', 'between:0,1000000'],
            'maxLoans' => ['required', 'integer', 'between:1,50'],
            'maxRenew' => ['required', 'integer', 'between:0,20'],
            'holdDays' => ['required', 'integer', 'between:1,14'],
            'maxReserve' => ['required', 'integer', 'between:1,20'],
            'timezone' => ['required', Rule::in(array_keys(self::ZONES))],
        ];
    }

    public function payload(): array
    {
        $v = $this->validated();

        return [
            'name' => (string) ($v['name'] ?? ''), 'loanDays' => (int) $v['loanDays'], 'finePerDay' => (int) $v['finePerDay'], 'maxLoans' => (int) $v['maxLoans'],
            'maxRenew' => (int) $v['maxRenew'], 'holdDays' => (int) $v['holdDays'], 'maxReserve' => (int) $v['maxReserve'], 'timezone' => (string) $v['timezone'],
        ];
    }
}
