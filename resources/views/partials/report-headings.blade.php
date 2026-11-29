{{-- Bolder box titles on the custom report pages (sự cố, KPI, tra cứu, bảo hành, lịch bảo trì, điều chuyển).
     Loaded after Branding > Custom CSS so it wins over the theme. --}}
<style>
    .content-wrapper .box > .box-header.with-border,
    .content-wrapper .box > .box-header {
        background: linear-gradient(90deg, rgba(240, 163, 10, .16) 0%, rgba(60, 141, 188, .08) 55%, rgba(60, 141, 188, 0) 100%);
        border-left: 5px solid #f0a30a;
        border-bottom: 1px solid rgba(128, 128, 128, .35);
        padding: 12px 14px;
    }
    .content-wrapper .box > .box-header .box-title {
        font-size: 19px !important;
        font-weight: 700 !important;
        letter-spacing: .2px;
        color: #133a7a !important;
    }
    .content-wrapper .box > .box-header .box-title > i,
    .content-wrapper .box > .box-header .box-title > .fa,
    .content-wrapper .box > .box-header .box-title > .fas,
    .content-wrapper .box > .box-header .box-title > .far {
        color: #f0a30a !important;
        margin-right: 6px;
    }
    .content-wrapper .box > .box-header .box-title small {
        font-size: 13px;
        font-weight: 400;
        color: inherit;
        opacity: .75;
    }
    /* Sub-titles inside a box (e.g. "Số sự cố & suất hủy theo rạp × tháng") */
    .content-wrapper .box .box-body > h4 {
        font-size: 17px;
        font-weight: 700;
        color: #133a7a;
        border-left: 4px solid #3c8dbc;
        padding-left: 10px;
    }
    html[data-theme="dark"] .content-wrapper .box > .box-header .box-title,
    html[data-theme="dark"] .content-wrapper .box .box-body > h4 {
        color: #ffffff !important;
    }
    html[data-theme="dark"] .content-wrapper .box > .box-header.with-border,
    html[data-theme="dark"] .content-wrapper .box > .box-header {
        background: linear-gradient(90deg, rgba(240, 163, 10, .22) 0%, rgba(60, 141, 188, .12) 55%, rgba(60, 141, 188, 0) 100%);
    }
</style>
