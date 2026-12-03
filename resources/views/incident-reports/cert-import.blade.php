@extends('layouts/default')

{{-- Nạp file certificate: read expiry dates from .pem / .crt / .der / .zip and write "Hạn certificate" --}}

@section('title')
    Nạp file certificate
    @parent
@stop

@push('css')
<style>
    .ci-badge { display: inline-block; padding: 1px 8px; border-radius: 10px; font-size: 11px; font-weight: 700; white-space: nowrap; }
    .ci-badge.new { background: rgba(60,141,188,.2); color: #3c8dbc; }
    .ci-badge.changed { background: rgba(243,156,18,.22); color: #d68910; }
    .ci-badge.same { background: rgba(0,166,90,.18); color: #00a65a; }
    .ci-badge.no_field { background: rgba(221,75,57,.18); color: #dd4b39; }
    .ci-table td { vertical-align: top !important; font-size: 12px; }
    .ci-sub { display: block; font-size: 11px; opacity: .75; word-break: break-all; }
    .ci-drop { border: 2px dashed rgba(128,128,128,.5); border-radius: 6px; padding: 18px; text-align: center; }
</style>
@endpush

@section('content')
@php
    $stateLabels = ['new' => 'Mới (chưa có hạn)', 'changed' => 'Đổi hạn', 'same' => 'Giữ nguyên', 'no_field' => 'Model không có trường này'];
@endphp
<div class="row">
    <div class="col-md-12">

        @if (! $field)
            <div class="alert alert-danger">Không tìm thấy custom field "Hạn certificate" (tên có chữ "cert" và "hạn"/"expir"). Tạo field đó trong Snipe-IT trước.</div>
        @endif

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-upload" aria-hidden="true"></i> Nạp file certificate của server</h2>
                <div class="box-tools pull-right">
                    <a href="{{ route('incident-reports.index') }}#ir-certs" class="btn btn-default btn-sm">&laquo; Báo cáo sự cố</a>
                </div>
            </div>
            <div class="box-body">
                <form method="POST" action="{{ route('incident-reports.certificates.preview') }}" enctype="multipart/form-data">
                    @csrf
                    <div class="ci-drop">
                        <label for="ci-files" style="display:block; margin-bottom:8px">
                            Chọn file <code>.pem</code> <code>.crt</code> <code>.cer</code> <code>.der</code> (chọn nhiều file một lần) hoặc một file <code>.zip</code> chứa cả loạt
                        </label>
                        <input type="file" id="ci-files" name="files[]" multiple accept=".pem,.crt,.cer,.der,.cert,.zip" style="display:inline-block" required>
                        <button type="submit" class="btn btn-primary" style="margin-left:8px"><i class="fas fa-search" aria-hidden="true"></i> Đọc &amp; xem trước</button>
                    </div>
                </form>
                <p class="text-muted" style="font-size:12px; margin:10px 0 0">
                    Hệ thống tự đọc ngày hết hạn bằng OpenSSL ngay trên server Snipe-IT, file không gửi đi đâu và không được lưu lại.
                    Chỉ lấy certificate của thiết bị (bỏ CA trong file chain), serial lấy từ CN (GDC: <code>…SPB.<b>B09678</b>.SR1000…</code>; Dolby: <code>…IMS3000_…-<b>386268</b></code>)
                    rồi khớp với ô Serial của tài sản. Một server nhiều certificate thì lấy ngày hết hạn sớm nhất.
                    @if ($field) Ghi vào trường <strong>{{ $field['name'] }}</strong>. @endif
                </p>
            </div>
        </div>

        @if ($preview)
            <form method="POST" action="{{ route('incident-reports.certificates.apply') }}">
                @csrf
                <div class="box box-default">
                    <div class="box-header with-border">
                        <h2 class="box-title">Kết quả đọc <small>({{ count($preview['entries']) }} server khớp, {{ count($preview['problems']) }} file / dòng có vấn đề)</small></h2>
                    </div>
                    <div class="box-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-condensed ci-table">
                                <thead>
                                    <tr>
                                        <th style="width:28px"><input type="checkbox" id="ci-all" checked aria-label="Chọn tất cả"></th>
                                        <th>Server (Snipe-IT)</th>
                                        <th>Serial</th>
                                        <th>Certificate</th>
                                        <th>Hạn hiện tại</th>
                                        <th>Hạn mới (từ cert)</th>
                                        <th>Tình trạng</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($preview['entries'] as $e)
                                        <tr>
                                            <td>
                                                @if ($e['state'] !== 'no_field')
                                                    <input type="checkbox" name="assets[]" value="{{ $e['asset_id'] }}" class="ci-pick" @checked($e['state'] !== 'same') aria-label="Cập nhật {{ $e['asset_tag'] }}">
                                                @endif
                                            </td>
                                            <td>
                                                <a href="{{ route('hardware.show', $e['asset_id']) }}" target="_blank" rel="noopener"><strong>{{ $e['name'] !== '' ? $e['name'] : $e['asset_tag'] }}</strong></a>
                                                <span class="ci-sub">{{ $e['asset_tag'] }} · {{ $e['model'] }}</span>
                                            </td>
                                            <td>{{ $e['serial'] }}</td>
                                            <td>
                                                {{ $e['cert_model'] }}
                                                <span class="ci-sub">{{ $e['cn'] }}</span>
                                                @php $names = array_column($e['files'], 'name'); @endphp
                                                <span class="ci-sub">{{ count($names) }} file: {{ implode(', ', array_slice($names, 0, 3)) }}{{ count($names) > 3 ? '…' : '' }}</span>
                                                <span class="ci-sub" title="Thumbprint SHA-256 của certificate">SHA-256: {{ $e['sha256'] }}</span>
                                            </td>
                                            <td>{{ $e['current'] !== '' ? $e['current'] : '—' }}</td>
                                            <td><strong>{{ $e['expires']->format('d/m/Y') }}</strong></td>
                                            <td><span class="ci-badge {{ $e['state'] }}">{{ $stateLabels[$e['state']] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="text-center text-muted" style="padding:18px">Không có server nào khớp.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>

                        @if (count($preview['entries']))
                            <div class="checkbox" style="margin-top:0">
                                <label><input type="checkbox" name="attach" value="1" checked>
                                    Đính kèm file cert gốc vào tab <strong>Files</strong> của từng server (kèm thumbprint; file giống hệt đã có thì bỏ qua)</label>
                            </div>
                            @php $hasZip = false; foreach ($preview['entries'] as $pe) { if (! empty($pe['zips'])) { $hasZip = true; break; } } @endphp
                            @if ($hasZip)
                                <div class="checkbox" style="margin-top:0">
                                    <label><input type="checkbox" name="attach_zip" value="1" checked>
                                        Đính kèm luôn <strong>file .zip gốc</strong> vào đúng server mà nó chứa cert (lưu trữ nguyên cục, byte giữ nguyên)</label>
                                </div>
                            @endif
                            <button type="submit" class="btn btn-success"><i class="fas fa-save" aria-hidden="true"></i> Cập nhật hạn certificate cho các dòng đã chọn</button>
                            <span class="text-muted" style="font-size:12px; margin-left:6px">Lần sửa được ghi vào lịch sử của từng tài sản.</span>
                        @endif

                        @if (count($preview['problems']))
                            <h4 style="margin-top:20px">File / certificate không dùng được</h4>
                            <ul style="font-size:12px">
                                @foreach ($preview['problems'] as $p)
                                    <li><strong>{{ $p['file'] }}</strong>: {{ $p['reason'] }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </form>
        @endif

        {{-- ====== Kiểm tra cert ====== --}}
        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title"><i class="fas fa-fingerprint" aria-hidden="true"></i> Kiểm tra cert (thumbprint)</h2>
            </div>
            <div class="box-body">
                <form method="POST" action="{{ route('incident-reports.certificates.verify') }}" enctype="multipart/form-data" class="form-inline">
                    @csrf
                    <label for="ci-verify" style="margin-right:6px">File cert cần kiểm tra:</label>
                    <input type="file" id="ci-verify" name="verify_files[]" multiple accept=".pem,.crt,.cer,.der,.cert,.zip" style="display:inline-block" required>
                    <button type="submit" class="btn btn-default" style="margin-left:8px"><i class="fas fa-check-double" aria-hidden="true"></i> Kiểm tra</button>
                </form>
                <p class="text-muted" style="font-size:12px; margin:8px 0 0">
                    So thumbprint của file với các cert đã đính kèm trên server: biết file tải về còn nguyên, đúng cert của server nào, hay cert server đã đổi. Không ghi gì vào Snipe-IT.
                </p>

                @if ($verify !== null)
                    @php $vLabels = ['match' => ['same', 'Khớp'], 'other' => ['no_field', 'Cert của server khác'], 'different' => ['no_field', 'Không khớp'], 'none' => ['new', 'Chưa lưu cert'], 'unknown' => ['changed', 'Không rõ server'], 'invalid' => ['no_field', 'File lỗi']]; @endphp
                    <div class="table-responsive" style="margin-top:12px">
                        <table class="table table-striped table-condensed ci-table">
                            <thead><tr><th>File</th><th>Certificate</th><th>Hết hạn</th><th>Server</th><th>Kết quả</th></tr></thead>
                            <tbody>
                                @foreach ($verify as $v)
                                    <tr>
                                        <td>{{ $v['file'] }}</td>
                                        <td>
                                            {{ $v['cn'] ?? '' }}
                                            @if (! empty($v['sha256']))<span class="ci-sub">SHA-256: {{ $v['sha256'] }}</span>@endif
                                        </td>
                                        <td>{{ isset($v['expires']) ? $v['expires']->format('d/m/Y') : '' }}</td>
                                        <td>
                                            @if (! empty($v['asset']))
                                                <a href="{{ route('hardware.show', $v['asset']->id) }}#files" target="_blank" rel="noopener">{{ $v['asset']->name ?: $v['asset']->asset_tag }}</a>
                                                <span class="ci-sub">{{ $v['asset']->asset_tag }} · SN {{ $v['asset']->serial }}</span>
                                            @endif
                                            @if (! empty($v['attached']))
                                                <span class="ci-sub">File đã lưu: {{ $v['attached']->filename }} ({{ \Carbon\Carbon::parse($v['attached']->created_at)->format('d/m/Y') }})</span>
                                            @endif
                                        </td>
                                        <td>
                                            <span class="ci-badge {{ $vLabels[$v['state']][0] ?? 'changed' }}">{{ $vLabels[$v['state']][1] ?? $v['state'] }}</span>
                                            <span class="ci-sub">{{ $v['message'] }}</span>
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
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    (function () {
        var all = document.getElementById('ci-all');
        if (all) {
            all.addEventListener('change', function () {
                document.querySelectorAll('.ci-pick').forEach(function (c) { c.checked = all.checked; });
            });
        }
    })();
</script>
@stop
