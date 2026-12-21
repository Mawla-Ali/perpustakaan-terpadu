<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\User;
use App\Support\PasswordPolicy;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

final class UserRequest extends StaffRequest
{
    public function rules(): array
    {
        $rules = [
            'name' => $this->text(80, required: true),
            'role' => ['required', Rule::in(['admin', 'petugas'])],
            'active' => ['nullable', 'in:1'],
            'password' => ['nullable', 'string'],
        ];
        if (! $this->route('id')) {
            $rules['email'] = ['required', 'string', 'max:120', 'email:strict'];
            $rules['password'] = ['required', 'string'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['password.required' => 'Isi kata sandi.', 'email.email' => 'Email tidak valid.'];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $plain = (string) $this->input('password');
            if ($plain === '' || $v->errors()->has('password')) {
                return;
            }
            $email = $this->route('id') ? (string) User::query()->whereKey($this->route('id'))->value('email') : mb_strtolower(trim((string) $this->input('email')));
            if ($problem = PasswordPolicy::problem($plain, $email, trim((string) $this->input('name')))) {
                $v->errors()->add('password', $problem);
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }
}
