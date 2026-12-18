@extends('layouts.app')

@push('styles')
<style>
    .project-row-actions {
        display: flex;
        align-items: center;
        justify-content: flex-end;
        gap: .5rem;
        width: max-content;
        margin-left: auto;
    }

    .project-row-actions form {
        display: flex;
        margin: 0;
        flex: 0 0 auto;
    }

    .project-row-actions > a {
        flex: 0 0 auto;
    }

    .project-row-actions .btn {
        white-space: nowrap;
        min-height: 34px;
    }

    .project-status-filter {
        width: auto;
        min-width: 11rem;
        padding-right: 2.25rem;
        background-position: right .75rem center;
    }

    /* Filter daftar proyek: di layar sempit tersusun vertikal dan tidak melebihi kartu */
    @media (max-width: 767.98px) {
        #project-filter-form { flex-wrap: wrap; width: 100%; }
        #project-filter-form .form-control { flex: 1 1 100%; min-width: 0 !important; }
        #project-filter-form .project-status-filter { flex: 1 1 9rem; min-width: 0; width: auto; }
        .card-header > .d-flex.flex-wrap { width: 100%; }
    }

    .project-pagination .pagination {
        margin: 0;
    }

    .project-invoice-picker {
        max-height: 15rem;
        overflow-y: auto;
    }

    .project-invoice-picker .form-check {
        display: flex;
        align-items: flex-start;
        gap: .5rem;
        min-height: 44px;
        padding: .5rem 0;
    }

    .project-invoice-picker .form-check-input {
        flex: 0 0 auto;
        margin: .25rem 0 0;
    }

    .project-invoice-picker .form-check-label {
        flex: 1 1 auto;
        cursor: pointer;
    }

    @media (max-width: 767.98px) {
        .project-row-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            width: 100%;
        }

        .project-row-actions > a,
        .project-row-actions form {
            min-width: 0;
        }

        .project-row-actions form.d-inline {
            width: auto !important;
        }

        .project-row-actions .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            min-height: 44px;
        }
    }
</style>
@endpush

