<?php

namespace App\Http\Controllers\It;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use App\Support\Backups;
use App\Support\Databases;
use App\Support\Hub;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Database maintenance: the status of all five databases, manual and automatic backups,
 * and recovery from a backup.
 */
class BackupController extends Controller
{
    public function index(): View
    {
        $files = Backups::all();

        return view('it.backups', [
            'files' => $files,
            'lastAuto' => $files->firstWhere('type', 'Auto'),
            'status' => $this->status(),
            'summary' => Hub::attempt('reports', fn () => Hub::federated('status_summary'), collect()),
        ]);
    }

    /**
     * Online or offline for each database. The two MySQL databases on this server are checked directly;
     * the three laptop databases are checked by the Hub API (its /health page).
     */
    private function status(): array
    {
        $rows = [];
        foreach (['users', 'cases'] as $connection) {
            $start = microtime(true);
            [$ok] = Databases::attempt($connection, fn ($db) => (bool) $db->select('SELECT 1'), false);
            $rows[] = ['label' => Databases::label($connection), 'where' => 'Exabytes server', 'ok' => $ok,
                'ms' => round((microtime(true) - $start) * 1000), 'note' => null];
        }

        $health = Hub::health();
        foreach (Hub::SOURCES as $source) {
            $found = collect($health['sources'] ?? [])->firstWhere('source', $source);
            $rows[] = [
                'label' => Databases::label($source),
                'where' => 'Member laptop, through the Hub',
                'ok' => (bool) ($found['db_ok'] ?? false),
                'ms' => $found['ms'] ?? null,
                'note' => $health['ok'] ? ($found ? null : 'Not set up in the Hub') : $health['error'],
            ];
        }

        return $rows;
    }

    public function store(Request $request): RedirectResponse
    {
        $result = Backups::run('manual', $request->user()->user_id);

        if (! $result['file']) {
            return back()->with('error', 'The backup could not be made because no data could be reached. Try again in a moment.');
        }

        $redirect = back()->with('success', "Backup saved: {$result['file']} (".array_sum($result['saved']).' records).');

        return $result['missed']
            ? $redirect->with('error', 'Not included because they could not be reached: '.implode(', ', $result['missed']).'.')
            : $redirect;
    }

    public function download(string $file): StreamedResponse
    {
        $path = Backups::path($file);
        Audit::log('Download backup', 'Database Maintenance', $file);

        return Storage::disk('local')->download($path);
    }

    public function restore(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'string'],
            'confirm' => ['accepted'],
        ], [
            'file.required' => 'Choose a backup to restore.',
            'confirm.accepted' => 'Tick the box to confirm the current records will be replaced.',
        ]);
        Backups::path($data['file']);

        $result = Backups::restore($data['file']);

        $redirect = back();
        if ($result['restored']) {
            $redirect->with('success', 'Restored from '.$data['file'].': '.array_sum($result['restored']).' records. The audit trail was kept as it is.');
        }

        return $result['failed']
            ? $redirect->with('error', 'Not restored, left unchanged: '.implode(', ', $result['failed']).'.')
            : $redirect;
    }

    public function destroy(string $file): RedirectResponse
    {
        Storage::disk('local')->delete(Backups::path($file));
        Audit::log('Delete backup', 'Database Maintenance', $file);

        return back()->with('success', "{$file} deleted.");
    }
}
