<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tự gán rạp khi xem báo cáo
    |--------------------------------------------------------------------------
    |
    | Khi mở trang Báo cáo sự cố, hệ thống tự suy ra rạp cho các sự cố chưa có
    | (theo vị trí thiết bị tại ngày xảy ra) và lưu lại. Việc này ghi DB ngay
    | trong request GET. Nếu chạy database read-replica (GET đọc replica), hãy
    | đặt INCIDENT_AUTOSTAMP_ON_VIEW=false và dùng lệnh `incident:resolve-sites`
    | theo lịch để gán rạp ở nền thay cho việc gán khi xem.
    |
    */

    'autostamp_on_view' => env('INCIDENT_AUTOSTAMP_ON_VIEW', true),

];
