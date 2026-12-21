<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Dates;
use App\Domain\Lists;
use App\Domain\Phone;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

final class MemberRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'name' => $this->text(100, required: true),
            'type' => ['required', Rule::in(Lists::MEMBER_TYPES)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\-\s.]*$/', fn ($a, $v, $fail) => $v === null || $v === '' || Phone::normalize($v) !== null ?: $fail('Nomor telepon tidak valid. Contoh: 0812 3456 7890.')],
            'active' => ['nullable', 'in:1'],
            'joined' => ['nullable', 'string', fn ($a, $v, $fail) => $v === null || $v === '' || Dates::isDate($v) ?: $fail('Tanggal bergabung tidak valid.')],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Nomor telepon tidak valid. Contoh: 0812 3456 7890.'];
    }

    public function payload(): array
    {
        $editing = (bool) $this->route('id');
        $in = [
            'name' => $this->stringOf('name'), 'type' => $this->stringOf('type'), 'phone' => $this->stringOf('phone'),
            'active' => $editing ? $this->input('active') === '1' : true,
        ];
        if ($editing && $this->stringOf('joined') !== '') {
            $in['joined'] = $this->stringOf('joined');
        }
        return $in;
    }
}
