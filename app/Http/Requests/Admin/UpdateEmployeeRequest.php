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
            : [UserRole::Hrd->value, UserRole::Employee->value, UserRole::Intern->value];

        return [
            'employee_code' => ['required', 'string', 'max:50', Rule::unique('users', 'employee_code')->ignore($target->id)],
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->id)],
            'password' => ['nullable', 'string', 'min:6'],
            'role' => ['required', Rule::in($allowedRoles)],
            'division' => ['required', 'string', 'max:100'],
            'default_office_id' => ['nullable', 'exists:office_locations,id'],
            'is_flexible_location' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
