<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;

class TransitionBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return in_array($this->user()?->role, [UserRole::Customer, UserRole::Carer], true);
    }

    public function rules(): array
    {
        $reason = match ($this->route('action')) {
            'reject' => 'motivo_rechazo',
            'cancel' => 'motivo_cancelacion',
            default => null,
        };
        $rules = [];
        foreach (array_keys($this->all()) as $field) {
            $rules[$field] = ['missing'];
        }
        if ($reason !== null) {
            $rules[$reason] = ['sometimes', 'nullable', 'string', 'max:500'];
        }

        return $rules;
    }
}
