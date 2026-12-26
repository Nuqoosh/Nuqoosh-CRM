@component('mail::message')
# {{ $isReassignment ? 'A task has been reassigned to you' : 'You have a new task' }}

Hello {{ $assigneeName }},

{{ $isReassignment ? 'A task has been reassigned to you by' : 'A new task has been assigned to you by' }} **{{ $assignerName }}** at **{{ $companyName }}**.

**Task:** {{ $taskTitle }}

@if($projectName)
**Project:** {{ $projectName }}
@endif

@if($dueDate)
**Due date:** {{ $dueDate }}
@endif

@if($taskDescription)
**Details**

{{ $taskDescription }}
@endif

@component('mail::button', ['url' => $taskUrl])
View task
@endcomponent

Please sign in to the CRM to review the task and its details.

Regards,
{{ config('app.name') }}
@endcomponent
