<?php

namespace App\Http\Requests\Admin;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $actor = $this->user();
        if ($actor === null || ! $actor->can('create', User::class)) {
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
        $allowedRoles = $this->user()?->isAdmin()
            ? UserRole::values()
            : [UserRole::Hrd->value, UserRole::Employee->value, UserRole::Intern->value];

        return [
            'employee_code' => ['required', 'string', 'max:50', 'unique:users,employee_code'],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6'],
            'role' => ['required', Rule::in($allowedRoles)],
            'division' => ['required', 'string', 'max:100'],
            'default_office_id' => ['nullable', 'exists:office_locations,id'],
            'is_flexible_location' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
