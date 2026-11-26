<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Rules\LocalityBelongsToProvince;
use App\Rules\ValidPublicAge;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountProfileUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $user */
        $user = $this->user();

        return $user?->hasVerifiedEmail() === true && $user->modelProfile()->exists();
    }

    public function messages(): array
    {
        return [
            'private_phone.regex' => 'El teléfono privado debe contener solo números, sin espacios, signos ni letras.',
        ];
    }

    public function rules(): array
    {
        $rules = [
            'real_first_name' => ['required', 'string', 'max:100'],
            'real_last_name' => ['required', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'private_phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9]+$/D'],
            'slug' => ['prohibited'],
            'stage_name' => ['required', 'string', 'max:100'],
            'public_age' => ['nullable', 'integer', 'between:18,120', new ValidPublicAge($this->input('section') === 'public'
                ? $this->user()?->modelProfile?->privateDetails?->birth_date?->toDateString()
                : $this->input('birth_date'))],
            'show_age' => ['required', 'boolean'],
            'nationality' => ['required', 'string', 'max:100'],
            // Optional for backwards-compatible clients that predate US2; the
            // database default keeps legacy profiles in the available state.
            'availability_status' => ['sometimes', 'in:available,unavailable'],
            'schedule_availability' => ['sometimes', 'nullable', 'in:part_time,full_time'],
            'gender' => ['sometimes', 'nullable', 'in:female,trans'],
            'depilation' => ['sometimes', 'nullable', 'in:full,partial'],
            'rate_visibility' => ['sometimes', 'in:consult,published'],
            'rate_30min' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'rate_30min_currency' => ['sometimes', 'nullable', 'required_with:rate_30min', 'in:ARS,USD'],
            'rate_60min' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'rate_60min_currency' => ['sometimes', 'nullable', 'required_with:rate_60min', 'in:ARS,USD'],
            'province_id' => [
                'sometimes',
                'nullable',
                Rule::exists('provinces', 'id')->where('is_active', true),
            ],
            'locality_id' => [
                'sometimes',
                'nullable',
                'exists:localities,id',
                new LocalityBelongsToProvince($this->input('province_id')),
            ],
            'approximate_location_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'approximate_latitude' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'],
            'approximate_longitude' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
        ];

        $privateFields = ['real_first_name', 'real_last_name', 'birth_date', 'private_phone'];
        $section = $this->input('section');
        if ($section === 'private') {
            $rules = array_intersect_key($rules, array_flip($privateFields));
        } elseif ($section === 'public') {
            $rules = array_diff_key($rules, array_flip($privateFields));
        }

        return ['section' => ['sometimes', 'required', 'in:private,public']] + $rules;
    }
}
