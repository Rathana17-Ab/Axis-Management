<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ImportProjectTasksRequest extends FormRequest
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
            'file' => [
                'required_without:rows',
                'prohibits:rows',
                'file',
                'extensions:csv,txt,tsv,xls,xlsx,ods',
                'max:10240',
            ],
            'main_task_id' => [Rule::requiredIf(! $this->routeIs('*.import.preview')), 'nullable', 'integer', Rule::exists('main_tasks', 'id')->where('module_id', $this->route('module')?->id)],
            'rows' => ['required_without:file', 'prohibits:file', 'array', 'min:1', 'max:5000'],
            'rows.*' => ['required', 'array'],
        ];
    }

    /**
     * Get custom messages for import upload validation.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'main_task_id.required' => 'Choose the main task these tasks belong to.',
            'main_task_id.exists' => 'Choose a main task of this product.',
            'file.required' => 'Choose a CSV, Excel, or text task list to import.',
            'file.extensions' => 'Upload a .csv, .tsv, .txt, .xls, .xlsx, or .ods task list.',
            'file.max' => 'Task list files may not be larger than 10 MB.',
            'rows.required_without' => 'Add at least one task row to import.',
            'rows.max' => 'A task import may contain no more than 5,000 rows.',
        ];
    }
}
