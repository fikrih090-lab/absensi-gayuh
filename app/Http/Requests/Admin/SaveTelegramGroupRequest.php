<?php

namespace App\Http\Requests\Admin;

use App\Models\TelegramGroup;
use App\Models\TelegramGroupDivision;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class SaveTelegramGroupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isManagement() ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'telegram_chat_id' => ['required', 'string', 'max:64', 'regex:/^(-?[0-9]+|@[A-Za-z0-9_]{5,})$/'],
            'telegram_message_thread_id' => ['nullable', 'string', 'max:32', 'regex:/^[0-9]+$/'],
            'is_active' => ['nullable', 'boolean'],
            'divisions' => ['required', 'array', 'min:1'],
            'divisions.*' => ['required', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama atau label grup Telegram wajib diisi.',
            'telegram_chat_id.required' => 'Chat ID grup Telegram wajib diisi.',
            'telegram_chat_id.regex' => 'Format Chat ID Telegram tidak valid (gunakan angka seperti -1001234567890 atau @username).',
            'telegram_message_thread_id.regex' => 'Topic / Thread ID harus berupa angka.',
            'divisions.required' => 'Pilih minimal satu divisi yang terhubung ke grup Telegram ini.',
            'divisions.min' => 'Pilih minimal satu divisi yang terhubung ke grup Telegram ini.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $rawDivisions = $this->input('divisions');

                if (! is_array($rawDivisions) || $rawDivisions === []) {
                    return;
                }

                $keys = collect($rawDivisions)
                    ->map(fn ($value): string => Str::lower(trim((string) $value)))
                    ->filter(fn (string $key): bool => $key !== '')
                    ->unique()
                    ->values()
                    ->all();

                if ($keys === []) {
                    $validator->errors()->add('divisions', 'Pilih minimal satu divisi yang valid.');

                    return;
                }

                /** @var TelegramGroup|null $currentGroup */
                $currentGroup = $this->route('telegramGroup');

                $conflicts = TelegramGroupDivision::query()
                    ->with('group:id,name')
                    ->whereIn('division_key', $keys)
                    ->when(
                        $currentGroup !== null,
                        fn ($query) => $query->where('telegram_group_id', '!=', $currentGroup->id)
                    )
                    ->get();

                if ($conflicts->isEmpty()) {
                    return;
                }

                $details = $conflicts
                    ->map(fn (TelegramGroupDivision $item): string => "{$item->division} (grup: {$item->group?->name})")
                    ->implode(', ');

                $validator->errors()->add(
                    'divisions',
                    "Divisi berikut sudah terhubung pada grup Telegram lain: {$details}. Lepas dari grup sebelumnya terlebih dahulu agar routing tidak ganda."
                );
            },
        ];
    }
}
