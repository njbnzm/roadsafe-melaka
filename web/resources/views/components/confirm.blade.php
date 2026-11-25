{{-- One shared "Are you sure?" dialog. app.js fills in the question for whichever form is being sent. --}}
<dialog id="confirm-dialog" aria-labelledby="confirm-title" aria-describedby="confirm-detail"
        class="m-auto w-[min(26rem,calc(100%-2rem))] rounded-outer p-4 backdrop:bg-rs-ink/60">
    <h2 id="confirm-title" class="text-base font-semibold" data-confirm-title>Save?</h2>
    <p id="confirm-detail" class="mt-1 text-sm text-rs-muted" data-confirm-detail></p>
    <div class="mt-4 flex flex-wrap justify-end gap-2">
        <button type="button" class="btn btn-outline" data-dialog-close autofocus>Go back</button>
        <button type="button" class="btn btn-primary" data-confirm-ok>Confirm</button>
    </div>
</dialog>
