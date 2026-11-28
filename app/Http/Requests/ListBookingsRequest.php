<?php

namespace App\Http\Requests;

use App\BookingStatus;
use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListBookingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [UserRole::Customer, UserRole::Carer], true);
    }

    public function rules(): array
    {
        return [
            'estado' => ['sometimes', 'required', Rule::enum(BookingStatus::class)],
            'page' => ['sometimes', 'required', 'integer', 'between:1,1000000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,50'],
        ];
    }
}
