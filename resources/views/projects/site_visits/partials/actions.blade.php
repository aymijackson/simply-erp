<div class="btn-group btn-group-sm" role="group">
    @if($row->status === 'draft')
        @can('projects.projects.site_visits.edit')
        <button type="button" class="btn btn-outline-primary btn-edit-visit" data-json='@json($json)'>
            <i class="fas fa-edit"></i>
        </button>
        @endcan
        @can('projects.projects.site_visits.post')
        <button type="button" class="btn btn-outline-success btn-visit-post" data-id="{{ $row->id }}" title="{{ $row->project_id ? 'Post (deducts cost into project)' : 'Post (no project yet - cost is just recorded)' }}">
            <i class="fas fa-check-circle"></i> Post
        </button>
        @endcan
        @can('projects.projects.site_visits.delete')
        <button type="button" class="btn btn-outline-danger btn-del-visit" data-id="{{ $row->id }}">
            <i class="fas fa-trash"></i>
        </button>
        @endcan
    @endif

    @can('projects.projects.site_visits.cancel')
        @if($row->status !== 'cancelled')
        <button type="button" class="btn btn-outline-secondary btn-visit-cancel" data-id="{{ $row->id }}" title="Cancel">
            <i class="fas fa-times-circle"></i>
        </button>
        @endif
    @endcan

    @if($tasks > 0)
    <span class="btn btn-outline-info disabled" title="{{ $tasks }} task(s) logged against this visit">
        <i class="fas fa-tasks"></i> {{ $tasks }}
    </span>
    @endif
</div>
