@extends('layouts/default')

{{-- Sự cố & cam kết: yearly commitment on cancelled shows (Tech) + incidents / over 24h --}}

@section('title')
    Sự cố &amp; cam kết {{ $year }}
    @parent
@stop

@push('css')
<style>
    .info-box { background-color: var(--box-bg, #ffffff) !important; color: var(--color-fg, #373636) !important; }
    .info-box .info-box-text, .info-box .info-box-number, .info-box .progress-description { color: inherit !important; }
    .kp-nav { margin-bottom: 12px; }
    .kp-nav .btn { margin: 0 6px 6px 0; }
    .kp-hero { padding: 18px 20px; border-radius: 4px; background: var(--box-bg, #fff); border-left: 6px solid #00a65a; margin-bottom: 14px; box-shadow: 0 1px 1px rgba(0,0,0,.1); }
    .kp-hero.warn { border-left-color: #f39c12; }
    .kp-hero.over { border-left-color: #dd4b39; }
    .kp-hero.none { border-left-color: rgba(128,128,128,.5); }
    .kp-big { font-size: 34px; font-weight: 700; line-height: 1.1; }
    .kp-big small { font-size: 18px; font-weight: 400; opacity: .75; }
    .kp-verdict { display: inline-block; padding: 3px 12px; border-radius: 12px; font-weight: 700; font-size: 13px; margin-left: 8px; vertical-align: middle; }
    .kp-verdict.ok { background: rgba(0,166,90,.18); color: #00a65a; }
    .kp-verdict.warn { background: rgba(243,156,18,.22); color: #d68910; }
    .kp-verdict.over { background: rgba(221,75,57,.18); color: #dd4b39; }
    .kp-gauge { position: relative; height: 22px; background: rgba(128,128,128,.2); border-radius: 11px; margin: 14px 0 6px; overflow: visible; }
    .kp-gauge .kp-fill { height: 22px; border-radius: 11px; background: #00a65a; max-width: 100%; }
    .kp-gauge.warn .kp-fill { background: #f39c12; }
    .kp-gauge.over .kp-fill { background: #dd4b39; }
    .kp-gauge .kp-pace { position: absolute; top: -5px; width: 2px; height: 32px; background: #3c8dbc; }
    .kp-gauge .kp-pace span { position: absolute; top: 33px; left: -40px; width: 80px; text-align: center; font-size: 11px; color: #3c8dbc; white-space: nowrap; }
    .kp-meta { font-size: 13px; margin-top: 22px; }
    .kp-meta span { margin-right: 18px; display: inline-block; }
    .kp-stats .info-box { min-height: 74px; margin-bottom: 12px; }
    .kp-stats .info-box-icon { height: 74px; line-height: 74px; width: 74px; font-size: 30px; }
    .kp-stats .info-box-content { margin-left: 74px; }
    .kp-stats .info-box-number { font-size: 22px; }
    .kp-table td, .kp-table th { font-size: 12px; vertical-align: middle !important; }
    .kp-bar { height: 8px; background: rgba(128,128,128,.2); border-radius: 4px; min-width: 80px; }
    .kp-bar span { display: block; height: 8px; border-radius: 4px; background: #f0a30a; }
    tr.kp-late td { color: #dd4b39; }
    .kp-sub { display: block; font-size: 11px; opacity: .75; }
</style>
@endpush

@section('content')
@php
    $P = \App\Services\MaintenanceForms\IncidentKpiService::class;
    $fmt = fn ($v) => $v === null ? '–' : number_format((float) $v, 0, ',', '.');
    $stateLabel = ['ok' => 'Trong cam kết', 'warn' => 'Sắp chạm cam kết', 'over' => 'Vượt cam kết', 'none' => 'Chưa nhập cam kết'];
    if ($k['passed'] !== null && $k['elapsed_pct'] >= 100) {
        $stateLabel['ok'] = 'ĐẠT cam kết';
        $stateLabel['warn'] = 'ĐẠT cam kết';
        $stateLabel['over'] = 'KHÔNG ĐẠT cam kết';
    }
    $listBase = ['from' => $year.'-01-01', 'to' => $year.'-12-31', 'site' => ''];
    $months = [];
    for ($m = 1; $m <= 12; $m++) { $months[] = sprintf('%02d', $m); }
    $topSites = array_slice($k['sites'], 0, 15);
@endphp
<div class="row">
    <div class="col-md-12">

        <div class="kp-nav">
            <a href="{{ route('incident-kpi.index', ['year' => $year]) }}" class="btn btn-primary"><i class="fas fa-bullseye" aria-hidden="true"></i> Cam kết &amp; KPI năm</a>
            <a href="{{ route('incident-reports.index') }}" class="btn btn-default"><i class="fas fa-list" aria-hidden="true"></i> Báo cáo sự cố</a>
            <a href="{{ route('incident-stats.index', ['year' => min($year, (int) date('Y'))]) }}" class="btn btn-default"><i class="fas fa-chart-line" aria-hidden="true"></i> Thống kê sự cố</a>
            <form method="GET" action="{{ route('incident-kpi.index') }}" class="form-inline pull-right">
                <label for="kp-year" style="margin-right:4px">Năm</label>
                <select id="kp-year" name="year" class="form-control input-sm">
                    @foreach ($years as $y)
                        <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-default btn-sm">Xem</button>
                <a href="{{ route('incident-kpi.export', ['year' => $year]) }}" class="btn btn-success btn-sm" style="margin-left:6px">
                    <i class="fas fa-file-excel" aria-hidden="true"></i> Xuất báo cáo năm {{ $year }}
                </a>
            </form>
        </div>

        @if (! $ready)
            <div class="alert alert-warning">
                Chưa chạy migrate cho bảng cam kết. Trên server chạy:
                <code>sudo -u www-data php artisan migrate --path=database/migrations/2026_11_29_130000_create_incident_kpi_targets_table.php --force</code>
            </div>
        @elseif ($k['max'] === null)
            <div class="alert alert-info">
                Năm {{ $year }} chưa có cam kết.
                {{ $canSetTarget ? 'Nhập tổng số suất chiếu và số suất hủy cam kết ở khung "Cam kết năm" bên dưới.' : 'Nhờ admin nhập cam kết của năm.' }}
            </div>
        @endif

        {{-- ====== Hero: quota used ====== --}}
        <div class="kp-hero {{ $k['state'] }}">
            <div>
                <span class="kp-big">{{ $fmt($k['cancelled']) }} <small>/ {{ $fmt($k['max']) }} suất hủy cam kết</small></span>
                <span class="kp-verdict {{ $k['state'] === 'none' ? 'warn' : $k['state'] }}">{{ $stateLabel[$k['state']] }}</span>
            </div>
            <div class="text-muted" style="margin-top:4px">
                Năm {{ $year }} · chỉ tính suất hủy cho Tech
                @if ($k['max'] !== null)
                    · đã dùng <strong>{{ $P::pct($k['used_pct']) }}</strong> hạn mức ·
                    {{ $k['remaining'] >= 0 ? 'còn '.$fmt($k['remaining']).' suất' : 'vượt '.$fmt(-$k['remaining']).' suất' }}
                @endif
            </div>
            @if ($k['max'] !== null)
                <div class="kp-gauge {{ $k['state'] }}" role="progressbar" aria-valuenow="{{ $k['used_pct'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="Hạn mức suất hủy đã dùng">
                    <div class="kp-fill" style="width: {{ min(100, (float) $k['used_pct']) }}%"></div>
                    @if ($k['elapsed_pct'] > 0 && $k['elapsed_pct'] < 100)
                        <div class="kp-pace" style="left: {{ $k['elapsed_pct'] }}%"><span>Thời gian {{ $P::pct($k['elapsed_pct'], 0) }}</span></div>
                    @endif
                </div>
            @endif
            <div class="kp-meta">
                <span>Tỷ lệ hủy thực tế: <strong>{{ $P::rate($k['rate_actual']) }}</strong></span>
                <span>Tỷ lệ cam kết: <strong>{{ $P::rate($k['rate_target']) }}</strong></span>
                <span>Tổng suất chiếu: <strong>{{ $fmt($k['shows']) }}</strong></span>
                @if ($k['projection'] !== null && $k['elapsed_pct'] < 100 && $k['elapsed_pct'] > 0)
                    <span>Dự báo cả năm: <strong class="{{ $k['max'] !== null && $k['projection'] > $k['max'] ? 'text-danger' : '' }}">{{ $fmt($k['projection']) }} suất</strong>
                        @if ($k['projection_pct'] !== null)({{ $P::pct($k['projection_pct'], 0) }} hạn mức)@endif</span>
                @endif
            </div>
        </div>

        <div class="row kp-stats">
            <div class="col-lg-3 col-sm-6 col-xs-12">
                <a href="{{ route('incident-reports.index', $listBase) }}#ir-list" style="color:inherit">
                    <div class="info-box">
                        <span class="info-box-icon bg-blue"><i class="fas fa-list-ul" aria-hidden="true"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Tổng sự cố {{ $year }}</span>
                            <span class="info-box-number">{{ $fmt($k['incidents']) }}</span>
                            <span class="progress-description" style="font-size:12px">{{ $k['incidents_with_cancel'] }} sự cố có hủy suất</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-lg-3 col-sm-6 col-xs-12">
                <a href="{{ route('incident-reports.index', $listBase + ['status' => 'overdue']) }}#ir-list" style="color:inherit">
                    <div class="info-box">
                        <span class="info-box-icon bg-red"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Sự cố quá 24h</span>
                            <span class="info-box-number">{{ $fmt($k['over24']) }}</span>
                            <span class="progress-description" style="font-size:12px">{{ $P::pct($k['over24_pct']) }} tổng sự cố · chỉ báo cáo</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-lg-3 col-sm-6 col-xs-12">
                <a href="{{ route('incident-reports.index', $listBase + ['status' => 'cancelled']) }}#ir-list" style="color:inherit">
                    <div class="info-box">
                        <span class="info-box-icon bg-yellow"><i class="fas fa-film" aria-hidden="true"></i></span>
                        <div class="info-box-content">
                            <span class="info-box-text">Suất hủy (Tech)</span>
                            <span class="info-box-number">{{ $fmt($k['cancelled']) }}</span>
                            <span class="progress-description" style="font-size:12px">{{ $P::pct($k['used_pct']) }} hạn mức cam kết</span>
                        </div>
                    </div>
                </a>
            </div>
            <div class="col-lg-3 col-sm-6 col-xs-12">
                <div class="info-box">
                    <span class="info-box-icon bg-gray"><i class="fas fa-store" aria-hidden="true"></i></span>
                    <div class="info-box-content">
                        <span class="info-box-text">Suất hủy tính cho Rạp</span>
                        <span class="info-box-number">{{ $fmt($k['cancelled_cinema']) }}</span>
                        <span class="progress-description" style="font-size:12px">không tính vào cam kết</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- ====== Chart ====== --}}
        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-chart-area" aria-hidden="true"></i> Suất hủy lũy kế so với hạn mức – {{ $year }}</h2>
            </div>
            <div class="box-body">
                <div style="position:relative; height:300px"><canvas id="kp-chart" aria-label="Biểu đồ suất hủy lũy kế" role="img"></canvas></div>
                <p class="text-muted" style="font-size:12px; margin:6px 0 0">
                    Đường cam: suất hủy cộng dồn. Đường nét đứt: hạn mức chia đều 12 tháng. Cột: suất hủy trong tháng. Đường cam nằm trên nét đứt là đang dùng hạn mức nhanh hơn kế hoạch.
                </p>
            </div>
        </div>

        <div class="row">
            {{-- Theo tháng --}}
            <div class="col-md-6">
                <div class="box box-default">
                    <div class="box-header with-border"><h2 class="box-title">Theo tháng</h2></div>
                    <div class="box-body table-responsive">
                        <table class="table table-condensed table-striped kp-table">
                            <thead>
                                <tr>
                                    <th>Tháng</th>
                                    <th class="text-center">Sự cố</th>
                                    <th class="text-center">Quá 24h</th>
                                    <th class="text-center">Suất hủy</th>
                                    <th class="text-center">Lũy kế</th>
                                    <th class="text-center">Hạn mức lũy kế</th>
                                </tr>
                            </thead>
                            <tbody>
                                @for ($m = 1; $m <= 12; $m++)
                                    @php $v = $k['months'][$m]; $late = $k['budget'][$m] !== null && $k['cumulative'][$m] !== null && $k['cumulative'][$m] > $k['budget'][$m]; @endphp
                                    <tr class="{{ $late ? 'kp-late' : '' }}">
                                        <td>{{ sprintf('%02d/%d', $m, $year) }}</td>
                                        <td class="text-center">{{ $v['incidents'] ?: '' }}</td>
                                        <td class="text-center">{{ $v['over24'] ?: '' }}</td>
                                        <td class="text-center">{{ $v['cancelled'] ?: '' }}</td>
                                        <td class="text-center"><strong>{{ $k['cumulative'][$m] ?? '' }}</strong></td>
                                        <td class="text-center">{{ $k['budget'][$m] !== null ? $fmt($k['budget'][$m]) : '–' }}</td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            {{-- Theo rạp --}}
            <div class="col-md-6">
                <div class="box box-default">
                    <div class="box-header with-border"><h2 class="box-title">Rạp dùng nhiều hạn mức nhất</h2></div>
                    <div class="box-body table-responsive">
                        <table class="table table-condensed table-striped kp-table">
                            <thead>
                                <tr>
                                    <th>Rạp</th>
                                    <th class="text-center">Sự cố</th>
                                    <th class="text-center">Quá 24h</th>
                                    <th class="text-center">Suất hủy</th>
                                    <th style="width:30%">% hạn mức năm</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($topSites as $s)
                                    @php $sp = $k['max'] ? 100 * $s['cancelled'] / $k['max'] : null; @endphp
                                    <tr>
                                        <td><a href="{{ route('incident-reports.index', array_merge($listBase, ['site' => $s['name']])) }}#ir-list">{{ $s['name'] }}</a></td>
                                        <td class="text-center">{{ $s['incidents'] }}</td>
                                        <td class="text-center">{{ $s['over24'] ?: '' }}</td>
                                        <td class="text-center"><strong>{{ $s['cancelled'] ?: '' }}</strong></td>
                                        <td>
                                            @if ($sp !== null)
                                                <div class="kp-bar"><span style="width: {{ min(100, $sp) }}%"></span></div>
                                                <small>{{ $P::pct($sp) }}</small>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted">Chưa có sự cố.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        @if (count($k['sites']) > count($topSites))
                            <p class="text-muted" style="font-size:12px">Còn {{ count($k['sites']) - count($topSites) }} rạp – xem đủ trong file Excel.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-md-4">
                <div class="box box-default">
                    <div class="box-header with-border"><h2 class="box-title">Theo loại thiết bị</h2></div>
                    <div class="box-body table-responsive">
                        <table class="table table-condensed table-striped kp-table">
                            <thead><tr><th>Thiết bị</th><th class="text-center">Sự cố</th><th class="text-center">Quá 24h</th><th class="text-center">Suất hủy</th></tr></thead>
                            <tbody>
                                @forelse ($k['equipment'] as $e)
                                    <tr><td>{{ $e['name'] }}</td><td class="text-center">{{ $e['incidents'] }}</td><td class="text-center">{{ $e['over24'] ?: '' }}</td><td class="text-center"><strong>{{ $e['cancelled'] ?: '' }}</strong></td></tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted">Chưa có sự cố.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="col-md-8">
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h2 class="box-title">Sự cố quá 24h <small>({{ $k['over24'] }})</small></h2>
                        <div class="box-tools pull-right">
                            <a href="{{ route('incident-reports.index', $listBase + ['status' => 'overdue']) }}#ir-list" class="btn btn-default btn-xs">Xem tất cả trong Báo cáo sự cố</a>
                        </div>
                    </div>
                    <div class="box-body table-responsive">
                        <table class="table table-condensed table-striped kp-table">
                            <thead><tr><th>Bắt đầu</th><th>Rạp / Hall</th><th>Thiết bị · nội dung</th><th>Thời gian</th><th class="text-center">Suất hủy</th><th>Biên bản</th></tr></thead>
                            <tbody>
                                @forelse (array_slice($k['over24_rows'], 0, 15) as $r)
                                    <tr>
                                        <td style="white-space:nowrap">{{ $r['start_at']->format('d/m/Y H:i') }}</td>
                                        <td>{{ $r['site'] }}<span class="kp-sub">{{ $r['hall_label'] ?? '' }}</span></td>
                                        <td>{{ $r['equipment'] ?? '' }}<span class="kp-sub">{{ \Illuminate\Support\Str::limit((string) $r['name'], 70) }}</span></td>
                                        <td>{{ $r['duration_label'] ?? '' }}</td>
                                        <td class="text-center">{{ $r['cancelled_count'] ?: '' }}</td>
                                        <td>{{ $docs[(int) $r['id']]->number ?? '' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="text-center text-muted">Không có sự cố quá 24h.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                        @if ($k['over24'] > 15)<p class="text-muted" style="font-size:12px">Hiện 15 sự cố đầu – đủ danh sách trong file Excel.</p>@endif
                    </div>
                </div>
            </div>
        </div>

        {{-- ====== Commitment (admin) ====== --}}
        <div class="box box-default" id="kp-target">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-bullseye" aria-hidden="true"></i> Cam kết năm {{ $year }}</h2>
            </div>
            <div class="box-body">
                @if ($canSetTarget && $ready)
                    <form method="POST" action="{{ route('incident-kpi.save') }}">
                        @csrf
                        <input type="hidden" name="year" value="{{ $year }}">
                        <div class="row">
                            <div class="col-md-3 form-group">
                                <label for="kp-shows">Tổng số suất chiếu cả năm</label>
                                <input type="text" inputmode="numeric" id="kp-shows" name="total_shows" class="form-control" value="{{ $target['total_shows'] !== null ? number_format($target['total_shows'], 0, ',', '.') : '' }}" placeholder="vd 500.000">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="kp-max">Số suất hủy cam kết tối đa</label>
                                <input type="text" inputmode="numeric" id="kp-max" name="max_cancelled" class="form-control" value="{{ $target['max_cancelled'] !== null ? number_format($target['max_cancelled'], 0, ',', '.') : '' }}" placeholder="vd 400">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="kp-prep">Người lập (in trên báo cáo)</label>
                                <input type="text" id="kp-prep" name="prepared_by" class="form-control" value="{{ $target['prepared_by'] }}">
                            </div>
                            <div class="col-md-3 form-group">
                                <label for="kp-appr">Phê duyệt (in trên báo cáo)</label>
                                <input type="text" id="kp-appr" name="approved_by" class="form-control" value="{{ $target['approved_by'] }}">
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="kp-note">Ghi chú / số văn bản cam kết</label>
                            <input type="text" id="kp-note" name="note" class="form-control" value="{{ $target['note'] }}" maxlength="2000">
                        </div>
                        <button type="submit" class="btn btn-success"><i class="fas fa-save" aria-hidden="true"></i> Lưu cam kết {{ $year }}</button>
                        <span class="text-muted" style="font-size:12px; margin-left:6px">Chỉ admin sửa được. Mỗi năm một cam kết riêng.</span>
                    </form>
                @else
                    <p>
                        Tổng suất chiếu: <strong>{{ $fmt($target['total_shows']) }}</strong> ·
                        Suất hủy cam kết tối đa: <strong>{{ $fmt($target['max_cancelled']) }}</strong>
                        @if ($target['note'] !== '') · {{ $target['note'] }} @endif
                    </p>
                    <p class="text-muted" style="font-size:12px">Chỉ admin (superuser) nhập / sửa cam kết.</p>
                @endif
            </div>
        </div>

    </div>
</div>
@stop

@section('moar_scripts')
<script src="{{ url(mix('js/dist/Chart.min.js')) }}"></script>
<script nonce="{{ csrf_token() }}">
    (function () {
        var canvas = document.getElementById('kp-chart');
        if (!canvas || typeof Chart === 'undefined') { return; }
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        var grid = dark ? 'rgba(255,255,255,0.08)' : 'rgba(0,0,0,0.06)';
        var tick = dark ? '#c9ccd1' : '#555';
        var labels = @json($months);
        var monthly = @json(array_values(array_map(fn ($v) => $v['cancelled'], $k['months'])));
        var cumulative = @json(array_values($k['cumulative']));
        var budget = @json(array_values($k['budget']));
        var datasets = [
            { type: 'line', label: 'Suất hủy lũy kế', data: cumulative, borderColor: '#f0a30a', backgroundColor: 'rgba(240,163,10,0.12)', pointBackgroundColor: '#f0a30a', fill: true, lineTension: 0.15, borderWidth: 3 },
            { type: 'bar', label: 'Suất hủy trong tháng', data: monthly, backgroundColor: 'rgba(60,141,188,0.6)', borderColor: '#3c8dbc', borderWidth: 1 }
        ];
        if (budget[0] !== null) {
            datasets.splice(1, 0, { type: 'line', label: 'Hạn mức lũy kế (chia đều)', data: budget, borderColor: '#dd4b39', borderDash: [6, 4], fill: false, pointRadius: 0, borderWidth: 2 });
        }
        new Chart(canvas.getContext('2d'), {
            type: 'bar',
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true, maintainAspectRatio: false,
                legend: { labels: { fontColor: tick } },
                tooltips: { mode: 'index', intersect: false },
                scales: {
                    xAxes: [{ gridLines: { color: grid }, ticks: { fontColor: tick } }],
                    yAxes: [{ gridLines: { color: grid }, ticks: { fontColor: tick, beginAtZero: true, precision: 0 } }]
                }
            }
        });
    })();
</script>
@stop
