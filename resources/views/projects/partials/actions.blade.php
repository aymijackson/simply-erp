<div class="btn-group btn-group-sm" role="group">
    <a href="{{ route('admin.projects.show', $row->id) }}" class="btn btn-outline-secondary">
        <i class="fas fa-eye"></i> View
    </a>

    <button type="button"
        class="btn btn-outline-primary btn-edit-project"
        data-json='@json($json)'>
        <i class="fas fa-edit"></i> Edit
    </button>

    <button type="button"
        class="btn btn-outline-danger btn-del-project"
        data-id="{{ $row->id }}">
        <i class="fas fa-trash"></i> Delete
    </button>
</div>