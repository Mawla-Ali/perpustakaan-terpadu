<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Lists;
use Illuminate\Validation\Rule;

final class BookRequest extends StaffRequest
{
    public function rules(): array
    {
        return [
            'title' => $this->text(200, required: true),
            'author' => $this->text(120),
            'publisher' => $this->text(120),
            'shelf' => $this->text(20),
            'category' => ['required', Rule::in(array_map('strval', array_keys(Lists::CATEGORIES)))],
            'year' => ['nullable', 'integer', 'between:1000,2100'],
            'copies' => ['required', 'integer', 'between:1,999'],
        ];
    }

    public function payload(): array
    {
        return [
            'title' => $this->stringOf('title'), 'author' => $this->stringOf('author'), 'category' => $this->stringOf('category'),
            'publisher' => $this->stringOf('publisher'), 'year' => $this->stringOf('year') === '' ? null : (int) $this->stringOf('year'),
            'copies' => (int) $this->stringOf('copies'), 'shelf' => $this->stringOf('shelf'),
        ];
    }
}
