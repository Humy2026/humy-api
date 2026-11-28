<?php

namespace App\Http\Requests;

class TokenRequest extends LoginRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'device_name' => ['required', 'string', 'max:255'],
        ]);
    }
}
