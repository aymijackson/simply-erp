<div class="btn-group btn-group-sm" role="group">
    <button type="button"
        class="btn btn-outline-primary btn-edit-component"
        data-json='@json($json)'>
        <i class="fas fa-edit"></i>
    </button>

    <button type="button"
        class="btn btn-outline-danger btn-del-component"
        data-id="{{ $row->id }}">
        <i class="fas fa-trash"></i>
    </button>
</div>
