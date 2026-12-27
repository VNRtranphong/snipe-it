@extends('layouts/default')

{{-- Bóng đèn Xenon: serial, giá, vị trí (máy chiếu/rạp), giờ đã dùng / giới hạn, % tuổi thọ --}}

@section('title')
    Bóng đèn Xenon
    @parent
@stop

@section('content')
@php
    $fmt = fn ($v) => number_format((float) $v, 0, ',', '.');
    $barClass = ['over' => 'progress-bar-danger', 'warn' => 'progress-bar-warning', 'ok' => 'progress-bar-success', 'none' => 'progress-bar-default'];
    $stateLabel = ['over' => 'Hết tuổi thọ', 'warn' => 'Sắp hết', 'ok' => 'Bình thường', 'none' => 'Chưa nhập giờ'];
@endphp

<div class="row">
    <div class="col-md-12">
        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-lightbulb" aria-hidden="true"></i> Bóng đèn Xenon máy chiếu</h2>
                <div class="pull-right">
                    <a href="{{ route('incident-reports.xenon-lamps.export') }}" class="btn btn-success btn-sm">
                        <i class="fas fa-file-excel" aria-hidden="true"></i> Xuất Excel
                    </a>
                    <a href="{{ route('incident-reports.index') }}" class="btn btn-default btn-sm">Quay lại</a>
                </div>
            </div>
            <div class="box-body">
                @if (! $report['ready'])
                    <div class="alert alert-warning" style="margin-bottom:0">
                        Chưa thấy custom field giờ bóng. Hãy tạo field <strong>"Giờ xenon"</strong> (giới hạn giờ) và
                        <strong>"Giờ đã sử dụng"</strong> trong fieldset gắn cho category Xenon, rồi mở lại trang này.
                    </div>
                @else
                    <p class="text-muted" style="margin-bottom:0">
                        Mỗi bóng là một tài sản có serial. % tuổi thọ = Giờ đã sử dụng ÷ Giờ xenon.
                        Vàng khi dùng ≥ {{ $warnPct }}% giới hạn, đỏ khi đã đạt/vượt giới hạn.
                        Giờ cập nhật bằng cách sửa custom field của bóng.
                    </p>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-2 col-sm-4 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-aqua"><i class="fas fa-lightbulb"></i></span>
            <div class="info-box-content"><span class="info-box-text">Tổng bóng</span><span class="info-box-number">{{ $report['total'] }}</span></div></div>
    </div>
    <div class="col-md-3 col-sm-4 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-yellow"><i class="fas fa-coins"></i></span>
            <div class="info-box-content"><span class="info-box-text">Tổng giá trị</span><span class="info-box-number">{{ $fmt($report['value']) }} đ</span></div></div>
    </div>
    <div class="col-md-2 col-sm-4 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-green"><i class="fas fa-plug"></i></span>
            <div class="info-box-content"><span class="info-box-text">Đang lắp</span><span class="info-box-number">{{ $report['installed'] }}</span></div></div>
    </div>
    <div class="col-md-2 col-sm-4 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-blue"><i class="fas fa-boxes"></i></span>
            <div class="info-box-content"><span class="info-box-text">Tồn kho</span><span class="info-box-number">{{ $report['spare'] }}</span></div></div>
    </div>
    <div class="col-md-3 col-sm-12 col-xs-12">
        <div class="info-box"><span class="info-box-icon {{ $report['over'] > 0 ? 'bg-red' : 'bg-orange' }}"><i class="fas fa-exclamation-triangle"></i></span>
            <div class="info-box-content"><span class="info-box-text">Sắp hết / Hết tuổi thọ</span><span class="info-box-number">{{ $report['warn'] }} / {{ $report['over'] }}</span></div></div>
    </div>
</div>

<div class="row">
    <div class="col-md-9">
        <div class="box box-primary">
            <div class="box-header with-border"><h3 class="box-title">Danh sách bóng ({{ $report['total'] }})</h3></div>
            <div class="box-body">
                @if ($report['total'] === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Chưa có bóng Xenon nào. Tạo tài sản trong category Xenon (có serial + giá) để bắt đầu.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:44px">STT</th>
                                    <th>Serial</th>
                                    <th>Model</th>
                                    <th class="text-right" style="width:120px">Giá</th>
                                    <th>Vị trí</th>
                                    <th class="text-center" style="width:90px">Đã dùng</th>
                                    <th class="text-center" style="width:90px">Giới hạn</th>
                                    <th style="width:160px">% tuổi thọ</th>
                                    <th style="width:120px">Tình trạng</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['rows'] as $i => $r)
                                    <tr @class(['text-danger' => $r['state'] === 'over'])>
                                        <td>{{ $i + 1 }}</td>
                                        <td><a href="{{ route('hardware.show', $r['id']) }}">{{ $r['serial'] ?: ('#'.$r['id']) }}</a></td>
                                        <td>{{ $r['model'] ?: '—' }}</td>
                                        <td class="text-right">{{ $r['cost'] ? $fmt($r['cost']).' đ' : '—' }}</td>
                                        <td>
                                            @if ($r['installed'])
                                                <i class="fas fa-plug text-green" aria-hidden="true"></i> {{ $r['projector'] ?: 'Máy chiếu' }}
                                                @if ($r['site'])<span class="text-muted"> — {{ $r['site'] }}</span>@endif
                                            @else
                                                <span class="label label-default">Tồn kho</span>
                                                @if ($r['site'])<span class="text-muted"> {{ $r['site'] }}</span>@endif
                                            @endif
                                        </td>
                                        <td class="text-center">{{ $r['used'] ?: '—' }}</td>
                                        <td class="text-center">{{ $r['limit'] ?: '—' }}</td>
                                        <td>
                                            @if ($r['pct'] !== null)
                                                <div class="progress" style="margin-bottom:2px;height:14px">
                                                    <div class="progress-bar {{ $barClass[$r['state']] }}" role="progressbar" style="width:{{ min(100, $r['pct']) }}%"></div>
                                                </div>
                                                <small class="text-muted">{{ $r['pct'] }}%</small>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td>
                                            @if ($r['state'] === 'over')
                                                <span class="label label-danger">{{ $stateLabel['over'] }}</span>
                                            @elseif ($r['state'] === 'warn')
                                                <span class="label label-warning">{{ $stateLabel['warn'] }}</span>
                                            @elseif ($r['state'] === 'ok')
                                                <span class="label label-success">{{ $stateLabel['ok'] }}</span>
                                            @else
                                                <span class="label label-default">{{ $stateLabel['none'] }}</span>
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

    <div class="col-md-3">
        <div class="box box-info">
            <div class="box-header with-border"><h3 class="box-title">Tồn kho theo rạp</h3></div>
            <div class="box-body">
                @if (count($report['stock']) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Không có bóng tồn kho (chưa lắp).</div>
                @else
                    <table class="table table-striped">
                        <thead><tr><th>Rạp</th><th class="text-center" style="width:90px">Số bóng</th></tr></thead>
                        <tbody>
                            @foreach ($report['stock'] as $s)
                                <tr><td>{{ $s['site'] }}</td><td class="text-center"><span class="label label-primary">{{ $s['count'] }}</span></td></tr>
                            @endforeach
                            <tr><th>Tổng</th><th class="text-center">{{ $report['spare'] }}</th></tr>
                        </tbody>
                    </table>
                @endif
            </div>
        </div>
    </div>
</div>
@stop
