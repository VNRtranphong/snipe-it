<?php

namespace App\Http\Controllers\Components;

use App\Http\Controllers\Controller;
use App\Models\Component;
use App\Services\BudgetAppClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Gợi ý part có sẵn bên budget app cho form tạo/sửa Component, để chọn mã
 * (Serial) đã có thay vì tạo trùng. Token budget app chỉ nằm phía server.
 */
class BudgetPartsController extends Controller
{
    /**
     * @return JsonResponse danh sách tối đa 20 part khớp từ khóa `q`
     */
    public function __invoke(Request $request, BudgetAppClient $budget): JsonResponse
    {
        $this->authorize('create', Component::class);

        if (! $budget->isEnabled()) {
            return response()->json(['enabled' => false, 'rows' => []]);
        }

        try {
            $result = $budget->get('spare-parts', ['q' => trim((string) $request->input('q')), 'limit' => 20]);
        } catch (\Throwable $e) {
            Log::warning('Budget app: không lấy được gợi ý part. '.$e->getMessage());

            return response()->json(['enabled' => true, 'error' => true, 'rows' => []]);
        }

        $rows = collect($result['rows'] ?? [])->map(fn (array $part): array => [
            'name' => $part['name'],
            'part_code' => $part['part_code'],
            'kind' => $part['kind'] ?? 'sp',
            'warehouse' => $part['warehouse'],
            'stock' => $part['stock'],
            'price' => $part['price'],
            'brand' => $part['brand'],
            'model' => $part['model'],
        ])->values();

        return response()->json(['enabled' => true, 'rows' => $rows]);
    }
}
