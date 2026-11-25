@foreach($byParent->get($parentId, collect()) as $item)
    <tr>
        <td style="padding-left: {{ 12 + $level * 24 }}px;">
            @if($item->is_milestone)<i class="fas fa-flag text-warning mr-1" title="Milestone"></i>@endif
            {{ $item->title }}
            @if($item->description)<div class="text-muted small">{{ $item->description }}</div>@endif
        </td>
        <td>{{ $item->component->name ?? '—' }}</td>
        <td class="text-center">{{ $item->is_milestone ? 'Yes' : '—' }}</td>
        <td>{{ $item->estimated_hours !== null ? number_format($item->estimated_hours, 2) : '—' }}</td>
        <td>{{ $item->estimated_cost !== null ? number_format($item->estimated_cost, 2) : '—' }}</td>
        <td>{{ optional($item->planned_start_date)->format('d M Y') ?? '—' }}</td>
        <td>{{ optional($item->planned_end_date)->format('d M Y') ?? '—' }}</td>
        <td>
            @forelse($item->dependencies as $dep)
                <span class="badge bg-light text-dark border">{{ optional($byParent->flatten()->firstWhere('id', $dep->depends_on_item_id))->title ?? '#' . $dep->depends_on_item_id }}</span>
            @empty
                —
            @endforelse
        </td>
        <td>
            @if($item->converted_task_id)
                <span class="badge bg-success">Task #{{ $item->converted_task_id }}</span>
            @elseif($item->converted_milestone_id)
                <span class="badge bg-success">Milestone #{{ $item->converted_milestone_id }}</span>
            @else
                —
            @endif
        </td>
    </tr>
    @include('projects.project_plans.partials.item-tree', ['byParent' => $byParent, 'parentId' => $item->id, 'level' => $level + 1])
@endforeach
