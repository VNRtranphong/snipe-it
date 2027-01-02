<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Gọi API spare part của budget app (cùng server). Mọi lệnh ghi đều có
 * external_id nên gọi lại nhiều lần không bị ghi trùng bên budget app.
 */
class BudgetAppClient
{
    public function isEnabled(): bool
    {
        return filled(config('budget.token')) && filled(config('budget.url'));
    }

    protected function request(): PendingRequest
    {
        return Http::withToken((string) config('budget.token'))
            ->acceptJson()
            ->timeout((int) config('budget.timeout'));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws \RuntimeException khi budget app trả lỗi hoặc không gọi được
     */
    public function get(string $path, array $query = []): array
    {
        $response = $this->request()->get(config('budget.url').'/api/v1/'.ltrim($path, '/'), $query);

        if (! $response->successful()) {
            throw new \RuntimeException('Budget app GET '.$path.' lỗi '.$response->status().': '.$response->body());
        }

        return (array) $response->json();
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed> kèm khoá `_status` là mã HTTP
     *
     * @throws \RuntimeException khi không gọi được hoặc budget app trả lỗi 5xx
     */
    public function post(string $path, array $payload = []): array
    {
        $response = $this->request()->post(config('budget.url').'/api/v1/'.ltrim($path, '/'), $payload);

        if ($response->serverError()) {
            throw new \RuntimeException('Budget app POST '.$path.' lỗi '.$response->status().': '.$response->body());
        }

        return ['_status' => $response->status()] + (array) $response->json();
    }

    /**
     * Các lần xuất spare part bên budget app đã gắn vào một thiết bị
     * Snipe-IT (costs kind='suachua' có asset_id). Dùng để gắn vào
     * maintenance của đúng thiết bị đó.
     *
     * @return array<int, array<string, mixed>>
     */
    public function assetSpareUsage(string $assetTag): array
    {
        if (trim($assetTag) === '') {
            return [];
        }

        return $this->get('asset-spare-usage', ['asset_tag' => $assetTag])['rows'] ?? [];
    }

    /**
     * Toàn bộ part (cả kho kế toán lẫn kho kỹ thuật), tự lật trang. Truyền
     * `sp` / `tb` / `vt` để chỉ lấy một loại hàng.
     *
     * @return array<int, array<string, mixed>>
     */
    public function allParts(?string $kind = null): array
    {
        $rows = [];
        $offset = 0;

        do {
            $page = $this->get('spare-parts', array_filter(['kind' => $kind, 'limit' => 500, 'offset' => $offset], fn ($v) => $v !== null));
            $rows = array_merge($rows, $page['rows'] ?? []);
            $offset += 500;
        } while ($offset < (int) ($page['total'] ?? 0));

        return $rows;
    }
}
