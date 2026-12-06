<?php

namespace App\Http\Requests;

use App\Enums\WorkStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreModuleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'is_default' => ['sometimes', 'boolean'],
            'customer_name' => ['required', 'string', 'max:255'],
            'manager_name' => ['required', 'string', 'max:255'],
            'status' => ['sometimes', Rule::enum(WorkStatus::class)],
            'team_members' => ['sometimes', 'array'],
            'team_members.*' => ['string', 'max:255', 'distinct'],
            'start_date' => ['nullable', 'date'],
            'deadline' => [
                'required',
                'date',
                $this->filled('start_date') ? 'after_or_equal:start_date' : 'after_or_equal:today',
            ],
        ];
    }
}
