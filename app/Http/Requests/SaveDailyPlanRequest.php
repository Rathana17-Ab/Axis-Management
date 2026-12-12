<?php

namespace App\Http\Requests;

use App\Enums\EmployeePosition;
use App\Enums\EmployeeStatus;
use App\Models\DailyPlan;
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
            'scope' => ['sometimes', 'in:all,plans,report'],
            // A message edited in the preview, posted as typed instead of the generated one.
            'message' => ['nullable', 'string', 'max:'.DailyPlan::TELEGRAM_MESSAGE_LIMIT],
            'items' => $itemRules,
            // Every item is a plan that lives only in the Daily Plan.
            'items.*.product_id' => ['nullable', 'integer', Rule::exists('modules', 'id')],
            'items.*.user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('status', EmployeeStatus::Active->value)],
            'items.*.title' => ['required', 'string', 'max:255'],
            'items.*.description' => ['nullable', 'string', 'max:10000'],
            'items.*.telegram_message' => ['nullable', 'string', 'max:2000'],
            'items.*.assigned_by_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('position', EmployeePosition::Leader->value)->where('status', EmployeeStatus::Active->value)],
            'items.*.start_date' => ['nullable', 'date'],
            'items.*.deadline' => ['nullable', 'date'],
            // Real tasks added to the plan, linked by id.
            'items.*.tasks' => ['nullable', 'array', 'max:50'],
            'items.*.tasks.*.id' => ['required', 'integer', 'distinct', Rule::exists('project_tasks', 'id')],
            'items.*.tasks.*.sub_tasks' => ['nullable', 'array', 'max:50'],
            'items.*.tasks.*.sub_tasks.*' => ['nullable', 'string', 'max:500'],
            'items.*.est_hours' => ['nullable', 'numeric', 'min:0', 'max:999999'],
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
            'items.required' => 'Add at least one plan.',
            'items.min' => 'Add at least one plan.',
            'items.*.user_id.exists' => 'Choose an active employee.',
        ];
    }
}
