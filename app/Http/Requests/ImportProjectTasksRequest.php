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
                'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel,application/x-ole-storage,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'extensions:csv,xls,xlsx',
                'max:2048',
            ],
            'main_task_id' => ['nullable', 'integer', Rule::exists('main_tasks', 'id')->where('module_id', $this->route('module')?->id)],
            'rows' => ['required_without:file', 'prohibits:file', 'array', 'min:1', 'max:500'],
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
            'file.required' => 'Choose a CSV, XLS, or XLSX task list to import.',
            'file.mimetypes' => 'Upload a CSV, XLS, or XLSX task list.',
            'file.extensions' => 'The file must use a .csv, .xls, or .xlsx extension.',
            'file.max' => 'Task list files may not be larger than 2 MB.',
            'rows.required_without' => 'Add at least one task row to import.',
            'rows.max' => 'A task import may contain no more than 500 rows.',
        ];
    }
}
