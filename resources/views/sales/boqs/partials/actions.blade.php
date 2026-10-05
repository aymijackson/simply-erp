<div class="btn-group" role="group">
    @can('sales.boqs.view')
    <a href="{{ route('admin.sales.boqs.show', $r->id) }}" class="btn btn-sm btn-outline-primary" title="View">
        <i class="fas fa-eye"></i>
    </a>
    @endcan

    @can('sales.boqs.edit')
    @if($r->status === 'draft')
    <a href="{{ route('admin.sales.boqs.edit', $r->id) }}" class="btn btn-sm btn-outline-secondary" title="Edit">
        <i class="fas fa-edit"></i>
    </a>
    @endif
    @endcan

    @can('sales.boqs.delete')
    @if($r->status === 'draft')
    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete"
            onclick="if(confirm('Delete this draft BoQ?')){ document.getElementById('deleteBoqForm{{ $r->id }}').submit(); }">
        <i class="fas fa-trash"></i>
    </button>
    <form id="deleteBoqForm{{ $r->id }}" action="{{ route('admin.sales.boqs.destroy', $r->id) }}" method="POST" class="d-none">
        @csrf
        @method('DELETE')
    </form>
    @endif
    @endcan
</div>
