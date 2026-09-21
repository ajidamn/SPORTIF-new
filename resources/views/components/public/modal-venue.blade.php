{{--
    Modal detail venue — satu-satunya modal venue di halaman publik.

    Dipakai oleh kartu venue dan oleh tombol "Lihat Detail" pada popup marker
    peta, di /olahraga-prestasi maupun /prasarana. Perilakunya berasal dari
    public/js/modal-venue.js; komponen Bootstrap Modal dipakai apa adanya,
    hanya gayanya yang ditulis ulang bertema tosca di public.css.
--}}
<div class="modal fade" id="modalVenue" tabindex="-1"
     aria-hidden="true" aria-labelledby="modalVenueJudul">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title" id="modalVenueJudul">Detail venue</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup dialog">
                    <i class="bi bi-x-lg" aria-hidden="true"></i>
                </button>
            </div>
            <div class="modal-body" id="modalVenueIsi" aria-live="polite"></div>
            <div class="modal-footer" id="modalVenueKaki"></div>
        </div>
    </div>
</div>
