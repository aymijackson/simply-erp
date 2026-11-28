@extends('layouts.master')

@section('title', $company->name)

@section('content')
<div class="container-fluid">
    <div class="d-sm-flex align-items-center justify-content-between mb-4">
        <div class="d-flex align-items-center gap-3">
            @if($company->logo_url)
                <img src="{{ $company->logo_url }}" alt="{{ $company->name }}" style="height:48px; width:48px; object-fit:contain;">
            @endif
            <h1 class="h3 mb-0 text-gray-800">{{ $company->name }}</h1>
        </div>
        <a href="{{ route('admin.companies.index') }}" class="btn btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i> Back</a>
    </div>

    <div class="card shadow mb-4">
        <div class="card-header bg-white"><h6 class="mb-0 text-primary">Overview</h6></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4"><div class="text-muted small">Email</div><div>{{ $company->email ?: '—' }}</div></div>
                <div class="col-md-4"><div class="text-muted small">Phone</div><div>{{ $company->phone ?: '—' }}</div></div>
                <div class="col-md-4"><div class="text-muted small">Website</div><div>{{ $company->website ?: '—' }}</div></div>
                <div class="col-md-8"><div class="text-muted small">Address</div><div>{{ $company->address ?: '—' }}</div></div>
                <div class="col-md-4"><div class="text-muted small">RC Number</div><div>{{ $company->rc_number ?: '—' }}</div></div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-4">
            <div class="card shadow mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 text-primary">Projects</h6>
                    <span class="badge bg-secondary">{{ $company->projects_count }}</span>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($company->projects as $project)
                        <li class="list-group-item">
                            <x-entity-link :href="route('admin.projects.show', $project->id)">{{ $project->project_name }}</x-entity-link>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No projects yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 text-primary">Customers</h6>
                    <span class="badge bg-secondary">{{ $company->customers_count }}</span>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($company->customers as $customer)
                        <li class="list-group-item">
                            <x-entity-link :href="route('admin.customers.show', $customer->id)">{{ $customer->name }}</x-entity-link>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No customers yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h6 class="mb-0 text-primary">Users</h6>
                    <span class="badge bg-secondary">{{ $company->home_users_count }}</span>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($company->homeUsers as $user)
                        <li class="list-group-item">
                            <x-entity-link :href="route('admin.users.show', $user->id)">{{ $user->name }}</x-entity-link>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">No users yet.</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</div>
@endsection