@section('content')
<div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
    <div>
        <h1 class="h3 fw-bold text-dark mb-1"><i class="fa-solid fa-diagram-project text-primary me-2"></i>Manajemen Proyek</h1>
        <p class="text-muted mb-0">Kelompokkan beberapa Invoice dan biaya kas untuk memantau profitabilitas setiap proyek.</p>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0">Buat Proyek Baru</h2>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('projects.store') }}" class="row g-3">
            @csrf
            <div class="col-md-5">
                <label for="project_name" class="form-label fw-semibold">Nama Proyek</label>
                <input id="project_name" type="text" name="project_name" class="form-control" value="{{ old('project_name') }}" required maxlength="255" placeholder="Contoh: Implementasi ERP Tahap 1">
            </div>
            <div class="col-md-4">
                <label for="client_id" class="form-label fw-semibold">Pelanggan (Opsional)</label>
                <select id="client_id" name="client_id" class="form-select">
                    <option value="">-- Pilih Pelanggan --</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" {{ old('client_id', $selectedClientId) == $customer->id ? 'selected' : '' }}>{{ $customer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3">
                <label for="status" class="form-label fw-semibold">Status</label>
                <select id="status" name="status" class="form-select">
                    <option value="active" selected>Aktif</option>
                    <option value="on_hold">Ditunda</option>
                    <option value="completed">Selesai</option>
                </select>
            </div>

            <fieldset class="col-12">
                <legend class="form-label fw-semibold">Invoice yang langsung dihubungkan (Opsional)</legend>
                @if($unallocatedInvoices->isEmpty())
                    <p class="form-text mb-0">Tidak ada invoice yang belum terhubung ke proyek.</p>
                @else
                    <div class="project-invoice-picker border rounded p-3">
                        @foreach($unallocatedInvoices as $invoice)
                            <div class="form-check">
                                <input
                                    class="form-check-input"
                                    type="checkbox"
                                    name="invoice_ids[]"
                                    id="project_invoice_{{ $invoice->id }}"
                                    value="{{ $invoice->id }}"
                                    {{ in_array($invoice->id, (array) old('invoice_ids', $selectedInvoiceIds)) ? 'checked' : '' }}
                                >
                                <label class="form-check-label" for="project_invoice_{{ $invoice->id }}">
                                    <span class="fw-semibold">{{ $invoice->document_number }}</span>
                                    <span class="text-muted">· {{ $invoice->customer?->name ?? '-' }}</span>
                                    <small class="d-block text-muted">
                                        Nilai {{ $currency }} {{ number_format($invoice->total_amount, 0, ',', '.') }}
                                        · Kas tertaut {{ $currency }} {{ number_format($invoice->direct_expenses_sum_amount ?? 0, 2, ',', '.') }}
                                    </small>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text" id="projectInvoiceHelp">Kas yang sudah tertaut ke invoice pilihan otomatis dihitung sebagai biaya proyek. Tidak perlu menghubungkan transaksi itu lagi.</div>
                @endif
            </fieldset>

            <div class="col-md-2 ms-md-auto d-grid">
                <button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus me-1" aria-hidden="true"></i>Buat proyek</button>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2 py-3">
        <h2 class="h6 fw-bold mb-0">Daftar Proyek</h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <form id="project-filter-form" method="GET" action="{{ route('projects.index') }}" class="d-flex align-items-center gap-2 mb-0">
                <label for="project_search" class="visually-hidden">Cari proyek, pelanggan, atau nomor invoice</label>
                <input id="project_search" type="search" name="search" value="{{ $search }}" class="form-control form-control-sm" style="min-width: 220px;" placeholder="Cari proyek, pelanggan, atau no. invoice..." autocomplete="off">
                <label for="project_sort" class="visually-hidden">Urutkan</label>
                <select id="project_sort" name="sort" class="form-select form-select-sm project-status-filter" onchange="this.form.submit()">
                    @foreach(['name_asc' => 'Nama A-Z', 'name_desc' => 'Nama Z-A', 'margin_desc' => 'Margin tertinggi', 'margin_asc' => 'Margin terendah', 'profit_desc' => 'Laba tertinggi', 'profit_asc' => 'Laba terendah', 'revenue_desc' => 'Pendapatan tertinggi', 'revenue_asc' => 'Pendapatan terendah', 'expense_desc' => 'Biaya tertinggi', 'expense_asc' => 'Biaya terendah'] as $value => $label)
                        <option value="{{ $value }}" {{ $sort === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <label for="status_filter" class="visually-hidden">Filter status</label>
                <select id="status_filter" name="status" class="form-select form-select-sm project-status-filter" onchange="this.form.submit()">
                    <option value="">Semua Status</option>
                    <option value="active" {{ $statusFilter === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="completed" {{ $statusFilter === 'completed' ? 'selected' : '' }}>Selesai</option>
                    <option value="on_hold" {{ $statusFilter === 'on_hold' ? 'selected' : '' }}>Ditunda</option>
                </select>
            </form>
            <span id="project-count" class="badge bg-light text-dark border">{{ $projects->total() }} proyek</span>
        </div>
    </div>
    <div id="project-results">
    <div class="row g-0 border-bottom text-center text-md-start">
        <div class="col-6 col-md-3 p-3"><div class="text-muted small">Margin Bersih Gabungan</div><div class="h5 fw-bold mb-0 {{ $totals['net_margin'] >= 0 ? 'text-dark' : 'text-danger' }}">{{ number_format($totals['net_margin'], 2, ',', '.') }}%</div></div>
        <div class="col-6 col-md-3 p-3"><div class="text-muted small">Total Pendapatan</div><div class="h5 fw-bold mb-0">{{ $currency }} {{ number_format($totals['revenue'], 0, ',', '.') }}</div></div>
        <div class="col-6 col-md-3 p-3"><div class="text-muted small">Total Biaya Langsung</div><div class="h5 fw-bold mb-0">{{ $currency }} {{ number_format($totals['direct_expense'], 0, ',', '.') }}</div></div>
        <div class="col-6 col-md-3 p-3"><div class="text-muted small">Total Laba Bersih</div><div class="h5 fw-bold mb-0 {{ $totals['net_profit'] >= 0 ? 'text-success' : 'text-danger' }}">{{ $currency }} {{ number_format($totals['net_profit'], 0, ',', '.') }}</div></div>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 m-cards">
            <thead class="bg-light">
                <tr>
                    <th class="ps-4">Proyek</th>
                    <th>Pelanggan</th>
                    <th>Status</th>
                    <th class="text-end">Nominal Keuntungan</th>
                    <th class="text-end">Pendapatan</th>
                    <th class="text-end">Biaya Kas</th>
                    <th style="min-width: 150px;">Margin</th>
                    <th class="text-end pe-4">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($projects as $row)
                    @php($project = $row['project'])
                    <tr>
                        <td class="ps-4 mc-title mc-o1" data-label="Proyek">
                            <a class="fw-bold text-decoration-none" href="{{ route('projects.show', $project) }}">{{ $project->project_name }}</a>
                        </td>
                        <td class="mc-o2" data-label="Pelanggan">{{ $project->client?->name ?? '-' }}</td>
                        <td class="mc-half mc-o3" data-label="Status">
                            @php($statusLabel = ['active' => 'Aktif', 'on_hold' => 'Ditunda', 'completed' => 'Selesai'][$project->status] ?? $project->status)
                            <span class="badge bg-{{ $project->status === 'active' ? 'success' : ($project->status === 'completed' ? 'secondary' : 'warning') }}-subtle text-dark border">{{ $statusLabel }}</span>
                        </td>
                        <td class="text-end fw-semibold mc-half mc-o4 {{ $row['net_profit'] >= 0 ? 'text-success' : 'text-danger' }}" data-label="Nominal Keuntungan">{{ number_format($row['net_profit'], 0, ',', '.') }}</td>
                        <td class="text-end text-success fw-semibold mc-half mc-o5" data-label="Pendapatan">{{ number_format($row['revenue'], 0, ',', '.') }}</td>
                        <td class="text-end text-danger fw-semibold mc-half mc-o6" data-label="Biaya Kas">{{ number_format($row['direct_expense'], 0, ',', '.') }}</td>
                        <td class="mc-half mc-o7" data-label="Margin">
                            <span class="fw-semibold {{ $row['net_margin'] >= 0 ? 'text-success' : 'text-danger' }}">{{ number_format($row['net_margin'], 2, ',', '.') }}%</span>
                            <div class="progress mt-1" style="height: 4px;" role="img" aria-label="Margin {{ number_format($row['net_margin'], 2, ',', '.') }} persen">
                                <div class="progress-bar {{ $row['net_margin'] >= 0 ? 'bg-success' : 'bg-danger' }}" style="width: {{ min(abs($row['net_margin']), 100) }}%;"></div>
                            </div>
                        </td>
                        <td class="text-end pe-4 mc-foot mc-o8" data-label="Aksi">
                            <div class="project-row-actions">
                                @if($project->status === 'completed')
                                <a href="{{ route('projects.show', $project) }}#project-settings" class="btn btn-sm btn-outline-secondary btn-with-label" title="Lihat proyek {{ $project->project_name }}">
                                    <i class="fa-solid fa-eye me-1" aria-hidden="true"></i> View
                                </a>
                                @else
                                <a href="{{ route('projects.show', $project) }}#project-settings" class="btn btn-sm btn-outline-primary btn-with-label" title="Edit proyek {{ $project->project_name }}">
                                    <i class="fa-solid fa-pen-to-square me-1" aria-hidden="true"></i> Edit
                                </a>
                                <form method="POST" action="{{ route('projects.destroy', $project) }}" class="d-inline" data-confirm="Proyek akan dihapus." data-confirm-impact="Invoice dan transaksi terkait tetap tersimpan, tetapi relasi proyeknya dilepas." data-confirm-title="Hapus Proyek?" data-confirm-subject="{{ $project->project_name }}" data-confirm-button="Ya, Hapus">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-with-label" title="Hapus proyek {{ $project->project_name }}">
                                        <i class="fa-solid fa-trash-can me-1" aria-hidden="true"></i> Hapus
                                    </button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    @if($search !== '' || $statusFilter)
                        <tr class="mc-empty"><td colspan="8" class="text-center text-muted py-5">
                            @if($search !== '')
                                Tidak ada proyek, pelanggan, atau nomor invoice yang cocok dengan "{{ $search }}".
                            @else
                                Tidak ada proyek dengan status tersebut.
                            @endif
                        </td></tr>
                    @else
                        <tr class="mc-empty"><td colspan="8" class="text-center text-muted py-5">Belum ada proyek. Buat proyek pertama untuk mulai mengelompokkan Invoice dan kas.</td></tr>
                    @endif
                @endforelse
            </tbody>
        </table>
    </div>
    @if($projects->hasPages())
        <div class="card-footer bg-white project-pagination">{{ $projects->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
    @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('project-filter-form');
        const input = document.getElementById('project_search');
        if (!form || !input) return;

        let timer = null;
        let controller = null;

        function refresh() {
            const params = new URLSearchParams(new FormData(form));
            for (const [key, value] of Array.from(params.entries())) {
                if (value === '') params.delete(key);
            }
            const url = form.action + (params.toString() ? '?' + params.toString() : '');

            if (controller) controller.abort();
            controller = new AbortController();

            fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: controller.signal })
                .then(function (response) { return response.text(); })
                .then(function (html) {
                    const doc = new DOMParser().parseFromString(html, 'text/html');
                    const results = doc.getElementById('project-results');
                    const count = doc.getElementById('project-count');
                    if (!results) return;
                    document.getElementById('project-results').innerHTML = results.innerHTML;
                    if (count) document.getElementById('project-count').textContent = count.textContent;
                    history.replaceState(null, '', url);
                })
                .catch(function (error) {
                    if (error.name !== 'AbortError') form.submit();
                });
        }

        input.addEventListener('input', function () {
            clearTimeout(timer);
            timer = setTimeout(refresh, 300);
        });

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            clearTimeout(timer);
            refresh();
        });
    })();
</script>
@endpush
