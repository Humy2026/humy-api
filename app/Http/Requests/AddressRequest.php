<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class AddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [UserRole::Customer, UserRole::Carer], true);
    }

    public function rules(): array
    {
        return [
            'id' => ['missing'],
            'user_id' => ['missing'],
            'profile_id' => ['missing'],
            'perfil_id' => ['missing'],
            'role' => ['missing'],
            'label' => ['sometimes', 'nullable', 'string', 'max:100'],
            'address_line_1' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'required', 'string', 'max:255'],
            'address_line_2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'neighborhood' => ['sometimes', 'nullable', 'string', 'max:255'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'type' => ['sometimes', 'required', 'string', 'max:50'],
            'is_default' => ['sometimes', 'required', 'boolean'],
        ];
    }
}
