<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Enums\ModelBodyType;
use Illuminate\Validation\Rule;
use Illuminate\Foundation\Http\FormRequest;

class ModelProfilePhysicalRevisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user?->hasVerifiedEmail() === true && $user->modelProfile()->exists();
    }

    protected function prepareForValidation(): void
    {
        // Accept the existing combined format from older clients as well.
        if (! $this->hasAny(['bust_cm', 'waist_cm', 'hips_cm'])) {
            $value = $this->input('measurements');
            $this->merge(\App\Support\BodyMeasurements::parse(is_string($value) ? $value : null) ?? []);
        }
    }

    public function revisionData(): array
    {
        $data = $this->safe()->except(['bust_cm', 'waist_cm', 'hips_cm']);
        $data['measurements'] = implode('-', [
            $this->integer('bust_cm'), $this->integer('waist_cm'), $this->integer('hips_cm'),
        ]);

        return $data;
    }

    public function attributes(): array
    {
        return ['bust_cm' => 'busto', 'waist_cm' => 'cintura', 'hips_cm' => 'cadera'];
    }

    public function messages(): array
    {
        return ['body_type.enum' => 'Seleccioná un tipo de cuerpo de la lista.'];
    }

    public function rules(): array
    {
        return [
            'height_cm' => ['required', 'integer', 'between:80,250'],
            'weight_kg' => ['required', 'numeric', 'between:20,400'],
            'bust_cm' => ['required', 'integer', 'between:1,300'],
            'waist_cm' => ['required', 'integer', 'between:1,300'],
            'hips_cm' => ['required', 'integer', 'between:1,300'],
            'eye_color' => ['required', 'string', 'max:50'],
            'hair_color' => ['nullable', 'string', 'max:50'],
            'skin_color' => ['nullable', 'string', 'max:50'],
            'body_type' => ['nullable', Rule::enum(ModelBodyType::class)],
        ];
    }
}
