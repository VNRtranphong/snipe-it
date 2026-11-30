@extends('layouts/default')

{{-- Chốt biên bản hàng loạt: liệt kê sự cố + bảo trì, chọn nhiều rồi chốt một lần --}}

@section('title')
    Chốt biên bản hàng loạt
    @parent
@stop

@section('content')
@php $fmt = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d/m/Y H:i') : ''; @endphp

@foreach (['success' => 'success', 'warning' => 'warning', 'error' => 'danger'] as $key => $cls)
    @if (session($key))
        <div class="alert alert-{{ $cls }}">{{ session($key) }}</div>
    @endif
@endforeach

<div class="box box-primary">
    <div class="box-header with-border">
        <h2 class="box-title"><i class="fas fa-lock" aria-hidden="true"></i> Chốt biên bản hàng loạt</h2>
    </div>
    <div class="box-body">
        <p class="text-muted" style="font-size:13px">
            Chốt biên bản = cấp số BBSC chính thức và lưu lại bản xuất tại thời điểm chốt. Sau khi chốt, tải về sẽ luôn ra đúng bản đã chốt, không đổi theo dữ liệu sau này. Chọn các phiếu cần chốt rồi bấm <strong>Chốt biên bản đã chọn</strong>.
        </p>

        {{-- Bộ lọc --}}
        <form method="GET" action="{{ route('incident-reports.batch-lock') }}" class="form-inline" style="margin-bottom:12px">
            <div class="form-group" style="margin-right:8px">
                <label for="bl-from">Từ</label>
                <input type="date" id="bl-from" name="from" class="form-control input-sm" value="{{ $filters['from']->format('Y-m-d') }}">
            </div>
            <div class="form-group" style="margin-right:8px">
                <label for="bl-to">đến</label>
                <input type="date" id="bl-to" name="to" class="form-control input-sm" value="{{ $filters['to']->format('Y-m-d') }}">
            </div>
            <div class="form-group" style="margin-right:8px">
                <label for="bl-site">Rạp</label>
                <select id="bl-site" name="site" class="form-control input-sm">
                    <option value="">Tất cả</option>
                    @foreach ($options['sites'] as $site)
                        <option value="{{ $site }}" @selected($site === $filters['site'])>{{ $site }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group" style="margin-right:8px">
                <label for="bl-kind">Loại</label>
                <select id="bl-kind" name="kind" class="form-control input-sm">
                    <option value="" @selected($kind === '')>Tất cả</option>
                    <option value="incident" @selected($kind === 'incident')>Sự cố</option>
                    <option value="maintenance" @selected($kind === 'maintenance')>Bảo trì / bảo dưỡng</option>
                </select>
            </div>
            <div class="form-group" style="margin-right:8px">
                <label for="bl-show">Hiện</label>
                <select id="bl-show" name="show" class="form-control input-sm">
                    <option value="unlocked" @selected($onlyUnlocked)>Chưa chốt</option>
                    <option value="all" @selected(! $onlyUnlocked)>Tất cả</option>
                </select>
            </div>
            <button type="submit" class="btn btn-sm btn-default"><i class="fas fa-filter" aria-hidden="true"></i> Lọc</button>
        </form>

        @if (! $canLock)
            <div class="alert alert-warning">Chưa chạy <code>php artisan migrate</code> trên server nên chưa chốt được biên bản.</div>
        @endif

        @if ($truncated)
            <div class="alert alert-warning">Khoảng thời gian quá rộng, chỉ hiện {{ number_format(\App\Services\MaintenanceForms\IncidentReportRepository::MAX_ROWS) }} dòng mới nhất. Hãy thu hẹp khoảng ngày.</div>
        @endif

        <form method="POST" action="{{ route('incident-reports.batch-lock.run') }}" id="bl-form">
            @csrf
            <div style="margin-bottom:8px">
                <button type="submit" class="btn btn-sm bg-orange" id="bl-submit" disabled>
                    <i class="fas fa-lock" aria-hidden="true"></i> Chốt biên bản đã chọn (<span id="bl-count">0</span>)
                </button>
                <span class="text-muted" style="font-size:12px; margin-left:6px">Tối đa 100 phiếu mỗi lần.</span>
            </div>

            <div class="table-responsive">
                <table class="table table-striped table-hover table-condensed">
                    <thead>
                        <tr>
                            <th style="width:28px"><input type="checkbox" id="bl-all" aria-label="Chọn tất cả"></th>
                            <th>Bắt đầu</th>
                            <th>Loại</th>
                            <th>Rạp / Hall</th>
                            <th>Thiết bị</th>
                            <th>Nội dung</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse ($rows as $r)
                        @php $doc = $docs[(int) $r['id']] ?? null; $locked = (bool) ($doc->locked_at ?? false); @endphp
                        <tr>
                            <td>
                                @if (! $locked && $canLock)
                                    <input type="checkbox" name="ids[]" value="{{ $r['id'] }}" class="bl-pick" aria-label="Chọn phiếu {{ $r['id'] }}">
                                @endif
                            </td>
                            <td style="white-space:nowrap">{{ $fmt($r['start_at']) }}</td>
                            <td>
                                @if (! empty($r['is_maintenance']))
                                    <span class="label label-info">Bảo trì</span>
                                @else
                                    <span class="label label-warning">Sự cố</span>
                                @endif
                            </td>
                            <td>
                                {{ $r['site'] ?: '—' }}
                                @if ($r['hall_label'])<br><small class="text-muted">{{ $r['hall_label'] }}</small>@endif
                            </td>
                            <td>
                                {{ $r['asset_name'] }}
                                <br><small class="text-muted">{{ $r['equipment'] }}@if ($r['asset_tag']) · {{ $r['asset_tag'] }}@endif</small>
                            </td>
                            <td>
                                <a href="{{ route('maintenances.show', $r['id']) }}">{{ $r['name'] }}</a>
                            </td>
                            <td style="white-space:nowrap">
                                @if ($locked)
                                    <span class="label label-success"><i class="fas fa-lock" aria-hidden="true"></i> {{ $doc->number }}</span>
                                @elseif ($doc && ($doc->number ?? '') !== '')
                                    <span class="label label-default">{{ $doc->number }}</span> <small class="text-muted">chưa chốt</small>
                                @else
                                    <small class="text-muted">chưa chốt</small>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted" style="padding:18px">Không có phiếu nào trong khoảng đã lọc.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </form>
    </div>
</div>
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
(function () {
    var form = document.getElementById('bl-form');
    if (! form) { return; }
    var all = document.getElementById('bl-all');
    var submit = document.getElementById('bl-submit');
    var count = document.getElementById('bl-count');
    var picks = function () { return Array.prototype.slice.call(form.querySelectorAll('.bl-pick')); };

    function refresh() {
        var n = picks().filter(function (c) { return c.checked; }).length;
        count.textContent = n;
        submit.disabled = n === 0;
        var list = picks();
        all.checked = list.length > 0 && n === list.length;
        all.indeterminate = n > 0 && n < list.length;
    }
    if (all) {
        all.addEventListener('change', function () {
            picks().forEach(function (c) { c.checked = all.checked; });
            refresh();
        });
    }
    form.addEventListener('change', function (e) {
        if (e.target && e.target.classList.contains('bl-pick')) { refresh(); }
    });
    form.addEventListener('submit', function (e) {
        var n = picks().filter(function (c) { return c.checked; }).length;
        if (n === 0) { e.preventDefault(); return; }
        if (! window.confirm('Chốt ' + n + ' biên bản? Thao tác này cấp số BBSC và lưu bản chốt.')) { e.preventDefault(); }
    });
    refresh();
})();
</script>
@stop
