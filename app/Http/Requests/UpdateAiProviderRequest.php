<?php

namespace App\Http\Requests;

use App\Enums\AiProviderMode;
use App\Enums\FakeAiScenario;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAiProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageAiProvider') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(AiProviderMode::class)],
            'scenario' => ['required', Rule::enum(FakeAiScenario::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mode.*' => 'Choisissez le mode réel ou simulé.',
            'scenario.*' => 'Choisissez un scénario de la liste.',
        ];
    }
}
