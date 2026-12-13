@php
    $taskInstructions = trim((string) $task->description);
@endphp

@if ($taskInstructions !== '')
    <p class="dashboard-collaboration-instructions-preview">
        {{ \Illuminate\Support\Str::limit($taskInstructions, 180) }}
    </p>
@endif

<details class="dashboard-collaboration-details" data-task-details>
    <summary>
        <span>View task details</span>
        <i class="ph-light ph-caret-down" aria-hidden="true"></i>
    </summary>

    <div class="dashboard-collaboration-details-panel">
        <section class="dashboard-collaboration-details-instructions">
            <h4>Instructions</h4>
            <p>{{ $taskInstructions !== '' ? $taskInstructions : 'No instructions were added to this task.' }}</p>
        </section>

        <dl class="dashboard-collaboration-details-meta">
            <div>
                <dt>Related record</dt>
                <dd>
                    @if ($task->target_type)
                        {{ $task->target_module_label ?: 'Record' }}: {{ $task->target_label }}
                    @else
                        No linked record
                    @endif
                </dd>
            </div>
            <div>
                <dt>Due date</dt>
                <dd>{{ $task->due_at?->format('M j, Y, g:i A') ?? 'No due date' }}</dd>
            </div>
        </dl>
    </div>
</details>
