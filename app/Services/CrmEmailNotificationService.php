<?php

namespace App\Services;

use App\Mail\TaskAssignedMail;
use App\Mail\WelcomeUserMail;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class CrmEmailNotificationService
{
    public function sendTaskAssignment(User $assignee, Task $task, User $assigner, bool $isReassignment = false): void
    {
        if (!$this->hasDeliverableEmail($assignee)) return;

        try {
            $task->loadMissing(['company:id,name', 'project:id,name']);
            Mail::to($assignee->email)->queue((new TaskAssignedMail(
                assigneeName: $assignee->name,
                taskTitle: $task->title,
                taskDescription: $task->description,
                assignerName: $assigner->name,
                companyName: $task->company?->name ?? config('app.name'),
                projectName: $task->project?->name,
                dueDate: $task->due_date?->toDateString(),
                taskUrl: $this->frontendUrl('/tasks'),
                isReassignment: $isReassignment,
            ))->afterCommit());
        } catch (Throwable $exception) {
            Log::warning('Unable to queue task assignment email.', [
                'task_id' => $task->id,
                'recipient_user_id' => $assignee->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    public function sendWelcome(User $user, string $role, Collection $companies): void
    {
        if (!$this->hasDeliverableEmail($user)) return;

        try {
            Mail::to($user->email)->queue((new WelcomeUserMail(
                userName: $user->name,
                emailAddress: $user->email,
                roleName: str($role)->replace('-', ' ')->title()->toString(),
                companyNames: $companies->pluck('name')->filter()->values()->all(),
                loginUrl: $this->frontendUrl('/login'),
            )))->afterCommit();
        } catch (Throwable $exception) {
            Log::warning('Unable to queue new-user welcome email.', [
                'recipient_user_id' => $user->id,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function hasDeliverableEmail(User $user): bool
    {
        return is_string($user->email)
            && filter_var($user->email, FILTER_VALIDATE_EMAIL) !== false;
    }

    private function frontendUrl(string $path): string
    {
        return rtrim((string) config('app.frontend_url', config('app.url')), '/') . $path;
    }
}
