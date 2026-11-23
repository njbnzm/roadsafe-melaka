@php use App\Support\Databases; @endphp
<x-layouts.portal title="Backup and recovery" heading="Backup and recovery"
                  subheading="Copy each member's data to a file on this server, and put it back if something goes wrong.">
    <div class="grid gap-6 xl:grid-cols-[minmax(300px,1fr)_minmax(0,1.6fr)]">
        <div class="grid content-start gap-6">
            <section class="card" aria-labelledby="new-heading">
                <div class="card-head"><h2 id="new-heading">Make a backup</h2></div>
                <form method="POST" action="{{ route('it.backups.store') }}" class="grid gap-3 p-4" data-submitting="Backing up...">
                    @csrf
                    <fieldset>
                        <legend class="text-sm font-semibold">Databases</legend>
                        <ul class="mt-1 grid gap-0.5">
                            @foreach ($connections as $c)
                                <li><label for="db-{{ $c }}" class="flex min-h-11 items-center gap-2.5">
                                    <input id="db-{{ $c }}" type="checkbox" name="connections[]" value="{{ $c }}" checked class="size-5 accent-rs-navy">{{ Databases::label($c) }}</label></li>
                            @endforeach
                        </ul>
                    </fieldset>
                    @error('connections') <p class="field-error">{{ $message }}</p> @enderror
                    <div><button type="submit" class="btn btn-primary"><x-lucide-database-backup aria-hidden="true" /><span data-label>Back up now</span></button></div>
                </form>
            </section>

            <section class="card p-4 text-sm" aria-labelledby="how-heading">
                <h2 id="how-heading" class="font-semibold">How recovery works</h2>
                <ol class="mt-2 list-decimal space-y-1.5 pl-5">
                    <li>A backup copies every row of every table in that database into one JSON file.</li>
                    <li>Restoring empties those tables and puts the rows back in one transaction. If any row fails, nothing changes.</li>
                    <li>The audit trail is never restored over, so the restore itself stays on record.</li>
                    <li>If a whole server is lost, run that database's <code>01_schema.sql</code> and <code>03_procedures.sql</code> first, then restore here.</li>
                    <li>Download important backups and keep a copy off this computer.</li>
                </ol>
            </section>
        </div>

        <section class="card min-w-0 self-start" aria-labelledby="files-heading">
            <div class="card-head"><h2 id="files-heading">Backups on this server</h2><span class="source-tag">storage/app/private/backups</span></div>
            @if ($files->isEmpty())
                <p class="p-6 text-center text-rs-muted">No backups yet. Make the first one now.</p>
            @else
                <ul class="px-4">
                    @foreach ($files as $f)
                        <li class="flex flex-wrap items-center justify-between gap-3 border-t border-rs-line py-3 first:border-t-0">
                            <div class="min-w-0">
                                <p class="font-semibold">{{ $f['label'] }}</p>
                                <p class="text-sm text-rs-muted">{{ $f['created']?->format('D j M Y, g:i:s a') }} · {{ number_format($f['size'] / 1024, 1) }} KB · <span class="font-mono text-xs">{{ $f['name'] }}</span></p>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('it.backups.download', $f['name']) }}" class="btn btn-outline btn-sm"><x-lucide-download aria-hidden="true" />Download<span class="sr-only"> {{ $f['name'] }}</span></a>
                                <button type="button" class="btn btn-outline btn-sm" data-dialog-open="restore-{{ $loop->index }}"><x-lucide-rotate-ccw aria-hidden="true" />Restore<span class="sr-only"> {{ $f['name'] }}</span></button>
                                <form method="POST" action="{{ route('it.backups.destroy', $f['name']) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-sm">Delete<span class="sr-only"> {{ $f['name'] }}</span></button>
                                </form>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @foreach ($files as $f)
        <x-dialog id="restore-{{ $loop->index }}" title="Restore {{ $f['label'] }}?">
            <form method="POST" action="{{ route('it.backups.restore', $f['name']) }}" class="grid gap-4 p-5" data-submitting="Restoring...">
                @csrf
                <p>Every table in <strong>{{ $f['label'] }}</strong> will be replaced with the data from
                    <strong>{{ $f['created']?->format('j M Y, g:i a') }}</strong>. Anything added since then will be lost.</p>
                <p class="text-sm text-rs-muted">Make a fresh backup first if you may need today's data. Other members' databases are not touched.</p>
                <label for="confirm-{{ $loop->index }}" class="flex min-h-11 items-center gap-2.5 font-semibold">
                    <input id="confirm-{{ $loop->index }}" type="checkbox" name="confirm" value="1" required class="size-5 accent-rs-red">I understand the current data will be replaced</label>
                <div class="flex flex-wrap justify-end gap-3">
                    <button type="button" class="btn btn-outline" data-dialog-close autofocus>Keep current data</button>
                    <button type="submit" class="btn btn-danger"><span data-label>Restore</span></button>
                </div>
            </form>
        </x-dialog>
    @endforeach
</x-layouts.portal>
