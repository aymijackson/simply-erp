@php   /** @var \Modules\Inventory\Models\StockIssue $r */  @endphp

<div class="btn-group btn-group-sm" role="group">
   {{-- edit (draft or approved - locked once posted) --}}
   @if(in_array($r->status, ['draft', 'approved']))
      <button class="btn btn-warning edit-btn" data-id="{{ $r->id }}" title="Edit">
          <i class="fas fa-edit"></i>
      </button>
   @endif

   {{-- approve (draft -> approved) --}}
   @if($r->status === 'draft')
      <button class="btn btn-info approve-btn" data-id="{{ $r->id }}" title="Approve">
          <i class="fas fa-check-circle"></i>
      </button>
   @endif

   {{-- post (approved -> posted) --}}
   @if($r->status === 'approved')
      <button class="btn btn-success post-btn" data-id="{{ $r->id }}" title="Post">
          <i class="fas fa-paper-plane"></i>
      </button>
   @endif

   {{-- unpost (posted -> approved) - only offered for plain issues; a
        BOM/Sales-linked issue also has side effects (BOM qty increments,
        deficit repayments, sales delivery lines) that unpost deliberately
        does not try to reverse, so the action isn't offered for those. --}}
   @if($r->status === 'posted' && !$r->bom_header_id && !$r->sales_delivery_id)
      <button class="btn btn-outline-danger unpost-btn" data-id="{{ $r->id }}" title="Unpost">
          <i class="fas fa-undo"></i>
      </button>
   @endif

   {{-- delete (draft only) --}}
   @if($r->status === 'draft')
      <button class="btn btn-danger delete-btn" data-id="{{ $r->id }}" title="Delete">
          <i class="fas fa-trash"></i>
      </button>
   @endif

   {{-- view / print --}}
   <a href="{{ route('admin.inventory.stock_issues.show', $r) }}"
      class="btn btn-outline-secondary" title="View">
      <i class="fas fa-eye"></i>
   </a>
</div>
