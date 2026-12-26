<?php

namespace App\\Mail;

use Illuminate\\Bus\\Queueable;
use Illuminate\\Contracts\\Queue\\ShouldQueue;
use Illuminate\\Mail\\Mailable;
use Illuminate\\Mail\\Mailables\\Content;
use Illuminate\\Mail\\Mailables\\Envelope;
use Illuminate\\Queue\\SerializesModels;

class TaskAssignedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly string $assigneeName,
        public readonly string $taskTitle,
        public readonly ?string $taskDescription,
        public readonly string $assignerName,
        public readonly string $companyName,
        public readonly ?string $projectName,
        public readonly ?string $dueDate,
        public readonly string $taskUrl,
        public readonly bool $isReassignment,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->isReassignment ? 'Task reassigned to you' : 'A new task has been assigned to you');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.tasks.assigned');
    }
}
