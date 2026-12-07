<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveTelegramGroupRequest;
use App\Models\TelegramGroup;
use App\Models\User;
use App\Services\TelegramNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TelegramSettingController extends Controller
{
    public function __construct(
        private readonly TelegramNotificationService $telegramService,
    ) {}

    public function index(): View
    {
        $groups = TelegramGroup::query()
            ->with('divisions')
            ->orderBy('name')
            ->get();

        $userDivisionCounts = User::query()
            ->select('division', DB::raw('COUNT(*) as total_users'))
            ->whereNotNull('division')
            ->where('division', '!=', '')
            ->groupBy('division')
            ->get();

        $assignments = [];
        foreach ($groups as $group) {
            foreach ($group->divisions as $mapped) {
                $assignments[$mapped->division_key] = [
                    'group_id' => $group->id,
                    'group_name' => $group->name,
                    'is_active' => $group->is_active,
                ];
            }
        }

        $divisionsByKey = [];
        foreach ($userDivisionCounts as $item) {
            $name = trim((string) $item->division);
            if ($name === '') {
                continue;
            }
            $key = Str::lower($name);
            $divisionsByKey[$key] = [
                'name' => $name,
                'key' => $key,
                'employee_count' => (int) $item->total_users,
                'assigned_group_id' => $assignments[$key]['group_id'] ?? null,
                'assigned_group_name' => $assignments[$key]['group_name'] ?? null,
            ];
        }

        // Preserve any previously mapped division even if it currently has 0 employee rows.
        foreach ($groups as $group) {
            foreach ($group->divisions as $mapped) {
                if (! isset($divisionsByKey[$mapped->division_key])) {
                    $divisionsByKey[$mapped->division_key] = [
                        'name' => $mapped->division,
                        'key' => $mapped->division_key,
                        'employee_count' => 0,
                        'assigned_group_id' => $group->id,
                        'assigned_group_name' => $group->name,
                    ];
                }
            }
        }

        $availableDivisions = collect($divisionsByKey)
            ->sortBy('key')
            ->values();

        $unmappedDivisions = $availableDivisions
            ->filter(fn (array $div): bool => $div['assigned_group_id'] === null)
            ->values();

        $employeeCountMap = $availableDivisions
            ->mapWithKeys(fn (array $div): array => [$div['key'] => $div['employee_count']])
            ->all();

        $defaultChatId = trim((string) config('services.telegram.chat_id', ''));
        $defaultThreadId = trim((string) config('services.telegram.thread_id', ''));

        return view('admin.telegram.index', [
            'groups' => $groups,
            'availableDivisions' => $availableDivisions,
            'unmappedDivisions' => $unmappedDivisions,
            'employeeCountMap' => $employeeCountMap,
            'divisionAssignments' => $assignments,
            'botConfigured' => $this->telegramService->isBotConfigured(),
            'useQueue' => (bool) config('services.telegram.use_queue', false),
            'defaultChatId' => $defaultChatId !== '' ? $defaultChatId : null,
            'defaultThreadId' => $defaultThreadId !== '' ? $defaultThreadId : null,
        ]);
    }

    public function store(SaveTelegramGroupRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $threadId = trim((string) ($validated['telegram_message_thread_id'] ?? ''));

        $group = DB::transaction(function () use ($validated, $threadId, $request): TelegramGroup {
            $created = TelegramGroup::query()->create([
                'name' => trim((string) $validated['name']),
                'telegram_chat_id' => trim((string) $validated['telegram_chat_id']),
                'telegram_message_thread_id' => $threadId !== '' ? $threadId : null,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $created->syncDivisions($validated['divisions']);

            return $created;
        });

        return redirect()
            ->route('admin.telegram.index')
            ->with('success', "Grup Telegram {$group->name} berhasil ditambahkan.");
    }

    public function update(SaveTelegramGroupRequest $request, TelegramGroup $telegramGroup): RedirectResponse
    {
        $validated = $request->validated();
        $threadId = trim((string) ($validated['telegram_message_thread_id'] ?? ''));

        DB::transaction(function () use ($telegramGroup, $validated, $threadId, $request): void {
            $telegramGroup->update([
                'name' => trim((string) $validated['name']),
                'telegram_chat_id' => trim((string) $validated['telegram_chat_id']),
                'telegram_message_thread_id' => $threadId !== '' ? $threadId : null,
                'is_active' => $request->boolean('is_active'),
            ]);

            $telegramGroup->syncDivisions($validated['divisions']);
        });

        return redirect()
            ->route('admin.telegram.index')
            ->with('success', "Grup Telegram {$telegramGroup->name} berhasil diperbarui.");
    }

    public function testSend(Request $request, TelegramGroup $telegramGroup): RedirectResponse
    {
        $result = $this->telegramService->sendTestMessageForGroup($telegramGroup, $request->user());

        return redirect()
            ->route('admin.telegram.index')
            ->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    public function destroy(TelegramGroup $telegramGroup): RedirectResponse
    {
        $name = $telegramGroup->name;
        $telegramGroup->delete();

        return redirect()
            ->route('admin.telegram.index')
            ->with('success', "Grup Telegram {$name} berhasil dihapus. Divisi terkait kembali mengikuti fallback default .env.");
    }
}
