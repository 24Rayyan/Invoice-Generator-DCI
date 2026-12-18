<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\DocumentItem;
use App\Models\Setting;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\TransactionService;
use App\Services\ProjectMarginService;
use App\Services\CoretaxXmlService;
use App\Services\ActivityLogger;
use App\Exports\CoretaxFkExport;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    protected TransactionService $transactionService;

    public function __construct(TransactionService $transactionService)
    {
        $this->transactionService = $transactionService;
    }

    // METHOD BARU: Untuk Halaman Super Dashboard Mini ERP
    public function dashboard()
    {
        $setting = Setting::getSetting();

        // 1. Total Omset (Invoice Lunas / PAID)
        $totalOmset = Document::where('type', 'INVOICE')
                              ->where('status', 'PAID')
                              ->sum('total_amount');

        // 2. Total Piutang (Invoice Terkirim Belum Dibayar / SENT)
        $totalPiutang = Document::where('type', 'INVOICE')
                                ->where('status', 'SENT')
                                ->sum('total_amount');

        // 3. Total Pengeluaran Kas (Expenses)
        $totalExpense = Transaction::where('type', 'expense')->sum('amount');

        // 4. Laba Bersih Komersial
        $totalIncome = Transaction::where('type', 'income')->sum('amount');
        $netProfit = $totalIncome - $totalExpense;

        // 5. Dokumen terbaru untuk ringkasan dashboard
        $recentDocuments = Document::with('customer')
            ->latest()
            ->take(4)
            ->get();

        // 6. Pengeluaran kas terbaru untuk ringkasan dashboard
        $recentTransactions = Transaction::with('category')
            ->where('type', 'expense')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->take(5)
            ->get();

        return view('dashboard', compact(
            'setting',
            'totalOmset', 
            'totalPiutang', 
            'totalExpense',
            'netProfit',
            'recentDocuments',
            'recentTransactions'
        ));
    }

    // Helper privat konversi bulan ke Romawi
    private function getRomanMonth($month)
    {
        $romans = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
            7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'
        ];
        return $romans[(int)$month] ?? 'I';
    }

    // Helper Auto-Generate Nomor Dokumen
    private function generateDocumentNumber($type = 'INVOICE')
    {
        $setting = Setting::getSetting();
        $currentMonth = date('n'); // 1 - 12
        $currentYear = date('Y');  // Tahun Berjalan (2026)
        $romanMonth = $this->getRomanMonth($currentMonth);
        
        $prefix = ($type == 'PO') ? ($setting->po_prefix ?: 'PO') : ($setting->invoice_prefix ?: 'INV');
        $searchPattern = "%/{$prefix}/{$romanMonth}/{$currentYear}";

        $lastDoc = Document::where('document_number', 'LIKE', $searchPattern)
                           ->orderBy('id', 'desc')
                           ->first();

        if ($lastDoc) {
            $parts = explode('/', $lastDoc->document_number);
            $lastNumber = intval($parts[0]);
            $nextNumber = str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
        } else {
            $nextNumber = '001';
        }

        return "{$nextNumber}/{$prefix}/{$romanMonth}/{$currentYear}";
    }

    private function generateAuxiliaryDocumentNumber(string $column, string $prefix, string $date): string
    {
        $documentDate = Carbon::parse($date);
        $romanMonth = $this->getRomanMonth($documentDate->month);
        $searchPattern = "%/{$prefix}/{$romanMonth}/{$documentDate->year}";

        $lastDocument = Document::where($column, 'LIKE', $searchPattern)
            ->orderByDesc('id')
            ->first([$column]);

        $lastNumber = $lastDocument ? (int) explode('/', $lastDocument->{$column})[0] : 0;

        return str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT)
            . "/{$prefix}/{$romanMonth}/{$documentDate->year}";
    }

    public function index(Request $request)
    {
        return $this->documentList($request, 'INVOICE');
    }

    public function purchaseOrders(Request $request)
    {
        return $this->documentList($request, 'PO');
    }

    private function documentList(Request $request, string $documentType)
    {
        // Filter hanya menerima string; input array (mis. ?period[]=x) dibuang agar tidak 500.
        foreach (['period', 'status'] as $filter) {
            if (is_array($request->input($filter))) {
                $request->query->remove($filter);
                $request->request->remove($filter);
            }
        }

        $setting = Setting::getSetting();

        $query = Document::with(['customer', 'items', 'generatedInvoice']);
        if ($documentType === 'PO') {
            $query->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $query->latest('date');
        }

        // 1. Filter Berdasarkan Periode (YYYY-MM)
        if ($request->filled('period') && is_string($request->period)) {
            $parts = explode('-', $request->period);
            if (count($parts) === 2) {
                $year = $parts[0];
                $month = sprintf('%02d', $parts[1]);

                $driver = DB::connection()->getDriverName();

                if ($driver === 'sqlite') {
                    $query->whereRaw("strftime('%Y', date) = ?", [$year])
                          ->whereRaw("strftime('%m', date) = ?", [$month]);
                } else {
                    $query->whereYear('date', $year)
                          ->whereMonth('date', $month);
                }
            }
        }

        // 2. Filter Berdasarkan Status (DRAFT, SENT, PAID)
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $query->where('type', $documentType);

        $documents = $query->get();

        // 3. Mengambil Option Daftar Bulan Unik
        $availableMonths = Document::query()
            ->whereNotNull('date')
            ->select('date')
            ->orderBy('date', 'desc')
            ->get()
            ->map(function ($doc) {
                $date = $doc->date instanceof Carbon ? $doc->date : Carbon::parse($doc->date);
                return (object) [
                    'year'  => $date->format('Y'),
                    'month' => $date->format('m'),
                    'value' => $date->format('Y-m'),
                    'label' => $date->translatedFormat('F Y'),
                ];
            })
            ->unique('value')
            ->values();

        $indexRoute = $documentType === 'PO' ? 'purchase-orders.index' : 'documents.index';

        return view('documents.index', compact('documents', 'availableMonths', 'documentType', 'indexRoute', 'setting'));
    }

    public function show(Document $document)
    {
        $document->load(['customer', 'project', 'items', 'sourcePurchaseOrder']);
        $setting = Setting::getSetting();
        $canViewInvoiceMargin = $document->type === 'INVOICE'
            && auth()->user()->hasAccess('invoice_margin');
        if ($canViewInvoiceMargin) {
            $document->load('directExpenses.category');
        }

        $margin = null;
        if ($canViewInvoiceMargin) {
            $marginService = app(ProjectMarginService::class);
            $margin = $document->project
                ? $marginService->forProject($document->project)
                : $marginService->forInvoice($document);
        }
        $unallocatedExpenses = $canViewInvoiceMargin
            ? Transaction::with('category')
                ->expense()
                ->unallocated()
                ->orderByDesc('transaction_date')
                ->orderByDesc('id')
                ->get()
            : collect();

        $indexRoute = $document->type === 'PO' ? 'purchase-orders.index' : 'documents.index';

        return view('documents.show', compact('document', 'setting', 'margin', 'unallocatedExpenses', 'canViewInvoiceMargin', 'indexRoute'));
    }

    public function create()
    {
        $setting = Setting::getSetting();
        $customers = Customer::all();
        $autoInvoiceNumber = $this->generateDocumentNumber('INVOICE');
        $autoPoNumber = $this->generateDocumentNumber('PO');
        $documentType = request()->query('type') === 'PO' ? 'PO' : 'INVOICE';
        $doc = null;
        $sourcePo = null;

        $indexRoute = $documentType === 'PO' ? 'purchase-orders.index' : 'documents.index';

        return view('documents.create', compact('customers', 'autoInvoiceNumber', 'autoPoNumber', 'documentType', 'indexRoute', 'setting', 'doc', 'sourcePo'));
    }

    public function createInvoiceFromPurchaseOrder(Document $document)
    {
        abort_unless($document->type === 'PO', 404);

        if ($document->generatedInvoice()->exists()) {
            $invoice = $document->generatedInvoice()->firstOrFail();

            return redirect()->route('documents.show', $invoice)
                ->with('success', 'PO ini sudah memiliki Invoice.');
        }

        $document->load(['customer', 'items']);
        $setting = Setting::getSetting();
        $customers = Customer::orderBy('name')->get();
        $autoInvoiceNumber = $this->generateDocumentNumber('INVOICE');
        $autoPoNumber = $this->generateDocumentNumber('PO');
        $documentType = 'INVOICE';
        $doc = $document;
        $sourcePo = $document;
        $indexRoute = 'documents.index';

        return view('documents.create', compact('customers', 'autoInvoiceNumber', 'autoPoNumber', 'documentType', 'indexRoute', 'setting', 'doc', 'sourcePo'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'customer_id'          => 'required|exists:customers,id',
            'source_po_id'         => [
                'nullable',
                'integer',
                Rule::exists('documents', 'id')->where('type', 'PO'),
                Rule::unique('documents', 'source_po_id'),
            ],
            'project_id'           => 'prohibited',
            'type'                 => 'required|in:INVOICE,PO',
            'document_number'      => 'required|unique:documents,document_number',
            'description'          => 'nullable|string|max:2000',
            'price_mode'           => $request->type === 'INVOICE' ? 'required|in:exclusive,inclusive' : 'nullable|in:exclusive,inclusive',
            'item_desc'            => 'required|array|min:1|max:200',
            'item_desc.*'          => 'required|string|max:1000',
            'item_type'            => $request->type === 'INVOICE'
                ? 'required|array|size:' . $this->itemCount($request)
                : 'nullable|array',
            'item_type.*'          => $request->type === 'INVOICE' ? 'required|in:A,B' : 'nullable|in:A,B',
            'item_notes'           => 'nullable|array',
            'item_notes.*'         => 'nullable|string|max:2000',
            'item_qty'             => 'required|array|size:'.$this->itemCount($request),
            'item_qty.*'           => 'required|numeric|min:0.01|max:1000000',
            'item_unit'            => $request->type === 'PO' ? 'nullable|array' : 'required|array|size:'.$this->itemCount($request),
            'item_unit.*'          => $request->type === 'PO' ? 'nullable|string' : 'required|string',
            'item_price'           => $request->type === 'PO' ? 'nullable|array' : 'required|array|size:'.$this->itemCount($request),
            'item_price.*'         => $request->type === 'PO' ? 'nullable|numeric|min:0|max:100000000000' : 'required|numeric|min:0|max:100000000000',
            'rounding_discount'    => 'nullable|numeric|min:0|max:100000000000000',
            'tax_transaction_code' => 'nullable|string|max:10',
            'tax_invoice_date'     => 'nullable|date',
            'payment_note'         => 'nullable|string',
        ], [
            'source_po_id.unique' => 'PO ini sudah memiliki Invoice.',
        ]);

        $setting = Setting::getSetting();
        $customer = Customer::find($request->customer_id);

        $taxRate = ($setting->enable_tax ?? true) ? (($setting->default_tax_rate ?? 11) / 100) : 0;
        $amounts = $this->calculateDocumentAmounts($request, $taxRate);

        $transactionCode = $request->tax_transaction_code 
            ?: ($customer?->default_tax_transaction_code ?: '040');

        $documentDate = date('Y-m-d');
        $documentData = [
            'customer_id'          => $request->customer_id,
            'project_id'           => null,
            'type'                 => $request->type,
            'document_number'      => $request->document_number,
            'description'          => $request->type === 'PO' ? $request->description : null,
            'date'                 => $documentDate,
            'total_amount'         => $amounts['total'],
            'discount'             => 0,
            'rounding_discount'    => $amounts['rounding_discount'],
            'price_includes_tax'   => $request->type === 'INVOICE' && $request->input('price_mode') === 'inclusive',
            'tax_transaction_code' => $transactionCode,
            'tax_invoice_date'     => $request->tax_invoice_date ?? date('Y-m-d'),
            'payment_note'         => $request->type === 'INVOICE' && filled($request->payment_note)
                ? $request->payment_note
                : ($request->type === 'INVOICE' ? ($setting->receipt_footer_notes ?: null) : null),
            'source_po_id'         => $request->type === 'INVOICE' ? $request->input('source_po_id') : null,
        ];
        if ($request->type === 'INVOICE') {
            $documentData['delivery_note_number'] = $this->generateAuxiliaryDocumentNumber(
                'delivery_note_number',
                $setting->delivery_note_prefix ?: 'SJ',
                $documentDate
            );
            $documentData['receipt_number'] = $this->generateAuxiliaryDocumentNumber(
                'receipt_number',
                $setting->kwitansi_prefix ?: 'KWT',
                $documentDate
            );
        }

        $document = DB::transaction(function () use ($documentData, $amounts) {
            $document = Document::create($documentData);

            foreach ($amounts['items'] as $item) {
                DocumentItem::create(array_merge($item, ['document_id' => $document->id]));
            }

            return $document;
        });

        return redirect()->route($request->type === 'PO' ? 'purchase-orders.index' : 'documents.index')
            ->with('success', 'Dokumen berhasil dibuat');
    }

    /** Jumlah baris item yang dikirim; aman terhadap input non-array. */
    private function itemCount(Request $request): int
    {
        $items = $request->input('item_desc');

        return is_array($items) ? count($items) : 0;
    }

    private function calculateDocumentAmounts(Request $request, float $taxRate): array
    {
        $items = [];
        $gross = 0;
        $priceIncludesTax = $request->type === 'INVOICE' && $request->input('price_mode') === 'inclusive';

        foreach ($request->item_desc as $index => $description) {
            $qty = (float) $request->item_qty[$index];
            $price = $request->type === 'PO' ? 0 : (float) $request->item_price[$index];
            if ($priceIncludesTax && $taxRate > 0) {
                $price /= 1 + $taxRate;
            }
            $price = round($price, 2);
            $subtotal = round($qty * $price, 2);
            $gross += $subtotal;

            $items[] = [
                'description' => $description,
                'item_type'   => $request->type === 'INVOICE' ? $request->item_type[$index] : null,
                'notes'       => $request->item_notes[$index] ?? null,
                'qty'         => $qty,
                'unit'        => $request->type === 'PO' ? 'Pcs' : ($request->item_unit[$index] ?? 'Pcs'),
                'price'       => $price,
                'subtotal'    => $subtotal,
            ];
        }

        $net = round($gross, 2);
        $tax = round($net * $taxRate, 2);
        $totalBeforeRounding = round($net + $tax, 2);
        $roundingDiscount = $request->type === 'PO' ? 0 : round((float) ($request->input('rounding_discount') ?? 0), 2);
        if ($roundingDiscount > $totalBeforeRounding) {
            throw ValidationException::withMessages([
                'rounding_discount' => 'Diskon pembulatan tidak boleh melebihi total DPP + PPN.',
            ]);
        }

        return [
            'items' => $items,
            'rounding_discount' => $roundingDiscount,
            'total' => round($totalBeforeRounding - $roundingDiscount, 2),
        ];
    }

    public function edit(Document $document)
    {
        // Jika status PAID, tolak akses edit dan redirect kembali
        if ($document->status === 'PAID') {
            return redirect()->route($document->type === 'PO' ? 'purchase-orders.index' : 'documents.index')
                ->with('error', 'Dokumen berstatus PAID sudah terkunci dan tidak dapat diubah.');
        }

        // Ambil data customers untuk dropdown pilihan customer
        $customers = Customer::orderBy('name', 'asc')->get();
        $projects = auth()->user()->hasAccess('projects')
            ? Project::activeForSelection($document->project_id)
            : collect();

        // Pastikan relasi items ter-load jika dibutuhkan di form edit
        $document->load('items');

        $indexRoute = $document->type === 'PO' ? 'purchase-orders.index' : 'documents.index';

        return view('documents.edit', compact('document', 'customers', 'projects', 'indexRoute'));
    }

    public function update(Request $request, $id)
    {
        $document = Document::findOrFail($id);
        $canManageProjects = auth()->user()->hasAccess('projects');
        $request->validate([
            'customer_id'          => 'required|exists:customers,id',
            'project_id'           => $canManageProjects ? 'nullable|integer|exists:projects,id' : 'prohibited',
            'type'                 => ['required', Rule::in([$document->type])],
            'document_number'      => 'required|unique:documents,document_number,' . $id,
            'description'          => 'nullable|string|max:2000',
            'price_mode'           => $request->type === 'INVOICE' ? 'required|in:exclusive,inclusive' : 'nullable|in:exclusive,inclusive',
            'status'               => 'required|in:DRAFT,SENT,PAID',
            'item_desc'            => 'required|array|min:1|max:200',
            'item_desc.*'          => 'required|string|max:1000',
            'item_type'            => $request->type === 'INVOICE'
                ? 'required|array|size:' . $this->itemCount($request)
                : 'nullable|array',
            'item_type.*'          => $request->type === 'INVOICE' ? 'required|in:A,B' : 'nullable|in:A,B',
            'item_notes'           => 'nullable|array',
            'item_notes.*'         => 'nullable|string|max:2000',
            'item_qty'             => 'required|array|size:'.$this->itemCount($request),
            'item_qty.*'           => 'required|numeric|min:0.01|max:1000000',
            'item_unit'            => $request->type === 'PO' ? 'nullable|array' : 'required|array|size:'.$this->itemCount($request),
            'item_unit.*'          => $request->type === 'PO' ? 'nullable|string' : 'required|string',
            'item_price'           => $request->type === 'PO' ? 'nullable|array' : 'required|array|size:'.$this->itemCount($request),
            'item_price.*'         => $request->type === 'PO' ? 'nullable|numeric|min:0|max:100000000000' : 'required|numeric|min:0|max:100000000000',
            'rounding_discount'    => 'nullable|numeric|min:0|max:100000000000000',
            'tax_transaction_code' => 'nullable|string|max:10',
            'tax_invoice_date'     => 'nullable|date',
            'payment_note'         => 'nullable|string',
        ]);

        $setting = Setting::getSetting();
        $taxRate = ($setting->enable_tax ?? true) ? (($setting->default_tax_rate ?? 11) / 100) : 0;
        $amounts = $this->calculateDocumentAmounts($request, $taxRate);

        $document->items()->delete();
        foreach ($amounts['items'] as $item) {
            DocumentItem::create(array_merge($item, ['document_id' => $document->id]));
        }

        $documentData = [
            'customer_id'          => $request->customer_id,
            'project_id'           => $request->type === 'INVOICE'
                ? ($canManageProjects ? $request->project_id : $document->project_id)
                : null,
            'type'                 => $request->type,
            'source_po_id'         => $request->type === 'INVOICE' ? $document->source_po_id : null,
            'document_number'      => $request->document_number,
            'description'          => $request->type === 'PO' ? $request->description : null,
            'status'               => $request->status,
            'total_amount'         => $amounts['total'],
            'discount'             => 0,
            'rounding_discount'    => $amounts['rounding_discount'],
            'price_includes_tax'   => $request->type === 'INVOICE' && $request->input('price_mode') === 'inclusive',
            'tax_transaction_code' => $request->tax_transaction_code ?? $document->tax_transaction_code ?? '040',
            'tax_invoice_date'     => $request->tax_invoice_date ?? $document->tax_invoice_date ?? $document->date,
            'payment_note'         => $request->type === 'INVOICE' && filled($request->payment_note)
                ? $request->payment_note
                : ($request->type === 'INVOICE' ? ($setting->receipt_footer_notes ?: null) : null),
        ];
        if ($request->type === 'INVOICE') {
            $documentData['delivery_note_number'] = $document->delivery_note_number
                ?: $this->generateAuxiliaryDocumentNumber('delivery_note_number', $setting->delivery_note_prefix ?: 'SJ', $document->date);
            $documentData['receipt_number'] = $document->receipt_number
                ?: $this->generateAuxiliaryDocumentNumber('receipt_number', $setting->kwitansi_prefix ?: 'KWT', $document->date);
        }
        $document->update($documentData);

        // Auto-sync transaksi kas jika status berubah menjadi PAID atau sebaliknya
        $this->transactionService->syncInvoicePaidTransaction($document);

        return redirect()->route($document->type === 'PO' ? 'purchase-orders.index' : 'documents.index')
            ->with('success', 'Dokumen berhasil diperbarui');
    }

    // Ubah Status Cepat via AJAX
    public function updateStatus(Request $request, $id)
    {
        $request->validate([
            'status' => 'required|in:DRAFT,SENT,PAID'
        ]);

        $document = Document::with('customer')->findOrFail($id);
        $document->update([
            'status' => $request->status
        ]);

        // Auto-sync transaksi kas jika status PAID
        $this->transactionService->syncInvoicePaidTransaction($document);

        return response()->json([
            'success' => true,
            'message' => 'Status dokumen ' . $document->document_number . ' berhasil diubah menjadi ' . $request->status
        ]);
    }

    // Duplicate / Copy Dokumen
    public function duplicate($id)
    {
        $setting = Setting::getSetting();
        $sourceDoc = Document::with('items')->findOrFail($id);
        $customers = Customer::all();
        
        $autoInvoiceNumber = $this->generateDocumentNumber('INVOICE');
        $autoPoNumber = $this->generateDocumentNumber('PO');

        $indexRoute = $sourceDoc->type === 'PO' ? 'purchase-orders.index' : 'documents.index';

        return view('documents.create_duplicate', compact('sourceDoc', 'customers', 'autoInvoiceNumber', 'autoPoNumber', 'indexRoute', 'setting'));
    }

    public function destroy($id)
    {
        $document = Document::findOrFail($id);
        
        // Hapus transaksi kas terkait jika ada
        if ($document->transaction) {
            $this->transactionService->deleteTransaction($document->transaction);
        }

        $document->delete();
        
        return redirect()->route($document->type === 'PO' ? 'purchase-orders.index' : 'documents.index')
            ->with('success', 'Dokumen berhasil dihapus');
    }

    // Export Faktur Pajak Keluaran (FK) ke XML Coretax DJP (v1.6.1)
    public function exportCoretaxXml(Request $request, CoretaxXmlService $xmlService)
    {
        $request->validate([
            'document_ids'     => 'required|array|min:1',
            'document_ids.*'   => 'exists:documents,id',
            'tax_invoice_date' => 'nullable|date',
        ]);

        $setting = Setting::getSetting();
        $documents = Document::with(['customer', 'items'])
            ->whereIn('id', $request->document_ids)
            ->where('type', 'INVOICE')
            ->get();

        if ($documents->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada dokumen Invoice yang valid untuk diekspor ke Coretax.');
        }

        if ($this->hasInvoiceItemsWithoutType($documents)) {
            return redirect()->back()->with('error', 'Lengkapi tipe Barang/Jasa pada semua item Invoice sebelum mengekspor Coretax.');
        }

        $customDate = $request->tax_invoice_date;
        $xmlContent = $xmlService->generateXml($documents, $setting, $customDate);
        $fileName = 'Coretax_FK_v1.6.1_' . date('Ymd_His') . '.xml';

        ActivityLogger::log(ActivityLog::ACTION_EXPORT, 'Invoicing & PO', 'Data faktur pajak Coretax diekspor ke XML.', [
            'format' => 'xml',
            'document_ids' => $documents->modelKeys(),
            'count' => $documents->count(),
        ]);

        return response($xmlContent, 200, [
            'Content-Type'        => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
        ]);
    }

    // Alias method untuk exportXml sesuai spesifikasi requirement
    public function exportXml(Request $request, CoretaxXmlService $xmlService)
    {
        return $this->exportCoretaxXml($request, $xmlService);
    }

    // Export Faktur Pajak Keluaran (FK) - Mendukung XML v1.6.1 & Excel (.xlsx)
    public function exportCoretax(Request $request, CoretaxXmlService $xmlService)
    {
        $request->validate([
            'document_ids'     => 'required|array|min:1',
            'document_ids.*'   => 'exists:documents,id',
            'tax_invoice_date' => 'nullable|date',
            'export_type'      => 'nullable|string|in:xml,xlsx,excel',
        ]);

        // Jika user memilih format XML
        if ($request->input('export_type') === 'xml' || $request->input('format') === 'xml') {
            return $this->exportCoretaxXml($request, $xmlService);
        }

        $setting = Setting::getSetting();
        $documents = Document::with(['customer', 'items'])
            ->whereIn('id', $request->document_ids)
            ->where('type', 'INVOICE')
            ->get();

        if ($documents->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada dokumen Invoice yang valid untuk diekspor ke Coretax.');
        }

        if ($this->hasInvoiceItemsWithoutType($documents)) {
            return redirect()->back()->with('error', 'Lengkapi tipe Barang/Jasa pada semua item Invoice sebelum mengekspor Coretax.');
        }

        $customDate = $request->tax_invoice_date;
        $fileName = 'Coretax_FK_Import_' . date('Ymd_His') . '.xlsx';

        $response = Excel::download(new CoretaxFkExport($documents, $setting, $customDate), $fileName);
        ActivityLogger::log(ActivityLog::ACTION_EXPORT, 'Invoicing & PO', 'Data faktur pajak Coretax diekspor ke Excel.', [
            'format' => 'xlsx',
            'document_ids' => $documents->modelKeys(),
            'count' => $documents->count(),
        ]);

        return $response;
    }

    private function hasInvoiceItemsWithoutType($documents): bool
    {
        return $documents->contains(function (Document $document) {
            return $document->items->contains(function (DocumentItem $item) {
                return ! in_array($item->item_type, ['A', 'B'], true);
            });
        });
    }

    // Download PDF Utama
    public function downloadPdf($id)
    {
        $document = Document::with(['customer', 'items'])->findOrFail($id);
        $setting = Setting::getSetting(); 
        
        if ($document->type == 'INVOICE') {
            $pdf = Pdf::loadView('exports.invoice_pdf', compact('document', 'setting'))
                      ->setPaper('a4', 'landscape');
        } else {
            $pdf = Pdf::loadView('exports.po_pdf', compact('document', 'setting'))
                      ->setPaper('a4', 'portrait');
        }
        
        $safeDocNumber = str_replace(['/', '\\'], '-', $document->document_number);
        $fileName = $document->type . '_' . $safeDocNumber . '.pdf';
        $response = $pdf->download($fileName);
        ActivityLogger::logForModel(
            ActivityLog::ACTION_DOWNLOAD,
            'Invoicing & PO',
            "User ".(auth()->user()->username ?? 'Sistem')." mengunduh PDF {$document->type} {$document->document_number}.",
            $document,
            ['format' => 'pdf']
        );

        return $response;
    }

    // Download Surat Jalan PDF
    public function downloadDeliveryNote($id)
    {
        $document = Document::with(['customer', 'items'])->findOrFail($id);
        $setting = Setting::getSetting(); 
        
        $pdf = Pdf::loadView('exports.delivery_note_pdf', compact('document', 'setting'))
                  ->setPaper('a4', 'landscape');
        
        $pdfDocumentNumber = $document->delivery_note_number ?: $document->document_number;
        $safeDocNumber = str_replace(['/', '\\'], '-', $pdfDocumentNumber);
        $fileName = 'SJ_' . $safeDocNumber . '.pdf';
        $response = $pdf->download($fileName);

        ActivityLogger::logForModel(ActivityLog::ACTION_DOWNLOAD, 'Invoicing & PO', "User ".(auth()->user()->username ?? 'Sistem')." mengunduh surat jalan {$document->document_number}.", $document, ['format' => 'pdf', 'document' => 'delivery_note']);

        return $response;
    }

    // Download Kwitansi PDF
    public function downloadKwitansi($id)
    {
        $document = Document::with(['customer', 'items'])->findOrFail($id);
        $setting = Setting::getSetting(); 
        
        $pdf = Pdf::loadView('exports.kwitansi_pdf', compact('document', 'setting'))
                  ->setPaper('a4', 'landscape');
        
        $pdfDocumentNumber = $document->receipt_number ?: $document->document_number;
        $safeDocNumber = str_replace(['/', '\\'], '-', $pdfDocumentNumber);
        $fileName = 'KWITANSI_' . $safeDocNumber . '.pdf';
        $response = $pdf->download($fileName);

        ActivityLogger::logForModel(ActivityLog::ACTION_DOWNLOAD, 'Invoicing & PO', "User ".(auth()->user()->username ?? 'Sistem')." mengunduh kwitansi {$document->document_number}.", $document, ['format' => 'pdf', 'document' => 'receipt']);

        return $response;
    }
}