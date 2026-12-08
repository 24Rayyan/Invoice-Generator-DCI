@extends('layouts.app')

@php($currency = $setting->currency_symbol ?? 'Rp')

@section('content')
@push('styles')
<style>
    .project-attach-modal-content > form {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        min-height: 0;
        overflow: hidden;
    }

    .project-attach-modal-content > form > .modal-body {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
    }

    .project-expense-allocation-input {
        min-width: 130px;
        width: 140px;
    }

    .project-settings-save .btn {
        min-height: 40px;
        align-items: center;
        justify-content: center;
        white-space: nowrap;
    }

    @media (max-width: 1199.98px) {
        .project-settings-save .btn {
            width: 100%;
        }
    }
</style>
@endpush
<div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center mb-4 gap-3">
    <div>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-1">
                <li class="breadcrumb-item"><a href="{{ route('projects.index') }}" class="text-decoration-none text-muted">Proyek</a></li>
                <li class="breadcrumb-item active">{{ $project->project_name }}</li>
            </ol>
        </nav>
        <h1 class="h3 fw-bold text-dark mb-1">{{ $project->project_name }}</h1>
        <p class="text-muted mb-0">{{ $project->client?->name ?? 'Pelanggan belum ditentukan' }} · Status: {{ ['active' => 'Aktif', 'on_hold' => 'Ditunda', 'completed' => 'Selesai'][$project->status] ?? $project->status }}</p>
    </div>
    <div class="d-flex gap-2">
        <a href="#project-settings" class="btn btn-outline-primary"><i class="fa-solid fa-pen-to-square me-1"></i>Edit Proyek</a>
        <a href="{{ route('projects.index') }}" class="btn btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i>Daftar Proyek</a>
    </div>
</div>

