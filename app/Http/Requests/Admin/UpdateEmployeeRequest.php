<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        /** @var User|null $target */
        $target = $this->route('user');

        if ($actor === null || $target === null || ! $actor->can('update', $target)) {
            return false;
        }

        $requestedRole = UserRole::tryFrom((string) $this->input('role'));
        if ($requestedRole !== null && ! $actor->can('assignRole', [User::class, $requestedRole])) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        $allowedRoles = $this->user()?->isAdmin()
            ? UserRole::values()
            : [UserRole::Hrd->value, UserRole::AdminFinance->value, UserRole::Employee->value, UserRole::Intern->value];

        return [
            'employee_code' => ['required', 'string', 'max:50', Rule::unique('users', 'employee_code')->ignore($target->id)],
            'nik' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+$/', Rule::unique('users', 'nik')->ignore($target->id)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s()]+$/'],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['required', Rule::in($allowedRoles)],
            'division' => ['required', 'string', 'max:100'],
            'base_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'default_office_id' => ['nullable', 'exists:office_locations,id'],
            'secondary_office_id' => ['nullable', 'exists:office_locations,id'],
            'is_flexible_location' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nik.regex' => 'NIK hanya boleh berisi angka.',
            'nik.unique' => 'NIK tersebut sudah terdaftar pada karyawan lain.',
            'phone.regex' => 'Format nomor telepon tidak valid.',
            'base_salary.numeric' => 'Gaji pokok harus berupa angka.',
            'base_salary.min' => 'Gaji pokok tidak boleh bernilai negatif.',
        ];
    }
}
