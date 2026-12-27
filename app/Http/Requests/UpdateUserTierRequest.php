<?php

namespace App\Http\Requests;

use App\Enums\Tier;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserTierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageUsers') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['tier' => ['required', Rule::enum(Tier::class)]];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['tier.*' => 'Choisissez une offre de la liste.'];
    }

    public function tier(): Tier
    {
        return Tier::from($this->validated('tier'));
    }
}
