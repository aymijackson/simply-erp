@php
    $linkedDocuments = optional($model->documentLinks())
        ->with(['document.category', 'document.type', 'document.uploader'])
        ->latest()
        ->get() ?? collect();

    // Optional second set of document links sourced from a related child
    // entity rather than $model itself (e.g. a Project's own tasks') -
    // every other caller of this partial leaves this unset, so nothing
    // changes for them.
    $extraLinks ??= collect();
    $extraLinksLabel ??= 'Related Documents';
    $extraLinksSourceLabel ??= fn ($link) => '-';
@endphp

<div class="card shadow-sm">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <strong>Documents</strong>
            <div class="small text-muted">Attached files for this record</div>
        </div>

        <div class="d-flex flex-wrap gap-2">
            @if($linkedDocuments->isNotEmpty() || $extraLinks->isNotEmpty())
                <input type="text" id="docSearchInput" class="form-control form-control-sm" style="width:200px"
                       placeholder="Search documents...">
            @endif

            @can('documents.create')
                <button type="button"
                        class="btn btn-sm btn-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#uploadAndAttachDocumentModal">
                    <i class="fas fa-upload me-1"></i> Upload & Attach
                </button>
            @endcan

            @can('documents.links.create')
                <button type="button"
                        class="btn btn-sm btn-outline-primary"
                        data-bs-toggle="modal"
                        data-bs-target="#attachExistingDocumentModal">
                    <i class="fas fa-paperclip me-1"></i> Attach Existing
                </button>
            @endcan
        </div>
    </div>

    <div class="card-body">
        @if($linkedDocuments->isNotEmpty())
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle doc-search-table">
                    <thead class="table-light">
                        <tr>
                            <th>Document No</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>Relation</th>
                            <th>File</th>
                            <th>Expiry</th>
                            <th width="180">Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($linkedDocuments as $link)
                            @php
                                $doc = $link->document;
                            @endphp

                            <tr class="doc-search-row" data-search="{{ strtolower(($doc?->title ?? '').' '.($doc?->document_no ?? '').' '.($doc?->category?->name ?? '').' '.($doc?->type?->name ?? '').' '.($doc?->original_file_name ?? '')) }}">
                                <td>{{ $doc?->document_no ?? '-' }}</td>

                                <td>
                                    <div class="fw-bold">{{ $doc?->title ?? '[Missing document]' }}</div>
                                    <small class="text-muted">v{{ $doc?->version_no ?? '-' }}</small>
                                </td>

                                <td>{{ $doc?->category?->name ?? '-' }}</td>
                                <td>{{ $doc?->type?->name ?? '-' }}</td>
                                <td>{{ $link->relation_type ?? '-' }}</td>

                                <td>
                                    {{ $doc?->original_file_name ?? '-' }}<br>
                                    <small class="text-muted">{{ $doc?->human_file_size ?? '-' }}</small>
                                </td>

                                <td>
                                    {{ $doc?->expiry_date ? $doc->expiry_date->format('d M Y') : '-' }}
                                </td>

                                <td>
                                    @if($doc)
                                        <a href="{{ route('admin.documents.show', $doc->id) }}"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        @can('documents.preview')
                                            <a href="{{ route('admin.documents.preview', $doc->id) }}"
                                               target="_blank"
                                               class="btn btn-sm btn-outline-info">
                                                <i class="fas fa-file-alt"></i>
                                            </a>
                                        @endcan

                                        @can('documents.download')
                                            <a href="{{ route('admin.documents.download', $doc->id) }}"
                                               class="btn btn-sm btn-outline-success">
                                                <i class="fas fa-download"></i>
                                            </a>
                                        @endcan
                                    @endif

                                    @can('documents.links.delete')
                                        <form action="{{ route('admin.document-links.destroy', $link->id) }}"
                                              method="POST"
                                              class="d-inline doc-unlink-form">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                <i class="fas fa-unlink"></i>
                                            </button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="text-muted">No documents attached yet.</div>
        @endif
    </div>
</div>

