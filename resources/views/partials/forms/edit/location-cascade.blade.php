{{--
    Cascading location picker: pick the parent cinema/area first, then only its
    child halls show in the second box. The second (child) <select> is the one
    submitted as $fieldname (e.g. location_id); picking the parent's own "toàn
    khu" option submits the parent id. Replaces the single flat location list,
    which mixed sites and halls together and was easy to get wrong.

    Params: fieldname, translated_name (top label), child_label, help_text, item
--}}
@php
    $__all = \App\Models\Location::orderBy('name')->get(['id', 'name', 'parent_id']);
    $__byId = $__all->keyBy('id');
    $__childIds = $__all->pluck('parent_id')->filter()->unique();
    $__parents = $__all->filter(fn ($l) => is_null($l->parent_id) || $__childIds->contains($l->id))->values();
    $__parentNames = $__parents->pluck('name', 'id');
    $__childrenByParent = $__all->filter(fn ($l) => ! is_null($l->parent_id))->groupBy('parent_id');

    $__current = old($fieldname, isset($item) ? $item->{$fieldname} : '');
    $__initParent = '';
    $__initChild = '';
    if ($__current && $__byId->has($__current)) {
        $__sel = $__byId[$__current];
        if ($__sel->parent_id && $__byId->has($__sel->parent_id)) {
            $__initParent = (string) $__sel->parent_id;
            $__initChild = (string) $__sel->id;
        } else {
            $__initParent = (string) $__sel->id;
            $__initChild = (string) $__sel->id;
        }
    }

    $__data = [];
    foreach ($__parents as $__p) {
        $__data[(string) $__p->id] = $__childrenByParent->get($__p->id, collect())
            ->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name])->values()->all();
    }
    $__childLabel = $child_label ?? ($translated_name.' — phòng');
@endphp

<div class="form-group{{ $errors->has($fieldname) ? ' has-error' : '' }}">
    <label for="{{ $fieldname }}_parent" class="col-md-3 control-label">{{ $translated_name }}</label>
    <div class="col-md-7">
        <select class="form-control" id="{{ $fieldname }}_parent" aria-label="{{ $fieldname }}_parent">
            <option value="">— Chọn rạp / khu vực —</option>
            @foreach ($__parents as $__p)
                <option value="{{ $__p->id }}" @selected((string) $__p->id === $__initParent)>{{ $__p->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-1"></div>
</div>

<div class="form-group{{ $errors->has($fieldname) ? ' has-error' : '' }}">
    <label for="{{ $fieldname }}_child" class="col-md-3 control-label">{{ $__childLabel }}</label>
    <div class="col-md-7">
        <select class="form-control" name="{{ $fieldname }}" id="{{ $fieldname }}_child" aria-label="{{ $fieldname }}">
            <option value="">— Chọn rạp trước —</option>
        </select>
    </div>
    <div class="col-md-1"></div>
    <div class="col-md-8 col-md-offset-3"><x-form.error :name="$fieldname" /></div>
    @if (isset($help_text))
        <div class="col-md-7 col-sm-11 col-md-offset-3"><p class="help-block">{{ $help_text }}</p></div>
    @endif
</div>

<script nonce="{{ csrf_token() }}">
(function () {
    var data = @json($__data);
    var parentNames = @json($__parentNames);
    var parentSel = document.getElementById('{{ $fieldname }}_parent');
    var childSel = document.getElementById('{{ $fieldname }}_child');
    if (! parentSel || ! childSel) { return; }
    var initParent = @json($__initParent);
    var initChild = @json($__initChild);

    function opt(value, text) {
        var o = document.createElement('option');
        o.value = value;
        o.textContent = text;
        return o;
    }

    function fill(parentId, selectChild) {
        childSel.innerHTML = '';
        if (! parentId) {
            childSel.appendChild(opt('', '— Chọn rạp trước —'));
            return;
        }
        childSel.appendChild(opt(parentId, '— ' + (parentNames[parentId] || '') + ' (toàn khu, không thuộc phòng) —'));
        (data[parentId] || []).forEach(function (c) {
            childSel.appendChild(opt(c.id, c.name));
        });
        if (selectChild) { childSel.value = selectChild; }
    }

    parentSel.addEventListener('change', function () { fill(parentSel.value, null); });
    fill(initParent, initChild);
})();
</script>
