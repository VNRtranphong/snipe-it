@extends('layouts/default')

{{-- Biên bản điều chuyển, bàn giao nội bộ: header + lines, export for signature --}}

@section('title')
    Biên bản {{ $doc['number'] }}
    @parent
@stop

@push('css')
<style>
    .bb-form label { font-weight: 600; font-size: 12px; margin-bottom: 2px; }
    .bb-form .form-group { margin-bottom: 10px; }
    .bb-items td, .bb-items th { vertical-align: middle !important; font-size: 12px; }
    .bb-items input.form-control { height: 28px; padding: 2px 6px; font-size: 12px; }
    .bb-items .bb-desc { min-width: 260px; }
    .bb-sub { display: block; font-size: 11px; opacity: .75; }
    .bb-badge { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 12px; font-weight: 700; }
    .bb-badge.open { background: rgba(60,141,188,.2); color: #3c8dbc; }
    .bb-badge.overdue { background: rgba(221,75,57,.18); color: #dd4b39; }
    .bb-badge.returned { background: rgba(0,166,90,.18); color: #00a65a; }
    tr.bb-del td { opacity: .45; text-decoration: line-through; }
</style>
@endpush

@section('content')
@php
    $locked = $doc['status'] === 'returned';
    $editable = $canEdit && ! $locked;
    $status = $doc['status'] === 'returned' ? ['returned', 'Đã nhận lại bản ký '.($doc['returned_at'] ? \Carbon\Carbon::parse($doc['returned_at'])->format('d/m/Y') : '')]
        : ($doc['overdue'] ? ['overdue', 'Quá hạn trả bản ký (hạn '.$doc['deadline']->format('d/m/Y').')'] : ['open', 'Chờ nhận lại bản ký – hạn '.$doc['deadline']->format('d/m/Y')]);
    $v = fn (string $k) => old('doc.'.$k, $doc[$k] ?? '');
@endphp
<div class="row">
    <div class="col-md-12">

        @if ($doc['pledged'])
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i>
                Rạp giao <strong>{{ $doc['from_site'] }}</strong> nằm trong danh sách có tài sản <strong>đăng ký đảm bảo ngân hàng (phong tỏa)</strong>.
                Kiểm tra mã tài sản kế toán trước khi điều chuyển.
            </div>
        @endif

        <form method="POST" action="{{ route('transfers.update', $doc['id']) }}" class="bb-form" id="bb-form">
            @csrf
            {{-- set to 1 by the "Lưu & xuất" buttons (a clicked button may be disabled on submit and then not sent) --}}
            <input type="hidden" name="export" value="0" id="bb-export">
            <div class="box box-default">
                <div class="box-header with-border">
                    <h2 class="box-title">
                        <i class="fas fa-file-signature" aria-hidden="true"></i> {{ $doc['number'] }}
                        <span class="bb-badge {{ $status[0] }}" style="margin-left:8px">{{ $status[1] }}</span>
                    </h2>
                    <div class="box-tools pull-right">
                        <a href="{{ route('transfers.index') }}#tr-docs" class="btn btn-default btn-sm">&laquo; Danh sách</a>
                        @if ($editable)
                            {{-- saves the form first, so what is typed is in the file --}}
                            <button type="submit" class="btn btn-success btn-sm bb-export-btn">
                                <i class="fas fa-file-excel" aria-hidden="true"></i> Lưu &amp; xuất Excel in trình ký
                            </button>
                        @else
                            <a href="{{ route('transfers.export', $doc['id']) }}" class="btn btn-success btn-sm">
                                <i class="fas fa-file-excel" aria-hidden="true"></i> Xuất Excel in trình ký
                            </a>
                        @endif
                    </div>
                </div>
                <div class="box-body">
                    <div class="row">
                        <div class="col-md-2 form-group">
                            <label for="bb-date">Ngày biên bản</label>
                            <input type="date" id="bb-date" name="doc[doc_date]" class="form-control" value="{{ old('doc.doc_date', $doc['date']->format('Y-m-d')) }}" @disabled(! $editable) required>
                        </div>
                        <div class="col-md-10">
                            <p class="text-muted" style="font-size:12px; margin-top:22px">
                                Số phiếu tự cấp: <code>{{ \App\Services\MaintenanceForms\TransferReportService::NUMBER_PREFIX }}/&lt;mã rạp nhận&gt;-&lt;số thứ tự trong ngày&gt;-&lt;ngày&gt;-{{ \App\Services\MaintenanceForms\TransferReportService::NUMBER_SUFFIX }}</code>.
                                Đổi ngày hoặc Entity rạp nhận thì số phiếu được cấp lại khi Lưu. Cột "Mã tài sản" (mã kế toán) để trống để ghi tay.
                            </p>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-6">
                            <h4 style="margin-top:0">Bên giao</h4>
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label for="bb-fs">Rạp giao</label>
                                    <input type="text" id="bb-fs" name="doc[from_site]" class="form-control" value="{{ $v('from_site') }}" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-fe">Bộ phận (Entity)</label>
                                    <input type="text" id="bb-fe" name="doc[from_entity]" class="form-control" value="{{ $v('from_entity') }}" list="bb-entities" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-gn">Người giao</label>
                                    <input type="text" id="bb-gn" name="doc[giver_name]" class="form-control" value="{{ $v('giver_name') }}" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-gt">Chức vụ</label>
                                    <input type="text" id="bb-gt" name="doc[giver_title]" class="form-control" value="{{ $v('giver_title') }}" @disabled(! $editable)>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <h4 style="margin-top:0">Bên nhận</h4>
                            <div class="row">
                                <div class="col-sm-6 form-group">
                                    <label for="bb-ts">Rạp nhận</label>
                                    <input type="text" id="bb-ts" name="doc[to_site]" class="form-control" value="{{ $v('to_site') }}" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-te">Bộ phận (Entity)</label>
                                    <input type="text" id="bb-te" name="doc[to_entity]" class="form-control" value="{{ $v('to_entity') }}" list="bb-entities" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-rn">Người nhận</label>
                                    <input type="text" id="bb-rn" name="doc[receiver_name]" class="form-control" value="{{ $v('receiver_name') }}" @disabled(! $editable)>
                                </div>
                                <div class="col-sm-6 form-group">
                                    <label for="bb-rt">Chức vụ</label>
                                    <input type="text" id="bb-rt" name="doc[receiver_title]" class="form-control" value="{{ $v('receiver_title') }}" @disabled(! $editable)>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="bb-reason">Lý do điều chuyển</label>
                        <input type="text" id="bb-reason" name="doc[reason]" class="form-control" maxlength="1000" value="{{ $v('reason') }}" @disabled(! $editable)>
                    </div>
                    <datalist id="bb-entities">
                        @foreach ($entities as $code => $name)
                            <option value="{{ $code }}">{{ $name }}</option>
                        @endforeach
                    </datalist>
                </div>
            </div>

            <div class="box box-default">
                <div class="box-header with-border">
                    <h2 class="box-title">Cụ thể như sau <small>({{ count($items) }}/{{ $maxItems }} dòng)</small></h2>
                </div>
                <div class="box-body">
                    <div class="table-responsive">
                        <table class="table table-condensed bb-items">
                            <thead>
                                <tr>
                                    <th>STT</th>
                                    <th>Tên tài sản – Model – Xuất xứ</th>
                                    <th style="width:70px">ĐVT</th>
                                    <th style="width:60px">SL</th>
                                    <th style="width:110px">Tình trạng</th>
                                    <th style="width:100px">Hạn BH</th>
                                    <th style="width:130px">Nhà cung cấp</th>
                                    <th style="width:120px">CP vận chuyển</th>
                                    <th>Ghi chú</th>
                                    @if ($editable)<th class="text-center">Xóa</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @php $stt = 0; @endphp
                                @forelse ($items as $it)
                                    @php $stt++; $n = 'items['.$it['id'].']'; @endphp
                                    <tr>
                                        <td>{{ $stt }}</td>
                                        <td>
                                            @if ($editable)
                                                <input type="text" class="form-control bb-desc" name="{{ $n }}[description]" value="{{ $it['description'] }}" maxlength="255" aria-label="Tên tài sản">
                                            @else
                                                {{ $it['description'] }}
                                            @endif
                                            <span class="bb-sub">
                                                {{ $it['from_place'] ?: '—' }} → {{ $it['to_place'] ?: '—' }}
                                                @if ($it['asset_id']) · <a href="{{ route('hardware.show', $it['asset_id']) }}">xem tài sản</a>@endif
                                            </span>
                                        </td>
                                        @foreach (['unit' => 30, 'quantity' => 10, 'condition' => 191, 'warranty_end' => 30, 'supplier' => 191, 'shipping_cost' => 20] as $field => $max)
                                            <td>
                                                @php $val = $field === 'quantity' ? \App\Services\MaintenanceForms\TransferReportService::qty($it['quantity']) : ($field === 'shipping_cost' && $it['shipping_cost'] !== null ? number_format((float) $it['shipping_cost'], 0, ',', '.') : (string) ($it[$field] ?? '')); @endphp
                                                @if ($editable)
                                                    <input type="text" class="form-control" name="{{ $n }}[{{ $field }}]" value="{{ $val }}" maxlength="{{ $max }}" aria-label="{{ $field }}"
                                                           @if ($field === 'shipping_cost') inputmode="numeric" placeholder="VNĐ" @endif>
                                                @else
                                                    {{ $val }}
                                                @endif
                                            </td>
                                        @endforeach
                                        <td>
                                            @if ($editable)
                                                <input type="text" class="form-control" name="{{ $n }}[note]" value="{{ $it['note'] }}" maxlength="1000" aria-label="Ghi chú">
                                            @else
                                                {{ $it['note'] }}
                                            @endif
                                        </td>
                                        @if ($editable)
                                            <td class="text-center"><input type="checkbox" class="bb-delete" name="{{ $n }}[delete]" value="1" aria-label="Xóa dòng"></td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="text-center text-muted" style="padding:16px">Chưa có thiết bị. Thêm bằng mã tài sản hoặc serial bên dưới.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($editable)
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save" aria-hidden="true"></i> Lưu biên bản</button>
                        <button type="submit" class="btn btn-success bb-export-btn" style="margin-left:6px"><i class="fas fa-file-excel" aria-hidden="true"></i> Lưu &amp; xuất Excel</button>
                    @elseif ($locked)
                        <p class="text-muted">Biên bản đã nhận lại bản ký nên không sửa được. Bỏ đánh dấu "đã nhận lại" nếu cần sửa.</p>
                    @endif
                </div>
            </div>
        </form>

        @if ($canEdit)
            <div class="box box-default">
                <div class="box-body">
                    @if ($editable && count($items) < $maxItems)
                        <form method="POST" action="{{ route('transfers.assets', $doc['id']) }}" class="form-inline" style="margin-bottom:10px">
                            @csrf
                            <label for="bb-codes" style="margin-right:6px">Thêm thiết bị (mã tài sản Snipe hoặc serial, cách nhau dấu phẩy):</label>
                            <input type="text" id="bb-codes" name="codes" class="form-control input-sm" style="min-width:320px" required>
                            <button type="submit" class="btn btn-default btn-sm"><i class="fas fa-plus" aria-hidden="true"></i> Thêm</button>
                            <small class="text-muted">Lưu biên bản trước nếu đang sửa dở.</small>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('transfers.returned', $doc['id']) }}" style="display:inline-block; margin-right:8px">
                        @csrf
                        <input type="hidden" name="returned" value="{{ $locked ? 0 : 1 }}">
                        <button type="submit" class="btn {{ $locked ? 'btn-default' : 'btn-primary' }}">
                            {!! $locked ? '<i class="fas fa-undo" aria-hidden="true"></i> Bỏ đánh dấu đã nhận lại' : '<i class="fas fa-check" aria-hidden="true"></i> Đã nhận lại bản ký' !!}
                        </button>
                    </form>
                    @if (! $locked)
                        <form method="POST" action="{{ route('transfers.delete', $doc['id']) }}" style="display:inline-block">
                            @csrf
                            <button type="submit" class="btn btn-default bb-confirm" data-confirm="Xóa biên bản {{ $doc['number'] }}? Các lần điều chuyển sẽ trở lại 'chưa có biên bản'.">
                                <i class="fas fa-trash" aria-hidden="true"></i> Xóa biên bản
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif

    </div>
</div>
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    (function () {
        var exportFlag = document.getElementById('bb-export');
        document.querySelectorAll('#bb-form button[type="submit"]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (exportFlag) { exportFlag.value = btn.classList.contains('bb-export-btn') ? '1' : '0'; }
            });
        });
        document.querySelectorAll('.bb-delete').forEach(function (box) {
            box.addEventListener('change', function () { box.closest('tr').classList.toggle('bb-del', box.checked); });
        });
        document.querySelectorAll('.bb-confirm').forEach(function (btn) {
            btn.addEventListener('click', function (e) {
                if (!window.confirm(btn.getAttribute('data-confirm'))) { e.preventDefault(); }
            });
        });
    })();
</script>
@stop
