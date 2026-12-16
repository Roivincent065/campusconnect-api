<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StudentRequest extends FormRequest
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
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $studentParam = $this->route('student');
        $studentId = is_object($studentParam) ? $studentParam->id : $studentParam;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('students', 'email')->ignore($studentId),
            ],
            'course' => ['required', 'string', 'max:100'],
            'year_level' => ['required', 'integer', 'min:1', 'max:5'],
            'student_number' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('students', 'student_number')->ignore($studentId),
            ],
        ];
    }

    /**
     * Get custom validation error messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'The student name is required.',
            'email.required' => 'The email address is required.',
            'email.email' => 'Please provide a valid email address.',
            'email.unique' => 'This email address is already registered to another student.',
            'course.required' => 'The course is required.',
            'course.max' => 'The course name may not exceed 100 characters.',
            'year_level.required' => 'The year level is required.',
            'year_level.integer' => 'The year level must be a valid number.',
            'year_level.min' => 'The year level must be at least 1.',
            'year_level.max' => 'The year level may not be greater than 5.',
            'student_number.unique' => 'This student number is already in use.',
            'student_number.max' => 'The student number may not exceed 50 characters.',
        ];
    }
}
