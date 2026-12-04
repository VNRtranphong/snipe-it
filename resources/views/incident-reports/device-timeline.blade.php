@extends('layouts/default')

{{-- Vòng đời thiết bị: nhập, bàn giao, điều chuyển, sự cố — mới nhất trước --}}

@section('title')
    Vòng đời thiết bị
    @parent
@stop

@section('content')
<div class="row">
    <div class="col-md-10 col-md-offset-1">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h2 class="box-title">
                    <i class="fas fa-stream" aria-hidden="true"></i>
                    Vòng đời: {{ $asset->asset_tag ?: ('#'.$asset->id) }}@if ($asset->name) — {{ $asset->name }}@endif
                </h2>
                <div class="box-tools pull-right">
                    <a href="{{ route('hardware.show', $asset->id) }}" class="btn btn-default btn-sm">
                        <i class="fas fa-desktop" aria-hidden="true"></i> Trang thiết bị
                    </a>
                </div>
            </div>
            <div class="box-body">
                <p class="text-muted" style="margin-bottom:16px">
                    Model: {{ optional($asset->model)->name ?: '—' }} &nbsp;·&nbsp; {{ count($events) }} sự kiện
                </p>

                @if (count($events) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">Chưa ghi nhận sự kiện nào cho thiết bị này.</div>
                @else
                    <ul class="timeline">
                        @foreach ($events as $e)
                            <li>
                                <i class="fas {{ $e['icon'] }} bg-{{ $e['color'] }}" aria-hidden="true"></i>
                                <div class="timeline-item">
                                    <span class="time"><i class="fas fa-clock" aria-hidden="true"></i> {{ $e['at']->format('d/m/Y') }}</span>
                                    <h3 class="timeline-header no-border" style="font-size:15px">
                                        {{ $e['title'] }}
                                        @if ($e['user'])
                                            <small class="text-muted">· {{ $e['user'] }}</small>
                                        @endif
                                    </h3>
                                    @if ($e['detail'] !== '')
                                        <div class="timeline-body">{{ $e['detail'] }}</div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                        <li><i class="fas fa-flag-checkered bg-gray" aria-hidden="true"></i></li>
                    </ul>
                @endif
            </div>
            <div class="box-footer">
                <a href="{{ route('incident-reports.device-failures') }}" class="btn btn-link">
                    <i class="fas fa-arrow-left" aria-hidden="true"></i> Thiết bị hay hỏng
                </a>
            </div>
        </div>
    </div>
</div>
@stop
