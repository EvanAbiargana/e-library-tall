<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\LibrarySettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function edit(): View
    {
        return view('admin.settings');
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = ['holidays' => ['nullable', 'string', 'max:5000'], 'open_saturday' => ['nullable', 'boolean']];

        foreach (LibrarySettings::NUMBERS as $key) {
            $min = str_starts_with($key, 'max_loans') || $key === 'pickup_days' ? 1 : 0;
            $rules[$this->field($key)] = ['required', 'integer', "min:{$min}", 'max:10000000'];
        }

        $data = $request->validate($rules);
        $holidays = preg_split('/[\s,]+/', (string) ($data['holidays'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        validator(['holidays' => $holidays], ['holidays.*' => ['date_format:Y-m-d']], [
            'holidays.*.date_format' => __('Tulis hari libur dengan format TTTT-BB-HH, satu per baris.'),
        ])->validate();

        foreach (LibrarySettings::NUMBERS as $key) {
            LibrarySettings::set($key, (int) $data[$this->field($key)]);
        }

        LibrarySettings::set('holidays', array_values(array_unique($holidays)));
        LibrarySettings::set('open_saturday', $request->boolean('open_saturday'));
        ActivityLog::record('update_settings', 'Mengubah pengaturan perpustakaan');

        return back()->with('success', __('Pengaturan disimpan.'));
    }

    private function field(string $key): string
    {
        return str_replace('.', '_', $key);
    }
}
