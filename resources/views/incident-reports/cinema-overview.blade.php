@extends('layouts/default')

{{-- Tổng quan theo rạp: chọn rạp → số liệu + thiết bị hay hỏng + sự cố gần đây --}}

@section('title')
    Tổng quan theo rạp
    @parent
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-body">
                <form method="GET" action="{{ route('incident-reports.cinema-overview') }}" class="form-inline">
                    <div class="form-group">
                        <label for="location">Rạp</label>
                        <select name="location" id="location" class="form-control input-sm" style="min-width:260px;margin-left:8px">
                            @foreach ($locations as $id => $name)
                                <option value="{{ $id }}" @selected($id == $locationId)>{{ $name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm" style="margin-left:8px">
                        <i class="fas fa-eye" aria-hidden="true"></i> Xem
                    </button>
                    <a href="{{ route('incident-reports.index') }}" class="btn btn-default btn-sm" style="margin-left:4px">Quay lại</a>
                </form>
            </div>
        </div>
    </div>
</div>

@isset($summary)
<div class="row">
    <div class="col-md-3 col-sm-6">
        <div class="small-box bg-aqua">
            <div class="inner"><h3>{{ $summary['devices'] }}</h3><p>Thiết bị</p></div>
            <div class="icon"><i class="fas fa-desktop" aria-hidden="true"></i></div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="small-box {{ $summary['open_incidents'] > 0 ? 'bg-red' : 'bg-green' }}">
            <div class="inner"><h3>{{ $summary['open_incidents'] }}</h3><p>Sự cố đang mở</p></div>
            <div class="icon"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i></div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="small-box bg-yellow">
            <div class="inner"><h3>{{ $summary['incidents_12m'] }}</h3><p>Sự cố 12 tháng</p></div>
            <div class="icon"><i class="fas fa-wrench" aria-hidden="true"></i></div>
        </div>
    </div>
    <div class="col-md-3 col-sm-6">
        <div class="small-box bg-purple">
            <div class="inner"><h3>{{ $summary['avg_repair_days'] !== null ? $summary['avg_repair_days'] : '—' }}</h3><p>TB ngày sửa</p></div>
            <div class="icon"><i class="fas fa-clock" aria-hidden="true"></i></div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-7">
        <div class="box box-danger">
            <div class="box-header with-border">
                <h3 class="box-title">Thiết bị hay hỏng — {{ $locationName }} ({{ count($devices) }})</h3>
            </div>
            <div class="box-body">
                @if (count($devices) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Không có sự cố trong 12 tháng tại rạp này.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:44px">STT</th>
                                    <th>Thiết bị</th>
                                    <th>Model</th>
                                    <th class="text-center" style="width:80px">Sự cố</th>
                                    <th style="width:100px">Gần nhất</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($devices as $i => $r)
                                    <tr @class(['text-danger' => $r['incident_count'] >= \App\Services\MaintenanceForms\DeviceFailureReportService::REPEAT_THRESHOLD])>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <a href="{{ route('hardware.show', $r['asset_id']) }}">{{ $r['asset_tag'] ?: ('#'.$r['asset_id']) }}</a>
                                            @if ($r['asset_name'])<span class="text-muted"> — {{ $r['asset_name'] }}</span>@endif
                                            <a href="{{ route('incident-reports.device-timeline', $r['asset_id']) }}" class="text-muted" title="Vòng đời"><i class="fas fa-stream" aria-hidden="true"></i></a>
                                        </td>
                                        <td>{{ $r['model_name'] ?: '—' }}</td>
                                        <td class="text-center">{{ $r['incident_count'] }}</td>
                                        <td>{{ $r['last_incident'] ? \Carbon\Carbon::parse($r['last_incident'])->format('d/m/Y') : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-md-5">
        <div class="box box-warning">
            <div class="box-header with-border">
                <h3 class="box-title">Sự cố gần đây</h3>
            </div>
            <div class="box-body">
                @if (count($recent) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Chưa có sự cố.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:90px">Ngày</th>
                                    <th>Thiết bị</th>
                                    <th>Mô tả</th>
                                    <th style="width:80px">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($recent as $r)
                                    <tr>
                                        <td>{{ $r['at'] ? \Carbon\Carbon::parse($r['at'])->format('d/m/Y') : '—' }}</td>
                                        <td>{{ $r['asset_tag'] ?: '' }}@if ($r['asset_name'])<span class="text-muted"> — {{ $r['asset_name'] }}</span>@endif</td>
                                        <td>{{ $r['name'] ?: '—' }}</td>
                                        <td>
                                            @if ($r['status'] === 'Đang mở')
                                                <span class="label label-warning">Đang mở</span>
                                            @else
                                                <span class="label label-success">Xong</span>
                                            @endif
                                        </td>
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
@else
    <div class="row"><div class="col-md-12">
        <div class="alert alert-info">Chọn một rạp để xem tổng quan.</div>
    </div></div>
@endisset
@stop
