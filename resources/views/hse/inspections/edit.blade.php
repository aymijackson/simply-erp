@extends('layouts.master')

@section('title', 'Edit Inspection')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h4 text-primary mb-0">Edit Inspection</h1>
        <a href="{{ route('admin.hse.inspections.show', $inspection->id) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.hse.inspections.update', $inspection->id) }}" id="inspectionForm">
        @csrf
        @method('PUT')
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" value="{{ $inspection->title }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Project (optional)</label>
                        <select name="project_id" id="project_id" class="form-control" style="width:100%"></select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Inspection Type <span class="text-danger">*</span></label>
                        <input type="text" name="inspection_type" class="form-control" list="inspectionTypes" value="{{ $inspection->inspection_type }}" required>
                        <datalist id="inspectionTypes">
                            <option value="Site Safety Walk">
                            <option value="Fire Safety">
                            <option value="PPE Compliance">
                            <option value="Machine Guarding">
                            <option value="Environmental">
                            <option value="Other">
                        </datalist>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date/Time Inspected <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="inspected_at" class="form-control" value="{{ $inspection->inspected_at->format('Y-m-d\TH:i') }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Inspector</label>
                        <input type="text" class="form-control" value="{{ $inspection->inspector->name ?? auth()->user()->name }}" disabled>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2">{{ $inspection->notes }}</textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Checklist Items</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addItemBtn"><i class="fas fa-plus me-1"></i> Add Item</button>
                </div>

                <table class="table table-bordered align-middle" id="itemsTable">
                    <thead class="table-light">
                        <tr><th style="width:40px;">OK</th><th>Item</th><th>Notes</th><th style="width:40px;"></th></tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Changes</button>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const existingItems = @json($inspection->items);

    $('#project_id').select2({
        theme: 'bootstrap-5', width: '100%', placeholder: 'Search projects...', allowClear: true,
        ajax: {
            url: "{{ route('admin.project_milestones.lookups.projects') }}",
            dataType: 'json', delay: 250,
            data: p => ({ q: p.term || '' }),
            processResults: d => (d && d.results ? d : { results: [] })
        }
    });

    @if($inspection->project_id)
    (function(){
        const opt = new Option(@json($inspection->project->project_name ?? 'Selected project'), {{ $inspection->project_id }}, true, true);
        $('#project_id').append(opt).trigger('change');
    })();
    @endif

    function rowHtml(idx, item) {
        item = item || {};
        const checked = item.is_checked ? 'checked' : '';
        const label = item.label ? $('<div>').text(item.label).html() : '';
        const notes = item.notes ? $('<div>').text(item.notes).html() : '';
        return `
            <tr class="item-row">
                <td class="text-center"><input type="checkbox" name="items[${idx}][is_checked]" value="1" ${checked}></td>
                <td><input type="text" class="form-control form-control-sm" name="items[${idx}][label]" value="${label}" required></td>
                <td><input type="text" class="form-control form-control-sm" name="items[${idx}][notes]" value="${notes}"></td>
                <td><button type="button" class="btn btn-sm btn-outline-danger remove-item-row"><i class="fas fa-trash"></i></button></td>
            </tr>
        `;
    }

    function reindexRows() {
        $('#itemsTable tbody tr.item-row').each(function (newIdx) {
            $(this).find('[name^="items["]').each(function () {
                const m = $(this).attr('name').match(/items\[\d+\]\[(.+)\]/);
                if (m) $(this).attr('name', `items[${newIdx}][${m[1]}]`);
            });
        });
    }

    $('#addItemBtn').on('click', function () {
        $('#itemsTable tbody').append(rowHtml($('#itemsTable tbody tr.item-row').length));
    });

    if (existingItems.length) {
        existingItems.forEach((item, idx) => $('#itemsTable tbody').append(rowHtml(idx, item)));
    } else {
        $('#addItemBtn').trigger('click');
    }

    $(document).on('click', '.remove-item-row', function () {
        if ($('#itemsTable tbody tr.item-row').length <= 1) return;
        $(this).closest('tr').remove();
        reindexRows();
    });
})();
</script>
@endpush
