<?php

namespace Tests\Feature;

use App\Mail\TaskAssignedMail;
use App\Mail\WelcomeUserMail;
use App\Models\Company;
use App\Models\Task;
use App\Models\User;
use App\Services\CrmEmailNotificationService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CrmEmailNotificationServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['app.name' => 'Nuqoosh CRM', 'app.frontend_url' => 'https://crm.example.com']);
    }

    public function test_task_assignment_email_is_queued_with_task_context(): void
    {
        $assignee = new User(['name' => 'Assigned Employee', 'email' => 'employee@example.com']);
        $assigner = new User(['name' => 'Project Manager', 'email' => 'manager@example.com']);
        $company = new Company(['name' => 'Lootah Group']);
        $task = new Task([
            'title' => 'Prepare monthly report',
            'description' => 'Compile the monthly performance report.',
            'due_date' => '2026-12-31',
        ]);
        $task->setRelation('company', $company);
        $task->setRelation('project', null);

        app(CrmEmailNotificationService::class)->sendTaskAssignment($assignee, $task, $assigner);

        Mail::assertQueued(TaskAssignedMail::class, function (TaskAssignedMail $mail): bool {
            return $mail->hasTo('employee@example.com')
                && $mail->taskTitle === 'Prepare monthly report'
                && $mail->assignerName === 'Project Manager'
                && $mail->companyName === 'Lootah Group'
                && $mail->taskUrl === 'https://crm.example.com/tasks'
                && $mail->isReassignment === false;
        });
    }

    public function test_reassignment_email_is_marked_as_reassignment(): void
    {
        $assignee = new User(['name' => 'New Employee', 'email' => 'new.employee@example.com']);
        $assigner = new User(['name' => 'Manager']);
        $task = new Task(['title' => 'Review proposal']);
        $task->setRelation('company', new Company(['name' => 'Lootah Group']));
        $task->setRelation('project', null);

        app(CrmEmailNotificationService::class)->sendTaskAssignment($assignee, $task, $assigner, true);

        Mail::assertQueued(TaskAssignedMail::class, fn (TaskAssignedMail $mail): bool =>
            $mail->hasTo('new.employee@example.com') && $mail->isReassignment === true
        );
    }

    public function test_welcome_email_is_queued_with_role_company_and_login_link(): void
    {
        $user = new User(['name' => 'New Starter', 'email' => 'starter@example.com']);

        app(CrmEmailNotificationService::class)->sendWelcome(
            $user,
            'employee',
            collect([new Company(['name' => 'Lootah Group'])]),
        );

        Mail::assertQueued(WelcomeUserMail::class, function (WelcomeUserMail $mail): bool {
            return $mail->hasTo('starter@example.com')
                && $mail->roleName === 'Employee'
                && $mail->companyNames === ['Lootah Group']
                && $mail->loginUrl === 'https://crm.example.com/login';
        });
    }

    public function test_welcome_email_renders_without_exposing_a_password(): void
    {
        $mail = new WelcomeUserMail(
            userName: 'New Starter',
            emailAddress: 'starter@example.com',
            roleName: 'Employee',
            companyNames: ['Lootah Group'],
            loginUrl: 'https://crm.example.com/login',
        );

        $html = $mail->render();

        $this->assertStringContainsString('starter@example.com', $html);
        $this->assertStringContainsString('Employee', $html);
        $this->assertStringContainsString('Lootah Group', $html);
        $this->assertStringContainsString('https://crm.example.com/login', $html);
        $this->assertStringNotContainsString('password123', $html);
        $this->assertStringContainsString('password is not included', strtolower($html));
    }

    public function test_invalid_email_address_is_skipped_without_queueing(): void
    {
        $assignee = new User(['name' => 'No Email', 'email' => 'not-an-email']);
        $assigner = new User(['name' => 'Manager']);
        $task = new Task(['title' => 'Internal task']);
        $task->setRelation('company', new Company(['name' => 'Lootah Group']));
        $task->setRelation('project', null);

        app(CrmEmailNotificationService::class)->sendTaskAssignment($assignee, $task, $assigner);
        app(CrmEmailNotificationService::class)->sendWelcome($assignee, 'employee', collect());

        Mail::assertNothingOutgoing();
    }
}
