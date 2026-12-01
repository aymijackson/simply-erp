@extends('layouts.master')

@section('title', 'Edit Incident')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h4 text-primary mb-0">Edit Incident</h1>
        <a href="{{ route('admin.hse.incidents.show', $incident->id) }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.hse.incidents.update', $incident->id) }}">
        @csrf
        @method('PUT')
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" value="{{ $incident->title }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Project (optional)</label>
                        <select name="project_id" id="project_id" class="form-control" style="width:100%"></select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Work Order (optional)</label>
                        <select name="work_order_id" id="work_order_id" class="form-control" style="width:100%"></select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label">Incident Type <span class="text-danger">*</span></label>
                        <select name="incident_type" class="form-control" required>
                            @foreach(['accident'=>'Accident','near_miss'=>'Near Miss','unsafe_condition'=>'Unsafe Condition','property_damage'=>'Property Damage','environmental'=>'Environmental'] as $val => $label)
                                <option value="{{ $val }}" @selected($incident->incident_type === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Severity <span class="text-danger">*</span></label>
                        <select name="severity" class="form-control" required>
                            @foreach(['minor'=>'Minor','moderate'=>'Moderate','major'=>'Major','fatal'=>'Fatal'] as $val => $label)
                                <option value="{{ $val }}" @selected($incident->severity === $val)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date/Time Occurred <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="occurred_at" class="form-control" value="{{ $incident->occurred_at->format('Y-m-d\TH:i') }}" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" value="{{ $incident->location }}">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <textarea name="description" class="form-control" rows="4" required>{{ $incident->description }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Immediate Action Taken</label>
                        <textarea name="immediate_action_taken" class="form-control" rows="2">{{ $incident->immediate_action_taken }}</textarea>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white text-end">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Save Changes</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
$('#project_id').select2({
    theme: 'bootstrap-5', width: '100%', placeholder: 'Search projects...', allowClear: true,
    ajax: {
        url: "{{ route('admin.project_milestones.lookups.projects') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($incident->project_id)
(function(){
    const opt = new Option(@json($incident->project->project_name ?? 'Selected project'), {{ $incident->project_id }}, true, true);
    $('#project_id').append(opt).trigger('change');
})();
@endif

$('#work_order_id').select2({
    theme: 'bootstrap-5', width: '100%', placeholder: 'Search work orders...', allowClear: true,
    ajax: {
        url: "{{ route('admin.hse.lookups.work_orders') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});

@if($incident->work_order_id)
(function(){
    const opt = new Option(@json($incident->workOrder->work_order_number ?? 'Selected work order'), {{ $incident->work_order_id }}, true, true);
    $('#work_order_id').append(opt).trigger('change');
})();
@endif
</script>
@endpush
