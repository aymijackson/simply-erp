@extends('layouts.master')

@section('title', 'Report Incident')

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h4 text-primary mb-0">Report Incident</h1>
        <a href="{{ route('admin.hse.incidents.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.hse.incidents.store') }}">
        @csrf
        <div class="card shadow-sm">
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" placeholder="Short summary" required>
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
                            <option value="accident">Accident</option>
                            <option value="near_miss">Near Miss</option>
                            <option value="unsafe_condition">Unsafe Condition</option>
                            <option value="property_damage">Property Damage</option>
                            <option value="environmental">Environmental</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Severity <span class="text-danger">*</span></label>
                        <select name="severity" class="form-control" required>
                            <option value="minor">Minor</option>
                            <option value="moderate">Moderate</option>
                            <option value="major">Major</option>
                            <option value="fatal">Fatal</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Date/Time Occurred <span class="text-danger">*</span></label>
                        <input type="datetime-local" name="occurred_at" class="form-control" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label">Location</label>
                        <input type="text" name="location" class="form-control" placeholder="Site/area description">
                    </div>

                    <div class="col-12">
                        <label class="form-label">Description <span class="text-danger">*</span></label>
                        <textarea name="description" class="form-control" rows="4" required></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Immediate Action Taken</label>
                        <textarea name="immediate_action_taken" class="form-control" rows="2"></textarea>
                    </div>
                </div>
            </div>
            <div class="card-footer bg-white text-end">
                <button type="submit" class="btn btn-primary"><i class="fas fa-save me-1"></i> Submit Report</button>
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

$('#work_order_id').select2({
    theme: 'bootstrap-5', width: '100%', placeholder: 'Search work orders...', allowClear: true,
    ajax: {
        url: "{{ route('admin.hse.lookups.work_orders') }}",
        dataType: 'json', delay: 250,
        data: p => ({ q: p.term || '' }),
        processResults: d => (d && d.results ? d : { results: [] })
    }
});
</script>
@endpush
