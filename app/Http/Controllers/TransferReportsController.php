<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\MaintenanceForms\TransferReportService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * "Điều chuyển thiết bị": device moves from the history + "Biên bản điều
 * chuyển, bàn giao nội bộ" (P.QA-QT08-BM01). Viewing is open to every
 * logged-in user; creating / editing biên bản needs asset edit rights.
 */
class TransferReportsController extends Controller
{
    public function __construct(private TransferReportService $transfers)
    {
        parent::__construct();
    }

    public function index(Request $request): View
    {
        $today = Carbon::now();
        $filters = [
            'from' => $this->date($request->query('from'), $today->copy()->subDays(30)),
            'to' => $this->date($request->query('to'), $today),
            'site_from' => trim((string) $request->query('site_from', '')),
            'site_to' => trim((string) $request->query('site_to', '')),
            'q' => trim((string) $request->query('q', '')),
            // default: only moves between two different cinemas
            'cross' => $request->has('from') ? $request->boolean('cross') : true,
            'pending' => $request->boolean('pending'),
            'doc_status' => (string) $request->query('doc_status', ''),
            'doc_q' => trim((string) $request->query('doc_q', '')),
        ];

        $moves = $this->transfers->moves($filters);
        $allMoves = ($filters['site_from'] || $filters['site_to'] || $filters['q'] || $filters['pending'])
            ? $this->transfers->moves(array_merge($filters, ['site_from' => '', 'site_to' => '', 'q' => '', 'pending' => false]))
            : $moves;
        $documents = $this->transfers->documents(['status' => $filters['doc_status'], 'q' => $filters['doc_q']], $today);
        $allDocs = $filters['doc_status'] || $filters['doc_q'] ? $this->transfers->documents([], $today) : $documents;

        $sites = [];
        foreach ($allMoves as $m) {
            $sites[$m['from']['site']] = true;
            $sites[$m['to']['site']] = true;
        }
        unset($sites['']);
        $sites = array_keys($sites);
        natcasesort($sites);

        return view('transfers.index', [
            'ready' => TransferReportService::ready(),
            'filters' => $filters,
            'moves' => $moves,
            'documents' => $documents,
            'sites' => array_values($sites),
            'stats' => [
                'moves' => count($allMoves),
                'pending' => count(array_filter($allMoves, fn ($m) => $m['document'] === null)),
                'open' => count(array_filter($allDocs, fn ($d) => $d['status'] === 'open')),
                'overdue' => count(array_filter($allDocs, fn ($d) => $d['overdue'])),
            ],
            'canEdit' => (bool) $request->user()?->can('update', Asset::class),
        ]);
    }

    public function create(Request $request): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $validated = $request->validate([
            'log_ids' => 'required|array|min:1',
            'log_ids.*' => 'integer',
        ], ['log_ids.required' => 'Chọn ít nhất 1 lần điều chuyển.']);

        try {
            $id = $this->transfers->createFromMoves($validated['log_ids'], $request->user()?->id);
        } catch (\Throwable $e) {
            Log::warning('Transfer document create failed: '.$e->getMessage());

            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('transfers.edit', $id)->with('success', 'Đã lập biên bản. Điền người giao / người nhận, lý do rồi bấm Lưu.');
    }

    public function createEmpty(Request $request): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $validated = $request->validate([
            'from_site' => 'nullable|string|max:191',
            'to_site' => 'nullable|string|max:191',
            'doc_date' => 'nullable|date',
        ]);
        try {
            $id = $this->transfers->createEmpty((string) ($validated['from_site'] ?? ''), (string) ($validated['to_site'] ?? ''),
                ! empty($validated['doc_date']) ? Carbon::parse($validated['doc_date']) : Carbon::now(), $request->user()?->id);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('transfers.edit', $id)->with('success', 'Đã tạo biên bản trống. Thêm thiết bị bằng mã tài sản hoặc serial.');
    }

    public function edit(Request $request, int $document): View|RedirectResponse
    {
        $data = $this->transfers->document($document);
        if ($data === null) {
            return redirect()->route('transfers.index')->with('error', 'Không tìm thấy biên bản.');
        }

        return view('transfers.edit', $data + [
            'canEdit' => (bool) $request->user()?->can('update', Asset::class),
            'entities' => TransferReportService::ENTITIES,
            'maxItems' => TransferReportService::MAX_ITEMS,
        ]);
    }

    public function update(Request $request, int $document): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $validated = $request->validate([
            'doc' => 'required|array',
            'doc.doc_date' => 'required|date',
            'items' => 'nullable|array',
        ]);
        try {
            // validated() keeps only doc.doc_date (the one nested rule): take the whole header from the request.
            $this->transfers->update($document, (array) $request->input('doc', []), (array) ($validated['items'] ?? []), $request->user()?->id);
        } catch (\Throwable $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        // "Lưu & xuất Excel": save first, then download what was just saved.
        if ($request->boolean('export')) {
            return redirect()->route('transfers.export', $document);
        }

        return redirect()->route('transfers.edit', $document)->with('success', 'Đã lưu biên bản.');
    }

    public function addAssets(Request $request, int $document): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $validated = $request->validate(['codes' => 'required|string|max:2000']);
        try {
            $result = $this->transfers->addAssets($document, $validated['codes']);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
        $msg = 'Đã thêm '.$result['added'].' thiết bị.';
        if ($result['missing']) {
            $msg .= ' Không tìm thấy: '.implode(', ', $result['missing']).'.';
        }

        return redirect()->route('transfers.edit', $document)->with($result['missing'] ? 'warning' : 'success', $msg);
    }

    public function returned(Request $request, int $document): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        $this->transfers->setReturned($document, $request->boolean('returned'), $request->user()?->id);

        return redirect()->back()->with('success', $request->boolean('returned') ? 'Đã đánh dấu nhận lại bản ký.' : 'Đã chuyển về "chờ nhận lại bản ký".');
    }

    public function destroy(Request $request, int $document): RedirectResponse
    {
        $this->authorize('update', Asset::class);
        try {
            $this->transfers->delete($document);
        } catch (\Throwable $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('transfers.index')->with('success', 'Đã xóa biên bản.');
    }

    public function export(int $document): BinaryFileResponse|RedirectResponse
    {
        $data = $this->transfers->document($document);
        if ($data === null) {
            return redirect()->route('transfers.index')->with('error', 'Không tìm thấy biên bản.');
        }
        $template = resource_path('templates/transfers/BB_Dieu_chuyen.xlsx');
        if (! is_file($template)) {
            return redirect()->route('transfers.edit', $document)
                ->with('error', 'Không tìm thấy file mẫu '.$template.' trên server (chưa pull file BB_Dieu_chuyen.xlsx?).');
        }
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'bbdc_'.Str::random(16).'.xlsx';
        try {
            TransferReportService::export($data, $template, $path);
        } catch (\Throwable $e) {
            Log::error('Transfer export failed: '.$e->getMessage(), ['exception' => $e]);
            @unlink($path);

            // Show the real reason instead of a blank error page.
            return redirect()->route('transfers.edit', $document)
                ->with('error', 'Không xuất được file Excel: '.$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().')');
        }

        return response()->download($path, TransferReportService::fileName($data['doc']))->deleteFileAfterSend(true);
    }

    private function date(mixed $value, Carbon $default): string
    {
        try {
            return $value ? Carbon::parse((string) $value)->format('Y-m-d') : $default->format('Y-m-d');
        } catch (\Throwable $e) {
            return $default->format('Y-m-d');
        }
    }
}
