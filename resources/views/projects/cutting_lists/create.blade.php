@extends('layouts.master')

@section('title', 'New Cutting List')

@section('content')
<meta name="csrf-token" content="{{ csrf_token() }}">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h4 text-primary mb-1">New Cutting List</h1>
            <div class="text-muted">Project: {{ $project->project_name }}</div>
        </div>
        <a href="{{ route('admin.cutting_lists.index') }}?project_id={{ $project->id }}" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back
        </a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.cutting_lists.store') }}" id="cuttingListForm">
        @csrf
        <input type="hidden" name="project_id" value="{{ $project->id }}">

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Furniture / Item Component <span class="text-danger">*</span></label>
                        <select name="project_component_id" id="project_component_id" class="form-control" style="width:100%" required></select>
                        <small class="text-muted">Pick the specific furniture item (e.g. "Living Room &gt; Dining Table"), not the room itself.</small>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Measurement Schedule (optional)</label>
                        <select name="measurement_schedule_id" class="form-control">
                            <option value="">— none —</option>
                            @foreach($schedules as $s)
                                <option value="{{ $s->id }}">{{ $s->title }} ({{ $s->component?->fullPath() ?? 'unassigned' }})</option>
                            @endforeach
                        </select>
                        <small class="text-muted">For traceability back to the site measurements this was designed from.</small>
                    </div>

                    <div class="col-md-8">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="e.g. Dining Table Cutting List" required>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Notes</label>
                        <textarea name="notes" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0">Board / Panel Items</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addItemBtn"><i class="fas fa-plus me-1"></i> Add Item</button>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered align-middle" id="itemsTable">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width:180px;">Part Name</th>
                                <th style="min-width:220px;">Material</th>
                                <th style="width:100px;">Length (mm)</th>
                                <th style="width:100px;">Width (mm)</th>
                                <th style="width:100px;">Thickness (mm)</th>
                                <th style="width:80px;">Qty</th>
                                <th style="width:120px;">Edge Banding</th>
                                <th style="width:120px;">Grain</th>
                                <th style="width:40px;"></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Cutting List</button>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const projectId = {{ $project->id }};
    const componentS2Url = @json(route('admin.project_components.select2'));
    const materialS2Url = @json(route('admin.cutting_lists.materials.select2'));

    $('#project_component_id').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Search component...',
        ajax: {
            url: componentS2Url,
            dataType: 'json',
            delay: 200,
            data: params => ({ q: params.term || '', project_id: projectId }),
            processResults: data => data,
            cache: true
        }
    });

    function rowHtml(idx) {
        return `
            <tr class="item-row">
                <td><input type="text" class="form-control form-control-sm" name="items[${idx}][part_name]" required></td>
                <td><select class="form-control form-control-sm item-material" name="items[${idx}][product_variant_id]" required></select></td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="items[${idx}][length_mm]"></td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="items[${idx}][width_mm]"></td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="items[${idx}][thickness_mm]"></td>
                <td><input type="number" step="0.01" min="0.01" value="1" class="form-control form-control-sm" name="items[${idx}][qty]" required></td>
                <td><input type="text" class="form-control form-control-sm" name="items[${idx}][edge_banding]" placeholder="e.g. L1,W2"></td>
                <td><input type="text" class="form-control form-control-sm" name="items[${idx}][grain_direction]" placeholder="e.g. along length"></td>
                <td><button type="button" class="btn btn-sm btn-outline-danger remove-item-row"><i class="fas fa-trash"></i></button></td>
            </tr>
        `;
    }

    function initMaterialSelect2($el) {
        $el.select2({
            theme: 'bootstrap-5',
            width: '100%',
            placeholder: 'Search material...',
            ajax: {
                url: materialS2Url,
                dataType: 'json',
                delay: 200,
                data: params => ({ q: params.term || '' }),
                processResults: data => data,
                cache: true
            }
        });
    }

    function reindexRows() {
        $('#itemsTable tbody tr.item-row').each(function (newIdx) {
            $(this).find('[name^="items["]').each(function () {
                const m = $(this).attr('name').match(/items\[\d+\]\[(.+)\]/);
                if (m) $(this).attr('name', `items[${newIdx}][${m[1]}]`);
            });
        });
    }

    function addItemRow() {
        $('#itemsTable tbody').append(rowHtml($('#itemsTable tbody tr.item-row').length));
        initMaterialSelect2($('#itemsTable tbody tr.item-row').last().find('.item-material'));
    }

    $('#addItemBtn').on('click', addItemRow);
    addItemRow();

    $(document).on('click', '.remove-item-row', function () {
        if ($('#itemsTable tbody tr.item-row').length <= 1) return;
        $(this).closest('tr').remove();
        reindexRows();
    });
})();
</script>
@endpush
