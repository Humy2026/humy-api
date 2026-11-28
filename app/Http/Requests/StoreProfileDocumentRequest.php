<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProfileDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Carer;
    }

    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::in(['dni_frontal', 'dni_trasera', 'certificado'])],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'extensions:pdf,jpg,jpeg,png', 'max:5120'],
            'id' => ['missing'], 'user_id' => ['missing'], 'profile_id' => ['missing'],
            'perfil_id' => ['missing'], 'role' => ['missing'], 'path' => ['missing'],
            'disk' => ['missing'], 'mime_type' => ['missing'], 'size' => ['missing'],
            'original_name' => ['missing'],
        ];
    }
}
