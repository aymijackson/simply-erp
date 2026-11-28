@extends('layouts.master')

@section('title', $vehicle->registration_no)

@section('content')
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 text-primary mb-0">{{ $vehicle->registration_no }}</h1>
        <a href="{{ route('admin.vehicles.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Overview</h6></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><div class="text-muted small">Status</div><div><span class="badge bg-{{ $vehicle->is_active ? 'success' : 'secondary' }}">{{ $vehicle->is_active ? 'Active' : 'Inactive' }}</span></div></div>
                <div class="col-md-3"><div class="text-muted small">Make / Model</div><div>{{ trim(($vehicle->make ?? '').' '.($vehicle->model ?? '')) ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">Color</div><div>{{ $vehicle->color ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">Year</div><div>{{ $vehicle->year ?: '—' }}</div></div>
                <div class="col-md-3"><div class="text-muted small">VIN</div><div>{{ $vehicle->vin ?: '—' }}</div></div>
                <div class="col-md-3">
                    <div class="text-muted small">Company</div>
                    <div><x-entity-link :href="$vehicle->company ? route('admin.companies.show', $vehicle->company->id) : null">{{ $vehicle->company->name ?? '—' }}</x-entity-link></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Drivers</h6></div>
        <ul class="list-group list-group-flush">
            @forelse($vehicle->drivers as $driver)
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <x-entity-link :href="route('admin.drivers.show', $driver->id)">{{ $driver->full_name }}</x-entity-link>
                    @if($driver->pivot->is_primary)<span class="badge bg-primary">Primary</span>@endif
                </li>
            @empty
                <li class="list-group-item text-muted">No drivers assigned.</li>
            @endforelse
        </ul>
    </div>
</div>
@endsection
