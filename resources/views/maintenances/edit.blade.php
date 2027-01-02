@extends('layouts/default')

{{-- Page title --}}
@section('title')
    @if ($item->id)
        {{ trans('admin/maintenances/form.update') }}
    @else
        {{ trans('admin/maintenances/form.create') }}
    @endif
    @parent
@stop

{{-- Page content --}}
@section('content')

    <x-container class="col-lg-8 col-lg-offset-2 col-md-10 col-md-offset-1 col-sm-12 col-sm-offset-0">

        <x-form :$item route="{{ $item->id ? route('maintenances.update', $item->id) : route('maintenances.store') }}">

            <x-box top_submit>
                @if ($item->id)
                    <x-slot:header>{{ $item->title }}</x-slot:header>
                @endif

                <x-form.row
                    :label="trans('general.name')"
                    :$item
                    name="name"
                    required
					placeholder="Nhập tên sự cố, hoặc  Bảo trì nếu là bảo trì định kỳ"
                />

                @if (! $item->id)
                    @include ('partials.forms.edit.asset-select', [
                        'translated_name' => trans('general.assets'),
                        'fieldname' => 'selected_assets[]',
                        'multiple' => true,
                        'required' => true,
                        'select_id' => 'assigned_assets_select',
                        'asset_selector_div_id' => 'assets_for_maintenance_div',
                        'asset_ids' => $item->id ? $item->asset()->pluck('id')->toArray() : old('selected_assets'),
                        'asset_id' => $item->id ? $item->asset()->pluck('id')->toArray() : null,
                    ])
                @else
                    @if ($item->asset->company)
                        <x-form.static :label="trans('general.company')">{{ $item->asset->company->name }}</x-form.static>
                    @endif

                    <x-form.static :label="trans('general.asset')">
                        {{ $item->asset ? $item->asset->present()->fullName : '' }}
                    </x-form.static>

                    @if ($item->asset->location)
                        <x-form.static :label="trans('general.location')">{{ $item->asset->location->name }}</x-form.static>
                    @endif
                @endif

                @include ('partials.forms.edit.maintenance_type')

                <x-form.row
                    :label="trans('admin/maintenances/form.responsible_party')"
                    name="responsible_party_id"
                >
                    <x-slot:input>
                        <select
                            class="js-data-ajax select2"
                            data-endpoint="users"
                            name="responsible_party_id"
                            id="responsible_party_id"
                            data-placeholder="{{ trans('general.select_user') }}"
                            aria-label="responsible_party_id"
                            style="width: 100%;"
                        >
                            @if ($item->responsibleParty)
                                <option value="{{ $item->responsibleParty->id }}" selected="selected">
                                    {{ $item->responsibleParty->display_name }}
                                </option>
                            @elseif (! $item->id)
                                <option value="{{ auth()->id() }}" selected="selected">
                                    {{ auth()->user()->display_name }}
                                </option>
                            @endif
                        </select>
                    </x-slot:input>
                </x-form.row>

                <x-form.row
                    :label="trans('admin/maintenances/form.start_date')"
                    name="start_date"
                    type="datetimepicker"
                    :item="$item"
                    input_div_class="col-md-4"
                />

