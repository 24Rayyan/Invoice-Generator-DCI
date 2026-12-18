{{-- Beri label kolom pada tiap sel tabel laporan agar angka tetap bermakna pada tampilan kartu mobile. --}}
<script>
(function () {
    document.querySelectorAll('table.rpt-table').forEach(function (table) {
        var headers = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) {
            return th.textContent.replace(/\s+/g, ' ').trim();
        });
        table.querySelectorAll('tbody tr, tfoot tr').forEach(function (row) {
            var col = 0;
            Array.prototype.forEach.call(row.children, function (cell) {
                var start = col;
                col += cell.colSpan || 1;
                // Kolom pertama menjadi judul kartu; sel colspan tidak diberi label.
                if (start > 0 && (cell.colSpan || 1) === 1 && headers[start] && !cell.hasAttribute('data-label')) {
                    cell.setAttribute('data-label', headers[start]);
                }
            });
        });
    });
})();
</script>
