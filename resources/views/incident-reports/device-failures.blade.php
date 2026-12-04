@extends('layouts/default')

{{-- Thiết bị hay hỏng: xếp hạng thiết bị & model theo số sự cố trong kỳ --}}

@section('title')
    Thiết bị hay hỏng
    @parent
@stop

@section('content')
<div class="row">
    <div class="col-md-12">

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> Thiết bị hay hỏng</h2>
            </div>
            <div class="box-body">
                <form method="GET" action="{{ route('incident-reports.device-failures') }}" class="form-inline" style="margin-bottom:12px">
                    <div class="form-group">
                        <label for="from">Từ ngày</label>
                        <input type="date" id="from" name="from" value="{{ $from->format('Y-m-d') }}" class="form-control input-sm">
                    </div>
                    <div class="form-group" style="margin-left:8px">
                        <label for="to">Đến ngày</label>
                        <input type="date" id="to" name="to" value="{{ $to->format('Y-m-d') }}" class="form-control input-sm">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" style="margin-left:8px">
                        <i class="fas fa-filter" aria-hidden="true"></i> Lọc
                    </button>
                    <a href="{{ route('incident-reports.device-failures.export', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}" class="btn btn-success btn-sm" style="margin-left:4px">
                        <i class="fas fa-file-excel" aria-hidden="true"></i> Xuất Excel
                    </a>
                    <a href="{{ route('incident-reports.index') }}" class="btn btn-default btn-sm" style="margin-left:4px">Quay lại</a>
                </form>
                <p class="text-muted" style="margin-bottom:0">
                    Thống kê theo ngày bắt đầu sự cố, từ {{ $from->format('d/m/Y') }} đến {{ $to->format('d/m/Y') }}.
                    Thiết bị có <strong>từ {{ $threshold }} sự cố trở lên</strong> được tô đỏ — cân nhắc thay thế.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-8">
        <div class="box box-danger">
            <div class="box-header with-border">
                <h3 class="box-title">Theo thiết bị ({{ count($byAsset) }})</h3>
            </div>
            <div class="box-body">
                @if (count($byAsset) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Không có sự cố nào trong khoảng này.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:44px">STT</th>
                                    <th>Thiết bị</th>
                                    <th>Model</th>
                                    <th>Rạp</th>
                                    <th class="text-center" style="width:90px">Số sự cố</th>
                                    <th style="width:110px">Lần gần nhất</th>
                                    <th class="text-center" style="width:120px">TB sửa (ngày)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($byAsset as $i => $r)
                                    <tr @class(['text-danger' => $r['incident_count'] >= $threshold])>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <a href="{{ route('hardware.show', $r['asset_id']) }}">{{ $r['asset_tag'] ?: ('#'.$r['asset_id']) }}</a>
                                            @if ($r['asset_name'])<span class="text-muted"> — {{ $r['asset_name'] }}</span>@endif
                                            <a href="{{ route('incident-reports.device-timeline', $r['asset_id']) }}" class="text-muted" title="Xem vòng đời thiết bị" style="margin-left:4px"><i class="fas fa-stream" aria-hidden="true"></i></a>
                                        </td>
                                        <td>{{ $r['model_name'] ?: '—' }}</td>
                                        <td>{{ $r['site_name'] ?: '—' }}</td>
                                        <td class="text-center">
                                            @if ($r['incident_count'] >= $threshold)
                                                <span class="label label-danger">{{ $r['incident_count'] }}</span>
                                            @else
                                                {{ $r['incident_count'] }}
                                            @endif
                                        </td>
                                        <td>{{ $r['last_incident'] ? \Carbon\Carbon::parse($r['last_incident'])->format('d/m/Y') : '—' }}</td>
                                        <td class="text-center">{{ $r['avg_repair_days'] !== null ? $r['avg_repair_days'] : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">Theo model ({{ count($byModel) }})</h3>
            </div>
            <div class="box-body">
                @if (count($byModel) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Không có dữ liệu.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:44px">STT</th>
                                    <th>Model</th>
                                    <th class="text-center" style="width:80px">Sự cố</th>
                                    <th class="text-center" style="width:90px">Số thiết bị</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($byModel as $i => $r)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>{{ $r['model_name'] ?: '—' }}</td>
                                        <td class="text-center">{{ $r['incident_count'] }}</td>
                                        <td class="text-center">{{ $r['device_count'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@stop
