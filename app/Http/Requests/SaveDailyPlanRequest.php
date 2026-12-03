<?php

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDailyPlanRequest extends FormRequest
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
        // Saving without sending to Telegram (e.g. removing a task) may leave the plan empty.
        $itemRules = $this->boolean('save_only') ? ['present', 'array', 'max:200'] : ['required', 'array', 'min:1', 'max:200'];

        return [
            'save_only' => ['sometimes', 'boolean'],
            'items' => $itemRules,
            'items.*.task_id' => ['required', 'integer', 'distinct', Rule::exists('project_tasks', 'id')],
            'items.*.user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('status', EmployeeStatus::Active->value)],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one task to the plan.',
            'items.min' => 'Add at least one task to the plan.',
            'items.*.task_id.distinct' => 'A task can only be in the plan once.',
            'items.*.task_id.exists' => 'One of the tasks no longer exists. Reload the page and try again.',
            'items.*.user_id.exists' => 'Choose an active employee.',
        ];
    }
}