@if($extraLinks->isNotEmpty())
    <div class="card shadow-sm mt-3">
        <div class="card-header">
            <strong>{{ $extraLinksLabel }}</strong>
            <div class="small text-muted">Attached to this record's own child items, shown here for visibility</div>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle doc-search-table">
                    <thead class="table-light">
                        <tr>
                            <th>Source</th>
                            <th>Document No</th>
                            <th>Title</th>
                            <th>Category</th>
                            <th>Type</th>
                            <th>File</th>
                            <th width="140">Actions</th>
                        </tr>
                    </thead>

                    <tbody>
                        @foreach($extraLinks as $link)
                            @php
                                $doc = $link->document;
                            @endphp

                            <tr class="doc-search-row" data-search="{{ strtolower(($doc?->title ?? '').' '.($doc?->document_no ?? '').' '.($doc?->category?->name ?? '').' '.($doc?->type?->name ?? '').' '.($doc?->original_file_name ?? '').' '.$extraLinksSourceLabel($link)) }}">
                                <td>{{ $extraLinksSourceLabel($link) }}</td>
                                <td>{{ $doc?->document_no ?? '-' }}</td>

                                <td>
                                    <div class="fw-bold">{{ $doc?->title ?? '[Missing document]' }}</div>
                                    <small class="text-muted">v{{ $doc?->version_no ?? '-' }}</small>
                                </td>

                                <td>{{ $doc?->category?->name ?? '-' }}</td>
                                <td>{{ $doc?->type?->name ?? '-' }}</td>

                                <td>
                                    {{ $doc?->original_file_name ?? '-' }}<br>
                                    <small class="text-muted">{{ $doc?->human_file_size ?? '-' }}</small>
                                </td>

                                <td>
                                    @if($doc)
                                        <a href="{{ route('admin.documents.show', $doc->id) }}"
                                           class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>

                                        @can('documents.preview')
                                            <a href="{{ route('admin.documents.preview', $doc->id) }}"
                                               target="_blank"
                                               class="btn btn-sm btn-outline-info">
                                                <i class="fas fa-file-alt"></i>
                                            </a>
                                        @endcan

                                        @can('documents.download')
                                            <a href="{{ route('admin.documents.download', $doc->id) }}"
                                               class="btn btn-sm btn-outline-success">
                                                <i class="fas fa-download"></i>
                                            </a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif

@can('documents.links.create')
    @include('documents.partials.attach-existing-modal', ['model' => $model])
@endcan

@can('documents.create')
    @include('documents.partials.upload-attach-modal', [
        'model' => $model,
        'categories' => \Modules\Document\Models\DocumentCategory::active()->orderBy('name')->get(),
        'types' => \Modules\Document\Models\DocumentType::active()->orderBy('name')->get(),
    ])
@endcan

<script>
(function () {
    var $search = $('#docSearchInput');
    if ($search.length) {
        $search.on('input', function () {
            var term = $(this).val().toLowerCase().trim();
            $('.doc-search-row').each(function () {
                var $row = $(this);
                var matches = !term || ($row.data('search') || '').toString().indexOf(term) !== -1;
                $row.toggle(matches);
            });
        });
    }

    // Confirm before detaching, matching this app's SweetAlert2 standard
    // (falls back to a plain browser confirm if Swal isn't loaded on
    // whatever page includes this partial).
    $(document).on('submit', '.doc-unlink-form', function (e) {
        var $form = $(this);
        if ($form.data('confirmed')) return;
        e.preventDefault();

        if (window.Swal?.fire) {
            Swal.fire({
                icon: 'warning',
                title: 'Detach this document?',
                text: 'This removes it from this record - the document itself is not deleted.',
                showCancelButton: true,
                confirmButtonText: 'Yes, detach'
            }).then(function (r) {
                if (r.isConfirmed) {
                    $form.data('confirmed', true);
                    $form.trigger('submit');
                }
            });
        } else if (confirm('Detach this document from this record?')) {
            $form.data('confirmed', true);
            $form.trigger('submit');
        }
    });
})();
</script>