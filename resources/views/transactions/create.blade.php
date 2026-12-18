@extends('layouts.app')

@section('content')
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div>
                <h1 class="h3 fw-bold text-dark mb-1">
                    <i class="fa-solid fa-plus-circle text-primary me-2"></i> Catat Transaksi Keuangan Baru
                </h1>
                <p class="text-muted mb-0 font-sm">
                    Pencatatan kas masuk / keluar, pemisahan akun biaya fiskal, dan lampiran struk.
                </p>
            </div>
            <a href="{{ route('transactions.index') }}" class="btn btn-outline-secondary">
                <i class="fa-solid fa-arrow-left me-1.5"></i> Kembali
            </a>
        </div>

        @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 mb-4" role="alert">
            <h2 class="h6 fw-bold mb-1"><i class="fa-solid fa-circle-exclamation me-1.5"></i> Terjadi Kesalahan Input:</h2>
            <ul class="mb-0 ps-3 font-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
        @endif

        <form action="{{ route('transactions.store', ['type' => $defaultType]) }}" method="POST" enctype="multipart/form-data">
            @csrf

            <!-- Section 1: Informasi Dasar Transaksi -->
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-dark text-white py-3 px-4 rounded-top-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold"><i class="fa-solid fa-file-invoice me-2 text-primary"></i> 1. Rincian Utama Transaksi</span>
                        <span class="badge bg-secondary font-mono">{{ $autoNumber }}</span>
                    </div>
                </div>
                <div class="card-body p-4">
                    <div class="row g-3">
                        <!-- Tipe Transaksi ditentukan oleh tombol yang dipilih -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark font-sm">Tipe Transaksi <span class="text-danger">*</span></label>
                            <input type="hidden" name="type" value="{{ $defaultType }}">
                            <div class="form-control bg-light fw-bold {{ $defaultType === 'income' ? 'text-success' : 'text-danger' }}">
                                <i class="fa-solid {{ $defaultType === 'income' ? 'fa-arrow-down-left' : 'fa-arrow-up-right' }} me-1"></i>
                                {{ $defaultType === 'income' ? 'Pemasukan' : 'Pengeluaran' }}
                            </div>
                        </div>

                        <!-- Tanggal Transaksi -->
                        <div class="col-md-3">
                            <label class="form-label fw-bold text-dark font-sm">Tanggal Transaksi <span class="text-danger">*</span></label>
                            <input type="date" name="transaction_date" class="form-control" value="{{ old('transaction_date', date('Y-m-d')) }}" required>
                        </div>

                        <!-- Metode Pembayaran -->
                        <div class="col-md-3">
                            <label class="form-label fw-bold text-dark font-sm">Metode Pembayaran <span class="text-danger">*</span></label>
                            <select name="payment_method" class="form-select" required>
                                <option value="Bank Transfer" {{ old('payment_method') == 'Bank Transfer' ? 'selected' : '' }}>Transfer Bank (BCA / Mandiri)</option>
                                <option value="Cash" {{ old('payment_method') == 'Cash' ? 'selected' : '' }}>Tunai</option>
                                <option value="e-Wallet" {{ old('payment_method') == 'e-Wallet' ? 'selected' : '' }}>e-Wallet / QRIS</option>
                            </select>
                        </div>

                        <!-- Kategori Akun (COA) -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark font-sm">Kategori Akun (COA) <span class="text-danger">*</span></label>
                            <select name="category_id" id="categorySelect" class="form-select smooth-dropdown category-filter-dropdown" data-placeholder="Pilih akun kategori..." required onchange="onCategoryChange()">
                                <option value="">-- Pilih Akun Kategori --</option>
                                @foreach($categories as $cat)
                                    <option value="{{ $cat->id }}" 
                                        data-type="{{ $cat->type }}"
                                        data-code="{{ $cat->code }}"
                                        data-nominative="{{ $cat->requires_nominative ? '1' : '0' }}"
                                        data-deductible="{{ $cat->is_tax_deductible ? '1' : '0' }}"
                                        {{ old('category_id') == $cat->id ? 'selected' : '' }}>
                                        [{{ $cat->code }}] {{ $cat->name }} {{ $cat->type == 'expense' ? ($cat->is_tax_deductible ? '(Dapat dikurangkan)' : '(Koreksi fiskal)') : '' }}
                                    </option>
                                @endforeach
                            </select>
                            <div id="categoryBadgeInfo" class="mt-2 font-xs"></div>
                        </div>

                        <!-- Nominal Transaksi -->
                        <div class="col-md-6">
                            <label class="form-label fw-bold text-dark font-sm">Nominal Jumlah ({{ \App\Models\Setting::get('currency_symbol', 'Rp') }}) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <span class="input-group-text bg-light fw-bold">{{ \App\Models\Setting::get('currency_symbol', 'Rp') }}</span>
                                <input type="number" name="amount" id="amountInput" class="form-control form-control-lg fw-bold" placeholder="0" min="1" step="any" value="{{ old('amount') }}" required>
                            </div>
                        </div>

                        <!-- Deskripsi / Keterangan -->
                        <div class="col-md-8">
                            <label class="form-label fw-bold text-dark font-sm">Keterangan / Uraian Transaksi</label>
                            <textarea name="description" class="form-control" rows="2" placeholder="Contoh: Pembelian Kertas A4 & Tinta Printer Kantor Cabang">{{ old('description') }}</textarea>
                        </div>

                        <!-- Upload Bukti Struk/Nota -->
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark font-sm">Upload Bukti Struk / Nota</label>
                            <input type="file" name="receipt_file" class="form-control" accept="image/*,.pdf">
                            <small class="text-muted font-xs d-block mt-1">Format: JPG, PNG, PDF (Maks. 5 MB)</small>
                        </div>

                    </div>
                </div>
            </div>

            <!-- Section 2: Khusus Lampiran Nominatif Entertainment (DJP SPT Tahunan) -->
            <div id="entertainmentSection" class="card border-0 shadow-sm mb-4 border-start border-4 border-warning" style="display: none;">
                <div class="card-header bg-warning bg-opacity-10 py-3 px-4">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold text-dark">
                            <i class="fa-solid fa-champagne-glasses text-warning me-2"></i> 2. Lampiran Khusus: Daftar Nominatif Jamuan (DJP)
                        </span>
                        <span class="badge bg-warning text-dark font-xs">Wajib Menurut Peraturan Dirjen Pajak</span>
                    </div>
                </div>
                <div class="card-body p-4">
                    <p class="text-muted font-sm mb-3">
                        <i class="fa-solid fa-circle-info text-primary me-1"></i> Biaya jamuan dapat diakui sebagai pengurang pajak jika dilengkapi dengan Daftar Nominatif pihak ketiga yang dijamu.
                    </p>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark font-sm">Tanggal Acara / Kegiatan</label>
                            <input type="date" name="event_date" class="form-control" value="{{ old('event_date', date('Y-m-d')) }}">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-bold text-dark font-sm">Tempat / Lokasi Jamuan</label>
                            <input type="text" name="location" class="form-control" placeholder="Contoh: Restoran Plataran Menteng, Jakarta Pusat" value="{{ old('location') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark font-sm">Nama Relasi / Pihak Ketiga</label>
                            <input type="text" name="attendee_name" id="attendee_name" class="form-control" placeholder="Nama Tamu yang dijamu" value="{{ old('attendee_name') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark font-sm">Perusahaan / Instansi Relasi</label>
                            <input type="text" name="attendee_company" class="form-control" placeholder="Nama Perusahaan Relasi" value="{{ old('attendee_company') }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-dark font-sm">Posisi / Jabatan</label>
                            <input type="text" name="attendee_position" class="form-control" placeholder="Contoh: Direktur Operasional" value="{{ old('attendee_position') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-bold text-dark font-sm">Tujuan Acara / Hubungan Bisnis</label>
                            <input type="text" name="purpose" class="form-control" placeholder="Contoh: Pembahasan Perpanjangan Kontrak Kerjasama Pengadaan Barang Tahunan" value="{{ old('purpose') }}">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Action Buttons -->
            <div class="mt-4 pt-3 border-top d-flex justify-content-end align-items-center gap-2 form-actions mb-5">
                <a href="{{ route('transactions.index') }}" class="btn btn-secondary px-4">Batal</a>
                <button type="submit" class="btn btn-primary px-5 shadow-sm">
                    <i class="fa-solid fa-save me-1.5"></i> Simpan Transaksi Keuangan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function onCategoryChange() {
        var selectedOpt = $('#categorySelect').find(':selected');
        var code = selectedOpt.data('code');
        var requiresNominative = String(selectedOpt.data('nominative')) === '1';
        var isDeductible = selectedOpt.data('deductible');
        var catType = selectedOpt.data('type');

        if (!selectedOpt.val()) {
            $('#categoryBadgeInfo').html('');
            $('#entertainmentSection').hide();
            return;
        }

        if (catType === 'expense') {
            if (isDeductible == '1') {
                $('#categoryBadgeInfo').html('<span class="badge bg-primary-subtle text-primary border border-primary-subtle"><i class="fa-solid fa-check me-1"></i> Beban yang dapat dikurangkan dari penghasilan kena pajak</span>');
            } else {
                $('#categoryBadgeInfo').html('<span class="badge bg-warning-subtle text-dark border border-warning-subtle"><i class="fa-solid fa-triangle-exclamation me-1 text-warning"></i> Koreksi fiskal positif pada SPT Tahunan</span>');
            }
        } else {
            $('#categoryBadgeInfo').html('<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fa-solid fa-arrow-down-left me-1"></i> Pendapatan Usaha Bruto</span>');
        }

        // Jika kode 5-201 (Entertainment / Jamuan)
        if (requiresNominative) {
            $('#entertainmentSection').show();
        } else {
            $('#entertainmentSection').hide();
        }
    }

    $(document).ready(function() {
        onCategoryChange();
    });
</script>
@endpush
