<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Support\SpreadsheetImport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public function create(): View
    {
        return view('admin.import');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', 'in:buku,siswa'],
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:2048'],
        ]);

        set_time_limit(300);
        [$added, $skipped] = SpreadsheetImport::run($data['type'], $request->file('file')->getRealPath());
        ActivityLog::record('import', "Impor {$data['type']}: {$added} ditambahkan, {$skipped} dilewati");

        return back()->with('success', __(':added data ditambahkan, :skipped dilewati karena sudah ada.', compact('added', 'skipped')));
    }

    public function template(string $type): StreamedResponse
    {
        abort_unless(isset(SpreadsheetImport::COLUMNS[$type]), 404);

        return response()->streamDownload(
            function () use ($type) {
                echo implode(',', SpreadsheetImport::COLUMNS[$type])."\n";
            },
            "template-{$type}.csv",
        );
    }
}