{{--
                <x-form.row
                    :label="trans('admin/maintenances/form.completion_date')"
                    name="expected_completion_date"
                    type="datetimepicker"
                    :item="$item"
                    input_div_class="col-md-4"
                    :default_now="false"
                />
 --}}
                {{-- Editable actual-completion date. Available on create as
                     well as edit so users can backfill historical
                     maintenances that were already done before being
                     recorded. Setting this from null → date is equivalent
                     to clicking Mark Complete (fires MaintenanceComplete,
                     stamps completed_by, computes asset_maintenance_time).
                     Clearing it un-completes the row.

                     default_now MUST stay false — the field must never
                     prefill with today. Editing a maintenance to change
                     something unrelated should not accidentally stamp it
                     complete just because the datetimepicker helpfully
                     defaulted the empty value to now. --}}
                <x-form.row
                    :label="trans('admin/maintenances/form.completed_at')"
                    name="completed_at"
                    type="datetimepicker"
                    :item="$item"
                    input_div_class="col-md-4"
                    :help_text="trans('admin/maintenances/form.completed_at_help')"
                    :default_now="false"
                />

                <x-input.supplier-select
                    :label="trans('general.supplier')"
                    name="supplier_id"
                    :selected="old('supplier_id', $item->supplier_id)"
                />

                <x-form.checkbox-row
                    name="is_warranty"
                    :label="trans('admin/maintenances/form.is_warranty')"
                    :item="$item"
                />

                <x-input.purchase-cost
                    name="cost"
                    :label="trans('admin/maintenances/form.cost')"
                    :item="$item"
                    :currencyType="$item->asset?->location?->currency ?: null"
                />

                <x-form.row
                    :label="'Mô tả sự cố'"
                    :$item
                    name="url"
                    type="textarea"
                    placeholder="Nhập mô tả sự cố — sẽ đưa vào cột Mô tả sự cố trên biên bản sự cố"
                />

                <x-form.row
                    :label="'Ghi chú'"
                    :$item
                    name="incident_remark"
                    type="textarea"
                    placeholder="Ghi chú — sẽ đưa vào cột Ghi chú trên biên bản sự cố"
                />

                <x-form.row
                    :label="'Phương án xử lý'"
                    :$item
                    name="incident_solution"
                    type="textarea"
                    placeholder="Phương án xử lý — đưa vào cột Phương án trên Service Report"
                />

                <x-form.row
                    :label="'Vật tư cần dùng'"
                    :$item
                    name="incident_materials"
                    type="textarea"
                    placeholder="Vật tư cần dùng — đưa vào mục C (Vật tư) trên Service Report"
                />

                @if (filled(config('budget.token')) && filled(config('budget.url')))
                <x-form.row
                    :label="'Spare đã xuất (budget app)'"
                    name="budget_spare_cost_ids"
                >
                    <x-slot:input>
                        <select
                            class="select2"
                            multiple
                            name="budget_spare_cost_ids[]"
                            id="budget_spare_select"
                            data-placeholder="Chọn lần xuất spare bên budget để gắn vào sự cố này"
                            aria-label="budget_spare_cost_ids"
                            style="width: 100%;"
                        ></select>
                        <p class="help-block">
                            Chọn xong sẽ tự thêm vào “Vật tư cần dùng” và điền chi phí (khi chi phí còn trống) lúc lưu.
                            Chỉ hiện những lần xuất spare <strong>chưa</strong> gắn vào sự cố nào khác.
                        </p>
                    </x-slot:input>
                </x-form.row>
                @endif

                <x-input.image-upload :item="$item" :imagePath="app('maintenances_path')"/>
                <x-input.file-upload inputId="maintenanceFileUpload"/>

                <x-form.row
                    :label="trans('general.huy')"
                    :$item
                    name="notes"
                    type="number"
					placeholder="Nhập Số Suất Hủy tính cho Tech"
                />

                <x-form.row
                    :label="trans('general.huy_cinema')"
                    :$item
                    name="cancelled_shows_cinema"
                    type="number"
                    placeholder="Nhập Số Suất Hủy tính cho Rạp"
                />

            </x-box>

        </x-form>

    </x-container>

@stop

@section('moar_scripts')
@if (filled(config('budget.token')) && filled(config('budget.url')))
<script>
(function () {
    var $sel = $('#budget_spare_select');
    if (!$sel.length) { return; }
    var endpoint = '{{ route('maintenances.budgetSpare') }}';

    function assetIds() {
        @if ($item->id)
            return [{{ (int) ($item->asset->id ?? 0) }}];
        @else
            var v = $('#assigned_assets_select').val() || [];
            return (Array.isArray(v) ? v : [v]).filter(Boolean);
        @endif
    }

    function reload() {
        var ids = assetIds();
        $sel.val(null).empty().trigger('change');
        if (!ids.length) { return; }
        $.getJSON(endpoint, { 'asset_ids': ids }, function (data) {
            (data.rows || []).forEach(function (r) {
                var label = (r.asset_tag ? r.asset_tag + ' — ' : '') +
                            (r.part_name || ('#' + r.part_id)) +
                            (r.part_code ? ' [' + r.part_code + ']' : '') +
                            ' ×' + r.qty + (r.date ? ' (' + r.date + ')' : '');
                $sel.append(new Option(label, r.cost_id, false, false));
            });
            $sel.trigger('change');
        });
    }

    $sel.select2({ width: '100%', placeholder: $sel.data('placeholder'), allowClear: true });
    @if (! $item->id)
        $('#assigned_assets_select').on('change', reload);
    @endif
    reload();
})();
</script>
@endif
@stop
