<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

abstract class StaffRequest extends FormRequest
{
    protected const NO_CONTROL = 'regex:/^[^\x00-\x1f\x7f]*$/u';

    public function authorize(): bool
    {
        return true;
    }

    protected function getRedirectUrl(): string
    {
        return '/'.ltrim($this->path(), '/');
    }

    protected function text(int $max, bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.$max, self::NO_CONTROL];
    }

    public function stringOf(string $key): string
    {
        $v = $this->validated($key);

        return is_string($v) || is_int($v) ? (string) $v : '';
    }
}
