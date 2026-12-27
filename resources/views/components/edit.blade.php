@extends('layouts/default')

{{-- Page title --}}
@section('title')
    @if ($item->id)
        {{ trans('admin/components/general.update') }}
    @else
        {{ trans('admin/components/general.create') }}
    @endif
    @parent
@stop

{{-- Page content --}}
@section('content')

<x-container class="col-lg-8 col-lg-offset-2 col-md-10 col-md-offset-1 col-sm-12 col-sm-offset-0">

    <x-form :$item route="{{ isset($item->id) ? route('components.update', ['component' => $item->id]) : route('components.store') }}">

        <x-box top_submit>
            @if ($item->id)
                <x-slot:header>{{ $item->name }}</x-slot:header>
            @endif

            <x-input.company-select
                :label="trans('general.company')"
                name="company_id"
                :selected="old('company_id', $item->company_id)"
            />

            <x-form.row
                :label="trans('admin/components/table.title')"
                :$item
                name="name"
            />

            <x-input.category-select
                :label="trans('general.category')"
                name="category_id"
                :selected="old('category_id', $item->category_id)"
                required
                categoryType="component"
            />

                @if (! $item->id)
                    <x-input.quantity :item="$item"/>
                @endif

            <x-input.minimum-quantity :item="$item" />

            <x-form.row
                :label="trans('admin/hardware/form.serial')"
                :$item
                name="serial"
            />

            @if (config('budget.token'))
                <div class="form-group">
                    <div class="col-md-7 col-md-offset-3">
                        <p class="help-block" id="budget-part-hint">
                            Gõ tên hoặc mã vào ô Component Name / Serial để chọn part có sẵn bên budget app. Serial chính là mã kỹ thuật. Chưa có part thì cứ nhập mới, lần đồng bộ sau sẽ tạo part ở kho kỹ thuật.
                        </p>
                    </div>
                </div>
                <datalist id="budget-part-names"></datalist>
                <datalist id="budget-part-codes"></datalist>
            @endif

            <x-input.manufacturer-select
                :label="trans('general.manufacturer')"
                name="manufacturer_id"
                :selected="old('manufacturer_id', $item->manufacturer_id)"
            />

            <x-form.row
                :label="trans('general.model_no')"
                :$item
                name="model_number"
            />

            <x-input.location-select
                :label="trans('general.location')"
                name="location_id"
                :selected="old('location_id', $item->location_id)"
            />

            {{-- Acquisition metadata + qty are all create-only. See
                 accessories/edit for the full rationale. Post-create
                 changes flow through the adjust-quantity modal and
                 land as Order + OrderItem rows. --}}
            @if (! $item->id)
                <x-input.supplier-select
                    :label="trans('general.supplier')"
                    name="supplier_id"
                    :selected="old('supplier_id', $item->supplier_id)"
                />

                <x-form.row
                    :label="trans('general.order_number')"
                    :$item
                    name="order_number"
                />

                <x-form.row
                    :label="trans('general.purchase_date')"
                    name="purchase_date"
                    type="datepicker"
                    :item="$item"
                    input_div_class="col-md-4"
                />

                <x-input.purchase-cost
                    :label="trans('general.unit_cost')"
                    :item="$item"
                    :currencyType="$item->location->currency ?? null"
                />

                <x-form.row
                    :label="trans('general.currency_text')"
                    name="currency"
                    input_div_class="col-md-3"
                    help_class="col-md-7 col-md-offset-3"
                    :help_text="trans('general.currency_prefilled_hint').' '.trans('general.currency_manually_entered_help')"
                >
                    <x-slot:input>
                        <x-input.currency-select
                            name="currency"
                            :selected="old('currency', $item->location->currency ?? $snipeSettings->default_currency)"
                        />
                    </x-slot:input>
                </x-form.row>
            @endif

            <x-input.supplier-select
                :label="trans('general.default_supplier')"
                name="default_supplier_id"
                :selected="old('default_supplier_id', $item->default_supplier_id)"
            />

            <x-form.row
                :label="trans('general.notes')"
                :$item
                name="notes"
                type="textarea"
            />

            <x-input.image-upload :item="$item" :imagePath="app('components_upload_path')" :clonedModel="$cloned_model ?? null" />

            <x-form.checkbox-row
                name="requestable"
                :label="trans('admin/hardware/general.requestable')"
                :item="$item"
                data-mutex-with="archived"
            />

            {{-- Suppress help_text when an archived validation error is
                 already surfacing. The active-checkouts gate renders
                 the same copy via both the help block (fresh render)
                 and the inline x-form.error (post-reject redisplay),
                 so without this guard the same sentence shows twice
                 stacked when the server rejects the write. --}}
            <x-form.checkbox-row
                name="archived"
                :label="trans('general.archived')"
                :help_text="$errors->has('archived') ? null : (($item->exists && $item->numCheckedOut() > 0)
                    ? trans('general.archived_blocked_by_checkouts', ['item_type' => trans('general.component')])
                    : (($pendingRequestCount > 0)
                        ? trans_choice('general.archived_cancels_pending_requests', $pendingRequestCount, ['count' => $pendingRequestCount, 'item_type' => trans('general.component')])
                        : trans('general.archived_help', ['item_type_plural' => trans('general.components')])))"
                :help_icon="$pendingRequestCount > 0 ? 'warning' : null"
                :help_class="$pendingRequestCount > 0 ? 'text-warning' : null"
                :item="$item"
                :disabled="$item->exists && $item->numCheckedOut() > 0"
                data-mutex-with="requestable"
            />

            <x-slot:customfooter>
                <x-redirect_submit_options
                    index_route="components.index"
                    :button_label="trans('general.save')"
                    :options="[
                        'back' => trans('admin/hardware/form.redirect_to_type', ['type' => trans('general.previous_page')]),
                        'index' => trans('admin/hardware/form.redirect_to_all', ['type' => 'components']),
                        'item' => trans('admin/hardware/form.redirect_to_type', ['type' => trans('general.component')]),
                    ]"
                />
            </x-slot:customfooter>

        </x-box>

    </x-form>

