@extends('layouts/default')

{{-- Sao lưu / phục hồi thư mục maintenances (báo cáo dịch vụ, hình ảnh sự cố) --}}

@section('title')
    Sao lưu Maintenance
    @parent
@stop

@section('content')
<div class="row">
    <div class="col-md-10 col-md-offset-1">

        @if (session('success'))
            <div class="alert alert-success">
                <i class="fas fa-check-circle" aria-hidden="true"></i> {{ session('success') }}
            </div>
        @endif
        @if (session('error'))
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ session('error') }}
            </div>
        @endif

        <div class="box box-default">
            <div class="box-header with-border">
                <h2 class="box-title">
                    <i class="fas fa-database" aria-hidden="true"></i> Sao lưu Maintenance
                </h2>
                <div class="box-tools pull-right">
                    <form method="POST" action="{{ route('incident-reports.maintenance-backups.run') }}" style="display:inline">
                        @csrf
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fas fa-plus" aria-hidden="true"></i> Tạo bản sao lưu ngay
                        </button>
                    </form>
                </div>
            </div>

            <div class="box-body">
                <p class="text-muted" style="margin-bottom:14px">
                    Đây là bản sao lưu riêng của thư mục <code>storage/private_uploads/maintenances</code>
                    (báo cáo dịch vụ, hình ảnh sự cố), tách khỏi backup chính cho nhẹ. Hệ thống tự chạy hằng tuần;
                    ông cũng có thể tạo thủ công tại đây. <strong>Phục hồi sẽ ghi đè</strong> các file trùng tên trong thư mục này.
                </p>

                @if (count($backups) === 0)
                    <div class="alert alert-info" style="margin-bottom:0">
                        <i class="fas fa-info-circle" aria-hidden="true"></i>
                        Chưa có bản sao lưu nào. Bấm <strong>Tạo bản sao lưu ngay</strong> để tạo bản đầu tiên.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-striped">
                            <thead>
                                <tr>
                                    <th style="width:48px">STT</th>
                                    <th>Tên file</th>
                                    <th style="width:120px">Kích thước</th>
                                    <th style="width:170px">Thời gian</th>
                                    <th style="width:220px" class="text-right">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($backups as $i => $b)
                                    <tr>
                                        <td>{{ $i + 1 }}</td>
                                        <td>
                                            <i class="fas fa-file-archive text-muted" aria-hidden="true"></i>
                                            {{ $b['name'] }}
                                            @if ($i === 0)
                                                <span class="label label-success" style="margin-left:6px">Mới nhất</span>
                                            @endif
                                        </td>
                                        <td>{{ \App\Services\MaintenanceForms\MaintenanceBackupService::humanSize($b['bytes']) }}</td>
                                        <td>{{ \Carbon\Carbon::createFromTimestamp($b['modified'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                                        <td class="text-right">
                                            <a href="{{ route('incident-reports.maintenance-backups.download', ['file' => $b['name']]) }}"
                                               class="btn btn-default btn-xs">
                                                <i class="fas fa-download" aria-hidden="true"></i> Tải về
                                            </a>
                                            <form method="POST" action="{{ route('incident-reports.maintenance-backups.restore') }}"
                                                  class="mb-restore-form" style="display:inline">
                                                @csrf
                                                <input type="hidden" name="file" value="{{ $b['name'] }}">
                                                <button type="submit" class="btn btn-warning btn-xs mb-restore-btn"
                                                        data-file="{{ $b['name'] }}">
                                                    <i class="fas fa-undo" aria-hidden="true"></i> Phục hồi
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <div class="box-footer">
                <a href="{{ route('incident-reports.index') }}" class="btn btn-link">
                    <i class="fas fa-arrow-left" aria-hidden="true"></i> Quay lại Báo cáo sự cố
                </a>
            </div>
        </div>

    </div>
</div>
@stop

@section('moar_scripts')
<script nonce="{{ csrf_token() }}">
    (function () {
        var forms = document.querySelectorAll('.mb-restore-form');
        Array.prototype.forEach.call(forms, function (form) {
            form.addEventListener('submit', function (e) {
                var btn = form.querySelector('.mb-restore-btn');
                var file = btn ? btn.getAttribute('data-file') : '';
                var first = window.confirm('Phục hồi từ bản sao lưu:\n' + file +
                    '\n\nCác file trùng tên trong thư mục maintenances sẽ bị GHI ĐÈ. Tiếp tục?');
                if (!first) { e.preventDefault(); return; }
                var second = window.confirm('Xác nhận lần cuối: thực hiện phục hồi ngay bây giờ?');
                if (!second) { e.preventDefault(); }
            });
        });
    })();
</script>
@stop
