@extends('layouts/default')

{{-- Điều chuyển thiết bị: moves from the history + biên bản điều chuyển (P.QA-QT08-BM01) --}}

@section('title')
    Điều chuyển thiết bị
    @parent
@stop

@push('css')
<style>
    .info-box { background-color: var(--box-bg, #ffffff) !important; color: var(--color-fg, #373636) !important; }
    .info-box .info-box-text, .info-box .info-box-number, .info-box .progress-description { color: inherit !important; }
    .tr-stats .info-box { min-height: 74px; margin-bottom: 12px; }
    .tr-stats .info-box-icon { height: 74px; line-height: 74px; width: 74px; font-size: 30px; }
    .tr-stats .info-box-content { margin-left: 74px; }
    .tr-stats .info-box-number { font-size: 22px; }
    .tr-stats a.tr-card { display: block; color: inherit; text-decoration: none; }
    .tr-stats a.tr-card:hover .info-box { box-shadow: 0 3px 10px rgba(0,0,0,.18); }
    .tr-filters .form-group { margin-right: 8px; margin-bottom: 8px; vertical-align: bottom; }
    .tr-filters label { display: block; font-weight: 600; font-size: 12px; margin-bottom: 2px; }
    .tr-filters .checkbox label { display: inline; font-weight: normal; }
    .tr-table td { vertical-align: top !important; }
    .tr-sub { display: block; font-size: 11px; opacity: .75; }
    .tr-arrow { color: #3c8dbc; font-weight: 700; padding: 0 4px; }
    .tr-kind { display: inline-block; padding: 0 6px; border-radius: 8px; font-size: 10px; font-weight: 700; background: rgba(128,128,128,.2); }
    .tr-kind.checkout { background: rgba(60,141,188,.2); color: #3c8dbc; }
    .tr-kind.checkin { background: rgba(0,166,90,.18); color: #00a65a; }
    .tr-kind.edit, .tr-kind.default { background: rgba(243,156,18,.2); color: #d68910; }
    .tr-badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .tr-badge.open { background: rgba(60,141,188,.2); color: #3c8dbc; }
    .tr-badge.overdue { background: rgba(221,75,57,.18); color: #dd4b39; }
    .tr-badge.returned { background: rgba(0,166,90,.18); color: #00a65a; }
    .tr-badge.pledged { background: rgba(221,75,57,.18); color: #dd4b39; }
    tr.tr-paged { display: none; }
    .tr-more { text-align: center; margin: 6px 0 4px; }
    .tr-bar { position: sticky; bottom: 0; z-index: 5; padding: 8px 10px; background: var(--box-bg, #fff); border-top: 1px solid rgba(128,128,128,.3); }
</style>
@endpush

@section('content')
@php
    $kindLabels = ['checkout' => 'Checkout', 'checkin' => 'Checkin', 'edit' => 'Sửa Location', 'default' => 'Sửa Default Location'];
    $docStatus = fn ($d) => $d['status'] === 'returned' ? ['returned', 'Đã nhận lại bản ký'] : ($d['overdue'] ? ['overdue', 'Quá hạn trả ('.$d['deadline']->format('d/m').')'] : ['open', 'Chờ nhận lại – hạn '.$d['deadline']->format('d/m')]);
    $q = request()->query();
    // 20 rows at first, "Xem thêm" shows 20 more each click.
    $pageSize = 20;
    $cards = [
        ['color' => 'bg-aqua', 'icon' => 'fa-exchange-alt', 'label' => 'Lần điều chuyển', 'number' => $stats['moves'], 'note' => 'từ '.\Carbon\Carbon::parse($filters['from'])->format('d/m').' đến '.\Carbon\Carbon::parse($filters['to'])->format('d/m/Y'), 'href' => route('transfers.index', array_merge($q, ['pending' => null])).'#tr-moves'],
        ['color' => 'bg-orange', 'icon' => 'fa-file-alt', 'label' => 'Chưa có biên bản', 'number' => $stats['pending'], 'note' => null, 'href' => route('transfers.index', array_merge($q, ['pending' => 1, 'from' => $filters['from'], 'cross' => $filters['cross'] ? 1 : 0])).'#tr-moves'],
        ['color' => 'bg-blue', 'icon' => 'fa-hourglass-half', 'label' => 'Biên bản chờ nhận lại', 'number' => $stats['open'], 'note' => 'hạn '.\App\Services\MaintenanceForms\TransferReportService::RETURN_DAYS.' ngày', 'href' => route('transfers.index', array_merge($q, ['doc_status' => 'open'])).'#tr-docs'],
        ['color' => 'bg-red', 'icon' => 'fa-exclamation-triangle', 'label' => 'Quá hạn trả biên bản', 'number' => $stats['overdue'], 'note' => null, 'href' => route('transfers.index', array_merge($q, ['doc_status' => 'overdue'])).'#tr-docs'],
    ];
@endphp
<div class="row">
    <div class="col-md-12">

        @if (! $ready)
            <div class="alert alert-warning">
                Chưa chạy migrate cho Biên bản điều chuyển. Trên server chạy:
                <code>sudo -u www-data php artisan migrate --path=database/migrations/2026_11_29_120000_create_transfer_documents_tables.php --force</code>
            </div>
        @endif

        <div class="row tr-stats">
            @foreach ($cards as $card)
                <div class="col-lg-3 col-sm-6 col-xs-12">
                    <a href="{{ $card['href'] }}" class="tr-card">
                        <div class="info-box">
                            <span class="info-box-icon {{ $card['color'] }}"><i class="fas {{ $card['icon'] }}" aria-hidden="true"></i></span>
                            <div class="info-box-content">
                                <span class="info-box-text">{{ $card['label'] }}</span>
                                <span class="info-box-number">{{ number_format($card['number']) }}</span>
                                @if ($card['note'])
                                    <span class="progress-description" style="font-size:12px">{{ $card['note'] }}</span>
                                @endif
                            </div>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        {{-- ====== Lịch sử điều chuyển ====== --}}
        <div class="box box-default" id="tr-moves">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-exchange-alt" aria-hidden="true"></i> Lịch sử điều chuyển</h2>
            </div>
            <div class="box-body">
                <form method="GET" action="{{ route('transfers.index') }}" class="form-inline tr-filters">
                    <div class="form-group">
                        <label for="tr-from">Từ ngày</label>
                        <input type="date" id="tr-from" name="from" value="{{ $filters['from'] }}" class="form-control input-sm">
                    </div>
                    <div class="form-group">
                        <label for="tr-to">Đến ngày</label>
                        <input type="date" id="tr-to" name="to" value="{{ $filters['to'] }}" class="form-control input-sm">
                    </div>
                    <div class="form-group">
                        <label for="tr-sf">Rạp giao</label>
                        <select id="tr-sf" name="site_from" class="form-control input-sm" style="min-width:150px">
                            <option value="">-- Tất cả --</option>
                            @foreach ($sites as $s)
                                <option value="{{ $s }}" @selected($filters['site_from'] === $s)>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="tr-st">Rạp nhận</label>
                        <select id="tr-st" name="site_to" class="form-control input-sm" style="min-width:150px">
                            <option value="">-- Tất cả --</option>
                            @foreach ($sites as $s)
                                <option value="{{ $s }}" @selected($filters['site_to'] === $s)>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="tr-q">Thiết bị (tên, mã, serial, model)</label>
                        <input type="text" id="tr-q" name="q" value="{{ $filters['q'] }}" class="form-control input-sm" style="min-width:180px">
                    </div>
                    <div class="form-group">
                        <div class="checkbox"><label><input type="checkbox" name="cross" value="1" @checked($filters['cross'])> Chỉ chuyển giữa 2 rạp khác nhau</label></div>
                        <div class="checkbox"><label><input type="checkbox" name="pending" value="1" @checked($filters['pending'])> Chỉ dòng chưa có biên bản</label></div>
                    </div>
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search" aria-hidden="true"></i> Lọc</button>
                        <a href="{{ route('transfers.index') }}" class="btn btn-default btn-sm">Xóa lọc</a>
                    </div>
                </form>
                <p class="text-muted" style="font-size:12px; margin:0 0 8px">
                    Lấy từ lịch sử Snipe-IT: checkout sang Location, checkin, và các lần sửa ô Location / Default Location của tài sản.
                    Tick các thiết bị cùng một lần bàn giao (tối đa {{ \App\Services\MaintenanceForms\TransferReportService::MAX_ITEMS }}) rồi bấm <strong>Lập biên bản</strong>.
                </p>

                <form method="POST" action="{{ route('transfers.create') }}" id="tr-create-form">
                    @csrf
                    <div class="table-responsive">
                        <table class="table table-striped table-condensed tr-table" data-paged="moves">
                            <thead>
                                <tr>
                                    @if ($canEdit)<th style="width:28px"><input type="checkbox" id="tr-all" aria-label="Chọn tất cả dòng chưa có biên bản"></th>@endif
                                    <th>Ngày</th>
                                    <th>Thiết bị</th>
                                    <th>Từ</th>
                                    <th></th>
                                    <th>Đến</th>
                                    <th>Người thao tác / ghi chú</th>
                                    <th>Biên bản</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php $moveIndex = 0; @endphp
                                @forelse ($moves as $m)
                                    @php $moveIndex++; @endphp
                                    <tr class="tr-row{{ $moveIndex > $pageSize ? ' tr-paged' : '' }}">
                                        @if ($canEdit)
                                            <td>
                                                @if ($m['document'] === null)
                                                    <input type="checkbox" name="log_ids[]" value="{{ $m['log_id'] }}" class="tr-pick" aria-label="Chọn {{ $m['asset']['name'] }}">
                                                @endif
                                            </td>
                                        @endif
                                        <td style="white-space:nowrap">
                                            {{ $m['date']->format('d/m/Y') }}
                                            <span class="tr-sub">{{ $m['date']->format('H:i') }} · <span class="tr-kind {{ $m['kind'] }}">{{ $kindLabels[$m['kind']] ?? $m['kind'] }}</span></span>
                                        </td>
                                        <td>
                                            <a href="{{ route('hardware.show', $m['asset']['id']) }}"><strong>{{ $m['asset']['name'] !== '' ? $m['asset']['name'] : $m['asset']['asset_tag'] }}</strong></a>
                                            <span class="tr-sub">{{ $m['asset']['category'] }}{{ $m['asset']['model'] !== '' ? ' · '.$m['asset']['model'] : '' }}</span>
                                            @if ($m['asset']['serial'] !== '')<span class="tr-sub">SN: {{ $m['asset']['serial'] }}</span>@endif
                                        </td>
                                        <td>
                                            {{ $m['from']['label'] !== '' ? $m['from']['label'] : '—' }}
                                            @if (\App\Services\MaintenanceForms\TransferReportService::isPledgedSite($m['from']['site']))
                                                <span class="tr-sub"><span class="tr-badge pledged" title="Rạp có tài sản đăng ký đảm bảo ngân hàng – kiểm tra mã tài sản trước khi điều chuyển">TS phong tỏa?</span></span>
                                            @endif
                                        </td>
                                        <td class="tr-arrow">→</td>
                                        <td>
                                            {{ $m['to']['label'] !== '' ? $m['to']['label'] : '—' }}
                                            @if ($m['to_user'] !== '')<span class="tr-sub">cấp cho {{ $m['to_user'] }}</span>@endif
                                        </td>
                                        <td>
                                            {{ $m['by'] }}
                                            @if ($m['note'] !== '')<span class="tr-sub">{{ \Illuminate\Support\Str::limit($m['note'], 120) }}</span>@endif
                                        </td>
                                        <td>
                                            @if ($m['document'])
                                                <a href="{{ route('transfers.edit', $m['document']['id']) }}">{{ $m['document']['number'] }}</a>
                                            @else
                                                <span class="text-muted">Chưa có</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="text-center text-muted" style="padding:20px">Không có lần điều chuyển nào trong khoảng này.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if (count($moves) > $pageSize)
                        <div class="tr-more">
                            <button type="button" class="btn btn-default btn-sm tr-more-btn" data-table="moves">
                                <i class="fas fa-chevron-down" aria-hidden="true"></i> <span>Xem thêm {{ $pageSize }} dòng (còn {{ count($moves) - $pageSize }})</span>
                            </button>
                        </div>
                    @endif
                    @if ($canEdit && $ready && count($moves))
                        <div class="tr-bar">
                            <button type="submit" class="btn btn-primary" id="tr-create" disabled>
                                <i class="fas fa-file-signature" aria-hidden="true"></i> Lập biên bản (<span id="tr-count">0</span> thiết bị)
                            </button>
                            <span class="text-muted" id="tr-hint" style="font-size:12px; margin-left:8px">Chọn các thiết bị cùng một lần bàn giao.</span>
                        </div>
                    @endif
                </form>
            </div>
        </div>

        {{-- ====== Biên bản ====== --}}
        <div class="box box-default" id="tr-docs">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-file-signature" aria-hidden="true"></i> Biên bản điều chuyển</h2>
            </div>
            <div class="box-body">
                <form method="GET" action="{{ route('transfers.index') }}#tr-docs" class="form-inline tr-filters">
                    @foreach (['from', 'to', 'site_from', 'site_to', 'q'] as $keep)
                        <input type="hidden" name="{{ $keep }}" value="{{ $filters[$keep] }}">
                    @endforeach
                    <input type="hidden" name="cross" value="{{ $filters['cross'] ? 1 : 0 }}">
                    <div class="form-group">
                        <label for="tr-ds">Tình trạng</label>
                        <select id="tr-ds" name="doc_status" class="form-control input-sm">
                            <option value="">-- Tất cả --</option>
                            <option value="open" @selected($filters['doc_status'] === 'open')>Chờ nhận lại bản ký</option>
                            <option value="overdue" @selected($filters['doc_status'] === 'overdue')>Quá hạn trả</option>
                            <option value="returned" @selected($filters['doc_status'] === 'returned')>Đã nhận lại bản ký</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="tr-dq">Tìm (số phiếu, rạp, người giao / nhận)</label>
                        <input type="text" id="tr-dq" name="doc_q" value="{{ $filters['doc_q'] }}" class="form-control input-sm" style="min-width:220px">
                    </div>
                    <div class="form-group"><button type="submit" class="btn btn-primary btn-sm">Lọc</button></div>
                </form>

                <div class="table-responsive">
                    <table class="table table-striped table-condensed tr-table" data-paged="docs">
                        <thead>
                            <tr>
                                <th>Số phiếu</th>
                                <th>Ngày</th>
                                <th>Từ → Đến</th>
                                <th class="text-center">Số TB</th>
                                <th>Người giao / nhận</th>
                                <th>Tình trạng</th>
                                <th class="text-right">Thao tác</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php $docIndex = 0; @endphp
                            @forelse ($documents as $d)
                                @php [$cls, $lbl] = $docStatus($d); $docIndex++; @endphp
                                <tr class="tr-row{{ $docIndex > $pageSize ? ' tr-paged' : '' }}">
                                    <td><a href="{{ route('transfers.edit', $d['id']) }}"><strong>{{ $d['number'] }}</strong></a></td>
                                    <td>{{ $d['date']->format('d/m/Y') }}</td>
                                    <td>
                                        {{ $d['from_site'] ?: '—' }} <span class="tr-arrow">→</span> {{ $d['to_site'] ?: '—' }}
                                        @if ($d['reason'] !== '')<span class="tr-sub">{{ \Illuminate\Support\Str::limit($d['reason'], 80) }}</span>@endif
                                    </td>
                                    <td class="text-center">{{ $d['item_count'] }}</td>
                                    <td>
                                        {{ $d['giver_name'] ?: '…' }} <span class="tr-arrow">→</span> {{ $d['receiver_name'] ?: '…' }}
                                    </td>
                                    <td><span class="tr-badge {{ $cls }}">{{ $lbl }}</span></td>
                                    <td class="text-right" style="white-space:nowrap">
                                        <a href="{{ route('transfers.export', $d['id']) }}" class="btn btn-success btn-xs" title="Tải Excel để in trình ký"><i class="fas fa-file-excel" aria-hidden="true"></i> Excel</a>
                                        @if ($canEdit)
                                            <form method="POST" action="{{ route('transfers.returned', $d['id']) }}" style="display:inline">
                                                @csrf
                                                <input type="hidden" name="returned" value="{{ $d['status'] === 'returned' ? 0 : 1 }}">
                                                <button type="submit" class="btn btn-default btn-xs">
                                                    {!! $d['status'] === 'returned' ? '<i class="fas fa-undo" aria-hidden="true"></i> Bỏ đã nhận' : '<i class="fas fa-check" aria-hidden="true"></i> Đã nhận lại bản ký' !!}
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted" style="padding:20px">Chưa có biên bản nào.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if (count($documents) > $pageSize)
                    <div class="tr-more">
                        <button type="button" class="btn btn-default btn-sm tr-more-btn" data-table="docs">
                            <i class="fas fa-chevron-down" aria-hidden="true"></i> <span>Xem thêm {{ $pageSize }} dòng (còn {{ count($documents) - $pageSize }})</span>
                        </button>
                    </div>
                @endif

                @if ($canEdit && $ready)
                    <form method="POST" action="{{ route('transfers.create-empty') }}" class="form-inline" style="margin-top:10px">
                        @csrf
                        <strong style="margin-right:6px">Lập biên bản không theo lịch sử:</strong>
                        <input type="text" name="from_site" class="form-control input-sm" placeholder="Rạp giao" list="tr-site-list" aria-label="Rạp giao">
                        <input type="text" name="to_site" class="form-control input-sm" placeholder="Rạp nhận" list="tr-site-list" aria-label="Rạp nhận">
                        <input type="date" name="doc_date" class="form-control input-sm" value="{{ now()->format('Y-m-d') }}" aria-label="Ngày">
                        <button type="submit" class="btn btn-default btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Tạo biên bản trống</button>
                        <datalist id="tr-site-list">
                            @foreach ($sites as $s)<option value="{{ $s }}">@endforeach
                        </datalist>
                    </form>
                @endif
            </div>
        </div>

    </div>
</div>
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    (function () {
        var page = 20;
        document.querySelectorAll('.tr-more-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var table = document.querySelector('table[data-paged="' + btn.getAttribute('data-table') + '"]');
                if (!table) { return; }
                var hidden = table.querySelectorAll('tr.tr-paged');
                for (var i = 0; i < hidden.length && i < page; i++) { hidden[i].classList.remove('tr-paged'); }
                var left = hidden.length - Math.min(page, hidden.length);
                if (left <= 0) {
                    btn.parentNode.style.display = 'none';
                } else {
                    btn.querySelector('span').textContent = 'Xem thêm ' + Math.min(page, left) + ' dòng (còn ' + left + ')';
                }
            });
        });

        var max = {{ \App\Services\MaintenanceForms\TransferReportService::MAX_ITEMS }};
        var btn = document.getElementById('tr-create');
        var count = document.getElementById('tr-count');
        var hint = document.getElementById('tr-hint');
        function refresh() {
            var n = document.querySelectorAll('.tr-pick:checked').length;
            if (!btn) { return; }
            count.textContent = n;
            btn.disabled = n === 0 || n > max;
            hint.textContent = n > max ? ('Mẫu biên bản chỉ có ' + max + ' dòng – bỏ bớt ' + (n - max) + ' thiết bị.') : 'Chọn các thiết bị cùng một lần bàn giao.';
            hint.className = n > max ? 'text-danger' : 'text-muted';
        }
        document.querySelectorAll('.tr-pick').forEach(function (c) { c.addEventListener('change', refresh); });
        var all = document.getElementById('tr-all');
        if (all) {
            all.addEventListener('change', function () {
                document.querySelectorAll('tr:not(.tr-paged) .tr-pick').forEach(function (c) { c.checked = all.checked; });
                refresh();
            });
        }
        refresh();
    })();
</script>
@stop
