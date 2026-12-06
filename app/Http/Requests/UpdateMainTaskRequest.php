<?php

namespace App\Http\Requests;

use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMainTaskRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'product_ids' => ['sometimes', 'array', 'min:1', 'max:1'],
            'product_ids.*' => ['integer', 'distinct', 'exists:modules,id'],
            'assigned_to_id' => ['nullable', 'integer', 'exists:users,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'start_date' => ['nullable', 'date'],
            'deadline' => ['nullable', 'date', 'after_or_equal:start_date'],
            'status' => ['sometimes', Rule::enum(WorkStatus::class)],
            'priority' => ['sometimes', Rule::enum(TaskPriority::class)],
            'assigned_by_id' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }
}
