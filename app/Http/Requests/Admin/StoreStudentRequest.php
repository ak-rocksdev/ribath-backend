<?php

namespace App\Http\Requests\Admin;

use App\Models\School;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return empty($this->input('guardian_user_ids'))
            || ($this->user()->can('edit-students') && $this->user()->can('view-users'));
    }

    public function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:100'],
            'birth_place' => ['nullable', 'string', 'max:100'],
            'birth_date' => ['required', 'date', 'before:today'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'program' => ['required', Rule::in(['tahfidz', 'regular'])],
            'entry_date' => ['required', 'date'],
            'class_level' => ['nullable', 'string', 'exists:class_levels,slug'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
            'guardian_user_id' => ['missing'],
            'guardian_user_ids' => ['sometimes', 'array'],
            'guardian_user_ids.*' => ['bail', 'required', 'integer', 'distinct', function (string $attribute, mixed $value, Closure $fail): void {
                $eligible = User::whereKey($value)
                    ->where('school_id', School::activeOrFail()->id)
                    ->where('is_active', true)
                    ->whereHas('roles', fn ($query) => $query->where('name', 'wali_santri'))
                    ->exists();
                if (! $eligible) {
                    $fail('Akun wali tidak tersedia.');
                }
            }],
        ];
    }
}
