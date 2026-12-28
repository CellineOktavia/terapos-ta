<div class="modal fade terapos-modal" id="teraposConfirmModal" tabindex="-1"
    aria-labelledby="teraposConfirmTitle" aria-describedby="teraposConfirmMessage" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body text-center p-4 p-md-5">
                <div class="terapos-modal-icon confirm" id="teraposConfirmIcon" aria-hidden="true">
                    <i class="bi bi-question-circle-fill"></i>
                </div>
                <h2 class="h5 fw-bold text-dark mb-2" id="teraposConfirmTitle">Konfirmasi</h2>
                <p class="text-muted mb-3" id="teraposConfirmMessage"></p>
                <div class="terapos-confirm-details d-none mb-4" id="teraposConfirmDetails"></div>
                <div class="d-flex justify-content-center gap-2 flex-wrap">
                    <button type="button" class="btn btn-light px-4 py-2 rounded-3 fw-semibold border"
                        data-bs-dismiss="modal" id="teraposConfirmCancel">Batal</button>
                    <button type="button" class="btn btn-primary px-4 py-2 rounded-3 fw-semibold"
                        id="teraposConfirmAccept">Konfirmasi</button>
                </div>
            </div>
        </div>
    </div>
</div>
<div class="terapos-toast-stack" id="teraposToastStack" aria-live="polite" aria-relevant="additions"></div>
@foreach (['success', 'error', 'warning', 'info'] as $flashType)
    @if (session()->has($flashType))
        <span class="d-none" data-terapos-flash data-tone="{{ $flashType }}"
            data-message="{{ session($flashType) }}"></span>
    @endif
@endforeach
