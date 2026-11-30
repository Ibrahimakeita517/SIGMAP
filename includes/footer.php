            </div> <!-- End dashboard-container -->
        </main>
    </div>
</div>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
    $(document).ready(function() {
        // Initialisation de DataTables
        if ($('.datatable').length > 0) {
            $('.datatable').DataTable({
                language: {
                    url: '//cdn.datatables.net/plug-ins/1.13.6/i18n/fr-FR.json'
                },
                pageLength: 25,
                responsive: true,
                dom: '<"d-flex justify-content-between align-items-center mb-3"lf>rt<"d-flex justify-content-between align-items-center mt-3"ip>'
            });
        }

        // Tooltips Bootstrap
        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        });

        // Gestion des notifications SweetAlert2 via URL
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('success')) {
            Swal.fire({
                icon: 'success',
                title: 'Opération réussie !',
                text: 'Les données ont été mises à jour avec succès.',
                timer: 3000,
                showConfirmButton: false,
                timerProgressBar: true,
                background: '#fff',
                color: '#101114',
                iconColor: '#F5B900'
            });
        }
        if (urlParams.has('error')) {
            let errorMsg = 'Une erreur est survenue lors de l\'opération.';
            if (urlParams.get('error') === 'exists') errorMsg = 'Cet élément existe déjà dans le système.';

            Swal.fire({
                icon: 'error',
                title: 'Erreur',
                text: errorMsg,
                confirmButtonColor: '#183A9A'
            });
        }
    });
</script>
</body>
</html>