</x-container>


@if (config('budget.token'))
    @push('js')
        <script nonce="{{ csrf_token() }}">
            $(function () {
                var url = @json(route('components.budget-parts'));
                var isNew = @json(! $item->id);
                var nameInput = $('input[name=name]'), serialInput = $('input[name=serial]'), modelInput = $('input[name=model_number]');
                var cache = {}, timer = null, hint = $('#budget-part-hint');
                var kindText = {sp: 'Spare part', tb: 'Thiết bị', vt: 'Vật tư'};

                nameInput.attr('list', 'budget-part-names');
                serialInput.attr('list', 'budget-part-codes');

                function render(rows) {
                    var names = $('#budget-part-names').empty(), codes = $('#budget-part-codes').empty();
                    rows.forEach(function (p) {
                        cache[p.part_code.toLowerCase()] = p;
                        cache['n:' + p.name.toLowerCase()] = p;
                        names.append($('<option>').val(p.name).text(p.part_code + ' · tồn ' + p.stock));
                        codes.append($('<option>').val(p.part_code).text(p.name + ' · tồn ' + p.stock));
                    });
                }

                function search(term) {
                    clearTimeout(timer);
                    if (term.length < 2) { return; }
                    timer = setTimeout(function () {
                        $.getJSON(url, {q: term}, function (res) { render(res.rows || []); });
                    }, 250);
                }

                function showMatch(p) {
                    var text = 'Part có sẵn bên budget app: ' + p.name + ' [' + p.part_code + '], ' + (kindText[p.kind] || 'Spare part') +
                        ', tồn ' + p.stock + '.';
                    if (isNew) {
                        text += ' Hàng đã có thì đừng tạo Component mới: mở Component có sẵn rồi dùng Adjust quantity để nhập thêm.';
                    }
                    hint.text(text).addClass('text-warning');
                }

                nameInput.on('input', function () { search($(this).val().trim()); });
                serialInput.on('input', function () { search($(this).val().trim()); });

                nameInput.on('change', function () {
                    var p = cache['n:' + $(this).val().trim().toLowerCase()];
                    if (! p) { return; }
                    if (! serialInput.val()) { serialInput.val(p.part_code); }
                    if (! modelInput.val() && p.model) { modelInput.val(p.model); }
                    showMatch(p);
                });

                serialInput.on('change', function () {
                    var p = cache[$(this).val().trim().toLowerCase()];
                    if (! p) { return; }
                    if (! nameInput.val()) { nameInput.val(p.name); }
                    if (! modelInput.val() && p.model) { modelInput.val(p.model); }
                    showMatch(p);
                });
            });
        </script>
    @endpush
@endif

@stop
