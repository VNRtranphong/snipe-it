@extends('layouts/default')

{{-- Thiết bị hư / đã thanh lý: mọi asset mang nhãn hư, tách khỏi mọi đếm & báo cáo khác --}}

@section('title')
    Thiết bị hư / thanh lý
    @parent
@stop

@section('content')
@php
    $fmt = fn ($v) => number_format((float) $v, 0, ',', '.');
@endphp

<div class="row">
    <div class="col-md-12">
        <div class="box box-danger">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-ban" aria-hidden="true"></i> Thiết bị hư / đã thanh lý</h2>
                <div class="pull-right">
                    @if ($report['total'])
                        <a href="{{ route('incident-reports.broken-devices.export') }}" class="btn btn-success btn-sm">
                            <i class="fas fa-file-excel" aria-hidden="true"></i> Xuất Excel
                        </a>
                    @endif
                    <a href="{{ route('incident-reports.index') }}" class="btn btn-default btn-sm">Quay lại</a>
                </div>
            </div>
            <div class="box-body">
                <p class="text-muted" style="margin-bottom:0">
                    Thiết bị mang Status Label "Hư - không thể sử dụng" hoặc "Đã thanh lý Hủy", ở mọi category.
                    Những thiết bị này <strong>không được tính</strong> vào bất kỳ số đếm, bộ lọc hay báo cáo nào khác
                    (tổng quan thiết bị, màn hình giám sát, bóng đèn, bảo hành…) — chỉ liệt kê tại đây.
                </p>
            </div>
        </div>
    </div>
</div>

<div class="row">
    <div class="col-md-3 col-sm-6 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-red"><i class="fas fa-ban"></i></span>
            <div class="info-box-content"><span class="info-box-text">Tổng thiết bị hư / thanh lý</span><span class="info-box-number">{{ $report['total'] }}</span></div></div>
    </div>
    <div class="col-md-3 col-sm-6 col-xs-6">
        <div class="info-box"><span class="info-box-icon bg-yellow"><i class="fas fa-coins"></i></span>
            <div class="info-box-content"><span class="info-box-text">Tổng giá mua</span><span class="info-box-number">{{ $fmt($report['value']) }} đ</span></div></div>
    </div>
</div>

<div class="row">
    <div class="col-md-12">
        <div class="box box-primary">
            <div class="box-header with-border"><h3 class="box-title">Danh sách ({{ $report['total'] }})</h3></div>
            <div class="box-body">
                @if ($report['total'] === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Không có thiết bị nào mang nhãn hư / thanh lý. 🎉</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped table-hover">
                            <thead>
                                <tr>
                                    <th style="width:44px">STT</th>
                                    <th>Status</th>
                                    <th>Category</th>
                                    <th>Model</th>
                                    <th>Tên thiết bị</th>
                                    <th>Serial</th>
                                    <th>Mã TS</th>
                                    <th>Rạp / nơi để</th>
                                    <th>Phòng</th>
                                    <th class="text-right" style="width:120px">Giá mua</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($report['rows'] as $i => $r)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td><span class="label label-danger">{{ $r['status'] }}</span></td>
                                        <td>{{ $r['category'] ?: '—' }}</td>
                                        <td>{{ $r['model'] ?: '—' }}</td>
                                        <td><a href="{{ route('hardware.show', $r['id']) }}">{{ $r['name'] ?: $r['asset_tag'] }}</a></td>
                                        <td><code>{{ $r['serial'] }}</code></td>
                                        <td>{{ $r['asset_tag'] }}</td>
                                        <td>{{ $r['site'] !== '' ? $r['site'] : \App\Services\MaintenanceForms\InventoryRepository::NO_SITE }}</td>
                                        <td>{{ $r['hall'] !== '' ? 'Hall '.$r['hall'].($r['hall_guessed'] ? '*' : '') : '' }}</td>
                                        <td class="text-right">{{ $r['cost'] ? $fmt($r['cost']).' đ' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="text-muted" style="font-size:12px; margin:6px 0 0">* phòng đoán từ tên thiết bị.</p>
                @endif
            </div>
        </div>
    </div>
</div>
@stop
