<?php

/*
 |--------------------------------------------------------------------------
 | Budget app (Ngân sách & Chi phí) - đồng bộ spare part
 |--------------------------------------------------------------------------
 | Hai app chạy cùng server. Đặt trong .env của Snipe-IT:
 |   BUDGET_API_URL=http://127.0.0.1:8080
 |   BUDGET_API_TOKEN=<token tạo ở trang Snipe-IT trong budget app>
 | Bỏ trống BUDGET_API_TOKEN thì toàn bộ phần đồng bộ tự tắt.
*/

return [
    'url' => rtrim((string) env('BUDGET_API_URL', 'http://127.0.0.1:8080'), '/'),
    'token' => env('BUDGET_API_TOKEN'),
    'timeout' => (int) env('BUDGET_API_TIMEOUT', 8),
];
