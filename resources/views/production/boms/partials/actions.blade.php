{{--
    Expected in BomController@datatable

    @var  \Modules\Production\Models\BomHeader  $b
--}}
<div class="btn-group btn-group-sm" role="group">
    {{-- Edit/Delete only while draft - locked once approved (may already
         be referenced by a Work Order) --}}
    @if($b->status === 'draft')
        <button type="button"
                class="btn btn-warning edit-btn"
                data-id="{{ $b->id }}"
                title="Edit">
            <i class="fas fa-edit"></i>
        </button>

        <button type="button"
                class="btn btn-info approve-btn"
                data-id="{{ $b->id }}"
                title="Approve">
            <i class="fas fa-check-circle"></i>
        </button>

        <button type="button"
                class="btn btn-danger delete-btn"
                data-id="{{ $b->id }}"
                title="Delete">
            <i class="fas fa-trash"></i>
        </button>
    @endif

    {{-- View / Print --}}
    <a href="{{ route('admin.production.boms.show', $b) }}"
       class="btn btn-outline-secondary"
       title="Show / Print">
        <i class="fas fa-eye"></i>
    </a>
</div>
