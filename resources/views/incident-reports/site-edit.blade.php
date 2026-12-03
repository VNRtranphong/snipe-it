@extends('layouts/default')

{{-- Sửa rạp của một sự cố: cố định cinema/hall, không chạy theo khi điều chuyển thiết bị --}}

@section('title')
    Sửa rạp sự cố
    @parent
@stop

@section('content')
<div class="row">
    <div class="col-md-8 col-md-offset-2">
        <div class="box box-primary">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-map-marker-alt" aria-hidden="true"></i> Rạp của sự cố #{{ $m->id }}</h2>
            </div>
            <div class="box-body">
                <p>
                    <strong>Sự cố:</strong> {{ $m->title ?: $m->name ?? ('#'.$m->id) }}<br>
                    <strong>Thiết bị:</strong> {{ $m->asset?->name ?: '—' }}@if ($m->asset?->asset_tag) · {{ $m->asset->asset_tag }}@endif<br>
                    <strong>Bắt đầu:</strong> {{ $m->start_date ? \Illuminate\Support\Carbon::parse($m->start_date)->format('d/m/Y') : '—' }}
                </p>

                <table class="table table-condensed" style="max-width:520px">
                    <tbody>
                        <tr>
                            <td style="width:170px">Đang áp dụng</td>
                            <td>
                                @if ($current)
                                    <strong>{{ $current['site'] }}</strong>@if (($current['hall'] ?? '') !== '') · Hall {{ $current['hall'] }}@endif
                                    <span class="text-muted">({{ ['locked' => 'BBSC', 'manual' => 'sửa tay', 'auto' => 'tự tính'][$current['source'] ?? ''] ?? $current['source'] ?? '' }})</span>
                                @else
                                    <span class="text-muted">Chưa cố định — đang lấy theo vị trí hiện tại của thiết bị</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td>Theo lịch sử di chuyển</td>
                            <td>
                                @if (($history['site'] ?? '') !== '')
                                    {{ $history['site'] }}@if (($history['hall'] ?? '') !== '') · Hall {{ $history['hall'] }}@endif
                                @else
                                    <span class="text-muted">Không đủ lịch sử để xác định</span>
                                @endif
                            </td>
                        </tr>
                        <tr>
                            <td>Vị trí hiện tại</td>
                            <td>
                                @if (($live['site'] ?? '') !== '')
                                    {{ $live['site'] }}@if (($live['hall'] ?? '') !== '') · Hall {{ $live['hall'] }}@endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    </tbody>
                </table>

                <form method="POST" action="{{ route('incident-reports.sites.update', $m->id) }}">
                    @csrf
                    <input type="hidden" name="back" value="{{ $back }}">
                    <div class="form-group">
                        <label for="se-site">Rạp</label>
                        <input type="text" class="form-control" id="se-site" name="site" list="se-sites"
                            value="{{ old('site', $current['site'] ?? ($history['site'] ?? '')) }}" maxlength="191" style="max-width:360px"
                            placeholder="Tên rạp, ví dụ Nguyễn Du">
                        <datalist id="se-sites">
                            @foreach ($siteOptions as $s)
                                <option value="{{ $s }}"></option>
                            @endforeach
                        </datalist>
                        <p class="help-block" style="font-size:12px">Để trống và lưu để bỏ chỉnh tay, quay lại tự tính theo lịch sử.</p>
                    </div>
                    <div class="form-group">
                        <label for="se-hall">Hall (phòng chiếu)</label>
                        <input type="text" class="form-control" id="se-hall" name="hall"
                            value="{{ old('hall', $current['hall'] ?? ($history['hall'] ?? '')) }}" maxlength="50" style="max-width:200px"
                            placeholder="Ví dụ 3">
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> Lưu</button>
                    <a href="{{ $back !== '' ? $back : route('incident-reports.index') }}" class="btn btn-link">Hủy</a>
                </form>
            </div>
        </div>
    </div>
</div>
@stop
