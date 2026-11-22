<div class="btn-group btn-group-sm" role="group">
    @can('projects.projects.requirements.edit')
    @if(in_array($row->status, ['draft', 'changed']))
    <button type="button" class="btn btn-outline-primary btn-edit-requirement" data-json='@json($json)'>
        <i class="fas fa-edit"></i>
    </button>
    @endif
    @endcan

    @can('projects.projects.requirements.approve')
        @if(in_array($row->status, ['draft', 'changed']))
        <button type="button" class="btn btn-outline-info btn-req-action" data-id="{{ $row->id }}" data-action="approve" title="Approve">
            <i class="fas fa-check"></i>
        </button>
        <button type="button" class="btn btn-outline-danger btn-req-action" data-id="{{ $row->id }}" data-action="reject" data-needs-reason="1" title="Reject">
            <i class="fas fa-ban"></i>
        </button>
        @endif
    @endcan

    @can('projects.projects.requirements.confirm')
        @if($row->status === 'approved')
        <button type="button" class="btn btn-outline-primary btn-req-action" data-id="{{ $row->id }}" data-action="confirm" title="Confirm">
            <i class="fas fa-stamp"></i>
        </button>
        @endif
    @endcan

    @can('projects.projects.requirements.implement')
        @if($row->status === 'confirmed')
        <button type="button" class="btn btn-outline-success btn-req-action" data-id="{{ $row->id }}" data-action="implement" title="Mark Implemented">
            <i class="fas fa-hammer"></i>
        </button>
        @endif
    @endcan

    @can('projects.projects.requirements.cancel')
        @if(!in_array($row->status, ['rejected', 'cancelled']))
        <button type="button" class="btn btn-outline-secondary btn-req-action" data-id="{{ $row->id }}" data-action="cancel" data-needs-reason="1" title="Cancel">
            <i class="fas fa-times-circle"></i>
        </button>
        @endif
    @endcan

    @can('projects.projects.requirements.delete')
    <button type="button" class="btn btn-outline-danger btn-del-requirement" data-id="{{ $row->id }}" title="Delete">
        <i class="fas fa-trash"></i>
    </button>
    @endcan
</div>