@if(session('success'))<div class="alert alert-success alert-dismissible fade show">{{ session('success') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
@if(session('error'))<div class="alert alert-danger alert-dismissible fade show">{{ session('error') }}<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>@endif
@if($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

<section class="financial-summary-strip mb-4" aria-label="Ringkasan keuangan proyek">
    <div class="financial-summary-grid">
        <div class="financial-summary-item financial-summary-item--lead">
            <div class="financial-summary-label">Laba Bersih</div>
            <div class="financial-summary-value {{ $netProfit >= 0 ? 'financial-summary-value--positive' : 'financial-summary-value--negative' }}">{{ $currency }} {{ number_format($netProfit, 0, ',', '.') }}</div>
            <small class="financial-summary-note">Pendapatan dikurangi biaya langsung.</small>
        </div>
        <div class="financial-summary-item">
            <div class="financial-summary-label">Total Pendapatan</div>
            <div class="financial-summary-value">{{ $currency }} {{ number_format($revenue, 0, ',', '.') }}</div>
            <small class="financial-summary-note">Invoice dan alokasi pemasukan kas manual.</small>
        </div>
        <div class="financial-summary-item">
            <div class="financial-summary-label">Total Biaya Kas</div>
            <div class="financial-summary-value">{{ $currency }} {{ number_format($directExpense, 2, ',', '.') }}</div>
            <small class="financial-summary-note">Alokasi kas keluar dan pengeluaran invoice.</small>
        </div>
        <div class="financial-summary-item">
            <div class="financial-summary-label">Margin Bersih</div>
            <div class="financial-summary-value">{{ number_format($netMargin, 2, ',', '.') }}%</div>
            <small class="financial-summary-note">{{ $revenue > 0 ? 'Laba bersih dibagi pendapatan.' : 'Pendapatan 0, margin ditampilkan 0%.' }}</small>
        </div>
    </div>
</section>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div><h2 class="h6 fw-bold mb-1"><i class="fa-solid fa-file-invoice me-2 text-primary"></i>Invoice dalam Proyek</h2><small class="text-muted">Nilai invoice dihitung bersama pemasukan kas manual pada pendapatan proyek.</small></div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#attachProjectInvoices"><i class="fa-solid fa-link me-1"></i>Hubungkan Invoice</button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 m-cards">
            <thead class="bg-light"><tr><th class="ps-4">No. Invoice</th><th>Pelanggan</th><th>Tanggal</th><th>Status</th><th class="text-end">Nilai Invoice</th><th class="text-end pe-4">Aksi</th></tr></thead>
            <tbody>
                @forelse($project->invoices as $invoice)
                    <tr>
                        <td class="ps-4 mc-title mc-o1" data-label="No. Invoice">
                            @if(auth()->user()->hasAccess('invoices'))
                                <a href="{{ route('documents.show', $invoice) }}" class="fw-bold text-decoration-none">{{ $invoice->document_number }}</a>
                            @else
                                <span class="fw-bold">{{ $invoice->document_number }}</span>
                            @endif
                        </td>
                        <td class="mc-o2" data-label="Pelanggan">{{ $invoice->customer?->name ?? '-' }}</td>
                        <td class="mc-half mc-o4" data-label="Tanggal">{{ $invoice->date?->format('d/m/Y') }}</td>
                        <td class="mc-half mc-o5" data-label="Status"><span class="badge bg-light text-dark border">{{ $invoice->status }}</span></td>
                        <td class="text-end fw-semibold mc-amount mc-o3" data-label="Nilai Invoice">{{ $currency }} {{ number_format($invoice->total_amount, 0, ',', '.') }}</td>
                        <td class="text-end pe-4 mc-foot pm-action-cell mc-o6" data-label="Aksi">
                            <form method="POST" action="{{ route('projects.detach-invoice', [$project, $invoice]) }}" class="d-inline" data-confirm="Invoice tidak dihapus, hanya dilepas dari proyek ini." data-confirm-title="Lepas Invoice dari Proyek?" data-confirm-subject="{{ $invoice->document_number }}" data-confirm-button="Ya, Lepas" data-confirm-variant="warning">
                                @csrf
                                <button class="btn btn-sm pm-detach-btn" type="submit"><i class="fa-solid fa-unlink"></i><span>Lepas</span></button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr class="mc-empty"><td colspan="6" class="text-center text-muted py-4">Belum ada invoice pada project ini. Hubungkan invoice yang tersedia atau pilih project dari form invoice.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="attachProjectInvoices" tabindex="-1" aria-labelledby="attachProjectInvoicesLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content project-attach-modal-content border-0 rounded-4 shadow">
            <form class="project-attach-modal-form" method="POST" action="{{ route('projects.attach-invoices', $project) }}">
                @csrf
                <div class="modal-header">
                    <div><h5 class="modal-title fw-bold" id="attachProjectInvoicesLabel">Hubungkan Invoice ke Proyek</h5><small class="text-muted">Hanya menampilkan Invoice yang belum terikat ke proyek mana pun.</small></div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($unallocatedInvoices->isEmpty())
                        <p class="text-center text-muted py-4 mb-0">Tidak ada Invoice yang belum terhubung ke proyek.</p>
                    @else
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label for="projectInvoiceSearch" class="form-label small fw-semibold mb-1">Cari Invoice / Pelanggan</label>
                                <input type="search" id="projectInvoiceSearch" class="form-control form-control-sm" placeholder="Nomor invoice atau nama customer">
                            </div>
                            <div class="col-md-3">
                                <label for="projectInvoiceDateFrom" class="form-label small fw-semibold mb-1">Tanggal Mulai</label>
                                <input type="date" id="projectInvoiceDateFrom" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label for="projectInvoiceDateTo" class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                                <input type="date" id="projectInvoiceDateTo" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted"><span id="projectInvoiceVisibleCount">{{ $unallocatedInvoices->count() }}</span> invoice tersedia</span>
                            <button type="button" id="resetProjectInvoiceFilters" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left me-1"></i>Atur ulang filter</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="bg-light"><tr><th><input class="form-check-input" type="checkbox" id="selectAllProjectInvoices" aria-label="Pilih Invoice yang tampil"></th><th>No. Invoice</th><th>Pelanggan</th><th>Tanggal</th><th>Status</th><th class="text-end">Nilai</th></tr></thead>
                                <tbody>
                                    @foreach($unallocatedInvoices as $invoice)
                                        <tr data-project-invoice-search="{{ \Illuminate\Support\Str::lower($invoice->document_number . ' ' . ($invoice->customer?->name ?? '') . ' ' . $invoice->status . ' ' . $invoice->total_amount . ' ' . number_format($invoice->total_amount, 0, ',', '.')) }}" data-project-invoice-date="{{ $invoice->date?->format('Y-m-d') }}">
                                            <td><input class="form-check-input project-invoice-checkbox" type="checkbox" name="invoice_ids[]" value="{{ $invoice->id }}"></td>
                                            <td class="fw-semibold">{{ $invoice->document_number }}</td>
                                            <td>{{ $invoice->customer?->name ?? '-' }}</td>
                                            <td>{{ $invoice->date?->format('d/m/Y') }}</td>
                                            <td><span class="badge bg-light text-dark border">{{ $invoice->status }}</span></td>
                                            <td class="text-end">{{ $currency }} {{ number_format($invoice->total_amount, 0, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                    <tr id="noProjectInvoiceMatches" class="d-none"><td colspan="6" class="text-center text-muted py-4">Tidak ada invoice yang sesuai dengan pencarian atau rentang tanggal.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" {{ $unallocatedInvoices->isEmpty() ? 'disabled' : '' }}>Hubungkan yang Dipilih</button></div>
            </form>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-5">
    <div class="card-header bg-white py-3 d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
        <div><h2 class="h6 fw-bold mb-1"><i class="fa-solid fa-money-bill-transfer me-2 text-primary"></i>Alokasi Kas Proyek</h2><small class="text-muted">Pemasukan kas manual menambah pendapatan; kas invoice dihitung otomatis.</small></div>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#attachProjectExpenses"><i class="fa-solid fa-link me-1"></i>Alokasikan Kas</button>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 m-cards">
            <thead class="bg-light"><tr><th class="ps-4">No. Transaksi</th><th>Jenis</th><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th class="text-end">Nominal Proyek</th><th class="text-end pe-4">Aksi</th></tr></thead>
            <tbody>
                @forelse($projectExpenses as $expense)
                    @php($transaction = $expense['transaction'])
                    <tr>
                        <td class="ps-4 fw-semibold mc-title mc-o1" data-label="No. Transaksi">{{ $transaction->transaction_number }}</td>
                        <td class="mc-half mc-o3" data-label="Jenis"><span class="badge {{ $expense['type'] === 'income' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">{{ $expense['type'] === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</span></td>
                        <td class="mc-half mc-o4" data-label="Tanggal">{{ $transaction->transaction_date?->format('d/m/Y') }}</td>
                        <td class="mc-half mc-o5" data-label="Kategori">{{ $transaction->category?->name ?? '-' }}</td>
                        <td class="mc-o6" data-label="Keterangan">{{ $transaction->description ?? '-' }}</td>
                        <td class="text-end {{ $expense['type'] === 'income' ? 'text-success' : 'text-danger' }} fw-semibold mc-amount mc-o2" data-label="Nominal Proyek">
                            {{ $expense['type'] === 'income' ? '+' : '-' }}{{ $currency }} {{ number_format($expense['amount'], 2, ',', '.') }}
                            @if($expense['invoice'])
                                <span class="d-block text-muted font-xs fw-normal">Invoice: {{ $expense['invoice']->document_number }}</span>
                            @else
                                <span class="d-block text-muted font-xs fw-normal">Alokasi dari {{ $currency }} {{ number_format($transaction->amount, 2, ',', '.') }}</span>
                            @endif
                        </td>
                        <td class="text-end pe-4 mc-foot pm-action-cell mc-o7" data-label="Aksi">
                            @if($expense['invoice'])
                                @if(auth()->user()->hasAccess('invoices'))
                                    <a class="btn btn-sm btn-outline-primary" href="{{ route('documents.show', $expense['invoice']) }}">Lihat Invoice</a>
                                @else
                                    <span class="text-muted">Kas invoice</span>
                                @endif
                            @else
                                <form method="POST" action="{{ route('projects.detach-expense', [$project, $transaction]) }}" class="d-inline" data-confirm="Transaksi kas tidak dihapus, hanya dilepas dari proyek ini." data-confirm-title="Lepas Transaksi dari Proyek?" data-confirm-subject="{{ $transaction->transaction_number }}" data-confirm-button="Ya, Lepas" data-confirm-variant="warning">
                                    @csrf
                                    <button class="btn btn-sm pm-detach-btn" type="submit"><i class="fa-solid fa-unlink"></i><span>Lepas</span></button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="mc-empty"><td colspan="7" class="text-center text-muted py-4">Belum ada pemasukan atau pengeluaran kas yang terhubung ke proyek ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="attachProjectExpenses" tabindex="-1" aria-labelledby="attachProjectExpensesLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content project-attach-modal-content border-0 rounded-4 shadow">
            <form class="project-attach-modal-form" method="POST" action="{{ route('projects.attach-expenses', $project) }}">
                @csrf
                <div class="modal-header"><div><h5 class="modal-title fw-bold" id="attachProjectExpensesLabel">Alokasikan Kas ke Proyek</h5><small class="text-muted">Pilih pemasukan atau pengeluaran manual. Pemasukan dari pelunasan invoice otomatis tidak tersedia. Nominal kosong memakai seluruh sisa.</small></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
                <div class="modal-body">
                    @if($unallocatedTransactions->isEmpty())
                        <p class="text-center text-muted py-4 mb-0">Tidak ada transaksi pemasukan atau pengeluaran manual dengan sisa yang bisa dialokasikan.</p>
                    @else
                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label for="projectExpenseSearch" class="form-label small fw-semibold mb-1">Cari Transaksi</label>
                                <input type="search" id="projectExpenseSearch" class="form-control form-control-sm" placeholder="Nomor transaksi, keterangan, atau nominal">
                            </div>
                            <div class="col-md-3">
                                <label for="projectExpenseDateFrom" class="form-label small fw-semibold mb-1">Tanggal Mulai</label>
                                <input type="date" id="projectExpenseDateFrom" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label for="projectExpenseDateTo" class="form-label small fw-semibold mb-1">Tanggal Akhir</label>
                                <input type="date" id="projectExpenseDateTo" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="small text-muted"><span id="projectExpenseVisibleCount">{{ $unallocatedTransactions->count() }}</span> transaksi dengan sisa tersedia</span>
                            <button type="button" id="resetProjectExpenseFilters" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left me-1"></i>Atur ulang filter</button>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle">
                                <thead class="bg-light"><tr><th><input class="form-check-input" type="checkbox" id="selectAllProjectExpenses" aria-label="Pilih transaksi yang tampil"></th><th>No. Transaksi</th><th>Jenis</th><th>Tanggal</th><th>Keterangan</th><th class="text-end">Nilai transaksi</th><th class="text-end">Sudah dialokasikan</th><th class="text-end">Sisa</th><th class="text-end">Alokasi proyek ini</th></tr></thead>
                                <tbody>
                                    @foreach($unallocatedTransactions as $transaction)
                                        @php($expenseSelected = in_array($transaction->id, (array) old('transaction_ids', [])))
                                        <tr data-project-expense-search="{{ \Illuminate\Support\Str::lower($transaction->transaction_number . ' ' . ($transaction->type === 'income' ? 'pemasukan' : 'pengeluaran') . ' ' . ($transaction->description ?? '') . ' ' . $transaction->transaction_date?->format('d/m/Y') . ' ' . $transaction->amount . ' ' . number_format($transaction->amount, 0, ',', '.') . ' ' . $currency) }}" data-project-expense-date="{{ $transaction->transaction_date?->format('Y-m-d') }}">
                                            <td><input class="form-check-input project-expense-checkbox" type="checkbox" name="transaction_ids[]" value="{{ $transaction->id }}" aria-label="Pilih {{ $transaction->transaction_number }}" {{ $expenseSelected ? 'checked' : '' }}></td>
                                            <td>{{ $transaction->transaction_number }}</td>
                                            <td><span class="badge {{ $transaction->type === 'income' ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">{{ $transaction->type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</span></td>
                                            <td>{{ $transaction->transaction_date?->format('d/m/Y') }}</td>
                                            <td>{{ \Illuminate\Support\Str::limit($transaction->description, 50) }}</td>
                                            <td class="text-end text-nowrap">{{ $currency }} {{ number_format($transaction->amount, 2, ',', '.') }}</td>
                                            <td class="text-end text-nowrap">{{ $currency }} {{ number_format($transaction->allocated_project_amount ?? 0, 2, ',', '.') }}</td>
                                            <td class="text-end text-nowrap fw-semibold text-success">{{ $currency }} {{ number_format($transaction->remaining_project_amount, 2, ',', '.') }}</td>
                                            <td><input class="form-control form-control-sm text-end project-expense-allocation-input" type="number" name="allocations[{{ $transaction->id }}]" value="{{ old('allocations.'.$transaction->id) }}" min="0.01" max="{{ number_format($transaction->remaining_project_amount, 2, '.', '') }}" step="0.01" placeholder="Seluruh sisa" aria-label="Nominal alokasi untuk {{ $transaction->transaction_number }}. Kosongkan untuk memakai seluruh sisa." {{ $expenseSelected ? '' : 'disabled' }}></td>
                                        </tr>
                                    @endforeach
                                    <tr id="noProjectExpenseMatches" class="d-none"><td colspan="9" class="text-center text-muted py-4">Tidak ada transaksi yang sesuai dengan pencarian atau rentang tanggal.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
                <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" {{ $unallocatedTransactions->isEmpty() ? 'disabled' : '' }}>Simpan Alokasi</button></div>
            </form>
        </div>
    </div>
</div>

<form id="project-settings" method="POST" action="{{ route('projects.update', $project) }}" class="card border-0 shadow-sm mb-5">
    @csrf
    @method('PUT')
    <div class="card-header bg-white py-3"><h2 class="h6 fw-bold mb-0">Pengaturan Proyek</h2></div>
    @php($isLocked = $project->status === 'completed')
    <fieldset id="project-settings-fields" class="card-body row g-3 align-items-end m-0" {{ $isLocked ? 'disabled' : '' }}>
        <div class="col-12 col-md-6 col-xl-5"><label class="form-label fw-semibold" for="edit_project_name">Nama Proyek</label><input id="edit_project_name" class="form-control" name="project_name" value="{{ $project->project_name }}" required></div>
        <div class="col-12 col-md-6 col-xl-4"><label class="form-label fw-semibold" for="edit_client_id">Pelanggan</label><select id="edit_client_id" class="form-select project-settings-dropdown" name="client_id"><option value="">-- Tanpa pelanggan --</option>@foreach($customers as $customer)<option value="{{ $customer->id }}" {{ $project->client_id == $customer->id ? 'selected' : '' }}>{{ $customer->name }}</option>@endforeach</select></div>
        <div class="col-12 col-md-8 col-xl-2"><label class="form-label fw-semibold" for="edit_status">Status</label><select id="edit_status" class="form-select project-settings-dropdown" name="status"><option value="active" {{ $project->status === 'active' ? 'selected' : '' }}>Aktif</option><option value="on_hold" {{ $project->status === 'on_hold' ? 'selected' : '' }}>Ditunda</option><option value="completed" {{ $project->status === 'completed' ? 'selected' : '' }}>Selesai</option></select></div>
        <div class="col-12"><label class="form-label fw-semibold" for="project_notes">Catatan</label><textarea id="project_notes" name="notes" rows="4" maxlength="5000" class="form-control @error('notes') is-invalid @enderror" placeholder="Tulis catatan untuk proyek ini...">{{ old('notes', $project->notes) }}</textarea>@error('notes')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="col-12 col-md-4 col-xl-2 ms-auto d-grid project-settings-save"><label class="form-label invisible" aria-hidden="true">Aksi</label><button id="project-save-btn" class="btn btn-outline-primary {{ $isLocked ? 'd-none' : '' }}" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><span class="ms-1">Simpan</span></button></div>
    </fieldset>
    @if($isLocked)
        <div id="project-unlock-footer" class="card-footer bg-white d-flex flex-wrap align-items-center gap-2">
            <button type="button" id="project-unlock-btn" class="btn btn-outline-primary"><i class="fa-solid fa-pen-to-square me-1"></i>Edit</button>
            <small class="text-muted">Proyek berstatus Selesai dikunci. Klik Edit untuk mengubahnya.</small>
        </div>
    @endif
</form>
@endsection

@push('scripts')
<script>
    (function () {
        const unlockBtn = document.getElementById('project-unlock-btn');
        if (!unlockBtn) return;
        unlockBtn.addEventListener('click', function () {
            ErpUI.confirm({
                title: 'Edit Proyek Selesai?',
                subject: @json($project->project_name),
                text: 'Proyek ini berstatus Selesai. Yakin ingin membuka form untuk mengubahnya?',
                confirmText: 'Ya, Edit',
                variant: 'warning'
            }).then(function (result) {
                if (!result.isConfirmed) return;
                document.getElementById('project-settings-fields').disabled = false;
                document.getElementById('project-save-btn').classList.remove('d-none');
                document.getElementById('project-unlock-footer').classList.add('d-none');
                document.getElementById('edit_project_name').focus();
            });
        });
    })();
</script>
<script>
    function setupProjectModalFilters(config) {
        const search = document.getElementById(config.search);
        const from = document.getElementById(config.from);
        const to = document.getElementById(config.to);
        const selectAll = document.getElementById(config.selectAll);
        const reset = document.getElementById(config.reset);
        const visibleCount = document.getElementById(config.visibleCount);
        const noMatches = document.getElementById(config.noMatches);
        const rows = Array.from(document.querySelectorAll(config.rows));

        if (!search || !from || !to) return;

        function applyFilters() {
            const term = search.value.trim().toLocaleLowerCase();
            const startDate = from.value;
            const endDate = to.value;
            let visible = 0;

            rows.forEach((row) => {
                const matchesTerm = (row.getAttribute(config.searchAttribute) || '').includes(term);
                const date = row.getAttribute(config.dateAttribute) || '';
                const matchesStart = !startDate || date >= startDate;
                const matchesEnd = !endDate || date <= endDate;
                const matches = matchesTerm && matchesStart && matchesEnd;
                row.classList.toggle('d-none', !matches);
                if (!matches) {
                    const checkbox = row.querySelector('input[type="checkbox"]');
                    checkbox.checked = false;
                    checkbox.dispatchEvent(new Event('change'));
                }
                if (matches) visible++;
            });

            if (visibleCount) visibleCount.textContent = visible;
            if (noMatches) noMatches.classList.toggle('d-none', visible !== 0);
            if (selectAll) selectAll.checked = false;
        }

        [search, from, to].forEach((input) => input.addEventListener('input', applyFilters));
        rows.forEach((row) => {
            const checkbox = row.querySelector('input[type="checkbox"]');
            const allocationInput = row.querySelector('.project-expense-allocation-input');

            if (checkbox && allocationInput) {
                checkbox.addEventListener('change', function () {
                    allocationInput.disabled = !this.checked;
                    if (!this.checked) allocationInput.value = '';
                });
            }
        });
        if (selectAll) {
            selectAll.addEventListener('change', function () {
                rows.filter((row) => !row.classList.contains('d-none')).forEach((row) => {
                    const checkbox = row.querySelector('input[type="checkbox"]');
                    checkbox.checked = this.checked;
                    checkbox.dispatchEvent(new Event('change'));
                });
            });
        }
        if (reset) {
            reset.addEventListener('click', function () {
                search.value = '';
                from.value = '';
                to.value = '';
                applyFilters();
            });
        }
    }

    setupProjectModalFilters({
        search: 'projectExpenseSearch',
        from: 'projectExpenseDateFrom',
        to: 'projectExpenseDateTo',
        selectAll: 'selectAllProjectExpenses',
        reset: 'resetProjectExpenseFilters',
        visibleCount: 'projectExpenseVisibleCount',
        noMatches: 'noProjectExpenseMatches',
        rows: '[data-project-expense-search]',
        searchAttribute: 'data-project-expense-search',
        dateAttribute: 'data-project-expense-date'
    });
    setupProjectModalFilters({
        search: 'projectInvoiceSearch',
        from: 'projectInvoiceDateFrom',
        to: 'projectInvoiceDateTo',
        selectAll: 'selectAllProjectInvoices',
        reset: 'resetProjectInvoiceFilters',
        visibleCount: 'projectInvoiceVisibleCount',
        noMatches: 'noProjectInvoiceMatches',
        rows: '[data-project-invoice-search]',
        searchAttribute: 'data-project-invoice-search',
        dateAttribute: 'data-project-invoice-date'
    });
</script>
@endpush
