<div class="btn-group btn-group-sm">
  @can('procurement.department_budgets.edit')
    <button class="btn btn-outline-primary btn-edit-budget"
      data-id="{{ $json['id'] }}"
      data-department_id="{{ $json['department_id'] }}"
      data-fiscal_year="{{ $json['fiscal_year'] }}"
      data-amount="{{ $json['amount'] }}"
      data-notes="{{ $json['notes'] }}"
      title="Edit">
      <i class="fas fa-edit"></i>
    </button>
  @endcan

  @can('procurement.department_budgets.delete')
    <button class="btn btn-outline-danger btn-del-budget" data-id="{{ $json['id'] }}" title="Delete">
      <i class="fas fa-trash"></i>
    </button>
  @endcan
</div>
