<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SearchCarersRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ciudad' => ['sometimes', 'required', 'string', 'max:100'],
            'tipo' => ['sometimes', 'required', Rule::in(['adultos_mayores', 'ninos', 'mascotas'])],
            'precio_min' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'precio_max' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'dia_semana' => ['sometimes', 'required', 'integer', 'between:1,7'],
            'page' => ['sometimes', 'required', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,50'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->hasAny(['precio_min', 'precio_max']) && $this->has(['precio_min', 'precio_max'])
                && (float) $this->input('precio_min') > (float) $this->input('precio_max')) {
                $validator->errors()->add('precio_max', 'El precio máximo debe ser mayor o igual al mínimo.');
            }
        }];
    }
}
